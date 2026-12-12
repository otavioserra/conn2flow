---
title: "Ciclo de uma requisição"
description: "O caminho completo de uma requisição no Conn2Flow: da entrada no servidor até segurança, permissão, módulo, montagem do HTML e resposta."
section: concepts
order: 10
sources:
  - gestor/gestor.php
  - gestor/config.php
  - gestor-instalador/public-access/index.php
  - gestor-instalador/public-access/.htaccess
  - gestor/bibliotecas/seguranca.php
verified_at: ad58064f
---

# Ciclo de uma requisição

Toda requisição feita a um site Conn2Flow — seja uma página pública, uma tela do painel, um arquivo estático ou uma chamada AJAX — entra pela mesma porta e segue uma sequência fixa.

Entender esse trajeto resolve a maioria das dúvidas do dia a dia: explica por que a página vem do banco, em que instante o código do módulo entra em cena, quando os marcadores `@[[…]]@` são substituídos e por que um endereço inexistente acaba redirecionando em vez de exibir um erro genérico do servidor.

## 1. Front-controller: a porta de entrada

A pasta pública do site é enxuta de propósito. O instalador grava apenas dois arquivos nela:

- **`.htaccess`** (no Apache): força HTTPS (quando habilitado) e encaminha tudo que não corresponde a um arquivo ou pasta real para `index.php?_gestor-caminho=<caminho>`. No Nginx, o bloco de exemplo gerado na instalação faz o mesmo redirecionamento.
- **`index.php`**: define `$_INDEX['sistemas-dir']` apontando para a pasta do Gestor (mantida fora da pasta pública por segurança) e inclui `gestor.php`.

## 2. Inicialização em `gestor.php` e `config.php`

Antes de decidir o que mostrar, o Gestor prepara o ambiente. `gestor.php` inclui `config.php`, que:

- lê o arquivo `.env` em `autenticacoes/<domínio>/`;
- preenche `$_GESTOR` (caminhos, URL raiz, idiomas, versões), `$_BANCO` e `$_CONFIG` (sessão, cookies, segurança, captcha, e-mail…);
- carrega as bibliotecas básicas: `banco`, `gestor`, `modelo` e `hooks`.

Com o ambiente pronto, o fluxo chama `gestor_start()`. Veja a ordem exata das etapas executadas nessa função:

```
gestor_start()
 ├─ gestor_cabecalhos_seguranca()        # Aplica nosniff, Referrer-Policy, X-Frame-Options, HSTS (em HTTPS) e CSP (se configurada)
 ├─ gestor_config()                      # Valida o caminho, detecta idioma e desvia arquivos estáticos, _api e _gateways
 ├─ gestor_sessao_iniciar()              # Garante o cookie de sessão
 ├─ seguranca_csrf_requisicao_validar()  # Em falha, responde 403 via gestor_csrf_resposta_invalida()
 └─ gestor_roteador()                    # Localiza a página, checa permissão, executa o módulo e monta a saída
```

## 3. Caminho, idioma e desvios (`gestor_config()`)

Nem toda URL precisa passar pelo roteador de páginas. Em `gestor_config()`, o Conn2Flow higieniza o endereço e separa o que tem destino próprio:

- **Validação do caminho:** `_gestor-caminho` passa por `gestor_caminho_publico_valido()`, que bloqueia `..`, byte nulo e `\` (mesmo após decodificação repetida até 3 vezes). Se o caminho for inválido, a requisição termina imediatamente com **400**.
- **Idioma na URL:** se o primeiro segmento corresponde a um idioma listado em `LANGUAGES` (como `/en/docs/…`), ele define `linguagem-codigo`, sai do caminho da página e passa a compor `url-raiz`. Sem prefixo na URL, vale o cookie de idioma; na ausência dele, entra `LANGUAGE_DEFAULT`.
- **Arquivos estáticos:** caminhos com extensão (`.js`, `.css`, `.png`, `.txt`…) são desviados para o controlador `arquivo-estatico`, que busca o arquivo em `gestor/assets/`, nos módulos ou em `contents/` (arquivos enviados) e encerra a requisição.
- **API e gateways:** rotas em `_api/…` seguem para `controladores/api/api.php`, e `_gateways/…` para `controladores/plataforma-gateways/`. Ambos usam autenticação própria (token ou assinatura), não passam pelo roteador de páginas e ficam isentos de CSRF.

## 4. Sessão e proteção CSRF

Quando a requisição continua para o roteador de páginas, duas proteções entram em ação:

- **Sessão:** `gestor_sessao_iniciar()` garante o cookie de sessão, cujo estado fica armazenado no banco de dados (detalhes em [gestor.php → Sessão](../reference/libraries/gestor.md)).
- **CSRF:** a validação vale para requisições `POST`, `PUT`, `PATCH` e `DELETE` de usuários que possuem o cookie de autenticação. Requisições `GET` não são verificadas. O token é exposto em `<meta name="csrf-token">` e em `gestor.csrfToken`; no navegador, o `global.js` o anexa automaticamente a `fetch`, `$.ajax` e `XMLHttpRequest` e o renova sozinho quando expira.

## 5. Da URL até a página (`gestor_roteador()`)

Agora o Conn2Flow sabe que precisa resolver uma página ou ação de módulo. O roteador segue seis passos em ordem:

1. **Parâmetros de controle:** lê `ajax`, `ajaxOpcao` (convertido em `ajax-opcao`), `opcao`, `ajaxPagina`, `ajaxWidgets`, `paginaIframe` e `ajaxRegistroId`.
2. **Rotas de sistema:** trata `_gestor-cookie-verify/` (prova de cookie) e a rota que devolve um novo token CSRF (`gestor_roteador_csrf_token()`).
3. **Acesso restrito ao site:** se `SITE_RESTRICTED_ACCESS` estiver ligado, `gestor_roteador_acesso_restrito()` envia visitantes não autenticados para `/signin/`, exceto nas rotas isentas.
4. **Consulta no banco:** busca a página na tabela `paginas` pelo `caminho`, idioma atual, `tipo` igual a `sistema` ou `pagina`, `status='A'` e dentro da janela `data_publicacao_inicio`/`fim`. Se não encontrar no idioma atual, **aceita a mesma rota em qualquer idioma**.
5. **Filtros e backups do editor:** o filtro `hook_apply_filters('gestor', 'roteador.paginas', $paginas)` permite que um plugin ou projeto substitua o resultado encontrado. No Live Editor, um backup restaurado pode substituir o HTML via `gestor_site_toolbar_backup_aplicar()`.
6. **Página não encontrada (301 ou 404):** `gestor_roteador_301_ou_404()` verifica o caminho na tabela `paginas_301`. Se o endereço antigo pertencia a uma página ativa, responde **301** para o novo caminho; caso contrário, **redireciona para `/404/`**. A própria página `404/` é entregue com status HTTP 404. Em chamadas AJAX, a resposta é o JSON `{"error":"404"}`.

## 6. Verificação de permissão

Se a página encontrada não tiver a marcação `sem_permissao`, o roteador aciona `gestor_permissao()`:

- **Autenticação (`gestor_permissao_token()`):** confere o login validando o cookie de autenticação, que carrega um token cuja assinatura é o `header.payload` **cifrado com a chave RSA do site**. O servidor decifra com a chave privada (`gestor_permissao_validar_jwt()`) e exige que o `pubID` exista em `usuarios_tokens`, com o HMAC `USUARIO_HASH_PASSWORD` e dentro da validade. O token é renovado a cada `COOKIE_RENEWTIME`, com checagem de User-Agent e IP contra roubo de sessão. O resultado fica memorizado durante a requisição.
- **Usuário não autenticado:** a rota atual é salva para retorno após o login e a resposta é **401 → `/signin/`**. Em AJAX, devolve JSON com `code: AUTH_REQUIRED` e o cabeçalho `X-Gestor-Auth-Redirect`.
- **Autorização do módulo (`gestor_permissao_modulo()`):** verifica se o perfil do usuário tem acesso ao módulo da página (em `usuarios_perfis_modulos`, ou pelos perfis de gestor de host). Sem acesso, responde **401 → `/dashboard/`**.
- **Prévias em redes sociais:** robôs de redes sociais que acessam uma página protegida recebem apenas o `<head>` com metadados OpenGraph (`gestor_roteador_crawler_pagina_protegida()`), permitindo a prévia do link sem expor o conteúdo.

No código dos módulos, duas funções concentram a leitura de identidade e acesso:
- `gestor_usuario()` retorna o usuário atual (para visitantes anônimos: `id` igual a `_anonimo` e `id_usuarios` igual a `0`).
- `gestor_acesso('operacao', 'modulo')` valida uma operação específica. Se a operação não estiver cadastrada em `modulos_operacoes`, basta o usuário ter permissão no módulo.

> [!CAUTION]
> `gestor_usuario_perfil()` devolve o valor do cookie `COOKIE_AUTHPROFILE`, que **não é assinado**. Use-o apenas para decisões visuais (como exibir ou ocultar menus), nunca para autorizar ações. Quem decide acesso de verdade é `gestor_permissao_token()` combinado com `gestor_usuario()`.

## 7. Execução do módulo

Quando a página aponta um `modulo` (e opcionalmente um `plugin`), o roteador inclui `gestor/modulos/<modulo>/<modulo>.php` (ou o equivalente do plugin), que encerra chamando `<modulo>_start()`.

O comportamento varia conforme o tipo de requisição:

- **Requisição AJAX:** o módulo grava o retorno em `$_GESTOR['ajax-json']`, que o roteador serializa como JSON. Se nada for definido, retorna erro **500** (`"No response data set"`).
  - Em páginas **sem permissão**, o arquivo incluído é `<modulo>.ajax.public.php` — o único caminho suportado para AJAX público.
  - Com `ajaxPagina`, o HTML da página também é carregado.
  - Com `ajaxWidgets`, o roteador aciona o AJAX dos widgets (`gestor_pagina_widgets_ajax()`).
- **Requisição normal com `opcao`** (por exemplo, um `POST` para `?opcao=salvar`): o módulo processa a ação e o roteador **redireciona para a página raiz do módulo**.
- **Requisição normal sem `opcao`:** o HTML da página (vindo do banco, ou dos arquivos de `resources/` em modo de desenvolvimento) é carregado em `$_GESTOR['pagina']`, e o módulo roda podendo modificá-lo.
- **Sem `modulo`, mas com `opcao`:** entra em cena `gestor/modulos/global.php`.

## 8. Montagem final do HTML

Depois que o módulo termina de rodar, o Gestor monta o documento final seguindo exatamente esta ordem:

1. **`gestor_componentes_incluir_pagina()`:** insere os componentes marcados na página.
2. **Escolha do layout:** aplica `$_GESTOR['layout']` (se definido pelo módulo), o `layout_id` da página (`layout-iframes` quando `paginaIframe` está ativo) ou nenhum layout.
3. **Recursos do layout e da página (`gestor_pagina_recursos_incluir()`):** reúne CSS pré-compilado, compilado, autoral e `html_extra_head`.
4. **Seletor de idioma:** prepara os dados do seletor, se estiver ativo.
5. **Encaixe no layout (`gestor_pagina_layout()`):** coloca o conteúdo da página no marcador `@[[pagina#corpo]]@` do layout e transforma `<!-- pagina#titulo -->` em `<title>`.
6. **Widgets (`gestor_pagina_widgets()`):** substitui cada bloco `<!-- widgets#modulo->funcao({...}) < -->…<!-- … > -->` (e a forma antiga `@[[widgets#…]]@`) pelo HTML retornado pelo widget.
7. **Recursos condicionais:** injeta a barra do Live Editor (apenas para editores logados), PDF.js e CSS do Quill somente nas páginas que os utilizam.
8. **CSS, JS e metadados (`gestor_pagina_css()` e `gestor_pagina_extra_head_e_javascript()`):** preenche `<!-- pagina#css -->` e `<!-- pagina#js -->`, injeta o objeto global `gestor` (versões, URL raiz, idioma, módulo, CSRF e `javascript-vars`), além de OpenGraph, SEO e tags de robots.
9. **Substituição de variáveis (`gestor_pagina_variaveis()`):** troca os marcadores `@[[…]]@` em duas etapas:
   - primeiro, os marcadores de sistema (`pagina#url-raiz`, `pagina#titulo`, `pagina#menu`, `usuario#nome`, `gestor#versao`…);
   - depois, as variáveis de texto (globais, do módulo atual e de módulos extras).
10. **Acabamento (`gestor_pagina_ultimas_operacoes()`):** aplica os marcadores finais (`pagina-marcadores-finais`), remove linhas vazias e, em produção, **higieniza** o HTML removendo comentários e indentação.
11. **Saída:** envia o cabeçalho `Content-Type: text/html`, imprime o documento e encerra com `exit`.

> [!IMPORTANT]
> Qualquer `@[[x]]@` que sobrar no HTML é procurado como variável de texto em **qualquer módulo**. Para **exibir** um marcador como exemplo literal numa página, escape a arroba (`&#64;[[x]]&#64;`). É isso que o `c2f docs:build` faz na documentação.

## Detalhes e comportamento legado

Alguns pontos do roteador existem por compatibilidade ou têm nuances importantes:

- `?hotfix` em qualquer URL faz o roteador responder `"Hotfix Done!"` e encerrar via `gestor_hotfix()` — resquício de um mecanismo antigo.
- `gestor_permissao_fingerprint()` existe no código, mas a checagem por *fingerprint* está comentada em `gestor_permissao()`.
- `gestor_pagina_css_incluir($css)`, quando chamada passando um CSS explícito, empilha o valor na fila de **JavaScript** (`javascript-fim`), e não na de CSS. Apenas a chamada sem argumento (que inclui o `css.css` do módulo) funciona como o nome sugere.
- `gestor_pagina_menu()` e `gestor_pagina_menu_icone()` constroem o menu lateral do painel administrativo (`@[[pagina#menu]]@`) filtrando os módulos e grupos liberados para o perfil do usuário.

## Veja também

- [Biblioteca gestor.php](../reference/libraries/gestor.md): sessão, redirecionamento, recursos de página e higienização.
- [Biblioteca interface.php](../reference/libraries/interface.md): o que acontece dentro de um módulo de CRUD.

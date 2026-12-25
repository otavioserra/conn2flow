---
title: "Biblioteca gestor.php"
label: "Núcleo do Gestor"
description: "O núcleo de apoio do Gestor: componentes e layouts, textos por módulo, recursos de página, SEO e OpenGraph, acesso restrito, redirecionamento, sessão em banco e higienização do HTML servido."
section: reference
order: 11
sources:
  - gestor/bibliotecas/gestor.php
  - gestor/config.php
verified_at: 914c7b10
---

# Biblioteca `gestor.php`

`bibliotecas/gestor.php` é a biblioteca de apoio usada por todo o Gestor e sempre carregada. Não confunda com `gestor/gestor.php`, o **roteador**, que monta a página a cada requisição e chama estas funções. Ao carregar, ela inclui também `recursos.php`, se ainda não estiver presente, porque todas as tags `<script>`/`<link>` resolvem a URL por `recursos_url()`.

Muitas funções são **puras**, sem estado global: foram extraídas do roteador (que termina em `exit` e não pode ser incluído num teste) justamente para serem testáveis.

## Utilitários básicos

- `existe($dado)` é o "tem conteúdo?" usado em todo o core: array com elementos, string com pelo menos um caractere, ou qualquer valor verdadeiro. Atenção: `existe('0')` é `true`, mas `existe(0)` é `false`.
- `gestor_asset_version($owner = null, $fallback = null)` devolve o token de cache de um diretório de assets. Procura em `$_GESTOR['asset-versions']['owners'][$owner]`; depois em `$_GESTOR['asset-version']`, no `$fallback` e na versão do sistema.
- `gestor_modulo_asset_version($modulo)` devolve o token de cache do JS/CSS de um módulo: `asset_version` do JSON do módulo, senão `versao`, senão o token global.
- `gestor_modulos_dados($modulo_id)` lê e decodifica `gestor/modulos/<id>/<id>.json`. Devolve `null` quando o arquivo não existe, sem emitir *warning*.
- `gestor_js_variavel_incluir($variavel, $valor)` publica um valor para o JavaScript da página em `$_GESTOR['javascript-vars']`, que o roteador serializa como objeto global. Se a variável já existe e os dois valores são arrays, faz `array_merge_recursive`; senão, sobrescreve.

## Estado do Sistema e Variáveis Globais (GestorState)

A camada de controle de estado (`GestorState`) oferece acesso padronizado e seguro ao estado global do sistema (`$_GESTOR`), com suporte a fallback, notação pontuada e proteção de chaves críticas:

- `gestor_get(string $chave, mixed $padrao = null): mixed` — Recupera valor do estado global. Suporta notação pontuada (ex: `gestor_get('banco.conexao.host', 'localhost')`).
- `gestor_set(string $chave, mixed $valor): bool` — Define ou atualiza valor de forma segura. Bloqueia tentativas de mutação acidental em chaves críticas do sistema.
- `gestor_has(string $chave): bool` — Verifica existência da chave no estado global (suporta notação pontuada).
- `gestor_contexto(string $escopo): array` — Extrai fatia delimitada de contexto (`modulo`, `usuario`, `sistema`, etc.).

### Chaves protegidas do Core
- `raiz-absoluta`, `url-raiz`, `linguagem-codigo`, `versao-num`.
- Tentativas de alteração via `gestor_set()` são barradas com log de auditoria.

### API OOP da Classe GestorState
- `GestorState::get($chave, $padrao)`
- `GestorState::set($chave, $valor)`
- `GestorState::has($chave)`
- `GestorState::contexto($escopo)`
- `GestorState::proteger(...$chaves)` / `GestorState::desproteger(...$chaves)`
- `GestorState::isProtegida($chave)` / `GestorState::getChavesProtegidas()`
- `GestorState::getAuditoria()` / `GestorState::reset()`

## Bibliotecas

`gestor_incluir_bibliotecas()` e `gestor_incluir_biblioteca($nome)` carregam bibliotecas pelo nome lógico. Veja [Bibliotecas do Gestor](index.md).

## Framework CSS de uma página

Uma página final é layout + página, e **os dois** têm `framework_css`.

- `gestor_framework_css_resolver($layout, $pagina)` decide o que carregar:
  - **Fomantic** entra se um dos dois o declarar, ou se nenhum declarar nada (legado);
  - **Tailwind** entra se um dos dois o declarar.
  - Devolve `['fomantic' => bool, 'tailwind' => bool, 'modo' => 'fomantic-ui'|'tailwindcss'|'hibrido']`.
- `gestor_framework_css_atual()` aplica a regra a `$_GESTOR['layout#framework_css']` e `$_GESTOR['pagina#framework_css']`.

## Esquema do banco sem erro 500

Código novo pode chegar a um banco antigo (migração que falhou, atualização só de arquivos, `--skip-migrate`, a janela do deploy). Para a funcionalidade nova **sumir** em vez de derrubar a tela:

- `gestor_schema_tabela_existe($tabela)` faz um `SHOW TABLES` por requisição (memorizado) e responde `false` também quando o banco não pôde ser consultado;
- `gestor_schema_campo_existe($campo, $tabela)` verifica a tabela primeiro e memoriza por `tabela.campo`, sem lançar exceção.

## Componentes e layouts

### `gestor_componente($params)`

Busca componentes na tabela `componentes`, no idioma atual (ou em `linguagem`).

| Parâmetro | Efeito |
|---|---|
| `id` | Id textual, ou **array de ids** (devolve `[id => ['html' => …]]`) |
| `id_componentes` | Id numérico (alternativa) |
| `modulo` | Restringe ao módulo |
| `return_css` | Devolve também `css`, `css_precompiled`, `css_compiled` e `html_extra_head`, sem incluí-los na página |
| `modulosExtra` | Módulos cujas variáveis também serão resolvidas na página |

- Sem `return_css`, o CSS e o `html_extra_head` do componente entram no `<head>` via `gestor_pagina_recursos_incluir()`, sem duplicar, e só o HTML volta.
- Com `$_GESTOR['development-env']` ligado, o HTML e o CSS vêm **dos arquivos** em `resources/` (do core ou do módulo), e não do banco.
- Não encontrado: `''` (ou `[]` com array de ids). A consulta **não filtra `status`**.
- `gestor_componente_ids_condicao($ids)` monta o `(id='a' OR id='b')` escapado usado na busca múltipla.

Para anexar componentes ao fim da página: marque com `gestor_componentes_incluir(['id' => …])` ou `(['componentes' => [...]])`; o roteador chama `gestor_componentes_incluir_pagina()`, que renderiza cada marcado e concatena em `$_GESTOR['pagina']`.

### `gestor_layout($params)`

Mesmo modelo, na tabela `layouts` (`id`, `id_layouts`, `return_css`, `modulosExtra`). Diferenças:
- grava o `framework_css` do layout em `$_GESTOR['layout#framework_css']`;
- inclui o CSS pré-compilado com o papel `layout-precompiled`, para o layout vir primeiro na cascata;
- em desenvolvimento, lê também layouts de **plugins** (`plugins/<plugin>/modules/<modulo>/resources/…`);
- se o layout não existe, devolve um HTML mínimo (`<!-- pagina#titulo -->`, `<!-- pagina#css -->`, `<!-- pagina#js -->` e `@[[pagina#corpo]]@`).

> [!WARNING]
> `gestor_layout()` põe `id`/`id_layouts` no SQL **sem escapar** e **sem filtrar `status`**. Passe só valores vindos do banco ou do código, nunca da requisição.

## Recursos de página (CSS e `<head>`)

`gestor_pagina_recursos_incluir(['css' => …, 'css_precompiled' => …, 'css_precompiled_role' => …, 'css_compiled' => …, 'html_extra_head' => …])` é o **único** caminho certo para widgets e componentes levarem CSS ao `<head>`. Cada trecho entra uma vez só, com deduplicação por MD5 em `$_GESTOR['recursos-incluidos-hashes']`, e é marcado no DOM:
- `css` vira `<style data-c2f-css-role="authored">`;
- `css_compiled` vira `data-c2f-css-role="compiled"`;
- `css_precompiled` vira `<style data-tailwind-role="…">`, com papel `layout-precompiled`, `dependency-precompiled`, `page-precompiled` ou `resource-precompiled` (o padrão).

`gestor_css_precompiled_ordenar($styles)` ordena os `<style>` pré-compilados por papel: layout, dependências, página, recursos e o resto. As *cascade layers* do Tailwind v4 são definidas na primeira aparição, e o layout precisa declarar `theme, base, components, utilities` antes de tudo. Com `$_GESTOR['tailwind-page-bundle']` (bundle canônico por página), só entram o da página e os sem papel. Os `resource-precompiled` descartados geram um único `log_disco` na categoria `tailwind`.

### Auditoria e procedência do CSS

Usadas pelos comandos `css:audit` e `css:rebuild` e pelos CRUDs que gravam recursos:

- `gestor_css_classes_usadas($html)` lista as classes do markup, ignorando marcadores de template (`[`, `{`, `@`). Isso inclui variantes arbitrárias do Tailwind como `bg-[rgb(…)]`.
- `gestor_css_classes_definidas($css)` lista as classes definidas numa folha, desescapando `md\:flex`.
- `gestor_css_classes_descobertas($html, $css)` lista as usadas e não definidas, exceto os marcadores `group` e `peer`.
- `gestor_css_classes_em_codigo($codigo)` acha classes montadas em PHP/JS (`class="…"`, `classList.add/remove/toggle`, `className =`): é a dívida que obriga a declarar `tailwind_sources`.
- `gestor_css_procedencia_assinatura(['html','css','baseline','compilador'])` gera `v2:<sha1>`: o carimbo de **com que entrada** o CSS derivado foi gerado. O `baseline` é o CSS do layout, e o `compilador` é a versão do Tailwind.
- `gestor_css_compilador_versao()` lê essa versão do registro de `assets-externos.php` (`tailwindcss-browser`).
- `gestor_css_procedencia_para_recurso($html, $css, $layout_id, $tabela)` devolve a assinatura pronta para gravar em `css_source_hash`, ou `''` se a coluna ainda não existe.
- `gestor_css_procedencia_valida($gravada, $params)` compara. Assinatura ausente conta como **inválida**, de propósito.

## Texto de dado na página

A página pronta passa pela troca de marcadores. Por isso um dado (nome, título, campo de formulário) entra nela por uma destas funções, sempre carregadas:

- `gestor_texto_html($valor)`: texto para HTML e para atributo. Escapa o HTML e troca todo `[` por `&#91;`. O navegador decodifica: a tela e o valor enviado pelo formulário não mudam. Use uma vez só, no valor cru.
- `gestor_texto_sem_marcador($html)`: só a parte dos marcadores, para HTML já montado e escapado.
- `gestor_json_script($valor)`: JSON para dentro de um `<script>` da página. O JavaScript lê o mesmo valor. É o que publica `$_GESTOR['javascript-vars']`, então marcador dentro de `javascript-vars` não é trocado: resolva o texto no servidor antes.

Não use em HTML escrito pelo administrador para ser HTML, nem em marcadores de widget.

`gestor_data_hora_banco($epoch, $formato)` mostra um instante no relógio do `NOW()` do banco, como as outras datas da tela. É só para exibir: comparação e prazo usam o instante.

## Variáveis de texto (i18n)

Os textos de interface ficam na tabela `variaveis`, por `language` e `modulo`.

- `gestor_variaveis(['modulo' => …, 'id' => …])` devolve o texto no idioma atual. Sem `modulo`, usa `_global_` (`modulo IS NULL`). Carrega **o módulo inteiro** na primeira chamada e guarda em `$_GESTOR['variaveis'][$modulo]`. Ausente: `''`. Com `conjunto => true`, devolve todas as variáveis do módulo; `padrao` filtra os ids por uma substring, sem diferenciar maiúsculas de minúsculas, e `reset` relê do banco.
- `gestor_variaveis_globais(['id' => …])` faz a busca pontual por id para um marcador e devolve `null` se não achar ou se o marcador não puder ler a variável (veja abaixo). Texto com aspas, barra invertida, caractere de controle ou mais de 255 caracteres não é id: devolve `null` sem consultar o banco.
- `gestor_variaveis_alterar(['modulo', 'id', 'tipo', 'valor', 'linguagem'])` atualiza o valor. Com `tipo = 'bool'`, grava `1`/`NULL`.

> [!WARNING]
> `gestor_variaveis_globais()` procura primeiro a variável global (`modulo` nulo), depois a do módulo atual, depois as demais, só entre as que um marcador pode ler. As três escapam o que recebem: passe `valor` cru para `gestor_variaveis_alterar()`, porque um valor já escapado seria gravado com as barras. Nenhuma das três atualiza o cache de outra.

### O que um marcador pode ler

O marcador lê texto de apresentação, e quem decide é a origem da variável:

| Origem | Marcador lê? |
| --- | --- |
| Global (`modulo` nulo) | Sim |
| Módulo `interface`, módulo atual ou módulo declarado pela página | Sim |
| Outro módulo, variável de tipo texto que veio de projeto ou plugin, ou foi escrita no painel | Sim |
| Outro módulo, variável de tipo texto, se o módulo tem página sem permissão ou widget | Sim |
| Outro módulo, demais casos | Não |
| Módulos de configuração (`_…`, `sistema`, `comunicacao`, `comunicacao-configuracoes`, `google-recaptcha`) | Nunca |
| Valor com forma de credencial | Nunca |

A forma de credencial (`gestor_variavel_credencial()`) é proteção complementar, **sem garantia**: reconhece chave privada e prefixos conhecidos pelo valor, e ids como senha, segredo, token e webhook quando o valor também parece chave. Senha curta ou com espaço passa. Caminho, arquivo, e-mail, telefone, frase com `{campo}` e chave pública não são recusados. Segredo não se guarda em variável de texto.

A página, o layout, o componente e o widget declaram o próprio módulo ao ser montados. Quem monta HTML por conta própria usa `gestor_variaveis_modulo_declarar($modulo)`, ou `modulosExtra` em `gestor_componente()`. Na prévia do editor vale também o texto de módulo sem página aberta.

A variável recusada se comporta como inexistente, e o log recebe `marcador de variável recusado` com módulo, id e caminho, nunca o valor. São no máximo 20 linhas por página:

```
[conn2flow] marcador de variável recusado: modulo=meu-modulo id=meu-texto caminho=contato/
```

Se um texto antigo do cliente parar de aparecer depois da atualização, procure essa linha no log do PHP. A saída é abrir a variável no painel e **salvar com alguma alteração**, no valor ou na descrição: ela passa a contar como escrita no painel. Salvar sem mudar nada não grava. Isso não vale para módulo de configuração nem para credencial. Em código, declare o módulo dono do texto.

A leitura no servidor, com `gestor_variaveis()` e o módulo, não tem essa regra.

`gestor_pagina_variaveis_globais(['html' => …])` resolve os marcadores `@[[…]]@` de um HTML, nesta ordem:
1. variáveis do módulo atual (`$_GESTOR['modulo-id']`);
2. variáveis dos módulos extras (`$_GESTOR['paginas-variaveis']`);
3. os marcadores de sistema `pagina#url-raiz`, `pagina#url-full-http`, `pagina#titulo`, `pagina#contato-url` e `pagina#url-caminho`.

O que não for resolvido permanece no HTML.

## Rotas, redirecionamento e query string

- `gestor_redirecionar($local = false, $queryString = '', $externo = false)` envia `Location` e **encerra com `exit`**.
  - Um `$local` interno recebe `$_GESTOR['url-raiz']` na frente.
  - Sem `$local`, usa a variável de sessão `redirecionar-local` (e a apaga) ou a raiz.
  - O alerta em `$_GESTOR['pagina-alerta']` é guardado na sessão para a próxima página.
- `gestor_redirecionar_montar_url($local, $queryString)` junta destino e query com `?` ou `&` conforme o destino (req-173).
- `gestor_redirecionar_raiz()` vai para a página marcada como `raiz` do módulo atual (ou para `/`).
- `gestor_reload_url()` recarrega o caminho atual.
- `gestor_querystring($remover = '')` devolve a query atual sem o parâmetro interno `_gestor-caminho` (e sem `$remover`).
- `gestor_querystring_variavel($qs, $nome)` lê um parâmetro.
- `gestor_querystring_remover_variavel($qs, $nome)` tira um parâmetro. Os valores voltam **decodificados**, sem `urlencode`.
- `gestor_querystring_before_submit($campo, $padrao)` lê a query que o formulário guardou num campo oculto (`_c2f_query_string_before_submit`), já escapada para SQL.
- `gestor_roteador_erro_terminal($codigo, $caminho)` diz se o 404 já está na rota `404/`, para não entrar em laço 404 → 404.
- `gestor_roteador_pagina_status_http($caminho)` devolve 404 para essa página.
- `gestor_pagina_301_registrar($id_paginas, $caminho)` grava em `paginas_301` que o caminho antigo pertence à página, deduplicando pelo par (caminho, página).
- `gestor_pagina_rota_sistema($caminho)` reconhece as rotas que não são conteúdo: `cookies-is-mandatory`, `_gestor-cookie-verify`, `404`, `403`, `500` e `503`. Nelas não entram scripts de rastreamento.

## Robôs, OpenGraph e SEO

- `gestor_crawler_detectar($userAgent, $tokensExtra = null)` compara o User-Agent, em minúsculas e por substring, com:
  - `gestor_crawler_tokens_padrao()`: WhatsApp, Meta, Googlebot, Bing, Lighthouse, Ahrefs, monitores de uptime…;
  - `gestor_crawler_tokens_extra()`: a lista de *Ambiente → Configurações do Site*, que só vale com `crawler-tokens-extra-ativo`.
- `gestor_crawler_tokens_normalizar($bruto)` transforma texto separado por vírgula, ponto e vírgula ou quebra de linha numa lista sem repetição.
- `gestor_cookie_verificacao_desfecho(['crawler','tem_cookie','exigir_sessao','caminho'])` decide entre `ignorar`, `emitir` e `redirecionar` na verificação de cookie. Numa rota de sistema **nunca redireciona**, o que evita o laço da página "cookies obrigatórios".
- `gestor_open_graph_tags([...])` monta `og:title`, `og:description`, `og:image`, `og:url`, `og:site_name` e `og:type`, mais `twitter:card`. Nunca emite tag vazia.
- `gestor_open_graph_existe($html)` detecta se o HTML já traz as suas; nesse caso o core não injeta as dele.
- `gestor_pagina_og_do_registro($pagina)` extrai `og_titulo`, `og_descricao`, `imagem_destaque`, `meta_descricao` e `meta_keywords` preenchidos do registro da página.
- `gestor_meta_seo_tags(['description','keywords'])` gera as metatags clássicas; `gestor_meta_seo_existe($html)` evita duplicá-las; `gestor_meta_keywords_normalizar($bruto)` limpa as palavras-chave (sem repetição, mantendo a caixa).
- `gestor_pdf_viewer_detectar($html)` vê se a página tem o leitor PDF.js (classe `conn2flow-pdfjs`), e `gestor_pdf_viewer_assets($urlRaiz, $versao)` devolve os `<script>` (PDF.js 3.11.174 do cdnjs e `interface/pdf-viewer.js`).

## Acesso restrito ao site (req-163)

Com `SITE_RESTRICTED_ACCESS=true` no `.env`, só usuários logados veem o site:
- `gestor_site_acesso_restrito_ativo()` lê a chave de `$_CONFIG` e cai para `$_ENV`/`getenv()`;
- `gestor_site_acesso_restrito_perfis()` devolve os `id_usuarios_perfis` permitidos em `SITE_RESTRICTED_PROFILES` (só inteiros positivos);
- `gestor_site_acesso_restrito_perfil_autorizado($perfil, $lista)` libera qualquer logado se a lista estiver vazia; anônimo nunca;
- `gestor_site_acesso_restrito_rota_isenta($caminho)` libera as rotas de identidade (login, cadastro, recuperação de senha, OAuth), `_api`, `api`, `_gateways` e as rotas de sistema.

## CSRF e ícones do menu

- `gestor_csrf_rotas_identidade()` lista as telas com token de uso único (`signin`, `signin-2fa`, `signup`, `forgot-password`, `reset-password`, `validate-user`).
- `gestor_csrf_destino_recarregamento($caminho, $referer, $urlRaiz)` escolhe para qual dessas telas a página de erro de CSRF deve recarregar, pelo caminho atual e depois pelo referer.
- `gestor_pagina_menu_icone_lucide_valido($nome)` aceita só nomes kebab-case, os únicos que o Lucide resolve.
- `gestor_pagina_menu_icone_lucide_atributo($nome)` devolve `data-lucide="…"`, ou nada para nome inválido, o que evita o aviso `icon name was not found`.

## Sessão

A sessão do Gestor fica **no banco**: tabelas `sessoes` e `sessoes_variaveis`. Não usa `$_SESSION`.

- `gestor_sessao_iniciar()` cria o cookie `$_CONFIG['session-authname']` com 32 bytes aleatórios (`seguranca_token_aleatorio()`), `HttpOnly`, `SameSite=Lax`, domínio `SERVER_NAME` e validade `session-lifetime` (10800 s por padrão).
- `gestor_cookie_is_secure()` decide o `Secure`: sempre em HTTPS (inclusive atrás de proxy, por `X-Forwarded-Proto`) e sempre em produção; só fica sem `Secure` com HTTP **e** `development-env`.
- `gestor_sessao_id()` devolve o id numérico da sessão, criando a linha se preciso, e atualiza `acesso` uma vez por requisição. Em **1 de cada 51 requisições** apaga as sessões (e variáveis) sem acesso há mais de `session-lifetime`.
- `gestor_sessao_variavel($nome, $valor = null)` guarda (JSON) ou lê um valor. Ausente: `''`. Não há como gravar `null`: ele significa leitura.
- `gestor_sessao_variavel_del($nome)` apaga uma variável; `gestor_sessao_del()` apaga a sessão atual e expira o cookie.
- `gestor_sessao_del_all()` apaga **todas as sessões de todos os usuários**.

> [!NOTE]
> O cookie vence `session-lifetime` segundos depois de **criado** e não é renovado a cada acesso. Por isso o token CSRF (variável de sessão) pode expirar numa aba aberta; o `global.js` o renova sozinho (req-175).

## Higienização do HTML servido (req-132)

Em produção, o HTML entregue sai sem comentários e sem indentação.
- `gestor_pagina_higienizar_ativo()` lê `HTML_SANITIZE`:
  - `auto` (o padrão) liga em produção e desliga em desenvolvimento;
  - `on` liga sempre;
  - `off` desliga sempre;
  - valor desconhecido vira `auto`.
  - Com a barra de edição ao vivo (`gestor_dashboard_toolbar_ativo()`), nunca higieniza.
- `gestor_html_higienizar($html)` preserva `<pre>`, `<textarea>`, `<script>` e comentários condicionais; remove comentários HTML e comentários/indentação de CSS dentro de `<style>`; troca a indentação por uma quebra de linha, porque espaço entre elementos em linha é renderizado.
- `gestor_js_higienizar($js)` é um *scanner* (não uma regex) que respeita strings, *template literals* e regex literais, e mantém as quebras de linha por causa da ASI. `gestor_js_barra_inicia_regex($anterior)` decide se uma `/` abre regex ou é divisão.
- `gestor_pagina_higienizar_js_ativo()` é a chave própria `HTML_SANITIZE_JS` para desligar só a parte de JavaScript.
- `gestor_html_script_e_javascript($tag)` só aceita `<script>` inline de JavaScript. Ignora `src`, `application/json`, `text/template` e outros tipos usados como depósito de dados.

## Veja também

- [Bibliotecas do Gestor](index.md), [Biblioteca modelo.php](modelo.md), [Biblioteca banco.php](banco.md)

## Funções (referência gerada)

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/gestor.php` por `c2f docs:extract` — 84 funções. Não edite dentro deste bloco.

- `existe(mixed $dado = false): bool` — [linha 172](../../../../../gestor/bibliotecas/gestor.php#L172)
  Verifica se um dado existe e não está vazio.
  Parâmetros:
  - `$dado`: Dado a ser verificado.
  Retorno: True se existe e não está vazio, false caso contrário.
- `gestor_asset_version($owner = null, $fallback = null)` — [linha 198](../../../../../gestor/bibliotecas/gestor.php#L198)
  Resolve token de cache de um diretório de assets, com fallback semântico.
- `gestor_modulo_asset_version($modulo)` — [linha 209](../../../../../gestor/bibliotecas/gestor.php#L209)
  Resolve token de cache do módulo sem alterar sua versão semântica.
- `gestor_get(string $chave, mixed $padrao = null): mixed` — [linha 579](../../../../../gestor/bibliotecas/gestor.php#L579)
  Recupera um valor de configuração/estado do sistema com suporte a fallback e notação pontuada. Exemplo: gestor_get('usuario-id') ou gestor_get('banco.conexao.host', 'localhost')
  Parâmetros:
  - `$chave`: Chave simples ou caminho delimitado por pontos.
  - `$padrao`: Valor padrão retornado se a chave não existir.
- `gestor_set(string $chave, mixed $valor): bool` — [linha 591](../../../../../gestor/bibliotecas/gestor.php#L591)
  Define ou atualiza um valor no estado global de forma segura e controlada. Se a chave for protegida/read-only, emite alerta no log e bloqueia mutação acidental.
  Parâmetros:
  - `$chave`: Chave simples ou caminho delimitado por pontos.
  - `$valor`: Valor a ser definido.
  Retorno: True em caso de sucesso, false se bloqueado ou inválido.
- `gestor_has(string $chave): bool` — [linha 601](../../../../../gestor/bibliotecas/gestor.php#L601)
  Verifica a existência de uma chave no estado global.
  Parâmetros:
  - `$chave`: Chave simples ou caminho delimitado por pontos.
- `gestor_contexto(string $escopo): array` — [linha 611](../../../../../gestor/bibliotecas/gestor.php#L611)
  Retorna uma fatia de contexto delimitada (ex.: dados do módulo ativo ou usuário ativo).
  Parâmetros:
  - `$escopo`: Identificador do escopo ('modulo', 'usuario', 'sistema', etc.).
- `gestor_framework_css_resolver(string|null $layoutFramework = null, string|null $paginaFramework = null): array{fomantic:bool,tailwind:bool,modo:string}` — [linha 637](../../../../../gestor/bibliotecas/gestor.php#L637)
  Resolve o framework CSS efetivo de uma requisição a partir do layout E da página (req-118).
  Parâmetros:
  - `$layoutFramework`: Valor de `layouts.framework_css`.
  - `$paginaFramework`: Valor de `paginas.framework_css`.
  Retorno: `modo` é `fomantic-ui`, `tailwindcss` ou
- `gestor_framework_css_atual(): array{fomantic:bool,tailwind:bool,modo:string}` — [linha 664](../../../../../gestor/bibliotecas/gestor.php#L664)
  Atalho para a resolução de framework da requisição corrente.
- `gestor_schema_tabela_existe(string $tabela): bool` — [linha 700](../../../../../gestor/bibliotecas/gestor.php#L700)
  Diz se uma tabela existe no banco corrente.
  Parâmetros:
  - `$tabela`: Nome da tabela.
  Retorno: False também quando o banco não pôde ser consultado (falha fechado: sem certeza de
- `gestor_schema_campo_existe(string $campo, string $tabela): bool` — [linha 736](../../../../../gestor/bibliotecas/gestor.php#L736)
  Diz se um campo existe em uma tabela do banco corrente.
  Parâmetros:
  - `$campo`: Nome da coluna.
  - `$tabela`: Nome da tabela.
- `gestor_css_precompiled_ordenar($styles)` — [linha 772](../../../../../gestor/bibliotecas/gestor.php#L772)
  Ordena sidecars Tailwind pela responsabilidade na cascata.
- `gestor_layouts_perfis_mapa(mixed $mapeamento): array<string,string>` — [linha 838](../../../../../gestor/bibliotecas/gestor.php#L838)
  Mapa `perfil => layout` de uma página (coluna `paginas.layouts_users_profiles`).
- `gestor_css_layouts_marcador(array $layouts): string` — [linha 865](../../../../../gestor/bibliotecas/gestor.php#L865)
  Marcador gravado no início do CSS derivado de uma página compilada com mais de um layout.
  Parâmetros:
  - `$layouts`: Ids dos layouts compilados junto.
  Retorno: Comentário CSS, ou string vazia quando não há layout.
- `gestor_css_layouts_cobertos(string $css): array` — [linha 884](../../../../../gestor/bibliotecas/gestor.php#L884)
  Layouts cobertos por um CSS derivado, lidos do marcador de gestor_css_layouts_marcador().
  Retorno: Lista de ids; vazia quando o CSS não foi compilado com layouts.
- `gestor_pagina_recursos_incluir(array $params = false)` — [linha 917](../../../../../gestor/bibliotecas/gestor.php#L917)
  Inclui recursos de página (CSS, CSS compilado e HTML extra head) no pipeline global. Controla duplicidades via hash MD5 para evitar inclusão redundante quando múltiplos blocos do mesmo widget/componente são inseridos na mesma página (req-028 / DEC-041).
  Parâmetros:
  - `$params['css_precompiled_role']`: Papel opcional para diagnóstico no DOM.
- `gestor_crawler_detectar(string|null $userAgent = null, $tokensExtra = null): bool` — [linha 1010](../../../../../gestor/bibliotecas/gestor.php#L1010)
  Detecta crawlers/scrapers sociais e de busca pelo User-Agent (req-109 / BATCH-109).
  Parâmetros:
  - `$userAgent`: User-Agent da requisição ($_SERVER['HTTP_USER_AGENT']).
- `gestor_crawler_tokens_padrao(): array` — [linha 1041](../../../../../gestor/bibliotecas/gestor.php#L1041)
  Lista embutida de tokens de robô (req-109, ampliada no req-111 / CR-001).
- `gestor_crawler_tokens_extra(): array` — [linha 1115](../../../../../gestor/bibliotecas/gestor.php#L1115)
  Tokens adicionais definidos pelo operador em Ambiente → Configurações do Site (req-111 / CR-001).
- `gestor_crawler_tokens_normalizar(string $bruto): array` — [linha 1136](../../../../../gestor/bibliotecas/gestor.php#L1136)
  Converte o texto livre da configuração numa lista de tokens.
- `gestor_pagina_rota_sistema(string $caminho = ''): bool` — [linha 1166](../../../../../gestor/bibliotecas/gestor.php#L1166)
  Identifica páginas de sistema que NÃO devem receber scripts de rastreamento (req-109 / BATCH-109).
  Parâmetros:
  - `$caminho`: Caminho da página já normalizado (`$_GESTOR['caminho-total']` com barra final).
- `gestor_site_acesso_restrito_ativo(): bool` — [linha 1197](../../../../../gestor/bibliotecas/gestor.php#L1197)
  Acesso Restrito ao Site está ligado? (req-163 / BATCH-168)
- `gestor_site_acesso_restrito_perfis(string|array|null $bruto = null): array` — [linha 1218](../../../../../gestor/bibliotecas/gestor.php#L1218)
  Perfis (`id_usuarios_perfis`) autorizados pelo Acesso Restrito ao Site (req-163).
  Retorno: Lista de ids como string.
- `gestor_site_acesso_restrito_rota_isenta(string $caminho = ''): bool` — [linha 1256](../../../../../gestor/bibliotecas/gestor.php#L1256)
  Rotas que o Acesso Restrito ao Site NUNCA bloqueia (req-163).
  Parâmetros:
  - `$caminho`: Caminho da requisição (`$_GESTOR['caminho-total']`).
- `gestor_site_acesso_restrito_perfil_autorizado(string|int $perfilId, array $perfisAutorizados): bool` — [linha 1309](../../../../../gestor/bibliotecas/gestor.php#L1309)
  Decide se um perfil entra no site restrito (req-163).
  Parâmetros:
  - `$perfilId`: `id_usuarios_perfis` do usuário autenticado.
  - `$perfisAutorizados`: Saída de `gestor_site_acesso_restrito_perfis()`.
- `gestor_roteador_erro_terminal(int|string $codigo, mixed $caminho = ''): bool` — [linha 1459](../../../../../gestor/bibliotecas/gestor.php#L1459)
  Detecta o fallback terminal da rota de erro para impedir redirecionamento 404 -> 404.
  Parâmetros:
  - `$codigo`: Codigo HTTP em processamento.
  - `$caminho`: Caminho atual recebido pelo roteador.
- `gestor_roteador_pagina_status_http(mixed $caminho = ''): int|null` — [linha 1471](../../../../../gestor/bibliotecas/gestor.php#L1471)
  Retorna o status HTTP que deve ser preservado ao renderizar uma pagina de erro existente.
  Parâmetros:
  - `$caminho`: Caminho da pagina encontrada pelo roteador.
  Retorno: Status HTTP explicito ou null para paginas comuns.
- `gestor_pagina_301_registrar(int|string $id_paginas, string $caminho): bool` — [linha 1692](../../../../../gestor/bibliotecas/gestor.php#L1692)
  Registra um redirecionamento 301 de um caminho liberado por uma página (F10 do review 2026-08-15).
  Parâmetros:
  - `$id_paginas`: Id NUMÉRICO da página que liberou o caminho.
  - `$caminho`: Caminho antigo.
  Retorno: True quando uma linha foi inserida.
- `gestor_open_graph_tags(array $params = false): array` — [linha 1742](../../../../../gestor/bibliotecas/gestor.php#L1742)
  Monta as metatags OpenGraph do `<head>` (req-109 / BATCH-109).
  Parâmetros:
  - `$params['title']`: Título da página.
  - `$params['description']`: Descrição/resumo.
  - `$params['image']`: URL absoluta da imagem de compartilhamento.
  - `$params['url']`: URL canônica da página.
  - `$params['site_name']`: Nome do site.
  - `$params['type']`: Tipo OpenGraph (padrão `website`).
  - `$params['twitter']`: Emite também o par mínimo de Twitter Cards (padrão true).
  Retorno: Lista de tags `<meta …>`.
- `gestor_cookie_verificacao_desfecho(array $params = false): string` — [linha 2018](../../../../../gestor/bibliotecas/gestor.php#L2018)
  Decide o desfecho da verificação de cookie do navegador (req-111 / CR-001).
  Parâmetros:
  - `$params['crawler']`: Requisição identificada como robô.
  - `$params['tem_cookie']`: Já existe cookie de verificação ou de autenticação.
  - `$params['exigir_sessao']`: Fluxo que precisa PROVAR o cookie (login/cadastro).
  - `$params['caminho']`: Caminho da requisição corrente.
- `gestor_pagina_og_do_registro(array $pagina = Array()): array` — [linha 2043](../../../../../gestor/bibliotecas/gestor.php#L2043)
  Extrai os metadados OpenGraph gravados no registro da página (req-110 / BATCH-110).
  Parâmetros:
  - `$pagina`: Linha da tabela `paginas`.
- `gestor_meta_seo_tags(array $params = false): array` — [linha 2085](../../../../../gestor/bibliotecas/gestor.php#L2085)
  Monta as meta tags clássicas de SEO do `<head>` (req-112 / BATCH-112).
  Parâmetros:
  - `$params['keywords']`: Lista separada por vírgula.
  Retorno: Lista de tags `<meta …>`.
- `gestor_meta_keywords_normalizar(string|array $bruto): string` — [linha 2113](../../../../../gestor/bibliotecas/gestor.php#L2113)
  Normaliza a lista de palavras-chave digitada pelo usuário (req-112 / BATCH-112).
- `gestor_meta_seo_existe(string|array $html): bool` — [linha 2146](../../../../../gestor/bibliotecas/gestor.php#L2146)
  Detecta se um HTML já traz metatags de descrição/keywords próprias (req-112 / BATCH-112).
- `gestor_open_graph_existe(string|array $html): bool` — [linha 2164](../../../../../gestor/bibliotecas/gestor.php#L2164)
  Detecta se um HTML já traz metatags OpenGraph próprias (req-109 / BATCH-109).
  Parâmetros:
  - `$html`: HTML (ou lista de trechos) já enfileirado para o `<head>`.
- `gestor_pdf_viewer_detectar(string $html): bool` — [linha 2183](../../../../../gestor/bibliotecas/gestor.php#L2183)
  Detecta se um HTML de página usa o motor de exibição PDF.js (req-096 / BATCH-096).
  Parâmetros:
  - `$html`: HTML da página já montada.
- `gestor_pdf_viewer_assets(string $urlRaiz = '', string $versao = ''): array` — [linha 2212](../../../../../gestor/bibliotecas/gestor.php#L2212)
  Tags de inclusão dos assets do motor PDF.js (req-096 / BATCH-096).
  Parâmetros:
  - `$urlRaiz`: Raiz pública do projeto ($_GESTOR['url-raiz']).
  - `$versao`: Versão do sistema, usada para cache-bust.
  Retorno: Lista de tags <script>.
- `gestor_css_classes_usadas(string $html): array` — [linha 2231](../../../../../gestor/bibliotecas/gestor.php#L2231)
  Classes efetivamente usadas no markup (BATCH-144 / req-141).
  Parâmetros:
  - `$html`: HTML da página ou do recurso.
  Retorno: Lista de classes distintas, sem repetição.
- `gestor_css_classes_definidas(string $css): array` — [linha 2261](../../../../../gestor/bibliotecas/gestor.php#L2261)
  Classes definidas por uma folha de estilo (BATCH-144 / req-141).
  Parâmetros:
  - `$css`: CSS concatenado das folhas entregues.
  Retorno: Lista de classes distintas definidas.
- `gestor_css_classes_descobertas(string $html, string $css): array` — [linha 2288](../../../../../gestor/bibliotecas/gestor.php#L2288)
  Classes que o HTML usa e nenhuma folha define (BATCH-144 / req-141).
  Parâmetros:
  - `$html`: HTML entregue.
  - `$css`: CSS entregue.
  Retorno: Classes sem definição, em ordem estável.
- `gestor_css_classes_em_codigo(string $codigo): array` — [linha 2328](../../../../../gestor/bibliotecas/gestor.php#L2328)
  Classes de estilo embutidas em código PHP/JS (BATCH-144 / req-141).
  Parâmetros:
  - `$codigo`: Conteúdo de um arquivo PHP ou JS.
  Retorno: Classes distintas encontradas, em ordem estável.
- `gestor_css_procedencia_assinatura(array $params = false): string` — [linha 2407](../../../../../gestor/bibliotecas/gestor.php#L2407)
  Assinatura de procedência do CSS derivado (BATCH-144 / req-141 / CR-002).
  Parâmetros:
  - `$params['html']`: HTML autoral do recurso.
  - `$params['css']`: CSS autoral do recurso.
  - `$params['baseline']`: Cascata sob a qual o derivado foi gerado (CSS do layout).
  - `$params['compilador']`: Versão do Tailwind que gerou o derivado.
  Retorno: Assinatura versionada, ou string vazia quando não há autoria nenhuma.
- `gestor_css_compilador_versao(): string` — [linha 2446](../../../../../gestor/bibliotecas/gestor.php#L2446)
  Versão do compilador Tailwind vigente, para a assinatura de procedência (req-156).
  Retorno: Versão, ou string vazia quando o registro não está disponível.
- `gestor_css_procedencia_para_recurso(string $html, string $css, string $layout_id = '', string $tabela = 'paginas'): string` — [linha 2481](../../../../../gestor/bibliotecas/gestor.php#L2481)
  Par `campo=valor` da procedência, pronto para entrar num INSERT/UPDATE de recurso (req-141).
  Parâmetros:
  - `$html`: HTML autoral que está sendo gravado.
  - `$css`: CSS autoral que está sendo gravado.
  - `$layout_id`: Layout do recurso; vazio para layouts (eles SÃO a base).
  - `$tabela`: Tabela de destino, para checar a coluna.
  Retorno: Assinatura, ou string vazia.
- `gestor_css_procedencia_valida(string $assinaturaGravada, array $params = false): bool` — [linha 2528](../../../../../gestor/bibliotecas/gestor.php#L2528)
  O CSS derivado corresponde à autoria vigente? (BATCH-144 / req-141)
  Parâmetros:
  - `$assinaturaGravada`: Valor da coluna `css_source_hash`.
  - `$params`: Mesmas entradas de gestor_css_procedencia_assinatura().
  Retorno: true quando o derivado corresponde à autoria.
- `gestor_componente_ids_condicao($ids, $escape = null)` — [linha 2540](../../../../../gestor/bibliotecas/gestor.php#L2540)
  Monta a condição agrupada de IDs usada pela inclusão múltipla de componentes.
- `gestor_componente(array|false $params = false): string|array|false` — [linha 2574](../../../../../gestor/bibliotecas/gestor.php#L2574)
  Renderiza um componente HTML/CSS dinâmico.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['id']`: ID descritivo do componente (ou array de IDs).
  - `$params['id_componentes']`: ID numérico do componente (alternativa ao 'id').
  - `$params['modulo']`: Módulo específico (opcional).
  - `$params['return_css']`: Se true, retorna array ['html' => ..., 'css' => ...], senão string HTML.
  - `$params['modulosExtra']`: Módulos extras para busca de variáveis.
  - `$params['linguagem']`: Código do idioma (padrão: idioma atual).
  Retorno: HTML do componente ou array com HTML+CSS, ou false se não encontrado.
- `gestor_layout(array|false $params = false): string|array|false` — [linha 2808](../../../../../gestor/bibliotecas/gestor.php#L2808)
  Renderiza um layout HTML/CSS completo da página.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['id']`: ID descritivo do layout (ou array de IDs).
  - `$params['id_layouts']`: ID numérico do layout (alternativa ao 'id').
  - `$params['return_css']`: Se true, retorna array ['html' => ..., 'css' => ...], senão string HTML.
  - `$params['modulosExtra']`: Módulos extras para busca de variáveis.
  Retorno: HTML do layout ou array com HTML+CSS, ou false se não encontrado.
- `gestor_incluir_bibliotecas(): void` — [linha 3072](../../../../../gestor/bibliotecas/gestor.php#L3072)
  Inclui todas as bibliotecas do sistema.
- `gestor_incluir_biblioteca(string $biblioteca): void` — [linha 3099](../../../../../gestor/bibliotecas/gestor.php#L3099)
  Inclui uma biblioteca específica do sistema.
  Parâmetros:
  - `$biblioteca`: Nome do arquivo da biblioteca (sem .php).
- `gestor_variaveis(array|false $params = false): string|array` — [linha 3156](../../../../../gestor/bibliotecas/gestor.php#L3156)
  Obtém variáveis do sistema por módulo e idioma.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo do sistema (padrão: '_global_').
  - `$params['id']`: Identificador único da variável (obrigatório se não usar 'conjunto').
  - `$params['conjunto']`: Se true, retorna todas as variáveis do módulo.
  - `$params['padrao']`: Filtro de padrão regex para IDs (requer 'conjunto').
  - `$params['reset']`: Se true, força releitura do banco de dados.
  Retorno: Valor da variável, array de variáveis (se conjunto), ou string vazia.
- `gestor_variaveis_modulo_declarar(mixed $modulo): void` — [linha 3251](../../../../../gestor/bibliotecas/gestor.php#L3251)
- `gestor_variavel_modulo_interno($modulo): bool` — [linha 3258](../../../../../gestor/bibliotecas/gestor.php#L3258)
- `gestor_variavel_credencial($id, $valor): bool` — [linha 3274](../../../../../gestor/bibliotecas/gestor.php#L3274)
- `gestor_variavel_marcador_permitida(array $linha, array $modulos, callable $publico): bool` — [linha 3321](../../../../../gestor/bibliotecas/gestor.php#L3321)
- `gestor_variaveis_modulo_publico($modulo): bool` — [linha 3335](../../../../../gestor/bibliotecas/gestor.php#L3335)
- `gestor_variaveis_marcador_modulo($modulo, $id): string` — [linha 3444](../../../../../gestor/bibliotecas/gestor.php#L3444)
- `gestor_variavel_recusa_registrar(array $linha): void` — [linha 3454](../../../../../gestor/bibliotecas/gestor.php#L3454)
- `gestor_variaveis_globais(array|false $params = false): string|null` — [linha 3365](../../../../../gestor/bibliotecas/gestor.php#L3365)
  Obtém uma variável global específica do sistema.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['id']`: Identificador único da variável (obrigatório).
  - `$params['reset']`: Se true, força releitura do banco de dados.
  Retorno: Valor da variável ou NULL se não encontrada.
- `gestor_variaveis_alterar(array|false $params = false): void` — [linha 3481](../../../../../gestor/bibliotecas/gestor.php#L3481)
  Altera o valor de uma variável no banco de dados.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo do sistema da variável (obrigatório).
  - `$params['id']`: Identificador único da variável (obrigatório).
  - `$params['tipo']`: Tipo da variável: 'bool' ou outros (obrigatório).
  - `$params['valor']`: Valor que deverá ser alterado.
  - `$params['linguagem']`: Código do idioma (padrão: idioma atual).
- `gestor_redirecionar_raiz(): void` — [linha 3530](../../../../../gestor/bibliotecas/gestor.php#L3530)
  Redireciona para a página raiz do módulo atual.
- `gestor_reload_url(): void` — [linha 3561](../../../../../gestor/bibliotecas/gestor.php#L3561)
  Recarrega a URL atual.
- `gestor_csrf_rotas_identidade(): array<int,string>` — [linha 3582](../../../../../gestor/bibliotecas/gestor.php#L3582)
  Rotas públicas de identidade cujo formulário carrega um token CSRF de uso único.
  Retorno: Primeiros segmentos de caminho, sem barras.
- `gestor_csrf_destino_recarregamento(string $caminhoTotal, string|null $referer, string $urlRaiz): string` — [linha 3611](../../../../../gestor/bibliotecas/gestor.php#L3611)
  Destino de recarregamento limpo para a tela de erro de CSRF (req-125 / BATCH-127).
  Parâmetros:
  - `$caminhoTotal`: Caminho da requisição corrente, já sem o prefixo de idioma.
  - `$referer`: Conteúdo de `HTTP_REFERER`, se houver.
  - `$urlRaiz`: Raiz do gestor, com barra final e com idioma quando houver.
  Retorno: URL absoluta de destino ou '' quando indeterminado.
- `gestor_pagina_menu_icone_lucide_valido(string $nome): bool` — [linha 3670](../../../../../gestor/bibliotecas/gestor.php#L3670)
  Um nome é endereçável no catálogo do Lucide? (req-125 / BATCH-127)
  Parâmetros:
  - `$nome`: Valor já resolvido do ícone.
- `gestor_pagina_menu_icone_lucide_atributo(string $nome): string` — [linha 3690](../../../../../gestor/bibliotecas/gestor.php#L3690)
  Atributo `data-lucide` pronto para interpolação — ou string vazia (req-125 / BATCH-127).
  Parâmetros:
  - `$nome`: Valor já resolvido do ícone.
  Retorno: `data-lucide="…"` ou ''.
- `gestor_querystring_remover_variavel(string $queryString, string $removerVariavel = ''): string` — [linha 3708](../../../../../gestor/bibliotecas/gestor.php#L3708)
  Remove uma variável específica da query string.
  Parâmetros:
  - `$queryString`: Query string completa (formato: var1=val1&var2=val2).
  - `$removerVariavel`: Nome da variável a ser removida.
  Retorno: Query string processada sem a variável removida.
- `gestor_querystring_variavel(string $queryString, string $variavel = ''): string` — [linha 3737](../../../../../gestor/bibliotecas/gestor.php#L3737)
  Obtém o valor de uma variável específica da query string.
  Parâmetros:
  - `$queryString`: Query string completa.
  - `$variavel`: Nome da variável a buscar.
  Retorno: Valor da variável ou string vazia se não encontrada.
- `gestor_querystring_before_submit(string $fieldName = '_c2f_query_string_before_submit', string $default = ''): string` — [linha 3762](../../../../../gestor/bibliotecas/gestor.php#L3762)
  Recupera a query string antes do envio do formulário via campo hidden.
  Parâmetros:
  - `$fieldName`: Nome do campo hidden enviado pelo formulário.
  - `$default`: Valor padrão se o campo não estiver definido.
  Retorno: Query string enviada no formulário, sem o "?" inicial.
- `gestor_querystring(string $removerVariavel = ''): string` — [linha 3785](../../../../../gestor/bibliotecas/gestor.php#L3785)
  Obtém a query string atual da requisição.
  Parâmetros:
  - `$removerVariavel`: Nome da variável adicional a remover (opcional).
  Retorno: Query string processada.
- `gestor_redirecionar(string|false $local = false, string $queryString = '', bool $externo = false): void` — [linha 3866](../../../../../gestor/bibliotecas/gestor.php#L3866)
  Redireciona para um local específico.
  Parâmetros:
  - `$local`: Caminho de destino (false = usar sessão ou raiz).
  - `$queryString`: Query string adicional.
  - `$externo`: Se true, trata como URL externa (não adiciona url-raiz).
  Retorno: (executa exit após redirecionar)
- `gestor_redirecionar_montar_url(string $local, string $queryString = ''): string` — [linha 3920](../../../../../gestor/bibliotecas/gestor.php#L3920)
  Monta a URL de destino de um redirecionamento (req-173).
  Parâmetros:
  - `$local`: Destino já resolvido (interno ou externo).
  - `$queryString`: Query string a anexar, com ou sem `?`/`&` à frente.
  Retorno: URL final; sem query string, o destino sai intacto (nenhum `?` órfão).
- `gestor_texto_html(mixed $valor): string` — [linha 53](../../../../../gestor/bibliotecas/gestor.php#L53)
- `gestor_texto_sem_marcador(mixed $html): string` — [linha 63](../../../../../gestor/bibliotecas/gestor.php#L63)
- `gestor_json_script(mixed $valor): string` — [linha 76](../../../../../gestor/bibliotecas/gestor.php#L76)
- `gestor_data_hora_banco(int|string|false $epoch, string $formato = 'Y-m-d H:i:s'): string` — [linha 89](../../../../../gestor/bibliotecas/gestor.php#L89)
- `gestor_pagina_variaveis_globais(array|false $params = false): string` — [linha 3945](../../../../../gestor/bibliotecas/gestor.php#L3945)
  Substitui variáveis globais em HTML.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['html']`: HTML que será processado (obrigatório).
  Retorno: HTML com variáveis substituídas.
- `gestor_js_variavel_incluir(string $variavel, mixed $valor): void` — [linha 4040](../../../../../gestor/bibliotecas/gestor.php#L4040)
  Inclui uma variável JavaScript global na página.
  Parâmetros:
  - `$variavel`: Nome da variável JavaScript.
  - `$valor`: Valor da variável (será convertido para JSON).
- `gestor_componentes_incluir(array|false $params = false): void` — [linha 4070](../../../../../gestor/bibliotecas/gestor.php#L4070)
  Marca componentes para inclusão na página.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['id']`: ID do componente individual.
  - `$params['componentes']`: Array de IDs de componentes.
- `gestor_componentes_incluir_pagina(array|false $params = false): void` — [linha 4111](../../../../../gestor/bibliotecas/gestor.php#L4111)
  Renderiza componentes marcados na página.
  Parâmetros:
  - `$params`: Parâmetros da função (atualmente não utilizados).
- `gestor_cookie_emitir($nome, $valor, array $opcoes)` — [linha 4164](../../../../../gestor/bibliotecas/gestor.php#L4164)
  Distributed iframe cookies are host-only and partitioned by the embedding site.
- `gestor_cookie_is_secure(): bool` — [linha 4181](../../../../../gestor/bibliotecas/gestor.php#L4181)
- `gestor_sessao_iniciar()` — [linha 4203](../../../../../gestor/bibliotecas/gestor.php#L4203)
- `gestor_sessao_id(): int` — [linha 4258](../../../../../gestor/bibliotecas/gestor.php#L4258)
  Obtém ou cria o ID numérico da sessão no banco de dados.
  Retorno: ID numérico da sessão no banco de dados.
- `gestor_sessao_del(): void` — [linha 4342](../../../../../gestor/bibliotecas/gestor.php#L4342)
  Deleta a sessão atual do usuário.
- `gestor_sessao_variavel(string $variavel, mixed $valor = NULL): mixed` — [linha 4393](../../../../../gestor/bibliotecas/gestor.php#L4393)
  Obtém ou define uma variável de sessão.
  Parâmetros:
  - `$variavel`: Nome da variável de sessão.
  - `$valor`: Valor a ser armazenado (NULL para apenas leitura).
  Retorno: Valor da variável (em modo leitura) ou void (em modo escrita).
- `gestor_sessao_variavel_del(string $variavel): void` — [linha 4462](../../../../../gestor/bibliotecas/gestor.php#L4462)
  Remove uma variável específica da sessão.
  Parâmetros:
  - `$variavel`: Nome da variável a ser removida.
- `gestor_sessao_del_all(): void` — [linha 4495](../../../../../gestor/bibliotecas/gestor.php#L4495)
  Remove TODAS as sessões do sistema.
- `gestor_modulos_dados(string $modulo_id = ''): array|null` — [linha 4518](../../../../../gestor/bibliotecas/gestor.php#L4518)
  Pega os dados de um módulo.
  Parâmetros:
  - `$modulo_id`: ID do módulo.
  Retorno: Dados do módulo ou null se não encontrado.
- `gestor_pagina_higienizar_ativo()` — [linha 4551](../../../../../gestor/bibliotecas/gestor.php#L4551)
  Decide se o HTML entregue ao navegador deve sair higienizado (req-132).
- `gestor_html_higienizar($html)` — [linha 4590](../../../../../gestor/bibliotecas/gestor.php#L4590)
  Remove do HTML o que so interessa a quem escreveu o codigo (req-132).
- `gestor_js_higienizar($js)` — [linha 4696](../../../../../gestor/bibliotecas/gestor.php#L4696)
  Remove comentarios e indentacao de JavaScript (req-132, 2a rodada).
- `gestor_js_barra_inicia_regex($anterior)` — [linha 4801](../../../../../gestor/bibliotecas/gestor.php#L4801)
  Decide se uma `/` abre um regex literal ou e o operador de divisao (req-132).
- `gestor_pagina_higienizar_js_ativo()` — [linha 4819](../../../../../gestor/bibliotecas/gestor.php#L4819)
  Gate proprio para a limpeza do JavaScript (req-132, 2a rodada).
- `gestor_html_script_e_javascript($tagCompleta)` — [linha 4840](../../../../../gestor/bibliotecas/gestor.php#L4840)
  Diz se a tag `<script>` carrega JavaScript de verdade (req-132, 2a rodada).

<!-- c2f:extract:end -->

## Estado controlado, layouts por perfil e cookies

GestorState fornece gestor_get, gestor_set, gestor_has e gestor_contexto. A leitura prioriza a chave literal e depois resolve notação por pontos; a escrita bloqueia raiz-absoluta, url-raiz, linguagem-codigo e versao-num e registra auditoria. Isso não impede atribuição direta às superglobais: é proteção da fachada.

gestor_layouts_perfis_mapa normaliza JSON/objeto/array num mapa de perfil para layout, descartando entradas não escalares ou vazias. gestor_css_layouts_marcador emite IDs válidos, únicos e ordenados no comentário c2f-layouts; gestor_css_layouts_cobertos lê o marcador nos primeiros 2048 bytes do CSS.

gestor_cookie_emitir usa setcookie no modo comum. No modo distribuído exige transporte seguro e emite Path=/_distributed/, Secure, SameSite=None e Partitioned, com HttpOnly/Expires quando pedidos.

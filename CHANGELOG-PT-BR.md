# Registro de Mudanças (Changelog)

O formato é baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/),
e este projeto adere ao [Versionamento Semântico](https://semver.org/lang/pt-BR/).

## [Não Lançado]

### Changed
- `gestor_variaveis_alterar()` recebe o valor cru e faz o escape: quem escapava o valor antes da chamada deve parar (REQ-438).
- **Incompatível:** o PayPal usa só contas do cadastro de Gateways de Pagamento. As chaves `PAYPAL_*` do `.env` e o token de `admin-environment` não são mais lidos; continuam gravados. Quem usava esse modo precisa cadastrar a conta em Gateways **antes** de atualizar, senão o PayPal para de funcionar. Essa conta deve ser a padrão do PayPal, ou o Site deve ser atualizado junto: sem isso, o Site antigo deixa de receber os avisos dela na rota sem módulo (REQ-382).
- Conta PayPal sem `client_id` ou `client_secret` não pode ser configurada (REQ-382).
- Webhook do PayPal na rota sem módulo (`/_gateways/paypal/webhook`): aviso confirmado por conta que não é a padrão só chega a módulo que declara `hooks.plataforma_gateways_confere_conta` (REQ-382).
- **Incompatível para scripts:** `project:deploy` e `project:update-system` exigem `--confirmar-remoto` e o ID escrito no comando para todo projeto sem `local: true` (booleano) no `environment.json`, e param antes de compilar ou enviar qualquer coisa. O projeto padrão só é publicado quando é local; opção desconhecida, argumento a mais e `--project` sem valor são recusados. As tarefas do VS Code que alcançam servidor passam pelo `c2f` com a mesma regra (REQ-437).
- `--confirmar-remoto` não recebe valor em nenhum comando: `--confirmar-remoto=false` não confirma mais (REQ-437).
- **Incompatível para scripts:** `manager:update-all`, `manager:sync-files` e `db:update` só alcançam destino remoto com `--target=ID` escrito no comando e `--confirmar-remoto`; a flag sem `--target` é recusada, e um argumento solto não é mais ignorado (REQ-437).
- **Incompatível no `environment.json`:** um `devEnvironment` que publica por SSH ou pela API precisa de `"local": true` (booleano JSON); sem isso, esses comandos exigem `--target=__core__ --confirmar-remoto`. Pasta e Docker locais não mudam (REQ-437).
- `-confirmar-remoto`, `-project` e `-target`, com um traço só, são recusados pelos comandos com a trava remota (REQ-437).
- Os comandos com a trava remota recusam `--project`, `--target` ou `--confirmar-remoto` repetidos, `--project` junto de `--target` e qualquer um dos dois sem valor (REQ-437).
- **Incompatível para scripts:** `auth:cookie` (`auth:generate`), `update:core`, `update:rollback` e `update:resolve` exigem `--confirmar-remoto` e o ID do projeto escrito no comando para todo projeto sem `local: true` (booleano) no `environment.json`, e param antes de abrir conexão; projeto que não existe no arquivo é recusado mesmo com a flag. Ferramentas que executam `update:resolve` em projeto remoto, como a extensão do VS Code, também precisam enviar a flag; sem ela recebem a recusa, em JSON com `--json`. O `auth:cookie` também recusa, sem a confirmação, um `.env` que aponte para o banco de outra máquina (REQ-437, BL-171).
- `css:rebuild` recusa `--confirmar-remoto` sem `--project=ID` ou junto de `--gestor` (REQ-437, BL-171).

### Fixed
- Webhook do PayPal responde 503, para reenvio, quando o módulo falha, o banco não responde ou a assinatura não pôde ser conferida (REQ-382).
- A tela `/signin-2fa/` mostra por que o código ou a senha foi recusado (errado, já usado ou expirado), no fluxo comum e no de administrador (REQ-438).
- A versão dos assets ignora o fim de linha dos arquivos de texto: o mesmo arquivo recebe a mesma versão no Windows e no Linux (BL-171).
- O layout `pagina-simples-tailwindcss` deixou de vir vazio em inglês, o que deixava em branco páginas como `/en/pages-index-search/` (BL-172).
- Quando o banco recusa confirmar a mudança dos perfis liberados na API, o `.env` anterior volta e a gravação é informada como falha; se a conexão cai nessa hora, a gravação deixa de ser informada como sucesso (BL-172).
- Trocar o nome no perfil não gera mais avisos no log do PHP (REQ-439, BL-172).
- Na tela de variáveis, nome, descrição, grupo e valor aparecem como foram digitados, e Editar, Cancelar ou trocar o tipo não altera mais textos com `&`, `<` ou entidades HTML (REQ-439).
- A validade das chaves de API e o fim do bloqueio de acesso são mostrados no relógio do banco, como as outras datas da tela (REQ-439, BL-171).

### Security
- Um marcador `@[[…]]@` lê só texto de apresentação: variáveis globais, do módulo da página, dos módulos que ela usa e textos de projeto, plugin ou escritos no painel. O marcador recusado se comporta como variável inexistente e o log do PHP recebe `marcador de variável recusado`, com módulo e id e sem o valor. Se um texto antigo do seu site parar de aparecer, abra a variável no painel e salve com alguma alteração, no valor ou na descrição. A leitura no servidor não muda. A atualização é recomendada (REQ-439).
- Dado de registro sai sempre como texto nos campos de seleção, na listagem clássica, nas telas administrativas, nos avisos, nos e-mails de formulário, nos campos de formulário e atributos, nos campos ocultos que devolvem a query string e no JavaScript da página, por uma função única (`gestor_texto_html()`). Marcador dentro de `$_GESTOR['javascript-vars']` não é mais trocado (REQ-439).
- A leitura e a gravação de variáveis escapam id, módulo, idioma e valor no SQL; texto que não pode ser id não chega mais ao banco. A atualização é recomendada (REQ-438, P0).
- O termo da busca pública de páginas, o nome do usuário no painel, no histórico, na equipe, nas chaves de API e no título da aba, os campos dos envios de formulário e o id do registro vindo do pedido aparecem sempre como texto. A atualização é recomendada (REQ-438, P0).

## [3.3.0] - 2026-12-16

### Added
- Avatar de usuário nativo: galeria do `admin-arquivos` para quem tem acesso, upload seguro via GD para clientes, Gravatar SHA-256 como alternativa e remoção a qualquer momento; exibido na Topbar e na Editbar (REQ-364).
- Aba "Personalizações" em `/perfil-usuario/`: liga/desliga da Editbar (`editbar_ativa`, respeitado pelo `gestor.php`), Gravatar, largura, movimento reduzido, idioma e preferências do Dashboard (REQ-364).
- Logo Ícone e Favicon no `admin-environment` (`SITE_LOGO_ICON`, `SITE_FAVICON`), com o marcador `pagina#logo-icone-url` e o favicon injetado no `<head>` com fallback (REQ-369).
- Camada de movimento UI 3.0 sem dependências: tokens de movimento (`--c2fc-dur-*`, `--c2fc-curva-*`), `prefers-reduced-motion` global, transições de entrada e saída de `<dialog>`, gaveta, paleta e seletor, indicador deslizante FLIP e a API `c2fControles.movimento` (REQ-360).
- Lousa: seleção Transformer com 8 alças e rotação de objetos livres, snap magnético com guias (Alt desliga) e movimento pelo teclado com gravação adiada (REQ-361, REQ-362).
- Estados vazios com cenas SVG animadas (`window.c2fVazio`, estáticas com movimento reduzido) que distinguem base vazia de busca sem resultado, e pré-visualização viva na grade de modelos (REQ-361, REQ-362, REQ-365).
- Canal distribuído: transporte em lote `banco_distribuido_lote(queries[])` num único POST `/db` (deduplicação, blocos de 50, travas de tabela, fallback sequencial para sites antigos), cache de colunas por requisição em `banco_campos_nomes()`, memo de leituras determinísticas e cabeçalho `X-C2F-Dist-Db-Stats` com aviso de N+1 no log (`DISTRIBUIDO_DB_STATS`, `DISTRIBUIDO_DB_ALERTA_POSTS`) (REQ-370).
- Compilação Tailwind por recurso com worker Node persistente e pool paralelo (`--jobs`, `--tailwind-mode=auto|worker|cli`, `TAILWIND_JOBS`, `TAILWIND_MODE`), cache de varredura por thread e fila única na máquina (`TAILWIND_QUEUE`) (REQ-359).
- Camada de carregamento de navegação restrita ao iframe distribuído (capacidade `navloading`) (REQ-369; BL-093).

### Changed
- URL do distribuído sem `/distribuido/` quando o slug não colide com módulo local (o alias continua valendo) e spinner único no iframe (REQ-358).
- Iframe distribuído: altura pelo conteúdo com rolagem só no pai, diálogos na parte visível, sombra e carregamento imunes ao deslocamento da Editbar, handshake de capacidades (pai antigo segue como antes) e link para outro módulo do mesmo run aberto pelo pai (REQ-361, REQ-362).
- A dica UI 3.0 (`data-c2f-dica`) vira um balão flutuante único (`fixed`/popover) com colisão de viewport, oculto durante arraste ou com select aberto; dicas e `aria-label` bilíngues (PT-BR/EN) na topbar, na sidebar, nos componentes compartilhados, nos módulos do Core, em todos os switches do Core e nos seletores de cor (REQ-365, REQ-366, REQ-369).
- Editbar sem rolagem horizontal: a medição real compacta rótulos e recolhe ferramentas no menu `•••`, na barra principal e no modo Editar Página (REQ-363).
- Mobile (iPhone): Logo Ícone na Editbar e na Topbar abaixo de 640 px sem colidir com o `Ctrl+K`, dropdowns contidos na viewport e botão de fechar tocável na paleta de comandos (REQ-369).
- Indicador deslizante FLIP em todas as listas de abas, inclusive no Editor HTML (REQ-362), e selects UI 3.0 no menu do usuário da Topbar (REQ-366).
- Conexão com o banco aberta em `utf8mb4` (fallback `utf8`) e filtro Idioma das listagens com `data-c2f-select` (REQ-358).
- Envio de formulário com campo inválido escondido em aba fechada abre a aba e foca o campo (par da REQ-255 do Site).
- Addons do CodeMirror 5.65.20 (fold, autorefresh, simplescrollbars) servidos do vendor local, sem `cdnjs` (REQ-370).

### Fixed
- `atualizacoes_choques.diff` convertido para `utf8mb4` por migration idempotente, gravando emojis (REQ-358).
- Troca de etapa nas sequências do `forms` sem pulo de rolagem (REQ-358).
- Painéis "Adicionar elemento" e "Opções exibir" do Editor HTML voltam a ancorar no diálogo aberto do editor visual (regressão da REQ-357) (REQ-366).
- Furo da sombra distribuída arredondado para dentro do iframe, sem linha clara em DPR 1.1; o `Esc` da Lousa ignora modais `aria-modal` ocultos (REQ-361).
- Dicas acima da barra de abas e modal de configurações do widget sem corte nem vazamento de sombra sob a Editbar (REQ-365).
- Aspas cruas na dica do switch "Carregar mais", marcadores crus de "Selecionar todos" em `usuarios-perfis` e `equipe`, e transbordo do contorno de edição de widget a 375 px (REQ-363, REQ-366, REQ-369).
- URL do avatar montada na base absoluta, sem perder o protocolo nem levar o idioma (REQ-364).

### Security
- Endpoints do avatar: a galeria recusa `avatares/`, o upload recebe o prefixo `u<id>-`, o arquivo anterior só é apagado se nenhum outro usuário o usa, o id do usuário vem da sessão (403/401/400) e o modo Demo sem pasta de conteúdo responde 503 (REQ-364).

## [3.2.0] - 2026-12-15

### Added
- Servidor MCP remoto em `/_api/mcp/` (Streamable HTTP, sem estado): 6 ferramentas de leitura, 3 de escrita pelo `api-crud` e exclusão só lógica, com limite de taxa próprio (`API_MCP_RATE_LIMIT_*`), recusa de `Origin` estranho e auditoria sem argumentos nem token (REQ-356).
- Escopos por token de acesso pessoal (`read`, `write`, `mcp:read`, `mcp:write`, `mcp:delete`, `deploy`), cobrados no roteador da API; tokens antigos equivalem a `read+write+deploy`; atalho "Token para assistente de IA" no perfil do usuário (REQ-356).
- Catálogo de modelos de IA no `admin-ia`: modelos cadastrados por servidor, com padrão por servidor e host oficial obrigatório nos provedores oficiais (REQ-356).
- Navegação UI 3.0 no painel: subnavegação, trilha (breadcrumb), gaveta (drawer) e paleta de comandos `Ctrl+K`, inclusive com módulos distribuídos e dentro do iframe (REQ-352).
- Tokens de escala tipográfica UI 3.0 e guarda automática de conformidade nos módulos do Core (REQ-352).
- Bloqueio de indexação por domínio ou global (`robots.txt`, `X-Robots-Tag`, sitemap), logo do painel configurável e controles de `APP_ENV` e `MAIL_REDIRECT_TO` no `admin-environment` (REQ-355; BL-068, BL-046, BL-060).
- Cron com agenda (expressão ou hora), trava contra sobreposição e relógio único (REQ-355; BL-021).
- Tempo por etapa no CLI (`manager:update-all`, `project:update-all`, `project:deploy`, `resources:sync`, `css:rebuild`, `db:test`) (REQ-351).
- Opção `sdd.keep_menu` no `docs:build` (padrão `true`): com `false`, o grupo MDD sai do menu lateral gerado sem retirar páginas (REQ-357).
- Módulos distribuídos: a URL de navegação dentro do iframe passa a refletir na barra do site pai (histórico e voltar), e a reentrada com sessão perdida é sinalizada ao pai (REQ-354; BL-071, BL-067).

### Changed
- Modais compartilhados do Core (editor HTML, editor visual, prompts de IA e pré-visualização de página) migrados de `.ui.modal` para `<dialog>` nativo, com adaptador compatível com `$.fn.modal` e a nova API `c2fControles.modal` (REQ-357).
- Conformidade UI 3.0 nos módulos do Core, com `<select>` blindado contra o vazamento da caixa nativa (REQ-352).
- A etapa de banco do atualizador do CLI roda em subprocesso isolado, com leitura de saída que não trava no Windows (REQ-355; BL-066).
- Carregamento coordenado e dica de borda no iframe distribuído; listagem implícita na raiz do módulo delegado (REQ-354).

### Fixed
- `comunicacao.php` respeita `EMAIL_SECURE` (`tls`/587, `ssl`/465, `none`) (REQ-355; BL-020).
- `configuracao` recusa POST truncado por `max_input_vars` (REQ-355; BL-022).
- Widget `forms` resolve `option-choice`, `option-select` e `password-toggle` a partir dos blocos-modelo do formulário; mesma correção no `forms-search` (REQ-357).
- Rota `acao` do `admin-plugins` chamava função inexistente; agora segue o fluxo legado (REQ-354).
- Domínio primário do OAuth com fallback só para host público e sem laço de redirect atrás de proxy TLS (REQ-354; BL-059).
- Carrossel do `galleries` sem transbordo da imagem (REQ-354; BL-069).
- Demo no navegador (PHP-WASM) volta a iniciar: o pacote passa a levar `site-noindex.php` e `site-logo.php`, exigidos pelo `gestor.php` desde a REQ-355.

### Security
- Auditoria de segurança do Core com correções de autenticação, CSRF, SQL injection e XSS em bibliotecas, API, cadastro e módulos administrativos (REQ-353).
- Operações que alteram estado passam a exigir POST (405 com `Allow: POST`); pode afetar integrações que chamavam por GET (REQ-353).
- Limite de tentativas no 2FA (`AUTH_2FA_MAX_ATTEMPTS`, padrão 5; 0 desliga) (REQ-353).
- TLS verificado no atualizador (`ATUALIZACOES_CA_BUNDLE`), nos plugins (`PLUGINS_CA_BUNDLE`) e estrito nos scripts e cliente de deploy pela API (REQ-353, REQ-354, REQ-355; BL-081).
- `url_redirect` do OAuth validado, com `OAUTH_REDIRECT_ALLOWLIST` opcional (REQ-354).
- Ações sensíveis do `admin-comunicacao` restritas a administradores (REQ-354).
- Token na URL da API responde 400; provedores de IA compatíveis bloqueiam loopback, link-local, metadados e NAT64 (REQ-356).

## [3.1.9] - 2026-12-12

### Added
- Widgets `forms` em sequência: várias instâncias formam um fluxo na mesma página ou em páginas encadeadas (`sequence_group`, `step`, `total_steps`, `next_step`, `next_url`), com o token da sequência guardado na sessão; `omit_fields` e `submit_label` por instância (REQ-349).
- Gancho de cadastro OAuth: `oauth_authenticate_code` devolve `email_verified` e o callback aplica o filtro `perfil-usuario/oauth.usuario-novo`, vinculando só a uma conta ativa com o mesmo e-mail (REQ-349).

## [3.1.8] - 2026-12-10

### Added
- Filtro global de idiomas ("Todas as línguas" / idiomas ativos) e coluna Idioma nas listagens administrativas dos módulos multilíngues, com persistência da preferência (REQ-347).
- Editar e clonar registros de outro idioma via parâmetro explícito `?record_lang=<lang>` (validado pela allowlist de idiomas ativos) sem trocar o idioma do painel administrativo, com aviso UI 3.0 no topo do formulário, propagação via prefilter AJAX e suporte às rotas `edit/` e `clone/` nos módulos do Core (REQ-348).

## [3.1.7] - 2026-12-10

### Fixed
- Páginas públicas de módulos distribuídos no Central, como contato e assinatura, voltam a abrir para visitantes, inclusive seus handlers AJAX públicos. Rotas administrativas mantêm o bloqueio 403 fora de perfil autorizado ou contexto distribuído validado (REQ-346).
- Atualizações de recursos preservam as datas de criação e modificação quando a fonte as omite; republicar conteúdo inalterado não muda mais a cronologia de publicação (REQ-345 / BL-052).

### Changed
- O arquivamento de memória suporta pastas recursivas, originais preservados separados de sínteses compactadas e catálogo de pastas temáticas (REQ-341).

## [3.1.6] - 2026-12-09

### Added
- Mercado Pago: troca do cartão de uma assinatura (`mercadopago_assinatura_trocar_cartao()`, envia só o token de uso único) e leitura do cartão vigente (`mercadopago_assinatura_cartao()`: bandeira pela assinatura; últimos 4 dígitos, validade e titular só quando o último pagamento usou o mesmo cartão) (`REQ-343`).

### Fixed
- A atualização de banco por SSH não carrega mais o `.env` de uma pasta de teste: o runner remoto exporta `SERVER_NAME` a partir da `url` do projeto, e o fallback do `.env` ignora pastas `*.invalid` e prefere a que declara `DB_DATABASE` (`REQ-344`).
- O iframe do módulo distribuído não perde mais o contexto ao fim do tempo de sessão enquanto está em uso: o cookie de sessão do canal acompanha a atividade, e a rota de renovação do CSRF responde `401` em JSON (`DISTRIBUTED_CONTEXT_EXPIRED`, com o endereço de reentrada do cliente quando conhecido) em vez de `401` vazio ou redirecionamento para outra origem (`REQ-344`).

## [3.1.5] - 2026-12-08

### Added
- Modo Demo: banco SQLite descartável por visitante com recuperação pelo IndexedDB e barra Demo, o Gestor rodando no navegador com PHP-WASM e ponte assinada para módulos `central-module`, e exportação e importação seletivas de pacotes `.c2fdemo` (`REQ-332`).

### Changed
- O overlay distribuído e o projeto passam a ter camadas de autoria separadas. O overlay não sobrescreve mais o `config-project.php` nem os recursos do projeto, e as rotas públicas distribuídas usam o layout público do projeto (`REQ-342`).

### Fixed
- O overlay parcial é preservado, e os layouts do site com login continuam funcionando depois do overlay (`REQ-342`).

## [3.1.4] - 2026-12-08

### Added
- Assinaturas recorrentes do Mercado Pago pela Preapproval API: criar (com token do cartão ou `init_point` hospedado), consultar, cancelar, pausar, reativar e alterar o valor. O gateway declara `supports_recurring`, que `recurring=false` desliga (`REQ-340`).
- Os webhooks `subscription_preapproval` e `subscription_authorized_payment` viram eventos canônicos de assinatura. Cada um é confirmado buscando o recurso com as credenciais do próprio gateway antes de ser aceito. O pagamento avulso não mudou (`REQ-340`).

## [3.1.3] - 2026-12-08

### Changed
- Os links do painel distribuído usam o domínio do cliente, inclusive com o botão do meio e em novas abas. O fundo dos modais cobre o painel ao redor, e o iframe usa `aria-label` (`REQ-338`).

### Fixed
- O seletor distribuído carrega os arquivos do cliente e usa um único fundo modal. O painel incorporado não renderiza o iframe do widget de idioma, que o navegador bloqueava com `X-Frame-Options` (`REQ-339`).

### Security
- O SQL distribuído usa um scanner linear de tabelas sem PCRE. As consultas são bloqueadas quando o roteamento distribuído não pode ser verificado, e o canal assinado aceita até 4 MB de SQL e envelopes de 8 MB com gzip (`REQ-337`).

## [3.1.2] - 2026-12-04

### Added
- Painel Conn2Flow Premium: exibe o plano assinado e a ação "Desconectar", que pausa todos os painéis distribuídos da instalação até um administrador reconectar (`REQ-334`).

### Changed
- A conexão dos módulos distribuídos passa a pertencer à instalação. O bundle de acesso/renovação fica cifrado (AES-256-GCM, `MODULO_DISTRIBUIDO_SECRET`) no banco do cliente, é renovado sob trava por instalação e sobrevive ao logout local, à troca de usuário, a outros navegadores e à expiração da sessão PHP. Só "Desconectar" ou a recusa do Central a encerram (`REQ-336`).
- O seletor de arquivos e imagens dentro de um módulo distribuído abre o `admin-arquivos` do próprio cliente e grava a URL pública do cliente (`REQ-335`).

### Fixed
- A moldura distribuída segue o layout Tailwind do cliente, as permissões por perfil redirecionam para uma página permitida com o alerta de acesso negado e a tela de envio de arquivos recebeu o acabamento final da UI 3.0 (`REQ-334`, `REQ-184`).

## [3.1.1] - 2026-12-03

### Added
- Gerencie o parque de domínios e escolha o domínio primário em `/admin-environment/` (`SITE_PARKED_DOMAINS` e `SITE_PRIMARY_DOMAIN`). Os domínios da instalação em `/autenticacoes/` ficam protegidos contra remoção pelo painel. O domínio primário é usado na resolução de URLs externas e do OAuth, e os cookies usam o host da requisição (`REQ-327`).

### Changed
- Todos os controles de `/admin-environment/` seguem a UI 3.0 (`c2fc-*`) em português e inglês (`REQ-328`).

### Fixed
- Os selects de limpeza de HTML em inglês agora têm paridade com seus equivalentes em português (`REQ-328`).

### Security
- Escape de `HTTP_USER_AGENT` antes da gravação em `usuarios_tokens` e `oauth2_tokens`, e validação estrita das faixas CIDR em `TRUSTED_PROXY_IPS` (`REQ-327`, P0).

## [3.1.0] - 2026-12-03

### Added
- Módulos distribuídos (`REQ-315`/`REQ-316`/`REQ-319`): moldura universal no site do cliente, login oficial e portal da conta dentro da moldura, menu e Dashboard do plano com os nomes dos grupos, hooks genéricos em `usuarios-perfis` para módulos e operações externos, escopo delegado e fallback de sessão no protocolo.
- Login social (`REQ-321`/`REQ-322`): guias passo a passo de Google e Meta no `admin-environment`, teste de conexão, provedores sociais primeiro no `/signin/` e coluna de e-mail do usuário em `/usuarios/`.
- Exclusão de dados do usuário para LGPD e Meta (`REQ-323`): instruções públicas em `/exclusao-de-dados/` e `/en/data-deletion/` com recibo sem dados pessoais, autoatendimento em `/perfil-usuario/` que protege o último admin, callback assinado `POST /_api/auth/meta-data-deletion` e hooks `usuario.excluir-dados`.
- O login social dentro da moldura do módulo distribuído abre uma janela do Central e volta à moldura por códigos de uso único, `postMessage` e consulta periódica (`REQ-325`). "Faça seu cadastro" abre em nova aba a partir da moldura.
- `usuarios_tokens.metodo_login` (migration `20261203140000`): as sessões registram como entraram (senha, código por e-mail, Google, Meta, cadastro, distribuído, com `+2fa`), e os cartões de Sessões & Dispositivos mostram o método e o selo 2FA (`REQ-326`).
- `TRUSTED_PROXY_IPS` (IP ou CIDR) lista os proxies reversos cujo `X-Forwarded-For` / `CF-Connecting-IP` identifica o cliente.

### Changed
- O pipeline do Core resolve o transporte sem depender do Docker: HestiaCP por SSH, Docker ativo ou API remota, com `--target` (`REQ-314`).
- Grupos de módulos reorganizados, com filtro em tempo real e hooks por módulo em `/usuarios-perfis/` (`REQ-320`).
- A troca de idioma pareia as páginas por `id` e resolve slugs traduzidos e `hreflang`, conservando a origem da instalação (`REQ-324`).
- O alternador de método do `/signin/` é um controle segmentado de `<button>` com estado ativo e `aria-selected` (`REQ-325`).

### Fixed
- A Editbar não compensa mais o deslocamento da barra duas vezes, e as `tailwind_dependencies` dos layouts chegam de forma transitiva aos bundles das páginas (`REQ-313`).
- Acesso direto a módulos distribuídos no Central bloqueado para contas de clientes (`REQ-317`, segurança).
- Moldura distribuída: login sem cabeçalho e rodapé, espaçamento e largura consistentes, e a barra superior fecha com clique dentro da moldura (`REQ-318`).
- OAuth: recusas de renovação são distinguidas e preservadas no transporte HTTP; selects do `c2fControles` funcionam dentro de modais (`REQ-320`) e com a Editbar (`REQ-321`).
- As sessões não mostram mais "IP desconhecido": `ip_get()` só lê headers de encaminhamento atrás de proxy confiável, reconhece loopback (`127.0.0.0/8`, `::1`) e cai no `REMOTE_ADDR` em vez de `null` (`REQ-326`).

## [3.0.21] - 2026-12-01

### Added
- Gerencie os idiomas ativos (`LANGUAGES`) na aba Configurações de Linguagem do `admin-environment`. A lista combina os idiomas já configurados com os registros dos arquivos `resources.map.php` disponíveis no Core e no projeto. O rótulo usa `language-label-<código>`, depois o nome no mapa e, por último, o código.

### Changed
- A interface e o servidor mantêm ativo o idioma padrão (`LANGUAGE_DEFAULT`). Ao salvar, o Gestor valida o `.env` atualizado com o parser do Dotenv e substitui o arquivo de forma atômica sob trava exclusiva com `flock`.
- `gestor/config.php` e `gestor/gestor.php` compartilham a normalização de códigos de idioma por meio de `gestor/bibliotecas/idiomas.php`, mantendo o seletor, os cookies de preferência e o roteamento multilíngue consistentes.
- Sincronização das skills canônicas do MDD e atualização do checklist de ativação de idiomas.

## [3.0.20] - 2026-11-26

### Added
- As abas da interface 3.0 (`data-c2f-abas`) quebram linha em vez de rolar para o lado. Abaixo de 640 px, grupos com três ou mais abas mostram um seletor compacto de seção com o nome e o ícone da aba ativa. Escolher uma opção clica na aba original, então os eventos dos módulos e a aba lembrada continuam funcionando. Para desligar, use `data-c2f-abas-sem-seletor-mobile`.
- Janelas `<dialog>` modais e gavetas fecham com um clique no fundo. Uma seleção de texto arrastada de dentro do diálogo não o fecha, diálogos abertos com `show()` não são afetados e `data-c2f-sem-fechar-fora` desliga o comportamento.

### Changed
- `c2fControles.aviso` passa a ser o aviso (toast) único da interface 3.0: ícone por tipo, mensagem repetida substitui a anterior, no máximo três na tela, tempo pausado ao passar o mouse e exibição por cima de um `<dialog>` modal aberto.
- Os estilos dos controles ficam restritos aos seus contêineres, e regras genéricas de módulos como `button { background: … }` deixam de sobrescrever o seletor de abas e o botão de fechar do aviso.

## [3.0.19] - 2026-11-26

### Added
- O seletor de arquivos `admin-arquivos` aceita provedores com escopo próprio pelo gancho `admin-arquivos/provider.request`. Quando aberto sem provedor, usa a lista padrão de arquivos.
- As abas da interface 3.0 lembram a aba ativa durante a sessão do navegador. Uma aba indicada pela URL tem prioridade sobre a seleção salva.

### Fixed
- Atualizações de projeto por `/_api/project/update` e pelo atualizador do sistema passam a publicar `public_html/dist/` e seu manifesto no servidor de destino, sem precisar de SSH ou de um comando adicional no destino. O CLI usa a mesma biblioteca PHP de publicação, e arquivos ausentes na origem são preservados.

## [3.0.18] - 2026-11-24

### Added
- Gateways de Pagamento Plug-and-Play (`REQ-301` / `BATCH-310`): biblioteca `mercadopago.php`, contrato universal `pagamentos-gateways.php` (prioridade, parcelamento, modos de renderização, sincronização, reembolso) e ponte canônica em `plataforma-gateways.php`; toggle de e-mail genérico por formulário (`"email": {"enabled": false}` / `enviarEmail => false`) em `formulario.php`.
- Mercado Pago na Orders API v1 (`REQ-305` / `BATCH-314`): cartão (parcelado), Pix e reembolso via `/v1/orders`; webhook `type=order` validado por HMAC e resolvido por `GET /v1/orders` autenticado.
- Evolução da Mensageria (`REQ-304` / `BATCH-313`): `MAIL_REDIRECT_TO` (travado fora de ambiente não produtivo), `AltBody` automático e timeout, tabela multi-canal `comunicacao_mensagens` com contrato `comunicacao.drivers`, fila híbrida com rate limit e retry exponencial via `admin-cron` e novo módulo `admin-comunicacao` (histórico, preview, reenvio e configurações).
- SEO (`REQ-303` / `BATCH-312`): `<link rel="canonical">` no head, `og:image:width/height/type` lidos do arquivo local, `og:url` = canonical, etapas de fluxo e páginas de token fora do sitemap, docs da memória sem links privados.
- Editbar / Site Toolbar (`REQ-302` / `BATCH-311`): medição dinâmica da altura real da barra e deslocamento do layout principal e de elementos `fixed`/`sticky` no topo.

### Fixed
- Senha SMTP não vaza mais para o log nem para o payload persistido (`REQ-304`).
- Preview de e-mail do `admin-comunicacao` troca `src="cid:..."` por `data:` URI da imagem original embutida, e a logomarca deixa de aparecer quebrada no iframe (`REQ-304`).
- Mutações da fila exigem POST + CSRF e as reservas da fila são serializadas por trava MySQL (`REQ-304`).

### Notes
- A Equipe (`REQ-297`) já foi publicada na 3.0.16 e integra esta linha.

## [3.0.17] - 2026-11-05

### Added
- Controles de UI 3.0 Tematizáveis por Projeto (`REQ-300` / `BATCH-308`): tokens CSS de ação em `controles.css` (`--c2fc-acao*`) permitindo tematização de cores de ação, foco e anéis sem sobreposição manual. Adicionado suporte a diálogos sobrepostos dentro de `<dialog>` (top-layer) em `c2fControles.dialogo`, inclusão automática de controles por layout de projeto (`$_GESTOR['project-controles-layouts']`), container de painel customizável (`c2f-painel-pagina`) e substituição de layout por página (`$_GESTOR['project-paginas-layout']`).
- Calendário Interativo e Selects Dinâmicos AJAX (`REQ-300` / `BATCH-309`): novo controle `c2fControles.calendario` para campos de data com navegação por teclado e destaque de dias disponíveis (`BL-050`), busca remota híbrida com debounce para selects com muitas opções (`BL-048`), e substituição de confirmações nativas por modais de diálogo no `admin-cron` e `admin-environment` (`BL-049`).

## [3.0.16] - 2026-11-05

### Added
- Gestão de Equipe e Sub-usuários (`REQ-297`, `REQ-298`, `REQ-299` / `BATCH-305`, `BATCH-306`, `BATCH-307`): novo módulo canônico `equipe` e aba Equipe no perfil de usuário permitindo às contas titulares gerenciar membros com perfis próprios e permissões dedicadas. Adicionada coluna `id_usuarios_pai` em `usuarios` e cota `max_sub_users` em `usuarios_perfis`, além do helper canônico `usuario_organizacao_id()`. Inclui CRUD completo de membros, redefinição de senha, modais de confirmação e interface responsiva para dispositivos móveis.
- Bloqueio em Cascata por Assinatura (`REQ-299`): propagação automática de bloqueio de conta titular (status inativo ou assinatura vencida/cancelada) para todos os sub-usuários da equipe em sessões web, autenticação/renovação OAuth e tokens pessoais.

### Fixed
- Ícones de Menu (`REQ-299`): consulta ao mapa de compatibilidade Fomantic-para-Lucide antes do retorno rápido para classes de palavra única, garantindo renderização correta de ícones legados no menu do painel.
- Catálogo de Widgets: correção da coluna `nome` do template no catálogo de registros (`html-editor.php`).
- Fixture de Teste de Upload (`REQ-296` / `BATCH-304`): substituição de fixture heurística por arquivo inofensivo, prevenindo falsos positivos do Windows Defender em testes locais.

## [3.0.15] - 2026-10-21

### Changed
- Documentação (`REQ-292`): o `c2f docs:build` publica a memória de engenharia do core (`memory/`, MDD) em `/docs/mdd/` (configurável por `sdd.slug`), mantendo os ids `docs-sdd-*` das páginas. As memórias de engenharia e os `index.md` derivados do `mdd index` ficam fora da publicação. As notas da série 3.0 entraram no What's New.

### Fixed
- Sincronização de recursos (`REQ-292`): quando a sincronização muda o `caminho` de uma página existente, o caminho antigo vai para `paginas_301`, como o painel já fazia. Mudar o endereço de uma página pelo recurso não deixa mais o link antigo em 404.
- Atualizações do Painel (`REQ-286` / `BATCH-295 r3`): permite manter choques legados pendentes no arquivo de controle de migrações (`db/.c2f-migrations-*.json`) e resolvê-los como superados.

## [3.0.14] - 2026-10-20

### Fixed
- Assets Estáticos e Sincronização do Dist (`REQ-289` / `BATCH-297`): ressincronização automática dos assets de `public_html/dist/` (`.manifest.json`) a cada atualização de sistema (via CLI e painel) e deploy de projeto via API. Quando fontes minificados (`.min.js`, etc.) mudam em um release, a função `instalacao_dist_ressincronizar()` detecta as alterações, regrava os arquivos da pasta pública e renova os tokens de cache (`?v=`), garantindo que os navegadores recebam os scripts novos sem depender de execução manual de `assets:publish`.

## [3.0.13] - 2026-10-20

### Fixed
- Atualizações do Painel e Interface de Choques (`REQ-286` / `BATCH-295 r2`): regeneração dos JS minificados (`admin-atualizacoes.min.js`, `admin-categorias.min.js`) garantindo que as ações em lote e controles de modais cheguem aos ambientes de produção; adicionado teste de guarda de CI `MinifyDerivadosReq286Test` para falhar o build caso algum `.min.js` fique defasado.
- Interface do Painel de Atualizações (`REQ-286` / `BATCH-295 r2`): paginação, filtros e decisões em lote na lista de choques agora atualizam o conteúdo dinamicamente sem recarregar a página inteira, mantendo a aba ativa, a rolagem e o badge numérico de pendências em tempo real.
- Deploy e API (`REQ-286` / `BATCH-295 r2`): a rota de deploy de projeto na API agora eleva o `wait_timeout` da sessão de banco, prevenindo quedas de conexão do Gestor no meio do deploy em servidores MariaDB/MySQL com timeout curto.
- Roteador e Performance do 404 (`REQ-288` / `BATCH-296`): eliminação de atraso de ~6 s em URLs inexistentes antes do redirecionamento para `/404`. A verificação de página em outro idioma agora consulta apenas o ID pelo índice composto `(language, caminho)` sem carregar colunas pesadas de HTML/CSS do banco, acelerando o roteamento do 404 de ~7,8 s para ~26 ms.

## [3.0.12] - 2026-10-20

### Added
- Atualizações do Painel e Gestão de Choques (`REQ-286` / `BATCH-295`): decisões em lote (manter todos / sobrescrever todos) para choques pendentes com confirmação em modal, lista de choques paginada e auto-resolução de choques superados entre entregas.

### Fixed
- Atualizações do Painel e Gestão de Choques (`REQ-286` / `BATCH-295`): eliminação de choques falso-positivos ao tratar artefatos de sistema (`vendor/`, `db/data/`, `*.min.js`, `*.precompiled.css`, manifestos de assets) e o `config.php` do core como de posse da sua respectiva camada, gravando overrides como resolvidos automaticamente; desconsideradas diferenças exclusivas de quebra de linha CRLF/LF; exclusão de arquivos de cache de migração dos manifestos de entrega; conversão da tabela `atualizacoes_choques` para utf8mb4 e registro resiliente de falhas de inserção de choque em log.

## [3.0.11] - 2026-10-20

### Fixed
- Deploy e Instalação (`REQ-285` / `BATCH-294 r2`): corrigido erro HTTP 500 no `project:deploy` ao registrar muitos choques de arquivos em servidores com limite estrito de memória no PHP-FPM. A função `instalacao_choques_registrar()` agora grava os choques de forma transmitida (streaming) um a um atomicamente, sem carregar todos os diffs em memória, registra os choques antes de gravar o manifesto (abortando o manifesto em caso de falha para não mascarar arquivos pendentes), eleva a memória da etapa de arquivos da API para 1 GB e remove o zip temporário do pacote de entrega.

## [3.0.10] - 2026-10-20

### Fixed
- Atualizador pelo painel (`REQ-285` / `BATCH-294`): corrigida a etapa de banco de dados que lia os seeds de `db/data` do projeto em vez dos dados entregues pelo core, o que causava a desativação/retirada incorreta de 4.637 registros do core (incluindo a própria tela de `admin-atualizacoes`) e erro 404 no finalize. Implementada a função `instalacao_core_dados_dir()` para carregar os dados entregues pelo core a partir dos backups em caso de choque de arquivos.
- Atualizador pelo painel (`REQ-285` / `DEC-136`): registros e arquivos retirados agora são preservados por padrão como choques pendentes ("retirado") em vez de removidos/desativados sumariamente, exigindo confirmação explícita (`--confirmar-retirada`) para exclusão.
- Atualizador pelo painel (`REQ-285`): a etapa web `finalize` agora recebe os mesmos limites de tempo e memória (`atualizacoes_web_recursos()`) e guarda de liberação de trava das etapas anteriores, além de exibir o código HTTP exato no log da interface em caso de falha.

## [3.0.9] - 2026-10-20

### Added
- Motor Canônico de CRUD RESTful para Módulos (`REQ-283`): nova biblioteca `api-crud.php` expondo operações REST padronizadas (listar, ler, criar, atualizar, excluir, alternar status e clonar) para módulos configurados com `api.crud` no `{modulo}.json`. Inclui allowlist de campos para leitura e gravação, validação rigorosa de RBAC exigindo vínculo base em `usuarios_perfis_modulos` além da operação, concorrência otimista (HTTP 409 em conflito de versão), validação atômica de persistência e internacionalização completa via `gestor_variaveis` (pt-br/en). Habilitado para `admin-categorias`.

### Fixed
- Deploy e Instalação: o diff de choque no manifesto de instalação agora impõe limite de segurança por tamanho antes da leitura, prevenindo estouro de `memory_limit` (HTTP 500) no `project:deploy` ao comparar arquivos gigantes de seeds (`REQ-284`).
- Compilação Tailwind: cache por recurso agora é portável entre pastas, worktrees e letras de unidade (prefixo relativo `gestor:/core:`). A varredura automática de layouts e bundles agora exclui `db/data/`, `logs/`, `backups/`, `temp/`, eliminando classes mortas no CSS e acelerando a compilação de minutos para segundos (`REQ-284`).
- Compilação de Recursos: recursos de texto em `atualizacao-dados-recursos.php` agora têm quebras de linha normalizadas em LF, evitando falsos positivos de alteração de versão no git por checkouts CRLF (`REQ-284`).

## [3.0.8] - 2026-10-16

### Fixed
- Deploy: o transporte rsync via SSH agora garante a gravação dos arquivos com o usuário e grupo de destino (`--chown`) mesmo em conexões autenticadas como root (`REQ-281`).
- Atualizador pelo painel: liberação do `deploy.lock` sempre que uma etapa web do atualizador retornar erro, não apenas em erros fatais do PHP (`REQ-280`).
- Atualizador pelo painel: detecção de processos donos mortos da trava via `posix_kill($pid, 0)` quando `/proc` for inacessível sob restrições de `open_basedir` do PHP (`REQ-280`).

## [3.0.7] - 2026-10-15

### Fixed
- Atualizador pelo painel: prevenção de queda da conexão de banco em servidores com `wait_timeout` curto (`REQ-279`). A sessão PDO de atualização e a conexão do gestor durante as etapas web agora elevam seu `wait_timeout` de sessão para pelo menos 8 horas (exclusivo da sessão, sem alterar configuração global), prevenindo erros `2006 MySQL server has gone away` durante leituras extensas de JSON após as migrações.

## [3.0.6] - 2026-10-15

### Fixed
- Atualizador pelo painel: entrega garantida dos arquivos do próprio atualizador mesmo com manifesto desatualizado (`REQ-278`). Ao aplicar atualizações pelo painel, os arquivos vitais do atualizador do core (`controladores/atualizacoes/`, `modulos/admin-atualizacoes/`, `deploy-lock`, `db-data`, `instalacao-*`, `atualizacoes-*`) agora são sempre entregues e atualizados quando a nova versão diferir, impedindo a execução de rotinas antigas nas etapas subsequentes e preservando a cópia anterior no snapshot de entrega.

## [3.0.5] - 2026-10-15

### Fixed
- Atualizador pelo painel: prevenção de trava órfã e exaustão de memória na sincronização do sistema (`REQ-277`). Registra manipuladores de encerramento nas etapas web (`start`, `deploy`, `db`) para liberar o `deploy.lock` automaticamente em caso de erro fatal, eleva o `memory_limit` para pelo menos 1 GB durante as etapas pesadas, detecta processos donos mortos no Linux (`/proc`), e adiciona opção na interface para destravar o painel e tentar novamente com segurança.

## [3.0.4] - 2026-10-15

### Added
- Visibilidade de páginas e links diretos privados (`REQ-275`): `admin-paginas` e `publisher-pages` agora oferecem controle de visibilidade pública (padrão) ou acesso exclusivo via link direto privado (`?acesso=<hash>`). Páginas não visíveis são omitidas do sitemap e widgets de índice, respondem 404 para visitantes comuns, liberam a navegação na sessão com o link válido e para administradores, e contam com regeneração de link em um clique.
- Acesso Restrito ao Site: passe de navegador confiável para navegação anônima (`REQ-274`). Permite que administradores autorizem o navegador atual diretamente em `admin-environment` para navegar pelas páginas públicas como visitante deslogado mesmo com `SITE_RESTRICTED_ACCESS` ativo para o público geral. Conta com cookie HttpOnly assinado com HMAC-SHA256, prazo de validade configurável, revogação do navegador atual e revogação global imediata por rotação de salt no `.env`.

## [3.0.3] - 2026-10-15

### Added
- Formulários: novo tipo de campo "Domínio" (`domain`) com validação FQDN (RFC 1035/1123) no cliente e servidor, mensagens de validação internacionalizadas e suporte resiliente a contêineres de erro em formulários Tailwind (`REQ-273`, `REQ-130`).

### Changed
- Formulários: `formulario.js` desacoplado de utilitários visuais; manipula exclusivamente classes semânticas de estado (`has-error`, `c2fc-campo-invalido`, `c2fc-campo-msg-erro`, `c2fc-contador-excedido`, `c2fc-form-msg-erro`), com estilização transferida para o componente `form-ui.css` (`REQ-131`).

### Fixed
- Dashboard: negação de acesso na rota `dashboard/` exibe a tela de acesso negado (403) em vez de causar loop infinito de redirecionamento quando o perfil não tem permissão ao painel (`REQ-131`).
- Instalador: garante a vinculação do perfil `administradores` para administradores criados sem perfil atribuído na instalação (`REQ-131`).

## [3.0.2] - 2026-10-14

### Fixed
- Atualização do sistema com tabelas de projeto: o sincronizador completa o contrato com o `project-schema-metadata.json`; tabelas do projeto como `publisher` eram tratadas como novas e falhavam com chave duplicada (`REQ-272`).
- Atualização do sistema: falha na sincronização do banco agora falha a atualização, em vez de terminar como sucesso com as sementes antigas (`REQ-272`).

## [3.0.1] - 2026-10-14

### Fixed
- Deploy pela API: a tela de manutenção (`req-210`) respondia 503 à verificação pós-deploy (`req-198`), e todo deploy de projeto era desfeito. A manutenção agora é desligada antes da verificação (`REQ-272`).
- Atualização do sistema pelo painel vinda da 2.10.x: o sincronizador do banco carrega o `db-data.php` por conta própria; o processo antigo já tinha o `gestor.php` carregado, as sementes não eram sincronizadas e o painel ficava com os layouts da versão anterior (`REQ-272`).
- Sincronização do banco: booleanos das sementes (`"sem_permissao": false`) gravados como 0/1; o PDO enviava `false` como texto vazio e o MariaDB/MySQL em modo estrito recusava registros novos (`REQ-272`).

## [3.0.0] - 2026-10-14

Versão principal: o painel administrativo passa para Tailwind CSS, o Dashboard ganha a área de widgets e a lousa, e a atualização do sistema fica segura, automática e reversível.

### Added
- Painel: todos os módulos administrativos migrados do Fomantic-UI para Tailwind CSS v4, com biblioteca de controles, diálogos no lugar dos nativos, listagem Tailwind (ordenação por várias colunas), telas de inclusão, edição e visualização e design system harmonizado (`req-190`, `req-219` a `req-224`, `req-238` a `req-243`).
- Dashboard: grade de módulos em três tamanhos com capas isométricas, área de widgets com layout por perfil, layouts salvos, permissões e configuração por widget, modos grade e lousa livre, janela cheia e opções flutuantes (`req-226`, `req-227`, `req-236`, `REQ-247`, `REQ-248`).
- Lousa: objetos livres (texto, forma, imagem, ícone, botão), esconder por largura de tela, imagem de fundo e Google Fonts; lousas nomeadas do sistema com duplicar e versões; widget "Lousa" para qualquer página; módulo "Páginas de Lousa" (`dashboard-pages`) com editor HTML, modelos e modo IA; modelos de lousa prontos; medição pelo evento `c2f:analytics` (`REQ-250` a `REQ-255`, `REQ-258`, `REQ-259`, `DEC-134`).
- Atualizações: manifesto por camada, trava de deploy, backup total, snapshot, verificação de saúde e volta automática; resolução de choques por arquivo no painel, na API e no CLI (`c2f update:conflicts`, `update:resolve`, `update:rollback`); atualização do sistema pela API em segundo plano (`c2f update:core`); atualização automática com abas Manual e Automático (`req-197` a `req-201`, `req-245`).
- Core: página inicial e layout por perfil de usuário (1:N, compilação multi-layout); tabelas de sistema com autoria em `resources/` e sementes sem idioma; `GestorState` com `gestor_get/set/has` controlados; tabelas de semente particionadas com manifesto validado (`req-196`, `req-202` a `req-204`, `req-229`, `req-234`).
- IA: camada de provedores para Gemini, Claude, OpenAI e compatíveis (texto e imagem, chave no cabeçalho) e pontos de extensão para autorizar o pedido de IA e registrar o consumo (`req-260`, `req-262`).
- Extensibilidade: ponto de extensão geral das telas do painel (`interface` / `pagina`) (`req-261`).
- Módulos: `presentations` (apresentações em slides) e `cookie-consent` (aviso e preferências, consentimento lido no servidor) (`req-208`, `req-209`, `req-214`).
- Módulos distribuídos: login padrão, handshake seguro e ponte, catálogo local, estado da conta pelo canal, confirmação de origem e chave de sessão (`REQ-092`, `req-213` a `req-218`).
- Pagamentos (Stripe): cupom na criação da assinatura, itens avulsos na primeira fatura e parcelamento opcional no PaymentIntent (`req-192`, `req-193`, `req-195`).
- Modelos: miniaturas WebP de todos os modelos do cadastro de modelos (`req-256`).
- Documentação: contrato de documentação, `c2f docs:audit`, `docs:extract` e `docs:build` publicando o Markdown do core como recursos do sistema, referência das bibliotecas com filtro e índice (`req-176` a `req-179`, `req-184` a `req-186`, `req-207`).
- CLI: `--skip-css` em `project:update-all` e `manager:update-all`; conferência por hash do código publicado; `db:check-migrations` (`REQ-269`, `req-213`, `req-197`).

### Changed
- Desempenho: índice de idioma + caminho em `paginas`; a busca da página lê uma linha, não todas as páginas do idioma (`req-263`).

### Fixed
- Segurança: listagem sem SQL injection e excluir/status com token CSRF; página com `sem_permissao = 0` passa a exigir login (`req-189`, `REQ-268`).
- Pagamentos: reconciliação do Stripe serializada por gateway e marca resolvida nos e-mails; a trava de pagamentos foi para o `stripe.php` (a biblioteca avulsa `pagamentos.php` derrubava o checkout) (`REQ-265`, `REQ-271`).
- Pipeline: `dist/` publicado com permissões de leitura (755/644); falha ao gravar `Data.json` interrompe a compilação; dono do core preservado na atualização do banco do projeto (`REQ-271`, `req-206`).
- Widgets do Dashboard: links, formulários e navegação saem do quadro; paridade de estilo no iframe do widget (`REQ-244`, `REQ-249`).
- Sitemap: carrinho, checkout e desfechos do checkout fora do índice (`req-191`).

## [2.10.13] - 2026-09-25

### Added
- Segurança & Core: Renovação silenciosa de CSRF (`renovarCsrf()`) com fila de retry automático sob `fetch`, `jQuery.ajax` e `XMLHttpRequest` no `global.js` (`BATCH-180` / `req-175`).
- Segurança & Core: Rota de sistema `_gestor-csrf-token` no roteador do core com códigos de máquina `CSRF_INVALID_OR_EXPIRED`, marcação em cabeçalhos e isenção defensiva (`BATCH-180` / `req-175`).
- UX & Formulários: Atualização proativa de CSRF ao retornar o foco à aba via evento `visibilitychange`, evitando perda de preenchimento em formulários (`BATCH-180` / `req-175`).

## [2.10.12] - 2026-09-22

### Added
- Segurança & Formulários: Suporte nativo ao Cloudflare Turnstile no Core (`admin-environment`, módulo `auth` e widget `forms`) (`BATCH-176` / `req-171`).
- Autenticação & Tailwind: Fluxo unificado e fallback de reCAPTCHA v3/v2 e Turnstile nas interfaces de login sob Tailwind CSS (`BATCH-177` / `req-172`).
- Roteamento & Formulários: Preservação de query strings em redirecionamentos 301 e contenção estrutural de fragmentos no widget `forms` (`BATCH-178` / `req-173`).
- DevOps: Sincronização automática da tabela `hooks` em deploys de projeto (`project:update-all`) e comando dedicado `project:sync-hooks` (`BATCH-179` / `req-174`).

## [2.10.11] - 2026-09-18

### Added
- Segurança: Interceptador nativo de `XMLHttpRequest` no `global.js` injetando automaticamente o header `X-CSRF-Token` em chamadas `same-origin` (`BATCH-168` / `req-163`).
- Segurança: Camada de site restrito redirecionando visitantes não autenticados para `/acessar-sistema` com preservação de rotas essenciais (`BATCH-168` / `req-163`).
- Transporte: Blindagem de caminhos no Git Bash (`MSYS_NO_PATHCONV=1`) e pareamento cwRsync/Cygwin com flag `-T`, eliminando quebras `dup()` em pipes no Windows (`BATCH-169`, `BATCH-171`).
- Transporte: Encapsulamento atômico de sessões sob `sudo -u <tenant> sh -c` nas camadas Bash e PHP CLI, atendendo permissões restritas `750` em servidores HestiaCP/Linux (`BATCH-172`, `BATCH-173`).
- Segurança & CLI: Sanitização de escapes ANSI no Tailwind CLI no Windows (`BATCH-170`) e desacoplamento de limites de tentativas para erros de validação vs autenticação (`BATCH-174`).

## [2.10.10] - 2026-09-03

### Added
- Admin Cron: Disparo desacoplado de tarefas manuais via sessão CLI independente (`setsid`), prevenindo erro `502 Bad Gateway` ao reiniciar serviços como o PHP-FPM (`BATCH-166` / `REQ-039`).
- Pipeline CSS & CLI: Resolução de Tailwind global pelo PATH no Linux, propagação de `NODE_PATH` em `css-regenerar.php` e detecção de caminhos em instalações planas no `c2f css:rebuild` (`REQ-053`).
- Transporte de Projeto: Sincronização automática do launcher `c2f` e diretório `cli/` para alvos SSH e projeto mestre via `sync-core-to-project.sh`.

## [2.10.9] - 2026-09-03

### Added
- Editor HTML: Encapsulamento de cards de modelos em tags `<template>` inertes (`req-161`) e interpolação defensiva de variáveis em layouts (`req-162`), prevenindo requisições 404 por `{{thumbnail}}`.
- CLI & Pipeline: Transporte SSH em `css:audit`, `assets:publish` e `project:update-all`, além de suporte a gestor distribuído com `chown` automático.

### Fixed
- Admin Cron: Inicialização correta de `admin-cron.js` com ouvinte de `DOMContentLoaded` (`BATCH-165` / `REQ-038`), restabelecendo a tabela de tarefas e interatividade dos botões.
- Paridade CSS: Paridade visual em 3 camadas no Tailwind CSS e persistência de baseline acumulado de templates inseridos (`req-158`, `req-159`, `req-160`).

## [2.10.8] - 2026-09-02

### Changed
- Infraestrutura de GitHub Actions: `softprops/action-gh-release` atualizado para `v3` (Node 24 nativo), completando a migração total de todas as actions para Node 24 (`checkout@v5`, `setup-node@v5`, `cache@v5`, `action-gh-release@v3`) em `release-gestor.yml` e `release-instalador.yml` (`req-157` / `BATCH-160`).

## [2.10.7] - 2026-09-02

### Changed
- Infraestrutura de GitHub Actions: Atualizadas as ações `actions/checkout`, `actions/setup-node`, `actions/cache` e `softprops/action-gh-release` para suporte nativo ao Node 24 em `release-gestor.yml` e `release-instalador.yml` (`req-157` / `BATCH-160`).

## [2.10.6] - 2026-09-02

### Changed
- Esteira CI/CD de Release: Removidas as etapas redundantes de compilação remota de recursos Tailwind em `.github/workflows/release-gestor.yml` para consumir diretamente os artefatos pré-compilados do release local (`req-156` / `BATCH-159`).

## [2.10.5] - 2026-09-02

### Added
- Documentação para paridade visual estrita do Tailwind CSS entre Página Pública, Pré-Visualizador e Editor HTML Visual (`req-156` / `BATCH-158`).

### Changed
- Limiares de memory gardening atualizados para 50KB/75KB e catálogo de skills de IA sincronizado.

## [2.10.4] - 2026-09-02

### Fixed
- Checksums MD5 Multiplataforma: Normalização de fim de linha em LF na compilação de recursos e atualização do `AdminCronReq032Test::testChecksumHtmlCoincideComMd5DoArquivo` para validação de checksums resiliente entre Windows (CRLF) e Linux CI (LF) (`req-155` / `BATCH-157`).

## [2.10.3] - 2026-09-02

### Added
- Suíte automatizada de testes de integridade dos templates Tailwind (`TemplatesTailwindIntegrityTest`) cobrindo HTML, sidecars e utilities essenciais de todos os 72 modelos (`req-154` / `BATCH-156`).

### Fixed
- Cascata no Preview de Templates Tailwind: Isolada a folha visual do Fomantic CSS no iframe do editor para evitar que regras sem camada vençam as utilities do Tailwind, e preservado o baseline da página na inserção de seções (`req-154` / `BATCH-156`).
- Gate de Validação de Checksum de Recursos: Zerados os checksums manuais em `admin-cron` permitindo o cálculo determinístico no build (`req-153` / `BATCH-155`).

## [2.10.2] - 2026-09-02

### Added
- Engine e Módulo de Tarefas Cron (`admin-cron`): Implementado o motor autônomo de execução de tarefas agendadas em segundo plano (`cron.php`), migração do banco (`cron_tarefas`) e interface CRUD de gerenciamento (REQ-152 / BATCH-154 e REQ-032 / BATCH-026).

### Fixed
- Compatibilidade TLS/SSL no Windows: Adicionada a flag `--ssl-no-revoke` em requisições curl para evitar falhas de revogação do Schannel durante o deploy e renovação de tokens no Windows.

## [2.10.1] - 2026-08-31

### Added
- Inicialização de agentes sem prompt e identificação explícita do repositório para handoffs mais claros entre múltiplos repositórios.

### Changed
- Documentação de README e changelog da raiz enxugada, com guias detalhados de ambiente de desenvolvimento e notas de release legadas movidos para documentos dedicados no workspace de IA.

## [2.10.0] - 2026-08-31

### Added
- Dependências automáticas de sistema no Tailwind: Os modais de tempo de execução do sistema (`interface_alerta`, dimmer, modal de confirmação) são agora automaticamente reconhecidos e estilizados em todas as páginas Tailwind, sem necessidade de declaração manual.
- Biblioteca de assets externos servida localmente: Dependências de SortableJS, DataTables, jQuery e Google Fonts hospedadas no disco local, eliminando dependências de CDNs públicas, aumentando a privacidade e mitigando riscos de supply-chain.
- Pipeline de minificação em tempo de build: Minificação nativa de JS/CSS em lote via Terser/CSS durante o build, reduzindo os pacotes de assets em mais de 50%.
- Compatibilidade total com o Instalador Web v2.0.0: Integração completa com travas concorrentes de instalação, recuperação após timeout e detecção apurada de Nginx/Apache.

### Changed
- Tabelas administrativas responsivas: Envelopamento com rolagem horizontal contida em resoluções amplas (>=1200px), evitando armadilhas de rolagem vertical.
- Padronização de campos de editor de texto do legado `tinymce` para `editor-texto`.

### Fixed
- Estilização de modais em telas de login e páginas públicas Tailwind quando alertas do sistema são disparados.
- Resolução de templates de galerias assegurando que customizações alcancem as páginas ativas.

## [2.9.51] - 2026-08-26

### Added
- Seleção em lote no seletor de arquivos, densidade responsiva em galerias e edição rápida de legendas e links.
- Posicionamento vertical de imagem (`top`, `center` ou `bottom`) na administração de galerias, templates e widgets públicos.

### Changed
- Grids de galeria com suporte a layouts compactos de 6 e 10 colunas com proporções previsíveis de miniaturas.
- Limpeza de release migrada de scripts locais para jobs pós-sucesso do GitHub Actions com push atômico de tag e branch.

### Fixed
- Normalização de MIME e validação de imagem na interface administrativa.
- Entrega no Editor ao Vivo para widgets vazios e HTML seguro de administradores.

## [2.9.39] - 2026-08-21

### Added
- **Editor ao Vivo & Barra de Ferramentas (Editbar)**: Barra flutuante contextual no site publicado permitindo edição in-place com mapeamento reativo ao vivo de nós do DOM, travas de widgets, isolamento de eventos e escudo contra cliques acidentais.
- **Painéis Flutuantes & Modais no Editor ao Vivo**:
  - Inserção de Elementos ("+"): Inserção contextual de blocos estruturais, widgets, formulários e embeds.
  - Templates de Sessão e Backups: Criação instantânea de snapshots e restauração direta de revisões.
  - Assistente de IA com CodeMirror: Interface de prompt com editor CodeMirror embutido e preview streaming.
  - Painel de Código Customizado: Edição direta de HTML, CSS (com debounce ao vivo), JavaScript e Extra Head.
- **Área de Transferência Persistente**: Clipboard salvo em localStorage permitindo copiar blocos estruturais em uma página e colar/substituir em outra página ou aba com remapeamento automático de IDs de widgets.
- **Painel de Opções Visuais do Editor**:
  - Barra Lateral CSS: Classes Tailwind agrupadas por variante, classes customizadas, editor CSS inline e inspetor ao vivo com `getComputedStyle()`.
  - Barra de Navegação de Elementos: Trilha de navegação hierárquica (breadcrumbs) com seleção de nós-filhos.
- **Modernização de Layouts em Tailwind CSS v4**:
  - Novo `layout-administrativo-tailwind`: Barra lateral responsiva com ícones Lucide, redimensionamento dinâmico (220–450px) persistido em `localStorage`, filtro de busca sem acento e navegação completa por teclado (Setas Cima/Baixo/Esc).
  - Novo `layout-pagina-sem-permissao-tailwind`: Layout público e migração de todas as 15 telas de identidade e autenticação para Tailwind puro na paleta azul (`sky`) do Conn2Flow.
  - Novo Painel de Perfil de Usuário: Interface moderna em abas com gerenciamento de sessões ativas, revogação remota e histórico de acessos.
- **Sincronização Declarativa e Sistema Pull (Engenharia Reversa)**:
  - Motor declarativo configurado em `tables_config.json` e `project_tables_config.json` suportando `sync_resources`, tipos de campo especiais (`json`, `file:<ext>`), `forcar_atualizacao`, `deletar` e checagens MD5.
  - Motor de Pull Reverso: Endpoint `/_api/project/recover`, script `recuperar-projeto.sh` e descompilador de recursos suportando subpastas estruturadas (`<tabela>/<id>/<id>.<ext>`) e resolução de conflitos em `contents/`.
- **Mídia Embutida, Streaming e Visualizador Híbrido de PDF**:
  - Wrapper atômico de embed (`.conn2flow-embed-wrapper`) com alças de redimensionamento e proteção de clique.
  - Visualizador híbrido de PDF com runtime PDF.js nativo (`pdf-viewer.js` com canvas, zoom e toolbar), Google Viewer e fallback nativo `<object>`.
  - Streaming de mídia via headers HTTP Range (206 Partial Content) para compatibilidade Safari/iOS, sanitização de espaços em nomes de arquivo e auto-dimensionamento responsivo.
- **Gerenciador Físico de Arquivos (Admin-Arquivos)**:
  - Transição para hierarquia de pastas do sistema de arquivos físico (CRUD completo de pastas e subpastas).
  - Uploads desbloqueados e criação de pastas dentro do modal seletor (modo iframe) com persistência do último diretório navegado.
- **Novos Módulos, Widgets e Funcionalidades**:
  - Módulo `forms-search`: Formulários de busca pública com autocomplete AJAX e temas em lente.
  - Módulo `pages-index`: Listagem de páginas índice com destaques, filtros, sincronização de URL e paginação dinâmica.
  - Transferência de publicações entre publicadores no `publisher-pages` com ajuste automático de URL e registro de redirecionamento 301.
  - Customização de rótulos e ordem de módulos em `modulos-grupos` com suporte a sobreposição por componentes de projeto.
  - Mapeamento de pares de ícones Fomantic e Lucide para módulos derivados de projetos via migration Phinx `20260821100000_alter_modulos_update_icones_projetos`.
- **Integrações de Gateways de Pagamento**:
  - Biblioteca PayPal 3.1.0: Checkout transparente nativo com Card Fields e Hosted Fields.
  - Biblioteca Core do Stripe: Integração completa com Stripe (Payment Element, Cobrança, Assinaturas, Webhooks HMAC e catálogo de Produtos/Preços).
- **Segurança e Tokens de Acesso Pessoal (PAT)**:
  - Geração e validação de tokens `c2f_pat_` com hashing SHA-256 e códigos de recuperação 2FA.
  - Tolerância a desvios de schema com gates de degradação graciosa (`gestor_schema_tabela_existe` e `gestor_schema_campo_existe`).
- **SEO, Sitemap XML e Robots**:
  - Metadados dedicados de SEO e Open Graph por página/publicação (`imagem_destaque`, `og_titulo`, `og_descricao`, `meta_descricao`, `meta_keywords`) com aba SEO no Editor HTML e no Editbar.
  - Gerador dinâmico de sitemap entregando `assets/sitemap.xml` com filtros de rotas não indexáveis e limpeza automática de redirecionamentos 301.
  - Geração automatizada de `assets/robots.txt`.
- **Subsistema CLI Moderno**: CLI orientada a objetos em `/cli` e executável `c2f` com catálogo completo de comandos.

### Changed
- **Arquitetura de Recursos e Variáveis**: Extração de marcações HTML para componentes em `resources/` e utilitários de apresentação para variáveis de sistema (`@[[classe-...]]@`).
- **Governança de Autonomia de IA**: Formalização do Espectro de 3 Níveis de Autonomia (Supervisionado, Autônomo Monitorado, Autônomo Headless) e catálogo de Skills do Conn2Flow.
- **Alternância de Botão de Menu**: Visibilidade contextual de abertura/fechamento no layout administrativo Tailwind e `admin-tailwind.js`.

### Fixed
- **Recarregamento Limpo em CSRF / Sessão Expirada**: `gestor_csrf_resposta_invalida()` forçando recarregamento limpo / `location.replace` ao retornar a `/signin/`, eliminando loops de expiração de token pelo bfcache.
- **Eliminação de Avisos de Ícones Lucide**: Sanitização em duas camadas em PHP e JS prevenindo que nomes compostos legados do Fomantic cheguem a `data-lucide`.
- **Eliminação de Loops de Cookies para Crawlers e Bots**: Fim definitivo do ciclo infinito de redirecionamentos de cookies para robôs de busca (`gestor_cookie_verificacao_desfecho`) e cabeçalhos anti-indexação em rotas de sistema.
- **Desacoplamento do PHP 8.5**: Eliminação de falso erro 429 durante deploy desacoplando a linha 2.x de sintaxe exclusiva do PHP 8.5.

## [2.9.0] - 2026-06-16

### Added
- **Autenticação de Dois Fatores (2FA)**: Suporte nativo a 2FA via aplicativos autenticadores (TOTP) e e-mail nos perfis de usuários.
- **Login Sem Senha via OTP**: Autenticação por e-mail sem necessidade de senha utilizando códigos de uso único (OTP).
- **Gerenciador de Chaves de API**: Configuração dedicada de chaves de API nas opções de ambiente, com suporte a perfis de acesso e proteção por 2FA.
- **Guia de Integração OAuth**: Assistente interativo passo a passo para configuração de integrações OAuth com Google, Facebook, Apple e GitHub.
- **Editor HTML Visual - Painel Styler**: Painel avançado com 20 grupos de formatação (Texto, Layout, Caixa, Aparência) e paletas de cores circulares nativas.
- **Drag & Drop Interativo**: Placeholders visuais piscantes indicando a posição de encaixe dos elementos e ghost follower indicando o formato do elemento inserido.
- **Clipboard Interno**: Botões de Copiar e Colar com atalhos de teclado `Ctrl+C` e `Ctrl+V` nativos no editor.
- **Ferramenta Embrulhar (Wrap)**: Funcionalidade para envelopar o elemento selecionado em tags estruturais (div, section, article, etc.).
- **Esqueletos de Widgets Dinâmicos**: Renderização realista de widgets via endpoint `html-editor-widget-render` para exibir a estrutura de layouts no editor visual.
- **Curadoria Manual no publisher-index**: Suporte para curadoria e ordenação manual de publicações na interface administrativa (CRUD).
- **Contadores de Métricas**: Métricas dinâmicas exibindo "Exibindo X de Y publicações" ao carregar itens por AJAX no `publisher-index`.

### Changed
- **Layout do Styler do Editor**: Colunas invertidas posicionando os controles visuais à esquerda e tags do CodeMirror à direita, com toolbar reposicionável em telas cheias.
- **Refatoração do Editor Visual**: Extração de 26 funções de simulação para `html-editor-modules.js` para simplificar e modularizar o `html-editor-interface.js`.
- **Correções de Temporal Dead Zone (TDZ)**: Movimentação do `contentPageTabHandler()` e da inicialização do `.tab()` do Fomantic para o fim do ready do JQuery.
- **Preservação de Overlays no Editor**: Substituição da reescrita destrutiva de `body.innerHTML` por substituições cirúrgicas em nós de texto (via TreeWalker) ao parsear variáveis `[[widgets#...]]`.

### Fixed
- **Busca Unicode no publisher-index**: Filtro inteligente de termos com acentuação e caracteres especiais nos títulos das publicações.
- **Paginação de Duplicados no publisher-index**: Remoção de páginas de índice e duplicadas nos resultados da busca.
- **Escape de Caracteres Especiais em Widgets**: Correção do bug que convertia `->` e aspas das variáveis `[[widgets#...]]` em entidades HTML (`&gt;`), quebrando o renderizador do backend.
- **Prefixagem Dinâmica de Imagens**: Detecção automática de campos do tipo `image` no `publisher-index` e `publisher-highlights` para adicionar o prefixo de URL raiz do gestor.

---

## Arquivos Históricos

O histórico de versões anteriores está catalogado e mantido em arquivos dedicados:
- [Versões Legadas v2 (v2.0.21 a v2.8.4)](ai-workspace/pt-br/docs/changelogs/CHANGELOG-archive-v2-legacy.md)
- [Versões Iniciais v1 (v1.0.0 a v1.16.0)](ai-workspace/pt-br/docs/changelogs/CHANGELOG-archive-v1.md)
- [Evolução Detalhada de Commits](ai-workspace/pt-br/docs/CONN2FLOW-CHANGELOG-HISTORY.md)

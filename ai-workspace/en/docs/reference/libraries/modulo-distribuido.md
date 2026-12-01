---
title: "modulo-distribuido.php library"
label: "Distributed modules"
description: "Central/distributed architecture: a module runs on the central Conn2Flow and writes its data to the client installation's database over an HMAC channel, with login and permission decided by the central."
section: reference
order: 340
sources:
  - gestor/bibliotecas/modulo-distribuido.php
  - gestor/controladores/api/api-module-distributed.php
  - gestor/controladores/api/api-module-central.php
  - gestor/config.php
verified_at: ea442bea
---

# `modulo-distribuido.php` library

It lets a module have two halves:
- **central** (`"scope": "central-module"` in `<module>.json`): runs on the central installation (the vendor's), where the code, users and permissions live;
- **distributed** (`"scope": "distributed-module"`): runs on the client's site and keeps the **data** in the client's database.

The central module code keeps using `banco_select()`, `banco_insert()`… as usual; inside the distributed channel, `banco_query()` packs the SQL and runs it on the client installation. The client sees the module as an embedded screen (iframe) of the central, unlocked only after the central confirms login and permission.

## Configuration

In the `.env` ([global variables](../../concepts/global-variables.md)): `MODULO_DISTRIBUIDO_SECRET` (shared HMAC secret), `MODULO_DISTRIBUIDO_CENTRAL_URL` (on the distributed side: the central URL) and `MODULO_DISTRIBUIDO_ENDPOINT` (on the central side: the distributed API URL). Per module, `$_CONFIG['modulo-distribuido']['secrets'][<slug>]` and `['endpoints'][<slug>]` override the general values (`modulo_distribuido_config_get('modulo-distribuido.secrets.<slug>')`).

`modulo_distribuido_scope($manifest)`, `modulo_distribuido_scope_central()`, `modulo_distribuido_scope_distribuido()` and `modulo_distribuido_resolver_manifesto()` read the scope from the manifest (constants `C2F_SCOPE_CENTRAL` and `C2F_SCOPE_DISTRIBUIDO`).

## Frame, sign-in and portal in the iframe

Every distributed panel opens in the administrative layout of the customer's site. The iframe loads `/_distributed/frame/<slug>/`, which leads to the central's official sign-in (with the second factor), to the module or to the account portal. The parent window is never redirected.

- The catalog `project/distributed-modules.json` accepts `menu.<slug>` with `nome` (text or per language), `grupo`, `icone`, `cover` and `rota`. Without `menu`, the name comes from the identifier.
- `modulo_distribuido_modulos_menu()` lists the modules in the plan for administrators. For other profiles, it intersects the plan with the installation's `usuarios_perfis_modulos` permissions.
- If the site has its own module with the same identifier, it keeps the address. The distributed one answers at `/distribuido/<slug>/`.
- The account provider may return `portal` (e.g. `my-account/`), a central page shown in the iframe to a user without access.

## Direct access on the Central

Customer profiles need an active iframe context to access modules listed in `project/distributed-modules.json`. The Central returns HTTP 403 for direct page, AJAX, and API requests for these modules and omits their menu and Dashboard entries. `administradores` retains access under the regular Gestor rules.

For a module whose data belongs to the Central, add its slug to `central_direct_modules` in the project catalog. The `MODULO_DISTRIBUIDO_MODULOS_CENTRAL_DIRETO` environment variable can override the list with a JSON array. Use `MODULO_DISTRIBUIDO_PERFIS_CENTRAL_DIRETO` to grant direct access to additional internal profiles. `MODULO_DISTRIBUIDO_ROLE=central` sets the role explicitly. Without it, a catalog and an empty application ID identify the Central.

## The data channel

```php
// In the central module, wrapping only the client's data operations:
// the central module manifest declares "distributed": {"target-slug": "my-module"}
$config = modulo_distribuido_canal_central($_GESTOR['modulo#'.$_GESTOR['modulo-id']]);
$orders = modulo_distribuido_com_canal(function () {
    return banco_select(['tabela' => 'pedidos', 'campos' => ['id', 'total']]);
}, $config);
// or by hand: banco_distribuido_iniciar($config); … banco_distribuido_finalizar();
```

1. `banco_distribuido_ativo()` makes `banco_query()` divert to `banco_distribuido_query()`.
2. `modulo_distribuido_montar_payload()` packs the SQL (`operacao`, `modulo`, `linguagem`, `timestamp`, `nonce`), and `modulo_distribuido_enviar()` sends it through `modulo_distribuido_http_post()` to `<endpoint>/modulo-distribuido/<slug>/db`, with `X-C2F-Signature` = HMAC-SHA256 of the body (`modulo_distribuido_assinar()`).
3. On the distributed side, the API checks the signature (`modulo_distribuido_verificar_assinatura()`, constant time) and `modulo_distribuido_executar_local()` runs the SQL through PDO: a `SELECT` returns columns and rows; a write returns `affected_rows` and `insert_id`.
4. `modulo_distribuido_resposta_para_resultado()` turns the response into a `BancoResultadoRemoto`, which mimics `mysqli_result` for the [banco.php](banco.md) functions.

Authentication, variables and the rest of the request stay in the central's local database: only what is inside the channel goes to the client. `modulo_distribuido_canal_central($manifest, $overrides)` builds the central-side configuration from the manifest's `distributed.target-slug` (and, optionally, `endpoint-config`/`secret-config`, key paths in `$_CONFIG`); `modulo_distribuido_canal_distribuido()` does the same on the distributed side, to talk to the central; `modulo_distribuido_detectar_operacao()` and `modulo_distribuido_operacao_leitura()` classify the SQL; `modulo_distribuido_parse_rota()` reads `{slug}/{action}` from the URL.

> [!WARNING]
> The distributed side accepts **any single-statement SQL** (`modulo_distribuido_sql_segura()` only rejects `;` outside strings), on any table, and does not check the `timestamp` or the `nonce`: a signed request can be replayed. Treat the secret as an administrator password to the client's database (req-181, item A11).

## Login, permission and screen

The distributed side does not decide access: it asks the central.
- Sign-in is the central's `perfil-usuario`: without a token, the distributed host sends the browser to the central's `/signin/` with a signed context; after the complete sign-in (second factor included) the `login.distribuido` hook returns a single-use code, exchanged server to server for the tokens (`exchange` action). `modulo_distribuido_token_sessao()` and `modulo_distribuido_persistir_token()` keep and renew the tokens in the session. There is no username and password sign-in on this channel.
- `modulo_distribuido_guardiao()` (distributed side) asks the central, where `modulo_distribuido_middleware_central()` validates the token and the user's permission on the module and answers `nao-autenticado`, `sem-permissao` or authorized. Any failure resolves to the most restrictive state.
- `modulo_distribuido_estado_renderizacao()` translates that into `login`, `sem-permissao` or `iframe`; `modulo_distribuido_montar_url_iframe()` builds the URL of the central screen.
- `modulo_distribuido_app()` does it all in one call: token, guardian and the state screen, replacing `#modulo-distribuido-app#` on the page with the `modulo-distribuido-app` component (`modulo_distribuido_render_estado()`, `modulo_distribuido_render_componente()`, `modulo_distribuido_textos()`).

The variants `modulo_distribuido_estado_por_token_ativo()`, `modulo_distribuido_estado_por_permissao_central()` and `modulo_distribuido_middleware_permissao()` are the pure (testable) pieces of this flow.

## Functions

<!-- c2f:extract:start -->

Reference generated from `gestor/bibliotecas/modulo-distribuido.php` by `c2f docs:extract` — 36 functions. Do not edit inside this block.

- `modulo_distribuido_scope(array|string $modulo, string|null $slug = null): string|null` — [line 140](../../../../../gestor/bibliotecas/modulo-distribuido.php#L140)
  Lê o valor da chave "scope" do manifesto <slug>.json de um módulo.
  Parameters:
  - `$modulo`: Manifesto decodificado, caminho do .json ou do diretório do módulo.
  - `$slug`: Slug do módulo (necessário quando $modulo é um diretório).
  Returns: Valor de scope ('central-module' / 'distributed-module') ou null.
- `modulo_distribuido_scope_central($scope): bool` — [line 151](../../../../../gestor/bibliotecas/modulo-distribuido.php#L151)
  Indica se o scope informado é o de um módulo central.
- `modulo_distribuido_scope_distribuido($scope): bool` — [line 158](../../../../../gestor/bibliotecas/modulo-distribuido.php#L158)
  Indica se o scope informado é o de um módulo distribuído.
- `modulo_distribuido_resolver_manifesto(array|string $modulo, string|null $slug = null): array|null` — [line 170](../../../../../gestor/bibliotecas/modulo-distribuido.php#L170)
  Resolve o manifesto (array) de um módulo a partir de array, caminho de .json ou diretório.
  Parameters:
  - `$modulo`: Manifesto decodificado, caminho do .json ou do diretório do módulo.
  - `$slug`: Slug do módulo (usado para achar <slug>.json quando $modulo é diretório).
  Returns: Manifesto decodificado ou null.
- `modulo_distribuido_assinar(string $corpo, string $secret, string $algo = 'sha256'): string` — [line 209](../../../../../gestor/bibliotecas/modulo-distribuido.php#L209)
  Gera a assinatura HMAC de um corpo de requisição.
  Parameters:
  - `$corpo`: Corpo cru (string JSON) a ser assinado.
  - `$secret`: Segredo compartilhado entre central e distribuído.
  - `$algo`: Algoritmo de hash (padrão sha256).
  Returns: Assinatura em hexadecimal.
- `modulo_distribuido_verificar_assinatura(string $corpo, string $assinatura, string $secret, string $algo = 'sha256'): bool` — [line 223](../../../../../gestor/bibliotecas/modulo-distribuido.php#L223)
  Verifica, de forma resistente a ataques de timing, a assinatura HMAC de um corpo.
  Parameters:
  - `$corpo`: Corpo cru recebido.
  - `$assinatura`: Assinatura recebida (header X-C2F-Signature).
  - `$secret`: Segredo compartilhado.
  - `$algo`: Algoritmo de hash (padrão sha256).
  Returns: true se a assinatura confere.
- `modulo_distribuido_detectar_operacao(string $sql): string` — [line 240](../../../../../gestor/bibliotecas/modulo-distribuido.php#L240)
  Detecta o tipo de operação SQL a partir da instrução.
  Parameters:
  - `$sql`: Instrução SQL.
  Returns: Um de: 'select', 'insert', 'update', 'delete', 'outro'.
- `modulo_distribuido_operacao_leitura($operacao): bool` — [line 255](../../../../../gestor/bibliotecas/modulo-distribuido.php#L255)
  Indica se a operação detectada é de leitura (SELECT).
- `modulo_distribuido_montar_payload(string $sql, array $opcoes = []): array` — [line 267](../../../../../gestor/bibliotecas/modulo-distribuido.php#L267)
  Monta o payload (array) que empacota a instrução SQL para trânsito via API.
  Parameters:
  - `$sql`: Instrução SQL já montada.
  - `$opcoes`: Opções: 'modulo' (slug), 'linguagem'.
  Returns: Payload com sql, operacao, modulo, timestamp e nonce.
- `modulo_distribuido_enviar(array $payload, array $config): array` — [line 298](../../../../../gestor/bibliotecas/modulo-distribuido.php#L298)
  Envia um payload de banco distribuído para a instalação remota e decodifica a resposta.
  Parameters:
  - `$payload`: Payload montado por modulo_distribuido_montar_payload().
  - `$config`: Configuração do canal distribuído.
  Returns: Resposta decodificada. Em erro retorna ['status' => 'error', 'message' => ...].
- `modulo_distribuido_http_post($url, $corpo, array $headers, $timeout = 15): string|false` — [line 374](../../../../../gestor/bibliotecas/modulo-distribuido.php#L374)
  POST HTTP simples via cURL. Isolado para permitir mock nos testes.
  Returns: Corpo da resposta ou false em falha de transporte.
- `modulo_distribuido_resposta_para_resultado(array $resposta): BancoResultadoRemoto|bool` — [line 419](../../../../../gestor/bibliotecas/modulo-distribuido.php#L419)
  Converte a resposta remota em um resultado consumível por banco.php.
  Parameters:
  - `$resposta`: Resposta decodificada da instalação distribuída.
- `modulo_distribuido_executar_local(array $payload, PDO $pdo): array` — [line 457](../../../../../gestor/bibliotecas/modulo-distribuido.php#L457)
  Executa localmente, no banco do cliente, a instrução SQL recebida da central.
  Parameters:
  - `$payload`: Payload recebido (deve conter 'sql').
  - `$pdo`: Conexão PDO com o banco local do cliente.
  Returns: Resposta pronta para json_encode: {status, tipo, fields, rows, ...}.
- `modulo_distribuido_sql_segura(string $sql): bool` — [line 521](../../../../../gestor/bibliotecas/modulo-distribuido.php#L521)
  Guard básico contra múltiplas instruções empilhadas.
  Parameters:
  - `$sql`: Instrução SQL.
  Returns: true se aparenta ser uma instrução única e segura.
- `modulo_distribuido_parse_rota(array $caminho): array|null` — [line 570](../../../../../gestor/bibliotecas/modulo-distribuido.php#L570)
  Faz o parse da rota da API distribuída: api/v1/modulo-distribuido/{slug}/{acao}.
  Parameters:
  - `$caminho`: Segmentos do caminho da URL.
  Returns: ['slug' => ..., 'acao' => ..., 'resto' => [...]] ou null se não casar.
- `modulo_distribuido_estado_por_token_ativo(bool $token_ativo): string` — [line 621](../../../../../gestor/bibliotecas/modulo-distribuido.php#L621)
  Decide o estado de renderização do módulo distribuído a partir da validade do token.
  Parameters:
  - `$token_ativo`: Resultado de autenticacao_distribuido_token_ativo().
  Returns: 'iframe' ou 'login'.
- `modulo_distribuido_estado_renderizacao(bool $token_ativo, bool $tem_permissao): string` — [line 640](../../../../../gestor/bibliotecas/modulo-distribuido.php#L640)
  Decide o estado de renderização considerando autenticação E permissão por módulo.
  Parameters:
  - `$token_ativo`: Usuário autenticado (token válido).
  - `$tem_permissao`: Usuário autorizado ao módulo alvo.
  Returns: 'login' | 'sem-permissao' | 'iframe'.
- `modulo_distribuido_estado_por_permissao_central(string $estado_central): string` — [line 658](../../../../../gestor/bibliotecas/modulo-distribuido.php#L658)
  Traduz o 'estado' devolvido pelo middleware central (endpoint 'permissao') no estado de renderização do ambiente distribuído.
  Parameters:
  - `$estado_central`: 'nao-autenticado' | 'sem-permissao' | 'permitido'.
  Returns: 'login' | 'sem-permissao' | 'iframe'.
- `modulo_distribuido_middleware_permissao(array $config, string $token, string|null $slug = null): array` — [line 682](../../../../../gestor/bibliotecas/modulo-distribuido.php#L682)
  Middleware de permissão (lado distribuído): consulta o central e devolve o estado.
  Parameters:
  - `$config`: Config do canal (endpoint, slug, secret, transporte).
  - `$token`: Access token do usuário (obtido no signin).
  - `$slug`: Slug do módulo alvo (default: $config['slug']).
  Returns: ['estado' => 'login'|'sem-permissao'|'iframe', 'resposta' => array].
- `modulo_distribuido_guardiao(array $config, array $opcoes = []): array` — [line 732](../../../../../gestor/bibliotecas/modulo-distribuido.php#L732)
  Guardião de módulo distribuído — fachada obrigatória de controle de acesso.
  Parameters:
  - `$config`: Config do canal (endpoint, slug, secret, transporte, central-url).
  - `$opcoes`: 'token', 'central-url', 'opcao', 'params-iframe', 'slug'.
  Returns: {
- `modulo_distribuido_middleware_central(string $token, string $slug, array $opcoes = []): array` — [line 778](../../../../../gestor/bibliotecas/modulo-distribuido.php#L778)
  Middleware central — avalia autenticação e permissão como AUTORIDADE do sistema.
  Parameters:
  - `$token`: Access token do usuário.
  - `$slug`: Slug do módulo alvo.
  - `$opcoes`: 'resolver_usuario' (callable(token):?int), 'verificar_permissao' (callable(id,slug):bool).
  Returns: ['estado' => 'nao-autenticado'|'sem-permissao'|'permitido', 'id_usuarios' => int|null, 'modulo' => string].
- `modulo_distribuido_montar_url_iframe(string $endpoint_central, string $slug, array $opcoes = []): string` — [line 818](../../../../../gestor/bibliotecas/modulo-distribuido.php#L818)
  Monta a URL administrativa do módulo no central para renderização em Iframe.
  Parameters:
  - `$endpoint_central`: URL base do central (ex.: https://conn2flow.com/).
  - `$slug`: Slug do módulo (central) a ser embutido.
  - `$opcoes`: 'modulo' (override do slug na URL), 'opcao', 'token', 'params' (extra).
  Returns: URL absoluta para o src do Iframe.
- `banco_distribuido_iniciar(array $config): void` — [line 849](../../../../../gestor/bibliotecas/modulo-distribuido.php#L849)
  Ativa o modo distribuído do banco para as próximas operações.
  Parameters:
  - `$config`: Configuração do canal (endpoint, slug, secret, token, ...).
- `banco_distribuido_finalizar(): void` — [line 859](../../../../../gestor/bibliotecas/modulo-distribuido.php#L859)
  Desativa o modo distribuído do banco, retornando às operações locais.
- `banco_distribuido_ativo(): bool` — [line 869](../../../../../gestor/bibliotecas/modulo-distribuido.php#L869)
  Indica se o modo distribuído do banco está ativo no contexto atual.
- `banco_distribuido_query(string $sql): BancoResultadoRemoto|bool` — [line 885](../../../../../gestor/bibliotecas/modulo-distribuido.php#L885)
  Executa uma query no modo distribuído: empacota, envia e converte a resposta.
  Parameters:
  - `$sql`: Instrução SQL montada pelas funções de banco.php.
- `modulo_distribuido_config_get(string $path, mixed $default = null): mixed` — [line 922](../../../../../gestor/bibliotecas/modulo-distribuido.php#L922)
  Lê um valor de $_CONFIG por caminho em dot-notation (ex.: 'modulo-distribuido.secret').
  Parameters:
  - `$path`: Caminho em dot-notation.
  - `$default`: Valor padrão quando o caminho não existe.
- `modulo_distribuido_canal_central(array $modulo_config, array $overrides = []): array` — [line 951](../../../../../gestor/bibliotecas/modulo-distribuido.php#L951)
  Resolve a config do canal para um MÓDULO CENTRAL (que delega banco ao distribuído).
  Parameters:
  - `$modulo_config`: Manifesto do módulo central.
  - `$overrides`: endpoint, secret, slug, token, timeout, transporte.
- `modulo_distribuido_canal_distribuido(array $modulo_config, array $overrides = []): array` — [line 991](../../../../../gestor/bibliotecas/modulo-distribuido.php#L991)
  Resolve a config do canal para um MÓDULO DISTRIBUÍDO (que consulta o central).
  Parameters:
  - `$modulo_config`: Manifesto do módulo distribuído.
  - `$overrides`: central-url, secret, slug, transporte.
  Returns: Inclui 'endpoint' (central-url/_api) e 'central-url'.
- `modulo_distribuido_com_canal(callable $operacao, array $config): mixed` — [line 1026](../../../../../gestor/bibliotecas/modulo-distribuido.php#L1026)
  Executa uma operação de dados dentro do canal distribuído, garantindo o fechamento.
  Parameters:
  - `$operacao`: Função com as chamadas de banco (delegadas ao distribuído).
  - `$config`: Config do canal (de modulo_distribuido_canal_central()).
  Returns: Retorno de $operacao.
- `modulo_distribuido_token_sessao(string $chave, $slug = null): string` — [line 1042](../../../../../gestor/bibliotecas/modulo-distribuido.php#L1042)
  Lê, da sessão, o token de acesso ao central guardado por um módulo distribuído.
  Parameters:
  - `$chave`: Chave da variável de sessão.
  Returns: Token ou string vazia.
- `modulo_distribuido_persistir_token(string $chave, array $tokens, callable|null $persistir = null): void` — [line 1079](../../../../../gestor/bibliotecas/modulo-distribuido.php#L1079)
  Persiste os tokens obtidos no login/ativação distribuído.
  Parameters:
  - `$chave`: Chave base da variável de sessão do token.
  - `$tokens`: Tokens retornados pelo central (access_token, refresh_token, ...).
  - `$persistir`: Persistência customizada: function($chave, array $tokens): void.
- `modulo_distribuido_textos(string|null $lang = null, array $overrides = [], $resolver = null): array` — [line 1107](../../../../../gestor/bibliotecas/modulo-distribuido.php#L1107)
  Dicionário de textos (i18n) do componente global de estados distribuídos.
  Parameters:
  - `$lang`: Idioma (default: $_GESTOR['linguagem-codigo']).
  - `$overrides`: Sobrescritas de texto por chave (#c2f-md-*# sem as cercas).
  Returns: Mapa chave => texto.
- `modulo_distribuido_render_componente(string $html, string $estado, string|null $iframe_url = null, array $textos = []): string` — [line 1128](../../../../../gestor/bibliotecas/modulo-distribuido.php#L1128)
  Processa o HTML do componente de estados segundo o estado de acesso (função pura).
  Parameters:
  - `$html`: HTML do componente (de gestor_componente()).
  - `$estado`: 'login' | 'sem-permissao' | 'iframe'.
  - `$iframe_url`: URL do Iframe (quando 'iframe').
  - `$textos`: Mapa de textos (de modulo_distribuido_textos()).
  Returns: HTML final pronto para injeção.
- `modulo_distribuido_render_estado(string $estado, string|null $iframe_url = null): string` — [line 1172](../../../../../gestor/bibliotecas/modulo-distribuido.php#L1172)
  Aplica a renderização por estado diretamente sobre a página do módulo ($_GESTOR['pagina']).
  Parameters:
  - `$estado`: 'login' | 'sem-permissao' | 'iframe'.
  - `$iframe_url`: URL do Iframe (quando 'iframe').
  Returns: O próprio estado.
- `modulo_distribuido_app(array $config, array $opcoes = []): array` — [line 1207](../../../../../gestor/bibliotecas/modulo-distribuido.php#L1207)
  Orquestração completa do "app" de um módulo distribuído (fachada de alto nível).
  Parameters:
  - `$config`: Config do canal (de modulo_distribuido_canal_distribuido()).
  - `$opcoes`: 'token', 'token-chave', 'opcao', 'params-iframe', 'central-url',
  Returns: Resultado do guardião + 'html' (componente renderizado).

<!-- c2f:extract:end -->

## Installation registry at the central

The central recognizes each distributed installation by its `app_id`. The reader is `modulo_distribuido_instalacao($app, $slug)`, which returns `url`, `secret`, `modules` and `tables`, or `false`.

- By default the registry is the `MODULO_DISTRIBUIDO_INSTALLATIONS` variable of the `.env` (JSON keyed by `app_id`).
- A project may keep the registry outside the `.env` and declare the reader in `$_CONFIG['modulo-distribuido']['installations-provider']`: `callable(string $app): array|false|null`. `array` is the installation; `false` says it exists and is disabled (the `.env` is not consulted); `null` says the provider does not know it, and the `.env` answers. A provider failure refuses the installation.

## Cost per query

Each query of the original module that reaches a table of the installation becomes a signed HTTP call. The connection is reused within the request (`modulo_distribuido_http_post()` keeps the cURL handle), and the sweep of expired nonces in the client's database is sampled, so each query costs one write there, not two.

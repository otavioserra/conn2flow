---
title: "Global variables and configuration"
description: "How Conn2Flow organizes configuration, request state and database access in $_GESTOR, $_CONFIG, $_BANCO and $_INDEX, plus the controlled GestorState layer."
section: concepts
order: 20
sources:
  - gestor/config.php
  - gestor/gestor.php
  - gestor/autenticacoes.exemplo/dominio/.env
verified_at: ad58064f
---

# Global variables and configuration

When a Conn2Flow page loads, the system has to share information across several steps: where the files are, which domain is answering, who the signed-in user is, which language is active and which scripts must go into the final HTML.

Because the Gestor is procedural at its core, that shared state lives in **four main global arrays**. Each one has a well-defined role, and knowing who writes and who reads each of them avoids side effects that are hard to trace.

| Global | What it holds | Who writes it |
|---|---|---|
| `$_INDEX` | Only `sistemas-dir`: the path to the Gestor folder | the public `index.php` |
| `$_GESTOR` | Installation state **and** current request state: paths, language, page, module, user and CSS/JS queues | `config.php`, the router, libraries and modules |
| `$_CONFIG` | Settings read from `.env` (session, cookies, security, email, captcha and integrations) | `config.php` (read-only after boot) |
| `$_BANCO` | Database credentials and the active connection | `config.php` and [banco.php](../reference/libraries/banco.md) |

Besides those four, you may find two more arrays in specific contexts: `$_CRON` (set by `cron.php` before `config.php`, with the scheduled domain's `SERVER_NAME` and `ROOT_PATH`) and `$_ENV` (with the raw keys loaded from `.env`).

Inside PHP functions that still access the arrays directly, remember to declare the global scope before using them:

```php
// Inside a function, declare only the globals you actually use
function meu_modulo_exemplo() {
    global $_GESTOR, $_CONFIG;

    $idioma = $_GESTOR['linguagem-codigo'];
    $nomeSite = $_CONFIG['site-name'];
}
```

> [!TIP]
> In new code, prefer the controlled access functions (`gestor_get()`, `gestor_set()`, `gestor_has()` and `gestor_contexto()`), described at the end of this page.

## How the system finds the right `.env`

A single Conn2Flow installation can serve several domains. That is why the `.env` file does not sit loose at the root: it lives per domain inside the `autenticacoes/` folder.

At startup, `config.php` follows this order:

1. It sets `ROOT_PATH` to the Gestor folder: `$_INDEX['sistemas-dir']` on the web, the folder of `config.php` itself on the CLI, or `$_CRON['ROOT_PATH']` in scheduled tasks.
2. It looks for `autenticacoes/<SERVER_NAME>/.env` and loads the variables with Dotenv. On the CLI, if `SERVER_NAME` is not set, it assumes `localhost`.
3. If that file does not exist, it walks through **each folder of `autenticacoes/` in alphabetical order** and loads **the first one that has a `.env`**.
4. If no `.env` is found, it returns **HTTP 503** with the JSON `Configuration file (.env) not found`. If the Composer dependencies (Dotenv) are not installed, it returns **HTTP 500**.

> [!WARNING]
> Step 3 makes a request with an unknown `Host` header use another domain's configuration from the same installation. On servers with several domains in `autenticacoes/`, configure the web server to accept only known hosts.

### Per-domain cookie isolation

To keep two projects on the same parent domain from sharing a session by accident, cookie names automatically get a **per-domain suffix**: `_` followed by the first 8 uppercase characters of the MD5 of the domain folder name (for example, `_C2FCID_05B11065`).

Because of that, any CLI script that creates or handles cookies for a specific site must run with that site's `SERVER_NAME` set in the environment.

## `$_BANCO`: credentials and connection

Database credentials come straight from `.env` and are mapped in `config.php`:

| Key in `$_BANCO` | `.env` variable | Default |
|---|---|---|
| `tipo` | `DB_CONNECTION` | `mysqli` |
| `host` | `DB_HOST` | `localhost` |
| `nome`, `usuario`, `senha` | `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | empty |

The connection itself (`$_BANCO['conexao']`) is not opened at boot: [banco.php](../reference/libraries/banco.md) opens it on demand at the first query.

## `$_CONFIG`: the `.env` map

`config.php` reads the `.env` keys, applies defaults where needed and exposes everything in `$_CONFIG`. After boot, treat this array as read-only.

| Key in `$_CONFIG` | `.env` variable | Default |
|---|---|---|
| `session-authname` / `session-lifetime` | `SESSION_AUTHNAME` / `SESSION_LIFETIME` | `_C2FSID` / 10800 s |
| `session-garbagetime` | `SESSION_GARBAGETIME` | 86400 s (lifetime of session tokens) |
| `cookie-authname`, `cookie-authprofile`, `cookie-verify`, `cookie-language` | `COOKIE_AUTHNAME`, `COOKIE_AUTHPROFILE`, `COOKIE_VERIFY`, `LANGUAGE_COOKIE` | `_C2FCID`, `_C2FCP`, `_C2FCVID`, `_C2FCL` |
| `cookie-lifetime` / `cookie-renewtime` | `COOKIE_LIFETIME` / `COOKIE_RENEWTIME` | 1296000 s (15 days) / 86400 s |
| `openssl-password` | `OPENSSL_PASSWORD` | password of the RSA private key |
| `usuario-hash-password` / `usuario-hash-algo` | `USUARIO_HASH_PASSWORD` / `USUARIO_HASH_ALGO` | token HMAC / `sha512` |
| `captcha-provider` | `CAPTCHA_PROVIDER` | `none`, or `google-recaptcha` if `USUARIO_RECAPTCHA_ACTIVE=true` |
| `turnstile-*` | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_MODE` | `managed` |
| `usuario-recaptcha-*`, `usuario-recaptcha-v2-*` | `USUARIO_RECAPTCHA_*`, `USUARIO_RECAPTCHA_V2_*` | — |
| `usuario-maximo-senhas-invalidas`, `usuario-autorizacao-lifetime`, `token-lifetime`, `autenticacao-token-lifetime` | `USUARIO_MAXIMO_SENHAS_INVALIDAS`, `USUARIO_AUTORIZACAO_LIFETIME`, `TOKEN_LIFETIME`, `AUTENTICACAO_TOKEN_LIFETIME` | 3, 300, 3600, 15552000 |
| `site-name`, `site-description`, `site-keywords`, `site-og-image` | `SITE_NAME`, `SITE_DESCRIPTION`, `SITE_KEYWORDS`, `SITE_OG_IMAGE` | `Conn2Flow`, empty… |
| `crawler-tokens-extra-ativo` / `crawler-tokens-extra` | `CRAWLER_TOKENS_EXTRA_ATIVO` / `CRAWLER_TOKENS_EXTRA` | `false` / empty |
| `site-restricted-access` / `site-restricted-profiles` | `SITE_RESTRICTED_ACCESS` / `SITE_RESTRICTED_PROFILES` | `false` / empty |
| `security.csp`, `security.csp-report-only`, `security.x-frame-options` | `SECURITY_CSP`, `SECURITY_CSP_REPORT_ONLY`, `SECURITY_X_FRAME_OPTIONS` | empty, `false`, `SAMEORIGIN` |
| `api.cors-origins`, `api.rate-limit-max`, `api.rate-limit-window` | `API_CORS_ORIGINS`, `API_RATE_LIMIT_MAX`, `API_RATE_LIMIT_WINDOW` | empty, 100, 3600 s |
| `api.mcp-rate-limit-max`, `api.mcp-rate-limit-window` | `API_MCP_RATE_LIMIT_MAX`, `API_MCP_RATE_LIMIT_WINDOW` | 600, 600 s (`/_api/mcp/` only) |
| `acessos-*` | `ACESSOS_*` | login and sign-up limits per IP |
| `formularios-*` | `FORMULARIOS_*` | form limits and cleanup |
| `email.ativo`, `email.server.*`, `email.sender.*` | `EMAIL_ACTIVE`, `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_SECURE`, `EMAIL_PORT`, `EMAIL_FROM(_NAME)`, `EMAIL_REPLY_TO(_NAME)` | off, port 587 |
| `language.widget-active` / `language.auto-detect` | `LANGUAGE_WIDGET_ACTIVE` / `LANGUAGE_AUTO_DETECT` | `false` |
| `paypal.*`, `oauth2.*`, `modulo-distribuido.*` | `PAYPAL_*`, `OAUTH2_*`, `MODULO_DISTRIBUIDO_*` | — |

> [!NOTE]
> The internal defaults in `config.php` do not always match the example `.env`. `ACESSOS_TEMPO_BLOQUEIO_IP`, for instance, assumes `86400` when missing, while the example file ships `900`. When in doubt, the effective value is always the one in the domain's `.env`.

To read settings in code, prefer `$_CONFIG`. When a key may also be read outside the web bootstrap (for example in helper scripts or on the CLI), core modules follow the `$_CONFIG` → `$_ENV` → `getenv()` cascade: if you read from just one source, the key can end up silently empty in contexts where that source was not filled.

## `$_GESTOR`: installation and request state

The `$_GESTOR` array plays two complementary roles: it holds fixed installation data (filled at boot) and gathers the live state of the current request (filled by the router and the modules).

### Installation state (set in `config.php`)

| Key | Content |
|---|---|
| `versao`, `id` | Gestor version (`2.10.13`) and the `conn2flow-` prefix |
| `ROOT_PATH`, `AUTH_PATH`, `AUTH_PATH_SERVER` | Gestor folder, `autenticacoes/` folder and the domain folder actually loaded |
| `bibliotecas-path`, `modulos-path`, `controladores-path`, `assets-path`, `contents-path`, `logs-path`, `plugins-path` | Internal system folders |
| `openssl-path` | Folder of the RSA keys inside the domain folder (`OPENSSL_KEYS_SUBDIR`, default `chaves/gestor/`) |
| `url-raiz`, `url-raiz-sem-lang` | `URL_RAIZ` (`/` or `/subfolder/`). The first one gets the language prefix when the URL carries it |
| `url-full`, `url-full-http`, `url-full-http-sem-lang` | `//domain/root/` and `https://domain/root/` (the latter always with `https`) |
| `linguagem-padrao`, `linguagem-codigo`, `languages` | `LANGUAGE_DEFAULT` (default `pt-br`), the request's active language and the comma-separated `LANGUAGES` list. Without `LANGUAGES` in `.env`, PHP emits a *warning* (`$_ENV['LANGUAGES']` is read without `??`) |
| `development-env` | `DEVELOPMENT_ENV`: reads resources from disk, relaxes the `Secure` cookie over HTTP and turns sanitization off |
| `variavel-global` | Markers `@[[`/`]]@` (database) and `[[`/`]]` (editing) |
| `bibliotecas-dados`, `bibliotecas` | Registry of available libraries and the list of always-loaded ones ([see](../reference/libraries/index.md)) |
| `asset-versions`, `asset-version`, `project-asset-version` | Cache tokens read from `assets/asset-versions.json` and `contents/asset-version.json` |
| `public-path`, `dist-path`, `dist-url`, `dist-manifest`, `dist-ativo` | Assets published to `public_html/dist/`, with `PUBLIC_PATH` and `ASSETS_DIST` |
| `pagina#contato-url` | `contato/` |

A project can add or override keys at this stage by creating `config-project.php` at the Gestor root, which is included at the end of `config.php`. That is usually where these live:

- `project-css` and `project-javascript` (including the `*-layouts-include` and `*-layouts-remove` variants);
- `project-page-tailwind-bundles`;
- `project-version`.

### Request state (filled at runtime)

| Group | Main keys |
|---|---|
| Route | `caminho` (segments), `caminho-total`, `caminho-extensao`, `language-in-url`, `page-languages`, `arquivo-estatico` |
| Control | `ajax`, `ajax-opcao`, `ajaxPagina`, `ajaxWidgets`, `opcao`, `paginaIframe`, `hotfix` |
| Page | `pagina` (HTML being assembled), `pagina#titulo`, `pagina#titulo-extra`, `pagina#id`, `pagina#framework_css`, `pagina#og`, `pagina-alerta`, `pagina-marcadores-finais` |
| Layout | `layout` (set by the module), `layout#id`, `layout#framework_css` |
| Module | `modulo` (from the page), `modulo-id` (from the controller), `modulo#<id>` (module JSON), `modulo-registro-id`, `interface`, `interface-opcao`, `adicionar-banco`, `atualizar-banco` |
| User | `usuario-id`, `usuario-token-id`, `usuario` (cache of `gestor_usuario()`), `session-id` |
| Output | `css`, `css-precompiled`, `css-compiled`, `css-fim`, `javascript`, `javascript-fim`, `html-extra-head`, `javascript-vars` (becomes the JS `gestor` object), `componentes`, `recursos-incluidos-hashes` |
| AJAX response | `ajax-json` (the module fills it and the router serializes it as JSON) |
| Caches | `variaveis[<module>]`, `paginas-variaveis`, `schema-tabelas`, `schema-campos`, `bibliotecas-inseridas`, `dashboard-toolbar-ativo`, `permissao-token-resultado`, `requisicao-crawler` |

## Controlled access: `gestor_get()`, `gestor_set()`, `gestor_has()` and `gestor_contexto()`

Handling a global array directly makes accidents easy, such as overwriting the root URL halfway through a request or reading a missing key without a fallback. As groundwork for a future object-oriented refactoring of the core, new code should favor the functions of the `GestorState` layer:

- `gestor_get(string $chave, mixed $padrao = null): mixed`: reads a value with a fallback and supports dot notation (e.g. `gestor_get('banco.conexao.host', 'localhost')`).
- `gestor_set(string $chave, mixed $valor): bool`: writes with validation and protects critical Core keys from accidental mutation.
- `gestor_has(string $chave): bool`: checks deterministically whether the key exists (dot notation works here too).
- `gestor_contexto(string $escopo): array`: extracts a bounded slice of the state (`modulo`, `usuario`, `sistema`, etc.).

See how these functions make the code cleaner and spare you from declaring `global $_GESTOR;` in every function:

```php
// Safe read with a default value in case the key does not exist
$host = gestor_get('banco.conexao.host', 'localhost');

// Explicit check before using the value
if (gestor_has('modulo-id')) {
    $contextoModulo = gestor_contexto('modulo');
}

// Safe write for ordinary request keys
gestor_set('pagina#titulo-extra', 'Order summary');
```

### Protected Core keys (immutable after boot)

To preserve the integrity of the environment, `gestor_set()` blocks changes to the following keys:

- `raiz-absoluta`
- `url-raiz`
- `linguagem-codigo`
- `versao-num`

Any attempt to overwrite one of these keys logs a warning in the system logs and returns `false`.

### 100% backward compatible

The `$_GESTOR` array is still the underlying storage. Existing code that reads or writes `$_GESTOR['key']` directly keeps working with no immediate migration needed.

## See also

- [Request lifecycle](request-lifecycle.md): when each `$_GESTOR` key is filled.
- [Installation](../guides/installation.md): how the `.env` is created and structured.
- The `c2f-global-variables` and `c2f-environment-configuration` skills.

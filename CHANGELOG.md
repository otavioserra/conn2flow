# Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed
- `gestor_variaveis_alterar()` takes the raw value and escapes it itself: code that escaped the value before the call must stop doing so (REQ-438).
- **Breaking:** PayPal uses only accounts from the Payment Gateways registry. The `PAYPAL_*` keys in `.env` and the `admin-environment` token are no longer read; they stay stored. Whoever used that mode must register the account under Gateways **before** updating, otherwise PayPal stops working. That account must be the default PayPal account, or the Site must be updated together with the Core: otherwise the old Site stops receiving its notifications on the route without a module (REQ-382).
- A PayPal account without `client_id` or `client_secret` cannot be configured (REQ-382).
- PayPal webhook on the route without a module (`/_gateways/paypal/webhook`): a notification confirmed by an account other than the default only reaches modules that declare `hooks.plataforma_gateways_confere_conta` (REQ-382).
- **Breaking for scripts:** `project:deploy` and `project:update-system` require `--confirmar-remoto` and the project ID written in the command for any project without `local: true` (boolean) in `environment.json`, and stop before compiling or sending anything. The default project is only published when it is local; unknown options, extra arguments and `--project` without a value are refused. The VS Code tasks that reach a server now go through `c2f` with the same rule (REQ-437).
- `--confirmar-remoto` takes no value in any command: `--confirmar-remoto=false` no longer confirms (REQ-437).
- **Breaking for scripts:** `manager:update-all`, `manager:sync-files` and `db:update` only reach a remote target with `--target=ID` written in the command and `--confirmar-remoto`; the flag without `--target` is refused, and a loose argument is no longer ignored (REQ-437).
- **Breaking for `environment.json`:** a `devEnvironment` that publishes over SSH or the API needs `"local": true` (JSON boolean); without it, those commands require `--target=__core__ --confirmar-remoto`. Local folder and Docker are unchanged (REQ-437).
- `-confirmar-remoto`, `-project` and `-target`, with a single dash, are refused by the commands with the remote lock (REQ-437).
- Commands with the remote lock refuse a repeated `--project`, `--target` or `--confirmar-remoto`, `--project` together with `--target`, and either of them without a value (REQ-437).
- **Breaking for scripts:** `auth:cookie` (`auth:generate`), `update:core`, `update:rollback` and `update:resolve` require `--confirmar-remoto` and the project ID written in the command for any project without `local: true` (boolean) in `environment.json`, and stop before opening any connection; a project missing from the file is refused even with the flag. Tools that run `update:resolve` for a remote project, such as the VS Code extension, must send the flag too; without it they receive the refusal, as JSON with `--json`. `auth:cookie` also refuses a `.env` that points to a database on another machine without the confirmation (REQ-437, BL-171).
- `css:rebuild` refuses `--confirmar-remoto` without `--project=ID` or together with `--gestor` (REQ-437, BL-171).

### Fixed
- The PayPal webhook answers 503, so that it is sent again, when the module fails, the database does not answer or the signature could not be checked (REQ-382).
- The `/signin-2fa/` screen shows why a code or password was refused (wrong, already used or expired), in the common and the administrator flows (REQ-438).
- The asset version ignores the line ending of text files, so the same file gets the same version on Windows and Linux (BL-171).
- The `pagina-simples-tailwindcss` layout is no longer empty in English, which left pages such as `/en/pages-index-search/` blank (BL-172).
- When the database refuses to confirm the change of the profiles allowed in the API, the previous `.env` comes back and the save is reported as failed; if the connection drops at that moment, the save is no longer reported as successful (BL-172).
- Changing the name in the profile no longer writes warnings to the PHP log (REQ-439, BL-172).
- On the variables screen, the name, description, group and value show as typed, and Edit, Cancel or changing the type no longer alters texts with `&`, `<` or HTML entities (REQ-439).
- The expiry of API keys and the end of an access lock are shown on the database clock, like the other dates on screen (REQ-439, BL-171).

### Security
- An `@[[…]]@` marker reads only presentation text: global variables, the ones of the page module and of the modules the page uses, and texts from a project, a plugin or the panel. A refused marker behaves as a missing variable, and the PHP log gets `marcador de variável recusado` with the module and the id and without the value. If an old text of your site stops showing, open the variable in the panel and save it with some change, in the value or in the description. Reading on the server does not change. Updating is recommended (REQ-439).
- Record data always comes out as text in select fields, in the classic listing, in the administrative screens, in notices, in form e-mails, in form fields and attributes, in the hidden fields that return the query string and in the page JavaScript, through a single function (`gestor_texto_html()`). A marker inside `$_GESTOR['javascript-vars']` is no longer replaced (REQ-439).
- Variable lookups and updates escape the id, module, language and value in SQL; text that cannot be an id no longer reaches the database. Updating is recommended (REQ-438, P0).
- The public page search term, the user name in the panel, in the history, in the team, in the API keys and in the tab title, the form submission fields and the record id taken from the request are always shown as text. Updating is recommended (REQ-438, P0).

## [3.3.0] - 2026-12-16

### Added
- Native user avatar: gallery from `admin-arquivos` for users with access, safe GD upload for customers, SHA-256 Gravatar fallback and removal at any time; shown in the Topbar and the Editbar (REQ-364).
- "Personalizations" tab in `/perfil-usuario/`: Editbar toggle (`editbar_ativa`, honored by `gestor.php`), Gravatar, width, reduced motion, language and Dashboard preferences (REQ-364).
- Icon logo and favicon in `admin-environment` (`SITE_LOGO_ICON`, `SITE_FAVICON`), with the `pagina#logo-icone-url` marker and the favicon injected into `<head>` with a fallback (REQ-369).
- Zero-dependency UI 3.0 Motion Layer: motion tokens (`--c2fc-dur-*`, `--c2fc-curva-*`), global `prefers-reduced-motion`, enter and exit transitions for `<dialog>`, drawer, palette and picker, a sliding FLIP indicator and the `c2fControles.movimento` API (REQ-360).
- Board: Transformer selection with 8 handles and rotation of free objects, magnetic snap with guides (Alt disables it) and keyboard moves with deferred saving (REQ-361, REQ-362).
- Empty states with animated SVG scenes (`window.c2fVazio`, static under reduced motion) that tell an empty base from a search with no results, and a live preview in the template grid (REQ-361, REQ-362, REQ-365).
- Distributed channel: batch transport `banco_distribuido_lote(queries[])` in a single `/db` POST (deduplication, blocks of 50, table locks, sequential fallback for older sites), per-request column cache in `banco_campos_nomes()`, memo of deterministic reads and the `X-C2F-Dist-Db-Stats` header with an N+1 warning in the log (`DISTRIBUIDO_DB_STATS`, `DISTRIBUIDO_DB_ALERTA_POSTS`) (REQ-370).
- Per-resource Tailwind build with a persistent Node worker and a parallel pool (`--jobs`, `--tailwind-mode=auto|worker|cli`, `TAILWIND_JOBS`, `TAILWIND_MODE`), per-thread scan cache and a machine-wide build queue (`TAILWIND_QUEUE`) (REQ-359).
- Navigation loading layer restricted to the distributed iframe (`navloading` capability) (REQ-369; BL-093).

### Changed
- Distributed URL without `/distribuido/` when the slug does not collide with a local module (the alias is kept), and a single spinner in the iframe (REQ-358).
- Distributed iframe: height follows the content with scrolling only in the parent, dialogs in the visible area, shadow and loader immune to the Editbar offset, a capability handshake (older parents keep the previous behavior) and links to another module of the same run opened through the parent (REQ-361, REQ-362).
- The UI 3.0 tooltip (`data-c2f-dica`) becomes a single floating balloon (`fixed`/popover) with viewport collision, hidden while dragging or with an open select; tooltips and bilingual `aria-label` (PT-BR/EN) on the topbar, sidebar, shared components, Core modules, every Core switch and color pickers (REQ-365, REQ-366, REQ-369).
- Editbar without horizontal scroll: real measurement compacts labels and collapses tools into a `•••` menu, in the main bar and in Edit Page mode (REQ-363).
- Mobile (iPhone): icon logo in the Editbar and in the Topbar below 640 px without colliding with `Ctrl+K`, dropdowns kept inside the viewport and a tappable close button in the command palette (REQ-369).
- Sliding FLIP indicator on every tab list, including the HTML editor (REQ-362), and UI 3.0 selects in the Topbar user menu (REQ-366).
- Database connection opened in `utf8mb4` (falling back to `utf8`) and the listings' language filter with `data-c2f-select` (REQ-358).
- Submitting a form whose invalid field is hidden in a closed tab opens that tab and focuses the field (pair of Site REQ-255).
- CodeMirror 5.65.20 addons (fold, autorefresh, simplescrollbars) served from the local vendor, without `cdnjs` (REQ-370).

### Fixed
- `atualizacoes_choques.diff` converted to `utf8mb4` by an idempotent migration, so emojis are stored (REQ-358).
- Step changes in `forms` sequences no longer jump while scrolling (REQ-358).
- "Add element" and "Display options" panels of the HTML editor anchored to the open visual editor dialog again (regression from REQ-357) (REQ-366).
- Distributed shadow hole rounded into the iframe, with no light line at DPR 1.1; the Board's `Esc` ignores hidden `aria-modal` dialogs (REQ-361).
- Tooltips above the tab bar, and the widget settings modal no longer cut off or leaking its shadow under the Editbar (REQ-365).
- Raw quotes in the "Load more" switch tooltip, raw "Select all" markers in `usuarios-perfis` and `equipe`, and widget edit wrapper overflow at 375 px (REQ-363, REQ-366, REQ-369).
- Avatar URL built on the absolute base, without protocol loss or language segment (REQ-364).

### Security
- Avatar endpoints: the gallery rejects `avatares/`, uploads get a `u<id>-` prefix, the previous file is deleted only when no other user uses it, the session user id is enforced (403/401/400) and Demo mode without a contents path answers 503 (REQ-364).

## [3.2.0] - 2026-12-15

### Added
- Remote MCP server at `/_api/mcp/` (stateless Streamable HTTP): 6 read tools, 3 write tools through `api-crud` and soft-delete only, with its own rate limit (`API_MCP_RATE_LIMIT_*`), rejection of foreign `Origin` and auditing without arguments or tokens (REQ-356).
- Scopes for personal access tokens (`read`, `write`, `mcp:read`, `mcp:write`, `mcp:delete`, `deploy`), enforced in the API router; older tokens count as `read+write+deploy`; "Token for AI assistant" shortcut in the user profile (REQ-356).
- AI model catalog in `admin-ia`: models registered per server, with a per-server default and the official host required for official providers (REQ-356).
- UI 3.0 navigation in the admin panel: sub-navigation, breadcrumb, drawer and a `Ctrl+K` command palette, including distributed modules and inside the iframe (REQ-352).
- UI 3.0 typographic scale tokens and an automatic compliance guard over the Core modules (REQ-352).
- Search indexing block per domain or global (`robots.txt`, `X-Robots-Tag`, sitemap), configurable panel logo and `APP_ENV` and `MAIL_REDIRECT_TO` controls in `admin-environment` (REQ-355; BL-068, BL-046, BL-060).
- Cron with schedules (expression or time), overlap lock and a single clock (REQ-355; BL-021).
- Per-stage timing in the CLI (`manager:update-all`, `project:update-all`, `project:deploy`, `resources:sync`, `css:rebuild`, `db:test`) (REQ-351).
- `sdd.keep_menu` option in `docs:build` (default `true`): with `false`, the MDD group leaves the generated sidebar without removing pages (REQ-357).
- Distributed modules: navigation inside the iframe is reflected in the parent site's address bar (history and back), and re-entry after a lost session is signaled to the parent (REQ-354; BL-071, BL-067).

### Changed
- Shared Core modals (HTML editor, visual editor, AI prompts and page preview) migrated from `.ui.modal` to native `<dialog>`, with an adapter compatible with `$.fn.modal` and the new `c2fControles.modal` API (REQ-357).
- UI 3.0 compliance across Core modules, with a hardened `<select>` that no longer leaks the native box (REQ-352).
- The CLI updater's database stage runs in an isolated subprocess, with output reading that does not hang on Windows (REQ-355; BL-066).
- Coordinated loading and edge hint in the distributed iframe; implicit listing at the root of a delegated module (REQ-354).

### Fixed
- `comunicacao.php` honors `EMAIL_SECURE` (`tls`/587, `ssl`/465, `none`) (REQ-355; BL-020).
- `configuracao` rejects POSTs truncated by `max_input_vars` (REQ-355; BL-022).
- The `forms` widget resolves `option-choice`, `option-select` and `password-toggle` from the form's template blocks; same fix in `forms-search` (REQ-357).
- The `admin-plugins` `acao` route called a missing function; it now follows the legacy flow (REQ-354).
- OAuth primary domain falls back only to a public host and no longer loops behind a TLS proxy (REQ-354; BL-059).
- `galleries` carousel no longer lets the image overflow (REQ-354; BL-069).
- The browser Demo (PHP-WASM) boots again: the bundle now carries `site-noindex.php` and `site-logo.php`, required by `gestor.php` since REQ-355.

### Security
- Core security audit with fixes for authentication, CSRF, SQL injection and XSS across libraries, API, sign-up and admin modules (REQ-353).
- State-changing operations now require POST (405 with `Allow: POST`); integrations that called them by GET may be affected (REQ-353).
- 2FA attempt limit (`AUTH_2FA_MAX_ATTEMPTS`, default 5; 0 disables) (REQ-353).
- TLS verified in the updater (`ATUALIZACOES_CA_BUNDLE`), in plugins (`PLUGINS_CA_BUNDLE`) and strict in the API deploy scripts and client (REQ-353, REQ-354, REQ-355; BL-081).
- OAuth `url_redirect` validated, with optional `OAUTH_REDIRECT_ALLOWLIST` (REQ-354).
- Sensitive `admin-comunicacao` actions restricted to administrators (REQ-354).
- A token in the API URL returns 400; compatible AI providers block loopback, link-local, metadata and NAT64 addresses (REQ-356).

## [3.1.9] - 2026-12-12

### Added
- Sequenced `forms` widgets: several instances can form one flow on the same page or across chained pages (`sequence_group`, `step`, `total_steps`, `next_step`, `next_url`), with the sequence token kept in the session; per-instance `omit_fields` and `submit_label` (REQ-349).
- OAuth sign-up hook: `oauth_authenticate_code` returns `email_verified`, and the callback applies the `perfil-usuario/oauth.usuario-novo` filter, linking only to an active account with the same e-mail (REQ-349).

## [3.1.8] - 2026-12-10

### Added
- Global language filter ("All languages" / active languages) and Language column across administrative listings of multilingual modules, preserving user preference (REQ-347).
- Edit and clone records from another language via explicit `?record_lang=<lang>` parameter (validated against active languages) without switching the admin panel language, with a UI 3.0 record-language banner, AJAX prefilter propagation, and support for `edit/` and `clone/` routes across Core modules (REQ-348).

## [3.1.7] - 2026-12-10

### Fixed
- Public pages of distributed modules on the Central, such as contact and subscription pages, are accessible to visitors again, including their public AJAX handlers. Administrative routes keep their 403 boundary outside an authorized profile or validated distributed context (REQ-346).
- Resource updates preserve creation and modification dates when the source omits them; redeploying unchanged content no longer changes its publication chronology (REQ-345 / BL-052).

### Changed
- Memory archiving supports recursive folders, separate preserved originals and compacted summaries, and a thematic folder catalog (REQ-341).

## [3.1.6] - 2026-12-09

### Added
- Mercado Pago: change the card of a subscription (`mercadopago_assinatura_trocar_cartao()`, sends only the one-time card token) and read the current card (`mercadopago_assinatura_cartao()`: brand from the subscription; last four digits, expiry and holder only when the last payment used that same card) (`REQ-343`).

### Fixed
- Database updates over SSH no longer load the `.env` of a test folder: the remote runner exports `SERVER_NAME` from the project `url`, and the `.env` fallback skips `*.invalid` folders and prefers one that declares `DB_DATABASE` (`REQ-344`).
- The distributed module iframe no longer loses its context after the session lifetime while in use: the channel session cookie now slides with activity, and the CSRF refresh route answers a JSON `401` (`DISTRIBUTED_CONTEXT_EXPIRED`, with the client re-entry address when known) instead of an empty `401` or a cross-origin redirect (`REQ-344`).

## [3.1.5] - 2026-12-08

### Added
- Demo mode: a disposable SQLite database per visitor with IndexedDB recovery and a Demo bar, the Gestor running in the browser with PHP-WASM and a signed bridge for `central-module` modules, and selective `.c2fdemo` export and import packages (`REQ-332`).

### Changed
- The distributed overlay and the project now keep separate authorship layers. The overlay no longer overwrites the project's `config-project.php` or its own resources, and distributed public routes use the project's public layout (`REQ-342`).

### Fixed
- A partial overlay is preserved, and the site layouts with sign-in keep working after the overlay is applied (`REQ-342`).

## [3.1.4] - 2026-12-08

### Added
- Mercado Pago recurring subscriptions through the Preapproval API: create (with a card token or a hosted `init_point`), read, cancel, pause, resume and reprice. The gateway declares `supports_recurring`, which `recurring=false` turns off (`REQ-340`).
- The `subscription_preapproval` and `subscription_authorized_payment` webhooks become canonical subscription events. Each is confirmed by fetching the resource with the gateway's own credentials before it is accepted. One-off payments are unchanged (`REQ-340`).

## [3.1.3] - 2026-12-08

### Changed
- Distributed panel links use the client site's domain, including middle-click and new tabs. Modal backdrops extend across the surrounding panel, and iframe labels use `aria-label` (`REQ-338`).

### Fixed
- The distributed picker loads the client's file library and uses one backdrop. Embedded panels skip the language widget iframe that the browser blocked with `X-Frame-Options` (`REQ-339`).

### Security
- Distributed SQL uses a linear table scanner without PCRE. Queries fail closed if distributed routing cannot be verified, and the signed channel supports 4 MB of SQL and 8 MB envelopes with gzip (`REQ-337`).

## [3.1.2] - 2026-12-04

### Added
- Conn2Flow Premium panel: shows the signed plan and a "Disconnect" action that pauses every distributed panel of the installation until an administrator reconnects (`REQ-334`).

### Changed
- The distributed module connection now belongs to the installation. The access/refresh bundle is stored encrypted (AES-256-GCM, `MODULO_DISTRIBUIDO_SECRET`) in the client database, refreshed under a per-installation lock, and survives local logout, user switches, other browsers and PHP session expiry. Only "Disconnect" or a refusal from the Central ends it (`REQ-336`).
- The file and image picker inside a distributed module opens the client's own `admin-arquivos` and stores the client's public URL (`REQ-335`).

### Fixed
- The distributed frame follows the client's Tailwind layout, profile permissions redirect to an allowed page with the access-denied alert, and the file upload screen got its final UI 3.0 finish (`REQ-334`, `REQ-184`).

## [3.1.1] - 2026-12-03

### Added
- Manage parked domains and choose the primary domain in `/admin-environment/` (`SITE_PARKED_DOMAINS` and `SITE_PRIMARY_DOMAIN`). Installation domains under `/autenticacoes/` are protected from removal in the panel. The primary domain is used to resolve external URLs and OAuth endpoints, and cookies use the request host (`REQ-327`).

### Changed
- All controls in `/admin-environment/` now follow UI 3.0 (`c2fc-*`) in both Portuguese and English (`REQ-328`).

### Fixed
- The English HTML sanitization selects now match their Portuguese equivalents (`REQ-328`).

### Security
- Escape `HTTP_USER_AGENT` before writing to `usuarios_tokens` and `oauth2_tokens`, and strictly validate CIDR ranges in `TRUSTED_PROXY_IPS` (`REQ-327`, P0).

## [3.1.0] - 2026-12-03

### Added
- Distributed modules (`REQ-315`/`REQ-316`/`REQ-319`): a universal frame on the customer's site, the official sign-in and the account portal inside the frame, the plan's menu and Dashboard with group names, generic `usuarios-perfis` hooks for external modules and operations, delegated scope and a session fallback in the protocol.
- Social sign-in (`REQ-321`/`REQ-322`): step-by-step Google and Meta guides in `admin-environment`, a connection test, social providers first on `/signin/`, and the user email column in `/usuarios/`.
- User data deletion for LGPD and Meta (`REQ-323`): public instructions at `/exclusao-de-dados/` and `/en/data-deletion/` with a receipt without personal data, self-service in `/perfil-usuario/` that protects the last admin, the signed `POST /_api/auth/meta-data-deletion` callback and the `usuario.excluir-dados` hooks.
- Social sign-in inside the distributed module frame opens a Central popup and returns to the frame through single-use codes, `postMessage` and polling (`REQ-325`). "Sign up" opens in a new tab from the frame.
- `usuarios_tokens.metodo_login` (migration `20261203140000`): sessions record how they signed in (password, email code, Google, Meta, sign-up, distributed, with `+2fa`), and the Sessions & Devices cards show the method and a 2FA badge (`REQ-326`).
- `TRUSTED_PROXY_IPS` (IP or CIDR) lists reverse proxies whose `X-Forwarded-For` / `CF-Connecting-IP` identify the client.

### Changed
- The Core pipeline resolves its transport without depending on Docker: HestiaCP over SSH, an active Docker or the remote API, with `--target` (`REQ-314`).
- Module groups were reorganized, with a live filter and per-module hooks in `/usuarios-perfis/` (`REQ-320`).
- The language switch pairs pages by `id` and resolves translated slugs and `hreflang`, keeping the installation origin (`REQ-324`).
- The `/signin/` method switch is a segmented control of `<button>` elements with an active state and `aria-selected` (`REQ-325`).

### Fixed
- Editbar no longer compensates the toolbar offset twice, and layout `tailwind_dependencies` propagate transitively to page bundles (`REQ-313`).
- Direct access to distributed modules in the Central is blocked for customer accounts (`REQ-317`, security).
- Distributed frame: sign-in without header and footer, consistent padding and width, and the top bar closes on a click inside the frame (`REQ-318`).
- OAuth: refresh refusals are told apart and preserved over the HTTP transport; `c2fControles` selects work inside modals (`REQ-320`) and with the Editbar (`REQ-321`).
- Sessions no longer show "Unknown IP": `ip_get()` reads forwarding headers only behind a trusted proxy, recognizes loopback (`127.0.0.0/8`, `::1`) and falls back to `REMOTE_ADDR` instead of `null` (`REQ-326`).

## [3.0.21] - 2026-12-01

### Added
- Manage active languages (`LANGUAGES`) in the Language Settings tab of `admin-environment`. The list combines languages already configured with entries from available Core and project `resources.map.php` files. Labels use `language-label-<code>`, then the name in the map, then the code.

### Changed
- The interface and server keep the default language (`LANGUAGE_DEFAULT`) active. Saves validate the updated `.env` with the Dotenv parser and replace the file atomically under an exclusive `flock` lock.
- `gestor/config.php` and `gestor/gestor.php` share language-code normalization through `gestor/bibliotecas/idiomas.php`, keeping the selector, preference cookies and multilingual routing consistent.
- Synchronized the canonical MDD skills and updated the language activation checklist.

## [3.0.20] - 2026-11-26

### Added
- UI 3.0 tabs (`data-c2f-abas`) wrap onto new lines instead of scrolling sideways. Below 640 px, groups with three or more tabs show a compact section picker with the active tab's name and icon. Choosing an option clicks the original tab, so module handlers and the remembered tab keep working. Opt out with `data-c2f-abas-sem-seletor-mobile`.
- Modal `<dialog>` windows and drawers close when the user clicks the backdrop. A text selection dragged from inside the dialog does not close it, dialogs opened with `show()` are not affected, and `data-c2f-sem-fechar-fora` turns the behavior off.

### Changed
- `c2fControles.aviso` is the single UI 3.0 notice (toast): an icon per type, a repeated message replaces the previous one, at most three on screen, the timer pauses on hover, and notices appear above an open modal `<dialog>`.
- Control styles are scoped to their containers, so generic module rules such as `button { background: … }` no longer override the tab picker or the notice close button.

## [3.0.19] - 2026-11-26

### Added
- The `admin-arquivos` file picker supports scoped file providers through the `admin-arquivos/provider.request` hook. Pickers opened without a provider continue to use the standard file list.
- The UI 3.0 tabs remember the active tab for the browser session. A tab specified through the URL takes priority over the saved selection.

### Fixed
- Project updates through `/_api/project/update` and the system updater now publish `public_html/dist/` and its manifest on the destination server, without requiring SSH or a separate CLI command there. The CLI uses the same PHP publishing library, and files absent from the source are preserved.

## [3.0.18] - 2026-11-24

### Added
- Pluggable Payment Gateways (`REQ-301` / `BATCH-310`): `mercadopago.php` library, universal `pagamentos-gateways.php` contract (priority, installment capabilities, render modes, sync, refund) and canonical bridge in `plataforma-gateways.php`; per-form generic e-mail toggle (`"email": {"enabled": false}` / `enviarEmail => false`) in `formulario.php`.
- Mercado Pago Orders API v1 (`REQ-305` / `BATCH-314`): card (installments), Pix and refunds via `/v1/orders`; webhook `type=order` validated by HMAC and resolved through an authenticated `GET /v1/orders`.
- Messaging Evolution (`REQ-304` / `BATCH-313`): `MAIL_REDIRECT_TO` (locked outside non-production), automatic `AltBody` and timeout, multi-channel `comunicacao_mensagens` table with `comunicacao.drivers` contract, hybrid queue with rate limit and exponential retry via `admin-cron`, and the new `admin-comunicacao` module (history, preview, resend, settings).
- SEO (`REQ-303` / `BATCH-312`): `<link rel="canonical">` in head, `og:image:width/height/type` read from the local file, `og:url` = canonical, flow-step and token pages excluded from the sitemap, memory docs without private links.
- Editbar / Site Toolbar (`REQ-302` / `BATCH-311`): dynamic measurement of the real toolbar height and offset of the main layout and top `fixed`/`sticky` elements.

### Fixed
- SMTP password no longer leaks into logs or the persisted payload (`REQ-304`).
- `admin-comunicacao` e-mail preview replaces `src="cid:..."` with a `data:` URI of the original embedded image, so the logo no longer appears broken in the preview iframe (`REQ-304`).
- Queue mutations require POST + CSRF and queue reservations are serialized by a MySQL lock (`REQ-304`).

### Notes
- Team Management (`REQ-297`) was already shipped in 3.0.16 and is part of this line.

## [3.0.17] - 2026-11-05

### Added
- Project-Themable UI 3.0 Controls (`REQ-300` / `BATCH-308`): CSS action tokens in `controles.css` (`--c2fc-acao*`) allow project themes to customize action, focus and ring colors seamlessly. Added support for top-layer `<dialog>` overlay nesting in `c2fControles.dialogo`, project-level control layouts (`$_GESTOR['project-controles-layouts']`), customizable panel container (`c2f-painel-pagina`), and per-page layout override (`$_GESTOR['project-paginas-layout']`).
- Interactive Calendar & Dynamic AJAX Selects (`REQ-300` / `BATCH-309`): new `c2fControles.calendario` for date inputs with keyboard navigation and available-date highlights (`BL-050`), hybrid AJAX dynamic search for large select dropdowns with debouncing (`BL-048`), and replaced native browser confirms with UI modal dialogs in `admin-cron` and `admin-environment` (`BL-049`).

## [3.0.16] - 2026-11-05

### Added
- Team Management & Sub-users (`REQ-297`, `REQ-298`, `REQ-299` / `BATCH-305`, `BATCH-306`, `BATCH-307`): new canonical `equipe` module and profile Team tab allowing owner accounts to manage team members with dedicated sub-user profiles and permissions. Added `id_usuarios_pai` on `usuarios` and `max_sub_users` quota on `usuarios_perfis` with canonical helper `usuario_organizacao_id()`. Includes member CRUD, password reset, modal confirmations and mobile responsive UI.
- Subscription Cascade Lock (`REQ-299`): automatically propagates account lock or expired/inactive subscription from parent account to all team sub-users across web sessions, OAuth token issuance/refresh and personal tokens.

### Fixed
- Menu Icons (`REQ-299`): consult Fomantic-to-Lucide icon mapping before early return on single-word classes, ensuring legacy menu icons render correctly.
- Widget Catalog: use template `nome` column in record catalog (`html-editor.php`).
- Security Test Fixture (`REQ-296` / `BATCH-304`): replaced upload test fixture with an inert payload, preventing Windows Defender false-positive heuristics during local testing.

## [3.0.15] - 2026-10-21

### Changed
- Documentation (`REQ-292`): `c2f docs:build` publishes the Core engineering memory (`memory/`, MDD) under `/docs/mdd/` (configurable with `sdd.slug`), keeping the `docs-sdd-*` page ids. Engineering memories and the derived `index.md` files from `mdd index` stay out of the publication. Release notes for the 3.0 series were added to What's New.

### Fixed
- Resource sync (`REQ-292`): when the sync changes the `caminho` of an existing page, the old path goes into `paginas_301`, as the panel already did. Moving a page by its resource no longer leaves the old link on 404.
- Panel Updates (`REQ-286` / `BATCH-295 r3`): allow legacy pending removal clashes on migrations control file (`db/.c2f-migrations-*.json`) to be kept and resolve as superseded.

## [3.0.14] - 2026-10-20

### Fixed
- Static Assets & Dist Synchronization (`REQ-289` / `BATCH-297`): automatically resynchronize changed `public_html/dist/` assets (`.manifest.json`) on every system update (CLI and panel) and project API deploy. When minified sources (`.min.js`, etc.) are updated by a release, `instalacao_dist_ressincronizar()` detects differences, updates the published distribution files, and bumps their cache-busting tokens (`?v=`), ensuring browsers receive fresh frontend bundles without requiring manual `assets:publish`.

## [3.0.13] - 2026-10-20

### Fixed
- Panel Updates & Clash UI (`REQ-286` / `BATCH-295 r2`): regenerated minified JS (`admin-atualizacoes.min.js`, `admin-categorias.min.js`) so that bulk clash decisions and modal controls reach production environments; added CI guard test `MinifyDerivadosReq286Test` to fail if any minified file is stale.
- Panel Updates UI (`REQ-286` / `BATCH-295 r2`): clash list navigation, pagination, filter toggling and bulk decisions now swap content in-place without page reload, keeping tab position, scroll state, and live pending badge counts.
- Deploy & API (`REQ-286` / `BATCH-295 r2`): project deploy via API now elevates session `wait_timeout` to prevent connection drops on MariaDB/MySQL servers during prolonged file transfers.
- Router & 404 Performance (`REQ-288` / `BATCH-296`): resolved ~6 s delay on non-existent URLs before redirecting to `/404`. The other-language page lookup now queries only the record ID using the `(language, caminho)` index without reading full HTML/CSS fields from the database, reducing 404 routing from ~7.8 s to ~26 ms.

## [3.0.12] - 2026-10-20

### Added
- Panel Updates & Clash Management (`REQ-286` / `BATCH-295`): bulk decisions (keep all / overwrite all) for pending clashes with modal confirmation, paginated clash list, and auto-resolution of superseded clashes across deliveries.

### Fixed
- Panel Updates & Clash Management (`REQ-286` / `BATCH-295`): eliminated false-positive clashes by treating system artifacts (`vendor/`, `db/data/`, `*.min.js`, `*.precompiled.css`, asset manifests) and core `config.php` as owned by their layer, marking overrides as automatically resolved; ignored CRLF line-ending differences; excluded migration cache tracking files from delivery manifests; converted `atualizacoes_choques` table to utf8mb4 and added persistent logging for failed clash inserts.

## [3.0.11] - 2026-10-20

### Fixed
- Deploy & Installation (`REQ-285` / `BATCH-294 r2`): fixed HTTP 500 during `project:deploy` when recording large numbers of file clashes on servers with strict PHP-FPM memory limits. `instalacao_choques_registrar()` now writes clashes streamed one at a time atomically instead of buffering all diffs in a single memory structure, registers clashes before writing the manifest (aborting manifest update on error to prevent stale tracking), and raises the API file-step memory limit to 1 GB while excluding the uploaded temporary zip from the delivery package.

## [3.0.10] - 2026-10-20

### Fixed
- Panel updater (`REQ-285` / `BATCH-294`): fixed database step in panel updates reading shadowed project `db/data` seeds instead of the delivered core data files, which caused 4,637 core records (including the `admin-atualizacoes` module page itself) to be erroneously withdrawn, resulting in HTTP 404 at finalize. Added `instalacao_core_dados_dir()` to source core seeds from delivery backups on conflict.
- Panel updater (`REQ-285` / `DEC-136`): withdrawal of records and files now defaults to preserving them as pending conflicts ("retirado") rather than automatically deleting/deactivating them, requiring explicit confirmation (`--confirmar-retirada`) for deletion.
- Panel updater (`REQ-285`): the `finalize` AJAX step now receives the same memory and execution limits (`atualizacoes_web_recursos()`) and fatal lock release guard as earlier steps, and displays HTTP status codes in the panel log upon failure.

## [3.0.9] - 2026-10-20

### Added
- Modules RESTful CRUD API engine (`REQ-283`): new canonical `api-crud.php` library exposing standardized REST operations (list, get, create, update, delete, status, clone) for opt-in modules (`api.crud` in `{modulo}.json`). Includes field allowlists for reading and writing, strict RBAC requiring module access in `usuarios_perfis_modulos` plus granular operation checks, optimistic concurrency (HTTP 409 on version conflict), proven writes, and full internationalization (`gestor_variaveis` in pt-br and en). Enabled for `admin-categorias`.

### Fixed
- Deploy & Installation: conflict diff in `instalacao-manifesto.php` now checks file size against safety threshold before reading, preventing PHP `memory_limit` exhaustion (HTTP 500) during `project:deploy` on large seed files (`REQ-284`).
- Tailwind build: cache keys for per-resource compilation are now portable across directories, worktrees and drive letters (`gestor:/core:` relative prefix). The automatic layout/bundle scan now excludes `db/data/`, `logs/`, `backups/`, `temp/`, eliminating dead classes and accelerating compilation (`REQ-284`).
- Resources compilation: text resources in `atualizacao-dados-recursos.php` now have LF line endings normalized, preventing false-positive version bumps and database updates from git CRLF checkouts (`REQ-284`).

## [3.0.8] - 2026-10-16

### Fixed
- Deploy: SSH rsync transport now ensures files are written with the target site's owner and group (`--chown`) even when connecting as root (`REQ-281`).
- Panel updates: release `deploy.lock` whenever an in-panel update step encounters any error, not only fatal PHP errors (`REQ-280`).
- Panel updates: detect stale lock owner processes via `posix_kill($pid, 0)` when `/proc` is inaccessible due to PHP `open_basedir` restrictions (`REQ-280`).

## [3.0.7] - 2026-10-15

### Fixed
- Panel updates: prevent database connection timeouts on servers with short `wait_timeout` (`REQ-279`). The database update session and the web updater now raise their session-level `wait_timeout` to at least 8 hours (session-only, never touching global configuration), preventing `2006 MySQL server has gone away` errors during prolonged JSON reads following migrations.

## [3.0.6] - 2026-10-15

### Fixed
- Panel updates: guarantee delivery of core updater files even when manifests are stale (`REQ-278`). When applying updates, the core updater's own files (`controladores/atualizacoes/`, `modulos/admin-atualizacoes/`, `deploy-lock`, `db-data`, `instalacao-*`, `atualizacoes-*`) are now unconditionally delivered whenever the incoming version differs, preventing outdated updater code from executing during subsequent steps while preserving previous copies in the delivery snapshot.

## [3.0.5] - 2026-10-15

### Fixed
- Panel updates: prevent orphan locks and memory exhaustion during in-panel system updates (`REQ-277`). Registers shutdown handlers across web update steps (`start`, `deploy`, `db`) to ensure `deploy.lock` is released gracefully upon fatal errors, raises request `memory_limit` to at least 1 GB, detects stale lock owner processes on Linux (`/proc`), and adds an in-panel action to safely release panel update locks and retry.

## [3.0.4] - 2026-10-15

### Added
- Pages visibility and private direct links (`REQ-275`): `admin-paginas` and `publisher-pages` now support setting pages as publicly visible (default) or accessible only via private direct link (`?acesso=<hash>`). Non-visible pages are hidden from sitemaps and index widgets, return 404 to unauthorized visitors, remain accessible in authorized sessions and to panel administrators, and support single-click link regeneration.
- Restricted site access: trusted browser pass for anonymous browsing (`REQ-274`). Administrators can authorize the current browser from `admin-environment` to navigate the public site as an anonymous visitor while `SITE_RESTRICTED_ACCESS` remains active for the general public. Includes HMAC-SHA256 signed HttpOnly cookie, custom validity window, single-browser revocation, and instant global revocation via `.env` salt rotation.

## [3.0.3] - 2026-10-15

### Added
- Forms: new "Domain" (`domain`) field type with FQDN validation (RFC 1035/1123) on client and server, internationalized validation messages, and resilient field error UI support (`REQ-273`, `REQ-130`).

### Changed
- Forms: `formulario.js` decoupled from visual utility classes; now applies only semantic state classes (`has-error`, `c2fc-campo-invalido`, `c2fc-campo-msg-erro`, `c2fc-contador-excedido`, `c2fc-form-msg-erro`) with styling managed cleanly in `form-ui.css` (`REQ-131`).

### Fixed
- Dashboard: access denial on `dashboard/` renders the panel access denied screen (403) instead of triggering an infinite redirect loop when the user profile lacks dashboard permission (`REQ-131`).
- Installer: assigns the `administradores` profile to initial admin accounts created without an assigned profile (`REQ-131`).

## [3.0.2] - 2026-10-14

### Fixed
- System update with project tables: the database sync completes its contract from `project-schema-metadata.json`; project tables such as `publisher` were treated as new and failed with a duplicate key (`REQ-272`).
- System update: a failed database sync now fails the update instead of ending as success with the previous seeds (`REQ-272`).

## [3.0.1] - 2026-10-14

### Fixed
- Deploy through the API: the maintenance screen (`req-210`) answered 503 to the post-deploy health check (`req-198`), so every project deploy was rolled back. Maintenance is now turned off before the check (`REQ-272`).
- System update through the panel from 2.10.x: the database sync now loads `db-data.php` itself; the old process had `gestor.php` loaded, the seeds never synced and the panel kept the previous version's layouts (`REQ-272`).
- Database sync: JSON booleans in seeds (`"sem_permissao": false`) are written as 0/1; PDO sent `false` as an empty string and strict MariaDB/MySQL rejected new rows (`REQ-272`).

## [3.0.0] - 2026-10-14

Major release: the admin panel moves to Tailwind CSS, the Dashboard gains a widget area and the board, and system updates become safe, automatic and reversible.

### Added
- Admin panel: every administrative module migrated from Fomantic-UI to Tailwind CSS v4, with a shared control library, native dialogs replaced, Tailwind listing (multi-column sort), create/edit/view screens and a harmonized design system (`req-190`, `req-219` to `req-224`, `req-238` to `req-243`).
- Dashboard: module grid in three sizes with isometric covers, widget area with per-profile layouts, saved layouts, permissions and per-widget settings, grid and free-board modes, full window and floating options (`req-226`, `req-227`, `req-236`, `REQ-247`, `REQ-248`).
- Board: free objects (text, shape, image, icon, button), hide per screen width, background image and Google Fonts; named system boards with duplicate and versions; "Board" widget for any page; "Board Pages" module (`dashboard-pages`) with HTML editor, templates and AI mode; ready-made board templates; `c2f:analytics` measurement (`REQ-250` to `REQ-255`, `REQ-258`, `REQ-259`, `DEC-134`).
- Updates: layered manifest, deploy lock, full backup, snapshot, health check and automatic rollback; per-file clash resolution in the panel, API and CLI (`c2f update:conflicts`, `update:resolve`, `update:rollback`); system update through the API in the background (`c2f update:core`); automatic updates with Manual and Automatic tabs (`req-197` to `req-201`, `req-245`).
- Core: home page and layout per user profile (1:N, multi-layout compilation); system tables authored in `resources/` with language-free seeds; `GestorState` with controlled `gestor_get/set/has`; partitioned seed tables with validated manifests (`req-196`, `req-202` to `req-204`, `req-229`, `req-234`).
- AI: provider layer for Gemini, Claude, OpenAI and compatible APIs (text and image, key in header) and extension points to authorize AI requests and report usage (`req-260`, `req-262`).
- Extensibility: general extension point for panel screens (`interface` / `pagina`) (`req-261`).
- Modules: `presentations` (slide decks) and `cookie-consent` (notice and preferences, consent read on the server) (`req-208`, `req-209`, `req-214`).
- Distributed modules: standard login, secure handshake and bridge, local catalog, account state through the channel, origin confirmation and session key (`REQ-092`, `req-213` to `req-218`).
- Payments (Stripe): coupon on subscription creation, one-off items on the first invoice and optional installments on the PaymentIntent (`req-192`, `req-193`, `req-195`).
- Templates: WebP thumbnails for every template in the templates registry (`req-256`).
- Documentation: documentation contract, `c2f docs:audit`, `docs:extract` and `docs:build` publishing the core Markdown as system resources, library reference with filter and index (`req-176` to `req-179`, `req-184` to `req-186`, `req-207`).
- CLI: `--skip-css` in `project:update-all` and `manager:update-all`; hash verification of the deployed code; `db:check-migrations` (`REQ-269`, `req-213`, `req-197`).

### Changed
- Performance: language + path index on `paginas`; page lookup reads one row instead of every page of the language (`req-263`).

### Fixed
- Security: listing without SQL injection and delete/status protected by CSRF token; page with `sem_permissao = 0` now requires login (`req-189`, `REQ-268`).
- Payments: Stripe reconciliation serialized per gateway, email brand resolved; the payment lock moved into `stripe.php` (the orphan `pagamentos.php` library broke the checkout) (`REQ-265`, `REQ-271`).
- Pipeline: `dist/` published with readable permissions (755/644); failed `Data.json` writes stop the build; core ownership preserved during project database updates (`REQ-271`, `req-206`).
- Dashboard widgets: links, forms and navigation leave the frame; style parity in the widget iframe (`REQ-244`, `REQ-249`).
- Sitemap: cart, checkout and checkout outcomes out of the index (`req-191`).
 - 2026-09-25

### Added
- Security & Core: Silent CSRF token renewal (`renovarCsrf()`) and transparent retry queue across `fetch`, `jQuery.ajax`, and `XMLHttpRequest` in `global.js` (`BATCH-180` / `req-175`).
- Security & Core: Dedicated `_gestor-csrf-token` system endpoint in core router with `CSRF_INVALID_OR_EXPIRED` machine codes, header flagging, and route exemption (`BATCH-180` / `req-175`).
- UX & Forms: Proactive CSRF token refresh on tab focus via `visibilitychange` listener, preventing session loss without premature form resets (`BATCH-180` / `req-175`).

## [2.10.12] - 2026-09-22

### Added
- Security & Forms: Native Cloudflare Turnstile integration in `admin-environment`, authentication modules, and `forms` widget (`BATCH-176` / `req-171`).
- Auth & Tailwind: Unified reCAPTCHA v3/v2 and Cloudflare Turnstile flow and fallback in Tailwind authentication views (`BATCH-177` / `req-172`).
- Routing & Forms: Query string parameter preservation in 301 redirects and DOM containment for forms widget fragments (`BATCH-178` / `req-173`).
- DevOps: Automatic `hooks` table synchronization during project deploys (`project:update-all`) and dedicated `project:sync-hooks` CLI command (`BATCH-179` / `req-174`).

## [2.10.11] - 2026-09-18

### Added
- Security: Native `XMLHttpRequest` interceptor in `global.js` providing transparent same-origin `X-CSRF-Token` header injection (`BATCH-168` / `req-163`).
- Security: Automated restricted site gate redirecting unauthenticated visitors to `/acessar-sistema` with route preservation for password recovery (`BATCH-168` / `req-163`).
- Transport: Prevented unwanted MSYS path conversions (`MSYS_NO_PATHCONV=1`) and paired cwRsync/Cygwin with flag `-T` to eliminate Windows pipe `dup()` failures (`BATCH-169`, `BATCH-171`).
- Transport: Unified `sudo -u <tenant> sh -c` session encapsulation across Bash scripts and PHP CLI transport honoring restricted `750` permissions (`BATCH-172`, `BATCH-173`).
- Security & CLI: ANSI escape sanitization in Windows Tailwind CLI version detector (`BATCH-170`) and decoupled rate limiting for validation errors vs authentication attempts (`BATCH-174`).

## [2.10.10] - 2026-09-03

### Added
- Admin Cron: Decoupled manual task execution via independent POSIX CLI sessions (`setsid`), preventing `502 Bad Gateway` timeouts when restarting system services like PHP-FPM (`BATCH-166` / `REQ-039`).
- CSS Pipeline & CLI: Global Tailwind CSS resolution via PATH on Linux, `NODE_PATH` propagation in `css-regenerar.php`, and flat-installation path detection in `c2f css:rebuild` (`REQ-053`).
- Project Transport: Automated sync of `c2f` launcher executable and `cli/` directory to SSH targets and master project via `sync-core-to-project.sh`.

## [2.10.9] - 2026-09-03

### Added
- HTML Editor: Inert `<template>` wrapping for model cards (`req-161`) and defensive variable resolution in layouts (`req-162`), preventing browser 404 queries for `{{thumbnail}}`.
- CLI & Pipeline: SSH transport in `css:audit`, `assets:publish` and `project:update-all`, plus distributed gestor support with remote `chown`.

### Fixed
- Admin Cron: Resolved `admin-cron.js` DOM execution timing via `DOMContentLoaded` listener (`BATCH-165` / `REQ-038`), restoring task dashboard and interactive triggers.
- CSS Parity: Three-layer Tailwind CSS visual parity and accumulated baseline persistence for inserted templates (`req-158`, `req-159`, `req-160`).

## [2.10.8] - 2026-09-02

### Changed
- GitHub Actions Infrastructure: Updated `softprops/action-gh-release` to `v3` (Node 24 native), completing the full migration of all workflow actions to Node 24 (`checkout@v5`, `setup-node@v5`, `cache@v5`, `action-gh-release@v3`) in `release-gestor.yml` and `release-instalador.yml` (`req-157` / `BATCH-160`).

## [2.10.7] - 2026-09-02

### Changed
- GitHub Actions Infrastructure: Updated `actions/checkout`, `actions/setup-node`, `actions/cache` and `softprops/action-gh-release` to native Node 24 support in `release-gestor.yml` and `release-instalador.yml` (`req-157` / `BATCH-160`).

## [2.10.6] - 2026-09-02

### Changed
- CI/CD Build Pipeline: Removed redundant remote Tailwind compilation steps from `.github/workflows/release-gestor.yml` to rely directly on pre-compiled and tested release artifacts (`req-156` / `BATCH-159`).

## [2.10.5] - 2026-09-02

### Added
- Strict visual parity documentation for Tailwind CSS across Public Page, Pre-Viewer, and Visual HTML Editor (`req-156` / `BATCH-158`).

### Changed
- Memory gardening thresholds updated to 50KB/75KB and synchronized AI skill catalog.

## [2.10.4] - 2026-09-02

### Fixed
- Cross-Platform Resource MD5 Checksums: Normalized LF line endings during resource compilation and updated `AdminCronReq032Test::testChecksumHtmlCoincideComMd5DoArquivo` to assert checksums tolerantly across Windows (CRLF) and Linux CI (LF) environments (`req-155` / `BATCH-157`).

## [2.10.3] - 2026-09-02

### Added
- Automated Tailwind template integrity test suite (`TemplatesTailwindIntegrityTest`) covering HTML, sidecars, and essential utility classes across all 72 templates (`req-154` / `BATCH-156`).

### Fixed
- Tailwind Live Editor Preview Cascading: Isolated unlayered Fomantic CSS stylesheets inside Tailwind template previews and preserved page baseline utility styles when inserting sections (`req-154` / `BATCH-156`).
- Resource Checksum Integrity Gate: Cleared manual checksum entries in `admin-cron` metadata to enable deterministic build calculation (`req-153` / `BATCH-155`).

## [2.10.2] - 2026-09-02

### Added
- Cron Tasks Engine & Module (`admin-cron`): Implemented the automated background task engine (`cron.php`), database migration (`cron_tarefas` table), and admin CRUD interfaces (REQ-152 / BATCH-154 e REQ-032 / BATCH-026).

### Fixed
- Windows TLS/SSL Compatibility: Added `--ssl-no-revoke` flag for curl operations to prevent Schannel certificate revocation check failures during deployment and token renewal on Windows systems.

## [2.10.1] - 2026-08-31

### Added
- Zero-prompt agent initialization and explicit repository identification for clearer multi-repository development handoffs.

### Changed
- Streamlined root README and changelog documentation, moving detailed development-environment guidance and legacy release notes into dedicated AI workspace documents.

## [2.10.0] - 2026-08-31

### Added
- Automatic Tailwind system dependencies: System runtime modals (`interface_alerta`, dimmer, confirmation modal) are now automatically included as dependencies for all Tailwind pages without manual configuration.
- Local external assets library: Self-hosted SortableJS, DataTables, and jQuery eliminating public CDN dependencies for enhanced privacy and supply-chain resilience.
- Build-time minification pipeline: Native JS/CSS minification at build time reducing asset payloads by over 50%.
- Compatibility with Web Installer v2.0.0: Fully integrated with installer locks, timeout resumption, and refined Nginx/Apache detection.

### Changed
- Responsive admin data tables: Horizontal scroll container on screens >=1200px preventing unwanted vertical traps.
- Standardized text editor field types from legacy `tinymce` to `editor-texto`.

### Fixed
- Modal styling in login and public Tailwind pages when system alerts are triggered.
- Fixed template resolution in gallery modules ensuring changes reach live pages.

## [2.9.51] - 2026-08-26

### Added
- Batch selection in the embedded file picker, responsive gallery density controls, and quick editing for captions and links.
- Vertical image positioning (`top`, `center`, or `bottom`) across gallery administration, templates, and public widgets.

### Changed
- Gallery grids now support compact 6-column and 10-column layouts with fixed, predictable thumbnail proportions.
- Release cleanup moved from local scripts to post-success GitHub Actions jobs with atomic branch-and-tag pushes.

### Fixed
- MIME normalization and image validation in the administrative interface.
- Live Editor delivery for empty widgets and trusted administrator HTML.

## [2.9.39] - 2026-08-21

### Added
- **Live Editor & Site Toolbar (Editbar)**: Contextual floating toolbar on the published website enabling in-place editing with reactive live-DOM node mapping, widget locks, event isolation, and accidental click shield.
- **Floating Panels & Modals in Live Editor**:
  - Element Insertion ("+"): Contextual insertion of structural blocks, widgets, forms, and embeds.
  - Session Templates & Backups: Instant snapshot creation and revision restore directly in the live editor.
  - AI Assistant with CodeMirror: Prompt interface with embedded CodeMirror code editor and live streaming preview.
  - Custom Code Panel: Direct editing of HTML, CSS (with live debounce), JavaScript, and Extra Head.
- **Persistent Clipboard**: LocalStorage-backed clipboard allowing copying structural blocks and elements on one page and pasting or replacing them on another page or browser tab with automatic widget ID remapping.
- **Visual Editor View Options Panel**:
  - CSS Sidebar: Variant-grouped Tailwind classes, custom classes, inline CodeMirror CSS editor, and `getComputedStyle()` live inspector.
  - Element Navbar: Navigation breadcrumb bar with selectable child node hierarchy.
- **Tailwind CSS v4 Layouts Modernization**:
  - New `layout-administrativo-tailwind`: Responsive sidebar with Lucide Icons, dynamic resizing (220–450px) persisted in `localStorage`, instant unaccented search filter, and full keyboard navigation (ArrowUp/ArrowDown/Esc).
  - New `layout-pagina-sem-permissao-tailwind`: Public layout and migration of all 15 identity/authentication screens to pure Tailwind CSS using Conn2Flow blue (`sky`) palette.
  - New User Profile Panel: Modern tabbed interface with active session management, remote session revocation, and detailed access history.
- **Declarative Synchronization & Pull System (Reverse Engineering)**:
  - Declarative sync engine configured via `tables_config.json` and `project_tables_config.json` supporting `sync_resources`, special field types (`json`, `file:<ext>`), `forcar_atualizacao`, `deletar`, and MD5 integrity checks.
  - Reverse Pull Engine: Endpoint `/_api/project/recover`, script `recover-project.sh`, and resource decompiler supporting structured subdirectories (`<table_name>/<id>/<id>.<ext>`) and conflict resolution in `contents/`.
- **Embedded Media, Streaming & Hybrid PDF Viewer**:
  - Atomic embed wrapper (`.conn2flow-embed-wrapper`) with resize handles and click protection.
  - Hybrid PDF viewer with native PDF.js runtime (`pdf-viewer.js` with canvas, zoom, and toolbar), Google Viewer, and `<object>` native fallback.
  - Media streaming via HTTP Range headers (206 Partial Content) for Safari/iOS compatibility, space-in-filename sanitization, and responsive auto-sizing.
- **Physical File Manager (Admin-Arquivos)**:
  - Transition to physical filesystem folder hierarchy (full directory and subdirectory CRUD).
  - Unlocked file uploads and folder creation inside picker modals (iframe mode) with persisted last-directory navigation.
- **New Modules, Widgets & Features**:
  - `forms-search` Module: Public search forms with optimized AJAX autocomplete and lens themes.
  - `pages-index` Module: Index listing pages with highlights, filters, URL synchronization, and dynamic pagination.
  - Transfer publications between publishers in `publisher-pages` with automated URL adjustments and 301 redirect registration.
  - Admin module label and order customization in `modulos-grupos` with project-level component override support.
  - Fomantic and Lucide icon pairs mapping for derived project modules via Phinx migration `20260821100000_alter_modulos_update_icones_projetos`.
- **Payment Gateway Integrations**:
  - PayPal Library 3.1.0: Native transparent checkout with Card Fields and Hosted Fields.
  - Stripe Core Library: Complete Stripe integration (Payment Element, Billing, Subscriptions, HMAC Webhooks, and Product/Price catalog management).
- **Security & Personal Access Tokens (PAT)**:
  - Generation and validation of `c2f_pat_` tokens with SHA-256 hashing and 2FA recovery codes.
  - Schema drift tolerance with graceful degradation gates (`gestor_schema_tabela_existe` and `gestor_schema_campo_existe`).
- **SEO, Sitemap XML & Robots**:
  - Dedicated SEO and Open Graph metadata per page/publication (`imagem_destaque`, `og_titulo`, `og_descricao`, `meta_descricao`, `meta_keywords`) with SEO tab in HTML Editor and Editbar.
  - Dynamic sitemap generator delivering `assets/sitemap.xml` with non-indexable route filters and automatic 301 cleanup.
  - Automated `assets/robots.txt` generation.
- **Modern CLI Subsystem**: Object-oriented CLI in `/cli` and `c2f` binary with a complete command catalog.

### Changed
- **Resources and Variables Architecture**: Extracted HTML markup into `resources/` components and presentation utilities into system variables (`@[[classe-...]]@`).
- **AI Autonomy Governance**: Formalized 3-Tier Autonomy Spectrum (Supervised, Monitored Autonomous, Headless Autonomous) and repo-wide Conn2Flow Skills catalog.
- **Menu Button Toggling**: Contextual open/close button visibility toggling in Tailwind administrative layout and `admin-tailwind.js`.

### Fixed
- **Clean Reload on CSRF / Expired Session**: `gestor_csrf_resposta_invalida()` forcing clean reload / `location.replace` when returning to `/signin/`, eliminating bfcache token expiration loops.
- **Lucide Icon Console Warnings Elimination**: Two-layer sanitization in PHP and JS preventing legacy multi-word Fomantic names from reaching `data-lucide`.
- **Search Crawler & Bot Cookie Loop Elimination**: Definite resolution of infinite redirect loops for search bots (`gestor_cookie_verificacao_desfecho`) and anti-indexing headers on system routes.
- **PHP 8.5 Decoupling**: Elimination of false 429 errors during deploy by decoupling the 2.x line from PHP 8.5-exclusive syntax.

## [2.9.0] - 2026-06-16

### Added
- **Two-Factor Authentication (2FA)**: Native support for TOTP (authenticator apps) and email-based two-factor authentication inside user profiles.
- **Passwordless OTP Login**: Passwordless email-based authentication via secure one-time password (OTP) codes.
- **API Keys Management**: Dedicated API keys configuration in environment settings, supporting access profiles and optional 2FA protection.
- **OAuth Integration Helper**: Interactive step-by-step setup guides for Google, Facebook, Apple, and GitHub OAuth integrations.
- **Visual HTML Editor Controls**: Advanced visual styler panel (20 formatting groups across Text, Layout, Box, and Appearance sections) and circular color palettes.
- **Interactive Drag & Drop**: Flashing visual placeholders indicating element drop targets and a ghost follower showing the exact shape of the element being inserted.
- **Internal Clipboard**: Copier and Paste buttons supporting standard `Ctrl+C` and `Ctrl+V` keyboard shortcuts.
- **Wrap Tool**: Added the "Embrulhar" (Wrap) element feature, allowing nesting of selected elements inside structural tags (div, section, article, etc.).
- **Dynamic Widget Skeletons**: Realistic widget placeholders rendered via the `html-editor-widget-render` endpoint to display layout structures in the visual editor.
- **Manual Curation in publisher-index**: Support for curating and sorting manual lists of publications inside the admin CRUD interface.
- **Metric Counters**: Dynamic counters displaying "Showing X of Y publications" on AJAX load in `publisher-index`.

### Changed
- **HTML Editor Styler layout**: Inverted columns to position visual controls on the left and CodeMirror tags on the right, and flippable toolbar positioning when space is tight.
- **Visual Editor Code Refactoring**: Extracted 26 simulation functions to `html-editor-modules.js` to simplify `html-editor-interface.js`.
- **Temporal Dead Zone (TDZ) Fixes**: Moved `contentPageTabHandler()` and the Fomantic UI `.tab()` initializations to the end of the `$(document).ready` scope.
- **Surgical Variables-to-Comments Replacement**: Replaced the destructive `body.innerHTML` write with a text-node-only TreeWalker replacement when parsing `[[widgets#...]]` variables in the visual editor.

### Fixed
- **Unicode Search in publisher-index**: Live search filtering of accent marks and special characters in publication titles.
- **Duplicate Pagination in publisher-index**: Removed index and duplicate pages from search results.
- **Widget Special Characters Escape**: Prevented `->` and json variables in `[[widgets#...]]` from escaping to `&gt;` and losing structure on save.
- **Dynamic Image URL Prefixing**: Automated detection of `image` type fields in `publisher-index` and `publisher-highlights` to dynamically prefix them with `$_GESTOR['url-raiz']`.

---

## Historical Archives

Older release notes are organized and preserved in dedicated archive documents:
- [v2 Legacy Releases (v2.0.21 to v2.8.4)](ai-workspace/en/docs/changelogs/CHANGELOG-archive-v2-legacy.md)
- [v1 Releases (v1.0.0 to v1.16.0)](ai-workspace/en/docs/changelogs/CHANGELOG-archive-v1.md)
- [Comprehensive Commit Evolution](ai-workspace/en/docs/CONN2FLOW-CHANGELOG-HISTORY.md)

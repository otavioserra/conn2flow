---
title: "Request lifecycle"
description: "The full path of a request in Conn2Flow: from arrival at the server through security, permission, the module, HTML assembly and the response."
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

# Request lifecycle

Every request made to a Conn2Flow site, whether it is a public page, a panel screen, a static file or an AJAX call, comes in through the same door and follows a fixed sequence.

Understanding that path answers most everyday questions: it explains why the page comes from the database, at what moment the module code steps in, when the `@[[…]]@` markers are replaced and why a non-existent address ends up redirecting instead of showing a generic server error.

## 1. Front controller: the way in

The site's public folder is deliberately lean. The installer writes only two files into it:

- **`.htaccess`** (on Apache): forces HTTPS (when enabled) and forwards anything that does not match a real file or folder to `index.php?_gestor-caminho=<path>`. On Nginx, the sample block generated at installation does the same redirection.
- **`index.php`**: sets `$_INDEX['sistemas-dir']` to the Gestor folder (kept outside the public folder for safety) and includes `gestor.php`.

## 2. Startup in `gestor.php` and `config.php`

Before deciding what to show, the Gestor prepares the environment. `gestor.php` includes `config.php`, which:

- reads the `.env` file in `autenticacoes/<domain>/`;
- fills `$_GESTOR` (paths, root URL, languages, versions), `$_BANCO` and `$_CONFIG` (session, cookies, security, captcha, email…);
- loads the basic libraries: `banco`, `gestor`, `modelo` and `hooks`.

With the environment ready, the flow calls `gestor_start()`. Here is the exact order of the steps that function runs:

```
gestor_start()
 ├─ gestor_cabecalhos_seguranca()        # Applies nosniff, Referrer-Policy, X-Frame-Options, HSTS (on HTTPS) and CSP (if configured)
 ├─ gestor_config()                      # Validates the path, detects the language and diverts static files, _api and _gateways
 ├─ gestor_sessao_iniciar()              # Makes sure the session cookie exists
 ├─ seguranca_csrf_requisicao_validar()  # On failure, answers 403 through gestor_csrf_resposta_invalida()
 └─ gestor_roteador()                    # Finds the page, checks permission, runs the module and builds the output
```

## 3. Path, language and detours (`gestor_config()`)

Not every URL needs to go through the page router. In `gestor_config()`, Conn2Flow sanitizes the address and separates what has its own destination:

- **Path validation:** `_gestor-caminho` goes through `gestor_caminho_publico_valido()`, which blocks `..`, the null byte and `\` (even after decoding repeatedly up to 3 times). If the path is invalid, the request ends right away with **400**.
- **Language in the URL:** if the first segment matches a language listed in `LANGUAGES` (such as `/en/docs/…`), it sets `linguagem-codigo`, leaves the page path and becomes part of `url-raiz`. With no prefix in the URL, the language cookie applies; without it, `LANGUAGE_DEFAULT` is used.
- **Static files:** paths with an extension (`.js`, `.css`, `.png`, `.txt`…) are diverted to the `arquivo-estatico` controller, which looks for the file in `gestor/assets/`, in the modules or in `contents/` (uploaded files) and ends the request.
- **API and gateways:** routes under `_api/…` go to `controladores/api/api.php`, and `_gateways/…` to `controladores/plataforma-gateways/`. Both use their own authentication (token or signature), skip the page router and are exempt from CSRF.

## 4. Session and CSRF protection

When the request carries on to the page router, two protections kick in:

- **Session:** `gestor_sessao_iniciar()` makes sure the session cookie exists; its state is stored in the database (details in [gestor.php → Session](../reference/libraries/gestor.md)).
- **CSRF:** validation applies to `POST`, `PUT`, `PATCH` and `DELETE` requests from users who have the authentication cookie. `GET` requests are not checked. The token is exposed in `<meta name="csrf-token">` and in `gestor.csrfToken`; in the browser, `global.js` attaches it automatically to `fetch`, `$.ajax` and `XMLHttpRequest`, and renews it by itself when it expires.

## 5. From the URL to the page (`gestor_roteador()`)

Now Conn2Flow knows it has to resolve a page or a module action. The router follows six steps in order:

1. **Control parameters:** reads `ajax`, `ajaxOpcao` (converted into `ajax-opcao`), `opcao`, `ajaxPagina`, `ajaxWidgets`, `paginaIframe` and `ajaxRegistroId`.
2. **System routes:** handles `_gestor-cookie-verify/` (cookie proof) and the route that returns a new CSRF token (`gestor_roteador_csrf_token()`).
3. **Restricted site access:** if `SITE_RESTRICTED_ACCESS` is on, `gestor_roteador_acesso_restrito()` sends unauthenticated visitors to `/signin/`, except on exempt routes.
4. **Database lookup:** looks for the page in the `paginas` table by `caminho`, current language, `tipo` equal to `sistema` or `pagina`, `status='A'` and within the `data_publicacao_inicio`/`fim` window. If it is not found in the current language, **the same route is accepted in any language**.
5. **Filters and editor backups:** the `hook_apply_filters('gestor', 'roteador.paginas', $paginas)` filter lets a plugin or project replace the result found. In the Live Editor, a restored backup can replace the HTML through `gestor_site_toolbar_backup_aplicar()`.
6. **Page not found (301 or 404):** `gestor_roteador_301_ou_404()` checks the path in the `paginas_301` table. If the old address belonged to an active page, it answers **301** to the new path; otherwise it **redirects to `/404/`**. The `404/` page itself is delivered with HTTP status 404. In AJAX calls, the response is the JSON `{"error":"404"}`.

## 6. Permission check

If the page found is not marked `sem_permissao`, the router calls `gestor_permissao()`:

- **Authentication (`gestor_permissao_token()`):** checks the login by validating the authentication cookie, which carries a token whose signature is the `header.payload` **encrypted with the site's RSA key**. The server decrypts it with the private key (`gestor_permissao_validar_jwt()`) and requires the `pubID` to exist in `usuarios_tokens`, with the `USUARIO_HASH_PASSWORD` HMAC and within its validity. The token is renewed every `COOKIE_RENEWTIME`, with User-Agent and IP checks against session theft. The result is memoized for the rest of the request.
- **Unauthenticated user:** the current route is saved for the return after login and the response is **401 → `/signin/`**. In AJAX, it returns JSON with `code: AUTH_REQUIRED` and the `X-Gestor-Auth-Redirect` header.
- **Module authorization (`gestor_permissao_modulo()`):** checks whether the user's profile has access to the page's module (in `usuarios_perfis_modulos`, or through host manager profiles). Without access, it answers **401 → `/dashboard/`**.
- **Social previews:** social network robots that hit a protected page receive only the `<head>` with OpenGraph metadata (`gestor_roteador_crawler_pagina_protegida()`), so the link preview works without exposing the content.

In module code, two functions are where identity and access are read:
- `gestor_usuario()` returns the current user (for anonymous visitors: `id` equal to `_anonimo` and `id_usuarios` equal to `0`).
- `gestor_acesso('operacao', 'modulo')` validates a specific operation. If the operation is not registered in `modulos_operacoes`, permission on the module is enough.

> [!CAUTION]
> `gestor_usuario_perfil()` returns the value of the `COOKIE_AUTHPROFILE` cookie, which is **not signed**. Use it only for visual decisions (such as showing or hiding menus), never to authorize actions. What really decides access is `gestor_permissao_token()` combined with `gestor_usuario()`.

## 7. Running the module

When the page points to a `modulo` (and optionally a `plugin`), the router includes `gestor/modulos/<module>/<module>.php` (or the plugin's equivalent), which ends by calling `<module>_start()`.

Behavior depends on the kind of request:

- **AJAX request:** the module writes its result into `$_GESTOR['ajax-json']`, which the router serializes as JSON. If nothing is set, it returns error **500** (`"No response data set"`).
  - On pages **without permission**, the included file is `<module>.ajax.public.php`, the only supported path for public AJAX.
  - With `ajaxPagina`, the page HTML is loaded as well.
  - With `ajaxWidgets`, the router runs the widgets' AJAX (`gestor_pagina_widgets_ajax()`).
- **Normal request with `opcao`** (for example, a `POST` to `?opcao=salvar`): the module processes the action and the router **redirects to the module's root page**.
- **Normal request without `opcao`:** the page HTML (from the database, or from the `resources/` files in development mode) is loaded into `$_GESTOR['pagina']`, and the module runs and may change it.
- **No `modulo`, but with `opcao`:** `gestor/modulos/global.php` takes over.

## 8. Final HTML assembly

Once the module has finished, the Gestor builds the final document in exactly this order:

1. **`gestor_componentes_incluir_pagina()`:** inserts the components marked on the page.
2. **Layout choice:** applies `$_GESTOR['layout']` (if the module set it), the page's `layout_id` (`layout-iframes` when `paginaIframe` is on) or no layout.
3. **Layout and page resources (`gestor_pagina_recursos_incluir()`):** gathers precompiled, compiled and authored CSS plus `html_extra_head`.
4. **Language switcher:** prepares the switcher's data, if it is active.
5. **Fitting into the layout (`gestor_pagina_layout()`):** puts the page content into the layout's `@[[pagina#corpo]]@` marker and turns `<!-- pagina#titulo -->` into `<title>`.
6. **Widgets (`gestor_pagina_widgets()`):** replaces each `<!-- widgets#module->function({...}) < -->…<!-- … > -->` block (and the old `@[[widgets#…]]@` form) with the HTML returned by the widget.
7. **Conditional resources:** injects the Live Editor bar (only for signed-in editors), PDF.js and Quill CSS only on the pages that use them.
8. **CSS, JS and metadata (`gestor_pagina_css()` and `gestor_pagina_extra_head_e_javascript()`):** fills `<!-- pagina#css -->` and `<!-- pagina#js -->`, injects the global `gestor` object (versions, root URL, language, module, CSRF and `javascript-vars`), plus OpenGraph, SEO and robots tags.
9. **Variable replacement (`gestor_pagina_variaveis()`):** replaces the `@[[…]]@` markers in two passes:
   - first, the system markers (`pagina#url-raiz`, `pagina#titulo`, `pagina#menu`, `usuario#nome`, `gestor#versao`…);
   - then, the text variables (global ones, those of the current module and of extra modules).
10. **Finishing (`gestor_pagina_ultimas_operacoes()`):** applies the final markers (`pagina-marcadores-finais`), removes empty lines and, in production, **sanitizes** the HTML by stripping comments and indentation.
11. **Output:** sends the `Content-Type: text/html` header, prints the document and ends with `exit`.

> [!IMPORTANT]
> Any `@[[x]]@` left in the HTML is looked up as a text variable in **any module**. To **show** a marker as a literal example on a page, escape the at sign (`&#64;[[x]]&#64;`). That is what `c2f docs:build` does in the documentation.

## Details and legacy behavior

A few router points exist for compatibility or have important nuances:

- `?hotfix` on any URL makes the router answer `"Hotfix Done!"` and stop through `gestor_hotfix()`, a leftover of an old mechanism.
- `gestor_permissao_fingerprint()` exists in the code, but the *fingerprint* check is commented out in `gestor_permissao()`.
- `gestor_pagina_css_incluir($css)`, when called with an explicit CSS, pushes the value onto the **JavaScript** queue (`javascript-fim`), not the CSS one. Only the call without arguments (which includes the module's `css.css`) works as the name suggests.
- `gestor_pagina_menu()` and `gestor_pagina_menu_icone()` build the admin panel's side menu (`@[[pagina#menu]]@`), filtering the modules and groups allowed for the user's profile.

## See also

- [gestor.php library](../reference/libraries/gestor.md): session, redirection, page resources and sanitization.
- [interface.php library](../reference/libraries/interface.md): what happens inside a CRUD module.

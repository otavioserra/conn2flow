---
title: "admin-environment module"
description: "Panel for domain environment settings."
section: reference
module: admin-environment
sources:
  - gestor/modulos/admin-environment/admin-environment.php
  - gestor/modulos/admin-environment/admin-environment.js
  - gestor/modulos/admin-environment/admin-environment.json
  - gestor/modulos/admin-environment/resources
  - gestor/config.php
verified_at: ea442bea
---

# admin-environment module

This administrative screen edits settings loaded from the domain environment file. It covers site name, sanitization, restricted access, CAPTCHA, SMTP, languages, login, OAuth, 2FA, JWT, and profiles allowed to issue API keys.

## How to use

Open admin-environment/ (the same path in both languages), change the relevant sections, and save. Test buttons check CAPTCHA and email using form values; JWT rotation is a separate action. Profile selectors read active usuarios_perfis in the current language. Reload the application after saving so config.php reads the new .env values again.

The search above the tabs finds tabs, sections and fields by name, purpose or key, ignoring accents; what the account cannot change is left out, up to 10 results are shown (the notice says how many there are), Enter or Tab go to the field and Escape clears. Next to each field is the source of the value in use: `.env` file, system default (not in the file), server environment (the server value applies and saving does not change it) or a reference to another variable. Before saving, the screen lists by name what was changed and not yet written, including in the confirmations; secrets appear by name only.

## Technical reference

The page case is raiz. The AJAX switch exposes opcao (empty payload), salvar, buscar-perfis, testar-recaptcha, testar-turnstile, testar-recaptcha-v2, testar-email, and rotacionar-jwt. JavaScript submits the form and triggers these tests. admin_environment_env_read() uses values already loaded into $_ENV; env_write() changes or appends keys in AUTH_PATH_SERVER/.env. The JSON has no own table, widget, template, hook, or hooks.api. A usuarios_perfis query supports profile selectors.

Saving handles fields present in the request. HTML_SANITIZE, HTML_SANITIZE_JS, CAPTCHA_PROVIDER, TURNSTILE_MODE, and SITE_RESTRICTED_ACCESS have allowed-value lists; crawler tokens and restricted-profile ids are normalized. A guard prevents enabling restricted access with a profile list that excludes the current operator.

Critical settings (`admin_environment_criticas()`: e-mail destination, server and sender, `EMAIL_ACTIVE`, `APP_ENV`, domains, restricted access, public sign-up, sign-in methods, second factor, CAPTCHA and HTML cleanup) require the `gerenciar-segredos-ambiente` operation, confirmation of the summary returned with `MUDANCA_CONFIRMAR`, and a recent password. Everything else stays free for whoever has the module. `ENTRADA_RESTRITA` and `ENTRADA_SEM_METODO` refuse changes that would leave administrators unable to sign in; a project with its own login replaces that decision through the `entrada.decidir` filter, in the `admin-environment` namespace. The rule lives in `bibliotecas/ambiente-entrada.php` and also covers the Communication screen, which writes the same `MAIL_REDIRECT_TO`. If the administrators get their second factor by e-mail, turning redirection on (for example, in a copy of production) is refused: first replace the factor of one of them with the authenticator app, in the profile. The confirmation lasts 10 minutes, for the same person and the same change only. The social login test shows the same summary when it replaces the application. Authorizing a browser on the restricted site and revoking all of them also require the operation and the password. `admin_environment_ligado()` reads on/off keys the way the runtime does.

CAPTCHA tests call external services; the email test uses the email library. The JWT action calls jwt_rotate_keys().

## Confirmed limitations

> [!WARNING]
> Saving to .env uses the `.env.lock` lock and replaces the whole file; the system updater uses the same lock. The screen shows only the state of secrets, never the value. Never store real secret values in documentation or the repository.

> [!CAUTION]
> Email test debug mode emits text directly and exits, outside the usual AJAX envelope. External tests and JWT rotation have real effects separate from editing the form.

## See also

- [User profiles](usuarios-perfis.md)
- [User account](perfil-usuario.md)

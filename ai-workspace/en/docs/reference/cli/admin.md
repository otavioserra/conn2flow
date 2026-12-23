---
title: "CLI: admin commands"
description: "Inventory, grant, revoke and mode of the administrative authorization through the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/AdminInventoryCommand.php
  - cli/src/Commands/AdminGrantCommand.php
  - cli/src/Commands/AdminRevokeCommand.php
  - cli/src/Commands/AdminModeCommand.php
  - cli/src/Commands/AdminResealCommand.php
  - cli/src/Commands/AdminTwoFactorRecoverCommand.php
  - gestor/controladores/administracao/administracao-vinculos.php
verified_at: 77d07623
---

# CLI: admin commands

The `admin:*` commands manage the administrative link: besides the profile, an account that governs the installation has its own link, stored on the server. The profile alone is no longer enough when the mode is `bloqueio` (blocking). An installation starts in `observacao` (observing): nothing is refused, and what would be refused is counted in the inventory.

They run `gestor/controladores/administracao/administracao-vinculos.php` inside the installation: on this machine or, with `deploy_mode: "ssh"`, on the server. Docker projects have no transport of their own; run the script inside the container, with `--dominio` and `--acao`.

## Turning it on and going back

1. `admin:inventory`: see who has an administrative profile, who would lose access and which PATs can publish.
2. `admin:grant` for each administrator who stays.
3. `admin:mode bloqueio` without `--confirmar`: shows who loses access. Repeat with `--confirmar`.

To go back, at any time and even with the database down:

```bash
php cli/c2f.php admin:mode observacao --project=<id>
```

Without c2f, on the server and as the owner of the `.env`: `php controladores/administracao/administracao-vinculos.php --dominio=<domain> --acao=modo --modo=observacao`. It applies to the next request.

If `ADMIN_AUTORIZACAO_MODO` is set in the web server environment (PHP-FPM, Apache, container), it overrides the `.env`, and these commands cannot see it. Remove it from there.

`INSTALACAO_ID`, in the `.env`, identifies the installation. Keep it in the backup. In a clone, change its value: the copied links stop being valid.

## What the link does not cover

- **Whoever can write to the database.** The seal prevents creating or changing a link, but not putting back an old row that was once valid.
- **Restoring a backup.** A backup taken before a revocation brings the revoked administrator back. After restoring, run `admin:inventory`, check every link and revoke again whatever is needed.
- **Project modules in the seed.** The updaters refuse a seed row that would give a Core system module or operation to a non-administrative profile. Modules the project adds to the list through a filter are not covered by this refusal.

Exit codes: `0` done, `1` refused by a rule, `2` wrong usage, `3` unavailable. With `--json`, one line `{ok, code, ...}`.

## `admin:inventory`

Read-only. Lists accounts with an administrative profile and the link of each one, team members and profiles with system items, PATs with the publishing scope (including old ones), modules without a class, observed refusals and links to review. For each account it also shows the second factor (`app`, `email` or none), how many recovery codes are left and whether there is a local password, next to the state of `AUTH_2FA_ADMIN_REQUIRED`. Accounts are shown by number, never by e-mail. Code: `cli/src/Commands/AdminInventoryCommand.php`.

```text
Read-only inventory of administrators, links, publishing tokens and observed refusals.

Usage: c2f admin:inventory --project=ID [--dias=7] [--com-nomes] [--json]

Writes nothing. Accounts are shown by number, never by e-mail or token.

  --dias=N             Days of observed refusals to add up (default: 7).
  --com-nomes          Also show the account names.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required unless the project is local=true (JSON boolean).
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

### Class of project modules

The inventory lists as "without a class" any module that is neither in the Core map nor declared by the project. Declare it at the root of the manifest `modulos/<id>/<id>.json`:

```json
{ "classe_administrativa": "C" }
```

- `C`: common operation, which a plan may deliver to a customer. The module leaves the list.
- `S`: governs the installation. The key alone protects nothing: the module only leaves the list if the project also adds it through the `itens-sensiveis` filter (namespace `autoridade-administrativa`), which is what counts at runtime. Without the filter, the module is listed even if the Core map already gives it another class.
- Any other value, including `P`, an unreadable manifest or a database module without a manifest: still without a class, treated as `C`.

## `admin:grant`

Grants the link to an active, standalone account with an administrative profile. It does not change profile or permissions. Code: `cli/src/Commands/AdminGrantCommand.php`.

```text
Grant the administrative link to an account that already has an administrative profile.

Usage: c2f admin:grant --project=ID --usuario=N --motivo="TEXT" --confirmar [--json]

Without --confirmar, only shows the account. Does not change profile or permissions.
The first grant of an existing installation creates INSTALACAO_ID in the .env.

  --usuario=N          Account number (see admin:inventory).
  --motivo=TEXT        10 to 255 characters, one line; stored with the link.
  --confirmar          Write.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required unless the project is local=true (JSON boolean).
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:revoke`

Revokes the link, ends the sessions and revokes the publishing PATs of the account, all together. The profile stays as it is. Code: `cli/src/Commands/AdminRevokeCommand.php`.

```text
Revoke an administrative link, ending the sessions and publishing tokens of the account.

Usage: c2f admin:revoke --project=ID --usuario=N --motivo="TEXT" --confirmar [--ultimo] [--json]

In one transaction: closes the link, ends the sessions and revokes the tokens that publish.
The last linked administrator is refused.

  --usuario=N          Account number.
  --motivo=TEXT        10 to 255 characters, one line.
  --confirmar          Write. Without it, only shows the account.
  --ultimo             Accept revoking the last link; only in observacao mode.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required unless the project is local=true (JSON boolean).
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:mode`

Shows or changes the mode. `bloqueio` only turns on if a linked administrator can sign in. `--somente` is a testing resource: the block becomes partial, the other accounts stay as in `observacao` and the installation is not protected. Code: `cli/src/Commands/AdminModeCommand.php`.

```text
Show or change the administrative authorization mode (observacao or bloqueio).

Usage: c2f admin:mode [observacao|bloqueio] --project=ID [--motivo="TEXT"] [--somente=N,N] [--confirmar] [--json]

Without a mode, shows the current one. Going back is immediate and needs no confirmation:
  c2f admin:mode observacao --project=ID

bloqueio requires a linked administrator who can sign in. Without --confirmar, it only lists who
would lose access.

  --motivo=TEXT        Required for bloqueio; 10 to 255 characters.
  --somente=N,N        Test scope: only these accounts are blocked. PARTIAL block, not a protection.
  --confirmar          Write bloqueio.

A variable with the same name set in the web server environment overrides the .env and is not seen
from here.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required unless the project is local=true (JSON boolean).
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:reseal`

After changing `USUARIO_HASH_PASSWORD`, the links no longer match. Change the secret in `observacao` mode, run this command with the previous secret on standard input, and only then go back to `bloqueio`. Code: `cli/src/Commands/AdminResealCommand.php`.

```text
Reseal administrative links after changing USUARIO_HASH_PASSWORD.

Usage: c2f admin:reseal --project=ID --confirmar [--json] < file-with-previous-secret

Reads the previous secret from standard input, never from an argument. Only links that were valid
with it are resealed. Change the secret in observacao mode, reseal, then turn bloqueio back on.

  --confirmar          Write.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required unless the project is local=true (JSON boolean).
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:2fa-recover`

For an administrator who lost the authenticator app and the recovery codes. Confirm the identity through another channel before running it. It removes the second factor and ends the sessions and the app access of the account; password, profile, link and policy do not change. The person is notified by e-mail and the reason goes to the account history. With `AUTH_2FA_ADMIN_REQUIRED` on, the next sign-in requires setting up the app again; with it off, the account is left with the password only, and the command says so. API tokens keep working unless `--revogar-pats` is given, which can also be used later: on an account that no longer has a second factor, it only revokes the tokens and sends no e-mail. Code: `cli/src/Commands/AdminTwoFactorRecoverCommand.php`.

```text
Remove the second factor of an administrator who lost the app and the recovery codes.

Usage: c2f admin:2fa-recover --project=ID --usuario=N --motivo="TEXT" --confirmar [--revogar-pats] [--json]

For an administrator who lost the authenticator app and the recovery codes. Confirm who is asking
by another channel first. Removes the second factor and ends the sessions and app access of the
account. Password, profile, link and policy stay as they are.
API tokens keep working unless --revogar-pats is given; it also works afterwards, when the
account no longer has a second factor, and then changes only the tokens.

  --usuario=N          Account number (see admin:inventory).
  --motivo=TEXT        10 to 255 characters, one line; stored in the account history.
  --confirmar          Write. Without it, only shows the account.
  --revogar-pats       Also revoke every active API token of the account.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required unless the project is local=true (JSON boolean).
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

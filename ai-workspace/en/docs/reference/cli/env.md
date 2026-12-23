---
title: "CLI: Commands env"
description: "Reference for env commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/EnvSetCommand.php
  - cli/src/Commands/EnvStatusCommand.php
verified_at: 7dce22e9
---

# CLI: Commands env

The `env:*` commands read and change the environment mode, stored in the `DEVELOPMENT_ENV` variable of `.env`. Without `--project`, they act on the `.env` at the Core root; with `--project=<id>`, on the `.env` of the project listed in `environment.json`. Each block below reproduces the command's own help.

## `env:set`

Writes `DEVELOPMENT_ENV=true` (development) or `false` (production) to `.env`. Use it to switch the mode of a local environment. Source: `cli/src/Commands/EnvSetCommand.php`.

```text
Usage:
  c2f env:set development [--project=ID]    Set DEVELOPMENT_ENV=true
  c2f env:set production [--project=ID]     Set DEVELOPMENT_ENV=false
  c2f dev:on                 Shortcut for env:set development
  c2f dev:off                Shortcut for env:set production
  c2f env:toggle             Toggle current value
```

Besides `development` and `production`, the argument accepts `dev`, `true`, `1` and `on` or `prod`, `false`, `0` and `off`. If the variable is not in the file, it is appended at the end. Without `.env`, the command fails. In development mode, cookies may be sent without the `Secure` flag over HTTP; never leave a public server in that mode.

Writing uses the same lock and safe replacement as the panel (a `.env.lock` file next to `.env`), keeps the rest of the file byte for byte and never prints other keys' values. The command fails without changing anything when:

- on Linux, the account running it is neither the owner of `.env` nor root (run it as the owner, for example `sudo -u "#<uid>"`, or as root);
- `.env` has invalid syntax (values with spaces need quotes);
- the file, its folder or `.env.lock` cannot be written;
- the Core dependencies are not installed (`composer install` in `gestor/`).

## `env:status`

Shows the current mode and the settings that most change system behavior. Use it to check an environment's state before testing. Source: `cli/src/Commands/EnvStatusCommand.php`.

```text
Usage: c2f env:status [--project=ID]

Shows the current DEVELOPMENT_ENV flag, project target, and related configuration.
```

The output shows the mode (`DEVELOPMENT_ENV`), a table with `HTML_SANITIZE`, `HTML_SANITIZE_JS` and `COOKIE_SECURE`, the target project and access URL when there is an `environment.json`, and the paths of the `.env` and `environment.json` that were read. It changes nothing.

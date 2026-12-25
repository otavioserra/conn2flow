---
title: "CLI: Authentication"
description: "c2f auth commands, arguments and options declared in source code."
section: reference
order: 40
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/AuthCookieCommand.php
verified_at: 7dce22e9
---

# CLI: Authentication

The `auth:*` family has 1 command registered in Application.php. It creates an authenticated session so automated tools (tests, page inspection, agents) can reach routes that require login without typing a password.

Run php cli/c2f.php <command> --help at the Core root to check the installed version. The console uses its own contracts; --help is handled before execute(). The syntax below comes from each command.

## `auth:cookie`

Generates a user's session cookies (JWT and session). Use it before testing an admin route that requires login with `curl` or with [`page:inspect`](page.md). Source: `cli/src/Commands/AuthCookieCommand.php`.

```text
Usage: c2f auth:cookie [--user=admin] [--project=ID] [--out=temp/agent-cookies.txt] [--confirmar-remoto]

Generates a Netscape cookie jar file for use with curl -b or Playwright.
Also prints the Cookie header string to stdout.

Options:
  --user       User identifier (name or ID). Default: 'admin' (ID 1)
  --project    Project ID. Uses its test mirror and Docker mount when available
  --out        Output cookie jar path. Default: temp/agent-cookies.txt
  --confirmar-remoto  Required, together with --project=ID, for any project that is not local=true
                      (JSON boolean) in environment.json. It takes no value. This command creates an
                      administrator session on the target: ask the operator first.
```

The token is generated where the target gestor runs: over SSH for `deploy_mode: "ssh"` projects, inside the `conn2flow-app` container when the project uses Docker and the container is running, or with local PHP otherwise. The result is a Netscape cookie file (`temp/agent-cookies.txt` by default), which `page:inspect` picks up automatically when present, plus the `Cookie:` line printed in the output.

Every project without `local: true` (boolean) is remote and is refused with exit code 1, before opening any connection, unless the ID is written in `--project=ID` and `--confirmar-remoto` is given with the operator's authorization. `--confirmar-remoto=false` does not confirm. Without `--project`, the command uses the gestor in the current folder and refuses the flag. Stray arguments and unknown options are refused too. If the gestor `.env` points to a database on another machine, the command also stops before connecting and asks for `--project=ID --confirmar-remoto`.

> [!CAUTION]
> The generated file grants admin panel access as the chosen user (the administrator by default). Use it only in development or test environments and never publish or commit it.

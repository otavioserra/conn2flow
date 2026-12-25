---
title: "CLI: Updates"
description: "c2f commands of the update family: roll back a delivery and clashes (list, download, decide)."
section: reference
order: 175
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/UpdateRollbackCommand.php
  - cli/src/Commands/UpdateConflictsCommand.php
  - cli/src/Commands/UpdateResolveCommand.php
  - cli/src/Support/ProjectApiClient.php
  - cli/src/Commands/UpdateCoreCommand.php
verified_at: 7dce22e9
---

# CLI: Updates

The `update:*` family handles what happens after a delivery: it triggers the system update of an installation, rolls a delivery back from its snapshot and resolves the clashes between what was live and what arrived. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

`update:core`, `update:rollback` and `update:resolve` have the same protection as `project:deploy`: every project without `local: true` (boolean) is remote and is refused with exit code 1, before opening any connection, unless the ID is written and `--confirmar-remoto` is given with the operator's authorization. `--confirmar-remoto=false` does not confirm, and a project missing from `environment.json` is refused even with the flag. `update:conflicts` changes nothing on the target and does not ask for the flag.

## `update:core`

Updates the system (Core) of a remote installation through the [system API](../api/system.md). Use it when a new gestor version has been published and an installation needs to receive it. Code: `cli/src/Commands/UpdateCoreCommand.php`.

```text
Usage: c2f update:core <projectID> [--tag=TAG] [--wait] [--status=RUN] [--runs] [--json] [--confirmar-remoto] [update options]

  --wait          follows the run until it ends (polls run-status)
  --status=RUN    shows the state of a previous run
  --runs          lists the latest runs of the installation
  --json          prints JSON (one line per poll with --wait)
  --confirmar-remoto  required for any project that is not local=true (JSON boolean) in environment.json,
                  also with --status and --runs; it takes no value
  update options  --tag --only-files --only-db --no-db --dry-run --backup --no-verify --no-health
                  --no-rollback --health-url --health-ip --force-all --tables --local-artifact --debug

Without --tag the server downloads the latest gestor release from GitHub. Roll back with
c2f update:rollback <projectID> exec-<id> [--com-banco].
```

Triggers the system update of **one** installation through the API (`action=run`) and, with `--wait`, follows it to the end; when the API is unavailable while files are swapped, it waits up to 5 minutes. `--status=RUN` shows a previous run; `--runs` lists recent ones. Update options are the API ones (`--tag`, `--backup`, `--no-health`, `--health-url`…). Without `--tag`, the server downloads the latest GitHub release. At the end it shows the snapshot, the check, the automatic restore and how to roll back with `update:rollback`. Mass updates stay outside the core, in each network's operations.

## `update:rollback`

Use it when a delivery (project deploy or system update) broke something and you need to return to the previous state. Code: `cli/src/Commands/UpdateRollbackCommand.php`. Alias: `rollback`.

```text
Usage: c2f update:rollback <projectID> <snapshot> [--com-banco] [--dry-run] [--confirmar-remoto]

  <snapshot>     id from the deploy response (api-...) or the system update (exec-<id> or <id>)
  --com-banco    also restores the database dump taken before the delivery
  --dry-run      prints what would run, without running it
  --confirmar-remoto  required for any project that is not local=true (JSON boolean) in environment.json,
                 also with --dry-run; it takes no value

SSH projects (deploy_mode=ssh) run the updater's --rollback over SSH; the others call
POST /_api/project/rollback with the project's OAuth token.
```

Rolls back a delivery from the snapshot it left on the server:
- `<snapshot>` is the id from the API deploy response (`api-…`) or from the system update (`exec-<id>`, or just the number);
- `--com-banco` also restores the database dump taken before the delivery;
- `--dry-run` prints what would run.

The path depends on the project in `environment.json`:
- `deploy_mode: "ssh"` (test environment reached over SSH): runs `atualizacoes-sistema.php --rollback=<id> --domain=<host>` on the server over SSH, as `ssh_run_as`;
- the others: `POST /_api/project/rollback` with the project's `api.access_token`. When the token is refused (401), renew it and try again.

Over the API, the output reports how many files were restored, how many new files from the delivery were removed and what happened to the database. Run it first with `--dry-run` to check the target: over SSH the command prints the line it would run; over the API, the body it would send.

## `update:conflicts`

A clash happens when the delivery brings a new version of a file that was also changed on the server: the updater does not overwrite it on its own and waits for a decision. Use this command to see pending clashes and compare the versions. Code: `cli/src/Commands/UpdateConflictsCommand.php`. Alias: `conflicts`.

```text
Usage: c2f update:conflicts <projectID> [clashID] [--todos] [--abrir] [--json]

  (no clashID)  lists pending clashes (--todos includes resolved ones)
  <clashID>     downloads live and new versions to temp/conflicts/<project>/<id>/
                (no-ar.<ext>, nova.<ext>, mesclado.<ext>)
  --abrir       opens `code --diff no-ar nova` after downloading
  --json        prints one JSON line: {ok, choques} or {ok, choque, arquivos, pasta}

Then decide with: c2f update:resolve <projectID> <clashID> --acao=sobrescrever|manter|mesclar
```

Without an id, lists the project's pending clashes through the API (`--todos` includes resolved ones). With an id, downloads both versions to `temp/conflicts/<project>/<id>/`: `no-ar.<ext>`, `nova.<ext>` and `mesclado.<ext>`, which starts as the live version and is not wiped by a new download. `--abrir` runs `code --diff no-ar nova`.

## `update:resolve`

Closes a clash once you have decided what to do with it. Code: `cli/src/Commands/UpdateResolveCommand.php`. Alias: `resolve`.

```text
Usage: c2f update:resolve <projectID> <clashID> --acao=sobrescrever|manter|mesclar [--arquivo=PATH] [--local] [--json] [--confirmar-remoto]

  --acao      the decision (the clash lists which ones apply)
  --arquivo   merged file for --acao=mesclar (default: temp/conflicts/<project>/<id>/mesclado.<ext>)
  --local     with mesclar, also writes the merge into the local project repository
  --json      prints one JSON line: {ok, id, acao, resolvidos, local} or {ok: false, erro}
  --confirmar-remoto  required for any project that is not local=true (JSON boolean) in environment.json;
              it takes no value
```

Sends the decision: `sobrescrever` applies the new version, `manter` keeps the live one and `mesclar` sends the merged file (default: the downloaded `mesclado.<ext>`); `--local` writes the same merge into the local project repository so the next delivery already carries it.

`--json` prints one JSON line for the VS Code extension and other consumers: the list (`{ok, projeto, choques}`), the downloaded detail (`{ok, choque, binario, pasta, arquivos}`) or the resolution (`{ok, id, acao, resolvidos, local}`); errors come as `{ok: false, erro}` with exit code 1.

The three commands that talk to the API use the project's `api.access_token` and, optionally, `api_resolve_ip` in `environment.json`: it resolves the URL host to that IP (test environment without DNS for its own name).

See [system updates](../../concepts/system-updates.md) and the [project API](../api/project.md).

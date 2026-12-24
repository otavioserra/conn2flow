---
title: "CLI: Commands project"
description: "Reference for project commands registered in the c2f console."
section: reference
sources:
  - ai-workspace/en/scripts/projects/synchronize-project.sh
  - cli/src/Console/Application.php
  - cli/src/Commands/ProjectDeployCommand.php
  - cli/src/Commands/ProjectRecoverCommand.php
  - cli/src/Commands/ProjectRecoverFilesCommand.php
  - cli/src/Commands/ProjectSyncCoreCommand.php
  - cli/src/Commands/ProjectSyncDbCommand.php
  - cli/src/Commands/ProjectSyncFilesCommand.php
  - cli/src/Commands/ProjectSyncHooksCommand.php
  - cli/src/Commands/ProjectSyncResourcesCommand.php
  - cli/src/Commands/ProjectUpdateAllCommand.php
  - cli/src/Commands/ProjectUpdateSystemCommand.php
verified_at: 8a228ba4
---

# CLI: Commands project

The `project:*` commands carry a project's work from the repository to an environment: they update the local environment, publish through the API, bring data back and run single pipeline stages. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect. Always check the project's target before running a command with external effects.

## `project:deploy`

Publishes the project through the [project API](../api/project.md). Use it when the change is ready and the target is a server (staging or production) that receives the package on the `/_api/project/update` route. Source: `cli/src/Commands/ProjectDeployCommand.php`.

```text
Usage: c2f project:deploy [projectID] [--contents=Sim|Não] [--confirmar-remoto]

Deploys current project or specified project ID to its server through the API.
  --confirmar-remoto  Required, together with the projectID, for any project that is not local=true (JSON boolean)
                      in environment.json. It takes no value. Without a projectID the command uses
                      devEnvironment.projectTarget, only if it is local=true. Unknown options and extra arguments
                      are refused. Every refusal exits with 1 before running anything (req-437).
```

The command calls the `deploy-project-v2.sh` script, which packages the project and sends the ZIP. On success the API returns the update summary (database logs, sitemap, migrations and the snapshot it created); with another deploy running on the server, the API answers HTTP 409. `--contents=Não` leaves the contents folder out of the package.

The command publishes over HTTPS, so `deploy_mode` does not matter here: any project without `local: true` (boolean) counts as remote and is refused before resources are compiled, unless `--confirmar-remoto` is given. The flag takes no value: `--confirmar-remoto=no` does not confirm. Projects with `local: true` need no flag. Without a project ID, the command uses `devEnvironment.projectTarget` only if that project is local; a remote target always needs its ID written in the command. Unknown options and extra arguments are refused, so a typo such as `--projeto=ID` never publishes the default project.

## `project:recover`

The reverse of deploy: downloads the project data from the target through the `/_api/project/recover` route. Use it when the server database received edits that must come back to the local environment. Source: `cli/src/Commands/ProjectRecoverCommand.php`.

```text
Usage: c2f project:recover [projectID] [--contents]

Downloads and recovers remote project data into the local environment.
```

## `project:recover-files`

Compares the server files with the delivery manifests and downloads the differences. Use it when someone edited files directly on the server and you need to decide what to bring into the repository.

```text
Usage: c2f project:recover-files <projectID> [--simular|--aplicar] [--camada=projeto|core|plugin:<id>] [--caminho=PATH --acao=sobrescrever|manter|mesclar --arquivo=PATH] [--json]
Default is simulation. --aplicar writes intact project files; for a local clash, select one path and action. Core and plugin files are downloaded only.
```

By default, simulates and downloads differences into `temp/recover-files/<project>/<run>/servidor/`, with `relatorio.json`. `--aplicar` copies project-layer files when the local file still matches the manifest hash. If the local file also changed, it reports the three valid actions; decide one file by repeating with `--aplicar --caminho=<path> --acao=<action>`. `mesclar` requires `--arquivo` with the merged result. Core and plugin files are downloaded for inspection without writing to the local repository. `--json` emits one structured line for tools.

## Single pipeline stages

The commands below run a single stage of `project:update-all`. Use them to repeat a stage that failed or when you know exactly what changed; for an ordinary change, prefer the full pipeline, which runs everything in the right order and under the deploy lock.

`project:sync-core`, `project:sync-files`, `project:sync-db` and `project:sync-hooks` have the same protection as the pipeline: a project with an SSH target that is not `local: true` is refused with exit code 1, before opening any connection, unless `--confirmar-remoto` is given with the operator's authorization. The text `"true"`, a number or a missing key count as remote. A project missing from `environment.json` is also refused without the flag; an identifier outside `[a-zA-Z0-9_-]`, even with it.

### `project:sync-core`

Copies the updated Core files to the project target. Source: `cli/src/Commands/ProjectSyncCoreCommand.php`.

```text
Usage: c2f project:sync-core <projectID> [--skip-css] [--confirmar-remoto]

Runs sync-core-to-project.sh --project <projectID> [--skip-css]
  --skip-css  Skip the Tailwind compilation of the Core resources before the copy (req-269).
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-423).
```

### `project:sync-db`

Runs the database updater on the project target. Source: `cli/src/Commands/ProjectSyncDbCommand.php`.

```text
Usage: c2f project:sync-db <projectID> [--core-resources] [--confirmar-remoto]

Runs updates-manager-database.sh --project <projectID>. --core-resources keeps core ownership when synchronizing core seeds into the project target.
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-434).
```

`--core-resources` is what the pipeline uses in the stage where the data being sent is still the core's: the project identifies the target but does not become the owner of those records.

### `project:sync-files`

Synchronizes the project files by checksum. Source: `cli/src/Commands/ProjectSyncFilesCommand.php`.

```text
Usage: c2f project:sync-files <projectID> [--contents=Sim|Não] [--confirmar-remoto]

Runs synchronize-project.sh
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-434).
```

### `project:sync-hooks`

Rebuilds only the project's hooks table, without the rest of the database sync. Use it after editing a `hooks.json`. Source: `cli/src/Commands/ProjectSyncHooksCommand.php`.

```text
Usage: c2f project:sync-hooks <projectID> [--confirmar-remoto]

Runs the project database transport in hooks-only mode.
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-434).
```

### `project:sync-resources`

Compiles the project resources (the `*Data.json` files). Source: `cli/src/Commands/ProjectSyncResourcesCommand.php`.

```text
Usage: c2f project:sync-resources [projectID] [--skip-css]

Runs update-resource-data.sh [--project projectID] [--skip-css]
  --skip-css  Skip the Tailwind compilation; the precompiled CSS already on disk is kept (req-269).
```

## `project:update-all`

The full pipeline for a project in the development or test environment: minifies JavaScript, syncs Core, database, resources and files, validates the database, rebuilds the derived CSS and publishes the assets. Source: `cli/src/Commands/ProjectUpdateAllCommand.php`.

```text
Usage: c2f project:update-all <projectID> [--contents=Sim|Não] [--confirmar-remoto] [--no-wait] [--lock-wait=<minutes>] [--no-maintenance] [--no-verify] [--skip-css]

Executes the full 8-stage synchronization pipeline. A deploy_mode=ssh project marked local=true receives remote confirmation automatically. Any other SSH target is refused before any effect (exit 1) unless --confirmar-remoto is given; only the JSON boolean true counts as local (req-423).
req-197: checks migrations first (db:check-migrations) and runs under a deploy lock per target (SSH host+path or local folder, in GIT/.c2f-deploy-locks/). A second pipeline waits for the lock (default 30 min); --no-wait fails at once.
req-213: ends with project:verify, which lists target files that differ from the source or exist only at the target.
req-269: --skip-css skips the Tailwind compilation (stages 2 and 4) and the derived CSS rebuild (stage 7). For backend, database or test changes only: a change to HTML or CSS needs the full pipeline.
```

Each stage shows in the terminal as `1/8` to `8/8`. Failures in minification, CSS or asset publishing become warnings and the command may still finish successfully, so read the warnings at the end. The final check (`project:verify`) only lists differences; it does not change the result. `--skip-css` is only for backend, database or test changes.

## `project:update-system`

Updates dependencies, Composer packages and migrations in the project. Source: `cli/src/Commands/ProjectUpdateSystemCommand.php`.

```text
Usage: c2f project:update-system [projectID] [--confirmar-remoto]

Runs update-system.sh --project <projectID>. TLS is always verified (REQ-355 / BL-081): for a local Lab, set devProjects.<id>.api_ca_file to the environment CA. --insecure was removed.
  --confirmar-remoto  Required, together with the projectID, for any project that is not local=true (JSON boolean)
                      in environment.json. It takes no value. Without a projectID the command uses
                      devEnvironment.projectTarget, only if it is local=true. Unknown options and extra arguments
                      are refused. Every refusal exits with 1 before running anything (req-437).
```

## Pipeline behavior

`project:update-all` accepts a project id as argument or `--project` and runs the stages in this order: JavaScript minification, Core sync, database (with the core resources), project resources, files, final database validation, derived CSS rebuild and asset publishing. Before the database stage it removes obsolete project migrations on the target (`synchronize-project.sh --migrations-only`): rsync deletes nothing and the target folder also holds the core migrations, so the cleanup is per owner and only reports clashes. SSH projects marked `local: true` (boolean) receive automatic remote confirmation; others require `--confirmar-remoto`. `project:deploy` and `project:update-system` publish through the API and require the project ID and the flag for every project without `local: true`. `project:deploy` calls a Bash upload script for `/_api/project/update`; `project:recover` downloads data via `/_api/project/recover`. See the [deploy guide](../../guides/deploy-a-project.md).

**Deploy lock.** Before the first stage the pipeline runs `db:check-migrations` for the project (a duplicated version or class stops everything before anything is sent). Then it takes the lock of the **target**: the SSH host and path, or the local folder. The lock lives in `GIT/.c2f-deploy-locks/`, a folder shared by every clone and worktree of the core, the same on Windows and WSL (`C2F_LOCK_DIR` overrides). A second pipeline for the same target waits for the lock, reporting every minute who holds it, up to `--lock-wait` minutes (default 30); `--no-wait` fails at once. The lock is released at the end, also when a stage fails. The system update and the API deploy use the environment lock (`temp/deploy.lock`); while it is alive they refuse (API: HTTP 409; CLI update: exit code 8).

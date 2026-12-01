---
title: "CLI: Commands manager"
description: "Reference for manager commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/ManagerBuildCommand.php
  - cli/src/Commands/ManagerCommitCommand.php
  - cli/src/Commands/ManagerReleaseCommand.php
  - cli/src/Commands/ManagerSyncFilesCommand.php
  - cli/src/Commands/ManagerUpdateAllCommand.php
verified_at: b1a69317
---

# CLI: Commands manager

Syntax from executable help; check the source before running commands with external effects.

## `manager:build`

Source: `cli/src/Commands/ManagerBuildCommand.php`.

```text
Usage: c2f manager:build

Runs ai-workspace/en/scripts/updates/build-local-manager.sh
```

## `manager:commit`

Source: `cli/src/Commands/ManagerCommitCommand.php`.

```text
Usage: c2f manager:commit <commit-message>

Executes commit.sh with standard message conventions.
```

## `manager:release`

Source: `cli/src/Commands/ManagerReleaseCommand.php`.

```text
Usage: c2f manager:release <type> <tagMsg> <commitMsg> [mode]

Arguments:
  type       Release type (patch, minor, major)
  tagMsg     Tag annotation message
  commitMsg  Release commit message
  mode       automatic (default) or manual
```

## `manager:sync-files`

Source: `cli/src/Commands/ManagerSyncFilesCommand.php`.

```text
Usage: c2f manager:sync-files [--target=ID] [--transport=auto|ssh|docker|api] [--skip-resources]
                              [--skip-css] [--confirmar-remoto]

Runs ai-workspace/en/scripts/dev-environment/synchronize-manager.sh checksum

  --skip-resources     Do not compile the Core resources again (they were just compiled).
  --target=ID          devProjects entry of environment.json (alias: --project=ID). Default:
                       devEnvironment.projectTarget, then devEnvironment itself.
  --transport=MODE     auto (default) | ssh | docker | api. auto picks the first available:
                       ssh     deploy_mode="ssh", or ssh_host + ssh_user + ssh_target_path;
                       docker  legacy: dockerPath AND the conn2flow-app container running;
                       api     POST /_api/system/update; needs url + api.access_token.
                               The server installs the latest release, --tag=TAG or the package
                               already on it (--local-artifact): local files are NOT uploaded.
                               --dry-run only applies to this transport (the server still refreshes its updater).
  --confirmar-remoto   Required for a target that is not local=true in environment.json.
```

## `manager:update-all`

Source: `cli/src/Commands/ManagerUpdateAllCommand.php`.

```text
Usage: c2f manager:update-all [--target=ID] [--transport=auto|ssh|docker|api] [--build-only] [--skip-css]
                              [--confirmar-remoto] [--no-wait] [--lock-wait=<minutes>] [--no-maintenance]

Executes sequential update of resources, files, and database.

  --build-only         Only the local build (minification, resources, Tailwind, seeds): no target is read.
  --target=ID          devProjects entry of environment.json (alias: --project=ID). Default:
                       devEnvironment.projectTarget, then devEnvironment itself.
  --transport=MODE     auto (default) | ssh | docker | api. auto picks the first available:
                       ssh     deploy_mode="ssh", or ssh_host + ssh_user + ssh_target_path;
                       docker  legacy: dockerPath AND the conn2flow-app container running;
                       api     POST /_api/system/update; needs url + api.access_token.
                               The server installs the latest release, --tag=TAG or the package
                               already on it (--local-artifact): local files are NOT uploaded.
                               --dry-run only applies to this transport (the server still refreshes its updater).
  --confirmar-remoto   Required for a target that is not local=true in environment.json.

Docker is not required. With no transport the local build still completes (exit 0), and the command
explains what to configure; an explicit --target or --transport that cannot be used exits with 1.
Files the target project overrides are preserved; the project itself is not published (project:deploy).
req-269: --skip-css skips the Tailwind compilation (stage 2) and the derived CSS rebuild (stage 5). For backend, database or test changes only: a change to HTML or CSS needs the full pipeline.
```

## Local update

`manager:update-all` orchestrates the Core pipeline over SSH, the API or, optionally, Docker. Choose the target with `--target`; a target that is not `local: true` requires `--confirmar-remoto`. `--build-only` stops after the local build. The API installs a published release and does not upload this tree. It syncs resources and files, updates the database and rebuilds derived CSS. Run one update at a time; published runtime reads HTML and CSS from the database.

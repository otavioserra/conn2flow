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
verified_at: 7dce22e9
---

# CLI: Commands manager

The `manager:*` commands take care of the Core itself: they package the gestor, take the repository tree to a test environment and record commits and releases. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect. To take a project (not the Core) to an environment, use the [project commands](project.md).

## `manager:build`

Builds the gestor package (`gestor.zip` and `gestor.zip.sha256`) from the local tree, in the same format as a release. Use it when you need to test an installation with code that has not been published yet. Source: `cli/src/Commands/ManagerBuildCommand.php`.

```text
Usage: c2f manager:build

Runs ai-workspace/en/scripts/updates/build-local-manager.sh
```

The script copies `gestor/` to a temporary folder, generates the resources, strips the `resources/` folders and development files (tests, `phpunit.xml`, logs) and writes the ZIP with its hash to `dev-environment/data/sites/localhost/conn2flow-github/`. The last step fixes file ownership inside the `conn2flow-app` container, so the script expects the Docker development environment.

## `manager:commit`

Bumps the gestor *patch* version and creates a commit with the given message. Source: `cli/src/Commands/ManagerCommitCommand.php`.

```text
Usage: c2f manager:commit <commit-message>

Executes commit.sh with standard message conventions.
```

> [!WARNING]
> `commit.sh` stages **every** change in the tree (`git add .`) and runs `git push` right after the commit. Check `git status` first: whatever is modified goes along. For selective commits, use Git directly.

## `manager:release`

Publishes a gestor version: bumps the version, generates the resources, creates the commit and the `gestor-v<version>` tag and pushes both to the remote. Use it to close a version, with a clean tree. Source: `cli/src/Commands/ManagerReleaseCommand.php`.

```text
Usage: c2f manager:release <type> <tagMsg> <commitMsg> [mode]

Arguments:
  type       Release type (patch, minor, major)
  tagMsg     Tag annotation message
  commitMsg  Release commit message
  mode       automatic (default) or manual

Refused before the script runs (exit 1): an invalid or empty last argument, extra arguments, any argument
starting with '-', and messages the shell cut or changed. For a multi-line message use ./c2f in Git Bash.
```

The command also refuses to run, with exit code 1 and before calling the script, when the mode is neither `automatic` nor `manual`, when it arrives empty or when the shell cut or changed a message: a lost `manual` would become an automatic release. Without the 4th argument the mode is `automatic`. A multi-line message only goes through `./c2f` in Git Bash or `c2f.ps1`; `c2f.bat` and `c2f.cmd` refuse it.

Before touching anything, `release.sh` refuses to run if the tree has changes, if `README.md`, `README-PT-BR.md` and `CHANGELOG.md` do not mention the next version or if the tag already exists. In `automatic` mode, pushing the tag triggers the GitHub release workflow, which builds the package. In `manual` mode, the script itself builds the ZIP and creates the release with the GitHub CLI (`gh`), which must be authenticated.

## `manager:sync-files`

Copies the Core files to the test environment, comparing by checksum. It is stage 3 of `manager:update-all`; run it alone only when you know the change is files only. Source: `cli/src/Commands/ManagerSyncFilesCommand.php`.

```text
Usage: c2f manager:sync-files [--target=ID] [--transport=auto|ssh|docker|api] [--skip-resources]
                              [--skip-css] [--confirmar-remoto]

Runs ai-workspace/en/scripts/dev-environment/synchronize-manager.sh checksum

  --skip-resources     Do not compile the Core resources again (they were just compiled).
  --target=ID          devProjects entry of environment.json (alias: --project=ID). Default:
                       devEnvironment.projectTarget, then devEnvironment itself, only if local.
                       devEnvironment over SSH or the API also needs local=true (req-437).
  --transport=MODE     auto (default) | ssh | docker | api. auto picks the first available:
                       ssh     deploy_mode="ssh", or ssh_host + ssh_user + ssh_target_path;
                       docker  legacy: dockerPath AND the conn2flow-app container running;
                       api     POST /_api/system/update; needs url + api.access_token.
                               The server installs the latest release, --tag=TAG or the package
                               already on it (--local-artifact): local files are NOT uploaded.
                               --dry-run only applies to this transport (the server still refreshes its updater).
  --confirmar-remoto   Required, together with a written --target=ID, for a target that is not local=true
                       (JSON boolean) in environment.json. It takes no value and is refused without --target
                       (req-437).
```

With no transport available the command fails and explains what to configure. Over the `api` transport, the server installs a release with `--only-files`: the files of your local tree are not uploaded.

## `manager:update-all`

The full Core pipeline in a development or test environment. Use it after changing the Core, to see the change working in the environment. Source: `cli/src/Commands/ManagerUpdateAllCommand.php`.

```text
Usage: c2f manager:update-all [--target=ID] [--transport=auto|ssh|docker|api] [--build-only] [--skip-css]
                              [--confirmar-remoto] [--no-wait] [--lock-wait=<minutes>] [--no-maintenance]

Executes sequential update of resources, files, and database.

  --build-only         Only the local build (minification, resources, Tailwind, seeds): no target is read.
  --target=ID          devProjects entry of environment.json (alias: --project=ID). Default:
                       devEnvironment.projectTarget, then devEnvironment itself, only if local.
                       devEnvironment over SSH or the API also needs local=true (req-437).
  --transport=MODE     auto (default) | ssh | docker | api. auto picks the first available:
                       ssh     deploy_mode="ssh", or ssh_host + ssh_user + ssh_target_path;
                       docker  legacy: dockerPath AND the conn2flow-app container running;
                       api     POST /_api/system/update; needs url + api.access_token.
                               The server installs the latest release, --tag=TAG or the package
                               already on it (--local-artifact): local files are NOT uploaded.
                               --dry-run only applies to this transport (the server still refreshes its updater).
  --confirmar-remoto   Required, together with a written --target=ID, for a target that is not local=true
                       (JSON boolean) in environment.json. It takes no value and is refused without --target
                       (req-437).

Docker is not required. With no transport the local build still completes (exit 0), and the command
explains what to configure; an explicit --target or --transport that cannot be used exits with 1.
Files the target project overrides are preserved; the project itself is not published (project:deploy).
req-269: --skip-css skips the Tailwind compilation (stage 2) and the derived CSS rebuild (stage 5). For backend, database or test changes only: a change to HTML or CSS needs the full pipeline.
```

The stages run in this order: 1) minification of the authored JavaScript; 2) resource compilation (`resources:sync`); 3) files (`manager:sync-files`); 4) database (`db:update`); 5) derived CSS rebuild (`css:rebuild`); 6) asset publication to `dist/` (`assets:publish`). A failure in stages 2, 3 or 4 stops the pipeline; in stages 1, 5 and 6 the command only warns and goes on, because the site keeps working without them. With `--build-only`, or with no transport configured, the command stops after stage 2. Over SSH, the pipeline checks the migrations (`db:check-migrations`), takes the target's deploy lock and turns maintenance mode on during the stages, unless you pass `--no-maintenance`.

## Local update

`manager:update-all` orchestrates the Core pipeline over SSH, the API or, optionally, Docker. Choose the target with `--target`; a target that is not `local: true` requires `--target=ID` written in the command and `--confirmar-remoto`. The default target is only used when it is local, and `--confirmar-remoto` without `--target` is refused before anything runs. `devEnvironment` itself follows the same rule when it publishes over SSH or the API: declare `"local": true` in it if the server is local, or write `--target=__core__ --confirmar-remoto`; on a local folder or Docker the key is optional. Repeated, empty or loose targets (`--target=a --target=b`, `--target=`, `--target ID`) are refused too. Only the boolean `true` counts: the text `"true"` or a number is treated as remote. `--build-only` stops after the local build. The API installs a published release and does not upload this tree. It syncs resources and files, updates the database and rebuilds derived CSS. Run one update at a time; published runtime reads HTML and CSS from the database.

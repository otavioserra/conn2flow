---
title: "CLI: Commands installer"
description: "Reference for installer commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/InstallerBuildCommand.php
  - cli/src/Commands/InstallerNewCommand.php
  - cli/src/Commands/InstallerReleaseCommand.php
  - cli/src/Commands/InstallerSyncCommand.php
verified_at: 7dce22e9
---

# CLI: Commands installer

The `installer:*` commands take care of the standalone gestor installer (the `gestor-instalador/` folder): they package it, take it to the development environment, create a fresh installation for testing and publish versions. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

## `installer:build`

Builds the `instalador.zip` package from the local tree, in the same format as the release. Use it before testing the installer with unpublished code. Source: `cli/src/Commands/InstallerBuildCommand.php`.

```text
Usage: c2f installer:build

Runs build-local-manager-installer.sh
```

The package goes to `dev-environment/data/sites/localhost/conn2flow-github/`, the same folder used by `manager:build`.

## `installer:new`

Creates a test installation from scratch using the installer. Use it to test the full installation flow. Source: `cli/src/Commands/InstallerNewCommand.php`.

```text
Usage: c2f installer:new

Runs create-new-installation.sh
```

The script builds the installer, reads the destination folder from `devInstallerEnvironment.target` in `environment.json`, unzips `instalador.zip` there and fixes permissions in the `conn2flow-app` container when Docker is present. At the end it reports the folder and the URL `http://localhost/instalador/`.

> [!WARNING]
> Before unzipping, the script **deletes all contents** of the destination folder. Check `devInstallerEnvironment.target` before running it.

## `installer:release`

Publishes an installer version: bumps the version, creates the commit and the `instalador-v<version>` tag and pushes both to the remote. Use it to close an installer version. Source: `cli/src/Commands/InstallerReleaseCommand.php`.

```text
Usage: c2f installer:release <type> <tagMsg> <commitMsg> [mode]

Runs release-installer.sh with version bumps and changelog.

Refused before the script runs (exit 1): an invalid or empty last argument, extra arguments, any argument
starting with '-', and messages the shell cut or changed. For a multi-line message use ./c2f in Git Bash.
```

The arguments and the command's refusals (invalid or empty mode, message changed by the shell) are the same as [`manager:release`](manager.md). As there, the script refuses to run if `README.md` and `README-PT-BR.md` do not mention the next version or if the tag already exists.

## `installer:sync`

Copies the installer to `public_html/instalador/` in the Docker development environment, comparing by checksum. Use it after editing the installer, to test the change. Source: `cli/src/Commands/InstallerSyncCommand.php`.

```text
Usage: c2f installer:sync

Runs synchronize-manager-installer.sh checksum
```

It only copies new or changed files; nothing is deleted at the target.

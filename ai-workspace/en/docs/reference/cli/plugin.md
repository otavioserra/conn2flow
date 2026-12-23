---
title: "CLI: Commands plugin"
description: "Reference for plugin commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/PluginBuildCommand.php
  - cli/src/Commands/PluginCommitCommand.php
  - cli/src/Commands/PluginReleaseCommand.php
  - cli/src/Commands/PluginResourcesCommand.php
  - cli/src/Commands/PluginSyncCommand.php
verified_at: 7dce22e9
---

# CLI: Commands plugin

The `plugin:*` commands work on the plugin under development in `dev-plugins/plugins/<private|public>/`: they package it, compile resources, sync it with the test environment and record commits and releases. The type (`private` or `public`) picks which of the two plugins; the default is `private`. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

## `plugin:build`

Builds the plugin ZIP. Use it before installing the plugin in a test gestor. Source: `cli/src/Commands/PluginBuildCommand.php`.

```text
Usage: c2f plugin:build [private|public]

Defaults to 'private'.
```

## `plugin:commit`

Runs the plugin's own commit script. Use it to record a change in the plugin repository. Source: `cli/src/Commands/PluginCommitCommand.php`.

```text
Usage: c2f plugin:commit <message> [private|public]

Defaults to 'private'.
```

> [!WARNING]
> In the template shipped in `dev-plugins/templates/environment/scripts/`, the plugin commit and release scripts stage **every** change (`git add .`) and run `git push`. Check `git status` in the plugin repository first.

## `plugin:release`

Runs the plugin's own release script (version, commit, tag and push). Use it to close a plugin version. Source: `cli/src/Commands/PluginReleaseCommand.php`.

```text
Usage: c2f plugin:release <type> <tagMsg> <commitMsg> [private|public]

Arguments:
  type       Release type (patch, minor, major)
  tagMsg     Tag annotation message
  commitMsg  Release commit message
  pluginType private (default) or public; any other value is refused

Refused before the script runs (exit 1): an invalid or empty last argument, extra arguments, any argument
starting with '-', and messages the shell cut or changed. For a multi-line message use ./c2f in Git Bash.
```

The plugin script has no `manual` mode: it always pushes the tag. Messages follow the same refusals as [`manager:release`](manager.md); a `public` lost by the shell would release the `private` plugin.

## `plugin:resources`

Compiles the plugin resources (the `*Data.json` files). Use it after editing the plugin's layouts, pages, components or variables. Source: `cli/src/Commands/PluginResourcesCommand.php`.

```text
Usage: c2f plugin:resources [private|public]

Defaults to 'private'.
```

## `plugin:sync`

Syncs the plugin files with the test environment by checksum. Use it to see the change working. Source: `cli/src/Commands/PluginSyncCommand.php`.

```text
Usage: c2f plugin:sync [private|public]

Defaults to 'private'.
```

## Package

`plugin:build` defaults to `private` and calls the Bash build script; `public` selects the other mode. `plugin:resources` compiles the active plugin. The installer looks for `manifest.json` with `id`, `name` and `version`; see [create a plugin](../../guides/create-a-plugin.md).

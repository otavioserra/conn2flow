---
title: "Create a plugin"
description: "Structure a plugin's manifest, modules and resources, compile its data, build the package and check the installation in the local environment."
section: guides
sources:
  - dev-plugins/templates/plugin/manifest.json
  - gestor/bibliotecas/plugins-installer.php
  - cli/src/Commands/PluginBuildCommand.php
  - cli/src/Commands/PluginResourcesCommand.php
verified_at: e5b61f8e
---

# Create a plugin

In this guide you will put together a Conn2Flow plugin in the format the official installer expects, from the manifest and folder structure to resource compilation, packaging and a local test.

## Step 1: Start from the official template and structure the manifest

The authoring template lives in `dev-plugins/templates/plugin/`. A complete plugin package organizes its files in these folders and files:

- `manifest.json`: the plugin's metadata and identification
- `modules/`: the plugin's admin or functional modules
- `resources/`: pages, layouts, components and variables per language
- `db/data/`: compiled `*Data.json` files
- `db/migrations/`: the plugin's database migrations

When extracting a ZIP file, the installer looks for the manifest at the package root, in the `plugin/` subfolder or recursively. Three fields are mandatory in `manifest.json`:

- `id`: accepts only lowercase letters, digits, hyphen (`-`) and underscore (`_`).
- `name`: the plugin's readable name.
- `version`: a semantic version in `x.y.z` format.

> [!IMPORTANT]
> The manifest's mandatory name is `manifest.json`. Do not assume that a `plugin.json` file (common in other ecosystems) will be recognized by the Conn2Flow installer.

## Step 2: Create the modules and compile the resources

Build the modules and resources inside the package, always keeping the language pairs you need (`pt-br` and `en`).

Before packaging, run the resource compiler of the active plugin from the CLI to update the `*Data.json` files:

```sh
php cli/c2f.php plugin:resources
```

Check the `*Data.json` files generated in `db/data/` to make sure every page, variable and module of the plugin was included correctly.

## Step 3: Build the package

To call the local build script and generate the plugin package, run:

```sh
php cli/c2f.php plugin:build private
```

For every option and syntax variation of the plugin commands, see the [plugins CLI](../reference/cli/plugin.md).

## Step 4: Check installation and uninstallation

At installation time, the `plugins-installer.php` library handles the whole safety cycle: it fetches the package (local or from GitHub), computes the SHA-256 checksum, validates `manifest.json`, extracts it to a temporary *staging* folder and only then replaces the final folder, and it can even create an automatic backup when a previous installation exists.

> [!TIP]
> Always test the full installation **and** uninstallation of your plugin in a local environment with disposable data before distributing it.

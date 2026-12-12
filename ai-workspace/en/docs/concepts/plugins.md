---
title: "Plugins"
description: "Add modules, resources and migrations to Conn2Flow without changing the core: the manifest format, the installer's validation and the isolation caveats."
section: concepts
order: 70
sources:
  - gestor/bibliotecas/plugins-installer.php
  - gestor/modulos/admin-plugins/admin-plugins.php
verified_at: 3b099ff0
---

# Plugins

When you need to reuse a set of modules, resources and tables across several Conn2Flow installations, without editing the system core, the right way to package that delivery is as a **plugin**.

The `admin-plugins` admin module handles installing and updating these packages, and accepts three different sources:

- a `.zip` file uploaded directly;
- a GitHub repository (public or private);
- a local path on the server.

## How the installer processes a package

When it receives a plugin, the installer runs a validation flow before putting it to work:

1. **Integrity check (when available):** if a `.sha256` file comes with the `.zip`, the `plugin_process()` function validates the hash before extracting anything. Without that file, the system still computes the checksum to detect whether the package changed and to skip needless reprocessing, but that is only an optimization: it does not authenticate where the file came from.
2. **Extraction to a temporary area:** the package is extracted to `gestor/temp/plugins/<slug>/`.
3. **Manifest validation:** the installer looks for `manifest.json` and requires the `id`, `name` and `version` fields, the last one in semantic `x.y.z` format. If the manifest is missing or the version is invalid, the installation stops.
4. **Installation and synchronization:** once the package is validated, its files go to `gestor/plugins/<slug>/`. The installation can run the package's database migrations and synchronize the modules and resources it declares.

> [!WARNING]
> Installing a plugin runs PHP code shipped in the package, including database migrations. Always confirm where the package comes from and review its `manifest.json` before installing.

## Module structure and important caveats

Inside a plugin, modules live in `modules/<id>/` or `modulos/<id>/`, following the same pattern as the core: a JSON definition file and a `resources/<language>/` folder for pages, components and variables.

When you create or install plugins, keep two details of the current architecture in mind:

- **Module IDs must be unique across the whole installation:** [hooks](hooks.md) synchronization deletes old records using only the module ID, without telling apart whether it belongs to the core or to a plugin. Two modules with the same ID overwrite each other's hooks.
- **Widgets in plugins:** the current [widgets](widgets.md) renderer only looks inside `gestor/modulos/`. A widget that exists only under `plugins/` is not found through that path.

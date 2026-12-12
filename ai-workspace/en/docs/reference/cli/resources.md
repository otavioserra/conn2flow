---
title: "CLI: Commands resources"
description: "Reference for resources commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/ResourcesSyncCommand.php
verified_at: 7dce22e9
---

# CLI: Commands resources

The `resources:sync` command compiles the Core resources (pages, layouts, components, variables, AI modes and prompts, forms) from `resources/` into the data files the database receives. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

## `resources:sync`

Use it after editing any Core resource. It is stage 2 of `manager:update-all`; on its own it only updates the data files on disk, without taking anything to the database. Source: `cli/src/Commands/ResourcesSyncCommand.php`.

```text
Usage: c2f resources:sync [options]

Executes the full pipeline of resource compilation, scanning layouts, pages, components,
variables, AI modes, and forms, verifying checksums and updating gestor/db/data/*Data.json.

Options:
  --only=<target>  Compile only the selected data target.
  --skip-css       Skip Tailwind CSS compilation.
  --resource=<id>  Compile Tailwind for one resource.
  --no-origin-update  Leave resource source metadata unchanged.
  --no-assets         Leave asset version metadata unchanged.
  --force          Force rebuild of precompiled CSS and assets cache.
```

## Actual effect

`resources:sync` runs the `resources/` to `gestor/db/data/*Data.json` compiler and publishes assets when a destination is configured. `--force` is passed to the compiler as `--tailwind-force` and forces the precompiled CSS to be rebuilt. `--only=<target>` limits compilation to one target (for example `pages`, `components` or `variables`); an unknown target stops the run with an error. When compilation succeeds, the command also tries to publish the assets to `dist/`; if that publication fails, it only warns. See [resources](../../concepts/resources.md).

---
title: "CLI: Commands module"
description: "Reference for module commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/ModuleCreateCommand.php
verified_at: 7dce22e9
---

# CLI: Commands module

The `module:create` command creates the skeleton of an admin (CRUD) module following the Core pattern, ready to be adjusted. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

## `module:create`

Use it when starting a new admin panel module, instead of copying another module by hand. Source: `cli/src/Commands/ModuleCreateCommand.php`.

```text
Usage: c2f module:create <module-id> [options]

Creates a complete canonical module in gestor/modulos/<module-id>/ with:
  - <module-id>.php (Controller with lifecycle hooks)
  - <module-id>.json (Schema metadata with natural_key strategy)
  - <module-id>.js (Frontend script)
  - resources/pt-br/ & resources/en/ (Pages, templates, variables)

Arguments:
  module-id     Kebab-case identifier of the module (e.g. 'relatorios-gerenciais').

Options:
  --table=NAME  Custom database table name (default: same as module identifier with underscores).
```

## After scaffolding

`module:create` normalizes the id to kebab case and refuses an existing directory. It generates controller, JSON, JS and pt-br/en resources; review permissions, CRUD and history before sync. See [create a module](../../guides/create-a-module.md).

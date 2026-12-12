---
title: "Create an administrative module"
description: "Generate a module's initial skeleton from the CLI, review the controller, permissions and bilingual resources, and publish it to the local environment."
section: guides
sources:
  - cli/src/Commands/ModuleCreateCommand.php
  - gestor/modulos/menus/menus.json
  - gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php
verified_at: e5b61f8e
---

# Create an administrative module

In this guide you will create a new admin module in the Conn2Flow Core, from generating the initial structure with the CLI to the security review and synchronization with the local database.

## Before you start

- Have the Core's local environment ready and running.
- Always run the commands from the **root of the Core repository**.

## Step 1: Generate the module scaffold

Before creating the module, you can check every option the generator accepts:

```sh
php cli/c2f.php module:create --help
```

Then create the module skeleton by giving the identifier you want and, optionally, the database table name:

```sh
php cli/c2f.php module:create meu-modulo --table=minha_tabela
```

The command automatically normalizes the identifier to lowercase *kebab-case* and uses underscores by default for the table name. As a safeguard, if the `gestor/modulos/<id>/` directory already exists, the command returns an error without overwriting anything.

The scaffold creates the module's whole initial base:
- `<id>.php` (main controller)
- `<id>.json` (module manifest and metadata)
- `<id>.js` (client-side behavior)
- Resources in both languages (`pt-br` and `en`), including initial pages and variables.

## Step 2: Review the generated code and resources

The generated code is a starting point: it **does not replace a functional review or a security review**. Before publishing or integrating the module:

1. Review the controller and every generated operation: permission checks, input validation, CSRF protection, history logging and the exact column and table names.
2. Adjust the pages and links in `resources/<language>/` and in the `<id>.json` manifest.

For a reference of how a complete real module is organized in production, see [menus](../reference/modules/menus.md). To understand how pages, templates and variables are compiled, read [resources](../concepts/resources.md).

## Step 3: Synchronize with the local database

Since the Conn2Flow runtime serves pages and styles from the database, run the Core's local pipeline to compile the new resources and apply them to the development environment:

```sh
php cli/c2f.php manager:update-all
```

When it finishes, check whether the compiler reported any orphan resource or synchronization warning before considering the module ready to use.

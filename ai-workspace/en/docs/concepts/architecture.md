---
title: "Conn2Flow architecture"
description: "How the router, modules, resources and database connect to build every page."
section: concepts
order: 10
sources:
  - gestor/gestor.php
  - gestor/config.php
  - gestor/bibliotecas/gestor.php
verified_at: ad58064f
---

# Conn2Flow architecture

When someone opens a URL on a Conn2Flow site, the server does not look for a loose `.html` file on disk. Instead, a central PHP application, called the **Gestor**, receives the request, works out which page matches that address in the active language, checks whether the visitor may see it, runs the logic of the associated module and builds the final HTML from the database.

This architecture draws a clear line between **where you author** (versioned files in the repository) and **where the site serves from** (records in the SQL database). The result is a predictable flow for both public pages and admin screens.

## The entry point

The Gestor splits its work into two moments as soon as a request arrives:

- **`gestor/config.php`** sets the stage: it loads settings, system paths and language definitions.
- **`gestor/gestor.php`** takes over: it interprets the route, checks permissions, looks the page up in the database and builds the response.

To follow that order step by step, including the detours for API routes and static files, see the [request lifecycle](request-lifecycle.md).

## Modules and resources: from authoring to the database

In Conn2Flow, each feature lives in a **module** inside `gestor/modulos/<id>/`. A module can bring together:

- a PHP controller (the feature's logic);
- a JSON metadata file;
- JavaScript files;
- widgets;
- its own resources under `resources/<language>/`.

Resources that apply to the whole system, such as shared layouts and global pages, live in `gestor/resources/<language>/`.

Going from editing a file to seeing it live takes two steps:
1. The **compiler** reads the authoring files and generates the `*Data.json` files.
2. The **updater** writes those records into the SQL database.

At normal runtime, pages, layouts, components and variables are read straight from the database. Keep in mind that a page is only found if it exists in the **active language** and with the **matching path**. To go deeper into this flow and how to extend it, see [resources](resources.md) and [hooks](hooks.md).

> [!IMPORTANT]
> Editing only an HTML file under `resources/` does not change the published page: the pipeline has to update the database records and rebuild the derived CSS.

### Admin screens and free-form routes

Admin modules usually rely on the `interface_iniciar()` and `interface_finalizar()` functions, which take care of CRUD, permission checks and the standard screen layout. That pattern is not mandatory, though: custom controllers and routes remain fully possible when a feature needs its own behavior.

## Where each part lives

To find your way around the repository quickly, each directory has a well-defined responsibility:

| Directory / File | Role in the architecture |
| --- | --- |
| `gestor/gestor.php` | Request routing and final assembly of the response. |
| `gestor/bibliotecas/` | Functions shared across the system, such as `gestor.php`, `interface.php`, `banco.php` and `widgets.php`. |
| `gestor/modulos/` | Behavior, logic and resources specific to each module. |
| `gestor/controladores/` | Dedicated flows for the API, static file delivery and update routines. |
| `cli/` | Authoring, compilation and deployment commands run from the terminal. |

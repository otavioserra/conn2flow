---
title: "Resource system"
description: "How layouts, pages, components, templates and variables leave the files in resources/, reach the database and keep the edits made in the panel."
section: concepts
order: 30
sources:
  - gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php
  - gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php
  - gestor/resources/resources.map.php
  - gestor/resources/tables_config.json
  - cli/src/Commands/ResourcesSyncCommand.php
  - cli/src/Commands/CssRebuildCommand.php
  - gestor/controladores/agents/arquitetura/atualizacao-versoes-assets.php
  - gestor/bibliotecas/gestor.php
verified_at: 554efe72
---

# Resource system

In Conn2Flow, a **resource** is any database record that is born from files versioned in Git: layouts, pages, components, templates, text variables, AI prompts, scheduled tasks or menus.

This model solves a classic problem of web projects: you edit HTML, CSS and metadata comfortably in your code editor, with history in Git, while the production site reads everything quickly from the database, and editors can still adjust things in the panel without the next deployment wiping out their work.

> [!IMPORTANT]
> In production, the site is served **from the database**. Editing a file in `resources/` changes nothing live until the pipeline runs. Only with `DEVELOPMENT_ENV=true` does the runtime read HTML and CSS straight from the files (layouts, pages and components), and even then the metadata (path, layout, permission) still comes from the database.

## A resource's path to production

The way from the file you edit to the finished page in the browser goes through chained steps:

```
# 1. Authoring in the repository (what you edit)
resources/<language>/<type>/<id>/<id>.html (+ .css, .precompiled.css, .md)
resources/<language>/<type>.json          # metadata: name, path, layout, version, checksum
        │
        │  c2f resources:sync   (atualizacao-dados-recursos.php)
        ▼
# 2. Compiled data (ready to synchronize)
gestor/db/data/<Table>Data.json   +   gestor/db/data/schema-metadata.json
        │
        │  updater (atualizacoes-banco-de-dados.php), run at deployment
        ▼
# 3. Production database
tables paginas, layouts, componentes, templates, variaveis, …
        │
        │  c2f css:rebuild
        ▼
# 4. Derived CSS always in sync with the real HTML in the database
css_precompiled regenerated from the database HTML, with a provenance signature
```

To run the full system pipeline, use `c2f manager:update-all`. For a project, use `c2f project:update-all <id>`. Both finish by running `css:rebuild`.

## Where each resource lives

Resources are spread out according to their scope (global, a module or a declarative table):

| Origin | Folder | Supported types |
| --- | --- | --- |
| Core or project globals | `gestor/resources/<language>/` with the files listed in `resources.map.php` | `layouts`, `pages`, `components`, `templates`, `variables` |
| Modules | `gestor/modulos/<id>/resources/<language>/`, declared in the `resources.<language>` block of `<id>.json` | the same as above, plus `ai_prompts`, `ai_prompts_targets`, `ai_modes`, `widgets` (registry only, no files) and `forms` |
| Scheduled tasks | the `cron` key at the **root** of the module's `<id>.json` | one per `id`, no language (`cron.php` library) |
| Declarative tables | `tables_config.json` (core), `project_tables_config.json` (project) or the module's `tabela` block, with `sync_resources: true` | any table: `menus`, `publisher_pages`, `pages_index`… |

The available languages come from `resources.map.php` (`pt-br` and `en` in the core). A resource created in only one language simply does not exist in the other.

### Anatomy of a resource in practice

A page combines a content file (HTML/CSS) with a metadata entry in the JSON of its type:

```
gestor/resources/pt-br/pages.json
gestor/resources/pt-br/pages/404-pagina-nao-encontrada/404-pagina-nao-encontrada.html
```

The snippet below shows how that page is declared inside `pages.json`, setting its route, layout, public permission and automatic version control:

```json
{
    "name": "404 - Página Não Encontrada",
    "id": "404-pagina-nao-encontrada",
    "layout": "layout-pagina-sem-permissao",
    "path": "404/",
    "type": "page",
    "without_permission": true,
    "version": "1.4",
    "checksum": { "html": "ee70…", "css": "", "combined": "ee70…" }
}
```

The metadata uses English keys that the compiler maps automatically to the database columns:

- `name` → `nome`
- `layout` → `layout_id`
- `path` → `caminho`
- `type` → `tipo` (`page` → `pagina`, `system` → `sistema`)
- `module` → `modulo`
- `option` → `opcao`
- `root` → `raiz`
- `without_permission` → `sem_permissao`

The Portuguese forms are accepted too. If a page does not declare `path`, it gets `<id>/` automatically.

## Version and checksum

You do not have to manage versions by hand: the compiler does it so that only what changed is written again.

- **Do not edit `version` or `checksum` by hand.** In step 2 of `resources:sync`, the compiler recomputes each resource's checksum and, if something changed, bumps `version` and **rewrites the source JSON**. That is why it is normal to see `pages.json`, `layouts.json` and `<module>.json` modified in `git status` after running `resources:sync`: those files should be committed together.
- **Checksum format:** it uses **MD5** (`html`, `css`, `css_precompiled` and `combined`; prompts use the MD5 of the `.md`). The goal is not cryptographic security, only change detection.
- **Version format:** follows the `X.Y` pattern and only bumps `Y` (`1.27` → `1.28`). Values outside that pattern (such as `2.0.1` or `v2`) are **reset to `1.0`**.
- **Two versions in `*Data.json`:** `file_version` keeps the source file's version, while `versao` is an integer that goes up every time the checksum differs from the previous `*Data.json`.

## Uniqueness and orphans

To avoid silent collisions in the database, the compiler checks uniqueness rules per type. Duplicate records are rejected and written to `gestor/db/orphans/<Type>Data.json`, staying out of the deployment:

| Type | Uniqueness rule |
| --- | --- |
| Layouts, components | language + module + id |
| Pages | language + module + id **and** language + path (no slashes, lowercase), even across different modules |
| Templates | language + `target` + id |
| Variables | language + module + id + group (without a group, only one) |
| AI prompts, modes and targets, widgets | language + id |
| Cron tasks | id (they are also rejected if they have no callback or an invalid frequency) |

> [!WARNING]
> An orphan resource disappears from the deployment **without an error**: `resources:sync` finishes successfully. After adding resources, always check the final report or the `gestor/db/orphans/` folder. Two modules declaring a page on the same path is the most common case.

## The updater: what changes and what is protected at deployment

When deploying, the updater compares each `*Data.json` with its table and only processes the tables whose file changed since the last run. The per-table rules come from `schema-metadata.json` (generated from `tables_config.json`, from the modules' `tabela` block and from `project_tables_config.json`):

- **`strategy`:** how to locate the record: `natural_key` (matches on the `natural_key_columns`, such as `language, modulo, id`) or `pk`.
- **`insert_only`:** only inserts new records and never updates existing ones (used for `usuarios`). It applies to both strategies and keeps the seed from overwriting an installation administrator's login, email or password.
- **`preserve_on_user_modified`:** lists the fields protected when the record has `user_modified=1` (it was edited in the panel). In `paginas`, the protected fields are: `nome, layout_id, caminho, framework_css, sem_permissao, html, css, css_compiled`.
- **`deletar` and `forcar_atualizacao`:** explicit lists of records to remove or overwrite while ignoring the protections (and setting `user_modified` back to `0`).

### Preservation with an update mirror

When a deployment brings a new version of a protected field that the user edited in the panel, the system update **is not lost**: the new value is written to mirror columns (`html_updated`, `css_updated`; for variables, `value_updated`) and the record gets `system_updated=1`. No panel screen reads those columns today: the system version is kept for manual application or through `forcar_atualizacao`.

### Rules for projects and write integrity

- **System seeds in a project:** the tables seeded by the core's `tables_config.json` (modules, groups, operations, profiles, permissions, users and categories) are read, when a project is compiled, from **the project's own** seeds. If the project has no seed for a table, it is skipped (`DYNAMIC_SKIP_PROJETO_SEM_SEMENTE` in the log): the core data reaches the database through the core synchronization, not through the project's `db/data`.
- **A write failure stops the process:** if the compiler cannot write a `*Data.json` (for example, a locked file), it retries and, if the failure persists, exits with an error. Carrying on would leave the database outdated while the version and checksum had already moved forward in the source files.
- **Project isolation (`--project=<id>`):** records touched in a project deployment get `project=<id>`. A later **core** update does not overwrite project records (except unprotected fields of records edited by the user) and never replaces their `css_precompiled`.

### Direct updater options

When running `php gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php`, these flags are available: `--dry-run`, `--log-diff`, `--debug`, `--force-all`, `--tables=paginas,variaveis`, `--skip-migrate`, `--backup`, `--reverse` (exports the database back into `*Data.json`), `--orphans-mode=ignore|export|log`, `--hooks-only`, `--project=<id>` and `--env-dir=<domain>`.

## CSS: authored and derived

Each layout, page, component and template keeps four CSS columns in the database, separating what you wrote from what was generated automatically:

| Column | Role | Who writes it |
| --- | --- | --- |
| `css` | Authored: the hand-written CSS (`<id>.css`) | you |
| `css_precompiled` | Derived: the Tailwind compiled for that HTML (`<id>.precompiled.css`) | `resources:sync` (from the files) and `css:rebuild` (from the database) |
| `css_compiled` | Derived: the delta generated by the online editor | the visual editor |
| `css_source_hash` | Provenance signature: records which HTML, CSS, layout and Tailwind version the derived CSS came from | whoever generates the derived CSS |

In the final HTML sent to the browser, each layer goes into its own tagged `<style>` element (`data-c2f-css-role="authored"`, `data-tailwind-role="page-precompiled"`, `data-c2f-css-role="compiled"`), deduplicated by hash.

Whenever a deployment changes the authored or the derived CSS, the updater clears `css_source_hash`: the previous CSS keeps being served without breaking the page, but the resource is flagged as **stale** so that `c2f css:rebuild` recompiles it against the HTML actually in the database. That avoids the hybrid "new HTML with old CSS" state. See `c2f css:rebuild --help` for the `--project`, `--tipo`, `--id`, `--todos` and `--dry-run` options.

## Declarative tables (`sync_resources`)

You do not need to write a new compiler to version the records of your own table. Just declare it in the project's `project_tables_config.json` (or in a module's `tabela.config` block).

The example below turns the `menus` table into a synchronizable resource, mapping `.html` and `.css` files per record and serializing `fields_schema` as JSON:

```json
{
  "tabelas": {
    "menus": {
      "nome": "menus",
      "id": "id",
      "id_numerico": "id_menus",
      "config": {
        "scope": "global",
        "strategy": "natural_key",
        "natural_key_columns": ["language", "id"],
        "sync_resources": true,
        "metadata_file": "menus.json",
        "field_types": { "html": "file:html", "css": "file:css", "fields_schema": "json" }
      }
    }
  }
}
```

How each option works in practice:
- **`scope`**: use `global` (files in `gestor/resources/`) or `module` (files in `gestor/modulos/<module>/resources/`, with `"modulo": "<id>"`; the `modulo`/`module` column is filled automatically).
- **`metadata_file`**: name of the JSON with the list of records inside `<base>/<language>/<resources_dir or table>/`. If omitted, the records stay inline in `resources.<language>.<table>`.
- **`field_types`**: `json` serializes the value as JSON; `file:<ext>` reads and injects the content of `<id>/<id>.<ext>`.
- **`id`**: the column that identifies the record (it can have another name, such as `page_id`).
- Records get `language` and `status='A'` automatically when missing, and the compiler generates `<Table>Data.json` (in the example, `MenusData.json`).

When there is a `project_tables_config.json`, the compiler also writes `project-schema-metadata.json` at the root of the project's Gestor. That file goes with the deployment so that the server (which has no `resources/` folder) knows which tables belong to the project when answering `_api/project/recover` (the database *pull*).

**Data hooks:** if you need to post-process the generated data at the end of the build, create a `data-hooks.php` in `gestor/resources/`, in `gestor/db/` or in a module folder; the compiler includes it automatically.

## Details and pitfalls

- **`--force` on the CLI:** `c2f resources:sync --force` shows up in the help, but it is **not passed** to the compiler and has no effect. To use the script's own options (such as `--no-origin-update`), run `php gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php` directly.
- **Asset publishing:** when it finishes compiling, `resources:sync` publishes the assets to `public_html/dist/` (`assets:publish --opcional`); if `PUBLIC_PATH` is not set, it only prints a warning.
- **Automatic cache busting for static files:** JavaScript, CSS and images served by URL (outside `resources/`) get an automatic cache token. `resources:sync` computes the SHA-256 of each module's files, writes `asset_version` into `<module>.json` and does the same for `gestor/assets/` in `assets/asset-versions.json`. There is no need to bump the module version by hand: just commit the updated files.
- **Limits of development mode:** with `DEVELOPMENT_ENV=true`, the runtime reads layouts, pages and components from disk, but **not** templates, variables or declarative tables.

## See also

- [Request lifecycle](request-lifecycle.md): where the database HTML becomes a page.
- [gestor.php library](../reference/libraries/gestor.md): `gestor_componente()`, `gestor_layout()`, `gestor_pagina_recursos_incluir()`.
- The `c2f-resources-system`, `c2f-project-pipeline-and-tasks` and `c2f-html-css-pages-and-components` skills.

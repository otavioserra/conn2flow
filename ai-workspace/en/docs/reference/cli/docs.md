---
title: "CLI: Documentation"
description: "c2f docs commands, arguments and options declared in source code."
section: reference
order: 80
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/DocsAuditCommand.php
  - cli/src/Commands/DocsBuildCommand.php
  - cli/src/Commands/DocsExtractCommand.php
verified_at: 8a228ba4
---

# CLI: Documentation

The `docs:*` family has 3 commands registered in Application.php: one checks the documentation against the code, another regenerates the function blocks of library docs and the third turns the Markdown into a project's pages.

Run php cli/c2f.php <command> --help at the Core root to check the installed version. The console uses its own contracts; --help is handled before execute(). The syntax below comes from each command.

## `docs:audit`

Measures how far each document has drifted from the code. Use it before and after writing a doc, and whenever you change a file listed in `sources`. Source: `cli/src/Commands/DocsAuditCommand.php`.

```text
Usage: c2f docs:audit [--limit=N] [--json] [--strict] [--source=<dir>]

Audits ai-workspace/<lang>/docs/ (guides, concepts, reference, whats-new) and ranks items by
score (error = 10, warning = 3). Also lists libraries and modules without documentation and
counts legacy docs still waiting for migration.

  --limit=N   show only the N highest-scoring items (default 30; 0 = all)
  --json      print the full report as JSON
  --strict    exit 1 when any error-level issue exists
  --source    directory containing <lang>/docs (default: <core>/ai-workspace)
```

The report ends with the error and warning totals. Without `--strict` the exit code is always 0, even with errors; use `--strict` in automated checks. The items at the top are the ones that need attention most.

## `docs:build`

Generates a project's pages, publications, menu and `llms*.txt` from the Markdown. Use it when the docs changed and the site that publishes them needs the new version. Source: `cli/src/Commands/DocsBuildCommand.php`.

```text
Usage: c2f docs:build --project=<id> [--dry-run] [--source=<dir>]

Reads the docs configuration (key 'docs' of <project gestor>/modulos/documentation/documentation.json,
or <project gestor>/docs.config.json) and ai-workspace/<lang>/docs/ (guides, concepts, reference,
whats-new) and writes, per language, resources/<lang>/{pages,publisher_pages,menus}/ plus pages.json,
publisher-pages.json and menus.json (merged by id: only ids 'docs' and 'docs-*' are managed), and
assets/docs/llms*.txt. With sdd.enabled in the configuration, also publishes the filtered Core
engineering memory (memory/, MDD; pt-br only) under /docs/mdd/ (sdd.slug changes it). With the section
off, existing 'docs-sdd*' pages, entries and the MDD menu group are kept untouched (never removed by the
build). sdd.keep_menu: false (default true) leaves the MDD group out of the docs-sidebar menu, with the
section on or off, and keeps the 'docs-sdd*' pages. The root index.md may bind reader profiles to its ###
headings (profile_business, profile_agencies, profile_developers: <anchor>) to enable the profile selector. With 'module' set, pages belong to that module, templates
are read from its resources first and modulos/<module>/documentation.status.json records the build.
Broken docs links or invalid frontmatter abort the build.

Next step (local only): php cli/c2f.php project:update-all <id>
```

The first output line summarizes the plan: pages, publications, landing pages, how many files change and how many folders will be removed. With `--dry-run` it lists each file (`~`) and each folder (`-`) without writing anything; run it that way before the real build to see whether any removal shows up. Running again without changing the Markdown ends with "Docs already up to date.". A broken link or invalid frontmatter stops the build before anything is written. The build only writes to the project's `resources/`: reaching the site database still takes the project pipeline.

## `docs:extract`

Rewrites the function block of library docs from `gestor/bibliotecas/*.php`. Use it after creating, renaming or changing the signature of a function. Source: `cli/src/Commands/DocsExtractCommand.php`.

```text
Usage: c2f docs:extract <library>|--all [--check] [--create] [--source=<dir>]

Rewrites the <!-- c2f:extract:start --> block of reference/libraries/<library>.md in every language.

  --all      every library that already has a doc (with --create: every library)
  --check    do not write; exit 1 if any block is missing or stale
  --create   scaffold missing docs (pt-br and en) with frontmatter and the block
```

Only the part between the markers is rewritten; the doc text outside it stays intact. `--check` is the variant for automated checks.

## Documentation flow

`docs:audit --json` reports language pairs, frontmatter, sources, links and coverage; `--strict` exits with code 1 on an error. `docs:extract --all --check` verifies library blocks without writing. `docs:build` generates configured project resources, which then need the project pipeline to reach the database. Read the [editorial contract](../../guides/documentation.md).

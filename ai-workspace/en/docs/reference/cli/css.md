---
title: "CLI: CSS"
description: "c2f css commands, arguments and options declared in source code."
section: reference
order: 50
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/CssAuditCommand.php
  - cli/src/Commands/CssRebuildCommand.php
verified_at: 7dce22e9
---

# CLI: CSS

The `css:*` family has 2 commands registered in Application.php. Both work on the derived CSS: the CSS Tailwind generates from the HTML of each page, layout, component or template. Since the runtime serves HTML and CSS from the database, that CSS has to follow the HTML stored there, including whatever was edited in the admin panel.

Run php cli/c2f.php <command> --help at the Core root to check the installed version. The console uses its own contracts; --help is handled before execute(). The syntax below comes from each command.

## `css:audit`

Shows where the derived CSS fell behind and which HTML classes have no delivered rule. Use it when a page shows up unstyled, after a deploy or before deciding to run `css:rebuild`. It changes nothing. Source: `cli/src/Commands/CssAuditCommand.php`.

```text
Usage: c2f css:audit [--project=ID] [--gestor=PATH] [--limite=N] [--json]

Reports, per resource table, how many records have derived CSS that no longer matches
the stored authorship (stale) and how many CSS classes the HTML uses without any rule
being delivered. Only resources with framework_css=tailwindcss are considered.

Options:
  --project=ID  Resolve the gestor path from environment.json (devProjects).
  --gestor=PATH Audit this gestor path directly (skips project resolution).
  --limite=N    How many worst cases to list (default 10).
  --json        Emit the raw report as JSON.
  --simular-remoto  Print the SSH command without executing it.
```

The report shows, per table, how many records are stale and how many classes have no rule, followed by the worst cases (10 by default, adjustable with `--limite`). With `--json` it prints the raw report, for tools.

## `css:rebuild`

Recompiles the derived CSS from the HTML stored in the database. Use it after editing HTML directly in the database or in the admin panel, or when `css:audit` points to stale records. The `manager:update-all` and `project:update-all` pipelines already run this command at the end. Source: `cli/src/Commands/CssRebuildCommand.php`.

```text
Usage: c2f css:rebuild [--project=ID] [--gestor=PATH] [--tipo=T] [--id=ID]
                       [--limite=N] [--todos] [--dry-run]

Compiles Tailwind against the HTML that the runtime actually serves (the database),
writes css_precompiled and stamps css_source_hash. Without --todos, only stale
resources are rebuilt. Requires the Tailwind CLI (local or available in PATH).

Options:
  --project=ID  Resolve the gestor path from environment.json (devProjects).
                (alias: --target=ID).
  --gestor=PATH Use this gestor path directly.
  --env=PATH    Use the named .env with --gestor.
  --tipo=T      Restrict to one table (paginas, layouts, componentes, templates).
  --id=ID       Restrict to a single resource id.
  --limite=N    Stop after N recompilations.
  --todos       Rebuild every resource, not only the stale ones.
  --dry-run     Compile and report, writing nothing.
  --confirmar-remoto  Required unless the project is local=true (JSON boolean) in environment.json,
                      and to dispatch the rebuild inside a deploy_mode="ssh" VM. Refused
                      without --project=ID, and together with --gestor.
  --simular-remoto    Print the SSH command line for the VM without executing it.
```

Without `--todos`, only stale resources are recompiled, so running it again without changing the HTML recompiles nothing. Use `--dry-run` to see what would be recompiled without writing. The command needs the Tailwind CLI installed. For a project that is not `local: true` (boolean), or to run inside a `deploy_mode="ssh"` VM, `--confirmar-remoto` is required; `--simular-remoto` shows the SSH line without running it.

## Derived CSS

`css:audit` measures resources whose derived CSS is out of sync with source; `css:rebuild` recompiles from database HTML. Both accept project selection through options shown in help. A final `project:update-all` success message does not replace this audit.

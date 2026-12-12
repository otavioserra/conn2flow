---
title: "CSS and Tailwind"
description: "How Conn2Flow separates authored CSS from derived CSS, controls the order of layers at runtime and compiles styles for Dashboard widgets."
section: concepts
order: 90
sources:
  - gestor/bibliotecas/gestor.php
  - gestor/gestor.php
  - gestor/controladores/agents/arquitetura/tailwind-recursos.php
  - gestor/modulos/dashboard/dashboard.js
  - gestor/modulos/dashboard/dashboard.php
verified_at: 914c7b10
---

# CSS and Tailwind

In Conn2Flow, a page's styling does not come from one giant file. Instead, every layout, page, component and template keeps the **CSS you write by hand** apart from the **CSS generated automatically by Tailwind and by the visual editor**.

That split keeps pages light (each resource loads only the CSS it actually uses) and stops an automatic build from overwriting your manual rules, or edits made in the visual editor from breaking what came from the repository.

## The three CSS layers and provenance tracking

Every visual resource (layout, page, component or template) works with three style sources and one control hash:

- **Authored CSS (`css`):** the rules written by hand in the resource file.
- **Precompiled CSS (`css_precompiled`):** derived CSS generated from the Tailwind classes present in that resource's HTML.
- **Editor CSS (`css_compiled`):** derived CSS generated as a delta by the visual editor when someone edits the page online.
- **Provenance (`css_source_hash`):** records exactly which state the build came from.

The [resources](resources.md) pipeline carries authored CSS into the database; then the `css:rebuild` command recompiles the derived layers against the HTML actually stored in the database.

## How the runtime assembles and orders styles

When the page is delivered to the browser, two functions coordinate the assembly without duplicating rules:

- `gestor_css_incluir()` inserts each stylesheet tagged with its role (`authored`, `compiled` and `data-tailwind-role` roles) and avoids repetition by comparing hashes.
- `gestor_pagina_css()` gathers the styles in a predictable order: **default CSS → project → precompiled → editor → authored**.

### Watch out for dependencies chosen at runtime

Because Tailwind resources have their own precompiled CSS, **the standalone global stylesheet does not replace the page CSS**. On top of that, the visual editor accumulates the *baseline* of inserted sections so that the saved delta matches exactly what visitors will see.

What most often surprises newcomers are **dynamic dependencies**: when a page only decides at runtime which resource it will use (for example, a template picked by `target`), the compiler cannot guess those classes on its own. In those cases, declare the dependency in `tailwind_dependencies` so its classes enter the build.

> [!IMPORTANT]
> A page may look right in the editor and lose classes once published if its dynamic dependency does not enter the build. Inspect the final HTML and run `css:audit` whenever there is a mismatch.

## Builds for Dashboard widgets

Dashboard widgets run inside an isolated `iframe` and need extra care with stylesheet order so that responsive classes are not overridden:

- **Order inside the iframe:** precompiled partial stylesheets come **before** the in-browser compiler, whose full stylesheet goes last in the *utilities*. If a partial stylesheet came later, a plain utility could override a responsive rule.
- **Tokens and precedence:** the theme contract provides the design tokens to the isolated document, and authored CSS without a layer keeps its natural precedence.
- **Public presentations:** they do not include the template's partial stylesheet after the page. They keep only the authored CSS and the template's `<head>`, which prevents responsive slides from collapsing into a single column.

For details on the module, see [Dashboard](../reference/modules/dashboard.md).

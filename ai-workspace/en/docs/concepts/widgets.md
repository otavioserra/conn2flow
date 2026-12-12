---
title: "Widgets"
description: "How to drop dynamic module blocks into any page with widget markers, PHP callbacks and AJAX support."
section: concepts
order: 50
sources:
  - gestor/bibliotecas/widgets.php
  - gestor/gestor.php
verified_at: ad58064f
---

# Widgets

Not everything on a page is static text. Often you want to slot a dynamic block, such as a listing, a form or a component computed by a module, into an ordinary page, without turning the whole page into a PHP controller. That is exactly what **widgets** do in Conn2Flow.

You place a special marker in the page's HTML saying which module and function should produce that piece. When the page is assembled, the Gestor runs the module function and replaces the marker with the computed HTML.

## How to declare a widget in HTML

There are two ways to write a widget marker.

### Current format (block, with a visual template)

Use this format when you want to provide an inner HTML snippet as the widget's visual base. Everything between the opening (`<`) and closing (`>`) markers is handed to the callback in the `html` parameter:

```html
<!-- widgets#MODULO->FUNCAO(JSON) < -->
  <!-- Optional HTML passed to the callback as "html" to serve as a visual template -->
<!-- … > -->
```

### Inline format (compatibility)

When there is no inner visual template, the inline format is still accepted:

```html
@[[widgets#MODULO->FUNCAO(JSON)]]@
```

If the JSON in the parentheses is invalid, the system does not break the page: it simply turns the parameters into an empty array.

## How the Gestor finds and runs the callback

While the page is being assembled, `gestor_pagina_widgets()` scans the HTML for markers and calls `widgets_get()`. Resolution works like this:

1. It looks for the file `gestor/modulos/<module>/<module>.widget.php`.
2. It converts hyphens in the module name into underscores (`my-module` → `my_module`).
3. It first tries to call the prefixed function `<module>_<function>`.
4. If that does not exist, it tries the function name without a prefix (`<function>`).
5. In widget AJAX requests, it follows the same order looking for functions with the `_ajax` suffix.

## Limits and important behaviors

Knowing the limits of this mechanism saves hours of debugging when a widget does not render:

- **Always use the modular identifier (`MODULO->FUNCAO`):** the compatibility path for a plain name returns an empty string; there is no automatic lookup of a widget record in the database.
- **An empty return leaves the marker intact:** if the callback returns an empty string, the original marker stays on the page, because the replacement only happens when there is returned content.
- **Only modules in the `modulos/` directory:** plugin widgets are not found through this path, which points exclusively to `gestor/modulos/`.

## Behavior in the Live Editor vs. for visitors

How the markers show up in the final HTML depends on who is viewing the page:

- **In the Live Editor:** the opening and closing markers stay around the rendered HTML to mark where each widget starts and ends.
- **For visitors:** when a replacement happens, the markers are removed to deliver clean HTML.

## See also

- [widgets library](../reference/libraries/widgets.md): the full signature of the functions and the parameters the callback receives.

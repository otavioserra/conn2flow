---
title: "Multilingual system"
description: "How Conn2Flow detects the language from the URL or a cookie, isolates pages and resources per language, and what to keep in mind when running a site in more than one language."
section: concepts
order: 60
sources:
  - gestor/config.php
  - gestor/gestor.php
  - gestor/bibliotecas/gestor.php
  - gestor/bibliotecas/lang.php
verified_at: ad58064f
---

# Multilingual system

Publishing a site or panel in more than one language takes two things: knowing **which language the visitor expects to see**, and making sure every page, button label and component exists in that language without mixing content.

In Conn2Flow, multilingual support works through **explicit isolation**. Instead of translating text on the fly, the system keeps separate pages and resources for each configured language and picks the right set at the very start of the request.

## How the active language is chosen

The list of languages an installation accepts is set in the `LANGUAGES` variable of `.env`. When a request arrives:

1. **URL prefix:** `gestor_config()` checks whether the path starts with a valid language code (such as `/en/...`). If it does, it strips that prefix from the internal route path and automatically includes it in the root URLs the system generates.
2. **Language cookie:** if the URL has no prefix, a valid language cookie can set the request's active language.
3. **Page resolution:** the router only looks up pages in the database whose `language` field matches the active language. The list of languages available for a page (used, for instance, by language switchers) is built by looking up the matching pages in the other languages.

> [!WARNING]
> Adding a language prefix to the URL without creating the matching page and resources results in a missing page. The router does not translate existing HTML, nor does it fall back to another language automatically.

## Isolation of resources and variables

Each language lives in its own structure, both in the authoring files and in the database:

- **Authoring files:** kept apart under `resources/<language>/`.
- **Database:** each language produces independent records. A resource missing in one language does not trigger any automatic translation.
- **Interface texts:** system variables are always looked up with the active language. That is why any text shown on screens or in modules needs matching counterparts in the resources of every supported language.

To go deeper into how those files are compiled and where the active language is stored during the request, see [resources](resources.md) and [global variables](global-variables.md).

## About `gestor/bibliotecas/lang.php` and `__t()`

While exploring the core code you may come across the `gestor/bibliotecas/lang.php` library, which implements a separate JSON dictionary with the `__t()` function (returning the key itself when no translation exists).

Note that this mechanism **does not replace** the compiled `variables` resources; in fact, the default JSON file this library expects is not present in the current core. For any site or admin panel content, always use the per-language resources.

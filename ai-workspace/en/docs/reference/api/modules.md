---
title: "Module API"
description: "Authenticated dispatch to module API hooks."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/api-crud.php
verified_at: 7dce22e9
---

# Module API

Any `/_api/{module-id}/...` route that is not a built-in family (`auth`, `oauth`, `status`, `health`, `project`, `system`, `modulo-distribuido`) reaches `api_handle_modulo()`. This is how a module exposes its own API: either with an `api` hook written by the module, or by turning on the canonical CRUD in its manifest.

The id is normalized to lowercase letters, digits, hyphens and underscores. It requires a valid bearer token. A body that is not valid JSON returns 400. The handler merges query data and JSON body, with body values winning duplicate keys, and first calls the target module's `api` hook.

## Module `api` hook

A result with `erro` uses its supplied code or 500; success uses `dados`, `mensagem` and `code` when present. The general dispatcher does not enforce an HTTP method for each action; modules must validate their own contract. See [hooks](../../concepts/hooks.md).

## Canonical CRUD

When the module has no `api` hook, or the hook does not answer, the Core tries the canonical CRUD (`gestor/bibliotecas/api-crud.php`). It only serves modules that enable the `api.crud` section in their own `<module>.json`: having a table is not enough, only the columns listed in `campos` go in and only those in `leitura` come out. If neither the hook nor the CRUD answers, the response is 404.

| Method and route | What it does |
|---|---|
| `GET /_api/{module}/` | Paginated list (`page`, `per_page` from 1 to 100, default 20, `sort`, `order`, `search`, `status`) |
| `GET /_api/{module}/{id}` | Reads one record by alphanumeric or numeric id |
| `POST /_api/{module}/` | Creates |
| `PUT /_api/{module}/{id}` | Full update (required fields enforced) |
| `PATCH /_api/{module}/{id}` | Updates only what was sent |
| `DELETE /_api/{module}/{id}` | Deletes (logical, `status` D, or permanent, as set in the manifest) |
| `POST /_api/{module}/{id}/status` | Toggles between active and inactive |
| `POST /_api/{module}/{id}/clone` | Clones the record |

Each call checks the token scope (`read` is enough for `GET`; the other methods need `write`), the profile's access to the module and the operation permission, as in the admin panel; if any is missing the response is 403. A method the module does not offer answers 405.

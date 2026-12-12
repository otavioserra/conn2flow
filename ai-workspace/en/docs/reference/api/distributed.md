---
title: "Distributed module API"
description: "HMAC channel between central and distributed installations."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/controladores/api/api-module-central.php
  - gestor/controladores/api/api-module-distributed.php
  - gestor/bibliotecas/modulo-distribuido.php
verified_at: 7dce22e9
---

# Distributed module API

A distributed module has its panel on a central installation and runs on the customer's site. This route is the channel between the two installations: the central asks the customer's site for operations, and the customer's site asks the central for session renewal, permission and account state. You do not call these routes by hand; the [distributed module library](../libraries/modulo-distribuido.md) uses them and signs every message.

The router accepts `/_api/modulo-distribuido/{slug}/{action}` and `/_api/v1/modulo-distribuido/{slug}/{action}`. There is no bearer OAuth: each handler checks the body's HMAC signature in the `X-C2F-Signature` header, with the channel secret (or the registered installation's, identified by `app_id`), and, when a session is open, the `X-C2F-Session` header. A gzip-compressed body is accepted up to 8 MB uncompressed; the signature covers the uncompressed JSON.

| Side | Actions |
|---|---|
| Central | `estado`, `exchange`, `iframe-ticket`, `portal-ticket`, `refresh`, `permissao` |
| Customer site | `ping`, `db`, `rotina` |
| Both | `abrir` and `confirmar` (session opening): they go to the central when the installation has no `app-id` configured and to the customer's site when it has one |

`db` runs the operation packaged by the central against the customer's local database; `rotina` runs a local routine of the module. An invalid signature returns 401; an unknown, disabled or module-less installation, 403; an action the side does not serve, 404. Do not send credentials or ad hoc SQL through this channel.

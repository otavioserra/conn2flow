---
title: "AI and administrative security"
description: "The difference between filtering what the AI editor shows and authorizing writes on the server, plus the known findings of the core security review."
section: concepts
order: 120
sources:
  - gestor/bibliotecas/ia.php
  - gestor/bibliotecas/interface.php
  - gestor/bibliotecas/seguranca.php
  - gestor/controladores/api/api-module-distributed.php
verified_at: 0ccf7099
---

# AI and administrative security

In installations with many users or different access profiles, a common trap is to confuse **hiding an item on screen** with **blocking access on the server**. Understanding that boundary is essential when you configure AI features and admin panels in Conn2Flow.

## AI editor: visibility is not authorization

The AI editor loads models and prompts through the `ia.php` library. Filter hooks such as `ia.models.available` and `ia.prompts.load.where` let you restrict which models and prompts appear in the interface for a given user.

However, **those filters only control the listing**. They are not a write-authorization layer: the routes that edit and delete prompts apply their own query filters and must be assessed separately in multi-user projects.

## Known findings of the core security review

A security review of the core recorded **eleven findings** that are still proposed for correction. When you plan the security of an installation, especially in multi-user or internet-facing environments, take into account that they cover:

1. Querying and sorting in the admin listing.
2. State-changing actions exposed through `GET` requests.
3. Validation of column names in queries.
4. Escaping in shared functions.
5. Attempt limits on the second authentication factor.
6. Upload types that a browser can execute as active content.
7. Session binding and lifetime.
8. Email verification in social login.
9. Confidentiality of information in SMTP logs.
10. Ownership control when handling prompts.
11. Replay protection on the distributed modules channel.

Do not take the existence of a proposed fix as a guarantee that it has already been implemented.

> [!CAUTION]
> In multi-user installations, restrict who may edit prompts and review every admin endpoint exposed to lower-privilege profiles. Protect access to server logs and treat HTML/SVG files uploaded by users as active content.

## Where to find the technical reference

The concrete functions of these layers are documented in the [AI reference](../reference/libraries/ia.md), [interface](../reference/libraries/interface.md) and [security](../reference/libraries/seguranca.md). The status of each fix is tracked in the project's security work, not on this public page.

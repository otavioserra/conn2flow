---
title: "Gateway endpoints"
description: "Payment webhooks and returns in the separate gateway controller."
section: reference
sources:
  - gestor/controladores/plataforma-gateways/plataforma-gateways.php
verified_at: 7dce22e9
---

# Gateway endpoints

`/_gateways/` is the controller that receives payment provider notifications (webhooks) and returns. It is separate from `/_api/` because the caller is the gateway, not a client with a token. Use these URLs when configuring the webhook in the gateway's dashboard and the return URLs of a checkout.

Accepted route formats:
- legacy: `/_gateways/{gateway}/{endpoint}`;
- module: `/_gateways/{module-id}/{gateway}/{endpoint}`, which hands the event to the module hook;
- direct: `/_gateways/{module-id}/{endpoint}`, which calls the module's `plataforma_gateways` hook (missing, inactive or hook-less module: 404).

A bare `GET /_gateways/` returns the service description and the route formats.

| Gateway | Implemented endpoints |
|---|---|
| PayPal | `webhook`, `return`, `cancel` |
| Stripe | `webhook` |
| Other gateways with a registered driver (such as Mercado Pago) | `webhook`, `return`, `cancel`, `pending` |
| PagBank/PagSeguro | returns 404; handler not implemented yet |

Webhooks accept POST only (other methods: 405). In module form, the controller passes payload and headers to the module hook, which must validate the signature with the correct gateway secret. In legacy form, the controller uses gateway libraries to validate. Returns redirect the browser after processing the hook. The controller keeps a per-IP request limit stored in files; going over it answers 429.

> [!WARNING]
> Validate signatures in module flows before any financial effect. IP validation reads `X-Forwarded-For`; configure trusted proxies carefully.

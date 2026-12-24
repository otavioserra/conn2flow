---
title: "OAuth2 API"
description: "HTTP access token renewal endpoint."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/oauth2.php
  - gestor/bibliotecas/oauth-canais.php
verified_at: 8304c48c6
---

# OAuth2 API

The `/_api/oauth/` family handles renewal of old OAuth access tokens. An access token expires; instead of asking for a new login, the client trades the refresh token for a new pair. The app is what uses this route.

> [!IMPORTANT]
> New integrations and deploys use an **API key** (personal access token, PAT), which has no renewal. See the [replacement guide](../../guides/replace-oauth-with-pat.md). The old flow is discontinued: on this Core version the old token is refused on issue, renewal and use, and the `oauth-authenticate` pages answer 410, with no switch to reopen them. Renewal still exists for the app and the distributed module, each within its own contract.

## Renewing

`POST /_api/oauth/refresh` accepts JSON with `refresh_token`. Any other method answers 405; a missing field returns 400; an invalid, expired or refused token returns 401. On success, `data` contains `access_token`, `token_type`, `expires_in`, `refresh_token` and `scope`. Renewal calls `oauth2_renovar_token()`.

```bash
curl -s -X POST https://your-domain/_api/oauth/refresh \
  -H "Content-Type: application/json" \
  -d '{"refresh_token":"YOUR_REFRESH_TOKEN"}'
```

> [!IMPORTANT]
> Renewal deletes the refresh token that was used. Keep the `refresh_token` that comes in the response: the previous one no longer works, and a second attempt with it returns 401.

## Renewal per channel

The new pair is never worth more than the original. A scope sent in the request is ignored: what counts is the signed information inside the refresh token.

| Token origin | On this route | New pair |
| --- | --- | --- |
| App (`/_api/auth/login`) | accepted | stays `mobile` (read and write, no deploy) |
| Distributed module | **401**, and the refresh token is not consumed | the distributed module renews through its own route ([distributed](distributed.md)) |
| Old page and tokens without a channel mark | **refused** | none: use an API key |

Installations on an earlier Core keep renewing the old token as before. At the shutdown, the app asks for a new login.

## Closed shortcut (410)

Any `/_api/oauth/` path other than `refresh` answers **410** in JSON, with no redirect. The `oauth-authenticate` pages answer 410 as well.

## Scopes on the other routes

The scope is enforced before the handler (REQ-356): the router enforces `deploy` on `/_api/project/*` and `/_api/system/*` and `mcp:read` on [`/_api/mcp/`](mcp.md); on [module](modules.md) routes, `api_handle_modulo()` enforces `read` (GET and HEAD) or `write` (other methods). Handlers check again, and a top-level route without a declared scope is denied. A missing scope answers 403 with `api-crud-escopo-insuficiente` and `details.necessario`; a token in the URL answers 400. An OAuth token `scope` is mapped (the `mobile` app gets `read` + `write`), never trusted. See [authentication](auth.md) and [OAuth2](../libraries/oauth2.md).

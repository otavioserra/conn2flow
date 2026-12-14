---
title: "OAuth2 API"
description: "HTTP access token renewal endpoint."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/oauth2.php
verified_at: 7dce22e9
---

# OAuth2 API

The `/_api/oauth/` family handles access token renewal. An access token expires; instead of asking for a new login, the client trades the refresh token for a new pair. Use it when an API client (an app, an integration) gets 401 with a token that used to work.

`POST /_api/oauth/refresh` accepts JSON with `refresh_token`. Any other method answers 405; a missing field returns 400; an invalid or expired token returns 401. On success, `data` contains `access_token`, `token_type`, `expires_in`, `refresh_token` and `scope`. Renewal calls `oauth2_renovar_token()`.

```bash
curl -s -X POST https://your-domain/_api/oauth/refresh \
  -H "Content-Type: application/json" \
  -d '{"refresh_token":"YOUR_REFRESH_TOKEN"}'
```

> [!IMPORTANT]
> Renewal deletes the refresh token that was used. Keep the `refresh_token` that comes in the response: the previous one no longer works, and a second attempt with it returns 401.

`/_api/oauth/` without `refresh` redirects to `oauth-authenticate/`. The scope is enforced before the handler (REQ-356): the router enforces `deploy` on `/_api/project/*` and `/_api/system/*` and `mcp:read` on [`/_api/mcp/`](mcp.md); on [module](modules.md) routes, `api_handle_modulo()` enforces `read` (GET and HEAD) or `write` (other methods). Handlers check again, and a top-level route without a declared scope is denied. A missing scope answers 403 with `api-crud-escopo-insuficiente` and `details.necessario`; a token in the URL answers 400. An OAuth token `scope` is mapped (the `mobile` app gets `read` + `write`), never trusted. See [authentication](auth.md) and [OAuth2](../libraries/oauth2.md).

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

`/_api/oauth/` without `refresh` redirects to `oauth-authenticate/`. The `scope` field is issued, but `api_authenticate()` does not check it: each handler does. The [canonical module CRUD](modules.md) requires `read` (or `write`) for reading and `write` for writing; the other handlers follow profile permissions and their own contract. See [authentication](auth.md) and [OAuth2](../libraries/oauth2.md).

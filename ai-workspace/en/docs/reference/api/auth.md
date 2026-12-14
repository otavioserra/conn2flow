---
title: "Authentication API"
description: "Mobile login, logout, current user and available modules."
section: reference
sources:
  - gestor/controladores/api/api-auth.php
  - gestor/controladores/api/api.php
verified_at: b1a69317
---

# Authentication API

`api-auth.php` dispatches four `/_api/auth/` subroutes. `login` accepts POST JSON with `usuario` and `senha`. Missing credentials return 400, invalid ones 401, and attempt or session limits 429. On success it issues OAuth2 tokens and user/profile data. Attempt throttling stores a cache file under API logs.

`logout` requires POST and a bearer token. It revokes the current access token and accepts an optional `refresh_token` in the body. `me` (normally GET; the handler does not enforce the method) returns the current token's user and profile. `modules` (normally GET; the handler does not enforce the method) builds groups and modules allowed for that profile, using the handler's resolved language.

Send `Authorization: Bearer <token>` to authenticated routes. Invalid tokens or inactive users return 401. Responses use the [API envelope](index.md). The token scope is checked on every route (REQ-356): when it is missing, the answer is 403 with the `api-crud-escopo-insuficiente` message and the required scope in `details.necessario`. A token sent in the URL (`?access_token=`, `?token=`, a `c2f_pat_…` value) is rejected with 400, without validating or logging the value. See the [OAuth2 library](../libraries/oauth2.md).

## Example: sign in and use the token

This is the flow of an app talking to the panel: first it trades the login and password for a token, then it uses the token in the following calls. The `usuario` field accepts the username or the email:

```bash
curl -s -X POST https://your-domain/_api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"usuario": "admin@your-domain", "senha": "your-password"}'
```

On success, the response carries the access token, the refresh token and the user's data with the resolved profile. `token_type` is always `Bearer`; `expires_in` comes from the OAuth2 configuration:

```json
{
    "status": "success",
    "message": "Login realizado com sucesso",
    "timestamp": "2026-12-12T10:00:00-03:00",
    "data": {
        "token": "<access token>",
        "refresh_token": "<refresh token>",
        "expires_in": "<validity>",
        "token_type": "Bearer",
        "user": {
            "id": 1,
            "usuario": "admin",
            "nome": "Administrator",
            "email": "admin@your-domain",
            "perfil_id": "<profile id>",
            "perfil_nome": "<profile name>"
        }
    }
}
```

Keep the `token` and send it in the header of the next calls, as in this request for the current user:

```bash
curl -s https://your-domain/_api/auth/me -H "Authorization: Bearer <access token>"
```

Errors follow the error envelope: a login without `usuario` or `senha` answers 400 (`Usuário e senha são obrigatórios.`), wrong credentials or an inactive account answer 401 with the same message (`Usuário ou senha inválidos.`, so as not to reveal whether the account exists) and too many attempts answer 429. A method other than POST on `login` answers 405. Messages come from the code in Portuguese.

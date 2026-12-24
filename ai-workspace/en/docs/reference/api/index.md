---
title: "HTTP API"
description: "Core HTTP routes, authentication, response envelopes and endpoint families."
section: reference
sources:
  - gestor/controladores/api/api.php
verified_at: b1a69317
---

# HTTP API

The front controller sends `/_api/...` to `api_route_request()`. Public `status` and `health` return JSON; other authentication rules belong to each handler. `api_rate_limit_check()` runs before dispatch: it uses `api_rate_limits`, defaulting to 100 requests per 3600 seconds per route/subject. Exceeding it returns 429; an infrastructure failure in rate evaluation returns 503.

`api_response_success()` returns JSON with `status: success`, `message`, `timestamp` (an ISO 8601 date) and, when there is data, `data`. `api_response_error()` returns `status: error`, `message`, `timestamp` and optional `details`. `api_get_request_body()` parses JSON and returns 400 for invalid JSON. CORS reads `api.cors-origins` from configuration; OPTIONS preflight is handled before dispatch.

| Family | Route | Contract |
|---|---|---|
| Authentication | [auth](auth.md) | Mobile login, logout, profile and modules |
| OAuth | [oauth](oauth.md) | Access token renewal |
| Projects | [project](project.md) | Upload and recovery |
| System | [system](system.md) | Session based update |
| Modules | [modules](modules.md) | Module hooks |
| MCP server | [mcp](mcp.md) | Tools for AI assistants (JSON-RPC) |
| Distributed channel | [distributed](distributed.md) | Actions between installations |
| Gateways | [gateways](gateways.md) | Separate `/_gateways/` controller |

## Example: check that the API answers

The simplest way to see the envelope in practice is the public `status` route, which needs no token. Use it to confirm that the front controller forwards `/_api/` and that PHP answers (for example, after installing or after changing the web server). Replace `your-domain` with the site's domain and add the subfolder if the site runs in one:

```bash
curl -s https://your-domain/_api/status
```

The expected response is HTTP 200 with the success envelope. The `timestamp` changes on every call:

```json
{
    "status": "success",
    "message": "OK",
    "timestamp": "2026-12-12T10:00:00-03:00",
    "data": {
        "status": "API operacional",
        "version": "1.0.0"
    }
}
```

If the same call returns HTML instead of JSON, the request did not reach the API controller: check the web server's *rewrite*. A call to `/_api/` without a route answers **400** with `"status": "error"` and `"message": "Endpoint não especificado"`; too many calls answer **429**, because the rate limit applies to the public routes too. Messages come from the code in Portuguese.

## OAuth

`/_api/oauth/` without `refresh` answers **410** in JSON, with no redirect. To integrate, use an [API key](../../guides/replace-oauth-with-pat.md) in `Authorization: Bearer`; renewal of the old token is described in [OAuth2 API](oauth.md). See the [OAuth2 library](../libraries/oauth2.md) for token storage.

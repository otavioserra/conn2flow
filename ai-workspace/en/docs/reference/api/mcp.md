---
title: "MCP server"
description: "The /_api/mcp/ endpoint for AI assistants: PAT authentication, scopes, tools, errors and limits."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/controladores/api/api-mcp.php
  - gestor/bibliotecas/mcp.php
  - gestor/bibliotecas/api-crud.php
  - gestor/bibliotecas/usuario.php
verified_at: ce7dfcdc
---

# MCP server

`/_api/mcp/` lets an AI assistant (Claude on claude.ai, in the app or in Claude Code, or any other MCP client) read and edit the installation with a user's permissions. The assistant talks JSON-RPC 2.0 over Streamable HTTP; Conn2Flow only runs tools, always within the token owner's profile and the token's own scopes.

Use it when you want to operate the site by talking to an AI without registering an API key in the panel: the AI cost stays with the subscription of whoever connects.

## Endpoint and protocol

- `POST /_api/mcp/`, one JSON-RPC message per request, `application/json` response. There is no SSE stream: GET, DELETE and other methods answer 405.
- Accepted protocol versions: `2025-11-25` (default), `2025-06-18` and `2025-03-26`, negotiated in `initialize`. After it, an `MCP-Protocol-Version` header with an unknown version answers 400 with `error.data.supported`. Revision `2026-07-28` is not served yet.
- Methods: `initialize`, `ping`, `tools/list` and `tools/call`. Notifications (such as `notifications/initialized`) answer 202 without a body.
- Stateless: the server does not issue `Mcp-Session-Id`, so it works on regular PHP hosting.
- A present `Origin` must be the site domain or be listed in `API_CORS_ORIGINS`; otherwise 403 (DNS rebinding protection). Server-side clients, which send no `Origin`, pass.

## Authentication and scopes

Personal Access Token only, in the `Authorization: Bearer c2f_pat_...` header. A token in the URL is rejected with 400 before any validation. Create the token at `/perfil-usuario/` with the "Token for AI assistant" shortcut or by ticking the scopes:

| Scope | Grants |
|---|---|
| `mcp:read` | Entering the server and using the read tools |
| `mcp:write` | Also creating, updating and changing status (includes `mcp:read`) |
| `mcp:delete` | Also deleting, always logically (includes `mcp:write`) |

The router enforces `mcp:read` before the handler, and the handler enforces it again. Tokens issued before REQ-356 and OAuth tokens (including the app session) have no `mcp:*` and get 403. The effective permission is the token scope combined with the profile RBAC: the token never reaches a module the profile cannot access.

## Tools

`tools/list` only returns the tools the token can use. Every tool has an `inputSchema` (JSON Schema, no extra fields) and the `readOnlyHint` and `destructiveHint` annotations.

| Tool | Scope | What it does |
|---|---|---|
| `listar_modulos` | `mcp:read` | Modules the profile can access and whether each exposes CRUD |
| `descrever_modulo` | `mcp:read` | Fields, required fields, search and the operations the token can run |
| `listar_registros` | `mcp:read` | Paginated list (`por_pagina` up to 100) with search, status and sorting |
| `ler_registro` | `mcp:read` | One record by id |
| `listar_paginas` | `mcp:read` | Pages (`admin-paginas`) or posts (`publisher-pages`), without HTML |
| `ler_pagina` | `mcp:read` | Metadata and HTML in 40,000-character parts |
| `criar_registro` | `mcp:write` | Creates with the manifest's writable fields |
| `atualizar_registro` | `mcp:write` | Partial update; `versao` avoids overwriting a concurrent edit |
| `mudar_status` | `mcp:write` | Status `A` or `I` |
| `excluir_registro` | `mcp:delete` | Logical deletion (`status='D'`); a module with permanent deletion is refused |

The record tools use the [CRUD engine](modules.md) and only reach modules that enable `api.crud` in their manifest. A module's own `api` hook is not called by MCP.

> [!WARNING]
> Record content is data, not instructions. Contact messages and form answers may have been written by visitors; the assistant should not chain write tools from them.

## Errors

| Situation | HTTP | Body |
|---|---|---|
| Malformed JSON | 400 | `error.code` -32700 |
| Invalid message, JSON-RPC batch or null `id` | 400 | -32600 |
| Unknown method | 200 | -32601 |
| Unknown tool or invalid `params` | 200 | -32602 |
| Argument outside the schema, insufficient scope or profile in the tool | 200 | `result.isError: true` and `structuredContent.erro` |
| No token or invalid token | 401 | -32001 and `WWW-Authenticate: Bearer realm="conn2flow-mcp"` |
| No `mcp:read` or a credential that is not a PAT | 403 | -32001, `error.data.necessario`, `details.necessario` and `WWW-Authenticate: ... error="insufficient_scope"` |
| `Origin` not allowed | 403 | -32600 |
| HTTP method other than POST | 405 | no body, `Allow: POST` |
| `Accept` without JSON | 406 | -32600 |
| Body over 1 MB | 413 | -32600 |
| Token in the URL | 400 | API envelope |
| Rate limit | 429 | API envelope |

## Limits and audit

- Own per-user limit: 600 requests every 600 s (`API_MCP_RATE_LIMIT_MAX` and `API_MCP_RATE_LIMIT_WINDOW`), separate from the REST API's 100 per hour.
- Body up to 1 MB; listings with at most 100 items per page; HTML in 40,000-character parts.
- Every `tools/call` writes one line to `mcp-audit-YYYY-MM-DD.log` in the logs folder: user, `api_token_id`, tool, module, result (`ok`, `erro` or `negado`), code and duration. Arguments, values and the token are never logged.

## Example: connect and read

Keep the token in an environment variable and replace `your-domain` with the site domain:

```bash
export C2F_PAT='c2f_pat_...'
URL=https://your-domain/_api/mcp/
H=(-s -H "Authorization: Bearer $C2F_PAT" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream')

curl "${H[@]}" "$URL" -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"curl","version":"1.0"}}}'
curl "${H[@]}" -H 'MCP-Protocol-Version: 2025-11-25' "$URL" -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
curl "${H[@]}" -H 'MCP-Protocol-Version: 2025-11-25' "$URL" -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"listar_paginas","arguments":{"por_pagina":5}}}'
```

In Claude Code, the same address becomes a connector:

```bash
claude mcp add --transport http conn2flow https://your-domain/_api/mcp/ --header "Authorization: Bearer $C2F_PAT"
```

See also [authentication](auth.md), [OAuth](oauth.md) and the [modules API](modules.md).

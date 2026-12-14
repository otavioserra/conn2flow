---
title: "API OAuth2"
description: "Renovação de tokens de acesso pelo endpoint HTTP."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/oauth2.php
verified_at: 7dce22e9
---

# API OAuth2

A família `/_api/oauth/` cuida da renovação dos tokens de acesso. Um access token vence; em vez de pedir login de novo, o cliente troca o refresh token por um par novo. Use quando um cliente da API (um app, uma integração) recebe 401 com um token que já funcionou.

`POST /_api/oauth/refresh` aceita JSON com `refresh_token`. Outro método responde 405; falta do campo retorna 400; token inválido ou expirado retorna 401. No sucesso, `data` contém `access_token`, `token_type`, `expires_in`, `refresh_token` e `scope`. O refresh usa `oauth2_renovar_token()`.

```bash
curl -s -X POST https://seu-dominio/_api/oauth/refresh \
  -H "Content-Type: application/json" \
  -d '{"refresh_token":"SEU_REFRESH_TOKEN"}'
```

> [!IMPORTANT]
> A renovação apaga o refresh token usado. Guarde o `refresh_token` que vem na resposta: o anterior não serve mais, e uma segunda tentativa com ele devolve 401.

A rota `/_api/oauth/` sem `refresh` redireciona para `oauth-authenticate/`. O escopo é cobrado antes do handler (REQ-356): o roteador cobra `deploy` em `/_api/project/*` e `/_api/system/*` e `mcp:read` em [`/_api/mcp/`](mcp.md); nas rotas de [módulos](modules.md), `api_handle_modulo()` cobra `read` (GET e HEAD) ou `write` (demais métodos). Os handlers repetem a checagem, e uma rota de topo sem escopo declarado é negada. Escopo ausente responde 403 com `api-crud-escopo-insuficiente` e `details.necessario`; token na URL responde 400. O `scope` de um token OAuth é mapeado (o app `mobile` vale `read` + `write`), nunca confiado. Veja [autenticação](auth.md) e [OAuth2](../libraries/oauth2.md).

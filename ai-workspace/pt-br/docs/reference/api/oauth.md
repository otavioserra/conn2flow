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

A rota `/_api/oauth/` sem `refresh` redireciona para `oauth-authenticate/`. O campo `scope` é emitido, mas `api_authenticate()` não confere escopo: quem confere é cada handler. O [CRUD canônico de módulos](modules.md) exige `read` (ou `write`) para leitura e `write` para escrita; os demais handlers seguem as permissões de perfil e o próprio contrato. Veja [autenticação](auth.md) e [OAuth2](../libraries/oauth2.md).

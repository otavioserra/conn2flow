---
title: "API OAuth2"
description: "Renovação de tokens de acesso pelo endpoint HTTP."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/oauth2.php
  - gestor/bibliotecas/oauth-canais.php
verified_at: 8304c48c6
---

# API OAuth2

A família `/_api/oauth/` cuida da renovação dos tokens de acesso do OAuth antigo. Um access token vence; em vez de pedir login de novo, o cliente troca o refresh token por um par novo. Quem usa essa rota é o app.

> [!IMPORTANT]
> Integrações e deploy novos usam **chave de API** (token pessoal, PAT), que não tem renovação. Veja o [guia de troca](../../guides/replace-oauth-with-pat.md). O fluxo antigo foi encerrado: nesta versão do Core o token antigo é recusado na emissão, na renovação e no uso, e as páginas `oauth-authenticate` respondem 410, sem chave para reabrir. A renovação continua existindo para o app e o módulo distribuído, cada um no próprio contrato.

## Renovar

`POST /_api/oauth/refresh` aceita JSON com `refresh_token`. Outro método responde 405; falta do campo retorna 400; token inválido, expirado ou recusado retorna 401. No sucesso, `data` contém `access_token`, `token_type`, `expires_in`, `refresh_token` e `scope`. O refresh usa `oauth2_renovar_token()`.

```bash
curl -s -X POST https://seu-dominio/_api/oauth/refresh \
  -H "Content-Type: application/json" \
  -d '{"refresh_token":"SEU_REFRESH_TOKEN"}'
```

> [!IMPORTANT]
> A renovação apaga o refresh token usado. Guarde o `refresh_token` que vem na resposta: o anterior não serve mais, e uma segunda tentativa com ele devolve 401.

## Renovação por canal

O par novo nunca vale mais que o original. O escopo pedido na requisição é ignorado: valem as informações assinadas no próprio refresh token.

| Origem do token | Nesta rota | Par novo |
| --- | --- | --- |
| App (`/_api/auth/login`) | aceito | continua `mobile` (lê e escreve, sem publicar) |
| Módulo distribuído | **401**, e o refresh token não é consumido | o distribuído renova pela rota própria dele ([distribuído](distributed.md)) |
| Página antiga e tokens sem marca de canal | **recusado** | nenhum: use uma chave de API |

Instalações com Core anterior continuam renovando o token antigo como antes. No encerramento, o app pede um novo login.

## Atalho encerrado (410)

Qualquer caminho de `/_api/oauth/` diferente de `refresh` responde **410** em JSON, sem redirecionamento. As páginas `oauth-authenticate` também respondem 410.

## Escopos nas demais rotas

O escopo é cobrado antes do handler (REQ-356): o roteador cobra `deploy` em `/_api/project/*` e `/_api/system/*` e `mcp:read` em [`/_api/mcp/`](mcp.md); nas rotas de [módulos](modules.md), `api_handle_modulo()` cobra `read` (GET e HEAD) ou `write` (demais métodos). Os handlers repetem a checagem, e uma rota de topo sem escopo declarado é negada. Escopo ausente responde 403 com `api-crud-escopo-insuficiente` e `details.necessario`; token na URL responde 400. O `scope` de um token OAuth é mapeado (o app `mobile` vale `read` + `write`), nunca confiado. Veja [autenticação](auth.md) e [OAuth2](../libraries/oauth2.md).

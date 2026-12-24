---
title: "API HTTP"
description: "Rotas HTTP do Core, autenticação, respostas e famílias de endpoints."
section: reference
sources:
  - gestor/controladores/api/api.php
verified_at: b1a69317
---

# API HTTP

O front controller encaminha `/_api/...` a `api_route_request()`. As rotas públicas `status` e `health` respondem JSON; as demais regras dependem do handler. `api_rate_limit_check()` roda antes do despacho: usa a tabela `api_rate_limits`, com padrão de 100 requisições por 3600 segundos por rota/sujeito. Excesso devolve 429; falha ao avaliar o limite devolve 503.

`api_response_success()` devolve JSON com `status: success`, `message`, `timestamp` (data ISO 8601) e, quando há dados, `data`; `api_response_error()` usa `status: error`, `message`, `timestamp` e, quando informado, `details`. O controlador aceita JSON em `api_get_request_body()`; JSON inválido retorna 400. CORS lê `api.cors-origins` da configuração; preflight OPTIONS é tratado antes do despacho.

| Família | Rota | Contrato |
|---|---|---|
| Autenticação | [auth](auth.md) | Login móvel, logout, perfil e módulos |
| OAuth | [oauth](oauth.md) | Renovação de access token |
| Projetos | [project](project.md) | Upload e recuperação |
| Sistema | [system](system.md) | Atualização por sessão |
| Módulos | [modules](modules.md) | Hooks de módulos |
| Servidor MCP | [mcp](mcp.md) | Ferramentas para assistentes de IA (JSON-RPC) |
| Canal distribuído | [distributed](distributed.md) | Ações entre instalações |
| Gateways | [gateways](gateways.md) | Controlador separado `/_gateways/` |

## Exemplo: conferir se a API responde

O jeito mais simples de ver o envelope na prática é a rota pública `status`, que não exige token. Use-a para confirmar que o front controller encaminha `/_api/` e que o PHP responde (por exemplo, depois de instalar ou de mexer no servidor web). Troque `seu-dominio` pelo domínio do site e acrescente a subpasta, se o site rodar em uma:

```bash
curl -s https://seu-dominio/_api/status
```

A resposta esperada é HTTP 200 com o envelope de sucesso. O `timestamp` muda a cada chamada:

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

Se a mesma chamada devolver HTML em vez de JSON, a requisição não chegou ao controlador da API: confira o *rewrite* do servidor web. Uma chamada a `/_api/` sem rota responde **400** com `"status": "error"` e `"message": "Endpoint não especificado"`; excesso de chamadas responde **429**, porque o limite de taxa vale também para as rotas públicas.

## OAuth

`/_api/oauth/` sem `refresh` responde **410** em JSON, sem redirecionamento. Para integrar, use uma [chave de API](../../guides/replace-oauth-with-pat.md) em `Authorization: Bearer`; a renovação do token antigo está em [API OAuth2](oauth.md). Consulte a [biblioteca OAuth2](../libraries/oauth2.md) para o armazenamento de tokens.

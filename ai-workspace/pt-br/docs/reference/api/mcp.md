---
title: "Servidor MCP"
description: "Endpoint /_api/mcp/ para assistentes de IA: autenticação por PAT, escopos, ferramentas, erros e limites."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/controladores/api/api-mcp.php
  - gestor/bibliotecas/mcp.php
  - gestor/bibliotecas/api-crud.php
  - gestor/bibliotecas/usuario.php
verified_at: ce7dfcdc
---

# Servidor MCP

O `/_api/mcp/` deixa um assistente de IA (o Claude no claude.ai, no aplicativo ou no Claude Code, ou outro cliente MCP) consultar e editar a instalação com as permissões de um usuário. O assistente conversa por JSON-RPC 2.0 sobre Streamable HTTP; o Conn2Flow só executa ferramentas, sempre dentro do perfil do dono do token e dos escopos do próprio token.

Use quando quiser operar o site conversando com uma IA, sem cadastrar chave de API no painel: o custo da IA fica com a assinatura de quem conecta.

## Endpoint e protocolo

- `POST /_api/mcp/`, uma mensagem JSON-RPC por requisição, resposta `application/json`. Não há fluxo SSE: GET, DELETE e os demais métodos respondem 405.
- Versões aceitas do protocolo: `2025-11-25` (padrão), `2025-06-18` e `2025-03-26`, negociadas no `initialize`. Depois dele, o cabeçalho `MCP-Protocol-Version` com versão desconhecida responde 400 com `error.data.supported`. A revisão `2026-07-28` ainda não é atendida.
- Métodos: `initialize`, `ping`, `tools/list` e `tools/call`. Notificações (como `notifications/initialized`) respondem 202 sem corpo.
- Sem estado: o servidor não emite `Mcp-Session-Id`, então funciona em hospedagem PHP comum.
- `Origin` presente precisa ser o domínio do site ou estar em `API_CORS_ORIGINS`; senão, 403 (proteção contra DNS rebinding). Clientes de servidor, que não mandam `Origin`, passam.

## Autenticação e escopos

Só Personal Access Token, no cabeçalho `Authorization: Bearer c2f_pat_...`. Token na URL é recusado com 400 antes de qualquer validação. Crie o token em `/perfil-usuario/` com o atalho "Token para assistente de IA" ou marcando os escopos:

| Escopo | Libera |
|---|---|
| `mcp:read` | Entrar no servidor e usar as ferramentas de leitura |
| `mcp:write` | Também criar, atualizar e mudar status (inclui `mcp:read`) |
| `mcp:delete` | Também excluir, sempre de forma lógica (inclui `mcp:write`) |

O roteador cobra `mcp:read` antes do handler, e o handler cobra de novo. Tokens emitidos antes da REQ-356 e tokens OAuth (inclusive a sessão do app) não têm `mcp:*` e recebem 403. A permissão efetiva é o escopo do token somado ao RBAC do perfil: o token nunca alcança módulo que o perfil não acessa.

## Ferramentas

`tools/list` só devolve as ferramentas que o token pode usar. Toda ferramenta traz `inputSchema` (JSON Schema, sem campos extras) e as anotações `readOnlyHint` e `destructiveHint`.

| Ferramenta | Escopo | O que faz |
|---|---|---|
| `listar_modulos` | `mcp:read` | Módulos que o perfil acessa e se cada um expõe CRUD |
| `descrever_modulo` | `mcp:read` | Campos, obrigatórios, busca e operações que o token pode executar |
| `listar_registros` | `mcp:read` | Lista paginada (`por_pagina` até 100) com busca, status e ordenação |
| `ler_registro` | `mcp:read` | Um registro pelo id |
| `listar_paginas` | `mcp:read` | Páginas (`admin-paginas`) ou publicações (`publisher-pages`), sem HTML |
| `ler_pagina` | `mcp:read` | Metadados e HTML em partes de 40 mil caracteres |
| `criar_registro` | `mcp:write` | Cria com os campos graváveis do manifesto |
| `atualizar_registro` | `mcp:write` | Atualização parcial; `versao` evita sobrescrever edição concorrente |
| `mudar_status` | `mcp:write` | Status `A` ou `I` |
| `excluir_registro` | `mcp:delete` | Exclusão lógica (`status='D'`); módulo com exclusão definitiva é recusado |

As ferramentas de registro usam o [motor de CRUD](modules.md) e só alcançam módulos que habilitam `api.crud` no manifesto. O hook `api` próprio de um módulo não é chamado pelo MCP.

> [!WARNING]
> O conteúdo dos registros é dado, não instrução. Mensagens de contato e respostas de formulário podem ter sido escritas por visitantes; o assistente não deve encadear ferramentas de escrita a partir delas.

## Erros

| Situação | HTTP | Corpo |
|---|---|---|
| JSON malformado | 400 | `error.code` -32700 |
| Mensagem inválida, lote JSON-RPC ou `id` nulo | 400 | -32600 |
| Método desconhecido | 200 | -32601 |
| Ferramenta desconhecida ou `params` inválido | 200 | -32602 |
| Argumento fora do esquema, escopo ou perfil insuficiente na ferramenta | 200 | `result.isError: true` e `structuredContent.erro` |
| Sem token ou token inválido | 401 | -32001 e `WWW-Authenticate: Bearer realm="conn2flow-mcp"` |
| Sem `mcp:read` ou credencial que não é PAT | 403 | -32001, `error.data.necessario`, `details.necessario` e `WWW-Authenticate: ... error="insufficient_scope"` |
| `Origin` não permitido | 403 | -32600 |
| Método HTTP diferente de POST | 405 | sem corpo, `Allow: POST` |
| `Accept` sem JSON | 406 | -32600 |
| Corpo acima de 1 MB | 413 | -32600 |
| Token na URL | 400 | envelope da API |
| Limite de requisições | 429 | envelope da API |

## Limites e auditoria

- Limite próprio por usuário: 600 requisições a cada 600 s (`API_MCP_RATE_LIMIT_MAX` e `API_MCP_RATE_LIMIT_WINDOW`), separado das 100 por hora da API REST.
- Corpo de até 1 MB; listagens com no máximo 100 itens por página; HTML em partes de 40 mil caracteres.
- Cada `tools/call` grava uma linha em `mcp-audit-AAAA-MM-DD.log`, na pasta de logs: usuário, `api_token_id`, ferramenta, módulo, resultado (`ok`, `erro` ou `negado`), código e duração. Argumentos, valores e o token nunca são registrados.

## Exemplo: conectar e ler

Guarde o token numa variável de ambiente e troque `seu-dominio` pelo domínio do site:

```bash
export C2F_PAT='c2f_pat_...'
URL=https://seu-dominio/_api/mcp/
H=(-s -H "Authorization: Bearer $C2F_PAT" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream')

curl "${H[@]}" "$URL" -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"curl","version":"1.0"}}}'
curl "${H[@]}" -H 'MCP-Protocol-Version: 2025-11-25' "$URL" -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
curl "${H[@]}" -H 'MCP-Protocol-Version: 2025-11-25' "$URL" -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"listar_paginas","arguments":{"por_pagina":5}}}'
```

No Claude Code, o mesmo endereço vira um conector:

```bash
claude mcp add --transport http conn2flow https://seu-dominio/_api/mcp/ --header "Authorization: Bearer $C2F_PAT"
```

Veja também [autenticação](auth.md), [OAuth](oauth.md) e a [API de módulos](modules.md).

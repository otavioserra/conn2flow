---
id: "BATCH-366"
title: "REQ-356 — Bloco 6 Core: Conexões de IA (BL-074 escopos de PAT, BL-070 catálogo de modelos, BL-073 servidor MCP)"
status: "pronto-para-homologacao-humana"
date: "2026-12-14"
author: "executor"
target_repo: "conn2flow"
req: "REQ-356"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
depends_on:
  - "REQ-354"
  - "REQ-355"
paired_with:
  - "conn2flow-site:REQ-246 (BATCH-234)"
summary_short: "Escopos versionados por token (BL-074), catálogo de modelos de IA no admin-ia (BL-070) e servidor MCP Streamable HTTP em /_api/mcp/ (BL-073); revisões com ressalvas, todas corrigidas; Vitest 977/977, PHPUnit LF 2755 testes sem falhas; teste real do MCP com PAT criado pela UI."
summary_medium: "Bloco 6 do Core na worktree conn2flow-req352, após REQ-355. Três frentes revisadas de forma independente (aprovadas com ressalvas, corrigidas). Pipeline nos dois Labs com as duas migrations aplicadas. Várias decisões humanas pendentes (separar AUTH_API_PAT_PROFILES, interruptor do MCP, OAuth de terceiros). Sem push, release ou produção."
---

# BATCH-366 — REQ-356 (Bloco 6 Core)

Projeto `conn2flow`, raiz original `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Worktree temporária
`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352`, branch `feat/req-352-ui3-conformidade-e-navegacao`, a mesma
dos lotes [BATCH-361](BATCH-361.md) a [BATCH-365](BATCH-365.md) (junctions de `vendor` e `node_modules` a remover só
após homologação). Requisição: `memory/human-requests/req-356.md` (na raiz original). Par no Site: REQ-246
([BATCH-234](../../../conn2flow-site-req242/memory/implementation/BATCH-234.md)). Topologia: orquestrador com
subagentes. Autonomia: autônomo monitorado. Destinos: somente Labs locais. Status: **pronto para homologação humana**.

## Live Todo

- [x] BL-074: escopos de PAT.
- [x] BL-070: catálogo de modelos de IA no `admin-ia`.
- [x] BL-073: servidor MCP `/_api/mcp/`.
- [x] Revisões independentes, correção e reverificação.
- [x] Vitest, PHPUnit LF, `assets:minify` e pipeline nos dois Labs.
- [x] Chromium 1280/390 e teste real do MCP com PAT da UI.
- [ ] Decisões humanas; revisão do Macro-Arquiteto e homologação humana.

## Entregas

- **BL-074 (escopos de PAT):** escopos versionados por token (`read`, `write`, `mcp:read`, `mcp:write`, `mcp:delete`,
  `deploy`); token legado equivale a `read+write+deploy`; token na URL responde 400; guarda central no roteador
  (`api_rotas_com_escopo` / `api_rota_cobrar_escopo`); `api_autorizar` normaliza módulo e operação; migration
  `20261214150000` (`escopos_versao`); `perfil-usuario` 1.7.7 com atalho "Token para assistente de IA".
- **BL-070 (catálogo de modelos):** tabela `servidores_ia_modelos` (migration `20261214120000`, `down` vazio por
  DEC-136); `admin-ia` 1.4.0 com 7 endpoints; `ia-provedores` 1.1.0 com host oficial obrigatório nos tipos oficiais
  (erro visível), SSRF no tipo compatível com resolução fixada, bloqueio de loopback, link-local, metadados e NAT64, sem
  proxy; padrões Gemini antigos preservados; no tipo compatível, desativar o padrão promove outro ou recusa.
- **BL-073 (servidor MCP):** `/_api/mcp/` Streamable HTTP sem estado (protocolos 2025-11-25, 2025-06-18 e 2025-03-26);
  10 ferramentas: 6 de leitura (`mcp:read`), 3 de escrita (`mcp:write`, pelo `api-crud`, canal `mcp`) e
  `excluir_registro` (`mcp:delete`, só exclusão lógica); Origin estranho 403, corpo acima de 1 MB 413, limite próprio
  600/600 s (`API_MCP_RATE_LIMIT_*`); auditoria `mcp-audit` sem argumentos nem token; documentação em
  `ai-workspace/*/docs/reference/api/mcp.md`.

## Commits (sem push)

| Hash | Conteúdo |
| --- | --- |
| `d4b5c440` | BL-070: catálogo de modelos de IA no `admin-ia` |
| `ce46ab03` | BL-074 (escopos de PAT) e BL-073 (servidor MCP) |

## Revisões independentes

- **BL-074:** aprovada com ressalvas; MÉDIO 1 e 3 corrigidos dentro da BL-073 (MÉDIO 2 segue como decisão humana).
- **BL-070:** 1ª revisão aprovada com correções bloqueantes; reverificação aprovada com ressalvas M-A, M-B e B1 a B3,
  todas corrigidas.
- **BL-073:** aprovada com ressalvas M1, M2, B2 a B7 e B9, todas corrigidas.

## Validação

| Verificação | Resultado |
| --- | --- |
| `assets:minify` | 79 coerentes, 0 falhas; allowlist `demo-wasm` renovada |
| Vitest completo | 977/977 |
| PHPUnit completo, clone LF em `ce46ab03` | 2755 testes, 30.458 asserções, 0 falhas (4 deprecations, 6 PHPUnit deprecations, 6 skipped), 4 min 54 s |
| `manager:update-all` Lab local | OK em 41,9 s |
| `manager:update-all` Lab distribuído | OK em 16,1 s, com as duas migrations aplicadas |
| Chromium 1280/390 | `/perfil-usuario/`, `/admin-ia/listar/`, `/admin-ia/editar/?id=1`: HTTP 200, 0 erros, overflowX 0 |

**Teste real do MCP** (`POST https://conn2flow.local/_api/mcp/`, PAT criado pela UI com `mcp:read`+`mcp:write`):
`initialize` 200 (`protocolVersion` 2025-11-25); `notifications/initialized` 202; `tools/list` 200 com 9 ferramentas
(sem `excluir_registro`); `listar_paginas` 200 (5 de 396); `listar_modulos` 200 (55); GET 405; `?access_token` 400; sem
`Authorization` 401 com `WWW-Authenticate`; Origin estranho 403; após revogar o token, 401. Auditoria gravada (2 linhas,
sem token). Capturas em `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow\temp\b6-core\`.

## Pendências humanas

Decisões:
- MÉDIO 2 da BL-074: separar `AUTH_API_PAT_PROFILES` de `AUTH_API_ALLOWED_PROFILES` (hoje quem emite PAT recebe oferta
  de deploy; MCP para não-admin exige isso).
- Validade "Sem expiração" é permitida para tokens `mcp:*`; não há opção de 7 dias.
- OAuth de terceiros ignora o `scope` declarado.
- Nível de `HTML_SANITIZE` da escrita por MCP.
- Padrões OpenAI (`gpt-4.1-mini`, `gpt-image-1`) e áudio vazio (M2 da BL-070); troca do padrão Gemini para 3.8-flash.

Dívidas e limitações conhecidas:
- Interruptor do MCP no painel e tela de auditoria não existem.
- A auditoria vai para `php-error.log` quando o Lab está em debug, e não para arquivo próprio.
- Hook `api` do módulo não é chamado pelo MCP (B1).
- Geração 2026-07-28 do MCP não implementada.
- `resource_metadata` OAuth ausente (conector claude.ai depende da fatia 2).
- Descrições dos parâmetros do `inputSchema` em pt-br literal.
- PAT do `orchestrator-provisioning` do site ainda legado.
- BL-070: B1, B3, B7 e B8 em aberto.
- `localhost`/Ollama bloqueado no tipo compatível; RFC1918 e CGNAT liberados.
- Servidores oficiais com proxy em `url_base` passam a dar erro (migrar para `openai-compativel`).
- Legado "Modelos globais" com textos fixos e `DELETE` pré-existente.

## Encerramento

Sem push, tag, release, beta ou produção. Revisão do Macro-Arquiteto e **homologação somente do humano**.

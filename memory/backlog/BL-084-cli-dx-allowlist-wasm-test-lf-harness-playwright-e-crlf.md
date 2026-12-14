---
id: "BL-084"
title: "DX do CLI & Ferramentas Oficiais de Qualidade: demo:allowlist-sync, c2f test:lf, Harness Playwright Versionado, Fix Falso ERROR DocumentRoot e Plano .gitattributes LF"
status: "READY"
date: "2026-12-14"
author: "architect"
target_repo: "conn2flow"
summary_short: "Elimina retrabalho operacional nos lotes criando comandos oficiais no CLI (demo:allowlist-sync e test:lf), versionando o harness Playwright com auth:cookie, corrigindo o falso 'ERROR DocumentRoot' no manager:update-all e preparando plano seguro de .gitattributes eol=lf."
---

# BL-084 — Ergonomia do CLI, Ferramentas Oficiais de Teste & Higiene CRLF

Origem: relatório operacional de execução do Bloco 1 (2026-12-14, itens #4, #5 e #6).

## Escopo Técnico (lado Core — atualização das skills correspondentes fica no `conn2flow-ai-workspace`)

1. **Comando oficial `c2f demo:allowlist-sync` (item #4):**
   - Substituir scripts avulsos por comando oficial do CLI que atualiza e valida `cli/demo-wasm.allowlist` de forma determinística.
2. **Comando oficial `c2f test:lf --core <ref> --site <ref>` (item #4):**
   - Encapsular a execução da suíte PHPUnit no clone Linux sem CRLF (`ssh lab`), padronizando setup, coleta de placar e limpeza.
3. **Harness Playwright versionado com `auth:cookie` (item #4):**
   - Versionar em `cli/scripts/` ou `tests/e2e/` um runner Playwright reutilizável já integrado ao `auth:cookie` (incluindo suporte a cookie `HttpOnly`/`Partitioned` do iframe distribuído, onde o chrome-devtools MCP não injeta), evitando recriar scripts em `temp/` a cada lote.
4. **Fix do falso `ERROR DocumentRoot` no `manager:update-all` (item #5):**
   - Corrigir a emissão enganosa de `ERROR DocumentRoot` durante execuções bem-sucedidas do `manager:update-all` (diferenciando aviso informativo de erro real).
5. **Plano controlado de `.gitattributes` com `eol=lf` (item #6 — decisão humana antes da normalização em massa):**
   - Propor `.gitattributes` canônico (`* text=auto eol=lf`, preservando `*.bat`/`*.ps1` em CRLF quando necessário) para eliminar ruído de `core.autocrlf=true` entre Windows e Linux sem sujar diffs de lotes normais (coordenar com `REQ-351` suspeita #4).

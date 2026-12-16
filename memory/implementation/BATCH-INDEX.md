# Batch Index

Este arquivo controla o estado dos batches do `conn2flow` no modelo SDD.

## Status usados aqui

- `complete`: batch fechado e validado
- `ready-for-intake`: próximo slice reservado, aguardando intake humano classificado
- `in-progress`: implementação em andamento
- `blocked`: depende de decisão, requisito ou validação adicional

## Batches

| Batch | Status | Escopo | Alvo de validação | Observações |
| --- | --- | --- | --- | --- |
| BATCH-375 | implemented-pending-homologation | REQ-365 · UI 3.0 polimento: dica acima das abas/indicador FLIP, `data-c2f-dica` + `aria-label` bilíngues (topbar, sidebar, componentes e ~20 módulos), busca sem resultado animada sem piscar, modal `Configurações do widget` contido sob a Editbar | [BATCH-375.md](BATCH-375.md) | Vitest 1235/1235; PHPUnit LF no `ssh lab` 2799, 0 falhas; revisão Opus (0 bloqueantes; 2 importantes corrigidos); Chromium 1280/390 normal+reduce nos 2 Labs com Editbar real (2 passadas). Branch `feat/req-365-…` em `8479faa1` enviada ao `origin`; sem push na `main`. Layout EN `user_modified` do Lab principal aplicado com autorização. |
| BATCH-372 | implemented-pending-homologation | REQ-362 · UI 3.0 fechamento: iframe distribuído sem faixa escura e com rolagem só no pai, Agendas no 1º clique, Empty State limpo e animado, indicador FLIP em todas as barras de abas, Lousa (rotação 18 px, sem setinha legada, redimensionar fluido) e consolidação REQ-358 → 360 → 361 → 362 na `main` + poda MDD | [BATCH-372.md](BATCH-372.md) | Vitest 1217/1217 na `main`; PHPUnit completo 2771, 0 falhas; revisão Opus (0 bloqueantes; 2 importantes corrigidos); Chromium 1280/390 normal+reduce nos 2 Labs a partir da `main`. `integ/*` descartadas, resíduo `req332` removido, 18 arquivados. Sem push na `main`. |
| BATCH-371 | homologated | REQ-361 · UI 3.0 Onda 2: overlay duplo do distribuído sincronizado (BL-089 + A2/A3/M5), Lousa Transformer com 8 alças, rotação, snap e teclado (BL-087), empty states SVG `window.c2fVazio` e grade de Modelos/prévia (BL-088 Core) | [BATCH-371.md](archive/original/BATCH-371.md) | Vitest 1147/1147 (REQ) e 1165/1165 (integração); revisão independente Opus sem bloqueantes; Chromium 1280/390 normal+reduce nos 2 Labs via `integ/req-358-361-lab`. Sem push. Aceite humano do passo da seta (I-3) pendente. |
| BATCH-370 | homologated | REQ-360 · UI 3.0 Motion Layer zero-dependência (tokens `--c2fc-*`, transições nativas em `<dialog>`/drawers/paleta/selects/toasts, indicador FLIP em abas/subnav, API `c2fControles.movimento` e métricas em `admin-cron`/`admin-comunicacao`) | [BATCH-370.md](archive/original/BATCH-370.md) | Homologado em 2026-12-15. Vitest 1078/1078; PHPUnit 2764 (1 falha ambiental pré-existente em `gestor/temp/`); Chromium 1280/390 normal+reduce nos 2 Labs via `integ/req-358-360-lab`. Branch `feat/req-360-ui3-motion-layer` enviada ao `origin`. Overlay duplo no Excluir de Produtos no distribuído + follow-ups A2/A3/M5 registrados em `BL-089`. |
| BATCH-368 | pronto-para-homologacao-humana | REQ-358 · polimento pós-homologação Estações 1–2: URL limpa sem `/distribuido/` sem colisão, 1 só giro no iframe distribuído, conexão `utf8mb4` + migration de `atualizacoes_choques`, filtro Idioma `data-c2f-select`, etapa de sequência sem pulo (par da Site REQ-254) | [BATCH-368.md](BATCH-368.md) | Vitest 1024/1024; PHPUnit LF 2766, 0 falhas; `manager:update-all` nos dois Labs com saída 0; Chromium 1280/390 nos dois Labs. Branch `feat/req-358-polimento-distribuido-e-ui3`, push sem merge/release/produção. |
| BATCH-367 | pronto-para-homologacao-humana | REQ-357 · Bloco A da consolidação: modais compartilhados em `<dialog>` UI 3.0, `sdd.keep_menu` no `docs:build`, `option-choice` no widget `forms` | [BATCH-367.md](BATCH-367.md) | Dois subagentes Opus com partições disjuntas. Vitest 1013/1013; PHPUnit LF 2763 testes, 0 falhas; pipeline nos dois Labs com saída 0; Chromium 18/18 com 0 `.ui.modal`. Mesma worktree/branch, push na feature branch, sem release/produção. |
| BATCH-366 | pronto-para-homologacao-humana | REQ-356 · Bloco 6 Core: escopos de PAT (BL-074), catálogo de modelos de IA no `admin-ia` (BL-070) e servidor MCP `/_api/mcp/` (BL-073); par da Site `REQ-246` | [BATCH-366.md](BATCH-366.md) | Três revisões com ressalvas, todas corrigidas. Vitest 977/977; PHPUnit LF 2755 testes, 0 falhas; pipeline nos dois Labs; Chromium 1280/390 sem erros; teste real do MCP com PAT da UI. Várias decisões humanas. Mesma worktree/branch, sem push/release/produção. |
| BATCH-365 | pronto-para-homologacao-humana | REQ-355 · Bloco 4 Core: banco em subprocesso e TLS estrito (4A), indexação/logo/APP_ENV no `admin-environment` (4B), EMAIL_SECURE, cron e POST truncado (4C) | [BATCH-365.md](BATCH-365.md) | Três revisões reprovaram na 1ª rodada e aprovaram após correção. Vitest 961/961; PHPUnit LF 2668 testes, 0 falhas; pipeline nos dois Labs com saída 0; Chromium a preencher. Várias pendências humanas. Mesma worktree/branch, sem push/release/produção. |
| BATCH-364 | pronto-para-homologacao-humana | REQ-354 · Bloco 1 Core: C-AUTH-004, C-TLS-001, RBAC `admin-comunicacao`, BL-059, iframe distribuído (BL-071 URL no pai, BL-067 reentrada, BL-058/062/063/069), par da Site `REQ-244` | [BATCH-364.md](BATCH-364.md) | Revisão Opus aprovou com ajustes (2 altos corrigidos). Vitest 949/949; PHPUnit LF 2547 testes, 0 falhas; pipeline nos dois Labs com saída 0; Chromium 1280/390 (BL-067 corrigido após falha). 5 decisões humanas pendentes. Mesma worktree/branch, sem push/release/produção. |
| BATCH-363 | implemented-pending-review | REQ-353 · auditoria de segurança (37 achados) e hardening do Core, par da Site `REQ-243` | [BATCH-363.md](BATCH-363.md) | 4 críticos e os altos de XSS/CSRF corrigidos; 3 mudanças amarelas com interruptor no `.env`; zona vermelha pendente. Vitest 926/926; PHPUnit 29 falhas conhecidas + 2 novas corrigidas (suíte completa não repetida). Worktree `conn2flow-req352`, sem push/release/produção. [Relatório](../reports/SECURITY-AUDIT-CORE-REQ353.md). |

### Histórico arquivado

Resumo de 1 linha por arquivo histórico; linhas completas nos arquivos.

| Arquivo | Conteúdo |
| --- | --- |
| [archive/BATCH-INDEX-historico-ate-BATCH-362.md](archive/BATCH-INDEX-historico-ate-BATCH-362.md) | BATCH-362 (linha completa), movido na poda do BATCH-375 |
| [archive/BATCH-INDEX-historico-ate-BATCH-361.md](archive/BATCH-INDEX-historico-ate-BATCH-361.md) | BATCH-354 a BATCH-361 (linhas completas) e o histórico anterior que estava neste índice até a poda do BATCH-372 |
| [archive/BATCH-INDEX-historico-ate-BATCH-352.md](archive/BATCH-INDEX-historico-ate-BATCH-352.md) | linhas completas até BATCH-352 (poda anterior) |

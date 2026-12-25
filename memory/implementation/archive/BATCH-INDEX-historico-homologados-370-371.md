# Batch Index — BATCH-370 e 371

Linhas movidas de [BATCH-INDEX.md](../BATCH-INDEX.md) em 2026-12-25, na abertura do BATCH-450. Os dois lotes estão homologados.

| Batch | Status | Escopo | Alvo de validação | Observações |
| --- | --- | --- | --- | --- |
| BATCH-371 | homologated | REQ-361 · UI 3.0 Onda 2: overlay duplo do distribuído sincronizado (BL-089 + A2/A3/M5), Lousa Transformer com 8 alças, rotação, snap e teclado (BL-087), empty states SVG `window.c2fVazio` e grade de Modelos/prévia (BL-088 Core) | [BATCH-371.md](original/BATCH-371.md) | Vitest 1147/1147 (REQ) e 1165/1165 (integração); revisão independente Opus sem bloqueantes; Chromium 1280/390 normal+reduce nos 2 Labs via `integ/req-358-361-lab`. Sem push. Aceite humano do passo da seta (I-3) pendente. |
| BATCH-370 | homologated | REQ-360 · UI 3.0 Motion Layer zero-dependência (tokens `--c2fc-*`, transições nativas em `<dialog>`/drawers/paleta/selects/toasts, indicador FLIP em abas/subnav, API `c2fControles.movimento` e métricas em `admin-cron`/`admin-comunicacao`) | [BATCH-370.md](original/BATCH-370.md) | Homologado em 2026-12-15. Vitest 1078/1078; PHPUnit 2764 (1 falha ambiental pré-existente em `gestor/temp/`); Chromium 1280/390 normal+reduce nos 2 Labs via `integ/req-358-360-lab`. Branch `feat/req-360-ui3-motion-layer` enviada ao `origin`. Overlay duplo no Excluir de Produtos no distribuído + follow-ups A2/A3/M5 registrados em `BL-089`. |

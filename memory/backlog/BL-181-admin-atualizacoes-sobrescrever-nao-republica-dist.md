---
id: "BL-181"
title: "admin-atualizacoes: Sobrescrever não republica dist"
status: "PROMOTED"
promoted_to: "REQ-442 (BATCH-452)"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
summary_short: "O Sobrescrever da aba Choques atualiza o arquivo em modulos/ e deixa o JS e o CSS publicados em dist/ defasados."
---

# BL-181 — `admin-atualizacoes`: "Sobrescrever" não republica `<instalacao>/public_html/dist/`

- **Tipo**: Bug / Updates / Assets
- **Status**: PROMOTED → [REQ-442](../human-requests/req-442.md) / [BATCH-452](../implementation/BATCH-452.md)
- **Severidade sugerida**: MÉDIA (arquivos estáticos defasados até o próximo deploy)
- **Origem**: registrado em 2026-11-23 como linha sem arquivo no índice do backlog, numerada por engano como BL-053 (número do item de Modo Demo)
- **Componentes**: `gestor/modulos/admin-atualizacoes/`, `gestor/bibliotecas/atualizacoes-choques.php`

## Contexto observado

1. Em `admin-atualizacoes`, o botão "Sobrescrever" da aba Choques atualiza o arquivo em `modulos/`.
2. A publicação em `<instalacao>/public_html/dist/` não é refeita.
3. O JS e o CSS estáticos servidos ficam defasados até o próximo deploy.

## Proposta

Ao resolver choques de arquivos estáticos (`*.js`, `*.css`) com "Sobrescrever", disparar a republicação de `<instalacao>/public_html/dist/`.

## Critérios de aceite

- Depois de "Sobrescrever" um `*.js` ou `*.css`, o arquivo publicado em `<instalacao>/public_html/dist/` reflete o conteúdo novo, sem novo deploy.
- Há teste que cobre a republicação.

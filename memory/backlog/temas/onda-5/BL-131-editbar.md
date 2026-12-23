---
id: "BL-131"
title: "Editbar — menus e painéis flutuantes no Escuro"
status: "PROMOTED"
date: "2026-12-23"
target_repo: "conn2flow"
author: "architect"
summary_short: "Tematizar menus da Editbar e painéis flutuantes no Escuro com variáveis CSS escopadas, sem desmontar dashboard.toolbar.js."
---

# BL-131 — Editbar — menus e painéis flutuantes no Escuro

Tematizar os menus dropdown de `dashboard-site-toolbar` e os 4 painéis flutuantes + moldura `.c2f-pcp-frame` em `dashboard.toolbar.js` com variáveis CSS leves escopadas (`--c2f-tb-*`) no Escuro, sem desmontar `dashboard.toolbar.js` em componentes SQL e preservando compatibilidade com `REQ-372`.

Promovido para [REQ-416](../../../human-requests/temas/onda-5/req-416.md) / `BATCH-426`.

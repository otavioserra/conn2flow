---
id: "BL-134"
title: "Janelas administrativas com iframe (?paginaIframe=sim)"
status: "PROMOTED"
date: "2026-12-23"
target_repo: "conn2flow"
author: "architect"
summary_short: "Aplicar aparência ativa por SSR nas páginas administrativas abertas com ?paginaIframe=sim e ajustar molduras pai."
---

# BL-134 — Janelas administrativas com iframe (`?paginaIframe=sim`)

Propagar elegibilidade SSR de temas em `gestor.php` / `aparencias.php` para requisições `paginaIframe` exclusivamente quando o layout original da página declarar `data-c2f-aparencias="1"` (protegendo `dashboard-site-toolbar` e widgets) e ajustar molduras pai do Core.

Promovido para [REQ-419](../../../human-requests/temas/onda-5/req-419.md) / `BATCH-429`.

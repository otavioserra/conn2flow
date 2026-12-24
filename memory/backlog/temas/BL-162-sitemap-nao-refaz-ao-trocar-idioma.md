---
id: "BL-162"
title: "Ligar ou desligar idioma não refaz o sitemap"
status: "BACKLOG"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "O sitemap só lista idiomas ativos, mas a troca de idiomas não o gera de novo."
---

# BL-162 — Ligar ou desligar idioma não refaz o sitemap

Desde a Onda 9 o sitemap lista só páginas de idiomas ativos ([BATCH-440](../../implementation/BATCH-440.md)). Ligar ou desligar um idioma não refaz o arquivo: ele fica antigo até a próxima geração.

## Próxima ação

Regenerar o sitemap ao salvar os idiomas.

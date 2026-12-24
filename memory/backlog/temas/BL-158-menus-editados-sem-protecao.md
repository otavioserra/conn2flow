---
id: "BL-158"
title: "Menus editados online sem proteção na atualização"
status: "BACKLOG"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "A tabela menus tem preserve_on_user_modified vazio: a atualização sobrescreveria um menu editado no painel."
---

# BL-158 — Menus editados online sem proteção na atualização

Achado na preparação da publicação da Onda 9 de Temas, pela leitura da configuração de sincronização; não executado. `menus` tem `preserve_on_user_modified` vazio, ao contrário de páginas, layouts e componentes. Um menu editado no painel seria sobrescrito (DEC-136).

## Próxima ação

Decidir os campos a preservar e cobrir com teste de atualização sobre menu editado.

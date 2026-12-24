---
id: "BL-166"
title: "Campo contexts fora dos campos preservados dos temas"
status: "BACKLOG"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "A atualização preserva name, css e status de um tema editado online, mas não contexts."
---

# BL-166 — Campo contexts fora dos campos preservados dos temas

Em `gestor/db/data/schema-metadata.json`, `preserve_on_user_modified` de `themes` e `themes_languages` é `name`, `css` e `status`. `contexts` fica de fora: a atualização pode sobrescrevê-lo num tema editado online. Lido na configuração; o efeito não foi executado.

Origem: Onda 9 de Temas ([BATCH-440](../../implementation/BATCH-440.md)).

## Próxima ação

Decidir se `contexts` entra na lista e cobrir com teste de atualização.

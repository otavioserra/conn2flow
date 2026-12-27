---
id: "BL-186"
title: "Exportação redigida da auditoria"
status: "backlog"
date: "2026-12-27"
author: "architect"
target_repo: "conn2flow"
summary_short: "Exportar em CSV/JSON os eventos de auditoria, com a mesma redação da tela."
---

# BL-186 — Exportação redigida da auditoria

Exportar os eventos em CSV e JSON usando o mesmo formatador de saída da tela (`auditoria_item()`). Exige limite de volume, proteção contra fórmula em CSV, evento próprio para a exportação e testes de ausência de credenciais, tokens e segredos no arquivo. Pedida no BL-116.

Origem: Core [REQ-444](../../human-requests/req-444.md) / [BATCH-454](../../implementation/BATCH-454.md), a partir do [BL-116](BL-116-sistema.md).

Prioridade entre as sobras do BL-116: 1 de 8. Backlog não é executável sem promoção humana.

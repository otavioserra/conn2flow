---
id: "BL-192"
title: "Autor errado e e-mails no historico"
status: "backlog"
date: "2026-12-27"
author: "architect"
target_repo: "conn2flow"
summary_short: "Corrigir o autor padrão e o titular no lugar do servidor, e tratar e-mails no historico."
---

# BL-192 — Autor errado e e-mails no historico

Lacuna L9. `historico.id_usuarios` tem padrão 1, `two_factor_historico()` grava o titular quando quem agiu foi o servidor, e há e-mail antes e depois em claro. Atinge todos os módulos; dados já gravados só mudam com confirmação humana.

Origem: Core [REQ-444](../../human-requests/req-444.md) / [BATCH-454](../../implementation/BATCH-454.md), a partir do [BL-116](BL-116-sistema.md).

Prioridade entre as sobras do BL-116: 7 de 8. Backlog não é executável sem promoção humana.

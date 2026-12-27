---
id: "BL-188"
title: "Expurgo confirmado e tela de retenção"
status: "backlog"
date: "2026-12-27"
author: "architect"
target_repo: "conn2flow"
summary_short: "Expurgo com contagem e confirmação humana, tela de retenção e prazo dos logs em disco."
---

# BL-188 — Expurgo confirmado e tela de retenção

Lacuna L13. A DEC-141 só informa quantos eventos passaram do prazo. O expurgo deve mostrar a contagem, exigir confirmação explícita (DEC-136) e registrar o próprio evento. Inclui os logs de auditoria em disco, que hoje não têm prazo de guarda.

Origem: Core [REQ-444](../../human-requests/req-444.md) / [BATCH-454](../../implementation/BATCH-454.md), a partir do [BL-116](BL-116-sistema.md).

Prioridade entre as sobras do BL-116: 3 de 8. Backlog não é executável sem promoção humana.

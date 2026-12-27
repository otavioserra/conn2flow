---
id: "BL-189"
title: "Falhas de entrada, bloqueios e demais saídas de sessão"
status: "backlog"
date: "2026-12-27"
author: "architect"
target_repo: "conn2flow"
summary_short: "Auditar falhas de entrada, bloqueios e as saídas de sessão que o primeiro fatiamento não cobre."
---

# BL-189 — Falhas de entrada, bloqueios e demais saídas de sessão

Lacuna L12. Inclui código errado ou limite do segundo fator, bloqueio por tentativas, saída comum, troca de senha e desativação de conta. O volume é alto: exige limite para não virar ataque ao banco.

> Nota de 27/12/2026: a correção do achado M2 da revisão já retirou da tabela a recusa anônima de convite (continua no log em disco). Registrá-la de novo depende do mesmo limite de volume.

Origem: Core [REQ-444](../../human-requests/req-444.md) / [BATCH-454](../../implementation/BATCH-454.md), a partir do [BL-116](BL-116-sistema.md).

Prioridade entre as sobras do BL-116: 4 de 8. Backlog não é executável sem promoção humana.

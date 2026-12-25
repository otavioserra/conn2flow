---
id: "BL-178"
title: "Templates do Core que mantêm folha própria no modo consolidado"
status: "BACKLOG"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
summary_short: "72 templates do Core não são cobertos pelo bundle. Funcionam como hoje; o conflito de ordem ainda é possível só neles."
---

# BL-178 — Templates do Core que mantêm folha própria no modo consolidado

No modo consolidado ([DEC-140](../../decisions/DEC-140-bundle-tailwind-consolidado-por-projeto.md)), 72 templates do Core continuam com a folha deles, depois do bundle:

| Templates | Motivo |
| --- | --- |
| 60 | A folha traz a fonte padrão do Tailwind como reserva; o tema do projeto define outra |
| 12 | Usam `animate-fade-in*`, que o tema do projeto não gera |

Nada quebra: eles funcionam como hoje. Só neles ainda pode haver o conflito em que uma classe simples vence a variante responsiva de outra folha.

Origem: [REQ-440](../../human-requests/req-440.md) / [BATCH-450](../../implementation/BATCH-450.md).

## Próxima ação

Decidir se a diferença de fonte conta como coberta quando a página já define a fonte, e levar `animate-fade-in*` para a base comum.

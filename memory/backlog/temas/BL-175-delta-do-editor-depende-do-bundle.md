---
id: "BL-175"
title: "Delta do editor depende do bundle consolidado"
status: "BACKLOG"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
summary_short: "Prioridade alta. Página editada online pode perder classes após deploy sem css:rebuild ou ao desligar o modo."
---

# BL-175 — Delta do editor depende do bundle consolidado

**Prioridade alta. Pré-requisito para ligar o modo consolidado em ambiente sem Node.**

Com o modo ligado ([DEC-140](../../decisions/DEC-140-bundle-tailwind-consolidado-por-projeto.md)), o editor grava em `css_compiled` só o que falta no bundle daquele momento. A página perde classes quando esse bundle muda ou sai:

- deploy sem `css:rebuild`: o bundle do pacote, feito do disco, substitui o do ambiente, feito do banco;
- modo desligado sem `css:rebuild`.

Hoje a proteção é só o passo obrigatório, que exige Node.

Origem: [REQ-440](../../human-requests/req-440.md) / [BATCH-450](../../implementation/BATCH-450.md).

## Próxima ação

Avaliar gravar o delta contra a base antiga (folhas por recurso), e não contra o bundle. O delta cresce, mas passa a valer nos dois modos. Provar com deploy e com o modo desligado, sem `css:rebuild`.

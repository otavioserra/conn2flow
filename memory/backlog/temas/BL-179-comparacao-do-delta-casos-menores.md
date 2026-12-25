---
id: "BL-179"
title: "Comparação de folha e delta com o bundle: casos menores"
status: "BACKLOG"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
summary_short: "Três pontos de baixa gravidade na leitura de CSS do modo consolidado, vistos na revisão final."
---

# BL-179 — Comparação de folha e delta com o bundle: casos menores

Gravidade baixa, vistos na revisão final da REQ-440:

- prefixo de navegador é tolerado também em `@layer components`, e não só em utilities;
- `url()` diferente dentro de utilities não é comparado;
- uma cadeia longa de variáveis CSS custa mais para resolver.

O limite aceito está na [DEC-140](../../decisions/DEC-140-bundle-tailwind-consolidado-por-projeto.md). Origem: [BATCH-450](../../implementation/BATCH-450.md).

## Próxima ação

Tratar os três com teste quando a leitura de CSS for mexida de novo.

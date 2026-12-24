---
id: "BL-170"
title: "Oscilação em req429-acessibilidade.spec.js"
status: "BACKLOG"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "O teste da linha 94 falha às vezes, com e sem a correção desta onda."
---

# BL-170 — Oscilação em req429-acessibilidade.spec.js

`tests/E2E/req429-acessibilidade.spec.js:94` falhou 2 em 51 com a correção da Onda 9 e 2 em 50 sem ela. O [BATCH-438](../../implementation/BATCH-438.md) já registrava a falha. Causa desconhecida.

Origem: publicação e provas da Onda 9 de Temas ([BATCH-440](../../implementation/BATCH-440.md)).

## Próxima ação

Achar a causa e estabilizar o teste.

---
id: "BL-203"
title: "Higiene de ferramentas de teste e build"
status: "BACKLOG"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Sobras de ferramentas vistas na onda: suítes no mesmo processo, trava do Tailwind, fsmonitor do git e uma lacuna de teste."
---

# BL-203 — Higiene de ferramentas de teste e build

Registrado em 2026-12-27, sem implementação. Origem: [REQ-445](../../human-requests/req-445.md) / [BATCH-455](../../implementation/BATCH-455.md). Não é executável sem promoção humana.

## Fato

- `Cannot redeclare deploy_lock_read()` ao carregar duas suítes no mesmo processo.
- A fila do Tailwind fica indisponível quando `/tmp/c2f-tailwind-build.lock` é de outro usuário.
- Com `core.fsmonitor` ligado, `git status` omitiu arquivos; nesta onda o git foi usado com `-c core.fsmonitor=false`.
- O repasse de conta em `aparencia_ativa()` e `aparencia_padrao()` só é visto pelo `Req399PreferenciaBancoRealTest`, no MariaDB (revisão do delta final, gravidade baixa).

## Próxima ação

Proteger a declaração repetida, usar trava por usuário (ou avisar quem a detém), avaliar o `core.fsmonitor` na estação e cobrir o repasse de conta num teste sem MariaDB.

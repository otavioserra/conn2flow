---
id: "BL-174"
title: "Verificação de atualização do Dashboard sem origem no Core"
status: "BACKLOG"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
summary_short: "O Dashboard lê gestor-cliente e host-verificacao, que nada no Core preenche; a versão local cai em 0.0.0."
---

# BL-174 — Verificação de atualização do Dashboard sem origem no Core

O aviso de atualização do Dashboard (`gestor/modulos/dashboard/dashboard.php`) depende de dois dados que nenhum arquivo do Core preenche:

- `$_GESTOR['gestor-cliente']`: sem ele, a versão local vira `0.0.0`, e qualquer versão publicada parece mais nova.
- a sessão `host-verificacao-<usuário>`, também lida em `gestor/gestor.php`.

Origem: [REQ-440](../../human-requests/req-440.md) / [BATCH-450](../../implementation/BATCH-450.md).

## Próxima ação

Usar a versão real do Core na comparação. Decidir o destino da leitura de `host-verificacao`. Nada é retirado sem confirmação (DEC-136).

---
id: "BL-194"
title: "dashboard_remover_pagina_instalacao_sucesso() apaga páginas a cada acesso ao /dashboard/, sem confirmação"
status: "backlog"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Todo acesso ao /dashboard/ apaga as páginas instalacao-sucesso sem confirmação; conflita com a DEC-136."
---

# BL-194 — `dashboard_remover_pagina_instalacao_sucesso()` apaga páginas sem confirmação

- **Tipo**: Bug / preservação de dados
- **Severidade sugerida**: ALTA (conflita com a DEC-136)
- **Origem**: Core REQ-444 / BATCH-454, 2026-12-27

## Contexto observado

Em 27/12/2026, o login de uma conta de teste no dev1 removeu as páginas 1277 e 1278 (`instalacao-sucesso`, pt-br e en).

## No código

- `gestor/modulos/dashboard/dashboard.php:2950`: a função seleciona as páginas com `caminho = 'instalacao-sucesso/'` e `status = 'A'` (linha 2962).
- `gestor/modulos/dashboard/dashboard.php:2968`: `banco_delete('paginas', ...)`, remoção física, sem confirmação; a exceção é engolida.
- `gestor/modulos/dashboard/dashboard.php:2985`: `dashboard_pagina_inicial()` chama a função em toda abertura do painel.

As duas páginas são recriadas a cada atualização do Core (observação do [BL-172](../BL-172-sobras-da-req-438-e-onda-9.md) e do [BL-185](../BL-185-sobras-da-req-442.md)), e voltam a ser apagadas no acesso seguinte.

## A decidir

Como retirar a página de instalação sem apagar registro automaticamente. Backlog não é executável sem promoção humana.

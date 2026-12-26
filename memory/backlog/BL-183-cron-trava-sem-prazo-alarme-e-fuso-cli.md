---
id: "BL-183"
title: "Cron: trava sem prazo, sem alarme, e fuso do PHP de linha de comando"
status: "IN-DISCUSSION"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
summary_short: "Processo preso segura a tarefa sem alarme no admin-cron, e o agendamento usa o fuso do PHP de linha de comando."
---

# BL-183 — Cron: trava sem prazo, sem alarme, e fuso do PHP de linha de comando

- **Tipo**: Bug / Operação
- **Status**: IN-DISCUSSION (rascunho, não promovido)
- **Severidade sugerida**: MÉDIA
- **Origem**: Core REQ-442 / BATCH-452, 2026-12-26
- **Componentes**: `gestor/cron.php`, `gestor/bibliotecas/cron.php`, `gestor/modulos/admin-cron/`

## Trava sem prazo e sem alarme

1. A trava por tarefa não tem expiração: cai quando o processo ou a conexão morre.
2. Um processo vivo e preso segura a tarefa. Cada tick grava só `[ignorada]`, `ultimo_status` fica `sucesso` e o painel `admin-cron` não alarma (`gestor/cron.php:261-263`, `gestor/modulos/admin-cron/admin-cron.php:93-109`).
3. O texto promovido da REQ-442 pedia "trava com expiração". Expirar às cegas criaria a sobreposição que o aceite proíbe.

Opções para o Master:

- (a) Manter o contrato e acrescentar alarme: gravar o início da execução e marcar aviso no painel acima de um limite.
- (b) Prazo máximo por tarefa que encerre o processo preso e só então libere a trava.

## Fuso do PHP de linha de comando

1. O agendamento usa o `date.timezone` do PHP de linha de comando.
2. No Lab ele está em UTC com o sistema em -03, então `0 9 * * *` vale 06:00 de Brasília.
3. Afeta `subscriptions-prepaid-vigencia` do Site, que desde a REQ-355 saiu do tick diário das 03:00 para as 09:00 do PHP.
4. Decidir se muda o `php.ini` ou se o Gestor fixa o fuso (afeta mais do que o cron).

## Outros pontos

- Tarefa nunca executada com agenda própria usa janela fixa de 600 s (`gestor/bibliotecas/cron.php:596-598` e `:441`). Pode nunca rodar se o tick `minutario` for mais espaçado que 10 min e não houver o tick da frequência.
- "Disparar agora" em tarefa sem agenda própria pode pular o tick seguinte (regra de meio período).
- Tarefa que falha com exceção ou `return false` conta como atendida.
- `c2f cron:install` (opcional da REQ-442) não foi feito.
- A fixture `tests/Fixtures/cron-req442-processo.php` copia a função de verificação em vez de usar a de `gestor/cron.php`, então a engine completa só tem teste textual.
- O crontab efetivo do dev1 e da produção não foi conferido (o trial depende do tick `horario`).

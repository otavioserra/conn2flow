---
title: "cron.php library"
label: "Scheduled routines"
description: "Scheduled routines: declaring a task in the module, scheduling the ticks on the server and what the gestor/cron.php engine actually runs."
section: reference
order: 130
sources:
  - gestor/bibliotecas/cron.php
  - gestor/cron.php
  - gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php
  - gestor/modulos/admin-cron/admin-cron.php
verified_at: f97cabd5c
---

# `cron.php` library

Scheduled routines have three parts:

1. **The declaration**, in the `cron` key of the module JSON, which the pipeline writes to the `cron_tarefas` table.
2. **The engine** `gestor/cron.php`, a command-line script that runs the tasks of one frequency.
3. **The server scheduler** (crontab, hosting panel), which calls the engine. **Nothing in Conn2Flow creates this schedule**: neither the installer nor the panel. Without it, no task runs.

The `cron.php` library holds what the engine, the resource compiler and the `admin-cron` panel share.

## Declaring a task

At the **root** of `<module>.json`:

```json
{
  "cron": [
    {
      "id": "trial-expiration",
      "nome": "Expire trial subscriptions",
      "funcao": "my_module_cron_expire_trials",
      "frequencia": "diario",
      "hora": "03:30",
      "parametros": { "days": 7 },
      "ativo": true
    }
  ]
}
```

| Field | |
|---|---|
| `id` | Unique across **all** modules |
| `funcao` | The PHP function. If it does not exist yet, the engine includes `gestor/modulos/<module>/<module>.cron.php`; `<module>.php` is never included |
| `frequencia` | `minutario`, `horario`, `diario` (default), `mensal` or `customizado` |
| `hora`, `dia` | `HH:MM` and day of month (1–31, `mensal` only), used to build `expressao_cron` |
| `expressao_cron` | Five fields; required for `customizado` and overrides `hora`/`dia` |
| `parametros` | Object passed to the function |
| `ativo` | `false` stores the task paused |

A task without `id` or `funcao`, with an unknown frequency or an invalid expression becomes an **orphan** at compile time and never reaches the database ([resources](../../concepts/resources.md)). In the panel, `ativo`, `expressao_cron` and `parametros` can be changed and are preserved on deploy.

## The task function

```php
// gestor/modulos/my-module/my-module.cron.php
function my_module_cron_expire_trials($parametros) {
    $days = (int)($parametros['days'] ?? 7);
    // ...
    echo "12 subscriptions expired\n";           // becomes the run log
    return ['status' => 'aviso', 'log' => '3 without e-mail']; // optional
}
```

`cron_tarefa_executar()` captures everything the function prints and its return value:
- `['status' => 'sucesso|erro|aviso', 'log' => …]` sets the result;
- `false` is an error; any other return is success;
- an exception becomes an error and **does not stop** the other tasks.

The result goes to the task's own row in `cron_tarefas` (`ultimo_disparo`, `ultima_duracao_ms`, `ultimo_status` and `ultimo_log`, cut at 4000 bytes) and to `gestor/logs/cron-<dd-mm-yyyy>.log`.

## Scheduling the engine

```
php gestor/cron.php frequencia=<frequency> [server=<domain>] [debug]
php gestor/cron.php tarefa=<id> [debug]      # one task, outside its window (a paused one does not run)
php gestor/cron.php listar
```

Register **one tick per frequency** in the server scheduler, with the library's default times (`cron_expressao_padrao()`):

```
*/10 * * * *  php /path/gestor/cron.php frequencia=minutario
0 * * * *     php /path/gestor/cron.php frequencia=horario
0 3 * * *     php /path/gestor/cron.php frequencia=diario
0 4 1 * *     php /path/gestor/cron.php frequencia=mensal
```

With a single folder with a `.env` in `autenticacoes/`, the domain is detected; with several, `server=<domain>` is required (without it, the engine exits with an error instead of running against the wrong database).

### When a task runs

The engine compares each task's schedule with its last run (`ultimo_disparo`, the start of the last execution):

- **No schedule of its own** (no `expressao_cron`, or the frequency's default expression): the tick is the schedule. `minutario` runs on every tick; the others run on their frequency's tick, unless they already ran less than half a period ago.
- **Own schedule** (any other expression, built from `hora`/`dia` or written directly, and every `customizado` task): runs when the expression has a time between the last run and now. The `minutario` tick also evaluates these tasks from the other frequencies.

With `hora: "03:30"` on a `diario` task:

| Situation | Result |
|---|---|
| `minutario` tick every 10 minutes | Runs on the 03:30 tick |
| Only the `diario` tick, at 03:00 | Runs at 03:00 the next day, up to one day late |
| Tick at 10:00, task already run at 03:30 | Does not run |
| Server down at 03:30 and back at 05:00 | Runs once, on the first tick after it is back |
| Task never run | Does not catch up on old times: only the current tick's interval counts |

Catching up goes back one period of the frequency (`customizado`: 24 hours). Several missed times produce a single run.

For a task that has never run, the `minutario` tick only looks at the last 10 minutes. Do not space that tick more than 10 minutes apart, or also register the tick of the task's own frequency; otherwise its first time may be missed.

### When a task fails

- **Exception or `false` return:** the run is recorded with status `erro` and that time counts as served. There is no retry: a `mensal` task that fails waits for the next month. Fix the cause and use "Run now".
- **Fatal error or killed process:** nothing is recorded. The task is still due and the next tick that evaluates it tries again.

> [!NOTE]
> Only one clock counts: PHP's, in the `date.timezone` of the command-line `php.ini`. If it is UTC, `03:30` means 03:30 UTC, even if the crontab uses another time zone. The database clock and time zone are not used. Keep the same time zone in the website's PHP, which records runs started from the panel.

> [!IMPORTANT]
> A `hora` equal to the default (`03:00` for `diario`, `04:00` on day 1 for `mensal`) produces the default expression and does not count as an own schedule: the task runs on its frequency's tick, whatever its time in the crontab.

> [!WARNING]
> "Run now" and `tarefa=<id>` ignore the schedule but record `ultimo_disparo`. A `diario` task with no schedule of its own, run by hand at 22:00, does not run on the 03:00 tick; it is back the next day. Tasks with their own schedule are not affected.

### Simultaneous runs

Each task runs under its own lock, in the tick, in `tarefa=<id>` and in the panel. If the previous run is still going, the new one is skipped and the log records `[ignorada]`.

- **MySQL and MariaDB:** `GET_LOCK`, with the database name and the task `id` in the lock name. The lock lives on its own connection, with the same credentials, opened only for this. The task may close and reopen the regular connection. Each running task therefore uses one more connection: the database user needs at least two at a time (`max_user_connections`), besides those the website uses.
- **SQLite, or a distributed database context active in the process:** a file with `flock` in `gestor/temp/cron-travas/`. The cron of a distributed installation on MySQL or MariaDB uses `GET_LOCK`, like any other.

The lock has no expiry, by decision: it lasts as long as the process lives, because expiring it would allow two runs at once. If the process dies, the database or the operating system releases it, with one exception: a child process the task left running may inherit the connection and hold the lock until it exits or, on MySQL and MariaDB, for up to 24 hours.

> [!WARNING]
> **Known limitation:** a process that is alive but stuck holds the task indefinitely. Each tick only records `[ignorada]` in the log and the panel raises no alarm. Set time limits on the task's network waits.

If the lock cannot be taken because of a failure (a refused connection, for example), the task does not run. The panel shows status `erro` and the cause; `ultimo_disparo` does not change and the task is still due. Code `1226` means the database user's connection limit. If the failure is in rereading the last run, the task does not run either, but the error is only in the engine log.

If saving the result fails, the log records the error and the tick moves on to the other tasks. The task did run, but since the run was not recorded it may run again on the next tick.

If the lock is lost during the run (the server closed the connection, for example), the task finishes, `sucesso` becomes `aviso` and the log warns that another run may have happened at the same time.

The `admin-cron` panel only **infers** whether there is a scheduler: whether any active task ran in the last 24 hours.

For compatibility, each tick also fires the `cron.<frequency>` hook ([hooks](../../concepts/hooks.md)).

## Helper functions

- `cron_frequencias_validas()`, `cron_status_validos()`: the vocabularies.
- `cron_expressao_valida($e)`: only the shape (five fields with digits and `* , - /`), not whether the values make sense.
- `cron_expressao_declarada($tarefa, $frequencia)`: the final expression, or `null` if invalid.
- `cron_tarefa_devida($tarefa, $agora, $ultimoDisparo, $tick)`: whether the task should run and why; `cron_tarefa_agenda_propria($tarefa)`: whether the expression differs from the default.
- `cron_expressao_corresponde($expressao, $timestamp)`, `cron_expressao_ocorrencia_entre($expressao, $inicio, $fim)`: evaluate the expression. With both day of month and day of week restricted, either one is enough.
- `cron_tarefa_executar_com_trava($tarefa, $opcoes)`: runs under the lock; `null` means the lock is taken and `false`, nothing due.
- `cron_tarefas_carregar($frequencia, $tarefaId, $todas, $campos)`: reads `cron_tarefas` (without deleted ones; without paused ones unless `$todas`).

**Internal helpers** (used by the functions above; rarely called directly): `cron_callback_preparar()`, `cron_tarefa_executar_callback()`, `cron_tarefa_registrar()`, `cron_tarefa_registrar_nao_executada()`, `cron_gravar_protegido()`, `cron_tarefa_atendida_por_outro()`, `cron_tarefa_expressao_efetiva()`, `cron_tarefa_ultimo_disparo()`, `cron_ultimo_disparo_timestamp()`, `cron_tarefas_do_tick()`, `cron_frequencia_periodo()`, `cron_campo_corresponde()`, `cron_campo_valores()`, `cron_trava_adquirir()`, `cron_trava_liberar()`, `cron_trava_registrar_liberacao()`, `cron_trava_nome()`, `cron_trava_diretorio()`, `cron_trava_conectar()`, `cron_trava_sessao_longa()`, `cron_trava_desconectar()`, `cron_trava_valor()`, `cron_trava_mantida()`, `cron_banco_sessao_longa()`, `cron_log_gravar()`, `cron_distribuido_renovar()`.

## Functions

<!-- c2f:extract:start -->

Reference generated from `gestor/bibliotecas/cron.php` by `c2f docs:extract` — 38 functions. Do not edit inside this block.

- `cron_frequencias_validas()` — [line 24](../../../../../gestor/bibliotecas/cron.php#L24)
  Frequências aceitas no despacho e na chave "cron" dos manifestos de módulo.
- `cron_status_validos()` — [line 31](../../../../../gestor/bibliotecas/cron.php#L31)
  Resultados possíveis de uma execução.
- `cron_expressao_valida(string $expressao): bool` — [line 45](../../../../../gestor/bibliotecas/cron.php#L45)
  Valida a FORMA de uma expressão cron de 5 campos.
- `cron_expressao_padrao(string $frequencia): string|null` — [line 60](../../../../../gestor/bibliotecas/cron.php#L60)
  Expressão cron padrão de cada janela, usada quando a tarefa não declara uma.
  Returns: null para 'customizado', que não tem forma derivável.
- `cron_expressao_declarada(array $tarefa, string $frequencia): string|null` — [line 85](../../../../../gestor/bibliotecas/cron.php#L85)
  Resolve a expressão cron de 5 campos de uma tarefa declarada.
  Returns: null quando a declaração é inválida.
- `cron_callback_preparar(array $tarefa): string|null` — [line 126](../../../../../gestor/bibliotecas/cron.php#L126)
  Garante que o callback declarado exista antes de invocá-lo.
  Parameters:
  - `$tarefa`: Linha de cron_tarefas.
  Returns: Mensagem de erro, ou null quando o callback está disponível.
- `cron_banco_sessao_longa(int $segundos = 28800): bool` — [line 162](../../../../../gestor/bibliotecas/cron.php#L162)
  REQ-386: eleva o `wait_timeout` da sessão do cron.
  Returns: true quando a sessão foi ajustada.
- `cron_log_gravar(string $arquivo, string $linha): bool` — [line 184](../../../../../gestor/bibliotecas/cron.php#L184)
  REQ-386: acrescenta uma linha ao log da engine, sem reler o arquivo.
- `cron_distribuido_renovar(): bool|null` — [line 195](../../../../../gestor/bibliotecas/cron.php#L195)
  REQ-386: renova o estado da conta distribuída no fim do tick, fora de qualquer trava de tarefa.
  Returns: null: nada a renovar; false: o Central não respondeu (o estado anterior continua valendo).
- `cron_tarefa_executar(array $tarefa): array{status: string, duracao: int, log: string}` — [line 221](../../../../../gestor/bibliotecas/cron.php#L221)
  Executa uma tarefa e devolve o resultado normalizado.
  Parameters:
  - `$tarefa`: Linha de cron_tarefas.
- `cron_tarefa_executar_callback(array $tarefa): array{status: string, duracao: int, log: string}` — [line 237](../../../../../gestor/bibliotecas/cron.php#L237)
  Corpo de cron_tarefa_executar(): contratação, callback e captura da saída.
  Parameters:
  - `$tarefa`: Linha de cron_tarefas.
- `cron_tarefa_registrar(string $id, string $status, int $duracaoMs, string $log, int|null $disparo = null): bool` — [line 306](../../../../../gestor/bibliotecas/cron.php#L306)
  Persiste o resultado da execução na própria linha da tarefa.
  Parameters:
  - `$disparo`: Timestamp (relógio do PHP) do início da execução; null = agora.
  Returns: false quando o UPDATE falhou (REQ-386).
- `cron_tarefa_registrar_nao_executada(string $id, string $log): bool` — [line 337](../../../../../gestor/bibliotecas/cron.php#L337)
  REQ-442: registra que a tarefa NÃO rodou por falha da trava, para o painel mostrar a causa.
- `cron_gravar_protegido(callable $gravar): bool` — [line 352](../../../../../gestor/bibliotecas/cron.php#L352)
  REQ-442: grava sem deixar uma falha de conexão interromper o tick.
  Parameters:
  - `$gravar`: Devolve bool.
  Returns: false quando nada foi gravado.
- `cron_tarefas_carregar(string|null $frequencia = null, string|null $tarefaId = null, bool $todas = false, array $campos = null): array` — [line 372](../../../../../gestor/bibliotecas/cron.php#L372)
  Carrega as tarefas elegíveis do banco.
  Parameters:
  - `$frequencia`: Janela do tick; null quando o alvo é uma tarefa específica.
  - `$tarefaId`: Disparo avulso, que ignora a janela mas não o estado ativo.
  - `$todas`: Listagem administrativa: traz inclusive as pausadas.
  - `$campos`: Colunas desejadas; o padrão cobre o despacho.
- `cron_campo_corresponde(string $campo, int $valor, int $minimo, int $maximo, bool $diaSemana = false): bool|null` — [line 412](../../../../../gestor/bibliotecas/cron.php#L412)
  Testa um campo de expressão cron contra um valor.
  Parameters:
  - `$diaSemana`: Trata 7 como domingo (0).
  Returns: null quando o campo é inválido.
- `cron_expressao_corresponde(string $expressao, int $timestamp): bool|null` — [line 453](../../../../../gestor/bibliotecas/cron.php#L453)
  A expressão cron de 5 campos casa com o minuto do timestamp (hora local do PHP)?
  Returns: null para expressão inválida.
- `cron_frequencia_periodo(string $frequencia): int` — [line 479](../../../../../gestor/bibliotecas/cron.php#L479)
  Período de cada frequência, em segundos: limite do retroativo da agenda e, nas tarefas sem agenda própria, base da proteção contra disparo duplo no mesmo período.
- `cron_tarefa_expressao_efetiva(array $tarefa): string|null` — [line 496](../../../../../gestor/bibliotecas/cron.php#L496)
  Expressão efetiva de uma linha de cron_tarefas: `expressao_cron` gravada, senão a padrão da frequência (o compilador já converte `hora`/`dia` do manifesto em `expressao_cron`).
- `cron_tarefa_agenda_propria(array $tarefa): bool` — [line 511](../../../../../gestor/bibliotecas/cron.php#L511)
  A tarefa tem agenda própria (expressão diferente da padrão da frequência, ou 'customizado')?
- `cron_campo_valores($campo, $minimo, $maximo, $diaSemana = false): array<int,bool>|null` — [line 524](../../../../../gestor/bibliotecas/cron.php#L524)
  Conjunto de valores aceitos por um campo de expressão cron.
- `cron_expressao_ocorrencia_entre(string $expressao, int $inicioExclusivo, int $fim): int|null` — [line 545](../../../../../gestor/bibliotecas/cron.php#L545)
  Última ocorrência da expressão no intervalo (inicio, fim], em hora local do PHP.
- `cron_tarefa_devida(array $tarefa, int $agora, int|null $ultimoDisparo = null, string|null $tick = null): array{devida:bool,motivo:string,ocorrencia:?int}` — [line 606](../../../../../gestor/bibliotecas/cron.php#L606)
  Decide se a tarefa está devida neste tick (semântica de recuperação).
  Parameters:
  - `$tarefa`: Linha de cron_tarefas (frequencia, expressao_cron).
  - `$agora`: Timestamp do tick.
  - `$ultimoDisparo`: Timestamp do último disparo (null = nunca).
  - `$tick`: Frequência do tick em curso (null = a da própria tarefa).
- `cron_tarefas_do_tick(string $tick, array $tarefas): array` — [line 658](../../../../../gestor/bibliotecas/cron.php#L658)
  Tarefas que o tick de uma frequência avalia.
  Parameters:
  - `$tarefas`: Linhas ativas (todas, ou só as da frequência).
- `cron_ultimo_disparo_timestamp(string|null $ultimoDisparo): int|null` — [line 675](../../../../../gestor/bibliotecas/cron.php#L675)
  Converte `ultimo_disparo` (DATETIME gravado pelo relógio do PHP) em timestamp.
- `cron_tarefa_ultimo_disparo(string $tarefaId): int|null` — [line 693](../../../../../gestor/bibliotecas/cron.php#L693)
  Relê `ultimo_disparo` da tarefa (usado sob a trava, para não repetir o que outro tick acabou de executar).
  Returns: null quando a tarefa nunca foi executada.
- `cron_trava_nome(string $banco, string $tarefaId): string` — [line 713](../../../../../gestor/bibliotecas/cron.php#L713)
  Nome da trava MySQL: `c2f.cron.` + 40 hex de SHA-256(banco|id) = 49 caracteres (limite 64). O banco no nome separa instalações que dividem o mesmo servidor MySQL.
  Parameters:
  - `$banco`: Nome do banco (DATABASE()).
- `cron_trava_diretorio(): string` — [line 723](../../../../../gestor/bibliotecas/cron.php#L723)
  Pasta dos arquivos de trava: `temp/cron-travas/` do gestor (fora do Git); cai para `logs/` e, em último caso, para o temp do sistema.
- `cron_trava_conectar(string|null &$causa = null): mysqli|callable|null` — [line 748](../../../../../gestor/bibliotecas/cron.php#L748)
  REQ-442: abre a conexão que guarda a trava GET_LOCK, separada de `$_BANCO['conexao']`.
  Parameters:
  - `$causa`: Saída: classe e código do erro quando a conexão não abre.
  Returns: null quando não foi possível abrir a conexão.
- `cron_trava_sessao_longa(mysqli|callable $conexao): bool` — [line 788](../../../../../gestor/bibliotecas/cron.php#L788)
  REQ-442: eleva o `wait_timeout` da conexão da trava.
- `cron_trava_desconectar(mixed $conexao): void` — [line 806](../../../../../gestor/bibliotecas/cron.php#L806)
  Fecha a conexão da trava, mesmo que ela já tenha caído ou nem chegado a abrir.
- `cron_trava_valor(mysqli|callable $conexao, string $sql): string|null` — [line 822](../../../../../gestor/bibliotecas/cron.php#L822)
  Primeira coluna da primeira linha, lida pela conexão da trava.
  Returns: null para falha da consulta ou valor NULL.
- `cron_trava_mantida(array $trava): bool` — [line 843](../../../../../gestor/bibliotecas/cron.php#L843)
  REQ-442: a trava ainda é deste processo?
- `cron_trava_adquirir(string $tarefaId, string|null $driver = null, string|null $diretorio = null, string|null &$motivo = null, string|null &$causa = null): array|null` — [line 864](../../../../../gestor/bibliotecas/cron.php#L864)
  Tenta adquirir a trava exclusiva da tarefa, sem esperar.
  Parameters:
  - `$driver`: 'mysql', 'arquivo' ou null (detecta).
  - `$diretorio`: Pasta do arquivo de trava; padrão cron_trava_diretorio().
  - `$motivo`: Saída, quando não adquirida: 'ocupada', 'banco' ou 'arquivo'.
  - `$causa`: Saída: classe e código do erro da conexão da trava, quando houver.
  Returns: Trava adquirida, ou null quando não foi possível (ver $motivo).
- `cron_trava_liberar(array|null &$trava): void` — [line 924](../../../../../gestor/bibliotecas/cron.php#L924)
  Libera a trava. Idempotente: pode ser chamada no finally e de novo no shutdown.
- `cron_trava_registrar_liberacao(array $trava): void` — [line 947](../../../../../gestor/bibliotecas/cron.php#L947)
  Garante a liberação mesmo em erro fatal (o finally não roda após um fatal).
- `cron_tarefa_atendida_por_outro(array $tarefa): bool` — [line 969](../../../../../gestor/bibliotecas/cron.php#L969)
  REQ-442: outro processo executou a tarefa depois que esta linha foi lida, e nada mais está devido?
  Parameters:
  - `$tarefa`: Linha de cron_tarefas; sem a chave `ultimo_disparo` não há o que comparar.
- `cron_tarefa_executar_com_trava(array $tarefa, array $opcoes = Array()): array|null|false` — [line 998](../../../../../gestor/bibliotecas/cron.php#L998)
  Executa a tarefa sob a trava anti-sobreposição.
  Parameters:
  - `$opcoes`: driver/diretorio da trava (testes) e verificar.
  Returns: Resultado (com 'inicio'), null se a trava está ocupada, false se a

<!-- c2f:extract:end -->

---
title: "Biblioteca cron.php"
label: "Rotinas automáticas"
description: "Rotinas automáticas: declarar uma tarefa no módulo, agendar os ticks no servidor e o que a engine gestor/cron.php realmente executa."
section: reference
order: 130
sources:
  - gestor/bibliotecas/cron.php
  - gestor/cron.php
  - gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php
  - gestor/modulos/admin-cron/admin-cron.php
verified_at: f97cabd5c
---

# Biblioteca `cron.php`

Rotinas automáticas têm três partes:

1. **A declaração**, na chave `cron` do JSON do módulo, que o pipeline grava na tabela `cron_tarefas`.
2. **A engine** `gestor/cron.php`, um script de linha de comando que executa as tarefas de uma frequência.
3. **O agendador do servidor** (crontab, painel da hospedagem), que chama a engine. **Nada no Conn2Flow cria esse agendamento**: nem o instalador, nem o painel. Sem ele, nenhuma tarefa roda.

A biblioteca `cron.php` concentra o que a engine, o compilador de recursos e o painel `admin-cron` compartilham.

## Declarar uma tarefa

Na **raiz** do `<modulo>.json`:

```json
{
  "cron": [
    {
      "id": "expiracao-trials",
      "nome": "Expirar assinaturas de teste",
      "funcao": "meu_modulo_cron_expirar_trials",
      "frequencia": "diario",
      "hora": "03:30",
      "parametros": { "dias": 7 },
      "ativo": true
    }
  ]
}
```

| Campo | |
|---|---|
| `id` | Único entre **todos** os módulos |
| `funcao` | A função PHP. Se ainda não existir, a engine inclui `gestor/modulos/<modulo>/<modulo>.cron.php`; o `<modulo>.php` nunca é incluído |
| `frequencia` | `minutario`, `horario`, `diario` (padrão), `mensal` ou `customizado` |
| `hora`, `dia` | `HH:MM` e dia do mês (1–31, só `mensal`), para montar `expressao_cron` |
| `expressao_cron` | Cinco campos; obrigatória em `customizado` e vence `hora`/`dia` |
| `parametros` | Objeto passado à função |
| `ativo` | `false` grava a tarefa pausada |

Tarefa sem `id` ou `funcao`, com frequência desconhecida ou expressão inválida vira **órfã** na compilação e não chega ao banco ([recursos](../../concepts/resources.md)). No painel, `ativo`, `expressao_cron` e `parametros` podem ser ajustados e são preservados no deploy.

## A função da tarefa

```php
// gestor/modulos/meu-modulo/meu-modulo.cron.php
function meu_modulo_cron_expirar_trials($parametros) {
    $dias = (int)($parametros['dias'] ?? 7);
    // ...
    echo "12 assinaturas expiradas\n";          // vira o log da execução
    return ['status' => 'aviso', 'log' => '3 sem e-mail']; // opcional
}
```

`cron_tarefa_executar()` captura tudo que a função imprime e o retorno:
- `['status' => 'sucesso|erro|aviso', 'log' => …]` define o resultado;
- `false` é erro; qualquer outro retorno é sucesso;
- uma exceção vira erro e **não interrompe** as outras tarefas.

O resultado vai para a própria linha em `cron_tarefas` (`ultimo_disparo`, `ultima_duracao_ms`, `ultimo_status` e `ultimo_log`, cortado em 4000 bytes) e para `gestor/logs/cron-<dd-mm-aaaa>.log`.

## Agendar a engine

```
php gestor/cron.php frequencia=<frequencia> [server=<dominio>] [debug]
php gestor/cron.php tarefa=<id> [debug]      # uma tarefa, fora da janela (pausada não roda)
php gestor/cron.php listar
```

Registre **um tick por frequência** no agendador do servidor, com os horários padrão da biblioteca (`cron_expressao_padrao()`):

```
*/10 * * * *  php /caminho/gestor/cron.php frequencia=minutario
0 * * * *     php /caminho/gestor/cron.php frequencia=horario
0 3 * * *     php /caminho/gestor/cron.php frequencia=diario
0 4 1 * *     php /caminho/gestor/cron.php frequencia=mensal
```

Com uma única pasta com `.env` em `autenticacoes/`, o domínio é detectado; com várias, `server=<dominio>` é obrigatório (sem ele, a engine sai com erro em vez de rodar contra o banco errado).

### Quando a tarefa roda

A engine compara a agenda de cada tarefa com o último disparo (`ultimo_disparo`, o início da última execução):

- **Sem agenda própria** (sem `expressao_cron`, ou com a expressão padrão da frequência): o tick é a agenda. `minutario` roda a cada tick; as outras rodam no tick da frequência, a menos que já tenham rodado há menos de meio período.
- **Com agenda própria** (qualquer outra expressão, montada por `hora`/`dia` ou escrita direto, e toda tarefa `customizado`): roda quando existe um horário da expressão entre o último disparo e agora. O tick `minutario` avalia também essas tarefas das outras frequências.

Com `hora: "03:30"` numa tarefa `diario`:

| Situação | Resultado |
|---|---|
| Tick `minutario` a cada 10 minutos | Roda no tick das 03:30 |
| Só o tick `diario`, às 03:00 | Roda às 03:00 do dia seguinte, com até um dia de atraso |
| Tick às 10:00, tarefa já executada às 03:30 | Não roda |
| Servidor parado às 03:30 e de volta às 05:00 | Roda no primeiro tick após a volta, uma vez |
| Tarefa nunca executada | Não recupera horários antigos: conta só o intervalo do tick em curso |

A recuperação vai até um período da frequência (`customizado`: 24 horas). Vários horários perdidos geram uma única execução.

Para uma tarefa nunca executada, o tick `minutario` olha só os últimos 10 minutos. Não espace esse tick por mais de 10 minutos, ou registre também o tick da frequência da tarefa; senão o primeiro horário pode ser perdido.

### Quando a tarefa falha

- **Exceção ou retorno `false`:** o disparo é gravado com status `erro` e aquele horário conta como atendido. Não há nova tentativa: uma tarefa `mensal` que falha espera o mês seguinte. Corrija a causa e use "Disparar agora".
- **Erro fatal ou processo morto:** nada é gravado. A tarefa continua devida e o próximo tick que a avaliar tenta de novo.

> [!NOTE]
> Vale um relógio só: o do PHP, no fuso de `date.timezone` do `php.ini` da linha de comando. Se ele estiver em UTC, `03:30` é 03:30 UTC, mesmo que o crontab use outro fuso. O relógio e o fuso do banco não entram na conta. Mantenha o mesmo fuso no PHP do site, que grava o disparo feito pelo painel.

> [!IMPORTANT]
> `hora` igual à padrão (`03:00` em `diario`, `04:00` no dia 1 em `mensal`) gera a expressão padrão e não conta como agenda própria: a tarefa roda no tick da frequência, qualquer que seja a hora dele no crontab.

> [!WARNING]
> "Disparar agora" e `tarefa=<id>` ignoram a agenda, mas gravam `ultimo_disparo`. Uma tarefa `diario` sem agenda própria disparada à mão às 22:00 não roda no tick das 03:00; volta no dia seguinte. Com agenda própria isso não acontece.

### Execuções simultâneas

Cada tarefa roda sob uma trava própria, no tick, em `tarefa=<id>` e no painel. Se a execução anterior ainda está em curso, a nova é ignorada e o log registra `[ignorada]`.

- **MySQL e MariaDB:** `GET_LOCK`, com o nome do banco e o `id` da tarefa no nome da trava. A trava fica numa conexão própria, com as mesmas credenciais, aberta só para isso. A tarefa pode fechar e reabrir a conexão comum. Cada tarefa em execução usa, portanto, uma conexão a mais: o usuário do banco precisa de pelo menos duas simultâneas (`max_user_connections`), além das que o site usa.
- **SQLite, ou contexto distribuído do banco ativo no processo:** arquivo com `flock` em `gestor/temp/cron-travas/`. O cron de uma instalação distribuída com MySQL ou MariaDB usa `GET_LOCK`, como qualquer outra.

A trava não tem prazo de expiração, por decisão: ela dura enquanto o processo vive, porque expirá-la permitiria duas execuções juntas. Se o processo morre, o banco ou o sistema operacional a libera, com uma exceção: um processo filho que a tarefa deixou rodando pode herdar a conexão e segurar a trava até sair ou, em MySQL e MariaDB, por até 24 horas.

> [!WARNING]
> **Limitação conhecida:** um processo vivo e preso segura a tarefa por tempo indeterminado. Cada tick registra só `[ignorada]` no log e o painel não dá alarme. Dê limite de tempo às esperas de rede da tarefa.

Se a trava não pode ser obtida por falha (conexão recusada, por exemplo), a tarefa não roda. O painel mostra o status `erro` e a causa; `ultimo_disparo` não muda e a tarefa continua devida. O código `1226` indica limite de conexões do usuário do banco. Se a falha é ao reler o último disparo, a tarefa também não roda, mas o erro fica só no log da engine.

Se a gravação do resultado falha, o log registra o erro e o tick segue para as outras tarefas. A tarefa rodou, mas como o disparo não foi gravado ela pode rodar de novo no próximo tick.

Se a trava cai durante a execução (conexão encerrada pelo servidor, por exemplo), a tarefa termina, `sucesso` vira `aviso` e o log avisa que outra execução pode ter ocorrido ao mesmo tempo.

O painel `admin-cron` só **infere** se há agendador: se alguma tarefa ativa rodou nas últimas 24 horas.

Para compatibilidade, cada tick também dispara o hook `cron.<frequencia>` ([hooks](../../concepts/hooks.md)).

## Funções auxiliares

- `cron_frequencias_validas()`, `cron_status_validos()`: os vocabulários.
- `cron_expressao_valida($e)`: só a forma (cinco campos com dígitos e `* , - /`), não se os valores fazem sentido.
- `cron_expressao_declarada($tarefa, $frequencia)`: a expressão final, ou `null` se inválida.
- `cron_tarefa_devida($tarefa, $agora, $ultimoDisparo, $tick)`: se a tarefa deve rodar e o motivo; `cron_tarefa_agenda_propria($tarefa)`: se a expressão difere da padrão.
- `cron_expressao_corresponde($expressao, $timestamp)`, `cron_expressao_ocorrencia_entre($expressao, $inicio, $fim)`: avaliam a expressão. Com dia do mês e dia da semana restritos, basta um deles.
- `cron_tarefa_executar_com_trava($tarefa, $opcoes)`: executa sob a trava; `null` é trava ocupada e `false`, nada devido.
- `cron_tarefas_carregar($frequencia, $tarefaId, $todas, $campos)`: lê `cron_tarefas` (sem as excluídas; sem as pausadas, a menos que `$todas`).

**Auxiliares internos** (usados pelas funções acima; raramente chamados direto): `cron_callback_preparar()`, `cron_tarefa_executar_callback()`, `cron_tarefa_registrar()`, `cron_tarefa_registrar_nao_executada()`, `cron_gravar_protegido()`, `cron_tarefa_atendida_por_outro()`, `cron_tarefa_expressao_efetiva()`, `cron_tarefa_ultimo_disparo()`, `cron_ultimo_disparo_timestamp()`, `cron_tarefas_do_tick()`, `cron_frequencia_periodo()`, `cron_campo_corresponde()`, `cron_campo_valores()`, `cron_trava_adquirir()`, `cron_trava_liberar()`, `cron_trava_registrar_liberacao()`, `cron_trava_nome()`, `cron_trava_diretorio()`, `cron_trava_conectar()`, `cron_trava_sessao_longa()`, `cron_trava_desconectar()`, `cron_trava_valor()`, `cron_trava_mantida()`, `cron_banco_sessao_longa()`, `cron_log_gravar()`, `cron_distribuido_renovar()`.

## Funções

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/cron.php` por `c2f docs:extract` — 38 funções. Não edite dentro deste bloco.

- `cron_frequencias_validas()` — [linha 24](../../../../../gestor/bibliotecas/cron.php#L24)
  Frequências aceitas no despacho e na chave "cron" dos manifestos de módulo.
- `cron_status_validos()` — [linha 31](../../../../../gestor/bibliotecas/cron.php#L31)
  Resultados possíveis de uma execução.
- `cron_expressao_valida(string $expressao): bool` — [linha 45](../../../../../gestor/bibliotecas/cron.php#L45)
  Valida a FORMA de uma expressão cron de 5 campos.
- `cron_expressao_padrao(string $frequencia): string|null` — [linha 60](../../../../../gestor/bibliotecas/cron.php#L60)
  Expressão cron padrão de cada janela, usada quando a tarefa não declara uma.
  Retorno: null para 'customizado', que não tem forma derivável.
- `cron_expressao_declarada(array $tarefa, string $frequencia): string|null` — [linha 85](../../../../../gestor/bibliotecas/cron.php#L85)
  Resolve a expressão cron de 5 campos de uma tarefa declarada.
  Retorno: null quando a declaração é inválida.
- `cron_callback_preparar(array $tarefa): string|null` — [linha 126](../../../../../gestor/bibliotecas/cron.php#L126)
  Garante que o callback declarado exista antes de invocá-lo.
  Parâmetros:
  - `$tarefa`: Linha de cron_tarefas.
  Retorno: Mensagem de erro, ou null quando o callback está disponível.
- `cron_banco_sessao_longa(int $segundos = 28800): bool` — [linha 162](../../../../../gestor/bibliotecas/cron.php#L162)
  REQ-386: eleva o `wait_timeout` da sessão do cron.
  Retorno: true quando a sessão foi ajustada.
- `cron_log_gravar(string $arquivo, string $linha): bool` — [linha 184](../../../../../gestor/bibliotecas/cron.php#L184)
  REQ-386: acrescenta uma linha ao log da engine, sem reler o arquivo.
- `cron_distribuido_renovar(): bool|null` — [linha 195](../../../../../gestor/bibliotecas/cron.php#L195)
  REQ-386: renova o estado da conta distribuída no fim do tick, fora de qualquer trava de tarefa.
  Retorno: null: nada a renovar; false: o Central não respondeu (o estado anterior continua valendo).
- `cron_tarefa_executar(array $tarefa): array{status: string, duracao: int, log: string}` — [linha 221](../../../../../gestor/bibliotecas/cron.php#L221)
  Executa uma tarefa e devolve o resultado normalizado.
  Parâmetros:
  - `$tarefa`: Linha de cron_tarefas.
- `cron_tarefa_executar_callback(array $tarefa): array{status: string, duracao: int, log: string}` — [linha 237](../../../../../gestor/bibliotecas/cron.php#L237)
  Corpo de cron_tarefa_executar(): contratação, callback e captura da saída.
  Parâmetros:
  - `$tarefa`: Linha de cron_tarefas.
- `cron_tarefa_registrar(string $id, string $status, int $duracaoMs, string $log, int|null $disparo = null): bool` — [linha 306](../../../../../gestor/bibliotecas/cron.php#L306)
  Persiste o resultado da execução na própria linha da tarefa.
  Parâmetros:
  - `$disparo`: Timestamp (relógio do PHP) do início da execução; null = agora.
  Retorno: false quando o UPDATE falhou (REQ-386).
- `cron_tarefa_registrar_nao_executada(string $id, string $log): bool` — [linha 337](../../../../../gestor/bibliotecas/cron.php#L337)
  REQ-442: registra que a tarefa NÃO rodou por falha da trava, para o painel mostrar a causa.
- `cron_gravar_protegido(callable $gravar): bool` — [linha 352](../../../../../gestor/bibliotecas/cron.php#L352)
  REQ-442: grava sem deixar uma falha de conexão interromper o tick.
  Parâmetros:
  - `$gravar`: Devolve bool.
  Retorno: false quando nada foi gravado.
- `cron_tarefas_carregar(string|null $frequencia = null, string|null $tarefaId = null, bool $todas = false, array $campos = null): array` — [linha 372](../../../../../gestor/bibliotecas/cron.php#L372)
  Carrega as tarefas elegíveis do banco.
  Parâmetros:
  - `$frequencia`: Janela do tick; null quando o alvo é uma tarefa específica.
  - `$tarefaId`: Disparo avulso, que ignora a janela mas não o estado ativo.
  - `$todas`: Listagem administrativa: traz inclusive as pausadas.
  - `$campos`: Colunas desejadas; o padrão cobre o despacho.
- `cron_campo_corresponde(string $campo, int $valor, int $minimo, int $maximo, bool $diaSemana = false): bool|null` — [linha 412](../../../../../gestor/bibliotecas/cron.php#L412)
  Testa um campo de expressão cron contra um valor.
  Parâmetros:
  - `$diaSemana`: Trata 7 como domingo (0).
  Retorno: null quando o campo é inválido.
- `cron_expressao_corresponde(string $expressao, int $timestamp): bool|null` — [linha 453](../../../../../gestor/bibliotecas/cron.php#L453)
  A expressão cron de 5 campos casa com o minuto do timestamp (hora local do PHP)?
  Retorno: null para expressão inválida.
- `cron_frequencia_periodo(string $frequencia): int` — [linha 479](../../../../../gestor/bibliotecas/cron.php#L479)
  Período de cada frequência, em segundos: limite do retroativo da agenda e, nas tarefas sem agenda própria, base da proteção contra disparo duplo no mesmo período.
- `cron_tarefa_expressao_efetiva(array $tarefa): string|null` — [linha 496](../../../../../gestor/bibliotecas/cron.php#L496)
  Expressão efetiva de uma linha de cron_tarefas: `expressao_cron` gravada, senão a padrão da frequência (o compilador já converte `hora`/`dia` do manifesto em `expressao_cron`).
- `cron_tarefa_agenda_propria(array $tarefa): bool` — [linha 511](../../../../../gestor/bibliotecas/cron.php#L511)
  A tarefa tem agenda própria (expressão diferente da padrão da frequência, ou 'customizado')?
- `cron_campo_valores($campo, $minimo, $maximo, $diaSemana = false): array<int,bool>|null` — [linha 524](../../../../../gestor/bibliotecas/cron.php#L524)
  Conjunto de valores aceitos por um campo de expressão cron.
- `cron_expressao_ocorrencia_entre(string $expressao, int $inicioExclusivo, int $fim): int|null` — [linha 545](../../../../../gestor/bibliotecas/cron.php#L545)
  Última ocorrência da expressão no intervalo (inicio, fim], em hora local do PHP.
- `cron_tarefa_devida(array $tarefa, int $agora, int|null $ultimoDisparo = null, string|null $tick = null): array{devida:bool,motivo:string,ocorrencia:?int}` — [linha 606](../../../../../gestor/bibliotecas/cron.php#L606)
  Decide se a tarefa está devida neste tick (semântica de recuperação).
  Parâmetros:
  - `$tarefa`: Linha de cron_tarefas (frequencia, expressao_cron).
  - `$agora`: Timestamp do tick.
  - `$ultimoDisparo`: Timestamp do último disparo (null = nunca).
  - `$tick`: Frequência do tick em curso (null = a da própria tarefa).
- `cron_tarefas_do_tick(string $tick, array $tarefas): array` — [linha 658](../../../../../gestor/bibliotecas/cron.php#L658)
  Tarefas que o tick de uma frequência avalia.
  Parâmetros:
  - `$tarefas`: Linhas ativas (todas, ou só as da frequência).
- `cron_ultimo_disparo_timestamp(string|null $ultimoDisparo): int|null` — [linha 675](../../../../../gestor/bibliotecas/cron.php#L675)
  Converte `ultimo_disparo` (DATETIME gravado pelo relógio do PHP) em timestamp.
- `cron_tarefa_ultimo_disparo(string $tarefaId): int|null` — [linha 693](../../../../../gestor/bibliotecas/cron.php#L693)
  Relê `ultimo_disparo` da tarefa (usado sob a trava, para não repetir o que outro tick acabou de executar).
  Retorno: null quando a tarefa nunca foi executada.
- `cron_trava_nome(string $banco, string $tarefaId): string` — [linha 713](../../../../../gestor/bibliotecas/cron.php#L713)
  Nome da trava MySQL: `c2f.cron.` + 40 hex de SHA-256(banco|id) = 49 caracteres (limite 64). O banco no nome separa instalações que dividem o mesmo servidor MySQL.
  Parâmetros:
  - `$banco`: Nome do banco (DATABASE()).
- `cron_trava_diretorio(): string` — [linha 723](../../../../../gestor/bibliotecas/cron.php#L723)
  Pasta dos arquivos de trava: `temp/cron-travas/` do gestor (fora do Git); cai para `logs/` e, em último caso, para o temp do sistema.
- `cron_trava_conectar(string|null &$causa = null): mysqli|callable|null` — [linha 748](../../../../../gestor/bibliotecas/cron.php#L748)
  REQ-442: abre a conexão que guarda a trava GET_LOCK, separada de `$_BANCO['conexao']`.
  Parâmetros:
  - `$causa`: Saída: classe e código do erro quando a conexão não abre.
  Retorno: null quando não foi possível abrir a conexão.
- `cron_trava_sessao_longa(mysqli|callable $conexao): bool` — [linha 788](../../../../../gestor/bibliotecas/cron.php#L788)
  REQ-442: eleva o `wait_timeout` da conexão da trava.
- `cron_trava_desconectar(mixed $conexao): void` — [linha 806](../../../../../gestor/bibliotecas/cron.php#L806)
  Fecha a conexão da trava, mesmo que ela já tenha caído ou nem chegado a abrir.
- `cron_trava_valor(mysqli|callable $conexao, string $sql): string|null` — [linha 822](../../../../../gestor/bibliotecas/cron.php#L822)
  Primeira coluna da primeira linha, lida pela conexão da trava.
  Retorno: null para falha da consulta ou valor NULL.
- `cron_trava_mantida(array $trava): bool` — [linha 843](../../../../../gestor/bibliotecas/cron.php#L843)
  REQ-442: a trava ainda é deste processo?
- `cron_trava_adquirir(string $tarefaId, string|null $driver = null, string|null $diretorio = null, string|null &$motivo = null, string|null &$causa = null): array|null` — [linha 864](../../../../../gestor/bibliotecas/cron.php#L864)
  Tenta adquirir a trava exclusiva da tarefa, sem esperar.
  Parâmetros:
  - `$driver`: 'mysql', 'arquivo' ou null (detecta).
  - `$diretorio`: Pasta do arquivo de trava; padrão cron_trava_diretorio().
  - `$motivo`: Saída, quando não adquirida: 'ocupada', 'banco' ou 'arquivo'.
  - `$causa`: Saída: classe e código do erro da conexão da trava, quando houver.
  Retorno: Trava adquirida, ou null quando não foi possível (ver $motivo).
- `cron_trava_liberar(array|null &$trava): void` — [linha 924](../../../../../gestor/bibliotecas/cron.php#L924)
  Libera a trava. Idempotente: pode ser chamada no finally e de novo no shutdown.
- `cron_trava_registrar_liberacao(array $trava): void` — [linha 947](../../../../../gestor/bibliotecas/cron.php#L947)
  Garante a liberação mesmo em erro fatal (o finally não roda após um fatal).
- `cron_tarefa_atendida_por_outro(array $tarefa): bool` — [linha 969](../../../../../gestor/bibliotecas/cron.php#L969)
  REQ-442: outro processo executou a tarefa depois que esta linha foi lida, e nada mais está devido?
  Parâmetros:
  - `$tarefa`: Linha de cron_tarefas; sem a chave `ultimo_disparo` não há o que comparar.
- `cron_tarefa_executar_com_trava(array $tarefa, array $opcoes = Array()): array|null|false` — [linha 998](../../../../../gestor/bibliotecas/cron.php#L998)
  Executa a tarefa sob a trava anti-sobreposição.
  Parâmetros:
  - `$opcoes`: driver/diretorio da trava (testes) e verificar.
  Retorno: Resultado (com 'inicio'), null se a trava está ocupada, false se a

<!-- c2f:extract:end -->

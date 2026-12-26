<?php

declare(strict_types=1);

/**
 * REQ-442 / BATCH-452 (BL-021) — um processo do cron, com a biblioteca e o banco reais.
 *
 * Uso: C2F_REQ442_BANCO=<json> php cron-req442-processo.php <pasta> <agora> <duracao-ms> [modo]
 *
 * O banco vem por ambiente: a senha na linha de comando apareceria em `ps`.
 *
 * Lê a tarefa, avisa em `<pasta>/pronto-<pid>`, espera `<pasta>/largada` e percorre o mesmo caminho da engine:
 * trava, reconferência da agenda e gravação do resultado. `agora` é o relógio do início do tick; cada execução do
 * callback deixa `inicio` e `fim` em `<pasta>/execucoes.log`. Responde JSON.
 *
 * Modos: `reabrir` fecha e reabre a conexão comum no callback; `derrubar` encerra no servidor a conexão que guarda
 * a trava; `sem-conexao` troca a senha antes da trava, depois de a conexão comum já estar aberta.
 */

[, $pasta, $agora, $duracao] = $argv;
$modo = $argv[4] ?? '';
$agora = (int)$agora;

$gestor = dirname(__DIR__, 2) . '/gestor/';
$_GESTOR = ['ROOT_PATH' => $pasta . '/', 'bibliotecas-path' => $gestor . 'bibliotecas/'];
$_BANCO = json_decode((string)getenv('C2F_REQ442_BANCO'), true, 512, JSON_THROW_ON_ERROR);
if (!empty($_BANCO['porta'])) ini_set('mysqli.default_port', (string)$_BANCO['porta']);

require $gestor . 'bibliotecas/banco.php';
require $gestor . 'bibliotecas/cron.php';

function req442_callback($parametros = [])
{
    global $pasta, $duracao, $modo, $_BANCO;
    cron_log_gravar($pasta . '/execucoes.log', 'inicio ' . getmypid());
    if ($modo === 'reabrir') {
        banco_fechar_conexao();
        banco_sql('SELECT 1');
    }
    if ($modo === 'derrubar') {
        $nome = cron_trava_nome($_BANCO['nome'], 'req442');
        banco_query('KILL ' . (int)banco_sql("SELECT IS_USED_LOCK('$nome')")[0][0]);
    }
    file_put_contents($pasta . '/dentro', '1');
    usleep((int)$duracao * 1000);
    cron_log_gravar($pasta . '/execucoes.log', 'fim ' . getmypid());
    return ['status' => 'sucesso', 'log' => 'ok'];
}

// Como a engine: a sessão comum é elevada antes das tarefas, em MySQL e em MariaDB.
if ($_BANCO['tipo'] === 'mysqli' && !cron_banco_sessao_longa()) exit(4);

$tarefa = cron_tarefas_carregar(null, 'req442')[0];
file_put_contents($pasta . '/pronto-' . getmypid(), '1');
for ($i = 0; !is_file($pasta . '/largada'); $i++) {
    if ($i > 3000) exit(3);
    usleep(10000);
    clearstatcache();
}
if ($modo === 'sem-conexao') $_BANCO['senha'] = 'senha-errada-req442';

$tick = (string)$tarefa['frequencia'];
$resultado = cron_tarefa_executar_com_trava($tarefa, [
    'registrar' => true,
    'verificar' => fn($t) => cron_tarefa_devida($t, $agora, cron_tarefa_ultimo_disparo($t['id']), $tick)['devida'],
]);

echo json_encode(['resultado' => $resultado]);

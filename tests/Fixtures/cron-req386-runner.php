<?php

declare(strict_types=1);

/**
 * REQ-386 / BATCH-396 — cenários do cron que precisam de processo próprio: MySQL simulado (as funções
 * `banco_*` são dublês), memória da conta distribuída zerada e escrita concorrente do log.
 *
 * Uso: php cron-req386-runner.php <cenario> [argumentos]. Responde JSON.
 */

$gestor = dirname(__DIR__, 2) . '/gestor/';
$cenario = $argv[1] ?? '';

// ===== Log: um processo escritor =====

if ($cenario === 'log') {
    require $gestor . 'bibliotecas/cron.php';
    [, , $arquivo, $escritor, $linhas] = $argv;
    for ($i = 0; $i < (int)$linhas; $i++) {
        if (!cron_log_gravar($arquivo, $escritor . ':' . $i . ':' . str_repeat('x', 300) . ':fim')) exit(1);
    }
    exit(0);
}

// ===== Conta distribuída vencida durante a tarefa =====

if ($cenario === 'conta') {
    $GLOBALS['_GESTOR'] = ['ROOT_PATH' => $gestor, 'bibliotecas-path' => $gestor . 'bibliotecas/', 'modulos-path' => sys_get_temp_dir() . '/c2f-req386-sem-modulos/'];
    $GLOBALS['_BANCO'] = ['tipo' => 'sqlite'];
    $GLOBALS['_CONFIG'] = ['modulo-distribuido' => ['app-id' => 'req386-app', 'secret' => 'segredo-386',
        'central-url' => 'https://central.example', 'confirmacao-origem' => false]];
    require $gestor . 'bibliotecas/banco.php';
    require $gestor . 'bibliotecas/modulo-distribuido.php';
    require $gestor . 'bibliotecas/cron.php';

    [, , $semente, $resposta] = $argv;
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
    if ($semente !== 'sem-estado') {
        $pdo->prepare('INSERT INTO distributed_exchanges VALUES (?,?,?,?,1)')->execute([hash('sha256', 'conta|req386-app'), 'conta',
            json_encode(['estado' => 'ativo', 'modulos' => ['scheduling'], 'ativados' => ['scheduling'], 'conhecido' => true,
                'valido_ate' => $semente === 'vencido' ? time() - 5 : time() + 300]), time() + 1000]);
    }

    $saida = ['chamadas' => 0, 'timeouts' => []];
    $GLOBALS['req386_opcoes'] = ['pdo' => $pdo, 'transporte' => function ($url, $corpo, $cabecalhos, $timeout) use (&$saida, $resposta) {
        $saida['chamadas']++;
        $saida['timeouts'][] = $timeout;
        if ($resposta === 'timeout') return false;
        $body = json_encode(['estado' => 'ativo', 'modulos' => ['scheduling', 'orders'], 'modulo' => '_conta', 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))]);
        return json_encode(['status' => 'success', 'data' => ['body' => base64_encode($body), 'signature' => modulo_distribuido_assinar($body, 'segredo-386')]]);
    }];

    function req386_callback_conta($parametros = [])
    {
        $GLOBALS['req386_conta'] = modulo_distribuido_conta_local($GLOBALS['req386_opcoes']);
        return ['status' => 'sucesso', 'log' => 'ok'];
    }

    $r = cron_tarefa_executar(['id' => 't', 'funcao_callback' => 'req386_callback_conta']);
    $saida['status'] = $r['status'];
    $saida['modulos_na_tarefa'] = $GLOBALS['req386_conta']['modulos'];
    $saida['sem_rede_depois'] = $GLOBALS['_MODULO_DISTRIBUIDO_CONTA_SEM_REDE'];
    // Pela verificação de contratação: módulo distribuído do plano roda; fora do plano, não.
    $raiz = sys_get_temp_dir() . '/c2f-req386-' . bin2hex(random_bytes(5)) . '/';
    foreach (['scheduling', 'fora-do-plano'] as $modulo) {
        mkdir($raiz . $modulo, 0777, true);
        file_put_contents($raiz . $modulo . '/' . $modulo . '.json', json_encode(['scope' => 'distributed-execution']));
    }
    $GLOBALS['_GESTOR']['modulos-path'] = $raiz;
    foreach (['scheduling', 'fora-do-plano'] as $modulo) {
        $saida['contratacao'][$modulo] = cron_tarefa_executar(['id' => 't', 'modulo' => $modulo, 'funcao_callback' => 'req386_callback_conta'])['status'];
        unlink($raiz . $modulo . '/' . $modulo . '.json');
        rmdir($raiz . $modulo);
    }
    rmdir($raiz);
    $saida['chamadas_na_tarefa'] = $saida['chamadas'];
    $saida['renovou'] = modulo_distribuido_conta_renovar($GLOBALS['req386_opcoes']);
    $saida['modulos_depois'] = modulo_distribuido_conta_local($GLOBALS['req386_opcoes'])['modulos'];
    $saida['de_novo'] = cron_distribuido_renovar();
    echo json_encode($saida);
    exit(0);
}

// ===== MySQL simulado =====

// Condicional: sem isto o PHP as declararia antes do cenário 'conta', que usa a biblioteca real.
if ($cenario !== 'conta') {
    /** Respostas do servidor, por trecho da consulta: 'falha' é a consulta que devolve false/NULL. */
    $GLOBALS['req386_mysql'] = ['lock' => '1', 'update' => true, 'database' => 'base', 'sessao' => 'ok', 'consultas' => [], 'campos' => []];

    function banco_escape_field($v)
    {
        return addslashes((string)$v);
    }

    function banco_query($sql)
    {
        $GLOBALS['req386_mysql']['consultas'][] = $sql;
        return true;
    }

    function banco_sql($sql)
    {
        $m = &$GLOBALS['req386_mysql'];
        $m['consultas'][] = $sql;
        if (str_contains($sql, 'wait_timeout') && $m['sessao'] === 'falha') throw new RuntimeException('recusado', 1231);
        if (str_contains($sql, 'DATABASE()')) return $m['database'] === 'falha' ? null : [['banco' => $m['database']]];
        if (str_contains($sql, 'GET_LOCK')) return $m['lock'] === 'falha' ? null : [['adquirida' => $m['lock'] === 'nulo' ? null : $m['lock']]];
        return [['liberada' => '1']];
    }

    function banco_update_campo($nome, $valor, $sem_aspas = false, $escapar = true)
    {
        $GLOBALS['req386_mysql']['campos'][$nome] = $valor;
    }

    function banco_update_executar($tabela, $extra = '')
    {
        $GLOBALS['req386_mysql']['consultas'][] = 'UPDATE ' . $tabela;
        return $GLOBALS['req386_mysql']['update'];
    }

    function req386_callback($parametros = [])
    {
        $GLOBALS['req386_rodou'] = true;
        return ['status' => 'sucesso', 'log' => 'ok'];
    }
}

$GLOBALS['_BANCO'] = ['tipo' => 'mysqli'];
// REQ-442: a trava usa conexão própria; aqui ela responde pelo mesmo servidor simulado.
$GLOBALS['_GESTOR'] = ['cron-trava-consulta' => function ($sql) {
    $linhas = banco_sql($sql);
    return is_array($linhas) ? reset($linhas[0]) : false;
}];
require $gestor . 'bibliotecas/cron.php';

if ($cenario === 'sessao') {
    $ajustou = cron_banco_sessao_longa();
    echo json_encode(['ajustou' => $ajustou, 'consultas' => $GLOBALS['req386_mysql']['consultas'], 'pdo' => $_BANCO['sessao-wait-timeout'] ?? null]);
    exit(0);
}

if ($cenario === 'trava') {
    $GLOBALS['req386_mysql']['database'] = $argv[2];
    $GLOBALS['req386_mysql']['lock'] = $argv[3];
    $GLOBALS['req386_mysql']['update'] = ($argv[4] ?? 'ok') === 'ok';
    $GLOBALS['req386_mysql']['sessao'] = $argv[5] ?? 'ok';
    $GLOBALS['req386_rodou'] = false;
    $r = cron_tarefa_executar_com_trava(['id' => 't', 'funcao_callback' => 'req386_callback'], ['registrar' => true]);
    echo json_encode(['resultado' => $r, 'rodou' => $GLOBALS['req386_rodou'], 'consultas' => $GLOBALS['req386_mysql']['consultas'],
        'campos' => $GLOBALS['req386_mysql']['campos']]);
    exit(0);
}

fwrite(STDERR, "cenario desconhecido\n");
exit(2);

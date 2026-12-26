<?php

/**
 * REQ-442 / BATCH-452 — config.php mínimo para rodar o gestor/cron.php real numa pasta de teste.
 *
 * C2F_REQ442_GESTOR: pasta gestor/ do repositório. C2F_REQ442_BANCO: conexão, em JSON.
 * C2F_REQ442_MODO `perder-vaga`: a primeira tarefa solta a conexão comum e outra sessão do mesmo usuário toma a
 * vaga, que só é devolvida depois da tentativa de gravação.
 */

$gestorReq442 = getenv('C2F_REQ442_GESTOR') . '/';
$_GESTOR = ['ROOT_PATH' => __DIR__ . '/', 'bibliotecas-path' => $gestorReq442 . 'bibliotecas/'];
$_BANCO = json_decode((string)getenv('C2F_REQ442_BANCO'), true, 512, JSON_THROW_ON_ERROR);
ini_set('mysqli.default_port', (string)$_BANCO['porta']);
ini_set('display_errors', 'stderr');

require $gestorReq442 . 'bibliotecas/banco.php';

function hook_do_action($namespace, $evento)
{
}

// A outra sessão devolve a vaga quando a engine escreve que não conseguiu gravar.
$GLOBALS['req442_intrusa'] = null;
ob_start(function ($saida) {
    if ($GLOBALS['req442_intrusa'] && str_contains($saida, 'nao foi gravado')) {
        mysqli_close($GLOBALS['req442_intrusa']);
        $GLOBALS['req442_intrusa'] = null;
    }
    return $saida;
}, 1);

function req442_callback($parametros = [])
{
    global $_BANCO;
    cron_log_gravar(__DIR__ . '/execucoes.log', 'a');
    if (getenv('C2F_REQ442_MODO') === 'perder-vaga') {
        mysqli_close($_BANCO['conexao']);
        unset($_BANCO['conexao']);
        $GLOBALS['req442_intrusa'] = new mysqli($_BANCO['host'], $_BANCO['usuario'], $_BANCO['senha'], $_BANCO['nome'], $_BANCO['porta']);
    }
    return ['status' => 'sucesso', 'log' => 'ok'];
}

function req442_segunda($parametros = [])
{
    cron_log_gravar(__DIR__ . '/execucoes.log', 'b');
    return ['status' => 'sucesso', 'log' => 'ok'];
}

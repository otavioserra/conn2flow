<?php
// REQ-424: criação do token CSRF com sessão e banco dublados. Uso: php token.php <cenário>. Processo isolado, sem banco real.
error_reporting(E_ALL);
$cenario = $argv[1];
$_GESTOR = ['session-id' => 'sessao-ficticia'];
$_BANCO = ['tipo' => $cenario === 'sqlite' ? 'sqlite' : 'mysqli', 'nome' => $argv[2] ?? 'banco_a'];
$sessao = $cenario === 'existente' ? ['csrf_token' => 'token-existente'] : [];
$sql = $gravados = [];
function existe($v) { return !empty($v); }
function banco_escape_field($v) { return addslashes((string)$v); }
$leituras = 0;
function gestor_sessao_variavel($k, $v = null) {
    global $sessao, $gravados, $cenario, $leituras;
    if ($v === null) {
        $lido = $sessao[$k] ?? '';
        // Outra aba grava logo depois da primeira leitura desta.
        if ($cenario === 'corrida' && ++$leituras === 1) $sessao[$k] = 'token-da-outra-aba';
        return $lido;
    }
    if ($cenario === 'falha-ao-gravar') throw new RuntimeException('gravação');
    $gravados[] = $v;
    return $sessao[$k] = $v;
}
function banco_sql($q) {
    global $sql, $cenario;
    $sql[] = $q;
    if (str_contains($q, 'GET_LOCK')) {
        if ($cenario === 'erro-na-trava') throw new RuntimeException('trava');
        return [[$cenario === 'trava-ocupada' ? '0' : '1']];
    }
    if (str_contains($q, 'sessoes_variaveis')) return $cenario === 'linha-duplicada' ? [['"token-da-outra-linha"']] : null;
    return null;
}
require dirname(__DIR__, 3) . '/gestor/bibliotecas/seguranca.php';
$token = $erro = null;
try { $token = gestor_csrf_token(); } catch (RuntimeException $e) { $erro = $e->getMessage(); }
echo json_encode(['token' => $token, 'erro' => $erro, 'gravados' => $gravados, 'sql' => $sql]);

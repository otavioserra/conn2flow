<?php
/**
 * REQ-356 / BL-073 — arnês do servidor MCP (`/_api/mcp/`), executado num processo à parte (as respostas
 * chamam `exit`).
 *
 * Reaproveita `ApiCrudHarness.php`: SQLite em memória com as funções reais de SQL do banco.php e o motor
 * api-crud real (o `gestor_acesso()` é o simulado do arnês, guiado por API_CRUD_NEGADOS). Carrega também
 * `usuario.php` (escopos reais), `api.php` (sem autorun) e `api-mcp.php`.
 *
 * O cenário (script gerado pelo teste) define a identidade com `mcp_token($auth)` e chama
 * `mcp_http($mensagem, $cabecalhos, $metodo)` — ou chama funções direto e põe o resultado em
 * `$GLOBALS['saida']`. No fim, uma linha JSON: http, corpo da resposta, log e avisos do PHP.
 */

define('SDD_NO_AUTORUN', true);

// Antes do arnês do CRUD: o shutdown dele apaga o arquivo de log, e este precisa lê-lo primeiro.
register_shutdown_function(function () {
    foreach ($GLOBALS['ao_final'] ?? [] as $gancho) $gancho();
    $corpo = '';
    while (ob_get_level() > 0) $corpo = ob_get_clean() . $corpo;
    echo json_encode([
        'http' => (int)http_response_code(),
        'corpo' => $corpo,
        'log' => (string)@file_get_contents($GLOBALS['log_arquivo']),
        'avisos' => $GLOBALS['avisos'] ?? [],
        'saida' => $GLOBALS['saida'] ?? null,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
});

require __DIR__ . '/ApiCrudHarness.php';

$_GESTOR['ROOT_PATH'] = $raiz;
$_GESTOR['caminho'] = ['_api', 'mcp'];
$_GESTOR['url-full-http'] = 'https://site.test/';
$_GESTOR['api-auth-cache'] = [];
$_CONFIG = ['api' => ['cors-origins' => ['https://painel.test']]];
$GLOBALS['modulos_central'] = [];

if (!function_exists('gestor_incluir_biblioteca')) {
    function gestor_incluir_biblioteca($nome) {}
}
function modulo_distribuido_exige_contexto_central($modulo): bool {
    return in_array($modulo, $GLOBALS['modulos_central'], true);
}

$GLOBALS['pdo']->exec("ALTER TABLE modulos ADD COLUMN nome TEXT");
$GLOBALS['pdo']->exec("UPDATE modulos SET nome = id");
$GLOBALS['pdo']->exec("CREATE TABLE paginas (id_paginas INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT, nome TEXT, caminho TEXT, tipo TEXT, modulo TEXT, publisher_id TEXT, layout_id TEXT, language TEXT, status TEXT, versao INTEGER, data_modificacao TEXT, html TEXT, checksum TEXT)");

require $raiz . 'bibliotecas/usuario.php';

ob_start();
require $raiz . 'controladores/api/api.php';
require $raiz . 'controladores/api/api-mcp.php';
ob_end_clean();

/** Registra um callable que roda no fim do processo, antes da impressão (ex.: ler o banco depois do `exit`). */
function ao_final(callable $gancho): void {
    $GLOBALS['ao_final'][] = $gancho;
}

/** Identidade que o Bearer `c2f_pat_teste` "valida" (null = token inválido). */
function mcp_token(?array $auth, string $token = 'c2f_pat_teste'): void {
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    $GLOBALS['_GESTOR']['api-auth-cache'][hash('sha256', $token)] = $auth ?? false;
}

/** PAT granular (REQ-356) do usuário 7, perfil 3. */
function mcp_pat(array $escopos, int $id = 41): array {
    return ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => implode(' ', $escopos), 'api_token' => true, 'api_token_id' => $id, 'escopos_versao' => 2];
}

/** Atende uma requisição HTTP ao servidor MCP (encerra o processo). */
function mcp_http($mensagem, array $cabecalhos = [], string $metodo = 'POST'): void {
    $_SERVER['REQUEST_METHOD'] = $metodo;
    foreach ($cabecalhos as $nome => $valor) $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $nome))] = $valor;
    ob_start();
    api_mcp_handle(is_string($mensagem) ? $mensagem : json_encode($mensagem), 'mcp:read');
}

/** Atalho: tools/call. */
function mcp_chamar(string $ferramenta, array $argumentos = [], array $cabecalhos = []): void {
    mcp_http(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'tools/call', 'params' => ['name' => $ferramenta, 'arguments' => (object)$argumentos]], $cabecalhos);
}

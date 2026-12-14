<?php
/**
 * REQ-356 / BL-073 — arnês do ROTEADOR da API (`api_route_request`) para a rota `mcp` e para
 * `api_autorizar()`, num processo à parte. Banco simulado (o limite de requisições sempre passa).
 *
 * Cenário em JSON na variável API_MCP_ROTA_CENARIO: metodo, caminho, get, token, auth, cabecalhos,
 * chamada (`rota` ou `autorizar`), modulo e operacao (para `autorizar`).
 * Saída: uma linha JSON com http, corpo e log.
 */

define('SDD_NO_AUTORUN', true);

$cenario = json_decode((string)getenv('API_MCP_ROTA_CENARIO'), true) ?: [];

$_SERVER['REQUEST_METHOD'] = $cenario['metodo'] ?? 'GET';
$_GET = $cenario['get'] ?? [];
foreach (($cenario['cabecalhos'] ?? []) as $nome => $valor) $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $nome))] = $valor;
$token = (string)($cenario['token'] ?? '');
if ($token !== '') $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

$raiz = dirname(__DIR__, 2) . '/gestor/';
$_GESTOR = [
    'ROOT_PATH' => $raiz,
    'caminho' => $cenario['caminho'] ?? ['_api', 'mcp'],
    'linguagem-codigo' => 'pt-br',
    'url-full-http' => 'https://site.test/',
    'api-auth-cache' => $token !== '' ? [hash('sha256', $token) => $cenario['auth'] ?? false] : [],
];
$_CONFIG = ['api' => ['cors-origins' => []]];
$GLOBALS['cenario'] = $cenario;
$GLOBALS['acessos'] = [];

$GLOBALS['log_arquivo'] = tempnam(sys_get_temp_dir(), 'req356-mcp-rota-');
ini_set('error_log', $GLOBALS['log_arquivo']);

function gestor_incluir_biblioteca($biblioteca) {}
function gestor_variaveis($params) { return 'var:' . ($params['id'] ?? ''); }
function gestor_acesso($operacao = false, $modulo = false, $usuario = false) {
    $GLOBALS['acessos'][] = [$operacao, $modulo];
    return in_array($modulo, $GLOBALS['cenario']['modulos'] ?? [], true);
}
function modulo_distribuido_exige_contexto_central($modulo) { return false; }
function banco_select($params) { return []; }
function banco_escape_field($valor) { return addslashes((string)$valor); }
function banco_query($sql) { return true; }
function banco_sql($sql) { return [['request_count' => 1]]; }

require $raiz . 'bibliotecas/usuario.php';

register_shutdown_function(function () {
    $corpo = '';
    while (ob_get_level() > 0) $corpo = ob_get_clean() . $corpo;
    $log = (string)@file_get_contents($GLOBALS['log_arquivo']);
    @unlink($GLOBALS['log_arquivo']);
    echo json_encode(['http' => (int)http_response_code(), 'corpo' => $corpo, 'log' => $log, 'acessos' => $GLOBALS['acessos']], JSON_UNESCAPED_UNICODE);
});

ob_start();
require $raiz . 'controladores/api/api.php';
ob_end_clean();

ob_start();
if (($cenario['chamada'] ?? 'rota') === 'autorizar') {
    api_autorizar('mcp:read', $cenario['modulo'] ?? null, $cenario['operacao'] ?? false);
    api_response_success(['passou' => true]);
}
api_route_request();

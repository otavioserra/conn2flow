<?php
/**
 * REQ-356 — arnês do controlador da API (`api.php`) para os guardas de escopo, num processo à parte
 * (as respostas de erro chamam `exit`).
 *
 * O cenário chega em JSON pela variável de ambiente API_ESCOPOS_CENARIO:
 *  - metodo, caminho (lista de segmentos), get (query string), auth (identidade que o token
 *    "valida", ou null para token inválido), token (valor do Bearer; vazio = sem cabeçalho),
 *    modulos (módulos a que o perfil tem acesso), chamada (`rota`, `modulo` ou `privilegiado`).
 *
 * A saída é o envelope JSON da API seguida de uma linha `HTTP:<código>`. O motor api-crud e os hooks
 * são simulados: se o guarda deixar passar, o resultado é `{"passou": true}`.
 */

define('SDD_NO_AUTORUN', true);

$cenario = json_decode((string)getenv('API_ESCOPOS_CENARIO'), true) ?: [];
$GLOBALS['registros_log'] = [];

$_SERVER['REQUEST_METHOD'] = $cenario['metodo'] ?? 'GET';
$_GET = $cenario['get'] ?? [];
$token = (string)($cenario['token'] ?? '');
if ($token !== '') $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

$_GESTOR = [
    'caminho' => $cenario['caminho'] ?? ['_api', 'status'],
    'linguagem-codigo' => 'pt-br',
    'api-auth-cache' => $token !== '' ? [hash('sha256', $token) => $cenario['auth'] ?? false] : [],
];
$_CONFIG = ['api' => ['cors-origins' => []]];

// error_log vai para arquivo: o teste confere que nenhum token foi registrado.
$GLOBALS['log_arquivo'] = tempnam(sys_get_temp_dir(), 'req356-log-');
ini_set('error_log', $GLOBALS['log_arquivo']);

function gestor_incluir_biblioteca($biblioteca) {}
function gestor_variaveis($params) { return 'var:' . ($params['id'] ?? ''); }
function gestor_acesso($operacao = false, $modulo = false, $usuario = false) {
    return in_array($modulo, $GLOBALS['cenario']['modulos'] ?? [], true);
}
function modulo_distribuido_exige_contexto_central($modulo) { return false; }
function banco_select($params) { return []; }
function banco_escape_field($valor) { return addslashes((string)$valor); }
function api_crud_despachar($modulo, $acao, $metodo, $parametros, $corpo, $usuario, $if_match = null) {
    return ['code' => 200, 'dados' => ['passou' => true, 'modulo' => $modulo]];
}

$GLOBALS['cenario'] = $cenario;

require dirname(__DIR__, 2) . '/gestor/bibliotecas/usuario.php';

register_shutdown_function(function () {
    $log = (string)@file_get_contents($GLOBALS['log_arquivo']);
    @unlink($GLOBALS['log_arquivo']);
    echo "\nHTTP:" . (int)http_response_code() . "\nLOG:" . base64_encode($log) . "\n";
});

ob_start();
require dirname(__DIR__, 2) . '/gestor/controladores/api/api.php';
ob_end_clean();

switch ($cenario['chamada'] ?? 'rota') {
    case 'privilegiado':
        $auth = api_authenticate_privilegiado();
        api_response_success(['passou' => true]);
        break;
    case 'modulo':
        api_handle_modulo($cenario['caminho'][1] ?? '', $cenario['caminho'][2] ?? '');
        break;
    default:
        api_route_request();
}

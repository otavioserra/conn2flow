<?php
declare(strict_types=1);

/**
 * Processo auxiliar da REQ-434: `usuarios_perfis_ajax_previa()` real, com o formulário de edição, coletando os avisos do PHP.
 *
 * Uso: php PreviaPerfilReq434Processo.php '<json>'
 *   banco: `$_BANCO`; pasta: onde está o `.env`; modulos e operacoes: o que vem marcado no formulário de `editores`.
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

require dirname(__DIR__) . '/bootstrap.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_CONFIG = ['session-garbagetime' => 3600, 'session-lifetime' => 3600] + ($_CONFIG ?? []);
$modulo = 'usuarios-perfis';
$_GESTOR = ['AUTH_PATH_SERVER' => $pedido['pasta'] . '/', 'linguagem-codigo' => 'pt-br', 'languages' => ['pt-br', 'en'], 'session-id' => 'req434',
    'modulo' => $modulo, 'modulo-id' => $modulo, 'opcao' => 'editar', 'usuario-id' => 10, 'url-raiz' => '/', 'bibliotecas-dados' => ['hooks' => []]] + ($_GESTOR ?? []);
$_GESTOR['variaveis'] = ['interface' => ['nenhuma' => ''], $modulo => ['nenhuma' => ''], '_global_' => ['nenhuma' => '']];
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';
if (!function_exists('gestor_usuario')) {
    function gestor_usuario() { return ['id_usuarios' => 10]; }
}
if (!function_exists('hook_apply_filters')) {
    function hook_apply_filters(string $ns, string $evento, mixed $valor, mixed ...$args): mixed { return $valor; }
    function hook_has_actions(string $ns, string $evento): bool { return false; }
}
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/interface.php';
$pasta = CONN2FLOW_GESTOR_ROOT . "/modulos/$modulo";
eval('?>' . str_replace(['__DIR__', "\nusuarios_perfis_start();"], [var_export($pasta, true), ''], str_replace("\r", '', (string)file_get_contents("$pasta/$modulo.php"))));
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autoridade-administrativa.php';
banco_conectar();

$avisos = [];
set_error_handler(static function (int $nivel, string $mensagem, string $arquivo, int $linha) use (&$avisos): bool {
    if (error_reporting() & $nivel) $avisos[] = "$mensagem (linha $linha)";
    return true;
});

$_SERVER['REQUEST_METHOD'] = 'POST';
$_GESTOR['modulo-registro-id'] = 'editores';
$_REQUEST = ['nome' => 'Editores', '_gestor-registro-id' => 'editores', 'perfil_versao' => usuarios_perfis_versao('editores')];
foreach (['modulo' => ['modulos', 'modulos'], 'operacao' => ['operacoes', 'modulos-operacoes']] as $campo => [$lista, $total]) {
    foreach ($pedido[$lista] as $i => $valor) $_REQUEST[$campo . '-' . ($i + 1)] = $valor;
    gestor_sessao_variavel("$modulo-editar#editores#total-$total", count($pedido[$lista]) + 1);
}
$_POST = $_REQUEST;

usuarios_perfis_ajax_previa();
echo "\n", json_encode(['avisos' => $avisos, 'resposta' => $_GESTOR['ajax-json']], JSON_THROW_ON_ERROR);

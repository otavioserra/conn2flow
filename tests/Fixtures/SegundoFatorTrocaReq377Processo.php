<?php
declare(strict_types=1);

/**
 * Processo auxiliar da REQ-377: troca o aplicativo da conta 1 numa conexão própria ou, com `entrar`, responde à tela `signin-2fa/`
 * da conta indicada, com a sessão do navegador em memória.
 *
 * Uso: php SegundoFatorTrocaReq377Processo.php '{"banco":{...},"inicio":epoch,"pasta":"...","segredo":"BASE32","codigo":"ABCD-2345","senha":"hash conferido"}'
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

if (isset($pedido['entrar'])) {
    // O bootstrap traria `gestor.php`, cujo lugar aqui é dos substitutos abaixo.
    define('CONN2FLOW_GESTOR_ROOT', dirname(__DIR__, 2) . '/gestor');
    $_GESTOR = ['linguagem-codigo' => 'pt-br', 'url-raiz' => '/'];
    $_CONFIG = [];
} else {
    require dirname(__DIR__) . '/bootstrap.php';
}
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
define('CONN2FLOW_DISABLE_MODULE_START', true);
// Na entrada, `gestor.php` e `interface.php` dão lugar a substitutos: `gestor_redirecionar()` encerraria o processo.
if (isset($pedido['entrar'])) {
    function gestor_sessao_variavel($id, $valor = null) { global $sessao; if ($valor === null) return $sessao[$id] ?? ''; $sessao[$id] = $valor; }
    function gestor_sessao_variavel_del($id) { unset($GLOBALS['sessao'][$id]); }
    function gestor_sessao_id() { unset($GLOBALS['sessao']['pending_2fa']); return 0; } // só `perfil_usuario_2fa_limpar_sessao()` a chama aqui
    function gestor_permissao_token() { return isset($GLOBALS['_GESTOR']['usuario-token-id']); }
    function gestor_cookie_emitir($nome) { $GLOBALS['cookies'][] = $nome; }
    function gestor_cookie_is_secure() { return true; }
    function gestor_redirecionar($local = false) { $GLOBALS['ida'] ??= $local ?: 'destino/'; }
    function gestor_variaveis($p) { return $p['id']; }
    function gestor_incluir_biblioteca($nomes) { foreach (array_diff((array)$nomes, ['interface', 'hooks', 'gestor']) as $nome) require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$nome.php"; }
    function interface_alerta($p) { $GLOBALS['alerta'] = $p['msg']; }
    function hook_do_action() {}
    function existe($dado = false) { return !empty($dado); }
}
foreach ([...(isset($pedido['entrar']) ? [] : ['gestor']), 'banco', 'usuario', '2fa', 'autenticacao', 'autoridade-administrativa'] as $biblioteca) {
    require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$biblioteca.php";
    $_GESTOR['bibliotecas-inseridas'][$biblioteca] = true;
}
$_CONFIG['usuario-hash-password'] = 'somente-teste';
$_GESTOR['logs-path'] = $pedido['pasta'] . '/';
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

if (isset($pedido['entrar'])) {
    $sessao = ['pending_2fa' => ['user' => $pedido['entrar'], 'keep' => 0, 'mode' => 'verify', 'type' => 'app', 'origin' => 'password', 'em' => time(),
        'senha' => perfil_usuario_2fa_senha_marca($pedido['entrar'], $pedido['senha'])]];
    $ida = $alerta = null;
    $cookies = [];
    $_ENV['AUTH_2FA_ADMIN_REQUIRED'] = 'true';
    $_CONFIG += ['usuario-hash-algo' => 'sha512', 'cookie-authname' => 'a', 'cookie-authprofile' => 'b', 'cookie-lifetime' => 3600];
    $_GESTOR = ['openssl-path' => $pedido['pasta'] . '/', 'bibliotecas-path' => CONN2FLOW_GESTOR_ROOT . '/bibliotecas/', 'modulo-id' => 'perfil-usuario'] + $_GESTOR;
    $_SERVER += ['SERVER_NAME' => 'teste.invalid', 'REMOTE_ADDR' => '127.0.0.1'];
    $sessao['redirecionar-local'] = 'destino/';
    $_REQUEST = $_POST = ['_gestor-2fa' => '1', 'codigo' => two_factor_hotp($pedido['segredo'], intdiv(time(), 30))];
    banco_conectar();
    if (isset($pedido['anterior'])) $_GESTOR = ['usuario-id' => $pedido['entrar'], 'usuario-token-id' => $pedido['anterior']] + $_GESTOR;
    if (!perfil_usuario_2fa_senha_vale($sessao['pending_2fa'])) exit('a primeira conferência já viu a senha nova');
    touch($pedido['pasta'] . '/conferiu-' . $pedido['entrar']);
    $admin = two_factor_exigencia($pedido['entrar'])['admin'];
    $inicio = microtime(true);
    perfil_usuario_signin_2fa();
    echo "\n", json_encode(['ida' => $ida, 'alerta' => $alerta, 'admin' => $admin, 'tempo' => microtime(true) - $inicio, 'pendente' => $sessao['pending_2fa'] ?? null, 'cookies' => $cookies]);
    exit;
}

banco_conectar();
$conta = banco_select(['unico' => true, 'tabela' => 'usuarios', 'campos' => ['two_factor_type', 'two_factor_secret'], 'extra' => 'WHERE id_usuarios=1']);
usleep((int)max(0, ($pedido['inicio'] - microtime(true)) * 1e6));
$resultado = perfil_usuario_2fa_app_trocar(['id' => 1, 'anterior' => ['tipo' => $conta['two_factor_type'], 'segredo' => $conta['two_factor_secret']], 'marca' => perfil_usuario_2fa_senha_marca(1, $pedido['senha'])],
    $pedido['segredo'], two_factor_hotp($pedido['segredo'], intdiv(time(), 30)), $pedido['codigo'], ['novo-' . $pedido['segredo']], null);
echo "\n", json_encode($resultado['ok'] ? 'OK' : $resultado['code']);

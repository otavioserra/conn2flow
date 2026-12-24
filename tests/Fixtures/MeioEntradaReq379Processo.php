<?php
declare(strict_types=1);

/**
 * Processo auxiliar da REQ-379: remove um vínculo social da conta 1 numa conexão própria.
 *
 * Uso: php MeioEntradaReq379Processo.php '{"banco":{...},"inicio":epoch,"provider":"google","pausa":microssegundos}'
 * `pausa` segura a trava depois da remoção, para o outro processo chegar com ela ainda não confirmada.
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

require dirname(__DIR__) . '/bootstrap.php';
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_ENV = ['AUTH_METHOD_PASSWORD_ACTIVE' => 'false', 'AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true',
    'AUTH_METHOD_META_ACTIVE' => 'true', 'AUTH_METHOD_META_TESTED' => 'true'] + $_ENV;
define('CONN2FLOW_DISABLE_MODULE_START', true);
foreach (['banco', 'gestor', 'oauth', 'usuario', 'usuario-exclusao', 'autoridade-administrativa'] as $biblioteca) {
    require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$biblioteca.php";
    $_GESTOR['bibliotecas-inseridas'][$biblioteca] = true;
}
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

banco_conectar();
usleep((int)max(0, ($pedido['inicio'] - microtime(true)) * 1e6));
$remover = static fn(): array => perfil_usuario_social_remover(1, $pedido['provider']);
$resultado = $pedido['pausa'] === 0 ? $remover() : autoridade_executar(static function () use ($remover, $pedido): array {
    $dentro = $remover();
    usleep($pedido['pausa']);
    return $dentro;
}, []);
echo "\n", json_encode($resultado['ok'] ? 'OK' : $resultado['code']);

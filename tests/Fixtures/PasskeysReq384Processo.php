<?php
declare(strict_types=1);

/**
 * Processo auxiliar da REQ-384: uma chamada da biblioteca de chaves de acesso numa conexão própria, para as disputas entre pedidos.
 *
 * Uso: php PasskeysReq384Processo.php '<json>'  (banco: `$_BANCO`; inicio: epoch com fração; sessao; chamar: [função, argumentos];
 * fuso e fuso_banco, opcionais: o fuso do PHP e o da sessão do banco).
 * Saída: JSON com o retorno.
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

define('CONN2FLOW_DISABLE_MODULE_START', true);
require dirname(__DIR__) . '/bootstrap.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_CONFIG['usuario-hash-password'] = 'somente-teste';
$_CONFIG['usuario-passkeys-ativo'] = true;
$_CONFIG['session-lifetime'] = 3600; // Sem isto, a limpeza sorteada de `gestor_sessao_id()` apaga as sessões do teste.
$_ENV['INSTALACAO_ID'] = str_repeat('a', 32);
$_ENV['SITE_PARKED_DOMAINS'] = $_SERVER['SERVER_NAME'] = 'teste.invalid';
$_ENV['AUTH_METHOD_PASSWORD_ACTIVE'] = 'false';
$_GESTOR = ['session-id' => $pedido['sessao'] ?? 's', 'bibliotecas-path' => CONN2FLOW_GESTOR_ROOT . '/bibliotecas/', 'AUTH_PATH' => '', 'languages' => ['pt-br'], 'linguagem-codigo' => 'pt-br',
    'bibliotecas-dados' => ['usuario' => ['usuario.php'], 'usuario-exclusao' => ['usuario-exclusao.php'], 'oauth' => ['oauth.php']]] + $_GESTOR;
foreach (['banco', 'gestor', 'modelo', 'passkeys'] as $biblioteca) require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$biblioteca.php";
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

banco_conectar();
if (isset($pedido['fuso'])) date_default_timezone_set($pedido['fuso']);
if (isset($pedido['fuso_banco'])) banco_query("SET time_zone='" . $pedido['fuso_banco'] . "'");
passkeys_serializador();
usleep((int)max(0, (($pedido['inicio'] ?? 0) - microtime(true)) * 1e6));
[$funcao, $argumentos] = $pedido['chamar'];
echo "\n", json_encode(passkeys_disponivel() ? $funcao(...$argumentos) : 'INDISPONIVEL');

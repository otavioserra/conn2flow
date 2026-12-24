<?php
declare(strict_types=1);

/**
 * Instalador de plugins real sobre um Gestor copiado para uma pasta descartável (REQ-413).
 *
 * `C2F_REQ413` aponta o JSON com a raiz copiada, o banco descartável e o operador da sessão. Por `php arquivo.php '<params>'`
 * é o contexto oficial (CLI); como roteador de `php -S`, é uma requisição web, com os parâmetros do instalador na query.
 */
$teste = json_decode((string)file_get_contents((string)getenv('C2F_REQ413')), true, 512, JSON_THROW_ON_ERROR);
if (PHP_SAPI !== 'cli' && str_starts_with((string)$_SERVER['REQUEST_URI'], '/controladores/')) return false; // o próprio arquivo, direto

error_reporting(E_ALL);
$raiz = $teste['raiz'] . '/';
$_BANCO = $teste['banco'];
$_CONFIG = ['usuario-hash-password' => 'somente-teste', 'openssl-password' => 'somente-teste'];
$_GESTOR = ['ROOT_PATH' => $raiz, 'AUTH_PATH_SERVER' => $raiz, 'linguagem-codigo' => 'pt-br', 'linguagem-padrao' => 'pt-br', 'languages' => ['pt-br', 'en'],
    'url-raiz' => '/', 'bibliotecas-path' => $raiz . 'bibliotecas/', 'logs-path' => $raiz . 'logs/'];
$_SERVER['SERVER_NAME'] ??= 'teste.invalid';
function gestor_usuario(): array { return ['id_usuarios' => $GLOBALS['teste']['operador']]; }

require_once $raiz . 'vendor/autoload.php';
foreach (['banco', 'gestor', 'plugins-consts', 'plugins-installer'] as $biblioteca) require_once $raiz . "bibliotecas/$biblioteca.php";
require_once $raiz . 'controladores/plugins/atualizacao-plugin.php';
banco_conectar();
$codigo = plugin_process_cli((PHP_SAPI === 'cli' ? json_decode($argv[1], true) : $_GET) + ['slug' => $teste['plugin'], 'origem_tipo' => 'local_path', 'local_path' => $teste['pacote']]);
echo "\n", json_encode(['codigo' => $codigo, 'recusa' => function_exists('plugin_autoridade_recusa') ? plugin_autoridade_recusa() : null]);

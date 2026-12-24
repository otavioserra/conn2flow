<?php
declare(strict_types=1);

// Roteador do `php -S` usado por CadastroHttpIsolado: faz o papel do index.php público e do .htaccess.
// O Core inteiro roda daqui para baixo, sem substitutos.
$_INDEX = ['sistemas-dir' => str_replace('\\', '/', dirname(__DIR__, 2)) . '/gestor/'];
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = (string)getenv('C2F_CADASTRO_HOST');
$_SERVER['HTTPS'] = 'on';
$_SERVER['QUERY_STRING'] = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
$_GET['_gestor-caminho'] = $_REQUEST['_gestor-caminho'] =
    ltrim(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');

// Mesma ordem do gestor.php (que usa require_once): permite conferir o banco antes de atender.
require_once $_INDEX['sistemas-dir'] . 'config.php';
$workspace = (string)getenv('C2F_CADASTRO_WORKSPACE');
if ($workspace === '' || ($_BANCO['tipo'] ?? '') !== 'sqlite' || ($_BANCO['nome'] ?? '') !== $workspace . '/banco.sqlite') {
    http_response_code(500);
    exit('Banco inesperado: a fixture só atende com o SQLite descartável.');
}
$_GESTOR['logs-path'] = $workspace . '/logs/';
if (is_file($workspace . '/preludio.php')) require $workspace . '/preludio.php';

require_once $_INDEX['sistemas-dir'] . 'gestor.php';

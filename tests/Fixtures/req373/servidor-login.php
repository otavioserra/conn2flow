<?php
declare(strict_types=1);

/**
 * REQ-373: front controller do servidor embutido para o login convencional. Só faz o papel do .htaccess e do index público
 * (host, caminho, assets); não emite sessão nem cookie. Usado por Req373LoginEAvatarTest.
 * REQ373_CONTENTS aponta contents/ para uma pasta temporária, para o envio de foto não gravar no repositório.
 */
if (PHP_SAPI !== 'cli-server') exit(1);
$raiz = dirname(__DIR__, 3) . '/gestor';
$_SERVER['SERVER_NAME'] = $host = (string)parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
if (preg_match('/^req373-[a-f0-9]+\.invalid$/D', $host) !== 1) exit(1);
$caminho = ltrim(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');
$_REQUEST['_gestor-caminho'] = $_GET['_gestor-caminho'] = $caminho === '' ? '/' : $caminho;
$_INDEX = ['sistemas-dir' => $raiz . '/'];
require $raiz . '/config.php';
if ($_BANCO['tipo'] !== 'sqlite') throw new RuntimeException('A fixture exige SQLite');
$_GESTOR['contents-path'] = (string)getenv('REQ373_CONTENTS');
require $raiz . '/gestor.php';

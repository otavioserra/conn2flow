<?php
declare(strict_types=1);

/** REQ-424: front controller do servidor embutido (papel do .htaccess). Usado por Req424AbasTest, sempre em SQLite temporário. */
if (PHP_SAPI !== 'cli-server') exit(1);
$raiz = dirname(__DIR__, 3) . '/gestor';
$_SERVER['SERVER_NAME'] = $host = (string)parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
if (preg_match('/^req424-[a-f0-9]+\.invalid$/D', $host) !== 1) exit(1);
$caminho = ltrim(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');
$_REQUEST['_gestor-caminho'] = $_GET['_gestor-caminho'] = $caminho === '' ? '/' : $caminho;
$_INDEX = ['sistemas-dir' => $raiz . '/'];
require $raiz . '/config.php';
if ($_BANCO['tipo'] !== 'sqlite') throw new RuntimeException('A fixture exige SQLite');
require $raiz . '/gestor.php';

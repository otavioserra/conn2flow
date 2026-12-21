<?php
declare(strict_types=1);

/**
 * REQ-373: o Gestor real sobre o SQLite de fixture, por HTTP, para medir as telas no navegador.
 * REQ373_HOST=<pasta de autenticacoes> REQ373_ENV='{"ADMIN_APPEARANCE_ENABLED":"true"}' php -S localhost:<porta> tests/Fixtures/req373/servidor.php
 * Toda requisição entra como a conta 1 do seed. Só para uso local.
 */
if (PHP_SAPI !== 'cli-server') exit(1);
$raiz = dirname(__DIR__, 3) . '/gestor';
$caminho = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$arquivo = $raiz . '/assets' . $caminho;
if (!str_contains($caminho, '..') && is_file($arquivo)) {
    $tipos = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'woff2' => 'font/woff2'];
    header('Content-Type: ' . ($tipos[pathinfo($arquivo, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($arquivo);
    exit;
}
$_SERVER['SERVER_NAME'] = $host = (string)getenv('REQ373_HOST');
$_REQUEST['_gestor-caminho'] = $_GET['_gestor-caminho'] = ltrim($caminho, '/') === '' ? '/' : ltrim($caminho, '/');
$_INDEX = ['sistemas-dir' => $raiz . '/'];
require $raiz . '/config.php';
if ($_BANCO['tipo'] !== 'sqlite') throw new RuntimeException('A fixture exige SQLite');
foreach (json_decode((string)getenv('REQ373_ENV') ?: '{}', true) as $chave => $valor) $_ENV[$chave] = $valor;
$_COOKIE[$_CONFIG['cookie-authname']] = file_get_contents($_GESTOR['openssl-path'] . 'sessao.jwt');
require $raiz . '/gestor.php';

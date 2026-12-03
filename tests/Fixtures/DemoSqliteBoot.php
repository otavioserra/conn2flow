<?php
declare(strict_types=1);

// Run by DemoSqliteSeedTest in a fresh PHP process with isolated auth files and SQLite.
$host = $argv[1];
$path = $argv[2] ?? '';
$root = dirname(__DIR__, 2) . '/gestor';
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = $host;
$_SERVER['REQUEST_URI'] = '/' . $path;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['QUERY_STRING'] = '';
$_SERVER['HTTP_USER_AGENT'] = 'Conn2Flow demo smoke test';
$_SERVER['HTTPS'] = 'on';
$_REQUEST['_gestor-caminho'] = $path;
ini_set('session.save_path', dirname($argv[3] ?? sys_get_temp_dir() . '/seed.sqlite'));

require $root . '/config.php';
if ($_BANCO['tipo'] !== 'sqlite') throw new RuntimeException('Test requires SQLite');
banco_conectar();
if (!$_BANCO['conexao'] instanceof PDO) throw new RuntimeException('Test requires PDO');
if (banco_row(banco_query('PRAGMA journal_mode')) !== ['wal']) throw new RuntimeException('Test requires file-backed WAL');

if ($path === 'dashboard/') {
    gestor_incluir_biblioteca('demo-sqlite');
    $mode = $_ENV['DEMO_MODE'];
    unset($_ENV['DEMO_MODE']);
    if (demo_sqlite_login()) throw new RuntimeException('Demo login was enabled without DEMO_MODE');
    $_ENV['DEMO_MODE'] = $mode;

    gestor_incluir_biblioteca('usuario');
    $keys = usuario_openssl_gerar_chaves(['tipo' => 'RSA', 'senha' => $_CONFIG['openssl-password']]);
    file_put_contents($_GESTOR['openssl-path'] . 'publica.key', $keys['publica']);
    file_put_contents($_GESTOR['openssl-path'] . 'privada.key', $keys['privada']);
    if (!demo_sqlite_login()) throw new RuntimeException('Demo session was not issued');

    // CLI has no cookie jar. Replay the issued identity using the same JWT payload.
    $token = banco_fetch_assoc(banco_query('SELECT pubID, expiration FROM usuarios_tokens ORDER BY id_usuarios_tokens DESC LIMIT 1'));
    $_COOKIE[$_CONFIG['cookie-authname']] = usuario_gerar_jwt([
        'host' => $host,
        'expiration' => $token['expiration'],
        'pubID' => $token['pubID'],
        'chavePublica' => $keys['publica'],
    ]);
}

require $root . '/gestor.php';

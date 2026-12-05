<?php
declare(strict_types=1);

define('C2F_DEMO_WASM', true);
$_ENV['DEMO_MODE'] = 'wasm';
$_ENV['DEMO_SEED_PATH'] = __DIR__ . '/seed.sqlite';
$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = '/demo/visitor.sqlite';
$_ENV['LANGUAGE_DEFAULT'] = $_SERVER['C2F_DEMO_LANGUAGE'];
$_ENV['LANGUAGES'] = 'pt-br,en';
$_ENV['DEVELOPMENT_ENV'] = 'false';
$_ENV['HTML_SANITIZE'] = 'false';
$_ENV['ASSETS_DIST'] = 'false';
$_ENV['DEMO_ACTION_URL'] = $_SERVER['C2F_DEMO_ACTION_URL'] ?? '';
$_ENV['C2F_DEMO_CENTRAL_MODULES'] = $_SERVER['C2F_DEMO_CENTRAL_MODULES'] ?? '{}';
$_INDEX['sistemas-dir'] = dirname(__DIR__) . '/';
$_SERVER['DOCUMENT_ROOT'] = '/public';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SERVER_NAME'] = $_SERVER['C2F_DEMO_HOST'];
$_SERVER['QUERY_STRING'] = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY) ?? '';
$_REQUEST['_gestor-caminho'] = ltrim(rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');
$_ENV['OPENSSL_PASSWORD'] = '';
putenv('OPENSSL_CONF=/gestor/demo-wasm/openssl.cnf');

if (!is_file('/demo/keys/privada.key')) {
    if (!is_dir('/demo/keys')) mkdir('/demo/keys', 0700, true);
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048,
        'config' => '/gestor/demo-wasm/openssl.cnf']);
    if ($key === false || !openssl_pkey_export($key, $private, null, ['config' => '/gestor/demo-wasm/openssl.cnf'])) {
        throw new RuntimeException('DEMO_WASM_OPENSSL_FAILED');
    }
    file_put_contents('/demo/keys/privada.key', $private);
    file_put_contents('/demo/keys/publica.key', openssl_pkey_get_details($key)['key']);
}
require dirname(__DIR__) . '/gestor.php';

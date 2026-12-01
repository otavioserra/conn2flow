<?php
// CLI-only session fixture for the REQ-318 Chromium checks.
if (PHP_SAPI !== 'cli') exit(1);
// __LAB_FIXTURE_INPUT__
if (!in_array($input['role'] ?? null, ['2fa', '2fa-clear', 'token', 'panel', 'handshake'], true)) exit(1);

$cliente = in_array($input['role'], ['panel', 'handshake'], true);
$host = $cliente ? 'distribuido-conn2flow.local' : 'conn2flow.local';
$tenant = $cliente ? 'distribuido' : 'admin';
$raiz = "/home/$tenant/web/$host/conn2flow-gestor/";
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = $host;
$_SERVER['HTTP_USER_AGENT'] = 'Conn2Flow-REQ318-Lab';
$_SERVER['REQUEST_URI'] = '/';
$_INDEX = ['sistemas-dir' => $raiz];
require $raiz . 'config.php';
foreach (['banco', 'gestor', 'usuario', 'seguranca', 'ip', 'autenticacao', 'modulo-distribuido'] as $lib) {
    require_once $raiz . "bibliotecas/$lib.php";
}
banco_conectar();

if ($input['role'] === 'handshake') {
    $pdo = modulo_distribuido_pdo();
    $config = modulo_distribuido_canal_distribuido([], ['slug' => MODULO_DISTRIBUIDO_SLUG_CONTA]);
    $start = hrtime(true);
    $result = modulo_distribuido_sessao_abrir($config, $pdo);
    $elapsed = (hrtime(true) - $start) / 1e6;
    if (!$result) exit(1);
    echo json_encode(['elapsedMs' => round($elapsed, 1), 'ttlSeconds' => $result['expira'] - time()]);
    exit;
}

if ($input['role'] !== 'token') {
    if (!preg_match('/^[a-zA-Z0-9_-]{20,128}$/D', $input['session'] ?? '')) exit(1);
    $_GESTOR['session-id'] = $input['session'];
    $_GESTOR['session-accessed-clean'] = true;
}

if ($input['role'] === 'panel') {
    modulo_distribuido_persistir_token('modulo-distribuido-token', $input['bundle']);
    echo json_encode(['ok' => true]);
    exit;
}

$pending = ['pending_2fa_user', 'pending_2fa_mode', 'pending_2fa_type'];
if ($input['role'] === '2fa-clear') {
    foreach ($pending as $key) gestor_sessao_variavel_del($key);
    echo json_encode(['ok' => true]);
    exit;
}

$owner = banco_select([
    'unico' => true, 'tabela' => 'usuarios', 'campos' => ['id_usuarios'],
    'extra' => "WHERE email='" . banco_escape_field('distribuido@conn2flow.local') . "'",
]);
if (!$owner) exit(1);
$user = (int)$owner['id_usuarios'];
if ($input['role'] === '2fa') {
    foreach (array_combine($pending, [$user, 'verify', 'app']) as $key => $value) {
        gestor_sessao_variavel($key, $value);
    }
    echo json_encode(['ok' => true]);
    exit;
}

$_CONFIG['oauth2']['token-expiration'] = 900;
$_CONFIG['oauth2']['refresh-token-expiration'] = 900;
$_CONFIG['oauth2']['maximo-tokens-usuario'] = PHP_INT_MAX;
$bundle = autenticacao_distribuido_gerar_tokens($user);
if (!$bundle) exit(1);
echo json_encode(['bundle' => $bundle]);

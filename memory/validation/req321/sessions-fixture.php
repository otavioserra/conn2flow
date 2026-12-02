<?php
// Executada por stdin no Lab. Tokens e IDs de sessão ficam no processo de teste.
if (PHP_SAPI !== 'cli') exit(1);
// __INPUT__
$client = in_array($input['action'], ['write-bundle', 'read-bundle'], true);
$host = $client ? 'distribuido-conn2flow.local' : 'conn2flow.local';
$tenant = $client ? 'distribuido' : 'admin';
$root = "/home/$tenant/web/$host/conn2flow-gestor/";
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = $host;
$_SERVER['REQUEST_URI'] = '/';
$_INDEX = ['sistemas-dir' => $root];
require $root . 'config.php';
foreach (['banco', 'gestor', 'usuario', 'seguranca', 'ip', 'autenticacao', 'modulo-distribuido'] as $lib) {
    require_once $root . "bibliotecas/$lib.php";
}
banco_conectar();
if ($input['action'] === 'issue') {
    $owner = banco_select(['unico' => true, 'tabela' => 'usuarios', 'campos' => ['id_usuarios'],
        'extra' => "WHERE email='distribuido@conn2flow.local'"]);
    if (!$owner) exit(1);
    $_CONFIG['oauth2']['token-expiration'] = 45;
    $_CONFIG['oauth2']['refresh-token-expiration'] = 180;
    $_CONFIG['oauth2']['maximo-tokens-usuario'] = PHP_INT_MAX;
    echo json_encode(autenticacao_distribuido_gerar_tokens((int)$owner['id_usuarios']));
    exit;
}
if (!preg_match('/^[a-zA-Z0-9_-]{20,128}$/D', $input['session'] ?? '')) exit(1);
$_GESTOR['session-id'] = $input['session'];
$_GESTOR['session-accessed-clean'] = true;
$key = 'modulo-distribuido-token-bundle';
if ($input['action'] === 'write-bundle') {
    modulo_distribuido_persistir_token('modulo-distribuido-token', $input['bundle']);
    echo json_encode(['ok' => true]);
} elseif ($input['action'] === 'read-bundle') {
    $bundle = gestor_sessao_variavel($key);
    echo json_encode(['access' => hash('sha256', $bundle['access_token']), 'refresh' => hash('sha256', $bundle['refresh_token'])]);
} elseif ($input['action'] === 'expire-context') {
    if (!preg_match('/^[0-9a-f]{64}$/D', $input['context'] ?? '')) exit(1);
    $key = 'distributed-context-' . $input['context'];
    $data = gestor_sessao_variavel($key);
    if (!$data || ($data['tipo'] ?? 'modulo') !== 'modulo') exit(1);
    $ttl = $data['expires_at'] - time();
    $data['expires_at'] = time() - 1;
    gestor_sessao_variavel($key, $data);
    echo json_encode(['ttl' => $ttl]);
} elseif ($input['action'] === 'oauth-uri') {
    echo json_encode(['redirect' => gestor_sessao_variavel('oauth_redirect_uri')]);
} else {
    exit(1);
}

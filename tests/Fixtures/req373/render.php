<?php
declare(strict_types=1);

/**
 * REQ-373: serve uma rota pelo Gestor real (config, sessão, gestor_roteador, gestor_pagina_*) sobre um SQLite de fixture.
 *
 * php render.php <raiz do repositório> <host da pasta de autenticacoes> <rota> <json: usuario, env, gestor>
 * `usuario` = verdadeiro autentica a conta 1 do seed; `env` e `gestor` sobrescrevem $_ENV e $_GESTOR antes do roteador.
 */
[, $raiz, $host, $rota, $json] = $argv;
$opcoes = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
$raiz .= '/gestor';
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = $host;
$_SERVER['REQUEST_URI'] = '/' . ltrim($rota, '/');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['QUERY_STRING'] = '';
$_SERVER['HTTP_USER_AGENT'] = 'REQ-373 fixture';
$_SERVER['HTTPS'] = 'on';
$_REQUEST['_gestor-caminho'] = $rota;
ini_set('session.save_path', sys_get_temp_dir());

require $raiz . '/config.php';
if ($_BANCO['tipo'] !== 'sqlite') throw new RuntimeException('A fixture exige SQLite');
foreach ($opcoes['env'] ?? [] as $chave => $valor) $_ENV[$chave] = $valor;
foreach ($opcoes['gestor'] ?? [] as $chave => $valor) $_GESTOR[$chave] = $valor;

if (!empty($opcoes['usuario'])) {
    gestor_incluir_biblioteca('demo-sqlite');
    gestor_incluir_biblioteca('usuario');
    if (!is_file($_GESTOR['openssl-path'] . 'publica.key')) {
        $chaves = usuario_openssl_gerar_chaves(['tipo' => 'RSA', 'senha' => $_CONFIG['openssl-password']]);
        file_put_contents($_GESTOR['openssl-path'] . 'publica.key', $chaves['publica']);
        file_put_contents($_GESTOR['openssl-path'] . 'privada.key', $chaves['privada']);
    }
    // O login da demonstração só autentica a conta 1 do seed; a página é servida fora do modo Demo.
    $_ENV['DEMO_MODE'] = 'wasm';
    if (!demo_sqlite_login()) throw new RuntimeException('Sessão não emitida');
    unset($_ENV['DEMO_MODE']);
    $token = banco_fetch_assoc(banco_query('SELECT pubID, expiration FROM usuarios_tokens ORDER BY id_usuarios_tokens DESC LIMIT 1'));
    $_COOKIE[$_CONFIG['cookie-authname']] = usuario_gerar_jwt(['host' => $host, 'expiration' => $token['expiration'],
        'pubID' => $token['pubID'], 'chavePublica' => file_get_contents($_GESTOR['openssl-path'] . 'publica.key')]);
    file_put_contents($_GESTOR['openssl-path'] . 'sessao.jwt', $_COOKIE[$_CONFIG['cookie-authname']]); // lida por servidor.php
}

require $raiz . '/gestor.php';

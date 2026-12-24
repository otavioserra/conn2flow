<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CoreHardeningReq327Test extends TestCase
{
    public function testProxyRulesAcceptOnlyIpAddressesAndInRangeCidr(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ip.php';
        $valid = ['10.0.0.3', '0.0.0.0/0', '192.0.2.1/32', '::1', '::/0', '2001:db8::1/128'];
        $invalid = [
            'invalid', '999.0.0.1/32', '10.0.0.3/99', '10.0.0.3/abc', '2001:db8::1/129',
            '10.0.0.3/-1', '10.0.0.3/+1', '10.0.0.3/ 8', '10.0.0.3/', '10.0.0.3/8/9',
        ];
        self::assertSame($valid, array_values(array_filter(array_merge($valid, $invalid), 'ip_regra_valida')));
        self::assertMatchesRegularExpression(
            "/'trusted-proxy-ips' => array_values\\(array_filter\\([^)]*.*?'ip_regra_valida'\\s*\\)\\)/s",
            file_get_contents(CONN2FLOW_GESTOR_ROOT . '/config.php')
        );
    }

    public function testAllTokenInsertsPassQuotedUserAgentsThroughTheDatabaseEscaper(): void
    {
        // Isolate the real token writers with a database double. No database receives the fixture.
        $php = <<<'PHP'
<?php
function banco_select($options) { return false; }
function banco_select_name(...$args) { return []; }
function banco_campos_virgulas($fields) { return implode(',', $fields); }
function banco_delete(...$args) {}
function banco_escape_field($value) {
    $GLOBALS['escaped'][] = $value;
    return str_replace(["\\", "'"], ["\\\\", "\\'"], $value);
}
function banco_insert_name_campo($field, $value) { $GLOBALS['fields'][] = [$field, $value]; }
function banco_insert_name_campos() {
    $fields = $GLOBALS['fields'];
    $GLOBALS['fields'] = [];
    return $fields;
}
function banco_insert_name($fields, $table) {
    $GLOBALS['inserted'][] = [$table, array_column($fields, 1, 0)['user_agent']];
}
function gestor_incluir_biblioteca($library) {}
function gestor_conta_ativa($id) { return true; }
function two_factor_exigencia($id) { return ["exigido" => false]; }
function gestor_cookie_emitir(...$args) {}
function gestor_cookie_is_secure() { return true; }
function seguranca_token_aleatorio($length) { return str_repeat('a', $length); }
function autenticacao_gerar_jwt_chave_privada($params) { return 'oauth2-token'; }

$root = $argv[1];
$_GESTOR = ['openssl-path' => $argv[2] . '/'];
$_CONFIG = [
    'usuario-hash-algo' => 'sha256', 'usuario-hash-password' => 'test', 'openssl-password' => '',
    'app-token-lifetime' => 60, 'app-origem' => 'test', 'cookie-authname' => 'test',
];
require $root . '/bibliotecas/ip.php';
require $root . '/bibliotecas/usuario.php';
require $root . '/bibliotecas/oauth2.php';

$_SERVER = ['SERVER_NAME' => 'test.local', 'HTTP_HOST' => 'test.local', 'REMOTE_ADDR' => '127.0.0.1'];
$escaped = $inserted = $fields = [];
foreach (["Mozilla/5.0 (D'Angelo)\\Support", null] as $agent) {
    if ($agent === null) unset($_SERVER['HTTP_USER_AGENT']);
    else $_SERVER['HTTP_USER_AGENT'] = $agent;
    usuario_gerar_token_autorizacao(['id_usuarios' => 1, 'sessao' => true]);
    usuario_app_gerar_token_autorizacao(['id_usuarios' => 1]);
    oauth2_gerar_token_client_credentials(['id_usuarios' => 1, 'grant_type' => 'client_credentials', 'oauth_canal' => 'mobile']);
}
echo json_encode([$escaped, $inserted], JSON_THROW_ON_ERROR);
PHP;
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false) self::markTestSkipped('OpenSSL could not generate a test RSA key.');
        $tmp = sys_get_temp_dir() . '/c2f-token-audit-' . bin2hex(random_bytes(8));
        mkdir($tmp, 0700);
        try {
            file_put_contents($tmp . '/publica.key', openssl_pkey_get_details($key)['key']);
            file_put_contents($tmp . '/privada.key', 'private-key fixture for the JWT signer double');
            file_put_contents($tmp . '/test.php', $php);
            $process = proc_open([PHP_BINARY, $tmp . '/test.php', CONN2FLOW_GESTOR_ROOT, $tmp],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $stderr);
            self::assertSame('', $stderr);

            [$inputs, $inserts] = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
            $raw = "Mozilla/5.0 (D'Angelo)\\Support";
            $escaped = "Mozilla/5.0 (D\\'Angelo)\\\\Support";
            self::assertSame([$raw, $raw, $raw, '', '', ''], $inputs);
            self::assertSame([
                ['usuarios_tokens', $escaped], ['usuarios_tokens', $escaped],
                ['oauth2_tokens', $escaped], ['oauth2_tokens', $escaped],
                ['usuarios_tokens', ''], ['usuarios_tokens', ''],
                ['oauth2_tokens', ''], ['oauth2_tokens', ''],
            ], $inserts);
        } finally {
            foreach (['publica.key', 'privada.key', 'test.php'] as $file) {
                if (is_file($tmp . '/' . $file)) unlink($tmp . '/' . $file);
            }
            rmdir($tmp);
        }
    }
}

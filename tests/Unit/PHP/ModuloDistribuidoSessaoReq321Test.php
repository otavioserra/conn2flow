<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

final class ModuloDistribuidoSessaoReq321Test extends TestCase
{
    public function testExpiredContextCanReenterTheOriginalRouteAndRefreshBeforeIssuingATicket(): void
    {
        global $_CONFIG;
        $configAnterior = $_CONFIG;
        $_CONFIG['modulo-distribuido'] = ['app-id' => 'fixture', 'confirmacao-origem' => false];
        $_CONFIG['session-lifetime'] = 10800;
        try {
            if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('PDO SQLite indisponível');
            $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
            $contexto = ['modulo' => 'products', 'route' => 'products/', 'expires_at' => time() - 1];
            self::assertGreaterThan(900, modulo_distribuido_contexto_ttl());
            self::assertSame('https://cliente.example/_distributed/frame/products/editar/?id=42',
                modulo_distribuido_contexto_reentrada_url($contexto, ['url' => 'https://cliente.example'],
                    ['products', 'editar'], ['id' => '42', '_gestor_md' => '1']));
            self::assertFalse(modulo_distribuido_access_token_atual(['access_token' => 'expired', 'expires_at' => time() - 1], ''));

            $ticket = str_repeat('a', 64);
            $requests = [];
            $config = ['slug' => 'products', 'endpoint' => 'https://central.example/_api', 'secret' => 'fixture-secret',
                'transporte' => static function ($url, $body) use (&$requests, $ticket) {
                    $action = basename($url);
                    $requests[$action] = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                    if ($action === 'iframe-ticket') return json_encode(['status' => 'success', 'data' => ['ticket' => $ticket]]);
                    $response = json_encode(['access_token' => 'new-access', 'refresh_token' => 'rotated-refresh',
                        'expires_in' => 3600, 'modulo' => 'products', 'timestamp' => time(), 'nonce' => str_repeat('b', 32)]);
                    return json_encode(['status' => 'success', 'data' => ['body' => base64_encode($response),
                        'signature' => modulo_distribuido_assinar($response, 'fixture-secret')]]);
                }];
            $renovado = modulo_distribuido_renovar_bundle($config, 'valid-refresh', $pdo);
            self::assertSame('ativo', $renovado['estado']);
            self::assertSame('rotated-refresh', $renovado['tokens']['refresh_token']);
            $resultado = modulo_distribuido_frame_ticket($config, ['token' => $renovado['tokens']['access_token']],
                'products/editar/', 'id=42', false);
            self::assertSame(['estado' => 'iframe', 'ticket' => $ticket], $resultado);
            self::assertSame(['refresh', 'iframe-ticket'], array_keys($requests));
            self::assertSame('valid-refresh', $requests['refresh']['refresh_token']);
            self::assertSame('new-access', $requests['iframe-ticket']['token']);
            self::assertSame('id=42', $requests['iframe-ticket']['query']);
        } finally {
            $_CONFIG = $configAnterior;
        }
    }

    public function testRevokedRefreshRequiresLoginAndTransportFailureDoesNot(): void
    {
        global $_CONFIG;
        $configAnterior = $_CONFIG;
        $_CONFIG['modulo-distribuido']['confirmacao-origem'] = false;
        try {
            foreach (['distributed-refresh-invalid' => 'login', 'distributed-refresh-used' => 'login',
                'distributed-session-invalid' => 'indisponivel', 'distributed-refresh-unavailable' => 'indisponivel'] as $message => $state) {
                $config = ['slug' => 'products', 'endpoint' => 'https://central.example/_api', 'secret' => 'fixture-secret',
                    'transporte' => static fn () => json_encode(['status' => 'error', 'message' => $message])];
                self::assertSame(['estado' => $state], modulo_distribuido_renovar_bundle($config, 'refresh'));
            }
        } finally {
            $_CONFIG = $configAnterior;
        }
    }

    public function testMalformedRefreshTokenIsRejectedBeforePublicKeyValidation(): void
    {
        foreach (['invalid-fixture-token', 'one.two', 'one.two.', 'one.two.three.four'] as $token) {
            self::assertFalse(autenticacao_validar_jwt_chave_publica([
                'token' => $token, 'chavePublica' => 'unused', 'retornarPayloadCompleto' => true,
            ]));
        }
    }
}

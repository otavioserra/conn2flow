<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth.php';

/**
 * REQ-354 / BATCH-364 — C-AUTH-004: `url_redirect` do oauth-authenticate só aceita destinos
 * da allowlist (mesma origem, loopback padrão ou OAUTH_REDIRECT_ALLOWLIST).
 */
final class Req354OAuthRedirectTest extends TestCase
{
    private const ORIGEM = 'https://conn2flow.com';

    public function testOrigemMaliciosaERecusada(): void
    {
        foreach (['https://evil.example/cb', 'https://conn2flow.com.evil.example/', 'https://evil.example@conn2flow.com/',
            'https://conn2flow.com@evil.example/', '//evil.example/cb', 'http://conn2flow.com/cb'] as $url) {
            self::assertFalse(perfil_usuario_oauth_redirect_permitido($url, self::ORIGEM, ''), $url);
        }
    }

    public function testMesmaOrigemEhAceita(): void
    {
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('https://conn2flow.com/painel/?x=1', self::ORIGEM, ''));
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('https://CONN2FLOW.com:443/cb', self::ORIGEM, ''));
        self::assertFalse(perfil_usuario_oauth_redirect_permitido('https://conn2flow.com:8443/cb', self::ORIGEM, ''));
    }

    public function testOrigemPublicaDoOAuthAtrasDeProxyEhAceita(): void
    {
        // Servidor vê http (proxy TLS não confiável); a origem pública do OAuth é https do mesmo host.
        $origens = ['http://conn2flow.com', 'https://conn2flow.com'];
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('https://conn2flow.com/app/cb', $origens, ''));
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('http://conn2flow.com/app/cb', $origens, ''));
        self::assertFalse(perfil_usuario_oauth_redirect_permitido('https://evil.example/cb', $origens, ''));
    }

    public function testPadraoUsaOrigemDoNavegadorEOrigemPublica(): void
    {
        global $_CONFIG, $_GESTOR;
        $anterior = [$_SERVER, $_ENV, $_CONFIG, $_GESTOR];
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req354-' . bin2hex(random_bytes(4));
        mkdir($base . DIRECTORY_SEPARATOR . 'conn2flow.com', 0777, true);
        try {
            $_GESTOR['AUTH_PATH'] = $base;
            $_GESTOR['bibliotecas-dados']['oauth'] = ['oauth.php'];
            $_CONFIG['oauth-trusted-proxy-ips'] = [];
            unset($_ENV['SITE_PRIMARY_DOMAIN'], $_ENV['SITE_PARKED_DOMAINS'], $_ENV['OAUTH_REDIRECT_ALLOWLIST']);
            $_SERVER = ['HTTP_HOST' => 'conn2flow.com', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https'];
            self::assertTrue(perfil_usuario_oauth_redirect_permitido('https://conn2flow.com/app/cb'));
            self::assertFalse(perfil_usuario_oauth_redirect_permitido('https://evil.example/app/cb'));
        } finally {
            [$_SERVER, $_ENV, $_CONFIG, $_GESTOR] = $anterior;
            @rmdir($base . DIRECTORY_SEPARATOR . 'conn2flow.com');
            @rmdir($base);
        }
    }

    public function testLoopbackPadraoSemEnvQualquerPorta(): void
    {
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('http://127.0.0.1:53682/callback', self::ORIGEM, ''));
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('http://localhost:8080/cb', self::ORIGEM, ''));
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('http://localhost/cb', self::ORIGEM, ''));
        self::assertFalse(perfil_usuario_oauth_redirect_permitido('http://localhost.evil.example:8080/', self::ORIGEM, ''));
        self::assertFalse(perfil_usuario_oauth_redirect_permitido('https://localhost:8080/cb', self::ORIGEM, ''));
    }

    public function testEsquemaCustomizadoEOrigemViaEnv(): void
    {
        $lista = 'meuapp://, https://app.parceiro.com';
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('meuapp://auth/callback', self::ORIGEM, $lista));
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('https://app.parceiro.com/oauth', self::ORIGEM, $lista));
        self::assertFalse(perfil_usuario_oauth_redirect_permitido('outroapp://auth', self::ORIGEM, $lista));
        // Com a lista configurada, o loopback padrão deixa de valer; a mesma origem continua.
        self::assertFalse(perfil_usuario_oauth_redirect_permitido('http://localhost:8080/cb', self::ORIGEM, $lista));
        self::assertTrue(perfil_usuario_oauth_redirect_permitido('https://conn2flow.com/cb', self::ORIGEM, $lista));
    }

    public function testListaLidaDoEnv(): void
    {
        $anterior = $_ENV;
        try {
            $_ENV['OAUTH_REDIRECT_ALLOWLIST'] = 'meuapp://';
            self::assertTrue(perfil_usuario_oauth_redirect_permitido('meuapp://cb', self::ORIGEM));
            self::assertFalse(perfil_usuario_oauth_redirect_permitido('https://evil.example/', self::ORIGEM));
        } finally {
            $_ENV = $anterior;
        }
    }

    public function testCrLfEsquemasPerigososEMalformadosSaoRecusados(): void
    {
        $lista = 'javascript:, data:, meuapp://';
        foreach (["https://conn2flow.com/cb\r\nSet-Cookie: x=1", "https://conn2flow.com/cb\n", "https://conn2flow.com/c b",
            'javascript:alert(1)', 'data:text/html,x', 'https:\\\\evil.example', '/cb', '', str_repeat('a', 3000)] as $url) {
            self::assertFalse(perfil_usuario_oauth_redirect_permitido($url, self::ORIGEM, $lista), json_encode($url));
        }
        self::assertFalse(perfil_usuario_oauth_redirect_permitido(['https://conn2flow.com/'], self::ORIGEM, ''));
    }

    public function testFluxoFiltraNaCapturaENaEntrega(): void
    {
        $fonte = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        $entrega = substr($fonte, strpos($fonte, 'function perfil_usuario_oauth_entregar_tokens('), 400);
        self::assertStringContainsString('perfil_usuario_oauth_redirect_permitido($url_redirect)', $entrega);
        self::assertMatchesRegularExpression(
            '/\$url_redirect = isset\(\$_REQUEST\[\'url_redirect\'\]\)[^\n]*\n[^\n]*\n\s*if\(\$url_redirect !== \'\' && !perfil_usuario_oauth_redirect_permitido\(\$url_redirect\)\) \$url_redirect = \'\';/',
            $fonte
        );
        // Nenhum Location com url_redirect sem passar pelo guarda.
        preg_match_all('/header\(\'Location: \' \. \$redirect_url\)/', $fonte, $m);
        self::assertSame(2, count($m[0]));
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth.php';

/**
 * BL-059 / REQ-354: fallback de SITE_PRIMARY_DOMAIN para o domínio da instalação
 * e HTTPS forçado em host público do parque quando o proxy não é confiável.
 */
final class OAuthPrimaryDomainFallbackTest extends TestCase
{
    private string $authPath = '';
    private array $backup = [];

    protected function setUp(): void
    {
        global $_GESTOR, $_CONFIG;
        $this->backup = [$_SERVER, $_ENV, $_GESTOR, $_CONFIG];
        $this->authPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-bl059-' . bin2hex(random_bytes(4));
        mkdir($this->authPath);
        $_GESTOR['AUTH_PATH'] = $this->authPath;
        $_CONFIG['oauth-trusted-proxy-ips'] = [];
        unset($_ENV['SITE_PRIMARY_DOMAIN'], $_ENV['SITE_PARKED_DOMAINS']);
    }

    protected function tearDown(): void
    {
        global $_GESTOR, $_CONFIG;
        foreach (glob($this->authPath . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $pasta) rmdir($pasta);
        if (is_dir($this->authPath)) rmdir($this->authPath);
        [$_SERVER, $_ENV, $_GESTOR, $_CONFIG] = $this->backup;
    }

    private function instalacao(string ...$dominios): void
    {
        foreach ($dominios as $d) mkdir($this->authPath . DIRECTORY_SEPARATOR . $d);
    }

    private function requisicao(string $host, bool $https = false): void
    {
        $_SERVER = ['HTTP_HOST' => $host, 'REMOTE_ADDR' => '203.0.113.9', 'SERVER_NAME' => $host];
        if ($https) $_SERVER['HTTPS'] = 'on';
    }

    public function testPublicInstallationHostIsForcedToHttpsBehindUntrustedProxy(): void
    {
        $this->instalacao('conn2flow.com');
        $this->requisicao('conn2flow.com');
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        self::assertSame('https://conn2flow.com', oauth_redirect_origin());
        self::assertSame('https://conn2flow.com/oauth-callback/?provider=google', oauth_redirect_uri('google', false));
    }

    public function testExplicitPrimaryInParkStillForcesHttpsOnTheRequestHost(): void
    {
        $this->instalacao('conn2flow.com');
        $_ENV['SITE_PRIMARY_DOMAIN'] = 'conn2flow.com';
        $this->requisicao('conn2flow.com');

        self::assertSame('https://conn2flow.com', oauth_redirect_origin());
    }

    public function testEmptyPrimaryFallsBackToTheSinglePublicInstallationDomain(): void
    {
        $this->instalacao('conn2flow.com', 'conn2flow.local');
        self::assertSame('conn2flow.com', oauth_dominio_primario());

        // Acesso por IP público fora do parque: o callback vai para o domínio detectado.
        $this->requisicao('93.184.216.34');
        self::assertSame('https://conn2flow.com', oauth_redirect_origin());
    }

    public function testExplicitPrimaryOverridesTheDetectedDomain(): void
    {
        $this->instalacao('conn2flow.com', 'conn2flow.com.br');
        self::assertSame('', oauth_dominio_primario(), 'dois domínios públicos: sem escolha automática');

        $_ENV['SITE_PRIMARY_DOMAIN'] = 'conn2flow.com.br';
        self::assertSame('conn2flow.com.br', oauth_dominio_primario());
        $this->requisicao('93.184.216.34');
        self::assertSame('https://conn2flow.com.br', oauth_redirect_origin());
    }

    public function testLocalInstallationKeepsTheRealRequestScheme(): void
    {
        $this->instalacao('conn2flow.local');
        self::assertSame('', oauth_dominio_primario());

        $this->requisicao('conn2flow.local');
        self::assertSame('http://conn2flow.local', oauth_redirect_origin());
        $this->requisicao('conn2flow.local:8443', true);
        self::assertSame('https://conn2flow.local:8443', oauth_redirect_origin());
    }

    public function testLocalHostWithProductionAuthCopyDoesNotFallBack(): void
    {
        // preview.local com autenticacoes/ copiada da produção (um domínio público) e sem primário.
        $this->instalacao('conn2flow.com', 'preview.local');
        $this->requisicao('preview.local');
        self::assertSame('http://preview.local', oauth_redirect_origin());
        self::assertTrue(oauth_navegador_na_origem_publica());

        // Primário explícito continua valendo para host local.
        $_ENV['SITE_PRIMARY_DOMAIN'] = 'conn2flow.com';
        self::assertSame('https://conn2flow.com', oauth_redirect_origin());
        self::assertFalse(oauth_navegador_na_origem_publica());
    }

    public function testUntrustedTlsProxyDoesNotLoop(): void
    {
        // Cloudflare Flexible sem TRUSTED_PROXY_IPS: o servidor vê http, a origem pública é https.
        $this->instalacao('conn2flow.com');
        $this->requisicao('conn2flow.com');
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        self::assertSame('http://conn2flow.com', oauth_browser_origin());
        self::assertSame('https://conn2flow.com', oauth_redirect_origin());
        self::assertTrue(oauth_navegador_na_origem_publica(), 'mesmo host: não redireciona (sem laço)');

        // Host diferente (IP público fora do parque) continua redirecionando ao domínio detectado.
        $this->requisicao('93.184.216.34');
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        self::assertFalse(oauth_navegador_na_origem_publica());
    }

    public function testEffectiveAuthorityIgnoresSchemeAndDefaultPorts(): void
    {
        self::assertSame('conn2flow.com', oauth_autoridade_efetiva('http://conn2flow.com'));
        self::assertSame('conn2flow.com', oauth_autoridade_efetiva('https://Conn2Flow.com:443'));
        self::assertSame('conn2flow.com:8443', oauth_autoridade_efetiva('https://conn2flow.com:8443'));
        self::assertSame('', oauth_autoridade_efetiva(''));
    }

    public function testSocialLoginAndLinkCompareByAuthority(): void
    {
        $fonte = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        self::assertSame(2, substr_count($fonte, '!oauth_navegador_na_origem_publica()'));
        self::assertStringNotContainsString('!== oauth_browser_origin()', $fonte);
    }

    public function testExplicitValueArgumentOverridesEnvForAdminPreview(): void
    {
        $this->instalacao('conn2flow.com');
        $_ENV['SITE_PRIMARY_DOMAIN'] = 'conn2flow.com';
        self::assertSame('conn2flow.com', oauth_dominio_primario(''), 'vazio recém-salvo usa o detectado');
        self::assertSame('outro.example', oauth_dominio_primario('Outro.example'));
    }

    public function testPublicHostOnNonStandardPortIsPreserved(): void
    {
        $this->instalacao('conn2flow.com');
        $this->requisicao('conn2flow.com:8080');

        self::assertSame('http://conn2flow.com:8080', oauth_redirect_origin());
    }
}

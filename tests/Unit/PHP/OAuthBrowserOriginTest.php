<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth.php';

final class OAuthBrowserOriginTest extends TestCase
{
    public function testDirectRequestUsesTheBrowserHostAndPort(): void
    {
        self::assertSame('https://conn2flow.local:8443', oauth_request_origin([
            'HTTP_HOST' => 'Conn2Flow.local:8443', 'HTTPS' => 'on', 'SERVER_NAME' => 'configured.example',
        ]));
        self::assertSame('http://[::1]:8080', oauth_request_origin(['HTTP_HOST' => '[::1]:8080']));
    }

    public function testOnlyTheConfiguredProxyMayOverrideTheAuthorityAndScheme(): void
    {
        $request = [
            'REMOTE_ADDR' => '10.0.0.8', 'HTTP_HOST' => 'conn2flow.local',
            'HTTP_X_FORWARDED_HOST' => 'conn2flow-dev.conn2flow.com', 'HTTP_X_FORWARDED_PROTO' => 'https',
        ];
        self::assertSame('https://conn2flow-dev.conn2flow.com', oauth_request_origin($request, ['10.0.0.8']));
        self::assertSame('http://conn2flow.local', oauth_request_origin($request, ['10.0.0.9']));
    }

    public function testInvalidAuthoritiesAndForwardedListsAreRejected(): void
    {
        foreach (["good.example\r\nX-Extra: 1", 'good.example@evil.example', 'good.example/path',
            'good.example, evil.example', 'good.example:65536', 'good.example%2F', 'good.example<script>'] as $host) {
            self::assertSame('', oauth_request_origin(['HTTP_HOST' => $host]), $host);
            self::assertSame('http://good.example', oauth_request_origin([
                'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_HOST' => $host,
                'HTTP_X_FORWARDED_PROTO' => 'https,http', 'HTTP_HOST' => 'good.example',
            ], ['127.0.0.1']));
        }
    }

    public function testCallbackUsesCliFallbackOnlyWithoutAnHttpAuthority(): void
    {
        global $_GESTOR, $_CONFIG;
        $previous = [$_SERVER, $_GESTOR, $_CONFIG];
        try {
            $_SERVER = ['SERVER_NAME' => 'internal.example'];
            $_GESTOR['url-full-http'] = 'https://cli.example/';
            self::assertSame('https://cli.example/oauth-callback/?provider=google', oauth_redirect_uri('google'));
            $_SERVER['HTTP_HOST'] = 'good.example/path';
            self::assertSame('', oauth_redirect_uri('google', false));
            $_SERVER['HTTP_HOST'] = 'public.example';
            $_SERVER['HTTPS'] = 'on';
            self::assertSame('https://public.example/oauth-callback/?provider=meta', oauth_redirect_uri('meta', false));
            self::assertSame('', oauth_redirect_uri('other', false));
        } finally {
            [$_SERVER, $_GESTOR, $_CONFIG] = $previous;
        }
    }
}

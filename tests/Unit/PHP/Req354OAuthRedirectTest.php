<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-354 / BATCH-364 — C-AUTH-004 protegia o `url_redirect` do oauth-authenticate, que levava os tokens na
 * query. A REQ-375 encerrou esse fluxo: a proteção passa a ser não existir entrega de token por URL.
 * A resposta 410 das páginas é provada por HTTP em `OauthEncerradoReq375IntegracaoTest`.
 */
final class Req354OAuthRedirectTest extends TestCase
{
    public function testModuloNaoEmiteNemEntregaTokenPorUrl(): void
    {
        $fonte = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        foreach (['url_redirect', 'oauth2_gerar_token', 'access_token', 'refresh_token', 'pending_oauth_', 'perfil_usuario_oauth_authenticate',
            'perfil_usuario_oauth_entregar_tokens', "header('Location: ' . \$redirect_url)"] as $trecho) {
            self::assertStringNotContainsString($trecho, $fonte, $trecho);
        }
        foreach (['oauth-authenticate', 'oauth-authenticate-2fa'] as $opcao) {
            self::assertMatchesRegularExpression("/case '$opcao':[^;]*(case [^;]*)?require_once [^;]*oauth-canais\\.php';\\s*oauth_encerrado_responder\\(/", $fonte, $opcao);
        }
    }

    public function testSoOsDoisCanaisInternosEmitemTokensOauth(): void
    {
        $emissores = [];
        foreach (['bibliotecas', 'controladores', 'modulos'] as $pasta) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT . '/' . $pasta, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
                if ($arquivo->getExtension() !== 'php') continue;
                $fonte = (string) file_get_contents($arquivo->getPathname());
                $total = preg_match_all('/(?<!function )oauth2_gerar_token_client_credentials\(/', $fonte);
                if ($total) $emissores[$arquivo->getFilename()] = $total;
            }
        }
        ksort($emissores);
        // `oauth2.php` é a renovação, que copia o canal decidido por `oauth_renovacao_decidir()`.
        self::assertSame(['api-auth.php' => 1, 'autenticacao.php' => 1, 'oauth2.php' => 1], $emissores);
    }
}

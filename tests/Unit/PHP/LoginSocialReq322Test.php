<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth.php';

/**
 * REQ-322: guias do Login Social sem marcador cru, "Testar conexão", trava do /signin/,
 * login social antes do login local e coluna E-mail em /usuarios/.
 */
final class LoginSocialReq322Test extends TestCase
{
    private array $previousGestor;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->previousGestor = $_GESTOR ?? [];
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        $_GESTOR['modulo-id'] = 'admin-environment';
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->previousGestor;
    }

    private static function http(array|false $resposta, ?array &$chamadas = null): callable
    {
        $chamadas = [];
        return function (string $metodo, string $url, array $dados) use ($resposta, &$chamadas) {
            $chamadas[] = [$metodo, $url, $dados];
            return $resposta;
        };
    }

    private static function fonte(string $relativo): string
    {
        return str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $relativo));
    }

    public function testGoogleAcceptsTheClientWhenOnlyTheCodeIsRefused(): void
    {
        $id = '123456789012-abcdef.apps.googleusercontent.com';
        $http = self::http(['error' => 'invalid_grant'], $chamadas);
        self::assertSame(['ok' => true, 'code' => 'ok'], oauth_testar_credenciais('google', $id, 'segredo', $http));
        self::assertSame('POST', $chamadas[0][0]);
        self::assertSame('https://oauth2.googleapis.com/token', $chamadas[0][1]);
        self::assertSame('authorization_code', $chamadas[0][2]['grant_type']);
        self::assertSame($id, $chamadas[0][2]['client_id']);
        // Com redirect_uri o Google recusa o host (.local) antes de conferir o cliente (medido no Lab).
        self::assertArrayNotHasKey('redirect_uri', $chamadas[0][2]);

        self::assertSame('credentials', oauth_testar_credenciais('google', $id, 'errado', self::http(['error' => 'invalid_client']))['code']);
        self::assertSame('network', oauth_testar_credenciais('google', $id, 'segredo', self::http(false))['code']);
        self::assertSame('unexpected', oauth_testar_credenciais('google', $id, 'segredo', self::http(['error' => 'x']))['code']);
    }

    public function testMetaNeedsAnAppToken(): void
    {
        $http = self::http(['access_token' => '1|abc', 'token_type' => 'bearer'], $chamadas);
        self::assertTrue(oauth_testar_credenciais('meta', '1234567890', 'segredo', $http)['ok']);
        self::assertSame('GET', $chamadas[0][0]);
        self::assertSame('client_credentials', $chamadas[0][2]['grant_type']);
        self::assertSame('credentials', oauth_testar_credenciais('meta', '1234567890', 'x', self::http(['error' => ['code' => 101]]))['code']);
    }

    public function testInvalidInputNeverReachesTheProvider(): void
    {
        $http = self::http(['error' => 'invalid_grant'], $chamadas);
        self::assertSame('missing', oauth_testar_credenciais('google', '', 'x', $http)['code']);
        self::assertSame('missing', oauth_testar_credenciais('meta', '1234567890', '  ', $http)['code']);
        self::assertSame('format', oauth_testar_credenciais('google', 'cliente-qualquer', 'x', $http)['code']);
        self::assertSame('format', oauth_testar_credenciais('meta', 'app-abc', 'x', $http)['code']);
        self::assertSame('provider', oauth_testar_credenciais('github', '1', 'x', $http)['code']);
        self::assertSame([], $chamadas);
    }

    public function testProviderIsAvailableOnlyWhenEnabledAndTested(): void
    {
        self::assertTrue(oauth_provedor_disponivel('google', ['AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true']));
        self::assertFalse(oauth_provedor_disponivel('google', ['AUTH_METHOD_GOOGLE_ACTIVE' => 'true']));
        self::assertFalse(oauth_provedor_disponivel('meta', ['AUTH_METHOD_META_ACTIVE' => 'false', 'AUTH_METHOD_META_TESTED' => 'true']));
        self::assertFalse(oauth_provedor_disponivel('github', ['AUTH_METHOD_GITHUB_ACTIVE' => 'true', 'AUTH_METHOD_GITHUB_TESTED' => 'true']));
    }

    public function testSavingResetsTheTestOnlyWhenCredentialsChangeOrTheProviderIsOff(): void
    {
        $atual = [
            'AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true',
            'OAUTH_GOOGLE_CLIENT_ID' => 'id', 'OAUTH_GOOGLE_CLIENT_SECRET' => 's',
            'AUTH_METHOD_META_ACTIVE' => 'true', 'AUTH_METHOD_META_TESTED' => 'true',
            'OAUTH_META_APP_ID' => '123', 'OAUTH_META_APP_SECRET' => 'm',
        ];
        $mesmo = [
            'AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'OAUTH_GOOGLE_CLIENT_ID' => 'id', 'OAUTH_GOOGLE_CLIENT_SECRET' => 's',
            'AUTH_METHOD_META_ACTIVE' => 'true', 'OAUTH_META_APP_ID' => '123', 'OAUTH_META_APP_SECRET' => 'm',
        ];
        self::assertSame($mesmo, admin_environment_oauth_teste_reset($mesmo, $atual));

        $trocado = admin_environment_oauth_teste_reset(['OAUTH_GOOGLE_CLIENT_SECRET' => 'novo'] + $mesmo, $atual);
        self::assertSame('false', $trocado['AUTH_METHOD_GOOGLE_TESTED']);
        self::assertArrayNotHasKey('AUTH_METHOD_META_TESTED', $trocado);

        $desligado = admin_environment_oauth_teste_reset(['AUTH_METHOD_META_ACTIVE' => 'false'] + $mesmo, $atual);
        self::assertSame('false', $desligado['AUTH_METHOD_META_TESTED']);
        self::assertArrayNotHasKey('AUTH_METHOD_GOOGLE_TESTED', $desligado);

        // Salvamento parcial (outra aba) não grava as flags; teste que já não vale também não.
        self::assertSame(['LANGUAGES' => 'en'], admin_environment_oauth_teste_reset(['LANGUAGES' => 'en'], $atual));
        self::assertSame(['AUTH_METHOD_GOOGLE_ACTIVE' => 'false'], admin_environment_oauth_teste_reset(['AUTH_METHOD_GOOGLE_ACTIVE' => 'false'], []));
    }

    public function testEveryLoginSocialMarkerIsReplacedInBothLanguages(): void
    {
        $dados = [
            'oauth_browser_origin' => 'https://conn2flow.local',
            'auth_method_google_active' => 'true', 'auth_method_google_tested' => 'true',
            'oauth_google_client_id' => 'g-id', 'oauth_google_client_secret' => 'g-s',
            'oauth_google_redirect_uri' => 'https://conn2flow.local/oauth-callback/?provider=google',
            'auth_method_meta_active' => 'false', 'auth_method_meta_tested' => 'true',
            'oauth_meta_app_id' => '123', 'oauth_meta_app_secret' => 'm-s',
            'oauth_meta_redirect_uri' => 'https://conn2flow.local/oauth-callback/?provider=meta',
        ];
        $marcadores = admin_environment_oauth_marcadores($dados, ['ok' => 'OK', 'pendente' => 'PENDENTE']);
        self::assertSame('', $marcadores['#auth-google-section-class#']);
        self::assertSame('hidden', $marcadores['#auth-meta-section-class#']);
        self::assertSame('true', $marcadores['#oauth-google-tested#']);
        self::assertSame('false', $marcadores['#oauth-meta-tested#'], 'desligado nunca conta como testado');
        self::assertSame('PENDENTE', $marcadores['#oauth-meta-test-status#']);

        foreach (['pt-br', 'en'] as $lang) {
            $html = self::fonte("modulos/admin-environment/resources/$lang/pages/admin-environment/admin-environment.html");
            $html = modelo_var_troca_tudo($html, $marcadores);
            self::assertDoesNotMatchRegularExpression('/#(oauth|auth-(google|meta))-[a-z-]+#/', $html, $lang);
            self::assertSame(2, substr_count($html, 'value="https://conn2flow.local/oauth-callback/?provider=google"'), $lang);
            self::assertSame(2, substr_count($html, 'value="https://conn2flow.local/oauth-callback/?provider=meta"'), $lang);

            // Cada guia mora dentro da seção do seu provedor: o mesmo switch esconde guia e campos.
            foreach (['google' => 'oauth-guide-google', 'meta' => 'oauth-guide-meta'] as $p => $guia) {
                $ini = strpos($html, '<div id="auth-' . $p . '-section"');
                $fim = strpos($html, 'data-oauth-test-status="' . $p . '"');
                self::assertNotFalse($ini, $lang);
                $secao = substr($html, $ini, $fim - $ini);
                self::assertStringContainsString('@[[' . $guia . ']]@', $secao, $lang);
                self::assertStringContainsString('data-oauth-test="' . $p . '"', $secao, $lang);
            }
            self::assertStringNotContainsString('oauth-guide-title', $html, $lang);
        }
    }

    public function testTestVariablesExistInBothLanguages(): void
    {
        $manifesto = json_decode(self::fonte('modulos/admin-environment/admin-environment.json'), true);
        foreach (['pt-br', 'en'] as $lang) {
            $ids = array_column($manifesto['resources'][$lang]['variables'], 'id');
            foreach (['button', 'status-ok', 'status-pending', 'ok', 'provider', 'missing', 'format', 'network', 'credentials', 'unexpected'] as $id) {
                self::assertContains('oauth-test-' . $id, $ids, $lang);
            }
        }
        $controlador = self::fonte('modulos/admin-environment/admin-environment.php');
        self::assertStringContainsString("case 'testar-oauth': admin_environment_ajax_testar_oauth(); break;", $controlador);
        self::assertStringContainsString('admin_environment_oauth_teste_reset($data, $_ENV)', $controlador);
    }

    public function testSigninRendersSocialFirstWithOfficialLogosAndRequiresTheTest(): void
    {
        foreach (['pt-br', 'en'] as $lang) {
            foreach (['pages', 'components'] as $tipo) {
                $html = self::fonte("modulos/perfil-usuario/resources/$lang/$tipo/acessar-sistema/acessar-sistema.html");
                $social = strpos($html, '#login-social#');
                self::assertNotFalse($social);
                self::assertLessThan(strpos($html, '<!-- login-local < -->'), $social, "$lang/$tipo");
                self::assertGreaterThan(strpos($html, '<!-- formulario < -->'), $social, "$lang/$tipo");
            }

            $componente = self::fonte("modulos/perfil-usuario/resources/$lang/components/perfil-usuario-login-metodos/perfil-usuario-login-metodos.html");
            self::assertLessThan(strpos($componente, '<!-- social-divisor < -->'), strpos($componente, '<!-- social-botao -->'), 'botões antes do "ou"');
            self::assertStringContainsString('fill="#4285F4"', $componente);
            self::assertStringContainsString('fill="#1877F2"', $componente);
            self::assertStringNotContainsString('#sigla#', $componente);
            self::assertStringNotContainsString('bg-rose-600', $componente);
        }

        $controlador = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        self::assertSame(2, substr_count($controlador, "\$googleAtivo = oauth_provedor_disponivel('google');"));
        self::assertSame(2, substr_count($controlador, 'oauth_provedor_disponivel($provider) ? oauth_redirect_url($provider) : false'));
        self::assertStringNotContainsString("\$googleAtivo = ((\$_ENV['AUTH_METHOD_GOOGLE_ACTIVE']", $controlador);
    }

    public function testUsersListShowsEmailInsteadOfAccountName(): void
    {
        $controlador = self::fonte('modulos/usuarios/usuarios.php');
        $listar = substr($controlador, strpos($controlador, "case 'listar':"));
        $listar = substr($listar, 0, strpos($listar, 'break;'));
        self::assertStringContainsString("'id' => 'email',", $listar);
        self::assertStringContainsString("'form-email-label'", $listar);
        self::assertStringNotContainsString('nome_conta', $listar);
    }
}

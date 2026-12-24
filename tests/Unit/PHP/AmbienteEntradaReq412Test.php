<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-412 / BATCH-422: quem ainda consegue entrar depois da mudança. Só as funções puras. */
final class AmbienteEntradaReq412Test extends TestCase
{
    private const SEM_SENHA = ['AUTH_METHOD_PASSWORD_ACTIVE' => 'false'];
    private const ENVIO = ['EMAIL_ACTIVE' => 'true', 'EMAIL_HOST' => 'smtp.x'];
    private const EXIGE = ['AUTH_2FA_REQUIRED' => 'true'];

    private array $gestorAnterior;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->gestorAnterior = $_GESTOR;
        $_GESTOR = ['ajax' => true, 'ajax-opcao' => 'test-bootstrap'] + $_GESTOR;
        $_GESTOR['bibliotecas-dados'] = ['interface' => ['interface.php'], 'html' => ['html.php']] + ($_GESTOR['bibliotecas-dados'] ?? []);
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->gestorAnterior;
    }

    public function testMeiosDeEntrada(): void
    {
        $codigo = self::SEM_SENHA + ['AUTH_METHOD_EMAIL_ACTIVE' => 'true'];
        $google = self::SEM_SENHA + ['AUTH_METHOD_GOOGLE_ACTIVE' => 'true'];
        $semMetodo = self::EXIGE + ['AUTH_2FA_METHOD_APP' => 'false', 'AUTH_2FA_METHOD_EMAIL' => 'false'];
        $turnstile = ['CAPTCHA_PROVIDER' => 'cloudflare-turnstile', 'TURNSTILE_SITE_KEY' => 'x'];
        $desvio = ['MAIL_REDIRECT_TO' => 'teste@exemplo.com'];
        // [configuração, sem fator, aplicativo, e-mail]
        foreach ([
            'padrão' => [[], true, true, false],
            'padrão com envio' => [self::ENVIO, true, true, true],
            'nenhum método' => [self::SEM_SENHA, false, false, false],
            'código sem envio' => [$codigo, false, false, false],
            'código sem servidor' => [$codigo + ['EMAIL_ACTIVE' => 'true'], false, false, false],
            'código com envio' => [$codigo + self::ENVIO, true, true, true],
            'google sem teste' => [$google, false, false, false],
            'google testado' => [$google + ['AUTH_METHOD_GOOGLE_TESTED' => 'true'], true, true, false],
            'turnstile sem segredo' => [$turnstile, false, false, false],
            'turnstile sem segredo, com google testado' => [$turnstile + $google + ['AUTH_METHOD_GOOGLE_TESTED' => 'true'], true, true, false],
            'turnstile completo' => [$turnstile + ['TURNSTILE_SECRET_KEY' => 'y'], true, true, false],
            'turnstile sem segredo, código com envio' => [$turnstile + $codigo + self::ENVIO, false, false, false],
            'reCAPTCHA sem chaves só aparece depois de falhas' => [['CAPTCHA_PROVIDER' => 'google-recaptcha'], true, true, false],
            'envio escrito como 1' => [$codigo + ['EMAIL_ACTIVE' => '1', 'EMAIL_HOST' => 'smtp.x'], true, true, true],
            'login só aceita true' => [['AUTH_METHOD_PASSWORD_ACTIVE' => 'TRUE'], false, false, false],
            'código redirecionado' => [$codigo + self::ENVIO + $desvio + ['APP_ENV' => 'development'], false, false, false],
            'redirecionamento travado em produção' => [$codigo + self::ENVIO + $desvio + ['APP_ENV' => 'production'], true, true, true],
            'exigência' => [self::EXIGE, true, true, false],
            'exigência sem método' => [$semMetodo, false, true, false],
            'exigência só por e-mail, sem envio' => [self::EXIGE + ['AUTH_2FA_METHOD_APP' => 'false'], false, true, false],
            'exigência só por e-mail, com envio' => [self::EXIGE + ['AUTH_2FA_METHOD_APP' => 'false'] + self::ENVIO, true, true, true],
        ] as $caso => $esperado) {
            $env = array_shift($esperado);
            self::assertSame($esperado, array_map(static fn($fator) => admin_environment_entrada_possivel($env, $fator), ['', 'app', 'email']), $caso);
        }
    }

    public function testSoRecusaOQuePiora(): void
    {
        $contas = [['perfil' => '3', 'fator' => ''], ['perfil' => '7', 'fator' => 'app']];
        $restrito = static fn($perfis) => ['SITE_RESTRICTED_ACCESS' => 'true', 'SITE_RESTRICTED_PROFILES' => $perfis];
        $semMetodo = self::EXIGE + ['AUTH_2FA_METHOD_APP' => 'false', 'AUTH_2FA_METHOD_EMAIL' => 'false'];
        self::assertSame('OK', admin_environment_entrada_decidir($contas, [], $restrito('')));
        self::assertSame('OK', admin_environment_entrada_decidir($contas, [], $restrito('9,7')));
        self::assertSame('ENTRADA_RESTRITA', admin_environment_entrada_decidir($contas, [], $restrito('9')));
        self::assertSame('ENTRADA_SEM_METODO', admin_environment_entrada_decidir($contas, [], self::SEM_SENHA));
        // Basta um administrador que entre; o que passa pela restrição precisa ser o mesmo que tem o fator.
        self::assertSame('OK', admin_environment_entrada_decidir($contas, [], $semMetodo));
        self::assertSame('ENTRADA_SEM_METODO', admin_environment_entrada_decidir($contas, [], $semMetodo + $restrito('3')));
        self::assertSame('OK', admin_environment_entrada_decidir($contas, $restrito('9'), $restrito('8')), 'já estava fora');
        self::assertSame('ENTRADA_SEM_METODO', admin_environment_entrada_decidir([], [], self::SEM_SENHA), 'sem administrador conhecido, o primeiro fator ainda é protegido');
    }

    /** A tela, o resumo e a proteção leem cada chave como o runtime. */
    public function testLeituraIgualADoRuntime(): void
    {
        foreach (['true' => [true, true], '1' => [true, false], 'on' => [true, false], 'TRUE' => [true, false], 'yes' => [true, false],
            'false' => [false, false], '0' => [false, false], '' => [false, false], 'talvez' => [false, false]] as $valor => [$config, $exato]) {
            $valor = (string)$valor;
            foreach (['SITE_RESTRICTED_ACCESS', 'EMAIL_ACTIVE', 'USUARIO_RECAPTCHA_ACTIVE', 'USUARIO_RECAPTCHA_V2_ACTIVE'] as $chave) {
                self::assertSame($config, admin_environment_ligado([$chave => $valor], $chave), "$chave=$valor");
            }
            foreach (['AUTH_METHOD_PASSWORD_ACTIVE', 'AUTH_2FA_REQUIRED', 'SIGNUP_PUBLIC_ENABLED'] as $chave) {
                self::assertSame($exato, admin_environment_ligado([$chave => $valor], $chave), "$chave=$valor");
            }
            self::assertSame($config ? 'google-recaptcha' : 'none', admin_environment_captcha_efetivo(['CAPTCHA_PROVIDER' => '', 'USUARIO_RECAPTCHA_ACTIVE' => $valor]));
        }
        self::assertTrue(admin_environment_ligado([], 'AUTH_METHOD_PASSWORD_ACTIVE'), 'ausente vale o padrão');
        self::assertFalse(admin_environment_ligado([], 'SITE_RESTRICTED_ACCESS'));
        self::assertSame([], admin_environment_controle_mudou(['SITE_RESTRICTED_ACCESS' => 'true'], ['SITE_RESTRICTED_ACCESS' => '1']));
        self::assertSame(['CAPTCHA_PROVIDER'], admin_environment_controle_mudou(['CAPTCHA_PROVIDER' => 'none'], ['USUARIO_RECAPTCHA_ACTIVE' => 'on']));
        self::assertSame('ENTRADA_RESTRITA', admin_environment_entrada_decidir([['perfil' => '3', 'fator' => '']], [], ['SITE_RESTRICTED_ACCESS' => 'on', 'SITE_RESTRICTED_PROFILES' => '9']));
    }

    /** Toda configuração crítica tem nome e efeito nos dois idiomas, e nenhum segredo está entre elas. */
    public function testTextosDasCriticas(): void
    {
        $recursos = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.json'), true)['resources'];
        foreach ($recursos as $idioma => $doIdioma) {
            $textos = array_column($doIdioma['variables'], 'value', 'id');
            foreach (admin_environment_criticas() as $assunto => $chaves) {
                if ($assunto !== 'redirect') self::assertNotEmpty($textos['critical-effect-' . $assunto] ?? '', "$idioma $assunto");
                foreach (array_keys($chaves) as $chave) self::assertNotEmpty($textos['critical-label-' . str_replace('_', '-', strtolower($chave))] ?? '', "$idioma $chave");
            }
        }
        self::assertSame([], array_intersect(array_keys(admin_environment_controle_chaves()), ambiente_segredos_catalogo()));
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SiteDomainsReq327Test extends TestCase
{
    private string $root;
    private array $previous;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->previous = [$_GESTOR, $_SERVER, $_ENV, $_POST, $_REQUEST];
        $this->root = sys_get_temp_dir() . '/c2f-domains-' . bin2hex(random_bytes(8));
        foreach (['install.example', 'localhost', '.hidden.example', 'not_a_host'] as $dir) {
            mkdir($this->root . '/' . $dir, 0700, true);
        }
        touch($this->root . '/regular.example');
        $_GESTOR['AUTH_PATH'] = $this->root . '/';
        $_GESTOR['AUTH_PATH_SERVER'] = $this->root . '/install.example/';
        $_SERVER['SERVER_NAME'] = 'install.example';
        unset($_ENV['SITE_PRIMARY_DOMAIN'], $_ENV['SITE_PARKED_DOMAINS']);
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        [$_GESTOR, $_SERVER, $_ENV, $_POST, $_REQUEST] = $this->previous;
        foreach (['regular.example', 'install.example/.env', 'install.example/.env.lock'] as $file) {
            $path = $this->root . '/' . $file;
            if (is_file($path)) unlink($path);
        }
        foreach (['install.example', 'localhost', '.hidden.example', 'not_a_host'] as $dir) {
            rmdir($this->root . '/' . $dir);
        }
        rmdir($this->root);
    }

    public function testHostnameNormalizationAndRejection(): void
    {
        self::assertSame('www.example.com', gestor_dominio_normalizar(' HTTPS://WWW.EXAMPLE.COM:8443/path?q=1#fragment '));
        self::assertSame('example.com', gestor_dominio_normalizar('example.com./'));
        self::assertSame('127.0.0.1', gestor_dominio_normalizar('127.0.0.1:99999'));
        foreach ([
            '', 'x..example.com', 'example.com..', '*.example.com', '-x.example.com', 'x_.example.com',
            'host name.example', 'example.com:abc', 'user@example.com', 'good.example\bad',
            'good.example/a b', "good.example\nVAR=one", "\0good.example", str_repeat('a', 64) . '.example',
        ] as $invalid) {
            self::assertSame('', gestor_dominio_normalizar($invalid), json_encode($invalid));
        }
    }

    public function testParqueJoinsDirectoriesAndSanitizedParkedDomains(): void
    {
        $_ENV['SITE_PARKED_DOMAINS'] = 'HTTPS://PARKED.EXAMPLE/a,install.example,parked.example,*.invalid,second.example';
        self::assertSame(['install.example'], gestor_dominios_instalacao());
        self::assertSame(['parked.example', 'second.example'], gestor_dominios_estacionados());
        self::assertSame(['install.example', 'parked.example', 'second.example'], gestor_dominios_parque());

        self::assertSame('install.example', gestor_dominio_primario(false));
        $_ENV['SITE_PRIMARY_DOMAIN'] = 'HTTPS://PARKED.EXAMPLE/';
        self::assertSame('parked.example', gestor_dominio_primario(false));
        $_ENV['SITE_PRIMARY_DOMAIN'] = 'regular.example';
        self::assertSame('install.example', gestor_dominio_primario(false));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPrimaryAppliesTheProjectHookAndValidatesTheResult(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';
        $manager = HookManager::getInstance();
        $loaded = new ReflectionProperty(HookManager::class, 'loaded');
        $loaded->setValue($manager, ['gestor' => ['dominio.primario' => true], '*' => ['dominio.primario' => true]]);
        $filters = new ReflectionProperty(HookManager::class, 'filters');
        $filters->setValue($manager, [
            'gestor' => ['dominio.primario' => [[
                'callback' => static fn(string $domain): string => 'canonical.' . $domain,
                'prioridade' => 10,
            ]]],
        ]);
        self::assertSame('canonical.install.example', gestor_dominio_primario());
        $filters->setValue($manager, [
            'gestor' => ['dominio.primario' => [[
                'callback' => static fn(): string => '*.invalid',
                'prioridade' => 10,
            ]]],
        ]);
        self::assertSame('install.example', gestor_dominio_primario());
    }

    public function testOAuthUsesThePublicPrimaryForPrivateAndUnlistedOrigins(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth.php';
        $_ENV['SITE_PRIMARY_DOMAIN'] = 'primary.example';
        $_ENV['SITE_PARKED_DOMAINS'] = 'primary.example,public.example,preview.local,10.1.2.3';
        $_SERVER['HTTPS'] = 'on';

        foreach (['preview.local', '10.1.2.3:8080', '[::1]:8443', 'unknown.example'] as $host) {
            $_SERVER['HTTP_HOST'] = $host;
            self::assertSame('https://primary.example/oauth-callback/?provider=google', oauth_redirect_uri('google', false));
        }
        foreach (['install.example', 'public.example:8443'] as $host) {
            $_SERVER['HTTP_HOST'] = $host;
            self::assertSame("https://$host/oauth-callback/?provider=meta", oauth_redirect_uri('meta', false));
        }
        $_SERVER['HTTP_HOST'] = 'preview.local';
        // Primario local explicito mantem o host local.
        foreach (['preview.local', '10.1.2.3'] as $primary) {
            $_ENV['SITE_PRIMARY_DOMAIN'] = $primary;
            self::assertSame('https://preview.local/oauth-callback/?provider=meta', oauth_redirect_uri('meta', false));
        }
        // Vazio ou nao listado com host LOCAL: o fallback do BL-059 nao se aplica (item 3, sem
        // regressao local); preview.local com copia das autenticacoes da producao mantem a origem.
        foreach (['', 'unknown.example'] as $primary) {
            $_ENV['SITE_PRIMARY_DOMAIN'] = $primary;
            self::assertSame('https://preview.local/oauth-callback/?provider=meta', oauth_redirect_uri('meta', false));
        }
        // Com host PUBLICO fora do parque, o fallback vai para o dominio publico da instalacao.
        $_SERVER['HTTP_HOST'] = 'unknown.example';
        foreach (['', 'unknown.example'] as $primary) {
            $_ENV['SITE_PRIMARY_DOMAIN'] = $primary;
            self::assertSame('https://install.example/oauth-callback/?provider=meta', oauth_redirect_uri('meta', false));
        }
    }

    public function testAdminShowsTheEffectiveFallbackDomainWhenPrimaryIsEmpty(): void
    {
        global $_GESTOR;
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        $_GESTOR['bibliotecas-dados']['oauth'] = ['oauth.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        $_GESTOR['modulo-id'] = 'admin-environment';
        $_GESTOR['variaveis']['admin-environment']['site-domains-detected'] = 'Detectado:';

        // Mesma fonte que o OAuth usa: um unico dominio publico na instalacao.
        $_ENV['SITE_PRIMARY_DOMAIN'] = '';
        self::assertSame('install.example', oauth_dominio_primario());
        $html = admin_environment_dominio_detectado_html(oauth_dominio_primario());
        self::assertStringContainsString('data-domain-detected', $html);
        self::assertStringContainsString('<strong class="break-all">install.example</strong>', $html);
        self::assertStringContainsString('Detectado:', $html);

        // Sem dominio detectado nada e exibido; valor hostil e escapado.
        self::assertSame('', admin_environment_dominio_detectado_html(''));
        self::assertStringNotContainsString('<script>', admin_environment_dominio_detectado_html('<script>x'));

        // Explicito prevalece sobre o fallback.
        $_ENV['SITE_PARKED_DOMAINS'] = 'explicit.example';
        $_ENV['SITE_PRIMARY_DOMAIN'] = 'explicit.example';
        self::assertSame('explicit.example', oauth_dominio_primario());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminSaveRejectsInvalidChangesAndPersistsBothValuesTogether(): void
    {
        global $_GESTOR;
        // REQ-407: mudar o domínio pede a operação dos segredos e a senha.
        if (!function_exists('gestor_usuario')) {
            eval('function gestor_usuario() { return ["id_usuarios" => 5]; } function gestor_acesso() { return true; } function log_disco() {}');
        }
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        $_GESTOR['bibliotecas-dados']['oauth'] = ['oauth.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        $_GESTOR['modulo-id'] = 'admin-environment';
        $_GESTOR['linguagem-padrao'] = 'pt-br';
        require_once dirname(__DIR__, 2) . '/Fixtures/OperadorComSenha.php';
        OperadorComSenha::montar('SenhaReq407!');
        foreach (['site-domains-protected', 'site-domains-invalid', 'site-domains-duplicate',
            'site-domains-primary-invalid', 'save-success'] as $id) {
            $_GESTOR['variaveis']['admin-environment'][$id] = $id;
        }
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_HOST'] = 'install.example';
        $GLOBALS['_CONFIG']['usuario-hash-password'] = 'segredo-de-teste';
        require_once dirname(__DIR__, 2) . '/Fixtures/AmbienteFormulario.php';
        $path = $this->root . '/install.example/.env';
        $original = "OTHER=keep\nSITE_PRIMARY_DOMAIN=install.example\nSITE_PARKED_DOMAINS=\n";
        file_put_contents($path, $original);

        foreach ([
            ['install.example', ['install.example'], 'site-domains-invalid'],
            ['install.example', 'HTTPS://INSTALL.EXAMPLE/', 'site-domains-protected'],
            ['', 'a.example,A.example', 'site-domains-duplicate'],
            ['', "ok.example,example.com\nOTHER=bad", 'site-domains-invalid'],
            ['missing.example', 'ok.example', 'site-domains-primary-invalid'],
        ] as [$primary, $parked, $error]) {
            $_POST = AmbienteFormulario::salvar(['site_primary_domain' => $primary, 'site_parked_domains' => $parked], admin_environment_versoes());
            admin_environment_ajax_salvar();
            self::assertSame(is_array($parked) ? 'FORMULARIO_INVALIDO' : $error, $_GESTOR['ajax-json']['code']);
            self::assertSame($original, file_get_contents($path));
            self::assertFileDoesNotExist($path . '.lock');
        }
        $_POST = AmbienteFormulario::salvar([
            'site_primary_domain' => ' PARKED.EXAMPLE ', 'site_parked_domains' => ' HTTPS://Parked.Example/a, second.example',
        ], admin_environment_versoes());
        admin_environment_ajax_salvar();
        // REQ-412: antes da senha vem o resumo; sem a confirmação nada é gravado.
        self::assertSame('MUDANCA_CONFIRMAR', $_GESTOR['ajax-json']['code']);
        self::assertSame($original, file_get_contents($path));
        $_POST['mudanca_confirmacao'] = $_GESTOR['ajax-json']['confirmacao'];
        admin_environment_ajax_salvar();
        self::assertSame('REAUTH_REQUIRED', $_GESTOR['ajax-json']['code']);
        self::assertSame($original, file_get_contents($path));
        $_POST['reautenticacao_senha'] = 'SenhaReq407!';
        admin_environment_ajax_salvar();
        self::assertSame('success', $_GESTOR['ajax-json']['status']);
        self::assertSame('https://parked.example/oauth-callback/?provider=google', $_GESTOR['ajax-json']['oauthUrls']['google']);
        self::assertSame('https://parked.example/exclusao-de-dados/', $_GESTOR['ajax-json']['oauthUrls']['deletionUrl']);
        self::assertSame('https://parked.example/_api/auth/meta-data-deletion', $_GESTOR['ajax-json']['oauthUrls']['deletionCallback']);
        self::assertSame("OTHER=keep\nSITE_PRIMARY_DOMAIN=parked.example\nSITE_PARKED_DOMAINS=parked.example,second.example\n", file_get_contents($path));

        $_POST = AmbienteFormulario::salvar(['site_primary_domain' => '', 'site_parked_domains' => ''], admin_environment_versoes());
        admin_environment_ajax_salvar();
        $_POST['mudanca_confirmacao'] = $_GESTOR['ajax-json']['confirmacao'];
        admin_environment_ajax_salvar();
        self::assertSame('success', $_GESTOR['ajax-json']['status']);
        self::assertSame("OTHER=keep\nSITE_PRIMARY_DOMAIN=\nSITE_PARKED_DOMAINS=\n", file_get_contents($path));
        self::assertSame(['install.example'], gestor_dominios_instalacao());
    }
}

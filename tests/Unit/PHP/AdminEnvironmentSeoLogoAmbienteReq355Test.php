<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/site-noindex.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/site-logo.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/sitemap.php';

if (!defined('SDD_NO_AUTORUN')) define('SDD_NO_AUTORUN', true);
require_once CONN2FLOW_GESTOR_ROOT . '/controladores/arquivo-estatico/arquivo-estatico.php';

/**
 * REQ-355 / BATCH-365, partição 4B — admin-environment:
 * - BL-068: bloqueio de indexação (global e por domínio), robots.txt, sitemap.xml e X-Robots-Tag;
 * - BL-046: logo do painel configurável (SITE_LOGO) com reserva no padrão;
 * - BL-060: APP_ENV pelo painel (confirmação ao cruzar produção) e interruptor do MAIL_REDIRECT_TO,
 *   mantida a trava de produção da REQ-304.
 */
final class AdminEnvironmentSeoLogoAmbienteReq355Test extends TestCase
{
    private array $previousGestor;
    private array $previousEnv;
    private array $previousServer;
    private string $root = '';

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->previousGestor = $_GESTOR;
        $this->previousEnv = $_ENV;
        $this->previousServer = $_SERVER;
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        $_GESTOR['modulo-id'] = 'admin-environment';
        unset($_ENV['SITE_NOINDEX'], $_ENV['SITE_NOINDEX_DOMAINS'], $_ENV['SITE_LOGO']);
        putenv('SITE_NOINDEX');
        putenv('SITE_NOINDEX_DOMAINS');
        putenv('SITE_LOGO');
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->previousGestor;
        $_ENV = $this->previousEnv;
        $_SERVER = $this->previousServer;
        if ($this->root !== '') {
            foreach (glob($this->root . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file)) unlink($file);
            }
            @rmdir($this->root);
        }
    }

    // ===== BL-068: biblioteca

    public function testHostsSaoNormalizadosEComCuringaDeSubdominio(): void
    {
        self::assertSame('conn2flow-dev.conn2flow.com', gestor_site_noindex_host_normalizar(' HTTPS://Conn2Flow-Dev.conn2flow.com:443/docs/ '));
        self::assertSame('*.trycloudflare.com', gestor_site_noindex_host_normalizar('*.TryCloudflare.com'));
        self::assertSame('', gestor_site_noindex_host_normalizar('*.com'));
        self::assertSame('', gestor_site_noindex_host_normalizar('a*b.com'));
        self::assertSame('', gestor_site_noindex_host_normalizar("evil.com\nX-Header: 1"));

        $invalidos = [];
        $lista = gestor_site_noindex_dominios("dev.site.com, *.trycloudflare.com\nDEV.site.com;bad_host!", $invalidos);
        self::assertSame(['dev.site.com', '*.trycloudflare.com'], $lista);
        self::assertSame(['bad_host!'], $invalidos);
    }

    public function testCorrespondenciaExataECuringaNaoCasaODominioRaiz(): void
    {
        $padroes = ['dev.site.com', '*.trycloudflare.com'];
        self::assertTrue(gestor_site_noindex_host_corresponde('dev.site.com', $padroes));
        self::assertTrue(gestor_site_noindex_host_corresponde('abc-123.trycloudflare.com', $padroes));
        self::assertFalse(gestor_site_noindex_host_corresponde('trycloudflare.com', $padroes));
        self::assertFalse(gestor_site_noindex_host_corresponde('site.com', $padroes));
        self::assertFalse(gestor_site_noindex_host_corresponde('xtrycloudflare.com', $padroes));
    }

    public function testDesligadoPorPadraoPreservaOComportamentoAtual(): void
    {
        $_SERVER['HTTP_HOST'] = 'www.site.com';
        self::assertFalse(gestor_site_noindex_global());
        self::assertSame([], gestor_site_noindex_dominios());
        self::assertFalse(gestor_site_noindex_ativo());
        self::assertSame('', gestor_site_noindex_acao_estatico('robots.txt', gestor_site_noindex_ativo()));
        self::assertSame('', gestor_site_noindex_acao_estatico('sitemap.xml', false));
    }

    public function testGlobalEPorDominioIncluindoHostDoTunel(): void
    {
        self::assertTrue(gestor_site_noindex_ativo(['www.site.com'], true, []));
        self::assertFalse(gestor_site_noindex_ativo(['www.site.com'], false, ['dev.site.com']));
        self::assertTrue(gestor_site_noindex_ativo(['dev.site.com'], false, ['dev.site.com']));

        // Túnel que reescreve o Host: o X-Forwarded-Host só conta vindo de proxy confiável.
        global $_CONFIG;
        $proxiesAnteriores = $_CONFIG['oauth-trusted-proxy-ips'] ?? null;
        $_CONFIG['oauth-trusted-proxy-ips'] = ['10.0.0.5'];
        try {
            $_ENV['SITE_NOINDEX_DOMAINS'] = 'conn2flow-dev.conn2flow.com';
            $_SERVER['HTTP_HOST'] = 'conn2flow.local';
            $_SERVER['SERVER_NAME'] = 'conn2flow.local';
            $_SERVER['HTTP_X_FORWARDED_HOST'] = 'conn2flow-dev.conn2flow.com, proxy.interno';
            $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
            self::assertSame(['conn2flow-dev.conn2flow.com', 'conn2flow.local'], gestor_site_noindex_hosts_requisicao());
            self::assertTrue(gestor_site_noindex_ativo());
            self::assertTrue(gestor_site_noindex_host_bloqueado());

            // Mesmo cabeçalho vindo de qualquer cliente: ignorado.
            $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
            self::assertSame(['conn2flow.local'], gestor_site_noindex_hosts_requisicao());
            self::assertFalse(gestor_site_noindex_ativo());
        } finally {
            $_CONFIG['oauth-trusted-proxy-ips'] = $proxiesAnteriores;
        }
        unset($_SERVER['HTTP_X_FORWARDED_HOST']);
        self::assertFalse(gestor_site_noindex_ativo());

        // O global sozinho não bloqueia a gravação do sitemap (os arquivos seguem corretos).
        $_ENV['SITE_NOINDEX'] = 'true';
        self::assertTrue(gestor_site_noindex_ativo());
        self::assertFalse(gestor_site_noindex_host_bloqueado());
    }

    public function testServerNameDoVhostNaoBloqueiaOAliasDoCliente(): void
    {
        // Hestia (nginx/php-fpm): SERVER_NAME é sempre o domínio principal do vhost.
        $servidor = ['HTTP_HOST' => 'cliente.com', 'SERVER_NAME' => 'tecnico.host'];
        self::assertSame(['cliente.com'], gestor_site_noindex_hosts_requisicao($servidor, []));
        self::assertFalse(gestor_site_noindex_ativo(gestor_site_noindex_hosts_requisicao($servidor, []), false, ['tecnico.host']));
        self::assertTrue(gestor_site_noindex_ativo(gestor_site_noindex_hosts_requisicao(['HTTP_HOST' => 'tecnico.host', 'SERVER_NAME' => 'tecnico.host'], []), false, ['tecnico.host']));
        // Sem Host (CLI/HTTP 1.0), o SERVER_NAME é a reserva.
        self::assertSame(['tecnico.host'], gestor_site_noindex_hosts_requisicao(['SERVER_NAME' => 'tecnico.host'], []));
        // Proxy não confiável não injeta host.
        self::assertSame(['cliente.com'], gestor_site_noindex_hosts_requisicao(['HTTP_HOST' => 'cliente.com', 'HTTP_X_FORWARDED_HOST' => 'tecnico.host', 'REMOTE_ADDR' => '1.2.3.4'], ['10.0.0.5']));
    }

    public function testRobotsDisallowSitemap404ECabecalhoNosDemais(): void
    {
        self::assertSame("User-agent: *\nDisallow: /\n", gestor_site_noindex_robots_txt());
        self::assertStringNotContainsString('Sitemap:', gestor_site_noindex_robots_txt());
        self::assertSame('robots', gestor_site_noindex_acao_estatico('robots.txt', true));
        self::assertSame('robots', gestor_site_noindex_acao_estatico('/ROBOTS.TXT', true));
        self::assertSame('404', gestor_site_noindex_acao_estatico('sitemap.xml', true));
        self::assertSame('404', gestor_site_noindex_acao_estatico('sitemap-pages.xml.gz', true));
        self::assertSame('cabecalho', gestor_site_noindex_acao_estatico('assets/sitemap.xml', true));
        self::assertSame('cabecalho', gestor_site_noindex_acao_estatico('images/logo-principal.png', true));
        self::assertTrue(function_exists('arquivo_estatico_noindex'));
    }

    public function testSitemapNaoGravaPeloDominioBloqueado(): void
    {
        global $_GESTOR;
        $this->root = sys_get_temp_dir() . '/c2f-req355-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
        $_GESTOR['assets-path'] = $this->root . '/';
        $_GESTOR['url-full-http'] = 'https://dev.site.com/';

        $_ENV['SITE_NOINDEX_DOMAINS'] = 'dev.site.com';
        $_SERVER['HTTP_HOST'] = 'dev.site.com';
        unset($_SERVER['HTTP_X_FORWARDED_HOST']);
        self::assertFalse(sitemap_gravar(sitemap_xml_montar([['loc' => 'https://dev.site.com/a/']])));
        self::assertFalse(sitemap_robots_gravar());
        self::assertFileDoesNotExist($this->root . '/sitemap.xml');
        self::assertFileDoesNotExist($this->root . '/robots.txt');

        $_SERVER['HTTP_HOST'] = 'www.site.com';
        $_SERVER['SERVER_NAME'] = 'www.site.com';
        self::assertTrue(sitemap_gravar(sitemap_xml_montar([['loc' => 'https://www.site.com/a/']])));
        self::assertFileExists($this->root . '/sitemap.xml');
    }

    public function testGestorPhpEmiteNoindexECortaCanonical(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        self::assertStringContainsString("if(gestor_site_noindex_ativo() && !headers_sent()) header('X-Robots-Tag: noindex, nofollow');", $fonte);
        self::assertStringContainsString('if(gestor_site_acesso_restrito_ativo() || gestor_site_noindex_ativo() || gestor_pagina_rota_sistema(', $fonte);
        self::assertStringContainsString('&& !gestor_site_noindex_ativo() // REQ-355 (BL-068)', $fonte);
        self::assertLessThan(
            strpos($fonte, "require_once(\$_GESTOR['controladores-path'].'arquivo-estatico/arquivo-estatico.php');"),
            strpos($fonte, "if(gestor_site_noindex_ativo() && !headers_sent())")
        );
    }

    // ===== BL-068: painel

    public function testPainelValidaInterruptorELista(): void
    {
        self::assertSame([], admin_environment_noindex_settings([]));
        // Chaves ausentes + valores padrão: nada é acrescentado ao .env.
        self::assertSame([], admin_environment_noindex_settings(['site_noindex' => 'false', 'site_noindex_domains' => ''], []));
        self::assertSame(
            ['SITE_NOINDEX_DOMAINS' => 'dev.site.com,*.trycloudflare.com'],
            admin_environment_noindex_settings(['site_noindex' => 'false', 'site_noindex_domains' => 'dev.site.com,*.trycloudflare.com,dev.site.com'])
        );
        self::assertSame(['SITE_NOINDEX' => 'false'], admin_environment_noindex_settings(['site_noindex' => 'false'], ['SITE_NOINDEX' => 'true']));
        self::assertSame([], admin_environment_noindex_settings(['site_noindex_domains' => 'A.com'], ['SITE_NOINDEX_DOMAINS' => 'a.com']));
        self::assertSame(['error' => 'site-noindex-invalid'], admin_environment_noindex_settings(['site_noindex' => '1']));
        self::assertSame(['error' => 'site-noindex-domains-invalid'], admin_environment_noindex_settings(['site_noindex_domains' => 'ok.com,"x=y"']));
        self::assertSame(['error' => 'site-noindex-domains-invalid'], admin_environment_noindex_settings(['site_noindex_domains' => ['a.com']]));

        $lista = admin_environment_noindex_lista(['dev.site.com', '*.trycloudflare.com'], ['www.site.com', 'dev.site.com']);
        self::assertSame(['www.site.com' => false, 'dev.site.com' => true], $lista['parque']);
        self::assertSame(['*.trycloudflare.com'], $lista['extra']);
    }

    public function testMarcadoresDaAbaSiteEscapamEMostramOEstado(): void
    {
        $rotulos = [
            'site-noindex-state-on' => 'BLOQUEADA (#host#)',
            'site-noindex-state-off' => 'liberada (#host#)',
            'app-env-option-production' => 'Produção',
            'app-env-option-staging' => 'Homologação',
            'app-env-option-development' => 'Desenvolvimento',
            'app-env-undeclared' => '(não definido)',
        ];
        $m = admin_environment_site_extras_marcadores(
            ['SITE_NOINDEX' => 'false', 'SITE_NOINDEX_DOMAINS' => 'dev.site.com,*.trycloudflare.com', 'SITE_LOGO' => '', 'APP_ENV' => ''],
            ['parque' => ['www.site.com', 'dev.site.com'], 'hosts' => ['dev.site.com'], 'ambiente' => 'production', 'urlRaiz' => '/', 'rotulos' => $rotulos]
        );
        self::assertSame('', $m['#site-noindex-checked#']);
        self::assertStringContainsString('data-domain="dev.site.com" checked', $m['#site-noindex-domains-list#']);
        self::assertStringContainsString('data-domain="www.site.com">', $m['#site-noindex-domains-list#']);
        self::assertSame('*.trycloudflare.com', $m['#site-noindex-domains-extra#']);
        self::assertSame('BLOQUEADA (dev.site.com)', $m['#site-noindex-state#']);
        self::assertSame('c2fc-nota-alerta', $m['#site-noindex-state-class#']);
        self::assertSame('/images/logo-principal.png', $m['#site-logo-effective#']);
        self::assertStringContainsString('<option value="production" selected>Produção</option>', $m['#app-env-options#']);
        self::assertSame('production', $m['#app-env-current#']);
        self::assertSame('(não definido)', $m['#app-env-declared#']);

        $m = admin_environment_site_extras_marcadores(
            ['SITE_NOINDEX' => 'true', 'SITE_NOINDEX_DOMAINS' => '', 'SITE_LOGO' => 'https://cdn.x.com/l.svg', 'APP_ENV' => 'qa'],
            ['parque' => [], 'hosts' => ['www.site.com'], 'ambiente' => 'qa', 'urlRaiz' => '/', 'rotulos' => $rotulos]
        );
        self::assertSame('checked', $m['#site-noindex-checked#']);
        self::assertStringContainsString('<option value="qa" selected>qa</option>', $m['#app-env-options#']);
        self::assertSame('https://cdn.x.com/l.svg', $m['#site-logo-effective#']);
    }

    // ===== BL-046

    public function testLogoAceitaArquivoDeImagemOuUrlERecusaOResto(): void
    {
        self::assertSame('', gestor_site_logo_normalizar('  '));
        self::assertSame('files/2026/12/logo-cliente.png', gestor_site_logo_normalizar('/files/2026/12/logo-cliente.png'));
        // Nomes reais do módulo Arquivos.
        self::assertSame('files/logo-(1).png', gestor_site_logo_normalizar('files/logo-(1).png'));
        self::assertSame('files/logotipo-instituição.png', gestor_site_logo_normalizar('files/logotipo-instituição.png'));
        self::assertSame('files/logo+marca.webp', gestor_site_logo_normalizar('files/logo+marca.webp'));
        self::assertSame('https://cdn.exemplo.com/logo.svg', gestor_site_logo_normalizar('https://cdn.exemplo.com/logo.svg'));
        foreach (['../.env', 'files/../x.png', 'files/logo.php', 'javascript:alert(1)', 'http://cdn.exemplo.com/l.png',
            'files/"x.png', "files/'x.png", 'files/<x>.png', "files/x\x01.png", 'ftp://h/x.png', 'https://user:pw@h.com/x.png',
            'C:/x.png', 'files//x.png'] as $ruim) {
            self::assertNull(gestor_site_logo_normalizar($ruim), $ruim);
        }

        $this->root = sys_get_temp_dir() . '/c2f-req355-logo-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
        file_put_contents($this->root . '/logo-(1).png', 'x');
        self::assertSame('/images/logo-principal.png', gestor_site_logo_url('', '/', $this->root));
        self::assertSame('/images/logo-principal.png', gestor_site_logo_url('../.env', '/', $this->root));
        // Arquivo apagado do módulo Arquivos: volta ao padrão.
        self::assertSame('/images/logo-principal.png', gestor_site_logo_url('sumiu.png', '/', $this->root));
        self::assertSame('/images/logo-principal.png', gestor_site_logo_url('logo-(1).png', '/', ''));
        self::assertSame('/sub/logo-%281%29.png?t=' . filemtime($this->root . '/logo-(1).png'), gestor_site_logo_url('logo-(1).png', '/sub', $this->root));
        self::assertSame('https://cdn.exemplo.com/l.webp', gestor_site_logo_url('https://cdn.exemplo.com/l.webp', '/', $this->root));

        self::assertSame([], admin_environment_logo_settings([]));
        self::assertSame([], admin_environment_logo_settings(['site_logo' => ''], ''));
        self::assertSame([], admin_environment_logo_settings(['site_logo' => '/files/l.png'], 'files/l.png'));
        self::assertSame(['SITE_LOGO' => ''], admin_environment_logo_settings(['site_logo' => ''], 'files/l.png'));
        self::assertSame(['SITE_LOGO' => 'files/l.png'], admin_environment_logo_settings(['site_logo' => 'files/l.png']));
        self::assertSame(['error' => 'site-logo-invalid'], admin_environment_logo_settings(['site_logo' => 'x.exe']));
    }

    public function testRecursosUsamAVariavelDoLogo(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            foreach (["components/admin-topbar-tailwind/admin-topbar-tailwind.html", "layouts/layout-pagina-sem-permissao-tailwind/layout-pagina-sem-permissao-tailwind.html"] as $rel) {
                $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/$rel");
                self::assertStringContainsString('@[[pagina#logo-url]]@', $html, "$idioma/$rel");
                self::assertStringNotContainsString('images/logo-principal.png', $html, "$idioma/$rel");
            }
        }
        $gestor = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        self::assertStringContainsString("'pagina#logo-url'", $gestor);
    }

    // ===== BL-060

    public function testAppEnvSoGravaQuandoMudaEExigeConfirmacaoAoCruzarProducao(): void
    {
        self::assertSame([], admin_environment_app_env_settings([], 'production'));
        self::assertSame([], admin_environment_app_env_settings(['app_env' => 'production'], 'production'));
        // `prod`/`producao` em vigor: escolher production não regrava.
        self::assertSame([], admin_environment_app_env_settings(['app_env' => 'production'], 'prod'));
        self::assertSame([], admin_environment_app_env_settings(['app_env' => 'production'], 'producao'));
        self::assertSame(['error' => 'app-env-confirm-required'], admin_environment_app_env_settings(['app_env' => 'staging'], 'production'));
        self::assertSame(['error' => 'app-env-confirm-required'], admin_environment_app_env_settings(['app_env' => 'staging', 'app_env_confirmado' => '1'], 'prod'));
        self::assertSame(['APP_ENV' => 'staging'], admin_environment_app_env_settings(['app_env' => 'staging', 'app_env_confirmado' => 'true'], 'production'));
        self::assertSame(['error' => 'app-env-confirm-required'], admin_environment_app_env_settings(['app_env' => 'production'], 'staging'));
        self::assertSame(['APP_ENV' => 'production'], admin_environment_app_env_settings(['app_env' => 'production', 'app_env_confirmado' => 'true'], 'staging'));
        // Fora de produção para fora de produção não pede confirmação.
        self::assertSame(['APP_ENV' => 'development'], admin_environment_app_env_settings(['app_env' => 'development'], 'staging'));
        self::assertSame(['error' => 'app-env-invalid'], admin_environment_app_env_settings(['app_env' => "staging\nMAIL_REDIRECT_ALLOW_PRODUCTION=true", 'app_env_confirmado' => 'true'], 'production'));
        self::assertSame(['error' => 'app-env-invalid'], admin_environment_app_env_settings(['app_env' => 'qa'], 'staging'));
        self::assertSame(['error' => 'app-env-invalid'], admin_environment_app_env_settings(['app_env' => ['staging']], 'staging'));
    }

    public function testInterruptorDoRedirecionamentoGuardaOEnderecoAoDesligar(): void
    {
        self::assertSame([], admin_environment_mail_redirect_settings([]));
        // REQ-407: sem o interruptor, vazio não desliga.
        self::assertSame(['error' => 'email-redirect-required'], admin_environment_mail_redirect_settings(['mail_redirect_to' => ' ']));
        self::assertSame(['error' => 'email-redirect-invalid'], admin_environment_mail_redirect_settings(['mail_redirect_to' => 'x@']));
        self::assertSame(['error' => 'email-redirect-required'], admin_environment_mail_redirect_settings(['mail_redirect_to' => '', 'mail_redirect_active' => 'true']));
        self::assertSame(['error' => 'email-redirect-invalid'], admin_environment_mail_redirect_settings(['mail_redirect_to' => 'qa@x.com', 'mail_redirect_active' => 'sim']));

        self::assertSame(
            ['MAIL_REDIRECT_TO' => '', 'MAIL_REDIRECT_TO_PAUSED' => 'qa@x.com'],
            admin_environment_mail_redirect_settings(['mail_redirect_to' => 'qa@x.com', 'mail_redirect_active' => 'false'])
        );
        self::assertSame(
            ['MAIL_REDIRECT_TO' => 'qa@x.com', 'MAIL_REDIRECT_TO_PAUSED' => ''],
            admin_environment_mail_redirect_settings(['mail_redirect_to' => 'qa@x.com', 'mail_redirect_active' => 'true'], 'qa@x.com')
        );
        // Sem pausa anterior, ligar não cria a chave de pausa.
        self::assertSame(['MAIL_REDIRECT_TO' => 'qa@x.com'], admin_environment_mail_redirect_settings(['mail_redirect_to' => 'qa@x.com', 'mail_redirect_active' => 'true']));
        // Sem mudança em relação ao vigente: nada a gravar (não acrescenta chave vazia).
        self::assertSame([], admin_environment_mail_redirect_settings(['mail_redirect_to' => '', 'mail_redirect_active' => 'false'], '', ''));
        self::assertSame([], admin_environment_mail_redirect_settings(['mail_redirect_to' => 'qa@x.com', 'mail_redirect_active' => 'true'], '', 'qa@x.com'));
    }

    public function testTravaDeProducaoDaReq304Continua(): void
    {
        global $_CONFIG;
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/Exception.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/PHPMailer.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/SMTP.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';
        $anterior = $_CONFIG['email'] ?? null;
        try {
            $data = admin_environment_mail_redirect_settings(['mail_redirect_to' => 'qa@x.com', 'mail_redirect_active' => 'true']);
            $_CONFIG['email'] = ['ambiente' => 'production', 'redirect_to' => $data['MAIL_REDIRECT_TO'], 'redirect_permitir_producao' => false];
            $status = comunicacao_redirecionamento_status();
            self::assertTrue($status['bloqueado']);
            self::assertFalse($status['ativo']);

            $_CONFIG['email']['ambiente'] = 'staging';
            self::assertTrue(comunicacao_redirecionamento_status()['ativo']);
            self::assertTrue(admin_environment_app_env_producao('PRODUCAO'));
            self::assertFalse(admin_environment_app_env_producao('staging'));
        } finally {
            $_CONFIG['email'] = $anterior;
        }
    }

    public function testEmailSecureSeletorPreservaLegadoSemRegravar(): void
    {
        self::assertSame(['modo' => 'ssl', 'legado' => null], admin_environment_email_secure_modo('ssl'));
        self::assertSame(['modo' => 'none', 'legado' => null], admin_environment_email_secure_modo('none'));
        foreach (['true', '1', 'yes', 'on', 'smtps', 'starttls', 'false', ''] as $legado) {
            self::assertSame(['modo' => '', 'legado' => $legado], admin_environment_email_secure_modo($legado), $legado);
        }

        $rotulos = ['email-secure-option-ssl' => 'SSL', 'email-secure-option-tls' => 'TLS', 'email-secure-option-none' => 'Nenhuma', 'email-secure-option-legacy' => 'Atual: #valor#'];
        self::assertSame(
            '<option value="ssl" selected>SSL</option><option value="tls">TLS</option><option value="none">Nenhuma</option>',
            admin_environment_email_secure_opcoes_html('ssl', $rotulos)
        );
        self::assertStringStartsWith('<option value="true" selected>Atual: true</option><option value="ssl">', admin_environment_email_secure_opcoes_html('true', $rotulos));
        self::assertStringStartsWith('<option value="false" selected>Atual: false</option><option value="ssl">', admin_environment_email_secure_opcoes_html('false', $rotulos));
        self::assertStringStartsWith('<option value="" selected>Atual: —</option>', admin_environment_email_secure_opcoes_html('', $rotulos));

        self::assertSame([], admin_environment_email_secure_settings([], 'false'));
        self::assertSame([], admin_environment_email_secure_settings(['email_secure' => 'false'], 'false'));
        self::assertSame([], admin_environment_email_secure_settings(['email_secure' => 'true'], 'true'));
        self::assertSame([], admin_environment_email_secure_settings(['email_secure' => 'starttls'], 'starttls'));
        self::assertSame([], admin_environment_email_secure_settings(['email_secure' => ''], ''));
        self::assertSame(['EMAIL_SECURE' => 'tls'], admin_environment_email_secure_settings(['email_secure' => 'tls'], 'false'));
        self::assertSame(['EMAIL_SECURE' => 'ssl'], admin_environment_email_secure_settings(['email_secure' => 'ssl'], 'true'));
        self::assertSame(['error' => 'email-secure-invalid'], admin_environment_email_secure_settings(['email_secure' => 'false'], 'tls'));
        self::assertSame(['error' => 'email-secure-invalid'], admin_environment_email_secure_settings(['email_secure' => 'true'], 'false'));
        self::assertSame(['error' => 'email-secure-invalid'], admin_environment_email_secure_settings(['email_secure' => "ssl\nX=1"], 'ssl'));
    }

    public function testGravacaoSeguraDasChavesNovasNoEnv(): void
    {
        global $_GESTOR;
        $this->root = sys_get_temp_dir() . '/c2f-req355-env-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
        $_GESTOR['AUTH_PATH_SERVER'] = $this->root . '/';
        $original = "# comentário preservado\r\nSITE_NAME=\"Meu Site\"\r\nAPP_ENV=production # nota\r\nMAIL_REDIRECT_TO=\r\n";
        file_put_contents($this->root . '/.env', $original);

        $data = admin_environment_app_env_settings(['app_env' => 'staging', 'app_env_confirmado' => 'true'], 'production')
            + admin_environment_mail_redirect_settings(['mail_redirect_to' => 'qa+teste@x.com', 'mail_redirect_active' => 'true'])
            + admin_environment_noindex_settings(['site_noindex' => 'true', 'site_noindex_domains' => "dev.site.com\n*.trycloudflare.com"])
            + admin_environment_logo_settings(['site_logo' => 'files/2026/logo.png']);
        self::assertTrue(admin_environment_env_write($data));

        $conteudo = (string)file_get_contents($this->root . '/.env');
        self::assertStringStartsWith("# comentário preservado\r\nSITE_NAME=\"Meu Site\"\r\nAPP_ENV=staging # nota\r\n", $conteudo);
        $lido = (new \Dotenv\Parser\Parser())->parse($conteudo);
        $valores = [];
        foreach ($lido as $entrada) {
            $valores[$entrada->getName()] = $entrada->getValue()->get()->getChars();
        }
        self::assertSame('staging', $valores['APP_ENV']);
        self::assertSame('qa+teste@x.com', $valores['MAIL_REDIRECT_TO']);
        self::assertSame('true', $valores['SITE_NOINDEX']);
        self::assertSame('dev.site.com,*.trycloudflare.com', $valores['SITE_NOINDEX_DOMAINS']);
        self::assertSame('files/2026/logo.png', $valores['SITE_LOGO']);
        self::assertArrayNotHasKey('MAIL_REDIRECT_ALLOW_PRODUCTION', $valores);
    }

    public function testSalvarComChavesAusentesNoEnvNaoFalhaENemAcrescentaChaves(): void
    {
        global $_GESTOR;
        $this->root = sys_get_temp_dir() . '/c2f-req355-salvar-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
        $_GESTOR['AUTH_PATH_SERVER'] = $this->root . '/';
        $_GESTOR['variaveis']['admin-environment'] = ['save-success' => 'ok', 'save-error' => 'erro', 'email-secure-invalid' => 'inválido'];
        $original = "SITE_NAME=Site\nEMAIL_HOST=smtp.x.com\n";
        file_put_contents($this->root . '/.env', $original);
        $previousPost = $_POST;
        $previousRequest = $_REQUEST;
        unset($_ENV['EMAIL_SECURE'], $_ENV['MAIL_REDIRECT_TO'], $_ENV['MAIL_REDIRECT_TO_PAUSED']);
        $_ENV['SITE_NAME'] = 'Site';
        $_ENV['EMAIL_HOST'] = 'smtp.x.com';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            // O que a tela envia com o .env sem EMAIL_SECURE: a opção "mantido" (valor vazio).
            $GLOBALS['_CONFIG']['usuario-hash-password'] = 'segredo-de-teste';
            require_once dirname(__DIR__, 2) . '/Fixtures/AmbienteFormulario.php';
            $_POST = AmbienteFormulario::salvar([
                'site_name' => 'Site', 'email_host' => 'smtp.x.com', 'email_secure' => '',
                'site_noindex' => 'false', 'site_noindex_domains' => '', 'site_logo' => '',
                'mail_redirect_to' => '', 'mail_redirect_active' => 'false',
            ], admin_environment_versoes());
            admin_environment_ajax_salvar();
            self::assertSame('success', $_GESTOR['ajax-json']['status'] ?? null, json_encode($_GESTOR['ajax-json']));
            self::assertSame($original, file_get_contents($this->root . '/.env'));
        } finally {
            $_POST = $previousPost;
            $_REQUEST = $previousRequest;
        }
    }

    public function testSalvarExigeAcessoEPostERegistraAsNovasOpcoes(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php');
        $salvar = substr($fonte, strpos($fonte, 'function admin_environment_ajax_salvar('));
        $salvar = substr($salvar, 0, strpos($salvar, "\nfunction ", 10));
        self::assertLessThan(strpos($salvar, 'gestor_acesso('), strpos($salvar, "!== 'POST'"));
        self::assertLessThan(strpos($salvar, 'admin_environment_env_write('), strpos($salvar, 'gestor_acesso('));
        self::assertStringContainsString('admin_environment_app_env_settings(', $salvar);
        self::assertStringContainsString('admin_environment_mail_redirect_settings(', $salvar);
        self::assertTrue(admin_environment_ajax_metodo_recusado('salvar', 'GET'));
    }
}

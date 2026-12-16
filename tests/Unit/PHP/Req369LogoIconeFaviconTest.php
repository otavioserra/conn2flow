<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/site-noindex.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/site-logo.php';

/**
 * REQ-369 / BATCH-379, Frente 2.2 — Logo Ícone (`SITE_LOGO_ICON`) e Favicon (`SITE_FAVICON`) na aba Site
 * do admin-environment, marcador `@[[pagina#logo-icone-url]]@`, injeção do favicon no `<head>` e dicas
 * (`data-c2f-dica` + `aria-label`) dos switches da tela (CA-3).
 */
final class Req369LogoIconeFaviconTest extends TestCase
{
    private array $previousGestor;
    private array $previousEnv;
    private string $root = '';

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->previousGestor = $_GESTOR;
        $this->previousEnv = $_ENV;
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        $_GESTOR['modulo-id'] = 'admin-environment';
        unset($_ENV['SITE_LOGO_ICON'], $_ENV['SITE_FAVICON']);
        putenv('SITE_LOGO_ICON');
        putenv('SITE_FAVICON');
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->previousGestor;
        $_ENV = $this->previousEnv;
        if ($this->root !== '') {
            foreach (glob($this->root . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file)) unlink($file);
            }
            @rmdir($this->root);
        }
    }

    private function raizTemporaria(): string
    {
        $this->root = sys_get_temp_dir() . '/c2f-req369-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
        return $this->root;
    }

    private static function ler(string $rel): string
    {
        $c = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $rel);
        self::assertIsString($c, $rel);
        return $c;
    }

    /** @return array<string,string> */
    private static function variaveis(string $idioma): array
    {
        $dados = json_decode(self::ler('modulos/admin-environment/admin-environment.json'), true);
        self::assertIsArray($dados);
        $saida = [];
        foreach ($dados['resources'][$idioma]['variables'] ?? [] as $v) {
            $saida[$v['id']] = (string)$v['value'];
        }
        return $saida;
    }

    public static function idiomas(): array
    {
        return ['pt-br' => ['pt-br'], 'en' => ['en']];
    }

    // ===== Biblioteca: normalização

    public function testLogoIconeAceitaAsExtensoesDoLogoERecusaOResto(): void
    {
        self::assertSame('', gestor_site_logo_icone_normalizar(' '));
        self::assertSame('files/icone-(1).png', gestor_site_logo_icone_normalizar('/files/icone-(1).png'));
        self::assertSame('files/i.svg', gestor_site_logo_icone_normalizar('files/i.svg'));
        self::assertSame('files/i.avif', gestor_site_logo_icone_normalizar('files/i.avif'));
        self::assertSame('https://cdn.x.com/i.png', gestor_site_logo_icone_normalizar('https://cdn.x.com/i.png'));
        foreach (['../.env', 'files/i.ico', 'files/i.php', 'http://cdn.x.com/i.png', 'files/"i.png', 'files//i.png'] as $ruim) {
            self::assertNull(gestor_site_logo_icone_normalizar($ruim), $ruim);
        }
    }

    public function testFaviconAceitaPngSvgIcoWebpERecusaOResto(): void
    {
        foreach (['files/f.png', 'files/f.svg', 'files/f.ico', 'files/f.webp', 'files/F.ICO'] as $bom) {
            self::assertSame($bom, gestor_site_favicon_normalizar($bom), $bom);
        }
        foreach (['files/f.jpg', 'files/f.gif', 'files/f.avif', 'files/../f.png', 'javascript:alert(1)', "files/f\n.png", 'files/<f>.ico'] as $ruim) {
            self::assertNull(gestor_site_favicon_normalizar($ruim), $ruim);
        }
        // Funções e assinaturas antigas do logo continuam iguais.
        self::assertSame(['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif'], gestor_site_logo_extensoes());
        self::assertNull(gestor_site_logo_normalizar('files/f.ico'));
        self::assertNull(gestor_site_imagem_normalizar('files/f.png', []));
    }

    // ===== Biblioteca: URL com reserva

    public function testUrlDoLogoIconeCaiNoPadraoEUsaOArquivoQuandoExiste(): void
    {
        $raiz = $this->raizTemporaria();
        file_put_contents($raiz . '/icone.png', 'x');
        self::assertSame('/images/LogomarcaIcone.png', gestor_site_logo_icone_url('', '/', $raiz));
        self::assertSame('/images/LogomarcaIcone.png', gestor_site_logo_icone_url('sumiu.png', '/', $raiz));
        self::assertSame('/images/LogomarcaIcone.png', gestor_site_logo_icone_url('../.env', '/', $raiz));
        self::assertSame('/sub/images/LogomarcaIcone.png', gestor_site_logo_icone_url(false, '/sub/', $raiz));
        self::assertSame('/icone.png?t=' . filemtime($raiz . '/icone.png'), gestor_site_logo_icone_url('icone.png', '/', $raiz));
        self::assertSame('https://cdn.x.com/i.webp', gestor_site_logo_icone_url('https://cdn.x.com/i.webp', '/', $raiz));

        // null lê o .env.
        $_ENV['SITE_LOGO_ICON'] = 'icone.png';
        self::assertSame('/icone.png?t=' . filemtime($raiz . '/icone.png'), gestor_site_logo_icone_url(null, '/', $raiz));
        unset($_ENV['SITE_LOGO_ICON']);
        self::assertSame('/images/LogomarcaIcone.png', gestor_site_logo_icone_url(null, '/', $raiz));
    }

    public function testUrlDoFaviconFicaVaziaSemConfiguracaoValida(): void
    {
        $raiz = $this->raizTemporaria();
        file_put_contents($raiz . '/fav.ico', 'x');
        self::assertSame('', gestor_site_favicon_url('', '/', $raiz));
        self::assertSame('', gestor_site_favicon_url('sumiu.ico', '/', $raiz));
        self::assertSame('', gestor_site_favicon_url('fav.jpg', '/', $raiz));
        self::assertSame('', gestor_site_favicon_url('fav.ico', '/', ''));
        self::assertSame('/fav.ico?t=' . filemtime($raiz . '/fav.ico'), gestor_site_favicon_url('fav.ico', '/', $raiz));
        $_ENV['SITE_FAVICON'] = 'fav.ico';
        self::assertSame('/fav.ico?t=' . filemtime($raiz . '/fav.ico'), gestor_site_favicon_url(null, '/', $raiz));
        self::assertSame('/favicon/favicon-32x32.png', gestor_site_favicon_padrao_url('/'));
        self::assertSame('/sub/favicon/favicon-32x32.png', gestor_site_favicon_padrao_url('/sub/'));

        self::assertSame('image/x-icon', gestor_site_favicon_tipo('/fav.ico?t=1'));
        self::assertSame('image/svg+xml', gestor_site_favicon_tipo('https://cdn.x.com/a.SVG'));
        self::assertSame('image/png', gestor_site_favicon_tipo('/a%20b.png'));
        self::assertSame('image/webp', gestor_site_favicon_tipo('/a.webp'));
        self::assertSame('', gestor_site_favicon_tipo('https://cdn.x.com/favicon'));
    }

    // ===== Biblioteca: injeção no <head>

    public function testFaviconSubstituiOsLinksDeIconeDoLayoutEPreservaOResto(): void
    {
        $html = "<!DOCTYPE html>\n<html>\n<head>\n    <meta charset=\"utf-8\">\n"
            . "    <link rel=\"apple-touch-icon\" sizes=\"180x180\" href=\"/favicon/apple-touch-icon.png\">\n"
            . "    <link rel=\"icon\" type=\"image/png\" sizes=\"32x32\" href=\"/favicon/favicon-32x32.png\">\n"
            . "    <link rel=\"icon\" type=\"image/png\" sizes=\"16x16\" href=\"/favicon/favicon-16x16.png\">\n"
            . "    <link rel='shortcut icon' href='/favicon.ico'>\n"
            . "    <link rel=\"stylesheet\" href=\"/a.css\">\n</head>\n"
            . "<body><pre>&lt;link rel=\"icon\"&gt;</pre><link rel=\"icon\" href=\"/corpo.png\"></body>\n</html>";
        $saida = gestor_site_favicon_aplicar($html, '/files/f.svg?t=5&x="1"');

        $cabeca = substr($saida, 0, strpos($saida, '</head>'));
        self::assertSame(1, preg_match_all('/<link\b[^>]*\brel=["\'](?:shortcut )?icon["\']/i', $cabeca));
        self::assertStringContainsString('<link rel="icon" href="/files/f.svg?t=5&amp;x=&quot;1&quot;" type="image/svg+xml">', $cabeca);
        self::assertStringNotContainsString('favicon-32x32.png', $cabeca);
        self::assertStringNotContainsString('favicon-16x16.png', $cabeca);
        self::assertStringNotContainsString('/favicon.ico', $cabeca);
        self::assertStringContainsString('apple-touch-icon.png', $cabeca);
        self::assertStringContainsString('<link rel="stylesheet" href="/a.css">', $cabeca);
        // O novo link fica onde estava o primeiro favicon (antes do CSS).
        self::assertLessThan(strpos($cabeca, 'a.css'), strpos($cabeca, 'f.svg'));
        // Corpo intacto.
        self::assertSame(substr($html, strpos($html, '</head>')), substr($saida, strpos($saida, '</head>')));
    }

    public function testFaviconEntraAntesDoFimDoHeadQuandoOLayoutNaoTemIcone(): void
    {
        $html = "<html><head><title>x</title></head><body></body></html>";
        self::assertSame(
            "<html><head><title>x</title><link rel=\"icon\" href=\"https://cdn.x.com/f.png\" type=\"image/png\">\n</head><body></body></html>",
            gestor_site_favicon_aplicar($html, 'https://cdn.x.com/f.png')
        );
        // URL sem extensão conhecida: sem type.
        self::assertStringContainsString('<link rel="icon" href="https://cdn.x.com/favicon">', gestor_site_favicon_aplicar($html, 'https://cdn.x.com/favicon'));
    }

    public function testLinkComentadoNaoRecebeONovoFaviconEOsReaisSaoTrocados(): void
    {
        $html = "<html><head>\n<!-- <link rel=\"icon\" href=\"old.png\"> -->\n<link rel=\"icon\" href=\"/a.png\">\n"
            . "<link rel=\"shortcut icon\" href=\"/b.ico\">\n</head><body></body></html>";
        $saida = gestor_site_favicon_aplicar($html, '/f.png');
        self::assertStringContainsString('<!-- <link rel="icon" href="old.png"> -->', $saida);
        self::assertStringContainsString("-->\n<link rel=\"icon\" href=\"/f.png\" type=\"image/png\">\n</head>", $saida);
        self::assertStringNotContainsString('/a.png', $saida);
        self::assertStringNotContainsString('/b.ico', $saida);
        self::assertSame(1, substr_count($saida, '/f.png'));
    }

    public function testFimDoHeadDentroDeComentarioNaoConta(): void
    {
        $html = "<html><head>\n<!-- modelo antigo: </head> -->\n<link rel=\"icon\" href=\"/a.png\">\n</head><body></body></html>";
        $saida = gestor_site_favicon_aplicar($html, '/f.png');
        self::assertStringContainsString('<!-- modelo antigo: </head> -->', $saida);
        self::assertStringNotContainsString('/a.png', $saida);
        self::assertStringContainsString("<link rel=\"icon\" href=\"/f.png\" type=\"image/png\">\n</head><body>", $saida);
        // Só comentário com </head>, sem fim real: nada muda.
        $fragmento = '<div><!-- </head> --></div>';
        self::assertSame($fragmento, gestor_site_favicon_aplicar($fragmento, '/f.png'));
    }

    public function testFaviconVazioOuFragmentoNaoMudaNada(): void
    {
        $html = "<html><head><link rel=\"icon\" href=\"/favicon/favicon-32x32.png\"></head><body></body></html>";
        self::assertSame($html, gestor_site_favicon_aplicar($html, ''));
        $fragmento = '<div><link rel="icon" href="/x.png"></div>';
        self::assertSame($fragmento, gestor_site_favicon_aplicar($fragmento, '/f.png'));
        self::assertTrue(gestor_site_favicon_link_eh_icone('<link href="/x" rel="ICON">'));
        self::assertTrue(gestor_site_favicon_link_eh_icone('<link rel=icon href="/x">'));
        self::assertFalse(gestor_site_favicon_link_eh_icone('<link rel="apple-touch-icon" href="/x">'));
        self::assertFalse(gestor_site_favicon_link_eh_icone('<link rel="mask-icon" href="/x">'));
        self::assertFalse(gestor_site_favicon_link_eh_icone('<link href="/icon.png">'));
    }

    public function testGestorPhpTrocaOMarcadorDoIconeEAplicaOFavicon(): void
    {
        $gestor = self::ler('gestor.php');
        self::assertStringContainsString("\$open.'pagina#logo-icone-url'.\$close,htmlspecialchars(gestor_site_logo_icone_url(null,\$_GESTOR['url-raiz']),ENT_QUOTES,'UTF-8')", $gestor);
        self::assertStringContainsString("gestor_site_favicon_aplicar(\$_GESTOR['pagina'],gestor_site_favicon_url(null,\$_GESTOR['url-raiz']))", $gestor);
        // Os dois logo após a troca do logo, dentro de gestor_pagina_variaveis().
        $inicio = strpos($gestor, 'function gestor_pagina_variaveis(');
        $fim = strpos($gestor, "\nfunction ", $inicio + 10);
        $corpo = substr($gestor, $inicio, $fim - $inicio);
        self::assertStringContainsString("'pagina#logo-url'", $corpo);
        self::assertStringContainsString("'pagina#logo-icone-url'", $corpo);
        self::assertStringContainsString('gestor_site_favicon_aplicar(', $corpo);
    }

    // ===== Painel: gravação

    public function testSettingsDoIconeEDoFaviconSoGravamQuandoMudam(): void
    {
        self::assertSame([], admin_environment_logo_icone_settings([]));
        self::assertSame([], admin_environment_logo_icone_settings(['site_logo_icon' => ''], ''));
        self::assertSame([], admin_environment_logo_icone_settings(['site_logo_icon' => '/files/i.png'], 'files/i.png'));
        self::assertSame(['SITE_LOGO_ICON' => ''], admin_environment_logo_icone_settings(['site_logo_icon' => ''], 'files/i.png'));
        self::assertSame(['SITE_LOGO_ICON' => 'files/i.svg'], admin_environment_logo_icone_settings(['site_logo_icon' => 'files/i.svg']));
        self::assertSame(['error' => 'site-logo-icon-invalid'], admin_environment_logo_icone_settings(['site_logo_icon' => 'files/i.ico']));
        self::assertSame(['error' => 'site-logo-icon-invalid'], admin_environment_logo_icone_settings(['site_logo_icon' => ['x']]));

        self::assertSame([], admin_environment_favicon_settings([]));
        self::assertSame([], admin_environment_favicon_settings(['site_favicon' => 'files/f.ico'], 'files/f.ico'));
        self::assertSame(['SITE_FAVICON' => 'files/f.ico'], admin_environment_favicon_settings(['site_favicon' => '/files/f.ico']));
        self::assertSame(['SITE_FAVICON' => ''], admin_environment_favicon_settings(['site_favicon' => ' '], 'files/f.ico'));
        self::assertSame(['error' => 'site-favicon-invalid'], admin_environment_favicon_settings(['site_favicon' => 'files/f.jpg']));
        self::assertSame(['error' => 'site-favicon-invalid'], admin_environment_favicon_settings(['site_favicon' => 'files/../.env']));

        // O logo do painel continua com o contrato da REQ-355.
        self::assertSame(['SITE_LOGO' => 'files/l.png'], admin_environment_logo_settings(['site_logo' => 'files/l.png']));
        self::assertSame(['error' => 'site-logo-invalid'], admin_environment_logo_settings(['site_logo' => 'x.exe']));
    }

    public function testControladorLeGravaEMontaOsCamposNovos(): void
    {
        $php = self::ler('modulos/admin-environment/admin-environment.php');
        self::assertStringContainsString("'SITE_LOGO_ICON' => \$_ENV['SITE_LOGO_ICON'] ?? ''", $php);
        self::assertStringContainsString("'SITE_FAVICON' => \$_ENV['SITE_FAVICON'] ?? ''", $php);
        self::assertStringContainsString("admin_environment_logo_icone_settings(\$_POST, (string)(\$_ENV['SITE_LOGO_ICON'] ?? ''))", $php);
        self::assertStringContainsString("admin_environment_favicon_settings(\$_POST, (string)(\$_ENV['SITE_FAVICON'] ?? ''))", $php);
        self::assertStringContainsString("'id' => 'site-logo-icon'", $php);
        self::assertStringContainsString("'nome' => 'site_logo_icon'", $php);
        self::assertStringContainsString("'id' => 'site-favicon'", $php);
        self::assertStringContainsString("'nome' => 'site_favicon'", $php);

        $js = self::ler('modulos/admin-environment/admin-environment.js');
        self::assertStringContainsString("\$('#site-logo-icon ._gestor-widgetImage-file-caminho')", $js);
        self::assertStringContainsString('extras.site_logo_icon =', $js);
        self::assertStringContainsString("\$('#site-favicon ._gestor-widgetImage-file-caminho')", $js);
        self::assertStringContainsString('extras.site_favicon =', $js);
    }

    public function testMarcadoresMostramPadraoOuArquivoConfigurado(): void
    {
        $raiz = $this->raizTemporaria();
        file_put_contents($raiz . '/i.png', 'x');
        file_put_contents($raiz . '/f.ico', 'x');
        $ctx = ['parque' => [], 'hosts' => ['www.site.com'], 'ambiente' => 'production', 'urlRaiz' => '/', 'conteudos' => $raiz, 'rotulos' => []];

        $m = admin_environment_site_extras_marcadores(['SITE_LOGO_ICON' => '', 'SITE_FAVICON' => ''], $ctx);
        self::assertSame('/images/LogomarcaIcone.png', $m['#site-logo-icon-effective#']);
        self::assertSame('/favicon/favicon-32x32.png', $m['#site-favicon-effective#']);

        $m = admin_environment_site_extras_marcadores(['SITE_LOGO_ICON' => 'i.png', 'SITE_FAVICON' => 'f.ico'], $ctx);
        self::assertSame('/i.png?t=' . filemtime($raiz . '/i.png'), $m['#site-logo-icon-effective#']);
        self::assertSame('/f.ico?t=' . filemtime($raiz . '/f.ico'), $m['#site-favicon-effective#']);

        $m = admin_environment_site_extras_marcadores(['SITE_FAVICON' => 'https://cdn.x.com/f.svg?a=1&b=2'], $ctx);
        self::assertSame('https://cdn.x.com/f.svg?a=1&amp;b=2', $m['#site-favicon-effective#']);
    }

    // ===== Painel: templates e variáveis

    #[DataProvider('idiomas')]
    public function testTemplateTemOsDoisCamposComPreVisualizacao(string $idioma): void
    {
        $html = self::ler("modulos/admin-environment/resources/$idioma/pages/admin-environment/admin-environment.html");
        $vars = self::variaveis($idioma);
        foreach (['<span>#imagepick-site-logo-icon#</span>', '<span>#imagepick-site-favicon#</span>',
            'src="#site-logo-icon-effective#"', 'src="#site-favicon-effective#"', '<span>#imagepick-site-logo#</span>'] as $marcador) {
            self::assertSame(1, substr_count($html, $marcador), "$idioma: $marcador");
        }
        foreach (['site-logo-icon-title', 'site-logo-icon-help', 'site-logo-icon-effective-label',
            'site-favicon-title', 'site-favicon-help', 'site-favicon-effective-label'] as $id) {
            self::assertStringContainsString('@[[' . $id . ']]@', $html, "$idioma: $id");
            self::assertArrayHasKey($id, $vars, "$idioma: $id");
        }
        foreach (['site-logo-icon-invalid', 'site-favicon-invalid'] as $id) {
            self::assertArrayHasKey($id, $vars, "$idioma: $id");
        }
    }

    #[DataProvider('idiomas')]
    public function testTodoSwitchDoTemplateTemDicaEAriaComVariavelExistente(string $idioma): void
    {
        $html = self::ler("modulos/admin-environment/resources/$idioma/pages/admin-environment/admin-environment.html");
        $vars = self::variaveis($idioma);
        preg_match_all('/<label\b[^>]*\bc2fc-chave\b[^>]*>\s*<input\b[^>]*>/s', $html, $m);
        self::assertGreaterThanOrEqual(22, count($m[0]), $idioma);
        foreach ($m[0] as $par) {
            self::assertMatchesRegularExpression('/^<label class="c2fc-chave" data-c2f-dica="@\[\[(env-switch-[\w-]+-tip)\]\]@">/', $par, $par);
            preg_match('/data-c2f-dica="@\[\[([\w-]+)\]\]@"/', $par, $dica);
            self::assertMatchesRegularExpression('/<input\b[^>]*\saria-label="@\[\[' . preg_quote($dica[1], '/') . '\]\]@"/', $par, $par);
            self::assertArrayHasKey($dica[1], $vars, "$idioma: {$dica[1]}");
            self::assertDoesNotMatchRegularExpression('/\stitle=/', $par);
        }
        // Nenhum label c2fc-chave sem dica.
        self::assertSame(0, preg_match_all('/<label class="c2fc-chave">/', $html), $idioma);
    }

    public function testSwitchesMontadosNoPhpTemDicaEAria(): void
    {
        $php = self::ler('modulos/admin-environment/admin-environment.php');
        preg_match_all("/'<label class=\"c2fc-chave[^\"]*\"([^']*)'/", $php, $m);
        self::assertCount(3, $m[0]);
        foreach ($m[1] as $resto) {
            self::assertStringContainsString('data-c2f-dica=', $resto);
        }
        foreach (['env-switch-noindex-domain-tip', 'env-switch-api-profile-tip', 'env-switch-language-tip'] as $id) {
            self::assertStringContainsString("'" . $id . "'", $php);
        }

        // Domínios do parque: dica no label e aria-label com o domínio no input.
        $marcadores = admin_environment_site_extras_marcadores(
            ['SITE_NOINDEX_DOMAINS' => ''],
            ['parque' => ['dev.site.com'], 'hosts' => ['www.site.com'], 'ambiente' => 'production', 'urlRaiz' => '/',
                'rotulos' => ['env-switch-noindex-domain-tip' => 'Bloquear ou liberar a indexação neste domínio']]
        );
        self::assertStringContainsString('<label class="c2fc-chave" data-c2f-dica="Bloquear ou liberar a indexação neste domínio">', $marcadores['#site-noindex-domains-list#']);
        self::assertStringContainsString('aria-label="Bloquear ou liberar a indexação neste domínio: dev.site.com"', $marcadores['#site-noindex-domains-list#']);
    }

    public function testVariaveisNovasExistemNosDoisIdiomasSemAspasDuplas(): void
    {
        $pt = self::variaveis('pt-br');
        $en = self::variaveis('en');
        $novas = array_filter(array_keys($pt), static fn ($id) => preg_match('/^(env-switch-|site-logo-icon-|site-favicon-)/', $id));
        self::assertGreaterThanOrEqual(33, count($novas));
        foreach ($novas as $id) {
            self::assertArrayHasKey($id, $en, $id);
            self::assertStringNotContainsString('"', $pt[$id], "pt-br:$id");
            self::assertStringNotContainsString('"', $en[$id], "en:$id");
            self::assertDoesNotMatchRegularExpression('/#[\w-]+#/', $pt[$id] . $en[$id], $id);
            if (strpos($id, 'env-switch-') === 0) {
                self::assertNotSame($pt[$id], $en[$id], $id);
            }
        }
        foreach (array_keys($en) as $id) {
            if (preg_match('/^(env-switch-|site-logo-icon-|site-favicon-)/', $id)) self::assertArrayHasKey($id, $pt, $id);
        }
    }
}

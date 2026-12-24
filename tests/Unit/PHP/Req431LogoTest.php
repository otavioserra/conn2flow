<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/site-logo.php';

/**
 * REQ-431 / BATCH-441 (BL-153): o servidor diz se o logo em uso é o do Core; o CSS do acesso lê a marca.
 */
final class Req431LogoTest extends TestCase
{
    private const MARCADOR = '@[[pagina#logo-origem]]@';

    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/c2f-req431-' . bin2hex(random_bytes(4));
        foreach (['assets/images', 'conteudos/files', 'conteudos/images'] as $pasta) {
            mkdir($this->root . '/' . $pasta, 0700, true);
        }
        copy(CONN2FLOW_GESTOR_ROOT . '/assets/images/logo-principal.png', $this->root . '/assets/images/logo-principal.png');
    }

    protected function tearDown(): void
    {
        foreach (['assets/images/logo-principal.png', 'conteudos/files/logo-principal.png', 'conteudos/images/logo-principal.png'] as $arquivo) {
            @unlink($this->root . '/' . $arquivo);
        }
        foreach (['assets/images', 'assets', 'conteudos/files', 'conteudos/images', 'conteudos', ''] as $pasta) {
            @rmdir(rtrim($this->root . '/' . $pasta, '/'));
        }
    }

    private function origem(string $valor, string $raiz = '/'): string
    {
        return gestor_site_logo_origem($valor, $raiz, $this->root . '/conteudos', $this->root . '/assets');
    }

    public function testHashDoLogoDoCoreAcompanhaOArquivo(): void
    {
        self::assertSame(GESTOR_SITE_LOGO_CORE_SHA256, hash_file('sha256', CONN2FLOW_GESTOR_ROOT . '/assets/images/logo-principal.png'));
    }

    public function testLogoDoCoreEhPadraoComoReserva(): void
    {
        self::assertSame('padrao', $this->origem(''));
        self::assertSame('padrao', $this->origem('files/sumiu.png'));
        self::assertSame('padrao', $this->origem('../.env'));
        self::assertSame('padrao', $this->origem('', '/pasta/en/'));
    }

    public function testLogoConfiguradoComNomeDoPadraoEhDoProjeto(): void
    {
        file_put_contents($this->root . '/conteudos/files/logo-principal.png', 'logo do projeto');
        self::assertSame('projeto', $this->origem('files/logo-principal.png'));
        self::assertSame('projeto', $this->origem('https://cdn.example.test/images/logo-principal.png'));
    }

    public function testArquivoDoProjetoNoCaminhoPadraoEhDoProjeto(): void
    {
        file_put_contents($this->root . '/assets/images/logo-principal.png', 'logo do projeto');
        self::assertSame('projeto', $this->origem(''));
        self::assertSame('projeto', $this->origem('files/sumiu.png'));
    }

    public function testSemArquivoNosAssetsValeOPadrao(): void
    {
        unlink($this->root . '/assets/images/logo-principal.png');
        self::assertSame('padrao', $this->origem(''));
        self::assertSame('padrao', gestor_site_logo_origem('', '/', $this->root . '/conteudos', ''));
    }

    public function testMarcarSoTrocaOndeHaOMarcador(): void
    {
        $sem = '<img src="/images/logo-principal.png">';
        self::assertSame($sem, gestor_site_logo_marcar($sem, self::MARCADOR));
        self::assertSame($sem, gestor_site_logo_marcar($sem, ''));
        self::assertMatchesRegularExpression(
            '/^<img data-c2f-logo="(padrao|projeto)">$/',
            gestor_site_logo_marcar('<img data-c2f-logo="' . self::MARCADOR . '">', self::MARCADOR)
        );
    }

    public function testGestorPhpTrocaOMarcadorNaMontagemDaPagina(): void
    {
        $gestor = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $inicio = strpos($gestor, 'function gestor_pagina_variaveis(');
        $corpo = substr($gestor, $inicio, strpos($gestor, "\nfunction ", $inicio + 10) - $inicio);
        self::assertStringContainsString("gestor_site_logo_marcar(\$_GESTOR['pagina'],\$open.'pagina#logo-origem'.\$close,\$_GESTOR['url-raiz'])", $corpo);
    }

    public function testLayoutsDoCoreLevamAMarcaNaImagem(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $html = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/layouts/layout-pagina-sem-permissao-tailwind/layout-pagina-sem-permissao-tailwind.html");
            self::assertMatchesRegularExpression('/<img\b[^>]*src="@\[\[pagina#logo-url\]\]@"[^>]*data-c2f-logo="@\[\[pagina#logo-origem\]\]@"/', $html, $idioma);
        }
    }

    public function testCssDecidePelaMarcaESoNoEscuro(): void
    {
        $css = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/assets/global/acesso-aparencia.css');
        self::assertStringContainsString(
            ':root[data-c2f-appearance="dark"] header:has(.c2f-acesso-aparencia) img:is([data-c2f-logo="projeto"], :not([data-c2f-logo="padrao"], [src*="images/logo-principal.png"])) {',
            $css
        );
    }
}

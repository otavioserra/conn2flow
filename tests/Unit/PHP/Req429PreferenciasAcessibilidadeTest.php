<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** REQ-429 (BL-107): escala de texto e contraste elevado, da allowlist ao <html>, com banco SQLite em memória. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req429PreferenciasAcessibilidadeTest extends TestCase
{
    private const PAINEL = '<!DOCTYPE html><html lang="pt-br" data-c2f-aparencias="1"><head></head><body><div id="c2f-admin-shell"></div></body></html>';
    private const COPIA_ANTIGA = '<html lang="x"><body><div id="c2f-admin-shell" class="min-h-screen"></div></body></html>';
    private const MINIMO = '<!DOCTYPE html><html><head></head><body>corpo</body></html>';
    private const PUBLICA = '<!DOCTYPE html><html lang="pt-br"><head></head><body><p>data-c2f-aparencias="1"</p></body></html>';
    private PDO $pdo;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite required');
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
        $this->pdo = banco_sqlite_conectar(':memory:');
        $this->pdo->exec('CREATE TABLE usuarios_preferencias (id_usuarios_preferencias INTEGER PRIMARY KEY, id_usuarios INTEGER, chave TEXT, valor TEXT, UNIQUE (id_usuarios, chave))');
        $this->pdo->exec('CREATE TABLE layouts (id_layouts INTEGER PRIMARY KEY, id TEXT, language TEXT, html TEXT, css TEXT, css_precompiled TEXT, css_compiled TEXT, framework_css TEXT, plugin TEXT, modulo TEXT)');
        $ins = $this->pdo->prepare("INSERT INTO layouts (id, language, html, framework_css) VALUES (?, 'pt-br', ?, 'fomantic-ui')");
        foreach (['painel' => self::PAINEL, 'site' => self::PUBLICA] as $id => $html) $ins->execute([$id, $html]);
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req429', 'host' => '', 'campos-nomes-cache-ativo' => true];
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        $_GESTOR['development-env'] = false;
        $this->requisicao(self::PAINEL);
    }

    private function requisicao(string $pagina, array $gestor = []): void
    {
        global $_GESTOR;
        unset($_GESTOR['usuario-preferencias-cache'], $_GESTOR['usuario-preferencias-schema'], $_GESTOR['aparencia-apos-layout'], $_GESTOR['paginaIframe'], $_GESTOR['layout#id'], $_GESTOR['css-fim'], $_GESTOR['distributed-context'], $_GESTOR['distributed-frame']);
        $_GESTOR = array_merge($_GESTOR, ['usuario-id' => 7, 'linguagem-codigo' => 'pt-br', 'layout#framework_css' => 'tailwindcss', 'pagina' => $pagina], $gestor);
    }

    private function pagina(string $html, array $gestor = []): string
    {
        global $_GESTOR;
        $this->requisicao($html, $gestor);
        gestor_pagina_acessibilidade();
        return $_GESTOR['pagina'];
    }

    public function testCatalogoAceitaSoOsValoresPrevistos(): void
    {
        $catalogo = usuario_preferencias_catalogo();
        self::assertSame(['padrao' => '100', 'valores' => ['100', '112', '125']], $catalogo['ui_escala_texto']);
        self::assertSame(['padrao' => '0', 'valores' => ['0', '1']], $catalogo['ui_contraste_elevado']);
        self::assertSame('112', usuario_preferencia_normalizar('ui_escala_texto', 112));
        self::assertSame('125', usuario_preferencia_normalizar('ui_escala_texto', ' 125 '));
        foreach (['', '0', '110', '200', '125%', '1.25', '112" onload="x', ['125'], 1.25, null, true] as $valor) self::assertNull(usuario_preferencia_normalizar('ui_escala_texto', $valor));
        self::assertSame('1', usuario_preferencia_normalizar('ui_contraste_elevado', true));
        self::assertNull(usuario_preferencia_normalizar('ui_contraste_elevado', 'alto'));
        // O gravador de chave livre do Dashboard não alcança as duas.
        self::assertTrue(usuario_preferencia_chave_reservada('ui_escala_texto'));
        self::assertTrue(usuario_preferencia_chave_reservada('UI_contraste_elevado'));
    }

    public function testGravaEReleNoSqlitePorUsuarioSemTocarNasOutras(): void
    {
        $this->pdo->exec("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (7, 'admin_content_width', 'full'), (7, 'dashboard_densidade', 'p'), (7, 'ui_reduzir_animacoes', '1'), (7, 'admin_appearance', 'dark')");
        foreach (['112', '125'] as $valor) self::assertTrue(usuario_preferencia_salvar('ui_escala_texto', $valor));
        self::assertTrue(usuario_preferencia_salvar('ui_contraste_elevado', '1'));
        self::assertFalse(usuario_preferencia_salvar('ui_escala_texto', '150'));
        $this->requisicao(self::PAINEL);
        self::assertSame(['125', '1', 'full', 'p', '1'], array_map('usuario_preferencia_obter', ['ui_escala_texto', 'ui_contraste_elevado', 'admin_content_width', 'dashboard_densidade', 'ui_reduzir_animacoes']));
        self::assertSame('100', usuario_preferencia_obter('ui_escala_texto', null, 8));
        self::assertSame('dark', $this->pdo->query("SELECT valor FROM usuarios_preferencias WHERE id_usuarios=7 AND chave='admin_appearance'")->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM usuarios_preferencias WHERE chave='ui_escala_texto'")->fetchColumn());
    }

    public function testNoPadraoOHtmlNaoMuda(): void
    {
        self::assertSame(self::PAINEL, $this->pagina(self::PAINEL), 'sem linha no banco');
        usuario_preferencia_salvar('ui_escala_texto', '100');
        usuario_preferencia_salvar('ui_contraste_elevado', '0');
        self::assertSame(self::PAINEL, $this->pagina(self::PAINEL), 'padrão gravado');
        $this->pdo->exec("UPDATE usuarios_preferencias SET valor='999\"><script>'");
        self::assertSame(self::PAINEL, $this->pagina(self::PAINEL), 'valor adulterado no banco');
    }

    public function testMarcaOPainelComAFlagDeTemasDesligada(): void
    {
        usuario_preferencia_salvar('ui_escala_texto', '125');
        $html = $this->pagina(self::PAINEL);
        self::assertStringContainsString('<html data-c2f-escala-texto="125" lang="pt-br" data-c2f-aparencias="1">', $html);
        self::assertStringNotContainsString('data-c2f-contraste', $html);
        usuario_preferencia_salvar('ui_contraste_elevado', '1');
        $html = $this->pagina(self::PAINEL);
        self::assertStringContainsString('<html data-c2f-escala-texto="125" data-c2f-contraste="alto" lang="pt-br"', $html);
        self::assertSame($html, $this->pagina($html), 'não duplica');
        self::assertStringStartsWith('<html data-c2f-escala-texto="125" data-c2f-contraste="alto" lang="x">', $this->pagina(self::COPIA_ANTIGA));
        // Tema e movimento reduzido convivem com as duas.
        $html = aparencia_html_aplicar(gestor_html_movimento_reduzido_aplicar($html), 'dark');
        foreach (['data-c2f-appearance="dark"', 'data-c2f-reduced-motion="1"', 'data-c2f-escala-texto="125"', 'data-c2f-contraste="alto"'] as $atributo) self::assertSame(1, substr_count($html, $atributo), $atributo);
    }

    public function testPaginaPublicaEVisitanteNuncaMudam(): void
    {
        usuario_preferencia_salvar('ui_escala_texto', '125');
        usuario_preferencia_salvar('ui_contraste_elevado', '1');
        self::assertSame(self::PUBLICA, $this->pagina(self::PUBLICA, ['controles-incluidos' => true, 'layout#id' => 'site']));
        self::assertSame(self::PAINEL, $this->pagina(self::PAINEL, ['usuario-id' => 0]));
        self::assertSame(self::MINIMO, $this->pagina(self::MINIMO, ['paginaIframe' => true, 'layout#id' => 'site']), 'widget ou barra do site em iframe');
        self::assertSame(self::MINIMO, $this->pagina(self::MINIMO, ['paginaIframe' => true]));
    }

    public function testContextoDistribuidoNaoRecebeOsAtributos(): void
    {
        usuario_preferencia_salvar('ui_escala_texto', '125');
        usuario_preferencia_salvar('ui_contraste_elevado', '1');
        self::assertSame(self::PAINEL, $this->pagina(self::PAINEL, ['distributed-context' => ['delegado' => true]]));
        self::assertSame(self::PAINEL, $this->pagina(self::PAINEL, ['distributed-frame' => true]));
        self::assertSame(self::MINIMO, $this->pagina(self::MINIMO, ['distributed-frame' => true, 'paginaIframe' => true, 'layout#id' => 'painel']));
        self::assertNotSame(self::PAINEL, $this->pagina(self::PAINEL), 'fora dele as preferências valem');
    }

    public function testIframeDoPainelSegueOLayoutQueAPaginaTeria(): void
    {
        global $_GESTOR;
        usuario_preferencia_salvar('ui_escala_texto', '112');
        self::assertStringContainsString('<html data-c2f-escala-texto="112">', $this->pagina(self::MINIMO, ['paginaIframe' => true, 'layout#id' => 'painel']));
        self::assertSame('tailwindcss', $_GESTOR['layout#framework_css'], 'ler o layout original não troca o framework da página');
        self::assertSame(self::MINIMO, $this->pagina(self::MINIMO, ['layout#id' => 'painel']), 'fora do iframe vale o HTML servido');
    }

    public static function flags(): array
    {
        return ['desligada' => ['false'], 'ligada' => ['true']];
    }

    #[DataProvider('flags')]
    public function testABibliotecaDeControlesEnfileiraEARotinaDaPaginaExecuta(string $flag): void
    {
        global $_GESTOR;
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'); // sem as tabelas de textos e de temas do idioma
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = $flag;
        usuario_preferencia_salvar('ui_contraste_elevado', '1');
        $this->requisicao(self::PAINEL, ['controles-incluidos' => false]);
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/controles.php';
        controles_incluir();
        controles_incluir();
        self::assertSame(['gestor_pagina_acessibilidade'], $_GESTOR['aparencia-apos-layout']);
        gestor_pagina_aparencia();
        self::assertStringContainsString('data-c2f-contraste="alto"', $_GESTOR['pagina']);
    }
}

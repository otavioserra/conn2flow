<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** REQ-419: aparencia_iframe_layout(), com banco em memória que conta as consultas, e as molduras que abrem as janelas. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req419AparenciaIframeTest extends TestCase
{
    private const MINIMO = '<!DOCTYPE html><html><head></head><body>@[[pagina#corpo]]@</body></html>';
    private const MARCADO = '<!DOCTYPE html><html data-c2f-aparencias="1"><head></head><body>@[[pagina#corpo]]@</body></html>';
    private PDO $pdo;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
        $this->pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO {
            public array $consultas = [];
            public function query(string $sql, ?int $modo = null, mixed ...$args): PDOStatement|false
            {
                $this->consultas[] = $sql;
                return parent::query($sql, $modo, ...$args);
            }
        };
        $this->pdo->exec('CREATE TABLE usuarios_preferencias (id_usuarios INTEGER, chave TEXT, valor TEXT)');
        $this->pdo->exec("CREATE TABLE themes (owner TEXT, id TEXT, name TEXT, contexts TEXT DEFAULT 'admin', css TEXT, status TEXT DEFAULT 'A', project TEXT)");
        $this->pdo->exec('CREATE TABLE themes_languages (owner TEXT, language TEXT, id TEXT, name TEXT, css TEXT, status TEXT, project TEXT)');
        $this->pdo->exec('CREATE TABLE layouts (id_layouts INTEGER PRIMARY KEY, id TEXT, language TEXT, html TEXT, css TEXT, css_precompiled TEXT, css_compiled TEXT, framework_css TEXT, plugin TEXT, modulo TEXT)');
        $this->pdo->exec("INSERT INTO themes (owner, id, name, css) VALUES ('core', 'original', 'Original', NULL), ('core', 'dark', 'Dark', 'html[data-c2f-appearance=\"dark\"] { color-scheme: dark; }')");
        $this->pdo->exec("INSERT INTO usuarios_preferencias VALUES (7, 'admin_appearance', 'dark')");
        $ins = $this->pdo->prepare("INSERT INTO layouts (id, language, html, framework_css) VALUES (?, 'pt-br', ?, 'fomantic-ui')");
        foreach (['painel' => '<html lang="x" data-c2f-aparencias="1">', 'sem-marca' => '<html lang="x">', 'marca-no-corpo' => '<html><body><div data-c2f-aparencias="1"></div></body>', 'marca-zero' => '<html data-c2f-aparencias="0">'] as $id => $html) $ins->execute([$id, $html]);
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req419', 'host' => '', 'campos-nomes-cache-ativo' => true];
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT']);
        $_GESTOR['development-env'] = false;
        $this->requisicao();
    }

    private function requisicao(array $gestor = []): void
    {
        global $_GESTOR;
        unset($_GESTOR['aparencias-cache'], $_GESTOR['aparencia-aplicada'], $_GESTOR['aparencia-iframe'], $_GESTOR['css-fim'], $_GESTOR['usuario-preferencias-cache'],
            $_GESTOR['usuario-preferencias-schema'], $_GESTOR['distributed-context'], $_GESTOR['distributed-frame']);
        $_GESTOR = array_merge($_GESTOR, ['usuario-id' => 7, 'linguagem-codigo' => 'pt-br', 'controles-incluidos' => true, 'layout#framework_css' => 'tailwindcss', 'pagina' => self::MINIMO], $gestor);
        $this->pdo->consultas = [];
    }

    public function testMarcaOLayoutMinimoSoQuandoOOriginalADeclara(): void
    {
        global $_GESTOR;
        self::assertSame(self::MARCADO, aparencia_iframe_layout('painel', self::MINIMO));
        self::assertSame('tailwindcss', $_GESTOR['layout#framework_css'], 'ler o layout original não troca o framework da página');
        self::assertCount(1, preg_grep('/FROM layouts/i', $this->pdo->consultas));
        foreach (['sem-marca', 'marca-no-corpo', 'marca-zero', 'nao-existe', '', null] as $id) {
            $this->requisicao();
            self::assertSame(self::MINIMO, aparencia_iframe_layout($id, self::MINIMO), (string)$id);
            self::assertArrayNotHasKey('aparencia-iframe', $_GESTOR);
        }
    }

    public function testForaDosCasosPrevistosVoltaIgualESemLerLayout(): void
    {
        $casos = ['anônimo' => ['usuario-id' => 0], 'contexto distribuído' => ['distributed-context' => ['delegado' => true]], 'moldura distribuída' => ['distributed-frame' => ['tipo' => 'panel']]];
        foreach ($casos as $nome => $gestor) {
            $this->requisicao($gestor);
            self::assertSame(self::MINIMO, aparencia_iframe_layout('painel', self::MINIMO), $nome);
            self::assertSame([], $this->pdo->consultas, $nome);
        }
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        $this->requisicao();
        self::assertSame(self::MINIMO, aparencia_iframe_layout('painel', self::MINIMO));
        self::assertSame([], $this->pdo->consultas, 'flag desligada: nenhuma consulta');
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        $this->pdo->exec('DELETE FROM themes');
        $this->requisicao();
        self::assertSame(self::MINIMO, aparencia_iframe_layout('painel', self::MINIMO), 'sem catálogo');
        self::assertSame([], preg_grep('/FROM layouts/i', $this->pdo->consultas));
    }

    /** A cascata: a biblioteca de controles entra antes do CSS autoral, que continua vencendo. */
    public function testControlesEntramAntesDoCssAutoralDaPagina(): void
    {
        global $_GESTOR;
        $_GESTOR['bibliotecas-path'] = CONN2FLOW_GESTOR_ROOT . '/bibliotecas/';
        $_GESTOR['bibliotecas-dados']['controles'] = ['controles.php'];
        $_GESTOR['controles-incluidos'] = false;
        $_GESTOR['css'] = ['AUTORAL'];
        aparencia_iframe_layout('painel', self::MINIMO);
        self::assertCount(2, $_GESTOR['css']);
        self::assertStringContainsString('controles.css', $_GESTOR['css'][0]);
        self::assertSame('AUTORAL', $_GESTOR['css'][1]);
    }

    public function testRegraDoCorpoSoNaJanelaEAntesDosTemas(): void
    {
        global $_GESTOR;
        $_GESTOR['pagina'] = aparencia_iframe_layout('painel', self::MINIMO);
        gestor_pagina_aparencia();
        self::assertStringContainsString('<html data-c2f-appearance="dark" data-c2f-aparencias="1">', $_GESTOR['pagina']);
        self::assertCount(1, $_GESTOR['css-fim']);
        self::assertStringStartsWith("<style data-c2f-css-role=\"appearance\">\n" . aparencia_iframe_css() . "\nhtml[data-c2f-appearance=\"dark\"]", $_GESTOR['css-fim'][0]);
        self::assertDoesNotMatchRegularExpression('/#[0-9a-f]{3}|rgb|oklch/i', aparencia_iframe_css(), 'só papéis do tema');

        $this->requisicao(['pagina' => self::MARCADO]);
        gestor_pagina_aparencia();
        self::assertStringNotContainsString('> body)', $_GESTOR['css-fim'][0], 'a tela com a casca do painel fica como está');
    }

    /** O documento em branco entre duas aberturas é claro: com o esquema do Escuro no iframe, o navegador o pintaria de branco. */
    public function testMoldurasDoCoreEOLayoutMinimo(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            foreach (["resources/$idioma/components/interface-iframe-modal-tailwind/interface-iframe-modal-tailwind.html", "modulos/perfil-usuario/resources/$idioma/pages/perfil-usuario/perfil-usuario.html"] as $arquivo) {
                $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/$arquivo");
                self::assertSame(1, preg_match_all('/<iframe\b[^>]*>/', $html, $m), $arquivo);
                self::assertStringContainsString('style="color-scheme:light"', $m[0][0], $arquivo);
            }
            // Servido também à barra do site e aos widgets: nunca com a marca.
            self::assertFalse(aparencia_html_suportado(file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/layouts/layout-iframe-tailwindcss/layout-iframe-tailwindcss.html")), $idioma);
        }
    }
}

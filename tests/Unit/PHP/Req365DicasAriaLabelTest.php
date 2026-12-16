<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'gestor.php';
require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'interface.php';

/**
 * REQ-365 / BATCH-375 (1B): topbar e sidebar do layout administrativo usam
 * data-c2f-dica + aria-label vindos de variaveis PT-BR/EN (sem title nativo duplicando).
 */
final class Req365DicasAriaLabelTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../../../gestor/resources/';

    /** @return array<string,array{0:string}> */
    public static function idiomas(): array
    {
        return ['pt-br' => ['pt-br'], 'en' => ['en']];
    }

    private function variaveis(string $l): array
    {
        $ids = [];
        foreach (json_decode((string) file_get_contents(self::RAIZ . $l . '/variables.json'), true) as $v) {
            $ids[$v['id']] = $v['value'];
        }
        return $ids;
    }

    #[DataProvider('idiomas')]
    public function testSidebarBotoesDeAcaoTemDicaEAriaLabel(string $l): void
    {
        $html = (string) file_get_contents(self::RAIZ . $l . '/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.html');
        $vars = $this->variaveis($l);
        foreach (['admin-sidebar-site', 'admin-sidebar-dashboard3d', 'admin-sidebar-close'] as $id) {
            $this->assertStringContainsString('aria-label="@[[' . $id . ']]@"', $html);
            $this->assertStringContainsString('data-c2f-dica="@[[' . $id . ']]@"', $html);
            $this->assertArrayHasKey($id, $vars);
            $this->assertNotSame('', $vars[$id]);
        }
        $this->assertDoesNotMatchRegularExpression('/data-admin-(fechar|dashboard3d)[^>]*\stitle=/', $html);
    }

    #[DataProvider('idiomas')]
    public function testLogoDaTopbarApontaParaDashboardComDica(string $l): void
    {
        $html = (string) file_get_contents(self::RAIZ . $l . '/components/admin-topbar-tailwind/admin-topbar-tailwind.html');
        $this->assertMatchesRegularExpression('/dashboard\/"\s+aria-label="@\[\[topbar-dashboard-logo-label\]\]@"\s+data-c2f-dica="@\[\[topbar-dashboard\]\]@"/', $html);
        $esperado = $l === 'en' ? 'Go to Dashboard' : 'Ir para o Dashboard';
        $this->assertSame($esperado, $this->variaveis($l)['topbar-dashboard']);
        $this->assertStringContainsString('Conn2Flow', $this->variaveis($l)['topbar-dashboard-logo-label']);
        $this->assertStringContainsString($esperado, $this->variaveis($l)['topbar-dashboard-logo-label']);
    }

    #[DataProvider('idiomas')]
    public function testBotoesCompartilhadosDeModalTemDicaAriaLabelEVariaveis(string $l): void
    {
        $vars = $this->variaveis($l);
        $arquivos = [
            'html-editor-modal-tailwind', 'html-editor-page-modification-tailwind', 'ia-prompt-modais-tailwind',
            'ia-prompt-tailwind', 'interface-iframe-modal-tailwind', 'html-editor-visual-modal-tailwind', 'html-editor-tailwind',
        ];
        $usados = [];
        foreach ($arquivos as $c) {
            $html = (string) file_get_contents(self::RAIZ . $l . '/components/' . $c . '/' . $c . '.html');
            preg_match_all('/@\[\[(acao-[a-z0-9-]+-(?:dica|label))\]\]@/', $html, $m);
            $usados = array_merge($usados, $m[1]);
        }
        $this->assertGreaterThanOrEqual(13, count(array_unique($usados)));
        foreach (array_unique($usados) as $id) {
            $this->assertArrayHasKey($id, $vars, "$l sem variavel $id");
            $this->assertNotSame('', trim($vars[$id]));
        }
        $this->assertStringNotContainsString('>Cancelar<', (string) file_get_contents(self::RAIZ . $l . '/components/ia-prompt-modais-tailwind/ia-prompt-modais-tailwind.html'));
    }

    public function testParidadeDeVariaveisAcaoEntreIdiomas(): void
    {
        $pt = array_filter(array_keys($this->variaveis('pt-br')), fn ($i) => str_starts_with($i, 'acao-') || str_starts_with($i, 'admin-sidebar-'));
        $en = array_filter(array_keys($this->variaveis('en')), fn ($i) => str_starts_with($i, 'acao-') || str_starts_with($i, 'admin-sidebar-'));
        sort($pt);
        sort($en);
        $this->assertSame($pt, $en);
        $this->assertNotEmpty($pt);
    }

    public function testInterfaceBotoesHtmlEmiteAriaLabel(): void
    {
        global $_GESTOR;
        $_GESTOR['layout#framework_css'] = 'tailwindcss';
        $html = interface_botoes_html([
            'adicionar' => ['cor' => 'blue', 'icon' => 'plus', 'rotulo' => 'Adicionar', 'tooltip' => 'Cria um novo item.', 'url' => '/x/adicionar/'],
            'so-icone' => ['cor' => 'blue', 'icon' => 'plus', 'rotulo' => '', 'tooltip' => 'Somente ícone', 'url' => '/x/y/'],
            'cb' => ['cor' => 'green', 'icon' => 'save', 'rotulo' => 'Salvar', 'tooltip' => 'Grava tudo.', 'url' => '#', 'callback' => 'salvar'],
        ]);
        $this->assertStringContainsString('data-c2f-dica="Cria um novo item."', $html);
        $this->assertStringContainsString('aria-label="Adicionar"', $html);
        $this->assertStringContainsString('aria-label="Somente ícone"', $html);
        $this->assertStringContainsString('aria-label="Salvar"', $html);
        $this->assertSame(3, substr_count($html, 'aria-label='));
    }

    #[DataProvider('idiomas')]
    public function testComponentesVolta3SemDicaFixaEComVariaveis(string $l): void
    {
        $vars = $this->variaveis($l);
        $comps = [
            'html-editor-modelos-tailwind', 'ia-sem-servidor-tailwind', 'interface-listar-tailwind',
            'html-editor-page-modification-tailwind', 'html-editor-tailwind', 'html-editor-publisher-controls-tailwind',
        ];
        foreach ($comps as $c) {
            $html = (string) file_get_contents(self::RAIZ . $l . '/components/' . $c . '/' . $c . '.html');
            $this->assertDoesNotMatchRegularExpression('/data-c2f-dica="[^@#"][^"]*"/', $html, "$l/$c tem dica fixa");
            preg_match_all('/(?:aria-label|data-c2f-dica)="@\[\[([a-z0-9-]+-(?:label|dica))\]\]@"/', $html, $m);
            foreach (array_unique($m[1]) as $id) {
                $this->assertArrayHasKey($id, $vars, "$l/$c sem variavel $id");
            }
        }
        $html = (string) file_get_contents(self::RAIZ . $l . '/components/html-editor-publisher-controls-tailwind/html-editor-publisher-controls-tailwind.html');
        $this->assertStringContainsString('id="add-all-variables-ai" aria-label="@[[pub-gerar-todas-ia-label]]@"', $html);
    }

    #[DataProvider('idiomas')]
    public function testDicaNaoVaiEmElementoPosicionadoNemEmSelect(string $l): void
    {
        // [data-c2f-dica]{position:relative} desloca absolute/fixed/sticky; select recebe dica so no contêiner.
        $arquivos = array_merge(
            glob(self::RAIZ . $l . '/components/*-tailwind/*-tailwind.html') ?: [],
            glob(self::RAIZ . $l . '/layouts/layout-administrativo-tailwind/*.html') ?: []
        );
        $this->assertNotEmpty($arquivos);
        foreach ($arquivos as $f) {
            $html = (string) file_get_contents($f);
            preg_match_all('/<(\w+)\s[^>]*data-c2f-dica="[^>]*>/s', $html, $m, PREG_SET_ORDER);
            foreach ($m as $t) {
                if (strpos($t[0], 'modelos-search-clear') !== false) {
                    $this->fail(basename($f) . ': botao absolute com data-c2f-dica');
                }
                $this->assertNotSame('select', $t[1], basename($f) . ': select com data-c2f-dica');
                $this->assertDoesNotMatchRegularExpression('/\sclass="[^"]*\b(absolute|fixed|sticky)\b/', $t[0], basename($f) . ': elemento posicionado com dica');
            }
        }
    }

    public function testMarcadoresRepetidosSaoTrocadosPorCompleto(): void
    {
        $raiz = __DIR__ . '/../../../gestor/bibliotecas/';
        $editor = (string) file_get_contents($raiz . 'html-editor.php');
        foreach (['#add-element-tooltip#', '#undo-tooltip#', '#redo-tooltip#'] as $m) {
            $this->assertMatchesRegularExpression('/modelo_var_troca_tudo\(\$modalPagina,\s*\'' . preg_quote($m, '/') . '\'/', $editor, $m);
        }
        $listar = (string) file_get_contents($raiz . 'interface-listar-tailwind.php');
        $this->assertMatchesRegularExpression('/foreach\(\$textos as \$marcador => \$id\)\{\s*\$pagina = modelo_var_troca_tudo\(/', $listar);

        foreach (self::idiomas() as [$l]) {
            foreach (['html-editor-visual-modal-tailwind' => ['#add-element-tooltip#', '#undo-tooltip#', '#redo-tooltip#'], 'interface-listar-tailwind' => ['#quantidade#']] as $c => $marcadores) {
                $html = (string) file_get_contents(self::RAIZ . $l . '/components/' . $c . '/' . $c . '.html');
                foreach ($marcadores as $m) {
                    $this->assertGreaterThan(1, substr_count($html, $m), "$l/$c repete $m: exige troca global");
                }
            }
        }
    }
}

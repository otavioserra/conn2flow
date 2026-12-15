<?php

declare(strict_types=1);

use Conn2Flow\Cli\Support\Docs\DocsBuilder;
use Conn2Flow\Cli\Support\Docs\DocsTree;
use PHPUnit\Framework\TestCase;

foreach (['Frontmatter', 'DocsAuditor', 'LibraryReference', 'FunctionReferenceHtml', 'DocsTheme', 'MarkdownRenderer', 'DocsTree', 'SddSource', 'DocsBuilder'] as $class) {
    require_once CONN2FLOW_ROOT . '/cli/src/Support/Docs/' . $class . '.php';
}

/**
 * REQ-357 1.2: `sdd.keep_menu` decide só o grupo da memória MDD no menu `docs-sidebar`.
 * Padrão `true` mantém o comportamento anterior (DEC-136); `false` tira o grupo do menu sem retirar páginas.
 */
final class DocsSddKeepMenuReq357Test extends TestCase
{
    private string $root;
    private string $res;
    private string $sddHeaderId;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-keepmenu-' . bin2hex(random_bytes(4));
        foreach (['pt-br', 'en'] as $lang) {
            mkdir($this->root . '/ai-workspace/' . $lang . '/docs/guides', 0777, true);
            mkdir($this->root . '/site/resources/' . $lang . '/templates/article', 0777, true);
            mkdir($this->root . '/site/resources/' . $lang . '/templates/side', 0777, true);
            file_put_contents($this->root . '/site/resources/' . $lang . '/templates/article/article.html', '<h1>@[[publisher#text#titulo]]@</h1>@[[publisher#html#conteudo]]@');
            file_put_contents($this->root . '/site/resources/' . $lang . '/templates/side/side.html', '<nav>Menu</nav>');
            file_put_contents($this->root . '/ai-workspace/' . $lang . '/docs/index.md', "---\ntitle: \"Docs\"\nsection: home\n---\n\n# Docs\n\n[Install](guides/install.md)\n");
            file_put_contents($this->root . '/ai-workspace/' . $lang . '/docs/guides/install.md', "---\ntitle: \"Install\"\nsection: guides\n---\n\n# Install\n\nText.\n");
        }
        mkdir($this->root . '/memory/process', 0777, true);
        file_put_contents($this->root . '/memory/README.md', "# MDD\n\nMemória pública.\n");
        file_put_contents($this->root . '/memory/process/01-WORKFLOW.md', "# Fluxo\n\nFluxo público.\n");
        $this->res = $this->root . '/site/resources/pt-br';
        $this->sddHeaderId = 'item_' . substr(md5('h|sdd'), 0, 12);
    }

    protected function tearDown(): void
    {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    /** @return array<string, mixed> */
    private function config(array $sdd): array
    {
        $config = [
            'languages' => ['pt-br', 'en'], 'base_path' => 'docs/', 'layout' => 'layout',
            'article_template' => 'article', 'menu' => ['id' => 'docs-sidebar', 'template' => 'side'],
            'publishers' => [
                'docs-guides' => ['sections' => ['guides']],
                'docs-sdd' => ['sections' => ['sdd'], 'index_path' => 'sdd/', 'index_widget' => 'docs-sdd-index'],
            ],
            'site_url' => 'https://example.com/',
        ];
        if ($sdd !== []) {
            $config['sdd'] = $sdd;
        }

        return $config;
    }

    /** @return array<string, mixed> */
    private function plan(array $sdd): array
    {
        $plan = (new DocsBuilder(new DocsTree($this->root), $this->root . '/site', $this->config($sdd)))->plan();
        self::assertSame([], $plan['errors']);

        return $plan;
    }

    /** @return list<array<string, mixed>> */
    private function menu(array $plan): array
    {
        return json_decode($plan['write'][$this->res . '/menus.json'], true)[0]['fields_schema']['menus']['visible_to_all'];
    }

    /** Ids de página e de item em toda a árvore do menu (recursivo). */
    private static function menuRefs(array $items): array
    {
        $refs = [];
        foreach ($items as $item) {
            $refs[] = (string)($item['page_id'] ?? $item['id']);
            $refs = array_merge($refs, self::menuRefs($item['children'] ?? []));
        }

        return $refs;
    }

    private static function hasSddRef(array $refs): bool
    {
        foreach ($refs as $ref) {
            if ($ref === 'docs-sdd' || str_starts_with($ref, 'docs-sdd-')) {
                return true;
            }
        }

        return false;
    }

    /** Estado já publicado por um build anterior com a seção ligada: páginas, publicações e grupo MDD no menu. */
    private function seedLegacySdd(): void
    {
        mkdir($this->res . '/pages/docs-sdd-README', 0777, true);
        mkdir($this->res . '/publisher_pages/docs-sdd-README', 0777, true);
        file_put_contents($this->res . '/pages.json', json_encode([
            ['id' => 'docs-sdd', 'name' => 'MDD', 'path' => 'docs/mdd/'],
            ['id' => 'docs-sdd-README', 'name' => 'README', 'path' => 'docs/mdd/README/', 'publisher_id' => 'docs-sdd'],
            ['id' => 'home', 'name' => 'Home', 'path' => '/'],
        ]));
        file_put_contents($this->res . '/publisher-pages.json', json_encode([
            ['page_id' => 'docs-sdd-README', 'publisher_id' => 'docs-sdd', 'fields_values' => []],
        ]));
        file_put_contents($this->res . '/menus.json', json_encode([
            ['id' => 'docs-sidebar', 'fields_schema' => ['menus' => ['visible_to_all' => [
                ['id' => 'item_x', 'type' => 'pagina', 'page_id' => 'docs-sdd', 'label' => 'MDD', 'children' => [
                    ['id' => 'item_y', 'type' => 'pagina', 'page_id' => 'docs-sdd-README', 'label' => 'README', 'children' => []],
                ]],
                ['id' => $this->sddHeaderId, 'type' => 'cabecalho', 'label' => 'MDD', 'children' => []],
            ]]]],
        ]));
    }

    private function assertLegacyPagesKept(array $plan): void
    {
        self::assertSame([], $plan['delete']);
        $ids = array_column(json_decode($plan['write'][$this->res . '/pages.json'], true), 'id');
        self::assertContains('docs-sdd', $ids);
        self::assertContains('docs-sdd-README', $ids);
        self::assertContains('home', $ids);
        self::assertContains('docs-sdd-README', array_column(json_decode($plan['write'][$this->res . '/publisher-pages.json'], true), 'page_id'));
    }

    public function testSecaoLigadaPadraoETrueGeramOGrupoMddNoMenu(): void
    {
        foreach ([['enabled' => true], ['enabled' => true, 'keep_menu' => true]] as $sdd) {
            $refs = self::menuRefs($this->menu($this->plan($sdd)));
            self::assertTrue(self::hasSddRef($refs), 'grupo MDD deveria estar no menu com ' . json_encode($sdd));
            self::assertContains('docs-guides-install', $refs);
        }
    }

    public function testSecaoLigadaComKeepMenuFalseGeraPaginasMasOmiteOGrupo(): void
    {
        $plan = $this->plan(['enabled' => true, 'keep_menu' => false]);
        $refs = self::menuRefs($this->menu($plan));
        self::assertFalse(self::hasSddRef($refs), 'grupo MDD não deveria estar no menu');
        self::assertNotContains($this->sddHeaderId, $refs);
        self::assertContains('docs-guides-install', $refs);

        // As páginas da memória MDD continuam sendo geradas e publicadas.
        $ids = array_column(json_decode($plan['write'][$this->res . '/pages.json'], true), 'id');
        self::assertContains('docs-sdd', $ids);
        self::assertContains('docs-sdd-README', $ids);
        self::assertContains('docs-sdd-process-01-WORKFLOW', $ids);
        self::assertArrayHasKey($this->res . '/pages/docs-sdd-process-01-WORKFLOW/docs-sdd-process-01-WORKFLOW.html', $plan['write']);
    }

    public function testSecaoDesligadaPreservaGrupoLegadoPorPadrao(): void
    {
        $this->seedLegacySdd();
        foreach ([[], ['enabled' => false], ['enabled' => false, 'keep_menu' => true]] as $sdd) {
            $plan = $this->plan($sdd);
            $topo = array_column($this->menu($plan), 'id');
            self::assertContains('item_x', $topo, 'grupo legado deveria ficar com ' . json_encode($sdd));
            self::assertContains($this->sddHeaderId, $topo);
            $this->assertLegacyPagesKept($plan);
        }
    }

    public function testSecaoDesligadaComKeepMenuFalseRetiraGrupoLegadoSemApagarPaginas(): void
    {
        $this->seedLegacySdd();
        $plan = $this->plan(['enabled' => false, 'keep_menu' => false]);
        $refs = self::menuRefs($this->menu($plan));
        self::assertFalse(self::hasSddRef($refs));
        self::assertNotContains($this->sddHeaderId, $refs);
        self::assertContains('docs-guides-install', $refs);

        // DEC-136: nenhuma página `docs-sdd*` sai; pastas e entradas ficam como estão.
        $this->assertLegacyPagesKept($plan);
        foreach ($plan['delete'] as $pasta) {
            self::assertStringNotContainsString('docs-sdd', $pasta);
        }
        self::assertArrayNotHasKey($this->res . '/pages/docs-sdd-README/docs-sdd-README.html', $plan['write']);
    }
}

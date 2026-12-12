<?php

declare(strict_types=1);

use Conn2Flow\Cli\Support\Docs\DocsBuilder;
use Conn2Flow\Cli\Support\Docs\DocsTree;
use PHPUnit\Framework\TestCase;

foreach (['Frontmatter', 'DocsAuditor', 'LibraryReference', 'FunctionReferenceHtml', 'DocsTheme', 'MarkdownRenderer', 'DocsTree', 'SddSource', 'DocsBuilder'] as $class) {
    require_once CONN2FLOW_ROOT . '/cli/src/Support/Docs/' . $class . '.php';
}

/**
 * Seletor de perfil do leitor nas docs e seção `sdd` opcional sem retirada das páginas já geradas.
 */
final class DocsPerfilESddOpcionalTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-perfil-' . bin2hex(random_bytes(4));
        foreach (['pt-br', 'en'] as $lang) {
            mkdir($this->root . '/ai-workspace/' . $lang . '/docs/guides', 0777, true);
            mkdir($this->root . '/site/resources/' . $lang . '/templates/article', 0777, true);
            mkdir($this->root . '/site/resources/' . $lang . '/templates/side', 0777, true);
            file_put_contents($this->root . '/site/resources/' . $lang . '/templates/article/article.html', '<h1>@[[publisher#text#titulo]]@</h1>@[[publisher#html#conteudo]]@');
            file_put_contents($this->root . '/site/resources/' . $lang . '/templates/side/side.html', '<nav>Menu</nav>');
            file_put_contents($this->root . '/ai-workspace/' . $lang . '/docs/guides/install.md', "---\ntitle: \"Install\"\nsection: guides\n---\n\n# Install\n\nText.\n");
            file_put_contents($this->root . '/ai-workspace/' . $lang . '/docs/guides/deploy.md', "---\ntitle: \"Deploy\"\nsection: guides\n---\n\n# Deploy\n\nText.\n");
        }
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
    private function config(array $extra = []): array
    {
        return $extra + [
            'languages' => ['pt-br', 'en'], 'base_path' => 'docs/', 'layout' => 'layout',
            'article_template' => 'article', 'menu' => ['id' => 'docs-sidebar', 'template' => 'side'],
            'publishers' => ['docs-guides' => ['sections' => ['guides']]],
            'site_url' => 'https://example.com/',
        ];
    }

    private function writeIndex(string $lang, bool $withProfiles): void
    {
        $fm = "---\ntitle: \"Docs\"\nsection: home\n";
        if ($withProfiles) {
            $fm .= "profile_business: negocios\nprofile_agencies: agencias\nprofile_developers: devs\n";
        }
        $body = "# Docs\n\nIntro.\n\n## Trilhas\n\n### Negócios\n\n- [Instalar](guides/install.md): texto.\n\n"
            . "### Agências\n\n- [Publicar](guides/deploy.md)\n\n### Devs\n\n- [Instalar](guides/install.md)\n- [Publicar](guides/deploy.md)\n\n## Referência\n\nFim.\n";
        file_put_contents($this->root . '/ai-workspace/' . $lang . '/docs/index.md', $fm . "---\n\n" . $body);
    }

    private function page(array $plan, string $lang, string $id): string
    {
        return $plan['write'][$this->root . '/site/resources/' . $lang . '/pages/' . $id . '/' . $id . '.html'];
    }

    public function testSeletorNaInicialAntesDaPrimeiraTrilhaEAtalhosNasDemaisPaginas(): void
    {
        $this->writeIndex('pt-br', true);
        $this->writeIndex('en', true);
        $plan = (new DocsBuilder(new DocsTree($this->root), $this->root . '/site', $this->config()))->plan();
        self::assertSame([], $plan['errors']);

        $home = $this->page($plan, 'pt-br', 'docs');
        self::assertStringContainsString('data-docs-profiles hidden', $home);
        self::assertStringContainsString('data-docs-profile="business" data-docs-profile-anchor="negocios"', $home);
        self::assertStringContainsString('>Negócios</button>', $home);
        self::assertStringContainsString('Qual é o seu perfil?', $home);
        // O seletor entra logo antes da primeira trilha, depois do título da seção.
        self::assertLessThan(strpos($home, '<h3'), strpos($home, 'data-docs-profiles'));
        self::assertGreaterThan(strpos($home, 'id="trilhas"'), strpos($home, 'data-docs-profiles'));
        // Sem JavaScript, as trilhas continuam todas no HTML, na ordem do Markdown.
        self::assertLessThan(strpos($home, 'id="agencias"'), strpos($home, 'id="negocios"'));
        self::assertLessThan(strpos($home, 'id="devs"'), strpos($home, 'id="agencias"'));
        self::assertSame(1, substr_count($home, '<script>'));
        self::assertStringContainsString('localStorage', $home);

        $guide = $this->page($plan, 'pt-br', 'docs-guides-install');
        self::assertStringContainsString('data-docs-profile-panel="developers" hidden', $guide);
        self::assertStringContainsString('href="@[[pagina#url-raiz]]@docs/guides/deploy/"', $guide);
        self::assertStringNotContainsString('data-docs-profile-anchor="', $guide);
        // A moldura das trilhas é criada pelo script; as classes dela ficam legíveis para o Tailwind.
        self::assertStringContainsString('data-[active=true]:border-[rgb(29,170,198)]/40', $home);

        self::assertStringContainsString('What is your profile?', $this->page($plan, 'en', 'docs'));
    }

    public function testSemPerfisNoFrontmatterNaoHaSeletor(): void
    {
        $this->writeIndex('pt-br', false);
        $this->writeIndex('en', false);
        $plan = (new DocsBuilder(new DocsTree($this->root), $this->root . '/site', $this->config()))->plan();
        self::assertSame([], $plan['errors']);
        self::assertStringNotContainsString('data-docs-profiles', $this->page($plan, 'pt-br', 'docs'));
        self::assertStringNotContainsString('data-docs-profiles', $this->page($plan, 'pt-br', 'docs-guides-install'));
    }

    public function testAncoraInexistenteViraAvisoESeletorComUmPerfilSaiDesligado(): void
    {
        $this->writeIndex('en', false);
        file_put_contents($this->root . '/ai-workspace/pt-br/docs/index.md', "---\ntitle: \"Docs\"\nsection: home\nprofile_business: negocios\nprofile_agencies: nao-existe\n---\n\n# Docs\n\n### Negócios\n\nTexto.\n");
        $plan = (new DocsBuilder(new DocsTree($this->root), $this->root . '/site', $this->config()))->plan();
        self::assertSame([], $plan['errors']);
        self::assertNotEmpty(array_filter($plan['warnings'], static fn (string $w): bool => str_contains($w, 'profile_agencies')));
        self::assertStringNotContainsString('data-docs-profiles', $this->page($plan, 'pt-br', 'docs'));
    }

    public function testSddDesligadaPreservaPaginasEntradasEGrupoDoMenu(): void
    {
        $this->writeIndex('pt-br', false);
        $this->writeIndex('en', false);
        $res = $this->root . '/site/resources/pt-br';
        mkdir($res . '/pages/docs-sdd-README', 0777, true);
        mkdir($res . '/pages/docs-old-page', 0777, true);
        mkdir($res . '/publisher_pages/docs-sdd-README', 0777, true);
        file_put_contents($res . '/pages.json', json_encode([
            ['id' => 'docs-sdd', 'name' => 'MDD', 'path' => 'docs/mdd/'],
            ['id' => 'docs-sdd-README', 'name' => 'README', 'path' => 'docs/mdd/README/', 'publisher_id' => 'docs-sdd'],
            ['id' => 'docs-old-page', 'name' => 'Old', 'path' => 'docs/old/'],
            ['id' => 'home', 'name' => 'Home', 'path' => '/'],
        ]));
        file_put_contents($res . '/publisher-pages.json', json_encode([
            ['page_id' => 'docs-sdd-README', 'publisher_id' => 'docs-sdd', 'fields_values' => []],
        ]));
        $sddHeader = ['id' => 'item_' . substr(md5('h|sdd'), 0, 12), 'type' => 'cabecalho', 'label' => 'MDD', 'children' => []];
        $sddLanding = ['id' => 'item_x', 'type' => 'pagina', 'page_id' => 'docs-sdd', 'label' => 'MDD', 'children' => []];
        file_put_contents($res . '/menus.json', json_encode([
            ['id' => 'docs-sidebar', 'fields_schema' => ['menus' => ['visible_to_all' => [
                ['id' => 'item_guides', 'type' => 'cabecalho', 'label' => 'Guias', 'children' => []],
                $sddLanding,
                $sddHeader,
            ]]]],
        ]));

        foreach ([['sdd' => ['enabled' => false]], []] as $extra) {
            $plan = (new DocsBuilder(new DocsTree($this->root), $this->root . '/site', $this->config($extra)))->plan();
            self::assertSame([], $plan['errors']);

            // Nenhuma pasta da memória MDD é retirada; o órfão comum continua saindo como antes.
            self::assertSame([$res . '/pages/docs-old-page'], $plan['delete']);
            $ids = array_column(json_decode($plan['write'][$res . '/pages.json'], true), 'id');
            self::assertContains('docs-sdd', $ids);
            self::assertContains('docs-sdd-README', $ids);
            self::assertContains('home', $ids);
            self::assertNotContains('docs-old-page', $ids);
            self::assertContains('docs-sdd-README', array_column(json_decode($plan['write'][$res . '/publisher-pages.json'], true), 'page_id'));
            self::assertArrayNotHasKey($res . '/pages/docs-sdd-README/docs-sdd-README.html', $plan['write']);

            $menu = json_decode($plan['write'][$res . '/menus.json'], true)[0]['fields_schema']['menus']['visible_to_all'];
            $topo = array_column($menu, 'id');
            self::assertContains('item_x', $topo);
            self::assertContains($sddHeader['id'], $topo);
            self::assertSame($sddHeader['id'], end($topo));
        }
    }
}

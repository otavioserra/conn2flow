<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** REQ-440: a página servida e o editor no modo consolidado, e o modo legado intacto sem ele. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TailwindConsolidadoRuntimeReq440Test extends TestCase
{
    private const LAYOUT = '@layer theme{:root{--a:1}}@layer base{*{margin:0}}@layer components;@layer utilities{.lay{x:1}}';
    private const PAGINA = '@layer utilities{.pag{x:1}}';
    private const COMPONENTE = '@layer utilities{.comp{x:1}}';
    private const BUNDLE = '@layer theme,base,components,utilities;@layer utilities{.lay,.pag,.comp{x:1}}';

    private string $raiz;

    protected function setUp(): void
    {
        global $_GESTOR;

        $this->raiz = sys_get_temp_dir() . '/c2f-req440-' . bin2hex(random_bytes(6));
        foreach (['contents/tailwindcss', 'resources', 'assets/tailwind-projeto'] as $pasta) mkdir($this->raiz . '/' . $pasta, 0777, true);

        $_GESTOR['ROOT_PATH'] = $this->raiz . '/';
        $_GESTOR['pagina'] = '<head><!-- pagina#css --></head>';
        $_GESTOR['layout#framework_css'] = $_GESTOR['pagina#framework_css'] = 'tailwindcss';
        $_GESTOR['project-css'] = ['<!-- projeto -->'];
        $_GESTOR['css-fim'] = ['<!-- tema -->'];
        $_GESTOR['asset-versions'] = ['system' => 'sistema', 'owners' => ['tailwind-projeto' => 'tok3n']];

        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/html-editor.php';
        self::funcoesDoRoteador();
    }

    protected function tearDown(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->raiz, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->raiz);
    }

    /** `gestor.php` é o ponto de entrada e não pode ser incluído: as funções testadas saem do próprio arquivo. */
    private static function funcoesDoRoteador(): void
    {
        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php'));
        foreach (['gestor_pagina_tailwind_consolidado', 'gestor_pagina_css'] as $nome) {
            self::assertSame(1, preg_match('/^function ' . $nome . '\(\)\{\n.*?^\}$/ms', $fonte, $match), $nome);
            eval($match[0]);
        }
        eval('function modulo_distribuido_layout_minimo(){ return !empty($GLOBALS["_GESTOR"]["distributed-context"]) || !empty($GLOBALS["_GESTOR"]["distributed-frame"]); }');
    }

    /** @param array<int,string> $cobertos */
    private function consolidar(array $cobertos, array $config = ['ativo' => true, 'layouts' => ['layout-site']], array $extra = []): void
    {
        file_put_contents($this->raiz . '/contents/tailwindcss/consolidado.json', json_encode($config));
        file_put_contents($this->raiz . '/assets/tailwind-projeto/consolidado.css', self::BUNDLE);
        file_put_contents($this->raiz . '/resources/.tailwind-consolidado.json', json_encode($extra + [
            'versao' => 1, 'css_hash' => hash('sha256', self::BUNDLE), 'css_bytes' => strlen(self::BUNDLE), 'layouts' => ['layout-site'],
            'cobertos' => (object)array_fill_keys(array_map('gestor_tailwind_consolidado_hash', $cobertos), 1),
        ]));
    }

    /** Monta o <head> na ordem do roteador: componente, layout final e página. */
    private static function head(string $layout = 'layout-site', array $pagina = [], array $componente = [], array $doLayout = []): string
    {
        global $_GESTOR;

        gestor_pagina_recursos_incluir($componente + ['css_precompiled' => self::COMPONENTE, 'css_precompiled_role' => 'resource-precompiled']);
        if ($layout !== '') $_GESTOR['layout#id'] = $layout;
        gestor_pagina_recursos_incluir($doLayout + ['css' => '.autoral-l{}', 'css_precompiled' => self::LAYOUT, 'css_precompiled_role' => 'layout-precompiled']);
        gestor_pagina_recursos_incluir($pagina + ['css' => '.autoral-p{}', 'css_precompiled' => self::PAGINA, 'css_precompiled_role' => 'page-precompiled', 'css_compiled' => '@layer utilities{.delta{x:1}}']);
        gestor_pagina_css();

        return $_GESTOR['pagina'];
    }

    /** Papéis das folhas, na ordem do documento. */
    private static function ordem(string $html): array
    {
        preg_match_all('/data-(?:tailwind-role|c2f-css-role)="([^"]+)"|<!-- (projeto|tema) -->/', $html, $match, PREG_SET_ORDER);

        return array_map(static fn(array $m): string => $m[1] !== '' ? $m[1] : $m[2], $match);
    }

    private const LEGADO = ['projeto', 'layout-precompiled', 'page-precompiled', 'resource-precompiled', 'compiled', 'authored', 'authored', 'tema'];

    /** Saída legada escrita por extenso, com os espaços: é o contrato byte a byte do modo desligado. */
    private static function legadoPorExtenso(): string
    {
        $folha = static fn(string $papel, string $css): string => '<style data-tailwind-role="' . $papel . '">' . "\n\n        " . $css . "\n</style>\n";
        $fila = ['<!-- projeto -->', $folha('layout-precompiled', self::LAYOUT), $folha('page-precompiled', self::PAGINA), $folha('resource-precompiled', self::COMPONENTE)];
        foreach ([['compiled', '@layer utilities{.delta{x:1}}'], ['authored', '.autoral-l{}'], ['authored', '.autoral-p{}']] as [$papel, $css]) {
            array_push($fila, '<style data-c2f-css-role="' . $papel . '">' . "\n", "\n        " . $css . "\n", "</style>\n");
        }
        $fila[] = '<!-- tema -->';

        return '<head>' . implode("\n\t", $fila) . "\n</head>";
    }

    public static function legados(): array
    {
        $ok = ['ativo' => true, 'layouts' => ['layout-site']];

        return [
            'sem ativação' => [null, []],
            'json inválido' => ['{"ativo":true,', []],
            'ativo falso' => [['ativo' => false] + $ok, []],
            'ativo texto' => [['ativo' => 'true'] + $ok, []],
            'ativo número' => [['ativo' => 1] + $ok, []],
            'layouts vazia' => [['ativo' => true, 'layouts' => []], []],
            'layouts texto' => [['ativo' => true, 'layouts' => 'layout-site'], []],
            'layout não listado' => [['ativo' => true, 'layouts' => ['outro']], []],
            'layout fora do bundle' => [$ok, ['manifesto' => ['layouts' => ['outro']]]],
            'manifesto ausente' => [$ok, ['apagar' => 'resources/.tailwind-consolidado.json']],
            'manifesto corrompido' => [$ok, ['gravar' => ['resources/.tailwind-consolidado.json', '{"versao":1']]],
            'manifesto de outra versão' => [$ok, ['manifesto' => ['versao' => 2]]],
            'manifesto sem hash' => [$ok, ['manifesto' => ['css_hash' => '']]],
            'manifesto sem cobertos' => [$ok, ['manifesto' => ['cobertos' => null]]],
            'css ausente' => [$ok, ['apagar' => 'assets/tailwind-projeto/consolidado.css']],
            'manifesto sem o tamanho do css' => [$ok, ['manifesto' => ['css_bytes' => null]]],
            'tamanho em texto' => [$ok, ['manifesto' => ['css_bytes' => (string)strlen(self::BUNDLE)]]],
            'css de outro build' => [$ok, ['gravar' => ['assets/tailwind-projeto/consolidado.css', self::BUNDLE . '.outro{}']]],
            // REQ-440, A1: folha do layout que o bundle não contém devolve a página inteira ao legado.
            'folha do layout não coberta' => [$ok, ['cobertos' => [self::PAGINA, self::COMPONENTE]]],
            'css vazio' => [$ok, ['gravar' => ['assets/tailwind-projeto/consolidado.css', '']]],
        ];
    }

    #[DataProvider('legados')]
    public function testModoLegadoIdenticoByteAByte($config, array $caso): void
    {
        $this->consolidar($caso['cobertos'] ?? [self::LAYOUT, self::PAGINA, self::COMPONENTE], is_array($config) ? $config : [], $caso['manifesto'] ?? []);
        $ativacao = $this->raiz . '/contents/tailwindcss/consolidado.json';
        if ($config === null) unlink($ativacao);
        if (is_string($config)) file_put_contents($ativacao, $config);
        if (isset($caso['apagar'])) unlink($this->raiz . '/' . $caso['apagar']);
        if (isset($caso['gravar'])) file_put_contents($this->raiz . '/' . $caso['gravar'][0], $caso['gravar'][1]);

        self::assertSame(self::legadoPorExtenso(), self::head());
    }

    public static function layoutsDoCore(): array
    {
        return array_map(static fn(string $id): array => [$id], ['layout-administrativo-tailwind', 'layout-administrativo-tailwind-novo', 'layout-distributed-embed', 'layout-iframes', 'layout-iframe-tailwindcss']);
    }

    #[DataProvider('layoutsDoCore')]
    public function testLayoutDoCoreNuncaUsaOBundle(string $id): void
    {
        $this->consolidar([self::LAYOUT, self::PAGINA, self::COMPONENTE], ['ativo' => true, 'layouts' => [$id, 'layout-site']], ['layouts' => [$id, 'layout-site']]);
        self::assertSame(['layouts' => ['layout-site']], gestor_tailwind_consolidado_config($this->raiz));
        self::assertFalse(gestor_tailwind_consolidado_layout_permitido($id));
        self::assertSame(self::legadoPorExtenso(), self::head($id));
    }

    public static function foraDoAlcance(): array
    {
        return [
            // Em iframe, `layout#id` guarda o layout que a página teria fora dela.
            'iframe' => [['paginaIframe' => true], 'layout-site'],
            'módulo distribuído' => [['distributed-context' => ['modulo' => 'x']], 'layout-site'],
            'moldura distribuída' => [['distributed-frame' => ['tipo' => 'panel']], 'layout-site'],
            'layout montado pelo módulo' => [['layout' => ['html' => 'x']], ''],
            'sem layout' => [[], ''],
        ];
    }

    #[DataProvider('foraDoAlcance')]
    public function testForaDoAlcanceSegueLegado(array $estado, string $layout): void
    {
        global $_GESTOR;

        $this->consolidar([self::LAYOUT, self::PAGINA, self::COMPONENTE]);
        $_GESTOR = $estado + $_GESTOR;
        self::assertSame(self::legadoPorExtenso(), self::head($layout));
    }

    public function testFolhasCobertasSaemEOBundleVemAntesDoDelta(): void
    {
        $this->consolidar([self::LAYOUT, self::PAGINA, self::COMPONENTE]);
        $html = self::head();

        self::assertSame(['projeto', 'project-bundle', 'compiled', 'authored', 'authored', 'tema'], self::ordem($html));
        self::assertStringContainsString('<link rel="stylesheet" type="text/css" media="all" href="/tailwind-projeto/consolidado.css?v=tok3n" data-tailwind-role="project-bundle" />', $html);
        self::assertStringNotContainsString('.lay', $html);
        self::assertStringContainsString('.delta', $html);
        self::assertSame(3, substr_count($html, '</style>'));
    }

    public function testFolhaNaoProvadaContinuaDepoisDoBundle(): void
    {
        $this->consolidar([self::LAYOUT]);
        self::assertSame(['projeto', 'project-bundle', 'page-precompiled', 'resource-precompiled', 'compiled', 'authored', 'authored', 'tema'], self::ordem(self::head()));
    }

    /** A coberta que vinha depois de uma não coberta continua depois dela; só saem as anteriores. */
    public function testDepoisDaPrimeiraNaoCobertaTudoEhEmitido(): void
    {
        $this->consolidar([self::LAYOUT, self::COMPONENTE]);
        self::assertSame(['projeto', 'project-bundle', 'page-precompiled', 'resource-precompiled', 'compiled', 'authored', 'authored', 'tema'], self::ordem(self::head()));
    }

    public function testDeltaCobertoDepoisDeComponenteNaoCobertoContinua(): void
    {
        $this->consolidar([self::LAYOUT, self::PAGINA, '@layer utilities{.delta{x:1}}']);
        self::assertSame(['projeto', 'project-bundle', 'resource-precompiled', 'compiled', 'authored', 'authored', 'tema'], self::ordem(self::head()));
    }

    public function testDeltaAbsorvidoSaiInteiroESoEle(): void
    {
        $absorvido = "@layer utilities{\r\n.velho{x:1}\r\n}\r\n";
        $this->consolidar([self::LAYOUT, self::PAGINA, self::COMPONENTE, str_replace("\r\n", "\n", $absorvido)]);
        $html = self::head('layout-site', [], ['css_compiled' => $absorvido], ['css_compiled' => '@layer utilities{.outro{x:1}}']);

        self::assertStringNotContainsString('.velho', $html);
        self::assertSame(['projeto', 'project-bundle', 'compiled', 'compiled', 'authored', 'authored', 'tema'], self::ordem($html));
        self::assertSame(substr_count($html, '<style'), substr_count($html, '</style>'));
        self::assertLessThan(strpos($html, '.delta'), strpos($html, '.outro'));
    }

    /** Página bundle: a sequência legada é só a folha dela, e o layout já está ali dentro. */
    public function testPaginaBundleCoberta(): void
    {
        global $_GESTOR;

        $_GESTOR['tailwind-page-bundle'] = true;
        $this->consolidar([self::LAYOUT, self::PAGINA]);
        self::assertSame(['projeto', 'project-bundle', 'compiled', 'authored', 'authored', 'tema'], self::ordem(self::head()));
    }

    public function testPaginaBundleNaoCobertaContinuaAutossuficiente(): void
    {
        global $_GESTOR;

        $_GESTOR['tailwind-page-bundle'] = true;
        $this->consolidar([self::LAYOUT, self::COMPONENTE]);
        self::assertSame(['projeto', 'project-bundle', 'page-precompiled', 'compiled', 'authored', 'authored', 'tema'], self::ordem(self::head()));
    }

    /** REQ-430: página com o mesmo CSS do layout deixa no lugar da folha dele só a ordem das camadas. */
    public function testMesmoCssNoLayoutENaPagina(): void
    {
        $this->consolidar([self::LAYOUT, self::COMPONENTE]);
        $html = self::head('layout-site', ['css_precompiled' => self::LAYOUT]);
        self::assertSame(['projeto', 'project-bundle', 'compiled', 'authored', 'authored', 'tema'], self::ordem($html));
        self::assertStringNotContainsString('@layer theme', $html);
    }

    public function testMesmoCssNaoCobertoSegueLegado(): void
    {
        $this->consolidar([self::COMPONENTE]);
        $html = self::head('layout-site', ['css_precompiled' => self::LAYOUT]);
        self::assertSame(['projeto', 'layout-precompiled', 'page-precompiled', 'resource-precompiled', 'compiled', 'authored', 'authored', 'tema'], self::ordem($html));
        self::assertStringContainsString('@layer theme,base,components,utilities;', $html);
        self::assertSame(1, substr_count($html, '.lay{'));
    }

    public function testTokenSemDonoVemDoHashDoBundle(): void
    {
        global $_GESTOR;

        unset($_GESTOR['asset-versions']['owners']);
        $this->consolidar([self::LAYOUT]);
        self::assertStringContainsString('consolidado.css?v=' . substr(hash('sha256', self::BUNDLE), 0, 16) . '"', self::head());
    }

    public function testCopiaPublicadaSoValeSeForADoManifesto(): void
    {
        global $_GESTOR;

        $_GESTOR['dist-ativo'] = true;
        $_GESTOR['dist-url'] = '/dist/';
        $_GESTOR['dist-manifest'] = ['tailwind-projeto/consolidado.css' => ['sha1' => sha1(self::BUNDLE), 'v' => 'publicada']];
        $this->consolidar([], extra: ['css_sha1' => sha1(self::BUNDLE)]);
        $manifesto = gestor_tailwind_consolidado_ativo('layout-site');
        self::assertStringContainsString('href="/dist/tailwind-projeto/consolidado.css?v=publicada"', gestor_tailwind_consolidado_tag($manifesto));

        $_GESTOR['dist-manifest']['tailwind-projeto/consolidado.css']['sha1'] = sha1('antiga');
        self::assertStringContainsString('href="/tailwind-projeto/consolidado.css?v=tok3n"', gestor_tailwind_consolidado_tag($manifesto));
    }

    public function testHashIgnoraFimDeLinhaEEspacoNasPontas(): void
    {
        self::assertSame('', gestor_tailwind_consolidado_hash(" \r\n"));
        self::assertSame('', gestor_tailwind_consolidado_hash(null));
        self::assertSame(md5("a\nb"), gestor_tailwind_consolidado_hash("\r\na\r\nb\r\n"));
        self::assertSame(md5("a\nb"), gestor_tailwind_consolidado_hash("a\rb"));
    }

    // ===== Editor

    /** Funções reais do editor dentro de um namespace em que só o acesso ao banco é um dublê. */
    private static function editor(): void
    {
        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/html-editor.php'));
        $codigo = '';
        foreach (['html_editor_css_precompiled_baseline', 'html_editor_layout_css_precompiled', 'html_editor_tailwind_consolidado_variaveis', 'html_editor_ajax_layout_css', 'html_editor_layout_css_autoral'] as $nome) {
            self::assertSame(1, preg_match('/^function ' . $nome . '\(.*?^\}$/ms', $fonte, $match), $nome);
            $codigo .= $match[0] . "\n";
        }
        eval('namespace Req440Editor;
            function banco_campo_existe($c, $t){ return true; }
            function banco_escape_field($v){ return $v; }
            function banco_select($p){ return ["css_precompiled" => $GLOBALS["req440_layout"], "css" => ".autoral{}"]; }
            ' . $codigo);
        $GLOBALS['req440_layout'] = self::LAYOUT;
    }

    public function testBaselineDoEditorEhOBundleEAsFolhasNaoCobertas(): void
    {
        self::editor();
        $base = ['css_precompiled' => self::PAGINA, 'layout_id' => 'layout-site', 'alvo' => 'paginas'];
        self::assertSame(self::LAYOUT . "\n" . self::PAGINA, \Req440Editor\html_editor_css_precompiled_baseline($base));
        self::assertSame([], \Req440Editor\html_editor_tailwind_consolidado_variaveis('layout-site', self::PAGINA));

        unset($GLOBALS['_GESTOR']['tailwind-consolidado']);
        $this->consolidar([self::LAYOUT, self::PAGINA]);
        self::assertSame(self::BUNDLE, \Req440Editor\html_editor_css_precompiled_baseline($base));
        self::assertSame(self::LAYOUT . "\n" . self::PAGINA, \Req440Editor\html_editor_css_precompiled_baseline(['layout_id' => 'outro'] + $base));
        self::assertSame(['cssPrecompiledConsolidado' => true, 'cssPrecompiledRecursoCoberto' => true], \Req440Editor\html_editor_tailwind_consolidado_variaveis('layout-site', self::PAGINA));
        self::assertSame(self::BUNDLE, \Req440Editor\html_editor_css_precompiled_baseline(['alvo' => 'layouts', 'css_precompiled' => self::LAYOUT] + $base));

        unset($GLOBALS['_GESTOR']['tailwind-consolidado']);
        $this->consolidar([self::LAYOUT]);
        self::assertSame(self::BUNDLE . "\n" . self::PAGINA, \Req440Editor\html_editor_css_precompiled_baseline($base));

        // Folha do layout fora do bundle: a página é servida no legado, e os editores também.
        unset($GLOBALS['_GESTOR']['tailwind-consolidado']);
        $this->consolidar([self::PAGINA]);
        self::assertSame(self::LAYOUT . "\n" . self::PAGINA, \Req440Editor\html_editor_css_precompiled_baseline($base));
        self::assertSame(self::LAYOUT, \Req440Editor\html_editor_css_precompiled_baseline(['alvo' => 'layouts', 'css_precompiled' => self::LAYOUT] + $base));
        self::assertFalse(\Req440Editor\html_editor_tailwind_consolidado_variaveis('layout-site', self::PAGINA)['cssPrecompiledConsolidado']);
    }

    public function testTrocaDeLayoutNoEditor(): void
    {
        global $_GESTOR;

        self::editor();
        $this->consolidar([self::LAYOUT]);
        $_REQUEST['params']['layout_id'] = 'layout-site';
        \Req440Editor\html_editor_ajax_layout_css();
        self::assertSame(['layout_id' => 'layout-site', 'precompiled' => self::BUNDLE, 'autoral' => '.autoral{}', 'consolidado' => true], $_GESTOR['ajax-json']['data']);

        unset($_GESTOR['tailwind-consolidado']);
        $this->consolidar([]);
        \Req440Editor\html_editor_ajax_layout_css();
        self::assertSame(['layout_id' => 'layout-site', 'precompiled' => self::LAYOUT, 'autoral' => '.autoral{}'], $_GESTOR['ajax-json']['data']);

        $_REQUEST['params']['layout_id'] = 'outro';
        \Req440Editor\html_editor_ajax_layout_css();
        self::assertSame(['layout_id' => 'outro', 'precompiled' => self::LAYOUT, 'autoral' => '.autoral{}'], $_GESTOR['ajax-json']['data']);
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('SDD_NO_AUTORUN')) define('SDD_NO_AUTORUN', true);
require_once dirname(__DIR__, 3) . '/gestor/controladores/agents/arquitetura/tailwind-consolidado.php';

/**
 * REQ-440 / BL-085 — bundle Tailwind consolidado do projeto: compilação, artefatos e auditoria.
 *
 * Usa o Tailwind real num projeto mínimo em pasta temporária. O disco passa pelo `resources:sync` e o
 * banco (SQLite) pelo `css:rebuild` e pelo `css:audit`, cada um no seu processo.
 */
final class TailwindConsolidadoBuildReq440Test extends TestCase
{
    private const CSS = '/assets/tailwind-projeto/consolidado.css';
    private const MANIFESTO = '/resources/.tailwind-consolidado.json';
    private const RECURSOS = '/resources/.tailwind-consolidado-recursos.json';
    private const CONFIG = '/contents/tailwindcss/consolidado.json';

    private static string $raiz = '';
    private static string $modelo = '';
    private static string $nodeModules = '';
    private string $projeto = '';
    /** @var list<string> bancos SQLite do teste: no Windows só saem depois que a conexão fecha. */
    private array $bancos = [];

    public static function setUpBeforeClass(): void
    {
        self::$raiz = str_replace('\\', '/', dirname(__DIR__, 3));
        self::$nodeModules = str_replace('\\', '/', (string)realpath(self::$raiz . '/node_modules'));
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$modelo !== '') self::apagar(self::$modelo);
        self::$modelo = '';
    }

    protected function setUp(): void
    {
        unset($GLOBALS['_GESTOR']['tailwind-consolidado']);
    }

    protected function tearDown(): void
    {
        if ($this->projeto !== '') self::apagar($this->projeto);
        $this->projeto = '';
        foreach ($this->bancos as $arquivo) @unlink($arquivo);
        $this->bancos = [];
        unset($GLOBALS['_GESTOR']['tailwind-consolidado']);
    }

    // ========================= Cobertura (funções puras) =========================

    public function testClassesDaFolhaLeemEscapeHexadecimalESemConfundirNumeroOuArquivo(): void
    {
        $css = '/*! v4.3.3 */@layer utilities{.lg\:flex{margin:.5rem}.\32 xl\:p-4{padding:1px}.w-1\/2,.p-2\.5{background:url(a.svg)}.w-\[10px\]{width:10px}}';
        self::assertEqualsCanonicalizing(
            ['lg:flex', '2xl:p-4', 'w-1/2', 'p-2.5', 'w-[10px]'],
            array_map('strval', array_keys(tailwind_consolidado_classes($css)))
        );
    }

    public function testClasseSoComoCondicaoNaoEDefinida(): void
    {
        $css = '.dark .dark\:x{color:red}.group:hover .y>p{color:red}:where(.space-y-4>:not(:last-child)){margin:1px}'
            . '.z:where(.escuro,.escuro *){color:red}.pai{&:hover{@media (hover:hover){color:red}}.filho &{color:red}}[data-x=".falsa"] a{color:red}';
        self::assertEqualsCanonicalizing(['dark:x', 'y', 'space-y-4', 'z', 'pai'], array_keys(tailwind_consolidado_classes($css)));
        self::assertSame(['[&_.x]:m-1'], array_keys(tailwind_consolidado_classes('.\[\&_\.x\]\:m-1 .x{margin:1px}')));
        self::assertArrayHasKey('dark', tailwind_consolidado_classes($css, true), 'para o CSS autoral, citar basta');
    }

    /** Mesma folha em formatos diferentes: aninhamento, agrupamento, comentário e reserva de `var()` não são diferença. */
    public function testFormaDeEscreverNaoEDiferenca(): void
    {
        $bundle = tailwind_consolidado_indice('@layer theme{:root,:host{--spacing:.25rem;--f:"A", serif;--g:var(--f)}}@layer utilities{.a,.b{color:red}.p-4{padding:calc(var(--spacing) * 4)}'
            . '.f{font-family:var(--g)}@media (hover:hover){.h\:c:hover{color:blue}}.u{background:url(data:x;y{z})}}');
        foreach ([
            '@layer utilities{.a{color:red}/* x;} */.b{color:red}}',
            '@layer utilities { .p-4 { padding: calc(var(--spacing,.25rem) * 4); } }',
            '@layer utilities{.f{font-family:var(--g,var(--f,"A", serif))}}',
            '@layer utilities{.h\:c{&:hover{@media (hover:hover){color:blue}}}}',
            '@layer utilities{.u{background:url(data:x;y{z})}}',
        ] as $folha) self::assertSame([], tailwind_consolidado_faltantes($folha, $bundle), $folha);
        self::assertSame(['p-4 (regra diferente)'], tailwind_consolidado_faltantes('@layer utilities{.p-4{padding:calc(var(--spacing,.5rem) * 4)}}', $bundle), 'outro tema');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('regrasDivergentes')]
    public function testMesmoNomeComRegraDiferenteNaoECoberto(string $folha, string $bundle, string $motivo): void
    {
        self::assertSame([$motivo], tailwind_consolidado_faltantes($folha, tailwind_consolidado_indice($bundle)));
        self::assertSame([], tailwind_consolidado_faltantes($bundle, tailwind_consolidado_indice($bundle)));
    }

    /** O `oklab()` calculado no Windows e no Linux difere no último algarismo; cor diferente continua diferente. */
    public function testArredondamentoDeCorEntreMaquinasNaoEDiferenca(): void
    {
        $bundle = tailwind_consolidado_indice('.a{color:oklab(68.1568% -.0939024 -.0678091/.2);margin:.0939024px}');
        self::assertSame([], tailwind_consolidado_faltantes('.a{color:oklab(68.1568% -.0939022 -.0678092/.2);margin:.0939024px}', $bundle));
        foreach (['oklab(68.1568% -.0940 -.0678091/.2);margin:.0939024px', 'oklab(68.1568% -.0939024 -.0678091/.3);margin:.0939024px', 'oklab(68.1568% -.0939024 -.0678091/.2);margin:.0939022px'] as $outra) {
            self::assertSame(['a (regra diferente)'], tailwind_consolidado_faltantes('.a{color:' . $outra . '}', $bundle), $outra);
        }
    }

    public static function regrasDivergentes(): array
    {
        $u = static fn(string $css): string => '@layer utilities{' . $css . '}';
        return [
            'breakpoint redefinido' => [$u('@media (min-width:64rem){.lg\:block{display:block}}'), $u('@media (min-width:90rem){.lg\:block{display:block}}'), 'lg:block (regra diferente)'],
            'variante redefinida' => [$u('@media (prefers-color-scheme:dark){.dark\:x{color:red}}'), $u('.dark\:x:where(.dark,.dark *){color:red}'), 'dark:x (regra diferente)'],
            'valor' => [$u('.a{color:red}'), $u('.a{color:blue}'), 'a (regra diferente)'],
            'regra a mais no bundle' => [$u('.a{color:red}'), $u('.a{color:red}.a:hover{color:blue}'), 'a (regra diferente)'],
            'só ancestral no bundle' => [$u('.dark{color:red}'), $u('.dark .b{color:red}'), 'dark'],
            'keyframe homônimo' => ['.a{animation:f 1s}@keyframes f{to{opacity:0}}', '.a{animation:f 1s}@keyframes f{to{opacity:1}}', '@keyframes f (valor diferente)'],
            'keyframe ausente' => ['.a{animation:f 1s}@keyframes f{to{opacity:0}}', '.a{animation:f 1s}', '@keyframes f (ausente)'],
            'property' => ['@property --tw-x{syntax:"*";inherits:false}', '@property --tw-x{syntax:"*";inherits:true}', '@property --tw-x (valor diferente)'],
            'variável de tema' => [':root{--c:red}.a{color:var(--c)}', ':root{--c:blue}.a{color:var(--c)}', '--c (valor diferente)'],
            'elemento' => ['@layer base{a{color:red}}', '@layer base{a{color:blue}}', 'a (regra sem classe)'],
            'fonte' => ['@font-face{font-family:x;src:url(a.woff)}', '.a{color:red}', '@font-face{font-family:x;src:url(a.woff)} (regra sem classe)'],
        ];
    }

    /** Variável que se cita não tem valor: a reserva fica, e a comparação termina. */
    public function testVariavelEmCicloMantemAReserva(): void
    {
        foreach ([':root{--c:var(--c,red)}', ':root{--c:var(--d,red);--d:var(--c,red)}'] as $tema) {
            $bundle = tailwind_consolidado_indice($tema . '.a{color:var(--c)}');
            self::assertSame(['a (regra diferente)'], tailwind_consolidado_faltantes('.a{color:var(--c,red)}', $bundle), $tema);
            self::assertSame(['a (valor diferente)'], tailwind_consolidado_faltantes('.a{color:var(--c,red)}', $bundle, true), $tema);
        }
    }

    /** O mesmo CSS escrito pelo Tailwind do navegador (texto do CSSOM) e pelo minificador: nada falta. */
    public function testDeltaDoNavegadorNaFormaDoCssomECoberto(): void
    {
        $bundle = tailwind_consolidado_indice('@layer theme{:root,:host{--spacing:.25rem;--color-m:#1daac6;--color-n:red;--dur:.15s;--sombra:0 1px 2px #00000026;--f:-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", "Noto Sans", Arial, sans-serif;--h:#369}}'
            . '@layer base{:before{border:0 solid}[hidden]:where(:not([hidden=until-found])){display:none!important}}'
            . '@layer utilities{.p-13{padding:calc(var(--spacing) * 13)}.w-1\/2{width:50%}:where(.space-y-4>:not(:last-child)){margin:var(--spacing)}@media (min-width:64rem){.lg\:p-4{padding:calc(var(--spacing) * 4)}}'
            . '@media not all and (min-width:40rem){.max-sm\:x{color:var(--color-m)}}@container not (min-width:32rem){.\@max-lg\:x{color:red}}@media (min-width:48rem) and (max-width:60rem){.faixa{color:red}}'
            . '.has-\[\:checked\]\:x:has(:checked){color:red}.data-\[x\=a_b\]\:x[data-x=a\ b]{color:red}.odd\:x:nth-child(odd){color:red}.pai:is(:where(.group).is-on *){color:var(--c2fc-tx)}'
            . '@supports ((-webkit-backdrop-filter:var(--tw)) or (backdrop-filter:var(--tw))){.sup{color:red}}}'
            . '@property --tw-x{syntax:"*";inherits:false;initial-value:0}@keyframes s{0%{opacity:0}75%,to{opacity:.5;transform:none}}');
        foreach ([
            "@layer theme { :root, :host { --spacing: 0.25rem; --color-m: rgb(29 170 198); --color-n: #ff0000; --dur: 150ms; --sombra: 0 1px 2px rgb(0 0 0 / 0.15); --f: ui-sans-serif, system-ui, sans-serif; --h: hsl(210 50% 40%); } }",
            '@layer base { ::before { border: 0px solid; } [hidden]:where(:not([hidden="until-found"])) { display: none !important; } }',
            '@layer utilities { .p-13 { padding: calc(var(--spacing) * 13); } .w-1\/2 { width: calc(50%); } .space-y-4 { :where(& > :not(:last-child)) { margin: calc(var(--spacing) * 1); } } }',
            '@layer utilities { :where(.p-13) { &.lg\:p-4 { @media (width >= 64rem) { padding: calc(var(--spacing) * 4); } } } }',
            '@layer utilities { .max-sm\:x { @media (width < 40rem) { color: var(--color-m); } } .\@max-lg\:x { @container (width < 32rem) { color: red; } } .faixa { @media (width <= 60rem) { @media (width >= 48rem) { color: red; } } } }',
            '@layer utilities { .has-\[\:checked\]\:x { &:has(:is(:checked)) { color: red; } } .data-\[x\=a_b\]\:x { &[data-x="a b"] { color: red; } } .odd\:x { &:nth-child(2n+1) { color: red; } } .pai { &:is(:where(.group):is(.is-on) *) { color: var(--c2fc-tx); } } }',
            '@layer utilities { .sup { @supports (backdrop-filter: var(--tw)) { color: red; } } }',
            '@property --tw-x { syntax: "*"; inherits: false; initial-value: 0; } @keyframes s { 0% { opacity: 0; } 75%, 100% { transform: none; opacity: 0.5; } }',
        ] as $delta) self::assertSame([], tailwind_consolidado_faltantes($delta, $bundle, true), $delta);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deltasDivergentes')]
    public function testDeltaComContextoOuValorDiferenteNaoECoberto(string $delta, string $bundle, string $motivo): void
    {
        self::assertSame([$motivo], tailwind_consolidado_faltantes($delta, tailwind_consolidado_indice($bundle), true));
        self::assertSame([], tailwind_consolidado_faltantes($bundle, tailwind_consolidado_indice($bundle), true));
    }

    public static function deltasDivergentes(): array
    {
        $u = static fn(string $css): string => '@layer utilities{' . $css . '}';
        return [
            'classe ausente' => [$u('.a{color:red}'), $u('.b{color:red}'), 'a'],
            'regra sem classe' => ['@layer base{h1{font-size:99px}}' . $u('.a{x:1}'), $u('.a{x:1}'), 'h1 (regra sem classe)'],
            'valor de regra sem classe' => ['@layer base{h1{font-size:99px}}', '@layer base{h1{font-size:98px}}', 'h1 (valor diferente)'],
            'breakpoint' => [$u('.a { @media (width >= 64rem) { display: block; } }'), $u('@media (min-width:90rem){.a{display:block}}'), 'a (regra diferente)'],
            'container' => [$u('.a { @container (width >= 28rem) { display: block; } }'), $u('@container (min-width:30rem){.a{display:block}}'), 'a (regra diferente)'],
            'supports' => [$u('.a { @supports (display: grid) { display: block; } }'), $u('.a{display:block}'), 'a (regra diferente)'],
            'negação de duas condições' => [$u('@media (width<40rem) and (hover:hover){.a{x:1}}'), $u('@media not all and (min-width:40rem) and (hover:hover){.a{x:1}}'), 'a (regra diferente)'],
            'variante dark' => [$u('.a { @media (prefers-color-scheme: dark) { color: red; } }'), $u('.a:where(.dark,.dark *){color:red}'), 'a (regra diferente)'],
            'camada' => ['.a{display:none}', $u('.a{display:none}'), 'a (regra diferente)'],
            'keyframes' => ['@keyframes k { 100% { x: 9; } }', '@keyframes k{to{x:1}}', '@keyframes k (valor diferente)'],
            'property' => ['@property --tw-x { syntax: "*"; inherits: false; initial-value: 1; }', '@property --tw-x{syntax:"*";inherits:false;initial-value:0}', '@property --tw-x (valor diferente)'],
            'tema' => [':root { --color-m: red; }', ':root{--color-m:blue}', '--color-m (valor diferente)'],
            'tema inline' => [$u('.bg-m { background-color: #0f766e; }'), $u('.bg-m{background-color:#0f766f}'), 'bg-m (valor diferente)'],
            'variável de fora só no delta' => [$u('.a{color:var(--sumida)}'), $u('.a{color:var(--outra)}'), '--sumida (ausente)'],
        ];
    }

    public function testLeituraDeFolhaGrandeELinear(): void
    {
        $css = str_repeat('.a\[' . str_repeat('x', 200) . '\]:where(.b, .c *){color:var(--x,var(--y,1px))}', 4000) . str_repeat('(', 200000);
        $inicio = microtime(true);
        tailwind_consolidado_indice($css);
        self::assertLessThan(5.0, microtime(true) - $inicio);
    }

    public function testCoberturaEstritaPorFolha(): void
    {
        $dir = $this->pasta();
        file_put_contents($dir . '/input.css', '@import "tailwindcss";');
        $GLOBALS['GESTOR_DIR'] = $dir . '/';
        $bundle = '@layer theme{:root{--c:red}}@layer utilities{.p-4{padding:1rem}.flex{display:flex}}';
        $recurso = static fn(string $tabela, string $id, string $pre, string $delta = ''): array => [
            'tabela' => $tabela, 'id' => $id, 'language' => 'pt-br', 'modulo' => '', 'html' => '<p class="p-4">', 'css' => '',
            'folhas' => ['css_precompiled' => $pre, 'css_compiled' => $delta], 'fontes' => [], 'safelist' => [],
        ];
        $folha = '@layer utilities{.p-4{padding:1rem}}';
        $semUso = '@layer utilities{.p-4{padding:1rem}.sem-uso{color:red}}';
        $delta = '@layer utilities { .p-4 { padding-block: 1rem; } }';
        $deltaVar = '@layer utilities{.flex{color:var(--sumida)}}';
        $deltaKeyframe = '@layer utilities{.flex{animation:g 1s}}@keyframes g{to{opacity:0}}';
        $m = tailwind_consolidado_manifesto_montar($bundle, '4.0.0', [
            'layouts|pt-br|l1' => $recurso('layouts', 'l1', $folha),
            'layouts|pt-br|l2' => $recurso('layouts', 'l2', $semUso),
            'paginas|pt-br|a' => $recurso('paginas', 'a', $folha, $delta),
            'paginas|pt-br|b' => $recurso('paginas', 'b', '', $deltaVar),
            'paginas|pt-br|c' => $recurso('paginas', 'c', '', $deltaKeyframe),
            'paginas|pt-br|d' => $recurso('paginas', 'd', $delta, $delta),
        ], ['l1', 'l2'], $dir . '/input.css');

        $coberto = static fn(string $css): bool => isset($m['cobertos'][gestor_tailwind_consolidado_hash($css)]);
        self::assertTrue($coberto($folha));
        self::assertFalse($coberto($semUso), 'classe sem uso conhecido conta: o HTML e as fontes não provam que ela morreu');
        self::assertSame(['sem-uso'], $m['recursos']['layouts|pt-br|l2']['faltantes']);
        self::assertSame(['layouts|pt-br|l2'], $m['layouts_legados']);
        self::assertSame(['p-4 (regra diferente)'], $m['recursos']['paginas|pt-br|d']['faltantes']);
        self::assertFalse($coberto($delta), 'o mesmo CSS nas duas colunas segue o critério da folha');
        self::assertTrue($m['recursos']['paginas|pt-br|a']['coberto'], 'delta: a conta da utility pode estar escrita de outro jeito');
        self::assertSame(['--sumida (ausente)'], $m['recursos']['paginas|pt-br|b']['faltantes']);
        self::assertSame(['@keyframes g (ausente)'], $m['recursos']['paginas|pt-br|c']['faltantes']);
        self::assertSame(strlen($bundle), $m['css_bytes']);
    }

    /** A vez na fila cobre até a versão de cache; e a fila funciona sem a CLI que declara `cliProgress`. */
    public function testUmaTravaDaCompilacaoAoToken(): void
    {
        $dir = $this->projetoCompilado();
        $trava = $dir . '/fila.lock';
        file_put_contents($dir . '/t.php', '<?php define("SDD_NO_AUTORUN", true); require $argv[1]; $d = $argv[2]; $GLOBALS["GESTOR_DIR"] = $d . "/"; $GLOBALS["SYSTEM_PATH"] = $argv[3] . "/";'
            . '$livre = null; $r = ["tabela" => "paginas", "id" => "x", "html" => "<p class=flex>", "css" => "", "folhas" => [], "fontes" => [], "safelist" => []];'
            . '$b = tailwind_consolidado_gerar($d, ["x" => $r], [], $d . "/contents/tailwindcss/input.css", false, function () use (&$livre) { $h = fopen(getenv("TAILWIND_QUEUE_FILE"), "c+"); $livre = flock($h, LOCK_EX | LOCK_NB); });'
            . '$h = fopen(getenv("TAILWIND_QUEUE_FILE"), "c+"); echo json_encode([$livre, flock($h, LOCK_EX | LOCK_NB), strlen($b["css"]) === json_decode(file_get_contents($d . "/resources/.tailwind-consolidado.json"), true)["css_bytes"]]);'
            . 'putenv("TAILWIND_QUEUE_FILE=" . $d . "/nao/existe.lock"); echo json_encode(tailwind_recursos_fila_entrar());');
        [$codigo, $saida] = $this->php([$dir . '/t.php', self::$raiz . '/gestor/controladores/agents/arquitetura/tailwind-consolidado.php', $dir, self::$raiz], ['TAILWIND_QUEUE_FILE' => $trava]);
        self::assertSame([0, '[false,true,true]null'], [$codigo, trim($saida)]);
    }

    public function testVersaoDeCacheDoBundlePreservaAsOutrasCamadas(): void
    {
        $dir = $this->pasta();
        mkdir($dir . '/assets/tailwind-projeto', 0777, true);
        file_put_contents($dir . self::CSS, '.a{color:red}');
        file_put_contents($dir . '/assets/asset-versions.json', json_encode(instalacao_assets_mesclar(
            instalacao_assets_mesclar(null, ['owners' => ['interface' => 'core1']], 'core'),
            ['owners' => ['interface' => 'core1', 'loja' => 'proj1', 'tailwind-projeto' => 'velho']], 'projeto'
        )));
        $antes = json_decode((string)file_get_contents($dir . '/assets/asset-versions.json'), true);
        $token = asset_versions_owner_update($dir, 'tailwind-projeto');
        $depois = json_decode((string)file_get_contents($dir . '/assets/asset-versions.json'), true);

        self::assertSame($token, $depois['owners']['tailwind-projeto']);
        self::assertSame(asset_version_token(['tailwind-projeto/consolidado.css' => hash('sha256', '.a{color:red}')]), $token, 'mesma regra do gerador completo');
        self::assertSame($antes['layers']['core'], $depois['layers']['core']);
        self::assertSame('proj1', $depois['owners']['loja']);
        self::assertSame('core1', $depois['owners']['interface']);
        self::assertNotSame($antes['system'], $depois['system']);
    }

    public function testArtefatosSaoDeSistemaENaoViramChoque(): void
    {
        self::assertTrue(instalacao_artefato_sistema('assets/tailwind-projeto/consolidado.css'));
        self::assertTrue(instalacao_artefato_sistema('resources/.tailwind-consolidado.json'));
        self::assertTrue(instalacao_artefato_sistema('resources/.tailwind-consolidado-recursos.json'));
    }

    public function testManifestoDoPacoteEntregaOBundleMasNaoOsDemaisRecursos(): void
    {
        $dir = $this->pasta();
        foreach (['resources/pt-br', 'assets/tailwind-projeto', 'contents/tailwindcss'] as $pasta) mkdir($dir . '/' . $pasta, 0777, true);
        foreach (['resources/pt-br/pages.json', 'resources/.tailwind-consolidado.json', 'resources/.tailwind-consolidado-recursos.json', 'assets/tailwind-projeto/consolidado.css'] as $arquivo) file_put_contents($dir . '/' . $arquivo, 'x');
        [$codigo, $saida] = $this->php([self::$raiz . '/ai-workspace/en/scripts/projects/project-file-manifest.php', $dir, 'v1']);
        self::assertSame(0, $codigo, $saida);
        $lista = json_decode($saida, true);
        self::assertSame(['assets/tailwind-projeto/consolidado.css', 'resources/.tailwind-consolidado-recursos.json', 'resources/.tailwind-consolidado.json'], array_keys($lista['arquivos']));
        self::assertSame(['resources/pt-br/pages.json'], array_keys($lista['recursos_proprios']));
    }

    /** Roda os scripts de verdade numa raiz fictícia, com `curl` e a atualização de recursos trocados por dublês. */
    public function testOsDoisTransportesLevamAtivacaoBundleEManifesto(): void
    {
        $bash = PHP_OS_FAMILY === 'Windows' ? 'C:/Program Files/Git/bin/bash.exe' : '/bin/bash';
        if (!is_file($bash)) self::markTestSkipped('bash ausente.');
        [$codigo] = self::comando([$bash, '-c', 'command -v 7z && command -v jq && command -v git && command -v rsync']);
        if ($codigo !== 0) self::markTestSkipped('7z, jq, git ou rsync ausente.');

        $raiz = $this->pasta();
        $projeto = $raiz . '/projeto';
        $destino = $raiz . '/destino';
        foreach (['ai-workspace/en/scripts/projects', 'ai-workspace/en/scripts/lib', 'gestor/bibliotecas', 'gestor/controladores/agents/arquitetura'] as $pasta) self::copiar(self::$raiz . '/' . $pasta, $raiz . '/' . $pasta);
        self::escrever($raiz . '/ai-workspace/en/scripts/projects/update-resource-data.sh', "#!/bin/bash\nexit 0\n");
        self::escrever($raiz . '/dubles/curl', "#!/bin/bash\nfor a in \"\$@\"; do f=\"\${a##*=@}\"; f=\"\${f%%;*}\"; [[ \"\$a\" == *=@* ]] && cp \"\$f\" \"\$PACOTE\"; done\nprintf '{\"status\":\"success\"}\\n200'\n");
        self::escrever($raiz . '/dev-environment/data/environment.json', (string)json_encode(['devProjects' => ['p' => [
            'path' => $projeto, 'path_tests' => $destino, 'url' => 'https://exemplo.invalid/', 'gitDeploy' => true, 'api' => ['access_token' => 'c2f_pat_teste'],
        ]], 'devEnvironment' => ['projectTarget' => 'p']], JSON_UNESCAPED_SLASHES));
        $esperados = [];
        foreach ([self::CONFIG => '{"ativo":true,"layouts":["l"]}', self::CSS => '.a{color:red}', self::MANIFESTO => '{"versao":1}', self::RECURSOS => '{"r":1}'] as $arquivo => $texto) {
            self::escrever($projeto . $arquivo, $texto);
            $esperados[ltrim($arquivo, '/')] = $texto;
        }
        self::escrever($projeto . '/modulos/m.txt', 'x');
        self::escrever($projeto . '/resources/pt-br/x.html', 'x');
        // Nada mudou no repositório e contents/ fora: é a saída antecipada do gitDeploy.
        self::escrever($raiz . '/projeto/.gitignore', "*\n");
        foreach ([['init', '-q'], ['-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '--allow-empty', '-m', 'x']] as $git) self::comando(array_merge(['git', '-C', $projeto], $git));

        $executar = static fn(string $script): array => self::comando([$bash, '-c', 'export PATH="$(cygpath -u "$1" 2>/dev/null || echo "$1")/dubles:$PATH" PACOTE="$1/pacote.zip"; chmod +x "$1"/dubles/curl "$1"/ai-workspace/en/scripts/projects/*.sh; bash "$1/ai-workspace/en/scripts/projects/$2" --project p --contents Nao', '_', $raiz, $script]);
        [$codigo, $saida] = $executar('deploy-project-v2.sh');
        self::assertSame(0, $codigo, $saida);
        self::assertFileExists($raiz . '/pacote.zip', $saida);
        self::comando(['7z', 'x', '-y', '-o' . $raiz . '/aberto', $raiz . '/pacote.zip']);
        foreach ($esperados as $arquivo => $texto) self::assertStringEqualsFile($raiz . '/aberto/' . $arquivo, $texto, $saida);
        self::assertFileDoesNotExist($raiz . '/aberto/resources/pt-br/x.html');

        // Sincronização: o CSS do destino, mais novo e de outro build, não pode sobreviver ao manifesto que chega.
        self::escrever($destino . self::CSS, '.velho{color:red}');
        touch($destino . self::CSS, time() + 3600);
        [$codigo, $saida] = $executar('synchronize-project.sh');
        self::assertSame(0, $codigo, $saida);
        foreach ($esperados as $arquivo => $texto) self::assertStringEqualsFile($destino . '/' . $arquivo, $texto, $saida);
    }

    /** @return array{0:int,1:string} */
    private static function comando(array $args): array
    {
        $processo = proc_open($args, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $canos);
        $saida = (string)stream_get_contents($canos[1]);
        fclose($canos[1]);
        return [proc_close($processo), $saida];
    }

    // ========================= Compilação real: disco =========================

    public function testBundleDoDiscoAcabaComOConflitoDeOrdemEntreFolhas(): void
    {
        $dir = $this->projetoCompilado();
        $layout = (string)file_get_contents($dir . '/resources/pt-br/layouts/layout-site/layout-site.precompiled.css');
        $pagina = (string)file_get_contents($dir . '/resources/pt-br/pages/home/home.precompiled.css');
        $componente = (string)file_get_contents($dir . '/resources/pt-br/components/cartao/cartao.precompiled.css');
        $legado = $layout . "\n" . $pagina . "\n" . $componente;
        self::assertGreaterThan(strrpos($legado, '.lg\:flex{'), strrpos($legado, '.hidden{'), 'no legado, .hidden do componente vence lg:flex do layout');

        $bundle = (string)file_get_contents($dir . self::CSS);
        self::assertSame(1, substr_count($bundle, '.hidden{'));
        self::assertLessThan(strpos($bundle, '.lg\:flex{'), strpos($bundle, '.hidden{'), 'no bundle, .hidden vem antes da variante');
        preg_match_all('~@layer ([a-z]+)[{;]~', $bundle, $camadas);
        self::assertSame(['properties', 'theme', 'base', 'components', 'utilities'], array_values(array_unique($camadas[1])), 'ordem das camadas igual à dos layouts atuais');

        $m = $this->manifesto($dir);
        self::assertSame(['layout-site'], $m['layouts'], 'layout do painel recusado');
        self::assertSame(
            ['versao', 'css_hash', 'css_sha1', 'css_bytes', 'tailwind', 'fingerprint', 'layouts', 'cobertos'],
            array_keys(json_decode((string)file_get_contents($dir . self::MANIFESTO), true)), 'o runtime só decodifica o que usa'
        );
        self::assertSame($m['css_hash'], json_decode((string)file_get_contents($dir . self::RECURSOS), true)['css_hash']);
        self::assertSame(hash('sha256', $bundle), $m['css_hash']);
        self::assertSame(sha1($bundle), $m['css_sha1']);
        self::assertSame(filesize($dir . self::CSS), $m['css_bytes']);
        self::assertTrue($m['recursos']['paginas|pt-br|home']['coberto']);
        foreach ([$layout, $pagina, $componente] as $folha) self::assertArrayHasKey(gestor_tailwind_consolidado_hash($folha), $m['cobertos']);
        self::assertArrayNotHasKey('paginas|pt-br|fora', $m['recursos'], 'página de layout fora da lista não entra');
        self::assertContains('gancho-js', $m['sem_regra']);
        self::assertStringNotContainsString($dir, (string)file_get_contents($dir . self::MANIFESTO));

        $tokens = json_decode((string)file_get_contents($dir . '/assets/asset-versions.json'), true);
        self::assertSame(asset_versions_owner_token($dir, 'tailwind-projeto'), $tokens['owners']['tailwind-projeto']);
        self::assertArrayNotHasKey('layers', $tokens, 'na raiz de autoria o arquivo segue no formato de sempre');
    }

    public function testDuasCompilacoesDaoOsMesmosBytesEHtmlNovoMudaOToken(): void
    {
        $dir = $this->projetoCompilado();
        $ler = static fn(): array => array_map(
            static fn(string $a): string => (string)file_get_contents($dir . $a),
            [self::CSS, self::MANIFESTO, '/assets/asset-versions.json', self::RECURSOS]
        );
        $primeira = $ler();
        $this->sincronizar($dir);
        self::assertSame($primeira, $ler());

        file_put_contents($dir . '/resources/pt-br/pages/home/home.html', '<p class="hidden p-4 mt-[37px]">x</p>');
        $this->sincronizar($dir);
        $depois = $ler();
        self::assertStringContainsString('.mt-\[37px\]{', $depois[0]);
        self::assertNotSame(
            json_decode($primeira[2], true)['owners']['tailwind-projeto'],
            json_decode($depois[2], true)['owners']['tailwind-projeto']
        );
        self::assertNotSame(json_decode($primeira[1], true)['fingerprint'], json_decode($depois[1], true)['fingerprint']);
    }

    public function testFalhaDeCompilacaoMantemOsArtefatos(): void
    {
        $dir = $this->projetoCompilado();
        $antes = [file_get_contents($dir . self::CSS), file_get_contents($dir . self::MANIFESTO), file_get_contents($dir . self::RECURSOS), file_get_contents($dir . '/assets/asset-versions.json')];
        file_put_contents($dir . '/contents/tailwindcss/input.css', "@import \"tailwindcss\";\n@import \"./nao-existe.css\";\n");

        [$codigo, $saida] = $this->rebuild($dir);
        self::assertSame(1, $codigo, $saida);
        self::assertStringContainsString('artefatos anteriores mantidos', $saida);
        self::assertSame($antes, [file_get_contents($dir . self::CSS), file_get_contents($dir . self::MANIFESTO), file_get_contents($dir . self::RECURSOS), file_get_contents($dir . '/assets/asset-versions.json')]);
        self::assertSame([], glob($dir . '/.tailwind-build/consolidado/*') ?: [], 'sem sobra de temporário');
    }

    // ========================= Banco: css:rebuild =========================

    /** A segunda compilação cai: o comando avisa, sai com erro e deixa os artefatos da primeira. */
    public function testFalhaNaSegundaPassadaDoRebuildESaidaDeErro(): void
    {
        $dir = $this->projetoCompilado();
        $pdo = $this->banco($dir);
        $pdo->exec("UPDATE layouts SET css_precompiled='@layer utilities{.p-4{padding:9px}}', user_modified=1 WHERE id='layout-site'");
        self::escrever($dir . '/tw.cjs', 'const fs=require("fs"),a=process.argv.slice(2),c=__dirname+"/vezes";'
            . 'if(a.some(x=>x.includes("consolidado"))){fs.appendFileSync(c,"x");if(fs.readFileSync(c,"utf8").length===2){console.error("queda simulada");process.exit(7);}}'
            . 'process.exit(require("child_process").spawnSync(process.execPath,[' . json_encode(self::$nodeModules . '/@tailwindcss/cli/dist/index.mjs') . ',...a],{stdio:"inherit"}).status);');
        [$codigo, $saida] = $this->php(
            [self::$raiz . '/gestor/controladores/agents/arquitetura/css-regenerar.php', '--gestor=' . $dir],
            ['TAILWINDCSS_COMMAND_JSON' => json_encode(['node', $dir . '/tw.cjs'])]
        );
        self::assertSame('xx', file_get_contents($dir . '/vezes'), $saida);
        self::assertSame(1, $codigo, $saida);
        self::assertStringContainsString('segunda passada (artefatos anteriores mantidos', $saida);
        self::assertStringNotContainsString('Fatal error', $saida);
        self::assertMatchesRegularExpression('~\| erros: 1\b~', $saida);
        self::assertSame(hash('sha256', (string)file_get_contents($dir . self::CSS)), $this->manifesto($dir)['css_hash']);
    }

    public function testRebuildUsaOHtmlDoBancoNumaPassadaENaoTocaNasPaginasCobertas(): void
    {
        $dir = $this->projetoCompilado();
        $pdo = $this->banco($dir);
        $pdo->exec("UPDATE paginas SET html='<p class=\"hidden p-[13px]\">x</p>', css_compiled='@layer utilities{.p-\\[13px\\]{padding:13px}}', user_modified=1 WHERE id='home'");
        $pdo->exec("UPDATE paginas SET user_modified=1 WHERE id='fora'");
        $folhaAntes = $pdo->query("SELECT css_precompiled FROM paginas WHERE id='home'")->fetchColumn();

        // --dry-run compila e não grava nada.
        $bytes = file_get_contents($dir . self::CSS);
        [$codigo, $saida] = $this->rebuild($dir, ['--dry-run']);
        self::assertSame(0, $codigo, $saida);
        self::assertStringContainsString('Bundle consolidado:', $saida);
        self::assertSame($bytes, file_get_contents($dir . self::CSS));

        [$codigo, $saida] = $this->rebuild($dir);
        self::assertSame(0, $codigo, $saida);
        self::assertStringContainsString('.p-\[13px\]{', (string)file_get_contents($dir . self::CSS));
        $m = $this->manifesto($dir);
        self::assertArrayHasKey(gestor_tailwind_consolidado_hash('@layer utilities{.p-\[13px\]{padding:13px}}'), $m['cobertos'], 'delta absorvido');
        self::assertSame($folhaAntes, $pdo->query("SELECT css_precompiled FROM paginas WHERE id='home'")->fetchColumn(), 'página coberta não é recompilada');
        self::assertStringContainsString('.m-6{', (string)$pdo->query("SELECT css_precompiled FROM paginas WHERE id='fora'")->fetchColumn(), 'layout fora da lista segue no modo legado');
        self::assertDoesNotMatchRegularExpression('~OK\s+paginas\s+home~', $saida);

        $tokens = json_decode((string)file_get_contents($dir . '/assets/asset-versions.json'), true);
        self::assertSame(asset_versions_owner_token($dir, 'tailwind-projeto'), $tokens['owners']['tailwind-projeto']);

        // Determinismo entre duas execuções a partir do banco.
        $primeira = [file_get_contents($dir . self::CSS), file_get_contents($dir . self::MANIFESTO), file_get_contents($dir . self::RECURSOS), file_get_contents($dir . '/assets/asset-versions.json')];
        $this->rebuild($dir);
        self::assertSame($primeira, [file_get_contents($dir . self::CSS), file_get_contents($dir . self::MANIFESTO), file_get_contents($dir . self::RECURSOS), file_get_contents($dir . '/assets/asset-versions.json')]);
    }

    /**
     * No servidor o disco pode estar mais velho que o banco: a folha do banco tem classe que nenhuma fonte
     * de lá mostra. O bundle recebe a classe pela própria folha, com HTML do banco ou com o do disco.
     */
    public function testClasseQueSoAFolhaTemEntraNoBundle(): void
    {
        $dir = $this->projetoCompilado();
        $pdo = $this->banco($dir);
        $folha = '@layer utilities{.p-4{padding:calc(var(--spacing,.25rem) * 4)}.mt-\[77px\]{margin-top:77px}.\[\&_\.x\]\:m-\[3px\] .x{margin:3px}}';
        $pdo->prepare("UPDATE layouts SET css_precompiled=? WHERE id='layout-site'")->execute([$folha]);
        [$codigo, $saida] = $this->rebuild($dir);
        self::assertSame(0, $codigo, $saida);
        $m = $this->manifesto($dir);
        self::assertStringContainsString('.mt-\[77px\]{margin-top:77px}', (string)file_get_contents($dir . self::CSS));
        self::assertSame([], $m['recursos']['layouts|pt-br|layout-site']['faltantes']);
        self::assertArrayHasKey(gestor_tailwind_consolidado_hash($folha), $m['cobertos']);

        // Folha de layout que o tema do projeto não gera: as páginas dele ficam no legado, e o comando diz.
        $pdo->exec("UPDATE layouts SET css_precompiled='@layer utilities{.p-4{padding:9px}}' WHERE id='layout-site'");
        [, $saida] = $this->rebuild($dir);
        self::assertStringContainsString('AVISO: a folha do layout layouts|pt-br|layout-site não está coberta', $saida);
        $problemas = $this->auditarJson($dir)['tailwind_consolidado']['problemas'];
        self::assertStringContainsString('folha do layout fora do bundle: layouts|pt-br|layout-site', implode("\n", $problemas));
        self::assertStringContainsString('p-4 (regra diferente)', implode("\n", $problemas));

        // Editado no painel, o layout é recompilado e a cobertura é refeita na mesma execução.
        $pdo->exec("UPDATE layouts SET user_modified=1 WHERE id='layout-site'");
        [, $saida] = $this->rebuild($dir);
        self::assertStringNotContainsString('folha do layout', implode("\n", $this->auditarJson($dir)['tailwind_consolidado']['problemas']), $saida);
    }

    public function testDesligadoNaoGeraNadaENaoFalaDoModo(): void
    {
        foreach ([null, '{"ativo":"true","layouts":["layout-site"]}', '{"ativo":true,"layouts":[]}', '{quebrado'] as $config) {
            $dir = $this->projetoCompilado();
            foreach ([self::CSS, self::MANIFESTO, self::RECURSOS, self::CONFIG] as $arquivo) unlink($dir . $arquivo);
            if ($config !== null) file_put_contents($dir . self::CONFIG, $config);
            $pdo = $this->banco($dir);
            $pdo->exec("UPDATE paginas SET user_modified=1 WHERE id='home'");
            $tokens = file_get_contents($dir . '/assets/asset-versions.json');

            [$codigo, $saida] = $this->rebuild($dir);
            self::assertSame(0, $codigo, $saida);
            self::assertStringNotContainsStringIgnoringCase('bundle', $saida);
            self::assertMatchesRegularExpression('~OK\s+paginas\s+home~', $saida, 'a página volta a ser recompilada sozinha');
            [, $auditoria] = $this->auditar($dir);
            self::assertStringNotContainsStringIgnoringCase('consolidado', $auditoria);
            self::assertFileDoesNotExist($dir . self::CSS);
            self::assertSame($tokens, file_get_contents($dir . '/assets/asset-versions.json'));
            self::apagar($dir);
        }
    }

    public function testSemCompiladorAvisaEMantemOBundle(): void
    {
        $dir = $this->projetoCompilado();
        $this->banco($dir);
        $bytes = file_get_contents($dir . self::CSS);
        // Cópia do código sem `node_modules` ao lado e sem comando no PATH.
        $copia = $this->pasta();
        foreach (['gestor/bibliotecas', 'gestor/controladores/agents/arquitetura'] as $pasta) self::copiar(self::$raiz . '/' . $pasta, $copia . '/' . $pasta);
        [$codigo, $saida] = $this->php([$copia . '/gestor/controladores/agents/arquitetura/css-regenerar.php', '--gestor=' . $dir], ['PATH' => PHP_OS_FAMILY === 'Windows' ? (string)getenv('SystemRoot') . '\\System32' : '/usr/bin-inexistente']);
        self::apagar($copia);
        self::assertSame(0, $codigo, $saida);
        self::assertStringContainsString('foram mantidos', $saida);
        self::assertSame($bytes, file_get_contents($dir . self::CSS));
    }

    // ========================= Auditoria =========================

    public function testAuditoriaSaSemFalsoPositivoEComProblemasReaisVisiveis(): void
    {
        $dir = $this->projetoCompilado();
        file_put_contents($dir . self::CONFIG, '{"ativo":true,"layouts":["layout-site"]}');
        $pdo = $this->banco($dir);
        [$codigo, $saida] = $this->rebuild($dir);
        self::assertSame(0, $codigo, $saida);

        // Caso são: assinatura individual inexistente não é defeito e gancho de JS não é falta.
        $rel = $this->auditarJson($dir);
        self::assertSame([], $rel['tailwind_consolidado']['problemas']);
        self::assertSame('ok', $rel['tailwind_consolidado']['bundle']);
        self::assertSame('ok', $rel['tailwind_consolidado']['token']);
        $home = $this->item($rel, 'paginas', 'home');
        self::assertFalse($home['stale']);
        self::assertTrue($home['consolidado']);
        self::assertTrue($this->item($rel, 'paginas', 'fora')['stale'], 'fora do modo, a regra antiga continua');

        // HTML novo só com classes que o bundle já tem: stale, sem problema.
        $pdo->exec("UPDATE paginas SET html='<p class=\"hidden p-4\">novo</p>' WHERE id='home'");
        $rel = $this->auditarJson($dir);
        self::assertTrue($this->item($rel, 'paginas', 'home')['stale']);
        self::assertSame([], $rel['tailwind_consolidado']['problemas']);

        // HTML novo com classe que o bundle não tem.
        $pdo->exec("UPDATE paginas SET html='<p class=\"hidden mt-[91px] rotate-45\">novo</p>' WHERE id='home'");
        $rel = $this->auditarJson($dir);
        self::assertStringContainsString('paginas|pt-br|home (mt-[91px], rotate-45)', implode("\n", $rel['tailwind_consolidado']['problemas']));

        // Classe do CSS autoral do layout da página não é falta do bundle; a de outro layout é.
        $pdo->exec("UPDATE paginas SET html='<p class=\"hidden btn-site\">novo</p>' WHERE id='home'");
        $pdo->exec("UPDATE layouts SET css='.menu .btn-site{color:red}' WHERE id='layout-site'");
        self::assertSame([], $this->auditarJson($dir)['tailwind_consolidado']['problemas']);
        $pdo->exec("UPDATE layouts SET css='' WHERE id='layout-site'");
        $pdo->exec("UPDATE layouts SET css='.btn-site{color:red}' WHERE id='layout-fora'");
        self::assertStringContainsString('home (btn-site)', implode("\n", $this->auditarJson($dir)['tailwind_consolidado']['problemas']));
        $pdo->exec("UPDATE paginas SET html='<p class=\"hidden mt-[91px] rotate-45\">novo</p>' WHERE id='home'");

        // O delta gravado pelo editor online resolve a falta: a página emite bundle + delta.
        $pdo->exec("UPDATE paginas SET css_compiled='.mt-\\[91px\\]{margin-top:91px}.rotate-45{rotate:45deg}' WHERE id='home'");
        self::assertSame([], $this->auditarJson($dir)['tailwind_consolidado']['problemas']);

        // Registro por recurso de outro bundle, ou ausente.
        $registro = (string)file_get_contents($dir . self::RECURSOS);
        file_put_contents($dir . self::RECURSOS, str_replace($this->manifesto($dir)['css_hash'], str_repeat('0', 64), $registro));
        self::assertStringContainsString('é de outro bundle', implode("\n", $this->auditarJson($dir)['tailwind_consolidado']['problemas']));
        unlink($dir . self::RECURSOS);
        self::assertStringContainsString('registro de recursos ausente', implode("\n", $this->auditarJson($dir)['tailwind_consolidado']['problemas']));
        file_put_contents($dir . self::RECURSOS, $registro);

        // Layout listado que o build não registrou.
        file_put_contents($dir . self::CONFIG, '{"ativo":true,"layouts":["layout-site","layout-fora","layout-administrativo-tailwind"]}');
        $problemas = implode("\n", $this->auditarJson($dir)['tailwind_consolidado']['problemas']);
        self::assertStringContainsString('sem registro no bundle: layout-fora', $problemas);
        self::assertStringContainsString('recusado na lista (painel ou iframe): layout-administrativo-tailwind', $problemas);

        // Par trocado: o tamanho basta para o runtime recusar o bundle.
        $bundle = (string)file_get_contents($dir . self::CSS);
        file_put_contents($dir . self::CSS, $bundle . '/* x */');
        self::assertSame('de outro build que não o do manifesto', $this->auditarJson($dir)['tailwind_consolidado']['bundle']);

        // Adulterado com o mesmo tamanho (o token também deixa de bater) e, por fim, ausente.
        file_put_contents($dir . self::CSS, strrev($bundle));
        $rel = $this->auditarJson($dir);
        self::assertSame('adulterado', $rel['tailwind_consolidado']['bundle']);
        self::assertSame('desatualizado', $rel['tailwind_consolidado']['token']);
        [, $texto] = $this->auditar($dir);
        self::assertStringContainsString('PROBLEMAS:', $texto);
        unlink($dir . self::CSS);
        $rel = $this->auditarJson($dir);
        self::assertSame('ausente', $rel['tailwind_consolidado']['bundle']);
        self::assertArrayNotHasKey('consolidado', $this->item($rel, 'paginas', 'home'), 'sem bundle, a página é medida no modo legado');
    }

    public function testAuditoriaDePaginaRemotaConfereOBundleServido(): void
    {
        $dir = $this->projetoCompilado();
        $css = (string)file_get_contents($dir . self::CSS);
        $html = '<link rel="stylesheet" href="https://cdn.site/tailwind-projeto/consolidado.css?v=1&amp;x=2" data-tailwind-role="project-bundle" /><p class="p-4">';
        $pedidas = [];
        $buscar = static function (string $corpo) use (&$pedidas): callable {
            return static function (string $url) use ($corpo, &$pedidas) {
                $pedidas[] = $url;
                return $corpo === '' ? false : $corpo;
            };
        };
        $ok = tailwind_consolidado_auditar_pagina($dir, $html, 'https://site/x/', $buscar($css));
        self::assertSame(['https://cdn.site/tailwind-projeto/consolidado.css?v=1&x=2'], $pedidas);
        self::assertSame($css, $ok['css'], 'URL absoluta: a leitura legada a trataria como CDN');
        self::assertStringContainsString('igual ao do manifesto', $ok['texto']);
        self::assertStringContainsString('PROBLEMA', tailwind_consolidado_auditar_pagina($dir, $html, 'https://site/x/', $buscar('.velho{}'))['texto']);
        self::assertStringContainsString('não respondeu', tailwind_consolidado_auditar_pagina($dir, $html, 'https://site/x/', $buscar(''))['texto']);
        self::assertStringContainsString('não incluído', tailwind_consolidado_auditar_pagina($dir, '<p>', 'https://site/x/', $buscar(''))['texto']);
    }

    // ========================= Apoio =========================

    private function pasta(): string
    {
        $dir = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req440-' . bin2hex(random_bytes(5));
        mkdir($dir);
        if ($this->projeto === '') $this->projeto = $dir;
        return $dir;
    }

    /** Projeto mínimo já compilado pelo `resources:sync`; a compilação é feita uma vez e copiada por teste. */
    private function projetoCompilado(): string
    {
        if (self::$nodeModules === '' || !is_dir(self::$nodeModules . '/@tailwindcss/node')) self::markTestSkipped('Tailwind ausente em node_modules.');
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite ausente.');
        if (self::$modelo === '') {
            $dir = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req440-modelo-' . bin2hex(random_bytes(5));
            self::escrever($dir . '/contents/tailwindcss/input.css', "@import \"tailwindcss\";\n@theme { --color-marca: rgb(1 2 3); }\n");
            self::escrever($dir . self::CONFIG, '{"ativo":true,"layouts":["layout-site","layout-administrativo-tailwind"]}');
            $mapa = ['layouts' => 'layouts.json', 'pages' => 'pages.json', 'components' => 'components.json', 'templates' => 'templates.json', 'variables' => 'variables.json'];
            self::escrever($dir . '/resources/resources.map.php', '<?php return ' . var_export(['languages' => ['pt-br' => ['data' => $mapa]]], true) . ';');
            $recursos = [
                'layouts' => [
                    ['layout-site', '<header class="hidden lg:flex bg-marca">[[pagina#corpo]]</header>', []],
                    ['layout-fora', '<main class="grid">[[pagina#corpo]]</main>', []],
                ],
                'pages' => [
                    ['home', '<p class="hidden p-4 gancho-js">x</p>', ['layout' => 'layout-site', 'path' => 'home/', 'type' => 'page']],
                    ['fora', '<p class="m-6">x</p>', ['layout' => 'layout-fora', 'path' => 'fora/', 'type' => 'page']],
                ],
                'components' => [['cartao', '<div class="hidden rounded-lg shadow-md">x</div>', []]],
                'templates' => [],
                'variables' => [],
            ];
            foreach ($recursos as $tipo => $itens) {
                $lista = [];
                foreach ($itens as [$id, $html, $extra]) {
                    self::escrever("{$dir}/resources/pt-br/{$tipo}/{$id}/{$id}.html", $html);
                    $lista[] = ['id' => $id, 'name' => $id, 'framework_css' => 'tailwindcss', 'version' => '1.0'] + $extra;
                }
                self::escrever("{$dir}/resources/pt-br/{$tipo}.json", (string)json_encode($lista));
            }
            mkdir($dir . '/assets', 0777, true);
            mkdir($dir . '/modulos', 0777, true);
            self::$modelo = $dir;
            $this->sincronizar($dir);
        }
        $dir = $this->pasta();
        self::copiar(self::$modelo, $dir);
        return $dir;
    }

    private function sincronizar(string $dir): void
    {
        [$codigo, $saida] = $this->php([self::$raiz . '/gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php', '--project-path=' . $dir]);
        self::assertSame(0, $codigo, $saida);
        self::assertStringContainsString('Bundle consolidado:', $saida);
    }

    /** Fora do projeto: dentro dele o arquivo entraria na detecção automática do Tailwind. */
    private static function arquivoBanco(string $dir): string
    {
        return $dir . '.sqlite';
    }

    /** Banco com os recursos do disco, sem assinatura de procedência e com o painel ao lado. */
    private function banco(string $dir): PDO
    {
        $this->bancos[] = self::arquivoBanco($dir);
        $pdo = new PDO('sqlite:' . self::arquivoBanco($dir), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $colunas = "id TEXT, language TEXT, html TEXT, css TEXT, css_precompiled TEXT, css_compiled TEXT, css_source_hash TEXT, framework_css TEXT, modulo TEXT, user_modified INTEGER DEFAULT 0, status TEXT DEFAULT 'A'";
        foreach (['layouts' => 'layouts', 'paginas' => 'pages', 'componentes' => 'components', 'templates' => 'templates'] as $tabela => $tipo) {
            $pdo->exec("CREATE TABLE {$tabela} ({$colunas}" . ($tabela === 'paginas' ? ', layout_id TEXT, layouts_users_profiles TEXT, caminho TEXT' : '') . ')');
            foreach (json_decode((string)file_get_contents("{$dir}/resources/pt-br/{$tipo}.json"), true) as $item) {
                $base = "{$dir}/resources/pt-br/{$tipo}/{$item['id']}/{$item['id']}";
                $pdo->prepare("INSERT INTO {$tabela} (id, language, html, css, css_precompiled, framework_css, modulo) VALUES (?, 'pt-br', ?, '', ?, 'tailwindcss', '')")
                    ->execute([$item['id'], file_get_contents($base . '.html'), file_get_contents($base . '.precompiled.css')]);
                if ($tabela === 'paginas') $pdo->prepare('UPDATE paginas SET layout_id=?, caminho=? WHERE id=?')->execute([$item['layout'], $item['path'], $item['id']]);
            }
        }
        self::escrever($dir . '/autenticacoes/teste.local/.env', "DB_CONNECTION=sqlite\nDB_DATABASE=" . self::arquivoBanco($dir) . "\n");
        self::copiar(self::$raiz . '/gestor/bibliotecas', $dir . '/bibliotecas');
        return $pdo;
    }

    private function rebuild(string $dir, array $opcoes = []): array
    {
        if (!is_file(self::arquivoBanco($dir))) $this->banco($dir);
        return $this->php(array_merge([self::$raiz . '/gestor/controladores/agents/arquitetura/css-regenerar.php', '--gestor=' . $dir], $opcoes));
    }

    private function auditar(string $dir, array $opcoes = []): array
    {
        return $this->php(array_merge([self::$raiz . '/gestor/controladores/agents/arquitetura/css-auditoria.php', '--gestor=' . $dir], $opcoes));
    }

    private function auditarJson(string $dir): array
    {
        [$codigo, $saida] = $this->auditar($dir, ['--json']);
        self::assertSame(0, $codigo, $saida);
        $rel = json_decode($saida, true);
        self::assertIsArray($rel, $saida);
        return $rel;
    }

    private function item(array $rel, string $tabela, string $id): array
    {
        foreach ($rel[$tabela]['itens'] as $item) if ($item['id'] === $id) return $item;
        self::fail("Item ausente na auditoria: {$tabela} {$id}");
    }

    private function manifesto(string $dir): array
    {
        return json_decode((string)file_get_contents($dir . self::RECURSOS), true) + json_decode((string)file_get_contents($dir . self::MANIFESTO), true);
    }

    /** @return array{0:int,1:string} */
    private function php(array $args, array $ambiente = []): array
    {
        $env = array_merge(getenv(), ['NODE_PATH' => self::$nodeModules], $ambiente);
        if (isset($ambiente['PATH'])) unset($env['Path']);
        $processo = proc_open(array_merge([PHP_BINARY], $args), [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, self::$raiz, $env, ['bypass_shell' => true]);
        $saida = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        return [proc_close($processo), $saida];
    }

    private static function escrever(string $arquivo, string $conteudo): void
    {
        if (!is_dir(dirname($arquivo))) mkdir(dirname($arquivo), 0777, true);
        file_put_contents($arquivo, $conteudo);
    }

    private static function copiar(string $de, string $para): void
    {
        if (!is_dir($para)) mkdir($para, 0777, true);
        foreach (new FilesystemIterator($de, FilesystemIterator::SKIP_DOTS) as $item) {
            $alvo = $para . '/' . $item->getFilename();
            $item->isDir() ? self::copiar($item->getPathname(), $alvo) : copy($item->getPathname(), $alvo);
        }
    }

    private static function apagar(string $dir): void
    {
        if (!is_dir($dir) || !str_contains($dir, 'c2f-req440-')) return;
        foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $item) {
            if ($item->isDir() && !$item->isLink()) { self::apagar($item->getPathname()); continue; }
            // Objeto do Git é somente leitura, e o Windows não o apaga assim.
            @chmod($item->getPathname(), 0666);
            @unlink($item->getPathname());
        }
        @rmdir($dir);
        foreach (glob($dir . '.sqlite*') ?: [] as $arquivo) @unlink($arquivo);
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if (!defined('SDD_NO_AUTORUN')) define('SDD_NO_AUTORUN', true);
if (!function_exists('tailwind_recursos_command_base')) {
    require_once dirname(__DIR__, 3)
        . DIRECTORY_SEPARATOR . 'gestor'
        . DIRECTORY_SEPARATOR . 'controladores'
        . DIRECTORY_SEPARATOR . 'agents'
        . DIRECTORY_SEPARATOR . 'arquitetura'
        . DIRECTORY_SEPARATOR . 'tailwind-recursos.php';
}

final class TailwindRecursosTest extends TestCase
{
    private array $temporaryFiles = [];
    private array $temporaryDirectories = [];

    public function testFingerprintIgnoraQuebrasDeLinhaMasDetectaMudancaDeConteudo(): void
    {
        $directory = sys_get_temp_dir() . '/c2f-lf-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->temporaryDirectories[] = $directory;
        $contents = ['html' => "<div>\nconteúdo\n</div>\n", 'css' => ".card {\ncolor: red;\n}\n", 'js' => "function card() {\nreturn true;\n}\n"];
        foreach ($contents as $extension => $content) {
            $file = $directory . '/source.' . $extension;
            $this->temporaryFiles[] = $file;
            file_put_contents($file, $content);
        }
        $resource = ['html' => $directory . '/source.html', 'sources' => [$directory . '/source.js'], 'layout' => false, 'safelist' => []];
        $fingerprint = tailwind_recursos_fingerprint($resource, tailwind_recursos_hash_arquivo($directory . '/source.css'), '4.3.3');
        foreach (["\r\n", "\r"] as $newline) {
            foreach ($contents as $extension => $content) {
                file_put_contents($directory . '/source.' . $extension, str_replace("\n", $newline, $content));
                self::assertSame(hash('sha256', $content), tailwind_recursos_hash_arquivo($directory . '/source.' . $extension));
            }
            self::assertSame($fingerprint, tailwind_recursos_fingerprint($resource, tailwind_recursos_hash_arquivo($directory . '/source.css'), '4.3.3'));
        }
        foreach ($contents as $extension => $content) {
            file_put_contents($directory . '/source.' . $extension, $content . 'changed');
            self::assertNotSame($fingerprint, tailwind_recursos_fingerprint($resource, tailwind_recursos_hash_arquivo($directory . '/source.css'), '4.3.3'));
            file_put_contents($directory . '/source.' . $extension, $content);
        }
    }

    public function testHashBinarioPreservaBytes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'c2f-binary-');
        $this->temporaryFiles[] = $file;
        file_put_contents($file, "\0\r\n\xff\r");
        self::assertSame(hash_file('sha256', $file), tailwind_recursos_hash_arquivo($file));
    }

    public function testProjectGlobalDependencyFallsBackToCoreWithoutCopyingResources(): void
    {
        $oldRoot = $GLOBALS['GESTOR_DIR'] ?? null;
        $oldSystem = $GLOBALS['SYSTEM_PATH'] ?? null;
        try {
            $GLOBALS['GESTOR_DIR'] = sys_get_temp_dir() . '/c2f-no-global-resources';
            $GLOBALS['SYSTEM_PATH'] = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
            $dependency = ['type' => 'components', 'id' => 'interface-alerta-modal-tailwind', 'scope' => 'global', 'language' => 'pt-br'];
            $path = tailwind_recursos_dependency_path($dependency);
            self::assertFileExists($path);
            self::assertTrue(tailwind_recursos_path_dentro($path, $GLOBALS['SYSTEM_PATH'] . 'gestor'));
            $dependency['scope'] = 'module';
            $dependency['module'] = 'private-module';
            self::assertFileDoesNotExist(tailwind_recursos_dependency_path($dependency));
            $dependency['id'] = '../interface-alerta-modal-tailwind';
            self::assertNull(tailwind_recursos_dependency_path($dependency));
        } finally {
            $GLOBALS['GESTOR_DIR'] = $oldRoot;
            $GLOBALS['SYSTEM_PATH'] = $oldSystem;
        }
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->temporaryFiles) as $file) {
            if (is_file($file)) unlink($file);
        }
        foreach (array_reverse($this->temporaryDirectories) as $directory) {
            if (is_dir($directory)) rmdir($directory);
        }
    }

    public function testRemoveEntradaSaidaEMinificacaoDoComandoLegado(): void
    {
        $tokens = tailwind_recursos_parse_command(
            'npx @tailwindcss/cli -i "contents/tailwindcss/input.css" -o output.css --minify'
        );

        self::assertSame(['npx', '@tailwindcss/cli'], tailwind_recursos_command_base($tokens));
    }

    public function testSubstituiNpxPeloExecutavelTailwindLocal(): void
    {
        $tokens = ['npx', '@tailwindcss/cli', '--cwd', '/projeto'];

        self::assertSame(
            ['C:/repo/node_modules/.bin/tailwindcss.cmd', '--cwd', '/projeto'],
            tailwind_recursos_normalizar_runner($tokens, ['C:/repo/node_modules/.bin/tailwindcss.cmd'])
        );
    }

    public function testMantemComandoCustomizadoQueNaoUsaRunnerConhecido(): void
    {
        $tokens = ['docker', 'run', 'tailwind-builder'];

        self::assertSame(
            $tokens,
            tailwind_recursos_normalizar_runner($tokens, ['C:/repo/node_modules/.bin/tailwindcss.cmd'])
        );
    }

    #[DataProvider('saidasDeVersaoDoTailwind')]
    public function testExtraiVersaoDoTailwindDeSaidasComOuSemAnsi(string $output): void
    {
        self::assertSame('4.3.3', tailwind_recursos_cli_version_from_output($output));
    }

    public static function saidasDeVersaoDoTailwind(): array
    {
        return [
            'linux sem cor' => ["tailwindcss v4.3.3\n"],
            'windows com azul e reset' => ["\x1b[34mtailwindcss\x1b[39m \x1b[34mv4.3.3\x1b[39m\r\n"],
            'somente a versao colorida' => ["tailwindcss \x1b[1;34mv4.3.3\x1b[0m\n"],
        ];
    }

    public function testPreservaExecutavelTailwindAbsolutoConfigurado(): void
    {
        $tokens = ['D:/ferramentas/tailwindcss.exe', '--cwd', '/projeto'];

        self::assertSame(
            $tokens,
            tailwind_recursos_normalizar_runner($tokens, ['C:/repo/node_modules/.bin/tailwindcss.cmd'])
        );
    }

    public function testCalculaCaminhoRelativoEntreInputTemporarioEContrato(): void
    {
        self::assertSame('../../assets/input.css', tailwind_recursos_relativo('/gestor/.tailwind-build/inputs', '/gestor/assets/input.css'));
    }

    public function testContratoDoBrowserMantemTemaERemoveDiretivasDeBuild(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-tailwind-' . bin2hex(random_bytes(6));
        mkdir($directory, 0777, true);
        $this->temporaryDirectories[] = $directory;
        $input = $directory . DIRECTORY_SEPARATOR . 'input.css';
        $contract = $directory . DIRECTORY_SEPARATOR . 'browser-contract.css';
        file_put_contents($input, "@import \"tailwindcss\" source(none);\n@source \"./page.html\";\n@theme { --color-brand: #123456; }\n");
        $this->temporaryFiles[] = $input;
        $this->temporaryFiles[] = $contract;

        $result = tailwind_recursos_browser_contract($input);

        self::assertSame($contract, $result['path']);
        self::assertStringContainsString('--color-brand: #123456', $result['content']);
        self::assertStringNotContainsString('@import', $result['content']);
        self::assertStringNotContainsString('@source', $result['content']);
    }

    public function testContratoDoBrowserRecusaPluginQueNaoPodeRodarNoCdn(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-tailwind-' . bin2hex(random_bytes(6));
        mkdir($directory, 0777, true);
        $this->temporaryDirectories[] = $directory;
        $input = $directory . DIRECTORY_SEPARATOR . 'input.css';
        file_put_contents($input, "@plugin \"@tailwindcss/forms\";\n");
        $this->temporaryFiles[] = $input;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Diretiva @plugin');
        tailwind_recursos_browser_contract($input);
    }

    public function testRelataFontesDinamicasAdicionaisSemDuplicarRecursos(): void
    {
        self::assertSame(
            ['resources_with_sources' => 2, 'additional_sources' => 3],
            tailwind_recursos_estatisticas_fontes([
                ['sources' => ['/gestor/a.js', '/gestor/b.php']],
                ['sources' => []],
                ['sources' => ['/gestor/c.js']],
            ])
        );
    }

    public function testBundleCanonicoImportaTemaEBaseDoInputCentral(): void
    {
        $resource = [
            'layout' => false,
            'bundle' => true,
            'html' => '/gestor/page.html',
            'sources' => ['/gestor/layout.html'],
            'safelist' => [],
        ];

        $input = tailwind_recursos_input_temporario($resource, '/gestor/input.css', '/gestor/.tailwind-build');

        self::assertStringContainsString('@import "../input.css";', $input);
        self::assertStringNotContainsString('@reference', $input);
        self::assertStringNotContainsString('tailwindcss/utilities.css', $input);
        self::assertStringContainsString('@source "../page.html";', $input);
        self::assertStringContainsString('@source "../layout.html";', $input);
    }

    /**
     * req-284: o mesmo projeto, com o core em outra pasta (worktree) ou com outra caixa na letra do
     * drive, precisa dar o mesmo fingerprint. Antes, a chave era o caminho absoluto e o cache caía todo.
     */
    public function testFingerprintIndependeDaPastaDoCoreEDaCaixaDoDrive(): void
    {
        $oldRoot = $GLOBALS['GESTOR_DIR'] ?? null;
        $oldSystem = $GLOBALS['SYSTEM_PATH'] ?? null;
        try {
            $fingerprints = [];
            foreach (['core-principal', 'core-worktree'] as $pastaCore) {
                $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req284-' . bin2hex(random_bytes(4));
                $projeto = $base . DIRECTORY_SEPARATOR . 'site' . DIRECTORY_SEPARATOR;
                $core = $base . DIRECTORY_SEPARATOR . $pastaCore . DIRECTORY_SEPARATOR;
                $arquivos = [
                    $projeto . 'resources/pt-br/pages/home/home.html' => '<main class="p-4"></main>',
                    $core . 'gestor/resources/pt-br/components/modal/modal.html' => '<div class="shadow-xl"></div>',
                ];
                foreach ($arquivos as $arquivo => $conteudo) {
                    $arquivo = str_replace('/', DIRECTORY_SEPARATOR, $arquivo);
                    $this->criarArquivo($arquivo, $conteudo, $base);
                }
                $resource = [
                    'html' => realpath(str_replace('/', DIRECTORY_SEPARATOR, $projeto . 'resources/pt-br/pages/home/home.html')),
                    'sources' => [realpath(str_replace('/', DIRECTORY_SEPARATOR, $core . 'gestor/resources/pt-br/components/modal/modal.html'))],
                    'layout' => false,
                    'safelist' => [],
                ];
                $GLOBALS['GESTOR_DIR'] = $projeto;
                $GLOBALS['SYSTEM_PATH'] = $core;
                $fingerprints[] = tailwind_recursos_fingerprint($resource, 'central', '4.3.3');
                self::assertSame('core:resources/pt-br/components/modal/modal.html', tailwind_recursos_chave_fonte($resource['sources'][0]));
                self::assertSame('gestor:resources/pt-br/pages/home/home.html', tailwind_recursos_chave_fonte($resource['html']));

                if (DIRECTORY_SEPARATOR === '\\' && preg_match('/^[A-Za-z]:/', $projeto)) {
                    // Terminal do VS Code entrega `c:\`, o PowerShell entrega `C:\`.
                    $trocarCaixa = fn(string $p): string => (ctype_upper($p[0]) ? strtolower($p[0]) : strtoupper($p[0])) . substr($p, 1);
                    $GLOBALS['GESTOR_DIR'] = $trocarCaixa($projeto);
                    $GLOBALS['SYSTEM_PATH'] = $trocarCaixa($core);
                    $outraCaixa = ['html' => $trocarCaixa($resource['html']), 'sources' => [$trocarCaixa($resource['sources'][0])]] + $resource;
                    self::assertSame(end($fingerprints), tailwind_recursos_fingerprint($outraCaixa, 'central', '4.3.3'));
                }
            }
            self::assertSame($fingerprints[0], $fingerprints[1]);

            // Conteúdo diferente continua invalidando.
            file_put_contents($resource['sources'][0], '<div class="shadow-sm"></div>');
            self::assertNotSame($fingerprints[1], tailwind_recursos_fingerprint($resource, 'central', '4.3.3'));
        } finally {
            $GLOBALS['GESTOR_DIR'] = $oldRoot;
            $GLOBALS['SYSTEM_PATH'] = $oldSystem;
        }
    }

    /** req-284: layout e bundle mantêm a detecção automática, sem ler seeds nem saídas do build. */
    public function testInputCompletoExcluiSeedsDaDeteccaoAutomatica(): void
    {
        $oldRoot = $GLOBALS['GESTOR_DIR'] ?? null;
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req284-' . bin2hex(random_bytes(4));
        try {
            $raiz = $base . DIRECTORY_SEPARATOR;
            foreach (['db/data/x.json', 'logs/x.log', 'modulos/m/m.php'] as $arquivo) {
                $this->criarArquivo($raiz . str_replace('/', DIRECTORY_SEPARATOR, $arquivo), 'x', $base);
            }
            $GLOBALS['GESTOR_DIR'] = $raiz;
            $tempDir = $raiz . '.tailwind-build' . DIRECTORY_SEPARATOR . 'inputs';
            $layout = ['layout' => true, 'html' => $raiz . 'layout.html', 'sources' => [], 'safelist' => []];

            $input = tailwind_recursos_input_temporario($layout, $raiz . 'input.css', $tempDir);
            self::assertStringContainsString('@source not "../../db/data";', $input);
            self::assertStringContainsString('@source not "../../logs";', $input);
            self::assertStringNotContainsString('modulos', $input, 'PHP/JS de módulo seguem na detecção automática.');
            self::assertStringNotContainsString('@source not "../../backups";', $input, 'Pasta inexistente não vira diretiva.');

            $isolado = ['layout' => false, 'html' => $raiz . 'page.html', 'sources' => [], 'safelist' => []];
            self::assertStringNotContainsString('@source not', tailwind_recursos_input_temporario($isolado, $raiz . 'input.css', $tempDir));
        } finally {
            $GLOBALS['GESTOR_DIR'] = $oldRoot;
        }
    }

    /** Cria o arquivo e registra arquivos e pastas para o tearDown, de dentro para fora até `$base`. */
    private function criarArquivo(string $arquivo, string $conteudo, string $base): void
    {
        $pastas = [];
        for ($dir = dirname($arquivo); strlen($dir) >= strlen($base); $dir = dirname($dir)) {
            if (!is_dir($dir)) $pastas[] = $dir;
            if ($dir === $base) break;
        }
        foreach (array_reverse($pastas) as $dir) {
            mkdir($dir);
            $this->temporaryDirectories[] = $dir;
        }
        file_put_contents($arquivo, $conteudo);
        $this->temporaryFiles[] = $arquivo;
    }

    public function testRecusaFonteDinamicaSemJustificativaAuditavel(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tailwind_sources_reason');

        tailwind_recursos_sources(
            ['id' => 'recurso-dinamico', 'tailwind_sources' => ['./runtime.js']],
            sys_get_temp_dir()
        );
    }

    public function testSidecarVazioNaoEhConsideradoValido(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-tailwind-' . bin2hex(random_bytes(6));
        mkdir($directory, 0777, true);
        $this->temporaryDirectories[] = $directory;
        $empty = $directory . DIRECTORY_SEPARATOR . 'empty.css';
        $valid = $directory . DIRECTORY_SEPARATOR . 'valid.css';
        file_put_contents($empty, " \n");
        file_put_contents($valid, '.flex{display:flex}');
        $this->temporaryFiles[] = $empty;
        $this->temporaryFiles[] = $valid;

        self::assertFalse(tailwind_recursos_output_valido($empty));
        self::assertTrue(tailwind_recursos_output_valido($valid));
        self::assertFalse(tailwind_recursos_output_valido($directory . DIRECTORY_SEPARATOR . 'missing.css'));
    }

    public function testFiltroPorResourceSelecionaTodosOsIdiomasDoId(): void
    {
        $resources = [
            ['key' => 'pages|home|pt-br', 'id' => 'home', 'language' => 'pt-br'],
            ['key' => 'pages|home|en', 'id' => 'home', 'language' => 'en'],
            ['key' => 'components|footer|pt-br', 'id' => 'footer', 'language' => 'pt-br'],
        ];

        self::assertSame(
            ['pages|home|pt-br', 'pages|home|en'],
            array_column(tailwind_recursos_filtrar_resource($resources, 'home'), 'key')
        );
    }

    public function testFiltroPorResourceRejeitaIdInexistente(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('recurso não encontrado');

        tailwind_recursos_filtrar_resource([], 'ausente');
    }

    public function testFiltroPorResourceRejeitaIdAmbiguoEntreTipos(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('--resource é ambíguo');

        tailwind_recursos_filtrar_resource([
            ['id' => 'home', 'module' => '', 'type' => 'pages'],
            ['id' => 'home', 'module' => '', 'type' => 'components'],
        ], 'home');
    }

    // Único caso que precisa do compilador de recursos. Ele declara funções de mesmo nome que o
    // sincronizador de banco, então é carregado em processo próprio e não no da suíte.
    #[PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testCacheTailwindEvitaBuildNoHitEPreservaManifestEmBuildParcial(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/atualizacao-dados-recursos.php';

        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-tailwind-cache-' . bin2hex(random_bytes(6));
        $gestor = $root . DIRECTORY_SEPARATOR . 'gestor' . DIRECTORY_SEPARATOR;
        $resourcesDirectory = $gestor . 'resources' . DIRECTORY_SEPARATOR;
        $logPath = $root . DIRECTORY_SEPARATOR . 'tailwind.log';
        $fakeCommandPath = $root . DIRECTORY_SEPARATOR . 'fake-tailwind.php';
        $directories = [
            $resourcesDirectory . 'en' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'home',
            $resourcesDirectory . 'en' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'footer',
            $resourcesDirectory . 'pt-br' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'home',
            $gestor . 'assets' . DIRECTORY_SEPARATOR . 'tailwindcss',
            $gestor . '.tailwind-build' . DIRECTORY_SEPARATOR . 'inputs',
        ];
        foreach ($directories as $directory) {
            if (!is_dir($directory)) mkdir($directory, 0777, true);
        }

        $map = [
            'languages' => [
                'en' => ['data' => ['components' => 'components.json']],
                'pt-br' => ['data' => ['components' => 'components.json']],
            ],
        ];
        file_put_contents($resourcesDirectory . 'en' . DIRECTORY_SEPARATOR . 'components.json', json_encode([
            ['id' => 'home', 'framework_css' => 'tailwindcss'],
            ['id' => 'footer', 'framework_css' => 'tailwindcss'],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($resourcesDirectory . 'pt-br' . DIRECTORY_SEPARATOR . 'components.json', json_encode([
            ['id' => 'home', 'framework_css' => 'tailwindcss'],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($gestor . 'assets' . DIRECTORY_SEPARATOR . 'tailwindcss' . DIRECTORY_SEPARATOR . 'system-input.css', "@import \"tailwindcss\";\n");
        $htmlPaths = [
            $resourcesDirectory . 'en' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'home' . DIRECTORY_SEPARATOR . 'home.html',
            $resourcesDirectory . 'en' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'footer' . DIRECTORY_SEPARATOR . 'footer.html',
            $resourcesDirectory . 'pt-br' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'home' . DIRECTORY_SEPARATOR . 'home.html',
        ];
        foreach ($htmlPaths as $htmlPath) file_put_contents($htmlPath, "<div class=\"flex\">\n</div>\n");
        file_put_contents($fakeCommandPath, <<<'PHP'
<?php
$logPath = $argv[1];
$arguments = array_slice($argv, 2);
if (in_array('--help', $arguments, true)) {
    file_put_contents($logPath, "help\n", FILE_APPEND);
    echo "tailwindcss v4.3.3\n";
    exit(0);
}
file_put_contents($logPath, "build\n", FILE_APPEND);
$inputIndex = array_search('-i', $arguments, true);
$outputIndex = array_search('-o', $arguments, true);
if ($inputIndex === false || $outputIndex === false) exit(2);
$inputPath = $arguments[$inputIndex + 1];
$input = (string)file_get_contents($inputPath);
preg_match_all('/@source\s+"([^"]+)"/', $input, $matches);
$sourceContent = $input;
foreach ($matches[1] as $source) {
    $path = realpath(dirname($inputPath) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $source));
    if ($path !== false && is_file($path)) $sourceContent .= file_get_contents($path);
}
file_put_contents($arguments[$outputIndex + 1], '.built{--source-hash:' . hash('sha256', $sourceContent) . "}\n");
PHP);

        $globals = ['GESTOR_DIR', 'RESOURCES_DIR', 'MODULES_DIR', 'SYSTEM_PATH', 'LOG_FILE', 'CLI_ARGS', 'isProjectMode'];
        $previous = [];
        foreach ($globals as $name) $previous[$name] = $GLOBALS[$name] ?? null;
        $GLOBALS['GESTOR_DIR'] = $gestor;
        $GLOBALS['RESOURCES_DIR'] = $resourcesDirectory;
        $GLOBALS['MODULES_DIR'] = $gestor . 'modulos' . DIRECTORY_SEPARATOR;
        $GLOBALS['SYSTEM_PATH'] = $root . DIRECTORY_SEPARATOR;
        $GLOBALS['LOG_FILE'] = 'req202-tailwind-cache-test';
        $GLOBALS['isProjectMode'] = false;
        $GLOBALS['CLI_ARGS'] = [
            'tailwind-command-json' => json_encode([PHP_BINARY, $fakeCommandPath, $logPath], JSON_THROW_ON_ERROR),
        ];

        try {
            $initial = tailwind_recursos_compilar($map);
            self::assertSame(3, $initial['compiled']);
            self::assertSame(['help', 'build', 'build', 'build'], file($logPath, FILE_IGNORE_NEW_LINES));

            $GLOBALS['CLI_ARGS']['resource'] = 'home';
            unlink($logPath);
            $cached = tailwind_recursos_compilar($map);
            self::assertSame(2, $cached['cached']);
            self::assertSame(0, $cached['compiled']);
            self::assertSame(['help'], file($logPath, FILE_IGNORE_NEW_LINES));

            // REQ-239 CA-5.3: conversão de checkout não recompila fontes nem saídas.
            $centralPath = $gestor . 'assets/tailwindcss/system-input.css';
            foreach (array_merge($htmlPaths, [$centralPath]) as $textPath) {
                file_put_contents($textPath, str_replace("\n", "\r\n", file_get_contents($textPath)));
            }
            $homeEnOutput = $resourcesDirectory . 'en/components/home/home.precompiled.css';
            file_put_contents($homeEnOutput, str_replace("\n", "\r\n", file_get_contents($homeEnOutput)));
            unlink($logPath);
            $converted = tailwind_recursos_compilar($map);
            self::assertSame(2, $converted['cached']);
            self::assertSame(0, $converted['compiled']);
            self::assertSame(['help'], file($logPath, FILE_IGNORE_NEW_LINES));

            $homeEnOutput = $resourcesDirectory . 'en' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'home' . DIRECTORY_SEPARATOR . 'home.precompiled.css';
            $oldOutputHash = hash_file('sha256', $homeEnOutput);
            file_put_contents($htmlPaths[0], '<div class="flex grid"></div>');
            unlink($logPath);
            $GLOBALS['CLI_ARGS'] = [
                'tailwind-command-json' => json_encode([PHP_BINARY, $fakeCommandPath, $logPath], JSON_THROW_ON_ERROR),
                'resource' => 'home',
            ];
            $miss = tailwind_recursos_compilar($map);
            self::assertSame(1, $miss['cached']);
            self::assertSame(1, $miss['compiled']);
            self::assertNotSame($oldOutputHash, hash_file('sha256', $homeEnOutput));
            self::assertSame(['help', 'build'], file($logPath, FILE_IGNORE_NEW_LINES));

            $manifest = json_decode((string)file_get_contents($resourcesDirectory . '.tailwind-build-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            self::assertCount(3, $manifest['resources']);
            self::assertFileExists($resourcesDirectory . 'en' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'footer' . DIRECTORY_SEPARATOR . 'footer.precompiled.css');
        } finally {
            foreach ($globals as $name) {
                if ($previous[$name] === null) unset($GLOBALS[$name]);
                else $GLOBALS[$name] = $previous[$name];
            }
            $this->removeTemporaryDirectory($root);
        }
    }

    // Também carrega o compilador de recursos: em processo próprio, como o teste de cache acima.
    // No processo da suíte ele colide com `dataFileNameFromTable()` do sincronizador de banco.
    #[PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testPaginaHerdaFontesESafelistDosLayoutsComCicloInclusiveNoCore(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/atualizacao-dados-recursos.php';

        $previousRoot = $GLOBALS['GESTOR_DIR'];
        $previousSystem = $GLOBALS['SYSTEM_PATH'];
        $root = sys_get_temp_dir() . '/c2f-req313-' . bin2hex(random_bytes(6));
        $project = $root . '/project';
        $core = $root . '/gestor';
        $module = $project . '/modulos/painel';
        $write = static function (string $file, string|array $content): void {
            if (!is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
            file_put_contents($file, is_array($content) ? json_encode($content, JSON_THROW_ON_ERROR) : $content);
        };
        $GLOBALS['GESTOR_DIR'] = $project;
        $GLOBALS['SYSTEM_PATH'] = $root . DIRECTORY_SEPARATOR;

        try {
            $page = ['id' => 'inicio', 'framework_css' => 'tailwindcss', 'layout' => 'principal', 'tailwind_safelist' => ['flex']];
            $toCore = ['type' => 'layouts', 'id' => 'alternativo', 'scope' => 'global'];
            $toMain = ['type' => 'layouts', 'id' => 'principal', 'module' => 'painel'];
            $toComponent = ['type' => 'components', 'id' => 'menu'];
            $layout = [
                'id' => 'principal',
                'tailwind_dependencies' => [$toCore],
                'tailwind_dependencies_reason' => 'Fixture',
            ];
            $alternate = [
                'id' => 'alternativo',
                'tailwind_dependencies' => [$toComponent],
                'tailwind_dependencies_reason' => 'Fixture',
                'tailwind_safelist' => ['sticky', 'flex'],
            ];
            $component = [
                'id' => 'menu',
                'tailwind_dependencies' => [$toMain],
                'tailwind_dependencies_reason' => 'Fixture',
                'tailwind_sources' => ['dynamic.js'],
                'tailwind_sources_reason' => 'Fixture',
                'tailwind_safelist' => ['top-0'],
            ];
            $write($module . '/painel.json', ['resources' => ['pt-br' => ['layouts' => [$layout]]]]);
            $write($core . '/resources/pt-br/layouts.json', [$alternate]);
            $write($core . '/resources/pt-br/components.json', [$component]);
            $write($module . '/resources/pt-br/pages/inicio/inicio.html', '<main></main>');
            $expectedSources = [
                $module . '/resources/pt-br/layouts/principal/principal.html',
                $core . '/resources/pt-br/layouts/alternativo/alternativo.html',
                $core . '/resources/pt-br/components/menu/menu.html',
                $core . '/resources/pt-br/components/menu/dynamic.js',
            ];
            foreach ($expectedSources as $file) $write($file, '');
            $expectedSources = array_map('realpath', $expectedSources);
            sort($expectedSources, SORT_STRING);

            foreach ([
                [],
                ['tailwind_bundle' => true],
                ['layouts_users_profiles' => ['staff' => 'alternativo']],
            ] as $config) {
                $descriptor = tailwind_recursos_descriptor($page + $config, 'module', 'painel', 'pt-br', 'pages', $module, false);
                self::assertSame($expectedSources, $descriptor['sources']);
                self::assertSame(['flex', 'sticky', 'top-0'], $descriptor['safelist']);
                self::assertSame(isset($config['layouts_users_profiles']) ? ['principal', 'alternativo'] : [], $descriptor['layouts_cobertos']);
            }

            // O layout por perfil também precisa contribuir quando o padrão não o referencia.
            $write($module . '/painel.json', ['resources' => ['pt-br' => ['layouts' => [['id' => 'principal']]]]]);
            $descriptor = tailwind_recursos_descriptor(
                $page + ['layouts_users_profiles' => ['staff' => 'alternativo']], 'module', 'painel', 'pt-br', 'pages', $module, false
            );
            self::assertSame($expectedSources, $descriptor['sources']);
            self::assertSame(['flex', 'sticky', 'top-0'], $descriptor['safelist']);
        } finally {
            $GLOBALS['GESTOR_DIR'] = $previousRoot;
            $GLOBALS['SYSTEM_PATH'] = $previousSystem;
            $this->removeTemporaryDirectory($root);
        }
    }

    public function testPaginasAdministrativasIncluemTopbarNoBundleENosDadosGerados(): void
    {
        $gestor = CONN2FLOW_GESTOR_ROOT;
        $manifest = json_decode((string)file_get_contents($gestor . '/resources/.tailwind-build-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $pages = json_decode((string)file_get_contents($gestor . '/db/data/PaginasData.json'), true, 512, JSON_THROW_ON_ERROR);
        $dashboards = [];
        $verified = 0;
        foreach ($pages as $page) {
            if ($page['layout_id'] !== 'layout-administrativo-tailwind' || $page['framework_css'] !== 'tailwindcss') continue;
            $module = $page['modulo'] ?? '';
            $lang = $page['language'];
            $id = $page['id'];
            $scope = $module === '' ? 'global' : 'module';
            $base = $module === '' ? $gestor : $gestor . '/modulos/' . $module;
            if (!is_file("{$base}/resources/{$lang}/pages/{$id}/{$id}.html")) {
                self::assertEmpty($page['css_precompiled']);
                continue;
            }
            $key = implode('|', [$scope, $module, $lang, 'pages', $id]);
            self::assertArrayHasKey($key, $manifest['resources']);
            $entry = $manifest['resources'][$key];
            // O checkout do Windows grava o sidecar em CRLF; o compilador normaliza ao ler (readFileIfExists).
            $css = str_replace(["\r\n", "\r"], "\n", (string)file_get_contents($gestor . '/' . $entry['output']));
            // REQ-373: o fundo da topbar é o token de superfície (antes, `bg-white/95`).
            self::assertMatchesRegularExpression('~\.bg-(?:white|\\\\\[var\\\\\(--c2fc-superficie[^{]*)\\\\/95\{~', $css, $key);
            foreach (['.h-16{', '.sticky{', '.top-0{', '.sm\\:gap-3{', '.sm\\:px-4{'] as $selector) {
                self::assertStringContainsString($selector, $css, $key);
            }
            self::assertSame(trim($css), trim($page['css_precompiled']), $key);
            self::assertSame($entry['output_hash'], tailwind_recursos_hash_arquivo($gestor . '/' . $entry['output']), $key);
            self::assertNotEmpty(array_filter($entry['sources'], static fn(string $path): bool =>
                str_ends_with($path, "/{$lang}/components/admin-topbar-tailwind/admin-topbar-tailwind.html")
            ), $key);
            if ($id === 'dashboard') $dashboards[] = $lang;
            $verified++;
        }
        self::assertGreaterThan(2, $verified);
        self::assertEqualsCanonicalizing(['pt-br', 'en'], $dashboards);
    }

    public function testResolveDependenciasSemanticasDaToolbarSomenteNoBuild(): void
    {
        global $GESTOR_DIR;
        $previous = $GESTOR_DIR ?? null;
        $GESTOR_DIR = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'gestor';

        try {
            $resolved = tailwind_recursos_dependencies([
                'id' => 'dashboard-site-toolbar',
                'layout' => 'layout-iframe-tailwindcss',
                'tailwind_bundle' => true,
                'tailwind_dependencies_reason' => 'teste',
                'tailwind_dependencies' => [
                    ['type' => 'components', 'id' => 'dashboard-site-toolbar-menu'],
                    ['type' => 'components', 'id' => 'dashboard-site-toolbar-menu-item'],
                    ['type' => 'components', 'id' => 'dashboard-site-toolbar-menu-group'],
                    ['type' => 'components', 'id' => 'dashboard-site-toolbar-menu-empty'],
                ],
            ], 'module', 'dashboard', 'pt-br', 'pages');
        } finally {
            if ($previous === null) unset($GESTOR_DIR);
            else $GESTOR_DIR = $previous;
        }

        // 4 declaradas + o layout do bundle + os 3 modais de sistema (req-148), que toda página
        // passou a receber automaticamente porque `interface_alerta()` pode injectá-los em qualquer
        // tela. Antes eram 5; a diferença é exatamente a cobertura nova.
        self::assertCount(8, $resolved);

        $nomes = array_map(fn($p) => basename($p, '.html'), $resolved);
        foreach (['interface-alerta-modal-tailwind', 'interface-carregando-modal-tailwind',
                  'interface-delecao-modal-tailwind'] as $modal) {
            self::assertContains($modal, $nomes, 'modal de sistema ausente: ' . $modal);
        }

        self::assertTrue((bool)array_filter($resolved, fn($path) => str_ends_with(
            str_replace('\\', '/', $path),
            '/resources/pt-br/layouts/layout-iframe-tailwindcss/layout-iframe-tailwindcss.html'
        )));
        self::assertTrue((bool)array_filter($resolved, fn($path) => str_ends_with(
            str_replace('\\', '/', $path),
            '/modulos/dashboard/resources/pt-br/components/dashboard-site-toolbar-menu/dashboard-site-toolbar-menu.html'
        )));
    }

    public function testRecusaPathTraversalEmDependenciaSemantica(): void
    {
        global $GESTOR_DIR;
        $previous = $GESTOR_DIR ?? null;
        $GESTOR_DIR = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'gestor';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('não encontrada');
        try {
            tailwind_recursos_dependencies([
                'id' => 'invalido',
                'tailwind_dependencies_reason' => 'teste',
                'tailwind_dependencies' => [
                    ['type' => 'components', 'id' => '../fora'],
                ],
            ], 'module', 'dashboard', 'pt-br', 'components');
        } finally {
            if ($previous === null) unset($GESTOR_DIR);
            else $GESTOR_DIR = $previous;
        }
    }

    public function testToolbarExtraiMenuPhpParaComponentesTailwind(): void
    {
        $root = dirname(__DIR__, 3);
        $moduleDirectory = $root . DIRECTORY_SEPARATOR . 'gestor' . DIRECTORY_SEPARATOR . 'modulos'
            . DIRECTORY_SEPARATOR . 'dashboard';
        $metadata = json_decode(
            (string) file_get_contents($moduleDirectory . DIRECTORY_SEPARATOR . 'dashboard.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        foreach (['pt-br', 'en'] as $language) {
            $pages = $metadata['resources'][$language]['pages'] ?? [];
            $toolbar = null;
            foreach ($pages as $page) {
                if (($page['id'] ?? null) === 'dashboard-site-toolbar') {
                    $toolbar = $page;
                    break;
                }
            }

            self::assertIsArray($toolbar, "Toolbar ausente em {$language}");
            self::assertTrue($toolbar['tailwind_bundle'] ?? false);
            self::assertArrayNotHasKey('tailwind_sources', $toolbar);
            self::assertCount(4, $toolbar['tailwind_dependencies'] ?? []);
            self::assertSame('layout-iframe-tailwindcss', $toolbar['layout'] ?? null);

            foreach ($toolbar['tailwind_dependencies'] as $dependency) {
                self::assertSame('components', $dependency['type'] ?? null);
                self::assertStringNotContainsString('/', $dependency['id'] ?? '');
            }

            $components = [];
            foreach ($metadata['resources'][$language]['components'] ?? [] as $component) {
                $components[$component['id']] = $component;
            }

            $compiledCss = '';
            foreach ([
                'dashboard-site-toolbar-menu',
                'dashboard-site-toolbar-menu-item',
                'dashboard-site-toolbar-menu-group',
                'dashboard-site-toolbar-menu-empty',
            ] as $componentId) {
                self::assertSame('tailwindcss', $components[$componentId]['framework_css'] ?? null);
                $resourceDirectory = $moduleDirectory . DIRECTORY_SEPARATOR . 'resources'
                    . DIRECTORY_SEPARATOR . $language . DIRECTORY_SEPARATOR . 'components'
                    . DIRECTORY_SEPARATOR . $componentId;
                self::assertFileExists($resourceDirectory . DIRECTORY_SEPARATOR . $componentId . '.html');
                $cssFile = $resourceDirectory . DIRECTORY_SEPARATOR . $componentId . '.precompiled.css';
                self::assertFileExists($cssFile);
                $compiledCss .= (string) file_get_contents($cssFile);
            }

            self::assertStringContainsString('.max-h-96', $compiledCss);
            self::assertStringContainsString('.overflow-auto', $compiledCss);
            self::assertStringContainsString('.text-\\[10px\\]', $compiledCss);
            self::assertStringContainsString('.focus\\:outline-none', $compiledCss);

            $layoutsMetadata = json_decode(
                (string) file_get_contents(
                    $root . DIRECTORY_SEPARATOR . 'gestor' . DIRECTORY_SEPARATOR . 'resources'
                    . DIRECTORY_SEPARATOR . $language . DIRECTORY_SEPARATOR . 'layouts.json'
                ),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $tailwindLayout = null;
            foreach ($layoutsMetadata as $layout) {
                if (($layout['id'] ?? null) === 'layout-iframe-tailwindcss') {
                    $tailwindLayout = $layout;
                    break;
                }
            }
            self::assertSame('tailwindcss', $tailwindLayout['framework_css'] ?? null);
            $layoutCss = $root . DIRECTORY_SEPARATOR . 'gestor' . DIRECTORY_SEPARATOR . 'resources'
                . DIRECTORY_SEPARATOR . $language . DIRECTORY_SEPARATOR . 'layouts'
                . DIRECTORY_SEPARATOR . 'layout-iframe-tailwindcss'
                . DIRECTORY_SEPARATOR . 'layout-iframe-tailwindcss.precompiled.css';
            self::assertFileExists($layoutCss);
            $layoutPreflight = (string) file_get_contents($layoutCss);
            self::assertStringContainsString('@layer base', $layoutPreflight);
            self::assertStringContainsString('box-sizing:border-box', $layoutPreflight);
            self::assertStringContainsString('appearance:button', $layoutPreflight);

            $pageCss = $moduleDirectory . DIRECTORY_SEPARATOR . 'resources'
                . DIRECTORY_SEPARATOR . $language . DIRECTORY_SEPARATOR . 'pages'
                . DIRECTORY_SEPARATOR . 'dashboard-site-toolbar'
                . DIRECTORY_SEPARATOR . 'dashboard-site-toolbar.precompiled.css';
            self::assertFileExists($pageCss);
        }

        $php = (string) file_get_contents($moduleDirectory . DIRECTORY_SEPARATOR . 'dashboard.php');
        self::assertStringNotContainsString('<div id="c2f-toolbar-menu"', $php);
        self::assertStringNotContainsString("'Modules'", $php);
        self::assertStringNotContainsString("'Módulos'", $php);
    }

    // ===== REQ-359: motor híbrido (worker Node persistente + pool paralelo) =====

    public function testJobsEModoVemDoArgumentoDoAmbienteOuDoPadrao(): void
    {
        $previousArgs = $GLOBALS['CLI_ARGS'] ?? null;
        $previousJobs = getenv('TAILWIND_JOBS');
        $previousMode = getenv('TAILWIND_MODE');
        try {
            $GLOBALS['CLI_ARGS'] = [];
            putenv('TAILWIND_JOBS');
            putenv('TAILWIND_MODE');
            self::assertSame(TAILWIND_RECURSOS_JOBS_PADRAO, tailwind_recursos_jobs());
            self::assertSame('auto', tailwind_recursos_modo());

            putenv('TAILWIND_JOBS=6');
            putenv('TAILWIND_MODE=CLI');
            self::assertSame(6, tailwind_recursos_jobs());
            self::assertSame('cli', tailwind_recursos_modo());

            // O argumento vence o ambiente; o teto protege a máquina.
            $GLOBALS['CLI_ARGS'] = ['jobs' => '10', 'tailwind-mode' => 'worker'];
            self::assertSame(10, tailwind_recursos_jobs());
            self::assertSame('worker', tailwind_recursos_modo());
            $GLOBALS['CLI_ARGS'] = ['jobs' => '999'];
            self::assertSame(TAILWIND_RECURSOS_JOBS_MAXIMO, tailwind_recursos_jobs());

            foreach (['0', 'abc', '-2', '1.5'] as $invalido) {
                $GLOBALS['CLI_ARGS'] = ['jobs' => $invalido];
                try {
                    tailwind_recursos_jobs();
                    self::fail('--jobs=' . $invalido . ' deveria ser recusado.');
                } catch (RuntimeException $e) {
                    self::assertStringContainsString('inteiro >= 1', $e->getMessage());
                }
            }
            $GLOBALS['CLI_ARGS'] = ['tailwind-mode' => 'turbo'];
            $this->expectException(RuntimeException::class);
            tailwind_recursos_modo();
        } finally {
            if ($previousArgs === null) unset($GLOBALS['CLI_ARGS']);
            else $GLOBALS['CLI_ARGS'] = $previousArgs;
            putenv($previousJobs === false ? 'TAILWIND_JOBS' : 'TAILWIND_JOBS=' . $previousJobs);
            putenv($previousMode === false ? 'TAILWIND_MODE' : 'TAILWIND_MODE=' . $previousMode);
        }
    }

    #[PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testFilaDaMaquinaEsperaAVezESoltaAoSair(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/atualizacao-dados-recursos.php';
        $arquivo = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-tw-fila-teste-' . bin2hex(random_bytes(4)) . '.lock';
        $previousFile = getenv('TAILWIND_QUEUE_FILE');
        $previousArgs = $GLOBALS['CLI_ARGS'] ?? null;
        putenv('TAILWIND_QUEUE_FILE=' . $arquivo);
        $GLOBALS['CLI_ARGS'] = ['quiet' => true];
        $codigo = '$h=fopen($argv[1],"c+");flock($h,LOCK_EX);echo "ok\n";usleep(1500000);flock($h,LOCK_UN);';
        $outro = proc_open([PHP_BINARY, '-r', $codigo, $arquivo], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        try {
            self::assertIsResource($outro);
            self::assertSame("ok\n", fgets($pipes[1])); // o outro processo já segura a vaga
            $inicio = microtime(true);
            $vaga = tailwind_recursos_fila_entrar();
            self::assertIsResource($vaga);
            self::assertGreaterThan(0.8, microtime(true) - $inicio, 'deveria esperar a vez');
            tailwind_recursos_fila_sair($vaga);

            // Livre: entra na hora. Desligada: não usa a trava.
            $inicio = microtime(true);
            $vaga = tailwind_recursos_fila_entrar();
            self::assertLessThan(0.5, microtime(true) - $inicio);
            tailwind_recursos_fila_sair($vaga);
            $GLOBALS['CLI_ARGS']['tailwind-queue'] = '0';
            self::assertNull(tailwind_recursos_fila_entrar());
        } finally {
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            if (is_resource($outro)) proc_close($outro);
            putenv($previousFile === false ? 'TAILWIND_QUEUE_FILE' : 'TAILWIND_QUEUE_FILE=' . $previousFile);
            if ($previousArgs === null) unset($GLOBALS['CLI_ARGS']);
            else $GLOBALS['CLI_ARGS'] = $previousArgs;
            @unlink($arquivo);
        }
    }

    /**
     * Paridade e isolamento: o worker persistente (com e sem cache de varredura) e o pool paralelo
     * do CLI geram exatamente os mesmos sidecars que o CLI sequencial legado, um por recurso.
     */
    #[PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testWorkerEPoolCliGeramOsMesmosSidecarsQueOCliSequencial(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/atualizacao-dados-recursos.php';
        $fixture = $this->criarFixtureTailwindReal();
        try {
            $rodar = function (array $args) use ($fixture): array {
                $GLOBALS['CLI_ARGS'] = $args + ['tailwind-force' => true];
                $stats = tailwind_recursos_compilar($fixture['map']);
                $hashes = [];
                foreach ($fixture['outputs'] as $id => $path) $hashes[$id] = hash_file('sha256', $path);
                return [$stats, $hashes];
            };

            [$legado, $referencia] = $rodar(['tailwind-mode' => 'cli', 'jobs' => '1']);
            self::assertSame('cli', $legado['engine']);
            self::assertSame(4, $legado['compiled']);

            [$worker, $hashesWorker] = $rodar(['tailwind-mode' => 'worker', 'jobs' => '4']);
            self::assertSame('worker', $worker['engine']);
            self::assertSame($referencia, $hashesWorker, 'worker difere do CLI sequencial');

            putenv('TAILWIND_SCAN_CACHE=0');
            [, $hashesSemCache] = $rodar(['tailwind-mode' => 'worker', 'jobs' => '2']);
            putenv('TAILWIND_SCAN_CACHE');
            self::assertSame($referencia, $hashesSemCache, 'cache de varredura muda a saída');

            [$pool, $hashesPool] = $rodar(['tailwind-mode' => 'cli', 'jobs' => '3']);
            self::assertSame('cli', $pool['engine']);
            self::assertSame($referencia, $hashesPool, 'pool CLI difere do CLI sequencial');

            // Isolamento: cada sidecar só tem as utilities do próprio recurso.
            $a = (string)file_get_contents($fixture['outputs']['a']);
            $b = (string)file_get_contents($fixture['outputs']['b']);
            self::assertStringContainsString('.mt-7{', $a);
            self::assertStringNotContainsString('.mb-9{', $a);
            self::assertStringContainsString('.mb-9{', $b);
            self::assertStringNotContainsString('.mt-7{', $b);
            // O layout usa a detecção automática: enxerga a classe do PHP do módulo.
            $layout = (string)file_get_contents($fixture['outputs']['base']);
            self::assertStringContainsString('grid-cols-7', $layout);

            // Nada temporário fica para trás.
            self::assertSame([], glob($fixture['gestor'] . '.tailwind-build/outputs/*') ?: []);
            self::assertSame([], glob($fixture['gestor'] . '.tailwind-build/inputs/*') ?: []);
            self::assertSame([], array_values(array_filter(
                $this->listarArquivos($fixture['gestor'] . 'resources'),
                static fn(string $f): bool => (bool)preg_match('/\.(tmp|new|bak)-/', $f)
            )));
        } finally {
            $this->restaurarFixtureTailwind($fixture);
        }
    }

    #[PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testAutoCaiParaCliQuandoOWorkerNaoSobeEModoWorkerFalhaAlto(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/atualizacao-dados-recursos.php';
        $fixture = $this->criarFixtureTailwindReal();
        try {
            $semNode = 'c2f-node-inexistente-req359';
            $GLOBALS['CLI_ARGS'] = ['tailwind-mode' => 'auto', 'jobs' => '2', 'tailwind-node' => $semNode, 'tailwind-force' => true];
            $stats = tailwind_recursos_compilar($fixture['map']);
            self::assertSame('cli', $stats['engine']);
            self::assertSame(4, $stats['compiled']);

            // `--tailwind-mode=cli` nunca tenta o worker, mesmo com os pacotes instalados.
            $GLOBALS['CLI_ARGS'] = ['tailwind-mode' => 'cli', 'jobs' => '2', 'tailwind-force' => true];
            self::assertSame('cli', tailwind_recursos_compilar($fixture['map'])['engine']);

            $GLOBALS['CLI_ARGS'] = ['tailwind-mode' => 'worker', 'tailwind-node' => $semNode, 'tailwind-force' => true];
            try {
                tailwind_recursos_compilar($fixture['map']);
                self::fail('--tailwind-mode=worker sem Node deveria falhar.');
            } catch (RuntimeException $e) {
                self::assertMatchesRegularExpression('/worker Tailwind/i', $e->getMessage());
            }
        } finally {
            $this->restaurarFixtureTailwind($fixture);
        }
    }

    #[PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testFalhaNoPoolParaleloIdentificaORecursoENaoDeixaTemporarios(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/atualizacao-dados-recursos.php';
        $fixture = $this->criarFixtureTailwindReal(false);
        $fake = $fixture['root'] . DIRECTORY_SEPARATOR . 'fake-tailwind.php';
        file_put_contents($fake, <<<'PHP'
<?php
$a = array_slice($argv, 1);
if (in_array('--help', $a, true)) { echo "tailwindcss v4.3.3\n"; exit(0); }
$in = (string)file_get_contents($a[array_search('-i', $a, true) + 1]);
if (str_contains($in, '/b.html')) { fwrite(STDERR, "erro simulado em b\n"); exit(3); }
usleep(300000);
file_put_contents($a[array_search('-o', $a, true) + 1], ".ok{}\n");
PHP);
        try {
            $GLOBALS['CLI_ARGS'] = [
                'tailwind-command-json' => json_encode([PHP_BINARY, $fake], JSON_THROW_ON_ERROR),
                'tailwind-mode' => 'auto', // comando configurado: o auto respeita e usa o CLI
                'jobs' => '3',
                'tailwind-force' => true,
            ];
            try {
                tailwind_recursos_compilar($fixture['map']);
                self::fail('A falha de um recurso deveria interromper o lote.');
            } catch (RuntimeException $e) {
                self::assertStringContainsString('components/b (en)', $e->getMessage());
                self::assertStringContainsString('erro simulado em b', $e->getMessage());
            }
            self::assertSame([], glob($fixture['gestor'] . '.tailwind-build/outputs/*') ?: []);
            self::assertSame([], glob($fixture['gestor'] . '.tailwind-build/inputs/*') ?: []);
            // Lote interrompido não publica nada nem grava manifest.
            self::assertFileDoesNotExist($fixture['gestor'] . 'resources/.tailwind-build-manifest.json');
            foreach ($fixture['outputs'] as $path) self::assertFileDoesNotExist($path);
        } finally {
            $this->restaurarFixtureTailwind($fixture);
        }
    }

    /**
     * Fixture com o Tailwind real: um layout (input completo, detecção automática), dois componentes
     * isolados e um PHP de módulo. Fica sob `tests/Fixtures`, porque o `@import "tailwindcss"` só
     * resolve com um node_modules acima, e fora de pastas ignoradas pelo git, que a detecção pula.
     */
    private function criarFixtureTailwindReal(bool $exigirTailwind = true): array
    {
        $root = CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'Fixtures'
            . DIRECTORY_SEPARATOR . 'req359-motor-' . bin2hex(random_bytes(4));
        $gestor = $root . DIRECTORY_SEPARATOR . 'gestor' . DIRECTORY_SEPARATOR;
        $res = $gestor . 'resources' . DIRECTORY_SEPARATOR . 'en' . DIRECTORY_SEPARATOR;
        $arquivos = [
            $gestor . 'assets/tailwindcss/system-input.css' => "@import \"tailwindcss\";\n",
            $res . 'layouts/base/base.html' => "<div class=\"hidden lg:flex bg-sky-600\">@[[pagina#corpo]]@</div>\n",
            $res . 'components/a/a.html' => "<p class=\"mt-7 text-red-500\">A</p>\n",
            $res . 'components/b/b.html' => "<p class=\"mb-9 text-lime-400\">B</p>\n",
            $res . 'components/c/c.html' => "<span class=\"underline px-3\">C</span>\n",
            $gestor . 'modulos/demo/demo.php' => "<?php echo '<div class=\"grid-cols-7\"></div>';\n",
            $res . 'layouts.json' => json_encode([['id' => 'base', 'framework_css' => 'tailwindcss']]),
            $res . 'components.json' => json_encode([
                ['id' => 'a', 'framework_css' => 'tailwindcss'],
                ['id' => 'b', 'framework_css' => 'tailwindcss'],
                ['id' => 'c', 'framework_css' => 'tailwindcss'],
            ]),
        ];
        foreach ($arquivos as $path => $conteudo) {
            $path = str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
            file_put_contents($path, $conteudo);
        }
        mkdir($gestor . '.tailwind-build' . DIRECTORY_SEPARATOR . 'inputs', 0777, true);

        $globals = ['GESTOR_DIR', 'RESOURCES_DIR', 'MODULES_DIR', 'SYSTEM_PATH', 'LOG_FILE', 'CLI_ARGS', 'isProjectMode'];
        $previous = [];
        foreach ($globals as $name) $previous[$name] = $GLOBALS[$name] ?? null;
        $GLOBALS['GESTOR_DIR'] = $gestor;
        $GLOBALS['RESOURCES_DIR'] = $gestor . 'resources' . DIRECTORY_SEPARATOR;
        $GLOBALS['MODULES_DIR'] = $gestor . 'modulos' . DIRECTORY_SEPARATOR . 'inexistente' . DIRECTORY_SEPARATOR;
        $GLOBALS['SYSTEM_PATH'] = CONN2FLOW_ROOT . DIRECTORY_SEPARATOR;
        $GLOBALS['LOG_FILE'] = 'req359-tailwind-motor-test';
        $GLOBALS['isProjectMode'] = false;

        $fixture = [
            'root' => $root,
            'gestor' => $gestor,
            'globals' => $previous,
            'map' => ['languages' => ['en' => ['data' => ['layouts' => 'layouts.json', 'components' => 'components.json']]]],
            'outputs' => [
                'base' => $res . 'layouts' . DIRECTORY_SEPARATOR . 'base' . DIRECTORY_SEPARATOR . 'base.precompiled.css',
                'a' => $res . 'components' . DIRECTORY_SEPARATOR . 'a' . DIRECTORY_SEPARATOR . 'a.precompiled.css',
                'b' => $res . 'components' . DIRECTORY_SEPARATOR . 'b' . DIRECTORY_SEPARATOR . 'b.precompiled.css',
                'c' => $res . 'components' . DIRECTORY_SEPARATOR . 'c' . DIRECTORY_SEPARATOR . 'c.precompiled.css',
            ],
        ];
        if ($exigirTailwind && (tailwind_recursos_node_modules() === null || tailwind_recursos_local_candidates() === [])) {
            $this->restaurarFixtureTailwind($fixture);
            self::markTestSkipped('Tailwind local (node_modules) indisponível neste ambiente.');
        }
        return $fixture;
    }

    private function restaurarFixtureTailwind(array $fixture): void
    {
        foreach ($fixture['globals'] as $name => $value) {
            if ($value === null) unset($GLOBALS[$name]);
            else $GLOBALS[$name] = $value;
        }
        $this->removeTemporaryDirectory($fixture['root']);
    }

    /** @return list<string> */
    private function listarArquivos(string $directory): array
    {
        $arquivos = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $item) {
            $arquivos[] = $item->getPathname();
        }
        return $arquivos;
    }

    private function removeTemporaryDirectory(string $directory): void
    {
        if (!is_dir($directory)) return;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}

<?php
declare(strict_types=1);

use Conn2Flow\Cli\Support\DemoWasmBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_ROOT . '/cli/src/Support/DemoWasmBundle.php';

final class DemoWasmBundleTest extends TestCase
{
    public static function forbiddenInputs(): iterable
    {
        yield 'dotenv' => ['modulos/demo/.env', 'NOT_FOR_BROWSER=fixture', 'FORBIDDEN_PATH'];
        yield 'key file' => ['assets/private.pem', 'fixture', 'FORBIDDEN_PATH'];
        yield 'installation users data' => ['db/data/UsuariosData.json', '[{"senha":"fixture"}]', 'FORBIDDEN_PATH'];
        yield 'private project' => ['projetos/private/config.php', '<?php return [];', 'FORBIDDEN_PATH'];
        yield 'secret in ordinary source' => ['config.php', '-----BEGIN ' . 'PRIVATE KEY-----', 'SECRET'];
        yield 'central manifest' => ['modulos/demo/demo.json', '{"scope":"central-module"}', 'CENTRAL_MODULE'];
        yield 'central compiled data' => ['db/data/ModulosData.json', '[{"id":"demo","scope":"central-module"}]', 'CENTRAL_MODULE'];
        yield 'escaped central scope' => ['modulos/demo/demo.json', '{"sc\u006fpe":"central-module"}', 'CENTRAL_MODULE'];
    }

    #[DataProvider('forbiddenInputs')]
    public function testBuildRejectsForbiddenContentBeforePublishing(string $path, string $bytes, string $error): void
    {
        $root = $this->workspace();
        try {
            mkdir($root . '/cli');
            mkdir(dirname($root . '/gestor/' . $path), 0700, true);
            file_put_contents($root . '/gestor/' . $path, $bytes);
            // Explicitly adding the file and approving its bytes must not bypass the gate.
            file_put_contents($root . '/cli/demo-wasm.allowlist', hash('sha256', $bytes) . '  ' . $path . "\n");
            try {
                (new DemoWasmBundle($root))->build($root . '/output', 'en');
                self::fail('The bundle accepted a forbidden input.');
            } catch (RuntimeException $exception) {
                self::assertStringStartsWith('DEMO_WASM_' . $error . ':', $exception->getMessage());
            }
            self::assertDirectoryDoesNotExist($root . '/output');
        } finally {
            $this->removeWorkspace($root);
        }
    }

    /**
     * The allowlist is the bundle inventory: an approved library that requires a sibling outside it boots
     * the browser runtime into a fatal error (gestor-v3.2.0: REQ-355 site-noindex.php/site-logo.php).
     */
    public function testApprovedLibrariesOnlyRequireApprovedSiblings(): void
    {
        $approved = [];
        foreach (file(CONN2FLOW_ROOT . '/cli/demo-wasm.allowlist', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $approved[explode('  ', $line, 2)[1]] = true;
        }
        $missing = [];
        foreach (array_keys($approved) as $path) {
            if (!preg_match('~\Abibliotecas/[^/]+\.php\z~', $path)) continue;
            $source = file_get_contents(CONN2FLOW_ROOT . '/gestor/' . $path);
            preg_match_all('~\brequire(?:_once)?\s*\(?\s*__DIR__\s*\.\s*(?:DIRECTORY_SEPARATOR\s*\.\s*)?[\'"]/?([a-z0-9-]+\.php)[\'"]~i',
                $source, $matches);
            foreach ($matches[1] as $sibling) {
                if (!isset($approved['bibliotecas/' . $sibling])) $missing[] = $path . ' -> bibliotecas/' . $sibling;
            }
        }
        self::assertSame([], $missing);
    }

    public function testCliBuildPublishesOnlyApprovedBytesAndGeneratedPublicResources(): void
    {
        if (!is_dir(CONN2FLOW_ROOT . '/node_modules/@php-wasm/web-8-4')) {
            self::markTestSkipped('Install the locked npm dependencies to build a PHP-WASM artifact.');
        }
        $root = $this->workspace();
        try {
            $process = proc_open([PHP_BINARY, 'cli/c2f.php', 'demo:build-wasm', '--output=' . $root],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, CONN2FLOW_ROOT);
            self::assertIsResource($process);
            fclose($pipes[0]);
            $log = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            self::assertSame(0, proc_close($process), $log);

            $approved = [];
            foreach (file(CONN2FLOW_ROOT . '/cli/demo-wasm.allowlist', FILE_IGNORE_NEW_LINES) as $line) {
                [$hash, $path] = explode('  ', $line, 2);
                $approved[$path] = $hash;
            }
            $manifest = json_decode(file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('contatos', $manifest['modules']);
            $generated = ['demo-wasm/seed.sqlite', 'demo-wasm/DemoSqlitePhinxAdapter.php',
                'demo-wasm/modules/contatos.json'];
            foreach (['core' => $manifest['core'], ...$manifest['modules']] as $name => $descriptor) {
                $bytes = file_get_contents($root . '/' . $descriptor['file']);
                self::assertSame($descriptor['sha256'], hash('sha256', $bytes));
                $files = json_decode(gzdecode($bytes), true, 512, JSON_THROW_ON_ERROR);
                foreach ($files as $path => $base64) {
                    if (in_array($path, $generated, true)) continue;
                    DemoWasmBundle::assertPath($path);
                    self::assertArrayHasKey($path, $approved);
                    $data = base64_decode($base64, true);
                    self::assertSame($approved[$path], hash('sha256', $data), $path);
                    if (str_ends_with($path, '.json')) {
                        self::assertDoesNotMatchRegularExpression('/"scope"\s*:\s*"central-module"/', $data);
                    }
                    if ($name === 'core') self::assertStringStartsNotWith('modulos/contatos/', $path);
                    unset($approved[$path]);
                }
                if ($name === 'core') {
                    $seed = $root . '/verified.sqlite';
                    file_put_contents($seed, base64_decode($files['demo-wasm/seed.sqlite'], true));
                    $pdo = new PDO('sqlite:' . $seed);
                    self::assertSame('ok', $pdo->query('PRAGMA integrity_check')->fetchColumn());
                    self::assertSame(0, $pdo->query("SELECT COUNT(*) FROM modulos WHERE id = 'contatos'")->fetchColumn());
                    self::assertSame(0, $pdo->query('SELECT COUNT(*) FROM usuarios_tokens')->fetchColumn());
                    self::assertSame(0, $pdo->query('SELECT COUNT(*) FROM usuarios WHERE senha IS NOT NULL')->fetchColumn());
                    $pdo = null;
                }
            }
            self::assertSame([], $approved);
        } finally {
            $this->removeWorkspace($root);
        }
    }

    private function workspace(): string
    {
        $root = sys_get_temp_dir() . '/c2f-wasm-test-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        return $root;
    }

    private function removeWorkspace(string $root): void
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isDir()) rmdir($item->getPathname());
            else unlink($item->getPathname());
        }
        rmdir($root);
    }
}

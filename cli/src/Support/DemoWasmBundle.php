<?php
declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use RuntimeException;

final class DemoWasmBundle
{
    public const OPTIONAL_MODULES = ['contatos'];

    public function __construct(private readonly string $root)
    {
    }

    public function build(string $directory, string $language): array
    {
        $gestor = $this->root . '/gestor';
        $inventory = file($this->root . '/cli/demo-wasm.allowlist', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$inventory) throw new RuntimeException('DEMO_WASM_EMPTY_ALLOWLIST');
        $core = $modules = [];
        $seen = [];
        foreach ($inventory as $line) {
            [$hash, $path] = array_pad(explode('  ', $line, 2), 2, '');
            self::assertPath($path);
            if (isset($seen[strtolower($path)])) throw new RuntimeException('DEMO_WASM_DUPLICATE_PATH: ' . $path);
            $seen[strtolower($path)] = true;
            $bytes = $this->readPublicFile($gestor, $path, $hash);
            $module = self::module($path);
            if ($module !== null && in_array($module, self::OPTIONAL_MODULES, true)) {
                $modules[$module][$path] = base64_encode($bytes);
            } else {
                $core[$path] = base64_encode($bytes);
            }
        }
        foreach (array_keys($seen) as $path) {
            $module = self::module($path);
            if ($module !== null && !isset($seen["modulos/$module/$module.json"])) {
                throw new RuntimeException('DEMO_WASM_MODULE_MANIFEST_MISSING: ' . $module);
            }
        }

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('DEMO_WASM_OUTPUT_UNAVAILABLE');
        }
        $lock = fopen($directory . '/.build.lock', 'c');
        if ($lock === false) throw new RuntimeException('DEMO_WASM_LOCK_UNAVAILABLE');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('DEMO_WASM_LOCK_UNAVAILABLE');
            $this->buildHost($directory, $language);
            // Build from the exact verified bytes, including migrations and compiled resources.
            $core['demo-wasm/seed.sqlite'] = base64_encode($this->buildSeed($core, $modules, $language));
            $core['demo-wasm/DemoSqlitePhinxAdapter.php'] = base64_encode(
                file_get_contents(__DIR__ . '/DemoSqlitePhinxAdapter.php')
            );
            $payload = $this->publishPack($directory, 'core', $core);
            $catalog = [];
            foreach ($modules as $slug => $files) {
                $catalog[$slug] = $this->publishPack($directory, $slug, $files);
            }
            $version = hash('sha256', self::json([$payload, $catalog, $language]));
            $manifest = ['schema' => 1, 'version' => $version, 'language' => $language, 'core' => $payload,
                'modules' => (object)$catalog];
            $this->publish($directory . '/manifest.json', self::json($manifest) . "\n");
            return $manifest;
        } finally {
            fclose($lock);
        }
    }

    public static function assertPath(string $path): void
    {
        if (!preg_match('~\A(?:[a-zA-Z0-9_][a-zA-Z0-9_. @()+-]*/)*[a-zA-Z0-9_][a-zA-Z0-9_. @()+-]*\z~D', $path)
            || !preg_match('~\A(?:config\.php|gestor\.php|(?:assets|bibliotecas|controladores|db|demo-wasm|modulos|vendor)/.+)\z~D', $path)
            || preg_match('~(?:^|/)(?:central-module|private|secrets?|credentials?|auth\.json|\.env)(?:[./_-]|$)|\.(?:key|pem|pfx|p12|sqlite|sql|zip|tgz)$~i', $path)
            || preg_match('~\Adb/data/UsuariosData(?:[.-]|$)~iD', $path)) {
            throw new RuntimeException('DEMO_WASM_FORBIDDEN_PATH: ' . $path);
        }
    }

    private static function module(string $path): ?string
    {
        return preg_match('~\Amodulos/([a-z0-9-]+)/~D', $path, $match) ? $match[1] : null;
    }

    private function readPublicFile(string $root, string $path, string $hash): string
    {
        $resolved = realpath($root . '/' . $path);
        if ($resolved === false || str_replace('\\', '/', $resolved) !== str_replace('\\', '/', realpath($root)) . '/' . $path
            || is_link($root . '/' . $path) || !is_file($resolved)) {
            throw new RuntimeException('DEMO_WASM_INVALID_SOURCE: ' . $path);
        }
        $bytes = file_get_contents($resolved);
        if ($bytes === false) throw new RuntimeException('DEMO_WASM_READ_FAILED: ' . $path);
        if (preg_match('/\.(?:php|json|js|css|html|txt|md|svg|xml|cnf)$/iD', $path)
            && !preg_match('/\.part-[0-9]+\.json$/D', $path)) {
            $bytes = str_replace("\r\n", "\n", $bytes);
        }
        if (preg_match('~-----BEGIN (?:[A-Z0-9]+ )*PRIVATE KEY-----|(?:AKIA|ASIA)[A-Z0-9]{16}|gh[pousr]_[a-zA-Z0-9]{36}|sk_live_[a-zA-Z0-9]{16,}~', $bytes)) {
            throw new RuntimeException('DEMO_WASM_SECRET: ' . $path);
        }
        $module = self::module($path);
        $manifest = $module !== null && $path === "modulos/$module/$module.json";
        $resource = str_starts_with($path, 'db/data/') && str_ends_with($path, '.json');
        $data = $manifest || $resource ? json_decode($bytes, true, 512, JSON_THROW_ON_ERROR) : [];
        if ($resource && preg_match('~\$(?:argon2(?:id|i|d)|2[aby])\$~', $bytes)) {
            throw new RuntimeException('DEMO_WASM_SECRET: ' . $path);
        }
        if (is_array($data) && self::containsCentralScope($data)) {
            throw new RuntimeException('DEMO_WASM_CENTRAL_MODULE: ' . $path);
        }
        if ($manifest) {
            // Scope-free manifests are the built-in public Core modules.
            if (!in_array($data['scope'] ?? null, [null, 'distributed-module'], true)
                || (in_array($module, self::OPTIONAL_MODULES, true) && ($data['scope'] ?? '') !== 'distributed-module')) {
                throw new RuntimeException('DEMO_WASM_INVALID_MODULE_SCOPE: ' . $path);
            }
        }
        if (!hash_equals($hash, hash('sha256', $bytes))) {
            throw new RuntimeException('DEMO_WASM_UNAPPROVED_CONTENT: ' . $path);
        }
        return $bytes;
    }

    private static function containsCentralScope(array $data): bool
    {
        if (($data['scope'] ?? null) === 'central-module') return true;
        foreach ($data as $value) {
            if (is_array($value) && self::containsCentralScope($value)) return true;
        }
        return false;
    }

    private function buildSeed(array $core, array &$modules, string $language): string
    {
        $temporary = sys_get_temp_dir() . '/c2f-wasm-' . bin2hex(random_bytes(12));
        mkdir($temporary, 0700);
        try {
            foreach ($core as $path => $base64) {
                if (!preg_match('~\A(?:config\.php|db/|vendor/|bibliotecas/(?:administracao-vinculo|banco-sqlite|db-data|demo-pacote|demo-snapshot)\.php)~', $path)) continue;
                $target = $temporary . '/' . $path;
                if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
                $bytes = base64_decode($base64, true);
                if (file_put_contents($target, $bytes) !== strlen($bytes)) throw new RuntimeException('DEMO_WASM_SEED_WRITE');
            }
            // Only the browser-local demo identity is provisioned. The installation's
            // compiled Users resource can contain a password hash and is never packaged.
            $admin = ['id' => 'administrador', 'status' => 'A', 'nome' => 'Administrador', 'usuario' => 'admin',
                'nome_conta' => 'Administrador', 'primeiro_nome' => 'Administrador', 'senha' => null];
            $this->publish($temporary . '/db/data/UsuariosData.json', self::json([$admin]));
            (new DemoSqliteBuilder($temporary))->build($temporary . '/seed.sqlite', $language);
            $seed = new \PDO('sqlite:' . $temporary . '/seed.sqlite', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $metadata = json_decode(file_get_contents($temporary . '/db/data/schema-metadata.json'), true, 512, JSON_THROW_ON_ERROR);
            foreach (array_keys($modules) as $slug) {
                $data = [];
                foreach ($metadata['tables'] as $table => $definition) {
                    $quoted = demo_sql_identificador($table);
                    $columns = $seed->query("PRAGMA table_info($quoted)")->fetchAll(\PDO::FETCH_COLUMN, 1);
                    $column = match (true) {
                        $table === 'modulos' => 'id',
                        in_array('modulo', $columns, true) => 'modulo',
                        in_array('module', $columns, true) => 'module',
                        default => null,
                    };
                    if ($column === null) continue;
                    $where = demo_sql_identificador($column) . ' = ' . $seed->quote($slug);
                    $rows = $seed->query("SELECT * FROM $quoted WHERE $where")->fetchAll(\PDO::FETCH_ASSOC);
                    if (!$rows) continue;
                    $data[$table] = $rows;
                    $pk = demo_sql_identificador($definition['id_numerico']);
                    $seed->exec("DELETE FROM demo_resource_origins WHERE table_name = " . $seed->quote($table)
                        . " AND record_id IN (SELECT $pk FROM $quoted WHERE $where)");
                    $seed->exec("DELETE FROM $quoted WHERE $where");
                }
                // This reference data also lets Core updates refresh an already installed module.
                $modules[$slug]["demo-wasm/modules/$slug.json"] = base64_encode(self::json($data));
            }
            $seed->exec('VACUUM');
            $seed = null;
            return file_get_contents($temporary . '/seed.sqlite') ?: throw new RuntimeException('DEMO_WASM_SEED_READ');
        } finally {
            $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($temporary,
                \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                if ($item->isDir()) rmdir($item->getPathname());
                else unlink($item->getPathname());
            }
            rmdir($temporary);
        }
    }

    private function publishPack(string $directory, string $name, array $files): array
    {
        ksort($files);
        $bytes = gzencode(self::json($files), 6) ?: throw new RuntimeException('DEMO_WASM_COMPRESSION_FAILED');
        $hash = hash('sha256', $bytes);
        $file = $name . '-' . $hash . '.pack';
        $this->publish($directory . '/' . $file, $bytes);
        return ['file' => $file, 'sha256' => $hash];
    }

    private function buildHost(string $output, string $lang): void
    {
        $process = proc_open(['node', $this->root . '/cli/demo-wasm-build.mjs', $output, $lang],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $this->root);
        if (!is_resource($process)) throw new RuntimeException('DEMO_WASM_NODE_UNAVAILABLE');
        fclose($pipes[0]);
        $log = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0) throw new RuntimeException('DEMO_WASM_HOST_BUILD_FAILED: ' . $log);
    }

    private static function json(mixed $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function publish(string $path, string $bytes): void
    {
        $tmp = tempnam(dirname($path), '.c2f-wasm-');
        if ($tmp === false) throw new RuntimeException('DEMO_WASM_PUBLISH_FAILED');
        try {
            if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $path)) {
                throw new RuntimeException('DEMO_WASM_PUBLISH_FAILED: ' . basename($path));
            }
        } finally {
            if (is_file($tmp)) unlink($tmp);
        }
    }
}

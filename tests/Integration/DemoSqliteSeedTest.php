<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/db-data.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo-snapshot.php';

final class DemoSqliteSeedTest extends TestCase
{
    public function testCliBuildsDeterministicSeedAndBootsCore(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite required');
        $suffix = bin2hex(random_bytes(8));
        $workspace = realpath(sys_get_temp_dir()) . '/c2f-demo-test-' . $suffix;
        $host = 'req330-' . $suffix . '.invalid';
        $auth = CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . $host;
        mkdir($workspace);
        try {
            $seed = $workspace . '/seed.sqlite';
            $manifestPath = $workspace . '/seed.manifest.json';
            $this->runPhp('cli/c2f.php', 'demo:build-sqlite', '--output=' . $seed);
            $this->runPhp('cli/c2f.php', 'demo:build-sqlite', '--output=' . $workspace . '/second/seed.sqlite');
            $manifest = db_data_json($manifestPath);
            $bytes = file_get_contents($seed);
            self::assertSame(hash('sha256', $bytes), $manifest['sha256']);
            self::assertSame(strlen($bytes), $manifest['size_bytes']);
            self::assertSame(strlen(gzencode($bytes)), $manifest['gzip_size_bytes']);
            self::assertSame(file_get_contents($manifestPath), file_get_contents($workspace . '/second/seed.manifest.json'));
            self::assertSame($manifest['sha256'], hash_file('sha256', $workspace . '/second/seed.sqlite'));
            $this->runPhp('cli/c2f.php', 'demo:build-sqlite', '--output=' . $workspace . '/en/seed.sqlite', '--lang=en');
            $english = new PDO('sqlite:' . $workspace . '/en/seed.sqlite');
            self::assertSame('en', $english->query('SELECT language FROM demo_seed')->fetchColumn());
            $english = null;

            $data = CONN2FLOW_GESTOR_ROOT . '/db/data';
            $db = new PDO('sqlite:' . $seed);
            $migrations = array_map(static fn(string $file): int => (int)basename($file), glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*.php'));
            sort($migrations);
            self::assertSame($migrations, $db->query('SELECT version FROM phinxlog ORDER BY version')->fetchAll(PDO::FETCH_COLUMN));
            foreach (db_data_list_tables($data) as $table) {
                self::assertSame(count(db_data_read_table($table, $data)), $db->query("SELECT COUNT(*) FROM [$table]")->fetchColumn(), $table);
            }
            self::assertSame('ok', $db->query('PRAGMA integrity_check')->fetchColumn());
            self::assertSame(0, $db->query('SELECT COUNT(*) FROM usuarios_tokens')->fetchColumn());
            self::assertSame(
                ['id_usuarios' => 1, 'senha' => null, 'perfil' => 'administradores', 'language' => 'pt-br'],
                $db->query('SELECT u.id_usuarios, u.senha, p.id AS perfil, p.language FROM usuarios u
                    JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis')->fetch(PDO::FETCH_ASSOC)
            );
            $db = null;

            $previous = $workspace . '/second/seed.sqlite';
            // Snapshot antigo: desfaz as N migrações MAIS RECENTES (fim da lista), qualquer que seja a
            // próxima a entrar — o phinxlog continua um prefixo da lista, como numa instalação real.
            $this->desfazerUltimasMigracoes($previous, $migrations, $workspace);
            $db = demo_sqlite_abrir($previous);
            $db->exec("UPDATE paginas SET html='Demo edited', user_modified=1 WHERE id='pagina-raiz-do-sistema' AND language='pt-br'");
            $db->exec("UPDATE paginas SET html='Older resource' WHERE id='dashboard' AND language='pt-br'");
            $db->exec("DELETE FROM demo_resource_origins WHERE table_name='paginas' AND record_id IN
                (SELECT id_paginas FROM paginas WHERE id='dashboard' AND language='en')");
            $db->exec("UPDATE paginas SET html='Visitor page occupying a new resource key' WHERE id='dashboard' AND language='en'");
            $db = null;
            require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
            demo_migrar_snapshot($previous, $seed, CONN2FLOW_GESTOR_ROOT);
            $db = demo_sqlite_abrir($previous);
            self::assertSame($migrations, $db->query('SELECT version FROM phinxlog ORDER BY version')->fetchAll(PDO::FETCH_COLUMN));
            self::assertSame('Demo edited', $db->query("SELECT html FROM paginas WHERE id='pagina-raiz-do-sistema' AND language='pt-br'")->fetchColumn());
            self::assertNotSame('Older resource', $db->query("SELECT html FROM paginas WHERE id='dashboard' AND language='pt-br'")->fetchColumn());
            self::assertSame('Visitor page occupying a new resource key', $db->query("SELECT html FROM paginas WHERE id='dashboard' AND language='en'")->fetchColumn());
            $db = null;

            mkdir($auth . '/chaves/gestor', 0700, true);
            $path = str_replace('\\', '/', $seed);
            file_put_contents($auth . '/.env', "DB_CONNECTION=sqlite\nDB_DATABASE=\"$path\"\nDEMO_MODE=wasm\n"
                . "LANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\nOPENSSL_PASSWORD=req330-test-only\nUSUARIO_HASH_PASSWORD=req330-test-only\n");

            $public = $this->runPhp('tests/Fixtures/DemoSqliteBoot.php', $host, '/', $seed);
            self::assertStringContainsString('<title>Página Raiz do Sistema</title>', $public);
            $dashboard = $this->runPhp('tests/Fixtures/DemoSqliteBoot.php', $host, 'dashboard/', $seed);
            self::assertStringContainsString('href="/admin-paginas/"', $dashboard);
            self::assertStringContainsString('dashboard-tab-widgets', $dashboard);
            self::assertStringContainsString('demo-pages-index', $dashboard);
            self::assertStringContainsString('demo-forms', $dashboard);
        } finally {
            $this->removeFixture($auth);
            $this->removeFixture($workspace);
        }
    }

    /** Quantas migrações do fim da lista o snapshot "antigo" deixa de ter. */
    private const MIGRACOES_DESFEITAS = 3;

    /**
     * Faz o snapshot voltar ao estado anterior às últimas N migrações, de forma durável: o esquema de
     * antes e o de depois vêm de dois bancos vazios migrados pelo próprio Phinx (até a versão-alvo e até
     * o fim), e o snapshot perde exatamente o que as N migrações acrescentaram (tabelas, colunas e
     * índices), sem depender de nomes. Os `down()` não servem: por DEC-136 eles não removem schema.
     *
     * @param list<int> $migrations Versões em ordem.
     */
    private function desfazerUltimasMigracoes(string $snapshot, array $migrations, string $workspace): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo-sqlite-migrations.php';

        self::assertGreaterThan(self::MIGRACOES_DESFEITAS, count($migrations));
        $alvo = $migrations[count($migrations) - self::MIGRACOES_DESFEITAS - 1];
        $antes = $this->esquemaMigrado($workspace . '/schema-antes.sqlite', $alvo);
        $depois = $this->esquemaMigrado($workspace . '/schema-depois.sqlite', null);
        $q = static fn(string $nome): string => '"' . str_replace('"', '""', $nome) . '"';

        $db = demo_sqlite_abrir($snapshot);
        foreach (array_diff_key($depois['indices'], $antes['indices']) as $indice => $_) {
            $db->exec('DROP INDEX IF EXISTS ' . $q($indice));
        }
        $origens = $db->prepare('DELETE FROM demo_resource_origins WHERE table_name = ?');
        foreach ($depois['colunas'] as $tabela => $colunas) {
            if (!isset($antes['colunas'][$tabela])) {
                $db->exec('DROP TABLE IF EXISTS ' . $q($tabela));
                $origens->execute([$tabela]); // um snapshot daquela época também não teria estas origens
                continue;
            }
            foreach (array_diff($colunas, $antes['colunas'][$tabela]) as $coluna) {
                $db->exec('ALTER TABLE ' . $q($tabela) . ' DROP COLUMN ' . $q($coluna));
            }
        }
        $db->exec('DELETE FROM phinxlog WHERE version > ' . (int)$alvo);
        self::assertSame(
            array_slice($migrations, 0, count($migrations) - self::MIGRACOES_DESFEITAS),
            array_map('intval', $db->query('SELECT version FROM phinxlog ORDER BY version')->fetchAll(PDO::FETCH_COLUMN))
        );
        $db = null;
    }

    /**
     * Migra um SQLite vazio até `$alvo` (null = todas) e devolve tabelas => colunas e índices => tabela.
     *
     * @return array{colunas: array<string, list<string>>, indices: array<string, string>}
     */
    private function esquemaMigrado(string $caminho, ?int $alvo): array
    {
        $pdo = demo_sqlite_abrir($caminho);
        banco_sqlite_registrar_funcoes($pdo);
        $options = ['adapter' => 'sqlite', 'connection' => $pdo, 'version_order' => 'creation'];
        $config = new \Phinx\Config\Config([
            'paths' => ['migrations' => CONN2FLOW_GESTOR_ROOT . '/db/migrations'],
            'environments' => ['default_environment' => 'demo', 'demo' => $options],
        ]);
        $manager = new \Phinx\Migration\Manager($config, new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput());
        $manager->getEnvironment('demo')->setAdapter(new \Conn2Flow\Cli\Support\DemoSqlitePhinxAdapter($options));
        $manager->migrate('demo', $alvo);

        $esquema = ['colunas' => [], 'indices' => []];
        $tabelas = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name != 'phinxlog'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tabelas as $tabela) {
            $esquema['colunas'][$tabela] = array_column($pdo->query('PRAGMA table_info("' . str_replace('"', '""', $tabela) . '")')->fetchAll(PDO::FETCH_ASSOC), 'name');
        }
        foreach ($pdo->query("SELECT name, tbl_name FROM sqlite_master WHERE type='index' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $indice) {
            $esquema['indices'][$indice['name']] = $indice['tbl_name'];
        }
        $pdo = null;

        return $esquema;
    }

    private function runPhp(string ...$arguments): string
    {
        $errorLog = tmpfile();
        self::assertIsResource($errorLog);
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $errorLog], $pipes, CONN2FLOW_ROOT);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($process);
        rewind($errorLog);
        $stderr = stream_get_contents($errorLog);
        fclose($errorLog);
        self::assertSame(0, $exit, (string)$stderr);
        self::assertSame('', $stderr);
        return $stdout;
    }

    private function removeFixture(string $directory): void
    {
        if (!is_dir($directory)) return;
        $parent = realpath(dirname($directory));
        self::assertSame($parent . DIRECTORY_SEPARATOR . basename($directory), realpath($directory));
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }
}

<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** Exercise all three real UPDATE paths; adapt only MySQL schema discovery for SQLite. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PreservacaoDatasReq345Test extends TestCase
{
    public static function scenarios(): iterable
    {
        foreach (['pk', 'natural_key', 'fallback'] as $path) {
            yield "$path omitted" => [$path, null];
            yield "$path explicit unchanged" => [$path, '2020-02-03 10:11:12'];
            yield "$path explicit changed" => [$path, '2021-04-05 12:13:14'];
        }
    }

    #[DataProvider('scenarios')]
    public function testDeployPreservesOrAppliesDeclaredDate(string $path, ?string $declared): void
    {
        define('SDD_NO_AUTORUN', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/atualizacoes/atualizacoes-banco-de-dados.php';
        $dir = sys_get_temp_dir() . '/req345-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $previousDir = $GLOBALS['DB_DATA_DIR'];
        $previousOptions = $GLOBALS['CLI_OPTS'] ?? null;
        $table = $path === 'fallback' ? 'paginas' : 'req345_dates';
        $pk = $path === 'fallback' ? 'id_paginas' : 'id_req345_dates';
        file_put_contents($dir . '/schema-metadata.json', json_encode(['tables' => [$table => [
            'nome' => $table, 'id' => 'id', 'id_numerico' => $pk,
            'strategy' => $path === 'pk' ? 'pk' : 'natural_key',
            'natural_key_columns' => ['language', 'modulo', 'id'],
            'preserve_on_user_modified' => [], 'insert_only' => false,
        ]]]));
        try {
            $GLOBALS['DB_DATA_DIR'] = $dir . '/';
            $GLOBALS['CLI_OPTS'] = ['orphans-mode' => 'ignore'];
            schemaMetadata(true);
            $pdo = new Req345DatesPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE TABLE $table ($pk INTEGER PRIMARY KEY, id TEXT, language TEXT, modulo TEXT,
                css_precompiled TEXT, versao INTEGER, checksum TEXT, data_criacao TEXT, data_modificacao TEXT,
                linguagem_codigo TEXT)");
            $language = $path === 'fallback' ? '' : 'pt-br';
            // Legacy alias keeps the natural key valid while language='' enters fallback indexing.
            $legacyLanguage = $path === 'fallback' ? 'en' : '';
            $pdo->exec("INSERT INTO $table VALUES (7, 'post', '$language', '', 'old css', 1, 'old hash',
                '2019-01-02 03:04:05', '2020-02-03 10:11:12', '$legacyLanguage')");
            $row = ['id' => 'post', 'language' => 'pt-br', 'modulo' => '',
                'css_precompiled' => 'new css', 'versao' => 2, 'checksum' => 'new hash'];
            if ($path === 'pk') $row[$pk] = 7;
            if ($declared !== null) $row['data_modificacao'] = $declared;
            $expected = $declared ?? '2020-02-03 10:11:12';
            ob_start();
            try {
                $result = sincronizarTabela($pdo, $table, [$row], false);
                self::assertSame(1, $result['updated']);
                self::assertCount(1, $pdo->updates);
                self::assertStringContainsString('`data_modificacao`=:data_modificacao', $pdo->updates[0]);
                $stored = $pdo->query("SELECT * FROM $table")->fetch(PDO::FETCH_ASSOC);
                self::assertSame($expected, $stored['data_modificacao']);
                self::assertSame('2019-01-02 03:04:05', $stored['data_criacao']);
                self::assertSame('new css', $stored['css_precompiled']);
                self::assertSame('new hash', $stored['checksum']);
                self::assertSame(2, (int)$stored['versao']);
                self::assertSame('pt-br', $stored['language']);
                $pdo->updates = [];
                $result = sincronizarTabela($pdo, $table, [$row], false);
                self::assertSame(0, $result['updated'], 'Unchanged payload must not produce UPDATE');
                self::assertSame([], $pdo->updates);
                // A subsequent deployment must preserve the date again.
                $row['versao'] = 3;
                sincronizarTabela($pdo, $table, [$row], false);
                self::assertStringContainsString('`data_modificacao`=:data_modificacao', $pdo->updates[0]);
                self::assertSame($expected, $pdo->query("SELECT data_modificacao FROM $table")->fetchColumn());
            } finally {
                ob_end_clean();
            }
        } finally {
            $GLOBALS['DB_DATA_DIR'] = $previousDir;
            $GLOBALS['CLI_OPTS'] = $previousOptions;
            schemaMetadata(true);
            unlink($dir . '/schema-metadata.json');
            rmdir($dir);
        }
    }

    public function testDynamicResourcesKeepBothDeclaredDates(): void
    {
        define('SDD_NO_AUTORUN', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/atualizacao-dados-recursos.php';
        $row = ['page_id' => 'post', 'publisher_id' => 'artigos',
            'data_criacao' => '2019-01-02 03:04:05', 'data_modificacao' => '2020-02-03 10:11:12'];
        $result = processarRegistroDinamico($row, ['nome' => 'publisher_pages', 'id' => 'page_id'], 'pt-br');
        self::assertSame($row['data_criacao'], $result['data_criacao']);
        self::assertSame($row['data_modificacao'], $result['data_modificacao']);
    }
}

final class Req345DatesPdo extends PDO
{
    public array $updates = [];

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (preg_match('/^SHOW COLUMNS FROM `([a-z0-9_]+)`$/', $query, $matches)) {
            $query = "SELECT name AS Field FROM pragma_table_info('" . $matches[1] . "')";
        }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with($query, 'UPDATE ')) $this->updates[] = $query;
        return parent::prepare($query, $options);
    }
}

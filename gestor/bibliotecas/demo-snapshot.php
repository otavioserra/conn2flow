<?php
declare(strict_types=1);

use Conn2Flow\Cli\Support\DemoSqlitePhinxAdapter;

const DEMO_RESOURCE_ORIGINS_SCHEMA = 'CREATE TABLE demo_resource_origins (table_name TEXT NOT NULL, record_id INTEGER NOT NULL, PRIMARY KEY (table_name, record_id)) WITHOUT ROWID';

function demo_sql_identificador(string $name): string
{
    return '"' . str_replace('"', '""', $name) . '"';
}

function demo_sqlite_abrir(string $path): PDO
{
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    $dsn = 'sqlite:' . $path;
    $pdo = class_exists(Pdo\Sqlite::class) ? new Pdo\Sqlite($dsn, null, null, $options) : new PDO($dsn, null, null, $options);
    $pdo->exec('PRAGMA trusted_schema=OFF');
    return $pdo;
}

function demo_validar_sqlite(PDO $pdo): void
{
    $pages = (int)$pdo->query('PRAGMA page_count')->fetchColumn();
    $pageSize = (int)$pdo->query('PRAGMA page_size')->fetchColumn();
    if ($pages < 1 || $pages * $pageSize > DEMO_SNAPSHOT_MAX_BYTES
        || $pdo->query('PRAGMA integrity_check(1)')->fetchColumn() !== 'ok') {
        throw new UnexpectedValueException('DEMO_SNAPSHOT_INTEGRITY');
    }
}

function demo_schema(PDO $pdo): array
{
    $inspect = $pdo->prepare('SELECT sql FROM sqlite_schema WHERE name = ?');
    foreach (['demo_outbox' => DEMO_OUTBOX_SCHEMA, 'demo_resource_origins' => DEMO_RESOURCE_ORIGINS_SCHEMA] as $table => $expected) {
        $inspect->execute([$table]);
        $actual = $inspect->fetchColumn();
        $inspect->closeCursor();
        if ($actual !== false && $actual !== $expected) throw new UnexpectedValueException('DEMO_SNAPSHOT_SCHEMA');
    }
    return $pdo->query("SELECT type, name, tbl_name, sql FROM sqlite_schema
        WHERE name NOT GLOB 'sqlite_*' AND name NOT IN ('demo_outbox', 'demo_resource_origins')
        ORDER BY type, name")->fetchAll(PDO::FETCH_ASSOC);
}

function demo_assinar_snapshot(string $bytes): string
{
    global $_GESTOR;
    $path = $_GESTOR['openssl-path'] . 'privada.key';
    $key = is_readable($path) ? file_get_contents($path) : false;
    if (!is_string($key) || $key === '') throw new RuntimeException('DEMO_SIGNING_KEY_UNAVAILABLE');
    return hash_hmac('sha256', "conn2flow-demo-v1\0" . ($_SERVER['SERVER_NAME'] ?? '') . "\0" . $bytes, $key);
}

/** Merge official resource records from the newly compiled seed on their canonical keys. */
function demo_sincronizar_recursos(PDO $target, PDO $seed, array $tables): void
{
    demo_mesclar_recursos($target, $tables, static fn(string $table): iterable =>
        $seed->query('SELECT * FROM ' . demo_sql_identificador($table), PDO::FETCH_ASSOC));
}

function demo_mesclar_recursos(PDO $target, array $tables, callable $records): void
{
    $target->exec(str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', DEMO_RESOURCE_ORIGINS_SCHEMA));
    $checkOrigin = $target->prepare('SELECT 1 FROM demo_resource_origins WHERE table_name=? AND record_id=?');
    $registerOrigin = $target->prepare('INSERT INTO demo_resource_origins (table_name, record_id) VALUES (?, ?)');
    foreach ($tables as $table => $metadata) {
        $quoted = demo_sql_identificador($table);
        $pk = demo_sql_identificador($metadata['id_numerico']);
        $columns = array_column($target->query("PRAGMA table_info($quoted)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        $natural = array_values(array_intersect($metadata['natural_key_columns'] ?: [$metadata['id']], $columns));
        if (!$natural) throw new UnexpectedValueException('DEMO_RESOURCE_KEY_INVALID');
        $match = implode(' AND ', array_map(
            static fn(string $column): string => demo_sql_identificador($column) . ' IS ?',
            $natural
        ));
        $find = $target->prepare("SELECT * FROM $quoted WHERE $match");
        foreach ($records($table) as $row) {
            $keys = array_map(static fn(string $column) => $row[$column], $natural);
            $find->execute($keys);
            $current = $find->fetch(PDO::FETCH_ASSOC);
            $find->closeCursor();
            if ($current !== false) {
                $checkOrigin->execute([$table, $current[$metadata['id_numerico']]]);
                $registered = $checkOrigin->fetchColumn() !== false;
                $checkOrigin->closeCursor();
                if (!$registered || !empty($current['user_modified']) || $metadata['insert_only']
                    || in_array($current['status'] ?? null, ['E', 'D'], true)) continue;
            }

            $values = $row;
            // Insertions use the target's sequence so numeric IDs claimed by visitors are retained.
            unset($values[$metadata['id_numerico']], $values['user_modified']);
            $columns = array_map(demo_sql_identificador(...), array_keys($values));
            if ($current === false) {
                $placeholders = implode(',', array_fill(0, count($values), '?'));
                $stmt = $target->prepare("INSERT INTO $quoted (" . implode(',', $columns) . ") VALUES ($placeholders)");
                $stmt->execute(array_values($values));
                $recordId = $target->lastInsertId();
                $registerOrigin->execute([$table, $recordId]);
            } else {
                $changed = array_filter($values, static fn($value, $key) => $value !== $current[$key], ARRAY_FILTER_USE_BOTH);
                if (!$changed) continue;
                $assignments = implode(',', array_map(
                    static fn(string $column): string => demo_sql_identificador($column) . '=?',
                    array_keys($changed)
                ));
                $stmt = $target->prepare("UPDATE $quoted SET $assignments WHERE $pk=?");
                $stmt->execute([...array_values($changed), $current[$metadata['id_numerico']]]);
            }
        }
    }
}

function demo_registrar_origens_semente(PDO $seed, array $tables): void
{
    $seed->exec(DEMO_RESOURCE_ORIGINS_SCHEMA);
    foreach ($tables as $table => $metadata) {
        $name = $seed->quote($table);
        $quoted = demo_sql_identificador($table);
        $pk = demo_sql_identificador($metadata['id_numerico']);
        $seed->exec("INSERT INTO demo_resource_origins SELECT $name, $pk FROM $quoted WHERE $pk IS NOT NULL");
    }
}

/** A disposable copy is migrated and validated before it can replace the active database. */
function demo_migrar_snapshot(string $candidate, string $seedPath, string $root): void
{
    require_once $root . '/bibliotecas/banco-sqlite.php';
    require_once $root . '/bibliotecas/demo-sqlite-migrations.php';
    require_once $root . '/bibliotecas/db-data.php';

    $target = demo_sqlite_abrir($candidate);
    $target->exec('PRAGMA journal_mode=DELETE');
    demo_validar_sqlite($target);
    banco_sqlite_registrar_funcoes($target);
    DemoSqlitePhinxAdapter::migrate($target, $root);

    $seed = demo_sqlite_abrir($seedPath);
    $seed->exec('PRAGMA query_only=ON');
    $target->exec('ATTACH DATABASE ' . $target->quote($seedPath) . ' AS base_demo');
    if ($seed->query("SELECT 1 FROM sqlite_master WHERE name='_c2f_demo_seed_hashes'")->fetchColumn()) {
        $target->exec('CREATE TABLE IF NOT EXISTS _c2f_demo_seed_hashes (tabela TEXT NOT NULL, registro TEXT NOT NULL,
            sha256 TEXT NOT NULL, PRIMARY KEY (tabela, registro))');
        $target->exec('INSERT OR REPLACE INTO _c2f_demo_seed_hashes SELECT * FROM base_demo._c2f_demo_seed_hashes');
    }
    $target->exec('DETACH DATABASE base_demo');
    if (demo_schema($target) !== demo_schema($seed)) throw new UnexpectedValueException('DEMO_SNAPSHOT_SCHEMA');

    $target->beginTransaction();
    $data = db_data_json($root . '/db/data/schema-metadata.json');
    demo_sincronizar_recursos($target, $seed, $data['tables']);
    $target->commit();
    demo_validar_sqlite($target);
}

function demo_exportar_snapshot(string $candidate): string
{
    global $_BANCO;
    $active = $_BANCO['conexao'];
    if ((int)$active->query('PRAGMA page_count')->fetchColumn()
        * (int)$active->query('PRAGMA page_size')->fetchColumn() > DEMO_SNAPSHOT_MAX_BYTES) {
        throw new LengthException('DEMO_SNAPSHOT_SIZE');
    }
    $active->exec('VACUUM INTO ' . $active->quote($candidate));
    $copy = demo_sqlite_abrir($candidate);
    foreach (['sessoes_variaveis', 'sessoes', 'usuarios_tokens'] as $table) {
        $copy->exec('DELETE FROM ' . $table);
    }
    $copy->exec('VACUUM');
    demo_validar_sqlite($copy);
    $bytes = file_get_contents($candidate, false, null, 0, DEMO_SNAPSHOT_MAX_BYTES + 1);
    $gzip = $bytes === false ? false : gzencode($bytes, 4);
    if ($gzip === false || strlen($gzip) > DEMO_SNAPSHOT_MAX_GZIP) throw new LengthException('DEMO_SNAPSHOT_SIZE');
    return $gzip;
}

function demo_gravar_snapshot(string $candidate, string $gzip, string $signature): void
{
    if (strlen($gzip) > DEMO_SNAPSHOT_MAX_GZIP) throw new LengthException('DEMO_SNAPSHOT_SIZE');
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $signature) || !hash_equals(demo_assinar_snapshot($gzip), $signature)) {
        throw new UnexpectedValueException('DEMO_SNAPSHOT_SIGNATURE');
    }
    $bytes = @gzdecode($gzip, DEMO_SNAPSHOT_MAX_BYTES + 1);
    if ($bytes === false || strlen($bytes) > DEMO_SNAPSHOT_MAX_BYTES
        || !str_starts_with($bytes, "SQLite format 3\0")) throw new UnexpectedValueException('DEMO_SNAPSHOT_HEADER');
    if (file_put_contents($candidate, $bytes) !== strlen($bytes)) throw new RuntimeException('DEMO_SNAPSHOT_WRITE');
}

function demo_substituir_snapshot(string $candidate, string $active): void
{
    global $_BANCO;
    // Keep the current browser login and CSRF session. Authentication is never restored from backup.
    $source = $_BANCO['conexao'];
    $target = demo_sqlite_abrir($candidate);
    $target->beginTransaction();
    foreach (['usuarios_tokens', 'sessoes', 'sessoes_variaveis'] as $table) {
        $target->exec('DELETE FROM ' . $table);
        foreach ($source->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $columns = implode(',', array_map(demo_sql_identificador(...), array_keys($row)));
            $params = implode(',', array_fill(0, count($row), '?'));
            $target->prepare("INSERT INTO $table ($columns) VALUES ($params)")->execute(array_values($row));
        }
    }
    $target->commit();
    $source = $target = null;
    banco_fechar_conexao();
    if (!rename($candidate, $active)) throw new RuntimeException('DEMO_SNAPSHOT_REPLACE');
}

function demo_api(array $route): never
{
    global $_GESTOR;
    $operation = $route[2] ?? '';
    $install = demo_wasm_ativo() && $operation === 'install-module' && count($route) === 4
        && preg_match('/\A[a-z0-9-]+\z/D', $route[3]);
    $pacote = in_array($operation, ['package-preview', 'package-export'], true);
    if (!$install && (count($route) !== 3 || !in_array($operation, ['export-snapshot', 'restore-snapshot', 'reset', 'package-preview', 'package-export'], true))) {
        demo_responder(404);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        demo_responder(405);
    }
    if (!gestor_permissao_token() || (int)($_GESTOR['usuario-id'] ?? 0) !== 1) demo_responder(403);
    if (!gestor_csrf_validar(seguranca_csrf_token_requisicao())) gestor_csrf_resposta_invalida();
    if (!hash_equals($_GESTOR['demo-geracao'], (string)($_SERVER['HTTP_X_DEMO_GENERATION'] ?? ''))) demo_responder(409);
    if ($install) {
        header('X-C2F-Demo-Install: ' . $route[3]);
        demo_responder(204);
    }
    if ($pacote) {
        require_once __DIR__ . '/demo-pacote.php';
        demo_pacote_exportacao_http($operation);
    }

    $base = $_GESTOR['demo-base'];
    if ($operation === 'restore-snapshot' && is_file($base . '.ready')) demo_responder(409);
    $candidate = $base . '.candidate';
    $status = 204;
    $gzip = null;
    $signature = null;
    try {
        demo_remover_arquivos($candidate);
        if ($operation === 'export-snapshot') {
            $gzip = demo_exportar_snapshot($candidate);
            $signature = demo_assinar_snapshot($gzip);
            $status = 200;
        } else {
            if ($operation === 'restore-snapshot') {
                $body = file_get_contents('php://input', false, null, 0, DEMO_SNAPSHOT_MAX_GZIP + 1);
                demo_gravar_snapshot($candidate, (string)$body, (string)($_SERVER['HTTP_X_DEMO_SIGNATURE'] ?? ''));
                demo_migrar_snapshot($candidate, $_GESTOR['demo-seed'], rtrim($_GESTOR['ROOT_PATH'], '/\\'));
            } elseif (!copy($_GESTOR['demo-seed'], $candidate)) {
                throw new RuntimeException('DEMO_RESET_COPY');
            }
            demo_substituir_snapshot($candidate, $base . '.sqlite');
            if ($operation === 'reset') demo_remover_arquivos($base . '.uploads');
        }
        touch($base . '.ready');
    } catch (LengthException) {
        $status = 413;
    } catch (UnexpectedValueException $error) {
        $status = 422;
    } catch (Throwable $error) {
        error_log('Conn2Flow Demo snapshot: ' . $error->getMessage());
        $status = 503;
    } finally {
        demo_remover_arquivos($candidate);
    }

    if ($status !== 200) demo_responder($status);
    header('Cache-Control: private, no-store');
    header('Content-Type: application/gzip');
    header('X-Demo-Signature: ' . $signature);
    header('Content-Length: ' . strlen($gzip));
    echo $gzip;
    exit;
}

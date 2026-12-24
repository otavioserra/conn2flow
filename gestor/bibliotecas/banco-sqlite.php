<?php
declare(strict_types=1);

function banco_sqlite_conectar(string $arquivo): PDO
{
    if ($arquivo === '') {
        throw new InvalidArgumentException('SQLITE_DATABASE_PATH_REQUIRED');
    }

    $dsn = 'sqlite:' . $arquivo;
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    $pdo = class_exists(Pdo\Sqlite::class) ? new Pdo\Sqlite($dsn, null, null, $options) : new PDO($dsn, null, null, $options);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = OFF');
    if ($arquivo !== ':memory:' && !(defined('C2F_DEMO_WASM') && C2F_DEMO_WASM === true)) {
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    banco_sqlite_registrar_funcoes($pdo);
    return $pdo;
}

function banco_sqlite_registrar_funcoes(PDO $pdo): void
{
    $modern = $pdo instanceof Pdo\Sqlite;
    $registrar = $modern ? $pdo->createFunction(...) : $pdo->sqliteCreateFunction(...);
    $deterministic = $modern ? Pdo\Sqlite::DETERMINISTIC : PDO::SQLITE_DETERMINISTIC;

    // As funções de data devem ser avaliadas em cada execução da consulta.
    $registrar('NOW', static fn(): string => date('Y-m-d H:i:s'), 0);
    $registrar('CURDATE', static fn(): string => date('Y-m-d'), 0);
    $registrar('FROM_UNIXTIME', static fn($epoch): ?string => $epoch === null ? null : date('Y-m-d H:i:s', (int)$epoch), 1);
    $registrar('JSON_VALID', static function ($json): int {
        if ($json === null) return 0;
        json_decode((string)$json, true);
        return (int)(json_last_error() === JSON_ERROR_NONE);
    }, 1, $deterministic);
    $registrar('JSON_MERGE_PATCH', static function ($target, $patch): ?string {
        if ($target === null || $patch === null) return null;

        $merged = banco_sqlite_merge_patch(
            banco_sqlite_json_preservar_tokens((string)$target),
            banco_sqlite_json_preservar_tokens((string)$patch)
        );
        $encoded = json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return preg_replace_callback('~"(?:[^"\\\\]++|\\\\.)*+"~', static function (array $token): string {
            return $token[0][1] === 'n' ? substr($token[0], 2, -1) : '"' . substr($token[0], 2);
        }, $encoded) ?? throw new JsonException('SQLITE_JSON_ENCODE_FAILED');
    }, 2, $deterministic);
}

/**
 * Protege números contra conversão para float e mantém qualquer chave em stdClass.
 * Números recebem prefixo n e strings (incluindo chaves) recebem prefixo s.
 */
function banco_sqlite_json_preservar_tokens(string $json): mixed
{
    json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    $normalized = preg_replace_callback(
        '~"(?:[^"\\\\]++|\\\\.)*+"|-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?~',
        static fn(array $token): string => $token[0][0] === '"' ? '"s' . substr($token[0], 1) : '"n' . $token[0] . '"',
        $json
    ) ?? throw new JsonException('SQLITE_JSON_DECODE_FAILED');
    return json_decode($normalized, false, 512, JSON_THROW_ON_ERROR);
}

/** RFC 7396. Objetos são combinados recursivamente. Arrays são substituídos. */
function banco_sqlite_merge_patch(mixed $target, mixed $patch): mixed
{
    if (!$patch instanceof stdClass) return $patch;
    if (!$target instanceof stdClass) $target = new stdClass();

    foreach ($patch as $key => $value) {
        if ($value === null) {
            unset($target->{$key});
        } else {
            $target->{$key} = banco_sqlite_merge_patch($target->{$key} ?? null, $value);
        }
    }
    return $target;
}

function banco_sqlite_dialeto(string $sql): string
{
    if (preg_match("~^\s*SHOW\s+TABLES(?:\s+LIKE\s+('(?:[^']|'')*'))?\s*;?\s*$~iD", $sql, $match)) {
        $where = isset($match[1]) ? ' AND name LIKE ' . $match[1] : '';
        return "SELECT name FROM sqlite_master WHERE type='table' AND name NOT GLOB 'sqlite_*'$where ORDER BY name";
    }

    if (preg_match("~^\s*SHOW\s+COLUMNS\s+FROM\s+(?:\x60([a-z0-9_]+)\x60|([a-z0-9_]+))(?:\s+LIKE\s+('(?:[^']|'')*'))?\s*;?\s*$~iD", $sql, $match)) {
        $table = $match[1] !== '' ? $match[1] : $match[2];
        $where = isset($match[3]) ? ' WHERE name LIKE ' . $match[3] : '';
        return "SELECT name AS Field, type AS Type, CASE WHEN [notnull] OR pk THEN 'NO' ELSE 'YES' END AS [Null],
                CASE WHEN pk THEN 'PRI' ELSE '' END AS [Key], dflt_value AS [Default], '' AS Extra
                FROM pragma_table_info('$table')$where ORDER BY cid";
    }

    return stripos($sql, 'DUPLICATE') === false ? $sql : banco_sqlite_upsert($sql);
}

/**
 * Traduz `INSERT INTO tabela (...) VALUES ... ON DUPLICATE KEY UPDATE ...` para o upsert do SQLite (3.35 ou mais novo).
 * Sem alvo no ON CONFLICT, vale para qualquer chave primária ou única da tabela, como no MySQL. Literais não mudam.
 * Diferença: o SQLite calcula todas as atribuições com os valores antigos; o MySQL, em ordem (em `n=n+1, m=n`, `m` recebe
 * o `n` já somado só no MySQL). Nenhum uso atual depende disso.
 * O que não for reconhecido por inteiro volta intacto e o SQLite recusa, em vez de gravar algo diferente do pedido.
 */
function banco_sqlite_upsert(string $sql): string
{
    if (!preg_match('~^\s*INSERT\s+INTO\s+[\w\x60"]+\s*(?:\([^()\']*\)\s*)?VALUES\b~i', $sql)) return $sql;

    $clausulas = 0;
    $seguro = true;
    $traduzido = preg_replace_callback(
        '~\'(?:[^\']++|\'\')*+\'|"(?:[^"]++|"")*+"|\bVALUES\s*\(\s*(\x60?)(\w+)\1\s*\)|\x60[^\x60]*+\x60'
            . '|\bON\s+DUPLICATE\s+KEY\s+UPDATE\b|\bVALUES\b|[\'"\x60;#]|--|/\*~i',
        static function (array $token) use (&$clausulas, &$seguro): string {
            $texto = $token[0];
            if (isset($token[2])) return $clausulas > 0 ? 'excluded."' . $token[2] . '"' : $texto;
            if (strncasecmp($texto, 'ON', 2) === 0) {
                $clausulas++;
                return 'ON CONFLICT DO UPDATE SET';
            }
            // Aspa sem par, comentário, fim de instrução ou VALUES() que não seja de uma coluna.
            if (strlen($texto) === 1 || $texto === '--' || $texto === '/*'
                || ($clausulas > 0 && strcasecmp($texto, 'VALUES') === 0)) $seguro = false;
            return $texto;
        },
        $sql
    );
    return $traduzido !== null && $seguro && $clausulas === 1 ? $traduzido : $sql;
}

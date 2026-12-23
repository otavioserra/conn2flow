<?php
declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

final class DemoSqliteBuilder
{
    public function __construct(private readonly string $gestorPath)
    {
    }

    public function build(string $output, string $language): array
    {
        $root = $this->gestorPath;
        require_once $root . '/vendor/autoload.php';
        require_once $root . '/bibliotecas/banco-sqlite.php';
        require_once $root . '/bibliotecas/db-data.php';
        require_once $root . '/bibliotecas/demo-snapshot.php';
        require_once $root . '/bibliotecas/demo-pacote.php';
        require_once $root . '/bibliotecas/administracao-vinculo.php';

        $data = $root . '/db/data';
        $metadata = db_data_json($data . '/schema-metadata.json');
        $timestamp = DateTimeImmutable::createFromFormat(DATE_ATOM, $metadata['generated_at'] ?? '');
        if ($timestamp === false) throw new RuntimeException('SQLITE_SEED_RESOURCE_TIMESTAMP_INVALID');
        $timestamp = $timestamp->setTimezone(new DateTimeZone('UTC'));
        $date = $timestamp->format('Y-m-d H:i:s');

        $pdo = banco_sqlite_conectar(':memory:');
        DemoSqlitePhinxAdapter::migrate($pdo, $root);
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE phinxlog SET start_time = ?, end_time = ?')->execute([$date, $date]);
        $tables = db_data_list_tables($data);
        foreach ($tables as $table) {
            if (!isset($metadata['tables'][$table])) {
                throw new RuntimeException("SQLITE_SEED_RESOURCE_UNREGISTERED: $table");
            }
            $this->insertResources($pdo, $table, db_data_read_table($table, $data), $date);
        }
        demo_registrar_origens_semente($pdo, array_intersect_key($metadata['tables'], array_fill_keys($tables, true)));
        \DemoPacote::registrarSemente($pdo);
        $this->provisionAdmin($pdo, $language, $date);
        $this->provisionAdminLink($pdo, $timestamp->getTimestamp());
        $pdo->commit();
        $pdo->exec('VACUUM INTO ' . $pdo->quote($output));

        $bytes = file_get_contents($output);
        if ($bytes === false || $bytes === '') throw new RuntimeException('SQLITE_SEED_READ_FAILED');
        $gzip = gzencode($bytes);
        if ($gzip === false) throw new RuntimeException('SQLITE_SEED_GZIP_FAILED');
        $config = file_get_contents($root . '/config.php');
        if ($config === false || !preg_match('/\$_GESTOR\[\x27versao\x27\]\s*=\s*\x27([^\x27]+)\x27/', $config, $version)) {
            throw new RuntimeException('SQLITE_SEED_CORE_VERSION_MISSING');
        }

        return [
            'core_version' => $version[1],
            'language' => $language,
            'sha256' => hash('sha256', $bytes),
            'size_bytes' => strlen($bytes),
            'gzip_size_bytes' => strlen($gzip),
            'timestamp' => $timestamp->format(DATE_ATOM),
        ];
    }

    private function insertResources(PDO $pdo, string $table, array $rows, string $date): void
    {
        $schema = $pdo->query('PRAGMA table_info(' . self::identifier($table) . ')')->fetchAll(PDO::FETCH_ASSOC);
        if (!$schema) throw new RuntimeException("SQLITE_SEED_TABLE_MISSING: $table");
        $columns = array_fill_keys(array_column($schema, 'name'), true);
        $dates = array_fill_keys(array_column(array_filter(
            $schema,
            static fn(array $col): bool => strcasecmp((string)$col['dflt_value'], 'CURRENT_TIMESTAMP') === 0
        ), 'name'), $date);

        $statements = [];
        foreach ($rows as $row) {
            $row = db_data_prepare_row($table, $row);
            // O importador do Core também exclui metadados sem coluna na tabela de destino.
            $row = array_intersect_key($row, $columns) + $dates;
            $fields = array_keys($row);
            $key = implode(',', $fields);
            $quoted = implode(',', array_map(self::identifier(...), $fields));
            $params = implode(',', array_fill(0, count($fields), '?'));
            $statements[$key] ??= $pdo->prepare('INSERT INTO ' . self::identifier($table) . " ($quoted) VALUES ($params)");
            $stmt = $statements[$key];
            foreach (array_values($row) as $index => $value) {
                $type = match (true) {
                    $value === null => PDO::PARAM_NULL,
                    is_bool($value), is_int($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                };
                if (is_array($value)) $value = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $stmt->bindValue($index + 1, $value, $type);
            }
            $stmt->execute();
        }
    }

    private function provisionAdmin(PDO $pdo, string $language, string $date): void
    {
        $query = $pdo->prepare("SELECT id_usuarios_perfis FROM usuarios_perfis
            WHERE id = 'administradores' AND language = ? AND status = 'A'");
        $query->execute([$language]);
        $profile = $query->fetchColumn();
        $query->closeCursor();
        if (!$profile) throw new RuntimeException("SQLITE_SEED_ADMIN_PROFILE_MISSING: $language");

        // A identidade vem de UsuariosData. O perfil e a credencial são próprios da instalação Demo.
        $update = $pdo->prepare("UPDATE usuarios SET id_usuarios = 1, id_usuarios_perfis = ?, senha = NULL
            WHERE id = 'administrador' AND status = 'A'");
        $update->execute([$profile]);
        if ($update->rowCount() !== 1) throw new RuntimeException('SQLITE_SEED_ADMIN_MISSING');

        $pdo->exec('CREATE TABLE demo_seed (id_usuarios INTEGER PRIMARY KEY CHECK (id_usuarios = 1), language TEXT NOT NULL)');
        $pdo->prepare('INSERT INTO demo_seed (id_usuarios, language) VALUES (1, ?)')->execute([$language]);

        $widgets = [];
        // Instâncias do Dashboard apontam para registros já importados do Sistema de Recursos.
        foreach (['pages-index' => 'pages_index', 'forms' => 'forms'] as $widget => $table) {
            $select = $pdo->prepare("SELECT w.id, w.name, r.id AS registro_id
                FROM widgets w JOIN $table r ON r.language = w.language
                WHERE w.id = ? AND w.language = ? AND w.status = 'A' AND r.status = 'A'
                ORDER BY r.id LIMIT 1");
            $select->execute([$widget, $language]);
            $item = $select->fetch(PDO::FETCH_ASSOC);
            if ($item === false) throw new RuntimeException("SQLITE_SEED_DASHBOARD_WIDGET_MISSING: $widget");
            $widgets[] = $item + ['instance_id' => 'demo-' . $widget, 'width' => 12];
        }
        $layout = json_encode(['primeiro' => true, 'widgets' => $widgets], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $pdo->prepare("INSERT INTO dashboard_layouts (perfil, layout, id_usuarios, data_criacao, data_modificacao)
            VALUES ('administradores', ?, 1, ?, ?)")->execute([$layout, $date, $date]);
    }

    /** REQ-376: vínculo do administrador da Demo. Identificador e data saem da semente, para o arquivo ser sempre igual. */
    private function provisionAdminLink(PDO $pdo, int $timestamp): void
    {
        $link = admin_vinculo_linha([
            'uid' => substr(hash('sha256', 'demo-administracao|' . $timestamp), 0, 32),
            'id_usuarios' => 1,
            'instalacao_id' => ADMIN_DEMO_INSTALACAO,
            'origem' => 'demo',
            'motivo' => 'Administrador da demonstração',
            'criado_em' => $timestamp,
        ], ADMIN_DEMO_SEGREDO);
        $columns = array_keys($link);
        $pdo->prepare('INSERT INTO ' . ADMIN_TABELA . ' (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($link);
    }

    private static function identifier(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }
}

<?php
declare(strict_types=1);

define('C2F_DEMO_WASM', true);
$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
require_once $root . '/bibliotecas/demo.php';
require_once $root . '/bibliotecas/demo-snapshot.php';
require_once __DIR__ . '/DemoSqlitePhinxAdapter.php';
require_once $root . '/bibliotecas/db-data.php';

$operation = $_SERVER['C2F_DEMO_MAINTENANCE'];
if ($operation === 'upgrade') {
    demo_migrar_snapshot('/demo/visitor.sqlite', __DIR__ . '/seed.sqlite', $root);
} elseif ($operation === 'module') {
    $slug = $_SERVER['C2F_DEMO_MODULE'];
    if (!preg_match('/\A[a-z0-9-]+\z/D', $slug)) throw new RuntimeException('DEMO_WASM_MODULE');
    $tables = db_data_json($root . '/db/data/schema-metadata.json')['tables'];
    $data = db_data_json(__DIR__ . '/modules/' . $slug . '.json');
    $pdo = demo_sqlite_abrir('/demo/visitor.sqlite');
    $pdo->beginTransaction();
    demo_mesclar_recursos($pdo, array_intersect_key($tables, $data), static fn(string $table): iterable => $data[$table]);
    $pdo->commit();
    demo_validar_sqlite($pdo);
} else {
    throw new RuntimeException('DEMO_WASM_MAINTENANCE');
}
echo 'ok';

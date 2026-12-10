<?php
declare(strict_types=1);

// One-off recovery explicitly authorized by REQ-345. No resource/content synchronization.
umask(0077);
$dir = '/root/req-345-transformamp-datas/';
$apply = ($argv[1] ?? '') === '--apply';
$pdo = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=transformamp_site;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'transformamp_site') throw new RuntimeException('Wrong database');
$source = json_decode(file_get_contents($dir . 'source-map.json'), true, 512, JSON_THROW_ON_ERROR);
$sourceIndex = [];
$key = static fn(array $r): string => json_encode([$r['id'], $r['publisher_id'], $r['language']]);
foreach ($source['paginas'] as $r) {
    $k = $key($r);
    if (isset($sourceIndex[$k])) throw new RuntimeException('Duplicate source key');
    $sourceIndex[$k] = $r;
}
$checksums = static function () use ($pdo): array {
    $out = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        if ($table === 'paginas') continue;
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) throw new RuntimeException('Invalid table');
        $out[$table] = $pdo->query("CHECKSUM TABLE `$table`")->fetch(PDO::FETCH_ASSOC)['Checksum'];
    }
    return $out;
};
$beforeChecksums = $checksums();
$pdo->beginTransaction();
try {
    $before = $pdo->query('SELECT * FROM paginas ORDER BY id_paginas FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
    $publisherBefore = $pdo->query('SELECT * FROM publisher_pages ORDER BY id_publisher_pages FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
    $plan = [];
    $missing = [];
    $cross = ['fields_date_present' => 0, 'fields_date_matches_creation_day' => 0, 'creation_different_from_backup' => 0];
    $publisherIndex = [];
    foreach ($publisherBefore as $r) $publisherIndex[json_encode([$r['page_id'], $r['publisher_id'], $r['language']])] = $r;
    foreach ($before as $r) {
        if (!in_array($r['publisher_id'], ['noticias', 'artigos', 'notas'], true)) continue;
        if ($r['data_criacao'] >= '2026-12-10 08:34:00') continue;
        if ($r['data_modificacao'] < '2026-12-10 08:34:00' || $r['data_modificacao'] >= '2026-12-10 08:35:00') continue;
        $old = $sourceIndex[$key($r)] ?? null;
        if (!$old) { $missing[] = $r['id_paginas']; continue; }
        if ($old['data_modificacao'] >= '2026-12-10 08:34:00') throw new RuntimeException('Invalid source timestamp');
        if ($old['data_criacao'] !== $r['data_criacao']) $cross['creation_different_from_backup']++;
        $pp = $publisherIndex[$key($r)] ?? null;
        if (!$pp) throw new RuntimeException('Missing publication relation');
        $fields = json_decode($pp['fields_values'] ?? '{}', true);
        if (is_array($fields) && array_is_list($fields)) $fields = array_column($fields, 'value', 'id');
        $date = $fields['data_publicacao'] ?? null;
        if ($date) {
            $cross['fields_date_present']++;
            if ($date === date('d/m/Y', strtotime($r['data_criacao']))) $cross['fields_date_matches_creation_day']++;
        }
        $plan[] = ['pk' => $r['id_paginas'], 'publisher' => $r['publisher_id'], 'old' => $r['data_modificacao'],
            'new' => $old['data_modificacao'], 'creation' => $r['data_criacao']];
    }
    if ($missing) throw new RuntimeException('Source missing affected publications: ' . count($missing));
    $report = ['apply' => $apply, 'source' => 'Hestia 2026-12-10 05:14:27', 'planned' => count($plan),
        'by_publisher' => array_count_values(array_column($plan, 'publisher')), 'cross_check' => $cross];
    file_put_contents($dir . ($apply ? 'applied-plan.json' : 'dry-plan.json'), json_encode($plan, JSON_PRETTY_PRINT));
    if ($apply) {
        if (!$plan) throw new RuntimeException('Empty plan');
        $expected = $before;
        $byPk = array_column($plan, null, 'pk');
        $stmt = $pdo->prepare('UPDATE paginas SET data_criacao=:creation, data_modificacao=:new WHERE id_paginas=:pk AND data_modificacao=:old AND publisher_id=:publisher');
        foreach ($plan as $r) {
            $stmt->execute($r);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Optimistic update failed');
        }
        foreach ($expected as &$r) if (isset($byPk[$r['id_paginas']])) $r['data_modificacao'] = $byPk[$r['id_paginas']]['new'];
        unset($r);
        $after = $pdo->query('SELECT * FROM paginas ORDER BY id_paginas')->fetchAll(PDO::FETCH_ASSOC);
        if ($after !== $expected) throw new RuntimeException('Unexpected page changes; rolling back');
        if ($publisherBefore !== $pdo->query('SELECT * FROM publisher_pages ORDER BY id_publisher_pages')->fetchAll(PDO::FETCH_ASSOC)) throw new RuntimeException('Publisher content changed');
        $report['all_page_columns_verified'] = true;
        $report['publisher_pages_identical'] = true;
        $pdo->commit();
        $afterChecksums = $checksums();
        $report['other_tables'] = count($beforeChecksums);
        $report['other_tables_checksum_changes'] = array_keys(array_diff_assoc($beforeChecksums, $afterChecksums));
        $report['remaining_incident_dates'] = (int)$pdo->query("SELECT COUNT(*) FROM paginas WHERE publisher_id IN ('noticias','artigos','notas') AND data_modificacao >= '2026-12-10 08:34:00' AND data_modificacao < '2026-12-10 08:35:00'")->fetchColumn();
        file_put_contents($dir . 'restore-report.json', json_encode($report, JSON_PRETTY_PRINT));
    } else {
        $pdo->rollBack();
    }
    echo json_encode($report, JSON_PRETTY_PRINT), PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}

<?php
// REQ-266 diagnóstico (somente leitura): hidratação de um hooks-config-planos.php sobre o banco real do Lab.
// Uso: php diag266.php <.env> <ecommerce-product-gateways.php> <hooks.php>
declare(strict_types=1);
[$_, $envPath, $ecommerce, $hooks] = $argv;
$env = [];
foreach (file($envPath) as $l) if (preg_match("/^(DB_[A-Z]+)=['\"]?(.*?)['\"]?\s*$/", $l, $m)) $env[$m[1]] = $m[2];
$GLOBALS['_GESTOR'] = [];
$GLOBALS['PDO'] = new PDO('mysql:host=' . ($env['DB_HOST'] ?: 'localhost') . ';dbname=' . $env['DB_DATABASE'] . ';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$GLOBALS['N'] = 0;
function gestor_incluir_biblioteca($n) {}
function banco_escape_field($s) { return substr($GLOBALS['PDO']->quote((string)$s), 1, -1); }
function banco_query($sql) { $GLOBALS['N']++; return $GLOBALS['PDO']->query($sql); }
function banco_fetch_assoc($r) { return $r->fetch(PDO::FETCH_ASSOC) ?: null; }
function banco_select($p) {
    $campos = is_array($p['campos']) ? implode(',', $p['campos']) : $p['campos'];
    $res = banco_query('SELECT ' . $campos . ' FROM ' . $p['tabela'] . (isset($p['extra']) ? ' ' . $p['extra'] : ''));
    $nomes = explode(',', $campos); $rows = [];
    while ($l = $res->fetch(PDO::FETCH_NUM)) { $row = []; foreach ($nomes as $i => $n) $row[$n] = $l[$i]; if (!empty($p['unico'])) return $row; $rows[] = $row; }
    return $rows ?: null;
}
function banco_tabelas_lista() { $GLOBALS['N']++; return $GLOBALS['PDO']->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); }
function banco_campo_existe($c, $t) { static $k = []; if (!isset($k[$t])) { $GLOBALS['N']++; $k[$t] = $GLOBALS['PDO']->query('SHOW COLUMNS FROM ' . $t)->fetchAll(PDO::FETCH_COLUMN); } return in_array($c, $k[$t], true); }
require $ecommerce;
require $hooks;
$config = ['resources' => ['pt-br' => [], 'en' => [], 'es' => []]];
subscriptions_hidratar_config_bd($config);
echo json_encode(['consultas' => $GLOBALS['N'], 'config' => $config], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";

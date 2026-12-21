<?php
declare(strict_types=1);

/**
 * REQ-373: sincronizador real (comparacaoDados) sobre o SQLite de fixture, no lugar da conexão MySQL.
 * php sincronizar.php <raiz do repositório> <banco.sqlite> <pasta db/data> <projeto ou ''>
 */
[, $raiz, $arquivo, $dados, $projeto] = $argv;
$argv = [$argv[0]];
define('SDD_NO_AUTORUN', true);
require $raiz . '/gestor/vendor/autoload.php';
require $raiz . '/gestor/bibliotecas/banco-sqlite.php';
class Req373PdoSincronizacao extends PDO
{
    public function query(string $sql, ?int $modo = null, mixed ...$args): PDOStatement|false { return parent::query(banco_sqlite_dialeto($sql), $modo, ...$args); }
}
$pdo = new Req373PdoSincronizacao('sqlite:' . $arquivo, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
require $raiz . '/gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php';
$GLOBALS['DB_DATA_DIR'] = rtrim($dados, '/') . '/';
// Só as tabelas de recurso, que são as da prova. Sem a passada de retirada, que gravaria manifestos em gestor/installation/.
$GLOBALS['CLI_OPTS'] = ['tables' => 'layouts,paginas,themes,themes_languages', 'orphans-mode' => 'ignore', 'no-resource-removal' => true] + ($projeto !== '' ? ['project' => $projeto] : []);
$GLOBALS['CHECKSUM_CHANGED_TABLES'] = null;
schemaMetadata(true);
$pdo->beginTransaction();
$resumo = comparacaoDados($pdo);
$pdo->commit();
echo '@@' . json_encode($resumo);

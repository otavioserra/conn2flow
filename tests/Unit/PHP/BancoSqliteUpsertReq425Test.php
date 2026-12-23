<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';

/** REQ-425 (BL-118): tradução de ON DUPLICATE KEY UPDATE para SQLite. */
final class BancoSqliteUpsertReq425Test extends TestCase
{
    private array $bancoAnterior;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite required');
        $this->bancoAnterior = $GLOBALS['_BANCO'];
        $GLOBALS['_BANCO'] = ['tipo' => 'sqlite', 'conexao' => banco_sqlite_conectar(':memory:')];
        $GLOBALS['_BANCO']['conexao']->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, a TEXT, b TEXT UNIQUE, n INTEGER DEFAULT 1)');
    }

    protected function tearDown(): void
    {
        if (isset($this->bancoAnterior)) $GLOBALS['_BANCO'] = $this->bancoAnterior;
    }

    private static function linhas(): array
    {
        return $GLOBALS['_BANCO']['conexao']->query('SELECT id, a, b, n FROM t ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    }

    public static function traduzidos(): array
    {
        return [
            'VALUES antes e depois' => ["INSERT INTO t (a, b) VALUES (b, 'k') ON DUPLICATE KEY UPDATE a=VALUES(a)",
                "INSERT INTO t (a, b) VALUES (b, 'k') ON CONFLICT DO UPDATE SET a=excluded.\"a\""],
            'um só valor na lista' => ['INSERT INTO t (n) VALUES (n) ON DUPLICATE KEY UPDATE n=n+1', 'INSERT INTO t (n) VALUES (n) ON CONFLICT DO UPDATE SET n=n+1'],
            'crases, minúsculas e quebra de linha' => ["insert into `t` (`a`)\nvalues ('x') on duplicate  key\nupdate `a`=values( `a` ), n=n+1",
                "insert into `t` (`a`)\nvalues ('x') ON CONFLICT DO UPDATE SET `a`=excluded.\"a\", n=n+1"],
        ];
    }

    #[DataProvider('traduzidos')]
    public function testTraduz(string $mysql, string $sqlite): void
    {
        self::assertSame($sqlite, banco_sqlite_dialeto($mysql));
    }

    public static function intactos(): array
    {
        $upsert = "INSERT INTO t (a, b) VALUES ('x', 'k') ON DUPLICATE KEY UPDATE ";
        return array_map(static fn(string $sql): array => [$sql], [
            'leitura com a cláusula no texto' => "SELECT 'ON DUPLICATE KEY UPDATE a=VALUES(a)' AS a",
            'atualização com a cláusula no texto' => "UPDATE t SET a='ON DUPLICATE KEY UPDATE a=VALUES(a)' WHERE id=1",
            'inserção comum com a cláusula no texto' => "INSERT INTO t (a, b) VALUES ('ON DUPLICATE KEY UPDATE a=VALUES(a)', 'it''s')",
            'nome com duplicate' => 'CREATE TABLE duplicate_key (duplicate TEXT)',
            'aspa sem par' => "INSERT INTO t (a) VALUES ('it\\'s') ON DUPLICATE KEY UPDATE a=VALUES(a)",
            'INSERT ... SELECT' => 'INSERT INTO t (a, b) SELECT a, b FROM t ON DUPLICATE KEY UPDATE a=VALUES(a)',
            'INSERT IGNORE' => "INSERT IGNORE INTO t (a) VALUES ('x') ON DUPLICATE KEY UPDATE a=VALUES(a)",
            'comentário' => $upsert . "a=VALUES(a) -- it's",
            'comentário em bloco' => $upsert . 'a=/* VALUES(b) */VALUES(a)',
            'segunda instrução' => $upsert . 'a=VALUES(a); DELETE FROM t',
            'VALUES de expressão' => $upsert . 'a=VALUES(t.a)',
            'cláusula repetida' => $upsert . 'a=VALUES(a) ON DUPLICATE KEY UPDATE b=VALUES(b)',
        ]);
    }

    #[DataProvider('intactos')]
    public function testSemReconhecimentoSeguroDevolveIntacto(string $sql): void
    {
        self::assertSame($sql, banco_sqlite_dialeto($sql));
    }

    public static function valores(): array
    {
        return array_map(static fn(string $v): array => [$v], [
            'aspas' => "d'água ''dupla'' '",
            'só aspas' => "''''",
            'barra antes da aspa' => "c:\\pasta\\' \\",
            'a própria cláusula' => 'ON DUPLICATE KEY UPDATE a=VALUES(a)',
            'fecha o literal e abre a cláusula' => "x') ON DUPLICATE KEY UPDATE a=VALUES(b) -- ",
            'aspas duplas, crases, comentários' => '{"a":"`VALUES(x)`"} /* # ; -- */',
            'sem aspa, com emoji' => "VALUES(x)\nduplicate 🐘",
            'grande' => str_repeat("x'\\ VALUES(a) ", 100000),
        ]);
    }

    /** O valor passa pelo escape do Core, na inserção e na atualização, e volta byte a byte. */
    #[DataProvider('valores')]
    public function testValorEscapadoVoltaIgual(string $valor): void
    {
        foreach ([$valor . '1', $valor] as $v) {
            self::assertTrue(banco_query("INSERT INTO t (a, b) VALUES ('" . banco_escape_field($v) . "', 'k') ON DUPLICATE KEY UPDATE a=VALUES(a), n=n+1"));
            self::assertSame(1, banco_linhas_afetadas());
        }
        self::assertSame([[1, $valor, 'k', 2]], self::linhas());
    }

    public function testConflitoPelaChavePrimariaOuPelaUnicaEVariasLinhas(): void
    {
        self::assertTrue(banco_query("INSERT INTO t (id, a, b) VALUES (1, 'um', 'k1'), (2, 'dois', 'k2') ON DUPLICATE KEY UPDATE a=VALUES(a)"));
        self::assertTrue(banco_query("INSERT INTO t (id, a, b) VALUES (1, 'pela primária', 'outra'), (9, 'pela única', 'k2'), (3, 'nova', 'k3') ON DUPLICATE KEY UPDATE a=VALUES(a)"));
        self::assertSame([[1, 'pela primária', 'k1', 1], [2, 'pela única', 'k2', 1], [3, 'nova', 'k3', 1]], self::linhas());
    }
}

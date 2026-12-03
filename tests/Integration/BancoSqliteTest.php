<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BancoSqliteTest extends TestCase
{
    private array $previousBank;
    private array $previousGestor;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite required');
        $this->previousBank = $GLOBALS['_BANCO'];
        $this->previousGestor = $GLOBALS['_GESTOR'];
        $GLOBALS['_BANCO'] = ['tipo' => 'sqlite', 'arquivo' => ':memory:'];
    }

    protected function tearDown(): void
    {
        if (isset($this->previousBank)) {
            banco_fechar_conexao();
            $GLOBALS['_BANCO'] = $this->previousBank;
            $GLOBALS['_GESTOR'] = $this->previousGestor;
        }
    }

    public function testCrudIntrospectionAndCursor(): void
    {
        self::assertTrue(banco_query('CREATE TABLE recursos (id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT, detalhe TEXT)'));
        self::assertSame(['recursos'], banco_tabelas_lista());
        self::assertSame(['id', 'nome', 'detalhe'], banco_fields_names('recursos'));
        self::assertNull(banco_fields_names('recursos"; DROP TABLE recursos; --'));
        self::assertTrue(banco_campo_existe('nome', 'recursos'));
        self::assertFalse(banco_campo_existe('outro', 'recursos'));
        self::assertSame(0, banco_row(banco_query('PRAGMA foreign_keys'))[0]);
        self::assertSame(5000, banco_row(banco_query('PRAGMA busy_timeout'))[0]);

        $text = "D'Ávila 🐘 \\ texto";
        $escaped = banco_escape_field($text);
        self::assertStringContainsString("D''", $escaped);
        banco_insert_name([['nome', $escaped, false], ['detalhe', 'NULL', true]], 'recursos');
        self::assertSame(1, banco_linhas_afetadas());
        self::assertSame(1, banco_last_id());
        self::assertSame(1, banco_ultimo_id());
        self::assertSame($text, banco_select(['tabela' => 'recursos', 'campos' => ['nome'], 'unico' => true])['nome']);
        self::assertSame([['nome' => $text]], banco_select_name('nome', 'recursos', ''));
        self::assertSame(['nome' => $text], banco_select_editar('nome', 'recursos', 'WHERE id=1'));

        $result = banco_query('SELECT id, nome, detalhe FROM recursos UNION ALL SELECT id, nome, detalhe FROM recursos
            UNION ALL SELECT id, nome, detalhe FROM recursos');
        self::assertSame(3, banco_num_rows($result));
        self::assertSame(3, banco_num_fields($result));
        self::assertSame('detalhe', banco_field_name($result, 2));
        self::assertSame([1, $text, null], banco_row($result));
        self::assertSame([0 => 1, 'id' => 1, 1 => $text, 'nome' => $text, 2 => null, 'detalhe' => null], banco_row_array($result));
        self::assertSame(['id' => 1, 'nome' => $text, 'detalhe' => null], banco_fetch_assoc($result));
        self::assertNull(banco_fetch_assoc($result));
        self::assertSame('nome', banco_field_name(banco_query('SELECT nome FROM recursos WHERE 1=0'), 0));

        self::assertTrue(banco_update("nome='direto'", 'recursos', 'WHERE id=1'));
        self::assertSame(1, banco_linhas_afetadas());
        banco_update_campo('nome', $text);
        banco_update_executar('recursos', 'WHERE id=1');
        self::assertSame($text, banco_select_editar('nome', 'recursos', 'WHERE id=1')['nome']);
        banco_insert_update(['tabela' => ['nome' => 'recursos', 'id' => 'id'], 'dados' => ['id' => 2, 'nome' => $text]]);
        self::assertSame(2, banco_last_id());
        banco_insert_update(['tabela' => ['nome' => 'recursos', 'id' => 'id'], 'dados' => ['id' => 2, 'nome' => 'editado']]);
        self::assertSame('editado', banco_select_editar('nome', 'recursos', 'WHERE id=2')['nome']);
        banco_delete('recursos', 'WHERE id=2');
        self::assertSame(1, banco_linhas_afetadas());
        banco_delete('recursos', 'WHERE id=2');
        self::assertSame(0, banco_linhas_afetadas());
        banco_fechar_conexao();
        self::assertSame([], banco_tabelas_lista());
    }

    public function testClockAndJsonValidity(): void
    {
        [$now, $date] = banco_row(banco_query('SELECT NOW(), CURDATE()'));
        self::assertLessThanOrEqual(2, abs(time() - strtotime($now)));
        self::assertSame(substr($now, 0, 10), $date);

        foreach (['"D\'Ávila 🐘"', '[]', '{}', 'true', 'null', '42'] as $json) {
            self::assertSame([1], banco_row(banco_query("SELECT JSON_VALID('" . banco_escape_field($json) . "')")));
        }
        self::assertSame([0, 0, 0], banco_row(banco_query("SELECT JSON_VALID('bad'), JSON_VALID(NULL), JSON_VALID('[] trailing')")));
    }

    public function testJsonMergePatchPreservesExactNumbersAndEscapedKeys(): void
    {
        banco_conectar();
        $statement = $GLOBALS['_BANCO']['conexao']->prepare('SELECT JSON_MERGE_PATCH(?, ?)');
        $statement->execute(['{"a":[1000000000000000000001,1e999],"remove":true}', '{"\u0000key":0.1234567890123456789,"remove":null}']);
        self::assertSame('{"a":[1000000000000000000001,1e999],"\u0000key":0.1234567890123456789}', $statement->fetchColumn());
    }

    #[DataProvider('mergeExamples')]
    public function testJsonMergePatch(?string $target, ?string $patch, ?string $expected): void
    {
        banco_conectar();
        $statement = $GLOBALS['_BANCO']['conexao']->prepare('SELECT JSON_MERGE_PATCH(?, ?)');
        $statement->execute([$target, $patch]);
        $result = $statement->fetchColumn();
        if ($expected === null) {
            self::assertNull($result);
        } else {
            self::assertJsonStringEqualsJsonString($expected, $result);
        }
    }

    public static function mergeExamples(): iterable
    {
        yield ['{"a":"b"}', '{"a":"c"}', '{"a":"c"}'];
        yield ['{"a":"b"}', '{"b":"c"}', '{"a":"b","b":"c"}'];
        yield ['{"a":"b"}', '{"a":null}', '{}'];
        yield ['{"a":"b","b":"c"}', '{"a":null}', '{"b":"c"}'];
        yield ['{"a":["b"]}', '{"a":"c"}', '{"a":"c"}'];
        yield ['{"a":"c"}', '{"a":["b"]}', '{"a":["b"]}'];
        yield ['{"a":{"b":"c"}}', '{"a":{"b":"d","c":null}}', '{"a":{"b":"d"}}'];
        yield ['{"a":[{"b":"c"}]}', '{"a":[1]}', '{"a":[1]}'];
        yield ['["a","b"]', '["c","d"]', '["c","d"]'];
        yield ['{"a":"b"}', '["c"]', '["c"]'];
        yield ['{"a":"foo"}', 'null', 'null'];
        yield ['{"a":"foo"}', '"bar"', '"bar"'];
        yield ['{"e":null}', '{"a":1}', '{"e":null,"a":1}'];
        yield ['[1,2]', '{"a":"b","c":null}', '{"a":"b"}'];
        yield ['{}', '{"a":{"bb":{"ccc":null}}}', '{"a":{"bb":{}}}'];
        yield ['{"0":"original"}', '{"0":"D\'Ávila 🐘"}', '{"0":"D\'Ávila 🐘"}'];
        yield [null, '{}', null];
        yield ['{}', null, null];
    }
}

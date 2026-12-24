<?php
declare(strict_types=1);

use Phinx\Db\Adapter\AdapterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// O Phinx vem do vendor do Gestor. Sem isto o teste só passava quando outro arquivo do mesmo processo já o tinha carregado.
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/** REQ-358 (1.3): diff de choque com emoji gravado em `atualizacoes_choques`. */
final class ChoquesUtf8mb4Req358Test extends TestCase
{
    public function testConnectionUsesUtf8mb4WithUtf8Fallback(): void
    {
        $banco = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php');
        self::assertMatchesRegularExpression('/mysqli_set_charset\(\$_BANCO\[\'conexao\'\], "utf8mb4"\)/', $banco);
        self::assertStringContainsString('catch (\mysqli_sql_exception $e)', $banco, 'servidor sem utf8mb4 cai no utf8');
        self::assertDoesNotMatchRegularExpression('/^\s*mysqli_set_charset\(\$_BANCO\[\'conexao\'\], "utf8"\);\s*$/m',
            preg_replace('/try \{.*?\n\t\t\}\s*catch.*?\n\t\t\}/s', '', $banco), 'a conexão não abre mais direto em utf8 (3 bytes)');
    }

    public function testMigrationIsIdempotentAndConvertsOnlyWhatIsNotUtf8mb4(): void
    {
        $arquivo = CONN2FLOW_GESTOR_ROOT . '/db/migrations/20261215120000_ensure_atualizacoes_choques_utf8mb4.php';
        self::assertFileExists($arquivo);
        require_once $arquivo;
        self::assertTrue(class_exists('EnsureAtualizacoesChoquesUtf8mb4', false));
        $fonte = file_get_contents($arquivo);
        self::assertStringContainsString("hasTable('atualizacoes_choques')", $fonte);
        self::assertStringContainsString('information_schema.COLUMNS', $fonte);
        self::assertStringContainsString("CHARACTER_SET_NAME <> 'utf8mb4'", $fonte);
        self::assertStringContainsString('CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $fonte);
        self::assertMatchesRegularExpression('/if \(\$tabelaOk && .*\) return;/', $fonte, 'banco já convertido não roda ALTER');
    }

    /** @return iterable<string, array{string, bool, string, int, int}> */
    public static function estadosDoBanco(): iterable
    {
        yield 'já convertido' => ['mysql', true, 'utf8mb4_unicode_ci', 0, 0];
        yield 'tabela em utf8' => ['mysql', true, 'utf8mb3_general_ci', 0, 1];
        yield 'só a coluna em utf8' => ['mysql', true, 'utf8mb4_unicode_ci', 1, 1];
        yield 'sem a tabela' => ['mysql', false, '', 0, 0];
        yield 'fora do MySQL' => ['sqlite', true, 'utf8mb3_general_ci', 1, 0];
    }

    /** A migration roda de verdade sobre um adaptador simulado; só o ALTER necessário chega ao banco. */
    #[DataProvider('estadosDoBanco')]
    public function testMigrationSoExecutaAlterQuandoPrecisa(string $tipo, bool $existe, string $collation, int $colunas, int $alteracoes): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/db/migrations/20261215120000_ensure_atualizacoes_choques_utf8mb4.php';
        $executados = [];
        $banco = $this->createStub(AdapterInterface::class);
        $banco->method('getAdapterType')->willReturn($tipo);
        $banco->method('hasTable')->willReturn($existe);
        $banco->method('fetchRow')->willReturnCallback(static fn (string $sql): array
            => str_contains($sql, 'information_schema.TABLES') ? ['c' => $collation] : ['n' => $colunas]);
        $banco->method('execute')->willReturnCallback(static function (string $sql) use (&$executados): int {
            $executados[] = $sql;
            return 0;
        });

        (new EnsureAtualizacoesChoquesUtf8mb4('teste', 20261215120000))->setAdapter($banco)->up();

        self::assertSame($alteracoes === 0 ? [] : ['ALTER TABLE `atualizacoes_choques` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'], $executados);
    }
}

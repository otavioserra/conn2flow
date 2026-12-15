<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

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
}

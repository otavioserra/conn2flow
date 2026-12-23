<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-415: o Demo WASM leva o mapa de recursos (`schema-metadata.json`) inteiro. Se a migration que cria uma das
 * tabelas dele ficar fora da allowlist, `demo_mesclar_recursos` recusa a tabela ausente, a atualização é desfeita
 * e o visitante fica preso na versão antiga. As migrations entram juntas e em ordem: o histórico do visitante
 * precisa ser prefixo do novo (`DemoSqlitePhinxAdapter::migrate`).
 */
final class Req415DemoMigracoesTest extends TestCase
{
    public function testAllowlistLevaTodasAsMigrations(): void
    {
        $aprovadas = [];
        foreach (file(CONN2FLOW_ROOT . '/cli/demo-wasm.allowlist', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
            $caminho = explode('  ', $linha, 2)[1];
            if (str_starts_with($caminho, 'db/migrations/')) $aprovadas[] = basename($caminho);
        }
        $migrations = array_map(basename(...), glob(CONN2FLOW_ROOT . '/gestor/db/migrations/*.php'));

        self::assertNotEmpty($migrations);
        self::assertSame([], array_values(array_diff($migrations, $aprovadas)), 'Migrations fora de cli/demo-wasm.allowlist.');
    }
}

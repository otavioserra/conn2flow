<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/administracao-vinculo.php';

/** REQ-376 / BATCH-386: a Demo já sai com o administrador vinculado, e o vínculo dela não vale em mais nenhum lugar. */
final class DemoVinculoReq376Test extends TestCase
{
    public function testVinculoDaDemoSoValeNaDemo(): void
    {
        $pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda5_f_' . bin2hex(random_bytes(6));
        mkdir($pasta);
        $antes = [$_ENV, $GLOBALS['_CONFIG'] ?? null];
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(CONN2FLOW_ROOT . '/cli/c2f.php') . ' demo:build-sqlite ' . escapeshellarg('--output=' . $pasta . '/seed.sqlite') . ' 2>&1', $saida, $codigo);
            self::assertSame(0, $codigo, implode("\n", $saida));
            $pdo = new PDO('sqlite:' . $pasta . '/seed.sqlite');
            $linhas = $pdo->query('SELECT * FROM ' . ADMIN_TABELA)->fetchAll(PDO::FETCH_ASSOC);
            $pdo = null;
            self::assertCount(1, $linhas);
            self::assertSame([1, 'demo', 'ativo', 1], [$linhas[0]['id_usuarios'], $linhas[0]['origem'], $linhas[0]['estado'], $linhas[0]['vigente']]);

            $_ENV['DEMO_MODE'] = 'ephemeral';
            self::assertTrue(admin_lacre_confere($linhas[0], admin_segredo()));
            self::assertSame($linhas[0]['instalacao_id'], admin_instalacao_id());

            // Fora da Demo, nem copiando os valores públicos para a configuração.
            unset($_ENV['DEMO_MODE']);
            $GLOBALS['_CONFIG'] = ['usuario-hash-password' => ADMIN_DEMO_SEGREDO];
            self::assertSame(['', ''], [admin_segredo(), admin_instalacao_id([ADMIN_ENV_INSTALACAO => ADMIN_DEMO_INSTALACAO])]);
            self::assertFalse(admin_lacre_confere($linhas[0], admin_segredo()));
        } finally {
            [$_ENV, $GLOBALS['_CONFIG']] = $antes;
            foreach (glob($pasta . '/*') as $arquivo) unlink($arquivo);
            rmdir($pasta);
        }
    }
}

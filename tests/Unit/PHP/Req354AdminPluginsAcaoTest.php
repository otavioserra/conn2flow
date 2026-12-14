<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-354 / BATCH-364 — admin-plugins: o `case 'acao'` chamava admin_plugins_acao(), removida do
 * módulo, e a rota terminava em Fatal Error. Teste estático (o módulo executa o start ao ser incluído).
 */
final class Req354AdminPluginsAcaoTest extends TestCase
{
    private static function fonte(): string
    {
        return (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-plugins/admin-plugins.php');
    }

    public function testTodoCaseDoDespachoChamaFuncaoDefinidaNoModulo(): void
    {
        $php = self::fonte();
        preg_match_all("/case\s+'[^']+'\s*:\s*(admin_plugins_\w+)\s*\(/", $php, $m);
        self::assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $funcao) {
            self::assertMatchesRegularExpression('/^function\s+' . preg_quote($funcao, '/') . '\s*\(/m', $php, $funcao . ' não existe');
        }
    }

    public function testRotaAcaoLegadaSoRedirecionaSemExecutar(): void
    {
        $php = self::fonte();
        self::assertMatchesRegularExpression("/case 'acao':\s*admin_plugins_acao_legada\(\);/", $php);
        self::assertDoesNotMatchRegularExpression('/admin_plugins_acao\(\)/', $php);

        $inicio = strpos($php, 'function admin_plugins_acao_legada(){');
        self::assertNotFalse($inicio);
        $corpo = substr($php, $inicio, strpos($php, "\n}", $inicio) - $inicio);
        self::assertStringContainsString('gestor_redirecionar(', $corpo);
        self::assertStringNotContainsString('admin_plugins_executar_acao', $corpo);
        self::assertStringNotContainsString('$_REQUEST', $corpo);
    }

    public function testIdDaRotaLegadaEValidadoAntesDoRedirect(): void
    {
        $php = self::fonte();
        $inicio = strpos($php, 'function admin_plugins_acao_legada(){');
        $corpo = substr($php, $inicio, strpos($php, "\n}", $inicio) - $inicio);
        self::assertMatchesRegularExpression('/preg_match\([^;]*\$_GET\[\'id\'\]\)/', $corpo);
        self::assertStringContainsString('rawurlencode($id)', $corpo);
    }
}

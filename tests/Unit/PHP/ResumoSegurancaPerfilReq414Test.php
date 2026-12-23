<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-414 / BATCH-424 — sem conseguir ler, o resumo de segurança não presume nada (inclusive as sessões). */
final class ResumoSegurancaPerfilReq414Test extends TestCase
{
    private static function dados(int $conta): array
    {
        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php'));
        $funcoes = '';
        foreach (['perfil_usuario_resumo_ler', 'perfil_usuario_meios_conta', 'perfil_usuario_resumo_dados'] as $nome) {
            self::assertSame(1, preg_match('/^function ' . $nome . '\(.*?^\}/ms', $fonte, $m), $nome);
            $funcoes .= $m[0] . "\n";
        }
        $script = '$consultas = 0; function banco_query($s) { $GLOBALS["consultas"]++; return false; } function gestor_incluir_biblioteca($b) {}'
            . 'function usuario_recovery_codes_disponivel() { return true; } function usuario_tokens_tem_metodo_login() { return true; }'
            . 'function usuario_api_tokens_disponivel() { return true; }'
            . $funcoes . '$d = perfil_usuario_resumo_dados(' . $conta . ', "atual"); echo json_encode(["dados" => $d, "consultas" => $consultas]);';
        $arquivo = tempnam(sys_get_temp_dir(), 'req414');
        file_put_contents($arquivo, '<?php ' . $script);
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $saida);
        } finally {
            unlink($arquivo);
        }

        return json_decode(implode("\n", $saida), true) ?? self::fail(implode("\n", $saida));
    }

    public function testTodaLeituraQueFalhaFicaIndisponivel(): void
    {
        $r = self::dados(7);
        self::assertSame(['meios' => null, 'fator' => null, 'recuperacao' => null, 'atual' => null, 'sessoes' => null, 'chaves' => null], $r['dados']);
        self::assertGreaterThan(0, $r['consultas']);
    }

    public function testSemContaNaSessaoNadaEhLido(): void
    {
        $r = self::dados(0);
        self::assertSame(0, $r['consultas']);
        self::assertSame([null], array_values(array_unique($r['dados'], SORT_REGULAR)));
    }
}

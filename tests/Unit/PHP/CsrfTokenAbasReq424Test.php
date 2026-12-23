<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-424 (a): abas simultâneas da mesma sessão ficam com um só token CSRF. */
final class CsrfTokenAbasReq424Test extends TestCase
{
    private function rodar(string $cenario, string $banco = 'banco_a'): array
    {
        $saida = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(CONN2FLOW_ROOT . '/tests/Fixtures/req424/token.php')
            . ' ' . $cenario . ' ' . $banco . ' 2>&1');
        $dados = json_decode($saida, true);
        self::assertIsArray($dados, $saida);
        return $dados;
    }

    private static function trava(array $dados): string
    {
        self::assertSame(1, preg_match("/GET_LOCK\('([^']+)',5\)/", $dados['sql'][0] ?? '', $m));
        return $m[1];
    }

    public function testTokenGravadoPorOutraAbaEntreALeituraEATravaEReaproveitado(): void
    {
        $r = $this->rodar('corrida');
        self::assertSame('token-da-outra-aba', $r['token']);
        self::assertSame([], $r['gravados'], 'não sobrescreve o token que a outra aba já recebeu');
        self::assertStringContainsString("RELEASE_LOCK('" . self::trava($r) . "')", end($r['sql']));
    }

    public function testLinhaDeSessaoRepetidaPeloMesmoCookieAdotaOTokenJaCriado(): void
    {
        $r = $this->rodar('linha-duplicada');
        self::assertSame('token-da-outra-linha', $r['token']);
        self::assertSame(['token-da-outra-linha'], $r['gravados'], 'copiado para a linha que a validação lê');
        self::assertStringContainsString("s.id='sessao-ficticia'", $r['sql'][1], 'só linhas do próprio cookie');
    }

    public function testCriaUmaVezESoltaATravaMesmoComErro(): void
    {
        $r = $this->rodar('nova');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $r['token']);
        self::assertSame([$r['token']], $r['gravados']);
        self::assertStringContainsString('RELEASE_LOCK', end($r['sql']));

        $r = $this->rodar('falha-ao-gravar');
        self::assertSame('gravação', $r['erro']);
        self::assertStringContainsString('RELEASE_LOCK', end($r['sql']));
    }

    public function testSemTravaSegueComoAntes(): void
    {
        foreach (['trava-ocupada' => 1, 'erro-na-trava' => 1, 'sqlite' => 0] as $cenario => $consultas) {
            $r = $this->rodar($cenario);
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $r['token'], $cenario);
            self::assertCount($consultas, $r['sql'], $cenario . ': não solta trava que não obteve');
        }
        self::assertSame([], $this->rodar('existente')['sql'], 'com token, nenhuma trava');
    }

    public function testNomeDaTravaCabeNoLimiteESeparaBancos(): void
    {
        $a = self::trava($this->rodar('nova', 'banco_a'));
        self::assertLessThanOrEqual(64, strlen($a));
        self::assertSame($a, self::trava($this->rodar('nova', 'banco_a')));
        self::assertNotSame($a, self::trava($this->rodar('nova', 'banco_b')));
        self::assertStringNotContainsString('sessao-ficticia', $a);
    }
}

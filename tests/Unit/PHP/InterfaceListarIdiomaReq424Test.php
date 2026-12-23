<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-424 (b): cada aba lista com os rótulos e o WHERE do próprio idioma. */
final class InterfaceListarIdiomaReq424Test extends TestCase
{
    private static function dados(): array
    {
        $saida = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(CONN2FLOW_ROOT . '/tests/Fixtures/req424/listagem.php') . ' 2>&1');
        $dados = json_decode($saida, true);
        self::assertIsArray($dados, $saida);
        return $dados;
    }

    public function testAbaEmOutroIdiomaNaoTrocaRotuloNemWhere(): void
    {
        $dados = self::dados();
        foreach (['tailwind', 'legado'] as $ramo) {
            self::assertSame(['pt-br' => ['Grupo', 'pt-br'], 'en' => ['Group', 'en'], 'pt-br de novo' => ['Grupo', 'pt-br']], $dados[$ramo], $ramo);
        }
    }

    public function testLeituraDeReservaNaoDeixaATelaAbertaSemConfiguracao(): void
    {
        $dados = self::dados();
        self::assertSame(['Grupo', 'pt-br'], $dados['chave antiga']);
        self::assertSame(['Group', 'en'], $dados['outro idioma']);
    }
}

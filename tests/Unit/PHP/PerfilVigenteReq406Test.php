<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-406 / BATCH-416 — perfil inativo não concede em nenhum caminho do Core; conta e perfil legítimos seguem iguais. */
final class PerfilVigenteReq406Test extends TestCase
{
    private static array $r;

    public static function setUpBeforeClass(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(CONN2FLOW_ROOT . '/tests/Fixtures/PerfilVigenteReq406Cenarios.php') . ' 2>&1', $saida);
        self::$r = json_decode(implode("\n", $saida), true) ?? throw new RuntimeException(implode("\n", $saida));
    }

    public function testSoOPerfilAtivoDaContaConcedeModuloOperacaoECanalDistribuido(): void
    {
        self::assertSame([true, true, true], self::$r['ativo'], 'o homônimo inativo em inglês não interfere');
        foreach (['inativo', 'excluido', 'homonimo-inativo-de-outro-idioma', 'perfil-zero', 'perfil-vazio', 'sem-registro', 'inativado-entre-requisicoes'] as $caso) {
            self::assertSame([false, false, false], self::$r[$caso], $caso);
        }
        self::assertSame(['Inativo', ''], self::$r['usuario-com-perfil-inativo'], 'o nome continua visível; o identificador, que autoriza, não');
    }

    public function testHostLegadoEquipeEOperadorDelegado(): void
    {
        self::assertSame([true, true], self::$r['host-herda-ativo'], 'vale o perfil do dono do host, não o da conta');
        self::assertSame([false, false], self::$r['host-herda-inativo']);
        self::assertSame([true, true], self::$r['host-perfil-proprio'], 'perfil de gestor do host não tem registro com situação no Core');
        self::assertSame([true, true], self::$r['equipe-no-que-o-titular-tem']);
        self::assertSame([false, false], self::$r['equipe-alem-do-titular'], 'o canal distribuído também respeita o titular');
        self::assertSame([true, true, false, false, '0'], self::$r['delegado'], 'perfil 0 delegado é decidido pelo contexto');
    }

    public function testRespostaDeUmaInstalacaoNaoValeParaOutra(): void
    {
        self::assertSame([true, true, true], self::$r['central-antes-do-site']);
        self::assertSame([false, null, 'inativo'], self::$r['no-site'], 'mesmos números, outro banco');
        self::assertSame([true, 'gerente', null], self::$r['de-volta-ao-central']);
    }

    public function testMemoriaSoDaRequisicaoEFiltrosFechados(): void
    {
        self::assertSame(1, self::$r['leituras-do-perfil']);
        self::assertSame(['projeto-recusa' => [false, false, false], 'projeto-libera-situacao-propria' => [true, true, true],
            'resposta-que-nao-e-true' => [false, false, false], 'excluido-nunca-volta' => [false, false, false]], self::$r['filtros']);
        self::assertSame([true, false, false, false, false], self::$r['contas']);
        self::assertSame([true, true, false, false, false], self::$r['contas-com-filtro']);
        self::assertArrayNotHasKey('avisos', self::$r, json_encode(self::$r['avisos'] ?? null));
    }
}

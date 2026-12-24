<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-382 / BATCH-392: PayPal só pelo cadastro de gateways, com a biblioteca e a rota reais. `REQ382_CORE` aponta para outro Core. */
final class PaypalExclusivoGatewaysReq382Test extends TestCase
{
    private const TOKEN = 'POST /v1/oauth2/token ';
    private const PEDIDO = 'POST /v2/checkout/orders ';

    private function rodar(string $cenario, string ...$mais): array
    {
        $processo = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/Fixtures/PaypalGatewaysReq382.php', getenv('REQ382_CORE') ?: CONN2FLOW_GESTOR_ROOT, $cenario, ...$mais],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos);
        $saida = (string)stream_get_contents($canos[1]);
        $erro = (string)stream_get_contents($canos[2]);
        proc_close($processo);
        $r = json_decode($saida, true);
        self::assertIsArray($r, $saida . $erro);
        self::assertSame([], $r['avisos']);
        self::assertSame(0, $r['globais'], 'token global nunca é lido nem gravado');

        return $r;
    }

    public static function instalacoes(): array
    {
        return ['nova' => ['nova'], 'atualizada, com chaves e token antigos' => ['']];
    }

    #[DataProvider('instalacoes')]
    public function testCadaChamadaSaiPelaContaConfiguradaOuNaoSai(string $instalacao): void
    {
        $r = $this->rodar('conta', $instalacao);
        self::assertSame([false, []], $r['sem-configurar'], 'sem gateway não há chamada');
        self::assertCount(1, $r['log'], 'uma linha por requisição');
        self::assertStringContainsString('Nenhuma conta PayPal configurada', $r['log'][0]);
        self::assertSame([[true, 'X-1'], [self::TOKEN . 'A', self::PEDIDO . 'A']], $r['a']);
        self::assertSame([[true, 'X-1'], [self::TOKEN . 'B', self::PEDIDO . 'B']], $r['b-depois-de-a'], 'o token de A não serve a B');
        foreach ($r['recusa'] as $id => $caso) self::assertSame([[true, false, false, false], []], $caso, $id . ' não cai na conta anterior nem na padrão');
        self::assertSame([[true, 'X-1'], [self::PEDIDO . 'A']], $r['padrao'], 'token gravado reaproveitado');
        self::assertSame([self::TOKEN . 'A', self::PEDIDO . 'A'], $r['segredo-trocado'][1]);
        self::assertSame([self::PEDIDO . 'A'], $r['mesmo-segredo'][1]);
        self::assertSame([self::TOKEN . 'A live', self::PEDIDO . 'A live'], $r['ambiente-trocado'][1]);
        self::assertSame([self::TOKEN . 'B', self::PEDIDO . 'B'], $r['token-alheio'][1]);
    }

    public function testContaInativaSoConsulta(): void
    {
        $r = $this->rodar('inativa');
        self::assertTrue($r['configura']);
        self::assertSame([self::TOKEN . 'I', 'GET /v1/billing/subscriptions/I-1 I'], $r['consulta'][1]);
        foreach ($r['novas'] as $funcao => $caso) self::assertSame([false, []], $caso, $funcao);
        self::assertSame([false, []], $r['direta']);
        self::assertSame([false, false, false], [$r['sem-credencial'], $r['sem-segredo'], $r['excluida']]);
    }

    public function testChaveDeIdempotenciaVaiInteiraOuResumidaSemColidir(): void
    {
        $r = $this->rodar('chave');
        foreach (['pedido', 'assinatura'] as $operacao) {
            $c = $r[$operacao];
            self::assertSame([[''], ['c2f-1'], [str_repeat('k', 38)], ['']], [$c['nenhuma'], $c['curta'], $c['limite'], $c['lista']], $operacao);
            foreach (['longa', 'longa-outra', 'quebra'] as $nome) self::assertMatchesRegularExpression('/^[0-9a-f]{38}$/', $c[$nome][0], $operacao . $nome);
            self::assertNotSame($c['longa'], $c['longa-outra'], 'mesmo começo, chaves diferentes');
        }
        self::assertSame($r['pedido']['longa'], $r['assinatura']['longa'], 'a mesma chave dá sempre o mesmo resumo');
        self::assertMatchesRegularExpression('/ ORDER_\S+$/', $r['cartao-sem-chave'][0]);
        self::assertSame(['X-1', 'X-1'], $r['repetida'], 'a repetição (HTTP 200) devolve o que já existe');
        self::assertSame('POST /v2/x A ' . str_repeat('k', 60), $r['cabecalho'][0]);
    }

    public function testRotaDoModuloSoPedeReenvioDoQuePodeDarCertoDepois(): void
    {
        $r = $this->rodar('modular');
        foreach (['processado', 'descarte', 'assinatura', 'nulo', 'valida', 'falsa', 'verificacao-400', 'token-401'] as $caso) self::assertSame([200, 'loja'], $r[$caso], $caso);
        // Não existe: definitivo. Não deu para saber: reenvio.
        foreach (['modulo-ausente' => '', 'modulo-sem-webhook' => '', 'gateway-ausente' => 'loja'] as $caso => $recebeu) self::assertSame([200, $recebeu], $r[$caso], $caso);
        foreach (['modulos-fora' => '', 'modulos-piscou' => '', 'modulo-partido' => '', 'gateway-fora' => 'loja', 'gateway-piscou' => 'loja'] as $caso => $recebeu) self::assertSame([503, $recebeu], $r[$caso], $caso);
        foreach (['transitorio', 'excecao', 'erro', 'verificacao-0', 'verificacao-503', 'verificacao-429', 'token-500'] as $caso) self::assertSame([503, 'loja'], $r[$caso], $caso);
        self::assertSame([503, 200, 200, 1], $r['reenvio'], 'o reenvio aplica o efeito uma vez');
    }

    public function testRotaSemModuloValidaPelaContaQueAssinou(): void
    {
        $r = $this->rodar('legado');
        self::assertSame([200, 'um,dois', 'a'], $r['a']);
        foreach (['b', 'inativa'] as $conta) self::assertSame([200, 'um', $conta], $r[$conta], 'só chega a quem declara conferir a conta');
        self::assertSame(['a' => [200, 'dois'], 'b' => [401, ''], 'inativa' => [401, '']], $r['so-antigo'], 'com módulo antigo, só a conta padrão, como antes');
        self::assertSame([200, 'um,dois'], $r['primeira-ativa']);
        self::assertSame(['modulos' => [503, ''], 'gateways_pagamentos' => [503, '']], $r['fora']);
        foreach (['excluida', 'global'] as $conta) self::assertSame([401, '', null], $r[$conta], $conta);
        self::assertSame([[401, ''], []], $r['sem-cabecalhos'], 'aviso sem assinatura não gera chamada');
        self::assertSame([503, 'um,dois'], $r['transitorio-encoberto']);
        self::assertSame([503, 'um,dois'], $r['excecao-encoberta']);
        self::assertSame([503, 'um,dois'], $r['transitorio-e-outro-tratou'], 'o dono pode ser quem falhou');
        self::assertSame([200, 'um,dois'], $r['outro-tratou']);
        self::assertSame(['sobe', 'ultimo'], [$r['stripe-erro'], $r['stripe-ultimo']], 'Stripe como antes');
    }
}

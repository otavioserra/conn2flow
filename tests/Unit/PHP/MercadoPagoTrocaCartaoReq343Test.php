<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-343 / BATCH-352 — troca do cartão de uma assinatura do Mercado Pago (Preapproval) e leitura
 * do cartão vigente em `gestor/bibliotecas/mercadopago.php`.
 *
 * Mesmo harness da REQ-340: cada cenário roda num processo à parte com banco simulado e HTTP
 * pelo transporte injetável (`resposta()` enfileira o que a API devolve).
 */
final class MercadoPagoTrocaCartaoReq343Test extends TestCase
{
    private function rodar(string $codigo): array
    {
        $script = "<?php\nrequire " . var_export(CONN2FLOW_ROOT . '/tests/Fixtures/PagamentosGatewaysHarness.php', true) . ";\n"
            . $codigo
            . "\necho json_encode(['saida' => \$saida ?? null, 'avisos' => \$GLOBALS['avisos'], 'http' => \$GLOBALS['http'], 'logs' => \$GLOBALS['logs']]);";
        $arquivo = tempnam(sys_get_temp_dir(), 'req343-');
        try {
            file_put_contents($arquivo, $script);
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $linhas, $status);
            self::assertSame(0, $status, implode("\n", $linhas));
            $r = json_decode(implode("\n", $linhas), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame([], $r['avisos'], 'Avisos do PHP durante o cenário');
            return $r;
        } finally {
            unlink($arquivo);
        }
    }

    private const CONFIGURAR = '$GLOBALS["gateways"] = [gateway(["id" => "mp-a", "client_secret" => "TEST-tok-a", "webhook_secret" => "seg-a"])];'
        . 'mercadopago_gateways_pagamentos_configurar(["id" => "mp-a"]);';

    private const PRE_ID = '2c938084726fca480172750000000000';
    private const TOKEN = 'ff8080814c11e237014c1ff593b57b4d';

    public function testTrocarCartaoEnviaSoOTokenEMantemOContrato(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "card_id" => "9988776655", "payment_method_id" => "master",
                "next_payment_date" => "2027-01-07T10:00:00.000-03:00",
                "auto_recurring" => ["frequency" => 1, "frequency_type" => "months", "transaction_amount" => 89.9, "currency_id" => "BRL"]]);
            resposta(200, []);
            $saida = [
                "ok" => mercadopago_assinatura_trocar_cartao("' . self::PRE_ID . '", "' . self::TOKEN . '"),
                "semCorpo" => mercadopago_assinatura_trocar_cartao("' . self::PRE_ID . '", "' . self::TOKEN . '"),
                "tokenVazio" => mercadopago_assinatura_trocar_cartao("' . self::PRE_ID . '", ""),
                "tokenRuim" => mercadopago_assinatura_trocar_cartao("' . self::PRE_ID . '", "tok com espaço"),
                "tokenNaoTexto" => mercadopago_assinatura_trocar_cartao("' . self::PRE_ID . '", ["x"]),
                "idRuim" => mercadopago_assinatura_trocar_cartao("../x", "' . self::TOKEN . '"),
            ];');

        $http = $r['http'];
        self::assertCount(2, $http, 'Entradas inválidas não chegam à API');
        self::assertSame(['PUT', 'https://api.mercadopago.com/preapproval/' . self::PRE_ID], [$http[0]['method'], $http[0]['url']]);
        self::assertSame(['card_token_id' => self::TOKEN], json_decode($http[0]['body'], true), 'Só o token: valor, frequência e data não mudam');

        $s = $r['saida'];
        self::assertSame([self::PRE_ID, 'active', 89.9], [$s['ok']['id'], $s['ok']['canonical_status'], $s['ok']['amount']]);
        self::assertSame(['9988776655', 'master'], [$s['ok']['raw']['card_id'], $s['ok']['raw']['payment_method_id']]);
        self::assertSame(self::PRE_ID, $s['semCorpo']['id'], 'PUT sem corpo mantém o id pedido');
        foreach (['tokenVazio', 'tokenRuim', 'tokenNaoTexto', 'idRuim'] as $caso) {
            self::assertFalse($s[$caso], $caso);
        }
        self::assertStringNotContainsString(self::TOKEN, json_encode($r['logs']), 'Log sem o token do cartão');
    }

    public function testCartaoRecusadoNaTrocaDevolveFalseComErro(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(400, ["message" => "Invalid card_token_id", "error" => "bad_request", "status" => 400]);
            $saida = ["r" => mercadopago_assinatura_trocar_cartao("' . self::PRE_ID . '", "' . self::TOKEN . '"), "erro" => mercadopago_ultimo_erro()];');

        self::assertFalse($r['saida']['r']);
        self::assertSame('bad_request', $r['saida']['erro']['code']);
        self::assertStringNotContainsString('TEST-tok-a', json_encode($r['logs']), 'Log sem o access token');
        self::assertStringNotContainsString(self::TOKEN, json_encode($r['logs']), 'Log sem o token do cartão');
    }

    public function testCartaoVigenteComDigitosDoUltimoPagamento(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "card_id" => "9988776655", "payment_method_id" => "master"]);
            resposta(200, ["id" => 123456, "status" => "approved", "payment_method_id" => "master",
                "card" => ["id" => "9988776655", "last_four_digits" => "4242", "first_six_digits" => "503143",
                    "expiration_month" => 11, "expiration_year" => 2030, "cardholder" => ["name" => "APRO"]]]);
            $saida = mercadopago_assinatura_cartao("' . self::PRE_ID . '", "123456");');

        $http = $r['http'];
        self::assertSame('https://api.mercadopago.com/preapproval/' . self::PRE_ID, $http[0]['url']);
        self::assertSame('https://api.mercadopago.com/v1/payments/123456', $http[1]['url']);
        self::assertSame([
            'card_id' => '9988776655', 'payment_method_id' => 'master', 'last_four_digits' => '4242',
            'expiration_month' => 11, 'expiration_year' => 2030, 'cardholder_name' => 'APRO', 'payment_id' => '123456',
        ], $r['saida'], 'Sem os seis primeiros dígitos nem outro dado do pagamento');
    }

    public function testCartaoTrocadoDepoisDoUltimoPagamentoNaoMostraDigitosAntigos(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "card_id" => "1111111111", "payment_method_id" => "visa"]);
            resposta(200, ["id" => 123456, "card" => ["id" => "9988776655", "last_four_digits" => "4242", "expiration_month" => 11, "expiration_year" => 2030]]);
            $saida = mercadopago_assinatura_cartao("' . self::PRE_ID . '", 123456);');

        $s = $r['saida'];
        self::assertSame(['1111111111', 'visa'], [$s['card_id'], $s['payment_method_id']]);
        self::assertNull($s['last_four_digits']);
        self::assertNull($s['expiration_year']);
        self::assertNull($s['payment_id']);
    }

    public function testCartaoSemPagamentoOuComEntradasInvalidas(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "card_id" => 9988776655, "payment_method_id" => "master"]);
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "pending"]);
            resposta(404, ["message" => "not found", "error" => "not_found", "status" => 404]);
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "card_id" => "9988776655"]);
            resposta(404, ["message" => "Payment not found", "error" => "not_found", "status" => 404]);
            $saida = [
                "semPagamento" => mercadopago_assinatura_cartao("' . self::PRE_ID . '"),
                "pagamentoRuim" => mercadopago_assinatura_cartao("' . self::PRE_ID . '", "12/../3"),
                "naoEncontrada" => mercadopago_assinatura_cartao("' . self::PRE_ID . '", "1"),
                "pagamentoSumiu" => mercadopago_assinatura_cartao("' . self::PRE_ID . '", "777"),
                "idRuim" => mercadopago_assinatura_cartao("a/b"),
            ];');

        self::assertCount(5, $r['http'], 'Pagamento com id inválido e assinatura inválida não chegam à API');
        $s = $r['saida'];
        self::assertSame(['9988776655', 'master', null], [$s['semPagamento']['card_id'], $s['semPagamento']['payment_method_id'], $s['semPagamento']['last_four_digits']]);
        self::assertSame([null, null], [$s['pagamentoRuim']['card_id'], $s['pagamentoRuim']['last_four_digits']], 'Assinatura pendente ainda sem cartão');
        self::assertFalse($s['naoEncontrada']);
        self::assertSame(['9988776655', null], [$s['pagamentoSumiu']['card_id'], $s['pagamentoSumiu']['last_four_digits']], 'Pagamento não lido não derruba a leitura');
        self::assertFalse($s['idRuim']);
    }
}

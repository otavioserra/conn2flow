<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-340 / BATCH-349 — assinaturas recorrentes do Mercado Pago (Preapproval API) em
 * `gestor/bibliotecas/mercadopago.php` e webhooks `subscription_preapproval` /
 * `subscription_authorized_payment` no driver de `pagamentos-gateways.php`.
 *
 * Cada cenário roda num processo à parte com `tests/Fixtures/PagamentosGatewaysHarness.php`:
 * banco simulado, HTTP pelo transporte injetável e assinaturas HMAC reais.
 */
final class MercadoPagoAssinaturasReq340Test extends TestCase
{
    private function rodar(string $codigo): array
    {
        $script = "<?php\nrequire " . var_export(CONN2FLOW_ROOT . '/tests/Fixtures/PagamentosGatewaysHarness.php', true) . ";\n"
            . $codigo
            . "\necho json_encode(['saida' => \$saida ?? null, 'avisos' => \$GLOBALS['avisos'], 'http' => \$GLOBALS['http'], 'logs' => \$GLOBALS['logs']]);";
        $arquivo = tempnam(sys_get_temp_dir(), 'req340-');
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

    public function testCriarAssinaturaComCardTokenNasceAutorizada(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(201, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "payer_email" => "c@ex.com",
                "external_reference" => "subscription_3A42", "next_payment_date" => "2027-01-07T10:00:00.000-03:00",
                "auto_recurring" => ["frequency" => 1, "frequency_type" => "months", "transaction_amount" => 89.9, "currency_id" => "BRL"]]);
            $saida = mercadopago_criar_assinatura([
                "payer_email" => "c@ex.com", "reason" => "Gestor Pro - Mensal", "external_reference" => "subscription:42",
                "frequency" => 1, "frequency_type" => "months", "transaction_amount" => 89.899, "currency_id" => "brl",
                "card_token_id" => "tok-brick-1", "back_url" => "https://loja.ex/obrigado", "idempotency_key" => "assin-42",
            ]);');

        $req = $r['http'][0];
        self::assertSame('POST', $req['method']);
        self::assertSame('https://api.mercadopago.com/preapproval', $req['url']);
        self::assertContains('X-Idempotency-Key: assin-42', $req['headers']);
        $corpo = json_decode($req['body'], true);
        self::assertSame('authorized', $corpo['status'], 'Com card_token_id a assinatura nasce autorizada');
        self::assertSame('tok-brick-1', $corpo['card_token_id']);
        self::assertSame('subscription_3A42', $corpo['external_reference'], 'Referência codificada como nas Orders');
        self::assertSame(['frequency' => 1, 'frequency_type' => 'months', 'transaction_amount' => 89.9, 'currency_id' => 'BRL'], $corpo['auto_recurring']);

        $s = $r['saida'];
        self::assertSame(self::PRE_ID, $s['id']);
        self::assertSame('active', $s['canonical_status']);
        self::assertSame('subscription:42', $s['external_reference'], 'Referência decodificada no contrato');
        self::assertSame('2027-01-07T10:00:00.000-03:00', $s['next_payment_date']);
        self::assertSame(89.9, $s['amount']);
        self::assertArrayHasKey('raw', $s);
    }

    public function testFallbackBackUrlDevolveInitPointEValidaParametros(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(201, ["id" => "' . self::PRE_ID . '", "status" => "pending", "init_point" => "https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=x",
                "auto_recurring" => ["frequency" => 12, "frequency_type" => "months", "transaction_amount" => 900, "currency_id" => "BRL"]]);
            $base = ["payer_email" => "c@ex.com", "reason" => "Gestor Pro - Anual", "frequency" => 12, "valor" => 900];
            $saida = [
                "pendente" => mercadopago_criar_assinatura($base + ["back_url" => "https://loja.ex/volta"]),
                "semTokenNemUrl" => mercadopago_criar_assinatura($base),
                "urlHttp" => mercadopago_criar_assinatura($base + ["back_url" => "http://loja.ex/volta"]),
                "emailInvalido" => mercadopago_criar_assinatura(["payer_email" => "x", "back_url" => "https://a.b"] + $base),
                "frequenciaInvalida" => mercadopago_criar_assinatura(["frequency_type" => "weeks", "back_url" => "https://a.b"] + $base),
                "valorZero" => mercadopago_criar_assinatura(["valor" => 0, "back_url" => "https://a.b"] + $base),
            ];');

        self::assertCount(1, $r['http'], 'Parâmetros inválidos não chegam à API');
        $corpo = json_decode($r['http'][0]['body'], true);
        self::assertSame('pending', $corpo['status']);
        self::assertSame('https://loja.ex/volta', $corpo['back_url']);
        self::assertArrayNotHasKey('card_token_id', $corpo);
        $s = $r['saida'];
        self::assertSame('pending', $s['pendente']['canonical_status']);
        self::assertStringStartsWith('https://www.mercadopago.com.br/subscriptions/checkout', $s['pendente']['init_point']);
        foreach (['semTokenNemUrl', 'urlHttp', 'emailInvalido', 'frequenciaInvalida', 'valorZero'] as $caso) {
            self::assertFalse($s[$caso], $caso);
        }
    }

    public function testCartaoRecusadoDevolveFalseComErro(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(400, ["message" => "Card token service not found", "error" => "bad_request", "status" => 400]);
            $saida = ["r" => mercadopago_criar_assinatura(["payer_email" => "c@ex.com", "reason" => "P", "valor" => 10, "card_token_id" => "tok"]), "erro" => mercadopago_ultimo_erro()];');

        self::assertFalse($r['saida']['r']);
        self::assertSame('bad_request', $r['saida']['erro']['code']);
        self::assertStringNotContainsString('TEST-tok-a', json_encode($r['logs']), 'Log sem token');
    }

    public function testConsultaCancelamentoPausaEReativacao(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "external_reference" => "subscription_3A7"]);
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "cancelled"]);
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "paused"]);
            resposta(200, []);
            resposta(200, ["id" => 991, "preapproval_id" => "' . self::PRE_ID . '", "status" => "processed", "transaction_amount" => 89.9, "currency_id" => "BRL",
                "external_reference" => "subscription_3A7", "payment" => ["id" => 123456, "status" => "approved"]]);
            $saida = [
                "obter" => mercadopago_obter_assinatura("' . self::PRE_ID . '"),
                "cancelar" => mercadopago_cancelar_assinatura("' . self::PRE_ID . '"),
                "pausar" => mercadopago_pausar_assinatura("' . self::PRE_ID . '"),
                "reativar" => mercadopago_reativar_assinatura("' . self::PRE_ID . '"),
                "autorizado" => mercadopago_obter_pagamento_autorizado("991"),
                "idInvalido" => mercadopago_obter_assinatura("../x"),
                "apInvalido" => mercadopago_obter_pagamento_autorizado("abc"),
            ];');

        $http = $r['http'];
        self::assertCount(5, $http, 'Ids inválidos não chegam à API');
        self::assertSame(['GET', 'https://api.mercadopago.com/preapproval/' . self::PRE_ID], [$http[0]['method'], $http[0]['url']]);
        foreach ([1 => 'cancelled', 2 => 'paused', 3 => 'authorized'] as $i => $status) {
            self::assertSame('PUT', $http[$i]['method']);
            self::assertSame('https://api.mercadopago.com/preapproval/' . self::PRE_ID, $http[$i]['url']);
            self::assertSame(['status' => $status], json_decode($http[$i]['body'], true));
            self::assertEmpty(preg_grep('/^X-Idempotency-Key/i', $http[$i]['headers']));
        }
        self::assertSame('https://api.mercadopago.com/authorized_payments/991', $http[4]['url']);

        $s = $r['saida'];
        self::assertSame(['active', 'subscription:7'], [$s['obter']['canonical_status'], $s['obter']['external_reference']]);
        self::assertSame('cancelled', $s['cancelar']['canonical_status']);
        self::assertSame('paused', $s['pausar']['canonical_status']);
        self::assertSame([self::PRE_ID, 'active'], [$s['reativar']['id'], $s['reativar']['canonical_status']], 'PUT sem corpo mantém o contrato');
        self::assertSame(['991', self::PRE_ID, 'paid', '123456', 'subscription:7', 89.9], [
            $s['autorizado']['id'], $s['autorizado']['preapproval_id'], $s['autorizado']['canonical_status'],
            $s['autorizado']['payment_id'], $s['autorizado']['external_reference'], $s['autorizado']['amount'],
        ]);
        self::assertFalse($s['idInvalido']);
        self::assertFalse($s['apInvalido']);
    }

    public function testAlterarValorDasProximasCobrancas(): void
    {
        $r = $this->rodar(self::CONFIGURAR . '
            resposta(200, ["id" => "' . self::PRE_ID . '", "status" => "authorized", "auto_recurring" => ["transaction_amount" => 99.9, "currency_id" => "BRL"]]);
            $saida = [
                "ok" => mercadopago_alterar_valor_assinatura("' . self::PRE_ID . '", 99.899, "brl"),
                "zero" => mercadopago_alterar_valor_assinatura("' . self::PRE_ID . '", 0),
                "idRuim" => mercadopago_alterar_valor_assinatura("a/b", 10),
            ];');

        self::assertCount(1, $r['http']);
        self::assertSame('PUT', $r['http'][0]['method']);
        self::assertSame(['auto_recurring' => ['transaction_amount' => 99.9, 'currency_id' => 'BRL']], json_decode($r['http'][0]['body'], true));
        self::assertSame(99.9, $r['saida']['ok']['amount']);
        self::assertFalse($r['saida']['zero']);
        self::assertFalse($r['saida']['idRuim']);
    }

    public function testMapeamentoDeEstados(): void
    {
        $r = $this->rodar('$saida = [
            "assinatura" => array_map("mercadopago_status_canonico_assinatura", ["authorized", "pending", "paused", "cancelled", "finished", "xpto", ""]),
            "cobranca" => array_map("mercadopago_status_canonico_pagamento_autorizado", [
                ["status" => "processed", "payment" => ["status" => "approved"]],
                ["status" => "processed"],
                ["status" => "accredited"],
                ["status" => "recycling", "payment" => ["status" => "rejected"]],
                ["status" => "recycled"],
                ["status" => "processed", "payment" => ["status" => "rejected"]],
                ["status" => "scheduled"],
                ["status" => "cancelled"],
                ["status" => "xpto", "payment" => ["status" => "in_process"]],
            ]),
        ];');

        self::assertSame(['active', 'pending', 'paused', 'cancelled', 'cancelled', 'pending', 'pending'], $r['saida']['assinatura']);
        self::assertSame(['paid', 'paid', 'paid', 'payment_failed', 'payment_failed', 'payment_failed', 'pending', 'cancelled', 'pending'], $r['saida']['cobranca']);
    }

    public function testWebhookPreapprovalComProvaDePosse(): void
    {
        $r = $this->rodar('$GLOBALS["gateways"] = [gateway(["id" => "mp-a", "webhook_secret" => "seg-a", "client_secret" => "TEST-a"])];
            $id = "' . self::PRE_ID . '";
            $ts = (string)time();
            // Corpo forjado diz "cancelled" e outra referência: só a consulta autenticada vale.
            $corpo = json_encode(["id" => 777001, "type" => "subscription_preapproval", "action" => "updated", "live_mode" => false,
                "data" => ["id" => $id], "_resource" => ["id" => $id, "status" => "cancelled", "external_reference" => "forjado"]]);
            $h = ["x-signature" => assinatura_mp("seg-a", $id, "rq1", $ts), "x-request-id" => "rq1"];
            resposta(200, ["id" => $id, "status" => "authorized", "external_reference" => "subscription_3A42", "next_payment_date" => "2027-01-07",
                "auto_recurring" => ["frequency" => 1, "frequency_type" => "months", "transaction_amount" => 89.9, "currency_id" => "BRL"]]);
            $ativa = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, $h, ["data_id" => $id, "type" => "subscription_preapproval"]);
            resposta(200, ["id" => $id, "status" => "cancelled", "external_reference" => "subscription_3A42"]);
            $cancelada = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, $h, ["data_id" => $id, "type" => "subscription_preapproval"]);
            resposta(404, ["message" => "not found"]);
            $indisponivel = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, $h, ["data_id" => $id, "type" => "subscription_preapproval"]);
            $invalido = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, ["x-signature" => "ts=1,v1=00"], ["data_id" => $id]);
            $semRecurso = pagamentos_gateway_normalizar_evento("mercadopago", ["type" => "subscription_preapproval", "data" => ["id" => $id]], [], true, "mp-a");
            $saida = compact("ativa", "cancelada", "indisponivel", "invalido", "semRecurso");');

        $s = $r['saida'];
        $a = $s['ativa'];
        self::assertTrue($a['valid']);
        self::assertSame(['subscription', 'subscription.updated', 'active'], [$a['kind'], $a['canonical_event'], $a['status']]);
        self::assertSame(['mercadopago', 'mp-a', self::PRE_ID, 'subscription:42'], [$a['gateway_type'], $a['gateway_id'], $a['gateway_subscription_id'], $a['reference']]);
        self::assertSame('777001', $a['event_id']);
        self::assertSame([89.9, 'BRL', '2027-01-07'], [$a['amount'], $a['currency'], $a['next_payment_date']]);
        self::assertArrayNotHasKey('_resource', $a['event_data']);
        self::assertSame('https://api.mercadopago.com/preapproval/' . self::PRE_ID, $r['http'][0]['url']);
        self::assertContains('Authorization: Bearer TEST-a', $r['http'][0]['headers']);

        self::assertSame(['subscription.cancelled', 'cancelled'], [$s['cancelada']['canonical_event'], $s['cancelada']['status']]);
        self::assertSame([false, 'subscription-unavailable', 'other', null], [
            $s['indisponivel']['valid'], $s['indisponivel']['error'], $s['indisponivel']['canonical_event'], $s['indisponivel']['reference'],
        ]);
        self::assertSame([false, 'invalid-signature', 'other'], [$s['invalido']['valid'], $s['invalido']['error'], $s['invalido']['canonical_event']]);
        self::assertCount(3, $r['http'], 'Assinatura HMAC inválida não consulta a API');
        self::assertSame(['subscription', 'other', self::PRE_ID], [$s['semRecurso']['kind'], $s['semRecurso']['canonical_event'], $s['semRecurso']['gateway_subscription_id']], 'Sem recurso autenticado nada é prometido');
    }

    public function testWebhookPagamentoAutorizadoConsultaCobrancaEAssinaturaDona(): void
    {
        $r = $this->rodar('$GLOBALS["gateways"] = [gateway(["id" => "mp-a", "webhook_secret" => "seg-a", "client_secret" => "TEST-a"])];
            $pre = "' . self::PRE_ID . '";
            $ts = (string)time();
            $corpo = json_encode(["type" => "subscription_authorized_payment", "action" => "created", "data" => ["id" => "6114264375"]]);
            $h = ["x-signature" => assinatura_mp("seg-a", "6114264375", "rq2", $ts), "x-request-id" => "rq2"];
            $cobranca = ["id" => 6114264375, "preapproval_id" => $pre, "status" => "processed", "transaction_amount" => 89.9, "currency_id" => "BRL", "payment" => ["id" => 555, "status" => "approved"]];
            $assin = ["id" => $pre, "status" => "authorized", "external_reference" => "subscription_3A42", "next_payment_date" => "2027-02-07"];
            resposta(200, $cobranca); resposta(200, $assin);
            $paga = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, $h, ["data_id" => "6114264375", "type" => "subscription_authorized_payment"]);
            resposta(200, ["status" => "recycling", "payment" => ["status" => "rejected"]] + $cobranca); resposta(200, $assin);
            $falhou = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, $h, ["data_id" => "6114264375"]);
            resposta(200, $cobranca); resposta(200, ["id" => "outra-assinatura-x"] + $assin);
            $donoDivergente = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, $h, ["data_id" => "6114264375"]);
            resposta(200, ["id" => 1] + $cobranca);
            $cobrancaDivergente = pagamentos_gateway_validar_e_normalizar_webhook("mercadopago", $corpo, $h, ["data_id" => "6114264375"]);
            $saida = compact("paga", "falhou", "donoDivergente", "cobrancaDivergente");');

        $s = $r['saida'];
        $p = $s['paga'];
        self::assertTrue($p['valid']);
        self::assertSame(['subscription_payment', 'subscription.payment_succeeded', 'paid'], [$p['kind'], $p['canonical_event'], $p['status']]);
        self::assertSame(['6114264375', self::PRE_ID, 'subscription:42', 89.9, 'BRL', '555'], [
            $p['gateway_payment_id'], $p['gateway_subscription_id'], $p['reference'], $p['amount'], $p['currency'], $p['transaction_id'],
        ]);
        self::assertSame('authorized_payment:6114264375:paid', $p['event_id'], 'Id determinístico para idempotência quando o corpo não traz id');
        self::assertArrayNotHasKey('_preapproval', $p['resource']);
        self::assertSame('https://api.mercadopago.com/authorized_payments/6114264375', $r['http'][0]['url']);
        self::assertSame('https://api.mercadopago.com/preapproval/' . self::PRE_ID, $r['http'][1]['url']);

        self::assertSame(['subscription.payment_failed', 'payment_failed'], [$s['falhou']['canonical_event'], $s['falhou']['status']]);
        self::assertSame([false, 'subscription-unavailable'], [$s['donoDivergente']['valid'], $s['donoDivergente']['error']]);
        self::assertSame([false, 'authorized-payment-unavailable', null], [$s['cobrancaDivergente']['valid'], $s['cobrancaDivergente']['error'], $s['cobrancaDivergente']['reference']]);
    }

    public function testCapacidadeRecorrenteDesligavelEFluxoAvulsoIntacto(): void
    {
        $r = $this->rodar('$GLOBALS["gateways"] = [
                gateway(["id" => "mp-on", "prioridade" => 1]),
                gateway(["id" => "mp-off", "prioridade" => 2, "configuracoes" => json_encode(["mercadopago" => ["recurring" => false]])]),
            ];
            $saida = [
                "on" => pagamentos_gateway_capacidades($GLOBALS["gateways"][0])["supports_recurring"],
                "off" => pagamentos_gateway_capacidades($GLOBALS["gateways"][1])["supports_recurring"],
                "recorrentes" => array_column(pagamentos_gateways_listar_ativos(["supports_recurring" => true]), "id"),
                "pagamento" => pagamentos_gateway_normalizar_evento("mercadopago", ["type" => "payment", "data" => ["id" => "123"]], [], true, "mp-on"),
            ];');

        $s = $r['saida'];
        self::assertTrue($s['on']);
        self::assertFalse($s['off']);
        self::assertSame(['mp-on'], $s['recorrentes']);
        self::assertSame('123', $s['pagamento']['gateway_payment_id']);
        self::assertArrayNotHasKey('kind', $s['pagamento'], 'Envelope de pagamento avulso sem campos novos');
    }
}

---
name: c2f-payment-gateways
description: "LEIA ANTES de implementar, integrar ou testar gateways de pagamento (Stripe, PayPal, etc.) no Conn2Flow (\"integra o checkout\", \"configura o gateway\", \"testa o pagamento\"). Se não ler: preço no frontend é adulterável, webhook sem idempotência duplica cobranças, SDK pesado carrega sem necessidade, e testes exigem credenciais reais."
user-invocable: true
---

# Gateways de Pagamento Seguros (`c2f-payment-gateways`)

# ⚡ Gatilho Obrigatório
- **TRIGGER**: Pedido para implementar, configurar, testar ou auditar integração com gateways de pagamento (Stripe, PayPal, PagSeguro, etc.); criar endpoints de checkout; processar webhooks de pagamento; adicionar métodos de pagamento ao e-commerce.
- **SKIP APENAS SE**: Edição de módulos sem relação com transações financeiras ou páginas de produto sem checkout.
- **CONSEQUÊNCIA DE IGNORAR**: Preços adulteráveis pelo cliente, cobranças duplicadas por webhooks reenviados, vazamento de credenciais em logs, SDKs pesados carregados desnecessariamente e testes impossíveis sem chaves de produção.

---

## 📚 Subskills (leitura sob demanda)

| Subskill | Leia quando |
| --- | --- |
| [`subskills/mercadopago-webhook-hmac.md`](subskills/mercadopago-webhook-hmac.md) | reenviar ou simular webhook assinado do Mercado Pago |
| [`subskills/paypal-autorizacao-e-captura.md`](subskills/paypal-autorizacao-e-captura.md) | integrar PayPal ou outro gateway de autorização + captura |
| [`subskills/testes-de-gateways.md`](subskills/testes-de-gateways.md) | escrever testes de checkout ou simular webhooks |


## 1. Autoridade Estrita do Servidor

O preço unitário, a moeda, descontos e taxas são definidos e validados **exclusivamente no backend**. O cliente frontend trafega apenas **identificadores e quantidades**.

### 1.1 Proibição de Preço no Frontend

```php
// ❌ ERRADO — preço vindo do frontend é adulterável
$preco = $_POST['preco'];
$gateway->criarCobranca($preco);

// ✅ CORRETO — preço lido do banco no backend
$produto = banco_select_registro('products', "WHERE id = '$produto_id'");
$preco = (float) $produto['preco'];
$gateway->criarCobranca($preco);
```

### 1.2 Validação Dupla (Frontend + Backend)

- O frontend pode exibir preços para UX, mas **toda transação financeira** deve recalcular valores no servidor a partir da fonte de dados canônica (banco de dados).
- Descontos, cupons e frete devem ser validados no backend antes de criar a intenção de pagamento no gateway.

---

## 2. Tokens de Pedido Criptográficos HMAC

O acesso público a um pedido (ex: página de confirmação, link por e-mail) é protegido por HMAC com salt único por pedido.

Use salt aleatório por pedido, chave HMAC do ambiente e `hash_equals()`; nunca exponha a chave. Leia antes de implementar tokens públicos de pedidos: [subskills/order-token-hmac.md](subskills/order-token-hmac.md).

## 3. Prova de Posse em Verificações de Estado

O estado do pagamento é lido **diretamente da API oficial do gateway** com prova de posse obrigatória.

### 3.1 Tripla Verificação

Ao verificar o estado de um pagamento (ex: após retorno do checkout, webhook, polling), o sistema DEVE confirmar:

1. **Identificador do pedido nos metadados**: O campo `metadata.order_id` (Stripe) ou `custom_id` (PayPal) corresponde ao pedido interno.
2. **Valor cobrado**: O `amount` retornado pelo gateway corresponde exatamente ao valor calculado no backend.
3. **Moeda**: O `currency` retornado corresponde à moeda do pedido.

```php
// ✅ Prova de posse completa
function verificar_pagamento_gateway($payment_intent_id, $pedido) {
    $pi = $stripe->paymentIntents->retrieve($payment_intent_id);

    // 1. Prova de posse: metadados
    if ($pi->metadata->order_id !== $pedido['id']) {
        throw new Exception('Payment intent não pertence a este pedido');
    }
    // 2. Prova de posse: valor
    if ($pi->amount !== (int)($pedido['total'] * 100)) {
        throw new Exception('Valor divergente');
    }
    // 3. Prova de posse: moeda
    if ($pi->currency !== strtolower($pedido['moeda'])) {
        throw new Exception('Moeda divergente');
    }
    return $pi->status === 'succeeded';
}
```

> [!CAUTION]
> NUNCA confie apenas no `payment_intent_id` ou `order_id` do retorno do checkout. Um atacante pode substituir o ID por um pagamento legítimo de valor inferior. A tripla verificação é **obrigatória**.

---

## 4. Captura Mandatória no Backend

Para gateways que operam em duas fases (autorização + captura), como PayPal, a **captura financeira efetiva** deve ocorrer exclusivamente no servidor.

### 4.1 Padrão PayPal: Autorizar no Cliente, Capturar no Servidor

O SDK do PayPal no navegador só **autoriza**: `createOrder` pede o `order_id` ao backend e `onApprove` envia `data.orderID` para `/api/paypal/capture-order`. Nunca chame `actions.order.capture()` no frontend. O backend captura, valida a prova de posse (§3) e só então marca o pedido como pago. Código completo: **`subskills/paypal-autorizacao-e-captura.md`**.

---

## 5. Webhooks Minimalistas e Idempotentes

O webhook atua primariamente como **sinalizador**, não como processador de regras de negócio.

### 5.1 Fluxo do Webhook

1. **Receber** o evento do gateway.
2. **Validar** a assinatura (Stripe: `Webhook::constructEvent()`; PayPal: verificar certificado).
3. **Identificar** o pedido interno via metadados do evento.
4. **Disparar ressincronização** via API oficial do gateway (§3 — Prova de Posse).
5. **Registrar** o evento com `gateway_event_id` para idempotência.

### 5.2 Idempotência Absoluta

```php
function processar_webhook($event_id, $pedido_id) {
    // Verificar idempotência
    $existente = banco_select_registro('gateway_events',
        "WHERE gateway_event_id = '$event_id'");
    if ($existente) {
        return; // Evento já processado — ignorar silenciosamente
    }

    // Registrar evento ANTES de processar
    banco_insert_registro('gateway_events', [
        'gateway_event_id' => $event_id,
        'pedido_id' => $pedido_id,
        'processado_em' => date('Y-m-d H:i:s')
    ]);

    // Ressincronizar via API oficial (prova de posse)
    verificar_e_atualizar_pagamento($pedido_id);
}
```

> [!WARNING]
> O webhook **não deve conter lógica de negócio complexa**. Ele sinaliza que algo mudou; a lógica de atualização usa a API oficial do gateway para obter o estado real com prova de posse.

### 5.3 Endpoint Público e Seguro

O endpoint de webhook utiliza o padrão `<modulo>.ajax.public.php` (ver `c2f-gestor-functions` §11) para receber requisições sem autenticação de sessão, mas **obrigatoriamente** valida a assinatura criptográfica do gateway.

### 5.4 Reenvio/Teste de Webhook Assinado do Mercado Pago (HMAC-SHA256)

O roteiro completo (rota, cabeçalhos, manifest, cálculo do HMAC, `curl` de envio e leitura dos códigos HTTP) fica na subskill [`subskills/mercadopago-webhook-hmac.md`](subskills/mercadopago-webhook-hmac.md). Leia-a antes de reenviar ou simular um webhook do Mercado Pago.

- O Core valida a assinatura em `mercadopago_validar_webhook()` (`gestor/bibliotecas/mercadopago.php`), também nas rotas modulares: o módulo não revalida a assinatura.
- Leia o `webhook_secret` da configuração local sem imprimi-lo nem registrá-lo, e use apenas IDs fictícios ou de sandbox.

---

## 6. Carregamento Condicional de SDKs

SDKs de terceiros pesados (Stripe.js ~40 KB, PayPal SDK ~200 KB) **só devem ser carregados** quando o pedido selecionar aquele método de pagamento.

Carregue só o SDK selecionado; confira requisições de rede e oculte containers não selecionados. Leia antes de integrar SDK ou validar E2E: [subskills/sdk-loading.md](subskills/sdk-loading.md).

## 7. Gateway Padrão (Fallback Seguro)

Na ausência de seleção explícita pelo comprador, o sistema assume o **gateway padrão do lojista**.

### 7.1 Configuração do Fallback

```php
// Determinar gateway do pedido
$gateway = $pedido['gateway'] ?? $config_loja['gateway_padrao'] ?? 'stripe';

// Validar que o gateway é suportado
$gateways_ativos = ['stripe', 'paypal']; // Do JSON de configuração
if (!in_array($gateway, $gateways_ativos)) {
    throw new Exception("Gateway '$gateway' não está configurado");
}
```

### 7.2 Regra de Prioridade

1. Gateway explícito selecionado pelo comprador no checkout.
2. Gateway padrão configurado pelo lojista no painel administrativo.
3. Primeiro gateway ativo na lista de gateways configurados.

> [!NOTE]
> O fallback seguro garante que **nenhum pedido fique sem gateway atribuído**, mesmo que o frontend não envie a seleção.

---

## 8. Testes Unitários sem Credenciais

A estratégia de testes de checkout é baseada em **dublês/mocks** das funções da biblioteca do gateway, com o cliente do SDK injetado no construtor. Dublê, cartões de teste e simulação de webhooks: **`subskills/testes-de-gateways.md`**.

- E2E só com cartões de teste (Stripe `4242 4242 4242 4242`) e contas sandbox (PayPal Developer).
- **Proibição Absoluta**: Credenciais de produção **NUNCA** devem constar em arquivos de teste, variáveis de ambiente de CI, ou logs de execução.

> [!CAUTION]
> Em ambientes de produção, **sempre valide a assinatura do webhook** (`Stripe-Signature` header). Testes com `curl` direto devem ser restritos a ambientes de desenvolvimento/staging.

## 9. Prova comportamental e revisão financeira (FEAT-020)

Teste financeiro executa a função ou rota com entradas simuladas e afirma valores, estado final e efeitos colaterais. Busca de trechos no código-fonte (`strpos`, `substr_count`) não é cobertura. Use dublês do SDK; nada de cobrança, estorno ou webhook em conta real.

| Caso | Entrada simulada | Afirmar |
| --- | --- | --- |
| Repetição de webhook | mesmo `gateway_event_id` entregue duas vezes, inclusive fora de ordem | um único efeito: um registro, uma mudança de estado, uma notificação |
| Isolamento por instalação | duas instalações com mesma referência, valor, moeda e conta sandbox | chaves de idempotência distintas entre instalações e iguais na repetição da mesma instalação; a chave inclui a instalação canônica e a conta/gateway (FB-018, conn2flow-site BATCH-199 Rodada 3) |
| Renovação × upgrade | evento de renovação da assinatura do plano X | plano continua X e só o período avança; troca de plano só por evento explícito de upgrade/downgrade |
| Cancelamento | cancelar local e remotamente; webhook tardio depois | estado `cancelled` mantido; o webhook tardio não reativa nem cobra |
| Cupom: consumo e estorno | cupom aplicado e pago; cupom cancelado antes do pagamento; estorno | uso contado uma vez, só no pagamento confirmado; cupom cancelado ou expirado não dá desconto; estorno trata o uso conforme a regra da requisição |
| Moeda e arredondamento | BRL com meio centavo, JPY sem casas decimais, desconto percentual em vários itens | menor unidade correta por moeda, regra de arredondamento declarada e total igual ao valor enviado ao gateway |

Lote que toca dinheiro só é commitado após a revisão financeira independente de `review-current-batch`, feita por outro agente ou pelo humano.

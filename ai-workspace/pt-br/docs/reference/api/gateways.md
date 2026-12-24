---
title: "Endpoints de gateways"
description: "Webhooks e retornos de pagamento no controlador separado."
section: reference
sources:
  - gestor/controladores/plataforma-gateways/plataforma-gateways.php
verified_at: 7dce22e9
---

# Endpoints de gateways

`/_gateways/` é o controlador que recebe as notificações (webhooks) e os retornos dos meios de pagamento. É separado de `/_api/` porque quem chama é o gateway, não um cliente com token. Use estas URLs ao configurar o webhook no painel do gateway e as URLs de retorno de um checkout.

Formatos de rota aceitos:
- legado: `/_gateways/{gateway}/{endpoint}`;
- de módulo: `/_gateways/{module-id}/{gateway}/{endpoint}`, que entrega o evento ao hook do módulo;
- direto: `/_gateways/{module-id}/{endpoint}`, que chama o hook `plataforma_gateways` do módulo (módulo inexistente, inativo ou sem o hook: 404).

`GET /_gateways/` sem mais nada devolve a descrição do serviço e os formatos de rota.

| Gateway | Endpoints implementados |
|---|---|
| PayPal | `webhook`, `return`, `cancel` |
| Stripe | `webhook` |
| Outros gateways com driver registrado (como Mercado Pago) | `webhook`, `return`, `cancel`, `pending` |
| PagBank/PagSeguro | retorna 404; handler ainda não implementado |

Webhooks aceitam apenas POST (outro método: 405). No formato modular, o controlador passa payload e cabeçalhos ao hook do módulo, que precisa validar a assinatura com o segredo do gateway correto. No legado, o controlador usa as bibliotecas do gateway para validar. Retornos redirecionam o navegador após processar o hook. O controlador mantém um limite de requisições por IP, gravado em arquivo; excesso responde 429.

No PayPal, o webhook responde 503, para o PayPal reenviar, quando o módulo lança exceção ou devolve `transient => true`, quando a consulta ao módulo ou ao cadastro de Gateways falha, ou quando o PayPal não respondeu à conferência da assinatura. No disparo para todos os módulos, o pedido de reenvio de um não é encoberto pelo resultado de outro, nem se este processou o evento. Descarte definitivo, módulo ou conta que não existem respondem 200. O módulo precisa aceitar a mesma entrega mais de uma vez.

Na rota sem módulo, o PayPal pode ser confirmado por qualquer conta do cadastro, também inativa ou de teste. Se ela não for a padrão (ou, sem padrão, a primeira ativa), só recebe o evento o módulo que declara no próprio JSON:

```json
"hooks": {
    "plataforma_gateways": "modulo.hooks.php",
    "plataforma_gateways_confere_conta": true
}
```

Com a declaração, o módulo se compromete a comparar `canonical.gateway_id` com a conta dona do registro, ou a buscar o estado na API com a conta do próprio registro, antes de qualquer efeito. Se nenhum módulo a declara, a resposta é 401.

> [!WARNING]
> Valide a assinatura no fluxo do módulo antes de qualquer efeito financeiro. A verificação de IP lê `X-Forwarded-For`; configure o proxy de confiança com cuidado.

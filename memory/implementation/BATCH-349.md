---
id: "BATCH-349"
title: "Assinaturas recorrentes do Mercado Pago (Preapproval)"
status: "implemented-pending-deploy"
date: "2026-12-07"
author: "executor"
target_repo: "conn2flow"
summary_short: "Biblioteca Preapproval, gateway recorrente e webhooks de assinatura com prova de posse; avulso intacto."
summary_medium: "mercadopago.php cria, consulta, cancela, pausa, reativa e reprecifica assinaturas; pagamentos-gateways.php declara supports_recurring e normaliza os dois webhooks.\nPHPUnit no lab sem regressão (2.316 testes). Publicação no Lab aguarda a REQ-339 liberar os alvos."
---

# BATCH-349 — REQ-340

[Requisição](../human-requests/req-340.md) · Site consumidor: `conn2flow-site` REQ-189 / BATCH-175

Topologia `dupla`, autonomia `autonomo_monitorado`.

| Repositório | Raiz original | Worktree | Branch | Base |
| --- | --- | --- | --- | --- |
| `conn2flow` | `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow` | `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-wt-req-340` | `feat/req-340-mercadopago-recorrencia-preapproval` | `063d17b8` (main) |

Worktree justificada por concorrência comprovada: a REQ-339 (BATCH-348) ocupa a árvore original na branch `feat/req-339-picker-overlay-e-release-3-1-3`, com alterações não commitadas. Junctions `vendor` e `node_modules` apontam para a árvore original. `dev-environment/data/environment.json` foi copiado para a worktree, com o Site apontado para a worktree da REQ-189 (arquivo ignorado pelo git).

## Implementação

**`gestor/bibliotecas/mercadopago.php`** — nova seção "Assinaturas recorrentes (Preapproval API)":

- `mercadopago_criar_assinatura($params)` faz `POST /preapproval` com chave de idempotência. Com `card_token_id`, cria em `authorized`. Sem token, cria em `pending` e devolve `init_point`, e exige `back_url` HTTPS. O payload é validado: e-mail, `reason`, valor > 0, `frequency` e `frequency_type` (`days`/`months`), e `free_trial` opcional. A `external_reference` usa a mesma codificação reversível do avulso e tem no máximo 64 caracteres.
- Consultas: `mercadopago_obter_assinatura($id)` e `mercadopago_obter_pagamento_autorizado($id)` (`GET /authorized_payments/{id}`).
- Alterações por `PUT /preapproval/{id}`: `mercadopago_cancelar_assinatura`, `mercadopago_pausar_assinatura`, `mercadopago_reativar_assinatura` e `mercadopago_alterar_valor_assinatura($id, $valor, $moeda)`. A última serve para voltar ao valor cheio depois dos ciclos com cupom.
- Estados canônicos:
  - Assinatura: `authorized` → `active`, `pending` → `pending`, `paused` → `paused`, e `cancelled`/`finished` → `cancelled`. Estado desconhecido vira `pending`.
  - Pagamento autorizado: aprovado → `paid`; recusado, reciclado ou estornado → `payment_failed`; `cancelled` → `cancelled`; o resto → `pending`.

**`gestor/bibliotecas/pagamentos-gateways.php`**

- As capacidades do Mercado Pago passam a declarar `supports_recurring => pagamentos_gateways_bool($cfg['recurring'] ?? null, true)`, que a configuração `recurring=false` desliga.
- `normalizar_webhook` classifica os eventos:
  - `subscription_preapproval` vira `kind=subscription`, com evento `subscription.updated` ou `subscription.cancelled`.
  - `subscription_authorized_payment` vira `kind=subscription_payment`, com `subscription.payment_succeeded` ou `subscription.payment_failed`.
  - O envelope traz `status`, `amount`, `currency`, `next_payment_date`, `transaction_id` e a referência da submissão.
- `resolver_webhook` faz a prova de posse: busca o recurso por GET com as credenciais do gateway e confere o id. No pagamento, busca também a Preapproval associada. Sem recurso, o webhook responde `subscription-unavailable` ou `authorized-payment-unavailable` e não gera envelope válido.
- O fluxo de pagamento avulso (`payment`/`merchant_order`) não mudou.

`cli/demo-wasm.allowlist`: hashes LF das duas bibliotecas atualizados.

## Validação

| Verificação | Resultado |
| --- | --- |
| `MercadoPagoAssinaturasReq340Test` (9 testes) | Verde. Cobre criar com token, `init_point`, cartão recusado, consulta, cancelamento, pausa, reativação e alteração de valor, mapeamento de estados, os dois webhooks com divergência de id, capacidade desligável e avulso intacto |
| `PagamentosGatewaysInterfaceTest` | Verde. O Mercado Pago entra na lista recorrente (`stripe-1`, `mp-1`, `paypal-1`) |
| Suíte completa no lab (Linux, clone LF), base `063d17b8` × branch | 2.307 → 2.316 testes. A única falha (`DemoWasmBundleTest::testCliBuildPublishesOnlyApprovedBytesAndGeneratedPublicResources`) é a mesma na base; o diff de falhas está vazio |
| Suíte no Windows | 32 falhas de ambiente (CRLF no `TailwindRecursosTest`, `openssl.cnf` no `DemoSqliteSeedTest`), iguais às da base |

Commits: `79f51409` (feat) e `a94be671` (test).

## Publicação — pendente

`./c2f manager:update-all --transport=ssh` **não foi executado**. Os três alvos do Lab estão com o Core da REQ-339, em validação para a release `gestor-v3.1.3`. A branch desta REQ parte de `063d17b8`, anterior às REQs 337, 338 e 339, e publicá-la agora regrediria o Lab. Próximo passo, depois da integração da REQ-339 na `main`:

1. Rebasear esta branch sobre a `main`, recalcular os hashes do `demo-wasm.allowlist` se as bibliotecas tiverem mudado e repetir a suíte no lab.
2. Publicar com `manager:update-all --transport=ssh` e conferir no Chromium o plano mensal com Stripe e Mercado Pago (CA-2 da REQ-189).

## Pendências humanas

- Credenciais de sandbox do Mercado Pago com assinaturas habilitadas e o webhook de `subscription_preapproval` e `subscription_authorized_payment` cadastrado no painel do Mercado Pago, para o teste ponta a ponta com cartão de teste.

## Relatório REQ-081

Consolidado no lote do Site, que cobre as duas REQs: `conn2flow-site/memory/implementation/batch-175-contraste-botoes-subscription-overlay.md`.

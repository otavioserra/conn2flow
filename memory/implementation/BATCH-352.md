---
id: "BATCH-352"
title: "Troca do cartão de assinatura do Mercado Pago"
status: "implemented-pending-review"
date: "2026-12-09"
author: "executor"
target_repo: "conn2flow"
summary_short: "mercadopago.php troca o cartão de uma Preapproval e lê o cartão vigente sem dado sensível."
summary_medium: "Três funções novas na biblioteca do Mercado Pago, cinco testes no harness da REQ-340. Sem deploy próprio: chega ao dev pela próxima release."
---

# BATCH-352 — REQ-343

- Repositório `conn2flow`, árvore compartilhada na `main` (outro agente com `CURRENT.md` e a req-341 pendentes; não trocar de branch nem commitar por conta própria).
- Requisição [REQ-343](../human-requests/archive/original/req-343.md). Consumidor: [BATCH-185 do Site](../../../conn2flow-site/memory/implementation/BATCH-185.md), item 3 da REQ-198.

## Entrega

- [x] `mercadopago_card_token_valido()`, `mercadopago_assinatura_trocar_cartao()` e `mercadopago_assinatura_cartao()` em `gestor/bibliotecas/mercadopago.php`, logo depois de `mercadopago_alterar_valor_assinatura()`.
- [x] `tests/Unit/PHP/MercadoPagoTrocaCartaoReq343Test.php`: 5 testes (troca e contrato, recusa com erro, cartão com dígitos do último pagamento, cartão trocado sem dígitos antigos, entradas inválidas e falhas da API).
- [ ] Release do core (operador) para levar ao beta/dev; o Lab recebe pelo pipeline do Site quando o BATCH-185 for publicado.

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit `MercadoPagoTrocaCartaoReq343Test` + `MercadoPagoAssinaturasReq340Test` (PHP 8.5.8 local) | OK, 14 testes, 141 asserções |
| Lab `snapphoton.local` | `bibliotecas/mercadopago.php` com a função nova; banco do core atualizado com `SERVER_NAME=snapphoton.local` (ver BL-063) |

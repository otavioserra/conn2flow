---
id: "BATCH-349"
title: "Assinaturas recorrentes do Mercado Pago (Preapproval)"
status: "published-staging"
date: "2026-12-07"
author: "executor"
target_repo: "conn2flow"
summary_short: "Biblioteca Preapproval, gateway recorrente e webhooks de assinatura com prova de posse; avulso intacto."
summary_medium: "mercadopago.php cria, consulta, cancela, pausa, reativa e reprecifica assinaturas; pagamentos-gateways.php declara supports_recurring e normaliza os dois webhooks.\nRelease gestor-v3.1.4 (CI verde, SHA conferido). Publicado no Lab, em beta.conn2flow.com e em dev.snapphoton.com; produção intocada."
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

Commits originais: `79f51409` (feat) e `a94be671` (test). Depois do rebase sobre a `main`: `da38faaa`, `608509ad` e `cb7d3719` (docs).

## Rodada 2 — integração, release 3.1.4 e publicação (2026-12-08)

### Integração e release

- Rebase sobre a `main` (`ed6a727c`, que já tinha a REQ-339). Conflitos apenas na memória (`04-memory`, `CURRENT.md`, `implementation/index.md`, `VALIDATION-CHECKLIST.md`), resolvidos mantendo os dois lados. A `main` avançou por fast-forward até `cb7d3719` e foi enviada (`ed6a727c..cb7d3719`).
- Trilha `3.1`: `cherry-pick -x` do código e dos testes (`f0fc53ed`, `f9623006`), sem `cli/demo-wasm.allowlist`, que é exclusivo do Modo Demo. O commit de release `c992032c` (`release(core): prepara gestor-v3.1.4`) altera `gestor/config.php` (3.1.4), os CHANGELOGs EN e PT-BR (`[3.1.4] - 2026-12-08`, duas entradas REQ-340 em Added) e os READMEs EN e PT-BR (selo e versão atual). O workflow não precisou mudar, porque já confere os dois changelogs. Push `26f9268b..c992032c` e tag anotada `gestor-v3.1.4`.
- Segue o precedente do BATCH-348: a release e a tag nascem na `3.1`. O `config.php` da `main` continua em 3.1.2.

| Verificação | Resultado |
| --- | --- |
| Vitest (Windows) | 791/791 |
| PHPUnit completo no `ssh lab` (export LF da `3.1`) | 2.282 testes, 0 falhas, incluindo `TailwindRecursosTest`. No Windows, 1 falha de ambiente (`mysqli_init` indisponível) |
| CI "Release Gestor", run `48053663904` | success em todos os passos: docs, PHPUnit, Vitest, Playwright, zip e Create Release |
| Release | Latest = `gestor-v3.1.4`. `gestor.zip` com 19.328.930 bytes e 2.191 entradas; o SHA-256 `9febe57ab35e408de2baca0b038476703c82375b2b75aa67a07347d127ace0a6` confere com o `.sha256`. O `config.php` do zip diz 3.1.4 e não há arquivos do Modo Demo |
| Worktree `conn2flow-wt-req-340` | Junctions desfeitas, `git worktree remove` e `git worktree prune` executados |

### Lab

`./c2f manager:update-all --transport=ssh --skip-css` (Categoria A) em `conn2flow-site-local`, `conn2flow-site-distribuido-lab` e `snapphoton-local`: todos OK. O `ERROR DocumentRoot` do log é benigno. CA-2 da REQ-189 conferido no Central do Lab: no plano mensal Cloud Starter, a etapa de pagamento mostra o Stripe (Payment Element) e "Mercado Pago (cartão e Pix)", sem erro de console. Detalhes no lote do Site.

### Staging (`ssh prod`)

| Alvo | Resultado |
| --- | --- |
| `beta.conn2flow.com` | `update:core` pela API recusado com HTTP 500 "proc_open indisponível no PHP do servidor". Foi usado o atualizador CLI como `conn2flow`: `atualizacoes-sistema.php --domain=beta.conn2flow.com --tag=gestor-v3.1.4 --backup` terminou com exit 0, `copied=14` e backup `backups/atualizacoes/full/20261208-091957/`. A sincronização de hooks caiu por `MySQL server has gone away` (o `wait_timeout` de 10 s) e foi refeita à parte, chamando `atualizacoes_hooks_sincronizar()` com `SET SESSION wait_timeout`: 131 hooks, 0 erros. O `config.php` instalado diz 3.1.4 |
| `dev.snapphoton.com` | Atualizador CLI como `snapphoton`: exit 0, `copied=14`, backup `20261208-092555`. Hooks refeitos à parte: 37, 0 erros. Versão 3.1.4 servida no painel |

Log em `/root/req340-beta/core-3.1.4.log` e `/root/req340-dev/core-3.1.4.log`. `conn2flow.com`, `snapphoton.com` e `transformamp.com` não foram tocados.

### Achados

1. **Atualizador CLI ainda perde os hooks por `wait_timeout`.** É o achado 1 do BATCH-174, que continua aberto. Na 3.1.4, o `SET SESSION` da linha 1365 de `atualizacoes-sistema.php` não chega à conexão usada pelo `hookAfterAll`. Correção sugerida: chamar `banco_query('SET SESSION wait_timeout = …')` dentro de `atualizacoes_hooks_sincronizar()`, ou reconectar antes dela.
2. **`update:core` pela API depende de `proc_open`**, que o PHP do beta não oferece. O dump de banco do snapshot do `project:deploy` falha pelo mesmo motivo (`banco_dump.ok=false`); o deploy segue, mas sem cópia do banco.
3. **Não há comando para renovar o token OAuth** de um projeto cujo refresh token expirou. Neste lote, um par novo foi emitido com `oauth2_gerar_token_client_credentials` no próprio destino, por SSH, e gravado no `environment.json` sem ser impresso.

## Pendências humanas

- Credenciais de sandbox do Mercado Pago com assinaturas habilitadas e o webhook de `subscription_preapproval` e `subscription_authorized_payment` cadastrado no painel do Mercado Pago, para o teste ponta a ponta com cartão de teste.

## Relatório REQ-081

Consolidado no lote do Site, que cobre as duas REQs: `conn2flow-site/memory/implementation/batch-175-contraste-botoes-subscription-overlay.md`.

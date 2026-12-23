---
id: "BATCH-392"
req: "REQ-382"
title: "PayPal do Core só pelo cadastro de Gateways"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-392 — REQ-382

**Rodada 2**, com as correções da revisão (M1 a M3, B1 a B3). Sem commit e sem publicação. Publicar junto com o Site REQ-275 (BATCH-263). Executor: subagente em Claude Opus 5.6 (`claude-opus-5-6`). PayPal sempre simulado. Revisão independente (R6) aprovou a rodada 2.

## O que mudou

| Ponto | Antes | Agora |
| --- | --- | --- |
| Credencial | `.env` global ou gateway | só o cadastro de Gateways |
| Configurar conta que falha | a conta anterior continuava valendo | limpa conta, token e ambiente; nada chama o PayPal até configurar outra |
| Token | global, reaproveitado entre contas na mesma requisição | por gateway, ambiente e credencial, na memória e no banco |
| Gateway inativo | recusado, ou outra conta respondia | com `inativo`, consulta e confere avisos; as 30 funções de escrita falham sem chamada |
| `request_id` | ignorado sem `payment_source` | enviado em pedido e assinatura, só quando informado |
| Webhook sem módulo | validado na conta global | procura no cadastro a conta que confirma; nenhuma: 401. Se não for a padrão (ou, sem padrão, a primeira ativa), só chega ao módulo que declara conferir a conta; nenhum declara: 401, como antes |
| Exceção ou `transient` no módulo, consulta ao banco que falha, módulo que existe e não carrega (só na rota do módulo), ou PayPal sem resposta à conferência | 200, aviso perdido | 503, o PayPal reenvia. Módulo ou conta que não existem continuam em 200. Na rota sem módulo, o que não carrega é pulado e não causa 503 |
| Dois módulos no mesmo aviso | o resultado do último encobria o `transient` do anterior | qualquer pedido de reenvio vale, mesmo que outro módulo tenha processado |
| Conta sem `client_id` ou `client_secret` | ativa era aceita | não configura |
| Nenhuma conta configurada | falhava sem log | uma linha no log do PayPal, sem segredo |

Descarte definitivo e assinatura inválida seguem em 200 na rota modular. Stripe e Mercado Pago não mudaram.

## Retirado do admin-environment

Aba e painel PayPal (en e pt-br), leitura das quatro `PAYPAL_*`, seção `paypal` e as críticas dela, botão e rota `testar-paypal`, limpeza do token ao trocar de conta e 12 variáveis por idioma. As quatro variáveis de token (`paypal-access-token`, `-token-type`, `-token-expires-at`, `-token-data`) ficaram, inertes. Também saíram o bloco `paypal` do `config.php` e a seção do `.env` de exemplo. Os trechos estão em `C:/Users/otavi/c2f-onda4/removidos/core-req-382`.

**DEC-136:** `PAYPAL_*` e tokens antigos não são lidos, gravados nem apagados. O teste salva cinco seções do painel e compara: as linhas `PAYPAL_*` do `.env` ficam idênticas. `PAYPAL_SECRET` continua ocultado nos logs.

## Contratos de que o Site REQ-275 depende

Mudar qualquer um exige rodar `PaypalExclusivoGatewaysReq275Test` no Site.

1. `paypal_gateways_pagamentos_configurar(['id' => …, 'inativo' => true])` aceita conta inativa com credencial, só para consultar e conferir avisos.
2. Configuração que falha devolve `false` **e** limpa a conta anterior.
3. `request_id` de até 38 caracteres ASCII visíveis vai como está; a maior, ou com outros caracteres, vira 38 dígitos do SHA-256 da chave inteira. O cabeçalho passado direto a `paypal_requisicao()` não é alterado.
4. `$_GESTOR['biblioteca-paypal']['webhook-indisponivel']` fica `true` quando `paypal_validar_webhook()` não teve resposta (sem conexão, 408, 429 ou 5xx) e some quando a assinatura confere. 401 por credencial revogada não o marca.
5. Na rota sem módulo, `canonical.gateway_id` diz qual conta confirmou a assinatura. O aviso de conta que não é a padrão só chega ao módulo com `"plataforma_gateways_confere_conta": true` em `hooks`, no JSON dele. A declaração compromete o módulo a conferir a dona ou a consultar o PayPal com a conta do próprio registro. `orders` e `subscriptions` declaram.
6. `transient => true` no retorno do módulo vira 503.
7. `$_GESTOR['biblioteca-paypal']['cadastro-indisponivel']` fica `true` até o fim da requisição quando a consulta ao cadastro falha.

## Prova

- `PaypalExclusivoGatewaysReq382Test`: 6 testes, 117 verificações, OK em SQLite e MariaDB 11.8.10. No Core da rodada 1, 5 falham; no anterior ao lote, os 6 da primeira versão falhavam. O banco simulado agora devolve null quando a consulta falha, como o real.
- Prova da REQ-275 no Site com este Core: 85 testes, 575 verificações, OK nos dois bancos.
- Refeitos na rodada 2, OK: 15 arquivos de gateways, webhook, Mercado Pago, Stripe e segurança (1 teste pulado). Os dois itens seguintes são da rodada 1 e não foram refeitos.
- Integração do admin-environment, OK: REQ-378 (22 testes), 391 (9), 404 (9), 407 (17) e 412 (24).
- Ao todo, com as provas acima no Core: 32 arquivos PHP de ambiente, cadastro, Mercado Pago, Stripe, gateways, PayPal, REQ-353, perfis e segurança, sem falha; 5 testes pulados (REQ-379, 410 e 412). `Req353AutorizacaoTest` passa, mas sai com código 1 por dois avisos em `gestor.php:3036`, iguais no Core anterior. JS: 84 testes, OK.

## Arquivos

- `gestor/bibliotecas/`: `paypal.php` (3.2.0), `ambiente-entrada.php`, `ambiente-segredos.php`.
- `gestor/controladores/plataforma-gateways/plataforma-gateways.php`, `gestor/config.php`, `gestor/autenticacoes.exemplo/dominio/.env`.
- `gestor/modulos/admin-environment/` 1.0.25 (`.php`, `.js`, `.min.js`, `.json`, HTML en e pt-br) e a entrada dele em `gestor/assets/minify-manifest.json`.
- Docs en e pt-br: `reference/libraries/paypal.md`, `reference/modules/admin-environment.md`, `reference/api/gateways.md`, `concepts/global-variables.md`.
- Testes: `PaypalGatewaysReq382.php` e `PaypalExclusivoGatewaysReq382Test.php` novos; adaptados os das REQ-378, 407 e 412, `Req353ModulosATest`, `PaypalTransparentCheckoutTest`, dois JS e as fixtures deles.

O instalador não citava PayPal. `pagamentos-gateways` manteve a interface pública.

## Pendências

- Derivados: `db/data`, `precompiled` e `asset-versions` ficam para o `resources:sync` do fechamento, com a versão da página do admin-environment.
- Skills que ainda sugerem PayPal no `.env`: `c2f-environment-configuration` (linha 86) e `c2f-global-variables` (linha 60), com as cópias geradas.
- Instalação que usa as chaves globais precisa cadastrar a conta em Gateways **antes** de atualizar, como padrão do PayPal ou com o Site atualizado junto; senão o Site antigo deixa de receber os avisos dela na rota sem módulo. A mudança está em [Não Lançado], nos dois CHANGELOGs.
- Anteriores ao lote, não corrigidos: token revogado no PayPal antes de vencer não é renovado e os avisos se perdem até lá; captura e reembolso não enviam chave de idempotência; `banco_select` devolve null também em falha, então a consulta que falha **dentro** de um módulo ainda parece "não é meu" e vira 200.
- `admin-environment` passou ao executor F depois da rodada 1; os arquivos dele não estão mais nos hashes desta entrega.
- Loja, `card_order_create` e `subscriptions_ajax_paypal_assinar` não informam `request_id`; nenhuma chave foi criada.
- Não executados: sandbox do PayPal, navegador, E2E e MySQL 8.

## Fechamento (23/12/2026)

- **Parecer final:** R6 aprovou para commit na segunda rodada (M1 a M3 e B1 a B3 corrigidos).
- **Publicação:** só em `dev1-conn2flow.local`, em 23/12/2026 (Core 09:10, Site 09:11), sem reversão. Os derivados citados acima como pendentes foram gerados no fechamento.
- Regressão, provas e volta em `conn2flow/memory/implementation/BATCH-431.md`. Homologação humana pendente; sem commit.

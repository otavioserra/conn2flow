---
id: "BATCH-378"
req: "REQ-368"
status: "diagnosed-pending-architect"
date: "2026-12-16"
branch: "nenhuma (investigação somente leitura, árvore em feat/req-369-… de outro agente, não tocada)"
topology: "dupla"
autonomy: "autonomo_monitorado"
category: "B"
---

# BATCH-378 — Diagnóstico de latência no modo distribuído (recibo executivo)

- **REQ:** [req-368.md](../human-requests/req-368.md). Diagnóstico completo: [diagnostico-latencia-distribuido.md](../raw/active/req368/diagnostico-latencia-distribuido.md) (tabelas cold/warm, decomposição por camada, reprodução). Saídas brutas do Chromium: [chromium-view.json](../raw/active/req368/chromium-view.json), [chromium-products.json](../raw/active/req368/chromium-products.json).
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow` (leitura de `conn2flow-site` para o módulo `subscriptions`). Sem branch, sem worktree, sem edição de código, sem deploy.
- **Handoff:** Executor → Macro-Arquiteto (topologia dupla). Homologação é humana.

## Resumo executivo

A lentidão é **do módulo `subscriptions` no canal distribuído**, não do modo distribuído em geral nem do Lab.

- Moldura pai: ~0,12–0,15 s. Ticket do canal (`frame` + `embed`): ~0,15–0,3 s. Iguais em todas as rotas.
- `/_distributed/run/…/subscriptions/view/`: **1,18–1,21 s** no Chromium (frio e 3 quentes) e 1,5–3,3 s no curl sob tráfego concorrente; lista 1,2–1,5 s. Mesma lista no Central direto: **0,14 s**. `products` e `subscriptions-plans` pelo canal: 0,1–0,3 s.
- **Causa raiz comprovada:** cada consulta SQL do módulo vira um POST HTTPS síncrono Central → cliente (~11–18 ms cada). Uma renderização da view dispara **107 POSTs `/db` + 1 `/rotina`** (lista: 99; plans: 2; products: 0), contados no access log do cliente.
- Origem dos ~99: `subscriptions_hidratar_config_bd()` roda **em toda requisição** (`subscriptions.php:11-14`), percorre todos os idiomas × todos os planos × todas as linhas de pagamento (N+1), e **33 dos 99 POSTs são `SHOW COLUMNS` repetidos** porque `banco_campo_existe()` → `banco_campos_nomes()` (`gestor/bibliotecas/banco.php:1379`) não tem cache por requisição.
- **Produção:** o número de POSTs é do código; com rede real entre Central e cliente, a estimativa é de 3–10 s por tela de assinaturas, crescendo com o número de planos. Afeta produção (pior que o Lab).

## Gargalos classificados

| ID | Impacto medido | Gargalo | Camada |
| --- | --- | --- | --- |
| **P0-1** | ~0,7 s de ~1,2 s (66 POSTs) | hidratação N+1 por idioma × plano × linha de pagamento, em toda requisição | Site `subscriptions.hooks.php:632-760`, `:452`, `:433`; `ecommerce-product-gateways.php:13,30` |
| **P0-2** | ~0,4 s (33 POSTs) | `SHOW COLUMNS` sem cache por requisição (`banco_campo_existe`) | Core `gestor/bibliotecas/banco.php:1379,1412` |
| P1 | — (observabilidade) | sem contagem/log de consultas do canal; N+1 invisível no Central direto | Core `modulo-distribuido.php:918` |
| P2 | ~100–200 ms só no frio | CodeMirror da cdnjs e download frio de `distributed-frame.js` | Site `subscriptions` view / assets |
| Descartados | — | OPcache frio, lock de sessão PHP (core sem `session_start()`), chamada síncrona a gateway externo, JS da UI 3.0 (65–200 ms) | evidências na seção 6 do diagnóstico |

## Plano cirúrgico (para abrir REQ de fix)

1. **Core (P0-2):** cache por requisição em `banco_campos_nomes()` chaveado por alvo (canal distribuído ou banco local) + tabela, invalidado por DDL na mesma requisição. Teste PHPUnit com dublê do canal contando POSTs.
2. **Site (P0-1):** hidratação em lote — 1 SELECT de `subscriptions_plans_payments` com `IN`, 1 de `products`, 1 de preços Stripe; agrupar em PHP mantendo o contrato de saída de `subscriptions_plans_payments_carregar()`; hidratar só o idioma da requisição (ou sob demanda).
3. **Core (P1):** contador de consultas do canal por requisição em log de depuração local e memo de SELECT/SHOW idênticos (só leitura, zerado após escrita).
4. **P2:** CodeMirror local na view.

**Critério de aceite proposto para o fix:** `subscriptions/view` pelo canal com ≤ 15 POSTs `/db` por renderização (mesma contagem por access log) e TTFB do `/_distributed/run/` ≤ 0,35 s no Lab; Central direto sem regressão.

## Critérios de aceite da REQ-368

- [x] **CA-1:** cold + 3 warm medidos na view, comparados com `products`, `subscriptions`, `subscriptions-plans` pelo canal e com o Central direto (seção 2 do diagnóstico).
- [x] **CA-2:** tempo decomposto em rede/TLS, TTFB pai, saltos do ticket, TTFB do iframe, POSTs server-to-server, SQL, sessão/OPcache/FPM e JS/assets no Chromium (seção 3).
- [x] **CA-3:** causa raiz comprovada por contagem no access log + assinatura de tamanhos + código citado; separação Lab × produção na seção 5.
- [x] **CA-4:** nenhum código-fonte alterado e nenhum deploy; artefatos gravados nos caminhos pedidos.

## Evidências operacionais e limites

- Cookies gerados com usuários de fixture (`req219-d1` no distribuído, `req336-admin` no Central) para não invalidar o jar do `admin` do agente da REQ-369 (o gerador apaga tokens CLI anteriores do mesmo usuário). Jars em `temp/req368-*.txt` (ignorado pelo git).
- Script de consulta somente leitura copiado para `/tmp/req368-q.sh` no Lab (fora de qualquer docroot).
- Ligar o `general_log` global do MariaDB foi barrado pelo classificador de permissões; a atribuição SQL veio do padrão de tamanhos das respostas + leitura do código. Se o Macro-Arquiteto quiser a lista literal das consultas, isso exige autorização humana para o `general_log` por alguns segundos no Lab.
- A variância do curl (1,5–3,3 s) coincidiu com tráfego de outra sessão no Lab; o Chromium sequencial ficou estável em ~1,19 s.

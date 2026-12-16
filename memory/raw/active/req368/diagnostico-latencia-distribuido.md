---
id: "RAW-REQ368-DIAG"
req: "REQ-368"
batch: "BATCH-378"
date: "2026-12-16"
kind: "diagnostico"
status: "active"
---

# REQ-368 — Diagnóstico cronometrado de latência no modo distribuído

Rota de referência: `https://distribuido-conn2flow.local/subscriptions/view/?id=SUB-TQ5BZL-EE5AC`.
Ambiente: Lab WSL/HestiaCP (`lab.conn2flow.local`), PHP 8.5.12-FPM, MariaDB 11.8.8, Caddy (Docker) na frente do nginx.
Natureza: somente leitura no código, sem deploy (Categoria B). Medições em 2026-12-16 entre 16:33 e 16:55 (horário do Lab).

## 1. Método

- **curl** com `time_connect/appconnect/starttransfer/total`, seguindo a cadeia de redirects **salto a salto** (script `hops.sh`), para separar moldura pai, `/_distributed/frame/`, `/_distributed/embed/` e `/_distributed/run/`.
- **Chromium headless (Playwright)**: 1 acesso frio + 3 quentes, Navigation Timing do pai e do iframe (`ttfb`, `DOMContentLoaded`, `load`) e lista das requisições por tipo. Saída bruta: [chromium-view.json](chromium-view.json) e [chromium-products.json](chromium-products.json).
- **Contagem server-to-server**: delta do access log do nginx do cliente (`/var/log/nginx/domains/distribuido-conn2flow.local.log`) em torno de **uma única** renderização.
- **Cookies**: `./c2f auth:cookie` com usuários de fixture (`req219-d1` no distribuído, perfil 3; `req336-admin` no Central, perfil 1) para **não** invalidar o jar do `admin` usado pelo agente da REQ-369 em paralelo (o gerador apaga os tokens CLI anteriores do mesmo usuário, `cli/scripts/auth-cookie-generator.php:113`).
- **Não usado**: `general_log` do MariaDB (ligar o log global foi barrado pelo classificador de permissões; `performance_schema` e slow log estão desligados). A atribuição das consultas foi feita pelo padrão de tamanhos das respostas + leitura do código (seção 4).

## 2. Tabelas de tempos

### 2.1 Cadeia do iframe, curl (TTFB em segundos)

| Salto | Rota | view (4 rodadas) | Observação |
| --- | --- | --- | --- |
| 0 | moldura pai `distribuido…/subscriptions/view/` | 0,154 (frio) · 0,133 · 0,118 · 0,135 | HTML de 129 KB, sem chamada ao Central no caminho crítico |
| 1 | `distribuido…/_distributed/frame/…` → 302 | 0,21 · 0,23 · 0,27 · 0,14 | emite ticket |
| 2 | `conn2flow.local/_distributed/embed/?ticket=…` → 302 | 0,11 · 0,13 · 0,12 · 0,09 | troca ticket por sessão do canal |
| **3** | **`conn2flow.local/_distributed/run/<hash>/subscriptions/view/`** | **3,10 · 3,25 · 2,52 · 1,54** | **gargalo** (267 KB) |

Referência sem sessão (302 para `/signin`): 0,09–0,10 s nos dois hosts. DNS, TCP e TLS somados ficam abaixo de 50 ms em todos os saltos.

### 2.2 Salto 3 (`/_distributed/run/`) por rota, curl, TTFB em segundos

| Rota distribuída | Rodadas | POSTs `/db` ao cliente por renderização |
| --- | --- | --- |
| `subscriptions/view/?id=SUB-TQ5BZL-EE5AC` | 3,10 · 3,25 · 2,52 · 1,54 · 2,39 · 1,96 | **107 + 1 `/rotina`** |
| `subscriptions/` (lista) | 1,24 · 1,17 · 1,20 · 1,56 · 1,37 · 1,46 | **99** |
| `subscriptions-plans/` | 0,22 · 0,18 · 0,22 | 2 |
| `products/` | 0,31 · 0,30 · 0,15 · 0,21 · 0,19 | 0 |

### 2.3 Central direto (sem canal distribuído)

| Rota | TTFB (4 rodadas) |
| --- | --- |
| `conn2flow.local/subscriptions/` (mesmo controlador, banco local) | 0,139 · 0,136 · 0,141 · 0,150 |
| `conn2flow.local/products/` | 0,138 · 0,104 · 0,119 · 0,111 |
| `conn2flow.local/subscriptions/view/?id=SUB-TQ5BZL-EE5AC` | 302 para a lista em 0,10–0,13 s (a assinatura é do banco do cliente, não existe no Central) |

**Leitura:** o mesmo controlador `subscriptions` responde em ~0,14 s no Central e em 1,2–1,5 s (lista) pelo canal. A diferença é toda do modo distribuído.

### 2.4 Chromium (Playwright), ms

| Rota | Rodada | `load` do pai | TTFB do iframe | DCL do iframe | `load` do iframe | TTFB do doc `/_distributed/run/` |
| --- | --- | --- | --- | --- | --- | --- |
| view | frio | 1596 | 1275 | 1479 | 1483 | 1190 |
| view | quente 1 | 1406 | 1262 | 1336 | 1340 | 1183 |
| view | quente 2 | 1395 | 1262 | 1327 | 1331 | 1182 |
| view | quente 3 | 1423 | 1291 | 1357 | 1360 | 1211 |
| products | frio | 387 | 178 | 265 | 278 | 98 |
| products | quente 1 | 301 | 178 | 236 | 238 | 98 |
| products | quente 2 | 321 | 203 | 255 | 257 | 124 |
| products | quente 3 | 324 | 209 | 257 | 262 | 133 |

No `view`, o TTFB do `/_distributed/run/` é ~85% do tempo até o `load`. O trabalho de JS/DOM dentro do iframe (DCL − TTFB) custa 65–200 ms; o pai chega ao DCL em 90–180 ms. Frio vs quente: +~200 ms no frio, vindos de cache HTTP (scripts do CodeMirror servidos pela cdnjs, ~100 ms cada em paralelo, e `distributed-frame.js` 119 ms no frio). A variação maior do curl (1,5–3,3 s) coincidiu com tráfego concorrente de outra sessão no Lab (POSTs a `/subscription-checkout/` no mesmo log); o Chromium, sequencial, ficou estável em ~1,19 s.

## 3. Decomposição por camada (view, Chromium quente)

| Camada | Tempo | Evidência |
| --- | --- | --- |
| Rede/DNS/TCP/TLS (4 documentos) | < 50 ms por salto | curl `time_appconnect` |
| Camada 1 — moldura pai (TTFB + DCL) | ~50 ms + ~45 ms | Navigation Timing do pai |
| Saltos `frame` + `embed` (ticket/sessão do canal) | ~145 ms acumulados | `fim` do doc `embed` em 144–147 ms |
| **Camada 2 — `/_distributed/run/` no Central** | **~1,18–1,21 s** | doc `run`; **108 POSTs síncronos Central → cliente** |
| ↳ custo médio por POST | ~11 ms (Chromium) a ~14–18 ms (curl) | 1,19 s ÷ 108 |
| Camada 3 — SQL no banco do cliente | desprezível por consulta | as mesmas consultas no Central direto cabem em 0,14 s com a página inteira |
| Camada 3 — lock de sessão PHP | **inexistente** | o core não chama `session_start()` (sessão própria em banco); pai e iframe são hosts e sessões distintos |
| Camada 3 — OPcache | ativo, 512 MB, 100 000 arquivos | `/etc/php/8.5/fpm/php.ini`; frio vs quente ≤ 200 ms |
| Camada 3 — PHP-FPM | `pm=ondemand`, `max_children=8`, `idle_timeout=10s` nos dois pools | primeiro acesso após 10 s ocioso recria worker (custo pequeno, não explica segundos) |
| Gateways/APIs externas (Stripe/PayPal/Gravatar) | **nenhuma no caminho crítico** | os 108 POSTs ao cliente × ~11 ms já somam o TTFB inteiro; não sobra tempo para chamada externa síncrona |
| Camada 4 — JS/DOM no iframe | 65–200 ms | DCL − TTFB do iframe; 30 recursos |

## 4. Causa raiz (comprovada)

### 4.1 Mecanismo

No modo distribuído, **cada `banco_query()` do módulo vira um POST HTTPS síncrono** do Central para `https://distribuido-conn2flow.local/_api/modulo-distribuido/subscriptions/db` (`gestor/bibliotecas/banco.php:242`, `banco_distribuido_query()` em `gestor/bibliotecas/modulo-distribuido.php:918`, transporte `modulo_distribuido_http_post()` em `:396`, com handle cURL reaproveitado desde a req-213). Cada POST paga um boot completo do Gestor no cliente (nginx → PHP-FPM → autenticação do canal → banco → JSON/gzip). Uma consulta que custa ~0,1 ms no banco local custa ~11–18 ms pelo canal. Qualquer N+1 no módulo é multiplicado por ~100.

### 4.2 Onde estão as ~99 consultas (comuns a lista e view)

`subscriptions.php:11-14` inclui `subscriptions.hooks.php` e chama `subscriptions_hidratar_config_bd()` **em toda requisição do módulo**, antes de saber a tela. A função (`subscriptions.hooks.php:632-760`):

1. percorre **todos os idiomas** de `resources` do manifesto (não só o idioma da requisição);
2. por idioma: SELECT de `subscriptions_status`, de `subscriptions_service_stages` e de `subscriptions_plans`;
3. **por plano** (cliente tem 12 pt-br + 3 en + 3 es ativos): `subscriptions_plans_payments_carregar()` (`:452`), que faz
   - `banco_campo_existe('product_id', 'subscriptions_plans_payments')` → `SHOW COLUMNS` **sem cache** (`banco_campos_nomes()`, `gestor/bibliotecas/banco.php:1379`);
   - SELECT das linhas de pagamento do plano;
   - **por linha de pagamento** (14 no cliente): `subscriptions_plans_payment_product()` (`:433`) → `ecommerce_product_catalog_get()` (`conn2flow-site/gestor/bibliotecas/ecommerce-product-gateways.php:13`), que faz outro `banco_campo_existe('billing_type', 'products')` → `SHOW COLUMNS` sem cache + SELECT do produto, e `ecommerce_product_stripe_prices()` (`:30`) → mais um SELECT.

**Assinatura no log** (sequência real dos 99 tamanhos de resposta da lista): o bloco `410 · ~300 · ~286 · 813 · ~251 · 151` se repete por plano. Histograma: **813 B × 14** e **410 B × 19** são os `SHOW COLUMNS` repetidos de `subscriptions_plans_payments` e `products` — **33 dos 99 POSTs (33%) perguntam a mesma estrutura de tabela várias vezes na mesma requisição**. O restante é o N+1 de pagamentos/produtos/preços por plano e por linha.

### 4.3 View (107 + 1)

Os 99 da hidratação + ~8 SELECTs próprios da tela de visualização + 1 `/rotina` (`site_local_select`, leitura de `forms` no site do cliente, `subscriptions.php:509`).

### 4.4 Por que os outros módulos “respondem normalmente”

`subscriptions-plans` faz 2 POSTs e `products` 0 por renderização. Só `subscriptions` hidrata a configuração inteira (todos os planos × todos os idiomas × todas as linhas) no arranque. No Central direto o mesmo N+1 existe, mas roda no banco local em ~0,1 ms por consulta e fica invisível (0,14 s a página toda).

## 5. Lab vs produção

- **Exclusivo do Lab:** a volta Central → cliente passa pelo Caddy em Docker (`172.18.0.3` no log, cabeçalho `Via: 2.0 Caddy`) e os dois sites dividem a mesma CPU/WSL; `pm=ondemand` com `idle_timeout` de 10 s gera boot de worker após ociosidade. Nada disso explica mais que dezenas de ms.
- **Afeta produção, e pior:** o número de POSTs por tela é determinado pelo código (99/107), não pelo ambiente. Em produção, Central e cliente estão em máquinas distintas, então cada POST soma a latência de rede real (tipicamente 20–80 ms de RTT, com TLS reaproveitado) ao boot do PHP do cliente: **estimativa de 3–10 s por tela de assinaturas**, crescendo linearmente com o número de planos e linhas de pagamento do cliente. (Estimativa por modelo linear medido no Lab; não foi medido em produção nesta rodada.)

## 6. Hipóteses descartadas com evidência

| Hipótese do briefing | Veredito | Evidência |
| --- | --- | --- |
| “Primeira vez, ainda gerando PHP” (OPcache frio) | descartada como causa dos segundos | frio vs quente ≤ 200 ms no Chromium; OPcache ativo |
| Lock de sessão PHP serializando pai + iframe + AJAX | descartada | sem `session_start()` no core; pai e iframe em hosts distintos |
| Chamada síncrona a gateway/API externa | descartada no caminho crítico | 108 POSTs × ~11 ms ≈ TTFB inteiro |
| JS da UI 3.0 (`distributed-frame.js`, auto-resize, `controles.js`) | secundária (P2) | 65–200 ms de DCL; 119 ms de download frio do `distributed-frame.js` |
| Handshake/ticket do canal | secundária | `frame` + `embed` ≈ 145–330 ms, iguais em todas as rotas |

## 7. Plano cirúrgico proposto (para aprovação)

| Prioridade | Onde | Mudança | Efeito esperado |
| --- | --- | --- | --- |
| **P0-a** | Core `gestor/bibliotecas/banco.php` | cache por requisição em `banco_campos_nomes()` (chave: alvo do canal ou banco local + tabela), invalidado por `ALTER`/`CREATE`/`DROP` na mesma requisição | −33 POSTs (−33%) em subscriptions e o mesmo ganho para qualquer módulo que use `banco_campo_existe()` pelo canal |
| **P0-b** | Site `subscriptions.hooks.php` | hidratação em lote: 1 SELECT de `subscriptions_plans_payments` para todos os planos (`plan_id IN (…)`, `language IN (…)`), 1 de `products` e 1 de preços Stripe por `IN`, agrupando em PHP; mesmo contrato de saída | ~60 POSTs → ~4 |
| **P0-c** | Site `subscriptions.php:11-14` | hidratar só o idioma da requisição (ou sob demanda, na primeira leitura de `paypal.plans`/`form_status`) | divide o restante por 3 (pt-br/en/es) |
| P1 | Core canal distribuído | contador de consultas por requisição no `banco_distribuido_query()` exposto em log de depuração (ou cabeçalho só em `APP_ENV` local), para detectar N+1 sem `general_log` | observabilidade; evita regressão |
| P1 | Core canal distribuído | memo de SELECT/SHOW idênticos na mesma requisição dentro de `banco_distribuido_query()` (só leitura, descartado após qualquer escrita) | rede de segurança para outros módulos |
| P2 | Site `subscriptions` view | servir CodeMirror localmente em vez da cdnjs | −~100 ms no frio e sem dependência externa |
| P2 | Lab | `pm.process_idle_timeout` maior nos pools do Lab | só conforto local |

**Meta mensurável:** `subscriptions/view` pelo canal de ~1,2 s (Lab) para ≤ 0,35 s de TTFB do `/_distributed/run/` (≤ ~15 POSTs), com o teste de contagem do access log desta rodada como critério de aceite.

## 8. Reprodução

1. `./c2f auth:cookie --project=conn2flow-site-distribuido-lab --user=req219-d1 --out=temp/req368-dist.txt`
2. Cadeia salto a salto: `hops.sh temp/req368-dist.txt "https://distribuido-conn2flow.local/_distributed/frame/subscriptions/view/?id=SUB-TQ5BZL-EE5AC&_gestor_md=1"`
3. Contagem: `wc -l` do access log do cliente antes e depois de uma renderização; `awk '{print $6,$7}' | sort | uniq -c`.
4. Chromium: `node pw-req368.cjs temp/req368-dist.txt <url> <rótulo>` (cookies do jar injetados com `sameSite=None`).

Os scripts ficaram no scratchpad da sessão; a lógica está descrita acima para recriação.

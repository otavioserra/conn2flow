---
id: "BATCH-380"
req: "REQ-370"
status: "implemented-pending-homologation"
date: "2026-12-16"
branch: "feat/req-370-distribuido-performance-cache-lote-e-guarda"
base: "feat/req-369-ui3-mobile-favicon-switches-e-loading-iframe (538a82e8)"
commit: "3513de57"
pair: "conn2flow-site:REQ-266 / BATCH-254 (297e45fd8)"
topology: "triade"
autonomy: "autonomo_monitorado"
---

# BATCH-380 — Performance do Canal Distribuído & Banco no Core (REQ-370)

- **REQ:** [req-370.md](../human-requests/req-370.md). Origem: diagnóstico da [REQ-368 / BATCH-378](BATCH-378.md). Par: `conn2flow-site` REQ-266 / BATCH-254.
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, árvore principal, sem worktree. No início, `git worktree list` só tinha a árvore principal, e as REQ-367/369 estavam sem trabalho em andamento na raiz. Branch criada da ponta da REQ-369 (`538a82e8`), a mesma já publicada nos Labs.
- **Topologia:** Executor Tático + revisão independente Opus 5.5 (`mdd-reviewer`) antes de cada deploy. Autônomo monitorado, **somente Labs locais**.

## Entrega

| Frente | O que mudou | Onde |
| --- | --- | --- |
| CA-1 cache de colunas | `banco_campos_nomes()` guarda as colunas por requisição em `$_BANCO['campos-nomes-cache'][destino][tabela]` (destino remoto `endpoint|slug|peer`, local `tipo:host/banco`); DDL (`ALTER/CREATE/DROP/RENAME/TRUNCATE`) limpa o cache; resultado vazio não é guardado; desligado no CLI salvo `$_BANCO['campos-nomes-cache-ativo']`. `banco_query` foi fatiado em `banco_query_destino()` (guardas da REQ-337, sem mudança) e `banco_query_local()`. | `gestor/bibliotecas/banco.php` |
| CA-2 memo seguro | `banco_distribuido_query()` memoriza `SELECT`/`SHOW` determinísticos (exclui `NOW/RAND/UUID/FOR UPDATE`…, teto de 256 entradas / 2000 linhas) e devolve um `BancoResultadoRemoto` novo com cursor zerado. Qualquer escrita, `banco_distribuido_iniciar/finalizar`, troca de contexto e `modulo_distribuido_rotina()` sem `leitura` limpam o memo. | `gestor/bibliotecas/modulo-distribuido.php`, `modulo-distribuido-protocolo.php` |
| CA-3 lote | `banco_distribuido_lote(array $queries, bool $assoc)`: no Central local ou com escrita na lista, roda `banco_query` em sequência. No remoto, deduplica, usa o memo e envia blocos de até 50 (`{versao:2, operacao:'lote', queries:[]}`). Validação fail-closed por item (`modulo_distribuido_lote_validar`: 400 `invalid`, 403 `distributed-table-denied`), com as mesmas travas de tabela da REQ-337 no Central e no site. Site antigo (HTTP 400 / "Payload distribuído inválido.") desliga o lote só para aquele destino; 403 e outros erros caem em consultas avulsas. | `modulo-distribuido.php`, `gestor/controladores/api/api-module-distributed.php` (`api_module_distributed_db_lote`, saída fatorada em `api_module_distributed_db_responder`) |
| CA-4 observabilidade | `X-C2F-Dist-Db-Stats: posts=N; queries=N; cache_hits=N; ms=N` via `header_register_callback`, quando `APP_ENV` é local/dev/teste, `debug-stats` está na config ou `DISTRIBUIDO_DB_STATS=true` no `.env`. O log avisa uma vez quando os POSTs passam de `DISTRIBUIDO_DB_ALERTA_POSTS` (padrão 20; `register_shutdown_function`, porque `exit` pula `finally`). | `modulo-distribuido.php` |
| Adendo coordenado (REQ-266 CA-4) | Addons do CodeMirror 5.65.20 que a view de assinaturas usa (`fold/{foldcode,foldgutter,brace-fold}.js`, `display/autorefresh.js`, `scroll/simplescrollbars.{js,css}`) no vendor local, registrados em `assets-externos.php` na chave `arquivos` (baixados, nunca emitidos como tag). | `gestor/assets/vendor/codemirror/5.65.20/addon/`, `gestor/bibliotecas/assets-externos.php` |
| Demo | Allowlist renovada nas 4 bibliotecas e nos 6 arquivos de vendor (hash do conteúdo **LF**, ordenada com `LC_ALL=C sort -k2`). | `cli/demo-wasm.allowlist` |

## Frente 2.5 — auditoria do fast-path `/db` (sem alteração; recomendação)

Cada POST `/_api/modulo-distribuido/{slug}/db` passa por `gestor_start` completo (config, sessão, CSRF e roteamento de proxy) e por `api_route_request`, que inclui a checagem de token em query e o `api_rate_limit_check` (um `INSERT … ON DUPLICATE KEY` e um `SELECT` em `api_rate_limits`, limite de 1000 a cada 60 s para `modulo-distribuido`). Com os 108 POSTs por tela de antes, ~10 telas por minuto já batiam no limite. Não encontrei corte cirúrgico seguro sem mexer na autenticação HMAC ou no RBAC. O lote e o memo atacam a causa (o número de POSTs).
**Recomendação de backlog:** um caminho de boot enxuto para chamadas HMAC stateless de `/db`/`/rotina`, sem sessão nem CSRF de navegador e com rate limit em memória por janela, e reavaliar o limite de 1000/60 s do canal distribuído.

## Validação

- **PHPUnit novo:** `tests/Unit/PHP/ModuloDistribuidoPerformanceReq370Test.php`, 21 testes:
  - cache: 1 `SHOW COLUMNS`, isolamento por site, `ALTER`/`DROP`, CLI;
  - memo: cursor, escrita, rotina, rotina com `leitura`, troca de contexto, não determinismo;
  - lote: 1 POST com deduplicação e memo, `assoc`, site antigo, 403 sem desligar o lote, escrita em sequência, trava do Central, modo local, lote só local sem marcar o canal, validador;
  - stats: texto e regras de exposição.
- **PHPUnit completo (Windows):** 2939 testes. Só falharam `CoreHelpersTest` e `DemoSqliteSeedTest`, por falta de `openssl.cnf` no PHP do Windows (problema anterior ao lote); com `OPENSSL_CONF` apontando para o `openssl.cnf` do Git passam 4/4. A `DemoWasmBundle` falhou na 1ª rodada (hash do conteúdo CRLF) e passou depois da correção (hash LF). **Vitest:** 1410/1410.
- **Revisão independente (Opus 5.5):**
  - 1ª passada: *aprovado com ressalvas*. Corrigidos: o lote só se desliga com 400 (antes, com qualquer erro); header e alerta saem por callback/shutdown; flag `distribuido-ultima-query` só quando algum item foi remoto; rotina com `leitura` preserva o memo; reset dos stats no CLI.
  - 2ª passada: **LIBERADO PARA DEPLOY (Labs locais)**.
  - O interruptor `DISTRIBUIDO_DB_STATS` entrou depois dessa passada e foi revisado junto com a REQ-266.
  - Ficou em aberto: teste de controlador para 400/403 em `queries[]`. A validação é coberta pelo teste do validador.
- **Labs:** `./c2f manager:update-all --target=conn2flow-site-local --skip-css` (2×, 17,5 s e 15,6 s) e `--target=conn2flow-site-distribuido-lab --skip-css` (12,3 s), em sequência, todos com exit 0.
  - O `generated_at` de `gestor/db/data/schema-metadata.json` foi restaurado depois de cada deploy.
  - O Lab Distribuído avisou "DocumentRoot não informado … publicação em `dist/` não completou". Não bloqueia: o fallback `arquivo-estatico` serve os arquivos.
- **Interruptor no Lab:** para medir, acrescentei `DISTRIBUIDO_DB_STATS=true` ao `.env` do Central do Lab (`local=true`; dono `admin:admin`, modo 644 preservados). Preferi não mudar `APP_ENV`, para não alterar o e-mail de outros agentes.

## Medição — CA-5 (Lab, assinatura `SUB-TQ5BZL-EE5AC`)

POSTs contados no access log do Lab Distribuído (lido como root pelo `wsl -d Conn2Flow-Lab`). TTFB do salto `/_distributed/run/` medido com curl, 3 a 4 rodadas a quente.

| Etapa | view POSTs `/db` | view TTFB | lista POSTs `/db` | lista TTFB | `X-C2F-Dist-Db-Stats` (view) |
| --- | --- | --- | --- | --- | --- |
| Antes (REQ-368) | 107 (+1 ping, +1 rotina) | 1,88 s frio · 0,73–0,74 s quente | 99 (+1 ping) | ~0,70 s | — |
| Só Core REQ-370 | 58 | 0,44–0,53 s | 51 | 0,40–0,43 s | `posts=60; queries=58; cache_hits=51; ms=345–430` |
| Core + Site REQ-266 | **14** (+1 ping, +1 rotina) | **0,21–0,22 s** (frio com `abrir`: 0,81 s) | **7** (+1 ping) | **0,16–0,18 s** | `posts=16; queries=17; cache_hits=5; ms=123–141` |

No **Chromium** (Playwright, contexto novo, 1 frio e 3 quentes):
- view: TTFB do iframe de 215 a 263 ms, `load` do pai entre 350 e 506 ms (antes ~1.400–1.600 ms);
- lista: TTFB do iframe de 170 a 232 ms;
- cdnjs: 0 requisições.

A 1ª navegação logo depois do deploy teve TTFB de 2,76 s no documento **pai**, por OPcache frio no Distribuído; ao repetir, deu 65 ms.

Os 14 arquivos do CodeMirror passam por um 302 de `/_distributed/run/<id>/vendor/…` (normalização de prefixo do Core) antes do 200. Custo baixo no quente (`load` do iframe de 289 a 327 ms); fica como candidato a otimização futura, com URL absoluta do vendor dentro do iframe.

Evidências: `memory/raw/active/req370/` (`chromium-view*.json`, `chromium-lista.json`, PNGs e `diag266-lab-paridade.php`). O `php-error.log` do Central mostra o alerta de N+1 (52–60 POSTs) antes do deploy do Site e nenhum alerta depois.

## Pendências

- Homologação humana nos 2 Labs.
- Integração na `main` e release: fora do escopo, aguarda o Arquiteto e o humano. Sem push na `main`, tag ou produção.
- Backlog sugerido: boot enxuto do `/db` (Frente 2.5) e URL de vendor sem 302 no iframe distribuído.

---
id: "BATCH-353"
title: "Consolidação REQ-343, BL-063 (SERVER_NAME no runner SSH), BL-072 (CSRF no iframe distribuído) e release do core"
status: "homologated"
date: "2026-12-09"
author: "executor"
target_repo: "conn2flow"
summary_short: "REQ-343 na main, runner SSH com SERVER_NAME, fallback do .env sem *.invalid e contexto distribuído que não morre com a sessão em uso."
summary_medium: "gestor-v3.1.5 já existia; o operador aprovou gestor-v3.1.6 (CI verde, SHA conferido, Latest). PHPUnit 2372/2372 no Lab, CA-2 no snapphoton.local, beta e dev.snapphoton.com em 3.1.6; produção intocada."
---

# BATCH-353 — REQ-344 (Onda 1, passo 1/3)

- Repositório `conn2flow`, `main`, árvore compartilhada (req-341 de outro agente: `req-341.md` não rastreado e uma linha no `CURRENT.md`, ambos fora dos commits).
- Requisição [REQ-344](../../../human-requests/archive/original/req-344.md). Consolida a [REQ-343](../../../human-requests/archive/original/req-343.md) / [BATCH-352](../../BATCH-352.md).
- Autonomia: supervisionado. Commits locais feitos a pedido da requisição; push, tag e publicação no beta/dev só depois do gate humano.

## 1. Sincronização da `main`

- `main` estava 15 commits atrás de `origin/main`, sem commits locais.
- Colidiam com o upstream 4 derivados sujos do deploy da REQ-343 no Lab (`asset-versions.json`, `schema-metadata.json`, `dashboard.json`, `.tailwind-build-manifest.json`), só carimbos de build CRLF. Backup integral do diff antes de restaurá-los: `C:\Users\otavi\AppData\Local\Temp\claude\s\730183288100\scratchpad\req344-pre-sync-worktree.patch` (30 KB).
- `git merge --ff-only origin/main` → `0442f106`. Os demais 31 derivados (só `asset_version` e EOL) foram restaurados antes do commit, como manda a memória de execução.
- **Achado:** `gestor-v3.1.5` **já existe e é a Latest** (08/12, REQ-184 do Lumix), sem a REQ-343. A release desta REQ precisa de outra versão (proposta: `gestor-v3.1.6`) — decisão no gate humano.

## 2. Commits (locais, não enviados)

| Commit | Conteúdo |
| --- | --- |
| `0c420035` | REQ-343: `mercadopago_assinatura_trocar_cartao()`, `mercadopago_assinatura_cartao()`, `mercadopago_card_token_valido()` + `MercadoPagoTrocaCartaoReq343Test` |
| `d23bccc4` | BL-063: `project-transport.sh` exporta `SERVER_NAME` (host da `url`), `config.php` + `bibliotecas/config-env.php` + `ConfigEnvFallbackBl063Req344Test` |
| `5a6cd306` | BL-072: cookie de sessão deslizante no canal distribuído, 401 JSON na rota CSRF sob contexto ausente/vencido, `demo-wasm.allowlist` + `ModuloDistribuidoCsrfContextoBl072Req344Test` |
| `b259866c` | Teste: `SERVER_NAME` escapado por `%q` e entregue ao processo (execução real via `sh -c`) |

Stage sempre com caminhos explícitos; nenhum arquivo da req-341.

## 3. BL-063 — runner SSH e fallback do `.env`

- `project_transport_resolve` lê a `url` do projeto e publica `PT_SERVER_NAME` (só host, minúsculo, sem porta; vazio se não for nome de host simples). `project_transport_remote_exec` prefixa `SERVER_NAME=<host>` dentro do `sh -c`, então vale também com `sudo -u`. Cobre `updates-manager-database.sh` e `synchronize-project.sh` (os dois usuários do `remote_exec`).
- `config.php`: fallback de `autenticacoes/` via `gestor_config_env_candidatos()` — descarta `*.invalid`, coloca primeiro as pastas cujo `.env` tem `DB_DATABASE` com valor, preserva a ordem do resto. A pasta do domínio continua com precedência.
- **CA-2 no Lab:** `./c2f manager:update-all --target=snapphoton-local --transport=ssh --skip-css` → `exit=0`, `Database updates completed successfully!`, `Full manager update pipeline completed successfully!`, sem `Access denied`, **com as 5 pastas `*.invalid` ainda em `autenticacoes/`** (não removidas: DEC-136). Log: `C:\Users\otavi\AppData\Local\Temp\claude\s\730183288100\scratchpad\req344-ca2-manager-update-all.log`. O `ERROR DocumentRoot não informado` é o `dist/` local, benigno.

## 4. BL-072 — 401 em `/_distributed/run/<id>/_gestor-csrf-token/`

### Diagnóstico (access log do nginx do beta, somente leitura)

- Todos os 401 têm **0 bytes**: não são `AUTH_EXPIRED` (JSON) nem o shell HTML de `modulo_distribuido_sem_contexto()` com instalação; batem com `modulo_distribuido_sem_contexto()` sem `_gestor_md_app` → `distributed-context-<id>` ausente da sessão.
- Idade dos contextos (primeira requisição com o id):

| Contexto | Criado | Resultado às 15:54–16:07 |
| --- | --- | --- |
| `5df5a512…` | 09/12 11:13 | 401 |
| `44aae5f3…` | 09/12 11:22 | 401 |
| `7a804712…` | 09/12 11:52 | 401 |
| `cf8c393f…` | 09/12 11:57 | 401 |
| `7ee9d2de…` | 08/12 14:44 | 401 |
| `b350f351…` | 09/12 15:39 | 200 |
| `a3f52502…` | 09/12 15:55 | 200 |

- `SESSION_LIFETIME=10800` (3 h) no beta. O contexto vive na sessão; o cookie da sessão nascia com validade fixa (`criação + 3 h`) e nunca era renovado — só o `acesso` no banco deslizava. Causa no Core.
- Agravante: contexto ainda na sessão, mas vencido → `modulo_distribuido_contexto_renovar()` respondia 302 para a origem do cliente, que o `fetch` da renovação não segue.

### Correção

- `gestor_sessao_iniciar()`: no canal distribuído (`distributed-cookie`), reemite o cookie de sessão com `Expires = agora + session-lifetime`. Fora do canal nada muda.
- `modulo_distribuido_central_rota()`: GET de `_gestor-csrf-token` com contexto ausente → 401 JSON `{"code":"DISTRIBUTED_CONTEXT_EXPIRED","authenticated":false}`; com contexto vencido → o mesmo 401 + `X-Gestor-Auth-Redirect` para `https://<cliente>/_distributed/frame/<rota>/` (só https e só `/_distributed/frame/`, sem CR/LF). Nenhum token é emitido sem contexto: o CSRF fora e dentro do canal não enfraquece.
- **Limite que fica:** aba parada além da janela de inatividade continua precisando de reentrada (correto). Com contexto já fora da sessão o Core não conhece a instalação; o `global.js` cai em `<raiz>signin/` dentro do iframe e vê a tela vazia de antes. Handoff: abrir BL para o `global.js`/`distributed-frame.js` usar `data-distributed-parent` como reentrada nesse caso (não feito aqui: mudaria asset JS, Categoria C).

## 5. Validação

| Verificação | Resultado |
| --- | --- |
| PHPUnit local (PHP 8.5.8, Windows) `Bl072Req344\|Bl063Req344\|ModuloDistribuido\|Csrf\|MercadoPago` | OK, 279 testes, 1572 asserções (4 pulados: casos bash no Windows) |
| `DemoWasmBundleTest` + `DemoPacoteTest` | OK, 19 testes, 4468 asserções (allowlist renovado com SHA-256 LF de `gestor.php`, `modulo-distribuido-protocolo.php`, `config.php`, `mercadopago.php` e o novo `config-env.php`) |
| Suíte completa no `ssh lab` (clone LF de `b259866c`, PHP 8.5.12) | **OK, 2372 testes, 26 999 asserções, 0 falhas** (8 pulados por ambiente) |
| Focados no Lab (REQ-340, REQ-343, BL-063, BL-072, Demo, transporte SSH) | OK, 150 testes, 653 asserções |
| Lab `snapphoton.local` após o pipeline | `config-env.php`, `modulo_distribuido_csrf_contexto_resposta()` e `mercadopago_assinatura_trocar_cartao()` no destino; home HTTP 200 |

## 6. Release `gestor-v3.1.6` e staging

- **Gate humano (09/12):** operador escolheu `gestor-v3.1.6` (a `3.1.5` já era a Latest).
- `release.sh` exige árvore limpa inclusive de não rastreados (impossível com a req-341 de outro agente); os mesmos passos foram feitos à mão, sem worktree: `9ae56bcb` (CHANGELOG/README), `version.php patch` + `atualizacao-dados-recursos.php` neste checkout (como na 3.1.5: tokens são `hash_file` dos bytes locais; no clone LF do Lab o gerador mudava 35 tokens e não tinha o Tailwind nativo), allowlist renovado só com arquivos da geração (18), commit `b28437b1`, tag anotada e `git push --atomic origin main gestor-v3.1.6`.
- CI `Release Gestor gestor-v3.1.6` (run 48390653537): **success**. Latest = `gestor-v3.1.6`. ZIP 19 385 941 bytes, SHA-256 `104d9d302e254a75a9a7cfbd911ecec846141e2a92a031452515c8347f01fbe6` conferido; `config.php` = 3.1.6, `bibliotecas/config-env.php` e `bibliotecas/mercadopago.php` no pacote.

| Destino | Resultado |
| --- | --- |
| Lab `snapphoton.local` | `manager:update-all --target=snapphoton-local --transport=ssh --skip-css` exit 0 (CA-2), código da REQ-343/344 no destino, home 200 |
| `beta.conn2flow.com` | `atualizacoes-sistema.php --domain=beta.conn2flow.com --tag=gestor-v3.1.6 --backup` como `conn2flow`: 15 arquivos copiados, backup `full/20261209-165449`, mas a sincronização de dados caiu (ver achado 1). Refeita em processo novo: `SERVER_NAME=beta.conn2flow.com atualizacoes-banco-de-dados.php --debug --log-diff` exit 0, 133 hooks. Signin 200. `GET /_distributed/run/<id inexistente>/_gestor-csrf-token/` → `401` `{"code":"DISTRIBUTED_CONTEXT_EXPIRED"}` (antes: 401 de 0 bytes) |
| `dev.snapphoton.com` | Mesmo procedimento como `snapphoton`: backup `full/20261209-165658`, banco em processo novo exit 0, 37 hooks, home 200; `config-project.php` com o mesmo md5 antes e depois (`e1e26967e3c9`) |
| Produção | Não tocada: `conn2flow.com` segue 3.1.4 e `snapphoton.com` 3.1.5 |

Logs na VPS: `/root/req344-beta/{core,banco}-3.1.6.log` e `/root/req344-dev/{core,banco}-3.1.6.log`.

### Achados para o Arquiteto (propostas de BL; o backlog não é escrito pelo Executor)

1. **Atualizador CLI 3.1.4 → 3.1.6 perde a sincronização de dados**: o `atualizacoes-sistema.php` em execução é o antigo, já carregou o `db-data.php` antigo, e o `require_once` do novo `atualizacoes-banco-de-dados.php` chama `db_data_prepare_row()` (nova na 3.1.5) → fatal e rollback. Contorno validado: rodar a atualização de banco em processo novo logo depois. Correção sugerida: executar a etapa de banco sempre em subprocesso (ou `function_exists` + reinclusão). O `MySQL server has gone away` do BATCH-349 continua no registro de `atualizacoes_execucoes`.
2. **Reentrada do iframe com contexto já fora da sessão**: o Core não conhece a instalação; o `global.js` cai em `<raiz>signin/` dentro do iframe (tela vazia). Usar `data-distributed-parent` do `distributed-frame.js` como reentrada (Categoria C, asset JS).

## 7. Relatório para o AI Workspace (REQ-081)

1. **Contexto:** `conn2flow`, REQ-344 / BATCH-353, consolidação + 2 bugs + release.
2. **Atritos:** a REQ pedia `gestor-v3.1.5`, já publicada no dia anterior por outra REQ; o pipeline em checkout CRLF reescreve ~35 derivados que colidem com o `ff` e com o allowlist do Demo (um laço "renovar até passar" chegou a aprovar `asset_version` sujo e foi desfeito).
3. **Lacunas nas skills:** `c2f-executor-agent` não manda conferir `gh release list` antes de aceitar o número da release; não diz que o laço do allowlist só deve tocar arquivos de fonte do lote.
4. **Solução validada:** backup do diff → restaurar derivados à `HEAD` → `ff-only`; allowlist só com os arquivos do commit; access log do nginx (código + bytes) separou as três causas possíveis de 401 sem tocar no banco.
5. **Sugestões:** na skill do Executor, (a) "release: confirmar que a tag não existe (`git ls-remote --tags origin`)"; (b) "allowlist do Demo: restaurar derivados antes do laço".

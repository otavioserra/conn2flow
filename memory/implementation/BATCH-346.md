---
id: "BATCH-346"
title: "Scanner linear, banco_query fail-closed e payloads grandes nos módulos distribuídos"
status: "implemented-pending-review"
date: "2026-12-07"
author: "executor"
target_repo: "conn2flow"
summary_short: "Fim do estouro do PCRE a partir de 10 KB que fazia escritas do painel distribuído caírem no banco do Central."
summary_medium: "REQ-337 P0. Scanner O(n) sem regex, banco_query fail-closed, tetos 4 MB/8 MB com gzip. Publicado em beta.conn2flow.com e dev.snapphoton.com, dados saneados e E2E real sem vazamento."
---

# BATCH-346 — REQ-337

[Requisição](../human-requests/req-337.md) · Topologia `dupla` · Autonomia `autonomo_monitorado` · Categoria A.

- Raiz: `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Sem worktree.
- Branch: `feat/req-337-distribuido-scanner-linear-fail-closed`, criada a partir de `063d17b8`.
- Commit do código: `ec19e150`. Não houve push.

## Execução

- [x] Scanner linear em `modulo_distribuido_sql_tabelas()` com o helper `modulo_distribuido_sql_mascarar_literais()`.
- [x] Trava fail-closed em `banco_query()`.
- [x] Tetos de 4 MB (SQL) e 8 MB (envelope), gzip na ida e na volta e trava anti-zip-bomb.
- [x] Testes PHPUnit de 20 KB, 100 KB, 1,5 MB, fail-closed, tetos e gzip.
- [x] Publicação em `beta.conn2flow.com` e `dev.snapphoton.com`. `conn2flow.com` e `snapphoton.com` não foram tocados.
- [x] Saneamento do `conn2flow_beta` e do `snapphoton_dev`, com backup antes.
- [x] E2E real no painel `/subscriptions-plans/` do Dev, dentro do iframe do Central beta.

## Implementação

| Arquivo | Mudança |
| --- | --- |
| `gestor/bibliotecas/modulo-distribuido-protocolo.php` | `modulo_distribuido_sql_mascarar_literais()` percorre o SQL em O(n) com `strcspn`, sem PCRE. Trata `\`, `''`, `""` e crases, e devolve `false` com aspas abertas. `modulo_distribuido_sql_tabelas()` devolve `false` quando falha ou não acha tabela; antes devolvia `[]`. Criadas as constantes `MODULO_DISTRIBUIDO_SQL_MAX_BYTES` (4 MB), `MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES` (8 MB) e `MODULO_DISTRIBUIDO_GZIP_MIN_BYTES` (2 MB). `modulo_distribuido_corpo_entrada()` descompacta `Content-Encoding: gzip` com teto de 8 MB. `validar_envelope()` usa o teto novo e registra a rejeição. |
| `gestor/bibliotecas/banco.php` | Com o contexto distribuído ativo, uma consulta que o parser não entende (`false` ou vazio) é bloqueada se escreve ou cita tabela protegida. Escrita aqui é tudo o que não começa por `SELECT`/`SHOW`. O log registra o motivo e o tamanho, nunca o SQL. Consulta legítima de tabela local que não é protegida segue local. |
| `gestor/bibliotecas/modulo-distribuido.php` | `sql_segura()` usa o teto de 4 MB, registra a rejeição e pula até a próxima aspa com `strcspn`. `enviar()` recusa envelope acima de 8 MB. Corpo acima de 2 MB vai em gzip, com o HMAC calculado sobre o JSON. `http_post()` passa `CURLOPT_ENCODING => ''`. |
| `gestor/controladores/api/api-module-distributed.php` | O corpo passa por `modulo_distribuido_corpo_entrada()` antes do HMAC. A resposta do `db` acima de 8 KB volta em gzip quando o Central aceita e o `zlib.output_compression` está desligado. |
| `gestor/controladores/api/api-module-central.php` | O corpo também passa por `modulo_distribuido_corpo_entrada()`. |
| `cli/demo-wasm.allowlist` | Hashes de `banco.php` e dos dois `modulo-distribuido*.php` atualizados, calculados em LF. |
| `tests/Unit/PHP/ModuloDistribuidoScannerLinearReq337Test.php` | 9 testes. |

Compatibilidade: o gzip na ida só entra acima de 2 MB, o antigo teto do envelope, que uma instalação sem a REQ-337 já recusava. Abaixo disso, o tráfego é igual ao de antes.

## Validação

- Reprodução no PHP 8.5.8 local com a regex antiga: 5 KB ok; 10 KB, 20 KB, 100 KB e 1,5 MB deram `JIT stack limit exhausted`.
- Os testes novos passam (9 testes, 52 asserções). Rodados contra o código antigo (stash), 6 falharam e 3 deram erro: eles detectam o bug.
- PHPUnit completo no `ssh lab` (Linux, LF): a base `063d17b8` teve 2.307 testes e 29 falhas; a branch, 2.316 testes (+9) e as **mesmas 29 falhas** (diff vazio). As falhas são de Dashboard*, CssRegeneracao, Manutencao e TailwindRecursos e existiam antes. No Windows, as 21 falhas são as mesmas da base, mais o CRLF conhecido do `TailwindRecursosTest`. `DemoWasmBundleTest` ficou verde depois da atualização do allowlist.
- Vitest: 777/777.
- Árvore `gestor-v3.1.2` com o patch (a mesma que foi publicada), no lab:
  - `ModuloDistribuido|Banco|Api`: 242 testes. A única falha nova é o teste fail-closed, que usa SQLite local, e a 3.1.2 não tem SQLite.
  - Script `mysqli` sem conexão: >4 MB, `REPLACE` e escrita com `#` deram `false`; INSERT e UPDATE de 75 KB foram ao remoto (2 envios).
  - Na 3.1.2 sem o patch, a escrita com comentário caiu em `banco_conectar()` local.

## Publicação (staging da VPS `prod`)

A `main` traz 11 commits do Modo Demo (REQ-330..333), ainda `implemented-pending-review`. Para não levar esse trabalho ao staging, o artefato foi a release oficial com só o patch da REQ-337:

1. O `gestor.zip` da `gestor-v3.1.2` foi baixado na VPS, com SHA-256 `a02d70ab…` conferido.
2. As 5 entradas foram trocadas pelo patch (`git apply` sobre a árvore da tag, sem conflito) e o zip resultante tem SHA-256 `b2ff675b6dfc8d0454becff09848fa6d8d60a27048d4b0ecb447f99917886e39`.
3. Antes da troca, os hashes das 5 entradas eram iguais aos instalados nos dois destinos.
4. O atualizador oficial rodou em cada destino com `--local-artifact --tag=gestor-v3.1.2-req337 --only-files --backup`, como o dono da conta.

| Destino | Resultado |
| --- | --- |
| `beta.conn2flow.com` (como `conn2flow`) | exit 0, 0 ERROR, verificação pós-atualização HTTP 302. Backup completo em `conn2flow-gestor/backups/atualizacoes/full/20261207-164123/` (9.263 arquivos). Disco × zip: 1.851 iguais e 22 diferentes, todos do projeto e preservados como choque (`db/data`, versões de assets, template `.env`). |
| `dev.snapphoton.com` (como `snapphoton`) | exit 0, 0 ERROR, HTTP 302. Backup em `backups/atualizacoes/full/20261207-164308/` (3.142 arquivos). 1.853 iguais e 20 do projeto. |
| `conn2flow.com` e `snapphoton.com` | Não foram tocados. `banco.php` segue com mtime de 21/10 e 25/09. |

Artefato, logs e scripts ficaram em `/root/req337/` na VPS. O zip também ficou em `<site>/conn2flow-github/`, fora do `public_html`.

## Saneamento (`/root/req337/saneamento.sql`)

- Backups prévios: `conn2flow_beta-plans-antes-20261207-164459.sql.gz` e `snapphoton_dev-plans-antes-20261207-164459.sql.gz`.
- `conn2flow_beta.subscriptions_plans`: as PKs 14 (`gestor-pro`) e 15 (`gestor-pro-mensal`), criadas às 16:06 e 16:13 pelo vazamento, foram removidas (2 linhas). Não havia pagamento vinculado a elas no beta. O operador pediu a remoção e não a migração, então esses dois planos não existem no Dev.
- `snapphoton_dev.subscriptions_plans_payments`: a PK 19 foi restaurada. O backup indicado na REQ (`/root/req183-dev-backup/…152942.sql.gz`) e o backup Hestia das 05:11 só têm as PKs 1–12, porque os planos SnapPhoton entraram no Dev depois das 15:29. A PK 18 do Dev é cópia da PK 17 de `snapphoton_site`. Uma leitura com **apenas SELECT** na produção mostrou que a origem da PK 19 é a PK 35. Valores: `hosting`, `subscription`, 49.00 BRL, `price_1U19TdHsaUG3E2yV3Tohymu5`/`price_1U19q9HsaUG3E2yVvBDq3ksR`, `Assinar`, `R$ 49,00/mês`, `catalog`, `academico`. A nota restaurada tem os mesmos bytes (HEX) da origem.

## E2E real

O script é [`req337-e2e-subscriptions-plans.mjs`](../validation/req337-e2e-subscriptions-plans.mjs). A sessão veio de `auth:cookie --project=snapphoton-dev-inspecao` e o fluxo é `https://dev.snapphoton.com/subscriptions-plans/`, com o iframe em `beta.conn2flow.com/_distributed/run/<ctx>/subscriptions-plans/`. Antes, o `conn2flow_beta` tinha 12 planos, último `updated_at` em 2026-10-15 18:03:39, e 12 pagamentos com PK máxima 14.

| Passo | Resultado no `snapphoton_dev` | `conn2flow_beta` |
| --- | --- | --- |
| Editar e salvar o Plano Essencial sem mudar nada (`css_compiled` de 16.237 bytes no formulário) | Alerta "Plano salvo com sucesso!". Versão 18→19, `updated_at` 16:47:31, `css_compiled` recompilado com 15.179 bytes. O pagamento `hosting` 49.00 `catalog`/`academico` foi preservado; a tela regrava as linhas, então ele agora tem a PK 27. | Sem mudança |
| Criar o plano `e2e-req337-plano-grande` | PK 19 criada às 16:48:57 e listada na hora. O servidor ignora o `css_compiled` do formulário e recompila do HTML (vazio, então NULL). | Sem mudança |
| Salvar esse plano com HTML de 58 KB (180 cartões Tailwind, `'`, `"`, `\`) e CSS autoral de 54 KB com `/* */` e `\'` | Versão 2, `LENGTH(html)=58238` e `LENGTH(css)=54638`: um UPDATE com ~113 KB de literais. | Sem mudança |
| Desativar o plano fictício pelo botão Excluir do painel | `status='D'`, versão 3 | Sem mudança |

Ao final, o `conn2flow_beta` seguia com 12 planos, o mesmo `MAX(updated_at)` e os mesmos 12/14 pagamentos. Não houve erro de console. Os logs de erro do nginx e do PHP-FPM do beta e do Dev, depois da publicação, não têm nenhuma linha de `MODULO-DISTRIBUIDO`, `JIT`, `fail-closed` ou erro fatal.

Limite do E2E: o `css_compiled` acima de 50 KB não foi reproduzido pela tela, porque o servidor recompila esse campo a partir do HTML. O tamanho foi exercitado pelo HTML e pelo CSS autoral (~113 KB no mesmo UPDATE). O PHPUnit cobre o `css_compiled` de 75 KB, 1,5 MB e 3 MB.

## Pendências

- Revisão do Arquiteto Master e homologação humana.
- Levar a correção à produção exige release. O beta e o Dev ficam em `gestor-v3.1.2-req337`, fora da trilha de tags. A próxima release com a REQ-337 os alinha pelo atualizador.
- Os planos `gestor-pro` e `gestor-pro-mensal` precisam ser recriados no Dev se ainda forem desejados.

## Relatório para o AI Workspace (REQ-081)

1. **Contexto:** conn2flow, REQ-337 / BATCH-346, correção P0 de segurança no Core com publicação em staging e saneamento de dados.
2. **Atritos:**
   - A `main` tinha trabalho não homologado (Modo Demo) e o staging só recebe Core por release. Isso levou à montagem de um artefato 3.1.2 com o patch, usando `--local-artifact`.
   - O backup citado na REQ não continha a linha perdida. A origem só apareceu cruzando PKs com a produção, em somente leitura.
   - O `css_compiled` é recompilado pelo servidor e não serve para provar payload grande pela tela.
   - O heredoc do Bash quebrou as barras da reprodução da regex. É a armadilha conhecida: o script foi reescrito com Write.
3. **Lacunas nas skills:**
   - `c2f-project-pipeline-and-tasks` e `c2f-executor-agent` não descrevem como levar um hotfix do Core a um staging remoto sem release. A via `atualizacoes-sistema.php --local-artifact` com o zip da tag e o patch não está documentada.
   - `c2f-agent-visual-inspection` não menciona que o alerta da Interface V2 deixa o modelo "Erro na Requisição" oculto no DOM, o que gera falso positivo em seletores de mensagem.
4. **Solução validada:**
   - Zip oficial da tag com as entradas do patch substituídas, checksum do zip resultante e, depois do `--only-files --backup`, conferência do disco contra o zip.
   - Comparação de falhas base × branch no `ssh lab` com `git archive` e `diff` das listas.
5. **Sugestões:**
   - Documentar em `c2f-project-pipeline-and-tasks` a receita "hotfix de Core em staging remoto (tag + patch + `--local-artifact`)", com a ressalva de que a produção continua só por release.
   - Em `c2f-agent-visual-inspection`, filtrar alertas por visibilidade (`offsetParent !== null`).

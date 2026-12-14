---
id: "REQ-351-DIAGNOSTICO"
title: "Diagnóstico da lentidão do pipeline do CLI e das suítes de teste (rascunho)"
status: "draft"
date: "2026-12-14"
author: "executor"
req: "REQ-351"
batch: "BATCH-361"
---

# REQ-351 — Diagnóstico (rascunho do Executor)

Raiz medida: worktree `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352` (branch `feat/req-352-ui3-conformidade-e-navegacao`), Lab = `ssh lab` (WSL Ubuntu, PHP 8.5.12, git 2.34.1, 24 núcleos), lendo o repositório por `/mnt/c` (dentro do OneDrive). Medições de 2026-12-14.

## 1. Tempos medidos

| O quê | Onde | Tempo de parede | Observação |
|---|---|---|---|
| PHPUnit completo (2.564 testes) | `ssh lab`, `/mnt/c` | **2 min 21 s** (`real 2m21,3s`; `user 17,6 s`, `sys 10,7 s`) | CPU ≈ 20 % do tempo de parede: o resto é espera de E/S. 32 falhas preexistentes ou de outras partições (CRLF, DemoWasm, Dashboard*) |
| PHPUnit, soma dos tempos dos testes (JUnit) | idem | 75,8 s | ~63 s ficam fora dos métodos de teste (carga de arquivos, `setUpBeforeClass`, bootstrap) |
| PHPUnit com 1 classe pequena (16 testes) | idem | 2,3 s (PHPUnit relata 0,24 s) | ~2 s de partida só para carregar arquivos por `/mnt/c` |
| `c2f db:test --filter=StageTimerReq351Test` (já instrumentado) | idem | 2,8 s | ver amostra da saída na seção 4 |
| Classes mais lentas | idem | IconesLucideReq240 7,7 s; UsuarioHierarquiaReq297 7,2 s; DemoSqliteSeed 6,1 s; PainelTailwindDriftReq225 5,9 s; SecurityStaticGuard 3,0 s | as 5 somam 30 s (40 % da soma dos testes) |
| Vitest completo (94 arquivos, 958 testes) | Windows, `npx vitest run` | **6,9 s** (Vitest relata 6,25 s) | não é gargalo |
| `git status` — worktree | Windows (fsmonitor ligado) | 0,04 s (3 execuções: 0,040 / 0,034 / 0,040) | 26 entradas |
| `git status` — raiz `conn2flow` | Windows (fsmonitor ligado) | 0,04 s (0,041 / 0,037 / 0,038); sem fsmonitor 0,055 s | 53 entradas |
| `git status` — `conn2flow-site` | Windows, sem fsmonitor | 0,077 s | — |
| `git status` — raiz `conn2flow` | **WSL (`ssh lab`) em `/mnt/c`** | **53,2 s** | **1.994 entradas** fantasmas (CRLF da cópia de trabalho Windows vs. git do WSL sem `core.autocrlf`) |
| `find gestor -type f` (3.624 arquivos) | Windows / WSL `/mnt/c` | 0,13 s / 1,80 s | acesso a arquivo pelo WSL em `/mnt/c` é ~14× mais lento |
| `gestor/db/data` | Core | 14 MB (`PaginasData.json` 7,8 MB) | — |
| `gestor/db/data` | `conn2flow-site` | **228 MB** (`PaginasData.part-001/002` 84 + 84 MB, `PublisherPagesData.json` 57 MB) | mais 126 + 126 MB em `conn2flow-site/temp/req167-*` (cópias antigas) |

## 2. Parecer por suspeita

| # | Suspeita | Parecer | Evidência |
|---|---|---|---|
| 1 | `gestor/db/data` de 214 MB lido e regravado inteiro | **Confirmada para o Site; descartada para o Core** | Core tem 14 MB. Site tem 228 MB. `atualizacoes-banco-de-dados.php:733` faz `SELECT * … fetchAll` por tabela, e o JSON é lido inteiro (`json_decode(file_get_contents())`, linhas 87 e 221): o `project:deploy` do Site carrega o acervo inteiro duas vezes na memória (banco + JSON). Já é o BL-027. `jsonWrite` já não regrava conteúdo igual (linha 219). |
| 2 | Repositórios no OneDrive (sincronização/antivírus) | **Confirmada como principal custo dos testes no Lab — mas o fator medido é `/mnt/c` (WSL → NTFS), não isolado do OneDrive** | PHPUnit: 17,6 s de CPU para 141 s de parede. `find` 14× mais lento em `/mnt/c`. Uma classe pequena leva 2,3 s só de partida. O efeito exclusivo do OneDrive (vs. outra pasta NTFS) não foi isolado: exigiria cópia fora do OneDrive, fora do escopo deste lote. `tailwind_recursos_rename` já tem novas tentativas por trava do OneDrive/antivírus (req-197), sinal de que o conflito existe. |
| 3 | Comandos esperando stdin sem avisar | **Descartada para stdin; confirmada uma espera silenciosa e um risco de travamento** | Todo `proc_open` do CLI fecha o stdin do filho (`fclose($pipes[0])`); SSH com `BatchMode=yes` + `ConnectTimeout=15` (`SshRemoteTransport.php:173`, `project-transport.sh:285`); terser com `npx --no-install`. Nenhum `STDIN`/`readline` nos caminhos do pipeline. Porém: (a) `deploy-project-v2.sh:101` envia o ZIP por `curl -s` **sem `--max-time`**: o servidor processa o deploy inteiro dentro dessa requisição, sem nenhuma saída — espera muda e sem limite; (b) `runShell`, `ResourcesSyncCommand`, `CssRebuildCommand` e `DbTestCommand` leem o stdout até o fim e só depois o stderr: se o filho escrever mais de ~64 KB em stderr (avalanche de warnings PHP), o filho bloqueia na escrita e o pai no `fgets` — **travamento permanente**. E os warnings só aparecem no fim, contrariando "sem supressão de warnings". (c) a espera pela trava de deploy (até 30 min) já avisa periodicamente; agora também aparece como `[extra]` com tempo. |
| 4 | ~7.300 arquivos com diferença só de fim de linha encarecendo `git status` | **Descartada no Windows; confirmada no WSL** | No Windows (`core.autocrlf=true`, fsmonitor e untrackedCache ligados) o `git status` leva 0,04 s. Pelo `ssh lab` na mesma árvore: 53 s e 1.994 entradas fantasmas (o git do WSL não tem `autocrlf` e vê toda a cópia CRLF como modificada; também avisa `Empty last update token` do fsmonitor). Agentes que rodam git pelo `ssh lab` pagam isso e veem uma árvore "suja" falsa. |
| 5 | Derivados regravados sem mudança real | **Confirmada** | Na raiz `conn2flow`, 35 arquivos ` M` e só 5 com mudança real ignorando CR (`git diff --ignore-cr-at-eol`): os 30 `*.precompiled.css` são regravados com LF sobre a cópia CRLF. Causa 1: `tailwind-recursos.php:1099` grava o `.precompiled.css` compilado sem comparar com o existente (o `browser-contract.css`, linha 693, compara hash). Causa 2: `schema-metadata.json` carrega `generated_at => date('c')` (`atualizacao-dados-recursos.php:1610`), então muda a cada execução e derrota o "não regrava igual" do `jsonWrite`. O custo em tempo é pequeno; o custo real é árvore suja, `rsync -u` reenviando e commits arrastando derivados. |
| 6 | `wait_timeout` de 10 s nos hooks do atualizador | **Confirmada na via CLI de `atualizacoes-sistema.php`; já corrigida nas vias web, API e no atualizador de banco** | Corrigidas: `atualizacoes-banco-de-dados.php:143` (PDO, 28.800 s, req-279), `atualizacoes_web_recursos()` (`atualizacoes-sistema.php:1388`, só web), `api.php:407` (REQ-286 r2). Falta: `main_update_executar()` pela CLI (`--domain=`) não eleva o `wait_timeout` da conexão global `banco_*`; `hookAfterAll()` → `atualizacoes_hooks_sincronizar()` usa essa conexão depois da etapa longa de banco e cai com "MySQL server has gone away" (BATCH-174, BATCH-175 e BATCH-210 do Site, REQ-223). Não afeta o tempo no Lab (MySQL local com 28.800 s), mas obriga ressincronização manual em produção/beta. Pertence à partição BL-066. |

## 3. Onde o tempo vai (resumo direto)

1. **Testes PHP no Lab:** ~80 % do tempo é espera de disco pelo `/mnt/c`. A suíte gasta 17 s de CPU e 2 min 21 s de relógio. Cinco classes respondem por 30 s da soma.
2. **Deploy do Site:** o volume de 228 MB de `db/data` e a comparação por `SELECT *` (BL-027), mais o envio por `curl` sem limite e sem saída.
3. **`git` pelo WSL:** 53 s por `git status` e ~2.000 falsos modificados.
4. **Vitest e `git` no Windows** não são gargalo.

## 4. Instrumentação entregue (escopo 1)

`cli/src/Support/StageTimer.php` (novo) e uso em `manager:update-all`, `project:update-all`, `project:deploy`, `resources:sync`, `css:rebuild` e `db:test`. `cli/c2f.php` desliga buffers de saída. Comandos aninhados (o `manager:update-all` chama `resources:sync` e `css:rebuild`) imprimem as próprias linhas recuadas. Teste: `tests/Unit/PHP/StageTimerReq351Test.php`.

Amostra real (`ssh lab`, `NO_COLOR=1 php cli/c2f.php db:test --filter=StageTimerReq351Test`):

```
Tests: 16, Assertions: 37, PHPUnit Deprecations: 6.
[etapa 1/1] PHPUnit ... 2,8 s
Tempo total (db:test): 2,8 s
```

Formato esperado no pipeline (do teste):

```
  [etapa 1/2] Compilando recursos em Data.json ... 41,2 s
  [etapa 2/2] Publicando assets em dist/ ... 0,3 s
  Tempo total (resources:sync): 41,6 s
[etapa 2/6] Sincronizando Recursos (Data.json) ... 41,7 s
[extra] Checagem de migrações, trava de deploy e manutenção ... 0,8 s
[etapa 3/6] Sincronizando Arquivos com Ambiente de Testes ... 12,4 s
...
Tempo total (manager:update-all): 1 min 03 s
```

Limite: `project:deploy` mostra só o tempo total do `deploy-project-v2.sh`; as etapas internas (zip, upload, processamento no servidor) pedem instrumentação no próprio script, que está fora desta partição.

## 5. Medições de pipeline (14/12/2026, Lab)

Medido pelo orquestrador via Git Bash no Windows, comandos sequenciais em primeiro plano, logs em `temp/b5/*.log`. Alvo local: `conn2flow-site-local`; alvo distribuído: `conn2flow-site-distribuido-lab`; projeto do deploy: `conn2flow-site-req242-lab`.

| Comando | Execução | Frio/quente | Tempo total | Etapa mais lenta (nome e tempo) | Observação |
|---|---|---|---|---|---|
| `manager:update-all --target=conn2flow-site-local` | 1 | frio | **1 min 47 s** | Sincronizando Recursos (Data.json): 1 min 26 s | arquivos 9,4 s; banco 4,7 s; css 5,0 s; minify 0,2 s; assets 0,9 s |
| `manager:update-all --target=conn2flow-site-local` | 2 | quente | 14,7 s | arquivos 7,3 s | resources:sync 3,1 s; banco 2,5 s; css 0,4 s |
| `manager:update-all --target=conn2flow-site-local` | 3 | quente | 9,5 s | arquivos 4,7 s | resources:sync 1,7 s; banco 1,7 s; css 0,4 s |
| `manager:update-all --target=conn2flow-site-distribuido-lab` | 1 | quente | 14,9 s | n/d | uma única rodada |
| `project:deploy conn2flow-site-req242-lab` | 1 | frio | **6 min 58 s** | `deploy-project-v2.sh` (etapa única): 6 min 58 s | caixa-preta: zip, upload e aplicação no servidor dentro do script |
| `project:deploy conn2flow-site-req242-lab` | 2 | quente | 31,9 s | `deploy-project-v2.sh` | idem |
| `project:deploy conn2flow-site-req242-lab` | 3 | quente | 31,7 s | `deploy-project-v2.sh` | idem |
| `css:rebuild --project=conn2flow-site-req242-lab` | 1 | frio | 6,3 s | n/d | |
| `css:rebuild --project=conn2flow-site-req242-lab` | 2 | quente | 1,7 s | n/d | |
| `css:rebuild --project=conn2flow-site-req242-lab` | 3 | quente | 1,6 s | n/d | |
| `resources:sync` (Core) | 1 | frio | 1,7 s | n/d | Core pequeno (14 MB de `db/data`) |
| `resources:sync` (Core) | 2 | quente | 1,6 s | n/d | |
| `resources:sync` (Core) | 3 | quente | 1,6 s | n/d | |

Suítes (clone LF no Lab): PHPUnit completo em **1 min 43 s** de parede (18 s user, 11 s sys), 2668 testes, 0 falhas; Vitest 961 testes em 6,7 s.

**Conclusão direta:** a demora está em (1) a primeira compilação de recursos a frio (`Data.json` do Site, 1 min 26 s contra 1,7 s a quente) e (2) o `project:deploy` a frio, cujo script é uma etapa opaca de 7 min (quente cai para ~32 s). Próximo passo: instrumentar as subetapas do `deploy-project-v2.sh` (zip, upload, aplicação no servidor).

**Defeitos cosméticos do cronômetro (registrados, não corrigidos):**
- Falta quebra de linha após a saída do `assets:minify`: a linha sai como `... (-54%)[etapa 1/6] Minificando JavaScript ...`.
- As linhas do `css:rebuild` aninhado aparecem duplicadas (uma recuada e uma não recuada, p.ex. `[etapa 1/2] Resolvendo alvo` e `Tempo total (css:rebuild)`).

## 6. Correções propostas (ordenadas por ganho/risco)

| Ordem | Correção | Ganho estimado | Risco | Encaminhamento |
|---|---|---|---|---|
| 1 | Ler stdout e stderr dos subprocessos sem bloqueio (laço com `stream_set_blocking(false)` + leitura alternada, que funciona no Windows onde `stream_select` em pipes falha), num helper único usado por `runShell`, `ResourcesSyncCommand`, `CssRebuildCommand`, `DbTestCommand` | Elimina travamento permanente com muito warning e mostra warnings na hora | Baixo-médio (muda a ordem em que stderr aparece) | Pequeno; pode entrar num lote próprio do CLI com teste de 200 KB em stderr |
| 0 | Instrumentar as subetapas do `deploy-project-v2.sh` (zip, upload, aplicação no servidor) — o deploy a frio gasta 6 min 58 s numa etapa opaca; cache/compilação incremental de `Data.json` a frio no Site (1 min 26 s) | Maior ganho medido (~7 min e ~1,5 min a frio) | Baixo (instrumentação) a médio (cache) | Próximo lote; primeiro instrumentar para decidir |
| 1b | Cosmético do cronômetro: quebra de linha após `assets:minify` e deduplicar linhas do `css:rebuild` aninhado | Legibilidade | Baixo | Pequeno ajuste em `StageTimer`/comandos |
| 2 | `curl --max-time` (ex.: 1.800 s) + `--progress-bar`/mensagem "aguardando o servidor processar" no `deploy-project-v2.sh` | Fim da espera muda e sem limite | Baixo | Dono do script (fora desta partição) |
| 3 | `SET SESSION wait_timeout` em `main_update_executar()` quando `PHP_SAPI === 'cli'` (ou no início de `atualizacoes_hooks_sincronizar()`) | Fim da ressincronização manual de hooks em produção | Baixo | Partição BL-066 |
| 4 | Rodar git só pelo Windows, ou configurar `core.autocrlf=true` no git do WSL (`git config --global` no Lab) e desligar fsmonitor lá | `git status` de 53 s → < 1 s pelo `ssh lab`; some a árvore suja falsa | Baixo, mas é configuração de máquina | Recomendação ao humano |
| 5 | `.precompiled.css`: comparar hash antes de gravar (como `browser-contract.css`); `schema-metadata.json`: não gravar só porque `generated_at` mudou (comparar sem o campo) | Árvore limpa após pipeline, `rsync -u` sem reenvio de 30+ derivados | Baixo | Backlog pequeno (toca `tailwind-recursos.php` e `atualizacao-dados-recursos.php`) |
| 6 | PHPUnit no Lab a partir de uma cópia no disco Linux do WSL (ex.: `git worktree` em `~/`) ou com `--parallel` (paratest) | Estimativa: 2 min 21 s → 30–50 s (CPU é 17 s) | Médio (mais uma árvore para manter; paratest exige isolamento de testes) | Backlog; decisão do humano junto com o item 7 |
| 7 | Mover os repositórios para fora do OneDrive (ou excluir `GIT/` da sincronização) | Não isolado nesta medição; elimina travas de arquivo e competição com sincronização | Médio (mudança de ambiente) | Decisão do humano (limite do lote) |
| 8 | BL-027: comparação por chave + hash e leitura por cursor no atualizador de banco | Deploy do Site com 228 MB dentro de 128 MB de memória e mais rápido | Médio-alto | Já está no backlog (BL-027) |
| 9 | Acelerar as 5 classes mais lentas (IconesLucide, UsuarioHierarquia, DemoSqliteSeed, PainelTailwindDrift, SecurityStaticGuard): cache de varredura de arquivos por processo | ~15–20 s | Baixo | Backlog |
| 10 | Avaliar remover `conn2flow-site/temp/req167-*` (252 MB de cópias de `db/data`) | Menos arquivos para OneDrive/antivírus | Baixo, mas é remoção | **Só com confirmação do operador (DEC-136)** |

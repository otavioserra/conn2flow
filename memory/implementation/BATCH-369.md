---
id: "BATCH-369"
req: "REQ-359"
status: "implemented-pending-review"
date: "2026-12-15"
branch: "feat/req-359-tailwind-build-paralelo-worker"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-369 — Worker Node persistente + pool paralelo na compilação Tailwind por recurso

- **REQ:** [req-359.md](../human-requests/req-359.md)
- **Worktree:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req359` (branch `feat/req-359-tailwind-build-paralelo-worker`, a partir da `main` `6230bb39`).
  - **Motivo:** a árvore compartilhada `conn2flow` estava na branch da REQ-358 com trabalho alheio não commitado (`controles.js`, `controles.min.js`, `tests/Unit/JS/req255-abas-campo-invalido.test.js`, derivados); trocar de branch arrastaria esse WIP. Junctions: `node_modules` e `vendor` → árvore original (desfazer antes do `git worktree remove`).
- **Sem deploy, sem push na `main`.**

## Rodada 1 — implementação e benchmark

### Alterações

| Arquivo | Mudança |
|---|---|
| `gestor/controladores/agents/arquitetura/tailwind-worker.mjs` (novo) | Coordenador Node + `worker_threads` (`--jobs`). Carrega `@tailwindcss/node` e `@tailwindcss/oxide` de `node_modules` uma vez; cada pedido NDJSON (`{id,input,output,cwd,minify}`) é uma compilação isolada na mesma sequência do `@tailwindcss/cli` 4.3.3 (`compile` → fontes do Scanner → `build` → `optimize`). Resposta `{id,ok,bytes,ms}` ou `{id,ok,css}` sem `output`. Cache por thread da varredura automática (`TAILWIND_SCAN_CACHE=0` desliga). |
| `gestor/controladores/agents/arquitetura/tailwind-recursos.php` | `--tailwind-mode=auto\|worker\|cli` (`TAILWIND_MODE`), `--jobs=N` (`TAILWIND_JOBS`, padrão 4, teto 32), `--tailwind-node` (`TAILWIND_NODE`). `auto` usa o worker se os pacotes existem e não há `--tailwind-command`/`TAILWINDCSS_COMMAND` explícito; se o worker não sobe, cai para o CLI. Pool CLI paralelo (`proc_get_status`, stdout/stderr em arquivo); `cli --jobs=1` = caminho sequencial legado. Encerramento com `taskkill /F /T` no Windows. Saídas temporárias em `.tailwind-build/outputs/` e publicação dos sidecars **depois** do lote, na ordem original (avisos F1/F4c, marcador `layouts_cobertos` e manifest iguais ao sequencial). |
| `tailwind-recursos.php` — fila da máquina (pedido do operador na rodada) | `tailwind_recursos_fila_entrar/sair`: `flock` exclusivo em `<temp>/c2f-tailwind-build.lock`; só entra quem tem recurso a compilar (cache quente não espera); avisa "aguardando a fila da máquina" a cada 15 s; o SO solta a trava se o processo morrer. `TAILWIND_QUEUE=0` / `--tailwind-queue=0` desliga; `TAILWIND_QUEUE_FILE` troca o arquivo. Motivo: 12 agentes compilando ao mesmo tempo saturavam a máquina; com o lote em segundos, esperar a vez é mais barato. Ajuste automático de workers pela carga fica como evolução. |
| `cli/src/Commands/ResourcesSyncCommand.php` | Repassa `--jobs` e `--tailwind-mode`. |
| `tests/Unit/PHP/TailwindRecursosTest.php` | +5 testes: fila da máquina com processo concorrente; parsing de jobs/modo; paridade worker (com e sem cache) e pool CLI × CLI sequencial com Tailwind real, isolamento por recurso e ausência de temporários; fallback `auto` → CLI e `worker` falhando alto; falha no pool identifica o recurso e não publica nada. |

### Achados técnicos (medidos)

1. **Gargalo real eram os inputs completos.** Perfil por recurso no Site (`worker --jobs=10`, sem cache): 448 inputs completos (layouts, bundles, páginas com layout por perfil) somaram 2.627 s (~5,9 s cada, varredura automática do projeto inteiro, 276 MB); 1.187 inputs isolados somaram 67 s (57 ms cada). A mesma varredura se repetia 448 vezes com o mesmo resultado → cache por thread.
2. **Vazamento entre compilações paralelas.** O Oxide ignora `.css`, mas lê `*.precompiled.css.tmp-*` e `*.new-*` (teste direto com o `Scanner`). Com saídas temporárias dentro de `resources/`, um layout varrido em paralelo pegava classes do CSS de outro recurso: na 1ª rodada sem a correção, as 8 páginas `3d-catalog-groups` (mesmo HTML-base) saíram com 2 hashes distintos; depois da correção, 1. O modo sequencial legado não sofria disso.

### Benchmark (Windows, 24 núcleos lógicos, prioridade BelowNormal)

Fixture: `git archive` do `conn2flow-site` `6622b0a0d` (`gestor/`, sem `db/data`) no scratchpad, com junction de `node_modules` do Site; Core = esta worktree; `--tailwind-force` → **1.635 recursos** (o deploy típico recompila só as páginas alteradas).

| Motor | jobs | Tempo | CPU pico / média | RAM Node pico | Falhas I/O |
|---|---|---|---|---|---|
| worker, sem cache de varredura | 10 | 317,8 s | 96% / 50% | 3.650 MB | 0 |
| worker + cache | 10 | 58,0 s | 91% / 63% | 3.057 MB | 0 |
| **worker + cache (padrão)** | **4** | **51,6 s** | 87% / 52% | 1.500 MB | 0 |
| cli sequencial (legado) | 1 | não medido inteiro | — | — | — |
| cli pool | 4 / 10 | não medido | — | — | — |

- Interrompido a pedido do operador para liberar a solução: `cli --jobs=1` (referência: ~1 recurso/s no diagnóstico original, 314 páginas ≈ 13 min) e `cli --jobs=4/10`. Calibração em máquina inferior fica para a próxima rodada.
- **Cenários de agente (sem `--force`, mesma fixture):** cache quente, 1.635 em cache: **2,6 s**; 4 páginas alteradas (caso do diagnóstico, antes ~13–16 min no deploy): **4,1 s**.
- RAM do Node inclui ~380 MB de processos alheios (MCP), sempre presentes.
- **Paridade:** sidecars de `worker 4` e `worker 10` idênticos nos 1.637 arquivos; paridade byte a byte com o CLI sequencial provada no teste automatizado (Tailwind real) e no teste isolado (145 bytes idênticos).
- **Padrão escolhido:** `--tailwind-mode=auto`, `--jobs=4`. Mais rápido que 10 e com metade da RAM; com vários agentes compilando ao mesmo tempo, 4 por processo evita saturar a máquina.

### Diagnóstico do cache frio em worktrees (critério 1.3)

- `.tailwind-build-manifest.json` **é versionado** no Core e no Site (v2 nos dois; no Site vazou também um `.tailwind-build-manifest.json.bak-18364-8c908e` para o git: limpar no Site, com confirmação, DEC-136).
- O manifest da worktree `conn2flow-site-req254` foi gerado com o Core da worktree `conn2flow-req352` (3.752 referências `../../conn2flow-req352/`); o do Site principal, com o Core `conn2flow` (6.852 `../../conn2flow/`).
- O fingerprint por chave `core:` + caminho relativo (REQ-284) já é independente da pasta do Core; o que mudou foi o **conteúdo**: `bdedbfdc` (REQ-352, 13/12) e `0eee6889` (REQ-355, 14/12) alteraram `admin-topbar-tailwind`, e os modais de sistema entram em toda página. Compilar o Site contra um Core com esses componentes diferentes invalida legitimamente todas as páginas que dependem deles.
- **Conclusão:** sem bug de fingerprint no Core (sem falso miss por caminho, caixa de drive ou CRLF; testes `testFingerprintIndependeDaPastaDoCoreEDaCaixaDoDrive` e de CRLF verdes). Recomendação operacional: compilar o Site sempre contra o mesmo Core (o da `main`) para manter o cache quente.

### Validação

- PHPUnit (filtro Tailwind: `TailwindRecursosTest`, `TailwindGuardasTest`, `ModaisSistemaTailwindTest`, `Req204LayoutMultiPerfilTest`, `CssRegeneracaoTest`): **78 testes, 316 asserções, 2 falhas pré-existentes** (inclui o teste da fila com processo concorrente) (CRLF no Windows: `CssRegeneracaoTest::testCssRebuildReconheceCheckoutCoreEInstalacaoPlana` e `TailwindRecursosTest::testPaginasAdministrativasIncluemTopbarNoBundleENosDadosGerados`, que falham igual na árvore original sem esta mudança).
- Encerramento limpo: após falha forçada no worker, nenhum `node.exe` do worker ficou órfão (só os processos MCP pré-existentes).

### Rodada 2 — suíte completa e testes CRLF do Windows

- Vitest: **1.013/1.013** (98 arquivos).
- PHPUnit completo no Windows, antes desta rodada: 2.764 testes, 30 falhas + 1 erro. Uma falha era desta REQ: `SecurityStaticGuardTest::testExecucaoDeProcessoSoNaAllowlist` (3 `proc_open` novos em `tailwind-recursos.php`, todos em array com `bypass_shell`; allowlist 1 → 4 com justificativa).
- As demais eram buscas de trecho com `\n` fixo contra o checkout CRLF do Windows (só nos testes; o produto já normaliza): `TailwindRecursosTest` (topbar), `CssRegeneracaoTest`, `ManutencaoReq210Test`, `Req356McpServidorTest` e os 26 testes `Dashboard*` (o recorte do fonte por âncora quebrava e gerava parse error). Corrigidas normalizando o texto lido.
- Sobram 2 de ambiente (OpenSSL sem `openssl.cnf` no PHP do Windows): `CoreHelpersTest::testCriptografiaBasicaComChavesRsa` e `DemoSqliteSeedTest`.

### Pendências

- [x] Vitest e PHPUnit completo no Windows (Rodada 2).
- [ ] Benchmark `cli --jobs=1/4/10` e calibração em máquina inferior.
- [ ] Integração na `main` (depende de autorização do operador) para os agentes passarem a usar o motor.
- [ ] Revisão do Macro-Arquiteto.

### Relatório de dificuldades e aprendizados (REQ-081)

1. **Contexto:** Core `conn2flow`, REQ-359 / BATCH-369, desempenho do pipeline.
2. **Atritos:** árvore compartilhada com WIP alheio (worktree obrigatória); fixture fora do repositório não resolve `@import "tailwindcss"` sem `node_modules` acima.
3. **Lacunas nas skills:** `c2f-tailwind-css-architecture` não registra que a detecção automática lê arquivos sem extensão `.css` (como `*.tmp-*`) nem o custo da varredura do projeto inteiro por layout/bundle.
4. **Solução validada:** worker persistente + cache de varredura + temporários fora da árvore varrida: de 317,8 s para 51,6 s no Site inteiro, com saída estável.
5. **Sugestão:** acrescentar à skill `c2f-tailwind-css-architecture` as flags `--tailwind-mode`/`--jobs` e a regra "nenhum arquivo temporário dentro da árvore varrida durante compilações paralelas".

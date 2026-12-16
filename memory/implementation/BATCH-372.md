---
id: "BATCH-372"
req: "REQ-362"
status: "implemented-pending-homologation"
date: "2026-12-16"
branch: "feat/req-362-ui3-fechamento-distribuido-e-consolidacao"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-372 — UI 3.0 Fechamento (Distribuído, Empty State, Abas FLIP, Lousa) e Consolidação na `main`

- **REQ:** [req-362.md](../human-requests/req-362.md), com o adendo humano da fluidez da Lousa (§3.1, CA-6b) registrado durante a execução.
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, sem worktree. Branch `feat/req-362-ui3-fechamento-distribuido-e-consolidacao` criada de `feat/req-361-...` (`2adab15c`).
- **Repasse:** nativo (Agent tool). Opus 5.5 e Sonnet 5.5 em esforço médio, pico de 4 simultâneos, dono único por arquivo. O orquestrador não editou código: rodou suítes, pipelines, merges e commits.
- **Destinos:** só os 2 Labs locais. Sem push na `main`, tag, release ou ambiente remoto.
- **Concorrência:** outra sessão criou `req-363.md`, `req-364.md` e BL-090/091/092 (e alterou `memory/backlog/index.md`) durante o lote. Esses arquivos ficaram intactos e fora dos commits, assim como `req-359.md` e `BL-085`.

## Preflight (FEAT-028)

- `mdd req preflight req-362 --path <raiz>` → **código 1**: found 16, planned-creation 4, 5 `missing`. Os 5 são rotas de Lab lidas como caminhos de arquivo (`distribuido-conn2flow.local/products/`, `conn2flow.local/3d-catalog/`, `conn2flow.local/dashboard/`, `3d-catalog/`): falso positivo, não erro confirmado. 0 falhas de leitura.
- 4 frentes num repositório, fatiadas por arquivo.

## Ondas

A auditoria da Onda 0 ficou embutida no início de cada partição (cada dono reproduziu no Chromium antes de corrigir), para evitar o repasse duplo.

| Onda | Partição | Modelo | Arquivos (dono único) | Resultado |
|---|---|---|---|---|
| 1 | 1A distribuído | Opus | `distributed-frame.js`, `modulo-distribuido-app.css` (pt-br/en) | ver CA-1/2/3 |
| 1 | 1B Empty State | Sonnet | `interface-listar-tailwind.{js,php}`, componente pt-br/en, `variables.json`, `controles.css` | ver CA-4 |
| 1 | 1C abas FLIP | Sonnet | `controles.js` | ver CA-5 |
| 1 | 1D Lousa | Opus | `gestor/modulos/dashboard/**` | ver CA-6/6b |
| 2 | Revisão independente | Opus | somente leitura | 0 bloqueantes, 2 importantes, 5 menores |
| 2 | Correções | 1A, 1B, 1C retomados | os mesmos arquivos | 7 resolvidos + N-1 da rechecagem |
| 3 | V1 Lab distribuído / V2 Lab principal | Opus / Sonnet | somente leitura | aprovados |

### Causas raiz

- **Faixa escura (CA-1):** a Editbar (`dashboard.toolbar.js:166-177`) empurra o `top` de todo `position:fixed` pela altura dela (30 px), exceto `[data-c2f-viewport-positioned]`. A sombra do pai descia 30 px, e o furo seguia na viewport: 30 px de sombra dupla. O V1 da REQ-361 não viu porque o jar do `auth:cookie` não recebe a Editbar. Correção: sombra, loader e seletor ganham o atributo.
- **Scroll duplo (CA-2):** o iframe tinha 736 px para 1876 px de conteúdo, e o `calc(100dvh - 4rem)` não descontava a Editbar. Agora o iframe mede o conteúdo e manda `c2f:distributed:height`. O pai devolve a parte visível (`c2f:distributed:viewport` → `html[data-c2f-fit]`, `--c2f-vp-top/-h/-bottom`), e diálogos, drawers e avisos centralizam nela. Foco, âncora e `scrollIntoView` rolam o pai (`c2f:distributed:reveal`). Proteção anti-laço: piso pelo transbordo real, limite por inversões de sentido e uma retomada.
- **Tela branca em Agendas (CA-3, Core):** o link "Agendas" do `scheduling` (projeto Site) aponta para outro módulo dentro do mesmo `/_distributed/run/<hash>/`, e o contexto por módulo dava 403 em branco. Agora o pai abre a rota do módulo (`c2f:distributed:module`).
- **Compatibilidade:** os recursos novos entram por handshake (`c2f:distributed:features`). Com pai antigo, o link navega como antes e o ajuste de altura não liga.
- **Empty State (CA-4):** o JS só olhava `recordsFiltered`; o `recordsTotal` (`interface.php:5447`) separa base vazia de busca sem resultado (`data-lista-estado` = inicial, normal, vazio, busca ou erro). A animação rodava, mas 280 ms em expo-out terminavam em ~100 ms e pareciam estáticos; o traço passou a 420 ms ease-in-out. Se o JS falhar, a lista não fica invisível: há try/catch e um fallback CSS em 3 s.
- **Abas (CA-5):** as barras do Editor HTML (`.menuContainerPagina`, `.menuPaginas`, `.AIMenu`) não têm `data-c2f-abas`, e a troca vinha da ponte `.tab()`; além disso, com 1 ou 2 abas o controle não seguia `aria-selected`. Mecanismo único no `controles.js`: toda `.c2fc-abas-lista` sem controle ganha o indicador, com observador agregado linear. As abas do Dashboard usam `deslizarIndicador` no `switchTab`.
- **Lousa (CA-6/6b):** `size-3` do Lucide não existe na folha, e o SVG ficava em 24 px num círculo de 24 px; agora tem 18 px, centralizado. A setinha ↘ aparecia em todo card sem seleção na lousa em edição; agora aparece só no modo grade. O gaguejo real estava no **redimensionar**: a cada `pointermove` o card arredondava para a célula e ficava parado 58 de 60 quadros. Agora segue o ponteiro em px, com sombra da célula, e assenta em 160 ms ao soltar. Arrastar e girar já seguiam o ponteiro.
- **Paridade no distribuído:** é **estado, não código**. Os dois Labs servem os mesmos assets; no distribuído, a preferência do admin está em modo `grade` (1 widget). As alças aparecem ao ligar o modo lousa (`#dashboard-widgets-mode`).

### Revisão independente (Opus)

| Achado | Severidade | Destino |
|---|---|---|
| I-1 link morto com pai antigo | importante | 1A: handshake `features` |
| I-2 piso zerado por mutação / limite de 30 envios desligava o ajuste | importante | 1A: piso pelo transbordo, inversões, retomada única |
| M-1 select decide o lado por `innerHeight` no modo fit | menor | 1C: `parteVisivel()` |
| M-2 `scrollIntoView` dentro de modal rolava o pai | menor | 1A |
| M-3 padding `!important` em overlays de tela cheia | menor | 1A: só centralizados + `data-c2f-fit-livre` |
| M-4 lista invisível se o JS falhar | menor | 1B |
| M-5 observador de `body` varria a cada nó | menor | 1C |
| N-1 (rechecagem) dedupe O(n²) no lote | menor | 1C: `Set` + ancestrais |
| N-2 custo do `overflowBottom` com dropdown aberto | menor | aceito (só com transbordo) |
| M-1b `ajustarDica` ainda usa `innerHeight` | menor | aceito, follow-up |

## Commits

| Branch | Commit | Conteúdo |
|---|---|---|
| REQ-362 | `10747173` | fontes e testes |
| REQ-362 | `79a10837` | derivados (minify, resources:sync, Tailwind, asset-versions) e allowlist |
| REQ-362 | `9110bec9` | intake (adendo), homologação da REQ-361, índices |
| `main` | `3f7fc69e` | merge REQ-358 (sem conflito) |
| `main` | `81df5661` | merge REQ-360: só derivados/memória; fontes idênticas a `integ/req-358-360-lab` |
| `main` | `2e72769e` | merge REQ-361: `distributed-frame.js` pela resolução validada de `integ/req-358-361-lab` (= 361 + 358, diferindo só no `syncLoader`); fontes idênticas ao gabarito |
| `main` | `84810d6e` | merge REQ-362: `distributed-frame.js` mesclou sozinho; versão de componente pela maior + resources:sync |

- Nos merges, os conflitos foram resolvidos só dentro dos blocos, sem `--theirs`. Depois: `assets:minify`, `manager:update-all --build-only`, restauração dos `*Data.json` que mudaram só no EOL e do `generated_at`, e allowlist renovada sobre `diff HEAD ∪ MERGE_HEAD`. Guardas Demo/Minify 12/12 em cada merge.
- `main` está à frente de `origin/main` (inclui os commits locais da REQ-359). **Sem push.**

## Suítes

- Vitest da branch da REQ: 111 arquivos, 1199/1199. Na `main` consolidada: **113 arquivos, 1217/1217**.
- PHPUnit focado (dashboard, listagem, editor, distribuído, variáveis): 351 OK.
- **PHPUnit completo no Windows** (`OPENSSL_CONF`), na `main` consolidada e sem o resíduo `req332`: **2771 testes, 0 falhas, 0 erros, 18 pulados**. O `SecurityStaticGuardTest` está verde.
- Testes novos: `distributed-frame-req362` (20; 17 falham no HEAD), `interface-listar-vazio-req362` (10), `controles-indicador-todas-barras-req362` (9), `dashboard-lousa-fluidez-req362` (12; 10 falham no HEAD).

## Labs (a partir da `main` consolidada)

- `./c2f manager:update-all --target=conn2flow-site-local`: exit 0, 31,9 s, `css:rebuild` na etapa 5, `dist/` com 5 atualizados e 0 falhas.
- `./c2f manager:update-all --target=conn2flow-site-distribuido-lab`: exit 0, 10,1 s.
- Os derivados que o deploy regravou só no EOL foram restaurados.

## Validação Chromium (Playwright headless, sem injeção, assets publicados)

Evidências (JSON, scripts e ~120 PNGs) no scratchpad da sessão: `C:\Users\otavi\AppData\Local\Temp\claude\s\260255914080\scratchpad\req362\v1\` e `...\v2\`.

| CA | Combinações | Medição |
|---|---|---|
| CA-1 | 1280/390 × normal/reduce + DPR 1,25, com e sem Editbar | 1 camada de sombra (k=0,399–0,402); resíduo no topo ≤0,9 em DPR 1; o `[data-c2f-modal="delecao"]` também passa |
| CA-2 | idem | iframe 1876/1876 (1280) e 2195/2195 (390), sem scroll interno; com o pai rolado 600 px, o diálogo fica centrado com desvio de 0 px; aviso visível; 60 Tabs sem foco fora da tela; 0 relatórios de altura em 5 s parado |
| CA-3 | 1280/390/reduce | "Agendas" abre a lista no 1º clique em 266–434 ms |
| CA-4 | 1280/390 × normal/reduce | `/3d-catalog/` só com o Empty State centrado; traço de 420 ms visível, estático sob reduce; busca sem resultado em `/modulos/` mantém os filtros e restaura ao limpar |
| CA-5 | idem | Editor HTML (5 abas) e mais 7 páginas (inclusive o Dashboard): 6–7 quadros intermediários, instantâneo sob reduce, overflow 0 em 390 |
| CA-6 | os 2 Labs | rotação com 18 px em círculo de 24 px, margem de 2 px nos 4 lados; 8 alças na seleção; 0 setinhas ↘ e 0 alças sem seleção. Distribuído conferido com a lousa ligada sem gravar |
| CA-6b | 1280/390 × normal/reduce | erro objeto×ponteiro mediana 0 / p90 0–2 px (máx. 6 px no snap) ao arrastar, redimensionar e girar; 0 long tasks; assentamento de 150–200 ms ao soltar, nenhum sob reduce |

- **Console e HTTP:** sem `pageerror` nem respostas ≥400 do lote. Ruído conhecido: fontes do `investor-mdd` bloqueadas por CORS e o aviso `allowfullscreen`. Numa rodada do V2 houve 503 intermitentes do Lab, sem repetição nas rodadas finais.
- As preferências da Lousa ficaram idênticas nos 2 Labs: os POSTs foram respondidos localmente e conferidos numa sessão nova.

## Bloco 2 — limpeza e poda

- **Branches:** `integ/req-358-360-lab` (`aa63782f`) e `integ/req-358-361-lab` (`2257f9bd`) foram descartadas com `-D`, descarte autorizado na REQ. Só continham commits de Lab, e as fontes já estão na `main`.
- **Resíduo:** `gestor/temp/req332-asset-version.php` removido com autorização da REQ. Há cópia em `scratchpad\req362\backup-temp\`.
- **`ai:archive-memory --keep=10 --status=HOMOLOGATED,REVIEWED --repair-links`** (dry-run antes): 18 arquivados (req-334/341/343/344/347/348/349/360/361; BATCH-343/350/353/355/356/357/358/370/371), 29 Markdown reescritos, 128 links reescritos e 179 links antigos reancorados.
- **Links órfãos:** linha de base de 188 com verificador próprio, que caiu para 9, todos preexistentes em fontes históricas. São regex lidas como link no `req-273`, `url` no `req-264` arquivado, caminhos antigos `sdd/` do Site em BATCH-236/249/251/252 e validation-176-239, e um compactado do DECISION-LOG. O lote introduziu 0. O arquivador ainda aponta 6 que estão nesse mesmo conjunto.
- **Reparo em originais arquivados:** o `--repair-links` pedido na REQ também reancorou links em arquivos de `archive/original/` e em memórias arquivadas. Só os destinos dos links mudaram, sem conteúdo novo; o pedido da REQ vale como autorização humana.
- **Concorrência no `CURRENT.md`:** o commit de intake `9110bec9` levou junto os ponteiros de `req-363`/`req-364`, que a outra sessão já tinha acrescentado ao `CURRENT.md`. Os arquivos dessas REQs seguem não versionados e são dela. Mantive os ponteiros para não apagar a entrada da outra sessão.
- **`BATCH-INDEX.md`:** caiu de 212 para 34 linhas, com 10 correntes. As linhas BATCH-354 a 361 e o histórico seguiram íntegros para [archive/BATCH-INDEX-historico-ate-BATCH-361.md](archive/BATCH-INDEX-historico-ate-BATCH-361.md), com os links reajustados.
- **Memória de execução:** ~40 KB / ~285 linhas, faixa de alerta preventivo (200–300 linhas). Sem poda automática; a próxima REQ deve planejar a poda.

## Critérios de aceite

| CA | Parecer |
|---|---|
| CA-1 | atende (Chromium, com Editbar real) |
| CA-2 | atende |
| CA-3 | atende (corrigido no Core) |
| CA-4 | atende |
| CA-5 | atende; o "SQL" do relato é a aba "SEO & Compartilhamento" |
| CA-6 | atende; a paridade no distribuído é preferência `grade` do admin, não código |
| CA-6b | atende |
| CA-7 | atende |
| CA-8 | atende (sem push na `main`, tag ou produção) |

## Pendências (humano)

1. Homologação visual nos 2 Labs.
2. No Lab distribuído, ligar o modo lousa em Opções (`#dashboard-widgets-mode`) para ver as alças. Hoje está em `grade`.
3. OK para `git push origin main`. As feature branches 358/360/361 já estão no `origin`; a da 362 não foi enviada.
4. Follow-ups menores, sem bloqueio:
   - F1: fio de 1 px de dispositivo na borda header/iframe com a sombra aberta, só em DPR 1,25.
   - F2: desvio de 15 px no diálogo se a Editbar entrar depois do `load` (o servidor a insere antes).
   - M-1b: `ajustarDica` usa `innerHeight` no modo fit.
   - N-2: custo do `overflowBottom`.
   - No Editor HTML a 390 px, a barra quebra em 3 linhas em vez de usar o seletor compacto. A troca entre linhas usa o fade previsto.
5. Conferir no navegador real: rolar listas longas no distribuído com dropdowns perto do fim e acordeões, que estão cobertos só por teste.

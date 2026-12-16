---
id: "BATCH-370"
req: "REQ-360"
status: "homologated"
date: "2026-12-15"
branch: "feat/req-360-ui3-motion-layer"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-370 — UI 3.0 Motion Layer (tokens, transições nativas, indicador FLIP e micro-interações)

- **REQ:** [req-360.md](../../../human-requests/archive/original/req-360.md) (promove [BL-086](../../../backlog/BL-086-ui3-motion-layer-tokens-e-microinteracoes.md)).
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, sem worktree (sem concorrência comprovada na raiz: último commit 30 min antes, nenhum lote ativo de outro agente).
- **Branch:** `feat/req-360-ui3-motion-layer` criada da `main` (`a4f7efa4`). A árvore estava em `feat/req-358-polimento-distribuido-e-ui3` com o intake não commitado do Arquiteto Master (req-359/360, BL-085..088, índices). O intake foi levado por `git stash push -- <4 índices>` → `checkout -b` → `stash pop`. O conflito em `CURRENT.md` foi resolvido mantendo as duas versões, e a REQ-358 ficou de fora do código.
- **Destinos:** somente Labs locais. Sem push na `main`, tag ou ambiente remoto.

## Preflight (FEAT-028)

`mdd req preflight req-360 --path .` → código 1, `found 40 / planned-creation 4 / missing 3`. Os 3 erros são falsos positivos: `Anime.js` é citação de inspiração, e `tests/Unit/JS/controles-movimento.test.js` (2×) é criação planejada pelo próprio lote. Sem bloqueio real. Itens: 4 frentes num repositório, dentro da referência.

## Onda 0 — auditoria (orquestrador)

- `controles.css` 760 linhas (tokens `:root` l.13, `@layer base` l.55, `@layer theme` l.297); motion atual: `c2fc-aviso-entra`, `c2fc-drawer-direita/esquerda`, transições literais `.15s/.12s`.
- `controles.js` 2369 linhas; `dialogo()` remove o overlay e resolve a Promise juntos. `aviso()` remove o nó na hora, com dedupe e limite de 3 sobre `area.children`. Abas (l.825–1110) e SubNav (l.1332–1420) usam `flex-wrap` e trocam para seletor compacto abaixo de 640 px.
- **Select (REQ-320):** o painel é medido com `getBoundingClientRect` e vira `position:fixed` (`.c2fc-flutuante`) dentro de modal. A abertura animada fica restrita a `opacity` + `clip-path`, sem transform.
- Paleta (`admin-topbar.js` l.385–520): itens montados de `state.paleta`, realce por `aria-selected`.
- `dashboard.js`: sem contadores numéricos. Auto-hidratação opt-in `[data-c2f-numero]` vai para o `controles.js` (1B); a 2B audita os pontos de aplicação.
- Derivados: `minify-manifest.json` (`controles.js`, `admin-topbar.js`), `asset-versions.json`, `cli/demo-wasm.allowlist` (l.27–28 topbar, l.52–53 controles). Guarda UI 3.0 = `tests/Unit/JS/req352-ui3-guarda.test.js` (Vitest, happy-dom).

## Ondas e despacho (repasse nativo via Agent, Opus esforço médio, teto 2 simultâneos)

| Onda | Subagente | Arquivos (dono único) | Estado |
|---|---|---|---|
| 1 | 1A CSS Motion System | `gestor/assets/interface/controles.css` | concluída (760 → 913 linhas; 162 testes CSS-dependentes verdes) |
| 1 | 1B JS Motion Engine | `gestor/assets/interface/controles.js`, `tests/Unit/JS/controles-movimento.test.js` | concluída (+332/−6; 23 testes novos; regressão provada revertendo `:not(saindo)` e `vivos()`) |
| 2 | 2A Paleta `Ctrl+K` | `gestor/assets/global/admin-topbar.js`, `gestor/assets/global/distributed-frame.js`, `tests/Unit/JS/admin-topbar-paleta-movimento-req360.test.js` | concluída (10 testes; regressão provada nos dois pontos) |
| 2 | 2B Métricas | `gestor/modulos/admin-cron/**`, `gestor/modulos/admin-comunicacao/**`, `tests/Unit/JS/dashboard-metricas-movimento-req360.test.js` | concluída (11 testes) |
| 3 | Revisor independente | somente leitura | concluída: 1 bloqueante, 5 importantes, 9 menores |
| 3c | C1 correção CSS | `controles.css`, `tests/Unit/JS/controles-css-movimento-req360.test.js` | concluída: I2, M3, I4; guarda de 8 testes; 4 defeitos injetados → 4 falhas |
| 3c | C2 correção JS/cards | `controles.js`, `admin-topbar.js`, `dashboard.toolbar.js`, HTML/JS de admin-cron e admin-comunicacao, testes JS do lote | concluída: B1, I1, M2, M4, M7, M8; 7 mutações provadas |

**Pós-correção (orquestrador):**
- `assets:minify`: 5 derivados.
- Allowlist: 8 hashes renovados (inclui `dashboard.toolbar.js` e o `.min`).
- Vitest: **102 arquivos, 1078 de 1078**.
- `DemoWasmBundleTest` + `MinifyDerivados*`: 12 de 12.
- O `dashboard.toolbar.js` é estático versionado por `asset-versions.json` (pipeline); a versão do módulo não sobe.
- Commit `bf66a76e` na branch, sem push.

**PHPUnit Windows (1ª rodada, antes das correções):** 2764 testes, 2 falhas, nenhuma de lógica:
- `SecurityStaticGuardTest`: resíduo ambiental `gestor/temp/req332-asset-version.php` (05/12, ignorado pelo git, não é deste lote; mantido pela DEC-136).
- `AdminCronReq032Test::testChecksumHtmlCoincideComMd5DoArquivo`: o checksum do HTML do admin-cron só é recompilado pelo `resources:sync` do pipeline.

**Pendência — Labs (decisão humana):** os Labs `conn2flow-site-local` e `conn2flow-site-distribuido-lab` rodam a REQ-358 (branch `feat/req-358-…`, não integrada na `main`). Ela se sobrepõe a esta REQ em `controles.js`, `distributed-frame.js`, `minify-manifest.json` e `admin-cron.json`. Publicar esta branch (base `main`) com `manager:update-all` retiraria dos Labs a REQ-358, que aguarda homologação.

**Decisão I5 (orquestrador):** a 2B trocou o alvo de `gestor/modulos/dashboard/**` para `admin-cron` e `admin-comunicacao`, porque a Onda 0 e a auditoria da 2B mostraram que o Dashboard não tem card numérico fora da Lousa. A REQ (Frente 2.4 item 2) prevê "e/ou auto-hidratação opt-in" nos pontos auditados, e os 6 cards UI 3.0 atualizados por AJAX são os únicos candidatos. Dentro do escopo, sem mudança de spec.

**Revisão independente e triagem:**

| Achado | Severidade | Destino |
|---|---|---|
| B1 `.c2fc-numero-valor` (fora de camada) apaga cores e line-height dos cards Tailwind | bloqueante | C2: remover classe, usar `tabular-nums`, teste trava regressão |
| I1 1ª hidratação reescreve/reanima texto do servidor | importante | C2: 1ª hidratação só registra; partida explícita `data-c2f-numero-de` |
| I2 saída de `<dialog>` depende de `overlay` (só Chromium) | importante | C1: saída sob `@supports (overlay: auto)` |
| I3 `asset-versions.json` | importante | pipeline dos Labs |
| I4 sem guarda estática do CSS | importante | C1: teste novo |
| I5 desvio de arquivos da 2B | importante | decisão acima |
| M2 reserva fixa de 280 ms no escalonar; M4 digitar logo após abrir reanima; M7 seletor do `dashboard.toolbar.js`; M8 indicador não mede item/fontes | menor | C2 |
| M3 reduced motion sem `iteration-count: 1` | menor | C1 |
| M1 `width` no indicador | menor | aceito (pontual, elemento absoluto; `width` necessário pela pílula) |
| M5 picker distribuído faz `close()`+`remove()` sem saída animada | menor | limite registrado |
| M6 medição no `onVisible` durante a entrada; M9 abas do modo ponte Fomantic | menor | conferir no Lab |

**Onda 2:**
- **2A:**
  - A paleta chama `escalonar(list, '.c2fc-paleta-item:not([hidden])', {passoMs:12, tetoMs:120})` só em `open()`; a digitação e as setas não escalonam.
  - Sem `c2fControles.movimento`, ou se `escalonar` lançar erro, a paleta abre normalmente.
  - `distributed-frame.js` ignora `.c2fc-overlay-saindo` em `topModal()` (sombra do pai) e no Esc do seletor.
- **2B (auditoria):**
  - O Dashboard não tem card numérico fora da Lousa. Os cards de `dashboard.js` são widgets ou atalhos, e `dashboard-cards` é legado Fomantic.
  - O opt-in foi aplicado nos 6 cards UI 3.0 atualizados por AJAX: `admin-cron` (total, ativas, execuções) e `admin-comunicacao` (enviados hoje, fila, falhas), via `data-c2f-numero="#stat_x#"` + `.c2fc-numero-valor`. O refresh anima com `movimento.numero`.
  - Na carga inicial nada anima, porque o texto já é o valor final do servidor: sem flash de 0 e sem impacto em LCP.
  - Bumps de versão: admin-cron 1.0.1→1.0.2 (página 1.10→1.11) e admin-comunicacao 1.0.4→1.0.5 (página 1.6→1.7).

**Onda 3 (orquestrador):**
- Vitest completo: 101 arquivos, 1057 de 1057 verdes.
- `./c2f assets:minify`: 5 derivados gerados, 74 já coerentes, 0 falhas.
- `cli/demo-wasm.allowlist`: 8 hashes renovados (CRLF→LF): admin-topbar js/min, distributed-frame js/min, controles css/js/min e minify-manifest.
- `DemoWasmBundleTest` + `MinifyDerivados*`: 12 de 12 verdes.
- O `asset-versions.json` só será conferido depois do pipeline dos Labs.

**Fechamento da Onda 1 (orquestrador):** `npx vitest run` → 99 arquivos / 1036 testes verdes com CSS+JS juntos. Remoção de saída filtra `ev.target === no` (o `animationend` do `.c2fc-dialogo` filho não remove o fundo antes). Achados repassados à Onda 2: `distributed-frame.js:600` contava overlay em saída.

**Decisões da Onda 1:**
- Curvas `linear()` amostradas de uma mola: 3% de overshoot em `mola` e 1% em `mola-suave`.
- O drawer usa a curva padrão, sem mola, para o overshoot não abrir fresta na borda da tela.
- O estado aberto é `transform: none`.
- Sob reduced motion as durações ficam em 0.01ms, para `animationend`/`transitionend` continuarem disparando. `.c2fc-giro` fica de fora, para o spinner seguir girando.
- `fullscreen` só desliza, sem escala, porque o editor visual mede o palco ao abrir.
- Opt-out do indicador: `data-c2f-abas-sem-indicador` e `data-c2f-subnav-sem-indicador`.

**Limites anotados para a Onda 3:**
- Um diálogo medido logo no `onVisible` pode ler o estado em escala .97 durante a entrada.
- As fichas do select reanimam a cada troca enquanto o painel está aberto.
- As transições da listagem `#_gestor-interface-listar` ficaram fora da regra global de reduced motion.

**Contrato 1A × 1B (indicador):** JS adiciona `.c2fc-com-indicador` ao container e um `span.c2fc-indicador-deslizante[aria-hidden]` com `--c2fc-ind-x/y/w/h` (px, offsets relativos ao container); estados `.c2fc-indicador-instantaneo` e `.c2fc-indicador-trocando` (troca de linha = fade). CSS desenha sublinhado 2 px nas abas e pílula na subnav. Saídas: `.c2fc-overlay-saindo` e `.c2fc-aviso-saindo` com remoção por evento + fallback de timeout; Promise do diálogo resolve imediatamente.

**Decisão humana (2026-12-15):** integrar 358+360 numa branch local para os Labs. Branch `integ/req-358-360-lab`, criada da `feat/req-358-…`, com merge `--no-ff` da REQ-360 (`9d753162`). Conflitaram só os derivados (`*.min.js`, manifest, allowlist), resolvidos regenerando com `assets:minify` e renovando os hashes dos dois lados. Fontes mescladas sem conflito. Vitest da integração: **104 arquivos, 1096 de 1096**; Demo/Minify 12 de 12. Sem push.

## Labs (publicado SOMENTE nos Labs locais, a partir de `integ/req-358-360-lab`)

- `./c2f manager:update-all --target=conn2flow-site-local`: exit 0, 35 s, `dist/` com 7 atualizados e 0 falhas.
- `./c2f manager:update-all --target=conn2flow-site-distribuido-lab`: exit 0, 17 s, `dist/` com 7 atualizados e 0 falhas.
- `tabular-nums` compilado no `precompiled.css` de admin-cron e admin-comunicacao.
- Derivados do pipeline commitados na integração (`aa63782f`). Os 17 arquivos só com EOL foram descartados (`git checkout --`).
- Na branch da REQ-360: `manager:update-all --build-only` → derivados + 17 hashes do allowlist (`ca9a2e4a`). `DemoWasmBundle` + `MinifyDerivados` + `AdminCronReq032Test`: 58 de 58.

## Validação Chromium (Playwright headless, `auth:cookie`; 1280 e 390 px × normal e `prefers-reduced-motion: reduce`)

Evidências e scripts reexecutáveis em `C:\Users\otavi\AppData\Local\Temp\claude\s\847692620953\scratchpad\req360-lab\` (`evidencias-indice.json`, um JSON por combinação, 67 PNGs e `main.cjs`/`mob.cjs`/`m6*.cjs`/`dist*.cjs`).

**Resultados medidos (OK nas 4 combinações):**
- Tokens: 200 ms no modo normal, 0.01 ms sob reduce.
- Paleta: 98 itens escalonados na abertura e 0 sob reduce. Digitar não reanima; o Esc fecha sem `:modal` residual.
- Abas de `admin-environment` em 2 linhas: troca de linha com fade e indicador alinhado (dx 0).
- Seletor compacto a 390 px.
- Ponte Fomantic (`menus/adicionar`, M9): sublinhado único alinhado.
- Diálogos: `data-c2f-dialogo`, drawer e `confirmar` (Promise em 2 ms, overlay removido em 144 ms, foco devolvido).
- Select em modal (REQ-320): dLeft 0, gap 4 px, `transform: none` aos 30, 120 e 300 ms.
- Toasts: saída em 206 ms, limite de 3.
- Cards: cores Tailwind preservadas, `tabular-nums`, texto do servidor sem flash.
- Distribuído `/subscriptions-plans/`: 0 erros, sombra única no pai (pixel igual à referência), Ctrl+K a partir do iframe.

**Achados da validação:**

| # | Achado | Severidade | Destino |
|---|---|---|---|
| A1 | Erros de console no `/dashboard/` do conn2flow.local: CORS de fonte `presentation/investor-mdd/inter-*.ttf` em iframe sandbox de origem null (conteúdo do conn2flow-site, alheio ao lote). Demais telas com 0 erros | externo | decisão do Macro-Arquiteto sobre o CA-8 literal |
| A2 | admin-comunicacao: a 1ª troca de aba corta o deslize. `admin-comunicacao.js:432` reescreve `className` e remove `c2fc-aba` (defeito anterior ao lote, em `a4f7efa4`) | menor | follow-up: preservar `c2fc-aba` no módulo |
| A3 | `dialog[data-c2f-dialogo]` não fullscreen medido no `onVisible` lê escala .97, inclusive sob reduce. Editor HTML real sem impacto (CodeMirror 608 px, transform none) | menor/latente | follow-up: sem escala no `@starting-style` sob reduce |
| A4 | `TypeError Invalid URL` no srcdoc da página docs (docs-whats-new-2.10) | externo | — |
| A5 | Distribuído: a sombra do pai sai cerca de 150 ms antes do overlay do iframe | cosmético | aceito (decisão 2A) |
| A6 | `#com-modal` do admin-comunicacao é `<dialog>` sem `data-c2f-dialogo` e sem saída animada | fora do CA-2 | — |

**Não testado:** `.c2fc-chave`, `.c2fc-passos`, `.c2fc-divisor-hachura` e picker distribuído (M5) visualmente; M6 a 390 com reduce. Drawer e subnav reais não existem em módulos: validados com elementos sintéticos.

## Critérios de aceite (visão do orquestrador; homologação é humana)

| CA | Situação |
|---|---|
| CA-1 | atende |
| CA-2 | atende; ressalvas M5 (picker sem saída animada) e A6 |
| CA-3 | atende; A2 é defeito do módulo admin-comunicacao |
| CA-4 | atende (paleta e cards medidos no Lab) |
| CA-5 | atende (`*.min.js`, manifest, `asset-versions.json`, allowlist) |
| CA-6 | atende: Vitest 102 arquivos / 1078 verdes; PHPUnit Windows na seção final |
| CA-7 | atende: revisão independente feita, bloqueante corrigido, nunca mais de 2 subagentes simultâneos (ondas 1, 2, correção; revisor e validador sozinhos) |
| CA-8 | atende com ressalva A1 (erros externos no `/dashboard/`) |
| CA-9 | este recibo + CURRENT.md |

## Commits

| Branch | Commit | Conteúdo |
|---|---|---|
| `feat/req-360-ui3-motion-layer` | `bf66a76e` | código, testes, derivados minificados, allowlist |
| `feat/req-360-ui3-motion-layer` | `ca9a2e4a` | derivados do build local e allowlist |
| `integ/req-358-360-lab` (local, só para os Labs) | `9d753162`, `aa63782f` | merge 358+360 e derivados do pipeline dos Labs |

Sem push, tag ou merge na `main`. A branch `integ/req-358-360-lab` deve ser descartada quando REQ-358 e REQ-360 entrarem na `main`. O intake do Arquiteto Master (req-359/360, BL-085..088, índices) ficou fora dos commits do executor.

## PHPUnit final (Windows, `feat/req-360-ui3-motion-layer` em `ca9a2e4a`)

2764 testes, 34997 asserções, **1 falha** (`SecurityStaticGuardTest`: resíduo ambiental `gestor/temp/req332-asset-version.php`, ignorado pelo git, de 05/12; mantido pela DEC-136), 18 pulados. `AdminCronReq032Test` verde depois do build local.

## Pendências para o humano / Macro-Arquiteto

1. Homologação visual nos Labs (a homologação é humana).
2. Decidir se A1 (erros de console externos no `/dashboard/`) bloqueia o CA-8.
3. Follow-ups menores: A2 (admin-comunicacao preservar `c2fc-aba`), A3 (sem escala no `@starting-style` sob reduce), M5 (saída animada do picker distribuído).
4. Remover `gestor/temp/req332-asset-version.php` (só com confirmação).
5. Ordem de integração na `main`: REQ-358 e REQ-360 (só derivados conflitam). Depois, descartar `integ/req-358-360-lab`.
6. BATCH-INDEX: incluir o BATCH-370 junto com a poda do índice (já com 10 correntes).

## Homologação Humana (2026-12-15)

- **Parecer do Engenheiro Chefe Humano:** **HOMOLOGADO** em 2026-12-15 após validação visual nos Labs (push autorizado em `feat/req-360-ui3-motion-layer`).
- **A1 (CORS de fonte externa no `/dashboard/`):** classificado pelo Macro-Arquiteto como externo ao lote (`conn2flow-site` / `investor-mdd`), não bloqueante para o CA-8.
- **Achado visual registrado para próxima onda ([BL-089](../../../backlog/BL-089-ui3-overlay-duplo-excluir-iframe-distribuido-e-followups-req360.md)):** overlay duplo (faixa mais escura no topo) ao clicar em **Excluir** dentro do módulo **Produtos** no iframe distribuído (`Ctrl+K` OK), agrupado com os follow-ups menores `A2`, `A3` e `M5` para correção conjunta na promoção de `BL-087` / `BL-088`.

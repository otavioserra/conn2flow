---
id: "BATCH-371"
req: "REQ-361"
status: "homologated"
date: "2026-12-16"
branch: "feat/req-361-ui3-onda2-lousa-empty-states-e-fix-distribuido"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-371 — UI 3.0 Onda 2: Lousa Transformer & Snap, Empty States SVG, Preview Vivo de Modelos e Fix Overlay Duplo Distribuído

- **REQ:** [req-361.md](../../../human-requests/archive/original/req-361.md) (promove [BL-087](../../../backlog/BL-087-lousa-dashboard-transformer-handles-e-snap-interativo.md), [BL-088](../../../backlog/BL-088-ui3-empty-states-animados-svg-e-preview-vivo-modelos.md) Core e [BL-089](../../../backlog/BL-089-ui3-overlay-duplo-excluir-iframe-distribuido-e-followups-req360.md)).
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, sem worktree (`git worktree list` só com a raiz; nenhuma concorrência comprovada).
- **Branch:** `feat/req-361-ui3-onda2-lousa-empty-states-e-fix-distribuido` criada de `feat/req-360-ui3-motion-layer` (`2772a906`) por `checkout -b`. O intake não commitado do Arquiteto Master (req-361, CURRENT, índices, BL-087/088/089) veio junto; `req-359.md` e `BL-085` ficam fora dos commits do lote.
- **Repasse:** nativo (Agent tool), Opus 5.5 e Sonnet 5.5 em esforço médio, teto de 4 simultâneos, dono único por arquivo.
- **Destinos:** somente Labs locais. Sem push na `main`, tag ou ambiente remoto.

## Preflight (FEAT-028)

- `mdd req preflight req-361 --path <raiz>` → código 0: `found 41 / planned-creation 4`, 0 erros, 0 avisos, 0 falhas de leitura.
- BL-087 → código 0 (found 3); BL-088 → código 0 (found 1); BL-089 → código 0 (found 8).
- Itens: 4 frentes num repositório (8 CAs), já fatiadas pelo Master em ondas com dono único por arquivo.

## Ondas e despacho

| Onda | Subagente | Modelo | Arquivos (dono único) | Estado |
|---|---|---|---|---|
| 0 | Auditoria overlay + Lousa | Opus 5.5 | somente leitura | concluída |
| 0 | Auditoria empty states + modelos + A2 | Sonnet 5.5 | somente leitura | concluída |
| 1 | 1A overlay distribuído, A3, M5 | Opus 5.5 | `distributed-frame.js`, `controles.js`, `controles.css`, `modulo-distribuido-app.css` (pt-br/en), testes `-req361` | concluída: overlay sincronizado (fase/duração, fade no pai, furo arredondado ao pixel de dispositivo, ResizeObserver, detector de `[data-c2f-modal]`), A3 e M5; 16 testes novos; regressão: 13/16 falham com o HEAD; Vitest 1110/1110 |
| 1 | 1B Lousa Transformer & snap | Opus 5.5 | `dashboard.js`, `dashboard-layout.php`, `dashboard.widget.js`, `dashboard.json`, CSS `dashboard-cards-tailwind` e `dashboard-lousa-widget` (pt-br/en), testes `-req361` | em andamento |
| 1 | 1C empty states SVG | Sonnet 5.5 | novo `vazio-svg.js`, `interface-listar-tailwind.{js,php}`, componente `interface-listar-tailwind` (pt-br/en), `variables.json` (só acréscimos), testes `-req361` | concluída: 5 cenas, `cenaVazia()` na listagem com fallback; 8 testes; Vitest 1086/1086 |
| 1 | 1D modelos/editor + A2 | Sonnet 5.5 | `html-editor-interface.js`, `html-editor-modules.js`, componente `html-editor-modelos-tailwind` (pt-br/en), `admin-comunicacao.js`, testes `-req361` | concluída: escalonar só nos cartões novos, seleção, transição da prévia sem atrasar o `srcdoc`, A2 com `classList`; 7+1 testes; regressão A2 provada; Vitest 1094/1094 |
| 2 | 2A integração CSS (1A retomado) | Opus 5.5 | `controles.css`, `bibliotecas/controles.php`, `bibliotecas/interface-listar-tailwind.php`, testes `-req361` | concluída |

Simultâneos: 2 na Onda 0 e 4 na Onda 1 (teto 4). Os derivados compartilhados (`*.min.js`, `minify-manifest.json`, `asset-versions.json`, `cli/demo-wasm.allowlist`, versões de componentes) ficam com o orquestrador e são regenerados uma vez. O CSS que 1C e 1D precisam é proposto no scratchpad e integrado ao `controles.css` na Onda 2, por um único dono.

## Onda 0 — achados

- **Overlay duplo (BL-089), causa raiz provável:** duas sombras fora de sincronia.
  - O Excluir da listagem chama `c2fControles.dialogo.confirmar`, que cria `div.c2fc-overlay` com fade de 200 ms. O iframe avisa o pai (`topModal`/`syncBackdrop`, `distributed-frame.js:279-342`).
  - O pai pinta `.c2f-distributed-backdrop` instantâneo, com furo por `clip-path` fracionário (`:410-442`).
  - Na saída, `topModal` ignora `.c2fc-overlay-saindo`: o pai some na hora e o iframe ainda faz fade de 120 ms. O antialias do furo sobrepõe as sombras numa faixa escura sob a topbar.
  - O Ctrl+K funciona porque abre a paleta nativa no próprio pai.
  - Defeito extra: `[data-c2f-modal="delecao"|"carregando"]` (`interface-tailwind.js:87-96`) não é detectado pelo `topModal`, e o pai não escurece.
  - Não reproduzido no Chromium na Onda 0 (o Lab pede login; o auditor ficou só na leitura).
- **A3:** `controles.css:797-810` (scale .97 no fechado e no `@starting-style`); o bloco reduce (`:924-935`) só zera durações.
- **M5:** o `finish()` do picker (`distributed-frame.js:569-577`) faz `close()` + `remove()` juntos, e a saída animada nunca toca.
- **Lousa (BL-087):** é grade (`CELL=90`, `GAP=20`, `ROW=20`, 24 colunas), sem rotação. `dashboard_widgets_layout_normalizar` (`dashboard-layout.php:81-120`) descarta chaves desconhecidas: a rotação entra nos normalizadores JS e PHP com padrão 0. Hoje há só a alça `se`, sem seleção nem teclado.
- **Empty states:** `.c2fc-vazio` não existe; a listagem mostra só texto (`interface-listar-tailwind.js:201`, variável `interface/list-tailwind-empty`).
- **Modelos:** CSS em `controles.css:574-577`; montagem em `html-editor-interface.js:316-346`; prévia em `previewHtml()` `:2512-2538`.
- **A2:** `admin-comunicacao.js:432` (`botao.className = ...` apaga `c2fc-aba`).
- **Contrato do helper:** `window.c2fVazio = {cenas, svg(cena), render(container, {cena, titulo, texto})}`, raiz `.c2fc-vazio`, traços `.c2fc-vazio-traco` com `pathLength="1"`.

## Onda 1 — fechamento

- **1B, desvio de partição aceito:** os 2 atributos `data-label-*` em `dashboard-cards-tailwind.html` (pt-br e en). Os textos do `dashboard.js` chegam por esses atributos, e nenhum outro dono tocava o arquivo.
- **Micro-tarefa 1B:** rotação na lousa pública (`dashboard.widget.php` `#r#` + `data-rotation` no template pt-br/en). Teste PHPUnit prova que o marcador não vaza; dashboard: Vitest 190/190, PHPUnit 41/41.
- **Onda 2a (1A retomado):** CSS de 1C e 1D integrado ao `controles.css`.
  - O token inexistente `--c2fc-curva-saida` virou `--c2fc-curva-padrao`.
  - A opacidade da prévia passou de `.55` para `.7`.
  - O `vazio-svg.js` passou a carregar em `controles_incluir()` (`bibliotecas/controles.php`). A inclusão duplicada na listagem saiu, e o arquivo voltou ao HEAD (sobrou só EOL, restaurado com `git checkout --`).
  - 6 testes; Vitest 1116/1116.

## Onda 2b — derivados, suítes e revisão

- `./c2f assets:minify`: 7 gerados, 73 coerentes, 0 falhas (inclui o novo `vazio-svg.min.js` e o `minify-manifest.json`).
- **Vitest:** 107 arquivos, 1132/1132.
- **PHPUnit Windows (antes das correções):** 2769 testes, 3 falhas e 1 erro, nenhum de lógica do lote:
  - `CoreHelpersTest` e `DemoSqliteSeedTest`: `openssl.cnf` do PHP do Windows (ambiental, conhecido);
  - `SecurityStaticGuardTest`: resíduo `gestor/temp/req332-asset-version.php`, anterior ao lote, mantido pela DEC-136;
  - `DemoWasmBundleTest`: allowlist ainda não renovada (esperado nesta etapa).

### Revisão independente (Opus 5.5) — 0 bloqueantes, 3 importantes, 9 menores

| Achado | Severidade | Destino |
|---|---|---|
| I-1 objeto da Lousa não selecionável só por teclado; `aria-description` falso | importante | C1 |
| I-2 cada seta faz `save()` → POST do layout (contraria "persistir só no término") | importante | C1 |
| I-3 passo da seta = 1 coluna / 1 linha de 20 px, e não 1 px / 10 px | importante | sem código: desvio por modelo de grade (1 px não é gravável); **aceite humano pendente** |
| M1 `dropLeavingShade` não chama `syncWatch()` (ouvintes pendurados no pai) | menor | C2 |
| M2 o modal Tailwind `carregando` agora escurece o pai | menor | aceito (coerente); conferir no Lab |
| M3 cena vazia presa em carregando/erro e recriada a cada tecla | menor | C2 |
| M4 cenas `sucesso`/`erro`/`boas-vindas` existem só como API | menor | registrado (CA-4 reutilizável via `window.c2fVazio`) |
| M5 snap em px pode saltar no arredondamento da grade | menor | C1 |
| M6 Esc com Ctrl+K aberto também desmarca o objeto | menor | C1 |
| M7 iframe do widget engole o clique no corpo do card em edição | menor | C1 |
| M8 símbolos `X`, `Y`, `px`, `°` no selo | menor | aceito (símbolos, não texto) |
| M9 prévia esmaece em toda montagem, não só na troca | menor | aceito (não bloqueia digitação; o `srcdoc` é imediato) |

| Onda | Subagente | Modelo | Arquivos (dono único) | Estado |
|---|---|---|---|---|
| 2c | C1 (1B retomado) | Opus 5.5 | `gestor/modulos/dashboard/**`, testes `-req361` | concluída: I-1 (focusin/Enter seleciona), I-2 (gravação adiada 400 ms com flush), M5 (snap só onde sobrevive ao arredondamento), M6 (Esc com diálogo aberto), M7 (`pointer-events:none` no iframe em edição); depois `flushSave` em `setSource`/`adopt` e `keepalive` (<60 KB) |
| 2c | C2 (1A retomado) | Opus 5.5 | `distributed-frame.js`, `interface-listar-tailwind.js`, testes `-req361` | concluída: M1 (`syncWatch` em `dropLeavingShade`), M3 (cena oculta por `visibility` ao carregar, reaproveitada pelo `data-cena`, cena `erro`) |

**Rechecagem do revisor:** os 7 achados resolvidos. Restaram 3 menores novos: 2 corrigidos (`flushSave` em `setSource`, `keepalive`) e 1 falso positivo (o M3 está coberto em `vazio-svg-req361.test.js:108-146`). Pós-correção: `assets:minify`, Vitest **107 arquivos, 1141/1141**.

## Derivados e commits na branch da REQ (sem push)

- `./c2f manager:update-all --build-only`: exit 0. `AlvosIaData`, `LayoutsData` e `TemplatesData` vieram só com EOL e foram restaurados; o `generated_at` do `schema-metadata.json` também foi restaurado (REQ-347).
- Allowlist do Demo: 19 hashes renovados (bytes LF, só entradas modificadas) e 2 entradas novas (`assets/interface/vazio-svg.js` e `.min.js`).
- PHPUnit focado (`DemoWasmBundle|MinifyDerivados|Dashboard|Comunicacao|Checksum|HtmlEditorTailwind|InterfaceListar`): **152 OK**.

| Commit | Conteúdo |
|---|---|
| `b4ba1f02` | fontes e testes (28 arquivos) |
| `1f3a3e90` | derivados (minify, resources:sync, Tailwind, asset-versions, allowlist) |
| `90fffba4` | furo da sombra para dentro do iframe (achado da validação Chromium) |
| `932c94e8` | `asset-versions` + allowlist após o ajuste |

## Onda 3 — Labs locais (branch local `integ/req-358-361-lab`, sem push)

- **Por que integrar:** a REQ-358 continua fora da `main` e roda nos Labs. Repeti o precedente que o humano aprovou no BATCH-370: branch local criada de `integ/req-358-360-lab` com merge `--no-ff` da REQ-361.
- **Intake de memória:** guardado em `git stash push -u -- memory/` durante a integração e devolvido depois.

| Commit (integração) | Conteúdo |
|---|---|
| `0cfff924` | merge com 1 conflito de fonte, em `distributed-frame.js` (`syncLoader`): resolvido pelo 1A, mantendo o reset do spinner da 358 com o `syncWatch` da 361. Derivados resolvidos só dentro dos blocos e regenerados. Vitest da integração: 109 arquivos, 1159/1159 |
| `e42aaa6a` | derivados dos dois Labs; allowlist com `controles.js`/`.min.js` renovados (a guarda acusou um hash herdado do bloco de conflito) |
| `62944798`, `652b4010`, `5a1cdbfa` | ajuste do furo, `asset-versions` do redeploy e hash do `minify-manifest` |

- **Publicação:**
  - `./c2f manager:update-all --target=conn2flow-site-local`: exit 0, 25,8 s, CSS derivado regenerado, `dist/` com 7 atualizados e 0 falhas.
  - `./c2f manager:update-all --target=conn2flow-site-distribuido-lab`: exit 0, 10,1 s, 7 atualizados e 0 falhas. Após o ajuste do furo: exit 0, 10,8 s, 1 atualizado.
- Guardas Demo/Minify da integração: 12/12.

## Validação Chromium (Playwright headless, `auth:cookie`)

Evidências e scripts reexecutáveis em [`memory/validation/req-361/`](../../../validation/req-361/README.md). Os PNGs ficaram no scratchpad da sessão (`C:\Users\otavi\AppData\Local\Temp\claude\s\099249719542\scratchpad\req361\lab\`).

### V1 — Lab distribuído (`/products/`, Opus 5.5): CA-1 aprovado

| Combinação | Sombras | Fade (pai / frame) | Removida após Cancelar | Contorno | Luminância topbar / iframe |
|---|---|---|---|---|---|
| 1280 normal | máx. 1 | 200 ms / 200 ms (pai ~1 quadro atrás) | 162 ms | sem fresta | .454 / .456 |
| 1280 reduce | máx. 1 | instantâneo | 27 ms | sem fresta | .454 / .456 |
| 390 normal | máx. 1 | casado | 160 ms | sem fresta | .454 / .456 |
| 390 reduce | máx. 1 | instantâneo | 28 ms | sem fresta | .454 / .456 |
| 1280 DPR 1,25 | máx. 1 | casado | 162 ms | furo inteiro em px de dispositivo | .454 / .456 |

- **Excluir na tela de edição** (`[data-c2f-modal="delecao"]`): 1 sombra, que some ao cancelar.
- **Ctrl+K a partir do frame:** abre a paleta no pai; Esc fecha sem `:modal` residual.
- **M5 picker:** saída animada (some em ~350 ms; em reduce, ~55 ms), 0 nós residuais, foco devolvido.
- **Console, HTTP e overflow:** console e `pageerror` vazios, 0 respostas HTTP ≥400, overflow 0.
- **`carregando`:** não exercitado (não apareceu sem salvar).
- **Achado extra (DPR 1,1):** linha clara de 1 px de dispositivo no topo do iframe (.851 contra .455). Corrigido com o furo para dentro nos quatro lados (máx. 1 px de dispositivo); remedido em .399. Em 1,75 sobra um desvio igual em todas as variantes, que vem do encaixe do iframe e não do clip.

### V2 — Lab principal (Sonnet 5.5)

- **Lousa (CA-3), aprovada em 4 combinações:**
  - seleção com outline `--c2fc-acao`;
  - 8 alças sem corte; rotação só nos 2 objetos livres;
  - selo `tabular-nums`; guias de 1 px e Alt desligando o snap (1280; a 390 a lousa tem 1 coluna, sem guia);
  - 0 long tasks; transições 0 s sob reduce;
  - Tab seleciona e as setas movem; Ctrl+K preserva a seleção.
  - **Defeito: o Esc não desmarcava.** A guarda M6 casava `aria-modal` fantasmas fechados (`#ai-fields-redator` com `display:none` e um alertdialog dentro de um ancestral `.hidden`).
  - **Corrigido** (1B, `83f82690`): `modalOpen()`/`shown()` com visibilidade real (ancestrais `hidden`/`display:none` e `checkVisibility`), com teste e prova de regressão. Integração `2257f9bd`; os dois Labs reimplantados (exit 0, 0 falhas). Remedido em `v2-dash` 1280 normal e reduce: `esc:true`, Ctrl+K preserva a seleção e o layout foi restaurado.
  - O layout original da Lousa foi restaurado (7 posições conferidas após recarregar).
- **Empty states (CA-4), aprovados:**
  - `busca-vazia` com 4 traços; animação `c2fc-vazio-desenhar` no normal e estática sob reduce;
  - o `role=status` mantém o texto;
  - a cena some ao limpar a busca.
- **Modelos e prévia (CA-5), aprovados:**
  - 20 cartões com capa 4:3 (1,333);
  - entrada escalonada; hover `translateY(-2px)` e `transform:none` sob reduce;
  - CLS 0; classe transitória `c2fc-previa-troca` com o `srcdoc` gravado.
- **A2, aprovado:** `c2fc-aba` preservada; o indicador desliza na 1ª troca (dx 0,2 px, 0,28 s; instantâneo sob reduce).
- **Console e overflow:** sem erros novos e overflow 0. Ruído conhecido filtrado: fontes do widget `investor-mdd` bloqueadas por CORS dentro de um iframe de origem nula.

## Estado final

| Branch | Cabeça | Push |
|---|---|---|
| `feat/req-361-ui3-onda2-lousa-empty-states-e-fix-distribuido` | `b4ba1f02`, `1f3a3e90`, `90fffba4`, `932c94e8`, `83f82690` + recibo | não |
| `integ/req-358-361-lab` (local, só Labs) | `2257f9bd` | não |

- **Suítes finais:**
  - Vitest da REQ: 107 arquivos, **1147/1147**; da integração: 109 arquivos, **1165/1165**.
  - PHPUnit focado: `DemoWasmBundle|MinifyDerivados|Dashboard` **72 OK**.
  - PHPUnit completo no Windows: 2769 testes, só falhas ambientais e pré-existentes, descritas na Onda 2b.
- **Subagentes:** Opus 5.5 nas partições 1A, 1B, na revisão independente e na V1; Sonnet 5.5 nas partições 1C, 1D, na auditoria da Onda 0 e na V2. Pico de 4 simultâneos (Onda 1); nas demais ondas, no máximo 2.

## Critérios de aceite

| CA | Parecer |
|---|---|
| CA-1 | atende: Chromium no Lab distribuído, 5 combinações (inclui DPR 1,25), sombra única sem faixa; DPR 1,1 corrigido |
| CA-2 | atende: A2 (Chromium + teste), A3 (CSS + teste), M5 (Chromium + teste) |
| CA-3 | atende: Transformer, 8 alças, rotação, snap, selo, teclado e Esc no Chromium. Desvio I-3: o passo da seta é 1 coluna / 1 linha de 20 px (1 px não é gravável numa grade); **aceite humano pendente** |
| CA-4 | atende: 5 cenas `window.c2fVazio`, integradas à listagem; as cenas de sucesso, erro e Demo existem como API reutilizável (sem tela consumidora no Core) |
| CA-5 | atende: grade com 4:3 preservado e CLS 0; prévia com transição sem atrasar o `srcdoc` |
| CA-6 | atende: `*.min.js`, manifest, `asset-versions`, allowlist (`vazio-svg` incluído), Vitest e PHPUnit |
| CA-7 | atende: Opus + Sonnet, teto de 4 respeitado, revisão independente (0 bloqueantes) com rechecagem |
| CA-8 | atende: só Labs locais, 1280/390 × normal/reduce, com este recibo |

## Pendências (humano)

1. Homologação visual nos Labs (a homologação é humana).
2. Aceite do desvio I-3 (passo da seta em unidades da grade).
3. Exercício manual não automatizado: criar objeto novo e girar pela alça; redimensionar pelas 7 alças novas; modal `carregando` Tailwind no distribuído (agora escurece o pai, achado M2).
4. Push da branch e ordem de integração na `main`: REQ-358 → REQ-360 → REQ-361 (só derivados conflitam). Depois, descartar `integ/req-358-360-lab` e `integ/req-358-361-lab`.
5. `BATCH-INDEX.md` está com 171 linhas, acima do teto de 10 do `CLAUDE.md`: candidato a uma rodada de `mdd-memory-gardening`.

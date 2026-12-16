---
id: "BATCH-376"
req: "REQ-366"
status: "implemented-pending-homologation"
date: "2026-12-16"
branch: "feat/req-366-ui3-tooltip-flutuante-e-editor-html"
commit: "caf78aa0"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-376 — Fix do Editor HTML, motor de dica flutuante, selects da Topbar, switches/cor e módulos Core

- **REQ:** [req-366.md](../human-requests/req-366.md). Par de fundação do Site REQ-264 / BATCH-252 (renumerada de REQ-262).
- **Raiz e cadeia:** ver [BATCH-373](BATCH-373.md). Fontes em `dee93d99`; correções em `337bbf8e` e `f99e1f7d`; derivados em `8d32166f`, `be23a1c3`, `caf78aa0`. Os selects da Topbar (§2.3.1) foram no commit da REQ-364 (`e4dab0e0`), porque são os mesmos arquivos e o mesmo dono.
- **Repasse:** B (Opus, `controles.js/.css`, `controles.php`, variável global `controles-selecionar-cor`), C (Sonnet, `html-editor*`, `admin-categorias`, `admin-arquivos`, `publisher-highlights`, `pages-index`, depois `admin-templates`), D (selects da Topbar), A (F4 no `html-editor.js`, posse transferida).
- **Capturas do humano inspecionadas:** `Captura de tela 2026-12-16 101824.png` (dica do lápis cortada pela tabela) e `103145.png` (dica do card de modelo cortada à direita e ícone IA à esquerda).

## Preflight (FEAT-028)

`mdd req preflight REQ-366`: found 12, planned-creation 2, ambiguous 1, inconclusive 1 (`publisher-highlights/adicionar/` lido como caminho), 0 erros.

## Entrega

- **P0 Editor HTML (CA-1):** causa raiz em `html-editor-visual-controls.js`: desde a REQ-357 o editor visual é `<dialog>` em top layer (`showModal`) e os painéis "Adicionar novo elemento" e "Opções exibir" continuavam anexados ao `<body>`, atrás do diálogo. Agora são ancorados no `dialog[open]` e a posição é corrigida depois do `show()`.
- **Motor de dica flutuante (CA-2):** balão único `.c2fc-dica-balao` em `position: fixed`, `popover="manual"` reaberto a cada exibição (topo da top layer; z-index 2147483600 sem Popover API), montado no `dialog[open]` quando o dono está num modal, `data-c2f-viewport-positioned`, colisão nas 4 bordas e com a Editbar, fundo sólido, `pointer-events: none` (não intercepta cliques), oculto em arraste e com select aberto, Escape dispensa, some quando o dono sai do DOM. O `::after` legado só é desligado com `html.c2fc-dica-motor` (fallback sem JS preservado). `html[data-c2f-reduced-motion="1"]` espelha `prefers-reduced-motion`.
- **CA-3:** "Largura do Conteúdo" e "Idioma da Interface" no select UI 3.0.
- **CA-4:** switches (dica no `span` que envolve o `label.c2fc-chave`, contrato da REQ-221 preservado) e `input[type=color]` com "Selecionar cor"/"Select color" automático.
- **CA-5:** `admin-categorias` (Adicionar em `.c2fc-botao`), `admin-arquivos` (filtros, página de envio e botões do seletor), `publisher-highlights` (3 abas), `admin-templates` ("Criar Novo Publicador").
- **§2.3.4:** o botão roxo "Assistente" vive no Site (`ai-assistant`) e foi feito na REQ-264; no Core, `#c2f-ai-btn` da Editbar ganhou `aria-label`.

## Validação

- Vitest 1339/1339; PHPUnit LF no `ssh lab` 2896/0; `DemoWasmBundleTest` + `MinifyDerivadosReq286Test` 12/12 (Windows).
- Revisão independente: 1ª passada achou #4 (painel "+") e #6 (balão preso no teclado), ambos corrigidos; 2ª passada aprovada.
- Chromium (2 Labs, 1280/393/375):

| CA | Medida | Resultado |
|---|---|---|
| CA-1 | painéis + (294×560) e Opções (280×118) dentro do `dialog`, na frente em 3/3 pontos, sem erros de console | atende |
| CA-2 | lápis de `/admin-layouts/` (local e distribuído), "Selecionar Modelo" do card à direita e ícone IA, "Criar Novo Publicador", arrastar em `/menus/` (balão some no arraste), Ctrl+K na frente do menu do usuário: balão dentro da viewport, opacity 1, `:popover-open` | atende |
| CA-3 | os dois `.c2fc-select`; largura e idioma mudam e persistem | atende |
| CA-4 | 4 switches com dica e aria-label íntegros em pt-br/en (F1 corrigido: aspas tipográficas + teste que barra `"` em variáveis de atributo); cor validada com input injetado (a página não tem `input[type=color]`) | atende |
| CA-5 | categorias, arquivos, seletor, publisher-highlights, admin-templates | atende |
| CA-6 | derivados, allowlist (hashes LF só das entradas tocadas, carimbo do `schema-metadata` restaurado), Labs | atende |

## Pendências

1. Homologação visual humana.
2. Selects da Topbar e abas do `publisher-highlights` medidos só a 1280 px no celular (abas recolhem no seletor mobile).

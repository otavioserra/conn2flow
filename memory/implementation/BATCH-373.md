---
id: "BATCH-373"
req: "REQ-363"
status: "implemented-pending-homologation"
date: "2026-12-16"
branch: "feat/req-363-editbar-responsiva-mobile"
commit: "cf5e9cc8"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-373 — Editbar responsiva sem scroll horizontal (barra principal e modo Editar Página)

- **REQ:** [req-363.md](../human-requests/req-363.md) (promove BL-090). Pacote unificado com [BATCH-374](BATCH-374.md) e [BATCH-376](BATCH-376.md).
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, sem worktree. `main` local avançada por fast-forward `900cdb5d → d8f691c5` (REQ-365 homologada). Cadeia de branches: `feat/req-363-editbar-responsiva-mobile` (`cf5e9cc8`) → `feat/req-364-avatar-usuario-e-personalizacoes` (`e4dab0e0`) → `feat/req-366-ui3-tooltip-flutuante-e-editor-html` (ponta `caf78aa0`, com correções e derivados do pacote).
- **Repasse:** nativo (Agent tool), Arquiteto de Execução sem editar código. Implementador A (Opus 5.5, dono de `gestor/modulos/dashboard/**` até a entrega); depois a posse do dashboard passou ao Implementador D (REQ-364). Pico de 4 subagentes simultâneos.
- **Destinos:** só os 2 Labs locais. Sem push, tag, release ou ambiente remoto.

## Preflight (FEAT-028)

`mdd req preflight REQ-363 --path . --root conn2flow-site=../conn2flow-site`: found 6, planned-creation 2, ambiguous 3 (`dashboard-site-toolbar.html` pt-br/en e `en/` sem pasta), 0 erros, 0 falhas de leitura.

## Entrega

- `dashboard.iframe-toolbar.js` + `dashboard-site-toolbar.html` (pt-br/en): overflow por medição real (`scrollWidth <= clientWidth`, ResizeObserver, `resize`, `setEdit`, `document.fonts.ready`). Primeiro compacta rótulos (`data-c2f-tb-compactar`, versão curta "Salvar"), depois recolhe por prioridade (`data-c2f-tb-prioridade`) no botão "•••" (`aria-haspopup`, `aria-expanded`, `aria-controls`, Escape, clique fora, setas). Itens do menu com ícone + rótulo chamam `.click()` no original (mesmos `postMessage c2f-toolbar:*`); `rectDe()` usa o "•••" para coordenadas. Salvar e Sair nunca recolhem. `pushHeight()` considera o menu aberto.
- `#c2f-ai-btn` com `aria-label` (REQ-366 §2.3.4).
- Correção do Chromium F4 (`f99e1f7d`): o `.conn2flow-widget-wrapper` de edição (`html-editor.js`) usa `outline` em vez de borda e sem padding lateral; o host vazava 7 px a 375 px no modo de edição.
- Testes: `dashboard-iframe-toolbar-overflow-req363.test.js`, `html-editor-widget-wrapper-req363.test.js`.

## Validação

- Vitest completo 121 arquivos, 1339/1339. PHPUnit LF no `ssh lab` (`~/c2f-lf-baseline/conn2flow`, `caf78aa0`): 2896 testes, 0 falhas, 8 skipped.
- `./c2f manager:update-all --target=conn2flow-site-local` e `--target=conn2flow-site-distribuido-lab`, sequenciais, 2 rodadas (inicial e pós-correções): exit 0, `css:rebuild` 0 erros.
- Chromium (Playwright headless, Admin, Editbar real), capturas em `memory/raw/active/req363-364-366/`:

| CA | Medida | Resultado |
|---|---|---|
| CA-1 | `#c2f-toolbar-bar` sw/cw 393/393 e 375/375; só rótulos compactados, nada recolhido | atende |
| CA-2 | editbar 393/393 e 375/375; 8 itens no "•••" com ícone e rótulo; iframe 74 → 380 → 74; Código, Celular e Adicionar executam; Salvar/Sair visíveis; host 375 = innerWidth após F4 | atende |
| CA-3 | 1280: `[data-c2f-tb-recolhido]` vazio nas duas barras, sw = cw | atende |
| CA-4 | pt-br/en, Vitest verde, Labs publicados | atende |

## Pendências

1. Homologação visual humana.
2. Textos fixos herdados no template da Editbar (`data-c2f-tb-rotulo`, `aria-label`, `title`) — achado menor #7 da revisão; candidato a lote de acabamento (variáveis).

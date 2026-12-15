---
id: "BATCH-367"
title: "REQ-357 — Modais compartilhados em <dialog> UI 3.0, sdd.keep_menu no docs:build e option-choice no widget forms"
status: "pronto-para-homologacao-humana"
date: "2026-12-15"
author: "executor"
target_repo: "conn2flow"
req: "REQ-357"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
depends_on:
  - "REQ-354"
  - "REQ-355"
  - "REQ-356"
summary_short: "10 componentes compartilhados (20 HTML) migrados de .ui.modal para <dialog> com adaptador compatível; sdd.keep_menu (padrão true) no docs:build; option-choice/option-select/password-toggle resolvidos no template do formulário. Vitest 1013/1013, PHPUnit LF 2763 sem falhas, 2 Labs com saída 0, Chromium 18/18 com 0 .ui.modal."
---

# BATCH-367 — REQ-357 (Bloco A da esteira de consolidação)

Projeto `conn2flow`, raiz original `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Worktree temporária
`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352`, branch `feat/req-352-ui3-conformidade-e-navegacao` (a mesma
dos BATCH-361 a 366; junctions de `vendor` e `node_modules` a desfazer na faxina da REQ-252). Requisição:
`memory/human-requests/req-357.md`. Topologia: Arquiteto de Execução com dois subagentes Opus (partições disjuntas).
Autonomia: autônomo monitorado. Destinos: somente Labs locais.

## Live Todo

- [x] Preflight `mdd req preflight` (0 erros com a raiz do Site declarada) e partição A1/A2.
- [x] A1: modais compartilhados em `<dialog>`.
- [x] A2: `sdd.keep_menu` e `option-choice`.
- [x] `assets:minify`, Vitest, PHPUnit LF, pipeline nos dois Labs, Chromium 1280/390, allowlist do Demo.
- [ ] Homologação humana.

## Entregas

- **1.1 Modais compartilhados (A1).** `html-editor-modal`, `html-editor-visual-modal`, `ia-prompt-modais`,
  `interface-iframe-modal` e `html-editor-page-modification` (e as variantes `-tailwind`, pt-br/en) viraram
  `<dialog class="c2fc-modal …" data-c2f-dialogo>` sem `ui modal`. Um adaptador em `controles.js` fica sobre
  `$.fn.modal`/`$.fn.dimmer`: o que é `<dialog>` vai para o nativo (`showModal`, Esc, fundo), os `.ui.modal` de outros
  módulos seguem no Fomantic; callbacks `onShow/onVisible/onHide/onHidden/onApprove/onDeny` e `closable` preservados.
  Alias de seletor legado (`.ui.modal.iframePagina`, `.previsualizar.modal`) para os nomes migrados; API nova
  `c2fControles.modal`. O seletor limpa o widget-alvo ao fechar (defeito achado na implementação). O loader do seletor
  mantém a classe-gancho `dimmer` (contrato do `HtmlEditorTailwindReq219Test`), sem `ui`.
- **1.2 `sdd.keep_menu` (A2).** `DocsBuilder::keepSddMenu()` lê `sdd.keep_menu` (padrão `true`, DEC-136). Com `false`
  o grupo MDD não entra no `docs-sidebar` gerado, com a seção ligada ou desligada; nenhuma página `docs-sdd*` é
  retirada. Documentado em `ai-workspace/{pt-br,en}/docs/` (guia e referência do `docs`).
- **1.3 `option-choice` (A2).** Causa: `forms_widget_render_field()` só recebia o template do item; os blocos-modelo
  ficam no fim do formulário (req-173). `forms_widget_modelo_bloco()` procura no item e depois no formulário, para
  `option-choice`, `option-select` e `password-toggle`; parâmetros novos opcionais (retrocompatível). Mesma correção no
  `forms-search`. Versões: `forms` 1.1.8, `forms-search` 1.1.5, `galleries` 1.0.11, componentes +1.

## Validação

| Verificação | Resultado |
| --- | --- |
| `./c2f assets:minify` | 7 gerados, 72 coerentes, 0 falhas |
| Vitest completo | 98 arquivos, 1013/1013 (dois testes de varredura ganharam timeout de 30 s; isolados levam 1,7 s) |
| Testes novos | `req357-dialogos-compartilhados.test.js` 36; `DocsSddKeepMenuReq357Test` 4; `FormsOptionChoiceTemplateReq357Test` 4 (falham no código do HEAD) |
| PHPUnit LF (clone no `ssh lab`) 1ª rodada | 2763 testes, 2 falhas (`HtmlEditorTailwindReq219Test`, contrato `dimmer`), corrigidas |
| PHPUnit LF final | 2763 testes, 30.536 asserções, 0 falhas (8 skipped, 4 deprecations), 4 min 15 s |
| `DemoWasmBundleTest` | 27 hashes renovados no `cli/demo-wasm.allowlist` (só arquivos modificados, bytes LF); 8/9 OK, 1 skipped |
| `manager:update-all --target=conn2flow-site-local` | saída 0 (1 min 39 s; 2ª rodada 1 min 05 s) |
| `manager:update-all --target=conn2flow-site-distribuido-lab` | saída 0 (16,4 s; 2ª rodada 17,1 s) |
| Chromium 1280/390 (`memory/validation/req357-lab.cjs`) | 18/18 sem ressalva: 0 `.ui.modal`, 0 erro de console, 0 rolagem horizontal; `$('.ui.modal.iframePagina').modal('show')` abriu o `<dialog>` modal, Esc fechou e sem fundo visível extra em 14/14 (inclui o iframe do canal distribuído em `checkouts/adicionar` e `subscriptions-config`) |

Rotas: Central `checkouts/adicionar`, `subscriptions-config`, `admin-paginas`, `admin-paginas/editar`,
`galleries/adicionar`; Distribuído `checkouts/adicionar` e `subscriptions-config` (medidos dentro do iframe
`/_distributed/run/…`), `admin-paginas` e `admin-paginas/editar`. O marcador `[[item#…]]` em `galleries/adicionar` é o
texto de ajuda que documenta as variáveis (falso positivo). Resultado: `memory/raw/active/req357/chromium/resultado.json`.

## Commits

Dois commits na branch (fontes e derivados do pipeline separados), com `git add` por caminho.

## Pendências e riscos

- **Site (corrigir na REQ-252 Parte 1):** `gestor/modulos/3d-catalog/catalog-3d-admin.js:805` usa
  `document.querySelector('.ui.modal.iframePagina iframe')` sem jQuery; o alias não alcança e a escolha de imagem do
  CRUD do 3d-catalog fora do distribuído seria ignorada. Troca por `.iframePagina iframe`.
- O adaptador pressupõe o Fomantic carregado antes do `controles.js` (reinstala no `DOMContentLoaded`).
- Modais Fomantic de alerta, deleção, carregando e autorização seguem fora do escopo.
- `forms-search` não limpa os blocos-modelo da saída como o `forms` (defeito anterior, não tratado).
- Docs editadas mantêm `verified_at: 8a228ba4` (o `docs:audit` pode apontá-las).
- Homologação humana: editor visual (preview desktop/tablet/mobile, Salvar), ImagePick do editor, renomear seção,
  prompts de IA salvar/excluir, galeria com várias imagens.

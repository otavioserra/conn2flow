# REQ-352 — Fase 0: auditoria UI 3.0 do Core (somente leitura)

- **Auditor:** subagente `audit-ui3-core` (Fase 0, read-only). Nenhum código alterado; este é o único arquivo criado.
- **Raiz auditada:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352` (branch `feat/req-352-ui3-conformidade-e-navegacao`).
- **Data:** 2026-12-13.
- **Método:** varredura por script Python (regex com fronteira de token; comentários JS/PHP mascarados; `*.min.js`, `*.precompiled.css` e derivados ignorados) e conferência manual de cada trecho citado. Espelhos `pt-br`/`en` foram agrupados: as linhas citadas são do `pt-br` e o `en` existe com a mesma estrutura, salvo indicação. **Nenhum módulo do Core tem `es`** (apenas `pt-br` e `en`).
- **Convenção das contagens:** `N (M)` = N ocorrências em todos os idiomas, M distintas (pt-br + código).

---

## 1. Resumo executivo

### 1.1 Placar por tipo de desvio

| Tipo | Ocorrências (todos os idiomas) | Distintas | Baseline da REQ | Observação |
|---|---|---|---|---|
| `<select>` sem `data-c2f-select` em tela administrativa | 41 | 24 | — | 30 já têm `c2fc-campo-selecao` (select nativo padronizado da REQ-240); 11 sem classe nenhuma |
| `<select>` em **templates públicos** (widgets do site) | 46 | 23 | — | pages-index 14, publisher-index 12, forms 10, forms-search 10. Fora do painel: não recebem `controles.js` |
| **Total de `<select>` crus** | **87** | 47 | **57** | Os 57 da REQ = 46 públicos + 11 sem classe. Os 30 com `c2fc-campo-selecao` e sem `data-c2f-select` não entraram na conta da REQ |
| `.c2fc-abas-lista` sem `data-c2f-abas` | 68 | 34 | **56** | Todas ligadas por `data-tab` + `.tab()` (ponte) ou JS próprio |
| Barras de abas ad-hoc (sem `.c2fc-abas-lista`) | 22 | 11 | — | Não contadas na REQ |
| Barras com `data-c2f-abas` (conformes) | 6 | 3 | 4 | admin-atualizacoes (2) e forms-submissions (1) |
| `alert()`/`confirm()`/`prompt()` nativos reais | 11 | 11 | **32** | +4 reservas legítimas (`window.c2fControles ? dialogo : confirm`) +2 em comentário +15 em `.min.js` = 32 |
| Marcação Fomantic foco (`ui message/modal/dropdown/form/button/segment`, `tabular`) | 319 | 161 | **9 módulos** | Presente em 21 módulos, mas só **10 têm uso ativo em tela Tailwind**; o resto é componente legado/órfão ou página pública |
| Chamadas jQuery Fomantic (`.dropdown(`, `.tab(`, `.modal(`, `.checkbox(`, `.dimmer(`, `.popup(`, `.transition(`, `.toast(`) | 96 | 96 | — | Funcionam via ponte de `controles.js` (sem Fomantic na página) |
| Alertas inline ad-hoc (Tailwind `bg-*-50 border text-*`) | 88 | 51 | — | 24 distintos em páginas públicas de perfil-usuario |
| Modais ad-hoc (`fixed inset-0` fora de `<dialog>`) | 14 | 7 | — | +7 painéis `position:fixed` montados em JS (editor público do dashboard) +1 `ui modal` JS (galleries) |
| `font-family` avulso | 7 html/js + 5 css | 4 + 5 | — | Quase todos legítimos (e-mail, preview, layout 3D); só o `.ql-editor` Lato do publisher-pages é resquício |
| Shorthand `font:` inválido em `controles.css` | 5 | 5 | — | Bug novo, ver 2.6 |

### 1.2 Os pontos que mais importam

1. **A causa do vazamento da caixa nativa do `<select>` está confirmada, mas o mecanismo é mais amplo que o descrito na REQ.** `.c2fc-select select.c2fc-nativo` (especificidade 0,2,1) vence `.c2fc-campo-selecao` (0,1,0) na largura, mas **não zera `padding`, `border`, `margin`, `appearance` nem `overflow`**. O que realmente faz a caixa aparecer: (a) utilitários Tailwind v4 com `!` (camada com `!important` vence CSS fora de camada sem `!important`), presentes hoje em `perfil-usuario.json` (`classe-campo`: `block! w-full! border! px-3! py-2! bg-white!`); (b) CSS Fomantic `.ui.form select` (mesma especificidade, carregado depois) em telas híbridas; (c) regras de módulo/projeto com especificidade maior. A blindagem com `!important` proposta na REQ resolve os três.
2. **46 dos 57 selects do baseline são templates públicos** (widgets de listagem e de formulário que o site do usuário renderiza). Migrá-los para `data-c2f-select` não funcionaria (o site público não carrega `controles.js`) e mudaria o visual do site do cliente → **Zona VERMELHA**. Os 11 restantes, mais os 30 `c2fc-campo-selecao` sem atributo, formam o alvo real (41).
3. **Quase toda barra `.c2fc-abas-lista` sem `data-c2f-abas` está ligada por `data-tab` + `$.fn.tab` da ponte**, com JS do módulo reagindo à troca (recarregar preview, CodeMirror). A troca não é mecânica: é preciso trocar `data-tab` → `data-c2f-aba`, criar `data-c2f-painel` e religar o JS → **AMARELA** em forms, forms-search, galleries, menus, pages-index, publisher-index, publisher-highlights, cookie-consent e usuarios-perfis.
4. **Diálogos nativos reais são só 11**, e 9 estão no **editor visual do site público** (`dashboard.toolbar.js`, `dashboard.demo-toolbar.js`), onde `c2fControles` não é carregado → AMARELA (usar o padrão reserva `window.c2fControles ? … : alert`, ou carregar os controles na toolbar). Apenas `admin-comunicacao.js` (2) é troca VERDE.
5. **Os 9 módulos Fomantic da REQ estão quase todos em componentes legados ou órfãos**, servidos só como reserva de `interface_componente_variante()` ou sem referência nenhuma (`modal-componente`, `modal-layout`, `arquivos-lista`, `atualizacoes-disparar`). Pela DEC-136 ficam **VERMELHOS** (não mexer, não remover). **Fora da lista da REQ** há Fomantic **ativo** em telas Tailwind: `admin-categorias` (3 componentes: `ui message`, `ui table`, `ui button`, `ui breadcrumb`), `tabular menu`/`ui dimmer` em 8 módulos do Core-B/C e `ui small modal` montado em `galleries.js:569`.
6. **A paleta Ctrl+K não tem fonte única de dados hoje.** `admin_topbar_catalogo()` (`gestor/bibliotecas/admin-topbar.php:8`) lista só páginas do banco filtradas por `gestor_permissao_modulo()`. **Não inclui os módulos distribuídos da REQ-315**: eles só entram no menu lateral, por `modulo_distribuido_injetar_menu()` (`gestor/gestor.php:367`, `gestor/bibliotecas/modulo-distribuido-protocolo.php:1018`).
7. **Bug tipográfico novo em `controles.css`:** 5 declarações `font: … inherit` são shorthand inválido (`inherit` não combina com outros valores) e o navegador descarta a declaração inteira: `.c2fc-botao` (l.82), `.c2fc-entrada` (l.90), `.c2fc-campo-entrada` (l.96), botão "mais" do histórico (l.174), `.c2fc-select-busca` (l.253). O preflight do Tailwind esconde o problema; em página Fomantic/híbrida os botões caem na fonte padrão do navegador (13,33 px).
8. **Já existe um `--c2fc-texto`** (cor, l.131, paleta `.c2fc-acao`/`.c2fc-cor-*`). Os novos tokens `--c2fc-texto-xs…2xl` não colidem no nome, mas confundem → sugestão: `--c2fc-fonte-tam-*` ou documentar a diferença.
9. **Abas fora do padrão REQ-308:** `equipe.html:13` usa `overflow-x-auto` (rolagem lateral, proibida pela REQ-308) e cor `emerald` fora do token de ação; `perfil-usuario.html:2`, `admin-comunicacao.html:68` e `dashboard-cards-tailwind.html:64` têm abas próprias com JS próprio.
10. **Arquivos gerados compartilhados (`asset-versions.json`, `minify-manifest.json`, `cli/demo-wasm.allowlist` com 122 arquivos de módulo)** mudam com qualquer edição de asset ou módulo listado. Se cada partição regenerar por conta própria, haverá conflito → regenerar **só na consolidação (Fase 3), pelo Orquestrador**.

---

## 2. Motor UI 3.0 (briefing da Fase 1)

### 2.1 Arquivos, tamanhos e versões

| Arquivo | Linhas | Bytes (CRLF no checkout) | Como a versão chega ao navegador |
|---|---|---|---|
| `gestor/assets/interface/controles.css` | 534 | 52.689 | `controles_incluir()` usa `$_GESTOR['biblioteca-interface']['versao']` = `gestor_asset_version('interface','1.1.10')` (`gestor/bibliotecas/interface.php:23`) → hash do dono `interface` em `gestor/assets/asset-versions.json` (`"interface": "876e0cc60c76dfcc"`) |
| `gestor/assets/interface/controles.js` | 1.625 | 100.271 | idem; `.min.js` gerado (`controles.min.js`), registro em `gestor/assets/minify-manifest.json` l.77-81 (`sha1 e80a785…`, origem 100271, min 51325) |
| `gestor/bibliotecas/controles.php` | 209 | 12.400 | PHP; hash em `cli/demo-wasm.allowlist` l.470 |
| `gestor/assets/global/admin-topbar.js` | 376 | 22.360 | `admin_topbar_renderizar()` → `recursos_tag_js('global/admin-topbar.js', gestor_asset_version())` (`admin-topbar.php:88`), versão do **sistema** (`"system"` em asset-versions.json); manifest l.42-46 |
| `gestor/assets/global/admin-topbar.min.js` | 1 | 12.151 | gerado |
| `gestor/bibliotecas/admin-topbar.php` | 175 | — | allowlist l.456 |
| `gestor/resources/{pt-br,en}/components/admin-topbar-tailwind/admin-topbar-tailwind.html` | 130 | — | versão `1.6` em `gestor/resources/pt-br/components.json:802` (e `en`); referenciado em `layouts.json:140` |
| Textos | — | — | `gestor/resources/{pt-br,en}/variables.json` (ids `controles-*` a partir da l.794; `topbar-*` a partir da l.984). Sem `es` no Core |

Arquivos gerados que mudam junto: `gestor/assets/asset-versions.json`, `gestor/assets/minify-manifest.json`, `cli/demo-wasm.allowlist` (sha256 de `assets/interface/controles.{css,js,min.js}` l.51-53, `assets/global/admin-topbar{,.min}.js` l.27-28, `bibliotecas/admin-topbar.php`, `bibliotecas/controles.php`, `bibliotecas/interface.php` e 122 arquivos de módulo).

### 2.2 `controles.css` — mapa por seção

| Linhas | Seção |
|---|---|
| 7 | `.c2fc-oculto` |
| 8-28 | Tokens `:root` (REQ-300): `--c2fc-acao`, `-escuro`, `-texto`, `-claro`, `-suave`, `-borda`, `-realce`, `-foco`, `-anel`; `--c2fc-disponivel{,-claro,-borda}`; `--c2fc-avisos-base`. **Não há tokens tipográficos.** Variáveis locais `--c2fc-forte/claro/borda/texto` na l.131 (`.c2fc-acao`) e l.138-148 (`.c2fc-cor-*`) |
| 33-34 | `.c2f-painel-pagina` (`--c2f-painel-largura`, `--c2f-painel-respiro{,-sm}`) — não define fonte nem tamanho |
| 56-62 | Diálogos (`.c2fc-overlay` z 100020, `.c2fc-dialogo`, título, corpo, ações) — **`<div>` overlay, não `<dialog>`** |
| 64-81 | `.c2f-distributed-picker` (`<dialog>` + `::backdrop`) |
| 82-91 | Botões e `.c2fc-entrada` |
| 92-108 | Campos (`.c2fc-campo`, `-rotulo` 14px/500, `-entrada`, `-ajuda` 12px, `-erro` 12px) |
| 128-155 | Ações por linha e paleta `.c2fc-cor-*` |
| 156-177 | Histórico |
| 178-208 | Blocos para HTML montado por JS: `.c2fc-nota` (l.179) + `-sucesso/-erro/-alerta`, `.c2fc-cartao` |
| 214-237 | Avisos (toasts) `.c2fc-avisos` z 100030, `.c2fc-aviso{,-sucesso,-erro,-alerta}` |
| 239-260 | **Select** |
| 262-270 | Chave |
| 272-310 | Abas + seletor compacto REQ-308 (`@media max-width 639.98px`, l.306-310) |
| 312-341 | Dica `data-c2f-dica` (só CSS, `::after`, z 100025; posições por `data-c2f-dica-pos`) |
| 342-348 | Carregando |
| 349-371 | Ponte Fomantic (CSS) |
| 380-454 | REQ-239/243: toolbar, `.c2fc-alerta` (l.386-392), `.c2fc-campo-selecao` (l.406), z-index forçados (l.408), `.c2f-breadcrumb` (l.414) |
| 455-506 | REQ-240/242/243: estados do `.c2fc-campo-selecao` (l.456-460), `.c2fc-alerta-sucesso/-aviso` (l.461-462), `.c2fc-select-painel.c2fc-flutuante` (l.477) |
| 508-534 | Calendário (`input.c2fc-calendario-nativo` l.510) |

### 2.3 Bug raiz do `<select>` — linhas exatas

```
241: .c2fc-select select.c2fc-nativo { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
406: .c2fc-campo-selecao, .c2fc-campo-moeda { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; padding: 8px 12px; color: #0f172a; font-size: 14px; }
456: .c2fc-campo-selecao { box-sizing: border-box; line-height: 1.4; font-family: inherit; }
457-460: :hover / :focus (box-shadow 3px) / :disabled / [aria-invalid]
510: input.c2fc-calendario-nativo { position: absolute !important; width: 1px !important; height: 1px !important; margin: -1px !important; padding: 0 !important; overflow: hidden !important; clip: rect(0 0 0 0) !important; white-space: nowrap !important; border: 0 !important; }
```

- Com `.c2fc-campo-selecao` + `.c2fc-nativo`, a l.241 vence a largura, mas `padding: 8px 12px` + `border: 1px` + `box-sizing: border-box` (l.456) deixam uma caixa mínima de ~26×19 px, sem `appearance: none`, `margin: -1px` nem `clip`. Hoje ela fica escondida só pelo `opacity: 0`.
- Qualquer regra que vença `opacity`/`width` sem `!important` a expõe: utilitários Tailwind v4 com `!` (camada + `!important` vence CSS fora de camada); `.ui.form select` do Fomantic; regras de módulo com id. No Core, o caso concreto é `gestor/modulos/perfil-usuario/perfil-usuario.json` (`classe-campo` = `block! w-full! rounded-lg! border! … px-3! py-2!`, aplicada aos selects `#api-token-expiracao` e `#seg-2fa-metodo`; ao migrá-los para `data-c2f-select`, a caixa nativa vaza).
- O `input.c2fc-calendario-nativo` (l.510) já tem a blindagem, mas **sem `clip-path`, `opacity`, `pointer-events` e `appearance`** — vale alinhar os dois numa regra `sr-only` comum (ex.: `.c2fc-nativo-oculto`).
- Ordem/escopo: `.c2fc-select-painel` tem `z-index 100015` (l.251), sobrescrito por `z-index: 100050 !important` na l.408 junto com `[data-c2f-dica]::after`.

### 2.4 `controles.js` — estrutura e API pública

- IIFE `(function (global) { … })(window)` (l.32-1625). Base de classes: `Controle` (l.98), `estender` (l.120), `registrar` (l.128), `de` (l.129), `criar` (l.130: **deduplica por `WeakMap`**, ou seja, `criar` repetido devolve a mesma instância).
- **API `window.c2fControles`** (l.1171-1178): `Controle, estender, registrar, criar, de, iniciar, tipos, dialogo, aviso, carregando, texto, formatado, select(nativo, opcoes), calendario(input, opcoes), instancia`. Depois: `ponteAtiva` (l.1474), `marcarDataChecked` (l.1586).
- **`iniciar(raiz)`** (l.1162-1169): varre `[data-c2f-controle]`, `select[data-c2f-select]`, `[data-c2f-abas]` e `input[type="date"][data-c2f-calendario]`. Roda em `preparar()` (l.1623: `ponte → marcarDataChecked → iniciar(document) → imagemSeletor → observarSelects`) no `DOMContentLoaded`.
- **Hidratação do select** — `Select.montar` (l.357-421): envolve o nativo em `div.c2fc-select` (l.384-385), adiciona `.c2fc-nativo`, `tabindex=-1` e `aria-hidden=true` (l.386-388); intercepta os setters `value`/`selectedIndex` (l.406-415); `MutationObserver` com `childList, subtree` no nativo → `_desenharGatilho` (l.416-419).
  - **Lacunas:** (a) o observer **não observa atributos**: `disabled`/`required` mudados por fora não atualizam o gatilho (o visual fica habilitado, `tabindex 0`); (b) com o painel aberto, mudar `<option>` redesenha só o gatilho, não a lista (é preciso chamar `atualizar()`, l.675); (c) não há sincronização de `required`/`:invalid` com o gatilho (`aria-invalid` só existe na ponte `form`, l.1405); (d) no teclado (`_teclado`, l.491-499) faltam Home/End/PageUp/PageDown e a busca por digitação sem campo de busca.
- **Selects dinâmicos** — `observarSelects()` (l.1590-1621): observa `document.body` e monta só `select[data-c2f-select]` ou o que já está dentro de `.c2fc-select` (cópia clonada), ignorando `<template>`. **Select injetado por JS sem o atributo não é hidratado**, a não ser que o módulo chame `.dropdown()`, porque a ponte `$.fn.dropdown` (l.1228) cria o controle sobre **qualquer** select (`controleDe`, l.1215). Dupla inicialização não acontece (o `criar` deduplica), mas a configuração `onChange` da ponte só é ligada uma vez (`ponteConfigurada`).
- **Flutuante** — `abrir()` (l.573-605): `_precisaFlutuar()` (l.607-620: ancestral `dialog`/`.modal`, `overflow` que recorta, transform/filter/contain) → `.c2fc-flutuante` + `popover="manual"` + `showPopover()` (top layer); `_posicionar()` (l.622-632) calcula `position: fixed` pelo gatilho e abre para cima quando faltam 300 px embaixo; reposiciona em scroll/resize/`c2f-toolbar-offset`; fecha junto com o `<dialog>` (l.594-597). Não há correção horizontal contra a borda da viewport/iframe (o painel herda `left`/`width` do gatilho).
- **Diálogos** — `dialogo(tipo, …)` (l.169-223) monta `div.c2fc-overlay > div.c2fc-dialogo[role=dialog|alertdialog]`, prende o foco no Tab, Esc nega, Enter aprova e o clique no fundo nega (menos no `alerta`). É anexado em `modalAberto() || document.body` (l.142-150: último `dialog:modal`), o que evita o fundo duplo dentro de `<dialog>`. API `dialogo.alerta|confirmar|perguntar` (l.225-233); `confirmar` aceita objeto `{titulo, mensagem, ok, cancelar, perigo}`.
- **`<dialog>` fecha ao clicar fora** (l.237-279), com opt-out `data-c2f-sem-fechar-fora`. Base pronta para o drawer.
- **Aviso (toast)** — `aviso(mensagem, tipo, ms|{tempo})` (l.290-323): área `.c2fc-avisos` anexada no modal aberto ou no `body`, deduplica mensagem igual, máximo de `MAXIMO_AVISOS`, pausa no hover; ao fechar o `<dialog>` a área volta ao destino anterior (l.326-329).
- **Abas** — `Abas.montar` (l.755-799): botões `[data-c2f-aba]`, painéis `[data-c2f-painel]`; a lista recebe `.c2fc-abas-lista` sozinha; o seletor compacto (`_montarSeletor`, l.829-886) entra com 3+ abas (opt-out `data-c2f-abas-sem-seletor-mobile`); memória por `sessionStorage` (`chaveMemoriaAbas`, l.737), `?tab=`, `#hash`, `data-c2f-abas-param`/`-escopo`. **Não lê `data-tab`** (formato Fomantic), que continua sendo tratado pela ponte `$.fn.tab` (l.1289-1321).
- **Dica** — só CSS (`::after`, l.312-341), sem JS: não detecta colisão com a viewport nem com a borda do iframe (é a origem do corte que a REQ cita).
- **Ponte Fomantic** (l.1180-1575): `dropdown`, `checkbox`, `tab`, `modal` (`.c2fc-ponte-modal` + overlay próprio), `dimmer`, `popup`, `form`, `toast`, `search`, `transition`. Só entra quando `$.fn.dropdown` não existe.
- **Ainda não existem:** `data-c2f-subnav`, `.c2fc-trilha`, `data-c2f-drawer`, `.c2fc-passos`, `.c2fc-filtros`, `data-c2f-alerta-fechar` nem atalho Ctrl+K (conferido por busca).

### 2.5 `controles.php`

`controles_textos()` (l.14: ids `controles-ok, -cancelar, -buscar, -sem-resultado, -carregando, -fechar, -selecione, -confirmar, -remover, -atencao, -mes-anterior, -proximo-mes, -disponivel, -indisponivel, -secao-atual`); `controles_incluir()` (l.26, enfileira `controles.css/js` + `campo-moeda.js` e expõe `gestor.controlesTextos`); `controles_select()` (l.53: já emite `data-c2f-select="1"` + `c2fc-campo-selecao`); `controles_chave()` (l.97); `controles_abas()` (l.113: `<div data-c2f-abas><div>botões</div>painéis</div>`); `controles_atributos()` (l.135); `controles_campo()` (l.151); `controles_botao()` (l.198). Os novos helpers `controles_trilha()`, `controles_subnav()`, `controles_passos()` e `controles_filtros()` entram aqui, e os textos novos em `controles_textos()` + `gestor/resources/{pt-br,en}/variables.json`.

### 2.6 Tipografia hoje em `controles.css`

- Pilhas `system-ui, -apple-system, "Segoe UI", Roboto, sans-serif` fixas em 7 lugares: l.58 (diálogo), 162-163 (histórico), 218 (aviso), 240 (select), 321 (dica), 511 (calendário).
- **Shorthand inválido (bug):** l.82 `.c2fc-botao { font: 500 14px/1.2 inherit }`, l.90 `.c2fc-entrada`, l.96 `.c2fc-campo-entrada`, l.174 `#_gestor-interface-edit-historico-mais { font: 500 13px/1.2 inherit }`, l.253 `.c2fc-select-busca { font: 14px/1.4 inherit }`. O correto é `font: 500 14px/1.2 var(--c2fc-fonte-sans)` ou separar em `font-family: inherit` + tamanho/peso.
- Tamanhos em uso: 11, 12, 13, 14, 15, 16, 18 e 24 px; pesos 400/500/600/700. Mapeiam bem na escala da REQ (12/13/14/15/18/22/26). Faltam 11 px (rótulos de grupo e seletor de abas) e 16/24 px.

### 2.7 Topbar e a fonte de dados da paleta Ctrl+K

- Renderização: `gestor/gestor.php:3741-3743` troca `@[[admin-topbar]]@` por `admin_topbar_renderizar()` (`admin-topbar.php:64-90`), que injeta `data-topbar-state` (JSON: `catalogo`, `favoritos`, `atual`, `disponivel`, `larguraConteudo`) no componente `admin-topbar-tailwind`.
- `admin_topbar_catalogo()` (l.8-36): `paginas ⨝ modulos` ativos do idioma, `sem_permissao = 0`, `raiz IS NOT NULL OR opcao='adicionar' OR modulo IN ('dashboard','perfil-usuario')`; filtra por `gestor_permissao_modulo(false, $modulo)` (RBAC) e por `gestor_acesso('adicionar', $modulo)` nas páginas de adicionar; só aceita a opção `''|listar|adicionar|inicio`; o caminho passa por `admin_topbar_caminho_seguro()` (l.38). **Já é uma lista autorizada pelo RBAC**, reaproveitável pela paleta (módulos + "Adicionar X").
- **Distribuídos (REQ-315) não entram no catálogo da topbar.** O menu lateral os recebe por `gestor_pagina_menu()` (`gestor/gestor.php:105`) → `modulo_distribuido_injetar_menu($menuPerfilId, $modulos, $usuarios_perfis_modulos, $paginas, $modulos_grupos)` (l.367). A lista autorizada sai de `modulo_distribuido_modulos_menu()` (`gestor/bibliotecas/modulo-distribuido-protocolo.php:979-1013`: interseção do plano com os módulos locais, filtro por perfil e filtros `menu.modulos`/`menu.filtrar`), com itens `{id, nome, icone, caminho, origin:'distributed', grupo, cover}`. O dashboard faz a mesma injeção (`dashboard.php:829, 1139, 1461`).
- **Proposta para a Fase 1:** `admin_topbar_catalogo()` (ou um `admin_topbar_paleta()` novo) passa a somar `modulo_distribuido_modulos_menu()` quando o site tem `modulo-distribuido.app-id`, sempre do lado do servidor, nunca do cliente. Ações fixas ("Configurações", "Sair" = `signout/`, "Adicionar página" se `gestor_acesso('adicionar','admin-paginas')`). Busca sem acento reaproveitando o `semAcento` do `controles.js` (hoje privado no IIFE; o `filter()` da topbar, l.288-295, usa `toLocaleLowerCase` sem normalizar acento).
- `admin-topbar.js`: `iniciar()` (l.4), disclosures com `[data-topbar-toggle]` (l.17-99; Esc global na l.95), favoritos com drag-and-drop (l.100-280), `<dialog id="topbar-customize">` (l.297-310), largura do conteúdo (l.314-353), idioma (l.356-). Os dois `<select>` da topbar (`#topbar-content-width` e `#topbar-language`, `admin-topbar-tailwind.html:70` e `:78`) são **nativos sem `data-c2f-select`**. O iframe distribuído fecha os menus por `postMessage` `c2f:distributed:pointerdown` (l.86-93).

### 2.8 Testes existentes que cobrem o motor

- Vitest: `tests/Unit/JS/controles.test.js` (19 casos), `req300-controles.test.js` (19; inclui a guarda "núcleo sem `window.confirm` direto fora de reserva", só para `admin-cron.js` e `admin-environment.js`, l.107-115), `req308-controles.test.js` (18, abas/seletor/toast/dialog), `req242-refinamentos.test.js` (10, inclui topbar), `req243-refinamentos.test.js` (20), `interface-listar-tailwind.test.js`, `distributed-frame.test.js`, `PageVisibilityConfirmationReq276.test.js`, `PublisherPagesTailwindReq221.test.js`, `req222-modules.test.js`.
- PHPUnit: `tests/Unit/PHP/ControlesReq219Test.php`, `AdminTopbarReq233Test.php`, `RefinamentosReq242Test.php` (inclui regex de `data-c2f-select="1" class="c2fc-campo-selecao"`), `AdminModulesTailwindReq223Test.php`, `LayoutAdministrativoTailwindTest.php`, `TailwindRecursosTest.php`, `IdiomaRegistroReq348Test.php`, `ChoquesLoteReq286Test.php`, `AssetVersionsTest.php`, `AssetsMinifyTest.php`, `PipelineMinificaAntesReq219Test.php`, `tests/Integration/DemoWasmBundleTest.php` (confere a allowlist).
- E2E: `tests/E2E/req320-controles-select.spec.js`, `req320-usuarios-perfis.spec.js`.
- **Lacunas para a guarda permanente:** não há teste do CSS do `.c2fc-nativo`; a guarda de `confirm` cobre só 2 arquivos; nada impede um `<select>` novo sem `data-c2f-select` nem `.c2fc-abas-lista` sem `data-c2f-abas` em tela administrativa.

### 2.9 Outros pontos do motor

- **BL-067** (reentrada no iframe distribuído): confirmado em `gestor/assets/global/global.js:182` (reserva `signin/` sem saber do distribuído) e `gestor/modulos/publisher-pages/publisher-pages.js:593`. O item está em `memory/backlog/` **sem promoção humana**: pela regra do Intake Gate, não deve ser implementado nesta REQ sem promoção explícita → **VERMELHA**.
- O diálogo dos controles é `div.c2fc-overlay` (não `<dialog>`). Dentro de `<dialog>` modal ele nasce dentro do top layer, mas no iframe distribuído o fundo cobre só o iframe. Para unificar com o `postMessage` da REQ-338 é preciso decidir se o fundo deve ir para a janela-mãe.

---

## 3. Tabelas por partição

Colunas: `select adm` = select administrativo sem `data-c2f-select`; `select tpl` = templates públicos; `abas` = `.c2fc-abas-lista` sem `data-c2f-abas`; `ad-hoc` = barras de abas próprias (pt-br, com espelho `en`); `dlg` = diálogo nativo; `res` = reserva legítima; `Fom` = marcação Fomantic foco; `jQ` = chamadas jQuery Fomantic; `alerta`, `modal`, `fixed JS`, `fonte`.

### Core-A (Administração e Sistema)

| módulo | select adm | select tpl | abas | ad-hoc | dlg | res | Fom | jQ | alerta | modal | fonte | Zona |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| admin-arquivos | — | — | — | — | — | — | 6 (3) órfão | — | 2 (1) | — | — | VERDE (+VERMELHA no órfão) |
| admin-atualizacoes | 1 | — | — | — | — | — | 36 (18) legado | — | 4 | — | — | AMARELA |
| admin-categorias | — | — | — | — | — | — | 4 (2) **ativo** + pai-info | — | 2 (1) | — | — | AMARELA |
| admin-componentes | — | — | — | — | — | — | 12 (6) órfão | — | — | — | — | VERMELHA (só órfão) |
| admin-comunicacao | 6 (3) | — | — | 1 | 2 | — | — | — | 2 (1) | 2 (1) | — | VERDE/AMARELA |
| admin-cron | — | — | — | — | — | 1 | — | — | 2 (1) | 4 (2) | — | AMARELA (modal/drawer) |
| admin-environment | — | — | 2 (1) | — | — | 1 | — | — | — | — | — | AMARELA |
| admin-ia | — | — | — | — | — | — | — | — | — | — | — | limpo (tipografia) |
| admin-layouts | — | — | — | — | — | — | 12 (6) órfão | — | — | — | — | VERMELHA (só órfão) |
| admin-modos-ia | — | — | — | — | — | — | — | — | — | — | — | limpo |
| admin-paginas | 2 (1) legado | — | — | — | — | — | 10 (5) | 7 | 2 (1) | — | — | AMARELA |
| admin-plugins | — | — | 4 (2) | — | — | — | 18 (9) legado | — | 12 (11) | — | — | VERDE/AMARELA |
| admin-prompts-ia | — | — | — | — | — | — | — | — | — | — | — | limpo |
| admin-templates | — | — | — | — | — | — | — | 1 | 2 (1) | — | — | VERDE |

### Core-B (Conteúdo, Formulários e Navegação)

| módulo | select adm | select tpl | abas | ad-hoc | dlg | res | Fom | jQ | alerta | modal | fonte | Zona |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| forms | 6 (3) | 10 (5) | 14 (7) | — | — | — | 16 (8) | 11 | — | — | — | AMARELA |
| forms-search | 6 (3) | 10 (5) | 14 (7) | — | — | — | 14 (7) | 11 | — | — | — | AMARELA |
| forms-submissions | — | — | — | — | — | — | — | — | — | — | 2 (1) e-mail | limpo (conforme) |
| galleries | 2 | — | 6 (3) | — | — | — | 7 (4) | 10 | — | `ui modal` JS | 9 font-size JS | AMARELA |
| menus | 2 | — | 6 (3) | — | — | — | 6 (3) | 6 | — | — | 4 font-size JS | AMARELA |
| pages-index | — | 14 (7) | 6 (3) | — | — | — | `ui dimmer` | 5 | — | — | — | AMARELA (+VERMELHA tpl) |
| publisher | 6 (3) | — | — | — | — | — | — | 10 | — | — | — | VERDE/AMARELA |
| publisher-highlights | — | — | — | 3 | — | — | 6 (3) | 5 | — | — | — | AMARELA |
| publisher-index | — | 12 (6) | 6 (3) | — | — | — | `ui dimmer` | 5 | — | — | — | AMARELA (+VERMELHA tpl) |
| publisher-pages | 2 legado (só pt-br) | — | — | — | — | — | 16 (9) legado | 12 | — | `.modal()` JS | Lato `.ql-editor` | AMARELA |
| interface | — | — | — | — | — | — | — | — | — | — | — | sem telas (só `interface.json`) |
| variables | — | — | — | — | — | — | — | 1 | — | — | — | VERDE |

### Core-C (Usuários, Acesso, Dashboard e Módulos)

| módulo | select adm | select tpl | abas | ad-hoc | dlg | res | Fom | jQ | alerta | modal | fonte | Zona |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| dashboard | 2 (1) | — | — | 1 | 9 (editor público) | — | 56 (28) legado/teste | 2 | 4 (2) | 8 (4) + 7 fixed JS | 3 (2) preview/layout | AMARELA/VERMELHA |
| dashboard-pages | — | — | — | — | — | — | — | — | 2 (1) | — | — | VERDE |
| equipe | — | — | — | 1 (`overflow-x-auto`) | — | 1 | — | — | 4 (2) | — | — | VERDE/AMARELA |
| perfil-usuario | 6 (3) | — | — | 2 | — | 1 | 76 (38) legado | 2 | 48 (24) | — | — | AMARELA (pública) |
| usuarios | — | — | — | — | — | — | — | — | 2 (1) | — | — | VERDE |
| usuarios-perfis | — | — | 4 (2) | — | — | — | 2 (1) legado | 1 | — | — | — | AMARELA |
| modulos | — | — | — | — | — | — | `ui divider` em saída de debug | 1 | — | — | — | VERDE (+VERMELHA debug) |
| modulos-grupos | — | — | — | — | — | — | — | — | — | — | — | limpo |
| modulos-operacoes | — | — | — | — | — | — | — | — | — | — | — | limpo |
| contatos | — | — | — | — | — | — | 10 (5) **página pública** | — | — | — | 2 (1) e-mail | VERMELHA |
| cookie-consent | — | — | 6 (3) | 3 | — | — | 12 (6) | 6 | — | — | — | AMARELA |

**Lista real de módulos:** os 37 diretórios de `gestor/modulos/` batem 1:1 com as três partições da REQ (além de `CLAUDE.md` e `global.php` soltos na pasta). Nenhuma divergência de nome. `interface` não tem telas (só `interface.json`); `admin-modos-ia` e `admin-prompts-ia` não têm chave `versao` no JSON (só `asset_version`).

---

## 4. Detalhe por módulo

Tipos de tela: **ADM** = `layout-administrativo-tailwind`; **PUB** = `without_permission`/`layout-pagina-sem-permissao-tailwind`/`layout-pagina-padrao`; **PREV/ED** = preview ou editor de conteúdo do usuário; **LEG** = componente Fomantic usado só como reserva de `interface_componente_variante()` (existe gêmeo `-tailwind`); **ÓRFÃO** = recurso sem referência em PHP/JS.

### Core-A

**admin-arquivos** (ADM ×2, PUB ×1)
- Alerta ad-hoc: `resources/pt-br/pages/admin-arquivos-adicionar/admin-arquivos-adicionar.html:139` (rose) → `.c2fc-alerta c2fc-alerta-erro`. VERDE.
- Fomantic ÓRFÃO: `components/arquivos-lista/arquivos-lista.html:27,30,33` (`ui button`) → não mexer. VERMELHA (DEC-136).
- Candidato `.c2fc-trilha`: `pages/admin-arquivos/admin-arquivos.html:7` (`#c2f-breadcrumb`, renderizado por `admin-arquivos.js:254-270`; `admin-arquivos.php:110` `admin_arquivos_breadcrumb()`) e `#c2f-dest-breadcrumb` (`admin-arquivos.js:1011`). AMARELA: o JS depende de `.c2f-crumb` e de `data-*` no clique.
- Tipografia: `admin-arquivos.css` com `font-size` em `em` (l.12, 126, 196) e `admin-arquivos-adicionar.css` (l.95, 117, 171, 234, 326).

**admin-atualizacoes** (ADM ×2)
- Select: `admin-atualizacoes.php:236` `<select class="block rounded border …" data-choques-lote-entrega>` → `data-c2f-select="1" class="c2fc-campo-selecao"`. AMARELA (o JS de choques lê o select; validar no Lab).
- Alertas ad-hoc em PHP: `admin-atualizacoes.php:284` (amber), `:308` (emerald), `:357`, `:366` (amber) → `.c2fc-alerta-aviso/-sucesso`. VERDE.
- Candidato `.c2fc-filtros`: pills de filtro em `admin-atualizacoes.php:189,190,195` (botões `border-sky-600 bg-sky-50` ativo / `border-slate-300` inativo). AMARELA.
- Candidato `.c2fc-passos`: `components/atualizacoes-lista-tailwind/atualizacoes-lista-tailwind.html:44,73,223,248` (círculos numerados 1-2-3). AMARELA.
- Fomantic LEG: `components/atualizacoes-lista/…:1,4,9-13,65,66`, `atualizacoes-detalhe-comp/…:1,4` (servidos por `admin-atualizacoes.php:120-121, 371-372` só sem Tailwind). ÓRFÃO: `components/atualizacoes-disparar/…` e a página `pages/admin-atualizacoes-disparar/admin-atualizacoes-disparar.html:1` (`<h1 class="ui header">`; fora do JSON; rota redireciona, `admin-atualizacoes.php:700`). VERMELHA.
- Já conforme: abas `data-c2f-abas` em `atualizacoes-lista-tailwind.html:34` e `:327`.

**admin-categorias** (ADM ×4) — **fora da lista Fomantic da REQ, mas com uso ativo**
- `components/admin-categorias-categorias-filho-info/…html:1` `<div class="ui info visible message">` → `.c2fc-nota` / `.c2fc-alerta-info`. Usado em `admin-categorias.php:622`.
- `components/admin-categorias-categorias-filho-lista/…html:1` `ui unstackable table`, `:8` `ui mini button blue` → tabela/`.c2fc-botao`. Usado em `admin-categorias.php:604`.
- `components/admin-categorias-categorias-pai-info/…html:1,5` `ui table` + `ui large breadcrumb` → **candidato direto a `.c2fc-trilha`**. Usado em `admin-categorias.php:96`.
- Alerta ad-hoc: `pages/admin-categorias-adicionar-filho/…html:1` (sky) → `.c2fc-nota`.
- Zona AMARELA (marcação montada por `modelo_tag_val`/`modelo_var_troca` com marcadores `<!-- item < -->`; preservar os marcadores).

**admin-componentes / admin-layouts** (ADM ×3 cada)
- Fomantic ÓRFÃO: `components/modal-componente/modal-componente.html:1` (`ui modal`), `:5,8,11,18,23` (`ui button`); idem `components/modal-layout/modal-layout.html`. Sem referência em PHP/JS/HTML. VERMELHA (DEC-136: retirada só com confirmação humana).
- Telas Tailwind limpas nos critérios auditados.

**admin-comunicacao** (ADM ×1)
- Selects com `c2fc-campo-selecao` sem `data-c2f-select`: `pages/admin-comunicacao/admin-comunicacao.html:82` (`#com-filtro-status`), `:93` (`#com-filtro-canal`), `:142` (`#com-cfg-modo`). O JS lê por `getElementById` e `.value` (`admin-comunicacao.js:47,56`) → adicionar `data-c2f-select="1"`. VERDE (os setters de `value` já são interceptados).
- Diálogos: `admin-comunicacao.js:283` e `:294` `if (!window.confirm(...)) return;` → `c2fControles.dialogo.confirmar(...).then(...)` com reserva. VERDE.
- Abas ad-hoc: `admin-comunicacao.html:68` (`role=tablist`, `data-aba`) → `data-c2f-abas`. AMARELA (JS próprio de troca).
- Modal ad-hoc: `admin-comunicacao.html:195` (`#com-modal`, `fixed inset-0 … role=dialog`) → `<dialog>`. AMARELA.
- Alerta ad-hoc: `admin-comunicacao.html:44` (rose + `#tabela_aviso_classe#`) → `.c2fc-alerta-erro`. VERDE.
- Candidato `.c2fc-filtros`: filtros de status/canal (l.82-93).

**admin-cron** (ADM ×1)
- Modal ad-hoc: `pages/admin-cron/admin-cron.html:114` (`#cron-modal`) → `<dialog>`. AMARELA.
- **Candidato a drawer:** `admin-cron.html:202` (`#cron-logs`, `fixed inset-0 justify-end`, painel `max-w-lg h-full`) → `<dialog data-c2f-drawer="right">`. AMARELA.
- Alerta ad-hoc: `admin-cron.html:124` (amber, `hidden`) → `.c2fc-alerta-aviso`. VERDE.
- Reserva legítima: `admin-cron.js:409` `Promise.resolve(window.confirm(...))`, coberta por `req300-controles.test.js:107`.

**admin-environment** (ADM ×1)
- Abas: `pages/admin-environment/admin-environment.html:9` (`.c2fc-abas-lista` + `data-tab`, ligadas em `admin-environment.js:52-67` `selecionarAba`) → `data-c2f-abas` + `data-c2f-aba`. AMARELA.
- Reserva legítima: `admin-environment.js:1014`.

**admin-ia / admin-modos-ia / admin-prompts-ia** — sem desvio nos critérios 1-6. Tipografia: `admin-ia-*.html:2-3` `<h1 class="… text-2xl font-bold">`, contra `text-xl font-semibold` na maioria dos módulos → alinhar a `.c2fc-titulo-pagina`. VERDE. Candidato a **subnav** comum às três (IA, Modos, Prompts).

**admin-paginas** (ADM ×4)
- Select LEG: `components/lista-pagina-ou-sistema/lista-pagina-ou-sistema.html:29` (`ui search clearable dropdown`) + `:1` `ui form`. VERMELHA (reserva).
- No gêmeo ativo `components/lista-pagina-ou-sistema-tailwind/…html:6,10,14` `<label class="ui radio checkbox …">` e `:22` select com `ui search clearable dropdown` **e** `data-c2f-select="1"` (duplo: ponte + atributo). Remover as classes `ui … dropdown`/`ui radio checkbox` → AMARELA (o `admin-paginas.js:20,80,165,182,194,226` chama `.dropdown(` e `:215` `.checkbox(`). Esses `data-c2f-dica` têm texto em português fixo no HTML (`"Clique para mostrar tipo Página"`).
- Fomantic LEG compartilhado: `components/layout-profile-mapping/…:9`, `layout-profile-row/…:12` (servidos por `gestor/bibliotecas/paginas-layouts-perfis.php:83`; **mesmos ids existem em publisher-pages**). VERMELHA.
- `admin-paginas.php` `ui label` (1 ocorrência). Alerta ad-hoc: `pages/admin-paginas-editar/…html:4` (sky) → `.c2fc-nota`. VERDE.

**admin-plugins** (ADM ×5)
- Abas: `pages/admin-plugins-adicionar/…html:11`, `pages/admin-plugins-editar/…html:13` (`.c2fc-abas-lista` + `data-plugin-source-tab`, JS próprio em `admin-plugins.js:6-7`) → `data-c2f-abas`. AMARELA (2 abas: o seletor compacto não entra; ganho só de padronização).
- Alertas ad-hoc em PHP: `admin-plugins.php:1483,1493,1500,1522,1537,1544,1563,1569,1581,1588` (emerald/rose/amber) → `.c2fc-alerta-*`. VERDE.
- `pages/admin-plugins-teste/…html:45` (sky) → `.c2fc-nota`. VERDE.
- Fomantic LEG: `components/plugins-exec/…:1,4,28,32,38,44,52,65,66` (servido por `admin-plugins.php:452-453` só sem Tailwind). VERMELHA.

**admin-templates** (ADM ×4)
- `admin-templates.js:6` `.dropdown(` (ponte). VERDE se o select for marcado com `data-c2f-select`.
- Alerta ad-hoc: `pages/admin-templates-editar/…html:34` (sky) → `.c2fc-nota`. VERDE.

### Core-B

**forms** (ADM ×6; templates PUB ×5)
- Selects administrativos: `pages/forms-adicionar/…html:7`, `forms-clonar/…html:7`, `forms-editar/…html:7` (`<select class="c2fc-campo-selecao forms-field-type dropdown">` dentro de `<template id="field-row-template">`; hidratado hoje pela ponte em `forms.js:65,182,218,243`). Adicionar `data-c2f-select="1"` (o `observarSelects` cobre as linhas clonadas). AMARELA.
- Selects públicos: `templates/forms-contato-basico/…html:13`, `forms-newsletter-newsletter:17`, `forms-pesquisa-satisfacao:17`, `forms-registro-usuario:17`, `forms-suporte-tecnico:17` → **VERMELHA** (widget do site público). `forms-contato-basico.html:30` também tem `ui button`.
- Abas (`data-tab` + `forms.js:2,33,44,51,60` `.tab(`): `forms-adicionar.html:30` (`menuForms`) e `:151` (`menuConteudoForm`), `forms-clonar.html:30,73`, `forms-editar.html:30,104`, `forms-view.html:42`. A troca de aba recarrega preview/CodeMirror → AMARELA.
- Fomantic: `tabular menu` nas mesmas linhas + `ui dimmer` (1 por página de edição). LEG: `components/forms-info-definition/…` (47 `ui label`; gêmeo `-tailwind` existe). VERMELHA no LEG.

**forms-search** — espelho de forms: selects `pages/forms-search-{adicionar,clonar,editar}/…html:7`; templates públicos (`forms-search-*`, l.19) VERMELHA; abas `forms-search-adicionar.html:29,85`, `forms-search-clonar.html:29,56`, `forms-search-editar.html:29,78`, `forms-search-view.html:42`; JS `forms-search.js:2,23,34,41,50` `.tab(`, `:55,161,183,206` `.dropdown(`. AMARELA. `forms-search.widget.js` tem 2 `font-size` inline (widget público, VERMELHA).

**forms-submissions** — conforme (`data-c2f-abas` em `pages/forms-submissions-view/…html:3`). `font-family: Arial` em `components/prepared-response-email/…html:10` = e-mail (legítimo).

**galleries** (ADM ×4; templates PUB ×5)
- Selects JS: `galleries.js:621` e `:631` (`buildSelect`/`buildDataSelect`, `$('<select class="c2fc-campo-selecao">')`) → `.attr('data-c2f-select','1')`. VERDE (o observer monta).
- Abas: `pages/galleries-adicionar/…html:139`, `galleries-clonar:138`, `galleries-editar:139` (`menuConteudoGaleria`; `galleries.js:188,204` `.tab(`). AMARELA.
- Modal Fomantic ativo: `galleries.js:569` `<div class="hidden ui small modal gallery-item-settings-modal">` + `:590-597` `.modal({...}).modal('show')`; `:391-396,415` `.dimmer`/`.modal` do iframe de arquivos → `<dialog>`. AMARELA.
- CSS injetado com tamanhos avulsos e azul Fomantic `#2185d0`: `galleries.js:74,87,92,94,96,103,106,130,131` → classes `c2fc-*`/tokens. AMARELA.
- **BL-069:** no Core, `templates/galleries-carousel/galleries-carousel.html:8` (`figure.gallery-slide` sem `relative`) só tem `figcaption` estática (l.14), sem `sr-only`. O estouro comprovado veio do template do projeto transformamp. Slider (l.8) e grid (l.6) já têm `relative`/`overflow-hidden`. Correção preventiva (`relative` no carousel, pt-br/en) = VERDE, mas é template público e exige recompilar o precompiled.

**menus** (ADM ×4; templates PUB ×6)
- Selects JS: `menus.js:672` (`#condition_type`, `c2fc-campo-selecao dropdown`) e `:1383` (`addSelectField`, `c2fc-campo-selecao fluid dropdown` + `style="display:block;"`). O `display:block` inline mais a ponte é exatamente o cenário de vazamento. AMARELA.
- Abas: `pages/menus-adicionar/…html:187`, `menus-clonar:170`, `menus-editar:187` (`menus.js:72,88` `.tab(`). AMARELA.
- jQuery: `menus.js:123,433` `.dropdown(`, `:166` `.checkbox(`, `:698` `.popup(`.
- Tipografia: `menus.js:49,51` (CSS injetado), `:1375,1382` `<label style="font-size:12px;">` → `.c2fc-campo-rotulo`. VERDE.

**pages-index** (ADM ×4, PUB ×1; templates PUB ×6)
- Selects públicos: `pages_index/padrao/padrao.html:13` e `templates/pages-index-{agenda,grid,grid-imagem,lista,lista-imagem,timeline}/…html:10` (`.pages-index-sort`) → **VERMELHA**.
- Abas: `pages/pages-index-adicionar/…html:149`, `-clonar:135`, `-editar:149` (`menuConteudoDestaque`; `pages-index.js:40,57`). AMARELA.
- `pages-index.js:120,121,132` `.dropdown('set selected')` (setTimeout de 50 ms da req-011; sem Fomantic, a ponte já sincroniza) → simplificar para `c2fControles.de(...).definir()`. AMARELA.
- `ui dimmer` ×2 por página de edição. Tipografia: `pages/pages-index-search/…html:2` `<h1 class="text-2xl font-bold text-gray-900 mb-6">` (PUB).

**publisher** (ADM ×4)
- Selects: `pages/publisher-{adicionar,clonar,editar}/…html:188` (`c2fc-campo-selecao dropdownTemplate field-type`, linha de template; `publisher.js:159,171,400,447,448,468,479,492,630` `.dropdown(`). AMARELA.

**publisher-highlights** (ADM ×4)
- Barras ad-hoc: `pages/publisher-highlights-adicionar/…html:141`, `-clonar:122`, `-editar:136` (`top attached tabular menu menuConteudoDestaque flex …`, sem `.c2fc-abas-lista`; `publisher-highlights.js:40,57`). AMARELA.
- `publisher-highlights.js:100,101,112` `.dropdown(`.

**publisher-index** — como pages-index: templates públicos `templates/publisher-index-*/…html:10` VERMELHA; abas `pages/publisher-index-adicionar/…html:169`, `-clonar:150`, `-editar:164`; `publisher-index.js:40,57,120,121,132`. AMARELA.

**publisher-pages** (ADM ×4)
- Selects LEG (**só pt-br**; não há `en` desse componente): `components/lista-pagina-ou-sistema-ou-publisher/…html:31,41`. VERMELHA (reserva de `interface_componente_variante`, `publisher-pages.php:2386`).
- Fomantic LEG: `components/publisher-fields/…:10,23,35,54` (`ui segment`), `layout-profile-mapping/row` (compartilhados com admin-paginas).
- JS ativo: `publisher-pages.js:547,555` `.modal(`, `:19,219,332,349,361,370,551,560,608,617` `.dropdown(`. AMARELA.
- Tipografia PREV/ED: `pages/publisher-pages-{adicionar,clonar,editar}/…css:9` `.ql-editor { font-family: Lato, …; font-size: 16px !important }` → editor de conteúdo; trocar Lato (resquício Fomantic) por `var(--c2fc-fonte-sans)` só com decisão. AMARELA.
- BL-067 relacionado: `publisher-pages.js:593` (401 → `signin/`).

**interface** — só `interface.json`, sem telas. **variables** — `variables.js:12` `.dropdown(` (ponte). VERDE.

### Core-C

**dashboard** (1 ADM Tailwind, 2 Fomantic legados, 1 iframe)
- Select: `components/dashboard-cards-tailwind/…html:237` (`#dashboard-board-model`, `c2fc-campo-selecao`; lido em `dashboard.js:1495,1529`) → `data-c2f-select`. VERDE.
- Abas ad-hoc: `dashboard-cards-tailwind.html:64` (`role=tablist`, `data-tab-target`) → `data-c2f-abas`. AMARELA.
- Modais ad-hoc: `dashboard-cards-tailwind.html:199` (`#dashboard-image-picker`), `:210` (`#dashboard-widgets-layouts-modal`), `:269` (`#dashboard-widget-config-modal`), `:412` (`#dashboard-widgets-modal`) → `<dialog>`. AMARELA (painel de widgets REQ-250).
- Alertas ad-hoc: `dashboard-cards-tailwind.html:4` (aviso de atualização, dispensável) → `.c2fc-alerta-info` + `data-c2f-alerta-fechar`; `:151`. VERDE/AMARELA.
- **Editor visual público (PREV/ED, roda na página do site):** `dashboard.toolbar.js:703,747,897,962,989,1625,1938,1966` `window.alert(...)`; `dashboard.demo-toolbar.js:154` `window.confirm(...)`. Sem `c2fControles` nesse contexto. Painéis `position:fixed` em `dashboard.toolbar.js:869,1226,1336,1401,1468,1636,1853` com z-index 2147483645-7 (não são modais de painel). AMARELA (reserva `window.c2fControles ? … : alert` ou carregar os controles na toolbar).
- `dashboard.js:453` `.transition(`, `:457` `.toast(` (ponte).
- Fomantic LEG/teste: `components/dashboard-cards/…:1,3,11,14,27,59,65,69,85,86` (reserva, `dashboard.php:712`); `pages/dashboard-testes/…` (layout Fomantic `layout-administrativo-do-gestor`, 18 `ui segment`, 2 `dropdown`). VERMELHA.
- Fontes: `layouts/layout-administrativo-do-gestor-3d/…html:43` e `components/dashboard-3d/dashboard-3d.css:13` (`'Segoe UI'…`, tema 3D) → VERMELHA; `dashboard.js:1194` (`<style>` do iframe de preview) = PREV legítimo; `components/dashboard-site-toolbar-menu-group/…html:2` `text-[10px]` e `pages/dashboard-site-toolbar/…html:46` `text-[11px]` (iframe da toolbar) → AMARELA.

**dashboard-pages** — alerta ad-hoc `pages/dashboard-pages-editar/…html:1` (sky) → `.c2fc-nota`. VERDE. Os templates `dashboard-pages-*` (lousa) são conteúdo do usuário: fora.

**equipe** (ADM ×1)
- Abas ad-hoc: `pages/equipe/equipe.html:13` (`overflow-x-auto`, botões `emerald`) → `data-c2f-abas` (REQ-308 proíbe rolagem lateral). AMARELA.
- Alertas ad-hoc: `equipe.html:20` (amber), `:22` (sky) → `.c2fc-alerta-aviso` / `.c2fc-nota`. VERDE.
- Reserva legítima: `equipe.js:19`. Tipografia: `equipe.html:7` `<h1 … text-xl sm:text-2xl>`.

**perfil-usuario** (15 PUB, 2 ADM)
- Selects: `components/perfil-usuario-api-tokens/…html:22` (`#api-token-expiracao`) e `components/perfil-usuario-seguranca/…html:41` (`#seg-2fa-metodo`), ambos com `@[[classe-campo]]@` = utilitários `!important` (**vazamento garantido ao migrar sem a blindagem da Fase 1**); `components/perfil-usuario-2fa-campos/…html:12` (`@[[classe-publico-campo]]@`, usado no fluxo público de 2FA, `perfil-usuario.php:1300,2989`). ADM → AMARELA; PUB → VERMELHA.
- Abas ad-hoc: `pages/perfil-usuario/perfil-usuario.html:2` (`nav role=tablist`, `data-perfil-aba`) → `data-c2f-abas`; `components/perfil-usuario-login-metodos/…html:2` (seletor de método de login, PUB). AMARELA/VERMELHA.
- Alertas ad-hoc PUB (rose/sky/emerald): `pages/acessar-sistema/…html:6,37`, `cadastrar-no-sistema:6,49`, `confirmacao-de-email:7`, `esqueceu-a-senha:4,17,29`, `esqueceu-a-senha-email-enviado:7`, `exclusao-de-dados:6,17`, `oauth-authenticate:6,18,44`, `oauth-authenticate-2fa:6`, `redefinir-senha:5,23`, `redefinir-senha-confirmacao:7`, `signin-2fa:6`. Telas de login com layout público próprio → AMARELA (exige confirmar se `controles.css` é carregado no `layout-pagina-sem-permissao-tailwind`).
- ADM: `pages/Area-restrita/…html:8,18`, `pages/perfil-usuario/…html:97`, `components/perfil-usuario-seguranca/…html:29`, `perfil-usuario-login-metodos/…html:10` → `.c2fc-alerta-*`. VERDE.
- Fomantic ÓRFÃO/LEG: `components/{acessar-sistema,Area-restrita,cadastrar-no-sistema,esqueceu-a-senha,esqueceu-a-senha-email-enviado,redefinir-senha,redefinir-senha-confirmacao,confirmacao-de-email}/…` (citados só no bloco de metadados legado de `perfil-usuario.php:205-320`). VERMELHA.
- `perfil-usuario.js:104,149` `.checkbox(`; reserva legítima `:347`.

**usuarios** — alerta ad-hoc `pages/usuarios-editar/…html:3` (sky) → `.c2fc-nota`. VERDE.

**usuarios-perfis** — abas `pages/usuarios-perfis-adicionar/…html:15`, `-editar:15` (`profile-tabs` + `data-tab`, `usuarios-perfis.js:2` `.tab(`). AMARELA. LEG: `components/home-page-autocomplete/…:9` (`ui button`; reserva, `usuarios-perfis.php:91`). VERMELHA.

**modulos** — `modulos.js:5` `.dropdown(`. VERDE. `modulos.php:267,273` imprime `<div class="ui divider">` + SQL (parece saída de depuração) → VERMELHA (pedir decisão; não mexer em silêncio).

**modulos-grupos / modulos-operacoes** — limpos nos critérios.

**contatos** (2 PUB, `layout-pagina-padrao` do site)
- Fomantic em **página pública**: `pages/contact/contact.html:4` (`ui header`), `:17` (`ui form`), `:30` (`ui button`); `pages/contact-success/…html:2` (`ui message`), `:19` (`ui segment`), `:20` (`ui button`). VERMELHA (visual do site do cliente).
- `components/prepared-email/…html:10` `font-family: Arial` = e-mail (legítimo).

**cookie-consent** (ADM ×4; templates PUB ×2)
- Abas: `pages/cookie-consent-adicionar/…html:18`, `-clonar:26`, `-editar:18` (`.c2fc-abas-lista … tabular menu menuOpcoesWidget`) e segunda barra ad-hoc `:99`, `:102`, `:99` (`flex … tabular menu menuConteudoWidget`, preview/editor). `cookie-consent.js:187,194,201` `.tab(`, `:212` `.checkbox(`, `:213,219` `.dropdown(`. AMARELA. Rótulos fixos em pt-br no HTML pt-br (`Pré-visualização`, `Editor HTML`).
- `ui dimmer` 1 por página. Templates `cookie-consent-card{,-light}.css` = banner público (VERMELHA).

---

## 5. Arquivos por partição (para garantir que sejam disjuntas)

### Fase 1 (motor) — exclusivos do agente da fundação
`gestor/assets/interface/controles.css`, `controles.js` (e `controles.min.js` gerado), `gestor/bibliotecas/controles.php`, `gestor/assets/global/admin-topbar.js` (e `.min.js`), `gestor/bibliotecas/admin-topbar.php`, `gestor/resources/{pt-br,en}/components/admin-topbar-tailwind/admin-topbar-tailwind.html`, `gestor/resources/{pt-br,en}/components.json` (versão do componente), `gestor/resources/{pt-br,en}/variables.json` (textos `controles-*`/`topbar-*`), possivelmente `gestor/bibliotecas/modulo-distribuido-protocolo.php` (leitura) e `gestor/bibliotecas/interface.php` (versão da biblioteca, l.23). Testes novos em `tests/Unit/JS/` e `tests/Unit/PHP/`.

### Core-A
`gestor/modulos/{admin-arquivos,admin-atualizacoes,admin-categorias,admin-comunicacao,admin-cron,admin-environment,admin-ia,admin-paginas,admin-plugins,admin-templates}/` → `*.php`, `*.js`, `*.json` (versão), `resources/{pt-br,en}/pages|components/**/*.html`. `admin-componentes`, `admin-layouts`, `admin-modos-ia` e `admin-prompts-ia`: provavelmente só tipografia (ou nada).

### Core-B
`gestor/modulos/{forms,forms-search,galleries,menus,pages-index,publisher,publisher-highlights,publisher-index,publisher-pages,variables}/` (idem). `forms-submissions` e `interface`: nada a editar.

### Core-C
`gestor/modulos/{dashboard,dashboard-pages,equipe,perfil-usuario,usuarios,usuarios-perfis,modulos,cookie-consent}/` (idem). `contatos`, `modulos-grupos` e `modulos-operacoes`: nada (ou VERMELHO).

### Pontos de contato (não editar nas partições sem coordenação)
- `components/layout-profile-mapping` e `layout-profile-row` existem em **admin-paginas (A)** e **publisher-pages (B)**, servidos pela biblioteca `gestor/bibliotecas/paginas-layouts-perfis.php:83`. Só os legados têm Fomantic → não editar em nenhuma partição.
- `gestor/bibliotecas/interface.php` (listagem, formulário de edição, `interface_componente_variante`, l.4031 já emite `.c2fc-alerta`) é usado por todos os módulos → somente Fase 1 ou Orquestrador.
- `gestor/assets/global/global.js` (BL-067) → fora das partições.
- `gestor/modulos/global.php` (solto na pasta de módulos) → fora das partições.
- **Gerados (somente Orquestrador, na Fase 3):** `gestor/assets/asset-versions.json`, `gestor/assets/minify-manifest.json`, `*.min.js`, `cli/demo-wasm.allowlist` (tem entradas de admin-arquivos, admin-categorias, admin-componentes, admin-environment, admin-layouts, admin-paginas, contatos, cookie-consent, dashboard, dashboard-pages, forms, forms-search, forms-submissions, galleries, interface, menus, pages-index, publisher, publisher-highlights, publisher-index, publisher-pages, variables), `*.precompiled.css`, `gestor/db/data/*Data.json`, `gestor/resources/.tailwind-build-manifest.json`.
- Pares com o mesmo padrão (mesmo agente evita divergência): forms ↔ forms-search (B); pages-index ↔ publisher-index ↔ publisher-highlights (B); cookie-consent (C) segue o padrão de abas de forms (B), então convém repassar a receita da partição B para a C.

---

## 6. Dúvidas e ambiguidades para o humano

1. **Templates públicos com `<select>` (46 ocorrências):** confirmar que ficam fora (VERMELHA), já que são widgets do site do cliente sem `controles.js`. Se a intenção for padronizar o visual deles, isso é outra frente (CSS público, sem UI 3.0).
2. **Componentes Fomantic legados e órfãos** (`modal-componente`, `modal-layout`, `arquivos-lista`, `atualizacoes-disparar` + página, `dashboard-testes`, componentes Fomantic de perfil-usuario, `forms-info-definition`, `publisher-fields`, `plugins-exec`, `dashboard-cards`, `layout-profile-*`, `home-page-autocomplete`): manter intocados (DEC-136) ou abrir uma requisição de retirada com confirmação?
3. **Barras com `data-tab`:** migrar de verdade para `data-c2f-abas` (religando o JS de preview/editor em 9 módulos) ou ensinar o controle `Abas`/a ponte `$.fn.tab` a gerar o seletor compacto também para `data-tab`? A segunda opção corrige as 68 barras de uma vez, com risco menor.
4. **Diálogos do editor visual público** (`dashboard.toolbar.js`): carregar `controles.js/css` na toolbar do site ou só usar a reserva (`alert` continua quando os controles não estão na página)?
5. **Telas públicas de login (perfil-usuario, 24 alertas):** o `layout-pagina-sem-permissao-tailwind` carrega `controles.css`? Se não carregar, `.c2fc-alerta` não renderiza ali; manter Tailwind puro?
6. **Paleta Ctrl+K:** incluir páginas "adicionar" de todos os módulos autorizados ou só módulos? Incluir distribuídos com rótulo de origem? Quais "ações rápidas" entram além de Configurações/Sair/Adicionar página?
7. **`modulos.php:267,273`** imprime HTML Fomantic + SQL (aparência de depuração). Remover é retirada (DEC-136): confirmar.
8. **Nome dos tokens:** já existe `--c2fc-texto` (cor). Manter `--c2fc-texto-*` para tamanho (como na REQ) ou usar `--c2fc-fonte-tam-*`?
9. **Lato no `.ql-editor`** (publisher-pages): é o editor de conteúdo do usuário. Trocar pela fonte do painel ou manter como "preview do site"?
10. **BL-067 e BL-069:** confirmar que ficam só avaliados (backlog sem promoção). Para BL-069 no Core, a correção preventiva (`relative` no `galleries-carousel`) é trivial: incluir na Core-B?
11. **Nomes de variantes de alerta inconsistentes:** `.c2fc-nota-alerta` vs `.c2fc-alerta-aviso` vs toast `.c2fc-aviso-alerta`. Unificar (com aliases) na Fase 1?

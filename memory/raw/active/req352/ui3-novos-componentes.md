# REQ-352 / BATCH-362 — UI 3.0: uso dos componentes novos e ajustes do motor

Material de trabalho (não normativo) da Fase 1. Fontes: `gestor/assets/interface/controles.{css,js}`,
`gestor/bibliotecas/controles.php`, `gestor/bibliotecas/admin-topbar.php`, `gestor/assets/global/admin-topbar.js`.
Regra geral: todo texto vindo de dado é escapado (PHP `controles_esc`, JS `textContent`); todo `href` dos ajudantes
passa por `controles_url_segura()` (só relativo e http/https).

## Tipografia (2.1)

- Tokens em `:root`: `--c2fc-fonte-sans|mono`, `--c2fc-texto-xs|sm|base|md|lg|xl|2xl` (12/13/14/15/18/22/26 px),
  `--c2fc-linha-*`. `--c2fc-texto` (sem sufixo) continua sendo COR dos botões de ação.
- Classes: `c2fc-titulo-pagina` (tamanho ajustável por `--c2fc-titulo-pagina-tamanho`), `c2fc-titulo-secao`,
  `c2fc-subtitulo`, `c2fc-rotulo-campo`, `c2fc-texto-ajuda`, `c2fc-mono`.
- Base de botão/entrada/busca/`.c2f-painel-pagina` em `@layer base`: utilitário Tailwind (`text-xs`, `font-mono`) vence.

## Select (`<select data-c2f-select>`)

Estado espelhado do nativo (disabled, required, aria-invalid, aria-readonly, rótulo) por MutationObserver; opções
trocadas por script redesenham o gatilho; teclado: setas, PageUp/PageDown, Home/End, digitação (sem acento).
Nativo blindado com sr-only `!important` também em `@layer theme` (vence `w-full!`).

## Abas por `data-tab` (legado Fomantic)

```html
<div class="ui tabular menu" data-c2f-abas><a class="item active" data-tab="dados">Dados</a><a class="item" data-tab="seo">SEO</a></div>
<div class="ui tab active" data-tab="dados">…</div><div class="ui tab" data-tab="seo">…</div>
```
`data-c2f-abas` na barra (ou num invólucro cuja primeira `.c2fc-abas-lista`/`.tabular.menu` tenha os filhos `data-tab`),
sem `[data-c2f-aba]` dentro: só acessibilidade (role tab, aria-selected
espelhando `.active`, setas/Home/End, seletor compacto com 3+). Quem troca o painel continua sendo o código do módulo.

## Sub-navegação

```html
<nav data-c2f-subnav aria-label="Inteligência artificial">
  <a href="/admin-ia/" aria-current="page"><i data-lucide="bot" data-c2f-subnav-icone></i>IA</a>
  <a href="/admin-modos-ia/">Modos</a><a href="/admin-prompts-ia/">Prompts</a>
</nav>
```
PHP: `controles_subnav($itens, ['atual' => 'ia'])`. Sem `aria-current`, o JS marca pelo maior prefixo do caminho.
Com 3+ itens vira seletor abaixo de 640 px (opt-out `data-c2f-subnav-sem-seletor-mobile`).

## Trilha

`controles_trilha([['rotulo'=>'Painel','url'=>'/dashboard/'], ['rotulo'=>'Páginas','url'=>'/admin-paginas/'], ['rotulo'=>'Contato']])`
→ `<nav class="c2fc-trilha" aria-label><ol class="c2fc-trilha-lista"><li class="c2fc-trilha-item">…<li … aria-current="page">`.
No celular só os dois últimos níveis.

## Drawer

```html
<button data-c2f-drawer-abrir="filtros">Filtros</button>
<dialog id="filtros" data-c2f-drawer="right" data-c2f-drawer-largura="32rem" aria-labelledby="filtros-titulo">
  <header class="c2fc-drawer-cabecalho"><h2 id="filtros-titulo" class="c2fc-drawer-titulo">Filtros</h2>
    <button type="button" class="c2fc-drawer-fechar" data-c2f-drawer-fechar aria-label="Fechar">×</button></header>
  <div class="c2fc-drawer-corpo">…</div><footer class="c2fc-drawer-rodape">…</footer>
</dialog>
```
PHP: `controles_drawer(['id','titulo','corpo','rodape','lado','largura'])`. JS: `c2fControles.drawer.abrir(id, origem)` / `.fechar()`.
100% da largura abaixo de 640 px; foco volta para quem abriu.

## Paleta de comandos (topbar)

Ctrl+K / ⌘K ou o botão de busca. Itens SÓ de `state.paleta` (`admin_topbar_paleta()` no servidor: catálogo RBAC +
`modulo_distribuido_modulos_menu()` + Meu perfil/Sair). Grupos: favoritos, ações, módulos, distribuídos, conta.
Editores (`contenteditable`, `.CodeMirror`, `.ql-editor`, `[data-c2f-sem-paleta]`) ficam com o Ctrl+K deles.

## Passos e filtros

```html
<ol class="c2fc-passos" aria-label="Etapas">
  <li class="c2fc-passo" data-estado="concluido"><span class="c2fc-passo-marcador">1</span><span class="c2fc-passo-rotulo">Dados</span></li>
  <li class="c2fc-passo" data-estado="atual" aria-current="step">…</li><li class="c2fc-passo" data-estado="pendente">…</li>
</ol>
<div data-c2f-filtros="unico" aria-label="Status">
  <button data-c2f-filtro="todos" aria-pressed="true">Todos <span class="c2fc-filtro-contador">9</span></button>
  <button data-c2f-filtro="ativos">Ativos</button>
</div>
```
PHP: `controles_passos($passos, 'id-atual')`, `controles_filtros($filtros, ['ativo'=>…, 'multiplo'=>bool])` (com `url`
em cada filtro saem links com `aria-current`, sem JS). JS: `c2fControles.de(el).valor()`, evento `mudou`/`c2f:mudou`.

## Alerta em linha

`controles_alerta(['tipo'=>'info|sucesso|aviso|erro','titulo','mensagem','dispensavel'=>true])`. Botão
`[data-c2f-alerta-fechar]` esconde (`hidden`), com evento cancelável `c2f:alerta-fechado`; nada é apagado.

## Guarda

`tests/Unit/JS/req352-ui3-guarda.test.js` (Ui3ComplianceGuard): nativo do select blindado e nenhum
`alert/confirm/prompt` nativo fora da lista de permitidos (reservas do editor HTML + módulos da Fase 2).

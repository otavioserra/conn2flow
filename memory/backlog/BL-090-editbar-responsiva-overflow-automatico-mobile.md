---
id: "BL-090"
title: "Editbar / Site Toolbar Responsiva sem Scroll Horizontal (Barra Principal e Barra de Edição com Menu Overflow Automático)"
status: "PROMOTED"
date: "2026-12-16"
author: "architect"
target_repo: "conn2flow"
summary_short: "Elimina o scroll horizontal da Editbar (#c2f-site-toolbar) em telas pequenas (mobile/iPhone 16) tanto na barra principal quanto na barra do modo Editar Página, recolhendo itens excedentes automaticamente em menu dropdown estilo UI 3.0."
summary_medium: "Na visualização mobile (ex.: iPhone 16, ~393px), tanto a barra principal da Editbar quanto a barra do modo Editar Página (#c2f-toolbar-editbar) estouram horizontalmente com scroll lateral devido à quantidade de itens e botões lado a lado.\nPropõe adaptação automática por largura real (inspirada no padrão responsivo de abas da UI 3.0), recolhendo os controles excedentes em botão de menu/opções sem perder ações essenciais nem quebrar o pushHeight() do iframe."
---

# BL-090 — Editbar / Site Toolbar Responsiva sem Scroll Horizontal (Barra Principal e Modo Editar Página)

- **Status:** `PROMOTED` → [REQ-363](../human-requests/req-363.md) (`BATCH-373`).
- **Prioridade:** **P1 — UX Mobile / Polimento de Lançamento**
- **Repositório Alvo:** `conn2flow` (`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`)
- **Data:** 2026-12-16

---

## 1. Citação Literal do Engenheiro Chefe Humano

> "A primeira é o seguinte, nossa edit bar, né, que aparece nas páginas quando o administrador está logado e ele tem permissão para editar a página. Qual que está sendo o problema? Quando a tela é muito pequena, né, ela para celulares, esse tipo de coisa, a gente tem que fazer de uma maneira que ele adapta automaticamente e ele cria opções em menu, entendeu? Então, no caso da edit bar, se eu abrir a versão celular, né, eh para iPhone, por exemplo, 16, o a barra eh da edit bar, ela está com scroll eh horizontal, tá? Então, a gente vai ter que fazer uma maneira de ele adaptar e encontrar uma maneira de ele recolher, né, num menu maior, sei lá, opções, três pontinhos, aí você pode até fazer, tá? De uma maneira. E o outro problema é a mesma coisa no modo quando eu clico em editar eh eh como é que fala? Editar página, ele também está com problema de scroll horizontal, ele tem muito mais opções do que aparece na tela. Então, da mesma forma, a gente vai ter que criar uma maneira automática similar ao que a gente fez na UI 3.0 no no menu de abas. Lá no menu de abas, o que acontece? Eh, se a tela é pequena, ela vai criar uma espécie de um botão que você clica e ele abre as opções, entendeu? Olha lá no menu de abas que você vai ver como está funcionando, tá? Então, precisa corrigir isso aí, tá OK?"

---

## 2. Interpretação do Arquiteto & Diagnóstico Inicial

### Sintoma e Reprodução
- **Onde:** Editbar / Site Toolbar (`#c2f-site-toolbar`), renderizada pelo template `gestor/modulos/dashboard/resources/*/pages/dashboard-site-toolbar/dashboard-site-toolbar.html` e controlada por `gestor/modulos/dashboard/dashboard.iframe-toolbar.js` + `dashboard.toolbar.js`.
- **Reprodução:** Acessar qualquer página pública logado como administrador com permissão de edição em viewport mobile (ex.: `393px` — iPhone 16, ou `375px` — iPhone SE):
  1. **Barra principal (30px):** exibe `Dashboard` + menu de módulos (`<!-- menu -->`) + dropdown `Página` + dropdown `Usuário` em linha única (`whitespace-nowrap`), excedendo a largura da viewport e gerando scroll horizontal.
  2. **Barra de edição (`#c2f-toolbar-editbar`, 44px — ao clicar em "Editar Página"):** exibe ~15 botões lado a lado (Desktop/Tablet/Mobile, Desfazer, Refazer, Adicionar, Backups, Modelos, Opções de Exibição, Configurações, Assistente IA, Código, Salvar alterações, Sair), excedendo muito a largura mobile e exigindo scroll horizontal.

### Referência Arquitetural (UI 3.0)
- No componente de abas da UI 3.0 (`[data-c2f-abas]` em `gestor/assets/interface/controles.js` + `controles.css`), quando a tela é estreita (`< 640px`), os itens colapsam em um gatilho compacto que abre um menu popover/dropdown limpo, mantendo a acessibilidade (`aria-expanded`, fechamento ao clicar fora / `Escape`).
- Como a Editbar roda dentro do iframe `#c2f-site-toolbar`, qualquer dropdown/menu de overflow aberto precisa integrar-se com `pushHeight()` e `openDropdown` em `dashboard.iframe-toolbar.js`, para que o iframe expanda sua altura dinamicamente enquanto o menu estiver aberto e volte à altura normal ao fechar (preservando o comportamento de offset da `REQ-302` / `REQ-313`).

### Diretriz de Adaptação Automática (Sugestão do Arquiteto)
1. **Barra Principal:**
   - Medir espaço disponível (`ResizeObserver` / `resize`) e manter visíveis os elementos prioritários (ex.: marca/ícone Dashboard, dropdown Página e/ou Usuário).
   - Recolher itens excedentes (como links de módulos ou rótulos longos) num botão de overflow (`•••` / "Mais") cujo dropdown exibe as opções recolhidas com ícone + rótulo.
   - Em viewports muito estreitas (`< 640px`), compactar rótulos secundários quando útil (ex.: manter ícones nítidos + menu "Opções" / `•••`) garantindo `scrollWidth <= clientWidth` (zero scroll horizontal).
2. **Barra de Edição (`#c2f-toolbar-editbar`):**
   - Manter sempre acessíveis diretamente na barra os controles críticos (ex.: `Salvar` compacto, `Sair`, e o que couber com folga, como Desfazer/Refazer ou botão de ferramentas).
   - Recolher automaticamente todos os botões que não couberem na largura atual para dentro de um botão de menu **"Ferramentas" / "Opções" (`•••`)**, exibindo cada ferramenta com ícone + nome completo em lista vertical clicável (e destacando estados ativos, como Desktop/Tablet/Mobile).
   - Garantir que os cliques nos itens dentro do menu overflow disparem exatamente os mesmos handlers / `postMessage` (`c2f-toolbar:edit-*`) com coordenadas válidas para posicionamento dos painéis flutuantes no host.
3. **Paridade & Qualidade:**
   - Paridade PT-BR e EN (`dashboard-site-toolbar.html` e variáveis).
   - Zero scroll horizontal em `375px`, `393px` (iPhone 16), `768px` e `1280px` em ambos os modos (barra principal e modo edição).
   - Cobertura de testes Vitest para cálculo de overflow / recolhimento e validação visual no Chromium em 390px/393px e 1280px.

---
id: "REPORT-REQ-352"
title: "Relatório executivo — Auditoria UI 3.0 do Core, escala tipográfica e nova navegação (REQ-352 / BATCH-362)"
status: "implemented-pending-review"
date: "2026-12-13"
author: "executor"
target_repo: "conn2flow"
summary_short: "Auditoria dos 37 módulos e do motor UI 3.0, correção do vazamento do select nativo, tokens tipográficos, cinco componentes de navegação, remediação em três partições e guarda permanente; Vitest 926/926, Chromium 48 medições sem erro."
summary_medium: "Fase 0 inventariou 87 selects crus, 68 barras de abas sem data-c2f-abas, 11 diálogos nativos e Fomantic ativo em 10 módulos. As Fases 1 e 2 blindaram o select, criaram tokens e componentes e conformaram os módulos; o guarda Ui3ComplianceGuard impede regressão. Lab Central e Distribuído atualizados, sem release, push ou produção."
---

# Relatório executivo — REQ-352 / BATCH-362

Auditoria global de conformidade UI 3.0 do Core, correção dos bugs do motor, escala tipográfica e nova
navegação. Par de fundação da `conn2flow-site:REQ-242`. Recibo do lote em
[BATCH-362](../implementation/BATCH-362.md); requisição em [req-352](../human-requests/req-352.md).

## 1. Resumo

- **Situação:** `implemented-pending-review`. Branch `feat/req-352-ui3-conformidade-e-navegacao`, 12 commits
  sobre a `main` (`a809ab3b`), **sem push**. Compartilha a branch e os commits com a REQ-353
  ([relatório de segurança](SECURITY-AUDIT-CORE-REQ353.md)).
- **Resultado:** o vazamento da caixa nativa do `<select>` foi blindado no motor; o Core ganhou tokens
  tipográficos e cinco componentes de navegação; 37 módulos foram conformados nas áreas autorizadas; um guarda
  de teste (`Ui3ComplianceGuard`) mantém a conformidade permanente.
- **Validação:** Vitest 926/926 (91 arquivos). PHPUnit completo com 29 falhas conhecidas da linha de base mais 2
  novas, ambas corrigidas (ver seção 6). Chromium 1280/390 nos dois Labs: 48 medições sem erro de console.
- **Fora de escopo e mantido:** release, tag, push, beta, `dev.snapphoton.com` e produção.

## 2. Escopo e método

- **Fase 0 (somente leitura):** auditoria do motor (`controles.css`, `controles.js`, `controles.php`,
  `admin-topbar`) e dos módulos em três partições disjuntas (Core-A administração e sistema; Core-B conteúdo,
  formulários e navegação; Core-C usuários, acesso, dashboard e módulos). Relatórios em
  `memory/raw/active/req352/ui3-audit-core.md` e `ui3-novos-componentes.md`. Nenhum módulo do Core tem `es`
  (só `pt-br` e `en`).
- **Fase 1 (fundação):** motor UI 3.0, antes de qualquer remediação de módulo.
- **Fase 2 (remediação):** uma partição por vez, em arquivos disjuntos. Derivados compartilhados
  (`asset-versions.json`, `minify-manifest.json`, `cli/demo-wasm.allowlist`) só na consolidação.
- **Fase 3 (validação):** conduzida pelo Orquestrador (suítes, pipeline nos Labs, Chromium).

## 3. Achados da Fase 0 (placar)

| Tipo de desvio | Ocorrências | Observação |
| --- | ---: | --- |
| `<select>` crus (total) | 87 (47 distintos) | 46 são templates públicos (VERMELHA); 41 em telas administrativas, 30 com `c2fc-campo-selecao` e 11 sem classe |
| `.c2fc-abas-lista` sem `data-c2f-abas` | 68 (34 distintas) | Ligadas por `data-tab` e `$.fn.tab` da ponte |
| Barras de abas ad-hoc (sem `.c2fc-abas-lista`) | 22 (11) | Não contadas na REQ |
| `alert()`/`confirm()`/`prompt()` reais | 11 | 9 no editor visual público (`dashboard.toolbar.js`, `dashboard.demo-toolbar.js`), 2 em `admin-comunicacao.js` |
| Marcação Fomantic ativa em tela Tailwind | 10 módulos | 21 módulos com ocorrências; o restante é legado, órfão ou página pública |
| `font:` shorthand inválido em `controles.css` | 5 | `inherit` combinado com outros valores faz o navegador descartar a declaração |

Pontos de maior peso:

1. **Causa do select vazando:** `.c2fc-select select.c2fc-nativo` não zerava `padding`, `border`, `margin`,
   `appearance` nem `overflow`. A caixa aparecia por utilitários Tailwind v4 com `!` (por exemplo
   `classe-campo` de `perfil-usuario.json`), por `.ui.form select` do Fomantic em telas híbridas e por regras de
   módulo de maior especificidade.
2. **Barras `data-tab` não eram troca mecânica:** exigiam religar o JS de preview e editor (forms, forms-search,
   galleries, menus, pages-index, publisher-index, publisher-highlights, cookie-consent, usuarios-perfis).
3. **Paleta Ctrl+K sem fonte única:** `admin_topbar_catalogo()` (`gestor/bibliotecas/admin-topbar.php:8`) não
   incluía módulos distribuídos da REQ-315, que só entravam no menu lateral.
4. **Nome de token:** `--c2fc-texto` já era COR dos botões de ação; os tokens de tamanho receberam sufixo.

## 4. O que foi entregue

### Fase 1 — motor (`bdedbfdc`)

- Select nativo com `sr-only` estrito e sincronização por observer.
- Abas aceitam `data-tab` (ponte), com seletor compacto no mobile (REQ-308).
- Alerta dispensável, diálogo aninhado sem fundo duplo, dica ajustada às bordas.
- Tokens `--c2fc-fonte-sans|mono` e `--c2fc-texto-xs|sm|base|md|lg|xl|2xl` (12/13/14/15/18/22/26 px), classes
  `c2fc-titulo-pagina`, `c2fc-titulo-secao`, `c2fc-subtitulo`, `c2fc-rotulo-campo`, `c2fc-texto-ajuda`,
  `c2fc-mono`.
- Novos componentes: subnav, trilha (breadcrumb), drawer, paleta Ctrl+K filtrada pelo RBAC no servidor (com
  módulos distribuídos) e passos/filtros.

### Fase 2 — remediação por partição

| Partição | Commit | Conteúdo |
| --- | --- | --- |
| A (admin-*) | `c076b31b` | `admin-comunicacao` com `<dialog>`, diálogos do motor no lugar dos nativos, alertas `c2fc-alerta`, selects com `data-c2f-select`, abas com `data-c2f-abas`; abas de `admin-environment` e `admin-plugins` com seletor compacto; `admin-ia` na escala tipográfica |
| B (conteúdo) | `6a1932d8` | 58 barras de abas em `forms`, `forms-search`, `galleries`, `menus`, `pages-index`, `publisher-index`, `publisher-highlights`; 12 selects; tokens de fonte em galleries e menus (mesmo valor) |
| C (usuários e dashboard) | `4756a561` | `avisar()`/`confirmReset()` usam o diálogo do motor quando a página o carrega, com reserva nativa na página pública; abas de perfil, equipe, perfis e cookies; selects do perfil |

### Consolidação (`2c776079`, `24530f46`)

- `Ui3ComplianceGuard` ampliado: regras permanentes de `data-c2f-select` e `data-c2f-abas` em todo
  `gestor/modulos`, com `EXCECOES_SELECT` de 11 itens (teto 11) e `EXCECOES_ABAS` com 0.
- `[data-admin-main] .c2fc-titulo-pagina` passou de 24 para 22 px.
- Ctrl+K com foco no iframe distribuído abre a paleta do pai por `postMessage`
  `{type:'c2f:distributed:palette'}`, validado por `event.source` e origem.
- Ícones `bot`, `log-out` e `user-round` entraram no mapa de `interface_botao_tailwind_icone()`.

## 5. Zonas e pendências de decisão humana

Nada abaixo foi alterado (DEC-136: manter por padrão):

- **Templates públicos com `<select>` (46):** widgets do site do cliente, sem `controles.js`; migrar mudaria o
  visual do site. Frente separada, se desejada.
- **Componentes Fomantic legados e órfãos** (`modal-componente`, `modal-layout`, `arquivos-lista`,
  `atualizacoes-disparar`, `dashboard-testes`, entre outros): sem retirada sem confirmação do operador.
- **`admin-categorias`:** componentes não registrados no JSON nem no banco (também citado no relatório de
  segurança); `modulos.php:267,273` imprime HTML Fomantic e SQL de aparência de depuração.
- **Editor visual público:** os diálogos nativos de `dashboard.toolbar.js` seguem com reserva nativa onde
  `c2fControles` não é carregado.
- **Lato do `.ql-editor`** em `publisher-pages` e **BL-067 / BL-069:** sem decisão.
- **Conferência pendente (não é falha):** o seletor `[data-admin-main] .c2fc-titulo-pagina` não casou nas
  páginas medidas no Chromium (métrica `tituloPagina` vazia). A regra de 22 px existe no CSS e tem teste Vitest;
  falta conferir em uma página que use a classe dentro de `[data-admin-main]`.

## 6. Testes e evidências

| Item | Antes | Depois |
| --- | --- | --- |
| Vitest | 798/798 | **926/926 (91 arquivos)** |
| PHPUnit completo | 2.410 testes, 29 falhas conhecidas | 2.507 testes, 31 falhas = 29 conhecidas + 2 novas |
| Falhas conhecidas | CssRegeneracao 1, DashboardLousaModelos 6, DashboardLousas 5, DashboardPages 6, DashboardWidgetsPermissoes 9, Manutencao 1, TailwindRecursos 1 | inalteradas |

- As 2 falhas novas (`IconesLucideReq240Test` e `ProjectUpdateDistTest`) vieram dos ícones do motor fora do mapa
  Lucide e da fixture de deploy sem o contrato do `C-AUTH-003`. Corrigidas em `24530f46` e reconfirmadas na
  rodada dirigida (97 testes, 1 falha: `TailwindRecursos`, da linha de base).
- **Limite honesto:** a suíte PHPUnit completa **não foi repetida** depois de `24530f46`.
- `assets:minify`: 10 gerados, 0 falhas.
- Pipeline: `manager:update-all --target=conn2flow-site-local --transport=ssh` saída 0 (variáveis +42, Hooks 147,
  CSS 1 regenerado, dist 67 atualizados, 0 falhas); republicação `--skip-css` saída 0;
  `--target=conn2flow-site-distribuido-lab` saída 0 (dist 67, 0 falhas).
- **Chromium 1280/390** em https://conn2flow.local/ e https://distribuido-conn2flow.local/: 48 medições (17 rotas
  Central e 5 do Distribuído, por 2 viewports, mais Ctrl+K). Todas 200, sem redirecionamento ao login, 0 erros de
  console, `overflowX` 0, paleta Ctrl+K abriu nos dois Labs. Seletor compacto de abas visível em 390 px com 3 ou
  mais abas; `perfil-usuario` tem barra com menos de 3 abas (sem compacto, esperado). Evidência:
  `memory/raw/active/req352/chromium/resultado.json` e PNGs; script `memory/validation/req352-req242-lab.cjs`.

## 7. Riscos

- **Derivados:** 81 arquivos de derivados do pipeline entraram em `ba347d1c` (min.js, precompiled, Data.json,
  checksums, allowlist do demo). Revisão deve separar mudança real de ruído de EOL com
  `git diff --ignore-cr-at-eol`.
- **Abas por `data-tab`:** a ponte preserva o comportamento, mas o JS de preview e editor de nove módulos
  depende da troca de aba; a regressão visual só aparece com uso manual.
- **Resíduo de teste:** a suíte PHPUnit vaza arquivos para `gestor/` (`gestor/bibliotecas/y.php`,
  `gestor/controladores/x.php`, `gestor/gestor.zip`, `gestor/installation/`). Foram movidos para fora antes do
  pipeline; risco de entrarem no ZIP ou nos mirrors se o pipeline rodar antes da limpeza.
- **Árvore compartilhada:** o trabalho ocorreu em worktree por concorrência comprovada (req-351 e `CURRENT.md`
  modificados por outro agente na árvore principal).

## 8. Recomendações

1. Revisão pelo Macro-Arquiteto e homologação humana antes de integrar na `main`.
2. Repetir a suíte PHPUnit completa após `24530f46`, preferencialmente no clone Linux LF do `ssh lab`.
3. Decidir os itens da seção 5 em requisições próprias; nenhum deles bloqueia esta.
4. Corrigir a suíte para não escrever em `gestor/`.
5. Ao homologar, remover a worktree desfazendo antes as junctions de `vendor` e `node_modules`.

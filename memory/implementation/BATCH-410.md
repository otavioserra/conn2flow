---
id: "BATCH-410"
req: "REQ-400"
title: "Tema Escuro do painel"
status: "homologated-pending-human-check"
date: "2026-12-22"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-396-400-temas-onda-4"
base: "579fa52e3"
commit: "424fe0f9a"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Tema global dark (Escuro/Dark) com superfícies em camadas, só na tela. Texto sobre a cor de ação por reserva interna. Desligado, Original, Clássico e Claro iguais à base."
---

# BATCH-410: REQ-400

Raiz: worktree `conn2flow-req373`. Provas em fixture e em MySQL 8 descartável. Sem Lab, pipeline, `resources:sync` ou minificação. A matriz consolidada dos quatro temas (item 3 da requisição) é do executor dos E2E.

## Mudança

- `gestor/resources/themes/dark/dark.css` e as duas listas `themes.json` (Dark na base, Escuro em pt-br). Fundo, cartão, faixa e hover em quatro tons; `color-scheme: dark` só sob o tema; sem filtro; tudo dentro de `@media screen`, menos três tons de `@media print`.
- Texto sobre a cor de ação: a ação do Escuro é clara, e o branco não teria contraste. Quatro regras de `controles.css` e cinco pontos em `global.js`, `html-editor.js` e `html-editor-visual-controls.js` leem `var(--c2fc-acao-sobre, #fff)`. Só o Escuro define o valor. Não está em `:root` nem no guia. O editor o repassa ao iframe e o retira na volta.
- `html-editor.js`: o ícone de excluir em hover usava a superfície do tema sobre vermelho, 2,77 no Escuro; passou a branco, que é a mesma cor nos outros temas do Core.
- Status, paleta `.c2fc-cor-*`, Quill, JSON do envio, pastas e avisos: regras na folha do tema, sem tocar no Original.
- Componente `interface-formulario-edicao-tailwind` (1.11, dois idiomas): título, botões e metadados aderem ao tema. Sem isso, o topo das telas de edição ficava ilegível no Escuro, e os botões iam a 4,02 no Clássico e no Claro.
- Conteúdo do autor (`data-c2f-area-tema="nao"`, miniaturas e objetos da lousa): recebe de volta as cores do Tailwind, `color-scheme: light` e foco escuro. Na área `nao`, fundo branco, texto escuro e controles c2fc claros quando o autor não define os seus.
- Miniatura no perfil (1.25) e guia `ui-themes.md`, nos dois idiomas.

## Decisões de aparência

| Caso | Resultado |
| --- | --- |
| Tela sem adesão | Clara, sobre fundo claro, com menu e topo escuros. Os controles c2fc dentro dela também ficam claros |
| Moldura do PDF | Barra um tom acima do cartão, texto claro, sem tocar em `pdf-viewer.js`. Documento e caixa de erro não mudam; o link da caixa fica no azul de sempre |
| Logo do projeto | Não é recolorido; ganha fundo claro. O logo do Core já tem o seu |
| Dica, aviso temporário e avatar | Um tom acima da superfície vizinha, para não sumirem no fundo |
| Card da lousa sem fundo próprio | Miolo branco, para o texto do autor continuar legível. Fundo escolhido pelo usuário é mantido |
| Paleta Ctrl+K | Campo com contorno, sem mudar medidas |
| Impressão | Sai clara, sem as regras de tela do Escuro; só ação, texto de exemplo e borda de campo têm tom próprio |

## Contraste

Folha, menores valores: texto 5,40; título de grupo no item ativo 5,37; ação 6,08; texto sobre a ação 7,76; campo 4,10; foco 7,81. Campo em foco contra repouso 2,22 e halo 2,08, o mesmo piso de 2:1 exigido do Claro.

Navegador, 38 telas e 6 abas da galeria, pt-br e en, 1440 e 393 px, em repouso, hover, foco e erro (estados forçados pelo DevTools): cerca de 2.400 textos e 785 controles por combinação, nenhum sem medida. Duas reprovações por combinação, artefatos da fixture já vistos no Clássico e no Claro: seletor de arquivo do perfil e textarea que o CodeMirror esconde. Equipe e variáveis de módulo: 0 em 8 combinações.

Estados criados por JS (menus, paleta, diálogos, modais, avisos, carregando, select, dica, listas vazia, com erro e sem resultado, manutenção, logo, Quill, paleta de cores em hover), 2 idiomas e 2 larguras: 0 reprovações do tema. Resta `bg-sky-600` com branco na tela sem adesão, 4,02, igual ao Original.

## Custo

| | Bytes | gzip |
| --- | --- | --- |
| Original | 61 | 81 |
| Clássico | 2.651 | 885 |
| Claro | 2.134 | 750 |
| Escuro | 19.835 | 4.136 |
| Folha única com os três anteriores | 4.848 | 1.259 |
| Folha única com os quatro | 24.684 | 4.866 |

A folha única acompanha toda página do painel com o recurso ligado, seja qual for o tema em uso: o Escuro acrescenta 19,8 KB, ou 3,6 KB com gzip. Parte disso existe só para devolver as cores ao conteúdo do autor. Consultas: 3 com dois, três ou quatro temas.

## Provas

- `controles.css` da base contra o atual, com a folha do Escuro carregada e o componente de edição sem adesão no lado da base: 38 telas, 2 larguras, 35.282 elementos por tema. Clássico e Claro sem diferença. Desligado e Original: uma cada, a classe temporária de animação do indicador no dashboard. As três telas de visualização foram refeitas à parte, porque o script retirava delas uma adesão que já existia na base; nessa repetição, um elemento diferiu com o recurso desligado. A revisão concluiu: é o `span.c2fc-indicador-deslizante`, com a classe temporária `c2fc-indicador-instantaneo` que `controles.js` põe e retira no quadro seguinte; só o texto da classe difere, nenhum estilo. Aos 30 ms, base contra base 3 de 60 e atual contra base 3 de 60; aos 630 ms, 0 de 60 nas duas. É ruído de medição. A fixture não desenha os botões do componente de edição; no Original e desligado, nenhuma regra de adesão de `controles.css` se aplica a eles.
- Imagens, canvas e iframes: 194, sem filtro, opacidade ou mistura nova. Página dentro de iframe não recebe a preferência escura (Chromium 148).
- Canvas e bytes do PDF iguais em todos os temas; HTML salvo pelo editor igual byte a byte (suítes da REQ-393 e REQ-395).
- MySQL 8 descartável, já removido: `Req399PreferenciaBancoRealTest` com os quatro temas, 1 teste, 49 asserções.
- PHPUnit de temas, equipe, dicas, interface e layout: 303 testes, 5.626 asserções, 0 falhas, 1 pulado (o de banco real, rodado à parte). Inclui segunda sincronização sem mudança, página pública igual e folha do Escuro inteira.
- Vitest completo com prazo de 60 s: 1.652 aprovados, 2 pulados. Inventário: 44. Sentinela: ok.
- Playwright `req388`, `req389` e `req393` a `req400`, com o Escuro no catálogo: 305 aprovados, 6 pulados, 0 falhas.
- `req395-leitor-pdf.spec.js`: barra e link do Escuro com valores próprios; os outros temas não mudaram. `req399-amostra-temas.spec.js`: oito dívidas pagas saíram de `CONHECIDAS`.
- Comparação lado a lado dos quatro temas, 8 imagens vistas uma a uma: `memory/raw/active/req400/amostra/`.
- Scripts, medições e capturas: `memory/raw/active/req400/`.

## Sentinela de cor

Acusou 21 valores. Em cada idioma de `perfil-usuario.html`, os dez da miniatura: `#0b1120`, `#0f1727`, `#12344c`, `#151e30`, `#24314a`, `#31405b`, `#7586a1`, `#7dd3fc`, `#9aa8bd` (novos) e `#38bdf8` (de 1 para 2). Em `controles.css`, quatro `#fff` que passaram de cor direta a reserva. Base renovada só com eles.

Na revisão entraram mais dois em `controles.css`, `#fff` e `#1e293b`, do conteúdo do autor no Escuro.

## Revisão independente: achados e correções

| Achado | Correção |
| --- | --- |
| Texto do autor ilegível em `nao` no Escuro (1,23 e 1,61) | Fundo branco e texto `#1e293b` em `@layer base` de `controles.css`, só no Escuro, na tela e na área mais externa. Classe ou CSS do autor vence, inclusive na própria raiz. Os controles c2fc dentro da área passaram a ler os tokens claros: sem isso, um rótulo deles ficaria em 1,48. QR, área de dentro e raiz com fundo escuro conferidos por teste e por imagem |
| Três mutações sobreviviam | `tests/E2E/req400-escuro.spec.js`: vermelho 50 e 100 na tela e no autor, e `bg-white!`. Nove mutações rodadas, as três e as correções desta seção: todas reprovam |
| Impressão pior que no Original | `@media print` com três tons. Nenhum texto ou contorno abaixo do piso que o Original não tenha: 38 telas no Escuro, e três telas em todos os temas no teste. Conferido também no PDF gerado pelo Chromium |
| Diálogo "Excluir conta" sem fundo | `bg-[var(--c2fc-superficie,var(--color-white))]`, classe que `controles.css` já compila; a ponte não muda. O diálogo da biblioteca de fotos tinha o mesmo defeito e recebeu o mesmo. Desligado e Original: branco, como antes |
| `conhecida()` ignorava a família | A família entrou na chave. O avatar da topbar vale para todas; o balão de dica, para cinco |
| Prazo do zoom | Desiste só depois de 60 s sem avanço, em vez de 75 s no total |
| `interface_ajax_finalizar()` sem `modulo-id` | `?? ''`, com teste que reprova sem ele. Defeito anterior a este lote: com `display_errors` ligado, o aviso sujava o JSON da topbar, e a tela desfazia uma preferência já gravada |

Só registro: tela de projeto sem adesão muda o tom de `bg-red-600` e do selo ativo, ainda legíveis. Um `jQuery is not defined` isolado em `forms/editar` não se repetiu.

O teste `req389-area-tema.test.js` exige que as regras de adesão só troquem variáveis; a do autor é a única exceção, declarada pelo seletor e pelo corpo exatos.

## Limites

- Telas sem adesão e páginas em iframe sem tema ficam claras.
- Um tema escuro de projeto não herda as cores de status do Escuro nem a barra do PDF.
- Impressão: usa as cores padrão de tema ativo, que diferem do Original em detalhes do menu, como o campo de busca branco e o botão verde mais escuro.
- O foco do menu lateral usa `--c2fc-foco`, o mesmo do conteúdo. Tema de projeto com conteúdo claro e lateral escura pode ficar com o anel ilegível: no tema fictício mediu 1,32:1. Os quatro temas do Core passam. Decisão do Master: criar um papel de foco para a lateral ou exigir isso no guia.
- Item de paleta colorida dentro de tela sem adesão continua no tom escuro, legível.

## Não provado

- Painel no Lab, MariaDB e impressora real.
- Preenchimento automático e barra de rolagem: ficam a cargo do `color-scheme`; não medidos.
- Dashboard 3D e conteúdo de iframe de terceiros.
- Homologação humana.

## Pendências

- Pipeline: `ThemesData.json`, `ThemesLanguagesData.json`, `PaginasData.json`, `ComponentesData.json`, os `precompiled.css` do perfil e do componente de edição e os minificados de `global`, `html-editor` e `html-editor-visual-controls`.
- Recomendação ao Master: tornar `--c2fc-acao-sobre` público. Sem isso, tema de projeto com ação clara não tem como trocar o texto branco dos botões.

## Reversão

Reverter o commit e sincronizar. Quem tiver escolhido o Escuro volta ao Original sem alteração na preferência guardada.

## Fechamento (2026-12-22)

Commits `424fe0f9a` (tema), `65fae2ad8` (amostra E2E das REQ-399 e 400) e `b43871bef` (fundo branco de iframes no Escuro), integrados na `main` em 2026-12-22.

**Revisão independente:** reprovada na 1ª (texto do autor a 1,23:1 no Escuro) e aprovada na releitura: 305 E2E passam e 6 pulados; Vitest 1.652 passam e 2 pulados; PHPUnit de temas 169, 0 falhas, 1 pulado; 12 de 12 mutações detectadas; Escuro com 19.835 B (gzip 4.136).

### Pipeline no Lab (`v3.1-conn2flow.local`)

- 1ª rodada: código 0 em 23 s. 2ª rodada: código 0 em 12 s, sem mudança de tabela.
- `themes` de 6 para 7 (`dark`); `themes_languages` de 5 para 6 (pt-br, Escuro).
- Demais temas, layouts, variáveis, preferências, `user_modified` e flag inalterados.
- `instalacao-sucesso` reaparece porque o dashboard a apaga ao carregar e o update a repõe (comportamento anterior).

### Correção do achado do operador (`b43871bef`)

- Fundo branco de iframes no Escuro, achado no Lab; detalhe na seção abaixo. Revisão independente aprovada.
- Pipeline final: código 0 em 16 s; `themes` (`dark`) da versão 1 para a 2.
- E2E: 313 passam, 1 falha e 6 pulados. A falha era uma leitura direta do tema no teste novo; corrigida e reexecutada: 10 passam, 1 pulado.

### Fechamento das pendências

- **Busca (sem resultado, en, 393):** o POST se perdeu e a tela mostrou o aviso de tentar de novo. Causa provável, **não provada**: falta de portas no Windows sob muita carga. Sem defeito no produto; o teste agora nomeia o pedido perdido. Busca: 30 de 30.
- **Linux em `65fae2ad8`** (Ubuntu 24.04, PHP 8.4, Node 22): PHPUnit 3.069 testes, 3.059 passam, 2 falham e 8 pulados; Vitest 1.652 passam e 2 pulados; E2E 315 passam, 1 falha e 9 pulados.
- As 3 falhas (`demo-wasm.spec.js:225`; `CliProjectEnvironmentTest:133` e `:165`) ocorrem iguais na base `230be6545`. A do Demo não tem causa apurada e **pode afetar a próxima release**.
- **Linux em `b43871bef`** (rodada final): PHPUnit 3.069 testes, 3.059 passam, 2 falham e 8 pulados; Vitest 1.652 passam e 2 pulados; E2E 324 passam, 1 falha e 9 pulados. As mesmas 3 falhas da base, nenhuma nova.
- O operador conferiu no Lab a Editbar corrigida (menus abrem sem fundo branco). Não é a homologação da onda.

## Achado do operador no Lab: fundo branco atrás do menu da Editbar

**Causa provada em Chromium.** O documento de `#c2f-site-toolbar` é claro e transparente, e o elemento herdava `color-scheme: dark` do `html`. Com esquemas diferentes, o navegador pinta fundo opaco no iframe; aberto o menu, ele cobre a página. Só aparece quando o esquema já vale na carga: trocar o tema com a tela aberta não mostra o defeito até recarregar.

| Defeito | Correção |
| --- | --- |
| Barra do site e barra do Demo com fundo branco em página escura | `color-scheme:light` no próprio iframe, em `gestor/gestor.php` e `gestor/bibliotecas/demo.php`. Vale também para tema escuro de projeto e página pública escura |
| Painéis da edição pela barra (adicionar, exibição, configurações, backups) com caixas e texto digitado do esquema escuro sobre branco | `color-scheme:light` nos quatro painéis, em `dashboard.toolbar.js` |
| Seletor de idioma (`#gestor-language-iframe`, com `LANGUAGE_WIDGET_ACTIVE=true` e fora do dashboard): caixa branca de 270 x 124 px | `colorScheme = 'light'` no iframe, em `global.js` |
| Prévia de modelo (cookies, formulários, busca, galerias, menus e destaques): ao trocar para o Escuro com a tela aberta, texto preto sobre `#151e30` até recarregar | Regra única em `dark.css` dá fundo branco a esses seis iframes. Os HTML não mudaram, e os outros temas não recebem a regra. Nos cinco módulos além de cookies só ocorre com modelo Tailwind, porque o CSS do Fomantic já pinta o fundo |
| Widget do dashboard: o Escuro cobria de branco a cor que o usuário deu ao card; na troca ao vivo, o widget sem cor ficava com texto preto sobre fundo escuro | `dark.css`: esquema claro no miolo do card com iframe e fundo branco quando o card não tem cor |
| Traço branco de 2 px ao lado do menu lateral em parte das cargas (9 de 15 com a linha interna; 0 de 15 com a externa) | `dark.css`: linha de separação externa, retirada com o menu fechado |

A prévia transparente mostra o que está atrás dela. Aberta já no Escuro, o navegador a pinta de branco; aberta em tema claro e trocada depois, não. Com fundo próprio, os dois caminhos dão branco, que é a superfície do Original, do Clássico e do Claro.

**Todos os iframes do Gestor** (busca por `createElement('iframe')`, `<iframe` e `srcdoc` em JS, PHP e HTML; classificação por leitura, com medição só onde indicado):

| Iframe | Classe |
| --- | --- |
| `#c2f-site-toolbar` (`gestor.php`) | Transparente sobreposto: corrigido e medido |
| `#c2f-demo-toolbar` (`demo.php`) | Transparente sobreposto: corrigido e medido |
| `#gestor-language-iframe` (`global.js`) | Transparente sobreposto: corrigido e medido |
| `.dashboard-widget-frame` (`dashboard.js`) | Transparente sobre o card: corrigido no tema e medido |
| `#iframe-widget-preview` (cookie-consent, 6 HTML) | Prévia: fundo próprio pela regra de `dark.css`; medida em adicionar pt-br |
| `#iframe-forms-preview` (6 HTML) | Prévia: fundo próprio pela regra de `dark.css`; defeito medido antes, mesma regra, id conferido no código |
| `#iframe-forms-search-preview` (6 HTML) | Idem |
| `#iframe-galleries-preview` (6 HTML) | Idem |
| `#iframe-menus-preview` (6 HTML) | Idem |
| `#iframe-publisher-highlights-preview` (6 HTML) | Idem |
| `#iframe-pages-index-preview` (6 HTML) | Prévia com `bg-white` |
| `#iframe-publisher-index-preview` (6 HTML) | Prévia com `bg-white` |
| `#com-det-preview` (admin-comunicacao) | Prévia com `bg-white` |
| `#iframe-visualizacao-pagina` (html-editor-tailwind) | Prévia com `bg-white` |
| `#iframe-preview` (html-editor-visual-modal-tailwind) | Prévia com `bg-white` |
| Prévia de dispositivo (`dashboard.toolbar.js`) | Prévia com `background:#fff` |
| `.c2f-pcp-frame` (`dashboard.toolbar.js`) | Opaco: seletor de arquivos, com fundo na página |
| `.c2f-he-ip-frame` (`html-editor.js`) | Opaco: seletor de arquivos |
| `#dashboard-image-picker iframe` (dashboard-cards-tailwind) | Opaco: seletor de arquivos |
| `[data-perfil-avatar-iframe]` (perfil-usuario) | Opaco: seletor de arquivos |
| `interface-iframe-modal-tailwind` | Opaco: seletor de arquivos |
| Seletor de `distributed-frame.js` | Opaco: seletor de arquivos |
| `.c2f-md-iframe` (modulo-distribuido-app) | Página do Central, de outra origem: o fundo é dela; não medido aqui |
| `html-editor`, `html-editor-visual-modal` e `interface-iframe-modal` (sem Tailwind) | Variante do layout Fomantic, que não recebe tema |
| `modal-componente`, `modal-layout` | Sem chamada no código atual |
| `dashboard-3d` (`#module-iframe`) | Tela 3D antiga, com página do Gestor dentro |
| `html-editor.js` (dois embeds) e modelos `sessao-contato-mapa*` (4) | Conteúdo do autor: PDF, vídeo e mapa |
| `jquery.iframe-transport`, `jquery.postmessage-transport` | Invisíveis: envio de arquivo |

`pdf-viewer.js`, `cookie-consent.widget.js` e o modo de IA de `dashboard-pages` só citam a palavra; não criam iframe.

**Por que os testes não viram:** nenhum abria a barra real com o menu aberto e olhava a imagem; o fundo do iframe não está em estilo computado. `tests/E2E/req400-editbar-escuro.spec.js` compara os pixels com e sem o iframe. São 9 testes. Os 6 primeiros reprovam na base `65fae2ad8`; retirada uma a uma, reprovam também as correções do seletor de idioma (33.480 px), da prévia (212.000 px), do widget, do painel de backups e da regra do menu lateral em 393 px.

**Só registro:** as janelas de arquivos em iframe continuam claras no Escuro; os menus da barra são brancos em todos os temas; a capa do cartão passa da borda em hover e o topo do painel de código fica sob a barra também no Original; o traço de 2 px ocorre no Claro (7 de 15) e, às vezes, no Original, quase invisível sobre fundo claro. O traço foi medido em Chromium sem GPU.

**Limites:** tema escuro de projeto precisa de regras iguais para a prévia e para o widget. Card com imagem de fundo e sem cor continua com miolo branco no Escuro, que cobre a imagem, como antes.

**Derivados a gerar pelo pipeline:** `ThemesData.json`, `dashboard.toolbar.min.js`, `global.min.js`, `asset-versions.json`, `minify-manifest.json` e a versão de asset em `dashboard.json`. Em `cli/demo-wasm.allowlist`: `gestor.php`, `bibliotecas/demo.php`, `modulos/dashboard/dashboard.toolbar.js` e `.min.js`, `modulos/dashboard/dashboard.json`, `assets/global/global.js` e `.min.js`, `assets/asset-versions.json` e `assets/minify-manifest.json`. Até lá, `DemoWasmBundleTest` reprova por conteúdo não aprovado.

Capturas e scripts: `memory/raw/active/req400/editbar/` (`antes/` e `depois/`).

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

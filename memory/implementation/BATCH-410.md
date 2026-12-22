---
id: "BATCH-410"
req: "REQ-400"
title: "Tema Escuro do painel"
status: "implemented-pending-review"
date: "2026-12-22"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-396-400-temas-onda-4"
base: "579fa52e3"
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

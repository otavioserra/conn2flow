---
id: "BATCH-405"
req: "REQ-395"
title: "Moldura do leitor de PDF"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-392-395-temas-onda-3"
base: "fbed986f6"
commit: "b377c8583"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "A moldura do leitor de PDF (fundo, borda, barra, botões, fundo das páginas, link do erro) segue o tema só dentro de uma área administrativa. PDF, canvas, aviso de erro e download não mudam; site público, página do autor e prévia ficam idênticos. A regressão consolidada da onda não faz parte deste lote."
---

# BATCH-405: REQ-395 (leitor de PDF), parte do lote

Categoria C. Raiz: worktree `conn2flow-req373`. Provas só em fixture (PDF gerado no teste e dublê de `pdfjsLib`); nenhum Lab, servidor ou terceiro. `./c2f assets:minify` e o pipeline completo ficam com o Arquiteto de Execução. A regressão consolidada da onda é do Arquiteto de Execução.

## Inventário do leitor (`gestor/assets/interface/pdf-viewer.js`)

| Parte | O que existe | Cor fixa antes | Resultado |
| --- | --- | --- | --- |
| Contêiner | `.conn2flow-pdfjs`, fundo, borda, raio 4px | `#f1f5f9`, `#cbd5e1` | Token |
| Barra | Fundo escuro, texto e botões; só com `data-pdf-toolbar` diferente de 0 | `#1f2937`, `#f8fafc` | Token |
| Navegação | Setas anterior e próxima, só em `data-pdf-scroll="page"`; estado "Página n / total" ou "n páginas" | herda a barra | Token (barra) |
| Zoom | Menos e mais, passo 1,25, de 0,25 a 4 | herda a barra | Token (barra) |
| Botões | Fundo branco a 14% (hover 28%, desabilitado 45% de opacidade), raio 6px | texto `#f8fafc` | Raio, texto e, na área com tema ativo, o fundo translúcido (14% e 28% da cor do texto da barra) com token; a opacidade do desabilitado é fixa |
| Área das páginas | Rolagem, fundo | `#e2e8f0` | Token |
| Canvas | Página desenhada pelo PDF.js, fundo branco e sombra | `#fff`, sombra | **Fixo** (documento) |
| Carregamento | Nenhum indicador: o contêiner fica vazio até o primeiro canvas | n/a | Sem mudança |
| Erro | Caixa "Não foi possível exibir o PDF…" e link "Abrir o arquivo" (arquivo ausente, PDF inválido, biblioteca indisponível, sem origem) | `#7f1d1d` sobre `#fef2f2`; link `#1d4ed8` | Caixa **fixa** (é um aviso de erro); link com token |
| Documento / download | Só o link do erro (`href` do atributo, `target=_blank`, `rel=noopener`) | n/a | Intocado |
| Impressão | Nenhuma regra `@media print` | n/a | Sem mudança |

**O leitor não oferece:** busca, tela cheia, miniaturas, campo de página, impressão, download próprio nem indicador de carregamento; o foco usa o contorno padrão do navegador (não há regra de foco). Nada disso foi criado.

## Onde o leitor aparece

- **Site público e página do autor:** `gestor_pagina_pdf_viewer()` (`gestor.php`) inclui o script quando a página tem o contêiner. Sem `controles.css` não há token.
- **Prévia e editor visual** (`html-editor-interface.js`, `srcdoc`) e o carregamento sob demanda do `html-editor.js`: conteúdo do autor.
- **Administrativo como moldura:** só quando o contêiner está dentro de `data-c2f-area-tema` (por exemplo uma tela de ver de projeto). Hoje nenhuma tela do Core monta o leitor assim; o recurso vale para essas telas de projeto e fica inerte nas demais.

## Mudança

O leitor lê variáveis locais `--c2f-pdfjs-*` com a cor de sempre de reserva em cada uso. Só o seletor `[data-c2f-area-tema]:not([data-c2f-area-tema="nao"]) .conn2flow-pdfjs:not([data-c2f-area-tema="nao"], [data-c2f-area-tema="nao"] *)` (mesma forma do `controles.css`) atribui `--c2fc-pg-t-*`; sem tema o token falta, a variável fica inválida e vale a reserva. Sem atributo novo, sem folha ou script a mais, sem requisição nova, nenhuma linha de JS de comportamento alterada.

| Elemento | Antes, e ainda fora da área ou no Original | Clássico na área |
| --- | --- | --- |
| Fundo, borda, raio | `#f1f5f9`, `#cbd5e1`, 4px | `#f8f9fa`, `#dee2e6`, 4px |
| Barra: fundo, texto | `#1f2937`, `#f8fafc` | `#2c3e50`, `#ffffff` (10,98:1) |
| Botão: raio, seta, fundo | 6px, `#f8fafc`, branco a 14% (hover 28%) | 4px, `#ffffff` (7,18:1 sobre o botão), 14% (hover 28%) da cor do texto da barra |
| Área das páginas | `#e2e8f0` | `#eef1f4` |
| Link do erro | `#1d4ed8` | `#114f85` |

## Revisão independente: achados e correções

A revisão aprovou com três ressalvas baixas; as três foram corrigidas e todas as verificações repetidas.

1. **`data-c2f-area-tema="nao"` no próprio leitor não o protegia** (barra do Clássico saía `rgb(44, 62, 80)` em vez de `rgb(31, 41, 55)`). O seletor passou à forma do `controles.css`, com `:not([nao], [nao] *)`. Caso novo no E2E (`"nao" no próprio leitor, dentro da área, Clássico`) e seletor esperado no unitário; com o seletor antigo o caso novo falha (mutação m10).
2. **Tema escuro: botão e hover sumiam** (branco a 14% e 28% sobre barra clara, cerca de 1,02:1). O fundo do botão e do hover agora é `color-mix` de 14% e 28% da cor do texto da barra (`--c2fc-pg-t-superficie`), só na área com tema ativo; a reserva continua `rgba(255,255,255,.14)` e `.28`. Prova com tema escuro sintético (`ficticio:escuro`): seta sobre botão ≥4,5:1, botão sobre barra ≥1,3:1; fora da área, barra e botão de sempre. No Clássico o branco a 14% é o mesmo: seta 7,18:1 e botão 1,53:1, sem perda. Foi um ajuste pequeno de CSS (2 variáveis), sem limite a registrar.
3. **A prova de bytes do download não passava pelo leitor.** Agora o teste abre o leitor sem biblioteca, lê o `href` do link da caixa de erro e baixa por ele em cada tema (desligado, Original, Clássico, tema de projeto, tema escuro, Clássico fora de área); o SHA-256 é o do PDF gerado e o tipo é `application/pdf`.

**Mutações:** repetidas em cópias fora da árvore, com comando e resultado de cada uma em `memory/raw/active/req395/mutacoes.txt`. O número do recibo anterior (9) agora é **13**, todas reprovadas pelo Vitest (m10 a m13 são novas: seletor antigo, botão branco fixo na área, reserva errada do hover, token público no botão).

**PDF.js real:** o revisor exercitou o PDF.js 2.16.105 com canvas iguais antes e depois. O produto usa 3.11.174, ainda não exercitada.

**Alcance:** nenhuma tela administrativa do Core monta o leitor hoje; o tema dele fica pronto, mas sem efeito visível no painel.

## Provas

- **Navegador** (`tests/E2E/req395-leitor-pdf.spec.js`, PDF de 3 páginas gerado no teste, dublê de `pdfjsLib`, CDN abortada): 35 aprovados. Cobre recurso desligado, projeto com tokens públicos redefinidos, Original, site público sem `controles.css` e com atributo, fora de área, área `"nao"`, `"nao"` aninhado, área sem `controles.css`, Clássico e tema de projeto fictício; pt-br e en; 1440, 393 e zoom 200% (720 x 450, densidade 2); paginação por clique, Enter e Espaço, zoom pelos dois botões, rolagem contínua, página inicial dentro e fora do intervalo, sem barra, sem origem; três falhas controladas (404, PDF inválido, biblioteca indisponível) nos dois idiomas.
- **Pixels e bytes:** os quadros de canvas (3 páginas) ficam iguais com o recurso desligado, Original, Clássico na área, Clássico fora da área e tema de projeto; a sequência de paginação e zoom gera os mesmos quadros e o mesmo estado em qualquer tema; os bytes do PDF servido têm o mesmo SHA-256 do gerado.
- **Contraste (Clássico e tema de projeto):** texto da barra e do estado 10,98:1 e 16,83:1; seta sobre o botão 7,18:1 e 11,05:1; link do erro sobre o aviso e texto do aviso medidos pelo medidor da REQ-388 sem falha; leitor inteiro na tela, sem rolagem horizontal da página nem do contêiner, nos três tamanhos.
- **Contra o `pdf-viewer.js` da base:** os 25 casos de Original, público, fora de área e conteúdo do autor passam iguais; os 10 de Clássico e tema de projeto na área (barra, falhas controladas e tema escuro) falham.
- **Proteção retirada:** 13 mutações (lista e comandos em `memory/raw/active/req395/mutacoes.txt`); o teste unitário reprova as 13. No navegador, sem o `"nao"` do ancestral reprova 1 caso, com o seletor antigo reprova o caso do `"nao"` no próprio leitor, com o botão branco fixo reprova 4 e sem área reprova 6.
- **Vitest:** `req395-leitor-pdf-tema.test.js`, 4 testes (13 mutações reprovadas). **Sentinela de cor:** `Req388SentinelaCorTest` 3 testes, 0 falhas, sem renovar a base (nenhuma cor saiu nem entrou; as reservas substituíram os literais).

| Tamanho (LF), bruto / gzip | Antes | Depois |
| --- | ---: | ---: |
| `pdf-viewer.js` | 12.091 / 3.876 | 13.790 / 4.406 |

O `pdf-viewer.min.js` não foi regenerado aqui (manifesto compartilhado, a cargo do Arquiteto de Execução).

Evidências em `memory/raw/active/req395/` (`mutacoes.txt`) e `capturas/` (12 imagens e `contraste.txt`).

## Dívidas prévias (medidas na base, iguais depois)

1. O botão da barra (branco a 14% sobre a barra) tem 1,5:1 contra o fundo da barra em qualquer tema, abaixo de 3:1 para o limite do controle. A seta passa de 4,5:1; o que falta é o contorno do botão.
2. Os botões não têm regra de foco: o contorno é o padrão do navegador, que não acompanha o tema; os desabilitados ficam a 45% de opacidade, sem contraste mínimo medido.
3. Sem nome acessível nas setas e nos botões de zoom (só `←`, `→`, `−`, `+`); o estado não é uma região viva.
4. O PDF.js vem da CDN (`cdnjs`) sem verificação de integridade; sem rede o leitor mostra o erro.

## Limites

- O PDF.js real não foi carregado (CDN abortada, sem arquivos de terceiros): a moldura e o fluxo do leitor foram provados com um dublê que lê os bytes do PDF gerado e desenha por página. Renderização real de texto e fontes do PDF.js não foi exercitada.
- Nenhuma tela do Core monta o leitor dentro de `data-c2f-area-tema`; a área foi simulada na fixture. Não exercitado no Lab.
- Zoom de 200% simulado por área de 720 x 450 com densidade 2.
- Em navegador sem `color-mix`, com tema ativo, o fundo do botão e o do hover ficam transparentes na área (a reserva não vale, porque a declaração só falha no cálculo); as setas seguem legíveis e o Original não muda. Simulado, não testado em navegador antigo.

## Fechamento da onda (`3cc0f37b6`)

- **E2E com os `.min` finais:** 35 aprovados.
- **Pipeline:** `./c2f manager:update-all --target=conn2flow-v31-local`, 14,0 s, código 0. No banco, só os 2 componentes `html-editor-tailwind` (pt-br e en) foram atualizados.
- **Vitest:** 131 arquivos, 1.541 testes. **PHPUnit** em clone limpo no Linux: 3.060 testes, 0 falhas, 10 pulados, todos por ambiente (3 a mais que na onda 2, por falta de `node_modules` no clone; esses 3 passaram no Windows). **Sentinela:** ok, base não renovada.
- **Tamanho final** (bruto / gzip, bytes): `pdf-viewer.min.js` 6.833 / 2.501; antes, 5.864 / 2.272.
- **Coleta no Lab:** em andamento, com resultado no [BATCH-402](BATCH-402.md). Homologação humana pendente.

## Reversão

Reverter o commit do lote e rodar `./c2f assets:minify`.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

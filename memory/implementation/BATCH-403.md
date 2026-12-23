---
id: "BATCH-403"
req: "REQ-393"
title: "Clássico na interface do editor HTML"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-392-395-temas-onda-3"
base: "fbed986f6"
commit: "375fc847e"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Os controles do editor HTML seguem o tema do painel; o conteúdo do autor, a prévia e a simulação não mudam. O tema entra no iframe só pelos contêineres do próprio editor. HTML e CSS salvos iguais byte a byte aos de antes em qualquer tema; Original idêntico em 216 comparações, com página Fomantic e Tailwind."
---

# BATCH-403 — REQ-393 (interface do editor HTML)

- **Categoria C.** Testes locais com fixture. Pipeline e Lab ficam com o Arquiteto de Execução. Sem commit, deploy ou release neste lote.
- **Raiz:** worktree `conn2flow-req373`. **Requisição:** [REQ-393](../human-requests/temas/onda-3/req-393.md).
- **Evidências** (dados fictícios): `memory/raw/active/req393/antes/` (arquivos antes da edição) e `capturas/` (192 imagens: página Fomantic e Tailwind, 8 estados, 3 temas, 2 idiomas, 1440 e 393 px).

## Inventário

| Parte | Onde | Tema |
| --- | --- | --- |
| Moldura: abas, barra, menu "+", opções de exibição, alças de largura | documento do painel | Sim |
| Contornos, barra flutuante, menu embrulhar, ancestrais e filhos, seletor de CSS, painéis fixos | iframe do autor | Sim |
| Janelas de elemento, embed e escolha de arquivo | iframe do autor | Sim |
| Documento do autor, folhas e atributos | iframe do autor | Não |
| Marcas de widget e de embed, destino do arraste, amostra de inserção | iframe do autor | Não: a cor é o sinal do tipo |
| Amostras de cor, aviso âmbar, excluir vermelho, editor de código | iframe do autor | Não: significado próprio |
| Prévia, componentes de simulação e `quill-content.css` | outros iframes | Não |
| Painéis do Live Editor público (`.c2f-he-live-*`) | página do site | Não: não há painel em volta |

## Desenho

- `html-editor.js` lê 17 tokens `--c2fc-pg-t-*` já resolvidos no `<html>` do painel e grava os valores no `style` dos contêineres do editor, com o marcador `data-c2f-he-tema`. Nada em `html`, `body`, folhas ou elementos do autor.
- Os contêineres já eram descartados por `isEditorOwned` e `extractUserHtml`; o formato salvo não muda.
- Cada cor fixa virou `var(--c2fc-pg-t-*, cor antiga)`. Sem tema a variável não existe e vale a cor antiga. Regras sem reserva só existem sob `[data-c2f-he-tema]`.
- Os tokens são os internos, e não os públicos: projeto que redefine `--c2fc-*` sem tema não altera o editor.
- Conjunto incompleto não é aplicado. Página pública e painel de outra origem ficam sem tema.
- Os contêineres recebem também o `color-scheme` do painel, para `light-dark()` nos tokens de um tema de projeto. Sem tema, nada é gravado.
- Um observador no atributo `data-c2f-appearance` do painel atualiza as cores com o editor aberto, sem salvar e sem mexer em seleção ou histórico.
- Na moldura, `data-c2f-area-tema` em `html-editor-tailwind` (pt-br e en). `controles.css` ganhou `--c2fc-pg-t-sobreposicao`.

## Provas

| Prova | Resultado |
| --- | --- |
| `tests/E2E/req393-editor-html.spec.js`, 13 casos, cada um em página Fomantic e em página Tailwind | 26 de 26, contra as fontes |
| Serialização: 9 passos de edição e campos do formulário (com `css_compiled` na página Tailwind) contra referência gravada da versão de antes; sem recurso, Original, Clássico, tema externo e troca no meio | igual byte a byte |
| Original, desligado e projeto com tokens públicos próprios contra a cópia de antes; 2 tipos de página, 9 estados, 2 idiomas, 2 larguras | 216 comparações, nenhuma diferença |
| Contraste no Clássico e no tema externo, pt-br e en, 1440 px, 393 px e zoom de 200% | texto ≥ 4,5:1 e controles ≥ 3:1 |
| `tests/Unit/JS/req393-editor-tema.test.js` | 11 de 11 |
| Mutações: 11 proteções retiradas, uma por vez (Rodada 1) | as 11 falham no Vitest |
| Mutações da Rodada 2, em cópia fora da árvore | as 6 falham no Playwright, nas duas páginas |
| Reservas desfeitas | os dois JS voltam a ser os de antes, só com linhas acrescentadas |
| Vitest completo | 1541 passam |
| E2E REQ-388 e REQ-389 | 28 passam |
| Sentinela de cor | nenhum valor novo deste lote; base não renovada |

Tamanho na Rodada 1 (bruto / gzip, bytes). A Rodada 2 acrescentou 345 bytes à fonte `html-editor.js`; os `.min.js` serão gerados de novo pelo Arquiteto de Execução:

| Arquivo | Antes | Depois |
| --- | --- | --- |
| `html-editor.min.js` | 193.819 / 47.765 | 203.439 / 49.334 |
| `html-editor-visual-controls.min.js` | 12.845 / 4.331 | 13.379 / 4.437 |
| `controles.css` | 146.367 / 30.665 | 146.461 / 30.675 |

## Limites e pendências

- Na página Fomantic, a janela "Editar Elemento" chega ao iframe sem `controles.css`; com tema, botões e campos recebem cor e contorno. A largura do campo de texto não mudou.
- Editor na variante Fomantic (`html-editor-modal`, sem Tailwind): botões dessa janela seguem o Fomantic.
- Aviso âmbar e excluir vermelho são fixos; um tema externo escuro pode pedir ajuste.
- Versão e checksum de `html-editor-tailwind` sobem no `resources:sync`.
- No Lab, sem salvar, em uma página Tailwind e uma Fomantic (pt-br 1440 e 393, en 1440): 96 comparações com a versão anterior, 0 diferença no Original e no desligado; conteúdo do autor intacto.
- Homologação humana pendente.

## Rodada 2: achados da revisão independente

| Achado | Correção | Sem a proteção |
| --- | --- | --- |
| O seletor de arquivos seguia o tema sem teste | Caso novo: abre pelo embed no Clássico, acompanha a troca, volta ao Original e não entra no HTML limpo | Falha sem `aplicarTemaDoPainel()` e fora da lista de controles |
| O desligamento do observador no `pagehide` não tinha teste | Caso novo: três aberturas, sempre uma leitura por troca e um observador ligado | Falha sem o `disconnect()` |
| Só a página Fomantic era exercitada | Todos os casos rodam nos dois tipos de página; o Tailwind de navegador vem do repositório (`gestor/assets/vendor/tailwindcss-browser/4.3.0`), e não de fora, como este recibo dizia | Não se aplica |
| `color-scheme` do tema não chegava aos controles do iframe | O editor copia o `color-scheme` do painel para os próprios contêineres; `html`, `body` e campos do autor iguais | Falha sem copiar, sem retirar e com a cópia no `html` do autor |

- Contar leituras do painel não basta para provar o desligamento. A janela descartada perde o `parent`, então o observador esquecido deixa de ler o painel, mas continua ligado a ele. O teste conta também os observadores ligados.
- Na comparação do Original, uma execução acusou a altura interna do CodeMirror, que ele remede depois de aberto; as cores eram iguais. Largura e altura dentro do CodeMirror saíram da comparação; as cores ficaram.
- O caso de teclado tinha uma corrida do próprio teste: o botão "desfazer" do painel muda por mensagem do iframe, e o teste não esperava. Falhou 1 vez na suíte e 2 em 32 repetições; esperando cada mudança, 60 de 60.

## Fechamento da onda (`3cc0f37b6`)

- **E2E com os `.min` finais:** 26 aprovados.
- **Pipeline:** `./c2f manager:update-all --target=conn2flow-v31-local`, 14,0 s, código 0. No banco, só os 2 componentes `html-editor-tailwind` (pt-br e en) foram atualizados.
- **Vitest:** 131 arquivos, 1.541 testes. **PHPUnit** em clone limpo no Linux: 3.060 testes, 0 falhas, 10 pulados, todos por ambiente (3 a mais que na onda 2, por falta de `node_modules` no clone; esses 3 passaram no Windows). **Sentinela:** ok, base não renovada.
- **Tamanho final** (bruto / gzip, bytes): `html-editor.min.js` 203.560 / 49.342 e `html-editor-visual-controls.min.js` 13.379 / 4.402. Substitui a medida da Rodada 1.
- **Coleta no Lab:** em andamento, com resultado no [BATCH-402](BATCH-402.md). Homologação humana pendente.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

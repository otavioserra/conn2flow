---
id: "BATCH-406"
req: "REQ-396"
title: "Foco e nome acessível nos diálogos"
status: "homologated-pending-human-check"
date: "2026-12-22"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-396-400-temas-onda-4"
base: "230be6545"
commit: "0ab781e67"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "O aviso de manutenção e os diálogos de alerta e exclusão têm nome, recebem o foco, prendem o Tab e devolvem o foco. A exclusão começa em Cancelar. Aprovado com ressalvas na releitura; .min.js gerados com a REQ-398; homologação humana pendente."
---

# BATCH-406: REQ-396 (foco e nome acessível nos diálogos)

Categoria C. Raiz: worktree `conn2flow-req373`. Provas só em fixture local; nenhuma manutenção, exclusão, Lab ou servidor remoto. REQ-394 e BATCH-404 receberam a nota de atendimento técnico depois da releitura do revisor.

## Antes, medido na base

| Diálogo | Foco entra | Nome | Tab fica dentro | Foco ao fechar |
| --- | --- | --- | --- | --- |
| Manutenção (503) | Não | Vazio | Não | `body` |
| Alerta (`interface-tailwind.js`) | Não | Vazio | Não | Não volta ao acionador |
| Exclusão na tela de edição | Não | Vazio | Não | Não volta ao acionador |
| Exclusão na listagem (`controles.js`) | Sim, em **Confirmar** | Sim, sem descrição | Sim | `body`: a lista desabilita o botão enquanto pergunta |

Também na base: com `<dialog>` nativo aberto, o aviso ficava por trás e inerte; o Esc fechava todos os diálogos do `interface-tailwind.js` de uma vez; Enter no texto da confirmação de exclusão aprovava; clicar no fundo jogava o foco no `body`; uma consulta atrasada fechava um aviso aberto depois dela.

## Checkpoint 1: aviso de manutenção (`global.js`)

- **Nome e descrição** pelo título e texto da resposta. Sem texto na resposta, `gestor.controlesTextos.atencao` ou o título da página.
- **Teclado:** foco no botão, Tab e Shift+Tab presos, Esc sem efeito. Foco que outro código tente levar para fora volta, e esse alvo vira o ponto de retorno.
- **`<dialog>` modal aberto:** o aviso entra no de cima como `popover` e cobre a tela inteira. Se o `<dialog>` fecha, abre outro ou sai da página, o aviso muda de lugar.
- **Retorno:** origem; se ela sumiu, está escondida ou desabilitada, o diálogo ainda aberto, o `<main>` ou o `<h1>`. Vale para o botão e para a consulta automática.
- **Iframe:** o foco só entra e volta se o iframe estiver em uso; em segundo plano, a página de fora não perde o foco.
- **Iguais:** 401, CSRF, intervalo da consulta, ação do botão, textos, cores e raios.

`window.gestorFoco` (`origem`, `devolver`) serve aos outros dois arquivos, que têm reserva simples quando o `global.js` não está na página.

## Checkpoint 2: alerta e exclusão

| Diálogo | Onde | Mudança |
| --- | --- | --- |
| Alerta e exclusão da edição | `interface-tailwind.js` | Nome, descrição, foco (Cancelar na exclusão), Tab preso (inclui campos de componente personalizado), uma exclusão por abertura, Esc só no de cima, pilha, retorno, e entrada no `<dialog>` aberto |
| Área Restrita | `interface-tailwind.js` | Usa a mesma abertura: foco em Cancelar. Esc continua sem dispensar |
| Exclusão da listagem e dos módulos | `controles.js`, `confirmar({ perigo: true })` | Foco em Cancelar, Enter fora dos botões não aprova, descrição, retorno ao acionador que a tela reabilita assim que a pergunta termina |
| Exclusão de prompt da IA | `<dialog>` nativo | Já atendia; só teste |

O nome é posto ao abrir, também em componente personalizado pelo projeto. Por isso nenhum componente, versão ou CSS mudou.

**Mudança visível:** todo `confirmar` com `perigo` (não só exclusão: também substituir arquivo, limpar e revogar) passa a começar em Cancelar. Sem `perigo`, continua no botão de confirmar.

## Provas

Teclado real do Playwright no Chromium, pt-br e en, 1440 e 393, com o movimento padrão e casos com movimento reduzido. As respostas 503, a rota de exclusão e as linhas da lista são simuladas; telas, componentes, textos e JS são os reais.

| Suíte | Resultado |
| --- | --- |
| `tests/E2E/req396-foco-dialogos.spec.js`, fonte | 51 passam, 1 pulado (só grava medidas) |
| A mesma, com `.min` temporário (terser `--compress --mangle`) | 51 passam, 1 pulado |
| A mesma, com os três arquivos da base | 49 falham, 3 passam (medidas e exclusão de prompt em pt-br e en) |
| `tests/Unit/JS/req396-foco-dialogos.test.js` | 25 passam na fonte e no `.min`; na base, 21 falham e 3 passam (Rodada 2, antes do 25º caso) |
| `req394-avisos.spec.js`, fonte e `.min` | 20 passam, 1 pulado, em cada (na base, igual na Rodada 2) |
| `req388`, `req389` e `req393` (E2E) | 54 passam, 1 pulado (Rodada 2, não repetido) |
| Vitest completo | 134 arquivos, 1.622 testes, com os testes de outros lotes já na árvore |
| PHPUnit, 270 testes ligados a estes arquivos, com a sentinela de cor | 269 passam; `MinifyDerivadosReq286Test` falha pelos `.min.js` a gerar. Base da sentinela não renovada (Rodada 2, não repetido) |

Na base, 48 falhas são da execução completa; a 49ª é um caso acrescentado depois, rodado sozinho.

Nove mutações (preferência pelo botão de negar, guarda da pilha no Esc, os dois ouvintes de `close`, a retirada do ouvinte ao fechar, disparo único, limpeza da pilha, diálogo saindo e origem pendente): os testes reprovam todas.

`req394-avisos-tema.test.js` mudou só na montagem (janela simulada com `addEventListener`; ouvintes retirados entre os testes). Em `req394-avisos.spec.js` mudou só o título do teste de medidas.

| `.min.js`, bruto / gzip (bytes) | Base | Depois (temporário) |
| --- | ---: | ---: |
| `global` | 22.630 / 7.258 | 25.486 / 8.130 |
| `controles` | 95.453 / 26.324 | 95.668 / 26.428 |
| `interface-tailwind` | 6.888 / 2.497 | 10.183 / 3.647 |

Evidências: `memory/raw/active/req396/` (`medidas-antes.json`, `medidas-depois.json`, `antes-falhas.txt`).

## Revisão independente: achados e correções

A Rodada 1 foi reprovada com 2 bloqueantes. A suíte forçava movimento reduzido e por isso não viu o B1.

| Achado | Correção |
| --- | --- |
| **B1** Com a animação de saída, o foco caía no `body` quando o acionador estava desabilitado | O botão do diálogo que está saindo deixou de contar como foco atual. Duas perguntas seguidas mantêm a origem |
| **B2** Exclusão personalizada sem `data-c2f-modal-negar` começava em Confirmar | Sem botão de negar visível, o foco fica na caixa. Provado sem o botão, sem o atributo, com ele escondido e com a ordem trocada |
| **N1** Campos de componente personalizado fora do alcance do Tab | Entram `input`, `select`, `textarea` e `[tabindex]`, só visíveis e habilitados; sem nenhum, a caixa |
| **N2** Diálogo escondido por outro código prendia o teclado | Sai da pilha |
| **N3** `<dialog>` hospedeiro que perde só o atributo `open` sumia com o aviso | A consulta já existente o recoloca |
| **N5** Enter repetido ou clique duplo repetia a exclusão (já na base) | Uma chamada por abertura; reabrir, falha na chamada ou volta à página liberam |
| **N6** Três mutações sobreviviam | Testes acrescentados |
| **N4** Sem Popover API | Registrado em limites |

**Releitura de 2026-12-22: aprovado com ressalvas, sem bloqueantes.** Ressalvas fechadas: `summary` e `[contenteditable]` entram no Tab; um teste reprova se o ouvinte de `close` do aviso não for retirado; `controles.md` e `interface.md` (pt-br e en) citam o foco em Cancelar e o `data-c2f-modal-negar`.

## Não provado

- NVDA, VoiceOver ou similar: nome e descrição vêm da árvore de acessibilidade do Chromium. Firefox e Safari não foram testados.
- Lab e `.min.js` finais: os minificados testados foram gerados fora da árvore.

## Limites e pendências

- **N4:** sem Popover API, num `<dialog>` pequeno com `transform`, o aviso cobre só o `<dialog>` e pode ficar cortado.
- **N3:** se o `<dialog>` perde só o atributo `open`, o Chromium mantém a página inerte. O aviso reaparece e fecha sozinho, mas o botão não responde.
- Exclusão cuja navegação é interrompida sem erro (botão Parar ou resposta 204): é preciso cancelar e reabrir para tentar de novo.
- Sem o `global.js` na página, o retorno é só ao elemento de origem, sem alternativa.
- Dentro de um iframe em manutenção, o Tab não volta à página de fora até a manutenção acabar.
- Modais Fomantic (`interface.js`, `.ui.modal`) e a ponte `$.fn.modal` do `controles.js` para `.ui.modal` não foram tratados.
- O contraste do botão no Original e no site público (3,94:1, dívida 5 do BATCH-404) continua.
- Coordenador: `./c2f assets:minify`; até lá `MinifyDerivadosReq286Test` falha.
- Homologação humana pendente.

## Reversão

Reverter o commit do lote e rodar `./c2f assets:minify`. Os três arquivos JS devem ser revertidos juntos.

## Minificados finais e Lab (2026-12-22, REQ-396 e REQ-398)

- `./c2f assets:minify`: código 0, 4 derivados mais o manifesto; `MinifyDerivadosReq286Test` 2/2.
- E2E `req388`, `req389`, `req393` a `req396` e `req398` com os `.min.js` finais onde a suíte permite: 205 passam, 5 pulados. `req388`, `req389` e `req393` usam a fonte.
- `./c2f manager:update-all --target=conn2flow-v31-local`, sem `--skip-css`: código 0. Páginas, layouts, componentes, templates, variáveis e preferências sem diferença no banco.
- Os quatro `.min.js` e o `controles.css` servidos no Lab têm o conteúdo da árvore.
- Allowlist do Demo: 11 entradas renovadas. `DemoWasmBundleTest` acusa 1 falha enquanto `AlvosIaData.json`, `schema-metadata.json` e `contatos.json`, regravados pelo pipeline, não voltarem ao HEAD.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

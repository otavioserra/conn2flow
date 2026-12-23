---
id: "BATCH-409"
req: "REQ-399"
title: "Tema Claro do painel"
status: "homologated-pending-human-check"
date: "2026-12-22"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-396-400-temas-onda-4"
base: "2f1112bde"
commit: "579fa52e3"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Tema global light (Claro/Light) só com papéis públicos: lateral clara, item ativo em cartão com barra, bordas legíveis. Equipe e variáveis de módulo aderem à tematização; botão de status da equipe deixa de exibir #acao#. Original e recurso desligado iguais."
---

# BATCH-409: REQ-399

Raiz: worktree `conn2flow-req373`. Provas em fixture, no servidor PHP local dos testes (SQLite) e em MySQL 8 descartável. Sem Lab, pipeline, `resources:sync` ou minificação (ficam com o Arquiteto de Execução). O Escuro não entra neste lote.

## Mudança

- `gestor/resources/themes/light/light.css` e as duas listas `themes.json` (Light na base, Claro em pt-br). Só papéis `--c2fc-*`: nenhum token novo, nenhuma mudança em `controles.css` ou `aparencias.php`. A ordem do seletor segue por id.
- Equipe e variáveis de módulo: `data-c2f-area-tema`, nos dois idiomas. Sem ele, partes dessas telas ficavam com cores fixas nos temas.
- `equipe.php`: `#acao#` aparece duas vezes no modelo e só a primeira era trocada; o botão mostrava o marcador. Vale para todos os temas e para o recurso desligado.
- Miniatura do Claro no cartão do perfil, nos dois idiomas.
- Versões: equipe 1.13; modulos-variaveis 1.8 (pt-br) e 1.9 (en); perfil-usuario 1.24.
- Guia `ui-themes.md` nos dois idiomas.

## Contraste

112 pares da folha, nenhum abaixo do limite. Menores: texto 5,35; placeholder 4,82; ação como texto 5,17; menu 5,31; campo e borda 3,45; chave 3,71; alça 3,69; foco 5,13.

Foco do campo, reforçado depois da revisão (`--c2fc-acao-foco: #075985`, `--c2fc-acao-anel: rgba(3, 105, 161, .5)`):

| | Borda x campo | Borda em foco x repouso | Halo x branco |
| --- | --- | --- | --- |
| Original | 2,77 | 1,87 | 1,29 |
| Clássico | 4,67 | 1,32 | 1,45 |
| Claro antes | 4,10 | 1,10 | 1,48 |
| Claro com `#0369a1` (sugerido) | 5,93 | 1,60 | 2,24 |
| Claro agora | 7,56 | 2,04 | 2,24 |

Medido no navegador com `controles.css` real; captura vista em `capturas/foco.png`. O Vitest exige 2:1 contra o repouso e no halo.

No navegador (fixture), 38 telas em pt-br e en: 2.104 textos em 1440 px, 2.094 em 393 px e 682 controles por combinação, nenhum sem medida. Duas reprovações por combinação, ambas artefatos da fixture que também ocorrem no Clássico: seletor de arquivo do perfil e textarea que o CodeMirror esconde.

## Custo

| | Bytes | gzip |
| --- | --- | --- |
| Original (emitido) | 61 | 81 |
| Clássico (emitido) | 2.651 | 885 |
| Claro (emitido) | 2.134 | 750 |
| Folha única da página sem o Claro | 2.699 | 909 |
| Folha única da página com o Claro | 4.834 | 1.277 |

Consultas: 3 sem o Claro e 3 com ele (colunas, preferências e catálogo). `testClaroNaoAcrescentaConsulta`.

## Provas

- PHPUnit `Req373|Req388|Equipe|Req365Dicas`: com `Req399`: 164 testes, 3.015 asserções, 0 falhas, 1 pulado (o de banco real, sem as variáveis).
- `Req399PreferenciaBancoRealTest` em MySQL 8.0.46 descartável, já removido: 1 teste, 44 asserções. Cobre nomes pt-br e en, segunda sincronização sem mudança, gravação, regravação, duas contas, valor inválido e tema inativo sem escrita. Reprova sem o `ON DUPLICATE KEY`, sem a lista de valores aceitos e sem o nome Claro. Exige `CONN2FLOW_RUN_DB_TESTS=1` e banco terminado em `_test`.
- Vitest completo com prazo de 60 s: 1.641 aprovados, 2 pulados (o par do foco só vale para o Claro). Antes dos ajustes da revisão, com o prazo padrão de 5 s e outro agente usando a máquina, 1 e 3 falhas em rodadas distintas; as vistas no registro foram por tempo esgotado.
- Servidor local, contas de fixture 901 e 902: Original, Claro, Clássico e Original em duas rotas, sem afetar a outra conta; tema inativo ou inexistente cai no Original sem escrever e volta sozinho. O valor foi posto direto no banco (ver abaixo).
- Cancelar a prévia e seguir o ciclo do seletor: Vitest de interação.
- Sincronização dos arquivos reais em fixture: `light` nos dois idiomas; a segunda não muda nada.
- Estilo calculado e caixa de cada elemento de equipe e variáveis, base contra atual, recurso desligado e Original: 16 de 16 iguais. A comparação anterior, por pixels, oscilava em uma captura de 393 px que mudava a cada rodada; foi trocada. Repetido após o ajuste do foco.
- Teste do botão de status da equipe: reprova com o código anterior.
- Medições e capturas: `memory/raw/active/req399/`.

## Sentinela de cor

Acusou 9 valores por idioma, todos em `perfil-usuario.html`: `#0369a1`, `#075985`, `#5b697f`, `#6b7b92`, `#d3dce7`, `#d9e3ee`, `#e8eef5`, `#f6f8fb` (novos) e `#ffffff` (de 2 para 3). A miniatura mostra um tema que não é o ativo, então não pode usar os tokens da página; Original e Clássico já fazem assim. Base renovada só com eles; um teste confere a miniatura contra a folha.

## Revisão independente

Aprovada, sem bloqueantes: 37 verificações em MySQL 8 descartável, 14 de 14 mutações reprovadas pelos testes e estilos iguais em 16 de 16 comparações com a base.

| Achado | Correção |
| --- | --- |
| Foco do campo pouco distinto do repouso | Borda e halo mais fortes; guia nos dois idiomas e par no teste. A miniatura não usa esses valores |
| Gravação em banco real sem teste permanente | `Req399PreferenciaBancoRealTest`; os dois pontos que aceitam 200 ou 500 dizem que isso só vale para SQLite |
| Motivo da exceção citava só Original e Clássico | Texto atualizado, mesmo alcance |

## Não provado

- Painel no Lab: gravar pela topbar e pelo perfil e sincronizar. O teste em MySQL chama a função que os dois endpoints usam, sem HTTP.
- MariaDB.
- E2E com o Claro: outro executor.
- Hover e estados criados por JavaScript não foram medidos um a um no navegador.
- Homologação humana.

## Pendências

- Pipeline: gerar `ThemesData.json`, `ThemesLanguagesData.json` e `perfil-usuario.precompiled.css`. Até lá o tema e a miniatura não chegam ao painel.
- `VALIDATION-CHECKLIST.md` e índices: com o coordenador.

## Reversão

Reverter o commit e sincronizar. Quem tiver escolhido o Claro volta ao Original sem alteração na preferência guardada.

## Pipeline no Lab (2026-12-22)

- `./c2f manager:update-all --target=conn2flow-v31-local` duas vezes, sem `--skip-css`: código 0 nas duas.
- Primeira: `themes` +1 (`light`, Light), `themes_languages` +1 (pt-br, Claro), páginas 6 atualizadas e 2 inseridas (`instalacao-sucesso`, já presentes no `PaginasData.json` da base e ausentes no Lab). Sem registro `user_modified` alterado; preferências `admin_appearance` iguais.
- Segunda: nenhuma tabela de dados mudou; só `hooks`, `manager_updates` e o `generated_at` do `schema-metadata.json`.
- `AlvosIaData.json`, `schema-metadata.json` e `contatos.json` devolvidos ao HEAD (só `versao`, `generated_at` e `asset_version`). Allowlist: só `PaginasData.json`.
- `DemoWasmBundleTest`, `MinifyDerivadosReq286Test` e `Req388SentinelaCorTest`: 15/15.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

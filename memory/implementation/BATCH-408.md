---
id: "BATCH-408"
req: "REQ-398"
title: "Leitor de PDF acessível e cores de reserva"
status: "homologated-pending-human-check"
date: "2026-12-22"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-396-400-temas-onda-4"
base: "230be6545"
commit: "1f99cac62"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Leitor de PDF ganha nomes acessíveis e estado anunciado em qualquer lugar; no painel com tema ativo, contorno e foco legíveis. Sem color-mix, botão e véu deixam de ficar transparentes. Público, desligado e Original iguais à base na tela e na impressão."
---

# BATCH-408: REQ-398

Categoria C. Raiz: worktree `conn2flow-req373`. Provas só em fixture: o Core não tem rota que monte o leitor no painel. Sem Lab, sem pipeline e sem `assets:minify` (ficam com o Arquiteto de Execução).

Revisão independente: aprovado. Commits `1f99cac62` e, para os derivados, `2f1112bde`.

## Mudança

- `pdf-viewer.js`: `color-mix` só dentro de `@supports`; fora dele valem as reservas `rgba(255,255,255,.14)` e `.28`. Nomes pt-br e en (mesmo `window.gestor.language` de antes; sem ele, pt-br): grupo da barra, quatro botões, área das páginas; estado com `role="status"`, escrito só quando muda. Só com tema ativo dentro de `data-c2f-area-tema`: contorno de 1px (sombra interna) e foco na cor do texto da barra, foco na área das páginas, desabilitado a 70%.
- `controles.css` (só o véu): `--c2fc-pg-t-sobreposicao` passa a `var(--c2fc-veu-mistura, rgba(15, 23, 42, .6))`; a mistura é definida dentro de `@supports`. Valor calculado igual ao da base nos cinco estados de tema.
- `tests/Fixtures/req389/original.json`: duas linhas ajustadas à mão pela mudança proposital do véu (fixture do REQ-389, não é a linha de base da sentinela).
- Testes: `req398-leitor-pdf.spec.js`, `req398-leitor-pdf.fixture.js` (reutilizável para Claro e Escuro: `temaCss`, `tema`), `req398-leitor-pdf-acessivel.test.js`; `req395-leitor-pdf-tema.test.js` atualizado; referências da base em `tests/Fixtures/req398/` (CSS injetado do leitor e valor do véu).

Tamanho de `pdf-viewer.js` (LF, bruto / gzip): 13.790 / 4.416 para 16.900 / 5.378. O `.min.js` e o `controles.min.css` não foram regenerados.

## Contraste no painel com tema (antes / depois)

| Tema | Contorno x barra | Texto x botão (repouso / hover) | Foco x barra | Desabilitado |
| --- | --- | --- | --- | --- |
| Clássico | 1,53 / 10,98 | 7,17 / 4,80 | 10,98 | 2,98 / 4,69 |
| Projeto fictício | 1,52 / 16,83 | 11,02 / 6,80 | 16,83 | 3,68 / 6,59 |
| Escuro sintético | 1,34 / 15,70 | 11,72 / 8,55 | 15,70 | 2,56 / 5,21 |

Sem `color-mix` os mesmos limites passam. Véu sobre branco sem `color-mix`: base transparente (`#ffffff`), agora `#6f747f`.

## Provas

- E2E `req398`, `req395`, `req388`, `req389`, `req393`, `req394`: 152 aprovados, 4 pulados (2 de captura sem variável de ambiente, 2 do motor real sem `C2F_PDFJS_DIRS`).
- Motor real (cópia local, 2.16.105, com `C2F_PDFJS_DIRS`): 2 aprovados; `req398` + `req395` com ele, 80 aprovados. 3.11.174 ausente na máquina: não atestado.
- Cópia sem histórico git: `req398` + `req395` E2E, 78 aprovados e 2 pulados.
- Público, `="nao"`, desligado e Original: tela (repouso, hover, foco) e mídia `print` iguais à base em 1440 e 393; tolerância de 2 níveis (o serrilhado do canto oscila em 1).
- Contra a base: E2E `req398` 28 reprovados, 15 aprovados (os de igualdade), 2 pulados; Vitest `req398` 7 de 7 reprovados.
- `Req388SentinelaCorTest`: 3 testes, 0 falhas, base não renovada.
- Vitest completo, três execuções após as correções: 1.621 de 1.621 em duas e 1.620 em uma, além de uma quarta antes delas com 1.620. A falha é sempre `req393-editor-tema.test.js` ("aplica nos contêineres do editor..."), intermitente. Causa confirmada: o `happy-dom` 17.6.3 guarda o callback do `MutationObserver` em `WeakRef`; se o coletor de lixo roda entre as duas trocas de tema, a segunda não é entregue. Forçando a coleta numa cópia temporária do teste, a mesma falha (11 marcados em vez de 0) repete em 3 de 3; sem forçar, passa. Não depende deste lote.
- Correção posterior em `req393-editor-tema.test.js` (só o teste): referência forte ao callback enquanto o editor liga o observador. Com coleta forçada, antes 3 de 3 reprovam e depois 5 de 5 passam; 12 mutações de `html-editor.js`, reconstruídas das asserções (a lista do BATCH-403 não foi guardada), reprovam no teste corrigido.

## Revisão independente: achados e correções

Aprovado com ressalvas.

| Achado | Correção | Teste que falha sem ela |
| --- | --- | --- |
| B1: caminho de projeto privado no repositório | Removido; sem `C2F_PDFJS_DIRS` o motor real aparece como pulado, com o motivo | Busca pelo nome no lote: nenhuma ocorrência |
| B2: suíte dependia do histórico git | Teste do `controles.css` retirado (é prova do lote); referências versionadas em `tests/Fixtures/req398/` | Suíte verde em cópia sem `.git` |
| N1: sem `color-mix`, hover sumia em barra clara | Contorno interno de 2px no hover, com tema ativo; o foco segue por fora | E2E "hover visível" (2 casos) e Vitest |
| N2: foco caía no `body` ao desabilitar o botão focado | Vai ao outro botão de navegação ou à área das páginas (`tabindex="-1"` só enquanto focada); vale em todo lugar | E2E "foco na primeira e na última página" (2) e Vitest |
| N4: botões sem borda em cores forçadas | Borda de 1px em `forced-colors: active` (`GrayText` no desabilitado) | E2E "cores forçadas" (2) e Vitest |

A fixture `tests/Fixtures/req389/original.json` foi conferida e aceita pela revisão. N3 e N5 ficam só como limites (abaixo).

## Releitura: ressalva R1 e correções

- R1: `antes: true` usa o JavaScript atual nos dois lados, e as comparações não protegiam o quadro. Agora `tests/Fixtures/req398/quadros-base.json` guarda largura, altura e cores chapadas dos três quadros em 1440 e 393 (dublê, barra de rolagem fora da conta), gerados uma vez com o leitor anterior, na raiz da worktree: `git show 230be6545:gestor/assets/interface/pdf-viewer.js > <tmp>/viewer-base.js` e `node memory/raw/active/req398/gerar-quadros-base.mjs <tmp>/viewer-base.js`. Títulos ajustados ao que cada teste mede. As mutações "quadro com -1px" e "largura útil `width - 40`" reprovam nas duas larguras.
- A referência vale para o dublê; o PDF.js real é comparado só entre temas e público. Linux, Node 22 e CI não foram executados.
- R3: comentário do `focusPages` sem as barras invertidas.

## Dívidas e limites

- Fora da área com tema (público, desligado, Original): contorno do botão segue em 1,56:1 e desabilitado em 3,35:1; foco é o do navegador. Mantido para não mudar o visual.
- Texto do PDF continua só em canvas (sem camada de texto); caixa de erro sem `role="alert"`.
- Sem `color-mix` o véu usa a cor padrão, não a do tema. Simulado trocando a função por um nome inexistente; nenhum navegador antigo real.
- Impressão: só mídia `print` emulada; o leitor não tem regra de impressão nem download próprio.
- Cores forçadas só emuladas no Chromium.
- A área das páginas recebe o foco de reserva só quando o outro botão também está desabilitado (antes de o documento carregar ou sem paginação); fora do tema o anel dela pode ser cortado pelo contêiner.
- Em erro de carga com o foco na barra, `showError` limpa o leitor e o foco cai no `body`, como na base.
- N3 do parecer: `role="status"` também anuncia na carga inicial, em toda página pública com PDF, uma vez por leitor; não repete no zoom. Aceito como limite.
- N5 do parecer: no véu, a única diferença com `color-mix` ocorre se um projeto declarar `--c2fc-sobreposicao: initial`; o consumidor com reserva .55 passa a .6. Irrelevante na prática, registrado como limite.
- Sem tela real; homologação humana pendente.

## Reversão

Reverter o commit do lote e rodar `./c2f assets:minify`.

## Minificados finais e Lab (2026-12-22, REQ-396 e REQ-398)

- `./c2f assets:minify`: código 0, 4 derivados mais o manifesto; `MinifyDerivadosReq286Test` 2/2.
- E2E `req388`, `req389`, `req393` a `req396` e `req398` com os `.min.js` finais onde a suíte permite: 205 passam, 5 pulados. `req388`, `req389` e `req393` usam a fonte.
- `./c2f manager:update-all --target=conn2flow-v31-local`, sem `--skip-css`: código 0. Páginas, layouts, componentes, templates, variáveis e preferências sem diferença no banco.
- Os quatro `.min.js` e o `controles.css` servidos no Lab têm o conteúdo da árvore.
- Allowlist do Demo: 11 entradas renovadas. `DemoWasmBundleTest` acusa 1 falha enquanto `AlvosIaData.json`, `schema-metadata.json` e `contatos.json`, regravados pelo pipeline, não voltarem ao HEAD.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

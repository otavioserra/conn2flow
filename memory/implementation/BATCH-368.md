---
id: "BATCH-368"
title: "REQ-358 — URL limpa sem /distribuido/, carregando único no iframe distribuído, conexão utf8mb4 e filtro Idioma UI 3.0"
status: "pronto-para-homologacao-humana"
date: "2026-12-15"
author: "executor"
target_repo: "conn2flow"
req: "REQ-358"
topology: "dupla"
autonomy: "autonomo_monitorado"
paired_with:
  - "conn2flow-site:REQ-254"
summary_short: "Pai do distribuído com URL limpa /<slug>/ sem colisão (alias /distribuido/ mantido e corrigido), 1 só giro ao salvar, conexão MariaDB em utf8mb4 + migration idempotente de atualizacoes_choques, filtro Idioma com data-c2f-select e etapa de sequência sem pulo. Vitest 1024/1024, PHPUnit LF 2766/0, 2 Labs com saída 0, Chromium 1280/390 nos dois Labs."
---

# BATCH-368 — REQ-358 (polimento pós-homologação das Estações 1–2, Core)

Projeto `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow` (sem worktree), branch
`feat/req-358-polimento-distribuido-e-ui3` a partir da `main` `6230bb39`. Requisição: `memory/human-requests/req-358.md`.
Par: Site `REQ-254` / `BATCH-242` (worktree `conn2flow-site-req254`). Autonomia: autônomo monitorado. Destinos:
somente Labs locais (`conn2flow.local` e `distribuido-conn2flow.local`); sem merge, release, tag ou produção.

## Live Todo

- [x] 1.1 URL limpa no pai sem `/distribuido/` quando o slug não colide; alias antigo aceito e corrigido.
- [x] 1.2 Um só giro no iframe distribuído ao salvar.
- [x] 1.3 `utf8mb4` na conexão e migration idempotente de `atualizacoes_choques`.
- [x] 1.4 Filtro Idioma das listagens sem seta nativa (`data-c2f-select`).
- [x] Par da REQ-254: etapa de sequência (`advanceSequence`) sem pulo de rolagem.
- [x] `assets:minify`, allowlist do Demo, Vitest, PHPUnit LF, `manager:update-all` nos dois Labs, Chromium 1280/390.
- [ ] Homologação humana.

## Entregas

- **1.1 URL limpa.** `modulo_distribuido_moldura_atributos()` (`gestor/bibliotecas/modulo-distribuido-protocolo.php`)
  passa `data-distributed-shell` como a raiz do site quando `modulo_distribuido_colide($slug)` é falso e
  `<raiz>distribuido/` só na colisão. O pai escreve `/subscriptions-plans/editar/?id=…` no endereço (History API);
  F5, Voltar e nova aba reabrem a mesma tela. `/distribuido/<slug>/` segue aceito (`modulo_distribuido_rota_distribuida`
  já aceitava as duas formas) e é trocado pela URL limpa no primeiro relato do iframe.
- **1.2 Carregando único.** `gestor/assets/global/distributed-frame.js` (+ `.min.js`): o iframe esconde
  (`visibility: hidden`) o próprio `.c2fc-carregando.c2fc-pagina` enquanto o pai cobre a tela inteira e avisa
  `own: true`; o pai omite o próprio `.c2fc-giro` quando o iframe já mostra o dele (cobertura parcial). `pagehide`
  manda `own: false`.
- **1.3 utf8mb4.** Causa raiz reproduzida no MariaDB: conexão em `utf8` (3 bytes) recusa emoji mesmo em coluna
  `utf8mb4` (as colunas do Lab já eram `utf8mb4`). `gestor/bibliotecas/banco.php` passa a `mysqli_set_charset('utf8mb4')`
  com recuo para `utf8` se o servidor não aceitar. Migration `20261215120000_ensure_atualizacoes_choques_utf8mb4.php`
  confere `information_schema` e só converte a tabela quando preciso (`down()` vazio, DEC-136).
- **1.4 Filtro Idioma.** `interface-listar-tailwind` (pt-br/en) com `data-c2f-select="1" class="c2fc-campo-selecao"`;
  `components.json` 1.14 → 1.15.
- **Par REQ-254 (quiz).** `gestor/assets/interface/formulario.js` (+ `.min.js`, CRLF preservado), `advanceSequence`:
  só rola quando o topo da etapa nova sai da área útil (acima do `scroll-margin-top` ou abaixo da metade da janela) e
  foca o primeiro campo com `preventScroll`.
- `cli/demo-wasm.allowlist`: hashes LF renovados só dos arquivos de texto tocados.

## Commits

| Commit | Conteúdo |
|---|---|
| `6e88a446` | 1.1 a 1.4, testes PHP/JS, intake `req-358.md` e `CURRENT.md`, allowlist |
| `e45c2bc3` | `advanceSequence` sem pulo de rolagem (par da Site REQ-254) e testes |
| `5697094f` | Derivados reais do pipeline (`assets:minify` e `manager:update-all`); ruído só de fim de linha descartado |
| este recibo | `BATCH-368.md`, `BATCH-INDEX.md`, memória de execução |

## Validação

- **Vitest completo:** 99 arquivos, 1024/1024 (estado final). Novos: `req358-distribuido-url-limpa-loading-unico.test.js`
  (URL limpa, F5/Voltar, alias corrigido, colisão mantém `/distribuido/`, 1 giro no pai/iframe/soma, filtro Idioma) e
  bloco "REQ-358 advanceSequence scroll" em `formulario.sequence-req349.test.js`; `req354-distribuido-url-reentrada`
  ajustado ao campo `own`.
- **PHPUnit LF (`ssh lab`, `~/c2f-lf-baseline/conn2flow`):** `e45c2bc3` → 2766 testes, 30571 asserções, 0 falhas,
  6 pulados. Novos: `ChoquesUtf8mb4Req358Test`, asserções de alias em `ModuloDistribuidoNavegacaoReq338Test`.
- **`./c2f assets:minify`:** 0 falhas.
- **`./c2f manager:update-all`:** `conn2flow-site-local` saída 0 (54 s; aviso conhecido "DocumentRoot não informado"
  no passo dist local); `conn2flow-site-distribuido-lab` saída 0 (10 s); migration `20261215120000` aplicada nos dois.
- **Emoji nos dois Labs** (conexão do gestor, tabela `TEMPORARY … LIKE atualizacoes_choques`): charset `utf8mb4`,
  gravação e leitura idênticas, `F09F8EAF` presente.
- **Chromium 1280/390** (roteiro no Site: `conn2flow-site/memory/validation/req254-req358-browser.cjs`, evidência
  `req254-req358-browser.json`): no Lab distribuído, `/subscriptions-plans/` e `/subscriptions-plans/editar/?id=…` sem
  `/distribuido/`; F5 na mesma URL, Voltar para a lista, nova aba abrindo a edição, alias `/distribuido/subscriptions-plans/`
  corrigido; salvar com amostra a cada ~15 ms contando todo `.c2fc-giro` visível no pai e no iframe: máximo 1.
  Filtro Idioma com casca `.c2fc-select` e nativo escondido (iframe do distribuído e `/checkouts/` do Central).

## Observações para a homologação

- Depois do salvar, o giro do pai (~1,1 s) passa a vez à cobertura da pré-visualização do plano
  (`subscriptions-plans-preview-dimmer`, módulo do Site, ~1 s). Em 3 medições a ~25 ms nunca houve os dois ao mesmo
  tempo; uma captura de tela pegou o esmaecer do pai junto. É o carregamento do cartão, não da página.
- Lab: sob navegação rápida, o Central às vezes devolve 503 em `/_distributed/run/…` ("Sem resposta da instalação
  distribuída" / cURL "Could not resolve host" no `php-error.log`). Limite do ambiente; com o Lab ocioso o bloco
  passou 2/2. Protocolo de chamada não tocado por esta REQ.
- O Core não troca de aba quando um campo obrigatório inválido está numa aba escondida (ex.: `brand_name` na primeira
  aba do `subscriptions-config`). Fica como candidato a ajuste futuro de `controles.js`.

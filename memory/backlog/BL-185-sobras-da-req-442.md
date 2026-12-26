---
id: "BL-185"
title: "Sobras da REQ-442"
status: "IN-DISCUSSION"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
summary_short: "Sobras de admin-atualizacoes, admin-cron, documentação e governança da memória registradas no BATCH-452."
---

# BL-185 — Sobras da REQ-442

- **Tipo**: Sobras de lote
- **Status**: IN-DISCUSSION (rascunho, não promovido)
- **Origem**: Core REQ-442 / BATCH-452, 2026-12-26

## `admin-atualizacoes`

- "Mesclar" um JS ou CSS não republica a pasta `dist` publicada: `atualizacoes_choques_exige_dist()`, em `gestor/bibliotecas/atualizacoes-choques.php`, só aceita `sobrescrever`. Cuidado com o `.min.js`, que é o arquivo servido.
- Imagens e fontes sobrescritas em `assets/` também não republicam.
- Depois de falha de publicação, "Manter" resolve o choque sem publicar (só a mensagem foi ajustada).
- A API (`gestor/controladores/api/api.php:1492`) responde 422 "Resolução recusada" embora o arquivo já tenha sido trocado. Expor `dist_falhou`.
- No lote com falha parcial, a lista e o selo não recarregam (`admin-atualizacoes.js:117`).
- Cada clique confere todos os assets (470 arquivos, 3,5 a 8,3 s medidos em disco lento) e o painel não usa a trava de deploy.
- Em `reference/modules/admin-atualizacoes.md`, a frase "mostra os últimos 50 registros" está defasada (a tela tem paginação).

## `admin-cron`

- O botão "Sincronizar" marca `status='D'` nas tarefas de módulo que somem do disco, sem confirmação. Parece contrariar a DEC-136.
- Campos de `UPDATE` deixados por um callback que lança exceção entram na gravação do cron (`gestor/bibliotecas/cron.php:352`); a correção é de uma linha (limpar antes de gravar). Anterior à onda.
- Tarefa que executou mas não conseguiu gravar o resultado pode rodar de novo no próximo tick (corrigir exige reconectar antes do `UPDATE`).

## SQLite

- A primeira abertura simultânea de um banco novo pode falhar com `database is locked` no `PRAGMA journal_mode = WAL` (`gestor/bibliotecas/banco-sqlite.php:16`), apesar do `busy_timeout`. Anterior à onda.

## Testes

- `DocsBuildReq178Test` falha isolado (lista de `require_once` sem `SddSource`); `req385-convite.spec.js:145` é instável; a prova de `GET_LOCK` de `CronProcessosReq442Test` não roda no CI de release (pula sem `CONN2FLOW_DB_*`); `regressao.py` não descobre esse teste sozinho.

## Documentação

- `docs:extract --all --check` ainda acusa blocos defasados em outras páginas.
- `comunicacao.md` tem 18 funções sem explicação no texto e não explica a retenção de mensagens de teste da REQ-407.
- `deploy-a-project.md` ficou com `verified_at` antigo.

## Memória e governança

- A pasta `memory/human-requests/sistema/` (inclui `passkeys/req-384.md`, alvo de link do BL-114) existe só na árvore principal `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, sem rastreio, e não foi trazida nesta onda.
- O `mdd req preflight` não tem forma de conferir caminho gerado em runtime: a pasta publicada foi escrita como `<instalacao>/public_html/dist/`, que o verificador marca como `dynamic` e não confere.
- Os tetos de 10 itens correntes já estavam estourados antes do lote (105 `req-*.md` e 155 `BATCH-*.md` na raiz, `CURRENT.md` com 14 marcadores).
- O `BL-053` do Modo Demo não tem linha própria no `BACKLOG-INDEX.md`.
- A memória `04` do Core está em 293 linhas e a do Site em 295 (poda como lote próprio).

## Anomalias observadas no Lab dev1 (nenhuma causada pela onda)

- Site, `host-manager-atualizacao`: `E_WARNING` a cada tick, porque `/tmp/c2f-host-manager-update-worker.lock` dá "Permission denied" (arquivo do usuário `admin` desde 18/12; nos logs desde 21/12, 59 vezes no dia antes do deploy). A tarefa grava `sucesso` com `{"status":"locked"}`: pelo log ela nunca consegue a trava no dev1 e o status esconde isso. É sobra do Site.
- Medição visual: 1 de 74 mudou. Em `pages_index_search`, dois cartões vizinhos trocaram de altura sem mudança de estilo (hipótese não confirmada: ordem instável entre itens empatados).
- As duas páginas `instalacao-sucesso` (pt-br e en) são recriadas em toda atualização do Core (já no BL-172); `css:audit` não roda dentro do servidor (BL-180).
- Integração: `resources:sync --skip-css` deixa o manifesto do Tailwind defasado quando um PHP de módulo que é fonte do Tailwind muda, mesmo sem mudança de classe.

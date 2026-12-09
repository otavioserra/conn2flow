---
id: "BL-066"
title: "Atualizador CLI: executar etapa de banco (atualizacoes-banco-de-dados.php) sempre em subprocesso isolado"
status: "OPEN"
priority: "P1"
date: "2026-12-09"
author: "architect"
origin: "REQ-344 / BATCH-353 (atualização 3.1.4 -> 3.1.6 no beta.conn2flow.com e dev.snapphoton.com)"
target_repo: "conn2flow"
---

# BL-066 — Atualizador CLI: etapa de banco em subprocesso isolado

## Problema observado (BATCH-353, 2026-12-09)

Ao atualizar `beta.conn2flow.com` e `dev.snapphoton.com` da `gestor-v3.1.4` para a `gestor-v3.1.6` via `atualizacoes-sistema.php --domain=... --tag=gestor-v3.1.6 --backup`:

- Os arquivos da nova versão foram copiados corretamente.
- Porém, como o processo PHP em execução já tinha carregado a versão antiga (3.1.4) de `db-data.php` em memória, o `require_once` do novo `atualizacoes-banco-de-dados.php` falhou com `Fatal error: Call to undefined function db_data_prepare_row()` (função introduzida na 3.1.5) e disparou rollback da etapa de banco.
- Rodar `SERVER_NAME=<domínio> php atualizacoes-banco-de-dados.php --debug --log-diff` em um **processo PHP novo** logo em seguida concluiu com `exit=0` nos dois ambientes.
- Agravante pré-existente (`BATCH-349`): o registro em `atualizacoes_execucoes` ainda registra `MySQL server has gone away` ao final de execuções longas.
- Achado complementar (`lumix REQ-188 / BATCH-336`, 2026-12-09, em `snapphoton.com`): ao gravar o diff de `db/data/PromptsIaData.json` em `atualizacoes_choques.diff`, o atualizador disparou `Incorrect string value` em um emoji — a coluna é `utf8mb4`, mas a conexão MySQLi do Core ainda abre em `utf8` (3 bytes). Incluir ajuste de charset `utf8mb4` na conexão do atualizador.

## Proposta de solução

1. Em `atualizacoes-sistema.php` (e no orquestrador de atualização pelo painel, se compartilhar o fluxo), executar a etapa de sincronização de banco (`atualizacoes-banco-de-dados.php`) **sempre em um subprocesso PHP novo** (`proc_open` / `exec` com `PHP_BINARY` e `SERVER_NAME` explícito) após a cópia dos arquivos, garantindo que o runtime carregue 100% das bibliotecas da versão recém-instalada.
2. Como defesa adicional, garantir reconexão/ping antes do update final em `atualizacoes_execucoes` para eliminar `MySQL server has gone away`.
3. Cobrir com teste automatizado simulando assinatura/função nova entre versão instalada e versão alvo.

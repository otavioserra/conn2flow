---
id: "BL-167"
title: "Dois testes falham quando rodados isolados"
status: "BACKLOG"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "DocsBuildReq178Test e ChoquesUtf8mb4Req358Test não carregam as próprias classes quando rodam sozinhos."
---

# BL-167 — Dois testes falham quando rodados isolados

Rodados sozinhos em 24/12, no Windows (PHP 8.5.8):

- `tests/Unit/PHP/DocsBuildReq178Test.php`: 6 erros em 11 testes, entre eles `Class "Conn2Flow\Cli\Support\Docs\SddSource" not found`;
- `tests/Unit/PHP/ChoquesUtf8mb4Req358Test.php`: 1 erro em 2, `Class "Phinx\Migration\AbstractMigration" not found`.

Os dois dependem de algo carregado por outros testes. A apuração da onda indica que também falham na base; isso não foi repetido aqui.

Origem: Onda 9 de Temas ([BATCH-440](../../implementation/BATCH-440.md)).

## Próxima ação

Cada teste passa a carregar o que usa.

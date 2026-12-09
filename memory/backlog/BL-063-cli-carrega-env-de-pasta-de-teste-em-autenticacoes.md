---
id: "BL-063"
title: "Atualizador de banco por SSH carrega o .env de uma pasta de teste em autenticacoes/"
status: "RESOLVED"
resolved_by: "REQ-344 / BATCH-353 (gestor-v3.1.6, commits d23bccc4 e b259866c)"
date: "2026-12-09"
author: "executor"
target_repo: "conn2flow"
---

# BL-063 — CLI pega o `.env` errado quando `autenticacoes/` tem pastas de teste

## O que aconteceu (09/12, Lab `snapphoton.local`)

`./c2f manager:update-all --target=snapphoton-local --transport=ssh --skip-css` (e `project:update-all snapphoton-local`) falharam na etapa de banco:

```
Falha ao executar migrações via API: ... SQLSTATE[HY000] [1045] Access denied for user ''@'localhost' (using password: NO)
```

## Causa

- Por SSH, `updates-manager-database.sh` roda `atualizacoes-banco-de-dados.php` em CLI, sem `SERVER_NAME`. O `config.php` usa `localhost` e, sem `autenticacoes/localhost/`, carrega o `.env` da **primeira pasta** de `autenticacoes/` em ordem alfabética.
- No `snapphoton.local` existem pastas de teste deixadas pelas REQs 330–333 (de 03 a 05/12): `req330-local-probe.invalid`, `req331-browser.invalid`, `req332-host-fixture.invalid`, `req333-demo.invalid` e `req333-panel.invalid`. A `req331-browser.invalid/.env` não tem `DB_*` e vem antes de `snapphoton.local/`, então o `$_BANCO` fica vazio.
- Contorno usado no Lab, sem apagar nada (DEC-136): rodar o mesmo atualizador como `snapphoton` com `SERVER_NAME=snapphoton.local php controladores/atualizacoes/atualizacoes-banco-de-dados.php --debug --log-diff`. Terminou com sucesso.

## Proposta

1. `updates-manager-database.sh` (e os demais runners por SSH) exporta `SERVER_NAME=<domínio do projeto>` antes do PHP. O domínio vem de `url` em `environment.json`.
2. O fallback do `config.php` ignora pastas `*.invalid` e prefere uma pasta cujo `.env` tenha `DB_DATABASE`.
3. Os testes das REQs 330–333 limpam as pastas que criam em `autenticacoes/`. Retirar as pastas atuais do Lab só com confirmação do operador.

---
id: "BL-165"
title: "Aviso Undefined array key es no admin-paginas"
status: "BACKLOG"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Num idioma sem entrada em resources do módulo, o PHP avisa chave indefinida ao montar o seletor de tipo."
---

# BL-165 — Aviso Undefined array key es no admin-paginas

`gestor/modulos/admin-paginas/admin-paginas.php`, linha 278: `$modulo['resources'][$_GESTOR['linguagem-codigo']]['selectDadosTipo']` não tem reserva; com o idioma `es` sai `Undefined array key "es"`. A mesma expressão está nas linhas 838 e 1234.

Origem: Onda 9 de Temas ([BATCH-440](../../implementation/BATCH-440.md)).

## Próxima ação

Usar o idioma de reserva nos três pontos e testar com um idioma sem entrada.

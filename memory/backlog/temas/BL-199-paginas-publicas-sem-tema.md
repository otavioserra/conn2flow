---
id: "BL-199"
title: "Páginas públicas fora do layout de acesso ainda sem tema (404, cookies obrigatórios, manutenção)"
status: "BACKLOG"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Com a aparência do acesso público ligada e o visitante no Escuro, o 404, o aviso de cookies e a manutenção continuam claros."
---

# BL-199 — Páginas públicas fora do layout de acesso ainda sem tema (404, cookies obrigatórios, manutenção)

Registrado em 2026-12-27, sem implementação. Origem: [REQ-445](../../human-requests/req-445.md) / [BATCH-455](../../implementation/BATCH-455.md). Não é executável sem promoção humana.

## Contexto

- Página não encontrada (404) e aviso de cookies obrigatórios usam o layout legado `layout-pagina-sem-permissao`, sem a marca de aparências nem o seletor.
- A manutenção tem HTML e cores próprios em `gestor/bibliotecas/manutencao.php`.

## Proposta

Levar o 404 e o aviso de cookies ao layout de acesso, ou marcar o layout legado como compatível. Na manutenção, usar `aparencia_recusa_html()`, que devolve o HTML como veio quando não há tema ou quando algo falha, inclusive o banco.

## Cuidados

A manutenção precisa funcionar com o banco indisponível. Códigos HTTP e cabeçalhos não mudam.

## Aceite

- [ ] As três páginas legíveis no Claro e no Escuro, em 390 px e 1280 px.
- [ ] Com o recurso desligado, no Original ou com cookie inválido, saída idêntica à atual.

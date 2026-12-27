---
id: "BL-197"
title: "Teste intermitente do convite e teste da Meta no OAuth"
status: "backlog"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Investigar a falha isolada no teste da página do convite e cobrir a troca do aplicativo OAuth da Meta."
---

# BL-197 — Teste intermitente do convite e teste da Meta no OAuth

- `CadastroConviteEscritorRealReq385Test::testPaginaDoConviteTemCabecalhosProtegidosENaoTrazOSegredo` falhou uma vez na cópia do revisor, sem mensagem guardada; depois passou 15 de 15 vezes. Causa desconhecida.
- A troca do aplicativo OAuth com o nome da chave tem teste para Google; a Meta usa o mesmo código, sem teste próprio.

Origem: Core [REQ-444](../../human-requests/req-444.md) / [BATCH-454](../../implementation/BATCH-454.md), a partir do [BL-116](BL-116-sistema.md).

Sobra da validação e da revisão independente. Backlog não é executável sem promoção humana.

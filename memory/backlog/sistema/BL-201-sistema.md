---
id: "BL-201"
title: "Banco inacessível: a requisição morre em erro fatal antes da recusa"
status: "BACKLOG"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Com o banco inacessível, a resolução do domínio primário derruba a requisição antes de chegar à recusa."
---

# BL-201 — Banco inacessível: a requisição morre em erro fatal antes da recusa

Registrado em 2026-12-27, sem implementação. Origem: [REQ-445](../../human-requests/req-445.md) / [BATCH-455](../../implementation/BATCH-455.md). Não é executável sem promoção humana.

## Fato

Com o banco inacessível, a requisição morre em erro fatal antes de chegar à recusa (`gestor/config.php`, perto da linha 481: `gestor_dominio_primario` leva aos hooks, que consultam o banco). O comportamento é anterior à REQ-445 e igual com e sem a mudança: 2,0 s com a porta fechada e 5,0 s com o host sem resposta.

## Próxima ação

Decidir o que a requisição deve responder sem banco e tratar a falha antes do erro fatal. Relacionado: [BL-199](../temas/BL-199-paginas-publicas-sem-tema.md), pela página de manutenção.

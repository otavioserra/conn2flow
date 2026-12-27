---
id: "BL-196"
title: "Contagem no vinculo-revogado e evento sob trava após ROLLBACK"
status: "backlog"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Informar chaves e sessões revogadas no evento de vínculo, identificar a sessão encerrada e evitar registro de ação desfeita por ROLLBACK."
---

# BL-196 — Contagem no vinculo-revogado e evento sob trava após ROLLBACK

- **B5**: o evento `vinculo-revogado` não diz quantas chaves e sessões caíram.
- **B4**: o evento enfileirado sob trava é gravado no fim da requisição mesmo depois de um `ROLLBACK`. Não há chamador atual nessa situação; o limite está em comentário no código.
- **Achado no dev1 (27/12/2026)**: o evento `sessao-encerrada` sai sem `recurso_id`, então não dá para saber qual sessão foi encerrada. O identificador a gravar não pode ser o token da sessão nem outro segredo.

Origem: Core [REQ-444](../../human-requests/req-444.md) / [BATCH-454](../../implementation/BATCH-454.md), a partir do [BL-116](BL-116-sistema.md).

Sobra da revisão independente; risco baixo. Backlog não é executável sem promoção humana.

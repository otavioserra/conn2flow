---
id: "BL-195"
title: "Senha e reativação de conta do nativo reduzido por delegado que o cobre"
status: "backlog"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Exigir a regra de concessão da auditoria também na troca de senha e na reativação de conta do perfil nativo reduzido."
---

# BL-195 — Senha e reativação de conta do nativo reduzido por delegado que o cobre

Um delegado que cobre o perfil `administradores` reduzido pode trocar a senha, ou reativar, uma conta desse nativo. Isso já era possível antes da REQ-444; o novo é que essa conta agora lê a auditoria.

Correção sugerida pela revisão: aplicar a exigência de `autoridade_auditoria_concede($operador, true)` a `credencial` e `situacao`.

Nota: por SQL direto, passar a permissão do nativo para o perfil do delegado (renomeação) deu `OK`, mas a tela exige identificador livre e não foi achado uso real.

Origem: Core [REQ-444](../../human-requests/req-444.md) / [BATCH-454](../../implementation/BATCH-454.md), a partir do [BL-116](BL-116-sistema.md).

Sobra da revisão independente; risco baixo. Backlog não é executável sem promoção humana.

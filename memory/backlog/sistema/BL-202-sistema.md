---
id: "BL-202"
title: "Login responde senha inválida quando falta memória para o Argon2"
status: "BACKLOG"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Sem memória, password_verify devolve falso sem erro, e o login trata como senha errada."
---

# BL-202 — Login responde senha inválida quando falta memória para o Argon2

Registrado em 2026-12-27, sem implementação. Origem: [REQ-445](../../human-requests/req-445.md) / [BATCH-455](../../implementation/BATCH-455.md). Não é executável sem promoção humana.

## Fato

Quando falta memória para o Argon2, `password_verify` devolve falso sem erro, e o login responde "senha inválida". Reproduzido no Lab com limite de memória por `ulimit`. É a causa provável, não provada, da falha isolada do `req399-servidor` na regressão no Windows.

## Próxima ação

Distinguir falha do cálculo de senha errada (conferir memória ou o resultado de um hash de controle), registrar no log e não contar como tentativa errada do usuário.

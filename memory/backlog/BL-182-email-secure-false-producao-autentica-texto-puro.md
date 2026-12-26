---
id: "BL-182"
title: "E-mail: EMAIL_SECURE=false em produção pode autenticar em texto puro"
status: "IN-DISCUSSION"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
summary_short: "Com EMAIL_SECURE=false, porta 587 e produção, o STARTTLS é oportunista e o PHPMailer pode autenticar em texto puro."
---

# BL-182 — E-mail: `EMAIL_SECURE=false` em produção pode autenticar em texto puro

- **Tipo**: Segurança
- **Status**: IN-DISCUSSION (rascunho, não promovido)
- **Severidade sugerida**: ALTA
- **Origem**: Core REQ-442 / BATCH-452, 2026-12-26
- **Componentes**: `gestor/bibliotecas/comunicacao.php`, `gestor/bibliotecas/comunicacao-fila.php`

## Contexto observado

1. Em `gestor/bibliotecas/comunicacao.php:682-685` (modo `auto`, escolhido por `false`), porta diferente da 465 usa STARTTLS oportunista. Na linha 714, a recusa em produção cobre só `none`.
2. Com `false`, porta 587 e ambiente de produção, se o servidor não anunciar STARTTLS, ou se alguém na rede remover o anúncio, o PHPMailer autentica em texto puro.
3. Vem da REQ-355 (pendência já anotada no BATCH-365). A revisão independente da REQ-442 reproduziu com mailer simulado.

## Proposta

Em produção, tratar `auto` fora da porta 465 como STARTTLS obrigatório, ou recusar o envio.

- **Risco**: interrompe instalações com relay sem TLS.
- **Decisão**: do Master.

## Divergências entre o texto promovido na REQ-442 e o contrato mantido

- `false` ou vazio não desligam a criptografia. Quem desliga é `none`, recusado em produção.
- Os anexos temporários são apagados no estado final do despacho, não no `catch`.

## Caminhos em que o anexo temporário fica no disco

Hoje nenhum código do Core passa `tmpCaminho`.

- Reserva expirada que esgota as tentativas (`gestor/bibliotecas/comunicacao-fila.php:717`).
- Chave de idempotência repetida (`gestor/bibliotecas/comunicacao-fila.php:327` e `:403`). Apagar direto é arriscado se o caminho for o mesmo da primeira mensagem.
- E-mail desativado (`gestor/bibliotecas/comunicacao.php:835`).

---
title: "API de módulos distribuídos"
description: "Canal HMAC entre instalação central e distribuída."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/controladores/api/api-module-central.php
  - gestor/controladores/api/api-module-distributed.php
  - gestor/bibliotecas/modulo-distribuido.php
verified_at: 7dce22e9
---

# API de módulos distribuídos

Um módulo distribuído tem o painel numa instalação central e executa no site do cliente. Esta rota é o canal entre as duas instalações: a central pede operações ao site do cliente, e o site do cliente pede à central renovação de sessão, permissão e estado da conta. Você não chama estas rotas à mão; quem as usa é a [biblioteca do módulo distribuído](../libraries/modulo-distribuido.md), que assina cada mensagem.

O roteador aceita `/_api/modulo-distribuido/{slug}/{acao}` e a variante `/_api/v1/modulo-distribuido/{slug}/{acao}`. Não há bearer OAuth: cada handler confere a assinatura HMAC do corpo no cabeçalho `X-C2F-Signature`, com o segredo do canal (ou da instalação cadastrada, identificada por `app_id`), e, quando há sessão aberta, o cabeçalho `X-C2F-Session`. Corpo compactado com gzip é aceito até 8 MB descompactado; a assinatura vale sobre o JSON descompactado.

| Lado | Ações |
|---|---|
| Central | `estado`, `exchange`, `iframe-ticket`, `portal-ticket`, `refresh`, `permissao` |
| Site do cliente | `ping`, `db`, `rotina` |
| Os dois | `abrir` e `confirmar` (abertura de sessão): vão à central quando a instalação não tem `app-id` configurado e ao site do cliente quando tem |

`db` executa no banco local do cliente a operação empacotada pela central; `rotina` roda uma rotina local do módulo. Assinatura inválida retorna 401; instalação desconhecida, desativada ou sem o módulo, 403; ação que o lado não atende, 404. Não envie credenciais nem SQL avulso por este canal.

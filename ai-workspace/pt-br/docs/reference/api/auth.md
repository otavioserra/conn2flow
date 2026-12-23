---
title: "API de autenticação"
description: "Login móvel, logout, usuário atual e módulos disponíveis."
section: reference
sources:
  - gestor/controladores/api/api-auth.php
  - gestor/controladores/api/api.php
verified_at: b1a69317
---

# API de autenticação

`api-auth.php` despacha cinco subrotas de `/_api/auth/`. `login` recebe POST JSON com `usuario` e `senha`. Credenciais ausentes retornam 400; inválidas, 401; limitação de tentativas ou sessões, 429. No sucesso, emite tokens OAuth2 e dados do usuário/perfil. O controle de tentativas grava cache em disco sob logs da API.

`logout` exige POST e bearer token. Revoga o access token atual e aceita `refresh_token` opcional no corpo. `me` (normalmente GET; o handler aceita outros métodos) devolve o usuário e perfil do token. `modules` (normalmente GET; o handler aceita outros métodos) monta grupos e módulos segundo as permissões do perfil, no idioma resolvido pelo handler.

Envie `Authorization: Bearer <token>` nas rotas autenticadas. Tokens inválidos ou usuários inativos retornam 401. A resposta segue o [envelope da API](index.md). O escopo do token é conferido em toda rota (REQ-356): faltando, a resposta é 403 com a mensagem `api-crud-escopo-insuficiente` e o escopo exigido em `details.necessario`. Token enviado na URL (`?access_token=`, `?token=`, valor `c2f_pat_…`) é recusado com 400, sem validação nem registro do valor. Veja a [biblioteca OAuth2](../libraries/oauth2.md).

## Exemplo: entrar e usar o token

Este é o fluxo de um aplicativo que fala com o painel: primeiro troca login e senha por um token, depois usa o token nas chamadas seguintes. O campo `usuario` aceita o nome de usuário ou o e-mail:

```bash
curl -s -X POST https://seu-dominio/_api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"usuario": "admin@seu-dominio", "senha": "sua-senha"}'
```

No sucesso, a resposta traz o token de acesso, o token de renovação e os dados do usuário com o perfil resolvido. `token_type` é sempre `Bearer`; `expires_in` vem da configuração do OAuth2:

```json
{
    "status": "success",
    "message": "Login realizado com sucesso",
    "timestamp": "2026-12-12T10:00:00-03:00",
    "data": {
        "token": "<access token>",
        "refresh_token": "<refresh token>",
        "expires_in": "<validade>",
        "token_type": "Bearer",
        "user": {
            "id": 1,
            "usuario": "admin",
            "nome": "Administrador",
            "email": "admin@seu-dominio",
            "perfil_id": "<id do perfil>",
            "perfil_nome": "<nome do perfil>"
        }
    }
}
```

Guarde o `token` e envie-o no cabeçalho das próximas chamadas, como nesta consulta ao usuário atual:

```bash
curl -s https://seu-dominio/_api/auth/me -H "Authorization: Bearer <access token>"
```

## Segundo fator

Quando a conta exige segundo fator (ativado nela, ou `AUTH_2FA_REQUIRED=true` na instalação), o `login` com a senha certa responde 401 sem token e abre um desafio em `details`:

```json
{
    "status": "error",
    "message": "Digite o código de verificação para concluir a entrada.",
    "details": {
        "code": "two_factor_required",
        "challenge": "<desafio>",
        "method": "app",
        "expires_in": 300,
        "attempts_left": 5
    }
}
```

`method` é `app` ou `email`; no e-mail, `code_sent` diz se o código foi enviado. Conclua a entrada com `login-2fa`, que no sucesso devolve o mesmo corpo do `login`:

```bash
curl -s -X POST https://seu-dominio/_api/auth/login-2fa \
  -H "Content-Type: application/json" \
  -d '{"challenge": "<desafio>", "code": "012345"}'
```

`code` aceita o código do aplicativo, do e-mail ou de recuperação e precisa ser **texto**: um número JSON perderia os zeros à esquerda e é recusado com 400. O desafio vale 5 minutos, é de uso único e só o mais recente da conta funciona. As tentativas seguem `AUTH_2FA_MAX_ATTEMPTS`.

| HTTP | `details.code` | O que fazer |
|---|---|---|
| 400 | `two_factor_fields_required` | enviar `challenge` e `code` como texto |
| 401 | `two_factor_code_invalid` | tentar de novo; `attempts_left` traz o que resta |
| 401 | `two_factor_code_used` | o código do aplicativo está certo, mas já foi usado: esperar o próximo e tentar de novo, com o mesmo desafio; `attempts_left` traz o que resta |
| 401 | `two_factor_challenge_invalid` | desafio vencido, usado, substituído ou esgotado: refazer o `login` |
| 403 | `two_factor_setup_required` | a instalação exige e a conta não configurou: entrar pelo navegador |
| 429 | `two_factor_throttled` | 10 códigos errados em 15 minutos na conta: aguardar |
| 503 | `two_factor_unavailable` ou `session_unavailable` | falha no servidor: tentar mais tarde |

A renovação recusa a sessão aberta só com senha quando a conta passa a exigir segundo fator; o aplicativo deve refazer o `login`.

## Erros do login

Os erros seguem o envelope de erro: login sem `usuario` ou `senha` responde 400 (`Usuário e senha são obrigatórios.`), credenciais erradas ou conta inativa respondem 401 com a mesma mensagem (`Usuário ou senha inválidos.`, para não revelar se a conta existe) e tentativas demais respondem 429. Se o servidor não conseguir contar as tentativas, `login` e `login-2fa` respondem 503 com `session_unavailable`; o log do servidor cita a pasta de registro a conferir (permissão de escrita e espaço em disco). Um método diferente de POST no `login` responde 405.

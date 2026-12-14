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

`api-auth.php` despacha quatro subrotas de `/_api/auth/`. `login` recebe POST JSON com `usuario` e `senha`. Credenciais ausentes retornam 400; inválidas, 401; limitação de tentativas ou sessões, 429. No sucesso, emite tokens OAuth2 e dados do usuário/perfil. O controle de tentativas grava cache em disco sob logs da API.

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

Os erros seguem o envelope de erro: login sem `usuario` ou `senha` responde 400 (`Usuário e senha são obrigatórios.`), credenciais erradas ou conta inativa respondem 401 com a mesma mensagem (`Usuário ou senha inválidos.`, para não revelar se a conta existe) e tentativas demais respondem 429. Um método diferente de POST no `login` responde 405.

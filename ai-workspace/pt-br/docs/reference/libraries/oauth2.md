---
title: "Biblioteca oauth2.php"
label: "Tokens da API (OAuth2)"
description: "Servidor de tokens da API do Gestor: access e refresh tokens assinados com a chave RSA, limite por usuário, validação do Bearer e renovação."
section: reference
order: 240
sources:
  - gestor/bibliotecas/oauth2.php
  - gestor/controladores/api/api.php
  - gestor/controladores/api/api-auth.php
verified_at: b1a69317
---

# Biblioteca `oauth2.php`

Emite e valida os tokens com que sistemas externos chamam a API do Gestor (`_api/…`). Não é o login social ([oauth.php](oauth.md)).

## Tokens

`oauth2_gerar_token_client_credentials(['id_usuarios' => …, 'grant_type' => 'client_credentials', 'scope' => …])` recebe um usuário **já autenticado** e devolve:

```json
{ "access_token": "…", "token_type": "Bearer", "expires_in": 3600, "refresh_token": "…", "scope": "read" }
```

- Os dois tokens usam o formato JWT do Gestor, assinados com a **chave RSA privada** do site (`chaves/gestor/privada.key`, via `autenticacao_gerar_jwt_chave_privada()`).
- Cada um tem um `pubID` aleatório, gravado em `oauth2_tokens` com o HMAC `USUARIO_HASH_PASSWORD`, IP, User-Agent e validade. Revogar um token é apagar a linha.
- Validade: `oauth2.token-expiration` (3600 s) e `oauth2.refresh-token-expiration` (30 dias), de `$_CONFIG`.
- Um usuário tem no máximo `oauth2.maximo-tokens-usuario` (5) access tokens ativos: o mais antigo é revogado (`oauth2_fifo_ids_para_revogar()`).
- Toda emissão apaga antes os tokens vencidos de todos os usuários (`oauth2_limpar_tokens_expirados()`).

## Validar e renovar

- `oauth2_autorizar_requisicao()` lê `Authorization: Bearer <token>` e chama `oauth2_validar_token()`, que confere a assinatura com a chave pública, o `pubID` e o HMAC no banco, o tipo `access`, a validade e se o usuário está ativo. Devolve `id_usuarios`, `nome`, `email`, `usuario`, `id_usuarios_perfis` e `scope`, ou `false`.
- `oauth2_renovar_token(['refresh_token' => …])` valida o refresh token, **apaga-o** (uso único) e emite um par novo. O access token anterior continua válido até vencer. O escopo e o canal do par novo saem das claims do próprio refresh (um `scope` passado pelo chamador não é lido); a recusa acontece antes de apagar o token.
- Cada emissor marca o token com a claim `oauth_canal` (`mobile`, `distribuido` ou `legado`; sem a claim vale `legado`). As regras ficam em `gestor/bibliotecas/oauth-canais.php`. Token `distributed` só renova pela rota HMAC da instalação.
- O fluxo antigo (canal `legado`) foi encerrado: emissão, renovação e uso são recusados, sem chave para reabrir. Ficam os canais do app e do distribuído. Veja o [guia de troca por chave de API](../../guides/replace-oauth-with-pat.md).

> [!WARNING]
> Desde a REQ-356 a API confere o escopo em toda rota `/_api/*` (`usuario_api_escopos_efetivos()`). O `scope` de um token OAuth 2.0 é **mapeado**, não confiado: sessão do app (`mobile`) e canal distribuído valem `read` + `write`; os demais tokens OAuth valem o conjunto legado (`read`, `write`, `deploy`), e nenhum token OAuth recebe `mcp:*`, mesmo pedindo. O `iss` vem do cabeçalho `Host` da requisição e não é validado.

## Funções

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/oauth2.php` por `c2f docs:extract` — 6 funções. Não edite dentro deste bloco.

- `oauth2_fifo_ids_para_revogar($tokens, $maximo)` — [linha 26](../../../../../gestor/bibliotecas/oauth2.php#L26)
  Calcula os IDs que devem ser revogados antes de inserir um novo access token. Mantém no máximo $maximo tokens pelo critério FIFO (data e ID como desempate).
- `oauth2_gerar_token_client_credentials(array $params = false): array|false` — [linha 60](../../../../../gestor/bibliotecas/oauth2.php#L60)
  Gera tokens OAuth 2.0 usando credenciais de usuário do sistema.
  Parâmetros:
  - `$params`: Parâmetros da função
  - `$params['id_usuarios']`: ID do usuário (obrigatório)
  - `$params['grant_type']`: Tipo de grant (obrigatório, deve ser 'client_credentials')
  - `$params['scope']`: Escopo opcional (padrão: 'read')
  - `$params['url_redirect']`: URL para redirecionamento após autenticação (opcional)
  - `$params['oauth_canal']`: Canal do EMISSOR (`OAUTH_CANAL_*`), nunca um valor do cliente; omitido = legado
  Retorno: Array com tokens ou false em erro
- `oauth2_validar_token(array $params = false): array|false` — [linha 267](../../../../../gestor/bibliotecas/oauth2.php#L267)
  Valida token OAuth 2.0.
  Parâmetros:
  - `$params`: Parâmetros da função
  - `$params['token']`: Access token a ser validado (obrigatório)
  Retorno: Dados do usuário se válido, false caso contrário
- `oauth2_autorizar_requisicao(array $params = false): array|false` — [linha 406](../../../../../gestor/bibliotecas/oauth2.php#L406)
  Autoriza requisição usando token OAuth 2.0.
  Parâmetros:
  - `$params`: Parâmetros da função
  - `$params['header_authorization']`: Valor do header Authorization (opcional, pega automaticamente)
  Retorno: Dados do usuário autorizado ou false
- `oauth2_limpar_tokens_expirados(): bool` — [linha 440](../../../../../gestor/bibliotecas/oauth2.php#L440)
  Limpa tokens OAuth 2.0 expirados da tabela oauth2_tokens.
  Retorno: True se limpeza executada com sucesso
- `oauth2_renovar_token(array $params = false): array|false` — [linha 470](../../../../../gestor/bibliotecas/oauth2.php#L470)
  Renova access token usando refresh token.
  Parâmetros:
  - `$params`: Parâmetros da função
  - `$params['refresh_token']`: Refresh token para renovação (obrigatório)
  - `$params['oauth_canal']`: Canal que a ROTA autenticou (só a renovação por HMAC o informa)
  Retorno: Novos tokens ou false em erro (token inválido ou recusado nesta rota)

<!-- c2f:extract:end -->

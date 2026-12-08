# BL-059 — Fallback Automático de `SITE_PRIMARY_DOMAIN` para o Domínio da Instalação (HTTPS no OAuth / Login Social)

- **ID:** `BL-059`
- **Repositório:** `conn2flow` Core (`c:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`)
- **Origem:** Incidente real de configuração do Login Social (Google `400: redirect_uri_mismatch` e Meta *"não está usando uma conexão segura"*) em `conn2flow.com` em 2026-12-08
- **Prioridade:** Média
- **Status:** Backlog

---

## Problema

Em instalações atrás de proxy reverso (como Cloudflare em modo Flexible SSL ou Nginx TLS → Apache HTTP local), quando `TRUSTED_PROXY_IPS` não lista o IP do proxy, `oauth_request_origin()` em `gestor/bibliotecas/oauth.php` não confia em `HTTP_X_FORWARDED_PROTO=https` e gera `redirect_uri` com `http://` (ex.: `http://conn2flow.com/oauth-callback/?provider=google`).

Além disso, há dois pontos de melhoria/correção no Core:
1. **Bug em `oauth_redirect_origin()` (`gestor/bibliotecas/oauth.php` linha 107):** mesmo quando `SITE_PRIMARY_DOMAIN` está preenchido (`conn2flow.com`), `gestor_dominios_parque()` inclui o próprio domínio primário; assim, `in_array($host, gestor_dominios_parque(), true)` retorna `true` e devolve `$origem` mantendo `http://` antes de chegar em `return 'https://' . $primario;`. Para hosts públicos (`oauth_host_publico($host)`), o retorno deveria forçar `'https://' . $host`.
2. **Fallback automático de `SITE_PRIMARY_DOMAIN`:** quando `SITE_PRIMARY_DOMAIN` está vazio no `.env`, o operador precisa preenchê-lo manualmente no `/admin-environment/` mesmo o Core já conhecendo o domínio da instalação.

Isso faz com que:
- **Google OAuth** retorne `400: redirect_uri_mismatch`;
- **Meta Login** bloqueie com *"não está usando uma conexão segura"*.

## Comportamento Desejado

1. **Detecção automática padrão:** Quando `SITE_PRIMARY_DOMAIN` não estiver explicitamente definido no `.env`, o Core deve derivar automaticamente o domínio primário a partir do domínio identificado da própria instalação (validado com `oauth_host_publico()` para distinguir domínios públicos de ambientes locais `.local` / `localhost`).
2. **Override explícito preservado:** Se o operador preencher `SITE_PRIMARY_DOMAIN` no `/admin-environment/`, o valor explícito continua sobrescrevendo o padrão detectado (preservando cenários de domínio estacionado / `SITE_PARKED_DOMAINS` da `REQ-327`).
3. **Sem regressão em ambiente local:** Em domínios locais (`*.local`, `localhost`, IPs privados), continuar respeitando o esquema real da requisição (`http://` ou `https://`) sem quebrar o Lab.
4. **Feedback no `/admin-environment/`:** Exibir no placeholder/ajuda do campo `SITE_PRIMARY_DOMAIN` qual domínio foi detectado automaticamente quando o campo estiver vazio.

## Arquivos Principais Envolvidos

- `gestor/bibliotecas/oauth.php` (`oauth_request_origin`, `oauth_redirect_origin`)
- `gestor/bibliotecas/gestor.php` (`gestor_dominio_primario_configurado`)
- `gestor/modulos/admin-environment/` (placeholder/descrição do campo)
- Testes unitários em `tests/Unit/PHP/` cobrindo proxy sem `SITE_PRIMARY_DOMAIN` (domínio público vs local + override explícito).

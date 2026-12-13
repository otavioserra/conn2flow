---
id: "REQ-353-AUDIT-P1"
title: "Auditoria de segurança do Core — Parte 1: SQLi, Auth/Sessão/2FA/OAuth/JWT, RBAC/IDOR, CSRF/AJAX/API e canal distribuído"
req: "REQ-353"
batch: "BATCH-363"
fase: "0 (somente leitura)"
autor: "subagente audit-sec-core-auth"
data: "2026-12-13"
raiz_auditada: "C:\\Users\\otavi\\OneDrive\\Documentos\\GIT\\conn2flow-req352 (branch feat/req-352-ui3-conformidade-e-navegacao)"
escopo: "gestor/ e cli/ (sem vendor/, node_modules/, *.min.js, db/data/, tests/)"
---

# REQ-353 — Fase 0, Parte 1: SQLi, autenticação, RBAC/IDOR, CSRF/AJAX/API e canal distribuído

Análise estática, sem execução de código nem rede. Cada achado foi lido no trecho e seguido até a entrada do usuário. Nenhum segredo foi copiado.

## 1. Resumo

### 1.1 Placar (severidade × zona)

| Severidade | VERDE | AMARELA | VERMELHA | Total |
|---|---|---|---|---|
| CRITICO | 4 | 0 | 0 | 4 |
| ALTO | 0 | 3 | 0 | 3 |
| MEDIO | 2 | 0 | 2 | 4 |
| BAIXO | 4 | 3 | 0 | 7 |
| **Total** | **10** | **6** | **2** | **18** |

### 1.2 Placar por domínio

| Domínio | CRITICO | ALTO | MEDIO | BAIXO |
|---|---|---|---|---|
| 2.1 SQLi | 0 | 0 | 1 (C-SQL-001) | 1 (C-SQL-002) |
| 2.2 Auth/RBAC/IDOR | 3 (C-AUTH-001, -002, -003) | 2 (C-AUTH-004, -005) | 3 (C-AUTH-006, -007, -008) | 4 (C-AUTH-009 a -012) |
| 2.3 CSRF/AJAX/API | 1 (C-CSRF-001) | 1 (C-CSRF-002) | 0 | 1 (C-CSRF-003) |
| Canal distribuído | 0 | 0 | 0 | 1 (C-DIST-001) |

### 1.3 Como a linha de base foi conferida

- **`banco_query()`**: 86 chamadas encontradas por script em `gestor/` e `cli/`, sem a definição (a REQ fala em 87). Classificação: 46 com SQL constante e 40 com montagem dinâmica. **Li as 40 dinâmicas**: todas usam `(int)`, `banco_escape_field`, whitelist de identificador ou valores do servidor (por exemplo `admin-topbar.php:112-169` e `admin-atualizacoes.php:159-173`). Nenhuma SQLi em `banco_query`.
- **Superglobais em SQL sem escape na mesma linha**: 56 ocorrências. Todas revisadas. São comparações com `banco_select_campos_antes()` e a escrita na linha seguinte passa por `banco_escape_field`/`banco_update_campo` com escape padrão. Nenhuma virou achado.
- **Listagem e API CRUD**: `interface-listar-tailwind.php`, `interface_listar_ajax()` (`interface.php:5302-5453`) e `api-crud.php` lidos por inteiro nas partes de ORDER BY, LIKE e LIMIT.
- **AJAX**: o script contou **265 `case`** em `switch` dos 37 módulos (os 362 da REQ incluem bibliotecas e plugins, fora desta contagem). **134** têm nome de mutação. **96** desses estão em arquivos de módulo sem nenhuma checagem de `REQUEST_METHOD`. Amostra lida por inteiro: `admin-cron`, `admin-plugins`, `equipe`, `admin-topbar`, `usuarios`, `perfil-usuario`, `forms-submissions` (dispatch), mais os sinalizadores globais `_gestor-adicionar`/`_gestor-atualizar` de `interface.php`. Escolhi os módulos pelo impacto (criação de usuário, instalação de plugin, cron, atualização).
- **API `/_api/*`**: `api.php` (roteador, autenticação e handlers `project`/`system`), `api-auth.php` (login, emissão de tokens) e `oauth2.php` (validação e refresh) lidos.
- **Canal distribuído**: `modulo_distribuido_validar_envelope`, `central_rota`, `prefixo_normalizar`, `escopo_delegado`, `operacao_requisicao`, `modulo_iniciar`, `sql_tabelas`/`sql_segura` e o guarda fail-closed de `banco_query` lidos.

**O que NÃO cobri (lacunas declaradas):**
- Não li cada um dos 96 handlers AJAX sem checagem de método. O achado C-CSRF-002 vale para eles como classe, mas o patch por módulo precisa confirmar handler a handler se há escrita.
- `api-module-central.php` e `api-module-distributed.php` foram lidos só nas partes de validação de token e SQL autorizada. Rotinas (`rotina_executar`), popups OAuth distribuídos e `sessao_conceder` não foram seguidos até o fim.
- Hooks de módulos via `/_api/{modulo}` (`api_handle_modulo`): só conferi o gate dos módulos distribuídos (`api.php:1537-1542`). Cada hook `api` de módulo/plugin decide o próprio RBAC.
- Plugins, `cli/` (além do scan de `banco_query`) e `controladores/agents` não foram auditados em profundidade.
- Fluxo de redefinição de senha e de confirmação de e-mail: só o token de `forgot-password` (HMAC, ok) e a enumeração.

## 2. Mecanismos globais (o que herda proteção)

- **Ordem de inicialização** (`gestor/gestor.php:4003-4019`): cabeçalhos → contexto de cookie distribuído → `gestor_sessao_iniciar()` → `modulo_distribuido_central_rota()` → **`seguranca_csrf_requisicao_validar()`** → proxy distribuído → `gestor_roteador()`. `/_api/*` e `/_gateways/*` são despachados **antes** (`gestor/gestor.php:3896-3911`) e não passam por sessão nem CSRF: dependem de Bearer/HMAC.
- **CSRF** (`gestor/bibliotecas/seguranca.php:429-447`): só para `POST/PUT/PATCH/DELETE` e só se o cookie de auth existir. Token por sessão (`gestor_csrf_token`, `seguranca.php:168-177`) e comparação com `hash_equals` (`seguranca.php:185-191`). Lido do header `X-CSRF-Token` ou de `_csrf_token`. Exceções: rota `_gestor-csrf-token`; primeiro segmento `_api`/`api` (`seguranca.php:213-221`); três isenções do autoatualizador (`seguranca.php:342-422`). No contexto distribuído delegado o token é sempre exigido (`seguranca.php:435-437`). O frontend envia o token só em métodos mutáveis (`gestor/assets/global/global.js:74`). **Consequência**: tudo o que muda estado via `GET` fica sem CSRF. Só `excluir`/`status` da interface têm proteção própria por query (`interface.php:3668-3689`).
- **Roteamento AJAX** (`gestor/gestor.php:3037-3045`, `3323-3398`): `ajax`, `ajaxOpcao`, `opcao` e `ajaxRegistroId` vêm de **`$_REQUEST`** (GET ou POST). `interface_ajax_iniciar()` não faz nada (`interface.php:5874-5879`).
- **Sinalizadores de formulário** (`interface.php:3995`, `4040`, `4186`, `4315`, `4514`, `4864`, `5000`, `5180`): `_gestor-adicionar`/`_gestor-atualizar` também vêm de `$_REQUEST`.
- **Sessão** (`gestor/bibliotecas/gestor.php:3917-3953`): o cookie de sessão é um aleatório de 32 bytes, `HttpOnly`, `SameSite=Lax`, `Secure` fora de desenvolvimento HTTP. **Não há rotação** no login. No iframe distribuído: `Path=/_distributed/; Secure; SameSite=None; Partitioned` (`gestor.php:3878-3893`) e nomes de cookie com sufixo `-distributed` (`modulo-distribuido-protocolo.php:1231-1246`).
- **Autenticação web** (`gestor/gestor.php:1674-1902`): cookie JWT próprio. O `sub` é o `pubID` em `usuarios_tokens`, mais `pubIDValidation = HMAC(pubID, usuario-hash-password)` e validação de UA + bloco /24 (`seguranca.php:132-144`).
- **RBAC**: `gestor_permissao()` → `gestor_permissao_modulo()` (`gestor.php:1923-2079`) concede o **módulo inteiro**. `gestor_acesso($operacao)` (`gestor.php:2312`) só é chamado em 8 arquivos (dashboard, admin-paginas, publisher-pages, dashboard-pages, perfil-usuario, admin-topbar, api-crud, gestor.php). As operações semeadas são especiais (`acesso-api`, permissões de página e widgets), não CRUD. Na prática: **quem tem o módulo tem todas as operações dele**.
- **Escape de banco** (`banco.php:30-53`): `mysqli_real_escape_string` ou `PDO::quote` (SQLite) e exceção sem conexão (nunca simula escape). `banco_insert_name` (`banco.php:972-997`), `banco_update_varios` (`banco.php:919-943`) e `banco_insert`/`banco_delete` **não escapam**: o chamador é responsável. `banco_update_campo`/`banco_insert_name_campo` escapam por padrão.
- **API** (`controladores/api/api.php:170-191`): `api_authenticate(true)` aceita **qualquer** Bearer válido (PAT ou OAuth2). Não há escopo nem perfil no nível do roteador.

## 3. Achados

### C-AUTH-001 — Cadastro público com `plano` arbitrário atribui o perfil de administrador
- **Domínio** 2.2 (escalação de privilégio). **Severidade** CRITICO. **Zona** VERDE (guarda negativa; a allowlist explícita fica como proposta AMARELA). **Confiança** alta no código; média na exposição padrão (depende de a página `signup` estar publicada, o que acontece na instalação padrão).
- **Local**: `gestor/modulos/perfil-usuario/perfil-usuario.php:3141-3155` (inserção em `:3192` e `status='A'` em `:3207`).
- **Vetor**: um visitante anônimo envia o formulário de cadastro com `plano=<id textual de um perfil>`. O id do perfil admin semeado é `administradores` (`db/data/UsuariosPerfisData.json`). O código busca o perfil só por `id` e `language`, sem conferir status, dono (`id_usuarios_dono`) ou se ele é um plano. A conta nasce ativa e logada (`usuario_gerar_token_autorizacao`, `:3234`).
- **Evidência**:
  ```php
  if(!empty($_REQUEST['plano'])){
      $perfil_plano = banco_select(Array('unico' => true, 'tabela' => 'usuarios_perfis',
          'campos' => Array('id_usuarios_perfis'),
          'extra' => "WHERE id='".banco_escape_field($_REQUEST['plano'])."' AND language='".$_GESTOR['linguagem-codigo']."'"));
      if($perfil_plano && $perfil_plano['id_usuarios_perfis']){ $id_usuarios_perfis = $perfil_plano['id_usuarios_perfis']; }
  ```
- **Correção mínima**: aceitar o `plano` só se o perfil tiver `status='A'` e `id_usuarios_dono IS NULL`, **não** estiver em `AUTH_API_ALLOWED_PROFILES` e **não** conceder módulos administrativos (`usuarios`, `usuarios-perfis`, `admin-environment`, `admin-plugins`, `modulos`, `admin-atualizacoes`, `admin-arquivos` e qualquer `admin-*`). Caso contrário, manter o perfil padrão. Proposta complementar (AMARELA): allowlist `SIGNUP_PLANOS_PERMITIDOS` no `.env`, com o mesmo fallback.
- **Teste de regressão** (PHPUnit): função pura `perfil_usuario_signup_perfil_plano($plano, $perfilPadrao, $consulta)`. Afirma que `administradores` e um perfil com o módulo `usuarios` devolvem o perfil padrão, que um perfil de plano comum é aceito e que um inativo ou de equipe é recusado.
- **Risco de regressão**: baixo. Plano legítimo do site (e-commerce) não concede módulo admin. Conferir no `conn2flow-site` se algum plano concede `admin-*`.

### C-AUTH-002 — IDOR em "Meu perfil": qualquer usuário altera senha/e-mail de outro (inclusive admin)
- **Domínio** 2.2 (IDOR/account takeover). **Severidade** CRITICO. **Zona** VERDE. **Confiança** alta no fluxo; média na adivinhação do alvo (a coluna `usuarios.id` é um slug derivado do nome, por exemplo o nome do admin).
- **Local**: `gestor/bibliotecas/interface.php:4498-4508` (`interface_editar_iniciar`); `gestor/modulos/perfil-usuario/perfil-usuario.php:385`, `:544`, `:1670-1675`.
- **Vetor**: `perfil-usuario` força o próprio id com `forcarId`, mas `interface_editar_iniciar` só aplica `forcarId` em **GET**. Em POST vale `_gestor-registro-id` do corpo. Um usuário logado (o perfil `consumidores` tem `perfil-usuario`) faz a reautenticação provisória com a **própria** senha, que fica na sessão e satisfaz `usuario_autorizacao_provisoria`. Depois envia `_gestor-atualizar` + `_gestor-registro-id=<id do alvo>` + `mudar-senha-banco` (ou `mudar-email-banco`) com o próprio token CSRF. O `UPDATE` usa `WHERE id='<alvo>'`.
- **Evidência**:
  ```php
  if(isset($_REQUEST['_gestor-registro-id'])){ $_GESTOR['modulo-registro-id'] = banco_escape_field($_REQUEST['_gestor-registro-id']); }
  ...
  if(isset($forcarId) && $_SERVER['REQUEST_METHOD'] === 'GET'){ $_GESTOR['modulo-registro-id'] = $forcarId; }
  ```
- **Correção mínima**: em `interface_editar_iniciar` (e em `interface_editar_incomum_iniciar`, `:4288-4318`), quando `forcarId` estiver definido, aplicá-lo **em qualquer método** e ignorar `_gestor-registro-id`. Defesa em profundidade: em `perfil_usuario_editar`, usar `gestor_usuario()['id']` em vez de `$_GESTOR['modulo-registro-id']`. `forcarId` só é usado por `perfil-usuario` (verificado por grep).
- **Teste de regressão** (PHPUnit): simula `REQUEST_METHOD=POST` com `_gestor-registro-id=outro` e `forcarId=meu`, chama `interface_editar_iniciar` e afirma que `modulo-registro-id === 'meu'`. Teste estático: `perfil_usuario_editar` não usa `modulo-registro-id`.
- **Risco de regressão**: baixo. Só `perfil-usuario` usa `forcarId`.

### C-AUTH-003 — Rotas privilegiadas da API (`/_api/project/*`, `/_api/system/*`) aceitam o token de qualquer usuário (deploy de código = RCE)
- **Domínio** 2.2/2.3 (RBAC em API máquina a máquina). **Severidade** CRITICO. **Zona** VERDE (checagem de RBAC faltante em ação administrativa), com a ressalva de regressão abaixo. **Confiança** alta.
- **Local**: `gestor/controladores/api/api.php:287` (`api_project_update`), `:557` (recover), `:734` (`api_system_run`), `:759`, `:774`, `:794` (`api_system_update`), `:1116` (rollback), `:1159` (files), `:1217` (conflicts), `:1238` (resolve). Emissão de tokens: `gestor/controladores/api/api-auth.php:284-305` (`/_api/auth/login`, qualquer usuário ativo, `scope=mobile`) e `gestor/bibliotecas/autenticacao.php:1326-1338` (`scope=distributed` para usuários do Central).
- **Vetor**: qualquer conta ativa (inclusive cadastro público ou cliente do canal distribuído) obtém um Bearer em `POST /_api/auth/login`. Com ele envia `POST /_api/project/update` com um ZIP. O handler extrai o pacote e aplica arquivos na `ROOT_PATH` (`api.php:362-390`), ou dispara a atualização do sistema (`api_system_run`). A emissão via `oauth-authenticate` é restrita (`gestor_acesso('acesso-api','admin-environment')` + `AUTH_API_ALLOWED_PROFILES`, `perfil-usuario.php:1907`/`:1950`), mas a validação nas rotas não é.
- **Evidência**:
  ```php
  function api_project_update() {
      global $_GESTOR;
      // Requer autenticação
      api_authenticate(true);
  ```
- **Correção mínima**: criar `api_exigir_administrador($auth)` em `api.php`. Ela exige `perfil_usuario_api_perfil_permitido($auth['id_usuarios_perfis'])` (mover para `bibliotecas/usuario.php` ou duplicar de forma pura) **e** `gestor_acesso('acesso-api','admin-environment',$auth)`, e recusa `scope` `distributed`/`mobile`. Aplicar em todos os handlers `project` e `system` listados.
- **Teste de regressão** (PHPUnit): função pura `api_rota_admin_autorizada(array $auth, array $perfisPermitidos, callable $acesso)`. Afirma recusa para perfil `consumidores`, para `scope=distributed` e para `scope=mobile` de não-admin, e aceite para PAT de perfil permitido. Mais um teste estático: todo `function api_project_*`/`api_system_*` chama o guarda.
- **Risco de regressão**: médio. `c2f project:deploy` em produção usa token de operador admin (OAuth via `oauth-authenticate` ou PAT de perfil permitido), que passa no guarda. Validar `project:deploy` no Lab antes de integrar e conferir se algum tenant faz deploy com token `scope=mobile` de admin (deve passar, porque o perfil é admin).

### C-CSRF-001 — Criação e edição por GET sem CSRF (`_gestor-adicionar`/`_gestor-atualizar` via `$_REQUEST`)
- **Domínio** 2.3. **Severidade** CRITICO. **Zona** VERDE. **Confiança** alta.
- **Local**: `gestor/bibliotecas/interface.php:3995`, `:4040`, `:4186`, `:4315`, `:4514`, `:4864`, `:5000`, `:5180`; `gestor/bibliotecas/seguranca.php:433-434`.
- **Vetor**: o cookie de auth é `SameSite=Lax` e por isso vai em navegação top-level GET entre sites. Um admin logado que abre um link como `https://site/usuarios/adicionar/?_gestor-adicionar=1&nome=…&usuario=…&email=…&senha=…&usuario-perfil=<id admin>` cria uma conta administradora para o atacante (`usuarios.php:17-160`, que só lê `$_REQUEST`). O mesmo vale para editar páginas, layouts e templates (XSS persistente), cadastrar plugin (`admin-plugins` `adicionar`) etc. O guarda de conta suspensa do canal distribuído (`modulo-distribuido-protocolo.php:1659-1663`) também deixa esse GET passar.
- **Evidência**:
  ```php
  function interface_adicionar_iniciar($params = false){
      ...
      if(isset($_REQUEST['_gestor-adicionar'])){ $_GESTOR['adicionar-banco'] = true; }
  ```
  ```php
  if(!in_array($metodo, Array('POST', 'PUT', 'PATCH', 'DELETE'), true)) return true;
  ```
- **Correção mínima**: centralizar em `seguranca.php` uma função `seguranca_csrf_sinalizador_get_recusar()`: se o método for `GET`/`HEAD` e a requisição tiver `_gestor-adicionar`, `_gestor-atualizar`, `_gestor-logar`, `_gestor-signup` ou `_gestor-2fa`, recusar com o mesmo `gestor_csrf_resposta_invalida()`. Chamar em `seguranca_csrf_requisicao_validar()`. Alternativa local: nos `interface_*_iniciar`, ler os sinalizadores de `$_POST`.
- **Teste de regressão** (PHPUnit): `REQUEST_METHOD=GET` + `$_REQUEST['_gestor-adicionar']=1` + cookie de auth → `seguranca_csrf_requisicao_validar()` devolve `false`. POST com token válido → `true`. POST sem token → `false`.
- **Risco de regressão**: baixo. Os formulários do painel são `multipart/form-data` POST. Procurar no `conn2flow-site`/plugins por links GET com `_gestor-atualizar` antes de integrar.

### C-CSRF-002 — Ações AJAX mutáveis aceitam GET sem CSRF (classe, cerca de 96 `case` em módulos sem checagem de método)
- **Domínio** 2.3. **Severidade** ALTO. **Zona** AMARELA para a imposição global; VERDE para o patch por módulo com `POST` obrigatório. **Confiança** alta na classe; amostra confirmada.
- **Local (amostra confirmada)**: `gestor/modulos/admin-cron/admin-cron.php:604-614` (`disparar`, `salvar`, `excluir`); `gestor/modulos/admin-plugins/admin-plugins.php:593-609` (lê `$_GET['params']` explicitamente, `instalar`/`atualizar`); `admin-atualizacoes.php` (`start`, `deploy`, `db`, `finalize`, `unlock`, `choque-resolver`); `admin-ia.php` (`salvar`, `excluir`, `ativar`); `forms-submissions.php:607` (`update-status`); `dashboard.php` (lousas/widgets); `usuarios-perfis`, `modulos`, `variables`.
- **Vetor**: link top-level `?ajax=1&ajaxOpcao=excluir&id=…` aberto por um admin logado. A resposta JSON pouco importa: o efeito colateral já aconteceu. Combinado com C-CSRF-001 (`admin-plugins` `adicionar` por GET + `instalar` por GET), pode instalar código de origem controlada pelo atacante (confiança média nessa cadeia).
- **Evidência**:
  ```php
  if($_GESTOR['ajax']){
      interface_ajax_iniciar();
      switch($_GESTOR['ajax-opcao']){
          case 'disparar': admin_cron_ajax_disparar(); break;
          case 'salvar': admin_cron_ajax_salvar(); break;
          case 'excluir': admin_cron_ajax_excluir(); break;
  ```
- **Correção**:
  - (VERDE, por módulo) seguir o padrão já usado em `equipe.php:262-267` e `admin-topbar.php:102`: no ramo AJAX, ações mutáveis exigem `POST` e respondem 405 em GET.
  - (AMARELA, global) em `gestor_roteador()`, quando `ajax` + cookie de auth + `GET`, exigir o token CSRF. Isso pede que o `global.js` envie `X-CSRF-Token` também em GET same-origin, e quebra AJAX de terceiros/plugins que usam GET sem o interceptor.
- **Teste de regressão**: PHPUnit por módulo (GET em `ajaxOpcao=excluir` → 405 e nada muda). Guarda estático: todo `case` de `ajax-opcao` com nome mutável em módulo sem `REQUEST_METHOD` falha, com allowlist inicial.
- **Risco de regressão**: médio na versão global; baixo por módulo, desde que o JS do módulo já use POST (conferir cada `.js`).

### C-AUTH-004 — `oauth-authenticate`: `url_redirect` livre recebe `access_token` e `refresh_token` na query
- **Domínio** 2.2 (open redirect com vazamento de credencial). **Severidade** ALTO. **Zona** AMARELA (clientes podem usar esquema próprio do app ou domínios externos legítimos; a allowlist precisa de configuração). **Confiança** alta.
- **Local**: `gestor/modulos/perfil-usuario/perfil-usuario.php:1886`, `:1739-1745`, `:2041-2045`, `:1824`/`:2167` (via 2FA).
- **Vetor**: um phishing com link para a página **legítima** `https://site/oauth-authenticate/?url_redirect=https://atacante/`. O admin digita as credenciais no domínio real (a query string é preservada, `:2064`) e o servidor responde `Location: https://atacante/?access_token=…&refresh_token=…`. O atacante leva token admin de API por 30 dias e, com C-AUTH-003, também a capacidade de deploy.
- **Evidência**:
  ```php
  function perfil_usuario_oauth_entregar_tokens($tokens, $url_redirect = ''){
      if($url_redirect){
          $query_params = http_build_query($tokens);
          $redirect_url = $url_redirect . (strpos($url_redirect, '?') !== false ? '&' : '?') . $query_params;
          header('Location: ' . $redirect_url);
  ```
- **Correção**: `perfil_usuario_oauth_redirect_permitido($url)` com allowlist `OAUTH_REDIRECT_ALLOWLIST` (origens exatas e esquemas de app). Padrão quando não configurada: mesma origem e `http://127.0.0.1:*`/`localhost` (fluxo CLI). Fora da lista, responder JSON (comportamento sem `url_redirect`). Recusar CR/LF.
- **Teste de regressão** (PHPUnit): função pura. `https://evil.tld/` é recusado; `https://<mesma origem>/x` é aceito; `http://127.0.0.1:53682/cb` é aceito; esquema configurado `c2fapp://cb` é aceito só com a allowlist.
- **Risco de regressão**: médio. É preciso inventariar o uso real de `url_redirect` (CLI `c2f`, `conn2flow-app`).

### C-AUTH-005 — Segundo fator sem limite de tentativas (TOTP, código por e-mail e recovery)
- **Domínio** 2.2 (brute-force). **Severidade** ALTO (vira tomada de conta **sem senha** quando `AUTH_METHOD_EMAIL_ACTIVE=true`, porque o login por código exige só usuário/e-mail, `perfil-usuario.php:2315-2348`). **Zona** AMARELA (rate limit). **Confiança** alta.
- **Local**: `gestor/modulos/perfil-usuario/perfil-usuario.php:2916-2968` (`perfil_usuario_signin_2fa`); `gestor/bibliotecas/2fa.php:155-168`, `:223-253`; fluxo OAuth 2FA em `perfil-usuario.php:2150-2215`.
- **Vetor**: depois da primeira etapa, `pending_2fa_user` fica na sessão **do atacante**. Ele repete `POST signin-2fa` com códigos de 6 dígitos sem contador. A janela TOTP de ±1 dá 3 códigos válidos em 10^6. O código por e-mail vale 5 min e pode ser reenviado. Nada chama `autenticacao_acesso_falha` nem invalida o pendente.
- **Evidência**:
  ```php
  if(isset($_REQUEST['_gestor-2fa'])){
      $codigo = isset($_REQUEST['codigo']) ? $_REQUEST['codigo'] : '';
      ...
      interface_alerta(Array('redirect' => true, 'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'security-2fa-code-invalid'))));
      gestor_redirecionar('signin-2fa/');
  ```
- **Correção**: contador `pending_2fa_tentativas` na sessão e, por usuário, em `acessos` com `tipo='2fa'` via `autenticacao_acesso_verificar/falha`. Após 5 falhas, limpar o pendente, invalidar `two_factor_email_code` e voltar a `signin/`. Aplicar o mesmo ao fluxo OAuth 2FA e ao reenvio de e-mail (cota).
- **Teste de regressão** (PHPUnit): função pura `perfil_usuario_2fa_tentativa_registrar($sessao, $max)`. Afirma que na 6ª tentativa o pendente é limpo e o código válido passa a ser recusado.
- **Risco de regressão**: baixo/médio (usuário legítimo que erra 5 vezes refaz o login). Documentar.

### C-AUTH-006 — "Assinatura" do JWT web é cifragem RSA com a chave **pública**
- **Domínio** 2.2 (JWT). **Severidade** MEDIO (vira CRITICO se `publica.key` vazar: forja de `sub` e, com C-SQL-001, SQLi pré-auth até tomada de sessão admin). **Zona** VERMELHA (trocar o formato derruba todas as sessões de todos os tenants e mexe em `cli/scripts/auth-cookie-generator.php`). **Confiança** alta.
- **Local**: `gestor/bibliotecas/usuario.php:94-148` (geração com `openssl_public_encrypt`); `gestor/gestor.php:1473-1562` (validação com `openssl_private_decrypt`); mesmo padrão em `autenticacao.php:343-406` (`autenticacao_gerar_jwt_chave_publica`) e em `autenticacao_encriptar/decriptar_*` (chaves de IA em `ia-provedores.php:487`).
- **Vetor**: quem tem a chave pública consegue fabricar um "JWT" válido. A defesa real hoje é o `pubIDValidation` HMAC no banco e o fato de `publica.key` ficar fora do webroot (`config.php:349`). O nome induz a erro: a chave "pública" é segredo de fato.
- **Evidência**:
  ```php
  $resPublicKey = openssl_get_publickey($chavePublica);
  ...
  openssl_public_encrypt($part, $partialData, $resPublicKey);
  ```
- **Correção (proposta de REQ futura)**: migrar o cookie web para HS256 (`jwt.php`, que já existe e está sem uso) ou para `openssl_sign` com a privada, com período de aceitação dupla. Enquanto isso: documentar que `publica.key` é secreta e nunca distribuí-la a satélites, apps ou demo.
- **Teste**: guarda estático que proíbe `openssl_public_encrypt` em código novo fora de allowlist.
- **Risco de regressão**: alto (logout geral, compatibilidade com o CLI), por isso VERMELHA.

### C-SQL-001 — `sub` do JWT web interpolado sem escape no SQL de validação
- **Domínio** 2.1. **Severidade** MEDIO (só alcançável com JWT forjado; ver C-AUTH-006). **Zona** VERDE. **Confiança** alta.
- **Local**: `gestor/gestor.php:1727`, `:1769` (`"WHERE pubID='".$tokenPubId."'"`); uso derivado em `perfil-usuario.php:649` e `:2380` (`usuario-token-id`).
- **Vetor**: `$tokenPubId = $payload['sub']` do JSON decodificado, sem formato validado.
- **Evidência**:
  ```php
  "usuarios_tokens",
  "WHERE pubID='".$tokenPubId."'"
  ```
- **Correção mínima**: em `gestor_permissao_validar_jwt`, aceitar `sub` só se `is_string` e `preg_match('/^[a-f0-9]{64}$/D')` (formato de `seguranca_token_aleatorio(32)`); senão `false`. Também usar `banco_escape_field` nas consultas.
- **Teste**: PHPUnit puro sobre um validador `gestor_jwt_sub_valido()`: `"' OR 1=1 -- "` e um hex de 63 caracteres são recusados; hex de 64 é aceito.
- **Risco de regressão**: nenhum (todos os tokens emitidos seguem o formato).

### C-AUTH-007 — Open redirect em `_gestor-cookie-verify` (e no `redirect` pós-status)
- **Domínio** 2.2. **Severidade** MEDIO. **Zona** VERDE. **Confiança** média (depende de `url-raiz` ser `/`, o padrão de `config.php:367`, sem prefixo de idioma).
- **Local**: `gestor/gestor.php:3075-3087`; `gestor/bibliotecas/interface.php:3985-3986`; `gestor/bibliotecas/gestor.php:3594-3620`.
- **Vetor**: `GET /_gestor-cookie-verify/x/?url=/evil.tld` gera `Location: //evil.tld` (protocol-relative). Não exige login: basta o cookie de verificação, que todo visitante recebe, ou um UA de crawler. O `urldecode` é aplicado **depois** de `banco_escape_field`, então `%2F%2F` também passa.
- **Evidência**:
  ```php
  $url = !empty($_REQUEST['url']) ? urldecode(banco_escape_field($_REQUEST['url'])) : '';
  ...
  header("Location: " . $_GESTOR['url-raiz'] . $url .(existe($queryString) ? '?'.$queryString : '')); exit;
  ```
- **Correção mínima**: passar `url` por `seguranca_csrf_retorno_normalizar()` (`seguranca.php:307-328`, que já recusa `//`, `:`, `\`, `..` e controles). Em `gestor_redirecionar()` interno, aplicar `ltrim($local, '/\\')` antes de concatenar com `url-raiz`.
- **Teste**: PHPUnit puro. `url=/evil.tld`, `//evil.tld`, `%2F%2Fevil.tld` e `/\evil.tld` resultam em destino na raiz; `admin-paginas/` é preservado.
- **Risco de regressão**: baixo.

### C-AUTH-008 — Sem hierarquia de perfis: quem tem o módulo `usuarios` atribui qualquer perfil (inclusive admin)
- **Domínio** 2.2 (escalação). **Severidade** MEDIO (por padrão só `administradores` tem `usuarios`; o risco aparece quando o operador cria um perfil "gerente" com esse módulo). **Zona** VERMELHA (regra de negócio ambígua: hierarquia entre perfis não existe no modelo). **Confiança** alta.
- **Local**: `gestor/modulos/usuarios/usuarios.php:134` (adicionar), `:455` (editar), `:247-252` (lista todos os perfis sem dono); `usuarios-perfis` permite editar os módulos do próprio perfil.
- **Correção (REQ futura)**: regra "só atribui perfil cujo conjunto de módulos e operações esteja contido no do operador" (o mesmo critério já usado em `usuario_equipe_permissoes_disponiveis` para equipes), aplicada em `usuarios` e `usuarios-perfis`.
- **Teste**: PHPUnit da função de contenção de conjuntos.
- **Risco**: médio (operadores atuais podem depender do comportamento).

### C-AUTH-009 — Sessão e token CSRF não rotacionam no login/2FA
- **Domínio** 2.2. **Severidade** BAIXO (a autenticação vem do JWT novo; a fixação expõe só o CSRF token e o estado pendente de 2FA). **Zona** AMARELA (rotacionar o cookie afeta o iframe particionado e as variáveis de sessão em uso, como `redirecionar-local` e `distributed-login`). **Confiança** alta.
- **Local**: `gestor/bibliotecas/gestor.php:3917-3953`; `perfil-usuario.php:2405-2421` e `perfil_usuario_finalizar_login`.
- **Correção**: no sucesso do login, migrar as variáveis para um novo `session-id` (`seguranca_token_aleatorio`), regravar o cookie e regenerar `csrf_token`. No canal distribuído, manter o caminho atual.
- **Teste**: após `perfil_usuario_finalizar_login`, o `session-id` e o `csrf_token` mudam e `redirecionar-local` é preservado.

### C-AUTH-010 — Login, cadastro e 2FA aceitam GET (`$_REQUEST`)
- **Domínio** 2.2/2.3. **Severidade** BAIXO (login CSRF; credenciais em URL vão para logs e Referer). **Zona** VERDE (coberta pela mesma guarda de C-CSRF-001). **Confiança** alta.
- **Local**: `perfil-usuario.php:2273` (`_gestor-logar`), `:2916` (`_gestor-2fa`), `:3054` (`_gestor-signup`), `:3482` (`_gestor-forgot-password`), `:1848` (`_gestor-autenticate`).
- **Correção**: exigir `POST` nesses sinalizadores (`$_POST` ou checagem de método).
- **Teste**: GET com `_gestor-logar` não autentica.

### C-AUTH-011 — Enumeração de contas (esqueci a senha e login por código)
- **Domínio** 2.2. **Severidade** BAIXO (há rate limit por IP). **Zona** AMARELA (muda a mensagem de UX). **Confiança** alta.
- **Local**: `perfil-usuario.php:3618-3635` (mensagens distintas para inativo, e-mail não enviado e "e-mail não encontrado"); `:2315-2350` (o código por e-mail redireciona para `signin-2fa/` só quando a conta existe).
- **Correção**: resposta única ("se o e-mail existir, enviaremos…") e redirecionar sempre para a tela de código.

### C-AUTH-012 — Comparação não constante do HMAC do token web
- **Domínio** 2.2. **Severidade** BAIXO. **Zona** VERDE. **Confiança** alta.
- **Local**: `gestor/gestor.php:1837`, `:1841` (`$bd_hash === $token_hash`).
- **Correção**: `hash_equals((string)$bd_hash, (string)$token_hash)`.
- **Teste**: guarda estático (comparações de `*hash*`/`*token*` com `===` em bibliotecas de auth).

### C-CSRF-003 — Isenção de CSRF para o primeiro segmento `api` (sem sublinhado)
- **Domínio** 2.3. **Severidade** BAIXO (latente: `/_api` é despachado antes do CSRF, então a isenção só afeta páginas de projeto com caminho `api/...` servidas com cookie). **Zona** AMARELA (página-webhook de projeto em `api/` pode depender disso). **Confiança** alta.
- **Local**: `gestor/bibliotecas/seguranca.php:220`.
- **Correção**: restringir a `_api` (ou remover, porque é código morto para `_api`) e inventariar páginas `api/` nos projetos.
- **Teste**: POST autenticado em uma página `api/x/` sem token → recusado.

### C-SQL-002 — Listagem legada monta LIMIT a partir de strings `is_numeric`
- **Domínio** 2.1. **Severidade** BAIXO (só erro de SQL; `is_numeric` impede injeção, mas aceita `1e3`, `-1`, `" 1"`, `1.5`). **Zona** VERDE. **Confiança** alta.
- **Local**: `gestor/bibliotecas/interface.php:5333`, `:5342`, `:5411`.
- **Correção**: `max(0,(int)$start)` e `max(1,min(100,(int)$length))` também no ramo não-Tailwind.
- **Teste**: `start=1e3` e `length=-5` produzem LIMIT inteiro válido.

### C-DIST-001 — Guarda de conta suspensa no canal distribuído não vê escrita por GET
- **Domínio** canal distribuído. **Severidade** BAIXO (só no contexto não delegado; no delegado o GET já força `somente-leitura`, `modulo-distribuido-protocolo.php:1647`). **Zona** VERDE (resolvido pelo C-CSRF-001; opcionalmente incluir `_gestor-adicionar`/`_gestor-atualizar` em `modulo_distribuido_pedido_de_escrita`). **Confiança** alta.
- **Local**: `gestor/bibliotecas/modulo-distribuido-protocolo.php:1659-1663`.
- **Teste**: com conta `suspenso`, GET com `_gestor-atualizar` → `pedido_de_escrita()` devolve `true`.

### Notas para outros domínios (não pontuadas aqui)
- 2.7: `banco.php:254` registra a **consulta inteira** no `error_log` quando o mysqli falha (pode conter hashes, `pubID`, códigos 2FA e dados pessoais). `two_factor_email_code` é gravado em claro (`2fa.php:187`).
- 2.4: `perfil-usuario.php:3629` interpola o `$email` enviado no alerta. Conferir se `interface_alerta` escapa.
- Funcional (não segurança): senhas passam por `banco_escape_field` antes de `password_hash`/`password_verify` (`usuarios.php:105`, `perfil-usuario.php:557`, `:2352`, `:3159`), mas `api-auth.php:287` usa a senha crua. Um usuário com `'` ou `\` na senha loga na web e falha na API. Não corrigir junto com a segurança sem migração.
- `oauth2_renovar_token` reemite com `scope='read'` (`oauth2.php:537`): perde `distributed`/`mobile`. É funcional, mas relevante para o guarda de C-AUTH-003.

## 4. Verificado e OK

- `banco_escape_field` não simula escape e lança exceção sem conexão (`banco.php:30-53`).
- As 40 `banco_query` dinâmicas usam inteiro, escape ou identificador do servidor.
- ORDER BY, busca e colunas da listagem vêm só da sessão do servidor, com `interface_listar_coluna_segura` e LIKE escapado com `addcslashes` (`interface.php:5345-5384`, `interface-listar-tailwind.php:25-50`).
- `api-crud.php`: `sort` em whitelist (`:349-352`), `order` asc/desc, `status` A/I, `per_page` limitado, ids `(int)`, `gestor_acesso` por módulo e operação (`:658-663`).
- `banco_update_varios`, `banco_insert_varios*`, `banco_delete_varios` não escapam, mas **não têm chamadores** (grep).
- Scanner distribuído: `modulo_distribuido_sql_segura` recusa comentários, multi-statement, `INTO OUTFILE`, `LOAD_FILE`, `SLEEP`, `INFORMATION_SCHEMA` e `@@`; `sql_tabelas` falha fechado sem tabela e com nome qualificado. `banco_query` bloqueia escrita não parseada e menção a tabela protegida (`banco.php:192-216`).
- Envelope distribuído: HMAC antes do nonce, janela de ±120 s, nonce de uso único com `INSERT` atômico e slug amarrado (`modulo-distribuido-protocolo.php:92-118`). Tickets `iframe`/`portal` consumidos uma vez e amarrados a `app_id`/`modulo` (`:1331-1332`, `:1366-1367`). O escopo delegado é normalizado só depois da autenticação (`:1253-1265`). No delegado, GET vai para o canal somente-leitura (`:1647`) e o CSRF é sempre exigido (`seguranca.php:435-437`).
- `prefixo_normalizar` impede herdar contexto em `_api`/`_gateways`/`_distributed` e recusa redirecionamento para outro host (`:1204-1224`).
- CSRF token: `random_bytes(32)` e `hash_equals`. A rota `_gestor-csrf-token` não devolve token para sessão expirada (`seguranca.php:260-296`). `seguranca_csrf_retorno_normalizar` é robusta.
- Isenções do autoatualizador limitadas a versão ≤ 2.9.25, a `acao=status` e à sessão legada com SID e estado persistido (`seguranca.php:342-422`).
- `excluir`/`status` por GET exigem `_csrf_token` (`interface.php:3668-3697`, `:3862-3863`).
- `equipe` (POST obrigatório, `equipe.php:262-267`), `admin-topbar` (POST + catálogo, `admin-topbar.php:101-174`) e `admin-arquivos`/`admin-environment`/`admin-comunicacao` têm checagem de método.
- OAuth social: `state` com `random_bytes(16)` em sessão e `hash_equals` (`oauth.php:144-176`).
- `oauth2_validar_token`/`oauth2_renovar_token`: assinatura (privada) + HMAC + `hash_equals` + tipo + `exp` + vínculo `sub` ↔ linha; refresh rotaciona (apaga o anterior).
- PAT: só perfis de `AUTH_API_ALLOWED_PROFILES` emitem (`perfil-usuario.php:4475-4492`); token guardado como hash.
- `jwt.php` (HS256) com `hash_equals` e `kid`. Está **sem uso**: nenhum chamador, código morto.
- TOTP e código por e-mail comparados com `hash_equals`; o código por e-mail é consumido após o uso.
- Meta data deletion: `signed_request` com HMAC-SHA256 + `hash_equals` + algoritmo e `user_id` validados (`usuario-exclusao.php:92-109`).
- `ip_get` só confia em `X-Forwarded-For`/`CF-Connecting-IP` vindos de proxy confiável (`ip.php:176-211`).
- Token de "esqueci a senha": aleatório de 32 bytes guardado como HMAC.
- API: CORS por allowlist; `/_api` sem autenticação por cookie (nada de `$_COOKIE`/`gestor_permissao_token` em `controladores/api`), por isso a isenção de CSRF é correta para `_api`.
- Rate limit da API escapa `route`/`subject` e falha de forma explícita (`api.php:101-166`).
- `gestor_cookie_emitir` remove `domain` divergente do Host e emite o cookie particionado só com `Secure`.

## 5. Arquivos que os patches VERDES tocariam (partição disjunta)

**Bibliotecas (`gestor/bibliotecas/*`)**
- `seguranca.php` — C-CSRF-001/C-AUTH-010 (recusa de sinalizador em GET); helper de normalização reutilizado em C-AUTH-007.
- `interface.php` — C-AUTH-002 (`forcarId` em qualquer método, `:4498-4508` e `:4299-4309`); C-SQL-002 (`:5333`, `:5342`); C-AUTH-007 (`:3985-3986`).
- `gestor.php` — C-AUTH-007 (`gestor_redirecionar`, `:3594-3620`).
- `modulo-distribuido-protocolo.php` — C-DIST-001 (`:1659-1663`).

**Controladores / bootstrap**
- `gestor/gestor.php` — C-SQL-001 (`:1488-1531`, `:1727`, `:1769`), C-AUTH-012 (`:1837`, `:1841`), C-AUTH-007 (`:3075-3087`).
- `gestor/controladores/api/api.php` — C-AUTH-003 (guarda `api_exigir_administrador` em `project/*` e `system/*`).

**Por módulo**
- `gestor/modulos/perfil-usuario/perfil-usuario.php` — C-AUTH-001 (`:3141-3155`), C-AUTH-002 (defesa em `perfil_usuario_editar`, `:385`), C-AUTH-010 (`:1848`, `:2273`, `:2916`, `:3054`, `:3482`).
- C-CSRF-002 (VERDE por módulo, um lote por módulo): `admin-cron/admin-cron.php`, `admin-plugins/admin-plugins.php`, `admin-atualizacoes/admin-atualizacoes.php` (respeitando as isenções do atualizador), `admin-ia/admin-ia.php`, `forms-submissions/forms-submissions.php`, `dashboard/dashboard.php`, `usuarios-perfis/usuarios-perfis.php`, `modulos/modulos.php`, `variables/variables.php`, `admin-modos-ia`, `admin-prompts-ia`, `admin-paginas`/`publisher-pages` (`editor-html-switch`, `mover-publicador`). Conferir o `.js` de cada um (precisa usar POST) e fazer o version bump do JS se mudar.

Os AMARELOS (C-AUTH-004 em `perfil-usuario.php`; C-AUTH-005 em `perfil-usuario.php` + `2fa.php` + `autenticacao.php`; C-AUTH-009 em `bibliotecas/gestor.php`; C-AUTH-011; C-CSRF-003 em `seguranca.php`) colidem com as partições acima em `perfil-usuario.php` e `seguranca.php`. Recomendo serializar: VERDE primeiro, AMARELO depois, no mesmo dono de arquivo.

## 6. Sugestões para `SecurityStaticGuardTest`

Padrões objetivos (regex sobre `gestor/**/*.php` e `cli/**/*.php`, excluindo `vendor/`, `tests/`, `PHPMailer/`, `fpdf184/`, `SimpleImage/`):

1. **Rotas privilegiadas da API com guarda**: todo `function api_project_\w+` e `function api_system_\w+` em `controladores/api/api.php` precisa chamar `api_exigir_administrador(` no corpo. Allowlist: nenhuma.
2. **Sinalizadores de formulário só por POST**: proibir `isset($_REQUEST['_gestor-(adicionar|atualizar|logar|signup|2fa|forgot-password|autenticate)'])` fora de `seguranca.php`; usar `$_POST` ou o helper central. Allowlist inicial: as ocorrências atuais até o patch (lista congelada com contagem).
3. **AJAX mutável exige método**: arquivo de módulo com `case '(salvar|excluir|remover|criar|adicionar|editar|ativar|desativar|disparar|instalar|atualizar|importar|publicar|restaurar|resolver|unlock|deploy|finalize)` dentro de `switch($_GESTOR['ajax-opcao'])` precisa conter `REQUEST_METHOD` ou `interface_ajax_exigir_post(`. Allowlist inicial: os módulos ainda não corrigidos, com data de expiração.
4. **`forcarId` vence `_gestor-registro-id`**: `interface.php` não pode conter `isset($forcarId) && $_SERVER['REQUEST_METHOD'] === 'GET'`.
5. **Escape do `sub` do JWT**: em `gestor.php`, proibir `"WHERE pubID='".$tokenPubId."'"` (exigir `banco_escape_field(` na mesma expressão).
6. **Comparação de segredo**: em `gestor.php`, `bibliotecas/(seguranca|autenticacao|oauth2|2fa|usuario|modulo-distribuido.*)\.php`, proibir `\$\w*(hash|token|assinatura|signature|state|nonce)\w*\s*(===|==|!==|!=)\s*\$` sem `hash_equals`. Allowlist: comparações de tipo/estado não secretos, listadas por linha.
7. **Cifragem com chave pública como assinatura**: proibir `openssl_public_encrypt(` fora de `usuario.php:usuario_gerar_jwt`, `autenticacao.php` (funções existentes) e `cli/scripts/auth-cookie-generator.php` (allowlist até a REQ de migração de C-AUTH-006).
8. **Redirect com entrada crua**: proibir `header\(\s*['"]Location:.*\$_(REQUEST|GET|POST)` e `gestor_redirecionar\(\s*\$_(REQUEST|GET|POST)`; proibir `perfil_usuario_oauth_entregar_tokens(` sem passar por `perfil_usuario_oauth_redirect_permitido(` (depois do C-AUTH-004).
9. **Perfil vindo do request no cadastro**: em `perfil_usuario_signup`, o `$_REQUEST['plano']` precisa passar por `perfil_usuario_signup_perfil_plano(`.
10. **Interpolação SQL direta de superglobal**: proibir `(WHERE|AND|OR|LIKE|ORDER BY|LIMIT)[^;]*['"]\s*\.\s*\$_(REQUEST|GET|POST|COOKIE)\[` (uso direto sem helper). Hoje há 0 ocorrências: travar em zero.
11. **Helpers sem escape**: proibir novos chamadores de `banco_update_varios(`, `banco_insert_varios(`, `banco_insert_varios_tudo(`, `banco_delete_varios(` (hoje 0 chamadores).
12. **`unserialize(` sem `allowed_classes`**: padrão da REQ, aplicar em todo o escopo.

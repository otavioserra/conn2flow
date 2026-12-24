---
id: "BATCH-385"
req: "REQ-375"
title: "Encerrar OAuth antigo e exigir PAT: inventário, compatibilidade e plano"
status: "in-progress"
date: "2026-12-21"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-385 — REQ-375: inventário do OAuth antigo e contrato de migração para PAT

> As seções A a E são o retrato do Bloco 0, anterior ao código. O que foi implementado depois está na seção F.

Bloco 0 da [REQ-391 / BATCH-401]. Só leitura: **nenhum código foi alterado, nenhum teste foi executado, nenhum banco, Lab ou servidor foi consultado**. O autenticador antigo, a renovação e os tokens OAuth continuam ativos.

- Caminhos sem prefixo são relativos a `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req374`. Consumidores externos têm o repositório no início (`conn2flow-site/…`, `lumix/…`).
- **[V]** = verificado lendo o código. **[I]** = inferido; falta confirmar em execução ou com o operador.
- Do `environment.json` (árvore de governança) saíram só nomes de chaves e a classificação de formato da credencial (PAT, JWT ou vazia). Nenhum valor foi impresso.

## Resumo das conclusões

1. Os três canais OAuth (página, app, distribuído) usam **a mesma emissão, a mesma tabela e a mesma assinatura**. A única marca é a claim `scope`, e a página antiga aceita o `scope` que o cliente mandar. Token já emitido **não é distinguível com segurança** no servidor.
2. `POST /_api/oauth/refresh` é usado pelo **app** e pelo **deploy**. Fechá-lo hoje derruba os dois.
3. Essa mesma renovação troca qualquer `scope` por `read`, que o mapa de compatibilidade converte em `read`+`write`+**`deploy`**. Um refresh do app ou do distribuído de um administrador ganha deploy. É falha atual, com correção independente do corte.
4. `project:deploy` dos Labs, de `conn2flow-site` (conn2flow.com), demo, temp e beta ainda usa JWT/refresh. As outras instalações remotas já usam PAT.
5. O corte (410, renovação, exigência de PAT, retirada dos controles) **depende** da confirmação humana. Marca de canal, correção da renovação, testes 401×403, medição, CLI e guia são independentes.

---

## A) Matriz de compatibilidade

### A.1 Infraestrutura comum

| Peça | Onde | Fato |
| --- | --- | --- |
| Emissão | `gestor/bibliotecas/oauth2.php:56` | Access (1 h) e refresh (30 dias) por padrão: `gestor/config.php:250-253`. |
| Claims | `oauth2.php` 128-136 e 163-171 | `iss` = `HTTP_HOST`, `sub`, `pubID`, `exp`, `iat`, `scope`, `token_type`. **Sem `aud`, sem canal, sem `app_id`.** [V] |
| Registro | `gestor/db/migrations/20251104113023_create_oauth2_tokens_table.php:14-22` | Colunas: usuário, `pubID`, HMAC, validade, IP, user agent, `tipo` (`access`/`refresh`), criação. **Sem escopo, canal ou último uso.** [V] |
| Validação | `oauth2.php:253` | Assinatura, linha na tabela, HMAC, usuário ativo, hierarquia. Não confere `iss`. Devolve `scope` (linha 369). [V] |
| Renovação | `oauth2.php:443`; escopo na linha 537 | Apaga o refresh usado e emite outro par com o escopo do **parâmetro**, padrão `read`. O escopo assinado do refresh é ignorado. [V] |
| Limite FIFO | `oauth2.php:85-97` | 5 access tokens por usuário **somando todos os canais**: emissão antiga pode derrubar token do app ou do distribuído. [V] |
| Escopo efetivo | `gestor/bibliotecas/usuario.php:986-998` | `mobile`/`distributed` → `read`+`write`. Qualquer outro OAuth → `read`+`write`+`deploy`. [V] |

### A.2 Por consumidor

| Consumidor | Emissor | Marca do token | Renovação | Validador | Distinguível no servidor sem confiar no escopo pedido? | Quebra se cortar | Caminho para PAT |
| --- | --- | --- | --- | --- | --- | --- | --- |
| **OAuth antigo (página)** | `perfil_usuario_oauth_gerar_tokens()` `gestor/modulos/perfil-usuario/perfil-usuario.php:2083`, chamada em 2287 (senha) e 2515 (código por e-mail) | `oauth2_tokens`; `scope` vem de `$_REQUEST['scope']` | `POST /_api/oauth/refresh` | `oauth2_validar_token()` via `api.php:54-76` | **Não.** O cliente pode pedir `scope=mobile` ou `distributed`. [V] | Emissão manual da credencial OAuth de deploy | Meu Perfil → chaves de API (`perfil_usuario_ajax_api_token_gerar()`) |
| **App mobile** (`lumix/gestor_app`) | `api_auth_login()` `gestor/controladores/api/api-auth.php:304` | `scope=mobile` fixado pelo servidor; **vira `read` na 1ª renovação** | `/oauth/refresh`: `lumix/gestor_app/src/contexts/AuthContext.tsx:66`, disparado por 401 em `src/services/apiClient.ts:104-110` | `api_auth_usuario()` `api-auth.php:31` (**só OAuth**) e `api_authenticate()` nos módulos | **Não** hoje: página pode imitar `mobile`, e o app renovado perde a marca. [V] | Sem renovação, login de novo a cada 1 h. Com PAT obrigatório geral, o app para | Não recomendado: é sessão de pessoa. Contrato próprio |
| **Módulo distribuído (painel)** | `autenticacao_distribuido_gerar_tokens()` `gestor/bibliotecas/autenticacao.php:1326`, chamada por `modulo_distribuido_login_sucesso()` `modulo-distribuido-protocolo.php:211` | `scope=distributed` | Rota própria com HMAC: `api_module_central_refresh()` `api-module-central.php:215-250` | `modulo_distribuido_middleware_central()` `modulo-distribuido.php:815` (exige `distributed`, linha 821) | **Parcial.** O canal é autenticado por HMAC da instalação; o token, só pelo `scope`, que a página imita. Não está preso ao `app_id`. [V] | Painel cai para login; cada instalação reconecta | Não recomendado: contrato máquina a máquina por HMAC |
| **Distribuído, canal de banco/rotina** | — | HMAC e sessão de canal; o Bearer enviado é opcional (`modulo-distribuido.php:347`) | — | Assinatura HMAC (`api-module-central.php:71`) | **Sim** (HMAC + cadastro) | Nada | Não se aplica |
| **CLI: deploy, recover, update por API** | Página (JWT) ou perfil (PAT). A CLI **não emite** nada | `api.access_token` do `environment.json`: `deploy-project-v2.sh:40-55`, `ProjectApiClient.php:49-52` | Em 401, `renew-token.sh:145` → `/_api/oauth/refresh` (`deploy-project-v2.sh:468-485`, `recover-project.sh:193`, `update-system.sh:280`) | `api_authenticate_privilegiado()` `api.php:209`: perfil em `AUTH_API_ALLOWED_PROFILES` e escopo `deploy` | PAT **sim** (prefixo e tabela própria). JWT **não** | Deploy de quem tem JWT falha em 401 sem renovação | **Direto:** PAT com `deploy` no mesmo campo |
| **`update:core`, conflitos, rollback** | Idem | Idem | **Não renovam**; 401 pede troca do token (`ProjectApiClient.php`, `describeError`) | Idem | Idem | Idem | Idem |
| **`manager:update-all` por SSH** | — | Sem token | — | Chave SSH | — | Nada | Não se aplica |
| **`auth:cookie`** | `cli/scripts/auth-cookie-generator.php` | JWT de sessão web (`usuarios_tokens`), não OAuth | — | Sessão web | **Sim** | Nada | Não se aplica |
| **MCP** | Perfil | PAT `mcp:*` | Não há | `api_mcp_handle()` recusa quem não é PAT (`api-mcp.php`, `empty($auth['api_token'])`) | **Sim** | Nada | **Já exige PAT** |
| **Host Manager (atualização dos clientes)** | `host_manager_orchestrator_issue_api_token()` `conn2flow-site/gestor/modulos/host-manager/includes/orchestrator-provisioning.php:441-460` | PAT gravado direto no banco do cliente, escopo `system:update`, **sem `escopos_versao` e sem validade** | Não há | Vale como **PAT legado** (`usuario.php:992-993` → `deploy`) | **Sim** (PAT) | Nada ao cortar OAuth. **Quebra se cortar PAT legado** ou exigir escopo do catálogo: `system:update` não existe nele | Reemitir com `deploy`, `escopos_versao=2` e validade (repositório do Site) |
| **Script 3D do Site** | Reusa o `environment.json` | JWT | `/pt-br/_api/oauth/refresh`: `conn2flow-site/ai-workspace/pt-br/scripts/3d-catalog/create-car-catalog-ptbr.mjs:341-363` | `api_handle_modulo()` | Não | Script para | PAT `write`; perfil precisa do módulo (`api.php:1739`) |
| **Publicador MKT** | Perfil | PAT (`conn2flow-mkt/tools/c2f_mkt_publisher.py:16,250`) | — | `api_handle_modulo()` | Sim | Nada | **Já usa PAT** |
| **Hooks de módulo do Site** (`presentations`, `publisher-social-media`) | — | Aceitam os dois; só conferem `write` se for PAT (`presentations.hooks.php:14-20`) | — | `api_authenticate(true)` | — | Nada para PAT | Já aceitam |
| **Hook `busca-clinica`** | — | Chama `api_auth_usuario()`, que **só aceita OAuth** (`lumix/gestor/modulos/busca-clinica/busca-clinica.api.php:37`) | — | `oauth2_autorizar_requisicao()` | — | Para se `/auth` deixar de aceitar a sessão do app | PAT devolve 401 aqui; ajustar só se houver integração externa |
| **OAuth do Photon** (`oauth-client.php`, `photon_atlas/oauth_security.py`) | Servidor FastAPI | Outro emissor e outro banco | Própria | Própria | **Sim** | Nada | Fora do escopo |
| **Login social, `oauth-callback`, `social-login`** | Google/Meta | Sessão web | — | `gestor/bibliotecas/oauth.php` | **Sim** | Nada | **Fora do corte** |

Sem consumidor encontrado: `conn2flow-nexus`, `conn2flow-home`, `transformamp` (só o deploy, já em PAT) e `conn2flow-app` (guarda a especificação: `memory/SPEC.md:54` define a renovação em `/_api/oauth/refresh`; o código do app está em `lumix/gestor_app`). O instalador não cita `AUTH_API_*` nem as páginas. A extensão VS Code apenas cria campos `access_token`/`refresh_token` vazios (`projectsManager.ts:716-717`).

### A.3 Credenciais no `environment.json` (somente formato)

| Formato | Projetos |
| --- | --- |
| **PAT** | `transformamp`, `snapphoton`, `snapphoton-dev`, `ia-parceria`, `ia-parceria-prod`, `project-test`, `conn2flow-site-integ-distribuido-lab` (com refresh JWT remanescente) |
| **JWT + refresh, remotos** | `conn2flow-site`, `conn2flow-demo`, `conn2flow-site-temp`, `conn2flow-site-beta` |
| **JWT + refresh, locais/Labs** | `conn2flow-site-local`, `conn2flow-site-distribuido-local`, `conn2flow-site-distribuido-lab`, `conn2flow-site-integ-lab`, `transformamp-local`, `snapphoton-local`, `snapphoton-req114`, `snapphoton-req115`, `snapphoton-req115-integration`, `website-conn2flow-local` |
| Vazio | `conn2flow-v31-local`, `conn2flow-meusite-local`, três `*-inspecao` |

Não foi verificado se cada JWT ainda está válido, nem se o projeto ainda está em uso.

### A.4 Falhas atuais encontradas

| # | Achado | Evidência | Efeito |
| --- | --- | --- | --- |
| F1 | **Renovação eleva privilégio.** `/_api/oauth/refresh` aceita refresh `mobile` e `distributed` e devolve `read`, que vale `deploy` | `api.php:1539` sem escopo → `oauth2.php:537` → `usuario.php:998` | Só alcança deploy se o perfil estiver em `AUTH_API_ALLOWED_PROFILES`. Contorna a recusa explícita de `distributed` (`usuario.php:871`). [V no código; falta teste HTTP] |
| F2 | **App perde escrita no CRUD após 1 h.** O token renovado (`read`) não grava no motor `api-crud`, que exige `write` ou `mobile` | `gestor/bibliotecas/api-crud.php:187-197` | Recusa 403 em escrita. A busca clínica não usa esse motor. [V] |
| F3 | Controles "2FA para Chaves de API" **não valem para PAT**, só para a página antiga | `perfil-usuario.php:2100-2102`; `perfil_usuario_ajax_api_token_gerar()` não consulta | O texto do Ambiente promete mais do que faz. [V] |
| F4 | Token da página é gravado **antes** do segundo fator | `perfil-usuario.php:2287-2289` | Não é entregue, mas ocupa vaga no FIFO. [V] |
| F5 | POST nas páginas passa por CSRF antes do roteador | `gestor/gestor.php:4070-4074` | Um 410 posto só no módulo não cobre POST sem token. [V] |

---

## B) Independente × dependente

Critério: é independente só o que não fecha emissão, renovação ou uso de credencial válida, nem impede reemitir credencial de deploy.

### B.1 Itens avaliados

| Item | Quem usa hoje | Classificação |
| --- | --- | --- |
| **410 nas duas páginas** | Nenhum programa dos repositórios. Uma pessoa, para obter ou recuperar o par OAuth do deploy. Distribuído e app **não** passam por elas | **Dependente.** Existe alternativa (PAT), mas 14 projetos ainda têm JWT; se o refresh de um deles vencer, a reemissão OAuth deixa de existir |
| **Redirecionamento `/_api/oauth/`** (`api.php:1885-1888`) | Nenhum consumidor encontrado | **Independente.** É só um atalho para a página, que continua aberta. Responder 410 JSON. Risco residual: terceiro desconhecido |
| **Bloquear renovação legada** | App; `renew-token.sh`/`renovar-token.sh` (deploy, recover, update por API); script 3D | **Dependente.** Quebra app e deploy |
| **Recusar `distributed` na renovação genérica** | Ninguém: o distribuído usa a rota própria | **Independente** (corrige F1) |
| **Preservar `mobile` na renovação** | App | **Independente** (corrige F1 e F2) |
| **Exigir PAT nas rotas externas** | Deploy por JWT, script 3D, app em `/_api/{modulo}` e terceiros | **Dependente** |
| **401×403** | Todos | **Já atende** nas rotas REST/privilegiadas: 401 em `api.php:175-196`; 403 em `api.php:209-221` e `252-261`; MCP idem. **Independente:** testes que fixam a matriz. No corte, OAuth antigo no MCP muda de 403 para 401 |
| **Retirar os 5 `AUTH_API_METHOD_*`/`AUTH_API_2FA_*`** | Só a página (`perfil-usuario.php:2100-2102`, `2164-2165`) e o Ambiente | **Dependente**, junto do 410. Retirar antes deixaria a página ativa sem controle |
| **Retirar `AUTH_API_ALLOWED_PROFILES`** | Emissão de PAT (`perfil-usuario.php:4966`), rota de deploy (`usuario.php:843`), cadastro público da REQ-374 (`cadastro-publico.php:185`) | **Não retirar.** Não é exclusivo do fluxo antigo |

### B.2 Pode ser implementado já

1. **Marca de canal pelo servidor.** Claim assinada `oauth_canal` com valor fixo por emissor: `mobile`, `distribuido` ou `legado`. A página nunca a escolhe. Aditivo, sem DDL. O nome não pode ser `canal`: `api-crud.php:190` já usa `$usuario['canal']` para MCP.
2. **Renovação segura.** Preserva `mobile`, recusa `distributed` na rota genérica e mantém `read` nos demais, para o deploy atual seguir igual.
3. **`/_api/oauth/` sem `refresh`** responde 410 JSON, sem `Location`.
4. **Política do corte, inativa por padrão**, como função pura e testada. Nenhuma rota muda enquanto não for ligada.
5. **Medição agregada** (seção E).
6. **CLI.** Reconhecer PAT; com PAT recusado, não tentar renovar e indicar a troca; com JWT, avisar que será encerrado. JWT continua funcionando.
7. **Testes da matriz** 401×403 e de regressão do app, distribuído, MCP e deploy.
8. **Guia** de substituição por PAT, PT-BR e EN.

Limite do item 1: token emitido **antes** da marca continua indistinguível. Aceitar `scope=mobile` sem a marca reabriria a imitação.

### B.3 Fica isolado até a confirmação

- 410 nas páginas, por caminho e por opção.
- Renovação restrita ao canal `mobile` marcado.
- PAT obrigatório nas rotas externas; OAuth antigo → 401.
- Exigência da marca `distribuido` no middleware central.
- Retirada dos cinco controles do Ambiente, das exceções de `gestor.php:1182-1183`, recursos e documentação.
- Qualquer publicação que ligue a política.

---

## C) Contrato de migração para confirmação humana

| # | Pergunta fechada | Recomendação |
| --- | --- | --- |
| 1 | O app mantém sessão própria (`/_api/auth/*` + renovação), sem PAT? | **Sim.** PAT dentro de app seria credencial longa em aparelho |
| 2 | No corte, usuários do app fazem **um novo login**? | **Sim.** Sessões antigas não são distinguíveis |
| 3 | O distribuído mantém token próprio, renovado só por HMAC, e marcado na renovação, sem reconectar? | **Sim.** O access vence em 1 h; o bundle ativo se renova ao ser usado |
| 4 | Todo deploy passa a PAT com escopo `deploy`, trocado **antes** do corte em cada instalação? | **Sim** |
| 5 | Validade do PAT de deploy: 90 dias, 180 dias ou sem validade? | **90 dias**, com aviso no guia |
| 6 | PAT legado (sem `escopos_versao`) continua valendo nesta REQ? | **Sim**, inclusive o do Host Manager. Reemissão vira item próprio |
| 7 | Há integração de terceiro usando `/oauth-authenticate/` ou `/_api/oauth/refresh`? | Responder **sim/não**. Se sim, listar antes do corte |
| 8 | Ambos os Labs primeiro, com 7 dias sem uso residual, e só depois produção em autorização separada? | **Sim** |
| 9 | Emitir PAT passa a exigir 2FA? (hoje não exige) | **Item separado**; não bloquear o corte |

### Ordem

1. Publicar a parte independente nos Labs e ligar a medição.
2. Gerar PAT `deploy` em cada instalação com JWT, trocar `api.access_token`, esvaziar `api.refresh_token` e provar o acesso.
3. Trocar o script 3D e terceiros confirmados.
4. Validar app (novo login, renovação) e distribuído (renovação, painel).
5. Ligar o corte em `conn2flow.local`, depois em `distribuido-conn2flow.local`.
6. Aguardar o período acordado e retirar controles e código morto. Produção exige autorização própria.

A troca de credenciais e a geração de PAT são ações do operador. Não foram feitas.

### Contingência, sem reabrir o autenticador antigo

| Canal | Se falhar | Ação |
| --- | --- | --- |
| Deploy | 401 após o corte | Gerar PAT no perfil. Sem acesso à API: SSH, onde configurado |
| Instalação remota sem SSH | Painel acessível | PAT pelo perfil. Painel inacessível: acesso ao servidor pelo operador |
| App | Não renova | Novo login. Se `/_api/auth` falhar, reverter só a regra do canal `mobile` |
| Distribuído | Volta ao login | Reconectar a instalação. Reverter só a exigência da marca `distribuido` |
| Host Manager | 401/403 no cliente | Reemitir o PAT do cliente |
| Terceiro desconhecido | 410/401 | Emitir PAT com escopo mínimo |

---

## D) Plano da parte independente (Bloco 3, dois donos)

Assinaturas combinadas:

```php
// gestor/bibliotecas/oauth-canais.php (novo, funções puras)
const OAUTH_CANAL_MOBILE = 'mobile';
const OAUTH_CANAL_DISTRIBUIDO = 'distribuido';
const OAUTH_CANAL_LEGADO = 'legado';
function oauth_canal_de_claims(array $claims): string;                     // ausente/desconhecido => legado
function oauth_renovacao_decidir(array $claims, bool $corteAtivo = false): array; // ['permitido','scope','oauth_canal','motivo']
function oauth_corte_ativo(?array $env = null): bool;                      // só 'true' exato liga; padrão false
function oauth_uso_tipo(?array $auth): string;                             // pat|pat-legado|mobile|distribuido|legado|invalido

// gestor/bibliotecas/oauth2.php
oauth2_gerar_token_client_credentials(['...', 'oauth_canal' => string]);   // omitido => legado
oauth2_validar_token([...]): array|false;                                  // acrescenta 'oauth_canal'
oauth2_renovar_token(['refresh_token' => string, 'scope' => ?string, 'oauth_canal' => ?string]);
```

Regra de `oauth_renovacao_decidir` sem corte: `distributed` → recusa; `mobile` → preserva `mobile`; demais → `read`, como hoje. A decisão ocorre **depois** de validar assinatura e linha, e **antes** de apagar o refresh. A rota HMAC informa o próprio canal.

| Dono A — servidor | Dono B — testes, CLI e guia |
| --- | --- |
| `gestor/bibliotecas/oauth-canais.php` (novo) | `tests/Unit/PHP/OauthCanaisReq375Test.php` (novo) |
| `gestor/bibliotecas/oauth2.php` | `tests/Unit/PHP/ApiCompatibilidadeReq375Test.php` (novo) |
| `gestor/bibliotecas/autenticacao.php` (só emissor distribuído) | `tests/Fixtures/ApiCompatibilidadeReq375Harness.php` (novo) |
| `gestor/controladores/api/api.php` | `ai-workspace/en/scripts/api/renew-token.sh` e `ai-workspace/pt-br/scripts/api/renovar-token.sh` |
| `gestor/controladores/api/api-auth.php` | `ai-workspace/en/scripts/projects/deploy-project-v2.sh`, `recover-project.sh`, `update-system.sh` |
| `gestor/controladores/api/api-module-central.php` | `cli/src/Support/ProjectApiClient.php` e o teste dele |
| Mensagens da API em `gestor/resources/{pt-br,en}/variables.json` | `ai-workspace/{pt-br,en}/docs/reference/api/oauth.md`, `index.md`, `libraries/oauth2.md` e guia novo em `docs/guides/` |
| Registro em `gestor/config.php` e gerados (`VariaveisData.json`, allowlist do Demo) | Nenhum arquivo de `gestor/` |

- `perfil-usuario` e `admin-environment` **não são tocados** nesta parte; evita conflito com 374, 385 e 378. A página omite o canal e nasce `legado`.
- `gestor/config.php`, `variables.json` e gerados devem ser serializados com os blocos 1 e 2.
- Dono B escreve os testes contra as assinaturas antes do código de A.

Testes mínimos: refresh `mobile` não ganha `deploy` e mantém escrita no CRUD; refresh `distributed` recusado na rota genérica **sem ser consumido**; página com `scope=mobile` nasce `legado`; deploy JWT segue renovando com o corte desligado; PAT expirado, revogado e dono inativo → 401; escopo, perfil ou módulo insuficiente → 403; MCP só PAT; `/_api/oauth/` → 410 sem `Location`; logs sem credencial.

Para o corte isolado: o 410 deve ficar em `gestor_start()` logo após `gestor_config()` (idioma e barra já normalizados) e **antes** da sessão e do CSRF, com segunda guarda no `switch` por opção (`perfil-usuario.php:5492-5493`) para registros SQL com caminho alterado.

---

## E) Uso residual agregado

O que já existe, sem código novo:

| Fonte | Mede | Limite |
| --- | --- | --- |
| `api_rate_limits`, rota `POST:oauth` | Chamadas a `/_api/oauth/*` por janela | `subject` contém IP ou `user:<id>`: agregar só por rota e dia, sem exibir. Conta tentativas; não separa app de deploy |
| `oauth2_tokens` por `tipo` e dia | Emissões não vencidas | Não separa canal nem mostra uso; vencidos são apagados |
| `usuarios_api_tokens.ultimo_uso` | Adoção de PAT | Só o último uso |
| Log do servidor web, por caminho e status | Visitas às duas páginas | Contar por rota e dia; não extrair query string |

Proposta sem DDL: reutilizar `api_rate_limit_contabilizar($route, $subject, $windowStart)` (`api.php:101`) com janela diária.

- `route`: `USO:<tipo>:<grupo>`; tipo da função `oauth_uso_tipo`; grupo `project`, `system`, `mcp`, `modulo`, `auth` ou `renovacao`.
- `subject`: sempre o literal `agregado`. Nunca usuário, IP, user agent, prefixo, hash ou token.
- Uma contagem por requisição; falha da medição não derruba a chamada.
- As duas páginas entram na conta junto com o corte (visitas recusadas); antes disso, usar o log do servidor web.

```sql
SELECT route, FROM_UNIXTIME(window_start, '%Y-%m-%d') AS dia, SUM(request_count) AS total
FROM api_rate_limits WHERE route LIKE 'USO:%' GROUP BY route, dia ORDER BY dia, route;
```

Critério sugerido para o corte: 7 dias com `USO:legado:*` zerado em cada instalação, descontada a renovação do app ainda sem marca. Tokens `mobile` anteriores à marca aparecem como `legado` até o novo login.

---

## F) Implementado — servidor (dono A, Bloco 3; corte definitivo em 21/12/2026)

Só local, sem commit nem publicação. **O OAuth antigo está encerrado no código, sem chave para reabrir** (decisão do operador no BATCH-401). Substitui a versão anterior desta seção, que descrevia a chave `OAUTH_LEGADO_ENCERRADO`.

### F.1 O que mudou

| Item | Onde | Efeito |
| --- | --- | --- |
| Páginas `oauth-authenticate` e `oauth-authenticate-2fa` | topo de `gestor/gestor.php` e `switch` de `perfil-usuario.php` | 410 com texto em pt-BR ou en, antes de manutenção, configuração, banco, sessão e CSRF. A guarda por opção cobre registro com outro caminho |
| Fluxo antigo | `perfil-usuario.php` | Formulário, 2FA da API, redirecionamento e emissão removidos do código. Registros no banco e recursos no disco preservados (DEC-136) |
| Emissão, uso e renovação | `oauth2.php`, `oauth-canais.php` | Só `mobile` e `distribuido`. Token legado ou sem a claim `oauth_canal` recebe 401 |
| Renovação do app | idem | `mobile` continua `mobile`, sem ganhar `deploy` |
| Renovação do distribuído | `api-module-central.php` | Só pela rota HMAC. Única exceção: ela aceita o refresh `distributed` anterior à marca, porque a instalação já foi autenticada |
| Escopos sem PAT | `usuario_api_escopos_efetivos()` | `mobile` = `read`+`write`; qualquer outro = nenhum. O distribuído recebe 403 em `/_api/{modulo}` |
| Rotas `project` e `system` | `usuario_api_rota_privilegiada_autorizada()` | Exigem PAT e perfil de `AUTH_API_ALLOWED_PROFILES` |
| Mensagem do 401 | `api-credencial-invalida` em `resources/{pt-br,en}/variables.json` | Indica o PAT, sem redirecionar |
| `/_api/oauth/` (exceto `refresh`) | `api.php` | 410 JSON |
| Site restrito e sitemap | `bibliotecas/gestor.php`, `sitemap.php` | Isenções das duas páginas retiradas; continuam fora do sitemap |

PAT antigo (sem versão de escopos) e PAT `system:update` do Host Manager continuam valendo.

```php
oauth_canal_normalizar($canal): string
oauth_canal_de_claims(array $claims): string
oauth_canal_ativo(string $canal): bool
oauth_renovacao_decidir(array $claims, ?string $canalRota = null): array   // ok | encerrado | canal-distribuido | canal-incompativel
oauth_encerrado_rota($caminho): bool
oauth_encerrado_responder(string $idioma): never
```

Removidas: `oauth_corte_ativo()` e `oauth_corte_permite()`.

### F.2 Antes e depois por canal

| Canal | Antes | Depois |
| --- | --- | --- |
| Página antiga | Formulário, 2FA e tokens na URL | 410 |
| Token da página, ou sem marca | Aceito, com `deploy` conforme o escopo | 401 no uso e na renovação |
| App marcado | Ao renovar virava `read` e ganhava deploy | Continua `mobile`; deploy 403 |
| App sem marca | Aceito | 401; a pessoa entra de novo |
| Distribuído na API geral | `read`+`write` | 403 |
| Distribuído sem marca | Aceito | O Central recusa o access; o cliente renova por HMAC e abre o painel sem reconectar |
| PAT, inclusive antigo | Aceito | Aceito |

### F.3 Contingência

Não há reabertura. Integração parada: gerar PAT em Meu Perfil → Chaves de API. App: novo login. Distribuído que não se recuperar: conectar de novo pelo fluxo do módulo. Publicar o Central antes ou junto dos clientes.

### F.4 Medição

Linhas `USO:<tipo>:<grupo>` em `api_rate_limits`, janela diária em UTC, `subject` fixo `agregado`. A consulta da seção E vale.

- Custo: um UPSERT, sem leitura, só quando há Bearer não granular, e um por renovação.
- Credencial do OAuth antigo agora conta em `invalido`, junto de access vencido. O critério de `USO:legado:*` zerado, da seção E, ficou sem uso.
- Falha da escrita não afeta a resposta.

### F.5 Testes

`OauthCanais`, `OauthRenovacao`, `ApiCompatibilidade` e `DistribuidoRecuperacao` (`tests/Unit/PHP/*Req375Test.php`) e `OauthEncerradoReq375IntegracaoTest` (Core inteiro por HTTP). Dez mutações do corte, todas reprovadas por ao menos um teste. O 410 com a manutenção ligada foi conferido por HTTP numa cópia isolada (login 503, páginas 410).

```
php vendor/bin/phpunit --filter Req375
```

Pendente: `cli/demo-wasm.allowlist` (dono Z) e conferência nos Labs com MySQL.

---

## G) Implementado — CLI, scripts e guia (dono B, Bloco 3)

Só local, sem commit nem publicação. O corte foi confirmado pelo operador durante o bloco (BATCH-401, "Decisões do operador sobre a REQ-375"). **Os textos deste dono já descrevem o corte; o servidor que o aplica é de outro executor e precisa ser conferido contra eles.** As seções B, C e F.3 ficam como retrato anterior à decisão.

### G.1 Comportamento

| Item | Efeito |
| --- | --- |
| Reconhecimento | PAT pelo prefixo `c2f_pat_` (`USUARIO_API_TOKEN_PREFIXO`) |
| PAT com 401 | CLI, deploy (en e pt-br), recover, update-system e renovação não chamam `/oauth/refresh`; mandam trocar a chave em Meu Perfil → Chaves de API. Inclui os `renew-token-debug`, que apagariam o PAT |
| 403 | Explica escopo e perfil |
| Token antigo | Continua aceito e renovado (Core anterior). Um aviso por execução, em stderr, mandando criar o PAT antes de atualizar o Core |
| Token antigo recusado | Renovação 401/410, ou chamada 410: mensagem para criar PAT, sem nova tentativa |
| Segredos em `ps` | Cabeçalho Bearer e refresh token vão por stdin; tokens novos vão ao `jq` por ambiente |
| Diagnósticos | `teste-renovacao-token.sh`, `test-token-renewal.sh`, `teste-correcao-deploy.sh` e `test-deploy-fix.sh` mostram o tamanho, não pedaços do token |

Libs: `ai-workspace/{en,pt-br}/scripts/lib/api-token-kind.sh`. Guia: `ai-workspace/{pt-br,en}/docs/guides/replace-oauth-with-pat.md`. Referências: `reference/api/{oauth,index}.md`, `reference/libraries/oauth2.md` (bloco regenerado) e `docs/index.md`.

### G.2 Testes

`tests/Unit/PHP/CliTokenPatReq375Test.php`: `php -S` local, tokens sintéticos, cópia dos scripts em diretório temporário, `curl` e `jq` interpostos registrando argumentos. No Windows com Git Bash: 35 testes e 974 asserções aprovados. O mesmo teste contra o `HEAD` exportado: 32 falhas e 2 erros de 35.

```
php vendor/bin/phpunit --filter CliTokenPatReq375
php vendor/bin/phpunit --filter 'CliTokenPatReq375|Req355DeployTls|AtualizacoesExecucao|ProjectUpdateSystemVm|RecoverFiles|SecurityStaticGuard|UpdateConflicts|UpdateCore|UpdateResolve|UpdateRollback|CliProject|Docs'
```

Segundo comando: 159 testes, 4986 asserções, 2 pulados (casos só de Linux). Antes, no `HEAD`, o conjunto sem `Docs` e sem os testes novos: 69 aprovados, 2 pulados.

### G.3 Riscos e pendências

- Atualizar o Core pela API com token antigo tende a falhar no meio (os passos seguintes já rodam no servidor novo). Colocar o PAT no `environment.json` antes.
- Os scripts não foram executados em Linux nem contra instalação real; `-H @-` exige curl 7.55 ou mais novo.
- Não corrigido, anterior a este lote: `renew-token.sh`/`renovar-token.sh` imprimem o token novo em stdout (é o contrato com os chamadores, e aparece na tela se rodados à mão); os `*-debug` anulam as credenciais quando a renovação falha; os scripts pt-br não usam `lib/api-tls.sh`.
- O servidor deve responder 401 ou 410 às recusas do corte; outro código não dispara a orientação.

## PAT dos Labs e do beta (troca de credencial, 21/12/2026)

Feito antes do corte, por decisão do operador (BATCH-401). Nenhum código foi publicado. Todos os PATs: dono `id_usuarios=1` (o mesmo do JWT anterior), escopo `deploy`, 90 dias, nome `deploy c2f – <projeto> – 2026-12`, vencimento **21/03/2027**.

`deploy` é o mínimo: `/_api/project/*` e `/_api/system/*` só exigem ele, mais o perfil em `AUTH_API_ALLOWED_PROFILES`.

| Projeto | Instalação | Core | Criação |
| --- | --- | --- | --- |
| `conn2flow-dev1-local` | `dev1-conn2flow.local` | 3.3.0 | função do Core |
| `conn2flow-dev2-local` | `dev2-conn2flow.local` | 3.3.0 | tela Meu Perfil |
| `conn2flow-site-local` | `conn2flow.local` | 3.3.0 | função do Core |
| `conn2flow-site-integ-lab` | `conn2flow.local` | 3.3.0 | função do Core |
| `conn2flow-site-distribuido-lab` | `distribuido-conn2flow.local` | 3.3.0 | função do Core |
| `transformamp-local` | `transformamp.local` | 3.1.6 | função do Core |
| `snapphoton-local` | `snapphoton.local` | 3.3.0 | tela Meu Perfil |
| `website-conn2flow-local` | `website-conn2flow.local` | 2.10.12 | tela Meu Perfil |
| `conn2flow-site-beta` | `beta.conn2flow.com` | 3.3.0 | tela Meu Perfil |

- **Função do Core** (`usuario_api_token_gerar()` por CLI, como o usuário da instalação): usada onde já havia sessão da CLI do administrador. `auth:cookie` apaga a sessão anterior e derrubaria a de outro agente.
- **Escopo em Core antigo:** 3.1.6 e 2.10.12 não aplicam escopos. Nesses dois, o PAT vale como legado (`read`, `write`, `deploy`), inclusive depois de atualizar o Core. Para restringir, emitir outro após a atualização.
- **`environment.json`:** mudaram só `api.access_token` (PAT) e `api.refresh_token` (esvaziado, para a CLI não trocar o PAT por JWT) dessas nove entradas. O par antigo ficou apenas em `dev-environment/data/environment.json.bak-req375-pat-2026-12-21`, legível só pelo usuário do operador.
- **Prova de leitura:** com o cliente da `main` e o da worktree, `system/update action=version` e `project/conflicts` deram 200 com o PAT e 401 com um PAT falso. No `website`, o Core não tem essas leituras: PAT passa pela autenticação (400, falta `action`) e o falso recebe 401. Nenhum deploy foi executado com os PATs.
- **CLI PHP no Windows contra o beta:** `update:core` e `update:conflicts` falham em TLS porque o PHP local não tem `curl.cainfo`. Não depende do token. Com `php -d curl.cainfo=<ca-bundle do Git>` funcionou; o `curl` do `project:deploy` não é afetado.
- **Pulados:** `conn2flow-site-distribuido-local` (404, instalação desligada); `snapphoton-req114`, `-req115` e `-req115-integration` (origem inexistente e refresh vencido); `conn2flow-meusite-local` (inexistente); `conn2flow-v31-local` (sem credencial); `project-test` e `conn2flow-site-integ-distribuido-lab` (já tinham PAT).
- **Reversão por projeto:** copiar do backup só o objeto `api` daquela entrada (em `dev1` e `dev2`, remover `api`) e revogar o PAT em Meu Perfil → Chaves de API. Não restaurar o arquivo inteiro: ele é compartilhado. Vale só enquanto a instalação não receber o corte.

---

## Estado e pendências

- [x] Inventário, matriz, separação, contrato, plano e medição propostos.
- [ ] Revisão do Arquiteto de Execução.
- [x] Respostas humanas às perguntas da seção C (BATCH-401).
- [x] Servidor da parte independente (dono A, seção F).
- [x] CLI, scripts e guia (dono B, seção G).
- [x] Reprodução de F1 e F2 por teste local.
- [ ] F1 e F2 conferidas nos Labs.
- [x] Corte definitivo no servidor (seção F), só local.
- [ ] Labs e homologação do corte.

Não verificado: validade real dos JWT, versão do Core em cada instalação remota, uso atual do app em aparelhos, terceiros fora destes repositórios e código dentro de `temp/`, backups e árvores antigas.

## Evidência final (REQ-391 / BATCH-401, 21/12/2026, 20:20–20:32)

Windows, PHP 8.5.8, SQLite, só dados sintéticos. Sem commit, deploy, Lab ou banco real. Conjunto de 6966 arquivos (rastreados e novos não ignorados) com o mesmo SHA-256 antes e depois da rodada: `0ddbbc2347241c5ab05d8384bf40c2c3c7d2e44fded130dc464eee8b4bb56060`. Depois dela só estas seções de evidência foram escritas.

| Rodada (todas com saída 0) | Testes | Falhas | Pulados |
| --- | --- | --- | --- |
| PHPUnit Unit | 2996 (35486 asserções) | 0 | 13 |
| PHPUnit Integration | 134 (13105 asserções) | 0 | 5 |
| `--filter Cli` (Unit) | 105 | 0 | 0 |
| DemoWasmBundle | 10 (4500 asserções) | 0 | 0 |
| Vitest | 1464 em 128 arquivos | 0 | 0 |
| Playwright REQ-385 | 7 | 0 | 0 |
| Playwright REQ-378 | 7 | 0 | 0 |
| Grupo `Api\|Oauth\|ModuloDistribuido\|Usuario\|Mcp\|ProjectUpdateDist`, 3 vezes | 705 cada | 0 | 3 cada |

Pulados: ferramentas ou serviços ausentes nesta máquina (bash com jq e rsync do Lab, extensão `posix`, GD sem PNG, MariaDB descartável e `CONN2FLOW_RUN_DB_TESTS=1`).

Deste lote: 58 testes PHP `Req375` (1889 asserções), sem falhas. `CoreHardeningReq327Test` passou a emitir com `oauth_canal=mobile`, porque o emissor sem canal é recusado pelo corte. Guias `replace-oauth-with-pat.md` (PT e EN) conferidos com os códigos do servidor.

Não provado: MySQL/MariaDB, Linux, scripts contra instalação real, app em aparelho, distribuído real, Labs e homologação do corte. Não há spec Playwright próprio do OAuth antigo.

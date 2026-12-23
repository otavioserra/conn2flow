---
id: "BATCH-384"
req: "REQ-374"
title: "Cadastro público fechado por padrão e controle em Ambiente"
status: "pending-validation"
date: "2026-12-18"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "supervisionado"
---

# BATCH-384 — REQ-374: Cadastro público fechado por padrão e controle em Ambiente

## Proveniência e Concorrência (REQ-077)

- **Repositório alvo**: `conn2flow`
- **Raiz original**: `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow` (em `feat/req-372-editbar-embed-e-widgets-mobile`, com alterações não commitadas da REQ-372 e intakes de memória preservadas intactas).
- **Worktree isolada (autorizada pelo operador)**: `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req374`, branch `feat/req-374-sistema` criada a partir de `main` (`8304c48c6de58ca9df8d3795343bccaa0235e916`).
- **Junctions temporárias na worktree (para auditar/remover antes de `git worktree remove`)**: `node_modules`, `vendor`, `dev-environment/data`.

## Escopo Implementado

1. **Política central e guarda no servidor (`gestor/bibliotecas/cadastro-publico.php`, carregada por `gestor/bibliotecas/gestor.php`)**:
   - Chave `.env`: `SIGNUP_PUBLIC_ENABLED=true|false`. Ausente, vazio ou qualquer valor diferente do texto exato `true` mantém o cadastro **fechado** (falha fechada).
   - `cadastro_publico_estado($env)`: retorna `['aberto' => bool, 'origem' => 'env'|'ausente'|'invalida']`.
   - `cadastro_publico_decidir($finalidade, $contexto, $politica, $canal)` e `cadastro_publico_permitido(...)`:
     - Finalidades públicas (`nativo`, `oauth-novo`): exigem política aberta **ou** canal autorizado validado no servidor.
     - Finalidades livres (`login`, `recuperacao`, `convite`, `administrativo`, `contratacao`): sempre liberadas por esta política, mantendo suas travas próprias.
     - Qualquer outra finalidade: recusada (falha fechada).
   - `cadastro_publico_perfil_elegivel($perfil, $idioma, $privilegiado)`: exige perfil ativo (`status='A'`), no idioma da requisição e não privilegiado (`id !== 'administradores'` e fora de `AUTH_API_ALLOWED_PROFILES`).
   - `cadastro_publico_auditar($decisao, $canal)`: grava log em `logs/cadastro-publico-YYYY-MM-DD.log` sem PII e sem segredos.

2. **Guarda no cadastro nativo, OAuth e links (`gestor/modulos/perfil-usuario/`)**:
   - `perfil_usuario_signup()`: verifica `cadastro_publico_decidir('nativo', ['canal' => 'signup'])` **antes** de `signup.start`, limites, CAPTCHA, banco, sessão, e-mail ou provisionamento.
   - `perfil_usuario_signup_fechado($decisao)`:
     - Em envio (`POST` ou `_gestor-signup`): responde HTTP **403** imediatamente, sem redirecionar e sem efeitos colaterais.
     - Em visita `GET`: suporta redirecionamento informativo opcional do projeto via filtro `cadastro-publico` / `fechado.redirecionar` (apenas caminho relativo local, sem criar conta); caso contrário exibe a página fechada **sem `<form>` e sem `<input>`** (`cadastrar-no-sistema.html` PT-BR e EN, versão `1.11` / `1.12`).
   - Fluxo aberto: aceita somente `POST` (405 em GET com `_gestor-signup`), mantém proteção CSRF global do roteador + limites + CAPTCHA, valida perfil padrão (`perfil_usuario_signup_perfil_padrao()` — ativo, único no idioma, não privilegiado), valida `plano` por idioma/ativo/único/elegível, entrega aos hooks `signup.banco` e `signup.email` **somente** `$planoValidado` (nunca `$_REQUEST['plano']` cru) e revalida `cadastro_publico_permitido('nativo')` imediatamente antes da gravação.
   - `oauth.usuario-novo`: mediado por `cadastro_publico_decidir('oauth-novo', ['canal' => 'oauth', 'provedor' => $provider])`, com segunda verificação antes de vincular a conta.
   - Ocultação de links `signup/`: removidos em `signin`, `forgot-password`, `forgot-password-confirmation`, `redefine-password`, `redefine-password-confirmation`, `oauth-authenticate` (inclui iframe distribuído e idiomas PT-BR/EN) quando fechado.

3. **Controle no Ambiente (`gestor/modulos/admin-environment/`)**:
   - Nova seção **Ambiente → Usuário → Cadastro público** (`admin-environment.html` PT-BR/EN, `admin-environment.json` `1.0.14`, páginas `1.63`/`1.65`, `admin-environment.js` + `admin-environment.min.js`).
   - Exibe: **Estado efetivo**, **Origem da configuração**, **Idioma**, **Perfil inicial**, **Permissões relevantes** (módulos do perfil ou aviso de perfil básico/privilegiado) e **Prévia do que o visitante verá**.
   - Salvar exige `POST`, CSRF global, autorização `gestor_acesso('salvar')`, confirmação explícita ao reabrir (`signup_public_confirmado='true'` via diálogo UI 3.0), preserva valor explícito quando inalterado e registra auditoria sem segredos em `cadastro-publico`.

## Contrato Consumido pelo Site (`conn2flow-site` / REQ-274)

Os módulos de projeto (ex.: funil de contratação/assinatura do `conn2flow-site`) integram-se à guarda do Core por meio de 3 pontos canônicos:

1. **Consultar a guarda no servidor** (para módulos com criação própria de conta):
   ```php
   $decisao = cadastro_publico_decidir('nativo', ['canal' => 'meu-modulo']);
   // ou cadastro_publico_permitido('oauth-novo', ['canal' => 'meu-modulo'])
   ```
   - Retorna `['permitido' => bool, 'motivo' => 'politica-aberta'|'canal-autorizado'|'cadastro-fechado'|'finalidade-livre'|'finalidade-desconhecida', 'finalidade' => string]`.
   - Sempre revalidar imediatamente antes de inserir na tabela `usuarios`.

2. **Autorizar um canal validado no servidor e conclusão única em `oauth.usuario-novo`** (sem reabrir cadastro genérico nem quebrar marcas de sessão de uso único):
   - Filtro: namespace `'cadastro-publico'`, evento `'canal.autorizado'`.
   - Assinatura: `fn(bool $autorizado, string $finalidade, array $contexto): bool`.
   - Em `oauth.usuario-novo`, o Core consulta `cadastro_publico_decidir('oauth-novo', ...)` **uma única vez** antes de invocar o hook criador (passando `$decisaoOauth`). O responsável pela escrita realiza a guarda final e consome sua marca de sessão de uso único antes do `INSERT`. Após o retorno `$novo > 0`, o Core **não** consulta novamente o canal consumido: valida a conta criada (ativa, e-mail coincidente e perfil não privilegiado via `cadastro_publico_perfil_privilegiado`) e conclui o vínculo em `usuarios_provedores` seguindo para 2FA/sessão.

3. **Redirecionamento informativo opcional quando fechado** (sem criação de conta):
   - Filtro: namespace `'cadastro-publico'`, evento `'fechado.redirecionar'`.
   - Assinatura: `fn(string $destino, array $decisao): string`.
   - Executado **apenas** em visitas `GET /signup/` (nunca em `POST` / `_gestor-signup`, que sempre respondem `403`). Aceita somente caminho relativo local (ex.: `'pro/'`).

## Testes Automatizados

- **PHPUnit (suíte focada pós-`resources:sync` e `demo-wasm.allowlist`)**: `103 testes, 5569 asserções, 0 falhas, 0 erros` (`CadastroPublicoReq374Test`, `Req369LogoIconeFaviconTest`, `Req369SwitchesDicasTest`, `Req353AutorizacaoTest`, `DemoWasmBundleTest`, `AdminEnvironment*Test`).
- **Vitest**: `123 arquivos, 1410 testes aprovados, 0 falhas`.
- **Minificação & Allowlist**: `assets:minify` coerente (80/80, 0 falhas) e `cli/demo-wasm.allowlist` atualizado e validado por `DemoWasmBundleTest`.

## Evidências Sanitizadas nos Labs (`manager:update-all` sequencial)

Somente Labs locais (`conn2flow.local` e `distribuido-conn2flow.local`); produção intocada; nenhuma conta existente alterada.

- **Deploy `conn2flow-site-local` (`https://conn2flow.local/`)**: `manager:update-all` via SSH concluído em `22,9 s` (`+52 ~12 =6473`, 0 erros, 0 órfãos, `dist/` atualizado).
- **Deploy `conn2flow-site-distribuido-lab` (`https://distribuido-conn2flow.local/`)**: `manager:update-all` via SSH concluído em `13,1 s` (`+50 ~11 =6476`, 0 erros, 0 órfãos, `dist/` atualizado).

### Matriz e Contagens Antes/Depois (Bloqueio Fechado / Ausente)

| Lab | Estado `.env` | `GET /signin/` & `/en/signin/` | `GET /forgot-password/` & `/en/` | `GET /signup/` & `/en/signup/` | `POST /signup/` (com CSRF + `plano=administradores`) | Contagens ANTES (`usuarios / tokens / emails`) | Contagens DEPOIS (`usuarios / tokens / emails`) |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `conn2flow.local` | Ausente (fechado) | 200, `signup/` oculto | 200, `signup/` oculto | 200, sem `<form>`, sem `<input>`, aviso fechado | **403**, sem `<form>` | `74 / 41 / 357` | `74 / 41 / 357` (**+0 / +0 / +0**) |
| `distribuido-conn2flow.local` | Ausente (fechado) | 200, `signup/` oculto | 200, `signup/` oculto | 200, sem `<form>`, sem `<input>`, aviso fechado | **403**, sem `<form>` | `50 / 0 / 0` | `50 / 0 / 0` (**+0 / +0 / +0**) |

- **Perfis padrão verificados nos Labs**: `Consumidores` (`pt-br`, ativo) e `Consumers` (`en`, ativo) em ambos os Labs.
- **Auditoria sanitizada gravada**: `[2026-12-18 17:11:57] cadastro-publico recusado finalidade=nativo motivo=cadastro-fechado canal=signup` (sem PII e sem segredos).
- **Teste temporário `SIGNUP_PUBLIC_ENABLED=true` e restauração**:
  - `conn2flow.local`: link `signup/` reapareceu em `/signin/` (`signin_links=1`) e fluxo de hooks do projeto retomou; ao restaurar `.env`, voltou a fechado (`signup_form=0`, `signup_closed_msg=1`).
  - `distribuido-conn2flow.local`: link `signup/` reapareceu (`signin_links=1`) e `<form id="_gestor-form-signup">` renderizou (`signup_closed_msg=0`); ao restaurar `.env`, voltou a fechado (`signup_form=0`, `signup_closed_msg=1`).

## Plano de Reversão

- **Reversão imediata por instalação (sem deploy)**: em **Ambiente → Usuário → Cadastro público**, alternar a chave (confirmar ao reabrir) e salvar — grava `SIGNUP_PUBLIC_ENABLED=true` ou `false` no `.env` com log auditado em `logs/cadastro-publico-YYYY-MM-DD.log`.
- **Reversão de código**: reverter a branch `feat/req-374-sistema` antes do merge na `main` (nenhum esquema de banco alterado, nenhuma conta existente modificada).

## Pendências

- Revisão R1 do Arquiteto Master de Sistema concluída em 18/12/2026. RECOMMEND-REVISION. Resolver itens abaixo na mesma worktree antes de avançar ao Site.

### Revisão R1 — critérios de retorno

1. Alta · Permissões. gestor/modulos/perfil-usuario/perfil-usuario.php:1860–1891 e gestor/bibliotecas/cadastro-publico.php:151 usam nome administradores e lista de API como aproximação de privilégio. Um perfil customizado com operações administrativas e sem API pode passar. Adotar critério explícito seguro para perfil público, inclusive fallback e planos. Testar perfil customizado privilegiado recusado e Consumidores aceito. Compartilhar resolução com admin-environment.php:1050, que ignora fallback e consulta só ativos enquanto a escrita conta também inativos.
2. Alta · Contrato OAuth. perfil-usuario.php:3159–3170 consulta novamente o canal depois do hook criador. No conn2flow-site, gestor/modulos/subscriptions/subscriptions.social.php:321,380–384 usa e consome a marca de sessão na criação. Se o canal depender dela, a segunda consulta descarta o ID após inserir a conta. Colocar a guarda final no responsável pela escrita antes do INSERT e definir conclusão única, validando o resultado sem exigir novamente a autorização consumida. Simular canal de uso único, vínculo, sessão ou desafio 2FA, repetição e autorização expirada sem nova conta. Não editar o Site neste lote.
3. Média · admin-environment.js:492–511,554–575. Encadear confirmações de abertura e mudança de ambiente antes de um único envio. PHP:490 rejeita a segunda ausente. Após sucesso atualizar data-current, estado, origem e prévia. Testar fechar e reabrir na mesma tela, cancelamento em cada etapa e erro de gravação.
4. Média · admin-environment.php:1317–1329,1462. Registrar sucesso somente após escrita bem-sucedida, com biblioteca de log disponível. Testar domínio inválido, falha de persistência e sucesso único sem segredos.
5. Evidência. Provar criação legítima aberta com perfil limitado e bloqueio sem CSRF em ambiente isolado, integração de login existente, recuperação, convite e criação administrativa. A prova aberta do executor mostra apenas link e formulário. Reexecutar regressões e revisar arquivos gerados alheios ao lote antes de qualquer commit.

Revisão local do diff e dos consumidores. PHPUnit isolado CadastroPublicoReq374Test passou com 26 testes e 117 asserções, com aviso SQLite de tabela hooks ausente. Corrigir fixture ou explicar e provar o carregamento real de hooks. Sem nova publicação ou alteração de contas na revisão.
### Resolução R2 dos critérios de retorno da Revisão R1 (18/12/2026)

1. **R1-1 (Alta · Permissões e resolução compartilhada)**:
   - Critério explícito centralizado em `cadastro_publico_perfil_privilegiado()` e `cadastro_publico_perfil_resolver()` em `gestor/bibliotecas/cadastro-publico.php`: recusa `administradores`, ids em `AUTH_API_ALLOWED_PROFILES`, qualquer módulo `admin-*` ou de governança (`usuarios`, `usuarios-perfis`, `usuarios-planos`, `modulos*`, `variables`, `cookie-consent`, `pages-index`) e qualquer operação em `usuarios_perfis_modulos_operacoes`.
   - Resolução única compartilhada entre `perfil-usuario.php` (padrão, fallback e planos) e `admin-environment.php` (exibição), tratando igualmente inativos, fallback e ambiguidade.
   - Corrigida também consulta MySQL de `usuarios_perfis_modulos` / `usuarios_perfis_modulos_operacoes` (tabelas sem coluna `status`).
2. **R1-2 (Alta · Contrato OAuth de uso único)**:
   - Extraído `perfil_usuario_oauth_novo_resolver()` em `perfil-usuario.php`: consulta o canal **uma vez** antes do hook `oauth.usuario-novo`, deixa a guarda final/consumo da marca de sessão no escritor antes do `INSERT`, e na conclusão valida conta ativa, e-mail igual e perfil não privilegiado sem reconsultar o canal consumido. Coberto por teste de canal de uso único, repetição após consumo, expiração e perfil privilegiado.
3. **R1-3 (Média · `admin-environment.js`)**:
   - Encadeamento sequencial de confirmações (`signup_public_enabled` + `app_env` cruzando produção) antes de um único `POST`, com atualização de `data-current`, `#signup-public-state`, `#signup-public-origin` e `#signup-public-preview` apenas no sucesso (preservando estado em erro). Coberto por `tests/Unit/JS/admin-environment-cadastro-publico-req374.test.js` (5 testes) + `admin-environment-req355.test.js` (3 testes).
4. **R1-4 (Média · `admin-environment.php`)**:
   - Extraído `admin_environment_cadastro_publico_auditar_alteracao()` chamado **somente** após `$success = admin_environment_env_write($data)` com carga garantida da biblioteca `log` e sem segredos.
5. **R1-5 (Evidência, fixture SQLite `hooks`, CSRF aberto e higiene do diff)**:
   - Adicionados `_csrf_token` no formulário aberto de `/signup/` e validação `gestor_csrf_validar()` obrigatória no `POST` aberto (provado no Lab `distribuido-conn2flow.local`: `form_has_csrf_input=1`, `POST` aberto sem CSRF retornou **HTTP 403** com `+0/+0/+0`; nota transparente: durante o teste anterior à correção do CSRF aberto, 1 conta descartável `nocsrf-open@example.invalid` foi criada no Lab distribuído — preservada sem `DELETE` conforme DEC-136).
   - Provado carregamento real da tabela `hooks` em SQLite (`CadastroPublicoReq374Test` isolado: `34/34`, `185` asserções, **0 avisos SQLite**), integração SQLite de `Consumidores` vs perfil customizado privilegiado e canais preservados (`signin`, `forgot-password`, `convite`, `administrativo`).
   - Revertidos 88 arquivos gerados alheios ao lote; `git status` restrito aos 25 arquivos do escopo REQ-374; `cli/demo-wasm.allowlist` sincronizado; PHPUnit focado `111/111` (`5.637` asserções, 0 falhas), Vitest `124/124` (`1.415/1.415`).
   - Ambos os Labs republicados via `manager:update-all` sequencial (`conn2flow.local` e `distribuido-conn2flow.local`, 0 erros).

### Parecer R2 do Arquiteto Master de Sistema — RECOMMEND-REVISION

Resolvidos o consumo duplo do canal OAuth, as confirmações conjugadas, o registro posterior à persistência e a recusa sem CSRF no aberto. Manter o contrato de consulta única. Pendências R3 antes de homologação e integração nos Labs.

1. Alta · gestor/bibliotecas/cadastro-publico.php:243–269 e 371–373. Em simulação local com padrão ativo válido, ID 99, lista API [1] e dependência permissoes retornando null, o resolvedor devolveu valido=true. banco_select_name (banco.php:678–717) confunde resultado sem linhas e erro, pois banco_num_rows retorna 0 para false. Exigir evidência de leitura bem-sucedida das duas relações. Erro, leitura parcial ou slug ausente devem recusar, inclusive no OAuth e na prévia. Conservar o caso legítimo de consulta bem-sucedida com zero operações. Cobrir ambas as falhas separadamente sem mudar o contrato global de banco.
2. Alta · gestor/modulos/perfil-usuario/perfil-usuario.php:1930–1967. Com conta A de e-mail coincidente e perfil Consumidores I, sem módulos nem operações, o teste com dependências simuladas chamou vincular e retornou 42. Aplicar elegibilidade compartilhada ao perfil, incluindo estado ativo e idioma aplicável, sem nova consulta ao canal consumido. Testar ausente, inativo, excluído, idioma divergente, privilegiado e válido. Nenhum vínculo ou sessão nos recusados. A criação no Site deve validar antes da escrita.
3. Evidência · A criação anterior à correção de CSRF não comprova o caminho positivo final. Provar em ambiente isolado o fluxo aberto completo com token legítimo, perfil limitado e efeitos esperados, além da regressão dos fluxos existentes. Preservar conta de teste anterior conforme DEC-136. Registrar comando e seleção da suíte focada.

Reexecução R2 local sem deploy. Cadastro isolado 34 testes, 185 asserções, sem aviso. Vitest do Ambiente 8/8. Seleção direta dos sete arquivos PHP citados no retorno do executor resultou em 107 testes e 5.561 asserções, dois diagnósticos SQLite de hooks ausente. Não foi reproduzido o total informado de 111. Testes adicionais em memória, sem escrita nos Labs. Site REQ-274 pode adaptar localmente o canal de uso único sem atalho subscriptions-cadastro-social-criado. Integração final e deploy do Site continuam pendentes. Homologação exclusivamente humana.

### Resolução R3 dos critérios de retorno do Parecer R2 (18/12/2026)

1. **R3-1 (Alta · Leitura conclusiva de permissões — `cadastro-publico.php` e `admin-environment.php`)**:
   - `cadastro_publico_perfil_permissoes_banco()` agora consulta diretamente via `banco_query()` (sem alterar o contrato global de `banco.php`), distinguindo consulta bem-sucedida com 0 linhas (`ok=true`) de erro de consulta (`false` → `ok=false`).
   - Adicionado `cadastro_publico_permissoes_validas($perms)` (fail-closed): exige `ok === true` (quando presente) e arrays `modulos` e `operacoes` válidos; `null`, erro, leitura parcial ou slug ausente recusam com `valido=false`, `motivo='permissoes-indisponiveis'` no resolvedor, no OAuth e na prévia do Ambiente.
   - Coberto em `CadastroPublicoReq374Test` com falha separada de `usuarios_perfis_modulos`, falha separada de `usuarios_perfis_modulos_operacoes`, dependência retornando `null`/parcial, slug vazio e caso legítimo com 0 operações (`ok=true`, `valido=true`).
2. **R3-2 (Alta · Elegibilidade completa do perfil no OAuth — `perfil-usuario.php`)**:
   - `perfil_usuario_oauth_novo_resolver()` preserva o **contrato de consulta única** ao canal consumido (zero segunda chamada a `$decidir`) e aplica `cadastro_publico_permissoes_validas()` + `cadastro_publico_perfil_elegivel()` (exigindo `status='A'`, idioma compatível, permissões conclusivas e perfil não privilegiado).
   - Coberto em `CadastroPublicoReq374Test::testOauthAplicaElegibilidadeCompletaDoPerfilSemReconsultarCanal()` nos 7 cenários: ausente, inativo (`I`), excluído (`D`), idioma divergente, privilegiado, falha de permissões (0 vínculos/sessões em todos os recusados) e válido (`Consumidores` `A`, 1 vínculo, exatamente 1 consulta ao canal).
3. **R3-3 (Evidência · Fluxo aberto positivo pós-CSRF isolado e comando exato da suíte focada)**:
   - Adicionado `CadastroPublicoReq374Test::testFluxoAbertoPositivoCompletoPosCsrfEmAmbienteIsolado()`: em SQLite isolado, valida `SIGNUP_PUBLIC_ENABLED=true`, recusa sem CSRF e aceita com token legítimo, resolve perfil limitado `Consumidores` (`id=3`, `ops=0`), persiste conta com senha `argon2id` e token `new-register` sem alterar os Labs (conta de teste anterior `nocsrf-open@example.invalid` preservada sem `DELETE` conforme DEC-136).
   - **Comando exato da suíte focada (7 arquivos, 100% reproduzível)**:
     ```bash
     php vendor/bin/phpunit tests/Unit/PHP/CadastroPublicoReq374Test.php tests/Unit/PHP/Req353AutorizacaoTest.php tests/Unit/PHP/Req369LogoIconeFaviconTest.php tests/Unit/PHP/Req369SwitchesDicasTest.php tests/Unit/PHP/AdminEnvironmentLanguagesReq310Test.php tests/Unit/PHP/AdminEnvironmentSeoLogoAmbienteReq355Test.php tests/Integration/DemoWasmBundleTest.php
     ```
     - Resultado: **OK (111 tests, 5621 assertions)**.
     - Isolado (`php vendor/bin/phpunit tests/Unit/PHP/CadastroPublicoReq374Test.php`): **OK (38 tests, 245 assertions)** *(os avisos `SQLITE_QUERY_FAILED` de `usuarios_perfis_modulos`/`operacoes` são do teste intencional de falha das tabelas; 0 avisos de `hooks`)*.
     - Vitest completo (`npm test`): **124/124 arquivos, 1415/1415 testes aprovados**.
   - Ambos os Labs (`conn2flow.local` e `distribuido-conn2flow.local`) republicados com `manager:update-all --skip-css` e verificados (`perms_consumidores: ok=1 mods=5 ops=0`, `resolver_padrao: valido=1 id=consumidores`, `resolver_admin: valido=0 motivo=perfil-privilegiado`). Working tree limpo com os 25 arquivos do lote, sem commit, merge ou push.

### Parecer R3 do Arquiteto Master de Sistema — 18/12/2026

Contrato liberado para integração supervisionada do Site REQ-274 / BATCH-262 nos dois Labs. Sem homologação humana ou autorização de publicação. Nas simulações independentes a leitura nula recusou com permissoes-indisponiveis. Perfil I retornou zero sem vínculo, A vinculou uma vez, com uma consulta ao canal por tentativa.

Reproduzidos 38 testes e 245 asserções isolados e 111 testes e 5.621 asserções nos sete arquivos. As duas relações de permissões ausentes são falhas simuladas. O diagnóstico SQLite de hooks ausente na seleção conjunta apareceu em Req353AutorizacaoTest::testListaVemDoEnvEDaConfig no modo debug. Sem falhas de asserção.

Ressalva antes da homologação final do Core. CadastroPublicoReq374Test.php:812 testa componentes e grava usuário e token por PDO diretamente. Ainda provar o caminho positivo pelo próprio perfil_usuario_signup ou POST real com sessão e CSRF legítimos em ambiente isolado, um único Consumidores e token gerados pelo sistema. Registrar também inspeção visual do Ambiente. Coordenar com o Site sem disputar Labs. Preservar conta de teste prévia. Nenhum commit, merge ou limpeza de worktree nesta revisão.

### Pendências do Parecer R3 — evidências (REQ-391 / BATCH-401, Bloco 0, 21/12/2026)

Sem mudança em código de produto. Só testes, fixtures e este registro.

1. **Cadastro aberto pelo escritor real: provado em instalação descartável.**
   - `tests/Integration/CadastroPublicoEscritorRealReq374Test.php` + `tests/Fixtures/CadastroHttpIsolado.php` e `CadastroHttpIsoladoRouter.php`: `php -S` com o `gestor.php` desta árvore, SQLite do `demo:build-sqlite`, `.env`, chaves e logs próprios. O teste faz `GET /signup/`, envia por `POST` os campos que o Core emitiu (sessão e CSRF) e só lê o banco (`query_only`).
   - Aberto: 302 para `dashboard/`; uma conta `Consumidores` ativa (argon2id), um token `new-register`, um token de login `metodo_login=signup`; a sessão emitida abre o painel.
   - Contraprovas com zero registros: sem CSRF (403), CSRF de outra sessão (403), política `false` e chave ausente com sessão e CSRF válidos (403). E-mail repetido não duplica. Outra pessoa cria a segunda conta.
   - Comando: `php vendor/bin/phpunit tests/Integration/CadastroPublicoEscritorRealReq374Test.php` — **OK (4 testes, 41 asserções)** no Windows (PHP 8.5.8) e no WSL do Lab (PHP 8.5.12, cópia temporária já removida).
   - Limites: SQLite, não MariaDB; e-mail desligado e captcha `none`. O 403 sem CSRF vem da guarda global do roteador, que responde antes da guarda própria de `perfil_usuario_signup()`.
2. **Inspeção visual autenticada, somente leitura** (Playwright, requisições diferentes de GET/HEAD bloqueadas; 1280 e 393 px; PT-BR e EN). Sem erro de console, sem HTTP >= 400, sem transbordo horizontal. No celular o seletor de seções abre a seção.
   - `conn2flow.local`: chave **ligada**, `SIGNUP_PUBLIC_ENABLED=true` explícito (`.env` de 18/12 18:46), diferente do estado fechado registrado na R1.
   - `distribuido-conn2flow.local`: fechado por ausência; `/signup/` anônimo mostra a mensagem, sem formulário nem link no login.
3. **Achados (não corrigidos).**
   - **Média · idiomas trocados.** As 23 variáveis do cadastro público em `gestor/modulos/admin-environment/admin-environment.json` estão invertidas: bloco `en` (linhas 727–839) em português e bloco `pt-br` (1946–2058) em inglês; `VariaveisData.json` repete. Visível nos dois Labs, inclusive nas confirmações e erros.
   - **Média · prévia diverge no central.** O painel promete o formulário, mas o hook `signup.start` do Site (`gestor/project/hooks/controllers/perfil-usuario.hooks.php:27`) redireciona todo `/signup/` a `/pro/`, também em POST. Com esse hook ativo, o cadastro nativo não chega ao escritor.
   - **Baixa · acessibilidade.** O `aria-label` da chave (dica) substitui o rótulo visível; estado, origem e prévia mudam após salvar sem região `aria-live`; no foco, a dica cobre parte da descrição.

### Correções da revisão final (REQ-391 / BATCH-401, 21/12/2026)

Achados 1, 2 e 3 do parecer independente, reproduzidos por HTTP antes da correção.

1. **Alta · o login perdia o formulário com o cadastro fechado.** `perfil_usuario_signup_links_remover()` usava uma expressão regular que passava do fim do parágrafo e, em falha do PCRE, esvaziava a página.
   - Agora a página é lida por elemento (`perfil_usuario_html_elementos()`), sem reescrever o HTML. Sai o `<a>` do cadastro; o `<p>`, `<div>` ou `<li>` sai junto só quando é a própria chamada (texto de até 160 bytes, sem outro link, imagem, campo, marcador de célula ou `#marcador#`).
   - Falha do PCRE, ou mudança na contagem de formulários, campos e botões, devolve o HTML original. Na dúvida o link fica visível: `signup/` continua recusando o cadastro.
   - Mudança de alcance: só o endereço da própria página `signup/` conta (com raiz, idioma, query ou fragmento). Subcaminhos como `signup/algo` não são mais removidos.
2. **Baixa · primeira confirmação de senha falhava na requisição que renova o login.** Em `gestor.php`, depois de renovar, `usuario-token-id` recebe o id do token emitido, lido e validado do `Set-Cookie` da própria resposta. A autorização anterior não é herdada; outro login da mesma conta e o cookie antigo seguem recusados.
   - Corrigido junto: na recusa por sequestro de sessão, a requisição que renovava apagava só o token antigo e deixava o novo válido no banco.
3. **Baixa · página de cadastro sem a célula `cadastro-fechado`.** O formulário inteiro é trocado pelo aviso, com variáveis já existentes (`signup-closed-*`, `signup-login-*`) e sem classes CSS. Também não sobra `<form>` quando falta só `formulario-container`. O POST segue 403.

Testes: `CadastroFechadoPaginasReq374Test` (novo, HTTP), `CadastroPublicoReq374Test` e `CadastroConviteProtecoesReq385Test`.
- Antes: 1 erro e 7 falhas nos testes novos. Depois: `Req374|Req385|Req375|Req349|Req353|Req354|Req356` com 341 testes e 5.182 asserções, sem falhas; `PerfilUsuario|Usuario` com 391 testes e 1.747 asserções, sem falhas, 3 pulados.
- 18 mutações em cópia: 17 reprovadas. A que sobrevive (retirar só a contagem final de campos) é a segunda barreira; retirada junto com a primeira, reprova.
- Não provado: MariaDB, Linux, navegador real, renovação dentro do iframe distribuído e as páginas gravadas no banco do dev1.
- **Complemento · quebra de linha literal em regex.** Em `perfil_usuario_signup_fechado()`, a regex que recusa quebra de linha no destino do hook `fechado.redirecionar` tinha a quebra literal no arquivo; publicada em LF, deixava passar CR sozinho. Trocada por `\r\n` escapado. Não havia injeção de cabeçalho: `gestor_redirecionar_caminho_local()` já retira caracteres de controle; o efeito era redirecionar em vez de recusar.
  - Prova por HTTP com o módulo normalizado para LF, em cópia: antes, CR sozinho dava 302; depois, CR, LF e CRLF ficam em 200 com o aviso e `pro/?origem=cadastro` dá 302. O teste também reprova qualquer string com quebra literal nesse módulo.
  - `Req374|Req385`: 97 testes, 5.588 asserções, sem falhas. Nenhum outro caso no PHP alterado ou novo do lote.
- **Adendo da revisão final (D1 e D2), em `perfil_usuario_signup_links_remover()`.**
  - D1: links de cadastro aninhados geravam cortes sobrepostos e levavam texto vizinho. Trecho dentro de outro agora é descartado. O mesmo defeito existia na troca do formulário de cadastro aninhado; as duas funções usam o mesmo corte (`perfil_usuario_html_cortar()`).
  - D2: com comentário ou gancho de script no bloco, sai só o `<a>`. Gancho: `id`, `name`, `data-*`, evento `on*`, classe `js-`, `c2f-` ou `g-`, ou qualquer classe em elemento vazio. Classe em elemento com texto conta como estilo.
  - Provas: teste novo reprova antes; 6 mutações em cópia, todas reprovadas; teste aleatório do revisor com 200 mil combinações, 0 violações; `Req374|Req385` com 98 testes e 5.615 asserções; `PerfilUsuario|Usuario` com 391 testes e 1.747 asserções, 3 pulados; sem falhas.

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

Deste lote: 50 testes PHP `Req374` (5093 asserções) e 5 Vitest `req374`, sem falhas.

Não provado: MariaDB, Linux, Labs com o código final, renovação de login dentro do iframe distribuído, páginas gravadas no banco de uma instalação e homologação humana.

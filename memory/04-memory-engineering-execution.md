# Engineering Memory - Execution

> **Propósito**: contexto operacional recente; regras consolidadas vivem nas skills.
> **Política**: é proibido podar abaixo de 50 KB / 200 linhas; emitir alerta preventivo nesse patamar, podar obrigatoriamente ao atingir 75 KB / 300 linhas e mirar ~25 KB, preservando 20 a 25 tarefas e aprendizados recentes. O fim da sessão ou do batch não aciona poda.

## Skills Core destiladas

- `c2f-json-resources-sync`: versões/checksums e tokens de assets são recalculados por `resources:sync`.
- `c2f-database-testing`: SQLite em memória ou MySQL `conn2flow_test`; nunca o banco principal.
- `c2f-environment-configuration`: `.env` ativo vive em `autenticacoes/<host>/.env`.
- `c2f-projects-system`: `environment.json` é autoridade para fontes, mirrors, transportes e mounts.
- `c2f-variables-system`: textos de produto não nascem como literais hardcoded em PHP/HTML/JS.
- Suíte PHP no Windows (PHP 8.5 WinGet): sem `openssl.cnf` o `CoreHelpersTest` falha. Exportar
  `OPENSSL_CONF=<dir do php>\extras\ssl\openssl.cnf` antes do `composer test` dá verde; o `lab`
  (WSL/HestiaCP) segue como referência. Divergência só no Windows é do ambiente.

## Tarefas recentes

### REQ-352 / BATCH-362 e REQ-353 / BATCH-363 — UI 3.0 e hardening do Core (2026-12-13)

- Worktree `conn2flow-req352` (junctions de `vendor`/`node_modules`); a suíte PHPUnit vaza `gestor/bibliotecas/y.php`, `gestor/controladores/x.php`, `gestor/gestor.zip` e `gestor/installation/`: conferir `git status` e mover para fora antes de qualquer pipeline.
- `ProjectUpdateDistTest`: a fixture (`tests/Fixtures/project-update-dist-router.php`) tem de acompanhar o contrato de `usuario.php` (token com perfil de administrador, C-AUTH-003); tokens comum e distribuído recebem 403.
- Ícone novo no motor (`bot`, `log-out`, `user-round`) precisa entrar no mapa de `interface_botao_tailwind_icone()`, senão `IconesLucideReq240Test` falha.
- CRLF: o checkout do Windows faz quase tudo parecer modificado; separar mudança real com `git diff --ignore-cr-at-eol`.
- Ação AJAX que grava passa a exigir POST (405 com `Allow: POST`); ao tocar módulo, conferir se há chamada por GET. Interruptores do `.env`: `PLUGINS_CA_BUNDLE`, `PLUGINS_TLS_INSECURE`, `AUTH_2FA_MAX_ATTEMPTS`.
- Antes de relatar a suíte, repita a completa após cada correção: aqui a última rodada completa antecede `24530f46`.

### REQ-349 / BATCH-359 — forms sequenciado e cadastro OAuth (2026-12-11)

- Alterar `formulario.js`, `formulario.php`, `oauth.php`, `forms.json` ou `forms.widget.php` exige `./c2f assets:minify` (quando JS) e novo SHA-256 (CRLF→LF) em `cli/demo-wasm.allowlist`; senão `MinifyDerivadosReq286` e `DemoWasmBundleTest` falham. Cada bump de versão do JSON muda o hash de novo.
- Fixture PHP isolada do widget `forms` precisa de dublê de `gestor_asset_version()`.
- Suíte completa no Windows tem 25 falhas pré-existentes na `main`; comparar listas com a `main` antes de atribuir falha ao lote.

### REQ-337 / BATCH-346 — scanner linear e fail-closed no distribuído (2026-12-07)

- **Regex com alternância dentro de `*` estoura o JIT do PCRE2 (PHP 8.5) a partir de ~10 KB** e `preg_replace` devolve `null` em silêncio. Em SQL com HTML/CSS, use varredura com `strcspn`. Parser que falha devolve `false`, nunca `[]`.
- **Hotfix de Core em staging remoto sem release**: baixe o `gestor.zip` da tag, troque só as entradas do patch (aplicado sobre a árvore da tag com `GIT_INDEX_FILE` temporário) e rode `atualizacoes-sistema.php --local-artifact --only-files --backup` como o dono da conta. O zip fica em `<site>/conn2flow-github/`. Depois compare disco × zip: as diferenças devem ser só do projeto.
- **`cli/demo-wasm.allowlist` fixa o SHA-256 de bibliotecas do Core em LF.** Mudar `banco.php` ou `modulo-distribuido*.php` exige recalcular sem CRLF, senão o `DemoWasmBundleTest` falha.
- **`subscriptions-plans` recompila `css_compiled` a partir do HTML no servidor.** Para testar payload grande pela tela, use HTML e CSS autoral pelos CodeMirror (`cm.getTextArea().name`). O salvar regrava as linhas de pagamento, então a PK muda e o conteúdo fica.
- **O alerta da Interface V2 deixa o modelo "Erro na Requisição" oculto no DOM.** Confira a mensagem visível no screenshot.
- Os planos SnapPhoton entraram no `snapphoton_dev` depois do backup das 15:29 de 07/12. Linha perdida: origem por SELECT em `snapphoton_site` (somente leitura).

### Site REQ-184 / BATCH-177 — iframe distribuído em Tailwind e tela de envio (2026-12-04)

- **Layout sem `framework_css` vira `fomantic-ui` no compilador**, e o resolver injeta o Fomantic em página Tailwind (modo `hibrido`). Todo layout Tailwind declara `"framework_css": "tailwindcss"` no `layouts.json`. Guarda: `DistributedEmbedTailwindReq184Test`.
- **O compilador sobe a versão do recurso sozinho** quando o checksum muda. Bump manual junto vira duplo (1.4 → 1.5 → 1.6); o teste só exige `>=`.
- **Iframe distribuído no Playwright**: cookie `Partitioned` exige `partitionKey`; o jar do dono não abre o iframe (sessão particionada separada). Use o operador delegado (`auth:cookie --user=<id>`), nunca a conta pessoal do operador.
- **Comparar com a base sem outra worktree**: `git archive <sha> | tar -x` numa pasta temporária mais junction de `vendor`, depois `comm` das listas de falhas. Mesmas 29+1 falhas no Windows (CRLF do `TailwindRecursosTest`, OpenSSL, `Dashboard*`).
- **A suíte PHPUnit deixa resíduo** na árvore: `gestor/bibliotecas/y.php`, `gestor/controladores/x.php`, `gestor/gestor.zip`, `gestor/installation/`. Não entram em commit.
- **Antes de medir transbordo, mova o mouse para (0,0)**: uma dica aberta sob o cursor na borda gera 28px falsos.
- Achado sem dono: a listagem AJAX delegada (`opcao=listar`) responde 403 ao operador no iframe.

### REQ-326 / BATCH-335 — IP real e método do login nas sessões (2026-12-03)

- **"IP desconhecido" era o `ip_get()`**: fora de `SERVER_NAME=localhost`, IP privado virava `null`. No Lab, o PHP-FPM recebe `REMOTE_ADDR=172.18.0.3` (o Caddy na rede Docker, direto no nginx do Hestia, sem Apache); 33/33 tokens do Central estavam sem IP.
- **Headers de IP só atrás de proxy confiável**: loopback + `OAUTH_TRUSTED_PROXY_IPS` + `TRUSTED_PROXY_IPS` (aceita CIDR). Para o Lab ler o `X-Forwarded-For` do Caddy: `TRUSTED_PROXY_IPS=172.18.0.0/16`.
- **Coluna nova lida e gravada só depois de `banco_campo_existe`** (cache estático): os arquivos chegam antes da migration no `update-all`, e um INSERT com coluna inexistente derruba todo login.
- **`banco_insert_name` não escapa valores**: valide no formato estrito (regex) ou passe `banco_escape_field`. O `user_agent` do token segue sem escape (achado pré-existente, registrado no BATCH-335).
- **A sessão do `auth:cookie` nasce pela CLI**: sem IP, sem método e sem requisição HTTP. Não serve para provar o que só o login real grava.
- **Release 3.1.0, duas falhas que só o CI mostra**: (1) o CI roda `composer test` num processo só, e teste que carrega `atualizacao-dados-recursos.php` precisa de `RunInSeparateProcess`; (2) `CONN2FLOW_TEST_BOOTSTRAP_CONFIG=1` carrega o `hooks.php` real pelo `config.php`, então dublê `if(!function_exists('hook_*'))` não entra. Injete pelo `HookManager` com Reflection. Testes SQLite são pulados no Windows: rode no `ssh lab` com bootstrap que carregue o `hooks.php`.

### REQ-325 / BATCH-334 — login social do iframe em popup (2026-12-03)

- Cookies do iframe distribuído são `Partitioned` (`Path=/_distributed/`): popup ou nova aba aberta pelo iframe não vê a sessão dele. Contexto atravessa por registro de uso único em `distributed_exchanges`; link para janela de topo usa a raiz sem `_distributed/run/<id>/` (`modulo_distribuido_popup_raiz`).
- O COOP das páginas do Google costuma cortar o `window.opener` da popup: `postMessage` é só o caminho rápido; o iframe consulta o próprio servidor (`?distributed_oauth=status`).
- `TailwindRecursosTest` no mesmo processo da suíte dá fatal (`dataFileNameFromTable()` redeclarada): rodar `--exclude-filter TailwindRecursosTest` e depois o arquivo sozinho.
- Variável de classes do módulo (`classe-publico-aba`) é fonte Tailwind de todos os recursos do módulo: mudar o valor recompila os 40 `.precompiled.css` do `perfil-usuario`.
- Criar usuário no banco do Lab via `ssh lab mariadb` foi barrado pelo classificador do agente; Google recusa `redirect_uri` `.local` — conclusão real de OAuth fica com o operador.

### REQ-323 / BATCH-332 — exclusão de dados do usuário (LGPD/Meta) (2026-12-02)

- `db:check-migrations` só olha o core: versão `20261202120000` colidiu com migração do conn2flow-site no deploy. Antes de criar migração, liste também `../<projeto>/gestor/db/migrations`. Renomear migração deixa o arquivo antigo no destino (DEC-136) e o Phinx recusa classe repetida.
- Conteúdo de página do Gestor já está dentro de um `<form>`: `<form>` em diálogo é descartado e o botão envia o formulário de fora (302). Use `div` + `type="button"`.
- SQL com hash Argon2 (`$`) por `ssh lab "..."` é expandido pelo shell remoto: mande o SQL por stdin (`ssh lab "sudo -n mariadb db" < arquivo.sql`).
- Página com `user_modified=1` (ex.: layout por perfil editado na tela) recebe o HTML novo do Core em `html_updated` e segue com o antigo no ar.

### REQ-322 / BATCH-331 — Login Social: teste de conexão e /signin/ (2026-12-02)

- `modelo_var_troca` troca só a 1ª ocorrência: marcador repetido no HTML (guia + campo) sai cru. Use `modelo_var_troca_tudo` com mapa.
- Teste de credencial do Google: POST no token **sem `redirect_uri`** → `invalid_grant` (cliente ok) / `invalid_client` (errado). Com `redirect_uri` `.local` o Google devolve `invalid_request` antes de olhar o cliente. Meta: `client_credentials`.
- `sed -i` do Git Bash converte CRLF em LF: em arquivo CRLF use Edit ou script Python que preserva o fim de linha.
- `update:conflicts`/`update:resolve` com 401: um `project:deploy` renova o token do projeto; CA do Lab via `php -d curl.cainfo=$HOME/.conn2flow-lab-ca.crt cli/c2f.php`.

### REQ-315 / BATCH-324 — moldura distribuída (2026-12-01)

- Iframe que volta de outro site não leva cookie `Lax`: recarregue do próprio site antes de abrir sessão. Ação nova do Central entra também na lista de `api.php`. Export LF para a suíte: `git -c core.autocrlf=false -c core.eol=lf archive`.

### REQ-314 / BATCH-323 — pipeline do Core sem Docker (2026-12-01)

- `manager:update-all` escolhe SSH, Docker ativo ou API (`--transport`), com `--target` e `--build-only`. `devEnvironment.projectTarget` pode ser remoto (era `snapphoton-dev`): alvo sem `local: true` exige `--confirmar-remoto`.
- Publicar só o Core num alvo com projeto por cima exige preservar os arquivos sobrepostos (`--core-only`) e montar o `dist/` da árvore instalada (`assets:publish --instalado`): não há etapa de projeto depois para repor.
- Arrow function captura por valor na criação: acumulador alterado depois chega vazio. Use closure com `&`.
- Dry-run do `/_api/system/update` regrava `atualizacoes-sistema.php` no destino (bootstrap). `new Input(['--opcional'])` perde a flag: o primeiro item é o nome do script.

### Checklist vivo no Claude Code — output style + hook (2026-11-27, sem REQ, aprovado no chat)

- O Claude Code no VS Code não expõe ferramenta de todo nativa; a Live Todo List só aparece como Markdown. Reforço: output style `.claude/output-styles/conn2flow-checklist.md` (`keep-coding-instructions: true`) + `"outputStyle"` no settings + `UserPromptSubmit` com `echo` ASCII de 1 linha (~54 ms; não use PowerShell no hook por causa do tempo de partida).
- `.gitignore` do core ignora `.claude/*`: `settings.json`, `hooks/` e `output-styles/` entram com `git add -f`; `.claude/rules/` do core não é versionado (fonte versionada no `conn2flow-ai-workspace`).

### REQ-309 / BATCH-318 — release Gestor 3.0.20 (2026-11-26)

- **"PHPUnit 100% verde" no Windows**: as 21 falhas da base são CRLF (fonte em LF no índice, cópia CRLF). Prova antes da tag: `git -c core.autocrlf=false archive HEAD | tar -x -C <scratch>`, junction do `vendor`, `OPENSSL_CONF=<php>\extras\ssl\openssl.cnf` → 2.102 sem falhas. Desfazer a junction (`cmd /c rmdir`) antes do `rm -rf` do export.
- **Teste que passou na branch pode falhar depois do checkout**: o Git regrava a cópia em CRLF. Teste que lê fonte e procura `"\n"` deve normalizar `\r\n` (corrigido no `req308-controles`).
- `CURRENT.md` alterado pelo operador barra `git checkout main`: `git stash push -- <arquivo>`, merge, `stash pop`.
- Release: workflow por tag não retira versões anteriores (retirada só com `workflow_dispatch` + confirmação). README tem "Status/Situação" com versão própria além do selo; o CI só confere `v$VERSION` em algum ponto.

### REQ-308 / BATCH-317 — abas, <dialog> e aviso únicos na UI 3.0 (2026-11-26)

- **Padrão do operador**: comportamento de UI repetido em projeto (abas, modal, alerta, toast) mora no `controles.js`; o projeto só declara marcação. Toast próprio do projeto (`photonToast`) foi absorvido pelo `aviso`.
- **Regra genérica de módulo vence controle do core** (`.pep button` 0,1,1 > `.c2fc-x` 0,1,0): todo botão que o core injeta em tela alheia precisa de seletor escopado no contêiner (`.c2fc-abas-seletor .c2fc-abas-opcao`, `.c2fc-avisos .c2fc-aviso button`) e `margin/padding` explícitos.
- **Aviso no `<body>` fica atrás de `<dialog>` modal** (top layer): a área entra no `modalAberto()` e volta no `close` (captura em `document`; `close` não borbulha). O `close` é assíncrono no Chrome: E2E precisa `waitForFunction`.
- **Seletor que segue o módulo**: módulo que troca `aria-selected` à mão continua certo graças ao `MutationObserver` do `Abas`; a opção do seletor CLICA a aba original (não chama só `definir`). Painel controlado por classe `hidden` + core controlando o atributo `hidden`: a troca programática do módulo precisa chamar `c2fControles.de(el).definir(nome, true)`, senão o `[hidden]` do Tailwind (!important) esconde o painel.
- `controles.css` tem teste que proíbe hex da paleta de ação fora dos tokens (`req300-controles`): ícone de info usa `#38bdf8`.
- `project:update-all` no PowerShell (`c2f.ps1`) falha passando caminho Windows ao bash; usar o Git Bash. Depois dele, restaurar o ruído (tokens de módulos alheios, `.tailwind-build-manifest.json`, `*Data.json`/`precompiled.css` só de fim de linha).

### REQ-300 / BATCH-308 e 309 — UI 3.0 tematizável e backlogs de controles (2026-11-05)

- **Cor de ação dos controles é token** (`--c2fc-acao*` em `:root` do `controles.css`); projeto redefine com `html:root` (vence em qualquer ordem). Trocar hex por token: provar equivalência resolvendo os tokens pelos padrões.
- **`dialogo.*` dentro de `<dialog>` modal**: o overlay entra no último `dialog:modal`. jsdom tem `showModal()` mas `:modal` é sempre false — emular no teste.
- **Trocar layout em runtime (`project-paginas-layout`, layout por perfil) concatena sidecars**: o `hidden` da página apaga `lg:flex` do layout novo. Layout Tailwind com barra responsiva pede a página compilada no bundle do layout.
- **`project:update-all` do Lab não publica `dist/`** (sem `ssh_public_path`); depois dele, `project:deploy` republica. Retirada de registro do projeto vira choque: `project:deploy` registra, `update:resolve --acao=sobrescrever` só com ok do operador.
- Tailwind 4.3 compila `bg-(--token)`; heredoc com `\` corrompeu scripts 3 vezes nesta sessão — Write/Edit.
- Memória em 240+ linhas: alerta preventivo (≥ 200); poda só em 300.

### REQ-297 / BATCH-305 — usuários pai/filho (2026-10-30)

- **Chave estrangeira para `usuarios`**: `id_usuarios` é `int unsigned` nas instalações; a migração lê o tipo com `SHOW COLUMNS` e copia o sinal.
- **O guardião de sessão web não confere `usuarios.status`**, só o token: desativar usuário comum não derruba sessão aberta. Para sub-usuários, `usuario_hierarquia_bloqueado()` cobre isso.
- **`banco_update_executar()` não devolve resultado**; para decidir por falha, usar `banco_update()`.
- **Teste de `banco_*` no PHPUnit**: o `bootstrap` carrega o `banco.php` real e `banco_escape_field()` exige mysqli. Dublê roda em processo à parte, fora do bootstrap (`UsuarioHierarquiaCenarios.php`).
- **`auth:cookie --user=<nome>` casa `nome OR id=1`** e apaga o token CLI anterior do usuário: nome errado invalida o cookie do admin. Usar id numérico.
- **`abaDaUrl()` do perfil só aceita abas listadas**: aba nova precisa entrar ali para abrir por `#hash`.
- **`project:sync-core` recompila no checkout**: em worktree LF, oito módulos e o `asset-versions.json` mudam só de hash, por causa de `asset_version` gerado em CRLF. Desfazer antes do commit.
- **PHP do Windows no CLI não valida TLS** de site real (sem CA). Para leitura remota, usar o `curl` do sistema; não desligar a verificação.
- **`snapphoton-dev` não é alcançável por `project:update-all`**: é projeto só de API, sem SSH, `target` ou `path_tests`. Ver `BATCH-305`.
- **Registro do core com `project` preenchido nunca mais atualiza** (`if(!$project && !empty($exist['project']))` no sincronizador). Sintoma: tela nova com layout velho e classe sem regra. Medir: marcados no banco, fora dos `Data.json` do projeto e presentes nos do core.
- **Layout coberto pelo bundle não carrega a própria folha** (`gestor_css_layouts_cobertos`): HTML de layout divergente do compilado perde as utilities em silêncio.
- **Projeto com página sobreposta não recebe marcação nova do core**, e dependência Tailwind de projeto não enxerga componente de módulo do core. Testar telas novas no projeto real, não só no Lab do core.
- **`git checkout` em worktree com `autocrlf=true` devolve CRLF**, e script de edição com `\n` falha. Para restaurar sem isso: `git show HEAD:arquivo > arquivo`.
- **Teste de permissão em perfil real**: confira se o perfil tem o módulo. `academico` não tem `pacientes`, e o teste de dados passaria sem provar nada.
- **API local do Photon roda de imagem, não do espelho WSL**: conferir `docker inspect lumix-api-1` antes de confiar em restart. Para aplicar código: `docker build -t lumix-api:latest` da fonte e recriar só a API com `docker-compose.local-image.yml`. O recreate apaga o `/tmp` do container.
- **Chamada ao WSL com aspas compostas**: gravar o script em arquivo e rodar com `tr -d '\r' < arquivo | bash`.
- **Agente paralelo no mesmo destino**: `project:deploy` não tem trava. Esperar com um laço em segundo plano sobre `db/data` e acessos do nginx.
- **Medir cobertura de CSS no navegador**: percorrer as classes do DOM contra `document.styleSheets` achou duas classes sem regra que a tela não denunciava.

### REQ-292 / BATCH-300 — docs em /docs/mdd/ e What's New 3.0 (2026-10-21)

- **Mudar o endereço sem mudar o id**: o id da página de docs sai do caminho relativo (`pageId`). Para trocar a URL e ganhar 301, mude só o `urlPath`. Com o id igual, a sincronização grava o caminho antigo em `paginas_301` (`sincronizarRegistrarPagina301`), e o roteador já resolve. Isso só vale com o core novo no servidor; publique o core antes.
- **Renomear arquivos da memória fura filtros por nome**: o `SddSource` só barrava `MEMORIA*`, e as memórias `03/04-memory-engineering-*` iam para o site. O `memory/index.md` derivado também virava a entrada da seção. Depois de renomear qualquer coisa em `memory/`, rodar `docs:build --dry-run` e ler a lista.
- `git add` com centenas de caminhos estoura o limite de argumentos no Git Bash: usar `git add --pathspec-from-file=<lista>` (continua explícito).
- O `heredoc` em Python quebrou `\n` dentro de string PHP de novo; para PHP, usar sempre o Edit.

### REQ-283 / BATCH-292 — motor de CRUD da API (2026-10-19)

- **CRUD pela API é opt-in**: `api.crud` no `{modulo}.json` com `campos` (graváveis), `obrigatorios`, `id_origem`, `busca` e, se preciso, `leitura`, `campo_usuario`, `idioma`, `exclusao`, `hooks`. Habilitar um módulo nas fases seguintes = declarar isso; nunca listar coluna sensível. O hook `api` do módulo tem prioridade; o motor é o fallback de `api_handle_modulo()`.
- **Motor sem saída**: `api_crud_despachar()` devolve o contrato do hook (`code`/`mensagem`/`dados` ou `erro`), o que permite testar sem `exit`.
- **Teste de código que usa `banco_*`**: o arnês `tests/Fixtures/ApiCrudHarness.php` simula só a E/S (query, linhas, escape, último id) sobre SQLite e extrai do `banco.php` as funções reais de montar SQL. Ordenação com acento difere entre SQLite e MySQL: não compare ordem de texto acentuado.
- **`banco_identificador` faz `strtolower` antes de tirar acento**: "Épsilon" vira `Epsilon` no id (legado do painel).
- **PAT temporário para E2E no Lab**: `php -r` em `conn2flow-gestor` com `$_SERVER["SERVER_NAME"]="conn2flow.local"`, `require "config.php"` e `usuario_api_token_gerar(1, nome, ["read","write"], 1)`; ao fim, `usuario_api_token_revogar(id, 1)`. Pasta do site só com `sudo` (`ssh lab "sudo -u admin bash -c '...'"`).
- **Publicar só o core no Lab** quando a árvore do site tem lote de outro agente: `./c2f project:sync-core conn2flow-site-local --skip-css` (mudança só de PHP, sem banco/CSS).
- **Rodada 2 (REV-001)**: `gestor_acesso($op, ...)` com operação cadastrada aceita a permissão da operação **sem** vínculo em `usuarios_perfis_modulos`; quem precisa do acesso base chama antes `gestor_acesso(false, $modulo, $usuario)`.
- **Escrita comprovada**: `banco_insert_name/update/delete` agora devolvem o resultado de `banco_query` (`false` em erro). Decidir sucesso/conflito por esse retorno e `banco_linhas_afetadas()` (0 = perdeu o UPDATE condicional → 409), nunca por releitura; `banco_last_id()` pode ser de inserção anterior quando o INSERT falha.
- **Mensagens de biblioteca do core**: variáveis globais (sem `modulo`) em `gestor/resources/{lang}/variables.json`, marcadores `#nome#`; compilar com `php cli/c2f.php resources:sync --only=variaveis --skip-css --no-assets --no-origin-update` (gera só o `VariaveisData.json`; desfazer o carimbo em `schema-metadata.json`; o erro de `dist/` sem `PUBLIC_PATH` é esperado).
- **Arnês com `error_log`**: em CLI o log cai no stdout e quebra o JSON do cenário; o arnês redireciona para arquivo (`logs()`). Para ver fatal de script que usa o arnês: `php -d display_errors=stderr`.

### Histórico anterior

- 2026-10-04 a 2026-10-15 (REQ-223/224, 260–263, 268–275, 277, integração da 3.1 e REQ-130/131 do site) em [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-04-15.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-04-15.md) (poda de 2026-12-02; síntese em [raw/archive/compacted/](raw/archive/compacted/04-memory-engineering-execution-2026-12-02.md)).

BATCH-168, BATCH-174, BATCH-175, BATCH-178 e BATCH-180 (2026-09-15 a 2026-09-25: CSRF em XHR e renovação silenciosa, controle de acessos, suíte no ambiente `lab`, roteador e widgets) foram podados em 2026-10-02 por limite de tamanho. O registro integral está nos relatórios desses lotes em `sdd/implementation/` (ou `archive/`) e na versão `97a6bc9e` deste arquivo.

BATCH-144 (autoria x derivado no CSS; runtime serve do banco, disco só com `DEVELOPMENT_ENV`) e
BATCH-146/147 (cópias congeladas de widget, alvo do CLI e assets locais) foram podados por limite
de tamanho. O registro integral vive em `sdd/implementation/BATCH-144.md`, `BATCH-146.md` e
`BATCH-147.md`.

BATCH-155 a BATCH-167 (2026-09-02 e 2026-09-03: SSH e bootstrap do CLI, checksum e fim de linha, paridade visual do Tailwind, fila de scripts, worker que se matava, sessão e cgroup) foram movidos, na íntegra, para [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md).

BATCH-181 a BATCH-214 (2026-09-25 a 2026-10-01: docs como código, deploy e migrações, atualização segura com manifesto, snapshot e rollback, formulários do `interface`, sementes declarativas, recursos sem idioma, layout por perfil 1:N) foram movidos, na íntegra, para [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md) na poda de 2026-10-06.

BATCH-216 a BATCH-229 (2026-10-02 a 2026-10-04: módulo `cookie-consent`, prévia de widgets e toque, manutenção no deploy e Lab compartilhado, módulos distribuídos, modal do editor visual, menus do painel, rotina e catálogo locais, chave de sessão, e a migração do painel para Tailwind com controles, editor HTML e `admin-paginas`) foram movidos, na íntegra, para [`archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md`](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md) na poda de 2026-10-07. As regras da migração para Tailwind vivem na skill `c2f-tailwind-module-migration`.

BATCH-249 a BATCH-266 (2026-10-05 a 2026-10-07: harmonização e auditoria humana do painel, atualização automática, widgets e lousa do Dashboard, miniaturas e modelos) foram movidos, na poda de 2026-10-15, para [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md).


### REQ-284 / BATCH-293 — recompilação inútil do Tailwind e checksums que oscilavam (2026-10-19)

- **`project:update-all` é a exceção da exceção** (Engenheiro Chefe): só com core e projeto mudando juntos. Liga manutenção (503) no destino até o fim; interrompido, deixa `temp/maintenance.json` por 30 min. Mudança só de projeto: `project:deploy`.
- **`sync-files` + `sync-db` de projeto avulsos trancam o admin**: core e projeto entregam `db/data` com os mesmos nomes; o rsync do projeto sobrescreve as sementes de perfis do core no destino e a retirada por dono desativa `administradores` e apaga a permissão `dashboard`.
- **Cache do Tailwind dependia do caminho absoluto** (modais de sistema do core entram em toda página): worktree ou `c:\` x `C:\` recompilava tudo. Agora a fonte entra como `gestor:`/`core:` + relativo.
- **CRLF/LF nos Data.json**: o Tailwind grava LF, o git devolve CRLF no checkout; o compilador lia cru e o checksum oscilava. `readFileIfExists()` normaliza texto.
- **`bash` no PowerShell é o do WSL** (`WindowsApps\bash.exe`): roda outro PHP e outros caminhos. Para medir no Windows, chamar `php cli/c2f.php` direto.
- **Busca de classe por substring engana** (`bg-blue-900` casa em `bg-blue-900/20`): conferir com fronteira de token.

### REQ-285 / BATCH-294 — finalize em 404 e retirada automática desativando o core (2026-10-20)

- **`Falha finalize` era 404 do roteador**, não timeout: corpo de 39 bytes = `{"error":"404","info":"JSON not found"}`. Conferir o access log do nginx (`/var/log/nginx/domains/<dominio>.log`) antes de supor memória/sessão. O log da sessão sem `WebFinalize: iniciando` mostra que a requisição morreu antes.
- **`db/data/` tem dois donos**: com o projeto reivindicando os `*Data.json` no `projeto.json`, o core guarda os seus em `backups/overrides/<tag>/` e a etapa de banco lia os do projeto. Particionado do projeto (`.manifest.json` + partes) também encobre o arquivo único do core. Agora `instalacao_core_dados_dir()` monta a pasta só com o que o core entregou.
- **Manter por padrão (DEC-136, regra original do Engenheiro Chefe)**: retirada de registro ou arquivo vira choque `retirado`; só `--confirmar-retirada` remove. Tabela sem `status` levava `DELETE` (3.524 `variaveis` apagadas no Lab).
- **Reparo de banco no Lab**: o snapshot `backups/atualizacoes/snapshots/exec-N/banco.sql.gz` é anterior à etapa de banco. Carregar num banco auxiliar e comparar por PK (status e linhas ausentes) é mais preciso que a lista `retirados` do manifesto. `sudo mariadb` e PDO por `unix_socket` como root funcionam no `ssh lab`; o gestor fica em `/home/admin/web/conn2flow.local/conn2flow-gestor` (só com sudo).
- **`cat > arquivo` sem heredoc no Bash espera stdin** e trava o comando até o timeout. Script Python com aspas triplas ou barras: escrever com Write e rodar o arquivo.
- **`grep -c $'\r'` no Git Bash deu 0 em arquivo com CRLF** (`api.php`); conferir com `php -r` e `bin2hex`.
- **Deploy de projeto pela API: a etapa de arquivos rodava com 128 MB** (o 1 GB era só da etapa de banco). Centenas de choques "editado" com diff estouravam no registro, depois de o manifesto já estar gravado. Os choques agora são gravados em fluxo e antes do manifesto. A API também deixava o próprio zip enviado como `project.zip` dentro da entrega.
- **`sync-files` avulso no Lab deixa arquivos do projeto "editados"** para o manifesto (conteúdo e `mtime` fora do último deploy): no deploy seguinte, cada um vira choque.
- **Selo de versão errado = `config.php` preservado como "editado"**: a versão vem de `$_GESTOR['versao']` no `config.php`, e um `config.php` regravado por sync de teste (CRLF) fica velho em todas as releases seguintes, sem a lista de bibliotecas nova. Comparar disco x `installation/manifests/core.json` por hash dá o retrato exato em segundos.
- **Regra da req-199 esconde divergência nunca decidida**: "mesmo conteúdo da entrega anterior e disco diferente → pula". Disco alterado por fora fica velho em silêncio (316 arquivos no Lab). Fica para a REQ-286; no Lab, o saneamento marcou o disco como "entregue" para o deploy seguinte sobrescrever.

### REQ-286 / BATCH-295 — choques sem falsos positivos (2026-10-20)

- **Artefato de sistema nunca vira choque** (`instalacao_artefato_sistema()`): `vendor/`, `db/data/`, `*.min.js`, `*.precompiled.css`, manifestos de assets. A camada dona sempre escreve; sobreposto por camada de cima fica com ela e o choque nasce `automatico`. `config.php` do core é sempre escrito (o que é da instalação está no `.env`).
- **A regra da req-199 só pula com decisão ou pendência**: `regras.json` guarda `manter`, `mesclar` e `pendente` (gravada ao registrar choque editado). Sem nada disso, divergência vira choque.
- **`require_once` de caminho diferente redeclara funções**: o atualizador pode ter carregado `instalacao-manifesto.php` do staging; bibliotecas que dependem dele usam `if (!function_exists(...))`.
- **INSERT via `banco_insert_name` que falha devolve false**: devolver `true` fixo no callback de pendentes apagava o choque em silêncio.
- **Simular o motor com dados reais é barato**: `instalacao_planejar($G, $camada, $manifesto['arquivos'], true)` mostra o que a próxima entrega igual faria, sem pacote.
- **Painel serve `.min.js` fora do desenvolvimento e a release não minifica**: mudar JS exige `php cli/c2f.php assets:minify` e commitar o `.min.js` com o `minify-manifest.json`. O `MinifyDerivadosReq286Test` reprova derivado desatualizado. Fonte vazia gera derivado vazio.
- **Deploy pela API e MariaDB com `wait_timeout` de 10 s**: a conexão do gestor caía no meio ("gone away"); o deploy agora sobe o `wait_timeout` da sessão como as etapas web do atualizador.
- **String com quebra de linha literal em teste PHP** muda de hash no checkout CRLF: usar `"\n"` sempre.

### REQ-288 / BATCH-296 — 404 lento (2026-10-20)

- **Achar pausa no PHP sem profiler**: rodar o front-controller no CLI do Lab (`$_SERVER` e `$_GET['_gestor-caminho']` preenchidos, `sudo -u admin`) sob `strace -tt -T -e trace=poll,recvfrom,sendto`; o `poll` longo depois de um `sendto` mostra a consulta lenta, e `-s 2000` traz o texto dela.
- **Consulta sem filtro de idioma com colunas pesadas lê a tabela `paginas` inteira** (html/css): sem resultado, ainda assim custa segundos. Buscar só o id pelo índice e ler a página por id.

### REQ-289 / BATCH-297 — dist/ congelado (2026-10-20)

- **O navegador não recebe o JS do módulo, recebe `public_html/dist/`** quando o `.manifest.json` lista o arquivo (URL e `?v=` saem do manifesto). Mudou JS e não chegou? Conferir o `dist/` antes de mexer no código.
- **Playwright autenticado no Lab**: `c2f auth:cookie --project=conn2flow-site-local` gera o jar (a saída imprime o cookie: não copiar para registros); `ignoreHTTPSErrors`, marca em `window` antes do clique e conferência depois mostram se houve recarregamento.

### REQ-290 / BATCH-298 — PHP2Shell, mitigação enquanto o patch não sai (2026-10-21)

- **"Versão corrigida" no php.net não quer dizer pacote disponível**: PPA ondrej e imagens oficiais do Docker atrasam horas. Conferir com `apt-cache madison php8.5-fpm` e `docker pull php:X.Y.Z-apache`. Tag recém-criada com índice vazio dá `no matching manifest for linux/amd64`.
- **Cloudflare na frente não protege se a origem responde direto**: testar com `curl --resolve dominio:443:IP_ORIGEM`. No Hestia de Prod a solução foi um ipset `cloudflare` (ips-v4, autoupdate) na regra WEB. O firewall do Hestia **não gerencia IPv6** (política ACCEPT), e o 8083 escuta em `[::]`.
- **O painel do Hestia tem PHP próprio** (`hestia-php`), que entra separado no inventário de patches.
- **`"php": ">=8.2.35"` não barra 8.3.35 nem 8.5.10**; e o `gestor/vendor/composer/platform_check.php` versionado transforma a restrição em erro fatal em quem ainda não atualizou.
- **Escrita remota em Prod é barrada pelo classificador do agente** mesmo com ok no chat: preparar comandos com backup e rollback para o humano rodar, depois verificar em modo leitura.
- **PPA ondrej (Launchpad) x packages.sury.org**: no dia do patch o Launchpad atrasou e devolveu 503; o `packages.sury.org/php` já tinha 8.4.27 e 8.5.12 para jammy. Em atualização de segurança, usar a fonte do sury.
- **Hestia no Lab com Caddy na frente**: o Caddy chega ao nginx por `host.docker.internal:8443`, então o domínio precisa do template nginx `conn2flow-req092` (`listen` sem `%ip%`). Com o template `conn2flow`, qualquer `v-rebuild-web-domains` / `v-change-sys-php` cria um loop de 301. E o `v-change-sys-php` regenera os domínios *antes* de trocar o padrão: rode `v-rebuild-web-domains` em cada usuário depois.
- **Atualizar o PHP com o cron por minuto ativo gera um e-mail de fatal transitório** (extensão nova + core velho: `undefined symbol`). Antes de diagnosticar, confira o horário no `dpkg.log` contra o do cron.

### REQ-298 / BATCH-306 — equipe, rota inicial do perfil e atalhos de layout (2026-11-03)

- **Toda recusa ia para `dashboard/`**: perfil de equipe sem o painel recebia 403. `gestor_permissao_rota_inicial()` escolhe a primeira página raiz permitida (membro ∩ titular); 403 só sem destino.
- **Atalho fixo de layout por módulo**: `<!-- c2f-modulo:ID < -->…<!-- c2f-modulo:ID > -->` some sem `gestor_permissao_modulo(false, ID)`, resolvido em `gestor_pagina_variaveis()`.
- **Testar como outro usuário sem senha**: `c2f auth:cookie --project=<id> --user=<id> --out=<jar>`; para Playwright, ler o jar no script em vez de passar o cookie pela conversa.
- **`node_modules` não existe na árvore principal**: `assets:minify` avisa e não gera o `.min.js`. `npm ci` (ignorado no git) antes de minificar.
- **Suíte completa no checkout CRLF**: 21 falhas + 1 erro de ambiente (Dashboard Req247/251/258, Manutencao Req210, RSA). Comparar sempre com os arquivos tocados antes de concluir regressão.

### REQ-301 / BATCH-310 — Mercado Pago e contrato plug-and-play de gateways (2026-11-10)

- **As 21 falhas CRLF também aparecem no `ssh lab`**: ele lê a mesma árvore em `/mnt/c` (CRLF do `core.autocrlf=true`). Só o Windows acrescenta o erro RSA. Prova de que não é regressão: os arquivos dos testes não estão no diff.
- **cURL do PHP do Windows sem CA** (`unable to get local issuer certificate`): para smoke real, `php -d "curl.cainfo=C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt"`.
- **`json_encode([])` sai `[]`**: corpo vazio para API JSON que espera objeto precisa de `new stdClass()` (`{}`).
- **O PHP troca `?data.id=` por `$_GET['data_id']`**: o webhook do Mercado Pago tem de ler as duas grafias e também `data.id` do corpo.
- **Controlador com autostart no fim** (`plataforma_gateways_start()`): a guarda `PLATAFORMA_GATEWAYS_SEM_INICIAR` deixa o arnês incluir o arquivo e testar só funções puras. A REQ-265 extrai `plataforma_gateways_stripe_confirmar_recebimento` por regex, então ela precisa continuar autocontida.
- **Números atravessando JSON entre processos** (`10.0` volta como `10`): em teste com subprocesso, comparar com `assertEquals`.
- **`gateways_pagamentos` é tabela do `conn2flow-site`** (sem coluna `prioridade` até a REQ-149/151): o Core usa `banco_campo_existe` e ordenação em PHP como fallback.

### REQ-336 / BATCH-345 + release 3.1.2 — conexão distribuída da instalação (2026-12-04)

- **Sessão do gestor fica no banco (`sessoes_variaveis`) presa ao cookie**: logout ou expiração apaga o que estiver lá. Estado de instalação vai para `distributed_exchanges` com `kind` próprio e `expires_at` 2147483647 (a varredura apaga `expires_at<now`).
- **`c2f auth:cookie` do mesmo usuário encerra a sessão anterior**: serve como logout no roteiro, mas gere cada jar só na hora da etapa (`memory/validation/req336-lab.cjs`).
- **Teste com subprocesso que injeta `pdo`/`transporte`**: toda função nova no caminho precisa repassar os dois, senão cai no MySQL real e o teste vira `indisponivel`.
- **Suíte confiável = clone LF no `ssh lab`** (`git clone --no-checkout` do repositório principal, não da worktree, e `checkout` com `core.autocrlf=false`; copiar `vendor/`). Os testes do Site esperam o Core irmão em `../conn2flow`: `ln -s` para o clone do Core.
- **`project:update-all` a partir de worktree Windows deixa derivados com hash de CRLF** (`asset-versions.json`, `*Data.json`, `precompiled.css`): não commitar; restaurar antes de trocar de branch.
- **`gh release view --json isLatest` não existe**: usar `gh api repos/<o>/<r>/releases/latest -q .tag_name`.

### REQ-338 / BATCH-347 — links do iframe no domínio do pai, backdrop e aria-label (2026-12-07)

- **Modal dos controles UI 3.0 não é `<dialog>`**: `confirmar/alerta/perguntar` criam `div.c2fc-overlay[data-c2fc-dialogo] > [role=dialog][aria-modal=true]` (removido ao fechar); a ponte de modais alterna `.c2fc-oculto`. Detector de modal precisa cobrir os dois além de `dialog:modal`.
- **happy-dom não implementa `:modal`** (`matches` devolve `false`, sem lançar): emular no teste marcando `showModal()`.
- **`resources:sync` já incrementa a versão do componente** ao ver checksum novo: bump manual 1.13→1.14 virou 1.15. Não somar à mão em componente compilado.
- **Mudou asset/biblioteca do Core ➔ `DemoWasmBundleTest`** falha com `DEMO_WASM_UNAPPROVED_CONTENT`; renovar `cli/demo-wasm.allowlist` com o SHA-256 dos bytes **LF** (`tr -d '\r' < f | sha256sum`), linha a linha até passar.
- **`manager:update-all --target=<lab>` no checkout CRLF** reescreve ~40 derivados (carimbos, hashes, EOL) e `asset-versions.json`: conferir e `git checkout --` antes do commit; o `ERROR DocumentRoot não informado` da etapa 2 é o `dist/` local e é benigno.
- **Clique esquerdo com href reescrito**: devolver o `href` interno na captura do `click` e repor em `setTimeout(0)`; não observar `href` no MutationObserver (o microtask reescreveria antes da ação padrão).

### REQ-340 / BATCH-349 — Preapproval do Mercado Pago (2026-12-07)

- A Preapproval só aceita `frequency_type` `days`/`months` (anual = 12 meses), e `back_url` precisa ser HTTPS mesmo com `card_token_id`. Sem token, nasce `pending` e devolve `init_point`.
- O webhook de pagamento autorizado só traz o id: a prova de posse busca `/authorized_payments/{id}` e depois a Preapproval para obter a referência.
- `demo-wasm.allowlist` guarda o SHA-256 do conteúdo LF: recalcular após qualquer mudança nas bibliotecas listadas.
- Worktree aberta enquanto a REQ-339 usa a árvore original e os três alvos do Lab: publicar só depois da integração dela e do rebase.

### Release 3.1.4 e staging da REQ-340 (2026-12-08)

- Release na `3.1` por `cherry-pick -x` sem o `demo-wasm.allowlist` (exclusivo do Demo); commit de release e tag nascem na `3.1`, como na 3.1.3.
- No beta, `update:core` pela API dá HTTP 500 "proc_open indisponível": usar `atualizacoes-sistema.php --domain=<host> --tag=<tag> --backup` como o usuário da conta. Os hooks ainda caem por `wait_timeout` de 10 s; refazer com `atualizacoes_hooks_sincronizar()` depois de `SET SESSION wait_timeout`.
- O Host Manager do beta não aplica overlay (chaves do Hestia esvaziadas por isolamento). Caminho: `host_manager_overlay_package` no Central, runner `aplicar` como o usuário do cliente e, no cliente com projeto próprio, `project:deploy` do projeto logo depois para restaurar `config-project.php`.
- Refresh token expirado (HTTP 401): emitir par novo com `oauth2_gerar_token_client_credentials` no próprio destino (o `iss` é o host) e gravar no `environment.json` sem imprimir.
- `c2f` no PowerShell pode cair no bash do WSL; rodar pelo Git Bash. PHP do Windows precisa de `-d curl.cainfo=<ca-bundle do mingw64>` para a API.

### REQ-343 / BATCH-352 — troca de cartão do Mercado Pago (2026-12-09)

- A Preapproval não traz os últimos 4 dígitos. Eles vêm do `GET /v1/payments/{id}` do último pagamento, e só se `card.id` for o mesmo `card_id` da assinatura. O token do Brick nunca entra no log (`mercadopago_requisicao` não registra o corpo).
- O CLI por SSH sem `SERVER_NAME` carrega o `.env` da primeira pasta de `autenticacoes/`. As pastas de teste `*.invalid` das REQs 330–333 quebram o banco do `snapphoton.local` (BL-063). Contorno: `SERVER_NAME=<domínio>` antes do PHP.

### REQ-344 / BATCH-353 — BL-063, BL-072 e consolidação da REQ-343 (2026-12-09)

- **Confira a tag antes de aceitar o número da release** (`git ls-remote --tags origin`): a REQ pedia `gestor-v3.1.5`, publicada na véspera por outra REQ.
- **`ff-only` com derivados sujos do Lab**: salvar `git diff` no scratchpad, restaurar à `HEAD` só os carimbos (`asset_version`, `generated_at`, manifest) e então avançar. O laço do `demo-wasm.allowlist` deve rodar com os derivados já restaurados, senão aprova hash de build CRLF.
- **401 de 0 bytes no iframe distribuído** = `modulo_distribuido_sem_contexto()` sem `_gestor_md_app`: o `distributed-context-<id>` saiu da sessão. O access log do nginx (código + bytes) separa isso de `AUTH_EXPIRED` (JSON) sem tocar no banco. O cookie de sessão do canal agora desliza.
- **`project_transport_remote_exec` exporta `SERVER_NAME`** (host da `url`) dentro do `sh -c`; em asserção sobre a linha remota, lembrar que `printf %q` escapa o espaço como `\ `.

### REQ-348 / BATCH-358 — record_lang (2026-12-10)

- **Idioma do painel × idioma do registro**: UI (`resources[...]`, rótulos, menus) continua em `$_GESTOR['linguagem-codigo']`; dado do registro em editar/clonar usa `gestor_idioma_registro()`. Redirect pós-salvar precisa de `gestor_idioma_registro_url()`, senão volta ao registro do idioma do painel.
- **Fixtures que avaliam módulos com stubs** (`Req196ComponentRender.php`, `UsuariosPerfisHooksReq316Test.php`) quebram quando o módulo passa a chamar helper novo do Core: acrescentar o stub.
- **Git Bash converte `/rota/` em caminho Windows** ao passar argumento para `node`: usar `MSYS_NO_PATHCONV=1`.
- `git add -N` nos testes novos para entrarem no `git diff HEAD` do patch de validação LF.

### REQ-347 / BATCH-357 — porte do filtro de idiomas (2026-12-10)

- **Porte de commit antigo**: `git diff --binary <base> <commit> -- <fontes>` + `git apply -3`, deixando de fora derivados (`*.min.js`, `*.precompiled.css`, `db/data/`, manifests) e regenerando com `assets:minify` + `resources:sync`. Conflito típico é só a versão do asset.
- **`schema-metadata.json` está na allowlist do Demo** e o `manager:update-all` regrava seu `generated_at`: antes do commit, comparar `git diff --binary HEAD` com o patch testado e restaurar o carimbo.

### REQ-350 / BATCH-360 — release 3.1.9 (2026-12-12)

- **Allowlist do Demo pode chegar quebrado na `main`**: a REQ-349 mudou `asset-versions.json` e `VariaveisData.json` sem renovar o hash, e o `DemoWasmBundleTest` só acusa o primeiro. Antes da tag, conferir todas as entradas contra `git show HEAD:gestor/<p> | sha256sum` (exceto `config.php`, que muda na release).
- Logs `*.log` em `memory/raw/active/` são ignorados pelo `.gitignore`; `git add` os pula com aviso e código de erro (os demais entram); confira o `--cached --stat`.

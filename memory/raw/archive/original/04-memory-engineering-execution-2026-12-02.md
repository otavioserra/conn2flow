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

### REQ-272 / BATCH-281 — releases 3.0.0, 3.0.1 e 3.0.2 (2026-10-14)

- **Antes de lançar, rodar a suíte no modo do CI**: `.env` em `gestor/autenticacoes/localhost/` + banco vazio no `lab`, `phinx migrate` e `CONN2FLOW_TEST_BOOTSTRAP_CONFIG=1 CONN2FLOW_RUN_DB_TESTS=1`. O CI usa `mysql:8.0` (mais estrito que o MariaDB) e carrega o `config.php` real.
- Release falho sem pacote publicado: apagar e recriar a tag (decisão do Humano). Publicado: nova versão de correção. O workflow mantém só a última release de cada série.
- **Atualização pelo painel roda num processo que já carregou o código antigo**: biblioteca nova precisa de `require_once` direto no script novo; função nova de arquivo já carregado não existe.
- Atualização do sistema deixa os `*Data.json` do projeto em `db/data/` com o contrato do core; o projeto completa o contrato via `project-schema-metadata.json`.
- Ensaio real: `c2f update:core <projeto> --tag=... --wait` (no Lab, `api_resolve_ip: 127.0.0.1` no projeto para aceitar o certificado local) e depois `project:deploy`.

### REQ-271 / BATCH-280 — trava de pagamentos no `stripe.php` (2026-10-14)

- **Biblioteca nova precisa de entrada no mapa de `config.php`**: `gestor_incluir_biblioteca('x')` sem a chave volta calada e o fatal só aparece na chamada. Função de pagamento vai em `stripe.php`.
- O site também carrega bibliotecas do core por caminho em fixtures (`tests/fixtures/req122-payments.php`): remover arquivo do core exige procurar `bibliotecas/<nome>.php` no site.
- O rsync do pipeline não apaga arquivo removido: a conferência por hash lista `SOBRA`, que precisa ser apagada no destino.
- Escrita remota no Lab: usar o alias `ssh lab` (mesma máquina, `sudo` liberado). `ssh otavio@lab.conn2flow.local` com `sudo` foi barrado pelo classificador.

### REQ-269 / BATCH-278 — `--skip-css` nos pipelines (2026-10-14)

- `project:update-all <id> --skip-css` pula Tailwind (etapas 2 e 4) e `css:rebuild` (7). Só para mudança de backend, banco ou teste.
- **Medir antes de otimizar**: com cache quente o pipeline completo do site leva ~40 s; deploy de 10 min vem de muitos arquivos divergentes no destino (outras árvores), não do Tailwind.
- `manager:update-all` mira o Docker local (`dev-environment/data/sites/localhost`); sem `docker` no host, as etapas 3 e 4 falham com ou sem flag.
- `sed` com `\\r\\n` dentro de string PHP insere quebra real: editar PHP com a ferramenta de edição.

### REQ-268 / BATCH-277 — `sem_permissao = 0` abria a página (2026-10-14)

- **`existe('0')` é verdadeiro.** Coluna numérica lida do banco chega como texto: `existe()`/`isset()` não servem para flag 0/1. Para `paginas.sem_permissao`, usar `gestor_pagina_sem_permissao()` (só `1` abre). O sitemap já usava `empty()`.
- **Página sem módulo aceita qualquer logado**, inclusive cliente da loja. Exigência de perfil fica no módulo que renderiza (ex.: `gestor_permissao_modulo(false, 'presentations')`).
- **Arquivos de `contents/` saem pelo `arquivo-estatico` antes da sessão**: página restrita não protege as imagens dela.
- **Deploy concorrente**: a trava de projeto faz o segundo `project:update-all` esperar ("Aguardando a trava…", com PID e máquina). Depois, conferir por hash: a worktree do outro agente, criada mais tarde, deixa no destino arquivos de data mais nova que as minhas edições (`touch` + `project:sync-core`).

### REQ-263 / BATCH-272 — site lento depois de publicar: faltava índice no caminho de `paginas` (2026-10-08)

- **Sintoma**: tudo em ~70 ms e, depois de uma publicação, toda página PHP em 0,4 a 0,9 s, nos dois ambientes do mesmo servidor de banco; arquivo estático normal.
- **Causa**: `WHERE caminho=… AND language=…` em `gestor.php` só tinha o índice de `language`. O InnoDB examinava as ~1.000 páginas do idioma e, como a consulta pede `html` e os CSS, lia o conteúdo de todas (68 MB por visita). Rápido só enquanto isso cabia no `innodb_buffer_pool_size` (128 MB no ambiente de teste; a tabela tem 220 MB).
- **Como achar**: comparar `Innodb_buffer_pool_reads` antes e depois de uma requisição (número fixo e alto por visita denuncia varredura); ligar o registro de consultas lentas em tabela por alguns segundos (`log_output=TABLE`, `long_query_time=0.02`) e devolver a configuração.
- **Hipóteses erradas que custaram tempo**: ociosidade, WSL e opcache. O opcache se confere por dentro do pool com `cgi-fcgi` e um script fora da pasta do site.
- **Regra**: consulta que roda em toda requisição e pede coluna de conteúdo precisa de índice que leve a uma linha. `caminho` é TEXT: índice com prefixo (`'limit' => ['caminho' => 191]` no Phinx).
- **Teste que recorta código-fonte por `"\n}\n"`** quebra quando o arquivo está com CRLF (checkout com `autocrlf`): normalizar o fim de linha antes de recortar.

### Histórico anterior

BATCH-168, BATCH-174, BATCH-175, BATCH-178 e BATCH-180 (2026-09-15 a 2026-09-25: CSRF em XHR e renovação silenciosa, controle de acessos, suíte no ambiente `lab`, roteador e widgets) foram podados em 2026-10-02 por limite de tamanho. O registro integral está nos relatórios desses lotes em `sdd/implementation/` (ou `archive/`) e na versão `97a6bc9e` deste arquivo.

BATCH-144 (autoria x derivado no CSS; runtime serve do banco, disco só com `DEVELOPMENT_ENV`) e
BATCH-146/147 (cópias congeladas de widget, alvo do CLI e assets locais) foram podados por limite
de tamanho. O registro integral vive em `sdd/implementation/BATCH-144.md`, `BATCH-146.md` e
`BATCH-147.md`.

BATCH-155 a BATCH-167 (2026-09-02 e 2026-09-03: SSH e bootstrap do CLI, checksum e fim de linha, paridade visual do Tailwind, fila de scripts, worker que se matava, sessão e cgroup) foram movidos, na íntegra, para [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md](../../../archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md).

BATCH-181 a BATCH-214 (2026-09-25 a 2026-10-01: docs como código, deploy e migrações, atualização segura com manifesto, snapshot e rollback, formulários do `interface`, sementes declarativas, recursos sem idioma, layout por perfil 1:N) foram movidos, na íntegra, para [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md](../../../archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md) na poda de 2026-10-06.

BATCH-216 a BATCH-229 (2026-10-02 a 2026-10-04: módulo `cookie-consent`, prévia de widgets e toque, manutenção no deploy e Lab compartilhado, módulos distribuídos, modal do editor visual, menus do painel, rotina e catálogo locais, chave de sessão, e a migração do painel para Tailwind com controles, editor HTML e `admin-paginas`) foram movidos, na íntegra, para [`archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md`](../../../archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md) na poda de 2026-10-07. As regras da migração para Tailwind vivem na skill `c2f-tailwind-module-migration`.

BATCH-249 a BATCH-266 (2026-10-05 a 2026-10-07: harmonização e auditoria humana do painel, atualização automática, widgets e lousa do Dashboard, miniaturas e modelos) foram movidos, na poda de 2026-10-15, para [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md](../../../archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md).


### Integração da 3.1 na 3.0 (DEC-134, 2026-10-07)

- **Unir duas linhas**: branch de integração na árvore da linha nova, `git merge --no-ff --no-commit origin/main`; índices do SDD se resolvem por união dos dois lados; dados gerados (`TemplatesData`, manifestos) se refazem com `resources:sync` e `assets:minify` depois do merge.
- **Antes do merge**, descartar mudança só de fim de linha nos arquivos que o outro lado também mexe (`git checkout HEAD -- sdd`), senão o merge recusa.
- **Modelo cujo conteúdo não é HTML** (arranjo de lousa em JSON) precisa de desenho próprio no gerador de miniaturas: `lousaAmostra()` em `sdd/validation/req256/gerar-miniaturas.cjs`.
- **Validar a união nos dois Labs** antes de enviar: roteiros da linha nova na instalação dela e, na instalação de lançamento, tabelas criadas, telas novas respondendo e os roteiros que não dependem de dado preparado.

### REQ-260 / BATCH-269 — camada de provedores de IA (2026-10-07)

- **Falar com IA é pela `ia-provedores.php`**: `ia_provedor_servidor_do_banco($linha)` e depois `ia_provedor_gerar_texto()` ou `ia_provedor_gerar_imagem()`. Nada de `curl` próprio nem de chave no endereço; `ia_enviar_prompt()` já usa a biblioteca.
- **Teste de conexão sem limite de saída**: modelo que raciocina gasta o limite antes de responder e o teste falha à toa.
- **Biblioteca nova precisa de registro** em `$_GESTOR['bibliotecas-dados']` (`gestor/config.php`), senão `gestor_incluir_biblioteca()` não inclui nada e não avisa.
- **Célula condicional com marcador dentro** (`<!-- x < -->#tipo#<!-- x > -->`): trocar o marcador na célula antes de colocá-la na linha; a troca feita antes na linha não alcança o que entra depois.
- **Rolagem em 390 px no roteiro**: abrir a página já na largura de celular. Redimensionar a janela aberta deixa o menu lateral do painel no estado de desktop e acusa rolagem que não existe.
- **Pedido do editor à IA no roteiro**: `ajaxOpcao=html-editor-ia-requests` em tela com editor (`admin-paginas/adicionar/`), com `server_id`, `mode`, `prompt` e `data`; volta `status: Ok` e `data.html_gerado`.

### REQ-261 / BATCH-270 — ponto de extensão geral e conexão com o banco em pedido de IA (2026-10-07)

- **Recurso para todas as telas do painel**: hook `interface` / `pagina` (módulo e opção como argumentos), disparado no `interface_finalizar()` depois dos pontos por módulo. O callback sai cedo quando não se aplica.
- **Espera longa por serviço externo derruba a conexão com o banco**: o `banco_query()` só conecta quando não há conexão e não reconecta a que caiu; a gravação depois da espera falha com erro só no log. Antes de espera longa, soltar a conexão (`ia_provedor_banco_soltar()` é o modelo). Sintoma: registro que some de vez em quando, nos pedidos mais demorados.
- **O mesmo título de comentário abre dois blocos em `interface.php`** ("Disparar hook de página"): em teste de fonte, usar a última ocorrência.

### REQ-262 / BATCH-271 — pontos de extensão do uso de IA (2026-10-07)

- **Cota, crédito, auditoria e medição de IA se ligam em `ia-provedores` / `pedido.autorizar` (filtro) e `pedido.concluido` (ação)**; não se altera quem chama a camada. Quem chama informa `recurso` e `referencia` no pedido.
- **`banco_select()` devolve coluna calculada pela expressão inteira** (`SUM(x) AS total` é a chave) e separa colunas por vírgula: expressão com vírgula parte a coluna em duas. Defeito achado no módulo de créditos do site.
- **Teste sem rede da camada de provedores**: servidor do tipo compatível apontando para `http://127.0.0.1:9/v1` dá falha de comunicação imediata e exercita o caminho de erro sem sair da máquina.

### REQ-130 do site / BATCH-124 — mensagem de domínio no `formulario.js` (2026-10-15)

- **`input.closest('.field') || input.parent()` nunca usa o pai**: objeto jQuery vazio é truthy. Em formulário Tailwind sem `.field`, a mensagem de erro sumia. Agora: `closest('.field, .conn2flow-form-field')`, com reserva no pai.
- **Prompt novo no `form-ui` do core não chega a projeto com `form-ui` próprio** (o conn2flow-site tem um): o fallback do JS precisa ser legível, e o idioma vem de `gestor.language` (o `<html lang>` do site sai vazio).

### REQ-131 do site / BATCH-125 — estado semântico no `formulario.js` e painel sem laço (2026-10-15)

- **Semente de usuários sem perfil desde a REQ-202**: instalação nova criava o admin com `id_usuarios_perfis` nulo, e o `/dashboard/` redirecionava para si mesmo. `ensureAdminUser()` agora atribui `administradores`; `gestor_permissao()` responde 403 (tela do site restrito com textos `panel-access-denied-*`) quando a recusa é do próprio painel.
- **`formulario.js` só aplica classes de estado** (`has-error`, `c2fc-campo-invalido`, `c2fc-campo-msg-erro`, `c2fc-contador-excedido`, `c2fc-form-msg-erro`); o visual fica no `form-ui.css`. Teste em `tests/Unit/JS/forms.semantic-state.test.js` carrega o jQuery vendorizado; o `happy-dom` erra `.find()` com seletor de vírgula.

### REQ-274 / BATCH-283 — passe de navegador confiável no site restrito (2026-10-15)

- **Passe = cookie HMAC, não sessão**: `gestor_site_acesso_restrito_bypass_*()` na biblioteca `gestor`; chave derivada do `USUARIO_HASH_PASSWORD` (sem ele, não há passe) e salt `SITE_RESTRICTED_BYPASS_SALT` (trocar = revogar todos). O porteiro só o consulta para quem está sem sessão.
- **Botão novo no `admin-environment` precisa de `data-c2f-dica="@[[var]]@"`** com variável existente nos dois idiomas, senão o `RefinamentosReq243Test` falha.
- **E2E com `curl` no Git Bash**: `MSYS_NO_PATHCONV=1` faz o `curl.exe` não achar cookie em `/tmp`; usar `cygpath -m`. AJAX do painel pede `X-CSRF-Token` (meta `csrf-token`) e um só arquivo de cookies (`-b`/`-c`), porque o GET renova a sessão.

### REQ-275 / BATCH-284 — visibilidade e link direto privado nas páginas (2026-10-15)

- **`paginas.visivel` (padrão 1) + `hash_privado`**: o roteador lê os dois numa consulta à parte pela chave (`gestor_roteador_pagina_visibilidade()`), não na busca principal — durante uma atualização, antes da migração, coluna nova na busca principal derrubaria todas as páginas (o `banco_query` só devolve `false` e loga).
- **Página escondida = página inexistente**: sem `?acesso=`, o roteador segue o caminho do 404 (aqui é 302 para `/404`). Teste E2E deve comparar com uma rota que não existe, não com o código 404.
- **Formulários de páginas**: `#page-visibility#` entre a linha Tipo/Permissão e o Agendamento, componente `page-visibility-tailwind` em cada módulo, biblioteca `paginas-visibilidade.php`. Script PHP de inserção em lote: `unset` no array percorrido por `foreach` não pula o item (o `foreach` itera a cópia).

### REQ-277 / BATCH-286 — hotfix do atualizador pelo painel (2026-10-15)

- **Erro fatal não passa por `catch` nem `finally`**: a etapa web que morre (ex.: memória de 128 MB do PHP-FPM na sincronização de dados) deixava `temp/deploy.lock` preso por 2 h. A liberação vai num `register_shutdown_function` que olha `error_get_last()`. O PID da trava web é o do worker do FPM, que sobrevive ao fatal: checar PID não resolve sozinho.
- **Worktree no Windows nasce com CRLF** (`core.autocrlf=true`): testes de contrato com `"\n"` falham em massa (28 na primeira rodada). Antes da suíte: `git ls-files -z | xargs -0 rm -f && git -c core.autocrlf=false checkout -- .` — sem mudar o `autocrlf` do repositório, que é compartilhado.
- **Número de lote**: conferir `memory/implementation/` antes de criar `BATCH-NNN.md`; o agente do release tinha usado o BATCH-285 na mesma tarde e o `Write` sobrescreveu (restaurado do HEAD).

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

### REQ-223 / BATCH-232 e REQ-224 / BATCH-233 — lições recuperadas das worktrees (2026-10-04)

Transferidas em 2026-11-24 pela REQ-155 / BATCH-148 do site, antes de remover as worktrees `conn2flow-req223` e `conn2flow-req224` (texto sem commit no antigo `sdd/MEMORIA-ENGENHARIA-EXECUCAO.md`).

- Em páginas Tailwind, `interface_formulario_campos()` marca selects nativos com `data-c2f-select`; JS legado de módulo precisa escutar `change` ou excluir esses selects antes de chamar Fomantic.
- A publicação prefere `.min.js`; depois de alterar fonte, regenerar com Terser em LF e atualizar apenas as entradas correspondentes de `minify-manifest.json`.
- `asset_version` usa tokens SHA-256 determinísticos sobre os arquivos do módulo/owner; a transformação Node reproduziu o algoritmo oficial sem atualizar manifests de módulos não relacionados.
- Em recursos de página, resolva `tailwind_sources` a partir de `resources/<idioma>/pages/<id>/`; para o Dashboard, `../../../../dashboard.php` chega ao renderer. Cobrir os metadados e a existência do PHP no teste de contrato.

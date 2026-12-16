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

### REQ-364 / BATCH-374 — avatar do usuário e aba Personalizações (2026-12-16)

- **Contrato novo em `gestor/bibliotecas/usuario-preferencias.php`** (require no fim de `bibliotecas/gestor.php`): `usuario_preferencia_obter/salvar` (allowlist chave+valor), `gestor_usuario_avatar()` e `gestor_usuario()` com `avatar`/`avatar_url`/`avatar_origem`. Lib nova carregada pelo `gestor.php` precisa entrar na `cli/demo-wasm.allowlist` (`DemoWasmBundleTest`).
- **`<img>` do avatar vive no template**, em bloco `<!-- x < -->` preenchido por `gestor_usuario_avatar_html_aplicar()`: o `PerfilUsuarioRecursosTest` barra HTML montado no PHP e a classe Tailwind só compila se estiver na fonte escaneada. Fallback do Gravatar sem `onerror` inline (CSP): `alt=""` + JS remove a imagem no `error`.
- **happy-dom busca a URL de verdade ao setar `iframe.src`** (ECONNREFUSED no log): no teste, redefina `src` na instância.
- **`finfo::file` num `.php` de teste no Windows** devolveu "Invalid argument" (antivírus): use `@` e trate `false` como tipo recusado. GD ausente no PHP do Windows: o teste de re-encode é pulado e roda no `ssh lab`.
- **Revisão:** a galeria aceitava `avatares/<hash alheio>` e o unlink apagava a foto do outro. Agora há três barreiras: a galeria recusa `avatares/`, o upload usa o nome `u<id>-<hex>` e `usuario_avatar_arquivo_apagavel` confere o dono e a ausência de outras referências. Os endpoints passam por `perfil_usuario_ambiente()`, com dublês sob `CONN2FLOW_TESTING`. O cache de schema fica em `$_GESTOR['usuario-preferencias-schema']`.

### REQ-362 / BATCH-372 — fechamento UI 3.0 e consolidação na main (2026-12-16)

- **A Editbar (`dashboard.toolbar.js:166-177`) empurra o `top` de todo `position:fixed` da página pela altura dela**, exceto `[data-c2f-viewport-positioned]`. Camada fixa nova (sombra, loader, seletor) precisa do atributo, senão desce 30 px. O jar do `auth:cookie` não recebe a Editbar: para reproduzir, injete `dashboard.toolbar.js` e um `#c2f-site-toolbar`.
- **Iframe distribuído com altura do conteúdo**: a rolagem fica no pai e o iframe recebe a parte visível (`html[data-c2f-fit]`, `--c2f-vp-top/-h/-bottom`). Recursos novos do canal entram por handshake (`c2f:distributed:features`), nunca presumidos: o Central atualiza separado do site do cliente, e o pai antigo ignoraria a mensagem (link morto).
- **Link para outro módulo dentro do mesmo `/_distributed/run/<hash>/`** dá 403 em branco (contexto por módulo): o pai abre a rota do módulo (`c2f:distributed:module`).
- **Classe de tamanho do Lucide fora da folha do Tailwind** (`size-3`) deixa o SVG em 24 px. Meça no Chromium.
- **Animação curta com expo-out parece estática**: 280 ms com `cubic-bezier(.22,1,.36,1)` termina em ~100 ms. Traço de SVG ficou em 420 ms ease-in-out.
- **Gaguejo em gesto de grade**: arredondar para a célula a cada `pointermove` congela o objeto e o faz pular. Siga o ponteiro em px e mostre a célula de destino numa sombra; assente só ao soltar. Para medir o atraso, compare cada quadro com `performance.now()` desde o `pointerdown` (o `timeStamp` do evento dá falso atraso de 1 evento).
- **MutationObserver em `document.body`**: filtre `Element`, agregue o lote num microtask e deduplique por ancestral num `Set` (o `some(contains)` é O(n²) no CodeMirror).
- **Consolidação de branches na `main` com derivados**: resolva só dentro dos blocos (`resolver_blocos.py` no scratchpad do lote), regenere (`assets:minify` + `--build-only`), restaure os `*Data.json` só de EOL e o `generated_at`. Renove a allowlist sobre a união `git diff --name-only HEAD` ∪ `MERGE_HEAD`. Em versão de componente conflitante, mantenha a maior (o `resources:sync` sobe sozinho). Confira as fontes contra a branch de integração já validada (`git diff integ/... -- gestor tests` vazio).
- **`ai:archive-memory --repair-links`** reancorou 179 links quebrados antigos. Linha de base com verificador próprio (`links_orfaos.py`): 188 → 9 (todos históricos).
- PHPUnit completo no Windows com `OPENSSL_CONF` e sem `gestor/temp/req332-asset-version.php`: 2771 testes, 0 falhas.

### REQ-360 / BATCH-370 — UI 3.0 Motion Layer (2026-12-15)

- **Classe utilitária do `controles.css` fora de camada vence o Tailwind** (`@layer utilities`): pôr `.c2fc-numero-valor` (que já tinha `color`/`line-height`) em cards Tailwind apagou as cores semânticas. Gancho JS em atributo (`data-c2f-numero`) e estilo por utilitário (`tabular-nums`).
- **Saída de `<dialog>` com `overlay`/`display allow-discrete` só sob `@supports (overlay: auto)`**: sem `overlay` (Safari/Firefox) o diálogo fica ~280 ms "fantasma" no fluxo após `close()`. Painel do select anima só `opacity`+`clip-path` (o JS mede `getBoundingClientRect`, REQ-320).
- Reduced motion com `0.01ms` (não `none`) mantém `animationend`/`transitionend` disparando; acrescentar `animation-iteration-count: 1` e excluir `.c2fc-giro`/`.loading`.
- happy-dom não aplica CSS: `sairDepois` remove na hora quando o estilo computado não tem duração, então testes antigos de remoção síncrona seguem verdes; a saída animada se testa com `vi.spyOn(window,'getComputedStyle')`.
- Indicador FLIP: limpar classes de estado após **dois** rAF (um pode cair antes da pintura); ResizeObserver no container **e** no item ativo, mais `document.fonts.ready`. Módulo que reescreve `className` das abas (admin-comunicacao.js:432) tira `c2fc-aba` e corta o 1º deslize.
- **Labs rodando branch não integrada**: com a REQ-358 nos Labs e fora da `main`, publicar a REQ-360 (base `main`) a retiraria. O humano escolheu branch local de integração (`integ/req-358-360-lab`): só derivados conflitam; resolver com `assets:minify` + renovar hashes do allowlist dos dois lados.
- Renovar allowlist só de arquivos alterados (lista do `git diff --name-only`): `tr -d '\r'` corrompe o hash de binários e o próprio allowlist é CRLF (tirar `\r` do caminho).
- `manager:update-all --build-only` na branch do lote gera os derivados (checksums do `resources:sync`) sem tocar Lab; `AdminCronReq032Test` depende disso.
- PHPUnit Windows: `gestor/temp/req332-asset-version.php` (ignorado, 05/12) quebra o `SecurityStaticGuardTest` — resíduo ambiental, não apagar sem o humano.

### REQ-359 / BATCH-369 — worker Tailwind persistente, pool e fila da máquina (2026-12-15)

- **O custo estava nos inputs completos**: layout, bundle e página com layout por perfil fazem a detecção automática do projeto inteiro. No Site, foram 448 varreduras de ~6 s (97% do lote). O worker guarda a varredura da raiz por thread. Site inteiro: 317,8 s → 51,6 s (`--jobs=4`); 4 páginas: 4,1 s; cache quente: 2,6 s.
- **O Oxide lê `*.tmp-*`/`*.new-*`** (só `.css` é ignorado): em compilação paralela, temporário dentro de `resources/` vaza classes para o layout de outro recurso. Temporários em `.tailwind-build/outputs/` e publicação dos sidecars só depois do lote.
- **`jobs=4` venceu `jobs=10`** (51,6 s × 58,0 s, metade da RAM). A fila da máquina (`flock` em `<temp>/c2f-tailwind-build.lock`, `TAILWIND_QUEUE=0` desliga) serializa os agentes.
- **Fixture de Tailwind real precisa de `node_modules` acima e fora de pasta ignorada pelo git** (`tmp/`, `.tailwind-build/`), senão `@import "tailwindcss"` não resolve ou a detecção automática pula tudo. Use `tests/Fixtures/`.
- **Cache frio da worktree do Site não era bug**: o manifest é versionado e a chave é relativa; compilar contra um Core com `admin-topbar`/modais diferentes (REQ-352/355) invalida todas as páginas de forma legítima.

### REQ-358 / BATCH-368 — URL limpa do distribuído, giro único, utf8mb4 (2026-12-15)

- **Emoji no MariaDB**: conexão em `utf8` (3 bytes) recusa emoji mesmo em coluna `utf8mb4`. O conserto é o `mysqli_set_charset('utf8mb4')` em `banco.php` (com recuo para `utf8`); converter a coluna sozinho não basta.
- **`cli/demo-wasm.allowlist`**: hash SHA-256 dos bytes LF, só de arquivo de **texto**. Script genérico que tira `\r` de tudo estraga ~300 hashes de binário; renove só os arquivos tocados.
- **happy-dom + jQuery**: `find('input:not([type="hidden"])')` volta vazio no happy-dom; `el.querySelector(...)` nativo funciona.
- **Contar giro no Chromium**: conte todo `.c2fc-giro` visível (subindo pelos pais: display, visibility, opacity, hidden), não só `.c2fc-carregando.c2fc-pagina`; coberturas de seção (pré-visualização) usam outro contêiner. Captura de tela pega o esmaecer do pai; amostre a cada 15–25 ms.
- **503 em `/_distributed/run/` no Lab**: sob navegação rápida o Central fica "Sem resposta da instalação distribuída" (`php-error.log`). É ambiente; repita com o Lab ocioso antes de registrar falha.
- `manager:update-all` em árvore Windows deixa ~25 arquivos só com diferença de fim de linha: restaure um a um (`git checkout -- <arquivo>`) e commite só os derivados reais.

### REQ-352 / Bloco 3 extra — "select duplo" com select dentro de label (2026-12-14)

- **Causa**: o `<label>` repassa o clique ao controle rotulado (o `<select>` nativo escondido); `pointer-events:none` no nativo não impede esse repasse. `controles.js` ganhou `blindarRotulos()` (click em captura no `document`: se `label.control` é nativo de casca viva, `preventDefault` e foco no gatilho) e o gatilho passa a usar `aria-labelledby` dos `nativo.labels`.
- Vitest usa **happy-dom** (não há jsdom instalado); o happy-dom reproduz o repasse do rótulo, então dá para provar a regressão. Guarda estática em `controles-select-rotulo.test.js`; comentário com tag literal de label dispara a guarda.
- Varredura de disco no OneDrive com a suíte inteira passa dos 5 s: `req352-ui3-guarda` (abas) dá timeout pré-existente; teste de varredura novo nasce com timeout de 30 s.
- `DemoWasmBundleTest` acusa `assets/asset-versions.json` já no HEAD (pré-existente); `controles.min.js` precisa de novo hash no allowlist depois do `assets:minify`.

### REQ-354 / BATCH-364 — fechamento do Bloco 1 Core (2026-12-14)

- **Incluir `atualizacoes-sistema.php` fixa `$BASE_PATH` global** (`require_once`): testes que o incluem devem usar `RunTestsInSeparateProcesses`, ou reatribuir o global.
- `admin-comunicacao` aceita `CONN2FLOW_DISABLE_MODULE_START` para ser incluído em teste sem disparar o `*_start()`.
- **Suíte LF de referência** em `~/c2f-lf-baseline/conn2flow` no ssh lab: `git fetch` do repositório principal e checkout do commit a medir (base `342f9a70` = 2507/0; `907d1951` = 2547, 0 falhas, 6 skipped); conferir que `gestor/` não ganhou resíduo.
- **Iframe distribuído no Chromium**: Playwright headless + `./c2f auth:cookie`; o chrome-devtools MCP não injeta o cookie HttpOnly particionado. O BL-067 só falhou (tela em branco) no navegador, não nos testes unitários: reentrada exige marcador de expiração + ack do pai.
- `manager:update-all` imprime `ERROR DocumentRoot não informado` numa etapa intermediária e mesmo assim conclui com saída 0; olhe o código de saída e o resumo final.

### REQ-354 / BATCH-364 P5 — vazamento da suíte e poda (2026-12-14)

- **Vazamento em `gestor/`**: `AtualizacoesManifestoIntegracaoTest::testAtualizacaoDoCorePreservaASobreposicaoDoProjeto` usava `global $BASE_PATH` como destino; como `atualizacoes-sistema.php` é `require_once` e fixa `$BASE_PATH` na primeira inclusão (outro teste pode ter incluído antes com `gestor/`), `controladores/x.php`, `bibliotecas/y.php` e `installation/` caíam no `gestor/` real. Correção: o teste atribui `$BASE_PATH = self::$base` (tmp com teardown). Regra: teste que usa global fixado por `require_once` deve reatribuí-lo.
- BL-069: só o `galleries-carousel` não tinha `relative` (slider já tinha); `figure` ganhou `relative overflow-hidden`; versão do template em `galleries.json` 1.11 ➔ 1.12 (pt-br e en; não há es).
- Poda: BATCH-INDEX (10 correntes + resumo 1 linha) e esta memória (318 ➔ ~190 linhas) arquivadas em `archive/`, sem apagar.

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



### Histórico arquivado (2026-10-19 a 2026-11-26)

| Tarefas | Arquivo |
| --- | --- |
| REQ-309/BATCH-318, REQ-308/BATCH-317, REQ-300/BATCH-308-309, REQ-297/BATCH-305, REQ-292/BATCH-300, REQ-283/BATCH-292, REQ-284 a 290/BATCH-293 a 298, REQ-298/BATCH-306, REQ-301/BATCH-310 | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-19-a-11-26.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-19-a-11-26.md) |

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

### REQ-355 / BATCH-365 partição 4A — BL-066, BL-081 e leitura sem bloqueio (2026-12-14)

- **Etapa de banco no CLI**: `executarAtualizacaoBanco()` chama `atualizacoes_banco_subprocesso()` (proc_open com ARRAY, sem shell; senha fora da linha; filho carrega `config.php` por `--env-dir` + `SERVER_NAME`). O painel (FPM) segue inline. Standalone do script de banco agora aplica `--data-dir` depois do `parseArgs`.
- **`proc_get_status` consome o `exitcode`**: depois dele `proc_close` devolve -1; guardar o código da primeira leitura sem execução (`ProcessStreams::run` / `atualizacoes_subprocesso_executar`, caminho Linux).
- **TLS do Lab**: `--cacert ~/.conn2flow-lab-ca.crt --ssl-no-revoke` (Schannel) valida `conn2flow.local` e `distribuido-conn2flow.local`; o `-k` era desnecessário. O Linux do Lab já confia na raiz (curl/PHP do WSL dão 200 sem CA extra).
- **Pipes do `proc_open` no Windows não aceitam modo não bloqueante** e `stream_select` devolve tudo pronto: alternar leituras trava (revisão da 4A). No Windows: stderr em arquivo temporário (`2 => ['file', $tmp, 'w']`) e stdout bloqueante com `fgets`; no Linux, pipes não bloqueantes alternados. Testar sempre também com o PHP do Windows (o do `./c2f`).
- **`config.php` sem `.env` imprime o 503 e sai com código 0**: subprocesso que o carrega precisa de sentinela em `register_shutdown_function` (`exit` dentro dela define o código).
- **`--dry-run` do script de banco NÃO é seco**: roda migrações (sem `--skip-migrate`), grava `manager_updates` e limpa sessões (sem `--defer-session-reset`).
- **`curl_close()` é deprecated no PHP 8.5** (sem efeito desde 8.0): não usar em código novo.

### REQ-356 / BATCH-366 — escopos de PAT, catálogo de modelos e MCP (2026-12-14)

- **Refresh token por rotação entre entradas de worktree**: entradas do `environment.json` que compartilham o mesmo refresh token disputam a rotação; quem renova primeiro invalida a outra (401). Emitir par próprio por entrada.
- **PHP troca o status para 401 ao receber `WWW-Authenticate`**: `header('WWW-Authenticate: ...')` sobrescreve o código; chamar `http_response_code(<código>)` depois (vale para 403/405 com o mesmo cabeçalho).
- **`DemoSqliteSeedTest` desfaz o fim da lista de migrations**: migration nova no fim da lista exige ajustar o teste/seed do demo (ele reverte as últimas); conferir após criar migration e renovar a allowlist `demo-wasm`.
- **Clipboard API bloqueada em iframe** (sem `clipboard-write`): copiar com fallback `document.execCommand('copy')` a partir de `textarea` temporário.
- **Escopo de PAT**: guarda central no roteador (`api_rota_cobrar_escopo`); token legado sem `escopos_versao` vale `read+write+deploy`; token na URL responde 400. MCP: `Origin` estranho 403, corpo > 1 MB 413, auditoria `mcp-audit` sem argumentos nem token.
- **SSRF no `openai-compativel`**: resolver o host e fixar o IP na conexão; bloquear loopback, link-local, metadados e NAT64; sem proxy.

### REQ-357 / BATCH-367 — modais em <dialog> e allowlist do Demo (2026-12-15)

- **Renovar `cli/demo-wasm.allowlist` só nas entradas modificadas** (`git status` M): recalcular todas a partir do checkout Windows troca o hash de binários (png/webp/woff) e de texto inalterado (CRLF). Bytes LF do arquivo modificado; o resto fica.
- **`DemoWasmBundleTest` no clone LF do `ssh lab`**: 8 de 9 rodam; rode `--filter DemoWasmBundle` depois de renovar.
- **Canal distribuído no Chromium**: `/checkouts/adicionar/` no host distribuído vira `/distribuido/checkouts/adicionar/` e a tela real roda no frame `https://conn2flow.local/_distributed/run/<hash>/<rota>`; medir dentro desse frame.
- **Contrato das variantes `-tailwind`** (`HtmlEditorTailwindReq219Test`): toda classe-gancho da original continua na variante; ao trocar markup, mantenha a classe (ex.: `dimmer`) sem `ui`.

### Release gestor-v3.2.0 — Playwright demo-wasm em timeout (2026-12-15)

- **`cli/demo-wasm.allowlist` é o inventário do bundle**: biblioteca nova exigida por `gestor.php` (REQ-355 `site-noindex.php`/`site-logo.php`) fora dela = fatal no PHP-WASM, SW responde 503 e o E2E só estoura o timeout. Guarda: `DemoWasmBundleTest::testApprovedLibrariesOnlyRequireApprovedSiblings`.
- **Diagnóstico do demo-wasm sem trace na CI**: rode local no Windows (`start /low`, `--trace on`), descompacte `trace.zip` e leia `test.trace` (passo parado) e `0-trace.trace` (eventos `console`: stderr do PHP-WASM aparece lá).
- **Reset da toolbar do Demo no painel** usa o diálogo UI 3.0 (`c2fControles.dialogo.confirmar`, role `dialog` "Confirm", botão "OK"), não `window.confirm` (REQ-352).

### REQ-361 / BATCH-371 — UI 3.0 Onda 2, orquestração com 4 subagentes (2026-12-16)

- **`git checkout --theirs -- <arquivo>` num merge descarta também os trechos que o merge automático já tinha trazido do outro lado.** Em derivados com conflito, refaça com `git checkout -m -- <arquivo>` e resolva só dentro dos blocos (awk mantendo um lado); depois regenere com o pipeline.
- **Allowlist do Demo em branch de integração:** o hash herdado de um bloco de conflito pode não bater com o arquivo mesclado (ex.: `controles.js` da 358 + 360). Use o laço "rodar `DemoWasmBundleTest::testCliBuildPublishesOnlyApproved` → renovar o arquivo acusado (bytes LF)" até ficar verde, e só então faça o commit (a guarda acusa um arquivo por vez).
- **Sombra coordenada pai/iframe (distribuído):** furo de `clip-path` arredondado PARA FORA deixa fresta clara de 1 px de dispositivo em DPR 1,1. O correto é para dentro nos quatro lados (ceil topo/esquerda, floor direita/base, cobertura máx. 1 px). Mede-se a luminância por linha de dispositivo num screenshot com `deviceScaleFactor`, decodificado com `createImageBitmap` + `OffscreenCanvas` (sem lib de PNG).
- **Guarda "há modal aberto?" no Gestor:** `[aria-modal="true"]:not(.hidden)` casa modais fantasmas fechados no Dashboard real (`#ai-fields-redator` com `display:none`, alertdialog dentro de um ancestral `.hidden`). Filtre pela visibilidade real (ancestrais + `checkVisibility()`). O happy-dom não tem layout: o teste precisa simular as duas formas de ocultação.
- **Lousa do Dashboard é grade** (`CELL=90`, `ROW=20`): o snap em px só é honesto se a posição sobreviver ao arredondamento final, e o "1 px" das setas vira 1 coluna / 1 linha. O normalizador PHP (`dashboard_widgets_layout_normalizar`) descarta chaves desconhecidas: campo novo precisa entrar no JS e no PHP, gravado só quando diferente do padrão (assim o JSON legado sai igual byte a byte).
- **Validação que mexe na Lousa** grava a preferência do admin (localStorage + POST `salvar-preferencias`). O reflow por colisão não se desfaz com a seta oposta: capture o layout antes e reaplique pela mesma rota (`memory/validation/req-361/v2-restaura2.cjs`).
- **`manager:update-all` reimplanta o Lab inteiro em ~10–25 s:** para validar um ajuste só do lado pai do distribuído, basta reimplantar o Lab distribuído; o principal pode ficar com o validador rodando.

### REQ-365 / BATCH-375 — dicas, busca vazia e modal sob a Editbar (2026-12-16)

- **Editbar real no Chromium sem injeção:** some ao jar do `./c2f auth:cookie` o cookie de perfil `_C2FCP_<sufixo do jar>` com qualquer valor (`gestor_usuario_perfil()` só checa existência). O jar de admin cai para `/signin` quando outro agente gera cookie do mesmo usuário: gere de novo.
- **`transform` no `:hover` do botão cria contexto de empilhamento** e prende o `::after` da dica abaixo de irmãos posicionados (indicador FLIP z 1). Solução: `isolation:isolate` na faixa com indicador e o dono da dica a z 2 só em hover/foco (nunca 100050: atravessaria overlays e a topbar).
- **`[data-c2f-dica]{position:relative}`** tira do lugar elementos `absolute/fixed/sticky` do Tailwind; neles só `aria-label`. Dica nunca no `<select>` nativo nem em `.c2fc-select-gatilho` (o `::after` é a seta).
- **`space-y-*` do Tailwind v4 dá margem a filho `fixed inset-0`** e encolhe o backdrop (faixa sem sombra): `margin:0` nos pop-ups.
- **`modelo_var_troca` troca só a 1ª ocorrência:** marcador repetido (dica + `aria-label`) precisa de `modelo_var_troca_tudo`, senão sai `#x#` cru no 2º atributo.
- **`resources:sync` sobe a versão do recurso sozinho quando o checksum muda:** teste não deve fixar versão exata; compare com a de HEAD.
- **Registro `user_modified=1` no banco do Lab** recebe a versão nova só em `html_updated` (DEC-136): HTML antigo no Lab não é falha do deploy; consulte `layouts.user_modified` antes de investigar.
- **Renovar a allowlist do Demo por script** (só entradas `M`, bytes LF) e restaurar o carimbo do `schema-metadata.json` também no hash da allowlist.

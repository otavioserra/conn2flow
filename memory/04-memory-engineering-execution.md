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

## Regras recorrentes (destiladas das podas)

- **`cli/demo-wasm.allowlist`**: SHA-256 dos bytes **LF**, só de arquivo de texto. Renove só as entradas modificadas (`git status` M) por script; nunca recalcule tudo (estraga binários e texto CRLF). Laço: rodar `DemoWasmBundleTest::testCliBuildPublishesOnlyApproved` → renovar o arquivo acusado → repetir. Biblioteca nova exigida por `gestor.php` precisa estar na lista (senão 503 no PHP-WASM). O carimbo `generated_at` do `schema-metadata.json` volta ao do HEAD, inclusive no hash. Após criar migration, conferir `DemoSqliteSeedTest`.
- **Resíduo da suíte PHPUnit** em `gestor/` (`bibliotecas/y.php`, `controladores/x.php`, `gestor.zip`, `installation/`): conferir `git status` e mover para fora antes de pipeline/commit. Teste que usa global fixado por `require_once` (`$BASE_PATH` de `atualizacoes-sistema.php`) deve reatribuí-lo ou rodar em processo separado.
- **CRLF no Windows**: `git diff --ignore-cr-at-eol` separa mudança real; `manager:update-all`/`project:update-all` deixam derivados só-EOL (restaurar com `git checkout -- <arquivo>`); `ERROR DocumentRoot não informado` na etapa 2 é benigno (olhe código de saída). `sed -i` do Git Bash converte CRLF em LF.
- **`modelo_var_troca` troca só a 1ª ocorrência**: marcador repetido exige `modelo_var_troca_tudo`. **`resources:sync` sobe a versão sozinho** quando o checksum muda: não somar à mão e não fixar versão exata em teste.
- **happy-dom** não aplica CSS nem implementa `:modal`; `jQuery find('input:not([type="hidden"])')` volta vazio (usar `querySelector`). Git Bash converte `/rota/` em caminho Windows: `MSYS_NO_PATHCONV=1`.
- **Registro `user_modified=1` no Lab** recebe a versão nova só em `html_updated` (DEC-136). Cookies do iframe distribuído são `Partitioned`; Playwright com `./c2f auth:cookie` (jar do admin cai para `/signin` se outro agente gerar cookie do mesmo usuário).
- `.gitignore` do core ignora `.claude/*`: `settings.json`, `hooks/`, `output-styles/` entram com `git add -f`; `.claude/rules/` do core não é versionado.

## Tarefas recentes

- 2026-12-26 (REQ-443/BATCH-453): (1) mudar qualquer JS próprio altera `gestor/assets/minify-manifest.json`, que tem hash em `cli/demo-wasm.allowlist`, mesmo que o módulo não esteja no Demo. (2) No Windows, `OPENSSL_CONF=<core>/gestor/demo-wasm/openssl.cnf` faz passar os testes `Req373*` que geram chave. (3) Publicado só no dev1 em 26/12, junto do deploy único da Site REQ-297 (`df1fd0e15`, `perfil-usuario` 1.9.1).
- 2026-12-26 (REQ-441/BATCH-451): (1) `git cherry` marca `+` mesmo com o conteúdo já presente em outra forma: compare hotfix e ponta trecho a trecho. (2) Regressão de mudança sem commit: clone `--shared` no Lab, aplique o patch, faça commit lá e use `regressao.py --core CAMINHO@COMMIT`. Sem `--site`, dois testes do Core a mais ficam pulados. (3) Playwright com `--output=<pasta fora do repositório>` não altera `tests/E2E/test-results/.last-run.json`.
- 2026-12-25 (REQ-440/BATCH-450): (1) `resources/` do projeto **não** vai para o servidor; comparar o Site instalado com o commit dá centenas de diferenças ali, e isso é normal. Só conta o que está fora de `resources/`. (2) O bundle consolidado não acha o Tailwind em projeto sem `node_modules`: exporte `NODE_PATH` do Core antes de sincronizar ou publicar. (3) Tempo medido com outra carga na máquina engana: a prévia mostrava ganho na sincronização, e três rodadas alternadas mostraram perda de 2 s. (4) `cmd1 | tee | tail && echo OK` diz OK mesmo com diferença: confira o código do comando certo. (5) O `c2f css:audit` não roda dentro do servidor (BL-180); use o script direto. (6) Variável de ambiente que começa com `/` vira caminho do Windows no Git Bash; use `MSYS_NO_PATHCONV=1`.
- 2026-12-25 (REQ-439/BATCH-449): (1) a pasta temporária é compartilhada entre agentes: script com nome genérico (`ed2.py`) foi sobrescrito por outro; use nome com o número do lote. (2) `while read` com PHPUnit para cedo, porque o PHP consome a lista: use `</dev/null`; para filtrar a saída, `--colors=never`. (3) `executionOrder="depends,defects"` com cache roda primeiro o que já falhou e cria falha de ordem: confirme com `--order-by=default --do-not-cache-result`. (4) Teste que carrega módulo sem `gestor.php` precisa de `tests/Fixtures/gestor-texto.php`. (5) O JSON da página usa `JSON_HEX_TAG`: procure `\u003Cb\u003E`, não `<b>`. (6) `$_GESTOR['javascript-vars']` não resolve mais marcador: resolva no PHP com `gestor_variaveis()`. (7) `AparenciaDeadlockReq437` pede usuário MariaDB com `PROCESS`. (8) No Windows, função PHP registrada no PDO SQLite recebe inteiro em 32 bits: epoch depois de 2038 chega errado.
- 2026-12-25 (fechamento Sistema + Temas): (1) derivados do Core e do Site saem de dois clones LF lado a lado; o do Site fica sem `node_modules`, senão entra outra versão do Tailwind. (2) `distributed-overlay.zip` é ignorado pelo git: publicar do clone que o gerou. (3) Troca em massa de escape: procurar também modelo HTML com rótulo legítimo, `.html()` no JavaScript e `html_finalizar()`, que desfaz a entidade. (4) `main` pode estar à frente da última tag: hotfix de segurança pede decidir a base.
- 2026-12-23 (REQ-427/BATCH-437): (1) `preserve_on_user_modified` só vale depois de regenerar `schema-metadata.json`, que sai do `tables_config.json`; campo sem coluna `<campo>_updated` é preservado sem guardar a versão nova. (2) Token CSS opcional fica sem valor em `:root` e com a lista antiga de reserva no `var()`; reaproveitar um token que já tem valor mudaria o Original. (3) O Vitest completo pode cair por falta de memória no Windows: `npx vitest run --pool=forks --poolOptions.forks.maxForks=3`.
- 2026-12-23 (REQ-423 a 425/BATCH-433 a 435): (1) SQLite recusa `ON DUPLICATE KEY UPDATE` e `banco_query` só devolve `false`; a tradução para `ON CONFLICT` fica em `banco-sqlite.php` e a API também estava fora do ar por isso (503). (2) Abas simultâneas disputam o token CSRF e a sessão, e a configuração de listagem guardada sem idioma faz a última aba vencer. (3) O Chromium serializa GETs iguais e esconde a corrida: reproduza também por HTTP paralelo. (4) A allowlist do Demo usa hash dos bytes LF, mesmo quando o arquivo na árvore está em CRLF. (5) `.c2fc-botao` tem `white-space: nowrap`: rótulo longo em coluna estreita estoura a tela.
- 2026-12-23 (REQ-424, XHR): dublê de XHR precisa seguir a ordem real de eventos do navegador; o Lab pegou o que o Vitest não mostrava (403 visível e reenvio gravando em silêncio).
- 2026-12-23 (REQ-424): ao mudar uma chave de sessão compartilhada, procure quem a monta à mão nas outras worktrees; merge sem conflito não prova compatibilidade.
- 2026-12-23 (polimento, `feat/polimento-temas-homologacao-e-phpunit`, só local): `assets/asset-versions.json` é entregue pelo Core e pelo projeto; copiar um sobre o outro congelava o `?v=` do JS do Core. Agora cada canal mescla a própria camada em `layers` (`instalacao_assets_mesclar`; nos scripts, `project_transport_merge_asset_versions`). Exclusivos ficam intactos; dono entregue por mais de uma camada (`modulos`, `templates`) recebe token derivado de todas. Destino antigo só recupera os tokens do Core na primeira entrega do **Core**. Limites: rollback de um snapshot antigo devolve o arquivo inteiro; `synchronize-manager.sh` sem `--project` ainda copia o do Core por cima.
- 2026-12-23 (união do polimento de Temas à `main`): (1) `AssetVersionsMesclaTest::testScriptsDeSincronizacaoMesclamPorCamada` falha no Lab quando o PHPUnit roda direto no `ssh` (`SHLVL=1`): o `bash -l` do teste executa `~/.bash_logout` e devolve 1. Rode com `SHLVL=3`. (2) No Linux, `node_modules` precisa ser o de `~/c2f-lf-temas`; o do Windows derruba o Demo WASM e o Tailwind. (3) `manager:update-all` entrega só a camada `core` do `asset-versions.json`; a camada `projeto` entra no próximo `project:deploy`.
- 2026-12-23: **cwRsync expande `*` da linha de comando** (`--exclude "*"` virou a lista da pasta atual e copiou o repositório para o destino temporário). Nada de curinga em argumento de rsync: usar arquivo exato ou `--exclude-from=-`.
- 2026-12-23 (decisão do Engenheiro Chefe): Temas fica `homologated-pending-human-check`; todo item novo para o humano entra em `memory/PENDENCIAS-HUMANAS-TEMAS.md`. REQ-390 é do Sistema.

### Consolidação pré-release do Core — REQ-367/371/372/386/401 (2026-12-23)

- Merge automático pode manter duas funções iguais dentro de `if(!function_exists)`: só a primeira vale. Depois do merge, procure definições repetidas.
- `git diff --name-only` esconde sujeira só-CRLF; use `git status --porcelain`.
- `asset_version` usa bytes crus: CRLF ou LF em `browser-contract.css` muda o valor.
- A primeira geração de derivados não é ponto fixo: rode duas.
- Antes de publicar em Lab compartilhado, inventarie os hashes; publicar uma frente reverte o código não commitado de outra.
- E2E que mede pixel arredonda o `x` da caixa (`Math.round`), que é fracionário e muda com a fonte do sistema.
- `memory:index` apaga o "Catálogo de Pastas Temáticas" de `memory/index.md`: confira o diff e restaure o arquivo.
- Teste que compila Tailwind com limite de 5 s (`req373-ponte-utilities`) estoura na bateria fatiada por disputa de CPU; rode o Vitest sozinho para confirmar.
- Antes de comparar estilos na pré-visualização, espere a cobertura de carregamento sair; compare desligado com desligado.
- O PHP do WSL Ubuntu não tem `pdo_sqlite`: a bateria roda no `ssh lab` com `raw/active/integracao-pre-release/bateria/bateria.sh`.

### REQ-415 a 420 / BATCH-425 a 430 — onda 5 de temas (2026-12-23)

- Allowlist do Demo precisa de **toda** migration, em ordem de data (teste `Req415`); sem uma, o visitante fica preso na versão antiga.
- Iframe que herda `color-scheme: dark` pisca em branco na reabertura: `color-scheme:light` no elemento.
- Layout mínimo compartilhado não recebe marca: a elegibilidade vem do layout original. Regra de foco nova vai em `@layer base`.
- `:has` com troca de `src` por DOM só reavalia no quadro seguinte; redimensionar o iframe da barra remonta o "•••".
- E2E que salva página gera `robots.txt`/`sitemap.xml` em `gestor/assets` (`apoio/gestor-sqlite.js` agora limpa); spec que troca tema usa `apoio/temas.js`.
- `resources:sync` sobe a versão sozinho: não somar à mão.

### REQ-396 a 400 / BATCH-406 a 410 — onda 4 de temas (2026-12-22)

- Suíte com `reducedMotion` forçado escondeu o foco perdido durante a animação de saída: provar foco com o movimento padrão e ter casos reduzidos à parte.
- Modal sem marca de negar (`data-c2f-modal-negar`) focava **Confirmar**; em ação destrutiva o padrão tem de ser seguro mesmo sem a marca.
- Verificador de tela aceitava página com "Fatal error" do PHP em HTTP 200: URL certa e título não bastam, exigir painel visível e reprovar a mensagem de erro.
- O `happy-dom` guarda o callback do `MutationObserver` em `WeakRef`: falha intermitente após coleta de lixo; o teste precisa de referência forte.
- No Escuro, conteúdo do autor precisa de fundo **e** texto próprios, em `@layer base` (classe ou CSS do autor continua vencendo).
- Diferença intermitente: comparar base contra base antes de chamar de regressão.
- Iframe transparente ganha fundo opaco quando o `color-scheme` dele difere do da página; o estilo computado não mostra, compare pixels. Só aparece com a página **carregada** no tema: trocar o atributo no navegador não revela.
- Validação de tema por amostra (orientação do operador no guia da onda 4); rodada Linux final de `b43871bef` sem falha nova (BATCH-410).

> Mais novas primeiro. Histórico podado em `memory/raw/archive/original/04-memory-engineering-execution-2026-12-16.md` (íntegra) e `memory/raw/archive/compacted/04-memory-engineering-execution-2026-12-16.md` (síntese, 1 linha por tarefa removida); poda anterior em `*-2026-12-02.md` nas mesmas pastas.

- 2026-12-16 (release gestor-v3.3.0, par do Site REQ-268/BATCH-256): preparação e publicação sem REQ própria. Aprendizados: (1) `cli/demo-wasm.allowlist` é LF (não CRLF; a nota antiga estava errada). O conferidor deve seguir `DemoWasmBundle::readPublicFile`: CRLF→LF só nas extensões de texto, exceto `*.part-N.json`. Na 3.3.0 só o `config.php` precisou de hash novo, porque cada REQ já renovava os seus. (2) **[Corrigido em 2026-12-17: a causa não é a ordem da migration; é a conexão `utf8` de 3 bytes aberta pelo `banco.php` antigo, ver BATCH-381. O texto abaixo é o diagnóstico original, errado quanto à causa e à sugestão "aplicar migrations antes de arquivar choques".]** O atualizador grava choques em `atualizacoes_choques.diff` ANTES de aplicar a migration utf8mb4 da própria versão: na 3.2.0→3.3.0, 12 (beta) e 14 (dev) choques com emoji não gravaram e ficaram em `installation/choques/`. A partir da 3.3.0 a coluna já é `utf8mb4_unicode_ci`. Sugestão: aplicar migrations antes de arquivar choques. (3) A sincronização do Core reescreve `paginas.versao` de página `user_modified=1` (`pagina-raiz-do-sistema` no dev: 19→9) mantendo html/css: compare páginas protegidas por md5 de conteúdo, não por `versao`. (4) Referência PHPUnit LF em `~/c2f-lf-baseline/conn2flow` no `c810390a`: 2944 testes / 0 falhas / 8 skipped em 4:24; Vitest 1410/1410.
### REQ-376 e 377 / BATCH-386 e 387 — Sistema, Onda 5, Core (2026-12-23)

- Decisão de acesso nova entra depois do "sim" das regras atuais e só transforma "sim" em "não"; assim o modo `observacao` não muda resposta.
- Contar recusa em menu e lista infla o inventário: só o uso do módulo conta.
- Biblioteca nova usada na semente da Demo precisa entrar também no filtro de `DemoWasmBundle.php`, além da allowlist.
- Página web recusada responde 302; AJAX e API, 403.
- Transação de entrada termina no INSERT da sessão; apagar a sessão anterior dentro dela causou deadlock no MariaDB.
- Teste recortado que carrega `gestor_acesso()` agora precisa de `administracao-vinculo.php`, inclusive no Site.

### REQ-410 a 414 / BATCH-420 a 424 — Sistema, Onda 3, Core (2026-12-22)

- Trava por conexão em trabalho longo (instalação de pacote) cai com `wait_timeout` de 10 s no MariaDB; estender o prazo da sessão antes.
- Segredo TOTP pertence ao desafio, não à variável de sessão solta: conta, etapa, hora e segredo mudam juntos.
- Chave do `.env` se lê como o runtime lê (`1`, `on`, `yes`, `TRUE`); comparar texto deixa escapar.
- `IF()` não existe no SQLite 3.37.2 do Linux de teste; usar `CASE`.
- Teste de concorrência sincroniza por sinal entre processos, não por `sleep`.
- `banco_update_executar()` agora devolve resultado; quem grava deve conferir a falha.

- 2026-12-16 (release gestor-v3.3.0, par do Site REQ-268/BATCH-256): preparação e publicação sem REQ própria. Aprendizados: (1) `cli/demo-wasm.allowlist` é LF (não CRLF; a nota antiga estava errada). O conferidor deve seguir `DemoWasmBundle::readPublicFile`: CRLF→LF só nas extensões de texto, exceto `*.part-N.json`. Na 3.3.0 só o `config.php` precisou de hash novo, porque cada REQ já renovava os seus. (2) O atualizador grava choques em `atualizacoes_choques.diff` ANTES de aplicar a migration utf8mb4 da própria versão: na 3.2.0→3.3.0, 12 (beta) e 14 (dev) choques com emoji não gravaram e ficaram em `installation/choques/`. A partir da 3.3.0 a coluna já é `utf8mb4_unicode_ci`. Sugestão: aplicar migrations antes de arquivar choques. (3) A sincronização do Core reescreve `paginas.versao` de página `user_modified=1` (`pagina-raiz-do-sistema` no dev: 19→9) mantendo html/css: compare páginas protegidas por md5 de conteúdo, não por `versao`. (4) Referência PHPUnit LF em `~/c2f-lf-baseline/conn2flow` no `c810390a`: 2944 testes / 0 falhas / 8 skipped em 4:24; Vitest 1410/1410.

### REQ-369 / BATCH-379 — mobile iPhone, Logo Ícone/Favicon, dicas em todos os switches e loading do iframe distribuído (2026-12-16)

- **`modelo_var_troca` troca só a 1ª ocorrência (de novo):** pôr um placeholder `#x#` também no `aria-label` deixa o 2º cru (87/89 switches em `usuarios-perfis`; mesma causa nos "Selecionar todos" da REQ-365). Teste de template não pega: só o HTML renderizado no Chromium pegou. Guarda: `Req369SwitchesDicasTest::testPlaceholdersRepetidosEmAriaOuDicaSaoTrocadosComTrocaTudo`.
- **Topbar admin mora no componente `admin-topbar-tailwind`**, não nos layouts. O logo tem `display:block !important` inline: para escondê-lo no mobile, envolva num `span`. `justify-content: safe flex-end` evita que a nav estourada suba sobre o logo (ignorado no iOS < 17.6).
- **Fallback de imagem por `naturalWidth === 0` derruba SVG só com `viewBox`**: use `error`/marcador cru/src vazio.
- **Favicon injetado por regex no `<head>`**: trate `<!--…-->` como alternativa preservada e procure o `</head>` com comentários mascarados.
- **Camada fixa no pai do distribuído**: z abaixo da topbar `sticky z-20` (senão cobre os dropdowns dela); não bloquear depois de ~1,5 s (download/204 não disparam `load`/`pagehide`); encerrar por `click` e não `pointerdown` (rolagem por toque no iPhone gera `pointerdown`); `load` do doc antigo pode chegar depois do clique (só encerrar após `left`/`ready`). Recurso novo via handshake (`navloading`).
- **Orquestração:** dono único por arquivo com um bloco comentado por frente no `controles.css` funcionou com 4 subagentes; derivados só depois das correções da revisão; `distributed-frame.js` editado depois da renovação da allowlist → repetir minify + build-only + renovação (o `asset-versions.json` também muda).

### REQ-368 / BATCH-378 — diagnóstico de latência do distribuído (2026-12-16)

- **No distribuído cada `banco_query()` é um POST HTTPS síncrono Central → cliente (~11–18 ms no Lab)**: N+1 invisível no Central direto vira segundos no canal. Medir contando `POST /_api/modulo-distribuido/<slug>/db` no access log do cliente (`/var/log/nginx/domains/<host>.log`, delta de `wc -l` em torno de uma renderização); `subscriptions` = 99–107 por tela, `products` = 0.
- `banco_campo_existe()`/`banco_campos_nomes()` não têm cache: cada chamada é um `SHOW COLUMNS` (pelo canal, um POST).
- Para medir o iframe: seguir os saltos `frame` → `embed?ticket` → `run/<hash>` um a um com curl; o TTFB do `run` é o do módulo.
- `./c2f auth:cookie` apaga os tokens CLI anteriores do mesmo usuário: com outro agente ativo, use usuário de fixture (`req219-d1` no distribuído, `req336-admin` no Central). Ligar `general_log` global do MariaDB é barrado pelo classificador.

### REQ-363 + REQ-366 / BATCH-373 + 376 — Editbar responsiva, dica flutuante e P0 do Editor HTML (2026-12-16)

- **Pacote orquestrado numa árvore só, com cadeia de branches** (`363 → 364 → 366`): agentes de REQs diferentes trabalham em paralelo com arquivos disjuntos e sem commit; o orquestrador comita as fontes de cada REQ na branch dela e deixa os derivados para um commit de consolidação por rodada. Com `pathspec-from-file`, nunca `git add -A`.
- **Painel preso ao `<body>` fica atrás de `<dialog>` aberto com `showModal()`**, mesmo com z-index alto: ancore no `dialog[open]`. Medir com `getBoundingClientRect` só depois do `show()` (com `display:none` dá 0×0).
- **Dica flutuante**: balão único `fixed` com `popover="manual"` reaberto a cada exibição fica no topo da top layer (passa na frente de menu aberto); `pointer-events:none` obrigatório (senão engole cliques da linha vizinha); some quando `!dono.isConnected`.
- **Aspas duplas cruas em valor de variável** quebram o atributo HTML (`data-c2f-dica="… "Carregar mais" …"`): use aspas tipográficas; `Req366DicasCoreTest` barra isso.
- **Wrapper de edição de widget** (`html-editor.js`) com borda + padding somava 12 px e fazia o host vazar a 375 px: `outline` com `outline-offset` negativo não ocupa layout.
- **Allowlist do Demo**: renovar só as entradas tocadas com script de hash LF (base = commit anterior); se restaurar o carimbo do `schema-metadata.json`, volte também a linha dele na allowlist.

### REQ-365 / BATCH-375 — dicas, busca vazia e modal sob a Editbar (2026-12-16)

- **Editbar real no Chromium sem injeção:** some ao jar do `./c2f auth:cookie` o cookie `_C2FCP_<sufixo do jar>` com qualquer valor (`gestor_usuario_perfil()` só checa existência).
- **`transform` no `:hover` do botão cria contexto de empilhamento** e prende o `::after` da dica sob irmãos posicionados. Solução: `isolation:isolate` na faixa com indicador e dono da dica a z 2 só em hover/foco (nunca 100050).
- **`[data-c2f-dica]{position:relative}`** tira do lugar elementos `absolute/fixed/sticky`: neles só `aria-label`. Dica nunca no `<select>` nativo nem em `.c2fc-select-gatilho` (o `::after` é a seta).
- **`space-y-*` do Tailwind v4 dá margem a filho `fixed inset-0`** e encolhe o backdrop: `margin:0` nos pop-ups.

### REQ-364 / BATCH-374 — avatar do usuário e aba Personalizações (2026-12-16)

- **Contrato em `gestor/bibliotecas/usuario-preferencias.php`** (require no fim de `bibliotecas/gestor.php`): `usuario_preferencia_obter/salvar` (allowlist chave+valor), `gestor_usuario_avatar()`, `gestor_usuario()` com `avatar`/`avatar_url`/`avatar_origem`. Lib nova entra na `cli/demo-wasm.allowlist`.
- **`<img>` do avatar vive no template**, em bloco `<!-- x < -->` preenchido por `gestor_usuario_avatar_html_aplicar()` (o `PerfilUsuarioRecursosTest` barra HTML montado no PHP e a classe Tailwind só compila se estiver na fonte). Fallback do Gravatar sem `onerror` inline (CSP): `alt=""` + JS remove a imagem no `error`.
- happy-dom busca a URL ao setar `iframe.src` (ECONNREFUSED): redefina `src` na instância. `finfo::file` em `.php` de teste no Windows dá "Invalid argument" (antivírus): use `@` e trate `false` como recusado. GD ausente no PHP do Windows: teste de re-encode pulado, roda no `ssh lab`.
- **Revisão:** a galeria aceitava `avatares/<hash alheio>` e o unlink apagava a foto de outro. Três barreiras: galeria recusa `avatares/`, upload usa `u<id>-<hex>`, `usuario_avatar_arquivo_apagavel` confere dono e ausência de outras referências. Endpoints passam por `perfil_usuario_ambiente()` (dublês sob `CONN2FLOW_TESTING`); cache de schema em `$_GESTOR['usuario-preferencias-schema']`. Editbar recebe o avatar do host por `c2f-toolbar:avatar` (postMessage); nomes da galeria seguem `arquivo_nome_sanitizar` (URL sai com `rawurlencode`, vírgula/acento valem).

### REQ-362 / BATCH-372 — fechamento UI 3.0 e consolidação na main (2026-12-16)

- **A Editbar (`dashboard.toolbar.js:166-177`) empurra o `top` de todo `position:fixed`** pela altura dela, exceto `[data-c2f-viewport-positioned]`: camada fixa nova precisa do atributo. O jar do `auth:cookie` não recebe a Editbar (injete `dashboard.toolbar.js` e um `#c2f-site-toolbar`).
- **Iframe distribuído com altura do conteúdo**: rolagem no pai, iframe recebe a parte visível (`html[data-c2f-fit]`, `--c2f-vp-top/-h/-bottom`). Recurso novo do canal entra por handshake (`c2f:distributed:features`), nunca presumido (Central atualiza separado do cliente). Link para outro módulo no mesmo `/_distributed/run/<hash>/` dá 403: o pai abre a rota (`c2f:distributed:module`).
- Classe de tamanho do Lucide fora da folha Tailwind (`size-3`) deixa o SVG em 24 px: meça no Chromium. Animação curta com expo-out parece estática (280 ms termina em ~100 ms).
- **Gesto de grade**: arredondar à célula a cada `pointermove` congela o objeto. Siga o ponteiro em px, mostre a célula numa sombra, assente ao soltar. Medir atraso comparando com `performance.now()` desde o `pointerdown`.
- **MutationObserver em `document.body`**: filtre `Element`, agregue no microtask e deduplique por ancestral num `Set` (`some(contains)` é O(n²) no CodeMirror).
- **Consolidação de branches na `main` com derivados**: resolva só dentro dos blocos, regenere (`assets:minify` + `--build-only`), restaure `*Data.json` só-EOL e `generated_at`; renove a allowlist sobre `git diff --name-only HEAD` ∪ `MERGE_HEAD`; versão conflitante de componente: manter a maior. Confira fontes contra a branch de integração validada.
- `ai:archive-memory --repair-links` reancorou 179 links (188 → 9 históricos). PHPUnit completo no Windows com `OPENSSL_CONF` e sem `gestor/temp/req332-asset-version.php`: 2771 testes, 0 falhas.

### REQ-361 / BATCH-371 — UI 3.0 Onda 2, orquestração com 4 subagentes (2026-12-16)

- **`git checkout --theirs -- <arquivo>` num merge descarta também trechos já mesclados do outro lado.** Em derivados: `git checkout -m -- <arquivo>`, resolver só dentro dos blocos, regenerar com o pipeline.
- **Sombra coordenada pai/iframe**: furo de `clip-path` arredondado para fora deixa fresta de 1 px em DPR 1,1; correto é para dentro nos quatro lados (ceil topo/esquerda, floor direita/base). Medir luminância por linha num screenshot com `deviceScaleFactor` (`createImageBitmap` + `OffscreenCanvas`).
- **"Há modal aberto?"**: `[aria-modal="true"]:not(.hidden)` casa fantasmas fechados no Dashboard real; filtre visibilidade real (ancestrais + `checkVisibility()`), e o teste simule as duas ocultações.
- **Lousa do Dashboard é grade** (`CELL=90`, `ROW=20`); o normalizador PHP (`dashboard_widgets_layout_normalizar`) descarta chaves desconhecidas: campo novo entra no JS e no PHP, gravado só quando diferente do padrão. Validação que mexe na Lousa grava a preferência do admin: capture o layout antes e reaplique (`memory/validation/req-361/v2-restaura2.cjs`).
- `manager:update-all` reimplanta o Lab em ~10–25 s: para ajuste só do lado pai do distribuído, reimplante só o Lab distribuído.

### Release gestor-v3.2.0 — Playwright demo-wasm em timeout (2026-12-15)

- Biblioteca nova exigida por `gestor.php` fora da allowlist = fatal no PHP-WASM, SW responde 503 e o E2E estoura timeout. Guarda: `DemoWasmBundleTest::testApprovedLibrariesOnlyRequireApprovedSiblings`.
- Diagnóstico sem trace na CI: rodar local no Windows (`start /low`, `--trace on`), descompactar `trace.zip`, ler `test.trace` e `0-trace.trace` (stderr do PHP-WASM em eventos `console`).
- Reset da toolbar do Demo usa o diálogo UI 3.0 (`c2fControles.dialogo.confirmar`, role `dialog`, botão "OK"), não `window.confirm`.

### REQ-360 / BATCH-370 — UI 3.0 Motion Layer (2026-12-15)

- **Classe utilitária do `controles.css` fora de camada vence o Tailwind** (`@layer utilities`): `.c2fc-numero-valor` em cards Tailwind apagou cores semânticas. Gancho JS em atributo (`data-c2f-numero`), estilo por utilitário.
- Saída de `<dialog>` com `overlay`/`display allow-discrete` só sob `@supports (overlay: auto)`; painel do select anima só `opacity`+`clip-path` (JS mede `getBoundingClientRect`, REQ-320). Reduced motion com `0.01ms` (não `none`), `animation-iteration-count: 1`, excluir `.c2fc-giro`/`.loading`.
- happy-dom: `sairDepois` remove na hora sem duração computada; saída animada se testa com `vi.spyOn(window,'getComputedStyle')`. Indicador FLIP: limpar classes após **dois** rAF; ResizeObserver no container e no item ativo + `document.fonts.ready`; módulo que reescreve `className` das abas (admin-comunicacao.js:432) tira `c2fc-aba`.
- **Labs rodando branch não integrada**: publicar a REQ-360 (base `main`) retiraria a REQ-358 dos Labs; solução: branch local `integ/req-358-360-lab` (só derivados conflitam: `assets:minify` + renovar hashes).
- Renovar allowlist só de arquivos alterados: `tr -d '\r'` corrompe hash de binários e o allowlist é LF (a nota antiga que dizia CRLF estava errada; ver 2026-12-16). `manager:update-all --build-only` gera derivados sem tocar Lab (`AdminCronReq032Test` depende). `gestor/temp/req332-asset-version.php` (ignorado) quebra o `SecurityStaticGuardTest`: resíduo ambiental, não apagar sem o humano.

### REQ-359 / BATCH-369 — worker Tailwind persistente, pool e fila da máquina (2026-12-15)

- **O custo estava nos inputs completos** (layout, bundle, página com layout por perfil): detecção automática do projeto inteiro. No Site, 448 varreduras de ~6 s (97%). O worker guarda a varredura da raiz por thread: 317,8 s → 51,6 s (`--jobs=4`); cache quente 2,6 s.
- **O Oxide lê `*.tmp-*`/`*.new-*`** (só `.css` é ignorado): temporários em `.tailwind-build/outputs/`, sidecars publicados só depois do lote.
- **`jobs=4` venceu `jobs=10`** (51,6 s × 58,0 s). Fila da máquina: `flock` em `<temp>/c2f-tailwind-build.lock`, `TAILWIND_QUEUE=0` desliga.
- Fixture de Tailwind real precisa de `node_modules` acima e fora de pasta ignorada (`tmp/`, `.tailwind-build/`): use `tests/Fixtures/`. Cache frio na worktree do Site não é bug (chave relativa; Core diferente invalida legitimamente).

### REQ-358 / BATCH-368 — URL limpa do distribuído, giro único, utf8mb4 (2026-12-15)

- **Emoji no MariaDB**: conexão `utf8` (3 bytes) recusa emoji mesmo em coluna `utf8mb4`; conserto é `mysqli_set_charset('utf8mb4')` em `banco.php` (recuo para `utf8`).
- **Contar giro no Chromium**: todo `.c2fc-giro` visível (subindo pelos pais: display, visibility, opacity, hidden), não só `.c2fc-carregando.c2fc-pagina`; amostrar a cada 15–25 ms.
- **503 em `/_distributed/run/` no Lab** sob navegação rápida ("Sem resposta da instalação distribuída") é ambiente: repetir com o Lab ocioso.

### REQ-357 / BATCH-367 — modais em `<dialog>` e allowlist do Demo (2026-12-15)

- `DemoWasmBundleTest` no clone LF do `ssh lab`: 8 de 9 rodam; rode `--filter DemoWasmBundle` após renovar.
- **Canal distribuído no Chromium**: `/checkouts/adicionar/` no host distribuído vira `/distribuido/checkouts/adicionar/` e a tela real roda no frame `https://conn2flow.local/_distributed/run/<hash>/<rota>`; medir dentro dele.
- **Variantes `-tailwind`** (`HtmlEditorTailwindReq219Test`): toda classe-gancho da original continua na variante (ex.: `dimmer` sem `ui`).

### REQ-356 / BATCH-366 — escopos de PAT, catálogo de modelos e MCP (2026-12-14)

- **Refresh token por rotação entre entradas de worktree**: entradas do `environment.json` com o mesmo refresh token disputam a rotação (401); emitir par próprio por entrada.
- **PHP troca o status para 401 ao receber `WWW-Authenticate`**: chamar `http_response_code(<código>)` depois do `header()` (vale para 403/405).
- `DemoSqliteSeedTest` desfaz o fim da lista de migrations: migration nova no fim exige ajustar teste/seed do demo e renovar a allowlist.
- Clipboard API bloqueada em iframe: fallback `document.execCommand('copy')` via `textarea` temporário.
- **Escopo de PAT**: guarda no roteador (`api_rota_cobrar_escopo`); token legado sem `escopos_versao` vale `read+write+deploy`; token na URL → 400. MCP: `Origin` estranho 403, corpo > 1 MB 413, auditoria `mcp-audit` sem argumentos nem token. SSRF no `openai-compativel`: resolver o host e fixar o IP; bloquear loopback, link-local, metadados e NAT64; sem proxy.

### REQ-355 / BATCH-365 partição 4A — BL-066, BL-081 e leitura sem bloqueio (2026-12-14)

- **Etapa de banco no CLI**: `executarAtualizacaoBanco()` chama `atualizacoes_banco_subprocesso()` (proc_open com ARRAY, sem shell; senha fora da linha; filho carrega `config.php` por `--env-dir` + `SERVER_NAME`). Painel (FPM) segue inline. Standalone do script de banco aplica `--data-dir` depois do `parseArgs`.
- **`proc_get_status` consome o `exitcode`**: depois dele `proc_close` devolve -1; guardar o código da primeira leitura (`ProcessStreams::run` / `atualizacoes_subprocesso_executar`).
- **Pipes do `proc_open` no Windows não aceitam modo não bloqueante** e `stream_select` devolve tudo pronto: no Windows, stderr em arquivo temporário (`2 => ['file', $tmp, 'w']`) e stdout bloqueante com `fgets`; no Linux, pipes não bloqueantes alternados. Testar também com o PHP do Windows (o do `./c2f`).
- **`config.php` sem `.env` imprime o 503 e sai com código 0**: subprocesso precisa de sentinela em `register_shutdown_function`.
- **`--dry-run` do script de banco NÃO é seco**: roda migrações (sem `--skip-migrate`), grava `manager_updates`, limpa sessões (sem `--defer-session-reset`).
- TLS do Lab: `--cacert ~/.conn2flow-lab-ca.crt --ssl-no-revoke` (Schannel); `-k` desnecessário. `curl_close()` é deprecated no PHP 8.5.

### REQ-352 / Bloco 3 extra — "select duplo" com select dentro de label (2026-12-14)

- **Causa**: `<label>` repassa o clique ao `<select>` nativo escondido; `pointer-events:none` não impede. `controles.js` ganhou `blindarRotulos()` (click em captura no `document`: se `label.control` é nativo de casca viva, `preventDefault` e foco no gatilho); gatilho usa `aria-labelledby` dos `nativo.labels`.
- Vitest usa happy-dom (sem jsdom). Guarda estática em `controles-select-rotulo.test.js`; comentário com tag literal de label dispara a guarda. Varredura de disco no OneDrive passa de 5 s: teste novo nasce com timeout de 30 s (`req352-ui3-guarda` tem timeout pré-existente). `controles.min.js` precisa de novo hash na allowlist após `assets:minify`.

### REQ-354 / BATCH-364 — fechamento do Bloco 1 Core e vazamento da suíte (2026-12-14)

- Incluir `atualizacoes-sistema.php` fixa `$BASE_PATH` global (`require_once`): testes devem usar `RunTestsInSeparateProcesses` ou reatribuir. `AtualizacoesManifestoIntegracaoTest::testAtualizacaoDoCorePreservaASobreposicaoDoProjeto` vazava `controladores/x.php`, `bibliotecas/y.php`, `installation/` no `gestor/` real; corrigido com `$BASE_PATH = self::$base` (tmp com teardown).
- `admin-comunicacao` aceita `CONN2FLOW_DISABLE_MODULE_START` para inclusão em teste sem `*_start()`.
- **Suíte LF de referência** em `~/c2f-lf-baseline/conn2flow` no ssh lab: `git fetch` e checkout do commit (base `342f9a70` = 2507/0; `907d1951` = 2547, 0 falhas, 6 skipped).
- **Iframe distribuído no Chromium**: Playwright headless + `./c2f auth:cookie` (o chrome-devtools MCP não injeta o cookie HttpOnly particionado). BL-067 só falhou no navegador: reentrada exige marcador de expiração + ack do pai.
- BL-069: `figure` do `galleries-carousel` ganhou `relative overflow-hidden`; template `galleries.json` 1.11 → 1.12 (pt-br e en). Poda: BATCH-INDEX e esta memória arquivadas em `archive/`.

### REQ-352 / BATCH-362 e REQ-353 / BATCH-363 — UI 3.0 e hardening do Core (2026-12-13)

- Worktree `conn2flow-req352` (junctions de `vendor`/`node_modules`). `ProjectUpdateDistTest`: fixture `tests/Fixtures/project-update-dist-router.php` acompanha o contrato de `usuario.php` (token de administrador, C-AUTH-003); tokens comum/distribuído → 403.
- Ícone novo no motor (`bot`, `log-out`, `user-round`) entra no mapa de `interface_botao_tailwind_icone()`, senão `IconesLucideReq240Test` falha.
- Ação AJAX que grava passa a exigir POST (405 com `Allow: POST`): ao tocar módulo, conferir chamadas por GET. Interruptores do `.env`: `PLUGINS_CA_BUNDLE`, `PLUGINS_TLS_INSECURE`, `AUTH_2FA_MAX_ATTEMPTS`.
- Repita a suíte completa após cada correção antes de relatar.

### REQ-350 / BATCH-360 — release 3.1.9 (2026-12-12)

- **Allowlist do Demo pode chegar quebrado na `main`** (REQ-349 mudou `asset-versions.json` e `VariaveisData.json` sem renovar): antes da tag, conferir todas as entradas contra `git show HEAD:gestor/<p> | sha256sum` (exceto `config.php`). Logs `*.log` em `memory/raw/active/` são ignorados; `git add` os pula com aviso e código de erro.

### REQ-349 / BATCH-359 — forms sequenciado e cadastro OAuth (2026-12-11)

- Alterar `formulario.js`, `formulario.php`, `oauth.php`, `forms.json` ou `forms.widget.php` exige `./c2f assets:minify` (JS) e novo SHA-256 na allowlist; senão `MinifyDerivadosReq286` e `DemoWasmBundleTest` falham (cada bump de versão do JSON muda o hash). Fixture PHP isolada do widget `forms` precisa de dublê de `gestor_asset_version()`. Suíte completa no Windows tem 25 falhas pré-existentes na `main`: comparar listas.

### REQ-348 / BATCH-358 — record_lang (2026-12-10)

- **Idioma do painel × do registro**: UI em `$_GESTOR['linguagem-codigo']`; dado em editar/clonar usa `gestor_idioma_registro()`; redirect pós-salvar precisa de `gestor_idioma_registro_url()`.
- Fixtures que avaliam módulos com stubs (`Req196ComponentRender.php`, `UsuariosPerfisHooksReq316Test.php`) quebram com helper novo: acrescentar o stub. `git add -N` nos testes novos para entrarem no `git diff HEAD` do patch de validação LF.

### REQ-347 / BATCH-357 — porte do filtro de idiomas (2026-12-10)

- **Porte de commit antigo**: `git diff --binary <base> <commit> -- <fontes>` + `git apply -3`, sem derivados (`*.min.js`, `*.precompiled.css`, `db/data/`, manifests), regenerando com `assets:minify` + `resources:sync`. `schema-metadata.json` está na allowlist e o `manager:update-all` regrava seu `generated_at`: comparar `git diff --binary HEAD` com o patch testado e restaurar o carimbo.

### REQ-344 / BATCH-353 — BL-063, BL-072 e consolidação da REQ-343 (2026-12-09)

- **Confira a tag antes de aceitar o número da release** (`git ls-remote --tags origin`).
- **`ff-only` com derivados sujos do Lab**: salvar `git diff` no scratchpad, restaurar só os carimbos (`asset_version`, `generated_at`, manifest), então avançar; o laço da allowlist roda com derivados restaurados.
- **401 de 0 bytes no iframe distribuído** = `modulo_distribuido_sem_contexto()` sem `_gestor_md_app` (o `distributed-context-<id>` saiu da sessão); access log do nginx (código + bytes) separa de `AUTH_EXPIRED` (JSON). Cookie de sessão do canal agora desliza.
- `project_transport_remote_exec` exporta `SERVER_NAME` dentro do `sh -c`; `printf %q` escapa espaço como `\ `.

### REQ-343 / BATCH-352 — troca de cartão do Mercado Pago (2026-12-09)

- A Preapproval não traz os últimos 4 dígitos: vêm do `GET /v1/payments/{id}` do último pagamento, só se `card.id` = `card_id` da assinatura. Token do Brick nunca entra no log.
- CLI por SSH sem `SERVER_NAME` carrega o `.env` da primeira pasta de `autenticacoes/` (pastas `*.invalid` das REQs 330–333 quebram o `snapphoton.local`, BL-063): `SERVER_NAME=<domínio>` antes do PHP.

### Release 3.1.4 e staging da REQ-340 (2026-12-08)

- Release na `3.1` por `cherry-pick -x` sem `demo-wasm.allowlist` (exclusivo do Demo); commit e tag nascem na `3.1`.
- No beta, `update:core` pela API dá 500 "proc_open indisponível": `atualizacoes-sistema.php --domain=<host> --tag=<tag> --backup` como o usuário da conta; hooks caem por `wait_timeout` de 10 s (refazer com `atualizacoes_hooks_sincronizar()` após `SET SESSION wait_timeout`). Host Manager do beta não aplica overlay: `host_manager_overlay_package` no Central, runner `aplicar` como usuário do cliente e `project:deploy` logo depois.
- Refresh token expirado (401): emitir par novo com `oauth2_gerar_token_client_credentials` no destino e gravar no `environment.json` sem imprimir. `c2f` no PowerShell pode cair no bash do WSL: rodar pelo Git Bash; PHP do Windows precisa de `-d curl.cainfo=<ca-bundle do mingw64>`.

- 2026-12-24 (REQ-428/429, BATCH-438/439): (1) O `path` do projeto v3.1 no `environment.json` pode apontar para a árvore de outra frente; conferir a origem resolvida antes do deploy. (2) Choques pendentes ficam em `installation/choques/*.pendente.json`; a tabela `atualizacoes_choques` vazia não prova nada. (3) `public_html/dist` é do root no Lab: fonte instalada vive em `contents/` e depende desse fallback no controlador de estáticos. (4) QR code precisa de `data-c2f-area-tema="nao"` para não ser recolorido no Escuro. (5) Contraste elevado não deve redefinir papéis pareados com um fundo (selo ficou ilegível). Memória acima de 200 linhas: alerta preventivo, sem poda.
- 2026-12-24 (REQ-437, integração Sistema + Temas): (1) O merge limpo do Git não prova a união: chave de sessão, dado gerado com metadado de uma frente e HTML da outra, e sentinela de cor só apareceram em teste. (2) Conferir sempre dado x recurso depois de regenerar. (3) `asset_version` usa bytes crus: gerar e publicar de checkout LF. (4) Nunca testar trava de deploy com o `environment.json` real; usar raiz falsa. (5) Opção de confirmação só vale sem valor: `hasOption` aceita `=false`.

### REQ-430 e REQ-436 / BATCH-440 e 446 — Onda 9 de Temas (24/12/2026, antes do deploy)

- Configuração em uma linha só de `variaveis`, gravada por vários processos: provar com processos reais em MySQL e MariaDB. Sem perda não quer dizer sem recusa (90 e 3 erros na carga contínua).
- Recurso de idioma desligado não tem rota: o sitemap precisa filtrar por `$_GESTOR['languages']`, e ainda não se refaz ao trocar os idiomas (BL-162).
- `menus` não preserva edição online (BL-158): conferir `user_modified` antes de publicar.
- CSS de layout e de página recompilados juntos podem sair idênticos, e a deduplicação descartar o da página: a prova visual sem tema tem de cobrir páginas com formulário, comparando com o antes, no computador.
- **Regressão no Lab (P1):** quando o CSS do layout passou a ser igual ao da página, a deduplicação por md5 descartou a folha da página e as grades viraram uma coluna. Suítes verdes não pegaram: depois de mexer em layout ou CSS compartilhado, medir a página publicada no computador (colunas, não só status e console).

## Histórico arquivado

| Período | Conteúdo | Arquivo |
| --- | --- | --- |
| 2026-12-01 a 2026-12-07 | REQ-314, 315, 322, 323, 325, 326, 336, 337, 338, 340, Site REQ-184, checklist vivo (podados em 2026-12-16) | [síntese](raw/archive/compacted/04-memory-engineering-execution-2026-12-16.md) · [original](raw/archive/original/04-memory-engineering-execution-2026-12-16.md) |
| 2026-10-04 a 2026-12-01 | REQ-223/224, 260–275, 277, integração da 3.1, REQ-130/131 do site (poda de 2026-12-02) | [síntese](raw/archive/compacted/04-memory-engineering-execution-2026-12-02.md) · [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-04-15.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-04-15.md) |
| 2026-10-19 a 2026-11-26 | REQ-283 a 309 (BATCH-292 a 318) | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-19-a-11-26.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-19-a-11-26.md) |
| 2026-10-05 a 2026-10-07 | BATCH-249 a 266 | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md) |
| 2026-10-02 a 2026-10-04 | BATCH-216 a 229 (regras Tailwind na skill `c2f-tailwind-module-migration`) | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md) |
| 2026-09-25 a 2026-10-01 | BATCH-181 a 214 | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md) |
| 2026-09-02 a 2026-09-03 | BATCH-155 a 167 | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md) |
| 2026-09-15 a 2026-09-25 e anteriores | BATCH-144/146/147/168/174/175/178/180: relatórios em `sdd/implementation/` (ou `archive/`) e versão `97a6bc9e` deste arquivo | — |
- 2026-12-16 (REQ-364/REQ-263): `$_GESTOR['url-full']` não tem protocolo (`//host/`) e o roteador acrescenta o idioma (`en/`); para URL de arquivo/conteúdo use `url-full-http-sem-lang`. Deploy de Site a partir de worktree: entradas temporárias no `environment.json` do Core + `project:deploy`, rodar `project:sync-resources` no distribuído e `build.py` antes (o zip do overlay é ignorado pelo git) e commitar os derivados que o pipeline regenera.
- 2026-12-16 (REQ-370/BATCH-380, par do Site REQ-266): canal distribuído sem N+1 (cache de colunas, memo, `banco_distribuido_lote`, `X-C2F-Dist-Db-Stats`); view 107 → 14 POSTs `/db`, 0,73 → 0,21 s. Aprendizados: (1) `banco_campos_nomes` reaproveita `$chave` no `foreach($row as $chave => …)`; variável de cache com outro nome. (2) Allowlist do demo-wasm usa hash do conteúdo LF: `tr -d '\r' < f | sha256sum` (o CRLF da árvore com `autocrlf` dá `DEMO_WASM_UNAPPROVED_CONTENT`). (3) O access log do nginx do Lab só abre como root: `MSYS_NO_PATHCONV=1 wsl -d Conn2Flow-Lab -u root -- tail …` (`ssh lab` recebe permissão negada). (4) O Central do Lab roda sem `APP_ENV` (= produção): para ver o cabeçalho de stats, use `DISTRIBUIDO_DB_STATS=true` no `.env` dele, em vez de mudar `APP_ENV` (afeta e-mail). (5) `exit` no fluxo pula `finally`: header e alerta de fim de requisição vão em `header_register_callback`/`register_shutdown_function`. (6) Deploy de Site por worktree regenera centenas de derivados alheios (CSS pré-compilado, `PaginasData*`); guarde o patch e restaure antes do commit, sem arrastar para a branch do lote. (7) Diferença no HTML entre medições pode ser dado do Lab que mudou: compare as duas versões do código sobre o mesmo banco real (script só leitura em `/tmp`, removido depois) antes de chamar de regressão. Memória em 205 linhas: alerta preventivo, sem poda.
- 2026-12-21 (REQ-373/BATCH-383): (1) Classe Tailwind trocada em layout ou topbar some do CSS compilado e quebra quem a usava de carona (fragmentos com `#class#`, JS, widgets): compile e compare o conjunto de classes com a `main`. (2) Com `tailwind-page-bundle`, o CSS compilado do layout é descartado e vale só o do projeto: utility nova no layout precisa de regra em `controles.css` (subcamada `c2f-ponte`). (3) `gestor_html_higienizar()` apaga `/* */` de `<style>` por regex, sem reconhecer strings. (4) `manager:update-all` a partir do Temp falha com código 23 (o Git Bash converte o caminho em `/tmp`); publique de pasta fora do Temp. (5) Comparação com a `main` precisa incluir hover, foco e telas de projeto: em repouso, só no Core, deu 0 e escondeu duas regressões. (6) Dividir o PHPUnit em processos cria erros falsos em testes que dependem de arquivo carregado por outros; confirme num processo só antes de atribuir falha à `main`. (7) Duas branches que criam a mesma função em pontos diferentes do arquivo se fundem sem conflito, e com `function_exists` a segunda some calada: simule o merge. (8) Em SQLite, `ON DUPLICATE KEY UPDATE` não é traduzido e nenhuma preferência é gravada.
- 2026-12-21 (REQ-389/BATCH-399): (1) Rota com `opcao=status` ou `excluir` age por GET com token: roteiro que segue links altera registro; abra só por lista fixa. (2) Atributo novo (`data-c2f-area-tema`) muda a assinatura do elemento e o índice `:N` dos irmãos na comparação visual; normalize ou haverá falso positivo. (3) Token que só existe com tema ativo (`--c2fc-pg-t-*`) preserva projeto que redefine os tokens públicos; token público muda o Original. (4) A sentinela de cor precisa contar a reserva do `var()`, senão qualquer cor passa. (5) Clone limpo do commit pega a allowlist do Demo; regenere antes. (6) `node_modules` do Windows no Linux gera erro falso; reinstale no destino.
- 2026-12-21 (REQ-392 a REQ-395/BATCH-402 a 405): (1) `manager:update-all` precisa de `--target=conn2flow-v31-local`: o `environment.json` aponta para `conn2flow.local`, e sem a opção o destino é outro. (2) Coleta de telas precisa comparar a URL final com a pedida: 20 das 303 coletas da onda 2 mediram outra tela por redirecionamento, e seis rotas foram aprovadas assim. (3) `auth:cookie` troca o token de linha de comando da conta: não rode com outra coleta em andamento na mesma conta. (4) Allowlist do Demo: renove só as entradas dos arquivos alterados e restaure `AlvosIaData.json` e `schema-metadata.json`, que o pipeline regrava sem relação com o lote.
- 2026-12-17 (REQ-367/BATCH-377 e REQ-371/BATCH-381): (1) Choques de atualização com emoji: a causa real é a conexão `utf8` (3 bytes) aberta pelo `banco.php` ANTIGO, antes de trocar os arquivos, e não a ordem da migration; **a nota da 3.3.0 que culpa a migration está errada** (confirmado nos logs de 24/11, 25/11 e 03/12). O reparo mora em `instalacao_choques_preparar_banco()`, no pacote novo. (2) `cURL` precisa de `CURLOPT_TIMEOUT` pela guarda, além de `CURLOPT_TIMEOUT_MS`. (3) Medir desempenho da Lousa com a Editbar na página: o observador dela em `dashboard.toolbar.js` era a causa dominante (10,9 → 165 FPS na bancada); sem Editbar não há ganho. `#c2f-site-toolbar` não apareceu nos Labs com a preferência ligada (motivo não identificado). (4) Conferir a detecção de idioma com `LANGUAGE_AUTO_DETECT=true` no `.env` do Lab (restaurar depois): com ela desligada o defeito da carga dupla não aparece. (5) Registros de teste do Forms ficam inativos, nada se apaga (DEC-136).
- 2026-12-17 (REQ-372/BATCH-382): (1) A flag `$_GESTOR['site-toolbar-desabilitada'] = true` (só `true` literal, lida antes do cache `dashboard-toolbar-ativo`) suprime a Editbar apenas em embed não editável; `?inpage=1` sozinho não desliga a barra, e o filtro de permissão na carga inicial foi descartado (REQ-089). (2) No Chrome 159 emulado com DPR > 1, a área interna de iframe em processo separado é dividida pelo DPR (359x388 vira 120x129); meça no Chromium 148/WebKit do Playwright ou em aparelho real.
- 2026-12-23 (REQ-379 a 383, Onda 4): (1) Guarda de reautenticação fica no endpoint e conta a tentativa antes de conferir a senha. (2) Invalidar variável de sessão apaga uma linha só: apagar por nome. (3) `banco_identificador()` apaga linhas `D`; usar `sem_status` onde há prévia. (4) `banco_select` devolve null também em falha: não tratar como "não existe" em webhook. (5) Teste HTTP interrompido deixa `.env`, chaves, `robots.txt` e `sitemap.xml` na árvore real: conferir `git status`. (6) `env:set` grava pela trava do painel e recusa quem não é dono do `.env` nem root.
- 2026-12-23 (REQ-433/434, Onda 7): (1) Módulo `S` torna sensível TODA operação cadastrada nele, e `contas-site.php` recusa o plano que a tiver. (2) Fixture de permissão precisa carregar as operações, não só os módulos. (3) `markTestSkipped` dentro de `try` com `catch (RuntimeException)` vira falha. (4) No Linux, arquivo só leitura pode ser substituído.
- 2026-12-24 (REQ-384/435, Onda 8): (1) `vendor` é versionado e ignorado pelo git: pacote novo exige `git add -f` do diretório inteiro. (2) Envio só do Core ao dev1: guardar o `db/data` do Site antes e repor depois. (3) Teste WebAuthn só em Chromium invisível com autenticador virtual; outro caminho abre a janela real do Windows. (4) Core sem `INSTALACAO_ID` deixa as chaves indisponíveis mesmo com a flag.
- 2026-12-26 (REQ-442/BATCH-452): (1) Antes de promover BL antigo, procure o número no `git log`: BL-020/021/022 já tinham correção em `013c8a150` e o índice estava defasado. (2) `cli/demo-wasm.allowlist` carrega o hash de bibliotecas, assets e `schema-metadata.json`: commit por bloco quebra o `DemoWasmBundleTest`; `assets:minify` vem antes de `resources:sync`. (3) `GET_LOCK` pertence à conexão: tarefa que reabre a conexão solta a trava; a trava do cron agora usa conexão própria. (4) `SET SESSION wait_timeout = GREATEST(...)` falha no MySQL 8 (erro 1232): use `CAST(... AS SIGNED)`. (5) Teste que mexe em variável GLOBAL do servidor de banco só com `CONN2FLOW_DB_SERVIDOR_DESCARTAVEL=1`, em instância privada.
- 2026-12-26 (REQ-442/BATCH-452, deploy): não use `resources:sync --skip-css` quando um PHP de módulo mudar: ele entra na impressão digital do Tailwind e o manifesto fica defasado (o ensaio do deploy para).

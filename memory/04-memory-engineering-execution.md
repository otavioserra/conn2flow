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

- 2026-12-27 (REQ-444/BATCH-454, auditoria): (1) ponte de auditoria inclui a biblioteca de forma tolerante, porque `gestor_incluir_biblioteca()` faz `require_once` sem conferir o arquivo. (2) Testes do Site montam a pasta com lista fixa de bibliotecas do Core: biblioteca nova carregada por outra quebra o Site; rode a regressão do Site contra o Core alterado antes do commit. (3) Módulo novo tratado como sensível comum tira autoridade de administrador de perfil personalizado: separe comparar de conceder. (4) Ponto de gravação alcançável por anônimo antes do CSRF enche tabela sem expurgo. (5) A identidade `bigint` do Phinx quebra no SQLite. (6) A allowlist do Demo WASM usa hash dos bytes LF e precisa ser renovada a cada correção. (7) `regressao.py` trava com `--vagas 1` ao repetir arquivo com falha. (8) O `/dashboard/` apaga as páginas `instalacao-sucesso` a cada acesso (BL-194): entrar com conta de teste num Lab também apaga.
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

> Mais novas primeiro. Histórico podado em `memory/raw/archive/original/04-memory-engineering-execution-2026-12-16.md` (íntegra) e `memory/raw/archive/compacted/04-memory-engineering-execution-2026-12-16.md` (síntese, 1 linha por tarefa removida); poda anterior em `*-2026-12-02.md` nas mesmas pastas.

### REQ-376 e 377 / BATCH-386 e 387 — Sistema, Onda 5, Core (2026-12-23)

- Decisão de acesso nova entra depois do "sim" das regras atuais e só transforma "sim" em "não"; assim o modo `observacao` não muda resposta.
- Contar recusa em menu e lista infla o inventário: só o uso do módulo conta.
- Biblioteca nova usada na semente da Demo precisa entrar também no filtro de `DemoWasmBundle.php`, além da allowlist.
- Página web recusada responde 302; AJAX e API, 403.
- Transação de entrada termina no INSERT da sessão; apagar a sessão anterior dentro dela causou deadlock no MariaDB.
- Teste recortado que carrega `gestor_acesso()` agora precisa de `administracao-vinculo.php`, inclusive no Site.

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
| 2026-12-08 a 2026-12-22 | REQ-343 a 400 e 410 a 414, releases 3.1.4 e 3.2.0 (podados em 2026-12-27, REQ-444) | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-12-08-a-12-22.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-12-08-a-12-22.md) |
| 2026-12-01 a 2026-12-07 | REQ-314, 315, 322, 323, 325, 326, 336, 337, 338, 340, Site REQ-184, checklist vivo (podados em 2026-12-16) | [síntese](raw/archive/compacted/04-memory-engineering-execution-2026-12-16.md) · [original](raw/archive/original/04-memory-engineering-execution-2026-12-16.md) |
| 2026-10-04 a 2026-12-01 | REQ-223/224, 260–275, 277, integração da 3.1, REQ-130/131 do site (poda de 2026-12-02) | [síntese](raw/archive/compacted/04-memory-engineering-execution-2026-12-02.md) · [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-04-15.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-04-15.md) |
| 2026-10-19 a 2026-11-26 | REQ-283 a 309 (BATCH-292 a 318) | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-19-a-11-26.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-19-a-11-26.md) |
| 2026-10-05 a 2026-10-07 | BATCH-249 a 266 | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-05-07.md) |
| 2026-10-02 a 2026-10-04 | BATCH-216 a 229 (regras Tailwind na skill `c2f-tailwind-module-migration`) | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-10-02-04.md) |
| 2026-09-25 a 2026-10-01 | BATCH-181 a 214 | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-25-10-01.md) |
| 2026-09-02 a 2026-09-03 | BATCH-155 a 167 | [archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md](archive/MEMORIA-ENGENHARIA-EXECUCAO-2026-09-02-03.md) |
| 2026-09-15 a 2026-09-25 e anteriores | BATCH-144/146/147/168/174/175/178/180: relatórios em `sdd/implementation/` (ou `archive/`) e versão `97a6bc9e` deste arquivo | — |
- 2026-12-23 (REQ-379 a 383, Onda 4): (1) Guarda de reautenticação fica no endpoint e conta a tentativa antes de conferir a senha. (2) Invalidar variável de sessão apaga uma linha só: apagar por nome. (3) `banco_identificador()` apaga linhas `D`; usar `sem_status` onde há prévia. (4) `banco_select` devolve null também em falha: não tratar como "não existe" em webhook. (5) Teste HTTP interrompido deixa `.env`, chaves, `robots.txt` e `sitemap.xml` na árvore real: conferir `git status`. (6) `env:set` grava pela trava do painel e recusa quem não é dono do `.env` nem root.
- 2026-12-23 (REQ-433/434, Onda 7): (1) Módulo `S` torna sensível TODA operação cadastrada nele, e `contas-site.php` recusa o plano que a tiver. (2) Fixture de permissão precisa carregar as operações, não só os módulos. (3) `markTestSkipped` dentro de `try` com `catch (RuntimeException)` vira falha. (4) No Linux, arquivo só leitura pode ser substituído.
- 2026-12-24 (REQ-384/435, Onda 8): (1) `vendor` é versionado e ignorado pelo git: pacote novo exige `git add -f` do diretório inteiro. (2) Envio só do Core ao dev1: guardar o `db/data` do Site antes e repor depois. (3) Teste WebAuthn só em Chromium invisível com autenticador virtual; outro caminho abre a janela real do Windows. (4) Core sem `INSTALACAO_ID` deixa as chaves indisponíveis mesmo com a flag.
- 2026-12-26 (REQ-442/BATCH-452): (1) Antes de promover BL antigo, procure o número no `git log`: BL-020/021/022 já tinham correção em `013c8a150` e o índice estava defasado. (2) `cli/demo-wasm.allowlist` carrega o hash de bibliotecas, assets e `schema-metadata.json`: commit por bloco quebra o `DemoWasmBundleTest`; `assets:minify` vem antes de `resources:sync`. (3) `GET_LOCK` pertence à conexão: tarefa que reabre a conexão solta a trava; a trava do cron agora usa conexão própria. (4) `SET SESSION wait_timeout = GREATEST(...)` falha no MySQL 8 (erro 1232): use `CAST(... AS SIGNED)`. (5) Teste que mexe em variável GLOBAL do servidor de banco só com `CONN2FLOW_DB_SERVIDOR_DESCARTAVEL=1`, em instância privada.
- 2026-12-26 (REQ-442/BATCH-452, deploy): não use `resources:sync --skip-css` quando um PHP de módulo mudar: ele entra na impressão digital do Tailwind e o manifesto fica defasado (o ensaio do deploy para).
- 2026-12-27 (REQ-445/BATCH-455, aparência e acessibilidade): (1) A regressão completa pegou 3 falhas que os testes de cada bloco não viram; rodar sempre antes do deploy. (2) `core.fsmonitor` omitiu arquivos no `git status`: usar `git -c core.fsmonitor=false`. (3) Movimento reduzido exige `transition-property: none`; só encurtar a duração deixa a cor do tema anterior por alguns quadros. (4) Revisar mudança do Core com o Site junto (classe nova, testes dos módulos externos).

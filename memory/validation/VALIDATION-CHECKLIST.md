# Validation Checklist

## BATCH-405 — REQ-395

- [x] Moldura segue o tema só dentro de `data-c2f-area-tema`; `"nao"` protege no próprio leitor e no ancestral.
- [x] Recurso desligado, Original, site público e fora de área: os 25 casos passam iguais contra o `pdf-viewer.js` da base.
- [x] Quadros de canvas e SHA-256 do download iguais em todos os temas.
- [x] E2E com o `.min`: 35 aprovados; 13 mutações reprovadas pelo Vitest.
- [x] Revisão independente: 3 ressalvas baixas corrigidas.
- [ ] PDF.js 3.11.174 (versão do produto) com o tema; os testes usam um dublê.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-405.md)

## BATCH-404 — REQ-394

- [x] Aviso de manutenção no Clássico e em tema de projeto; título 10,98:1, texto 5,52:1 e botão 6,07:1 no Clássico.
- [x] Original, recurso desligado e página pública iguais; mesmas requisições, nenhuma consulta nova.
- [x] E2E com o `.min`: 20 aprovados e 1 pulado de propósito; 6 mutações reprovadas.
- [x] Achados da revisão independente tratados (véu, iframe do painel e foco registrados).
- [ ] Foco e retorno: **não atendido**. O foco não entra no aviso nem volta à origem, e falta nome acessível; já era assim na base.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-404.md)

## BATCH-403 — REQ-393

- [x] Tema só nos contêineres do editor; HTML e CSS salvos iguais byte a byte em qualquer tema.
- [x] Original, recurso desligado e projeto com tokens próprios: 0 diferença em 216 comparações.
- [x] Clássico e tema externo: texto a partir de 4,5:1 e controles a partir de 3:1, em 1440, 393 e 200%.
- [x] E2E com o `.min`: 26 aprovados, em página Fomantic e Tailwind.
- [x] Revisão independente: 4 achados corrigidos; 17 mutações reprovadas (11 no Vitest, 6 no Playwright).
- [x] Editor no Lab, sem salvar, em Tailwind e Fomantic: 96 comparações, 0 diferença.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-403.md)

## BATCH-402 — REQ-392

- [x] Matriz única: 113 rotas, 4 fora de escopo, 109 em escopo; 104 com execução no Lab, 1 só por tela montada.
- [x] Correção da REQ-389: 20 de 303 coletas mediram outra tela; das seis rotas aprovadas assim, 3 refeitas e 3 de volta a pendente.
- [x] 13 rotas, 52 coletas: 0 diferença no Original e desligado, 0 falha de contraste no Clássico.
- [x] Estados: 778 de 812 alcançados e 6 excluídos com prova no código.
- [ ] Quatro rotas pendentes: `/admin-plugins/editar/`, `/dashboard-pages/clonar/`, `/dashboard-pages/editar/` e `/equipe/`.
- [ ] 28 estados pendentes.
- [x] Coleta consolidada: 450 coletas de rotas (inclui en 393 e zoom de 200%), amostra de 214 estados, editor e aviso (18 casos), sem regressão.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-402.md)

## BATCH-399 — REQ-389

- [x] Original e flag desligada: 0 diferença no Lab (202 coletas pt-br, 99 rotas en) e em 792 combinações locais, inclusive com tokens públicos redefinidos.
- [x] Clássico no Lab: ilhas 527 → 0 e contraste novo 0; os 48 contrastes baixos restantes vêm do Original.
- [x] Sentinela e `req389-area-tema.test.js` reprovam reserva livre, token público e guarda ausente (dez mutações).
- [x] Autoria SQL: 131 linhas por pipeline, todas `user_modified=0`; os 8 registros `user_modified` não mudaram.
- [x] Revisão independente: 2 bloqueantes e 3 médios corrigidos; a releitura achou 1 bloqueante no ajuste final, também corrigido.
- [ ] Cobertura completa: 11 rotas sem registro de teste no Lab; lote próprio para editor visual, `global.js` e `pdf-viewer.js`.
- [x] Rechecagem final: 6 rotas (visualização de formulários, Arquivos, Atualizações, rotinas, dashboard, perfil), pt-br 1440/393 e en 1440. Original e flag desligada: 0 diferença. Clássico: ilhas estáticas 22 → 0, contraste novo 0. `controles.css` servido igual ao do repositório. Sem 4xx/5xx. Clone limpo: PHPUnit 3.060, 0 falhas.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-399.md)

## BATCH-398 — REQ-388

- [x] Galeria só local (`tests/Fixtures/req388/`), com HTML, CSS e JS lidos do Core; nenhuma rota nova no produto.
- [x] Troca de tema sem requisição; duas amostras isoladas; teclado, estados, 1440/393 px e 200% (janela equivalente).
- [x] Clássico: 0 falha em 464 textos e 131 controles; controle negativo reprova.
- [x] Sentinela no PHPUnit e guia de temas em pt-br e en.
- [x] Revisão independente: sem bloqueantes; correções aplicadas e verificadas.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-398.md)

## BATCH-397 — REQ-387

- [x] Ferramenta só lê: `gestor/` sem mudança antes e depois; recusa gravar em `gestor/` e sobre arquivo alheio.
- [x] Duas execuções no mesmo SHA com hashes iguais; 42 testes Python e ponte no PHPUnit.
- [x] Revisão independente: 5 achados altos corrigidos e conferidos de novo pelo coordenador.
- [x] Sentinela acusa cor nova em HTML e JS e passa sem mudança.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-397.md)

## BATCH-383 — REQ-373

- [x] `main` × flag desligada: 0 diferença visual em 39 páginas do Core, 35 telas de projeto e 12 interações (1440 e 393 px).
- [x] Clássico sem falha de contraste no piloto; zoom 200%, teclado, Escape e foco.
- [x] `themes` global e por idioma em SQL; segunda sincronização sem mudanças; tema invasor recusado.
- [x] Duas contas, CSRF, anônimo, valor inválido e falha de gravação; página inicial de projeto preservada.
- [x] Vitest 1479/1479; PHPUnit 3047 sem erro em um processo só (os 6 erros antes atribuídos à `main` vinham da divisão da suíte).
- [x] Parecer do Master: recuperação de `themes`, lista exata de chaves do dashboard, layout alternativo com 0 diferença e contraste do tema fictício.
- [x] Aceite no Lab: 19 de 19 com o tema externo; controle negativo reprova; autoria SQL com hashes iguais.
- [x] Login por senha e avatar com contas fictícias, localmente em SQLite.
- [x] Somente o Lab `v3.1-conn2flow.local`; sem release.
- [x] Aprovação visual do operador em 2026-12-21, no alcance que ele pôde ver.
- [ ] Login por senha, tabela ausente e erro 500 em instalação real.
- [x] Segunda revisão do Arquiteto Master, favorável à integração.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-383.md)

## BATCH-371 — REQ-361

- [x] Overlay do Excluir no distribuído: sombra única, fade casado, sem faixa nem fresta (Chromium 1280/390 × normal/reduce, mais DPR 1,25 e 1,1).
- [x] Deleção na tela de edição, Ctrl+K a partir do frame e picker sem nó residual (M5).
- [x] Lousa: Transformer, 8 alças, rotação só em objeto livre, guias de 1 px, Alt, selo `tabular-nums`, Tab/setas/Esc, Ctrl+K, 0 long tasks; layout restaurado.
- [x] Empty states com animação de traço no normal e estáticos sob reduce; Modelos 4:3 com CLS 0; prévia; A2 na 1ª troca.
- [x] Vitest 1147/1147 (REQ) e 1165/1165 (integração); PHPUnit focado 72 OK; allowlist do Demo verde.
- [x] Somente Labs locais (`manager:update-all` em `conn2flow-site-local` e `conn2flow-site-distribuido-lab`); sem push nem release.
- [ ] Homologação humana e aceite do passo da seta em unidades da grade (I-3).

[Relatório](../implementation/archive/original/BATCH-371.md) · [Chromium](req-361/README.md)

## BATCH-359 — REQ-349

- [x] Sequência na mesma página: 3 widgets, só a 1ª etapa visível, sem IDs duplicados, token único propagado, última etapa segue o redirect do formulário (Chromium 1280/390 no Lab).
- [x] Páginas encadeadas: A redireciona a B com `c2f_seq` igual ao token da sessão; token forjado é ignorado (PHPUnit `Req349FormsSequenciaTest`).
- [x] `omit_fields`/`submit_label` por instância; sem parâmetros o widget não muda.
- [x] `oauth.usuario-novo` só vincula conta ativa com o mesmo e-mail verificado.
- [x] PHPUnit focado 59/59; suíte completa sem falhas novas frente à `main`; Vitest 798/798; `assets:minify` e `cli/demo-wasm.allowlist` atualizados.
- [ ] Consentimento real Google/Meta (roteiro humano), revisão do Macro-Arquiteto e homologação humana.

## BATCH-358 — REQ-348

- [x] `gestor_idioma_registro()` só aceita idioma de `$_GESTOR['languages']`; `$_GESTOR['linguagem-codigo']` preservado no idioma do painel.
- [x] Listagem: Editar/Clonar de outro idioma em `?id=…&record_lang=<lang>`, sem prefixo `/<lang>/`; asset `interface` 1.1.9.
- [x] `interface.php` e 21 módulos carregam, validam, gravam e redirecionam no idioma do registro; aviso UI 3.0 via `variables.json`.
- [x] PHPUnit Linux LF: 2.398 testes, 31.944 asserções, zero falhas (7 pulados). Vitest 795/795.
- [x] `manager:update-all --target=conn2flow-site-local --transport=ssh` EXIT 0 (Categoria C, com CSS).
- [x] Chromium 1280/390 px: `/admin-paginas/` e `/publisher-pages/` — painel pt-br, aviso `en`, salvar volta com `record_lang=en`, 0 erros de console, 0 HTTP ≥ 400, 0 rolagem horizontal.
- [x] Nenhuma conexão com produção, push ou release.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/archive/original/BATCH-358.md) · [Chromium](evidence-req348/admin-paginas-results.json)

## BATCH-357 — REQ-347

- [x] Fontes do `4075ffcd` na main; conflito só de versão (`interface` 1.1.8); derivados regenerados pelo pipeline.
- [x] PHPUnit Linux LF: 2.392 testes, 31.822 asserções, zero falhas (7 pulados). Vitest 793/793.
- [x] `manager:update-all --target=conn2flow-site-local --transport=ssh` EXIT 0 (Categoria C, com CSS).
- [x] Chromium 1280/390 px: `/admin-paginas/` e `/publisher-pages/` — Todos = pt-br + en, filtros só com o idioma escolhido, persistência, 0 erros de console, 0 HTTP ≥ 400, 0 rolagem horizontal.
- [x] Nenhuma conexão com produção, push ou release.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/archive/original/BATCH-357.md) · [Chromium](evidence-req347/lab-results.json)

## BATCH-356 — REQ-346

- [x] Página pública armazenada libera page/AJAX no Central para anônimo e usuário comum; parâmetros da requisição não concedem acesso.
- [x] Administração retorna 403, incluindo após alteração por hook; admin e iframe ativo mantêm acesso; iframe incorreto/expirado não concede acesso.
- [x] PHPUnit Linux LF: 2.391 testes, 31.755 asserções, zero falhas; 7 pulados e avisos de depreciação. Novos casos falham no roteador anterior.
- [x] Pipeline Core SSH no Lab exit 0. Chromium em contexto anônimo: contacts/subscription/store/cart 200, subscriptions/orders/products 403 com corpo vazio; páginas públicas sem erros JS.
- [x] Release gestor-v3.1.7 Latest, workflow 48601704413 verde, ZIP e SHA-256 verificados; fontes do roteador e da REQ-345 idênticas à tag.
- [x] Nenhuma conexão SSH ou escrita em produção nesta requisição.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/archive/original/BATCH-356.md) · [Chromium](../raw/active/req346-anonymous.json)

## BATCH-354 — REQ-345

- [x] CA-1. Backup prévio das duas tabelas em `/root/req-345-transformamp-datas/pre-20261210T124917.sql`, arquivo `0600`, pasta `0700`.
- [x] CA-2. Fonte Hestia das 05:14:27; 107 datas restauradas por UPDATE transacional; zero ocorrências do minuto do incidente nos três publishers. `data_criacao` preservada; `publisher_pages` e 110 outras tabelas com checksums idênticos.
- [x] CA-3. Chromium em `/noticias/`, `/artigos/`, `/notas/`: HTTP 200, datas decrescentes e zero erros de console/pageerror. [Resultado](../raw/active/req345-public-result.json).
- [x] CA-4. Três blocos do sincronizador corrigidos; 10 testes novos/119 asserções; três falhas esperadas contra HEAD. Suíte completa no clone Linux LF da base exata da main + REQ-345: **2.382 testes, 31.575 asserções, zero falhas**, 7 pulados, 4 depreciações e 4 depreciações do runner. [Log final](../raw/active/req345-phpunit-main-lf.log).
- [x] CA-5. Evidências em [BATCH-354](../implementation/BATCH-354.md); CURRENT e BL-052 IMPLEMENTED; seleção do commit restrita à REQ-345, sem push ou deploy do Core em produção.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

Rodada inicial no checkout Windows: 25 falhas (CRLF, skills pré-existentes e binário esbuild Windows), preservadas no lote. Clone Linux LF de HEAD + patch validou integralmente a mudança sem alterar arquivos alheios.


## BATCH-349 — REQ-340

- [x] CA-1 `mercadopago_criar_assinatura()` com token e com `init_point`, consulta, cancelamento, pausa, reativação e alteração de valor (PHPUnit).
- [x] CA-2 `supports_recurring` desligável e webhooks `subscription_preapproval` e `subscription_authorized_payment` com prova de posse; avulso intacto (PHPUnit).
- [x] CA-3 Suíte no lab: 2.316 testes, só a falha pré-existente do `DemoWasmBundleTest`, igual à da base.
- [x] CA-4 Publicado na rodada 2 (2026-12-08): release `gestor-v3.1.4` com CI verde (run `48053663904`) e SHA-256 conferido; PHPUnit 2.282/0 falhas no lab, Vitest 791/791. Core no Lab por `manager:update-all --transport=ssh --skip-css` nos três alvos. No beta.conn2flow.com e no dev.snapphoton.com, pelo atualizador CLI, com exit 0; os hooks foram sincronizados à parte (131 e 37). CA-2 da REQ-189 conferido no Chromium do Central do Lab: Stripe e Mercado Pago no plano mensal.
- [ ] CA-5 Teste ponta a ponta com cartão de teste do Mercado Pago: aguarda credenciais de sandbox com assinaturas e o cadastro dos webhooks (pendência humana).

[Relatório](../implementation/BATCH-349.md)

## BATCH-348 — REQ-339

- [x] CA-1. Seleção de imagem real no Catálogo 3D a partir de `/3d-catalog/`. `admin-arquivos` do cliente lista os itens, a seleção preenche o campo e Cancelar e Escape fecham o diálogo. Um backdrop enquanto aberto e nenhum ao concluir.
- [x] CA-2. Recarregamento sem cache no Chromium com o widget ativo no Central. Widget presente na página direta e ausente no painel distribuído, sem recusas `X-Frame-Options`. A configuração foi restaurada.
- [x] CA-3. Chromium nos três alvos do Lab, pilares da REQ-338, Vitest completo 791/791 e PHPUnit focado e de integração no Linux. Scanner, fail-closed e tetos com gzip cobertos na suíte distribuída.
- [x] CA-4. `main`, `3.1` e a tag anotada `gestor-v3.1.3` atualizadas em `origin`, sem Modo Demo na tag. Documentação sincronizada e Release Gestor verde com ZIP e SHA-256 válidos e Latest confirmada. [Workflow](https://github.com/otavioserra/conn2flow/actions/runs/48047621718)
- [x] CA-5. Produção, beta e Dev preservados. Recibo e `CURRENT.md` atualizados.

[Relatório](../implementation/BATCH-348.md) · [Roteiro Chromium](req339-lab.cjs) · [Resultado](req339-lab.json)

## BATCH-347 — REQ-338

- [x] CA-1. Hover em `Adicionar`/`Editar` mostra `https://distribuido-conn2flow.local/distribuido/products/...`. Clique esquerdo navega só o iframe. Ctrl+Click e botão do meio abrem a sub-rota com HTTP 200 e o iframe na tela certa (zero 401). Links `opcao=status` + `_csrf_token` ficam com a URL do Central.
- [x] CA-2. O "Excluir" real (`.c2fc-overlay`) escurece sidebar e topbar com a mesma cor do overlay interno. Escape e recarga do iframe removem o overlay. Nada foi excluído.
- [x] CA-3. O `<iframe>` tem `aria-label` e nenhum `title`. O menu não tinha `title`.
- [x] CA-4. Vitest 10 novos (787/787 no total), PHPUnit 3 novos e `ModuloDistribuido*` 150/150, `DemoWasmBundle` 9/9. A suíte completa no Windows tem apenas falhas pré-existentes ou de OpenSSL; a suíte LF no lab não foi rodada.
- [x] CA-5. Publicado no Lab, Central e cliente distribuído. Produção, beta e Dev não foram tocados. Recibo em BATCH-347 e CURRENT atualizado.
- [ ] Revisão do Arquiteto Master e homologação humana.

[Relatório](../implementation/BATCH-347.md) · [Chromium](req338-lab.json)

## BATCH-346 — REQ-337

- [x] CA-1. Scanner O(n) sem PCRE; 20 KB, 100 KB e 1,5 MB extraem `['subscriptions_plans']`. A regex antiga dava `JIT stack limit exhausted` a partir de 10 KB no PHP 8.5.8.
- [x] CA-2. Fail-closed provado em processo isolado (SQLite local com 0 linhas) e em 3.1.2+patch (`mysqli` sem conexão).
- [x] CA-3. 4 MB/8 MB, gzip acima de 2 MB com HMAC do JSON, `CURLOPT_ENCODING`, resposta gzip e anti-zip-bomb (9 MB de zeros recusados).
- [ ] ⚠️ CA-4. Os 9 testes novos passam e Vitest 777/777. O PHPUnit completo no lab tem as mesmas 29 falhas da base (diff vazio), então não está 100% verde.
- [x] CA-5. Beta e Dev atualizados pelo atualizador com backup; produção intocada; PKs 14/15 removidas no beta; PK 19 restaurada no Dev; E2E no iframe sem nenhuma linha nova no `conn2flow_beta`.
- [x] CA-6. Recibo em BATCH-346 e CURRENT atualizado.
- [ ] Revisão do Arquiteto Master e homologação humana.

[Relatório](../implementation/BATCH-346.md) · [Script E2E](req337-e2e-subscriptions-plans.mjs)

## BATCH-345 — REQ-336

- [x] CA-1 admin ➔ logout ➔ operador ➔ logout ➔ admin sem login do Central (Distribuído e SnapPhoton, Chromium).
- [x] CA-2 Desconectar apaga o bundle e pausa todos até a reconexão (PHPUnit).
- [x] CA-3 AES-256-GCM no banco, sem token em claro, lock por `app_id`.
- [x] CA-4 PHPUnit Linux 2.261/0 falhas, Vitest 777/777.
- [x] CA-5 Publicado nos 3 Labs.

[Relatório](../implementation/BATCH-345.md) · [Chromium](req336-lab.json)

## BATCH-344 — REQ-335

- [x] CA-1. Chromium nos dois clientes confirmou arquivos locais, preview, gravação de produto e imagem na página pública. A rota publicada do formulário é `/products/add/`.
- [x] CA-2. Chromium no Central selecionou e exibiu a imagem local no fluxo direto.
- [x] CA-3. Vitest verificou origem, janela emissora, correlação do pedido e confinamento da URL do seletor ao cliente.
- [x] CA-4. Retirada de 14 diretórios residuais autorizados, backup registrado e preservação de Core, 15 módulos próprios e overlay confirmada.
- [x] CA-5. Core publicado por SSH nos três Labs, overlay publicado e conferido por hash, Chromium em Produtos, PHPUnit e Vitest completos, relatório e commits seletivos.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/BATCH-344.md) · [Chromium](req335-lab.json)

## BATCH-343 — REQ-334

- [x] CA-1. Pedidos no iframe usa tipografia, fundo e controles do painel. Caixa e Recuperação renderizam os ícones Lucide.
- [x] CA-2. Acesso direto do Operador a Produtos exibe o alerta padrão PT-BR/EN no dashboard do perfil, sem iframe.
- [x] CA-3. Desconexão do Admin pausa a integração para os operadores. Reconexão do Admin restaura o acesso.
- [x] CA-4. Firefox e Chromium renderizam a indisponibilidade e a conta encerrada sem bloqueio de iframe. Painel Premium informa o estado correspondente.
- [x] CA-5. O nome assinado do plano aparece nos dois idiomas. `build.py --check` confirmou 0 divergências e 0 pendências.
- [x] CA-6. Arquivos usa controles da UI 3.0. Barra de progresso conferida com espaçamento e sem rolagem horizontal a 390 e 1280 px nos dois Labs.
- [x] CA-7. PHPUnit com `TailwindRecursosTest` e `DistributedSyncGuardTest`, Vitest e publicação nos dois Labs com verificação em navegador.
- [ ] Revisão do Arquiteto Master e homologação humana.

[Relatório](../implementation/archive/original/BATCH-343.md) · [Resultados Chromium e Firefox](req334-lab.json)

## BATCH-342 — REQ-333

- [x] CA-1. Chromium abriu o Demo efêmero sem cadastro e mostrou as duas contagens em PT-BR e EN a 390 px. Em PHP-WASM, o download seletivo continha a página editada e os bytes do PNG. O snapshot de sessão, a reabertura offline, a atualização e o rollback também passaram.
- [x] CA-2 (SQLite). O Dashboard aceitou o arquivo por POST autenticado, mostrou as contagens e importou uma página pelo escopo seletivo. O Chromium abriu a página publicada e mediu o espaçamento gerado pelo Tailwind. A CLI retornou `css: ok` no SQLite do teste.
- [x] CA-2 (MariaDB). Migrations reais e comando `c2f demo:import` executados em MariaDB 11.8.8 isolado. A página importada apareceu com autoria do usuário 42.
- [x] CA-3. PHPUnit verificou tabelas e colunas proibidas, pontuação SQL em identificador, extensão PHP, MIME divergente e caminho inválido. Usuários, tokens e `.env` de teste permaneceram intactos em SQLite e MariaDB.
- [x] CA-4. Os três hooks nativos dispararam para callbacks de projeto. O teste conferiu manifesto, escopo e recibo da importação.
- [x] CA-5. PHPUnit 2.293/2.293 e 30.943 asserções, com oito depreciações e sem falhas ou skips. Vitest 775/775. Playwright Chromium passou. Tailwind compilou os dois componentes e a verificação de minificados apontou zero desatualizados.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/BATCH-342.md)

## BATCH-341 — REQ-332

- [x] CA-1. O PHPUnit inspecionou o bundle real e reprovou `.env`, chave privada, credenciais, dados de usuários da instalação e escopo `central-module`. O Chromium verificou HTML e JSON assinados e a recusa de assinatura alterada.
- [x] CA-2. Dashboard com auto-login, edição marcada com `user_modified = 1`, navegação e upload PNG rodaram por PHP-WASM sobre servidor estático. A reabertura offline recuperou edição e upload do OPFS. A inicialização e a reabertura offline também passaram com IndexedDB e OPFS indisponível.
- [x] CA-3. Toolbar compartilhada com reset e exportação nos fluxos WASM e efêmero. A barra WASM passou em PT-BR e EN, com viewport desktop e móvel. Ambos exportaram o snapshot SQLite `C2F-DEMO-SNAPSHOT/1`.
- [x] CA-4. O Chromium baixou e instalou Contatos via CDN e exibiu o módulo no menu.
- [x] Distribuição e atualização. CDN e fallback para o host, reabertura sem novo download na mesma versão, atualização preservando edição e mídia e rollback de pacote inválido.
- [x] CA-5. PHPUnit 2.283/2.283, Vitest 775/775 e E2E Chromium aprovados. Verificação de minificados sem derivados desatualizados. Evidências no BATCH-341 e em CURRENT.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/BATCH-341.md)

## BATCH-340 — REQ-331

- [x] CA-1. Chromium abriu o Dashboard com Admin Demo, cookie HttpOnly e SQLite isolado.
- [x] CA-2. Edição real da Editbar persistida no IndexedDB, isolada de outro visitante e restaurada após remoção do SQLite. PHPUnit verificou migração pendente, atualização da seed e preservação das edições.
- [x] CA-3. Barra Demo PT-BR e EN em painel e site, com viewport de 390 px e desktop, offsets compartilhados para elementos fixed/sticky, download e reset. Vitest exercitou a extração limpa de HTML.
- [x] CA-4. Requisições de upload `.php`, configuração do ambiente e snapshot sem CSRF receberam HTTP 403. PHPUnit verificou o bloqueio de ZIP, o isolamento do `.env`, a simulação SMTP e a coleta.
- [x] CA-5. `resources:sync`, `css:rebuild` nas duas variantes da Editbar, 78 fontes com minificados vigentes, PHPUnit 2.274/2.274 e Vitest 775/775. Evidências em BATCH-340 e entrada de CURRENT atualizada.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/BATCH-340.md)

## BATCH-339 — REQ-330

- [x] CA-1. CRUD, cursor, escape e introspecção validados com PDO SQLite. O caminho `mysqli` passou pelas migrations e pela suíte com MariaDB isolado.
- [x] CA-2. Polyfills testados com os exemplos da RFC 7396, aspas simples, Unicode, números exatos, `NULL` SQL e chaves nulas em JSON.
- [x] CA-3. Seed e manifesto reproduzíveis. 114 migrations e 5.277 registros dos 20 arquivos do Core conferidos. Admin ativo, perfil e widgets do idioma selecionado.
- [x] CA-4. Página pública e Dashboard com menu administrativo renderizados pelo Core usando a seed SQLite. Emissão de sessão recusada sem `DEMO_MODE`.
- [x] CA-5. PHPUnit 2.269 testes e 26.411 asserções, sem falhas, erros ou skips. Vitest 775/775. Evidências no lote e entrada de `CURRENT.md` atualizada.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório](../implementation/BATCH-339.md)

## BATCH-338 — REQ-329

- [x] CA-1. `main` e `3.1` avançadas por fast-forward com REQ-327 e REQ-328. A ponta da branch da REQ-306 está fora do histórico da tag.
- [x] CA-2. Configuração e READMEs em 3.1.1, changelogs PT-BR e EN datados de 2026-12-03, e step `Verify synchronized release documentation` aprovado localmente e no workflow.
- [x] Validação pré-tag. PHPUnit completo com 2.247 testes, 26.239 asserções, zero falhas e dois skips do checkout irmão. Tailwind, SQLite/hooks e MySQL executados na mesma suíte. Vitest 775/775.
- [x] CA-3. [Release Gestor 47130244991](https://github.com/otavioserra/conn2flow/actions/runs/47130244991) verde. [Gestor v3.1.1](https://github.com/otavioserra/conn2flow/releases/tag/gestor-v3.1.1) publicada como Latest com `gestor.zip` e `gestor.zip.sha256`.
- [x] CA-4. Relatório do lote, `CURRENT.md`, índices MDD e checklist atualizados.
- [ ] Revisão do Arquiteto Master e homologação humana.

[Relatório](../implementation/BATCH-338.md)

## BATCH-337 — REQ-328

- [x] CA-1. 92 controles estáticos por idioma, saída dinâmica padronizada e CSS pré-compilado nos dois idiomas. Estrutura dos templates em paridade.
- [x] CA-2. Atributos funcionais preservados. Salvamento real e restauração do nome, perfis, bypass, domínios, cópia das URLs e seleção de idioma exercitados. O relatório detalha a cobertura de OAuth e SMTP.
- [x] CA-3. Seis abas em PT-BR e EN, a 390 e 1280 px, nos dois Labs. Zero rolagem horizontal e zero sobreposição de switches.
- [x] CA-4. PHPUnit 2.247 testes e Tailwind 28/28, Vitest 775/775.
- [x] CA-5. Pipelines completos via SSH e commits seletivos. Evidências no lote e entrada em `CURRENT.md`.
- [ ] Revisão do Arquiteto Master e homologação humana.

[Relatório](../implementation/BATCH-337.md) · [Resultados Chromium](req328/lab.json) · [Capturas do Central](req328/central-390.webp) · [Capturas do Distribuído](req328/distribuido-390.webp)

## BATCH-336 — REQ-327

- [x] CA-1. Parque bilíngue renderizado nos dois Labs. Campo, botão e domínios protegidos verificados em 390 e 1280 px.
- [x] CA-2. Inclusão, validação, persistência, recusa de domínio protegido no conjunto editável e fallback de seleção após remoção. Configuração original restaurada.
- [x] CA-3. Canonical, hreflang, URLs copiáveis, resposta HTTP e domínio dos cookies verificados nos dois Labs. Início de OAuth com primário no Central e cenários de origem e callback no PHPUnit.
- [x] CA-4. Escape do User-Agent nos quatro inserts de tokens e descarte de IPs/CIDRs inválidos com suíte dedicada.
- [x] CA-5. PHPUnit com MariaDB isolado, suíte Tailwind e Vitest.
- [x] CA-6. Deploy via SSH nos dois Labs, commits seletivos e evidências Chromium.
- [ ] Revisão do Arquiteto Master e homologação humana.

[Relatório](../implementation/BATCH-336.md) · [Resultados Chromium](req327/lab.json) · [Central desktop](req327/central.png) · [Distribuído mobile](req327/distribuido.png)

## BATCH-335 — REQ-326

- [x] CA-1. `ip_get()` lê `CF-Connecting-IP` e `X-Forwarded-For` só atrás de proxy confiável (loopback + `OAUTH_TRUSTED_PROXY_IPS` + `TRUSTED_PROXY_IPS` com CIDR), ignora headers forjados e cai no `REMOTE_ADDR` em vez de `null` (PHPUnit). No Lab o PHP vê o Caddy (`172.18.0.3`); IP do navegador exige `TRUSTED_PROXY_IPS` no `.env`.
- [x] CA-2. Migration `20261203140000` sem colisão (`db:check-migrations` core e core + projeto), aplicada nos dois bancos do Lab. Método gravado em senha, código, Google/Meta, `+2fa`, cadastro, distribuído, renovação e troca de senha (PHPUnit).
- [ ] CA-3. Cartões com método e selo 2FA em PT-BR/EN (template, variáveis e CSS testados; sessão `NULL` validada no Chromium sem a linha). **Pendente:** cartão de login HTTP real pelo operador.
- [x] CA-4. PHPUnit 2.212 sem falhas (export LF), `TailwindRecursosTest` 28/28, Vitest 771/771.
- [x] CA-5. Publicado no Central e no Distribuído via `manager:update-all --transport=ssh`, commits seletivos e relatório.
- [ ] Revisão do Macro-Arquiteto.

[Relatório do lote](../implementation/BATCH-335.md)

## BATCH-334 — REQ-325

- [x] CA-1. `/signin/` e `/en/signin/`, direto e no iframe: `<button>` com `cursor-pointer`, controle segmentado com ativo destacado e alternância senha/código funcional (Chromium e PHPUnit).
- [ ] CA-2. Botões sociais no iframe e popup aberta no clique com código de uso único (Chromium). Retorno ao iframe por `postMessage` com checagem de origem e por consulta periódica (PHPUnit ponta a ponta + Vitest). **Pendente:** conclusão real com o provedor pelo operador (Google recusa `.local`; Meta exige a conta).
- [x] CA-3. "Faça seu cadastro" no iframe abriu nova aba em `/pro/` com `target=_blank rel="noopener noreferrer"`, e o iframe ficou no login.
- [x] CA-4. PHPUnit 2.186 sem falhas (export LF), `TailwindRecursosTest` 28/28 em processo separado, Vitest 771/771.
- [x] CA-5. Publicado no Central e no Distribuído via `manager:update-all --transport=ssh`, commits seletivos e relatório.
- [ ] Revisão do Macro-Arquiteto.

[Relatório do lote](../implementation/BATCH-334.md)

## BATCH-333 — REQ-324

- [x] CA-1. Auditoria dos três repositórios com 561/561 pares por ID e gate aprovado pelo Macro-Arquiteto.
- [x] CA-2. Widget público e Topbar no Lab preservaram query e âncora em ambas as direções. PHPUnit verificou precedência do ID e fallback por caminho.
- [x] CA-3. Oito páginas do Central e do Distribuído com mapa de URLs e `hreflang` recíprocos. PHPUnit verificou a deduplicação de tags.
- [x] CA-4. Dez slugs editoriais EN do Site com IDs estáveis, 301 conferidos em `paginas_301`, destinos e originais PT-BR com HTTP 200 e menus apontando para o destino publicado.
- [x] CA-5. PHPUnit, Vitest, check distribuído 0/0, commits seletivos e publicação no Lab. As condições do export de validação estão documentadas no lote.
- [ ] Revisão do Macro-Arquiteto.

[Relatório do lote](../implementation/BATCH-333.md) · [Resultado Chromium/HTTP](req324/lab.json)

## BATCH-332 — REQ-323

- [x] CA-1. `/exclusao-de-dados/` e `/en/data-deletion/` 200 públicas; `?code=` mostra só código, status e data; código desconhecido mostra aviso.
- [x] CA-2. Autoatendimento com senha (ou frase + sessão recente), trava do último admin, filtro e ação de projeto, anonimização, recibo e fim de sessão (PHPUnit + Lab com usuário descartável pela rota EN).
- [x] CA-3. `POST /_api/auth/meta-data-deletion`: HMAC-SHA256 com `hash_equals`, 400/403/405, idempotente, `{url, confirmation_code}`.
- [x] CA-4. URLs de instruções e de callback copiáveis no bloco da Meta (PT-BR/EN).
- [x] CA-5. PHPUnit 7/7 (+2.178 no export LF), Vitest 757, Chromium/HTTP 5/5, publicação no Lab, commit seletivo e relatório.
- [ ] Registro PT-BR do `/perfil-usuario/` no Lab (`user_modified=1`) pelo operador e revisão do Macro-Arquiteto.

[Relatório do lote](../implementation/BATCH-332.md)

## BATCH-331 — REQ-322

- [x] CA-1. Zero marcadores crus em `/admin-environment/` (Central e Distribuído); cada guia mora na seção do provedor e some com o switch.
- [x] CA-2. "Testar conexão" validou Google e Meta no Lab Central; antes do teste o `/signin/` PT-BR/EN não mostrava botão social; credencial alterada ou provedor desligado zeram o teste (PHPUnit + Vitest).
- [x] CA-3. `/signin/` com Google e Facebook acima das abas, SVGs oficiais e botões de 44 px a 1280 e 390 px (PT-BR/EN).
- [x] CA-4. `/usuarios/` com a coluna E-mail no lugar de Nome da Conta (PT-BR/EN).
- [x] CA-5. PHPUnit (export LF 2.171 + 28), Vitest 753, Chromium 12/12, publicação no Lab, commit seletivo e relatório.
- [ ] Login concluído com conta real e revisão do Macro-Arquiteto.

[Relatório do lote](../implementation/BATCH-331.md)

## BATCH-330 — REQ-321

- [x] CA-1. Guias Google e Meta em PT-BR e EN nos dois hosts do Lab, a 1280 e 390 px. Links e área de transferência conferidos.
- [x] CA-2. Origem local, proxy confiável, autoridade inválida e fallback CLI no PHPUnit. Na rota do túnel, a autorização e a sessão usaram a mesma URI. O callback consumiu o estado na troca com código inválido.
- [x] CA-3. PHPUnit exercitou sucesso assinado, recusa e falhas transitórias. No Lab, contexto e access token expiraram e o iframe reabriu com novo ticket e tokens rotacionados. Com refresh inválido, o login abriu no iframe.
- [x] CA-4. Chromium na rota Nova Conta com a Editbar real montada pelo teste. Medições de 34,5 px na base e 4,5 px após a correção, com 30 px de offset ativo. Vitest e os seis cenários geométricos locais passaram.
- [x] CA-5. Publicação e verificação de hashes concluídas no Central e Distribuído. PHPUnit em dois processos, recorte direcionado no código final, Vitest e Playwright concluídos. Commits seletivos e evidências no lote.
- [ ] Evidência de login com conta real no provedor e revisão do Macro-Arquiteto.

[Relatório do lote](../implementation/BATCH-330.md)

## BATCH-329 — REQ-320

- [x] CA-1. Catálogos PT-BR e EN compilados, com paridade de vínculos, 16 remanejamentos e preservação dos IDs de todos os módulos e grupos preexistentes.
- [x] CA-2. Chromium verificou inclusão e edição nos dois idiomas, busca por grupo e módulo, limpeza, estado vazio e permissões ocultas serializadas no POST.
- [x] CA-3. PHPUnit focado 7/7, com renderização de extras, ação de salvamento em inclusão e edição, política de acesso direto e comportamento padrão sem listeners.
- [x] CA-4. Vitest e Chromium verificaram o posicionamento. A distância ficou entre 3,72 e 4,00 px na abertura e depois de scroll e resize em página, `dialog` e modal legado.
- [x] CA-5. PHPUnit em dois processos (2.154 + 28 casos, seis skips), Vitest 750/750 e Chromium 7/7. Commit seletivo na branch da REQ-320 e evidências no lote.
- [ ] Validação autenticada no Lab em janela coordenada com a Site REQ-173.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

[Relatório do lote](../implementation/BATCH-329.md)

## BATCH-328 — REQ-319

- [x] CA-1. Formato e assinatura inválidos cobertos por PHPUnit.
- [x] CA-2. Sem `grupos`, o comportamento anterior é mantido.
- [x] CA-3. Renomeação no Central chegou ao menu do cliente no Lab, navegador 154/154.
- [ ] Revisão do Macro-Arquiteto.
- [ ] Homologação humana.

[Relatório do lote](../implementation/BATCH-328.md)

## BATCH-327 — REQ-318

- [x] CA-1. Chromium validou login e 2FA centralizados em PT-BR e EN a 390 e 1280 px, sem cabeçalho, navegação pública, rodapé ou overflow horizontal.
- [x] CA-2. Produtos, Tipos de Produto e Métodos de Frete mediram padding de 16 × 24 px no wrapper a 1440 e 1920 px. A largura atingiu o limite normal de 1.280 px a 1920 px e Métodos de Frete apresentou um único gutter.
- [x] CA-3. Vitest validou foco, tipo, origem e remetente. Chromium fechou o menu com cliques reais no iframe e com `blur` desativado para isolar o `postMessage`.
- [x] CA-4. Primeiro e segundo acesso, TTFB de cada documento, cache de assets, contagem de tickets e handshake isolado registrados no lote.
- [x] CA-5. PHPUnit e Vitest passaram, Chromium sem erros, Lab publicado por SSH e alterações selecionadas na branch da REQ-318.
- [ ] Revisão do Macro-Arquiteto.
- [ ] Homologação humana.

[Relatório do lote](../implementation/BATCH-327.md) · [Resultado do Chromium](req318/e2e.json)

## BATCH-326 — REQ-317

- [x] CA-1. `cloud-pro` recebeu 403 em página e AJAX nos quatro módulos do Lab. Menu e Dashboard omitiram os quatro. O teste de API recusou o perfil antes de executar o hook do módulo.
- [x] CA-2. Pedidos retornou 200 para administrador. Marketplace, Minha Assinatura e Minha Hospedagem retornaram 200 para o perfil cliente.
- [x] CA-3. Pedidos e Produtos abriram no iframe e listaram via canal da instalação, com HTTP 200 no navegador e no log do cliente.
- [x] CA-4. PHPUnit sem falhas, Lab publicado por SSH sequencialmente e evidências registradas no commit seletivo.
- [ ] Revisão do Macro-Arquiteto.
- [ ] Homologação humana.

Detalhes em [BATCH-326](../implementation/BATCH-326.md).

## BATCH-325 — REQ-316

- [x] CA-1. Filtros de catálogo e validação com persistência de módulo e operação virtuais em SQLite. A inclusão sem listeners mantém os IDs físicos.
- [x] CA-2. Interseção do plano com RBAC local e cobertura de administrador, perfil customizado, consumidor e colisão de ID.
- [x] CA-3. Escopo assinado, consumo único do ticket, módulo fora do plano recusado e operações limitadas ao escopo.
- [x] CA-4. Fallback interceptado pelo projeto dentro do iframe.
- [x] CA-5. PHPUnit em duas execuções, Vitest 746/746 e commit seletivo.
- [ ] Revisão do Macro-Arquiteto.
- [ ] Homologação humana.

Detalhes em [BATCH-325](../implementation/BATCH-325.md).

## BATCH-324 — REQ-315

- [x] CA-1. Login e TOTP no iframe, janela pai no cliente (1280 e 390 px).
- [x] CA-2. Reabertura sem login. Alternância entre módulos diferentes fica para a REQ-169.
- [x] CA-3. Portal no iframe sem permissão. Estado `encerrado` por PHPUnit.
- [x] CA-4. Menu e Dashboard seguem os módulos do plano.
- [x] CA-5. Módulo local preservado, `/distribuido/<slug>/` em colisão.
- [x] CA-6. PHPUnit 2.168, Vitest 746, navegador 57/57, Lab por SSH.
- [ ] Revisão do Macro-Arquiteto.
- [ ] Homologação humana.

## BATCH-323 — REQ-314

- [x] PHPUnit completo em export LF, 2.147 testes e zero falhas, com a matriz de transporte e a normalização de caminhos do Windows.
- [x] `manager:update-all --build-only` com saída 0, sem Docker.
- [x] `manager:update-all --target=conn2flow-site-distribuido-lab` por SSH: arquivos, banco, CSS e `dist/`, saída 0. Segunda execução idempotente.
- [x] Permissões, senhas, hooks e arquivos do projeto preservados no alvo, medidos antes e depois.
- [x] API em dry-run (`snapphoton-local`) e recusa de alvo remoto sem `--confirmar-remoto`.
- [x] Pipelines completos via SSH em `conn2flow-site-local` (29,5 s) e `conn2flow-site-distribuido-lab` (17 s) a partir de `c4836ac5`, ambos com saída 0.
- [x] Revisão do Macro-Arquiteto aprovada.
- [ ] Homologação humana.

Detalhes em [BATCH-323](../implementation/BATCH-323.md).

## BATCH-322 — REQ-313

- [x] Vitest 746/746 em 67 arquivos. O teste legado cobre `top: 30px`, `calc(4rem + 30px)`, restauração da classe e ausência de novo frame pela troca temporária.
- [x] PHPUnit focado com `LayoutAdministrativoTailwindTest.php`, 59 testes e 2.707 asserções. Herança de layouts padrão, bundle, por perfil e Core externo com proteção contra ciclos.
- [x] Minificação regenerada e verificada, zero derivados desatualizados.
- [x] Etapa de recursos do pipeline com 243 recompilações. As seis classes da topbar foram verificadas em 214 bundles administrativos, com hashes e `PaginasData.json` consistentes.
- [x] Chrome isolado em 16 cenários. Editbar em y=0 com altura de 30/74/30 px, topbar sticky em y=30/74/30 px com 64 px de altura e subnav em y=94/138/94 px. [Script](req-313-browser.cjs) e [medições](req-313-browser.json).
- [x] Pipeline completo `./c2f manager:update-all` executado nos dois alvos via SSH. Banco atualizou 242 páginas no local e 243 no Lab.
- [x] Revisão do Macro-Arquiteto aprovada.
- [ ] Homologação visual autenticada em https://conn2flow.local/ e https://distribuido-conn2flow.local/dashboard/.

Detalhes em [BATCH-322](../implementation/BATCH-322.md).

## BATCH-321 — REQ-312

- [x] `main` local reconciliada em `fe900f71`. Apenas a branch autorizada de REQ-310 (`f573fe26`) foi integrada como feature, em `b532501e`.
- [x] Vitest 745/745. PHPUnit em export LF com `OPENSSL_CONF`, 2.108 testes e 22.909 asserções, zero falhas ou erros. Minificação com zero derivados desatualizados. Lint em 5 PHP e 70 scripts Bash aprovado.
- [x] Commit `5787fb5a` atualizou o Gestor para `3.0.21`, os Changelogs e os READMEs. `main` e tag anotada publicadas.
- [x] `release-gestor.yml` concluiu em `success` na execução `46639783692`.
- [x] ZIP oficial aprovado por SHA-256, com versão interna `3.0.21` e os sete arquivos exigidos idênticos ao commit da tag. Inventário confirmou a preservação das releases anteriores (`DEC-136`).
- [ ] Homologação humana em instalação.

Detalhes em [BATCH-321](../implementation/BATCH-321.md).

## BATCH-320 — REQ-311

- [x] O certificado compartilhado foi testado. Schannel retornou `SEC_E_WRONG_PRINCIPAL` para `distribuido-conn2flow.local` com `DNS:*.local`.
- [x] `curl.exe -vI https://distribuido-conn2flow.local/` no Windows retornou HTTP 200 e saída 0, sem `-k` e com revogação padrão. O certificado dedicado tem SAN exato e CRL pública assinada pela Conn2Flow Root CA.
- [x] OpenSSL verificou o certificado servido em `127.0.0.1:443` por SNI, com cadeia, validade e SAN corretos.
- [x] `conn2flow.local` manteve o certificado e os resultados da linha de base. OpenSSL aprovou cadeia e hostname. Schannel retornou HTTP 200 e saída 0 com `--ssl-revoke-best-effort`.
- [ ] `curl.exe -vI https://conn2flow.local/` com revogação estrita. Retornou `CRYPT_E_NO_REVOCATION_CHECK` e saída 35 antes e depois da intervenção. O certificado compartilhado carece de ponto de distribuição de CRL.
- [x] Backup do Caddyfile e certificados anteriores preservados. O diff do proxy se limita a `distribuido-conn2flow.local`. Core e branch da REQ-310 preservados, sem deploy ou push.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

Detalhes em [BATCH-320](../implementation/BATCH-320.md).

## BATCH-319 — REQ-310

- [x] PHPUnit focado passou com 6 testes e 35 asserções para normalização, catálogo, rótulos, validação AJAX e gravação do par de configurações no `.env`.
- [x] Vitest passou com 745 testes em 67 arquivos, incluindo sincronização dos controles e CSV com o idioma padrão desabilitado.
- [x] PHPUnit completo em export LF com OpenSSL configurado, 2.108 testes, zero falhas ou erros, 11 skips e 8 depreciações.
- [x] Lint PHP e JS, minificado e manifesto verificados. Compilação Tailwind das duas páginas e comparação dos dados gerados por idioma, módulo e ID concluídas.
- [ ] Revisão do Macro-Arquiteto e homologação humana em instalação.

Detalhes em [BATCH-319](../implementation/BATCH-319.md).

## BATCH-318 — REQ-309

- [x] `main` = `origin/main` (`88d0b08e`) e apenas `feat/req-308-ui3-abas-mobile-e-dialog-backdrop` integrada por `--no-ff` (`185550f5`).
- [x] Vitest 743/743 (após normalizar EOL no teste da REQ-308, `b5f7d107`); PHPUnit completo 2.102 sem falhas sobre export LF + `OPENSSL_CONF` (no checkout Windows, só as 22 da linha de base); `assets:minify --verificar` 0 desatualizados; `php -l` e `bash -n` (70 scripts) limpos.
- [x] Versão 3.0.20, Changelogs e READMEs; commit `96cf6386` e tag anotada `gestor-v3.0.20`.
- [x] Workflow `45892164924` em `success`; ZIP com SHA-256 conferido, versão 3.0.20, controles e manifestos idênticos aos da tag; `gestor-v3.0.19`/`3.0.18` preservadas.
- [ ] Revisão do Macro-Arquiteto e homologação humana da atualização no Dev.

Detalhes em [BATCH-318](../implementation/BATCH-318.md).

## BATCH-317 — REQ-308

- [x] Abas: seletor compacto gerado com ≥ 3 abas, sincronizado com `definir()`, restauração REQ-306 e troca feita pelo módulo; opt-out e `destruir()` (Vitest).
- [x] `<dialog>` modal fecha no fundo só com gesto começando e terminando fora; arrasto de dentro, teclado, `show()`, opt-out e `cancel` com `preventDefault` não fecham (Vitest + Playwright no drawer da Busca Clínica).
- [x] Aviso único: tipos PT/EN, ícone, sem repetição, até 3, pausa no hover, dentro do modal aberto e de volta no `close` (Vitest + Playwright).
- [x] Vitest 743/743, minificados coerentes, lint PHP; Lab via lumix 1280/960/390 sem erro de console.
- [x] Release do core: publicado na `gestor-v3.0.20` (BATCH-318).
- [ ] Revisão do Macro-Arquiteto e homologação humana.

Detalhes em [BATCH-317](../implementation/BATCH-317.md).

## BATCH-316 — REQ-307

- [x] `main` sincronizada por fast-forward e apenas as duas branches autorizadas integradas por `--no-ff`.
- [x] Minificação com zero derivados desatualizados, PHPUnit focado 165/165, Vitest 725/725, lint PHP e `bash -n` aprovados.
- [x] Changelogs, READMEs e versão do Gestor publicados no padrão da `3.0.18`.
- [x] Workflow de `gestor-v3.0.19` concluído em `success`. ZIP, SHA-256 e manifestos conferidos. `gestor-v3.0.18` preservado.
- [x] Evidências, SHAs e links registrados no [BATCH-316](../implementation/BATCH-316.md).
- [ ] Homologação humana da atualização no Dev.

## BATCH-315 — REQ-306

### Rodada 1 em 26 de novembro de 2026

- [x] PHPUnit cobre criação inicial, asset novo, atualização por SHA-1, mtime preservado, seleção de minificado, exclusões, traversal, limpeza e repetição após falha parcial.
- [x] Dois uploads multipart reais verificam `data.installation.dist` e o conteúdo publicado com comandos externos indisponíveis. A finalização web do Core também cria `dist/.manifest.json` na fixture.
- [x] CLI usa a biblioteca compartilhada. As suítes REQ-028, REQ-264 e REQ-050 passaram. A sintaxe do script de deploy passou e o log identifica o servidor de destino como publicador.
- [x] Vitest cobre persistência e precedência de abas. Minificados e manifesto foram regenerados e verificados. Auditoria das telas registrada no relatório do lote.
- [x] Evidências e commits seletivos locais registrados. A suíte completa PHP reproduziu o erro OpenSSL, as 21 falhas e os nove skips da `main`.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

Detalhes em [BATCH-315](../implementation/BATCH-315.md).

## BATCH-312 — REQ-303

- [x] **completed / merged-to-main** (2026-11-24): REQ-303 integrada na `main` em ordem 303 -> 304 -> 301 -> 305 e publicada com `git push origin main`; consolidacao homologada pelo Engenheiro Chefe Humano.

- [x] Canonical e `og:url` seguem a grafia do cadastro. Variantes de maiúsculas verificadas em PHPUnit e no Lab integrado.
- [x] Links privados por referência e links inline com título em aspas simples viram texto. Regressões renderizadas passaram em PHPUnit e no gerador instalado no Lab.
- [ ] Homologação humana.

Detalhes e evidências em [BATCH-312](../implementation/BATCH-312.md).

## BATCH-314 — REQ-305

- [x] **completed / merged-to-main** (2026-11-24): REQ-305 integrada na `main` em ordem 303 -> 304 -> 301 -> 305 e publicada com `git push origin main`; consolidacao homologada pelo Engenheiro Chefe Humano.

### Rodada 1 (executor, 2026-11-23)

- [x] CA-1: `mercadopago.php` cria Cartão parcelado e Pix em `POST /v1/orders`, consulta (`GET /v1/orders/{id}`) e reembolsa (`POST /v1/orders/{id}/refund`, total e parcial) com fallback `/v1/payments` para id numérico — testes + Lab (criação).
- [x] CA-2: webhook `type=order` validado por HMAC (manifesto com `data.id` em minúsculas) e resolvido por `GET /v1/orders` autenticado, envelope canônico para `orders`/`subscriptions` — testes (fachada e ponte do controlador). Evento real do painel não exercitado.
- [x] CA-3: `MercadoPagoLibraryTest` + `PagamentosGatewaysInterfaceTest` 29/29 (373 asserções); suíte completa sem falha nova.
- [ ] CA-4: Lab — Pix com QR na tela (`261123-8NG9HJ`) e cartão `APRO` no modo Pagamento Parcelado `paid` (`261123-4BU5C5`) sem 401, e-mails pela fila com `MAIL_REDIRECT_TO`. **Pendente:** pagamento com parcelas > 1 (cota diária do `form-comprador` esgotada pelos testes do dia).
- [x] CA-5: evidências no BATCH-314; sem `git add -A`, sem commit, sem cópia manual; publicação só pelo pipeline; produção intocada.

Detalhes: [BATCH-314](../implementation/BATCH-314.md). Evidências: `memory/validation/evidence-req305/`.

### Rodada de revisão (2026-11-23)

- [x] Revisão técnica consolidada em 2026-11-23 com parecer RECOMMEND-REVISION para o BATCH-314. [Parecer](../reviews/REVIEW-2026-11-23-BATCHES-313-314.md)
- [x] Pós-revisão: envelope usa a Order autenticada e falha de GET invalida o evento, com HTTP 503 antes do despacho.
- [x] Pós-revisão: cartão Mastercard em 3x nativos no Brick (`261123-FDZF3H`), GET autenticado confirma `installments=3`, e reembolso integral real de sandbox em outro pedido retornou HTTP 201.
- [x] Pós-revisão: webhook genuíno `order.refunded` chegou ao Lab e o Core autenticou a Order.
- [ ] A resposta HTTP 404 do Social Apps no broadcast legado impede a sincronização do estado no site. Homologação humana pendente.

## BATCH-313 — REQ-304

- [x] **completed / merged-to-main** (2026-11-24): REQ-304 integrada na `main` em ordem 303 -> 304 -> 301 -> 305 e publicada com `git push origin main`; consolidacao homologada pelo Engenheiro Chefe Humano.

- [x] CA-1: senha SMTP mascarada no log (`[pass] => ***`) e ausente do erro devolvido e do `payload_json` (inclusive com credencial efêmera) — PHPUnit.
- [x] CA-2: `MAIL_REDIRECT_TO` troca TO/CC/BCC, prefixa `[TESTE → ...]`, grava `X-Original-To`; travado em produção (e sem APP_ENV); campo em admin-environment e admin-comunicacao lendo o mesmo `.env` — PHPUnit + Lab.
- [x] CA-3: `comunicacao_email()` retrocompatível; falha SMTP e limite por minuto enfileiram; worker com reserva atômica, backoff 1/5/15/60, travados e retenção — PHPUnit 32/32.
- [x] CA-4: `comunicacao_mensagens` migrada no Lab; contrato `comunicacao.drivers` com driver `email` e canal extra por hook real — PHPUnit + Lab.
- [x] CA-5: admin-comunicacao bilíngue: listagem, filtros, preview `sandbox=""`, reenvio, configurações, banner; 1280/390 px sem overflow, console limpo — `memory/validation/req304-browser.cjs` 11/11.
- [x] CA-6: suíte completa com as mesmas 22 falhas da base (2.069 testes); Lab com migration, `APP_ENV=staging` e `MAIL_REDIRECT_TO=otavio@conn2flow.com`; e-mail para `test_user_validacao@testuser.com` enviado e redirecionado (histórico ids 1 e 2).
- [x] CA-7: sem `git add -A`, sem cópia manual; publicação só pelo pipeline; evidências no BATCH-313.
- [ ] Operador confirma as 2 mensagens `[TESTE → test_user_validacao@testuser.com]` em `otavio@conn2flow.com`.
- [ ] Capa do módulo `admin-comunicacao` (c2f-module-visual-assets).
- [ ] Revisão técnica e homologação humana.

Detalhes: [BATCH-313](../implementation/BATCH-313.md). Evidências: `memory/validation/evidence-req304/`.

### Rodada de revisão (2026-11-23)

- [x] Revisão técnica consolidada em 2026-11-23 com parecer RECOMMEND-REVISION para o BATCH-313. [Parecer](../reviews/REVIEW-2026-11-23-BATCHES-313-314.md)
- [x] Pós-revisão: mutações exigem POST e CSRF. Lab confirmou GET 405, POST sem token 403 e recusa ao perfil consumidores.
- [x] Pós-revisão: reservas HTTP/worker compartilham trava MySQL, revalidam vencimento e preservam a tentativa vigente. Sonda no Lab com duas conexões e testes de regressão verdes.
- [x] Pós-revisão: REQ-203 verde com 40 vínculos. CSS de Comunicação pt-br/en com assinatura atual e zero classes descobertas. [Evidência](evidence-req304/pos-revisao-css-audit.json)

## BATCH-311 — REQ-302

- [x] Altura medida do iframe, atualização dinâmica e dropdown com altura independente do offset.
- [x] Offset no fluxo, em âncoras e no topo de elementos fixed/sticky. UI do editor excluída e HTML de autoria preservado.
- [x] Minificados e token do dashboard atualizados. Vitest 721/721 e PHPUnit do layout administrativo 15/15.
- [x] Chromium autenticado na home e em rota sem elementos fixos com os novos minificados entregues pelo Playwright. POST de salvamento conferido antes do envio.
- [x] Publicação por SSH informada pelo operador. Minificados confirmados por hash HTTP e Chromium autenticado sem erros JavaScript. [BATCH-311](../implementation/BATCH-311.md)
- [ ] Conferência da persistência em banco após um salvamento efetivo.

## BATCH-310 — REQ-301

- [x] **completed / merged-to-main** (2026-11-24): REQ-301 integrada na `main` em ordem 303 -> 304 -> 301 -> 305 e publicada com `git push origin main`; consolidacao homologada pelo Engenheiro Chefe Humano.

- [x] `mercadopago.php`: Bearer, idempotência em POST, cartão/Pix/Boleto, consulta, reembolso total/parcial, HMAC `x-signature` pelo manifesto oficial (inclusive notificação só por query) e status canônicos.
- [x] `pagamentos-gateways.php`: drivers stripe/mercadopago/paypal + extensão por filtro; ordem prioridade → padrão → id com fallback sem a coluna; capacidades (Stripe BR sem parcelas, MP até 12, PayPal configurável).
- [x] Fachada com prova de posse (valor, moeda, referência) e recusa de parcelas acima da capacidade antes de chamar o provedor.
- [x] Envelope canônico: gateway escolhido pela assinatura, estado do MP lido por GET autenticado, configuração global restaurada.
- [x] `plataforma-gateways.php`: rotas `/_gateways/[modulo/]mercadopago/{webhook|return|cancel}`, `canonical` em Stripe/PayPal/universal com campos legados intactos.
- [x] PHPUnit 22/22 novos (Windows + lab); suíte completa sem falha nova (21 CRLF preexistentes); Vitest 716/716.
- [x] Smoke real somente leitura no sandbox do Mercado Pago (conexão 200, 404 mapeado, token fora do log).
- [ ] Revisão do Macro-Arquiteto (topologia dupla).
- [ ] Cadastro do webhook no painel do Mercado Pago e assinatura secreta (operador).
- [ ] Homologação humana.

## BATCH-308 / BATCH-309 — REQ-300

- [x] Tokens `--c2fc-acao*` sem mudança visual no núcleo (equivalência com os padrões); projeto troca a cor só redefinindo tokens (lumix).
- [x] Diálogo aberto de dentro de `<dialog>` modal fica dentro dele e clicável (Vitest + Lab).
- [x] `project-controles-layouts` inclui a biblioteca; `.c2f-painel-pagina` com largura/respiro por variável na `equipe`.
- [~] `project-paginas-layout` funciona, mas com sidecar o CSS da página vence as responsivas de layout Tailwind (barra do photon-admin): limite documentado.
- [x] Sem `confirm()` nativo direto no núcleo; `confirmar` em forma objeto.
- [x] Select AJAX híbrido (lista inicial, resposta atrasada descartada, parâmetros, 300 ms) e calendário de vagas com testes.
- [x] Vitest 716/716; PHPUnit sem falha nova (23 preexistentes no Windows).
- [ ] Homologação humana e release.

## BATCH-307 — REQ-299

- [x] Titular edita nome, e-mail/login e perfil; redefinição de senha com hash compatível e sessões web encerradas.
- [x] Exclusão física confirmada remove o membro e libera a cota; operações de outra equipe/perfil alheio recusadas.
- [x] Abas Membros/Perfis com indicador inferior verde e hover, sem scroll vertical; screenshot e métricas em 1280/390 px.
- [x] Cancelamento/suspensão/vencimento do titular bloqueiam sessão aberta do membro com orientação; reativação devolve acesso.
- [x] Banco sem subscriptions, conta própria e conta sem assinatura preservados; verificação sem chamadas ao gateway.
- [x] SQLite e código real: hierarquia 67 testes, permissões/rotas 22, RBAC/derivados sem regressões; suíte completa com 21 falhas CRLF do BATCH-306, nenhuma nova.
- [x] Vitest 700/700; E2E 17/17, incluindo GET 405, POST sem CSRF 403, Escape na confirmação e remoção das fixtures.
- [x] Pipeline nativo do Core, banco, CSS e dist no Lab local, sequencial e com trava do destino; fontes concorrentes do lumix preservadas.
- [x] Auto-revisão solo, arquivos específicos e evidências persistidas em [BATCH-307](../implementation/BATCH-307.md) / [results.json](req299-evidence/results.json).
- [ ] Homologação humana.

Capturas examinadas: [abas desktop](req299-evidence/1280-membros.png), [abas mobile](req299-evidence/390-membros.png), [perfis mobile](req299-evidence/390-perfis.png), [edição](req299-evidence/editar-membro.png), [senha](req299-evidence/redefinir-senha.png), [confirmação](req299-evidence/excluir-confirmacao.png), [bloqueio](req299-evidence/bloqueio-cancelled.png).

Roteiro reproduzível: reservar a trava nativa de `snapphoton-local`; `node memory/validation/req299-lab.cjs prepare`; `node memory/validation/req299-browser.cjs`. O E2E sempre remove fixtures no finally. Snapshot pré/pós: `node memory/validation/req299-lab.cjs snapshot`. Cookies ficam em `temp/req299` e não integram o Git.

---

## BATCH-305 — REQ-297

- [x] `id_usuarios_pai` indexada, com FK `RESTRICT`; migração aplicada em MariaDB a partir de core defasado.
- [x] `usuario_organizacao_id()` documentada e testada, com retrocompatibilidade para conta própria e banco sem a coluna.
- [x] Cota `max_sub_users` no cadastro e na ativação, inclusive recusa do servidor acima do limite.
- [x] Bloqueio por titular inativo em sessão web, login e API; acesso volta sozinho com o titular reativado.
- [x] Aba Equipe em Tailwind, pt-br e en, sem erro de JavaScript e sem rolagem em 390 px.
- [x] PHPUnit 1.947 sem falhas, 34 casos novos e 4 mutantes reprovados; Vitest 700/700; navegador 23/23 no Lab.
- [x] Rodada 3: chave de sub-usuários, módulo Equipe, perfis da conta só com o que o titular tem e perda em cascata; PHPUnit 1.972, 5 mutantes reprovados, navegador 30/30 no `snapphoton.local`.
- [x] Rodada 3: dados compartilhados no Photon (paciente do titular visto pelo membro e vice-versa) com plano herdado.
- [x] Autoria clínica no Photon por usuário: 14/14 com consulta ao banco clínico; backend 822/822 e PHP do `lumix` 27/27.
- [ ] Token pessoal bloqueado em execução real (hoje, teste de fonte) e migrações em MySQL 8.
- [ ] Atualização do core no Dev (`snapphoton-dev`): será por release e painel (decisão de 2026-10-30), depois da homologação.
- [ ] Homologação humana.

Relatório: [BATCH-305](../implementation/BATCH-305.md).

---

## BATCH-304 — REQ-296

- [x] Fixture de upload substituída por PHP inofensivo, preservando as sete rejeições por extensão.
- [x] PHPUnit no Windows: **OK (8 tests, 46 assertions)**, saída 0.
- [x] `gestor/bibliotecas/arquivo.php` sem alterações; `git diff --check` sem erros.
- [x] Defender: log operacional acessível e habilitado; zero eventos 1116 desde o início do teste (2026-10-28 12:17:05 -03:00) na consulta após a execução.
- [x] Auto-revisão solo e commit pontual da fixture `8b077602`.
- [x] Homologação humana (merged to main).

Relatório: [BATCH-304](../implementation/BATCH-304.md).

---

## BATCH-297 — REQ-289

- [x] Causa: navegador servido por `dist/` publicado em 16/10 (Lab) e 15/10 (produção); Playwright confirmou o recarregamento.
- [x] `instalacao_dist_ressincronizar()` na atualização e no deploy; teste unitário; simulação sobre cópia no Lab (2) e na produção (59).
- [x] PHPUnit completo sem falhas novas.
- [ ] Release; aba de choques sem recarregar no Lab (Playwright) e `?v=` novo do `admin-atualizacoes`.
- [ ] Homologação humana.

Relatório: [BATCH-297](../implementation/BATCH-297.md).

---

## BATCH-296 — REQ-288

- [x] Causa medida: busca de outro idioma sem índice lendo todas as páginas (strace no Lab; 7.849 ms em produção).
- [x] Busca em dois passos pelo índice (26 ms em produção); lista de idiomas da página com `language IN`.
- [x] `Roteador404RapidoReq288Test`; PHPUnit completo sem falhas novas.
- [ ] Release; URL inexistente sem espera no Lab e na produção.
- [ ] Homologação humana.

Relatório: [BATCH-296](../implementation/BATCH-296.md).

---

## BATCH-295 — REQ-286

- [x] Artefatos de sistema e `config.php` do core sempre escritos; sobreposto de artefato com choque automático (testes).
- [x] Divergência nunca decidida vira choque; choque pendente não se repete; disco com a versão da camada de baixo é reescrito (testes).
- [x] CRLF não é edição; `db/.c2f-migrations-*` fora do manifesto (testes).
- [x] Superados saem sozinhos; lote passa pelo motor, pula o que não aceita e informa falhas (arnês SQLite).
- [x] Tela: pendentes por padrão, paginação, lote com confirmação, aviso de retirada; variáveis pt-br/en.
- [x] utf8mb4 na tabela de choques; INSERT que falha fica pendente e vai para o log.
- [x] PHPUnit 1.905 (2 falhas de ambiente), Vitest 700/700; simulação no Lab e na produção (só leitura).
- [x] Release 3.0.12 aplicada na produção (Engenheiro Chefe); formulário de contato ok.
- [x] Rodada 2: `.min.js` em dia com trava no `composer test`; aba de choques sem recarregar; `wait_timeout` no deploy pela API.
- [ ] Próxima release: aba de choques navegando sem recarregar e lote resolvendo os 115 pendentes da produção.
- [ ] Homologação humana.

Relatório: [BATCH-295](../implementation/BATCH-295.md).

---

## BATCH-294 — REQ-285

- [x] Causa do `Falha finalize` com dados reais: POST do finalize com HTTP 404 (página `admin-atualizacoes/` desativada pela retirada durante a etapa de banco).
- [x] Etapa de banco lê os dados entregues pelo core quando `db/data/` tem os do projeto; conferido contra a instalação real do Lab (274 páginas do core, sem o particionado).
- [x] Nada sai sem confirmação (DEC-136): registro e arquivo viram choque `retirado`; `--confirmar-retirada` remove direto. Testes novos verdes, incidente reproduzido em teste.
- [x] `finalize` com `atualizacoes_web_recursos()` e liberação da trava no fatal; tela mostra o HTTP das falhas.
- [x] Suítes do atualizador 234/4.783 verdes; PHPUnit completo só com as 2 falhas de ambiente do Windows (OpenSSL e CRLF do `api.php`); Vitest 700/700.
- [x] Lab reparado pelo dump do snapshot (1.069 status de volta, 3.568 linhas reinseridas, manifesto de recursos do core regravado); painel responde de novo.
- [x] Release 3.0.10 e atualização do Lab pelo painel concluindo o `finalize` (critério 2 da REQ-285), relatada pelo Engenheiro Chefe.
- [x] Rodada 2: deploy de projeto com HTTP 500 (fatal de memória no registro de 298 choques). Registro em fluxo e antes do manifesto, 1 GB na etapa de arquivos, zip enviado fora da entrega; 3 testes novos; manifesto do projeto no Lab restaurado.
- [x] Release 3.0.11 e `project:deploy conn2flow-site-local` sem erro (Engenheiro Chefe).
- [x] Rodada 3: falsos positivos do Lab saneados com aprovação (2 do core sobrescritos, 1.367 superados, 316 do projeto entregues no deploy); selo em 3.0.11, `api-crud` registrado, projeto 1.443/1.443 e core idênticos às entregas.
- [ ] Produção: release 3.0.11 e deploy do projeto (Engenheiro Chefe).
- [ ] Homologação humana.

Relatório: [BATCH-294](../implementation/BATCH-294.md).

---

## BATCH-292 — REQ-283 (Fase 1)

- [x] Motor responde às sete rotas para módulo com `api.crud`; sem `api.crud` ou inativo, 404 como antes.
- [x] PAT e OAuth pelo `api_authenticate`; escopo (read/write/mobile) e RBAC `gestor_acesso` em todas as rotas.
- [x] Envelope `status`, `message`, `data`, `timestamp`; códigos 200, 201, 400, 401, 403, 404, 405 e 409 exercitados.
- [x] `ApiCrudReq283Test` 13/13; PHPUnit completo 1.873 sem falhas (rodada intermitente registrada no lote).
- [x] Lab: `project:sync-core conn2flow-site-local --skip-css` saída 0, hashes conferidos; E2E HTTP 22/22; PATs revogados.
- [x] Revisão independente (tríade): [REV-001](../human-reviews/rev-001.md), **RECOMMEND-REVISION** em 2026-10-19. F1–F4 abertos: acesso base ao módulo, falhas de persistência, corrida de versão e mensagens sem i18n. Testes dirigidos 13/13; reproduções isoladas anexas à ficha.
- [x] Rodada 2 (Executor, 2026-10-19): F1–F4 corrigidos. `ApiCrudReq283Test` 20/20 (311 asserções, inclui RBAC com `gestor_acesso` real, falha de escrita, interleaving de versão e pt-br/en); PHPUnit completo 1.880, 0 falhas, 9 skips; [sondas r2](../human-reviews/evidence/req-283-probes-r2.jsonl) com saída 0.
- [ ] Rodada 2 no Lab: variáveis `api-crud-*` no banco e E2E HTTP repetido (não executado nesta rodada).
- [x] Nova revisão independente da rodada 2: [REV-002](../human-reviews/rev-002.md), **RECOMMEND-REVISION** por falta de validação integrada r2 (R2-V1). F1–F4 corrigidos no alcance isolado; Revisor executou CRUD 20/311 e módulos distribuídos 43/180 (testes/asserções), sondas r2 e getter real com 52 variáveis. DEC-135 aceita; G3/G4 preservados.
- [ ] Homologação humana.

Relatório: [BATCH-292](../implementation/BATCH-292.md).

---

## BATCH-285 — REQ-276

- [x] Falha do teste existente reproduzida antes da mudança.
- [x] Dois módulos usam confirmação padrão assíncrona; mensagem traduzida e salvamento normal preservados.
- [x] Cancelar não altera campo nem envia; confirmar envia uma vez, com token, também no fallback.
- [x] Vitest dirigido 23/23; completo 700/700 em 63 arquivos.
- [x] Versões dos módulos incrementadas; dois minificados e manifesto gerados oficialmente; sintaxe aprovada.
- [x] Auto-revisão e handoff com escopo e limites em [BATCH-285](../implementation/BATCH-285.md).
- [ ] Homologação humana.

Publicação pelo próximo agente. Aviso global de minificação em admin-categorias, fora do diff, registrado no lote.

---

## BATCH-282 — REQ-273

- [x] Tipo domain nos seis editores, variáveis pt-br/en e placeholder traduzido.
- [x] Widget renderiza text, autocapitalize=none, spellcheck=false e autocomplete=off.
- [x] Sanitização no input/change e submit; FQDN e limites de 63/253 caracteres.
- [x] PHP normaliza $_POST antes da validação/persistência e rejeita valores não escalares.
- [x] Prompts e mensagens de erro traduzidos; teste do campo restaurado no DOM.
- [x] PHPUnit completo via test:run: 1.795 testes, zero falhas, 5 skips e depreciações registradas.
- [x] Vitest completo: 686 aprovados; lint e diff sem erros.
- [x] Compilação oficial dos oito recursos e minificados dos dois scripts alterados.
- [x] Publicação no destino correto: project:update-all conn2flow-site-local saída 0; SQL, CSS e dist atualizados.
- [x] URL editar/form-pro-acceleration, adicionar e clonar com HTTP 200 e opção Domínio; widget preview com os atributos corretos; desktop/mobile sem overflow e zero pageerror.
- [ ] Persistência via UI e submissão AJAX real no ambiente publicado.
- [ ] Homologação humana.

Evidências e limitações: [BATCH-282](../implementation/BATCH-282.md).

---

## BATCH-280 — REQ-271

- [x] `pagamentos_com_trava()` em `gestor/bibliotecas/stripe.php`; `gestor/bibliotecas/pagamentos.php` removido com `git rm`.
- [x] Fixture REQ-265 carrega `gestor_incluir_biblioteca('stripe')`; `PaymentsReq265Test` OK.
- [x] PHPUnit completo no `lab`: 1.788 testes, 1 falha anterior e alheia (`MemoryDualReq266Test`, 41/45 skills).
- [x] Lab: `project:update-all conn2flow-site-local --skip-css` saída 0; `stripe.php` publicado define a função; sem novo fatal no `php-error.log`.
- [x] Sobra remota `bibliotecas/pagamentos.php` removida e `public_html/dist` em `755 admin:www-data` (via `ssh lab`).
- [x] Homologação assinada em 14/10/2026 pelo agente, por instrução expressa do Humano.

---

## BATCH-278 — REQ-269

- [x] `project:update-all <id> --skip-css`: saída 0 em 36 s no Lab, etapas 2, 4 e 7 puladas com aviso.
- [x] Sem a flag: pipeline completo (Tailwind e `css:rebuild`) em 40 s, saída 0.
- [x] `manager:update-all --skip-css` aceita a flag; falha nas etapas 3 e 4 por falta de Docker no host, igual sem a flag.
- [x] `PipelineSkipCssReq269Test` 6/6; `composer test` 1.788 testes saída 0; Vitest 664; `git diff --check` limpo.
- [ ] Homologação humana.

---

## BATCH-277 — REQ-268

- [x] Causa reproduzida: `existe('0')` verdadeiro abria páginas com `sem_permissao = 0`.
- [x] `gestor_pagina_sem_permissao()` no roteador e na leitura do `admin-paginas` e do `publisher-pages`; só as duas páginas de investidor tinham `0` no Lab.
- [x] `GestorPaginaSemPermissaoTest` + `GestorRoteadorErroTerminalTest`: 29 testes OK; Vitest 664 OK.
- [x] PHPUnit completo: 1.776 testes; 4 falhas anteriores e alheias registradas no [BATCH-277](../implementation/BATCH-277.md).
- [x] Lab: visitante 302 para login, administrador 200; editor de páginas com a caixa certa (evidências no BATCH-118 do site).
- [x] Arquivos de `contents/` de página restrita seguem abertos; no caso das apresentações de investidor, sem dado confidencial (conferido pelo Engenheiro Chefe).
- [ ] Homologação humana.

---

## BATCH-275 — REQ-266

- [x] Testes REQ-225/256 e SddSource priorizam memory/ com fallback sdd/; corpus real continua filtrado.
- [x] CLI seleciona a árvore do --repo e conserva aliases antigos; ai:archive-memory, memory:archive e memory:prune executados.
- [x] Arquivamento real com reparo de links em fixtures memory/, sdd/ e ambas; dry-run Core e boilerplate legado com exit 0.
- [x] Três contratos corrigidos na fonte canônica e propagados oficialmente aos cinco kits; ai:sync exige 44/44 e mostra ✔ Complete.
- [x] PHPUnit completo: 1.768 testes/20.735 asserções, exit 0; 4 skips e depreciações registrados. Teste adicional do catálogo: 5 testes/58 asserções no foco final.
- [x] Vitest: 60 arquivos/664 testes, exit 0; mensagens do Happy DOM registradas no lote.
- [x] Memória encontrada (38.451 bytes/252 linhas), exit 0 com alerta preventivo; README atualizado e git diff --check limpo.
- [x] Revisão própria e limites no [BATCH-275](../implementation/BATCH-275.md), incluindo a checagem adicional de links do Site e a fonte canônica local na matriz.
- [ ] Homologação humana global.

---

## BATCH-274 — REQ-265

- [x] Trava/transação e aliases financeiros; marca e logo resolvidos; falhas de webhook recebem 401/503.
- [x] Recursos sincronizados, 1.763 testes PHP e 664 JS aprovados; pipeline completo publicado no Lab.
- [x] Logo com CID e arquivo absoluto existente; telas com duas cobranças e histórico recuperado.
- [x] Nova arquitetura de eventos e unificação registradas em backlog, sem nova tabela nesta entrega.
- [x] Evidências e limites no [BATCH-274](../implementation/archive/original/BATCH-274.md); revisão e arquivos explícitos.
- [ ] Homologação humana global.

---

## BATCH-273 — REQ-264

- [x] Requisitos implementados e revisados, inclusive adendos humanos.
- [x] Compilação oficial, suítes PHP/JavaScript completas e publicação no Lab.
- [x] Navegador desktop/mobile, sem overflow/erros JS nos alvos.
- [x] Evidências, avisos herdados e limites registrados; arquivos específicos no commit.
- [ ] Homologação humana global.

Detalhes: [BATCH-273](../implementation/archive/original/BATCH-273.md).

---

## BATCH-272 — REQ-263

- [x] A busca da página pelo caminho usa `idx_paginas_language_caminho` e examina 1 linha (antes, 1.061).
- [x] Zero leitura de disco no banco por visita (antes, 4.356).
- [x] Primeiro byte logo após publicar: de 414 a 548 ms para 59 a 62 ms, nos dois ambientes de teste.
- [x] PHPUnit 1.757.
- [ ] Medição em produção depois de publicar; conferir a memória do banco lá.
- [ ] Homologação humana.

Detalhes: [BATCH-272](../implementation/archive/original/BATCH-272.md).

---

## BATCH-276 / REQ-267 — capas isométricas

- [x] WebP 1024x1024, 60.000–100.000 bytes; SHA-256 e bytes conferidos nos dois manifestos.
- [x] Compilação resources:sync e pipelines oficiais: saída 0.
- [x] HTTP/hash dos oito assets e seis cards autenticados sem fallback; 19/19 por ambiente; desktop/mobile sem overflow ou erro de console.
- [x] Distinção registrada: arquivos-api/interface não têm cards neste perfil, mas suas capas são servidas corretamente.
- [ ] Homologação humana.

Relatório: [BATCH-276](../implementation/BATCH-276.md). Evidências coordenadas no Core: memory/validation/req267-delivery.json.

[Archived history](<archive/compacted/VALIDATION-CHECKLIST-106a0e880f1d.md>)

## BATCH-367 — REQ-357 (modais `<dialog>`, `sdd.keep_menu`, `option-choice`)

- [x] Vitest 1013/1013; PHPUnit LF 2763 testes, 0 falhas; `assets:minify` 0 falhas; allowlist do Demo renovado (27).
- [x] `manager:update-all` em `conn2flow-site-local` e `conn2flow-site-distribuido-lab`: saída 0.
- [x] Chromium 1280/390 (`memory/validation/req357-lab.cjs`): 18/18, 0 `.ui.modal`, `<dialog>` aberto pelo caminho legado e fechado com Esc em 14/14 (inclui iframe distribuído).
- [ ] Homologação humana do editor visual, ImagePick, prompts de IA e galeria. Detalhes no [BATCH-367](../implementation/BATCH-367.md).

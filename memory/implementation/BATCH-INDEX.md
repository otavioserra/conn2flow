# Batch Index

Este arquivo controla o estado dos batches do `conn2flow` no modelo SDD.

## Status usados aqui

- `complete`: batch fechado e validado
- `ready-for-intake`: próximo slice reservado, aguardando intake humano classificado
- `in-progress`: implementação em andamento
- `blocked`: depende de decisão, requisito ou validação adicional

## Batches

| Batch | Status | Escopo | Alvo de validação | Observações |
| --- | --- | --- | --- | --- |
| BATCH-368 | pronto-para-homologacao-humana | REQ-358 · polimento pós-homologação Estações 1–2: URL limpa sem `/distribuido/` sem colisão, 1 só giro no iframe distribuído, conexão `utf8mb4` + migration de `atualizacoes_choques`, filtro Idioma `data-c2f-select`, etapa de sequência sem pulo (par da Site REQ-254) | [BATCH-368.md](BATCH-368.md) | Vitest 1024/1024; PHPUnit LF 2766, 0 falhas; `manager:update-all` nos dois Labs com saída 0; Chromium 1280/390 nos dois Labs. Branch `feat/req-358-polimento-distribuido-e-ui3`, push sem merge/release/produção. |
| BATCH-371 | awaiting-homologation | REQ-361 · UI 3.0 Onda 2: overlay duplo do distribuído sincronizado (BL-089 + A2/A3/M5), Lousa Transformer com 8 alças, rotação, snap e teclado (BL-087), empty states SVG `window.c2fVazio` e grade de Modelos/prévia (BL-088 Core) | [BATCH-371.md](BATCH-371.md) | Vitest 1147/1147 (REQ) e 1165/1165 (integração); revisão independente Opus sem bloqueantes; Chromium 1280/390 normal+reduce nos 2 Labs via `integ/req-358-361-lab`. Sem push. Aceite humano do passo da seta (I-3) pendente. |
| BATCH-370 | homologated | REQ-360 · UI 3.0 Motion Layer zero-dependência (tokens `--c2fc-*`, transições nativas em `<dialog>`/drawers/paleta/selects/toasts, indicador FLIP em abas/subnav, API `c2fControles.movimento` e métricas em `admin-cron`/`admin-comunicacao`) | [BATCH-370.md](BATCH-370.md) | Homologado em 2026-12-15. Vitest 1078/1078; PHPUnit 2764 (1 falha ambiental pré-existente em `gestor/temp/`); Chromium 1280/390 normal+reduce nos 2 Labs via `integ/req-358-360-lab`. Branch `feat/req-360-ui3-motion-layer` enviada ao `origin`. Overlay duplo no Excluir de Produtos no distribuído + follow-ups A2/A3/M5 registrados em `BL-089`. |
| BATCH-367 | pronto-para-homologacao-humana | REQ-357 · Bloco A da consolidação: modais compartilhados em `<dialog>` UI 3.0, `sdd.keep_menu` no `docs:build`, `option-choice` no widget `forms` | [BATCH-367.md](BATCH-367.md) | Dois subagentes Opus com partições disjuntas. Vitest 1013/1013; PHPUnit LF 2763 testes, 0 falhas; pipeline nos dois Labs com saída 0; Chromium 18/18 com 0 `.ui.modal`. Mesma worktree/branch, push na feature branch, sem release/produção. |
| BATCH-366 | pronto-para-homologacao-humana | REQ-356 · Bloco 6 Core: escopos de PAT (BL-074), catálogo de modelos de IA no `admin-ia` (BL-070) e servidor MCP `/_api/mcp/` (BL-073); par da Site `REQ-246` | [BATCH-366.md](BATCH-366.md) | Três revisões com ressalvas, todas corrigidas. Vitest 977/977; PHPUnit LF 2755 testes, 0 falhas; pipeline nos dois Labs; Chromium 1280/390 sem erros; teste real do MCP com PAT da UI. Várias decisões humanas. Mesma worktree/branch, sem push/release/produção. |
| BATCH-365 | pronto-para-homologacao-humana | REQ-355 · Bloco 4 Core: banco em subprocesso e TLS estrito (4A), indexação/logo/APP_ENV no `admin-environment` (4B), EMAIL_SECURE, cron e POST truncado (4C) | [BATCH-365.md](BATCH-365.md) | Três revisões reprovaram na 1ª rodada e aprovaram após correção. Vitest 961/961; PHPUnit LF 2668 testes, 0 falhas; pipeline nos dois Labs com saída 0; Chromium a preencher. Várias pendências humanas. Mesma worktree/branch, sem push/release/produção. |
| BATCH-361 | pronto-para-homologacao-humana | REQ-351 · diagnóstico da lentidão do pipeline do CLI e cronômetro por etapa (`StageTimer`) | [BATCH-361.md](BATCH-361.md) | Revisão aprovada. Gargalos: compilação de recursos a frio (1 min 26 s) e `project:deploy` a frio (6 min 58 s, etapa opaca). [Diagnóstico](../raw/active/req351/diagnostico.md). Mesma worktree/branch, sem push. |
| BATCH-364 | pronto-para-homologacao-humana | REQ-354 · Bloco 1 Core: C-AUTH-004, C-TLS-001, RBAC `admin-comunicacao`, BL-059, iframe distribuído (BL-071 URL no pai, BL-067 reentrada, BL-058/062/063/069), par da Site `REQ-244` | [BATCH-364.md](BATCH-364.md) | Revisão Opus aprovou com ajustes (2 altos corrigidos). Vitest 949/949; PHPUnit LF 2547 testes, 0 falhas; pipeline nos dois Labs com saída 0; Chromium 1280/390 (BL-067 corrigido após falha). 5 decisões humanas pendentes. Mesma worktree/branch, sem push/release/produção. |
| BATCH-363 | implemented-pending-review | REQ-353 · auditoria de segurança (37 achados) e hardening do Core, par da Site `REQ-243` | [BATCH-363.md](BATCH-363.md) | 4 críticos e os altos de XSS/CSRF corrigidos; 3 mudanças amarelas com interruptor no `.env`; zona vermelha pendente. Vitest 926/926; PHPUnit 29 falhas conhecidas + 2 novas corrigidas (suíte completa não repetida). Worktree `conn2flow-req352`, sem push/release/produção. [Relatório](../reports/SECURITY-AUDIT-CORE-REQ353.md). |
| BATCH-362 | implemented-pending-review | REQ-352 · conformidade UI 3.0, escala tipográfica e nova navegação no Core, par da Site `REQ-242` | [BATCH-362.md](BATCH-362.md) | Motor UI 3.0, 37 módulos conformados, guarda permanente; Chromium 1280/390 com 48 medições sem erro nos dois Labs. Mesma worktree e branch do BATCH-363, sem push/release/produção. [Relatório](../reports/UI3-AUDIT-CORE-REQ352.md). |
| BATCH-360 | released-pending-review | REQ-350 · release `gestor-v3.1.9` a partir da `main` com a REQ-349 | [BATCH-360.md](BATCH-360.md) | PHPUnit LF 2.406 e Vitest 798 sem falhas antes da tag; allowlist do Demo corrigido (2 hashes da REQ-349). [`gestor-v3.1.9`](https://github.com/otavioserra/conn2flow/releases/tag/gestor-v3.1.9) Latest, CI 48986827010 verde, ZIP/SHA conferidos. Nenhum ambiente atualizado. |
| BATCH-359 | implemented-pending-review | REQ-349 · widget `forms` sequenciado (mesma página e páginas encadeadas), `omit_fields`/`submit_label` e filtro `perfil-usuario/oauth.usuario-novo` — par da Site REQ-209 | [BATCH-359.md](BATCH-359.md) | PHPUnit focado 59/59, completo sem falhas novas frente à `main`; Vitest 798/798; Lab Chromium aprovado no roteiro da Site REQ-209 (94/94). Sem release/produção. |
| BATCH-358 | implemented-pending-review | REQ-348 · Editar/Clonar de outro idioma via `record_lang` sem trocar o idioma do painel | [BATCH-358.md](BATCH-358.md) | PHPUnit LF 2.398 e Vitest 795 sem falhas; Lab Chromium 4/4 (admin-paginas, publisher-pages; 1280/390). Sem push/release/produção. |
| BATCH-357 | implemented-pending-review | REQ-347 · filtro global de idiomas nas listagens (porte do `4075ffcd`) | [BATCH-357.md](BATCH-357.md) | PHPUnit LF 2.392 e Vitest 793 sem falhas; Lab Chromium 4/4 (admin-paginas, publisher-pages; 1280/390). Sem push/release/produção. |
| BATCH-356 | released-pending-review | REQ-346 · páginas públicas no Central e release gestor-v3.1.7 | [BATCH-356.md](BATCH-356.md) | PHPUnit LF 2.391 sem falhas; Lab anônimo 200/200/403, AJAX público 200; Latest, CI 48601704413 verde, ZIP/SHA conferidos. Produção intocada. |
| BATCH-355 | homologated | REQ-341 · `ai:archive-memory` v2 (recursivo, layout dual, catálogo temático, higiene de raw/) | [BATCH-355.md](BATCH-355.md) | Homologado em 2026-12-10. `MemoryDualReq266Test` em 49 skills, `ai:sync` 49/49 Complete, `--help` expõe v2 e `mdd doctor` `archive_memory_v2: true`. |
| BATCH-354 | implemented-pending-review | REQ-345 · recuperação cirúrgica de 107 datas do Transformamp e preservação de data_modificacao no Core | [BATCH-354.md](BATCH-354.md) | Backup protegido; overlay e 110 outras tabelas idênticos; três rotas HTTP 200 sem erros e ordenadas; PHPUnit Linux LF 2.382 testes, zero falhas. Sem push ou deploy do Core em produção. |

### Histórico arquivado (BATCH-353 e anteriores)

Resumo de 1 linha por batch; linhas completas em [archive/BATCH-INDEX-historico-ate-BATCH-352.md](archive/BATCH-INDEX-historico-ate-BATCH-352.md) (BATCH-353: homologado em 2026-12-09, release `gestor-v3.1.6`, em [BATCH-353.md](BATCH-353.md)).

| Batch | Status | Escopo | Relatório |
| --- | --- | --- | --- |
| BATCH-353 | homologated | REQ-344 · consolidação REQ-343, BL-063 (SERVER_NAME no runner SSH) e BL-072 (contexto do iframe distribuído); release `gestor-v3.1.6` | [BATCH-353.md](BATCH-353.md) |
| BATCH-352 | homologated | REQ-343 · troca do cartão de assinatura do Mercado Pago e leitura do cartão vigente | [BATCH-352.md](BATCH-352.md) |
| BATCH-348 | released | REQ-339 · seletor UI 3.0, backdrop e widget de idioma no iframe distribuído | [BATCH-348.md](BATCH-348.md) |
| BATCH-347 | implemented-pending-review | REQ-338 · links do iframe distribuído no domínio do pai, backdrop coordenado e iframe s... | [BATCH-347.md](BATCH-347.md) |
| BATCH-346 | implemented-pending-review | REQ-337 · scanner linear, `banco_query` fail-closed e payloads 4 MB/8 MB + gzip | [BATCH-346.md](BATCH-346.md) |
| BATCH-345 | implemented-pending-review | REQ-336 · conexão distribuída persistente por instalação | [BATCH-345.md](BATCH-345.md) |
| BATCH-344 | implemented-pending-review | REQ-335 · seletor de arquivos local no iframe distribuído | [BATCH-344.md](BATCH-344.md) |
| BATCH-343 | homologated | REQ-334 · iframe distribuído, Painel Premium e Arquivos | [BATCH-343.md](BATCH-343.md) |
| BATCH-342 | implemented-pending-review | Exportação e importação seletiva `.c2fdemo` com hooks (REQ-333) | [BATCH-342.md](BATCH-342.md) |
| BATCH-341 | implemented-pending-review | PHP-WASM, OPFS/IndexedDB, CDN e ponte assinada para `central-module` (REQ-332) | [BATCH-341.md](BATCH-341.md) |
| BATCH-340 | implemented-pending-review | Modo Demo efêmero, IndexedDB e barra Demo (REQ-331) | [BATCH-340.md](BATCH-340.md) |
| BATCH-339 | implemented-pending-review | Driver PDO SQLite, polyfills SQL e seed determinística do Demo (REQ-330) | [BATCH-339.md](BATCH-339.md) |
| BATCH-338 | implemented-pending-review | Integração da REQ-327 e da REQ-328 e release `gestor-v3.1.1` (REQ-329) | [BATCH-338.md](BATCH-338.md) |
| BATCH-337 | implemented-pending-review | Padronização UI 3.0 de `admin-environment` em PT-BR e EN (REQ-328) | [BATCH-337.md](BATCH-337.md) |
| BATCH-336 | implemented-pending-review | Parque de domínios, domínio primário, OAuth e adendo de segurança no Core (REQ-327) | [BATCH-336.md](BATCH-336.md) |
| BATCH-335 | implemented-pending-review | IP real (`ip_get` com proxy confiável) e método do login com selo 2FA nos cartões de se... | [BATCH-335.md](BATCH-335.md) |
| BATCH-334 | implemented-pending-review | Abas de login como botões segmentados, login social do iframe distribuído em popup e ca... | [BATCH-334.md](BATCH-334.md) |
| BATCH-333 | implemented-pending-review | Troca de idioma por ID, hreflang e slugs públicos EN (REQ-324) | [BATCH-333.md](BATCH-333.md) |
| BATCH-332 | implemented-pending-review | Exclusão de dados do usuário: página pública, autoatendimento, callback da Meta e hooks... | [BATCH-332.md](BATCH-332.md) |
| BATCH-331 | implemented-pending-review | Login Social: guias, Testar conexão, /signin/ com social primeiro e E-mail em /usuarios... | [BATCH-331.md](BATCH-331.md) |
| BATCH-330 | implemented-pending-review | Guias sociais, host OAuth, renovação distribuída e select com Editbar (REQ-321) | [BATCH-330.md](BATCH-330.md) |
| BATCH-329 | implemented-pending-review | Grupos de módulos, filtro e hooks em perfis e select em modais (REQ-320) | [BATCH-329.md](BATCH-329.md) |
| BATCH-328 | implemented-pending-review | Nomes dos grupos do menu na conta assinada do canal distribuído (REQ-319) | [BATCH-328.md](BATCH-328.md) |
| BATCH-327 | implemented-pending-review | Refinamentos de UX do iframe distribuído (REQ-318) | [BATCH-327.md](BATCH-327.md) |
| BATCH-326 | implemented-pending-review | Isolamento do acesso direto a módulos distribuídos no Central (REQ-317) | [BATCH-326.md](BATCH-326.md) |
| BATCH-325 | implemented-pending-review | Hooks de perfis, RBAC local, escopo delegado e fallback (REQ-316) | [BATCH-325.md](BATCH-325.md) |
| BATCH-324 | implemented-pending-homologation | Moldura universal, login e portal no iframe, menu e Dashboard dos módulos distribuídos ... | [BATCH-324.md](BATCH-324.md) |
| BATCH-323 | implemented-pending-homologation | Pipeline do Core com transporte SSH, Docker ativo ou API, `--target` e `--build-only` (... | [BATCH-323.md](BATCH-323.md) |
| BATCH-322 | implemented-pending-homologation | Editbar sem dupla compensação e herança transitiva de layouts Tailwind (REQ-313) | [BATCH-322.md](BATCH-322.md) |
| BATCH-321 | published-pending-homologation | Consolidação da REQ-310 na `main` e release Gestor 3.0.21 (REQ-312) | [BATCH-321.md](BATCH-321.md) |
| BATCH-319 | implemented-pending-review | Gestão visual de idiomas ativos no `admin-environment` (REQ-310) | [BATCH-319.md](BATCH-319.md) |
| BATCH-318 | published-pending-homologation | Consolidação da REQ-308 na `main` e release Gestor 3.0.20 (REQ-309) | [BATCH-318.md](BATCH-318.md) |
| BATCH-317 | released | UI 3.0: abas responsivas com seletor compacto no mobile, <dialog> modal que fecha ao cl... | [BATCH-317.md](BATCH-317.md) |
| BATCH-316 | published-pending-homologation | Consolidação da `main` e release Gestor 3.0.19 (REQ-307) | [BATCH-316.md](BATCH-316.md) |
| BATCH-315 | implemented-pending-review | Publicação completa de `dist/` via PHP e memória de abas UI 3.0 (REQ-306) | [BATCH-315.md](BATCH-315.md) |
| BATCH-314 | implemented-pending-review | Mercado Pago na Orders API v1: criação Cartão/Pix/Boleto em `POST /v1/orders`, consulta... | [BATCH-314.md](BATCH-314.md) |
| BATCH-313 | implemented-pending-review | Mensageria do Core: `MAIL_REDIRECT_TO` travado em produção, senha SMTP fora do log, Alt... | [BATCH-313.md](BATCH-313.md) |
| BATCH-312 | implemented-pending-review | Canonical no head, `og:image:*` do arquivo local, `og:url` = canonical e links privados... | [BATCH-312.md](BATCH-312.md) |
| BATCH-311 | complete | Editbar / Site Toolbar: medição dinâmica da altura real e deslocamento de layout + elem... | [BATCH-311.md](BATCH-311.md) |
| BATCH-310 | implemented-pending-review | `mercadopago.php`, contrato plug-and-play `pagamentos-gateways.php` e ponte canônica em... | [BATCH-310.md](BATCH-310.md) |
| BATCH-309 | implemented-pending-homologation | BL-049 confirmações, BL-048 select AJAX híbrido e BL-050 calendário de vagas (REQ-300) | [BATCH-309.md](BATCH-309.md) |
| BATCH-308 | implemented-pending-homologation | Tokens de ação no controles.css, diálogo em modal, controles/layout por projeto e conta... | [BATCH-308.md](BATCH-308.md) |
| BATCH-307 | implemented-pending-homologation | CRUD de membros, abas de equipe e bloqueio por assinatura do titular (REQ-299) | [BATCH-307.md](BATCH-307.md) |
| BATCH-306 | implemented-pending-review | Equipe com perfis em cartões, rota inicial do perfil sem laço, atalhos de layout por mó... | [BATCH-306.md](BATCH-306.md) |
| BATCH-305 | blocked | Usuários pai/filho, cota `max_sub_users`, bloqueio herdado do titular e aba Equipe (REQ... | [BATCH-305.md](BATCH-305.md) |
| BATCH-304 | implemented-pending-homologation | Fixture inofensiva de upload (REQ-296), sem alteração de produção | [BATCH-304.md](BATCH-304.md) |
| BATCH-303 | ready-for-intake | Docs de conceitos, guias, CLI, API e hooks na 3.0.14; termos SDD → MDD (REQ-295) | [req-295.md](../human-requests/req-295.md) |
| BATCH-302 | ready-for-intake | Docs de módulos na 3.0.14 com "Como usar" (REQ-294) | [req-294.md](../human-requests/req-294.md) |
| BATCH-301 | ready-for-intake | Docs de bibliotecas na 3.0.14, 35 pendentes e 7 ausentes (REQ-293) | [req-293.md](../human-requests/req-293.md) |
| BATCH-300 | implemented-pending-homologation | `/docs/mdd/` com 301 pela sincronização, What's New 3.0 e memórias de engenharia fora d... | [BATCH-300.md](BATCH-300.md) |
| BATCH-297 | implemented-pending-homologation | dist/ republicado a cada atualização e deploy: JS/CSS publicados não ficam mais congela... | [BATCH-297.md](BATCH-297.md) |
| BATCH-296 | implemented-pending-homologation | 404 sem espera: busca de outro idioma pelo índice (REQ-288) | [BATCH-296.md](BATCH-296.md) |
| BATCH-295 | implemented-pending-homologation | Choques sem falsos positivos: artefatos de sistema e `config.php` sempre escritos, dive... | [BATCH-295.md](BATCH-295.md) |
| BATCH-294 | implemented-pending-homologation | Atualização pelo painel parava no finalize: etapa de banco lia os dados do projeto e a ... | [BATCH-294.md](BATCH-294.md) |
| BATCH-293 | implemented-pending-homologation | Cache do Tailwind por recurso portável entre pastas/terminais, Data.json em LF, diff de... | [BATCH-293.md](BATCH-293.md) |
| BATCH-292 | implemented-pending-homologation | Exposição de CRUD via API RESTful para os módulos básicos do Core: Fase 1 Motor Canônic... | [BATCH-292.md](BATCH-292.md) |
| BATCH-291 | complete | Estabilização do teste assíncrono de XHR no global-csrf-refresh (REQ-282) | [BATCH-291.md](BATCH-291.md) |
| BATCH-290 | complete | Deploy SSH grava com o dono do destino também entrando como root (BL-033) (REQ-281) | [BATCH-290.md](BATCH-290.md) |
| BATCH-289 | complete | Trava da atualização pelo painel: dono morto via posix (open_basedir esconde o /proc) e... | [BATCH-289.md](BATCH-289.md) |
| BATCH-288 | implemented-pending-homologation | Sessão de banco da atualização com wait_timeout longo (MariaDB de produção a 10 s derru... | [BATCH-288.md](BATCH-288.md) |
| BATCH-287 | implemented-pending-homologation | Atualizador do core sempre entregue mesmo com manifesto desatualizado (a 3.0.5 preservo... | [BATCH-287.md](BATCH-287.md) |
| BATCH-286 | implemented-pending-homologation | Hotfix do atualizador pelo painel: erro fatal libera a trava, 1 GB nas etapas pesadas, ... | [BATCH-286.md](BATCH-286.md) |
| BATCH-285 | implemented-pending-homologation | Correção dos diálogos de regeneração de link privado que bloquearam o release 3.0.4 (RE... | [BATCH-285.md](BATCH-285.md) |
| BATCH-284 | implemented-pending-homologation | Visibilidade e link direto privado nas páginas (admin-paginas e publisher-pages); sem p... | [BATCH-284.md](BATCH-284.md) |
| BATCH-283 | implemented-pending-homologation | Passe de navegador confiável: navegar deslogado com o site restrito ligado; autorizar, ... | [BATCH-283.md](BATCH-283.md) |
| BATCH-282 | implemented-pending-runtime-validation | Campo domain no editor, widget e validação client/server (REQ-273) | [BATCH-282.md](BATCH-282.md) |
| BATCH-280 | complete | `pagamentos_com_trava` movida para `stripe.php` e `pagamentos.php` removido (REQ-271 / ... | [BATCH-280.md](BATCH-280.md) |
| BATCH-278 | ready-for-intake | Pipeline Ágil: Suporte a `--skip-css` em `project:update-all` (REQ-269) | [BATCH-278.md](BATCH-278.md) |
| BATCH-276 | ready-for-intake | Assets Isométricos de Capa para Dashboard Pages e Interface (REQ-267) | [BATCH-276.md](BATCH-276.md) |
| BATCH-278 | implemented-pending-homologation | `--skip-css` em `project:update-all` e `manager:update-all`, com repasse ao sync de cor... | [BATCH-278.md](BATCH-278.md) |
| BATCH-277 | implemented-pending-homologation | Página com `sem_permissao = 0` passa a exigir login: roteador, `admin-paginas` e `publi... | [BATCH-277.md](BATCH-277.md) |
| BATCH-275 | implemented-pending-homologation | Compatibilização MDD e Suporte Dual memory/ e sdd/ (REQ-266) | [BATCH-275.md](BATCH-275.md) |
| BATCH-259 | implemented-pending-homologation | Linha 3.1, fase 1 da lousa: objetos livres, esconder por largura, imagem de fundo e Goo... | [BATCH-259.md](archive/BATCH-259.md) |
| BATCH-260 | implemented-pending-homologation | Linha 3.1, fase 2 da lousa: lousa nomeada do sistema, duplicar e versões com restauraçã... | [BATCH-260.md](archive/BATCH-260.md) |
| BATCH-261 | implemented-pending-homologation | Linha 3.1, fase 3A da lousa: widget "Lousa" que renderiza uma lousa do sistema dentro d... | [BATCH-261.md](archive/BATCH-261.md) |
| BATCH-262 | implemented-pending-homologation | Linha 3.1, fase 3B da lousa: módulo "Páginas de Lousa" (`dashboard-pages`), com página ... | [BATCH-262.md](archive/BATCH-262.md) |
| BATCH-263 | implemented-pending-homologation | Linha 3.1: editor HTML e clonar no módulo "Páginas de Lousa" (REQ-254) | [BATCH-263.md](archive/BATCH-263.md) |
| BATCH-264 | implemented-pending-homologation | Linha 3.1: quatro modelos e modo IA nas "Páginas de Lousa" (REQ-255) | [BATCH-264.md](archive/BATCH-264.md) |
| BATCH-258 | implemented-pending-homologation | Widgets do Dashboard: link, formulário e navegação por script para fora do quadro; aba ... | [BATCH-258.md](archive/BATCH-258.md) |
| BATCH-257 | implemented-pending-homologation | Área de widgets com dois modos (grade e lousa de posição livre), widgets por linha, jan... | [BATCH-257.md](archive/BATCH-257.md) |
| BATCH-255 | complete | Fase B: consolidação Core/Site, documentação bilíngue e higiene SDD (REQ-246 / Site REQ... | [BATCH-255.md](archive/BATCH-255.md) |
| BATCH-256 | implemented-pending-homologation | Área de widgets do Dashboard: operações `widgets-administrar` e `widgets-visualizar`, l... | [BATCH-256.md](archive/BATCH-256.md) |
| BATCH-254 | implemented-pending-review | Atualização automática do sistema, com abas Manual e Automático no `admin-atualizacoes`... | [BATCH-254.md](archive/BATCH-254.md) |
| BATCH-252 | implemented-pending-homologation | Refinamentos visuais, usabilidade e controles do painel Tailwind, rodada 2 (REQ-243 / S... | [BATCH-252.md](archive/BATCH-252.md) |
| BATCH-253 | implemented-pending-homologation | Paridade de estilos e hidratação dos widgets do Dashboard (REQ-244 / Site REQ-109) | [BATCH-253.md](archive/BATCH-253.md) |
| BATCH-251 | implemented-pending-homologation | Refinamentos visuais, usabilidade e controles do painel Tailwind (REQ-242 / Site REQ-107) | [BATCH-251.md](archive/BATCH-251.md) |
| BATCH-248 | in-review | Refinamentos da auditoria humana Core/Site (REQ-239 / Site REQ-105) | [BATCH-248.md](archive/BATCH-248.md) |
| BATCH-249 | implemented-pending-homologation | Harmonização global do Design System Tailwind (REQ-240 / Site REQ-106), com adendos `ad... | [BATCH-249.md](archive/BATCH-249.md) |
| BATCH-000 a BATCH-017 | complete | Batches históricos arquivados | Ver arquivo histórico [batches-000-017.md](file:///c:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/sdd/implementation/archive/batches-000-017.md) |
| BATCH-018 a BATCH-053 | complete | Batches históricos arquivados | Ver arquivo histórico [batches-018-053.md](file:///c:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/sdd/implementation/archive/batches-018-053.md) |
| BATCH-054 a BATCH-093 | complete | Batches históricos arquivados | Ver arquivo histórico [batches-054-093.md](file:///c:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/sdd/implementation/archive/batches-054-093.md) |
| BATCH-094 a BATCH-178 | complete | Batches históricos arquivados | Ver arquivo histórico [batches-094-178.md](file:///c:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/sdd/implementation/archive/batches-094-178.md) |
| BATCH-179 | complete | Sincronização Automática da Tabela `hooks` no Pipeline de Deploy de Projeto (req-174) | [BATCH-179.md](archive/BATCH-179.md) |
| BATCH-180 | implemented-pending-homologation | Renovação Silenciosa de Token CSRF (Silent Refresh & Retry) e Recuperação Graciosa de S... | [BATCH-180.md](archive/BATCH-180.md) |
| BATCH-181 | complete | Snapshot e limpeza do legado do `ai-workspace` (req-176) | [BATCH-181.md](archive/BATCH-181.md) |
| BATCH-182 | complete | Contrato de documentação, `docs:audit`, `docs:extract` e piloto bilíngue (req-177) | [BATCH-182.md](archive/BATCH-182.md) |
| BATCH-183 | complete | Parser `docs:build` Markdown → recursos Tailwind (req-178) | [BATCH-183.md](archive/BATCH-183.md) |
| BATCH-184 | complete | Migração do acervo de docs — ondas 1 e 2 (req-179) | [BATCH-184.md](archive/BATCH-184.md) |
| BATCH-185 | complete | Documentação dos módulos do core — onda 3, segundo agente (req-180) | [BATCH-185.md](archive/BATCH-185.md) |
| BATCH-186 | complete | Docs do core — guias e referência de CLI e API, onda 4 (req-182) | [BATCH-186.md](archive/BATCH-186.md) |
| BATCH-187 | complete | Docs do core — conceitos, novidades e limpeza do legado, onda 5 (req-183) | [BATCH-187.md](archive/BATCH-187.md) |
| BATCH-188 | complete | Publicação do SDD do core e dono do pipeline das docs, onda 6 (req-184) | [BATCH-188.md](archive/BATCH-188.md) |
| BATCH-189 | complete | Ajustes de navegação e referência nas docs online (req-185) | [BATCH-189.md](archive/BATCH-189.md) |
| BATCH-190 | complete | Módulo `documentation` no conn2flow-site (req-186) | [BATCH-190.md](archive/BATCH-190.md) |
| BATCH-191 | complete | Correções simples da reescrita das docs e do deploy (req-187) | [BATCH-191.md](archive/BATCH-191.md) |
| BATCH-192 | complete | Ajustes das docs online, sitemap no deploy e exclusão de órfãs (req-188) | [BATCH-192.md](archive/BATCH-192.md) |
| BATCH-193 | complete | Segurança do `interface`: listagem sem SQL injection e excluir/status com CSRF (req-189) | [BATCH-193.md](archive/BATCH-193.md) |
| BATCH-194 | complete | Formulários do `interface` em Tailwind: inclusão, botões e exclusão (req-190) | [BATCH-194.md](archive/BATCH-194.md) |
| BATCH-195 | complete | Sitemap sem o fluxo de compra e deploy por API sem estouro de memória (req-191) | [BATCH-195.md](archive/BATCH-195.md) |
| BATCH-196 | complete | Cupom de desconto na criação de assinatura do Stripe (req-192) | [BATCH-196.md](archive/BATCH-196.md) |
| BATCH-198 | complete | Hotfix: migrações obsoletas no ambiente em execução (req-194) | [BATCH-198.md](archive/BATCH-198.md) |
| BATCH-199 | complete | Itens avulsos na primeira fatura da assinatura Stripe (req-195) | [BATCH-199.md](archive/BATCH-199.md) |
| BATCH-197 | completed | Ativação opcional de parcelamento no PaymentIntent Stripe (req-193) | [BATCH-197.md](archive/BATCH-197.md) |
| BATCH-200 | complete | Página inicial e layout por perfil (req-196) | [BATCH-200.md](archive/BATCH-200.md) |
| BATCH-201 | complete | Atualização segura, fase 1: trava de deploy, backup total, `db:check-migrations`, CLI/w... | [BATCH-201.md](archive/BATCH-201.md) |
| BATCH-202 | complete | Atualização segura, fase 2a: manifesto por camada, precedência e registro de choques (r... | [BATCH-202.md](archive/BATCH-202.md) |
| BATCH-203 | complete | Atualização segura, fase 2b: snapshot seletivo, verificação e rollback (req-198) | [BATCH-203.md](archive/BATCH-203.md) |
| BATCH-207 | complete | Atualização segura, fase 3c: exclusão declarativa de dados por dono (req-199) | [BATCH-207.md](archive/BATCH-207.md) |
| BATCH-209 | complete | Atualização do sistema por API em segundo plano, com opções, verificação e rollback; `c... | [BATCH-209.md](archive/BATCH-209.md) |
| BATCH-208 | complete | Recuperação de arquivos: inventário pelos manifestos e descida pelo motor de choques (r... | [BATCH-208.md](archive/BATCH-208.md) |
| BATCH-205 | complete | Atualização segura, fase 3a: motor de choques — decisão por arquivo no painel, na API e... | [BATCH-205.md](archive/BATCH-205.md) |
| BATCH-204 | complete | Atualização segura, fase 2c: snapshot, verificação e rollback no deploy por API; `c2f u... | [BATCH-204.md](archive/BATCH-204.md) |
| BATCH-210 | complete | Autoria 100% em resources (fim dos 8 arquivos estáticos em `gestor/db/data/`), contrato... | [BATCH-210.md](archive/BATCH-210.md) |
| BATCH-211 | complete | Segregação de Recursos Globais vs Multilíngues (sementes sem idioma na raiz de `gestor/... | [BATCH-211.md](archive/BATCH-211.md) |
| BATCH-212 | in-review | Layout por perfil 1:N, compilação e editor multi-layout, popup da página inicial e vers... | [BATCH-212.md](archive/BATCH-212.md) |
| BATCH-213 | in-review | README (en e pt-br) e descrição do GitHub: plataforma PHP e AMS (req-205) | [BATCH-213.md](archive/BATCH-213.md) |
| BATCH-214 | complete | Deploy de projeto depois da req-202/203: `insert_only` em chave natural e sementes do p... | [BATCH-214.md](archive/BATCH-214.md) |
| BATCH-215 | in-review | Docs: referência de funções em cartões com filtro e índice; docs atualizadas com a req-... | [BATCH-215.md](archive/BATCH-215.md) |
| BATCH-216 | in-review | Módulo `cookie-consent`: CRUD, modelos, modo de IA, widget e controlador público (req-208) | [BATCH-216.md](archive/BATCH-216.md) |
| BATCH-217 | in-review | Prévia de widgets no editor, toque na galeria e ícones (req-209) | [BATCH-217.md](archive/BATCH-217.md) |
| BATCH-218 | in-review | Tela de atualização no deploy, prévia de widgets completa e retirada do módulo de apres... | [BATCH-218.md](archive/BATCH-218.md) |
| BATCH-219 | in-review | Infraestrutura comum para módulos distribuídos (req-211; REQ-092 do site) | [BATCH-219.md](archive/BATCH-219.md) |
| BATCH-220 | in-review | Modal de edição do editor visual no documento Tailwind (req-212) | [BATCH-220.md](archive/BATCH-220.md) |
| BATCH-221 | in-review | Módulos distribuídos: melhorias da revisão (req-213; REQ-094 do site) | [BATCH-221.md](archive/BATCH-221.md) |
| BATCH-222 | in-review | Menus do painel com o módulo atual à vista; consentimento de cookies no servidor; apoio... | [BATCH-222.md](archive/BATCH-222.md) |
| BATCH-223 | in-review | Módulos distribuídos: rotina local pedida pelo Central, cópia de execução só quando con... | [BATCH-223.md](archive/BATCH-223.md) |
| BATCH-224 | in-review | Módulos distribuídos: catálogo local, estado da conta pelo canal e painel só de visuali... | [BATCH-224.md](archive/BATCH-224.md) |
| BATCH-225 | in-review | Módulos distribuídos: confirmação de origem e chave de sessão no canal (req-217; REQ-09... | [BATCH-225.md](archive/BATCH-225.md) |
| BATCH-226 | in-review | Módulos distribuídos: imagens do layout dentro do painel (req-218; REQ-099 do site) | [BATCH-226.md](archive/BATCH-226.md) |
| BATCH-227 | in-review | Painel em Tailwind: biblioteca de controles, diálogos, editor HTML e `admin-paginas` (r... | [BATCH-227.md](archive/BATCH-227.md) |
| BATCH-228 | in-review | Listagem do `interface` em Tailwind sem DataTables, piloto `modulos-grupos` (req-220, f... | [BATCH-228.md](archive/BATCH-228.md) |
| BATCH-229 | in-review | Módulos do editor, listagens e correções da revisão (req-219, fatia 6) | [BATCH-229.md](archive/BATCH-229.md) |
| BATCH-230 | in-review | Família publisher em Tailwind (req-221, fatia 6) | [BATCH-230.md](archive/BATCH-230.md) |
| BATCH-231 | in-progress | Menus, galerias, formulários e consentimento de cookies em Tailwind (req-222) | [req-222.md](../human-requests/archive/req-222.md) |
| BATCH-232 | in-progress | Módulos de administração em Tailwind (req-223) | [BATCH-232.md](archive/BATCH-232.md) |
| BATCH-233 | in-review | Usuários, perfis, módulos, operações e painel inicial em Tailwind (req-224) | [BATCH-233.md](archive/BATCH-233.md) |
| BATCH-234 | in-progress | Conferência final da UI Tailwind (req-225), preparação | [BATCH-234.md](archive/BATCH-234.md) |
| BATCH-235 | complete | Dashboard V3.0 — Grid Interativo P/M/G e Widgets (req-226) | [BATCH-235.md](archive/BATCH-235.md) |
| BATCH-236 | complete | Capas de módulos em WebP 1024x1024 isométrica 3D (req-227) | [BATCH-236.md](archive/BATCH-236.md) |
| BATCH-237 | complete | Topbar administrativa: perfil, idioma e favoritos por usuário (req-228) | [BATCH-237.md](archive/BATCH-237.md) |
| BATCH-238 | complete | Biblioteca de Estado e Acesso Controlado a Variáveis Globais (req-229) | [BATCH-238.md](archive/BATCH-238.md) |
| BATCH-239 | in-review | Integração Oficial da V3.0 e Rota Canônica das Capas (req-230) | [BATCH-239.md](archive/BATCH-239.md) |
| BATCH-241 | superseded | Refinamento da UI V3.0 — Dashboard, Widgets, Topbar e Largura do Painel (req-232) | [req-232.md](../human-requests/archive/req-232.md) |
| BATCH-242 | in-progress | Correção Estrutural da UI V3.0 — Widgets, Capas, Topbar e Largura Útil (req-233) | [BATCH-242.md](archive/BATCH-242.md) |
| BATCH-243 | complete | Fracionamento determinístico de tabelas JSON (req-234) | [BATCH-243.md](archive/BATCH-243.md) |
| BATCH-244 | complete | Estabilização Visual e Operacional do Dashboard V3.0 (req-235) | [BATCH-244.md](archive/BATCH-244.md) |

## Regra operacional

REQ-238: [BATCH-247](archive/BATCH-247.md), implemented-pending-homologation — TopBar/Sidebar, Dashboard V3.3 e conformidade dos 22 módulos Core/Site; 261 checks de navegador e pipeline Lab aprovados.

REQ-236: [BATCH-245](archive/BATCH-245.md), in-review — integração sequencial REQ-223/233/224, Dashboard V3.1 e homologação conjunta com o Site REQ-101.

Não abra um novo batch funcional sem atualizar este índice. Se o escopo mudar de forma normativa, registre primeiro a mudança em `sdd/change-requests/`.

REQ-237: [BATCH-246](archive/BATCH-246.md), in-review — consolidação das bases Core/Site, 33 novas capas isométricas, Dashboard V3.2 e conclusão Site REQ-100. Execução isolada nas worktrees `conn2flow-req237-exec` / `conn2flow-site-req237-exec`.


## BATCH-276 — REQ-267

[Relatório](BATCH-276.md). implemented-pending-homologation: capas WebP e manifestos validados; Lab 3.0/3.1, 19/19 verificações por ambiente.

[Archived history](<archive/compacted/BATCH-INDEX-ba2cc438b300.md>)

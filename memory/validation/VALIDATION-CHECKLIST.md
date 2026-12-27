# Validation Checklist

## Decisão de 2026-12-23 — homologação provisória

- [x] Lotes de Temas e REQ-372/386 marcados `homologated-pending-human-check`; REQ-367/371 `homologated` (2026-12-17).
- [x] REQ-390 passou à frente do Sistema.
- [ ] Conferência humana: [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md). As caixas de homologação dos lotes seguem abertas.

## BATCH-454 — REQ-444 — aguarda homologação

- [x] Regressão no Linux sem falhas: PHPUnit do Core 4560 de 4748 (188 pulados), MariaDB 351/351 e `CronProcessosReq442Test` 21/21, Vitest 2136 de 2138 (2 pulados).
- [x] Carga tolerante da biblioteca nas pontes: 14 de 14 testes falhavam antes; `ContasAssinaturaReq279Test` do Site voltou a passar sem edição.
- [x] Revisão independente: aprovada com ressalvas. A carga tolerante é posterior e não teve segunda revisão.
- [x] Publicado só no dev1 (Core `145f51297`), com backup restaurado antes; 5.093 de 5.093 arquivos iguais ao commit.
- [x] No dev1, perfil `consumidores` e visitante não leem a auditoria; encerrar uma sessão grava o evento, sem `recurso_id`.
- [ ] Abrir a tela `admin-auditoria` como administrador.
- [ ] Gerar um evento de cada classe (concessões, 2FA, sessões, PAT e configuração) e vê-lo na tela.
- [ ] Conferir a ausência de senhas, tokens e segredos nos eventos.
- [ ] Perfil sem o módulo não abre a tela.
- [ ] Tela em 1280 e 390 px, pt-br e en.
- [ ] Homologação humana.

[Relatório](../implementation/BATCH-454.md)

## BATCH-453 — REQ-443 — aguarda homologação

- [x] Medidor atualiza ao digitar nas três telas públicas (Vitest) e os textos chegam no idioma da página (HTTP, pt-br e en).
- [x] Testes novos falham com o código anterior; Vitest completo: 2.124 de 2.126 (2 pulados).
- [x] Hash de `assets/minify-manifest.json` atualizado em `cli/demo-wasm.allowlist`; `DemoWasmBundleTest` 10 de 10.
- [x] Regressão no Linux sem falhas e publicação no dev1 (`df1fd0e15`, `perfil-usuario` 1.9.1).
- [x] Revisão independente da onda (`c2f-persona-reviewer`): aprovado com ressalvas.
- [ ] Homologação humana.

[Relatório](../implementation/BATCH-453.md)

## BATCH-452 — REQ-442 — aguarda homologação

- [x] Regressão no Linux sem falhas: PHPUnit do Core 4511 de 4686 (175 pulados), MariaDB 346/346, Vitest 2126 de 2128 (2 pulados); Site sem falhas.
- [x] E2E no Windows: 103 de 107 passaram, 1 falha instável (`req385-convite.spec.js:145`) e 3 não rodados por causa dela; passaram na repetição.
- [x] Revisão independente: aprovada com ressalvas.
- [x] Publicado só no dev1 (Core `fba3b5d61`), com backup restaurado antes; 57 rotas com o mesmo status e título; 7 tarefas minutárias com `sucesso`.
- [ ] Provas no Lab que ficaram de fora: seção 8 do relatório.
- [ ] Homologação humana.

[Relatório](../implementation/BATCH-452.md)

## BATCH-451 — REQ-441 — aguarda homologação

- [x] Três commits do hotfix conferidos por conteúdo; nenhum código de produto faltava.
- [x] Testes novos falham sem as proteções e passam no código atual (E2E 28 de 28).
- [x] Regressão do Core no Linux sem falhas: PHPUnit 4451 de 4615 (164 pulados), MariaDB 325/325, Vitest 2120 de 2122 (2 pulados).
- [x] `demo-wasm.allowlist`: 1.532 entradas conferidas, nenhuma diferente.
- [x] Revisão independente: aprovada com ressalvas; B1, B2 e B3 corrigidos, B4 (poda da memória) a planejar. [REV-004](../human-reviews/rev-004.md).
- [ ] Homologação humana.

[Relatório](../implementation/BATCH-451.md)

## BATCH-450 — REQ-440 — aguarda homologação

- [x] Conflito de cascata provado em navegador no modo antigo e resolvido no consolidado.
- [x] Regressão no Linux sem falhas: PHPUnit do Core 4453 de 4615 (162 pulados), MariaDB 325/325, Vitest 2120 de 2122 (2 pulados).
- [x] Telas no Windows: 526 passaram, 10 pulados e 1 falhou (`req393-editor-html.spec.js:24`). Repetida 32 vezes no código final e 32 na base, sem falhar.
- [ ] Causa dessa falha: não provada.
- [x] Derivados sem perda e repetíveis; `build.py --check` em 0/0.
- [x] Publicação no dev1 com backup restaurado antes; 64 rotas com o mesmo status; 13 de 74 medições com diferença explicada.
- [x] Tempos com o código final: ganho só no `css:rebuild --todos`; a sincronização ficou cerca de 2 s mais lenta.
- [ ] Contraste do aviso no Original (BL-177): decisão humana.
- [ ] Provas com login no dev1: `login-profile`, `publisher-highlights`, painel sem o link do bundle e ciclo editar e publicar.
- [x] Revisão independente: aprovada, sem achado bloqueante, alto ou médio.
- [ ] Homologação humana.

[Relatório](../implementation/BATCH-450.md)

## BATCH-448 — REQ-438

- [x] Testes falham no código anterior e passam no corrigido.
- [x] Revisão independente aprovada na segunda passada.
- [x] Conferida no dev1.
- [ ] Homologação humana.

## BATCH-447 — REQ-437

- [x] Todas as pontas de entrada contidas; nenhum arquivo ou registro perdido.
- [x] Derivados gerados uma única vez; `build.py --check` em 0/0.
- [x] Regressão no Linux, MariaDB, Vitest e telas sem falha aberta.
- [x] Revisão independente aprovada na segunda passada.
- [x] Publicação no dev1 com backup restaurado antes; dados, rotas e telas conferidos.
- [x] Onda 9 unida, regressão completa no Linux e segunda publicação no dev1.
- [ ] Homologação humana.

## BATCH-440 — REQ-430

- [x] Contexto `site` separado do painel; `SITE_THEME_ENABLED` desligado por padrão.
- [x] Prévia assinada; CSP barra `fetch`, `beacon`, worker e formulário (E2E 9/9).
- [x] Disputa de gravação em MySQL e MariaDB: nenhuma gravação confirmada perdida.
- [x] Revisão independente aprovada (6 P3 e 2 observações P3 corrigidos).
- [x] Suítes completas: PHPUnit 3420 (0 falhas, 12 pulados), Vitest 1882, pytest 44, Playwright 467 de 477 (1 oscilação depois da correção).
- [x] Derivados e commits `19866cc03`, `940a9ff7b`, `a6e203472` (sem push).
- [x] 1º deploy no Lab v3.1 (código 0): 976 choques iguais; convivência com a barra do site provada.
- [x] P1 do CSS de página descartado corrigido e revisado.
- [x] 2º deploy no Lab v3.1 (autorizado, código 0): sem tema 49/49, grades 56/56, formulários 79/79, tema 222/222, barra e editor 15/15, demais 64/67 (rota inexistente).
- [ ] Salvar pelo editor, gravação e e-mail de formulários, outros navegadores, leitor de tela e 403 com usuário real.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-440.md)

## BATCH-446 — REQ-436

- [x] Teto de 600 KB, aviso de tema grande, logo no Escuro e versão estável dos alvos de IA.
- [x] Revisão independente aprovada.
- [x] Suítes completas, derivados e `cli/demo-wasm.allowlist`.
- [x] Publicação no Lab v3.1 (dois deploys; o allowlist mudou na correção).
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-446.md)

## BATCH-438 — REQ-428

- [x] Fonte `.woff2` local aceita em `@font-face`; endereço externo recusado.
- [x] Seletor no acesso público desligado por padrão; desligado, HTML idêntico e sem consulta.
- [x] PHPUnit ligado 274 OK; Playwright `req428` 10/10.
- [x] Achados da revisão (1 P1, 1 P2, 1 P3) corrigidos.
- [x] Reconferência da revisão aprovada; P3 visual no BL-153.
- [x] PHPUnit Linux 3336 testes, 0 falhas, 12 pulados; Vitest 1877 passam, 2 pulados; Playwright 47 passam, 2 pulados, 1 falha do próprio teste da onda corrigida e suítes afetadas repetidas verdes.
- [x] Lab v3.1 em 24/12 (código 0): fonte `.woff2` com 200 e ETag, acesso público sem piscar e sem vazar a conta.
- [ ] Login com senha e segundo fator no Lab.
- [ ] Causa de duas falhas isoladas (`req399-servidor` e `req429`, depois 5 de 5).
- [ ] Captcha real, OAuth até o provedor, HTTPS, subpasta no navegador, Firefox, Safari e leitor de tela.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-438.md)

## BATCH-439 — REQ-429

- [x] Escala de texto e contraste por usuário, só no painel.
- [x] PHPUnit ligado 472 (1 pulado); Playwright `req429` 4/4.
- [x] Revisão independente aprovada (2 P2 e 5 P3 tratados).
- [x] Suítes completas e Lab v3.1: quatro temas, 4 telas, 2 larguras.
- [ ] Gerador de derivados uma única vez: rodou 3 (desvio registrado).
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-439.md)

## BATCH-437 — REQ-427

- [x] `.env` desligado: HTML idêntico e nenhuma consulta, mesmo com configuração no banco.
- [x] Quatro temas do Core com a fonte de antes em todos os elementos (Chromium).
- [x] Fonte do `<body>` com e sem a barra do site: tema que a define a recebe; os demais ficam idênticos (Chromium).
- [x] Nome, CSS, situação e versão do registro alterados no banco sobrevivem à publicação do projeto e do Core (SQLite, compilador e atualizador reais).
- [x] Limite de 150 KB e endereço de emergência com teste; Vitest 1853 sem falhas; PHPUnit completo com 2 falhas, ambas por derivados ainda não gerados.
- [ ] Derivados regenerados, bateria Linux, MySQL/MariaDB e Playwright.
- [ ] Conferência das correções da revisão independente e do Lab v3.1.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-437.md)

## BATCH-435 — REQ-425

- [x] Causa reproduzida: o SQLite recusava `ON DUPLICATE KEY UPDATE`; tradução em `banco-sqlite.php`.
- [x] Testes novos falham antes e passam depois; 86 arquivos PHPUnit ligados a banco, 1119 testes, 0 falhas e 15 pulados.
- [x] `demo-wasm.spec.js` 2 de 2, em cópia com o hash novo na allowlist; testes novos passam no Lab com SQLite 3.37.2.
- [x] MySQL 8.0.46 temporário: grava; `Req399PreferenciaBancoRealTest` passa.
- [ ] MariaDB com a versão final da tradução (não passa por ela; execução anterior sem log).
- [x] Revisão independente aprovada, ressalvas fechadas.
- [x] Allowlist atualizada (`2aeae34d6`).
- [x] Pipeline no v3.1: `8ada540ac` e 2ª publicação em `26f9f0a0b`, código 0.
- [x] Bateria final em `26f9f0a0b`: PHPUnit 3253 (12 pulados), Playwright 397 (14 pulados), Vitest 1824 (2 pulados), 0 falhas. CI não executada.
- Conferência no Lab: sem efeito visível no v3.1 (MySQL).
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-435.md)

## BATCH-434 — REQ-424

- [x] 403 em `widget-render` reproduzido e corrigido: 0 de 240 cartões em erro no Chromium nos cenários medidos (ambiente descartável).
- [x] Troca de idioma entre abas reproduzida e corrigida; data trocada não se reproduziu.
- [x] CSRF: token vencido, alheio ou vazio segue 403, sem alterar linha.
- [x] Vitest completo: 1819 passam e 2 pulados.
- [x] Revisão independente aprovada com ressalvas.
- [x] Ajuste final da revisão, nos commits `893d40695` e `16857bf88`; revisão final aprovada.
- [x] Allowlist, `asset-versions.json` e `demo-wasm.spec.js`.
- [x] Pipeline no v3.1: `8ada540ac` e 2ª publicação em `26f9f0a0b`, código 0.
- [x] Bateria final em `26f9f0a0b`: PHPUnit 3253 (12 pulados), Playwright 397 (14 pulados), Vitest 1824 (2 pulados), 0 falhas. CI não executada.
- [x] 1ª conferência no Lab (`8ada540ac`): idioma e `fetch` aprovados; XHR/jQuery reprovado e corrigido.
- [x] Reconferência em `26f9f0a0b`: aprovada com a conta de ensaio; telas de administrador ficam com o humano.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-434.md)

## BATCH-433 — REQ-423

- [x] A 393 px, excesso de 37 px reproduzido e causa medida; 240 medidas sem falha depois (126 antes).
- [x] 72 capturas a 768 e 1280 px idênticas antes e depois.
- [x] Vitest relacionado 723 e 2 pulados; PHPUnit relacionado 581 OK; E2E relacionados 186 e 3 pulados.
- [x] Revisão independente aprovada.
- [x] Allowlist atualizada (`2aeae34d6`).
- [x] Pipeline no v3.1: `8ada540ac` e 2ª publicação em `26f9f0a0b`, código 0.
- [x] Bateria final em `26f9f0a0b`: PHPUnit 3253 (12 pulados), Playwright 397 (14 pulados), Vitest 1824 (2 pulados), 0 falhas. CI não executada.
- [x] Conferência no Lab (`8ada540ac`): 190 medições, 0 rolagem e 0 botão cortado.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-433.md)

## BATCH-411 e BATCH-400 — REQ-401, REQ-390 e consolidação pré-release

- [x] 367/371/372 e 386 integrados sobre `a08043556`; revisão do Bloco 3 reprovou, correção feita e aprovada.
- [x] REQ-401: três módulos provados no Lab v3.1; validação do servidor sem mudança.
- [x] REQ-390: investigação e proposta, sem mudança de produto; revisão independente aprovada.
- [x] Pipeline único no v3.1 em `b6fb233b1` com código 0.
- [ ] `conn2flow.local` e `distribuido-conn2flow.local`: não publicados.
- [ ] Bateria Linux completa em `5839982ea` com código 0: PHPUnit 3214 sem falha (12 pulados); Playwright 376 sem falha (5 pulados); Vitest 1813 com 1 falha na rodada completa (limite de 5 s por disputa de CPU, código 1) e 0 falhas sozinho (2 pulados). CI não executada.
- [ ] Homologação formal, decisões da REQ-390 e push na `main`.

[BATCH-411](../implementation/BATCH-411.md) · [BATCH-400](../implementation/BATCH-400.md) · [nota](../reports/consolidacao-pre-release-core-2026-12-23.md)

## BATCH-430 — REQ-420

- [x] Foco do campo no Claro de 2,04 para 3,22; lateral do tema fictício de 1,32 para 10,56.
- [x] Tema sem os papéis opcionais mantém os contornos; `req420` 4 passam; `req373` 56 passam e 2 pulados.
- [x] Revisão independente aprovada com ressalva, corrigida.
- [x] Pipeline único com código 0; `light` v2 publicado.
- [x] Lab: foco no Claro e no menu lateral sem defeito.
- [x] Bateria Linux em `509ca3f4c` (detalhe no BATCH-426).
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-430.md)

## BATCH-429 — REQ-419

- [x] Janela `?paginaIframe=sim` segue o tema só com adesão do layout original; `req419` 11 de 11.
- [x] PHPUnit: unidade 5 testes e roteador 4; ordem da cascata reprova sem o `array_merge`.
- [x] Revisão independente aprovada, sem bloqueante.
- [x] Pipeline único com código 0.
- [x] Lab: janela de imagens sem defeito (1440 e 393 px).
- [ ] Lab: modal de imagem do próprio Dashboard.
- [x] Bateria Linux em `509ca3f4c` (detalhe no BATCH-426).
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-429.md)

## BATCH-428 — REQ-418

- [x] Cartão com imagem e sem cor no Escuro como no Original; título de cor clara de 1,01 para 14,33.
- [x] Original, Claro e Clássico com capturas de 1440 px idênticas; `req418` 3 passam.
- [x] Revisão independente aprovada com ressalva, corrigida.
- [x] Pipeline único com código 0.
- [x] Lab: cartão conferido com lousa montada no navegador (conta sem permissão de widgets).
- [x] Bateria Linux em `509ca3f4c` (detalhe no BATCH-426).
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-428.md)

## BATCH-427 — REQ-417

- [x] `.c2f-select` em hover no Escuro de 1,67 para 9,97; regra de autoria no guia.
- [x] Revisão independente aprovada com ressalva, corrigida.
- [x] Pipeline único com código 0.
- [x] Lab: janela de imagens sem defeito; contraste em hover medido só localmente.
- [x] Bateria Linux em `509ca3f4c` (detalhe no BATCH-426).
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-427.md)

## BATCH-426 — REQ-416

- [x] Menus, quatro painéis e moldura da Editbar no Escuro: pior texto de 2,56 para 7,77; borda de campo de até 1,48 para 4,51.
- [x] Original e recurso desligado idênticos ao HEAD em 20 comparações de imagem; visitante não recebe nada.
- [x] Revisão independente aprovada com ressalvas, corrigidas; foco pelo teclado 7,77 ou mais.
- [x] Releitura das correções: aprovada em 2026-12-23 (416 a 420 liberadas para o pipeline).
- [x] Pipeline único com código 0; allowlist sem divergência e sentinela renovada.
- [x] Lab: menus, 4 painéis, moldura e reabertura sem defeito.
- [ ] Lab: salvar pela Editbar (provado só localmente).
- [x] Bateria Linux em `509ca3f4c`: PHPUnit 3.099 sem falha (8 pulados), Vitest 1.658 e 2 pulados, E2E 339 passam, 3 falham e 6 pulados.
- [x] As 3 falhas tratadas: 1 corrigida em `8c436c46d` (rechecada no Windows) e 2 do leitor de PDF iguais na base.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-426.md)

## BATCH-425 — REQ-415

- [x] Causa apurada: cinco migrations fora da allowlist do Demo (`4efe8b7a1`).
- [x] Linux 8 de 8 e Windows 5 de 5; atualização real de 114 para 119 migrations 3 de 3.
- [x] Playwright completo no Linux (22.04): 323 passam, 2 falham sem relação com a mudança e 9 pulados.
- [x] Revisão independente aprovada.
- [x] Bateria Linux em `509ca3f4c`: `demo-wasm` 1 de 1.
- Pipeline e Lab: não se aplicam ao pacote do Demo (pipeline da fila no BATCH-426).
- [ ] CI em Ubuntu 24.04.
- [ ] Homologação formal.

[Relatório](../implementation/BATCH-425.md)

## Histórico arquivado

Itens em aberto continuam pendentes; o arquivamento não homologa.

| Lote | Primeiro item | Em aberto | Link |
| --- | --- | --- | --- |
| BATCH-410 — REQ-400 | Tema Escuro com contraste mínimo na folha: texto 5,40:1, campo 4,10:1 e foco 7,81:1. | 3 | [ver](archive/validation-408-410.md#batch-410--req-400) |
| BATCH-409 — REQ-399 | 112 pares da folha do Claro sem contraste abaixo do limite; foco reforçado após a revisão. | 2 | [ver](archive/validation-408-410.md#batch-409--req-399) |
| BATCH-408 — REQ-398 | Nomes acessíveis, estado anunciado e cores de reserva sem `color-mix`. | 2 | [ver](archive/validation-408-410.md#batch-408--req-398) |
| BATCH-407 — REQ-397 | Verificador de identidade de tela e guarda de rede com controles negativos; revisão indepe... | 2 | [ver](archive/validation-407.md#batch-407--req-397) |
| BATCH-406 — REQ-396 | Nome, foco, Tab preso e retorno nos avisos e diálogos; exclusão começa em Cancelar. | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-406--req-396) |
| BATCH-405 — REQ-395 | Moldura segue o tema só dentro de `data-c2f-area-tema`; `"nao"` protege no próprio... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-405--req-395) |
| BATCH-404 — REQ-394 | Aviso de manutenção no Clássico e em tema de projeto; título 10,98:1, texto 5,52:1 e... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-404--req-394) |
| BATCH-403 — REQ-393 | Tema só nos contêineres do editor; HTML e CSS salvos iguais byte a byte em qualquer tema. | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-403--req-393) |
| BATCH-402 — REQ-392 | Matriz única: 113 rotas, 4 fora de escopo, 109 em escopo; 104 com execução no Lab, 1... | 3 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-402--req-392) |
| BATCH-399 — REQ-389 | Original e flag desligada: 0 diferença no Lab (202 coletas pt-br, 99 rotas en) e em... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-399--req-389) |
| BATCH-398 — REQ-388 | Galeria só local (`tests/Fixtures/req388/`), com HTML, CSS e JS lidos do Core; nenhuma... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-398--req-388) |
| BATCH-397 — REQ-387 | Ferramenta só lê: `gestor/` sem mudança antes e depois; recusa gravar em `gestor/` e... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-397--req-387) |
| BATCH-383 — REQ-373 | `main` × flag desligada: 0 diferença visual em 39 páginas do Core, 35 telas de projeto... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-383--req-373) |
| BATCH-371 — REQ-361 | Overlay do Excluir no distribuído: sombra única, fade casado, sem faixa nem fresta... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-371--req-361) |
| BATCH-359 — REQ-349 | Sequência na mesma página: 3 widgets, só a 1ª etapa visível, sem IDs duplicados, token... (consentimento real Google/Meta e homologação humana pendentes) | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-359--req-349) |
| BATCH-358 — REQ-348 | `gestor_idioma_registro()` só aceita idioma de `$_GESTOR['languages']`;... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-358--req-348) |
| BATCH-357 — REQ-347 | Fontes do `4075ffcd` na main; conflito só de versão (`interface` 1.1.8); derivados... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-357--req-347) |
| BATCH-356 — REQ-346 | Página pública armazenada libera page/AJAX no Central para anônimo e usuário comum;... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-356--req-346) |
| BATCH-354 — REQ-345 | CA-1. Backup prévio das duas tabelas em... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-354--req-345) |
| BATCH-349 — REQ-340 | CA-1 `mercadopago_criar_assinatura()` com token e com `init_point`, consulta,... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-349--req-340) |
| BATCH-347 — REQ-338 | CA-1. Hover em `Adicionar`/`Editar` mostra... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-347--req-338) |
| BATCH-346 — REQ-337 | CA-1. Scanner O(n) sem PCRE; 20 KB, 100 KB e 1,5 MB extraem `['subscriptions_plans']`.... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-346--req-337) |
| BATCH-344 — REQ-335 | CA-1. Chromium nos dois clientes confirmou arquivos locais, preview, gravação de... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-344--req-335) |
| BATCH-343 — REQ-334 | CA-1. Pedidos no iframe usa tipografia, fundo e controles do painel. Caixa e... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-343--req-334) |
| BATCH-342 — REQ-333 | CA-1. Chromium abriu o Demo efêmero sem cadastro e mostrou as duas contagens em PT-BR... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-342--req-333) |
| BATCH-341 — REQ-332 | CA-1. O PHPUnit inspecionou o bundle real e reprovou `.env`, chave privada,... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-341--req-332) |
| BATCH-340 — REQ-331 | CA-1. Chromium abriu o Dashboard com Admin Demo, cookie HttpOnly e SQLite isolado. | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-340--req-331) |
| BATCH-339 — REQ-330 | CA-1. CRUD, cursor, escape e introspecção validados com PDO SQLite. O caminho `mysqli`... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-339--req-330) |
| BATCH-338 — REQ-329 | CA-1. `main` e `3.1` avançadas por fast-forward com REQ-327 e REQ-328. A ponta da... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-338--req-329) |
| BATCH-337 — REQ-328 | CA-1. 92 controles estáticos por idioma, saída dinâmica padronizada e CSS... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-337--req-328) |
| BATCH-336 — REQ-327 | CA-1. Parque bilíngue renderizado nos dois Labs. Campo, botão e domínios protegidos... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-336--req-327) |
| BATCH-335 — REQ-326 | CA-1. `ip_get()` lê `CF-Connecting-IP` e `X-Forwarded-For` só atrás de proxy confiável... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-335--req-326) |
| BATCH-334 — REQ-325 | CA-1. `/signin/` e `/en/signin/`, direto e no iframe: `<button>` com `cursor-pointer`,... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-334--req-325) |
| BATCH-333 — REQ-324 | CA-1. Auditoria dos três repositórios com 561/561 pares por ID e gate aprovado pelo... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-333--req-324) |
| BATCH-332 — REQ-323 | CA-1. `/exclusao-de-dados/` e `/en/data-deletion/` 200 públicas; `?code=` mostra só... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-332--req-323) |
| BATCH-331 — REQ-322 | CA-1. Zero marcadores crus em `/admin-environment/` (Central e Distribuído); cada guia... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-331--req-322) |
| BATCH-330 — REQ-321 | CA-1. Guias Google e Meta em PT-BR e EN nos dois hosts do Lab, a 1280 e 390 px. Links... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-330--req-321) |
| BATCH-329 — REQ-320 | CA-1. Catálogos PT-BR e EN compilados, com paridade de vínculos, 16 remanejamentos e... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-329--req-320) |
| BATCH-328 — REQ-319 | CA-1. Formato e assinatura inválidos cobertos por PHPUnit. | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-328--req-319) |
| BATCH-327 — REQ-318 | CA-1. Chromium validou login e 2FA centralizados em PT-BR e EN a 390 e 1280 px, sem... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-327--req-318) |
| BATCH-326 — REQ-317 | CA-1. `cloud-pro` recebeu 403 em página e AJAX nos quatro módulos do Lab. Menu e... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-326--req-317) |
| BATCH-325 — REQ-316 | CA-1. Filtros de catálogo e validação com persistência de módulo e operação virtuais... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-325--req-316) |
| BATCH-324 — REQ-315 | CA-1. Login e TOTP no iframe, janela pai no cliente (1280 e 390 px). | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-324--req-315) |
| BATCH-323 — REQ-314 | PHPUnit completo em export LF, 2.147 testes e zero falhas, com a matriz de transporte... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-323--req-314) |
| BATCH-322 — REQ-313 | Vitest 746/746 em 67 arquivos. O teste legado cobre `top: 30px`, `calc(4rem + 30px)`,... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-322--req-313) |
| BATCH-321 — REQ-312 | `main` local reconciliada em `fe900f71`. Apenas a branch autorizada de REQ-310... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-321--req-312) |
| BATCH-320 — REQ-311 | O certificado compartilhado foi testado. Schannel retornou `SEC_E_WRONG_PRINCIPAL`... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-320--req-311) |
| BATCH-319 — REQ-310 | PHPUnit focado passou com 6 testes e 35 asserções para normalização, catálogo,... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-319--req-310) |
| BATCH-318 — REQ-309 | `main` = `origin/main` (`88d0b08e`) e apenas... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-318--req-309) |
| BATCH-317 — REQ-308 | Abas: seletor compacto gerado com ≥ 3 abas, sincronizado com `definir()`, restauração... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-317--req-308) |
| BATCH-316 — REQ-307 | `main` sincronizada por fast-forward e apenas as duas branches autorizadas integradas... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-316--req-307) |
| BATCH-315 — REQ-306 | PHPUnit cobre criação inicial, asset novo, atualização por SHA-1, mtime preservado,... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-315--req-306) |
| BATCH-312 — REQ-303 | **completed / merged-to-main** (2026-11-24): REQ-303 integrada na `main` em ordem 303... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-312--req-303) |
| BATCH-314 — REQ-305 | **completed / merged-to-main** (2026-11-24): REQ-305 integrada na `main` em ordem 303... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-314--req-305) |
| BATCH-313 — REQ-304 | **completed / merged-to-main** (2026-11-24): REQ-304 integrada na `main` em ordem 303... | 3 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-313--req-304) |
| BATCH-311 — REQ-302 | Altura medida do iframe, atualização dinâmica e dropdown com altura independente do... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-311--req-302) |
| BATCH-310 — REQ-301 | **completed / merged-to-main** (2026-11-24): REQ-301 integrada na `main` em ordem 303... | 3 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-310--req-301) |
| BATCH-308 / BATCH-309 — REQ-300 | Tokens `--c2fc-acao*` sem mudança visual no núcleo (equivalência com os padrões);... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-308--batch-309--req-300) |
| BATCH-307 — REQ-299 | Titular edita nome, e-mail/login e perfil; redefinição de senha com hash compatível e... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-307--req-299) |
| BATCH-305 — REQ-297 | `id_usuarios_pai` indexada, com FK `RESTRICT`; migração aplicada em MariaDB a partir... | 3 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-305--req-297) |
| BATCH-297 — REQ-289 | Causa: navegador servido por `dist/` publicado em 16/10 (Lab) e 15/10 (produção);... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-297--req-289) |
| BATCH-296 — REQ-288 | Causa medida: busca de outro idioma sem índice lendo todas as páginas (strace no Lab;... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-296--req-288) |
| BATCH-295 — REQ-286 | Artefatos de sistema e `config.php` do core sempre escritos; sobreposto de artefato... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-295--req-286) |
| BATCH-294 — REQ-285 | Causa do `Falha finalize` com dados reais: POST do finalize com HTTP 404 (página... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-294--req-285) |
| BATCH-292 — REQ-283 (Fase 1) | Motor responde às sete rotas para módulo com `api.crud`; sem `api.crud` ou inativo,... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-292--req-283-fase-1) |
| BATCH-285 — REQ-276 | Falha do teste existente reproduzida antes da mudança. | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-285--req-276) |
| BATCH-282 — REQ-273 | Tipo domain nos seis editores, variáveis pt-br/en e placeholder traduzido. | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-282--req-273) |
| BATCH-278 — REQ-269 | `project:update-all <id> --skip-css`: saída 0 em 36 s no Lab, etapas 2, 4 e 7 puladas... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-278--req-269) |
| BATCH-277 — REQ-268 | Causa reproduzida: `existe('0')` verdadeiro abria páginas com `sem_permissao = 0`. | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-277--req-268) |
| BATCH-275 — REQ-266 | Testes REQ-225/256 e SddSource priorizam memory/ com fallback sdd/; corpus real... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-275--req-266) |
| BATCH-274 — REQ-265 | Trava/transação e aliases financeiros; marca e logo resolvidos; falhas de webhook... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-274--req-265) |
| BATCH-273 — REQ-264 | Requisitos implementados e revisados, inclusive adendos humanos. | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-273--req-264) |
| BATCH-272 — REQ-263 | A busca da página pelo caminho usa `idx_paginas_language_caminho` e examina 1 linha... | 2 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-272--req-263) |
| BATCH-276 / REQ-267 — capas isométricas | WebP 1024x1024, 60.000–100.000 bytes; SHA-256 e bytes conferidos nos dois manifestos. | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-276--req-267--capas-isométricas) |
| BATCH-367 — REQ-357 (modais `<dialog>`, `sdd.keep_menu`, `option-choice`) | Vitest 1013/1013; PHPUnit LF 2763 testes, 0 falhas; `assets:minify` 0 falhas;... | 1 | [ver](archive/validation-temas-e-anteriores-ate-406.md#batch-367--req-357-modais-dialog-sddkeep_menu-option-choice) |

## BATCH-394 — REQ-384 (chaves de acesso, Onda 8) — aguarda homologação

- [x] Passkeys sob flag desligada por padrão; revisão independente aprovada em duas passadas.
- [x] Regressão: PHPUnit Core 3821 (3684 passaram, 136 pulados, 1 falha antiga de teste) e Site 302 (283, 19 pulados); MariaDB 279 e 49; Vitest 1545 e 897; só de Windows 12/12 e 46/46.
- [x] Publicado só o Core no dev1 em 24/12; demonstração 51/51 com autenticador virtual; fim com a flag `false`.
- [x] Matriz de compatibilidade, recuperação, suporte e reversão no recibo.
- [ ] Corrigir datas 3 h adiantadas, resumo de segurança sem a chave e campo do nome a 393 px.
- [ ] Aparelhos e navegadores reais, Safari, iframe distribuído e provedor social real.
- [ ] Homologação humana.

[Recibo](../implementation/BATCH-394.md)

## BATCH-444 — REQ-434 (Sistema, Onda 7) — aguarda homologação

- [x] CLI, conta social, suspensão na Equipe e três polimentos; revisão R2 aprovou na segunda passada.
- [x] Regressão Linux: PHPUnit 3799 (3658 passaram, 135 pulados, 5 falhas antigas de teste e 1 de teste corrigida em `367b54539`), MariaDB 277/277, Vitest 1537.
- [x] Testes só de Windows: 12/12 e 46/46.
- [x] Publicado no dev1 em 23/12; inventário de 53 para 0 módulos sem classe.
- [ ] Tela Equipe e suspensão no dev1.
- [ ] Vincular conta social com provedor real.
- [ ] Homologação humana.

[Recibo](../implementation/BATCH-444.md)

## BATCH-386 e 387 — REQ-376 e REQ-377 (Sistema, Onda 5) — aguarda homologação

- [x] Vínculo administrativo em `observacao` (386) e segundo fator de quem administra (387), com revisão independente.
- [x] Regressão integrada: PHPUnit 3526 de 3646 (109 pulados que passam no MariaDB, 11 erros antigos de teste), MariaDB 265, Vitest 1537, E2E 16/16.
- [x] Publicação no dev1 em 23/12: provas 55/55 e 34/34, com a política desligada.
- [ ] Bloco do vínculo e Perfil › Segurança com fator ativo no dev1.
- [ ] Bloqueio total, política ligada e acesso distribuído em instalação real.
- [ ] Homologação humana.

Recibos: [386](../implementation/BATCH-386.md) e [387](../implementation/BATCH-387.md).

## BATCH-389 a 393 — REQ-421 (Sistema, Onda 4) — aguarda homologação

- [x] 389 central de segurança (R2), 390 contas e perfis (R4), 391 catálogo (R1), 392 PayPal por Gateways (R6), 393 Ambiente (R2): revisados e corrigidos.
- [x] Regressão integrada: PHPUnit 3420 de 3494 (63 pulados que passam no MariaDB, 11 erros antigos de teste), MariaDB 150, Vitest 1516, E2E 16/16.
- [x] Derivados gerados e publicação no dev1 em 23/12.
- [x] Conferência visual em 1280 e 393 px, pt-br e en, com ações canceladas sem gravar.
- [ ] Salvar pelas prévias e confirmar a senha em Lab.
- [ ] Sandbox do PayPal; publicar 382 só com o Site 275.
- [ ] Homologação humana.

## BATCH-420 — REQ-410 (Sistema, Onda 3) — aguarda homologação

- [x] Perfil padrão por idioma só muda por troca explícita; revisão R3 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [ ] Ver a troca e a confirmação na tela.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-420.md)

---

## BATCH-421 — REQ-411 (Sistema, Onda 3) — aguarda homologação

- [x] Segundo fator no login por código de e-mail; revisão R2 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [ ] Antes de publicar: consulta de administradores em risco e sessão administrativa aberta.
- [ ] Decidir o 411-3 (matrícula por quem só provou o e-mail).
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-421.md)

---

## BATCH-422 — REQ-412 (Sistema, Onda 3) — aguarda homologação

- [x] Resumo, autorização e proteção de entrada nas chaves críticas; reprovado na primeira revisão R2, corrigido e aprovado para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [x] E2E `req378-segredos` 9/9.
- [ ] Antes de publicar: conferir o `.env` e a operação `gerenciar-segredos-ambiente` dos administradores.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-422.md)

---

## BATCH-423 — REQ-413 (Sistema, Onda 3) — aguarda homologação

- [x] Proteção do catálogo e do pacote de plugin; revisão R3 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [ ] Três achados baixos do R3 seguem abertos.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-423.md)

---

## BATCH-424 — REQ-414 (Sistema, Onda 3) — aguarda homologação

- [x] Lote do perfil do usuário; revisão R2 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [x] E2E `req385-convite` 7/7.
- [ ] Ver o CSS novo no navegador, em desktop e 390 px.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-424.md)

---

## BATCH-412 — REQ-402 (Sistema, Onda 2) — aguarda homologação

- [x] Oito lotes (413–418 no Core, 265–266 no Site) com revisão independente.
- [x] Regressão Linux sem falhas (Core 3281 e, com Temas, 3397; Site 1684; MariaDB 60 e 13).
- [x] dev1 publicado, com provas funcionais; distribuído e `conn2flow.local` publicados, só leitura.
- [ ] Painel autenticado no distribuído e no `conn2flow.local`.
- [ ] Sandbox do PayPal (formato da devolução) antes de produção da REQ-278.
- [ ] Integração com Temas.
- [ ] Homologação humana.

Consolidado: `memory/implementation/BATCH-412.md` na árvore de governança. Recibos: [413](../implementation/BATCH-413.md) a [418](../implementation/BATCH-418.md).

---

## BATCH-384 — REQ-374

- [x] Parecer R3 sobre o contrato. Reproduzidos bloqueios de permissões inconclusivas e perfil inativo e sucesso de perfil ativo com consulta única. Site liberado para integração supervisionada.
- [x] Parecer R3, item 1: cadastro aberto pelo próprio `perfil_usuario_signup()` com POST real, sessão e CSRF do Core em SQLite descartável: `CadastroPublicoEscritorRealReq374Test` 4/4, 41 asserções, no Windows e no WSL (21/12/2026).
- [x] Parecer R3, item 2: inspeção visual somente leitura de Ambiente nos dois Labs, 1280 e 393 px, PT-BR e EN: console limpo e sem transbordo.
- [ ] Corrigir os textos PT-BR/EN trocados do cadastro público em `admin-environment.json` (23 variáveis) e decidir a prévia no central. Ver [evidências](../implementation/BATCH-384.md).

- [x] Revisão R2 resolvida (R3 pronta para nova revisão): leitura conclusiva das duas relações de permissões via `banco_query` + `cadastro_publico_permissoes_validas()` (recusa erro, parcial, `null` e slug vazio mantendo 0 operações válido); elegibilidade completa no OAuth (`status='A'`, idioma, permissões conclusivas, não privilegiado) preservando consulta única ao canal; prova isolada pós-CSRF de cadastro aberto legítimo; suíte explícita de 7 arquivos PHPUnit `111/111` (`5.621` asserções; isolado `38/38`, `245` asserções), Vitest `124/124` (`1.415/1.415`), Labs republicados e verificados, 25 arquivos no diff sem commit/merge/push. Ver [resolução R3](../implementation/BATCH-384.md#resolução-r3-dos-critérios-de-retorno-do-parecer-r2-18122026).

- [x] Revisão R1 resolvida (R2 pronta para nova revisão): critério explícito de perfil público (módulos `admin-*`/governança e operações) compartilhado entre `perfil-usuario` e `admin-environment`; contrato OAuth de uso único sem dupla consulta; confirmações encadeadas + sincronização de estado no `admin-environment.js` (Vitest `124/124`, `1.415/1.415`); auditoria somente pós-persistência sem segredos; CSRF obrigatório também no `/signup/` aberto (provado HTTP 403 no Lab); carregamento real de `hooks` em SQLite (PHPUnit `CadastroPublicoReq374Test` `34/34` sem avisos; suíte focada `111/111`, `5.637` asserções); 88 arquivos gerados alheios revertidos e Labs republicados. Ver [BATCH-384.md](../implementation/BATCH-384.md#resolução-r2-dos-critérios-de-retorno-da-revisão-r1-18122026).

- [x] Política central `cadastro-publico.php` fechada por padrão (ausente/vazio/inválido = fechado; somente `SIGNUP_PUBLIC_ENABLED=true` abre), com separação de finalidades (`nativo`/`oauth-novo` vs `login`/`recuperacao`/`convite`/`administrativo`/`contratacao`) e filtro injetável `cadastro-publico` / `canal.autorizado`.
- [x] Guarda em `perfil_usuario_signup()` antes de `signup.start`, limites, CAPTCHA, banco, sessão e e-mail; revalidação na escrita; página fechada sem `<form>`/`<input>`, POST recusado com 403, redirecionamento informativo opcional somente em GET.
- [x] `oauth.usuario-novo` mediado pela política; links `signup/` ocultos nas telas de login/recuperação/iframe/idiomas; plano validado por idioma/ativo/único/elegível entregue como `$planoValidado` aos hooks.
- [x] Controle **Ambiente → Usuário → Cadastro público** exibindo estado efetivo, origem, idioma, perfil inicial, permissões relevantes e prévia; confirmação obrigatória ao reabrir, POST/CSRF/autorização `salvar` e auditoria sem segredos.
- [x] PHPUnit focado `103/103` (5.569 asserções, 0 falhas, incluindo `CadastroPublicoReq374Test`, `Req353AutorizacaoTest`, `Req369*`, `DemoWasmBundleTest` e `AdminEnvironment*`); Vitest `123/123` (`1410/1410`).
- [x] Ambos os Labs (`conn2flow.local` e `distribuido-conn2flow.local`) atualizados via `manager:update-all` sequencial; provados ausente/fechado (403, zero novos usuários/tokens/e-mails), aberto e restauração sem alterar contas existentes.
- [ ] Revisão do Arquiteto Master de Sistema e homologação humana (incluindo inspeção visual de `/admin-environment/` e remoção da worktree `conn2flow-req374`).

[Relatório](../implementation/BATCH-384.md)

---

## BATCH-371 — REQ-361

- [x] Overlay do Excluir no distribuído: sombra única, fade casado, sem faixa nem fresta (Chromium 1280/390 × normal/reduce, mais DPR 1,25 e 1,1).
- [x] Deleção na tela de edição, Ctrl+K a partir do frame e picker sem nó residual (M5).
- [x] Lousa: Transformer, 8 alças, rotação só em objeto livre, guias de 1 px, Alt, selo `tabular-nums`, Tab/setas/Esc, Ctrl+K, 0 long tasks; layout restaurado.
- [x] Empty states com animação de traço no normal e estáticos sob reduce; Modelos 4:3 com CLS 0; prévia; A2 na 1ª troca.
- [x] Vitest 1147/1147 (REQ) e 1165/1165 (integração); PHPUnit focado 72 OK; allowlist do Demo verde.
- [x] Somente Labs locais (`manager:update-all` em `conn2flow-site-local` e `conn2flow-site-distribuido-lab`); sem push nem release.
- [ ] Homologação humana e aceite do passo da seta em unidades da grade (I-3).

[Relatório](../implementation/archive/original/BATCH-371.md) · [Chromium](req-361/README.md)

---

## BATCH-367 — REQ-357 (modais `<dialog>`, `sdd.keep_menu`, `option-choice`)

- [x] Vitest 1013/1013; PHPUnit LF 2763 testes, 0 falhas; `assets:minify` 0 falhas; allowlist do Demo renovado (27).
- [x] `manager:update-all` em `conn2flow-site-local` e `conn2flow-site-distribuido-lab`: saída 0.
- [x] Chromium 1280/390 (`memory/validation/req357-lab.cjs`): 18/18, 0 `.ui.modal`, `<dialog>` aberto pelo caminho legado e fechado com Esc em 14/14 (inclui iframe distribuído).
- [ ] Homologação humana do editor visual, ImagePick, prompts de IA e galeria. Detalhes no [BATCH-367](../implementation/BATCH-367.md).

[Archived history](<archive/compacted/VALIDATION-CHECKLIST-106a0e880f1d.md>)

[Lotes arquivados em 22/12/2026](<archive/compacted/VALIDATION-CHECKLIST-22f0b8ec2077.md>)

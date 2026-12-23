---
id: "BATCH-382"
req: "REQ-372"
title: "Editbar fora do iframe de pagamento embutido (flag explícita) e diagnóstico dos widgets do Dashboard em 393 px"
status: "homologated-pending-human-check"
date: "2026-12-17"
author: "execution-architect"
target_repo: "conn2flow"
branch: "feat/req-372-editbar-embed-e-widgets-mobile"
base: "204a8e82"
commit: "d153c723"
pair: "conn2flow-site:REQ-270 / BATCH-258; lumix:REQ-192 / BATCH-340"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
summary_short: "Flag `site-toolbar-desabilitada` retira a Editbar do pagamento embutido. Widgets: o encolhimento vem da emulação do Chrome 159; dashboard sem alteração. Core publicado nos 2 Labs; faltam o quadro de pagamento (REQ-270) e o iPhone."
summary_medium: "O filtro de permissão ficou fora da carga inicial de propósito (REQ-089). O Chrome 159 emulado divide pelo DPR a área interna dos iframes em processo separado; com DPR 3 sem emulação, no Chromium 148 e no WebKit o widget preenche o card."
---

# BATCH-382 — REQ-372 (Editbar no embed e widgets mobile)

- **REQ:** [req-372.md](../human-requests/req-372.md). **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, sem worktree.
- **Destinos:** somente Labs locais. Publicado em 2026-12-17 em `conn2flow.local` e `distribuido-conn2flow.local`. `snapphoton.local` não recebeu este lote.
- **Commit:** `d153c723` (na `main` desde 2026-12-23).
- **Preflight (`mdd req preflight`):** código 1, aceito pelo operador como exceção. O apontamento é sobre rotas que pertencem ao `conn2flow-site`, não ao Core.
- **Evidências:** `memory/raw/active/req372/`.

## Escopo

- **Parte A — widgets do `/dashboard/`:** diagnóstico em `393×852 @ DPR 3` e `1280×800`. Resultado: nenhuma alteração no dashboard, logo sem version bump.
- **Parte B — Editbar:** o módulo desliga a barra com `$_GESTOR['site-toolbar-desabilitada'] = true`.

| Arquivo | Mudança |
| --- | --- |
| `gestor/gestor.php` | `gestor_dashboard_toolbar_ativo()` lê a flag antes do cache; docblock |
| `cli/demo-wasm.allowlist` | Hash de `gestor.php` (conteúdo LF) |
| `tests/Unit/PHP/EditbarDesabilitadaReq372Test.php` | Novo, 7 testes |

## Resultado por critério de aceite

| Critério | Estado | Base |
| --- | --- | --- |
| Com a flag, a Editbar não entra no iframe de pagamento | **Provado em PHPUnit; Lab pendente** (depende do deploy da REQ-270, que liga a flag) | Sem iframe da barra, sem script e sem wrappers, com a flag antes ou depois do primeiro cálculo |
| Sem a flag, a Editbar continua em páginas normais e iframes editáveis | **Provado em PHPUnit e, em página normal, no Central**; iframe editável pendente no Lab | Lab: ver Deploy. PHPUnit inclui `?inpage=1` sozinho, `layout-iframe-tailwindcss` e handler de permissão devolvendo `false` |
| Widgets preenchem o card em `393×852@3` e `1280×800`, sem rolagem horizontal | **Atendido sem mudança de código**, fora do Chrome 159 emulado; iPhone físico pendente | Tabela da Parte A |
| PHPUnit e Vitest verdes, revisão aprovada, recibo salvo | **Parcial:** Vitest verde; PHPUnit com 1 falha pré-existente, alheia ao lote; revisão pendente | Ver Testes e Pendências |

## Parte A — widgets do Dashboard

**Causa.** Defeito do Chrome 159 ao emular celular, não do CSS do Core. Com DPR maior que 1, a área interna de um iframe em processo separado é dividida pelo DPR:

> área interna = tamanho do elemento `iframe` ÷ DPR emulado. Em DPR 3: 359×388 vira 120×129.

O widget cai nesse caso porque o `sandbox` não tem `allow-same-origin` (isolamento da REQ-248, que permanece).

**Ligação com o relato.** As capturas do operador de 2026-12-17 em `dev.snapphoton.com` mostram a barra do modo de dispositivo do DevTools (`Dimensions: iPhone 16, 393 × 852`):

- `Captura de tela 2026-12-17 091138.png`: `/dashboard/` com os widgets em cerca de 1/3 do card, com rolagem interna.
- `Captura de tela 2026-12-17 090133.png`: checkout com a Editbar duplicada dentro do quadro (defeito real, Parte B) e os campos do Stripe em cerca de 1/3 da largura.

A versão do Chrome não aparece nas capturas; o Chrome instalado na máquina é o 159.

**Medidas no Lab** (`snapphoton.local`, widget "Operação do dia"):

| Navegador | Card | `iframe` | Área interna |
| --- | --- | --- | --- |
| Chrome 159.0.8154.59, emulação 393×852@3 | 361×390 | 359×388 | **120×129** |
| Chrome 159.0.8154.59, DPR 3 sem emulação (janela de 488 px) | 456×390 | 454×388 | 454×388 |
| Chromium 148 (Playwright), emulação 393×852@3 | 361×390 | 359×388 | 359×388 |
| WebKit 26.4 (Playwright), 393×852 | não medido | 360×388 | 360×388 |
| Chromium 148, 1280×800 | 610,7×390 | 608,7×388 | 609×388 |

`conn2flow.local` repete o padrão: 359×538 por fora e 120×179 por dentro no Chrome 159 emulado; 100% nos outros casos medidos (Chromium 148 e DPR 3 sem emulação). Sem rolagem horizontal nas larguras medidas (393, 488 e 1280; no WebKit não foi medida).

**Ressalva A1 (WebKit no Windows).** A medida usa o WebKit do Playwright em Windows, que não é o Safari do iOS. Ele informou DPR 3,40625 em vez de 3 e a captura saiu ampliada e cortada. Vale como indício, não como prova do iPhone: por isso a conferência em aparelho físico continua pendente.

**Isolamento** (`isolar.cjs`, `cross-site.cjs`, páginas sem Conn2Flow):

- Área interna em 1/1, 1/2 e 1/3 com DPR 1, 2 e 3. Tirar o meta viewport não muda nada.
- Sem `sandbox`, com `allow-same-origin` ou com `--disable-features=IsolateSandboxedIframes`, volta a 100%.
- Iframe de outro site **sem** `sandbox`, como o do Stripe, também encolhe: 393×300 vira 131×100. No Chromium 148 fica 393×300. Vale para a medição da REQ-270.

**Por que não há correção de CSS.** As regras explícitas pedidas já existem em `dashboard-cards-tailwind.css` (linhas 373-374, 382 e 446-447). Sem as classes Tailwind no body e no `iframe`, as medidas ficaram idênticas (10 de 10 widgets no SnapPhoton, 4 de 4 no Conn2Flow). Forçar 100% com `!important` não muda o 1/3.

**Como medir daqui em diante.** Usar o Chromium 148 ou o WebKit do Playwright, ou um aparelho real. Não validar iframes em processo separado no modo de dispositivo do Chrome 159.

## Parte B — Editbar

- A flag vale só com `true` literal e é lida antes do cache `dashboard-toolbar-ativo`, então a decisão não congela se algo consultar o gate antes do módulo.
- No roteador, o módulo é carregado antes dos dois usos do gate: `gestor_pagina_layout` (wrappers) e `gestor_dashboard_toolbar` (iframe da barra).
- Quem liga a flag é o `conn2flow-site`, em `subscriptions_checkout_payment_embutido()`, só em `?inpage=1` (REQ-270). O parâmetro de URL sozinho não desliga a barra.

**Desvio consciente da REQ.** A REQ citava também o filtro `dashboard` / `site-toolbar.permissao-pagina` na carga inicial. Foi implementado, reprovado na revisão e retirado. O handler do `conn2flow-site` devolve `false` para quem não é dono da página; os perfis `cloud-*` perderiam a barra inteira em quase todo o painel, contra a REQ-089 (perdem só o menu "Página" e mantêm Módulos e Perfil) e contra "preservar 100%". Um teste fixa esse comportamento.

## Testes executados (2026-12-17)

| Comando | Resultado |
| --- | --- |
| `vendor/bin/phpunit --filter 'Req372\|Req364\|Dashboard\|DemoWasm'` | 166 testes, 1629 asserções, **1 falha**, 1 pulado |
| `vendor/bin/phpunit --filter Req372` | 7 testes, 32 asserções, 0 falhas |
| `npx vitest run dashboard` | 22 arquivos, 268 testes, 0 falhas |

A falha é `DemoWasmBundleTest::testCliBuildPublishesOnlyApprovedBytesAndGeneratedPublicResources`, por `db/data/schema-metadata.json`, já modificado na árvore antes deste lote. Em cópia limpa, com o arquivo do HEAD, o teste passa (abaixo); a allowlist não precisa de outro hash.

### Suíte completa

Cópia limpa em LF no lab: `204a8e82` mais os 3 arquivos do lote (o mesmo conteúdo do commit `d153c723`). Vitest na árvore principal, no Windows.

| Suíte | Resultado | Referência (BATCH-381) |
| --- | --- | --- |
| PHPUnit completo | 3036 testes, 34407 asserções, **1 falha pré-existente**, 14 pulados | 3029 / 0 / 8 |
| Vitest completo | 1551/1551 | 1551/1551 |

- A falha é `MemoryDualReq266Test::testSyncRequiresAll49SkillsAcrossTheFiveKits`. Repete-se no HEAD puro, sem o lote. Ver Pendências.
- Dos 14 pulados, 5 foram repetidos com as dependências presentes e passaram (`DemoWasmBundleTest`, 2 de `TailwindRecursosTest`, `AssetsDistReq028Test` e `PainelTailwindDriftReq225Test`). Os outros 9 exigem banco de teste e não rodaram.

## Deploy nos Labs (2026-12-17)

`./c2f manager:update-all --target=<alvo> --transport=ssh`, sem `--skip-css`, um por vez, em primeiro plano.

| Conferência | `conn2flow-site-local` (Central) | `conn2flow-site-distribuido-lab` |
| --- | --- | --- |
| Saída / tempo | 0 / 16,9 s | 0 / 11,0 s |
| `css:rebuild` (etapa 5) | 9 analisados, 1 regenerado, 0 erros | 0 analisados, 0 erros |
| `dist/` | 652 verificados, 0 falhas | 525 verificados, 4 atualizados, 0 falhas |
| SHA-256 de `gestor.php` | `7d055bd0…`, igual ao da árvore (CRLF) | igual |
| Choques (maior id / pendentes) | 16171 / 3905, sem mudança | 94 / 71, sem mudança |
| Registros `user_modified` (HTML e CSS de autoria) | iguais antes e depois | iguais antes e depois |
| Home e login | 200 e 200 | 200 e 200 |
| `temp/maintenance.json` | ausente | ausente |
| `php-error.log` | sem linhas novas | sem linhas novas |

- **Editbar no Central** (Chromium do Playwright, 1280×800 e 393×852): com administrador logado, 1 barra em `/`, `/codeflow-para-devs/` e `/?inpage=1`; sem login, nenhuma. Evidência: `editbar-central.cjs`, `editbar-central.json` e 2 capturas.
- **Páginas inseridas:** `instalacao-sucesso` (pt-br e en) em cada Lab. Vêm da semente do Core e o Dashboard as apaga ao ser aberto; não são deste lote.
- **Mensagem conhecida:** `DocumentRoot não informado` na etapa 2, benigna. A publicação em `dist/` ocorre na etapa 6.
- **Árvore:** o pipeline só mudou o `generated_at` de `schema-metadata.json`, devolvido ao valor de antes do deploy.

## Revisão

- Parte A: aprovada a decisão de não alterar o dashboard.
- Parte B: filtro na carga inicial reprovado; correção aplicada. Nova revisão da correção: feita em 2026-12-23, na revisão do Bloco 3 da consolidação.

## Pendências

- [x] Nova revisão independente da Parte B (2026-12-23, revisão do Bloco 3, que cobriu a flag).
- [x] Suíte completa (PHPUnit e Vitest), com a falha pré-existente abaixo.
- [x] Deploy no Central e no distribuído.
- [x] **Falha pré-existente de `MemoryDualReq266Test`: resolvida em `5f822bf0c` (50 skills), fora deste lote.** Registro de 17/12: O commit `9c97dc8f` (REQ-116) criou a skill `c2f-persona-execution-architect` e não a incluiu em `REQUIRED_SKILLS` (`cli/src/Commands/AiSyncCommand.php`); há 50 skills e o teste e a lista seguem em 49. Correção proposta, para um lote próprio e com as duas partes juntas: 1 linha em `REQUIRED_SKILLS` e 49 → 50 no teste. Medida só em cópia no lab: 5 testes, 58 asserções, 0 falhas. Nada disso foi aplicado na árvore.
- [ ] Deploy do Core com a REQ-372 em `snapphoton.local`, adiado (ele só tem o Core 3.3.0 de release).
- [ ] **Alcance da publicação:** este lote só vai a Labs (`conn2flow.local`, `distribuido-conn2flow.local` e, adiado, `snapphoton.local`). Chega a dev e produção apenas por versão publicada do Core, nunca por cópia ou deploy avulso. Em 17/12 beta e dev foram publicados pelos lotes do Site e do lumix, mas nada deste lote (REQ-372) foi para lá. O `snapphoton.local` recebeu só o Core 3.3.0 de release (BATCH-340), sem a REQ-372; o adiamento do deploy deste lote nele continua.
- [x] Lab, com administrador logado: Editbar presente em página normal (Central).
- [ ] Lab, depois do deploy da REQ-270: Editbar ausente no quadro `/subscription-checkout/payment/?inpage=1` e presente na página de fora e em iframe editável.
- [ ] Abrir `/dashboard/` uma vez num iPhone físico e confirmar que os widgets preenchem o card (ressalva A1: o WebKit no Windows é só indício).
- [x] Commit local `d153c723`.
- [ ] Índices e memória de execução.
- [ ] Homologação humana.

**Fechamento (2026-12-23):** `d153c723` está na branch de integração `feat/integracao-core-pre-release` (merge `3da456e28`), na `main` desde 2026-12-23 (`c8ba63c49`), sem release; faltam o quadro de pagamento (REQ-270), o iPhone e a homologação humana. Ver a [nota de consolidação](../reports/consolidacao-pre-release-core-2026-12-23.md).

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

---
id: "BATCH-452"
req: "REQ-442"
title: "Defeitos do Core: dist nos choques, variáveis, e-mail e cron"
status: "implemented-pending-homologation"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "triade"
autonomy: "autonomo_monitorado"
summary_short: "BL-181 e as lacunas de BL-020, BL-021 e BL-022 implementados, testados e revisados; falta a homologação humana."
---

# BATCH-452: defeitos do Core

[REQ-442](../human-requests/req-442.md).

## 1. Plano de ondas e slots

| Onda | Slot | Tarefa | Perfil | Depende de |
| --- | --- | --- | --- | --- |
| 1 | S | Índices e artefatos de memória | simples | nenhuma |
| 1 | A | BL-181: republicar `dist/` ao sobrescrever choques | médio | nenhuma |
| 1 | B | BL-022: POST truncado em `configuracao` | médio | nenhuma |
| 1 | C | BL-020: transporte de e-mail | médio | nenhuma |
| 1 | D | BL-021: agenda e trava do cron | médio | nenhuma |
| 2 | A | Revisão independente | médio | 1A a 1D |
| 3 | A | Regressão completa (Core e Site) | médio | 2A |
| 4 | A | Deploy único no dev1, com backup conferido | médio | 3A |
| 5 | S | Recibo, pendências humanas e memória | simples | 4A |

Os repasses foram NATIVOS (Agent tool).

## 2. Commits

| Ordem | Commit | Conteúdo |
| --- | --- | --- |
| 1 | `f97cabd5c` | Pasta `memory/backlog/sistema/` (BL-112 a BL-116) trazida para a branch, sem renumerar |
| 2 | `6d62e20df` | Código, testes, documentação e derivados dos blocos A a D (43 arquivos) |
| 3 | `fba3b5d61` | `gestor/resources/.tailwind-build-manifest.json`: o módulo `admin-atualizacoes` é fonte do Tailwind para quatro páginas; o build regrava a impressão digital e o CSS gerado não muda |

Push junto com o commit do recibo.

## 3. Preflight da REQ (FEAT-028)

### Primeira rodada

`mdd req preflight` em 2026-12-26, com `--path` na worktree do Core e `--root` para `conn2flow` (a mesma worktree) e `conn2flow-site` (`conn2flow-site-integ290`). Somente leitura; nada foi corrigido para mudar o resultado.

| Alvo | Código | Resumo literal | Erros e avisos |
| --- | --- | --- | --- |
| REQ-442 | 1 | `found: 11, missing: 2, other-repo: 1; errors: 3; warnings: 0; read errors: 0` | L25 e L29 `missing path dist/`; L67 `other-repo path build.py` (achado no Site: `devops/distributed/build.py`, `news/build.py`, `site-pages/build.py`) |
| BL-181 | 1 | `found: 4, missing: 4, ambiguous: 1; errors: 4; warnings: 1; read errors: 0` | L12 e L23 `missing public_html/dist/`; L28 e L32 `missing dist/`; L22 `ambiguous modulos/` |
| BL-020 | 0 | `found: 1, ambiguous: 3; errors: 0; warnings: 3; read errors: 0` | caminhos curtos da documentação (en e pt-br) |
| BL-021 | 1 | `found: 2, missing: 1, ambiguous: 2; errors: 1; warnings: 2; read errors: 0` | L7 `missing path gestor/controladores/cron/` (texto anterior a este lote) |
| BL-022 | 0 | `found: 1, ambiguous: 1; errors: 0; warnings: 1; read errors: 0` | caminho curto da documentação |

Erros da primeira rodada, na saída literal (REQ-442, BL-181 e BL-021, código 1):

```text
  L25   missing          path  dist/ [conn2flow] (not found in conn2flow)
  L29   missing          path  dist/ [conn2flow] (not found in conn2flow)
  L67   other-repo       path  build.py [conn2flow-site] -> devops/distributed/build.py, news/build.py, site-pages/build.py (not in conn2flow; found in conn2flow-site)
  L12   missing          path  public_html/dist/ [conn2flow] (not found in conn2flow)
  L23   missing          path  public_html/dist/ [conn2flow] (not found in conn2flow)
  L28   missing          path  dist/ [conn2flow] (not found in conn2flow)
  L32   missing          path  dist/ [conn2flow] (not found in conn2flow)
  L7    missing          path  gestor/controladores/cron/ [conn2flow-integ437] (not found in conn2flow-integ437)
```

### Segunda rodada

Correções de referência feitas entre as rodadas, sem `--warn-only`:

- A pasta publicada passou a ser citada como `<instalacao>/public_html/dist/`: ela é gerada na instalação, fora do repositório, e o verificador trata o trecho entre `<>` como marcador (`dynamic`, não conferido).
- O empacotador passou a ser citado como `conn2flow-site/devops/distributed/build.py`.
- O BL-021 passou a citar `gestor/cron.php` no lugar de uma pasta inexistente.

Resultado: código 0 nos cinco alvos, sem erros. Restam só avisos, na saída literal (linhas `found` omitidas):

```text
Preflight REQ-442 (memory/human-requests/req-442.md) target=conn2flow roots=conn2flow-integ437, conn2flow, conn2flow-site
  L25   dynamic          path  <instalacao>/public_html/dist/ (placeholder or wildcard; not checked)
  L29   dynamic          path  <instalacao>/public_html/dist/ (placeholder or wildcard; not checked)
Summary: found: 12, dynamic: 2; errors: 0; warnings: 2; read errors: 0; 1338.5 ms
EXIT=0
Preflight BL-181 (memory/backlog/BL-181-admin-atualizacoes-sobrescrever-nao-republica-dist.md) target=conn2flow roots=conn2flow-integ437, conn2flow, conn2flow-site
  L12   dynamic          path  <instalacao>/public_html/dist/ (placeholder or wildcard; not checked)
  L22   ambiguous        path  modulos/ [conn2flow] -> gestor/assets/modulos, gestor/modulos, tests/Fixtures/req359-motor-038f7675/gestor/modulos (3 matches; cite a longer path)
  L23   dynamic          path  <instalacao>/public_html/dist/ (placeholder or wildcard; not checked)
  L28   dynamic          path  <instalacao>/public_html/dist/ (placeholder or wildcard; not checked)
  L32   dynamic          path  <instalacao>/public_html/dist/ (placeholder or wildcard; not checked)
Summary: found: 4, ambiguous: 1, dynamic: 4; errors: 0; warnings: 5; read errors: 0; 461.3 ms
EXIT=0
Preflight BL-020 (memory/backlog/BL-020-email-so-smtps-465.md) target=conn2flow-integ437 roots=conn2flow-integ437, conn2flow, conn2flow-site
  L7    ambiguous        path  reference/libraries/comunicacao.md [conn2flow-integ437] -> ai-workspace/en/docs/reference/libraries/comunicacao.md, ai-workspace/pt-br/docs/reference/libraries/comunicacao.md (2 matches; cite a longer path)
  L25   ambiguous        path  comunicacao.md [conn2flow-integ437] -> ai-workspace/en/docs/reference/libraries/comunicacao.md, ai-workspace/pt-br/docs/reference/libraries/comunicacao.md (2 matches; cite a longer path)
  L25   ambiguous        path  installation.md [conn2flow-integ437] -> ai-workspace/en/docs/guides/installation.md, ai-workspace/pt-br/docs/guides/installation.md (2 matches; cite a longer path)
Summary: found: 1, ambiguous: 3; errors: 0; warnings: 3; read errors: 0; 493.6 ms
EXIT=0
Preflight BL-021 (memory/backlog/BL-021-cron-ignora-expressao-e-sobreposicao.md) target=conn2flow-integ437 roots=conn2flow-integ437, conn2flow, conn2flow-site
  L7    ambiguous        path  reference/libraries/cron.md [conn2flow-integ437] -> ai-workspace/en/docs/reference/libraries/cron.md, ai-workspace/pt-br/docs/reference/libraries/cron.md (2 matches; cite a longer path)
  L7    ambiguous        path  modules/admin-cron.md [conn2flow-integ437] -> ai-workspace/en/docs/reference/modules/admin-cron.md, ai-workspace/pt-br/docs/reference/modules/admin-cron.md (2 matches; cite a longer path)
Summary: found: 3, ambiguous: 2; errors: 0; warnings: 2; read errors: 0; 495.4 ms
EXIT=0
Preflight BL-022 (memory/backlog/BL-022-configuracao-apaga-variaveis-post-truncado.md) target=conn2flow-integ437 roots=conn2flow-integ437, conn2flow, conn2flow-site
  L7    ambiguous        path  reference/libraries/configuracao.md [conn2flow-integ437] -> ai-workspace/en/docs/reference/libraries/configuracao.md, ai-workspace/pt-br/docs/reference/libraries/configuracao.md (2 matches; cite a longer path)
Summary: found: 1, ambiguous: 1; errors: 0; warnings: 1; read errors: 0; 532.4 ms
EXIT=0
```

### Ressalva do preflight

A pasta publicada foi escrita como `<instalacao>/public_html/dist/`, que o verificador marca como `dynamic` e não confere.

## 4. Arquivos por bloco

Conferidos com `git show --stat 6d62e20df`; o `fba3b5d61` acrescenta só `gestor/resources/.tailwind-build-manifest.json`. Nas páginas de documentação, cada nome vale para pt-br e en.

| Bloco | Arquivos |
| --- | --- |
| A (BL-181) | `gestor/bibliotecas/atualizacoes-choques.php`; `gestor/bibliotecas/dist-publicacao.php` (função de leitura `dist_publicacao_divergentes`); `gestor/modulos/admin-atualizacoes/admin-atualizacoes.php` e `.json` (1.0.13 → 1.0.14); `tests/Unit/PHP/ChoquesDistReq442Test.php`; `atualizacoes-choques.md` e `admin-atualizacoes.md` |
| B (BL-022) | `gestor/bibliotecas/configuracao.php`; `gestor/assets/configuracao/configuracao.js` e `configuracao.min.js`; `gestor/resources/pt-br/variables.json` e `gestor/resources/en/variables.json` (variável `save-refused-outdated-form`); `tests/Unit/PHP/ConfiguracaoPostTruncadoBl022Test.php`; `tests/Unit/JS/configuracao.variaveis.test.js`; `tests/Fixtures/ConfiguracaoVariaveisReq439.php`; `tests/Integration/ConfiguracaoPostTruncadoReq442Test.php`; `configuracao.md` |
| C (BL-020) | Nenhum código de produto; `tests/Unit/PHP/EmailTransporteTemporariosReq442Test.php`; `comunicacao.md`, `installation.md` e `deploy-a-project.md` |
| D (BL-021) | `gestor/bibliotecas/cron.php`; `tests/Integration/CronProcessosReq442Test.php`; `tests/Fixtures/cron-req442-processo.php`, `cron-req442-config.php` e `cron-req386-runner.php`; `tests/Unit/PHP/CronAgendaTravaBl021Test.php` e `CronResilienciaReq386Test.php`; `cron.md` e `admin-cron.md`. Nenhuma migration |
| Derivados (integração) | `cli/demo-wasm.allowlist` (10 entradas renovadas, nenhuma adicionada ou removida); `gestor/assets/asset-versions.json`; `gestor/assets/minify-manifest.json`; `gestor/db/data/VariaveisData.json`; `gestor/db/data/schema-metadata.json` (só o carimbo) |

### O que cada bloco entregou

O commit `013c8a150` (REQ-355 / BATCH-365) já tinha o núcleo de BL-020, BL-021 e BL-022; os blocos B, C e D entregaram a lacuna.

- **A**: "Sobrescrever" em `.js` ou `.css` republica a pasta `dist` publicada pela rotina do deploy. Cada choque é conferido depois da publicação e só o que divergir fica pendente; falha alheia vai para o log. A API `/_api/project/resolve` usa a mesma função.
- **B**: a exclusão de variável é declarada pela tela (`variaveis-ids`, `variaveis-excluidas`) em vez de deduzida da ausência; os campos de controle do Gestor são repetidos no início do formulário; há mensagem por causa (`save-refused-incomplete-post` para POST cortado, `save-refused-outdated-form` para formulário desatualizado); `modulo`, `linguagemCodigo` e `id_hosts` são escapados na leitura.
- **C**: teste dos modos de `EMAIL_SECURE` e da limpeza de temporários; documentação sem o aviso de "só SMTPS".
- **D**: tick atrasado não repete tarefa já executada por outro tick. A trava por tarefa usa conexão dedicada (não cai quando a tarefa reabre a conexão comum), com sessão de 24 h e leitura limitada a 30 s. Falha ao obter a trava aparece como `erro` no painel; falha ao gravar o resultado não derruba o tick. O ajuste de `wait_timeout` da REQ-386 passa a valer no MySQL 8 (erro 1232 corrigido com `CAST`). `c2f cron:install` não foi feito.

## 5. Resultados das suítes

Regressão final sobre o código congelado, instantâneo de 26/12/2026 17:46, Linux, PHP 8.5.14, `mariadbd` privado por soquete. As linhas marcadas com 17:07 são do instantâneo anterior.

| Suíte | Total | Passaram | Falhas | Pulados |
| --- | --- | --- | --- | --- |
| Core PHPUnit | 4686 | 4511 | 0 | 175 |
| Core MariaDB | 346 | 346 | 0 | 0 |
| Core Vitest (17:07) | 2128 | 2126 | 0 | 2 |
| Site PHPUnit (17:07, `de513dee8`) | 2481 | 2434 | 0 | 47 |
| Site MariaDB (17:07) | 349 | 349 | 0 | 0 |
| Site Vitest (17:07) | 1181 | 1181 | 0 | 0 |

- Dos 175 pulados do Core, 155 passaram na suíte MariaDB e 20 são wrappers de Windows alheios à onda.
- Site, Vitest e E2E não foram repetidos no segundo instantâneo porque só mudaram `cron.php`, a allowlist, a documentação de cron e três testes de cron.
- `CronProcessosReq442Test`: 21 de 21 em MariaDB 11.8.10 e em MySQL 8.0.46 privado; 12 de 12 repetições em SQLite.
- E2E (Windows, Chromium headless, Gestor próprio em SQLite): 107 testes, 103 passaram, 1 falhou (`req385-convite.spec.js:145`, instável: 20 de 20 na onda e 20 de 20 no HEAD limpo ao repetir) e 3 não rodaram por causa dessa falha, passando na repetição do spec.
- Nenhum spec E2E cobre as telas alteradas na onda (POST truncado, "Sobrescrever", agenda do cron, e-mail): a cobertura é PHPUnit e Vitest.
- `DocsBuildReq178Test` isolado dá 6 erros em 11 também no HEAD limpo (anterior à onda; passa na suíte completa).
- Receita: `regressao.py` das ondas anteriores, com uma linha acrescentada para incluir `CronProcessosReq442Test.php` e com `CONN2FLOW_DB_SERVIDOR_DESCARTAVEL=1`.

## 6. Parecer da revisão

Revisão independente, três agentes revisores, repasse nativo.

| Bloco | Parecer |
| --- | --- |
| A | Aprovado com ressalvas, sem bloqueante |
| B | Aprovado com ressalvas, sem bloqueante |
| C | Aprovado com ressalvas, sem bloqueante |
| D | Aprovado com ressalvas em duas rodadas, mais uma confirmação |

Achados corrigidos nesta onda:

- **A**: falha de asset alheio travava todos os choques e mostrava mensagem falsa (A2).
- **B**: mensagem única para causas diferentes.
- **C**: frase falsa sobre temporários na documentação.
- **D**: trava que caía quando a tarefa reabria a conexão (reproduzido em MariaDB 11.8); guarda fraca do teste que faz `DROP TABLE`; erro de leitura tratado como "nunca executada"; na segunda rodada, duas regressões com `max_user_connections` baixo (cron parado sem aviso no painel; tick derrubado ao regravar), o teste que falhava no CI de release e o teste que altera `wait_timeout` global sem consentimento.

Achados não corrigidos: registrados em BL-182 a BL-185.

Ressalva: a revisão do bloco D confirmou as correções prescritas. A ressalva menor restante (campos de `UPDATE` deixados por um callback que lança exceção entram na gravação do cron, `gestor/bibliotecas/cron.php:352`, já era assim antes da onda) foi para o backlog.

## 7. Deploy e backup

- **Backup**: `/root/req442-dev1/pre-20261226-175100` (337 MB), restaurado em base temporária com 195 de 195 tabelas de checksum igual e arquivos sem diferença.
- **Destino**: `conn2flow-dev1-local`, `local: true`.
- **Receita**: `manager:update-all` do Core seguido de `project:deploy` do Site, com `css:rebuild`.
- **Resultado**: publicado só no Lab dev1 (`https://dev1-conn2flow.local/`, projeto `conn2flow-dev1-local`) em 26/12/2026, das 18h13min36 às 18h14min58. Deploy único: `core` (`manager:update-all`, saída 0, 29 s) e logo depois `site` (`project:deploy` com `css:rebuild` final `CSS_OK`, saída 0, 53 s).
- **Versões no dev1**: Core `fba3b5d61` (5.083 de 5.083 arquivos iguais ao commit), Site `de513dee8`.
- **Volta**: não executada.
- **Banco**: nenhuma migration; `phinxlog` em 281 / `20270102100000`.
- **Incidente do processo**: a primeira tentativa parou antes de publicar, no ensaio, porque o manifesto do Tailwind não estava no commit (a integração tinha rodado `resources:sync --skip-css`). Corrigido com o commit `fba3b5d61`; nada chegou ao Lab nessa tentativa.
- **Evidências**: `C:/Users/otavi/c2f-req442/logs/` e `C:/Users/otavi/c2f-req442/evid/`.

### Provado no Lab

- 57 rotas com o mesmo status e título de antes (48 com 200, 2 com 403, 3 com 404 e 4 com 503).
- `admin-atualizacoes` 1.0.14 em disco e `updates-clash-dist-error` no banco em pt-br e en.
- Token de assets de `configuracao` `17b2322f500906e8`; o JS servido por HTTP é o minificado novo e contém `variaveis-excluidas`; `save-refused-outdated-form` no banco em pt-br e en.
- No tick natural das 18h20, as 7 tarefas minutárias (`comunicacao-fila-processar`, `checkout-pix-expirado`, `host-manager-atualizacao`, `host-manager-provisionamento`, `scheduling-expirar`, `subscriptions-crm-webhook`, `subscriptions-recorrencias-conferencia`) avançaram `ultimo_disparo` com `sucesso` (2 a 31 ms), sem mensagem de trava, trava perdida, resultado não gravado ou exceção no log, e sem conexão pendurada 30 s depois.
- Os outros quatro Labs ficaram iguais à fotografia anterior.

## 8. Não provado no Lab

- Botão "Sobrescrever": os 34 choques abertos do dev1 não foram tocados.
- Campos de controle e console na tela autenticada de variáveis, e qualquer salvamento ou exclusão real (o dev1 não tem credencial documentada).
- POST truncado real no Lab.
- Tarefas horárias depois do deploy, incluindo `subscriptions-trial-sem-cartao` (o tick seguinte era às 19h).
- A conexão da trava vista aberta e a sobreposição de dois ticks (o tick terminou antes da amostra).
- Envio real de e-mail em 465 e 587 (`EMAIL_ACTIVE=false`).
- "Disparar agora" pelo painel.
- `gestor/cron.php` com os chamadores reais que reabrem a conexão.
- MariaDB 10.x, proxy e banco remoto.
- Clique real no navegador em qualquer das telas alteradas (nenhum E2E cobre essas áreas).

## 9. Sobras

- [BL-182](../backlog/BL-182-email-secure-false-producao-autentica-texto-puro.md): `EMAIL_SECURE=false` em produção pode autenticar em texto puro.
- [BL-183](../backlog/BL-183-cron-trava-sem-prazo-alarme-e-fuso-cli.md): trava do cron sem prazo nem alarme, e fuso do PHP de linha de comando.
- [BL-184](../backlog/BL-184-configuracao-modulos-grandes-limite-post-e-csrf.md): módulos grandes não salvam no limite padrão do PHP; outros formulários perdem o CSRF no corte.
- [BL-185](../backlog/BL-185-sobras-da-req-442.md): demais sobras de `admin-atualizacoes`, `admin-cron`, documentação, testes e governança da memória.

### Anomalias observadas no Lab (nenhuma causada pela onda)

Registradas no BL-185.

- Site, `host-manager-atualizacao`: `E_WARNING` a cada tick, porque `/tmp/c2f-host-manager-update-worker.lock` dá "Permission denied" (arquivo do usuário `admin` desde 18/12; nos logs desde 21/12, 59 vezes no dia antes do deploy). A tarefa grava `sucesso` com `{"status":"locked"}`: pelo log ela nunca consegue a trava no dev1 e o status esconde isso. É sobra do Site.
- Medição visual: 1 de 74 mudou. Em `pages_index_search`, dois cartões vizinhos trocaram de altura sem mudança de estilo (hipótese não confirmada: ordem instável entre itens empatados).
- As duas páginas `instalacao-sucesso` (pt-br e en) são recriadas em toda atualização do Core (já no BL-172); `css:audit` não roda dentro do servidor (BL-180).
- Integração: `resources:sync --skip-css` deixa o manifesto do Tailwind defasado quando um PHP de módulo que é fonte do Tailwind muda, mesmo sem mudança de classe.

### Incidente

Durante a preparação do deploy, o token de API do Lab dev1 (`environment.json`) apareceu em claro na saída de ferramenta da sessão do agente. Não foi gravado em arquivo. A troca do token fica a critério do operador.

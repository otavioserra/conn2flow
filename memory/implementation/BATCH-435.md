---
id: "BATCH-435"
req: "REQ-425"
title: "Persistência de preferências em SQLite"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/integracao-core-pre-release"
commit: "7bbb7a854"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Reproduzir e corrigir a gravação de preferências em SQLite, mantendo compatibilidade com MySQL e Demo WASM."
---

# BATCH-435: REQ-425

Raiz: worktree `conn2flow-req373`. Origem: BL-118. [REQ-425](../human-requests/temas/onda-6/req-425.md). Publicação só no Lab v3.1, no pipeline único comum aos BATCH-433 a 435.

## Preflight

`mdd req preflight <item> --path <raiz da worktree>`, sem `--warn-only`, em 2026-12-23: REQ-425 código 0 (6 referências encontradas, 0 erros, 1 aviso `outside-roots` do caminho do repositório principal); BL-118 código 0 (1 encontrada, 0 erros, 0 avisos).

## Reprodução

Roteiros em `memory/raw/active/req425/`, só com bancos temporários e dados fictícios: `bl118-reproduzir.php` (migrations reais, banco do `demo:build-sqlite` ou MySQL) e `bl118-wasm.mjs` (Demo WASM no Chromium). Antes da correção, 16 conferências falhavam no SQLite do Windows (3.53.2) e do Lab (3.37.2), e no Demo WASM a largura do conteúdo e os favoritos respondiam 500 sem gravar.

## Causa

`banco_sqlite_dialeto()` só traduzia `SHOW TABLES` e `SHOW COLUMNS`. `ON DUPLICATE KEY UPDATE` chegava intacto ao SQLite, que recusa (`near "DUPLICATE": syntax error`), e `banco_query()` devolvia `false`.

- O defeito é da camada: atingia preferências, verificação do Gravatar, favoritos da topbar e o contador de requisições da API.
- Os índices únicos existem no SQLite, tanto pelas migrations quanto no banco do Demo. A chave composta não era a causa.
- O BATCH-383 dizia que nenhuma preferência gravava. As chaves `dashboard_*` gravavam, porque usam SELECT seguido de UPDATE ou INSERT.

## Efeito na API: indisponível → disponível

Sem conseguir contar, `api_rate_limit_check()` devolvia `null` e `api_route_request()` respondia 503 antes de olhar rota, token ou escopo. Em SQLite, a API que passa por esse ponto estava fora do ar. Medido por HTTP com `bl118-api-http.php` (Gestor completo, tokens fictícios):

| Pedido em `/_api/` | Antes | Depois |
|---|---|---|
| `status` e `health`, públicas | 503 | 200 |
| `admin-categorias`, sem token, PAT inválido ou JWT inválido | 503 | 401 |
| `admin-categorias`, PAT `read` | 503 | 200 |
| Gravar em `admin-categorias`: sem token / PAT só `read` | 503 / 503 | 401 / 403 |
| `system/update`: sem token / PAT `read` e `write`, sem `deploy` | 503 / 503 | 401 / 403 |
| `mcp`: sem token / PAT só `read` | 503 / 503 | 401 / 403 |
| Token na URL | 400 | 400 |

Autenticação e escopo continuam exigidos, e o limite de requisições passa a contar. No Demo, `/_api/` segue restrito a `/_api/demo/` (`demo_preparar_requisicao()`).

## Mudança

- `gestor/bibliotecas/banco-sqlite.php`: `banco_sqlite_upsert()` traduz `INSERT INTO ... VALUES ... ON DUPLICATE KEY UPDATE` para `ON CONFLICT DO UPDATE SET`, sem alvo, e `VALUES(coluna)` para `excluded."coluna"`. Sem alvo, vale para qualquer chave primária ou única, como no MySQL. Literais não mudam; o que não é reconhecido por inteiro volta intacto. MySQL e MariaDB não passam por aqui.
- Testes novos: `BancoSqliteUpsertReq425Test` (tradutor), `PreferenciasSqliteReq425Test` (código real sobre migrations reais) e um segundo teste em `demo-wasm.spec.js`.
- `Req373LoginEAvatarTest` passa a exigir 200 onde aceitava 200 ou 500. `Req373AparenciaRuntimeTest` perde a tradução simulada, que escondia o defeito. Comentários acertados em `Req399PreferenciaBancoRealTest` e `tests/Fixtures/req399/preparar.php`.
- Allowlist do Demo: só `bibliotecas/banco-sqlite.php` muda. Renovação com a coordenação.

## Provas

Rodadas em cópias isoladas do HEAD `742e03a28` com os arquivos deste lote; na cópia corrigida, a allowlist tinha o hash novo.

| Teste | Antes | Depois |
|---|---|---|
| `BancoSqliteUpsertReq425Test` (24) | 12 falhas | 24 passam |
| `PreferenciasSqliteReq425Test` (4) | 4 falhas | 4 passam |
| `Req373AparenciaRuntimeTest` (24) | 4 falhas | 24 passam |
| `Req373LoginEAvatarTest` (3) | 2 falhas | 3 passam |
| `demo-wasm.spec.js` (2) | 1 falha, 1 passa | 2 passam |

- Os casos "devolve intacto" do tradutor passam também antes: guardam contra tradução indevida.
- PHPUnit ligado a banco, SQLite, Demo, preferências, topbar e limite da API: 86 arquivos, 1119 testes, 0 falhas, 15 pulados por falta de mysqli, servidor de teste, GD com PNG ou ambiente Linux neste Windows.
- Lab (PHP 8.5.14, SQLite 3.37.2): os dois testes novos passam.
- MySQL 8.0.46, instância temporária própria já removida: roteiro completo grava e `Req399PreferenciaBancoRealTest` passa (49 asserções); log em `memory/raw/active/req425/bl118-mysql-8.0.46.log`. MariaDB 11.8.10, também temporária: roteiro completo grava (feito na fase de diagnóstico, com a primeira versão da tradução, que não roda nesse banco); sem log guardado.
- API em SQLite por HTTP, antes e depois: `bl118-api-base.log` e `bl118-api-fix.log`.

## Resíduos

- Aparência não pode ser ligada no Demo: `demo-wasm/request.php` não define `ADMIN_APPEARANCE_ENABLED` e a tabela `themes` fica vazia, porque `ThemesData` não está na allowlist. O teste do Demo confere a recusa (503) sem gravação. A gravação da Aparência em SQLite está provada por HTTP em `Req373LoginEAvatarTest`. Quem levar os temas ao Demo (BL-130) precisa trocar essa conferência.
- `/perfil-usuario/` não faz parte do pacote do Demo (403).
- No SQLite todas as atribuições da atualização usam os valores antigos; no MySQL valem em ordem (`n=n+1, m=n` difere). Nenhum uso atual depende disso; está registrado no código.
- Exige SQLite 3.35 ou mais novo (o Demo WASM traz 3.51.0). Em versão mais antiga a gravação continua recusada.
- No SQLite, `data_modificacao` não avança sozinha na atualização. Nenhuma leitura dela foi encontrada nas preferências.
- `TailwindRecursosTest::testCacheTailwindEvitaBuildNoHitEPreservaManifestEmBuildParcial` é intermitente e já era: 1 falha em 10 repetições da classe, com e sem a correção.
- A suíte completa não foi rodada aqui; fica para a bateria Linux final.

## Fechamento

Commit do lote: `7bbb7a854`. Versões de assets e 10 entradas da allowlist do Demo em `2aeae34d6`; ajustes de teste em `8ada540ac`. Commits locais.

- **Bateria Linux LF:** a 1ª rodada (`2aeae34d6`) teve 2 falhas, ambas de teste: corrida no `req423` (sublinhado das abas a 768 px) e prazo de 5 s no `req373-ponte-utilities` (agora 30 s). A 2ª, completa, em `8ada540ac`: PHPUnit 3253, 0 falhas, 12 pulados; Playwright 378, 0 falhas, 5 pulados; Vitest 1823, 0 falhas, 2 pulados; 400 s, código 0. Inclui `DemoWasmBundleTest` e `demo-wasm.spec.js` ([resumo](../raw/active/integracao-pre-release/bateria/resultados/8ada540ac/resumo.txt)). CI não executada.
- **Pipeline único no v3.1** (`8ada540ac`): código 0, 22,9 s, banco +0 ~0, 0 órfãos, `css:rebuild` 0 erros; o `ERROR DocumentRoot não informado` do build local é benigno ([log](../raw/active/onda-6/pipeline-v31.log)). `conn2flow.local` e o distribuído não foram tocados.
- **Bateria final** (`26f9f0a0b`): PHPUnit 3253, 0 falhas, 12 pulados; Playwright 397, 0 falhas, 14 pulados (9 são os de Firefox, que não existe no Lab Linux; no Windows passaram); Vitest 1824, 0 falhas, 2 pulados; 364 s ([resumo](../raw/active/integracao-pre-release/bateria/resultados/26f9f0a0b/resumo.txt)). CI não executada.
- **2ª publicação no v3.1** (`26f9f0a0b`, porque a 1ª conferência reprovou a repetição de CSRF em XHR/jQuery): código 0, 14,4 s, banco +0 ~0, foto igual ([log](../raw/active/onda-6/pipeline-v31-2.log)).
- **Conferência no Lab:** sem efeito visível no v3.1, que usa MySQL.

Homologado provisoriamente em 2026-12-23 por instrução do humano; a conferência é dele, no fim: [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

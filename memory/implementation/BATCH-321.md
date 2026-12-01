---
id: "BATCH-321"
title: "REQ-312 — Release oficial Gestor 3.0.21"
status: "published-pending-homologation"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-312"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Integra a gestão de idiomas ativos e publica o Gestor 3.0.21 com verificação do ZIP oficial."
summary_medium: "Reconciliação da main, merge da REQ-310, validação pré-release, publicação da tag e conferência do workflow e do pacote oficial."
---

# BATCH-321 — REQ-312 — Release oficial Gestor 3.0.21

- **Repositório e raiz** `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`.
- **Topologia e autonomia** `dupla` / `autonomo_monitorado`.
- **Briefing** [REQ-312](../human-requests/req-312.md).

## Live Todo List

- [x] Registrar seletivamente a memória de REQ-311 e REQ-312.
- [x] Reconciliar `main` e integrar a branch autorizada de REQ-310.
- [x] Atualizar a versão oficial, os Changelogs e os READMEs.
- [x] Executar Vitest, PHPUnit em export LF, minificação e lint.
- [x] Enviar `main` e a tag anotada `gestor-v3.0.21`.
- [x] Verificar o workflow, o ZIP oficial e a preservação das releases anteriores.
- [x] Registrar o recibo, atualizar o checklist e regenerar os índices de requisições e implementação.

## Rodada 1 — integração e validação pré-release

| Etapa | Evidência |
| --- | --- |
| Memória | `40c09bfb` registrou REQ-311, REQ-312, BATCH-320 e os ponteiros correspondentes. |
| Reconciliação | `fe900f71` preservou a linha local de `6c072a35` e a remota de `fff97fbf`. |
| Integração de REQ-310 | `b532501e` tem `fe900f71` e `f573fe26` como pais. Foi o único merge de branch de feature. Os três conflitos em `CURRENT.md`, `index.md` e `VALIDATION-CHECKLIST.md` foram resolvidos preservando os lotes envolvidos. Os índices de requisições e implementação foram regenerados pelo CLI. |
| Versão | `5787fb5aa80cf73f5c6fcdf499abf1d14153346b` elevou `gestor/config.php` a `3.0.21` e atualizou os dois Changelogs e READMEs. |
| Vitest (`npm test`) | 745/745 em 67 arquivos, código de saída 0. A suíte emitiu diagnósticos do Happy DOM sobre iframes e conexões de teste. |
| PHPUnit (`php vendor/bin/phpunit --configuration phpunit.xml`) | 2.108 testes, 22.909 asserções, zero falhas e erros, 11 skips, 4 depreciações da aplicação, 4 do PHPUnit, código de saída 0. PHP 8.5.8 e PHPUnit 11.5.55 em `git -c core.autocrlf=false archive` do commit de release, com SQLite em memória, junction para `vendor` da raiz e `OPENSSL_CONF` apontando para `extras/ssl/openssl.cnf` da instalação PHP. |
| Minificação (`php cli/c2f.php assets:minify --verificar`) | 75 fontes, zero derivados desatualizados, código de saída 0. |
| Lint | `php -l` nos 5 PHP modificados e `bash -n` nos 70 scripts Bash rastreados, sobre o export LF. Ambos passaram. |

## Rodada 2 — GitHub e pacote oficial

`origin/main` recebeu `5787fb5a`. A tag anotada `gestor-v3.0.21` tem objeto `28aa8c71c1129da88ed60a9416290cc710d9473a` e aponta para o mesmo commit. A execução foi disparada pelo push da tag. [Workflow 46639783692](https://github.com/otavioserra/conn2flow/actions/runs/46639783692)

- O workflow `release-gestor.yml` e o job `142615608134` concluíram em `success` em `2026-12-01T11:49:25Z`. A verificação da documentação, as migrações Phinx, PHPUnit, Vitest, Playwright, a geração do ZIP e a publicação passaram. A etapa de retirada de releases ficou `skipped`.
- A release estável `gestor-v3.0.21` (ID `464696501`) foi publicada em `2026-12-01T11:49:14Z`. [Release oficial](https://github.com/otavioserra/conn2flow/releases/tag/gestor-v3.0.21)
- O `gestor.zip` (asset `817191209`, 19.083.791 bytes) foi baixado junto com `gestor.zip.sha256`. O cálculo local, o arquivo de checksum e o digest da API do GitHub coincidiram em `107ba9fba1158f2b0cf99520b4488b514d8749d341be140fa020cb77c367e72f`.
- `config.php` declara `3.0.21`. Os sete arquivos foram conferidos byte a byte contra o commit da tag por SHA-256. O ZIP tem a raiz interna em `gestor/` do repositório, de modo que os caminhos internos são `config.php`, `bibliotecas/idiomas.php`, `modulos/admin-environment/admin-environment.php`, `modulos/admin-environment/admin-environment.min.js`, `db/data/PaginasData.json`, `db/data/VariaveisData.json` e `assets/minify-manifest.json` sem o prefixo `gestor/`.
- **DEC-136**. A comparação antes e depois preservou as 12 releases listadas e as sete referências de tags do Gestor, incluindo `gestor-v3.0.20` e `gestor-v3.0.19`. Para as nove releases do inventário detalhado, IDs de assets, tamanhos e digests também coincidiram.

## Handoff ao Macro-Arquiteto

Revisar o recibo de `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, REQ-312 / BATCH-321, topologia `dupla`, autonomia `autonomo_monitorado`. O release e o pacote passaram pelos critérios técnicos. A homologação humana da instalação continua pendente. Alterações locais concorrentes em configurações MCP e skills foram preservadas e ficaram fora dos commits do lote. O handoff está registrado neste arquivo porque o MCP Hub estava indisponível.

## Relatório de dificuldades e aprendizados (AI Workspace)

- **Contexto**. Consolidação da branch autorizada e publicação do Gestor 3.0.21 no Core.
- **Dificuldades**. Os conflitos ficaram nos três arquivos de memória previstos. O export já continha o `gestor/vendor` versionado, o que interrompeu a primeira tentativa de criar uma segunda junction antes de iniciar a suíte.
- **Skills**. `project-validation` e `c2f-shell-and-windows-traps` indicam como isolar falhas de fim de linha e OpenSSL. Os lotes anteriores documentam a receita de export LF. A preparação também seguiu as skills de execução, fluxo MDD, indexação, scripts, banco e governança documental.
- **Solução validada**. O export LF com o `gestor/vendor` versionado, junction somente para `vendor` da raiz e `OPENSSL_CONF` resultou em 2.108 testes com saída 0.
- **Melhoria para o AI Workspace**. Incluir essa receita e a conferência das dependências já versionadas na rotina de release para Windows.

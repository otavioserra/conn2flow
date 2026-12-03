---
id: "BATCH-338"
title: "Consolidação do Core e release gestor-v3.1.1"
status: "implemented-pending-review"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "Integra REQ-327 e REQ-328 por fast-forward e publica a versão 3.1.1 do Gestor."
summary_medium: "Validação pré-tag com documentação bilíngue, PHPUnit e Vitest.\nPublicação pelo GitHub Actions, sem deploy no Lab."
---

# BATCH-338 — REQ-329

Core `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Categoria B + Release, topologia `dupla`, autonomia `autonomo_monitorado`. [Requisição aprovada](../human-requests/req-329.md)

- [x] Integrar a ponta aprovada na `main` por fast-forward.
- [x] Preparar a versão, changelogs, READMEs e notas da release.
- [x] Validar documentação sincronizada, PHPUnit completo e Vitest.
- [x] Publicar `main`, `3.1` e a tag anotada.
- [x] Confirmar o workflow e a release Latest com os dois artefatos.
- [x] Registrar a entrega para revisão do Arquiteto Master.

## Integração e validação pré-tag

| Verificação | Evidência |
| --- | --- |
| Origem | `main` e `origin/3.1` conferidas em `f2f62377`. `git merge --ff-only` avançou `main` a `934d9278` na branch `feat/req-328-admin-environment-ui3-padronizacao`. Os oito commits do intervalo pertencem à REQ-327 e à REQ-328. A ponta de `feat/req-306-listagem-idiomas-e-ai-assistant` está fora da ancestralidade. |
| Documentação | Bloco Bash do step `Verify synchronized release documentation` executado localmente com `GITHUB_REF_NAME=gestor-v3.1.1` e `main`. Seção `[3.1.1] - 2026-12-03` conferida também no changelog PT-BR. `php -l gestor/config.php` e `git diff --cached --check` passaram. |
| PHPUnit | `composer test` em uma execução da suíte completa sobre exportação Git com LF. Linux, PHP 8.3.36, MySQL 8.0 descartável e `CONN2FLOW_TEST_BOOTSTRAP_CONFIG=1` / `CONN2FLOW_RUN_DB_TESTS=1`. 2.247 testes, 26.239 asserções, zero falhas e erros. Duas verificações opcionais do checkout irmão `conn2flow-site` puladas. O runner registrou uma depreciação PHP e quatro do PHPUnit. |
| Casos críticos | O XML JUnit confirma `TailwindRecursosTest` 28/28, `ExclusaoDadosReq323Test` (SQLite e hooks) 7/7, `PhinxMigrationsTest` 2/2 e `PublisherIndexWidgetTest` 10/10. |
| Vitest | `npm run test` passou com 775/775 testes em 73 arquivos. |
| Publicação Git | Commit seletivo `07af8ccd0730c685c7eb8311699369331a0b9d5a` (`release(core): prepara gestor-v3.1.1`). Push de `main`, `git merge --ff-only main` em `3.1` e push de `3.1`. Tag anotada `gestor-v3.1.1` (`3a5a94aac049db840d3fefb07ded71b1af838085`) publicada e conferida no mesmo commit. |

## Release

O workflow [Release Gestor 47130244991](https://github.com/otavioserra/conn2flow/actions/runs/47130244991) concluiu com sucesso em 2m35s. A execução aprovou a documentação sincronizada, PHPUnit, Vitest e Playwright, gerou os artefatos e publicou a [release gestor-v3.1.1](https://github.com/otavioserra/conn2flow/releases/tag/gestor-v3.1.1) em 2026-12-03 às 11h47 (Brasília).

A API do GitHub confirmou a versão como Latest. O `gestor.zip` de 19.307.595 bytes foi baixado com `gestor.zip.sha256` e conferido localmente. SHA-256 `51d0305e379f4a970de53a78335853f5f6bed2f3053c08537582154eb3480d23`. Sem deploy no Lab.

## Relatório para o Arquiteto Master (REQ-081)

A primeira rodada local revelou CRLF na exportação do Git para Windows, dependências de runner ausentes e dois testes de CLI que detectavam o contêiner. A segunda revelou que `opcache.save_comments=Off` removia metadados de quatro testes parametrizados. A rodada válida usou `git -c core.autocrlf=false -c core.eol=lf archive`, filesystem Linux, execução como usuário comum, `jq` e `rsync`, configuração PHP de log e `opcache.save_comments=1`. Os testes de CLI exercitaram os dublês de transporte em modo host, como no CI. O banco MySQL de teste foi descartado ao término.

Revisão do Arquiteto Master e homologação humana pendentes. Evidências neste lote, no [checklist](../validation/VALIDATION-CHECKLIST.md) e no workflow vinculado.

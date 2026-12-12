---
id: "BATCH-360"
title: "Release gestor-v3.1.9 com a REQ-349"
status: "in-progress"
date: "2026-12-12"
author: "executor"
target_repo: "conn2flow"
summary_short: "Release gestor-v3.1.9 a partir da main com a REQ-349; PHPUnit LF 2406 e Vitest 798 sem falhas antes da tag."
summary_medium: "Versão, CHANGELOGs, READMEs e demo-wasm.allowlist (config.php + dois hashes que a REQ-349 deixou desatualizados). Suíte completa no clone Linux LF do ssh lab antes da tag. Nenhum ambiente atualizado."
---

# BATCH-360 — REQ-350

Projeto `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, branch `main`; topologia dupla, autonomia autonomo_monitorado. Autorização do operador para commit seletivo na `main`, push e tag `gestor-v3.1.9`. Nenhum ambiente atualizado (beta, dev.snapphoton.com e produção ficam com a Site `REQ-223` e o operador); `ssh lab` só para testes. Sem `manager:update-all` (o procedimento de release não exige; a REQ-349 já está no Lab).

## Live Todo

- [x] Preparar versão 3.1.9 (`config.php`, CHANGELOGs, READMEs, `demo-wasm.allowlist`).
- [x] Suíte completa (PHPUnit + Vitest) no clone Linux LF antes da tag.
- [x] Commit seletivo, push da `main` e tag `gestor-v3.1.9`.
- [ ] CI verde e release Latest com `gestor.zip` e checksum conferidos.

## Rodada 1 — preparação

- Entrada: `main` = `origin/main` = `babcb366` (REQ-349 em `778b707d`). Tag `gestor-v3.1.9` inexistente no remoto; Latest `gestor-v3.1.8`.
- Pendentes alheios na árvore preservados e fora do commit: `memory/backlog/BL-071`, `BL-073..077`, `BACKLOG-INDEX.md`, `index.md`, `*.precompiled.css` (só EOL), `schema-metadata.json`, `.tailwind-build-manifest.json`. Nenhum derivado entrou no commit: o procedimento de release não os exige.
- Arquivos da release, como em `411fa646` + `1bb514c4`: `gestor/config.php` (3.1.9), `CHANGELOG.md`, `CHANGELOG-PT-BR.md`, `README.md`, `README-PT-BR.md` (selo e "Status/Situação") e `cli/demo-wasm.allowlist`.

## Rodada 2 — suíte antes da tag

- Clone Linux LF da `main` no `ssh lab` com o patch da release ([script](../raw/active/req350-linux.py), [patch](../raw/active/req350-validation.patch)); `vendor/` e `node_modules/` por symlink dos clones da REQ-345.
- 1ª execução: Vitest 798/798; PHPUnit **1 falha** — `DemoWasmBundleTest`: `DEMO_WASM_UNAPPROVED_CONTENT: assets/asset-versions.json` ([log](../raw/active/req350-tests-lf-1.log)). Causa: a REQ-349 (`778b707d`) alterou `gestor/assets/asset-versions.json` e `gestor/db/data/VariaveisData.json` sem renovar os hashes no allowlist. A conferência das 1.460 entradas contra os blobs da `HEAD` achou só essas duas. A `main` sem esta correção reprovaria o PHPUnit da CI.
- Correção dentro do commit da release: as duas entradas recebem o SHA-256 dos blobs LF da `HEAD` (`c7681297…f509` e `bfdb31f0…1311`); `config.php` recebe o hash LF da 3.1.9 (`2474ca41…ff4c`).
- **Final: PHPUnit 2.406 testes, 31.990 asserções, 0 falhas/erros** (7 pulados, 4 depreciações + 4 do runner), 1m44s. **Vitest 75 arquivos, 798 testes, 0 falhas.** [Log](../raw/active/req350-tests-lf.log). Linhas `SQLITE_QUERY_FAILED` no log são saída de testes do Demo, sem falha.
- Limite: a suíte do Lab roda sem `CONN2FLOW_RUN_DB_TESTS`/MySQL; os testes de banco e o Playwright ficam com a CI da tag.

## Release

Pendente da CI (preenchido na rodada seguinte).

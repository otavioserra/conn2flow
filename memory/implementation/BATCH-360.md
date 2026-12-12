---
id: "BATCH-360"
title: "Release gestor-v3.1.9 com a REQ-349"
status: "released-pending-review"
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
- [x] CI verde e release Latest com `gestor.zip` e checksum conferidos.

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

- Os logs `req350-tests-lf*.log` caem no `.gitignore` e ficam só na cópia local; o clone do teste está em `req350-linux-path.txt`.

## Rodada 3 — release

- Commit seletivo **`70ef736ed01c39b2a89714acb9b4abc0a5be185d`** (14 arquivos: os seis da release, os quatro de memória pedidos e os scripts/patch de evidência). O diff do commit nos seis arquivos da release é byte a byte igual ao patch testado (`diff -q` sem diferença). Tag anotada `gestor-v3.1.9` no mesmo commit; `git push --atomic origin main gestor-v3.1.9`. Sem `git add -A`/`.`, sem force push.
- Workflow [Release Gestor 48986827010](https://github.com/otavioserra/conn2flow/actions/runs/48986827010): **completed / success na 1ª tentativa**, 14:40:57 → 14:43:41 UTC (2m41s do job). Etapas não verdes: só a limpeza de tags/releases antigas, **skipped** (preservadas).
- Release [gestor-v3.1.9](https://github.com/otavioserra/conn2flow/releases/tag/gestor-v3.1.9) confirmada por `/releases/latest`: **Latest**, sem draft/prerelease. Assets: **gestor.zip 19.397.340 bytes** e **gestor.zip.sha256 65 bytes**. Download real, SHA-256 **`a5f60e280f40f75a98071a9c130588ec86046dd52f107c370514c41b4cfb0507`** igual ao `.sha256`.
- Dentro do ZIP: `config.php` = 3.1.9; `forms.widget.php`, `formulario.php`, `oauth.php`, `perfil-usuario.php` e `formulario.min.js` byte a byte iguais aos blobs da tag (REQ-349). [Verificação](../raw/active/req350-release-verify.py) · [resultado](../raw/active/req350-release-verified.json) · [workflow](../raw/active/req350-workflow.json).

## Limites e pendências

- Nenhum ambiente atualizado: Lab, beta.conn2flow.com, dev.snapphoton.com e produção intocados; nenhum `manager:update-all`, `project:deploy` ou `ssh prod`.
- Sem retirada de tag/release; sem worktree; pendentes alheios da árvore intactos.
- Revisão do Macro-Arquiteto e homologação humana pendentes. Atualização de beta/dev com a 3.1.9 fica com a Site `REQ-223` e o operador.

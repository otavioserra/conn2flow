---
id: "BATCH-357"
title: "Filtro global de idiomas nas listagens (REQ-306 / 4075ffcd) integrado na main e validado no Lab"
status: "homologated"
date: "2026-12-10"
author: "executor"
target_repo: "conn2flow"
summary_short: "4075ffcd portado na main sem ai-assistant; PHPUnit LF 2392 e Vitest 793 sem falhas; Lab Chromium 4/4."
summary_medium: "Filtro de idioma em 21 listagens do Core; versao interface 1.1.8; derivados recompilados; Lab conn2flow.local validado em admin-paginas e publisher-pages a 1280/390 px. Sem push, release ou producao."
---

# BATCH-357 — REQ-347

Projeto `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`; topologia dupla, autonomia autonomo_monitorado. Ambiente autorizado: somente Lab `conn2flow-site-local` (`conn2flow.local`). Sem push, sem release, sem `ssh prod`. Coordenada com o Site REQ-204 / BATCH-191.

## Live Todo

- [x] Portar fontes e testes do `4075ffcd` sobre a main `2131bb34`.
- [x] Recompilar derivados pelo pipeline (`assets:minify`, `resources:sync`) e renovar a allowlist demo.
- [x] PHPUnit completo Linux LF e Vitest sem falhas.
- [x] `manager:update-all --target=conn2flow-site-local --transport=ssh` (Categoria C, sem `--skip-css`).
- [x] Chromium 1280/390 px em `/admin-paginas/` e `/publisher-pages/`.
- [x] Commit seletivo na main (sem push; branch `feat/req-306-*` preservada).

## Rodada 1 — porte

- Entrada: main `2131bb34`; pendências alheias preservadas fora do lote: `BL-070`, `BACKLOG-INDEX.md`.
- Aplicadas por `git apply -3` as 33 fontes do `4075ffcd` (`ce1fb868..4075ffcd`), excluindo memória da REQ-306/307 e derivados (`*.min.js`, `*.precompiled.css`, `db/data/`, `asset-versions.json`, `minify-manifest.json`, `.tailwind-build-manifest.json`), que foram regenerados. Nenhum arquivo `ai-assistant` estava no commit.
- Único conflito: versão do asset `interface` (main 1.1.7, branch 1.1.6) → **1.1.8**.
- `./c2f assets:minify`: 1 gerado, 78 coerentes, 0 falhas. `./c2f resources:sync`: 5.192 recursos, 0 problemas; Tailwind 92 compilados (cascata esperada nas páginas que embutem `interface-listar-tailwind`).
- `cli/demo-wasm.allowlist`: 24 entradas renovadas, só de arquivos tocados por esta REQ, com SHA-256 dos bytes LF do clone Linux ([script](../../../raw/active/req347-allowlist.py)).

## Rodada 2 — testes (clone Linux LF no `ssh lab`)

- 1ª execução: Vitest 793/793; PHPUnit 2.392 com 1 falha `DemoWasmBundleTest` (`DEMO_WASM_UNAPPROVED_CONTENT: assets/asset-versions.json`) → allowlist renovada.
- **Final: PHPUnit focado `InterfaceListarTailwind` verde; suíte completa 2.392 testes, 31.822 asserções, 0 falhas/erros**, 7 pulados, 4 depreciações + 4 do runner (1m35s). **Vitest 74 arquivos, 793 testes, 0 falhas.** [Log](../../../raw/active/req347-tests-lf-final.log) · [script](../../../raw/active/req347-linux.py) · [patch testado](../../../raw/active/req347-validation.patch).

## Rodada 3 — Lab e Chromium

- Origem conferida: branch `main`, só arquivos desta REQ + pendências alheias de memória.
- `./c2f manager:update-all --target=conn2flow-site-local --transport=ssh`: **EXIT 0**, 6/6 etapas (minify, sync, migrações 226 OK, arquivos, banco, CSS derivado na VM, `dist/` remoto). O `ERROR DocumentRoot` da etapa 2 é o `dist/` local, benigno. [Log](../../../raw/active/req347-manager-lab.log).
- O pipeline só regravou o carimbo `generated_at` do `schema-metadata.json`; restaurado ao valor testado. Árvore final byte a byte igual ao patch testado.
- [Script Chromium](../../../validation/evidence-req347/lab.cjs) · [resultado](../../../validation/evidence-req347/lab-results.json): **4/4 casos verdes** (2 rotas × 1280/390 px).

| Rota | Todos | pt-br | en |
| --- | --- | --- | --- |
| `/admin-paginas/` | 1.055 (en + pt-br) | 800 (só pt-br) | 255 (só en) |
| `/publisher-pages/` | 985 (en + pt-br) | 761 (só pt-br) | 224 (só en) |

- Seletor "Idioma" na barra UI 3.0 com opções `Todas as línguas`, `en`, `pt-br`; coluna Idioma acrescentada; escolha persiste após recarregar (localStorage); 0 erros de console/pageerror; 0 respostas HTTP ≥ 400; rolagem horizontal 0 nas duas larguras. Prints: `admin-paginas-1280.png`, `admin-paginas-390.png`, `publisher-pages-1280.png`, `publisher-pages-390.png`.

## Observações para o revisor

- Comportamento portado fielmente da REQ-306: com mais de um idioma ativo, o padrão é **"Todas as línguas"** (rótulo pt-br; não "Todos os idiomas"); só com um idioma ativo a listagem cai no filtro pelo idioma atual. A REQ-347 menciona "padrão idioma atual" nos testes — se o desejado for abrir no idioma atual, é ajuste de contrato para nova REQ.
- O valor de `listLanguage` só é aceito se estiver em `$_GESTOR['languages']` (teste PHP da REQ-306 cobre valor malicioso).
- Branch `feat/req-306-listagem-idiomas-e-ai-assistant` preservada (contém também o trabalho REQ-307/ai-assistant, fora desta REQ).

## Pendências

- [ ] Revisão do Macro-Arquiteto e homologação humana no Lab.
- [ ] Release do Core (fora do escopo; aguarda homologação).

## Relatório para o AI Workspace (REQ-081)

1. **Contexto:** `conn2flow`, REQ-347 / BATCH-357, porte de commit antigo sobre main avançada + Lab.
2. **Dificuldades:** allowlist do Demo WASM quebra a suíte a cada mudança de biblioteca/derivado; o pipeline do Lab regrava `generated_at` depois dos testes, invalidando um hash aprovado.
3. **Lacunas nas skills:** `c2f-project-pipeline-and-tasks` não cita que `schema-metadata.json` está na allowlist e muda a cada sync.
4. **Solução validada:** aplicar fontes com `git apply -3` e regenerar derivados; renovar a allowlist só para arquivos tocados com hash do clone LF; comparar `git diff --binary` com o patch testado antes do commit.
5. **Sugestão:** acrescentar à skill de validação o passo "comparar árvore pós-pipeline com o patch testado" e um comando `c2f demo:allowlist --changed` para renovar as entradas tocadas.

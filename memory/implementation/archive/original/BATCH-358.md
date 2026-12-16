---
id: "BATCH-358"
title: "Editar/Clonar registro de outro idioma via record_lang sem trocar o idioma do painel"
status: "homologated"
date: "2026-12-10"
author: "executor"
target_repo: "conn2flow"
summary_short: "record_lang com allowlist; Editar/Clonar sem prefixo /<lang>/; badge UI 3.0; 21 módulos; PHPUnit LF 2398 e Vitest 795 sem falhas; Lab Chromium 4/4."
summary_medium: "gestor_idioma_registro() e gestor_idioma_registro_url() no gestor.php; interface.php carrega, valida, grava e redireciona no idioma do registro; listagem leva record_lang em Editar/Clonar; prefilter AJAX; asset interface 1.1.10. Lab conn2flow.local validado em admin-paginas e publisher-pages a 1280/390 px. Sem push, release ou produção."
---

# BATCH-358 — REQ-348

Projeto `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`; topologia dupla, autonomia autonomo_monitorado. Ambiente autorizado: somente Lab `conn2flow-site-local` (`conn2flow.local`). Sem push, sem release, sem `ssh prod`. Coordenada com o Site REQ-205 / BATCH-192.

## Live Todo

- [x] Helper `gestor_idioma_registro()` (allowlist `$_GESTOR['languages']`) e `gestor_idioma_registro_url()`.
- [x] Listagem: Editar/Clonar de outro idioma com `?id=…&record_lang=<lang>`, sem prefixo `/<lang>/`.
- [x] `interface.php`: carregamento, unicidade (inclui AJAX `verificar-campo`), backup, `action`, aviso UI 3.0.
- [x] 21 módulos do Core: consultas, INSERT, selects dependentes e redirects pós-salvar no idioma do registro.
- [x] Derivados (`assets:minify`, `resources:sync`) e allowlist do Demo WASM.
- [x] PHPUnit Linux LF e Vitest sem falhas.
- [x] `manager:update-all` no Lab e Chromium 1280/390 px.
- [x] Commit seletivo na main (sem push).

## Rodada 1 — implementação

- **Helper** ([gestor.php](../../../../gestor/bibliotecas/gestor.php)): `gestor_idioma_registro()` lê `$_REQUEST['record_lang']` e só o aceita se for string presente em `$_GESTOR['languages']`; senão devolve `$_GESTOR['linguagem-codigo']`, que **nunca é alterado**. `gestor_idioma_registro_url($url)` acrescenta `record_lang` (respeitando `?`, `&` e `#`) só quando o registro é de outro idioma.
- **Listagem** ([interface-listar-tailwind.js](../../../../gestor/assets/interface/interface-listar-tailwind.js)): ações com `url` `editar/` ou `clonar/` (sem `opcao`) em linha de outro idioma permitido mantêm a rota do painel e recebem `record_lang`. Excluir/status (`listLanguage`, rota do idioma) e outras ações (`view/`, `variaveis/`) ficam como na REQ-347. Idioma fora da allowlist continua sem link.
- **interface.php**: `interface_modulo_variavel_valor()`, histórico de backup e `interface_verificar_campos()` (usado pelo AJAX `verificar-campo` e pela validação no servidor) filtram por `gestor_idioma_registro()`; os 6 `#form-action#` passam por `gestor_idioma_registro_url()`; `interface_idioma_registro_aviso()` injeta no topo do formulário de editar/clonar o aviso `c2fc-alerta c2fc-alerta-info` (legado: `ui info message`) com textos de `variables.json` (`record-language-editing|cloning|hint|name-pt-br|name-en`). Versão do asset `interface` 1.1.8 → **1.1.9**.
- **AJAX**: `$.ajaxPrefilter` em `interface.js` e `interface-tailwind.js` acrescenta `record_lang` às chamadas jQuery da mesma origem quando a página o traz (validação de unicidade, buscas e templates dos módulos); `fetch` de backup/histórico do runtime Tailwind também.
- **21 módulos**: dentro de `*_editar`/`*_clonar`, 176 linhas trocadas para `gestor_idioma_registro()` (WHERE, `language` do INSERT, selects de layouts/módulos/templates/publicadores) e redirects para `/editar/` envolvidos por `gestor_idioma_registro_url()`. Helpers do registro chamados por essas telas também (templates, publicadores, páginas, `insert_common_fields`, AJAX de busca/carga): 60 linhas. Mantidos no idioma do painel: `$modulo['resources'][linguagem-codigo]` (UI), `*_adicionar`, listagens (`interfaces_padroes`, `listar_cabecalho`), `*_visualizar`, `forms-submissions`, `modulos_variaveis` e o filtro de hooks do catálogo de `usuarios-perfis`.
- `./c2f assets:minify`: 3 gerados, 76 coerentes, 0 falhas. `./c2f resources:sync`: 5.202 recursos, 0 problemas; Tailwind 42 recompilados por mudança de fingerprint (PHP de módulo é fonte), `output_hash` inalterado.
- `cli/demo-wasm.allowlist`: 25 entradas renovadas, só arquivos deste lote, SHA-256 LF do clone Linux ([script](../../../raw/active/req348-allowlist.py)).

## Rodada 2 — testes (clone Linux LF no `ssh lab`)

- Novos: [IdiomaRegistroReq348Test.php](../../../../tests/Unit/PHP/IdiomaRegistroReq348Test.php) + [fixture](../../../../tests/Fixtures/idioma-registro-req348.php) — allowlist (válido, ausente, inválido, SQLi, array, vazio), painel preservado, URL com/sem query e fragmento, SQL de carregamento e de duplicidade em `en`, aviso só em editar/clonar de outro idioma, variáveis nos dois idiomas, varredura estática dos 21 módulos e dos `form-action`. Vitest: Editar/Clonar com `record_lang` sem prefixo, mesmo idioma sem parâmetro, `view/` mantém prefixo, idioma fora da allowlist sem link; prefilter AJAX.
- 1ª execução: Vitest 795/795; PHPUnit 3 falhas — `DemoWasmBundleTest` (allowlist) e duas fixtures que avaliam `usuarios-perfis` com stubs próprios (`Req196ComponentRender.php`, `UsuariosPerfisHooksReq316Test.php`) sem o helper novo → stubs acrescentados.
- **Final: PHPUnit 2.398 testes, 31.944 asserções, 0 falhas/erros** (7 pulados, 4 depreciações + 4 do runner). **Vitest 74 arquivos, 795 testes, 0 falhas.** [Log](../../../raw/active/req348-tests-lf-final.log) · [script](../../../raw/active/req348-linux.py) · [patch testado](../../../raw/active/req348-validation.patch).

## Rodada 3 — Lab e Chromium

- Origem conferida: branch `main`; fora do lote: `BL-070`, `BACKLOG-INDEX.md` e `.precompiled.css` com diferença só de EOL (pré-existentes).
- `./c2f manager:update-all --target=conn2flow-site-local --transport=ssh`: **EXIT 0** (sync, migrações 226 OK, hooks 133, CSS derivado na VM, `dist/` remoto). `ERROR DocumentRoot` é o `dist/` local, benigno. [Log](../../../raw/active/req348-manager-lab.log).
- O pipeline só regravou o `generated_at` do `schema-metadata.json`; restaurado ao valor testado. Árvore final igual ao patch testado.
- [Script Chromium](../../../validation/evidence-req348/lab.cjs) · resultados [admin-paginas](../../../validation/evidence-req348/admin-paginas-results.json) e [publisher-pages](../../../validation/evidence-req348/publisher-pages-results.json): **4/4 verdes**.

| Rota / largura | Link Editar | Painel | Aviso | Salvar (1280) | Erros |
| --- | --- | --- | --- | --- | --- |
| `/admin-paginas/` 1280 e 390 | `/admin-paginas/editar/?id=docs-whats-new-2.10&record_lang=en` | `pt-br` (lista, editar, clonar) | "Editando/Clonando registro em: English (en)" | POST `/admin-paginas/editar/?record_lang=en` → 302 → volta com `record_lang=en`, mesmo registro | 0 console, 0 HTTP ≥ 400 |
| `/publisher-pages/` 1280 e 390 | `/publisher-pages/editar/?id=docs-whats-new-2.10&record_lang=en` | `pt-br` | idem | POST `/publisher-pages/editar/?record_lang=en` → 302 | 0 / 0 |

- Formulário carrega o registro `en` ("2.10 series"); `action` com `record_lang=en`; Clonar só aberto (sem gravar); rolagem horizontal 0. Prints `*-editar-1280.png`, `*-editar-390.png`, `*-clonar-1280.png`, `*-clonar-390.png`.

## Rodada 4 — rota `edit/` e margem do aviso

- **Achado ao auditar o Site (REQ-205)**: `products` e `product-types` usam a rota `edit/` (opção `editar`); o regex da listagem só aceitava `editar/`/`clonar/` → passa a aceitar `edit/` e `clone/` (Vitest cobre).
- **Retorno do operador no Lab**: o aviso ficava encostado no elemento seguinte (URL da página em admin-paginas, rótulo Nome em layouts/componentes). Regra geral em `controles.css`: `.c2fc-alerta[data-record-lang] { margin-bottom: 16px; }`. Asset `interface` 1.1.9 → **1.1.10**.
- Derivados: `assets:minify` (1 gerado), `resources:sync` (0 problemas, 0 Tailwind recompilado); allowlist Demo WASM: 7 entradas ([script](../../../raw/active/req348r4-allowlist.py)).
- **PHPUnit Linux LF 2.398 testes, 31.955 asserções, 0 falhas; Vitest 795/795.** [Log](../../../raw/active/req348r4-tests-lf-final.log) · [patch](../../../raw/active/req348r4-validation.patch).
- `manager:update-all --target=conn2flow-site-local --transport=ssh` **EXIT 0** ([log](../../../raw/active/req348r4-manager-lab.log)); `generated_at` restaurado; árvore igual ao patch testado.
- Chromium 1280/390 em `/admin-paginas/`, `/admin-layouts/` e `/admin-componentes/`: **6/6 verdes**, espaço medido entre o aviso e o elemento seguinte = **16 px** (editar e clonar), painel pt-br, salvar 302 com `record_lang=en`, 0 erros. Resultados `admin-layouts-results.json`, `admin-componentes-results.json`.

## Observações para o revisor

- O salvar no Lab foi sem alteração de campos (gera nova versão/backup do registro `en` de teste, nada além).
- AJAX por `fetch` próprio de módulos não passa pelo prefilter; nenhum dos 21 módulos usa `fetch` (todos `$.ajax`).
- `interface-v2` (asset separado) não foi alterado: nenhum dos 21 módulos o usa.
- O idioma do registro no clone é o de origem (`record_lang`); trocar o idioma de um registro existente continua fora do escopo.

## Pendências

- [ ] Revisão do Macro-Arquiteto e homologação humana no Lab.
- [ ] Release do Core (fora do escopo).
- [ ] `BATCH-INDEX.md` segue acima de 10 linhas ativas (já estava): poda/arquivamento fica com o Arquiteto.

## Relatório para o AI Workspace (REQ-081)

1. **Contexto:** `conn2flow`, REQ-348 / BATCH-358, helper de Core + 21 módulos + Lab.
2. **Dificuldades:** classificar ~320 usos de `$_GESTOR['linguagem-codigo']` entre UI e dado do registro; fixtures de teste que avaliam módulos com stubs quebram quando o módulo passa a chamar helper novo do Core.
3. **Lacunas nas skills:** `c2f-multilingual-system` não distingue idioma do painel × idioma do registro; `c2f-agent-visual-inspection` não avisa que o Git Bash converte argumentos `/rota/` em caminho Windows (usar `MSYS_NO_PATHCONV=1`).
4. **Solução validada:** troca dirigida por escopo de função (`*_editar`/`*_clonar` + helpers do registro), varredura estática em teste PHPUnit para impedir regressão; prefilter jQuery cobre os AJAX dos módulos sem tocar em cada JS.
5. **Sugestão:** registrar em `c2f-multilingual-system` a regra "UI = `linguagem-codigo`; dado do registro = `gestor_idioma_registro()`" e em `c2f-agent-visual-inspection` o `MSYS_NO_PATHCONV=1`.

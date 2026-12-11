---
id: "BATCH-359"
title: "REQ-349 — widget forms sequenciado, omit_fields/submit_label e filtro oauth.usuario-novo"
status: "implemented-pending-review"
date: "2026-12-11"
author: "executor"
target_repo: "conn2flow"
summary_short: "Par Core da Site REQ-209: sequência de forms na mesma página e em páginas encadeadas, omissão de campos e gancho de cadastro OAuth."
---

# BATCH-359 — REQ-349

Branch `feat/req-349-forms-sequencia-e-oauth-signup`, criada da `main` limpa (`1bb514c4`). Topologia `dupla`; autonomia `autonomo_monitorado`. Somente o Lab. Sem push de release e sem produção.

## Arquivos

| Arquivo | Mudança |
| --- | --- |
| `gestor/modulos/forms/forms.widget.php` | `forms_widget_sequencia*`, `forms_widget_next_url` (só caminho interno), `forms_widget_submit_label`, `forms_widget_omit_lista`; `omit_fields`/`submit_label` em `forms_widget_render_inline`. |
| `gestor/modulos/forms/forms.json` | 1.1.5 → 1.1.6; variável `sequence-progress` (pt-br/en). |
| `gestor/bibliotecas/formulario.php` | `formulario_sequencia_registrar()` (token por `hash_equals` contra a sessão), `sequence` em `fields_values` e `sequence_token` no JSON. |
| `gestor/assets/interface/formulario.js` (+ `.min.js`, `minify-manifest.json`) | `advanceSequence()` antes do redirect: próxima etapa, evento `c2f:forms-sequence-step` ou `next_url` com `c2f_seq`. |
| `gestor/bibliotecas/oauth.php` | `email_verified` no retorno de `oauth_authenticate_code`. |
| `gestor/modulos/perfil-usuario/perfil-usuario.php` | Filtro `perfil-usuario/oauth.usuario-novo` no callback, com verificação de status `A` e e-mail da conta criada. |
| `cli/demo-wasm.allowlist` | Hashes dos arquivos listados alterados. |
| `tests/Fixtures/req349-forms-sequencia.php`, `tests/Unit/PHP/Req349FormsSequenciaTest.php`, `tests/Unit/JS/formulario.sequence-req349.test.js` | Novos testes. |

## Rodada 1 — validação

| Comando | Resultado |
| --- | --- |
| PHPUnit focado (`Req349`, forms, formulario, oauth, MinifyDerivados, DemoWasm) | 59/59 |
| PHPUnit completo (Windows) | 25 falhas, **todas presentes também na `main` intacta** (comparação de listas vazia); nenhuma nova. |
| Vitest completo | 798/798 |
| Lab (`project:update-all conn2flow-site-req209-lab`, lote misto) | EXIT 0; hook `oauth.usuario-novo` registrado no banco do Central. |
| Chromium no Lab (roteiro do Site `memory/validation/req209/validate.cjs`) | Sequência na mesma página 1280/390 (3 etapas, token único, sem IDs duplicados, redirect final) e páginas encadeadas A→B com `c2f_seq`: aprovadas dentro das 94/94 verificações da Site REQ-209. |

## Pendências

- Revisão do Macro-Arquiteto e homologação humana.
- Consentimento real Google/Meta não automatizável: roteiro humano em `conn2flow-site/memory/PENDENCIAS-HUMANAS.md`.
- Release do Core só após homologação (a Site REQ-209 depende deste Core no Lab).

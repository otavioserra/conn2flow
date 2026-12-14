---
id: "BATCH-361"
title: "REQ-351 — Diagnóstico da lentidão do pipeline do CLI e instrumentação de tempo por etapa"
status: "pronto-para-homologacao-humana"
date: "2026-12-14"
author: "executor"
target_repo: "conn2flow"
req: "REQ-351"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
summary_short: "Diagnóstico das suspeitas de lentidão, cronômetro por etapa no CLI (StageTimer) e medições de pipeline nos Labs; revisão aprovada."
summary_medium: "Entregue junto do commit 47197b11 (com a REQ-355/4A) na worktree conn2flow-req352. A demora está na compilação de recursos a frio (1 min 26 s) e no project:deploy a frio (6 min 58 s, etapa opaca). Diagnóstico completo em memory/raw/active/req351/diagnostico.md. Sem push, release ou produção."
---

# BATCH-361 — REQ-351 (diagnóstico de lentidão do pipeline)

Projeto `conn2flow`, raiz original `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Worktree temporária
`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352`, branch `feat/req-352-ui3-conformidade-e-navegacao`, a mesma
dos lotes [BATCH-362](BATCH-362.md) a [BATCH-364](BATCH-364.md) (concorrência multi-agente registrada neles; junctions de
`vendor` e `node_modules` apontam para a raiz original, a remover só após homologação). Requisição:
`memory/human-requests/req-351.md` (na raiz original). Topologia: orquestrador com subagentes. Autonomia: autônomo
monitorado. Status: **pronto para homologação humana**.

## Live Todo

- [x] Diagnóstico das 6 suspeitas, com parecer e evidência.
- [x] `StageTimer` e tempo por etapa em `manager:update-all`, `project:update-all`, `project:deploy`, `resources:sync`, `css:rebuild` e `db:test`.
- [x] Medições de pipeline (frio/quente) nos dois Labs e das suítes.
- [x] Revisão independente.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

## Entregas

- `cli/src/Support/StageTimer.php` (novo) e uso nos seis comandos; `cli/c2f.php` desliga buffers de saída.
- Teste `tests/Unit/PHP/StageTimerReq351Test.php`.
- Diagnóstico em `memory/raw/active/req351/diagnostico.md` (tempos, parecer por suspeita, medições, correções ordenadas).

## Commits (base `342f9a70`, sem push)

| Hash | Conteúdo |
| --- | --- |
| `47197b11` | REQ-351 + REQ-355/4A: tempo por etapa no CLI, subprocesso de banco, TLS estrito e leitura de processos sem travar |

## Medições (14/12/2026, Lab)

| Comando | Tempo |
| --- | --- |
| `manager:update-all --target=conn2flow-site-local` | 1ª (fria) 1 min 47 s (resources:sync 1 min 26 s); 2ª 14,7 s; 3ª 9,5 s |
| `manager:update-all --target=conn2flow-site-distribuido-lab` | 14,9 s |
| `project:deploy conn2flow-site-req242-lab` | 1ª 6 min 58 s (etapa única); 2ª 31,9 s; 3ª 31,7 s |
| `css:rebuild --project=conn2flow-site-req242-lab` | 6,3 s / 1,7 s / 1,6 s |
| `resources:sync` (Core) | 1,7 s / 1,6 s / 1,6 s |
| PHPUnit completo (clone LF) | 1 min 43 s, 2668 testes, 0 falhas |
| Vitest | 961 testes em 6,7 s |

**Conclusão:** a demora está na primeira compilação de recursos a frio (`Data.json`) e no `project:deploy` a frio, cujo
`deploy-project-v2.sh` é uma etapa opaca de 7 min. Próximo passo: instrumentar as subetapas do script (zip, upload,
aplicação no servidor).

## Revisão

Revisão independente: **aprovada**. Medições concluídas.

## Pendências e defeitos conhecidos

- Cosmético: falta quebra de linha após a saída do `assets:minify` (`(-54%)[etapa 1/6]`).
- Cosmético: linhas do `css:rebuild` aninhado aparecem duplicadas (recuadas e não recuadas).
- Instrumentar `deploy-project-v2.sh`; demais correções ordenadas na seção 6 do diagnóstico (remoção de `conn2flow-site/temp/req167-*` só com confirmação do operador, DEC-136).

## Encerramento

Sem push, tag, release, beta ou produção. Revisão do Macro-Arquiteto e **homologação somente do humano**.

---
id: "BATCH-355"
title: "REQ-341 — ai:archive-memory v2 (recursivo, layout dual, catálogo temático, higiene de raw/)"
status: "HOMOLOGATED"
date: "2026-12-10"
author: "executor"
target_repo: "conn2flow"
summary_short: "ai:archive-memory v2 entregue no commit f9da7d51; fechamento do lote com MemoryDualReq266Test em 49 skills e ai:sync exigindo c2f-infra-health-check."
summary_medium: "Frentes 1–5 da REQ-341 implementadas em f9da7d51. Neste fechamento: --help confirmado com o suporte v2 recursivo/dual, MemoryDualReq266Test atualizado de 48 para 49 skills e REQUIRED_SKILLS do ai:sync ganhou c2f-infra-health-check (REQ-103)."
---

# BATCH-355 — REQ-341

- Repositório `conn2flow` (`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`), branch `feat/req-341-archive-memory-v2-recursive-dual`.
- Requisição: [REQ-341](../../../human-requests/archive/original/req-341.md). Topologia dupla, autonomia supervisionado.
- **Numeração:** o lote previsto na REQ era `BATCH-350` (já ocupado pela REQ-342); o operador aprovou `BATCH-355`.
- Árvore compartilhada: o trabalho da REQ-345 / BATCH-354 (outro agente) segue sem commit e **não** foi tocado.

## Live Todo List

- [x] Ler `CURRENT.md` e `req-341.md`
- [x] Frentes 1–5 implementadas (commit `f9da7d51`)
- [x] `--help` expõe o suporte v2 recursivo/dual
- [x] `MemoryDualReq266Test`: 48 → 49 skills
- [x] `ai:sync`: `REQUIRED_SKILLS` inclui `c2f-infra-health-check`
- [x] Testes focados verdes (21/21)
- [x] Suíte completa (ver resultado abaixo)
- [x] Atualizar `req-341.md`, `CURRENT.md`, `BATCH-INDEX.md`
- [x] Commit seletivo

## Evidências

| Item | Resultado |
| --- | --- |
| `php cli/c2f.php ai:archive-memory --help` | Mostra recursão em pastas canônicas/temáticas, `archive/original/` + `archive/compacted/index.md`, bloco `THEMATIC-FOLDERS`, `--no-recursive`, `--no-root-index`, `--prune-raw`, `--repair-links`, `--status`, alerta de evidência pesada (DEC-136). |
| PHPUnit `MemoryDualReq266Test` + `MemoryArchiveReq341Test` + `MemoryArchiveReq090Test` | OK — 21 testes, 192 asserções. |
| PHPUnit suíte completa | Ver seção "Suíte completa". |

## Mudanças deste fechamento

- `tests/Unit/PHP/MemoryDualReq266Test.php`: `testSyncRequiresAll49SkillsAcrossTheFiveKits`, `assertCount(49)` e linhas `49/49/49`.
- `cli/src/Commands/AiSyncCommand.php`: `c2f-infra-health-check` em `REQUIRED_SKILLS`. Sem isso o teste de 49 skills não fecha, pois o comando contava 48 exigidas.

## Pendências e riscos para o revisor

1. **Contrato nas skills:** com a skill agora exigida, `php cli/c2f.php ai:sync` na árvore real avisa `⚠ Incomplete` porque `c2f-infra-health-check/SKILL.md` não tem o bloco `# ⚡ Gatilho Obrigatório` (49/49 presentes, 48 com contrato). A skill vem da matriz (REQ-103), está **não rastreada** em `.cursor`, `.gemini`, `.github` e `.codex` (ignorada em `.claude`) e não foi alterada nem incluída neste lote. Correção na matriz ou decisão do operador.
2. `MemoryDualReq266Test` lê `.gemini/skills/` real; num checkout limpo só passa com a skill versionada (item 1).
3. Sem push, deploy ou release. Homologação é do humano.

## Su�te completa

- Windows/PHP 8.5.8: 2390 testes, 1 erro e 24 falhas, nenhuma em Memory*/AiSync/ArchiveMemory. Erro: `CoreHelpersTest::testCriptografiaBasicaComChavesRsa` (`openssl_pkey_get_details`, tamb�m derruba `DemoSqliteSeedTest`). Falhas: Dashboard (Lousa/Widgets, REQ-247/251/258), `TailwindRecursosTest`, `CssRegeneracaoTest`, `ManutencaoReq210Test`.
- N�o rodei baseline sem as minhas altera��es; a atribui��o ao ambiente Windows/OpenSSL � infer�ncia pela �rea, n�o prova. A BATCH-354 reporta su�te verde no Linux LF. Revisor: confirmar no Linux/Lab.
- Escopo da REQ (focada + regress�o CLI de mem�ria): 28/28 (21 do trio acima + demais testes `Memory*`) verdes.

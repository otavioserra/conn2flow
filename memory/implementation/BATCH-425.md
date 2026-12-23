---
id: "BATCH-425"
req: "REQ-415"
title: "Atualização do Demo WASM"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-415-420-temas-onda-5"
base: "d84ff8ba1"
commit: "4efe8b7a1"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Cinco migrations fora da allowlist faziam a atualização do Demo ser desfeita; incluídas, com teste que reprova se faltar alguma."
---

# BATCH-425: REQ-415

Raiz: worktree `conn2flow-req373`. Commit separado da fila visual.

## Causa

Não é corrida do Service Worker nem particularidade do Linux: a falha é determinística e ocorreu 3/3 também no Windows. A allowlist do Demo levava 114 das 119 migrations, e `schema-metadata.json` já citava `themes` e `themes_languages` (REQ-373). Com a tabela ausente, `demo_mesclar_recursos` (`gestor/bibliotecas/demo-snapshot.php`) lançava `DEMO_RESOURCE_KEY_INVALID`, a atualização era desfeita e o visitante ficava na versão antiga.

`gestor-v3.3.0` não tem o defeito (o `schema-metadata.json` da tag não cita os temas); a próxima release teria. Isto apura a pendência "sem causa apurada" do BATCH-410.

## Mudança

- `cli/demo-wasm.allowlist`: as cinco migrations que faltavam.
- `tests/Integration/Req415DemoMigracoesTest.php`: reprova se alguma migration ficar fora do pacote.

## Antes e depois

| `demo-wasm.spec.js` | Antes | Depois |
| --- | --- | --- |
| Linux | 6 falhas em 6 | 8 de 8 passam |
| Windows | 3 falhas em 3 | 5 de 5 passam |

## Provas

- Atualização real de um visitante, de 114 para 119 migrations: 3 de 3.
- `Req415DemoMigracoesTest`: 1 teste, 2 asserções, 0 falhas.
- Playwright completo no Linux (Ubuntu 22.04 em WSL): 323 passam, 2 falham e 9 pulados. As 2 falhas são de `req398-leitor-pdf.spec.js:254` e ocorrem sem a mudança.
- Evidências em `memory/raw/active/req415/`.

## Revisão independente

Aprovada. O revisor refez a passagem de `v3.3.0` para a correção, com os dados preservados.

## Limites e não provado

- A CI usa Ubuntu 24.04; não foi rodada.
- `ThemesData.json` está fora do pacote: o Demo não oferece temas.
- Uma migration futura com data anterior a `20261221120000` quebraria o prefixo do histórico do visitante.
- Depois de publicado o pacote, a correção é para a frente.

## Reversão

Antes de publicar: reverter `4efe8b7a1`, o que traz o defeito de volta. Depois de publicado, corrigir para a frente.

## Modelos

Executor Opus 5.6; revisor Opus 5.6.

## Fechamento

Commits comuns, pipeline e bateria Linux no [BATCH-426](BATCH-426.md#fechamento).
- Bateria Linux: `demo-wasm` 1 de 1.
- Lab: não se aplica. CI não executada.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

---
id: "BATCH-362"
title: "REQ-352 — Conformidade UI 3.0, escala tipográfica e nova navegação no Core"
status: "implemented-pending-review"
date: "2026-12-13"
author: "executor"
target_repo: "conn2flow"
summary_short: "Motor UI 3.0 (select blindado, tokens tipográficos, cinco componentes de navegação) e conformidade dos módulos em três partições; Vitest 926/926, Chromium 48 medições sem erro; sem push, release ou produção."
summary_medium: "Fases 0 a 3 por orquestração em ondas na worktree conn2flow-req352. Guarda Ui3ComplianceGuard permanente, paleta Ctrl+K com módulos distribuídos e foco no iframe, Labs Central e Distribuído atualizados. PHPUnit completo com 29 falhas conhecidas e 2 novas corrigidas, sem repetir a suíte completa depois."
---

# BATCH-362 — REQ-352

Projeto `conn2flow`, raiz original `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Topologia: orquestrador com
subagentes (Fase 0 auditoria, Fase 1 fundação, Fase 2 remediação por partições disjuntas, Fase 3 validação pelo
Orquestrador). Autonomia: Autônomo Monitorado. Par da `conn2flow-site:REQ-242`. Lote irmão: [BATCH-363](BATCH-363.md)
(REQ-353), mesma branch e mesmos commits. Relatório: [UI3-AUDIT-CORE-REQ352](../reports/UI3-AUDIT-CORE-REQ352.md).
Requisição: [req-352](../human-requests/req-352.md).

## Worktree

- **Raiz original:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. **Temporária:**
  `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352`, branch `feat/req-352-ui3-conformidade-e-navegacao`
  (base `main` em `a809ab3b`).
- **Motivo:** concorrência multi-agente comprovada no mesmo repositório (outro agente na árvore principal, com a
  `req-351` não versionada e `CURRENT.md` modificado).
- **Junctions:** `vendor` e `node_modules` apontam para `conn2flow\`. Remover só após homologação: desfazer as
  junctions antes, auditar trabalho único e integração na `main`, então `git worktree remove` e `git worktree prune`.
  Nunca com força sobre trabalho não integrado.

## Live Todo

- [x] Fase 0 — auditoria UI 3.0 do motor e dos 37 módulos (somente leitura).
- [x] Fase 1 — motor: select blindado, tokens tipográficos, componentes de navegação.
- [x] Fase 2 — remediação das partições A, B e C.
- [x] Consolidação — guarda ampliado, título 22 px, Ctrl+K no iframe, ícones no mapa Lucide.
- [x] Fase 3 — suítes, pipeline nos Labs, Chromium 1280/390.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

## Commits (base `main` a809ab3b, sem push)

Compartilhados com o BATCH-363; aqui os que carregam a REQ-352.

| Hash | Conteúdo |
| --- | --- |
| `41afaded` | Auditorias da Fase 0 (UI 3.0 e segurança) |
| `bdedbfdc` | Fase 1: motor UI 3.0 (select blindado, tipografia, subnav, trilha, drawer, paleta Ctrl+K, passos e filtros) |
| `c076b31b` | Fase 2 partição A: `admin-comunicacao` com `<dialog>`, diálogos, alertas, selects, abas |
| `6a1932d8` | Fase 2 partição B: 58 barras de abas, 12 selects, tokens de fonte em galleries e menus |
| `4756a561` | Fase 2 partição C: `avisar()`/`confirmReset()` com reserva nativa na página pública, abas de perfil, equipe, perfis e cookies, selects do perfil |
| `2c776079` | Guarda `Ui3ComplianceGuard` (`EXCECOES_SELECT` 11 com teto 11, `EXCECOES_ABAS` 0), título de página 24 para 22 px, Ctrl+K no iframe distribuído por `postMessage` |
| `24530f46` | Ícones `bot`, `log-out`, `user-round` no mapa Lucide e fixture `ProjectUpdateDistTest` |
| `ba347d1c` | 81 derivados do pipeline |
| `590fa6ac` | Validação Chromium e logs |

Os commits `6d78aeb0`, `a0eccf4f` e `d33d241e` são da REQ-353.

## Placar

| Suíte | Linha de base | Depois |
| --- | --- | --- |
| Vitest | 798/798 | **926/926 (91 arquivos)** |
| PHPUnit completo | 2.410 testes, 29 falhas conhecidas | 2.507 testes, 31 falhas = 29 conhecidas + 2 novas |

Falhas conhecidas: CssRegeneracao 1, DashboardLousaModelos 6, DashboardLousas 5, DashboardPages 6,
DashboardWidgetsPermissoes 9, Manutencao 1, TailwindRecursos 1. As 2 novas (`IconesLucideReq240Test` e
`ProjectUpdateDistTest`) foram corrigidas em `24530f46` e reconfirmadas na rodada dirigida (97 testes, 1 falha:
`TailwindRecursos`). **A suíte completa não foi repetida depois da correção.** `assets:minify`: 10 gerados, 0 falhas.

## Pipeline nos Labs

- `manager:update-all --target=conn2flow-site-local --transport=ssh`: saída 0 (variáveis +42, Hooks 147, CSS 1
  regenerado, dist 67 atualizados, 0 falhas). Republicação `--skip-css`: saída 0.
- `manager:update-all --target=conn2flow-site-distribuido-lab`: saída 0 (dist 67, 0 falhas).
- Logs: `memory/raw/active/req352/manager-lab-central.log`, `manager-lab-central-2.log`,
  `manager-lab-distribuido.log`.

## Evidência Chromium (https://conn2flow.local/ e https://distribuido-conn2flow.local/)

- 48 medições em 1280 e 390 px (17 rotas do Central e 5 do Distribuído, por 2 viewports, mais Ctrl+K): todas 200,
  sem redirecionamento ao login, 0 erros de console, `overflowX` 0, paleta Ctrl+K abriu nos dois Labs.
- Seletor compacto de abas visível em 390 px com 3 ou mais abas; `perfil-usuario` tem barra com menos de 3 abas (sem
  compacto, esperado).
- Arquivos: `memory/raw/active/req352/chromium/resultado.json` e PNGs; script `memory/validation/req352-req242-lab.cjs`.

## Pendências e limites

- **Conferência:** o seletor `[data-admin-main] .c2fc-titulo-pagina` não casou nas páginas medidas (métrica vazia);
  conferir em página que use a classe dentro de `[data-admin-main]`. Não é falha.
- **Bug de teste:** a suíte PHPUnit vaza arquivos para `gestor/` (`gestor/bibliotecas/y.php`,
  `gestor/controladores/x.php`, `gestor/gestor.zip`, `gestor/installation/`). Movidos para fora antes do pipeline;
  corrigir a suíte.
- **Decisões humanas (nada alterado, DEC-136):** 46 selects de templates públicos; componentes Fomantic legados e
  órfãos; `modulos.php:267,273`; Lato do `.ql-editor`; BL-067 e BL-069; diálogos do editor visual público.
- Derivados (81 arquivos) misturam mudança real e EOL; separar com `git diff --ignore-cr-at-eol`.
- **Sem release, tag, push, beta, `dev.snapphoton.com`, `snapphoton.com`, `conn2flow.com` ou produção.** Revisão do
  Macro-Arquiteto e homologação humana pendentes. O Site `REQ-242` pode herdar os fixes depois da homologação.

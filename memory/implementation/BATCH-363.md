---
id: "BATCH-363"
title: "REQ-353 — Auditoria de segurança e hardening do Core"
status: "implemented-pending-review"
date: "2026-12-13"
author: "executor"
target_repo: "conn2flow"
summary_short: "37 achados mapeados; 4 críticos e os altos de XSS e CSRF corrigidos com testes, 3 mudanças amarelas com interruptor no .env; zona vermelha e parte da amarela pendentes de decisão humana; sem push, release ou produção."
summary_medium: "Fases 0 a 3 por orquestração em ondas na worktree conn2flow-req352, na mesma branch da REQ-352. Hardening de bibliotecas, API, cadastro, módulos admin-*, conteúdo, usuários e dashboard. PHPUnit completo com 29 falhas conhecidas e 2 novas corrigidas, sem repetir a suíte completa depois."
---

# BATCH-363 — REQ-353

Projeto `conn2flow`, raiz original `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Topologia: orquestrador com
subagentes (Fase 0 auditoria, Fase 1 fundação, Fase 2 remediação por partições disjuntas, Fase 3 validação pelo
Orquestrador). Autonomia: Autônomo Monitorado. Par da `conn2flow-site:REQ-243`. Lote irmão: [BATCH-362](BATCH-362.md)
(REQ-352), mesma branch e mesmos commits. Relatório: [SECURITY-AUDIT-CORE-REQ353](../reports/SECURITY-AUDIT-CORE-REQ353.md).
Requisição: [req-353](../human-requests/req-353.md).

## Worktree

- **Raiz original:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. **Temporária:**
  `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352`, branch `feat/req-352-ui3-conformidade-e-navegacao`
  (base `main` em `a809ab3b`).
- **Motivo:** concorrência multi-agente comprovada (outro agente na árvore principal, com a `req-351` não
  versionada e `CURRENT.md` modificado).
- **Junctions:** `vendor` e `node_modules` apontam para `conn2flow\`. Remover só após homologação, desfazendo as
  junctions antes; `git worktree remove` e `git worktree prune`; nunca com força sobre trabalho não integrado.

## Live Todo

- [x] Fase 0 — mapa de 37 achados (auth/RBAC, CSRF, SQLi, XSS, TLS/SSRF, uploads, execução, canal distribuído).
- [x] Fase 1 — bibliotecas, API e cadastro.
- [x] Fase 2 — partições A, B e C dos módulos.
- [x] Fase 3 — suítes, pipeline nos Labs e Chromium.
- [ ] Decisões humanas da zona vermelha e da amarela não tratada.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

## Commits (base `main` a809ab3b, sem push)

| Hash | Conteúdo |
| --- | --- |
| `41afaded` | Auditorias da Fase 0 |
| `6d78aeb0` | Fase 1: C-AUTH-001/002/003, C-CSRF-001/C-AUTH-010 e verdes C-SQL-001/002, C-AUTH-007/012, C-DIST-001, C-XSS-003, C-UPL-001/003, C-SSRF-002/003, C-LOG-001, C-CRY-001, máscara de literais no log de SQL; inclui `SecurityStaticGuardTest` |
| `a0eccf4f` | Partição A: C-CSRF-002 (POST com 405 e `Allow: POST`), C-TLS-002 (`PLUGINS_CA_BUNDLE`, `PLUGINS_TLS_INSECURE`), C-EXEC-001, C-MODA-001 (SQLi) e C-MODA-002 (escape) |
| `d33d241e` | Partições B e C: C-XSS-001/002, C-MODBC-001/002/003, C-CSRF-002 em dashboard (`DASHBOARD_AJAX_OPCOES_SO_POST`), forms-submissions, publisher-pages e perfil-usuario, `restoreBackup` por POST, C-AUTH-005 (`AUTH_2FA_MAX_ATTEMPTS` padrão 5, 0 desliga) |
| `24530f46` | Fixture `ProjectUpdateDistTest` com o contrato do C-AUTH-003 (tokens `fixture-deploy` perfil 1, `fixture-comum` perfil 2 e `fixture-distribuido` escopo distributed, os dois últimos 403); `tests/Fixtures/project-update-dist-router.php` carrega `usuario.php` real |
| `ba347d1c` | 81 derivados do pipeline |
| `590fa6ac` | Validação Chromium e logs |

Os commits `bdedbfdc`, `c076b31b`, `6a1932d8`, `4756a561` e `2c776079` são da REQ-352.

## Placar

| Suíte | Linha de base | Depois |
| --- | --- | --- |
| Vitest | 798/798 | **926/926 (91 arquivos)** |
| PHPUnit completo | 2.410 testes, 29 falhas conhecidas | 2.507 testes, 31 falhas = 29 conhecidas + 2 novas |

Falhas conhecidas: CssRegeneracao 1, DashboardLousaModelos 6, DashboardLousas 5, DashboardPages 6,
DashboardWidgetsPermissoes 9, Manutencao 1, TailwindRecursos 1. As 2 novas (`IconesLucideReq240Test`,
`ProjectUpdateDistTest`) corrigidas em `24530f46`; rodada dirigida 97 testes com 1 falha (`TailwindRecursos`).
**A suíte completa não foi repetida depois da correção.** Testes novos: `SecurityStaticGuardTest`,
`Req353AutorizacaoTest`, `Req353HardeningTest`, `Req353InterfaceCsrfTest`, `Req353ModulosATest`,
`Req353ModulosAExecTest`, `Req353ModulosBCTest`, `Req353ModulosBC.toolbar.test.js`.

## Evidências nos Labs

- Pipeline: `manager:update-all` nos alvos `conn2flow-site-local` (SSH) e `conn2flow-site-distribuido-lab`, saída 0, 0
  falhas (detalhes e logs no [BATCH-362](BATCH-362.md)).
- Chromium 1280/390 em https://conn2flow.local/ e https://distribuido-conn2flow.local/: 48 medições, todas 200, 0 erros
  de console, sem redirecionamento ao login.

## Zona amarela aplicada (interruptor no `.env`)

`PLUGINS_TLS_INSECURE` e `PLUGINS_CA_BUNDLE` (C-TLS-002); `AUTH_2FA_MAX_ATTEMPTS` (C-AUTH-005); POST obrigatório
(C-CSRF-002), que pode quebrar integrações que chamavam por GET.

## Pendências (zona vermelha e achados sem correção, nada alterado)

- C-AUTH-004 (`url_redirect` livre no OAuth; falta inventário dos clientes), C-AUTH-006, C-AUTH-008 (hierarquia de
  perfis), C-TLS-005.
- RBAC do `admin-comunicacao` (quem tem o módulo vê e-mails de redefinição de senha de todos).
- `admin-plugins`, `case 'acao'`: chama função inexistente (erro fatal).
- `admin-categorias`: componentes não registrados no JSON nem no banco.
- `interface.php`: status e exclusão por GET com `_csrf_token` na URL e `status=D` sem lista de valores aceitos.
- Zona amarela do mapa sem commit: C-TLS-001, C-TLS-003, C-TLS-004, C-UPL-002, C-UPL-004, C-AUTH-009, C-AUTH-011,
  C-CSRF-003, C-SSRF-001, C-XSS-004.
- Bug de teste: a suíte vaza `gestor/bibliotecas/y.php`, `gestor/controladores/x.php`, `gestor/gestor.zip` e
  `gestor/installation/`; movidos antes do pipeline.
- **Sem release, tag, push, beta, `dev.snapphoton.com`, `snapphoton.com`, `conn2flow.com` ou produção.** Revisão do
  Macro-Arquiteto e homologação humana pendentes.

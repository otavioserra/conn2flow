---
id: "BATCH-440"
req: "REQ-430"
title: "Temas de site público, aba Temas e guia (BL-155, BL-156)"
status: "in-progress"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Contexto site no motor de aparência, aba Temas em /admin-environment/ e guia; revisão aprovada, publicação pendente."
summary_medium: "Implementado e revisado na branch feat/req-430-431-temas-onda-9. Suítes completas, derivados, commits, publicação no Lab v3.1 e homologação pendentes."
---

# BATCH-440 — REQ-430 (temas de site público)

[REQ-430](../human-requests/temas/req-430.md). Base `feat/req-428-429-temas-onda-8` `c2b235e24`, branch `feat/req-430-431-temas-onda-9`, worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373` (árvore original: `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`). Divide a branch com o [BATCH-441](BATCH-441.md). Worktree usada porque há outra frente trabalhando no mesmo repositório.

## 1. O que entrou

- **Motor:** contexto `site`, separado do painel. O `<html>` de página cujo layout traz `data-c2f-site-tema="1"` recebe `data-c2f-site-theme` e só o CSS do tema em uso, com tokens `--c2fs-*`. Flag `SITE_THEME_ENABLED`, desligada por padrão.
- **Prévia segura:** endereço assinado, preso a usuário, sessão, caminho e tema, só dentro de `iframe` da mesma origem. A CSP da prévia barra `fetch`, `beacon`, worker e envio de formulário.
- **Padrão e interruptores:** `aparencia_config_salvar()` grava só as chaves informadas. O filtro `aparencias` / `padrao.recusar` deixa uma extensão recusar um tema como padrão.
- **Aba Temas** em `/admin-environment/` (pt-br e en): padrão do painel, padrão do site e interruptores de painel, acesso público e site.
- **Guia** `ui-themes` (pt-br e en) com o contrato `--c2fs-*` e a adoção opcional.
- **Fora do texto da REQ:** o sitemap passa a listar só páginas de idiomas ativos (`gestor/bibliotecas/sitemap.php`). Motivo: um projeto que grave páginas de um idioma desligado as veria no sitemap, sem URL que as atenda.

## 2. Arquivos

`gestor/bibliotecas/aparencias.php`, `gestor/bibliotecas/sitemap.php`, `gestor/gestor.php`, `.env` de exemplo, `gestor/modulos/admin-environment/` (PHP, JS, JSON e páginas pt-br e en), guia `ui-themes`, `tests/Unit/PHP/Req430SiteTemaTest.php`, `Req430AmbienteTemasTest.php`, `SitemapTest.php`, `tests/Unit/JS/admin-environment-temas-req430.test.js`, `tests/E2E/req430-previa-site.spec.js`, `req430-ambiente-temas.spec.js`, `tests/Fixtures/req430/` e `tests/Fixtures/sitemap-idiomas.php`.

## 3. Revisão independente

| Passada | Parecer | Achados |
| --- | --- | --- |
| 1ª | aprovada | Sem P1 ou P2; 6 P3, todos corrigidos. |
| Reconferência | aprovada | 2 observações P3, também corrigidas. |

A revisão cobriu a onda no Core, junto com o [BATCH-441](BATCH-441.md).

## 4. Aceite

- [x] Contexto `site` separado do painel, flag desligada por padrão e gancho para tema por página (`$_GESTOR['pagina#tema-site']`, ainda sem quem o preencha).
- [ ] Convivência com a barra do site numa página pública real, com administrador logado: conferência pendente no Lab.
- [x] Prévia segura para administrador autenticado.
- [x] Aba **Temas** em `/admin-environment/`.
- [x] Guia bilíngue e revisão independente.
- [ ] Suítes completas (PHPUnit, Vitest, Playwright): pendente.
- [ ] Derivados, commits e publicação no Lab v3.1: pendente.
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 5. Evidências

| Item | Valor |
| --- | --- |
| E2E da prévia (bloqueios da CSP) | 9 de 9 |
| Disputa de gravação da configuração | 6 processos, 600 pedidos em MySQL 8.0.46 e 600 em MariaDB 10.11.20: nenhuma gravação confirmada foi perdida. Na carga contínua, 90 e 3 pedidos recusados com erro, nessa ordem |
| Preflight da REQ | código 0 |
| Suítes completas | pendente |
| Derivados e `cli/demo-wasm.allowlist` | pendente |
| Commits | pendente |
| Deploy no Lab `https://v3.1-conn2flow.local/` | pendente |
| Provas no Lab | pendente |

## 6. Limites e pendências

- Sob gravações simultâneas seguidas, um pedido pode ser recusado com erro; quem salva precisa tentar de novo.
- Ligar ou desligar um idioma não refaz o sitemap ([BL-162](../backlog/temas/BL-162-sitemap-nao-refaz-ao-trocar-idioma.md)).
- Tema por página segue no [BL-157](../backlog/temas/BL-157-tema-site-override-por-pagina.md).
- Sem publicação em `conn2flow.local` ou no distribuído antes da união com a frente do Sistema; sem push para `main`, tag ou release.
- Cuidado no commit: `tests/E2E/playwright-report/`, `tests/E2E/test-results/` e `__pycache__` aparecem alterados pelos testes e não entram.

---
id: "BATCH-440"
req: "REQ-430"
title: "Temas de site público, aba Temas e guia (BL-155, BL-156)"
status: "homologated-pending-human-check"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Temas de site, aba Temas e guia; publicado no Lab v3.1 em dois deploys, falta a conferência humana."
summary_medium: "Revisão aprovada, suítes finais, commits locais sem push e Lab v3.1: o 1º deploy revelou um P1 de CSS, corrigido e publicado no 2º.
Homologação é do humano."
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
- [x] Convivência com a barra do site numa página pública, com administrador logado: provada no Lab, com e sem tema.
- [x] Prévia segura para administrador autenticado.
- [x] Aba **Temas** em `/admin-environment/`.
- [x] Guia bilíngue e revisão independente.
- [x] Suítes completas (PHPUnit, Vitest, pytest, Playwright), com as oscilações abaixo.
- [x] Derivados e commits.
- [x] Publicação no Lab v3.1: dois deploys, o 2º com a correção de CSS; provas depois dele.
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 5. Evidências

| Item | Valor |
| --- | --- |
| E2E da prévia (bloqueios da CSP) | 9 de 9 |
| Disputa de gravação da configuração | 6 processos, 600 pedidos em MySQL 8.0.46 e 600 em MariaDB 10.11.20: nenhuma gravação confirmada foi perdida. Na carga contínua, 90 e 3 pedidos recusados com erro, nessa ordem |
| Preflight da REQ | código 0 |
| Suítes completas | PHPUnit 3420 testes, 0 falhas, 12 pulados; Vitest 1882 passam, 2 pulados; pytest 44; Playwright 477: 467 passam e 10 pulados antes da correção; depois dela, 467 passam, 9 pulados e 1 oscilação |
| Derivados e `cli/demo-wasm.allowlist` | gerados e nos commits; o allowlist mudou de novo na correção `a6e203472` |
| Commits | `19866cc03` (código e derivados), `940a9ff7b` (documentos), `a6e203472` (correção); locais, sem push |
| Deploy no Lab `https://v3.1-conn2flow.local/` | 1º deploy em 24/12/2026, 12:19:55 a 12:20:44, uma execução de `project:update-all`, código 0, só no Lab v3.1. Cópia em `/home/u11/backup-onda-9` (contém segredos, não sai do Lab). 2º deploy em 24/12/2026, 13:49:33 a 13:50:18, código 0, autorizado pelo Engenheiro Chefe, com o Core em `a6e203472`. Backup validado em `/home/u11/backup-onda-9b`; 976 choques com o mesmo hash; nada retirado; `.env` igual; 16 rotas com 200. A volta completa nunca foi ensaiada |
| Provas no Lab | depois dos dois deploys, abaixo |

### Provas no Lab (1º deploy)

- Choques: 976, com o mesmo hash; nada retirado. `SITE_THEME_ENABLED=true` só no `.env` do Lab; sem tema padrão. `ADMIN_APPEARANCE_ENABLED` e `ACCESS_APPEARANCE_ENABLED` já estavam `true` ali antes da onda; no padrão do Core as três são `false`.
- Aba Temas 29/29; menu em inglês 197/197; prévia 12/13 (erro de CSP no console da prévia); sem tema 47/49 (as duas falhas eram o P1 abaixo).
- Editbar com e sem tema; logo no Escuro 31/31. A página 403 real não tem logo nem tema ([BL-169](../backlog/temas/BL-169-pagina-403-sem-logo-nem-tema.md)).

### Provas depois do 2º deploy

| Prova | Resultado |
| --- | --- |
| Sem tema contra o visual anterior (o "antes" é reconstruído do commit anterior à onda) | 49/49 |
| Grades | 56/56 |
| Formulários, sem envio real ao servidor | 79/79 |
| Aplicar e retirar o tema | 222/222 |
| Barra do site e editor avançado, sem salvar | 15/15 |
| Demais páginas | 64/67; as três falhas vêm de uma rota de documentação inexistente; refeito com três reais, sem quebra |

Sem prova: salvar pelo editor com a folha nova, gravação e e-mail dos formulários, outros navegadores, leitor de tela e 403 com usuário real.

### Oscilações

- `req429-acessibilidade.spec.js:94`: 2 em 51 com a correção e 2 em 50 sem ela; o [BATCH-438](BATCH-438.md) já registrava ([BL-170](../backlog/temas/BL-170-oscilacao-req429-acessibilidade.md)).

### Regressão achada no Lab e correção

- **P1:** páginas publicadas, em pt-br e en, com as grades em uma coluna no computador. O CSS do layout ficou igual ao das páginas, e a deduplicação por md5 do Core descartava a folha da página.
- **Correção:** `a6e203472` no Core, com testes, aprovada na revisão independente.
- **2º deploy:** autorizado pelo Engenheiro Chefe em 24/12, executado com código 0. A correção se confirmou no Lab (grades 56/56).

## 6. Limites e pendências

- A ordem das camadas CSS é lida do texto ([BL-168](../backlog/temas/BL-168-ordem-de-camadas-css-le-texto.md)).

- Sob gravações simultâneas seguidas, um pedido pode ser recusado com erro; quem salva precisa tentar de novo.
- Ligar ou desligar um idioma não refaz o sitemap ([BL-162](../backlog/temas/BL-162-sitemap-nao-refaz-ao-trocar-idioma.md)).
- Tema por página segue no [BL-157](../backlog/temas/BL-157-tema-site-override-por-pagina.md).
- Sem publicação em `conn2flow.local` ou no distribuído antes da união com a frente do Sistema; sem push para `main`, tag ou release.
- Cuidado no commit: `tests/E2E/playwright-report/`, `tests/E2E/test-results/` e `__pycache__` aparecem alterados pelos testes e não entram.

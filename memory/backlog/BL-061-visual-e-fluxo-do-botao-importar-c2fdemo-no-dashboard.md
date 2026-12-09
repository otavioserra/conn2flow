---
id: "BL-061"
title: "Visual e fluxo do botão “Importar .c2fdemo” no Dashboard"
status: "BACKLOG"
date: "2026-12-08"
author: "executor"
target_repo: "conn2flow"
---

# BL-061 — Visual e fluxo do botão “Importar .c2fdemo” no Dashboard

- **Repositório:** `conn2flow` Core
- **Origem:** Go-Live do SnapPhoton (lumix REQ-184 / BATCH-332), 2026-12-08. O operador viu o botão no Dashboard de `snapphoton.com` (Core `gestor-v3.1.5`).
- **Prioridade:** Baixa. É ajuste visual e não justifica uma release só para ele; entra junto da próxima.
- **Status:** Backlog (não executável até promoção humana para `req-XXX.md`).

## Situação atual

- O botão não é bug. [dashboard.php](../../gestor/modulos/dashboard/dashboard.php) injeta o botão e o diálogo de importação antes de `<!-- dashboard-cards -->` sempre que `!demo_ativo()` e o perfil é `administradores`. Isso cumpre a REQ-333 / BATCH-342: "o Dashboard aceita o arquivo de um administrador autenticado".
- Commit de origem: `3f852b9b` (2026-12-05). Os endpoints AJAX são `demo-package-preview` e `demo-package-import`, com as travas administrador, POST e CSRF.

## Problema

- Visual: o botão aparece solto no topo do Dashboard, "jogado em cima" dos cards, sem integração com o layout.
- Fluxo: o operador quer que a importação de `.c2fdemo` em instalação real ganhe outro caminho, e não o botão direto na tela inicial.

## A definir com o operador

1. Onde a importação fica: página ou módulo próprio, menu de ferramentas, ou só CLI (`c2f demo:import`).
2. Se o Dashboard deixa de mostrar o botão fora do modo demo. Isso muda o contrato da REQ-333 e exige DEC nova (`/raise-spec-change`).
3. O tratamento visual (card, ação secundária, ícone) seguindo o padrão `c2fc-*` do painel.

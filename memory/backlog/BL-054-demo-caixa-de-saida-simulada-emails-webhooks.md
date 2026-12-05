---
id: "BL-054"
title: "BL-054 — Modo Demo: Caixa de Saída Simulada Interativa (Visualizador de E-mails e Webhooks na `#c2f-demo-toolbar`)"
status: "PLANNED"
date: "2026-12-03"
author: "architect"
target_repo: "conn2flow"
summary_short: "Drawer na Barra Demo com notificação em tempo real para inspecionar e-mails e webhooks interceptados durante a demonstração."
summary_medium: "Complementa a interceptação segura de SMTP/webhooks da REQ-331 adicionando um indicador visual na #c2f-demo-toolbar que permite inspecionar instantaneamente e-mails transacionais e payloads de webhooks gerados durante o teste."
---

# BL-054 — Modo Demo: Caixa de Saída Simulada Interativa (Visualizador de E-mails e Webhooks na `#c2f-demo-toolbar`)

- **Tipo:** Feature / Developer UX / Core (`comunicacao.php`, `#c2f-demo-toolbar`)
- **Status:** `PLANNED` *(Pós-`REQ-331` — `DEC-138`)*
- **Criado em:** 2026-12-03
- **Origem:** Arquitetura do Modo Demonstrativo (`DEC-138`)

---

## Contexto

Na `REQ-331` e `REQ-332`, envios de e-mail (`comunicacao.php`) são interceptados por segurança para não disparar SMTP real a partir do ambiente demonstrativo. Exibir uma caixa de saída simulada na própria interface torna fluxos como recuperação de senha, envio de formulários e disparos de webhook verificáveis instantaneamente.

---

## Escopo Planejado

1. **Badge e Drawer de "Caixa de Saída Simulada" na `#c2f-demo-toolbar`**:
   - Sempre que uma ação no Modo Demo gravar um registro em `comunicacao_mensagens` (ou disparo de webhook simulado), exibir um contador/toast discreto na Barra Demo (`📬 1 novo e-mail simulado`).
   - Ao clicar, abrir um modal/drawer UI 3.0 renderizando o preview HTML/texto do e-mail (assunto, destinatário, corpo e links clicáveis dentro da demo) e/ou o JSON do webhook simulado.

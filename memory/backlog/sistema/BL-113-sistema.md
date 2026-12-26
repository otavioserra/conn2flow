---
id: "BL-113"
title: "Comparar identidades administrativas separadas e vínculo privilegiado"
status: "backlog"
date: "2026-12-18"
author: "architect"
target_repo: "conn2flow"
summary_short: "Decisão arquitetural prévia à migração da REQ-376."
---

# BL-113 — Comparar identidades administrativas separadas e vínculo privilegiado

Comparar A, tabelas independentes para consumidores e administradores, com B, identidade única e tabela exclusiva de concessões administrativas. A favorece isolamento quando há credenciais, sessões, recuperação e acesso ao banco realmente independentes. B evita duplicidade de contas e preserva vínculos e recuperação, mas exige autorização central e proteção da escrita de concessões.

Medir impacto em login, e-mail compartilhado, recuperação, suporte, app, API, distribuído, plugins, migração e reversão. Simular alteração indevida de perfil com ambos os modelos. Recomendação inicial B. Levar a decisão ao operador antes de implementar alteração estrutural.

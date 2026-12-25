---
id: "BL-176"
title: "Editor sem layout conhecido e peso da tela de edição"
status: "BACKLOG"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
summary_short: "Componentes e templates gravam delta antigo no modo consolidado, e a tela de edição de página dobrou de tamanho."
---

# BL-176 — Editor sem layout conhecido e peso da tela de edição

Dois pontos do editor visual com o modo consolidado ligado:

- **Componentes e templates:** o editor não sabe em que layout serão usados e grava o delta contra a base antiga. É seguro, mas repete CSS que o bundle já tem.
- **Peso:** o HTML da tela de edição de página foi de 389 para 782 KB na prévia de 2026-12-25, com um bundle de 330 KB. A causa provável é a base entregue dentro do HTML; falta confirmar.

Origem: [REQ-440](../../human-requests/req-440.md) / [BATCH-450](../../implementation/BATCH-450.md).

## Próxima ação

Entregar a base ao editor por URL, com cache. Depois, decidir se componente e template usam o bundle quando todos os layouts possíveis estão cobertos.

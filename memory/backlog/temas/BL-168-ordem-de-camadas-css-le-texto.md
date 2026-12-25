---
id: "BL-168"
title: "gestor_css_camadas_ordem lê o CSS como texto"
status: "PROMOTED"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "A ordem das camadas supõe a saída do Tailwind; @layer em comentário ou aninhado daria erro."
---

# BL-168 — gestor_css_camadas_ordem lê o CSS como texto

`gestor_css_camadas_ordem()` (`gestor/bibliotecas/gestor.php`) lê o texto do CSS e supõe o formato que o Tailwind gera. `@layer` dentro de comentário ou aninhado seria lido errado. Nenhum caso nos 1.684 arquivos atuais.

Origem: publicação e provas da Onda 9 de Temas ([BATCH-440](../../implementation/BATCH-440.md)).

Promovido em 2026-12-25: [REQ-440](../../human-requests/req-440.md) / [BATCH-450](../../implementation/BATCH-450.md), em andamento.

## Próxima ação

Cobrir os dois casos com teste e ajustar a leitura.

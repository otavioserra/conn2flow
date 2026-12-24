---
id: "BL-163"
title: "Painel em espanhol incompleto no Core"
status: "BACKLOG"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Menu lateral, seletor de idioma da topbar e a maior parte das variáveis do Core não têm espanhol."
---

# BL-163 — Painel em espanhol incompleto no Core

Num projeto que acrescenta o espanhol, o painel fica pela metade:

- o menu lateral mostra só Dashboard e Salir, com um selo vazio (visto na tela durante a onda). `ModulosGruposData.json` e `ModulosData.json` só têm `pt-br` e `en`;
- o seletor de idioma da topbar (`admin-topbar-tailwind.html`, `#topbar-language`) tem só `pt-br` e `en`, fixos;
- cerca de 1.800 variáveis do Core não têm par em espanhol (1.841 na apuração da onda; 1.814 numa recontagem aproximada por módulo e identificador). Parte foi acrescentada no próprio projeto nesta onda.

Origem: Onda 9 de Temas ([BATCH-440](../../implementation/BATCH-440.md)).

## Próxima ação

Decidir onde mora o espanhol do Core e, então, cobrir grupos, módulos, seletor e variáveis.

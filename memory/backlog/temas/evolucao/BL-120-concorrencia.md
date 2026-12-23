---
id: "BL-120"
title: "Concorrência de sessão em widgets e idiomas"
status: "PROMOTED"
date: "2026-12-21"
author: "architect"
target_repo: "conn2flow"
summary_short: "Reproduzir separadamente 403 em widget-render e datas com idioma inesperado em páginas simultâneas."
---

# BL-120 — Concorrência de sessão em widgets e idiomas

Reproduzir separadamente 403 em widget-render e datas com idioma inesperado em páginas simultâneas.

Comparar main e piloto com sessão fictícia, três abas e pt-br/en. Não reduzir proteções CSRF. Separar causas e testes antes de qualquer correção.

Achado do BATCH-383, fora da onda visual. Confirmar por reprodução antes de atribuir a causa.

Promovido para [REQ-424](../../../human-requests/temas/onda-6/req-424.md) / BATCH-434 por decisão humana em 2026-12-23.

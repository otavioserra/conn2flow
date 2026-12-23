---
id: "BL-118"
title: "Persistência de preferências em SQLite"
status: "PROMOTED"
date: "2026-12-21"
author: "architect"
target_repo: "conn2flow"
summary_short: "Reproduzir falha de gravação de preferências em SQLite na base e no piloto com dados fictícios."
---

# BL-118 — Persistência de preferências em SQLite

Reproduzir falha de gravação de preferências em SQLite na base e no piloto com dados fictícios.

Conferir tradução de ON DUPLICATE KEY UPDATE, chave composta, atualização repetida, isolamento entre usuários e compatibilidade com MySQL. Verificar o runtime WASM separadamente.

Achado do BATCH-383, fora da onda visual. Confirmar por reprodução antes de atribuir a causa.

Promovido para [REQ-425](../../../human-requests/temas/onda-6/req-425.md) / BATCH-435 por decisão humana em 2026-12-23.

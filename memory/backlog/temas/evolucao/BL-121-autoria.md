---
id: "BL-121"
title: "Temas de donos diferentes com mesmo identificador"
status: "BACKLOG"
date: "2026-12-21"
author: "architect"
target_repo: "conn2flow"
summary_short: "Avaliar colisão física de owner e id ao compilar ou recuperar temas homônimos."
---

# BL-121 — Temas de donos diferentes com mesmo identificador

Avaliar colisão física de owner e id ao compilar ou recuperar temas homônimos.

Simular em diretório temporário. Comparar caminhos com chave composta, project e user_modified. Preservar dados e recusar operação ambígua antes da escrita.

Achado do BATCH-383, fora da onda visual. Confirmar por reprodução antes de atribuir a causa.

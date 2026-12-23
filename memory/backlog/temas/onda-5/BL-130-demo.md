---
id: "BL-130"
title: "Demo WASM — atualização do Service Worker no Linux"
status: "PROMOTED"
date: "2026-12-23"
target_repo: "conn2flow"
author: "architect"
summary_short: "Diagnosticar e corrigir falha de atualização X-C2F-Demo-Version em demo-wasm.spec.js no Linux."
---

# BL-130 — Demo WASM — atualização do Service Worker no Linux

Reproduzir `tests/E2E/demo-wasm.spec.js` (linha 225, leitura de `X-C2F-Demo-Version` após `ServiceWorker.stopAllWorkers` e boot de nova release) em Linux limpo, isolar a corrida entre produto e teste e corrigir no menor escopo em commit separado da fila visual.

Promovido para [REQ-415](../../../human-requests/temas/onda-5/req-415.md) / `BATCH-425`.

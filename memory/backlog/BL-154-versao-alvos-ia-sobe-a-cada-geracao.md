---
id: "BL-154"
title: "AlvosIaData.json sobe de versão a cada geração"
status: "PROMOTED"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "O gerador de dados sobe a versão dos alvos de IA mesmo sem mudança de conteúdo."
---

# BL-154 — AlvosIaData.json sobe de versão a cada geração

Observado na Onda 8 de Temas: cada execução do gerador de recursos sobe a versão em `gestor/db/data/AlvosIaData.json`, sem mudança de conteúdo. O trecho está em `gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php`, perto da linha 895 (`ai_prompts_targets`).

## Próxima ação

Só subir a versão quando o conteúdo mudar, como nos demais recursos, com teste de duas gerações seguidas sem diferença.

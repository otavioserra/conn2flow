---
id: "BL-101"
title: "Compatibilidade contínua entre temas e Core"
status: "BACKLOG"
date: "2026-12-17"
author: "architect"
target_repo: "conn2flow"
summary_short: "Detectar regressões de temas antes de atualizar o Core ou publicar um projeto."
---

# BL-101 — Compatibilidade contínua entre temas e Core

Detectar regressões de temas antes de atualizar o Core ou publicar um projeto. Proposta sem acionamento. [Plano do Core](../../human-requests/temas/plano.md).

## Escopo e aceite

Ampliar as provas básicas obrigatórias da REQ-373 R3. Propor manifesto de identidade, dono, contrato suportado, escopos, dependências e versão. Testar em cada projeto o Core instalado e a versão candidata com as mesmas rotas, dados e dimensões. Manter temas privados no projeto. No Core usar apenas fixtures públicas.

Exigir casos negativos de substituição indevida de CSS do Core por um tema, seletor invasivo, token ausente, ordem de carga, dependência omitida e incompatibilidade de contrato. Testar positivamente a sobrescrita de HTML autorizada no mesmo ID e uma extensão privada isolada. Separar falha de autoria, compilação e cascata. Relatório com diferença visual, regras vencedoras, primeira versão divergente e reversão. Mudanças visuais intencionais exigem revisão humana da referência. Não integrar automação de agentes neste escopo.

Preservar o legado e registrar conflitos. Sem retirada automática. Só executar mediante promoção formal.

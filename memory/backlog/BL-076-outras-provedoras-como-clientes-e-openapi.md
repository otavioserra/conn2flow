---
id: "BL-076"
title: "Outras provedoras como clientes do Conn2Flow: compatibilidade do servidor MCP com ChatGPT, Gemini e demais, e especificação OpenAPI"
status: "ICEBOX"
type: "spike + feature + ai + api"
priority: "P3"
date: "2026-12-12"
author: "architect"
origin: "Engenheiro Chefe Humano, no chat, 2026-12-12 (programa BL-071)"
target_repo: "conn2flow"
summary_short: "Garante que o servidor MCP do Core não seja exclusivo do Claude: testa e documenta a conexão a partir de outros assistentes e publica a especificação OpenAPI para quem não fala MCP."
summary_medium: "Pesquisa e matriz de compatibilidade dos clientes de IA que aceitam servidores MCP remotos ou ações por OpenAPI, ajustes no servidor do BL-073 para atendê-los, guias de conexão por provedora no painel e a especificação OpenAPI gerada do mesmo catálogo de ferramentas (fase 5 da REQ-283)."
---

# BL-076 — Outras provedoras como clientes e OpenAPI

- **Tipo:** Spike / Feature / AI / API
- **Status:** `ICEBOX` (só faz sentido depois do BL-073 no ar)
- **Programa:** [BL-071](BL-071-conexoes-de-ia-programa-mcp-api-e-provedores.md)
- **Depende de:** [BL-073](BL-073-servidor-mcp-remoto-do-core.md) e, para conexão com um clique, [BL-074](BL-074-escopos-de-token-e-oauth-para-conectores.md) fatia 2

## 1. Motivação

O MCP é um protocolo aberto. O servidor do BL-073 serve, em princípio, a qualquer assistente que o adote, e o usuário do Conn2Flow deve poder usar a assinatura da provedora que preferir. O que foi conferido na documentação em 2026-12-12 vale só para o Claude; as demais precisam de verificação própria antes de qualquer promessa.

## 2. Escopo planejado

1. **Pesquisa (spike)**: para cada assistente relevante (ChatGPT, Gemini e seu CLI, Copilot, clientes de código aberto), levantar se aceita servidor MCP remoto, em qual plano, com qual autenticação (cabeçalho fixo, OAuth, registro dinâmico) e com quais limites. Resultado: matriz de compatibilidade datada.
2. **Ajustes de compatibilidade** no servidor do BL-073 que a matriz revelar (variações de transporte, de descoberta OAuth, de esquema de ferramenta).
3. **Guias de conexão por provedora** na tela do interruptor do MCP, nos moldes dos guias de login social (REQ-321/REQ-322).
4. **OpenAPI**: especificação gerada do mesmo catálogo de ferramentas, para os assistentes e as plataformas de automação que usam ações por OpenAPI em vez de MCP. É a fase 5 da REQ-283, feita uma vez só.
5. **Teste de fumaça por cliente** no Lab, registrado como evidência.

## 3. Pontos a definir na promoção

1. Quais provedoras entram na primeira leva (recomendação: as duas que os clientes do Conn2Flow Pro mais usam).
2. Se o guia por provedora mora no Core ou é conteúdo do Site.

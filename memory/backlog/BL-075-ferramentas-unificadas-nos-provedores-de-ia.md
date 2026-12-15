---
id: "BL-075"
title: "Chamada de ferramentas unificada na camada de provedores de IA e cliente MCP: o assistente do painel age por API em qualquer provedora"
status: "IN-DISCUSSION"
type: "feature + architecture + ai"
priority: "P2"
date: "2026-12-12"
author: "architect"
origin: "Engenheiro Chefe Humano, no chat, 2026-12-12 (programa BL-071)"
target_repo: "conn2flow"
summary_short: "Ensina a camada ia-provedores a conversar com ferramentas (Gemini, Claude, OpenAI e compatíveis) para que o assistente do painel use o mesmo catálogo do servidor MCP, pagando por chave de API."
summary_medium: "Acrescenta a ia-provedores.php um formato único de ferramentas e o laço de conversa com chamadas, traduzido para o formato de cada provedora. O catálogo do BL-073 vira a fonte das ferramentas internas; um cliente MCP opcional permite cadastrar servidores externos. Os ganchos de autorização e consumo da REQ-262 passam a contar cada volta do laço."
---

# BL-075 — Ferramentas unificadas na camada de provedores e cliente MCP

- **Tipo:** Feature / Architecture / AI
- **Status:** `IN-DISCUSSION`
- **Programa:** [BL-071](BL-071-conexoes-de-ia-programa-mcp-api-e-provedores.md)
- **Depende de:** catálogo do [BL-073](BL-073-servidor-mcp-remoto-do-core.md)
- **Coordenação:** [BL-026 do Site](../../../conn2flow-site/memory/backlog/BL-026-agentes-de-ia-no-painel.md), frentes 5 (agentes), 7 (MCP interno) e 8 (ações que alteram o sistema); [BL-070](BL-070-admin-ia-gestao-dinamica-modelos-api-e-atualizacao-padroes.md)
- **Arquivos prováveis:** `gestor/bibliotecas/ia-provedores.php`, `gestor/bibliotecas/ia.php`, `gestor/modulos/admin-ia/`

## 1. Motivação

Este é o lado "API para conversação" do pedido. A camada de provedores (REQ-260) já fala com Gemini, Claude, OpenAI e compatíveis, mas só troca texto e imagem. O Assistente Geral do Site "só orienta": não preenche campo nem age, porque não há chamada de ferramenta. Com o catálogo do BL-073 pronto, falta a camada de provedores saber oferecer essas ferramentas ao modelo e executar o que ele pedir.

## 2. Escopo planejado

### Fatia 1 — Formato único de ferramentas

1. `ia_provedor_gerar_texto()` (e, por baixo, `ia_provedor_pedido_texto()` e `ia_provedor_resposta_texto()`) passa a aceitar uma lista de ferramentas num formato neutro (nome, descrição, esquema JSON) e a traduzi-la para cada provedora: `tools` com `input_schema` na Anthropic, `tools` com `function` na OpenAI e compatíveis, `functionDeclarations` no Gemini.
2. A resposta é normalizada: texto, pedidos de ferramenta (identificador, nome, argumentos) e motivo de parada.
3. Provedor compatível que não suporta ferramentas falha com mensagem clara, e o catálogo de modelos do BL-070 ganha a marca "suporta ferramentas".

### Fatia 2 — Laço de conversa com ferramentas

1. Função `ia_conversar_com_ferramentas()`: envia, executa as ferramentas pedidas pelo catálogo do BL-073 (com o RBAC do usuário logado), devolve os resultados e repete até o modelo terminar.
2. Teto de voltas e de tempo por pedido, para caber no limite de execução do PHP; conversa longa continua em nova requisição.
3. Ferramenta que escreve devolve um pedido de confirmação para a interface, e só executa depois do "sim" do usuário na tela.
4. Os ganchos da REQ-262 (`ia_provedor_autorizar()` antes, `ia_provedor_concluir()` depois) contam cada volta, para os créditos de IA do Site continuarem corretos.

### Fatia 3 — Cliente MCP (servidores externos)

1. Cadastro de servidores MCP externos no `admin-ia` (URL, cabeçalho de autenticação, ferramentas permitidas).
2. As ferramentas desses servidores entram no mesmo laço, ao lado das internas.
3. Resultado de servidor externo é tratado como conteúdo não confiável: nunca dispara ferramenta de escrita sem confirmação.

## 3. Restrições de desenho

- A chave do provedor continua só no servidor (regra do proxy PHP); o navegador nunca fala direto com a provedora.
- Uma ferramenta, uma definição: o assistente do painel e o servidor MCP não podem ter catálogos separados.
- Resposta em fluxo (streaming) fica fora deste item; entra depois, se a experiência pedir.

## 4. Pontos a definir na promoção

1. Fronteira Core e Site: a recomendação é a tradução de ferramentas e o laço no Core (infraestrutura), e a conversa, a interface de confirmação e os agentes no Site (Conn2Flow Pro), como o BL-026 decidiu.
2. Se a fatia 3 é necessária já ou só quando houver um servidor externo concreto para ligar.
3. Modelo padrão por provedora para conversa com ferramentas (os modelos mais baratos erram mais na escolha de ferramenta).

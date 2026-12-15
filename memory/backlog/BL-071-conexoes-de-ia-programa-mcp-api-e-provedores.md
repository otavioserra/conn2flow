---
id: "BL-071"
title: "Conexões de IA: programa para operar o Conn2Flow por assinatura (MCP), por API e por qualquer provedora"
status: "IN-DISCUSSION"
type: "epic + architecture + ai + api"
priority: "P1"
date: "2026-12-12"
author: "architect"
origin: "Engenheiro Chefe Humano, no chat, 2026-12-12"
target_repo: "conn2flow"
summary_short: "Programa que liga o Conn2Flow a assistentes de IA em duas direções: a IA de fora opera o sistema por um servidor MCP (paga pela assinatura do usuário) e a IA de dentro do painel usa as mesmas ferramentas por API."
summary_medium: "Mapa do programa de conexões de IA. Um catálogo único de ferramentas, apoiado no motor de CRUD por API (REQ-283) e no RBAC do Core, é exposto por um servidor MCP remoto (BL-073), protegido por escopos e OAuth (BL-074), reaproveitado pelo assistente do painel em todas as provedoras (BL-075) e aberto a outros clientes de IA (BL-076). A operação privada (deploy, host-manager, memória MDD) fica no conn2flow-site (BL-081 do Site)."
---

# BL-071 — Conexões de IA: operar o Conn2Flow por assinatura (MCP), por API e por qualquer provedora

- **Tipo:** Epic / Architecture / AI / API
- **Status:** `IN-DISCUSSION`
- **Repositório:** `conn2flow` (Core), com uma frente privada no `conn2flow-site`
- **Itens filhos:** [BL-073](BL-073-servidor-mcp-remoto-do-core.md), [BL-074](BL-074-escopos-de-token-e-oauth-para-conectores.md), [BL-075](BL-075-ferramentas-unificadas-nos-provedores-de-ia.md), [BL-076](BL-076-outras-provedoras-como-clientes-e-openapi.md) e [BL-081 do Site](../../../conn2flow-site/memory/backlog/BL-081-operacao-privada-por-ia-deploy-host-manager-e-memoria.md)
- **Relacionados:** [REQ-283](../human-requests/req-283.md) (CRUD por API, `ready-for-intake`), [BL-070](BL-070-admin-ia-gestao-dinamica-modelos-api-e-atualizacao-padroes.md) (catálogo de modelos), [BL-055](BL-055-remocao-completa-oauth-authenticate-em-favor-de-pat-perfil-usuario.md) (PAT como caminho único), [BL-018](BL-018-seguranca-achados-reescrita-docs.md) (escopo de token não é checado), [BL-026 do Site](../../../conn2flow-site/memory/backlog/BL-026-agentes-de-ia-no-painel.md) (frentes 7 a 9)

> A numeração pula o `BL-072` de propósito: nos documentos do Core esse número já designa um item do Site (CSRF no iframe distribuído).

## Relato de origem

> "A minha ideia é o quê? O que eu estou fazendo aqui, poder fazer online. Nem que eu use API para conversação e a parte de produção eu uso a minha conta usando MCP, não sei se é possível. [...] Também queria expandir essa ideia, podendo usar API, que a gente já tem infraestrutura com IA. E aí você pode expandir isso também para as outras provedoras de IA."

## 1. O que é possível (conferido na documentação em 2026-12-12)

| Pergunta | Resposta |
|---|---|
| A assinatura do Claude pode alimentar a IA de dentro do painel? | Não. A assinatura vale só nos aplicativos da Anthropic. A documentação do Agent SDK diz que terceiros não podem oferecer o login do claude.ai nem os limites da assinatura em seus produtos; o caminho é chave de API. |
| O Claude da assinatura pode operar o Conn2Flow? | Sim, por conector MCP remoto. O mesmo conector funciona no claude.ai, no desktop, no celular, no Cowork e no Claude Code. |
| Precisa de OAuth para começar? | Não. O conector aceita token fixo em cabeçalho (`Authorization: Bearer ...`) em todos os planos. O PAT do `/perfil-usuario/` serve. OAuth melhora a experiência e fica para a segunda etapa. |
| "API para conversar, assinatura para produzir" funciona? | Sim. São dois consumidores do mesmo catálogo de ferramentas: o assistente do painel chama o provedor por chave de API; o Claude da assinatura chega de fora pelo servidor MCP. |

### O que é e o que não é permitido com a assinatura

A dúvida do Engenheiro Chefe foi se usar a assinatura "por fora" é permitido. A regra depende de quem usa a assinatura:

- **Permitido:** o usuário, dentro do Claude (claude.ai, aplicativo ou Claude Code) e logado na própria conta, conecta o servidor MCP do Conn2Flow. Conector personalizado é recurso oficial, disponível em todos os planos. O Conn2Flow é apenas uma ferramenta que o Claude do usuário chama. Vale igualmente para cada cliente do Conn2Flow com a assinatura dele.
- **Não permitido:** o Conn2Flow usar o login da assinatura de alguém para fazer a IA do próprio painel responder, ou oferecer isso a clientes. Para a IA de dentro do painel, só chave de API.

Reconferir os termos da Anthropic na data da promoção, principalmente antes de anunciar o recurso a clientes.

Limites do conector que moldam o desenho: resultado de ferramenta de até cerca de 150 mil caracteres no claude.ai (25 mil tokens no Claude Code), chamada de até 240 segundos, transporte Streamable HTTP (o HTTP+SSE antigo está sendo aposentado) e token nunca na URL.

## 2. Arquitetura

```
 Claude (assinatura)   ChatGPT / Gemini / outros      Assistente do painel
 claude.ai, app, Code  clientes MCP ou OpenAPI        (chave de API do provedor)
          \                    |                              /
           \                   |                             /
        Servidor MCP remoto  /_api/mcp/                Laço de ferramentas
        (BL-073)                                        (BL-075)
                  \                                     /
                   Catálogo único de ferramentas do Core
                   RBAC do perfil + escopos do token (BL-074) + trilha de auditoria
                                   |
                   Motor api-crud (REQ-283) e bibliotecas do Core
```

Princípios:

1. **Um catálogo, vários consumidores.** A ferramenta é declarada uma vez (nome, descrição, esquema de entrada, permissão exigida) e serve ao MCP, ao assistente do painel e à especificação OpenAPI.
2. **A IA nunca pode mais do que o usuário.** Toda chamada passa pelo RBAC do perfil dono do token e, além disso, pelo escopo do token.
3. **Poucas ferramentas genéricas, não uma por módulo.** Trinta e um módulos vezes sete operações dariam mais de duzentas ferramentas e estourariam o contexto do modelo. O catálogo expõe ferramentas genéricas (`listar_modulos`, `descrever_modulo`, `listar_registros`, `ler_registro`, `criar_registro`, `atualizar_registro`, `mudar_status`, `clonar_registro`) e um punhado de ferramentas específicas onde o genérico não basta (HTML de página, envio de arquivo, publicação).
4. **Manter por padrão (DEC-136).** Exclusão por IA é sempre lógica e pede confirmação; nada some sozinho.
5. **Núcleo público, operação privada.** O Core entrega servidor, catálogo e ferramentas dos módulos básicos. Deploy, host-manager e memória MDD ficam no `conn2flow-site`.

## 3. Ordem recomendada

| Etapa | Item | Entrega | Depende de |
|---|---|---|---|
| 0 | REQ-283, fase 1 | Motor `api-crud` com RBAC | nada (já redigida) |
| 1 | BL-073 | Servidor MCP só de leitura, com PAT em cabeçalho | etapa 0 |
| 2 | BL-074, fatia 1 | Escopos por token checados em toda rota | etapa 1 |
| 3 | BL-073, fatia 2 | Ferramentas de escrita, com confirmação e auditoria | etapa 2 |
| 4 | BL-075 | Assistente do painel usando o catálogo, nas três provedoras | etapa 1 |
| 5 | BL-081 do Site | Ferramentas de operação privada | etapa 3 |
| 5b | [BL-082 do Site](../../../conn2flow-site/memory/backlog/BL-082-conexoes-de-ia-no-portal-conecte-sua-ia-como-produto.md) | "Conecte sua IA" no portal: liberação por plano Cloud, tela de conexão e páginas | etapa 3 |
| 6 | BL-074, fatia 2 | OAuth para conectar com um clique | etapa 2 |
| 7 | BL-076 | Outros clientes de IA e OpenAPI | etapas 1 e 6 |

A etapa 1 já responde ao pedido original: com ela o Otávio cola a URL e o PAT no Claude e consulta o site de qualquer lugar.

## 4. Decisões que o Engenheiro Chefe precisa tomar

> **Situação em 2026-12-12:** o Engenheiro Chefe aprovou a proposta em princípio no chat ("gostei de tudo, vamos fazer sim") e adiou a execução por haver frentes mais urgentes. Nada foi promovido: os itens seguem no backlog, sem requisição nem lote. Na retomada, confirmar as quatro recomendações abaixo e promover a etapa 0.

1. **REQ-283 primeiro?** O programa inteiro se apoia nela. Recomendação: promover a fase 1 da REQ-283 como abertura do programa.
2. **MCP no Core ou no Site?** O BL-026 do Site registrou "MCP interno, site e core". Recomendação: servidor e catálogo no Core (open source, vale para toda instalação); ferramentas privadas no Site, registradas por hook.
3. **Escrita com confirmação.** Ponto em aberto desde o BL-026. Recomendação: leitura livre; escrita pede confirmação do cliente de IA; exclusão e publicação em produção exigem escopo próprio.
4. **BL-055 e o OAuth.** O BL-055 manda remover o `oauth-authenticate` legado. O OAuth do BL-074 é outro fluxo (servidor de autorização para conectores) e não ressuscita o legado; convém promover o BL-055 antes, para não haver dois fluxos.

---
id: "BL-074"
title: "Escopos por token checados em toda rota da API e servidor OAuth para conectores de IA"
status: "IN-DISCUSSION"
type: "security + architecture + api"
priority: "P1"
date: "2026-12-12"
author: "architect"
origin: "Engenheiro Chefe Humano, no chat, 2026-12-12 (programa BL-071)"
target_repo: "conn2flow"
summary_short: "Faz o escopo do token valer de verdade (hoje é emitido e não é checado) e acrescenta o fluxo OAuth que os conectores de IA usam para conectar com um clique, sem colar PAT."
summary_medium: "Fatia 1: PAT com escopos escolhidos na criação (leitura, escrita, exclusão, por grupo de módulos) e checagem em api_authenticate() para toda rota, inclusive o MCP. Fatia 2: servidor de autorização OAuth com PKCE, metadados de descoberta e registro dinâmico de cliente, para o conector do Claude e de outros clientes abrir a tela de login do próprio Conn2Flow e receber um token com escopo."
---

# BL-074 — Escopos por token e OAuth para conectores de IA

- **Tipo:** Security / Architecture / API
- **Status:** `IN-DISCUSSION`
- **Programa:** [BL-071](BL-071-conexoes-de-ia-programa-mcp-api-e-provedores.md)
- **Relacionados:** [BL-018](BL-018-seguranca-achados-reescrita-docs.md), [BL-055](BL-055-remocao-completa-oauth-authenticate-em-favor-de-pat-perfil-usuario.md), BL-023 do Site (escopos de chave de API)
- **Arquivos prováveis:** `gestor/controladores/api/api.php` (`api_authenticate()`), `gestor/bibliotecas/oauth2.php`, `gestor/modulos/perfil-usuario/`

## 1. Motivação

A documentação da API registra a lacuna: o campo `scope` é emitido, mas não há checagem de escopo por endpoint em `api_authenticate()`. Hoje um PAT vale tudo o que o perfil do dono vale. Para um humano com um script isso é aceitável; para um modelo de linguagem que lê conteúdo escrito por visitantes e decide sozinho qual ferramenta chamar, não é. O token entregue a uma IA precisa poder ser menor do que o usuário.

## 2. Escopo planejado

### Fatia 1 — Escopos de verdade no PAT

1. Na criação do PAT em `/perfil-usuario/`, o usuário escolhe os escopos: leitura, escrita, exclusão, e opcionalmente os grupos de módulos alcançados. Um atalho "Token para assistente de IA" já vem com leitura e escrita, sem exclusão.
2. `api_authenticate()` passa a devolver os escopos, e toda rota declara o escopo que exige. Rota sem declaração nega por padrão.
3. A permissão efetiva é a interseção entre o RBAC do perfil e o escopo do token.
4. Tokens existentes continuam funcionando com o escopo completo (nada quebra), mas a tela os marca como "sem restrição" e convida a trocar.
5. Validade obrigatória e data do último uso visíveis na lista de tokens.

### Fatia 2 — OAuth para conectores

1. Servidor de autorização com código de autorização e PKCE (S256 obrigatório), tela de consentimento que lista os escopos pedidos e token de renovação.
2. Descoberta: metadados do recurso protegido e do servidor de autorização em `/.well-known/`, e 401 com `WWW-Authenticate` apontando para eles.
3. Registro de cliente: registro dinâmico (RFC 7591) e documento de metadados de cliente, que são os dois modos que o conector do Claude aceita por padrão. Retorno autorizado para `https://claude.ai/api/mcp/auth_callback` e para `localhost` em qualquer porta (Claude Code).
4. Tela de "Aplicativos conectados" no perfil, com revogação.
5. O fluxo de credenciais de máquina (`client_credentials`) fica de fora: os conectores não o usam.

## 3. Restrições de desenho

- Os pontos de descoberta, registro e token precisam responder em menos de 10 segundos, e a renovação em menos de 30, que são os limites do conector.
- Versões da especificação de autorização do MCP aceitas pelo Claude: 2025-03-26, 2025-06-18 e 2025-11-25. Conferir a vigente na data da promoção.
- O registro dinâmico é um ponto aberto à internet: precisa de limite de requisições e de expiração para clientes nunca usados.
- A instalação distribuída autentica no Central. A decidir se o OAuth do conector mora no Central, no cliente ou nos dois.

## 4. Relação com o BL-055

O BL-055 remove o `oauth-authenticate` legado e deixa o PAT como caminho único. Este item não contradiz isso: a fatia 1 fortalece o PAT, e a fatia 2 é um fluxo novo, padronizado, com outra finalidade. Recomendação: promover o BL-055 antes da fatia 2, para a base de código não carregar dois fluxos OAuth ao mesmo tempo.

## 5. Pontos a definir na promoção

1. Granularidade dos escopos: três níveis globais bastam, ou já nasce por módulo.
2. Onde mora o servidor de autorização em instalação distribuída.
3. Se a fatia 2 espera demanda real (o PAT em cabeçalho já atende o Otávio) ou entra logo, pensando nos clientes do Conn2Flow Pro.

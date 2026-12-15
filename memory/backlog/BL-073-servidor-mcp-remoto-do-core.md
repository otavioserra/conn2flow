---
id: "BL-073"
title: "Servidor MCP remoto do Core em /_api/mcp/: catálogo de ferramentas sobre o motor api-crud, com PAT em cabeçalho"
status: "IN-DISCUSSION"
type: "feature + architecture + ai + api"
priority: "P1"
date: "2026-12-12"
author: "architect"
origin: "Engenheiro Chefe Humano, no chat, 2026-12-12 (programa BL-071)"
target_repo: "conn2flow"
summary_short: "Endpoint MCP (Streamable HTTP) no Core que deixa o Claude da assinatura, e qualquer outro cliente MCP, consultar e operar a instalação com o PAT do usuário e o RBAC do perfil."
summary_medium: "Cria o catálogo único de ferramentas do Core e o expõe em /_api/mcp/ por Streamable HTTP, autenticado por PAT em cabeçalho. Primeira fatia só de leitura; segunda fatia com escrita, confirmação, auditoria e respeito à DEC-136. Reaproveita o motor api-crud da REQ-283 e permite que módulos e projetos registrem ferramentas próprias por hook."
---

# BL-073 — Servidor MCP remoto do Core (`/_api/mcp/`)

- **Tipo:** Feature / Architecture / AI / API
- **Status:** `IN-DISCUSSION`
- **Programa:** [BL-071](BL-071-conexoes-de-ia-programa-mcp-api-e-provedores.md)
- **Depende de:** [REQ-283](../human-requests/req-283.md), fase 1 (motor `api-crud` e RBAC por perfil)
- **Arquivos prováveis:** `gestor/controladores/api/api.php` (rota nova ao lado de `auth`, `oauth`, `project`, `system`), biblioteca nova `gestor/bibliotecas/ia-ferramentas.php` (catálogo) e controlador novo `gestor/controladores/api/api-mcp.php`

## 1. Motivação

Hoje nenhum assistente de IA de fora consegue operar uma instalação do Conn2Flow. Com um servidor MCP remoto, o usuário cola a URL do site e um PAT no Claude (claude.ai, desktop, celular ou Claude Code) e passa a consultar e editar páginas, publicações, formulários e arquivos conversando, pagando pela própria assinatura e sem chave de API cadastrada no painel.

## 2. Escopo planejado

### Fatia 1 — Catálogo e servidor só de leitura

1. **Catálogo de ferramentas** (`ia-ferramentas.php`): cada ferramenta declara nome, descrição, esquema JSON de entrada, módulo e operação exigidos no RBAC e se lê ou escreve. Módulos e projetos acrescentam ferramentas por hook (`ia.ferramentas.registrar`).
2. **Ferramentas genéricas de leitura**: `listar_modulos` (só os que o perfil acessa), `descrever_modulo` (campos e operações, a partir do `<modulo>.json`), `listar_registros` (paginado, com busca e filtro de status e idioma) e `ler_registro`.
3. **Servidor MCP** em `POST /_api/mcp/`: JSON-RPC por Streamable HTTP, com `initialize`, `tools/list` e `tools/call`. Sem estado de sessão no servidor, para funcionar em hospedagem PHP comum (sem processo residente).
4. **Autenticação**: `Authorization: Bearer c2f_pat_...`. Token na URL é recusado. Sem token, resposta 401 com `WWW-Authenticate`, já no formato que o OAuth do BL-074 vai precisar.
5. **Interruptor no painel**: o servidor nasce desligado; liga-se em `admin-environment` (ou `admin-ia`), com a URL do conector e o passo a passo exibidos na tela.

### Fatia 2 — Escrita, confirmação e auditoria

1. Ferramentas `criar_registro`, `atualizar_registro`, `mudar_status` e `clonar_registro`, delegando ao motor `api-crud` (e aos hooks de cada módulo, como a recompilação de CSS da página).
2. Ferramentas específicas onde o genérico não basta: ler e gravar o HTML de uma página, enviar arquivo ao gerenciador e publicar.
3. Anotações de ferramenta do MCP (`readOnlyHint`, `destructiveHint`) preenchidas, para o cliente de IA pedir confirmação nas que escrevem.
4. Exclusão sempre lógica (`status='D'`), nunca definitiva, e só com escopo próprio (DEC-136).
5. Trilha de auditoria: quem (usuário e token), qual ferramenta, quais argumentos, resultado e duração. Tela de consulta no painel.

## 3. Restrições de desenho

- **Limites do conector**: resultado de até cerca de 150 mil caracteres (25 mil tokens no Claude Code) e chamada de até 240 segundos. Toda listagem é paginada; HTML grande é devolvido em partes; operação longa devolve um identificador de tarefa para consulta posterior.
- **Conteúdo de terceiros é dado, não instrução.** Mensagens de contato e respostas de formulário chegam ao modelo como texto escrito por visitantes anônimos. As ferramentas devolvem esse conteúdo marcado como não confiável, e as de escrita não devem ser encadeadas automaticamente a partir dele.
- **`HTML_SANITIZE`**: o nível administrativo dispensa a sanitização. Um PAT de administrador herdaria isso. A decidir na promoção se a escrita por MCP usa o nível administrativo ou um nível intermediário.
- **Limite de requisições** por token e CORS restrito, reaproveitando o que a REQ-107 entregou para a API.
- **Segredos fora do catálogo**: chaves de provedores, SMTP, gateways e `.env` nunca são devolvidos por ferramenta.

## 4. Critérios de aceite (rascunho)

- [ ] `claude mcp add --transport http conn2flow https://<site>/_api/mcp/ --header "Authorization: Bearer <PAT>"` conecta e lista as ferramentas.
- [ ] O mesmo endereço funciona como conector personalizado no claude.ai.
- [ ] Um perfil sem acesso a um módulo não o vê em `listar_modulos` nem o alcança por `tools/call`.
- [ ] Token revogado em `/perfil-usuario/` deixa de funcionar na chamada seguinte.
- [ ] Toda chamada de escrita aparece na trilha de auditoria.
- [ ] PHPUnit cobre o protocolo, o RBAC e a paginação; teste no Lab com o cliente real.

## 5. Pontos a definir na promoção

1. Onde fica o interruptor e a tela de auditoria (`admin-environment`, `admin-ia` ou módulo novo).
2. Nível de sanitização da escrita por MCP.
3. Se a fatia 1 já sai com recursos MCP (`resources/list`) para a documentação dos módulos, ou só com ferramentas.

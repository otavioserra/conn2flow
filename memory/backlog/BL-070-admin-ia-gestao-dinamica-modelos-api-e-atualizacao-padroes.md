---
id: "BL-070"
title: "Admin IA & Provedores: atualização dos modelos padrão + gestão dinâmica de modelos pelo painel (descoberta via API, inclusão, remoção e alteração online)"
status: "IN-DISCUSSION"
priority: "P2"
date: "2026-12-10"
author: "architect"
origin: "Engenheiro Chefe Humano — evolução do módulo admin-ia e ia-provedores.php"
target_repo: "conn2flow"
summary_short: "Atualiza os modelos padrão da plataforma e expande o admin-ia para listar modelos via API dos provedores, incluir, remover e trocar modelos diretamente pelo painel (e via API/agente)."
summary_medium: "Elimina a dependência de deploy de código para adotar novos modelos de IA: atualiza os modelos padrão de fábrica em ia-provedores.php (texto, imagem e áudio/STT), adiciona descoberta de modelos via API de cada provedor (Gemini, OpenAI, Anthropic e OpenAI-compatíveis) e cria gestão completa de catálogo de modelos no admin-ia, mantendo fallback padrão da plataforma."
---

# BL-070 — `admin-ia` & Provedores: Atualização dos Modelos Padrão + Gestão Dinâmica de Modelos pelo Painel (Descoberta via API, Inclusão e Remoção)

- **Repositório:** `conn2flow` Core (`gestor/bibliotecas/ia-provedores.php`, `gestor/modulos/admin-ia/`, `gestor/bibliotecas/ia.php`)
- **Coordenação:** `conn2flow-site` ([BL-026](../../../conn2flow-site/memory/backlog/BL-026-agentes-de-ia-no-painel.md) Frente 16, [BL-027](../../../conn2flow-site/memory/backlog/BL-027-frente-de-ia-pendencias-e-retomada.md) item 11 e [BL-078](../../../conn2flow-site/memory/backlog/BL-078-voz-para-texto-gemini-transcribe-assistente-e-caixas-ia.md) Voz para Texto).
- **Prioridade:** Média (`P2`).

---

## 1. Motivação

Hoje os modelos padrão de cada provedor ficam fixos no código em `gestor/bibliotecas/ia-provedores.php` (ex.: `models/gemini-3-flash-preview`, `models/gemini-2.5-flash-image`, `claude-sonnet-5-5`, `gpt-4.1-mini`, `gpt-image-1`) e o cadastro em `admin-ia` só permite digitar um único modelo de texto e um de imagem por servidor, sem catálogo gerenciável.

Com lançamentos frequentes de modelos mais baratos e rápidos (como `gemini-transcribe-1` para voz para texto e novas gerações de texto/imagem), depender de atualização de código da plataforma para liberar um modelo novo gera atraso operacional. A plataforma deve continuar enviando **modelos padrão atualizados de fábrica**, mas o administrador (e futuramente API/agentes autorizados) precisa ter autonomia para **descobrir via API, incluir, ativar, definir como padrão por modalidade e remover modelos diretamente pelo painel** no mesmo dia em que um modelo for lançado.

---

## 2. Escopo Planejado

### Fatia 1 — Atualização dos Modelos Padrão da Plataforma (`ia-provedores.php` & Seeds)
1. **Revisar e atualizar os modelos padrão de fábrica** em `ia_provedores()` para os lançamentos mais recentes e econômicos de cada provedor (`gemini`, `anthropic`, `openai`), cobrindo:
   - **Texto / Chat** (modelo rápido/econômico padrão + opções mais capazes).
   - **Imagem** (geração/edição).
   - **Áudio / Speech-to-Text** (novo campo `modelo_audio` / `modelo_transcricao`, com `models/gemini-transcribe-1` como padrão no Gemini — integrado ao `BL-078` do `conn2flow-site`).
2. **Alinhar defaults no `conn2flow-site`**: atualizar os modelos padrão do Assistente Geral, IA nos Campos, Redator, Concierge do Demo (`REQ-182`) e tabela de referência de custos em Gestão de IA (`REQ-116`).

### Fatia 2 — Descoberta de Modelos via API dos Provedores (`ia_provedor_listar_modelos()`)
1. **Nova função `ia_provedor_listar_modelos($servidor)` em `gestor/bibliotecas/ia-provedores.php`**:
   - **Google Gemini**: `GET {url_base}/models` com cabeçalho `x-goog-api-key` (paginação `nextPageToken`, leitura de `name`, `displayName`, `supportedGenerationMethods`, `inputTokenLimit`, `outputTokenLimit`).
   - **OpenAI e OpenAI-compatíveis** (Groq, OpenRouter, Ollama, vLLM, etc.): `GET {url_base}/models` com `Authorization: Bearer ...`.
   - **Anthropic Claude**: `GET {url_base}/models` com `x-api-key` + `anthropic-version`.
2. **Normalização única de saída**: retornar lista padronizada com `id`, `nome`, `provedor`, `modalidades` (`texto`, `imagem`, `audio`, `multimodal`) e `origem` (`api` vs `padrao_plataforma` vs `manual`).
3. **Resiliência e segurança**: timeout curto, cache sob demanda (botão "Buscar modelos no provedor"), chave nunca exposta ao navegador e tratamento limpo quando um provedor `openai-compativel` não implementar `/models`.

### Fatia 3 — Gestão Dinâmica de Modelos no Painel (`admin-ia`) + API / Agentes
1. **Catálogo de modelos por servidor/provedor no `admin-ia`**:
   - **Buscar via API**: botão "Sincronizar / Listar modelos da API" que exibe os modelos retornados pelo provedor com filtro por nome e modalidade (Texto, Imagem, Voz/Transcrição).
   - **Incluir / Remover / Ativar-Desativar**: o operador seleciona modelos da lista da API para adicionar ao catálogo ativo da instalação — ou inclui manualmente o ID de um modelo recém-lançado — e pode remover/desativar modelos obsoletos diretamente pelo painel.
   - **Seleção de padrão por modalidade**: definir qual modelo ativo é o padrão para **Texto**, **Imagem** e **Áudio/STT** (com fallback automático para o padrão enviado pela plataforma caso nenhum customizado esteja marcado).
   - **Preservação do padrão da plataforma**: botão "Restaurar padrões da plataforma" e garantia de que atualizações do Core não sobrescrevem modelos adicionados manualmente pelo usuário (alinhado à `DEC-136`).
2. **Alteração online via API / Agentes**:
   - Expor operações estruturadas no controlador/biblioteca (protegidas por permissão administrativa e CSRF/escopo de API) para listar, incluir, ativar/desativar, definir padrão e remover modelos online — pronto para ser consumido tanto pela UI do `admin-ia` quanto por API externa ou agentes internos (`BL-026` Frentes 5 e 7).

---

## 3. Pontos a Definir na Promoção para REQ

1. **Persistência do catálogo**: decidir entre coluna JSON estruturada em `servidores_ia` (mais simples, zero tabela extra) ou tabela dedicada `servidores_ia_modelos` (melhor para guardar metadados por modelo, custo unitário para o `REQ-116`, modalidade e status ativo/inativo). *Recomendação do Arquiteto: tabela dedicada `servidores_ia_modelos` (ou tabela genérica vinculada ao `id_servidores_ia`), pois facilita precificação por modelo na Gestão de IA e seleção em combos nos módulos.*
2. **Lista exata dos "últimos modelos" no momento da promoção**: confirmar na data da REQ quais versões estáveis mais recentes de Gemini, Claude e OpenAI entram como padrão de fábrica.
3. **Permissões para API/Agente**: definir se a troca de modelos por agente interno exige confirmação humana explícita ou pode ocorrer com escopo administrativo dedicado.

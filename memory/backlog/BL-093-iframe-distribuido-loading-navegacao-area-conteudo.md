---
id: "BL-093"
title: "Iframe Distribuído — Loading UI 3.0 na Área de Conteúdo Durante Troca de Tela (Sem Travar Menu Lateral nem Topbar)"
status: "PROMOTED"
date: "2026-12-16"
author: "architect"
target_repo: "conn2flow"
summary_short: "Exibe um loading UI 3.0 limpo restrito à área útil do iframe distribuído sempre que o usuário navega/clica para trocar de tela dentro do iframe (eliminando a tela branca), mantendo menu lateral e topbar livres para troca de módulo."
summary_medium: "Complemento UX da investigação de latência REQ-368: ao clicar em links/ações de navegação dentro do iframe distribuído, ativar um overlay de carregamento UI 3.0 cobrindo somente a área do iframe (nunca a sidebar nem a topbar), desativado automaticamente no load/ready da nova tela e sem reintroduzir o giro duplo corrigido na REQ-358.\nPronto para promover em conjunto com o fix da REQ-368 assim que o diagnóstico retornar."
---

# BL-093 — Iframe Distribuído: Loading UI 3.0 na Área de Conteúdo Durante Navegação

- **Status:** `PROMOTED` → [REQ-369](../human-requests/req-369.md) (`BATCH-379`).
- **Origem:** solicitação do Engenheiro Chefe Humano em 2026-12-16 durante a abertura da `REQ-368`.

## Briefing Original (Citação Literal)

> "Outra coisa também, meu querido, eu queria colocar um loading, já que você vai olhar aí, cara, sempre que clicou em alguma coisa dentro do iframe, fazer um loading, porque fica a tela branca muitas vezes, não é legal. Na tela branca que fala no próprio iframe que muda de tela, seria ideal ficar um loading na área que aparece. Eu acho que a área inteira, sem ser o menu, o usuário tem acesso a mudar, seria interessante."

## Diretrizes de Design (para a REQ de implementação)

1. **Escopo visual estrito:** o overlay de loading cobre **apenas a área útil do iframe** (nunca o menu lateral esquerdo nem a topbar do pai), permitindo que o usuário troque de módulo pelo menu a qualquer instante sem ficar preso.
2. **Gatilhos limpos (sem falsos positivos):**
   - Disparar ao navegar dentro do iframe (clique em link interno válido que realmente vai trocar a página, submit de formulário de navegação ou `beforeunload` dentro do iframe);
   - **Ignorar** cliques com `Ctrl`/`Cmd`/`Shift`/botão do meio, `target="_blank"`, `download`, âncoras `#...`, `javascript:` e cliques já cancelados por `event.defaultPrevented` (como modais/ações AJAX);
   - **Zero giro duplo (`REQ-358`):** coordenar o único spinner no container do iframe no pai via `postMessage` (`iframe:navigating` → `iframe:ready` / `load`), com fallback de segurança (timeout) para nunca ficar preso caso um download ou resposta cancelada ocorra.
3. **Estética UI 3.0:** fundo sutil translúcido sobre o conteúdo anterior (evitando o flash de tela branca), spinner UI 3.0 centralizado na área visível do iframe (respeitando o `scrollY` do pai!) e respeito a `prefers-reduced-motion: reduce`.

## Próximo Passo

Promover junto com as otimizações de latência apontadas pelo diagnóstico da `REQ-368` (`BATCH-378`).

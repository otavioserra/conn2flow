---
id: "BL-077"
title: "Editor HTML Visual (html-editor.php): Bloqueio de Drag-and-Drop Dentro de Blocos de Código (<pre>, <code>, <script>, <style>) e Marcadores @[[...]]@"
status: "IN-DISCUSSION"
type: "bugfix + ux + html-editor + core"
date: "2026-12-12"
author: "architect"
target_repo: "conn2flow"
summary_short: "Impede que elementos arrastados na edição visual manual do Editor HTML sejam soltos inadvertidamente dentro de blocos de código ou marcadores dinâmicos do Gestor."
---

# BL-077 — Editor HTML Visual: Proteção contra Drag-and-Drop Dentro de Blocos de Código

- **Repositório Alvo:** `conn2flow` (Core — `gestor/bibliotecas/html-editor.php` e assets JS/CSS do editor visual)
- **Origem:** Reunião de briefing Otávio & Miguel de 2026-12-12 (`00:26:45` — relato prático das edições visuais manuais feitas no painel do SnapPhoton)
- **Relacionados:** [BL-065](BL-065-assistente-ia-imagem-referencia-no-prompt-multimodal.md) (Evoluções do Editor HTML)
- **Prioridade:** **P2 — Qualidade de Autoria Visual & Prevenção de Corrupção de Marcação**

---

## 1. Problema Observado em Uso Real

Durante edições visuais manuais de páginas no Editor HTML do painel (`admin-paginas` / modelos), ao arrastar um componente ou elemento pela árvore visual (*drag-and-drop*), o editor permite que o alvo de soltura (*drop target*) caia **dentro de um bloco de código** (como `<pre>`, `<code>`, `<script>`, `<style>` ou blocos contendo variáveis/widgets `@[[...]]@`), injetando HTML visual no meio do código e quebrando a renderização.

---

## 2. Solução Proposta

1. **Lista Canônica de Nós Atômicos / Não-Receptores (`non-droppable containers`):**
   - Marcar `<pre>`, `<code>`, `<script>`, `<style>`, `<svg>`, `<template>` e qualquer container marcado como bloco de código/widget protegido (`[data-c2f-code-block]`, nós contendo `@[[...]]@` ou `<!-- ... -->` estruturais) como **alvos inválidos de drop interno**.
2. **Redirecionamento Inteligente de Zona de Soltura (*Before / After Snap*):**
   - Quando o cursor durante o `dragover` passar sobre um bloco de código, impedir a inserção como filho (`appendChild`) e exibir indicador visual claro de inserção **imediatamente antes ou imediatamente depois** do bloco protegido (baseado na metade superior/inferior do `boundingClientRect`).
3. **Validação no `drop` + Testes Vitest:**
   - Garantir guarda final no handler de `drop` (mesmo em eventos rápidos de mouse/touch) e cobrir com testes automatizados em Vitest simulando arraste sobre `<pre><code>...</code></pre>` e widgets `@[[widgets#...]]@`.

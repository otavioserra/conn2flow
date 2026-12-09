---
id: "BL-065"
title: "Assistente de IA no Editor HTML: anexo/drag-and-drop de imagem de referência visual no prompt e visibilidade de consumo de tokens"
status: "IN-DISCUSSION"
date: "2026-12-09"
author: "architect"
target_repo: "conn2flow"
---

# BL-065 — Assistente de IA com Imagem de Referência Visual no Prompt (Multimodal)

- **Repositório:** `conn2flow` Core (`gestor/modulos/admin-ia/`, `gestor/bibliotecas/ia.php`, componente `#html-editor#`)
- **Origem:** Reunião de testes do SnapPhoton em 2026-12-09 (`00:12:41`–`00:14:24`, feedback do Miguel operando o editor HTML pelo painel).
- **Prioridade:** Média (Onda 3).

---

## 1. Motivação

Ao editar blocos HTML/modelos de página ou cartões de plano pelo Assistente de IA nativo do painel, o usuário hoje só consegue enviar **texto** no prompt. Quando quer reproduzir um layout específico, precisa copiar o HTML para fora, colar um print numa IA externa e trazer o código de volta.

## 2. Escopo Desejado

1. **Botão "Adicionar referência" + Drag-and-Drop / Paste (`Ctrl+V`)** na caixa de prompt do Assistente de IA dentro do Editor HTML:
   - Aceitar upload local rápido (ou seleção da biblioteca de arquivos do site) de 1 a 3 imagens de referência (PNG/JPG/WebP, com redimensionamento/limite seguro).
   - Enviar as imagens como entrada multimodal aos provedores compatíveis já cadastrados em `ia.php` (Gemini, Claude, OpenAI — `REQ-260`).
2. **Transparência de consumo/créditos (Onda 3B)**:
   - Exibir ao operador o saldo/consumo estimado de tokens da conta antes/depois da geração (conectado aos hooks de consumo da `REQ-262` e créditos por perfil).

## 3. Pontos a Definir na Promoção
- Limite máximo de tamanho/resolução por imagem anexada para controlar custo de tokens de visão.
- Preservação obrigatória das variáveis e blocos `<!-- ... < -->` do alvo de IA quando o prompt inclui imagem de referência.

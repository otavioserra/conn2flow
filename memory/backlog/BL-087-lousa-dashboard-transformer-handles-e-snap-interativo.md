---
id: "BL-087"
title: "Lousa do Dashboard (dashboard-boards): Seleção Tipo Transformer, Alças Vetoriais e Snap Magnético"
status: "PROMOTED"
date: "2026-12-16"
author: "architect"
target_repo: "conn2flow"
summary_short: "Refinamento tátil da Lousa do Dashboard inspirado no Transformer do Konva: moldura de seleção nítida, alças de redimensionamento/rotação, guias magnéticas de alinhamento e feedback fluido sem dependências externas."
summary_medium: "Evolução dedicada à experiência de manipulação direta na Lousa do Dashboard (dashboard-boards / dashboard-pages), desacoplada da REQ-360 do motor UI 3.0.\nFoco em acabamento visual de seleção, alças responsivas a zoom/tela, snap entre objetos e indicação de dimensões em tempo real."
---

# BL-087 — Lousa do Dashboard: Seleção Tipo Transformer, Alças Vetoriais e Snap Magnético

- **Status:** `PROMOTED` → [REQ-361](../human-requests/archive/original/req-361.md) (`BATCH-371`)
- **Origem:** curadoria arquitetural de 2026-12-15 (`konvajs.org` — padrão visual e tátil do `Transformer`), separada da `REQ-360` para preservar atomicidade do motor UI 3.0 (`controles.css` / `controles.js`).
- **Módulos relacionados:** `dashboard` (`dashboard-boards` / Lousa de posição livre da série `REQ-248`..`REQ-259`), `dashboard-pages`.

## Problema / Oportunidade

A Lousa do Dashboard já permite posicionamento livre e objetos visuais (texto, forma, imagem, ícone, botão), mas a experiência de manipulação direta pode ganhar um salto expressivo de precisão e percepção de qualidade ao adotar o padrão de interação direta visto em editores vetoriais/canvas modernos (como o `Transformer` do Konva) — implementado nativamente em DOM/SVG + Vanilla JS sobre a nossa própria arquitetura.

## Escopo Candidato (para REQ futura)

1. **Moldura Transformer UI 3.0**: contorno nítido usando `--c2fc-acao`, alças de canto/aresta com área de toque confortável (desktop e touch) e alça de rotação opcional com indicador angular discreto.
2. **Guias Magnéticas (Snap) e Cotas Temporárias**: linhas-guia de alinhamento (centro, bordas e espaçamento igual entre objetos vizinhos) que aparecem suavemente durante o arraste/redimensionamento.
3. **Micro-badge de Geometria em Tempo Real**: pequeno selo flutuante (`W × H` / `X, Y` / ângulo) acompanhando o objeto durante a manipulação e sumindo ao soltar.
4. **Respeito à Acessibilidade e Performance**: manipulação por `transform` durante o drag (comprometendo coordenadas finais no `pointerup`), atalhos de teclado (setas = 1 px, Shift+setas = 10 px, `Esc` desmarca) e zero bibliotecas externas pesadas.

## Próximo Passo

Aguardar fechamento da `REQ-360` (Camada Motion UI 3.0) e priorização do Engenheiro Chefe Humano para promover a uma REQ específica da Lousa.

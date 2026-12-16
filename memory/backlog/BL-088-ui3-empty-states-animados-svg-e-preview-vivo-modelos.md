---
id: "BL-088"
title: "UI 3.0 Visual Polish — Empty States SVG Stroke-Drawing, Preview Vivo em Modelos/Widgets e Referência CSS3D para Sites"
status: "PROMOTED"
date: "2026-12-16"
author: "architect"
target_repo: "conn2flow"
summary_short: "Evolução visual complementar da UI 3.0 e do ecossistema: ilustrações SVG stroke-drawing leves para empty states/sucesso, experiência dual-pane com preview vivo em Modelos/Widgets/IA e efeitos CSS3D opt-in para sites públicos."
summary_medium: "Agrupa três frentes visuais de segunda onda identificadas na curadoria de 2026-12-15 (Lottie, Remotion, Anime.js e Lume), todas mantidas fora da REQ-360 para manter o motor UI 3.0 enxuto.\nPrevê implementação em SVG/CSS puros sem adicionar runtimes externos pesados."
---

# BL-088 — Empty States SVG Animados, Preview Vivo em Modelos/Widgets e Referência CSS3D para Sites Públicos

- **Status:** `PROMOTED` (frentes 1 e 2 de Core → [REQ-361](../human-requests/archive/original/req-361.md) / `BATCH-371`; frente 3 CSS3D permanece como referência para `conn2flow-site`)
- **Origem:** curadoria arquitetural de 2026-12-15 (`lottie`, `remotion.dev`, `animejs.com`, `lume.io`), registrada como segunda onda visual após a `REQ-360`.

## Frentes Candidatas (para fatiar conforme prioridade)

1. **Empty States e Feedbacks de Sucesso com SVG *Stroke-Drawing* Puro (inspiração Lottie / Anime.js):**
   - Criar um conjunto pequeno (4–6) de ilustrações vetoriais minimalistas em SVG inline animadas apenas com `stroke-dashoffset` CSS (zero runtime Lottie, tematizadas por `--c2fc-acao*` e estáticas sob `prefers-reduced-motion`).
   - Aplicações: listagens vazias (`interface-listar-tailwind`), conclusões de fluxo (atualização concluída, 2FA ativado, exportação `.c2fdemo`) e onboarding do Modo Demo.
2. **Experiência Dual-Pane e Cartões com Prévia Viva em Modelos/Widgets/IA (inspiração Remotion):**
   - Evoluir a grade `.c2fc-modelos-grade` e o fluxo do Assistente IA / Editor HTML com transições suaves de preview em tempo real e destaque interativo ao passar o cursor nos cartões de modelo/widget.
3. **Componentes/Modelos CSS3D Espaciais Opt-in para Páginas Públicas (`conn2flow-site`, inspiração Lume):**
   - Não entra no painel administrativo; fica como referência para modelos públicos (hero sections com profundidade em perspectiva CSS pura + paralaxe suave controlada por ponteiro/scroll e desativada sob `prefers-reduced-motion`).

## Próximo Passo

Priorizar fatia por fatia após a homologação da `REQ-360` (`BATCH-370`).

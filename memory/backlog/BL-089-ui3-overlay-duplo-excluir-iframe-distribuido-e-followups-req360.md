---
id: "BL-089"
title: "UI 3.0 — Overlay Duplo no Excluir Dentro do Iframe Distribuído (Produtos) e Follow-ups Menores da REQ-360"
status: "PROMOTED"
date: "2026-12-16"
author: "architect"
target_repo: "conn2flow"
summary_short: "Registra o bug visual de overlay duplo (faixa mais escura no topo) ao clicar em Excluir no módulo Produtos dentro do iframe distribuído, mais os ajustes finos A2/A3/M5 da REQ-360, para correção conjunta com BL-087 e BL-088."
summary_medium: "Achado na homologação humana da REQ-360 (2026-12-15): ao clicar em Excluir no módulo Produtos no ambiente distribuído, surgem dois overlays sobrepostos (faixa mais escura na parte superior), enquanto o Ctrl+K funciona normalmente.\nAgrupa também os follow-ups menores A2 (admin-comunicacao 1ª troca de aba), A3 (escala .97 sob reduced-motion) e M5 (saída animada do picker distribuído)."
---

# BL-089 — Overlay Duplo no Excluir do Iframe Distribuído (Produtos) e Follow-ups da REQ-360

- **Status:** `PROMOTED` → [REQ-361](../human-requests/archive/original/req-361.md) (`BATCH-371`, promovido em conjunto com [BL-087](BL-087-lousa-dashboard-transformer-handles-e-snap-interativo.md) e [BL-088](BL-088-ui3-empty-states-animados-svg-e-preview-vivo-modelos.md)).
- **Origem:** homologação visual da [REQ-360](../human-requests/archive/original/req-360.md) / [BATCH-370](../implementation/archive/original/BATCH-370.md) em 2026-12-15.

## 1. Achado Principal — Overlay Duplo ao Excluir no Módulo Produtos (Distribuído)

### Citação Literal do Engenheiro Chefe Humano
> "Quando eu clico no excluir dentro do módulo produtos no distribuído, ele já aparece um overlay, um errinho em cima do overlay, como se tivesse dois overlays em cima do outro. Já tinha acontecido esse errinho, aparece uma faixa mais escura em cima. Mas o Ctrl+K está funcionando, então é erro do próprio modal de exclusão com efeito no distribuído, pelo que eu entendi, e não do Ctrl+K em si."

### Sintoma e Pontos de Investigação (para o Executor na próxima REQ)
- **Onde:** ação **Excluir** dentro do módulo **Produtos** aberto via iframe distribuído (`distribuido-conn2flow.local`).
- **Sintoma:** ao acionar a confirmação de exclusão, o overlay aparece duplicado / com uma faixa mais escura sobreposta na parte superior (provável sobreposição entre o backdrop coordenado no pai via `postMessage` de `distributed-frame.js` / `REQ-338` e o `.c2fc-overlay` / transição de entrada/saída do diálogo de exclusão dentro do iframe).
- **Contraste:** `Ctrl+K` (paleta `<dialog>`) no mesmo iframe distribuído funcionou normalmente sem faixa dupla.

## 2. Follow-ups Menores da REQ-360 (`BATCH-370`) para Fechar no Mesmo Lote

1. **A2 (`admin-comunicacao`):** na 1ª troca de aba, `admin-comunicacao.js` reescreve `className` e remove `c2fc-aba`, fazendo a primeira troca saltar em vez de deslizar o indicador FLIP.
2. **A3 (`controles.css` — `@starting-style` sob `prefers-reduced-motion`):** `dialog[data-c2f-dialogo]` não fullscreen medido imediatamente no `onVisible` lê escala `0.97`, inclusive sob `reduced-motion`; remover a escala no `@starting-style` quando `prefers-reduced-motion: reduce`.
3. **M5 (picker distribuído `.c2f-distributed-picker`):** atualmente chama `close()` + `remove()` sem animação de saída.

## Próximo Passo

Incluir este item no próximo intake visual junto com `BL-087` e/ou `BL-088`.

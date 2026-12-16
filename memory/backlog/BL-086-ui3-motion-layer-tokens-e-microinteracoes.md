---
id: "BL-086"
title: "UI 3.0 Motion Layer — Tokens de Movimento, Transições Nativas, Indicador FLIP e Micro-interações Zero-Dependência"
status: "PROMOTED"
date: "2026-12-15"
author: "architect"
target_repo: "conn2flow"
summary_short: "Consolida a camada nativa de motion e micro-interações do motor UI 3.0 em controles.css e controles.js sem bibliotecas externas, promovida imediatamente para REQ-360 / BATCH-370."
summary_medium: "Inspirada na curadoria de Motion.dev, Anime.js e Ola, esta camada introduz tokens de duração e curva spring em controles.css, transições nativas em <dialog>/drawers/paleta/selects/toasts, indicador deslizante FLIP em abas/subnav e helpers c2fControles.movimento.\nPromovida para REQ-360 (BATCH-370) em 2026-12-15."
---

# BL-086 — UI 3.0 Motion Layer (Tokens de Movimento & Micro-interações Zero-Dependência)

- **Status:** `PROMOTED` → [REQ-360](../human-requests/archive/original/req-360.md) (`BATCH-370`)
- **Origem:** curadoria arquitetural de 2026-12-15 a partir de referências open-source de animação (`motion.dev`, `animejs.com`, `franciscop/ola`), com diretriz explícita do Engenheiro Chefe Humano de absorver as ideias diretamente no motor nativo UI 3.0 sem acoplar bibliotecas externas.

## Resumo da Visão

Elevar o acabamento visual e tátil do painel administrativo UI 3.0 mantendo o princípio de **zero dependências externas**, **tematização integral por tokens `--c2fc-*`** e **respeito estrito a `prefers-reduced-motion: reduce`**:

1. **Tokens de Motion em `controles.css`**: durações (`--c2fc-dur-rapida`, `--c2fc-dur-base`, `--c2fc-dur-suave`), curvas (`--c2fc-curva-padrao`, `--c2fc-curva-mola`, `--c2fc-curva-mola-suave` via CSS `linear()`) e `--c2fc-backdrop-blur`.
2. **Transições nativas de entrada e saída** em `<dialog>` (`data-c2f-dialogo`, `data-c2f-drawer`, `.c2fc-paleta`, `.c2f-distributed-picker`) via `@starting-style` + `transition-behavior: allow-discrete` com degradação graciosa.
3. **Indicador deslizante FLIP** em `[data-c2f-abas]` e `[data-c2f-subnav]` (com tratamento limpo para quebra de linha `flex-wrap`).
4. **Micro-interações táteis** em selects (`.c2fc-select`), chaves (`.c2fc-chave`), toasts (`.c2fc-aviso` com saída suave), passos (`.c2fc-passos`), pills de filtro e divisor sutil `.c2fc-divisor-hachura`.
5. **Helpers leves `c2fControles.movimento`**: `numero()` (interpolação contínua de métricas sem pulo), `escalonar()` (*stagger* com teto de latência) e `deslizarIndicador()` (FLIP).

## Encaminhamento

Promovido na íntegra para [req-360.md](../human-requests/archive/original/req-360.md) (`BATCH-370`) com execução orquestrada e limite máximo de 2 subagentes concorrentes.

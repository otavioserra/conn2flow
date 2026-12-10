---
id: "BL-069"
title: "Widget de galeria (galleries-slider / galleries-carousel): figcaption.sr-only sem container relative estoura rolagem horizontal da página"
status: "OPEN"
priority: "P2"
date: "2026-12-10"
author: "architect"
origin: "REQ-201 / BATCH-188 (auditoria E2E da home do transformamp.com e transformamp.local)"
target_repo: "conn2flow"
---

# BL-069 — Galeria (`gestor/modulos/galleries`): `figcaption.sr-only` escapa do recorte e gera rolagem horizontal invisível

## Contexto (BATCH-188, 2026-12-10)

Durante a validação E2E em `transformamp.com` e `transformamp.local`, a página inicial apresentou `scrollWidth` de `10240 px` (em viewport `1280 px`) e `3120 px` (em `390 px`). Apesar de visualmente parecer normal, uma rolagem horizontal real (`Shift + roda do mouse`, gesto lateral no trackpad ou arraste horizontal no celular) desloca a página para uma área vazia à direita (`scrollX = 1500+`).

## Causa raiz comprovada

Na auditoria do código:
- O template do Core `galleries-slider.html` **já possui `relative`** em `figure.gallery-slide` (linha 8).
- O problema concreto da home do `transformamp` veio do template customizado `transformamp/gestor/resources/pt-br/templates/galeria-home/galeria-home.html` (linha 6: `<figure class="gallery-slide m-0 shrink-0 w-full h-full">` sem `relative` + `<figcaption class="sr-only">` filho).
- No Core, `gestor/modulos/galleries/resources/*/templates/galleries-carousel/galleries-carousel.html` (linha 8) também declara `<figure class="gallery-slide snap-center shrink-0 w-80">` sem `relative`.

## Correção proposta

1. Blindar `figure.gallery-slide` com `relative` também em `galleries-carousel.html` (PT-BR/EN/ES) e, se aplicável, `overflow-hidden` na trilha para impedir que qualquer filho `absolute`/`sr-only` em templates derivados escape da viewport.
2. Recompilar os CSS pré-compilados (`*.precompiled.css`) e validar no Chromium em `1280 px` e `390 px` que `document.documentElement.scrollWidth <= window.innerWidth` e `mouse.wheel(1500, 0)` mantém `scrollX === 0`.

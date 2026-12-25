---
id: "BL-085"
title: "Evolução Arquitetural Tailwind: Bundle Consolidado por Layout/Projeto + Delta Online (Fim dos Conflitos de Cascata entre Sidecars)"
status: "PROMOTED"
date: "2026-12-15"
author: "architect"
target_repo: "conn2flow"
summary_short: "Registra a visão arquitetural de médio/longo prazo para substituir centenas de folhas Tailwind por página nos projetos por um bundle consolidado por projeto/layout, mantendo isolamento do Core e compatibilidade total com o Editor Visual online via CDN (browser-contract + delta css_compiled)."
---

# BL-085 — Bundle Tailwind Consolidado por Layout/Projeto + Delta Online

- **Promovido em 2026-12-25:** [REQ-440](../human-requests/req-440.md) / [BATCH-450](../implementation/BATCH-450.md), implementado e publicado só no dev1; aguarda homologação humana. O desenho aprovado está na [DEC-140](../decisions/DEC-140-bundle-tailwind-consolidado-por-projeto.md) e prevalece sobre a proposta abaixo.
- **Origem:** alinhamento estratégico com o operador humano em 2026-12-15, durante a análise de gargalo de compilação (314 páginas no Site) e conflitos recorrentes de cascata no Tailwind v4.
- **Relação com `REQ-359`:** a `REQ-359` resolve a dor imediata de velocidade (Worker Node + pool paralelo) sem mexer no runtime. Este backlog registra a evolução estrutural para ser planejada como ADR/REQ dedicada em momento oportuno.

## Problema Estrutural Atual

A plataforma sustenta três mundos simultâneos sem exigir Node.js em produção:
1. **Core do sistema** (`system-input.css`);
2. **Projeto** (`contents/tailwindcss/input.css`, com liberdade de customização);
3. **Editor online no navegador** (Tailwind Browser CDN + `browser-contract.css`, gravando delta em `css_compiled`).

Porém, compilar centenas de folhas `@layer utilities` independentes por página e empilhá-las no `<head>` (layout + página + componente + hook) cria a armadilha de cascata do Tailwind v4: uma utility simples (`.hidden`) em uma folha posterior sobrescreve variantes responsivas (`lg:flex`) de uma folha anterior, exigindo `tailwind_bundle`, `tailwind_dependencies` e acoplamento de fingerprint entre todas as páginas e o layout — ponto frequente de erro para agentes de IA.

## Visão Arquitetural Proposta (para ADR futura)

1. **Core:** 1 bundle consolidado para o painel administrativo (`system-input.css`), isolado do projeto.
2. **Projeto:** modo opt-in (ou padrão por layout/tema) que compila **1 único bundle CSS do projeto** escaneando todas as páginas/componentes/templates do projeto em uma única passada do Tailwind v4:
   - Ordenação global única de todas as utilities e variantes responsivas (elimina conflitos `.hidden` vs `lg:flex` entre layout e página);
   - Build do projeto inteiro em poucos segundos;
   - Melhor cache HTTP no navegador do visitante.
3. **Editor Online (CDN):** inalterado na experiência — carrega `browser-contract.css`, usa o bundle do projeto como baseline e persiste apenas o delta novo em `css_compiled`.
4. **Impacto a mapear antes da implementação:** `gestor/bibliotecas/gestor.php` (`gestor_pagina_css` / `gestor_css_precompiled_ordenar`), `c2f css:rebuild`, `c2f css:audit`, editor visual e compatibilidade retroativa com projetos existentes.

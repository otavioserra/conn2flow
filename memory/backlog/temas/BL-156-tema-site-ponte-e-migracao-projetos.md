---
id: "BL-156"
title: "Ponte opcional e guia de adoção de tokens --c2fs-* para páginas públicas de projetos"
status: "PROMOTED"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
summary_short: "Fornecer guia bilíngue, classes utilitárias semânticas opcionais e diagnóstico de migração para que projetos existentes adotem --c2fs-* gradualmente por layout ou página sem quebrar o legado."
---

# BL-156 — Ponte opcional e guia de adoção de tokens `--c2fs-*` para páginas públicas de projetos

Origem: desdobramento da arquitetura de Temas de Site Público ([BL-155](BL-155-tema-site-motor-e-tokens-publicos.md)) para viabilizar a transição gradual de projetos reais sem reescrever todas as páginas de uma só vez.

## Escopo previsto

1. **Adesão *opt-in* por layout/página:** Layouts públicos existentes continuam intactos enquanto não declararem `data-c2f-site-tema="1"`; páginas novas ou migradas consomem `var(--c2fs-*)` diretamente (em Tailwind ou CSS autoral) e podem optar por classes utilitárias semânticas leves (ex.: `.c2fs-btn-primario`, `.c2fs-card`, `.c2fs-secao-alt`).
2. **Documentação viva bilíngue:** Seção dedicada em `ai-workspace/{pt-br,en}/docs/guides/ui-themes.md` explicando a fronteira `--c2fc-*` (painel) vs. `--c2fs-*` (site público), exemplos de Hero/Cards/Formulário/Footer e checklist de migração de projetos existentes.
3. **Inventário opcional de cores fixas públicas:** Extensão opcional de `cli/scripts/ui_inventario.py` para auditar uma pasta de layout/páginas públicas de um projeto e apontar cores/fontes fixas candidatas a migração para `--c2fs-*`.

## Situação em 24/12/2026

Promovido à REQ-430 ([BATCH-440](../../implementation/BATCH-440.md)), que entrega o guia de adoção. Classes utilitárias opcionais e diagnóstico de migração não entraram.

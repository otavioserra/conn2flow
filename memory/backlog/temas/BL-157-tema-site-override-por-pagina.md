---
id: "BL-157"
title: "Override de tema de site público por página/rota no painel"
status: "BACKLOG"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
summary_short: "Permitir selecionar no futuro um tema de site específico por página (override sobre o tema padrão do site definido em /admin-environment/)."
---

# BL-157 — Override de tema de site público por página/rota no painel

Origem: diretriz do Engenheiro Chefe Humano em 2026-12-24 (*"No futuro a gente vai chegar nisso, não agora, primeiro vamos fazer geral, mas depois a gente vai especificar, porque vai ter lista de páginas e a página qual que vai ser o tema da página"*).

## Proposta futura (pós-Onda 9)

1. Expor campo opcional `tema_site` (ou chave equivalente) na edição de páginas públicas (`admin-paginas`) permitindo herdar o tema padrão do site (`''`) ou fixar um tema específico do contexto `site` para aquela página/landing page.
2. Em `gestor/bibliotecas/aparencias.php`, o resolvedor do contexto `site` (criado na `REQ-430`) já deixa o gancho de precedência preparado: `preview autenticado -> tema explícito da página (futuro BL-157) -> tema padrão do site (admin-environment) -> fallback padrão`.

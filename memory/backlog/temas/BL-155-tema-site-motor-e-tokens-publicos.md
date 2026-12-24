---
id: "BL-155"
title: "Motor de Temas de Site Público (contexto site) e contrato de tokens --c2fs-* isolado do painel"
status: "PROMOTED"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
summary_short: "Expandir aparencias.php para suportar o contexto site (data-c2f-site-theme e tokens --c2fs-*) totalmente ortogonal ao tema do painel (data-c2f-appearance e --c2fc-*), sem colisão com Editbar."
---

# BL-155 — Motor de Temas de Site Público (`context = site`) e contrato de tokens `--c2fs-*` isolado do painel

Origem: diretriz arquitetural do Engenheiro Chefe Humano em 2026-12-24 para estender a infraestrutura de temas do painel (`admin`) às páginas públicas dos projetos (`site`), permitindo que ambos se somem sem um quebrar o outro.

## Arquitetura proposta (Core neutro)

1. **Separação total de contextos e namespaces:**
   - **Tema do Painel (`contexts` contém `admin`):** atributo `data-c2f-appearance="<id>"`, tokens `--c2fc-*`, preferência por usuário (ou padrão do painel).
   - **Tema do Site (`contexts` contém `site`):** atributo independente `data-c2f-site-theme="<id>"` no `<html>` das páginas públicas aderentes (`data-c2f-site-tema="1"` no layout), tokens em namespace próprio **`--c2fs-*`**, escolha global da instalação/projeto (e opcionalmente variação claro/escuro do site).
   - **Coexistência sem vazamento:** numa página pública acessada por um administrador logado, o site consome `--c2fs-*` (`data-c2f-site-theme`) enquanto a Editbar mantém seu escopo próprio (`--c2f-tb-*` / `--c2fc-*`). Trocar o tema do painel nunca altera o visual do site público e vice-versa.
2. **Contrato público mínimo `--c2fs-*` (Design System Público):**
   - **Marca & Ação:** `--c2fs-primaria`, `--c2fs-primaria-hover`, `--c2fs-primaria-sobre`, `--c2fs-secundaria`, `--c2fs-secundaria-sobre`, `--c2fs-acento`;
   - **Superfícies & Seções:** `--c2fs-fundo`, `--c2fs-secao-alt`, `--c2fs-superficie`, `--c2fs-superficie-elevada`, `--c2fs-header-bg`, `--c2fs-footer-bg`, `--c2fs-borda`, `--c2fs-borda-forte`;
   - **Tipografia dupla:** `--c2fs-fonte-titulo` e `--c2fs-fonte-corpo` (integrado ao suporte de `.woff2` local *self-hosted* da `REQ-428`), além de `--c2fs-tx-titulo`, `--c2fs-tx-corpo`, `--c2fs-tx-suave`;
   - **Geometria & Ritmo:** `--c2fs-raio-botao`, `--c2fs-raio-card`, `--c2fs-raio-input`, `--c2fs-largura-max`, `--c2fs-sombra-card`, `--c2fs-sombra-elevada`.
3. **Validação e modo de prévia segura:**
   - Reaproveitar `aparencia_css_recusa()` em `gestor/bibliotecas/aparencias.php` com escopo `html[data-c2f-site-theme="<id público>"]` e lista de permissão para `--c2fs-*` + regras prefixadas `.tema-<owner>--<id>-*` + `@font-face` local.
   - Modo seguro de prévia de página pública autenticada (ex.: parâmetro interno apenas para administrador autenticado dentro de iframe de mesma origem, suprimindo Editbar durante a inspeção visual).
4. **Flag segura:** Protegido por flag de ambiente (`SITE_THEME_ENABLED=false` por padrão) para adoção gradual sem alterar nenhum projeto existente até ativação explícita.

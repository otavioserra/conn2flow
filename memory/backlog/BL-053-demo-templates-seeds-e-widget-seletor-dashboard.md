---
id: "BL-053"
title: "BL-053 — Modo Demo: Templates de Seeds ('Sabores Prontos' via Sistema de Recursos / `admin-templates`) e Widget Seletor na Dashboard"
status: "PLANNED"
date: "2026-12-03"
author: "architect"
target_repo: "conn2flow"
summary_short: "Templates de seeds temáticas (sabores de demonstração) no Sistema de Recursos/admin-templates com widget seletor na Dashboard."
summary_medium: "Permite empacotar sementes temáticas prontas (Loja/E-commerce, Criador de Sites com IA, Painel Principal Padrão) via Sistema de Recursos e admin-templates, carregando a apresentação principal por padrão no login e oferecendo um widget na Dashboard para alternar o cenário da demo."
---

# BL-053 — Modo Demo: Templates de Seeds ("Sabores Prontos" via Sistema de Recursos / `admin-templates`) e Widget Seletor na Dashboard

- **Tipo:** Feature / Product Growth / Core (`Sistema de Recursos`, `admin-templates`, `dashboard`)
- **Status:** `PLANNED` *(Segunda onda pós-`REQ-330..333` — `DEC-138`)*
- **Criado em:** 2026-12-03
- **Origem:** Engenheiro Chefe Humano

---

## Relato Literal de Origem

> "sim, diretamente login, com perfil de widgets prontos, com apresentações e um monte de coisa na dashboard inicial."
>
> "Achei sensacional essa ideia de fazer templates de seeds. A gente faria um recurso novo disso no nosso sistema de recursos, que cria templates disso. Apesar de que o nosso módulo admin-templates aceita qualquer tipo de template, então pode ser assim. Mas se não conjugar, a gente pode pegar algo do gênero e usar para fazer isso aí. E aí sim, o cara tem a opção no widget, na dashboard, um widget, cria um widget que ele tem lá as opções de escolher quando estiver na dashboard. E aí a gente deixa por padrão quando ele logar o principal nosso. Sim, concordo 100%."

---

## Escopo Planejado

1. **Templates de Seeds no Sistema de Recursos / `admin-templates`**:
   - Avaliar integração direta com `admin-templates` (novo `target` ex.: `demo-seeds`) ou tipo de recurso conjugado no Sistema de Recursos (`c2f-resources-system` §5) que defina pacotes de dados iniciais temáticos (*Sabores de Demonstração*).
   - Sabores iniciais previstos:
     - **Principal Padrão Conn2Flow** *(carregado automaticamente no primeiro auto-login, com Dashboard rica em widgets prontos e apresentações guiadas)*;
     - **Loja / E-commerce & Pagamentos** *(produtos, categorias, checkout demonstrativo)*;
     - **Criador de Sites & Portfólio / Institucional**.
2. **Widget Seletor de Sabor na Dashboard Inicial**:
   - Criar um widget nativo na Dashboard do Modo Demo onde o visitante vê os cenários disponíveis e pode trocar/recarregar o sabor da sua demonstração local com 1 clique (aplicando a nova `seed.sqlite` temática no `IndexedDB`/OPFS após confirmação).

---
id: "BL-153"
title: "Logo de projeto com o nome do logo padrão fica sem fundo claro no Escuro"
status: "PROMOTED"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Na tela de acesso, logo de projeto cujo endereço termina em images/logo-principal.png não ganha fundo claro no Escuro."
---

# BL-153 — Logo de projeto com o nome do logo padrão fica sem fundo claro no Escuro

P3 visual da revisão da REQ-428. Na tela de acesso, no Escuro, o logo do projeto ganha um fundo claro e o logo padrão fica de fora. Quem decide é o CSS (`gestor/assets/global/acesso-aparencia.css`), pelo final `images/logo-principal.png` do endereço. Um projeto com arquivo próprio nesse mesmo final é tomado pelo padrão e um logo escuro pode sumir.

## Próxima ação

O servidor marcar no HTML quando usa o logo padrão, e o CSS ler a marca em vez do endereço. A escolha do logo está em `gestor/bibliotecas/site-logo.php` (`gestor_site_logo_url`).

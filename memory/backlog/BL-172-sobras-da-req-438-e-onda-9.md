---
id: "BL-172"
title: "Sobras da REQ-438 e da união com a Onda 9"
status: "IMPLEMENTED"
promoted_to: "REQ-439 (BATCH-449)"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
summary_short: "Layout em inglês vazio, tema perdido em queda do banco, textos em espanhol que faltam e testes de tela instáveis."
---

# BL-172: sobras da REQ-438 e da união com a Onda 9

**Situação em 2026-12-25:** parte técnica feita na [REQ-439](../human-requests/req-439.md) / [BATCH-449](../implementation/BATCH-449.md), com revisão e homologação pendentes. `[x]` feito, `[ ]` em aberto.

- [x] **Página em branco em inglês:** `/en/pages-index-search/` usa o layout `pagina-simples-tailwindcss`, distribuído vazio em inglês em `forms` e `forms-search`. **Feito.**
- [x] **Tema perdido com aviso de sucesso:** se o `COMMIT` falhar depois da troca do `.env`, `autoridade_publicacao_gravar()` ainda devolve sucesso e o tema padrão volta ao anterior. Só na publicação pela API. Não afeta permissões. Visto por leitura. **Feito:** o `.env` anterior volta e a falha é informada.
- [ ] **Espanhol:** faltam 2.226 variáveis em 35 grupos (as maiores: `admin-environment` 481, `admin-atualizacoes` 225, globais 223) e a página `cadastro-convite`. O idioma segue desligado.
- [x] **E-mails de cadastro e de senha:** o escape do nome foi conferido na revisão, mas não tem teste automático. **Feito** em `Req439TextoDeDadoTest`.
- [ ] **Teste de tela instável:** `req398-leitor-pdf` teve uma diferença de 2 pixels, uma vez.
- [x] **Avisos no log ao trocar o nome no perfil:** `Undefined` em `perfil-usuario.php:568` e `:620` e em `interface.php:2389`, código de 2022. O dado grava certo. **Feito.**
- [ ] **`instalacao-sucesso`:** cada atualização do Core recria a página, e o dashboard a apaga na primeira visita de administrador.

---
id: "BL-172"
title: "Sobras da REQ-438 e da união com a Onda 9"
status: "DRAFT"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
summary_short: "Layout em inglês vazio, tema perdido em queda do banco, textos em espanhol que faltam e testes de tela instáveis."
---

# BL-172: sobras da REQ-438 e da união com a Onda 9

- **Página em branco em inglês:** `/en/pages-index-search/` usa o layout `pagina-simples-tailwindcss`, distribuído vazio em inglês em `forms` e `forms-search`.
- **Tema perdido com aviso de sucesso:** se o `COMMIT` falhar depois da troca do `.env`, `autoridade_publicacao_gravar()` ainda devolve sucesso e o tema padrão volta ao anterior. Só na publicação pela API. Não afeta permissões. Visto por leitura.
- **Espanhol:** faltam 2.226 variáveis em 35 grupos (as maiores: `admin-environment` 481, `admin-atualizacoes` 225, globais 223) e a página `cadastro-convite`. O idioma segue desligado.
- **E-mails de cadastro e de senha:** o escape do nome foi conferido na revisão, mas não tem teste automático.
- **Teste de tela instável:** `req398-leitor-pdf` teve uma diferença de 2 pixels, uma vez.
- **Avisos no log ao trocar o nome no perfil:** `Undefined` em `perfil-usuario.php:568` e `:620` e em `interface.php:2389`, código de 2022. O dado grava certo.
- **`instalacao-sucesso`:** cada atualização do Core recria a página, e o dashboard a apaga na primeira visita de administrador.

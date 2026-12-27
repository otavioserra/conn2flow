---
id: "BL-200"
title: "Acabamentos de movimento reduzido e teclado, e o que não foi provado"
status: "BACKLOG"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Rolagem suave, listas vazias, telas em iframe, Tab no menu do celular, conteúdo do autor, Dashboard 3D e provas pendentes."
---

# BL-200 — Acabamentos de movimento reduzido e teclado, e o que não foi provado

Registrado em 2026-12-27, sem implementação. Origem: [REQ-445](../../human-requests/req-445.md) / [BATCH-455](../../implementation/BATCH-455.md). Não é executável sem promoção humana.

## Acabamentos

1. **Rolagem suave de `formulario.js`.** `gestor/assets/interface/formulario.js` (perto da linha 809) pede rolagem suave por JavaScript ao levar ao campo com erro; a chamada explícita vence o CSS e ignora a preferência do usuário e a do sistema. Usar `c2fControles.movimento.reduzido()` e conferir as outras rolagens suaves por JavaScript.
2. **Desenho de lista vazia.** `gestor/assets/interface/vazio-svg.js` (perto da linha 21) consulta só `prefers-reduced-motion`. O CSS já para o traço com a preferência do usuário; falta usar a leitura única.
3. **Telas em iframe.** A regra ampla de movimento e o desligamento dos efeitos do jQuery valem na casca do painel. Na página aberta em iframe valem só os controles, a faixa de envio e a abertura da janela. Inventariar as telas embutidas e decidir se a regra se estende.
4. **Menu aberto no celular.** O menu recebe o foco e fecha com Esc, mas o Tab depois do último item sai para o conteúdo coberto. Tornar o conteúdo e a barra do topo inertes enquanto o menu cobre a tela, com teste de fechar por Esc, pelo fundo e no redimensionamento.
5. **Conteúdo do autor.** A redução também para o movimento de conteúdo marcado com `data-c2f-area-tema="nao"` no painel (hoje só os quadros de QR code). Se surgir conteúdo animado, excluí-lo exige citar o gancho fora de um tema ativo, o que `tests/Unit/JS/req389-area-tema.test.js` proíbe.
6. **Dashboard 3D.** A cena não foi avaliada com movimento reduzido, escala de texto e contraste elevado.
7. **Indicadores de andamento de módulos.** Com movimento reduzido, `animate-pulse` sozinho para, porque também é enfeite. O módulo que o usa como indicador de espera, ou que tem indicador próprio, deve acrescentar a classe `c2f-andamento` (vale para o elemento e o que houver dentro). Aplicar nos módulos externos ao Core.

## Não provado na REQ-445

- [ ] Gravações simultâneas de preferências em MariaDB (a prova foi em SQLite).
- [ ] Firefox, Safari e leitor de tela real (a prova foi em Chromium sem janela).
- [ ] Causa do [BL-170](BL-170-oscilacao-req429-acessibilidade.md), não investigada.

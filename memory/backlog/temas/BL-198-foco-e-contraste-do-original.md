---
id: "BL-198"
title: "Foco e contraste antigos da aparência Original (acesso e campos do painel)"
status: "BACKLOG"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Valores anteriores aos temas abaixo do mínimo na aparência Original. Corrigir muda o visual aprovado: exige decisão humana."
---

# BL-198 — Foco e contraste antigos da aparência Original (acesso e campos do painel)

Registrado em 2026-12-27, sem implementação. Origem: [REQ-445](../../human-requests/req-445.md) / [BATCH-455](../../implementation/BATCH-455.md). Não é executável sem promoção humana.

**Exige decisão humana:** o Original é a aparência padrão de toda instalação e quem não ativou nada passa a ver a mudança. Os temas diferentes do Original já resolvem estes pontos.

## 1. Foco pelo teclado nas telas de acesso

O anel de foco de botões, links e abas é translúcido (mínimo recomendado: 3:1).

| Elemento | Contraste do anel |
| --- | --- |
| Entrar, Verificar, chave de acesso, entrada social | 1,70 |
| Copiar códigos, Entrar de novo | 1,42 |
| Aba não marcada do alternador | 1,65 |
| Aba marcada do alternador | 1,10 (o foco não muda nada visível) |
| Campos de texto (borda em foco) | 4,02 (atende) |

Proposta: contorno opaco de 2 px, com afastamento de 2 px, nos botões, links e abas dessas telas.

## 2. Texto e borda nas telas de acesso

| Elemento | Contraste | Mínimo |
| --- | --- | --- |
| Texto branco dos botões principais | 4,02 | 4,5 |
| Botão das telas "Sessão expirada" e acesso recusado | 3,94 | 4,5 |
| Texto de exemplo dos campos e divisor "ou" | 2,63 | 4,5 |
| Borda dos campos | 1,49 | 3 |

Proposta: escurecer um passo o azul dos botões, o cinza do texto de exemplo e a borda dos campos.

## 3. Foco dos campos de formulário do painel

A borda de foco dá de 2,53:1 a 2,77:1 contra o fundo (referência da WCAG 2.2 para indicador de foco: 3:1). Com "contraste elevado" o contorno já é de 3 px na cor do texto forte.

Decisão: escurecer a borda para todos ou manter e orientar o uso do contraste elevado.

## Aceite

- [ ] Decisão humana registrada.
- [ ] Contorno de pelo menos 3:1 nos elementos do item 1; nada muda sem foco do teclado.
- [ ] Valores dos itens 2 e 3 acima do mínimo, em 390 px e 1280 px, com as telas do painel que usam as mesmas classes conferidas.
- [ ] Captura antes e depois aprovada por uma pessoa.

---
id: "BATCH-430"
req: "REQ-420"
title: "Contrato público de temas e contraste de foco"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-415-420-temas-onda-5"
base: "d84ff8ba1"
commit: "776c00256"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Papéis opcionais --c2fc-acao-sobre e --c2fc-lateral-foco e foco do campo no Claro acima de 3:1; tema sem os papéis fica como estava."
---

# BATCH-430: REQ-420

Raiz: worktree `conn2flow-req373`. Provas no Gestor real sobre SQLite temporário. Sem Lab, pipeline ou minificação.

## Mudança

- `controles.css`: `--c2fc-acao-sobre` (texto e ícone sobre a ação, reserva branca) e `--c2fc-lateral-foco` (contorno de foco no menu lateral), fora de `:root`; a regra do segundo fica em `@layer base`.
- `light.css`: `--c2fc-acao-foco` `#075985` -> `#0a3a58`; anel de `.5` para `.7`; o foco do menu lê o papel da lateral com reserva em `--c2fc-foco`.
- Guia `ui-themes.md` (pt-br e en): papéis opcionais. Testes e tema fictício atualizados.

## Decisão do coordenador

A reserva de `--c2fc-lateral-foco` é o anel do navegador (no Claro, `--c2fc-foco`). Usar `--c2fc-foco` como reserva geral mudaria o Clássico e os temas antigos, e no tema fictício daria só 1,59.

## Contraste

| | Antes | Depois |
| --- | --- | --- |
| Claro: borda do campo em foco x repouso | 2,04 | 3,22 |
| Claro: halo x superfície (calculado dos tokens) | 2,24 | 3,27 |
| Foco da lateral no tema fictício | 1,32 | 10,56 |

Correção de registro: o 1,32 era o anel do navegador, não `--c2fc-foco`, como diz o BATCH-410.

## Provas

- `req420-contrato-foco.spec.js`: 4 passam; inclui tema antigo de projeto sem os dois papéis, com os contornos iguais aos sem tema.
- `req373-temas-visual.test.js`: 56 passam e 2 pulados.
- Medições em `memory/raw/active/req420/`.

## Revisão independente

Revisor Opus 5.6: aprovada com ressalva; correções aplicadas neste lote.

| Achado | Correção |
| --- | --- |
| A regra de `--c2fc-lateral-foco` fora de camada vencia `focus-visible:outline-*` do layout do projeto | Passou para `@layer base`. `req420-contrato-foco.spec.js` ganhou o caso do contorno do projeto preservado |
| No Firefox a cor do papel não aparece onde o contorno é o automático | Dito no guia (pt-br e en) |

## Limites e não provado

- Testes só no Chromium. O WebKit do Playwright mostra links em azul translúcido e o Firefox usa o anel nativo: não vale dizer "idêntico em todos os navegadores". Safari real não testado.
- No Claro, o item do menu do Core (`data-menu-item`) tem regra própria em `light.css`, fora de camada: ela continua acima das utilitárias.
- No Escuro, `dark.css` também define o contorno fora de camada, acima de utilitária de projeto (já era assim). O caso novo do spec não cobre o Escuro.
- Homologação humana.

## Reversão

Reverter o commit e sincronizar. Tema de projeto que declarar os dois papéis passa a tê-los ignorados.

## Modelos

Executor Opus 5.6; guia Sonnet 5.6.

## Fechamento

Commits comuns, pipeline e bateria Linux no [BATCH-426](BATCH-426.md#fechamento).
- Pipeline: `light` publicado na versão 2; `#fff` de reserva de `controles.css` entrou na base da sentinela.
- Lab: foco no Claro e no menu lateral sem defeito.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

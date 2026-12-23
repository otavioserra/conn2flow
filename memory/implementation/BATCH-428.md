---
id: "BATCH-428"
req: "REQ-418"
title: "Cartão com imagem de fundo sem cor no Escuro"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-415-420-temas-onda-5"
base: "d84ff8ba1"
commit: "67e13f268"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "No Escuro, o cartão com imagem e sem cor volta a mostrar a imagem como no Original; título de cartão de cor clara fica legível."
---

# BATCH-428: REQ-418

Raiz: worktree `conn2flow-req373`. Provas no Gestor real sobre SQLite temporário. Sem Lab, pipeline ou minificação.

## Mudança

- `gestor/resources/themes/dark/dark.css`: cartão com imagem e sem cor recebe as cores claras (fundo branco sob a imagem e cabeçalho); objetos e widgets sem cor deixam de pintar o miolo branco por cima da imagem. Cartão de cor clara escolhida escreve o cabeçalho em tom escuro.
- `tests/E2E/req418-cartao-imagem.spec.js`: mede por pixel.

A marca do projeto na topbar já estava correta; este lote só a prova.

## Antes e depois (Escuro)

| Caso | Antes | Depois |
| --- | --- | --- |
| Miolo do cartão com imagem (220,40,40) e sem cor | 255,255,255 | 220,40,40, como no Original |
| Título sobre cartão de cor clara | 1,01 | 14,33 |
| Título sobre `#b172b1`, o pior caso de cor clara | 2,88 | 5,03 |

Original, Claro e Clássico: capturas de 1440 px idênticas byte a byte antes e depois.

## Provas

- `req418-cartao-imagem.spec.js`: 3 passam (lousa em 1440 px, 393 px e marca na topbar); depois da revisão, o arquivo completo passou 6 vezes seguidas.
- Capturas e saídas em `memory/raw/active/req418/`.

## Revisão independente

Revisor Opus 5.6: aprovada com ressalva; correções aplicadas neste lote.

| Achado | Correção |
| --- | --- |
| O bloco `::before` com véu branco era redundante | Retirado: os tokens claros já deixam o cartão branco sob a imagem. `cover`, 50% e `contain` conferem com o Original em 1440 e 393 px; na lousa de 1440 px o cartão de 50% ficou igual ao Original (antes, 1 a 2 níveis de diferença) e os demais não mudaram |
| `req418-cartao-imagem.spec.js` intermitente: marca | O Chromium só refaz o `:has` no quadro seguinte à troca por DOM. A marca agora vem do servidor, por `SITE_LOGO` e `SITE_LOGO_ICON` |
| O mesmo arquivo: 0 de 11 cartões | Não reproduzido em 4 execuções completas nem em 14 aberturas; causa não provada. O teste espera os cartões antes de clicar, recarrega se um pedido se perder, e a lousa é gravada no `beforeAll` (o caso de 393 px dependia do anterior). Sem pausa fixa |

## Limites e não provado

- O contraste sobre a própria imagem do usuário depende da imagem.
- Tema escuro de projeto precisa de regras próprias.
- No cartão com imagem e sem cor, o contorno de seleção fica em 3,17:1 e o tracejado de edição sem moldura em 2,48:1 (calculados); o segundo fica abaixo de 3:1.
- Testes só no Chromium. O WebKit do Playwright mostra links em azul translúcido e o Firefox usa o anel nativo: não vale dizer "idêntico em todos os navegadores". Safari real não testado.
- Alça de redimensionar não medida.
- Cartão com lousa gravada no Lab e homologação humana.

## Reversão

Reverter o commit e sincronizar.

## Modelos

Executor Sonnet 5.6.

## Fechamento

Commits comuns, pipeline e bateria Linux no [BATCH-426](BATCH-426.md#fechamento).
- Lab: cartão com imagem e sem cor conferido com a lousa montada no navegador, porque a conta de ensaio não tem permissão de widgets.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

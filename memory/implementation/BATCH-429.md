---
id: "BATCH-429"
req: "REQ-419"
title: "Janelas administrativas com iframe"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-415-420-temas-onda-5"
base: "d84ff8ba1"
commit: "e694139cc"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "A janela ?paginaIframe=sim segue o tema quando o layout original aderiu; molduras deixam de piscar branco na reabertura."
---

# BATCH-429: REQ-419

Raiz: worktree `conn2flow-req373`. Provas no Gestor real sobre SQLite temporário. Sem Lab, pipeline ou minificação.

## Mudança

- `gestor.php` e `aparencias.php`: o layout mínimo recebe `data-c2f-aparencias`, só na resposta, quando o layout original resolvido no servidor o declara; a biblioteca de controles entra antes do CSS autoral; fundo e texto do `<body>` pelos papéis do tema, com especificidade zero.
- `layout-iframe-tailwindcss` intocado. Uma consulta de layout a mais, só no caso elegível.
- O branco na reabertura vinha do `color-scheme: dark` herdado pelo iframe. `color-scheme:light` em quatro molduras: seletor compartilhado (componente 1.10), avatar (perfil 1.26), seletor de imagem do Dashboard e do editor HTML.

## Antes e depois (Escuro)

| | Antes | Depois |
| --- | --- | --- |
| Fundo da janela | rgb(248,250,252) | rgb(27,38,58) |

## Provas

- `Req419AparenciaIframeTest`: 5 testes, 43 asserções. O caso da ordem da cascata reprova, numa cópia fora da árvore, sem o `array_merge` e com os controles depois do CSS autoral.
- `Req419IframeAparenciaTest` (roteador real sobre SQLite): 4 testes, 73 asserções.
- `req419-janelas-iframe.spec.js`: 11 de 11.
- Evidências em `memory/raw/active/req419/`.

## Revisão independente

Aprovada, sem bloqueante.

| Achado | Correção |
| --- | --- |
| P3: ordem da cascata sem proteção | `testControlesEntramAntesDoCssAutoralDaPagina` |

## Limites e não provado

- Layout de projeto com nome fora do prefixo `layout-administrativo-tailwind` abre no layout de iframe do Fomantic, sem tema.
- Projeto sem adesão que abre `admin-arquivos` vê janela escura em painel claro.
- Canal distribuído provado só em teste unitário.
- Modal de imagem do próprio Dashboard no Lab e homologação humana.

## Reversão

Reverter o commit e sincronizar.

## Modelos

Executor Opus 5.6, com complemento Sonnet 5.6; revisor Opus 5.6.

## Fechamento

Commits comuns, pipeline e bateria Linux no [BATCH-426](BATCH-426.md#fechamento).
- Lab: janela de imagens sem defeito, em 1440 e 393 px. O modal de imagem do próprio Dashboard não foi aberto.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

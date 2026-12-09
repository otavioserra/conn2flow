---
id: "BL-067"
title: "Iframe distribuído: reentrada automática no global.js/distributed-frame.js quando a sessão do Core já expirou por inatividade"
status: "OPEN"
priority: "P2"
date: "2026-12-09"
author: "architect"
origin: "REQ-344 / BATCH-353 (fechamento parcial do BL-072 no Core 3.1.6)"
target_repo: "conn2flow"
---

# BL-067 — Iframe distribuído: reentrada automática após expiração total da sessão

## Contexto (BATCH-353, 2026-12-09)

A `REQ-344` (`gestor-v3.1.6`) corrigiu a causa raiz do `BL-072`:
- O cookie de sessão do canal distribuído agora tem validade deslizante (`Expires = agora + session-lifetime`) enquanto o iframe está em uso.
- Quando o contexto ainda existe na sessão mas venceu, `GET /_distributed/run/<id>/_gestor-csrf-token/` responde `401` JSON (`DISTRIBUTED_CONTEXT_EXPIRED`) com `X-Gestor-Auth-Redirect` apontando para `https://<cliente>/_distributed/frame/<rota>/`.

## Limite remanescente

Quando a aba fica parada além de toda a janela de inatividade (`SESSION_LIFETIME`, ex.: > 3 h no beta), o contexto já foi removido da sessão do Core. Nesse caso:
- O Core não conhece mais a instalação de origem e responde `401` JSON `{"code":"DISTRIBUTED_CONTEXT_EXPIRED","authenticated":false}` **sem** `X-Gestor-Auth-Redirect`.
- O `global.js` dentro do iframe cai no fallback padrão `<raiz>signin/` e exibe tela vazia em vez de acionar a reentrada pelo site cliente.

## Proposta de solução (Categoria C — asset JS + version bump)

1. No `global.js` / `distributed-frame.js`, ao receber `401` com `code === 'DISTRIBUTED_CONTEXT_EXPIRED'` sem `X-Gestor-Auth-Redirect`, ler o atributo `data-distributed-parent` (ou sinalizar via `postMessage` à janela pai) para disparar a reentrada limpa em `/_distributed/frame/<rota>/` no domínio do cliente.
2. Evitar loop infinito de redirecionamento (limite de tentativas por janela de tempo via `sessionStorage`).
3. Incrementar versão do asset JS correspondente e cobrir com teste Vitest.

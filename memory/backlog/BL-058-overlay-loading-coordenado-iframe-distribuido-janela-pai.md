# BL-058 — Overlay de Loading (Envio/Carregamento) Coordenado com a Janela Pai no Iframe Distribuído

- **Status:** `backlog` *(melhoria UX prevista para v3.2)*
- **Repositório:** `conn2flow` (Core — `distributed-frame.js`, `controles.js` / `interface.js`)
- **Origem:** Homologação humana em `https://dev.snapphoton.com/distribuido/subscriptions-config/` (2026-12-08).

## Contexto
Ao clicar em **Salvar / Enviar** em módulos distribuídos dentro do iframe (ex.: `subscriptions-config`), o overlay de loading/dimmer aparece restrito apenas à área interna do iframe (não cobrindo a sidebar/topbar da janela pai do cliente), situação análoga ao backdrop de modais resolvido na `REQ-338`/`REQ-339`.

## Ideia de Solução (v3.2)
- Estender a ponte `postMessage` de `distributed-frame.js` (`c2f:distributed:loading-start` / `c2f:distributed:loading-end`) para que a janela pai do cliente exiba/oculte o overlay de carregamento cobrindo a tela inteira de forma coordenada com o submit/AJAX interno do iframe (com validação estrita de `origin`/`source` e fallback de limpeza em `pagehide`/timeout).

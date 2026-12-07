---
id: "BATCH-347"
title: "Links do iframe distribuído no domínio do pai, backdrop coordenado e iframe sem title"
status: "implemented-pending-review"
date: "2026-12-07"
author: "executor"
target_repo: "conn2flow"
summary_short: "Nova aba e botão do meio abrem a tela certa no domínio do cliente, sem 401; modais do iframe escurecem a tela inteira."
summary_medium: "REQ-338 P2. Links do módulo no iframe mostram o endereço do cliente, clique esquerdo segue no iframe, overlay no pai para <dialog> e .c2fc-overlay e aria-label no iframe. Lab validado no Chromium."
---

# BATCH-347 — REQ-338

[Requisição](../human-requests/req-338.md) · Topologia `dupla` · Autonomia `autonomo_monitorado` · Categoria C (JS + HTML de componente).

- Raiz: `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Sem worktree (nenhum outro agente no repositório).
- Branch: `feat/req-338-ux-iframe-distribuido-links-backdrop-title`, criada a partir de `d719d6e8`, a ponta da REQ-337. A REQ-337 ainda não está na `main` (`implemented-pending-review`). Por isso a base é a branch dela, e a `main` não foi alterada.
- Commit do código: `157c8a90`. Não houve push.

## Execução

- [x] Pilar 1. Links internos no domínio do pai. Clique esquerdo segue no iframe. Botão do meio, Ctrl/Cmd+Click e nova guia abrem sem 401.
- [x] Pilar 2. Overlay no pai para `<dialog>` modal e para o overlay `.c2fc-overlay` da UI 3.0.
- [x] Pilar 3. `aria-label` no `<iframe>` da moldura (pt-br/en) e no iframe do seletor de arquivos.
- [x] Version bump: `.min.js`, componente `modulo-distribuido-app` 1.13 ➔ 1.15 e allowlist do bundle demo.
- [x] Vitest e PHPUnit novos.
- [x] Publicação no Lab (Central `conn2flow.local` e cliente `distribuido-conn2flow.local`) e Chromium real.

## Implementação

**Pilar 1.** A rota `[lang/]distribuido/<módulo>/<sub-rota>?<query>` já gerava o `src` do iframe com sub-rota e query (`modulo_distribuido_rota_distribuida()` + `modulo_distribuido_frame_url()`). O lote acrescenta a cobertura de testes, sem mudar a rota.

- `modulo_distribuido_moldura_atributos()` coloca no script da moldura `data-distributed-shell="<url-raiz>distribuido/"` (com o idioma, quando há) e `data-distributed-slug`.
- O iframe envia `c2f:distributed:ready`. O pai responde com `c2f:distributed:shell` `{base, slug}` e repete no `load` do iframe. Os dois lados validam origem e janela emissora. O iframe só aceita uma base da origem do pai, terminada em `/`, sem query nem hash, e com o slug do próprio contexto. Login, portal e outros módulos não são reescritos.
- A reescrita guarda o destino em `data-c2f-iframe-href` e troca o `href` pela URL do pai. Os parâmetros `_gestor*`/`ajax*` são descartados, como faz `modulo_distribuido_consulta_canonica()`.
- Ficam de fora: `opcao|acao|action` = `excluir|status|clonar|delete|remover|logout|sair`, segmentos de caminho com esses nomes, qualquer chave com `csrf|token|nonce`, `download`, `target` diferente de `_self`, `#`, `javascript:`, outra origem e outro módulo.
- Links inseridos depois (listagem/AJAX) são reescritos por um `MutationObserver` (`childList`). Um link cujo `href` foi trocado por script é reavaliado no `pointerover`/`focusin`.
- **Divergência consciente da REQ.** No clique esquerdo simples, em vez de `preventDefault()` + `location.assign()`, o `href` interno volta ao link na captura do `click` e é reposto num `setTimeout(0)`. O navegador navega dentro do iframe do mesmo jeito. Handlers dos módulos que leem `this.href` ou cancelam o clique (confirmações) continuam vendo a URL do Central. O observer não vigia `href`, porque reescreveria o link antes da ação padrão.

**Pilar 2.**

- No iframe, um `MutationObserver` vigia `open`, `class` (só em `.c2fc-overlay`) e `childList`. A REQ previa apenas `<dialog>`. No Chromium, o "Excluir" da listagem UI 3.0 abre `div.c2fc-overlay > [role=dialog][aria-modal=true]`, e a ponte de modais alterna `.c2fc-oculto`. Os dois padrões contam como modal.
- Nas transições 0 ⇄ 1+, o iframe envia `c2f:distributed:backdrop` `{active, color}`. A cor é a computada do `::backdrop` ou do overlay.
- O pai valida origem e janela e aceita só funções de cor CSS (`CSS.supports`). Ele desenha `div.c2f-distributed-backdrop` fixo (`z-index` 2147483000) com `clip-path: polygon(evenodd …)`, que deixa um furo exato sobre o iframe. Dentro do iframe, o próprio backdrop escurece. O overlay engole cliques e acompanha `resize`/`scroll`. Ele some com `active:false`, no `pagehide` do iframe e no `load` do iframe.

**Pilar 3.**

- `title` virou `aria-label` no componente (pt-br/en). O seletor usa `setAttribute('aria-label')`.
- Itens do menu: o template `menu-principal-sistema-tailwind` não emite `title`, então não houve o que remover. O tooltip relatado ("Assinaturas e Planos") era o `title` do `<iframe>`.
- Os `title` do cabeçalho da sidebar ficaram fora do escopo e não foram alterados: `Acessar site`, `Dashboard 3D` e `Fechar menu` (só ícone) e `Arraste para redimensionar` (alça).

## Versionamento

- `distributed-frame.min.js` e `minify-manifest.json` saem do `c2f assets:minify`.
- O hash do dono `global` em `asset-versions.json` é regenerado pela esteira em cada destino e não foi commitado (precedente da REQ-335).
- Componente: subi para 1.14. O `resources:sync` incrementou de novo ao ver o checksum novo, para **1.15**, coerente em `components.json` e `ComponentesData.json`. Mantive o valor da esteira.
- `cli/demo-wasm.allowlist`: 5 hashes LF renovados (os dois JS, o manifesto, `modulo-distribuido-protocolo.php` e `ComponentesData.json`).

## Validação

| Verificação | Resultado |
| --- | --- |
| Vitest `distributed-frame-req338` | 10/10 |
| Vitest completo | 787/787 (74 arquivos) |
| PHPUnit `ModuloDistribuidoNavegacaoReq338Test` | 3/3 |
| PHPUnit `--filter ModuloDistribuido` | 150/150 |
| PHPUnit `DemoWasmBundleTest` | 9/9, após renovar o allowlist |
| PHPUnit completo, Windows | 2.319 testes. 24 falhas + 1 erro (ver abaixo) |

As 24 falhas + 1 erro do PHPUnit completo estão em classes que já falhavam antes, nenhuma ligada aos arquivos do lote:

- já registradas no BATCH-346: `Dashboard*` (20), `CssRegeneracao`, `Manutencao`, `TailwindRecursos` (CRLF);
- OpenSSL do Windows: `CoreHelpers` (RSA) e `DemoSqliteSeed`.

A suíte LF no `ssh lab` não foi rodada nesta rodada.

**Publicação.**

- `./c2f manager:update-all --target=conn2flow-site-local` e `--target=conn2flow-site-distribuido-lab`, completos (6/6, saída 0).
- Segunda rodada só de JS (suporte ao `.c2fc-overlay`) com `--skip-css` nos dois destinos, saída 0.
- O `ERROR DocumentRoot não informado` da etapa 2 é a publicação local de `dist/` sem `PUBLIC_PATH`. A etapa 6/6 remota publicou. O mesmo ocorre no Central.
- Os derivados que a esteira reescreveu no checkout CRLF foram restaurados antes do commit: `*Data.json` alheios, `*.json` de módulos, `precompiled.css`, `.tailwind-build-manifest.json` e `asset-versions.json`.
- Destinos: só Lab, todos `local=true`. **Nenhuma escrita em `conn2flow.com`, `snapphoton.com`, `beta.conn2flow.com` ou `dev.snapphoton.com`.** `snapphoton-local` não foi atualizado.

**Chromium real.** Roteiro [req338-lab.cjs](../validation/req338-lab.cjs), resultado em [req338-lab.json](../validation/req338-lab.json). Admin no cliente distribuído, módulo `products`, com o cookie só do cliente.

- O `<iframe>` tem `aria-label="Produtos"` e nenhum `title`.
- Na listagem, `Adicionar` aponta para `https://distribuido-conn2flow.local/distribuido/products/add/` e `Editar` para `…/distribuido/products/edit/?id=…`. Os dois links `opcao=status&_csrf_token=…` ficaram com a URL do Central.
- Ctrl+Click e botão do meio abriram a nova aba em `…/distribuido/products/edit/?id=req335-picker-…` com HTTP 200. O iframe abriu em `/_distributed/run/<ctx>/products/edit/?id=…`. Nenhuma resposta 401 na sessão.
- O clique esquerdo navegou só o iframe. O marcador JS da moldura do pai sobreviveu e a URL do pai não mudou.
- "Excluir" real: o overlay do pai `rgba(15, 23, 42, 0.6)` é igual ao `.c2fc-overlay` interno. `elementFromPoint` sobre a sidebar devolve o overlay e no centro devolve o iframe. Escape cancelou e o overlay saiu. As 2 linhas continuam lá, nada foi excluído.
- Um `<dialog>` aberto seguido de `location.reload()` do iframe também remove o overlay.
- Nenhum `pageerror`.
- Capturas em `temp/req338/` (fora do git): `1-hover.png`, `2-nova-aba-ctrl.png`, `2-nova-aba-middle.png`, `3-backdrop.png`.

[Critérios de aceite](../validation/VALIDATION-CHECKLIST.md#batch-347--req-338)

## Pendências

- Revisão do Arquiteto Master e homologação humana.
- Integração na `main` depois da REQ-337, da qual esta branch depende.
- Opcional: publicar em `snapphoton-local` e, com ok do operador, em `beta.conn2flow.com` + `dev.snapphoton.com`.
- Homologação humana do backdrop em telas com rolagem longa. O overlay acompanha o `scroll` do pai. O `<dialog>` continua centralizado na viewport do iframe; a centralização na área visível do pai, opcional na BL-057, não foi feita.

## Relatório para o AI Workspace (REQ-081)

1. **Contexto.** `conn2flow` Core, REQ-338 / BATCH-347. Implementação de UX do iframe distribuído.
2. **Dificuldades.**
   - O modal "Excluir" da UI 3.0 não é `<dialog>`. Só o Chromium real mostrou isso: o happy-dom e o texto da REQ apontavam para `dialog[open]`.
   - O happy-dom não implementa `:modal`: `matches` devolve `false` sem lançar exceção. O teste precisou emular a pseudo-classe.
   - A esteira no checkout CRLF regenerou cerca de 40 derivados alheios.
   - O `resources:sync` incrementa a versão do componente sozinho e somou mais um ao bump manual.
   - O allowlist do bundle demo usa hashes LF (o build normaliza CRLF).
3. **Lacunas nas skills.**
   - `c2f-json-resources-sync` e `03-resources-tailwind` mandam incrementar a versão à mão, mas o sync já faz isso ao detectar checksum novo.
   - Nenhuma skill cita o `cli/demo-wasm.allowlist` ao alterar assets ou bibliotecas do Core.
   - `c2f-interface-v2-architecture` não registra que os diálogos dos controles são `div.c2fc-overlay`, não `<dialog>`.
4. **O que funcionou.**
   - Rodar `DemoWasmBundleTest` em laço, atualizando a linha apontada com `tr -d '\r' | sha256sum`.
   - `git checkout --` dos derivados que a própria esteira gerou, conferidos antes como carimbo de data, hash ou EOL.
   - Roteiro Playwright com `c2f auth:cookie`, cancelando o modal com Escape para não excluir nada.
5. **Sugestões.**
   - Em `c2f-json-resources-sync`, trocar "incremente a versão" por "o sync incrementa; não some manualmente" para componentes compilados.
   - Acrescentar em `project-validation` o passo "alterou asset/biblioteca do Core ➔ rodar `DemoWasmBundleTest` e renovar `cli/demo-wasm.allowlist` com hash LF".
   - Documentar `.c2fc-overlay` como o padrão de modal dos controles em `c2f-interface-v2-architecture`.

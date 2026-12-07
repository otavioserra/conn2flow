# BL-057 — Refino de UX e Navegação do Iframe dos Módulos Distribuídos (Links no Domínio do Pai + Botão do Meio, Backdrop UI 3.0 no Pai e Remoção de `title` Nativo Flutuante)

- **Status:** `PROMOTED` *(promovido para [req-338.md](../human-requests/req-338.md) / `BATCH-347` em 2026-12-07)*
- **Repositório:** `conn2flow` (Core — `distributed-frame.js`, moldura `/_distributed/frame/`, `modulo-distribuido-protocolo.php`, UI 3.0 `controles.js`/`controles.css`)
- **Origem:** Uso real em `dev.snapphoton.com` ↔ `beta.conn2flow.com` pelo Engenheiro Chefe Humano em 2026-12-07.

---

## 1. Links Internos do Iframe no Domínio do Pai + Suporte ao Botão do Meio / Nova Aba

### Problema Observado
- Ao passar o mouse sobre links internos do iframe distribuído (ex.: `Adicionar`, `Editar`, paginação), a barra de status do navegador expõe a URL interna do Central (`https://beta.conn2flow.com/_distributed/run/<hash>/subscriptions-plans/adicionar/`).
- Ao clicar com o **botão do meio do mouse** (ou `Ctrl+Click` / botão direito ➔ *"Abrir link em uma nova guia"*), o navegador abre diretamente a URL do Central em nova aba fora do contexto do iframe (sem cookie particionado CHIPS / sem contexto válido) e exibe **HTTP 401 — "Essa página não está funcionando"**.

### Solução Proposta
1. **Rota de sub-caminhos no site pai (cliente):**
   - Garantir que o cliente aceite sub-rotas completas em `/distribuido/<modulo>/<subrota>?<query>` (ex.: `https://dev.snapphoton.com/distribuido/subscriptions-plans/adicionar/` ou `.../editar/?id=snapphoton-academico`), renderizando a moldura normal do painel e gerando o ticket de iframe já apontando para aquela sub-rota + query string.
2. **Reescrita inteligente de `href` em `distributed-frame.js` (no iframe):**
   - Para links de navegação interna do módulo (`GET` de telas como `/adicionar/`, `/editar/?id=...`, listagem, paginação — **excluindo** ações destrutivas/CSRF como `?opcao=excluir` ou `status`):
     - Guardar o destino interno do iframe em `data-c2f-iframe-href` (ou montar a partir da sub-rota);
     - Reescrever o atributo `href` visível para a URL canônica do **site pai** (`https://<cliente>/distribuido/<modulo>/<subrota>?<query>`).
   - **Clique esquerdo simples (sem modificadores):** interceptar (`preventDefault()`) e navegar dentro do próprio iframe (`location.assign(iframeHref)`), mantendo a navegação instantânea sem recarregar a moldura do pai (e opcionalmente sincronizando a barra de endereços do pai via `postMessage` + `history.replaceState`).
   - **Clique do meio (`auxclick`), `Ctrl/Cmd+Click` ou menu de contexto *"Abrir em nova guia"*:** deixar o navegador seguir nativamente o `href` do site pai — que abre uma aba 100% autenticada e funcional no domínio do cliente (fim definitivo do HTTP 401 e fim da exposição da URL do Central no hover!).

---

## 2. Backdrop / Escurecimento de Modais UI 3.0 (`<dialog>`) Atravessando o Iframe para o Pai

### Problema Observado
- Quando um modal de confirmação ou diálogo UI 3.0 (`<dialog>`) abre dentro do iframe distribuído, o `::backdrop` escurece apenas a área interna do iframe, deixando o menu lateral (sidebar) e a barra superior (topbar) do site pai claros e clicáveis — quebrando a imersão visual.

### Solução Proposta
1. **Sinalização via `postMessage` (`distributed-frame.js` ➔ moldura do pai):**
   - Observar abertura/fechamento de `<dialog open>` (ou disparar diretamente pelos hooks de abertura/fechamento de modal em `controles.js`) dentro do iframe distribuído.
   - Ao abrir: enviar `{ tipo: 'c2f-modal-backdrop', ativo: true }` (validando `targetOrigin`).
   - Ao fechar: enviar `{ tipo: 'c2f-modal-backdrop', ativo: false }`.
2. **Overlay coordenado no site pai:**
   - Ao receber `ativo: true`, o pai exibe uma camada de escurecimento (mesma cor/opacidade/transição do `::backdrop` da UI 3.0) cobrindo a sidebar e a topbar (bloqueando cliques no menu externo enquanto o modal estiver aberto; clicar no overlay externo pode opcionalmente enviar `{ tipo: 'c2f-modal-close' }` para fechar o modal se ele for dispensável).
   - *(Opcional/bônus)*: enviar a posição de scroll e altura da viewport do pai para centralizar o `<dialog>` na área realmente visível da tela quando a página dentro do iframe for longa.

---

## 3. Remoção do Tooltip Nativo (`title="..."`) Preso/Flutuante no Meio da Tela

### Problema Observado
- Ao clicar em itens do menu (ex.: *"Assinaturas e Planos"*) e mover o mouse sobre a área do iframe, o tooltip nativo do navegador (`title="..."`) aparece solto no meio da tela de forma visualmente poluída e intermitente.

### Solução Proposta
1. **Na tag `<iframe>` da moldura distribuída:**
   - Substituir `title="..."` por `aria-label="..."` (mantém 100% de acessibilidade para leitores de tela sem disparar o tooltip nativo do browser em cima do conteúdo inteiro do iframe).
2. **Nos itens de menu e botões com texto visível ou `data-c2f-dica` (UI 3.0):**
   - Auditar e remover atributos `title` redundantes que conflitam com o tooltip UI 3.0 (`data-c2f-dica`) ou duplicam rótulos já visíveis na tela, mantendo `aria-label` nos botões que contêm apenas ícone.

---

## Critérios de Aceite (quando promovido a REQ)
- Hover em links de navegação do iframe exibe a URL do domínio do cliente; clique do meio / `Ctrl+Click` abre a tela em nova aba autenticada sem HTTP 401; clique esquerdo continua rápido dentro do iframe.
- Modais UI 3.0 abertos dentro do iframe escurecem de forma uniforme toda a janela (incluindo sidebar e topbar do site pai) e restauram ao fechar.
- Nenhum tooltip nativo `title` do navegador aparece flutuando sobre a área do iframe ao navegar pelo menu ou conteúdo.

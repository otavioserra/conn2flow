---
id: "ONDA-TEMAS-05"
title: "Onda 5 — Fechamento cirúrgico de temas, iframes, Editbar e contrato público"
status: "implemented-pending-homologation"
date: "2026-12-23"
target_repo: "conn2flow"
author: "architect"
summary_short: "Fechamento cirúrgico de temas (iframes SSR, Editbar escopada, contrato público e fixes visuais reais) com pipeline único."
---

# ONDA-TEMAS-05 — Onda 5 — Fechamento cirúrgico de temas, iframes, Editbar e contrato público

Projeto `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Implementação na worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373`. Topologia `dupla`, autonomia `autonomo_monitorado` após acionamento humano único. Um retorno consolidado ao final (salvo bloqueio real incontornável).

## Contexto da Onda 4 e diretriz de enxugamento

A Onda 4 foi integrada em `a34dc1d3b` (com `b43871bef` corrigindo iframes transparentes no Escuro) e aguarda homologação humana. Restaram apenas **pendências visuais e contratuais pontuais**:
1. Janelas administrativas abertas em modal com `?paginaIframe=sim` (*Escolha uma imagem*) permanecem claras no Escuro;
2. Menus internos da Editbar (`dashboard-site-toolbar`) e seus 4 painéis flutuantes permanecem claros no Escuro;
3. Cartão de widget no Dashboard com imagem de fundo e sem cor encobre a imagem com miolo branco no Escuro;
4. Contraste de foco no tema Claro (`2,04:1` → meta `>= 3:1`), foco da lateral em tema externo (`1,32:1`) e promoção de `--c2fc-acao-sobre` a token público;
5. Falha pré-existente de CI em Linux no `tests/E2E/demo-wasm.spec.js:225` (independente de temas, mas relevante antes de release).

**Corte explícito de gordura (proibido "ferver o oceano"):**
- **Proibida refatoração cosmética em massa de HTML, CSS, JS e PHP:** O remapeamento `[data-c2f-area-tema]` em `controles.css` já resolve as ~2.890 classes Tailwind administrativas nos 4 temas, e `Req388SentinelaCorTest` já bloqueia novas cores literais. Editar centenas de arquivos legados sem defeito visual real geraria bumps desnecessários em `*Data.json`, choques `DEC-136` e conflitos diretos com `REQ-372` e `Sistema (REQ-374 a 414)`. Limpeza legada sem defeito visual segue apenas como regra passiva (*boy-scout*) em futuras REQs funcionais.
- **Proibido desmontar `dashboard.toolbar.js` em componentes SQL:** A Editbar roda em páginas públicas de projetos clientes sem `controles.css`. Usar variáveis CSS leves escopadas (`--c2f-tb-*`), preservando o isolamento e a compatibilidade de merge com a `REQ-372`.
- **Proibido teatro de testes:** Sem produto cartesiano de rotas, sem servidor artificial de "iframe externo cross-origin simulado", sem repetir suítes de prévias autorais já provadas na `REQ-400` e sem *mutation testing* manual exaustivo por micro-lote.

## Fila e orquestração de modelos

Coordenador (`c2f-persona-execution-architect`): **Opus 5.6**.
Teto de **até 4 subagentes diretos simultâneos** no total (incluindo `c2f-persona-executor` e revisão independente `c2f-persona-reviewer`), **sem redelegação** e com **um único dono por arquivo**:
- **Opus 5.6** para tarefas **médias e difíceis**: diagnóstico/correção do Service Worker no Linux (`REQ-415`), elegibilidade SSR de `paginaIframe` e proteção de layouts compartilhados (`REQ-419`), variáveis escopadas da Editbar (`REQ-416`), validador/contrato público e calibração de contraste de foco (`REQ-420`) e revisão técnica independente.
- **Sonnet 5.6** para tarefas **mais simples**: auditoria e ajuste pontual de defeito visual real em JS/PHP (`REQ-417`) e HTML/CSS (`REQ-418`), atualização bilíngue de `ui-themes.md`, recibos `BATCH-425..430`, checklist e verificações mecânicas.

Conferir disponibilidade real dos modelos no cliente antes de despachar, informar eventual divergência sem substituição silenciosa e registrar os modelos efetivos nos recibos. Só o coordenador integra, roda pipeline e opera Git. Cada despacho inclui projeto, raízes absolutas, branch, REQ, BATCH, topologia, autonomia, arquivos exclusivos, critérios de aceite e evidências.

### Frente técnica independente (antes de release, commit separado da fila visual)
- [x] [REQ-415](req-415.md) / `BATCH-425` — Demo WASM — atualização do Service Worker no Linux *(Opus 5.6; se ficar bloqueada ou exigir mudança arquitetural fora do escopo mínimo, registrar diagnóstico/risco e prosseguir normalmente com a fila visual)*.

### Fila visual de temas (execução fluida sem aguardar nova autorização entre itens)
- [x] [REQ-419](req-419.md) / `BATCH-429` — Janelas administrativas com iframe (`?paginaIframe=sim`) *(Opus 5.6)*
- [x] [REQ-420](req-420.md) / `BATCH-430` — Contrato público de temas e contraste de foco *(Opus 5.6 + Sonnet 5.6 na doc)*
- [x] [REQ-418](req-418.md) / `BATCH-428` — Acabamentos visuais pontuais em HTML/CSS (cartão com imagem sem cor e marca) *(Sonnet 5.6)*
- [x] [REQ-417](req-417.md) / `BATCH-427` — Estilos dinâmicos pontuais em JS/PHP com quebra real no Escuro/Claro *(Sonnet 5.6)*
- [x] [REQ-416](req-416.md) / `BATCH-426` — Editbar — menus e painéis flutuantes no Escuro via variáveis escopadas *(Opus 5.6)*

*(Nota: o coordenador pode paralelizar subagentes desde que os arquivos tocados sejam estritamente disjuntos — atenção especial a `controles.css`, `dark.css`, `dashboard.toolbar.js` e `ui-themes.md`, que exigem dono único por etapa).*

## Teto enxuto de validação e pipeline único

1. **Durante os lotes (`REQ-416` a `REQ-420`):** Rodar apenas checks locais rápidos (PHPUnit, Vitest, `Req388SentinelaCorTest` e testes dirigidos do ponto alterado). **Não** rodar `./c2f manager:update-all` a cada micro-lote.
2. **Consolidação única no Lab (`v3.1-conn2flow.local`):** Após concluir e revisar os lotes visuais, regenerar derivados uma única vez, renovar cirurgicamente `cli/demo-wasm.allowlist` (hashes LF apenas dos arquivos tocados) e executar **1 único pipeline completo** `./c2f manager:update-all --target=conn2flow-v31-local` em foreground, sequencial e com logs (repetindo apenas se a conferência visual final exigir correção).
3. **Amostra visual focada:** Conferir em `pt-br` (`1440px` e `393px`), carregando já no tema Escuro e comparando o necessário em Claro/Original/flag desligada: (a) modal *Escolha uma imagem* (`admin-arquivos/?paginaIframe=sim` e `adicionar/`), (b) Editbar com menus e painéis abertos, (c) Dashboard com cartão de imagem sem cor, e (d) foco do teclado no Claro e na lateral de tema externo fictício. No fechamento, rodar uma bateria limpa (PHPUnit, Vitest, Playwright afetados e sentinela).

## Operação e governança Git

- Ler `memory/human-requests/CURRENT.md`, checar `git status`, `git branch --show-current`, worktrees e locks antes de agir.
- Trabalhar na worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373` em branch `feat/req-415-420-temas-onda-5` criada a partir de `origin/main` atualizada. Não resetar a `main` local da raiz principal (onde `REQ-372` está aberta) e não tocar nas REQs `390`, `401` ou `374` a `414`.
- Antes de editar `dashboard.toolbar.js` na `REQ-416`, inspecionar o diff pontual da `REQ-372` nesse arquivo (sem absorver a branch alheia) para evitar colisão desnecessária.
- Apenas Lab `v3.1-conn2flow.local` autorizado; sem cópia manual, sem conta 1, sem apagar dados compartilhados, sem rede externa nos ensaios e mantendo `ADMIN_APPEARANCE_ENABLED=false` por padrão.
- Git cirúrgico listando caminhos explícitos (proibido `git add -A` ou `git add .`). Push e integração na `main` autorizados apenas para as entregas revisadas e verdes desta onda, sem `--force`, sem tag/release e sem deploy remoto. Somente o humano homologa.

## Prompt de acionamento

```text
Assuma a persona c2f-persona-execution-architect (Engenheiro-Arquiteto de Execução) no projeto conn2flow.
Raiz de governança: C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow
Worktree de implementação: C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373

Orquestração e modelos obrigatórios:
- Coordenação principal em Opus 5.6.
- Até 4 subagentes diretos simultâneos no máximo (incluindo executores c2f-persona-executor e revisor independente c2f-persona-reviewer), sem redelegação e com dono único por arquivo.
- Use Opus 5.6 para problemas médios e difíceis (REQ-415 Service Worker no Linux, REQ-419 SSR de paginaIframe e proteção de layout compartilhado, REQ-416 Editbar com variáveis escopadas, REQ-420 contrato público/validador CSS e foco, além da revisão técnica independente).
- Use Sonnet 5.6 para problemas mais simples (REQ-417 e REQ-418 focadas apenas em defeitos visuais reais sem refatoração cosmética em massa, documentação bilíngue ui-themes.md, recibos BATCH-425..430, checklist e conferências mecânicas).

Leia antes de iniciar:
1. memory/human-requests/CURRENT.md
2. memory/human-requests/temas/onda-5/guia.md
3. memory/human-requests/temas/onda-5/req-415.md a req-420.md

Escopo: REQ-415 a REQ-420 (BATCH-425 a BATCH-430) na branch feat/req-415-420-temas-onda-5 a partir de origin/main atualizada, topologia dupla, modo autonomo_monitorado.
Siga estritamente os cortes de escopo do guia: zero refatoração cosmética em massa das ~2.890 classes HTML legadas, zero desmontagem de dashboard.toolbar.js em componentes SQL, zero teatro de testes (sem servidor fake de iframe externo nem produto cartesiano) e 1 único pipeline consolidado no Lab v3.1-conn2flow.local ao final da fila visual (mantendo a REQ-415 em commit independente).
Renderize a Live Todo List, execute a onda completa com revisão independente e me entregue um único retorno executivo consolidado ao final.
```

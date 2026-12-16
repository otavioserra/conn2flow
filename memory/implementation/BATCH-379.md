---
id: "BATCH-379"
req: "REQ-369"
status: "implemented-pending-homologation"
date: "2026-12-16"
branch: "feat/req-369-ui3-mobile-favicon-switches-e-loading-iframe"
base: "feat/req-366-ui3-tooltip-flutuante-e-editor-html (d63ffdea)"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-379 — UI 3.0 Mobile Polish, Logo Ícone & Favicon, dicas em todos os switches e loading do iframe distribuído (BL-093)

- **REQ:** [req-369.md](../human-requests/req-369.md). Backlog promovido: [BL-093](../backlog/BL-093-iframe-distribuido-loading-navegacao-area-conteudo.md).
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, árvore principal (sem worktree: nenhuma concorrência comprovada).
- **Concorrência verificada no início (2026-12-16):** REQ-367 (BATCH-377) e REQ-368 (BATCH-378) sem branch, sem recibo e sem artefatos em `memory/raw/active/`, ou seja, não iniciadas. Nada da REQ-367 a publicar nos Labs.
- **Repasse (nativo, Agent tool):** A (Opus, Frente 2: `site-logo.php`, `admin-environment/**`, trechos de logo/favicon do `gestor.php`), B (Opus, Frente 1: `admin-topbar.js`, `controles.css`, layouts administrativos, Editbar), C (Sonnet, Frente 3: switches dos demais módulos, `controles.php/.js`, `Req369SwitchesDicasTest`), D (Opus, Frente 4: `distributed-frame.js` e bloco próprio em `controles.css` depois de B).
- **Contrato entre A e B:** marcador `@[[pagina#logo-icone-url]]@` trocado em `gestor.php` (fallback `images/LogomarcaIcone.png`).

## Preflight (FEAT-028)

- `mdd req preflight REQ-369`: found 11, planned-creation 2, ambiguous 3 (`variables.json` genérico), dynamic 3 (curingas de módulos), 0 erros, saída 0.
- `mdd req preflight BL-093`: found 1, 0 erros.

- **Concorrência durante o lote:** a REQ-368 rodou em paralelo e fechou como `diagnosed-pending-architect` (somente leitura, sem deploy, árvore não tocada). Publiquei nos Labs só depois disso.

## Entrega

- **Frente 1 (CA-1), B:** a marcação da Topbar mora no componente `admin-topbar-tailwind` (pt-br/en), não nos layouts. Abaixo de 640 px o logo largo dá lugar ao Logo Ícone de 28 px (`flex:none`); `nav { justify-content: safe flex-end }` impede a lupa do Ctrl+K de subir sobre o logo. Editbar: logo 20×20 fixo (`flex: 0 0 20px`; causa do ~2 px era o encolhimento flex medido pela REQ-363). `conterNaViewport()` (translateX, 8 px de cada lado) nos dropdowns Módulos/Página/Usuário e no "•••", também no `resize`. Paleta: botão × de 44 px com `aria-label`/dica ("Fechar busca"), "Esc fechar" clicável, dicas só-teclado ocultas em `(hover:none) and (pointer:coarse)`. Fallback do logo (`data-c2f-logo-fallback`) só em `error`/marcador cru/src vazio; SVG com `naturalWidth` 0 é mantido.
- **Frente 2 (CA-2), A:** `SITE_LOGO_ICON` e `SITE_FAVICON` no `.env`, regra comum `gestor_site_imagem_normalizar/url` em `site-logo.php` (assinaturas antigas preservadas), `admin_environment_imagem_settings()` + seletores UI 3.0 com Remover. `gestor.php` troca `@[[pagina#logo-icone-url]]@` (padrão `images/LogomarcaIcone.png`) e aplica `gestor_site_favicon_aplicar()` no trecho antes do primeiro `</head>` real: remove `<link rel~=icon>` (preserva comentários, `apple-touch-icon` e `mask-icon`) e grava um `<link rel="icon">` com `type` pela extensão. Vazio = nada muda. Nenhum layout editado.
- **Frente 3 (CA-3), C:** 223 switches `.c2fc-chave` em ~20 módulos, `controles.php` (`controles_chave` com `dica`) e `controles.js` (`Chave` com `opcoes.dica`) com `data-c2f-dica` + `aria-label` PT-BR/EN via variáveis (aspas tipográficas). Em `label.c2fc-chave checkbox` exato a dica vai num `span` envolvente (contrato da REQ-221). `aria-label` contextual por linha em `usuarios-perfis` e `forms`/`forms-search`. `Req369SwitchesDicasTest` varre o Core e tem autoteste negativo.
- **Frente 4 (CA-4, BL-093), D:** tudo em `distributed-frame.js` (lados iframe e pai) + bloco próprio no `controles.css`. Capacidade `navloading` no handshake `c2f:distributed:features` (lado antigo = BL-058 intacto); mensagem `c2f:distributed:navigating {active, doc, left?}`. Camada `div.c2f-distributed-navegando` (`role=status` com texto preenchido no tick seguinte, `aria-busy` no iframe, `data-c2f-viewport-positioned`, z 10 abaixo da topbar z 20) recortada ao retângulo visível do iframe; aparece após 120 ms, deixa de bloquear aos 1,5 s, teto de 8 s; encerra no `ready`, no `load` após `left`, por `click`/`keydown` (não por rolagem de toque) no documento ainda vivo. Ignora modificadores, botão do meio, `target`≠`_self` (inclusive `<base target>`), `download`, âncora, `javascript:`/`mailto:`, `defaultPrevented`, `formtarget` e `method=dialog`. Com navegação ativa o iframe solta o loader full do BL-058.

## Validação

- **Testes:** Vitest completo 123 arquivos, 1410/1410. PHPUnit completo no Windows (`OPENSSL_CONF`) 2917 testes, única falha a allowlist de `distributed-frame.js` (editado durante a correção da Frente 4), renovada: `DemoWasmBundle|MinifyDerivados` 12/12, alvos `Req369|Req366|Req365|Req355` 117/117.
- **Revisão independente (Opus 5.5):** F1–F3 aprovadas com ressalvas (P2: favicon dentro de comentário, SVG trocado pelo padrão, `aria-label` igual em listas, "•••" sem contenção; nits de redação), todas corrigidas. F4 reprovada na 1ª passada (P1 camada sobre dropdowns da topbar; P1 download prendendo a área 15 s; P2 loader do BL-058 travando menu; P2 `load` do doc antigo), corrigida e **aprovada** na 2ª passada; nits finais (rolagem por toque encerrava o loading no iPhone, `repeat`/modificadores, anúncio da região viva) também corrigidos.
- **Derivados:** `assets:minify` (8 + 1), `manager:update-all --build-only` (2 rodadas), allowlist renovada só nas entradas tocadas (37 + 3 + 1, hash LF), `generated_at` do `schema-metadata.json` restaurado.
- **Labs:** `./c2f manager:update-all --target=conn2flow-site-local` e `--target=conn2flow-site-distribuido-lab`, sequenciais, exit 0, `css:rebuild` 0 erros.
- **Chromium** (`memory/validation/req369-lab.cjs`, evidências em `memory/raw/active/req369/chromium/`, 375/393 iPhone DPR 3 e 1280, Admin com Editbar real):

| CA | Medida | Resultado |
|---|---|---|
| CA-1 | Editbar: logo 20×20 nos 3 viewports; Página a 375 left 55/right 311, Administrador right 367 (≥ 8 px das bordas). Topbar 375/393: ícone 28×28, logo largo oculto, interseção logo × lupa 0 px², avatar dentro da tela; 1280 logo largo. Paleta: × (44×44) e "Esc fechar" fecham nos 3 viewports | atende ("•••" não aparece nesses viewports; coberto por Vitest) |
| CA-2 | campos pt-br (en por leitura do JSON); imagem escolhida pelo seletor real, salva (200), persiste após recarregar; `<link rel="icon">` no painel e na página pública; ícone na Topbar mobile (28) e na Editbar (20); restaurado ao padrão no fim | atende |
| CA-3 | `/admin-environment/` 41/41 (dist. 34/34), `/forms/adicionar/` 2/2, `/admin-paginas/adicionar/` 5/5, `/publisher-pages/adicionar/` 5/5, `/usuarios-perfis/editar/?id=administradores` 89/89 (dist. 75/75) com dica e `aria-label`, 0 marcadores crus, balão visível e dentro da tela (1280 e 375), console limpo. 1ª medição reprovou: `#module-label#` cru em 87/89 (`modelo_var_troca` troca só a 1ª ocorrência); corrigido com `modelo_var_troca_tudo` em `usuarios-perfis.php` (20 chamadas) e `equipe.php`, guarda `testPlaceholdersRepetidosEmAriaOuDicaSaoTrocadosComTrocaTudo` (falha na versão anterior), Labs reimplantados e remedidos | atende |
| CA-4 | `/subscriptions-plans/` → "Adicionar Plano": camada contida no iframe (1280: x 260, y 94, 1020×806; 375: x 0, y 94), ≤ 1 giro visível, `elementFromPoint` na sidebar/topbar devolve elas; com 1,5 s de atraso: camada 197→2009 ms, livre aos 1551 ms; Ctrl+clique/`_blank` sem camada | atende |

- **Console:** painel e frame sem erros; a home pública do Lab tem 3 erros de CORS de fonte (`/presentation/investor-mdd/inter-*.ttf`, origin `null`), conteúdo do Lab, alheio à REQ-369.

- **Defeito anterior corrigido no mesmo arquivo:** os botões "Selecionar todos"/"Desmarcar todos" de `usuarios-perfis` mostravam `#module-select-all#`/`#module-unselect-all#` crus desde a REQ-365 (`8479faa1`), mesma causa.

## Pendências e observações para o humano

1. Confirmar o significado do campo `host` de `modulos` (sem consumidor de runtime encontrado) e o texto da dica `sw-host-tip`.
2. Sugestão (revisão P2-4, WCAG 2.5.3): onde o switch já tem rótulo visível, o `aria-label` longo substitui o nome acessível; uma REQ futura pode trocar por `aria-describedby`. A REQ-369 pediu `aria-label` explicitamente.
3. `cookie-consent.js`: o switch gerado por linha segue com `aria-label` genérico (a função `celula()` não recebe o nome da linha).
4. O salvamento da aba Site durante a validação reenviou os campos da tela: o `.env` do Lab principal pode ter `SITE_LOGO_ICON=`/`SITE_FAVICON=` presentes e vazios (equivalente ao padrão).
5. Navegação recusada por `X-Frame-Options` (link de idioma `/en/...` dentro do frame) deixa a camada até o teto de 8 s; ela já não bloqueia cliques aos 1,5 s.
6. `justify-content: safe flex-end` é ignorado no iOS < 17.6 (volta o `justify-end`); o Logo Ícone de 28 px continua evitando a sobreposição. O "•••" da Editbar não aparece a 375/393/1280 (coberto por Vitest).
7. Homologação visual humana no iPhone real.

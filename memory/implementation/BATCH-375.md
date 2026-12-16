---
id: "BATCH-375"
req: "REQ-365"
status: "implemented-pending-homologation"
date: "2026-12-16"
branch: "feat/req-365-ui3-tooltips-busca-svg-e-modal-editbar"
commit: "8479faa1"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-375 — UI 3.0 Polimento: Tooltips sobre Abas, Dicas/aria-label, Busca Sem Resultado Animada e Modal do Widget sob a Editbar

- **REQ:** [req-365.md](../human-requests/req-365.md).
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, sem worktree (`git worktree list` só com a raiz; nenhuma concorrência comprovada no momento). Branch criada da `main` `900cdb5d`; código em `8479faa1`, enviado ao `origin` só na branch de trabalho.
- **Repasse:** nativo (Agent tool). Opus 5.5 (1A, revisão, validação) e Sonnet 5.5 (1B, 1C, 1D), dono único por arquivo, pico de 4 simultâneos. O orquestrador não editou código: rodou pipelines, suítes, deploy e commit.
- **Destinos:** só os 2 Labs locais. Sem push na `main`, tag, release ou ambiente remoto.
- **Preservados fora dos commits:** `req-359.md`, `req-363.md`, `req-364.md`, `BL-085`, `BL-090..092`, `memory/backlog/index.md`, `memory/human-requests/index.md` e `CURRENT.md` (traz entradas da outra sessão; a linha da REQ-365 foi atualizada na árvore, sem commit).

## Preflight (FEAT-028)

- `mdd req preflight REQ-365 --path <raiz>`: found 22, planned-creation 4, ambiguous 3, missing 2. Os 2 `missing` são as URLs dos Labs (`distribuido-conn2flow.local/admin-componentes/adicionar/`, `conn2flow.local/dashboard/`) lidas como caminho; os 3 `ambiguous` são `variables.json` citado sem pasta. Falsos positivos; 0 falhas de leitura.
- 3 frentes num repositório (abaixo do teto de 8), fatiadas por arquivo.

## Adendo humano (2026-12-16, durante a Onda 1)

O Engenheiro Chefe ampliou a Frente 2.1: (1) dica + `aria-label` bilíngues em todos os botões de ação do Core, inclusive com texto curto (listagem, edição, editor visual, modais, topbar/sidebar); (2) selects só recebem dica quando sem label visível ou de impacto técnico não óbvio (preferir gatilho `?` no label), nunca inputs comuns; (3) tooltip acima de abas, indicadores FLIP e cabeçalhos em todas as telas, e oculto ao abrir o dropdown de um select. Repasse: itens 1–2 à 1B (e à 1D, aberta para os módulos); item 3 e os botões do Dashboard (`Restaurar padrão`, `Aplicar`) à 1A, dona de `gestor/modulos/dashboard/**`.

## Ondas

| Onda | Partição | Modelo | Arquivos (dono único) | Resultado |
|---|---|---|---|---|
| 0 | Auditoria (orquestrador, leitura) | — | — | capturas inspecionadas; ponteiros repassados |
| 1 | 1A z-index + modal sob Editbar | Opus | `controles.css`, `controles.js`, `gestor/modulos/dashboard/**` | CA-1, CA-4, adendo 3, botões do Dashboard |
| 1 | 1B dicas + aria-label | Sonnet | topbar, layout administrativo, componentes compartilhados, `variables.json` pt-br/en, `interface.php`, `html-editor.php`, `interface-listar-tailwind.php`, `admin-arquivos` | CA-2 (núcleo), 3 voltas |
| 1 | 1C busca sem resultado | Sonnet | `vazio-svg.js`, `interface-listar-tailwind.js` | CA-3 + ações de linha migradas para `data-c2f-dica` |
| 1 | 1D dicas nos módulos | Sonnet | `gestor/modulos/*/**` exceto `dashboard` e `admin-arquivos` | CA-2 nos ~20 módulos, ~120 variáveis por idioma |
| 2 | Consolidação (orquestrador) | — | derivados | `assets:minify`, `resources:sync` (3 rodadas), allowlist do Demo (hashes LF só das entradas modificadas; carimbo do `schema-metadata` restaurado) |
| 2 | Revisão independente | Opus | somente leitura | aprovado com ressalvas: 0 bloqueantes, 2 importantes, 10 menores |
| 2 | Correções da revisão | 1A, 1B, 1D | os mesmos arquivos | I-1, I-2 e menores 1/2/3/4/8/10 corrigidos; 5 conferido; 7/9 registrados abaixo |
| 3 | Validação Chromium, 2 passadas | Opus | somente leitura | 1ª passada achou 3 itens (abaixo), corrigidos e remedidos na 2ª |

### Causas raiz

- **Dica atrás da linha azul (CA-1):** nenhum ancestral formava contexto; era o próprio botão, porque `.c2fc-botao:hover { transform: translateY(-1px) }` prende o `::after` no contexto dele, e o indicador (`z-index:1`) pinta por cima. Correção: `.c2fc-com-indicador { isolation:isolate }` e o dono da dica sobe só para `z-index:2` em hover/foco (sem `input/select/textarea`), abaixo da topbar sticky (z 20) e dos overlays.
- **Modal do widget sob a Editbar (CA-4):** (1) a Editbar desce o `top` de todo `position:fixed` em 30 px; (2) os pop-ups do Dashboard estão em contêineres `space-y-6`, que davam `margin-bottom:24px` ao backdrop `fixed inset-0` e o encolhiam (faixa sem sombra embaixo); (3) o painel usava `calc(100vh - 32px)` sem descontar a Editbar. Correção: `margin:0`, painel `max-height:100%` com só o corpo rolando, overlays do `controles.css` descontando `var(--c2f-toolbar-offset, 0px)`, pop-ups em z 60/61 (acima do botão Assistente, z 55).
- **Busca vazia "estática" (CA-3):** o asset publicado animava, mas `carregar()` punha `visibility:hidden` na cena a cada requisição; na 2ª tecla a cena reaparecia já desenhada. Além disso o desenho durava ~700 ms, sobreposto. Correção: não esconder no estado `busca` e ritmo próprio da cena (`--i` 0/4/7/9, 620 ms por traço, ~1,4 s). Sob reduce, traços inline sem animação.
- **Marcadores `#…#` crus em `aria-label`** (anteriores ao lote; achados pela validação): `modelo_var_troca` troca só a 1ª ocorrência. Trocados por `modelo_var_troca_tudo` em `html-editor.php`, `interface-listar-tailwind.php` e `dashboard.php`.

## Exceções e decisões registradas

- **Selects (adendo item 2):** auditados por 1B e 1D. Os selects comuns têm label visível, e nenhum se mostrou sem label ou de impacto técnico não óbvio; por isso nenhum gatilho `?` foi criado. Nos selects de tipo de campo de `forms`/`forms-search`, a dica fica na `<td>`, porque o contrato da REQ-352 fixa a tag `<select>`. Nunca há dica no `<select>` nativo, que fica oculto pelo select UI 3.0, nem no `.c2fc-select-gatilho`, cujo `::after` é a seta.
- **`title` no handle de redimensionar da sidebar** (`layout-administrativo-tailwind.html:53`): fica como `title`, agora vindo de variável. O handle é `absolute`, e `[data-c2f-dica]{position:relative}` o tiraria do lugar. Vale o mesmo para o botão "limpar busca" dos Modelos (só `aria-label`), o X do aviso de atualização do Dashboard e o item "Restaurar widgets", que fica dentro de um menu rolável. Itens do menu do Dashboard (Adicionar widget, Modo lousa, colunas) são itens de menu com texto: sem dica, como no menu lateral.
- **Textos visíveis fixos em `menus.js`** (`.text(isPtBr() ? …)`): anteriores ao lote; só dicas e `aria-label` foram para variáveis.
- **Fora do escopo (follow-ups):** (1) "botões" `div` do `html-editor-publisher-controls-tailwind` sem `role`/`tabindex`; (2) `<a>` de ação em listagens de módulos não varridos pelo teste; (3) quando o dono da dica fica parcialmente sob a topbar sticky, o balão (que abre para cima) também fica sob ela — coerente com não atravessar a topbar; inverter para baixo seria melhoria futura; (4) layout `es` do `conn2flow-site` ainda com a marcação antiga (o Core só tem pt-br/en).

## Validação

### Testes

- **Vitest completo:** 115 arquivos, 1235/1235.
- **PHPUnit completo no Windows:** 2 falhas ambientais conhecidas (OpenSSL do PHP do Windows: `CoreHelpersTest::testCriptografiaBasicaComChavesRsa`, `DemoSqliteSeedTest` — fatal em `usuario.php:66`).
- **PHPUnit de referência no clone LF do `ssh lab`** (`~/c2f-lf-baseline/conn2flow`, commit `8479faa1`): **2799 testes, 0 falhas**, 8 skipped; clone sem resíduo.
- Testes novos: `req365-dica-empilhamento-e-modal-editbar.test.js`, `vazio-busca-animacao-req365.test.js` (o caso "não piscar" falha no JS de HEAD), `Req365DicasAriaLabelTest.php`, `Req365DicasModulosTest.php`, `DashboardCardPlaceholdersReq365Test.php`.

### Publicação

- `./c2f manager:update-all --target=conn2flow-site-local` e `--target=conn2flow-site-distribuido-lab`, sequenciais, em foreground, 2 vezes (a 2ª após as correções): exit 0, `dist/` sem falhas.

### Chromium (Playwright headless, Admin, Editbar real, assets publicados, POSTs de gravação bloqueados)

Editbar real obtida somando ao jar do `auth:cookie` o cookie de perfil `_C2FCP_<sufixo>`. Evidências (scripts, JSON, PNGs) em `C:\Users\otavi\AppData\Local\Temp\claude\s\910242748208\scratchpad\req365\v\` (sufixo `-p2` na 2ª passada) e `...\req365\1a\`.

| CA | Combinações | Medição | Veredito |
|---|---|---|---|
| CA-1 | 1280/390 × normal/reduce, dist + principal | linha azul (y 390–396) atravessa a área do balão sem aparecer; 0 px da cor do indicador na dica; balões dentro da viewport | atende |
| CA-2 | idem + `/en/` | logo "Ir para o Dashboard" (aria-label "Conn2Flow - Ir para o Dashboard"), sidebar e ações de linha com dica = aria-label; 0 `title` em botões; 0 `@[[`/`#x#` crus em 5 telas (pt-br e en); dica some ao abrir select (`data-c2f-dica-oculta`) | atende (ressalva EN abaixo) |
| CA-3 | idem, nos 2 Labs | 4 traços em sequência, todos em 0 aos 1415 ms; 3 teclas a mais: mesmo nó, 0 reinícios; reduce: 0 animações | atende |
| CA-4 | 1280/390 × normal/reduce | backdrop 30→900/844 (fim da Editbar ao fundo), painel 46–884/46–828, rodapé fixo e corpo rolando; catálogo de widgets com Fechar visível; Assistente abaixo do modal | atende |
| Regressões | diálogo de excluir, dono sob a topbar, console | botão com dica fica sob o overlay e não é clicável através dele; não atravessa a topbar; nenhum erro novo (só o CORS de fontes do widget `presentations`, anterior) | sem regressão |

### Ressalva para o humano

- **Sidebar EN no Lab principal:** o registro `layouts` id 19 (`layout-administrativo-tailwind`, `en`) do banco `admin_conn2flow` está com `user_modified=1` (foi editado no próprio Lab). O pipeline preservou o HTML e deixou a versão nova em `html_updated`, como manda a DEC-136. Por isso `/en/` no Lab principal ainda mostra `title` na sidebar. A fonte e o `LayoutsData.json` estão corretos, e o Lab distribuído (`user_modified=0`) mostra o novo. Aplicar a atualização pendente exige confirmação humana.
- **Resolvida em 2026-12-16 (autorização do Otávio):** o `dev.snapphoton.com` usa layout próprio do Photon (`photon-admin-sidebar`, só PT-BR), sem versão do layout do Core para comparar. O `html` do registro 19 era idêntico ao Core anterior (diff `-w` só com as linhas deste lote; CSS só com linhas em branco), então não havia edição a preservar. Foi aplicado por UPDATE restrito ao registro (`html`/`css` ← `*_updated`, `user_modified=0`), seguido de `manager:update-all --target=conn2flow-site-local`. `/en/admin-componentes/` agora mostra `aria-label` + `data-c2f-dica` na sidebar e 0 `title`.

## Pendências humanas

1. Homologação visual (CA-1..CA-4) nos Labs.
2. Integração na `main` e push da `main` só com autorização.

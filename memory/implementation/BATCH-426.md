---
id: "BATCH-426"
req: "REQ-416"
title: "Menus e painéis flutuantes da Editbar no Escuro"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-415-420-temas-onda-5"
base: "d84ff8ba1"
commit: "95f2b53de"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Menus da barra do site, quatro painéis flutuantes e a moldura Selecionar imagem seguem o tema escuro do editor por variáveis --c2f-tb-*; página do autor, Original e recurso desligado sem mudança."
---

# BATCH-426: REQ-416

Raiz: worktree `conn2flow-req373`. Provas no Gestor real sobre SQLite temporário. Sem Lab, pipeline ou minificação.

## Mudança

- `dashboard.php`: com o tema do editor escuro, o servidor marca `#c2f-toolbar-root` com `data-c2f-tb-esquema="dark"`. Vale o último `color-scheme` da regra de escopo do tema, só `dark` ou `only dark`; regra condicional não conta, `@media screen` puro conta.
- `dashboard-site-toolbar.html` (pt-br e en): 13 tons `--c2f-tb-*` e as regras dos menus, só sob a marca. O documento do iframe continua claro e transparente.
- `dashboard.toolbar.js`: cores dos painéis Adicionar, Exibição, Configurações e Backups e da moldura `.c2f-pcp-frame` em `var(--c2f-tb-*, cor de sempre)`. Os valores passam da barra só para o elemento do painel. O arquivo não foi desmontado em componentes.
- Versões em `dashboard.json`.

## Antes e depois (Escuro)

| | Antes | Depois |
| --- | --- | --- |
| Superfície dos menus e painéis | branca | rgb(21, 30, 48) |
| Pior texto | 2,56 | 7,77 |
| Borda de campo | 1,23 a 1,48 | 4,51 |
| Foco pelo teclado em "mais ferramentas" | troca de fundo, 1,28 | contorno de 2 px: 7,81; no item marcado, 7,77 |

## Provas

- 20 comparações de imagem com o HEAD idênticas no Original e com o recurso desligado.
- `req416-editbar-menus-paineis.spec.js` e `req400-editbar-escuro.spec.js`: 21 passam (12 e 9). Cobrem 1440 e 393 px, salvar e reabrir, prévia de dispositivo, isolamento da página do autor e visitante, que não recebe nada.
- `Req416ToolbarEscuraTest`: 19 testes, 63 asserções; 8 reprovam com a detecção anterior.
- `req416-toolbar-tokens.test.js`: os 13 tons iguais aos de `dark.css` e o bloco igual em pt-br e en. Vitest da toolbar: 113 em 8 arquivos, na lista `dashboard-iframe-toolbar-overflow-req363`, `dashboard.iframe-toolbar`, `dashboard.toolbar-offset`, `dashboard.toolbar`, `Req353ModulosBC.toolbar`, `req365-dica-empilhamento-e-modal-editbar`, `req369-mobile-editbar-topbar-paleta` e `req416-toolbar-tokens` (`tests/Unit/JS/*.test.js`). A contagem de 116 registrada antes não foi reproduzida.
- Mutação por interceptação de rota: sem `color-scheme:light` na moldura e com `:root { color-scheme: dark }` do autor, a reabertura sai branca e o teste reprova.
- Simulação de união com a REQ-372: sem conflito em `dashboard.toolbar.js` e `dashboard.php`; só `asset_version` em `dashboard.json`.
- Evidências em `memory/raw/active/req416/`.

## Revisão independente

Aprovada com ressalvas.

| Achado | Correção |
| --- | --- |
| A detecção aceitava regra condicional, regra sobrescrita e `dark light` | Condicionais ignoradas, última declaração e valor exato; `Req416ToolbarEscuraTest` |
| Foco pelo teclado em "mais ferramentas" só por troca de fundo (1,28) | Contorno de 2 px, também no item marcado; caso no spec |
| Retirar `color-scheme:light` da moldura não reprovava teste | Caso com a página do autor escura, provado por mutação |
| Tons repetidos de `dark.css` sem proteção | `req416-toolbar-tokens.test.js` |

Releitura independente das correções aprovada em 2026-12-23: REQ-416 a 420 liberadas para o pipeline.

## Limites

- A detecção do esquema não considera especificidade nem texto dentro de string de token próprio; o efeito é só a barra ficar clara.
- Janela interna sem adesão ao tema e sem fundo próprio, antes de o JavaScript dela rodar ou se ele falhar, mostra texto escuro sobre a moldura escura.
- Painel de código (`#c2f-code-panel`) e aviso "Salvando página" seguem claros: estão fora dos quatro painéis do escopo.
- Tema escuro de projeto usa os tons do Escuro do Core.
- A troca de tema vale na próxima carga da página.
- Arraste não existe nesses painéis.
- Ao abrir o "•••" pelo teclado, o redimensionamento do iframe remonta o menu e o foco do primeiro item se perde (anterior a este lote; correção sugerida: `recalcular()` devolver o foco ao item de mesmo índice).

## Não provado

- Firefox e Safari, salvar pela Editbar no Lab e o idioma en no navegador (en só pela igualdade do bloco).
- Homologação humana.

## Pendência

`Req388SentinelaCorTest` reprova até a base ser renovada no fechamento: os 13 tons, por idioma, são valores novos em `dashboard-site-toolbar.html`. A página do site não carrega o tema do painel, por isso eles ficam na folha da barra.

## Reversão

Reverter o commit e sincronizar.

## Modelos

Executor e revisor Opus 5.6.

## Fechamento

Este é o registro comum da fila (REQ-415 a 420).

- Commits comuns: derivados `23b30d286`, guia `509ca3f4c`, testes `8c436c46d`.
- Pipeline único `./c2f manager:update-all --target=conn2flow-v31-local`: código 0 em 20 s. Themes: 2 atualizados (`light` v2, `dark` v3, checksum igual ao de `ThemesData.json`); componentes: 4; páginas: 6 atualizadas e 2 inseridas (`instalacao-sucesso`, que o dashboard apaga e o update repõe); 0 órfãos; `css:rebuild` com 0 erros. O `ERROR` de DocumentRoot é benigno.
- `AlvosIaData`, `schema-metadata` e `contatos.json` devolvidos ao HEAD (ruído de geração).
- Allowlist: 14 hashes LF renovados, 0 divergências.
- Sentinela: base renovada só com 29 valores (13 tons por idioma na barra; `#fff` de reserva em `controles.css` e `admin-arquivos.css`). Encerra a pendência acima.
- Bateria Linux (WSL Ubuntu 22.04, PHP 8.4, checkout LF limpo de `509ca3f4c`): PHPUnit 3.099 testes, 0 falhas, 8 pulados; Vitest 1.658 passam e 2 pulados; `demo-wasm` 1 de 1; E2E de temas 339 passam, 3 falham e 6 pulados.
- Das 3 falhas: 1 é a guarda da lista de temas, corrigida em `8c436c46d` (depois, `req399-temas`, 416, 418 e 419: 27 passam e 1 pulado, no Windows); 2 são de `req398-leitor-pdf.spec.js:254`, iguais na base. CI não executada.
- Lab, conta de ensaio 2, pt-br, 1440 e 393 px: sem 5xx; estado restaurado e provado por diff.
- Lab deste lote: Editbar (menus, 4 painéis, moldura e reabertura) sem defeito. Salvar pela Editbar não foi exercitado no Lab; está provado localmente.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).

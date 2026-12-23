---
id: "BATCH-437"
req: "REQ-427"
title: "Motor de aparência: base herdada, fontes, limites e volta segura"
status: "in-progress"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-427-motor-de-aparencia"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
summary_short: "Base herdada, fontes, miniatura, configuração da instalação, preservação no deploy, limite de 150 KB e endereço de emergência."
---

# BATCH-437: REQ-427

Raiz de execução: worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373`, a partir de `5479b22a0`. [REQ-427](../human-requests/temas/req-427.md). Commits sobre `5479b22a0`: `d073d3af4` (motor), `351a2b411` (documentação) e `019d2fedc` (derivados); `main` em `782ec65c9`, publicada no Lab v3.1 em 23/12/2026.

## Mudança

| Item | Onde |
| --- | --- |
| Base herdada, cores padrão da miniatura, miniatura, configuração, limite, emergência | `gestor/bibliotecas/aparencias.php` |
| Escolha gravada preservada na emergência | `gestor/assets/global/admin-topbar.js`, `gestor/modulos/perfil-usuario/perfil-usuario.js` |
| Parâmetro de emergência fora do endereço ao trocar de idioma e depois de gravar | `global.js`, `admin-topbar.js`, `perfil-usuario.js` |
| Miniatura no cartão | `perfil-usuario.php` e página pt-br/en |
| Fonte da casca do painel | `layout-administrativo-tailwind.css` pt-br/en |
| Fonte de títulos | `gestor/assets/interface/controles.css` |
| `name`, `css` e `status` preservados | `gestor/resources/tables_config.json` |
| Versão do registro não diminui no deploy | `db_data_preservar_versao()` em `gestor/bibliotecas/db-data.php` |
| Guia | `ai-workspace/{pt-br,en}/docs/guides/ui-themes.md` |

## Decisões

- `--c2fc-fonte-painel` não tem valor em `:root`: usar `--c2fc-fonte-sans` no layout mudaria o Original, cuja lista é outra.
- Com a barra do site no ar a casca fica dentro de `#c2f-layout-root` e a regra do layout não alcança o `<body>`. A folha de temas leva `body:has(#c2f-admin-shell)` só para tema que define `--c2fc-fonte-painel`; o layout não mudou por isso.
- `:where(html[...])` tem especificidade zero: na leitura das variáveis só preenche a que a regra normal não define.
- Em iframe não há casca: o `<body>` recebe a fonte só nos temas que a definem.
- O sincronizador já preserva qualquer campo listado no contrato. Só o `css` tem coluna espelho; nome e situação novos do projeto não ficam guardados. Sem migration.
- Versão do registro: a proteção que já existia para tabelas com `html` passou a valer também para as que só têm `css` (`themes` e `themes_languages`). Incluir `versao` em `preserve_on_user_modified` marcaria `system_updated` mesmo com o conteúdo igual.
- A configuração da instalação vale no painel e na barra do site, para usuário autenticado e fora do distribuído: uma leitura por página. Visitante não gera consulta.
- O limite conta base e parcela do idioma juntas. O maior tema do Core tem 26 KB.
- Na emergência os temas continuam na folha, para a troca funcionar. A escolha gravada vai em `data-c2f-aparencia-salva` no `<html>`; se a gravação falha, a tela volta ao Original.
- Iframe da página aberta em emergência tem endereço próprio e mostra o tema escolhido.

## Provas

- Depois dos derivados, suítes completas no Linux sobre a árvore do commit `019d2fedc`: PHPUnit com 3281 testes, 42786 asserções, 0 falhas e 12 pulados (precisam de MySQL/MariaDB de teste ou de outro checkout); Vitest com 1853 que passam e 2 pulados. `DemoWasmBundleTest` e `MinifyDerivadosReq286Test` passam.
- `schema-metadata.json`: `themes` e `themes_languages` preservam `name`, `css` e `status`.
- Histórico, antes dos derivados: PHPUnit completo no Windows, com `opcache.cache_id` próprio: 3276 testes, 38241 asserções, 26 pulados e 2 falhas (`MinifyDerivadosReq286Test` e `DemoWasmBundleTest`), ambas pelos derivados e pela allowlist ainda não gerados.
- Histórico, antes dos derivados: Vitest completo, 143 arquivos, 1853 passam, 2 pulados.
- Chromium, folha antiga contra nova com outra fonte no Tailwind: fonte idêntica em todos os elementos nos quatro temas; num tema com `--c2fc-fonte-painel` e `--c2fc-fonte-sans`, a fonte alcança corpo, menu, títulos e botões.
- Chromium, folhas de antes contra as novas, com e sem a barra do site, HTML real do layout: fonte idêntica em todos os elementos no Original, Clássico, Claro, Escuro e num tema sem `--c2fc-fonte-painel`; num tema que a define, ela alcança `<body>`, casca e elemento preso ao `<body>` nos dois casos.
- Sincronização com compilador, migration e atualizador reais sobre SQLite: `Req373ThemesSincronizacaoTest`.

## Revisão independente

- Aprovado, sem P1 nem P2 aberto.
- Folha dos quatro temas do Core idêntica por MD5 à anterior.

## Sugestões não feitas

- Teto para a soma dos temas: o limite de 150 KB é por tema, e a folha do painel leva todos os temas ativos.
- Aviso de tamanho já na compilação de recursos: hoje o motivo só aparece ao validar o tema ou ao montar o catálogo.

## Pendente

- P3 aberta, em `gestor/assets/global/admin-topbar.js`: quem abre em modo de emergência, reaplica o tema já gravado e depois escolhe outro continua com `aparencia-emergencia=1` na URL; F5 volta ao Original. Nenhum dado se perde. Correção sugerida: `encerrarEmergencia()` decidir pela presença do parâmetro na URL, e não pela variável `emergencia`. Adiada para não invalidar derivados já testados.
- Testes em MySQL e MariaDB reais e Playwright.
- Homologação humana.

## Publicação no Lab v3.1

- 23/12/2026, `main` `782ec65c9`, código 0.
- Temas existentes com CSS e situação intactos.
- Conferência no navegador feita: tema aplicado em lista, formulário e dashboard, fonte do `body`, menu de aparência, miniatura do perfil e volta segura sem apagar a escolha.
- Homologação continua aberta.

---
id: "BATCH-333"
title: "Troca de idioma por ID e slugs públicos traduzidos"
status: "implemented-pending-review"
date: "2026-12-02"
author: "executor"
target_repo: "conn2flow"
summary_short: "Pareamento por ID, hreflang e tradução de 10 slugs públicos do Site."
summary_medium: "O Core preserva a query e a âncora na troca de idioma. O Site mantém o ID e o 301 dos slugs antigos.\nLumix e as rotas técnicas ficaram fora da alteração de caminhos."
---

# BATCH-333 — REQ-324

[Requisição](../human-requests/req-324.md) · [Auditoria da Fase 1](../reports/req324-auditoria-pareamento-paginas-multilingues.md)

Topologia `dupla`, autonomia `autonomo_monitorado`. O Macro-Arquiteto aprovou o gate de 561/561 pares por ID e autorizou continuidade após as entregas Core REQ-322 (`7574b036`), Site REQ-175 (`6f56fbae`) e Core REQ-323 (`b47c7770`). O despacho aprovado define ID como chave primária e caminho como fallback por idioma.

| Repositório | Raiz | Branch | Base |
| --- | --- | --- | --- |
| `conn2flow` | `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow` | `feat/req-324-pareamento-paginas-slug-traduzido` | `b47c7770` |
| `conn2flow-site` | `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-site` | `feat/req-324-slugs-publicos-traduzidos` | `6f56fbae` |
| `lumix` | `C:/Users/otavi/OneDrive/Documentos/GIT/lumix` | `main` | `1bd101e` |

## Implementação

- A consulta do Core usa o índice `(id, language)` para páginas ativas e publicadas. A consulta de caminho atende apenas os idiomas sem resultado único por ID. A troca de idioma pelo widget público e pela Topbar usa `pageLanguageUrls` e preserva a origem da instalação, a query e a âncora. O Core emite alternates com URL absoluta e preserva tags por idioma já fornecidas pelo layout ou pela página.
- O roteador verifica o 301 do idioma solicitado antes de servir o caminho de outro idioma. A sincronização de recursos do Core usa a chave natural da página e registra o caminho anterior em `paginas_301` ao atualizar `paginas.caminho`.
- O Site alterou somente o caminho EN de dez páginas públicas. O conteúdo EN e os geradores de plataforma/apresentação usam os novos links. Os itens da plataforma em `menus.json` já usam `page_id` e resolvem o caminho publicado pelo ID. Os nomes técnicos de bibliotecas e módulos sob `docs/reference/` permanecem como identificadores de código.
- No Core, a página de exclusão da REQ-323 já usa `exclusao-de-dados/` e `data-deletion/`. O caminho `instalacao-sucesso/` participa do fluxo técnico de instalação. No Lumix, as únicas páginas públicas EN e ES declaradas em `gestor/resources/` são as homes `/`.

## Slugs alterados

| Repositório | ID | Idioma | Slug anterior | Slug novo | 301 no Lab |
| --- | --- | --- | --- | --- | --- |
| `conn2flow-site` | `plataforma` | EN | `/en/plataforma/` | `/en/platform/` | Sim |
| `conn2flow-site` | `platform-editor` | EN | `/en/plataforma/editor/` | `/en/platform/editor/` | Sim |
| `conn2flow-site` | `platform-ai` | EN | `/en/plataforma/ia/` | `/en/platform/ai/` | Sim |
| `conn2flow-site` | `platform-modules` | EN | `/en/plataforma/modulos-e-plugins/` | `/en/platform/modules-and-plugins/` | Sim |
| `conn2flow-site` | `platform-delivery` | EN | `/en/plataforma/deploy-e-atualizacao/` | `/en/platform/deploy-and-updates/` | Sim |
| `conn2flow-site` | `platform-security` | EN | `/en/plataforma/seguranca/` | `/en/platform/security/` | Sim |
| `conn2flow-site` | `platform-agents` | EN | `/en/plataforma/desenvolvimento-com-agentes/` | `/en/platform/building-with-agents/` | Sim |
| `conn2flow-site` | `comece-a-construir` | EN | `/en/comece-a-construir/` | `/en/start-building/` | Sim |
| `conn2flow-site` | `apresentacao-conn2flow` | EN | `/en/apresentacoes/conn2flow/` | `/en/presentations/conn2flow/` | Sim |
| `conn2flow-site` | `codeflow-para-devs` | EN | `/en/codeflow-para-devs/` | `/en/codeflow-for-devs/` | Sim |

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit Core | 2.180 testes do export LF em WSL, 0 falhas, 6 skips. Suíte Tailwind em processo separado com 28 testes e 0 falhas após recompilar quatro recursos herdados na cópia de validação. O recorte da REQ-324 e dos 301 passou com 13 testes e 35 asserções. |
| PHPUnit Site | 285 testes e 6.154 asserções, 0 falhas. |
| Vitest | Core 762/762, Site 132/132. Os testes do widget cobrem PT-BR → EN → PT-BR, fallback e origem HTTP com porta de desenvolvimento. |
| Distribuição do Site | `python -B devops/distributed/build.py --check` com 0 diferenças e 0 pendências. |
| Publicação do Core | `manager:update-all --transport=ssh --skip-css` para `conn2flow-site-local` e `conn2flow-site-distribuido-lab`, exit 0 e 0 falhas na publicação do dist. |
| Publicação do Site | `project:deploy conn2flow-site-local --contents=Nao` via API, saúde HTTP 200 e 0 falhas em dist. Snapshot `api-20261202-192138-5838`. O retorno registrou 180 choques preservados. |
| Banco do Lab | SELECT antes e depois confirmou dez páginas EN em `paginas` com o mesmo ID e os dez caminhos anteriores em `paginas_301`. |
| Chromium e HTTP no Lab | 10 pares com 301 preservando query e destino 200, 10 originais PT-BR com HTTP 200, 8 páginas com `hreflang` e mapa JS conferidos, 2 trocas no widget público e 2 na Topbar autenticada. Cabeçalho e rodapé em EN resolvem `/en/platform/`. [Roteiro](../validation/req324/lab.cjs) · [Resultado](../validation/req324/lab.json) |

## Publicação e reprodução

Core `6e30e563`, `50acdf0a` e `c1a561d7`. Site `99f2abed` e `b252fe70`. O Lumix foi inventariado na base `1bd101e`.

Os pipelines usaram exports Git em diretórios temporários para isolar os derivados dos repositórios de trabalho. O Site compilou com dependências Linux nativas após a primeira tentativa encontrar o binário Windows do Tailwind. A API renovou o token do Central e reenviou o pacote com sucesso. A renovação foi preservada na configuração local ignorada pelo Git. O widget público está desativado na configuração do Lab. O Chromium habilitou o widget apenas no contexto de teste para clicar nos controles entregues. A Topbar foi exercitada via sessão autenticada do Lab.

O export inicial do Core tinha quatro entradas herdadas de `admin-environment` e `perfil-usuario` com divergências de hash dos CSS. O CSS e o manifesto reproduziram o problema na base `b47c7770`. A recompilação seletiva na cópia de validação fez os 28 testes Tailwind passarem. Os checks de autoria do Site já apontavam 14 páginas de plataforma e dois CSS de widgets antes deste lote. A comparação ao fim das edições manteve a mesma lista.

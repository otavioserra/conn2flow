---
id: BATCH-325
title: "REQ-316 — Hooks de perfis e escopo delegado no iframe distribuído"
status: implemented-pending-review
date: "2026-12-01"
author: executor
target_repo: conn2flow
request: REQ-316
topology: dupla
autonomy: autonomo_monitorado
summary_short: "Hooks genéricos no editor de perfis, interseção do plano com RBAC local e operações assinadas por instalação."
---

# BATCH-325 — REQ-316

Core `conn2flow`, raiz `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, branch `feat/req-316-hooks-usuarios-perfis-e-escopo-distribuido` sobre `affa44b5` da REQ-315. Categoria A, topologia dupla, autonomia `autonomo_monitorado`. [REQ-316](../human-requests/req-316.md)

## Implementação

- O editor de perfis aplica filtros distintos na listagem e na validação do formulário. As seleções usam as tabelas nativas de permissões.
- Menu e Dashboard cruzam os módulos do plano com o perfil local. O iframe valida a sessão e a marcação do perfil antes de pedir o ticket. Em colisões, usa o ID `distribuido-<slug>` para a permissão local.
- A instalação assina o escopo com os slugs das operações concedidas. O Central revalida a instalação e o plano ao abrir e usar o contexto. O contexto delegado não cria conta nem emite credenciais de usuário do Central.
- Operações virtuais usam `<id-do-módulo-local>:<slug-da-operação>`. O roteador exige a operação assinada antes de despachar, mantém CSRF nos métodos mutáveis e conserva o canal de dados em leitura para GET/HEAD. Formulários que multiplexam ações usam o filtro `operacao.resolver` do projeto.
- `fallback.renderizar` recebe módulo, perfil, operador local, indicador de delegação e motivo. O catálogo de hooks descreve os contratos em português e inglês.

## Evidências

- PHPUnit focado em Linux: 24 testes, 150 asserções. Casos incluem permissão virtual em SQLite, menu por plano e perfil, integridade e consumo único do ticket, ausência de token pessoal no pedido delegado, operação fora do escopo e substituição do fallback.
- PHPUnit completo em exportação LF: 2.145 casos registrados e 23.047 asserções na execução principal, com 6 skips e 8 depreciações. `TailwindRecursosTest` rodou isolado com 28 testes e 2.309 asserções pelo conflito de carregamento já registrado no BATCH-324. Ambas as execuções saíram com código 0.
- Vitest: 746 testes em 67 arquivos, saída 0. Lint PHP e `git diff --check` passaram.
- A REQ-316 foi validada localmente. A verificação autenticada compartilhada do Lab segue na REQ-317 para evitar sobreposição de publicações.

## Continuidade

Revisão do Macro-Arquiteto e homologação humana pendentes. Conferir o vínculo dos IDs no overlay na Site REQ-172 e o isolamento do Central no BATCH-326. O relatório da rodada registra a execução da suíte PHP em exportação LF e o conflito conhecido de carregamento do `TailwindRecursosTest`.

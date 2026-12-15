---
title: "CLI: Documentação"
description: "Comandos c2f da família docs, argumentos e opções declarados no código."
section: reference
order: 80
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/DocsAuditCommand.php
  - cli/src/Commands/DocsBuildCommand.php
  - cli/src/Commands/DocsExtractCommand.php
verified_at: 8a228ba4
---

# CLI: Documentação

A família `docs:*` tem 3 comandos registrados em Application.php: um confere a documentação contra o código, outro regenera os blocos de funções das bibliotecas e o terceiro transforma o Markdown em páginas de um projeto.

Execute php cli/c2f.php <comando> --help na raiz do Core para conferir a ajuda da versão instalada. O console usa contratos próprios; --help é interceptado antes de execute(). A sintaxe abaixo vem de cada comando.

## `docs:audit`

Mede o quanto cada documento se afastou do código. Use antes e depois de escrever uma doc, e sempre que mudar um arquivo citado em `sources`. Código: `cli/src/Commands/DocsAuditCommand.php`.

```text
Usage: c2f docs:audit [--limit=N] [--json] [--strict] [--source=<dir>]

Audits ai-workspace/<lang>/docs/ (guides, concepts, reference, whats-new) and ranks items by
score (error = 10, warning = 3). Also lists libraries and modules without documentation and
counts legacy docs still waiting for migration.

  --limit=N   show only the N highest-scoring items (default 30; 0 = all)
  --json      print the full report as JSON
  --strict    exit 1 when any error-level issue exists
  --source    directory containing <lang>/docs (default: <core>/ai-workspace)
```

O relatório termina com os totais de erros e avisos. Sem `--strict`, o código de saída é sempre 0, mesmo com erros; use `--strict` em verificações automáticas. Os itens do topo são os que mais precisam de atenção.

## `docs:build`

Gera, a partir do Markdown, as páginas, publicações, menu e `llms*.txt` de um projeto. Use quando as docs mudaram e o site que as publica precisa receber a nova versão. Código: `cli/src/Commands/DocsBuildCommand.php`.

```text
Usage: c2f docs:build --project=<id> [--dry-run] [--source=<dir>]

Reads the docs configuration (key 'docs' of <project gestor>/modulos/documentation/documentation.json,
or <project gestor>/docs.config.json) and ai-workspace/<lang>/docs/ (guides, concepts, reference,
whats-new) and writes, per language, resources/<lang>/{pages,publisher_pages,menus}/ plus pages.json,
publisher-pages.json and menus.json (merged by id: only ids 'docs' and 'docs-*' are managed), and
assets/docs/llms*.txt. With sdd.enabled in the configuration, also publishes the filtered Core
engineering memory (memory/, MDD; pt-br only) under /docs/mdd/ (sdd.slug changes it). With the section
off, existing 'docs-sdd*' pages, entries and the MDD menu group are kept untouched (never removed by the
build). sdd.keep_menu: false (default true) leaves the MDD group out of the docs-sidebar menu, with the
section on or off, and keeps the 'docs-sdd*' pages. The root index.md may bind reader profiles to its ###
headings (profile_business, profile_agencies, profile_developers: <anchor>) to enable the profile selector. With 'module' set, pages belong to that module, templates
are read from its resources first and modulos/<module>/documentation.status.json records the build.
Broken docs links or invalid frontmatter abort the build.

Next step (local only): php cli/c2f.php project:update-all <id>
```

A primeira linha da saída resume o plano: páginas, publicações, páginas de entrada, quantos arquivos mudam e quantas pastas serão removidas. Com `--dry-run`, lista cada arquivo (`~`) e cada pasta (`-`) sem gravar nada; rode assim antes do build real para conferir se alguma remoção aparece. Rodar de novo sem mudar o Markdown termina com "Docs already up to date.". Link quebrado ou frontmatter inválido interrompem o build sem gravar nada. O build só escreve em `resources/` do projeto: para chegar ao banco do site ainda é preciso o pipeline do projeto.

## `docs:extract`

Reescreve o bloco de funções das docs de bibliotecas a partir de `gestor/bibliotecas/*.php`. Use depois de criar, renomear ou mudar a assinatura de uma função. Código: `cli/src/Commands/DocsExtractCommand.php`.

```text
Usage: c2f docs:extract <library>|--all [--check] [--create] [--source=<dir>]

Rewrites the <!-- c2f:extract:start --> block of reference/libraries/<library>.md in every language.

  --all      every library that already has a doc (with --create: every library)
  --check    do not write; exit 1 if any block is missing or stale
  --create   scaffold missing docs (pt-br and en) with frontmatter and the block
```

Só o trecho entre os marcadores é reescrito; o texto da doc fora dele fica intacto. `--check` é a variante para verificações automáticas.

## Fluxo das docs

`docs:audit --json` relata pares de idioma, frontmatter, fontes, links e cobertura; `--strict` sai com código 1 se houver erro. `docs:extract --all --check` verifica blocos de bibliotecas sem escrever. `docs:build` gera recursos do projeto configurado e exige pipeline posterior para chegar ao banco. Leia o [contrato editorial](../../guides/documentation.md).

---
title: "CLI: Comandos module"
description: "Referência dos comandos module registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/ModuleCreateCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos module

O comando `module:create` cria o esqueleto de um módulo administrativo (CRUD) no padrão do Core, pronto para ser ajustado. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

## `module:create`

Use ao começar um módulo novo do painel, em vez de copiar outro módulo à mão. Código: `cli/src/Commands/ModuleCreateCommand.php`.

```text
Usage: c2f module:create <module-id> [options]

Creates a complete canonical module in gestor/modulos/<module-id>/ with:
  - <module-id>.php (Controller with lifecycle hooks)
  - <module-id>.json (Schema metadata with natural_key strategy)
  - <module-id>.js (Frontend script)
  - resources/pt-br/ & resources/en/ (Pages, templates, variables)

Arguments:
  module-id     Kebab-case identifier of the module (e.g. 'relatorios-gerenciais').

Options:
  --table=NAME  Custom database table name (default: same as module identifier with underscores).
```

## Depois do scaffold

`module:create` normaliza o id para kebab case e recusa diretório existente. O comando gera controller, JSON, JS e recursos pt-br/en; revise permissões, CRUD e histórico antes de sincronizar. Veja [criar módulo](../../guides/create-a-module.md).

---
title: "CLI: Comandos resources"
description: "Referência dos comandos resources registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/ResourcesSyncCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos resources

O comando `resources:sync` compila os recursos do Core (páginas, layouts, componentes, variáveis, modos e prompts de IA, formulários) de `resources/` para os arquivos de dados que o banco recebe. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

## `resources:sync`

Use depois de editar qualquer recurso do Core. É a etapa 2 do `manager:update-all`; sozinho, ele só atualiza os arquivos de dados no disco, sem levar nada ao banco. Código: `cli/src/Commands/ResourcesSyncCommand.php`.

```text
Usage: c2f resources:sync [options]

Executes the full pipeline of resource compilation, scanning layouts, pages, components,
variables, AI modes, and forms, verifying checksums and updating gestor/db/data/*Data.json.

Options:
  --only=<target>  Compile only the selected data target.
  --skip-css       Skip Tailwind CSS compilation.
  --resource=<id>  Compile Tailwind for one resource.
  --no-origin-update  Leave resource source metadata unchanged.
  --no-assets         Leave asset version metadata unchanged.
  --force          Force rebuild of precompiled CSS and assets cache.
```

## Efeito real

`resources:sync` executa o compilador de `resources/` para `gestor/db/data/*Data.json` e publica assets quando há destino configurado. `--force` é repassado ao compilador como `--tailwind-force` e força a recompilação do CSS pré-compilado. `--only=<alvo>` limita a compilação a um alvo (por exemplo, `pages`, `components` ou `variables`); um alvo desconhecido interrompe a execução com erro. Quando a compilação termina bem, o comando também tenta publicar os assets em `dist/`; se essa publicação falhar, ele apenas avisa. Consulte [recursos](../../concepts/resources.md).

---
title: "CLI: Comandos plugin"
description: "Referência dos comandos plugin registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/PluginBuildCommand.php
  - cli/src/Commands/PluginCommitCommand.php
  - cli/src/Commands/PluginReleaseCommand.php
  - cli/src/Commands/PluginResourcesCommand.php
  - cli/src/Commands/PluginSyncCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos plugin

Os comandos `plugin:*` trabalham sobre o plugin em desenvolvimento na pasta `dev-plugins/plugins/<private|public>/`: empacotam, compilam recursos, sincronizam com o ambiente de testes e registram commits e releases. O tipo (`private` ou `public`) escolhe qual dos dois plugins; o padrão é `private`. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

## `plugin:build`

Gera o ZIP do plugin. Use antes de instalar o plugin num gestor de teste. Código: `cli/src/Commands/PluginBuildCommand.php`.

```text
Usage: c2f plugin:build [private|public]

Defaults to 'private'.
```

## `plugin:commit`

Roda o script de commit do próprio plugin. Use para registrar uma alteração no repositório do plugin. Código: `cli/src/Commands/PluginCommitCommand.php`.

```text
Usage: c2f plugin:commit <message> [private|public]

Defaults to 'private'.
```

> [!WARNING]
> No modelo distribuído em `dev-plugins/templates/environment/scripts/`, os scripts de commit e de release do plugin adicionam **todas** as alterações (`git add .`) e fazem `git push`. Confira `git status` no repositório do plugin antes.

## `plugin:release`

Roda o script de release do próprio plugin (versão, commit, tag e envio). Use no fechamento de uma versão do plugin. Código: `cli/src/Commands/PluginReleaseCommand.php`.

```text
Usage: c2f plugin:release <type> <tagMsg> <commitMsg> [private|public]

Arguments:
  type       Release type (patch, minor, major)
  tagMsg     Tag annotation message
  commitMsg  Release commit message
  pluginType private (default) or public; any other value is refused

Refused before the script runs (exit 1): an invalid or empty last argument, extra arguments, any argument
starting with '-', and messages the shell cut or changed. For a multi-line message use ./c2f in Git Bash.
```

O script do plugin não tem modo `manual`: ele sempre envia a tag. As mensagens seguem as mesmas recusas do [`manager:release`](manager.md); um `public` perdido no terminal publicaria o plugin `private`.

## `plugin:resources`

Compila os recursos do plugin (os `*Data.json`). Use depois de editar layouts, páginas, componentes ou variáveis do plugin. Código: `cli/src/Commands/PluginResourcesCommand.php`.

```text
Usage: c2f plugin:resources [private|public]

Defaults to 'private'.
```

## `plugin:sync`

Sincroniza os arquivos do plugin com o ambiente de testes por checksum. Use para ver a alteração funcionando. Código: `cli/src/Commands/PluginSyncCommand.php`.

```text
Usage: c2f plugin:sync [private|public]

Defaults to 'private'.
```

## Pacote

`plugin:build` usa `private` como padrão e chama o script Bash de build; `public` seleciona a outra modalidade. `plugin:resources` compila o plugin ativo. O instalador procura `manifest.json`, com `id`, `name` e `version`; veja [criar plugin](../../guides/create-a-plugin.md).

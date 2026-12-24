---
title: "CLI: Comandos installer"
description: "Referência dos comandos installer registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/InstallerBuildCommand.php
  - cli/src/Commands/InstallerNewCommand.php
  - cli/src/Commands/InstallerReleaseCommand.php
  - cli/src/Commands/InstallerSyncCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos installer

Os comandos `installer:*` cuidam do instalador avulso do gestor (a pasta `gestor-instalador/`): empacotam, levam ao ambiente de desenvolvimento, criam uma instalação nova para teste e publicam versões. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

## `installer:build`

Gera o pacote `instalador.zip` a partir da árvore local, no mesmo formato da release. Use antes de testar o instalador com código ainda não publicado. Código: `cli/src/Commands/InstallerBuildCommand.php`.

```text
Usage: c2f installer:build

Runs build-local-manager-installer.sh
```

O pacote vai para `dev-environment/data/sites/localhost/conn2flow-github/`, a mesma pasta usada pelo `manager:build`.

## `installer:new`

Cria do zero uma instalação de teste a partir do instalador. Use para testar o fluxo completo de instalação. Código: `cli/src/Commands/InstallerNewCommand.php`.

```text
Usage: c2f installer:new

Runs create-new-installation.sh
```

O script gera o instalador, lê a pasta de destino em `devInstallerEnvironment.target` do `environment.json`, descompacta o `instalador.zip` ali e ajusta as permissões no contêiner `conn2flow-app`, se o Docker existir. No fim, informa a pasta e a URL `http://localhost/instalador/`.

> [!WARNING]
> Antes de descompactar, o script **apaga todo o conteúdo** da pasta de destino. Confira o `devInstallerEnvironment.target` antes de rodar.

## `installer:release`

Publica uma versão do instalador: incrementa a versão, cria o commit e a tag `instalador-v<versão>` e envia os dois ao repositório remoto. Use no fechamento de uma versão do instalador. Código: `cli/src/Commands/InstallerReleaseCommand.php`.

```text
Usage: c2f installer:release <type> <tagMsg> <commitMsg> [mode]

Runs release-installer.sh with version bumps and changelog.

Refused before the script runs (exit 1): an invalid or empty last argument, extra arguments, any argument
starting with '-', and messages the shell cut or changed. For a multi-line message use ./c2f in Git Bash.
```

Os argumentos e as recusas do comando (modo inválido ou vazio, mensagem alterada pelo terminal) são os mesmos do [`manager:release`](manager.md). Como lá, o script recusa a execução se o `README.md` e o `README-PT-BR.md` não citarem a próxima versão ou se a tag já existir.

## `installer:sync`

Copia o instalador para `public_html/instalador/` do ambiente Docker de desenvolvimento, comparando por checksum. Use depois de editar o instalador, para testar a mudança. Código: `cli/src/Commands/InstallerSyncCommand.php`.

```text
Usage: c2f installer:sync

Runs synchronize-manager-installer.sh checksum
```

Só copia arquivos novos ou alterados; nada é apagado do destino.

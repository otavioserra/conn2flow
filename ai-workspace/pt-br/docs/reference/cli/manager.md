---
title: "CLI: Comandos manager"
description: "Referência dos comandos manager registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/ManagerBuildCommand.php
  - cli/src/Commands/ManagerCommitCommand.php
  - cli/src/Commands/ManagerReleaseCommand.php
  - cli/src/Commands/ManagerSyncFilesCommand.php
  - cli/src/Commands/ManagerUpdateAllCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos manager

Os comandos `manager:*` cuidam do próprio Core: empacotam o gestor, levam a árvore do repositório para um ambiente de testes e registram commits e releases. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar. Para levar um projeto (e não o Core) a um ambiente, use os [comandos project](project.md).

## `manager:build`

Gera o pacote do gestor (`gestor.zip` e `gestor.zip.sha256`) a partir da árvore local, no mesmo formato de uma release. Use quando precisa testar uma instalação com o código que ainda não foi publicado. Código: `cli/src/Commands/ManagerBuildCommand.php`.

```text
Usage: c2f manager:build

Runs ai-workspace/en/scripts/updates/build-local-manager.sh
```

O script copia o `gestor/` para uma pasta temporária, gera os recursos, retira as pastas `resources/` e os arquivos de desenvolvimento (testes, `phpunit.xml`, logs) e grava o ZIP com o hash em `dev-environment/data/sites/localhost/conn2flow-github/`. A última etapa ajusta o dono dos arquivos dentro do contêiner `conn2flow-app`, por isso o script espera o ambiente Docker de desenvolvimento.

## `manager:commit`

Incrementa a versão *patch* do gestor e cria um commit com a mensagem informada. Código: `cli/src/Commands/ManagerCommitCommand.php`.

```text
Usage: c2f manager:commit <commit-message>

Executes commit.sh with standard message conventions.
```

> [!WARNING]
> O `commit.sh` adiciona **todas** as alterações da árvore (`git add .`) e faz `git push` logo depois do commit. Confira `git status` antes: o que estiver modificado vai junto. Para commits seletivos, use o Git diretamente.

## `manager:release`

Publica uma versão do gestor: incrementa a versão, gera os recursos, cria o commit e a tag `gestor-v<versão>` e envia os dois ao repositório remoto. Use no fechamento de uma versão, com a árvore limpa. Código: `cli/src/Commands/ManagerReleaseCommand.php`.

```text
Usage: c2f manager:release <type> <tagMsg> <commitMsg> [mode]

Arguments:
  type       Release type (patch, minor, major)
  tagMsg     Tag annotation message
  commitMsg  Release commit message
  mode       automatic (default) or manual

Refused before the script runs (exit 1): an invalid or empty last argument, extra arguments, any argument
starting with '-', and messages the shell cut or changed. For a multi-line message use ./c2f in Git Bash.
```

O comando também recusa a execução, com código 1 e antes de chamar o script, quando o modo não é `automatic` nem `manual`, quando chega vazio ou quando o terminal cortou ou alterou uma mensagem: um `manual` perdido viraria release automática. Sem o 4º argumento, o modo é `automatic`. Mensagem com várias linhas só passa pelo `./c2f` no Git Bash ou pelo `c2f.ps1`; pelo `c2f.bat` e pelo `c2f.cmd` ela é recusada.

Antes de mexer em qualquer coisa, o `release.sh` recusa a execução se a árvore tiver alterações, se o `README.md`, o `README-PT-BR.md` e o `CHANGELOG.md` não citarem a próxima versão ou se a tag já existir. No modo `automatic`, o envio da tag dispara o workflow de release do GitHub, que monta o pacote. No modo `manual`, o próprio script monta o ZIP e cria a release com a GitHub CLI (`gh`), que precisa estar autenticada.

## `manager:sync-files`

Copia os arquivos do Core para o ambiente de testes, comparando por checksum. É a etapa 3 do `manager:update-all`; rode sozinho só quando sabe que a mudança é apenas de arquivos. Código: `cli/src/Commands/ManagerSyncFilesCommand.php`.

```text
Usage: c2f manager:sync-files [--target=ID] [--transport=auto|ssh|docker|api] [--skip-resources]
                              [--skip-css] [--confirmar-remoto]

Runs ai-workspace/en/scripts/dev-environment/synchronize-manager.sh checksum

  --skip-resources     Do not compile the Core resources again (they were just compiled).
  --target=ID          devProjects entry of environment.json (alias: --project=ID). Default:
                       devEnvironment.projectTarget, then devEnvironment itself, only if local.
                       devEnvironment over SSH or the API also needs local=true (req-437).
  --transport=MODE     auto (default) | ssh | docker | api. auto picks the first available:
                       ssh     deploy_mode="ssh", or ssh_host + ssh_user + ssh_target_path;
                       docker  legacy: dockerPath AND the conn2flow-app container running;
                       api     POST /_api/system/update; needs url + api.access_token.
                               The server installs the latest release, --tag=TAG or the package
                               already on it (--local-artifact): local files are NOT uploaded.
                               --dry-run only applies to this transport (the server still refreshes its updater).
  --confirmar-remoto   Required, together with a written --target=ID, for a target that is not local=true
                       (JSON boolean) in environment.json. It takes no value and is refused without --target
                       (req-437).
```

Sem transporte disponível o comando termina com erro e explica o que configurar. Pelo transporte `api`, o servidor instala uma release com `--only-files`: os arquivos da sua árvore local não são enviados.

## `manager:update-all`

O pipeline completo do Core em um ambiente de desenvolvimento ou de testes. Use depois de alterar o Core, para ver a mudança funcionando no ambiente. Código: `cli/src/Commands/ManagerUpdateAllCommand.php`.

```text
Usage: c2f manager:update-all [--target=ID] [--transport=auto|ssh|docker|api] [--build-only] [--skip-css]
                              [--confirmar-remoto] [--no-wait] [--lock-wait=<minutes>] [--no-maintenance]

Executes sequential update of resources, files, and database.

  --build-only         Only the local build (minification, resources, Tailwind, seeds): no target is read.
  --target=ID          devProjects entry of environment.json (alias: --project=ID). Default:
                       devEnvironment.projectTarget, then devEnvironment itself, only if local.
                       devEnvironment over SSH or the API also needs local=true (req-437).
  --transport=MODE     auto (default) | ssh | docker | api. auto picks the first available:
                       ssh     deploy_mode="ssh", or ssh_host + ssh_user + ssh_target_path;
                       docker  legacy: dockerPath AND the conn2flow-app container running;
                       api     POST /_api/system/update; needs url + api.access_token.
                               The server installs the latest release, --tag=TAG or the package
                               already on it (--local-artifact): local files are NOT uploaded.
                               --dry-run only applies to this transport (the server still refreshes its updater).
  --confirmar-remoto   Required, together with a written --target=ID, for a target that is not local=true
                       (JSON boolean) in environment.json. It takes no value and is refused without --target
                       (req-437).

Docker is not required. With no transport the local build still completes (exit 0), and the command
explains what to configure; an explicit --target or --transport that cannot be used exits with 1.
Files the target project overrides are preserved; the project itself is not published (project:deploy).
req-269: --skip-css skips the Tailwind compilation (stage 2) and the derived CSS rebuild (stage 5). For backend, database or test changes only: a change to HTML or CSS needs the full pipeline.
```

As etapas rodam nesta ordem: 1) minificação do JavaScript de autoria; 2) compilação dos recursos (`resources:sync`); 3) arquivos (`manager:sync-files`); 4) banco (`db:update`); 5) reconstrução do CSS derivado (`css:rebuild`); 6) publicação dos assets em `dist/` (`assets:publish`). Uma falha nas etapas 2, 3 ou 4 interrompe o pipeline; nas etapas 1, 5 e 6 o comando apenas avisa e segue, porque o site continua funcionando sem elas. Com `--build-only`, ou sem transporte configurado, o comando para depois da etapa 2. No transporte SSH, o pipeline confere as migrações (`db:check-migrations`), pega a trava de deploy do destino e liga o modo de manutenção durante as etapas, a menos que você passe `--no-maintenance`.

## Atualização local

`manager:update-all` é o orquestrador do Core por SSH, pela API ou, opcionalmente, por Docker. Escolha o alvo com `--target`; alvo que não seja `local: true` exige `--target=ID` escrito no comando e `--confirmar-remoto`. O alvo padrão só vale quando é local, e `--confirmar-remoto` sem `--target` é recusado antes de executar qualquer coisa. O próprio `devEnvironment` segue a mesma regra quando publica por SSH ou pela API: declare `"local": true` nele se o servidor for local, ou escreva `--target=__core__ --confirmar-remoto`; em pasta ou Docker local a chave é opcional. Alvo repetido, vazio ou solto (`--target=a --target=b`, `--target=`, `--target ID`) também é recusado. Só o booleano `true` vale: texto `"true"` ou número conta como remoto. `--build-only` para depois do build local. A API instala uma release publicada e não envia esta árvore. Ele sincroniza recursos e arquivos, atualiza o banco e reconstrói o CSS derivado. Execute uma atualização por vez; o runtime publicado lê HTML e CSS do banco.

---
title: "CLI: Comandos project"
description: "Referência dos comandos project registrados no console c2f."
section: reference
sources:
  - ai-workspace/en/scripts/projects/synchronize-project.sh
  - cli/src/Console/Application.php
  - cli/src/Commands/ProjectDeployCommand.php
  - cli/src/Commands/ProjectRecoverCommand.php
  - cli/src/Commands/ProjectRecoverFilesCommand.php
  - cli/src/Commands/ProjectSyncCoreCommand.php
  - cli/src/Commands/ProjectSyncDbCommand.php
  - cli/src/Commands/ProjectSyncFilesCommand.php
  - cli/src/Commands/ProjectSyncHooksCommand.php
  - cli/src/Commands/ProjectSyncResourcesCommand.php
  - cli/src/Commands/ProjectUpdateAllCommand.php
  - cli/src/Commands/ProjectUpdateSystemCommand.php
verified_at: 8a228ba4
---

# CLI: Comandos project

Os comandos `project:*` levam o trabalho de um projeto do repositório até um ambiente: atualizam o ambiente local, publicam pela API, trazem dados de volta e executam etapas isoladas do pipeline. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar. Confira sempre o destino do projeto antes de rodar um comando com efeito externo.

## `project:deploy`

Publica o projeto pela [API de projeto](../api/project.md). Use quando a mudança está pronta e o destino é um servidor (de testes ou de produção) que recebe o pacote pela rota `/_api/project/update`. Código: `cli/src/Commands/ProjectDeployCommand.php`.

```text
Usage: c2f project:deploy [projectID] [--contents=Sim|Não] [--confirmar-remoto]

Deploys current project or specified project ID to its server through the API.
  --confirmar-remoto  Required, together with the projectID, for any project that is not local=true (JSON boolean)
                      in environment.json. It takes no value. Without a projectID the command uses
                      devEnvironment.projectTarget, only if it is local=true. Unknown options and extra arguments
                      are refused. Every refusal exits with 1 before running anything (req-437).
```

O comando chama o script `deploy-project-v2.sh`, que empacota o projeto e envia o ZIP. Em caso de sucesso, a API devolve o resumo da atualização (logs do banco, sitemap, migrações e o snapshot criado); com outro deploy em andamento no servidor, a API responde HTTP 409. `--contents=Não` deixa de fora a pasta de conteúdo.

O comando publica por HTTPS, então o `deploy_mode` não conta aqui: todo projeto sem `local: true` (booleano) é remoto e é recusado antes de compilar os recursos, a não ser com `--confirmar-remoto`. A flag não recebe valor: `--confirmar-remoto=nao` não confirma. Projetos com `local: true` dispensam a flag. Sem ID de projeto, o comando usa o `devEnvironment.projectTarget` só se ele for local; destino remoto sempre exige o ID escrito no comando. Opção desconhecida e argumento a mais são recusados, então um erro de digitação como `--projeto=ID` nunca publica o projeto padrão.

## `project:recover`

Faz o caminho inverso do deploy: baixa do destino os dados do projeto pela rota `/_api/project/recover`. Use quando o banco do servidor recebeu edições que precisam voltar para o ambiente local. Código: `cli/src/Commands/ProjectRecoverCommand.php`.

```text
Usage: c2f project:recover [projectID] [--contents]

Downloads and recovers remote project data into the local environment.
```

## `project:recover-files`

Compara os arquivos do servidor com os manifestos de entrega e baixa as divergências. Use quando alguém editou arquivos direto no servidor e você precisa decidir o que trazer para o repositório.

```text
Usage: c2f project:recover-files <projectID> [--simular|--aplicar] [--camada=projeto|core|plugin:<id>] [--caminho=PATH --acao=sobrescrever|manter|mesclar --arquivo=PATH] [--json]
Default is simulation. --aplicar writes intact project files; for a local clash, select one path and action. Core and plugin files are downloaded only.
```

Por padrão, simula e baixa as divergências para `temp/recover-files/<projeto>/<execução>/servidor/`, com `relatorio.json`. `--aplicar` copia arquivos da camada `projeto` quando o local ainda tem o hash do manifesto. Se o local também mudou, informa as três ações válidas; para decidir um arquivo, repita com `--aplicar --caminho=<caminho> --acao=<ação>`. `mesclar` exige `--arquivo` com o resultado da mescla. `core` e plugins são baixados para análise, sem escrita no repositório local. `--json` emite uma linha estruturada para ferramentas.

## Etapas isoladas do pipeline

Os comandos abaixo executam uma etapa só do `project:update-all`. Use-os para repetir uma etapa que falhou ou quando sabe exatamente o que mudou; para uma mudança comum, prefira o pipeline completo, que roda tudo na ordem certa e sob a trava de deploy.

`project:sync-core`, `project:sync-files`, `project:sync-db` e `project:sync-hooks` têm a mesma proteção do pipeline: projeto com destino SSH que não seja `local: true` é recusado com código 1, antes de abrir conexão, salvo com `--confirmar-remoto` e autorização do operador. Texto `"true"`, número ou chave ausente contam como remoto. Projeto que não existe no `environment.json` também é recusado sem a flag; identificador fora de `[a-zA-Z0-9_-]`, mesmo com ela.

### `project:sync-core`

Copia os arquivos atualizados do Core para o destino do projeto. Código: `cli/src/Commands/ProjectSyncCoreCommand.php`.

```text
Usage: c2f project:sync-core <projectID> [--skip-css] [--confirmar-remoto]

Runs sync-core-to-project.sh --project <projectID> [--skip-css]
  --skip-css  Skip the Tailwind compilation of the Core resources before the copy (req-269).
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-423).
```

### `project:sync-db`

Roda o atualizador do banco no destino do projeto. Código: `cli/src/Commands/ProjectSyncDbCommand.php`.

```text
Usage: c2f project:sync-db <projectID> [--core-resources] [--confirmar-remoto]

Runs updates-manager-database.sh --project <projectID>. --core-resources keeps core ownership when synchronizing core seeds into the project target.
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-434).
```

`--core-resources` é o que o pipeline usa na etapa em que os dados enviados ainda são os do core: o projeto identifica o destino, mas não vira dono desses registros.

### `project:sync-files`

Sincroniza os arquivos do projeto por checksum. Código: `cli/src/Commands/ProjectSyncFilesCommand.php`.

```text
Usage: c2f project:sync-files <projectID> [--contents=Sim|Não] [--confirmar-remoto]

Runs synchronize-project.sh
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-434).
```

### `project:sync-hooks`

Reconstrói só a tabela de hooks do projeto, sem o restante da sincronização do banco. Use depois de editar um `hooks.json`. Código: `cli/src/Commands/ProjectSyncHooksCommand.php`.

```text
Usage: c2f project:sync-hooks <projectID> [--confirmar-remoto]

Runs the project database transport in hooks-only mode.
  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in
                      environment.json; without it the command exits with 1 before running anything (req-434).
```

### `project:sync-resources`

Compila os recursos do projeto (os `*Data.json`). Código: `cli/src/Commands/ProjectSyncResourcesCommand.php`.

```text
Usage: c2f project:sync-resources [projectID] [--skip-css]

Runs update-resource-data.sh [--project projectID] [--skip-css]
  --skip-css  Skip the Tailwind compilation; the precompiled CSS already on disk is kept (req-269).
```

## `project:update-all`

O pipeline completo de um projeto no ambiente de desenvolvimento ou de testes: minifica o JavaScript, sincroniza Core, banco, recursos e arquivos, valida o banco, reconstrói o CSS derivado e publica os assets. Código: `cli/src/Commands/ProjectUpdateAllCommand.php`.

```text
Usage: c2f project:update-all <projectID> [--contents=Sim|Não] [--confirmar-remoto] [--no-wait] [--lock-wait=<minutes>] [--no-maintenance] [--no-verify] [--skip-css]

Executes the full 8-stage synchronization pipeline. A deploy_mode=ssh project marked local=true receives remote confirmation automatically. Any other SSH target is refused before any effect (exit 1) unless --confirmar-remoto is given; only the JSON boolean true counts as local (req-423).
req-197: checks migrations first (db:check-migrations) and runs under a deploy lock per target (SSH host+path or local folder, in GIT/.c2f-deploy-locks/). A second pipeline waits for the lock (default 30 min); --no-wait fails at once.
req-213: ends with project:verify, which lists target files that differ from the source or exist only at the target.
req-269: --skip-css skips the Tailwind compilation (stages 2 and 4) and the derived CSS rebuild (stage 7). For backend, database or test changes only: a change to HTML or CSS needs the full pipeline.
```

Cada etapa aparece no terminal como `1/8` a `8/8`. Falhas na minificação, no CSS ou na publicação de assets viram avisos e o comando ainda pode terminar com sucesso, então leia os avisos do fim. A conferência final (`project:verify`) só lista diferenças; não muda o resultado. `--skip-css` serve apenas para mudanças de backend, banco ou testes.

## `project:update-system`

Atualiza dependências, pacotes do Composer e migrações no projeto. Código: `cli/src/Commands/ProjectUpdateSystemCommand.php`.

```text
Usage: c2f project:update-system [projectID] [--confirmar-remoto]

Runs update-system.sh --project <projectID>. TLS is always verified (REQ-355 / BL-081): for a local Lab, set devProjects.<id>.api_ca_file to the environment CA. --insecure was removed.
  --confirmar-remoto  Required, together with the projectID, for any project that is not local=true (JSON boolean)
                      in environment.json. It takes no value. Without a projectID the command uses
                      devEnvironment.projectTarget, only if it is local=true. Unknown options and extra arguments
                      are refused. Every refusal exits with 1 before running anything (req-437).
```

## Comportamento do pipeline

`project:update-all` recebe o id do projeto por argumento ou `--project` e roda as etapas nesta ordem: minificação do JavaScript, sincronização do Core, banco (com os recursos do core), recursos do projeto, arquivos, validação final do banco, reconstrução do CSS derivado e publicação dos assets. Antes da etapa de banco, remove no destino as migrações obsoletas do projeto (`synchronize-project.sh --migrations-only`): o rsync não apaga nada e a pasta do destino também tem as migrações do core, então a limpeza é por dono e só registra choques. Projetos SSH marcados `local: true` (booleano) recebem confirmação remota automática; outros exigem `--confirmar-remoto`. `project:deploy` e `project:update-system` publicam pela API e exigem o ID e a flag em todo projeto sem `local: true`. `project:deploy` chama o script Bash de upload para `/_api/project/update`; `project:recover` baixa dados por `/_api/project/recover`. Veja o [guia de deploy](../../guides/deploy-a-project.md).

**Trava de deploy.** Antes da primeira etapa, o pipeline roda `db:check-migrations` do projeto (versão ou classe duplicada interrompe tudo, sem enviar nada). Em seguida, pega a trava do **destino**: o host e o caminho do SSH, ou a pasta local. A trava fica em `GIT/.c2f-deploy-locks/`, pasta comum a todos os clones e worktrees do core, a mesma no Windows e no WSL (`C2F_LOCK_DIR` sobrescreve). Um segundo pipeline para o mesmo destino espera a trava liberar, avisando a cada minuto quem está com ela, até `--lock-wait` minutos (padrão 30); `--no-wait` falha na hora. A trava é liberada no fim, também quando uma etapa falha. A atualização do sistema e o deploy por API usam a trava do próprio ambiente (`temp/deploy.lock`); com ela viva, recusam (API: HTTP 409; atualização pelo CLI: código de saída 8).

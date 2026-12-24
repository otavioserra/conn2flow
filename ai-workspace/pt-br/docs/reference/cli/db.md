---
title: "CLI: Banco de dados"
description: "Comandos c2f da família db, argumentos e opções declarados no código."
section: reference
order: 60
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/DbCheckMigrationsCommand.php
  - cli/src/Commands/DbTestCommand.php
  - cli/src/Commands/DbUpdateCommand.php
verified_at: 7dce22e9
---

# CLI: Banco de dados

A família `db:*` tem 3 comandos registrados em Application.php: um confere as migrações antes de um deploy, outro roda a suíte de testes e o terceiro leva os esquemas e dados iniciais do Core ao banco de um ambiente.

Execute php cli/c2f.php <comando> --help na raiz do Core para conferir a ajuda da versão instalada. O console usa contratos próprios; --help é interceptado antes de execute(). A sintaxe abaixo vem de cada comando.

## `db:check-migrations`

Use antes de um deploy ou de um commit que acrescenta migração. Código: `cli/src/Commands/DbCheckMigrationsCommand.php`.

```text
Usage: c2f db:check-migrations [projectID] [--dir=<migrations folder>]

Without a project, checks the core (and its plugins). With a project from environment.json, also checks its migrations and plugins. --dir adds another folder. Exit code 1 when a duplicate is found.
```

Acusa versão ou classe de migração duplicada entre o core, os plugins e o projeto. No servidor todas vão para a mesma `db/migrations`, e o Phinx recusa todas as execuções quando duas colidem. Mesmo arquivo em duas origens (a cópia do core no espelho do projeto) não é choque. Roda sozinho como primeira verificação do `project:update-all` e serve para pre-commit. Sai com código 0 quando não há duplicata e 1 quando encontra, listando as colisões.

## `db:test`

Roda a suíte PHPUnit do Core. Use depois de alterar código PHP, antes do commit. Código: `cli/src/Commands/DbTestCommand.php`.

```text
Usage: c2f db:test [--filter=TestName]

Runs PHPUnit tests configured in phpunit.xml.
```

O comando usa o `vendor/bin/phpunit` do repositório (ou o `phpunit` global, com um aviso, se o local não existir) com o `phpunit.xml` da raiz. `--filter` repassa o filtro ao PHPUnit para rodar só os testes cujo nome corresponde. A saída é a do próprio PHPUnit.

## `db:update`

Atualiza o banco de um ambiente com os esquemas e dados iniciais do Core. É a etapa 4 do `manager:update-all`; rode sozinho quando só o banco mudou (uma migração nova, por exemplo). Código: `cli/src/Commands/DbUpdateCommand.php`.

```text
Usage: c2f db:update [--target=ID] [--transport=auto|ssh|docker|api] [--confirmar-remoto]

Synchronizes the Core data schemas and seeds into the database of the target. Records keep the
Core as their owner, even when the target is a project. With devEnvironment.deploy_mode="local"
and no target, PHP and the database of this machine are used.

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

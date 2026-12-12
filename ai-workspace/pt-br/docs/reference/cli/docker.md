---
title: "CLI: Docker"
description: "Comandos c2f da família docker, argumentos e opções declarados no código."
section: reference
order: 70
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/DockerLogsCommand.php
  - cli/src/Commands/DockerPhpVersionCommand.php
  - cli/src/Commands/DockerStatusCommand.php
  - cli/src/Commands/DockerTruncateLogsCommand.php
verified_at: 7dce22e9
---

# CLI: Docker

A família `docker:*` tem 4 comandos registrados em Application.php. São atalhos para o ambiente de desenvolvimento em Docker e todos agem sobre o contêiner `conn2flow-app`. O Docker é opcional: quem usa outro ambiente não precisa destes comandos.

Execute php cli/c2f.php <comando> --help na raiz do Core para conferir a ajuda da versão instalada. O console usa contratos próprios; --help é interceptado antes de execute(). A sintaxe abaixo vem de cada comando.

## `docker:logs`

Mostra as últimas linhas do log do contêiner (`docker logs --tail`). Use para ver erros do PHP e do Apache logo depois de reproduzir um problema. Código: `cli/src/Commands/DockerLogsCommand.php`.

```text
Usage: c2f docker:logs [--lines=50]

Displays container logs.
```

## `docker:php-version`

Mostra a versão do PHP dentro do contêiner. Use para conferir se o ambiente roda a versão que você espera. Código: `cli/src/Commands/DockerPhpVersionCommand.php`.

```text
Usage: c2f docker:php-version

Runs 'docker exec conn2flow-app php -v'
```

## `docker:status`

Lista os contêineres em execução e as portas (`docker ps`). Use para conferir se o ambiente está de pé. Código: `cli/src/Commands/DockerStatusCommand.php`.

```text
Usage: c2f docker:status

Shows running containers and ports.
```

## `docker:truncate-logs`

Esvazia o `/var/log/php_errors.log` dentro do contêiner. Use antes de reproduzir um erro, para que o log mostre só o que acontecer a partir dali. Código: `cli/src/Commands/DockerTruncateLogsCommand.php`.

```text
Usage: c2f docker:truncate-logs

Cleans the PHP error log inside the Docker container.
```

---
title: "CLI: Docker"
description: "c2f docker commands, arguments and options declared in source code."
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

The `docker:*` family has 4 commands registered in Application.php. They are shortcuts for the Docker development environment and all of them act on the `conn2flow-app` container. Docker is optional: if you use another environment, you do not need these commands.

Run php cli/c2f.php <command> --help at the Core root to check the installed version. The console uses its own contracts; --help is handled before execute(). The syntax below comes from each command.

## `docker:logs`

Shows the last lines of the container log (`docker logs --tail`). Use it to see PHP and Apache errors right after reproducing a problem. Source: `cli/src/Commands/DockerLogsCommand.php`.

```text
Usage: c2f docker:logs [--lines=50]

Displays container logs.
```

## `docker:php-version`

Shows the PHP version inside the container. Use it to check that the environment runs the version you expect. Source: `cli/src/Commands/DockerPhpVersionCommand.php`.

```text
Usage: c2f docker:php-version

Runs 'docker exec conn2flow-app php -v'
```

## `docker:status`

Lists running containers and their ports (`docker ps`). Use it to check that the environment is up. Source: `cli/src/Commands/DockerStatusCommand.php`.

```text
Usage: c2f docker:status

Shows running containers and ports.
```

## `docker:truncate-logs`

Empties `/var/log/php_errors.log` inside the container. Use it before reproducing an error, so the log shows only what happens from then on. Source: `cli/src/Commands/DockerTruncateLogsCommand.php`.

```text
Usage: c2f docker:truncate-logs

Cleans the PHP error log inside the Docker container.
```

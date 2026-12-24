---
title: "CLI: Comandos env"
description: "Referência dos comandos env registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/EnvSetCommand.php
  - cli/src/Commands/EnvStatusCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos env

Os comandos `env:*` leem e mudam o modo do ambiente, guardado na variável `DEVELOPMENT_ENV` do `.env`. Sem `--project`, agem sobre o `.env` da raiz do Core; com `--project=<id>`, sobre o `.env` do projeto indicado no `environment.json`. Cada bloco abaixo reproduz a ajuda do próprio comando.

## `env:set`

Grava `DEVELOPMENT_ENV=true` (desenvolvimento) ou `false` (produção) no `.env`. Use para alternar o modo de um ambiente local. Código: `cli/src/Commands/EnvSetCommand.php`.

```text
Usage:
  c2f env:set development [--project=ID]    Set DEVELOPMENT_ENV=true
  c2f env:set production [--project=ID]     Set DEVELOPMENT_ENV=false
  c2f dev:on                 Shortcut for env:set development
  c2f dev:off                Shortcut for env:set production
  c2f env:toggle             Toggle current value
```

Além de `development` e `production`, o argumento aceita `dev`, `true`, `1` e `on` ou `prod`, `false`, `0` e `off`. Se a variável não existir no arquivo, ela é acrescentada no fim. Sem o `.env`, o comando termina com erro. Em modo de desenvolvimento, cookies podem sair sem a marca `Secure` em HTTP; nunca deixe um servidor público nesse modo.

A gravação usa a mesma trava e a mesma troca segura do painel (arquivo `.env.lock` ao lado do `.env`), preserva o restante do arquivo byte a byte e não mostra os valores das outras chaves. O comando termina com erro, sem alterar nada, quando:

- no Linux, a conta que executa não é a dona do `.env` nem root (execute como o dono, por exemplo `sudo -u "#<uid>"`, ou como root);
- o `.env` tem sintaxe inválida (valor com espaço precisa de aspas);
- falta permissão no arquivo, na pasta ou no `.env.lock`;
- as dependências do Core não estão instaladas (`composer install` em `gestor/`).

## `env:status`

Mostra o modo atual e as opções que mais mudam o comportamento do sistema. Use para conferir o estado de um ambiente antes de testar. Código: `cli/src/Commands/EnvStatusCommand.php`.

```text
Usage: c2f env:status [--project=ID]

Shows the current DEVELOPMENT_ENV flag, project target, and related configuration.
```

A saída traz o modo (`DEVELOPMENT_ENV`), uma tabela com `HTML_SANITIZE`, `HTML_SANITIZE_JS` e `COOKIE_SECURE`, o projeto alvo e a URL de acesso quando houver um `environment.json`, e os caminhos do `.env` e do `environment.json` lidos. Não altera nada.

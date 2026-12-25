---
title: "CLI: Atualizações"
description: "Comandos c2f da família update: rollback de uma entrega e choques (listar, baixar, decidir)."
section: reference
order: 175
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/UpdateRollbackCommand.php
  - cli/src/Commands/UpdateConflictsCommand.php
  - cli/src/Commands/UpdateResolveCommand.php
  - cli/src/Support/ProjectApiClient.php
  - cli/src/Commands/UpdateCoreCommand.php
verified_at: 7dce22e9
---

# CLI: Atualizações

A família `update:*` cuida do que acontece depois de uma entrega: dispara a atualização do sistema de uma instalação, volta uma entrega pelo snapshot e resolve os choques entre o que estava no ar e o que chegou. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

`update:core`, `update:rollback` e `update:resolve` têm a mesma proteção do `project:deploy`: todo projeto sem `local: true` (booleano) é remoto e é recusado com código 1, antes de abrir conexão, salvo com o ID escrito e `--confirmar-remoto`, com autorização do operador. `--confirmar-remoto=false` não confirma, e projeto que não existe no `environment.json` é recusado mesmo com a flag. `update:conflicts` não muda nada no destino e não pede a flag.

## `update:core`

Atualiza o sistema (Core) de uma instalação remota pela [API de sistema](../api/system.md). Use quando uma nova versão do gestor foi publicada e uma instalação precisa recebê-la. Código: `cli/src/Commands/UpdateCoreCommand.php`.

```text
Usage: c2f update:core <projectID> [--tag=TAG] [--wait] [--status=RUN] [--runs] [--json] [--confirmar-remoto] [update options]

  --wait          follows the run until it ends (polls run-status)
  --status=RUN    shows the state of a previous run
  --runs          lists the latest runs of the installation
  --json          prints JSON (one line per poll with --wait)
  --confirmar-remoto  required for any project that is not local=true (JSON boolean) in environment.json,
                  also with --status and --runs; it takes no value
  update options  --tag --only-files --only-db --no-db --dry-run --backup --no-verify --no-health
                  --no-rollback --health-url --health-ip --force-all --tables --local-artifact --debug

Without --tag the server downloads the latest gestor release from GitHub. Roll back with
c2f update:rollback <projectID> exec-<id> [--com-banco].
```

Dispara a atualização do sistema de **uma** instalação pela API (`action=run`) e, com `--wait`, acompanha até o fim; se a API ficar indisponível durante a troca de arquivos, espera até 5 minutos. `--status=RUN` mostra uma execução anterior; `--runs` lista as recentes. As opções da atualização são as da API (`--tag`, `--backup`, `--no-health`, `--health-url`…). Sem `--tag`, o servidor baixa a última release do GitHub. No fim mostra o snapshot, a verificação, a volta automática e como voltar com `update:rollback`. A atualização em massa fica fora do core, na operação de cada rede.

## `update:rollback`

Use quando uma entrega (deploy de projeto ou atualização do sistema) quebrou algo e é preciso voltar ao estado anterior. Código: `cli/src/Commands/UpdateRollbackCommand.php`. Alias: `rollback`.

```text
Usage: c2f update:rollback <projectID> <snapshot> [--com-banco] [--dry-run] [--confirmar-remoto]

  <snapshot>     id from the deploy response (api-...) or the system update (exec-<id> or <id>)
  --com-banco    also restores the database dump taken before the delivery
  --dry-run      prints what would run, without running it
  --confirmar-remoto  required for any project that is not local=true (JSON boolean) in environment.json,
                 also with --dry-run; it takes no value

SSH projects (deploy_mode=ssh) run the updater's --rollback over SSH; the others call
POST /_api/project/rollback with the project's OAuth token.
```

Volta uma entrega pelo snapshot que ela deixou no servidor:
- `<snapshot>` é o id da resposta do deploy por API (`api-…`) ou da atualização do sistema (`exec-<id>`, ou só o número);
- `--com-banco` também restaura o dump do banco feito antes da entrega;
- `--dry-run` mostra o que seria executado.

O caminho depende do projeto no `environment.json`:
- `deploy_mode: "ssh"` (ambiente de testes acessado por SSH): roda `atualizacoes-sistema.php --rollback=<id> --domain=<host>` no servidor, pelo SSH, como o `ssh_run_as`;
- os outros: `POST /_api/project/rollback` com o `api.access_token` do projeto. Token recusado (401): renove e tente de novo.

No caminho da API, a saída informa quantos arquivos foram restaurados, quantos arquivos novos da entrega foram removidos e o que aconteceu com o banco. Rode antes com `--dry-run` para conferir o destino: no SSH, o comando imprime a linha que seria executada; na API, o corpo que seria enviado.

## `update:conflicts`

Um choque acontece quando a entrega traz uma versão nova de um arquivo que também foi alterado no servidor: o atualizador não sobrescreve sozinho e espera uma decisão. Use este comando para ver os choques pendentes e comparar as versões. Código: `cli/src/Commands/UpdateConflictsCommand.php`. Alias: `conflicts`.

```text
Usage: c2f update:conflicts <projectID> [clashID] [--todos] [--abrir] [--json]

  (no clashID)  lists pending clashes (--todos includes resolved ones)
  <clashID>     downloads live and new versions to temp/conflicts/<project>/<id>/
                (no-ar.<ext>, nova.<ext>, mesclado.<ext>)
  --abrir       opens `code --diff no-ar nova` after downloading
  --json        prints one JSON line: {ok, choques} or {ok, choque, arquivos, pasta}

Then decide with: c2f update:resolve <projectID> <clashID> --acao=sobrescrever|manter|mesclar
```

Sem id, lista os choques pendentes do projeto pela API (`--todos` inclui os resolvidos). Com id, baixa as duas versões para `temp/conflicts/<projeto>/<id>/`: `no-ar.<ext>`, `nova.<ext>` e `mesclado.<ext>`, que começa como a versão no ar e não é apagado por um novo download. `--abrir` chama `code --diff no-ar nova`.

## `update:resolve`

Fecha um choque depois que você decidiu o que fazer com ele. Código: `cli/src/Commands/UpdateResolveCommand.php`. Alias: `resolve`.

```text
Usage: c2f update:resolve <projectID> <clashID> --acao=sobrescrever|manter|mesclar [--arquivo=PATH] [--local] [--json] [--confirmar-remoto]

  --acao      the decision (the clash lists which ones apply)
  --arquivo   merged file for --acao=mesclar (default: temp/conflicts/<project>/<id>/mesclado.<ext>)
  --local     with mesclar, also writes the merge into the local project repository
  --json      prints one JSON line: {ok, id, acao, resolvidos, local} or {ok: false, erro}
  --confirmar-remoto  required for any project that is not local=true (JSON boolean) in environment.json;
              it takes no value
```

Envia a decisão: `sobrescrever` aplica a versão nova, `manter` fica com a que está no ar e `mesclar` manda o arquivo mesclado (padrão: o `mesclado.<ext>` baixado); `--local` grava a mesma mescla no repositório local do projeto, para a próxima entrega já levá-la.

`--json` imprime uma linha JSON, para a extensão do VS Code e outros consumidores: a lista (`{ok, projeto, choques}`), o detalhe baixado (`{ok, choque, binario, pasta, arquivos}`) ou a resolução (`{ok, id, acao, resolvidos, local}`); erro sai como `{ok: false, erro}` com código 1.

Os três comandos que falam com a API usam `api.access_token` do projeto e, opcionalmente, `api_resolve_ip` no `environment.json`: resolve o host da URL para esse IP (ambiente de teste sem DNS para o próprio nome).

Veja [atualizações do sistema](../../concepts/system-updates.md) e a [API de projeto](../api/project.md).

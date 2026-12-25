---
title: "CLI: Autenticação"
description: "Comandos c2f da família auth, argumentos e opções declarados no código."
section: reference
order: 40
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/AuthCookieCommand.php
verified_at: 7dce22e9
---

# CLI: Autenticação

A família `auth:*` tem 1 comando registrado em Application.php. Ele gera uma sessão autenticada para ferramentas automáticas (testes, inspeção de páginas, agentes) acessarem rotas que exigem login, sem digitar senha.

Execute php cli/c2f.php <comando> --help na raiz do Core para conferir a ajuda da versão instalada. O console usa contratos próprios; --help é interceptado antes de execute(). A sintaxe abaixo vem de cada comando.

## `auth:cookie`

Gera os cookies de sessão (JWT e sessão) de um usuário. Use antes de testar com `curl` ou com o [`page:inspect`](page.md) uma rota do painel que exige login. Código: `cli/src/Commands/AuthCookieCommand.php`.

```text
Usage: c2f auth:cookie [--user=admin] [--project=ID] [--out=temp/agent-cookies.txt] [--confirmar-remoto]

Generates a Netscape cookie jar file for use with curl -b or Playwright.
Also prints the Cookie header string to stdout.

Options:
  --user       User identifier (name or ID). Default: 'admin' (ID 1)
  --project    Project ID. Uses its test mirror and Docker mount when available
  --out        Output cookie jar path. Default: temp/agent-cookies.txt
  --confirmar-remoto  Required, together with --project=ID, for any project that is not local=true
                      (JSON boolean) in environment.json. It takes no value. This command creates an
                      administrator session on the target: ask the operator first.
```

O token é gerado onde o gestor do destino roda: por SSH em projetos `deploy_mode: "ssh"`, dentro do contêiner `conn2flow-app` quando o projeto usa Docker e o contêiner está ativo, ou com o PHP local nos demais casos. O resultado é um arquivo de cookies no formato Netscape (`temp/agent-cookies.txt` por padrão), que o `page:inspect` usa automaticamente se existir, e a linha `Cookie:` impressa na saída.

Todo projeto sem `local: true` (booleano) é remoto e é recusado com código 1, antes de abrir conexão, salvo com o ID escrito em `--project=ID` e `--confirmar-remoto`, com autorização do operador. `--confirmar-remoto=false` não confirma. Sem `--project`, o comando usa o gestor da pasta atual e recusa a flag. Argumento solto e opção desconhecida também são recusados. Se o `.env` do gestor apontar para um banco em outra máquina, o comando também para antes de conectar e pede `--project=ID --confirmar-remoto`.

> [!CAUTION]
> O arquivo gerado dá acesso ao painel como o usuário escolhido (o administrador, por padrão). Use só em ambiente de desenvolvimento ou de testes e não o publique nem o versione.

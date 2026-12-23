---
title: "CLI: Comandos admin"
description: "Inventário, concessão, revogação e modo da autorização administrativa pelo console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/AdminInventoryCommand.php
  - cli/src/Commands/AdminGrantCommand.php
  - cli/src/Commands/AdminRevokeCommand.php
  - cli/src/Commands/AdminModeCommand.php
  - cli/src/Commands/AdminResealCommand.php
  - gestor/controladores/administracao/administracao-vinculos.php
verified_at: 77d07623
---

# CLI: Comandos admin

Os comandos `admin:*` cuidam do vínculo administrativo: além do perfil, a conta que governa a instalação tem um vínculo próprio, gravado no servidor. O perfil sozinho deixa de bastar quando o modo é `bloqueio`. A instalação nasce em `observacao`: nada é recusado, e o que seria recusado fica contado no inventário.

Eles executam `gestor/controladores/administracao/administracao-vinculos.php` dentro da instalação: nesta máquina ou, com `deploy_mode: "ssh"`, no servidor. Projeto em Docker não tem transporte próprio; rode o executável dentro do contêiner, com `--dominio` e `--acao`.

## Ligar e voltar

1. `admin:inventory`: veja quem tem perfil administrativo, quem perderia o acesso e quais PATs publicam.
2. `admin:grant` para cada administrador que fica.
3. `admin:mode bloqueio` sem `--confirmar`: mostra quem perde. Repita com `--confirmar`.

Para voltar, a qualquer momento e mesmo com o banco fora do ar:

```bash
php cli/c2f.php admin:mode observacao --project=<id>
```

Sem o c2f, no servidor e como dono do `.env`: `php controladores/administracao/administracao-vinculos.php --dominio=<domínio> --acao=modo --modo=observacao`. Vale na requisição seguinte.

Se `ADMIN_AUTORIZACAO_MODO` estiver definida no ambiente do servidor web (PHP-FPM, Apache, contêiner), ela prevalece sobre o `.env`, e estes comandos não a enxergam. Remova-a de lá.

`INSTALACAO_ID`, no `.env`, identifica a instalação. Guarde-o no backup. Em um clone, troque o valor: os vínculos copiados deixam de valer.

## O que o vínculo não cobre

- **Quem grava no banco.** O lacre impede criar ou alterar um vínculo, mas não repor uma linha antiga que já foi válida.
- **Restauração de backup.** Um backup anterior a uma revogação traz o administrador revogado de volta. Depois de restaurar, rode `admin:inventory`, confira cada vínculo e revogue de novo o que for preciso.
- **Módulos do projeto na semente.** Os atualizadores recusam a linha de semente que daria módulo ou operação de sistema do Core a um perfil não administrativo. Módulos que o projeto acrescenta à lista por filtro não entram nessa recusa.

Saída: `0` feito, `1` recusado por regra, `2` uso errado, `3` indisponível. Com `--json`, uma linha `{ok, code, ...}`.

## `admin:inventory`

Só leitura. Lista contas de perfil administrativo e o vínculo de cada uma, membros de equipe e perfis com itens de sistema, PATs com escopo de publicação (inclusive os antigos), módulos sem classe, recusas observadas e vínculos a rever. Contas aparecem por número, nunca por e-mail. Código: `cli/src/Commands/AdminInventoryCommand.php`.

```text
Read-only inventory of administrators, links, publishing tokens and observed refusals.

Usage: c2f admin:inventory --project=ID [--dias=7] [--com-nomes] [--json]

Writes nothing. Accounts are shown by number, never by e-mail or token.

  --dias=N             Days of observed refusals to add up (default: 7).
  --com-nomes          Also show the account names.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required when the project has local=false.
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:grant`

Concede o vínculo a uma conta própria, ativa e de perfil administrativo. Não muda perfil nem permissões. Código: `cli/src/Commands/AdminGrantCommand.php`.

```text
Grant the administrative link to an account that already has an administrative profile.

Usage: c2f admin:grant --project=ID --usuario=N --motivo="TEXT" --confirmar [--json]

Without --confirmar, only shows the account. Does not change profile or permissions.
The first grant of an existing installation creates INSTALACAO_ID in the .env.

  --usuario=N          Account number (see admin:inventory).
  --motivo=TEXT        10 to 255 characters, one line; stored with the link.
  --confirmar          Write.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required when the project has local=false.
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:revoke`

Revoga o vínculo, encerra as sessões e revoga os PATs de publicação da conta, tudo junto. O perfil fica como está. Código: `cli/src/Commands/AdminRevokeCommand.php`.

```text
Revoke an administrative link, ending the sessions and publishing tokens of the account.

Usage: c2f admin:revoke --project=ID --usuario=N --motivo="TEXT" --confirmar [--ultimo] [--json]

In one transaction: closes the link, ends the sessions and revokes the tokens that publish.
The last linked administrator is refused.

  --usuario=N          Account number.
  --motivo=TEXT        10 to 255 characters, one line.
  --confirmar          Write. Without it, only shows the account.
  --ultimo             Accept revoking the last link; only in observacao mode.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required when the project has local=false.
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:mode`

Mostra ou muda o modo. `bloqueio` só liga se um administrador vinculado conseguir entrar. `--somente` é recurso de prova: o bloqueio passa a ser parcial, as demais contas seguem como em `observacao` e a instalação não está protegida. Código: `cli/src/Commands/AdminModeCommand.php`.

```text
Show or change the administrative authorization mode (observacao or bloqueio).

Usage: c2f admin:mode [observacao|bloqueio] --project=ID [--motivo="TEXT"] [--somente=N,N] [--confirmar] [--json]

Without a mode, shows the current one. Going back is immediate and needs no confirmation:
  c2f admin:mode observacao --project=ID

bloqueio requires a linked administrator who can sign in. Without --confirmar, it only lists who
would lose access.

  --motivo=TEXT        Required for bloqueio; 10 to 255 characters.
  --somente=N,N        Test scope: only these accounts are blocked. PARTIAL block, not a protection.
  --confirmar          Write bloqueio.

A variable with the same name set in the web server environment overrides the .env and is not seen
from here.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required when the project has local=false.
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

## `admin:reseal`

Depois de trocar `USUARIO_HASH_PASSWORD`, os vínculos deixam de conferir. Troque o segredo em `observacao`, rode este comando com o segredo anterior na entrada padrão e só então volte ao `bloqueio`. Código: `cli/src/Commands/AdminResealCommand.php`.

```text
Reseal administrative links after changing USUARIO_HASH_PASSWORD.

Usage: c2f admin:reseal --project=ID --confirmar [--json] < file-with-previous-secret

Reads the previous secret from standard input, never from an argument. Only links that were valid
with it are resealed. Change the secret in observacao mode, reseal, then turn bloqueio back on.

  --confirmar          Write.

Target:
  --project=ID         Project from environment.json; deploy_mode="ssh" runs inside the server.
  --gestor=PATH        Installation on this machine; requires --dominio.
  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).
  --confirmar-remoto   Required when the project has local=false.
  --simular-remoto     Print the SSH command without running it.
  --json               One JSON line: {ok, code, ...}.

Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.
```

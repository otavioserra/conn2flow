---
title: "CLI: CSS"
description: "Comandos c2f da família css, argumentos e opções declarados no código."
section: reference
order: 50
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/CssAuditCommand.php
  - cli/src/Commands/CssRebuildCommand.php
verified_at: 7dce22e9
---

# CLI: CSS

A família `css:*` tem 2 comandos registrados em Application.php. Os dois trabalham sobre o CSS derivado: o CSS que o Tailwind gera a partir do HTML de cada página, layout, componente ou template. Como o runtime serve HTML e CSS do banco, esse CSS precisa acompanhar o HTML gravado lá, inclusive o que foi editado pelo painel.

Execute php cli/c2f.php <comando> --help na raiz do Core para conferir a ajuda da versão instalada. O console usa contratos próprios; --help é interceptado antes de execute(). A sintaxe abaixo vem de cada comando.

## `css:audit`

Mostra onde o CSS derivado ficou para trás e quais classes do HTML não têm regra entregue. Use quando uma página aparece sem estilo, depois de um deploy ou antes de decidir rodar `css:rebuild`. Não altera nada. Código: `cli/src/Commands/CssAuditCommand.php`.

```text
Usage: c2f css:audit [--project=ID] [--gestor=PATH] [--limite=N] [--json]

Reports, per resource table, how many records have derived CSS that no longer matches
the stored authorship (stale) and how many CSS classes the HTML uses without any rule
being delivered. Only resources with framework_css=tailwindcss are considered.

Options:
  --project=ID  Resolve the gestor path from environment.json (devProjects).
  --gestor=PATH Audit this gestor path directly (skips project resolution).
  --limite=N    How many worst cases to list (default 10).
  --json        Emit the raw report as JSON.
  --simular-remoto  Print the SSH command without executing it.
```

O relatório traz, por tabela, quantos registros estão desatualizados (*stale*) e quantas classes estão sem regra, seguido dos piores casos (10 por padrão, ajustável com `--limite`). Com `--json`, sai o relatório bruto, para ferramentas.

## `css:rebuild`

Recompila o CSS derivado a partir do HTML que está no banco. Use depois de editar HTML direto no banco ou pelo painel, ou quando o `css:audit` apontar registros desatualizados. Os pipelines `manager:update-all` e `project:update-all` já rodam este comando no fim. Código: `cli/src/Commands/CssRebuildCommand.php`.

```text
Usage: c2f css:rebuild [--project=ID] [--gestor=PATH] [--tipo=T] [--id=ID]
                       [--limite=N] [--todos] [--dry-run]

Compiles Tailwind against the HTML that the runtime actually serves (the database),
writes css_precompiled and stamps css_source_hash. Without --todos, only stale
resources are rebuilt. Requires the Tailwind CLI (local or available in PATH).

Options:
  --project=ID  Resolve the gestor path from environment.json (devProjects).
                (alias: --target=ID).
  --gestor=PATH Use this gestor path directly.
  --env=PATH    Use the named .env with --gestor.
  --tipo=T      Restrict to one table (paginas, layouts, componentes, templates).
  --id=ID       Restrict to a single resource id.
  --limite=N    Stop after N recompilations.
  --todos       Rebuild every resource, not only the stale ones.
  --dry-run     Compile and report, writing nothing.
  --confirmar-remoto  Required unless the project is local=true (JSON boolean) in environment.json,
                      and to dispatch the rebuild inside a deploy_mode="ssh" VM. Refused
                      without --project=ID, and together with --gestor.
  --simular-remoto    Print the SSH command line for the VM without executing it.
```

Sem `--todos`, só os recursos desatualizados são recompilados, então rodar de novo sem mudar o HTML não recompila nada. Use `--dry-run` para ver o que seria recompilado sem gravar. O comando precisa da CLI do Tailwind instalada. Em projeto que não seja `local: true` (booleano), ou para rodar dentro de uma VM `deploy_mode="ssh"`, é preciso `--confirmar-remoto`; `--simular-remoto` mostra a linha SSH sem executar.

## CSS derivado

`css:audit` mede recursos cujo CSS derivado não corresponde à origem; `css:rebuild` recompila a partir do HTML no banco. Os dois aceitam seleção de projeto nas opções declaradas pela ajuda. Uma mensagem final de `project:update-all` não substitui essa auditoria.

---
title: "hooks.php library"
label: "Hooks"
description: "Hooks API reference: hook_do_action, hook_apply_filters, hook_has_* and the registration functions used by the pipeline."
section: reference
order: 30
sources:
  - gestor/bibliotecas/hooks.php
verified_at: 7dce22e9
---

# `hooks.php` library

Always loaded by `config.php`. How it works (JSON declaration, the `hooks` table, ordering and the event catalog) is in [Hooks: actions and filters](../../concepts/hooks.md). This page is only the API reference.

## Firing

| Function | |
|---|---|
| `hook_do_action($namespace, $event, ...$args)` | Runs the actions. No return value |
| `hook_apply_filters($namespace, $event, $value, ...$args)` | Passes `$value` through each filter and returns the result |
| `hook_has_actions($namespace, $event)` / `hook_has_filters(…)` | `true` if something is registered (including in the `*` namespace) |

They all delegate to the `HookManager` (singleton), which loads from the database on the first lookup of each `namespace.event` and memoizes per request. Only active records are loaded (`status='A'` and `habilitado=1`), ordered by `prioridade` and then `id_hooks`. Hooks of a distributed module whose execution copy this installation did not contract are silently skipped; project hooks (`projeto=1`) always run.

## Registering (pipeline use)

| Function | |
|---|---|
| `hooks_registrar_modulo($module, $plugin, $config)` | Deletes the module's hooks and reinserts the ones in the JSON `hooks` section |
| `hooks_registrar_projeto()` | The same for `project/hooks/hooks.json` (records with `projeto=1`) |
| `hooks_inserir_callbacks(…)` | Normalizes the three callback forms (string, object, list) and writes them |

Do not call these functions in a regular request: they rewrite the table. They are called by `atualizacoes_hooks_sincronizar()`, at the end of the database updater and of the deploy.

## Functions

<!-- c2f:extract:start -->

Reference generated from `gestor/bibliotecas/hooks.php` by `c2f docs:extract` — 7 functions. Do not edit inside this block.

- `hook_do_action(string $namespace, string $evento, mixed ...$args): void` — [line 363](../../../../../gestor/bibliotecas/hooks.php#L363)
  Executa todos os callbacks de action para um namespace+evento.
  Parameters:
  - `$namespace`: Namespace alvo (ex: 'paginas', 'global')
  - `$evento`: Evento específico (ex: 'editar', 'adicionar')
  - `$args`: Argumentos passados para os callbacks
- `hook_apply_filters(string $namespace, string $evento, mixed $value, mixed ...$args): mixed` — [line 376](../../../../../gestor/bibliotecas/hooks.php#L376)
  Aplica todos os filters para um namespace+evento, retornando o valor transformado.
  Parameters:
  - `$namespace`: Namespace alvo
  - `$evento`: Evento específico
  - `$value`: Valor a ser filtrado
  - `$args`: Argumentos adicionais
  Returns: Valor após aplicação de todos os filters
- `hook_has_actions(string $namespace, string $evento): bool` — [line 383](../../../../../gestor/bibliotecas/hooks.php#L383)
  Verifica se existem actions registradas para um namespace+evento.
- `hook_has_filters(string $namespace, string $evento): bool` — [line 390](../../../../../gestor/bibliotecas/hooks.php#L390)
  Verifica se existem filters registrados para um namespace+evento.
- `hooks_registrar_modulo(string $modulo, ?string $plugin, array $hooks_config): int` — [line 407](../../../../../gestor/bibliotecas/hooks.php#L407)
  Registra/atualiza os hooks de um módulo na tabela hooks. Remove hooks antigos do módulo que não estão mais no JSON. Fonte de verdade: arquivo JSON do módulo.
  Parameters:
  - `$modulo`: ID do módulo
  - `$plugin`: ID do plugin (null se não for de plugin)
  - `$hooks_config`: Seção "hooks" do JSON do módulo
- `hooks_registrar_projeto(): int` — [line 440](../../../../../gestor/bibliotecas/hooks.php#L440)
  Registra/atualiza os hooks do projeto (project/hooks/hooks.json). Remove hooks de projeto antigos e re-insere os do JSON atual.
- `hooks_inserir_callbacks(?string $modulo, ?string $plugin, string $namespace, string $evento, mixed $callbackDef, string $tipo, ?int $projeto): int` — [line 493](../../../../../gestor/bibliotecas/hooks.php#L493)
  Insere callback(s) na tabela hooks. Suporta: string simples, array de strings, ou objeto {callback, prioridade, habilitado}.
  Parameters:
  - `$callbackDef`: Definição do callback (string, array, ou assoc array)
  - `$tipo`: 'action' ou 'filter'
  - `$projeto`: 1 se de projeto, null se de módulo

<!-- c2f:extract:end -->

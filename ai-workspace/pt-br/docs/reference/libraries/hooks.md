---
title: "Biblioteca hooks.php"
label: "Hooks"
description: "Referência da API de hooks: hook_do_action, hook_apply_filters, hook_has_* e as funções de registro usadas pelo pipeline."
section: reference
order: 30
sources:
  - gestor/bibliotecas/hooks.php
verified_at: 7dce22e9
---

# Biblioteca `hooks.php`

Carregada sempre pelo `config.php`. O funcionamento (declaração em JSON, tabela `hooks`, ordem e catálogo de eventos) está em [Hooks: actions e filters](../../concepts/hooks.md). Esta página é só a referência da API.

## Disparar

| Função | |
|---|---|
| `hook_do_action($namespace, $evento, ...$args)` | Executa as actions. Sem retorno |
| `hook_apply_filters($namespace, $evento, $valor, ...$args)` | Passa `$valor` por cada filter e devolve o resultado |
| `hook_has_actions($namespace, $evento)` / `hook_has_filters(…)` | `true` se há algo registrado (inclusive no namespace `*`) |

Todas delegam ao `HookManager` (singleton), que carrega do banco na primeira consulta de cada `namespace.evento` e memoriza por requisição. Só entram registros ativos (`status='A'` e `habilitado=1`), na ordem de `prioridade` e depois de `id_hooks`. Hooks de módulo distribuído cuja cópia de execução esta instalação não contratou são ignorados em silêncio; hooks do projeto (`projeto=1`) sempre entram.

## Registrar (uso do pipeline)

| Função | |
|---|---|
| `hooks_registrar_modulo($modulo, $plugin, $config)` | Apaga os hooks do módulo e reinsere os da seção `hooks` do JSON |
| `hooks_registrar_projeto()` | O mesmo para `project/hooks/hooks.json` (registros com `projeto=1`) |
| `hooks_inserir_callbacks(…)` | Normaliza as três formas de callback (texto, objeto, lista) e grava |

Não chame essas funções numa requisição comum: elas reescrevem a tabela. Quem as chama é `atualizacoes_hooks_sincronizar()`, no fim do atualizador de banco e do deploy.

## Funções

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/hooks.php` por `c2f docs:extract` — 7 funções. Não edite dentro deste bloco.

- `hook_do_action(string $namespace, string $evento, mixed ...$args): void` — [linha 363](../../../../../gestor/bibliotecas/hooks.php#L363)
  Executa todos os callbacks de action para um namespace+evento.
  Parâmetros:
  - `$namespace`: Namespace alvo (ex: 'paginas', 'global')
  - `$evento`: Evento específico (ex: 'editar', 'adicionar')
  - `$args`: Argumentos passados para os callbacks
- `hook_apply_filters(string $namespace, string $evento, mixed $value, mixed ...$args): mixed` — [linha 376](../../../../../gestor/bibliotecas/hooks.php#L376)
  Aplica todos os filters para um namespace+evento, retornando o valor transformado.
  Parâmetros:
  - `$namespace`: Namespace alvo
  - `$evento`: Evento específico
  - `$value`: Valor a ser filtrado
  - `$args`: Argumentos adicionais
  Retorno: Valor após aplicação de todos os filters
- `hook_has_actions(string $namespace, string $evento): bool` — [linha 383](../../../../../gestor/bibliotecas/hooks.php#L383)
  Verifica se existem actions registradas para um namespace+evento.
- `hook_has_filters(string $namespace, string $evento): bool` — [linha 390](../../../../../gestor/bibliotecas/hooks.php#L390)
  Verifica se existem filters registrados para um namespace+evento.
- `hooks_registrar_modulo(string $modulo, ?string $plugin, array $hooks_config): int` — [linha 407](../../../../../gestor/bibliotecas/hooks.php#L407)
  Registra/atualiza os hooks de um módulo na tabela hooks. Remove hooks antigos do módulo que não estão mais no JSON. Fonte de verdade: arquivo JSON do módulo.
  Parâmetros:
  - `$modulo`: ID do módulo
  - `$plugin`: ID do plugin (null se não for de plugin)
  - `$hooks_config`: Seção "hooks" do JSON do módulo
- `hooks_registrar_projeto(): int` — [linha 440](../../../../../gestor/bibliotecas/hooks.php#L440)
  Registra/atualiza os hooks do projeto (project/hooks/hooks.json). Remove hooks de projeto antigos e re-insere os do JSON atual.
- `hooks_inserir_callbacks(?string $modulo, ?string $plugin, string $namespace, string $evento, mixed $callbackDef, string $tipo, ?int $projeto): int` — [linha 493](../../../../../gestor/bibliotecas/hooks.php#L493)
  Insere callback(s) na tabela hooks. Suporta: string simples, array de strings, ou objeto {callback, prioridade, habilitado}.
  Parâmetros:
  - `$callbackDef`: Definição do callback (string, array, ou assoc array)
  - `$tipo`: 'action' ou 'filter'
  - `$projeto`: 1 se de projeto, null se de módulo

<!-- c2f:extract:end -->

---
title: "Hooks: actions and filters"
description: "Extend Conn2Flow's behavior without changing the core: declarative JSON hooks, priorities, on-demand execution and the full catalog of core events."
section: concepts
order: 40
sources:
  - gestor/bibliotecas/hooks.php
  - gestor/controladores/atualizacoes/atualizacoes-hooks.php
  - gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php
  - gestor/bibliotecas/interface.php
  - gestor/gestor.php
  - gestor/cron.php
verified_at: ce12b5a0
---

# Hooks: actions and filters

When a project or plugin needs to react to something that happens in the core, such as running an action right after a user signs up, adding a button to the panel screens or filtering which pages may be shown, editing core files would be a mistake: the next update would overwrite everything.

**Hooks** solve this by offering official extension points. You connect your functions to events fired by the system without touching core code.

If you have worked with WordPress, the idea will feel familiar, but there is a fundamental difference in Conn2Flow: **there is no runtime `add_action()`**. Every hook is **declarative**: you declare it in a JSON file, the deployment process writes those declarations into the `hooks` table in the database, and the system loads your PHP file on demand, only when the event actually fires.

### Two kinds of hook

- **Action** (`hook_do_action('namespace', 'event', ...$args)`): fires side effects (sending a notice, writing an audit entry, starting an integration). Whatever the function returns is ignored.
- **Filter** (`$v = hook_apply_filters('namespace', 'event', $v, ...$args)`): receives a value, lets you change it and hands the result to the next callback or back to the core.

Every event is identified by a **namespace + event** pair. The namespace usually matches the module ID (such as `admin-paginas` or `perfil-usuario`) or the name of a core library (`gestor`, `ia`, `html-editor`).

## How to declare a hook

### In a project: `project/hooks/hooks.json`

At the root of the project's Gestor, you declare the event map in `project/hooks/hooks.json` and put the matching PHP functions in `project/hooks/controllers/`.

The example below registers an **action** at the start of user sign-up and a **filter** that adjusts the list of pages found by the router, with priority `5` (so it runs before the default priority `10`):

```json
{
    "controllers": {
        "gestor": "gestor.hooks.php",
        "perfil-usuario": "perfil-usuario.hooks.php"
    },
    "actions": {
        "perfil-usuario": {
            "signup.start": "meu_projeto_signup_start"
        }
    },
    "filters": {
        "gestor": {
            "roteador.paginas": { "callback": "meu_projeto_roteador_paginas", "prioridade": 5 }
        }
    }
}
```

Then implement the function in the file pointed to by `controllers`. Note that a **filter** always returns the value it received (changed or not):

```php
// project/hooks/controllers/gestor.hooks.php
function meu_projeto_roteador_paginas($paginas) {
    // Adjust or filter the $paginas array according to the project's rule
    return $paginas; // Required: every filter must return a value
}
```

### In a module or plugin: `<module>.json`

The format is exactly the same, but declared inside the `"hooks": { "controllers": {…}, "actions": {…}, "filters": {…} }` key of the module JSON. In that case the controller file path is relative to the module folder (or to `plugins/<plugin>/modules/<module>/`).

### Accepted forms for a callback

You can declare a single plain callback, pass priority/enable options, or chain several callbacks on the same event:

| Form | Example |
|---|---|
| Function name | `"editar.pagina": "minha_funcao"` |
| Object with options | `{ "callback": "minha_funcao", "prioridade": 5, "habilitado": 1 }` |
| List of callbacks | `["funcao_a", { "callback": "funcao_b", "prioridade": 20 }]` |

The default priority is `10`, and **lower numbers run first**. Ties follow insertion order. Setting `"habilitado": 0` keeps the hook registered in the table but stops it from running.

> [!WARNING]
> **Every namespace you use needs a matching entry in `controllers`.** The PHP file is included by the **event's namespace**, not by the function name. If a filter in the `interface` namespace calls a function that lives in `multiusuario.hooks.php`, `controllers` must map `"interface": "multiusuario.hooks.php"`. Without it, the callback only works by chance, when another namespace has already included the file in the same request; in every other request it is **silently ignored** (`is_callable()` returns false, and nothing is logged).

## From JSON to the database

Since the runtime reads hooks from the `hooks` table, editing the JSON is not enough: it has to be synchronized with the database. The table is rebuilt automatically (no manual editing) at three moments:

- on every `project:update-all` or `manager:update-all` (at the end of the database updater; it does not run with `--dry-run`);
- when you run only the hooks synchronization: `php gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php --hooks-only`;
- on project deployment through the API (`_api/project/update`) and on system updates.

Synchronization is declarative: for each module it removes that module's previous hooks and reinserts exactly what is in the JSON (if the `hooks` key is removed, the old hooks disappear). The same goes for the project, whose records from `project/hooks/hooks.json` are marked `projeto=1` and have no `modulo`.

Changed a `hooks.json`? Run the pipeline or `--hooks-only`. Until you do, the system keeps running the previous configuration stored in the database.

## What happens at runtime

1. The first time `namespace.event` fires during a request, the `HookManager` queries the table for records with `status='A'` and `habilitado=1` for that namespace **and for the `*` wildcard namespace**, ordered by priority.
2. It includes (only once) the controller file of each record found.
3. It runs the callbacks in order. If a function requires more mandatory parameters than the event sends, the missing ones arrive as `null`.
4. If a callback throws an exception, the error is written to `logs/hooks-errors.log` (and to `error_log` in development), but it **does not stop** the other callbacks. In a filter, the value carries on as it was before the failing callback.

Before building heavy structures just to pass them to an event, you can check whether anyone is listening with `hook_has_actions('ns', 'event')` and `hook_has_filters('ns', 'event')`.

> [!CAUTION]
> A filter that forgets its `return` turns the value into `null` for every following callback and for the core itself. There is no automatic type check on the return value.

## Catalog of core events

Below are the main events fired by the core, grouped by area.

### CRUD modules (`interface.php`)

Every module that uses `interface_iniciar()` and `interface_finalizar()` fires events automatically, with the **module ID** as the namespace and `<option>.<moment>` as the event name:

| Event | When it fires | Arguments |
|---|---|---|
| `<option>.pre-banco` | On POST, before the module writes to the database | — |
| `<option>.parametros` | On GET, before the interface builds the screen | — |
| `<option>.pagina` | On GET, after the interface builds the screen | — |
| `excluir.banco` | After a record is deleted | `$id` |
| `status.banco` | After a record's status changes | `$id`, `$status` |

Here, `<option>` is the active screen or action (`listar`, `adicionar`, `editar`, `clonar`, `visualizar`, `config`…). When the module sets `$_GESTOR['interface-opcao']` to something other than `opcao`, the event fires for both. Since the screen-building events receive no arguments, hooks read and adjust the data through `$_GESTOR` and `$_REQUEST`; for example, an `editar.parametros` hook usually adds fields or adjusts `$_GESTOR['interface']`.

After the module-specific events, the interface fires a global event for **every panel screen**, in the `interface` namespace:

| Namespace | Event | When it fires | Arguments |
|---|---|---|---|
| `interface` | `pagina` | On GET, after the interface builds the screen, in every module | `$modulo`, `$opcao` |

Use this event when a feature applies to the whole panel (such as injecting a button into every form). The hook changes `$_GESTOR['pagina']` and queues the JavaScript it needs. Because it runs on every screen, return early at the very top when it does not apply to the current module or option.

### AI usage (`ia-provedores.php`)

Every AI call goes through the providers layer, which exposes two interception points, ideal for controlling quota, credits, auditing and metrics without changing the caller:

| Namespace | Event | Type | When it fires | Arguments |
|---|---|---|---|---|
| `ia-provedores` | `pedido.autorizar` | filter | Before calling the provider | `''`, `$contexto` → return a text message to refuse the request |
| `ia-provedores` | `pedido.concluido` | action | After the response (on success and on failure) | `$dados` |

The `$contexto` array carries `tipo` (`texto` or `imagem`), `provedor`, `modelo`, `recurso` and `referencia`. `$dados` contains all of that plus `status` (`success` or `error`), `tokens_entrada`, `tokens_saida` and `imagens`. For safety, neither receives the prompt content or the API key.

The caller states `recurso` and `referencia` in the request: the editor's AI Assistant sends `editor-html` and the current module; the connection test sends `teste-conexao`; new features send their own identifiers.

When a request is refused in `pedido.autorizar`, it goes back to the caller with `bloqueado` set to true and the message returned by the hook. If an exception happens inside the callback, the error is logged and the request carries on normally; if your rule requires blocking the request on failure, handle the exception inside the callback itself.

### Specific modules

| Namespace | Event | Type | Arguments |
|---|---|---|---|
| `admin-paginas` | `adicionar.banco`, `editar.banco`, `clonar.banco` | action | `$id`, array with `nome`, `caminho`, `tipo`, `modulo` (already escaped) |
| `dashboard` | `start` | action | — |
| `dashboard` | `site-toolbar.permissao-pagina` | filter | `true`, `$pagina` → decides whether the Live Editor bar may be shown |
| `perfil-usuario` | `signup.start`, `signup.pos_banco`, `signup.end` | action | — |
| `perfil-usuario` | `signup.banco` | action | `$id_usuarios`, array with `nome`, `email`, `id`, `plano`, `domain` |
| `perfil-usuario` | `signup.email` | filter | `true`, `$id_usuarios`, sign-up data → `false` cancels the email |
| `perfil-usuario` | `signup.redirect` | filter | target URL, `$id_usuarios` |
| `admin-prompts-ia` | `padrao.update.where` | filter | WHERE clause |
| `publisher-pages` | `listar.publisher-select` | filter | list of publishers in the selector |

### User profiles and distributed modules

In the `usuarios-perfis` namespace, filters let you inject and validate virtual entries in the permission catalog. They receive the catalog rows and a context with `acao` (`adicionar` or `editar`), `perfil` (the profile's text ID, when available) and `linguagem`:

| Filter | Fields expected in the rows |
|---|---|
| `grupos.listar` | `id`, `nome` |
| `modulos.listar` | `id`, `modulo_grupo_id`, `nome` |
| `operacoes.listar` | `id`, `modulo_id`, `nome` |
| `modulos.validar-gravacao` | `id` and, when editing, `nome` for the history |
| `operacoes.validar-gravacao` | `id`, `modulo_id` and, when editing, `nome` for the history |

Make sure the same virtual IDs show up both in the listing and in the save validation. Saved selections are stored in `usuarios_perfis_modulos` and `usuarios_perfis_modulos_operacoes`. In distributed panels, use the ID returned by `modulo_distribuido_menu_item($slug)['id']` to avoid colliding with local modules, and build the virtual operation ID as `<local-module-id>:<operation-slug>`. The signed ticket carries only the operation slugs of the requested module.

The `modulo-distribuido` namespace controls the menu, fallback screens and resolution of delegated actions:

| Filter | Value received and context |
|---|---|
| `menu.filtrar` | Menu items already authorized and a context with `perfil`. Return the items that should stay. |
| `fallback.renderizar` | State `login`, `sem-permissao` or `indisponivel`. The context includes `modulo`, `perfil`, `operador_local`, `delegado` and `motivo`. Return a valid state or `['html' => $html]` to show the project's own HTML. |
| `operacao.resolver` | `false` by default. Receives `modulo`, `opcao` and `metodo` for delegated forms with several actions. Return the slug of the real action or `false` to refuse. |

In controllers, use `gestor_acesso($operacao, $modulo)` to apply the delegated scope to internal operations. The router already validates the page option and the AJAX action before calling the controller, while forms with several commands can resolve the specific action through `operacao.resolver`.

### Libraries and core

| Namespace | Event | Type | Filtered value / arguments |
|---|---|---|---|
| `gestor` | `roteador.paginas` | filter | list of pages found for the URL ([lifecycle](request-lifecycle.md)) |
| `formulario` | `email.mensagem` | filter | message body; array with `form_id`, `language`, `origem` |
| `interface` | `formulario_campos.imagepickJS` | filter | JS of the image picker |
| `html-editor` | `templates.load.where`, `html_editor_include.projectJS`, `html_editor_include.imagepickJS` | filter | WHERE for templates; project JS; image picker JS |
| `ia` | `config`, `models.available`, `prompts.load.where`, `prompt.option` | filter | configuration; models; WHERE for prompts; option HTML (`$prompt`) |
| `cron` | `<frequency>` (`diario`, `minutario`…) | action | legacy: prefer the module's `cron` key ([resources](resources.md)) |

The `ia`, `html-editor`, `interface` and `admin-prompts-ia` filters were designed with multi-user scenarios in mind: they let a project restrict the `WHERE` clause to the record's owner.

## Points of attention

- There is no API to register hooks from PHP at runtime. If a plugin needs a hook, it must declare it in its module JSON.
- Module synchronization deletes old hooks by **module ID**, regardless of origin (core or plugin). Two modules with the same ID overwrite each other's hooks.
- Hook callbacks run inside the normal request and share the same global variables (`global $_GESTOR;` works as usual).

## See also

- [Request lifecycle](request-lifecycle.md) and the [interface.php library](../reference/libraries/interface.md).
- The `c2f-hooks-system` skill.

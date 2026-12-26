---
title: "configuracao.php library"
label: "Variable configuration"
description: "The text-variable editor of a module (screen and saving) used by the variables and modulos modules, and the per-host variables legacy."
section: reference
order: 300
sources:
  - gestor/bibliotecas/configuracao.php
  - gestor/assets/configuracao/configuracao.js
  - gestor/modulos/variables/variables.php
  - gestor/modulos/modulos/modulos.php
verified_at: f97cabd5
---

# `configuracao.php` library

Builds and saves the **editor of a module's text variables** (the `variaveis` table, read by `gestor_variaveis()`): the screen where each variable shows up with a field matching its type, and the saving of the changes. It is what the `variables` and `modulos` modules show when editing a record.

## Screen: `configuracao_administracao()`

```php
gestor_incluir_biblioteca('configuracao');
configuracao_administracao([
    'modulo' => $id,                                  // module whose variables will be edited
    'linguagemCodigo' => $_GESTOR['linguagem-codigo'],
    'marcador' => '<!-- configuracao-administracao -->',
]);
```

It reads the variables of the module and language, builds the `configuracao-widget` and `configuracao-campos` components and replaces the `marcador` in `$_GESTOR['pagina']` with the editor. Field types live in `$_GESTOR['biblioteca-configuracao']['camposTipos']`: `string`, `text`, `bool`, `number`, `quantidade`, `dinheiro`, `css`, `js`, `html`, `editor-texto`, `datas-multiplas`, `data` and `data-hora`. The old `tinymce` type is read as `editor-texto` (`configuracao_campo_tipo()`).

## Saving: `configuracao_administracao_salvar()`

```php
configuracao_administracao_salvar([
    'modulo' => $id,
    'linguagemCodigo' => $_GESTOR['linguagem-codigo'],
    'tabela' => $modulo['tabela'],   // to bump the record version and write the history
]);
```

The function returns `['ok' => bool, 'motivo' => string]` and also accepts `requisicao` (default `$_REQUEST`) and `alertar` (default `true`, shows the refusal notice on the next screen).

Before any write, `configuracao_post_integro()` checks the control fields sent by the screen:

| Field | Position in the form | Content |
| --- | --- | --- |
| `variaveis-ids` | start | `id_variaveis` of the variables shown on the screen |
| `variaveis-excluidas` | start | ids the user deleted on it (filled by `configuracao.js`) |
| `variaveis-total` | near the end | number of `N` indexes in the form |
| `variaveis-sentinela` | end | `1`; the first to vanish when PHP cuts the POST |

The saving is **refused as a whole**, changing nothing, when the sentinel or the total is missing, when the id lists are missing or invalid, when a `ref-N` has an index equal to or greater than the total, when a shown variable neither arrives nor is among the deleted ones (or arrives and is also among them), or when `modulo` or `linguagemCodigo` is not a simple identifier. The refusal shows the `save-refused-incomplete-post` message (module `configuracao`) and is logged. An old form, without the control fields, is refused too: reload the screen before saving.

With a complete form, it is compared with the database (for each index `ref-N`, `id-N`, `grupo-N`, `descricao-N`, `tipo-N` and `valor-N`):
- an existing variable that changed: updated, and marked `user_modified=1` (deploys then preserve the value, see [resources](../../concepts/resources.md));
- a new variable (with `id`): inserted;
- **deletion only when declared by the screen**: a variable is deleted when it is in both `variaveis-ids` and `variaveis-excluidas`. Mere absence deletes nothing, so a variable created after the screen was opened stays in the database;
- if anything changed, it increments the module record version and writes `module-variables` to the history.

If a write fails, the returned reason is `gravacao` and the earlier writes remain: call the function inside a transaction and roll it back.

> [!WARNING]
> Modules with many variables may not save with PHP's default `max_input_vars` (`1000`). Each shown variable sends up to 2 fields (`ref-N` and `valor-N`), and each variable edited or added on the screen sends up to 6, plus the control fields; in practice the limit is reached with a little under 500 variables. The refusal is clear and nothing is lost, but `max_input_vars` must be raised on the server.

`configuracao_administracao_salvar()` and `configuracao_administracao()` escape `modulo` and `linguagemCodigo` inside the function itself. The helpers behind the check are `configuracao_lista_ids()` (reads the id lists), `configuracao_variaveis_removidas()` (decides what to delete) and `configuracao_identificador_valido()` (requires simple identifiers on saving).

## Hosts legacy

`configuracao_hosts_variaveis()` (overlays the module variables with values from `hosts_variaveis`) and `configuracao_hosts_salvar()` belong to the multi-host mode. The `hosts_variaveis` table does not exist on current installations and `$_GESTOR['host-id']` is never set ([host.php](host.md)); `configuracao_hosts_salvar()` has no callers and `configuracao_hosts_variaveis()` is only called by [comunicacao.php](comunicacao.md) in a branch that also depends on a host.

The screen hides parts with [html.php](html.md) (`html_adicionar_classe(... 'escondido')`).

## Functions

<!-- c2f:extract:start -->

Reference generated from `gestor/bibliotecas/configuracao.php` by `c2f docs:extract` — 9 functions. Do not edit inside this block.

- `configuracao_campo_tipo(string $tipo): string` — [line 52](../../../../../gestor/bibliotecas/configuracao.php#L52)
  Normaliza o tipo de um campo de configuração (req-144 / BATCH-147).
  Parameters:
  - `$tipo`: Tipo gravado no banco.
  Returns: Tipo canônico.
- `configuracao_lista_ids(mixed $valor): array|false` — [line 64](../../../../../gestor/bibliotecas/configuracao.php#L64)
  BL-022: lê uma lista de id_variaveis separados por vírgula ('' = lista vazia).
  Returns: Ids (int) sem repetição, ou false quando o valor não é uma lista de ids.
- `configuracao_post_integro(array $requisicao, bool $exigirIds = true): array{ok:bool,motivo:string}` — [line 90](../../../../../gestor/bibliotecas/configuracao.php#L90)
  BL-022: o POST do widget de variáveis chegou inteiro?
  Parameters:
  - `$requisicao`: Normalmente $_POST/$_REQUEST.
  - `$exigirIds`: Exigir a lista do início. Só a gravação por host, que nunca exclui, dispensa.
- `configuracao_variaveis_removidas(array $idsAntes, array $requisicao): array` — [line 145](../../../../../gestor/bibliotecas/configuracao.php#L145)
  BL-022: quais variáveis existentes o usuário excluiu no widget. A exclusão é declarada em `variaveis-excluidas`, nunca deduzida da ausência: uma variável criada depois de a tela abrir (atualização do sistema, outro usuário) não vem no POST e continua no banco. Só vale com POST íntegro (configuracao_post_integro); a função não decide isso.
  Parameters:
  - `$idsAntes`: Valores de id_variaveis existentes no banco.
  - `$requisicao`: POST.
  Returns: Ids (int) a excluir.
- `configuracao_identificador_valido(mixed $valor): bool` — [line 160](../../../../../gestor/bibliotecas/configuracao.php#L160)
  BL-022: `modulo` e `linguagemCodigo` entram no SQL; só aceita identificadores simples.
- `configuracao_administracao_salvar(array|false $params = false): array{ok:bool,motivo:string}` — [line 186](../../../../../gestor/bibliotecas/configuracao.php#L186)
  Salva as configurações de administração de um módulo.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (obrigatório).
  - `$params['tabela']`: Definições da tabela onde será atualizado o histórico (obrigatório).
  - `$params['requisicao']`: Dados do POST (opcional; padrão $_REQUEST).
  - `$params['alertar']`: Mostrar o alerta de recusa na próxima tela (opcional; padrão true).
  Returns: BL-022: ok=false quando a gravação foi recusada sem alterar nada. Motivo `gravacao`: uma escrita falhou
- `configuracao_administracao(array|false $params = false): void` — [line 407](../../../../../gestor/bibliotecas/configuracao.php#L407)
  Exibe o widget de administração de configurações de um módulo.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['marcador']`: Marcador textual onde será incluído o widget (obrigatório).
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (obrigatório).
- `configuracao_hosts_salvar(array|false $params = false): array` — [line 717](../../../../../gestor/bibliotecas/configuracao.php#L717)
  Salva as configurações de hosts para variáveis de um módulo.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (obrigatório).
  - `$params['tabela']`: Definições da tabela onde será atualizado o histórico (obrigatório).
  - `$params['grupos']`: Grupos alvos para filtrar as variáveis (opcional).
  - `$params['plugin']`: Identificador do plugin relacionado (opcional).
  Returns: Array de retorno com informações do processamento.
- `configuracao_hosts_variaveis(array|false $params = false): array` — [line 1023](../../../../../gestor/bibliotecas/configuracao.php#L1023)
  Retorna as variáveis de configuração de um módulo para um host específico.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (opcional, usa padrão do sistema).
  - `$params['grupos']`: Grupos alvos para filtrar as variáveis (opcional).
  - `$params['id_hosts']`: Identificador do host alvo (opcional, usa host atual).
  Returns: Array de variáveis de configuração com valores mesclados do host.

<!-- c2f:extract:end -->

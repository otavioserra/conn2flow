---
title: "Hooks: actions e filters"
description: "Estenda o comportamento do Conn2Flow sem alterar o núcleo: entenda hooks declarativos em JSON, prioridades, execução sob demanda e o catálogo completo de eventos do core."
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

# Hooks: actions e filters

Quando um projeto ou plugin precisa reagir a algo que acontece no núcleo — como executar uma ação logo após o cadastro de um usuário, adicionar um botão nas telas do painel ou filtrar quais páginas podem ser exibidas —, editar os arquivos do core seria um erro: a próxima atualização sobrescreveria tudo.

Os **hooks** resolvem isso oferecendo pontos de extensão oficiais. Você conecta suas funções a eventos disparados pelo sistema sem tocar no código do núcleo.

Se você já trabalhou com WordPress, a ideia vai parecer familiar, mas há uma diferença fundamental no Conn2Flow: **não existe `add_action()` em tempo de execução**. Todos os hooks são **declarativos**: você os declara em um arquivo JSON, o processo de deploy grava essas declarações na tabela `hooks` do banco e o sistema carrega o seu arquivo PHP sob demanda, apenas quando o evento realmente dispara.

### Dois tipos de hook

- **Action** (`hook_do_action('namespace', 'evento', ...$args)`): serve para disparar efeitos colaterais (enviar um aviso, gravar auditoria, iniciar uma integração). Qualquer retorno da função é ignorado.
- **Filter** (`$v = hook_apply_filters('namespace', 'evento', $v, ...$args)`): recebe um valor, permite modificá-lo e devolve o resultado para o próximo callback ou para o núcleo.

Todo evento é identificado por um par **namespace + evento**. O namespace normalmente corresponde ao ID do módulo (como `admin-paginas` ou `perfil-usuario`) ou ao nome de uma biblioteca do core (`gestor`, `ia`, `html-editor`).

## Como declarar um hook

### Em um projeto: `project/hooks/hooks.json`

Na raiz do Gestor do projeto, você declara o mapa de eventos em `project/hooks/hooks.json` e coloca as funções PHP correspondentes em `project/hooks/controllers/`.

O exemplo abaixo registra uma **action** no início do cadastro de usuário e um **filter** para ajustar a lista de páginas encontradas pelo roteador, com prioridade `5` (para rodar antes da prioridade padrão `10`):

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

Em seguida, implemente a função no arquivo apontado em `controllers`. Observe que um **filter** sempre devolve o valor recebido (modificado ou não):

```php
// project/hooks/controllers/gestor.hooks.php
function meu_projeto_roteador_paginas($paginas) {
    // Ajuste ou filtre o array $paginas conforme a regra do projeto
    return $paginas; // Obrigatório: todo filter precisa retornar um valor
}
```

### Em um módulo ou plugin: `<modulo>.json`

O formato é exatamente o mesmo, mas declarado dentro da chave `"hooks": { "controllers": {…}, "actions": {…}, "filters": {…} }` no JSON do módulo. Nesse caso, o caminho do arquivo de controller é relativo à pasta do módulo (ou a `plugins/<plugin>/modules/<modulo>/`).

### Formas aceitas para um callback

Você pode declarar um único callback simples, passar opções de prioridade/habilitação ou encadear vários callbacks no mesmo evento:

| Forma | Exemplo |
|---|---|
| Nome da função | `"editar.pagina": "minha_funcao"` |
| Objeto com opções | `{ "callback": "minha_funcao", "prioridade": 5, "habilitado": 1 }` |
| Lista de callbacks | `["funcao_a", { "callback": "funcao_b", "prioridade": 20 }]` |

A prioridade padrão é `10`, e **números menores rodam primeiro**. Empates seguem a ordem de inserção. Definir `"habilitado": 0` mantém o hook registrado na tabela, mas impede sua execução.

> [!WARNING]
> **Cada namespace usado precisa ter uma entrada correspondente em `controllers`.** O arquivo PHP é incluído pelo **namespace do evento**, não pelo nome da função. Se um filter no namespace `interface` chamar uma função que mora em `multiusuario.hooks.php`, `controllers` precisa mapear `"interface": "multiusuario.hooks.php"`. Sem isso, o callback só vai funcionar por acaso se outro namespace já tiver incluído o arquivo na mesma requisição; nas demais, será **ignorado em silêncio** (`is_callable()` retorna falso, sem gerar log).

## Do JSON ao banco de dados

Como o runtime lê os hooks da tabela `hooks`, editar o JSON não basta — é preciso sincronizar com o banco. A tabela é reconstruída automaticamente (sem edição manual) em três momentos:

- em todo `project:update-all` ou `manager:update-all` (no final do atualizador de banco; não executa com `--dry-run`);
- rodando apenas a sincronização de hooks: `php gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php --hooks-only`;
- no deploy de projeto pela API (`_api/project/update`) e na atualização do sistema.

A sincronização é declarativa: para cada módulo, remove os hooks anteriores dele e reinsere exatamente o que está no JSON (se a chave `hooks` for removida, os hooks antigos desaparecem). O mesmo vale para o projeto, cujos registros em `project/hooks/hooks.json` ficam marcados com `projeto=1` e sem `modulo`.

Alterou um `hooks.json`? Rode o pipeline ou `--hooks-only`. Até fazer isso, o sistema continuará executando a configuração anterior salva no banco.

## O que acontece em tempo de execução

1. No primeiro disparo de `namespace.evento` durante a requisição, o `HookManager` consulta na tabela os registros com `status='A'` e `habilitado=1` para aquele namespace **e para o namespace coringa `*`**, ordenados por prioridade.
2. Inclui (uma única vez) o arquivo de controller de cada registro encontrado.
3. Executa os callbacks em ordem. Se uma função exigir mais parâmetros obrigatórios do que o evento envia, os parâmetros faltantes chegam como `null`.
4. Se um callback lançar exceção, o erro é gravado em `logs/hooks-errors.log` (e no `error_log` em ambiente de desenvolvimento), mas **não interrompe** os demais callbacks. Em um filter, o valor segue como estava antes do callback que falhou.

Antes de montar estruturas pesadas só para passar a um evento, você pode checar se existe alguém ouvindo com `hook_has_actions('ns', 'evento')` e `hook_has_filters('ns', 'evento')`.

> [!CAUTION]
> Um filter que esquece o `return` transforma o valor em `null` para todos os callbacks seguintes e para o próprio núcleo. Não existe checagem automática de tipo no retorno.

## Catálogo de eventos do core

Abaixo estão os principais eventos disparados pelo núcleo, agrupados por área.

### Módulos de CRUD (`interface.php`)

Todo módulo que usa `interface_iniciar()` e `interface_finalizar()` dispara eventos automaticamente, usando o **ID do módulo** como namespace e `<opcao>.<momento>` como nome do evento:

| Evento | Quando dispara | Argumentos |
|---|---|---|
| `<opcao>.pre-banco` | Em POST, antes de o módulo gravar no banco | — |
| `<opcao>.parametros` | Em GET, antes de a interface montar a tela | — |
| `<opcao>.pagina` | Em GET, depois de a interface montar a tela | — |
| `excluir.banco` | Depois de excluir um registro | `$id` |
| `status.banco` | Depois de alterar o status de um registro | `$id`, `$status` |

Aqui, `<opcao>` corresponde à tela ou ação ativa (`listar`, `adicionar`, `editar`, `clonar`, `visualizar`, `config`…). Quando o módulo define `$_GESTOR['interface-opcao']` diferente da `opcao`, o evento dispara para as duas. Como os eventos de montagem não recebem argumentos, os hooks leem e ajustam os dados via `$_GESTOR` e `$_REQUEST` — por exemplo, um `editar.parametros` costuma acrescentar campos ou ajustar `$_GESTOR['interface']`.

Depois dos eventos específicos do módulo, a interface dispara um evento global para **qualquer tela do painel**, no namespace `interface`:

| Namespace | Evento | Quando dispara | Argumentos |
|---|---|---|---|
| `interface` | `pagina` | Em GET, depois de a interface montar a tela, em todo módulo | `$modulo`, `$opcao` |

Use esse evento quando o recurso vale para o painel inteiro (como injetar um botão em todos os formulários). O hook altera `$_GESTOR['pagina']` e enfileira o JavaScript necessário. Como ele roda em todas as telas, faça uma saída rápida (*early return*) logo no início quando não se aplicar ao módulo ou à opção atual.

### Uso de IA (`ia-provedores.php`)

Toda chamada de IA passa pela camada de provedores, que expõe dois pontos de interceptação — ideais para controlar cota, créditos, auditoria e métricas sem alterar quem faz a chamada:

| Namespace | Evento | Tipo | Quando dispara | Argumentos |
|---|---|---|---|---|
| `ia-provedores` | `pedido.autorizar` | filter | Antes de chamar o provedor | `''`, `$contexto` → devolva uma mensagem de texto para recusar o pedido |
| `ia-provedores` | `pedido.concluido` | action | Depois da resposta (tanto em sucesso quanto em falha) | `$dados` |

O array `$contexto` traz `tipo` (`texto` ou `imagem`), `provedor`, `modelo`, `recurso` e `referencia`. Já `$dados` contém tudo isso somado a `status` (`success` ou `error`), `tokens_entrada`, `tokens_saida` e `imagens`. Por segurança, nenhum dos dois recebe o conteúdo do prompt nem a chave da API.

Quem chama a camada informa `recurso` e `referencia` no pedido: o Assistente IA do editor envia `editor-html` e o módulo atual; o teste de conexão envia `teste-conexao`; recursos novos informam seus próprios identificadores.

Quando um pedido é recusado em `pedido.autorizar`, ele retorna ao chamador com `bloqueado` verdadeiro e a mensagem devolvida pelo hook. Se ocorrer uma exceção dentro do callback, o erro vai para o log e o pedido segue normalmente — se a sua regra exige barrar o pedido em caso de falha, trate a exceção dentro do próprio callback.

### Módulos específicos

| Namespace | Evento | Tipo | Argumentos |
|---|---|---|---|
| `admin-paginas` | `adicionar.banco`, `editar.banco`, `clonar.banco` | action | `$id`, array com `nome`, `caminho`, `tipo`, `modulo` (já escapados) |
| `dashboard` | `start` | action | — |
| `dashboard` | `site-toolbar.permissao-pagina` | filter | `true`, `$pagina` → define se pode mostrar a barra do Live Editor |
| `perfil-usuario` | `signup.start`, `signup.pos_banco`, `signup.end` | action | — |
| `perfil-usuario` | `signup.banco` | action | `$id_usuarios`, array com `nome`, `email`, `id`, `plano`, `domain` |
| `perfil-usuario` | `signup.email` | filter | `true`, `$id_usuarios`, dados do cadastro → `false` cancela o envio do e-mail |
| `perfil-usuario` | `signup.redirect` | filter | URL de destino, `$id_usuarios` |
| `admin-prompts-ia` | `padrao.update.where` | filter | cláusula WHERE |
| `publisher-pages` | `listar.publisher-select` | filter | lista de publishers do seletor |

### Perfis de usuário e módulos distribuídos

No namespace `usuarios-perfis`, os filtros permitem injetar e validar entradas virtuais no catálogo de permissões. Eles recebem as linhas do catálogo e um contexto com `acao` (`adicionar` ou `editar`), `perfil` (ID textual do perfil, quando disponível) e `linguagem`:

| Filtro | Campos esperados nas linhas |
|---|---|
| `grupos.listar` | `id`, `nome` |
| `modulos.listar` | `id`, `modulo_grupo_id`, `nome` |
| `operacoes.listar` | `id`, `modulo_id`, `nome` |
| `modulos.validar-gravacao` | `id` e, na edição, `nome` para o histórico |
| `operacoes.validar-gravacao` | `id`, `modulo_id` e, na edição, `nome` para o histórico |

Garanta que os mesmos IDs virtuais apareçam tanto na listagem quanto na validação de gravação. As seleções salvas ficam em `usuarios_perfis_modulos` e `usuarios_perfis_modulos_operacoes`. Em painéis distribuídos, use o ID devolvido por `modulo_distribuido_menu_item($slug)['id']` para evitar colisão com módulos locais, e monte o ID de operação virtual como `<id-do-módulo-local>:<slug-da-operação>`. O ticket assinado transporta apenas os slugs das operações do módulo solicitado.

Já o namespace `modulo-distribuido` controla menu, telas de fallback e resolução de ações delegadas:

| Filtro | Valor recebido e contexto |
|---|---|
| `menu.filtrar` | Itens do menu já autorizados e contexto com `perfil`. Retorne os itens que devem permanecer. |
| `fallback.renderizar` | Estado `login`, `sem-permissao` ou `indisponivel`. O contexto inclui `modulo`, `perfil`, `operador_local`, `delegado` e `motivo`. Retorne um estado válido ou `['html' => $html]` para exibir HTML próprio do projeto. |
| `operacao.resolver` | `false` por padrão. Recebe `modulo`, `opcao` e `metodo` para formulários delegados com várias ações. Retorne o slug da ação real ou `false` para recusar. |

Nos controladores, use `gestor_acesso($operacao, $modulo)` para aplicar o escopo delegado às operações internas. O roteador já valida a opção da página e a ação AJAX antes de chamar o controlador, enquanto formulários com múltiplos comandos podem resolver a ação específica via `operacao.resolver`.

### Bibliotecas e núcleo

| Namespace | Evento | Tipo | Valor filtrado / argumentos |
|---|---|---|---|
| `gestor` | `roteador.paginas` | filter | lista de páginas encontradas para a URL ([ciclo](request-lifecycle.md)) |
| `formulario` | `email.mensagem` | filter | corpo da mensagem; array com `form_id`, `language`, `origem` |
| `interface` | `formulario_campos.imagepickJS` | filter | JS do seletor de imagem |
| `html-editor` | `templates.load.where`, `html_editor_include.projectJS`, `html_editor_include.imagepickJS` | filter | WHERE dos templates; JS do projeto; JS do seletor de imagem |
| `ia` | `config`, `models.available`, `prompts.load.where`, `prompt.option` | filter | configuração; modelos; WHERE dos prompts; HTML da opção (`$prompt`) |
| `cron` | `<frequencia>` (`diario`, `minutario`…) | action | legado — prefira a chave `cron` do módulo ([recursos](resources.md)) |

Os filters de `ia`, `html-editor`, `interface` e `admin-prompts-ia` foram desenhados pensando em cenários multiusuário: permitem que um projeto restrinja a cláusula `WHERE` ao dono do registro.

## Pontos de atenção

- Não há API para registrar hooks via PHP em tempo de execução. Se um plugin precisa de um hook, ele deve declará-lo no JSON do seu módulo.
- A sincronização de módulos apaga hooks antigos pelo **ID do módulo**, sem considerar a origem (core ou plugin). Dois módulos com o mesmo ID sobrescrevem os hooks um do outro.
- Callbacks de hooks rodam dentro da requisição normal e compartilham as mesmas variáveis globais (`global $_GESTOR;` funciona normalmente).

## Veja também

- [Ciclo de uma requisição](request-lifecycle.md) e [biblioteca interface.php](../reference/libraries/interface.md).
- Skill `c2f-hooks-system`.

---
title: "Biblioteca interface.php"
label: "Interface de CRUD"
description: "O motor de CRUD dos módulos administrativos: ciclo iniciar/finalizar por opção, listagem Tailwind ou DataTables conforme o framework, formulários, validação, histórico, backups de campo, alertas e as variantes Tailwind dos componentes."
section: reference
order: 12
sources:
  - gestor/bibliotecas/interface.php
  - gestor/bibliotecas/seguranca.php
verified_at: 914c7b10
---

# Biblioteca `interface.php`

A `interface.php` é o **motor de CRUD** do painel. Um módulo administrativo não monta telas de listagem, edição e exclusão à mão: ele diz o que quer (tabela, colunas, campos, validações, botões), e a biblioteca desenha a tela a partir de componentes (`interface-listar`, `interface-formulario-edicao`…), grava histórico, trata os AJAX padrão e dispara os hooks.

Peça a biblioteca no JSON do módulo (`"bibliotecas": ["interface", …]`).

## O ciclo de um módulo

Todo controlador de módulo segue o mesmo esqueleto:

```php
function meu_modulo_start(){
    global $_GESTOR;
    gestor_incluir_bibliotecas();

    if($_GESTOR['ajax']){
        interface_ajax_iniciar();
        switch($_GESTOR['ajax-opcao']){ /* AJAX próprios do módulo */ }
        interface_ajax_finalizar();          // AJAX padrão: listar, histórico, backup, verificar-campo
    } else {
        meu_modulo_interfaces_padroes();     // preenche $_GESTOR['interface'][<opcao>]
        interface_iniciar();
        switch($_GESTOR['opcao']){
            case 'adicionar': meu_modulo_adicionar(); break;
            case 'editar':    meu_modulo_editar(); break;
        }
        interface_finalizar();
    }
}
```

- **`interface_iniciar()`** roda antes do código do módulo. Ele lê `$_GESTOR['opcao']` (e, se houver, `$_GESTOR['interface-opcao']`), chama o `interface_<opcao>_iniciar()` correspondente com os parâmetros de `$_GESTOR['interface'][<opcao>]['iniciar']` e liga as bandeiras que o módulo testa:
  - `$_GESTOR['adicionar-banco']` quando o formulário de inclusão foi enviado (`_gestor-adicionar`);
  - `$_GESTOR['atualizar-banco']` quando o de edição foi enviado (`_gestor-atualizar`);
  - `$_GESTOR['modulo-registro-id']` com o id do registro (`?id=` em GET, ou `_gestor-registro-id`). Sem id nas opções que precisam dele, redireciona para a raiz do módulo.
- **`interface_finalizar()`** roda depois. Chama o `interface_<opcao>_finalizar()` com `$_GESTOR['interface'][<opcao>]['finalizar']`, que **desenha a tela** em `$_GESTOR['pagina']`, e depois imprime o alerta pendente e renderiza os componentes marcados.
- Com `$_GESTOR['interface-nao-aplicar']`, os dois não fazem nada.

### Opções

| `opcao` / `interface-opcao` | O que o finalizador faz |
|---|---|
| `listar` | Tabela paginada (Tailwind; DataTables na variante clássica) com busca, ordenação, ações por linha e modal de exclusão |
| `adicionar`, `clonar` | Formulário de inclusão (`interface-formulario-inclusao`). `clonar` exige `id` e parte do registro existente |
| `editar` | Formulário de edição (`interface-formulario-edicao`, com variante Tailwind), metadados e histórico |
| `visualizar` | Tela somente leitura (`interface-formulario-visualizacao`) |
| `status` | Troca `status` do registro (`?id=…&status=A|I`), incrementa `versao`, registra no histórico |
| `excluir` | **Exclusão lógica**: `status='D'`, `versao+1`, histórico e redirecionamento |
| `config` | Tela de configuração do módulo, sem registro (`interface-formulario-configuracoes`) |
| `alteracoes`, `simples`, `adicionar-incomum`, `editar-incomum` | Só via `interface-opcao`: variações para telas que não seguem o CRUD padrão |

Os tratadores de cada opção:

| Opção | Início | Fim |
|---|---|---|
| `listar` | `interface_listar_iniciar()` (vazio) | `interface_listar_finalizar()` |
| `adicionar` | `interface_adicionar_iniciar()` | `interface_adicionar_finalizar()` |
| `clonar` | `interface_clonar_iniciar()` (aceita `forcarId`) | `interface_adicionar_finalizar()` |
| `editar` | `interface_editar_iniciar()` (aceita `forcarId`) | `interface_editar_finalizar()` |
| `visualizar` | `interface_visualizar_iniciar()` | `interface_visualizar_finalizar()` |
| `status` | `interface_status_iniciar()` (exige `id` e `status` em GET) | `interface_status_finalizar()` |
| `excluir` | `interface_excluir_iniciar()` (exige `id` em GET) | `interface_excluir_finalizar()` |
| `config` | `interface_config_iniciar()` | `interface_config_finalizar()` |
| `alteracoes` | `interface_alteracoes_iniciar()` (usa `modulo-registro-padrao-id` sem `id`) | `interface_alteracoes_finalizar()` |
| `simples` | `interface_simples_iniciar()` | `interface_simples_finalizar()` |
| `adicionar-incomum` | `interface_adicionar_incomum_iniciar()` | `interface_adicionar_incomum_finalizar()` |
| `editar-incomum` | `interface_editar_incomum_iniciar()` | `interface_editar_incomum_finalizar()` |

### Hooks disparados

Para o módulo `X` e a opção `O` (e também para a `interface-opcao`):
- `hook_do_action('X', 'O.pre-banco')` em todo POST, antes do código do módulo;
- `O.parametros` em GET, antes do finalizador;
- `O.pagina` em GET, depois do finalizador;
- `excluir.banco` (com o id) após a exclusão, e `status.banco` (com id e novo status) após a troca de status.

Veja a doc de hooks para registrar ouvintes.

## Parâmetros dos finalizadores

Os finalizadores de formulário (`adicionar`, `editar`, `visualizar`, `config`, `alteracoes`, `simples`, `*-incomum`) aceitam, conforme o caso:

| Parâmetro | Efeito |
|---|---|
| `formulario` | `['validacao' => [...], 'campos' => [...], 'opcao' => …]`: validação no cliente e campos gerados (abaixo) |
| `botoes` | Botões do cabeçalho: `[id => ['url','rotulo','tooltip','icon','cor', 'callback'?]]` |
| `botoes_rodape` | Botões extras ao pé do formulário, mesmo formato |
| `sem_botao_padrao` | Remove o botão de enviar padrão |
| `metaDados` | Lista `[['titulo' => …, 'dado' => …]]` exibida ao lado do formulário |
| `removerNaoAlterarId` / `removerBotaoEditar` | Tiram o "não alterar id" e o botão de edição |
| `variaveisTrocarDepois` | `['chave' => 'valor']` trocados como `#chave#` no fim da montagem |
| `campoTitulo` / `forcarSemID` | `visualizar`: campo usado no título, ou dispensa de registro |
| `banco`, `historico`, `callbackFunction` | `status`/`excluir`: outra tabela, sem histórico, e função chamada após a gravação |

Os formulários trocam automaticamente todos os `#form-…#` do HTML pelas variáveis do módulo cujo id contém `form` (`gestor_variaveis(['conjunto' => true, 'padrao' => 'form'])`).

## Listagem

```php
$_GESTOR['interface']['listar']['finalizar'] = Array(
    'banco' => Array(
        'nome' => 'paginas', 'id' => 'id', 'status' => 'status',
        'campos' => Array('nome', 'caminho', 'data_modificacao'),
        'where' => "language='".$_GESTOR['linguagem-codigo']."'",
    ),
    'tabela' => Array(
        'rodape' => true,
        'colunas' => Array(
            Array('id' => 'nome', 'nome' => 'Nome', 'ordenar' => 'asc'),
            Array('id' => 'data_modificacao', 'nome' => 'Modificação', 'formatar' => 'dataHora', 'nao_procurar' => true),
        ),
    ),
    'opcoes' => Array(
        'editar' => Array('url' => 'editar/', 'tooltip' => '…', 'icon' => 'edit', 'cor' => 'basic blue'),
        'excluir' => Array('opcao' => 'excluir', 'tooltip' => '…', 'icon' => 'trash', 'cor' => 'basic red'),
    ),
    'botoes' => Array( /* botão "Adicionar" etc. */ ),
);
```

- `interface_listar_finalizar()` desenha o layout `interface-listar` e o modal `interface-delecao-modal`, e inclui o DataTables. `interface_listar_tabela()` monta a primeira página no servidor e publica a configuração em `javascript-vars.interface.lista`. No componente `interface-delecao-modal-tailwind` personalizado, o botão de cancelar precisa de `data-c2f-modal-negar`: é nele que o foco começa. Sem esse atributo, o foco fica na caixa do diálogo e o botão não fecha o modal.
- A **coluna de ações é a primeira** e usa uma chave própria (`INTERFACE_COLUNA_ACOES`), para o id dos botões nunca vir de uma coluna formatada.
- Colunas: `ordenar` (`asc`/`desc`), `nao_ordenar`, `nao_procurar`, `nao_visivel`, `className` e `formatar` (veja *Formatação*).
- Registros com `status='D'` nunca aparecem. A página atual, o total e o tamanho da página ficam numa **variável de sessão por usuário** (`<modulo>-<opcao>-interface-<usuario>`), que as próximas chamadas AJAX usam.
- A paginação, a busca e a ordenação seguintes vêm por AJAX (`ajax-opcao=listar`) em `interface_ajax_listar()` → `interface_listar_ajax()`. A busca faz `UCASE(coluna) LIKE UCASE('%termo%')` em cada coluna pesquisável e em `columnsExtraSearch` (por padrão, `id`). Colunas, ordenação e colunas extras vêm **só da configuração guardada na sessão** pelo servidor; o `columns` enviado pelo DataTables serve apenas de índice, nome de coluna precisa ser um identificador simples (`interface_listar_coluna_segura()`) e o termo é escapado, com `%` e `_` tratados como texto.
- Na listagem clássica, a célula sai por `interface_listar_celula($coluna, $dado)`: o dado do registro é texto, e continua valendo como HTML só o que o módulo declara em `formatar` (`capsula`, `encapsular`, `rotulo`, `valor_senao_existe` e `troca`). A listagem Tailwind monta a célula por DOM.
- `interface_listar_where($banco)` monta o `WHERE` da listagem: sempre exclui `status='D'` e acrescenta, entre parênteses, o `where` da configuração. `interface_listar_contar($banco, $where)` conta os registros com esse filtro; a listagem usa os dois para o total e para o total filtrado devolvidos ao navegador.
- Quando a listagem filtra por idioma (`listLanguage` na URL), as ações de `excluir` e `status` passam por `interface_acao_where_idioma()`, que restringe a alteração a `language=<idioma>`. O idioma precisa ser o do painel, estar em `$_GESTOR['languages']` e a tabela precisa ter a coluna `language`; senão a ação responde HTTP 400 sem alterar nada.

### Registro de outro idioma

Em `editar` e `clonar`, o parâmetro `record_lang` abre um registro de outro idioma sem trocar o idioma do painel (`gestor_idioma_registro()` só aceita códigos de `$_GESTOR['languages']`). Nesse caso, `interface_idioma_registro_aviso()` coloca acima do formulário um aviso dizendo em que idioma o registro será salvo; os textos vêm das variáveis do módulo `interface` (`record-language-*`). Com o registro no idioma do painel, o aviso não aparece.

## Formulários

### Campos gerados (`formulario.campos`)

`interface_formulario_campos()` insere cada campo no marcador `<span>#<id>#</span>` da página, conforme o `tipo`:

| `tipo` | Gera |
|---|---|
| `select` | `<select>` Fomantic a partir de `tabela` (`nome`, `campo`, `id_numerico` ou `id`, `where`, `id_selecionado`/`valor_selecionado`) ou de `dados` (`[['texto','valor','icone'?]]`). Opções: `menu`, `procurar`, `limpar`, `multiple`, `fluid`, `disabled`, `placeholder` e ícones. Rótulo e valor das opções saem como texto: passe o dado cru |
| `imagepick` / `imagepick-hosts` | Seletor de imagem do gerenciador de arquivos (`id_arquivos`/`id_hosts_arquivos`) |
| `templates-hosts` | Seletor de template por `categoria_id` (`template_id`, `template_tipo` `gestor`/`hosts`) |

### Validação no navegador (`formulario.validacao`)

`interface_formulario_validacao()` publica regras para o validador do Fomantic/Tailwind. Cada item é `['regra', 'campo', 'label', 'identificador'?]`, e as regras são:
- `texto-obrigatorio` (3 a 255 caracteres) e `texto-obrigatorio-verificar-campo` (além disso, consulta se o valor já existe);
- `selecao-obrigatorio`, `nao-vazio`, `maior-ou-igual-a-zero`;
- `email`, `email-comparacao`, `email-comparacao-verificar-campo`;
- `senha`, `senha-comparacao`, `dominio`;
- `regexPermited` e `regexNecessary`, com `regrasExtra` para regex próprias.

`removerRegra` tira regras padrão.

### Validação no servidor

`interface_validacao_campos_obrigatorios(['campos' => [...], 'redirect' => …])` confere o `$_REQUEST` antes de gravar. Na primeira falha, grava um alerta e **redireciona** (para `redirect` ou recarrega a URL), encerrando a requisição.

| Regra | Confere |
|---|---|
| `texto-obrigatorio` | Tamanho entre `min` (padrão 3) e `max` (padrão 255), **em bytes** (`strlen`) |
| `selecao-obrigatorio` | Campo preenchido |
| `email-obrigatorio` | Regex própria de e-mail |

> [!WARNING]
> A regex de `email-obrigatorio` não aceita e-mails que **começam com número** (`^[^0-9]`), com **letras maiúsculas** (sem `/i`) ou com `+`, como `1ana@x.com`, `Ana@x.com` e `ana+loja@x.com`. E `texto-obrigatorio` conta bytes: `max` 255 aceita bem menos caracteres acentuados.

- `interface_verificar_campos(['campo', 'valor', 'language'?])` diz se já existe outro registro ativo com aquele valor. Na edição, ignora o próprio registro, e pode olhar outra tabela via `verificarCamposOutraTabela` no JSON do módulo. É o que o AJAX `verificar-campo` (`interface_ajax_verificar_campo()`) usa. O docblock da função descreve outros parâmetros; os reais são estes.

## Histórico

- `interface_historico_incluir(['alteracoes' => [['campo','alteracao','alteracao_txt','valor_antes','valor_depois','tabela','filtro']], …])` grava na tabela `historico` quem mudou o quê, ligado ao módulo e ao registro. Aceita `deletar` (conta a versão seguinte), `sem_id`, `versao`, `tabela` alternativa e ids manuais (`id_numerico_manual`, `id_usuarios_manual`, `id_hosts_manual`, `modulo_id`).
- `interface_historico(['id','modulo','pagina','sem_id'?])` desenha o histórico paginado na tela de edição. `interface_ajax_historico_mais_resultados()` traz as páginas seguintes.

Os CRUDs usam o par `banco_select_campos_antes_iniciar()`/`banco_select_campos_antes()` para saber o "antes" (veja [banco.php](banco.md)).

## Backups de campo

Para campos longos (HTML, CSS), cada versão pode ser guardada e restaurada:
- `interface_backup_campo_incluir(['campo','id_numerico','versao','valor','modulo'?,'maxCopias'?])` guarda a versão e apaga as mais antigas além de `maxCopias`;
- `interface_backup_campo_select([...])` desenha o dropdown de versões;
- `interface_ajax_backup_campo()` devolve o valor escolhido.

## Alertas

`interface_alerta(['msg' => …])` agenda uma mensagem para a tela. Com `redirect`, ela sobrevive ao próximo redirecionamento (fica na sessão). O `interface_finalizar()` chama `interface_alerta(['imprimir' => true])`, que publica o alerta em `javascript-vars.interface.alert` e inclui o `modal-alerta`.

## Formatação de dados

`interface_formatar_dado(['dado' => …, 'formato' => …])` é usada nas colunas `formatar` da listagem. Os formatos são:
- `data` e `dataHora`: `DD/MM/AAAA` e `DD/MM/AAAA HHhMM`;
- `dinheiroReais` e `dinheiroUSD`;
- `telefone`;
- `outraTabela`: troca o id pelo nome de outra tabela, via `interface_trocar_valor_outra_tabela()`;
- `outroConjunto` e `outroArray`: troca por um mapa (`interface_trocar_valor_outro_conjunto()` e `interface_trocar_valor_outro_array()`);
- `encapsular`: põe o dado dentro de um texto, via `interface_encapsular_valor()`.

`formato` também pode ser uma lista, aplicada em sequência, com `valor_senao_existe` e `valor_substituir_por_rotulo`.

As funções auxiliares de formatação:
- `interface_data_hora_from_datetime_to_text($dt, $formato = false)` usa por padrão o formato `D/ME/A HhMI` (`D`, `ME`, `A`, `H`, `MI` e `S` são trocados pelas partes da data);
- `interface_data_from_datetime_to_text($dt)` devolve `DD/MM/AAAA`;
- `interface_formatar_telefone($tel)` formata números brasileiros com e sem `+55` e o padrão norte-americano `+1`; o resto sai só com `+` na frente.

## Componentes e assets

- `interface_componentes_incluir(['componente' => [...]])` marca componentes (modais de carregamento, deleção e alerta…), e `interface_componentes()` os renderiza no fim da página, na variante certa.
- `interface_componente_variante($id)` devolve `<id>-tailwind` numa requisição **só Tailwind**; `interface_componente_canonico($id)` tira o sufixo. Assim o mesmo módulo serve Fomantic e Tailwind sem mudar código.
- `interface_assets_incluir()` inclui `interface/interface-tailwind.js` (Tailwind puro) ou `interface/interface.css` + `interface/interface.js` (Fomantic/híbrido).
- `interface_botoes_cabecalho()` e `interface_botoes_rodape()` desenham os botões a partir de `botoes`/`botoes_rodape`, pelo `interface_botoes_html($botoes)`. Em página só Tailwind saem `<a>`/`<button>` com utilities e ícone Lucide: `interface_botao_tailwind_classes($cor)` traduz a cor do Fomantic (`blue`, `green`, `red`, `basic …`) em um de quatro tons, e `interface_botao_tailwind_icone($icone)` traduz o nome do ícone (sem tradução, o botão fica só com o rótulo). O `excluir` leva a URL em `data-href` e abre o modal de deleção. As classes ficam no `<template data-c2f-botoes>` dos componentes `interface-formulario-*-tailwind`; classe nova no PHP precisa entrar lá, senão sai sem estilo. Incluir e editar têm variante Tailwind; a listagem ainda é Fomantic.
- `interface_modulo_variavel_valor(['variavel' => …])` lê um campo do registro atual do módulo (usado para compor o título "Nome - …").

## Segurança e defeitos conhecidos

**Excluir e status exigem o token CSRF.** Essas duas ações agem por GET (`?opcao=excluir&id=…`, `?opcao=status&status=I&id=…`), e a validação global de CSRF só cobre POST/PUT/PATCH/DELETE. Por isso `interface_excluir_iniciar()` e `interface_status_iniciar()` chamam `interface_acao_get_exigir_csrf()`, que exige o token da sessão na query (`_csrf_token`); sem ele, mostram um alerta e voltam à raiz do módulo sem alterar nada. Os links do painel já saem com o token: `interface_url_csrf($url)` nos botões renderizados pelo servidor e `window.interfaceUrlCsrf(url)` nos links montados pelo `interface.js`/`interface-v2.js`. Link de excluir ou status montado à mão num módulo precisa passar por uma das duas.

> [!WARNING]
> `interface_verificar_campos()` põe o **nome da coluna** no SQL protegido só por `banco_escape_field()`, que não impede expressões sem aspas. O valor também chega **escapado duas vezes** pelo AJAX `verificar-campo`, então valores com apóstrofo nunca batem.

Outros defeitos: `interface_editar_finalizar()` e `interface_alteracoes_finalizar()` passam `'id' => $id` ao histórico sem definir `$id` (*warning* de variável indefinida). Sem efeito no resultado, porque `interface_historico()` ignora esse parâmetro e filtra pelo `id_numerico` do registro atual.

## Veja também

- [Biblioteca gestor.php](gestor.md), [Biblioteca banco.php](banco.md), [Bibliotecas do Gestor](index.md)

## Funções (referência gerada)

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/interface.php` por `c2f docs:extract` — 65 funções. Não edite dentro deste bloco.

- `interface_data_hora_from_datetime_to_text(string $data_hora, string|false $format = false): string` — [linha 38](../../../../../gestor/bibliotecas/interface.php#L38)
  Converte data/hora do formato datetime (YYYY-MM-DD HH:MM:SS) para texto formatado.
  Parâmetros:
  - `$data_hora`: Data/hora no formato datetime (YYYY-MM-DD HH:MM:SS)
  - `$format`: Formato personalizado usando marcadores ou false para formato padrão
  Retorno: Data/hora formatada ou string vazia se não houver data
- `interface_data_from_datetime_to_text(string $data_hora): string` — [linha 91](../../../../../gestor/bibliotecas/interface.php#L91)
  Converte data do formato datetime (YYYY-MM-DD) para texto no formato brasileiro (DD/MM/YYYY).
  Parâmetros:
  - `$data_hora`: Data/hora no formato datetime (YYYY-MM-DD HH:MM:SS)
  Retorno: Data formatada (DD/MM/YYYY)
- `interface_trocar_valor_outra_tabela(array|false $params = false): string|array` — [linha 122](../../../../../gestor/bibliotecas/interface.php#L122)
  Busca e substitui valores de um campo usando referência de outra tabela.
  Parâmetros:
  - `$params`: Parâmetros da função:
  - `$params['tabela']`: ['where'] Condição WHERE adicional (opcional)
  - `$params['tabela2']`: Configuração de tabela secundária (opcional)
  - `$params['dado']`: Valor a ser buscado
  - `$params['encapsular']`: Template para encapsular resultado (opcional)
  Retorno: Valor trocado, array de valores (se camposExtras) ou resultado encapsulado
- `interface_trocar_valor_outro_conjunto(array|false $params = false): string` — [linha 260](../../../../../gestor/bibliotecas/interface.php#L260)
  Troca um valor por outro baseado em um conjunto de mapeamentos.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['dado']`: Dado que será verificado e potencialmente trocado.
  - `$params['conjunto']`: Conjunto de mapeamentos com estrutura [['alvo' => 'valor1', 'troca' => 'novoValor1'], ...].
  Retorno: O valor trocado se encontrado no conjunto, ou o dado original caso contrário.
- `interface_trocar_valor_outro_array(array|false $params = false): string` — [linha 296](../../../../../gestor/bibliotecas/interface.php#L296)
  Troca um valor por outro baseado em array de valores com campos específicos.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['dado']`: Dado que será verificado e potencialmente trocado.
  - `$params['valores']`: Array de valores onde cada elemento contém os campos de troca e alvo.
  - `$params['campo_troca']`: Nome do campo usado para comparação com o dado.
  - `$params['campo_alvo']`: Nome do campo cujo valor será retornado em caso de correspondência.
  Retorno: O valor do campo alvo se encontrado, ou o dado original caso contrário.
- `interface_encapsular_valor(array|false $params = false): string` — [linha 331](../../../../../gestor/bibliotecas/interface.php#L331)
  Encapsula um valor dentro de uma cápsula de texto.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['dado']`: Dado que será verificado e potencialmente trocado.
  - `$params['capsula']`: Cápsula de texto onde a variável será substituída.
  - `$params['variavel']`: Variável dentro da cápsula que será substituída pelo dado.
  Retorno: O valor encapsulado se encontrado, ou o dado original caso contrário.
- `interface_formatar_telefone(string $telefone): string` — [linha 356](../../../../../gestor/bibliotecas/interface.php#L356)
  Formata um número de telefone para exibição.
  Parâmetros:
  - `$telefone`: Número de telefone (pode conter +, espaços, hífens, parênteses).
  Retorno: Telefone formatado ou valor original se não for possível formatar.
- `interface_formatar_dado(array|false $params = false): string` — [linha 437](../../../../../gestor/bibliotecas/interface.php#L437)
  Formata um dado de acordo com o formato especificado.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['dado']`: Dado que será formatado.
  - `$params['formato']`: ['valor_senao_existe'] Valor a retornar quando dado está vazio.
  Retorno: O dado formatado de acordo com as especificações, ou valor padrão se dado estiver vazio.
- `interface_alerta(array|false $params = false): void|string` — [linha 548](../../../../../gestor/bibliotecas/interface.php#L548)
  Gerencia alertas de mensagens para o usuário na interface.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['msg']`: Mensagem a ser exibida como alerta.
  - `$params['redirect']`: Se true, salva o alerta na sessão para exibição após redirecionamento.
  - `$params['imprimir']`: Se true, imprime o HTML do alerta na tela.
  Retorno: Retorna HTML do alerta se $imprimir for true, caso contrário não retorna nada.
- `interface_historico_incluir(array|false $params = false): void` — [linha 639](../../../../../gestor/bibliotecas/interface.php#L639)
  Inclui registros no histórico de alterações do sistema.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['alteracoes']`: []['tabela'] Tabela para conversão de IDs em nomes textuais.
  - `$params['deletar']`: Se true, incrementa versão para registro de deleção.
  - `$params['id_numerico_manual']`: ID numérico manual do registro.
  - `$params['id_usuarios_manual']`: ID do usuário manual.
  - `$params['id_hosts_manual']`: ID do host manual.
  - `$params['modulo_id']`: ID do módulo a vincular manualmente.
  - `$params['sem_id']`: ['versao'] Versão manual do registro quando sem_id está definido.
  - `$params['tabela']`: ['id'] Se true, usa campo id ao invés de id_numerico.
- `interface_historico(array|false $params = false): void` — [linha 766](../../../../../gestor/bibliotecas/interface.php#L766)
  Exibe o histórico de alterações de um registro do sistema.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['id']`: Identificador do registro a consultar o histórico.
  - `$params['modulo']`: Identificador do módulo do registro.
  - `$params['pagina']`: Página onde o histórico será implementado.
  - `$params['sem_id']`: Se true, não filtra por ID no histórico.
  - `$params['moduloVars']`: ['historico']['moduloIdExtra'] Módulo ID extra para trocar labels.
  Retorno: Exibe o HTML do histórico diretamente.
- `interface_assets_incluir(): void` — [linha 1191](../../../../../gestor/bibliotecas/interface.php#L1191)
  Enfileira o runtime da interface administrativa adequado ao framework da requisição (req-118).
- `interface_componente_variante(string $id, string|null $modo = null): string` — [linha 1235](../../../../../gestor/bibliotecas/interface.php#L1235)
  Devolve o id da variante Tailwind de um componente quando a requisição é Tailwind pura.
  Parâmetros:
  - `$id`: Id canônico do componente.
  - `$modo`: Modo resolvido; quando omitido, usa o da requisição corrente.
  Retorno: Id a carregar.
- `interface_componente_canonico(string $id): string` — [linha 1256](../../../../../gestor/bibliotecas/interface.php#L1256)
  Reduz o id de um componente à sua forma canônica (sem o sufixo de variante).
  Parâmetros:
  - `$id`: Id possivelmente sufixado.
  Retorno: Id canônico.
- `interface_status_selo(string $status): string` — [linha 1270](../../../../../gestor/bibliotecas/interface.php#L1270)
  Selo de status (ativo/inativo) dos metadados da tela de edição (req-219).
  Parâmetros:
  - `$status`: 'A' (ativo) ou 'I' (inativo); outro valor devolve string vazia.
  Retorno: HTML do selo.
- `interface_componentes_incluir(array|false $params = false): void` — [linha 1294](../../../../../gestor/bibliotecas/interface.php#L1294)
  Marca componentes para inclusão na interface.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['componente']`: Componente ou array de componentes a incluir
- `interface_componentes(array|false $params = false): void` — [linha 1336](../../../../../gestor/bibliotecas/interface.php#L1336)
  Renderiza componentes marcados para inclusão na interface.
  Parâmetros:
  - `$params`: Parâmetros da função (não utilizado).
- `interface_formulario_campos(array|false $params = false): void` — [linha 1445](../../../../../gestor/bibliotecas/interface.php#L1445)
  Gera campos de formulário dinamicamente para a interface.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['pagina']`: Página onde será incluído o campo (opcional).
  - `$params['campos']`: Array de configurações de campos a serem gerados.
- `interface_formulario_validacao(array|false $params = false): void` — [linha 2311](../../../../../gestor/bibliotecas/interface.php#L2311)
  Configura validações de formulário usando Semantic UI.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['pagina']`: Página onde aplicar a validação (opcional).
  - `$params['campos']`: Array de campos com suas regras de validação.
- `interface_validacao_campos_obrigatorios(array|false $params = false): void` — [linha 2779](../../../../../gestor/bibliotecas/interface.php#L2779)
  Valida campos obrigatórios server-side.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['redirect']`: URL de redirecionamento em caso de erro (opcional).
  - `$params['campos']`: Array de campos a validar com suas regras
- `interface_modulo_variavel_valor(array|false $params = false): mixed` — [linha 2880](../../../../../gestor/bibliotecas/interface.php#L2880)
  Obtém valor de variável do registro atual do módulo.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['variavel']`: Nome da variável/campo a obter (obrigatório).
  Retorno: Valor da variável solicitada.
- `interface_backup_campo_incluir(array|false $params = false): void` — [linha 2965](../../../../../gestor/bibliotecas/interface.php#L2965)
  Registra backup de campo no banco de dados.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['campo']`: Nome do campo a fazer backup (obrigatório).
  - `$params['id_numerico']`: ID numérico do registro (obrigatório).
  - `$params['versao']`: Número da versão do backup (obrigatório).
  - `$params['valor']`: Valor do campo a ser guardado (obrigatório).
  - `$params['modulo']`: Nome do módulo (opcional, usa módulo atual se não fornecido).
  - `$params['maxCopias']`: Máximo de cópias a manter (opcional, padrão 20).
- `interface_backup_campo_select(array|false $params = false): void` — [linha 3057](../../../../../gestor/bibliotecas/interface.php#L3057)
  Renderiza dropdown de seleção de versões de backup de um campo.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['campo']`: Nome do campo no banco de dados (obrigatório).
  - `$params['campo_form']`: Nome do campo no formulário (opcional, usa 'campo' se não fornecido).
  - `$params['callback']`: Nome do evento callback JavaScript para sucesso (obrigatório).
  - `$params['id_numerico']`: Identificador numérico do registro (obrigatório).
  - `$params['modulo']`: Nome do módulo (opcional, usa módulo atual se não fornecido).
  Retorno: Renderiza HTML do dropdown diretamente.
- `interface_verificar_campos(array|false $params = false): array` — [linha 3180](../../../../../gestor/bibliotecas/interface.php#L3180)
  Verifica alterações em campos comparando valores atuais com valores anteriores.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['campos']`: Lista de campos a verificar (obrigatório).
  - `$params['valores_atuais']`: Valores atuais dos campos (obrigatório).
  - `$params['valores_anteriores']`: Valores anteriores dos campos para comparação (obrigatório).
  Retorno: Lista de campos que foram alterados.
- `interface_botoes_cabecalho(array|false $params = false): void` — [linha 3247](../../../../../gestor/bibliotecas/interface.php#L3247)
  Renderiza botões de ação no cabeçalho da interface administrativa.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['botoes']`: Array de botões a renderizar (obrigatório).
  Retorno: Renderiza HTML dos botões diretamente.
- `interface_botoes_rodape(array|false $params = false): string` — [linha 3266](../../../../../gestor/bibliotecas/interface.php#L3266)
  Renderiza botões de ação no rodapé da interface administrativa.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['botoes_rodape']`: Array de botões a renderizar no rodapé (obrigatório).
  Retorno: HTML dos botões do rodapé.
- `interface_botoes_html(array $botoes): string` — [linha 3285](../../../../../gestor/bibliotecas/interface.php#L3285)
  Monta o HTML de um conjunto de botões (cabeçalho ou rodapé), no framework CSS da página.
  Parâmetros:
  - `$botoes`: Botões por id: cor, icon, icon2, rotulo, tooltip, url, callback, target.
  Retorno: HTML dos botões.
- `interface_botao_tailwind_classes(string $cor): string` — [linha 3355](../../../../../gestor/bibliotecas/interface.php#L3355)
  Classes Tailwind de um botão a partir da cor do Fomantic declarada no módulo (`blue`, `basic red`…).
  Parâmetros:
  - `$cor`: Cor no vocabulário do Fomantic.
  Retorno: Classes Tailwind.
- `interface_botao_tailwind_icone(string $icone): string` — [linha 3377](../../../../../gestor/bibliotecas/interface.php#L3377)
  Traduz o nome de ícone do Fomantic para o equivalente do Lucide (carregado pelo layout Tailwind).
  Parâmetros:
  - `$icone`: Nome do ícone no Fomantic.
  Retorno: Nome no Lucide ou ''.
- `interface_ajax_backup_campo(array|false $params = false): void` — [linha 3466](../../../../../gestor/bibliotecas/interface.php#L3466)
  Processa requisição AJAX para restaurar backup de campo.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['campo']`: Nome do campo (via $_REQUEST ou parâmetro).
  - `$params['id_numerico']`: ID numérico do registro (via $_REQUEST ou parâmetro).
  - `$params['modulo']`: Nome do módulo (opcional, usa módulo atual se não fornecido).
  Retorno: Define $_GESTOR['ajax-json'] com o valor do campo.
- `interface_ajax_historico_mais_resultados(): void` — [linha 3576](../../../../../gestor/bibliotecas/interface.php#L3576)
  Processa requisição AJAX para carregar mais resultados do histórico.
  Retorno: Define $_GESTOR['ajax-json'] com a próxima página do histórico.
- `interface_ajax_listar(): void` — [linha 3603](../../../../../gestor/bibliotecas/interface.php#L3603)
  Processa requisição AJAX para listagem dinâmica de registros.
  Retorno: Define $_GESTOR['ajax-json'] com o HTML da listagem atualizada.
- `interface_ajax_verificar_campo(): void` — [linha 3622](../../../../../gestor/bibliotecas/interface.php#L3622)
  Processa requisição AJAX para verificar existência de valor em campo.
  Retorno: Define $_GESTOR['ajax-json'] indicando se campo existe (true/false).
- `interface_acao_get_exigir_csrf()` — [linha 3668](../../../../../gestor/bibliotecas/interface.php#L3668)
  req-189 (A2): excluir e status agem por GET (`?opcao=excluir&id=…`), e a validação global de CSRF só cobre POST/PUT/PATCH/DELETE. Com o cookie `SameSite=Lax`, um link aberto por um administrador logado bastava para excluir ou desativar registros. Essas ações passam a exigir o token da sessão na query (`_csrf_token`); os links do painel já saem com ele (`interface_url_csrf()` e `window.interfaceUrlCsrf`). Sem o token: alerta e volta à raiz do módulo, sem alterar nada.
- `interface_url_csrf(string $url): string` — [linha 3684](../../../../../gestor/bibliotecas/interface.php#L3684)
  Acrescenta o token CSRF da sessão a links de `opcao=excluir`/`opcao=status` (req-189, A2).
- `interface_excluir_iniciar($params = false)` — [linha 3691](../../../../../gestor/bibliotecas/interface.php#L3691)
- `interface_excluir_finalizar(array|false $params = false): void` — [linha 3723](../../../../../gestor/bibliotecas/interface.php#L3723)
  Finaliza a interface de exclusão de registro (exclusão lógica).
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['banco']`: Dados da tabela customizada (nome, id, status, where).
  - `$params['historico']`: Se false, desativa inclusão no histórico (padrão: ativa).
  - `$params['callbackFunction']`: Função callback a executar após exclusão.
  Retorno: Executa exclusão e redireciona para listagem.
- `interface_status_iniciar(array|false $params = false): void` — [linha 3839](../../../../../gestor/bibliotecas/interface.php#L3839)
  Inicializa a interface de alteração de status de registro.
  Parâmetros:
  - `$params`: Parâmetros da função (não utilizado nesta função).
  Retorno: Prepara $_GESTOR para alteração de status ou redireciona.
- `interface_status_finalizar(array|false $params = false): void` — [linha 3875](../../../../../gestor/bibliotecas/interface.php#L3875)
  Finaliza a interface de alteração de status de registro.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['banco']`: Dados da tabela customizada (nome, id, status, where).
  - `$params['historico']`: Se false, desativa inclusão no histórico (padrão: ativa).
  - `$params['callbackFunction']`: Função callback a executar após alteração.
  Retorno: Executa alteração de status e redireciona para listagem.
- `interface_adicionar_iniciar($params = false)` — [linha 3967](../../../../../gestor/bibliotecas/interface.php#L3967)
- `interface_clonar_iniciar($params = false)` — [linha 3977](../../../../../gestor/bibliotecas/interface.php#L3977)
- `interface_adicionar_finalizar($params = false)` — [linha 4005](../../../../../gestor/bibliotecas/interface.php#L4005)
- `interface_adicionar_incomum_iniciar($params = false)` — [linha 4123](../../../../../gestor/bibliotecas/interface.php#L4123)
- `interface_adicionar_incomum_finalizar($params = false)` — [linha 4133](../../../../../gestor/bibliotecas/interface.php#L4133)
- `interface_editar_incomum_iniciar($params = false)` — [linha 4230](../../../../../gestor/bibliotecas/interface.php#L4230)
- `interface_editar_incomum_finalizar($params = false)` — [linha 4262](../../../../../gestor/bibliotecas/interface.php#L4262)
- `interface_editar_iniciar($params = false)` — [linha 4429](../../../../../gestor/bibliotecas/interface.php#L4429)
- `interface_editar_finalizar($params = false)` — [linha 4461](../../../../../gestor/bibliotecas/interface.php#L4461)
- `interface_visualizar_iniciar($params = false)` — [linha 4647](../../../../../gestor/bibliotecas/interface.php#L4647)
- `interface_visualizar_finalizar($params = false)` — [linha 4675](../../../../../gestor/bibliotecas/interface.php#L4675)
- `interface_config_iniciar($params = false)` — [linha 4797](../../../../../gestor/bibliotecas/interface.php#L4797)
- `interface_config_finalizar($params = false)` — [linha 4811](../../../../../gestor/bibliotecas/interface.php#L4811)
- `interface_alteracoes_iniciar($params = false)` — [linha 4921](../../../../../gestor/bibliotecas/interface.php#L4921)
- `interface_alteracoes_finalizar($params = false)` — [linha 4947](../../../../../gestor/bibliotecas/interface.php#L4947)
- `interface_simples_iniciar($params = false)` — [linha 5113](../../../../../gestor/bibliotecas/interface.php#L5113)
- `interface_simples_finalizar($params = false)` — [linha 5127](../../../../../gestor/bibliotecas/interface.php#L5127)
- `interface_listar_coluna_segura(string $coluna): bool` — [linha 5229](../../../../../gestor/bibliotecas/interface.php#L5229)
  Nome de coluna aceito em ORDER BY/WHERE da listagem: identificador simples (`nome`, `t.nome`), nunca a coluna de ações nem expressão. req-189 (A1).
- `interface_listar_ajax($params = false)` — [linha 5234](../../../../../gestor/bibliotecas/interface.php#L5234)
- `interface_listar_celula(array $coluna, mixed $dado): string` — [linha 5415](../../../../../gestor/bibliotecas/interface.php#L5415)
- `interface_select_texto(mixed $texto): string` — [linha 1470](../../../../../gestor/bibliotecas/interface.php#L1470)
- `interface_listar_tabela($params = false)` — [linha 5408](../../../../../gestor/bibliotecas/interface.php#L5408)
- `interface_listar_iniciar($params = false)` — [linha 5713](../../../../../gestor/bibliotecas/interface.php#L5713)
- `interface_listar_finalizar($params = false)` — [linha 5720](../../../../../gestor/bibliotecas/interface.php#L5720)
- `interface_ajax_iniciar($params = false)` — [linha 5820](../../../../../gestor/bibliotecas/interface.php#L5820)
- `interface_ajax_finalizar($params = false)` — [linha 5827](../../../../../gestor/bibliotecas/interface.php#L5827)
- `interface_iniciar($params = false)` — [linha 5860](../../../../../gestor/bibliotecas/interface.php#L5860)
- `interface_finalizar($params = false)` — [linha 5927](../../../../../gestor/bibliotecas/interface.php#L5927)

<!-- c2f:extract:end -->

## Listagem e estado no painel Tailwind

A listagem Tailwind delega a interface-listar-tailwind.php e ao seu script, com paginação e ordenação no servidor, sem DataTables. A variante clássica mantém DataTables. interface_status_selo aceita A/I e retorna selo ativo/inativo em Tailwind; outros valores devolvem vazio. Formulários e visualização usam variantes de componentes conforme o framework efetivo. Veja [Interface administrativa](../../concepts/admin-interface.md).

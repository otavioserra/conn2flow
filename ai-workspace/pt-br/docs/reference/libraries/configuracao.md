---
title: "Biblioteca configuracao.php"
label: "Configuração de variáveis"
description: "O editor de variáveis de texto de um módulo (tela e gravação) usado pelos módulos variables e modulos, e o legado de variáveis por host."
section: reference
order: 300
sources:
  - gestor/bibliotecas/configuracao.php
  - gestor/assets/configuracao/configuracao.js
  - gestor/modulos/variables/variables.php
  - gestor/modulos/modulos/modulos.php
verified_at: f97cabd5
---

# Biblioteca `configuracao.php`

Monta e grava o **editor das variáveis de texto de um módulo** (a tabela `variaveis`, lida por `gestor_variaveis()`): a tela em que cada variável aparece com um campo conforme o tipo, e a gravação das mudanças. É o que os módulos `variables` e `modulos` mostram na edição de um registro.

## Tela: `configuracao_administracao()`

```php
gestor_incluir_biblioteca('configuracao');
configuracao_administracao([
    'modulo' => $id,                                  // módulo cujas variáveis serão editadas
    'linguagemCodigo' => $_GESTOR['linguagem-codigo'],
    'marcador' => '<!-- configuracao-administracao -->',
]);
```

Lê as variáveis do módulo e do idioma, monta os componentes `configuracao-widget` e `configuracao-campos` e troca o `marcador` em `$_GESTOR['pagina']` pelo editor. Os tipos de campo ficam em `$_GESTOR['biblioteca-configuracao']['camposTipos']`: `string`, `text`, `bool`, `number`, `quantidade`, `dinheiro`, `css`, `js`, `html`, `editor-texto`, `datas-multiplas`, `data` e `data-hora`. O tipo antigo `tinymce` é lido como `editor-texto` (`configuracao_campo_tipo()`).

## Gravação: `configuracao_administracao_salvar()`

```php
configuracao_administracao_salvar([
    'modulo' => $id,
    'linguagemCodigo' => $_GESTOR['linguagem-codigo'],
    'tabela' => $modulo['tabela'],   // para subir a versão do registro e gravar o histórico
]);
```

A função devolve `['ok' => bool, 'motivo' => string]` e aceita ainda `requisicao` (padrão `$_REQUEST`) e `alertar` (padrão `true`, mostra o aviso de recusa na tela seguinte).

Antes de qualquer escrita, `configuracao_post_integro()` confere os campos de controle que a tela envia:

| Campo | Posição no formulário | Conteúdo |
| --- | --- | --- |
| `variaveis-ids` | início | `id_variaveis` das variáveis mostradas na tela |
| `variaveis-excluidas` | início | ids que o usuário excluiu nela (preenchido pelo `configuracao.js`) |
| `variaveis-total` | perto do fim | quantidade de índices `N` do formulário |
| `variaveis-sentinela` | fim | `1`; o primeiro a sumir quando o PHP corta o POST |

A gravação é **recusada inteira**, sem alterar nada, quando o sentinela ou o total faltam, quando as listas de ids faltam ou são inválidas, quando há `ref-N` com índice igual ou maior que o total, quando uma variável mostrada não chega nem está entre as excluídas (ou chega e também está nelas), ou quando `modulo` ou `linguagemCodigo` não são identificadores simples. A recusa mostra a mensagem `save-refused-incomplete-post` (módulo `configuracao`) e é registrada no log. Um formulário antigo, sem os campos de controle, também é recusado: recarregue a tela antes de salvar.

Com o formulário íntegro, ele é comparado com o banco (para cada índice `ref-N`, `id-N`, `grupo-N`, `descricao-N`, `tipo-N` e `valor-N`):
- variável existente com mudança: atualiza, e marca `user_modified=1` (o deploy passa a preservar o valor, veja [recursos](../../concepts/resources.md));
- variável nova (com `id`): insere;
- **exclusão só quando declarada pela tela**: é apagada a variável que está em `variaveis-ids` e em `variaveis-excluidas`. A simples ausência não apaga, então uma variável criada depois de a tela ser aberta continua no banco;
- se algo mudou, incrementa a versão do registro do módulo e grava `module-variables` no histórico.

Se uma escrita falhar, o motivo devolvido é `gravacao` e as escritas anteriores permanecem: chame a função dentro de uma transação e desfaça.

> [!WARNING]
> Módulos com muitas variáveis podem não salvar com o `max_input_vars` padrão do PHP (`1000`). Cada variável mostrada envia até 2 campos (`ref-N` e `valor-N`), e cada variável editada ou incluída na tela envia até 6, além dos campos de controle; na prática o limite chega com pouco menos de 500 variáveis. A recusa é clara e nada se perde, mas é preciso aumentar `max_input_vars` no servidor.

`configuracao_administracao_salvar()` e `configuracao_administracao()` escapam `modulo` e `linguagemCodigo` dentro da própria função. Os auxiliares da conferência são `configuracao_lista_ids()` (lê as listas de ids), `configuracao_variaveis_removidas()` (decide o que excluir) e `configuracao_identificador_valido()` (exige identificadores simples na gravação).

## Legado de hosts

`configuracao_hosts_variaveis()` (sobrepõe às variáveis do módulo os valores de `hosts_variaveis`) e `configuracao_hosts_salvar()` são do modo multi-host. A tabela `hosts_variaveis` não existe nas instalações atuais e `$_GESTOR['host-id']` nunca é definido ([host.php](host.md)); `configuracao_hosts_salvar()` não tem chamadores e `configuracao_hosts_variaveis()` só é chamada pela [comunicacao.php](comunicacao.md) num ramo que também depende de host.

A tela esconde partes com a [html.php](html.md) (`html_adicionar_classe(... 'escondido')`).

## Funções

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/configuracao.php` por `c2f docs:extract` — 9 funções. Não edite dentro deste bloco.

- `configuracao_campo_tipo(string $tipo): string` — [linha 52](../../../../../gestor/bibliotecas/configuracao.php#L52)
  Normaliza o tipo de um campo de configuração (req-144 / BATCH-147).
  Parâmetros:
  - `$tipo`: Tipo gravado no banco.
  Retorno: Tipo canônico.
- `configuracao_lista_ids(mixed $valor): array|false` — [linha 64](../../../../../gestor/bibliotecas/configuracao.php#L64)
  BL-022: lê uma lista de id_variaveis separados por vírgula ('' = lista vazia).
  Retorno: Ids (int) sem repetição, ou false quando o valor não é uma lista de ids.
- `configuracao_post_integro(array $requisicao, bool $exigirIds = true): array{ok:bool,motivo:string}` — [linha 90](../../../../../gestor/bibliotecas/configuracao.php#L90)
  BL-022: o POST do widget de variáveis chegou inteiro?
  Parâmetros:
  - `$requisicao`: Normalmente $_POST/$_REQUEST.
  - `$exigirIds`: Exigir a lista do início. Só a gravação por host, que nunca exclui, dispensa.
- `configuracao_variaveis_removidas(array $idsAntes, array $requisicao): array` — [linha 145](../../../../../gestor/bibliotecas/configuracao.php#L145)
  BL-022: quais variáveis existentes o usuário excluiu no widget. A exclusão é declarada em `variaveis-excluidas`, nunca deduzida da ausência: uma variável criada depois de a tela abrir (atualização do sistema, outro usuário) não vem no POST e continua no banco. Só vale com POST íntegro (configuracao_post_integro); a função não decide isso.
  Parâmetros:
  - `$idsAntes`: Valores de id_variaveis existentes no banco.
  - `$requisicao`: POST.
  Retorno: Ids (int) a excluir.
- `configuracao_identificador_valido(mixed $valor): bool` — [linha 160](../../../../../gestor/bibliotecas/configuracao.php#L160)
  BL-022: `modulo` e `linguagemCodigo` entram no SQL; só aceita identificadores simples.
- `configuracao_administracao_salvar(array|false $params = false): array{ok:bool,motivo:string}` — [linha 186](../../../../../gestor/bibliotecas/configuracao.php#L186)
  Salva as configurações de administração de um módulo.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (obrigatório).
  - `$params['tabela']`: Definições da tabela onde será atualizado o histórico (obrigatório).
  - `$params['requisicao']`: Dados do POST (opcional; padrão $_REQUEST).
  - `$params['alertar']`: Mostrar o alerta de recusa na próxima tela (opcional; padrão true).
  Retorno: BL-022: ok=false quando a gravação foi recusada sem alterar nada. Motivo `gravacao`: uma escrita falhou
- `configuracao_administracao(array|false $params = false): void` — [linha 407](../../../../../gestor/bibliotecas/configuracao.php#L407)
  Exibe o widget de administração de configurações de um módulo.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['marcador']`: Marcador textual onde será incluído o widget (obrigatório).
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (obrigatório).
- `configuracao_hosts_salvar(array|false $params = false): array` — [linha 717](../../../../../gestor/bibliotecas/configuracao.php#L717)
  Salva as configurações de hosts para variáveis de um módulo.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (obrigatório).
  - `$params['tabela']`: Definições da tabela onde será atualizado o histórico (obrigatório).
  - `$params['grupos']`: Grupos alvos para filtrar as variáveis (opcional).
  - `$params['plugin']`: Identificador do plugin relacionado (opcional).
  Retorno: Array de retorno com informações do processamento.
- `configuracao_hosts_variaveis(array|false $params = false): array` — [linha 1023](../../../../../gestor/bibliotecas/configuracao.php#L1023)
  Retorna as variáveis de configuração de um módulo para um host específico.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['modulo']`: Módulo alvo para filtrar as variáveis (obrigatório).
  - `$params['linguagemCodigo']`: Linguagem das variáveis (opcional, usa padrão do sistema).
  - `$params['grupos']`: Grupos alvos para filtrar as variáveis (opcional).
  - `$params['id_hosts']`: Identificador do host alvo (opcional, usa host atual).
  Retorno: Array de variáveis de configuração com valores mesclados do host.

<!-- c2f:extract:end -->

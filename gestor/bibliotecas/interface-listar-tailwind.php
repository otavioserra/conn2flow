<?php

/** Listagem Tailwind (req-220). banco.listar_idiomas opta pelo filtro em tabelas com a coluna language. */
function interface_listar_tailwind_configurar($params, $anterior = Array()){
    global $_GESTOR;
    $banco = $params['banco'];
    $idiomas = array_values(array_unique(array_filter($_GESTOR['languages'] ?? Array())));
    $filtrarIdioma = !empty($banco['listar_idiomas']) && count($idiomas) > 1;
    if($filtrarIdioma){
        $banco['campos'] = array_values(array_unique(array_merge($banco['campos'], Array('language'))));
        if(!in_array('language', array_column($params['tabela']['colunas'], 'id'), true)){
            $params['tabela']['colunas'][] = Array(
                'id' => 'language', 'nome' => gestor_variaveis(Array('modulo' => 'interface', 'id' => 'list-tailwind-language')),
                'nao_ordenar' => true, 'nao_procurar' => true,
            );
        }
    } elseif(!empty($banco['listar_idiomas'])){
        $where = $banco['where'] ?? '';
        $banco['where'] = "language='".banco_escape_field($_GESTOR['linguagem-codigo'])."'"
            .($where !== '' ? ' AND ('.$where.')' : '');
    }
    $columns = Array(Array('data' => INTERFACE_COLUNA_ACOES, 'orderable' => false, 'searchable' => false));
    $order = Array();
    $orderBanco = Array();
    foreach($params['tabela']['colunas'] as $coluna){
        $columns[] = Array(
            'data' => $coluna['id'], 'name' => $coluna['nome'],
            'orderable' => !isset($coluna['nao_ordenar']) && interface_listar_coluna_segura($coluna['id']),
            'searchable' => !isset($coluna['nao_procurar']),
            'visible' => !isset($coluna['nao_visivel']),
            // Apenas HTML produzido por um formatador declarado no servidor pode ser interpretado.
            'html' => isset($coluna['formatar']) && is_array($coluna['formatar']),
            'htmlIdioma' => $filtrarIdioma && !empty($coluna['link_idioma_registro']),
        );
        if(isset($coluna['ordenar']) && end($columns)['orderable']){
            $dir = $coluna['ordenar'] === 'asc' ? 'asc' : 'desc';
            $order[] = Array(count($columns) - 1, $dir);
            $orderBanco[] = $coluna['id'].' '.$dir;
        }
    }
    if(!$order){
        foreach($columns as $i => $coluna){
            if($coluna['orderable']){
                $order[] = Array($i, 'asc');
                $orderBanco[] = $coluna['data'].' asc';
                break;
            }
        }
    }
    $banco['order'] = $orderBanco ? ' ORDER BY '.implode(',', $orderBanco) : '';
    return Array(
        'banco' => $banco, 'tabela' => $params['tabela'], 'columns' => $columns,
        'columnsExtraSearch' => Array($banco['id']), 'order' => $order,
        'totalRegistros' => 0, 'registroInicial' => max(0, (int)($anterior['registroInicial'] ?? 0)),
        'registrosPorPagina' => in_array((int)($anterior['registrosPorPagina'] ?? 25), Array(10,25,50,100), true)
            ? (int)($anterior['registrosPorPagina'] ?? 25) : 25,
        'tailwind' => true, 'filtrarIdioma' => $filtrarIdioma, 'idiomas' => $filtrarIdioma ? $idiomas : Array(),
    );
}

function interface_listar_tailwind_finalizar($params){
    global $_GESTOR;
    $chave = $_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-interface-'.($_GESTOR['usuario-id'] ?? '');
    $interface = interface_listar_tailwind_configurar($params, gestor_sessao_variavel($chave) ?: Array());
    $banco = $interface['banco'];
    gestor_sessao_variavel($chave, $interface);
    $opcoes = $params['opcoes'] ?? Array();
    foreach($opcoes as &$opcao) $opcao['lucide'] = interface_botao_tailwind_icone($opcao['icon'] ?? '');
    unset($opcao);
    $_GESTOR['javascript-vars']['interface']['lista'] = Array(
        'url' => rtrim($_GESTOR['caminho-total'] ?? '', '/').'/',
        'id' => $banco['id'], 'acoesId' => INTERFACE_COLUNA_ACOES, 'status' => $banco['status'] ?? false,
        'columns' => $interface['columns'], 'order' => $interface['order'],
        'pageLength' => $interface['registrosPorPagina'], 'displayStart' => $interface['registroInicial'],
        'opcoes' => $opcoes, 'idiomas' => $interface['idiomas'],
    );
    $pagina = gestor_componente(Array('id' => interface_componente_variante('interface-listar')));
    $textos = Array(
        'busca' => 'list-tailwind-search', 'quantidade' => 'list-tailwind-length',
        'idioma' => 'list-tailwind-language', 'todos-idiomas' => 'list-tailwind-all-languages',
        'anterior' => 'list-tailwind-previous', 'proxima' => 'list-tailwind-next',
        'vazia' => 'list-tailwind-empty',
        'vazio-titulo' => 'list-tailwind-empty-title', 'vazio-texto' => 'list-tailwind-empty-text',
        'busca-titulo' => 'list-tailwind-nosearch-title', 'busca-texto' => 'list-tailwind-nosearch-text', 'carregando' => 'list-tailwind-loading',
        'erro' => 'list-tailwind-error', 'resumo' => 'list-tailwind-summary',
        'opcoes' => 'list-column-options', 'status' => 'field-status',
        'titulo-excluir' => 'delete-confirm-title', 'mensagem-excluir' => 'delete-confirm-menssage',
        'cancelar' => 'delete-confirm-button-cancel', 'confirmar' => 'delete-confirm-button-confirm',
    );
    foreach($textos as $marcador => $id){
        $pagina = modelo_var_troca_tudo($pagina, '#'.$marcador.'#', htmlspecialchars(gestor_variaveis(Array('modulo' => 'interface', 'id' => $id)), ENT_QUOTES, 'UTF-8'));
    }
    $pagina = modelo_var_troca($pagina, '#titulo#', htmlspecialchars($_GESTOR['pagina#titulo'], ENT_QUOTES, 'UTF-8'));
    $pagina = modelo_var_troca($pagina, '#botoes#', isset($params['botoes']) ? interface_botoes_cabecalho($params) : '');
    $pagina = modelo_var_troca($pagina, '#cabecalho#', $params['tabela']['cabecalho'] ?? '');
    $_GESTOR['pagina'] = ($_GESTOR['pagina'] ?? '').$pagina;
    interface_assets_incluir();
    $_GESTOR['javascript'][] = recursos_tag_js('interface/interface-listar-tailwind.js', $_GESTOR['biblioteca-interface']['versao']);
}

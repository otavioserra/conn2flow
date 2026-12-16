<?php

global $_GESTOR;

$_GESTOR['modulo-id'] = 'admin-ia';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/admin-ia.json'), true);

// ===== Incluir bibliotecas necessárias

gestor_incluir_biblioteca('interface');
gestor_incluir_biblioteca('autenticacao');

// ===== Interfaces Auxiliares

/** Nome do provedor para a tela, pelo tipo guardado no servidor. */
function admin_ia_tipo_rotulo($tipo){
    $ids = Array(
        'gemini' => 'ui-provider-gemini',
        'anthropic' => 'ui-provider-anthropic',
        'openai' => 'ui-provider-openai',
        'openai-compativel' => 'ui-provider-compatible',
    );

    return isset($ids[$tipo]) ? gestor_variaveis(Array('modulo' => 'admin-ia','id' => $ids[$tipo])) : (string)$tipo;
}

/** Padrões de cada provedor para a tela mostrar como sugestão nos campos (atributo HTML). */
function admin_ia_provedores_json(){
    gestor_incluir_biblioteca('ia-provedores');

    $saida = Array();
    foreach(ia_provedores() as $tipo => $dados){
        $saida[$tipo] = Array(
            'url_base' => $dados['url_base'],
            'modelo' => $dados['modelo'],
            'modelo_imagem' => $dados['modelo_imagem'],
        );
    }

    return htmlspecialchars((string)json_encode($saida, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
}

/**
 * Tipo, endereço base e modelos vindos do formulário, conferidos pelo provedor.
 * Devolve os campos prontos para gravar, ou `null` com a mensagem em `$erro`.
 */
function admin_ia_campos_provedor(&$erro){
    gestor_incluir_biblioteca('ia-provedores');

    $mensagem = function($id){ return gestor_variaveis(Array('modulo' => 'admin-ia','id' => $id)); };
    $tipo = (string)($_REQUEST['tipo'] ?? '');
    $dados = ia_provedor_dados($tipo);
    if(!$dados){
        $erro = $mensagem('msg-type-invalid');
        return null;
    }

    $campos = Array('tipo' => $tipo);
    foreach(Array('url_base','modelo','modelo_imagem') as $campo){
        $bruto = trim((string)($_REQUEST[$campo] ?? ''));
        $valor = $campo === 'url_base' ? ia_provedor_url_base_normalizar($bruto) : ia_provedor_modelo_normalizar($bruto);
        if($bruto !== '' && $valor === ''){
            $erro = $mensagem($campo === 'url_base' ? 'msg-base-url-invalid' : 'msg-model-invalid');
            return null;
        }
        // REQ-356 M3: tipo oficial só aceita https no host oficial do provedor.
        if($campo === 'url_base' && $valor !== '' && ia_provedor_url_base_permitida($tipo, $valor) === ''){
            $erro = $mensagem('msg-base-url-official');
            return null;
        }
        $campos[$campo] = $valor;
    }

    // Provedor sem endereço ou sem modelo padrão precisa que o cadastro informe.
    if($dados['url_base'] === '' && $campos['url_base'] === ''){
        $erro = $mensagem('msg-base-url-required');
        return null;
    }
    if($dados['modelo'] === '' && $campos['modelo'] === ''){
        $erro = $mensagem('msg-model-required');
        return null;
    }

    return $campos;
}

function admin_ia_listar(){
    global $_GESTOR;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Inclusão Módulo JS
    gestor_pagina_javascript_incluir();
    
    // ===== Buscar servidores IA
    
    $servidores = banco_select([
        'tabela' => 'servidores_ia',
        'campos' => '*',
        'extra' => 'ORDER BY data_criacao DESC'
    ]);
    
    if(!is_array($servidores)){
        $servidores = [];
    }
    
    // ===== Verificar se há servidores
    
    if(is_array($servidores) && count($servidores) > 0){
        // ===== Pegar todas as células do template `com-servidores`
        $cel_nome = 'tipo-gemini';$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
        $cel_nome = 'tipo-outro';$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
        $cel_nome = 'status-ativo';$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
        $cel_nome = 'status-inativo';$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
        $cel_nome = 'servidores';$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
        
        // ===== Processar servidores
        
        foreach($servidores as $servidor){
            $cel_servidores = $cel['servidores'];

            $cel_servidores = modelo_var_troca_tudo($cel_servidores,'#id#',$servidor['id_servidores_ia']);
            $cel_servidores = modelo_var_troca($cel_servidores,'#nome#',$servidor['nome']);
            $cel_servidores = modelo_var_troca($cel_servidores,'#tipo#',$servidor['tipo']);
            $cel_servidores = modelo_var_troca($cel_servidores,'#padrao#',($servidor['padrao'] == '1' ? '<span class="c2fc-selo c2fc-selo-ativo">'.gestor_variaveis(Array('modulo' => 'interface','id' => 'field-positive-label')).'</span>' : '<span class="c2fc-selo c2fc-selo-inativo">'.gestor_variaveis(Array('modulo' => 'interface','id' => 'field-negative-label')).'</span>'));
            $cel_servidores = modelo_var_troca($cel_servidores,'#status#',$servidor['status'] == 'A' ? 'Ativo' : 'Inativo');
            $cel_servidores = modelo_var_troca($cel_servidores,'#data-criacao#',date('d/m/Y H:i', strtotime($servidor['data_criacao'])));
            
            // ===== Processar células condicionais de tipo
            if($servidor['tipo'] == 'gemini'){
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- tipo-gemini -->',$cel['tipo-gemini']);
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- tipo-outro -->','');
            } else {
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- tipo-gemini -->','');
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- tipo-outro -->',modelo_var_troca($cel['tipo-outro'],'#tipo#',htmlspecialchars(admin_ia_tipo_rotulo($servidor['tipo']), ENT_QUOTES, 'UTF-8')));
            }
            
            // ===== Processar células condicionais de status
            if($servidor['status'] == 'A'){
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- status-ativo -->',$cel['status-ativo']);
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- status-inativo -->','');
            } else {
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- status-ativo -->','');
                $cel_servidores = modelo_var_troca($cel_servidores,'<!-- status-inativo -->',$cel['status-inativo']);
            }

            $_GESTOR['pagina'] = modelo_var_in($_GESTOR['pagina'],'<!-- servidores -->',$cel_servidores);
        }
        
        // ===== Remover célula sem-servidores (já que há servidores)
        $cel_nome = 'sem-servidores';$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
    } else {
        // ===== Remover tabela de `com-servidores` e só mostrar célula `sem-servidores`
        $cel_nome = 'com-servidores';$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
    }
}

function admin_ia_adicionar(){
    global $_GESTOR;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Inclusão Módulo JS
    gestor_pagina_javascript_incluir();
    
    // ===== Sugestões de endereço e modelo de cada provedor

    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[provedores-json]]', admin_ia_provedores_json());
}

function admin_ia_editar(){
    global $_GESTOR;
    global $_CONFIG;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Validação do ID
    
    $id = $_REQUEST['id'] ?? null;
    if(!$id){
        gestor_redirecionar('admin-ia/listar/');
    }
    
    // ===== Buscar servidor IA
    
    $servidor = banco_select([
        'tabela' => 'servidores_ia',
        'campos' => '*',
        'extra' => 'WHERE id_servidores_ia = ' . (int)$id,
        'unico' => true
    ]);
    
    if(!$servidor){
        gestor_redirecionar('admin-ia/listar/');
    }
    
    // ===== Inclusão Módulo JS
    gestor_pagina_javascript_incluir();
    
    // ===== Abrir chave privada e a senha da chave
    
    $keyPrivatePath = $_GESTOR['openssl-path'] . 'privada.key';
    
    $fp = fopen($keyPrivatePath,"r");
    $keyPrivateString = fread($fp,8192);
    fclose($fp);
    
    $chavePrivadaSenha = $_CONFIG['openssl-password'];
    
    // ===== Descriptografar chave API para mascarar
    
    $chave_api_descriptografada = autenticacao_decriptar_chave_privada(Array(
        'criptografia' => $servidor['chave_api'],
        'chavePrivada' => $keyPrivateString,
        'chavePrivadaSenha' => $chavePrivadaSenha,
    ));
    
    $chave_api_mascarada = str_repeat('*', strlen($chave_api_descriptografada));
    
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[id]]', $servidor['id_servidores_ia']);
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[nome]]', $servidor['nome']);
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[tipo]]', $servidor['tipo']);
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[padrao]]', $servidor['padrao'] == '1' ? 'checked="checked"' : '');
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[chave-api]]', $chave_api_mascarada);

    // ===== Provedor do servidor: tipo marcado, endereço base e modelos

    foreach(Array('gemini' => 'sel-gemini','anthropic' => 'sel-anthropic','openai' => 'sel-openai','openai-compativel' => 'sel-compativel') as $tipo => $marcador){
        $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[['.$marcador.']]', $servidor['tipo'] == $tipo ? 'selected' : '');
    }
    foreach(Array('url_base' => 'url-base','modelo' => 'modelo','modelo_imagem' => 'modelo-imagem') as $coluna => $marcador){
        $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[['.$marcador.']]', htmlspecialchars((string)($servidor[$coluna] ?? ''), ENT_QUOTES, 'UTF-8'));
    }
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[provedores-json]]', admin_ia_provedores_json());

    // ===== REQ-356 M-A: endereço gravado que o tipo oficial não aceita mais (o servidor para com erro visível).

    gestor_incluir_biblioteca('ia-provedores');
    if(!admin_ia_url_base_recusada($servidor['tipo'], $servidor['url_base'] ?? '')){
        $cel_nome = 'url-base-aviso';$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
    }

    // ===== Processar células condicionais de status
    if($servidor['status'] == 'A'){
        $cel_nome = 'ativar-cel';$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
    } else {
        $cel_nome = 'desativar-cel';$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
    }

    // ===== Modelos Disponíveis Globalmente (ia_user_models com id_usuarios=0)
    $modelosCheckboxesHtml = '';
    $modelosDataPath = $_GESTOR['ROOT_PATH'] . '/modulos/admin-ia/gemini/' . ($_GESTOR['linguagem-codigo'] ?? 'pt-br') . '/data.json';
    if (file_exists($modelosDataPath)) {
        $modelosData = json_decode(file_get_contents($modelosDataPath), true);
        if (!empty($modelosData['models']) && is_array($modelosData['models'])) {
            // Buscar configuração global atual (id_usuarios=0)
            $globalModels = [];
            try {
                $globalModelRows = banco_select([
                    'tabela' => 'ia_user_models',
                    'campos' => ['model_name', 'enabled'],
                    'extra'  => "WHERE id_usuarios = '0'",
                ]);
                if ($globalModelRows) {
                    foreach ($globalModelRows as $gm) {
                        $globalModels[$gm['model_name']] = (int)$gm['enabled'];
                    }
                }
            } catch (Exception $e) {
                // Tabela pode não existir
            }

            foreach ($modelosData['models'] as $modelo) {
                $modelName = htmlspecialchars($modelo['name'], ENT_QUOTES, 'UTF-8');
                $displayName = htmlspecialchars($modelo['displayName'], ENT_QUOTES, 'UTF-8');
                $description = htmlspecialchars($modelo['description'], ENT_QUOTES, 'UTF-8');
                // Se não há registros globais, todos habilitados por padrão
                $isEnabled = empty($globalModels) ? true : (($globalModels[$modelo['name']] ?? 0) === 1);
                $checked = $isEnabled ? 'checked="checked"' : '';

                $swDica = htmlspecialchars(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'sw-global-model-tip')) . ': ' . $modelo['displayName'], ENT_QUOTES, 'UTF-8');
                $modelosCheckboxesHtml .= '<label class="c2fc-chave" data-c2f-dica="' . $swDica . '">'
                    . '<input type="checkbox" name="global_model[]" aria-label="' . $swDica . '" value="' . $modelName . '" ' . $checked . '>'
                    . '<span class="c2fc-chave-trilho"></span>'
                    . '<span class="c2fc-chave-rotulo"><strong>' . $displayName . '</strong> <small>(' . $modelName . ')</small>'
                    . '<br><small>' . $description . '</small></span>'
                    . '</label>';
            }
        }
    }
    if (empty($modelosCheckboxesHtml)) {
        $modelosCheckboxesHtml = '<p>'.gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'ui-models-empty')).'</p>';
    }
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '[[global_models_checkboxes]]', $modelosCheckboxesHtml);
}

/** Endereço gravado válido, mas fora do host oficial do tipo (o runtime recusa o servidor). Função pura. */
function admin_ia_url_base_recusada($tipo, $url_base){
    gestor_incluir_biblioteca('ia-provedores');
    $url = ia_provedor_url_base_normalizar($url_base);

    return $url !== '' && ia_provedor_url_base_permitida($tipo, $url) === '';
}

// ===== Interfaces Principais

function admin_ia_raiz(){
    global $_GESTOR;

    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

    // ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();

    // ===== Redirecionar para listar
    
    gestor_redirecionar('admin-ia/listar/');
}

function admin_ia_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	switch($_GESTOR['opcao']){
		case 'listar':
			
		break;
	}
}

// ==== Ajax

function admin_ia_ajax_salvar(){
    global $_GESTOR;
    global $_CONFIG;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Validação dos dados
    
    $nome = $_REQUEST['nome'] ?? '';
    $tipo = $_REQUEST['tipo'] ?? '';
    $chave_api = $_REQUEST['chave_api'] ?? '';
    $padrao = isset($_REQUEST['padrao']) && $_REQUEST['padrao'] == 'on' ? 1 : 0;
    
    if(empty($nome) || empty($tipo) || empty($chave_api)){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'Nome, tipo e chave API são obrigatórios.'
        );
        return;
    }

    // ===== Provedor: tipo conhecido, endereço base e modelos

    $erro_provedor = '';
    $campos_provedor = admin_ia_campos_provedor($erro_provedor);
    if(!$campos_provedor){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => $erro_provedor
        );
        return;
    }

    // ===== Verificar se há outro servidor padrão para o mesmo tipo
    
    if($_REQUEST['padrao'] == 'on'){
        banco_update_campo('padrao', 0);
        banco_update_executar('servidores_ia', "WHERE tipo = '" . banco_escape_field($_REQUEST['tipo']) . "'");
    }
    
    // ===== Abrir chave privada e a senha da chave
    
    $keyPrivatePath = $_GESTOR['openssl-path'] . 'privada.key';
    
    $fp = fopen($keyPrivatePath,"r");
    $keyPrivateString = fread($fp,8192);
    fclose($fp);
    
    $chavePrivadaSenha = $_CONFIG['openssl-password'];
    
    // ===== Encriptar chave API
    
    $chave_api_encriptada = autenticacao_encriptar_chave_privada(Array(
        'valor' => $chave_api,
        'chavePrivada' => $keyPrivateString,
        'chavePrivadaSenha' => $chavePrivadaSenha,
    ));
    
    // ===== Salvar no banco
    
    banco_insert_name_campo('nome',$nome);
    banco_insert_name_campo('tipo',$tipo);
    banco_insert_name_campo('padrao',$padrao,true);
    banco_insert_name_campo('chave_api',$chave_api_encriptada);
    banco_insert_name_campo('url_base',$campos_provedor['url_base']);
    banco_insert_name_campo('modelo',$campos_provedor['modelo']);
    banco_insert_name_campo('modelo_imagem',$campos_provedor['modelo_imagem']);
    banco_insert_name_campo('status','A');
    
    banco_insert_name
    (
        banco_insert_name_campos(),
        "servidores_ia"
    );

    $id = banco_last_id();
    
    // ===== Dados de Retorno
    
    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'message' => 'Servidor IA adicionado com sucesso!',
        'id' => $id
    );
}

function admin_ia_ajax_editar(){
    global $_GESTOR;
    global $_CONFIG;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Validação do ID
    
    $id = $_REQUEST['id'] ?? null;
    if(!$id){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'ID do servidor não informado.'
        );
        return;
    }
    
    // ===== Validação dos dados
    
    $nome = $_REQUEST['nome'] ?? '';
    $tipo = $_REQUEST['tipo'] ?? '';
    $chave_api = $_REQUEST['chave_api'] ?? '';
    $padrao = isset($_REQUEST['padrao']) && $_REQUEST['padrao'] == 'on' ? 1 : 0;
    
    if(empty($nome) || empty($tipo)){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'Nome e tipo são obrigatórios.'
        );
        return;
    }

    // ===== Provedor: tipo conhecido, endereço base e modelos

    $erro_provedor = '';
    $campos_provedor = admin_ia_campos_provedor($erro_provedor);
    if(!$campos_provedor){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => $erro_provedor
        );
        return;
    }

    // ===== Servidor como está gravado (REQ-356)

    $atual = banco_select([
        'tabela' => 'servidores_ia',
        'campos' => ['id_servidores_ia', 'tipo', 'url_base', 'modelo', 'modelo_imagem', 'padrao'],
        'extra' => 'WHERE id_servidores_ia = ' . (int)$id,
        'unico' => true
    ]);
    if(!$atual){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => admin_ia_msg('msg-server-not-found')
        );
        return;
    }

    // ===== REQ-356 M3: trocar o destino (tipo ou endereço base) exige redigitar a chave, para a chave gravada
    // nunca seguir sozinha para um endereço novo.

    $chave_nova = !empty($chave_api) && strpos($chave_api, '***') === false;
    if(admin_ia_destino_mudou($atual, $campos_provedor) && !$chave_nova){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => admin_ia_msg('msg-key-retype')
        );
        return;
    }

    // ===== Outro servidor padrão para o mesmo tipo

    if($_REQUEST['padrao'] == 'on' && (string)$atual['padrao'] != '1'){
        banco_update_campo('padrao', '0');
        banco_update_executar('servidores_ia', "WHERE tipo = '" . banco_escape_field($_REQUEST['tipo']) . "'");
    }
    
    // ===== Preparar dados para atualização
    
    banco_update_campo('nome',$nome);
    banco_update_campo('tipo',$tipo);
    banco_update_campo('padrao',$padrao,true);
    banco_update_campo('url_base',$campos_provedor['url_base']);
    banco_update_campo('modelo',$campos_provedor['modelo']);
    banco_update_campo('modelo_imagem',$campos_provedor['modelo_imagem']);
    
    // ===== Encriptar chave API apenas se foi alterada
    
    if($chave_nova){
        // ===== Abrir chave privada e a senha da chave
        
        $keyPrivatePath = $_GESTOR['openssl-path'] . 'privada.key';
        
        $fp = fopen($keyPrivatePath,"r");
        $keyPrivateString = fread($fp,8192);
        fclose($fp);
        
        $chavePrivadaSenha = $_CONFIG['openssl-password'];
        
        $chave_api_encriptada = autenticacao_encriptar_chave_privada(Array(
            'valor' => $chave_api,
            'chavePrivada' => $keyPrivateString,
            'chavePrivadaSenha' => $chavePrivadaSenha,
        ));
        
        banco_update_campo('chave_api',$chave_api_encriptada);
    }
    
    // ===== Atualizar no banco
    
    banco_update_executar('servidores_ia',"WHERE id_servidores_ia = " . (int)$id);

    // ===== REQ-356 A1: a marca de padrão do catálogo acompanha os modelos gravados no servidor.

    admin_ia_modelos_alinhar_servidor((int)$id, $campos_provedor['tipo'], $atual, $campos_provedor);
    
    // ===== Dados de Retorno
    
    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'message' => 'Servidor IA atualizado com sucesso!'
    );
}

/** O destino da chave mudou (outro tipo ou outro endereço base)? Função pura. */
function admin_ia_destino_mudou($atual, $campos){
    gestor_incluir_biblioteca('ia-provedores');

    return (string)($atual['tipo'] ?? '') !== (string)($campos['tipo'] ?? '')
        || ia_provedor_url_base_normalizar($atual['url_base'] ?? '') !== (string)($campos['url_base'] ?? '');
}

function admin_ia_ajax_testar_conexao(){
    global $_GESTOR;
    global $_CONFIG;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Validação do ID
    
    $id = $_REQUEST['id'] ?? null;
    if(!$id){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'ID do servidor não informado.'
        );
        return;
    }
    
    // ===== Buscar servidor IA
    
    $servidor = banco_select([
        'tabela' => 'servidores_ia',
        'campos' => '*',
        'extra' => 'WHERE id_servidores_ia = ' . (int)$id,
        'unico' => true
    ]);
    
    if(!$servidor){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'Servidor IA não encontrado.'
        );
        return;
    }
    
    // ===== Testar conexão pelo provedor do servidor (a chave é decifrada pela biblioteca e vai em cabeçalho)

    gestor_incluir_biblioteca('ia-provedores');

    $resultado = false;
    $mensagem_erro = '';
    $tempo_inicio = microtime(true);

    $servidor_ia = ia_provedor_servidor_do_banco($servidor);
    if(!$servidor_ia){
        $mensagem_erro = gestor_variaveis(Array('modulo' => 'admin-ia','id' => 'msg-key-missing'));
    } else {
        $teste = ia_provedor_testar($servidor_ia);
        $resultado = $teste['ok'];
        if(!$resultado) $mensagem_erro = $teste['mensagem'];
    }

    $tempo_resposta = round(microtime(true) - $tempo_inicio, 2);

    // ===== Registrar log do teste
    
    banco_insert_name_campo('id_servidores_ia',(int)$id);
    banco_insert_name_campo('sucesso',$resultado ? 1 : 0);
    banco_insert_name_campo('mensagem_erro',$mensagem_erro);
    banco_insert_name_campo('tempo_resposta',$tempo_resposta);
    
    banco_insert_name
    (
        banco_insert_name_campos(),
        "logs_testes_ia"
    );
    
    // ===== Dados de Retorno
    
    $_GESTOR['ajax-json'] = Array(
        'status' => $resultado ? 'success' : 'error',
        'message' => $resultado ? 'Conexão testada com sucesso!' : 'Erro na conexão: ' . $mensagem_erro,
        'tempo_resposta' => $tempo_resposta
    );
}

function admin_ia_ajax_historico_testes(){
    global $_GESTOR;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Validação do ID
    
    $id = $_REQUEST['id'] ?? null;
    if(!$id){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'ID do servidor não informado.'
        );
        return;
    }
    
    // ===== Buscar histórico de testes
    
    $historico = banco_select([
        'tabela' => 'logs_testes_ia',
        'campos' => '*',
        'extra' => 'WHERE id_servidores_ia = ' . (int)$id . ' ORDER BY data_teste DESC LIMIT 20'
    ]);
    
    if(!is_array($historico)){
        $historico = [];
    }
    
    // ===== Formatar dados para retorno
    
    $dados_formatados = [];
    foreach($historico as $teste){
        $dados_formatados[] = [
            'data' => date('d/m/Y H:i:s', strtotime($teste['data_teste'])),
            'sucesso' => $teste['sucesso'] == 1,
            'mensagem_erro' => $teste['mensagem_erro'] ?: '',
            'tempo_resposta' => $teste['tempo_resposta'] ? number_format($teste['tempo_resposta'], 2) . 's' : '-'
        ];
    }
    
    // ===== Dados de Retorno
    
    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'historico' => $dados_formatados
    );
}

function admin_ia_ajax_excluir(){
    global $_GESTOR;
    
    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
    
    // ===== Validação do ID
    
    $id = $_REQUEST['id'] ?? null;
    if(!$id){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'ID do servidor não informado.'
        );
        return;
    }
    
    // ===== Verificar se servidor existe
    
    $servidor = banco_select([
        'tabela' => 'servidores_ia',
        'campos' => '*',
        'extra' => 'WHERE id_servidores_ia = ' . (int)$id,
        'unico' => true
    ]);
    
    if(!$servidor){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'Servidor IA não encontrado.'
        );
        return;
    }
    
    // ===== Excluir logs de testes relacionados
    
    banco_delete('logs_testes_ia', "WHERE id_servidores_ia = '" . banco_escape_field($id) . "'");
    
    // ===== Excluir servidor
    
    banco_delete('servidores_ia', "WHERE id_servidores_ia = '" . banco_escape_field($id) . "'");
    
    // ===== Dados de Retorno
    
    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'message' => 'Servidor IA excluído com sucesso!'
    );
}

function admin_ia_ajax_ativar(){
    global $_GESTOR;

    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

    // Param ID
    $id = $_REQUEST['id'] ?? null;

    if(!$id){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'ID do servidor não informado.'
        );
        return;
    }

    // Ativar no banco
    banco_update_campo('status', 'A');
    banco_update_executar('servidores_ia', "WHERE id_servidores_ia = '" . banco_escape_field($id) . "'");

    // ===== Dados de Retorno

    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'message' => 'Servidor IA ativado com sucesso!',
    );
}

function admin_ia_ajax_desativar(){
    global $_GESTOR;

    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

    // Param ID
    $id = $_REQUEST['id'] ?? null;

    if(!$id){
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'message' => 'ID do servidor não informado.'
        );
        return;
    }

    // Desativar no banco
    banco_update_campo('status', 'I');
    banco_update_executar('servidores_ia', "WHERE id_servidores_ia = '" . banco_escape_field($id) . "'");

    // ===== Dados de Retorno

    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'message' => 'Servidor IA desativado com sucesso!',
    );
}

/**
 * AJAX: Salvar configuração global de modelos (ia_user_models com id_usuarios=0).
 */
function admin_ia_ajax_salvar_modelos_globais(){
    global $_GESTOR;

    $enabledModels = $_REQUEST['enabled_models'] ?? [];
    if (is_string($enabledModels)) {
        $enabledModels = json_decode($enabledModels, true) ?: [];
    }

    // Carregar todos os modelos do data.json
    $modelosDataPath = $_GESTOR['ROOT_PATH'] . '/modulos/admin-ia/gemini/' . ($_GESTOR['linguagem-codigo'] ?? 'pt-br') . '/data.json';
    if (!file_exists($modelosDataPath)) {
        $_GESTOR['ajax-json'] = ['status' => 'error', 'message' => 'Arquivo de modelos não encontrado.'];
        return;
    }

    $modelosData = json_decode(file_get_contents($modelosDataPath), true);
    if (empty($modelosData['models'])) {
        $_GESTOR['ajax-json'] = ['status' => 'error', 'message' => 'Nenhum modelo encontrado no arquivo.'];
        return;
    }

    try {
        // Remover registros globais existentes
        banco_query("DELETE FROM ia_user_models WHERE id_usuarios = '0'");

        // Inserir novos registros para cada modelo
        foreach ($modelosData['models'] as $modelo) {
            $modelName = banco_escape_field($modelo['name']);
            $enabled = in_array($modelo['name'], $enabledModels) ? 1 : 0;

            banco_insert_name_campo('id_usuarios', '0');
            banco_insert_name_campo('model_name', $modelName);
            banco_insert_name_campo('enabled', $enabled, true);
            banco_insert_name(banco_insert_name_campos(), 'ia_user_models');
        }

        $_GESTOR['ajax-json'] = [
            'status' => 'success',
            'message' => 'Configuração de modelos salva com sucesso!',
        ];
    } catch (Exception $e) {
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => 'Erro ao salvar: ' . $e->getMessage(),
        ];
    }
}

// ==== Catálogo de modelos do servidor (REQ-356 / BL-070)

/** Mensagem do módulo pelo id. */
function admin_ia_msg($id){
    return gestor_variaveis(Array('modulo' => 'admin-ia','id' => $id));
}

/** Resposta de erro do catálogo, com o código HTTP. */
function admin_ia_modelos_erro($id, $http = 400){
    global $_GESTOR;

    http_response_code($http);
    $_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => admin_ia_msg($id));
}

/**
 * Confere o acesso ao módulo (operação `modelos`; sem operação cadastrada vale o acesso ao módulo) e carrega o
 * servidor pelo `id` do pedido. Devolve a linha de `servidores_ia`, ou `null` com a resposta de erro pronta.
 */
function admin_ia_modelos_servidor(){
    // `gestor_acesso` vive no roteador gestor/gestor.php; só falta em testes que chamam a função direto.
    if(function_exists('gestor_acesso') && !gestor_acesso('modelos')){
        admin_ia_modelos_erro('msg-access-denied', 403);
        return null;
    }
    $id = (int)($_REQUEST['id'] ?? 0);
    if($id <= 0){
        admin_ia_modelos_erro('msg-server-not-found', 404);
        return null;
    }
    $servidor = banco_select(Array(
        'tabela' => 'servidores_ia',
        'campos' => Array('id_servidores_ia', 'tipo', 'chave_api', 'url_base', 'modelo', 'modelo_imagem'),
        'extra' => 'WHERE id_servidores_ia = '.$id,
        'unico' => true,
    ));
    if(!$servidor){
        admin_ia_modelos_erro('msg-server-not-found', 404);
        return null;
    }
    gestor_incluir_biblioteca('ia-provedores');

    return $servidor;
}

/** Linha do catálogo pelo `id_modelo` do pedido, só se for do servidor. */
function admin_ia_modelos_linha($idServidor){
    $idModelo = (int)($_REQUEST['id_modelo'] ?? 0);
    if($idModelo <= 0) return null;
    $linha = banco_select(Array(
        'tabela' => 'servidores_ia_modelos',
        'campos' => Array('id_servidores_ia_modelos', 'modelo', 'nome', 'modalidade', 'origem', 'status', 'padrao'),
        'extra' => 'WHERE id_servidores_ia_modelos = '.$idModelo.' AND id_servidores_ia = '.(int)$idServidor,
        'unico' => true,
    ));

    return $linha ?: null;
}

/** Coluna de `servidores_ia` que guarda o padrão da modalidade (áudio ainda não tem coluna: fica só no catálogo). */
function admin_ia_modelos_coluna($modalidade){
    $colunas = Array('texto' => 'modelo', 'multimodal' => 'modelo', 'imagem' => 'modelo_imagem');

    return $colunas[(string)$modalidade] ?? null;
}

/** Grupo de padrão da modalidade: `multimodal` divide o padrão (e a coluna `modelo`) com `texto`. */
function admin_ia_modelos_grupo($modalidade){
    $modalidade = (string)$modalidade;

    return $modalidade === 'multimodal' ? 'texto' : $modalidade;
}

/**
 * Alinha a marca de padrão do catálogo com a coluna do servidor (`modelo` ou `modelo_imagem`) quando ela muda
 * fora do catálogo (formulário de edição): zera a marca do grupo e marca a linha ativa cuja chave bate com o
 * valor novo, se houver. Coluna que não mudou não mexe no catálogo.
 */
function admin_ia_modelos_alinhar_servidor($idServidor, $tipo, $antes, $depois){
    gestor_incluir_biblioteca('ia-provedores');

    foreach(Array('modelo' => 'texto', 'modelo_imagem' => 'imagem') as $coluna => $grupo){
        $novo = ia_provedor_modelo_chave($tipo, $depois[$coluna] ?? '');
        if(ia_provedor_modelo_chave($tipo, $antes[$coluna] ?? '') === $novo) continue;
        $catalogo = ia_provedor_catalogo_do_banco($idServidor);
        if(!$catalogo) continue;
        banco_update_campo('padrao', 0, true);
        banco_update_executar('servidores_ia_modelos', 'WHERE id_servidores_ia = '.(int)$idServidor.' AND modalidade IN '.admin_ia_modelos_grupo_sql($grupo));
        if($novo === '') continue;
        foreach($catalogo as $linha){
            if($linha['status'] !== 'A' || admin_ia_modelos_grupo($linha['modalidade']) !== $grupo) continue;
            if(ia_provedor_modelo_chave($tipo, $linha['modelo']) !== $novo) continue;
            banco_update_campo('padrao', 1, true);
            banco_update_executar('servidores_ia_modelos', 'WHERE id_servidores_ia_modelos = '.(int)$linha['id_servidores_ia_modelos']);
            break;
        }
    }
}

/** Modalidades que dividem o mesmo padrão (`multimodal` também responde por texto). */
function admin_ia_modelos_grupo_sql($modalidade){
    $grupos = Array(
        'texto' => "('texto','multimodal')",
        'multimodal' => "('texto','multimodal')",
        'imagem' => "('imagem')",
        'audio' => "('audio')",
    );

    return $grupos[(string)$modalidade] ?? "('')";
}

/** Linha do catálogo para a tela: números como números, sem nada além do necessário. */
function admin_ia_modelos_saida($linha){
    return Array(
        'id' => (int)$linha['id_servidores_ia_modelos'],
        'modelo' => (string)$linha['modelo'],
        'nome' => (string)($linha['nome'] ?? ''),
        'modalidade' => (string)$linha['modalidade'],
        'origem' => (string)$linha['origem'],
        'status' => (string)$linha['status'] === 'A' ? 'A' : 'I',
        'padrao' => (int)$linha['padrao'] === 1,
    );
}

/** Grava os itens novos no catálogo do servidor. Devolve quantos entraram. */
function admin_ia_modelos_inserir($servidor, $itens){
    $existentes = ia_provedor_catalogo_do_banco($servidor['id_servidores_ia']);
    $inserir = ia_provedor_catalogo_mesclar($servidor['tipo'], $existentes, $itens);
    $agora = date('Y-m-d H:i:s');
    $total = 0;
    foreach($inserir as $item){
        banco_insert_name_campo('id_servidores_ia', (int)$servidor['id_servidores_ia'], true);
        banco_insert_name_campo('modelo', $item['id']);
        banco_insert_name_campo('nome', $item['nome']);
        banco_insert_name_campo('modalidade', $item['modalidade']);
        banco_insert_name_campo('origem', $item['origem']);
        banco_insert_name_campo('status', 'A');
        banco_insert_name_campo('padrao', 0, true);
        banco_insert_name_campo('data_criacao', $agora);
        banco_insert_name_campo('data_modificacao', $agora);
        // B6: o índice único (servidor, modelo) recusa a corrida de dois pedidos iguais. A falha volta como
        // `false` de banco_query(), que registra só a estrutura mascarada da consulta (REQ-353 2.7), sem
        // imprimir SQL nem interromper o pedido; a linha que já entrou fica.
        if(banco_insert_name(banco_insert_name_campos(), 'servidores_ia_modelos')) $total++;
    }

    return $total;
}

/** Resposta com o catálogo atual do servidor e os padrões da plataforma que ainda faltam nele. */
function admin_ia_modelos_resposta($servidor, $mensagem = ''){
    global $_GESTOR;

    $catalogo = ia_provedor_catalogo_do_banco($servidor['id_servidores_ia']);
    $faltam = ia_provedor_catalogo_mesclar($servidor['tipo'], $catalogo, ia_provedor_catalogo_padrao($servidor['tipo']));

    // A1: a tela atualiza os campos Modelo e Modelo de imagem do formulário com o que ficou gravado.
    $colunas = banco_select(Array(
        'tabela' => 'servidores_ia',
        'campos' => Array('tipo', 'modelo', 'modelo_imagem'),
        'extra' => 'WHERE id_servidores_ia = '.(int)$servidor['id_servidores_ia'],
        'unico' => true,
    ));

    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'message' => $mensagem,
        'modelos' => array_map('admin_ia_modelos_saida', $catalogo),
        'padroes_faltando' => count($faltam),
        'servidor' => Array(
            'tipo' => (string)($colunas['tipo'] ?? ''),
            'modelo' => (string)($colunas['modelo'] ?? ''),
            'modelo_imagem' => (string)($colunas['modelo_imagem'] ?? ''),
        ),
    );
}

/**
 * Quando o padrão de uma modalidade deixa de existir (desativado ou mudou de grupo), o servidor volta ao padrão
 * da plataforma (coluna vazia). Provedor sem modelo de texto de fábrica (`openai-compativel`) não pode ficar sem
 * `modelo`: outro modelo ativo do mesmo grupo é promovido; sem nenhum, a ação é recusada (M-B).
 * Devolve o modelo promovido, vazio quando só soltou, ou `false` quando a ação deve ser recusada.
 */
function admin_ia_modelos_soltar_padrao($servidor, $linha){
    $coluna = admin_ia_modelos_coluna($linha['modalidade']);
    if((int)$linha['padrao'] !== 1 || !$coluna) return '';
    if(ia_provedor_modelo_chave($servidor['tipo'], $servidor[$coluna] ?? '') !== ia_provedor_modelo_chave($servidor['tipo'], $linha['modelo'])) return '';

    $substituto = null;
    $dados = ia_provedor_dados($servidor['tipo']);
    if($coluna === 'modelo' && $dados && (string)$dados['modelo'] === ''){
        foreach(ia_provedor_catalogo_do_banco($servidor['id_servidores_ia']) as $outra){
            if((int)$outra['id_servidores_ia_modelos'] === (int)$linha['id_servidores_ia_modelos']) continue;
            if($outra['status'] !== 'A' || admin_ia_modelos_grupo($outra['modalidade']) !== admin_ia_modelos_grupo($linha['modalidade'])) continue;
            $substituto = $outra;
            break;
        }
        if(!$substituto) return false;
        banco_update_campo('padrao', 1, true);
        banco_update_campo('data_modificacao', date('Y-m-d H:i:s'));
        banco_update_executar('servidores_ia_modelos', 'WHERE id_servidores_ia_modelos = '.(int)$substituto['id_servidores_ia_modelos']);
    }
    banco_update_campo($coluna, $substituto ? (string)$substituto['modelo'] : '');
    banco_update_executar('servidores_ia', 'WHERE id_servidores_ia = '.(int)$servidor['id_servidores_ia']);

    return $substituto ? (string)$substituto['modelo'] : '';
}

function admin_ia_ajax_modelos_listar(){
    $servidor = admin_ia_modelos_servidor();
    if(!$servidor) return;

    admin_ia_modelos_resposta($servidor);
}

/** Busca no provedor os modelos disponíveis. Só lista: nada é gravado até o operador escolher. */
function admin_ia_ajax_modelos_buscar_api(){
    global $_GESTOR;

    $servidor = admin_ia_modelos_servidor();
    if(!$servidor) return;

    $servidorIa = ia_provedor_servidor_do_banco($servidor);
    if(!$servidorIa || $servidorIa['chave'] === ''){
        admin_ia_modelos_erro('msg-key-missing', 422);
        return;
    }
    $resultado = ia_provedor_listar_modelos($servidorIa);
    if($resultado['status'] !== 'success'){
        // Mensagem limpa por código: nada do provedor (nem eco da chave) chega à tela ou ao log.
        $mensagens = Array(
            'tipo' => 'msg-type-invalid',
            'sem_chave' => 'msg-key-missing',
            'url_base' => 'msg-base-url-required',
            'comunicacao' => 'msg-models-communication',
            'destino' => 'msg-models-destination-blocked',
            'url_base_nao_oficial' => 'msg-base-url-not-official',
            'autenticacao' => 'msg-models-auth-failed',
            'sem_listagem' => 'msg-models-list-unsupported',
            'resposta' => 'msg-models-invalid-response',
        );
        $id = $mensagens[$resultado['codigo'] ?? ''] ?? 'msg-models-provider-error';
        $_GESTOR['ajax-json'] = Array(
            'status' => 'error',
            'codigo' => (string)($resultado['codigo'] ?? 'http'),
            'message' => modelo_var_troca_tudo(admin_ia_msg($id), '#http#', (string)(int)($resultado['http'] ?? 0)),
        );
        return;
    }

    $catalogo = ia_provedor_catalogo_do_banco($servidor['id_servidores_ia']);
    $presentes = Array();
    foreach($catalogo as $linha) $presentes[ia_provedor_modelo_chave($servidor['tipo'], $linha['modelo'])] = true;
    $modelos = Array();
    foreach($resultado['modelos'] as $modelo){
        $modelos[] = Array(
            'modelo' => $modelo['id'],
            'nome' => $modelo['nome'],
            'modalidade' => $modelo['modalidade'],
            'no_catalogo' => isset($presentes[ia_provedor_modelo_chave($servidor['tipo'], $modelo['id'])]),
        );
    }

    $_GESTOR['ajax-json'] = Array(
        'status' => 'success',
        'message' => modelo_var_troca_tudo(admin_ia_msg('msg-models-found'), '#total#', (string)count($modelos)),
        'modelos' => $modelos,
    );
}

/** Inclui modelos no catálogo: escolhidos da lista da API (`origem=api`) ou digitados (`origem=manual`). */
function admin_ia_ajax_modelos_adicionar(){
    $servidor = admin_ia_modelos_servidor();
    if(!$servidor) return;

    $origem = ($_REQUEST['origem'] ?? '') === 'api' ? 'api' : 'manual';
    $lista = json_decode((string)($_REQUEST['modelos'] ?? ''), true);
    if(!is_array($lista) || !$lista || count($lista) > 200){
        admin_ia_modelos_erro('msg-models-invalid');
        return;
    }
    $itens = Array();
    foreach($lista as $bruto){
        $item = ia_provedor_catalogo_item($bruto, $origem);
        if(!$item){
            admin_ia_modelos_erro('msg-models-invalid');
            return;
        }
        $itens[] = $item;
    }
    $total = admin_ia_modelos_inserir($servidor, $itens);

    admin_ia_modelos_resposta($servidor, modelo_var_troca_tudo(admin_ia_msg($total > 0 ? 'msg-models-added' : 'msg-models-already'), '#total#', (string)$total));
}

/** Acrescenta os modelos de fábrica que faltam. Não mexe nos que já existem (nem reativa). */
function admin_ia_ajax_modelos_restaurar(){
    $servidor = admin_ia_modelos_servidor();
    if(!$servidor) return;

    $total = admin_ia_modelos_inserir($servidor, ia_provedor_catalogo_padrao($servidor['tipo']));

    admin_ia_modelos_resposta($servidor, modelo_var_troca_tudo(admin_ia_msg($total > 0 ? 'msg-models-added' : 'msg-models-already'), '#total#', (string)$total));
}

/** Edita nome e modalidade de um modelo. O id do provedor não muda: modelo diferente entra como novo. */
function admin_ia_ajax_modelos_editar(){
    $servidor = admin_ia_modelos_servidor();
    if(!$servidor) return;
    $linha = admin_ia_modelos_linha($servidor['id_servidores_ia']);
    if(!$linha){
        admin_ia_modelos_erro('msg-model-not-found', 404);
        return;
    }
    $item = ia_provedor_catalogo_item(Array('id' => $linha['modelo'], 'nome' => $_REQUEST['nome'] ?? '', 'modalidade' => $_REQUEST['modalidade'] ?? ''), $linha['origem']);
    if(!$item){
        admin_ia_modelos_erro('msg-models-invalid');
        return;
    }
    // B2: só a troca de grupo tira a marca de padrão (texto <-> multimodal dividem o mesmo padrão e a coluna).
    $trocou = admin_ia_modelos_grupo($item['modalidade']) !== admin_ia_modelos_grupo($linha['modalidade']);
    if($trocou && admin_ia_modelos_soltar_padrao($servidor, $linha) === false){
        admin_ia_modelos_erro('msg-model-last-default');
        return;
    }

    banco_update_campo('nome', $item['nome']);
    banco_update_campo('modalidade', $item['modalidade']);
    if($trocou) banco_update_campo('padrao', 0, true);
    banco_update_campo('data_modificacao', date('Y-m-d H:i:s'));
    banco_update_executar('servidores_ia_modelos', 'WHERE id_servidores_ia_modelos = '.(int)$linha['id_servidores_ia_modelos']);

    admin_ia_modelos_resposta($servidor, admin_ia_msg('msg-model-saved'));
}

/** Ativa ou desativa um modelo. Desativar não apaga (DEC-136) e tira a marca de padrão. */
function admin_ia_ajax_modelos_status(){
    $servidor = admin_ia_modelos_servidor();
    if(!$servidor) return;
    $linha = admin_ia_modelos_linha($servidor['id_servidores_ia']);
    if(!$linha){
        admin_ia_modelos_erro('msg-model-not-found', 404);
        return;
    }
    $status = ($_REQUEST['status'] ?? '') === 'A' ? 'A' : 'I';
    $promovido = $status === 'I' ? admin_ia_modelos_soltar_padrao($servidor, $linha) : '';
    if($promovido === false){
        admin_ia_modelos_erro('msg-model-last-default');
        return;
    }

    banco_update_campo('status', $status);
    if($status === 'I') banco_update_campo('padrao', 0, true);
    banco_update_campo('data_modificacao', date('Y-m-d H:i:s'));
    banco_update_executar('servidores_ia_modelos', 'WHERE id_servidores_ia_modelos = '.(int)$linha['id_servidores_ia_modelos']);

    $mensagem = $status === 'A' ? admin_ia_msg('msg-model-activated') : admin_ia_msg('msg-model-deactivated');
    if($promovido !== '') $mensagem = modelo_var_troca_tudo(admin_ia_msg('msg-model-deactivated-promoted'), '#modelo#', $promovido);
    admin_ia_modelos_resposta($servidor, $mensagem);
}

/** Marca um modelo ativo como padrão da modalidade no servidor; texto e imagem também vão para o servidor. */
function admin_ia_ajax_modelos_padrao(){
    $servidor = admin_ia_modelos_servidor();
    if(!$servidor) return;
    $linha = admin_ia_modelos_linha($servidor['id_servidores_ia']);
    if(!$linha){
        admin_ia_modelos_erro('msg-model-not-found', 404);
        return;
    }
    if($linha['status'] !== 'A'){
        admin_ia_modelos_erro('msg-model-inactive-default');
        return;
    }

    banco_update_campo('padrao', 0, true);
    banco_update_executar('servidores_ia_modelos', 'WHERE id_servidores_ia = '.(int)$servidor['id_servidores_ia'].' AND modalidade IN '.admin_ia_modelos_grupo_sql($linha['modalidade']));
    banco_update_campo('padrao', 1, true);
    banco_update_campo('data_modificacao', date('Y-m-d H:i:s'));
    banco_update_executar('servidores_ia_modelos', 'WHERE id_servidores_ia_modelos = '.(int)$linha['id_servidores_ia_modelos']);

    $coluna = admin_ia_modelos_coluna($linha['modalidade']);
    if($coluna){
        banco_update_campo($coluna, $linha['modelo']);
        banco_update_executar('servidores_ia', 'WHERE id_servidores_ia = '.(int)$servidor['id_servidores_ia']);
    }

    admin_ia_modelos_resposta($servidor, admin_ia_msg('msg-model-default-set'));
}

// ==== Start

/**
 * REQ-353 C-CSRF-002: ações que gravam (servidores, chaves, modelos) ou chamam o provedor com
 * a chave da instalação só valem em POST, onde o Core valida o CSRF. O painel (`admin-ia.js`)
 * já usa POST em todas. Função PURA.
 *
 * @param string $opcao Valor de `ajax-opcao`.
 * @param string $metodo Método HTTP.
 * @return bool true quando a requisição deve ser recusada com 405.
 */
function admin_ia_ajax_metodo_recusado($opcao, $metodo){
    // REQ-356 / BL-070: o catálogo de modelos (inclusive a busca no provedor, que usa a chave) também é só POST.
    $mutacoes = ['salvar', 'editar', 'testar_conexao', 'excluir', 'ativar', 'desativar', 'salvar_modelos_globais',
        'modelos_listar', 'modelos_buscar_api', 'modelos_adicionar', 'modelos_restaurar', 'modelos_editar', 'modelos_status', 'modelos_padrao'];

    return in_array((string)$opcao, $mutacoes, true) && strtoupper((string)$metodo) !== 'POST';
}

function admin_ia_start(){
    global $_GESTOR;

    if($_GESTOR['ajax']){
        interface_ajax_iniciar();

        if(admin_ia_ajax_metodo_recusado($_GESTOR['ajax-opcao'], $_SERVER['REQUEST_METHOD'] ?? 'GET')){
            http_response_code(405);
            header('Allow: POST');
            $_GESTOR['ajax-json'] = ['status' => 'error', 'code' => 'METHOD_NOT_ALLOWED'];
            interface_ajax_finalizar();
            return;
        }

        switch($_GESTOR['ajax-opcao']){
            case 'salvar': admin_ia_ajax_salvar(); break;
            case 'editar': admin_ia_ajax_editar(); break;
            case 'testar_conexao': admin_ia_ajax_testar_conexao(); break;
            case 'historico_testes': admin_ia_ajax_historico_testes(); break;
            case 'excluir': admin_ia_ajax_excluir(); break;
            case 'ativar': admin_ia_ajax_ativar(); break;
            case 'desativar': admin_ia_ajax_desativar(); break;
            case 'salvar_modelos_globais': admin_ia_ajax_salvar_modelos_globais(); break;
            case 'modelos_listar': admin_ia_ajax_modelos_listar(); break;
            case 'modelos_buscar_api': admin_ia_ajax_modelos_buscar_api(); break;
            case 'modelos_adicionar': admin_ia_ajax_modelos_adicionar(); break;
            case 'modelos_restaurar': admin_ia_ajax_modelos_restaurar(); break;
            case 'modelos_editar': admin_ia_ajax_modelos_editar(); break;
            case 'modelos_status': admin_ia_ajax_modelos_status(); break;
            case 'modelos_padrao': admin_ia_ajax_modelos_padrao(); break;
        }

        interface_ajax_finalizar();
    } else {
                $_GESTOR['tailwind-page-bundle'] = true;
        admin_ia_interfaces_padroes();

        interface_iniciar();

        switch($_GESTOR['opcao']){
            case 'raiz': admin_ia_raiz(); break;
            case 'listar-servidores':
                admin_ia_listar();
            break;
            case 'adicionar-servidor':
                admin_ia_adicionar();
            break;
            case 'editar-servidor':
                admin_ia_editar();
            break;
            default: admin_ia_raiz(); break;
        }

        interface_finalizar();
    }
}

admin_ia_start();

?>

<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'usuarios-perfis';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/usuarios-perfis.json'), true);

function usuarios_perfis_filtrar_catalogo($evento, $linhas, $acao, $perfil = null){
	global $_GESTOR;
	gestor_incluir_biblioteca('hooks');
	return hook_apply_filters('usuarios-perfis', $evento, $linhas ?: [], [
		'acao' => $acao,
		'perfil' => $perfil,
		'linguagem' => $_GESTOR['linguagem-codigo'],
	]);
}

/** Filtro de HTML de extensão dentro do formulário. Listeners escapam seus próprios dados. */
function usuarios_perfis_opcoes_extra_render($perfil, $modulo, $acao): string {
	gestor_incluir_biblioteca('hooks');
	$html = hook_apply_filters('usuarios-perfis', 'modulo.opcoes-extra.render', '', $perfil, $modulo, $acao);
	return is_string($html) ? $html : '';
}

/** O catálogo já passou por modulos.validar-gravacao; o POST contém dados brutos. */
function usuarios_perfis_opcoes_extra_salvar($perfil, array $modulos, array $post): void {
	gestor_incluir_biblioteca('hooks');
	if (!hook_has_actions('usuarios-perfis', 'modulo.opcoes-extra.salvar')) return;

	foreach (array_unique(array_column($modulos, 'id')) as $modulo) {
		hook_do_action('usuarios-perfis', 'modulo.opcoes-extra.salvar', $perfil, $modulo, $post);
	}
}

function usuarios_perfis_pagina_inicial($caminho){
	global $_GESTOR;
	if(!is_scalar($caminho)) return null;
	$caminho = trim((string)$caminho);
	if($caminho === '') return null;
	$caminho = $caminho === '/' ? '/' : trim($caminho, '/').'/';
	$pagina = banco_select(Array(
		'unico' => true,
		'tabela' => 'paginas',
		'campos' => Array('caminho'),
		'extra' => "WHERE caminho='".banco_escape_field($caminho)."' AND status='A' AND language='".banco_escape_field(gestor_idioma_registro())."'"
	));
	return $pagina ? $pagina['caminho'] : null;
}

/**
 * REQ-297: normaliza a cota de sub-usuários. 0 = sem equipe, -1 = sem limite, N = assentos.
 */
function usuarios_perfis_max_sub_users($valor){
	$valor = is_scalar($valor) ? (int)$valor : 0;
	return max(-1, $valor);
}

/**
 * REQ-297: mantém o módulo Equipe no perfil só enquanto a equipe estiver ligada.
 *
 * É a chave e o limite que liberam a equipe: o administrador não precisa marcar o módulo à parte.
 */
function usuarios_perfis_equipe_modulo($perfil,$ativa){
	$perfil = banco_escape_field($perfil);
	$vinculo = banco_select(Array(
		'unico' => true,
		'tabela' => 'usuarios_perfis_modulos',
		'campos' => Array('id_usuarios_perfis_modulos'),
		'extra' => "WHERE perfil='".$perfil."' AND modulo='equipe'",
	));
	if($ativa && !$vinculo){
		banco_insert_name(Array(Array('perfil',$perfil),Array('modulo','equipe')),'usuarios_perfis_modulos');
	} else if(!$ativa && $vinculo){
		banco_delete('usuarios_perfis_modulos',"WHERE perfil='".$perfil."' AND modulo='equipe'");
	}
}

function usuarios_perfis_rotulo_pagina($pagina){
    return $pagina['nome'].' ('.$pagina['id'].' · '.$pagina['caminho'].')';
}

function usuarios_perfis_componente_pagina_inicial($selecionado = ''){
    global $_GESTOR;
    $selecionado = is_scalar($selecionado) ? trim((string)$selecionado) : '';
    $rotulo = $selecionado;
    if($selecionado !== ''){
        $paginas = banco_select_name(banco_campos_virgulas(Array('id', 'nome', 'caminho')), 'paginas',
            "WHERE caminho='".banco_escape_field($selecionado)."' AND status='A' AND language='".banco_escape_field(gestor_idioma_registro())."' LIMIT 1");
        if($paginas) $rotulo = usuarios_perfis_rotulo_pagina($paginas[0]);
    }
    $componente = gestor_componente(Array('id' => (function_exists('interface_componente_variante') ? interface_componente_variante('home-page-autocomplete') : 'home-page-autocomplete'), 'modulo' => $_GESTOR['modulo-id']));
    $valores = Array(
        '#home-page-selected-label#' => $rotulo,
        '#home-page-selected-value#' => $selecionado,
        '#home-page-search-placeholder#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-search-placeholder')),
        '#home-page-default-help#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-placeholder')),
        '#home-page-clear-label#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-clear-label')),
        '#home-page-no-results#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-no-results')),
        '#home-page-clear-hidden#' => $selecionado === '' ? 'hidden' : '',
    );
    foreach($valores as $marcador => $valor){
        $componente = modelo_var_troca_tudo($componente, $marcador,
            $marcador === '#home-page-clear-hidden#' ? $valor : htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'));
    }
    return $componente;
}

function usuarios_perfis_ajax_buscar_pagina_inicial(){
    global $_GESTOR;
    $busca = $_REQUEST['q'] ?? '';
    $busca = is_scalar($busca) ? trim((string)$busca) : '';
    $resultados = Array();
    if(mb_strlen($busca, 'UTF-8') >= 2){
        $busca = banco_escape_field(mb_substr($busca, 0, 100, 'UTF-8'));
        $idioma = banco_escape_field(gestor_idioma_registro());
        $paginas = banco_select_name(banco_campos_virgulas(Array('id', 'nome', 'caminho')), 'paginas',
            "WHERE status='A' AND language='".$idioma."' AND (nome LIKE '%".$busca."%' OR id LIKE '%".$busca."%' OR caminho LIKE '%".$busca."%') ORDER BY nome ASC LIMIT 20");
        foreach(($paginas ?: Array()) as $pagina){
            $resultados[] = Array('value' => $pagina['caminho'], 'name' => usuarios_perfis_rotulo_pagina($pagina));
        }
    }
    $_GESTOR['ajax-json'] = Array('status' => 'Ok', 'results' => $resultados);
}

function usuarios_perfis_adicionar(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Gravar registro no Banco
	
	if(isset($_GESTOR['adicionar-banco'])){
		$usuario = gestor_usuario();
		
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		));
		
		// ===== Definição do identificador
		
		$campos = null;
		$campo_sem_aspas_simples = false;
		
		$id = banco_identificador(Array(
			'id' => banco_escape_field($_REQUEST["nome"]),
			'tabela' => Array(
				'nome' => $modulo['tabela']['nome'],
				'campo' => $modulo['tabela']['id'],
				'id_nome' => $modulo['tabela']['id_numerico'],
				'where' => "language='".$_GESTOR['linguagem-codigo']."'",
			),
		));
		
		// ===== Campos gerais
		
		$campo_nome = "nome"; $post_nome = "nome"; 										if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "padrao"; $post_nome = "padrao"; $campo_valor = '1';				if($_REQUEST[$post_nome] == 'on'){		$campos[] = Array($campo_nome,$campo_valor,true);}
		$pagina_inicial = usuarios_perfis_pagina_inicial($_REQUEST['pagina_inicial'] ?? '');
		if($pagina_inicial !== null) $campos[] = Array('pagina_inicial', banco_escape_field($pagina_inicial));
		$campos[] = Array('max_sub_users', usuarios_perfis_max_sub_users($_REQUEST['max_sub_users'] ?? 0), true);
		$campos[] = Array('sub_users_active', ($_REQUEST['sub_users_active'] ?? '') === 'on' ? 1 : 0, true);

		// ===== Campos comuns
		
		$campo_nome = 'language '; $campo_valor = $_GESTOR['linguagem-codigo']; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = 'NOW()'; 	$campos[] = Array($campo_nome,$campo_valor,true);
		
		// ===== Remover o padrão do registro anterior.
		
		banco_update_campo('padrao','NULL',true);
		
		banco_update_executar($modulo['tabela']['nome'],"WHERE padrao IS NOT NULL");
		
		// ===== Inserir os dados novos no banco de dados.
		
		banco_insert_name
		(
			$campos,
			$modulo['tabela']['nome']
		);
		
		// ===== IDs dos módulos e módulos operações.
		
		$modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
			))
			,
			"modulos",
			"WHERE status='A'"
			." AND modulo_grupo_id!='bibliotecas'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
			." AND host IS NULL"
		);
		
		$modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
				'modulo_id',
			))
			,
			"modulos_operacoes",
			"WHERE status='A'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
		);
		
		$modulos = usuarios_perfis_filtrar_catalogo('modulos.validar-gravacao', $modulos, 'adicionar', $id);
		$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.validar-gravacao', $modulos_operacoes, 'adicionar', $id);

		// ===== Módulos
		
		$totalModulos = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos');
		$count = 1;
		
		for($i=1;$i<$totalModulos;$i++){
			if(isset($_REQUEST['modulo-'.$count]))
			if($_REQUEST['modulo-'.$count]){
				// ===== Procurar o módulo referido.
				
				$encontrou = false;
				$modulo_id = '';
				
				if($modulos){
					foreach($modulos as $mod){
						if($mod['id'] == $_REQUEST['modulo-'.$count]){
							$encontrou = true;
							$modulo_id = $mod['id'];
							break;
						}
					}
				}
				
				// ===== Caso tenha encontrado, inserir o mesmo como referência.
				
				if($encontrou){
					banco_insert_name_campo('perfil',$id);
					banco_insert_name_campo('modulo',$modulo_id);
					
					banco_insert_name
					(
						banco_insert_name_campos(),
						"usuarios_perfis_modulos"
					);
				}
			}
			
			$count++;
		}
		
		// ===== Operações
		
		$totalModulosOperacoes = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos-operacoes');
		$count = 1;
		
		for($i=1;$i<$totalModulosOperacoes;$i++){
			if(!empty($_REQUEST['operacao-'.$count])){
				// ===== Procurar a operação referido.
				
				$encontrou = false;
				$operacao_id = '';
				
				if($modulos_operacoes){
					foreach($modulos_operacoes as $operacao){
						if($operacao['id'] == $_REQUEST['operacao-'.$count]){
							$encontrou = true;
							$operacao_id = $operacao['id'];
							break;
						}
					}
				}
				
				// ===== Caso tenha encontrado, inserir o mesmo como referência.
				
				if($encontrou){
					banco_insert_name_campo('perfil',$id);
					banco_insert_name_campo('operacao',$operacao_id);
					
					banco_insert_name
					(
						banco_insert_name_campos(),
						"usuarios_perfis_modulos_operacoes"
					);
				}
			}
			
			$count++;
		}
		
		usuarios_perfis_equipe_modulo($id,($_REQUEST['sub_users_active'] ?? '') === 'on' && usuarios_perfis_max_sub_users($_REQUEST['max_sub_users'] ?? 0) !== 0);
		usuarios_perfis_opcoes_extra_salvar($id, $modulos, $_POST);
		
		// ===== Redirecionar
		
		gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Interface alterações na página
	
	$pagina = $_GESTOR['pagina'];
	
	$cel_nome = 'operacoes-items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'operacoes'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'grupo'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	
	$pagina = modelo_var_troca_tudo($pagina,"#modules-name#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'modules-name')));
	
	$cel_nome = 'grupo';
	$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-select-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-select-all')));
	$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-unselect-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-unselect-all')));
	
	$cel_nome = 'operacoes';
	$cel[$cel_nome] = modelo_var_troca($cel[$cel_nome],"#operacoes-nome#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'operations-modules-name')));
	
	// ===== Buscar no banco módulos / grupo de módulos
	
	$modulos_grupos = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id', // campo textual
			'nome',
		))
		,
		"modulos_grupos",
		"WHERE status='A'"
		." AND id!='bibliotecas'"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY CASE WHEN ordemMenu IS NULL THEN 1 ELSE 0 END, ordemMenu ASC, nome ASC"
	);
    
	$modulos = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id',
			'modulo_grupo_id', // campo textual
			'nome',
		))
		,
		"modulos",
		"WHERE status='A'"
		." AND modulo_grupo_id!='bibliotecas'"
		." AND host IS NULL"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY nome ASC"
	);
	
	$modulos_operacoes = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id',
			'modulo_id',
			'nome',
		))
		,
		"modulos_operacoes",
		"WHERE status='A'"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY nome ASC"
	);
	
	$modulos_grupos = usuarios_perfis_filtrar_catalogo('grupos.listar', $modulos_grupos, 'adicionar');
	$modulos = usuarios_perfis_filtrar_catalogo('modulos.listar', $modulos, 'adicionar');
	$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.listar', $modulos_operacoes, 'adicionar');

	// ===== Caso encontre, monte o html com todos os módulos em seus grupos
	
	if($modulos_grupos){
		$count = 1;
		$count_operacoes = 1;
		$cel_nome = 'grupo';
		$cel_nome_2 = 'items';
		$cel_nome_3 = 'operacoes';
		$cel_nome_4 = 'operacoes-items';
		
		foreach($modulos_grupos as $mg){
			$modulo_grupo_id = $mg['id']; // campo textual
			$found = false;
            
			$cel_aux = $cel[$cel_nome];
            
			$cel_aux = modelo_var_troca($cel_aux,"#module-grup-name#",$mg['nome']);
            
			if($modulos){
				foreach($modulos as $m){
					if($m['modulo_grupo_id'] == $modulo_grupo_id){
						$cel_aux_2 = $cel[$cel_nome_2];
						
						// ===== Operações
						
						$found_operacao = false;
						$cel_aux_op = $cel[$cel_nome_3];
						
						if($modulos_operacoes){
							foreach($modulos_operacoes as $mo){
								if($mo['modulo_id'] == $m['id']){
									$cel_aux_op_2 = $cel[$cel_nome_4];
					
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-label#",$mo['nome']);
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-id#",$mo['id']);
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-num#",$count_operacoes);
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-checked#",'');
									
									$cel_aux_op = modelo_var_in($cel_aux_op,'<!-- '.$cel_nome_4.' -->',$cel_aux_op_2);
									
									$count_operacoes++;
									$found_operacao = true;
								}
							}
						}
						
						if($found_operacao){
							$cel_aux_2 = modelo_var_in($cel_aux_2,'<!-- '.$cel_nome_3.' -->',$cel_aux_op);
						}
						
						// ===== Módulo
		
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#module-label#",htmlspecialchars((string)$m['nome'],ENT_QUOTES,'UTF-8'));
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#id#",$m['id']);
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#num#",$count);
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#checked#",'');
						$cel_aux_2 = modelo_var_troca($cel_aux_2,'<!-- modulo-opcoes-extra -->',usuarios_perfis_opcoes_extra_render(null, $m['id'], 'adicionar'));
						
						$cel_aux = modelo_var_in($cel_aux,'<!-- '.$cel_nome_2.' -->',$cel_aux_2);
						
						$count++;
						$found = true;
					}
				}
			}
			
			$cel_aux = modelo_var_troca($cel_aux,'<!-- '.$cel_nome_2.' -->','');
			
			if($found){
				$pagina = modelo_var_in($pagina,'<!-- '.$cel_nome.' -->',$cel_aux);
			}
		}
		
		gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos',$count);
		gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos-operacoes',$count_operacoes);
		
		$pagina = modelo_var_troca($pagina,'<!-- '.$cel_nome.' -->','');
	}
	
	// ===== Atualizar página
	
	$_GESTOR['pagina'] = modelo_var_troca_tudo($pagina, '#home-page-autocomplete#', usuarios_perfis_componente_pagina_inicial());
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#max-sub-users#', '0');
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#sub-users-active-checked#', '');
	
	// ===== Interface adicionar finalizar opções
	
	$_GESTOR['interface']['adicionar']['finalizar'] = Array(
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		)
	);
}

function usuarios_perfis_editar(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do 
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para editar.
	
	$camposBanco = Array(
		'nome',
		'padrao',
		'pagina_inicial',
		'max_sub_users',
		'sub_users_active',
		$modulo['tabela']['id_numerico'],
	);
	
	$camposBancoPadrao = Array(
		$modulo['tabela']['status'],
		$modulo['tabela']['versao'],
		$modulo['tabela']['data_criacao'],
		$modulo['tabela']['data_modificacao'],
	);
	
	$camposBancoEditar = array_merge($camposBanco,$camposBancoPadrao);
	$camposBancoAntes = $camposBanco;
	
	// ===== Gravar Atualizações no Banco
	
	if(isset($_GESTOR['atualizar-banco'])){
		// ===== Recuperar o estado dos dados do banco de dados antes de editar.
		
		if(!banco_select_campos_antes_iniciar(
			banco_campos_virgulas($camposBancoAntes)
			,
			$modulo['tabela']['nome'],
			"WHERE ".$modulo['tabela']['id']."='".$id."'"
			." AND ".$modulo['tabela']['status']."!='D'"
		)){
			interface_alerta(Array(
				'redirect' => true,
				'msg' => gestor_variaveis(Array('modulo' => 'interface','id' => 'alert-database-field-before-error'))
			));
			
			gestor_redirecionar_raiz();
		}
		
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		));
		
		// ===== Valores padrões da tabela e regras para o campo nome
		
		$editar = Array(
			'tabela' => $modulo['tabela']['nome'],
			'extra' => "WHERE ".$modulo['tabela']['id']."='".$id."' AND ".$modulo['tabela']['status']."!='D'",
		);
		
		$campo_nome = "nome"; $request_name = 'nome'; $alteracoes_name = 'name'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; if(!isset($_REQUEST['_gestor-nao-alterar-id'])){$alterar_id = true;} $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		
		// ===== Se mudar o nome, mudar o identificador do registro
		
		if(isset($alterar_id)){
			$id_novo = banco_identificador(Array(
				'id' => banco_escape_field($_REQUEST["nome"]),
				'tabela' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campo' => $modulo['tabela']['id'],
					'id_nome' => $modulo['tabela']['id_numerico'],
					'id_valor' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
					'where' => "language='".gestor_idioma_registro()."'",
				),
			));
			
			$alteracoes_name = 'id'; $alteracoes[] = Array('campo' => 'field-id', 'valor_antes' => $id,'valor_depois' => $id_novo);
			$campo_nome = $modulo['tabela']['id']; $editar['dados'][] = $campo_nome."='" . $id_novo . "'";
			$_GESTOR['modulo-registro-id'] = $id_novo;
		}
		
		// ===== Atualização dos demais campos.
		
		$campo_nome = "padrao"; $request_name = 'padrao'; $alteracoes_name = 'default'; if(banco_select_campos_antes($campo_nome) != ($_REQUEST[$request_name] == 'on' ? '1' : NULL)){
			$editar['dados'][] = $campo_nome."=" . ($_REQUEST[$request_name] == 'on' ? '1' : 'NULL');
			$alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'filtro' => 'checkbox','valor_antes' => (banco_select_campos_antes($campo_nome) ? '1' : '0'),'valor_depois' => ($_REQUEST[$request_name] == 'on' ? '1' : '0'));
			
			$padrao = true;
		}
		$pagina_inicial = usuarios_perfis_pagina_inicial($_REQUEST['pagina_inicial'] ?? '');
		if(banco_select_campos_antes('pagina_inicial') !== $pagina_inicial){
			$editar['dados'][] = 'pagina_inicial='.($pagina_inicial === null ? 'NULL' : "'".banco_escape_field($pagina_inicial)."'");
		}
		$max_sub_users = usuarios_perfis_max_sub_users($_REQUEST['max_sub_users'] ?? 0);
		if((int)banco_select_campos_antes('max_sub_users') !== $max_sub_users){
			$editar['dados'][] = 'max_sub_users='.$max_sub_users;
			$alteracoes[] = Array('campo' => 'form-max-sub-users-label', 'valor_antes' => (int)banco_select_campos_antes('max_sub_users'),'valor_depois' => $max_sub_users);

			$alterouCota = true;
		}
		$sub_users_active = ($_REQUEST['sub_users_active'] ?? '') === 'on' ? 1 : 0;
		if((int)banco_select_campos_antes('sub_users_active') !== $sub_users_active){
			$editar['dados'][] = 'sub_users_active='.$sub_users_active;
			$alteracoes[] = Array('campo' => 'form-sub-users-active-label', 'filtro' => 'checkbox', 'valor_antes' => (string)(int)banco_select_campos_antes('sub_users_active'),'valor_depois' => (string)$sub_users_active);

			$alterouCota = true;
		}

		// ===== Pegar os dados atuais do registro no banco de dados.
		
		$retorno_bd = banco_select_editar
		(
			banco_campos_virgulas(Array(
				$modulo['tabela']['id_numerico'],
			))
			,
			$modulo['tabela']['nome'],
			"WHERE ".$modulo['tabela']['id']."='".$id."'"
			." AND ".$modulo['tabela']['status']."!='D'"
		);
		
		$id_numerico = (isset($retorno_bd[$modulo['tabela']['id_numerico']]) ? $retorno_bd[$modulo['tabela']['id_numerico']] : '');
		
		$usuarios_perfis_modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo',
			))
			,
			"usuarios_perfis_modulos",
			"WHERE perfil='".$id."'"
		);
		
		$usuarios_perfis_modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'operacao',
			))
			,
			"usuarios_perfis_modulos_operacoes",
			"WHERE perfil='".$id."'"
		);
		
		// ===== IDs dos módulos e módulos operações.
		
		$modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
				'nome',
			))
			,
			"modulos",
			"WHERE status='A'"
			." AND modulo_grupo_id!='bibliotecas'"
			." AND host IS NULL"
			." AND language='".gestor_idioma_registro()."'"
		);
		
		$modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo_id',
				'id',
				'nome',
			))
			,
			"modulos_operacoes",
			"WHERE status='A'"
			." AND language='".gestor_idioma_registro()."'"
		);
		
		$modulos = usuarios_perfis_filtrar_catalogo('modulos.validar-gravacao', $modulos, 'editar', $id);
		$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.validar-gravacao', $modulos_operacoes, 'editar', $id);

		// ===== Varrer todos os inputs enviados
		
		$numModulos = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos');
		$numModulosOperacoes = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos-operacoes');
		$modulosAtivos = Array();
		$modulosOperacoesAtivos = Array();
		$modulosIncluidos = Array();
		$modulosRemovidos = Array();
		$modulosOperacoesIncluidos = Array();
		$modulosOperacoesRemovidos = Array();
		
		// ===== Módulos
		
		for($i=1;$i<$numModulos;$i++){
			if(isset($_REQUEST['modulo-'.$i]))
			if($_REQUEST['modulo-'.$i]){
				// ===== Procurar o módulo referido e marcar como ativo.
				
				$encontrou = false;
				$modulo_id = '';
				
				if($modulos){
					foreach($modulos as $mod){
						if($mod['id'] == $_REQUEST['modulo-'.$i]){
							$encontrou = true;
							$modulo_id = $mod['id'];
							$modulosAtivos[$modulo_id] = true;
							break;
						}
					}
				}
				
				if($encontrou){
					// ===== Verificar se o módulo já estava ativo.
					
					$jaEstavaAtivo = false;
					
					if($usuarios_perfis_modulos)
					foreach($usuarios_perfis_modulos as $upm){
						if($upm['modulo'] == $modulo_id){
							$jaEstavaAtivo = true;
							break;
						}
					}
					
					if(!$jaEstavaAtivo){
						// ===== Caso tenha encontrado e não estiver ativo, inserir o mesmo como referência.
						
						banco_insert_name_campo('perfil',$id);
						banco_insert_name_campo('modulo',$modulo_id);
						
						banco_insert_name
						(
							banco_insert_name_campos(),
							"usuarios_perfis_modulos"
						);
						
						$modulosIncluidos[$modulo_id] = true;
						$alterouModulos = true;
					}
				}
			}
		}
		
		if($usuarios_perfis_modulos)
		foreach($usuarios_perfis_modulos as $upm){
			// ===== Procurar os módulos que devem ser excluídos.
			
			$encontrou = false;
			
			foreach($modulosAtivos as $modulo_id => $val){
				if($upm['modulo'] == $modulo_id){
					$encontrou = true;
					break;
				}
			}
			
			// ===== Caso não tenha encontrado, excluir o mesmo como referência.
			
			if(!$encontrou){
				banco_delete
				(
					"usuarios_perfis_modulos",
					"WHERE perfil='".$id."'"
					." AND modulo='".banco_escape_field($upm['modulo'])."'"
				);
				
				$alterouModulos = true;
				$modulosRemovidos[$upm['modulo']] = true;
			}
		}
		
		// ===== Operações
		
		for($i=1;$i<$numModulosOperacoes;$i++){
			if(!empty($_REQUEST['operacao-'.$i])){
				// ===== Procurar a operação referida e marcar como ativo.
				
				$encontrou = false;
				$operacao_id = '';
				
				if($modulos_operacoes){
					foreach($modulos_operacoes as $modulo_operacao){
						if($modulo_operacao['id'] == $_REQUEST['operacao-'.$i]){
							$encontrou = true;
							$operacao_id = $modulo_operacao['id'];
							$modulosOperacoesAtivos[$operacao_id] = true;
							break;
						}
					}
				}
				
				if($encontrou){
					// ===== Verificar se a operação já estava ativa.
					
					$jaEstavaAtivo = false;
					
					if($usuarios_perfis_modulos_operacoes)
					foreach($usuarios_perfis_modulos_operacoes as $upmo){
						if($upmo['operacao'] == $operacao_id){
							$jaEstavaAtivo = true;
							break;
						}
					}
					
					if(!$jaEstavaAtivo){
						// ===== Caso tenha encontrado, inserir o mesmo como referência.
						
						banco_insert_name_campo('perfil',$id);
						banco_insert_name_campo('operacao',$operacao_id);
						
						banco_insert_name
						(
							banco_insert_name_campos(),
							"usuarios_perfis_modulos_operacoes"
						);
						
						$modulosOperacoesIncluidos[$operacao_id] = true;
						$alterouModulosOperacoes = true;
					}
				}
			}
		}
		
		if($usuarios_perfis_modulos_operacoes)
		foreach($usuarios_perfis_modulos_operacoes as $upmo){
			$encontrou = false;
			
			foreach($modulosOperacoesAtivos as $operacao_id => $val){
				if($upmo['operacao'] == $operacao_id){
					$encontrou = true;
					break;
				}
			}
			
			if(!$encontrou){
				banco_delete
				(
					"usuarios_perfis_modulos_operacoes",
					"WHERE perfil='".$id."'"
					." AND operacao='".banco_escape_field($upmo['operacao'])."'"
				);
				
				$alterouModulosOperacoes = true;
				$modulosOperacoesRemovidos[$upmo['operacao']] = true;
			}
		}
		
		usuarios_perfis_equipe_modulo($id,$sub_users_active === 1 && $max_sub_users !== 0);
		
		// ===== Se houve alterações, modificar no banco de dados junto com campos padrões de atualização
		
		if(isset($editar['dados']) || isset($alterouModulos) || isset($alterouModulosOperacoes)){
			// ===== Remover o padrão do registro anterior.
			
			if(isset($padrao)){
				banco_update_campo('padrao','NULL',true);
				
				banco_update_executar($modulo['tabela']['nome'],"WHERE padrao IS NOT NULL");
			}

			// ===== REQ-297: um perfil tem uma linha por idioma e o usuário aponta para uma delas; a cota
			//       é do perfil, então vale para todas.

			if(isset($alterouCota)){
				banco_update_campo('max_sub_users',$max_sub_users,true);
				banco_update_campo('sub_users_active',$sub_users_active,true);

				banco_update_executar($modulo['tabela']['nome'],"WHERE ".$modulo['tabela']['id']."='".banco_escape_field($id)."'");
			}

			// ===== Atualizar versão e data.
			
			$campo_nome = $modulo['tabela']['versao']; $editar['dados'][] = $campo_nome." = ".$campo_nome." + 1";
			$campo_nome = $modulo['tabela']['data_modificacao']; $editar['dados'][] = $campo_nome."=NOW()";
			
			// ===== Executar edição no banco de dados.
			
			$editar['sql'] = banco_campos_virgulas($editar['dados']);
			
			if($editar['sql']){
				banco_update
				(
					$editar['sql'],
					$editar['tabela'],
					$editar['extra']
				);
			}
			$editar = false;
			
			// ===== Alterou os módulos, adicionar no histórico quais
			
			if(isset($alterouModulos) || isset($alterouModulosOperacoes)){
				// ===== Variáveis de controle.
				
				$historicoModulosIncluidos = Array();
				$historicoModulosOperacoesIncluidos = Array();
				$historicoModulosRemovidos = Array();
				$historicoModulosOperacoesRemovidos = Array();
				
				// ====== Histórico dos módulos operações incluídos.
				
				if(count($modulosOperacoesIncluidos) > 0){
					foreach($modulosOperacoesIncluidos as $operacao_id => $val){
						if($modulos_operacoes)
						foreach($modulos_operacoes as $mo){
							if($operacao_id == $mo['id']){
								$found = false;
								
								if($modulos)
								foreach($modulos as $m){
									if($m['id'] == $mo['modulo_id']){
										$found = true;
										break;
									}
								}
								
								if($found){
									if(!$historicoModulosOperacoesIncluidos[$m['id']]){
										$historicoModulosOperacoesIncluidos[$m['id']]['nome'] = $m['nome'];
									}
									
									$historicoModulosOperacoesIncluidos[$m['id']]['operacoes'][] = Array(
										'nome' => $mo['nome'],
									);
								}
								
								break;
							}
						}
					}
				}
				
				// ====== Histórico dos módulos incluídos.
				
				if(count($modulosIncluidos) > 0){
					foreach($modulosIncluidos as $modulo_id => $val){
						if($modulos)
						foreach($modulos as $m){
							if($modulo_id == $m['id']){
								if(!$historicoModulosIncluidos[$m['id']]){
									$historicoModulosIncluidos[$m['id']]['nome'] = $m['nome'];
								}
							}
						}
					}
				}
				
				// ====== Histórico dos módulos operações removidos.
				
				if(count($modulosOperacoesRemovidos) > 0){
					foreach($modulosOperacoesRemovidos as $operacao_id => $val){
						if($modulos_operacoes)
						foreach($modulos_operacoes as $mo){
							if($operacao_id == $mo['id']){
								$found = false;
								
								if($modulos)
								foreach($modulos as $m){
									if($m['id'] == $mo['modulo_id']){
										$found = true;
										break;
									}
								}
								
								if($found){
									if(!$historicoModulosOperacoesRemovidos[$m['id']]){
										$historicoModulosOperacoesRemovidos[$m['id']]['nome'] = $m['nome'];
									}
									
									$historicoModulosOperacoesRemovidos[$m['id']]['operacoes'][] = Array(
										'nome' => $mo['nome'],
									);
								}
								
								break;
							}
						}
					}
				}
				
				// ====== Histórico dos módulos removidos.
				
				if(count($modulosRemovidos) > 0){
					foreach($modulosRemovidos as $modulo_id => $val){
						if($modulos)
						foreach($modulos as $m){
							if($modulo_id == $m['id']){
								if(!$historicoModulosRemovidos[$m['id']]){
									$historicoModulosRemovidos[$m['id']]['nome'] = $m['nome'];
								}
							}
						}
					}
				}
				
				// ===== Montar valor_antes do histórico
				
				$modulosAntes = '';
				$operacoesRemovidosFlag = false;
				$modulosRemovidosFlag = false;
				
				if(count($historicoModulosOperacoesRemovidos) > 0){
					$modulosAntes = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					
					foreach($historicoModulosOperacoesRemovidos as $modulo_id => $mo){
						$operacoesTxt = '';
						
						if(isset($mo['operacoes'])){
							$operacoesTxt = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-operations'));
							$operacoesFlag = false;
							
							foreach($mo['operacoes'] as $op){
								$operacoesTxt = modelo_var_in($operacoesTxt,'#operacoes#',($operacoesFlag ? ', ':'').$op['nome']);
								$operacoesFlag = true;
							}
							
							$operacoesTxt = modelo_var_troca($operacoesTxt,'#operacoes#','');
						}
						
						$modulosAntes = modelo_var_in($modulosAntes,'#modulos-operacoes#',($operacoesRemovidosFlag ? ', ':'') . $mo['nome'] . (strlen($operacoesTxt) > 0 ? ' ':'') . $operacoesTxt);
						$operacoesRemovidosFlag = true;
					}
				}
				
				if(count($historicoModulosRemovidos) > 0){
					if(strlen($modulosAntes) == 0){
						$modulosAntes = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					}
					
					foreach($historicoModulosRemovidos as $modulo_id => $mo){
						$modulosAntes = modelo_var_in($modulosAntes,'#modulos#',($modulosRemovidosFlag ? ', ':'') . $mo['nome']);
						$modulosRemovidosFlag = true;
					}
				}
				
				if($operacoesRemovidosFlag){
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos-operacoes#','');
				} else {
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos-operacoes#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				if($modulosRemovidosFlag){
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos#','');
				} else {
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				// ===== Montar valor_depois do hostórico
				
				$modulosDepois = '';
				$operacoesIncluidosFlag = false;
				$modulosIncluidosFlag = false;
				
				if(count($historicoModulosOperacoesIncluidos) > 0){
					$modulosDepois = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					
					foreach($historicoModulosOperacoesIncluidos as $modulo_id => $mo){
						$operacoesTxt = '';
						
						if(isset($mo['operacoes'])){
							$operacoesTxt = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-operations'));
							$operacoesFlag = false;
							
							foreach($mo['operacoes'] as $op){
								$operacoesTxt = modelo_var_in($operacoesTxt,'#operacoes#',($operacoesFlag ? ', ':'').$op['nome']);
								$operacoesFlag = true;
							}
							
							$operacoesTxt = modelo_var_troca($operacoesTxt,'#operacoes#','');
						}
						
						$modulosDepois = modelo_var_in($modulosDepois,'#modulos-operacoes#',($operacoesIncluidosFlag ? ', ':'') . $mo['nome'] . (strlen($operacoesTxt) > 0 ? ' ':'') . $operacoesTxt);
						$operacoesIncluidosFlag = true;
					}
				}
				
				if(count($historicoModulosIncluidos) > 0){
					if(strlen($modulosDepois) == 0){
						$modulosDepois = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					}
					
					foreach($historicoModulosIncluidos as $modulo_id => $mo){
						$modulosDepois = modelo_var_in($modulosDepois,'#modulos#',($modulosIncluidosFlag ? ', ':'') . $mo['nome']);
						$modulosIncluidosFlag = true;
					}
				}
				
				if($operacoesIncluidosFlag){
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos-operacoes#','');
				} else {
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos-operacoes#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				if($modulosIncluidosFlag){
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos#','');
				} else {
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				// ===== Finalizar montagem do histórico
				
				if(strlen($modulosDepois) == 0){
					$modulosDepois = gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence'));
				}
				
				if(strlen($modulosAntes) == 0){
					$modulosAntes = gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence'));
				}
				
				$alteracoes[] = Array('opcao' => 'usuarios-perfis','campo' => 'modules-name','valor_antes' => $modulosAntes,'valor_depois' => $modulosDepois);
			}
			
			// ===== Incluir no histórico as alterações.
			
			interface_historico_incluir(Array(
				'alteracoes' => $alteracoes,
			));
			
			// ===== Se alterou o id, atualizar as referências dos mesmos nas tabelas.
			
			if(isset($id_novo)){
				banco_update_campo('perfil',$id_novo);
				banco_update_executar('usuarios_perfis_modulos',"WHERE perfil='".$id."'");
				
				banco_update_campo('perfil',$id_novo);
				banco_update_executar('usuarios_perfis_modulos_operacoes',"WHERE perfil='".$id."'");
			}
		}
		
		// ===== Reler URL.
		
		usuarios_perfis_opcoes_extra_salvar($id_novo ?? $id, $modulos, $_POST);
		gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.(isset($id_novo) ? $id_novo : $id)));
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Selecionar dados do banco de dados
	
	$retorno_bd = banco_select_editar
	(
		banco_campos_virgulas($camposBancoEditar)
		,
		$modulo['tabela']['nome'],
		"WHERE ".$modulo['tabela']['id']."='".$id."'"
		." AND ".$modulo['tabela']['status']."!='D'"
	);
	
	if($_GESTOR['banco-resultado']){
		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		$id_numerico = (isset($retorno_bd[$modulo['tabela']['id_numerico']]) ? $retorno_bd[$modulo['tabela']['id_numerico']] : '');
		$padrao = (isset($retorno_bd['padrao']) ? true : false);
		
		// REQ-353 C-MODBC-001: perfis de equipe (REQ-298) têm o nome escolhido pelo titular da conta,
		// não pelo administrador; o valor entra em `value="…"`.
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',str_replace('@[[', '&#64;[[', htmlspecialchars((string)$nome, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#padrao-checked#',($padrao ? 'checked' : ''));
		
		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
		
		// ===== Interface alterações na página
		
		$pagina = $_GESTOR['pagina'];
		
		$cel_nome = 'operacoes-items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		$cel_nome = 'operacoes'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		$cel_nome = 'items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		$cel_nome = 'grupo'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		
		$pagina = modelo_var_troca_tudo($pagina,"#modules-name#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'modules-name')));
		
		$cel_nome = 'grupo';
		$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-select-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-select-all')));
		$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-unselect-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-unselect-all')));
		
		$cel_nome = 'operacoes';
		$cel[$cel_nome] = modelo_var_troca($cel[$cel_nome],"#operacoes-nome#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'operations-modules-name')));
		
		// ===== Buscar no banco módulos / grupo de módulos
		
				$modulos_grupos = banco_select_name
				(
					banco_campos_virgulas(Array(
						'id', // campo textual
						'nome',
					))
					,
					"modulos_grupos",
					"WHERE status='A'"
					." AND id!='bibliotecas'"
					." AND language='".gestor_idioma_registro()."'"
					." ORDER BY CASE WHEN ordemMenu IS NULL THEN 1 ELSE 0 END, ordemMenu ASC, nome ASC"
				);
        
				$modulos = banco_select_name
				(
					banco_campos_virgulas(Array(
						'modulo_grupo_id', // campo textual
						'nome',
						'id',
					))
					,
					"modulos",
					"WHERE status='A'"
					." AND modulo_grupo_id!='bibliotecas'"
					." AND host IS NULL"
					." AND language='".gestor_idioma_registro()."'"
					." ORDER BY nome ASC"
				);
		
		$modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo_id',
				'nome',
				'id',
			))
			,
			"modulos_operacoes",
			"WHERE status='A'"
			." AND language='".gestor_idioma_registro()."'"
			." ORDER BY nome ASC"
		);
		
		$usuarios_perfis_modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo',
			))
			,
			"usuarios_perfis_modulos",
			"WHERE perfil='".$id."'"
		);
		
		$usuarios_perfis_modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'operacao',
			))
			,
			"usuarios_perfis_modulos_operacoes",
			"WHERE perfil='".$id."'"
		);
		
		// ===== Caso encontre, monte o html com todos os módulos em seus grupos
		
		$modulos_grupos = usuarios_perfis_filtrar_catalogo('grupos.listar', $modulos_grupos, 'editar', $id);
		$modulos = usuarios_perfis_filtrar_catalogo('modulos.listar', $modulos, 'editar', $id);
		$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.listar', $modulos_operacoes, 'editar', $id);

		if($modulos_grupos){
			$count = 1;
			$count_operacoes = 1;
			$cel_nome = 'grupo';
			$cel_nome_2 = 'items';
			$cel_nome_3 = 'operacoes';
			$cel_nome_4 = 'operacoes-items';
			$modulosAntes = '';
			$modulosOperacoesAntes = '';
			
			foreach($modulos_grupos as $mg){
				$modulo_grupo_id = $mg['id']; // campo textual
				$found = false;
                
				$cel_aux = $cel[$cel_nome];
                
				$cel_aux = modelo_var_troca($cel_aux,"#module-grup-name#",$mg['nome']);
                
				if($modulos){
					foreach($modulos as $m){
						if($m['modulo_grupo_id'] == $modulo_grupo_id){
							$cel_aux_2 = $cel[$cel_nome_2];
			
							// ===== Operações
							
							$found_operacao = false;
							$cel_aux_op = $cel[$cel_nome_3];
							
							if($modulos_operacoes){
								foreach($modulos_operacoes as $mo){
									if($mo['modulo_id'] == $m['id']){
										$cel_aux_op_2 = $cel[$cel_nome_4];
						
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-label#",$mo['nome']);
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-id#",$mo['id']);
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-num#",$count_operacoes);
										
										$operacaoChecked = '';
										
										if($usuarios_perfis_modulos_operacoes)
										foreach($usuarios_perfis_modulos_operacoes as $upmo){
											if($upmo['operacao'] == $mo['id']){
												$operacaoChecked = 'checked';
												break;
											}
										}
										
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-checked#",$operacaoChecked);
										
										$cel_aux_op = modelo_var_in($cel_aux_op,'<!-- '.$cel_nome_4.' -->',$cel_aux_op_2);
										
										$count_operacoes++;
										$found_operacao = true;
									}
								}
							}
							
							if($found_operacao){
								$cel_aux_2 = modelo_var_in($cel_aux_2,'<!-- '.$cel_nome_3.' -->',$cel_aux_op);
							}
							
							// ===== Módulo
			
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#module-label#",htmlspecialchars((string)$m['nome'],ENT_QUOTES,'UTF-8'));
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#id#",$m['id']);
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#num#",$count);
							
							$checked = '';
							
							if($usuarios_perfis_modulos)
							foreach($usuarios_perfis_modulos as $upm){
								if($upm['modulo'] == $m['id']){
									$checked = 'checked';
									break;
								}
							}
							
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#checked#",$checked);
							$cel_aux_2 = modelo_var_troca($cel_aux_2,'<!-- modulo-opcoes-extra -->',usuarios_perfis_opcoes_extra_render($id, $m['id'], 'editar'));
							
							$cel_aux = modelo_var_in($cel_aux,'<!-- '.$cel_nome_2.' -->',$cel_aux_2);
							
							$count++;
							$found = true;
						}
					}
				}
				
				$cel_aux = modelo_var_troca($cel_aux,'<!-- '.$cel_nome_2.' -->','');
				
				if($found){
					$pagina = modelo_var_in($pagina,'<!-- '.$cel_nome.' -->',$cel_aux);
				}
			}
			
			$pagina = modelo_var_troca($pagina,'<!-- '.$cel_nome.' -->','');
			
			gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos',$count);
			gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos-operacoes',$count_operacoes);
		}
		
		// ===== Atualizar página
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($pagina, '#home-page-autocomplete#', usuarios_perfis_componente_pagina_inicial($retorno_bd['pagina_inicial'] ?? ''));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#max-sub-users#', (string)(int)($retorno_bd['max_sub_users'] ?? 0));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#sub-users-active-checked#', (!empty($retorno_bd['sub_users_active']) ? 'checked' : ''));
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Interface editar finalizar opções
	
	$_GESTOR['interface']['editar']['finalizar'] = Array(
		'id' => $id,
		'metaDados' => $metaDados,
		'banco' => Array(
			'nome' => $modulo['tabela']['nome'],
			'id' => $modulo['tabela']['id'],
			'status' => $modulo['tabela']['status'],
		),
		'botoes' => Array(
			'adicionar' => Array(
				'url' => $_GESTOR['url-raiz'].$_GESTOR['modulo-id'].'/adicionar/',
				'rotulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-insert')),
				'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-insert')),
				'icon' => 'plus circle',
				'cor' => 'blue',
			),
			'status' => Array(
				'url' => $_GESTOR['url-raiz'].$_GESTOR['modulo-id'].'/?opcao=status&'.$modulo['tabela']['status'].'='.($status_atual == 'A' ? 'I' : 'A' ).'&'.$modulo['tabela']['id'].'='.$id.'&redirect='.urlencode($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id),
				'rotulo' => ($status_atual == 'A' ? gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-desactive')) : gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-active')) ),
				'tooltip' => ($status_atual == 'A' ? gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-desactive')) : gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-active'))),
				'icon' => ($status_atual == 'A' ? 'eye' : 'eye slash' ),
				'cor' => ($status_atual == 'A' ? 'green' : 'brown' ),
			),
			'excluir' => Array(
				'url' => $_GESTOR['url-raiz'].$_GESTOR['modulo-id'].'/?opcao=excluir&'.$modulo['tabela']['id'].'='.$id,
				'rotulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-delete')),
				'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-delete')),
				'icon' => 'trash alternate',
				'cor' => 'red',
			),
		),
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		)
	);
}

function usuarios_perfis_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	switch($_GESTOR['opcao']){
		case 'listar':
			$_GESTOR['tailwind-page-bundle'] = true; // req-224: listagem Tailwind com bundle
			$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar'] = Array(
				'banco' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campos' => Array(
						'nome',
						'padrao',
						$modulo['tabela']['data_criacao'],
						$modulo['tabela']['data_modificacao'],
					),
					'id' => $modulo['tabela']['id'],
					'status' => $modulo['tabela']['status'],
					'listar_idiomas' => true,
					'where' => "id_usuarios_dono IS NULL",
				),
				'tabela' => Array(
					'rodape' => true,
					'colunas' => Array(
						Array(
							'id' => 'nome',
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-name')),
							'ordenar' => 'asc',
						),
						Array(
							'id' => 'padrao',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-default-label')),
							'formatar' => Array(
								'valor_substituir_por_rotulo' => Array(
									Array(
										'valor' => '1',
										'rotulo' => '<b><span class="ui text blue">Sim</span></b>',
									),
								),
								'valor_senao_existe' => '<b><span class="ui text grey">Não</span></b>',
							)
						),
						Array(
							'id' => $modulo['tabela']['data_criacao'],
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),
							'formatar' => 'dataHora',
							'nao_procurar' => true,
						),
						Array(
							'id' => $modulo['tabela']['data_modificacao'],
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),
							'formatar' => 'dataHora',
							'nao_procurar' => true,
						),
					),
				),
				'opcoes' => Array(
					'editar' => Array(
						'url' => 'editar/',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-edit')),
						'icon' => 'edit',
						'cor' => 'basic blue',
					),
					'ativar' => Array(
						'opcao' => 'status',
						'status_atual' => 'I',
						'status_mudar' => 'A',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-active')),
						'icon' => 'eye slash',
						'cor' => 'basic brown',
					),
					'desativar' => Array(
						'opcao' => 'status',
						'status_atual' => 'A',
						'status_mudar' => 'I',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-desactive')),
						'icon' => 'eye',
						'cor' => 'basic green',
					),
					'excluir' => Array(
						'opcao' => 'excluir',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-delete')),
						'icon' => 'trash alternate',
						'cor' => 'basic red',
					),
				),
				'botoes' => Array(
					'adicionar' => Array(
						'url' => 'adicionar/',
						'rotulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-insert')),
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-insert')),
						'icon' => 'plus circle',
						'cor' => 'blue',
					),
				),
	'resources' => [
		'pt-br' => [
			'layouts' => [],
			'pages' => [
			    [
			        'name' => 'Usuários Perfis',
			        'id' => 'usuarios-perfis',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'usuarios-perfis/',
			        'type' => 'system',
			        'option' => 'listar',
			        'root' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => 'd41d8cd98f00b204e9800998ecf8427e',
			        ],
			    ],
			    [
			        'name' => 'Usuários Perfis - Adicionar',
			        'id' => 'usuarios-perfis-adicionar',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'usuarios-perfis/adicionar/',
			        'type' => 'system',
			        'option' => 'adicionar',
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '7c4ceb5911b832310b04ccdc267707a4',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '7c4ceb5911b832310b04ccdc267707a4',
			        ],
			    ],
			    [
			        'name' => 'Usuários Perfis - Editar',
			        'id' => 'usuarios-perfis-editar',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'usuarios-perfis/editar/',
			        'type' => 'system',
			        'option' => 'editar',
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '886ad1f0a721251fceb0b87516dbf9eb',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '886ad1f0a721251fceb0b87516dbf9eb',
			        ],
			    ],
			],
			'components' => [],
		],
	],
			);
		break;
	}
}

// ==== Start

function usuarios_perfis_start(){
	global $_GESTOR;
	
	gestor_incluir_bibliotecas();
	
	if($_GESTOR['ajax']){
		interface_ajax_iniciar();
		
		switch($_GESTOR['ajax-opcao']){
			case 'buscar-pagina-inicial': usuarios_perfis_ajax_buscar_pagina_inicial(); break;
		}
		
		interface_ajax_finalizar();
	} else {
		usuarios_perfis_interfaces_padroes();
		
		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			case 'adicionar': usuarios_perfis_adicionar(); break;
			case 'editar': usuarios_perfis_editar(); break;
		}
		
		interface_finalizar();
	}
}

usuarios_perfis_start();

?>

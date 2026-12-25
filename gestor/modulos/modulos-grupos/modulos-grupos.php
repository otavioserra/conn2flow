<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'modulos-grupos';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/modulos-grupos.json'), true);
require_once __DIR__.'/../modulos/catalogo-vinculos.php';

function modulos_grupos_adicionar(){
	global $_GESTOR;
	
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
		
		$campo_nome = "id_usuarios"; $campo_valor = $usuario['id_usuarios']; 			$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "nome"; $post_nome = "nome"; 										if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "host"; $post_nome = "host"; $campo_valor = '1';					if(($_REQUEST[$post_nome] ?? '') == 'on')		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = "menu_label"; $post_nome = "menu_label"; 							if(isset($_REQUEST[$post_nome]) && $_REQUEST[$post_nome] !== '')		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "ordemMenu"; $post_nome = "ordemMenu"; 							if(isset($_REQUEST[$post_nome]) && is_numeric($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,(int)$_REQUEST[$post_nome],true);
		
		// ===== Campos comuns
		
		$campo_nome = 'language '; $campo_valor = $_GESTOR['linguagem-codigo']; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = 'NOW()'; 	$campos[] = Array($campo_nome,$campo_valor,true);
	
		banco_insert_name
		(
			$campos,
			$modulo['tabela']['nome']
		);
		
		gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Inicializar campos vazios no template
	
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#menu_label#','');
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#ordemMenu#','');
	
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

function modulos_grupos_editar(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do 
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para editar.
	
	$camposBanco = Array(
		'nome',
		'host',
		'menu_label',
		'ordemMenu',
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
			." AND language='".gestor_idioma_registro()."'"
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
			'extra' => "WHERE ".$modulo['tabela']['id']."='".$id."' AND ".$modulo['tabela']['status']."!='D' AND language='".gestor_idioma_registro()."'",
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
					// REQ-381: o identificador é um só em todos os idiomas; o registro inteiro fica fora da conferência.
					// `sem_status`: o excluído ocupa o identificador. Sem isso o gerador apaga a linha `D` antes da confirmação (DEC-136).
					'sem_status' => true,
					'where' => $modulo['tabela']['id']."!='".$id."'",
				),
			));
			
			if($id_novo === $id){ unset($alterar_id, $id_novo); }
		}
		
		if(isset($alterar_id)){
			$alteracoes_name = 'id'; $alteracoes[] = Array('campo' => 'field-id', 'valor_antes' => $id,'valor_depois' => $id_novo);
		}
		
		// ===== Atualização dos demais campos.
		
		$campo_nome = "host"; $request_name = 'host'; $alteracoes_name = 'host'; if(banco_select_campos_antes($campo_nome) != (($_REQUEST[$request_name] ?? '') == 'on' ? '1' : NULL)){
			$editar['dados'][] = $campo_nome."=" . (($_REQUEST[$request_name] ?? '') == 'on' ? '1' : 'NULL');
			$alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'filtro' => 'checkbox','valor_antes' => (banco_select_campos_antes($campo_nome) ? '1' : '0'),'valor_depois' => (($_REQUEST[$request_name] ?? '') == 'on' ? '1' : '0'));
		}
		
		$campo_nome = "menu_label"; $request_name = 'menu_label'; $alteracoes_name = 'menu-label';
		$val_antes = banco_select_campos_antes($campo_nome);
		$val_depois = (isset($_REQUEST[$request_name]) && $_REQUEST[$request_name] !== '' ? $_REQUEST[$request_name] : null);
		if($val_antes !== $val_depois){
			$editar['dados'][] = $campo_nome."=" . ($val_depois !== null ? "'" . banco_escape_field($val_depois) . "'" : "NULL");
			$alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => ($val_antes !== null ? $val_antes : ''), 'valor_depois' => ($val_depois !== null ? $val_depois : ''));
		}

		$campo_nome = "ordemMenu"; $request_name = 'ordemMenu'; $alteracoes_name = 'ordem-menu';
		$val_antes = banco_select_campos_antes($campo_nome);
		$val_depois = (isset($_REQUEST[$request_name]) && is_numeric($_REQUEST[$request_name]) ? (int)$_REQUEST[$request_name] : null);
		if($val_antes != $val_depois){
			$editar['dados'][] = $campo_nome."=" . ($val_depois !== null ? (int)$val_depois : "NULL");
			$alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => ($val_antes !== null ? (string)$val_antes : ''), 'valor_depois' => ($val_depois !== null ? (string)$val_depois : ''));
		}
		
		// ===== REQ-381: renomear mostra antes o que é atingido. Sem a confirmação nada é gravado.
		
		$mudancas = Array();
		if(banco_select_campos_antes('nome') != ($_REQUEST['nome'] ?? NULL)) $mudancas['renomear'] = Array('nome' => (string)($_REQUEST['nome'] ?? ''));
		if(isset($id_novo)) $mudancas['id_novo'] = $id_novo;
		
		if($mudancas){
			$impacto = catalogo_previa('grupos', $id, gestor_idioma_registro(), $mudancas);
			if($impacto !== null){
				$token = catalogo_previa_token('grupos', $id, gestor_idioma_registro(), $mudancas, $impacto);
				if(!catalogo_previa_confirmada($token, $_POST['confirmacao_impacto'] ?? null)) $previa = catalogo_previa_html($impacto, $token, catalogo_url($_GESTOR['modulo-id'], 'editar/', Array('id' => $id)));
			}
		}
		
		if(!isset($previa)){
			// ===== Se houve alterações, modificar no banco de dados junto com campos padrões de atualização
			
			if(isset($editar['dados'])){
				$campo_nome = $modulo['tabela']['versao']; $editar['dados'][] = $campo_nome." = ".$campo_nome." + 1";
				$campo_nome = $modulo['tabela']['data_modificacao']; $editar['dados'][] = $campo_nome."=NOW()";
				
				$editar['sql'] = banco_campos_virgulas($editar['dados']);
				
				if($editar['sql']){
					banco_update
					(
						$editar['sql'],
						$editar['tabela'],
						$editar['extra']
					);
				}
				
				// REQ-381: nome e menu são do idioma do registro; o identificador novo vale em todos.
				if(isset($id_novo)){
					banco_update($modulo['tabela']['id']."='".$id_novo."'", $editar['tabela'], "WHERE ".$modulo['tabela']['id']."='".$id."' AND ".$modulo['tabela']['status']."!='D'");
					$_GESTOR['modulo-registro-id'] = $id_novo;
				}
				$editar = false;
				
				// ===== Incluir no histórico as alterações.
				
				interface_historico_incluir(Array(
					'alteracoes' => $alteracoes,
				));
			}
			
			// ===== Reler URL.
			
			gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.(isset($id_novo) ? $id_novo : $id)));
		}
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
		." AND language='".gestor_idioma_registro()."'"
	);
	
	if($_GESTOR['banco-resultado']){
		// ===== REQ-381: na prévia o formulário volta com o que foi enviado, ainda sem gravar.
		
		$idEscolhido = isset($previa) && !isset($_REQUEST['_gestor-nao-alterar-id']);
		if(isset($previa)){
			foreach(Array('nome', 'menu_label', 'ordemMenu') as $campo){
				if(isset($_REQUEST[$campo]) && is_string($_REQUEST[$campo])) $retorno_bd[$campo] = $_REQUEST[$campo];
			}
			$retorno_bd['host'] = ($_REQUEST['host'] ?? '') == 'on' ? '1' : NULL;
		}
		
		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		$host = (isset($retorno_bd['host']) ? true : false);
		$menu_label = (isset($retorno_bd['menu_label']) ? $retorno_bd['menu_label'] : '');
		$ordemMenu = (isset($retorno_bd['ordemMenu']) ? $retorno_bd['ordemMenu'] : '');
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',gestor_texto_html($nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#menu_label#',gestor_texto_html($menu_label));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#ordemMenu#',gestor_texto_html($ordemMenu));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#checked#',($host ? 'checked' : ''));
		
		// ===== REQ-381: prévia pendente antes do formulário; vínculos depois.
		
		$_GESTOR['pagina'] = ($previa ?? catalogo_desativacao_html('grupos', $_GESTOR['modulo-id'], $id)).$_GESTOR['pagina']
			.catalogo_vinculos_html('grupos', $id, gestor_idioma_registro());
		
		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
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
			'clonar' => Array(
				'url' => $_GESTOR['url-raiz'].$_GESTOR['modulo-id'].'/clonar/?'.$modulo['tabela']['id'].'='.$id,
				'rotulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-clone')),
				'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-clone')),
				'icon' => 'clone',
				'cor' => 'teal',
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
	
	if(!empty($idEscolhido)) $_GESTOR['interface']['editar']['finalizar']['removerNaoAlterarId'] = true;
}

function modulos_grupos_clonar(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do registro a ser clonado.
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para clonar.
	
	$camposBanco = Array(
		'nome',
		'host',
		'menu_label',
		'ordemMenu',
	);
	
	$camposBancoPadrao = Array(
		$modulo['tabela']['status'],
		$modulo['tabela']['versao'],
		$modulo['tabela']['data_criacao'],
		$modulo['tabela']['data_modificacao'],
	);
	
	$camposBancoClonar = array_merge($camposBanco,$camposBancoPadrao);
	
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
				'where' => "language='".gestor_idioma_registro()."'",
			),
		));
		
		// ===== Campos gerais
		
		$campo_nome = "id_usuarios"; $campo_valor = $usuario['id_usuarios']; 			$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "nome"; $post_nome = "nome"; 										if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "host"; $post_nome = "host"; $campo_valor = '1';					if(($_REQUEST[$post_nome] ?? '') == 'on')		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = "menu_label"; $post_nome = "menu_label"; 							if(isset($_REQUEST[$post_nome]) && $_REQUEST[$post_nome] !== '')		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "ordemMenu"; $post_nome = "ordemMenu"; 							if(isset($_REQUEST[$post_nome]) && is_numeric($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,(int)$_REQUEST[$post_nome],true);
		
		// ===== Campos comuns
		
		$campo_nome = 'language '; $campo_valor = gestor_idioma_registro(); 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = 'NOW()'; 	$campos[] = Array($campo_nome,$campo_valor,true);
	
		banco_insert_name
		(
			$campos,
			$modulo['tabela']['nome']
		);
		
		gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id));
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Selecionar dados do banco de dados
	
	$retorno_bd = banco_select_editar
	(
		banco_campos_virgulas($camposBancoClonar)
		,
		$modulo['tabela']['nome'],
		"WHERE ".$modulo['tabela']['id']."='".$id."'"
		." AND ".$modulo['tabela']['status']."!='D'"
		." AND language='".gestor_idioma_registro()."'"
	);
	
	if($_GESTOR['banco-resultado']){
		$host = (isset($retorno_bd['host']) ? true : false);
		$menu_label = (isset($retorno_bd['menu_label']) ? $retorno_bd['menu_label'] : '');
		$ordemMenu = (isset($retorno_bd['ordemMenu']) ? $retorno_bd['ordemMenu'] : '');
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#menu_label#',gestor_texto_html($menu_label));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#ordemMenu#',gestor_texto_html($ordemMenu));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#checked#',($host ? 'checked' : ''));
		
		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Interface clonar finalizar opções
	
	$_GESTOR['interface']['clonar']['finalizar'] = Array(
		'id' => $id,
		'metaDados' => $metaDados,
		'banco' => Array(
			'nome' => $modulo['tabela']['nome'],
			'id' => $modulo['tabela']['id'],
			'status' => $modulo['tabela']['status'],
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

/** REQ-381: desativar um grupo com módulos mostra antes o que muda no menu. Fora de `A`, só `I` é aceito. */
function modulos_grupos_desativar(){
	global $_GESTOR;
	
	$id = $_GESTOR['modulo-registro-id'];
	$_GESTOR['interface']['status']['finalizar']['guarda'] = function($escrever) use ($id){
		global $_GESTOR;
		
		if(($_GESTOR['modulo-registro-status'] ?? '') !== 'I') return catalogo_situacao_recusar();
		catalogo_desativacao_conferir('grupos', 'modulos-grupos', $id);
		return $escrever() !== false;
	};
}

function modulos_grupos_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	switch($_GESTOR['opcao']){
		case 'listar':
			$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar'] = Array(
				'banco' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campos' => Array(
						'nome',
						'host',
						$modulo['tabela']['data_criacao'],
						$modulo['tabela']['data_modificacao'],
					),
					'id' => $modulo['tabela']['id'],
					'status' => $modulo['tabela']['status'],
					'listar_idiomas' => true,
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
							'id' => 'host',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-host-label')),
							'formatar' => Array(
								'valor_substituir_por_rotulo' => Array(
									Array(
										'valor' => '1',
										'rotulo' => '<b><span class="ui text blue">'.gestor_variaveis(Array('modulo' => 'interface','id' => 'field-positive-label')).'</span></b>',
									),
								),
								'valor_senao_existe' => '<b><span class="ui text grey">'.gestor_variaveis(Array('modulo' => 'interface','id' => 'field-negative-label')).'</span></b>',	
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
					'clonar' => Array(
						'url' => 'clonar/',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-clone')),
						'icon' => 'clone',
						'cor' => 'basic teal',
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
			);
		break;
	}
}

// ==== Start

function modulos_grupos_start(){
	global $_GESTOR;
	
	gestor_incluir_bibliotecas();
	
	if($_GESTOR['ajax']){
		interface_ajax_iniciar();
		
		switch($_GESTOR['ajax-opcao']){
			//case 'opcao': modulos_grupos_ajax_opcao(); break;
		}
		
		interface_ajax_finalizar();
	} else {
		modulos_grupos_interfaces_padroes();
		
		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			case 'adicionar': modulos_grupos_adicionar(); break;
			case 'editar': modulos_grupos_editar(); break;
			case 'clonar': modulos_grupos_clonar(); break;
			case 'status': if(($_GESTOR['modulo-registro-status'] ?? '') !== 'A') modulos_grupos_desativar(); break;
		}
		
		interface_finalizar();
	}
}

modulos_grupos_start();

?>
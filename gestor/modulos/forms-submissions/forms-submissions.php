<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'forms-submissions';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/forms-submissions.json'), true);

// ===== Funções Auxiliares

/**
 * Retorna o label localizado do form_status a partir dos resources do módulo.
 *
 * @param string $statusId ID do status (ex: 'new', 'responded').
 * @return string Label localizado do status.
 */
function forms_submissions_get_status_label($statusId){
	global $_GESTOR;
	$modulo = $_GESTOR['modulo#forms-submissions'];
	$lang = $_GESTOR['linguagem-codigo'];
	$formStatusOptions = $modulo['resources'][$lang]['form_status'] ?? [];
	foreach($formStatusOptions as $opt){
		if($opt['id'] === $statusId) return $opt['name'];
	}
	return ucfirst($statusId);
}

/**
 * REQ-353 (C-XSS-001): escapa para HTML (texto e atributo) um valor gravado por visitante anônimo
 * e desarma o marcador de variável `@[[`, que o pipeline de página ainda resolveria depois.
 *
 * @param mixed $valor Valor bruto do banco.
 * @return string Valor seguro para texto ou atributo entre aspas.
 */
function forms_submissions_html($valor){
	return str_replace('[', '&#91;', htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * REQ-353 (C-CSRF-002): as ações AJAX deste módulo gravam (status e resposta por e-mail) e só
 * valem em POST, que é o método usado pelo `forms-submissions.js` (com o token via `global.js`).
 * Função PURA.
 *
 * @param string $opcao Valor de `ajax-opcao`.
 * @param string $metodo Método HTTP.
 * @return bool true quando a requisição deve ser recusada.
 */
function forms_submissions_ajax_metodo_recusar($opcao, $metodo){
	if(!in_array((string)$opcao, Array('update-status', 'reply'), true)) return false;

	return strtoupper((string)$metodo) !== 'POST';
}

// ===== Funções Principais

function forms_submissions_visualizar(){
	global $_GESTOR;
	$_GESTOR['tailwind-page-bundle'] = true;

	// ===== CodeMirror para a aba de dados em JSON (somente leitura).

	if(!function_exists('assets_externos_incluir') && !empty($_GESTOR['bibliotecas-path'])){
		require_once($_GESTOR['bibliotecas-path'].'assets-externos.php');
	}
	if(function_exists('assets_externos_incluir')){
		assets_externos_incluir('codemirror');
	}

	global $_CONFIG;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	$lang = $_GESTOR['linguagem-codigo'];
	
	// ===== Identificador do registro
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para visualizar.
	
	$camposBanco = Array(
		'id',
		'id_forms_submissions',
		'form_id',
		'name',
		'fields_values',
		'form_status',
		'status'
	);
	
	$camposBancoPadrao = Array(
		$modulo['tabela']['status'],
		$modulo['tabela']['versao'],
		$modulo['tabela']['data_criacao'],
		$modulo['tabela']['data_modificacao'],
	);
	
	$camposBancoVisualizar = array_merge($camposBanco,$camposBancoPadrao);

	// ===== Selecionar dados do banco de dados
	
	$retorno_bd = banco_select_editar
	(
		banco_campos_virgulas($camposBancoVisualizar)
		,
		$modulo['tabela']['nome'],
		"WHERE ".$modulo['tabela']['id']."='".$id."'"
		." AND ".$modulo['tabela']['status']."!='D'"
		." AND language='".$lang."'"
	);
	
	if($_GESTOR['banco-resultado']){
		$name = $retorno_bd['name'] ?? '';
		$fields_values_raw = $retorno_bd['fields_values'] ?? '';
		$form_id = $retorno_bd['form_id'] ?? '';
		$form_status = $retorno_bd['form_status'] ?? 'new';
		$id_numerico = $retorno_bd['id_forms_submissions'] ?? '';
		
		// ===== Parse fields_values JSON
		
		$fieldsData = json_decode($fields_values_raw, true);
		$fields = $fieldsData['fields'] ?? [];
		$emailStatus = $fieldsData['email_status'] ?? '';
		$responses = $fieldsData['responses'] ?? [];
		
		// ===== Buscar definição do formulário na tabela forms para obter labels e tipos
		
		$formDefinition = banco_select(Array(
			'unico' => true,
			'tabela' => 'forms',
			'campos' => Array('fields_schema'),
			'extra' => "WHERE id='".$form_id."' AND language='".$lang."'"
		));
		
		$formFieldsMap = [];
		$replyEmail = '';
		$replyName = $name;
		if($formDefinition){
			$formSchema = json_decode($formDefinition['fields_schema'], true);
			if(isset($formSchema['fields'])){
				foreach($formSchema['fields'] as $fieldDef){
					$formFieldsMap[$fieldDef['name']] = $fieldDef;
					// Encontrar campo de email para reply
					if($fieldDef['type'] === 'email'){
						foreach($fields as $f){
							if($f['name'] === $fieldDef['name']){
								$replyEmail = $f['value'];
								break;
							}
						}
					}
				}
			}
		}
		
		// ===== Substituir variáveis básicas no template
		
		// REQ-353 C-XSS-001: nome, e-mail e identificadores vêm do envio do visitante ou da URL.
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#name#',forms_submissions_html($name));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#id#',forms_submissions_html($id));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#form_id#',forms_submissions_html($form_id));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#id_numerico#',forms_submissions_html($id_numerico));
		// Apresentar fields_values de forma indentada (pretty-print JSON quando possível)
		$fields_values_pretty = $fields_values_raw;
		if(!empty($fields_values_raw)){
			if(is_array($fieldsData)){
				$fields_values_pretty = json_encode($fieldsData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
			} else {
				$tmp = json_decode($fields_values_raw, true);
				if(json_last_error() === JSON_ERROR_NONE && (is_array($tmp) || is_object($tmp))){
					$fields_values_pretty = json_encode($tmp, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
				}
			}
		}

		// O JSON vem do visitante e vai para dentro de um <textarea>: escapa o HTML e desarma marcador de variável.
		$fields_values_pretty = str_replace('[', '&#91;', htmlspecialchars((string)$fields_values_pretty, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#fields_values#',$fields_values_pretty);
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#reply_email#',forms_submissions_html($replyEmail));
		
		// ===== Gerar badge de email status
		
		$emailStatusBadge = '';
		if($emailStatus === 'email-sent'){
			$labelText = gestor_variaveis(['id' => 'sent-label', 'modulo' => $_GESTOR['modulo-id']]);
			$emailStatusBadge = '<div class="c2fc-selo c2fc-selo-ativo">'.$labelText.'</div>';
		} elseif($emailStatus === 'email-not-sent'){
			$labelText = gestor_variaveis(['id' => 'not-sent-label', 'modulo' => $_GESTOR['modulo-id']]);
			$emailStatusBadge = '<div class="c2fc-selo c2fc-selo-inativo">'.$labelText.'</div>';
		} else {
			$emailStatusBadge = '<div class="c2fc-rotulo">'.gestor_variaveis(['id' => 'not-applicable-label', 'modulo' => $_GESTOR['modulo-id']]).'</div>';
		}
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#email_status_badge#',$emailStatusBadge);
		
		// ===== Gerar badge de form_status atual
		
		$formStatusLabel = forms_submissions_get_status_label($form_status);
		$formStatusColor = $form_status === 'responded' ? 'c2fc-selo-ativo' : 'c2fc-selo-inativo';
		$formStatusBadge = '<div data-submission-status class="c2fc-selo '.$formStatusColor.'">'.$formStatusLabel.'</div>';
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#form_status_badge#',$formStatusBadge);
		
		// ===== Processar opções de form_status (células do select)
		
		$formStatusOptions = $modulo['resources'][$lang]['form_status'] ?? [];
		$cel_nome = 'status_option';
		$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
		$_GESTOR['pagina'] = modelo_tag_troca_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		
		foreach($formStatusOptions as $statusOpt){
			$cel_aux = $cel[$cel_nome];
			$selected = ($statusOpt['id'] === $form_status) ? 'selected' : '';
			$cel_aux = modelo_var_troca($cel_aux, Array(
				'#status_id#' => $statusOpt['id'],
				'#status_name#' => $statusOpt['name'],
				'#status_selected#' => $selected,
			));
			$_GESTOR['pagina'] = modelo_var_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->',$cel_aux);
		}
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->','');
		
		// ===== Processar células de campos enviados
		
		$cel_nome = 'cel';
		$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
		$_GESTOR['pagina'] = modelo_tag_troca_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		
		foreach($fields as $field){
			$cel_aux = $cel[$cel_nome];
			$fieldName = $field['name'];
			$fieldValue = $field['value'] ?? '';
			
			// Obter label e tipo do schema do formulário
			$fieldLabel = ucfirst($fieldName);
			$fieldType = 'text';
			if(isset($formFieldsMap[$fieldName])){
				$fieldLabel = $formFieldsMap[$fieldName]['label'] ?? $fieldLabel;
				$fieldType = $formFieldsMap[$fieldName]['type'] ?? 'text';
			}
			
			// Formatar valor por tipo
			// REQ-353: o escape também desarma o `[` dos marcadores, para o visitante não injetar variável do sistema.
			if($fieldType === 'textarea'){
				$fieldValue = nl2br(forms_submissions_html($fieldValue));
			} elseif($fieldType === 'email' && filter_var($fieldValue, FILTER_VALIDATE_EMAIL)){
				$fieldValue = '<a href="mailto:' . forms_submissions_html($fieldValue) . '">' . forms_submissions_html($fieldValue) . '</a>';
			} else {
				$fieldValue = forms_submissions_html($fieldValue);
			}
			
			$cel_aux = modelo_var_troca($cel_aux, Array(
				'#field_label#' => forms_submissions_html($fieldLabel),
				'#field_value#' => $fieldValue,
			));
			$_GESTOR['pagina'] = modelo_var_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->',$cel_aux);
		}
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->','');
		
		// ===== Processar histórico de respostas
		
		if(!empty($responses)){
			$cel_nome = 'response';
			$cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
			$_GESTOR['pagina'] = modelo_tag_troca_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
			
			foreach($responses as $resp){
				$cel_aux = $cel[$cel_nome];
				$respMessage = nl2br(forms_submissions_html($resp['message'] ?? ''));
				$respDate = isset($resp['date']) ? interface_formatar_dado(Array('dado' => $resp['date'], 'formato' => 'dataHora')) : '';
				$respStatusLabel = '';
				if(isset($resp['status'])){
					if($resp['status'] === 'sent'){
						$sentLabel = gestor_variaveis(['id' => 'sent-label', 'modulo' => $_GESTOR['modulo-id']]);
						$respStatusLabel = '<div class="c2fc-selo c2fc-selo-ativo">'.$sentLabel.'</div>';
					} else {
						$failLabel = gestor_variaveis(['id' => 'failed-label', 'modulo' => $_GESTOR['modulo-id']]);
						$respStatusLabel = '<div class="c2fc-selo c2fc-selo-inativo">'.$failLabel.'</div>';
					}
				}
				
				$cel_aux = modelo_var_troca($cel_aux, Array(
					'#response_message#' => $respMessage,
					'#response_date#' => $respDate,
					'#response_status#' => $respStatusLabel,
				));
				$_GESTOR['pagina'] = modelo_var_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->',$cel_aux);
			}
			$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->','');
			
			// Manter seção do histórico
			$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'<!-- response_history < -->','');
			$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'<!-- response_history > -->','');
		} else {
			// Remover seção do histórico se não há respostas
			$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- response_history < -->','<!-- response_history > -->');
		}
		
		// ===== Controlar visibilidade da seção de reply
		
		if(empty($replyEmail)){
			$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- reply_section < -->','<!-- reply_section > -->');
		} else {
			$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'<!-- reply_section < -->','');
			$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'<!-- reply_section > -->','');
		}
		
		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Inclusão variáveis JS
	
	gestor_js_variavel_incluir('formsSubmissions', Array(
		'idNumerico' => $id_numerico ?? '',
	));
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Interface visualizar finalizar opções
	
	$_GESTOR['interface']['visualizar']['finalizar'] = Array(
		'campoTitulo' => $modulo['tabela']['nome_especifico'],
		'id' => $id,
		'metaDados' => $metaDados,
		'banco' => Array(
			'nome' => $modulo['tabela']['nome'],
			'id' => $modulo['tabela']['id'],
			'status' => $modulo['tabela']['status'],
		),
	);
}

function forms_submissions_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

	switch($_GESTOR['opcao']){
		case 'listar':
			$_GESTOR['tailwind-page-bundle'] = true;
			$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar'] = Array(
				'banco' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campos' => Array(
						'name',
						'form_id',
						'form_status',
						$modulo['tabela']['data_modificacao'],
					),
					'id' => $modulo['tabela']['id'],
					'status' => $modulo['tabela']['status'],
					'listar_idiomas' => true,
				),
				'tabela' => Array(
					'colunas' => Array(
						Array(
							'id' => 'name',
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-name')),
						),
						Array(
							'id' => 'form_id',
							'nome' => gestor_variaveis(['id' => 'table-column-form', 'modulo' => $_GESTOR['modulo-id']]),
							'formatar' => Array(
								'id' => 'encapsular',
								'capsula' => '<div class="c2fc-rotulo">#id#</div>',
								'variavel' => '#id#',
							),
						),
						Array(
							'id' => 'form_status',
							'nome' => gestor_variaveis(['id' => 'table-column-status', 'modulo' => $_GESTOR['modulo-id']]),
							'formatar' => Array(
								'id' => 'outroArray',
								'campo_troca' => 'id',
								'campo_alvo' => 'name',
								'valores' => $modulo['resources'][$_GESTOR['linguagem-codigo']]['form_status'] ?? [],
							)
						),
						Array(
							'id' => $modulo['tabela']['data_modificacao'],
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),
							'formatar' => 'dataHora',
							'ordenar' => 'desc',
						),
					),
				),
				'opcoes' => Array(
					'visualizar' => Array(
						'url' => 'view/',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-view')),
						'icon' => 'file alternate outline',
						'cor' => 'basic brown',
					),
				),
				'botoes' => Array(
					
				),
			);
		break;
	}
}

// ==== Ajax

/**
 * Atualiza o form_status de um registro de submissão.
 */
function forms_submissions_ajax_update_status(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#forms-submissions'];
	$lang = $_GESTOR['linguagem-codigo'];
	
	$id_numerico = $_POST['id_numerico'] ?? null;
	$form_status = $_POST['form_status'] ?? null;
	
	if(!$id_numerico || !$form_status){
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => gestor_variaveis(Array('id' => 'error-msg-missing-fields','modulo' => $_GESTOR['modulo-id'])),
		);
		return;
	}
	
	// Validar se o status é permitido
	$allowedStatuses = array_column($modulo['resources'][$lang]['form_status'] ?? [], 'id');
	if(!in_array($form_status, $allowedStatuses)){
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => gestor_variaveis(['id' => 'error-msg-invalid-status', 'modulo' => $_GESTOR['modulo-id']]),
		);
		return;
	}
	
	banco_update_campo('form_status', banco_escape_field($form_status));
	banco_update_executar('forms_submissions', "WHERE id_forms_submissions='" . banco_escape_field($id_numerico) . "'");
	
	$_GESTOR['ajax-json'] = Array(
		'status' => 'success',
		'message' => gestor_variaveis(['id' => 'success-msg-status-updated', 'modulo' => $_GESTOR['modulo-id']]),
		'form_status_label' => forms_submissions_get_status_label($form_status),
	);
}

/**
 * Envia uma resposta por email para o contato e atualiza o registro.
 */
function forms_submissions_ajax_reply(){
	global $_GESTOR;
	global $_CONFIG;
	
	$lang = $_GESTOR['linguagem-codigo'];
	
	$id_numerico = $_POST['id_numerico'] ?? null;
	$reply_message = $_POST['reply_message'] ?? '';
	$reply_email = $_POST['reply_email'] ?? '';
	
	if(!$id_numerico || empty($reply_message) || empty($reply_email)){
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => gestor_variaveis(['id' => 'error-msg-missing-fields', 'modulo' => $_GESTOR['modulo-id']]),
		);
		return;
	}
	
	// Validar email
	if(!filter_var($reply_email, FILTER_VALIDATE_EMAIL)){
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => gestor_variaveis(['id' => 'error-msg-invalid-email', 'modulo' => $_GESTOR['modulo-id']]),
		);
		return;
	}
	
	// Buscar dados da submissão
	$submission = banco_select(Array(
		'unico' => true,
		'tabela' => 'forms_submissions',
		'campos' => Array('id_forms_submissions', 'form_id', 'name', 'fields_values'),
		'extra' => "WHERE id_forms_submissions='" . banco_escape_field($id_numerico) . "'"
	));
	
	if(!$submission){
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => gestor_variaveis(['id' => 'error-msg-submission-not-found', 'modulo' => $_GESTOR['modulo-id']]),
		);
		return;
	}
	
	// Buscar definição do formulário para labels
	$formDefinition = banco_select(Array(
		'unico' => true,
		'tabela' => 'forms',
		'campos' => Array('fields_schema'),
		'extra' => "WHERE id='" . $submission['form_id'] . "' AND language='" . $lang . "'"
	));
	
	$formFieldsMap = [];
	if($formDefinition){
		$schema = json_decode($formDefinition['fields_schema'], true);
		if(isset($schema['fields'])){
			foreach($schema['fields'] as $fieldDef){
				$formFieldsMap[$fieldDef['name']] = $fieldDef;
			}
		}
	}
	
	// Parse fields_values
	$fieldsData = json_decode($submission['fields_values'], true);
	$fields = $fieldsData['fields'] ?? [];
	
	// Preparar template de email de resposta
	$mensagem = gestor_componente(Array('id' => 'prepared-response-email'));
	
	// Substituir variáveis de resposta
	$reply_message_html = nl2br(htmlspecialchars($reply_message, ENT_QUOTES, 'UTF-8'));
	$mensagem = modelo_var_troca_tudo($mensagem, '#response_message#', $reply_message_html);
	$mensagem = modelo_var_troca_tudo($mensagem, '#name#', htmlspecialchars($submission['name'], ENT_QUOTES, 'UTF-8'));
	
	// Processar células dos campos originais
	$cel_nome = 'cel';
	$cel[$cel_nome] = modelo_tag_val($mensagem,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
	$mensagem = modelo_tag_troca_val($mensagem,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	
	foreach($fields as $field){
		$cel_aux = $cel[$cel_nome];
		$fieldName = $field['name'];
		$fieldValue = htmlspecialchars($field['value'] ?? '', ENT_QUOTES, 'UTF-8');
		$fieldLabel = ucfirst($fieldName);
		
		if(isset($formFieldsMap[$fieldName])){
			$fieldLabel = $formFieldsMap[$fieldName]['label'] ?? $fieldLabel;
			$fieldType = $formFieldsMap[$fieldName]['type'] ?? 'text';
			
			if($fieldType === 'textarea'){
				$fieldValue = nl2br($fieldValue);
			} elseif($fieldType === 'email' && filter_var($fieldValue, FILTER_VALIDATE_EMAIL)){
				$fieldValue = '<a href="mailto:' . $fieldValue . '" style="color: #3b82f6;">' . $fieldValue . '</a>';
			}
		}
		
		$cel_aux = modelo_var_troca($cel_aux, Array(
			'#label#' => $fieldLabel,
			'#value#' => $fieldValue,
			'#valor#' => $fieldValue,
		));
		$mensagem = modelo_var_in($mensagem,'<!-- '.$cel_nome.' -->',$cel_aux);
	}
	$mensagem = modelo_var_troca($mensagem,'<!-- '.$cel_nome.' -->','');
	
	// Processar imagens para embedding
	gestor_incluir_biblioteca('formulario');
	$resultadoImagens = formulario_email_processar_imagens($mensagem);
	$mensagem = $resultadoImagens['html'];
	$imagens = $resultadoImagens['imagens'];
	
	// Configurar remetente com 2 níveis: fields_schema -> $_CONFIG
	$emailData = [];
	if($formDefinition && isset($schema['email']) && is_array($schema['email'])){
		$emailData = $schema['email'];
	}
	$responderPara = !empty($emailData) && isset($emailData['reply_to']) ? $emailData['reply_to'] : (!empty($_CONFIG['email']['sender']['replyTo']) ? $_CONFIG['email']['sender']['replyTo'] : null);
	$responderParaNome = !empty($emailData) && isset($emailData['reply_to_name']) ? $emailData['reply_to_name'] : (!empty($_CONFIG['email']['sender']['replyToName']) ? $_CONFIG['email']['sender']['replyToName'] : null);
	
	// Assunto do email
	$subjectPrefix = gestor_variaveis(['id' => 'email-subject-prefix', 'modulo' => $_GESTOR['modulo-id']]);
	$assunto = $subjectPrefix . $submission['name'];
	
	// Enviar email
	gestor_incluir_biblioteca('comunicacao');
	
	$emailEnviado = comunicacao_email(Array(
		'destinatarios' => Array(
			Array('email' => $reply_email, 'nome' => $submission['name'])
		),
		'remetente' => Array(
			'responderPara' => $responderPara,
			'responderParaNome' => $responderParaNome,
		),
		'mensagem' => Array(
			'assunto' => $assunto,
			'htmlCompleto' => $mensagem,
			'imagens' => $imagens ?? null,
		),
	));
	
	// Registrar resposta no histórico
	$responseEntry = Array(
		'message' => $reply_message,
		'date' => date('Y-m-d H:i:s'),
		'email' => $reply_email,
		'status' => $emailEnviado ? 'sent' : 'failed',
	);
	
	if(!isset($fieldsData['responses'])) $fieldsData['responses'] = [];
	$fieldsData['responses'][] = $responseEntry;
	
	// Atualizar fields_values e form_status
	banco_update_campo('fields_values', json_encode($fieldsData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
	banco_update_campo('form_status', 'responded');
	banco_update_executar('forms_submissions', "WHERE id_forms_submissions='" . banco_escape_field($id_numerico) . "'");
	
	if($emailEnviado){
		$_GESTOR['ajax-json'] = Array(
			'status' => 'success',
			'message' => gestor_variaveis(['id' => 'success-msg-reply-sent', 'modulo' => $_GESTOR['modulo-id']]),
		);
	} else {
		$_GESTOR['ajax-json'] = Array(
			'status' => 'warning',
			'message' => gestor_variaveis(['id' => 'warning-msg-reply-recorded-email-error', 'modulo' => $_GESTOR['modulo-id']]),
		);
	}
}

// ==== Start

function forms_submissions_start(){
	global $_GESTOR;
	
	gestor_incluir_bibliotecas();
	
	if($_GESTOR['ajax']){
		interface_ajax_iniciar();

		// REQ-353 C-CSRF-002: ponto único de checagem de método das ações que gravam.
		if(forms_submissions_ajax_metodo_recusar($_GESTOR['ajax-opcao'] ?? '', $_SERVER['REQUEST_METHOD'] ?? 'GET')){
			http_response_code(405);
			header('Allow: POST');
			$_GESTOR['ajax-json'] = Array(
				'status' => 'error',
				'message' => str_replace('#metodos#', 'POST', (string)gestor_variaveis(Array('id' => 'api-crud-metodo-nao-permitido'))),
			);
			interface_ajax_finalizar();
			return;
		}

		switch($_GESTOR['ajax-opcao']){
			case 'update-status': forms_submissions_ajax_update_status(); break;
			case 'reply': forms_submissions_ajax_reply(); break;
		}
		
		interface_ajax_finalizar();
	} else {
		forms_submissions_interfaces_padroes();
		
		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			case 'visualizar': forms_submissions_visualizar(); break;
		}
		
		interface_finalizar();
	}
}

forms_submissions_start();

?>

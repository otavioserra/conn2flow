<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'modulos-operacoes';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/modulos-operacoes.json'), true);
require_once __DIR__.'/../modulos/catalogo-vinculos.php';

function modulos_operacoes_adicionar(){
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
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'modulo',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-label')),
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
		
		$operacao = banco_identificador(Array(
			'id' => banco_escape_field($_REQUEST["operacao"] ? $_REQUEST["operacao"] : $_REQUEST["nome"]),
			'tabela' => Array(
				'nome' => $modulo['tabela']['nome'],
				'campo' => 'operacao',
				'id_nome' => $modulo['tabela']['id_numerico'],
				'where' => 'modulo_id="'.banco_escape_field($_REQUEST["modulo"]).'"',
			),
		));
		
		// ===== Campos gerais
		
		$campo_nome = "id_usuarios"; $campo_valor = $usuario['id_usuarios']; 			$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "nome"; $post_nome = "nome"; 										if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "operacao"; $campo_valor = $operacao; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		
		$campo_nome = "modulo_id"; $post_nome = 'modulo'; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		
		// ===== Campos comuns
		
		$campo_nome = 'language '; $campo_valor = $_GESTOR['linguagem-codigo']; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = 'NOW()'; 	$campos[] = Array($campo_nome,$campo_valor,true);
	
		// ===== REQ-405: item sensível novo só nasce por quem tem todos os que estão em uso.
		
		require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
		$escrever = function() use ($campos, $modulo){
			return banco_insert_name
			(
				$campos,
				$modulo['tabela']['nome']
			) !== false;
		};
		if(!autoridade_catalogo_tela('operacoes', $id, $escrever, false)) gestor_redirecionar($_GESTOR['modulo-id'].'/adicionar/');
		
		gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Interface adicionar finalizar opções
	
	$_GESTOR['interface']['adicionar']['finalizar'] = Array(
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'modulo',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-label')),
				)
			),
			'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'module',
					'nome' => 'modulo',
					'procurar' => true,
					'limpar' => true,
					'selectClass' => 'three column',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-placeholder')),
					'tabela' => Array(
						'nome' => 'modulos',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'where' => 'language="'.$_GESTOR['linguagem-codigo'].'"',
					),
				),
			),
		)
	);
}

function modulos_operacoes_editar(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do 
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para editar.
	
	$camposBanco = Array(
		'nome',
		'modulo_id',
		'operacao',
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
			
			$campo_nome = $modulo['tabela']['id']; $editar['dados'][] = $campo_nome."='" . $id_novo . "'";
		}
		
		// ===== Atualização dos demais campos.

		$campo_nome = "modulo_id"; $request_name = 'modulo'; $alteracoes_name = 'module'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]),'tabela' => Array(
				'nome' => 'modulos',
				'campo' => 'nome',
				'id_numerico' => 'id',
			));}
		
		$campo_nome = "operacao"; $request_name = $campo_nome; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){
			$operacao = banco_identificador(Array(
				'id' => banco_escape_field($_REQUEST["operacao"] ? $_REQUEST["operacao"] : $_REQUEST["nome"]),
				'tabela' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campo' => 'operacao',
					'id_nome' => $modulo['tabela']['id_numerico'],
					'id_valor' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
					'sem_status' => true, // REQ-381: como no identificador, nenhuma linha `D` é apagada.
					'where' => 'modulo_id="'.banco_escape_field($_REQUEST["modulo"]).'"',
				),
			));
			
			$alteracoes_name = 'operacao'; $alteracoes[] = Array('campo' => 'field-id', 'valor_antes' => banco_select_campos_antes($alteracoes_name),'valor_depois' => $operacao);
			$campo_nome = 'operacao'; $editar['dados'][] = $campo_nome."='" . $operacao . "'";
		}
		
		// ===== Se houve alterações, modificar no banco de dados junto com campos padrões de atualização
		
		// ===== REQ-405: o que define a permissão só muda por quem a tem.
		
		$define = isset($alterar_id) || isset($operacao) || banco_select_campos_antes('modulo_id') != ($_REQUEST['modulo'] ?? NULL);
		$rotulo = banco_select_campos_antes('nome') != ($_REQUEST['nome'] ?? NULL); // REQ-413
		
		// ===== REQ-381: mover ou renomear mostra antes o que é atingido. Sem a confirmação nada é gravado.
		
		$mudancas = Array();
		if(banco_select_campos_antes('modulo_id') != ($_REQUEST['modulo'] ?? NULL)) $mudancas['mover'] = (string)($_REQUEST['modulo'] ?? '');
		if($rotulo) $mudancas['renomear'] = Array('nome' => (string)($_REQUEST['nome'] ?? ''));
		if(isset($id_novo)) $mudancas['id_novo'] = $id_novo;
		if(isset($operacao) && $operacao !== banco_select_campos_antes('operacao')) $mudancas['chave'] = $operacao;
		
		$recusaCerta = ($define || $rotulo) && catalogo_recusa_certa('operacoes', $id, $define);
		if($mudancas && !$recusaCerta){
			$impacto = catalogo_previa('operacoes', $id, gestor_idioma_registro(), $mudancas);
			if($impacto !== null){
				$token = catalogo_previa_token('operacoes', $id, gestor_idioma_registro(), $mudancas, $impacto);
				if(!catalogo_previa_confirmada($token, $_POST['confirmacao_impacto'] ?? null)) $previa = catalogo_previa_html($impacto, $token, catalogo_url($_GESTOR['modulo-id'], 'editar/', Array('id' => $id)));
			}
		}
		
		if(!isset($previa)){
			if(isset($editar['dados'])){
				// ===== REQ-381: o nome é do idioma do registro; identificador, módulo e chave valem para a operação.
				
				$textos = array_values(preg_grep('/^nome=/', $editar['dados']));
				$comuns = array_values(array_diff($editar['dados'], $textos));
				$marcas = Array(
					$modulo['tabela']['versao']." = ".$modulo['tabela']['versao']." + 1",
					$modulo['tabela']['data_modificacao']."=NOW()",
				);
				$gravacoes = Array();
				if($textos) $gravacoes[] = Array(banco_campos_virgulas(array_merge($textos, $comuns ? Array() : $marcas)), $editar['extra']." AND language='".gestor_idioma_registro()."'");
				if($comuns) $gravacoes[] = Array(banco_campos_virgulas(array_merge($comuns, $marcas)), $editar['extra']);
				
				$escrever = function() use ($gravacoes, $editar, $alteracoes){
					foreach($gravacoes as $gravacao){
						if(banco_update($gravacao[0], $editar['tabela'], $gravacao[1]) === false) return false;
					}
					
					// ===== Incluir no histórico as alterações.
					
					interface_historico_incluir(Array(
						'alteracoes' => $alteracoes,
					));
					
					return true;
				};
				
				if(!autoridade_catalogo_tela('operacoes', $id, $escrever, $define, $rotulo)) gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id));
				$editar = false;
				if(isset($id_novo)) $_GESTOR['modulo-registro-id'] = $id_novo;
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
			foreach(Array('nome' => 'nome', 'operacao' => 'operacao', 'modulo_id' => 'modulo') as $coluna => $campo){
				if(isset($_REQUEST[$campo]) && is_string($_REQUEST[$campo])) $retorno_bd[$coluna] = $_REQUEST[$campo];
			}
		}

		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		$campo = (isset($retorno_bd['campo']) ? $retorno_bd['campo'] : '');
		$operacao = (isset($retorno_bd['operacao']) ? $retorno_bd['operacao'] : '');
		$modulo_id = (isset($retorno_bd['modulo_id']) ? $retorno_bd['modulo_id'] : '');

		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',gestor_texto_html($nome));
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#operacao#',gestor_texto_html($operacao));
		
		// ===== REQ-413: razão da proteção e perfis afetados, antes de gravar.
		
		require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
		$_GESTOR['pagina'] = autoridade_catalogo_pagina($_GESTOR['pagina'], autoridade_catalogo_aviso('operacoes', $id));
		
		// ===== REQ-381: prévia pendente antes do formulário; vínculos depois.
		
		$_GESTOR['pagina'] = ($previa ?? catalogo_desativacao_html('operacoes', $_GESTOR['modulo-id'], $id)).$_GESTOR['pagina']
			.catalogo_vinculos_html('operacoes', $id, gestor_idioma_registro());
		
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
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'modulo',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-label')),
				)
			),
			'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'module',
					'nome' => 'modulo',
					'procurar' => true,
					'limpar' => true,
					'selectClass' => 'three column',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-placeholder')),
					'tabela' => Array(
						'nome' => 'modulos',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'id_selecionado' => $modulo_id,
						'where' => 'language="'.gestor_idioma_registro().'"',
					),
				),
			),
		)
	);
	
	if(!empty($idEscolhido)) $_GESTOR['interface']['editar']['finalizar']['removerNaoAlterarId'] = true;
}

/** REQ-405: situação e exclusão pela listagem e pelos botões passam pela autoridade de quem muda o catálogo. */
function modulos_operacoes_acao($define = true){
	global $_GESTOR;
	
	$id = $_GESTOR['modulo-registro-id'];
	$situacao = $_GESTOR['opcao'] === 'status' ? (string)($_GESTOR['modulo-registro-status'] ?? '') : null;
	$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar']['guarda'] = function($escrever) use ($id, $define, $situacao){
		require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
		
		// REQ-381: a prévia só para quem a guarda aceitaria; a recusa continua sendo a dela.
		if($situacao !== null && $situacao !== 'A' && !catalogo_recusa_certa('operacoes', $id, $define)){
			if($situacao !== 'I') return catalogo_situacao_recusar();

			catalogo_desativacao_conferir('operacoes', 'modulos-operacoes', $id);
		}
		
		return autoridade_catalogo_tela('operacoes', $id, $escrever, $define);
	};
}

function modulos_operacoes_interfaces_padroes(){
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
						'modulo_id',
						'operacao',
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
							'id' => 'modulo_id',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-label')),
							'formatar' => Array(
								'id' => 'outraTabela',
								'tabela' => Array(
									'nome' => 'modulos',
									'campo_trocar' => 'nome',
									'campo_referencia' => 'id',
									'where' => 'language="'.$_GESTOR['linguagem-codigo'].'"',
								),
							),
							'ordenar' => 'asc',
						),
						Array(
							'id' => 'operacao',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-operation-label')),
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
			);
		break;
	}
}

// ==== Ajax

function modulos_operacoes_ajax_opcao(){
	global $_GESTOR;
	
	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
	);
}

// ==== Start

function modulos_operacoes_start(){
	global $_GESTOR;
	
	gestor_incluir_bibliotecas();
	
	if($_GESTOR['ajax']){
		interface_ajax_iniciar();
		
		switch($_GESTOR['ajax-opcao']){
			//case 'opcao': modulos_operacoes_ajax_opcao(); break;
		}
		
		interface_ajax_finalizar();
	} else {
		modulos_operacoes_interfaces_padroes();
		
		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			case 'adicionar': modulos_operacoes_adicionar(); break;
			case 'editar': modulos_operacoes_editar(); break;
			case 'status': modulos_operacoes_acao($_GESTOR['modulo-registro-status'] !== 'A'); break;
			case 'excluir': modulos_operacoes_acao(); break;
		}
		
		interface_finalizar();
	}
}

modulos_operacoes_start();

?>
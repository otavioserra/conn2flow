<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'admin-paginas';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/admin-paginas.json'), true);
gestor_incluir_biblioteca('paginas-layouts-perfis');
gestor_incluir_biblioteca('paginas-visibilidade');

// Datas de agendamento (BATCH-075/Meta 5) usam formato.php (formato_data_hora_br_para_datetime).
gestor_incluir_biblioteca('formato');

function admin_paginas_adicionar(){
	global $_GESTOR;
	// req-219: página Tailwind com bundle (layout + página + componentes do editor num CSS só). Sem o
	// flag, os sidecars dos componentes entram depois e `grid-cols-1` vence `md:grid-cols-2`.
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
					'campo' => 'pagina-nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'paginaCaminho',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')),
					'min' => 1,
				)
			)
		));
		
		// ===== Definição do identificador
		
		$campos = null;
		$campo_sem_aspas_simples = false;
		
		$id = banco_identificador(Array(
			'id' => banco_escape_field($_REQUEST["pagina-nome"]),
			'tabela' => Array(
				'nome' => $modulo['tabela']['nome'],
				'campo' => $modulo['tabela']['id'],
				'id_nome' => $modulo['tabela']['id_numerico'],
				'where' => "language='".$_GESTOR['linguagem-codigo']."'",
			),
		));
		
		// ===== Verificar se os campos enviados não existem no banco de dados
		
		$exiteCampo = interface_verificar_campos(Array(
			'campo' => 'caminho',
			'valor' => banco_escape_field($_REQUEST['paginaCaminho']),
			'language' => true,
		));
		
		if($exiteCampo){
			$alerta = gestor_variaveis(Array('modulo' => 'interface','id' => 'alert-there-is-a-field'));
			$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')));
			$alerta = modelo_var_troca($alerta,"#value#",gestor_texto_html($_REQUEST['paginaCaminho']));
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar($_GESTOR['modulo-id'].'/adicionar/');
		}
		
		// ===== Variaveis globais alterar.
		
		$open = $_GESTOR['variavel-global']['open'];
		$close = $_GESTOR['variavel-global']['close'];
		$openText = $_GESTOR['variavel-global']['openText'];
		$closeText = $_GESTOR['variavel-global']['closeText'];
		
		$_REQUEST['html'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['html']);
		$_REQUEST['css'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['css']);
		$_REQUEST['css_compiled'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['css_compiled']);
		$_REQUEST['html_extra_head'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['html_extra_head']);
		
		// ===== Campos gerais
		
		$campo_nome = "id_usuarios"; $campo_valor = $usuario['id_usuarios']; 			$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "nome"; $post_nome = "pagina-nome"; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);

		$campo_nome = "layout_id"; $post_nome = 'layout';		 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		paginas_layouts_perfis_validar_layout_padrao($_REQUEST, $_GESTOR['modulo-id']);
		$layoutsUsersProfiles = paginas_layouts_perfis_json($_REQUEST);
		if($layoutsUsersProfiles !== null) $campos[] = Array('layouts_users_profiles', banco_escape_field($layoutsUsersProfiles));
		$campo_nome = "tipo"; $post_nome = $campo_nome; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "framework_css"; $post_nome = $campo_nome; 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "modulo"; $post_nome = $campo_nome; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "opcao"; $post_nome = 'pagina-opcao'; 							if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "caminho"; $post_nome = 'paginaCaminho'; 							if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "html"; $post_nome = $campo_nome; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "css"; $post_nome = $campo_nome; 									if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "css_compiled"; $post_nome = $campo_nome; 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));

		// req-141 / CR-002: carimba a procedência do CSS gravado. Sem o carimbo o recurso nasce sem
		// procedência conhecida, conta como stale para sempre e a auditoria nunca zera.
		$procedenciaCss = gestor_css_procedencia_para_recurso(
			(isset($_REQUEST['html']) ? $_REQUEST['html'] : ''),
			(isset($_REQUEST['css']) ? $_REQUEST['css'] : ''),
			(isset($_REQUEST['layout']) ? $_REQUEST['layout'] : ''),
			'paginas'
		);

		if($procedenciaCss !== '') $campos[] = Array('css_source_hash',banco_escape_field($procedenciaCss));

		$campo_nome = "html_extra_head"; $post_nome = $campo_nome; 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		// req-110: metadados de compartilhamento social (OpenGraph). O caminho do arquivo vem do campo
		// oculto `-caminho` do image picker; o id numérico não é usado (árvore física, BATCH-090).
		$campo_nome = "imagem_destaque"; $post_nome = 'imagem_destaque-caminho';		if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "og_titulo"; $post_nome = $campo_nome;							if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "og_descricao"; $post_nome = $campo_nome;							if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		// req-112: meta tags clássicas de SEO. Keywords passam pelo normalizador antes do banco.
		$campo_nome = "meta_descricao"; $post_nome = $campo_nome;						if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "meta_keywords"; $post_nome = $campo_nome;						if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field(gestor_meta_keywords_normalizar($_REQUEST[$post_nome])));
		$campo_nome = "raiz"; $post_nome = $campo_nome; 								if(!empty($_REQUEST[$post_nome]))		$campos[] = Array($campo_nome,'1',true);
		
		if(gestor_acesso('permissao-pagina')){
			$campo_nome = "sem_permissao"; $post_nome = $campo_nome; 							if(!empty($_REQUEST[$post_nome]))		$campos[] = Array($campo_nome,'1',true);
		}
		// req-275: visibilidade e link direto privado (independente do "sem permissão").
		foreach(paginas_visibilidade_campos_adicionar($_REQUEST) as $__visCampo){ $campos[] = $__visCampo; }
		
		// ===== Campos comuns
		
		$campo_nome = 'language '; $campo_valor = $_GESTOR['linguagem-codigo']; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$__dpi = formato_data_hora_br_para_datetime(isset($_REQUEST['data_publicacao_inicio']) ? $_REQUEST['data_publicacao_inicio'] : ''); if($__dpi !== null){ $campos[] = Array('data_publicacao_inicio', $__dpi); }
		$__dpf = formato_data_hora_br_para_datetime(isset($_REQUEST['data_publicacao_fim']) ? $_REQUEST['data_publicacao_fim'] : ''); if($__dpf !== null){ $campos[] = Array('data_publicacao_fim', $__dpf); }
		$__dcr = formato_data_hora_br_para_datetime(isset($_REQUEST['data_criacao']) ? $_REQUEST['data_criacao'] : ''); $campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = ($__dcr !== null ? "'".$__dcr."'" : 'NOW()'); 		$campos[] = Array($campo_nome,$campo_valor,true);
		$__dmo = formato_data_hora_br_para_datetime(isset($_REQUEST['data_modificacao']) ? $_REQUEST['data_modificacao'] : ''); $campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = ($__dmo !== null ? "'".$__dmo."'" : 'NOW()'); 	$campos[] = Array($campo_nome,$campo_valor,true);
	
		banco_insert_name
		(
			$campos,
			$modulo['tabela']['nome']
		);
		
		// req-110: nova página pública entra no sitemap.
		$_GESTOR['modulo-registro-id'] = $id;
		admin_paginas_sitemap_sincronizar();

		// Hook: notificar que um registro do módulo foi adicionado no banco de dados
		hook_do_action($_GESTOR['modulo-id'], 'adicionar.banco', $id, [
			'nome' => banco_escape_field($_REQUEST['pagina-nome'] ?? ''),
			'caminho' => banco_escape_field($_REQUEST['paginaCaminho'] ?? ''),
			'tipo' => banco_escape_field($_REQUEST['tipo'] ?? ''),
			'modulo' => banco_escape_field($_REQUEST['modulo'] ?? ''),
		]);

		gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
	}

	// ===== Permissão de páginas
	
	if(!gestor_acesso('permissao-pagina')){
		$cel_nome = 'permissao-pagina'; $cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	}	
	$_GESTOR['pagina'] = paginas_visibilidade_formulario($_GESTOR['pagina'], null, $_GESTOR['modulo-id']); // req-275
	
	// Incluir o Componente Editor HTML na página

	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#html-editor#',html_editor_componente([
		'alvo' => 'paginas',
		// req-110: a aba "SEO & Compartilhamento" já nasce disponível na criação da página.
		'seo' => Array(
			'og_titulo' => '',
			'og_descricao' => '',
			'meta_descricao' => '',
			'meta_keywords' => '',
		),
	]));

	// ===== Inclusão Módulo JS
	
	$_GESTOR['pagina'] = paginas_layouts_perfis_formulario($_GESTOR['pagina'], $retorno_bd['layouts_users_profiles'] ?? null, $_GESTOR['modulo-id']);
	gestor_pagina_javascript_incluir();
	
	// ===== Interface adicionar finalizar opções
	
	$_GESTOR['interface']['adicionar']['finalizar'] = Array(
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
					'identificador' => 'pagina-nome',
				),
				Array(
					'regra' => 'texto-obrigatorio-verificar-campo',
					'campo' => 'caminho',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')),
					'identificador' => 'paginaCaminho',
					'language' => true,
					'regrasExtra' => Array(
						Array(
							'regra' => 'regexNecessary',
							'regex' => '/^.*\/$/gi',
							'regexNecessaryChars' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'path-necessary-chars')),
						)
					),
					'removerRegra' => Array(
						'minLength[3]'
					),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'layout',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-layout-label')),
					'identificador' => 'layout',
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'tipo',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-label')),
					'identificador' => 'tipo',
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'framework_css',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-framework-css-label')),
					'identificador' => 'framework_css',
				)
			),
			'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'layout',
					'nome' => 'layout',
					'procurar' => true,
					'limpar' => true,
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-layout-placeholder')),
					'tabela' => Array(
						'nome' => 'layouts',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'where' => 'language="'.$_GESTOR['linguagem-codigo'].'"',
					),
				),
				Array(
					'tipo' => 'select',
					'id' => 'module',
					'nome' => 'modulo',
					'procurar' => true,
					'limpar' => true,
					'selectClass' => 'gestorModule',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-placeholder')),
					'tabela' => Array(
						'nome' => 'modulos',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'where' => "modulo_grupo_id!='bibliotecas' AND language='".$_GESTOR['linguagem-codigo']."'",
					),
				),
				Array(
					'tipo' => 'select',
					'id' => 'type',
					'nome' => 'tipo',
					'selectClass' => 'pagina-tipo',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-placeholder')),
					'dados' => $modulo['resources'][$_GESTOR['linguagem-codigo']]['selectDadosTipo'],
					'valor_selecionado' => 'pagina',
				),
				Array(
					'tipo' => 'select',
					'id' => 'framework-css',
					'nome' => 'framework_css',
					'selectClass' => 'frameworkCSS',
					'valor_selecionado' => 'tailwindcss',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-framework-css-label')),
					'dados' => $modulo['selectDadosFrameworkCSS'],
				),
				// req-110: imagem de destaque (og:image) da aba "SEO & Compartilhamento".
				Array(
					'tipo' => 'imagepick',
					'id' => 'featured-image',
					'nome' => 'imagem_destaque',
					'caminho' => '',
				),
			)
		)
	);
}

function admin_paginas_editar(){
	global $_GESTOR;
	// req-219: página Tailwind com bundle (layout + página + componentes do editor num CSS só). Sem o
	// flag, os sidecars dos componentes entram depois e `grid-cols-1` vence `md:grid-cols-2`.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do registro
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para editar.
	
	$camposBanco = Array(
		'nome',
		'caminho',
		'layout_id', // substitui id_layouts
		'layouts_users_profiles',
		'modulo',
		'tipo',
		'opcao',
		'raiz',
		'sem_permissao',
		'html',
		'css',
		'css_precompiled',
		'css_compiled', // Novo campo
		'html_extra_head', // Novo campo
		'framework_css',
		// req-110: metadados de compartilhamento social (OpenGraph).
		'imagem_destaque',
		'og_titulo',
		'og_descricao',
		// req-112: meta tags clássicas de SEO.
		'meta_descricao',
		'meta_keywords',
	);
	// req-275: visibilidade e link direto privado.
	if(paginas_visibilidade_habilitada()) array_push($camposBanco, 'visivel', 'hash_privado');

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
					'campo' => 'pagina-nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'paginaCaminho',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')),
					'min' => 1,
				)
			)
		));
		
		// ===== Verificar se os campos enviados não existem no banco de dados
		
		$exiteCampo = interface_verificar_campos(Array(
			'campo' => 'caminho',
			'valor' => banco_escape_field($_REQUEST['paginaCaminho']),
			'language' => true,
		));
		
		if($exiteCampo){
			$alerta = gestor_variaveis(Array('modulo' => 'interface','id' => 'alert-there-is-a-field'));
			$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')));
			$alerta = modelo_var_troca($alerta,"#value#",gestor_texto_html($_REQUEST['paginaCaminho']));
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id));
		}
		
		// ===== Valores padrões da tabela e regras para o campo nome
		
		$editar = Array(
			'tabela' => $modulo['tabela']['nome'],
			'extra' => "WHERE ".$modulo['tabela']['id']."='".$id."' AND ".$modulo['tabela']['status']."!='D' AND language='".gestor_idioma_registro()."'",
		);
		
		$campo_nome = "nome"; $request_name = 'pagina-nome'; $alteracoes_name = 'name'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; if(!isset($_REQUEST['_gestor-nao-alterar-id'])){$alterar_id = true;} $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		
		// ===== Se mudar o nome, mudar o identificador do registro
		
		if(isset($alterar_id)){
			$layouts = banco_select_name
			(
				banco_campos_virgulas(Array(
					$modulo['tabela']['id_numerico'],
				))
				,
				$modulo['tabela']['nome'],
				"WHERE ".$modulo['tabela']['id']."='".$id."'"
			);
			
			if($layouts){
				$id_novo = banco_identificador(Array(
					'id' => banco_escape_field($_REQUEST["pagina-nome"]),
					'tabela' => Array(
						'nome' => $modulo['tabela']['nome'],
						'campo' => $modulo['tabela']['id'],
						'id_nome' => $modulo['tabela']['id_numerico'],
						'id_valor' => $layouts[0][$modulo['tabela']['id_numerico']],
						'where' => "language='".gestor_idioma_registro()."'",
					),
				));
				
				$alteracoes_name = 'id'; $alteracoes[] = Array('campo' => 'field-id', 'valor_antes' => $id,'valor_depois' => $id_novo);
				$campo_nome = $modulo['tabela']['id']; $editar['dados'][] = $campo_nome."='" . $id_novo . "'";
				$_GESTOR['modulo-registro-id'] = $id_novo;
			}
		}
		
		// ===== Variaveis globais alterar.
		
		$open = $_GESTOR['variavel-global']['open'];
		$close = $_GESTOR['variavel-global']['close'];
		$openText = $_GESTOR['variavel-global']['openText'];
		$closeText = $_GESTOR['variavel-global']['closeText'];
		
		$_REQUEST['html'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['html']);
		$_REQUEST['css'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['css']);
		$_REQUEST['css_compiled'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['css_compiled']);
		$_REQUEST['html_extra_head'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['html_extra_head']);
		
		// ===== Atualização dos demais campos.

		$campo_nome = "layout_id"; $request_name = 'layout'; $alteracoes_name = 'layout'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		paginas_layouts_perfis_validar_layout_padrao($_REQUEST, $_GESTOR['modulo-id']);
		$layoutsUsersProfiles = paginas_layouts_perfis_json($_REQUEST);
		if(banco_select_campos_antes('layouts_users_profiles') !== $layoutsUsersProfiles) $editar['dados'][] = 'layouts_users_profiles='.($layoutsUsersProfiles === null ? 'NULL' : "'".banco_escape_field($layoutsUsersProfiles)."'");
		$campo_nome = "tipo"; $request_name = $campo_nome; $alteracoes_name = 'type'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		$campo_nome = "framework_css"; $request_name = $campo_nome; $alteracoes_name = 'framework-css'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		$campo_nome = "modulo"; $request_name = $campo_nome; $alteracoes_name = 'module'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		$campo_nome = "opcao"; $request_name = 'pagina-opcao'; $alteracoes_name = 'option'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		$campo_nome = "caminho"; $request_name = 'paginaCaminho'; $alteracoes_name = 'path'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name])); $caminhoMudou = banco_select_campos_antes($campo_nome);}
		
		$campo_nome = "raiz"; $request_name = $campo_nome; $alteracoes_name = 'root'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? '1' : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($_REQUEST[$request_name]) ? '1' : 'NULL'); $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'filtro' => 'checkbox','valor_antes' => (banco_select_campos_antes($campo_nome) ? '1' : '0'),'valor_depois' => (isset($_REQUEST[$request_name]) ? '1' : '0'));}
		
		if(gestor_acesso('permissao-pagina')){
			$campo_nome = "sem_permissao"; $request_name = $campo_nome; $alteracoes_name = 'permission'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? '1' : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($_REQUEST[$request_name]) ? '1' : 'NULL'); $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'filtro' => 'checkbox','valor_antes' => (banco_select_campos_antes($campo_nome) ? '1' : '0'),'valor_depois' => (isset($_REQUEST[$request_name]) ? '1' : '0'));}
		}
		// req-275: visibilidade e link direto privado (independente do "sem permissão").
		foreach(paginas_visibilidade_campos_editar($_REQUEST, banco_select_campos_antes('visivel'), banco_select_campos_antes('hash_privado')) as $__visSet){ $editar['dados'][] = $__visSet; }
		
		$campo_nome = "html"; $request_name = $campo_nome; $alteracoes_name = $campo_nome; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label');if(banco_select_campos_antes($campo_nome)){ $backups[] = Array('campo' => $campo_nome,'valor' => addslashes(banco_select_campos_antes($campo_nome)));}}
		$campo_nome = "css"; $request_name = $campo_nome; $alteracoes_name = $campo_nome; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label');if(banco_select_campos_antes($campo_nome)){ $backups[] = Array('campo' => $campo_nome,'valor' => addslashes(banco_select_campos_antes($campo_nome)));}}
		$campo_nome = "css_compiled"; $request_name = $campo_nome; $alteracoes_name = 'css-compiled'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label');if(banco_select_campos_antes($campo_nome)){ $backups[] = Array('campo' => $campo_nome,'valor' => addslashes(banco_select_campos_antes($campo_nome)));}} // Novo campo

		// req-141 / CR-002: o carimbo acompanha a autoria que fica gravada — o valor enviado quando ele
		// veio, o valor atual quando o campo não foi tocado nesta edição.
		$procedenciaCss = gestor_css_procedencia_para_recurso(
			(isset($_REQUEST['html']) ? $_REQUEST['html'] : banco_select_campos_antes('html')),
			(isset($_REQUEST['css']) ? $_REQUEST['css'] : banco_select_campos_antes('css')),
			(isset($_REQUEST['layout']) ? $_REQUEST['layout'] : ''),
			'paginas'
		);

		if($procedenciaCss !== '') $editar['dados'][] = "css_source_hash='".banco_escape_field($procedenciaCss)."'";

		$campo_nome = "html_extra_head"; $request_name = $campo_nome; $alteracoes_name = 'html-extra-head'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label');if(banco_select_campos_antes($campo_nome)){ $backups[] = Array('campo' => $campo_nome,'valor' => addslashes(banco_select_campos_antes($campo_nome)));}} // Novo campo

		// ===== req-110: metadados de compartilhamento social. Campo vazio GRAVA vazio (o usuário
		//       pode querer remover o título social e voltar ao fallback), então a comparação usa o
		//       valor sempre presente do request, e não `isset`.
		$campo_nome = "imagem_destaque"; $request_name = 'imagem_destaque-caminho'; $alteracoes_name = 'featured-image'; $__v = isset($_REQUEST[$request_name]) ? trim((string)$_REQUEST[$request_name]) : ''; if(isset($_REQUEST[$request_name]) && banco_select_campos_antes($campo_nome) != $__v){$editar['dados'][] = $campo_nome."='" . banco_escape_field($__v) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($__v));}
		$campo_nome = "og_titulo"; $request_name = $campo_nome; $alteracoes_name = 'og-title'; $__v = isset($_REQUEST[$request_name]) ? trim((string)$_REQUEST[$request_name]) : ''; if(isset($_REQUEST[$request_name]) && banco_select_campos_antes($campo_nome) != $__v){$editar['dados'][] = $campo_nome."='" . banco_escape_field($__v) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($__v));}
		$campo_nome = "og_descricao"; $request_name = $campo_nome; $alteracoes_name = 'og-description'; $__v = isset($_REQUEST[$request_name]) ? trim((string)$_REQUEST[$request_name]) : ''; if(isset($_REQUEST[$request_name]) && banco_select_campos_antes($campo_nome) != $__v){$editar['dados'][] = $campo_nome."='" . banco_escape_field($__v) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($__v));}
		$campo_nome = "meta_descricao"; $request_name = $campo_nome; $alteracoes_name = 'meta-description'; $__v = isset($_REQUEST[$request_name]) ? trim((string)$_REQUEST[$request_name]) : ''; if(isset($_REQUEST[$request_name]) && banco_select_campos_antes($campo_nome) != $__v){$editar['dados'][] = $campo_nome."='" . banco_escape_field($__v) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($__v));}
		$campo_nome = "meta_keywords"; $request_name = $campo_nome; $alteracoes_name = 'meta-keywords'; $__v = isset($_REQUEST[$request_name]) ? gestor_meta_keywords_normalizar($_REQUEST[$request_name]) : ''; if(isset($_REQUEST[$request_name]) && banco_select_campos_antes($campo_nome) != $__v){$editar['dados'][] = $campo_nome."='" . banco_escape_field($__v) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($__v));}
		
		// ===== Se houve alterações, modificar no banco de dados junto com campos padrões de atualização
		
		if(isset($editar['dados'])){
			$campo_nome = 'user_modified'; $editar['dados'][] = $campo_nome." = 1";
			$campo_nome = $modulo['tabela']['versao']; $editar['dados'][] = $campo_nome." = ".$campo_nome." + 1";
			// ===== Agendamento e datas retroativas (BATCH-075 / Meta 5)
			$__dpi_e = formato_data_hora_br_para_datetime(isset($_REQUEST['data_publicacao_inicio']) ? $_REQUEST['data_publicacao_inicio'] : ''); if($__dpi_e !== null){ $editar['dados'][] = "data_publicacao_inicio='".$__dpi_e."'"; } else if(isset($_REQUEST['data_publicacao_inicio_limpar'])){ $editar['dados'][] = "data_publicacao_inicio=NULL"; }
			$__dpf_e = formato_data_hora_br_para_datetime(isset($_REQUEST['data_publicacao_fim']) ? $_REQUEST['data_publicacao_fim'] : ''); if($__dpf_e !== null){ $editar['dados'][] = "data_publicacao_fim='".$__dpf_e."'"; } else if(isset($_REQUEST['data_publicacao_fim_limpar'])){ $editar['dados'][] = "data_publicacao_fim=NULL"; }
			$__dcr_e = formato_data_hora_br_para_datetime(isset($_REQUEST['data_criacao']) ? $_REQUEST['data_criacao'] : ''); if($__dcr_e !== null){ $editar['dados'][] = $modulo['tabela']['data_criacao']."='".$__dcr_e."'"; }
			$campo_nome = $modulo['tabela']['data_modificacao']; $__dmo_e = formato_data_hora_br_para_datetime(isset($_REQUEST['data_modificacao']) ? $_REQUEST['data_modificacao'] : ''); $editar['dados'][] = $campo_nome."=".($__dmo_e !== null ? "'".$__dmo_e."'" : "NOW()");
			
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
			
			// ===== Incluir no backup os campos.
			
			if(isset($backups)){
				foreach($backups as $backup){
					interface_backup_campo_incluir(Array(
						'id_numerico' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
						'versao' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['versao'])),
						'campo' => $backup['campo'],
						'valor' => $backup['valor'],
					));
				}
			}
			
			// ===== Incluir no histórico as alterações.
			
			interface_historico_incluir(Array(
				'id' => $id,
				'tabela' => Array(
					'nome' => $modulo['tabela']['nome'],
					'id_numerico' => $modulo['tabela']['id_numerico'],
					'versao' => $modulo['tabela']['versao'],
				),
				'alteracoes' => $alteracoes,
			));
			
			$_GESTOR['modulo-registro-id'] = (isset($id_novo) ? $id_novo : $id);

			// Hook: notificar que um registro do módulo foi editado no banco
			hook_do_action($_GESTOR['modulo-id'], 'editar.banco', (isset($id_novo) ? $id_novo : $id), [
				'nome' => banco_escape_field($_REQUEST['pagina-nome'] ?? ''),
				'caminho' => banco_escape_field($_REQUEST['paginaCaminho'] ?? ''),
				'alteracoes' => $alteracoes ?? [],
			]);

			// ===== Se mudou o caminho, criar página 301 do caminho

			if(isset($caminhoMudou)){
				// req-112: o id numérico é lido DIRETO da tabela, e não por
				// `interface_modulo_variavel_valor()`. Aquela helper chama `gestor_redirecionar_raiz()`
				// quando não encontra o registro — um `exit` no meio da gravação, que abortava o 301
				// sem aviso — e ainda aplica um filtro por `id_hosts` que não vale para este módulo.
				$id_atual = (isset($id_novo) ? $id_novo : $id);

				$registro = banco_select_name
				(
					banco_campos_virgulas(Array($modulo['tabela']['id_numerico'])),
					$modulo['tabela']['nome'],
					"WHERE ".$modulo['tabela']['id']."='".banco_escape_field($id_atual)."'"
					." AND language='".gestor_idioma_registro()."'"
					." AND ".$modulo['tabela']['status']."!='D'"
				);

				$id_numerico = $registro ? $registro[0][$modulo['tabela']['id_numerico']] : null;

				if($id_numerico){
					// F10 do review de 2026-08-15: a dedup (que era por `caminho` apenas) passou para
					// a helper compartilhada, com escopo por par (caminho, id_paginas) — ver
					// gestor_pagina_301_registrar() na biblioteca `gestor`.
					gestor_pagina_301_registrar($id_numerico, $caminhoMudou);
				} else if(function_exists('log_disco')) {
					log_disco('301 não registrado: id numérico não encontrado para a página '.$id_atual, 'admin-paginas');
				}
			}

			// req-110/req-112: caminho, status e permissão podem ter mudado — o sitemap acompanha.
			// Quando o caminho mudou, a URL ANTIGA sai do XML antes de a nova entrar.
			admin_paginas_sitemap_sincronizar(false, (isset($caminhoMudou) ? $caminhoMudou : null));
		}
		
		// ===== Reler URL.
		
		gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.(isset($id_novo) ? $id_novo : $id)));
	}
	
	// ===== Permissão de páginas
	
	if(!gestor_acesso('permissao-pagina')){
		$cel_nome = 'permissao-pagina'; $cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	}	
	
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
		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		$caminho = (isset($retorno_bd['caminho']) ? $retorno_bd['caminho'] : '');
		$layout_id = (isset($retorno_bd['layout_id']) ? $retorno_bd['layout_id'] : '');
		$bd_modulo = (isset($retorno_bd['modulo']) ? $retorno_bd['modulo'] : '');
		$tipo = (isset($retorno_bd['tipo']) ? $retorno_bd['tipo'] : '');
		$framework_css = (isset($retorno_bd['framework_css']) ? $retorno_bd['framework_css'] : '');
		$opcao = (isset($retorno_bd['opcao']) ? $retorno_bd['opcao'] : '');
		$html = (isset($retorno_bd['html']) ? htmlentities($retorno_bd['html']) : '');
		$css = (isset($retorno_bd['css']) ? $retorno_bd['css'] : '');
		$css_precompiled = (isset($retorno_bd['css_precompiled']) ? $retorno_bd['css_precompiled'] : '');
		$css_compiled = (isset($retorno_bd['css_compiled']) ? $retorno_bd['css_compiled'] : '');
		$html_extra_head = (isset($retorno_bd['html_extra_head']) ? $retorno_bd['html_extra_head'] : '');
		$raiz = (isset($retorno_bd['raiz']) ? true : false);
		$sem_permissao = gestor_pagina_sem_permissao($retorno_bd['sem_permissao'] ?? null); // req-268: '0' é restrita.
		// req-110: metadados de compartilhamento social.
		$imagem_destaque = (isset($retorno_bd['imagem_destaque']) ? $retorno_bd['imagem_destaque'] : '');
		$og_titulo = (isset($retorno_bd['og_titulo']) ? $retorno_bd['og_titulo'] : '');
		$og_descricao = (isset($retorno_bd['og_descricao']) ? $retorno_bd['og_descricao'] : '');
		$meta_descricao = (isset($retorno_bd['meta_descricao']) ? $retorno_bd['meta_descricao'] : '');
		$meta_keywords = (isset($retorno_bd['meta_keywords']) ? $retorno_bd['meta_keywords'] : '');
		
		// ===== Variaveis globais alterar.
		
		$open = $_GESTOR['variavel-global']['open'];
		$close = $_GESTOR['variavel-global']['close'];
		$openText = $_GESTOR['variavel-global']['openText'];
		$closeText = $_GESTOR['variavel-global']['closeText'];
		
		$html = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $html);
		$css = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $css);
		$css_compiled = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $css_compiled);
		$html_extra_head = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $html_extra_head);

		// ===== Detectar classe do editor Quill

		if (strpos($html, 'ql-container ql-snow') !== false) {
			gestor_js_variavel_incluir('publisherQuillClassDetected',true);
		}
		
		// ===== Alterar demais variáveis.
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#url#',gestor_texto_html('http'.(isset($_SERVER['HTTPS']) ? 's':'').'://'.$_SERVER['SERVER_NAME'].$_GESTOR['url-raiz'].($caminho == '/' ? '' : $caminho)));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#pagina-nome#',gestor_texto_html($nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#caminho#',gestor_texto_html($caminho));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#id#',gestor_texto_html($id));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#opcao#',gestor_texto_html($opcao));
		
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#raiz#',($raiz ? 'checked' : ''));
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#sem_permissao#',($sem_permissao ? 'checked' : ''));
		$_GESTOR['pagina'] = paginas_visibilidade_formulario($_GESTOR['pagina'], $retorno_bd, $_GESTOR['modulo-id']); // req-275

		$variaveisTrocarDepois['pagina-css'] = $css;
		$variaveisTrocarDepois['pagina-css-compiled'] = $css_compiled;
		$variaveisTrocarDepois['pagina-html'] = $html;
		$variaveisTrocarDepois['pagina-html-extra-head'] = $html_extra_head;

		// Incluir o Componente Editor HTML na página

		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#html-editor#',html_editor_componente([
			'editar' => true,
			'modulo' => $modulo,
			'alvo' => 'paginas',
			'css_precompiled' => $css_precompiled,
			// req-117: o layout entra no baseline do editor porque é ele quem entrega theme, base e
			// Preflight à página no runtime. Sem isso o CSS compilado grava tudo de novo.
			'layout_id' => $layout_id,
			// req-110: aba "SEO & Compartilhamento" com os metadados desta página.
			'seo' => Array(
				'og_titulo' => $og_titulo,
				'og_descricao' => $og_descricao,
				'meta_descricao' => $meta_descricao,
				'meta_keywords' => $meta_keywords,
			),
		]));

		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		// req-219: selo de status pelo ajudante do interface (Fomantic ou Tailwind conforme a página).
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Inclusão Módulo JS
	
	$_GESTOR['pagina'] = paginas_layouts_perfis_formulario($_GESTOR['pagina'], $retorno_bd['layouts_users_profiles'] ?? null, $_GESTOR['modulo-id']);
	gestor_pagina_javascript_incluir();
	
	// ===== Interface editar finalizar opções
	
	$_GESTOR['interface']['editar']['finalizar'] = Array(
		'id' => $id,
		'metaDados' => $metaDados,
		'variaveisTrocarDepois' => $variaveisTrocarDepois,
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
					'identificador' => 'pagina-nome',
				),
				Array(
					'regra' => 'texto-obrigatorio-verificar-campo',
					'campo' => 'caminho',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')),
					'identificador' => 'paginaCaminho',
					'language' => true,
					'regrasExtra' => Array(
						Array(
							'regra' => 'regexNecessary',
							'regex' => '/^.*\/$/gi',
							'regexNecessaryChars' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'path-necessary-chars')),
						)
					),
					'removerRegra' => Array(
						'minLength[3]'
					),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'layout',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-layout-label')),
					'identificador' => 'layout',
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'tipo',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-label')),
					'identificador' => 'tipo',
				)
			),
			'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'layout',
					'nome' => 'layout',
					'procurar' => true,
					'limpar' => true,
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-layout-placeholder')),
					'tabela' => Array(
						'nome' => 'layouts',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'id_selecionado' => $layout_id,
						'where' => 'language="'.gestor_idioma_registro().'"',
					),
				),
				Array(
					'tipo' => 'select',
					'id' => 'module',
					'nome' => 'modulo',
					'procurar' => true,
					'limpar' => true,
					'selectClass' => 'gestorModule',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-placeholder')),
					'tabela' => Array(
						'nome' => 'modulos',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'id_selecionado' => $bd_modulo,
						'where' => "modulo_grupo_id!='bibliotecas' AND language='".gestor_idioma_registro()."'",
					),
				),
				Array(
					'tipo' => 'select',
					'id' => 'type',
					'nome' => 'tipo',
					'selectClass' => 'pagina-tipo',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-placeholder')),
					'valor_selecionado' => $tipo,
					'dados' => $modulo['resources'][$_GESTOR['linguagem-codigo']]['selectDadosTipo'],
				),
				Array(
					'tipo' => 'select',
					'id' => 'framework-css',
					'nome' => 'framework_css',
					'selectClass' => 'frameworkCSS',
					'valor_selecionado' => $framework_css,
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-framework-css-label')),
					'dados' => $modulo['selectDadosFrameworkCSS'],
				),
				// req-110: imagem de destaque (og:image) na aba "SEO & Compartilhamento" do Editor HTML.
				// O placeholder `<span>#imagepick-featured-image#</span>` vive no componente
				// `html-editor-seo`, já inserido em $_GESTOR['pagina'] por html_editor_componente().
				Array(
					'tipo' => 'imagepick',
					'id' => 'featured-image',
					'nome' => 'imagem_destaque',
					'caminho' => $imagem_destaque,
				),
			)
		)
	);
}

function admin_paginas_clonar(){
	global $_GESTOR;
	// req-219: página Tailwind com bundle (layout + página + componentes do editor num CSS só). Sem o
	// flag, os sidecars dos componentes entram depois e `grid-cols-1` vence `md:grid-cols-2`.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do registro a ser clonado.
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para clonar.

	$camposBanco = Array(
		'caminho',
		'layout_id', // substitui id_layouts
		'layouts_users_profiles',
		'modulo',
		'tipo',
		'opcao',
		'raiz',
		'sem_permissao',
		'html',
		'css',
		'css_compiled', // Novo campo
		'html_extra_head', // Novo campo
		'framework_css',
		// req-110: metadados de compartilhamento social acompanham o clone.
		'imagem_destaque',
		'og_titulo',
		'og_descricao',
		// req-112: meta tags clássicas de SEO.
		'meta_descricao',
		'meta_keywords',
	);
	// req-275: visibilidade e link direto privado.
	if(paginas_visibilidade_habilitada()) array_push($camposBanco, 'visivel', 'hash_privado');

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
					'campo' => 'pagina-nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'paginaCaminho',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')),
					'min' => 1,
				)
			)
		));
		
		// ===== Definição do identificador
		
		$campos = null;
		$campo_sem_aspas_simples = false;
		
		$id = banco_identificador(Array(
			'id' => banco_escape_field($_REQUEST["pagina-nome"]),
			'tabela' => Array(
				'nome' => $modulo['tabela']['nome'],
				'campo' => $modulo['tabela']['id'],
				'id_nome' => $modulo['tabela']['id_numerico'],
				'where' => "language='".gestor_idioma_registro()."'",
			),
		));
		
		// ===== Verificar se os campos enviados não existem no banco de dados
		
		$exiteCampo = interface_verificar_campos(Array(
			'campo' => 'caminho',
			'valor' => banco_escape_field($_REQUEST['paginaCaminho']),
			'language' => true,
		));
		
		if($exiteCampo){
			$alerta = gestor_variaveis(Array('modulo' => 'interface','id' => 'alert-there-is-a-field'));
			$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')));
			$alerta = modelo_var_troca($alerta,"#value#",gestor_texto_html($_REQUEST['paginaCaminho']));
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar($_GESTOR['modulo-id'].'/adicionar/');
		}
		
		// ===== Variaveis globais alterar.
		
		$open = $_GESTOR['variavel-global']['open'];
		$close = $_GESTOR['variavel-global']['close'];
		$openText = $_GESTOR['variavel-global']['openText'];
		$closeText = $_GESTOR['variavel-global']['closeText'];
		
		$_REQUEST['html'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['html']);
		$_REQUEST['css'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['css']);
		$_REQUEST['css_compiled'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['css_compiled']);
		$_REQUEST['html_extra_head'] = preg_replace("/".preg_quote($openText)."(.+?)".preg_quote($closeText)."/", strtolower($open."$1".$close), $_REQUEST['html_extra_head']);
		
		// ===== Campos gerais
		
		$campo_nome = "id_usuarios"; $campo_valor = $usuario['id_usuarios']; 			$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "nome"; $post_nome = "pagina-nome"; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);

		$campo_nome = "layout_id"; $post_nome = 'layout';		 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		paginas_layouts_perfis_validar_layout_padrao($_REQUEST, $_GESTOR['modulo-id']);
		$layoutsUsersProfiles = paginas_layouts_perfis_json($_REQUEST);
		if($layoutsUsersProfiles !== null) $campos[] = Array('layouts_users_profiles', banco_escape_field($layoutsUsersProfiles));
		$campo_nome = "tipo"; $post_nome = $campo_nome; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "framework_css"; $post_nome = $campo_nome; 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "modulo"; $post_nome = $campo_nome; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "opcao"; $post_nome = 'pagina-opcao'; 							if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "caminho"; $post_nome = 'paginaCaminho'; 							if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "html"; $post_nome = $campo_nome; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "css"; $post_nome = $campo_nome; 									if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "css_compiled"; $post_nome = $campo_nome; 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));

		// req-141 / CR-002: carimba a procedência do CSS gravado. Sem o carimbo o recurso nasce sem
		// procedência conhecida, conta como stale para sempre e a auditoria nunca zera.
		$procedenciaCss = gestor_css_procedencia_para_recurso(
			(isset($_REQUEST['html']) ? $_REQUEST['html'] : ''),
			(isset($_REQUEST['css']) ? $_REQUEST['css'] : ''),
			(isset($_REQUEST['layout']) ? $_REQUEST['layout'] : ''),
			'paginas'
		);

		if($procedenciaCss !== '') $campos[] = Array('css_source_hash',banco_escape_field($procedenciaCss));

		$campo_nome = "html_extra_head"; $post_nome = $campo_nome; 						if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		// req-110: metadados de compartilhamento social (OpenGraph). O caminho do arquivo vem do campo
		// oculto `-caminho` do image picker; o id numérico não é usado (árvore física, BATCH-090).
		$campo_nome = "imagem_destaque"; $post_nome = 'imagem_destaque-caminho';		if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "og_titulo"; $post_nome = $campo_nome;							if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "og_descricao"; $post_nome = $campo_nome;							if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		// req-112: meta tags clássicas de SEO. Keywords passam pelo normalizador antes do banco.
		$campo_nome = "meta_descricao"; $post_nome = $campo_nome;						if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "meta_keywords"; $post_nome = $campo_nome;						if(!empty($_REQUEST[$post_nome]))	$campos[] = Array($campo_nome,banco_escape_field(gestor_meta_keywords_normalizar($_REQUEST[$post_nome])));
		$campo_nome = "raiz"; $post_nome = $campo_nome; 								if(!empty($_REQUEST[$post_nome]))		$campos[] = Array($campo_nome,'1',true);
		
		if(gestor_acesso('permissao-pagina')){
			$campo_nome = "sem_permissao"; $post_nome = $campo_nome; 							if(!empty($_REQUEST[$post_nome]))		$campos[] = Array($campo_nome,'1',true);
		}
		// req-275: visibilidade e link direto privado (independente do "sem permissão").
		foreach(paginas_visibilidade_campos_adicionar($_REQUEST) as $__visCampo){ $campos[] = $__visCampo; }
		
		// ===== Campos comuns
		
		$campo_nome = 'language '; $campo_valor = gestor_idioma_registro(); 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$__dpi = formato_data_hora_br_para_datetime(isset($_REQUEST['data_publicacao_inicio']) ? $_REQUEST['data_publicacao_inicio'] : ''); if($__dpi !== null){ $campos[] = Array('data_publicacao_inicio', $__dpi); }
		$__dpf = formato_data_hora_br_para_datetime(isset($_REQUEST['data_publicacao_fim']) ? $_REQUEST['data_publicacao_fim'] : ''); if($__dpf !== null){ $campos[] = Array('data_publicacao_fim', $__dpf); }
		$__dcr = formato_data_hora_br_para_datetime(isset($_REQUEST['data_criacao']) ? $_REQUEST['data_criacao'] : ''); $campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = ($__dcr !== null ? "'".$__dcr."'" : 'NOW()'); 		$campos[] = Array($campo_nome,$campo_valor,true);
		$__dmo = formato_data_hora_br_para_datetime(isset($_REQUEST['data_modificacao']) ? $_REQUEST['data_modificacao'] : ''); $campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = ($__dmo !== null ? "'".$__dmo."'" : 'NOW()'); 	$campos[] = Array($campo_nome,$campo_valor,true);
	
		banco_insert_name
		(
			$campos,
			$modulo['tabela']['nome']
		);
		
		// req-110: o clone é uma página nova e também entra no sitemap.
		$_GESTOR['modulo-registro-id'] = $id;
		admin_paginas_sitemap_sincronizar();

		// Hook: notificar que um registro do módulo foi clonado no banco de dados
		hook_do_action($_GESTOR['modulo-id'], 'clonar.banco', $id, [
			'nome' => banco_escape_field($_REQUEST['pagina-nome'] ?? ''),
			'caminho' => banco_escape_field($_REQUEST['paginaCaminho'] ?? ''),
			'tipo' => banco_escape_field($_REQUEST['tipo'] ?? ''),
			'clonado' => true,
		]);

		gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id));
	}

	// ===== Permissão de páginas
	
	if(!gestor_acesso('permissao-pagina')){
		$cel_nome = 'permissao-pagina'; $cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	}	
	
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
		$caminho = (isset($retorno_bd['caminho']) ? $retorno_bd['caminho'] : '');
		$layout_id = (isset($retorno_bd['layout_id']) ? $retorno_bd['layout_id'] : '');
		$bd_modulo = (isset($retorno_bd['modulo']) ? $retorno_bd['modulo'] : '');
		$tipo = (isset($retorno_bd['tipo']) ? $retorno_bd['tipo'] : '');
		$framework_css = (isset($retorno_bd['framework_css']) ? $retorno_bd['framework_css'] : '');
		$opcao = (isset($retorno_bd['opcao']) ? $retorno_bd['opcao'] : '');
		$html = (isset($retorno_bd['html']) ? htmlentities($retorno_bd['html']) : '');
		$css = (isset($retorno_bd['css']) ? $retorno_bd['css'] : '');
		$css_compiled = (isset($retorno_bd['css_compiled']) ? $retorno_bd['css_compiled'] : '');
		$html_extra_head = (isset($retorno_bd['html_extra_head']) ? $retorno_bd['html_extra_head'] : '');
		$raiz = (isset($retorno_bd['raiz']) ? true : false);
		$sem_permissao = gestor_pagina_sem_permissao($retorno_bd['sem_permissao'] ?? null); // req-268: '0' é restrita.
		// req-110: metadados de compartilhamento social.
		$imagem_destaque = (isset($retorno_bd['imagem_destaque']) ? $retorno_bd['imagem_destaque'] : '');
		$og_titulo = (isset($retorno_bd['og_titulo']) ? $retorno_bd['og_titulo'] : '');
		$og_descricao = (isset($retorno_bd['og_descricao']) ? $retorno_bd['og_descricao'] : '');
		$meta_descricao = (isset($retorno_bd['meta_descricao']) ? $retorno_bd['meta_descricao'] : '');
		$meta_keywords = (isset($retorno_bd['meta_keywords']) ? $retorno_bd['meta_keywords'] : '');

		// ===== Variaveis globais alterar.
		
		$open = $_GESTOR['variavel-global']['open'];
		$close = $_GESTOR['variavel-global']['close'];
		$openText = $_GESTOR['variavel-global']['openText'];
		$closeText = $_GESTOR['variavel-global']['closeText'];
		
		$html = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $html);
		$css = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $css);
		$css_compiled = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $css_compiled);
		$html_extra_head = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $html_extra_head);

		// ===== Detectar classe do editor Quill

		if (strpos($html, 'ql-container ql-snow') !== false) {
			gestor_js_variavel_incluir('publisherQuillClassDetected',true);
		}
		
		// ===== Alterar demais variáveis.
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#caminho#',gestor_texto_html($caminho));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#opcao#',gestor_texto_html($opcao));
		
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#raiz#',($raiz ? 'checked' : ''));
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#sem_permissao#',($sem_permissao ? 'checked' : ''));
		$_GESTOR['pagina'] = paginas_visibilidade_formulario($_GESTOR['pagina'], Array('visivel' => $retorno_bd['visivel'] ?? null), $_GESTOR['modulo-id']); // req-275

		$variaveisTrocarDepois['pagina-css'] = $css;
		$variaveisTrocarDepois['pagina-css-compiled'] = $css_compiled;
		$variaveisTrocarDepois['pagina-html'] = $html;
		$variaveisTrocarDepois['pagina-html-extra-head'] = $html_extra_head;

		// Incluir o Componente Editor HTML na página

		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'#html-editor#',html_editor_componente([
			'editar' => true,
			'modulo' => $modulo,
			'alvos' => 'paginas',
			// req-110: metadados sociais acompanham o clone.
			'seo' => Array(
				'og_titulo' => $og_titulo,
				'og_descricao' => $og_descricao,
				'meta_descricao' => $meta_descricao,
				'meta_keywords' => $meta_keywords,
			),
		]));
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Inclusão Módulo JS
	
	$_GESTOR['pagina'] = paginas_layouts_perfis_formulario($_GESTOR['pagina'], $retorno_bd['layouts_users_profiles'] ?? null, $_GESTOR['modulo-id']);
	gestor_pagina_javascript_incluir();
	
	// ===== Interface clonar finalizar opções
	
	$_GESTOR['interface']['clonar']['finalizar'] = Array(
		'variaveisTrocarDepois' => $variaveisTrocarDepois,
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
					'identificador' => 'pagina-nome',
				),
				Array(
					'regra' => 'texto-obrigatorio-verificar-campo',
					'campo' => 'caminho',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-path-label')),
					'identificador' => 'paginaCaminho',
					'language' => true,
					'regrasExtra' => Array(
						Array(
							'regra' => 'regexNecessary',
							'regex' => '/^.*\/$/gi',
							'regexNecessaryChars' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'path-necessary-chars')),
						)
					),
					'removerRegra' => Array(
						'minLength[3]'
					),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'layout',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-layout-label')),
					'identificador' => 'layout',
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'tipo',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-label')),
					'identificador' => 'tipo',
				)
			),
			'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'layout',
					'nome' => 'layout',
					'procurar' => true,
					'limpar' => true,
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-layout-placeholder')),
					'tabela' => Array(
						'nome' => 'layouts',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'id_selecionado' => $layout_id,
						'where' => 'language="'.gestor_idioma_registro().'"',
					),
				),
				Array(
					'tipo' => 'select',
					'id' => 'module',
					'nome' => 'modulo',
					'procurar' => true,
					'limpar' => true,
					'selectClass' => 'gestorModule',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-placeholder')),
					'tabela' => Array(
						'nome' => 'modulos',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'id_selecionado' => $bd_modulo,
						'where' => "modulo_grupo_id!='bibliotecas' AND language='".gestor_idioma_registro()."'",
					),
				),
				Array(
					'tipo' => 'select',
					'id' => 'type',
					'nome' => 'tipo',
					'selectClass' => 'pagina-tipo',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-placeholder')),
					'valor_selecionado' => $tipo,
					'dados' => $modulo['resources'][$_GESTOR['linguagem-codigo']]['selectDadosTipo'],
				),
				Array(
					'tipo' => 'select',
					'id' => 'framework-css',
					'nome' => 'framework_css',
					'selectClass' => 'frameworkCSS',
					'valor_selecionado' => $framework_css,
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-framework-css-label')),
					'dados' => $modulo['selectDadosFrameworkCSS'],
				),
				// req-110: imagem de destaque (og:image) da aba "SEO & Compartilhamento".
				Array(
					'tipo' => 'imagepick',
					'id' => 'featured-image',
					'nome' => 'imagem_destaque',
					'caminho' => isset($imagem_destaque) ? $imagem_destaque : '',
				),
			)
		)
	);
}

function admin_paginas_listar_cabecalho(){
	global $_GESTOR;

	// ===== Inclusão Módulo JS

	if ($_GESTOR['opcao'] == 'listar') {
		gestor_pagina_javascript_incluir();
	}

	// Requests recebidos

	$tipo = $_REQUEST['tipo'] ?? 'pagina';
	$module_id = $_REQUEST['module_id'] ?? '';

	// Escapar inputs

	$tipo = banco_escape_field($tipo);
	$module_id = banco_escape_field($module_id);

	// ===== Pegar o componente.

	$checked = ' checked="checked"';

	$componente_cabecalho = gestor_componente(Array(
		'id' => interface_componente_variante('lista-pagina-ou-sistema'),
		'modulo' => $_GESTOR['modulo-id'],
	));

	// ===== Trocar variáveis do input de tipo.

	$componente_cabecalho = modelo_var_troca($componente_cabecalho,'#ambos#',gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'lista-ambos-label')));
	$componente_cabecalho = modelo_var_troca($componente_cabecalho,'#pagina#',gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'lista-pagina-label')));
	$componente_cabecalho = modelo_var_troca($componente_cabecalho,'#sistema#',gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'lista-sistema-label')));
	$componente_cabecalho = modelo_var_troca($componente_cabecalho,'#tipo#',gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'lista-tipo-label')));

	$componente_cabecalho = modelo_var_troca($componente_cabecalho,'#checked_ambos#',$tipo == 'ambos' ? $checked : '');
	$componente_cabecalho = modelo_var_troca($componente_cabecalho,'#checked_pagina#',$tipo == 'pagina' ? $checked : '');
	$componente_cabecalho = modelo_var_troca($componente_cabecalho,'#checked_sistema#',$tipo == 'sistema' ? $checked : '');

	// ===== Trocar variáveis do input de módulo.

	if($tipo != 'pagina'){
		$modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'nome',
				'id',
			))
			,
			'modulos',
			"WHERE language='".$_GESTOR['linguagem-codigo']."' AND status!='D'"
		);

		if($modulos){
			$selected = ' selected="selected"';

			foreach($modulos as $modulo){
				$componente_cabecalho = modelo_var_in($componente_cabecalho,'<!-- modulos-opcoes -->','<option value="'.gestor_texto_html($modulo['id']).'"'.($modulo['id'] == $module_id ? $selected : '').'>'.gestor_texto_html($modulo['nome']).'</option>');
			}
		} else {
			$cel_nome = 'modulos-cel'; $componente_cabecalho = modelo_tag_del($componente_cabecalho,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
		}
	} else {
		$module_id = '';
		$cel_nome = 'modulos-cel'; $componente_cabecalho = modelo_tag_del($componente_cabecalho,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
	}

	return [
		'cabecalho' => $componente_cabecalho,
		'tipo' => $tipo,
		'module_id' => $module_id,
	];
}

function admin_paginas_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

	$dados = admin_paginas_listar_cabecalho();

	$tipo_nao_visivel = $dados['tipo'] != 'ambos' ? true : null;

	switch($_GESTOR['opcao']){
		case 'listar':
			$_GESTOR['tailwind-page-bundle'] = true; // req-219: listagem Tailwind com bundle
			$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar'] = Array(
				'banco' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campos' => Array(
						'nome',
						'tipo',
						'modulo',
						'caminho',
						$modulo['tabela']['data_modificacao'],
					),
					'id' => $modulo['tabela']['id'],
					'status' => $modulo['tabela']['status'],
					'listar_idiomas' => true,
					'where' => implode(' AND ', array_filter([($dados['tipo'] != 'ambos' && $dados['tipo'] != '' ? "tipo='{$dados['tipo']}'" : ''), ($dados['module_id'] != '' ? "modulo='{$dados['module_id']}'" : '')])),
				),
				'tabela' => Array(
					'cabecalho' => $dados['cabecalho'],
					'rodape' => true,
					'colunas' => Array(
						Array(
							'id' => 'nome',
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-name')),
							'ordenar' => 'asc',
						),
						Array(
							'id' => 'tipo',
							'nao_visivel' => $tipo_nao_visivel,
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-label')),
							'formatar' => Array(
								'id' => 'outroConjunto',
								'conjunto' => [
									[
										'alvo' => 'sistema',
										'troca' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-system')),
									],
									[
										'alvo' => 'pagina',
										'troca' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-type-page')),
									],
								],
							)
						),
						Array(
							'id' => 'modulo',
							'nome' => gestor_variaveis(Array('modulo' => 'modulos','id' => 'module-name')),
							'formatar' => Array(
								'id' => 'outraTabela',
								'valor_senao_existe' => '<span class="ui info text">N/A</span>',
								'tabela' => Array(
									'nome' => 'modulos',
									'campo_trocar' => 'nome',
									'campo_referencia' => 'id',
									'where' => 'language="'.$_GESTOR['linguagem-codigo'].'"',
								),
							)
						),
						Array(
							'id' => 'caminho',
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-url-path')),
							'link_idioma_registro' => true,
							'ordenar' => 'asc',
							'formatar' => Array(
								'id' => 'encapsular',
								'capsula' => '<a href="'.$_GESTOR['url-raiz'].'#caminho#" class="ui basic label">#caminho#</a>',
								'variavel' => '#caminho#',
							),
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

// ==== Ajax

function admin_paginas_ajax_editor_html_switch(){
	global $_GESTOR;
	
	if($_REQUEST['editor_checked'] == 'sim'){
		$valor = true;
	} else {
		$valor = false;
	}
	
	gestor_variaveis_alterar(Array(
		'modulo' => $_GESTOR['modulo-id'],
		'id' => 'editor-html-switch',
		'tipo' => 'bool',
		'valor' => $valor,
	));
	
	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
	);
}

// ==== Start

/**
 * req-110: sincroniza o `sitemap.xml` com a página corrente.
 *
 * Usada tanto nas gravações do próprio módulo quanto como `callbackFunction` das operações
 * genéricas de status e exclusão — que são executadas pela `interface`, não por este arquivo.
 *
 * A falha nunca interrompe o CRUD: o sitemap é um artefato derivado e pode ser regenerado.
 *
 * @param bool $remover Força a remoção da entrada (exclusão do registro).
 * @param string|null $caminhoAntigo Caminho anterior, quando o slug mudou (req-112).
 * @return void
 */
function admin_paginas_sitemap_sincronizar($remover = false, $caminhoAntigo = null){
	global $_GESTOR;

	$id = $_GESTOR['modulo-registro-id'] ?? '';
	if(!existe($id)) return;

	gestor_incluir_biblioteca('sitemap');

	if(!function_exists('sitemap_sincronizar_por_id')) return;

	try {
		sitemap_sincronizar_por_id($id, $remover, $caminhoAntigo);
	} catch (Throwable $e) {
		if(function_exists('log_disco')) log_disco('Falha ao sincronizar o sitemap: '.$e->getMessage(), 'sitemap');
	}
}

/** Callback de exclusão: a entrada sai do sitemap. */
function admin_paginas_sitemap_remover(){
	admin_paginas_sitemap_sincronizar(true);
}

/** Callback de mudança de status: a elegibilidade é recalculada a partir do registro. */
function admin_paginas_sitemap_atualizar(){
	admin_paginas_sitemap_sincronizar(false);
}

/**
 * REQ-353 C-CSRF-002: `editor-html-switch` grava uma variável do módulo e só vale em POST, onde o
 * Core valida o CSRF. Nenhum JS fonte do Core chama essa ação hoje. Função PURA.
 *
 * @param string $opcao Valor de `ajax-opcao`.
 * @param string $metodo Método HTTP.
 * @return bool true quando a requisição deve ser recusada com 405.
 */
function admin_paginas_ajax_metodo_recusado($opcao, $metodo){
	return (string)$opcao === 'editor-html-switch' && strtoupper((string)$metodo) !== 'POST';
}

function admin_paginas_start(){
	global $_GESTOR;

	gestor_incluir_bibliotecas();

	if($_GESTOR['ajax']){
		interface_ajax_iniciar();

		if(admin_paginas_ajax_metodo_recusado($_GESTOR['ajax-opcao'], $_SERVER['REQUEST_METHOD'] ?? 'GET')){
			http_response_code(405);
			header('Allow: POST');
			$_GESTOR['ajax-json'] = Array('status' => 'Erro', 'code' => 'METHOD_NOT_ALLOWED');
			interface_ajax_finalizar();
			return;
		}

		switch($_GESTOR['ajax-opcao']){
			case 'editor-html-switch': admin_paginas_ajax_editor_html_switch(); break;
		}

		interface_ajax_finalizar();
	} else {
		admin_paginas_interfaces_padroes();

		// req-110: status e exclusão são executados pela `interface`; o sitemap é sincronizado
		// pelo callback disparado logo após a gravação e antes do redirecionamento.
		$_GESTOR['interface']['status']['finalizar']['callbackFunction'] = 'admin_paginas_sitemap_atualizar';
		$_GESTOR['interface']['excluir']['finalizar']['callbackFunction'] = 'admin_paginas_sitemap_remover';

		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			case 'adicionar': admin_paginas_adicionar(); break;
			case 'editar': admin_paginas_editar(); break;
			case 'clonar': admin_paginas_clonar(); break;
		}
		
		interface_finalizar();
	}
}

admin_paginas_start();

?>

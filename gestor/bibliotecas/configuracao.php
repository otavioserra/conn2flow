<?php
/**
 * Biblioteca de Configuração
 *
 * Gerencia as configurações do sistema, incluindo variáveis de módulos,
 * configurações de hosts e administração de parâmetros do sistema.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 * @version 1.4.0
 */

global $_GESTOR;

$_GESTOR['biblioteca-configuracao']							=	Array(
	'versao' => gestor_asset_version('configuracao', '1.4.0'),
	'camposTipos' => Array(
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-string-label')),				'valor' => 'string',			),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-text-label')),					'valor' => 'text',				),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-bool-label')),					'valor' => 'bool',				),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-number-label')),				'valor' => 'number',			),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-quantidade-label')),			'valor' => 'quantidade',		),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-dinheiro-label')),				'valor' => 'dinheiro',			),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-css-label')),					'valor' => 'css',				),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-js-label')),					'valor' => 'js',				),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-html-label')),					'valor' => 'html',				),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-editor-texto-label')),		'valor' => 'editor-texto',	),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-datas-multiplas-label')),		'valor' => 'datas-multiplas',	),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-data-label')),					'valor' => 'data',				),
		Array(	'texto' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variable-type-data-hora-label')),				'valor' => 'data-hora',			),
	),
);

// ===== Funções auxiliares

if(!function_exists('configuracao_campo_tipo')){
	/**
	 * Normaliza o tipo de um campo de configuração (req-144 / BATCH-147).
	 *
	 * O tipo `tinymce` foi renomeado para `editor-texto` quando o editor licenciado saiu do sistema:
	 * o nome de um tipo de campo não deveria carregar a marca de um fornecedor, e o campo hoje é
	 * servido pelo Quill via `bibliotecas/editor-texto.php`.
	 *
	 * A migração renomeia os dados gravados, mas o alias precisa existir mesmo assim: entre o deploy
	 * do código e a aplicação da migração há uma janela em que o banco ainda diz `tinymce`. Sem o
	 * alias, `$campo[$variavel['tipo']]` erra a chave e o campo some da tela — uma variável de
	 * conteúdo sumindo em silêncio, que é pior do que um erro visível.
	 *
	 * @param string $tipo Tipo gravado no banco.
	 * @return string Tipo canônico.
	 */
	function configuracao_campo_tipo($tipo){
		return ((string)$tipo === 'tinymce') ? 'editor-texto' : (string)$tipo;
	}
}

if(!function_exists('configuracao_lista_ids')){
	/**
	 * BL-022: lê uma lista de id_variaveis separados por vírgula ('' = lista vazia).
	 *
	 * @param mixed $valor
	 * @return array|false Ids (int) sem repetição, ou false quando o valor não é uma lista de ids.
	 */
	function configuracao_lista_ids($valor){
		if(!is_string($valor)) return false;
		if($valor === '') return Array();
		if(preg_match('/^\d+(,\d+)*$/D', $valor) !== 1) return false;

		return array_values(array_unique(array_map('intval', explode(',', $valor))));
	}
}

if(!function_exists('configuracao_post_integro')){
	/**
	 * BL-022: o POST do widget de variáveis chegou inteiro?
	 *
	 * O PHP corta o POST pelo fim (`max_input_vars`) ou o descarta (`post_max_size`), então há
	 * controle nas duas pontas do widget:
	 *  - no início, `variaveis-ids` (variáveis mostradas na tela) e `variaveis-excluidas` (as que o
	 *    usuário excluiu nela). Toda variável mostrada precisa ter chegado (`ref-N`) ou estar entre as
	 *    excluídas;
	 *  - no fim, `variaveis-total` e `variaveis-sentinela`, que cobrem também os campos da última linha
	 *    e as variáveis novas, ainda sem id.
	 * Qualquer falta recusa a gravação inteira (DEC-136: nada é removido por falta de dado).
	 *
	 * @param array $requisicao Normalmente $_POST/$_REQUEST.
	 * @param bool $exigirIds Exigir a lista do início. Só a gravação por host, que nunca exclui, dispensa.
	 * @return array{ok:bool,motivo:string}
	 */
	function configuracao_post_integro($requisicao, $exigirIds = true){
		$requisicao = is_array($requisicao) ? $requisicao : Array();

		if(!isset($requisicao['variaveis-sentinela']) || $requisicao['variaveis-sentinela'] !== '1'){
			return Array('ok' => false, 'motivo' => 'sentinela-ausente');
		}

		if(!isset($requisicao['variaveis-total']) || !is_string($requisicao['variaveis-total']) || !ctype_digit($requisicao['variaveis-total'])){
			return Array('ok' => false, 'motivo' => 'total-ausente');
		}

		$total = (int)$requisicao['variaveis-total'];
		$presentes = Array();
		foreach($requisicao as $chave => $valor){
			if(!preg_match('/^ref-(\d+)$/', (string)$chave, $m)) continue;

			// Uma linha com índice além do total declarado indica formulário montado errado.
			if((int)$m[1] >= $total){
				return Array('ok' => false, 'motivo' => 'contagem-divergente');
			}
			if(is_string($valor)) $presentes[(int)$valor] = true;
		}

		if($exigirIds){
			$mostradas = configuracao_lista_ids($requisicao['variaveis-ids'] ?? null);
			$excluidas = configuracao_lista_ids($requisicao['variaveis-excluidas'] ?? null);

			if($mostradas === false || $excluidas === false){
				return Array('ok' => false, 'motivo' => 'controle-ausente');
			}

			$excluidas = array_flip($excluidas);
			foreach($mostradas as $id){
				// Nem chegou, nem foi excluída: faltou. Chegou e foi excluída: o formulário se contradiz.
				if(isset($presentes[$id]) === isset($excluidas[$id])){
					return Array('ok' => false, 'motivo' => 'contagem-divergente');
				}
			}
		}

		return Array('ok' => true, 'motivo' => '');
	}
}

if(!function_exists('configuracao_recusa_mensagem')){
	/**
	 * BL-022: mensagem da recusa conforme a causa. O PHP corta o POST pelo fim, então faltar o sentinela
	 * ou o total é corte (aumentar `max_input_vars`). Com os dois presentes não houve corte: a página foi
	 * aberta antes de uma atualização ou usa um script antigo em cache (recarregar).
	 *
	 * @param string $motivo Motivo devolvido por configuracao_post_integro().
	 * @return string
	 */
	function configuracao_recusa_mensagem($motivo){
		$cortado = in_array($motivo, Array('sentinela-ausente', 'total-ausente'), true);

		return gestor_variaveis(Array('modulo' => 'configuracao','id' => $cortado ? 'save-refused-incomplete-post' : 'save-refused-outdated-form'));
	}
}

if(!function_exists('configuracao_variaveis_removidas')){
	/**
	 * BL-022: quais variáveis existentes o usuário excluiu no widget. A exclusão é declarada em
	 * `variaveis-excluidas`, nunca deduzida da ausência: uma variável criada depois de a tela abrir
	 * (atualização do sistema, outro usuário) não vem no POST e continua no banco. Só vale com POST
	 * íntegro (configuracao_post_integro); a função não decide isso.
	 *
	 * @param array $idsAntes Valores de id_variaveis existentes no banco.
	 * @param array $requisicao POST.
	 * @return array Ids (int) a excluir.
	 */
	function configuracao_variaveis_removidas($idsAntes, $requisicao){
		$mostradas = configuracao_lista_ids($requisicao['variaveis-ids'] ?? null) ?: Array();
		$excluidas = configuracao_lista_ids($requisicao['variaveis-excluidas'] ?? null) ?: Array();

		return array_values(array_intersect(array_map('intval', $idsAntes), $mostradas, $excluidas));
	}
}

if(!function_exists('configuracao_identificador_valido')){
	/**
	 * BL-022: `modulo` e `linguagemCodigo` entram no SQL; só aceita identificadores simples.
	 *
	 * @param mixed $valor
	 * @return bool
	 */
	function configuracao_identificador_valido($valor){
		return is_string($valor) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/', $valor) === 1;
	}
}

// ===== Funções principais

/**
 * Salva as configurações de administração de um módulo.
 *
 * Função principal que processa e salva as configurações de variáveis de um módulo,
 * comparando o estado anterior com o novo, registrando alterações no histórico e
 * gerenciando inserções, atualizações e exclusões de variáveis.
 *
 * @global array $_GESTOR Sistema global de configurações.
 * 
 * @param array|false $params Parâmetros da função.
 * @param string $params['modulo'] Módulo alvo para filtrar as variáveis (obrigatório).
 * @param string $params['linguagemCodigo'] Linguagem das variáveis (obrigatório).
 * @param array $params['tabela'] Definições da tabela onde será atualizado o histórico (obrigatório).
 * @param array $params['requisicao'] Dados do POST (opcional; padrão $_REQUEST).
 * @param bool $params['alertar'] Mostrar o alerta de recusa na próxima tela (opcional; padrão true).
 * 
 * @return array{ok:bool,motivo:string} BL-022: ok=false quando a gravação foi recusada sem alterar nada. Motivo `gravacao`: uma escrita falhou
 *         e as anteriores ficaram; chamar dentro de transação e desfazer.
 */
function configuracao_administracao_salvar($params = false){
	global $_GESTOR;
	
	// Extrair parâmetros do array para variáveis locais
	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Validar parâmetros obrigatórios
	
	if(isset($modulo) && isset($linguagemCodigo) && isset($tabela)){
		$_REQUISICAO = (isset($requisicao) && is_array($requisicao)) ? $requisicao : $_REQUEST;
		
		// ===== BL-022: recusar POST truncado antes de qualquer escrita.
		
		$integridade = configuracao_post_integro($_REQUISICAO);
		if(!configuracao_identificador_valido($modulo) || !configuracao_identificador_valido($linguagemCodigo)){
			$integridade = Array('ok' => false, 'motivo' => 'identificador-invalido');
		}
		
		if(!$integridade['ok']){
			$mensagem = configuracao_recusa_mensagem($integridade['motivo']);
			
			if(function_exists('log_disco')) log_disco('configuracao: gravacao recusada ('.$integridade['motivo'].') modulo='.$modulo, 'configuracao');
			
			if((!isset($alertar) || $alertar) && function_exists('interface_alerta')){
				interface_alerta(Array(
					'redirect' => true,
					'msg' => $mensagem,
				));
			}
			
			return Array('ok' => false, 'motivo' => $integridade['motivo']);
		}
		
		$modulo = banco_escape_field($modulo);
		$linguagemCodigo = banco_escape_field($linguagemCodigo);
		
		// ===== Buscar estado anterior do banco de dados
		// Armazena snapshot das variáveis existentes para detectar mudanças
		
		$banco_antes = Array();
		
		// Buscar todas as variáveis do módulo e linguagem especificados
		$variaveis = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id_variaveis',
				'id',
				'valor',
				'tipo',
				'grupo',
				'descricao',
			))
			,
			"variaveis",
			"WHERE language='".$linguagemCodigo."'"
			." AND modulo='".$modulo."'"
			." ORDER BY id ASC"
		);
		
		// Armazenar valores anteriores indexados por ID para comparação
		if($variaveis){
			foreach($variaveis as $variavel){
				$banco_antes[$variavel['id_variaveis']] = Array(
					'id' => $variavel['id'],
					'valor' => $variavel['valor'],
					'grupo' => $variavel['grupo'],
					'tipo' => $variavel['tipo'],
					'descricao' => $variavel['descricao'],
				);
			}
		}
		
		// ===== Processar todas as variáveis enviadas via formulário
		// Itera sobre os inputs do usuário para atualizar ou inserir variáveis
		
		$falhou = false;
		$variaveisTotal = (int)$_REQUISICAO['variaveis-total'];
		
		for($i=0;$i<$variaveisTotal;$i++){
			// Coletar dados do formulário para esta variável
			$id = (isset($_REQUISICAO['id-'.$i]) ? $_REQUISICAO['id-'.$i] : '');
			$grupo = (isset($_REQUISICAO['grupo-'.$i]) ? $_REQUISICAO['grupo-'.$i] : '');
			$descricao = (isset($_REQUISICAO['descricao-'.$i]) ? $_REQUISICAO['descricao-'.$i] : '');
			$tipo = (isset($_REQUISICAO['tipo-'.$i]) ? $_REQUISICAO['tipo-'.$i] : '');
			$valor = (isset($_REQUISICAO['valor-'.$i]) ? $_REQUISICAO['valor-'.$i] : '');
			$ref = (isset($_REQUISICAO['ref-'.$i]) ? (string)$_REQUISICAO['ref-'.$i] : '');
			
			// Verificar se a variável já existe no banco
			if(isset($banco_antes[$ref])){
				$banco_antes[$ref]['verificado'] = true;
				
				// Se tem ID definido, atualizar todos os campos caso tenham mudado
				if(existe($id)){
					if(
						$banco_antes[$ref]['id'] != $id || 
						$banco_antes[$ref]['grupo'] != $grupo || 
						$banco_antes[$ref]['descricao'] != $descricao || 
						$banco_antes[$ref]['tipo'] != $tipo || 
						$banco_antes[$ref]['valor'] != $valor
					){
						banco_update_campo('id',$id);
						banco_update_campo('grupo',$grupo);
						banco_update_campo('descricao',$descricao);
						banco_update_campo('tipo',$tipo);
						banco_update_campo('valor',$valor);
						banco_update_campo('user_modified','1',true);
						
						$falhou = banco_update_executar('variaveis',"WHERE id_variaveis='".(int)$ref."'") === false || $falhou;
						
						$alterouVariavel = true;
					}
				// Se não tem ID definido, atualizar apenas o valor
				} else {
					if(
						$banco_antes[$ref]['valor'] != $valor
					){
						banco_update_campo('valor',$valor);
						banco_update_campo('user_modified','1',true);
						
						$falhou = banco_update_executar('variaveis',"WHERE id_variaveis='".(int)$ref."'") === false || $falhou;
						
						$alterouVariavel = true;
					}
				}
			// Se é uma nova variável (não existia no banco antes)
			} else if(existe($id)){
				banco_insert_name_campo('language',$linguagemCodigo);
				banco_insert_name_campo('modulo',$modulo);
				banco_insert_name_campo('id',$id);
				banco_insert_name_campo('tipo',$tipo);
				banco_insert_name_campo('user_modified','1',true);
				
				if(existe($grupo))banco_insert_name_campo('grupo',$grupo);
				if(existe($descricao))banco_insert_name_campo('descricao',$descricao);
				if(existe($valor))banco_insert_name_campo('valor',$valor);
				
				$falhou = banco_insert_name
				(
					banco_insert_name_campos(),
					"variaveis"
				) === false || $falhou;
				
				$alterouVariavel = true;
			}
		}
		
		// ===== Deletar as variáveis que o usuário excluiu na tela (BL-022: declaradas, nunca deduzidas da ausência)
		foreach(configuracao_variaveis_removidas(array_keys($banco_antes), $_REQUISICAO) as $ref){
			if(!isset($banco_antes[$ref]['verificado'])){
				$falhou = banco_delete
				(
					"variaveis",
					"WHERE id_variaveis='".(int)$ref."'"
				) === false || $falhou;
				
				$alterouVariavel = true;
			}
		}
		
		// REQ-413: quem chama desfaz o que já foi gravado.
		if($falhou) return Array('ok' => false, 'motivo' => 'gravacao');
		
		// ===== Registrar alterações e atualizar metadados
		// Se houve qualquer mudança nas variáveis, atualizar histórico e versão
		
		if(isset($alterouVariavel)){
			$alteracoes[] = Array('campo' => 'module-variables');
			
			// ===== Incrementar versão do módulo e atualizar data de modificação
			
			$editar = Array(
				'tabela' => $tabela['nome'],
				'extra' => "WHERE ".$tabela['id']."='".$modulo."' AND ".$tabela['status']."!='D'",
			);
			
			// Incrementar versão e atualizar timestamp
			$campo_nome = $tabela['versao']; $editar['dados'][] = $campo_nome." = ".$campo_nome." + 1";
			$campo_nome = $tabela['data_modificacao']; $editar['dados'][] = $campo_nome."=NOW()";
			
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
			
			// ===== Incluir no histórico as alterações.
			
			interface_historico_incluir(Array(
				'alteracoes' => $alteracoes,
				'modulo_id' => $modulo,
			));
		}
		
		return Array('ok' => true, 'motivo' => '');
	}
	
	return Array('ok' => false, 'motivo' => 'parametros');
}

/**
 * Exibe o widget de administração de configurações de um módulo.
 *
 * Gera a interface HTML completa para administração de variáveis de configuração,
 * incluindo formulários editáveis com diferentes tipos de campos (string, texto,
 * bool, número, dinheiro, CSS, JS, HTML, TinyMCE, datas, etc).
 *
 * @global array $_GESTOR Sistema global de configurações.
 * 
 * @param array|false $params Parâmetros da função.
 * @param string $params['marcador'] Marcador textual onde será incluído o widget (obrigatório).
 * @param string $params['modulo'] Módulo alvo para filtrar as variáveis (obrigatório).
 * @param string $params['linguagemCodigo'] Linguagem das variáveis (obrigatório).
 * 
 * @return void
 */
function configuracao_administracao($params = false){
	global $_GESTOR;
	
	// Extrair parâmetros do array para variáveis locais
	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Validar parâmetros obrigatórios
	
	if(isset($marcador) && isset($modulo) && isset($linguagemCodigo)){
		// BL-022: escape aqui dentro. Num identificador válido, já escapado ou não, o valor não muda.
		
		$moduloInformado = (string)$modulo;
		$modulo = banco_escape_field($modulo);
		$linguagemCodigo = banco_escape_field($linguagemCodigo);
		
		// ===== Incluir bibliotecas necessárias
		
		gestor_incluir_biblioteca('html');
		gestor_incluir_biblioteca('interface');
		
		// ===== Obter dados da biblioteca de configuração
		
		$biblioteca = $_GESTOR['biblioteca-configuracao'];
		
		// ===== Carregar template do widget de configuração
		
		$widgetComponenteId = interface_componente_variante('configuracao-widget');
		$classeOculta = $widgetComponenteId === 'configuracao-widget-tailwind' ? 'hidden' : 'escondido';
		$widget = gestor_componente(Array(
			'id' => $widgetComponenteId,
		));
		$widget = modelo_var_troca(
			$widget,
			'#configuracao-delete-message#',
			htmlspecialchars(gestor_variaveis(Array('modulo' => 'interface', 'id' => 'delete-confirm-menssage')), ENT_QUOTES, 'UTF-8')
		);
		
		// ===== Carregar template dos campos de formulário
		
		$campos = gestor_componente(Array(
			'id' => interface_componente_variante('configuracao-campos'),
		));
		
		// ===== Buscar variáveis do módulo no banco de dados
		
		$variaveis = banco_select(Array(
			'tabela' => 'variaveis',
			'campos' => Array(
				'id_variaveis',
				'id',
				'valor',
				'tipo',
				'grupo',
				'descricao',
			),
			'extra' => 
				"WHERE language='".$linguagemCodigo."'"
				." AND modulo='".$modulo."'"
				." ORDER BY id ASC"
		));
		
		// ===== Preparar templates para cada tipo de campo
		// Extrai os templates específicos para string, text, bool, number, etc.
		
		if($biblioteca['camposTipos'])
		foreach($biblioteca['camposTipos'] as $campoTipo){
			$cel_nome = $campoTipo['valor']; $campo[$cel_nome] = modelo_tag_val($campos,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
		}
		
		// ===== Extrair template do item individual
		
		$cel_nome = 'item'; $cel[$cel_nome] = modelo_tag_val($widget,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $widget = modelo_tag_in($widget,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		
		$idsMostrados = Array();
		
		// ===== Montar HTML de todas as variáveis
		// Itera pelas variáveis do banco e gera o HTML de cada campo
		
		if($variaveis){
			$count = 0;
			
			foreach($variaveis as $variavel){
				$idsMostrados[] = (int)$variavel['id_variaveis'];
				$cel_aux = $cel[$cel_nome];
				
				// Substituir variáveis do template com dados do banco
				$cel_aux = modelo_var_troca($cel_aux,"#variavelID#",$variavel['id_variaveis']);
				$cel_aux = modelo_var_troca($cel_aux,"#variavelNum#",(string)$count);
				$variavelTipo = configuracao_campo_tipo($variavel['tipo']);

				// ===== Esconder a descrição quando não existe
				
				if(!$variavel['descricao']){
					html_iniciar(Array('valor' => $cel_aux));
					
					html_adicionar_classe(Array(
						'consulta' => 'variavelDescricaoCont',
						'classe' => $classeOculta,
					));
					
					$cel_aux = html_finalizar();
				}
				
				// ===== Esconder o grupo quando não existe
				
				if(!$variavel['grupo']){
					html_iniciar(Array('valor' => $cel_aux));
					
					html_adicionar_classe(Array(
						'consulta' => 'variavelGrupoCont',
						'classe' => $classeOculta,
					));
					
					$cel_aux = html_finalizar();
				}
				
				// ===== Incluir o campo específico conforme tipo da variável
				
				$campo_aux = isset($campo[$variavelTipo]) ? $campo[$variavelTipo] : '';
				
				// ===== Popular dados específicos conforme tipo do campo
				// Tratamento especial para bool, string e outros tipos
				
				switch($variavelTipo){
					case 'bool':
						// Checkbox: remove checked se valor for falso
						if(!$variavel['valor']){
							$campo_aux = modelo_var_troca($campo_aux," checked",'');
						}
					break;
					case 'string':
						// String: escapar HTML para evitar XSS
						$campo_aux = modelo_var_troca($campo_aux,"#value-valor#",gestor_texto_html(($variavel['valor'] ? $variavel['valor'] : '')));
					break;
					default:
						// Outros tipos: inserir valor diretamente
						$campo_aux = modelo_var_troca($campo_aux,"#value-valor#",gestor_texto_html($variavel['valor'] ? $variavel['valor'] : ''));
				}
				
				// ===== Incluir o campo renderizado na célula
				
				$cel_aux = modelo_var_troca($cel_aux,"#variavelValor#",$campo_aux);
				
				// ===== Popular referências dos inputs para identificação no formulário
				
				$cel_aux = modelo_var_troca($cel_aux,"#value-num#",$count);
				$cel_aux = modelo_var_troca($cel_aux,"#ref-num#",$count);
				$cel_aux = modelo_var_troca($cel_aux,"#ref-valor#",$variavel['id_variaveis']);
				
				// ===== Textos da variável: depois da última passagem no DOM, porque html_finalizar() desfaz o escape, e do fim
				// para o começo do modelo, porque a troca vale para a primeira ocorrência
				
				$cel_aux = modelo_var_troca($cel_aux,"#variavelGrupo#",gestor_texto_html($variavel['grupo'] ? $variavel['grupo'] : ''));
				$cel_aux = modelo_var_troca($cel_aux,"#variavelDescricao#",gestor_texto_html($variavel['descricao'] ? $variavel['descricao'] : ''));
				$cel_aux = modelo_var_troca($cel_aux,"#variavelNome#",gestor_texto_html($variavel['id']));
				$cel_aux = modelo_var_troca($cel_aux,"#variavelTipo#",gestor_texto_html($variavelTipo));
				
				// ===== Incrementar contador
				
				$count++;
				
				// ===== Incluir item renderizado no widget
				
				$widget = modelo_var_in($widget,'<!-- '.$cel_nome.' -->',$cel_aux);
			}
			
			$widget = modelo_var_troca($widget,'<!-- '.$cel_nome.' -->','');
			
			// ===== Incluir quantidade total de variáveis
			
			$widget = modelo_var_troca($widget,"#variaveis-total#",$count);
		} else {
			// ===== Se não houver variáveis, quantidade zerada
			
			$widget = modelo_var_troca($widget,"#variaveis-total#",'0');
			
			// ===== Esconder botão Adicionar quando não há variáveis (estética)
			
			html_iniciar(Array('valor' => $widget));
			
			html_adicionar_classe(Array(
				'consulta' => 'componenteAdicionarBaixo',
				'classe' => $classeOculta,
			));
			
			$widget = html_finalizar();
		}
		
		// ===== Incluir templates dos campos no widget
		
		$widget = modelo_var_troca($widget,"#campos-modelos#",$campos);
		
		// ===== BL-022: controle nas duas pontas do widget (ver configuracao_post_integro). No início,
		// as variáveis mostradas e as excluídas na tela (preenchidas pelo configuracao.js); no fim, o
		// sentinela, o primeiro a sumir se o PHP cortar o POST (max_input_vars). O autocomplete evita
		// que o navegador devolva a lista antiga ao recarregar a página.
		//
		// O formulário da interface põe `_gestor-atualizar` e `_gestor-registro-id` depois do widget, e o
		// global.js anexa o `_csrf_token` no fim (ou reaproveita o que existir). Cortados, o usuário via um
		// 403 de sessão expirada, ou nada, em vez da recusa. Por isso os três vão também aqui no início.
		
		$widget = (function_exists('gestor_csrf_token') ? '<input type="hidden" name="_csrf_token" value="'.gestor_texto_html((string)gestor_csrf_token()).'" autocomplete="off" />' : '')
			.'<input type="hidden" name="_gestor-atualizar" value="1" />'
			.'<input type="hidden" name="_gestor-registro-id" value="'.gestor_texto_html($moduloInformado).'" autocomplete="off" />'
			.'<input type="hidden" id="variaveis-ids" name="variaveis-ids" value="'.implode(',', $idsMostrados).'" autocomplete="off" />'
			.'<input type="hidden" id="variaveis-excluidas" name="variaveis-excluidas" value="" autocomplete="off" />'
			.$widget
			.'<input type="hidden" name="variaveis-sentinela" value="1" />';
		
		// ===== Inserir widget renderizado na página
		
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],$marcador,$widget);
		
		// ===== Incluir seletor de tipos para funcionalidade Adicionar/Editar
		
		$formulario['campos'] = Array(
			Array(
				'tipo' => 'select',
				'id' => 'tipo',
				'nome' => 'tipo',
				'selectClass' => 'tipo',
				'procurar' => true,
				'valor_selecionado' => 'string',
				'placeholder' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variavel-tipo-placeholder')),
				'dados' => $biblioteca['camposTipos'],
			)
		);
		
		interface_formulario_campos($formulario);
		
		$formulario['campos'] = Array(
			Array(
				'tipo' => 'select',
				'id' => 'tipo',
				'nome' => 'tipo',
				'selectClass' => 'tipo',
				'procurar' => true,
				'valor_selecionado' => 'string',
				'placeholder' => gestor_variaveis(Array('modulo' => 'configuracao','id' => 'variavel-tipo-placeholder')),
				'dados' => $biblioteca['camposTipos'],
			)
		);
		
		interface_formulario_campos($formulario);
		
		// ===== Incluir variáveis globais do módulo configuracao.
		
		$_GESTOR['paginas-variaveis']['configuracao'] = true;
		
		// ===== Inclusão do jQuery-Mask-Plugin
		
		$_GESTOR['javascript'][] = '<script src="'.recursos_url('jQuery-Mask-Plugin-v1.14.16/jquery.mask.min.js').'"></script>';
		
		// ===== Editor de texto (req-142)
		//
		// Era o TinyMCE, licenciado, carregado do `cdn.tiny.cloud` com a chave de API versionada no
		// repositório. Agora a inclusão passa pela biblioteca `editor-texto`, que também é quem sabe
		// a versão do Quill e o CSS de conteúdo — o mesmo que a página publicada recebe.
		
		if(!function_exists('editor_texto_incluir') && !empty($_GESTOR['bibliotecas-path'])){
			require_once($_GESTOR['bibliotecas-path'].'editor-texto.php');
		}
		
		if(function_exists('editor_texto_incluir')) editor_texto_incluir();
		
		// ===== Inclusão do CodeMirror
		
	if(!function_exists('assets_externos_incluir') && !empty($_GESTOR['bibliotecas-path'])){
		require_once($_GESTOR['bibliotecas-path'].'assets-externos.php');
	}
	assets_externos_incluir('codemirror');
		
		// ===== Inclusão configuracao javascript
		
		$_GESTOR['javascript'][] = recursos_tag_js('configuracao/configuracao.js', $_GESTOR['biblioteca-configuracao']['versao']);
		
		// ===== Configuração Javascript Vars
		
		if(!isset($_GESTOR['javascript-vars']['configuracao'])){
			$_GESTOR['javascript-vars']['configuracao'] = Array();
		}
		
		// ===== Incluir modal de confirmação.
		
		interface_componentes_incluir(Array(
			'componente' => Array(
				'modal-delecao',
			)
		));
	}
}

/**
 * Salva as configurações de hosts para variáveis de um módulo.
 *
 * Função especializada que gerencia configurações específicas por host,
 * permitindo que cada host tenha suas próprias configurações personalizadas
 * para variáveis de módulos. Suporta filtragem por grupos e associação com plugins.
 *
 * @global array $_GESTOR Sistema global de configurações.
 * 
 * @param array|false $params Parâmetros da função.
 * @param string $params['modulo'] Módulo alvo para filtrar as variáveis (obrigatório).
 * @param string $params['linguagemCodigo'] Linguagem das variáveis (obrigatório).
 * @param array $params['tabela'] Definições da tabela onde será atualizado o histórico (obrigatório).
 * @param array $params['grupos'] Grupos alvos para filtrar as variáveis (opcional).
 * @param string $params['plugin'] Identificador do plugin relacionado (opcional).
 * 
 * @return array Array de retorno com informações do processamento.
 */
function configuracao_hosts_salvar($params = false){
	global $_GESTOR;
	
	// Extrair parâmetros do array para variáveis locais
	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Inicializar array de retorno
	
	$retorno = Array();
	
	if(isset($modulo) && isset($linguagemCodigo) && isset($tabela)){
		// ===== BL-022: recusar POST truncado e identificadores fora do padrão antes de qualquer SQL.
		
		$integridade = configuracao_post_integro($_REQUEST, false);
		if(!configuracao_identificador_valido($modulo) || !configuracao_identificador_valido($linguagemCodigo)){
			$integridade = Array('ok' => false, 'motivo' => 'identificador-invalido');
		}
		
		if(!$integridade['ok']){
			if(function_exists('log_disco')) log_disco('configuracao: gravacao de host recusada ('.$integridade['motivo'].') modulo='.$modulo, 'configuracao');
			
			if((!isset($alertar) || $alertar) && function_exists('interface_alerta')){
				interface_alerta(Array(
					'redirect' => true,
					'msg' => configuracao_recusa_mensagem($integridade['motivo']),
				));
			}
			
			$retorno['recusado'] = $integridade['motivo'];
			return $retorno;
		}
		
		$modulo = banco_escape_field($modulo);
		$linguagemCodigo = banco_escape_field($linguagemCodigo);
		
		// ===== Montar SQL de filtragem por grupos (se fornecido)
		
		$gruposSQL = '';
		
		if(isset($grupos)){
			$gruposSQL = ' AND (';
			
			foreach($grupos as $grupo){
				$gruposSQL .= (!isset($primeiro) ? '':' OR ') . "grupo='".banco_escape_field((string)$grupo)."'";
				$primeiro = true;
			}
			
			$gruposSQL .= ')';
		}
		
		// ===== Banco antes de atualizar.
		
		$banco_antes = Array();
		$banco_antes_hosts = Array();
		
		$variaveis = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id_variaveis',
				'id',
				'tipo',
				'grupo',
				'valor',
			))
			,
			"variaveis",
			"WHERE language='".$linguagemCodigo."'"
			." AND modulo='".$modulo."'"
			. $gruposSQL
			." ORDER BY id ASC"
		);
		
		if($variaveis){
			foreach($variaveis as $variavel){
				$banco_antes[$variavel['id_variaveis']] = Array(
					'id' => $variavel['id'],
					'tipo' => $variavel['tipo'],
					'grupo' => $variavel['grupo'],
					'valor' => $variavel['valor'],
				);
			}
		}
		
		$hosts_variaveis = banco_select(Array(
			'tabela' => 'hosts_variaveis',
			'campos' => Array(
				'id_hosts_variaveis',
				'id',
				'valor',
			),
			'extra' => 
				"WHERE language='".$linguagemCodigo."'"
				." AND modulo='".$modulo."'"
				. $gruposSQL
				." AND id_hosts='".$_GESTOR['host-id']."'"
				." ORDER BY id ASC"
		));
		
		if($hosts_variaveis){
			foreach($hosts_variaveis as $hosts_variavel){
				$banco_antes_hosts[$hosts_variavel['id_hosts_variaveis']] = Array(
					'id' => $hosts_variavel['id'],
					'valor' => $hosts_variavel['valor'],
				);
			}
		}
		
		// ===== Alteração TXT definição.
		
		$alteracao_txt = '';
		
		// ===== Varrer todos os inputs enviados
		
		$variaveisTotal = (int)banco_escape_field($_REQUEST['variaveis-total']);
		
		for($i=0;$i<$variaveisTotal;$i++){
			// BL-022: linha que não chegou inteira (POST truncado) é ignorada, nunca gravada vazia.
			if(!isset($_REQUEST['valor-'.$i]) || !isset($_REQUEST['ref-'.$i])) continue;
			$valor = $_REQUEST['valor-'.$i];
			$ref = $_REQUEST['ref-'.$i];
			$refHost = (isset($_REQUEST['ref-host-'.$i]) ? $_REQUEST['ref-host-'.$i] : '');
			
			if(isset($banco_antes[$ref])){
				// ===== Pegar referência da variável padrão.
				
				$id = $banco_antes[$ref]['id'];
				$tipo = $banco_antes[$ref]['tipo'];
				$grupo = $banco_antes[$ref]['grupo'];
				
				// ===== Verificar se a variável host existe. Se sim, ver se o valor foi alterado. Senão, criar nova variável host.
				
				if(isset($banco_antes_hosts[$refHost])){
					if(
						$banco_antes_hosts[$refHost]['valor'] != $valor
					){
						banco_update_campo('valor',$valor);
						
						banco_update_executar(
							'hosts_variaveis',
							"WHERE language='".$linguagemCodigo."'"
							." AND modulo='".$modulo."'"
							." AND id_hosts_variaveis='".$refHost."'"
							." AND id_hosts='".$_GESTOR['host-id']."'"
						);
						
						$alterouVariavel = true;
						
						$alteracao_txt .= (existe($alteracao_txt) ? ', ':'') . $id;
					}
				} else {
					if(
						$banco_antes[$ref]['valor'] != $valor
					){
						banco_insert_name_campo('id_hosts',$_GESTOR['host-id']);
						banco_insert_name_campo('language',$linguagemCodigo);
						banco_insert_name_campo('modulo',$modulo);
						banco_insert_name_campo('id',$id);
						banco_insert_name_campo('tipo',$tipo);
						
						if(existe($grupo))banco_insert_name_campo('grupo',$grupo);
						if(existe($valor))banco_insert_name_campo('valor',$valor);
						
						banco_insert_name
						(
							banco_insert_name_campos(),
							"hosts_variaveis"
						);
						
						$alterouVariavel = true;
						
						$alteracao_txt .= (existe($alteracao_txt) ? ', ':'') . $id;
					}
				}
			}
		}
		
		// ===== Atualização dos demais campos.
		
		if(isset($alterouVariavel)){
			// ===== Padrão de alteração txt.
			
			$historicChange = gestor_variaveis(Array('modulo' => 'configuracao','id' => 'historic-change'));
			
			if(isset($plugin)){
				// ===== Alterações txt.
				
				$alteracao_txt = $historicChange . ' <b>' . $alteracao_txt . '</b>';
				
				// ===== Alteções vetor.
				
				$alteracoes[] = Array(
					'alteracao' => 'change-variable',
					'alteracao_txt' => $alteracao_txt,
				);
				
				// ===== Alteração de versão e data do plugin.
				
				banco_update_campo('versao_config','versao_config+1',true);
				banco_update_campo('data_modificacao','NOW()',true);
				
				banco_update_executar('hosts_plugins',"WHERE id_hosts='".$_GESTOR['host-id']."' AND plugin='".$plugin."'");
				
				// ===== Pegar a versão do host plugin.
				
				$hosts_plugins = banco_select(Array(
					'unico' => true,
					'tabela' => 'hosts_plugins',
					'campos' => Array(
						'versao_config',
					),
					'extra' => 
						"WHERE id_hosts='".$_GESTOR['host-id']."'"
						." AND plugin='".$plugin."'"
				));
				
				$versao_config = $hosts_plugins['versao_config'];
				
				// ===== Incluir no histórico as alterações.
				
				interface_historico_incluir(Array(
					'alteracoes' => $alteracoes,
					'sem_id' => true,
					'versao' => $versao_config,
				));
			} else {
				// ===== Alterações txt.
				
				$alteracao_txt = $historicChange . ' <b>' . $alteracao_txt . '</b>';
				
				// ===== Alteções vetor.
				
				$alteracoes[] = Array(
					'alteracao' => 'change-variable',
					'alteracao_txt' => $alteracao_txt,
				);
				
				// ===== Alterar versão e data.
				
				$hosts_configuracoes = banco_select(Array(
					'unico' => true,
					'tabela' => 'hosts_configuracoes',
					'campos' => Array(
						'versao',
					),
					'extra' => 
						"WHERE id_hosts='".$_GESTOR['host-id']."'"
						." AND modulo='".$modulo."'"
				));
				
				if($hosts_configuracoes){
					banco_update_campo('versao','versao+1',true);
					banco_update_campo('data_modificacao','NOW()',true);
					
					banco_update_executar('hosts_configuracoes',"WHERE id_hosts='".$_GESTOR['host-id']."' AND modulo='".$modulo."'");
					
					$versao_config = (int)$hosts_configuracoes['versao'] + 1;
				} else {
					banco_insert_name_campo('id_hosts',$_GESTOR['host-id']);
					banco_insert_name_campo('modulo',$modulo);
					banco_insert_name_campo('versao','1',true);
					banco_insert_name_campo('data_modificacao','NOW()',true);
					
					banco_insert_name
					(
						banco_insert_name_campos(),
						"hosts_configuracoes"
					);
					
					$versao_config = '1';
				}
				
				// ===== Incluir no histórico as alterações.
				
				interface_historico_incluir(Array(
					'alteracoes' => $alteracoes,
					'sem_id' => true,
					'versao' => $versao_config,
				));
			}
			
			// ===== Marcar que alterou a variável.
			
			$retorno['alterouVariavel'] = true;
		}
	}
	
	return $retorno;
}

/**
 * Retorna as variáveis de configuração de um módulo para um host específico.
 *
 * Busca e retorna todas as variáveis de configuração de um módulo, mesclando
 * valores padrão com valores personalizados do host. Suporta filtragem por grupos
 * e permite especificar host e linguagem.
 *
 * @global array $_GESTOR Sistema global de configurações.
 * 
 * @param array|false $params Parâmetros da função.
 * @param string $params['modulo'] Módulo alvo para filtrar as variáveis (obrigatório).
 * @param string $params['linguagemCodigo'] Linguagem das variáveis (opcional, usa padrão do sistema).
 * @param array $params['grupos'] Grupos alvos para filtrar as variáveis (opcional).
 * @param int $params['id_hosts'] Identificador do host alvo (opcional, usa host atual).
 * 
 * @return array Array de variáveis de configuração com valores mesclados do host.
 */
function configuracao_hosts_variaveis($params = false){
	global $_GESTOR;
	
	// Extrair parâmetros do array para variáveis locais
	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Validar parâmetros e definir padrões
	
	if(isset($modulo)){
		// ===== Obter identificador do host (usa atual se não fornecido)
		
		if(!isset($id_hosts)){
			$id_hosts = (isset($_GESTOR['host-id']) ? $_GESTOR['host-id'] : '');
		}
		
		// ===== Definir linguagem padrão se não foi enviada
		
		if(!isset($linguagemCodigo)){
			$linguagemCodigo = $_GESTOR['linguagem-codigo'];
		}
		
		// ===== BL-022: escape aqui dentro
		
		$modulo = banco_escape_field($modulo);
		$linguagemCodigo = banco_escape_field($linguagemCodigo);
		$id_hosts = banco_escape_field((string)$id_hosts);
		
		// ===== Montar SQL de filtragem por grupos (se fornecido)
		
		$gruposSQL = '';
		
		if(isset($grupos)){
			$gruposSQL = ' AND (';
			
			foreach($grupos as $grupo){
				$gruposSQL .= (!isset($primeiro) ? '':' OR ') . "grupo='".banco_escape_field((string)$grupo)."'";
				$primeiro = true;
			}
			
			$gruposSQL .= ')';
		}
		
		// ===== Buscar variáveis padrão do módulo no banco
		
		$variaveis = banco_select(Array(
			'tabela' => 'variaveis',
			'campos' => Array(
				'id_variaveis',
				'id',
				'valor',
				'tipo',
				'grupo',
				'descricao',
			),
			'extra' => 
				"WHERE language='".$linguagemCodigo."'"
				." AND modulo='".$modulo."'"
				. $gruposSQL
				." ORDER BY id ASC"
		));
		
		$hosts_variaveis = banco_select(Array(
			'tabela' => 'hosts_variaveis',
			'campos' => Array(
				'id_hosts_variaveis',
				'id',
				'valor',
			),
			'extra' => 
				"WHERE language='".$linguagemCodigo."'"
				." AND modulo='".$modulo."'"
				. $gruposSQL
				." AND id_hosts='".$id_hosts."'"
				." ORDER BY id ASC"
		));
		
		// ===== Montar todas as variáveis.
		
		if($variaveis){
			$count = 0;
			
			foreach($variaveis as $variavel){
				// ===== Verificar se o valor padrão foi modificado por um valor específico do host e subistiuir o mesmo pelo valor específico.
				
				if($hosts_variaveis)
				foreach($hosts_variaveis as $hosts_variavel){
					if(
						$variavel['id'] == $hosts_variavel['id']
					){
						$variavel['valor'] = $hosts_variavel['valor'];
						break;
					}
				}
				
				$variaveisProcessadas[$variavel['id']] = $variavel['valor'];
			}
			
			return $variaveisProcessadas;
		}
	}
	
	return Array();
}

?>

<?php

global $_GESTOR;

require_once __DIR__.'/dashboard-covers.php';
require_once __DIR__.'/dashboard-layout.php';

$_GESTOR['modulo-id']							=	'dashboard';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/dashboard.json'), true);

function dashboard_toast($params = false){
	global $_GESTOR;
	
	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	// id - String - Obrigatório - Identificador.
	// opcoes - Array - Obrigatório - Opções do toast.
	// botoes - Array - Opcional - Botões do toast.
	// regra - String - Opcional - Regra caso seja necessário disparar alguma opção específica.
	
	// ===== 
	
	if(isset($id) && isset($opcoes)){
		// ===== Criar variável toast caso a mesma não tenha sido criada antes.
		
		if(!isset($_GESTOR['javascript-vars']['toasts'])){
			$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
			
			$_GESTOR['javascript-vars']['toasts'] = Array();
			$_GESTOR['javascript-vars']['toasts_options'] = Array(
				'troca_time' => $modulo['toasts']['troca_time'],
				'updateNotShowToastTime' => $modulo['toasts']['updateNotShowToastTime'],
				'opcoes_padroes' => $modulo['toasts']['opcoes_padroes'],
			);
		}
		
		// ===== Criar o array do toast
		
		$toast = Array();
		
		// ===== Incluir opções no toast
		
		foreach($opcoes as $chave => $valor){
			$toast['opcoes'][$chave] = $valor;
		}
		
		// ===== Incluir opções no toast
		
		foreach($botoes as $chave => $valor){
			$toast['botoes'][$chave] = $valor;
		}
		
		// ===== Incluir regra no toast
		
		if(isset($regra)){ $toast['regra'] = $regra; }
		
		// ===== Inserir o toast no array de toasts.
		
		$_GESTOR['javascript-vars']['toasts'][$id] = $toast;
	}
}

function dashboard_toast_atualizacoes(){
	global $_GESTOR;
	
	// ===== Verificação de atualização
	
	$host_verificacao = gestor_sessao_variavel('host-verificacao-'.$_GESTOR['usuario-id']);
	
	// ===== Verifica se o usuário é admin do host para poder ter acesso a atualizações.
	
	if(isset($host_verificacao['privilegios_admin'])){
		// ===== Verificar versão do gestor cliente.
		
		$id_hosts = $host_verificacao['id_hosts'];
		
		$hosts = banco_select_name
		(
			banco_campos_virgulas(Array(
				'gestor_cliente_versao_num',
			))
			,
			"hosts",
			"WHERE id_hosts='".$id_hosts."'"
		);
		
		$gestor_cliente_versao_num = $hosts[0]['gestor_cliente_versao_num'];
		
		// ===== Comparar versões e montar a interface. Ou é atualização normal, dado que há uma versão mais nova, ou então se quiser forçar a atualização afim de sobrescrever os dados no hospedeiro do cliente.
		
		if($_GESTOR['gestor-cliente']['versao_num'] > (int)$gestor_cliente_versao_num){
			$botaoNegativeMessageLayout = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'toast-update-button-negative-message'));
			
			$botaoNegativeMessageLayout = modelo_var_troca($botaoNegativeMessageLayout,"#url#",'<a href="'.$_GESTOR['url-raiz'].'admin-atualizacoes/">'.$_GESTOR['url-raiz'].'admin-atualizacoes/</a>');
			
			dashboard_toast(Array(
				'id' => 'update',
				'regra' => 'update',
				'opcoes' => Array(
					'title' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'toast-update-title')),
					'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'toast-update-message')),
				),
				'botoes' => Array(
					'update-positivo' => Array(
						'text' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'toast-update-button-positive-label')),
						'icon' => 'check',
						'class' => 'green',
						'click' => Array(
							'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'toast-update-button-positive-message')),
							'showProgress' => 'bottom',
							'class' => 'success',
							'displayTime' => 4000,
						),
					),
					'update-negativo' => Array(
						'text' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'toast-update-button-negative-label')),
						'icon' => 'ban',
						'class' => 'icon red',
						'click' => Array(
							'displayTime' => 6000,
							'showProgress' => 'bottom',
							'message' => $botaoNegativeMessageLayout,
						),
					),
				),
			));
		}
	}
}

/**
 * Verifica se há atualização disponível para o gestor.
 * Utiliza a função descobrirUltimaTagGestor() para buscar a última versão no GitHub.
 * Armazena o resultado na sessão com tempo de expiração.
 * 
 * @return bool True se há atualização disponível
 */
function dashboard_verificar_atualizacao(){
	global $_GESTOR;
	
	// Verificar se o usuário é admin do host
	$host_verificacao = gestor_sessao_variavel('host-verificacao-'.$_GESTOR['usuario-id']);
	
	if(!isset($host_verificacao['privilegios_admin'])){
		$_GESTOR['javascript-vars']['update_available'] = false;
		return false;
	}
	
	// Chave para armazenar a última verificação na sessão
	$chave_verificacao = 'dashboard_update_check_'.$_GESTOR['usuario-id'];
	$tempo_expiracao_minutos = 60; // Verificar a cada 1 hora
	
	// Verificar se já existe uma verificação recente na sessão
	$cache = gestor_sessao_variavel($chave_verificacao);
	
	if($cache && isset($cache['timestamp']) && isset($cache['update_available'])){
		$agora = time();
		$tempo_expiracao_segundos = $tempo_expiracao_minutos * 60;
		
		if(($agora - $cache['timestamp']) < $tempo_expiracao_segundos){
			$_GESTOR['javascript-vars']['update_available'] = $cache['update_available'];
			return $cache['update_available'];
		}
	}
	
	// Fazer nova verificação
	try {
		// Incluir o arquivo de atualizações se necessário
		$arquivo_atualizacoes = $_GESTOR['gestor-raiz'] . 'controladores/atualizacoes/atualizacoes-sistema.php';
		if(file_exists($arquivo_atualizacoes) && !function_exists('descobrirUltimaTagGestor')){
			require_once $arquivo_atualizacoes;
		}
		
		if(function_exists('descobrirUltimaTagGestor')){
			$info_release = descobrirUltimaTagGestor();
			
			// Extrair número da versão da tag (gestor-v1.0.0 -> 1.0.0)
			$tag = $info_release['tag'] ?? '';
			$versao_remota = str_replace('gestor-v', '', $tag);
			$versao_local = $_GESTOR['gestor-cliente']['versao'] ?? '0.0.0';
			
			// Comparar versões
			$update_disponivel = version_compare($versao_remota, $versao_local, '>');
			
			// Armazenar resultado na sessão
			gestor_sessao_variavel($chave_verificacao, Array(
				'timestamp' => time(),
				'update_available' => $update_disponivel,
				'remote_version' => $versao_remota,
				'local_version' => $versao_local
			));
			
			$_GESTOR['javascript-vars']['update_available'] = $update_disponivel;
			return $update_disponivel;
		}
	} catch(Exception $e) {
		// Falha silenciosa - não mostrar erro ao usuário
		error_log('Dashboard: Erro ao verificar atualização: ' . $e->getMessage());
	}
	
	$_GESTOR['javascript-vars']['update_available'] = false;
	return false;
}

/**
 * Gera os SVGs decorativos baseados nos ícones dos módulos.
 * 
 * @param string $icon Nome do ícone principal do Fomantic-UI
 * @param string $icon2 Nome do ícone secundário (opcional)
 * @return string SVG gerado
 */
function dashboard_gerar_svg_modulo($icon, $icon2 = null){
	// Mapeamento de ícones Feather Icons para paths SVG
	// ViewBox: 0 0 24 24 | Stroke-based | Stroke-width: 2
	// Referência: https://feathericons.com/
	$svg_paths = array(
		// CONFIGURAÇÕES
		'cog' => '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>',
		'cogs' => '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>',
		// ARQUIVOS
		'file' => '<path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"></path><polyline points="13 2 13 9 20 9"></polyline>',
		'file image outline' => '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline>',
		'file alternate outline' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline>',
		'file alternate' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline>',
		// USUÁRIOS
		'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
		'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
		// PASTAS
		'folder' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>',
		'folder open' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>',
		'folder open outline' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>',
		// E-COMMERCE
		'shopping cart' => '<circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>',
		'box' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line>',
		// DATABASE & SERVER
		'database' => '<ellipse cx="12" cy="5" rx="9" ry="3"></ellipse><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path>',
		'server' => '<rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect><rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect><line x1="6" y1="6" x2="6.01" y2="6"></line><line x1="6" y1="18" x2="6.01" y2="18"></line>',
		// NAVEGAÇÃO
		'home' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline>',
		'globe' => '<circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>',
		// DASHBOARD & GRÁFICOS
		'dashboard' => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect>',
		'chart bar' => '<line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line>',
		'chart line' => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>',
		// O nome do ícone no Fomantic é `chartline`, numa palavra só: `chart line` não desenha nada no menu.
		'chartline' => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>',
		'cookie bite' => '<circle cx="12" cy="12" r="10"></circle><circle cx="9" cy="9" r="1"></circle><circle cx="15" cy="14" r="1"></circle><circle cx="9" cy="15" r="1"></circle>',
		// COMUNICAÇÃO
		'envelope' => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline>',
		'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path>',
		'comment' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>',
		'comments' => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>',
		// SEGURANÇA
		'lock' => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path>',
		'key' => '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"></path>',
		'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
		// AÇÕES
		'edit' => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>',
		'trash' => '<polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>',
		'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line>',
		'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line>',
		'search' => '<circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>',
		'filter' => '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>',
		'plus' => '<line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>',
		'minus' => '<line x1="5" y1="12" x2="19" y2="12"></line>',
		'check circle' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline>',
		'times circle' => '<circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line>',
		// INTERFACE
		'eye' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle>',
		'eye slash' => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line>',
		'external alternate' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line>',
		'sign out alternate' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line>',
		// MÍDIA
		'image' => '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline>',
		'video' => '<polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect>',
		'music' => '<path d="M9 18V5l12-2v13"></path><circle cx="6" cy="18" r="3"></circle><circle cx="18" cy="16" r="3"></circle>',
		// TEMPO
		'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>',
		'clock' => '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
		// OBJETOS
		'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>',
		'bookmark' => '<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>',
		'tag' => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line>',
		'tags' => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line>',
		'star' => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>',
		'heart' => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>',
		'flag' => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line>',
		// INFORMAÇÃO
		'info circle' => '<circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line>',
		'question circle outline' => '<circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line>',
		'exclamation triangle' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line>',
		// FERRAMENTAS & TRABALHO
		'briefcase' => '<rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>',
		'tools' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>',
		'code' => '<polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline>',
		'terminal' => '<polyline points="4 17 10 11 4 5"></polyline><line x1="12" y1="19" x2="20" y2="19"></line>',
		// FORMAS & LAYOUT
		'grid' => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect>',
		'list' => '<line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line>',
		'shapes' => '<polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline>',
		'object ungroup outline' => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect>',
		// ROBÔ & IA
		'robot' => '<rect x="3" y="11" width="18" height="10" rx="2"></rect><circle cx="12" cy="5" r="2"></circle><path d="M12 7v4"></path><line x1="8" y1="16" x2="8" y2="16"></line><line x1="16" y1="16" x2="16" y2="16"></line>',
		// OUTROS
		'map' => '<polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon><line x1="8" y1="2" x2="8" y2="18"></line><line x1="16" y1="6" x2="16" y2="22"></line>',
		'plug' => '<path d="M12 22v-5"></path><path d="M9 8V2"></path><path d="M15 8V2"></path><path d="M18 8v5a6 6 0 0 1-12 0V8z"></path>',
		'bolt' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>',
		'sync' => '<polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>',
		'refresh' => '<polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path>',
		'copy' => '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>',
		'clipboard' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect>',
		'save' => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline>',
		'print' => '<polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect>',
		'share' => '<circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>',
		'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>',
		'arrow right' => '<line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline>',
		'arrow left' => '<line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline>',
		'grip vertical' => '<circle cx="9" cy="5" r="1"></circle><circle cx="9" cy="12" r="1"></circle><circle cx="9" cy="19" r="1"></circle><circle cx="15" cy="5" r="1"></circle><circle cx="15" cy="12" r="1"></circle><circle cx="15" cy="19" r="1"></circle>',
		'id card' => '<rect x="2" y="5" width="20" height="14" rx="2"></rect><line x1="2" y1="10" x2="22" y2="10"></line>',
		'id card outline' => '<rect x="2" y="5" width="20" height="14" rx="2"></rect><line x1="2" y1="10" x2="22" y2="10"></line>',
		'project diagram' => '<polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline>',
		'sitemap' => '<polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline>',
		'stream' => '<line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line>',
		'graduation cap' => '<path d="M22 10v6M2 10l10-5 10 5-10 5z"></path><path d="M6 12v5c0 2 2 3 6 3s6-1 6-3v-5"></path>',
		'building' => '<rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><path d="M9 22v-4h6v4"></path><path d="M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"></path>',
		'industry' => '<path d="M2 20h20"></path><path d="M5 20V8l5 4V8l5 4V4l5 4v12"></path>',
		'truck' => '<rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle>',
		'plane' => '<path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z"></path>',
		'rocket' => '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"></path><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"></path><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"></path><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"></path>',
		'magic' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>',
		'wand' => '<path d="M15 4V2"></path><path d="M15 16v-2"></path><path d="M8 9h2"></path><path d="M20 9h2"></path><path d="M17.8 11.8L19 13"></path><path d="M15 9h0"></path><path d="M17.8 6.2L19 5"></path><path d="m3 21 9-9"></path><path d="M12.2 6.2L11 5"></path>',
		'puzzle' => '<path d="M19.439 7.85c-.049.322.059.648.289.878l1.568 1.568c.47.47.706 1.087.706 1.704s-.235 1.233-.706 1.704l-1.611 1.611a.98.98 0 0 1-.837.276c-.47-.07-.802-.48-.968-.925a2.501 2.501 0 1 0-3.214 3.214c.446.166.855.497.925.968a.979.979 0 0 1-.276.837l-1.61 1.61a2.404 2.404 0 0 1-1.705.707 2.402 2.402 0 0 1-1.704-.706l-1.568-1.568a1.026 1.026 0 0 0-.877-.29c-.493.074-.84.504-1.02.968a2.5 2.5 0 1 1-3.237-3.237c.464-.18.894-.527.967-1.02a1.026 1.026 0 0 0-.289-.877l-1.568-1.568A2.402 2.402 0 0 1 1.998 12c0-.617.236-1.234.706-1.704L4.23 8.77c.24-.24.581-.353.917-.303.515.077.877.528 1.073 1.01a2.5 2.5 0 1 0 3.259-3.259c-.482-.196-.933-.558-1.01-1.073-.05-.336.062-.676.303-.917l1.525-1.525A2.402 2.402 0 0 1 12 1.998c.617 0 1.234.236 1.704.706l1.568 1.568c.23.23.556.338.877.29.493-.074.84-.504 1.02-.968a2.5 2.5 0 1 1 3.237 3.237c-.464.18-.894.527-.967 1.02Z"></path>',
		'certificate' => '<circle cx="12" cy="8" r="6"></circle><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"></path>',
		'trophy' => '<path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"></path><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"></path><path d="M4 22h16"></path><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"></path><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"></path><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"></path>',
		'fire' => '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"></path>',
		'leaf' => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"></path><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"></path>',
		'sun' => '<circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>',
		'moon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>',
		'cloud' => '<path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"></path>',
		'umbrella' => '<path d="M23 12a11.05 11.05 0 0 0-22 0zm-5 7a3 3 0 0 1-6 0v-7"></path>',
		'anchor' => '<circle cx="12" cy="5" r="3"></circle><line x1="12" y1="22" x2="12" y2="8"></line><path d="M5 12H2a10 10 0 0 0 20 0h-3"></path>',
		'life ring' => '<circle cx="12" cy="12" r="10"></circle><circle cx="12" cy="12" r="4"></circle><line x1="4.93" y1="4.93" x2="9.17" y2="9.17"></line><line x1="14.83" y1="14.83" x2="19.07" y2="19.07"></line><line x1="14.83" y1="9.17" x2="19.07" y2="4.93"></line><line x1="14.83" y1="9.17" x2="18.36" y2="5.64"></line><line x1="4.93" y1="19.07" x2="9.17" y2="14.83"></line>',
		'compass' => '<circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>',
		'microphone' => '<path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="23"></line><line x1="8" y1="23" x2="16" y2="23"></line>',
		'headphones' => '<path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path>',
		'volume up' => '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path>',
		'wifi' => '<path d="M5 12.55a11 11 0 0 1 14.08 0"></path><path d="M1.42 9a16 16 0 0 1 21.16 0"></path><path d="M8.53 16.11a6 6 0 0 1 6.95 0"></path><line x1="12" y1="20" x2="12.01" y2="20"></line>',
		'bluetooth' => '<polyline points="6.5 6.5 17.5 17.5 12 23 12 1 17.5 6.5 6.5 17.5"></polyline>',
		'battery full' => '<rect x="1" y="6" width="18" height="12" rx="2" ry="2"></rect><line x1="23" y1="13" x2="23" y2="11"></line>',
		'battery half' => '<rect x="1" y="6" width="18" height="12" rx="2" ry="2"></rect><line x1="23" y1="13" x2="23" y2="11"></line>',
		'battery empty' => '<rect x="1" y="6" width="18" height="12" rx="2" ry="2"></rect><line x1="23" y1="13" x2="23" y2="11"></line>',
		'signal' => '<path d="M2 20h.01"></path><path d="M7 20v-4"></path><path d="M12 20v-8"></path><path d="M17 20V8"></path>',
		'qrcode' => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect>',
		'credit card' => '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line>',
		'money' => '<line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>',
		'percent' => '<line x1="19" y1="5" x2="5" y2="19"></line><circle cx="6.5" cy="6.5" r="2.5"></circle><circle cx="17.5" cy="17.5" r="2.5"></circle>',
		'hashtag' => '<line x1="4" y1="9" x2="20" y2="9"></line><line x1="4" y1="15" x2="20" y2="15"></line><line x1="10" y1="3" x2="8" y2="21"></line><line x1="16" y1="3" x2="14" y2="21"></line>',
		'at' => '<circle cx="12" cy="12" r="4"></circle><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-3.92 7.94"></path>',
		'unlink' => '<path d="m18.84 12.25 1.72-1.71h-.02a5.004 5.004 0 0 0-.12-7.07 5.006 5.006 0 0 0-6.95 0l-1.72 1.71"></path><path d="m5.17 11.75-1.71 1.71a5.004 5.004 0 0 0 .12 7.07 5.006 5.006 0 0 0 6.95 0l1.71-1.71"></path><line x1="8" y1="2" x2="8" y2="5"></line><line x1="2" y1="8" x2="5" y2="8"></line><line x1="16" y1="19" x2="16" y2="22"></line><line x1="19" y1="16" x2="22" y2="16"></line>',
		'paperclip' => '<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path>',
		'expand' => '<polyline points="15 3 21 3 21 9"></polyline><polyline points="9 21 3 21 3 15"></polyline><line x1="21" y1="3" x2="14" y2="10"></line><line x1="3" y1="21" x2="10" y2="14"></line>',
		'compress' => '<polyline points="4 14 10 14 10 20"></polyline><polyline points="20 10 14 10 14 4"></polyline><line x1="14" y1="10" x2="21" y2="3"></line><line x1="3" y1="21" x2="10" y2="14"></line>',
		'thumbs up' => '<path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"></path>',
		'thumbs down' => '<path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17"></path>',
		'hand point right' => '<path d="M18 11V6a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v0"></path><path d="M14 10V4a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v2"></path><path d="M10 10.5V6a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v8"></path><path d="M18 8a2 2 0 1 1 4 0v6a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"></path>',
		'hand paper' => '<path d="M18 11V6a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v0"></path><path d="M14 10V4a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v2"></path><path d="M10 10.5V6a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v8"></path><path d="M18 8a2 2 0 1 1 4 0v6a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"></path>',
		'spinner' => '<line x1="12" y1="2" x2="12" y2="6"></line><line x1="12" y1="18" x2="12" y2="22"></line><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line><line x1="2" y1="12" x2="6" y2="12"></line><line x1="18" y1="12" x2="22" y2="12"></line><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line>',
		'circle notch' => '<circle cx="12" cy="12" r="10"></circle>',
		'paint brush' => '<path d="M9.06 11.9l8.07-8.06a2.85 2.85 0 1 1 4.03 4.03l-8.06 8.08"></path><path d="M7.07 14.94c-1.66 0-3 1.35-3 3.02 0 1.33-2.5 1.52-2 2.02 1.08 1.1 2.49 2.02 4 2.02 2.2 0 4-1.8 4-4.04a3.01 3.01 0 0 0-3-3.02z"></path>',
		'drafting compass' => '<circle cx="12" cy="5" r="2"></circle><path d="M12 7l-2.5 12.5"></path><path d="M12 7l2.5 12.5"></path><path d="M3 19c1-1.2 2.5-2 4-2s3 .8 4 2"></path><path d="M13 19c1-1.2 2.5-2 4-2s3 .8 4 2"></path>',
		'sort' => '<line x1="12" y1="5" x2="12" y2="19"></line><polyline points="19 12 12 19 5 12"></polyline>',
		'th' => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect>',
	);
	
	// Ícone padrão se não encontrado (ponto de interrogação)
	$default_svg = '<circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line>';
	
	// Normalizar o nome do ícone
	$icon_key = str_replace(' icon', '', $icon);
	$icon_key = str_replace(' huge', '', $icon_key);
	$icon_key = str_replace(' large', '', $icon_key);
	$icon_key = trim($icon_key);
	
	// Buscar o path do SVG
	$svg_path = isset($svg_paths[$icon_key]) ? $svg_paths[$icon_key] : $default_svg;
	
	// Montar o SVG completo - Feather Icons usa viewBox 0 0 24 24 e stroke-based
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $svg_path . '</svg>';
	
	return $svg;
}

/**
 * Gera a descrição padrão de um módulo baseado no ID.
 * 
 * @param string $modulo_id ID do módulo
 * @param string $linguagem Código do idioma
 * @return string Descrição do módulo
 */
function dashboard_gerar_descricao_modulo($modulo_id, $linguagem = 'pt-br'){
	$descricoes = array(
		'pt-br' => array(
			'admin-layouts' => 'Gerencie os layouts do sistema, modelos visuais base para as páginas.',
			'admin-paginas' => 'Administre páginas do sistema, conteúdo e estrutura do site.',
			'admin-componentes' => 'Controle componentes reutilizáveis de interface.',
			'admin-templates' => 'Gerencie modelos para criação rápida de conteúdo.',
			'admin-arquivos' => 'Upload e gerenciamento de arquivos e mídias.',
			'admin-categorias' => 'Organize conteúdo através de categorias hierárquicas.',
			'admin-hosts' => 'Configure domínios e hosts do sistema.',
			'admin-plugins' => 'Instale e gerencie plugins do sistema.',
			'admin-atualizacoes' => 'Verifique e aplique atualizações do sistema.',
			'usuarios' => 'Gerencie usuários e suas permissões de acesso.',
			'usuarios-perfis' => 'Configure perfis de acesso e permissões.',
			'usuarios-gestores' => 'Administre usuários gestores do sistema.',
			'usuarios-hospedeiro' => 'Gerencie usuários clientes hospedeiros.',
			'host-configuracao' => 'Configure automaticamente seu ambiente de hospedagem.',
			'interface' => 'Personalize a interface visual do sistema.',
			'comunicacao-configuracoes' => 'Configure emails e comunicações do sistema.',
			'pedidos' => 'Gerencie pedidos e vendas realizadas.',
			'servicos' => 'Administre catálogo de serviços oferecidos.',
			'gateways-de-pagamentos' => 'Configure integrações com gateways de pagamento.',
			'loja-configuracoes' => 'Configure opções gerais da loja virtual.',
			'modulos' => 'Gerencie módulos ativos do sistema.',
			'modulos-grupos' => 'Organize módulos em grupos funcionais.',
			'paginas' => 'Gerencie páginas públicas do site.',
			'postagens' => 'Crie e edite posts e artigos.',
			'menus' => 'Configure menus de navegação do site.',
			'categorias' => 'Organize conteúdo em categorias.',
			'arquivos' => 'Acesse arquivos públicos do sistema.',
			'componentes' => 'Visualize componentes visuais disponíveis.',
			'layouts' => 'Veja layouts disponíveis para páginas.',
			'templates' => 'Acesse templates para criar conteúdo.',
			'publisher' => 'Crie e publique conteúdo dinâmico.',
			'publisher-pages' => 'Gerencie páginas do publicador.',
		),
		'en' => array(
			'admin-layouts' => 'Manage system layouts, base visual models for pages.',
			'admin-paginas' => 'Administer system pages, content and site structure.',
			'admin-componentes' => 'Control reusable interface components.',
			'admin-templates' => 'Manage templates for quick content creation.',
			'admin-arquivos' => 'Upload and manage files and media.',
			'admin-categorias' => 'Organize content through hierarchical categories.',
			'admin-hosts' => 'Configure system domains and hosts.',
			'admin-plugins' => 'Install and manage system plugins.',
			'admin-atualizacoes' => 'Check and apply system updates.',
			'usuarios' => 'Manage users and their access permissions.',
			'usuarios-perfis' => 'Configure access profiles and permissions.',
			'usuarios-gestores' => 'Administer system manager users.',
			'usuarios-hospedeiro' => 'Manage host client users.',
			'host-configuracao' => 'Automatically configure your hosting environment.',
			'interface' => 'Customize the system visual interface.',
			'comunicacao-configuracoes' => 'Configure system emails and communications.',
			'pedidos' => 'Manage orders and completed sales.',
			'servicos' => 'Administer offered services catalog.',
			'gateways-de-pagamentos' => 'Configure payment gateway integrations.',
			'loja-configuracoes' => 'Configure virtual store general options.',
			'modulos' => 'Manage active system modules.',
			'modulos-grupos' => 'Organize modules into functional groups.',
			'paginas' => 'Manage public site pages.',
			'postagens' => 'Create and edit posts and articles.',
			'menus' => 'Configure site navigation menus.',
			'categorias' => 'Organize content into categories.',
			'arquivos' => 'Access public system files.',
			'componentes' => 'View available visual components.',
			'layouts' => 'See available layouts for pages.',
			'templates' => 'Access templates to create content.',
			'publisher' => 'Create and publish dynamic content.',
			'publisher-pages' => 'Manage publisher pages.',
		),
	);
	
	$lang_descricoes = isset($descricoes[$linguagem]) ? $descricoes[$linguagem] : $descricoes['pt-br'];
	
	$descricao_padrao = $linguagem === 'en' 
		? 'Access and manage this module.' 
		: 'Acesse e gerencie este módulo.';
	
	return isset($lang_descricoes[$modulo_id]) ? $lang_descricoes[$modulo_id] : $descricao_padrao;
}

/**
 * req-226 (CA-1): Resolve links canônicos de documentação pública ou interna do módulo.
 *
 * @param array $modulo Dados do módulo
 * @return array Metadados de docs e manual
 */
function dashboard_modulo_documentacao($modulo){
	global $_GESTOR;
	
	$modulo_id = $modulo['id'];
	$lang = $_GESTOR['linguagem-codigo'] ?? 'pt-br';
	$core_modules = $_GESTOR['modulo#dashboard']['core_modules'] ?? Array();
	$is_core_module = in_array($modulo_id, $core_modules, true);
	
	$caminho_doc_ref = ($_GESTOR['ROOT_PATH'] ?? '') . 'ai-workspace/' . $lang . '/docs/reference/modules/' . $modulo_id . '.md';
	$is_core_doc = file_exists($caminho_doc_ref);
	
	if(!$is_core_doc && isset($_GESTOR['gestor-raiz'])){
		$caminho_doc_alt = dirname($_GESTOR['gestor-raiz']) . '/ai-workspace/' . $lang . '/docs/reference/modules/' . $modulo_id . '.md';
		$is_core_doc = file_exists($caminho_doc_alt);
	}
	
	$tooltip_docs_breve = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'cards-tooltip-docs-em-breve'));
	$tooltip_manual_breve = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'cards-tooltip-manual-em-breve'));
	$tooltip_docs_ok = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'cards-tooltip-docs'));
	$tooltip_manual_ok = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'cards-tooltip-manual'));
	
	$res = Array(
		'docs_link' => '#',
		'docs_classe' => 'opacity-40 cursor-not-allowed pointer-events-none',
		'docs_tooltip' => $tooltip_docs_breve ?: 'Documentação em breve',
		'manual_link' => '#',
		'manual_classe' => 'opacity-40 cursor-not-allowed pointer-events-none',
		'manual_tooltip' => $tooltip_manual_breve ?: 'Manual em breve',
	);
	
	if($is_core_module || $is_core_doc){
		// Módulos Core / Oficiais apontam para rotas públicas canônicas
		$res['docs_link'] = 'https://conn2flow.com/docs/reference/modules/' . $modulo_id . '/';
		$res['docs_classe'] = '';
		$res['docs_tooltip'] = $tooltip_docs_ok ?: 'Ver documentação';
		
		$res['manual_link'] = 'https://conn2flow.com/docs/manual/modules/' . $modulo_id . '/';
		$res['manual_classe'] = '';
		$res['manual_tooltip'] = $tooltip_manual_ok ?: 'Ver manual do usuário';
	} else {
		// REQ-238: project modules may have no plugin marker; both actions use the panel guide.
			$res['docs_link'] = $_GESTOR['url-raiz'] . 'documentation/' . $modulo_id . '/';
			$res['docs_classe'] = '';
			$res['docs_tooltip'] = $tooltip_docs_ok ?: 'Ver documentação';
			
			$res['manual_link'] = $_GESTOR['url-raiz'] . 'documentation/' . $modulo_id . '/';
			$res['manual_classe'] = '';
			$res['manual_tooltip'] = $tooltip_manual_ok ?: 'Ver manual do usuário';
	}
	
	return $res;
}

/**
 * req-226 (CA-5): Localiza imagem/cover referencial ou thumbnail do módulo.
 *
 * @param array $modulo Dados do módulo
 * @param string $modulo_link Link principal do módulo
 * @return array Cover, SVG fallback e atalhos contextuais
 */
function dashboard_modulo_visual_e_atalhos($modulo, $modulo_link){
	global $_GESTOR;
	
	$modulo_id = $modulo['id'];
	$gestor_raiz = $_GESTOR['gestor-raiz'] ?? (rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/') . '/gestor/');
	$modulo_dir = rtrim($gestor_raiz, '/') . '/modulos/' . $modulo_id . '/';
	
	// req-227 / req-230: Busca canônica de capa do módulo em WebP
	$imagem_url = dashboard_capa_modulo_url($modulo_id, $_GESTOR['url-raiz']);
	
	// REQ-315: capa declarada no catálogo distribuído (o arquivo do módulo vive no Central).
	if($imagem_url === '' && !empty($modulo['cover'])) $imagem_url = $_GESTOR['url-raiz'] . ltrim($modulo['cover'], '/');

	if($imagem_url === ''){
		$candidatos = Array(
			'cover.webp',
			'cover.png',
			'cover.jpg',
			'thumbnail.webp',
			'thumbnail.png',
		);
		
		foreach($candidatos as $arq){
			if(file_exists($modulo_dir . $arq)){
				$imagem_url = $_GESTOR['url-raiz'] . 'modulos/' . $modulo_id . '/' . $arq;
				break;
			}
		}
	}
	
	$pode_adicionar = false;
	$modulo_json_path = $modulo_dir . $modulo_id . '.json';
	if(file_exists($modulo_json_path)){
		$modulo_cfg = json_decode(file_get_contents($modulo_json_path), true);
		if(isset($modulo_cfg['cover']) && !$imagem_url){
			$imagem_url = $_GESTOR['url-raiz'] . ltrim($modulo_cfg['cover'], '/');
		}
		if(isset($modulo_cfg['resources'][$_GESTOR['linguagem-codigo']]['pages'])){
			foreach($modulo_cfg['resources'][$_GESTOR['linguagem-codigo']]['pages'] as $page){
				if(isset($page['option']) && $page['option'] === 'adicionar'){
					$pode_adicionar = true;
					break;
				}
			}
		}
	}
	
	// Tag de imagem ou bloco vazio
	$imagem_tag = '';
	if($imagem_url !== ''){
		$imagem_tag = '<img src="' . htmlspecialchars($imagem_url, ENT_QUOTES, 'UTF-8') . '" alt="' . gestor_texto_html($modulo['nome']) . '" class="dashboard-module-cover h-full w-full object-cover" style="width: 100% !important; height: calc(100% + 20px) !important; object-fit: cover !important; display: block !important;" loading="lazy" />';
	}
	
	// Atalho contextual para adicionar no tamanho G
	$atalho_adicionar = '';
	if($pode_adicionar && $modulo_link !== '#' && !str_ends_with($modulo_link, 'dashboard/')){
		$rotulo_novo = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'cards-btn-novo-registro'));
		$atalho_adicionar = '<a class="dashboard-shortcut-add c2fc-botao c2fc-botao-pequeno c2fc-botao-sucesso" href="' . rtrim($modulo_link, '/') . '/adicionar/">' .
			'<i data-lucide="plus" class="size-3.5"></i> ' . ($rotulo_novo ?: 'Novo Registro') .
			'</a>';
	}
	
	return Array(
		'imagem_url' => $imagem_url,
		'imagem_tag' => $imagem_tag,
		'tem_imagem' => ($imagem_url !== ''),
		'atalho_adicionar' => $atalho_adicionar,
	);
}

/**
 * req-226: Obtém preferências do usuário salvas no banco (usuarios_preferencias).
 *
 * @param string $chave Identificador da preferência
 * @param mixed $padrao Valor padrão
 * @return mixed
 */
function dashboard_preferencias_obter($chave, $padrao = null){
	global $_GESTOR;
	
	$usuario_id = $_GESTOR['usuario-id'] ?? null;
	if(!$usuario_id) return $padrao;
	
	try {
		$registro = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_preferencias',
			'campos' => Array('valor'),
			'extra' => "WHERE id_usuarios='".banco_escape_field($usuario_id)."' AND chave='".banco_escape_field($chave)."'"
		));
		
		if($registro && isset($registro['valor'])){
			$dec = json_decode($registro['valor'], true);
			return (json_last_error() === JSON_ERROR_NONE) ? $dec : $registro['valor'];
		}
	} catch (\Throwable $e) {
		// Tabela ainda ausente ou erro não bloqueante
	}
	
	return $padrao;
}

/**
 * req-226: Salva preferência do usuário no banco (usuarios_preferencias).
 *
 * @param string $chave Uma das chaves de usuario_preferencias_dashboard(); qualquer outra é recusada (REQ-373)
 * @param mixed $valor Valor a ser gravado (escalar ou array)
 * @return bool
 */
function dashboard_preferencias_salvar($chave, $valor){
	global $_GESTOR;
	
	// Só as chaves do próprio painel, por nome exato: a chave vem do cliente.
	if(!in_array($chave, usuario_preferencias_dashboard(), true)) return false;

	$usuario_id = $_GESTOR['usuario-id'] ?? null;
	if(!$usuario_id || usuario_preferencia_chave_reservada($chave)) return false;
	
	$valor_str = is_array($valor) || is_object($valor) ? json_encode($valor, JSON_UNESCAPED_UNICODE) : (string)$valor;
	
	try {
		$existe = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_preferencias',
			'campos' => Array('id_usuarios_preferencias'),
			'extra' => "WHERE id_usuarios='".banco_escape_field($usuario_id)."' AND chave='".banco_escape_field($chave)."'"
		));
		
		if($existe){
			banco_update(
				banco_campos_virgulas(Array(
					"valor='".banco_escape_field($valor_str)."'",
					"data_modificacao=NOW()"
				)),
				'usuarios_preferencias',
				"WHERE id_usuarios_preferencias='".banco_escape_field($existe['id_usuarios_preferencias'])."'"
			);
		} else {
			banco_insert_name(Array(
				Array('id_usuarios', $usuario_id, true),
				Array('chave', $chave),
				Array('valor', $valor_str),
			), 'usuarios_preferencias');
		}
		return true;
	} catch (\Throwable $e) {
		error_log('dashboard_preferencias_salvar: ' . $e->getMessage());
		return false;
	}
}

/**
 * Gera os cards do dashboard com base nos módulos e permissões do usuário.
 */
function dashboard_cards(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	// ===== Campos padrões
	
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#titulo#",gestor_texto_html($_GESTOR['pagina#titulo']));
	
	// ===== Obter o componente dashboard-cards
	
	$componente = gestor_componente(Array(
		'id' => (function_exists('interface_componente_variante') ? interface_componente_variante('dashboard-cards') : 'dashboard-cards'),
		'modulo' => $_GESTOR['modulo-id'],
	));
	
	// ===== Obter usuário e permissões
	
	$usuario = gestor_usuario();
	
	// ===== Verificar se o usuário é filho de um host ou não.
	
	if(existe($usuario['id_hosts'])){
		// ===== Verificar se o usuário tem um perfil de gestor ativo.
		
		if(existe($usuario['gestor_perfil'])){
			$gestor_perfil = $usuario['gestor_perfil'];
			
			$usuarios_perfis_modulos = banco_select_name
			(
				banco_campos_virgulas(Array(
					'modulo',
				))
				,
				"usuarios_gestores_perfis_modulos",
				"WHERE perfil='".$gestor_perfil."'"
				." AND id_hosts='".$usuario['id_hosts']."'"
			);
		} else {
			$hosts = banco_select(Array(
				'unico' => true,
				'tabela' => 'hosts',
				'campos' => Array('id_usuarios'),
				'extra' => "WHERE id_hosts='".$usuario['id_hosts']."'"
			));
			
			$usuarios = banco_select(Array(
				'unico' => true,
				'tabela' => 'usuarios',
				'campos' => Array('id_usuarios_perfis'),
				'extra' => "WHERE id_usuarios='".$hosts['id_usuarios']."'"
			));
			
			$usuarios_perfis = banco_select(Array(
				'unico' => true,
				'tabela' => 'usuarios_perfis',
				'campos' => Array('id'),
				'extra' => "WHERE id_usuarios_perfis='".$usuarios['id_usuarios_perfis']."'"
			));
			
			$perfil = $usuarios_perfis['id'];
			
			$usuarios_perfis_modulos = banco_select_name
			(
				banco_campos_virgulas(Array('modulo'))
				,
				"usuarios_perfis_modulos",
				"WHERE perfil='".$perfil."'"
			);
		}
	} else {
		$usuarios_perfis = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_perfis',
			'campos' => Array('id'),
			'extra' => "WHERE id_usuarios_perfis='".$usuario['id_usuarios_perfis']."'"
		));
		
		$perfil = $usuarios_perfis['id'];
		
		$usuarios_perfis_modulos = banco_select_name
		(
			banco_campos_virgulas(Array('modulo'))
			,
			"usuarios_perfis_modulos",
			"WHERE perfil='".$perfil."'".gestor_perfil_permissao_sql($usuario)
		);
	}
	
	// ===== Pegar dados de páginas e módulos
	
	$paginas = banco_select_name
	(
		banco_campos_virgulas(Array('modulo', 'caminho'))
		,
		"paginas",
		"WHERE raiz IS NOT NULL"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
	);
	
	$modulos = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id_modulos',
			'modulo_grupo_id',
			'id',
			'nome',
			'icone',
			'icone2',
			'plugin',
		))
		,
		"modulos",
		"WHERE language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY nome ASC"
	);
	
	$modulos_grupos = banco_select_name
	(
		banco_campos_virgulas(Array('id', 'nome'))
		,
		"modulos_grupos",
		"WHERE id!='bibliotecas'"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY nome ASC"
	);
	
	// ===== REQ-315: módulos distribuídos do plano (só em site de cliente).
	gestor_incluir_biblioteca('modulo-distribuido');
	modulo_distribuido_injetar_menu($perfil ?? ($gestor_perfil ?? null), $modulos, $usuarios_perfis_modulos, $paginas, $modulos_grupos);

	// ===== Extrair células do template
	
	$cel_nome = 'card'; 
	$cel[$cel_nome] = modelo_tag_val($componente,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); 
	$componente = modelo_tag_in($componente,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	
	$cel_nome = 'cards-container'; 
	$cel[$cel_nome] = modelo_tag_val($componente,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); 
	$componente = modelo_tag_in($componente,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	
	// ===== Verifica permissões admin do host
	
	$host_verificacao = gestor_sessao_variavel('host-verificacao-'.$_GESTOR['usuario-id']);
	
	$privilegios_admin = false;
	if(isset($host_verificacao['privilegios_admin'])){
		$privilegios_admin = true;
	}
	
	// ===== Verificar plugins habilitados do host
	
	if(isset($_GESTOR['host-id'])){
		$hosts_plugins = banco_select(Array(
			'tabela' => 'hosts_plugins',
			'campos' => Array('plugin', 'habilitado'),
			'extra' => "WHERE id_hosts='".$_GESTOR['host-id']."'"
		));
	}
	
	// ===== Carregar preferências salvas do usuário no backend (req-226)
	$densidade_salva = dashboard_preferencias_obter('dashboard_densidade', 'm');
	if(!in_array($densidade_salva, Array('p', 'm', 'g'))){
		$densidade_salva = 'm';
	}
	$aba_ativa_salva = dashboard_preferencias_obter('dashboard_aba_ativa', 'dashboard-tab-modulos');
	$widgets_salvos = dashboard_preferencias_obter('dashboard_widgets_layout', Array());

	// ===== REQ-247: quem administra edita e escolhe a fonte; quem só visualiza recebe o layout do perfil.
	$widgets_admin = dashboard_widgets_pode_administrar();
	$widgets_ver = dashboard_widgets_pode_ver();
	$widgets_perfil = $widgets_ver ? dashboard_widgets_layout_perfil(dashboard_widgets_perfil_atual()) : Array('layout' => Array(), 'origem' => null, 'modo' => 'grade', 'primeiro' => false);
	$widgets_nomeados = $widgets_admin ? dashboard_preferencias_obter('dashboard_widgets_salvos', Array()) : Array();
	if(!$widgets_admin) $widgets_salvos = Array();
	// REQ-249: a aba de widgets pode vir primeiro. Vale a escolha do usuário no próprio layout e a do layout
	// publicado para quem vê o padrão do perfil; quem ainda não escolheu aba abre na primeira.
	$widgets_fonte = ($widgets_admin && dashboard_preferencias_obter('dashboard_widgets_fonte', 'proprio') !== 'perfil') ? 'proprio' : 'perfil';
	$widgets_primeiro = $widgets_admin && (string)dashboard_preferencias_obter('dashboard_widgets_primeiro', '0') === '1';
	$widgets_na_frente = $widgets_ver && ($widgets_fonte === 'proprio' ? $widgets_primeiro : !empty($widgets_perfil['primeiro']));
	if($widgets_na_frente && dashboard_preferencias_obter('dashboard_aba_ativa', null) === null) $aba_ativa_salva = 'dashboard-tab-widgets';
	if(!$widgets_ver && $aba_ativa_salva === 'dashboard-tab-widgets') $aba_ativa_salva = 'dashboard-tab-modulos';
	$ordem_salva = dashboard_preferencias_obter('dashboard_cards_order', null);

	// ===== Gerar cards dos módulos
	
	$cards_html = '';
	$cards_order = array();
	$order_index = 0;
	
	if($modulos)
	foreach($modulos as $modulo){
		if((function_exists('demo_ativo') && demo_ativo()) && !demo_modulo_permitido($modulo['id'], $modulo['plugin'] ?? null)) continue;
		$modulo_perfil = false;
		
		if($usuarios_perfis_modulos)
		foreach($usuarios_perfis_modulos as $upm){
			if($upm['modulo'] == $modulo['id']){
				$modulo_perfil = true;
				break;
			}
		}
		
		// Pular dashboard e módulos sem permissão
		if($modulo['id'] == 'dashboard' || !$modulo_perfil){
			continue;
		}
		
		// Verificar plugins habilitados
		if(isset($_GESTOR['host-id'])){
			if($modulo['plugin']){
				$habilitado = false;
				
				if($hosts_plugins)
				foreach($hosts_plugins as $hosts_plugin){
					if($hosts_plugin['plugin'] == $modulo['plugin'] && $hosts_plugin['habilitado']){
						$habilitado = true;
					}
				}
				
				if(!$habilitado){
					continue;
				}
			}
		}
		
		// Verificar permissão de host-configuracao
		if($modulo['id'] == 'host-configuracao' && !$privilegios_admin && isset($_GESTOR['host-id'])){
			continue;
		}
		
		// Link principal do módulo
		$modulo_link = $_GESTOR['url-raiz'].'dashboard/';
		if($paginas)
		foreach($paginas as $pagina){
			if($modulo['id'] == $pagina['modulo']){
				$modulo_link = $_GESTOR['url-raiz'].$pagina['caminho'];
				break;
			}
		}
		
		// Metadados visuais, cover e atalhos rápidos contextuais (CA-5 / G)
		$visual = dashboard_modulo_visual_e_atalhos($modulo, $modulo_link);
		
		// Resolução canônica de links de documentação e manual (CA-1)
		$doc_links = dashboard_modulo_documentacao($modulo);
		
		// Montar o card
		$cel_aux = $cel['card'];
		
		// ID e ordem do módulo
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-id#", gestor_texto_html($modulo['id']));
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-order#", $order_index);
		
		// Nome do módulo
		$cel_aux = modelo_var_troca_tudo($cel_aux, "#modulo-nome#", gestor_texto_html($modulo['nome']));
		
		// Grupo do módulo
		$grupo_nome = '';
		if($modulos_grupos)
		foreach($modulos_grupos as $mg){
			if($mg['id'] == $modulo['modulo_grupo_id']){
				$grupo_nome = $mg['nome'];
				break;
			}
		}
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-grupo#", gestor_texto_html($grupo_nome));
		
		// Descrição do módulo
		$descricao = dashboard_gerar_descricao_modulo($modulo['id'], $_GESTOR['linguagem-codigo']);
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-descricao#", $descricao);
		
		// SVG do módulo
		$svg = dashboard_gerar_svg_modulo($modulo['icone'], $modulo['icone2']);
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-svg#", $svg);
		
		// Link do módulo
		$cel_aux = modelo_var_troca_tudo($cel_aux, "#modulo-link#", gestor_texto_html($modulo_link));
		
		// Documentação e Manual Canônicos (CA-1)
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-docs-link#", gestor_texto_html($doc_links['docs_link']));
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-docs-classe#", $doc_links['docs_classe']);
		$cel_aux = modelo_var_troca_tudo($cel_aux, "#modulo-docs-tooltip#", gestor_texto_html($doc_links['docs_tooltip']));
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-manual-link#", gestor_texto_html($doc_links['manual_link']));
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-manual-classe#", $doc_links['manual_classe']);
		$cel_aux = modelo_var_troca_tudo($cel_aux, "#modulo-manual-tooltip#", gestor_texto_html($doc_links['manual_tooltip']));
		
		// Imagem referencial / Cover / Fallback (CA-5)
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-imagem-tag#", $visual['imagem_tag']);
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-has-image-class#", $visual['tem_imagem'] ? 'has-cover' : 'no-cover');
		$cel_aux = modelo_var_troca($cel_aux, "#modulo-atalho-adicionar#", $visual['atalho_adicionar']);
		
		$cards_html .= $cel_aux;
		$cards_order[] = $modulo['id'];
		$order_index++;
	}
	
	// ===== Inserir cards no container
	
	$container = $cel['cards-container'];
	$container = modelo_var_troca($container, '<!-- card -->', $cards_html);
	
	// ===== Finalizar componente
	
	$componente = modelo_var_troca($componente, '<!-- cards-container -->', $container);
	$componente = modelo_var_troca($componente, "#titulo#", gestor_texto_html($_GESTOR['pagina#titulo']));

	// ===== REQ-247: sem a operação, o bloco nem chega ao navegador.
	if(!$widgets_ver){
		foreach(Array('widgets-aba', 'widgets-painel', 'widgets-menu-ver') as $bloco) $componente = modelo_tag_del($componente, '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->');
	}
	if(!$widgets_admin){
		foreach(Array('widgets-menu-admin', 'widgets-aviso-admin', 'widgets-vazio-admin', 'widgets-modais-admin') as $bloco) $componente = modelo_tag_del($componente, '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->');
	}
	
	// ===== Passar ordem e preferências persistidas para o JavaScript (req-226)
	
	$_GESTOR['javascript-vars']['dashboard_cards_order'] = $cards_order;
	$_GESTOR['javascript-vars']['dashboard_user_prefs'] = Array(
		'densidade' => $densidade_salva,
		'aba_ativa' => $aba_ativa_salva,
		'widgets_layout' => $widgets_salvos ?: Array(),
		'widgets' => Array(
			'pode_editar' => $widgets_admin,
			'fonte' => dashboard_preferencias_obter('dashboard_widgets_fonte', 'proprio') === 'perfil' ? 'perfil' : 'proprio',
			'layout_perfil' => $widgets_perfil['layout'],
			'perfil_origem' => $widgets_perfil['origem'],
			'modo' => $widgets_admin && dashboard_preferencias_obter('dashboard_widgets_modo', 'grade') === 'lousa' ? 'lousa' : 'grade',
			'modo_perfil' => $widgets_perfil['modo'],
			'primeiro' => $widgets_primeiro,
			'primeiro_perfil' => !empty($widgets_perfil['primeiro']),
			'salvos' => is_array($widgets_nomeados) ? array_values($widgets_nomeados) : Array(),
		),
		'cards_order' => $ordem_salva ?: $cards_order,
	);
	
	// ===== Inserir componente na página
	
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], "<!-- dashboard-cards -->", $componente);
}

/**
 * Gera o dashboard 3D com visualização interativa dos módulos.
 */
function dashboard_3d(){
	global $_GESTOR;
	
	// ===== Obter o componente dashboard-3d
	
	$componente = gestor_componente(Array(
		'id' => 'dashboard-3d',
		'modulo' => $_GESTOR['modulo-id'],
	));

	// ===== Obter usuário e permissões
	$usuario = gestor_usuario();
	
	// Lógica de permissões (igual ao dashboard_cards)
	$usuarios_perfis_modulos = array();
	
	if(existe($usuario['id_hosts'])){
		if(existe($usuario['gestor_perfil'])){
			$gestor_perfil = $usuario['gestor_perfil'];
			
			$usuarios_perfis_modulos = banco_select_name(
				banco_campos_virgulas(Array('modulo')),
				"usuarios_gestores_perfis_modulos",
				"WHERE perfil='".$gestor_perfil."' AND id_hosts='".$usuario['id_hosts']."'"
			);
		} else {
			$hosts = banco_select(Array(
				'unico' => true,
				'tabela' => 'hosts',
				'campos' => Array('id_usuarios'),
				'extra' => "WHERE id_hosts='".$usuario['id_hosts']."'"
			));
			
			$usuarios = banco_select(Array(
				'unico' => true,
				'tabela' => 'usuarios',
				'campos' => Array('id_usuarios_perfis'),
				'extra' => "WHERE id_usuarios='".$hosts['id_usuarios']."'"
			));
			
			$usuarios_perfis = banco_select(Array(
				'unico' => true,
				'tabela' => 'usuarios_perfis',
				'campos' => Array('id'),
				'extra' => "WHERE id_usuarios_perfis='".$usuarios['id_usuarios_perfis']."'"
			));
			
			$perfil = $usuarios_perfis['id'];
			
			$usuarios_perfis_modulos = banco_select_name(
				banco_campos_virgulas(Array('modulo')),
				"usuarios_perfis_modulos",
				"WHERE perfil='".$perfil."'"
			);
		}
	} else {
		$usuarios_perfis = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_perfis',
			'campos' => Array('id'),
			'extra' => "WHERE id_usuarios_perfis='".$usuario['id_usuarios_perfis']."'"
		));
		
		$perfil = $usuarios_perfis['id'];
		
		$usuarios_perfis_modulos = banco_select_name(
			banco_campos_virgulas(Array('modulo')),
			"usuarios_perfis_modulos",
			"WHERE perfil='".$perfil."'".gestor_perfil_permissao_sql($usuario)
		);
	}
	
	// ===== Buscar dados
	
	$paginas = banco_select_name(
		banco_campos_virgulas(Array('modulo', 'caminho')),
		"paginas",
		"WHERE raiz IS NOT NULL AND language='".$_GESTOR['linguagem-codigo']."' AND status='A'"
	);
	
	$modulos = banco_select_name(
		banco_campos_virgulas(Array(
			'id_modulos', 'modulo_grupo_id', 'id', 'nome', 'icone', 'icone2', 'plugin'
		)),
		"modulos",
		"WHERE language='".$_GESTOR['linguagem-codigo']."' AND status='A' ORDER BY nome ASC"
	);
	
	$modulos_grupos = banco_select_name(
		banco_campos_virgulas(Array('id', 'nome')),
		"modulos_grupos",
		"WHERE id!='bibliotecas' AND language='".$_GESTOR['linguagem-codigo']."' AND status='A' ORDER BY nome ASC"
	);
	
	// ===== REQ-315: módulos distribuídos do plano (só em site de cliente).
	gestor_incluir_biblioteca('modulo-distribuido');
	modulo_distribuido_injetar_menu($perfil ?? ($gestor_perfil ?? null), $modulos, $usuarios_perfis_modulos, $paginas, $modulos_grupos);

	// ===== Verificar permissões e plugins
	
	$host_verificacao = gestor_sessao_variavel('host-verificacao-'.$_GESTOR['usuario-id']);
	$privilegios_admin = isset($host_verificacao['privilegios_admin']);
	
	$hosts_plugins = array();
	if(isset($_GESTOR['host-id'])){
		$hosts_plugins = banco_select(Array(
			'tabela' => 'hosts_plugins',
			'campos' => Array('plugin', 'habilitado'),
			'extra' => "WHERE id_hosts='".$_GESTOR['host-id']."'"
		));
	}
	
	// ===== Montar dados para JSON
	
	$grupos_data = array();
	if($modulos_grupos){
		foreach($modulos_grupos as $grupo){
			$grupos_data[] = array(
				'id' => $grupo['id'],
				'nome' => $grupo['nome']
			);
		}
	}
	
	$modules_data = array();
	
	if($modulos){
		foreach($modulos as $modulo){
			if((function_exists('demo_ativo') && demo_ativo()) && !demo_modulo_permitido($modulo['id'], $modulo['plugin'] ?? null)) continue;
			// Verificar permissão
			$modulo_perfil = false;
			if($usuarios_perfis_modulos){
				foreach($usuarios_perfis_modulos as $upm){
					if($upm['modulo'] == $modulo['id']){
						$modulo_perfil = true;
						break;
					}
				}
			}
			
			// Pular dashboard e sem permissão
			if($modulo['id'] == 'dashboard' || !$modulo_perfil){
				continue;
			}
			
			// Verificar plugins
			if(isset($_GESTOR['host-id']) && $modulo['plugin']){
				$habilitado = false;
				if($hosts_plugins){
					foreach($hosts_plugins as $hp){
						if($hp['plugin'] == $modulo['plugin'] && $hp['habilitado']){
							$habilitado = true;
						}
					}
				}
				if(!$habilitado) continue;
			}
			
			// Verificar host-configuracao
			if($modulo['id'] == 'host-configuracao' && !$privilegios_admin && isset($_GESTOR['host-id'])){
				continue;
			}
			
			// Buscar link do módulo
			$link = $_GESTOR['url-raiz'].'dashboard/';
			if($paginas){
				foreach($paginas as $pagina){
					if($modulo['id'] == $pagina['modulo']){
						$link = $_GESTOR['url-raiz'].$pagina['caminho'];
						break;
					}
				}
			}
			
			// Buscar nome do grupo
			$grupo_nome = '';
			if($modulos_grupos){
				foreach($modulos_grupos as $mg){
					if($mg['id'] == $modulo['modulo_grupo_id']){
						$grupo_nome = $mg['nome'];
						break;
					}
				}
			}
			
			// Descrição
			$descricao = dashboard_gerar_descricao_modulo($modulo['id'], $_GESTOR['linguagem-codigo']);
			
			// Ações do módulo (ler do JSON se existir)
			$adicionar = null;
			$acoes = array();
			$modulo_json_path = $_GESTOR['ROOT_PATH'] . 'modulos/' . $modulo['id'] . '/' . $modulo['id'] . '.json';
			if(file_exists($modulo_json_path)){
				$modulo_config = json_decode(file_get_contents($modulo_json_path), true);
				if(isset($modulo_config['acoes']) && is_array($modulo_config['acoes'])){
					$acoes = $modulo_config['acoes'];
				}
				if(isset($modulo_config['resources']) && is_array($modulo_config['resources'])){
					if(isset($modulo_config['resources'][$_GESTOR['linguagem-codigo']]) && is_array($modulo_config['resources'][$_GESTOR['linguagem-codigo']])){
						if(isset($modulo_config['resources'][$_GESTOR['linguagem-codigo']]['pages']) && is_array($modulo_config['resources'][$_GESTOR['linguagem-codigo']]['pages'])){
							foreach($modulo_config['resources'][$_GESTOR['linguagem-codigo']]['pages'] as $page){
								if(isset($page['option']) && $page['option'] == 'adicionar'){
									$adicionar = true;
								}
							}
						}
					}
				}
			}

			// Links canônicos de documentação e manual (req-226 CA-1)
			$doc_links = dashboard_modulo_documentacao($modulo);
			$docs_link = $doc_links['docs_link'];
			$manual_link = $doc_links['manual_link'];
			
			$modules_data[] = array(
				'id' => $modulo['id'],
				'nome' => $modulo['nome'],
				'grupo' => $modulo['modulo_grupo_id'],
				'origin' => $modulo['origin'] ?? 'local',
				'grupoNome' => $grupo_nome,
				'icon' => $modulo['icone'],
				'icon2' => $modulo['icone2'],
				'thumbnail' => dashboard_capa_modulo_url($modulo['id'], $_GESTOR['url-raiz']),
				'link' => $link,
				'descricao' => $descricao,
				'acoes' => $acoes,
				'adicionar' => $adicionar,
				'docsLink' => $docs_link,
				'manualLink' => $manual_link
			);
		}
	}
	
	// ===== Montar JSON final
	$_GESTOR['javascript-vars']['dashboard_asset_version'] = $_GESTOR['modulo#dashboard']['versao'] ?? '1.0.0';
	
	$dashboard_data = array(
		'modules' => $modules_data,
		'groups' => $grupos_data,
		'urls' => array(
			'root' => $_GESTOR['url-raiz'],
			'logout' => $_GESTOR['url-raiz'] . 'logout/'
		),
		'lang' => $_GESTOR['linguagem-codigo']
	);
	
	$json_data = json_encode($dashboard_data, JSON_UNESCAPED_UNICODE);
	
	// ===== Substituir no componente
	
	$componente = modelo_var_troca($componente, '#dashboard-3d-data#', $json_data);

	// ===== Incluir JS

	gestor_pagina_javascript_incluir();
	
	// ===== Inserir componente na página
	
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], "<!-- dashboard-3d -->", $componente);
}

function dashboard_menu(){
	global $_GESTOR;
	
	// ===== Campos padrões
	
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#titulo#",gestor_texto_html($_GESTOR['pagina#titulo']));
	
	// ===== Menu de módulos
	
	$usuario = gestor_usuario();
	
	// ===== Verificar se o usuário é filho de um host ou não.
	
	if(existe($usuario['id_hosts'])){
		// ===== Verificar se o usuário tem um perfil de gestor ativo.
		
		if(existe($usuario['gestor_perfil'])){
			$gestor_perfil = $usuario['gestor_perfil'];
			
			// ===== Verificar se o módulo alvo tem permissão no perfil.
			
			$usuarios_perfis_modulos = banco_select_name
			(
				banco_campos_virgulas(Array(
					'modulo',
				))
				,
				"usuarios_gestores_perfis_modulos",
				"WHERE perfil='".$gestor_perfil."'"
				." AND id_hosts='".$usuario['id_hosts']."'"
			);
		} else {
			// ===== Pegar o usuário pai do usuário em questão.
			
			$hosts = banco_select(Array(
				'unico' => true,
				'tabela' => 'hosts',
				'campos' => Array(
					'id_usuarios',
				),
				'extra' => 
					"WHERE id_hosts='".$usuario['id_hosts']."'"
			));
			
			// ===== Pegar o identificador do perfil do pai do usuário.
			
			$usuarios = banco_select(Array(
				'unico' => true,
				'tabela' => 'usuarios',
				'campos' => Array(
					'id_usuarios_perfis',
				),
				'extra' => 
					"WHERE id_usuarios='".$hosts['id_usuarios']."'"
			));
			
			// ===== Pegar o perfil do usuário.
			
			$usuarios_perfis = banco_select(Array(
				'unico' => true,
				'tabela' => 'usuarios_perfis',
				'campos' => Array(
					'id',
				),
				'extra' => 
					"WHERE id_usuarios_perfis='".$usuarios['id_usuarios_perfis']."'"
			));
			
			$perfil = $usuarios_perfis['id'];
			
			// ===== Verificar se o módulo alvo tem permissão no perfil.
			
			$usuarios_perfis_modulos = banco_select_name
			(
				banco_campos_virgulas(Array(
					'modulo',
				))
				,
				"usuarios_perfis_modulos",
				"WHERE perfil='".$perfil."'"
			);
		}
	} else {
		// ===== Pegar o perfil do usuário.
		
		$usuarios_perfis = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_perfis',
			'campos' => Array(
				'id',
			),
			'extra' => 
				"WHERE id_usuarios_perfis='".$usuario['id_usuarios_perfis']."'"
		));
		
		$perfil = $usuarios_perfis['id'];
		
		// ===== Verificar se o módulo alvo tem permissão no perfil.
		
		$usuarios_perfis_modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo',
			))
			,
			"usuarios_perfis_modulos",
			"WHERE perfil='".$perfil."'".gestor_perfil_permissao_sql($usuario)
		);
	}
	
	// ===== Pegar dados de páginas e módulos
	
	$paginas = banco_select_name
	(
		banco_campos_virgulas(Array(
			'modulo',
			'caminho',
		))
		,
		"paginas",
		"WHERE raiz IS NOT NULL"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
	);
	
		$modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id_modulos',
				'modulo_grupo_id', // campo textual
				'id',
				'nome',
				'icone',
				'icone2',
				'plugin',
			))
			,
			"modulos",
			"WHERE language='".$_GESTOR['linguagem-codigo']."'"
			." ORDER BY nome ASC"
		);
    
		$modulos_grupos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id', // campo textual
				'nome',
			))
			,
			"modulos_grupos",
			"WHERE id!='bibliotecas'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
			." ORDER BY nome ASC"
		);
	
	// ===== REQ-315: módulos distribuídos do plano (só em site de cliente).
	gestor_incluir_biblioteca('modulo-distribuido');
	modulo_distribuido_injetar_menu($perfil ?? ($gestor_perfil ?? null), $modulos, $usuarios_perfis_modulos, $paginas, $modulos_grupos);

	$cel_nome = 'menu-item'; $cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'icon'; $cel[$cel_nome] = modelo_tag_val($cel['menu-item'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $cel['menu-item'] = modelo_tag_in($cel['menu-item'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'icon-2'; $cel[$cel_nome] = modelo_tag_val($cel['menu-item'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $cel['menu-item'] = modelo_tag_in($cel['menu-item'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'card'; $cel[$cel_nome] = modelo_tag_val($cel['menu-item'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $cel['menu-item'] = modelo_tag_in($cel['menu-item'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	
	
	// ===== Verifica se o usuário é admin do host para mostrar no menu o Host Configurações ou não.
	
	$host_verificacao = gestor_sessao_variavel('host-verificacao-'.$_GESTOR['usuario-id']);
	
	$privilegios_admin = false;
	if(isset($host_verificacao['privilegios_admin'])){
		$privilegios_admin = true;
	}
	
	// ===== Verificar se o usuário faz parte de um host. Se sim, baixar os plugins do host.
	
	if(isset($_GESTOR['host-id'])){
		$hosts_plugins = banco_select(Array(
			'tabela' => 'hosts_plugins',
			'campos' => Array(
				'plugin',
				'habilitado',
			),
			'extra' => 
				"WHERE id_hosts='".$_GESTOR['host-id']."'"
		));
	}
	
	if($modulos_grupos)
	foreach($modulos_grupos as $mg){
		$found_grup = false;
        
		if($modulos)
		foreach($modulos as $modulo){
			if((function_exists('demo_ativo') && demo_ativo()) && !demo_modulo_permitido($modulo['id'], $modulo['plugin'] ?? null)) continue;
			if($mg['id'] == $modulo['modulo_grupo_id']){
				$modulo_perfil = false;
				
				if($usuarios_perfis_modulos)
				foreach($usuarios_perfis_modulos as $upm){
					if($upm['modulo'] == $modulo['id']){
						$modulo_perfil = true;
						break;
					}
				}
				
				if($modulo['id'] == 'dashboard' || !$modulo_perfil){
					continue;
				}
				
				// ===== Verificar se o usuário faz parte de um host. Se sim, verificar os plugins do usuario e ver se esse faz parte de um plugin habilitado.
				
				if(isset($_GESTOR['host-id'])){
					if($modulo['plugin']){
						$habilitado = false;
						
						if($hosts_plugins)
						foreach($hosts_plugins as $hosts_plugin){
							if(
								$hosts_plugin['plugin'] == $modulo['plugin'] &&
								$hosts_plugin['habilitado']
							){
								$habilitado = true;
							}
						}
						
						if(!$habilitado){
							continue;
						}
					}
				}
				
				// ===== Se for o host configurações e não tiver privilégio, não mostrar no menu.
				
				if($modulo['id'] == 'host-configuracao' && !$privilegios_admin && isset($_GESTOR['host-id'])){
					continue;
				}
				
				if(!$found_grup){
					$grupo_pagina = $cel['menu-item'];
				}
				
				$cel_nome = 'card';
				$cel_aux = $cel[$cel_nome];
				
				$cel_aux = modelo_var_troca($cel_aux,"#nome#",gestor_texto_html($modulo['nome']));
				
				if($modulo['icone2']){
					$cel_nome_icon = 'icon-2';
					$cel_icon = $cel[$cel_nome_icon];
					
					$cel_icon = modelo_var_troca($cel_icon,"#icon-2#",gestor_texto_html($modulo['icone2'] ? $modulo['icone2'] : 'question circle outline'));
				} else {
					$cel_nome_icon = 'icon';
					$cel_icon = $cel[$cel_nome_icon];
				}
				
				$cel_icon = modelo_var_troca($cel_icon,"#icon#",gestor_texto_html($modulo['icone'] ? $modulo['icone'] : 'question circle outline'));
				
				$cel_aux = modelo_var_troca($cel_aux,"<!-- icon -->",$cel_icon);
				
				// ===== Se existe a página padrão, senão o link será para a raiz.
				
				$pagina_found = false;
				
				if($paginas)
				foreach($paginas as $pagina){
					if($modulo['id'] == $pagina['modulo']){
						$cel_aux = modelo_var_troca_tudo($cel_aux,"#link#",gestor_texto_html($_GESTOR['url-raiz'].$pagina['caminho']));
						$pagina_found = true;
						break;
					}
				}
				
				if(!$pagina_found){
					$cel_aux = modelo_var_troca_tudo($cel_aux,"#link#",gestor_texto_html($_GESTOR['url-raiz'].'dashboard/'));
				}
				
				// ===== Adicionar ao grupo da página.
				
				$grupo_pagina = modelo_var_in($grupo_pagina,'<!-- '.$cel_nome.' -->',$cel_aux);
				$found_grup = true;
			}
		}
		
		if($found_grup){
			$cel_nome = 'card';
			$grupo_pagina = modelo_var_troca($grupo_pagina,'<!-- '.$cel_nome.' -->','');
			
			$grupo_pagina = modelo_var_troca($grupo_pagina,"#grupo#",gestor_texto_html($mg['nome']));
			
			$cel_nome = 'menu-item';
			$_GESTOR['pagina'] = modelo_var_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->',$grupo_pagina);
		}
	}
	
	$cel_nome = 'menu-item';
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'<!-- '.$cel_nome.' -->','');
}

/**
 * Gera o dashboard site toolbar.
 */
function dashboard_site_toolbar(){
	global $_GESTOR;

	// A toolbar combina página, layout e quatro componentes dinâmicos. Seu
	// sidecar já é um bundle completo e substitui os sidecars isolados para
	// preservar a ordem canônica das utilities Tailwind.
	$_GESTOR['tailwind-page-bundle'] = true;

	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

	// ===== Contexto da página hospedeira (passado pela injeção via query string).

	$page_id = (isset($_REQUEST['page_id']) ? trim($_REQUEST['page_id']) : '');
	$publisher_id = (isset($_REQUEST['publisher_id']) ? trim($_REQUEST['publisher_id']) : '');

	// ===== Edição avançada (req-097 item 5): DOIS destinos independentes, em vez de um link que
	//       mudava de módulo conforme a origem da página.
	//       - "Editar Avançado" → SEMPRE `admin-paginas` (a página crua, disponível para qualquer página);
	//       - "Editar Publicação Avançado" → `publisher-pages`, exibido SÓ quando a página vem de uma
	//         publicação (precisa do `publisher_id`, o id da publicação vinculada, distinto do id da
	//         página, lido por publisher_pages_publisher em $_REQUEST['publisher_id']).

	$ehPublisher = ($page_id !== '' && $publisher_id !== '');

	if($page_id !== ''){
		$advanced_edit_url = $_GESTOR['url-raiz'].'admin-paginas/editar/?id='.rawurlencode($page_id);
	} else {
		$advanced_edit_url = $_GESTOR['url-raiz'].'admin-paginas/';
	}

	$publisher_advanced_edit_url = $ehPublisher
		? $_GESTOR['url-raiz'].'publisher-pages/editar/?id='.rawurlencode($page_id)
			.'&publisher_id='.rawurlencode($publisher_id)
		: $_GESTOR['url-raiz'].'publisher-pages/';

	// modelo_var_troca_tudo: o mesmo URL alimenta o botão "Editar no Painel" (href) e o
	// "Editar Página" (data-edit-url).
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#advanced_edit_url#',gestor_texto_html($advanced_edit_url));
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#publisher_advanced_edit_url#',gestor_texto_html($publisher_advanced_edit_url));

	// O link da publicação só existe no menu quando há publicação vinculada.
	if($ehPublisher){
		$_GESTOR['pagina'] = str_replace(
			Array('<!-- dropdown-page-publisher < -->', '<!-- dropdown-page-publisher > -->'),
			'',
			$_GESTOR['pagina']
		);
	} else {
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- dropdown-page-publisher < -->', '<!-- dropdown-page-publisher > -->');
	}

	// ===== Dropdown "Página" (BATCH-081 §3): título, "Criar Nova" e "Clonar" dinâmicos.
	//       Publisher (tem publisher_id) → módulo publisher-pages; caso contrário admin-paginas.

	$moduloPaginas = $ehPublisher ? 'publisher-pages' : 'admin-paginas';

	$new_page_url = $_GESTOR['url-raiz'].$moduloPaginas.'/adicionar/';

	if($page_id !== ''){
		$clone_page_url = $_GESTOR['url-raiz'].$moduloPaginas.'/clonar/?id='.rawurlencode($page_id);
		if($ehPublisher){ $clone_page_url .= '&publisher_id='.rawurlencode($publisher_id); }
	} else {
		$clone_page_url = $_GESTOR['url-raiz'].$moduloPaginas.'/';
	}

	// Título da página atual (paginas.nome). Fallback para o próprio id se não encontrada.
	$page_title = $page_id;
	$pagina_atual = null;
	if($page_id !== ''){
		$pagina_atual = banco_select(Array(
			'unico' => true,
			'tabela' => 'paginas',
			'campos' => Array('nome', 'id_usuarios', 'publisher_id'),
			'extra' => "WHERE id='".banco_escape_field($page_id)."' AND language='".$_GESTOR['linguagem-codigo']."' AND status!='D'",
		));
		if($pagina_atual && isset($pagina_atual['nome']) && $pagina_atual['nome'] !== ''){
			$page_title = $pagina_atual['nome'];
		}
	}

	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#new_page_url#',gestor_texto_html($new_page_url));
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#clone_page_url#',gestor_texto_html($clone_page_url));
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#page_title#',gestor_texto_html($page_title));

	// Usuários sem autorização sobre a página atual não devem receber controles de edição.
	// O menu de módulos e o dropdown do usuário permanecem disponíveis para navegação.
	if($pagina_atual && !dashboard_site_toolbar_verificar_permissao_pagina($pagina_atual)){
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- dropdown-page < -->', '<!-- dropdown-page > -->');
	} else {
		$_GESTOR['pagina'] = str_replace(
			Array('<!-- dropdown-page < -->', '<!-- dropdown-page > -->'),
			'',
			$_GESTOR['pagina']
		);
	}

	// page_id da página hospedeira — o frontend usa nos endpoints site-toolbar-render/save.
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#page_id#',gestor_texto_html($page_id));

	// ===== REQ-416: tema escuro do editor. A marca liga as cores `--c2f-tb-*` do template (menus) e, por elas, os
	//       painéis de dashboard.toolbar.js. Com o recurso desligado ou tema claro, a barra sai igual.

	if(dashboard_site_toolbar_escura()){
		$_GESTOR['pagina'] = str_replace('<div id="c2f-toolbar-root"', '<div id="c2f-toolbar-root" data-c2f-tb-esquema="dark"', $_GESTOR['pagina']);
	}

	// ===== Menu de módulos do painel.

	dashboard_site_toolbar_menu();

	// ===== REQ-364: avatar do usuário no botão e no cabeçalho do dropdown de usuário (contrato de
	//       gestor_usuario(): avatar_url/avatar_origem). Sem foto nem Gravatar, fica o ícone SVG.

	$usuario = gestor_usuario();
	$_GESTOR['pagina'] = gestor_usuario_avatar_html_aplicar($_GESTOR['pagina'], 'usuario-avatar', Array(
		'url' => $usuario['avatar_url'] ?? null,
		'origem' => $usuario['avatar_origem'] ?? 'nenhum',
	));

	// ===== Script da própria barra (BATCH-077): antes embutido num <script> no template,
	//       agora injetado como arquivo estático (`dashboard.iframe-toolbar.js`). O hífen em
	//       `iframe-toolbar` casa a regex do roteador `arquivo-estatico.php` (URL
	//       `dashboard/iframe-toolbar.js` → físico `dashboard.iframe-toolbar.js`).

	gestor_pagina_javascript_incluir(Array('tipo' => 'iframe-toolbar', 'modulo_id' => $_GESTOR['modulo-id'], 'versao' => $modulo['versao']));
}

/**
 * REQ-416: a aparência em uso pelo editor é escura? Vale o último `color-scheme` da regra de escopo do tema, do Core ou de
 * projeto, e só `dark` ou `only dark`. Regra condicional não conta; `@media screen` puro, como no Escuro do Core, conta.
 * Com a flag desligada não há consulta.
 */
function dashboard_site_toolbar_escura(){
	$estado = aparencia_estado();
	if($estado === null) return false;

	// Sem comentários, e com as chaves de dentro das strings trocadas: as que sobram são só as dos blocos.
	$css = preg_replace_callback('~/\*.*?\*/|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'~s', static function($m){
		return $m[0][0] === '/' ? '' : strtr($m[0], '{}', '()');
	}, (string)(aparencia_catalogo()[$estado['atual']]['css'] ?? ''));
	$css = preg_replace('/@(?!media\s+screen\s*\{|layer\b)[^{};]*(\{(?:[^{}]++|(?1))*+\})/i', '', $css);

	$esquema = '';
	preg_match_all('/([^{};]+)\{([^{}]*)\}/', $css, $regras, PREG_SET_ORDER);
	foreach($regras as $regra){
		if(!preg_match_all('/(?:^|;)\s*color-scheme\s*:([^;]*)/i', $regra[2], $valores)) continue;
		foreach(explode(',', $regra[1]) as $seletor){
			if(aparencia_css_seletor_no_escopo($seletor, $estado['atual'], true)) $esquema = trim(end($valores[1]));
		}
	}
	return preg_match('/^(?:only\s+)?dark$/iD', $esquema) === 1;
}

/**
 * Gera o menu do dashboard site toolbar.
 *
 * Dropdown Tailwind (base: menus-dropdown) com os módulos que o perfil do
 * usuário logado pode acessar, cada um linkando para a página raiz do módulo
 * no painel (target="_parent" para sair do iframe).
 */
function dashboard_site_toolbar_menu(){
	global $_GESTOR;

	$lang = $_GESTOR['linguagem-codigo'];
	$labels = Array(
		'modules' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'toolbar-modules-label')),
		'empty' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'toolbar-modules-empty-label')),
		'filter' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'toolbar-modules-filter-placeholder')),
		'others' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'toolbar-modules-others-label')),
	);

	// Estrutura visual mantida nos recursos; o PHP fornece somente dados e ordem.
	$componentIds = Array(
		'dashboard-site-toolbar-menu',
		'dashboard-site-toolbar-menu-item',
		'dashboard-site-toolbar-menu-group',
		'dashboard-site-toolbar-menu-empty',
	);
	$components = Array();
	foreach($componentIds as $componentId){
		$components[$componentId] = gestor_componente(Array(
			'id' => $componentId,
			'modulo' => 'dashboard',
			'linguagem' => $lang,
		));
	}
	$render = static function($componentId, $values = Array()) use ($components){
		$html = (isset($components[$componentId]) ? $components[$componentId] : '');
		foreach($values as $key => $value){
			$html = modelo_var_troca_tudo($html, '#'.$key.'#', (string)$value);
		}
		return $html;
	};

	// ===== Perfil do usuário logado.

	$usuario = gestor_usuario();

	$usuarios_perfis = banco_select(Array(
		'unico' => true,
		'tabela' => 'usuarios_perfis',
		'campos' => Array('id'),
		'extra' => "WHERE id_usuarios_perfis='".$usuario['id_usuarios_perfis']."'",
	));

	$perfil = ($usuarios_perfis ? $usuarios_perfis['id'] : '');

	// ===== Módulos que o perfil pode acessar.

	$perfil_modulos = array();

	if($perfil !== ''){
		$upm = banco_select_name(
			banco_campos_virgulas(Array('modulo')),
			"usuarios_perfis_modulos",
			"WHERE perfil='".$perfil."'".gestor_perfil_permissao_sql($usuario)
		);

		if($upm)foreach($upm as $m) $perfil_modulos[$m['modulo']] = true;
	}

	// ===== Link padrão de cada módulo (página raiz).

	$paginas = banco_select_name(
		banco_campos_virgulas(Array('modulo','caminho')),
		"paginas",
		"WHERE raiz IS NOT NULL AND language='".$lang."' AND status='A'"
	);

	$modulo_link = array();

	if($paginas)foreach($paginas as $p){
		if($p['modulo'] !== '' && !isset($modulo_link[$p['modulo']])){
			$modulo_link[$p['modulo']] = $_GESTOR['url-raiz'].$p['caminho'];
		}
	}

	// ===== Módulos ativos (id, nome, grupo), ordenados por nome.

	$modulos = banco_select_name(
		banco_campos_virgulas(Array('id','nome','modulo_grupo_id')),
		"modulos",
		"WHERE language='".$lang."' AND status='A' ORDER BY nome ASC"
	);

	// ===== Grupos/categorias de módulos (mesma fonte de gestor_pagina_menu), ordenados.

	$modulos_grupos = banco_select(Array(
		'tabela' => 'modulos_grupos',
		'campos' => Array('id','nome','ordemMenu'),
		'extra' => "WHERE language='".$lang."' ORDER BY ordemMenu ASC, nome ASC",
	));

	// ===== Agrupar os itens permitidos por categoria (item 6).

	$grupos_itens = Array(); // grupo_id => HTML dos <li> de módulo daquele grupo.

	if($modulos)foreach($modulos as $m){
		if($m['id'] == 'dashboard') continue;
		if(!isset($perfil_modulos[$m['id']])) continue;

		$link = (isset($modulo_link[$m['id']]) ? $modulo_link[$m['id']] : $_GESTOR['url-raiz'].'dashboard/');
		$link = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$nome = gestor_texto_html($m['nome']);
		$gid = (existe($m['modulo_grupo_id']) ? $m['modulo_grupo_id'] : '');

		$item = $render('dashboard-site-toolbar-menu-item', Array(
			'url' => $link,
			'name' => $nome,
		));

		$grupos_itens[$gid] = (isset($grupos_itens[$gid]) ? $grupos_itens[$gid] : '').$item;
	}

	// ===== Montar itens agrupados (grupos na ordem de modulos_grupos; depois os sem grupo).

	$cabecalho = function($nomeGrupo, $gid) use ($render){
		return $render('dashboard-site-toolbar-menu-group', Array(
			'group-id' => gestor_texto_html($gid),
			'group-name' => gestor_texto_html($nomeGrupo),
		));
	};

	$itens = '';
	$renderizados = Array();

	if($modulos_grupos)foreach($modulos_grupos as $g){
		if(isset($grupos_itens[$g['id']])){
			$itens .= $cabecalho($g['nome'], $g['id']).$grupos_itens[$g['id']];
			$renderizados[$g['id']] = true;
		}
	}

	$semGrupo = '';
	foreach($grupos_itens as $gid => $html){
		if(isset($renderizados[$gid])) continue;
		$semGrupo .= $html;
	}
	if($semGrupo !== ''){
		$itens .= $cabecalho($labels['others'], '_sem-grupo').$semGrupo;
	}

	if($itens === ''){
		$itens = $render('dashboard-site-toolbar-menu-empty', Array('label' => $labels['empty']));
	}

	$menu = $render('dashboard-site-toolbar-menu', Array(
		'label' => htmlspecialchars($labels['modules'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
		'filter-placeholder' => htmlspecialchars($labels['filter'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
		'items' => $itens,
	));

	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],'<!-- menu -->',$menu);
}

/**
 * Ponto de extensão de permissão da Editbar (req-082 §4).
 *
 * O CORE não conhece regras de isolamento multi-usuário — elas são específicas de cada projeto.
 * Este helper apenas EXPÕE um ponto de extensão: o filtro `dashboard` / `site-toolbar.permissao-pagina`,
 * com default `true` (o core não restringe). Projetos (ex.: Conn2Flow Site) registram um handler
 * desse filtro em `project/hooks/hooks.json` que recebe o registro da página (`$pagina`, com
 * `id_usuarios`/`publisher_id`) e retorna `false` para bloquear usuários restritos. Sem a biblioteca
 * de hooks carregada, o default permissivo prevalece.
 *
 * @param array $pagina Registro da página (inclui `id_usuarios` e `publisher_id`).
 * @return bool True se pode operar; false caso contrário.
 */
function dashboard_site_toolbar_verificar_permissao_pagina($pagina){
	if(!function_exists('hook_apply_filters')) return true;
	return (bool) hook_apply_filters('dashboard', 'site-toolbar.permissao-pagina', true, $pagina);
}

/**
 * AJAX — Salva o conteúdo editado da página (Dashboard Site Toolbar / Meta 3).
 *
 * Recebe o HTML ORIGINAL já reconstruído pelo editor (as caixas de destaque de
 * variável/widget foram revertidas no cliente para os marcadores `@[[var]]@` /
 * `<!-- widgets#... -->`), preservando o dinamismo. Persiste em `paginas` apenas os
 * campos de conteúdo enviados. Exige permissão de edição de páginas.
 */
function dashboard_ajax_site_toolbar_save(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para editar páginas.');
		return;
	}

	$page_id = isset($_REQUEST['page_id']) ? trim($_REQUEST['page_id']) : '';

	if($page_id === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não informada.');
		return;
	}

	$language = $_GESTOR['linguagem-codigo'];

	// ===== Estado atual da página (para backup do valor antigo + histórico).

	$pagina = banco_select(Array(
		'unico' => true,
		'tabela' => 'paginas',
		'campos' => Array('id_paginas','versao','publisher_id','id_usuarios','html','css','css_compiled','html_extra_head'),
		'extra' =>
			"WHERE id='".banco_escape_field($page_id)."'"
			." AND language='".$language."'"
			." AND status!='D'",
	));

	if(!$pagina){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não encontrada.');
		return;
	}

	// Isolamento multi-usuário (req-082 §4): usuário restrito só salva a própria página.
	if(!dashboard_site_toolbar_verificar_permissao_pagina($pagina)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para editar esta página.');
		return;
	}

	// ===== Grava os campos de conteúdo que MUDARAM; guarda o valor antigo p/ backup.

	$campos = Array('html','css','css_compiled','html_extra_head');
	$backups = Array();
	$algum = false;

	foreach($campos as $campo){
		if(isset($_REQUEST[$campo])){
			$novo = (string)$_REQUEST[$campo];
			$antigo = isset($pagina[$campo]) ? (string)$pagina[$campo] : '';
			if($novo !== $antigo){
				banco_update_campo($campo, $novo);
				if($antigo !== '') $backups[] = Array('campo' => $campo, 'valor' => $antigo);
				$algum = true;
			}
		}
	}

	// ===== Persiste o conteúdo da página (se algum campo mudou) + backup/histórico.

	if($algum){
		$novaVersao = (int)$pagina['versao'] + 1;
		banco_update_campo('user_modified', '1', true);
		banco_update_campo('versao', (string)$novaVersao, true);
		banco_update_campo('data_modificacao', 'NOW()', true);

		banco_update_executar('paginas',
			"WHERE id='".banco_escape_field($page_id)."'"
			." AND language='".$language."'"
		);

		// Módulo dono da página (o backup/histórico aparece no CRUD correto).
		$ownerModule = (existe($pagina['publisher_id']) ? 'publisher-pages' : 'admin-paginas');

		gestor_incluir_biblioteca('interface');

		foreach($backups as $backup){
			interface_backup_campo_incluir(Array(
				'id_numerico' => $pagina['id_paginas'],
				'versao' => $novaVersao,
				'campo' => $backup['campo'],
				'valor' => $backup['valor'],
				'modulo' => $ownerModule,
			));
		}

		// id_numerico_manual é OBRIGATÓRIO aqui: sem ele, interface_historico_incluir resolve o
		// id numérico via interface_modulo_variavel_valor(), que exige `$_GESTOR['modulo-registro-id']`
		// (contexto do CRUD admin). No AJAX do site toolbar esse id não existe → a função dispara
		// gestor_redirecionar_raiz() (302 → /dashboard/), quebrando o save. Passamos o id conhecido.
		interface_historico_incluir(Array(
			'id' => $page_id,
			'id_numerico_manual' => $pagina['id_paginas'],
			'modulo_id' => $ownerModule,
			'tabela' => Array(
				'nome' => 'paginas',
				'id_numerico' => 'id_paginas',
				'versao' => 'versao',
			),
			'alteracoes' => Array(
				Array('campo' => 'form-html-label'),
			),
		));
	}

	// ===== Persiste o LAYOUT (se enviado e efetivamente mudou) — ponto 4.

	$layoutSalvo = false;
	if(isset($_REQUEST['layout_html']) && isset($_REQUEST['layout_id'])){
		$layoutSalvo = dashboard_site_toolbar_salvar_layout($_REQUEST['layout_id'], $_REQUEST['layout_html'], $language);
	}

	if(!$algum && !$layoutSalvo){
		$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'message' => 'Sem alterações.');
		return;
	}

	// ===== req-112: a Editbar é a TERCEIRA superfície que grava a página (além de admin-paginas e
	//       publisher-pages) e a única que não sincronizava o sitemap. Ela não toca no `caminho` nem
	//       nos metadados — só no conteúdo —, mas atualiza `data_modificacao`, e sem esta chamada o
	//       `<lastmod>` do XML ficava defasado justamente na superfície de edição mais usada.

	if($algum){
		gestor_incluir_biblioteca('sitemap');

		if(function_exists('sitemap_sincronizar_por_id')){
			try {
				sitemap_sincronizar_por_id($page_id);
			} catch (Throwable $e) {
				// Artefato derivado: falha aqui não pode derrubar o salvamento do conteúdo.
				if(function_exists('log_disco')) log_disco('Falha ao sincronizar o sitemap (editbar): '.$e->getMessage(), 'sitemap');
			}
		}
	}

	$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'message' => 'Salvo.');
}

/**
 * Helper — envolve um conteúdo dinâmico (variável/widget) numa caixa de destaque protegida,
 * guardando o marcador ORIGINAL em base64 (`data-c2f-marker`) para reconstrução determinística.
 */
function dashboard_site_toolbar_box($marker, $rendered, $tipo){
	$b64 = base64_encode($marker);
	$tag = ($tipo === 'widget') ? 'div' : 'span';
	return '<'.$tag.' class="c2f-dyn-box c2f-'.$tipo.'-box" data-c2f-marker="'.$b64.'" contenteditable="false">'.$rendered.'</'.$tag.'>';
}

/**
 * Helper — renderiza um widget pela assinatura (`modulo->func({json})`) em modo page-load.
 */
function dashboard_site_toolbar_render_widget($signature){
	global $_GESTOR;

	$sig = trim((string)$signature);
	if($sig === '' || !preg_match('/^[a-zA-Z0-9_\-]+->[a-zA-Z0-9_\-]+\(.*\)$/', $sig)){
		return '';
	}

	$ajaxAnterior = isset($_GESTOR['ajax']) ? $_GESTOR['ajax'] : false;
	$_GESTOR['ajax'] = false;
	$out = widgets_get(Array('id' => $sig));
	$_GESTOR['ajax'] = $ajaxAnterior;

	return (string)$out;
}

/**
 * Helper — renderiza os widgets (forma wrapper por comentário e forma inline `@[[widgets#...]]@`)
 * mantendo-os embrulhados nos MARCADORES DE COMENTÁRIO vivos
 * `<!-- widgets#SIG < -->{render}<!-- widgets#SIG > -->` (req-082 §3).
 *
 * Esse é o mesmo formato que a página viva expõe no modo de edição (ver `gestor_pagina_widgets`),
 * então o `mapTree` do frontend delimita e re-anota cada widget pela fronteira exata dos comentários
 * — em vez da antiga div `.c2f-widget-box`, que ficava "morta" (não interativa) ao restaurar backups.
 */
function dashboard_site_toolbar_boxes_widgets($html){
	// Forma wrapper: <!-- widgets#SIG < --> ... <!-- widgets#SIG > -->
	$html = preg_replace_callback(
		'/<!--\s*widgets#(.+?)\s*<\s*-->([\s\S]*?)<!--\s*widgets#\s*\1\s*>\s*-->/i',
		function($m){
			$sig = trim($m[1]);
			$rendered = dashboard_site_toolbar_render_widget($sig);
			return '<!-- widgets#'.$sig.' < -->'.$rendered.'<!-- widgets#'.$sig.' > -->';
		},
		$html
	);

	// Forma inline: @[[widgets#SIG]]@
	$html = preg_replace_callback(
		'/@?\[\[widgets#(.+?)\]\]@?/i',
		function($m){
			$sig = trim($m[1]);
			$rendered = dashboard_site_toolbar_render_widget($sig);
			return '<!-- widgets#'.$sig.' < -->'.$rendered.'<!-- widgets#'.$sig.' > -->';
		},
		$html
	);

	return $html;
}

/**
 * Helper — resolve as variáveis `@[[id]]@` para o VALOR renderizado (texto puro), tanto em texto
 * quanto em atributos, espelhando o que a página viva expõe (req-082 §3). Diferente de
 * `dashboard_site_toolbar_boxes_variaveis`, NÃO cria caixas `.c2f-var-box` — assim, no fluxo de
 * restauração de backup, o `mapTree` do frontend re-anota as variáveis a partir do HTML cru (`raw`),
 * exatamente como faz na carga inicial (`site-toolbar-render`). Marcadores desconhecidos ficam literais.
 */
function dashboard_site_toolbar_resolver_variaveis($html){
	global $_GESTOR;

	$open = $_GESTOR['variavel-global']['open'];
	$close = $_GESTOR['variavel-global']['close'];
	$varPattern = '/'.preg_quote($open,'/').'(.+?)'.preg_quote($close,'/').'/';

	return preg_replace_callback($varPattern, function($m){
		$val = dashboard_site_toolbar_resolver_var(trim($m[1]));
		return ($val === null) ? $m[0] : $val;
	}, $html);
}

/**
 * Helper — resolve o valor renderizado de uma variável `@[[id]]@`. Retorna null quando
 * desconhecida (nesse caso o marcador é mantido literal).
 */
function dashboard_site_toolbar_resolver_var($id){
	global $_GESTOR;

	// Menu do sistema (aparece no layout) — renderiza o HTML do menu numa caixa preservável.
	if($id === 'pagina#menu'){
		return (function_exists('gestor_pagina_menu') ? (string)gestor_pagina_menu() : '');
	}

	$sys = Array(
		'pagina#url-raiz' => (isset($_GESTOR['url-raiz']) ? $_GESTOR['url-raiz'] : ''),
		'pagina#url-full-http' => (isset($_GESTOR['url-full-http']) ? $_GESTOR['url-full-http'] : ''),
		'gestor#versao' => (isset($_GESTOR['versao']) ? $_GESTOR['versao'] : ''),
	);

	if(array_key_exists($id, $sys)) return (string)$sys[$id];

	$valor = gestor_variaveis_globais(Array('id' => $id, 'editor' => true));
	if(isset($valor) && $valor !== false){
		return (string)(existe($valor) ? $valor : '');
	}

	return null;
}

/**
 * Helper — troca as variáveis `@[[id]]@`: em texto vira caixa de destaque (valor renderizado +
 * marcador guardado); dentro de tags (atributos) resolve para o valor, para o visual ficar
 * correto (caso raro; não é caixa).
 */
function dashboard_site_toolbar_boxes_variaveis($html, $preservar_atributos = false){
	global $_GESTOR;

	$open = $_GESTOR['variavel-global']['open'];
	$close = $_GESTOR['variavel-global']['close'];
	$varPattern = '/'.preg_quote($open,'/').'(.+?)'.preg_quote($close,'/').'/';

	$parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
	$out = '';

	foreach($parts as $i => $part){
		if(($i % 2) === 1){
			// Segmento de TAG (atributos). No modo LAYOUT preservamos as variáveis literais
			// (`@[[pagina#url-raiz]]@` etc. aparecem em href/src e NÃO podem ser queimadas no save,
			// pois o layout é compartilhado). No modo conteúdo, resolvemos para o valor (visual).
			if($preservar_atributos){
				$out .= $part;
			} else {
				$out .= preg_replace_callback($varPattern, function($m){
					$val = dashboard_site_toolbar_resolver_var(trim($m[1]));
					return ($val === null) ? $m[0] : $val;
				}, $part);
			}
		} else {
			// Segmento de TEXTO: cada variável vira caixa de destaque.
			$out .= preg_replace_callback($varPattern, function($m){
				$id = trim($m[1]);
				$val = dashboard_site_toolbar_resolver_var($id);
				if($val === null) return $m[0];
				return dashboard_site_toolbar_box($m[0], htmlspecialchars($val, ENT_QUOTES, 'UTF-8'), 'var');
			}, $part);
		}
	}

	return $out;
}

/**
 * AJAX — Renderiza o conteúdo ORIGINAL da página com caixas de destaque nas variáveis/widgets,
 * para o editor visual in-place da toolbar (Meta 3). Visual idêntico ao da página live; as caixas
 * guardam o marcador original para o save reconstruir sem queimar o dinamismo.
 */
function dashboard_ajax_site_toolbar_render(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para editar páginas.');
		return;
	}

	$page_id = isset($_REQUEST['page_id']) ? trim($_REQUEST['page_id']) : '';
	if($page_id === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não informada.');
		return;
	}

	$language = $_GESTOR['linguagem-codigo'];

	// req-117: o painel de Código e a injeção do Tailwind Browser precisam das outras camadas de
	// conteúdo da página (CSS autoral, CSS compilado, extra head) e do framework CSS em vigor.
	$pagina = banco_select(Array(
		'unico' => true,
		'tabela' => 'paginas',
		'campos' => Array('html','css','css_compiled','html_extra_head','framework_css','layout_id','id_usuarios','publisher_id'),
		'extra' =>
			"WHERE id='".banco_escape_field($page_id)."'"
			." AND language='".$language."'"
			." AND status!='D'",
	));

	if(!$pagina){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não encontrada.');
		return;
	}

	// Isolamento multi-usuário (req-082 §4): usuário restrito só carrega o editor da própria página.
	if(!dashboard_site_toolbar_verificar_permissao_pagina($pagina)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para editar esta página.');
		return;
	}

	gestor_incluir_biblioteca('widgets');

	$open = $_GESTOR['variavel-global']['open'];
	$close = $_GESTOR['variavel-global']['close'];

	$corpoMarker = $open.'pagina#corpo'.$close;

	// ===== Conteúdo da página (paginas.html) com caixas → embrulhado em #c2f-page-content.
	//       (Fluxo legado do motor de caixas — mantido para retrocompatibilidade/backups.)

	$contentHtml = (string)$pagina['html'];
	$contentHtml = dashboard_site_toolbar_boxes_widgets($contentHtml);
	$contentHtml = dashboard_site_toolbar_boxes_variaveis($contentHtml);
	$contentWrapper = '<div id="c2f-page-content" data-c2f-content>'.$contentHtml.'</div>';

	// ===== HTML CRU (BATCH-077): o motor novo preserva o DOM VIVO e faz o mapeamento de
	//       variáveis/widgets no frontend comparando o vivo com este HTML original (com os
	//       marcadores `@[[var]]@`/`<!-- widgets#... -->` intactos), guardado num container
	//       oculto `#paginaHTMLAntesEdicao`. Nada de caixas aqui — o cru é a referência.

	$contentRaw = (string)$pagina['html'];

	// ===== Layout (layouts.html do BANCO) — só o body-inner é editável (o <head> não).

	$layoutId = isset($pagina['layout_id']) ? (string)$pagina['layout_id'] : '';
	$layoutHtmlOut = '';
	$layoutRaw = '';

	if($layoutId !== ''){
		$layout = banco_select(Array(
			'unico' => true,
			'tabela' => 'layouts',
			'campos' => Array('html'),
			'extra' =>
				"WHERE id='".banco_escape_field($layoutId)."'"
				." AND language='".$language."'"
				." AND status!='D'",
		));

		if($layout && existe($layout['html'])){
			$layoutHtml = (string)$layout['html'];

			// Extrai o body-inner (só o corpo do layout é editável).
			if(preg_match('/<body\b[^>]*>([\s\S]*?)<\/body>/i', $layoutHtml, $mBody)){
				$bodyInner = $mBody[1];
			} else {
				$bodyInner = $layoutHtml;
			}

			// ----- Fluxo legado (caixas), preservado.
			$bodyInnerBoxes = dashboard_site_toolbar_boxes_widgets($bodyInner);
			$bodyInnerBoxes = dashboard_site_toolbar_boxes_variaveis($bodyInnerBoxes, true);
			if(strpos($bodyInnerBoxes, $corpoMarker) !== false){
				$layoutHtmlOut = str_replace($corpoMarker, $contentWrapper, $bodyInnerBoxes);
			} else {
				$layoutHtmlOut = $bodyInnerBoxes.$contentWrapper;
			}

			// ----- Fluxo novo (cru): body-inner do layout SEM tocar; o slot `@[[pagina#corpo]]@`
			//        recebe o conteúdo cru embrulhado num marcador `#c2f-raw-content`, espelhando
			//        a estrutura viva (`#c2f-layout-root` contendo `#c2f-page-content`).
			$rawContentSlot = '<div id="c2f-raw-content" data-c2f-raw-content>'.$contentRaw.'</div>';
			if(strpos($bodyInner, $corpoMarker) !== false){
				$layoutRaw = str_replace($corpoMarker, $rawContentSlot, $bodyInner);
			} else {
				$layoutRaw = $bodyInner.$rawContentSlot;
			}
		}
	}

	// Fallback: sem layout → edita só o conteúdo.
	if($layoutHtmlOut === ''){
		$layoutHtmlOut = $contentWrapper;
	}

	// ===== req-117: contrato do Tailwind Browser + camadas de código da página.
	//
	//       O contrato viaja NESTE endpoint, e não na página pública, de propósito: ele só é
	//       necessário quando o usuário entra em edição. Embutir o `@theme static` em toda visita
	//       anônima custaria alguns KB por pageview sem nenhum uso.

	gestor_incluir_biblioteca('html-editor');

	$frameworkCss = isset($pagina['framework_css']) ? (string)$pagina['framework_css'] : '';
	$tailwindContract = '';
	$tailwindVersion = '';

	if($frameworkCss === 'tailwindcss'){
		$tailwindContract = function_exists('html_editor_tailwind_browser_contract') ? html_editor_tailwind_browser_contract() : '';
		$tailwindVersion = function_exists('html_editor_tailwind_browser_version') ? html_editor_tailwind_browser_version() : '4.3.0';
	}

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => Array(
			'page_id' => $page_id,
			'layout_id' => $layoutId,
			// Motor novo (BATCH-077): HTML cru para o mapeamento in-place no DOM vivo.
			'content_raw' => $contentRaw,
			'layout_raw' => $layoutRaw,
			// Motor legado (caixas): mantido para retrocompatibilidade.
			'layout_html' => $layoutHtmlOut,
			'html' => $contentHtml,
			// req-117: camadas de código exibidas/editadas no painel "Código" da Editbar.
			'css' => isset($pagina['css']) ? (string)$pagina['css'] : '',
			'css_compiled' => isset($pagina['css_compiled']) ? (string)$pagina['css_compiled'] : '',
			'html_extra_head' => isset($pagina['html_extra_head']) ? (string)$pagina['html_extra_head'] : '',
			'framework_css' => $frameworkCss,
			'tailwind_browser_version' => $tailwindVersion,
			'tailwind_browser_contract' => $tailwindContract,
		),
	);
}

/**
 * AJAX — Categorias de widget para o painel "+" do editor in-place. Reusa a função da lib
 * html-editor (lê a tabela global `widgets`). Exige permissão de edição de páginas.
 */
function dashboard_ajax_site_toolbar_widget_types(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('html-editor');

	if(function_exists('html_editor_ajax_widget_types')){
		html_editor_ajax_widget_types();
	} else {
		$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => Array());
	}
}

/**
 * AJAX — Itens de widget para o painel "+" in-place (BATCH-081: duas colunas / grupos).
 *
 * Aceita `params[module]` (grupo/categoria), `params[busca]` (autocomplete) e `params[pagina]`
 * (paginação "Carregar mais"). Quando `module` está vazio e há `busca`, a pesquisa é cross-grupo
 * (varre todas as tabelas de widget). O limite por página vem da opção do módulo
 * `site_toolbar.widgets_por_pagina` (padrão 10). Resposta:
 * `{status:'Ok', data:{items:[{id,nome,module}], tem_mais:bool}}`.
 *
 * O editor clássico continua usando `html_editor_ajax_widgets_list` (shape antigo, inalterado).
 */
function dashboard_ajax_site_toolbar_widgets_list(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('html-editor');

	if(!function_exists('html_editor_widgets_buscar')){
		$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => Array('items' => Array(), 'tem_mais' => false));
		return;
	}

	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	$limite_padrao = 10;
	if(isset($modulo['site_toolbar']['widgets_por_pagina'])){
		$limite_padrao = (int)$modulo['site_toolbar']['widgets_por_pagina'];
	}
	if($limite_padrao < 1) $limite_padrao = 10;

	$module = isset($_REQUEST['params']['module']) ? trim((string)$_REQUEST['params']['module']) : '';
	$busca = isset($_REQUEST['params']['busca']) ? trim((string)$_REQUEST['params']['busca']) : '';
	$pagina = isset($_REQUEST['params']['pagina']) ? (int)$_REQUEST['params']['pagina'] : 1;
	if($pagina < 1) $pagina = 1;

	$_GESTOR['ajax-json'] = html_editor_widgets_buscar(Array(
		'module' => $module,
		'busca' => $busca,
		'pagina' => $pagina,
		'limite' => $limite_padrao,
	));
}

/**
 * AJAX — Renderiza um widget pela sua assinatura para o Live Editor (req-082 §1).
 *
 * Ponte entre o motor `html-editor.js` (que posta `c2f-he:widget-render` ao inserir um widget) e o
 * backend: reusa `html_editor_ajax_widget_render()` da lib, que resolve `modulo->func({...})` em modo
 * page-load. O frontend (`dashboard.toolbar.js`) posta de volta `c2f-he:widget-rendered` com o HTML.
 * Exige permissão de edição de páginas.
 */
function dashboard_ajax_site_toolbar_widget_render(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('html-editor');

	if(function_exists('html_editor_ajax_widget_render')){
		html_editor_ajax_widget_render();
	} else {
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Renderizador de widget indisponível.');
	}
}

/**
 * Salva o body-inner editado do LAYOUT (Meta 3 / ponto 4). Substitui APENAS o corpo do
 * `layouts.html` do banco (o <head> é preservado), com salvaguardas: exige o marcador de
 * conteúdo `@[[pagina#corpo]]@` presente (senão está corrompido → não salva). Marca
 * `user_modified=1`, bump de versão, e grava backup/histórico no módulo `admin-layouts`.
 * Retorna true se salvou, false caso contrário.
 */
function dashboard_site_toolbar_salvar_layout($layout_id, $newBodyInner, $language){
	global $_GESTOR;

	$layout_id = trim((string)$layout_id);
	$newBodyInner = (string)$newBodyInner;

	if($layout_id === '' || $newBodyInner === '') return false;

	// Salvaguarda: o body-inner PRECISA conter o marcador de conteúdo, senão corromperia o layout.
	$corpoMarker = $_GESTOR['variavel-global']['open'].'pagina#corpo'.$_GESTOR['variavel-global']['close'];
	if(strpos($newBodyInner, $corpoMarker) === false) return false;

	$layout = banco_select(Array(
		'unico' => true,
		'tabela' => 'layouts',
		'campos' => Array('id_layouts','versao','html'),
		'extra' =>
			"WHERE id='".banco_escape_field($layout_id)."'"
			." AND language='".$language."'"
			." AND status!='D'",
	));

	if(!$layout) return false;

	$oldHtml = (string)$layout['html'];

	// Reconstrói o layouts.html completo, trocando SÓ o body-inner (o <head> é preservado).
	if(preg_match('/(<body\b[^>]*>)([\s\S]*?)(<\/body>)/i', $oldHtml)){
		$novoHtml = preg_replace_callback('/(<body\b[^>]*>)([\s\S]*?)(<\/body>)/i', function($m) use ($newBodyInner){
			return $m[1].$newBodyInner.$m[3];
		}, $oldHtml, 1);
	} else {
		$novoHtml = $newBodyInner;
	}

	if($novoHtml === $oldHtml) return false;

	$novaVersao = (int)$layout['versao'] + 1;
	banco_update_campo('html', $novoHtml);
	banco_update_campo('user_modified', '1', true);
	banco_update_campo('versao', (string)$novaVersao, true);
	banco_update_campo('data_modificacao', 'NOW()', true);
	banco_update_executar('layouts',
		"WHERE id='".banco_escape_field($layout_id)."'"
		." AND language='".$language."'"
	);

	gestor_incluir_biblioteca('interface');

	if($oldHtml !== ''){
		interface_backup_campo_incluir(Array(
			'id_numerico' => $layout['id_layouts'],
			'versao' => $novaVersao,
			'campo' => 'html',
			'valor' => $oldHtml,
			'modulo' => 'admin-layouts',
		));
	}

	// id_numerico_manual evita interface_modulo_variavel_valor() → gestor_redirecionar_raiz (302).
	interface_historico_incluir(Array(
		'id' => $layout_id,
		'id_numerico_manual' => $layout['id_layouts'],
		'modulo_id' => 'admin-layouts',
		'tabela' => Array('nome' => 'layouts', 'id_numerico' => 'id_layouts', 'versao' => 'versao'),
		'alteracoes' => Array(Array('campo' => 'form-html-label')),
	));

	return true;
}

/**
 * AJAX — Lista os backups do campo `html` da página atual (para o dropdown de restauração do
 * editor in-place). Reusa a tabela `backup_campos` (mesma do admin). Exige permissão.
 */
function dashboard_ajax_site_toolbar_backups(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	$page_id = isset($_REQUEST['page_id']) ? trim($_REQUEST['page_id']) : '';
	if($page_id === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não informada.');
		return;
	}

	$language = $_GESTOR['linguagem-codigo'];

	$pagina = banco_select(Array(
		'unico' => true,
		'tabela' => 'paginas',
		'campos' => Array('id_paginas','publisher_id','id_usuarios','layout_id'),
		'extra' =>
			"WHERE id='".banco_escape_field($page_id)."'"
			." AND language='".$language."'"
			." AND status!='D'",
	));

	if(!$pagina){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não encontrada.');
		return;
	}

	// Isolamento multi-usuário (req-082 §4): usuário restrito só lista backups da própria página.
	if(!dashboard_site_toolbar_verificar_permissao_pagina($pagina)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para esta página.');
		return;
	}

	$ownerModule = (existe($pagina['publisher_id']) ? 'publisher-pages' : 'admin-paginas');

	// ===== Backups da PÁGINA (campo html do módulo dono).

	$pageBackups = banco_select_name(
		banco_campos_virgulas(Array('id_backup_campos','versao','data')),
		'backup_campos',
		"WHERE id='".banco_escape_field($pagina['id_paginas'])."'"
		." AND modulo='".$ownerModule."'"
		." AND campo='html'"
		." ORDER BY data DESC"
	);

	$pageOut = Array();
	if($pageBackups){
		foreach($pageBackups as $b){
			$pageOut[] = Array('id' => $b['id_backup_campos'], 'versao' => $b['versao'], 'data' => $b['data']);
		}
	}

	// ===== Backups do LAYOUT vinculado (campo html do módulo admin-layouts, pelo id_layouts).

	$layoutOut = Array();
	$layoutId = (existe($pagina['layout_id']) ? (string)$pagina['layout_id'] : '');
	if($layoutId !== ''){
		$layout = banco_select(Array(
			'unico' => true,
			'tabela' => 'layouts',
			'campos' => Array('id_layouts'),
			'extra' =>
				"WHERE id='".banco_escape_field($layoutId)."'"
				." AND language='".$language."'"
				." AND status!='D'",
		));

		if($layout){
			$layoutBackups = banco_select_name(
				banco_campos_virgulas(Array('id_backup_campos','versao','data')),
				'backup_campos',
				"WHERE id='".banco_escape_field($layout['id_layouts'])."'"
				." AND modulo='admin-layouts'"
				." AND campo='html'"
				." ORDER BY data DESC"
			);

			if($layoutBackups){
				foreach($layoutBackups as $b){
					$layoutOut[] = Array('id' => $b['id_backup_campos'], 'versao' => $b['versao'], 'data' => $b['data']);
				}
			}
		}
	}

	$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => Array(
		'page_backups' => $pageOut,
		'layout_backups' => $layoutOut,
	));
}

/**
 * AJAX — Retorna o HTML de UM backup do campo `html` (req-082 §3). Devolve dois campos:
 *   - `html`: versão RENDERIZADA (widgets embrulhados nos marcadores de comentário + variáveis
 *     resolvidas para o valor), para injetar direto no DOM vivo;
 *   - `raw`:  HTML CRU salvo (marcadores `@[[...]]@`/`<!-- widgets#... -->` intactos), para o
 *     frontend re-rodar o `mapTree` e re-anotar widgets/variáveis (mesmo fluxo de `site-toolbar-render`).
 * Exige permissão de edição e, quando a lib multi-usuário está presente, a propriedade da página.
 */
function dashboard_ajax_site_toolbar_backup_get(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	$id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
	if($id <= 0){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Backup não informado.');
		return;
	}

	$type = isset($_REQUEST['type']) ? trim($_REQUEST['type']) : 'page';

	// Isolamento multi-usuário (req-082 §4): valida a página do contexto (dona do backup em edição).
	$page_id = isset($_REQUEST['page_id']) ? trim($_REQUEST['page_id']) : '';
	if($page_id !== ''){
		$paginaCtx = banco_select(Array(
			'unico' => true,
			'tabela' => 'paginas',
			'campos' => Array('id_usuarios','publisher_id'),
			'extra' =>
				"WHERE id='".banco_escape_field($page_id)."'"
				." AND language='".$_GESTOR['linguagem-codigo']."'"
				." AND status!='D'",
		));
		if($paginaCtx && !dashboard_site_toolbar_verificar_permissao_pagina($paginaCtx)){
			$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para esta página.');
			return;
		}
	}

	$row = banco_select(Array(
		'unico' => true,
		'tabela' => 'backup_campos',
		'campos' => Array('valor'),
		'extra' => "WHERE id_backup_campos='".$id."' AND campo='html'",
	));

	if(!$row){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Backup não encontrado.');
		return;
	}

	gestor_incluir_biblioteca('widgets');

	if($type === 'layout'){
		// Backup de LAYOUT: o valor é o `layouts.html` completo. Extrai o body-inner e injeta um SLOT
		// de conteúdo vazio (`#c2f-page-content`) no lugar de `@[[pagina#corpo]]@` — o frontend re-encaixa
		// o conteúdo vivo ali (preservando o que o usuário está editando). O `raw` mantém o body-inner
		// CRU (com o mesmo slot vazio) para o `mapTree` re-anotar as variáveis/widgets do layout.
		$open = $_GESTOR['variavel-global']['open'];
		$close = $_GESTOR['variavel-global']['close'];
		$corpoMarker = $open.'pagina#corpo'.$close;
		$slot = '<div id="c2f-page-content" data-c2f-content></div>';

		$layoutHtml = (string)$row['valor'];
		if(preg_match('/<body\b[^>]*>([\s\S]*?)<\/body>/i', $layoutHtml, $mBody)){
			$bodyInner = $mBody[1];
		} else {
			$bodyInner = $layoutHtml;
		}

		$bodyInnerRender = dashboard_site_toolbar_boxes_widgets($bodyInner);
		$bodyInnerRender = dashboard_site_toolbar_resolver_variaveis($bodyInnerRender);
		$html = (strpos($bodyInnerRender, $corpoMarker) !== false)
			? str_replace($corpoMarker, $slot, $bodyInnerRender)
			: $bodyInnerRender.$slot;

		$raw = (strpos($bodyInner, $corpoMarker) !== false)
			? str_replace($corpoMarker, $slot, $bodyInner)
			: $bodyInner.$slot;
	} else {
		$html = dashboard_site_toolbar_boxes_widgets((string)$row['valor']);
		$html = dashboard_site_toolbar_resolver_variaveis($html);
		$raw = (string)$row['valor'];
	}

	$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => Array('html' => $html, 'raw' => $raw));
}

/**
 * AJAX — Sinaliza a restauração de um backup para o próximo reload (req-082 follow-up / BATCH-085).
 *
 * Em vez de injetar o HTML do backup no cliente (que quebrava o DOM/scripts), grava uma variável de
 * sessão (`site-toolbar-backup-restore`) com o id do backup, o tipo (page/layout) e o caminho da
 * página. No reload, `gestor_site_toolbar_backup_aplicar()` (roteador) substitui o conteúdo pela
 * versão do backup e a renderiza pelo pipeline normal. Exige permissão de edição e propriedade da página.
 */
function dashboard_ajax_site_toolbar_backup_restore(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	$id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
	$type = (isset($_REQUEST['type']) && trim($_REQUEST['type']) === 'layout') ? 'layout' : 'page';
	$page_id = isset($_REQUEST['page_id']) ? trim($_REQUEST['page_id']) : '';

	if($id <= 0 || $page_id === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Backup ou página não informados.');
		return;
	}

	$language = $_GESTOR['linguagem-codigo'];

	// Resolve a página (valida propriedade multi-usuário) e captura o caminho para o roteador casar.
	$pagina = banco_select(Array(
		'unico' => true,
		'tabela' => 'paginas',
		'campos' => Array('id_usuarios','publisher_id','caminho'),
		'extra' =>
			"WHERE id='".banco_escape_field($page_id)."'"
			." AND language='".$language."'"
			." AND status!='D'",
	));

	if(!$pagina){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não encontrada.');
		return;
	}

	if(!dashboard_site_toolbar_verificar_permissao_pagina($pagina)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para esta página.');
		return;
	}

	// Sinaliza na sessão; o roteador aplica no próximo reload e devolve o backup renderizado.
	if(function_exists('gestor_sessao_variavel')){
		gestor_sessao_variavel('site-toolbar-backup-restore', Array(
			'id' => $id,
			'type' => $type,
			'caminho' => rtrim((string)$pagina['caminho'], '/').'/',
		));
	}

	$_GESTOR['ajax-json'] = Array('status' => 'Ok');
}

/**
 * AJAX — Modelos de sessão para o Live Editor (BATCH-080). Reusa a listagem paginada/busca da
 * biblioteca `html-editor` sem violar o painel clássico. Exige permissão de edição.
 */
function dashboard_ajax_site_toolbar_templates_load(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('html-editor');
	html_editor_ajax_templates_load();
}

/**
 * AJAX — Dados de inicialização do assistente de IA (prompts/modos/conexões/modelos) para o painel
 * vanilla do Live Editor. Reusa `ia_editor_dados`.
 */
function dashboard_ajax_site_toolbar_ia_init(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('ia');
	$alvo = isset($_REQUEST['params']['alvo']) ? trim($_REQUEST['params']['alvo']) : 'paginas';
	$_GESTOR['ajax-json'] = ia_editor_dados($alvo);
}

/**
 * AJAX — Texto de um prompt salvo do assistente de IA (por id+alvo). Reusa `ia_ajax_prompts`.
 */
function dashboard_ajax_site_toolbar_ia_prompt(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('ia');
	ia_ajax_prompts();
}

/**
 * AJAX — Texto (template) de um modo de IA (por id+alvo). Reusa `ia_ajax_modos`.
 */
function dashboard_ajax_site_toolbar_ia_mode(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('ia');
	ia_ajax_modos();
}

/**
 * AJAX — Processa a requisição de geração/modificação por IA (envia ao servidor e devolve
 * html/css gerados). Reusa `html_editor_ajax_ia_requests` (+ `ia_enviar_prompt`).
 */
function dashboard_ajax_site_toolbar_ia_request(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('ia');
	gestor_incluir_biblioteca('html-editor');
	html_editor_ajax_ia_requests();
}

/**
 * AJAX — Cria um prompt salvo do assistente de IA a partir do painel do Live Editor.
 * Reusa `ia_ajax_prompt_novo` (params: target/nome/prompt). Exige permissão de edição.
 */
function dashboard_ajax_site_toolbar_ia_prompt_new(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('ia');
	ia_ajax_prompt_novo();
}

/**
 * AJAX — Edita (salva o texto de) um prompt do assistente de IA no Live Editor.
 * Reusa `ia_ajax_prompt_edit` (params: target/prompt_id/prompt). Exige permissão de edição.
 */
function dashboard_ajax_site_toolbar_ia_prompt_edit(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('ia');
	ia_ajax_prompt_edit();
}

/**
 * AJAX — Deleta um prompt do assistente de IA no Live Editor.
 * Reusa `ia_ajax_prompt_del` (params: target/prompt_id). Exige permissão de edição.
 */
function dashboard_ajax_site_toolbar_ia_prompt_del(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return;
	}

	gestor_incluir_biblioteca('ia');
	ia_ajax_prompt_del();
}

function dashboard_remover_pagina_instalacao_sucesso(){
	global $_GESTOR;
	
	try {
		// ===== Verificar se existe a página de instalação-sucesso
		
		$paginas = banco_select(Array(
			'tabela' => 'paginas',
			'campos' => Array(
				'id_paginas',
				'nome',
			),
			'extra' => "WHERE caminho = 'instalacao-sucesso/' AND status = 'A'"
		));
		
		if($paginas){
			// ===== Remover a página da base de dados
			foreach($paginas as $pagina){
				banco_delete('paginas',"WHERE id_paginas = '".$pagina['id_paginas']."'");
			}
		}
		
	} catch (Exception $e) {
		// ===== Em caso de erro, não interromper o carregamento do dashboard
		// Apenas log interno se necessário
	}
}

function dashboard_pagina_inicial(){
	global $_GESTOR;

	hook_do_action($_GESTOR['modulo-id'], 'start');
	
	// ===== Remover página de instalação-sucesso se existir
	
	dashboard_remover_pagina_instalacao_sucesso();
	
	// ===== Inclusão de Componentes
	
	interface_componentes_incluir(Array(
		'componente' => Array(
			'modal-carregamento',
			'modal-alerta',
		)
	));
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir('<script src="'.$_GESTOR['url-raiz'].'interface/interface.js?v='.$_GESTOR['biblioteca-interface']['versao'].'"></script>');
	
	// ===== Inclusão SortableJS para drag-and-drop
	
	// req-143: a versão vem do registro em `bibliotecas/assets-externos.php`. Estava `@latest`, o
	// que fazia qualquer publicação no npm entrar em produção sem revisão.
	if(!function_exists('assets_externos_incluir') && !empty($_GESTOR['bibliotecas-path'])){
		require_once($_GESTOR['bibliotecas-path'].'assets-externos.php');
	}
	assets_externos_incluir('sortablejs');
	
	gestor_pagina_javascript_incluir();

	// ===== Cards do Dashboard com drag-and-drop
	
	if (dashboard_demo_pacote_pode()) {
		require_once __DIR__ . '/../../bibliotecas/demo-pacote.php';
		$dialogo = demo_pacote_dialogo('import', $_GESTOR['url-raiz'].'dashboard/');
		$rotulo = htmlspecialchars(gestor_variaveis(['id' => 'demo-import', 'modulo' => 'dashboard']), ENT_QUOTES, 'UTF-8');
		if ($dialogo !== '') {
			$botao = '<button type="button" class="c2fc-botao c2fc-botao-pequeno" data-package-open>' . $rotulo . '</button>';
			$_GESTOR['pagina'] = str_replace('<!-- dashboard-cards -->', $botao . $dialogo . '<!-- dashboard-cards -->', $_GESTOR['pagina']);
		}
	}

	dashboard_cards();
	
	// ===== Verificar atualizações disponíveis
	
	dashboard_verificar_atualizacao();
	
	// ===== Toasts
	
	dashboard_toast_atualizacoes();
}

function dashboard_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	switch($_GESTOR['opcao']){
		case 'listar':
			
		break;
	}
}

// ==== Start

/**
 * req-110 (BATCH-110) — carrega a página e confere a permissão para os endpoints de configuração.
 *
 * Devolve `null` e já preenche `ajax-json` quando o acesso deve ser negado, para os dois handlers
 * abaixo não repetirem a validação.
 *
 * @return array|null
 */
function dashboard_site_toolbar_page_config_pagina(){
	global $_GESTOR;

	if(!gestor_acesso('editar','admin-paginas')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão.');
		return null;
	}

	$page_id = isset($_REQUEST['page_id']) ? trim($_REQUEST['page_id']) : '';
	if($page_id === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não informada.');
		return null;
	}

	$pagina = banco_select(Array(
		'unico' => true,
		'tabela' => 'paginas',
		'campos' => Array('id_paginas','id','publisher_id','id_usuarios','nome','caminho','imagem_destaque','og_titulo','og_descricao','meta_descricao','meta_keywords'),
		'extra' =>
			"WHERE id='".banco_escape_field($page_id)."'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
			." AND status!='D'",
	));

	if(!$pagina){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Página não encontrada.');
		return null;
	}

	// Mesmo isolamento multi-usuário dos backups (req-082 §4).
	if(!dashboard_site_toolbar_verificar_permissao_pagina($pagina)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Sem permissão para esta página.');
		return null;
	}

	return $pagina;
}

/** req-110: devolve os metadados de compartilhamento da página para o painel da Editbar. */
function dashboard_ajax_site_toolbar_page_config(){
	global $_GESTOR;

	$pagina = dashboard_site_toolbar_page_config_pagina();
	if(!$pagina) return;

	$imagem = (string)($pagina['imagem_destaque'] ?? '');

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => Array(
			'nome' => (string)($pagina['nome'] ?? ''),
			'caminho' => (string)($pagina['caminho'] ?? ''),
			'og_titulo' => (string)($pagina['og_titulo'] ?? ''),
			'og_descricao' => (string)($pagina['og_descricao'] ?? ''),
			'meta_descricao' => (string)($pagina['meta_descricao'] ?? ''),
			'meta_keywords' => (string)($pagina['meta_keywords'] ?? ''),
			'imagem_destaque' => $imagem,
			'imagem_url' => ($imagem !== '' ? $_GESTOR['url-full'].ltrim($imagem, '/') : ''),
		),
	);
}

/** req-110: grava os metadados vindos do painel da Editbar e sincroniza o sitemap. */
function dashboard_ajax_site_toolbar_page_config_save(){
	global $_GESTOR;

	$pagina = dashboard_site_toolbar_page_config_pagina();
	if(!$pagina) return;

	gestor_incluir_biblioteca('arquivo');

	$og_titulo = trim((string)($_REQUEST['og_titulo'] ?? ''));
	$og_descricao = trim((string)($_REQUEST['og_descricao'] ?? ''));
	// req-112: meta tags clássicas de SEO.
	$meta_descricao = trim((string)($_REQUEST['meta_descricao'] ?? ''));
	$meta_keywords = gestor_meta_keywords_normalizar($_REQUEST['meta_keywords'] ?? '');
	$imagem = trim((string)($_REQUEST['imagem_destaque'] ?? ''));

	// O caminho da imagem é um identificador de arquivo — passa pelo mesmo saneador do BATCH-090.
	if($imagem !== '' && function_exists('arquivo_caminho_relativo_seguro')){
		$seguro = arquivo_caminho_relativo_seguro($imagem);
		if($seguro === false){
			$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Caminho de imagem inválido.');
			return;
		}
		$imagem = $seguro;
	}

	$dados = Array(
		"og_titulo='".banco_escape_field(mb_substr($og_titulo, 0, 255))."'",
		"og_descricao='".banco_escape_field($og_descricao)."'",
		"meta_descricao='".banco_escape_field($meta_descricao)."'",
		"meta_keywords='".banco_escape_field(mb_substr($meta_keywords, 0, 500))."'",
		"imagem_destaque='".banco_escape_field(mb_substr($imagem, 0, 500))."'",
		"data_modificacao=NOW()",
	);

	banco_update(
		banco_campos_virgulas($dados),
		'paginas',
		"WHERE id_paginas='".banco_escape_field($pagina['id_paginas'])."'"
	);

	// O sitemap não muda com metadados sociais, mas o `lastmod` sim.
	gestor_incluir_biblioteca('sitemap');
	if(function_exists('sitemap_sincronizar_por_id')){
		try { sitemap_sincronizar_por_id($pagina['id']); } catch (Throwable $e) { /* artefato derivado */ }
	}

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => Array(
			'og_titulo' => $og_titulo,
			'og_descricao' => $og_descricao,
			'meta_descricao' => $meta_descricao,
			'meta_keywords' => $meta_keywords,
			'imagem_destaque' => $imagem,
			'imagem_url' => ($imagem !== '' ? $_GESTOR['url-full'].ltrim($imagem, '/') : ''),
		),
	);
}

// ===== Área de widgets: permissões, layout por perfil e layouts salvos (REQ-247)

/** Operação `widgets-administrar`: editar a área de widgets e definir o layout de cada perfil. */
function dashboard_widgets_pode_administrar(){
	static $cache = null;
	if($cache === null) $cache = (bool)gestor_acesso('widgets-administrar', 'dashboard');
	return $cache;
}

/** Operação `widgets-visualizar`: ver a área de widgets sem controles. Quem administra também vê. */
function dashboard_widgets_pode_ver(){
	static $cache = null;
	if($cache === null) $cache = dashboard_widgets_pode_administrar() || (bool)gestor_acesso('widgets-visualizar', 'dashboard');
	return $cache;
}

function dashboard_widgets_negar(){
	gestor_set('ajax-json', Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-sem-permissao'))));
}

/** Identificador do perfil do usuário da sessão (`administradores`, `consumidores`…). */
function dashboard_widgets_perfil_atual(){
	$usuario = gestor_usuario();
	if(empty($usuario['id_usuarios_perfis'])) return '';
	$perfil = banco_select(Array(
		'unico' => true, 'tabela' => 'usuarios_perfis', 'campos' => Array('id'),
		'extra' => "WHERE id_usuarios_perfis='".banco_escape_field($usuario['id_usuarios_perfis'])."'"
	));
	return $perfil ? (string)$perfil['id'] : '';
}

// Normalização de layout, opções e objetos: `dashboard-layout.php` (também usada pelo widget público, REQ-252).

/** Layout que vale para o perfil: o dele ou, sem ele, o de todos os perfis (`*`). */
function dashboard_widgets_layout_perfil($perfil){
	try {
		foreach(array_unique(Array((string)$perfil, '*')) as $alvo){
			if($alvo === '') continue;
			$linha = banco_select(Array(
				'unico' => true, 'tabela' => 'dashboard_layouts', 'campos' => Array('layout'),
				'extra' => "WHERE perfil='".banco_escape_field($alvo)."'"
			));
			if($linha){
				$lido = dashboard_widgets_layout_ler($linha['layout']);
				return Array('layout' => $lido['widgets'], 'origem' => $alvo, 'modo' => $lido['modo'], 'primeiro' => $lido['primeiro']);
			}
		}
	} catch (\Throwable $e) {
		// Tabela ainda ausente: sem layout publicado.
	}
	return Array('layout' => Array(), 'origem' => null, 'modo' => 'grade', 'primeiro' => false);
}

function dashboard_widgets_perfis(){
	global $_GESTOR;
	return banco_select(Array(
		'tabela' => 'usuarios_perfis', 'campos' => Array('id', 'nome'),
		'extra' => "WHERE status='A' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' ORDER BY nome ASC"
	)) ?: Array();
}

/** AJAX — perfis da instalação e quais têm layout publicado. */
function dashboard_ajax_widgets_layouts(){
	if(!dashboard_widgets_pode_administrar()){ dashboard_widgets_negar(); return; }
	$publicados = Array();
	try {
		foreach(banco_select(Array('tabela' => 'dashboard_layouts', 'campos' => Array('perfil', 'layout'))) ?: Array() as $linha){
			$publicados[$linha['perfil']] = count(dashboard_widgets_layout_ler($linha['layout'])['widgets']);
		}
	} catch (\Throwable $e) {
		gestor_set('ajax-json', Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-label-error'))));
		return;
	}
	$perfis = Array();
	foreach(dashboard_widgets_perfis() as $perfil){
		$perfis[] = Array('id' => $perfil['id'], 'nome' => $perfil['nome'], 'publicado' => isset($publicados[$perfil['id']]), 'total' => $publicados[$perfil['id']] ?? 0);
	}
	gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array(
		'perfis' => $perfis,
		'todos' => Array('publicado' => isset($publicados['*']), 'total' => $publicados['*'] ?? 0),
		'perfil_atual' => dashboard_widgets_perfil_atual(),
	)));
}

/** Perfis pedidos que existem de fato; `*` vale para todos os perfis. */
function dashboard_widgets_perfis_pedidos($pedido){
	if(is_string($pedido)) $pedido = json_decode($pedido, true);
	if(!is_array($pedido)) return Array();
	$existentes = array_column(dashboard_widgets_perfis(), 'id');
	$validos = Array();
	foreach($pedido as $perfil){
		$perfil = (string)$perfil;
		if($perfil === '*' || in_array($perfil, $existentes, true)) $validos[$perfil] = true;
	}
	return array_keys($validos);
}

/** AJAX — publica o layout enviado como padrão dos perfis escolhidos. */
function dashboard_ajax_widgets_layout_publicar(){
	global $_GESTOR;
	if(!dashboard_widgets_pode_administrar()){ dashboard_widgets_negar(); return; }
	$perfis = dashboard_widgets_perfis_pedidos($_REQUEST['perfis'] ?? null);
	$layout = dashboard_widgets_layout_normalizar($_REQUEST['layout'] ?? null);
	if(!$perfis){
		gestor_set('ajax-json', Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-layouts-sem-perfil'))));
		return;
	}
	$modo = ($_REQUEST['modo'] ?? '') === 'lousa' ? 'lousa' : 'grade';
	$primeiro = ($_REQUEST['primeiro'] ?? '') === '1';
	$json = json_encode(Array('modo' => $modo, 'primeiro' => $primeiro, 'widgets' => $layout), JSON_UNESCAPED_UNICODE);
	try {
		foreach($perfis as $perfil){
			$existe = banco_select(Array(
				'unico' => true, 'tabela' => 'dashboard_layouts', 'campos' => Array('id_dashboard_layouts'),
				'extra' => "WHERE perfil='".banco_escape_field($perfil)."'"
			));
			if($existe){
				banco_update(
					banco_campos_virgulas(Array("layout='".banco_escape_field($json)."'", "id_usuarios='".banco_escape_field($_GESTOR['usuario-id'])."'", "data_modificacao=NOW()")),
					'dashboard_layouts',
					"WHERE id_dashboard_layouts='".banco_escape_field($existe['id_dashboard_layouts'])."'"
				);
			} else {
				banco_insert_name(Array(Array('perfil', $perfil), Array('layout', $json), Array('id_usuarios', $_GESTOR['usuario-id'], true)), 'dashboard_layouts');
			}
		}
	} catch (\Throwable $e) {
		error_log('dashboard_ajax_widgets_layout_publicar: '.$e->getMessage());
		gestor_set('ajax-json', Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-label-error'))));
		return;
	}
	gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array('perfis' => $perfis, 'total' => count($layout), 'modo' => $modo)));
}

/** AJAX — retira o layout publicado de um perfil (ele volta ao de todos, se houver). */
function dashboard_ajax_widgets_layout_remover(){
	if(!dashboard_widgets_pode_administrar()){ dashboard_widgets_negar(); return; }
	$perfis = dashboard_widgets_perfis_pedidos(Array($_REQUEST['perfil'] ?? ''));
	if(!$perfis){
		gestor_set('ajax-json', Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-layouts-sem-perfil'))));
		return;
	}
	try {
		banco_delete('dashboard_layouts', "WHERE perfil='".banco_escape_field($perfis[0])."'");
	} catch (\Throwable $e) {
		gestor_set('ajax-json', Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-label-error'))));
		return;
	}
	gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array('perfil' => $perfis[0])));
}

/** Endereço da tela de edição do registro de um widget, quando o módulo tem essa tela e o usuário o acessa. */
function dashboard_widgets_url_edicao($widget_id, $registro_id){
	global $_GESTOR;
	if(!dashboard_widgets_pode_administrar() || !gestor_acesso(false, $widget_id)) return '';
	$pagina = banco_select(Array(
		'unico' => true, 'tabela' => 'paginas', 'campos' => Array('caminho'),
		'extra' => "WHERE modulo='".banco_escape_field($widget_id)."' AND opcao='editar' AND status='A' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' LIMIT 1"
	));
	if(!$pagina || trim((string)$pagina['caminho']) === '') return '';
	return ($_GESTOR['url-raiz'] ?? '/').ltrim((string)$pagina['caminho'], '/').'?id='.rawurlencode((string)$registro_id);
}

// ===== Lousas nomeadas: registro do sistema, duplicar e versões (REQ-251)

/** Quantas versões anteriores de uma lousa ficam guardadas. */
function dashboard_lousas_limite_versoes(){
	return 20;
}

/** Identificador a partir do nome: minúsculas sem acento, hífen entre palavras, até 80 caracteres. */
function dashboard_lousas_slug($nome){
	$nome = strtr((string)$nome, Array(
		'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
		'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
		'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a', 'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
		'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o', 'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u', 'Ç' => 'c', 'Ñ' => 'n',
	));
	$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($nome)), '-');
	$slug = trim(substr($slug, 0, 80), '-');
	return $slug !== '' ? $slug : 'lousa';
}

function dashboard_lousas_modo($valor){
	return (string)$valor === 'lousa' ? 'lousa' : 'grade';
}

/** Nome de lousa: sem quebra de linha, espaços colapsados, até 120 caracteres. */
function dashboard_lousas_nome($valor){
	return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)$valor)), 0, 120);
}

function dashboard_lousas_onde($id){
	global $_GESTOR;
	return "WHERE id='".banco_escape_field((string)$id)."' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND status='A'";
}

/** Registro da lousa ativa com esse identificador, ou nulo. */
function dashboard_lousas_linha($id){
	$id = (string)$id;
	if(!preg_match('/^[a-z0-9-]{1,120}$/', $id)) return null;
	$linha = banco_select(Array(
		'unico' => true, 'tabela' => 'dashboard_boards',
		'campos' => Array('id_dashboard_boards', 'id', 'name', 'mode', 'layout', 'versao', 'data_modificacao'),
		'extra' => dashboard_lousas_onde($id).' LIMIT 1',
	));
	return $linha ?: null;
}

/** Primeiro identificador livre a partir de uma base (`base`, `base-2`, `base-3`…). */
function dashboard_lousas_id_livre($base){
	global $_GESTOR;
	$id = $base;
	for($n = 2; $n < 500; $n++){
		$existe = banco_select(Array(
			'unico' => true, 'tabela' => 'dashboard_boards', 'campos' => Array('id_dashboard_boards'),
			'extra' => "WHERE id='".banco_escape_field($id)."' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' LIMIT 1",
		));
		if(!$existe) return $id;
		$id = substr($base, 0, 110).'-'.$n;
	}
	return $base.'-'.bin2hex(random_bytes(4));
}

function dashboard_lousas_resumo($linha){
	return Array(
		'id' => (string)$linha['id'],
		'nome' => (string)$linha['name'],
		'modo' => dashboard_lousas_modo($linha['mode'] ?? ''),
		'versao' => (int)($linha['versao'] ?? 1),
		'total' => count(dashboard_widgets_layout_normalizar($linha['layout'] ?? null)),
		'atualizada' => (string)($linha['data_modificacao'] ?? $linha['data_criacao'] ?? ''),
	);
}

function dashboard_lousas_inserir($id, $nome, $modo, $layout){
	global $_GESTOR;
	banco_insert_name(Array(
		Array('id', $id), Array('name', $nome), Array('language', $_GESTOR['linguagem-codigo']), Array('mode', $modo),
		Array('layout', json_encode($layout, JSON_UNESCAPED_UNICODE)), Array('status', 'A'), Array('versao', 1, true),
		Array('id_usuarios', (int)($_GESTOR['usuario-id'] ?? 0), true),
	), 'dashboard_boards');
}

/** Guarda o estado atual da lousa no histórico e poda o que passa do limite. */
function dashboard_lousas_guardar_versao($linha){
	global $_GESTOR;
	$lang = $_GESTOR['linguagem-codigo'];
	banco_insert_name(Array(
		Array('board_id', $linha['id']), Array('language', $lang), Array('versao', (int)$linha['versao'], true), Array('name', $linha['name']),
		Array('mode', dashboard_lousas_modo($linha['mode'])), Array('layout', (string)$linha['layout']), Array('id_usuarios', (int)($_GESTOR['usuario-id'] ?? 0), true),
	), 'dashboard_boards_versions');
	$guardadas = banco_select(Array(
		'tabela' => 'dashboard_boards_versions', 'campos' => Array('id_dashboard_boards_versions'),
		'extra' => "WHERE board_id='".banco_escape_field($linha['id'])."' AND language='".banco_escape_field($lang)."' ORDER BY id_dashboard_boards_versions DESC",
	)) ?: Array();
	foreach(array_slice($guardadas, dashboard_lousas_limite_versoes()) as $antiga){
		banco_delete('dashboard_boards_versions', "WHERE id_dashboard_boards_versions='".banco_escape_field($antiga['id_dashboard_boards_versions'])."'");
	}
}

/** Substitui o conteúdo da lousa e sobe a versão. O nome só muda quando vem preenchido. */
function dashboard_lousas_atualizar($linha, $layout, $modo, $nome = ''){
	global $_GESTOR;
	$campos = Array(
		"layout='".banco_escape_field(json_encode($layout, JSON_UNESCAPED_UNICODE))."'",
		"mode='".banco_escape_field($modo)."'",
		"versao='".((int)$linha['versao'] + 1)."'",
		"id_usuarios='".(int)($_GESTOR['usuario-id'] ?? 0)."'",
		"data_modificacao=NOW()",
	);
	if($nome !== '') $campos[] = "name='".banco_escape_field($nome)."'";
	banco_update(banco_campos_virgulas($campos), 'dashboard_boards', "WHERE id_dashboard_boards='".banco_escape_field($linha['id_dashboard_boards'])."'");
}

function dashboard_lousas_erro($variavel = 'widgets-label-error'){
	gestor_set('ajax-json', Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => $variavel))));
}

/** Roda uma ação de lousa só para quem administra widgets, devolvendo erro em falha de banco. */
function dashboard_lousas_acao(callable $acao){
	if(!dashboard_widgets_pode_administrar()){ dashboard_widgets_negar(); return; }
	try {
		$acao();
	} catch (\Throwable $e) {
		error_log('dashboard_lousas: '.$e->getMessage());
		dashboard_lousas_erro();
	}
}

/** AJAX — lousas ativas do idioma atual. */
function dashboard_ajax_lousas_listar(){
	dashboard_lousas_acao(function(){
		global $_GESTOR;
		$linhas = banco_select(Array(
			'tabela' => 'dashboard_boards', 'campos' => Array('id', 'name', 'mode', 'layout', 'versao', 'data_modificacao'),
			'extra' => "WHERE status='A' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' ORDER BY name ASC",
		)) ?: Array();
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array('lousas' => array_map('dashboard_lousas_resumo', $linhas))));
	});
}

/** AJAX — cria uma lousa (sem `id`) ou grava por cima de uma existente, guardando a versão anterior. */
function dashboard_ajax_lousa_salvar(){
	dashboard_lousas_acao(function(){
		$layout = dashboard_widgets_layout_normalizar($_REQUEST['layout'] ?? null);
		$modo = dashboard_lousas_modo($_REQUEST['modo'] ?? '');
		$nome = dashboard_lousas_nome($_REQUEST['nome'] ?? '');
		$id = trim((string)($_REQUEST['id'] ?? ''));
		if($id === ''){
			if($nome === ''){ dashboard_lousas_erro('widgets-boards-name-required'); return; }
			$id = dashboard_lousas_id_livre(dashboard_lousas_slug($nome));
			dashboard_lousas_inserir($id, $nome, $modo, $layout);
		} else {
			$linha = dashboard_lousas_linha($id);
			if(!$linha){ dashboard_lousas_erro('widgets-boards-not-found'); return; }
			dashboard_lousas_guardar_versao($linha);
			dashboard_lousas_atualizar($linha, $layout, $modo, $nome);
		}
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => dashboard_lousas_resumo(dashboard_lousas_linha($id))));
	});
}

/** AJAX — conteúdo de uma lousa, para abrir no layout de quem pede. */
function dashboard_ajax_lousa_obter(){
	dashboard_lousas_acao(function(){
		$linha = dashboard_lousas_linha($_REQUEST['id'] ?? '');
		if(!$linha){ dashboard_lousas_erro('widgets-boards-not-found'); return; }
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => array_merge(dashboard_lousas_resumo($linha), Array('widgets' => dashboard_widgets_layout_normalizar($linha['layout'])))));
	});
}

/** AJAX — cópia inteira de uma lousa, com outro identificador e o nome marcado como cópia. */
function dashboard_ajax_lousa_duplicar(){
	dashboard_lousas_acao(function(){
		$linha = dashboard_lousas_linha($_REQUEST['id'] ?? '');
		if(!$linha){ dashboard_lousas_erro('widgets-boards-not-found'); return; }
		$nome = dashboard_lousas_nome($linha['name'].' '.gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-boards-copy-suffix')));
		$id = dashboard_lousas_id_livre(dashboard_lousas_slug($nome));
		dashboard_lousas_inserir($id, $nome, dashboard_lousas_modo($linha['mode']), dashboard_widgets_layout_normalizar($linha['layout']));
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => dashboard_lousas_resumo(dashboard_lousas_linha($id))));
	});
}

/** AJAX — tira a lousa da lista. O registro e o histórico ficam no banco. */
function dashboard_ajax_lousa_excluir(){
	dashboard_lousas_acao(function(){
		$linha = dashboard_lousas_linha($_REQUEST['id'] ?? '');
		if(!$linha){ dashboard_lousas_erro('widgets-boards-not-found'); return; }
		banco_update("status='D',data_modificacao=NOW()", 'dashboard_boards', "WHERE id_dashboard_boards='".banco_escape_field($linha['id_dashboard_boards'])."'");
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array('id' => $linha['id'])));
	});
}

/** AJAX — versões guardadas de uma lousa, da mais nova para a mais antiga. */
function dashboard_ajax_lousa_versoes(){
	dashboard_lousas_acao(function(){
		global $_GESTOR;
		$linha = dashboard_lousas_linha($_REQUEST['id'] ?? '');
		if(!$linha){ dashboard_lousas_erro('widgets-boards-not-found'); return; }
		$versoes = banco_select(Array(
			'tabela' => 'dashboard_boards_versions', 'campos' => Array('versao', 'name', 'mode', 'layout', 'data_criacao'),
			'extra' => "WHERE board_id='".banco_escape_field($linha['id'])."' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' ORDER BY id_dashboard_boards_versions DESC",
		)) ?: Array();
		$saida = Array();
		foreach($versoes as $versao){
			$saida[] = Array('versao' => (int)$versao['versao'], 'nome' => (string)$versao['name'], 'modo' => dashboard_lousas_modo($versao['mode']),
				'total' => count(dashboard_widgets_layout_normalizar($versao['layout'])), 'data' => (string)$versao['data_criacao']);
		}
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array('id' => $linha['id'], 'atual' => (int)$linha['versao'], 'versoes' => $saida)));
	});
}

/** AJAX — devolve à lousa o conteúdo de uma versão guardada; o estado atual também vira versão. */
function dashboard_ajax_lousa_restaurar(){
	dashboard_lousas_acao(function(){
		global $_GESTOR;
		$linha = dashboard_lousas_linha($_REQUEST['id'] ?? '');
		$numero = (int)($_REQUEST['versao'] ?? 0);
		if(!$linha || $numero < 1){ dashboard_lousas_erro('widgets-boards-not-found'); return; }
		$versao = banco_select(Array(
			'unico' => true, 'tabela' => 'dashboard_boards_versions', 'campos' => Array('mode', 'layout'),
			'extra' => "WHERE board_id='".banco_escape_field($linha['id'])."' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND versao='".$numero."' ORDER BY id_dashboard_boards_versions DESC LIMIT 1",
		));
		if(!$versao){ dashboard_lousas_erro('widgets-boards-not-found'); return; }
		dashboard_lousas_guardar_versao($linha);
		dashboard_lousas_atualizar($linha, dashboard_widgets_layout_normalizar($versao['layout']), dashboard_lousas_modo($versao['mode']));
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => dashboard_lousas_resumo(dashboard_lousas_linha($linha['id']))));
	});
}

// ----- Modelos de lousa (REQ-258): modelos do cadastro de modelos com o alvo `dashboard-boards`, cujo conteúdo é o
// arranjo em JSON (`{"modo": ..., "widgets": [...]}`). O widget do modelo diz só o tipo; o registro é da instalação.

/** Modelo de lousa ativo com esse identificador, ou nulo. */
function dashboard_lousas_modelo($id){
	global $_GESTOR;
	if(!preg_match('/^[a-zA-Z0-9_-]{1,200}$/', (string)$id)) return null;
	return banco_select(Array(
		'unico' => true, 'tabela' => 'templates', 'campos' => Array('id', 'nome', 'html'),
		'extra' => "WHERE id='".banco_escape_field((string)$id)."' AND target='dashboard-boards' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND status='A' LIMIT 1",
	)) ?: null;
}

/**
 * Arranjo de um modelo: o JSON do conteúdo, pela mesma leitura e normalização das lousas. Devolve nulo quando o
 * conteúdo não é um arranjo (JSON inválido ou sem item aproveitável).
 */
function dashboard_lousas_modelo_arranjo($conteudo){
	$dados = json_decode(trim((string)$conteudo), true);
	if(!is_array($dados)) return null;
	$arranjo = dashboard_widgets_layout_ler($dados);
	return $arranjo['widgets'] ? $arranjo : null;
}

/** Primeiro registro ativo de um tipo de widget nesta instalação, ou vazio. */
function dashboard_lousas_primeiro_registro($widget_id){
	global $_GESTOR;
	$def = dashboard_widget_definicao($widget_id);
	if(!$def) return '';
	$onde = "WHERE status='A' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."'";
	$coluna = trim((string)($def['coluna_where'] ?? ''));
	if($coluna !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $coluna)) $onde .= " AND ".$coluna."='".banco_escape_field($widget_id)."'";
	$registro = banco_select(Array('unico' => true, 'tabela' => $def['tabela'], 'campos' => Array('id'), 'extra' => $onde.' ORDER BY id ASC LIMIT 1'));
	return $registro ? (string)$registro['id'] : '';
}

/**
 * Liga cada widget do arranjo a um registro da instalação. Quem já traz registro fica como está; quem não traz
 * recebe o primeiro registro ativo do tipo; tipo sem registro (ou lousa dentro de lousa) fica de fora.
 * Devolve os itens que entram e quantos ficaram de fora. Objeto livre entra sempre.
 */
function dashboard_lousas_modelo_ligar($itens){
	$entram = Array(); $fora = 0; $achados = Array();
	foreach($itens as $item){
		if($item['id'] === 'objeto'){ $entram[] = $item; continue; }
		if($item['id'] === 'dashboard'){ $fora++; continue; }
		if($item['registro_id'] === ''){
			if(!array_key_exists($item['id'], $achados)) $achados[$item['id']] = dashboard_lousas_primeiro_registro($item['id']);
			$item['registro_id'] = $achados[$item['id']];
		}
		if($item['registro_id'] === ''){ $fora++; continue; }
		$entram[] = $item;
	}
	return Array('itens' => $entram, 'fora' => $fora);
}

/** AJAX — modelos de lousa do idioma atual. */
function dashboard_ajax_lousa_modelos(){
	dashboard_lousas_acao(function(){
		global $_GESTOR;
		$linhas = banco_select(Array(
			'tabela' => 'templates', 'campos' => Array('id', 'nome', 'html'),
			'extra' => "WHERE target='dashboard-boards' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND status='A' ORDER BY nome ASC",
		)) ?: Array();
		$modelos = Array();
		foreach($linhas as $linha){
			$arranjo = dashboard_lousas_modelo_arranjo($linha['html'] ?? '');
			// Modelo com conteúdo que não é um arranjo não é oferecido.
			if($arranjo) $modelos[] = Array('id' => (string)$linha['id'], 'nome' => (string)$linha['nome'], 'modo' => $arranjo['modo'], 'total' => count($arranjo['widgets']));
		}
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array('modelos' => $modelos)));
	});
}

/** AJAX — cria uma lousa do sistema a partir de um modelo. Sem nome, usa o do modelo. */
function dashboard_ajax_lousa_de_modelo(){
	dashboard_lousas_acao(function(){
		$modelo = dashboard_lousas_modelo($_REQUEST['modelo'] ?? '');
		$arranjo = $modelo ? dashboard_lousas_modelo_arranjo($modelo['html'] ?? '') : null;
		if(!$arranjo){ dashboard_lousas_erro('widgets-boards-model-missing'); return; }
		$ligado = dashboard_lousas_modelo_ligar($arranjo['widgets']);
		if(!$ligado['itens']){ dashboard_lousas_erro('widgets-boards-model-empty'); return; }
		$nome = dashboard_lousas_nome($_REQUEST['nome'] ?? '');
		if($nome === '') $nome = dashboard_lousas_nome($modelo['nome']);
		$id = dashboard_lousas_id_livre(dashboard_lousas_slug($nome));
		dashboard_lousas_inserir($id, $nome, $arranjo['modo'], $ligado['itens']);
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => dashboard_lousas_resumo(dashboard_lousas_linha($id)) + Array('fora' => $ligado['fora'])));
	});
}

/**
 * req-226 (CA-2, CA-4): Endpoint AJAX para salvar preferências de densidade, abas e widgets.
 */
function dashboard_ajax_preferencia_salvar(){
	global $_GESTOR;
	
	$chave = isset($_REQUEST['chave']) ? trim((string)$_REQUEST['chave']) : '';
	$valor = $_REQUEST['valor'] ?? null;
	
	if($chave === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => 'Chave de preferência não informada.');
		return;
	}

	// REQ-247: layout próprio, layouts salvos e fonte do layout só para quem administra os widgets.
	if(strpos($chave, 'dashboard_widgets_') === 0 && !dashboard_widgets_pode_administrar()){ dashboard_widgets_negar(); return; }
	
	if(is_string($valor) && $valor !== ''){
		$dec = json_decode($valor, true);
		if(json_last_error() === JSON_ERROR_NONE){
			$valor = $dec;
		}
	}
	
	$ok = dashboard_preferencias_salvar($chave, $valor);
	
	$_GESTOR['ajax-json'] = Array(
		'status' => $ok ? 'Ok' : 'error',
		'message' => $ok ? 'Preferência salva com sucesso.' : 'Erro ao persistir preferência no banco de dados.'
	);
}

/**
 * req-226 (CA-4): Retorna catálogo de widgets ativos do sistema para inserção no painel.
 */
function dashboard_ajax_widgets_catalogo(){
	global $_GESTOR;

	if(!dashboard_widgets_pode_administrar()){ dashboard_widgets_negar(); return; }
	
	$lang = $_GESTOR['linguagem-codigo'] ?? 'pt-br';
	
	try {
		$widgets = banco_select(Array(
			'tabela' => 'widgets',
			'campos' => Array('id', 'name', 'icon', 'tabela'),
			'extra' => "WHERE status='A' AND language='".banco_escape_field($lang)."' ORDER BY name ASC"
		));
		
		$_GESTOR['ajax-json'] = Array(
			'status' => 'Ok',
			'data' => $widgets ?: Array()
		);
	} catch (\Throwable $e) {
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => 'Erro ao consultar catálogo de widgets: ' . $e->getMessage()
		);
	}
}

/**
 * req-226 (CA-4): Renderiza um widget dinamicamente para o painel de widgets do dashboard.
 */
function dashboard_widget_definicao($widget_id){
	$lang = gestor_get('linguagem-codigo', 'pt-br');
	if(!preg_match('/^[a-zA-Z0-9_-]+$/', $widget_id)) return null;
	$def = banco_select(Array(
		'unico' => true, 'tabela' => 'widgets',
		'campos' => Array('id', 'tabela', 'coluna_where'),
		'extra' => "WHERE id='".banco_escape_field($widget_id)."' AND language='".banco_escape_field($lang)."' AND status='A' LIMIT 1"
	));
	if(!$def || !preg_match('/^[a-zA-Z0-9_]+$/', $def['tabela'] ?? '')) return null;
	return $def;
}

function dashboard_ajax_widgets_registros(){
	if(!dashboard_widgets_pode_administrar()){ dashboard_widgets_negar(); return; }
	$widget_id = trim((string)($_REQUEST['widget_id'] ?? ''));
	if(!dashboard_widget_definicao($widget_id)){
		gestor_set('ajax-json', Array('status' => 'Ok', 'data' => Array('items' => Array(), 'tem_mais' => false)));
		return;
	}
	gestor_incluir_biblioteca('html-editor');
	gestor_set('ajax-json', html_editor_widgets_buscar(Array(
		'module' => $widget_id, 'pagina' => max(1, (int)($_REQUEST['pagina'] ?? 1)), 'limite' => 20
	)));
}

function dashboard_ajax_widget_render(){
	global $_GESTOR;
	if(!dashboard_widgets_pode_ver()){ dashboard_widgets_negar(); return; }
	$widget_id = isset($_REQUEST['widget_id']) ? trim((string)$_REQUEST['widget_id']) : '';
	$registro_id = trim((string)($_REQUEST['registro_id'] ?? ''));
	$def = dashboard_widget_definicao($widget_id);
	if(!$def || $registro_id === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-label-error')));
		return;
	}
	$where = "WHERE id='".banco_escape_field($registro_id)."' AND status='A' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."'";
	$coluna = trim((string)($def['coluna_where'] ?? ''));
	if($coluna !== ''){
		if(!preg_match('/^[a-zA-Z0-9_]+$/', $coluna)){
			$_GESTOR['ajax-json'] = Array('status' => 'error');
			return;
		}
		$where .= " AND ".$coluna."='".banco_escape_field($widget_id)."'";
	}
	$camposRegistro = Array('id');
	foreach(Array('fields_schema', 'css', 'css_compiled', 'css_precompiled', 'html_extra_head') as $campo){
		if(banco_campo_existe($campo, $def['tabela'])) $camposRegistro[] = $campo;
	}
	$registro = banco_select(Array('unico' => true, 'tabela' => $def['tabela'], 'campos' => $camposRegistro, 'extra' => $where.' LIMIT 1'));
	if(!$registro){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => gestor_variaveis(Array('modulo' => 'dashboard', 'id' => 'widgets-label-error')));
		return;
	}
	gestor_incluir_biblioteca('html-editor');
	$metadata = gestor_modulos_dados($widget_id) ?: Array();
	$signature = $widget_id.'->render('.json_encode(Array('grupo_slug' => $registro['id'], 'id' => $registro['id']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).')';
	$jsAntes = count($_GESTOR['javascript-fim'] ?? Array());
	$cssAntes = count($_GESTOR['css'] ?? Array());
	$precompiledAntes = count($_GESTOR['css-precompiled'] ?? Array());
	$compiledAntes = count($_GESTOR['css-compiled'] ?? Array());
	$headAntes = count($_GESTOR['html-extra-head'] ?? Array());
	$previousWidget = gestor_get('modulo-id#widget');
	$previousMetadata = gestor_get('modulo#widget#'.$widget_id);
	gestor_set('modulo-id#widget', $widget_id);
	gestor_set('modulo#widget#'.$widget_id, $metadata);
	try {
		// O template é a base; a autoria do registro preserva a precedência da página pública.
		$schema = json_decode($registro['fields_schema'] ?? '{}', true) ?: Array();
		if(!empty($schema['template_id'])){
			$template = banco_select(Array('unico' => true, 'tabela' => 'templates', 'campos' => Array('css', 'css_precompiled', 'html_extra_head'),
				'extra' => "WHERE id='".banco_escape_field($schema['template_id'])."' AND target='".banco_escape_field($def['tabela'])."' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND status='A' LIMIT 1"));
			if($template) gestor_pagina_recursos_incluir($template);
		}
		$render = html_editor_widget_renderizar($signature);
		$frameLayout = banco_select(Array('unico' => true, 'tabela' => 'layouts', 'campos' => Array('css_precompiled'),
			'extra' => "WHERE id='layout-iframe-tailwindcss' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND status='A' LIMIT 1"));
		$frameCss = !empty($frameLayout['css_precompiled']) ? '<style data-tailwind-role="layout-precompiled">'.$frameLayout['css_precompiled'].'</style>' : '';
		gestor_pagina_recursos_incluir($registro);
		$render['css'] = $frameCss.implode('', array_slice($_GESTOR['html-extra-head'] ?? Array(), $headAntes))
			.implode('', array_slice($_GESTOR['css-precompiled'] ?? Array(), $precompiledAntes))
			.implode('', array_slice($_GESTOR['css'] ?? Array(), $cssAntes))
			.implode('', array_slice($_GESTOR['css-compiled'] ?? Array(), $compiledAntes));
	} finally {
		gestor_set('modulo-id#widget', $previousWidget);
		gestor_set('modulo#widget#'.$widget_id, $previousMetadata);
	}
	gestor_incluir_biblioteca('assets-externos');
	$assets = assets_externos_urls_js(Array('tailwindcss-browser', 'lucide'));
	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => Array(
			'widget_id' => $widget_id,
			'registro_id' => $registro['id'],
			'html' => $render['html'],
			'css' => $render['css'],
			'tailwind_compiler_url' => $assets['tailwindcss-browser']['dist/index.global.js'],
			'lucide_url' => $assets['lucide']['lucide.min.js'],
			'theme_styles' => html_editor_tailwind_browser_contract(),
			'edit_url' => dashboard_widgets_url_edicao($widget_id, $registro['id']),
			'scripts' => implode('', array_slice($_GESTOR['javascript-fim'] ?? Array(), $jsAntes))
		)
	);
}

/**
 * REQ-353 (C-CSRF-002): ações AJAX do dashboard que gravam estado (preferências, lousas, layouts por
 * perfil, salvamento/restauração do Live Editor, prompts e geração por IA, metadados da página,
 * importação de pacote demo). Todas são enviadas por POST pelo `dashboard.js`,
 * `dashboard.toolbar.js`, `dashboard.demo-package.js` e `html-editor.js`; o token CSRF vai pelo
 * interceptor do `global.js`. As de leitura continuam aceitando GET.
 */
const DASHBOARD_AJAX_OPCOES_SO_POST = Array(
	'demo-package-preview',
	'demo-package-import',
	'salvar-preferencias',
	'widgets-layout-publicar',
	'widgets-layout-remover',
	'lousa-salvar',
	'lousa-duplicar',
	'lousa-excluir',
	'lousa-restaurar',
	'lousa-de-modelo',
	'site-toolbar-backup-restore',
	'site-toolbar-save',
	'site-toolbar-ia-request',
	'site-toolbar-ia-prompt-new',
	'site-toolbar-ia-prompt-edit',
	'site-toolbar-ia-prompt-del',
	'site-toolbar-page-config-save',
);

/**
 * REQ-353 (C-CSRF-002): decide se a ação AJAX deve ser recusada pelo método. Função PURA.
 *
 * @param string $opcao Valor de `ajax-opcao`.
 * @param string $metodo Método HTTP.
 * @return bool true quando a requisição deve ser recusada.
 */
function dashboard_ajax_metodo_recusar($opcao, $metodo){
	if(!in_array((string)$opcao, DASHBOARD_AJAX_OPCOES_SO_POST, true)) return false;

	return strtoupper((string)$metodo) !== 'POST';
}

function dashboard_start(){
	global $_GESTOR;

	gestor_incluir_bibliotecas();

	if($_GESTOR['ajax']){
		interface_ajax_iniciar();

		// REQ-353 C-CSRF-002: ponto único de checagem de método das ações que gravam.
		if(dashboard_ajax_metodo_recusar($_GESTOR['ajax-opcao'] ?? '', $_SERVER['REQUEST_METHOD'] ?? 'GET')){
			http_response_code(405);
			header('Allow: POST');
			$_GESTOR['ajax-json'] = Array(
				'status' => 'error',
				'message' => str_replace('#metodos#', 'POST', (string)gestor_variaveis(Array('id' => 'api-crud-metodo-nao-permitido'))),
			);
			interface_ajax_finalizar();
			return;
		}

		// Defensivo: garante que o corpo do POST esteja em `$_REQUEST`
		if(!empty($_POST)){
			$_REQUEST = array_merge($_REQUEST, $_POST);
		}

		switch($_GESTOR['ajax-opcao']){
			case 'demo-package-preview': dashboard_ajax_demo_pacote(false); break;
			case 'demo-package-import': dashboard_ajax_demo_pacote(true); break;
			// req-226: Persistência de preferências do usuário e painel operacional de widgets
			case 'salvar-preferencias': dashboard_ajax_preferencia_salvar(); break;
			case 'widgets-catalogo': dashboard_ajax_widgets_catalogo(); break;
			case 'widgets-registros': dashboard_ajax_widgets_registros(); break;
			case 'widget-render': dashboard_ajax_widget_render(); break;
			case 'widgets-layouts': dashboard_ajax_widgets_layouts(); break;
			case 'widgets-layout-publicar': dashboard_ajax_widgets_layout_publicar(); break;
			case 'widgets-layout-remover': dashboard_ajax_widgets_layout_remover(); break;
			// REQ-251: lousas nomeadas
			case 'lousas-listar': dashboard_ajax_lousas_listar(); break;
			case 'lousa-salvar': dashboard_ajax_lousa_salvar(); break;
			case 'lousa-obter': dashboard_ajax_lousa_obter(); break;
			case 'lousa-duplicar': dashboard_ajax_lousa_duplicar(); break;
			case 'lousa-excluir': dashboard_ajax_lousa_excluir(); break;
			case 'lousa-versoes': dashboard_ajax_lousa_versoes(); break;
			case 'lousa-restaurar': dashboard_ajax_lousa_restaurar(); break;
			// REQ-258: modelos de lousa
			case 'lousa-modelos': dashboard_ajax_lousa_modelos(); break;
			case 'lousa-de-modelo': dashboard_ajax_lousa_de_modelo(); break;
			// Toolbar e legado
			case 'site-toolbar-render': dashboard_ajax_site_toolbar_render(); break;
			case 'site-toolbar-widget-types': dashboard_ajax_site_toolbar_widget_types(); break;
			case 'site-toolbar-widgets-list': dashboard_ajax_site_toolbar_widgets_list(); break;
			case 'site-toolbar-widget-render': dashboard_ajax_site_toolbar_widget_render(); break;
			case 'site-toolbar-backups': dashboard_ajax_site_toolbar_backups(); break;
			case 'site-toolbar-backup-get': dashboard_ajax_site_toolbar_backup_get(); break;
			case 'site-toolbar-backup-restore': dashboard_ajax_site_toolbar_backup_restore(); break;
			case 'site-toolbar-save': dashboard_ajax_site_toolbar_save(); break;
			case 'site-toolbar-templates-load': dashboard_ajax_site_toolbar_templates_load(); break;
			case 'site-toolbar-ia-init': dashboard_ajax_site_toolbar_ia_init(); break;
			case 'site-toolbar-ia-prompt': dashboard_ajax_site_toolbar_ia_prompt(); break;
			case 'site-toolbar-ia-mode': dashboard_ajax_site_toolbar_ia_mode(); break;
			case 'site-toolbar-ia-request': dashboard_ajax_site_toolbar_ia_request(); break;
			// BATCH-081: CRUD de prompts do assistente IA no Live Editor (reusa ia_ajax_prompt_*).
			case 'site-toolbar-ia-prompt-new': dashboard_ajax_site_toolbar_ia_prompt_new(); break;
			case 'site-toolbar-ia-prompt-edit': dashboard_ajax_site_toolbar_ia_prompt_edit(); break;
			case 'site-toolbar-ia-prompt-del': dashboard_ajax_site_toolbar_ia_prompt_del(); break;
			// req-110 (BATCH-110): metadados de compartilhamento da página, editáveis sem sair do Live Editor.
			case 'site-toolbar-page-config': dashboard_ajax_site_toolbar_page_config(); break;
			case 'site-toolbar-page-config-save': dashboard_ajax_site_toolbar_page_config_save(); break;
		}

		interface_ajax_finalizar();
	} else {
		dashboard_interfaces_padroes();

		interface_iniciar();

		// `dashboard-site-toolbar` (render do próprio toolbar) NÃO pode ser gateado por
		// gestor_dashboard_toolbar_ativo() — o gate é FALSE nessa página (anti-recursão), o que
		// impedia a troca dos placeholders (#page_id#/#advanced_edit_url#/<!-- menu -->) e a
		// injeção do dashboard.iframe-toolbar.js.
		switch($_GESTOR['opcao']){
			case 'inicio': dashboard_pagina_inicial(); break;
			case 'dashboard-3d': dashboard_3d(); break;
			case 'dashboard-site-toolbar': dashboard_site_toolbar(); break;
		}

		interface_finalizar();
	}
}

/** Importar o pacote da Demo muda a instalação inteira: exige o mesmo que um módulo de sistema (REQ-376). */
function dashboard_demo_pacote_pode(): bool
{
	$usuario = gestor_usuario();
	return !demo_ativo() && ($usuario['perfil_slug'] ?? '') === 'administradores' && admin_autorizar($usuario, 'admin-atualizacoes');
}

function dashboard_ajax_demo_pacote(bool $importar): void
{
	global $_GESTOR, $_BANCO;
	$erro = ['status' => 'error', 'message' => gestor_variaveis(['id' => 'demo-package-error', 'modulo' => 'dashboard'])];
	$_GESTOR['ajax-json'] = $erro;
	if (!dashboard_demo_pacote_pode() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
	if (!gestor_csrf_validar(seguranca_csrf_token_requisicao())) return;
	require_once __DIR__ . '/../../bibliotecas/demo-pacote.php';
	$arquivo = $_FILES['package'] ?? [];
	if (($arquivo['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($arquivo['tmp_name'] ?? null)
		|| !is_uploaded_file($arquivo['tmp_name'])) return;
	try {
		$bytes = file_get_contents($arquivo['tmp_name'], false, null, 0, DemoPacote::MAX_ARQUIVO + 1);
		if ($bytes === false) return;
		$resultado = $importar
			? DemoPacote::importar($_BANCO['conexao'], $_GESTOR['contents-path'], $bytes,
				(string)($_POST['scope'] ?? ''), (int)$_GESTOR['usuario-id'])
			: DemoPacote::previa(DemoPacote::ler($bytes));
		if ($importar) {
			$resultado['css'] = !demo_pacote_recompilar($resultado['css'], rtrim($_GESTOR['ROOT_PATH'], '/\\'),
				$_GESTOR['AUTH_PATH_SERVER'] . '/.env');
		}
		$_GESTOR['ajax-json'] = ['status' => 'success', 'data' => $resultado];
	} catch (UnexpectedValueException | LengthException | JsonException) {
		// The response excludes untrusted package data.
	} catch (Throwable $e) {
		error_log('Conn2Flow demo import: ' . get_class($e));
	}
}

dashboard_start();

?>

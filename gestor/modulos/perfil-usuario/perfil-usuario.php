<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'perfil-usuario';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/perfil-usuario.json'), true);

/**
 * REQ-353 (C-MODBC-002): escapa para HTML um valor digitado pelo visitante ou gravado pelo usuário
 * antes de entrar em alerta (renderizado com `innerHTML`), texto ou atributo `value="…"`. Desarma
 * também o marcador de variável `@[[`, que o pipeline de página ainda resolveria.
 *
 * @param mixed $valor Valor bruto.
 * @return string
 */
function perfil_usuario_html($valor){
	return str_replace('[', '&#91;', htmlspecialchars(is_scalar($valor) ? (string)$valor : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * REQ-353 (C-CSRF-002): todas as ações AJAX do perfil gravam (2FA, login social, sessões, tokens de
 * API, exclusão de conta) e o `perfil-usuario.js` as envia só por POST, com o token via `global.js`.
 * Função PURA: qualquer `ajax-opcao` em método diferente de POST é recusada.
 *
 * @param string $metodo Método HTTP.
 * @return bool true quando a requisição deve ser recusada.
 */
function perfil_usuario_ajax_metodo_recusar($metodo){
	return strtoupper((string)$metodo) !== 'POST';
}

/**
 * Avalia o CAPTCHA das telas de autenticação e informa quando o Google v2 deve assumir o fluxo.
 * O callable existe para que os testes cubram a máquina de estados sem acessar serviços externos.
 */
function perfil_usuario_captcha_avaliar(array $acesso, string $action, ?callable $validar = null): array{
	global $_CONFIG;

	$provider = $_CONFIG['captcha-provider'] ?? (!empty($_CONFIG['usuario-recaptcha-active']) ? 'google-recaptcha' : 'none');
	$captchaExigido = $provider === 'cloudflare-turnstile'
		|| ($provider === 'google-recaptcha' && ($acesso['status'] ?? 'livre') != 'livre');

	if(!$captchaExigido) return ['status' => 'valid'];

	if($validar === null){
		gestor_incluir_biblioteca('seguranca');
		$validar = 'gestor_captcha_validar';
	}

	$v2Ativo = $provider === 'google-recaptcha' && !empty($_CONFIG['usuario-recaptcha-v2-active']);
	$v2Token = $_POST['g-recaptcha-response'] ?? '';

	if($v2Ativo && is_string($v2Token) && trim($v2Token) !== ''){
		return $validar(null, ['v2' => true])
			? ['status' => 'valid', 'version' => 'v2']
			: ['status' => 'require_v2'];
	}

	if($validar(null, ['action' => $action])) return ['status' => 'valid', 'version' => 'v3'];

	return ['status' => $v2Ativo ? 'require_v2' : 'invalid'];
}

/** Inclui somente os assets do degrau de CAPTCHA que a resposta atual precisa renderizar. */
function perfil_usuario_captcha_assets(array $acesso, bool $exigirV2 = false): void{
	global $_CONFIG, $_GESTOR;

	$provider = $_CONFIG['captcha-provider'] ?? (!empty($_CONFIG['usuario-recaptcha-active']) ? 'google-recaptcha' : 'none');
	if($provider === 'cloudflare-turnstile'){
		$_GESTOR['javascript-vars']['turnstileSiteKey'] = $_CONFIG['turnstile-site-key'] ?? '';
		$_GESTOR['javascript-vars']['turnstileMode'] = $_CONFIG['turnstile-mode'] ?? 'managed';
		gestor_pagina_javascript_incluir('<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>');
		return;
	}

	if($provider !== 'google-recaptcha' || ($acesso['status'] ?? 'livre') == 'livre') return;

	if($exigirV2){
		$_GESTOR['javascript-vars']['googleRecaptchaV2Required'] = true;
		$_GESTOR['javascript-vars']['googleRecaptchaV2Site'] = $_CONFIG['usuario-recaptcha-v2-site'] ?? '';
		gestor_pagina_javascript_incluir('<script src="https://www.google.com/recaptcha/api.js?render=explicit" async defer></script>');
		return;
	}

	$_GESTOR['javascript-vars']['googleRecaptchaActive'] = true;
	$_GESTOR['javascript-vars']['googleRecaptchaSite'] = $_CONFIG['usuario-recaptcha-site'] ?? '';
	gestor_pagina_javascript_incluir('<script src="https://www.google.com/recaptcha/api.js?render='.htmlspecialchars($_GESTOR['javascript-vars']['googleRecaptchaSite'], ENT_QUOTES, 'UTF-8').'"></script>');
}

function perfil_usuario_area_restrita(){
	global $_GESTOR;
	global $_CONFIG;

	// req-120: a tela roda dentro do painel administrativo Tailwind. Sem o bundle, o compilador
	// avisa que o layout emite `display` sob variante responsiva e a concatenação de sidecars pode
	// inverter desktop/mobile (finding F3 do review de 2026-08-15).
	$_GESTOR['tailwind-page-bundle'] = true;

	if(isset($_REQUEST['_gestor-restrict-area-atualizar'])){
		$querystring = (isset($_REQUEST['_gestor-restrict-area-querystring']) ? banco_escape_field($_REQUEST['_gestor-restrict-area-querystring']) : '');
		
		$redirect = gestor_querystring_variavel($querystring,'redirect');
		$querystring = gestor_querystring_remover_variavel($querystring,'redirect');
		
		// REQ-379: a mesma conferência das ações em AJAX, que conta a tentativa antes de olhar a senha. A confirmação
		// anterior sai antes: aqui a senha enviada é sempre conferida e o prazo recomeça.
		
		gestor_incluir_biblioteca('usuario');
		usuario_autorizacao_provisoria(Array('invalidar' => true));
		$resultado = usuario_reautenticar(is_string($_REQUEST['senha'] ?? null) ? $_REQUEST['senha'] : null);
		
		if($resultado['ok']) gestor_redirecionar($redirect,$querystring);
		
		if($resultado['code'] === 'REAUTH_BLOCKED'){
			sleep(3);
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-password-invalid-finish'))
			));
			
			perfil_usuario_signout();
		}
		
		if($resultado['code'] === 'REAUTH_INVALID'){
			sleep(3);
			
			$usuarios_tokens = banco_select_name('senha_incorreta_tentativas', 'usuarios_tokens',
				"WHERE pubID='".banco_escape_field($_GESTOR['usuario-token-id'])."'");
			$restantes = max(0, (int)$_CONFIG['usuario-maximo-senhas-invalidas'] - (int)($usuarios_tokens[0]['senha_incorreta_tentativas'] ?? 0));
			$msg = modelo_var_troca_tudo(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-password-invalid')),"#tentativas#",$restantes);
		} else {
			$msg = perfil_usuario_reautenticacao_mensagem($resultado['code']);
		}
		
		interface_alerta(Array(
			'redirect' => true,
			'msg' => $msg
		));
		
		gestor_redirecionar('restrict-area/?redirect='.urlencode($redirect).(existe($querystring) ? '&'.$querystring:''));
	}
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Alterar dados do formulário de validação
	
	$queryString = gestor_querystring();
	
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#form-action#",$_GESTOR['url-raiz'].'restrict-area/');
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#form-querystring#",$queryString);
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#form-button-title#",gestor_variaveis(Array('modulo' => 'interface','id' => 'form-button-title')));
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#form-button-value#",gestor_variaveis(Array('modulo' => 'interface','id' => 'form-button-value')));
	
	// ===== Incluir componentes
	
	interface_componentes_incluir(Array(
		'componente' => Array(
			'modal-carregamento',
			'modal-alerta',
		)
	));

	// ===== Validação do formulário
	
	$formulario['validacao'] = Array(
		Array(
			'regra' => 'texto-obrigatorio',
			'campo' => 'senha',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
		),
	'resources' => [
		'pt-br' => [
			'layouts' => [],
			'pages' => [
			    [
			        'name' => 'Acessar Sistema',
			        'id' => 'acessar-sistema',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'signin/',
			        'type' => 'system',
			        'option' => 'signin',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '1a28df4eb15690a1a94815ac85e7d7b2',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '1a28df4eb15690a1a94815ac85e7d7b2',
			        ],
			    ],
			    [
			        'name' => 'Sair Sistema',
			        'id' => 'sair-sistema',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'signout/',
			        'type' => 'system',
			        'option' => 'signout',
			        'version' => '1.0',
			        'checksum' => [
			            'html' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => 'd41d8cd98f00b204e9800998ecf8427e',
			        ],
			    ],
			    [
			        'name' => 'Perfil Usuário',
			        'id' => 'perfil-usuario',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'perfil-usuario/',
			        'type' => 'system',
			        'option' => 'editar',
			        'root' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '409c497b763a304093568e3c7f7e417a',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '409c497b763a304093568e3c7f7e417a',
			        ],
			    ],
			    [
			        'name' => 'Área Restrita',
			        'id' => 'Area-restrita',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'restrict-area/',
			        'type' => 'system',
			        'option' => 'area-restrita',
			        'version' => '1.0',
			        'checksum' => [
			            'html' => 'b106ef13fa11754052fb9a31122c643c',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => 'b106ef13fa11754052fb9a31122c643c',
			        ],
			    ],
			    [
			        'name' => 'Validar Usuário',
			        'id' => 'validar-usuario',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'validate-user/',
			        'type' => 'system',
			        'option' => 'validar-usuario',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => 'df58b7e5c554fb44a338c46b5bc2f8a6',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => 'df58b7e5c554fb44a338c46b5bc2f8a6',
			        ],
			    ],
			    [
			        'name' => 'Esqueceu a Senha',
			        'id' => 'esqueceu-a-senha',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'forgot-password/',
			        'type' => 'system',
			        'option' => 'forgot-password',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '36252affc726b0a003349db772ffe552',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '36252affc726b0a003349db772ffe552',
			        ],
			    ],
			    [
			        'name' => 'Esqueceu a Senha Email Enviado',
			        'id' => 'esqueceu-a-senha-email-enviado',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'forgot-password-confirmation/',
			        'type' => 'system',
			        'option' => 'forgot-password-confirmation',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '100a56701ff0b6d915e3cf9e3f2791c8',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '100a56701ff0b6d915e3cf9e3f2791c8',
			        ],
			    ],
			    [
			        'name' => 'Redefinir Senha',
			        'id' => 'redefinir-senha',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'redefine-password/',
			        'type' => 'system',
			        'option' => 'redefine-password',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '920fbd11ee6d54345028e33ac3d7599c',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '920fbd11ee6d54345028e33ac3d7599c',
			        ],
			    ],
			    [
			        'name' => 'Redefinir Senha Confirmação',
			        'id' => 'redefinir-senha-confirmacao',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'redefine-password-confirmation/',
			        'type' => 'system',
			        'option' => 'redefine-password-confirmation',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '1e674e0f0326986bb2b77ec4130490ae',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '1e674e0f0326986bb2b77ec4130490ae',
			        ],
			    ],
			    [
			        'name' => 'Cadastrar no Sistema',
			        'id' => 'cadastrar-no-sistema',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'signup/',
			        'type' => 'system',
			        'option' => 'signup',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '62ae3b0260aed09055dbd0cd3ff7f33e',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '62ae3b0260aed09055dbd0cd3ff7f33e',
			        ],
			    ],
			    [
			        'name' => 'Confirmação de Email',
			        'id' => 'confirmacao-de-email',
			        'layout' => 'layout-pagina-sem-permissao',
			        'path' => 'email-confirmation/',
			        'type' => 'system',
			        'option' => 'confirmacao-email',
			        'without_permission' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '589314427de8eec6b99dcffb571ce7cb',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '589314427de8eec6b99dcffb571ce7cb',
			        ],
			    ],
			],
			'components' => [],
		],
	],
	);
	
	interface_formulario_validacao($formulario);
}

function perfil_usuario_editar(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do

	// REQ-353 C-AUTH-002 (defesa em profundidade): "Meu perfil" só edita o próprio usuário logado,
	// nunca um id vindo da requisição.
	$usuarioLogado = gestor_usuario();
	$id = isset($usuarioLogado['id']) && $usuarioLogado['id'] !== '' ? banco_escape_field((string)$usuarioLogado['id']) : $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para editar.
	
	$camposBanco = Array(
		'id_usuarios_perfis',
		'nome_conta',
		'nome',
		'email',
		'usuario',
		'primeiro_nome',
		'ultimo_nome',
		'nome_do_meio',
	);
	
	$camposBancoPadrao = Array(
		$modulo['tabela']['status'],
		$modulo['tabela']['versao'],
		$modulo['tabela']['data_criacao'],
		$modulo['tabela']['data_modificacao'],
	);
	
	$camposBancoEditar = array_merge($camposBanco,$camposBancoPadrao);
	$camposBancoAntes = $camposBanco;
	
	// ===== Mudar Campos parâmetros iniciais
	
	$mudarCampos = Array('nome','email','usuario','senha');
	$mudarCampo = false;
	$mudarCampoBanco = false;

	// ===== REQ-377: em sessão limitada a página abre, mas nada é gravado.

	if(isset($_GESTOR['atualizar-banco']) && admin_sessao_limitada($usuarioLogado)){
		unset($_GESTOR['atualizar-banco']);
		http_response_code(403);
		interface_alerta(Array('msg' => perfil_usuario_2fa_pendente_mensagem()));
	}

	// ===== Gravar Atualizações no Banco
	
	if(isset($_GESTOR['atualizar-banco'])){
		// ===== Verificar qual campo está sendo mudado
		
		foreach($mudarCampos as $mc){
			if(isset($_REQUEST['mudar-'.$mc.'-banco'])){
				$mudarCampoBanco = $mc;
			}
		}
		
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
		
		if($mudarCampoBanco){
			if(!usuario_autorizacao_provisoria(Array(
				'verificar' => true,
			))){
				$alerta = gestor_variaveis(Array('modulo' => 'usuarios','id' => 'alert-authorization-provisory-not-defined'));
				
				interface_alerta(Array(
					'redirect' => true,
					'msg' => $alerta
				));
				
				gestor_redirecionar_raiz();
			}
		}
		
		// ===== Validação de campos obrigatórios
		
		switch($mudarCampoBanco){
			case 'nome':
				$campos_obrigatorios['campos'][] = Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-name-label')),
				);
			break;
			case 'email':
				$campos_obrigatorios['campos'][] = Array(
					'regra' => 'email-obrigatorio',
					'campo' => 'email',
					'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-label')),
				);
			break;
			case 'usuario':
				$campos_obrigatorios['campos'][] = Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'usuario',
					'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-user-label')),
				);
			break;
			case 'senha':
				$campos_obrigatorios['campos'][] = Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'senha',
					'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-password-label')),
					'min' => 12,
				);
			break;
		}
		
		interface_validacao_campos_obrigatorios($campos_obrigatorios);
		
		// ===== Verificar se os campos enviados não existem no banco de dados
		
		switch($mudarCampoBanco){
			case 'usuario':
				$exiteUsuario = interface_verificar_campos(Array(
					'campo' => 'usuario',
					'valor' => banco_escape_field($_REQUEST['usuario']),
				));
				
				if($exiteUsuario){
					$alerta = gestor_variaveis(Array('modulo' => 'usuarios','id' => 'alert-there-is-a-field'));
					$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-user-label')));
					$alerta = modelo_var_troca($alerta,"#value#",perfil_usuario_html($_REQUEST['usuario'] ?? ''));
					
					interface_alerta(Array(
						'redirect' => true,
						'msg' => $alerta
					));
					
					gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
				}
			break;
			case 'email':
				$exiteEmail = interface_verificar_campos(Array(
					'campo' => 'email',
					'valor' => banco_escape_field($_REQUEST['email']),
				));
				
				if($exiteEmail){
					$alerta = gestor_variaveis(Array('modulo' => 'usuarios','id' => 'alert-there-is-a-field'));
					$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-label')));
					$alerta = modelo_var_troca($alerta,"#value#",perfil_usuario_html($_REQUEST['email'] ?? ''));
					
					interface_alerta(Array(
						'redirect' => true,
						'msg' => $alerta
					));
					
					gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
				}
			break;
		}
		
		// ===== Valores padrões da tabela e regras para o campo nome
		
		$editar = Array(
			'tabela' => $modulo['tabela']['nome'],
			'extra' => "WHERE ".$modulo['tabela']['id']."='".$id."' AND ".$modulo['tabela']['status']."!='D'",
		);
		
		switch($mudarCampoBanco){
			case 'nome':
				$campo_nome = "nome"; $request_name = 'nome'; $alteracoes_name = 'name'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
			break;
		}
		
		// ===== Gerar hash da senha
		
		switch($mudarCampoBanco){
			case 'senha':
				$senha = banco_escape_field($_REQUEST['senha']);
				
				$senhaHash = password_hash($senha, PASSWORD_ARGON2ID, [
					'memory_cost' => 65536,
					'time_cost' => 4,
					'threads' => 2,
				]);
			break;
		}
		
		// ===== Separar os nomes (primeiro, do meio e último)
		
		switch($mudarCampoBanco){
			case 'nome':
				$nome = banco_escape_field($_REQUEST['nome']);
				
				$nomes = explode(' ',$nome);
				
				if(count($nomes) > 2){
					for($i=0;$i<count($nomes);$i++){
						if($i==0){
							$primeiro_nome = $nomes[$i];
						} else if($i==count($nomes) - 1){
							$ultimo_nome = $nomes[$i];
						} else {
							$nome_do_meio .= (isset($nome_do_meio) ? ' ':'') . $nomes[$i];
						}
					}
				} else if(count($nomes) > 1){
					$primeiro_nome = $nomes[0];
					$ultimo_nome = $nomes[1];
				} else {
					$primeiro_nome = $nomes[0];
				}
			break;
		}
		
		// ===== Atualização dos demais campos.
		
		switch($mudarCampoBanco){
			case 'nome':
				$campo_nome = "primeiro_nome"; $request_name = $campo_nome; $alteracoes_name = 'first-name'; if(banco_select_campos_antes($campo_nome) != (isset($$campo_nome) ? $$campo_nome : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($$campo_nome) ? "'".$$campo_nome."'" : 'NULL');}
				$campo_nome = "ultimo_nome"; $request_name = $campo_nome; $alteracoes_name = 'last-name'; if(banco_select_campos_antes($campo_nome) != (isset($$campo_nome) ? $$campo_nome : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($$campo_nome) ? "'".$$campo_nome."'" : 'NULL');}
				$campo_nome = "nome_do_meio"; $request_name = $campo_nome; $alteracoes_name = 'middle-name'; if(banco_select_campos_antes($campo_nome) != (isset($$campo_nome) ? $$campo_nome : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($$campo_nome) ? "'".$$campo_nome."'" : 'NULL');}
			break;
			case 'email':
				$campo_nome = "email"; $request_name = $campo_nome; $alteracoes_name = $campo_nome; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
			break;
			case 'usuario':
				$campo_nome = "usuario"; $request_name = $campo_nome; $alteracoes_name = 'user'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
			break;
			case 'senha':
				$campo_nome = "senha"; $alteracoes_name = 'password'; $editar['dados'][] = $campo_nome."='" . $senhaHash . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label');
			break;
		}
		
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
			$editar = false;
			
			// ===== Incluir no histórico as alterações.
			
			interface_historico_incluir(Array(
				'alteracoes' => $alteracoes,
			));
			
			// ===== Pegar dados do usuário token atual.
			
			$tokenPubId = $_GESTOR['usuario-token-id'];
			
			$usuarios_tokens = banco_select_name
			(
				banco_campos_virgulas(Array(
					//'fingerprint',
					'expiration',
				))
				,
				"usuarios_tokens",
				"WHERE pubID='".$tokenPubId."'"
			);
			
			//$fingerprint = $usuarios_tokens[0]['fingerprint'];
			$expiration = $usuarios_tokens[0]['expiration'];
			$metodoLogin = usuario_token_metodo_login($tokenPubId); // REQ-326
			
			// ===== Remover todos os usuários tokens do usuário atual.
			
			$usuarioAtual = gestor_usuario();
			$id_usuarios = $usuarioAtual['id_usuarios'];
			
			banco_delete
			(
				"usuarios_tokens",
				"WHERE id_usuarios='".$id_usuarios."'"
			);
			
			// ===== Renovar o usuário token deste usuário.
			
			if((int)$expiration > 0){
				usuario_gerar_token_autorizacao(Array(
					'id_usuarios' => $id_usuarios,
					'metodo_login' => $metodoLogin,
					//'fingerprint' => $fingerprint,
				));
			} else {
				usuario_gerar_token_autorizacao(Array(
					'id_usuarios' => $id_usuarios,
					'metodo_login' => $metodoLogin,
					//'fingerprint' => $fingerprint,
					'sessao' => true,
				));
			}
			
			// REQ-384: a senha nova não revoga as chaves de acesso.
			
			$avisoChaves = $mudarCampoBanco === 'senha' ? perfil_usuario_passkeys_senha_aviso($id_usuarios) : '';
			if($avisoChaves !== '') interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var('password-changed-ok').' '.$avisoChaves));
			
			// ===== Habilitar o browser fingerprint.
			
			//gestor_sessao_variavel('browser-fingerprint',true);
		}
		
		// ===== Invalidar a autorização provisória
		
		usuario_autorizacao_provisoria(Array('invalidar' => true));
		
		// ===== Reler URL.
		
		gestor_reload_url();
	}
	
	// ===== Inclusão Módulo JS

	gestor_pagina_javascript_incluir();

	// ===== Bundle canônico do Tailwind (req-118)
	//
	// O layout emite `display` sob variante responsiva (`lg:block`, `lg:hidden`, `sm:inline`) e o
	// compilador avisa que concatenar sidecars nesse cenário pode inverter desktop/mobile — é o
	// finding F3 do review de 2026-08-15. Com o bundle, layout, componentes e página compilam num
	// CSS só e a ordem global das utilities fica preservada.

	$_GESTOR['tailwind-page-bundle'] = true;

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
		$id_usuarios_perfis = (isset($retorno_bd['id_usuarios_perfis']) ? $retorno_bd['id_usuarios_perfis'] : '');
		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		$nome_conta = (isset($retorno_bd['nome_conta']) ? $retorno_bd['nome_conta'] : '');
		$email = (isset($retorno_bd['email']) ? $retorno_bd['email'] : '');
		$usuario = (isset($retorno_bd['usuario']) ? $retorno_bd['usuario'] : '');
		$primeiro_nome = (isset($retorno_bd['primeiro_nome']) ? $retorno_bd['primeiro_nome'] : '');
		$ultimo_nome = (isset($retorno_bd['ultimo_nome']) ? $retorno_bd['ultimo_nome'] : '');
		$nome_do_meio = (isset($retorno_bd['nome_do_meio']) ? $retorno_bd['nome_do_meio'] : '');
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#user-profile#',perfil_usuario_html(interface_formatar_dado(Array(
			'dado' => $id_usuarios_perfis,
			'formato' => Array(
				'id' => 'outraTabela',
				'tabela' => Array(
					'nome' => 'usuarios_perfis',
					'campo_trocar' => 'nome',
					'campo_referencia' => 'id_usuarios_perfis',
				),
			),
		))));
		
		// REQ-353 C-MODBC-002: dados gravados pelo próprio usuário entram em `value="…"`.
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome_conta#',perfil_usuario_html($nome_conta));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',perfil_usuario_html($nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#email#',perfil_usuario_html($email));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#usuario#',perfil_usuario_html($usuario));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#primeiro_nome#',perfil_usuario_html($primeiro_nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#ultimo_nome#',perfil_usuario_html($ultimo_nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome_do_meio#',perfil_usuario_html($nome_do_meio));
		
		// ===== Mudar ou não a senha
		
		foreach($mudarCampos as $mc){
			if(isset($_REQUEST['mudar-'.$mc])){
				$mudarCampo = $mc;
			} else {
				$cel_nome = $mc.'-campos'; $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','');
			}
		}

		// ===== Aba Segurança (req-030): 2FA e contas sociais

		perfil_usuario_editar_seguranca();

		// ===== Aba Sessões & Dispositivos (req-118)

		perfil_usuario_editar_sessoes();

		// ===== Aba Chaves de API (req-119)

		perfil_usuario_editar_api_tokens();

		// ===== REQ-364: foto de perfil (Dados Pessoais) e aba Personalizações

		perfil_usuario_editar_avatar();
		perfil_usuario_editar_personalizacoes();

		// A aba só aparece para quem pode usar a API; sem isso o usuário veria uma aba que não
		// mostra nada e não explica por quê.
		if(empty($_GESTOR['perfil-api-tokens-visivel'])){
			$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'],'<!-- aba-api-tokens < -->','<!-- aba-api-tokens > -->');
		} else {
			$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'<!-- aba-api-tokens < -->','');
			$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'<!-- aba-api-tokens > -->','');
		}

		// ===== Privacidade e exclusão de conta (REQ-323)

		$_GESTOR['pagina'] = perfil_usuario_privacidade_aplicar($_GESTOR['pagina'], (int)(gestor_usuario()['id_usuarios'] ?? 0));

		// ===== Dicionário do runtime do painel (req-118)
		//
		// Só os textos que o JS escreve sozinho (força de senha e confirmações de revogação); tudo
		// que o PHP já renderiza continua vindo pronto no HTML.

		$_GESTOR['javascript-vars']['perfilUsuario'] = Array(
			'password-strength-empty' => perfil_usuario_seguranca_var('password-strength-empty'),
			'password-strength-weak' => perfil_usuario_seguranca_var('password-strength-weak'),
			'password-strength-fair' => perfil_usuario_seguranca_var('password-strength-fair'),
			'password-strength-good' => perfil_usuario_seguranca_var('password-strength-good'),
			'password-strength-strong' => perfil_usuario_seguranca_var('password-strength-strong'),
			'sessions-revoke-confirm' => perfil_usuario_seguranca_var('sessions-revoke-confirm'),
			'sessions-revoke-others-confirm' => perfil_usuario_seguranca_var('sessions-revoke-others-confirm'),
			'sessions-revoke-error' => perfil_usuario_seguranca_var('sessions-revoke-error'),
			'api-tokens-name-required' => perfil_usuario_seguranca_var('api-tokens-name-required'),
			'api-tokens-scopes-required' => perfil_usuario_seguranca_var('api-tokens-scopes-required'),
			'api-tokens-create-error' => perfil_usuario_seguranca_var('api-tokens-create-error'),
			'api-tokens-revoke-confirm' => perfil_usuario_seguranca_var('api-tokens-revoke-confirm'),
			'api-tokens-revoke-error' => perfil_usuario_seguranca_var('api-tokens-revoke-error'),
			'api-tokens-valid-until' => perfil_usuario_seguranca_var('api-tokens-valid-until'),
			'api-tokens-valid-forever' => perfil_usuario_seguranca_var('api-tokens-valid-forever'),
			'reauth-cancelled' => perfil_usuario_seguranca_var('reauth-cancelled'),
			'api-tokens-copied' => perfil_usuario_seguranca_var('api-tokens-copied'),
			'api-tokens-status-revogado' => perfil_usuario_seguranca_var('api-tokens-status-revogado'),
			'recovery-codes-title' => perfil_usuario_seguranca_var('recovery-codes-title'),
			'recovery-codes-help' => perfil_usuario_seguranca_var('recovery-codes-help'),
			// REQ-364: foto de perfil e Personalizações.
			'avatar-remove-confirm' => perfil_usuario_seguranca_var('avatar-remove-confirm'),
			'avatar-error' => perfil_usuario_seguranca_var('avatar-error'),
			'avatar-error-type' => perfil_usuario_seguranca_var('avatar-error-type'),
			'avatar-error-size' => perfil_usuario_seguranca_var('avatar-error-size'),
			'avatar-error-not-image' => perfil_usuario_seguranca_var('avatar-error-not-image'),
			'avatar-error-invalid-path' => perfil_usuario_seguranca_var('avatar-error-invalid-path'),
			'prefs-saved' => perfil_usuario_seguranca_var('prefs-saved'),
			'prefs-error' => perfil_usuario_seguranca_var('prefs-error'),
		);

		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		// req-120: o painel roda em Tailwind puro — a etiqueta de status precisa sair no vocabulário
		// dele, senão vira texto sem estilo dentro da tabela de metadados.
		if(isset($retorno_bd[$modulo['tabela']['status']])){
			$statusAtual = $retorno_bd[$modulo['tabela']['status']];
			$statusHtml = '';

			if($statusAtual == 'A'){
				$statusHtml = perfil_usuario_etiqueta_status('field-status-active','bg-emerald-50 text-emerald-700');
			} else if($statusAtual == 'I'){
				$statusHtml = perfil_usuario_etiqueta_status('field-status-inactive','bg-amber-50 text-amber-700');
			}

			$metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => $statusHtml);
		}
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Gestor adicionar variáveis globais de outro módulo.
	
	gestor_pagina_variaveis_modulos(Array(
		'modulosExtra' => Array(
			'usuarios',
		),
	));
	
	// ===== Interface editar finalizar opções
	
	$_GESTOR['interface']['editar']['finalizar'] = Array(
		'id' => $id,
		'metaDados' => $metaDados,
		'removerNaoAlterarId' => true,
		'banco' => Array(
			'nome' => $modulo['tabela']['nome'],
			'id' => $modulo['tabela']['id'],
			'status' => $modulo['tabela']['status'],
		)
	);
	
	// ===== Remover botão editar senão precisar e obrigar fornecer senha
	
	if(!$mudarCampo){
		$_GESTOR['interface']['editar']['finalizar']['removerBotaoEditar'] = true;
	} else {
		usuario_autorizacao_provisoria(Array(
			'verificarModal' => Array(
				'cancelarUrl' => 'perfil-usuario/',
				'autorizadoUrl' => 'perfil-usuario/',
				'autorizadoUrlQuerystring' => 'mudar-'.$mudarCampo.'=sim',
			),
		));
	}
	
	// ===== Formulário validação conforme necessidade.
	
	switch($mudarCampo){
		case 'nome':
			$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
				'regra' => 'texto-obrigatorio',
				'campo' => 'nome',
				'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-name-label')),
			);
		break;
		case 'usuario':
			$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
				'regra' => 'texto-obrigatorio-verificar-campo',
				'campo' => 'usuario',
				'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-user-label')),
				'regrasExtra' => Array(
					Array(
						'regra' => 'regexPermited',
						'regex' => '/^[a-z][a-z0-9]+(\.[a-z0-9]{2,})*([@]?([a-z0-9]{2,}\.)*[a-z0-9]{2,})*$/gi',
						'regexPermitedChars' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'user-permited-chars')),
					)
				),
			);
		break;
		case 'email':
			$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
				'regra' => 'email-comparacao-verificar-campo',
				'campo' => 'email',
				'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-label')),
				'identificador' => 'email',
				'comparcao' => Array(
					'id' => 'email-2',
					'campo-1' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-label')),
					'campo-2' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-2-label')),
				)
			);
			$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
				'regra' => 'email-comparacao',
				'campo' => 'email-2',
				'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-2-label')),
				'identificador' => 'email-2',
				'comparcao' => Array(
					'id' => 'email',
					'campo-1' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-label')),
					'campo-2' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-email-2-label')),
				)
			);
		break;
		case 'senha':
			$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
				'regra' => 'senha-comparacao',
				'campo' => 'senha',
				'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-password-label')),
				'identificador' => 'senha',
				'comparcao' => Array(
					'id' => 'senha-2',
					'campo-1' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-password-label')),
					'campo-2' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-password-2-label')),
				)
			);
			$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
				'regra' => 'senha-comparacao',
				'campo' => 'senha-2',
				'label' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-password-2-label')),
				'identificador' => 'senha-2',
				'comparcao' => Array(
					'id' => 'senha',
					'campo-1' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-password-label')),
					'campo-2' => gestor_variaveis(Array('modulo' => 'usuarios','id' => 'form-password-2-label')),
				)
			);
		break;
	}
}

// ===== Rota de Segurança (req-030) =====

/**
 * Atalho para variáveis de idioma do módulo perfil-usuario.
 */
function perfil_usuario_seguranca_var($id){
	global $_GESTOR;
	return gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $id));
}

/**
 * Rótulo do método de login de uma sessão (REQ-326). Método sem rótulo conhecido devolve ''.
 *
 * @param string $metodoBase Método sem o sufixo `+2fa` (`usuario_metodo_login_partes`).
 * @return string
 */
function perfil_usuario_sessao_metodo_rotulo($metodoBase){
	$variaveis = Array(
		'password' => 'sessions-method-password',
		'email_code' => 'sessions-method-email-code',
		'oauth_google' => 'sessions-method-google',
		'oauth_meta' => 'sessions-method-meta',
		'signup' => 'sessions-method-signup',
		'distributed' => 'sessions-method-distributed',
		'passkey' => 'sessions-method-passkey',
	);

	if(!is_string($metodoBase) || !isset($variaveis[$metodoBase])) return '';

	return (string)perfil_usuario_seguranca_var($variaveis[$metodoBase]);
}

// ===== Blocos de interface do módulo (req-118/119/120) =====
//
// NENHUM HTML é escrito aqui. Todo markup vive no Sistema de Recursos, em
// `resources/<lang>/components/perfil-usuario-*`, e as classes utilitárias vivem nas VARIÁVEIS do
// sistema (`perfil-usuario.json`), resolvidas como `@[[classe-…]]@` dentro do próprio componente.
// Isso mantém o visual editável por instalação (componente e variável são dados de banco) e mantém
// o compilador Tailwind enxergando tudo — o JSON do módulo é declarado em `tailwind_sources`.
//
// O papel do PHP passou a ser só decidir QUAIS blocos entram e com que valores.

/**
 * Carrega um componente do próprio módulo.
 *
 * @param string $id Id do componente.
 *
 * @return string HTML do componente, ou vazio quando ele ainda não foi sincronizado.
 */
function perfil_usuario_componente($id){
	global $_GESTOR;

	$html = gestor_componente(Array(
		'id' => $id,
		'modulo' => $_GESTOR['modulo-id'],
	));

	return is_string($html) ? $html : '';
}

/**
 * Extrai um bloco nomeado de um componente.
 *
 * O componente guarda TODAS as variantes de uma tela e o PHP escolhe qual usar. Extrair em vez de
 * concatenar é o que permite ao operador editar qualquer variante sem tocar em código.
 *
 * @param string $html HTML do componente.
 * @param string $bloco Nome do bloco delimitado por `<!-- nome < -->` e `<!-- nome > -->`.
 *
 * @return string Conteúdo do bloco.
 */
function perfil_usuario_bloco($html,$bloco){
	return modelo_tag_val($html,'<!-- '.$bloco.' < -->','<!-- '.$bloco.' > -->');
}

/** Remove um bloco nomeado, deixando o restante intacto. */
function perfil_usuario_bloco_remover($html,$bloco){
	return modelo_tag_in($html,'<!-- '.$bloco.' < -->','<!-- '.$bloco.' > -->','');
}

/** Mantém um bloco nomeado, removendo apenas os marcadores. */
function perfil_usuario_bloco_manter($html,$bloco){
	return modelo_tag_in($html,'<!-- '.$bloco.' < -->','<!-- '.$bloco.' > -->',perfil_usuario_bloco($html,$bloco));
}

/**
 * Monta o alternador entre login por senha e login por código de e-mail (req-120).
 *
 * O contrato com o JS não mudou: `.login-method-toggle`, `data-method` e a classe `active` continuam
 * sendo o que o `perfil-usuario.js` lê para trocar de modo.
 */
function perfil_usuario_login_method_switch($labelSenha,$labelEmail){
	$bloco = perfil_usuario_bloco(perfil_usuario_componente('perfil-usuario-login-metodos'),'switch');

	$bloco = modelo_var_troca($bloco,'#label-senha#',$labelSenha);
	$bloco = modelo_var_troca($bloco,'#label-email#',$labelEmail);

	return $bloco;
}

/**
 * Monta o bloco de login social (req-120 / REQ-322).
 *
 * Cada provedor tem o próprio botão no componente, com o logotipo oficial em SVG inline (as telas
 * públicas não carregam webfont de ícones).
 *
 * @param array $provedores Mapa `provider => rótulo`.
 * @param bool $temLoginLocal Há login por senha/código abaixo: mostra o divisor "ou".
 * @param string|null $popup REQ-325: raiz do contexto do iframe distribuído. Com ela, cada botão abre o
 *   provedor numa janela popup (o Google e a Meta recusam abrir dentro de iframe).
 */
function perfil_usuario_login_social($provedores, $temLoginLocal = true, $popup = null){
	global $_GESTOR;

	if(!$provedores) return '';

	// REQ-322: o login social vem primeiro; o divisor "ou" só aparece quando há login local abaixo.
	$componente = perfil_usuario_componente('perfil-usuario-login-metodos');
	$conteiner = perfil_usuario_bloco($componente,'social-conteiner');
	$conteiner = $temLoginLocal
		? perfil_usuario_bloco_manter($conteiner,'social-divisor')
		: perfil_usuario_bloco_remover($conteiner,'social-divisor');

	$h = static function($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	if($popup !== null){
		$conteiner = perfil_usuario_bloco_manter($conteiner,'social-popup-aviso');
		$conteiner = modelo_var_troca($conteiner,'#social-atributos#',
			' data-distributed-popup-status="'.$h($popup.'signin/?distributed_oauth=status').'"'
			.' data-distributed-popup-done="'.$h($popup.'signin/?distributed_oauth=done').'"');
	} else {
		$conteiner = perfil_usuario_bloco_remover($conteiner,'social-popup-aviso');
		$conteiner = modelo_var_troca($conteiner,'#social-atributos#','');
	}

	foreach($provedores as $provider => $rotulo){
		$botao = perfil_usuario_bloco($componente,'social-botao-'.$provider);
		if(!$botao) continue;
		if($popup !== null){
			$url = $popup.'signin/?'.http_build_query(['distributed_oauth' => 'start', 'provider' => $provider]);
			$botao = str_replace(' data-login-social="',' data-distributed-popup="1" data-login-social="',$botao);
		} else {
			$url = $_GESTOR['url-raiz'].'social-login/?provider='.$provider;
		}
		$botao = modelo_var_troca($botao,'#url#',$h($url));
		$botao = modelo_var_troca($botao,'#rotulo#',$rotulo);

		$conteiner = modelo_var_in($conteiner,'<!-- social-botao -->',$botao);
	}

	return modelo_var_troca($conteiner,'<!-- social-botao -->','');
}

/**
 * REQ-325: no iframe distribuído, o link de cadastro abre o cadastro do Central numa nova aba.
 *
 * Dentro do iframe o `/signup/` levaria a páginas públicas que não respondem no contexto do iframe
 * (no conn2flow-site, os planos em `/pro/`). Os links marcados com `data-c2f-signup` passam a apontar
 * para a raiz do Central fora do contexto e ganham `target="_blank" rel="noopener noreferrer"`.
 *
 * @param string $html Página.
 * @param string $raiz Raiz do Central fora do contexto do iframe.
 */
function perfil_usuario_signup_nova_aba($html, $raiz){
	$href = htmlspecialchars($raiz.'signup/', ENT_QUOTES, 'UTF-8');
	return (string)preg_replace_callback('/<a\b[^>]*\bdata-c2f-signup\b[^>]*>/i', static function($m) use ($href){
		$tag = preg_replace('/\s(?:href|target|rel)="[^"]*"/i', '', $m[0]);
		return preg_replace('/^<a\b/i', '<a href="'.$href.'" target="_blank" rel="noopener noreferrer"', $tag);
	}, (string)$html);
}

/**
 * REQ-325: rotas do login social em popup, respondidas dentro do iframe distribuído.
 *
 * - `start`: devolve em JSON o endereço da popup, com código novo de uso único;
 * - `status`: diz em JSON se a popup já concluiu o login;
 * - `done`: segue o retorno da instalação deixado pela popup (só ele é aceito).
 */
function perfil_usuario_distribuido_oauth_rota($acao){
	global $_GESTOR;

	header('Cache-Control: no-store');
	// Só o próprio iframe chama estas rotas.
	if(($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin'){
		http_response_code(403);
		exit;
	}

	$raizIframe = (string)parse_url($_GESTOR['url-raiz'], PHP_URL_PATH);

	if($acao === 'done'){
		$retorno = modulo_distribuido_popup_concluir();
		if($retorno === '') gestor_redirecionar('signin/');
		header('Referrer-Policy: no-referrer');
		gestor_redirecionar($retorno, '', true);
	}

	$resposta = Array();
	if($acao === 'start'){
		gestor_incluir_biblioteca('oauth');
		$provider = is_string($_GET['provider'] ?? null) ? strtolower($_GET['provider']) : '';
		$url = oauth_provedor_disponivel($provider)
			? modulo_distribuido_popup_iniciar($provider, modulo_distribuido_popup_raiz($_GESTOR['url-raiz']), $raizIframe)
			: false;
		if(!$url) http_response_code(409);
		$resposta = $url ? Array('url' => $url) : Array('url' => null);
	} else if($acao === 'status'){
		$resposta = Array('pronto' => modulo_distribuido_popup_pronto());
	} else {
		http_response_code(404);
	}

	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($resposta, JSON_UNESCAPED_SLASHES);
	exit;
}

// ===== Exclusão de dados do usuário (REQ-323) =====

/** Caminho da página pública de exclusão no idioma corrente (o caminho é traduzido). */
function perfil_usuario_exclusao_caminho(){
	global $_GESTOR;
	return ($_GESTOR['linguagem-codigo'] ?? 'pt-br') === 'pt-br' ? 'exclusao-de-dados/' : 'data-deletion/';
}

/**
 * Cartão "Privacidade e exclusão de conta" do /perfil-usuario/: modo de confirmação (senha ou frase)
 * e trava do último administrador.
 */
function perfil_usuario_privacidade_aplicar($pagina, $id_usuarios){
	global $_GESTOR;
	gestor_incluir_biblioteca('usuario-exclusao');

	$usuario = usuario_exclusao_usuario((int)$id_usuarios);
	$impedimento = usuario_exclusao_impedimento((int)$id_usuarios);
	if($impedimento === 'last-publisher') $pagina = str_replace('@[[privacy-last-admin]]@', perfil_usuario_html(perfil_usuario_seguranca_var('privacy-error-last-publisher')), $pagina);
	$pagina = $impedimento !== ''
		? perfil_usuario_bloco_remover(perfil_usuario_bloco_manter($pagina,'excluir-bloqueado'),'excluir-acao')
		: perfil_usuario_bloco_remover(perfil_usuario_bloco_manter($pagina,'excluir-acao'),'excluir-bloqueado');

	return modelo_var_troca_tudo($pagina, Array(
		'#excluir-modo#' => usuario_exclusao_tem_senha($usuario) ? 'senha' : 'frase',
		'#excluir-instrucoes-url#' => $_GESTOR['url-raiz'].perfil_usuario_exclusao_caminho(),
	));
}

/**
 * AJAX `excluir-conta` do /perfil-usuario/: confirmação por senha (ou frase + sessão recente para
 * conta sem senha local), trava do último administrador, fluxo canônico e fim da sessão.
 */
function perfil_usuario_ajax_excluir_conta(){
	global $_GESTOR, $_CONFIG;

	$erro = function($id, $http = 200) use (&$_GESTOR){
		if($http !== 200) http_response_code($http);
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'code' => $id, 'message' => perfil_usuario_seguranca_var('privacy-error-'.$id));
	};

	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){ header('Allow: POST'); $erro('generic', 405); return; }

	gestor_incluir_biblioteca('usuario-exclusao');
	$id_usuarios = (int)(gestor_usuario()['id_usuarios'] ?? 0);
	$usuario = usuario_exclusao_usuario($id_usuarios);
	if(!$usuario || ($usuario['status'] ?? '') !== 'A'){ $erro('generic', 403); return; }

	if(usuario_exclusao_tem_senha($usuario)){
		$senha = isset($_POST['senha']) && is_string($_POST['senha']) ? $_POST['senha'] : '';
		if($senha === '' || !password_verify($senha, (string)$usuario['senha'])){ $erro('password'); return; }
	} else {
		$frase = isset($_POST['frase']) && is_string($_POST['frase']) ? trim($_POST['frase']) : '';
		if(!hash_equals(mb_strtoupper(perfil_usuario_seguranca_var('privacy-phrase')), mb_strtoupper($frase))){ $erro('phrase'); return; }
		// Conta sem senha: exige sessão aberta há pouco tempo.
		$token = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_tokens',
			'campos' => Array('data_criacao'),
			'extra' => "WHERE pubID='".banco_escape_field((string)($_GESTOR['usuario-token-id'] ?? ''))."' AND id_usuarios='".$id_usuarios."'",
		));
		if(!$token || strtotime((string)$token['data_criacao']) < time() - USUARIO_EXCLUSAO_SESSAO_RECENTE){ $erro('session'); return; }
	}

	$resultado = usuario_exclusao_executar($id_usuarios, 'self_service');
	if(!$resultado['ok']){
		$erro(Array('last-admin' => 'last-admin', 'last-publisher' => 'last-publisher', 'receipt' => 'generic')[$resultado['motivo']] ?? 'project');
		return;
	}

	// Encerra a sessão já: os tokens foram apagados pelo fluxo; falta o lado do navegador.
	gestor_sessao_del();
	foreach(Array($_CONFIG['cookie-authname'] ?? '', $_CONFIG['cookie-authprofile'] ?? '') as $cookie){
		if($cookie === '') continue;
		setcookie($cookie, '', Array('expires' => time() - 3600, 'path' => '/', 'domain' => $_SERVER['SERVER_NAME'] ?? '',
			'secure' => gestor_cookie_is_secure(), 'httponly' => true, 'samesite' => 'Lax'));
		unset($_COOKIE[$cookie]);
	}

	$_GESTOR['ajax-json'] = Array(
		'status' => 'success',
		'code' => $resultado['code'],
		'redirect' => $_GESTOR['url-raiz'].perfil_usuario_exclusao_caminho().'?code='.$resultado['code'],
	);
}

/** Página pública /exclusao-de-dados/ (/en/data-deletion/): instruções e recibo por `?code=` sem PII. */
function perfil_usuario_exclusao_de_dados(){
	global $_GESTOR;
	gestor_incluir_biblioteca('usuario-exclusao');

	$pagina = $_GESTOR['pagina'];
	$codigo = isset($_GET['code']) && is_string($_GET['code']) ? strtolower(trim($_GET['code'])) : '';
	$recibo = $codigo !== '' ? usuario_exclusao_recibo($codigo) : null;

	if($recibo){
		$status = in_array($recibo['status'], Array('concluida', 'em_andamento'), true) ? $recibo['status'] : 'em_andamento';
		$data = strtotime((string)($recibo['data_modificacao'] ?: $recibo['data_criacao']).' UTC');
		$pagina = perfil_usuario_bloco_remover(perfil_usuario_bloco_manter($pagina,'recibo'),'recibo-invalido');
		$pagina = modelo_var_troca_tudo($pagina, Array(
			'#recibo-status#' => $status,
			'#recibo-status-texto#' => htmlspecialchars(perfil_usuario_seguranca_var('data-deletion-status-'.$status), ENT_QUOTES, 'UTF-8'),
			'#recibo-codigo#' => htmlspecialchars($recibo['confirmation_code'], ENT_QUOTES, 'UTF-8'),
			'#recibo-data#' => $data ? gmdate(($_GESTOR['linguagem-codigo'] ?? '') === 'en' ? 'Y-m-d H:i' : 'd/m/Y H:i', $data).' UTC' : '—',
		));
	} else {
		$pagina = perfil_usuario_bloco_remover($pagina,'recibo');
		$pagina = $codigo !== ''
			? perfil_usuario_bloco_manter($pagina,'recibo-invalido')
			: perfil_usuario_bloco_remover($pagina,'recibo-invalido');
	}

	$logado = !empty(gestor_usuario()['id_usuarios']);
	$_GESTOR['pagina'] = modelo_var_troca_tudo($pagina, Array(
		'#perfil-url#' => $_GESTOR['url-raiz'].($logado ? 'perfil-usuario/' : 'signin/'),
		'#perfil-rotulo#' => htmlspecialchars(perfil_usuario_seguranca_var($logado ? 'data-deletion-profile-link' : 'data-deletion-signin-link'), ENT_QUOTES, 'UTF-8'),
	));
	header('Cache-Control: no-store');
	header('Referrer-Policy: no-referrer');
}

/**
 * Monta a etiqueta de status exibida nos metadados do perfil (req-120).
 *
 * Usa o mesmo bloco de etiqueta dos demais painéis, para o status não destoar do resto da tela.
 *
 * @param string $variavelInterface Id da variável de idioma no módulo `interface`.
 * @param string $cor Classes de cor da etiqueta.
 */
function perfil_usuario_etiqueta_status($variavelInterface,$cor){
	$etiqueta = perfil_usuario_bloco(perfil_usuario_componente('perfil-usuario-sessoes'),'etiqueta');

	$etiqueta = modelo_var_troca($etiqueta,'#cor#',$cor);
	$etiqueta = modelo_var_troca($etiqueta,'#texto#',gestor_variaveis(Array('modulo' => 'interface','id' => $variavelInterface)));

	return $etiqueta;
}

/** Devolve um bloco do componente de campos de 2FA das telas públicas (req-120). */
function perfil_usuario_2fa_bloco($bloco){
	return perfil_usuario_bloco(perfil_usuario_componente('perfil-usuario-2fa-campos'),$bloco);
}

/**
 * Campo de código das telas de 2FA.
 *
 * @param bool $recuperacao REQ-411: a etapa aceita código de recuperação (`XXXX-XXXX`), que não cabe em 6 caracteres.
 */
function perfil_usuario_2fa_campo_codigo($recuperacao = false){
	global $_GESTOR;
	$campo = perfil_usuario_2fa_bloco('campo-codigo');
	// REQ-377: o código de recuperação tem letras; o teclado numérico do celular não deixaria digitá-lo.
	if($recuperacao) $campo = str_replace(Array('maxlength="6"', 'inputmode="numeric"'), Array('maxlength="9"', 'inputmode="text"'), $campo);
	return ($_GESTOR['distributed-frame']['tipo'] ?? '') === 'login'
		? str_replace(' autofocus', '', $campo)
		: $campo;
}

/** Botão de reenvio do código por e-mail. */
function perfil_usuario_2fa_reenviar_email($rota){
	global $_GESTOR;

	return modelo_var_troca(perfil_usuario_2fa_bloco('reenviar-email'),'#url#',$_GESTOR['url-raiz'].$rota.'?enviar-email=sim');
}

/** Parágrafo de ajuda das telas de 2FA. */
function perfil_usuario_2fa_ajuda($texto){
	return modelo_var_troca(perfil_usuario_2fa_bloco('ajuda'),'#texto#',$texto);
}

/**
 * Monta as opções de método de 2FA a partir do bloco de opção do componente informado.
 *
 * @param string $componente Id do componente que traz o bloco de opção.
 * @param string $blocoOpcao Nome do bloco de uma opção.
 * @param bool $metodoApp Método por aplicativo habilitado.
 * @param bool $metodoEmail Método por e-mail habilitado.
 */
function perfil_usuario_2fa_opcoes($componente,$blocoOpcao,$metodoApp,$metodoEmail){
	$modelo = perfil_usuario_bloco(perfil_usuario_componente($componente),$blocoOpcao);
	$opcoes = '';

	if($metodoApp){
		$opcao = modelo_var_troca($modelo,'#valor#','app');
		$opcoes .= modelo_var_troca($opcao,'#rotulo#',perfil_usuario_seguranca_var('security-2fa-app-option'));
	}

	if($metodoEmail){
		$opcao = modelo_var_troca($modelo,'#valor#','email');
		$opcoes .= modelo_var_troca($opcao,'#rotulo#',perfil_usuario_seguranca_var('security-2fa-email-option'));
	}

	return $opcoes;
}

/**
 * Renderiza a seção de Segurança (2FA + contas sociais) no bloco `seguranca-campos`.
 *
 * A aba passa a existir SEMPRE (req-118), mas o QR Code e a chave manual continuam materializados
 * apenas sob `?configurar-seguranca=sim`: exibir o segredo TOTP em toda carga do perfil ampliaria a
 * superfície aprovada no req-030 sem que ninguém tivesse pedido.
 */
function perfil_usuario_editar_seguranca(){
	global $_GESTOR;

	$bloco = 'seguranca-campos';

	gestor_incluir_biblioteca('2fa');

	$configurando = (isset($_REQUEST['configurar-seguranca']) && $_REQUEST['configurar-seguranca'] === 'sim');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	$email = isset($usuario['email']) ? $usuario['email'] : '';

	$dados2fa = banco_select(Array(
		'unico' => true,
		'tabela' => 'usuarios',
		'campos' => Array('two_factor_enabled', 'two_factor_type'),
		'extra' => "WHERE id_usuarios='".$id_usuarios."'",
	));

	$ativo = $dados2fa && !empty($dados2fa['two_factor_enabled']);
	$tipo = ($dados2fa && isset($dados2fa['two_factor_type'])) ? $dados2fa['two_factor_type'] : '';

	$metodoApp = (($_ENV['AUTH_2FA_METHOD_APP'] ?? 'true') === 'true');
	$metodoEmail = (($_ENV['AUTH_2FA_METHOD_EMAIL'] ?? 'true') === 'true');
	// REQ-322: provedor social só vale quando ligado E validado pelo "Testar conexão" do painel.
	gestor_incluir_biblioteca('oauth');
	$googleAtivo = oauth_provedor_disponivel('google');
	$metaAtivo = oauth_provedor_disponivel('meta');

	$componente = perfil_usuario_componente('perfil-usuario-seguranca');
	$qrCodeNecessario = false;

	// ===== Bloco 2FA

	// REQ-377: administrador alcançado pela política não desativa o fator nem usa o e-mail.
	$obrigatorio = two_factor_exigencia($id_usuarios)['admin'];

	if($obrigatorio){
		$metodoApp = true;
		$metodoEmail = false;
	}
	$trocando = $ativo && $tipo !== 'email' && $metodoApp && ($_REQUEST['configurar-seguranca'] ?? '') === 'trocar';

	if(admin_sessao_limitada($usuario) && ($ativo || !$configurando)){
		$bloco2fa = modelo_var_troca(perfil_usuario_bloco($componente,'2fa-pendente'),'#url-verificar#',$_GESTOR['url-raiz'].'signin-2fa/');
	} else if($trocando){
		$secret = perfil_usuario_2fa_segredo_sessao($id_usuarios, true);
		$qrCodeNecessario = true;
		$bloco2fa = perfil_usuario_bloco($componente,'2fa-trocar');
		$bloco2fa = modelo_var_troca($bloco2fa,'#otpauth#',perfil_usuario_html(two_factor_get_qr_code($email,$secret)));
		$bloco2fa = modelo_var_troca($bloco2fa,'#secret#',htmlspecialchars($secret));
		$bloco2fa = modelo_var_troca($bloco2fa,'#url-voltar#',$_GESTOR['url-raiz'].'perfil-usuario/?aba=seguranca');
	} else if($ativo){
		$bloco2fa = modelo_var_troca(perfil_usuario_bloco($componente,'2fa-ativo'),'#tipo#',htmlspecialchars(strtoupper((string)$tipo)));
		$bloco2fa = $obrigatorio ? perfil_usuario_bloco_remover($bloco2fa,'2fa-desativar') : perfil_usuario_bloco_manter($bloco2fa,'2fa-desativar');
		$bloco2fa = $obrigatorio ? perfil_usuario_bloco_manter($bloco2fa,'2fa-obrigatorio') : perfil_usuario_bloco_remover($bloco2fa,'2fa-obrigatorio');
		foreach(Array('2fa-codigos', '2fa-codigos-botao') as $parte) $bloco2fa = $tipo === 'email' ? perfil_usuario_bloco_remover($bloco2fa,$parte) : perfil_usuario_bloco_manter($bloco2fa,$parte);
		$bloco2fa = $tipo === 'email' || !$metodoApp ? perfil_usuario_bloco_remover($bloco2fa,'2fa-trocar-link') : perfil_usuario_bloco_manter($bloco2fa,'2fa-trocar-link');
		$bloco2fa = modelo_var_troca($bloco2fa,'#url-trocar#',$_GESTOR['url-raiz'].'perfil-usuario/?configurar-seguranca=trocar#seguranca');
	} else if(!$metodoApp && !$metodoEmail){
		$bloco2fa = perfil_usuario_bloco($componente,'2fa-sem-metodo');
	} else if(!$configurando){
		$bloco2fa = modelo_var_troca(
			perfil_usuario_bloco($componente,'2fa-inativo'),
			'#url-configurar#',
			$_GESTOR['url-raiz'].'perfil-usuario/?configurar-seguranca=sim#seguranca'
		);
	} else {
		// REQ-411: o segredo é desta sessão e só vai para a conta na ativação. O que estiver guardado de antes não é reaproveitado.
		$secret = $metodoApp ? perfil_usuario_2fa_segredo_sessao($id_usuarios, true) : '';

		$bloco2fa = perfil_usuario_bloco($componente,'2fa-configurar');
		$bloco2fa = modelo_var_troca($bloco2fa,'#opcoes#',perfil_usuario_2fa_opcoes('perfil-usuario-seguranca','2fa-metodo-opcao',$metodoApp,$metodoEmail));

		if($metodoApp){
			$qrCodeNecessario = true;
			$bloco2fa = perfil_usuario_bloco_manter($bloco2fa,'app');
			$bloco2fa = modelo_var_troca($bloco2fa,'#otpauth#',perfil_usuario_html(two_factor_get_qr_code($email,$secret)));
			$bloco2fa = modelo_var_troca($bloco2fa,'#secret#',htmlspecialchars((string)$secret));
		} else {
			$bloco2fa = perfil_usuario_bloco_remover($bloco2fa,'app');
		}

		$bloco2fa = $metodoEmail
			? perfil_usuario_bloco_manter($bloco2fa,'email')
			: perfil_usuario_bloco_remover($bloco2fa,'email');
	}

	// ===== Bloco de contas sociais

	if(!$googleAtivo && !$metaAtivo){
		$blocoSocial = perfil_usuario_bloco($componente,'social-vazio');
	} else {
		$vinculos = banco_select(Array(
			'tabela' => 'usuarios_provedores',
			'campos' => Array('provider_name', 'provider_uid'),
			'extra' => "WHERE usuario_id='".$id_usuarios."'",
		));

		$mapa = Array();
		if(is_array($vinculos)){
			foreach($vinculos as $v){ if(isset($v['provider_name'])) $mapa[$v['provider_name']] = isset($v['provider_uid']) ? $v['provider_uid'] : ''; }
		}

		$provedores = Array();
		if($googleAtivo) $provedores['google'] = 'Google';
		if($metaAtivo) $provedores['meta'] = 'Meta';

		$blocoSocial = perfil_usuario_bloco($componente,'social-lista');
		$modeloItem = perfil_usuario_bloco($componente,'social-item');

		foreach($provedores as $pid => $pnome){
			if(isset($mapa[$pid])){
				$acao = modelo_var_troca(perfil_usuario_bloco($componente,'social-vinculado'),'#uid#',perfil_usuario_html($mapa[$pid]));
			} else {
				$acao = perfil_usuario_bloco($componente,'social-desvinculado');
			}

			$item = modelo_var_troca($modeloItem,'#acao#',$acao);
			$item = modelo_var_troca_tudo($item,'#provedor-nome#',$pnome);
			$item = modelo_var_troca_tudo($item,'#provedor#',$pid);

			$blocoSocial = modelo_var_in($blocoSocial,'<!-- social-item -->',$item);
		}

		$blocoSocial = modelo_var_troca($blocoSocial,'<!-- social-item -->','');
	}

	$html = perfil_usuario_bloco($componente,'conteiner');
	$html = modelo_var_troca($html,'#bloco-2fa#',$bloco2fa);
	$html = modelo_var_troca($html,'#bloco-social#',$blocoSocial);
	$html = modelo_var_troca($html,'#bloco-passkeys#',perfil_usuario_passkeys_bloco($componente,$id_usuarios));
	$html = modelo_var_troca($html,'#bloco-resumo#',perfil_usuario_resumo_seguranca($componente));

	$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->', $html);

	// QR Code renderizado no cliente (o secret não é enviado a terceiros). A biblioteca externa só
	// entra na página que de fato desenha o QR.
	if($qrCodeNecessario){
		gestor_pagina_javascript_incluir('<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>');
	}
}

// ===== Chaves de acesso (REQ-384)

/** Bloco da aba Segurança, ou vazio quando o recurso não existe neste endereço. */
function perfil_usuario_passkeys_bloco($componente, $id_usuarios){
	gestor_incluir_biblioteca('passkeys');
	if(!passkeys_disponivel()) return '';

	return modelo_var_troca(perfil_usuario_bloco($componente,'passkeys'),'#passkeys-lista#',perfil_usuario_passkeys_lista($componente,$id_usuarios));
}

/** Lista de chaves da conta. O nome é digitado pela pessoa. */
function perfil_usuario_passkeys_lista($componente, $id_usuarios){
	$chaves = passkeys_listar((int)$id_usuarios);
	if(!$chaves) return perfil_usuario_bloco($componente,'passkeys-vazio');

	$data = static fn($texto) => perfil_usuario_html(interface_formatar_dado(Array('dado' => $texto, 'formato' => 'dataHora')));
	$lista = perfil_usuario_bloco($componente,'passkeys-lista');
	$modelo = perfil_usuario_bloco($componente,'passkeys-item');

	foreach($chaves as $chave){
		// Chave de outro domínio desta instalação aparece com o endereço em que funciona.
		$nome = $chave['nome'].($chave['rp_id'] === passkeys_rp_id() ? '' : ' ('.$chave['rp_id'].')');
		$item = modelo_var_troca_tudo($modelo,'#uid#',perfil_usuario_html($chave['uid']));
		$item = modelo_var_troca($item,'#criada#',$data($chave['criada']));
		$item = modelo_var_troca($item,'#ultimo-uso#',$chave['ultimo_uso'] ? $data($chave['ultimo_uso']) : perfil_usuario_seguranca_var('passkeys-never-used'));
		$item = modelo_var_troca_tudo($item,'#nome#',perfil_usuario_html($nome));
		$lista = modelo_var_in($lista,'<!-- passkeys-item -->',$item);
	}

	return modelo_var_troca($lista,'<!-- passkeys-item -->','');
}

/** Aviso para quem acabou de trocar a senha: as chaves ativas da conta não caem com ela. Vazio quando não há o que avisar. */
function perfil_usuario_passkeys_senha_aviso($id_usuarios): string {
	gestor_incluir_biblioteca('passkeys');

	return passkeys_disponivel() && passkeys_listar((int)$id_usuarios) ? (string)perfil_usuario_seguranca_var('passkeys-password-note') : '';
}

// ===== Resumo de segurança (REQ-414): só leitura, só da conta da sessão.

/** Linhas de um SELECT do resumo. `null` = a consulta falhou, que não é o mesmo que não haver linha. */
function perfil_usuario_resumo_ler($sql){
	$resultado = banco_query($sql);
	if(!$resultado) return null;

	$linhas = Array();
	while($linha = banco_row_array($resultado)) $linhas[] = $linha;

	return $linhas;
}

/** Meios de entrada que a instalação aceita agora (REQ-414; a REQ-379 decide por eles). */
function perfil_usuario_meios_instalacao(): array {
	gestor_incluir_biblioteca('oauth');

	$meios = Array();
	if(($_ENV['AUTH_METHOD_PASSWORD_ACTIVE'] ?? 'true') === 'true') $meios[] = 'password';
	// Com o envio desligado ou sem servidor, o código nunca chega.
	if(($_ENV['AUTH_METHOD_EMAIL_ACTIVE'] ?? 'false') === 'true' && filter_var($_ENV['EMAIL_ACTIVE'] ?? false, FILTER_VALIDATE_BOOLEAN)
		&& trim((string)($_ENV['EMAIL_HOST'] ?? '')) !== '') $meios[] = 'email_code';
	foreach(Array('google','meta') as $provedor){
		if(oauth_provedor_disponivel($provedor)) $meios[] = 'oauth_'.$provedor;
	}

	return $meios;
}

/** Meios de entrada cadastrados na conta. `null` quando não puderam ser lidos. */
function perfil_usuario_meios_conta($id_usuarios): ?array {
	gestor_incluir_biblioteca('usuario-exclusao');

	$conta = perfil_usuario_resumo_ler("SELECT senha, email FROM usuarios WHERE id_usuarios='".(int)$id_usuarios."'");
	$vinculos = perfil_usuario_resumo_ler("SELECT provider_name FROM usuarios_provedores WHERE usuario_id='".(int)$id_usuarios."'");
	if(!$conta || $vinculos === null) return null;

	$meios = Array();
	if(usuario_exclusao_tem_senha(Array('senha' => $conta[0][0]))) $meios[] = 'password';
	if((string)$conta[0][1] !== '') $meios[] = 'email_code';
	foreach($vinculos as $vinculo) $meios[] = 'oauth_'.$vinculo[0];

	return $meios;
}

/**
 * Situação da conta. Cada chave vale `null` quando a fonte dela não pôde ser conferida: a tela nunca presume.
 *
 * Nenhum segredo, hash, código ou identificador sai daqui.
 *
 * @param int $id_usuarios Conta, sempre a da sessão no servidor.
 * @param string $tokenAtual `pubID` do login desta requisição.
 * @return array{meios:?array,fator:?array,recuperacao:?int,atual:?array,sessoes:?int,chaves:?int}
 */
function perfil_usuario_resumo_dados($id_usuarios, $tokenAtual){
	global $_CONFIG;

	$dados = Array('meios' => null, 'fator' => null, 'recuperacao' => null, 'atual' => null, 'sessoes' => null, 'chaves' => null);
	$id_usuarios = (int)$id_usuarios;
	if($id_usuarios <= 0) return $dados;

	gestor_incluir_biblioteca('usuario');
	$onde = " WHERE id_usuarios='".$id_usuarios."'";

	$dados['meios'] = perfil_usuario_meios_conta($id_usuarios);

	$fator = perfil_usuario_resumo_ler("SELECT two_factor_enabled, two_factor_type FROM usuarios".$onde);
	if($fator){
		$dados['fator'] = Array('ativo' => !empty($fator[0][0]), 'tipo' => ($fator[0][1] === 'email' ? 'email' : 'app'));
	}

	if(usuario_recovery_codes_disponivel()){
		$codigos = perfil_usuario_resumo_ler("SELECT two_factor_recovery_codes FROM usuarios".$onde);
		if($codigos){
			$gravado = (string)$codigos[0][0];
			$hashes = ($gravado === '') ? Array() : json_decode($gravado, true);
			if(is_array($hashes)) $dados['recuperacao'] = count($hashes);
		}
	}

	$campos = 'pubID, user_agent, expiration, data_criacao'.(usuario_tokens_tem_metodo_login() ? ', metodo_login' : '');
	$logins = perfil_usuario_resumo_ler("SELECT ".$campos." FROM usuarios_tokens".$onde);
	if($logins !== null){
		$ativas = 0;
		foreach($logins as $login){
			$sessao = usuario_sessao_formatar(Array(
				'pubID' => $login[0],
				'user_agent' => $login[1],
				'expiration' => $login[2],
				'data_criacao' => $login[3],
				'metodo_login' => $login[4] ?? null,
			), $tokenAtual);

			// Mesma validade que o porteiro aplica; linha vencida e ainda não limpa não conta.
			$ativa = $sessao['sessao']
				? strtotime($sessao['data_criacao']) + (int)$_CONFIG['session-garbagetime'] >= time()
				: $sessao['expiration'] > time();

			if($sessao['atual']) $dados['atual'] = $sessao;
			if($ativa || $sessao['atual']) $ativas++;
		}
		$dados['sessoes'] = $ativas;
	}

	if(usuario_api_tokens_disponivel()){
		$chaves = perfil_usuario_resumo_ler("SELECT status, expiracao FROM usuarios_api_tokens".$onde);
		if($chaves !== null){
			$dados['chaves'] = 0;
			foreach($chaves as $chave){
				if(usuario_api_token_situacao(Array('status' => $chave[0], 'expiracao' => $chave[1])) === 'ativo') $dados['chaves']++;
			}
		}
	}

	return $dados;
}

/** Cartão do topo da aba Segurança. Cada linha leva ao controle que já existe. */
function perfil_usuario_resumo_seguranca($componente){
	global $_GESTOR;

	$usuario = gestor_usuario();
	$dados = perfil_usuario_resumo_dados($usuario['id_usuarios'] ?? 0, $_GESTOR['usuario-token-id'] ?? null);

	$texto = fn($id) => (string)perfil_usuario_seguranca_var($id);
	$indisponivel = $texto('resumo-indisponivel');
	$perfil = $_GESTOR['url-raiz'].'perfil-usuario/';

	// Só na tela: a chave de acesso não entra em `perfil_usuario_meios_*()`, que decide a última entrada da conta.
	gestor_incluir_biblioteca('passkeys');
	$meiosInstalacao = perfil_usuario_meios_instalacao();
	if(passkeys_disponivel()) $meiosInstalacao[] = 'passkey';
	if($dados['meios'] !== null && passkeys_utilizavel((int)$usuario['id_usuarios'])) $dados['meios'][] = 'passkey';

	$rotulos = fn(array $metodos) => $metodos
		? implode(', ', array_map(fn($metodo) => perfil_usuario_sessao_metodo_rotulo($metodo) ?: ucfirst(substr($metodo, 6)), $metodos))
		: $texto('resumo-nenhum');

	$fator = $dados['fator'];
	if($fator === null){
		$estado = $indisponivel;
	} else if(!$fator['ativo']){
		$estado = $texto('resumo-2fa-desativado');
	} else {
		$estado = $texto('resumo-2fa-'.$fator['tipo']).' · '.($dados['recuperacao'] === null
			? $texto('resumo-recuperacao-indisponivel')
			: ($dados['recuperacao'] > 0
				? str_replace('#n#', (string)$dados['recuperacao'], $texto('resumo-recuperacao'))
				: $texto('resumo-recuperacao-zero')));
	}

	$atual = $indisponivel;
	if($dados['atual'] !== null){
		$desconhecido = $texto('sessions-unknown');
		$atual = str_replace(
			Array('#browser#','#system#'),
			Array($dados['atual']['navegador'] ?: $desconhecido, $dados['atual']['sistema'] ?: $desconhecido),
			$texto('sessions-device-title')
		);
		$metodo = perfil_usuario_sessao_metodo_rotulo($dados['atual']['metodo_base']);
		if($metodo !== '') $atual .= ' · '.$metodo.($dados['atual']['metodo_2fa'] ? ' + '.$texto('sessions-method-2fa') : '');
	}

	// A aba de chaves só existe para quem pode emiti-las ou ainda tem uma ativa; sem ela não há para onde levar.
	gestor_incluir_biblioteca('usuario');
	$abaChaves = usuario_api_tokens_disponivel()
		&& ((int)$dados['chaves'] > 0 || (perfil_usuario_api_tokens_habilitado($usuario) && usuario_api_escopos_versionados_disponivel()));

	// rótulo, valor, endereço do controle, texto do link
	$linhas = Array(
		Array('resumo-meios-instalacao', $rotulos($meiosInstalacao), '', ''),
		Array('resumo-meios-conta', $dados['meios'] === null ? $indisponivel : $rotulos($dados['meios']), '#seg-contas', 'resumo-link-contas'),
		Array('resumo-2fa', $estado, '#seg-2fa', 'resumo-link-2fa'),
		Array('resumo-sessao-atual', $atual, '', ''),
		Array('resumo-sessoes', $dados['sessoes'] === null ? $indisponivel : (string)$dados['sessoes'], $perfil.'?aba=sessoes', 'resumo-link-sessoes'),
		Array('resumo-chaves', $dados['chaves'] === null ? $indisponivel : (string)$dados['chaves'], $abaChaves ? $perfil.'?aba=api-tokens' : '', 'resumo-link-chaves'),
	);
	$html = perfil_usuario_bloco($componente,'resumo');
	$modelo = perfil_usuario_bloco($componente,'resumo-linha');

	foreach($linhas as $linha){
		list($rotulo, $valor, $url, $link) = $linha;
		$item = ($url === '') ? perfil_usuario_bloco_remover($modelo,'resumo-link') : perfil_usuario_bloco_manter($modelo,'resumo-link');
		$item = modelo_var_troca($item,'#rotulo#',htmlspecialchars($texto($rotulo)));
		$item = modelo_var_troca($item,'#valor#',htmlspecialchars($valor));
		if($url !== ''){
			$item = modelo_var_troca($item,'#url#',htmlspecialchars($url, ENT_QUOTES));
			$item = modelo_var_troca($item,'#link#',htmlspecialchars($texto($link)));
		}
		$html = modelo_var_in($html,'<!-- linha -->',$item);
	}

	return modelo_var_troca($html,'<!-- linha -->','');
}

/**
 * Renderiza a seção "Chaves de API" no bloco `api-tokens-campos` da página de perfil (req-119).
 *
 * A emissão só existe para perfis autorizados (`AUTH_API_ALLOWED_PROFILES`). Quem perdeu a autorização e ainda tem chave
 * ativa continua vendo a lista e podendo revogar: a API segue aceitando a chave (REQ-379).
 */
function perfil_usuario_editar_api_tokens(){
	global $_GESTOR;

	$bloco = 'api-tokens-campos';

	gestor_incluir_biblioteca('usuario');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;

	// Sem a tabela (migração pendente), a aba inteira não existe — em vez de erro na primeira consulta (BATCH-122).
	// REQ-356: sem a coluna `escopos_versao` a emissão granular seria recusada (falha fechada em
	// usuario_api_token_gerar) e a tela ofereceria escopos que não podem ser gravados.
	$tokens = $id_usuarios ? usuario_api_tokens_listar($id_usuarios) : Array();
	$autorizado = $id_usuarios && perfil_usuario_api_tokens_habilitado($usuario);
	$emite = $autorizado && usuario_api_tokens_disponivel() && usuario_api_escopos_versionados_disponivel();

	if(!$emite && !in_array('ativo', array_column($tokens,'situacao'), true)){
		$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->', '');
		$_GESTOR['perfil-api-tokens-visivel'] = false;
		return;
	}

	$_GESTOR['perfil-api-tokens-visivel'] = true;

	$componente = perfil_usuario_componente('perfil-usuario-api-tokens');
	$nunca = perfil_usuario_seguranca_var('api-tokens-never-used');

	$html = perfil_usuario_bloco($componente,'conteiner');

	foreach(Array('emissao-botao' => $emite, 'emissao' => $emite, 'sem-emissao' => !$autorizado) as $parte => $mostrar){
		$html = $mostrar ? perfil_usuario_bloco_manter($html,$parte) : perfil_usuario_bloco_remover($html,$parte);
	}

	// ===== Escopos oferecidos na criação

	// REQ-356: catálogo granular. `deploy` só aparece para perfil que pode usar as rotas privilegiadas
	// (C-AUTH-003); oferecer o escopo a quem não pode usá-lo seria uma promessa falsa.
	$modeloEscopo = perfil_usuario_bloco($componente,'escopo');
	$implicacoes = usuario_api_escopos_implicacoes();

	foreach(perfil_usuario_api_escopos_oferecidos($usuario) as $escopo){
		$slug = perfil_usuario_api_escopo_slug($escopo);
		$item = modelo_var_troca_tudo($modeloEscopo,'#valor#',htmlspecialchars($escopo, ENT_QUOTES));
		$item = modelo_var_troca($item,'#rotulo#',perfil_usuario_seguranca_var('api-tokens-scope-'.$slug));
		$item = modelo_var_troca($item,'#descricao#',perfil_usuario_seguranca_var('api-tokens-scope-'.$slug.'-help'));
		$item = modelo_var_troca($item,'#implica#',htmlspecialchars(implode(' ',$implicacoes[$escopo] ?? Array()), ENT_QUOTES));
		$item = modelo_var_troca($item,'#checked#',($escopo === 'read' ? 'checked' : ''));

		$html = modelo_var_in($html,'<!-- escopo -->',$item);
	}

	$html = modelo_var_troca($html,'<!-- escopo -->','');

	$modeloChip = perfil_usuario_bloco($componente,'escopo-chip');
	$modeloLegado = perfil_usuario_bloco($componente,'escopo-legado');
	$modeloAviso = perfil_usuario_bloco($componente,'aviso');

	// ===== Listagem

	if(!$tokens){
		$html = perfil_usuario_bloco_remover($html,'tabela');
		$html = perfil_usuario_bloco_manter($html,'vazio');
	} else {
		$html = perfil_usuario_bloco_remover($html,'vazio');
		$html = perfil_usuario_bloco_manter($html,'tabela');

		$modeloLinha = perfil_usuario_bloco($componente,'linha');

		foreach($tokens as $token){
			$ativo = ($token['situacao'] === 'ativo');
			$cor = $ativo
				? 'bg-emerald-50 text-emerald-700'
				: ($token['situacao'] === 'expirado' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600');

			$linha = $modeloLinha;

			// Token já revogado ou expirado não tem o que revogar — o botão só existiria para falhar.
			$linha = $ativo
				? perfil_usuario_bloco_manter($linha,'revogar')
				: perfil_usuario_bloco_remover($linha,'revogar');

			// REQ-379: o que a chave pode agora. A legada mostra os escopos gravados, que são os que o motor dos módulos
			// padrão aplica (`api_crud_escopo_permite`), e o aviso diz o que as outras rotas ainda aceitam dela.
			$vigentes = perfil_usuario_api_escopos_vigentes($token,$usuario);
			$aviso = $ativo ? perfil_usuario_api_aviso($token,$vigentes) : '';
			$mostrados = empty($token['legado']) ? $vigentes : usuario_api_escopos_normalizar($token['escopos']);

			$linha = modelo_var_troca($linha,'#prefixo#',htmlspecialchars((string)$token['token_prefix']));
			$linha = modelo_var_troca($linha,'#criacao#',htmlspecialchars(interface_formatar_dado(Array('dado' => $token['data_criacao'],'formato' => 'dataHora'))));
			$linha = modelo_var_troca($linha,'#ultimo-uso#',htmlspecialchars(!empty($token['ultimo_uso']) ? interface_formatar_dado(Array('dado' => $token['ultimo_uso'],'formato' => 'dataHora')) : $nunca));
			$linha = modelo_var_troca($linha,'#expiracao#',htmlspecialchars(!empty($token['expiracao']) ? interface_formatar_dado(Array('dado' => $token['expiracao'],'formato' => 'dataHora')) : (string)perfil_usuario_seguranca_var('api-tokens-expiration-never')));
			$linha = modelo_var_troca($linha,'#cor-situacao#',$cor);
			$linha = modelo_var_troca($linha,'#situacao#',perfil_usuario_seguranca_var('api-tokens-status-'.$token['situacao']));
			$linha = modelo_var_troca($linha,'#escopos#',perfil_usuario_api_escopos_chips($token,$mostrados,$modeloChip,$modeloLegado));
			$linha = modelo_var_troca($linha,'#aviso#',$aviso === '' ? '' : modelo_var_troca($modeloAviso,'#texto#',htmlspecialchars(str_replace('#escopos#',implode(', ',array_map('perfil_usuario_api_escopo_rotulo',$vigentes)),(string)perfil_usuario_seguranca_var($aviso)))));
			$linha = modelo_var_troca_tudo($linha,'#id#',(string)(int)$token['id_usuarios_api_tokens']);
			// Por último: o nome é texto livre e pode conter um dos marcadores acima.
			$linha = modelo_var_troca_tudo($linha,'#nome#',perfil_usuario_html($token['nome']));

			$html = modelo_var_in($html,'<!-- linha -->',$linha);
		}

		$html = modelo_var_troca($html,'<!-- linha -->','');
	}

	$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->', $html);
}

/**
 * Renderiza a seção "Sessões & Dispositivos" no bloco `sessoes-campos` da página de perfil.
 *
 * A sessão da requisição corrente recebe a etiqueta "Este dispositivo" e não tem botão de revogar:
 * revogar a própria sessão pelo painel derrubaria o usuário no meio da operação — para isso existe
 * o "Sair" do menu.
 */
function perfil_usuario_editar_sessoes(){
	global $_GESTOR;

	$bloco = 'sessoes-campos';

	gestor_incluir_biblioteca('usuario');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	$tokenAtual = isset($_GESTOR['usuario-token-id']) ? $_GESTOR['usuario-token-id'] : null;

	$sessoes = usuario_sessoes_listar($id_usuarios,$tokenAtual);
	$desconhecido = perfil_usuario_seguranca_var('sessions-unknown');

	$componente = perfil_usuario_componente('perfil-usuario-sessoes');
	$html = perfil_usuario_bloco($componente,'conteiner');

	$outras = 0;
	foreach($sessoes as $sessao){ if(!$sessao['atual']) $outras++; }

	$html = ($outras > 0)
		? perfil_usuario_bloco_manter($html,'revogar-outras')
		: perfil_usuario_bloco_remover($html,'revogar-outras');

	if(!$sessoes){
		$html = perfil_usuario_bloco_remover($html,'lista');
		$html = perfil_usuario_bloco_manter($html,'vazio');
	} else {
		$html = perfil_usuario_bloco_remover($html,'vazio');
		$html = perfil_usuario_bloco_manter($html,'lista');

		$modeloCartao = perfil_usuario_bloco($componente,'cartao');

		foreach($sessoes as $sessao){
			$navegador = $sessao['navegador'] !== '' ? $sessao['navegador'] : $desconhecido;
			$sistema = $sessao['sistema'] !== '' ? $sessao['sistema'] : $desconhecido;
			$icone = ($sessao['dispositivo'] === 'mobile' ? '📱' : ($sessao['dispositivo'] === 'tablet' ? '📲' : '🖥️'));

			$titulo = modelo_var_troca_tudo(
				modelo_var_troca_tudo(perfil_usuario_seguranca_var('sessions-device-title'),'#browser#',$navegador),
				'#system#',
				$sistema
			);

			$cartao = $modeloCartao;

			$cartao = $sessao['atual']
				? perfil_usuario_bloco_manter($cartao,'atual')
				: perfil_usuario_bloco_remover($cartao,'atual');

			// A sessão atual não ganha botão de revogar: derrubaria o usuário no meio da operação.
			$cartao = $sessao['atual']
				? perfil_usuario_bloco_remover($cartao,'revogar')
				: perfil_usuario_bloco_manter($cartao,'revogar');

			$cartao = ($sessao['origem'] !== '')
				? modelo_var_troca(perfil_usuario_bloco_manter($cartao,'origem'),'#origem#',perfil_usuario_html($sessao['origem']))
				: perfil_usuario_bloco_remover($cartao,'origem');

			// REQ-326: método do login. Sessões antigas (NULL) ou método sem rótulo omitem a linha.
			$metodoRotulo = perfil_usuario_sessao_metodo_rotulo($sessao['metodo_base']);

			if($metodoRotulo !== ''){
				$cartao = modelo_var_troca(perfil_usuario_bloco_manter($cartao,'metodo'),'#metodo#',htmlspecialchars($metodoRotulo));
				$cartao = $sessao['metodo_2fa']
					? perfil_usuario_bloco_manter($cartao,'metodo-2fa')
					: perfil_usuario_bloco_remover($cartao,'metodo-2fa');
			} else {
				$cartao = perfil_usuario_bloco_remover($cartao,'metodo');
			}

			$cartao = modelo_var_troca($cartao,'#destaque#',($sessao['atual'] ? ' ring-2 ring-emerald-500' : ''));
			$cartao = modelo_var_troca($cartao,'#icone#',$icone);
			$cartao = modelo_var_troca($cartao,'#titulo#',perfil_usuario_html($titulo));
			$cartao = modelo_var_troca($cartao,'#ip#',perfil_usuario_html($sessao['ip'] !== '' ? $sessao['ip'] : $desconhecido));
			$cartao = modelo_var_troca($cartao,'#data#',htmlspecialchars($sessao['data_criacao'] !== '' ? interface_formatar_dado(Array('dado' => $sessao['data_criacao'],'formato' => 'dataHora')) : $desconhecido));
			$cartao = modelo_var_troca($cartao,'#tipo#',perfil_usuario_seguranca_var($sessao['sessao'] ? 'sessions-type-browser' : 'sessions-type-persistent'));
			$cartao = modelo_var_troca_tudo($cartao,'#pubid#',htmlspecialchars($sessao['pubID'], ENT_QUOTES));

			$html = modelo_var_in($html,'<!-- cartao -->',$cartao);
		}

		$html = modelo_var_troca($html,'<!-- cartao -->','');
	}

	$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->', $html);
}

function perfil_usuario_interfaces_padroes(){
	global $_GESTOR;

	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

	$usuario = gestor_usuario();

	switch($_GESTOR['opcao']){
		case 'editar':
			$_GESTOR['interface'][$_GESTOR['opcao']]['iniciar'] = Array(
				'forcarId' => $usuario['id'],
			);
		break;
	}
}

// ==== Sair do sistema

function perfil_usuario_signout(){
	global $_GESTOR;
	global $_CONFIG;
	
	if(isset($_GESTOR['usuario-token-id'])){
		gestor_sessao_del();
		
		banco_delete
		(
			"usuarios_tokens",
			"WHERE pubID='".$_GESTOR['usuario-token-id']."'"
		);
		
		setcookie($_CONFIG['cookie-authname'], "", [
			'expires' => time() - 3600,
			'path' => '/',
			'domain' => $_SERVER['SERVER_NAME'],
			'secure' => gestor_cookie_is_secure(),
			'httponly' => true,
			'samesite' => 'Lax',
		]);
		
		unset($_COOKIE[$_CONFIG['cookie-authname']]);
		
		setcookie($_CONFIG['cookie-authprofile'], "", [
			'expires' => time() - 3600,
			'path' => '/',
			'domain' => $_SERVER['SERVER_NAME'],
			'secure' => gestor_cookie_is_secure(),
			'httponly' => true,
			'samesite' => 'Lax',
		]);
		
		unset($_COOKIE[$_CONFIG['cookie-authprofile']]);
	}
	
	gestor_redirecionar('signin/');
}

// ==== Acessos públicos

function perfil_usuario_api_perfis_permitidos(){
	$lista = isset($_ENV['AUTH_API_ALLOWED_PROFILES']) ? $_ENV['AUTH_API_ALLOWED_PROFILES'] : '1';
	$perfis = Array();
	foreach(explode(',', (string)$lista) as $perfil){
		$perfil = trim($perfil);
		if($perfil !== ''){
			$perfis[] = $perfil;
		}
	}
	return $perfis;
}

function perfil_usuario_api_perfil_permitido($id_usuarios_perfis){
	$perfis = perfil_usuario_api_perfis_permitidos();
	return in_array((string)$id_usuarios_perfis, $perfis, true);
}

/**
 * REQ-353 C-AUTH-001: planos (ids textuais de `usuarios_perfis`) que o cadastro público pode atribuir.
 *
 * Fontes, somadas: `.env` `SIGNUP_PLANOS_PERMITIDOS` (lista separada por vírgula), `$_CONFIG['signup-planos-permitidos']`
 * e o filtro `perfil-usuario` / `signup.planos-permitidos` (módulos como o host-manager declaram os seus).
 * Sem nenhuma declaração a lista é vazia e o cadastro usa somente o perfil padrão.
 *
 * @return array Lista de ids textuais.
 */
function perfil_usuario_signup_planos_permitidos(){
	global $_CONFIG;

	$fontes = Array(
		$_ENV['SIGNUP_PLANOS_PERMITIDOS'] ?? '',
		$_CONFIG['signup-planos-permitidos'] ?? '',
	);

	$planos = Array();
	foreach($fontes as $fonte){
		$itens = is_array($fonte) ? $fonte : explode(',', (string)$fonte);
		foreach($itens as $item){
			$item = trim((string)$item);
			if($item !== '') $planos[] = $item;
		}
	}

	if(!function_exists('hook_apply_filters') && function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('hooks');
	if(function_exists('hook_apply_filters')){
		$filtrado = hook_apply_filters('perfil-usuario', 'signup.planos-permitidos', $planos);
		if(is_array($filtrado)) $planos = $filtrado;
	}

	return array_values(array_unique(array_map('strval', $planos)));
}

/**
 * REQ-353 C-AUTH-001: decide se o `plano` recebido do cadastro público pode escolher o perfil.
 * Função PURA. O perfil `administradores` nunca é aceito, mesmo se listado por engano.
 *
 * @param mixed $plano Valor bruto do request.
 * @param array $permitidos Lista de `perfil_usuario_signup_planos_permitidos()`.
 * @return bool
 */
function perfil_usuario_signup_plano_aceito($plano, $permitidos){
	if(!is_string($plano) || !is_array($permitidos)) return false;
	if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/D', $plano)) return false;
	if(strtolower($plano) === 'administradores') return false;

	return in_array($plano, array_map('strval', $permitidos), true);
}

/**
 * Elementos de um HTML com as posições em bytes, sem reescrevê-lo. Função PURA.
 *
 * Aqui a página ainda traz marcadores de célula, `@[[variáveis]]@` e trechos do editor; o DOM reescreveria tudo
 * isso. Cada item: `nome` (`!--` em comentário, `/x` em fechamento sem par), `atributos`, `inicio`, `corpo`
 * (fim da abertura), `corpo-fim`, `fim` (`null` se não fecha) e `pai` (índice ou `null`).
 *
 * @return array|null `null` quando o PCRE falha: quem chama não mexe na página.
 */
function perfil_usuario_html_elementos($html){
	$atributos = '((?:=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>"\'][^\s>]*+)?+|[^>=]++)*+)';
	$achou = preg_match_all('~<!--(?:[^-]++|-(?!->))*+-->'
		.'|<(script|style|textarea|title)\b'.$atributos.'>(?:[^<]++|<(?!/\1\b))*+</\1\s*+>'
		.'|<(/?)([a-z][a-z0-9:-]*+)'.$atributos.'>~i', $html, $marcas, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
	if($achou === false) return null;

	$vazios = Array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr');
	$elementos = Array(); $abertos = Array();

	foreach($marcas as $m){
		$inicio = $m[0][1];
		$corpo = $inicio + strlen($m[0][0]);
		$elemento = Array('nome' => '!--', 'atributos' => '', 'inicio' => $inicio, 'corpo' => $corpo, 'corpo-fim' => $corpo, 'fim' => $corpo,
			'pai' => $abertos ? end($abertos) : null);

		if(($m[1][0] ?? '') !== ''){
			$elemento['nome'] = strtolower($m[1][0]);
			$elemento['atributos'] = $m[2][0];
		} else if(isset($m[4])){
			$nome = strtolower($m[4][0]);
			$elemento['nome'] = $m[3][0].$nome;
			$elemento['atributos'] = $m[5][0];

			if($m[3][0] !== ''){
				for($p = count($abertos) - 1; $p >= 0 && $elementos[$abertos[$p]]['nome'] !== $nome; $p--);
				if($p >= 0){
					// Fecha o par; o que ficou aberto dentro dele segue sem `fim`.
					$elementos[$abertos[$p]]['corpo-fim'] = $inicio;
					$elementos[$abertos[$p]]['fim'] = $corpo;
					array_splice($abertos, $p);
					continue;
				}
			} else if(!in_array($nome, $vazios, true)){
				$elemento['corpo-fim'] = $elemento['fim'] = null;
				$abertos[] = count($elementos);
			}
		}

		$elementos[] = $elemento;
	}

	return $elementos;
}

/** Valor de um atributo, com qualquer aspa e em qualquer ordem; '' se ausente. Função PURA. */
function perfil_usuario_html_atributo($atributos, $nome){
	if(!preg_match_all('~([^\s=>"\'/]++)\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>"\'][^\s>]*+))~', $atributos, $pares, PREG_SET_ORDER)) return '';
	foreach($pares as $par) if(strcasecmp($par[1], $nome) === 0) return html_entity_decode((string)end($par), ENT_QUOTES | ENT_HTML5, 'UTF-8');

	return '';
}

/** O endereço é o da página `signup/`, com ou sem raiz, idioma, query e fragmento? Função PURA. */
function perfil_usuario_signup_url($url){
	// `@[[pagina#url-raiz]]@` tem `#`: sai antes de separar query e fragmento.
	$url = (string)preg_replace('~@?\[\[[^\]]*+\]\]@?~', '/', trim((string)$url));

	return preg_match('~(?:^|/)signup/*$~i', substr($url, 0, strcspn($url, '?#'))) === 1;
}

/** Algo entre as posições que não pode sumir junto com o link: campo, marcador de célula ou fechamento sem par. */
function perfil_usuario_html_intocavel($html, $elementos, $inicio, $fim){
	foreach($elementos as $e){
		if($e['inicio'] < $inicio || $e['inicio'] >= $fim) continue;
		if($e['nome'][0] === '/' || in_array($e['nome'], Array('form', 'input', 'select', 'textarea', 'button'), true)) return true;
		if($e['nome'] === '!--' && strpbrk(substr($html, $e['inicio'] + 4, $e['fim'] - $e['inicio'] - 7), '<>[]#:') !== false) return true;
	}

	return false;
}

/** Quantidade de formulários, campos e botões (aberturas e fechamentos); `false` se o PCRE falhar. */
function perfil_usuario_html_controles($html){
	return preg_match_all('~</?(?:form|input|select|textarea|button)\b~i', $html);
}

/**
 * Elemento que um script pode procurar: `id`, `name`, `data-*`, evento `on*`, classe `js-`, `c2f-` ou `g-`, ou
 * qualquer classe em elemento vazio (à espera de conteúdo). Classe em elemento com texto é só estilo. Função PURA.
 */
function perfil_usuario_html_gancho($html, $e){
	$nomes = preg_replace('~=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>]++)~', ' ', $e['atributos']);
	if($nomes === null || preg_match('~(?<![^\s/])(?:id|name|data-[^\s/]++|on[a-z]++)(?![^\s/=])~i', $nomes)) return true;

	$classe = trim(perfil_usuario_html_atributo($e['atributos'], 'class'));
	if($classe === '') return false;

	return preg_match('~(?<!\S)(?:js|c2f|g)[-_]~i', $classe) === 1
		|| trim(strip_tags(substr($html, $e['corpo'], max(0, (int)$e['corpo-fim'] - $e['corpo'])))) === '';
}

/** Corta os trechos `[início, fim]`, deixando `$troca` no lugar do primeiro. Trecho dentro de outro sai com ele. Função PURA. */
function perfil_usuario_html_cortar($html, $trechos, $troca = ''){
	usort($trechos, static fn($a, $b) => $a[0] <=> $b[0] ?: $b[1] <=> $a[1]);
	$saida = ''; $cursor = 0;
	foreach($trechos as $trecho){
		if($trecho[0] < $cursor) continue;
		$saida .= substr($html, $cursor, $trecho[0] - $cursor).$troca;
		$troca = '';
		$cursor = $trecho[1];
	}

	return $saida.substr($html, $cursor);
}

/**
 * REQ-374: remove o link "Faça seu cadastro" quando o cadastro público está fechado. Função PURA.
 *
 * O `<p>`, `<div>` ou `<li>` em volta sai junto só quando é a própria chamada: texto curto e nada além do link e
 * de ênfase. Com outro link, imagem, campo, comentário, gancho de script ou texto longo, sai apenas o `<a>`. Nunca passa do elemento do link, e
 * na dúvida (PCRE falhou ou algum formulário, campo ou botão mudaria) a página volta como veio: um link a mais é
 * inofensivo, porque `signup/` recusa o cadastro; um login sem formulário tranca todo mundo.
 */
function perfil_usuario_signup_links_remover($html){
	$html = (string)$html;
	if(stripos($html, 'signup') === false) return $html;

	$elementos = perfil_usuario_html_elementos($html);
	if($elementos === null) return $html;

	$links = Array();
	foreach($elementos as $i => $e){
		if($e['nome'] === 'a' && $e['fim'] !== null && perfil_usuario_signup_url(perfil_usuario_html_atributo($e['atributos'], 'href'))
			&& !perfil_usuario_html_intocavel($html, $elementos, $e['corpo'], $e['corpo-fim'])) $links[$i] = $e;
	}

	$enfase = Array('span', 'strong', 'b', 'em', 'i', 'small', 'u');
	$trechos = Array();
	foreach($links as $link){
		$trecho = Array($link['inicio'], $link['fim']);

		for($p = $link['pai']; $p !== null && in_array($elementos[$p]['nome'], $enfase, true); $p = $elementos[$p]['pai']);
		$bloco = $p !== null ? $elementos[$p] : null;

		if($bloco && $bloco['fim'] !== null && in_array($bloco['nome'], Array('p', 'div', 'li'), true)
			&& !perfil_usuario_html_intocavel($html, $elementos, $bloco['corpo'], $bloco['corpo-fim'])){
			$texto = ''; $cursor = $bloco['corpo']; $chamada = true;
			foreach($elementos as $i => $e){
				if($e['inicio'] < $cursor || $e['inicio'] >= $bloco['corpo-fim']) continue;
				if(isset($links[$i])){
					$texto .= substr($html, $cursor, $e['inicio'] - $cursor);
					$cursor = $e['fim'];
				} else if($e['fim'] === null || !in_array($e['nome'], array_merge($enfase, Array('br', 'wbr')), true) || perfil_usuario_html_gancho($html, $e)){
					$chamada = false;
					break;
				}
			}
			$texto = trim(strip_tags($texto.substr($html, $cursor, max(0, $bloco['corpo-fim'] - $cursor))));
			// `#marcador#` ainda vira conteúdo depois; `@[[variável]]@` é só o rótulo.
			if($chamada && strlen($texto) <= 160 && strpos($texto, '#') === false) $trecho = Array($bloco['inicio'], $bloco['fim']);
		}

		$trechos[] = $trecho;
	}

	$limpo = perfil_usuario_html_cortar($html, $trechos);
	$controles = perfil_usuario_html_controles($html);

	return $controles !== false && $controles === perfil_usuario_html_controles($limpo) ? $limpo : $html;
}

/**
 * REQ-374: troca o formulário de cadastro inteiro (também a tag `<form>`) pelo aviso de fechado. Função PURA.
 * Sem formulário reconhecível, o aviso vai no início da página.
 */
function perfil_usuario_signup_formulario_trocar($html, $aviso){
	$trechos = Array();
	foreach(perfil_usuario_html_elementos($html) ?? Array() as $e){
		if($e['nome'] !== 'form') continue;
		if(perfil_usuario_html_atributo($e['atributos'], 'id') !== '_gestor-form-signup'
			&& !perfil_usuario_signup_url(perfil_usuario_html_atributo($e['atributos'], 'action'))) continue;
		$trechos[] = Array($e['inicio'], $e['fim'] ?? $e['corpo']);
	}

	return $trechos ? perfil_usuario_html_cortar($html, $trechos, $aviso) : $aviso.$html;
}

/**
 * REQ-374: perfil inicial do cadastro público, validado. Devolve 0 (recusa) quando a configuração
 * é ambígua (mais de um padrão no idioma), inativa ou privilegiada. O fallback de `usuario-perfil-id-padrao`
 * só vale quando NÃO há perfil padrão no idioma e passa pela mesma validação.
 *
 * @return int id_usuarios_perfis ou 0.
 */
function perfil_usuario_signup_perfil_padrao(){
	global $_GESTOR;
	global $_CONFIG;

	$resolvido = cadastro_publico_perfil_resolver(
		(string)($_GESTOR['linguagem-codigo'] ?? ''),
		(int)($_CONFIG['usuario-perfil-id-padrao'] ?? 0),
		null,
		perfil_usuario_api_perfis_permitidos()
	);

	return $resolvido['valido'] ? (int)$resolvido['perfil']['id_usuarios_perfis'] : 0;
}

/**
 * REQ-374 R1-2: conclusão única do fluxo `oauth.usuario-novo`.
 *
 * A política/canal é consultada UMA VEZ antes do hook criador. O responsável pela escrita realiza
 * sua guarda final e consome o token de uso único antes do INSERT. Após o hook retornar `$novo > 0`,
 * o núcleo NÃO consulta o canal consumido novamente: valida a conta criada (ativa, e-mail igual,
 * perfil não privilegiado) e grava o vínculo em `usuarios_provedores`.
 *
 * @param string $provider Provedor OAuth (`google`, `meta`).
 * @param string $uid Identificador único no provedor.
 * @param string $email E-mail verificado do provedor.
 * @param array $perfil Dados do perfil OAuth.
 * @param array|null $deps Injeção para testes: `decidir`, `auditar`, `hook`, `buscar_usuario`, `buscar_perfil`, `vincular`.
 * @return int id_usuarios vinculado ou 0.
 */
function perfil_usuario_oauth_novo_resolver($provider, $uid, $email, $perfil, $deps = null, $idioma = null){
	global $_GESTOR;

	$decidir = (is_array($deps) && isset($deps['decidir']) && is_callable($deps['decidir']))
		? $deps['decidir']
		: static fn($fin, $ctx) => cadastro_publico_decidir($fin, $ctx);
	$auditar = (is_array($deps) && isset($deps['auditar']) && is_callable($deps['auditar']))
		? $deps['auditar']
		: static fn($dec, $canal) => cadastro_publico_auditar($dec, $canal);

	$decisaoOauth = $decidir('oauth-novo', Array('canal' => 'oauth', 'provedor' => $provider));
	if(empty($decisaoOauth['permitido'])){
		$auditar($decisaoOauth, 'oauth');
		return 0;
	}

	if(is_array($deps) && isset($deps['hook']) && is_callable($deps['hook'])){
		$novo = (int)$deps['hook']($perfil, $decisaoOauth);
	} else {
		gestor_incluir_biblioteca('hooks');
		$novo = (int)hook_apply_filters('perfil-usuario', 'oauth.usuario-novo', 0, $perfil, $decisaoOauth);
	}

	if($novo <= 0) return 0;

	if(is_array($deps) && isset($deps['buscar_usuario']) && is_callable($deps['buscar_usuario'])){
		$criado = $deps['buscar_usuario']($novo);
	} else {
		$criado = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios',
			'campos' => Array('id_usuarios', 'status', 'email', 'id_usuarios_perfis'),
			'extra' => "WHERE id_usuarios='".$novo."'",
		));
	}

	if(!is_array($criado) || ($criado['status'] ?? '') !== 'A' || strcasecmp((string)($criado['email'] ?? ''), (string)$email) !== 0){
		return 0;
	}

	// REQ-374 R3-2: aplica elegibilidade compartilhada (ativo, idioma, permissões conclusivas e não privilegiado)
	// sem reconsultar o canal de uso único já consumido.
	if(is_array($deps) && isset($deps['buscar_perfil']) && is_callable($deps['buscar_perfil'])){
		$perfilInfo = $deps['buscar_perfil']((int)($criado['id_usuarios_perfis'] ?? 0));
	} else {
		$perfilRow = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_perfis',
			'campos' => Array('id_usuarios_perfis', 'id', 'status', 'language'),
			'extra' => "WHERE id_usuarios_perfis='".(int)($criado['id_usuarios_perfis'] ?? 0)."'",
		));
		$perms = is_array($perfilRow)
			? cadastro_publico_perfil_permissoes_banco((string)($perfilRow['id'] ?? ''))
			: Array('ok' => false, 'modulos' => Array(), 'operacoes' => Array());
		$perfilInfo = Array(
			'perfil' => $perfilRow,
			'ok' => $perms['ok'],
			'modulos' => $perms['modulos'],
			'operacoes' => $perms['operacoes'],
			'apiPermitidos' => perfil_usuario_api_perfis_permitidos(),
		);
	}

	$perfilRow = is_array($perfilInfo) ? ($perfilInfo['perfil'] ?? null) : null;
	$perfilSlug = is_array($perfilRow) ? trim((string)($perfilRow['id'] ?? '')) : '';
	if($perfilSlug === '' || !cadastro_publico_permissoes_validas($perfilInfo)){
		$auditar(Array('finalidade' => 'oauth-novo', 'motivo' => 'permissoes-indisponiveis'), 'oauth');
		return 0;
	}

	$idiomaEfetivo = $idioma !== null ? (string)$idioma : (string)($_GESTOR['linguagem-codigo'] ?? '');
	if(!cadastro_publico_perfil_elegivel(
		$perfilRow,
		$idiomaEfetivo,
		false,
		$perfilInfo['modulos'],
		$perfilInfo['operacoes'],
		$perfilInfo['apiPermitidos'] ?? null
	)){
		$auditar(Array('finalidade' => 'oauth-novo', 'motivo' => 'perfil-inelegivel'), 'oauth');
		return 0;
	}

	if(is_array($deps) && isset($deps['vincular']) && is_callable($deps['vincular'])){
		$deps['vincular']($novo, $provider, $uid);
	} else {
		banco_insert_name_campo('usuario_id', $novo);
		banco_insert_name_campo('provider_name', $provider);
		banco_insert_name_campo('provider_uid', $uid);
		banco_insert_name_campo('created_at', date('Y-m-d H:i:s'));
		banco_insert_name(banco_insert_name_campos(), 'usuarios_provedores');
	}

	return $novo;
}

function perfil_usuario_signin(){
	global $_GESTOR;
	global $_CONFIG;
	gestor_incluir_biblioteca('modulo-distribuido');
	// REQ-325: rotas do login social em popup, só no iframe de login distribuído.
	if(isset($_GET['distributed_oauth']) && is_string($_GET['distributed_oauth'])
		&& ($_GESTOR['distributed-frame']['tipo'] ?? '') === 'login'){
		perfil_usuario_distribuido_oauth_rota($_GET['distributed_oauth']);
	}
	$contextoDistribuido = modulo_distribuido_login_contexto();
	if ($contextoDistribuido) {
		$camposContexto = gestor_componente(['id' => 'perfil-usuario-distribuido-contexto', 'modulo' => 'perfil-usuario']);
		foreach (['contexto', 'app_id', 'distribuido_url', 'modulo'] as $campo) {
			$camposContexto = str_replace('#distributed-' . $campo . '#',
				htmlspecialchars($contextoDistribuido[$campo], ENT_QUOTES, 'UTF-8'), $camposContexto);
		}
		$_GESTOR['pagina'] = preg_replace('/(<form\b[^>]*>)/i', '$1' . $camposContexto, $_GESTOR['pagina'], 1);
	}
	
	// ===== Verificar a permissão do acesso.
	
	gestor_incluir_biblioteca('autenticacao');
	
	$acesso = autenticacao_acesso_verificar(['tipo' => 'login']);
	
	// ===== Tratar a função logar.
	
	if(isset($_REQUEST['_gestor-logar']) && $acesso['permitido']){
		$emailAtivo = (($_ENV['AUTH_METHOD_EMAIL_ACTIVE'] ?? 'false') === 'true');
		$senhaAtiva = (($_ENV['AUTH_METHOD_PASSWORD_ACTIVE'] ?? 'true') === 'true');
		$loginMetodo = isset($_REQUEST['login_method']) ? strtolower($_REQUEST['login_method']) : 'password';
		$loginMetodo = ($loginMetodo === 'email' && $emailAtivo) ? 'email' : 'password';

		// ===== Validação de campos obrigatórios

		$camposObrigatorios = Array(
			Array(
				'regra' => 'texto-obrigatorio',
				'campo' => 'usuario',
				'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')),
			),
		);

		if($loginMetodo === 'password'){
			$camposObrigatorios[] = Array(
				'regra' => 'texto-obrigatorio',
				'campo' => 'senha',
				'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
			);
		}

		interface_validacao_campos_obrigatorios(Array(
			'campos' => $camposObrigatorios
		));
		
		// ===== Google reCAPTCHA v3
		
		$captchaResultado = perfil_usuario_captcha_avaliar($acesso, 'logar');
		$recaptchaValido = $captchaResultado['status'] === 'valid';
		$captchaV2Exigido = $captchaResultado['status'] === 'require_v2';
		
		$user_invalid = !$captchaV2Exigido;
		
		if($recaptchaValido){
			// ===== Verificar se os dados enviados batem com algum usuário dentro do sistema
			
			$usuario = banco_escape_field($_REQUEST['usuario']);
			$user_inactive = false;

			if($loginMetodo === 'email'){
				$usuarios = banco_select_name
				(
					banco_campos_virgulas(Array(
						'id_usuarios',
						'email',
						'status',
					))
					,
					"usuarios",
					"WHERE (usuario='".$usuario."' OR email='".$usuario."')"
					." AND status!='D'"
				);

				if($usuarios && isset($usuarios[0]['status']) && $usuarios[0]['status'] === 'A' && !usuario_hierarquia_bloqueado((int)$usuarios[0]['id_usuarios'])){
					$id_usuarios = (int)$usuarios[0]['id_usuarios'];
					$emailUsuario = isset($usuarios[0]['email']) ? $usuarios[0]['email'] : '';

					if($emailUsuario !== ''){
						$user_invalid = false;

						// REQ-411: pedir o código não prova nada; o acesso só é confirmado com o código certo.
						gestor_incluir_biblioteca('2fa');
						two_factor_email_send_code($id_usuarios, $emailUsuario);

						perfil_usuario_2fa_pendente_gravar($id_usuarios, false, 'verify', 'email', 'email_code');

						gestor_redirecionar('signin-2fa/');
						return;
					}
				}
			} elseif($senhaAtiva){
				$senha = banco_escape_field($_REQUEST['senha']);

				$usuarios = banco_select_name
				(
					banco_campos_virgulas(Array(
						'id_usuarios',
						'senha',
						'status',
					))
					,
					"usuarios",
					"WHERE usuario='".$usuario."'"
					." AND status!='D'"
				);

				// ===== Rotinas de validação de usuário

				if($usuarios){
					$senha_hash = $usuarios[0]['senha'];

					if(password_verify($senha, $senha_hash)){
						// ===== Verificar se o usuário já está logado, caso esteja, deletar token anterior no banco.

						if(gestor_permissao_token()){
							if(isset($_GESTOR['usuario-token-id'])){
								banco_delete
								(
									"usuarios_tokens",
									"WHERE pubID='".$_GESTOR['usuario-token-id']."'"
								);
							}
						}

						// ===== Pegar dados do usuário.

						$status = $usuarios[0]['status'];
						$id_usuarios = $usuarios[0]['id_usuarios'];

						if($status == 'A' && !usuario_hierarquia_bloqueado((int)$id_usuarios)){
							$user_invalid = false;

							// ===== Incluir a confirmação do acesso para poder remover qualquer limitação de acesso do tipo específico.

							autenticacao_acesso_confirmar(['tipo' => 'login']);

							// ===== Interceptador 2FA (req-030): se o 2FA se aplicar, interrompe o login até a verificação do segundo fator.

							if(perfil_usuario_2fa_interceptar($id_usuarios, isset($_REQUEST['permanecer-logado']), 'password', $senha_hash)){
								return;
							}

							// ===== Caso o usuário escolher a opção para manter logado, gera token de autenticação com tempo de expiração, senão será expirado assim que o usuário fechar navegador

							if(isset($_REQUEST['permanecer-logado'])){
								usuario_gerar_token_autorizacao(Array(
									'id_usuarios' => $id_usuarios,
									'metodo_login' => 'password',
								));
							} else {
								usuario_gerar_token_autorizacao(Array(
									'id_usuarios' => $id_usuarios,
									'metodo_login' => 'password',
									'sessao' => true,
								));
							}

							perfil_usuario_sessao_assumir($id_usuarios);

							// ===== Registrar marcadores de Session Hijacking (req-030)

							gestor_incluir_biblioteca('seguranca');
							seguranca_sessao_registrar();

						} else {
							$user_inactive = true;
						}
					}
				}
			}
		} elseif(!$captchaV2Exigido) {
			// ===== Se o recaptcha for inválido, alertar o usuário.
			
			sleep(3);
			
			$botaoTxt = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-recaptcha-invalid-btn'));
			
			$alerta = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-recaptcha-invalid'));
			
			$alerta = modelo_var_troca_tudo($alerta,"#url#",'<a href="'.$_GESTOR['url-raiz'] . $_GESTOR['pagina#contato-url'].'">'.$botaoTxt.'</a>');
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar('signin/');
		}
	
		// ===== Se o usuário for inválido, redirecionar signin.
		
		if(!$captchaV2Exigido && $user_invalid){
			autenticacao_acesso_falha(['tipo' => 'login']);
			
			sleep(3);
			
			if($user_inactive){
				interface_alerta(Array(
					'redirect' => true,
					'msg' => !empty($_GESTOR['usuario-assinatura-bloqueada'][(int)($id_usuarios ?? 0)])
						? gestor_variaveis(Array('modulo' => 'equipe', 'id' => 'team-subscription-blocked'))
						: gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-user-inactive'))
				));
			} else {
				interface_alerta(Array(
					'redirect' => true,
					'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-user-or-password-invalid'))
				));
			}
			
			gestor_redirecionar('signin/');
		}
		
		// ===== Se o usuário for válido, redirecionar para o local pretendido se houver, senão para dashboard.
		if (!$captchaV2Exigido && !$user_invalid) {
			hook_do_action('perfil-usuario', 'login.sucesso', (int)$id_usuarios);
			hook_do_action('perfil-usuario', 'login.distribuido', (int)$id_usuarios);
		}
		
		if(!$captchaV2Exigido){
			if(existe(gestor_sessao_variavel("redirecionar-local"))){
				gestor_redirecionar();
			} else {
				gestor_redirecionar(perfil_usuario_destino_inicial($id_usuarios));
			}
		}
	}
	
	// ===== Verifica se o cookie está ativo no navegador do usuário.
	// req-109: fluxo de autenticação exige sessão por cookie — mantém o round-trip de verificação.

	gestor_cookie_verificacao(true);
	
	// ===== Mostrar ou ocultar mensagem de bloqueio caso o IP esteja bloqueado.
	
	gestor_incluir_biblioteca('pagina');
	// req-169: o bloqueio passa a dizer ATE QUANDO. Sem isso, o cliente legitimo que errou a senha
	// fica sem saber se volta em minutos ou no dia seguinte, e abre chamado no suporte.
	// req-106 §9: registrado como marcador FINAL, e nao trocado aqui. A mensagem pode vir do
	// componente do nucleo ou da variavel `login-blocked-message` — e a variavel so entra na
	// pagina depois deste ponto, entao a troca imediata nao alcancava as telas de projeto.
	// Fica FORA do if: e o ramo `else` que mantem a mensagem de bloqueio na pagina (no ramo de cima,
	// `pagina_celula(...,true)` REMOVE a celula porque o acesso esta liberado).
	$_GESTOR['pagina-marcadores-finais']['#bloqueio_liberacao#'] =
		!empty($acesso['tempo_bloqueio']) ? date('d/m/Y H:i', (int)$acesso['tempo_bloqueio']) : '';

	if($acesso['permitido']){	
		$cel_nome = 'bloqueado-mensagem'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	} else {
		$cel_nome = 'formulario'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	}
	
	// ===== Incluir o provedor ativo nas telas de autenticação.
	perfil_usuario_captcha_assets($acesso, !empty($captchaV2Exigido));
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Renderização dinâmica dos métodos de login (req-030)

	$senhaAtiva = (($_ENV['AUTH_METHOD_PASSWORD_ACTIVE'] ?? 'true') === 'true');
	$emailAtivo = (($_ENV['AUTH_METHOD_EMAIL_ACTIVE'] ?? 'false') === 'true');
	// REQ-322: provedor social só vale quando ligado E validado pelo "Testar conexão" do painel.
	gestor_incluir_biblioteca('oauth');
	$googleAtivo = oauth_provedor_disponivel('google');
	$metaAtivo = oauth_provedor_disponivel('meta');

	if(!$senhaAtiva && !$emailAtivo){
		$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- login-local < -->', '<!-- login-local > -->', '');
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#login-method-switch#', '');
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#login-method-default#', 'password');
	} else {
		$loginMethodDefault = $senhaAtiva ? 'password' : 'email';
		$loginMethodSwitch = '';

		if($senhaAtiva && $emailAtivo){
			$labelSenha = ($_GESTOR['linguagem-codigo'] === 'en') ? 'Sign in with Password' : 'Entrar com Senha';
			$labelEmail = ($_GESTOR['linguagem-codigo'] === 'en') ? 'Sign in with Email Code' : 'Entrar com Código por E-mail';
			$loginMethodSwitch = perfil_usuario_login_method_switch($labelSenha,$labelEmail);
		}

		if(!$senhaAtiva){
			$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- login-senha < -->', '<!-- login-senha > -->', '');
		}

		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#login-method-switch#', $loginMethodSwitch);
		$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#login-method-default#', $loginMethodDefault);
	}

	$provedores = Array();

	// REQ-325: o provedor social recusa abrir dentro de iframe (REQ-315). No iframe distribuído, cada botão
	// abre o provedor numa popup do Central; ao fim, a popup devolve o login ao iframe.
	$popupSocial = null;
	if(!empty($_GESTOR['distributed-frame'])){
		$raizIframe = (string)parse_url($_GESTOR['url-raiz'], PHP_URL_PATH);
		if(($_GESTOR['distributed-frame']['tipo'] ?? '') === 'login' && modulo_distribuido_popup_retorno($raizIframe) !== ''){
			$popupSocial = $_GESTOR['url-raiz'];
		} else {
			$googleAtivo = false; $metaAtivo = false;
		}
	}

	if($googleAtivo){
		$provedores['google'] = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'login-with-google'));
	}
	if($metaAtivo){
		$provedores['meta'] = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'login-with-meta'));
	}

	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#login-social#', perfil_usuario_login_social($provedores, $senhaAtiva || $emailAtivo, $popupSocial));

	// REQ-384: a chave de acesso é mais uma opção; some sem afetar as outras.
	gestor_incluir_biblioteca('passkeys');
	if($acesso['permitido'] && passkeys_disponivel()){
		gestor_incluir_biblioteca('seguranca');
		$_GESTOR['pagina'] = perfil_usuario_bloco_manter($_GESTOR['pagina'],'login-passkey');
		// O `global.js` envia este token no cabeçalho dos dois pedidos e o renova se vencer.
		$_GESTOR['javascript-vars']['csrfToken'] = gestor_csrf_token();
	} else {
		$_GESTOR['pagina'] = perfil_usuario_bloco_remover($_GESTOR['pagina'],'login-passkey');
	}

	// REQ-374: cadastro público fechado esconde "Faça seu cadastro" (login, iframe e idiomas).
	if(!cadastro_publico_permitido('nativo', Array('canal' => 'signin-link'))){
		$_GESTOR['pagina'] = perfil_usuario_signup_links_remover($_GESTOR['pagina']);
	}

	// REQ-325: no iframe distribuído, "Faça seu cadastro" abre o cadastro do Central numa nova aba.
	if(!empty($_GESTOR['distributed-frame'])){
		$_GESTOR['pagina'] = perfil_usuario_signup_nova_aba($_GESTOR['pagina'], modulo_distribuido_popup_raiz($_GESTOR['url-raiz']));
	}

	// ===== Interface finalizar opções

	$formulario['validacao'] = Array();
	if($senhaAtiva || $emailAtivo){
		$formulario['validacao'][] = Array(
			'regra' => 'texto-obrigatorio',
			'campo' => 'usuario',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')),
		);
	}
	if($senhaAtiva && !$emailAtivo){
		$formulario['validacao'][] = Array(
			'regra' => 'texto-obrigatorio',
			'campo' => 'senha',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
		);
	}

	interface_formulario_validacao($formulario);
}

// ===== Helpers de Login com 2FA e Social (req-030) =====

/**
 * Grava o desafio pendente do login.
 *
 * REQ-411: uma variável só, para a conta e a etapa mudarem juntas. Em variáveis separadas, dois pedidos simultâneos
 * na mesma sessão podiam combinar a conta de um com a etapa já vencida do outro.
 *
 * @param int $id_usuarios Conta do desafio.
 * @param bool $permanecerLogado Escolha da pessoa, aplicada só na conclusão.
 * @param string $mode `verify` ou `setup`.
 * @param string $type `app`, `email` ou vazio.
 * @param string $origin Método do primeiro fator. `email_code` indica que a primeira etapa ainda não foi provada;
 *                       depois do código certo passa a `email_code+2fa`.
 *
 * `em` é a hora em que a primeira etapa foi provada. `segredo` só aparece durante a configuração do aplicativo: nasce
 * com o desafio e vai para a conta junto com a ativação, nunca antes.
 */
function perfil_usuario_2fa_pendente_gravar($id_usuarios, $permanecerLogado, $mode, $type, $origin, $senha = ''){
	gestor_sessao_variavel('pending_2fa', Array(
		'user' => (int)$id_usuarios,
		'keep' => $permanecerLogado ? 1 : 0,
		'mode' => (string)$mode,
		'type' => (string)$type,
		'origin' => (string)$origin,
		'senha' => (string)$senha,
		'em' => time(),
	));
}

/**
 * REQ-377: marca da senha em vigor, guardada no desafio quando a senha é provada. Trocar a senha a muda.
 *
 * @param string|null $hash Hash da senha provada; `null` lê o da conta.
 * @return string Vazia sem conta ativa ou sem senha.
 */
function perfil_usuario_2fa_senha_marca($id_usuarios, $hash = null, $travar = false): string {
	global $_BANCO, $_CONFIG;

	if($hash === null){
		// Na transação, a leitura travada enxerga a troca de senha que acabou de ser confirmada e segura a próxima.
		$linhas = banco_select_name('senha', 'usuarios', "WHERE id_usuarios='".(int)$id_usuarios."' AND status='A'".($travar && ($_BANCO['tipo'] ?? '') !== 'sqlite' ? ' FOR UPDATE' : ''));
		$hash = $linhas[0]['senha'] ?? '';
	}

	return (string)$hash === '' ? '' : hash_hmac('sha256', 'senha-2fa-'.(int)$id_usuarios.':'.$hash, (string)$_CONFIG['usuario-hash-password']);
}

/** A senha provada neste desafio ainda é a da conta? Quem começou por outro meio e não a provou não depende dela. */
function perfil_usuario_2fa_senha_vale($pendente, $travar = false): bool {
	$marca = (string)($pendente['senha'] ?? '');
	if($marca === '') return $pendente['origin'] !== 'password';

	return hash_equals(perfil_usuario_2fa_senha_marca($pendente['user'], null, $travar), $marca);
}

/** A senha mudou depois de provada: o desafio termina e a entrada recomeça. */
function perfil_usuario_2fa_senha_mudou($pendente){
	perfil_usuario_2fa_limpar_sessao();
	interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var('login-2fa-password-changed')));
	gestor_redirecionar($pendente['origin'] === 'session' ? 'signin-2fa/' : 'signin/');
}

/** Quanto vale a primeira etapa já provada, em segundos. Dá tempo de instalar o aplicativo durante a configuração. */
function perfil_usuario_2fa_prazo(){
	return 900;
}

/** Lê o desafio pendente do login, ou null. */
function perfil_usuario_2fa_pendente(){
	$pendente = gestor_sessao_variavel('pending_2fa');

	return is_array($pendente) && !empty($pendente['user']) ? $pendente : null;
}

/**
 * Limpa o estado de 2FA pendente da sessão.
 *
 * Apaga por nome: dois pedidos simultâneos podem ter criado duas linhas, e `gestor_sessao_variavel_del()` tira uma só.
 */
function perfil_usuario_2fa_limpar_sessao(){
	banco_delete('sessoes_variaveis', "WHERE id_sessoes='".gestor_sessao_id()."' AND variavel IN ('pending_2fa','pending_2fa_tentativas')");
}

/**
 * REQ-411: liga o segundo fator por e-mail numa conta que ainda não tem um. O aplicativo é ligado por `two_factor_app_ligar()`.
 *
 * A condição no banco impede que uma configuração em paralelo troque um fator já ativo.
 *
 * @param array|null $hashes Hashes dos códigos de recuperação; `null` não mexe neles.
 * @return bool `false` se a conta já tinha fator ou nada foi gravado.
 */
function perfil_usuario_2fa_matricular_email($id_usuarios, $hashes = null){
	banco_update_campo('two_factor_enabled', '1');
	banco_update_campo('two_factor_type', 'email');
	banco_update_campo('two_factor_secret', '');
	if($hashes !== null) banco_update_campo('two_factor_recovery_codes', json_encode($hashes));
	banco_update_executar('usuarios', "WHERE id_usuarios='".(int)$id_usuarios."' AND (two_factor_enabled IS NULL OR two_factor_enabled=0)");

	return banco_linhas_afetadas() === 1;
}

/**
 * REQ-377: muda o segundo fator e encerra os acessos abertos da conta na mesma transação. Se uma parte falha, nada muda.
 *
 * @param callable $mudar `fn(): array{ok:bool,code?:string}`. Não pode redirecionar nem usar a rede.
 * @param string|null $manter `pubID` da sessão que continua; vazio encerra todas.
 * @param string|null $marca Marca da senha conferida neste pedido: se a senha mudou depois disso, nada é gravado.
 */
function perfil_usuario_2fa_mudar($id_usuarios, callable $mudar, $manter = null, $marca = null): array {
	global $_GESTOR;

	require_once $_GESTOR['bibliotecas-path'].'autoridade-administrativa.php';
	return autoridade_executar(function() use ($id_usuarios, $mudar, $manter, $marca){
		if($marca !== null && !hash_equals(perfil_usuario_2fa_senha_marca($id_usuarios, null, true), $marca)) return Array('ok' => false, 'code' => 'SENHA_MUDOU');
		$retorno = $mudar();
		if(!$retorno['ok']) return $retorno;

		return two_factor_encerrar_acessos($id_usuarios, $manter) ? $retorno : Array('ok' => false, 'code' => 'ACESSOS_INDISPONIVEIS');
	}, Array());
}

/**
 * REQ-377: confere um código sob o limite da conta, que soma navegador e app. O erro conta; no limite nada é conferido.
 *
 * `AUTH_2FA_MAX_ATTEMPTS=0` continua desligando o limite no navegador, menos para administrador alcançado pela política.
 *
 * @param callable $conferir `fn(): array{ok:bool,msg?:string,recuperacao?:bool}`; `msg` é o id da variável do texto.
 * @return array{ok:bool,msg:string,recuperacao:bool,bloqueado:bool}
 */
function perfil_usuario_2fa_sob_limite($id_usuarios, callable $conferir): array {
	gestor_incluir_biblioteca('2fa');

	$padrao = Array('ok' => false, 'msg' => 'security-2fa-code-invalid', 'recuperacao' => false, 'bloqueado' => false);
	if(perfil_usuario_2fa_tentativas_max() === 0){
		$exigencia = two_factor_exigencia($id_usuarios);
		if(!$exigencia['admin'] && $exigencia['modo'] !== 'indisponivel') return $conferir() + $padrao;
	}
	$limite = two_factor_limite_reservar($id_usuarios);
	if($limite !== true) return Array('msg' => $limite === false ? 'login-2fa-blocked' : 'login-2fa-unavailable', 'bloqueado' => true) + $padrao;

	$retorno = $conferir() + $padrao;
	if($retorno['ok']) two_factor_limite_devolver($id_usuarios);

	return $retorno;
}

/**
 * REQ-377: confere o segundo fator que a conta tem agora. O código do aplicativo e o de recuperação valem uma vez.
 *
 * O de recuperação só é tentado depois que o fator normal falha: tentar antes gastaria um a cada digitação errada.
 *
 * @param bool $recuperacao Aceita código de recuperação.
 * @return array Ver `perfil_usuario_2fa_sob_limite()`.
 */
function perfil_usuario_2fa_conferir($id_usuarios, $codigo, $recuperacao = true): array {
	$id_usuarios = (int)$id_usuarios;
	$codigo = is_string($codigo) && strlen($codigo) <= 64 ? trim($codigo) : '';

	return perfil_usuario_2fa_sob_limite($id_usuarios, function() use ($id_usuarios, $codigo, $recuperacao){
		$conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('two_factor_enabled', 'two_factor_type', 'two_factor_secret'), 'extra' => "WHERE id_usuarios='".$id_usuarios."'"));
		if($codigo === '' || !$conta || empty($conta['two_factor_enabled'])) return Array('ok' => false);

		$email = $conta['two_factor_type'] === 'email';
		if($email ? two_factor_email_validate($id_usuarios, $codigo) : two_factor_totp_aceitar($id_usuarios, $codigo)) return Array('ok' => true);
		if($recuperacao && two_factor_recuperacao_consumir($id_usuarios, $codigo)) return Array('ok' => true, 'recuperacao' => true);

		// Código certo recusado é código já usado: a pessoa precisa saber que basta esperar o próximo.
		return Array('ok' => false, 'msg' => !$email && two_factor_validate_code($conta['two_factor_secret'], $codigo) ? 'security-2fa-code-used' : 'security-2fa-code-invalid');
	});
}

/** REQ-377: avisa o titular e devolve o complemento da mensagem: vazio, ou o texto de que o e-mail não saiu. */
function perfil_usuario_2fa_avisar($id_usuarios, $evento){
	return two_factor_notificar($id_usuarios, $evento) ? '' : ' '.perfil_usuario_seguranca_var('two-factor-mail-failed');
}

/** REQ-377: entrou com código de recuperação. O aviso aparece na próxima tela. */
function perfil_usuario_2fa_recuperacao_usada($id_usuarios){
	interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var('login-2fa-recovery-used').perfil_usuario_2fa_avisar($id_usuarios, 'codigo-usado')));
}

/** REQ-377: dez códigos de recuperação novos, ou nenhum se a migração deles está pendente. */
function perfil_usuario_2fa_codigos_novos(){
	gestor_incluir_biblioteca('usuario');

	return usuario_recovery_codes_disponivel() ? usuario_recovery_codes_gerar(10) : Array();
}

/** REQ-377: segredo em configuração, cifrado para a sessão e preso à conta. */
function perfil_usuario_2fa_segredo_cifrar($segredo, $id_usuarios){
	global $_CONFIG;

	gestor_incluir_biblioteca('modulo-distribuido');
	return (string)modulo_distribuido_cifrar(Array('segredo' => (string)$segredo), $_CONFIG['usuario-hash-password'], 'segredo-2fa-'.(int)$id_usuarios);
}

/** Vazio quando não há segredo, foi gravado por versão anterior ou é de outra conta: a tela mostra um novo. */
function perfil_usuario_2fa_segredo_abrir($cifrado, $id_usuarios){
	global $_CONFIG;

	if(!is_string($cifrado) || $cifrado === '') return '';
	gestor_incluir_biblioteca('modulo-distribuido');
	$dados = modulo_distribuido_decifrar($cifrado, $_CONFIG['usuario-hash-password'], 'segredo-2fa-'.(int)$id_usuarios);

	return is_array($dados) ? (string)($dados['segredo'] ?? '') : '';
}

/** REQ-411: sem conseguir ler a exigência da conta, o login não segue. */
function perfil_usuario_2fa_indisponivel(){
	global $_GESTOR;

	perfil_usuario_2fa_limpar_sessao();
	interface_alerta(Array('redirect' => true, 'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'login-2fa-unavailable'))));
	gestor_redirecionar('signin/');
}

/**
 * REQ-353 (C-AUTH-005, zona AMARELA): máximo de códigos errados por desafio de segundo fator.
 *
 * Lido de `.env` `AUTH_2FA_MAX_ATTEMPTS` (padrão 5). Valor `0` desliga o limite e devolve o
 * comportamento anterior.
 *
 * @return int
 */
function perfil_usuario_2fa_tentativas_max(){
	$valor = $_ENV['AUTH_2FA_MAX_ATTEMPTS'] ?? '5';

	return is_numeric($valor) ? max(0, (int)$valor) : 5;
}

/**
 * REQ-353 (C-AUTH-005): conta uma tentativa errada. Função PURA.
 *
 * @param mixed $tentativas Tentativas erradas já registradas no desafio (sessão).
 * @param int $max Limite; 0 desliga.
 * @return array ['tentativas' => int, 'esgotado' => bool]
 */
function perfil_usuario_2fa_tentativa_registrar($tentativas, $max){
	$total = max(0, (int)$tentativas) + 1;

	return Array('tentativas' => $total, 'esgotado' => ((int)$max > 0 && $total >= (int)$max));
}

/**
 * REQ-353 (C-AUTH-005): registra um código errado no desafio pendente. No limite, descarta o código
 * por e-mail ainda válido e devolve true: o chamador encerra o desafio e manda refazer o login.
 * O contador fica na sessão do servidor (só zera ao concluir ou ao encerrar o desafio), então
 * reiniciar exige repetir o primeiro fator; o usuário legítimo nunca fica bloqueado: só refaz o login.
 *
 * @param string $chaveSessao Variável de sessão do contador.
 * @param int $id_usuarios Usuário do desafio.
 * @param int|null $max Limite deste desafio; `null` usa o da instalação, em que `0` desliga.
 * @return bool true quando as tentativas se esgotaram.
 */
function perfil_usuario_2fa_falha_registrar($chaveSessao, $id_usuarios, $max = null){
	$registro = perfil_usuario_2fa_tentativa_registrar(gestor_sessao_variavel($chaveSessao), $max ?? perfil_usuario_2fa_tentativas_max());

	if(!$registro['esgotado']){
		gestor_sessao_variavel($chaveSessao, $registro['tentativas']);
		return false;
	}

	gestor_sessao_variavel_del($chaveSessao);
	banco_update_campo('two_factor_email_code', '');
	banco_update_executar('usuarios', "WHERE id_usuarios='".(int)$id_usuarios."'");

	return true;
}

/**
 * Conclui o login gerando o token de autorização e redirecionando ao destino.
 */
function perfil_usuario_destino_inicial($id_usuarios){
	$usuario = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('id_usuarios_perfis'),
		'extra' => "WHERE id_usuarios='".(int)$id_usuarios."' AND status='A'"));
	return gestor_perfil_pagina_inicial($usuario['id_usuarios_perfis'] ?? 0);
}

/** Cria a sessão do navegador. Não redireciona: `perfil_usuario_login_seguir()` leva ao destino. */
function perfil_usuario_sessao_abrir($id_usuarios, $permanecerLogado, $metodoLogin = null){
	$id_usuarios = (int)$id_usuarios;

	if($permanecerLogado){
		usuario_gerar_token_autorizacao(Array('id_usuarios' => $id_usuarios, 'metodo_login' => $metodoLogin));
	} else {
		usuario_gerar_token_autorizacao(Array('id_usuarios' => $id_usuarios, 'metodo_login' => $metodoLogin, 'sessao' => true));
	}
	perfil_usuario_sessao_assumir($id_usuarios);

	// ===== Registrar marcadores de Session Hijacking (req-030)

	gestor_incluir_biblioteca('seguranca');
	seguranca_sessao_registrar();
	hook_do_action('perfil-usuario', 'login.sucesso', $id_usuarios);
}

/**
 * REQ-377: a sessão recém-gerada passa a ser a desta requisição. Sem isso, o que roda depois do login (retorno distribuído)
 * consultaria a sessão anterior deste navegador, já apagada.
 */
function perfil_usuario_sessao_assumir($id_usuarios){
	global $_GESTOR;

	if(empty($_GESTOR['usuario-token-gerado'])) return;
	if((int)($_GESTOR['usuario-id'] ?? 0) !== (int)$id_usuarios) unset($_GESTOR['usuario']);
	$_GESTOR['usuario-id'] = (int)$id_usuarios;
	$_GESTOR['usuario-token-id'] = $_GESTOR['usuario-token-gerado'];
	$_GESTOR['permissao-token-resultado'] = true;
	admin_esquecer();
}

/** REQ-377: entrega ao navegador a sessão criada com `adiar`, já confirmada no banco. */
function perfil_usuario_sessao_entregar($id_usuarios){
	global $_GESTOR;

	foreach($_GESTOR['usuario-token-cookies'] ?? Array() as $cookie) gestor_cookie_emitir(...$cookie);
	unset($_GESTOR['usuario-token-cookies']);
	if(isset($_GESTOR['session-id'])) usuario_autorizacao_provisoria(Array('invalidar' => true));
	perfil_usuario_sessao_assumir($id_usuarios);
}

function perfil_usuario_login_seguir($id_usuarios){
	hook_do_action('perfil-usuario', 'login.distribuido', (int)$id_usuarios);

	if(existe(gestor_sessao_variavel('redirecionar-local'))){
		gestor_redirecionar();
	} else {
		gestor_redirecionar(perfil_usuario_destino_inicial($id_usuarios));
	}
}

function perfil_usuario_finalizar_login($id_usuarios, $permanecerLogado, $metodoLogin = null){
	perfil_usuario_sessao_abrir($id_usuarios, $permanecerLogado, $metodoLogin);
	perfil_usuario_login_seguir($id_usuarios);
}

/** REQ-377: `pubID` da sessão aberta neste navegador, se for desta conta; senão, vazio. */
function perfil_usuario_sessao_desta_conta($id_usuarios){
	global $_GESTOR;

	return gestor_permissao_token() && (int)($_GESTOR['usuario-id'] ?? 0) === (int)$id_usuarios ? (string)($_GESTOR['usuario-token-id'] ?? '') : '';
}

/** A sessão continua aberta depois de fechar o navegador? */
function perfil_usuario_sessao_persistente($pubID){
	$sessao = banco_select(Array('unico' => true, 'tabela' => 'usuarios_tokens', 'campos' => Array('expiration'), 'extra' => "WHERE pubID='".banco_escape_field((string)$pubID)."'"));

	return $sessao && (int)$sessao['expiration'] > 0;
}

/**
 * REQ-377: troca o identificador da sessão atual, depois de uma mudança de fator. Duração e método continuam os mesmos.
 *
 * @param string|null $metodo Método novo; `null` conserva o gravado.
 */
function perfil_usuario_sessao_trocar($id_usuarios, $metodo = null){
	global $_GESTOR;

	$pubID = (string)($_GESTOR['usuario-token-id'] ?? '');
	if($pubID === '') return;
	gestor_incluir_biblioteca('usuario');

	$dados = Array('id_usuarios' => (int)$id_usuarios, 'metodo_login' => $metodo ?? usuario_token_metodo_login($pubID), 'adiar' => true);
	if(!perfil_usuario_sessao_persistente($pubID)) $dados['sessao'] = true;
	if(!usuario_gerar_token_autorizacao($dados)) return;
	$apagou = banco_delete('usuarios_tokens', "WHERE pubID='".banco_escape_field($pubID)."' AND id_usuarios='".(int)$id_usuarios."'");
	if($apagou === false || banco_linhas_afetadas() !== 1){
		// A sessão foi encerrada enquanto isso (senha redefinida, por exemplo): a nova não pode sobreviver a ela. Se o banco recusou a
		// exclusão, o navegador segue com a que já tem.
		banco_delete('usuarios_tokens', "WHERE pubID='".banco_escape_field($_GESTOR['usuario-token-gerado'])."'");
		return;
	}
	perfil_usuario_sessao_entregar($id_usuarios);
}

/**
 * Método de login gravado depois do desafio 2FA (REQ-326).
 *
 * O código por e-mail que conclui sozinho é o próprio fator único, então fica sem o sufixo. Quando houve
 * segunda etapa, a origem já chega como `email_code+2fa` (REQ-411). Os demais métodos ganham `+2fa`.
 *
 * @param mixed $origem Campo `origin` do desafio pendente.
 * @return string|null
 */
function perfil_usuario_2fa_metodo_login($origem){
	$origem = usuario_metodo_login_normalizar($origem);

	if($origem === null) return null;
	if($origem === 'email_code' || substr($origem, -4) === '+2fa') return $origem;

	return $origem.'+2fa';
}

/**
 * Interceptador 2FA pós-credenciais. Retorna true (e redireciona) quando o 2FA
 * se aplica ao usuário (já habilitado, ou obrigatório globalmente). Caso contrário
 * retorna false e o login segue normalmente.
 *
 * REQ-411: com `email_code`, o primeiro fator foi o código de e-mail. A exigência é a mesma, mas outro código para a
 * mesma caixa não acrescenta prova: o login só termina ali quando o e-mail é o fator da própria conta, ou o único
 * método que a instalação aceita.
 *
 * REQ-377: para administrador alcançado pela política, só senha e aplicativo abrem a sessão. Aqui o desafio é aberto em
 * qualquer origem; `signin-2fa/` pede o que faltar.
 *
 * @param string|null $senhaHash Hash da senha que acabou de ser conferida, quando a origem é `password`.
 */
function perfil_usuario_2fa_interceptar($id_usuarios, $permanecerLogado, $metodoLogin = 'password', $senhaHash = null){
	gestor_incluir_biblioteca('2fa');

	$id_usuarios = (int)$id_usuarios;
	$exigencia = two_factor_exigencia($id_usuarios);

	// 2FA não se aplica: login normal.
	if(!$exigencia['exigido']) return false;

	if($exigencia['modo'] === 'indisponivel'){
		perfil_usuario_2fa_indisponivel();
		return true;
	}

	$tipo = $exigencia['tipo'];
	$admin = !empty($exigencia['admin']);

	if($metodoLogin === 'email_code'){
		$soEmail = (($_ENV['AUTH_2FA_METHOD_APP'] ?? 'true') !== 'true') && (($_ENV['AUTH_2FA_METHOD_EMAIL'] ?? 'true') === 'true');
		if(!$admin && ($exigencia['modo'] === 'verify' ? $tipo === 'email' : $soEmail)) return false;

		$metodoLogin = 'email_code+2fa';
	}

	perfil_usuario_2fa_desafio_abrir($id_usuarios, $permanecerLogado, $exigencia, $metodoLogin, $senhaHash);

	gestor_redirecionar('signin-2fa/');
	return true;
}

/** Abre o desafio de segundo fator para `signin-2fa/`, sem redirecionar. */
function perfil_usuario_2fa_desafio_abrir($id_usuarios, $permanecerLogado, $exigencia, $metodoLogin, $senhaHash = null){
	$tipo = $exigencia['tipo'];

	// REQ-326: o método do primeiro fator acompanha o desafio até a sessão ser criada.
	perfil_usuario_2fa_pendente_gravar($id_usuarios, $permanecerLogado, $exigencia['modo'], $tipo, $metodoLogin,
		$metodoLogin === 'password' ? perfil_usuario_2fa_senha_marca($id_usuarios, $senhaHash) : '');

	// Método e-mail: dispara o código imediatamente. O administrador que ainda deve a senha o recebe depois dela.
	if($tipo === 'email' || (!empty($exigencia['admin']) && $metodoLogin === 'password' && $exigencia['fator_atual'] === 'email')){
		$dados = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('email'), 'extra' => "WHERE id_usuarios='".$id_usuarios."'"));
		if($dados && !empty($dados['email'])) two_factor_email_send_code($id_usuarios, $dados['email']);
	}
}

/**
 * Inicia o fluxo de login social redirecionando ao provedor.
 */
function perfil_usuario_social_login(){
	global $_GESTOR;

	gestor_incluir_biblioteca('oauth');

	$provider = isset($_REQUEST['provider']) && is_string($_REQUEST['provider']) ? strtolower($_REQUEST['provider']) : '';

	// O state e o callback precisam da mesma sessão de navegador. Abra o fluxo
	// na origem pública antes de consumir o código da popup ou gravar o state.
	$origem = oauth_redirect_origin();
	if (!oauth_navegador_na_origem_publica() && oauth_provedor_disponivel($provider)) {
		$query = ['provider' => $provider];
		foreach (['distributed_popup', 'app_id', 'modulo'] as $campo) {
			if (is_string($_GET[$campo] ?? null)) $query[$campo] = $_GET[$campo];
		}
		header('Cache-Control: no-store');
		header('Location: ' . $origem . $_GESTOR['url-raiz'] . 'social-login/?' . http_build_query($query));
		exit;
	}

	// REQ-325: popup aberta pelo iframe distribuído. O contexto de login do iframe passa para esta
	// janela (código de uso único) e segue na sessão por todo o fluxo, inclusive pelo 2FA.
	if(isset($_GET['distributed_popup'])){
		gestor_incluir_biblioteca('modulo-distribuido');
		if(!oauth_provedor_disponivel($provider)
			|| !modulo_distribuido_popup_receber($_GET['distributed_popup'], $_GET['app_id'] ?? '', $_GET['modulo'] ?? '')){
			header('Cache-Control: no-store');
			gestor_redirecionar('signin/');
		}
	}

	// REQ-322: provedor sem teste válido não inicia o fluxo nem por URL direta.
	$url = oauth_provedor_disponivel($provider) ? oauth_redirect_url($provider) : false;

	if($url){
		gestor_sessao_variavel('oauth_action', 'login');
		header('Location: '.$url);
		exit;
	}

	gestor_redirecionar('signin/');
}

/**
 * Callback OAuth (login ou vínculo de conta social).
 */
function perfil_usuario_oauth_callback(){
	global $_GESTOR;

	gestor_incluir_biblioteca('oauth');

	$code = isset($_REQUEST['code']) ? $_REQUEST['code'] : '';
	$state = isset($_REQUEST['state']) ? $_REQUEST['state'] : '';
	$provider = gestor_sessao_variavel('oauth_provider');
	$redirectUri = gestor_sessao_variavel('oauth_redirect_uri');
	$action = gestor_sessao_variavel('oauth_action');
	if(!existe($action)) $action = 'login';

	// Proteção CSRF via state.
	if(!is_string($code) || $code === '' || !is_string($redirectUri) || $redirectUri === '' || !oauth_validate_state($state)){
		interface_alerta(Array('redirect' => true, 'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'alert-user-or-password-invalid'))));
		gestor_redirecionar('signin/');
		return;
	}

	gestor_sessao_variavel_del('oauth_state');
	gestor_sessao_variavel_del('oauth_provider');
	gestor_sessao_variavel_del('oauth_redirect_uri');
	$perfil = oauth_authenticate_code($provider, $code, $redirectUri);

	if(!$perfil || empty($perfil['uid'])){
		interface_alerta(Array('redirect' => true, 'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'alert-user-or-password-invalid'))));
		gestor_redirecionar('signin/');
		return;
	}

	$provider = $perfil['provider'];
	$uid = $perfil['uid'];
	$email = isset($perfil['email']) ? $perfil['email'] : '';

	// ===== Vínculo de conta (a partir da rota de Segurança)
	if($action === 'link'){
		$id_usuarios = (int)gestor_sessao_variavel('oauth_link_user');
		gestor_sessao_variavel_del('oauth_action');
		gestor_sessao_variavel_del('oauth_link_user');

		// REQ-377: o vínculo começado antes de a política valer não termina em sessão limitada.
		$conectado = gestor_permissao_token();
		if($conectado && admin_sessao_limitada(gestor_usuario())){
			interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_2fa_pendente_mensagem()));
			gestor_redirecionar('signin-2fa/');
			return;
		}

		// REQ-434: a confirmação da senha é conferida de novo aqui, onde o vínculo é gravado. Precisa estar no prazo e ser do
		// mesmo acesso e da mesma conta que começaram o fluxo.
		gestor_incluir_biblioteca('usuario');
		if(!$conectado || $id_usuarios <= 0 || $id_usuarios !== (int)(gestor_usuario()['id_usuarios'] ?? 0)
			|| !usuario_autorizacao_provisoria(Array('verificar' => true))){
			interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var('security-social-link-reauth')));
			gestor_redirecionar('perfil-usuario/?configurar-seguranca=sim');
			return;
		}

		$jaExiste = banco_select(Array(
			'unico' => true,
			'tabela' => 'usuarios_provedores',
			'campos' => Array('id_usuarios_provedores'),
			'extra' => "WHERE provider_name='".banco_escape_field($provider)."' AND provider_uid='".banco_escape_field($uid)."'",
		));

		if(!$jaExiste){
			banco_insert_name_campo('usuario_id', $id_usuarios);
			banco_insert_name_campo('provider_name', $provider);
			banco_insert_name_campo('provider_uid', $uid);
			banco_insert_name_campo('created_at', date('Y-m-d H:i:s'));
			banco_insert_name(banco_insert_name_campos(), 'usuarios_provedores');
		}

		gestor_redirecionar('perfil-usuario/?configurar-seguranca=sim');
		return;
	}

	// ===== Login social
	gestor_sessao_variavel_del('oauth_action');

	$id_usuarios = 0;
	$vinculo = banco_select(Array(
		'unico' => true,
		'tabela' => 'usuarios_provedores',
		'campos' => Array('usuario_id'),
		'extra' => "WHERE provider_name='".banco_escape_field($provider)."' AND provider_uid='".banco_escape_field($uid)."'",
	));

	if($vinculo && !empty($vinculo['usuario_id'])){
		$id_usuarios = (int)$vinculo['usuario_id'];
	} else if($email !== '' && !empty($perfil['email_verified'])){
		// Sem vínculo: tenta casar pelo e-mail de um usuário existente e ativo.
		// REQ-434: só com e-mail verificado pelo provedor. Sem isso, bastaria informar lá o e-mail de alguém para entrar na conta dele.
		$usuarios = banco_select_name(
			banco_campos_virgulas(Array('id_usuarios', 'status')),
			"usuarios",
			"WHERE email='".banco_escape_field($email)."' AND status!='D'"
		);

		if($usuarios && isset($usuarios[0]['status']) && $usuarios[0]['status'] === 'A'){
			$id_usuarios = (int)$usuarios[0]['id_usuarios'];
			banco_insert_name_campo('usuario_id', $id_usuarios);
			banco_insert_name_campo('provider_name', $provider);
			banco_insert_name_campo('provider_uid', $uid);
			banco_insert_name_campo('created_at', date('Y-m-d H:i:s'));
			banco_insert_name(banco_insert_name_campos(), 'usuarios_provedores');
		}
	}

	// REQ-349: sem conta para este e-mail, quem iniciou o fluxo pode criá-la (ex.: funil de
	// contratação). O núcleo não cria usuário sozinho: o filtro devolve o id_usuarios criado ou 0.
	// Só e-mail verificado pelo provedor e sem cadastro algum (nem inativo) chega ao filtro.
	// REQ-374: o filtro só é chamado com o cadastro público aberto ou canal autorizado validado no
	// servidor. A guarda final na escrita cabe ao hook criador (que pode consumir marca de uso único);
	// o núcleo valida o resultado criado e conclui o vínculo em passo único.
	if(!$id_usuarios && $email !== '' && !empty($perfil['email_verified']) && empty($usuarios)){
		$id_usuarios = perfil_usuario_oauth_novo_resolver($provider, $uid, $email, $perfil);
	}

	if(!$id_usuarios){
		interface_alerta(Array('redirect' => true, 'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'alert-user-or-password-invalid'))));
		gestor_redirecionar('signin/');
		return;
	}

	// Interceptador 2FA também no login social.
	if(perfil_usuario_2fa_interceptar($id_usuarios, true, 'oauth_'.$provider)){
		return;
	}

	perfil_usuario_finalizar_login($id_usuarios, true, 'oauth_'.$provider);
}

/**
 * Tela intermediária de 2FA (verificação ou configuração obrigatória) pós-credenciais.
 */
function perfil_usuario_signin_2fa(){
	global $_GESTOR;

	gestor_incluir_biblioteca('2fa');

	$pendente = perfil_usuario_2fa_pendente();
	if(!$pendente){
		// REQ-377: códigos de recuperação já mostrados, falta seguir; ou sessão limitada que chega sem desafio.
		if(perfil_usuario_2fa_continuar()) return;
		$pendente = perfil_usuario_2fa_abrir_da_sessao();
	}
	if(!$pendente){
		gestor_redirecionar('signin/');
		return;
	}

	if(isset($_REQUEST['cancelar'])){
		perfil_usuario_2fa_limpar_sessao();
		// Quem veio de uma sessão limitada sai dela: voltar ao login a deixaria aberta.
		gestor_redirecionar($pendente['origin'] === 'session' ? 'signout/' : 'signin/');
		return;
	}

	// Desafio aberto antes desta regra não traz a hora: o prazo começa agora.
	if(empty($pendente['em'])){
		$pendente['em'] = time();
		gestor_sessao_variavel('pending_2fa', $pendente);
	}

	$id_usuarios = (int)$pendente['user'];
	$mode = $pendente['mode'];
	$tipo = $pendente['type'];
	$permanecer = !empty($pendente['keep']);

	// REQ-411: `email_code` é a primeira etapa, ainda sem prova; `email_code+2fa`, a segunda.
	$primeiraEtapa = $pendente['origin'] === 'email_code';
	$emailConferido = $pendente['origin'] === 'email_code+2fa';

	// REQ-411: a primeira etapa provada não vale para sempre. O código de e-mail ainda não conferido tem prazo próprio.
	if(!$primeiraEtapa && (int)$pendente['em'] + perfil_usuario_2fa_prazo() < time()){
		perfil_usuario_2fa_limpar_sessao();
		interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var('login-2fa-expired')));
		gestor_redirecionar($pendente['origin'] === 'session' ? 'signin-2fa/' : 'signin/');
		return;
	}

	if(!perfil_usuario_2fa_senha_vale($pendente)){
		perfil_usuario_2fa_senha_mudou($pendente);
		return;
	}

	// Na segunda etapa vale o fator que a conta tem agora: ligado ou trocado em outra janela, o desafio acompanha.
	if(!$primeiraEtapa){
		$exigencia = two_factor_exigencia($id_usuarios);
		if($exigencia['modo'] === 'indisponivel'){
			perfil_usuario_2fa_indisponivel();
			return;
		}
		if($exigencia['admin'] || $pendente['origin'] === 'session'){
			perfil_usuario_signin_2fa_admin($pendente, $exigencia);
			return;
		}
		if($exigencia['modo'] === 'verify'){
			$mode = 'verify';
			$tipo = $exigencia['tipo'];
		}
	}

	$metodoApp = (($_ENV['AUTH_2FA_METHOD_APP'] ?? 'true') === 'true');
	// O e-mail já conferido na primeira etapa não serve de novo como segundo fator a configurar.
	$metodoEmail = !$emailConferido && (($_ENV['AUTH_2FA_METHOD_EMAIL'] ?? 'true') === 'true');
	$usaEmail = $mode === 'setup' ? $metodoEmail : $tipo === 'email';

	// ===== POST: validar e concluir
	if(isset($_REQUEST['_gestor-2fa'])){
		$codigo = isset($_REQUEST['codigo']) && is_string($_REQUEST['codigo']) ? $_REQUEST['codigo'] : '';
		$valido = false;
		$conferencia = Array('msg' => 'security-2fa-code-invalid', 'recuperacao' => false, 'bloqueado' => false);
		$mudar = null;
		$codigos = Array();

		if($primeiraEtapa){
			gestor_incluir_biblioteca('autenticacao');
			$valido = two_factor_email_validate($id_usuarios, $codigo);

			// O código de recuperação substitui o segundo fator, nunca o primeiro. Só continua aceito aqui quando o
			// e-mail é o fator da própria conta: é o resgate de quem perdeu a caixa de correio.
			if(!$valido){
				$exigencia = two_factor_exigencia($id_usuarios);
				$valido = $exigencia['modo'] === 'verify' && $exigencia['tipo'] === 'email'
					&& two_factor_recuperacao_consumir($id_usuarios, $codigo);
				$conferencia['recuperacao'] = $valido;
			}

			if($valido){
				autenticacao_acesso_confirmar(['tipo' => 'login']);
				if(perfil_usuario_2fa_interceptar($id_usuarios, $permanecer, 'email_code')) return;
			} else {
				autenticacao_acesso_falha(['tipo' => 'login']);
			}
		} elseif($mode === 'setup'){
			$codigos = perfil_usuario_2fa_codigos_novos();
			$hashes = array_map('usuario_recovery_code_hash', $codigos);
			if(($_REQUEST['metodo'] ?? 'app') === 'email'){
				if($metodoEmail) $conferencia = perfil_usuario_2fa_sob_limite($id_usuarios, fn() => Array('ok' => two_factor_email_validate($id_usuarios, $codigo)));
				$valido = !empty($conferencia['ok']);
				$mudar = fn() => Array('ok' => perfil_usuario_2fa_matricular_email($id_usuarios, $codigos ? $hashes : null), 'code' => 'FATOR_MUDOU');
			} else {
				// Sem segredo no desafio (aberto antes desta regra), a tela seguinte mostra um novo.
				$secret = perfil_usuario_2fa_segredo_abrir($pendente['segredo'] ?? '', $id_usuarios);
				$valido = $metodoApp && two_factor_validate_code($secret, $codigo);
				$mudar = fn() => Array('ok' => two_factor_app_ligar($id_usuarios, $secret, $codigo, $hashes), 'code' => 'FATOR_MUDOU');
			}
		} else {
			$conferencia = perfil_usuario_2fa_conferir($id_usuarios, $codigo);
			$valido = $conferencia['ok'];
		}

		if($valido){
			// REQ-377: o fator novo encerra as sessões abertas antes dele, e o titular é avisado.
			if(!perfil_usuario_2fa_entrar($pendente, perfil_usuario_2fa_metodo_login($pendente['origin']), $mudar)) return;
			if($conferencia['recuperacao']) perfil_usuario_2fa_recuperacao_usada($id_usuarios);
			if($mudar) perfil_usuario_2fa_matriculado($id_usuarios, 'ativado', $codigos);
			else perfil_usuario_login_seguir($id_usuarios);
			return;
		}

		interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var($conferencia['msg'])));

		// REQ-353 C-AUTH-005: esgotadas as tentativas, o desafio termina e o login recomeça.
		if($conferencia['bloqueado'] || perfil_usuario_2fa_falha_registrar('pending_2fa_tentativas', $id_usuarios)){
			perfil_usuario_2fa_limpar_sessao();
			gestor_redirecionar('signin/');
			return;
		}

		gestor_redirecionar('signin-2fa/');
		return;
	}

	// ===== GET: montar o conteúdo da tela
	$html = '';

	// Disparo/reenvio de código por e-mail (sem usuário logado, via link GET).
	if(isset($_REQUEST['enviar-email']) && $usaEmail){
		$d = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('email'), 'extra' => "WHERE id_usuarios='".$id_usuarios."'"));
		if($d && !empty($d['email'])){ two_factor_email_send_code($id_usuarios, $d['email']); }
		$html .= perfil_usuario_2fa_bloco('email-enviado');
	}

	$qrCodeNecessario = false;

	if($emailConferido){
		$html .= perfil_usuario_2fa_ajuda(perfil_usuario_seguranca_var('login-2fa-email-confirmed'));
	}

	if($mode === 'setup'){
		$html .= perfil_usuario_2fa_ajuda(perfil_usuario_seguranca_var('login-2fa-setup-help'));

		$html .= modelo_var_troca(
			perfil_usuario_2fa_bloco('metodo'),
			'#opcoes#',
			perfil_usuario_2fa_opcoes('perfil-usuario-2fa-campos','metodo-opcao',$metodoApp,$metodoEmail)
		);

		if($metodoApp){
			$qrCodeNecessario = true;
			// Um segredo por desafio: o que alguém viu e abandonou não serve para a configuração seguinte.
			$html .= perfil_usuario_2fa_qr($pendente);
		}

		if($metodoEmail){
			$html .= modelo_var_troca(perfil_usuario_2fa_bloco('email-bloco'),'#botao#',perfil_usuario_2fa_reenviar_email('signin-2fa/'));
		}
	} else {
		$chave = ($tipo === 'email') ? 'login-2fa-verify-email-help' : 'login-2fa-verify-app-help';
		$html .= perfil_usuario_2fa_ajuda(perfil_usuario_seguranca_var($chave));
		if($tipo === 'email'){
			$html .= perfil_usuario_2fa_reenviar_email('signin-2fa/');
		}
	}

	$aceitaRecuperacao = !$primeiraEtapa && $mode !== 'setup' && usuario_recovery_codes_disponivel();
	$html .= perfil_usuario_2fa_campo_codigo($aceitaRecuperacao);

	// req-119: o mesmo campo aceita um código de recuperação; o backend só o tenta depois de o
	// segundo fator normal falhar, então basta dizer isso ao usuário.
	if($aceitaRecuperacao){
		$html .= perfil_usuario_2fa_bloco('recovery-aviso');
	}

	perfil_usuario_2fa_tela($html, $qrCodeNecessario);
}

/** QR Code e chave do segredo deste desafio. O segredo nasce na primeira vez e fica cifrado na sessão. */
function perfil_usuario_2fa_qr($pendente){
	$id_usuarios = (int)$pendente['user'];
	$segredo = perfil_usuario_2fa_segredo_abrir($pendente['segredo'] ?? '', $id_usuarios);
	if($segredo === ''){
		$segredo = two_factor_generate_secret();
		$pendente['segredo'] = perfil_usuario_2fa_segredo_cifrar($segredo, $id_usuarios);
		gestor_sessao_variavel('pending_2fa', $pendente);
	}
	$conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('email'), 'extra' => "WHERE id_usuarios='".$id_usuarios."'"));

	$qr = modelo_var_troca(perfil_usuario_2fa_bloco('qr'),'#otpauth#',perfil_usuario_html(two_factor_get_qr_code($conta['email'] ?? '',$segredo)));

	return modelo_var_troca($qr,'#secret#',htmlspecialchars($segredo));
}

/**
 * Entrega a tela de `signin-2fa/`.
 *
 * @param bool $qr A tela desenha o QR Code, no navegador.
 * @param bool $acoes Mantém os botões Verificar e Cancelar.
 */
function perfil_usuario_2fa_tela($html, $qr = false, $acoes = true){
	global $_GESTOR;

	header('Cache-Control: no-store');
	// REQ-438: é a interface que mostra o motivo guardado por interface_alerta() na recusa anterior.
	interface_assets_incluir();
	$_GESTOR['pagina'] = $acoes ? perfil_usuario_bloco_manter($_GESTOR['pagina'], 'acoes') : perfil_usuario_bloco_remover($_GESTOR['pagina'], 'acoes');
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#conteudo-2fa#', $html);

	if($qr){
		gestor_pagina_javascript_incluir('<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>');
	}

	gestor_pagina_javascript_incluir();
}

// ===== Entrada de quem administra (REQ-377): senha e aplicativo, sempre os dois

/** Abre o desafio a partir da sessão limitada deste navegador (instalador, sessão antiga, conta promovida). */
function perfil_usuario_2fa_abrir_da_sessao(){
	global $_GESTOR;

	if(!gestor_permissao_token() || !admin_sessao_limitada(gestor_usuario())) return null;
	perfil_usuario_2fa_pendente_gravar($_GESTOR['usuario-id'], perfil_usuario_sessao_persistente($_GESTOR['usuario-token-id']), 'setup', '', 'session');

	return perfil_usuario_2fa_pendente();
}

/** Depois dos códigos de recuperação: segue para o destino do login, uma vez. */
function perfil_usuario_2fa_continuar(){
	$id_usuarios = (int)gestor_sessao_variavel('login_2fa_continuar');
	if($id_usuarios <= 0) return false;
	gestor_sessao_variavel_del('login_2fa_continuar');
	if(perfil_usuario_sessao_desta_conta($id_usuarios) === '') return false;
	perfil_usuario_login_seguir($id_usuarios);

	return true;
}

/**
 * Senha da conta no meio da entrada. Com sessão aberta, vale o limite dela; sem sessão, o da conta, porque aqui o
 * primeiro fator já foi provado e ninguém tranca a conta alheia.
 *
 * @return string `OK` ou um código de `usuario_reautenticar()`.
 */
function perfil_usuario_2fa_senha_conferir($id_usuarios, $senha){
	gestor_incluir_biblioteca(Array('usuario', 'usuario-exclusao'));
	$senha = is_string($senha) ? $senha : '';

	if(perfil_usuario_sessao_desta_conta($id_usuarios) !== ''){
		usuario_autorizacao_provisoria(Array('invalidar' => true));

		return usuario_reautenticar($senha)['code'];
	}

	$conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('id_usuarios', 'senha'), 'extra' => "WHERE id_usuarios='".(int)$id_usuarios."' AND status='A'"));
	if($conta && !usuario_exclusao_tem_senha($conta)) return 'REAUTH_UNAVAILABLE';
	if(!$conta || $senha === '') return 'REAUTH_REQUIRED';

	// O login grava e confere a senha já escapada; aqui precisa ser igual.
	$conferencia = perfil_usuario_2fa_sob_limite($id_usuarios, fn() => Array('ok' => password_verify(banco_escape_field($senha), (string)$conta['senha'])));

	return $conferencia['ok'] ? 'OK' : ($conferencia['bloqueado'] ? 'LIMITE' : 'REAUTH_INVALID');
}

/**
 * Entrada e matrícula de administrador alcançado pela política, uma etapa por tela: senha (se não abriu a entrada), código do
 * e-mail quando ele é o fator atual, e o aplicativo.
 *
 * O desafio guarda o que já foi provado: `senha` prova a senha; `email_code+2fa` ou `fator`, o e-mail.
 * A etapa é recalculada a cada pedido, pelo fator que a conta tem agora. Só daqui sai `password+2fa`.
 */
function perfil_usuario_signin_2fa_admin($pendente, $exigencia){
	$id_usuarios = (int)$pendente['user'];
	$daSessao = $pendente['origin'] === 'session';
	$recomeco = $daSessao ? 'signin-2fa/' : 'signin/';

	if($daSessao && (perfil_usuario_sessao_desta_conta($id_usuarios) === '' || !$exigencia['admin'])){
		// A sessão que abriu o desafio acabou, ou a política deixou de alcançar a conta.
		perfil_usuario_2fa_limpar_sessao();
		if($exigencia['admin']) gestor_redirecionar('signin/');
		perfil_usuario_login_seguir($id_usuarios);
		return;
	}

	$porEmail = $exigencia['fator_atual'] === 'email';
	if(empty($pendente['senha'])) $etapa = 'senha';
	else if($exigencia['fator_atual'] === 'app') $etapa = 'aplicativo';
	else if($porEmail && $pendente['origin'] !== 'email_code+2fa' && empty($pendente['fator'])) $etapa = 'email';
	else $etapa = 'matricula';

	$enviarEmail = function() use ($id_usuarios){
		$conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('email'), 'extra' => "WHERE id_usuarios='".$id_usuarios."'"));

		return $conta && !empty($conta['email']) && two_factor_email_send_code($id_usuarios, $conta['email']);
	};

	if(isset($_REQUEST['_gestor-2fa'])){
		$codigo = isset($_POST['codigo']) && is_string($_POST['codigo']) ? $_POST['codigo'] : '';
		$bloqueado = false;
		$msg = '';

		if($etapa === 'senha'){
			// Lida antes da conferência: se a senha mudar no meio, a marca já nasce vencida.
			$marca = perfil_usuario_2fa_senha_marca($id_usuarios);
			$resultado = perfil_usuario_2fa_senha_conferir($id_usuarios, $_POST['senha'] ?? null);
			if($resultado === 'REAUTH_BLOCKED'){
				// A sessão acabou de ser encerrada no servidor: o motivo só pode aparecer nesta resposta.
				http_response_code(403);
				$aviso = modelo_var_troca(perfil_usuario_2fa_bloco('encerrado'),'#texto#',perfil_usuario_reautenticacao_mensagem($resultado));
				perfil_usuario_2fa_tela($aviso, false, false);
				return;
			}
			if($resultado === 'OK'){
				$pendente['senha'] = $marca;
				$pendente['em'] = time();
				gestor_sessao_variavel('pending_2fa', $pendente);
				if($porEmail && $pendente['origin'] !== 'email_code+2fa') $enviarEmail();
				gestor_redirecionar('signin-2fa/');
				return;
			}
			$bloqueado = $resultado === 'LIMITE';
			$msg = $bloqueado ? perfil_usuario_seguranca_var('login-2fa-blocked') : perfil_usuario_reautenticacao_mensagem($resultado);
			// Faltou digitar, ou a conta não tem senha: não é tentativa.
			if($resultado === 'REAUTH_REQUIRED' || $resultado === 'REAUTH_UNAVAILABLE'){
				interface_alerta(Array('redirect' => true, 'msg' => $msg));
				gestor_redirecionar('signin-2fa/');
				return;
			}
		} else if($etapa === 'matricula'){
			$segredo = perfil_usuario_2fa_segredo_abrir($pendente['segredo'] ?? '', $id_usuarios);
			if(two_factor_validate_code($segredo, $codigo)){
				perfil_usuario_2fa_admin_matricular($pendente, $exigencia, $segredo, $codigo);
				return;
			}
			$msg = perfil_usuario_seguranca_var('login-2fa-setup-invalid');
		} else {
			$conferencia = perfil_usuario_2fa_conferir($id_usuarios, $codigo);
			if($conferencia['ok']){
				if($etapa === 'email'){
					if($conferencia['recuperacao']) perfil_usuario_2fa_recuperacao_usada($id_usuarios);
					$pendente['fator'] = 1;
					gestor_sessao_variavel('pending_2fa', $pendente);
					gestor_redirecionar('signin-2fa/');
					return;
				}
				if(!perfil_usuario_2fa_entrar($pendente, 'password+2fa')) return;
				if($conferencia['recuperacao']){
					perfil_usuario_2fa_recuperacao_usada($id_usuarios);
					// Sem o aparelho, o próximo passo é trocar o aplicativo.
					hook_do_action('perfil-usuario', 'login.distribuido', $id_usuarios);
					gestor_sessao_variavel_del('redirecionar-local');
					gestor_redirecionar('perfil-usuario/', 'aba=seguranca');
				}
				perfil_usuario_login_seguir($id_usuarios);
				return;
			}
			$bloqueado = $conferencia['bloqueado'];
			$msg = perfil_usuario_seguranca_var($conferencia['msg']);
		}

		interface_alerta(Array('redirect' => true, 'msg' => $msg));
		if($bloqueado || perfil_usuario_2fa_falha_registrar('pending_2fa_tentativas', $id_usuarios, two_factor_desafio_tentativas())){
			perfil_usuario_2fa_limpar_sessao();
			gestor_redirecionar($recomeco);
			return;
		}
		gestor_redirecionar('signin-2fa/');
		return;
	}

	// ===== Tela da etapa
	$ajuda = Array('senha' => 'login-2fa-password-help', 'aplicativo' => 'login-2fa-verify-app-help', 'email' => 'login-2fa-current-email-help', 'matricula' => 'login-2fa-admin-setup-help');
	$html = '';

	if($etapa === 'email' && isset($_REQUEST['enviar-email'])){
		$html .= $enviarEmail() ? perfil_usuario_2fa_bloco('email-enviado') : perfil_usuario_2fa_ajuda(perfil_usuario_seguranca_var('security-2fa-email-error'));
	}
	$html .= perfil_usuario_2fa_ajuda(perfil_usuario_seguranca_var($ajuda[$etapa]));
	if($etapa === 'matricula') $html .= perfil_usuario_2fa_qr($pendente);
	if($etapa === 'email') $html .= perfil_usuario_2fa_reenviar_email('signin-2fa/');

	if($etapa === 'senha'){
		$html .= perfil_usuario_2fa_bloco('campo-senha');
	} else {
		$recuperacao = $etapa !== 'matricula' && usuario_recovery_codes_disponivel();
		$html .= perfil_usuario_2fa_campo_codigo($recuperacao);
		if($recuperacao) $html .= perfil_usuario_2fa_bloco('recovery-aviso');
	}

	perfil_usuario_2fa_tela($html, $etapa === 'matricula');
}

/** Código do erro da última instrução no MariaDB/MySQL; 0 sem erro. `banco_query()` devolve só `false`. */
function perfil_usuario_banco_erro(): int {
	global $_BANCO;

	return ($_BANCO['tipo'] ?? '') === 'mysqli' && isset($_BANCO['conexao']) ? mysqli_errno($_BANCO['conexao']) : 0;
}

/**
 * REQ-377: transação curta. Quem serializa é a linha da conta, travada pela leitura da senha: entradas de
 * contas diferentes não se esperam, nem esperam mudanças administrativas. No SQLite a trava é a do próprio banco.
 */
function perfil_usuario_2fa_conta_transacao(callable $corpo): array {
	global $_BANCO;

	$retorno = Array('ok' => false, 'code' => 'INDISPONIVEL');
	if(banco_query(($_BANCO['tipo'] ?? '') === 'sqlite' ? 'BEGIN IMMEDIATE' : 'START TRANSACTION') === false) return $retorno;
	try {
		$resultado = $corpo();
		if(!$resultado['ok']) $retorno = $resultado;
		else if(banco_query('COMMIT') !== false) return $resultado;
		else $retorno['erro'] = perfil_usuario_banco_erro();
	} catch(Throwable $e){
		error_log('2FA: a transação falhou ('.get_class($e).')');
	}
	banco_query('ROLLBACK');

	return $retorno;
}

/**
 * REQ-377: última parte da entrada, numa transação só: a senha provada ainda vale, o fator novo é gravado (na matrícula) e a sessão
 * nasce. Assim uma redefinição de senha simultânea ou impede a entrada, ou encerra a sessão que ela criou.
 *
 * `usuarios_tokens` não tem índice em `pubID` nem em `id_usuarios`: um DELETE ali percorre a tabela e espera as sessões que outras
 * entradas acabaram de gravar. Por isso nenhum vem depois do INSERT: a sessão anterior deste navegador sai após o COMMIT.
 *
 * @param callable|null $mudar Ver `perfil_usuario_2fa_mudar()`. Com ele, os outros acessos da conta são encerrados. Só a mudança de
 *                             fator usa a trava da instalação.
 * @return bool `false` quando recusou, já com o redirecionamento. Falha ao gravar não conta como tentativa.
 */
function perfil_usuario_2fa_entrar($pendente, $metodo, ?callable $mudar = null): bool {
	global $_GESTOR;

	$id_usuarios = (int)$pendente['user'];
	$anterior = perfil_usuario_sessao_desta_conta($id_usuarios);
	gestor_incluir_biblioteca(Array('usuario', 'seguranca'));
	require_once $_GESTOR['bibliotecas-path'].'autoridade-administrativa.php';

	$gravar = function() use ($pendente, $metodo, $mudar, $id_usuarios){
		if(!perfil_usuario_2fa_senha_vale($pendente, true)) return Array('ok' => false, 'code' => 'SENHA_MUDOU');
		if($mudar){
			$retorno = $mudar();
			if(!$retorno['ok']) return $retorno;
			if(!two_factor_encerrar_acessos($id_usuarios)) return Array('ok' => false, 'code' => 'ACESSOS_INDISPONIVEIS');
		}
		$dados = Array('id_usuarios' => $id_usuarios, 'metodo_login' => $metodo, 'adiar' => true);
		if(empty($pendente['keep'])) $dados['sessao'] = true;

		return usuario_gerar_token_autorizacao($dados) ? Array('ok' => true) : Array('ok' => false, 'code' => 'SESSAO_RECUSADA');
	};
	$corpo = function() use ($gravar){
		$retorno = $gravar();
		// Antes do ROLLBACK, que limpa o erro. Leitura recusada pelo banco não é senha trocada.
		if(!$retorno['ok'] && ($erro = perfil_usuario_banco_erro())) return Array('ok' => false, 'code' => 'INDISPONIVEL', 'erro' => $erro);

		return $retorno;
	};
	$executar = fn() => $mudar ? autoridade_executar($corpo, Array()) : perfil_usuario_2fa_conta_transacao($corpo);
	$resultado = $executar();
	// Deadlock: o banco desfez tudo. Uma segunda vez basta, e o código já conferido fora daqui não é gasto de novo.
	if(!$resultado['ok'] && ($resultado['erro'] ?? 0) === 1213) $resultado = $executar();

	if(!$resultado['ok']){
		if($resultado['code'] === 'SENHA_MUDOU'){
			perfil_usuario_2fa_senha_mudou($pendente);
			return false;
		}
		interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var('security-2fa-change-error')));
		gestor_redirecionar('signin-2fa/');
		return false;
	}

	// Na mudança de fator, os acessos anteriores já saíram.
	if($anterior !== '' && !$mudar) banco_delete('usuarios_tokens', "WHERE pubID='".banco_escape_field($anterior)."' AND id_usuarios='".$id_usuarios."'");
	perfil_usuario_2fa_limpar_sessao();
	perfil_usuario_sessao_entregar($id_usuarios);
	seguranca_sessao_registrar();
	hook_do_action('perfil-usuario', 'login.sucesso', $id_usuarios);

	return true;
}

/** Última etapa da matrícula: liga o aplicativo, encerra os outros acessos, entra e mostra os códigos de recuperação. */
function perfil_usuario_2fa_admin_matricular($pendente, $exigencia, $segredo, $codigo){
	$id_usuarios = (int)$pendente['user'];
	$codigos = perfil_usuario_2fa_codigos_novos();

	$entrou = perfil_usuario_2fa_entrar($pendente, 'password+2fa', function() use ($id_usuarios, $exigencia, $segredo, $codigo, $codigos){
		$anterior = null;
		if($exigencia['fator_atual'] !== ''){
			$conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('two_factor_type', 'two_factor_secret'), 'extra' => "WHERE id_usuarios='".$id_usuarios."'"));
			// Outra janela já ligou um aplicativo: o que foi provado aqui não autoriza trocá-lo.
			if(($conta['two_factor_type'] ?? '') !== 'email') return Array('ok' => false, 'code' => 'FATOR_MUDOU');
			$anterior = Array('tipo' => $conta['two_factor_type'], 'segredo' => $conta['two_factor_secret']);
		}

		return two_factor_app_ligar($id_usuarios, $segredo, $codigo, array_map('usuario_recovery_code_hash', $codigos), $anterior)
			? Array('ok' => true) : Array('ok' => false, 'code' => 'FATOR_MUDOU');
	});
	if($entrou) perfil_usuario_2fa_matriculado($id_usuarios, $exigencia['fator_atual'] === '' ? 'ativado' : 'trocado', $codigos);
}

/** Matrícula concluída e sessão aberta: avisa o titular e mostra os códigos de recuperação, ou segue para o destino se não há códigos. */
function perfil_usuario_2fa_matriculado($id_usuarios, $evento, array $codigos){
	$aviso = perfil_usuario_2fa_avisar($id_usuarios, $evento);
	$html = perfil_usuario_2fa_bloco('codigos');
	// Sem a tela dos códigos (recursos ainda não sincronizados), a pessoa entra e gera outros em Segurança.
	if(!$codigos || $html === ''){
		if($aviso !== '') interface_alerta(Array('redirect' => true, 'msg' => perfil_usuario_seguranca_var('security-2fa-enabled-ok').$aviso));
		perfil_usuario_login_seguir($id_usuarios);
		return;
	}

	// Os códigos existem em claro só nesta resposta. Recarregar ou continuar segue para o destino.
	gestor_sessao_variavel('login_2fa_continuar', $id_usuarios);
	$modelo = perfil_usuario_bloco($html,'codigo-item');
	$itens = '';
	foreach($codigos as $item) $itens .= modelo_var_troca($modelo,'#codigo#',htmlspecialchars($item));
	$html = modelo_tag_in($html,'<!-- codigo-item < -->','<!-- codigo-item > -->',$itens);
	$html = modelo_var_troca($html,'#resultado#',perfil_usuario_seguranca_var('security-2fa-enabled-ok').$aviso);

	perfil_usuario_2fa_tela($html, false, false);
}

// ==== REQ-385: cadastro por convite de grupo

/** Proteções da rota do convite: segredo fora da URL já no início do `<head>`, sem cache, sem referer e fora de buscadores. */
function perfil_usuario_convite_cabecalhos(){
	global $_GESTOR;

	$_GESTOR['pagina-head-inicio'] = cadastro_convite_script_fragmento();

	if(headers_sent()) return;

	header('Cache-Control: no-store');
	header('Referrer-Policy: no-referrer');
	header('X-Robots-Tag: noindex, nofollow');
}

/**
 * Página do convite sem autorização vigente: a mesma orientação para link inválido, revogado, trocado ou
 * vencido. É também a tela que troca o segredo do fragmento, então nada de terceiros roda nela.
 *
 * @param string $motivo Motivo para a auditoria do envio recusado (slug). '' na visita comum.
 * @param bool $conectado Já há uma conta conectada: mostra o aviso dela no lugar da orientação.
 */
function perfil_usuario_convite_recusar($motivo = '', $conectado = false){
	global $_GESTOR;

	if($motivo !== ''){
		http_response_code(403);
		cadastro_convite_auditar('recusado', Array('motivo' => $motivo));
	}

	// Analytics do projeto e recursos externos ficam bloqueados enquanto o segredo pode estar na página.
	if(!headers_sent()) header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; object-src 'none'; base-uri 'self'", false);

	gestor_incluir_biblioteca(Array('pagina', 'seguranca'));

	// Página sem a célula do aviso (recursos ainda não sincronizados): fica a orientação comum, também sem formulário.
	$conectado = $conectado && strpos($_GESTOR['pagina'], '<!-- convite-conectado < -->') !== false;
	foreach(Array('formulario-container', 'bloqueado-mensagem', 'formulario', $conectado ? 'convite-orientacao' : 'convite-conectado') as $cel_nome) pagina_celula($cel_nome,false,true);

	// O `global.js` envia este token no cabeçalho do POST de troca e o renova se vencer.
	$_GESTOR['javascript-vars']['csrfToken'] = gestor_csrf_token();

	interface_assets_incluir();
	gestor_pagina_javascript_incluir();

	interface_componentes_incluir(Array(
		'componente' => Array(
			'modal-carregamento',
			'modal-alerta',
		)
	));
}

/**
 * Grava a conta sob a trava do convite. As conferências refeitas aqui valem também para o clique duplo e
 * para duas pessoas com o mesmo nome: os cadastros pelo mesmo convite entram um de cada vez.
 *
 * @param array $convite Contexto do convite.
 * @param array $campos Campos de `banco_insert_name()`.
 * @param int $id_usuarios_perfis Perfil já resolvido, reconferido antes da escrita.
 * @return array Resultado de `cadastro_convite_concluir()`.
 */
function perfil_usuario_convite_inserir($convite, $campos, $id_usuarios_perfis){
	global $_GESTOR;

	$tabela = $_GESTOR['modulo#'.$_GESTOR['modulo-id']]['tabela'];

	return cadastro_convite_concluir($convite, function() use ($campos, $id_usuarios_perfis, $tabela){
		if(interface_verificar_campos(Array('campo' => 'email', 'valor' => banco_escape_field($_REQUEST['email'])))) return 'email-repetido';
		if(perfil_usuario_signup_perfil_padrao() !== $id_usuarios_perfis) return 'perfil-invalido';

		foreach($campos as $indice => $campo){
			if($campo[0] !== $tabela['id']) continue;
			$campos[$indice][1] = banco_identificador(Array(
				'id' => banco_escape_field($_REQUEST['nome']),
				'tabela' => Array('nome' => $tabela['nome'], 'campo' => $tabela['id'], 'id_nome' => $tabela['id_numerico']),
			));
		}

		return banco_insert_name($campos, $tabela['nome']) === false ? 0 : (int)banco_last_id();
	});
}

/**
 * Rota `signup-invite/`. Só o contexto de sessão criado pela troca do link autoriza, com o cadastro público
 * aberto ou fechado. Perfil, plano, canal e finalidade vindos do navegador são ignorados.
 */
function perfil_usuario_cadastro_convite(){
	perfil_usuario_convite_cabecalhos();

	$envio = !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', Array('GET', 'HEAD'), true);
	if(!$envio) gestor_cookie_verificacao(true);

	// Quem já está logado não troca de conta sem perceber: precisa sair antes.
	if(gestor_permissao_token()){
		perfil_usuario_convite_recusar($envio ? 'ja-conectado' : '', true);
		return;
	}

	$contexto = gestor_sessao_variavel(CADASTRO_CONVITE_SESSAO);

	if(!cadastro_convite_contexto_valido($contexto)){
		perfil_usuario_convite_recusar($envio ? 'sem-convite-em-vigor' : '');
		return;
	}

	// Formulário aberto antes de uma troca de link nesta mesma sessão.
	if($envio && ($_POST['convite_geracao'] ?? null) !== (string)$contexto['geracao']){
		perfil_usuario_convite_recusar('geracao-divergente');
		return;
	}

	perfil_usuario_signup_executar($contexto);
}

/** Aviso de cadastro fechado para a página sem a célula própria, com os mesmos textos dela e sem classe (nenhum CSS garantido ali). */
function perfil_usuario_signup_fechado_aviso($marca){
	global $_GESTOR;

	$texto = static fn($id) => htmlspecialchars((string)gestor_variaveis(Array('modulo' => 'perfil-usuario', 'id' => $id)), ENT_QUOTES, 'UTF-8');

	return '<div '.$marca.'><p><strong>'.$texto('signup-closed-title').'</strong></p><p>'.$texto('signup-closed-message').'</p>'
		.'<p>'.$texto('signup-login-label').' <a href="'.htmlspecialchars((string)$_GESTOR['url-raiz'], ENT_QUOTES, 'UTF-8').'signin/">'.$texto('signup-login-button').'</a></p></div>';
}

/**
 * REQ-374: página do cadastro público fechado. Sem formulário, sem hooks de cadastro, sem escrita.
 * Envio direto (POST) responde 403; a visita comum mostra a mensagem informativa.
 *
 * @param array $decisao Resultado de `cadastro_publico_decidir()` (finalidade e motivo, sem dados pessoais).
 */
function perfil_usuario_signup_fechado($decisao){
	global $_GESTOR;

	$ehEnvio = (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || isset($_REQUEST['_gestor-signup']));
	if($ehEnvio){
		http_response_code(403);
	}

	if(empty($_GESTOR['signup-fechado-auditado'])){
		cadastro_publico_auditar($decisao, 'signup');
		$_GESTOR['signup-fechado-auditado'] = true;
	}

	// REQ-374: redirecionamento informativo opcional do projeto somente em visita GET (nunca em envio, sem criar conta).
	if(!$ehEnvio){
		gestor_incluir_biblioteca('hooks');
		$redirectInfo = hook_apply_filters('cadastro-publico', 'fechado.redirecionar', '', $decisao);
		if(is_string($redirectInfo)){
			$redirectInfo = trim($redirectInfo);
			if($redirectInfo !== '' && strpos($redirectInfo, '://') === false && strpos($redirectInfo, '//') !== 0 && !preg_match('/[\r\n]/', $redirectInfo)){
				gestor_redirecionar(ltrim($redirectInfo, '/'));
				return;
			}
		}
	}

	gestor_incluir_biblioteca('pagina');

	// Página personalizada ou anterior a este recurso não tem a célula do aviso: ele entra no lugar do formulário.
	$celulas = Array('formulario-container', 'bloqueado-mensagem', 'formulario');
	$celula = modelo_tag_val($_GESTOR['pagina'],'<!-- cadastro-fechado < -->','<!-- cadastro-fechado > -->');
	$marca = '';
	if($celula === ''){
		$marca = 'data-cadastro-fechado';
		$_GESTOR['pagina'] = perfil_usuario_signup_formulario_trocar($_GESTOR['pagina'], perfil_usuario_signup_fechado_aviso($marca));
	}
	foreach($celulas as $cel_nome){
		// Uma célula que envolve o formulário agora contém o aviso.
		if($marca !== '' && strpos(modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'), $marca) !== false) continue;
		pagina_celula($cel_nome,false,true);
	}
	if($marca === ''){
		// Com a célula do aviso mas sem `formulario-container`, sobraria a tag `<form>`.
		$_GESTOR['pagina'] = perfil_usuario_signup_formulario_trocar($_GESTOR['pagina'], '');
		if(strpos($_GESTOR['pagina'], '<!-- cadastro-fechado < -->') === false) $_GESTOR['pagina'] = $celula.$_GESTOR['pagina'];
	}
	$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- plano-cont < -->','<!-- plano-cont > -->','');

	interface_assets_incluir();
	gestor_pagina_javascript_incluir();

	interface_componentes_incluir(Array(
		'componente' => Array(
			'modal-carregamento',
			'modal-alerta',
		)
	));
}

function perfil_usuario_signup(){
	global $_GESTOR;

	// ===== REQ-374: cadastro público fechado por padrão. A decisão vem ANTES de hooks, banco, sessão,
	// e-mail ou provisionamento; fechado, nenhum efeito colateral do cadastro é executado.

	$cadastroDecisao = cadastro_publico_decidir('nativo', Array('canal' => 'signup'));

	if(!$cadastroDecisao['permitido']){
		perfil_usuario_signup_fechado($cadastroDecisao);
		return;
	}

	// ===== Hook start

	hook_do_action($_GESTOR['modulo-id'], 'signup.start');

	perfil_usuario_signup_executar();
}

/**
 * Escritor único do cadastro: o nativo (`signup/`) e o convite de grupo (`signup-invite/`, REQ-385).
 *
 * Quem chama já autorizou o canal. No convite ficam de fora o `plano` e todos os hooks `signup.*`, porque os
 * projetos vendem planos e provisionam hospedagem neles.
 *
 * @param array|null $convite Contexto validado por `cadastro-convite.php`; `null` no cadastro nativo.
 */
function perfil_usuario_signup_executar($convite = null){
	global $_GESTOR;
	global $_CONFIG;

	$rota = $convite ? CADASTRO_CONVITE_ROTA : 'signup/';
	$tipoAcesso = $convite ? 'signup-convite' : 'signup';

	// ===== Verificar a permissão do acesso.

	gestor_incluir_biblioteca('autenticacao');

	$acesso = autenticacao_acesso_verificar(['tipo' => $tipoAcesso]);
	
	if(isset($_REQUEST['_gestor-signup']) && $acesso['permitido'] && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){
		// REQ-374: o cadastro nativo aceita somente POST; GET com o marcador nunca cria conta.
		http_response_code(405);
		header('Allow: POST');
		$acesso['permitido'] = false;
	}

	if(isset($_REQUEST['_gestor-signup']) && $acesso['permitido']){
		// REQ-374: proteção CSRF obrigatória no envio do cadastro público aberto.
		gestor_incluir_biblioteca('seguranca');
		if(!gestor_csrf_validar(seguranca_csrf_token_requisicao())){
			cadastro_publico_auditar(Array('finalidade' => $convite ? 'convite' : 'nativo', 'motivo' => 'csrf-invalido'), 'signup');
			http_response_code(403);
			// No convite o formulário volta com um token novo, em vez do aviso de limite de cadastros.
			if($convite) unset($_REQUEST['_gestor-signup']);
			else $acesso['permitido'] = false;
		}
	}

	if(isset($_REQUEST['_gestor-signup']) && $acesso['permitido']){
		$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
		
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				),
				Array(
					'regra' => 'email-obrigatorio',
					'campo' => 'email',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'senha',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
					'min' => 12,
				),
			)
		));
		
		// ===== Google reCAPTCHA v3
		
		$captchaResultado = perfil_usuario_captcha_avaliar($acesso, 'signup');
		$recaptchaValido = $captchaResultado['status'] === 'valid';
		$captchaV2Exigido = $captchaResultado['status'] === 'require_v2';
		
		if($recaptchaValido){
			// ===== Definição do identificador
		
			$campos = null;
			$campo_sem_aspas_simples = false;
			
			$id = banco_identificador(Array(
				'id' => banco_escape_field($_REQUEST["nome"]),
				'tabela' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campo' => $modulo['tabela']['id'],
					'id_nome' => $modulo['tabela']['id_numerico'],
				),
			));
			
			// ===== Verificar se os campos enviados não existem no banco de dados
			
			$exiteEmail = interface_verificar_campos(Array(
				'campo' => 'email',
				'valor' => banco_escape_field($_REQUEST['email']),
			));
			
			$emailRepetido = function() use ($rota){
				global $_GESTOR;

				$alerta = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-there-is-a-field'));
				$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')));
				$alerta = modelo_var_troca($alerta,"#value#",perfil_usuario_html($_REQUEST['email'] ?? ''));
				
				interface_alerta(Array(
					'redirect' => true,
					'msg' => $alerta
				));
				
				gestor_redirecionar($rota,gestor_querystring_before_submit());
			};
			
			if($exiteEmail) $emailRepetido();
			
			// ===== Iniciar o usuário com o perfil de usuário padrão (validado: ativo, único, não privilegiado).
			
			$id_usuarios_perfis = perfil_usuario_signup_perfil_padrao();
			
			if(!$id_usuarios_perfis && $convite){
				perfil_usuario_convite_recusar('perfil-invalido');
				return;
			}

			if(!$id_usuarios_perfis){
				cadastro_publico_auditar(Array('finalidade' => 'nativo', 'motivo' => 'perfil-invalido'), 'signup');
				http_response_code(403);
				perfil_usuario_signup_fechado(Array('finalidade' => 'nativo', 'motivo' => 'perfil-invalido'));
				return;
			}
			
			// ===== Se o plano foi informado, buscar o perfil de usuário correspondente ao plano.
			
			// REQ-353 C-AUTH-001: o `plano` só escolhe perfil que o operador declarou na lista permitida
			// (`SIGNUP_PLANOS_PERMITIDOS` ou filtro `signup.planos-permitidos`). Sem lista, vale só o padrão.

			$planoValidado = null;
			if(!$convite && !empty($_REQUEST['plano']) && perfil_usuario_signup_plano_aceito($_REQUEST['plano'], perfil_usuario_signup_planos_permitidos())){
				$perfis_plano = banco_select_name(
					banco_campos_virgulas(Array('id_usuarios_perfis', 'id', 'status', 'language')),
					'usuarios_perfis',
					"WHERE id='".banco_escape_field($_REQUEST['plano'])."' AND status='A' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."'"
				);

				if(is_array($perfis_plano) && count($perfis_plano) > 1){
					cadastro_publico_auditar(Array('finalidade' => 'nativo', 'motivo' => 'plano-ambiguo'), 'signup');
					http_response_code(403);
					perfil_usuario_signup_fechado(Array('finalidade' => 'nativo', 'motivo' => 'plano-ambiguo'));
					return;
				}

				if(is_array($perfis_plano) && count($perfis_plano) === 1){
					$perfil_plano = $perfis_plano[0];
					$resolvidoPlano = cadastro_publico_perfil_resolver(
						(string)$_GESTOR['linguagem-codigo'],
						0,
						(string)$_REQUEST['plano'],
						perfil_usuario_api_perfis_permitidos()
					);
					$naoPrivilegiado = !empty($perfil_plano['id_usuarios_perfis']) && !perfil_usuario_api_perfil_permitido($perfil_plano['id_usuarios_perfis']);
					if(!$naoPrivilegiado || !$resolvidoPlano['valido']){
						cadastro_publico_auditar(Array('finalidade' => 'nativo', 'motivo' => $resolvidoPlano['motivo'] ?: 'plano-invalido'), 'signup');
						http_response_code(403);
						perfil_usuario_signup_fechado(Array('finalidade' => 'nativo', 'motivo' => $resolvidoPlano['motivo'] ?: 'plano-invalido'));
						return;
					}
					$id_usuarios_perfis = (int)$resolvidoPlano['perfil']['id_usuarios_perfis'];
					$planoValidado = (string)$resolvidoPlano['perfil']['id'];
				}
			}
			
			// ===== Gerar hash da senha
			
			$senha = banco_escape_field($_REQUEST['senha']);
			
			$senhaHash = password_hash($senha, PASSWORD_ARGON2ID, [
				'memory_cost' => 65536,
				'time_cost' => 4,
				'threads' => 2,
			]);
			
			// ===== Separar os nomes (primeiro, do meio e último)
			
			$nome = banco_escape_field($_REQUEST['nome']);
			
			$nomes = explode(' ',$nome);
			
			if(count($nomes) > 2){
				for($i=0;$i<count($nomes);$i++){
					if($i==0){
						$primeiro_nome = $nomes[$i];
					} else if($i==count($nomes) - 1){
						$ultimo_nome = $nomes[$i];
					} else {
						$nome_do_meio = (isset($nome_do_meio) ? $nome_do_meio.' ' : '') . $nomes[$i];
					}
				}
			} else if(count($nomes) > 1){
				$primeiro_nome = $nomes[0];
				$ultimo_nome = $nomes[1];
			} else {
				$primeiro_nome = $nomes[0];
			}
			
			// ===== Campos gerais
			
			$campo_nome = "id_usuarios_perfis"; $campo_valor = $id_usuarios_perfis;			$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "nome"; $post_nome = "nome"; 										if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
			$campo_nome = "nome_conta"; $post_nome = "nome"; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
			$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			
			$campo_nome = "usuario"; $post_nome = "email"; 									if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
			$campo_nome = "senha"; $campo_valor = $senhaHash; 								$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "email"; $post_nome = "email"; 									if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
			
			$campo_nome = "primeiro_nome"; 					 								if(isset($primeiro_nome))		$campos[] = Array($campo_nome,$primeiro_nome);
			$campo_nome = "nome_do_meio"; 					 								if(isset($nome_do_meio))		$campos[] = Array($campo_nome,$nome_do_meio);
			$campo_nome = "ultimo_nome"; 					 								if(isset($ultimo_nome))		$campos[] = Array($campo_nome,$ultimo_nome);
			
			// ===== Campos comuns
			
			$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
			$campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = 'NOW()'; 	$campos[] = Array($campo_nome,$campo_valor,true);
		
			// REQ-374: política verificada de novo imediatamente antes da escrita.
			if(!$convite && !cadastro_publico_permitido('nativo', Array('canal' => 'signup'))){
				cadastro_publico_auditar(Array('finalidade' => 'nativo', 'motivo' => 'cadastro-fechado-escrita'), 'signup');
				http_response_code(403);
				perfil_usuario_signup_fechado(Array('finalidade' => 'nativo', 'motivo' => 'cadastro-fechado'));
				return;
			}

			// REQ-385: no convite, a conta e a contagem são gravadas sob a trava do convite em vigor.
			if($convite){
				$conclusao = perfil_usuario_convite_inserir($convite, $campos, (int)$id_usuarios_perfis);

				if(!$conclusao['ok']){
					if(($conclusao['motivo'] ?? '') === 'email-repetido') $emailRepetido();
					perfil_usuario_convite_recusar(($conclusao['motivo'] ?? '') === 'perfil-invalido' ? 'perfil-invalido' : strtolower(str_replace('_', '-', $conclusao['code'])));
					return;
				}

				gestor_sessao_variavel_del(CADASTRO_CONVITE_SESSAO);
				cadastro_convite_auditar('concluido', Array('geracao' => $convite['geracao']));
			}

			if(!$convite) banco_insert_name
			(
				$campos,
				$modulo['tabela']['nome']
			);
			
			$id_usuarios = $convite ? $conclusao['id_usuarios'] : banco_last_id();
			
			// ===== Hook: signup.banco — permite integração de módulos externos no cadastro de novos usuários.
			
			gestor_incluir_biblioteca('hooks');
			
			if(!$convite) hook_do_action('perfil-usuario', 'signup.banco', $id_usuarios, [
				'nome'   => $nome,
				'email'  => banco_escape_field($_REQUEST['email']),
				'id'     => $id,
				'plano'  => $planoValidado,
				'domain' => $_REQUEST['domain'] ?? null,
			]);
			
			// ===== Logar o usuário 
			
			usuario_gerar_token_autorizacao(Array(
				'id_usuarios' => $id_usuarios,
				'metodo_login' => 'signup',
			));
			
			// ===== Criar o token e guardar o mesmo no banco
			
			gestor_incluir_biblioteca('seguranca');
			$tokenPubId = seguranca_token_aleatorio(32);
			$expiration = time() + $_CONFIG['token-lifetime'];

			$pubID = hash_hmac($_CONFIG['usuario-hash-algo'], $tokenPubId, $_CONFIG['usuario-hash-password']);
			
			$campos = null; $campo_sem_aspas_simples = null;
			
			$campo_nome = "id_usuarios"; $campo_valor = $id_usuarios; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "id"; $campo_valor = 'new-register'; 				$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "pubID"; $campo_valor = $pubID; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "expiration"; $campo_valor = $expiration; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "data_criacao"; $campo_valor = 'NOW()'; 			$campos[] = Array($campo_nome,$campo_valor,true);
			
			banco_insert_name
			(
				$campos,
				"tokens"
			);
			
			$tokens_id = banco_last_id();
			
			// ===== Incluir acesso do tipo signup para evitar SPAM de cadastros.
			
			// REQ-385: no convite, `antispam` faz o CAPTCHA configurado ser exigido após os primeiros cadastros do IP.
			
			autenticacao_acesso_cadastrar($convite ? ['tipo' => $tipoAcesso, 'antispam' => true] : ['tipo' => $tipoAcesso]);
			
			// ===== Enviar o email confirmando o cadastro junto com a URL de confirmação do email.
			
			// ===== Hook: signup.email — permite módulos filtrarem o envio do email automático de cadastro.
			
			$enviar_email_signup = $convite ? true : hook_apply_filters('perfil-usuario', 'signup.email', true, $id_usuarios, [
				'nome'   => $_REQUEST['nome'],
				'email'  => $_REQUEST['email'],
				'plano'  => $planoValidado,
				'domain' => $_REQUEST['domain'] ?? null,
				'tokenPubId' => $tokenPubId,
			]);
			
			if($enviar_email_signup){
			
				$nome = $_REQUEST['nome'];
				$email = $_REQUEST['email'];
				$numero = date('Ymd') . $tokens_id;
				
				$assunto = modelo_var_troca(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'signup-mail-subject')),"#numero#",$numero);
				
				gestor_incluir_biblioteca('comunicacao');
				
				if(comunicacao_email(Array(
					'destinatarios' => Array(
						Array(
							'email' => $email,
							'nome' => $nome,
						),
					),
					'mensagem' => Array(
						'assunto' => $assunto,
						'htmlLayoutID' => 'layout-email-novo-cadastro',
						'htmlVariaveis' => Array(
							Array(
								'variavel' => '#nome#',
								'valor' => perfil_usuario_html($nome),
							),
							Array(
								'variavel' => '#url-signin#',
								'valor' => '<a href="https://'.$_SERVER['SERVER_NAME'].$_GESTOR['url-raiz'].'signin/">https://'.$_SERVER['SERVER_NAME'].$_GESTOR['url-raiz'].'signin/</a>',
							),
							Array(
								'variavel' => '#url-confirmacao#',
								'valor' => '<a href="https://'.$_SERVER['SERVER_NAME'].$_GESTOR['url-raiz'].'email-confirmation/?id='.$tokenPubId.'">https://'.$_SERVER['SERVER_NAME'].$_GESTOR['url-raiz'].'email-confirmation/?id='.$tokenPubId.'</a>',
							),
							Array(
								'variavel' => '#assinatura#',
								'valor' => gestor_componente(Array(
									'id' => 'layout-emails-assinatura',
								)),
							),
						),
					),
				))){
					// Email de confirmação enviado com sucesso!
				}
			
			} // fim do if($enviar_email_signup)
			
		} elseif(!$captchaV2Exigido) {
			// ===== Se o recaptcha for inválido, alertar o usuário.
			// REQ-385: `autenticacao_acesso_falha()` bloqueia com 10 no contador, que no convite também soma cadastros
			// concluídos da mesma rede; ali a falha entra no teto do próprio convite.
			if($convite) autenticacao_acesso_cadastrar(['tipo' => $tipoAcesso, 'antispam' => true]);
			else autenticacao_acesso_falha(['tipo' => $tipoAcesso]);
			
			sleep(3);
			
			$botaoTxt = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-recaptcha-invalid-btn'));
			
			$alerta = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-recaptcha-invalid'));
			
			$alerta = modelo_var_troca_tudo($alerta,"#url#",'<a href="'.$_GESTOR['url-raiz'] . $_GESTOR['pagina#contato-url'].'">'.$botaoTxt.'</a>');
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar($rota,gestor_querystring_before_submit());
		}
		
		// REQ-385: destino do login comum, sem o funil do projeto (filtro e destino guardado na sessão).
		if($convite && !$captchaV2Exigido) gestor_redirecionar(perfil_usuario_destino_inicial($id_usuarios));

		if(!$captchaV2Exigido){
		// ===== Hook: signup.redirect — permite módulos redirecionarem o usuário após cadastro.
		
			$signup_redirect = 'dashboard/';
		
			if(existe(gestor_sessao_variavel("redirecionar-local"))){
				$signup_redirect = gestor_sessao_variavel("redirecionar-local");
				gestor_sessao_variavel_del("redirecionar-local");
			}
		
			$signup_redirect = hook_apply_filters('perfil-usuario', 'signup.redirect', $signup_redirect, $id_usuarios);
		
			gestor_redirecionar($signup_redirect);
		}
	}

	// ===== Hook pos_banco

	if(!$convite) hook_do_action($_GESTOR['modulo-id'], 'signup.pos_banco');
	
	// ===== Verifica se o cookie está ativo no navegador do usuário.
	// req-109: fluxo de autenticação exige sessão por cookie — mantém o round-trip de verificação.

	gestor_cookie_verificacao(true);
	
	// ===== Mostrar ou ocultar mensagem de bloqueio caso o IP esteja bloqueado.
	
	gestor_incluir_biblioteca('pagina');
	// req-169: o bloqueio passa a dizer ATE QUANDO. Sem isso, o cliente legitimo que errou a senha
	// fica sem saber se volta em minutos ou no dia seguinte, e abre chamado no suporte.
	// req-106 §9: registrado como marcador FINAL, e nao trocado aqui. A mensagem pode vir do
	// componente do nucleo ou da variavel `login-blocked-message` — e a variavel so entra na
	// pagina depois deste ponto, entao a troca imediata nao alcancava as telas de projeto.
	// Fica FORA do if: e o ramo `else` que mantem a mensagem de bloqueio na pagina (no ramo de cima,
	// `pagina_celula(...,true)` REMOVE a celula porque o acesso esta liberado).
	$_GESTOR['pagina-marcadores-finais']['#bloqueio_liberacao#'] =
		!empty($acesso['tempo_bloqueio']) ? date('d/m/Y H:i', (int)$acesso['tempo_bloqueio']) : '';

	if($acesso['permitido']){	
		$cel_nome = 'bloqueado-mensagem'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	} else {
		$cel_nome = 'formulario'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	}
	$cel_nome = 'cadastro-fechado'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	$cel_nome = 'convite-orientacao'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	$cel_nome = 'convite-conectado'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	gestor_incluir_biblioteca('seguranca');
	$signupCsrf = gestor_csrf_token();
	$_GESTOR['pagina'] = str_replace(
		'<input id="_gestor-signup" name="_gestor-signup" type="hidden" value="1">',
		'<input id="_gestor-signup" name="_gestor-signup" type="hidden" value="1"><input type="hidden" name="_csrf_token" value="'.htmlspecialchars($signupCsrf, ENT_QUOTES, 'UTF-8').'">'
			.($convite ? '<input type="hidden" name="convite_geracao" value="'.(int)$convite['geracao'].'">' : ''),
		$_GESTOR['pagina']
	);
	
	// ===== Incluir o provedor ativo nas telas de autenticação.
	perfil_usuario_captcha_assets($acesso, !empty($captchaV2Exigido));
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Planos: DESCONTINUADO! Será removido daqui.

	$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- plano-cont < -->','<!-- plano-cont > -->','');

	// ===== Interface finalizar opções
	
	interface_componentes_incluir(Array(
		'componente' => Array(
			'modal-carregamento',
			'modal-alerta',
		)
	));
	
	$formulario['validacao'] = Array(
		Array(
			'regra' => 'texto-obrigatorio',
			'campo' => 'nome',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
		),
		Array(
			'regra' => 'email-comparacao',
			'campo' => 'email',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
			'identificador' => 'email',
			'comparcao' => Array(
				'id' => 'email-2',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
			)
		),
		Array(
			'regra' => 'email-comparacao',
			'campo' => 'email-2',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
			'identificador' => 'email-2',
			'comparcao' => Array(
				'id' => 'email',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
			)
		),
		Array(
			'regra' => 'senha-comparacao',
			'campo' => 'senha',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
			'identificador' => 'senha',
			'comparcao' => Array(
				'id' => 'senha-2',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
			)
		),
		Array(
			'regra' => 'senha-comparacao',
			'campo' => 'senha-2',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
			'identificador' => 'senha-2',
			'comparcao' => Array(
				'id' => 'senha',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
			)
		),
	);
	
	interface_formulario_validacao($formulario);

	// ===== Hook end

	if(!$convite) hook_do_action($_GESTOR['modulo-id'], 'signup.end');
}

function perfil_usuario_forgot_password(){
	global $_GESTOR;
	global $_CONFIG;
	
	// ===== Verificar a permissão do acesso.
	
	gestor_incluir_biblioteca('autenticacao');
	
	$acesso = autenticacao_acesso_verificar(['tipo' => 'forgot-password']);
	
	if(isset($_REQUEST['_gestor-forgot-password']) && $acesso['permitido']){
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'campos' => Array(
				Array(
					'regra' => 'email-obrigatorio',
					'campo' => 'email',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-email-label')),
				),
			)
		));
		
		// ===== Google reCAPTCHA v3
		
		$captchaResultado = perfil_usuario_captcha_avaliar($acesso, 'forgotPassword');
		$recaptchaValido = $captchaResultado['status'] === 'valid';
		$captchaV2Exigido = $captchaResultado['status'] === 'require_v2';
		
		$user_invalid = !$captchaV2Exigido;
		
		if($recaptchaValido){
			// ===== Verificar se os dados enviados batem com algum usuário dentro do sistema
			
			$email = banco_escape_field($_REQUEST['email']);
			
			$user_inactive = false;
			
			$usuarios = banco_select_name
			(
				banco_campos_virgulas(Array(
					'id_usuarios',
					'nome',
					'email',
					'status',
				))
				,
				"usuarios",
				"WHERE email='".$email."'"
				." AND status!='D'"
			);
			
			// ===== Rotinas de validação de usuário
			
			if($usuarios){
				$status = $usuarios[0]['status'];
				$id_usuarios = $usuarios[0]['id_usuarios'];
				$email = $usuarios[0]['email'];
				$nome = $usuarios[0]['nome'];
				
				if($status == 'A'){
					// ===== Criar o token e guardar o mesmo no banco
					
					gestor_incluir_biblioteca('seguranca');
					$tokenPubId = seguranca_token_aleatorio(32);
					$expiration = time() + $_CONFIG['token-lifetime'];
		
					$pubID = hash_hmac($_CONFIG['usuario-hash-algo'], $tokenPubId, $_CONFIG['usuario-hash-password']);
					
					$campos = null; $campo_sem_aspas_simples = null;
					
					$campo_nome = "id_usuarios"; $campo_valor = $id_usuarios; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
					$campo_nome = "id"; $campo_valor = 'forgot-password'; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
					$campo_nome = "pubID"; $campo_valor = $pubID; 			$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
					$campo_nome = "expiration"; $campo_valor = $expiration; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
					$campo_nome = "data_criacao"; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
					
					banco_insert_name
					(
						$campos,
						"tokens"
					);
					
					$tokens_id = banco_last_id();
					
					// ===== Incluir a confirmação do acesso para poder remover qualquer limitação de acesso do tipo específico.
					
					autenticacao_acesso_confirmar(['tipo' => 'forgot-password']);
					
					// ===== Enviar o email com as instruções para renovar a senha.
					
					$numero = date('Ymd') . $tokens_id;
					
					$assunto = modelo_var_troca(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-mail-subject')),"#numero#",$numero);
					
					gestor_incluir_biblioteca('comunicacao');
					
					if(comunicacao_email(Array(
						'destinatarios' => Array(
							Array(
								'email' => $email,
								'nome' => $nome,
							),
						),
						'mensagem' => Array(
							'assunto' => $assunto,
							'htmlLayoutID' => 'layout-email-esqueceu-senha',
							'htmlVariaveis' => Array(
								Array(
									'variavel' => '#nome#',
									'valor' => perfil_usuario_html($nome),
								),
								Array(
									'variavel' => '#url#',
									'valor' => '<a href="https://'.$_SERVER['SERVER_NAME'].$_GESTOR['url-raiz'].'redefine-password/?id='.$tokenPubId.'">https://'.$_SERVER['SERVER_NAME'].$_GESTOR['url-raiz'].'redefine-password/?id='.$tokenPubId.'</a>',
								),
								Array(
									'variavel' => '#expiracao#',
									'valor' => $_CONFIG['token-lifetime'] / 3600,
								),
								Array(
									'variavel' => '#assinatura#',
									'valor' => gestor_componente(Array(
										'id' => 'layout-emails-assinatura',
									)),
								),
							),
						),
					))){
						$user_invalid = false;
					} else {
						$email_not_sent = true;
					}
				} else {
					$user_inactive = true;
				}
			}
		}
	
		// ===== Se o usuário for inválido, redirecionar forgot-password.
		
		if(!$captchaV2Exigido && $user_invalid){
			autenticacao_acesso_falha(['tipo' => 'forgot-password']);
			
			sleep(3);
			
			if($user_inactive){
				interface_alerta(Array(
					'redirect' => true,
					'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-user-inactive'))
				));
			} else if(isset($email_not_sent)){
				interface_alerta(Array(
					'redirect' => true,
					'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-email-not-sent'))
				));
			} else {
				$msg = modelo_var_troca(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-user-email-invalid')),"#email#",perfil_usuario_html(stripslashes((string)$email)));
				
				interface_alerta(Array(
					'redirect' => true,
					'msg' => $msg
				));
			}
			
			gestor_redirecionar('forgot-password/');
		} elseif(!$captchaV2Exigido) {
			gestor_sessao_variavel($_GESTOR['modulo'].'-'.'forgot-password-confirmation'.'-'.'email',$email);
			gestor_redirecionar('forgot-password-confirmation/');
		}
	}
	
	// ===== Mostrar ou ocultar mensagem de bloqueio caso o IP esteja bloqueado.
	
	gestor_incluir_biblioteca('pagina');
	// req-169: o bloqueio passa a dizer ATE QUANDO. Sem isso, o cliente legitimo que errou a senha
	// fica sem saber se volta em minutos ou no dia seguinte, e abre chamado no suporte.
	// req-106 §9: registrado como marcador FINAL, e nao trocado aqui. A mensagem pode vir do
	// componente do nucleo ou da variavel `login-blocked-message` — e a variavel so entra na
	// pagina depois deste ponto, entao a troca imediata nao alcancava as telas de projeto.
	// Fica FORA do if: e o ramo `else` que mantem a mensagem de bloqueio na pagina (no ramo de cima,
	// `pagina_celula(...,true)` REMOVE a celula porque o acesso esta liberado).
	$_GESTOR['pagina-marcadores-finais']['#bloqueio_liberacao#'] =
		!empty($acesso['tempo_bloqueio']) ? date('d/m/Y H:i', (int)$acesso['tempo_bloqueio']) : '';

	if($acesso['permitido']){	
		$cel_nome = 'bloqueado-mensagem'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	} else {
		$cel_nome = 'formulario'; $cel[$cel_nome] = pagina_celula($cel_nome,false,true);
	}
	
	// ===== Incluir o provedor ativo nas telas de autenticação.
	perfil_usuario_captcha_assets($acesso, !empty($captchaV2Exigido));
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Interface adicionar finalizar opções
	
	$formulario['validacao'] = Array(
		Array(
			'regra' => 'email-comparacao',
			'campo' => 'email',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-email-label')),
			'identificador' => 'email',
			'comparcao' => Array(
				'id' => 'email-2',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-email-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-email-2-label')),
			)
		),
		Array(
			'regra' => 'email-comparacao',
			'campo' => 'email-2',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-email-2-label')),
			'identificador' => 'email-2',
			'comparcao' => Array(
				'id' => 'email',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-email-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-email-2-label')),
			)
		),
	);
	
	interface_formulario_validacao($formulario);
}

function perfil_usuario_forgot_password_confirmation(){
	global $_GESTOR;
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Caso exista a variável devolva a página, senão redirecionar porque não se deve acessar essa página diretamente.
	
	if(existe(gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'email'))){
		$email = gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'email');
		gestor_sessao_variavel_del($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'email');
		
		$message = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-confirmation-message-content'));
		
		$message = modelo_var_troca_tudo($message,"#email#",perfil_usuario_html($email));
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],"#message#",$message);
	} else {
		gestor_redirecionar('forgot-password/');
	}
}

function perfil_usuario_redefine_password(){
	global $_GESTOR;
	global $_CONFIG;
	
	if(isset($_REQUEST['_gestor-redefine-password'])){
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'redirect' => (isset($_REQUEST['_gestor-redefine-password-token']) ? 'redefine-password/?id='. banco_escape_field($_REQUEST['_gestor-redefine-password-token']) : NULL),
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'senha',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-pass-label')),
				),
			)
		));
		
		// ===== Campo de validação da redefinição
		
		$autorizacaoRedefinicao = false;
		$id_usuarios = '';
		
		// ===== Hash do token enviado e comparar com os tokens do banco de dados para ver se existem.
		
		$tokenPubId = banco_escape_field($_REQUEST['_gestor-redefine-password-token']);
		
		$pubID = hash_hmac($_CONFIG['usuario-hash-algo'], $tokenPubId, $_CONFIG['usuario-hash-password']);
		
		// ===== Verificar se já houve validação do campo e criação da sessão
		
		if(existe(gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']))){
			$sessaoRedefinePassword = gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
			
			if($sessaoRedefinePassword['pubID'] == $pubID){
				$autorizacaoRedefinicao = true;
				$id_usuarios = $sessaoRedefinePassword['id'];
				$tokens_id = $sessaoRedefinePassword['tokenID'];
			} else {
				gestor_sessao_variavel_del($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
			}
		}
		
		// ===== Caso autorizado atualizar senha no banco, senão alertar o usuário e redirecionar para esqueceu senha novamente.
		
		if($autorizacaoRedefinicao){
			// ===== Gerar hash da senha
			
			$senha = banco_escape_field($_REQUEST['senha']);
			
			$senhaHash = password_hash($senha, PASSWORD_ARGON2ID, [
				'memory_cost' => 65536,
				'time_cost' => 4,
				'threads' => 2,
			]);
			
			// ===== Atualizar senha no banco da conta do usuário e redirecionar para a página de confirmação
			
			banco_update
			(
				"senha='".$senhaHash."',".
				"data_modificacao=NOW(),".
				"versao=versao+1",
				"usuarios",
				"WHERE id_usuarios='".$id_usuarios."'"
			);
			
			// ===== Pegar a referência do host do usuário para incluir no histórico caso seja um usuário de um host.

			$id_hosts = null;

			// Sites dedicados não possuem esta tabela. O gate de schema evita que a redefinição
			// de senha falhe por uma associação de host que só existe no ambiente multi-host.
			if(gestor_schema_tabela_existe('usuarios_gestores_hosts')){
				$usuarios_gestores_hosts = banco_select(Array(
					'unico' => true,
					'tabela' => 'usuarios_gestores_hosts',
					'campos' => Array(
						'id_hosts',
					),
					'extra' =>
						"WHERE id_usuarios='".$id_usuarios."'"
				));

				if($usuarios_gestores_hosts){
					$id_hosts = $usuarios_gestores_hosts['id_hosts'] ?? null;
				}
			}
			
			// ===== Pegar o IP do usuário.
			
			gestor_incluir_biblioteca('ip');
			
			$ip = ip_get();
			
			// ===== Criar histórico de alterações.
			
			$resetPasswordTXT = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'reset-password'));
			
			// REQ-353 C-XSS-003: IP e User-Agent são dados do requisitante; o `<b>` do template continua.
			$resetPasswordTXT = modelo_var_troca($resetPasswordTXT,"#ip#",perfil_usuario_html($ip));
			$resetPasswordTXT = modelo_var_troca($resetPasswordTXT,"#user-agent#",perfil_usuario_html($_SERVER['HTTP_USER_AGENT'] ?? ''));
			
			$alteracoes[] = Array('alteracao' => 'reset-password','alteracao_txt' => $resetPasswordTXT);
			
			interface_historico_incluir(Array(
				'id_numerico_manual' => $id_usuarios,
				'id_usuarios_manual' => $id_usuarios,
				'id_hosts_manual' => $id_hosts,
				'alteracoes' => $alteracoes,
			));
			
			// ===== Pegar os dados do usuário que serão usados para informar o mesmo.
			
			$usuarios = banco_select(Array(
				'unico' => true,
				'tabela' => 'usuarios',
				'campos' => Array(
					'nome',
					'email',
				),
				'extra' => 
					"WHERE id_usuarios='".$id_usuarios."'"
			));
			
			$nome = $usuarios['nome'];
			$email = $usuarios['email'];
			
			// ===== Enviar o email informando da alteração da senha com sucesso.
			
			$numero = date('Ymd') . $tokens_id;
			
			$assunto = modelo_var_troca(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'password-redefined-mail-subject')),"#numero#",$numero);
			
			gestor_incluir_biblioteca('comunicacao');
			
			if(comunicacao_email(Array(
				'destinatarios' => Array(
					Array(
						'email' => $email,
						'nome' => $nome,
					),
				),
				'mensagem' => Array(
					'assunto' => $assunto,
					'htmlLayoutID' => 'layout-email-senha-redefinida',
					'htmlVariaveis' => Array(
						Array(
							'variavel' => '#nome#',
							'valor' => perfil_usuario_html($nome),
						),
						Array(
							'variavel' => '#assinatura#',
							'valor' => gestor_componente(Array(
								'id' => 'layout-emails-assinatura',
							)),
						),
					),
				),
			))){
				$email_not_sent = false;
			} else {
				$email_not_sent = true;
			}
			
			// ===== Remover todos os acessos logados no sistema.
			
			banco_delete
			(
				"usuarios_tokens",
				"WHERE id_usuarios='".$id_usuarios."'"
			);
			
			// ===== Redirecionar para a página de confirmação.
			
			gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-confirmation',Array('chaves' => perfil_usuario_passkeys_senha_aviso($id_usuarios) !== ''));
			gestor_sessao_variavel_del($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
			gestor_redirecionar('redefine-password-confirmation/');
		} else {
			sleep(3);
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-redefine-password-expiration-or-invalid'))
			));
			
			gestor_redirecionar('forgot-password/');
		}
	}
	
	// ===== Campo de validação dos dados.
	
	$autorizacao = false;
	
	// ===== Verifica se foi enviado um id.
	
	if(isset($_REQUEST['id'])){
		// ===== Remover todos os tokens expirados
		
		banco_delete
		(
			"tokens",
			"WHERE expiration < ".time()
		);
		
		// ===== Hash do token enviado e comparar com os tokens do banco de dados para ver se existem.
		
		$tokenPubId = banco_escape_field($_REQUEST['id']);
		
		$pubID = hash_hmac($_CONFIG['usuario-hash-algo'], $tokenPubId, $_CONFIG['usuario-hash-password']);
		
		// ===== Verificar se já houve validação do campo e criação da sessão
		
		if(existe(gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']))){
			$sessaoRedefinePassword = gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
			
			if($sessaoRedefinePassword['pubID'] == $pubID){
				$autorizacao = true;
			} else {
				gestor_sessao_variavel_del($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
			}
		}
		
		// ===== Verificar no banco de dados se existe o token
		
		if(!$autorizacao){
			$tokens = banco_select_name
			(
				banco_campos_virgulas(Array(
					'id_tokens',
					'id_usuarios',
				))
				,
				"tokens",
				"WHERE pubID='".$pubID."'"
			);
			
			if($tokens){
				$autorizacao = true;
				
				gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'],Array(
					'id' => $tokens[0]['id_usuarios'],
					'tokenID' => $tokens[0]['id_tokens'],
					'pubID' => $pubID,
				));
				
				banco_delete
				(
					"tokens",
					"WHERE id_tokens='".$tokens[0]['id_tokens']."'"
				);
			}
		}
	}
	
	if(!$autorizacao){
		sleep(3);
		
		interface_alerta(Array(
			'redirect' => true,
			'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-redefine-password-expiration-or-invalid'))
		));
		
		gestor_redirecionar('forgot-password/');
	}
	
	// ===== Alterar dados da página e incluir o token
	
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],"#token#",$tokenPubId);
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Interface finalizar opções
	
	$formulario['validacao'] = Array(
		Array(
			'regra' => 'senha-comparacao',
			'campo' => 'senha',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-pass-label')),
			'identificador' => 'senha',
			'comparcao' => Array(
				'id' => 'senha-2',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-pass-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-pass-2-label')),
			)
		),
		Array(
			'regra' => 'senha-comparacao',
			'campo' => 'senha-2',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-pass-2-label')),
			'identificador' => 'senha-2',
			'comparcao' => Array(
				'id' => 'senha',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-pass-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-pass-2-label')),
			)
		),
	);
	
	interface_formulario_validacao($formulario);
}

function perfil_usuario_redefine_password_confirmation(){
	global $_GESTOR;
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Caso exista a variável devolva a página, senão redirecionar porque não se deve acessar essa página diretamente.
	
	$confirmacao = gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
	if(existe($confirmacao)){
		gestor_sessao_variavel_del($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
		
		$message = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'redefine-password-confirmation-message-content'));
		if(is_array($confirmacao) && !empty($confirmacao['chaves'])) $message .= ' '.perfil_usuario_seguranca_var('passkeys-password-note'); // REQ-384
		
		$message = modelo_var_troca_tudo($message,"#url#",'<a href="'.$_GESTOR['url-raiz'].'signin/">'.gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'forgot-password-login-button')).'</a>');
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],"#message#",$message);
	} else {
		gestor_redirecionar('forgot-password/');
	}
}

function perfil_usuario_validar_usuario(){
	global $_GESTOR;
	
	if(isset($_REQUEST['_gestor-validar-usuario'])){
		//$fingerprint = banco_escape_field($_REQUEST['_gestor-validar-usuario-fingerprint']);
		
		//if(existe($fingerprint)){
			if(gestor_permissao_token()){
				$tokenPubId = $_GESTOR['usuario-token-id'];
				
				$usuarios_tokens_verificar = banco_select_name
				(
					banco_campos_virgulas(Array(
						'id_usuarios_tokens',
					))
					,
					"usuarios_tokens",
					"WHERE pubID='".$tokenPubId."'"
					//." AND fingerprint='".$fingerprint."'"
				);
				
				if($usuarios_tokens_verificar){
					//gestor_sessao_variavel('browser-fingerprint',true);
					
					$querystring = banco_escape_field($_REQUEST['_gestor-validar-usuario-querystring']);
					
					if(existe(gestor_sessao_variavel("redirecionar-local"))){
						gestor_redirecionar(false,$querystring);
					} else {
						gestor_redirecionar(perfil_usuario_destino_inicial($_GESTOR['usuario-id'] ?? 0));
					}
				}
			}
		//}
		
		perfil_usuario_signout();
	}
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Alterar dados do formulário de validação
	
	$queryString = gestor_querystring();
	
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#form-action#",$_GESTOR['url-raiz'].'validate-user/');
	$_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'],"#form-querystring#",$queryString);
	
	// ===== Incluir componentes
	
	interface_componentes_incluir(Array(
		'componente' => Array(
			'modal-carregamento',
			'modal-alerta',
		)
	));
}

function perfil_usuario_confirmacao_email(){
	global $_GESTOR;
	global $_CONFIG;
	
	// ===== Campo de validação dos dados
	
	$autorizacao = false;
	
	// ===== Verifica se foi enviado um id
	
	if(isset($_REQUEST['id'])){
		// ===== Remover todos os tokens expirados
		
		banco_delete
		(
			"tokens",
			"WHERE expiration < ".time()
		);
		
		// ===== Hash do token enviado e comparar com os tokens do banco de dados para ver se existem.
		
		$tokenPubId = banco_escape_field($_REQUEST['id']);
		
		$pubID = hash_hmac($_CONFIG['usuario-hash-algo'], $tokenPubId, $_CONFIG['usuario-hash-password']);
		
		// ===== Verificar se já houve validação do campo e criação da sessão
		
		if(existe(gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']))){
			$sessaoControle = gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
			
			if($sessaoControle['pubID'] == $pubID){
				$autorizacao = true;
			} else {
				gestor_sessao_variavel_del($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
			}
		}
		
		// ===== Verificar no banco de dados se existe o token
		
		if(!$autorizacao){
			$tokens = banco_select_name
			(
				banco_campos_virgulas(Array(
					'id_tokens',
					'id_usuarios',
				))
				,
				"tokens",
				"WHERE pubID='".$pubID."'"
			);
			
			if($tokens){
				$autorizacao = true;
				
				gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'],Array(
					'id' => $tokens[0]['id_usuarios'],
					'pubID' => $pubID,
				));
				
				$sessaoControle = gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao']);
				
				banco_delete
				(
					"tokens",
					"WHERE id_tokens='".$tokens[0]['id_tokens']."'"
				);
			}
		}
	}
	
	if(!$autorizacao){
		sleep(3);
		
		interface_alerta(Array(
			'redirect' => true,
			'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-redefine-password-expiration-or-invalid'))
		));
		
		gestor_redirecionar('dashboard/');
	}
	
	// ===== Inclusão Módulo JS
	
	if($autorizacao){
		if(isset($sessaoControle)){
			banco_update
			(
				"email_confirmado=1",
				"usuarios",
				"WHERE id_usuarios='".$sessaoControle['id']."'"
			);
		}
	}
	
	// ===== Inclusão Módulo JS
	
	// req-120: o runtime da interface é escolhido pelo framework da requisição — as telas públicas
	// migradas rodam em Tailwind puro e o `interface.js` legado quebraria nelas (depende do Fomantic).
	interface_assets_incluir();
	gestor_pagina_javascript_incluir();
	
	// ===== Interface finalizar opções
}

// ==== Ajax

function perfil_usuario_ajax_opcao(){
	global $_GESTOR;

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
	);
}

// ===== AJAX da Rota de Segurança (req-030)

function perfil_usuario_ajax_seguranca_2fa_email_enviar(){
	global $_GESTOR;

	gestor_incluir_biblioteca('2fa');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	$email = isset($usuario['email']) ? $usuario['email'] : '';

	if(!$id_usuarios || $email === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('security-2fa-email-error'));
		return;
	}

	$ok = two_factor_email_send_code($id_usuarios, $email);

	$_GESTOR['ajax-json'] = Array(
		'status' => $ok ? 'success' : 'error',
		'message' => perfil_usuario_seguranca_var($ok ? 'security-2fa-email-sent' : 'security-2fa-email-error'),
	);
}

/**
 * REQ-411: segredo do aplicativo em configuração no perfil. Fica na sessão, preso à conta, e continua o mesmo entre recargas.
 *
 * @param bool $criar Gera um quando ainda não há.
 * @return string Vazio quando não há.
 */
function perfil_usuario_2fa_segredo_sessao($id_usuarios, $criar = false){
	$guardado = gestor_sessao_variavel('perfil_2fa_configuracao');
	$segredo = is_array($guardado) && (int)($guardado['user'] ?? 0) === (int)$id_usuarios ? perfil_usuario_2fa_segredo_abrir($guardado['segredo'] ?? '', $id_usuarios) : '';
	if($segredo !== '' || !$criar) return $segredo;

	gestor_incluir_biblioteca('2fa');
	$segredo = two_factor_generate_secret();
	gestor_sessao_variavel('perfil_2fa_configuracao', Array('user' => (int)$id_usuarios, 'segredo' => perfil_usuario_2fa_segredo_cifrar($segredo, $id_usuarios)));

	return $segredo;
}

/**
 * REQ-379: recusa a ação sensível do titular sem senha confirmada há pouco, e já deixa a resposta pronta.
 *
 * A conferência, o prazo e o limite de erros são os de `usuario_reautenticar()`. Conta sem senha local não tem outro
 * meio de confirmar: a resposta leva à redefinição de senha, que cria a primeira.
 *
 * @param mixed $senha Senha enviada no pedido.
 * @param bool $sempre Ignora a confirmação recente e exige a senha neste pedido.
 * @return bool True quando recusou.
 */
function perfil_usuario_reautenticacao_recusar($senha, $sempre = false){
	global $_GESTOR;

	gestor_incluir_biblioteca('usuario');
	if($sempre) usuario_autorizacao_provisoria(Array('invalidar' => true));

	$resultado = usuario_reautenticar(is_string($senha) ? $senha : null);
	if($resultado['ok']) return false;

	http_response_code(403);
	$_GESTOR['ajax-json'] = Array(
		'status' => 'error',
		'code' => $resultado['code'],
		'message' => perfil_usuario_reautenticacao_mensagem($resultado['code']),
	);

	return true;
}

/** Texto da recusa de `usuario_reautenticar()`, com o caminho para criar a senha quando a conta não tem uma. */
function perfil_usuario_reautenticacao_mensagem($codigo){
	global $_GESTOR;

	$variaveis = Array('REAUTH_INVALID' => 'invalid', 'REAUTH_BLOCKED' => 'blocked', 'REAUTH_UNAVAILABLE' => 'unavailable');

	return str_replace('#url#', perfil_usuario_html($_GESTOR['url-raiz'].'forgot-password/'),
		(string)perfil_usuario_seguranca_var('reauth-error-'.($variaveis[$codigo] ?? 'required')));
}

/**
 * REQ-377: recusa de sessão limitada. Só a matrícula, as revogações e a leitura da página passam; o que falta aqui é recusado,
 * inclusive ação nova.
 */
function perfil_usuario_sessao_limitada_recusar($opcao){
	global $_GESTOR;

	if(in_array($opcao, Array('seguranca-2fa-email-enviar', 'seguranca-2fa-ativar', 'sessoes-revogar', 'sessoes-revogar-outras', 'api-token-revogar'), true)
		|| !admin_sessao_limitada(gestor_usuario())) return false;

	http_response_code(403);
	$_GESTOR['ajax-json'] = Array('status' => 'error', 'code' => 'SEGUNDO_FATOR_PENDENTE', 'message' => perfil_usuario_2fa_pendente_mensagem());

	return true;
}

/** Texto da recusa, com o caminho para concluir a verificação. */
function perfil_usuario_2fa_pendente_mensagem(){
	global $_GESTOR;

	return str_replace('#url#', perfil_usuario_html($_GESTOR['url-raiz'].'signin-2fa/'), (string)perfil_usuario_seguranca_var('two-factor-pending'));
}

/** Resposta de erro das ações de segundo fator. */
function perfil_usuario_2fa_ajax_erro($variavel, $codigo = '', $http = 200){
	global $_GESTOR;

	if($http !== 200) http_response_code($http);
	$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var($variavel)) + ($codigo === '' ? Array() : Array('code' => $codigo));
}

/** Resposta com os códigos de recuperação novos. Eles só existem em claro aqui. */
function perfil_usuario_2fa_ajax_codigos($mensagem, $codigos){
	global $_GESTOR;

	header('Cache-Control: no-store');
	$_GESTOR['ajax-json'] = Array(
		'status' => 'success',
		'message' => $mensagem,
		'recovery_codes' => $codigos,
		'recovery_title' => perfil_usuario_seguranca_var('recovery-codes-title'),
		'recovery_help' => perfil_usuario_seguranca_var('recovery-codes-help'),
	);
}

/** Fator da conta da sessão, lido agora: `id`, `tipo` (`app`, `email` ou vazio), `segredo` e `admin`. */
function perfil_usuario_2fa_da_sessao(){
	gestor_incluir_biblioteca('2fa');

	$id_usuarios = (int)(gestor_usuario()['id_usuarios'] ?? 0);
	$exigencia = two_factor_exigencia($id_usuarios);
	$conta = $id_usuarios > 0 && $exigencia['modo'] !== 'indisponivel'
		? banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('two_factor_type', 'two_factor_secret', 'senha'), 'extra' => "WHERE id_usuarios='".$id_usuarios."'")) : null;

	return $conta ? Array('id' => $id_usuarios, 'admin' => $exigencia['admin'], 'tipo' => $exigencia['fator_atual'],
		'marca' => perfil_usuario_2fa_senha_marca($id_usuarios, (string)$conta['senha']), 'anterior' => Array('tipo' => $conta['two_factor_type'], 'segredo' => $conta['two_factor_secret'])) : null;
}

function perfil_usuario_ajax_seguranca_2fa_ativar(){
	global $_GESTOR;

	$conta = perfil_usuario_2fa_da_sessao();
	$metodo = ($_REQUEST['metodo'] ?? 'app') === 'email' ? 'email' : 'app';
	$codigo = isset($_REQUEST['codigo']) && is_string($_REQUEST['codigo']) ? $_REQUEST['codigo'] : '';

	if(!$conta){ perfil_usuario_2fa_ajax_erro('login-2fa-unavailable'); return; }
	$id_usuarios = $conta['id'];

	// REQ-377: para quem administra, só o aplicativo serve.
	if($conta['admin'] && $metodo === 'email'){ perfil_usuario_2fa_ajax_erro('security-2fa-required-note', 'FATOR_OBRIGATORIO', 409); return; }

	// Antes de conferir o código: o de e-mail é de uso único. A sessão de quem administra sai daqui como senha e aplicativo,
	// então a senha é exigida neste pedido.
	if(perfil_usuario_reautenticacao_recusar($_POST['reautenticacao_senha'] ?? null, $conta['admin'])) return;

	if($metodo === 'email'){
		$conferencia = perfil_usuario_2fa_sob_limite($id_usuarios, fn() => Array('ok' => two_factor_email_validate($id_usuarios, $codigo)));
	} else {
		$segredo = perfil_usuario_2fa_segredo_sessao($id_usuarios);
		$conferencia = Array('ok' => two_factor_validate_code($segredo, $codigo), 'msg' => 'security-2fa-code-invalid');
	}
	if(!$conferencia['ok']){ perfil_usuario_2fa_ajax_erro($conferencia['msg']); return; }

	// Sem a coluna (migração ainda não aplicada nesta instalação), o 2FA é ativado do mesmo jeito e
	// apenas não há códigos de recuperação — perder o 2FA inteiro por uma coluna seria muito pior.
	$codigos = perfil_usuario_2fa_codigos_novos();
	$hashes = array_map('usuario_recovery_code_hash', $codigos);

	// Só liga onde não havia fator: trocar o que já está ativo tem ação própria.
	$resultado = perfil_usuario_2fa_mudar($id_usuarios, fn() => Array('ok' => $metodo === 'email'
		? perfil_usuario_2fa_matricular_email($id_usuarios, $codigos ? $hashes : null)
		: two_factor_app_ligar($id_usuarios, $segredo, $codigo, $hashes), 'code' => 'FATOR_MUDOU'), $_GESTOR['usuario-token-id'] ?? null, $conta['marca']);
	if(!$resultado['ok']){ perfil_usuario_2fa_ajax_erro('security-2fa-change-error', $resultado['code']); return; }

	gestor_sessao_variavel_del('perfil_2fa_configuracao');
	perfil_usuario_sessao_trocar($id_usuarios, $conta['admin'] ? 'password+2fa' : null);
	perfil_usuario_2fa_ajax_codigos(perfil_usuario_seguranca_var('security-2fa-enabled-ok').perfil_usuario_2fa_avisar($id_usuarios, 'ativado'), $codigos);
}

function perfil_usuario_ajax_seguranca_2fa_desativar(){
	global $_GESTOR;

	$conta = perfil_usuario_2fa_da_sessao();
	if(!$conta){ perfil_usuario_2fa_ajax_erro('login-2fa-unavailable'); return; }
	$id_usuarios = $conta['id'];

	// REQ-377: quem administra troca o aplicativo, não fica sem ele.
	if($conta['admin']){ perfil_usuario_2fa_ajax_erro('security-2fa-required-note', 'FATOR_OBRIGATORIO', 409); return; }

	// O formulário já traz a senha: aqui ela é exigida sempre, mesmo com confirmação recente.
	if(perfil_usuario_reautenticacao_recusar($_POST['reautenticacao_senha'] ?? $_POST['senha'] ?? null, true)) return;

	$conferencia = perfil_usuario_2fa_conferir($id_usuarios, $_POST['codigo'] ?? '', false);
	if(!$conferencia['ok']){ perfil_usuario_2fa_ajax_erro($conferencia['msg']); return; }

	$resultado = perfil_usuario_2fa_mudar($id_usuarios, function() use ($id_usuarios){
		banco_update_campo('two_factor_enabled', '0');
		banco_update_campo('two_factor_secret', '');
		banco_update_campo('two_factor_type', '');
		banco_update_executar('usuarios', "WHERE id_usuarios='".$id_usuarios."' AND two_factor_enabled=1");

		return Array('ok' => banco_linhas_afetadas() === 1, 'code' => 'FATOR_MUDOU');
	}, $_GESTOR['usuario-token-id'] ?? null, $conta['marca']);
	if(!$resultado['ok']){ perfil_usuario_2fa_ajax_erro('security-2fa-change-error', $resultado['code']); return; }

	perfil_usuario_sessao_trocar($id_usuarios);
	$aviso = perfil_usuario_2fa_avisar($id_usuarios, 'desativado');
	$mensagem = perfil_usuario_seguranca_var('security-2fa-disabled-ok').$aviso;
	// A tela recarrega em seguida: a falha do aviso precisa aparecer depois disso.
	if($aviso !== '') gestor_sessao_variavel('alerta', Array('msg' => $mensagem));

	$_GESTOR['ajax-json'] = Array('status' => 'success', 'message' => $mensagem);
}

/**
 * REQ-377: confere o código antigo ou de recuperação e põe o aplicativo novo no lugar, numa transação só. Se a troca não vinga, o
 * código de recuperação gasto volta a valer.
 *
 * @param array $conta Retorno de `perfil_usuario_2fa_da_sessao()`.
 * @param array $hashes Hashes dos códigos de recuperação novos.
 * @return array{ok:bool,code?:string,msg?:string} `msg` é o id da variável do texto.
 */
function perfil_usuario_2fa_app_trocar($conta, $segredo, $codigoNovo, $codigoAtual, array $hashes, $manter = null): array {
	return perfil_usuario_2fa_mudar($conta['id'], function() use ($conta, $segredo, $codigoNovo, $codigoAtual, $hashes){
		$conferencia = perfil_usuario_2fa_conferir($conta['id'], $codigoAtual);
		if(!$conferencia['ok']) return Array('ok' => false, 'code' => 'CODIGO_ATUAL', 'msg' => $conferencia['msg']);

		return Array('ok' => two_factor_app_ligar($conta['id'], $segredo, $codigoNovo, $hashes, $conta['anterior']), 'code' => 'FATOR_MUDOU');
	}, $manter, $conta['marca'] ?? null);
}

/**
 * REQ-377: aplicativo novo no lugar do atual. Exige a senha neste pedido, o código do aparelho antigo ou um de recuperação, e o
 * código do novo.
 */
function perfil_usuario_ajax_seguranca_2fa_trocar(){
	global $_GESTOR;

	$conta = perfil_usuario_2fa_da_sessao();
	if(!$conta){ perfil_usuario_2fa_ajax_erro('login-2fa-unavailable'); return; }
	if($conta['tipo'] !== 'app'){ perfil_usuario_2fa_ajax_erro('security-2fa-change-error', 'SEM_APLICATIVO', 409); return; }
	$id_usuarios = $conta['id'];

	if(perfil_usuario_reautenticacao_recusar($_POST['reautenticacao_senha'] ?? $_POST['senha'] ?? null, true)) return;

	// O código novo vem primeiro: errar nele não pode gastar o código antigo nem um de recuperação.
	$segredo = perfil_usuario_2fa_segredo_sessao($id_usuarios);
	$novo = isset($_POST['codigo_novo']) && is_string($_POST['codigo_novo']) ? $_POST['codigo_novo'] : '';
	if(!two_factor_validate_code($segredo, $novo)){ perfil_usuario_2fa_ajax_erro('security-2fa-new-code-invalid', 'CODIGO_NOVO'); return; }

	$codigos = perfil_usuario_2fa_codigos_novos();
	$resultado = perfil_usuario_2fa_app_trocar($conta, $segredo, $novo, $_POST['codigo'] ?? '', array_map('usuario_recovery_code_hash', $codigos), $_GESTOR['usuario-token-id'] ?? null);
	if(!$resultado['ok']){ perfil_usuario_2fa_ajax_erro($resultado['msg'] ?? 'security-2fa-change-error', $resultado['code']); return; }

	gestor_sessao_variavel_del('perfil_2fa_configuracao');
	perfil_usuario_sessao_trocar($id_usuarios);
	perfil_usuario_2fa_ajax_codigos(perfil_usuario_seguranca_var('security-2fa-changed-ok').perfil_usuario_2fa_avisar($id_usuarios, 'trocado'), $codigos);
}

/** REQ-377: dez códigos de recuperação novos no lugar dos antigos. Exige a senha neste pedido e o código do aplicativo. */
function perfil_usuario_ajax_seguranca_2fa_codigos(){
	$conta = perfil_usuario_2fa_da_sessao();
	if(!$conta){ perfil_usuario_2fa_ajax_erro('login-2fa-unavailable'); return; }
	if($conta['tipo'] !== 'app'){ perfil_usuario_2fa_ajax_erro('security-2fa-change-error', 'SEM_APLICATIVO', 409); return; }
	$id_usuarios = $conta['id'];

	if(perfil_usuario_reautenticacao_recusar($_POST['reautenticacao_senha'] ?? $_POST['senha'] ?? null, true)) return;

	$conferencia = perfil_usuario_2fa_conferir($id_usuarios, $_POST['codigo'] ?? '', false);
	if(!$conferencia['ok']){ perfil_usuario_2fa_ajax_erro($conferencia['msg']); return; }

	$codigos = perfil_usuario_2fa_codigos_novos();
	$resultado = perfil_usuario_2fa_conta_transacao(function() use ($conta, $id_usuarios, $codigos){
		if(!hash_equals(perfil_usuario_2fa_senha_marca($id_usuarios, null, true), $conta['marca'])) return Array('ok' => false, 'code' => 'SENHA_MUDOU');

		return Array('ok' => $codigos && banco_query("UPDATE usuarios SET two_factor_recovery_codes='".banco_escape_field(json_encode(array_map('usuario_recovery_code_hash', $codigos)))."'"
			." WHERE id_usuarios='".$id_usuarios."' AND two_factor_enabled=1 AND two_factor_secret='".banco_escape_field((string)$conta['anterior']['segredo'])."'") !== false && banco_linhas_afetadas() === 1, 'code' => 'FATOR_MUDOU');
	});
	if(!$resultado['ok']){ perfil_usuario_2fa_ajax_erro('security-2fa-change-error', $resultado['code']); return; }

	perfil_usuario_2fa_ajax_codigos(perfil_usuario_seguranca_var('security-2fa-codes-ok').perfil_usuario_2fa_avisar($id_usuarios, 'codigos-refeitos'), $codigos);
}

function perfil_usuario_ajax_seguranca_social_vincular(){
	global $_GESTOR;

	gestor_incluir_biblioteca('oauth');

	$provider = is_string($_REQUEST['provider'] ?? null) ? strtolower($_REQUEST['provider']) : '';
	if($provider !== 'google' && $provider !== 'meta'){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('security-social-not-configured'));
		return;
	}

	if (!oauth_navegador_na_origem_publica()) {
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('security-social-use-primary'));
		return;
	}

	// REQ-434: vincular dá outro meio de entrar na conta, então pede a senha como desvincular. Antes de gerar o endereço do provedor.
	if(perfil_usuario_reautenticacao_recusar($_POST['reautenticacao_senha'] ?? null)) return;

	$url = oauth_provedor_disponivel($provider) ? oauth_redirect_url($provider) : false;
	if(!$url){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('security-social-not-configured'));
		return;
	}

	// Marcar na sessão que este fluxo OAuth é de VÍNCULO (não login) do usuário atual.
	$usuario = gestor_usuario();
	gestor_sessao_variavel('oauth_action', 'link');
	gestor_sessao_variavel('oauth_link_user', isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0);

	$_GESTOR['ajax-json'] = Array('status' => 'success', 'redirect' => $url);
}

/**
 * REQ-379: remove o vínculo social da conta, desde que sobre outro meio de entrada que a conta tenha e a instalação
 * aceite agora.
 *
 * A contagem e a remoção correm sob a trava da instalação. Sem ela, duas remoções simultâneas veriam cada uma o vínculo
 * da outra e a conta ficaria sem entrada.
 *
 * @return array{ok:bool,code?:string} `ULTIMO_MEIO` ou um código de indisponibilidade.
 */
function perfil_usuario_social_remover($id_usuarios, $provider): array {
	global $_GESTOR;

	$id_usuarios = (int)$id_usuarios;
	$meio = 'oauth_'.$provider;

	require_once $_GESTOR['bibliotecas-path'].'autoridade-administrativa.php';
	return autoridade_executar(function() use ($id_usuarios, $provider, $meio){
		$daConta = perfil_usuario_meios_conta($id_usuarios);
		if($daConta === null) return Array('ok' => false, 'code' => 'MEIOS_INDISPONIVEIS');
		if(!in_array($meio, $daConta, true)) return Array('ok' => true);
		if(!array_diff(array_intersect($daConta, perfil_usuario_meios_instalacao()), Array($meio))) return Array('ok' => false, 'code' => 'ULTIMO_MEIO');

		return banco_delete('usuarios_provedores', "WHERE usuario_id='".$id_usuarios."' AND provider_name='".banco_escape_field($provider)."'") === false
			? Array('ok' => false, 'code' => 'MEIOS_INDISPONIVEIS')
			: Array('ok' => true);
	}, Array());
}

function perfil_usuario_ajax_seguranca_social_desvincular(){
	global $_GESTOR;

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	$provider = is_string($_REQUEST['provider'] ?? null) ? strtolower($_REQUEST['provider']) : '';

	if(!$id_usuarios || ($provider !== 'google' && $provider !== 'meta')){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('security-social-not-configured'));
		return;
	}

	if(perfil_usuario_reautenticacao_recusar($_POST['reautenticacao_senha'] ?? null)) return;

	$resultado = perfil_usuario_social_remover($id_usuarios, $provider);
	if(!$resultado['ok']){
		$ultimo = $resultado['code'] === 'ULTIMO_MEIO';
		http_response_code($ultimo ? 409 : 503);
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'code' => $resultado['code'],
			'message' => perfil_usuario_seguranca_var($ultimo ? 'security-social-last-method' : 'security-social-unlink-error'));
		return;
	}

	$_GESTOR['ajax-json'] = Array('status' => 'success', 'message' => perfil_usuario_seguranca_var('security-social-unlinked-ok'));
}

// ==== Chaves de acesso (REQ-384) ====

/** Resposta de erro das chaves de acesso. */
function perfil_usuario_passkey_erro($codigo, $http, $variavel = 'passkeys-error'){
	global $_GESTOR;

	http_response_code($http);
	$_GESTOR['ajax-json'] = Array('status' => 'error', 'code' => $codigo, 'message' => perfil_usuario_seguranca_var($variavel));
}

/** Conta da sessão, ou 0 com a recusa pronta quando o recurso não pode ser usado aqui. */
function perfil_usuario_passkey_conta(){
	header('Cache-Control: no-store');
	gestor_incluir_biblioteca('passkeys');

	if(!passkeys_ligado()){ perfil_usuario_passkey_erro('PASSKEY_DESLIGADA', 404, 'passkeys-error-unavailable'); return 0; }
	if(!passkeys_disponivel()){ perfil_usuario_passkey_erro('PASSKEY_INDISPONIVEL', 403, 'passkeys-error-unavailable'); return 0; }

	$id_usuarios = (int)(gestor_usuario()['id_usuarios'] ?? 0);
	if($id_usuarios <= 0) perfil_usuario_passkey_erro('PASSKEY_INDISPONIVEL', 403, 'passkeys-error-unavailable');

	return max(0, $id_usuarios);
}

/** Confirmação com a lista nova e, se for o caso, o aviso de que o e-mail ao titular não saiu. */
function perfil_usuario_passkey_sucesso($id_usuarios, $variavel, $evento){
	global $_GESTOR;

	gestor_incluir_biblioteca('2fa');
	// Os blocos trazem `@[[variáveis]]@`, que só a página resolveria; o nome digitado já vem escapado e não vira marcador.
	$componente = gestor_pagina_variaveis_globais(Array('html' => perfil_usuario_componente('perfil-usuario-seguranca')));
	$_GESTOR['ajax-json'] = Array(
		'status' => 'success',
		'message' => perfil_usuario_seguranca_var($variavel).perfil_usuario_2fa_avisar($id_usuarios, $evento),
		'lista' => perfil_usuario_passkeys_lista($componente, $id_usuarios),
	);
}

/** Recusa de quem já tem o máximo de chaves. */
function perfil_usuario_passkey_limite(){
	global $_GESTOR;

	perfil_usuario_passkey_erro('PASSKEY_LIMITE', 409, 'passkeys-error-limit');
	$_GESTOR['ajax-json']['message'] = str_replace('#limite#', (string)PASSKEYS_CONTA_LIMITE, (string)$_GESTOR['ajax-json']['message']);
}

function perfil_usuario_ajax_passkey_cadastro_opcoes(){
	global $_GESTOR;

	$id_usuarios = perfil_usuario_passkey_conta();
	if(!$id_usuarios || perfil_usuario_reautenticacao_recusar($_POST['senha'] ?? null)) return;
	if(passkeys_limite_atingido($id_usuarios)){ perfil_usuario_passkey_limite(); return; }

	$usuario = gestor_usuario();
	$_GESTOR['ajax-json'] = Array('status' => 'success', 'opcoes' => passkeys_cadastro_opcoes($id_usuarios,
		(string)(($usuario['usuario'] ?? '') ?: ($usuario['email'] ?? '')), (string)($usuario['nome'] ?? ''), (string)($_GESTOR['usuario-token-id'] ?? '')));
}

function perfil_usuario_ajax_passkey_cadastro_salvar(){
	global $_GESTOR;

	$id_usuarios = perfil_usuario_passkey_conta();
	// Antes do desafio: quem precisa repetir a senha reenvia a mesma resposta do navegador.
	if(!$id_usuarios || perfil_usuario_reautenticacao_recusar($_POST['senha'] ?? null)) return;

	$nome = is_string($_POST['nome'] ?? null) && mb_check_encoding($_POST['nome'], 'UTF-8') ? $_POST['nome'] : '';
	$nome = mb_substr(trim((string)preg_replace('/[\p{C}\s]+/u', ' ', $nome)), 0, PASSKEYS_NOME_LIMITE);

	$resultado = passkeys_cadastro_concluir($id_usuarios, (string)($_GESTOR['usuario-token-id'] ?? ''), $_POST['credencial'] ?? null,
		$nome !== '' ? $nome : mb_substr((string)perfil_usuario_seguranca_var('passkeys-name-default'), 0, PASSKEYS_NOME_LIMITE));

	switch($resultado['code']){
		case 'OK': perfil_usuario_passkey_sucesso($id_usuarios, 'passkeys-added', 'passkey-added'); break;
		case 'DESAFIO': perfil_usuario_passkey_erro('PASSKEY_VENCIDA', 409, 'passkeys-error-expired'); break;
		case 'DUPLICADA': perfil_usuario_passkey_erro('PASSKEY_DUPLICADA', 409, 'passkeys-error-duplicate'); break;
		case 'LIMITE': perfil_usuario_passkey_limite(); break;
		default: perfil_usuario_passkey_erro('PASSKEY_RECUSADA', 400);
	}
}

/**
 * Revoga uma chave, desde que sobre outra entrada: um meio que a conta tenha e a instalação aceite, ou outra chave ativa.
 *
 * A contagem e a revogação correm sob a trava da instalação, como em `perfil_usuario_social_remover()`.
 */
function perfil_usuario_passkey_revogar($id_usuarios, $uid): array {
	global $_GESTOR;

	require_once $_GESTOR['bibliotecas-path'].'autoridade-administrativa.php';
	return autoridade_executar(function() use ($id_usuarios, $uid){
		$daConta = perfil_usuario_meios_conta($id_usuarios);
		if($daConta === null) return Array('ok' => false, 'code' => 'MEIOS_INDISPONIVEIS');

		$chaves = array_column(passkeys_listar($id_usuarios), 'rp_id', 'uid');
		if(!isset($chaves[$uid])) return Array('ok' => false, 'code' => 'INEXISTENTE');
		unset($chaves[$uid]);
		if(!array_intersect($daConta, perfil_usuario_meios_instalacao()) && !array_intersect($chaves, gestor_dominios_parque())) return Array('ok' => false, 'code' => 'ULTIMO_METODO');

		return passkeys_revogar($id_usuarios, $uid);
	}, Array());
}

function perfil_usuario_ajax_passkey_revogar(){
	$id_usuarios = perfil_usuario_passkey_conta();
	if(!$id_usuarios || perfil_usuario_reautenticacao_recusar($_POST['senha'] ?? null)) return;

	$resultado = perfil_usuario_passkey_revogar($id_usuarios, is_string($_POST['id'] ?? null) ? $_POST['id'] : '');
	switch($resultado['ok'] ? 'OK' : $resultado['code']){
		case 'OK': perfil_usuario_passkey_sucesso($id_usuarios, 'passkeys-revoked', 'passkey-revoked'); break;
		case 'ULTIMO_METODO': perfil_usuario_passkey_erro('PASSKEY_ULTIMO_METODO', 409, 'passkeys-error-last-method'); break;
		case 'INEXISTENTE': perfil_usuario_passkey_erro('PASSKEY_INEXISTENTE', 404); break;
		default: perfil_usuario_passkey_erro('PASSKEY_INDISPONIVEL', 503);
	}
}

/**
 * Entrada pela chave já conferida: abre a sessão e devolve o endereço para onde o navegador segue.
 *
 * A verificação da pessoa no aparelho vale como segundo fator da conta comum. O administrador alcançado por
 * `AUTH_2FA_ADMIN_REQUIRED` ainda prova senha e aplicativo em `signin-2fa/`, sem sessão até lá.
 *
 * O destino final sai de `signin-2fa/`, que passa por `perfil_usuario_login_seguir()`: o retorno distribuído e o endereço
 * guardado redirecionam, e uma resposta AJAX não pode fazer isso.
 *
 * @return string Endereço, ou vazio quando a sessão não pôde ser aberta.
 */
function perfil_usuario_passkey_entrar($id_usuarios, $permanecerLogado): string {
	global $_GESTOR;

	gestor_incluir_biblioteca(Array('2fa', 'autenticacao', 'usuario'));
	$exigencia = two_factor_exigencia($id_usuarios);
	if($exigencia['modo'] === 'indisponivel') return '';

	autenticacao_acesso_confirmar(Array('tipo' => 'login'));
	$anterior = gestor_permissao_token() ? (string)($_GESTOR['usuario-token-id'] ?? '') : '';
	perfil_usuario_2fa_limpar_sessao();

	if($exigencia['admin']){
		perfil_usuario_2fa_desafio_abrir($id_usuarios, $permanecerLogado, $exigencia, 'passkey');
	} else {
		perfil_usuario_sessao_abrir($id_usuarios, $permanecerLogado, 'passkey');
		if(empty($_GESTOR['usuario-token-gerado'])) return '';
		gestor_sessao_variavel('login_2fa_continuar', (int)$id_usuarios);
	}

	// Como na entrada por senha, a sessão que este navegador tinha termina.
	if($anterior !== '') banco_delete('usuarios_tokens', "WHERE pubID='".banco_escape_field($anterior)."'");

	return $_GESTOR['url-raiz'].'signin-2fa/';
}

// ==== Chaves de API pessoais (req-119) ====

/**
 * Diz se o usuário corrente pode emitir Personal Access Tokens.
 *
 * A política é a MESMA da API (`AUTH_API_ALLOWED_PROFILES`), e não uma permissão nova: um token
 * emitido por quem não pode usar a API seria uma credencial inútil — ou, pior, um caminho lateral
 * para contornar a política.
 */
function perfil_usuario_api_tokens_habilitado($usuario){
	$perfil = isset($usuario['id_usuarios_perfis']) ? $usuario['id_usuarios_perfis'] : null;

	return ($perfil !== null) && perfil_usuario_api_perfil_permitido($perfil) && usuario_api_conta_ativa($usuario['id_usuarios'] ?? 0);
}

/**
 * REQ-356: escopos que a tela oferece ao usuário (catálogo central, sem `deploy` para perfil fora de
 * `usuario_api_perfis_privilegiados()`, C-AUTH-003). Só lê o banco em bloqueio, quando `deploy` pede o vínculo
 * administrativo (REQ-376).
 *
 * @param array $usuario Linha do usuário logado (`id_usuarios`, `id_usuarios_perfis`).
 * @return array
 */
function perfil_usuario_api_escopos_oferecidos($usuario){
	$perfil = is_array($usuario) && isset($usuario['id_usuarios_perfis']) ? (string)$usuario['id_usuarios_perfis'] : '';
	$privilegiado = $perfil !== '' && in_array($perfil, array_map('strval', usuario_api_perfis_privilegiados()), true)
		&& admin_publicar((int)($usuario['id_usuarios'] ?? 0));

	return array_values(array_filter(usuario_api_escopos_catalogo(), function($escopo) use ($privilegiado){
		return $escopo !== 'deploy' || $privilegiado;
	}));
}

/**
 * Id de variável de um escopo (`mcp:read` → `mcp-read`). Função PURA.
 */
function perfil_usuario_api_escopo_slug($escopo){
	return preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$escopo));
}

/** Nome do escopo na tela. */
function perfil_usuario_api_escopo_rotulo($escopo){
	return (string)perfil_usuario_seguranca_var('api-tokens-scope-'.perfil_usuario_api_escopo_slug($escopo));
}

/**
 * REQ-379: escopos que a chave usa hoje, pelas mesmas funções que a API consulta. Na legada é o teto das rotas por hook e
 * de publicação; nos módulos padrão valem só os gravados. `deploy` some quando o perfil não
 * publica ou a chave é anterior à concessão.
 *
 * @param array $token   Item de `usuario_api_tokens_listar()`.
 * @param array $usuario Usuário logado, dono da chave.
 * @return array
 */
function perfil_usuario_api_escopos_vigentes($token,$usuario){
	$auth = Array(
		'id_usuarios' => $usuario['id_usuarios'] ?? 0,
		'id_usuarios_perfis' => $usuario['id_usuarios_perfis'] ?? null,
		'api_token' => true,
		'api_token_id' => (int)($token['id_usuarios_api_tokens'] ?? 0),
		'escopos_versao' => empty($token['legado']) ? USUARIO_API_ESCOPOS_VERSAO : null,
		'scope' => implode(' ', array_filter((array)($token['escopos'] ?? Array()), 'is_string')),
	);
	$escopos = usuario_api_escopos_efetivos($auth);

	return usuario_api_rota_privilegiada_autorizada($auth, usuario_api_perfis_privilegiados())
		? $escopos
		: array_values(array_diff($escopos, Array('deploy')));
}

/**
 * REQ-379: aviso de uma chave ativa. Ampla é a que publica, ou a que grava pela API e também exclui por IA.
 *
 * @return string Id da variável, ou vazio.
 */
function perfil_usuario_api_aviso($token,$vigentes){
	if(!empty($token['legado'])) return 'api-tokens-warning-legacy';

	return in_array('deploy', $vigentes, true) || !array_diff(Array('write','mcp:delete'), $vigentes) ? 'api-tokens-warning-broad' : '';
}

/**
 * Etiquetas de escopo da linha de um token. Legado ganha antes a etiqueta "chave antiga" com o
 * convite para trocar por um token com escopos (BL-074 fatia 1, item 4).
 *
 * @param array  $token        Item de `usuario_api_tokens_listar()`.
 * @param array  $escopos      Escopos a mostrar.
 * @param string $modeloChip   Bloco `escopo-chip` (`#rotulo#`, `#valor#`).
 * @param string $modeloLegado Bloco `escopo-legado`.
 * @return string HTML.
 */
function perfil_usuario_api_escopos_chips($token,$escopos,$modeloChip,$modeloLegado){
	if(!$escopos && empty($token['legado'])) return htmlspecialchars((string)perfil_usuario_seguranca_var('api-tokens-scope-none'));

	$html = empty($token['legado']) ? '' : $modeloLegado;
	foreach($escopos as $escopo){
		$chip = modelo_var_troca($modeloChip,'#rotulo#',htmlspecialchars(perfil_usuario_api_escopo_rotulo($escopo)));
		$chip = modelo_var_troca($chip,'#valor#',htmlspecialchars($escopo, ENT_QUOTES));
		$html .= $chip;
	}

	return $html;
}

function perfil_usuario_ajax_api_token_gerar(){
	global $_GESTOR;

	gestor_incluir_biblioteca('usuario');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;

	if(!$id_usuarios || !perfil_usuario_api_tokens_habilitado($usuario) || !usuario_api_tokens_disponivel()){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('api-tokens-not-allowed'));
		return;
	}

	$nome = isset($_REQUEST['nome']) ? trim((string)$_REQUEST['nome']) : '';

	if($nome === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('api-tokens-name-required'));
		return;
	}

	$dias = isset($_REQUEST['expiracao']) ? (int)$_REQUEST['expiracao'] : 0;
	$escopos = isset($_REQUEST['escopos']) ? (array)$_REQUEST['escopos'] : Array();

	// REQ-356: só o que a tela oferece a este perfil (sem `deploy` fora de C-AUTH-003), já com as
	// implicações. Nenhum escopo válido = pedido recusado, nunca um token "vazio".
	$escopos = array_values(array_intersect(usuario_api_escopos_normalizar($escopos), perfil_usuario_api_escopos_oferecidos($usuario)));

	if(!$escopos){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('api-tokens-scopes-required'));
		return;
	}

	// REQ-377: chave que vale sem o segundo fator só nasce de sessão com senha e aplicativo, em qualquer canal.
	if(!admin_credencial_permitida($id_usuarios)){
		http_response_code(403);
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'code' => 'SEGUNDO_FATOR_PENDENTE', 'message' => perfil_usuario_2fa_pendente_mensagem());
		return;
	}

	if(perfil_usuario_reautenticacao_recusar($_POST['reautenticacao_senha'] ?? null)) return;

	$resultado = usuario_api_token_gerar($id_usuarios,$nome,$escopos,($dias > 0 ? $dias : null));

	if(!$resultado){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('api-tokens-create-error'));
		return;
	}

	$validade = empty($resultado['expiracao'])
		? perfil_usuario_seguranca_var('api-tokens-valid-forever')
		: str_replace('#data#', interface_formatar_dado(Array('dado' => $resultado['expiracao'],'formato' => 'dataHora')), (string)perfil_usuario_seguranca_var('api-tokens-valid-until'));

	// O token em texto puro trafega UMA única vez, aqui. Não há endpoint que o recupere.
	header('Cache-Control: no-store');
	$_GESTOR['ajax-json'] = Array(
		'status' => 'success',
		'message' => perfil_usuario_seguranca_var('api-tokens-created-ok'),
		'token' => $resultado['token'],
		'prefixo' => $resultado['prefixo'],
		'escopos' => $resultado['escopos'] ?? $escopos,
		'validade' => $validade,
	);
}

function perfil_usuario_ajax_api_token_revogar(){
	global $_GESTOR;

	gestor_incluir_biblioteca('usuario');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	$id_token = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;

	if(!$id_usuarios || !$id_token || !usuario_api_token_revogar($id_token,$id_usuarios)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('api-tokens-revoke-error'));
		return;
	}

	$_GESTOR['ajax-json'] = Array('status' => 'success', 'message' => perfil_usuario_seguranca_var('api-tokens-revoked-ok'));
}

// ==== Sessões ativas (req-118) ====

/**
 * Revoga uma sessão específica do usuário autenticado.
 *
 * O `pubID` chega do cliente, então a remoção é sempre escopada ao usuário da sessão corrente
 * (`usuario_sessao_revogar` exige o `id_usuarios` no WHERE). Revogar o PRÓPRIO token é recusado
 * aqui: derrubaria o usuário no meio da operação, e para sair existe o `signout`.
 */
function perfil_usuario_ajax_sessoes_revogar(){
	global $_GESTOR;

	gestor_incluir_biblioteca('usuario');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	$pubID = isset($_REQUEST['pubID']) ? trim((string)$_REQUEST['pubID']) : '';
	$tokenAtual = isset($_GESTOR['usuario-token-id']) ? (string)$_GESTOR['usuario-token-id'] : '';

	if(!$id_usuarios || $pubID === '' || ($tokenAtual !== '' && hash_equals($tokenAtual,$pubID))){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('sessions-revoke-error'));
		return;
	}

	if(!usuario_sessao_revogar($pubID,$id_usuarios)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('sessions-revoke-error'));
		return;
	}

	$_GESTOR['ajax-json'] = Array('status' => 'success', 'message' => perfil_usuario_seguranca_var('sessions-revoked-ok'));
}

/**
 * Encerra todas as sessões do usuário autenticado, exceto a da requisição corrente.
 */
function perfil_usuario_ajax_sessoes_revogar_outras(){
	global $_GESTOR;

	gestor_incluir_biblioteca('usuario');

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	$tokenAtual = isset($_GESTOR['usuario-token-id']) ? (string)$_GESTOR['usuario-token-id'] : '';

	if(!$id_usuarios || !usuario_sessoes_revogar_outras($tokenAtual,$id_usuarios)){
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_seguranca_var('sessions-revoke-error'));
		return;
	}

	$_GESTOR['ajax-json'] = Array('status' => 'success', 'message' => perfil_usuario_seguranca_var('sessions-revoked-others-ok'));
}

// ==== REQ-364: foto de perfil (Dados Pessoais) e aba Personalizações

/** Quem acessa o módulo admin-arquivos escolhe a foto na biblioteca; os demais só enviam direto. */
function perfil_usuario_avatar_pode_galeria(){
	return (bool)gestor_permissao_modulo(false, 'admin-arquivos');
}

/** Estado público do avatar do usuário da sessão, no formato que o JS recebe. */
function perfil_usuario_avatar_resposta(){
	$usuario = gestor_usuario();
	$origem = (string)($usuario['avatar_origem'] ?? 'nenhum');
	return Array(
		'url' => $usuario['avatar_url'] ?? null,
		'origem' => $origem,
		'personalizada' => !empty($usuario['avatar']),
	);
}

function perfil_usuario_avatar_rotulo($origem){
	$ids = Array('arquivo' => 'avatar-origin-file', 'gravatar' => 'avatar-origin-gravatar');
	return perfil_usuario_seguranca_var($ids[$origem] ?? 'avatar-origin-none');
}

/** Bloco de foto de perfil da aba Dados Pessoais. */
function perfil_usuario_editar_avatar(){
	global $_GESTOR;

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;

	// A coluna chega pela migration, depois dos arquivos: sem ela o bloco não existe.
	if(!$id_usuarios || !gestor_usuario_avatar_coluna_existe()){
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- avatar < -->', '<!-- avatar > -->');
		return;
	}

	$avatar = perfil_usuario_avatar_resposta();

	if(perfil_usuario_avatar_pode_galeria()){
		foreach(Array('avatar-galeria', 'avatar-galeria-dialogo') as $bloco){
			$_GESTOR['pagina'] = str_replace(Array('<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->'), '', $_GESTOR['pagina']);
		}
	} else {
		// Cliente final nunca vê a biblioteca de arquivos do site.
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- avatar-galeria < -->', '<!-- avatar-galeria > -->');
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- avatar-galeria-dialogo < -->', '<!-- avatar-galeria-dialogo > -->');
	}

	$_GESTOR['pagina'] = str_replace(Array('<!-- avatar < -->', '<!-- avatar > -->'), '', $_GESTOR['pagina']);
	$_GESTOR['pagina'] = gestor_usuario_avatar_html_aplicar($_GESTOR['pagina'], 'avatar-img', $avatar);
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#avatar-origem#', htmlspecialchars($avatar['origem'], ENT_QUOTES, 'UTF-8'));
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#avatar-origem-rotulo#', htmlspecialchars((string)perfil_usuario_avatar_rotulo($avatar['origem']), ENT_QUOTES, 'UTF-8'));
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#avatar-remover-oculto#', $avatar['personalizada'] ? '' : 'hidden');
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#avatar-galeria-url#', htmlspecialchars($_GESTOR['url-raiz'].'admin-arquivos/?paginaIframe=sim', ENT_QUOTES, 'UTF-8'));
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#avatar-limite#', (string)usuario_avatar_upload_limite_bytes());
}

/** Preferências que este usuário pode ver/alterar (a allowlist da biblioteca, filtrada por permissão). */
function perfil_usuario_preferencias_permitidas(){
	$permitidas = Array('avatar_usar_gravatar', 'admin_content_width', 'ui_reduzir_animacoes', 'ui_escala_texto', 'ui_contraste_elevado');
	if(gestor_acesso('editar', 'admin-paginas')) $permitidas[] = 'editbar_ativa';
	if(gestor_permissao_modulo(false, 'dashboard')) $permitidas[] = 'dashboard_densidade';
	if(gestor_acesso('widgets-administrar', 'dashboard')){
		$permitidas[] = 'dashboard_widgets_primeiro';
		$permitidas[] = 'dashboard_widgets_modo';
	}
	if(aparencia_ativa()) $permitidas[] = USUARIO_APARENCIA_CHAVE;
	return $permitidas;
}

/**
 * REQ-373: bloco `<!-- pref-aparencia < --> … <!-- pref-aparencia > -->` da aba Personalizações. Fora
 * das condições de aparencia_pagina_estado() o bloco sai. Dentro dele, `#aparencia-atual#` e `#aparencia-padrao#`, e as células repetidas por tema
 * `pref-aparencia-opcao` (seletor) e `pref-aparencia-cartao` (miniatura), ambas opcionais, com `#aparencia-id#`,
 * `#aparencia-nome#`, `#aparencia-selecionada#` (`selected`), `#aparencia-marcada#` (`checked`) e `#aparencia-miniatura#`
 * (atributo `style` com as cores do tema de projeto; nada nos do Core).
 */
function perfil_usuario_editar_aparencia($id_usuarios){
	global $_GESTOR;

	$bloco = 'pref-aparencia';
	if(strpos($_GESTOR['pagina'], '<!-- '.$bloco.' < -->') === false) return;
	$estado = aparencia_pagina_estado($id_usuarios);
	if($estado === null){
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->');
		return;
	}

	foreach(Array('pref-aparencia-opcao', 'pref-aparencia-cartao') as $celula){
		if(strpos($_GESTOR['pagina'], '<!-- '.$celula.' < -->') === false) continue;
		$modelo = perfil_usuario_bloco($_GESTOR['pagina'], $celula);
		$itens = Array();
		foreach($estado['opcoes'] as $opcao){
			$emUso = $opcao['id'] === $estado['atual'];
			$itens[] = strtr($modelo, Array(
				'#aparencia-id#' => htmlspecialchars($opcao['id'], ENT_QUOTES, 'UTF-8'),
				'#aparencia-miniatura#' => ($miniatura = aparencia_miniatura_estilo($opcao['id'])) === '' ? '' : ' style="'.$miniatura.'"',
				'#aparencia-nome#' => htmlspecialchars($opcao['nome'], ENT_QUOTES, 'UTF-8'),
				'#aparencia-selecionada#' => $emUso ? 'selected' : '',
				'#aparencia-marcada#' => $emUso ? 'checked' : '',
			));
		}
		$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- '.$celula.' < -->', '<!-- '.$celula.' > -->', implode('', $itens));
	}
	$_GESTOR['pagina'] = str_replace(Array('<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->'), '', $_GESTOR['pagina']);
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#aparencia-atual#', htmlspecialchars($estado['atual'], ENT_QUOTES, 'UTF-8'));
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#aparencia-padrao#', htmlspecialchars($estado['padrao'], ENT_QUOTES, 'UTF-8'));
}

/** Aba Personalizações: valores atuais, blocos por permissão e idiomas ativos. */
function perfil_usuario_editar_personalizacoes(){
	global $_GESTOR;

	$usuario = gestor_usuario();
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;

	if(!$id_usuarios || !usuario_preferencias_disponivel()){
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- aba-personalizacoes < -->', '<!-- aba-personalizacoes > -->');
		$_GESTOR['pagina'] = modelo_tag_del($_GESTOR['pagina'], '<!-- personalizacoes < -->', '<!-- personalizacoes > -->');
		return;
	}

	$permitidas = perfil_usuario_preferencias_permitidas();
	$blocos = Array(
		'pref-editbar' => in_array('editbar_ativa', $permitidas, true),
		'pref-dashboard' => in_array('dashboard_densidade', $permitidas, true),
		'pref-widgets' => in_array('dashboard_widgets_modo', $permitidas, true),
	);
	foreach($blocos as $bloco => $mostrar){
		$_GESTOR['pagina'] = $mostrar
			? str_replace(Array('<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->'), '', $_GESTOR['pagina'])
			: modelo_tag_del($_GESTOR['pagina'], '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->');
	}
	foreach(Array('aba-personalizacoes', 'personalizacoes') as $bloco){
		$_GESTOR['pagina'] = str_replace(Array('<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->'), '', $_GESTOR['pagina']);
	}

	// `#chk-<chave>#` nas chavinhas e `#sel-<chave>-<valor>#` nas opções dos seletores.
	foreach(usuario_preferencias_catalogo() as $chave => $definicao){
		if(isset($definicao['opcoes'])) continue; // valores de catálogo próprio: bloco `pref-aparencia`
		$atual = usuario_preferencia_obter($chave, null, $id_usuarios);
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#chk-'.$chave.'#', $atual === '1' ? 'checked' : '');
		foreach($definicao['valores'] as $valor){
			$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#sel-'.$chave.'-'.$valor.'#', $atual === $valor ? 'selected' : '');
		}
	}

	// O bloco depende do layout, que só entra na página depois do módulo: gestor_pagina_aparencia() o resolve.
	$_GESTOR['aparencia-apos-layout'][] = function() use ($id_usuarios){ perfil_usuario_editar_aparencia($id_usuarios); };

	// Idioma: os ativos no .env (LANGUAGES), como na Topbar; a troca navega para a mesma página no idioma.
	$modelo = perfil_usuario_bloco($_GESTOR['pagina'], 'pref-idioma');
	$idiomas = Array();
	$linguagens = isset($_GESTOR['languages']) && is_array($_GESTOR['languages']) ? $_GESTOR['languages'] : Array($_GESTOR['linguagem-codigo']);
	foreach($linguagens as $codigo){
		$codigo = (string)$codigo;
		if(!preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/D', $codigo)) continue;
		$rotulo = idiomas_rotulo($codigo, function($id){ return gestor_variaveis(Array('id' => $id)); });
		$idiomas[] = strtr($modelo, Array(
			'#idioma-codigo#' => $codigo,
			'#idioma-selecionado#' => $codigo === $_GESTOR['linguagem-codigo'] ? 'selected' : '',
			'#idioma-rotulo#' => htmlspecialchars((string)$rotulo, ENT_QUOTES, 'UTF-8'),
		));
	}
	$_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- pref-idioma < -->', '<!-- pref-idioma > -->', implode('', $idiomas));
	$_GESTOR['pagina'] = str_replace(Array('<!-- pref-idioma < -->', '<!-- pref-idioma > -->'), '', $_GESTOR['pagina']);
}

/**
 * Dependências externas dos endpoints de avatar/preferências (sessão, permissões, banco, hooks, disco).
 * Em produção chama a implementação padrão; sob `CONN2FLOW_TESTING` os testes de comportamento podem
 * trocar cada uma por um dublê em `$_GESTOR['perfil-usuario-ambiente'][<nome>]` (nunca banco de dev).
 */
function perfil_usuario_ambiente($nome, ...$args){
	global $_GESTOR;
	if(defined('CONN2FLOW_TESTING') && isset($_GESTOR['perfil-usuario-ambiente'][$nome]) && is_callable($_GESTOR['perfil-usuario-ambiente'][$nome])){
		return call_user_func_array($_GESTOR['perfil-usuario-ambiente'][$nome], $args);
	}
	switch($nome){
		case 'usuario': return gestor_usuario();
		case 'texto': return perfil_usuario_seguranca_var($args[0]);
		case 'coluna-avatar': return gestor_usuario_avatar_coluna_existe();
		case 'pode-galeria': return perfil_usuario_avatar_pode_galeria();
		case 'preferencias-permitidas': return perfil_usuario_preferencias_permitidas();
		case 'escopo': return function_exists('hook_apply_filters') ? hook_apply_filters('admin-arquivos', 'escopo', '') : '';
		case 'arquivo-enviado': return is_uploaded_file((string)$args[0]);
		case 'avatar-ler':
			$linha = banco_select_name('avatar', 'usuarios', "WHERE id_usuarios='".(int)$args[0]."'");
			return $linha ? ($linha[0]['avatar'] ?? null) : null;
		case 'avatar-gravar':
			$valor = $args[1] === null ? 'avatar=NULL' : "avatar='".banco_escape_field($args[1])."'";
			return banco_update($valor, 'usuarios', "WHERE id_usuarios='".(int)$args[0]."'") !== false;
		case 'avatar-outros-usam':
			// Quantos OUTROS usuários apontam para o mesmo arquivo (cópia de caminho entre contas).
			$linha = banco_select_name('COUNT(*) AS total', 'usuarios', "WHERE avatar='".banco_escape_field($args[0])."' AND id_usuarios<>'".(int)$args[1]."'");
			return $linha ? (int)($linha[0]['total'] ?? 0) : 1;
		case 'preferencia-salvar': return usuario_preferencia_salvar($args[0], $args[1], $args[2]);
		case 'avatar-resposta': return perfil_usuario_avatar_resposta();
	}
	return null;
}

function perfil_usuario_ajax_erro($variavel, $codigo = 400){
	global $_GESTOR;
	http_response_code($codigo);
	$_GESTOR['ajax-json'] = Array('status' => 'error', 'message' => perfil_usuario_ambiente('texto', $variavel), 'codigo' => (int)$codigo);
}

/**
 * Grava `usuarios.avatar` do usuário da sessão e apaga a foto enviada antes, só quando é do próprio
 * usuário (pasta dedicada, prefixo `u<id>-` compatível e nenhum outro registro apontando para ela).
 */
function perfil_usuario_avatar_gravar($id_usuarios, $caminho){
	global $_GESTOR;

	$anterior = perfil_usuario_ambiente('avatar-ler', (int)$id_usuarios);
	if(!perfil_usuario_ambiente('avatar-gravar', (int)$id_usuarios, $caminho)) return false;

	if($anterior !== $caminho && usuario_avatar_arquivo_apagavel($anterior, (int)$id_usuarios, function($arquivo, $id){
		return perfil_usuario_ambiente('avatar-outros-usam', $arquivo, $id);
	})){
		$arquivo = rtrim(str_replace('\\', '/', (string)($_GESTOR['contents-path'] ?? '')), '/').'/'.$anterior;
		if(is_file($arquivo)) @unlink($arquivo);
	}

	gestor_usuario_avatar_atualizar($caminho, true);
	return true;
}

/** Contexto comum dos endpoints de avatar: id da SESSÃO, coluna disponível e pasta de conteúdo (Demo não tem). */
function perfil_usuario_avatar_contexto(){
	global $_GESTOR;
	$usuario = perfil_usuario_ambiente('usuario');
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	if(!$id_usuarios){ perfil_usuario_ajax_erro('avatar-error', 401); return 0; }
	if(!perfil_usuario_ambiente('coluna-avatar')){ perfil_usuario_ajax_erro('avatar-error-unavailable', 503); return 0; }
	if(trim((string)($_GESTOR['contents-path'] ?? '')) === ''){ perfil_usuario_ajax_erro('avatar-error-unavailable', 503); return 0; }
	return $id_usuarios;
}

function perfil_usuario_avatar_sucesso($variavel){
	global $_GESTOR;
	$_GESTOR['ajax-json'] = Array('status' => 'success', 'message' => perfil_usuario_ambiente('texto', $variavel), 'avatar' => perfil_usuario_ambiente('avatar-resposta'));
}

/**
 * Valida o caminho escolhido na biblioteca: seguro (sem traversal/protocolo), fora da pasta de envios
 * diretos (`avatares/`, onde estão as fotos de outros usuários), dentro do escopo de arquivos do
 * usuário (filtro `admin-arquivos`/`escopo`, o mesmo do gerenciador), existente e com conteúdo real
 * de imagem raster.
 *
 * @param string|null $escopo Escopo já resolvido; null consulta o filtro.
 * @param string|null $erro   Variável da mensagem de recusa: `avatar-error-invalid-path` (caminho
 *                            inseguro, pasta de envios ou fora do escopo) ou `avatar-error-not-image`.
 * @return string|null Caminho relativo a contents/ ou null.
 */
function perfil_usuario_avatar_caminho_galeria($pedido, $contentsPath, $escopo = null, &$erro = null){
	$erro = 'avatar-error-invalid-path';
	if(!is_string($pedido)) return null;
	$caminho = gestor_usuario_avatar_caminho_seguro(ltrim(trim($pedido), '/'));
	if($caminho === null) return null;

	$primeiro = strtolower(explode('/', $caminho, 2)[0]);
	if($primeiro === strtolower(usuario_avatar_pasta())) return null;

	if($escopo === null) $escopo = perfil_usuario_ambiente('escopo');
	if(!is_string($escopo)) return null;
	$escopo = trim(str_replace('\\', '/', $escopo), '/');
	if(strpos($escopo, '..') !== false || strpos($escopo, "\0") !== false) return null;
	if($escopo !== '' && strncmp($caminho, $escopo.'/', strlen($escopo) + 1) !== 0) return null;

	$erro = 'avatar-error-not-image';
	$arquivo = rtrim(str_replace('\\', '/', (string)$contentsPath), '/').'/'.$caminho;
	if(!is_file($arquivo)) return null;
	if(class_exists('finfo')){
		$mime = (string)@(new \finfo(FILEINFO_MIME_TYPE))->file($arquivo);
		if(!in_array($mime, Array('image/jpeg', 'image/png', 'image/webp', 'image/gif'), true)) return null;
	}
	$erro = null;
	return $caminho;
}

function perfil_usuario_ajax_avatar_galeria(){
	global $_GESTOR;
	$id_usuarios = perfil_usuario_avatar_contexto();
	if(!$id_usuarios) return;
	if(!perfil_usuario_ambiente('pode-galeria')){ perfil_usuario_ajax_erro('avatar-error', 403); return; }

	$erro = null;
	$caminho = perfil_usuario_avatar_caminho_galeria($_POST['caminho'] ?? null, $_GESTOR['contents-path'], null, $erro);
	if($caminho === null){ perfil_usuario_ajax_erro($erro ?: 'avatar-error-invalid-path'); return; }

	if(!perfil_usuario_avatar_gravar($id_usuarios, $caminho)){ perfil_usuario_ajax_erro('avatar-error', 500); return; }
	perfil_usuario_avatar_sucesso('avatar-saved');
}

function perfil_usuario_ajax_avatar_upload(){
	global $_GESTOR;
	$id_usuarios = perfil_usuario_avatar_contexto();
	if(!$id_usuarios) return;

	$arquivo = $_FILES['avatar'] ?? null;
	if(!is_array($arquivo) || is_array($arquivo['tmp_name'] ?? null)){ perfil_usuario_ajax_erro('avatar-error-type'); return; }
	$codigo = (int)($arquivo['error'] ?? UPLOAD_ERR_NO_FILE);
	if($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE){ perfil_usuario_ajax_erro('avatar-error-size'); return; }
	if($codigo !== UPLOAD_ERR_OK || !perfil_usuario_ambiente('arquivo-enviado', (string)($arquivo['tmp_name'] ?? ''))){ perfil_usuario_ajax_erro('avatar-error-type'); return; }

	$pasta = rtrim(str_replace('\\', '/', $_GESTOR['contents-path']), '/').'/'.usuario_avatar_pasta();
	$erro = null;
	$nome = usuario_avatar_upload_processar((string)$arquivo['tmp_name'], $pasta, $erro, $id_usuarios);
	if($nome === false){
		$mapa = Array('tamanho' => 'avatar-error-size', 'dimensoes' => 'avatar-error-dimensions', 'tipo' => 'avatar-error-type');
		perfil_usuario_ajax_erro($mapa[$erro] ?? 'avatar-error', isset($mapa[$erro]) ? 400 : 500);
		return;
	}

	$caminho = usuario_avatar_pasta().'/'.$nome;
	if(!perfil_usuario_avatar_gravar($id_usuarios, $caminho)){
		@unlink($pasta.'/'.$nome);
		perfil_usuario_ajax_erro('avatar-error', 500);
		return;
	}
	perfil_usuario_avatar_sucesso('avatar-saved');
}

function perfil_usuario_ajax_avatar_remover(){
	$id_usuarios = perfil_usuario_avatar_contexto();
	if(!$id_usuarios) return;
	if(!perfil_usuario_avatar_gravar($id_usuarios, null)){ perfil_usuario_ajax_erro('avatar-error', 500); return; }
	perfil_usuario_avatar_sucesso('avatar-removed');
}

/** Grava UMA preferência da allowlist, para o usuário da sessão, se o perfil dele puder vê-la. */
function perfil_usuario_ajax_preferencia_salvar(){
	global $_GESTOR;
	$usuario = perfil_usuario_ambiente('usuario');
	$id_usuarios = isset($usuario['id_usuarios']) ? (int)$usuario['id_usuarios'] : 0;
	if(!$id_usuarios){ perfil_usuario_ajax_erro('prefs-error', 401); return; }

	$chave = isset($_POST['chave']) && is_string($_POST['chave']) ? $_POST['chave'] : '';
	$pedido = usuario_preferencia_salvar_pedido($chave, $_POST['valor'] ?? null, $id_usuarios,
		(array)perfil_usuario_ambiente('preferencias-permitidas'),
		function($chave, $valor, $id){ return perfil_usuario_ambiente('preferencia-salvar', $chave, $valor, $id); });
	if($pedido['codigo'] !== 200){
		perfil_usuario_ajax_erro($pedido['codigo'] === 403 ? 'prefs-not-allowed' : 'prefs-error', $pedido['codigo']);
		return;
	}
	$valor = $pedido['valor'];

	$resposta = Array('status' => 'success', 'message' => perfil_usuario_ambiente('texto', 'prefs-saved'), 'chave' => $chave, 'valor' => $valor);
	if($chave === 'avatar_usar_gravatar'){
		gestor_usuario_avatar_atualizar($_GESTOR['usuario']['avatar'] ?? null, true);
		$resposta['avatar'] = perfil_usuario_ambiente('avatar-resposta');
	}
	$_GESTOR['ajax-json'] = $resposta;
}

// ==== Start

function perfil_usuario_start(){
	global $_GESTOR;
	
	gestor_incluir_bibliotecas();
	
	if($_GESTOR['ajax']){
		interface_ajax_iniciar();

		// REQ-353 C-CSRF-002: ponto único de checagem de método.
		if(perfil_usuario_ajax_metodo_recusar($_SERVER['REQUEST_METHOD'] ?? 'GET')){
			http_response_code(405);
			header('Allow: POST');
			$_GESTOR['ajax-json'] = Array(
				'status' => 'error',
				'message' => str_replace('#metodos#', 'POST', (string)gestor_variaveis(Array('id' => 'api-crud-metodo-nao-permitido'))),
			);
			interface_ajax_finalizar();
			return;
		}

		// REQ-377: sessão de administrador sem senha e aplicativo provados.
		if(perfil_usuario_sessao_limitada_recusar((string)$_GESTOR['ajax-opcao'])){
			interface_ajax_finalizar();
			return;
		}

		switch($_GESTOR['ajax-opcao']){
			//case 'opcao': perfil_usuario_ajax_opcao(); break;
			case 'seguranca-2fa-email-enviar': perfil_usuario_ajax_seguranca_2fa_email_enviar(); break;
			case 'seguranca-2fa-ativar': perfil_usuario_ajax_seguranca_2fa_ativar(); break;
			case 'seguranca-2fa-desativar': perfil_usuario_ajax_seguranca_2fa_desativar(); break;
			case 'seguranca-2fa-trocar': perfil_usuario_ajax_seguranca_2fa_trocar(); break;
			case 'seguranca-2fa-codigos': perfil_usuario_ajax_seguranca_2fa_codigos(); break;
			case 'seguranca-social-vincular': perfil_usuario_ajax_seguranca_social_vincular(); break;
			case 'seguranca-social-desvincular': perfil_usuario_ajax_seguranca_social_desvincular(); break;
			case 'sessoes-revogar': perfil_usuario_ajax_sessoes_revogar(); break;
			case 'sessoes-revogar-outras': perfil_usuario_ajax_sessoes_revogar_outras(); break;
			case 'api-token-gerar': perfil_usuario_ajax_api_token_gerar(); break;
			case 'api-token-revogar': perfil_usuario_ajax_api_token_revogar(); break;
			case 'excluir-conta': perfil_usuario_ajax_excluir_conta(); break;
			// REQ-364
			case 'avatar-galeria': perfil_usuario_ajax_avatar_galeria(); break;
			case 'avatar-upload': perfil_usuario_ajax_avatar_upload(); break;
			case 'avatar-remover': perfil_usuario_ajax_avatar_remover(); break;
			case 'preferencia-salvar': perfil_usuario_ajax_preferencia_salvar(); break;
			// REQ-384
			case 'passkey-cadastro-opcoes': perfil_usuario_ajax_passkey_cadastro_opcoes(); break;
			case 'passkey-cadastro-salvar': perfil_usuario_ajax_passkey_cadastro_salvar(); break;
			case 'passkey-revogar': perfil_usuario_ajax_passkey_revogar(); break;
		}
		
		interface_ajax_finalizar();
	} else {
		perfil_usuario_interfaces_padroes();
		
		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			// REQ-375: segunda guarda, para página gravada com outro caminho. O caminho original responde em gestor.php.
			case 'oauth-authenticate':
			case 'oauth-authenticate-2fa':
				require_once $_GESTOR['bibliotecas-path'].'oauth-canais.php';
				oauth_encerrado_responder((string)$_GESTOR['linguagem-codigo']);
			break;
			case 'signin': perfil_usuario_signin(); break;
			case 'signin-2fa': perfil_usuario_signin_2fa(); break;
			case 'social-login': perfil_usuario_social_login(); break;
			case 'oauth-callback': perfil_usuario_oauth_callback(); break;
			case 'signup': perfil_usuario_signup(); break;
			case 'cadastro-convite': perfil_usuario_cadastro_convite(); break;
			case 'editar': perfil_usuario_editar(); break;
			case 'forgot-password': perfil_usuario_forgot_password(); break;
			case 'forgot-password-confirmation': perfil_usuario_forgot_password_confirmation(); break;
			case 'redefine-password': perfil_usuario_redefine_password(); break;
			case 'redefine-password-confirmation': perfil_usuario_redefine_password_confirmation(); break;
			case 'signout': perfil_usuario_signout(); break;
			case 'area-restrita': perfil_usuario_area_restrita(); break;
			case 'validar-usuario': perfil_usuario_validar_usuario(); break;
			case 'confirmacao-email': perfil_usuario_confirmacao_email(); break;
			case 'exclusao-de-dados': perfil_usuario_exclusao_de_dados(); break;
		}

		// REQ-374: cadastro público fechado oculta links de cadastro em todas as telas de autenticação/recuperação.
		if(in_array($_GESTOR['opcao'], Array('signin', 'forgot-password', 'forgot-password-confirmation', 'redefine-password', 'redefine-password-confirmation'), true)
			&& !cadastro_publico_permitido('nativo', Array('canal' => 'signin-link'))){
			$_GESTOR['pagina'] = perfil_usuario_signup_links_remover($_GESTOR['pagina']);
		}
		
		interface_finalizar();
	}
}

// REQ-384: `perfil-usuario.ajax.public.php` usa as funções da entrada sem iniciar o módulo.
if(!defined('CONN2FLOW_DISABLE_MODULE_START') && empty($_GESTOR['perfil-usuario-sem-inicio'])) perfil_usuario_start();

?>

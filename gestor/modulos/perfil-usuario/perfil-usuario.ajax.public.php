<?php

// AJAX das páginas públicas do módulo. O roteador carrega este arquivo, e não `perfil-usuario.php`,
// quando a página do pedido não exige login.

global $_GESTOR;

$_GESTOR['modulo-id']							=	'perfil-usuario';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/perfil-usuario.json'), true);

/**
 * REQ-385: troca o segredo do link de convite pelo contexto de sessão. Não autentica nem consome o convite.
 *
 * Link inválido, trocado, revogado ou vencido recebe a mesma resposta. O token tem 256 bits: o teto por IP
 * (`signup-convite-troca`) poupa banco e log, não protege contra adivinhação. Por isso um link bom passa
 * mesmo com o teto atingido, senão um grupo atrás do mesmo IP ficaria preso por ter usado o link antigo.
 */
function perfil_usuario_ajax_publico_convite_trocar(){
	global $_GESTOR;

	header('Cache-Control: no-store');
	header('Referrer-Policy: no-referrer');
	header('X-Robots-Tag: noindex, nofollow');

	$recusar = static function($http, $code, $mensagem = 'signup-invite-invalid-message') use (&$_GESTOR){
		http_response_code($http);
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'code' => $code,
			'message' => (string)gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $mensagem)),
		);
	};

	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){
		header('Allow: POST');
		$recusar(405, 'METHOD_NOT_ALLOWED');
		return;
	}

	gestor_incluir_biblioteca(Array('seguranca', 'autenticacao'));

	if(!gestor_csrf_validar(seguranca_csrf_token_requisicao())){
		// Marca lida pelo `global.js`, que renova o token e repete o pedido uma vez.
		header('X-Gestor-Csrf-Error: '.SEGURANCA_CSRF_ERRO_CODIGO);
		$recusar(403, SEGURANCA_CSRF_ERRO_CODIGO);
		return;
	}

	// Mesma regra da página: com uma conta conectada o convite não abre.
	if(gestor_permissao_token()){
		$recusar(409, 'CONVITE_CONECTADO', 'signup-invite-connected-message');
		return;
	}

	$contexto = cadastro_convite_trocar($_POST['convite'] ?? null);

	if($contexto !== null){
		gestor_sessao_variavel(CADASTRO_CONVITE_SESSAO, $contexto);
		autenticacao_acesso_confirmar(Array('tipo' => 'signup-convite-troca'));
		$_GESTOR['ajax-json'] = Array('status' => 'Ok');
		return;
	}

	if(!autenticacao_acesso_verificar(Array('tipo' => 'signup-convite-troca'))['permitido']){
		$recusar(429, 'CONVITE_INVALIDO');
		return;
	}

	autenticacao_acesso_cadastrar(Array('tipo' => 'signup-convite-troca'));
	cadastro_convite_auditar('recusado', Array('motivo' => 'link'));
	$recusar(403, 'CONVITE_INVALIDO');
}

/**
 * REQ-384: entrada com chave de acesso (`passkey-login-opcoes` e `passkey-login-verificar`).
 *
 * Toda recusa tem a mesma resposta, exista ou não a conta. Vale o limite de tentativas por IP da entrada por senha; desafio
 * vencido ou já usado não conta como tentativa.
 */
function perfil_usuario_ajax_publico_passkey_login($opcao){
	global $_GESTOR;

	header('Cache-Control: no-store');

	$recusar = static function($http, $code) use (&$_GESTOR){
		http_response_code($http);
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'code' => $code,
			'message' => (string)gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'login-passkey-error')),
		);
	};

	gestor_incluir_biblioteca(Array('seguranca', 'autenticacao', 'passkeys'));

	if(!passkeys_ligado()){ $recusar(404, 'PASSKEY_DESLIGADA'); return; }
	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){
		header('Allow: POST');
		$recusar(405, 'METHOD_NOT_ALLOWED');
		return;
	}
	if(!gestor_csrf_validar(seguranca_csrf_token_requisicao())){
		header('X-Gestor-Csrf-Error: '.SEGURANCA_CSRF_ERRO_CODIGO);
		$recusar(403, SEGURANCA_CSRF_ERRO_CODIGO);
		return;
	}
	if(!passkeys_disponivel() || !autenticacao_acesso_verificar(Array('tipo' => 'login'))['permitido']){ $recusar(403, 'PASSKEY_RECUSADA'); return; }

	if($opcao === 'passkey-login-opcoes'){
		$_GESTOR['ajax-json'] = Array('status' => 'success', 'opcoes' => passkeys_login_opcoes());
		return;
	}

	$resultado = passkeys_login_concluir($_POST['credencial'] ?? null);
	if($resultado['ok']){
		// As funções da entrada são do módulo, que aqui não pode iniciar.
		$_GESTOR['perfil-usuario-sem-inicio'] = true;
		require_once __DIR__ . '/perfil-usuario.php';
		gestor_incluir_bibliotecas();

		$destino = perfil_usuario_passkey_entrar($resultado['conta'], isset($_POST['permanecer-logado']));
		if($destino !== ''){
			$_GESTOR['ajax-json'] = Array('status' => 'success', 'redirect' => $destino);
			return;
		}
	} else if($resultado['code'] !== 'DESAFIO'){
		autenticacao_acesso_falha(Array('tipo' => 'login'));
	}

	require_once $_GESTOR['bibliotecas-path'].'autoridade-administrativa.php';
	autoridade_auditar('passkey', Array('evento' => 'entrada-recusada', 'motivo' => $resultado['ok'] ? 'sessao' : strtolower($resultado['code'])));
	$recusar(403, 'PASSKEY_RECUSADA');
}

if($_GESTOR['ajax'] && $_GESTOR['ajax-opcao'] === 'convite-trocar') perfil_usuario_ajax_publico_convite_trocar();
if($_GESTOR['ajax'] && in_array($_GESTOR['ajax-opcao'], Array('passkey-login-opcoes', 'passkey-login-verificar'), true)) perfil_usuario_ajax_publico_passkey_login($_GESTOR['ajax-opcao']);

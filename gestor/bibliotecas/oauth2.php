<?php
/**
 * Biblioteca OAuth 2.0
 *
 * Implementa servidor OAuth 2.0 para integração com aplicações externas.
 * Permite que sistemas externos acessem recursos do Conn2Flow via tokens OAuth 2.0.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 * @version 1.0.0
 */

global $_GESTOR;

// REQ-375: canal do token e regra de renovação.
require_once __DIR__ . '/oauth-canais.php';

$_GESTOR['biblioteca-oauth2'] = Array(
    'versao' => '1.1.0',
);

/**
 * Calcula os IDs que devem ser revogados antes de inserir um novo access token.
 * Mantém no máximo $maximo tokens pelo critério FIFO (data e ID como desempate).
 */
function oauth2_fifo_ids_para_revogar($tokens, $maximo){
    $maximo = max(1, (int)$maximo);
    $tokens = array_values(array_filter((array)$tokens, static function ($token) {
        return !isset($token['tipo']) || $token['tipo'] === 'access';
    }));

    usort($tokens, static function ($a, $b) {
        $dataA = strtotime((string)($a['data_criacao'] ?? '1970-01-01 00:00:00')) ?: 0;
        $dataB = strtotime((string)($b['data_criacao'] ?? '1970-01-01 00:00:00')) ?: 0;
        if($dataA === $dataB) return (int)($a['id_oauth2_tokens'] ?? 0) <=> (int)($b['id_oauth2_tokens'] ?? 0);
        return $dataA <=> $dataB;
    });

    $quantidade = max(0, count($tokens) - $maximo + 1);
    return array_map(static function ($token) {
        return (int)$token['id_oauth2_tokens'];
    }, array_slice($tokens, 0, $quantidade));
}

/**
 * Gera tokens OAuth 2.0 usando credenciais de usuário do sistema.
 *
 * Recebe id_usuarios já validado e gera access_token e refresh_token.
 * Baseado no fluxo Client Credentials, mas usando credenciais de usuário como client_id/secret.
 *
 * @param array $params Parâmetros da função
 * @param int $params['id_usuarios'] ID do usuário (obrigatório)
 * @param string $params['grant_type'] Tipo de grant (obrigatório, deve ser 'client_credentials')
 * @param string $params['scope'] Escopo opcional (padrão: 'read')
 * @param string $params['url_redirect'] URL para redirecionamento após autenticação (opcional)
 * @param string $params['oauth_canal'] Canal do EMISSOR (`OAUTH_CANAL_*`), nunca um valor do cliente; omitido = legado, que não emite
 * @param bool $params['segundo_fator'] true quando o EMISSOR conferiu o segundo fator (REQ-406), nunca um valor do cliente
 *
 * @return array|false Array com tokens ou false em erro
 */
function oauth2_gerar_token_client_credentials($params = false){
    global $_GESTOR;
    global $_CONFIG;

    // ===== Extrair parâmetros

    if($params)foreach($params as $var => $val)$$var = $val;

    // ===== Validar parâmetros obrigatórios

    if(!isset($id_usuarios) || !isset($grant_type)){
        return false;
    }

    // ===== Validar grant_type

    if($grant_type !== 'client_credentials'){
        return false;
    }

    // ===== REQ-375: canal fixado pelo emissor; o OAuth antigo não emite mais

    $oauth_canal = oauth_canal_normalizar($oauth_canal ?? null);

    if(!oauth_canal_ativo($oauth_canal)){
        return false;
    }

    // ===== REQ-297: sub-usuário bloqueado pela hierarquia não recebe nem renova tokens

    gestor_incluir_biblioteca('usuario');

    if(usuario_hierarquia_bloqueado((int)$id_usuarios)){
        return false;
    }

    // ===== REQ-406: conta inativa não recebe tokens, e a sessão do app só nasce com o segundo fator que a conta exige

    $segundo_fator = ($segundo_fator ?? false) === true;

    if(!gestor_conta_ativa($id_usuarios) || oauth2_segundo_fator_pendente((int)$id_usuarios, $oauth_canal, $segundo_fator)){
        return false;
    }

    // ===== Limpar expirados e aplicar rotação FIFO de access tokens ativos
    $max_tokens = isset($_CONFIG['oauth2']['maximo-tokens-usuario']) ? $_CONFIG['oauth2']['maximo-tokens-usuario'] : 5;
    oauth2_limpar_tokens_expirados();

    $tokens_ativos = banco_select_name(
        banco_campos_virgulas(Array('id_oauth2_tokens', 'data_criacao', 'tipo')),
        "oauth2_tokens",
        "WHERE id_usuarios='" . (int)$id_usuarios . "' AND tipo='access' AND expiration > " . time()
        . " ORDER BY data_criacao ASC, id_oauth2_tokens ASC"
    );

    foreach(oauth2_fifo_ids_para_revogar($tokens_ativos ?: Array(), $max_tokens) as $idRevogar){
        banco_delete('oauth2_tokens', "WHERE id_oauth2_tokens='".(int)$idRevogar."'");
    }

    // ===== Gerar tokens usando JWT

    $token_expiration = isset($_CONFIG['oauth2']['token-expiration']) ? $_CONFIG['oauth2']['token-expiration'] : 3600;
    $refresh_expiration = isset($_CONFIG['oauth2']['refresh-token-expiration']) ? $_CONFIG['oauth2']['refresh-token-expiration'] : 2592000;

    $access_token_expiration = time() + $token_expiration;
    $refresh_token_expiration = time() + $refresh_expiration;

    // ===== Abrir chave privada e a senha da chave
	
	$keyPrivatePath = $_GESTOR['openssl-path'] . 'privada.key';
	
	$fp = fopen($keyPrivatePath,"r");
	$chavePrivada = fread($fp,8192);
	fclose($fp);
	
	$chavePrivadaSenha = $_CONFIG['openssl-password'];

    // ===== Gerar pubID único para access_token

    gestor_incluir_biblioteca('seguranca');
    $pubID = seguranca_token_aleatorio(32);

    // ===== Gerar pubIDValidation para access_token (hash HMAC)

    $pubIDValidation = hash_hmac($_CONFIG['usuario-hash-algo'], $pubID, $_CONFIG['usuario-hash-password']);

    // ===== Payload do access_token

    $access_payload = Array(
        'iss' => $_SERVER['HTTP_HOST'],
        'sub' => $id_usuarios,
        'pubID' => $pubID,
        'exp' => $access_token_expiration,
        'iat' => time(),
        'scope' => isset($scope) ? $scope : 'read',
        'oauth_canal' => $oauth_canal,
        'token_type' => 'access'
    );

    // A marca acompanha o par e é relida na renovação (REQ-406)
    if($segundo_fator){
        $access_payload['segundo_fator'] = true;
    }

    // ===== Gerar access_token com chave privada

    $access_token = autenticacao_gerar_jwt_chave_privada(Array(
        'host' => $_SERVER['HTTP_HOST'],
        'expiration' => $access_token_expiration,
        'pubID' => $pubID,
        'chavePrivada' => $chavePrivada,
        'chavePrivadaSenha' => $chavePrivadaSenha,
        'payload' => $access_payload
    ));

    if(!$access_token){
        return false;
    }

    // ===== Gerar pubID único para refresh_token

    $refresh_pubID = seguranca_token_aleatorio(32);

    // ===== Gerar pubIDValidation para refresh_token (hash HMAC)

    $refresh_pubIDValidation = hash_hmac($_CONFIG['usuario-hash-algo'], $refresh_pubID, $_CONFIG['usuario-hash-password']);

    // ===== Payload do refresh_token

    $refresh_payload = Array(
        'iss' => $_SERVER['HTTP_HOST'],
        'sub' => $id_usuarios,
        'pubID' => $refresh_pubID,
        'exp' => $refresh_token_expiration,
        'iat' => time(),
        'token_type' => 'refresh',
        'oauth_canal' => $oauth_canal,
        'scope' => isset($scope) ? $scope : 'read'
    );

    if($segundo_fator){
        $refresh_payload['segundo_fator'] = true;
    }

    // ===== Gerar refresh_token

    $refresh_token = autenticacao_gerar_jwt_chave_privada(Array(
        'host' => $_SERVER['HTTP_HOST'],
        'expiration' => $refresh_token_expiration,
        'pubID' => $refresh_pubID,
        'chavePrivada' => $chavePrivada,
        'chavePrivadaSenha' => $chavePrivadaSenha,
        'payload' => $refresh_payload
    ));

    if(!$refresh_token){
        return false;
    }

    // ===== Obtém IP do usuário para auditoria

    gestor_incluir_biblioteca('ip');
    
    $ip = ip_get();

    // ===== Armazenar tokens na tabela oauth2_tokens

    $user_agent = banco_escape_field($_SERVER['HTTP_USER_AGENT'] ?? '');

    // ===== Inserir access_token

    banco_insert_name_campo('id_usuarios', $id_usuarios);
    banco_insert_name_campo('pubID', $pubID);
    banco_insert_name_campo('pubIDValidation', $pubIDValidation);
    banco_insert_name_campo('expiration', $access_token_expiration);
    banco_insert_name_campo('ip', $ip);
    banco_insert_name_campo('user_agent', $user_agent);
    banco_insert_name_campo('tipo', 'access');

    banco_insert_name
    (
        banco_insert_name_campos(),
        "oauth2_tokens"
    );

    // ===== Inserir refresh_token

    banco_insert_name_campo('id_usuarios', $id_usuarios);
    banco_insert_name_campo('pubID', $refresh_pubID);
    banco_insert_name_campo('pubIDValidation', $refresh_pubIDValidation);
    banco_insert_name_campo('expiration', $refresh_token_expiration);
    banco_insert_name_campo('ip', $ip);
    banco_insert_name_campo('user_agent', $user_agent);
    banco_insert_name_campo('tipo', 'refresh');

    banco_insert_name
    (
        banco_insert_name_campos(),
        "oauth2_tokens"
    );

    // ===== Retornar tokens

    $tokens = Array(
        'access_token' => $access_token,
        'token_type' => 'Bearer',
        'expires_in' => $token_expiration,
        'refresh_token' => $refresh_token,
        'scope' => isset($scope) ? $scope : 'read'
    );

    return $tokens;
}

/**
 * Valida token OAuth 2.0.
 *
 * Verifica se o access_token é válido, não expirou e está íntegro.
 *
 * @param array $params Parâmetros da função
 * @param string $params['token'] Access token a ser validado (obrigatório)
 *
 * @return array|false Dados do usuário se válido, false caso contrário
 */
function oauth2_validar_token($params = false){
    global $_GESTOR;
    global $_CONFIG;

    // ===== Extrair parâmetros

    if($params)foreach($params as $var => $val)$$var = $val;

    // ===== Validar parâmetro obrigatório

    if(!isset($token)){
        return false;
    }

    // ===== Incluir biblioteca de autenticação

    gestor_incluir_biblioteca('autenticacao');

    // ===== Abrir chave pública para validar JWT
	
	$keyPublicPath = $_GESTOR['openssl-path'] . 'publica.key';
	
	$fp = fopen($keyPublicPath,"r");
	$chavePublica = fread($fp,8192);
	fclose($fp);

    // ===== Validar token JWT

    $validacao = autenticacao_validar_jwt_chave_publica(Array(
        'token' => $token,
        'chavePublica' => $chavePublica,
        'retornarPayloadCompleto' => true
    ));

    if(!$validacao){
        return false;
    }

    // ===== Verificar se o token está na tabela oauth2_tokens

    $tokens = banco_select_name(
        banco_campos_virgulas(Array(
            'id_oauth2_tokens',
            'pubID',
            'pubIDValidation',
            'id_usuarios'
        )),
        "oauth2_tokens",
        "WHERE pubID='".banco_escape_field($validacao['pubID'])."'"
        ." AND tipo='access'"
    );

    if(!$tokens){
        return false;
    }

    // ===== HMAC adicional liga o pubID persistido ao segredo fora do banco

    $pubIDBanco = (string)$tokens[0]['pubID'];
    $hmacBanco = (string)$tokens[0]['pubIDValidation'];
    $hmacEsperado = hash_hmac($_CONFIG['usuario-hash-algo'], $pubIDBanco, $_CONFIG['usuario-hash-password']);
    if(!hash_equals($hmacEsperado, $hmacBanco)
        || !hash_equals($pubIDBanco, (string)$validacao['pubID'])
        || (string)$tokens[0]['id_usuarios'] !== (string)$validacao['sub']){
        return false;
    }

    // ===== Verificar se é access_token

    if(!isset($validacao['token_type']) || $validacao['token_type'] !== 'access'){
        return false;
    }

    // ===== Verificar expiração

    if($validacao['exp'] < time()){
        return false;
    }

    // ===== REQ-375: token sem a marca é do OAuth antigo, encerrado

    $oauth_canal = oauth_canal_de_claims($validacao);

    if(!oauth_canal_ativo($oauth_canal)){
        return false;
    }

    // ===== Buscar dados do usuário

    $id_usuarios = $validacao['sub'];

    $usuarios = banco_select_name(
        banco_campos_virgulas(Array(
            'id_usuarios',
            'nome',
            'email',
            'usuario',
            'id_usuarios_perfis'
        )),
        "usuarios",
        "WHERE id_usuarios='".$id_usuarios."'"
        ." AND status='A'"
    );

    if(!$usuarios){
        return false;
    }

    // ===== REQ-297: token emitido antes do bloqueio deixa de valer na hora

    gestor_incluir_biblioteca('usuario');

    if(usuario_hierarquia_bloqueado((int)$usuarios[0]['id_usuarios'])){
        return false;
    }

    // ===== REQ-377: o token do app ou do canal distribuído de administrador só vale se nasceu de senha e aplicativo

    $comprovado = ($validacao['segundo_fator'] ?? false) === true;

    if(oauth2_segundo_fator_admin_pendente((int)$usuarios[0]['id_usuarios'], $comprovado)){
        return false;
    }

    // ===== Retornar dados do usuário

    return ($oauth_canal === OAUTH_CANAL_DISTRIBUIDO && $comprovado ? Array('segundo_fator' => true) : Array()) + Array(
        'id_usuarios' => $usuarios[0]['id_usuarios'],
        'nome' => $usuarios[0]['nome'],
        'email' => $usuarios[0]['email'],
        'usuario' => $usuarios[0]['usuario'],
        'id_usuarios_perfis' => $usuarios[0]['id_usuarios_perfis'],
        'scope' => $validacao['scope'],
        'oauth_canal' => $oauth_canal
    );
}

/**
 * Autoriza requisição usando token OAuth 2.0.
 *
 * Middleware para validar Authorization: Bearer header em endpoints protegidos.
 *
 * @param array $params Parâmetros da função
 * @param string $params['header_authorization'] Valor do header Authorization (opcional, pega automaticamente)
 *
 * @return array|false Dados do usuário autorizado ou false
 */
function oauth2_autorizar_requisicao($params = false){
    // ===== Extrair parâmetros

    if($params)foreach($params as $var => $val)$$var = $val;

    // ===== Pegar header Authorization

    $auth_header = isset($header_authorization) ? $header_authorization : (isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '');

    if(!$auth_header){
        return false;
    }

    // ===== Verificar formato Bearer

    if(!preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)){
        return false;
    }

    $token = $matches[1];

    // ===== Validar token

    return oauth2_validar_token(Array('token' => $token));
}

/**
 * Limpa tokens OAuth 2.0 expirados da tabela oauth2_tokens.
 *
 * Remove tokens cuja data de criação + tempo de expiração seja menor que o tempo atual.
 * Deve ser chamado periodicamente para manter a tabela limpa.
 *
 * @return bool True se limpeza executada com sucesso
 */
function oauth2_limpar_tokens_expirados(){
    global $_GESTOR;
    global $_CONFIG;

    // ===== Remover tokens expirados

    banco_delete(
        "oauth2_tokens",
        "WHERE expiration < ".time()
    );

    return true;
}

/**
 * REQ-377: a política dos administradores alcança a conta e este par não nasceu de senha e aplicativo, ou a conta deixou de usar o
 * aplicativo? Vale no uso e na renovação. Com a política desligada não lê o banco; sem conseguir ler, com ela ligada, falta.
 *
 * @param bool $comprovado O par traz a marca do segundo fator.
 */
function oauth2_segundo_fator_admin_pendente($id_usuarios, $comprovado): bool {
    require_once __DIR__ . '/administracao-vinculo.php';

    if(!two_factor_politica_admin()) return false;

    require_once __DIR__ . '/2fa.php';

    $exigencia = two_factor_exigencia($id_usuarios);

    return $exigencia['modo'] === 'indisponivel' || ($exigencia['admin'] && !($comprovado && $exigencia['fator_atual'] === 'app'));
}

/**
 * Diz se falta o segundo fator para emitir ou renovar o par (REQ-406).
 *
 * O canal distribuído só é cobrado de quem a política dos administradores alcança (REQ-377): o par dele nasce depois do login web
 * completo, que já cobra o segundo fator dos demais.
 *
 * @param int $id_usuarios Conta.
 * @param string $oauth_canal Canal do par.
 * @param bool $comprovado O segundo fator foi conferido no login que deu origem ao par.
 * @return bool
 */
function oauth2_segundo_fator_pendente($id_usuarios, $oauth_canal, $comprovado){
    if(oauth2_segundo_fator_admin_pendente($id_usuarios, $comprovado)){
        return true;
    }

    if($oauth_canal !== OAUTH_CANAL_MOBILE || $comprovado){
        return false;
    }

    gestor_incluir_biblioteca('2fa');

    return two_factor_exigencia($id_usuarios)['exigido'];
}

/**
 * Renova access token usando refresh token.
 *
 * Valida refresh token, gera novo access token e novo refresh token,
 * invalida o refresh token anterior.
 *
 * REQ-375: escopo e canal do par novo saem das claims assinadas do refresh
 * (`oauth_renovacao_decidir()`), nunca de parâmetro. O refresh do OAuth antigo é recusado.
 *
 * @param array $params Parâmetros da função
 * @param string $params['refresh_token'] Refresh token para renovação (obrigatório)
 * @param string $params['oauth_canal'] Canal que a ROTA autenticou (só a renovação por HMAC o informa)
 *
 * @return array|false Novos tokens ou false em erro (token inválido ou recusado nesta rota)
 */
function oauth2_renovar_token($params = false){
    global $_GESTOR;
    global $_CONFIG;

    // ===== Extrair parâmetros

    if($params)foreach($params as $var => $val)$$var = $val;

    // ===== Validar parâmetro obrigatório

    if(!isset($refresh_token)){
        return false;
    }

    // ===== Incluir biblioteca de autenticação

    gestor_incluir_biblioteca('autenticacao');

    // ===== Abrir chave pública para validar JWT
	
	$keyPublicPath = $_GESTOR['openssl-path'] . 'publica.key';
	
	$fp = fopen($keyPublicPath,"r");
	$chavePublica = fread($fp,8192);
	fclose($fp);

    // ===== Validar refresh token

    $validacao = autenticacao_validar_jwt_chave_publica(Array(
        'token' => $refresh_token,
        'chavePublica' => $chavePublica,
        'retornarPayloadCompleto' => true
    ));
    
    if(!$validacao){
        return false;
    }
    
    // ===== Verificar se é refresh_token

    if(!isset($validacao['token_type']) || $validacao['token_type'] !== 'refresh'){
        return false;
    }

    // ===== Verificar expiração
    
    if($validacao['exp'] < time()){
        return false;
    }

    // ===== Buscar refresh token na tabela e validar pubIDValidation

    $tokens = banco_select_name(
        banco_campos_virgulas(Array(
            'id_oauth2_tokens',
            'pubID',
            'pubIDValidation',
            'id_usuarios'
        )),
        "oauth2_tokens",
        "WHERE pubID='".banco_escape_field($validacao['pubID'])."'"
        ." AND tipo='refresh'"
    );

    if(!$tokens){
        return false;
    }

    // ===== Validar pubIDValidation (hash HMAC adicional)

    $pubID_from_db = $tokens[0]['pubID'];
    $pubIDValidation_from_db = $tokens[0]['pubIDValidation'];
    $expected_pubIDValidation = hash_hmac($_CONFIG['usuario-hash-algo'], $pubID_from_db, $_CONFIG['usuario-hash-password']);

    if(!hash_equals($expected_pubIDValidation, (string)$pubIDValidation_from_db)
        || !hash_equals((string)$pubID_from_db, (string)$validacao['pubID'])
        || (string)$tokens[0]['id_usuarios'] !== (string)$validacao['sub']){
        return false;
    }

    $id_usuarios = $tokens[0]['id_usuarios'];

    // ===== REQ-375: a recusa vem antes de invalidar, para não consumir o token de outro canal

    $renovacao = oauth_renovacao_decidir($validacao, $oauth_canal ?? null);

    if(!$renovacao['permitido']){
        return false;
    }

    // ===== REQ-406: conta inativa não renova, nem sessão aberta só com a senha depois que a conta passa a exigir o segundo fator

    $segundo_fator = ($validacao['segundo_fator'] ?? false) === true;

    if(!gestor_conta_ativa($id_usuarios) || oauth2_segundo_fator_pendente((int)$id_usuarios, $renovacao['oauth_canal'], $segundo_fator)){
        return false;
    }

    // ===== Invalidar refresh token anterior

    banco_delete(
        "oauth2_tokens",
        "WHERE id_oauth2_tokens='".$tokens[0]['id_oauth2_tokens']."'"
    );

    // ===== Gerar novos tokens

    $novos_tokens = oauth2_gerar_token_client_credentials(Array(
        'id_usuarios' => $id_usuarios,
        'grant_type' => 'client_credentials',
        'scope' => $renovacao['scope'],
        'oauth_canal' => $renovacao['oauth_canal'],
        'segundo_fator' => $segundo_fator
    ));

    return $novos_tokens;
}

?>

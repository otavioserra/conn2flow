<?php
/**
 * Biblioteca de Login Social (OAuth 2.0)
 *
 * Implementa o fluxo Authorization Code do OAuth 2.0 para login social com Google
 * e Meta (Facebook): geração do link de autorização com proteção CSRF via `state`
 * e troca do código de autorização por um perfil verificado (uid + e-mail).
 *
 * Credenciais lidas do .env: OAUTH_GOOGLE_CLIENT_ID/SECRET e OAUTH_META_APP_ID/SECRET.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 * @version 1.0.0
 */

global $_GESTOR;

$_GESTOR['biblioteca-oauth'] = Array(
    'versao' => '1.0.0',
);

// ===== Configuração por provedor

/**
 * Retorna a configuração de endpoints/credenciais de um provedor.
 *
 * @param string $provider 'google' ou 'meta'.
 * @return array|false Configuração ou false se o provedor não for suportado.
 */
function oauth_config($provider){
    $provider = strtolower((string)$provider);

    if($provider === 'google'){
        return Array(
            'client_id' => $_ENV['OAUTH_GOOGLE_CLIENT_ID'] ?? '',
            'client_secret' => $_ENV['OAUTH_GOOGLE_CLIENT_SECRET'] ?? '',
            'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.googleapis.com/token',
            'userinfo_url' => 'https://www.googleapis.com/oauth2/v3/userinfo',
            'scope' => 'openid email profile',
        );
    }

    if($provider === 'meta'){
        return Array(
            'client_id' => $_ENV['OAUTH_META_APP_ID'] ?? '',
            'client_secret' => $_ENV['OAUTH_META_APP_SECRET'] ?? '',
            'auth_url' => 'https://www.facebook.com/v19.0/dialog/oauth',
            'token_url' => 'https://graph.facebook.com/v19.0/oauth/access_token',
            'userinfo_url' => 'https://graph.facebook.com/me?fields=id,name,email',
            'scope' => 'email public_profile',
        );
    }

    return false;
}

/** Valida uma autoridade HTTP completa, inclusive IPv6 entre colchetes e porta. */
function oauth_http_authority($value){
    if(!is_string($value) || !preg_match('/\A(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::([0-9]{1,5}))?\z/i', $value, $parts)){
        return '';
    }
    $host = $parts[1];
    $valid = $host[0] === '['
        ? filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
        : filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    $port = isset($parts[2]) ? (int)$parts[2] : null;
    return $valid && ($port === null || ($port >= 1 && $port <= 65535)) ? strtolower($value) : '';
}

/** Confia em cabeçalhos encaminhados somente do proxy configurado para sobrescrevê-los. */
function oauth_request_origin(array $server, array $trustedProxies = []){
    $proxy = in_array($server['REMOTE_ADDR'] ?? '', $trustedProxies, true);
    $authority = oauth_http_authority($proxy ? ($server['HTTP_X_FORWARDED_HOST'] ?? '') : '');
    if($authority === '') $authority = oauth_http_authority($server['HTTP_HOST'] ?? '');
    if($authority === '') return '';
    $proto = $proxy ? strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) : '';
    if(!in_array($proto, ['https', 'http'], true)){
        $https = strtolower((string)($server['HTTPS'] ?? ''));
        $proto = in_array($https, ['on', '1'], true) || (int)($server['SERVER_PORT'] ?? 0) === 443 ? 'https' : 'http';
    }
    return $proto . '://' . $authority;
}

function oauth_browser_origin(){
    global $_CONFIG;
    return oauth_request_origin($_SERVER, $_CONFIG['oauth-trusted-proxy-ips'] ?? []);
}

/** Monta a URI do provedor com a origem da requisição. A CLI pode usar a URL configurada. */
function oauth_redirect_uri($provider, ?bool $cli = null){
    global $_GESTOR;
    $provider = strtolower((string)$provider);
    if(!in_array($provider, ['google', 'meta'], true)) return '';
    $base = oauth_browser_origin();
    if($base === '' && ($cli ?? PHP_SAPI === 'cli')){
        $base = ($_GESTOR['url-full-http'] ?? '') ?: ($_GESTOR['url-raiz'] ?? '');
    }
    return $base === '' ? '' : rtrim($base, '/') . '/oauth-callback/?provider=' . $provider;
}

// ===== Geração do link de autorização

/**
 * Gera o URL de redirecionamento para a tela de consentimento do provedor.
 * Grava o `state` (proteção CSRF) e o provedor na sessão.
 *
 * @param string $provider 'google' ou 'meta'.
 * @return string|false URL de autorização ou false se não configurado.
 */
function oauth_redirect_url($provider){
    $cfg = oauth_config($provider);
    if(!$cfg || empty($cfg['client_id'])) return false;

    $redirectUri = oauth_redirect_uri($provider);
    if($redirectUri === '') return false;

    $state = bin2hex(random_bytes(16));
    gestor_sessao_variavel('oauth_state', $state);
    gestor_sessao_variavel('oauth_provider', strtolower((string)$provider));
    gestor_sessao_variavel('oauth_redirect_uri', $redirectUri);

    $params = Array(
        'client_id' => $cfg['client_id'],
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => $cfg['scope'],
        'state' => $state,
    );

    if(strtolower((string)$provider) === 'google'){
        $params['access_type'] = 'online';
        $params['prompt'] = 'select_account';
    }

    return $cfg['auth_url'] . '?' . http_build_query($params);
}

/**
 * Valida o parâmetro `state` retornado pelo provedor contra o gravado na sessão.
 *
 * @param string $state Valor recebido no callback.
 * @return bool true se conferir.
 */
function oauth_validate_state($state){
    $esperado = gestor_sessao_variavel('oauth_state');
    if(!is_string($esperado) || $esperado === '' || !is_string($state) || $state === '') return false;

    return hash_equals($esperado, $state);
}

// ===== HTTP (cURL)

function oauth_http_post($url, $data){
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, Array('Accept: application/json'));

    $resposta = curl_exec($ch);
    curl_close($ch);

    if($resposta === false) return false;
    return json_decode($resposta, true);
}

function oauth_http_get($url, $bearer = null){
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);

    $headers = Array('Accept: application/json');
    if($bearer){
        $headers[] = 'Authorization: Bearer ' . $bearer;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $resposta = curl_exec($ch);
    curl_close($ch);

    if($resposta === false) return false;
    return json_decode($resposta, true);
}

// ===== Troca de código por perfil

/**
 * Troca o código de autorização por um token de acesso e retorna o perfil
 * verificado do usuário.
 *
 * @param string $provider 'google' ou 'meta'.
 * @param string $code Código de autorização recebido no callback.
 * @return array|false ['provider','uid','email','nome'] ou false em erro.
 */
function oauth_authenticate_code($provider, $code, $redirectUri = null){
    $provider = strtolower((string)$provider);
    $cfg = oauth_config($provider);
    if(!$cfg || empty($cfg['client_id'])) return false;
    if(!is_string($code) || $code === '') return false;
    $redirectUri = $redirectUri ?? oauth_redirect_uri($provider);
    if($redirectUri === '') return false;

    // ===== Trocar o código por token de acesso

    $tokenResp = oauth_http_post($cfg['token_url'], Array(
        'client_id' => $cfg['client_id'],
        'client_secret' => $cfg['client_secret'],
        'code' => $code,
        'redirect_uri' => $redirectUri,
        'grant_type' => 'authorization_code',
    ));

    if(!$tokenResp || empty($tokenResp['access_token'])) return false;
    $accessToken = $tokenResp['access_token'];

    // ===== Buscar o perfil verificado

    if($provider === 'google'){
        $perfil = oauth_http_get($cfg['userinfo_url'], $accessToken);
        $uid = $perfil['sub'] ?? null;
    } else {
        // Meta envia o token como parâmetro de query.
        $perfil = oauth_http_get($cfg['userinfo_url'] . '&access_token=' . urlencode($accessToken));
        $uid = $perfil['id'] ?? null;
    }

    if(!$perfil || !$uid) return false;

    return Array(
        'provider' => $provider,
        'uid' => (string)$uid,
        'email' => $perfil['email'] ?? null,
        'nome' => $perfil['name'] ?? '',
    );
}

?>

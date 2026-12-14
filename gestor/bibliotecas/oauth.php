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
    'versao' => '1.1.0',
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

/** Identifica origens locais sem depender de DNS ou dos endereços do proxy. */
function oauth_host_publico(string $host): bool {
    $host = strtolower(rtrim(trim($host, '[]'), '.'));
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $flags = defined('FILTER_FLAG_GLOBAL_RANGE') ? FILTER_FLAG_GLOBAL_RANGE : FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        return filter_var($host, FILTER_VALIDATE_IP, $flags) !== false;
    }
    return str_contains($host, '.')
        && !preg_match('/\.(local|localhost|internal|lan|home\.arpa|test|invalid)$/D', $host);
}

/**
 * BL-059: domínio primário efetivo do OAuth. O valor explícito de SITE_PRIMARY_DOMAIN
 * prevalece; sem ele, usa o único domínio público da instalação (pastas de autenticações).
 * Mais de um domínio público, ou só domínios locais, não permite escolha segura: retorna ''.
 */
function oauth_dominio_primario(?string $explicito = null): string {
    // $explicito: valor recém-salvo no painel (antes de o $_ENV refletir); null lê o .env.
    $explicito = $explicito === null ? gestor_dominio_primario_configurado() : gestor_dominio_normalizar($explicito);
    if ($explicito !== '') return $explicito;

    $publicos = array_values(array_filter(gestor_dominios_instalacao(), 'oauth_host_publico'));
    return count($publicos) === 1 ? $publicos[0] : '';
}

function oauth_redirect_origin(): string {
    $origem = oauth_browser_origin();
    if ($origem === '') return '';

    // BL-059: host público do parque sempre sai em HTTPS (proxy TLS sem TRUSTED_PROXY_IPS
    // entrega a requisição em HTTP e o provedor recusa o redirect_uri http://).
    $host = rtrim((string)parse_url($origem, PHP_URL_HOST), '.');
    $porta = parse_url($origem, PHP_URL_PORT);
    if (oauth_host_publico($host) && in_array($host, gestor_dominios_parque(), true)) {
        return in_array($porta, [null, 80, 443], true) ? 'https://' . $host : $origem;
    }

    // O fallback do BL-059 só vale para requisição em host público: um host local (preview.local com
    // cópia das autenticações da produção) mantém a própria origem, salvo primário explícito.
    $primario = gestor_dominio_primario_configurado();
    if ($primario === '' && oauth_host_publico($host)) $primario = oauth_dominio_primario();
    if (!oauth_host_publico($primario)) return $origem;

    return 'https://' . $primario;
}

/** Autoridade `host[:porta]` com a porta padrão (80/443) omitida; ignora o esquema. */
function oauth_autoridade_efetiva(string $origem): string {
    $host = strtolower(rtrim((string)parse_url($origem, PHP_URL_HOST), '.'));
    if ($host === '') return '';
    $porta = parse_url($origem, PHP_URL_PORT);
    return $host . (in_array($porta, [null, 80, 443], true) ? '' : ':' . $porta);
}

/**
 * Diz se o navegador já está na origem pública do OAuth. Compara host e porta efetiva, sem o esquema:
 * atrás de proxy TLS não confiável o servidor vê `http` e oauth_redirect_origin() devolve `https`
 * para o mesmo host; comparar o esquema faria o login social redirecionar para si mesmo em laço.
 */
function oauth_navegador_na_origem_publica(): bool {
    $publica = oauth_redirect_origin();
    if ($publica === '') return true;
    return oauth_autoridade_efetiva($publica) === oauth_autoridade_efetiva(oauth_browser_origin());
}

function oauth_callback_uri($provider, string $base): string {
    $provider = strtolower((string)$provider);
    if (!in_array($provider, ['google', 'meta'], true) || $base === '') return '';
    return rtrim($base, '/') . '/oauth-callback/?provider=' . $provider;
}

/** Usa a origem pública do fluxo OAuth. A CLI pode usar a base da instalação. */
function oauth_redirect_uri($provider, ?bool $cli = null){
    global $_GESTOR;
    $base = oauth_redirect_origin();
    if($base === '' && ($cli ?? PHP_SAPI === 'cli')){
        $base = ($_GESTOR['url-full-http'] ?? '') ?: ($_GESTOR['url-raiz'] ?? '');
    }
    return oauth_callback_uri($provider, $base);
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

    // REQ-349: o Google informa se o e-mail foi verificado; a Graph API da Meta só devolve `email`
    // quando ele está confirmado na conta. Quem cria conta a partir do login social exige `true`.
    if($provider === 'google'){
        $verificado = (($perfil['email_verified'] ?? false) === true || ($perfil['email_verified'] ?? '') === 'true');
    } else {
        $verificado = !empty($perfil['email']);
    }

    return Array(
        'provider' => $provider,
        'uid' => (string)$uid,
        'email' => $perfil['email'] ?? null,
        'nome' => $perfil['name'] ?? '',
        'email_verified' => $verificado,
    );
}

// ===== Disponibilidade e teste de conexão (REQ-322)

/**
 * O botão do provedor só vai ao login quando ele está ligado E passou no teste do painel.
 * Ligar o switch sem credenciais válidas publicaria um botão que termina em erro do provedor.
 *
 * @param string $provider 'google' ou 'meta'.
 * @param array|null $env Variáveis de ambiente (padrão: $_ENV).
 */
function oauth_provedor_disponivel($provider, ?array $env = null){
    $env = $env ?? $_ENV;
    $chave = strtoupper((string)$provider);
    if(!in_array($chave, ['GOOGLE', 'META'], true)) return false;
    return ($env['AUTH_METHOD_' . $chave . '_ACTIVE'] ?? 'false') === 'true'
        && ($env['AUTH_METHOD_' . $chave . '_TESTED'] ?? 'false') === 'true';
}

/**
 * Confere as credenciais no provedor sem precisar de um usuário real.
 *
 * - Google: troca de um código inválido no endpoint de token. `invalid_grant` prova que o
 *   cliente (Client ID + Secret) foi aceito; `invalid_client`/`unauthorized_client` recusa.
 * - Meta: `client_credentials` só devolve o token do app com App ID + App Secret corretos.
 *
 * @param string $provider 'google' ou 'meta'.
 * @param string $clientId Client ID (Google) ou App ID (Meta).
 * @param string $secret Client Secret (Google) ou App Secret (Meta).
 * @param callable|null $http fn(string $metodo, string $url, array $dados): array|false — injetável nos testes.
 * @return array ['ok' => bool, 'code' => 'ok'|'provider'|'missing'|'format'|'network'|'credentials'|'unexpected']
 */
function oauth_testar_credenciais($provider, $clientId, $secret, ?callable $http = null){
    $provider = strtolower((string)$provider);
    $clientId = trim((string)$clientId);
    $secret = trim((string)$secret);
    $cfg = in_array($provider, ['google', 'meta'], true) ? oauth_config($provider) : false;

    if(!$cfg) return ['ok' => false, 'code' => 'provider'];
    if($clientId === '' || $secret === '') return ['ok' => false, 'code' => 'missing'];
    if($provider === 'google' && !preg_match('/\A[0-9]+-[a-z0-9_]+\.apps\.googleusercontent\.com\z/i', $clientId)){
        return ['ok' => false, 'code' => 'format'];
    }
    if($provider === 'meta' && !preg_match('/\A[0-9]{5,32}\z/', $clientId)){
        return ['ok' => false, 'code' => 'format'];
    }

    $http = $http ?? function($metodo, $url, array $dados){
        return $metodo === 'POST' ? oauth_http_post($url, $dados) : oauth_http_get($url . '?' . http_build_query($dados));
    };

    if($provider === 'google'){
        // Sem `redirect_uri` de propósito: com ela o Google recusa o host (`invalid_request` para `.local`
        // ou endereço não cadastrado) antes de conferir o cliente. Sem ela, só Client ID + Secret contam.
        $resposta = $http('POST', $cfg['token_url'], [
            'grant_type' => 'authorization_code',
            'code' => 'c2f-connection-test',
            'client_id' => $clientId,
            'client_secret' => $secret,
        ]);
        if(!is_array($resposta)) return ['ok' => false, 'code' => 'network'];
        $erro = (string)($resposta['error'] ?? '');
        if($erro === 'invalid_grant') return ['ok' => true, 'code' => 'ok'];
        if(in_array($erro, ['invalid_client', 'unauthorized_client'], true)) return ['ok' => false, 'code' => 'credentials'];
        return ['ok' => false, 'code' => 'unexpected'];
    }

    $resposta = $http('GET', $cfg['token_url'], [
        'client_id' => $clientId,
        'client_secret' => $secret,
        'grant_type' => 'client_credentials',
    ]);
    if(!is_array($resposta)) return ['ok' => false, 'code' => 'network'];
    if(!empty($resposta['access_token'])) return ['ok' => true, 'code' => 'ok'];
    if(isset($resposta['error'])) return ['ok' => false, 'code' => 'credentials'];
    return ['ok' => false, 'code' => 'unexpected'];
}

?>

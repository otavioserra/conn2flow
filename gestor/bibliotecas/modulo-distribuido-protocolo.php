<?php
/** REQ-092: signed installation context and short-lived, single-use exchanges. */

function modulo_distribuido_pdo() {
    global $_BANCO;
    static $conexoes = [];
    $dsn = 'mysql:host=' . ($_BANCO['host'] ?? 'localhost') . ';dbname=' . ($_BANCO['nome'] ?? '') . ';charset=utf8mb4';
    $chave = hash('sha256', $dsn . ($_BANCO['usuario'] ?? ''));
    if (!isset($conexoes[$chave])) {
        $conexoes[$chave] = new PDO($dsn, $_BANCO['usuario'] ?? '', $_BANCO['senha'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
        // REQ-386: a long routine (cron) asks for a session that survives waiting for the network.
        $espera = (int)($_BANCO['sessao-wait-timeout'] ?? 0);
        if ($espera > 0) $conexoes[$chave]->exec('SET SESSION wait_timeout = GREATEST(@@SESSION.wait_timeout, ' . $espera . ')');
    }
    return $conexoes[$chave];
}

/**
 * `$codigo` (REQ-325) lets the caller choose the key of the record: a secret that only the two sides of
 * the exchange already share. A record with the same key is replaced.
 */
function modulo_distribuido_registro_emitir($tipo, array $dados, $secret, $ttl = 120, $pdo = null, $codigo = null) {
    if ($secret === '') return false;
    if ($codigo !== null && (!is_string($codigo) || !preg_match('/^[a-f0-9]{64}$/D', $codigo))) return false;
    $pdo = $pdo ?? modulo_distribuido_pdo();
    $codigo = $codigo ?? bin2hex(random_bytes(32));
    $iv = random_bytes(12);
    $tag = '';
    $cifrado = openssl_encrypt(json_encode($dados, JSON_THROW_ON_ERROR), 'aes-256-gcm',
        hash('sha256', $secret, true), OPENSSL_RAW_DATA, $iv, $tag, $tipo);
    if ($cifrado === false) return false;
    $id = hash_hmac('sha256', $codigo, $secret);
    $pdo->prepare('DELETE FROM distributed_exchanges WHERE id=?')->execute([$id]);
    $stmt = $pdo->prepare('INSERT INTO distributed_exchanges (id,kind,payload,expires_at,consumed) VALUES (?,?,?,?,0)');
    $stmt->execute([$id, $tipo, base64_encode($iv . $tag . $cifrado), time() + $ttl]);
    return $codigo;
}

/** REQ-325: the record exists and was not consumed yet (nothing is read or changed). */
function modulo_distribuido_registro_disponivel($codigo, $tipo, $secret, $pdo = null) {
    if (!is_string($codigo) || !preg_match('/^[a-f0-9]{64}$/D', $codigo) || $secret === '') return false;
    $pdo = $pdo ?? modulo_distribuido_pdo();
    $stmt = $pdo->prepare('SELECT 1 FROM distributed_exchanges WHERE id=? AND kind=? AND consumed=0 AND expires_at>=?');
    $stmt->execute([hash_hmac('sha256', $codigo, $secret), $tipo, time()]);
    return (bool)$stmt->fetchColumn();
}

function modulo_distribuido_registro_consumir($codigo, $tipo, $secret, $pdo = null) {
    if (!is_string($codigo) || !preg_match('/^[a-f0-9]{64}$/D', $codigo) || $secret === '') return false;
    $pdo = $pdo ?? modulo_distribuido_pdo();
    $id = hash_hmac('sha256', $codigo, $secret);
    $stmt = $pdo->prepare('UPDATE distributed_exchanges SET consumed=1 WHERE id=? AND kind=? AND consumed=0 AND expires_at>=?');
    $stmt->execute([$id, $tipo, time()]);
    if ($stmt->rowCount() !== 1) return false;
    $stmt = $pdo->prepare('SELECT payload FROM distributed_exchanges WHERE id=?');
    $stmt->execute([$id]);
    $bruto = base64_decode((string)$stmt->fetchColumn(), true);
    if ($bruto === false || strlen($bruto) < 28) return false;
    $json = openssl_decrypt(substr($bruto, 28), 'aes-256-gcm', hash('sha256', $secret, true),
        OPENSSL_RAW_DATA, substr($bruto, 0, 12), substr($bruto, 12, 16), $tipo);
    $dados = $json === false ? null : json_decode($json, true);
    return is_array($dados) ? $dados : false;
}

/** REQ-337: one SQL statement of the channel (HTML + compiled CSS of a plan or page fits). */
const MODULO_DISTRIBUIDO_SQL_MAX_BYTES = 4194304;
/** REQ-337: signed JSON envelope, after decompression; also the zip-bomb ceiling of a gzip body. */
const MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES = 8388608;
/** REQ-337: bodies above the former 2 MB envelope go gzip; older installations rejected them anyway. */
const MODULO_DISTRIBUIDO_GZIP_MIN_BYTES = 2097152;

/**
 * REQ-337: incoming body of the channel. A `Content-Encoding: gzip` body is inflated with a hard
 * ceiling before anything else; the HMAC covers the JSON, so it is checked on the inflated text.
 * Returns false for a broken or oversized body.
 */
function modulo_distribuido_corpo_entrada($bruto, $codificacao = null) {
    if (!is_string($bruto)) return false;
    $codificacao = strtolower(trim((string)($codificacao ?? ($_SERVER['HTTP_CONTENT_ENCODING'] ?? ''))));
    if ($codificacao === '' || $codificacao === 'identity') return $bruto;
    if ($codificacao !== 'gzip' || strlen($bruto) > MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES) return false;
    $corpo = @gzdecode($bruto, MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES + 1);
    if (!is_string($corpo) || strlen($corpo) > MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES) {
        error_log('MODULO-DISTRIBUIDO: gzip body rejected (invalid or above ' . MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES . ' bytes)');
        return false;
    }
    return $corpo;
}

/** HMAC is checked before the nonce is consumed; duplicates fail atomically. */
function modulo_distribuido_validar_envelope($corpo, $assinatura, $secret, $slug, $pdo = null) {
    if (!is_string($corpo)) return false;
    if (strlen($corpo) > MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES) {
        error_log('MODULO-DISTRIBUIDO: envelope rejected, ' . strlen($corpo) . ' bytes above ' . MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES);
        return false;
    }
    if (!modulo_distribuido_verificar_assinatura($corpo, $assinatura, $secret)) return false;
    $dados = json_decode((string)$corpo, true);
    if (!is_array($dados) || !is_int($dados['timestamp'] ?? null)
        || abs(time() - $dados['timestamp']) > 120
        || !is_string($dados['nonce'] ?? null) || !preg_match('/^[a-f0-9]{16,64}$/D', $dados['nonce'])
        || ($dados['modulo'] ?? null) !== $slug) return false;
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
        $stmt = $pdo->prepare('INSERT INTO distributed_exchanges (id,kind,payload,expires_at,consumed) VALUES (?,?,?,?,1)');
        $stmt->execute([hash_hmac('sha256', 'nonce:' . $dados['nonce'], $secret), 'nonce', '', time() + 240]);
        // Each row is bounded by its validity window; no persistent replay cache growth. req-213: the
        // sweep is sampled, so a screen with dozens of queries pays one write per query, not two.
        if (random_int(1, 25) === 1) {
            $stmt = $pdo->prepare('DELETE FROM distributed_exchanges WHERE expires_at<?');
            $stmt->execute([time() - 240]);
        }
        return $dados;
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Installation registered at the central, by app_id. req-213: a project may keep the registry
 * outside the .env (a table with per-installation secrets) and declare the reader in
 * `$_CONFIG['modulo-distribuido']['installations-provider']`: callable(string $app): ?array with the
 * same keys of an .env entry (url, secret, modules, tables). A provider that knows the app_id is the
 * authority, even to say it is disabled (false); null falls back to the .env.
 */
/** req-216: reserved channel slug for account-level actions (no module behind it). */
const MODULO_DISTRIBUIDO_SLUG_CONTA = '_conta';

function modulo_distribuido_instalacao($app, $slug) {
    if (!is_string($app) || $app === '') return false;
    $instalacao = null;
    $provedor = modulo_distribuido_config_get('modulo-distribuido.installations-provider', null);
    if (is_callable($provedor)) {
        try {
            $instalacao = call_user_func($provedor, $app);
        } catch (\Throwable $e) {
            error_log('MODULO-DISTRIBUIDO: installations provider failed');
            return false;
        }
        if ($instalacao === false) return false;
    }
    if ($instalacao === null) {
        $instalacoes = modulo_distribuido_config_get('modulo-distribuido.installations', []);
        $instalacao = $instalacoes[$app] ?? null;
    }
    if (!is_array($instalacao) || empty($instalacao['secret']) || empty($instalacao['url'])
        || ($slug !== MODULO_DISTRIBUIDO_SLUG_CONTA && !in_array($slug, $instalacao['modules'] ?? [], true))) return false;
    $url = parse_url($instalacao['url']);
    if (!$url || ($url['scheme'] ?? '') !== 'https' || empty($url['host'])
        || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) return false;
    $instalacao['url'] = rtrim($instalacao['url'], '/');
    return $instalacao;
}

/** The distributed host sends the browser to the central system's official sign-in. */
function modulo_distribuido_login_url(array $config, $retorno, $embutido = false, $reconexao = '') {
    $app = modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    $url = modulo_distribuido_config_get('modulo-distribuido.url', '');
    if ($app === '' || $url === '' || empty($config['secret'])) return false;
    $estado = bin2hex(random_bytes(32));
    $dados = ['contexto' => 'modulo-distribuido', 'app_id' => $app, 'distribuido_url' => rtrim($url, '/'),
        'modulo' => $config['slug'], 'state' => $estado, 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))];
    if ($embutido) $dados += ['embutido' => true, 'linguagem' => (string)($GLOBALS['_GESTOR']['linguagem-codigo'] ?? '')];
    gestor_sessao_variavel('distributed-login', ['state' => $estado, 'retorno' => $retorno, 'modulo' => $config['slug'],
        'embutido' => (bool)$embutido, 'reconexao' => $reconexao, 'expires_at' => time() + 900]);
    $corpo = json_encode($dados, JSON_UNESCAPED_SLASHES);
    return rtrim($config['central-url'], '/') . ($embutido ? '/_distributed/signin/?' : '/signin/?') . http_build_query([
        'distributed_context' => base64_encode($corpo), 'distributed_signature' => modulo_distribuido_assinar($corpo, $config['secret'])]);
}

/** Signed sign-in request of an installation, or false. The envelope's nonce is consumed here. */
function modulo_distribuido_login_pedido($contexto, $assinatura, $pdo = null) {
    $corpo = base64_decode((string)$contexto, true);
    $dados = $corpo === false ? null : json_decode($corpo, true);
    $instalacao = is_array($dados) ? modulo_distribuido_instalacao($dados['app_id'] ?? '', $dados['modulo'] ?? '') : false;
    if (!$instalacao || ($dados['distribuido_url'] ?? '') !== $instalacao['url']
        || ($dados['contexto'] ?? '') !== 'modulo-distribuido'
        || !preg_match('/^[a-f0-9]{64}$/D', (string)($dados['state'] ?? ''))
        || !modulo_distribuido_validar_envelope($corpo, $assinatura, $instalacao['secret'], $dados['modulo'], $pdo)) return false;
    return $dados;
}

function modulo_distribuido_login_contexto() {
    if (isset($_GET['distributed_context'])) {
        $dados = modulo_distribuido_login_pedido($_GET['distributed_context'], $_GET['distributed_signature'] ?? '');
        if (!$dados) { http_response_code(403); exit; }
        $dados['expires_at'] = time() + 900;
        gestor_sessao_variavel('distributed-login', $dados);
        // Clean the URL before captcha, OAuth providers or any other outbound navigation.
        gestor_redirecionar('signin/');
    }
    $dados = gestor_sessao_variavel('distributed-login');
    if (!is_array($dados) || ($dados['expires_at'] ?? 0) < time()) return false;
    return $dados;
}

/** Called only after the complete official login, including its second factor. */
function modulo_distribuido_login_sucesso($id_usuarios) {
    $dados = gestor_sessao_variavel('distributed-login');
    if (!is_array($dados)) return;
    $instalacao = modulo_distribuido_instalacao($dados['app_id'] ?? '', $dados['modulo'] ?? '');
    if (!$instalacao || ($dados['expires_at'] ?? 0) < time()) {
        gestor_sessao_variavel_del('distributed-login');
        return;
    }
    // req-213: the second-factor and social sign-in paths reach this hook without the library that
    // issues the tokens. The hook manager swallows the error, and the user landed on the central
    // dashboard instead of returning to the installation.
    gestor_incluir_biblioteca('autenticacao');
    $tokens = autenticacao_distribuido_gerar_tokens($id_usuarios);
    if (!$tokens) modulo_distribuido_indisponivel();
    $codigo = modulo_distribuido_registro_emitir('login', ['tokens' => $tokens, 'contexto' => $dados], $instalacao['secret']);
    if (!$codigo) modulo_distribuido_indisponivel();
    gestor_sessao_variavel_del('distributed-login');
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    $retorno = $instalacao['url'] . '/_distributed/callback/?' . http_build_query([
        'code' => $codigo, 'state' => $dados['state'], 'modulo' => $dados['modulo']]);
    // REQ-325: social sign-in started in a popup by the iframe. The iframe follows the return itself.
    $pagina = modulo_distribuido_popup_finalizar($dados, $instalacao, $retorno);
    if ($pagina !== false) {
        echo $pagina;
        exit;
    }
    gestor_redirecionar($retorno, '', true);
}

// ===== REQ-325: social sign-in of the distributed iframe in a popup =====
//
// Google and Meta refuse to open inside an iframe, so the iframe opens the provider in a top-level popup
// of the central. The iframe's cookies are partitioned by the customer's site: the popup does not share
// its session. Both sides meet through two single-use records:
//   1. `oauth-popup`: the iframe hands its sign-in context to the popup (random code in the popup URL);
//   2. `oauth-popup-done`: the popup leaves the installation's return under the iframe's wait key.
// The wait key never leaves the central: it lives in the iframe's session and inside the encrypted record.

const MODULO_DISTRIBUIDO_POPUP_TTL = 900;
const MODULO_DISTRIBUIDO_POPUP_PROVEDORES = ['google', 'meta'];

/** Path of the iframe's context (`[/base]/_distributed/run/<id>/`), or '' for anything else. */
function modulo_distribuido_popup_retorno($caminho) {
    return is_string($caminho) && preg_match('#^(?:/[A-Za-z0-9._~-]+)*/_distributed/run/[a-f0-9]{64}/$#D', $caminho) ? $caminho : '';
}

/** Root of the central outside the iframe's context (`url-raiz` without `_distributed/run/<id>/`). */
function modulo_distribuido_popup_raiz($urlRaiz) {
    return (string)preg_replace('#_distributed/run/[a-f0-9]{64}/$#D', '', (string)$urlRaiz);
}

/** Wait key of the iframe's sign-in: stable while it lasts, so a reloaded iframe still gets the result. */
function modulo_distribuido_popup_espera(?array $login = null) {
    $sessao = gestor_sessao_variavel('distributed-oauth-popup');
    $valida = is_array($sessao) && preg_match('/^[a-f0-9]{64}$/D', (string)($sessao['espera'] ?? ''))
        && ($sessao['expires_at'] ?? 0) >= time();
    if ($login === null) return $valida ? $sessao : false;
    if (!$valida || ($sessao['app_id'] ?? '') !== $login['app_id'] || ($sessao['modulo'] ?? '') !== $login['modulo']) {
        $sessao = ['espera' => bin2hex(random_bytes(32)), 'app_id' => $login['app_id'], 'modulo' => $login['modulo']];
    }
    $sessao['expires_at'] = time() + MODULO_DISTRIBUIDO_POPUP_TTL;
    gestor_sessao_variavel('distributed-oauth-popup', $sessao);
    return $sessao;
}

/**
 * Inside the iframe: address of the popup for `$provider`, with a fresh single-use code, or false.
 *
 * @param string $raiz    Root of the central outside the iframe (see modulo_distribuido_popup_raiz()).
 * @param string $retorno Path of the iframe's context, where the popup sends the iframe back.
 */
function modulo_distribuido_popup_iniciar($provider, $raiz, $retorno, $pdo = null) {
    if (!in_array($provider, MODULO_DISTRIBUIDO_POPUP_PROVEDORES, true) || modulo_distribuido_popup_retorno($retorno) === '') return false;
    $login = gestor_sessao_variavel('distributed-login');
    if (!is_array($login) || empty($login['embutido']) || ($login['expires_at'] ?? 0) < time()) return false;
    $instalacao = modulo_distribuido_instalacao($login['app_id'] ?? '', $login['modulo'] ?? '');
    if (!$instalacao) return false;
    $login = array_intersect_key($login, array_flip(['contexto', 'app_id', 'distribuido_url', 'modulo', 'state', 'embutido', 'linguagem']));
    $espera = modulo_distribuido_popup_espera($login);
    $codigo = modulo_distribuido_registro_emitir('oauth-popup', ['login' => $login, 'espera' => $espera['espera'], 'retorno' => $retorno],
        $instalacao['secret'], 300, $pdo);
    if (!$codigo) return false;
    return $raiz . 'social-login/?' . http_build_query(['provider' => $provider, 'distributed_popup' => $codigo,
        'app_id' => $login['app_id'], 'modulo' => $login['modulo']]);
}

/** In the popup: takes the iframe's sign-in context into this window's session. */
function modulo_distribuido_popup_receber($codigo, $app, $modulo, $pdo = null) {
    if (!is_string($app) || !is_string($modulo)) return false;
    $instalacao = modulo_distribuido_instalacao($app, $modulo);
    if (!$instalacao) return false;
    $dados = modulo_distribuido_registro_consumir($codigo, 'oauth-popup', $instalacao['secret'], $pdo);
    $login = is_array($dados) ? ($dados['login'] ?? null) : null;
    if (!is_array($login) || ($login['app_id'] ?? null) !== $app || ($login['modulo'] ?? null) !== $modulo
        || ($login['distribuido_url'] ?? null) !== $instalacao['url'] || ($login['contexto'] ?? null) !== 'modulo-distribuido'
        || !preg_match('/^[a-f0-9]{64}$/D', (string)($login['state'] ?? ''))
        || !preg_match('/^[a-f0-9]{64}$/D', (string)($dados['espera'] ?? ''))
        || modulo_distribuido_popup_retorno($dados['retorno'] ?? '') === '') return false;
    $login['expires_at'] = time() + MODULO_DISTRIBUIDO_POPUP_TTL;
    gestor_sessao_variavel('distributed-login', $login);
    gestor_sessao_variavel('distributed-popup', ['espera' => $dados['espera'], 'retorno' => $dados['retorno'],
        'app_id' => $app, 'modulo' => $modulo, 'expires_at' => time() + MODULO_DISTRIBUIDO_POPUP_TTL]);
    return $login;
}

/**
 * In the popup, after the complete sign-in: leaves the installation's return to the iframe and gives the
 * page that tells the iframe and closes the popup. False when this sign-in was not started by a popup.
 */
function modulo_distribuido_popup_finalizar(array $dados, array $instalacao, $retorno, $pdo = null) {
    $popup = gestor_sessao_variavel('distributed-popup');
    if (!is_array($popup)) return false;
    gestor_sessao_variavel_del('distributed-popup');
    if (($popup['expires_at'] ?? 0) < time() || ($popup['app_id'] ?? null) !== ($dados['app_id'] ?? '')
        || ($popup['modulo'] ?? null) !== ($dados['modulo'] ?? '') || modulo_distribuido_popup_retorno($popup['retorno'] ?? '') === '') return false;
    if (!modulo_distribuido_registro_emitir('oauth-popup-done', ['retorno' => $retorno, 'app_id' => $popup['app_id'], 'modulo' => $popup['modulo']],
        $instalacao['secret'], 300, $pdo, $popup['espera'] ?? '')) return false;
    $concluir = $popup['retorno'] . 'signin/?distributed_oauth=done';
    $h = static function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
    $script = recursos_tag_js('global/distributed-popup.js', gestor_asset_version('global'),
        'defer data-distributed-popup-done="' . $h($concluir) . '"');
    return modulo_distribuido_shell('popup', null, [
        'c2f-md-popup-continue-url' => $h($instalacao['url'] . '/_distributed/login/' . rawurlencode($popup['modulo']) . '/')], null, $script);
}

/** Inside the iframe: the popup already left the result (nothing is consumed). */
function modulo_distribuido_popup_pronto($pdo = null) {
    $espera = modulo_distribuido_popup_espera();
    if (!$espera) return false;
    $instalacao = modulo_distribuido_instalacao($espera['app_id'] ?? '', $espera['modulo'] ?? '');
    return $instalacao ? modulo_distribuido_registro_disponivel($espera['espera'], 'oauth-popup-done', $instalacao['secret'], $pdo) : false;
}

/** Inside the iframe: the installation's return left by the popup, or ''. Only that address is accepted. */
function modulo_distribuido_popup_concluir($pdo = null) {
    $espera = modulo_distribuido_popup_espera();
    if (!$espera) return '';
    $instalacao = modulo_distribuido_instalacao($espera['app_id'] ?? '', $espera['modulo'] ?? '');
    if (!$instalacao) return '';
    $dados = modulo_distribuido_registro_consumir($espera['espera'], 'oauth-popup-done', $instalacao['secret'], $pdo);
    if (!is_array($dados)) return '';
    gestor_sessao_variavel_del('distributed-oauth-popup');
    $retorno = (string)($dados['retorno'] ?? '');
    $prefixo = $instalacao['url'] . '/_distributed/callback/?';
    if (($dados['app_id'] ?? null) !== $espera['app_id'] || ($dados['modulo'] ?? null) !== $espera['modulo']
        || strncmp($retorno, $prefixo, strlen($prefixo)) !== 0 || preg_match('/[\s\\\\]/', $retorno)) return '';
    return $retorno;
}

/**
 * req-215: query string of a panel address at the customer's site, in canonical form, or ''.
 *
 * A deep link into a panel (`orders/details/?id=...`) and the return of an authorization at a third
 * party (`.../callback/?code=...&state=...`) arrive at the customer's site and continue inside the
 * iframe. Only plain `GET` parameters travel: the router's own parameter and anything that is not a
 * scalar are left out, and the result is rebuilt, never copied from the raw request.
 */
function modulo_distribuido_consulta_canonica($parametros, $limite = 2000) {
    if (!is_array($parametros)) return '';
    $limpos = [];
    foreach ($parametros as $chave => $valor) {
        if (!is_string($chave) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,63}$/D', $chave)) continue;
        if (stripos($chave, '_gestor') === 0 || stripos($chave, 'ajax') === 0) continue;
        if (!is_scalar($valor)) continue;
        $limpos[$chave] = (string)$valor;
    }
    $consulta = http_build_query($limpos, '', '&', PHP_QUERY_RFC3986);
    return strlen($consulta) <= $limite ? $consulta : '';
}

/**
 * req-216: the distributed catalog that ships with this installation's package
 * (`project/distributed-modules.json`: `modules` with a panel at the central, `tables` the channel may
 * reach). Every customer receives the full package; who may open a panel is decided by the central,
 * by the user's profile. The `.env` lists stay optional and win when present.
 *
 * @return array{modules: string[], tables: string[]}
 */
function modulo_distribuido_catalogo_local() {
    global $_GESTOR;
    static $cache = [];
    $arquivo = (string)($_GESTOR['ROOT_PATH'] ?? '') . 'project/distributed-modules.json';
    if (isset($cache[$arquivo])) return $cache[$arquivo];
    $dados = is_file($arquivo) ? json_decode((string)file_get_contents($arquivo), true) : null;
    $limpa = static function ($lista) {
        return array_values(array_filter((array)$lista, static function ($v) { return is_string($v) && preg_match('/^[a-z0-9_-]{1,64}$/D', $v); }));
    };
    return $cache[$arquivo] = ['modules' => $limpa($dados['modules'] ?? []), 'tables' => $limpa($dados['tables'] ?? []),
        'menu' => is_array($dados['menu'] ?? null) ? $dados['menu'] : [],
        'central_direct_modules' => $limpa($dados['central_direct_modules'] ?? [])];
}

function modulo_distribuido_exige_contexto_central($modulo): bool {
    if (!is_string($modulo) || $modulo === '') return false;
    $modulo = strtolower($modulo);
    $papel = modulo_distribuido_config_get('modulo-distribuido.role', '');
    // The Central can already be identified by its catalog and the absence of a client app ID.
    if ($papel !== 'central' && (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '') !== '') return false;
    $catalogo = modulo_distribuido_catalogo_local();
    if (!in_array($modulo, $catalogo['modules'], true)) return false;
    $diretos = modulo_distribuido_config_get('modulo-distribuido.central_direct_modules') ?? $catalogo['central_direct_modules'];
    return !in_array($modulo, (array)$diretos, true);
}

function modulo_distribuido_permitido_acesso_direto_central($modulo, $perfil): bool {
    if (!modulo_distribuido_exige_contexto_central($modulo)) return true;
    if ($perfil === 'administradores') return true;
    if (!is_string($perfil) || $perfil === '') return false;

    $perfis = modulo_distribuido_config_get('modulo-distribuido.central_direct_profiles', ['administradores']);
    $padrao = in_array($perfil, (array)$perfis, true);
    require_once __DIR__ . '/hooks.php';
    $permitido = hook_apply_filters('modulo-distribuido', 'acesso-direto.permitido', $padrao, strtolower($modulo), $perfil);
    return is_bool($permitido) ? $permitido : $padrao;
}

function modulo_distribuido_contexto_ativo($modulo): bool {
    $dados = modulo_distribuido_contexto();
    return is_string($modulo) && $modulo !== '' && ($dados['modulo'] ?? null) === $modulo
        && !empty($dados['app_id']) && ($dados['expires_at'] ?? 0) >= time();
}

/** req-216: modules with a panel at the central, as this installation knows them. */
function modulo_distribuido_modulos_locais() {
    $env = (array)modulo_distribuido_config_get('modulo-distribuido.modules', []);
    if ($env) return array_values($env);
    // Só um site de cliente (com `app-id`) é host distribuído: o Central também guarda o catálogo,
    // para o cadastro das instalações, e não pode tratar os próprios módulos como de outro site.
    if ((string)modulo_distribuido_config_get('modulo-distribuido.app-id', '') === '') return [];
    return modulo_distribuido_catalogo_local()['modules'];
}

/** req-216: business tables the central channel may reach in this installation. */
function modulo_distribuido_tabelas_locais() {
    $env = (array)modulo_distribuido_config_get('modulo-distribuido.tables', []);
    if ($env) return array_values($env);
    // Só um site de cliente (com `app-id`) é host distribuído: o Central também guarda o catálogo,
    // para o cadastro das instalações, e não pode tratar os próprios módulos como de outro site.
    if ((string)modulo_distribuido_config_get('modulo-distribuido.app-id', '') === '') return [];
    return modulo_distribuido_catalogo_local()['tables'];
}

const MODULO_DISTRIBUIDO_ESTADOS = ['ativo', 'carencia', 'suspenso', 'encerrado'];
const MODULO_DISTRIBUIDO_CONTA_TTL = 600;

/**
 * req-216 (central): the account behind an installation, as the project decides it.
 *
 * `$_CONFIG['modulo-distribuido']['account-provider']`: callable(string $app): array with
 * `estado` (ativo | carencia | suspenso | encerrado), `modulos` (modules of the owner's plan, or
 * null for all), `destino` (absolute URL where a user without access is sent: the project's
 * subscription screen) and `mensagem`. No provider, or a provider that fails: active, all modules.
 * Billing never lives in the core.
 */
function modulo_distribuido_conta($app, $exigirProvedorValido = false) {
    $padrao = ['estado' => 'ativo', 'modulos' => null, 'destino' => null, 'mensagem' => ''];
    $provedor = modulo_distribuido_config_get('modulo-distribuido.account-provider', null);
    if (!is_string($app) || $app === '' || !is_callable($provedor)) return $padrao;
    try {
        $conta = call_user_func($provedor, $app);
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: account provider failed');
        return $exigirProvedorValido ? null : $padrao;
    }
    if ($exigirProvedorValido && (!is_array($conta) || !in_array($conta['estado'] ?? null, MODULO_DISTRIBUIDO_ESTADOS, true)
        || !array_key_exists('modulos', $conta) || ($conta['modulos'] !== null && !is_array($conta['modulos'])))) return null;
    if (!is_array($conta)) return $padrao;
    $estado = in_array($conta['estado'] ?? null, MODULO_DISTRIBUIDO_ESTADOS, true) ? $conta['estado'] : 'ativo';
    $modulos = isset($conta['modulos']) && is_array($conta['modulos']) ? array_values(array_filter($conta['modulos'], 'is_string')) : null;
    $destino = is_string($conta['destino'] ?? null) && preg_match('#^https?://#i', $conta['destino']) ? $conta['destino'] : null;
    $saida = ['estado' => $estado, 'modulos' => $modulos, 'destino' => $destino, 'mensagem' => mb_substr((string)($conta['mensagem'] ?? ''), 0, 300)];
    // REQ-315: optional page of the project that shows the account inside the universal iframe.
    if (is_string($conta['portal'] ?? null) && preg_match('#^[a-z0-9][a-z0-9-]*/(?:[a-z0-9-]+/)*$#D', $conta['portal'])) $saida['portal'] = $conta['portal'];
    // REQ-319: optional display names of the menu groups, renamed at the central without a new package.
    $grupos = modulo_distribuido_grupos($conta['grupos'] ?? null);
    if ($grupos) $saida['grupos'] = $grupos;
    $plano = modulo_distribuido_grupos(['plano' => $conta['plano'] ?? null])['plano'] ?? [];
    if ($plano) $saida['plano'] = $plano;
    return $saida;
}

/** REQ-319: `group id => [language => name]`, with everything else left out. Plain text: the screen escapes it. */
function modulo_distribuido_grupos($grupos) {
    $limpos = [];
    foreach (array_slice(is_array($grupos) ? $grupos : [], 0, 64, true) as $id => $nomes) {
        if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $id) || !is_array($nomes)) continue;
        foreach (array_slice($nomes, 0, 16, true) as $idioma => $nome) {
            if (!is_string($idioma) || !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/iD', $idioma)
                || !is_string($nome) || !mb_check_encoding($nome, 'UTF-8') || trim($nome) === '') continue;
            $limpos[$id][$idioma] = mb_substr(trim($nome), 0, 120, 'UTF-8');
        }
    }
    return $limpos;
}

/**
 * req-216 (customer): the account state and the plan's modules, asked to the central over the
 * signed channel and kept here. Refreshed at most every MODULO_DISTRIBUIDO_CONTA_TTL seconds; when
 * the central does not answer, the last known state stays. A module that has been in the plan once
 * stays in `ativados`: unpaid bills take the panel away, never the running site.
 *
 * REQ-386: while `$GLOBALS['_MODULO_DISTRIBUIDO_CONTA_SEM_REDE']` is set (a cron task, under its lock), an
 * expired but known state is used as it is, and modulo_distribuido_conta_renovar() refreshes it later.
 *
 * @param array $opcoes 'forcar' => true ignores the cache; 'renovar' => true ignores only the memory of
 *                      this process and an expired state; 'transporte' and 'pdo' for tests.
 * @return array{estado: string, modulos: string[], ativados: string[], destino: ?string, atualizado_em: int, conhecido: bool}
 */
function modulo_distribuido_conta_local(array $opcoes = []) {
    static $memoria = null;
    if ($memoria !== null && empty($opcoes['forcar']) && empty($opcoes['renovar'])) return $memoria;

    $vazio = ['estado' => 'ativo', 'modulos' => [], 'ativados' => [], 'destino' => null, 'atualizado_em' => 0,
        'valido_ate' => 0, 'conhecido' => false, 'grupos' => [], 'plano' => []];
    $app = (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    $secret = (string)modulo_distribuido_config_get('modulo-distribuido.secret', '');
    if ($app === '' || $secret === '') return $memoria = $vazio;

    try { $pdo = $opcoes['pdo'] ?? modulo_distribuido_pdo(); } catch (\Throwable $e) { return $memoria = $vazio; }
    // Mesmo tamanho dos demais identificadores da tabela (64); o `kind` separa do resto.
    $id = hash('sha256', 'conta|' . $app);
    $guardado = null;
    try {
        $stmt = $pdo->prepare('SELECT payload FROM distributed_exchanges WHERE id=? AND kind=?');
        $stmt->execute([$id, 'conta']);
        $guardado = json_decode((string)$stmt->fetchColumn(), true);
    } catch (\Throwable $e) {
        $guardado = null;
    }
    $atual = is_array($guardado) ? array_merge($vazio, $guardado) : $vazio;
    if (empty($opcoes['forcar']) && $atual['conhecido'] && $atual['valido_ate'] > time()) return $memoria = $atual;
    if (empty($opcoes['forcar']) && empty($opcoes['renovar']) && $atual['conhecido']
        && !empty($GLOBALS['_MODULO_DISTRIBUIDO_CONTA_SEM_REDE'])) {
        $GLOBALS['_MODULO_DISTRIBUIDO_CONTA_VENCIDA'] = true;
        return $memoria = $atual;
    }

    $config = modulo_distribuido_canal_distribuido([], ['slug' => MODULO_DISTRIBUIDO_SLUG_CONTA]);
    if (isset($opcoes['transporte'])) $config['transporte'] = $opcoes['transporte'];
    $config['timeout'] = (int)($opcoes['timeout'] ?? 5);
    $payload = ['modulo' => MODULO_DISTRIBUIDO_SLUG_CONTA, 'app_id' => $app, 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))];
    $resposta = modulo_distribuido_enviar($payload, array_merge($config, ['acao' => 'estado']));
    $envelope = $resposta['data'] ?? [];
    $corpo = isset($envelope['body']) ? base64_decode((string)$envelope['body'], true) : false;
    $dados = $corpo === false ? false : modulo_distribuido_validar_envelope($corpo, $envelope['signature'] ?? '', $secret, MODULO_DISTRIBUIDO_SLUG_CONTA, $pdo);

    if (is_array($dados) && in_array($dados['estado'] ?? null, MODULO_DISTRIBUIDO_ESTADOS, true)) {
        $modulos = array_values(array_filter((array)($dados['modulos'] ?? []), 'is_string'));
        $atual = [
            'estado' => $dados['estado'],
            'modulos' => $modulos,
            'ativados' => array_values(array_unique(array_merge((array)$atual['ativados'], $modulos))),
            'destino' => is_string($dados['destino'] ?? null) ? $dados['destino'] : null,
            'atualizado_em' => time(),
            'valido_ate' => time() + MODULO_DISTRIBUIDO_CONTA_TTL,
            'conhecido' => true,
            'consulta_ok' => true,
            'grupos' => modulo_distribuido_grupos($dados['grupos'] ?? null),
            'plano' => modulo_distribuido_grupos(['plano' => $dados['plano'] ?? null])['plano'] ?? [],
        ];
    } else {
        // The central did not answer (or answered something unsigned): keep the last known state
        // and try again in a minute, so a slow central does not slow every page down.
        $atual['valido_ate'] = time() + 60;
        $atual['consulta_ok'] = false;
        if (!$atual['conhecido']) {
            $env = (array)modulo_distribuido_config_get('modulo-distribuido.modules', []);
            $atual['modulos'] = $atual['ativados'] = array_values($env);
        }
    }
    try {
        $stmt = $pdo->prepare('REPLACE INTO distributed_exchanges (id,kind,payload,expires_at,consumed) VALUES (?,?,?,?,1)');
        // The sweep of expired exchanges must never take this row: it carries the activated modules.
        $stmt->execute([$id, 'conta', json_encode($atual), time() + 315360000]);
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: account cache not written');
    }
    return $memoria = $atual;
}

/**
 * REQ-386: refreshes the account state when this process used an expired one (see modulo_distribuido_conta_local).
 *
 * @return bool|null null when there is nothing to refresh; false when the central did not answer.
 */
function modulo_distribuido_conta_renovar(array $opcoes = []): ?bool {
    if (empty($GLOBALS['_MODULO_DISTRIBUIDO_CONTA_VENCIDA'])) return null;
    $GLOBALS['_MODULO_DISTRIBUIDO_CONTA_VENCIDA'] = false;
    $conta = modulo_distribuido_conta_local(['renovar' => true] + $opcoes);
    return ($conta['consulta_ok'] ?? false) === true;
}

/** req-216: account state of this installation (`ativo` where nothing says otherwise). */
function modulo_distribuido_conta_estado() {
    $conta = modulo_distribuido_conta_local();
    return in_array($conta['estado'], MODULO_DISTRIBUIDO_ESTADOS, true) ? $conta['estado'] : 'ativo';
}

/** req-216: may this site take a new sale (order, subscription)? Not when the account is suspended or closed. */
function modulo_distribuido_aceita_venda_nova() {
    return !in_array(modulo_distribuido_conta_estado(), ['suspenso', 'encerrado'], true);
}

/** Empty string means enabled, a nonce means paused, null means the state could not be read. */
function modulo_distribuido_pausa_local($pdo = null): ?string {
    $app = (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    if ($app === '') return null;
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
        $stmt = $pdo->prepare("SELECT payload FROM distributed_exchanges WHERE id=? AND kind='panel-pause'");
        $stmt->execute([hash('sha256', 'panel-pause|' . $app)]);
        return (string)$stmt->fetchColumn();
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: panel state not read');
        return null;
    }
}

/** A callback can only resume the exact pause that the administrator started reconnecting. */
function modulo_distribuido_pausa_gravar(?string $retomar = null, $pdo = null): bool {
    $app = (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    if ($app === '' || $retomar === '') return false;
    $id = hash('sha256', 'panel-pause|' . $app);
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
        if ($retomar !== null) {
            $stmt = $pdo->prepare("UPDATE distributed_exchanges SET payload='' WHERE id=? AND kind='panel-pause' AND payload=?");
            $stmt->execute([$id, $retomar]);
            return $stmt->rowCount() === 1;
        }
        $stmt = $pdo->prepare("REPLACE INTO distributed_exchanges (id,kind,payload,expires_at,consumed) VALUES (?,'panel-pause',?,2147483647,1)");
        if (!$stmt->execute([$id, bin2hex(random_bytes(32))])) return false;
        // REQ-336: "Desconectar" encerra a conexão da instalação, não só a deste navegador.
        return modulo_distribuido_bundle_apagar($pdo);
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: panel state not written');
        return false;
    }
}

/** Revalidate even an already open panel, so a pause affects other browsers immediately. */
function modulo_distribuido_painel_remoto_ativo(array $instalacao, string $app): bool {
    $slug = MODULO_DISTRIBUIDO_SLUG_CONTA;
    $nonce = bin2hex(random_bytes(16));
    $resposta = modulo_distribuido_enviar(['modulo' => $slug, 'timestamp' => time(), 'nonce' => $nonce, 'painel' => true],
        ['slug' => $slug, 'endpoint' => $instalacao['url'] . '/_api', 'secret' => $instalacao['secret'],
            'peer' => $app, 'acao' => 'ping', 'timeout' => 5]);
    // Older installations answer this existing ping without a panel state.
    if (($resposta['data']['pong'] ?? false) === true && ($resposta['data']['modulo'] ?? '') === $slug) return true;
    $dados = modulo_distribuido_envelope_resposta($resposta, $instalacao['secret'], null);
    return ($dados['pedido'] ?? '') === $nonce && ($dados['painel_ativo'] ?? false) === true;
}

/** Ends the cookie session dedicated to the iframe through a one-use, signed request. */
function modulo_distribuido_logout_url(): string {
    $app = (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    $central = (string)modulo_distribuido_config_get('modulo-distribuido.central-url', '');
    $secret = (string)modulo_distribuido_config_get('modulo-distribuido.secret', '');
    if ($app === '' || $central === '' || $secret === '') return '';
    $dados = modulo_distribuido_envelope_assinado(['app_id' => $app, 'acao' => 'signout'], $secret);
    return rtrim($central, '/') . '/_distributed/signout/?' . http_build_query(['app_id' => $app] + $dados);
}

/** Middleware for the distributed overlay, before the local page/permission router. */
function modulo_distribuido_proxy_rota() {
    global $_GESTOR;
    $modulos = modulo_distribuido_modulos_locais();
    $caminho = $_GESTOR['caminho'] ?? [];
    $slug = $caminho[0] ?? '';
    if ($slug === '_distributed' && ($caminho[1] ?? '') === 'callback') {
        modulo_distribuido_cabecalhos_frame();
        $pendente = gestor_sessao_variavel('distributed-login');
        $operador = modulo_distribuido_operador_local();
        if (!is_array($pendente) || ($pendente['expires_at'] ?? 0) < time()
            || ($operador['perfil'] ?? null) !== 'administradores'
            || !is_string($_GET['state'] ?? null) || !hash_equals($pendente['state'], $_GET['state'])
            || ($pendente['modulo'] ?? '') !== ($_GET['modulo'] ?? '')) modulo_distribuido_indisponivel(true);
        $reconexao = $pendente['reconexao'] ?? '';
        if (modulo_distribuido_pausa_local() !== $reconexao) modulo_distribuido_indisponivel(true);
        $config = modulo_distribuido_canal_distribuido([], ['slug' => $pendente['modulo']]);
        $payload = ['modulo' => $config['slug'], 'app_id' => modulo_distribuido_config_get('modulo-distribuido.app-id'),
            'code' => $_GET['code'] ?? '', 'state' => $pendente['state'], 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))];
        $resposta = modulo_distribuido_enviar($payload, array_merge($config, ['acao' => 'exchange']));
        $envelope = $resposta['data'] ?? [];
        $corpo = isset($envelope['body']) ? base64_decode($envelope['body'], true) : false;
        $tokens = $corpo === false ? false : modulo_distribuido_validar_envelope($corpo, $envelope['signature'] ?? '', $config['secret'], $config['slug']);
        if (!$tokens || ($tokens['state'] ?? '') !== $pendente['state'] || empty($tokens['access_token'])) modulo_distribuido_indisponivel();
        if ($reconexao !== '' && !modulo_distribuido_pausa_gravar($reconexao)) modulo_distribuido_indisponivel(true);
        if (!modulo_distribuido_persistir_token('modulo-distribuido-token', $tokens)) modulo_distribuido_indisponivel(true);
        gestor_sessao_variavel_del('distributed-login');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        // REQ-315: signed in inside the iframe; the frame itself continues to the module.
        gestor_redirecionar((!empty($pendente['embutido']) ? '_distributed/frame/' : '') . $pendente['retorno']);
    }
    if ($slug === '_distributed' && ($caminho[1] ?? '') === 'frame') modulo_distribuido_frame(array_slice($caminho, 2));
    if ($slug === '_distributed' && ($caminho[1] ?? '') === 'login') {
        // Way out for a browser that blocks cookies in the iframe: the official sign-in in its own tab.
        $alvo = (string)($caminho[2] ?? '');
        if (!in_array($alvo, $modulos, true)) { http_response_code(404); exit; }
        $operador = modulo_distribuido_operador_local();
        if (!$operador || $operador['perfil'] !== 'administradores') { http_response_code(403); exit; }
        $pausa = modulo_distribuido_pausa_local();
        if ($pausa === null) modulo_distribuido_indisponivel(true);
        $url = modulo_distribuido_login_url(modulo_distribuido_canal_distribuido([], ['slug' => $alvo]),
            modulo_distribuido_rota_local($alvo), false, $pausa);
        if (!$url) modulo_distribuido_indisponivel();
        gestor_redirecionar($url, '', true);
    }
    $rota = modulo_distribuido_rota_distribuida($caminho);
    if (!$rota) return false;
    $operador = modulo_distribuido_operador_local();
    if ($operador && !modulo_distribuido_operador_autorizado($operador, $rota[0])) {
        gestor_incluir_biblioteca('interface');
        interface_alerta(['redirect' => true,
            'msg' => gestor_variaveis(['modulo' => 'usuarios', 'id' => 'alert-without-permission'])]);
        $destino = gestor_perfil_pagina_inicial(gestor_usuario()['id_usuarios_perfis'] ?? 0);
        if (trim($destino, '/') === implode('/', $caminho)) $destino = 'dashboard/';
        gestor_redirecionar($destino, '_gestor_md_alerta=1');
    }
    // REQ-315: every distributed panel opens inside this site's own administrative layout. The router
    // renders the frame as one more protected page, so the local session and menu stay in charge.
    $consulta = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') ? modulo_distribuido_consulta_canonica($_GET) : '';
    $_GESTOR['distributed-shell'] = ['slug' => $rota[0], 'src' => modulo_distribuido_frame_url($rota, $consulta)];
    return true;
}

/** Scopes of a module folder that only exists here because the module is distributed. */
const MODULO_DISTRIBUIDO_ESCOPOS_COPIA = ['distributed-execution', 'distributed-module'];

/**
 * REQ-315: does this site have a module of its own with the identifier of a distributed one? The local
 * module always keeps its address; the distributed one answers under `/distribuido/<slug>/`.
 */
function modulo_distribuido_colide($slug) {
    global $_GESTOR;
    if ((string)modulo_distribuido_config_get('modulo-distribuido.app-id', '') === '') return false; // só em site de cliente
    $manifesto = modulo_distribuido_resolver_manifesto(($_GESTOR['modulos-path'] ?? '') . $slug . '/' . $slug . '.json');
    return is_array($manifesto) && !in_array($manifesto['scope'] ?? '', MODULO_DISTRIBUIDO_ESCOPOS_COPIA, true);
}

/** Address of a distributed module at this site, without the leading slash. */
function modulo_distribuido_rota_local($slug) {
    return (modulo_distribuido_colide($slug) ? 'distribuido/' : '') . $slug . '/';
}

/** Path of the request as the distributed route (`[slug, ...]`), or false when this site answers by itself. */
function modulo_distribuido_rota_distribuida(array $caminho) {
    global $_GESTOR;
    $modulos = modulo_distribuido_modulos_locais();
    $namespace = ($caminho[0] ?? '') === 'distribuido' && in_array($caminho[1] ?? '', $modulos, true);
    if ($namespace) $caminho = array_slice($caminho, 1);
    $slug = $caminho[0] ?? '';
    if (!in_array($slug, $modulos, true)) return false;
    if (!$namespace && modulo_distribuido_colide($slug)) return false;
    // req-215: a module whose execution copy declares it has no panel is served by this site itself.
    $copia = modulo_distribuido_resolver_manifesto(($_GESTOR['modulos-path'] ?? '') . $slug . '/' . $slug . '.json');
    if (is_array($copia) && ($copia['scope'] ?? '') === 'distributed-execution' && ($copia['panel'] ?? true) === false) return false;
    return array_values($caminho);
}

/** Local address the universal iframe loads; the marker dispenses the cross-site bounce. */
function modulo_distribuido_frame_url(array $rota, $consulta = '') {
    global $_GESTOR;
    return ($_GESTOR['url-raiz'] ?? '/') . '_distributed/frame/' . implode('/', array_map('rawurlencode', $rota)) . '/?'
        . ($consulta !== '' ? $consulta . '&' : '') . '_gestor_md=1';
}

/** Use the local module ID, including the same namespace used by menu items on collision. */
function modulo_distribuido_perfil_modulos($perfil) {
    if (!is_string($perfil) || $perfil === '' || $perfil === 'anonimo') return [];
    $linhas = banco_select(['tabela' => 'usuarios_perfis_modulos', 'campos' => ['modulo'],
        'extra' => "WHERE perfil='" . banco_escape_field($perfil) . "'" . gestor_perfil_permissao_sql(gestor_usuario())]);
    return array_column((array)$linhas, 'modulo');
}

function modulo_distribuido_operador_local() {
    if (!function_exists('gestor_permissao_token') || !gestor_permissao_token()) return null;
    $usuario = gestor_usuario();
    if (empty($usuario['id_usuarios']) || empty($usuario['perfil_slug'])) return null;
    return ['id' => (int)$usuario['id_usuarios'], 'email' => (string)($usuario['email'] ?? ''), 'perfil' => $usuario['perfil_slug']];
}

function modulo_distribuido_operador_autorizado(array $operador, string $slug): bool {
    return $operador['perfil'] === 'administradores'
        || in_array(modulo_distribuido_menu_item($slug)['id'], modulo_distribuido_perfil_modulos($operador['perfil']), true);
}

/** Virtual permission rows use <local-module-id>:<operation-slug>. */
function modulo_distribuido_operacoes_locais($perfil, $id) {
    $linhas = banco_select(['tabela' => 'usuarios_perfis_modulos_operacoes', 'campos' => ['operacao'],
        'extra' => "WHERE perfil='" . banco_escape_field($perfil) . "'" . gestor_perfil_permissao_sql(gestor_usuario(), 'operacao')]);
    $prefixo = $id . ':';
    $operacoes = [];
    foreach (array_column((array)$linhas, 'operacao') as $idOperacao) {
        if (str_starts_with($idOperacao, $prefixo)) $operacoes[] = substr($idOperacao, strlen($prefixo));
    }
    return array_values(array_unique(array_filter($operacoes, 'modulo_distribuido_slug_operacao')));
}

/** Return the built-in state or HTML from a trusted project listener. */
function modulo_distribuido_fallback($estado, array $contexto) {
    gestor_incluir_biblioteca('hooks');
    $resultado = hook_apply_filters('modulo-distribuido', 'fallback.renderizar', $estado, $contexto);
    if (is_array($resultado) && is_string($resultado['html'] ?? null)) {
        http_response_code($estado === 'sem-permissao' ? 403 : 503);
        header('Cache-Control: no-store');
        echo $resultado['html'];
        exit;
    }
    return in_array($resultado, ['login', 'sem-permissao', 'indisponivel'], true) ? $resultado : $estado;
}

function modulo_distribuido_fallback_exibir($estado, $delegado = false) {
    if ($estado === 'indisponivel') modulo_distribuido_indisponivel($delegado);
    http_response_code(403);
    header('Cache-Control: no-store');
    echo modulo_distribuido_shell('sem-permissao');
    exit;
}

/**
 * REQ-315: what the iframe shows, decided by the central: its sign-in, the module or the account portal.
 * Runs inside the iframe, so no answer of it ever touches the parent window.
 */
function modulo_distribuido_frame(array $rota, array $opcoes = []) {
    $slug = $rota[0] ?? '';
    modulo_distribuido_cabecalhos_frame();
    header('Cache-Control: no-store');
    if (!in_array($slug, modulo_distribuido_modulos_locais(), true)) { http_response_code(404); exit; }
    $operador = modulo_distribuido_operador_local();
    $perfil = $operador['perfil'] ?? null;
    $delegado = $perfil !== 'administradores';
    $id = modulo_distribuido_menu_item($slug)['id'];
    if (!$operador || !modulo_distribuido_operador_autorizado($operador, $slug)) modulo_distribuido_fallback_exibir('sem-permissao', true);
    $config = modulo_distribuido_canal_distribuido([], ['slug' => $slug] + $opcoes);
    $consulta = modulo_distribuido_consulta_canonica($_GET);
    $caminho = implode('/', $rota) . '/';
    $contexto = ['modulo' => $slug, 'perfil' => $perfil, 'operador_local' => $operador, 'delegado' => $delegado];
    if (modulo_distribuido_pausa_local($opcoes['pdo'] ?? null) !== '') modulo_distribuido_indisponivel(true);
    $conta = modulo_distribuido_conta_local($opcoes);
    if ($conta['estado'] === 'encerrado') {
        if ($delegado) modulo_distribuido_indisponivel(true);
        modulo_distribuido_portal_responder($conta, null);
    }
    $chaveToken = 'modulo-distribuido-token';
    $pdoSessao = $opcoes['pdo'] ?? null;
    $transporteSessao = $opcoes['transporte'] ?? null;
    $sessao = $delegado ? ['estado' => 'ativo', 'token' => '']
        : modulo_distribuido_resolver_token_sessao($chaveToken, $slug, '', $pdoSessao, $transporteSessao);
    if ($sessao['estado'] !== 'ativo') {
        modulo_distribuido_frame_fallback($sessao['estado'], $contexto + ['motivo' => 'sessao'], $config, $caminho, $consulta);
    }
    $base = ['modulo' => $slug, 'app_id' => modulo_distribuido_config_get('modulo-distribuido.app-id'), 'token' => $sessao['token'],
        'linguagem' => (string)($GLOBALS['_GESTOR']['linguagem-codigo'] ?? ''),
        'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))];
    if ($delegado) $base += ['delegado' => true, 'operador_local' => $operador,
        'operacoes_permitidas' => modulo_distribuido_operacoes_locais($perfil, $id)];
    $dados = modulo_distribuido_frame_ticket($config, $base, $caminho, $consulta, $delegado);
    if (!$delegado && $dados['estado'] === 'login') {
        // O Central pode recusar um access token antes do prazo calculado no cliente.
        $sessao = modulo_distribuido_resolver_token_sessao($chaveToken, $slug, $base['token'], $pdoSessao, $transporteSessao);
        if ($sessao['estado'] !== 'ativo') {
            modulo_distribuido_frame_fallback($sessao['estado'], $contexto + ['motivo' => 'sessao'], $config, $caminho, $consulta);
        }
        $base = array_replace($base, ['token' => $sessao['token'], 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))]);
        $dados = modulo_distribuido_frame_ticket($config, $base, $caminho, $consulta, false);
        if ($dados['estado'] === 'login') $dados['estado'] = 'indisponivel';
    }
    if ($dados['estado'] === 'indisponivel') {
        modulo_distribuido_frame_fallback('indisponivel', $contexto + ['motivo' => 'conexao'], $config, $caminho, $consulta);
    }
    $painel = $dados['estado'] === 'iframe';
    $ticket = $dados['ticket'] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/D', (string)$ticket)) {
        modulo_distribuido_frame_fallback($painel ? 'indisponivel' : 'sem-permissao',
            $contexto + ['motivo' => $painel ? 'ticket' : 'permissao'], $config, $caminho, $consulta);
    }
    gestor_redirecionar(rtrim($config['central-url'], '/') . ($painel ? '/_distributed/embed/?' : '/_distributed/portal/?')
        . http_build_query(['ticket' => $ticket, 'app_id' => $base['app_id'], 'modulo' => $slug]), '', true);
}

function modulo_distribuido_frame_ticket(array $config, array $base, $caminho, $consulta, $delegado) {
    $resposta = modulo_distribuido_enviar($base + ['route' => $caminho, 'query' => $consulta, 'resolver_frame' => true],
        array_merge($config, ['acao' => 'iframe-ticket']));
    if (!$delegado && ($resposta['message'] ?? '') === 'distributed-route-denied') {
        // A Central anterior à REQ-318 recusa o ticket antes de indicar login ou portal.
        $guarda = modulo_distribuido_middleware_permissao($config, $base['token']);
        if (($guarda['resposta']['status'] ?? '') === 'error') return ['estado' => 'indisponivel'];
        if ($guarda['estado'] === 'login') return ['estado' => 'login'];
        if ($guarda['estado'] === 'sem-permissao') {
            $resposta = modulo_distribuido_enviar(array_replace($base, ['nonce' => bin2hex(random_bytes(16))]),
                array_merge($config, ['acao' => 'portal-ticket']));
            return ['estado' => 'portal', 'ticket' => $resposta['data']['ticket'] ?? ''];
        }
        return ['estado' => 'iframe'];
    }
    if (!$delegado && ($resposta['status'] ?? '') === 'error') {
        return ['estado' => 'indisponivel'];
    }
    $dados = $resposta['data'] ?? [];
    return ['estado' => $dados['estado'] ?? 'iframe', 'ticket' => $dados['ticket'] ?? ''];
}

function modulo_distribuido_frame_fallback($estado, array $contexto, array $config, $caminho, $consulta) {
    $estado = modulo_distribuido_fallback($estado, $contexto);
    if ($estado === 'login') {
        $url = modulo_distribuido_login_url($config, $caminho . ($consulta !== '' ? '?' . $consulta : ''), true);
        if ($url) gestor_redirecionar($url, '', true);
        $estado = 'indisponivel';
    }
    modulo_distribuido_fallback_exibir($estado, $contexto['delegado']);
}

/** Headers of a document shown in an iframe of `$ancestrais` and of nobody else. */
function modulo_distribuido_cabecalhos_frame($ancestrais = "'self'") {
    header_remove('X-Frame-Options');
    header('Content-Security-Policy: ' . modulo_distribuido_csp_frame(modulo_distribuido_config_get('security.csp', ''), $ancestrais));
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
}

function modulo_distribuido_csp_frame($csp, $ancestrais) {
    $csp = trim((string)preg_replace('/(?:^|;)\s*frame-ancestors\s+[^;]*/i', '', (string)$csp), '; ');
    return ($csp !== '' ? $csp . '; ' : '') . 'frame-ancestors ' . $ancestrais;
}

/**
 * REQ-315: address to repeat the request from this site itself, or ''. The central comes back to the
 * iframe through a cross-site redirect, which carries no `SameSite=Lax` cookie: before any session is
 * opened, the document reloads itself and the cookies come along.
 */
function modulo_distribuido_ressalto(array $caminho, array $get, array $server) {
    if ((string)modulo_distribuido_config_get('modulo-distribuido.app-id', '') === ''
        || ($caminho[0] ?? '') !== '_distributed' || !in_array($caminho[1] ?? '', ['frame', 'callback'], true)
        || !empty($get['_gestor_md']) || ($server['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin') return '';
    $uri = (string)($server['REQUEST_URI'] ?? '');
    if ($uri === '' || $uri[0] !== '/' || strpos($uri, '//') === 0 || strpos($uri, '\\') !== false) return '';
    return $uri . (strpos($uri, '?') === false ? '?' : '&') . '_gestor_md=1';
}

/** REQ-315: the distributed frame as a page of the router, with this site's administrative layout. */
function modulo_distribuido_pagina_moldura() {
    global $_GESTOR;
    $moldura = $_GESTOR['distributed-shell'];
    $componente = gestor_componente(['id' => 'modulo-distribuido-app', 'return_css' => true]);
    $item = modulo_distribuido_menu_item($moldura['slug']);
    $textos = modulo_distribuido_textos(null, ['c2f-md-iframe-title' => htmlspecialchars($item['nome'], ENT_QUOTES, 'UTF-8')]);
    $_GESTOR['opcao'] = '';
    $_GESTOR['distributed-menu-ativo'] = $item['id'];
    gestor_pagina_javascript_incluir(recursos_tag_js('global/distributed-frame.js', gestor_asset_version('global'),
        modulo_distribuido_moldura_atributos($moldura['slug'])));
    return [['id' => 'modulo-distribuido-moldura', 'id_paginas' => 0, 'caminho' => null, 'layout_id' => 'layout-administrativo-tailwind',
        'layouts_users_profiles' => '', 'html' => modulo_distribuido_render_componente($componente['html'] ?? '', 'iframe',
            htmlspecialchars($moldura['src'], ENT_QUOTES, 'UTF-8'), $textos),
        'html_extra_head' => '', 'css' => $componente['css'] ?? '', 'css_precompiled' => '', 'css_compiled' => '', 'modulo' => '', 'plugin' => '',
        'opcao' => '', 'sem_permissao' => null, 'nome' => $item['nome'], 'framework_css' => 'tailwindcss', 'imagem_destaque' => '',
        'og_titulo' => '', 'og_descricao' => '', 'meta_descricao' => '', 'meta_keywords' => '']];
}

/**
 * REQ-338: attributes of the frame's script at this site. `distributed-shell` is the address, in the
 * current language, under which the distributed panel answers: the iframe shows its links there, so a
 * new tab opens the same screen inside this site's layout. REQ-358: the clean `[lang/]<slug>/<route>`
 * when no local module has the slug; `[lang/]distribuido/<slug>/<route>` only on a collision (the old
 * `distribuido/` address keeps resolving as an alias either way).
 */
function modulo_distribuido_moldura_atributos($slug) {
    global $_GESTOR;
    $h = static function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
    // Resolve the picker against the actual origin of the enclosing page, including domain aliases.
    $raiz = $_GESTOR['url-raiz'] ?? '/';
    return 'defer data-distributed-picker="' . $h($raiz . 'admin-arquivos/') . '"'
        . ' data-distributed-shell="' . $h($raiz . (modulo_distribuido_colide($slug) ? 'distribuido/' : '')) . '"'
        . ' data-distributed-slug="' . $h($slug) . '"';
}

/** How a distributed module is shown at this site, from the optional `menu` of the catalog. */
function modulo_distribuido_menu_item($slug) {
    global $_GESTOR;
    $menu = modulo_distribuido_catalogo_local()['menu'][$slug] ?? [];
    $menu = is_array($menu) ? $menu : [];
    $nome = $menu['nome'] ?? '';
    if (is_array($nome)) $nome = $nome[$_GESTOR['linguagem-codigo'] ?? 'pt-br'] ?? ($nome['pt-br'] ?? '');
    if (!is_string($nome) || trim($nome) === '') $nome = ucwords(str_replace(['-', '_'], ' ', $slug));
    $colide = modulo_distribuido_colide($slug);
    // `rota` só escolhe uma tela dentro do próprio módulo.
    $rota = is_string($menu['rota'] ?? null) ? trim($menu['rota'], '/') : $slug;
    if (!preg_match('~^' . preg_quote($slug, '~') . '(?:/[a-z0-9_-]+)*$~D', $rota)) $rota = $slug;
    $texto = static function ($chave, $padrao) use ($menu) {
        return is_string($menu[$chave] ?? null) && preg_match('/^[a-z0-9 _-]{1,64}$/iD', $menu[$chave]) ? $menu[$chave] : $padrao;
    };
    $cover = is_string($menu['cover'] ?? null) && preg_match('#^[a-z0-9][a-z0-9/_.-]*\.(?:webp|png|jpe?g|svg)$#iD', $menu['cover'])
        && strpos($menu['cover'], '..') === false ? $menu['cover'] : '';
    return ['id' => ($colide ? 'distribuido-' : '') . $slug, 'slug' => $slug, 'origin' => 'distributed',
        'nome' => mb_substr(trim($nome), 0, 120) . ($colide ? ' (Conn2Flow)' : ''), 'grupo' => $texto('grupo', ''),
        'icone' => $texto('icone', 'package'), 'cover' => $cover, 'caminho' => ($colide ? 'distribuido/' : '') . $rota . '/'];
}

/**
 * REQ-315: distributed modules this site lists, by the plan the central informed (`modulos`). The filter
 * `modulo-distribuido` / `menu.modulos` is the hook for other origins (e.g. `central-widget`).
 */
function modulo_distribuido_modulos_menu($conta = null, $filtro = 'hook_apply_filters', $perfil = null, $permissoes = null) {
    global $_GESTOR;
    $locais = modulo_distribuido_modulos_locais();
    if (!$locais || (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '') === '') return [];
    $perfil = $perfil ?? (gestor_usuario()['perfil_slug'] ?? null);
    if (!is_string($perfil) || $perfil === '' || $perfil === 'anonimo') return [];
    $permissoes = $permissoes ?? ($perfil === 'administradores' ? [] : modulo_distribuido_perfil_modulos($perfil));
    $conta = is_array($conta) ? $conta : modulo_distribuido_conta_local();
    $itens = [];
    foreach (array_unique(array_intersect($locais, (array)($conta['modulos'] ?? []))) as $slug) {
        $copia = modulo_distribuido_resolver_manifesto(($_GESTOR['modulos-path'] ?? '') . $slug . '/' . $slug . '.json');
        if (is_array($copia) && ($copia['scope'] ?? '') === 'distributed-execution' && ($copia['panel'] ?? true) === false) continue;
        $item = modulo_distribuido_menu_item($slug);
        if ($perfil === 'administradores' || in_array($item['id'], $permissoes, true)) $itens[] = $item;
    }
    if ($filtro === 'hook_apply_filters') gestor_incluir_biblioteca('hooks');
    if (is_callable($filtro)) {
        $autorizados = array_column($itens, null, 'id');
        $filtrados = call_user_func($filtro, 'modulo-distribuido', 'menu.modulos', $itens);
        if (is_array($filtrados)) {
            $itens = array_values(array_filter($filtrados, static function ($item) use ($autorizados, $perfil) {
                if (($item['origin'] ?? null) !== 'distributed') return $perfil === 'administradores';
                $original = $autorizados[$item['id'] ?? ''] ?? null;
                return $original && ($item['slug'] ?? null) === $original['slug'] && ($item['caminho'] ?? null) === $original['caminho'];
            }));
        }
        $filtrados = call_user_func($filtro, 'modulo-distribuido', 'menu.filtrar', $itens, ['perfil' => $perfil]);
        if (is_array($filtrados)) {
            $ids = array_column($filtrados, 'id');
            $itens = array_values(array_filter($itens, static fn ($item) => in_array($item['id'], $ids, true)));
        }
    }
    return $itens;
}

/**
 * REQ-315: adds the distributed modules to the lists the side menu and the Dashboard already walk
 * through (modules, permissions, root pages and groups).
 */
function modulo_distribuido_injetar_menu($perfil, &$modulos, &$permissoes, &$paginas, &$grupos, $itens = null) {
    $filtrarCentral = static function ($linhas, $campo) use ($perfil) {
        if (!is_array($linhas)) return $linhas;
        return array_values(array_filter($linhas, static fn ($linha) => modulo_distribuido_permitido_acesso_direto_central($linha[$campo] ?? '', $perfil)));
    };
    if ($perfil !== 'administradores') {
        $modulos = $filtrarCentral($modulos, 'id');
        $permissoes = $filtrarCentral($permissoes, 'modulo');
        $paginas = $filtrarCentral($paginas, 'modulo');
    }
    if (!is_string($perfil) || $perfil === '' || $perfil === 'anonimo') return;
    $permitidos = array_column((array)$permissoes, 'modulo');
    if (is_array($itens)) {
        if ($perfil !== 'administradores') $itens = array_filter($itens, static fn ($item) => in_array($item['id'], $permitidos, true));
    } else {
        $itens = modulo_distribuido_modulos_menu(null, 'hook_apply_filters', $perfil, $permitidos);
        if (is_array($modulos)) {
            $modulos = array_values(array_filter($modulos, static function ($modulo) {
                $id = $modulo['id'] ?? '';
                return $id === '' || !modulo_distribuido_rota_distribuida([$id]);
            }));
        }
    }
    if (!$itens) return;
    foreach (['modulos', 'permissoes', 'paginas', 'grupos'] as $lista) $$lista = is_array($$lista) ? $$lista : [];
    $idsGrupos = array_column($grupos, 'id');
    foreach ($itens as $item) {
        // Linha da cópia de execução (mesmo id, sem colisão): é o mesmo módulo, não aparece duas vezes.
        $modulos = array_values(array_filter($modulos, static function ($m) use ($item) { return ($m['id'] ?? '') !== $item['id']; }));
        $grupo = $item['grupo'] !== '' && in_array($item['grupo'], $idsGrupos, true) ? $item['grupo'] : 'modulos-distribuidos';
        if ($grupo === 'modulos-distribuidos' && !in_array($grupo, $idsGrupos, true)) {
            $rotulo = function_exists('gestor_variaveis') ? (string)gestor_variaveis(['id' => 'c2f-md-menu-group']) : '';
            $grupos[] = ['id' => $grupo, 'nome' => $rotulo, 'menu_label' => $rotulo, 'ordemMenu' => null];
            $idsGrupos[] = $grupo;
        }
        $modulos[] = ['id_modulos' => 0, 'modulo_grupo_id' => $grupo, 'id' => $item['id'], 'nome' => $item['nome'], 'titulo' => $item['nome'],
            'icone' => $item['icone'], 'icone2' => '', 'icone_tailwind' => $item['icone'], 'icone2_tailwind' => '', 'plugin' => '',
            'origin' => $item['origin'], 'cover' => $item['cover']];
        $permissoes[] = ['modulo' => $item['id']];
        array_unshift($paginas, ['modulo' => $item['id'], 'caminho' => $item['caminho']]);
    }
}

/** REQ-315: refresh of the account at the administrative sign-in; a slow central never blocks it. */
function modulo_distribuido_sincronizar_login(array $opcoes = []) {
    if ((string)modulo_distribuido_config_get('modulo-distribuido.app-id', '') === '') return false;
    try {
        modulo_distribuido_conta_local(['forcar' => true, 'timeout' => 3] + $opcoes);
        return true;
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: account not refreshed at sign-in');
        return false;
    }
}

function modulo_distribuido_shell($estado, $src = null, array $textosExtra = [], $parentUrl = null, $script = null) {
    global $_GESTOR;
    $componente = gestor_componente(['id' => 'modulo-distribuido-app', 'return_css' => true]);
    $textos = modulo_distribuido_textos(null, $textosExtra);
    $html = modulo_distribuido_render_componente($componente['html'] ?? '', $estado, $src, $textos);
    $shell = gestor_componente(['id' => 'modulo-distribuido-shell']);
    return str_replace(['#distributed-language#', '#distributed-title#', '#distributed-css#', '#distributed-content#', '#distributed-script#'],
        [htmlspecialchars($_GESTOR['linguagem-codigo'] ?? 'pt-br', ENT_QUOTES, 'UTF-8'),
         htmlspecialchars($textos['c2f-md-iframe-title'], ENT_QUOTES, 'UTF-8'), $componente['css'] ?? '', $html,
         $script ?? modulo_distribuido_script_ponte($parentUrl)], (string)$shell);
}

function modulo_distribuido_indisponivel($delegado = false) {
    http_response_code(503);
    header('Cache-Control: no-store');
    $mensagem = gestor_variaveis(['id' => 'c2f-md-unavailable']);
    $titulo = gestor_variaveis(['id' => 'c2f-md-unavailable-title']);
    echo $delegado ? modulo_distribuido_shell('portal', null, ['c2f-md-portal-state' => '', 'c2f-md-portal-message' => htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8'),
        'c2f-md-portal-title' => htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8'), 'c2f-md-iframe-title' => $titulo,
        'c2f-md-portal-modules' => '', 'c2f-md-portal-modules-hidden' => 'hidden', 'c2f-md-portal-url' => '', 'c2f-md-portal-link-hidden' => 'hidden'])
        : modulo_distribuido_shell('login', null, ['c2f-md-login-subtitle' => $mensagem]);
    exit;
}

/**
 * REQ-337: replaces every quoted value with '' in one linear pass, without PCRE. The former regex hit
 * the PCRE2 JIT stack limit from ~10 KB of literal (PHP 8.5) and the parser saw no table at all.
 * Backslash escapes and doubled quotes stay inside the literal; backtick identifiers are kept as
 * written. An unclosed quote or identifier returns false.
 */
function modulo_distribuido_sql_mascarar_literais($sql) {
    if (!is_string($sql)) return false;
    $tamanho = strlen($sql);
    $saida = '';
    $inicio = 0;
    $i = 0;
    while ($i < $tamanho) {
        $i += strcspn($sql, "'\"`", $i);
        if ($i >= $tamanho) break;
        $aspas = $sql[$i];
        $abertura = $i;
        $fechado = false;
        $parada = $aspas === '`' ? '`' : $aspas . '\\';
        for ($i++; $i < $tamanho; ) {
            $i += strcspn($sql, $parada, $i);
            if ($i >= $tamanho) break;
            if ($sql[$i] === '\\') { $i += 2; continue; }
            if (($sql[$i + 1] ?? '') === $aspas) { $i += 2; continue; }
            $fechado = true;
            break;
        }
        if (!$fechado) return false;
        $saida .= substr($sql, $inicio, $abertura - $inicio) . ($aspas === '`' ? substr($sql, $abertura, $i - $abertura + 1) : "''");
        $i++;
        $inicio = $i;
    }
    return $saida . substr($sql, $inicio);
}

/** Extract every CRUD table after masking values; schema-qualified names fail closed. */
function modulo_distribuido_sql_tabelas($sql) {
    if (!modulo_distribuido_sql_segura($sql)) return false;
    // REQ-337: no table found is a parse failure, never an empty list that reads as "no protected table".
    $mascara = modulo_distribuido_sql_mascarar_literais((string)$sql);
    if ($mascara === false) return false;
    if (preg_match_all('/`[^`]*`|\'\'|[A-Za-z_@$][A-Za-z0-9_$]*|\d+(?:\.\d+)?|\S/', $mascara, $m) === false) return false;
    $tokens = $m[0];
    $tabelas = [];
    // req-211: every table reference must be a plain name or a derived SELECT. Anything else after a
    // table keyword (parenthesized name, ODBC escape, TABLE statement) fails closed, and so does a
    // comma inside a table list, whatever its position among the joins.
    $profundidade = 0;
    $lista = [];
    $total = count($tokens);
    for ($i = 0; $i < $total; $i++) {
        $token = $tokens[$i];
        $palavra = strtoupper($token);
        if ($token === '(') { $profundidade++; continue; }
        if ($token === ')') {
            unset($lista[$profundidade]);
            if (--$profundidade < 0) return false;
            continue;
        }
        if ($token === ',') {
            if (!empty($lista[$profundidade])) return false;
            continue;
        }
        if ($token === '{' || $token === '}') return false;
        if (in_array($palavra, ['USING', 'TABLE', 'LATERAL', 'PARTITION', 'HANDLER'], true)) return false;
        if (in_array($palavra, ['WHERE', 'GROUP', 'ORDER', 'LIMIT', 'HAVING', 'UNION', 'SET', 'VALUES'], true)) {
            unset($lista[$profundidade]);
            continue;
        }
        // FOR UPDATE and ON DUPLICATE KEY UPDATE name no table.
        if ($palavra === 'UPDATE' && in_array(strtoupper($tokens[$i - 1] ?? ''), ['FOR', 'KEY'], true)) continue;
        if (!in_array($palavra, ['FROM', 'JOIN', 'STRAIGHT_JOIN', 'UPDATE', 'INTO'], true)) continue;
        $abreLista = $palavra === 'FROM' || $palavra === 'UPDATE';
        $proximo = $tokens[$i + 1] ?? '';
        if ($proximo === '(') {
            if (strtoupper($tokens[$i + 2] ?? '') !== 'SELECT') return false;
            if ($abreLista) $lista[$profundidade] = true;
            continue;
        }
        $nome = ($proximo !== '' && $proximo[0] === '`') ? substr($proximo, 1, -1) : $proximo;
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $nome) || ($tokens[$i + 2] ?? '') === '.') return false;
        $tabelas[] = $nome;
        if ($abreLista) $lista[$profundidade] = true;
        $i++;
    }
    if ($profundidade !== 0 || !$tabelas) return false;
    return array_values(array_unique($tabelas));
}

function modulo_distribuido_sql_autorizada($sql, array $tabelas) {
    $usadas = modulo_distribuido_sql_tabelas($sql);
    return is_array($usadas) && count($usadas) > 0 && count(array_diff($usadas, $tabelas)) === 0;
}

/** Route names in the prefix isolate concurrent browser tabs without changing modules. */
/** Static folders served outside the PHP tree; under the iframe prefix they go back to their own address. */
const MODULO_DISTRIBUIDO_PASTAS_ESTATICAS = ['vendor', 'favicon', 'images'];

function modulo_distribuido_prefixo_normalizar() {
    global $_GESTOR;
    $caminho = $_GESTOR['caminho'] ?? [];
    if (($caminho[0] ?? '') !== '_distributed' || ($caminho[1] ?? '') !== 'run') return;
    $id = $caminho[2] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/D', $id)) { http_response_code(403); exit; }
    $_GESTOR['distributed-context-id'] = $id;
    $_GESTOR['caminho'] = array_slice($caminho, 3);
    // API/gateway controllers dispatch before session validation and must never inherit a browser context.
    if (in_array($_GESTOR['caminho'][0] ?? '', ['_api', '_gateways', '_distributed'], true)) { http_response_code(403); exit; }
    $barra = substr($_GESTOR['caminho-total'] ?? '', -1) === '/' ? '/' : '';
    $_GESTOR['caminho-total'] = implode('/', $_GESTOR['caminho']) . $barra;
    // Public vendor assets may be served by the web server outside the PHP tree.
    // Keep their canonical origin so relative font URLs reach the same handler. req-218: the same for the
    // static images the layouts point to with `url-raiz` (the portal logo under `favicon/`, `images/`).
    if (in_array($_GESTOR['caminho'][0] ?? '', MODULO_DISTRIBUIDO_PASTAS_ESTATICAS, true)
        && !in_array('..', $_GESTOR['caminho'], true)
        && in_array(strtolower(pathinfo($_GESTOR['caminho-total'], PATHINFO_EXTENSION)),
            ['css', 'js', 'woff', 'woff2', 'ttf', 'eot', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
        // The router lowercases `caminho`; the file name keeps its case in the original address.
        $original = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $prefixo = '/_distributed/run/' . $id . '/';
        $destino = strpos($original, $prefixo) !== false ? str_replace($prefixo, '/', $original) : '';
        // Never another host: one leading slash, no scheme.
        if ($destino === '' || $destino[0] !== '/' || strpos($destino, '//') === 0 || strpos($destino, '\\') !== false) {
            $destino = rtrim($_GESTOR['url-raiz'], '/') . '/' . implode('/', array_map('rawurlencode', $_GESTOR['caminho']));
        }
        header('Location: ' . $destino);
        exit;
    }
    foreach (['url-raiz', 'url-full', 'url-full-http'] as $chave) {
        if (isset($_GESTOR[$chave])) $_GESTOR[$chave] = rtrim($_GESTOR[$chave], '/') . '/_distributed/run/' . $id . '/';
    }
}

function modulo_distribuido_cookie_contexto() {
    global $_GESTOR, $_CONFIG;
    $caminho = $_GESTOR['caminho'] ?? [];
    $ressalto = modulo_distribuido_ressalto($caminho, $_GET, $_SERVER);
    if ($ressalto !== '') {
        modulo_distribuido_cabecalhos_frame();
        echo '<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($ressalto, ENT_QUOTES, 'UTF-8') . '">';
        exit;
    }
    if (empty($_GESTOR['distributed-context-id'])
        && !(($caminho[0] ?? '') === '_distributed' && in_array($caminho[1] ?? '', ['embed', 'signin', 'signout', 'portal'], true))) return;
    $_GESTOR['distributed-cookie'] = true;
    foreach (['session-authname', 'cookie-authname', 'cookie-authprofile', 'cookie-verify'] as $chave) {
        $_CONFIG[$chave] .= '-distributed';
    }
}

function modulo_distribuido_slug_operacao($operacao): bool {
    return is_string($operacao) && preg_match('/^[a-z0-9_-]{1,128}$/D', $operacao) === 1;
}

/** Normalize the delegation only after the caller has authenticated the signed installation. */
function modulo_distribuido_escopo_delegado(array $dados) {
    $operador = $dados['operador_local'] ?? null;
    $operacoes = $dados['operacoes_permitidas'] ?? null;
    if (($dados['delegado'] ?? null) !== true || !is_array($operador)
        || !is_int($operador['id'] ?? null) || $operador['id'] < 1
        || !is_string($operador['email'] ?? null) || strlen($operador['email']) > 254
        || ($operador['email'] !== '' && !filter_var($operador['email'], FILTER_VALIDATE_EMAIL))
        || !modulo_distribuido_slug_operacao($operador['perfil'] ?? null)
        || !is_array($operacoes) || !array_is_list($operacoes) || count($operacoes) > 256) return false;
    foreach ($operacoes as $operacao) if (!modulo_distribuido_slug_operacao($operacao)) return false;
    return ['delegado' => true, 'operador_local' => array_intersect_key($operador, array_flip(['id', 'email', 'perfil'])),
        'operacoes_permitidas' => array_values(array_unique($operacoes))];
}

function modulo_distribuido_conta_delegada(array $dados, array $instalacao) {
    $conta = modulo_distribuido_conta($dados['app_id'], true);
    if (!$conta || $conta['estado'] === 'encerrado' || !in_array($dados['modulo'], $instalacao['modules'], true)
        || !in_array($dados['modulo'], $conta['modulos'] ?? $instalacao['modules'], true)) return null;
    return $conta;
}

/** A null result means the normal Gestor permission rules apply. */
function modulo_distribuido_acesso_delegado($modulo, $operacao = false): ?bool {
    $dados = modulo_distribuido_contexto();
    if (($dados['delegado'] ?? false) !== true) return null;
    return $modulo === $dados['modulo'] && ($operacao === false || in_array($operacao, $dados['operacoes_permitidas'], true));
}

/** Authorize the operation before dispatch. Multiplexed forms may declare their action via a hook. */
function modulo_distribuido_operacao_requisicao(array $pagina, array $pedido, $metodo, $raiz) {
    $modulo = (string)($pagina['modulo'] ?? '');
    $opcaoPagina = $pagina['opcao'] ?? '';
    $ajax = isset($pedido['ajax']);
    $opcao = $pedido['opcao'] ?? $opcaoPagina;
    if (!is_string($opcao) || ($opcao !== '' && !modulo_distribuido_slug_operacao($opcao))) return false;
    if ($opcao !== '' && $opcaoPagina !== '' && $opcao !== $opcaoPagina) return false;
    if ($ajax) {
        $operacao = $pedido['ajaxOpcao'] ?? '';
        if (!modulo_distribuido_slug_operacao($operacao) || str_starts_with($operacao, 'admin-topbar-')
            || isset($pedido['ajaxWidgets'])) return false;
        // REQ-354 (BL-062): a tabela da página raiz do módulo já autorizado se carrega por
        // `opcao=listar&ajaxOpcao=listar`. É leitura da própria página: não exige `listar` nas operações
        // delegadas (o chamador já exigiu acesso delegado ao módulo; outro módulo continua 403).
        if ($raiz && $opcaoPagina === '' && $opcao === 'listar' && $operacao === 'listar') return '';
        if ((!$raiz || $opcao !== $opcaoPagina) && $opcao !== '' && !modulo_distribuido_acesso_delegado($modulo, $opcao)) return false;
        return $operacao;
    }
    if (in_array($metodo, ['GET', 'HEAD'], true)) return $raiz && !isset($pedido['opcao']) ? '' : $opcao;
    if ($metodo !== 'POST' || $opcao === '' || !modulo_distribuido_acesso_delegado($modulo, $opcao)) return false;
    if (in_array($opcao, ['adicionar', 'editar', 'status', 'excluir', 'clonar'], true)) return $opcao;
    gestor_incluir_biblioteca('hooks');
    $operacao = hook_apply_filters('modulo-distribuido', 'operacao.resolver', false,
        ['modulo' => $modulo, 'opcao' => $opcao, 'metodo' => $metodo]);
    return modulo_distribuido_slug_operacao($operacao) ? $operacao : false;
}

function modulo_distribuido_central_rota() {
    global $_GESTOR, $_CONFIG;
    $caminho = $_GESTOR['caminho'] ?? [];
    if ($caminho === ['_distributed', 'signout']) {
        $app = $_GET['app_id'] ?? '';
        $instalacao = modulo_distribuido_instalacao($app, MODULO_DISTRIBUIDO_SLUG_CONTA);
        if (!$instalacao) { http_response_code(403); exit; }
        modulo_distribuido_cabecalhos_frame($instalacao['url']);
        if (!is_string($_GET['body'] ?? null) || !is_string($_GET['signature'] ?? null)) { http_response_code(403); exit; }
        $dados = modulo_distribuido_envelope_resposta(['data' => $_GET], $instalacao['secret'], null);
        if (($dados['app_id'] ?? null) !== $app || ($dados['acao'] ?? '') !== 'signout') { http_response_code(403); exit; }
        gestor_sessao_del();
        foreach (['cookie-authname', 'cookie-authprofile'] as $chave) {
            gestor_cookie_emitir($_CONFIG[$chave], '', [
                'expires' => time() - 3600, 'path' => '/', 'domain' => $_SERVER['SERVER_NAME'],
                'secure' => true, 'httponly' => true, 'samesite' => 'None',
            ]);
        }
        echo '<!doctype html><meta charset="utf-8">';
        exit;
    }
    if (($caminho[0] ?? '') === '_distributed' && ($caminho[1] ?? '') === 'embed') {
        $slug = $_GET['modulo'] ?? '';
        $instalacao = modulo_distribuido_instalacao($_GET['app_id'] ?? '', $slug);
        if (!$instalacao) { http_response_code(403); exit; }
        modulo_distribuido_cabecalhos_frame("'self' " . $instalacao['url']);
        $dados = modulo_distribuido_registro_consumir($_GET['ticket'] ?? '', 'iframe', $instalacao['secret']);
        if (!$dados || ($dados['app_id'] ?? '') !== $_GET['app_id'] || ($dados['modulo'] ?? '') !== $slug) { http_response_code(403); exit; }
        if (($dados['delegado'] ?? false) === true) {
            if (!modulo_distribuido_escopo_delegado($dados) || !modulo_distribuido_conta_delegada($dados, $instalacao)) { http_response_code(403); exit; }
        } else {
            gestor_incluir_biblioteca('oauth2');
            gestor_incluir_biblioteca('autenticacao');
            $permissao = modulo_distribuido_middleware_central($dados['token'], $slug);
            if ($permissao['estado'] !== 'permitido' || $permissao['id_usuarios'] !== $dados['id_usuarios']) { http_response_code(403); exit; }
            gestor_incluir_biblioteca('usuario');
            usuario_gerar_token_autorizacao(['id_usuarios' => $dados['id_usuarios'], 'sessao' => true, 'metodo_login' => modulo_distribuido_sessao_metodo($dados['token'])]);
        }
        $id = bin2hex(random_bytes(32));
        $dados['expires_at'] = time() + modulo_distribuido_contexto_ttl();
        gestor_sessao_variavel('distributed-context-' . $id, $dados);
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        $consulta = is_string($dados['query'] ?? null) ? $dados['query'] : '';
        gestor_redirecionar('_distributed/run/' . $id . '/' . $dados['route'] . '?' . ($consulta !== '' ? $consulta . '&' : '')
            . modulo_distribuido_marca_contexto($dados));
    }
    // REQ-315: the official sign-in (and its second factor) inside the customer's iframe.
    if (($caminho[0] ?? '') === '_distributed' && ($caminho[1] ?? '') === 'signin') {
        $dados = modulo_distribuido_login_pedido($_GET['distributed_context'] ?? '', $_GET['distributed_signature'] ?? '');
        if (!$dados || empty($dados['embutido'])) { http_response_code(403); exit; }
        modulo_distribuido_cabecalhos_frame("'self' " . $dados['distribuido_url']);
        $dados['expires_at'] = time() + 900;
        gestor_sessao_variavel('distributed-login', $dados);
        modulo_distribuido_contexto_abrir('login', $dados, 'signin/');
    }
    // REQ-315: the account portal, for a signed-in user without access to the module.
    if (($caminho[0] ?? '') === '_distributed' && ($caminho[1] ?? '') === 'portal') {
        $instalacao = modulo_distribuido_instalacao($_GET['app_id'] ?? '', $_GET['modulo'] ?? '');
        if (!$instalacao) { http_response_code(403); exit; }
        modulo_distribuido_cabecalhos_frame("'self' " . $instalacao['url']);
        $dados = modulo_distribuido_registro_consumir($_GET['ticket'] ?? '', 'portal', $instalacao['secret']);
        if (!$dados || ($dados['app_id'] ?? '') !== $_GET['app_id'] || ($dados['modulo'] ?? '') !== $_GET['modulo']) { http_response_code(403); exit; }
        modulo_distribuido_portal($dados, $instalacao);
    }
    if (empty($_GESTOR['distributed-context-id'])) return;
    $rotaCsrf = modulo_distribuido_rota_csrf($caminho, $_SERVER['REQUEST_METHOD'] ?? 'GET');
    $dados = gestor_sessao_variavel('distributed-context-' . $_GESTOR['distributed-context-id']);
    // BL-072 (REQ-344): a renovação silenciosa do `global.js` recebia 401 vazio (contexto fora da
    // sessão) ou um 302 para outra origem que o `fetch` não segue. Agora recebe o motivo em JSON.
    if (!is_array($dados)) {
        if ($rotaCsrf) modulo_distribuido_csrf_contexto_emitir(modulo_distribuido_csrf_contexto_resposta());
        modulo_distribuido_sem_contexto();
    }
    $instalacao = modulo_distribuido_instalacao($dados['app_id'] ?? '', $dados['modulo'] ?? '');
    if (!$instalacao) { http_response_code(403); exit; }
    modulo_distribuido_cabecalhos_frame("'self' " . $instalacao['url']);
    if (($dados['expires_at'] ?? 0) < time()) {
        if ($rotaCsrf) {
            $retorno = seguranca_csrf_retorno_normalizar($_GET['retorno'] ?? '');
            $rota = $retorno === '' ? [] : explode('/', trim($retorno, '/'));
            modulo_distribuido_csrf_contexto_emitir(modulo_distribuido_csrf_contexto_resposta(
                modulo_distribuido_contexto_reentrada_url($dados, $instalacao, $rota, [])));
        }
        modulo_distribuido_contexto_renovar($dados, $instalacao, $caminho);
    }
    $_GESTOR['distributed-parent-url'] = $instalacao['url'];
    modulo_distribuido_linguagem($dados);
    $tipo = $dados['tipo'] ?? 'modulo';
    if ($tipo !== 'modulo') {
        // Nothing but these screens may run without the customer's data channel.
        if (!modulo_distribuido_rota_do_contexto($tipo, $caminho, $dados)) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !empty($_GESTOR['ajax'])) { http_response_code(403); exit; }
            gestor_redirecionar($tipo === 'login' ? 'signin/' : $dados['portal']);
        }
        $_GESTOR['distributed-frame'] = $dados;
        return;
    }
    if ((!$rotaCsrf &&($caminho[0] ?? '') !== $dados['modulo']) || isset($_REQUEST['hotfix'])) { http_response_code(403); exit; }
    if (!modulo_distribuido_painel_remoto_ativo($instalacao, $dados['app_id'])) modulo_distribuido_indisponivel(true);
    if (($dados['delegado'] ?? false) === true) {
        if (!modulo_distribuido_escopo_delegado($dados)) { http_response_code(403); exit; }
        $conta = modulo_distribuido_conta_delegada($dados, $instalacao);
        if (!$conta) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || isset($_REQUEST['ajax'])) { http_response_code(403); exit; }
            gestor_redirecionar($instalacao['url'] . '/_distributed/frame/' . $dados['modulo'] . '/', '', true);
        }
        $_GESTOR['distributed-account'] = $conta;
        modulo_distribuido_contexto_deslizar($dados);
    }
    $_GESTOR['distributed-context'] = $dados;
}

/** Contexto de módulo acompanha a janela de inatividade da sessão administrativa. */
function modulo_distribuido_contexto_ttl(): int {
    global $_CONFIG;
    return max(1, (int)($_CONFIG['session-lifetime'] ?? 10800));
}

function modulo_distribuido_contexto_deslizar(array &$dados): void {
    global $_GESTOR;
    $agora = time();
    $ttl = modulo_distribuido_contexto_ttl();
    if ($dados['expires_at'] > $agora + max(0, $ttl - 60)) return;
    $dados['expires_at'] = $agora + $ttl;
    gestor_sessao_variavel('distributed-context-' . $_GESTOR['distributed-context-id'], $dados);
}

/** O cliente volta a verificar o login local e emite outro ticket, com refresh se necessário. */
function modulo_distribuido_contexto_renovar(array $dados, array $instalacao, array $caminho): void {
    global $_GESTOR;
    header('Cache-Control: no-store');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !empty($_GESTOR['ajax']) || isset($_REQUEST['ajax'])) {
        // REQ-354 (BL-067): o mesmo 401 marcado da rota de token, para o iframe pedir a reentrada ao pai.
        modulo_distribuido_csrf_contexto_emitir(modulo_distribuido_csrf_contexto_resposta());
    }
    gestor_redirecionar(modulo_distribuido_contexto_reentrada_url($dados, $instalacao, $caminho, $_GET), '', true);
}

/**
 * REQ-377: método de login da sessão aberta no iframe. Leva a marca do segundo fator quando o par de tokens nasceu de senha e
 * aplicativo. Com a política dos administradores desligada é sempre `distributed`, sem consulta a mais.
 */
function modulo_distribuido_sessao_metodo(string $token): string {
    gestor_incluir_biblioteca('2fa');
    $dados = two_factor_politica_admin() ? oauth2_validar_token(['token' => $token]) : false;
    return !empty($dados['segundo_fator']) ? 'distributed+2fa' : 'distributed';
}

/**
 * REQ-377: a sessão do iframe é de administrador e não nasceu de senha e aplicativo. A matrícula não abre aqui dentro: o site do cliente
 * pede a entrada de novo, porque a renovação do par também é recusada. Fora do iframe não faz nada.
 */
function modulo_distribuido_sem_segundo_fator(): void {
    global $_GESTOR;
    $dados = $_GESTOR['distributed-context'] ?? $_GESTOR['distributed-frame'] ?? null;
    if (!$dados) return;
    $instalacao = modulo_distribuido_instalacao($dados['app_id'] ?? '', $dados['modulo'] ?? '');
    if (!$instalacao) { http_response_code(403); exit; }
    modulo_distribuido_contexto_renovar($dados, $instalacao, $_GESTOR['caminho'] ?? []);
}

function modulo_distribuido_contexto_reentrada_url(array $dados, array $instalacao, array $caminho, array $get): string {
    $modulo = $dados['modulo'];
    $rota = ($caminho[0] ?? '') === $modulo ? implode('/', array_map('rawurlencode', $caminho)) . '/'
        : ($dados['route'] ?? ($modulo . '/'));
    $consulta = modulo_distribuido_consulta_canonica($get);
    return $instalacao['url'] . '/_distributed/frame/' . $rota . ($consulta === '' ? '' : '?' . $consulta);
}

/** The iframe speaks the language of the site around it (the address of the context carries none). */
function modulo_distribuido_linguagem(array $dados) {
    global $_GESTOR;
    $linguagem = $dados['linguagem'] ?? '';
    if (is_string($linguagem) && in_array($linguagem, (array)($_GESTOR['languages'] ?? []), true)) $_GESTOR['linguagem-codigo'] = $linguagem;
}

/** Pages rendered by the Central inside the client's administrative frame. */
function modulo_distribuido_layout_minimo() {
    global $_GESTOR;
    return !empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame']);
}

/**
 * REQ-371: recursos de idioma que a página entrega ao `global.js` (`LANGUAGE_WIDGET_ACTIVE` e
 * `LANGUAGE_AUTO_DETECT`). Dentro do iframe ambos ficam desligados: o idioma vem do site em volta
 * (modulo_distribuido_linguagem), então o `location.reload()` da detecção automática não troca nada e só
 * carregava o módulo duas vezes na primeira visita (sem parar, quando o idioma do navegador tem região, `en-US`).
 *
 * `recarga` é o que o navegador recebe como `autoDetect`: falso fora de GET/HEAD, porque recarregar a resposta
 * de um POST reenviaria o formulário. Não muda o idioma servido, o widget nem a lista de idiomas.
 */
function modulo_distribuido_idioma_cliente(array $config): array {
    $livre = !modulo_distribuido_layout_minimo();
    $detecta = $livre && !empty($config['auto-detect']);
    return [
        'widget' => $livre && !empty($config['widget-active']),
        'auto-detect' => $detecta,
        'recarga' => $detecta && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true),
    ];
}

function modulo_distribuido_script_ponte($url) {
    if (!$url) return '';
    return recursos_tag_js('global/distributed-frame.js', gestor_asset_version('global'),
        'defer data-distributed-parent="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"');
}

/** REQ-315: first segments that answer inside the sign-in frame. */
const MODULO_DISTRIBUIDO_ROTAS_LOGIN = ['signin', 'signin-2fa', 'forgot-password', 'forgot-password-confirmation',
    'redefine-password', 'redefine-password-confirmation'];

function modulo_distribuido_rota_do_contexto($tipo, array $caminho, array $dados) {
    $primeiro = (string)($caminho[0] ?? '');
    if ($tipo === 'login') return in_array($primeiro, MODULO_DISTRIBUIDO_ROTAS_LOGIN, true);
    return $tipo === 'portal' && $primeiro !== '' && $primeiro === strtok((string)($dados['portal'] ?? ''), '/');
}

/** Identifies the installation to the answer given when the browser drops the iframe's cookies. */
function modulo_distribuido_marca_contexto(array $dados) {
    return http_build_query(['_gestor_md_app' => $dados['app_id'], '_gestor_md_modulo' => $dados['modulo']]);
}

function modulo_distribuido_contexto_abrir($tipo, array $dados, $rota) {
    $id = bin2hex(random_bytes(32));
    gestor_sessao_variavel('distributed-context-' . $id, ['tipo' => $tipo, 'app_id' => $dados['app_id'], 'modulo' => $dados['modulo'],
        'portal' => $dados['portal'] ?? null, 'linguagem' => $dados['linguagem'] ?? '', 'expires_at' => time() + 900]);
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    gestor_redirecionar('_distributed/run/' . $id . '/' . $rota . '?' . modulo_distribuido_marca_contexto($dados));
}

/** REQ-315: the context did not come back: the browser blocked the cookie of the iframe. */
/** GET da rota `_gestor-csrf-token` dentro do prefixo `/_distributed/run/<id>/`. */
function modulo_distribuido_rota_csrf(array $caminho, $metodo): bool {
    return $caminho === [SEGURANCA_CSRF_ROTA_TOKEN] && $metodo === 'GET';
}

/**
 * BL-072 (REQ-344): resposta da rota `_gestor-csrf-token` quando o contexto do iframe acabou. Função PURA.
 *
 * Não há token a devolver: sem contexto não há conta autorizada, e emitir um token aqui só
 * adiaria a falha. O 401 segue o contrato do `global.js` (`authenticated: false` e, quando a
 * reentrada é conhecida, `X-Gestor-Auth-Redirect` para o cliente reabrir o iframe).
 */
function modulo_distribuido_csrf_contexto_resposta(string $reentrada = ''): array {
    $headers = [
        'Content-Type' => 'application/json; charset=UTF-8',
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        // REQ-354 (BL-067): marcador explícito; só ele (ou o `code` do corpo) dispara a reentrada no global.js.
        'X-Gestor-Distributed-Expired' => '1',
    ];
    $reentrada = str_replace(["\r", "\n"], '', $reentrada);
    if ($reentrada !== '' && preg_match('#^https://[^/\s]+/_distributed/frame/#', $reentrada)) {
        $headers['X-Gestor-Auth-Redirect'] = $reentrada;
    }
    return [
        'http' => 401,
        'headers' => $headers,
        'corpo' => ['status' => 'error', 'code' => 'DISTRIBUTED_CONTEXT_EXPIRED', 'authenticated' => false],
    ];
}

function modulo_distribuido_csrf_contexto_emitir(array $resposta): void {
    http_response_code($resposta['http']);
    foreach ($resposta['headers'] as $nome => $valor) header($nome . ': ' . $valor);
    echo json_encode($resposta['corpo'], JSON_UNESCAPED_UNICODE);
    exit;
}

function modulo_distribuido_sem_contexto() {
    // REQ-354 (BL-067): sem a sessão do Central, AJAX e POST recebem o 401 marcado (o global.js pede a
    // reentrada ao pai) em vez de um 401 vazio que os módulos transformavam em navegação para `signin/`.
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($metodo, ['GET', 'HEAD'], true) || isset($_REQUEST['ajax'])
        || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
        modulo_distribuido_csrf_contexto_emitir(modulo_distribuido_csrf_contexto_resposta());
    }
    $modulo = (string)($_GET['_gestor_md_modulo'] ?? '');
    $instalacao = modulo_distribuido_instalacao($_GET['_gestor_md_app'] ?? '', $modulo);
    http_response_code(401);
    if (!$instalacao) {
        // Documento do iframe sem contexto (ex.: um módulo navegou para `signin/` depois do 401): a página
        // só avisa a janela pai, que reabre o iframe pelo site do cliente na mesma tela.
        $pagina = modulo_distribuido_pagina_contexto_perdido();
        foreach ($pagina['headers'] as $nome => $valor) header($nome . ': ' . $valor);
        header_remove('X-Frame-Options');
        echo $pagina['html'];
        exit;
    }
    modulo_distribuido_cabecalhos_frame($instalacao['url']);
    $h = static function ($v) { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); };
    echo modulo_distribuido_shell('cookies', null, [
        'c2f-md-retry-url' => $h($instalacao['url'] . '/_distributed/frame/' . rawurlencode($modulo) . '/'),
        'c2f-md-login-url' => $h($instalacao['url'] . '/_distributed/login/' . rawurlencode($modulo) . '/')], $instalacao['url']);
    exit;
}

/**
 * REQ-354 (BL-067): página mínima do iframe que perdeu o contexto. Função PURA. Sem a sessão não se sabe
 * a instalação: a página pode ser emoldurada por qualquer origem (`frame-ancestors *`), mas não carrega
 * dado algum: só envia `{type: 'c2f:distributed:lost'}` ao pai, que confere origem e fonte.
 */
function modulo_distribuido_pagina_contexto_perdido(): array {
    $script = "try{if(window.parent!==window)window.parent.postMessage({type:'c2f:distributed:lost'},'*')}catch(e){}";
    return [
        'headers' => [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Gestor-Distributed-Expired' => '1',
            'Content-Security-Policy' => "default-src 'none'; script-src 'sha256-" . base64_encode(hash('sha256', $script, true))
                . "'; base-uri 'none'; form-action 'none'; frame-ancestors *",
        ],
        'html' => '<!doctype html><meta charset="utf-8"><script>' . $script . '</script>',
    ];
}

/** REQ-315: the account portal of the installation's owner, inside the iframe. */
function modulo_distribuido_portal(array $dados, array $instalacao) {
    gestor_incluir_biblioteca('oauth2');
    gestor_incluir_biblioteca('autenticacao');
    $usuario = modulo_distribuido_middleware_central($dados['token'] ?? '', $dados['modulo']);
    if (!$usuario['id_usuarios'] || $usuario['id_usuarios'] !== $dados['id_usuarios']) { http_response_code(403); exit; }
    modulo_distribuido_linguagem($dados);
    $conta = modulo_distribuido_conta($dados['app_id']);
    modulo_distribuido_linguagem($dados);
    if ($conta['estado'] !== 'encerrado' && !empty($conta['portal'])) {
        gestor_incluir_biblioteca('usuario');
        usuario_gerar_token_autorizacao(['id_usuarios' => $dados['id_usuarios'], 'sessao' => true, 'metodo_login' => modulo_distribuido_sessao_metodo($dados['token'])]);
        modulo_distribuido_contexto_abrir('portal', ['portal' => $conta['portal']] + $dados, $conta['portal']);
    }
    modulo_distribuido_portal_responder($conta, $instalacao);
}

/** Default portal: account state, modules of the plan and the way to the subscription screen. */
function modulo_distribuido_portal_responder(array $conta, ?array $instalacao) {
    $pai = $instalacao['url'] ?? null;
    modulo_distribuido_cabecalhos_frame($pai ? "'self' " . $pai : "'self'");
    echo modulo_distribuido_shell('portal', null, modulo_distribuido_portal_textos($conta), $pai);
    exit;
}

function modulo_distribuido_portal_textos(array $conta, $resolver = null) {
    $resolver = $resolver ?? static function ($id) { return (string)gestor_variaveis(['id' => $id]); };
    $estado = in_array($conta['estado'] ?? null, MODULO_DISTRIBUIDO_ESTADOS, true) ? $conta['estado'] : 'ativo';
    $mensagem = trim((string)($conta['mensagem'] ?? ''));
    $nomes = array_map(static function ($slug) { return modulo_distribuido_menu_item($slug)['nome']; },
        array_values(array_filter((array)($conta['modulos'] ?? []), 'is_string')));
    $destino = is_string($conta['destino'] ?? null) && preg_match('#^https?://#i', $conta['destino']) ? $conta['destino'] : '';
    return [
        'c2f-md-portal-state' => htmlspecialchars($resolver('c2f-md-portal-state-' . $estado), ENT_QUOTES, 'UTF-8'),
        'c2f-md-portal-message' => htmlspecialchars($mensagem !== '' ? $mensagem
            : $resolver($estado === 'encerrado' ? 'c2f-md-portal-closed' : 'c2f-md-portal-noaccess'), ENT_QUOTES, 'UTF-8'),
        'c2f-md-portal-modules' => htmlspecialchars(implode(', ', $nomes), ENT_QUOTES, 'UTF-8'),
        'c2f-md-portal-modules-hidden' => $nomes ? '' : 'hidden',
        'c2f-md-portal-url' => $destino !== '' ? modulo_distribuido_href_externo($destino) : '',
        'c2f-md-portal-link-hidden' => $destino !== '' ? '' : 'hidden',
    ];
}

/**
 * req-214: the installation on whose behalf the central is running the current module, or null.
 * A module that keeps a local side effect (a public page, a file) asks this before writing it at
 * the central: under a distributed context that effect belongs to the customer's site.
 */
function modulo_distribuido_contexto() {
    global $_GESTOR;
    $dados = $_GESTOR['distributed-context'] ?? null;
    return is_array($dados) ? $dados : null;
}

/** Public base URL of the site the current module is being managed for (the customer's, or this one). */
function modulo_distribuido_url_publica() {
    global $_GESTOR;
    $dados = modulo_distribuido_contexto();
    if ($dados) {
        $instalacao = modulo_distribuido_instalacao($dados['app_id'] ?? '', $dados['modulo'] ?? '');
        if ($instalacao) return $instalacao['url'] . '/';
    }
    return (string)($_GESTOR['url-full'] ?? '/');
}

/** Activate only around execution of the original authorized module. */
function modulo_distribuido_modulo_iniciar($slug) {
    global $_GESTOR;
    $dados = $_GESTOR['distributed-context'] ?? null;
    if (!$dados) return false;
    if (!modulo_distribuido_contexto_ativo($slug)) { http_response_code(403); exit; }
    $instalacao = modulo_distribuido_instalacao($dados['app_id'], $slug);
    if (!$instalacao) { http_response_code(403); exit; }
    $delegado = ($dados['delegado'] ?? false) === true;
    if ($delegado) {
        if (!modulo_distribuido_acesso_delegado($slug)) { http_response_code(403); exit; }
        $conta = $_GESTOR['distributed-account'];
    } else {
        gestor_incluir_biblioteca('oauth2');
        gestor_incluir_biblioteca('autenticacao');
        $permissao = modulo_distribuido_middleware_central($dados['token'], $slug);
        if ($permissao['estado'] === 'nao-autenticado' || !gestor_permissao_token()) {
            modulo_distribuido_contexto_renovar($dados, $instalacao, $_GESTOR['caminho'] ?? []);
        }
        if ($permissao['estado'] !== 'permitido' || $permissao['id_usuarios'] !== $dados['id_usuarios']
            || (int)($_GESTOR['usuario-id'] ?? 0) !== $dados['id_usuarios']) { http_response_code(403); exit; }
        modulo_distribuido_contexto_deslizar($dados);
        $conta = modulo_distribuido_conta($dados['app_id']);
    }
    // req-216: a closed account leaves the panel for the subscription screen; a suspended one sees,
    // but does not change.
    if ($conta['estado'] === 'encerrado') {
        // REQ-315: the portal replaces the panel inside the iframe; only AJAX still gets the address.
        if (!empty($_GESTOR['ajax'])) modulo_distribuido_sair_para($conta['destino']);
        modulo_distribuido_portal_responder($conta, $instalacao);
    }
    $somenteLeitura = $conta['estado'] === 'suspenso';
    $_GESTOR['distributed-account'] = $conta;
    if ($somenteLeitura && modulo_distribuido_pedido_de_escrita()) {
        if ($delegado) { http_response_code(403); exit; }
        modulo_distribuido_recusar_escrita($conta);
    }
    if ($delegado && (empty($_GESTOR['distributed-delegated-operation']) || in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true))) $somenteLeitura = true;
    banco_distribuido_iniciar(['slug' => $slug, 'endpoint' => $instalacao['url'] . '/_api', 'peer' => $dados['app_id'],
        'secret' => $instalacao['secret'], 'tables' => $instalacao['tables'] ?? [],
        'tabelas-protegidas' => modulo_distribuido_catalogo_local()['tables'], 'somente-leitura' => $somenteLeitura]);
    return true;
}

/**
 * req-216: does this panel request change something? A form post or an option that writes through a
 * link (delete, status, clone). AJAX posts are reads most of the time (lists, searches); the ones that
 * write are refused by the channel itself.
 */
function modulo_distribuido_pedido_de_escrita() {
    global $_GESTOR;
    if (in_array((string)($_GESTOR['opcao'] ?? ''), ['excluir', 'status', 'clonar'], true)) return true;
    // REQ-353 C-DIST-001: sinalizador de gravação conta como escrita em qualquer método.
    if (array_key_exists('_gestor-adicionar', $_REQUEST) || array_key_exists('_gestor-atualizar', $_REQUEST)) return true;
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && empty($_GESTOR['ajax']);
}

/**
 * req-216: an address outside the iframe context, written so that the panel's own rewriting of
 * central addresses (which sends them through `/_distributed/run/<id>/`) does not reach it. The
 * browser decodes `&#47;` back to `/`.
 */
function modulo_distribuido_href_externo($url) {
    return str_replace('://', ':&#47;&#47;', htmlspecialchars((string)$url, ENT_QUOTES, 'UTF-8'));
}

/** req-216: answer a write while the panel is read-only, in the shape the request expects. */
function modulo_distribuido_recusar_escrita(array $conta) {
    global $_GESTOR;
    $texto = $conta['mensagem'] !== '' ? $conta['mensagem'] : 'Painel em modo de visualização: regularize a assinatura para alterar.';
    if (!empty($_GESTOR['ajax'])) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['status' => 'error', 'message' => $texto, 'read_only' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }
    http_response_code(403);
    header('Cache-Control: no-store');
    $link = $conta['destino'] ? '<p><a href="' . modulo_distribuido_href_externo($conta['destino']) . '" target="_blank" rel="noopener">Minha assinatura</a></p>' : '';
    echo '<!doctype html><meta charset="utf-8"><title>Somente visualização</title><body style="font-family:sans-serif;padding:2rem">'
        . '<p>' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</p>' . $link . '<p><a href="javascript:history.back()">Voltar</a></p></body>';
    exit;
}

/** req-216: leave the iframe for the given address (top window), or answer 403 without one. */
function modulo_distribuido_sair_para($destino) {
    global $_GESTOR;
    header('Cache-Control: no-store');
    if (!is_string($destino) || !preg_match('#^https?://#i', $destino)) { http_response_code(403); exit; }
    if (!empty($_GESTOR['ajax'])) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['status' => 'error', 'redirect' => $destino], JSON_UNESCAPED_SLASHES);
        exit;
    }
    // `json_encode` sem JSON_UNESCAPED_SLASHES escreve `\/`: a reescrita de endereços não o alcança.
    echo '<!doctype html><meta charset="utf-8"><script>window.top.location.href=' . json_encode($destino, JSON_HEX_TAG) . ';</script>'
        . '<a href="' . modulo_distribuido_href_externo($destino) . '" target="_top">Minha assinatura</a>';
    exit;
}

/**
 * req-216: notice at the top of the panel when the account is in grace or read-only. Called after the
 * module ran, while the page is still in `$_GESTOR['pagina']`.
 */
function modulo_distribuido_aviso_conta() {
    global $_GESTOR;
    $conta = $_GESTOR['distributed-account'] ?? null;
    if (!is_array($conta) || !in_array($conta['estado'], ['carencia', 'suspenso'], true) || !empty($_GESTOR['ajax'])) return;
    $texto = $conta['mensagem'] !== '' ? $conta['mensagem']
        : ($conta['estado'] === 'suspenso' ? 'Assinatura suspensa: o painel está em modo de visualização.' : 'Há um pagamento pendente na sua assinatura.');
    $link = $conta['destino'] ? ' <a href="' . modulo_distribuido_href_externo($conta['destino']) . '" target="_blank" rel="noopener" style="color:inherit;font-weight:600;text-decoration:underline">Minha assinatura</a>' : '';
    $aviso = '<div data-c2f-conta="' . $conta['estado'] . '" role="status" style="position:sticky;top:0;z-index:9999;padding:.6rem 1rem;background:'
        . ($conta['estado'] === 'suspenso' ? '#fef3c7;color:#78350f' : '#e0f2fe;color:#0c4a6e') . ';font:14px/1.4 sans-serif">'
        . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . $link . '</div>';
    $_GESTOR['pagina'] = $aviso . (string)($_GESTOR['pagina'] ?? '');
}

/**
 * req-215: at the customer's site, the execution copy of a module only acts when the installation
 * contracted it.
 *
 * Every distributed host receives the same overlay, with the execution copy of every module. What
 * tells one customer from another is the list of contracted modules in its `.env`. A copy
 * (`"scope": "distributed-execution"` in its manifest) is active when the module is in that list, or
 * when one of the modules in its `active_with` is: the storefront has no panel of its own and comes
 * with the products, for example. Any other module is always active.
 */
function modulo_distribuido_execucao_ativa($modulo, $plugin = null): bool {
    global $_GESTOR;
    static $cache = [];
    if (!is_string($modulo) || $modulo === '' || !empty($plugin)) return true;
    $raiz = (string)($_GESTOR['modulos-path'] ?? '');
    $chave = $raiz . '|' . $modulo;
    if (isset($cache[$chave])) return $cache[$chave];
    if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/iD', $modulo)) return $cache[$chave] = true;
    $arquivo = $raiz . $modulo . '/' . $modulo . '.json';
    $manifesto = is_file($arquivo) ? json_decode((string)file_get_contents($arquivo), true) : null;
    if (!is_array($manifesto) || ($manifesto['scope'] ?? '') !== 'distributed-execution') return $cache[$chave] = true;
    // req-216: active when the module (or one of `active_with`) is in the owner's plan, or has been.
    $conta = modulo_distribuido_conta_local();
    $habilitados = array_merge((array)$conta['modulos'], (array)$conta['ativados'], (array)modulo_distribuido_config_get('modulo-distribuido.modules', []));
    $chaves = array_merge([$modulo], array_filter((array)($manifesto['active_with'] ?? []), 'is_string'));
    return $cache[$chave] = (bool)array_intersect($chaves, $habilitados);
}

/**
 * req-215: asks the customer's site to run a local routine of the module being managed.
 *
 * The panel runs at the central, but some effects only exist at the customer's site: an e-mail sent
 * with the site's identity, a public page, a refund with the local credential. The module declares
 * those routines in the manifest of its execution copy (`routines`); here the central asks for one
 * by name, over the signed channel, and receives what it returned.
 *
 * @param string $nome Routine name, as declared at the customer's site.
 * @param array  $args Positional arguments; they travel as JSON.
 *
 * @return array|null null outside a distributed context (the caller keeps its local behaviour);
 *                    ['ok' => true, 'retorno' => mixed] or ['ok' => false, 'erro' => string].
 */
function modulo_distribuido_rotina($nome, array $args = [], array $opcoes = []) {
    global $_BANCO, $_GESTOR;
    if (!function_exists('banco_distribuido_ativo') || !banco_distribuido_ativo()) return null;
    $config = $_BANCO['distribuido'];
    // req-216: a read-only panel (account suspended) may only ask for routines that read.
    if (!empty($config['somente-leitura']) && empty($opcoes['leitura'])) {
        return ['ok' => false, 'erro' => 'read-only'];
    }
    $usuario = function_exists('gestor_usuario') ? gestor_usuario() : null;
    $payload = [
        'versao' => 1,
        'modulo' => $config['slug'] ?? '',
        'rotina' => (string)$nome,
        'args' => array_values($args),
        'linguagem' => $_GESTOR['linguagem-codigo'] ?? null,
        'usuario' => is_array($usuario) ? ['id' => (int)($usuario['id_usuarios'] ?? 0), 'nome' => (string)($usuario['nome'] ?? '')] : null,
        'timestamp' => time(),
        'nonce' => bin2hex(random_bytes(16)),
    ];
    // REQ-370: a rotina roda código do site do cliente e pode gravar; leituras guardadas deixam de valer.
    // Rotina declarada de leitura (`leitura` => true, ex.: site_local_select) não muda dado e mantém o memo.
    if (empty($opcoes['leitura']) && function_exists('banco_distribuido_memo_limpar')) banco_distribuido_memo_limpar();
    $resposta = modulo_distribuido_enviar($payload, array_merge($config, ['acao' => 'rotina', 'timeout' => 30]));
    if (($resposta['status'] ?? '') !== 'ok') {
        return ['ok' => false, 'erro' => is_string($resposta['message'] ?? null) ? $resposta['message'] : 'routine-failed'];
    }
    return ['ok' => true, 'retorno' => $resposta['retorno'] ?? null];
}

/**
 * req-215: the routine a module's execution copy declares under that name, or null.
 *
 * Manifest: `"routines": {"<name>": {"function": "...", "file": "<file in the module folder>",
 * "libraries": ["<library id>", ...]}}`. Only what is declared may run: the name asked by the central
 * never becomes a function name by itself.
 *
 * @return array{function: string, file: ?string, libraries: string[]}|null
 */
function modulo_distribuido_rotina_resolver(array $manifesto, $nome) {
    if (!is_string($nome) || !preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/D', $nome)) return null;
    $rotina = $manifesto['routines'][$nome] ?? null;
    if (!is_array($rotina)) return null;
    $funcao = $rotina['function'] ?? null;
    if (!is_string($funcao) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,119}$/D', $funcao)) return null;
    $arquivo = $rotina['file'] ?? null;
    if ($arquivo !== null && (!is_string($arquivo) || !preg_match('/^[a-z0-9][a-z0-9._-]{0,119}\.php$/D', $arquivo))) return null;
    $bibliotecas = [];
    foreach ((array)($rotina['libraries'] ?? []) as $biblioteca) {
        if (!is_string($biblioteca) || !preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/D', $biblioteca)) return null;
        $bibliotecas[] = $biblioteca;
    }
    return ['function' => $funcao, 'file' => $arquivo, 'libraries' => $bibliotecas];
}

/**
 * req-215: runs, at the customer's site, the routine the central asked for.
 *
 * @param string $slug        Module being managed (already authenticated by the envelope).
 * @param array  $payload     Decoded body: `rotina`, `args`, `linguagem`, `usuario`.
 * @param string $modulosPath Folder of the modules of this installation.
 *
 * @return array Response ready for json_encode: {status: ok, retorno} or {status: error, message}.
 */
function modulo_distribuido_rotina_executar($slug, array $payload, $modulosPath) {
    global $_GESTOR;
    $args = $payload['args'] ?? [];
    if (!is_array($args)) return ['status' => 'error', 'message' => 'routine-invalid'];

    $pasta = rtrim((string)$modulosPath, '/\\') . '/' . $slug . '/';
    $manifesto = modulo_distribuido_resolver_manifesto($pasta . $slug . '.json');
    $rotina = is_array($manifesto) ? modulo_distribuido_rotina_resolver($manifesto, $payload['rotina'] ?? null) : null;
    if (!$rotina) return ['status' => 'error', 'message' => 'routine-denied'];

    $linguagem = $payload['linguagem'] ?? null;
    if (is_string($linguagem) && preg_match('/^[a-z]{2}(-[a-z]{2})?$/D', $linguagem)
        && (empty($_GESTOR['languages']) || in_array($linguagem, (array)$_GESTOR['languages'], true))) {
        $_GESTOR['linguagem-codigo'] = $linguagem;
    }
    // Who asked, for the routine that wants to record it. It is the central's operator, not a local user.
    $usuario = is_array($payload['usuario'] ?? null) ? $payload['usuario'] : [];
    $_GESTOR['distributed-routine'] = ['modulo' => $slug, 'rotina' => $payload['rotina'],
        'usuario' => ['id' => (int)($usuario['id'] ?? 0), 'nome' => mb_substr((string)($usuario['nome'] ?? ''), 0, 200)]];

    ob_start();
    try {
        foreach ($rotina['libraries'] as $biblioteca) {
            if (function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca($biblioteca);
        }
        if ($rotina['file'] !== null) {
            if (!is_file($pasta . $rotina['file'])) return ['status' => 'error', 'message' => 'routine-denied'];
            require_once $pasta . $rotina['file'];
        }
        if (!function_exists($rotina['function'])) return ['status' => 'error', 'message' => 'routine-denied'];
        $retorno = call_user_func_array($rotina['function'], array_values($args));
    } catch (\Throwable $e) {
        // The reason stays in the customer's log; the central only learns that it failed.
        error_log('MODULO-DISTRIBUIDO: routine ' . $slug . '/' . $payload['rotina'] . ' failed: ' . get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
        return ['status' => 'error', 'message' => 'routine-failed'];
    } finally {
        ob_end_clean();
        unset($_GESTOR['distributed-routine']);
    }

    if (json_encode($retorno, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) === false) $retorno = null;
    return ['status' => 'ok', 'retorno' => $retorno];
}

// =========================== req-217: origin confirmation and session keys
//
// The installation secret alone no longer talks over the channel. Whoever wants to talk (A) creates a
// single-use challenge and asks to open a session (`abrir`). The receiver (B) does not trust the request:
// it calls back the address *it* has registered for A (`central-url` at the customer; the registry `url`
// at the central) and asks whether the challenge is A's (`confirmar`). Only with A's "yes" B hands out a
// random session key, valid for 15 minutes, and every ordinary request is signed with it. A stolen secret,
// used from anywhere but the registered address, opens nothing.

const MODULO_DISTRIBUIDO_SESSAO_TTL = 900;
const MODULO_DISTRIBUIDO_ACOES_ABERTURA = ['abrir', 'confirmar'];

/** req-217: is the origin confirmation required here? `config.php` turns it on; absent means the old channel. */
function modulo_distribuido_origem_ativa(): bool {
    return modulo_distribuido_config_get('modulo-distribuido.confirmacao-origem', false) === true;
}

function modulo_distribuido_cifrar(array $dados, $chave, $aad) {
    $iv = random_bytes(12);
    $tag = '';
    $cifrado = openssl_encrypt(json_encode($dados, JSON_THROW_ON_ERROR), 'aes-256-gcm', hash('sha256', (string)$chave, true),
        OPENSSL_RAW_DATA, $iv, $tag, $aad);
    return $cifrado === false ? false : base64_encode($iv . $tag . $cifrado);
}

function modulo_distribuido_decifrar($bruto, $chave, $aad) {
    $bytes = base64_decode((string)$bruto, true);
    if ($bytes === false || strlen($bytes) < 28) return false;
    $json = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', hash('sha256', (string)$chave, true),
        OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), $aad);
    $dados = $json === false ? null : json_decode($json, true);
    return is_array($dados) ? $dados : false;
}

/** Signed answer of the opening actions, in the shape the other side validates. */
function modulo_distribuido_envelope_assinado(array $dados, $secret) {
    $body = json_encode($dados + ['modulo' => MODULO_DISTRIBUIDO_SLUG_CONTA, 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))],
        JSON_UNESCAPED_SLASHES);
    return ['body' => base64_encode($body), 'signature' => modulo_distribuido_assinar($body, $secret)];
}

/** Opens the envelope another side answered (`data.body` + `data.signature`), or false. */
function modulo_distribuido_envelope_resposta($resposta, $secret, $pdo) {
    $envelope = is_array($resposta) ? ($resposta['data'] ?? []) : [];
    $corpo = is_array($envelope) && isset($envelope['body']) ? base64_decode((string)$envelope['body'], true) : false;
    return $corpo === false ? false : modulo_distribuido_validar_envelope($corpo, $envelope['signature'] ?? '', $secret, MODULO_DISTRIBUIDO_SLUG_CONTA, $pdo);
}

/**
 * req-217 (sender): the session to talk to `$config['endpoint']`, from memory, from the table, or opened now.
 *
 * @param array $config Channel config: endpoint, secret, peer (who is on the other side: an app_id, or
 *                      'central'), optionally transporte and pdo.
 * @return array|false ['sessao' => hex, 'chave' => base64, 'expira' => int, 'nova' => bool]
 */
function modulo_distribuido_sessao_saida(array $config, $renovar = false) {
    static $porConexao = null;
    $porConexao = $porConexao ?? new \WeakMap();
    $secret = (string)($config['secret'] ?? '');
    $endpoint = rtrim((string)($config['endpoint'] ?? ''), '/');
    if ($secret === '' || $endpoint === '') return false;
    try { $pdo = $config['pdo'] ?? modulo_distribuido_pdo(); } catch (\Throwable $e) { return false; }
    // A new secret means a new session; the id never reveals the secret.
    $id = hash('sha256', 'sessao-saida|' . $endpoint . '|' . hash('sha256', $secret));
    // Memory per connection (it goes away with it), so a page with dozens of queries reads the table once.
    $memoria = $porConexao[$pdo] ?? [];
    $chaveMemoria = $id;
    if (!$renovar) {
        if (isset($memoria[$chaveMemoria]) && $memoria[$chaveMemoria]['expira'] > time() + 30) return ['nova' => false] + $memoria[$chaveMemoria];
        try {
            $stmt = $pdo->prepare('SELECT payload FROM distributed_exchanges WHERE id=? AND kind=? AND expires_at>?');
            $stmt->execute([$id, 'sessao-saida', time() + 30]);
            $guardada = modulo_distribuido_decifrar($stmt->fetchColumn(), $secret, 'sessao-saida');
        } catch (\Throwable $e) {
            $guardada = false;
        }
        if (is_array($guardada) && ($guardada['expira'] ?? 0) > time() + 30) {
            $memoria[$chaveMemoria] = $guardada;
            $porConexao[$pdo] = $memoria;
            return ['nova' => false] + $guardada;
        }
    }
    unset($memoria[$chaveMemoria]);
    $porConexao[$pdo] = $memoria;
    $sessao = modulo_distribuido_sessao_abrir($config, $pdo);
    if (!$sessao) return false;
    try {
        $stmt = $pdo->prepare('REPLACE INTO distributed_exchanges (id,kind,payload,expires_at,consumed) VALUES (?,?,?,?,1)');
        $stmt->execute([$id, 'sessao-saida', modulo_distribuido_cifrar($sessao, $secret, 'sessao-saida'), $sessao['expira']]);
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: session not stored');
    }
    $memoria[$chaveMemoria] = $sessao;
    $porConexao[$pdo] = $memoria;
    return ['nova' => true] + $sessao;
}

/** REQ-386: seconds the caller waits for `abrir`: its own limit, never above 10 nor below 2 (see below). */
function modulo_distribuido_prazo_abrir($timeout = null): int {
    return max(2, min(10, $timeout === null ? 10 : (int)$timeout));
}

/**
 * REQ-386: seconds the receiver of `abrir` waits for `confirmar`. Always strictly less than the caller
 * waits for `abrir`, so there is still time to answer it. A caller that does not send `prazo` (before
 * REQ-386) waits 10.
 */
function modulo_distribuido_prazo_confirmar($prazo = null): int {
    $abrir = modulo_distribuido_prazo_abrir(is_int($prazo) ? $prazo : null);
    return $abrir - max(1, (int)ceil($abrir * 0.2));
}

/** req-217 (sender): challenge, `abrir`, and the session key the other side handed out after confirming. */
function modulo_distribuido_sessao_abrir(array $config, $pdo) {
    $secret = (string)$config['secret'];
    $peer = (string)($config['peer'] ?? '');
    $desafio = modulo_distribuido_registro_emitir('origem', ['peer' => $peer], $secret, 60, $pdo);
    if (!$desafio) return false;
    $prazo = modulo_distribuido_prazo_abrir($config['timeout'] ?? null);
    $payload = ['modulo' => MODULO_DISTRIBUIDO_SLUG_CONTA, 'desafio' => $desafio, 'prazo' => $prazo, 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))];
    $app = (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    if ($app !== '') $payload['app_id'] = $app;
    $resposta = modulo_distribuido_enviar($payload, array_merge($config, ['slug' => MODULO_DISTRIBUIDO_SLUG_CONTA, 'acao' => 'abrir', 'timeout' => $prazo]));
    $dados = modulo_distribuido_envelope_resposta($resposta, $secret, $pdo);
    if (!is_array($dados) || !is_string($dados['desafio'] ?? null) || !hash_equals($desafio, $dados['desafio'])
        || !is_string($dados['sessao'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $dados['sessao'])) return false;
    $segredo = modulo_distribuido_decifrar($dados['chave'] ?? '', $secret . '|' . $desafio, 'sessao-chave');
    $chave = is_array($segredo) ? base64_decode((string)($segredo['chave'] ?? ''), true) : false;
    if ($chave === false || strlen($chave) !== 32) return false;
    return ['sessao' => $dados['sessao'], 'chave' => base64_encode($chave),
        'expira' => min((int)($dados['expira'] ?? 0), time() + MODULO_DISTRIBUIDO_SESSAO_TTL)];
}

/**
 * req-217 (receiver of `abrir`): asks the caller, at the address registered here, whether the challenge
 * is its own; only then creates the session.
 *
 * @param array  $dados   Envelope already validated with the installation secret.
 * @param string $peer    Who the caller is for this side: its app_id at the central, 'central' at the customer.
 * @param array  $retorno Channel config to the caller's *registered* address (endpoint, secret, transporte).
 * @return array|false Signed envelope with the session for the caller.
 */
function modulo_distribuido_sessao_conceder(array $dados, $secret, $peer, array $retorno, $pdo = null) {
    $desafio = $dados['desafio'] ?? null;
    if (!is_string($desafio) || !preg_match('/^[a-f0-9]{64}$/D', $desafio) || $secret === '' || empty($retorno['endpoint'])) return false;
    $pdo = $pdo ?? modulo_distribuido_pdo();
    $pergunta = ['modulo' => MODULO_DISTRIBUIDO_SLUG_CONTA, 'desafio' => $desafio, 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))];
    $app = (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    if ($app !== '') $pergunta['app_id'] = $app;
    $resposta = modulo_distribuido_enviar($pergunta, array_merge($retorno,
        ['slug' => MODULO_DISTRIBUIDO_SLUG_CONTA, 'acao' => 'confirmar', 'secret' => $secret,
            'timeout' => modulo_distribuido_prazo_confirmar($dados['prazo'] ?? null)]));
    $confirmacao = modulo_distribuido_envelope_resposta($resposta, $secret, $pdo);
    if (!is_array($confirmacao) || ($confirmacao['confirmado'] ?? false) !== true
        || !hash_equals($desafio, (string)($confirmacao['desafio'] ?? ''))) {
        error_log('MODULO-DISTRIBUIDO: origin not confirmed for ' . ($peer !== '' ? $peer : 'unknown peer'));
        return false;
    }
    $sessao = bin2hex(random_bytes(32));
    $chave = random_bytes(32);
    $expira = time() + MODULO_DISTRIBUIDO_SESSAO_TTL;
    $stmt = $pdo->prepare('INSERT INTO distributed_exchanges (id,kind,payload,expires_at,consumed) VALUES (?,?,?,?,0)');
    $stmt->execute([hash_hmac('sha256', 'sessao:' . $sessao, $secret), 'sessao',
        modulo_distribuido_cifrar(['chave' => base64_encode($chave), 'peer' => (string)$peer], $secret, 'sessao'), $expira]);
    return modulo_distribuido_envelope_assinado(['sessao' => $sessao, 'expira' => $expira, 'desafio' => $desafio,
        // Only who created the challenge can read the key, even if the answer is seen on the way.
        'chave' => modulo_distribuido_cifrar(['chave' => base64_encode($chave)], $secret . '|' . $desafio, 'sessao-chave')], $secret);
}

/** req-217 (receiver of `confirmar`): "yes, that challenge is mine", once, and only for whom it was made. */
function modulo_distribuido_confirmar_origem(array $dados, $secret, $peer, $pdo = null) {
    $desafio = is_string($dados['desafio'] ?? null) ? $dados['desafio'] : '';
    $registro = modulo_distribuido_registro_consumir($desafio, 'origem', $secret, $pdo);
    $confirmado = is_array($registro) && hash_equals((string)($registro['peer'] ?? ''), (string)$peer);
    return modulo_distribuido_envelope_assinado(['confirmado' => $confirmado, 'desafio' => $desafio], $secret);
}

/**
 * req-217 (receiver of an ordinary request): validated body, or false.
 *
 * With a session header the body must be signed with that session's key, and the session must belong to
 * `$peer`. Without it, only the old channel (origin confirmation off) accepts the installation secret.
 */
function modulo_distribuido_receber($corpo, $assinatura, $sessao, $secret, $slug, $peer, $pdo = null) {
    if (!is_string($sessao) || $sessao === '') {
        return modulo_distribuido_origem_ativa() ? false : modulo_distribuido_validar_envelope($corpo, $assinatura, $secret, $slug, $pdo);
    }
    if (!preg_match('/^[a-f0-9]{64}$/D', $sessao) || !is_string($secret) || $secret === '') return false;
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
        $stmt = $pdo->prepare('SELECT payload FROM distributed_exchanges WHERE id=? AND kind=? AND expires_at>=?');
        $stmt->execute([hash_hmac('sha256', 'sessao:' . $sessao, $secret), 'sessao', time()]);
        $registro = modulo_distribuido_decifrar($stmt->fetchColumn(), $secret, 'sessao');
    } catch (\Throwable $e) {
        return false;
    }
    if (!is_array($registro) || !hash_equals((string)($registro['peer'] ?? ''), (string)$peer)) return false;
    $chave = base64_decode((string)($registro['chave'] ?? ''), true);
    if ($chave === false || strlen($chave) !== 32) return false;
    return modulo_distribuido_validar_envelope($corpo, $assinatura, $chave, $slug, $pdo);
}

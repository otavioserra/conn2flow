<?php

global $_GESTOR;

require_once __DIR__ . '/../../bibliotecas/idiomas.php';
require_once __DIR__ . '/../../bibliotecas/ambiente-env.php';
require_once __DIR__ . '/../../bibliotecas/ambiente-segredos.php';
require_once __DIR__ . '/../../bibliotecas/autoridade-administrativa.php';
require_once __DIR__ . '/../../bibliotecas/ambiente-entrada.php';

$_GESTOR['modulo-id'] = 'admin-environment';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/admin-environment.json'), true);

// ===== Interfaces Auxiliares

function admin_environment_env_read(){
    if ((function_exists('demo_ativo') && demo_ativo())) return [];
    global $_GESTOR;
    
    // Usar as variáveis já carregadas pelo config.php via $_ENV
    // Isso evita conflito com a classe Dotenv que já foi usada no config.php
    // REQ-378: segredos não entram aqui; a tela só conhece o estado (ambiente_segredos_marcadores).
    $envData = [
        'SITE_NAME' => $_ENV['SITE_NAME'] ?? 'Conn2Flow',
        // req-132: limpeza do HTML entregue ao navegador (auto|on|off).
        'HTML_SANITIZE' => $_ENV['HTML_SANITIZE'] ?? 'auto',
        'HTML_SANITIZE_JS' => $_ENV['HTML_SANITIZE_JS'] ?? 'auto',
        // req-111 (CR-001): tokens adicionais de robô, complementares à lista embutida do core.
        'CRAWLER_TOKENS_EXTRA_ATIVO' => $_ENV['CRAWLER_TOKENS_EXTRA_ATIVO'] ?? 'false',
        'CRAWLER_TOKENS_EXTRA' => $_ENV['CRAWLER_TOKENS_EXTRA'] ?? '',
        // req-163: Acesso Restrito ao Site.
        'SITE_RESTRICTED_ACCESS' => $_ENV['SITE_RESTRICTED_ACCESS'] ?? 'false',
        'SITE_RESTRICTED_PROFILES' => $_ENV['SITE_RESTRICTED_PROFILES'] ?? '',
        // REQ-355 (BL-068): bloqueio de indexação global e por domínio.
        'SITE_NOINDEX' => $_ENV['SITE_NOINDEX'] ?? 'false',
        'SITE_NOINDEX_DOMAINS' => $_ENV['SITE_NOINDEX_DOMAINS'] ?? '',
        // REQ-355 (BL-046): logo do painel (vazio = padrão).
        'SITE_LOGO' => $_ENV['SITE_LOGO'] ?? '',
        // REQ-369: Logo Ícone (mobile da Topbar e Editbar) e favicon (vazio = padrão).
        'SITE_LOGO_ICON' => $_ENV['SITE_LOGO_ICON'] ?? '',
        'SITE_FAVICON' => $_ENV['SITE_FAVICON'] ?? '',
        // REQ-355 (BL-060): ambiente declarado (vazio = regra do config.php) e caixa de teste em pausa.
        'APP_ENV' => $_ENV['APP_ENV'] ?? '',
        'USUARIO_RECAPTCHA_ACTIVE' => $_ENV['USUARIO_RECAPTCHA_ACTIVE'] ?? 'false',
        'CAPTCHA_PROVIDER' => !empty($_ENV['CAPTCHA_PROVIDER']) ? $_ENV['CAPTCHA_PROVIDER'] : (filter_var($_ENV['USUARIO_RECAPTCHA_ACTIVE'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'google-recaptcha' : 'none'),
        'TURNSTILE_SITE_KEY' => $_ENV['TURNSTILE_SITE_KEY'] ?? '',
        'TURNSTILE_MODE' => $_ENV['TURNSTILE_MODE'] ?? 'managed',
        'USUARIO_RECAPTCHA_SITE' => $_ENV['USUARIO_RECAPTCHA_SITE'] ?? '',
        'USUARIO_RECAPTCHA_V2_ACTIVE' => $_ENV['USUARIO_RECAPTCHA_V2_ACTIVE'] ?? 'false',
        'USUARIO_RECAPTCHA_V2_SITE' => $_ENV['USUARIO_RECAPTCHA_V2_SITE'] ?? '',
        'EMAIL_ACTIVE' => $_ENV['EMAIL_ACTIVE'] ?? 'false',
        'EMAIL_HOST' => $_ENV['EMAIL_HOST'] ?? '',
        'EMAIL_USER' => $_ENV['EMAIL_USER'] ?? '',
        'EMAIL_SECURE' => $_ENV['EMAIL_SECURE'] ?? 'false',
        'EMAIL_PORT' => $_ENV['EMAIL_PORT'] ?? '587',
        'EMAIL_FROM' => $_ENV['EMAIL_FROM'] ?? '',
        'EMAIL_FROM_NAME' => $_ENV['EMAIL_FROM_NAME'] ?? '',
        'EMAIL_REPLY_TO' => $_ENV['EMAIL_REPLY_TO'] ?? '',
        'EMAIL_REPLY_TO_NAME' => $_ENV['EMAIL_REPLY_TO_NAME'] ?? '',
        // req-304: caixa de teste (mesma fonte do admin-comunicacao); ignorada em produção.
        // REQ-378: `${CHAVE}` gravado aqui por versões antigas chega resolvido e exibiria o segredo. Sai vazio.
        'MAIL_REDIRECT_TO' => ambiente_env_interpola('MAIL_REDIRECT_TO') ? '' : ($_ENV['MAIL_REDIRECT_TO'] ?? ''),
        'MAIL_REDIRECT_TO_PAUSED' => ambiente_env_interpola('MAIL_REDIRECT_TO_PAUSED') ? '' : ($_ENV['MAIL_REDIRECT_TO_PAUSED'] ?? ''),
        // REQ-374: cadastro público fechado por padrão (ausente/inválido = fechado).
        'SIGNUP_PUBLIC_ENABLED' => $_ENV['SIGNUP_PUBLIC_ENABLED'] ?? '',
        'LANGUAGES' => $_ENV['LANGUAGES'] ?? '',
        'LANGUAGE_DEFAULT' => $_ENV['LANGUAGE_DEFAULT'] ?? '',
        'LANGUAGE_WIDGET_ACTIVE' => $_ENV['LANGUAGE_WIDGET_ACTIVE'] ?? 'false',
        'LANGUAGE_AUTO_DETECT' => $_ENV['LANGUAGE_AUTO_DETECT'] ?? 'false',
        // ===== Autenticação, Login Social, 2FA e JWT (req-030 / BATCH-030)
        'AUTH_METHOD_PASSWORD_ACTIVE' => $_ENV['AUTH_METHOD_PASSWORD_ACTIVE'] ?? 'true',
        'AUTH_METHOD_GOOGLE_ACTIVE' => $_ENV['AUTH_METHOD_GOOGLE_ACTIVE'] ?? 'false',
        'OAUTH_GOOGLE_CLIENT_ID' => $_ENV['OAUTH_GOOGLE_CLIENT_ID'] ?? '',
        'AUTH_METHOD_META_ACTIVE' => $_ENV['AUTH_METHOD_META_ACTIVE'] ?? 'false',
        'OAUTH_META_APP_ID' => $_ENV['OAUTH_META_APP_ID'] ?? '',
        // REQ-322: credenciais validadas pelo botão "Testar conexão".
        'AUTH_METHOD_GOOGLE_TESTED' => $_ENV['AUTH_METHOD_GOOGLE_TESTED'] ?? 'false',
        'AUTH_METHOD_META_TESTED' => $_ENV['AUTH_METHOD_META_TESTED'] ?? 'false',
        'AUTH_METHOD_EMAIL_ACTIVE' => $_ENV['AUTH_METHOD_EMAIL_ACTIVE'] ?? 'false',
        'AUTH_METHOD_PASSKEY_ACTIVE' => $_ENV['AUTH_METHOD_PASSKEY_ACTIVE'] ?? 'false',
        'AUTH_2FA_REQUIRED' => $_ENV['AUTH_2FA_REQUIRED'] ?? 'false',
        'AUTH_2FA_METHOD_APP' => $_ENV['AUTH_2FA_METHOD_APP'] ?? 'true',
        'AUTH_2FA_METHOD_EMAIL' => $_ENV['AUTH_2FA_METHOD_EMAIL'] ?? 'true',
        'AUTH_2FA_ADMIN_REQUIRED' => $_ENV['AUTH_2FA_ADMIN_REQUIRED'] ?? 'false',
        'AUTH_JWT_ROTATION_DAYS' => $_ENV['AUTH_JWT_ROTATION_DAYS'] ?? '30',
        'AUTH_JWT_GRACE_HOURS' => $_ENV['AUTH_JWT_GRACE_HOURS'] ?? '24',
        'AUTH_API_ALLOWED_PROFILES' => $_ENV['AUTH_API_ALLOWED_PROFILES'] ?? '1',
    ];

    return $envData;
}

/** Grava no `.env` pelo escritor único do Core (REQ-378). `$sobTrava`: ver `ambiente_env_gravar()`. */
function admin_environment_env_write(array $data, ?callable $sobTrava = null): bool
{
    return ambiente_env_gravar($data, $sobTrava);
}

/**
 * REQ-407: seções do Salvar geral (as abas), com as chaves do `.env` de cada campo.
 *
 * Cada seção tem a própria versão: duas janelas em seções diferentes salvam sem desfazer uma à outra; na mesma seção, a
 * mais antiga é recusada. A lista de perfis da API tem a versão dela (REQ-404). Chaves que o servidor deduz
 * (`AUTH_METHOD_*_TESTED`, o sal do passe) ficam de fora.
 *
 * @return array<string,array<string,string[]>>
 */
function admin_environment_secoes(): array
{
    $secoes = [
        'site' => ['site_name', 'app_env', 'site_primary_domain', 'site_parked_domains', 'site_logo', 'site_logo_icon', 'site_favicon',
            'site_restricted_access', 'site_restricted_profiles', 'site_noindex', 'site_noindex_domains', 'html_sanitize', 'html_sanitize_js',
            'crawler_tokens_extra_ativo', 'crawler_tokens_extra'],
        'usuario' => ['signup_public_enabled', 'auth_method_password_active', 'auth_method_google_active', 'oauth_google_client_id',
            'oauth_google_client_secret', 'auth_method_meta_active', 'oauth_meta_app_id', 'oauth_meta_app_secret', 'auth_method_email_active',
            'auth_method_passkey_active',
            'auth_2fa_required', 'auth_2fa_method_app', 'auth_2fa_method_email', 'auth_2fa_admin_required', 'auth_jwt_rotation_days', 'auth_jwt_grace_hours',
            'captcha_provider', 'turnstile_site_key', 'turnstile_secret_key', 'turnstile_mode', 'usuario_recaptcha_active',
            'usuario_recaptcha_site', 'usuario_recaptcha_server', 'usuario_recaptcha_v2_active', 'usuario_recaptcha_v2_site',
            'usuario_recaptcha_v2_server'],
        'email' => ['email_active', 'email_host', 'email_user', 'email_pass', 'email_secure', 'email_port', 'email_from', 'email_from_name',
            'email_reply_to', 'email_reply_to_name', 'mail_redirect_to', 'mail_redirect_active'],
        'linguagem' => ['languages', 'language_default', 'language_widget_active', 'language_auto_detect'],
        'temas' => ['admin_appearance_enabled', 'access_appearance_enabled', 'site_theme_enabled', 'theme_admin_default', 'theme_site_default'],
    ];
    // REQ-430: a escolha dos temas padrão vai ao banco; do `.env`, só a reserva conta para a versão.
    $chaves = ['theme_admin_default' => ['ADMIN_APPEARANCE_DEFAULT'], 'theme_site_default' => ['SITE_THEME_DEFAULT'],
        'mail_redirect_to' => ['MAIL_REDIRECT_TO', 'MAIL_REDIRECT_TO_PAUSED'], 'mail_redirect_active' => ['MAIL_REDIRECT_TO', 'MAIL_REDIRECT_TO_PAUSED']];

    return array_map(static function (array $campos) use ($chaves) {
        $mapa = [];
        foreach ($campos as $campo) $mapa[$campo] = $chaves[$campo] ?? [strtoupper($campo)];
        return $mapa;
    }, $secoes);
}

/**
 * REQ-383: de onde vem o valor em vigor de cada campo. Devolve só o nome da origem, nunca o valor. Função PURA.
 *
 * O Dotenv é imutável: variável já definida no servidor vale mais que o `.env`, e salvar não a muda.
 *
 * @param array<string,string> $chaves Campo => chave do `.env`.
 * @param array|null|false $disco Retorno de `ambiente_env_disco()`: `null` sem arquivo, `false` ilegível.
 * @param array $processo Ambiente do processo, como carregado no início da requisição.
 * @return array<string,string> Campo => `env`, `default`, `server` ou `reference`. Vazio quando o arquivo é ilegível.
 */
function admin_environment_origens(array $chaves, array|false|null $disco, array $processo): array
{
    if ($disco === false) return [];
    $origens = [];
    foreach ($chaves as $campo => $chave) {
        $noArquivo = $disco !== null && array_key_exists($chave, $disco['valores']);
        if (array_key_exists($chave, $processo) && (!$noArquivo || (string)$processo[$chave] !== (string)$disco['valores'][$chave])) {
            $origens[$campo] = 'server';
        } elseif (!$noArquivo) {
            $origens[$campo] = 'default';
        } else {
            $origens[$campo] = in_array($chave, $disco['interpoladas'], true) ? 'reference' : 'env';
        }
    }

    return $origens;
}

/**
 * REQ-383: chave que fornece o endereço mostrado no redirecionamento. Desligado, a tela mostra o pausado. Função PURA.
 */
function admin_environment_origem_redirecionamento(array|false|null $disco, array $processo): string
{
    $valor = static fn(string $chave) => trim((string)($processo[$chave] ?? (is_array($disco) ? ($disco['valores'][$chave] ?? '') : '')));

    return $valor('MAIL_REDIRECT_TO') === '' && $valor('MAIL_REDIRECT_TO_PAUSED') !== '' ? 'MAIL_REDIRECT_TO_PAUSED' : 'MAIL_REDIRECT_TO';
}

/** REQ-407: versão de cada seção. `$env` null lê o arquivo. Lança `AutoridadeIndisponivelException`. */
function admin_environment_versoes(?array $env = null): array
{
    $env ??= autoridade_env();

    $versoes = array_map(static fn(array $campos) => autoridade_formulario_versao(array_values(array_unique(array_merge(...array_values($campos)))), $env),
        admin_environment_secoes());
    // REQ-430: parte da aba Temas mora no banco.
    $versoes['temas'] = hash('sha256', $versoes['temas'] . json_encode(aparencia_config_ler()));

    return $versoes;
}

/** REQ-407: versões que passam a valer depois de gravar `$data`. Chamar com o `.env` travado. */
function admin_environment_versoes_apos(array $data): array
{
    global $_GESTOR;

    try {
        $conteudo = @file_get_contents($_GESTOR['AUTH_PATH_SERVER'] . '.env');
        return $conteudo === false ? [] : admin_environment_versoes(ambiente_env_valores(ambiente_env_mesclar($conteudo, $data)));
    } catch (AutoridadeIndisponivelException | \Dotenv\Exception\InvalidFileException $e) {
        return [];
    }
}

/** REQ-407: seções cuja versão enviada não é a do `.env`. Sem versão, ou versão inválida, conta como obsoleta. */
function admin_environment_secoes_obsoletas(array $secoes, array $enviadas, ?array $env = null): array
{
    if (!$secoes) return [];
    $atuais = admin_environment_versoes($env);

    return array_values(array_filter($secoes, static fn($secao) => !is_string($enviadas[$secao] ?? null) || !hash_equals($atuais[$secao], $enviadas[$secao])));
}

/** REQ-407: valores aceitos nos seletores fechados. */
function admin_environment_opcoes(): array
{
    return [
        'html_sanitize' => ['auto', 'on', 'off'],
        'html_sanitize_js' => ['auto', 'off'],
        'captcha_provider' => ['none', 'google-recaptcha', 'cloudflare-turnstile'],
        'turnstile_mode' => ['managed', 'non-interactive', 'invisible'],
    ];
}

/** REQ-407: o valor gravado está fora da lista do seletor? Chave ausente vale o padrão. Função PURA. */
function admin_environment_opcao_desconhecida(string $campo, array $env): bool
{
    $chave = strtoupper($campo);
    if (!isset($env[$chave]) || ($campo === 'captcha_provider' && $env[$chave] === '')) return false;

    return !in_array($env[$chave], admin_environment_opcoes()[$campo], true);
}

/**
 * REQ-407: mostra o valor fora da lista como a opção selecionada. Sem isso o navegador exibiria a primeira opção como
 * se estivesse salva. `__atual__` só existe na tela: o servidor o recusa.
 */
function admin_environment_opcoes_desconhecidas_html(string $pagina, array $env, ?callable $rotulo = null): string
{
    $rotulo ??= static fn($id) => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $id]);
    foreach (array_keys(admin_environment_opcoes()) as $campo) {
        if (!admin_environment_opcao_desconhecida($campo, $env)) continue;
        $valor = trim((string)$env[strtoupper($campo)]);
        // Valor resolvido de outra variável pode ser um segredo: não aparece.
        if (ambiente_env_interpola(strtoupper($campo))) $valor = $rotulo('option-unknown-reference');
        $texto = str_replace('#valor#', $valor === '' ? '—' : $valor, $rotulo('option-unknown'));
        $opcao = '<option value="__atual__" selected>' . htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</option>';
        $pagina = (string)preg_replace_callback('~<select\b[^>]*\bid="' . $campo . '"[^>]*>~', static fn($m) => $m[0] . $opcao, $pagina, 1);
    }

    return $pagina;
}

/**
 * REQ-407: o que o Salvar pede para mudar, fora dos segredos (REQ-378) e da lista de perfis da API (REQ-404).
 *
 * Só vale o campo citado em `alteracoes[]`. Campo enviado sem estar citado é ignorado: ele só mostra o que havia na tela.
 * Citado e não enviado é recusado, porque ausente não quer dizer vazio.
 *
 * @return array{campos:array<string,string>,secoes:string[],versoes:array,code:?string}
 */
function admin_environment_alteracoes(array $post): array
{
    $recusa = static fn($code, $secoes = []) => ['campos' => [], 'secoes' => $secoes, 'versoes' => [], 'code' => $code];
    $segredos = ambiente_segredos_catalogo();
    $secaoDe = [];
    foreach (admin_environment_secoes() as $secao => $campos) $secaoDe += array_fill_keys(array_keys($campos), $secao);

    $declarados = $post['alteracoes'] ?? null;
    if ($declarados === null) {
        // Tela de antes desta regra: manda tudo o que tem, sem dizer o que mudou.
        $enviados = array_intersect_key(array_diff_key($secaoDe, $segredos), $post);
        if ($enviados) return $recusa('FORMULARIO_OBSOLETO', array_values(array_unique($enviados)));
        $declarados = [];
    }
    if (!is_array($declarados)) return $recusa('FORMULARIO_INVALIDO');

    $campos = $secoes = [];
    foreach ($declarados as $campo) {
        if (!is_string($campo) || !isset($secaoDe[$campo]) || isset($segredos[$campo]) || !is_string($post[$campo] ?? null)
            || !mb_check_encoding($post[$campo], 'UTF-8')) return $recusa('FORMULARIO_INVALIDO');
        $campos[$campo] = $post[$campo];
        $secoes[$secaoDe[$campo]] = true;
    }
    $limpar = is_array($post['segredos_limpar'] ?? null) ? $post['segredos_limpar'] : [];
    foreach ($segredos as $campo => $chave) {
        if (trim(is_string($post[$campo] ?? null) ? $post[$campo] : '') !== '' || in_array($chave, $limpar, true)) $secoes[$secaoDe[$campo]] = true;
    }

    return ['campos' => $campos, 'secoes' => array_keys($secoes), 'versoes' => is_array($post['versoes'] ?? null) ? $post['versoes'] : [], 'code' => null];
}

/** REQ-407: campos numéricos e a faixa aceita. */
function admin_environment_numeros(): array
{
    return ['email_port' => [1, 65535], 'auth_jwt_rotation_days' => [1, 100000], 'auth_jwt_grace_hours' => [0, 100000]];
}

/** REQ-407: resposta de uma recusa do Salvar. Nada foi gravado. */
function admin_environment_formulario_recusar(string $code, array $secoes = [], ?array $avaliacao = null): void
{
    global $_GESTOR;

    $texto = static fn($id) => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $id]);
    http_response_code($code === 'AUTORIDADE_INDISPONIVEL' ? 503 : (in_array($code, ['OPCAO_INVALIDA', 'NUMERO_INVALIDO', 'FORMULARIO_INVALIDO'], true) ? 422 : 409));
    if ($avaliacao !== null) {
        $_GESTOR['ajax-json'] = ['status' => 'error', 'code' => $code, 'message' => comunicacao_redirecionamento_texto($avaliacao)]
            + (isset($avaliacao['confirmacao']) ? ['confirmacao' => $avaliacao['confirmacao'], 'cancelado' => $texto('email-redirect-kept')] : []);
        return;
    }
    $nomes = implode(', ', array_map(static fn($secao) => $texto('form-section-' . $secao), $secoes));
    $ids = ['OPCAO_INVALIDA' => 'option-invalid', 'NUMERO_INVALIDO' => 'number-invalid', 'FORMULARIO_INVALIDO' => 'form-invalid',
        'AUTORIDADE_INDISPONIVEL' => 'secrets-error-unavailable'];
    $_GESTOR['ajax-json'] = [
        'status' => 'error',
        'code' => $code,
        'message' => str_replace('#secoes#', $nomes, $texto($ids[$code] ?? (preg_match('/^(ENTRADA|POLITICA)_/', $code) ? admin_environment_entrada_erro($code)[1] : 'form-stale'))),
        'sections' => $secoes,
    ];
}

/**
 * REQ-322: marcadores do Login Social, trocados em todas as ocorrências.
 *
 * Cada guia fica dentro da seção do seu provedor, então a mesma classe `hidden` esconde guia e campos.
 *
 * @param array $dados Valores lidos do .env (chaves em minúsculas, como em admin_environment_raiz()).
 * @param array|null $rotulos ['ok' => ..., 'pendente' => ...] — padrão: variáveis do módulo.
 */
function admin_environment_oauth_marcadores(array $dados, ?array $rotulos = null): array
{
    global $_GESTOR;

    if ($rotulos === null) {
        $rotulos = [
            'ok' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'oauth-test-status-ok']),
            'pendente' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'oauth-test-status-pending']),
        ];
    }
    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    $urls = admin_environment_oauth_urls((string)($dados['oauth_browser_origin'] ?? ''));
    $marcadores = [
        '#oauth-browser-origin#' => $html($dados['oauth_browser_origin'] ?? ''),
        // REQ-323: "Exclusão de dados do usuário" exigida pela Meta (página pública e callback).
        '#oauth-meta-deletion-url#' => $html($urls['deletionUrl']),
        '#oauth-meta-deletion-callback#' => $html($urls['deletionCallback']),
    ];
    foreach (['google' => 'client_id', 'meta' => 'app_id'] as $provider => $campo) {
        $ativo = ($dados['auth_method_' . $provider . '_active'] ?? 'false') === 'true';
        $testado = $ativo && ($dados['auth_method_' . $provider . '_tested'] ?? 'false') === 'true';
        $marcadores['#auth-' . $provider . '-section-class#'] = $ativo ? '' : 'hidden';
        $marcadores['#oauth-' . $provider . '-redirect-uri#'] = $html($dados['oauth_' . $provider . '_redirect_uri'] ?? '');
        $marcadores['#oauth-' . $provider . '-' . str_replace('_', '-', $campo) . '#'] = $html($dados['oauth_' . $provider . '_' . $campo] ?? '');
        // REQ-378: o segredo nunca é renderizado, mesmo que chegue em `$dados`.
        $marcadores['#oauth-' . $provider . '-' . ($provider === 'google' ? 'client' : 'app') . '-secret#'] = '';
        $marcadores['#oauth-' . $provider . '-tested#'] = $testado ? 'true' : 'false';
        $marcadores['#oauth-' . $provider . '-test-status#'] = $html($testado ? $rotulos['ok'] : $rotulos['pendente']);
    }
    return $marcadores;
}

/** BL-059: HTML do domínio efetivo de fallback; vazio quando não há domínio detectado. */
function admin_environment_dominio_detectado_html(string $dominio): string
{
    global $_GESTOR;
    if ($dominio === '') return '';
    $rotulo = gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'site-domains-detected']);
    return '<span class="w-full text-xs text-slate-600" data-domain-detected>'
        . htmlspecialchars((string)$rotulo, ENT_QUOTES, 'UTF-8') . ' <strong class="break-all">'
        . htmlspecialchars($dominio, ENT_QUOTES, 'UTF-8') . '</strong></span>';
}

function admin_environment_oauth_urls(string $origem): array
{
    global $_GESTOR;
    $origem = rtrim($origem, '/');
    $exclusao = ($_GESTOR['linguagem-padrao'] ?? 'pt-br') === 'pt-br' ? '/exclusao-de-dados/' : '/en/data-deletion/';
    return [
        'origin' => $origem,
        'google' => oauth_callback_uri('google', $origem),
        'meta' => oauth_callback_uri('meta', $origem),
        'deletionUrl' => $origem === '' ? '' : $origem . $exclusao,
        'deletionCallback' => $origem === '' ? '' : $origem . '/_api/auth/meta-data-deletion',
    ];
}

function admin_environment_language_catalog(string $root, array $active): array
{
    $catalog = [];
    $root = rtrim($root, '/\\') . '/';
    foreach (['resources/resources.map.php', 'project/resources/resources.map.php'] as $relative) {
        $path = $root . $relative;
        if (!is_file($path) || !is_readable($path)) {
            continue;
        }
        $map = (static fn(string $file) => include $file)($path);
        if (!is_array($map) || !is_array($map['languages'] ?? null)) {
            continue;
        }
        foreach ($map['languages'] as $code => $entry) {
            $code = idiomas_codigo_normalizar((string)$code);
            if ($code === null) {
                continue;
            }
            $name = $entry['name'] ?? null;
            $catalog[$code] ??= '';
            if ($catalog[$code] === '' && is_string($name) && trim($name) !== '') {
                $catalog[$code] = $name;
            }
        }
    }
    foreach ($active as $code) {
        $catalog[$code] ??= '';
    }

    return $catalog;
}

function admin_environment_language_settings(array $input, array $active, string $default, array $catalog): array
{
    $code = static function ($value) use ($catalog): ?string {
        if (!is_string($value) || preg_match('/[\r\n\x00]/', $value)) {
            return null;
        }
        $normalized = idiomas_codigo_normalizar($value);
        return $normalized !== null && array_key_exists($normalized, $catalog) ? $normalized : null;
    };

    if (array_key_exists('languages', $input)) {
        $submitted = $input['languages'];
        if (is_string($submitted)) {
            $submitted = explode(',', $submitted);
        }
        $active = [];
        foreach (is_array($submitted) ? $submitted : [] as $value) {
            $normalized = $code($value);
            if ($normalized === null) {
                return ['error' => 'languages-invalid'];
            }
            $active[$normalized] = $normalized;
        }
    }
    if (!$active) {
        return ['error' => 'languages-invalid'];
    }

    if (array_key_exists('language_default', $input)) {
        $default = $code($input['language_default']);
        if ($default === null) {
            return ['error' => 'language-default-invalid'];
        }
    }
    if (!in_array($default, $active, true)) {
        return ['error' => 'language-default-required'];
    }

    return ['LANGUAGES' => implode(',', $active), 'LANGUAGE_DEFAULT' => $default];
}

/** Valida o estado completo do parque antes de gravar as duas chaves juntas. */
function admin_environment_domain_settings(array $input, array $installation): array
{
    $primary = $input['site_primary_domain'] ?? null;
    $parked = $input['site_parked_domains'] ?? null;
    if (!is_string($primary) || !is_string($parked)) return ['error' => 'site-domains-invalid'];

    $domains = [];
    foreach ($parked === '' ? [] : explode(',', $parked) as $item) {
        $domain = gestor_dominio_normalizar($item);
        if ($domain === '') return ['error' => 'site-domains-invalid'];
        if (in_array($domain, $installation, true)) return ['error' => 'site-domains-protected'];
        if (in_array($domain, $domains, true)) return ['error' => 'site-domains-duplicate'];
        $domains[] = $domain;
    }

    if ($primary !== '') {
        $primary = gestor_dominio_normalizar($primary);
        if (!in_array($primary, array_merge($installation, $domains), true)) {
            return ['error' => 'site-domains-primary-invalid'];
        }
    }
    return ['SITE_PRIMARY_DOMAIN' => $primary, 'SITE_PARKED_DOMAINS' => implode(',', $domains)];
}

/**
 * REQ-355 (BL-068): interruptor global e lista de domínios sem indexação. Função PURA.
 *
 * @param array $input `site_noindex` ('true'|'false') e `site_noindex_domains` (lista separada por vírgula/linha).
 * @return array Chaves a gravar, `[]` quando nada veio, ou `['error' => id]`.
 */
function admin_environment_noindex_settings(array $input, array $atual = []): array
{
    // Só grava o que muda em relação ao efetivo: salvar outra aba não acrescenta chaves vazias ao .env.
    $data = [];
    if (array_key_exists('site_noindex', $input)) {
        if (!in_array($input['site_noindex'], ['true', 'false'], true)) return ['error' => 'site-noindex-invalid'];
        if (($input['site_noindex'] === 'true') !== gestor_site_noindex_global($atual['SITE_NOINDEX'] ?? 'false')) {
            $data['SITE_NOINDEX'] = $input['site_noindex'];
        }
    }
    if (array_key_exists('site_noindex_domains', $input)) {
        if (!is_string($input['site_noindex_domains'])) return ['error' => 'site-noindex-domains-invalid'];
        $invalidos = [];
        $dominios = gestor_site_noindex_dominios($input['site_noindex_domains'], $invalidos);
        if ($invalidos) return ['error' => 'site-noindex-domains-invalid'];
        if ($dominios !== gestor_site_noindex_dominios((string)($atual['SITE_NOINDEX_DOMAINS'] ?? ''))) {
            $data['SITE_NOINDEX_DOMAINS'] = implode(',', $dominios);
        }
    }
    return $data;
}

/**
 * REQ-355 (BL-046): logo do painel vindo do seletor de arquivos. Função PURA.
 *
 * @return array `['SITE_LOGO' => valor]`, `[]` quando nada veio, ou `['error' => id]`.
 */
function admin_environment_logo_settings(array $input, string $atual = ''): array
{
    return admin_environment_imagem_settings($input, 'site_logo', 'SITE_LOGO', gestor_site_logo_extensoes(), 'site-logo-invalid', $atual);
}

/**
 * REQ-369: regra comum dos campos de imagem da aba Site (logo, Logo Ícone, favicon). Função PURA.
 *
 * @param string $campo Nome do campo no POST.
 * @param string $chave Chave do `.env`.
 * @param array $extensoes Extensões aceitas (ver `gestor_site_imagem_normalizar`).
 * @param string $erro Id da variável de erro.
 * @return array `[$chave => valor]`, `[]` quando nada veio ou nada mudou, ou `['error' => $erro]`.
 */
function admin_environment_imagem_settings(array $input, string $campo, string $chave, array $extensoes, string $erro, string $atual = ''): array
{
    if (!array_key_exists($campo, $input)) return [];
    if (!is_string($input[$campo])) return ['error' => $erro];
    $imagem = gestor_site_imagem_normalizar($input[$campo], $extensoes);
    if ($imagem === null) return ['error' => $erro];
    // Sem mudança (inclusive chave ausente e campo vazio), nada a gravar.
    return $imagem === (gestor_site_imagem_normalizar($atual, $extensoes) ?? trim($atual)) ? [] : [$chave => $imagem];
}

/** REQ-369: Logo Ícone vindo do seletor de arquivos. Função PURA. */
function admin_environment_logo_icone_settings(array $input, string $atual = ''): array
{
    return admin_environment_imagem_settings($input, 'site_logo_icon', 'SITE_LOGO_ICON', gestor_site_logo_icone_extensoes(), 'site-logo-icon-invalid', $atual);
}

/** REQ-369: favicon vindo do seletor de arquivos (png, svg, ico, webp). Função PURA. */
function admin_environment_favicon_settings(array $input, string $atual = ''): array
{
    return admin_environment_imagem_settings($input, 'site_favicon', 'SITE_FAVICON', gestor_site_favicon_extensoes(), 'site-favicon-invalid', $atual);
}

/** REQ-355 (BL-060): valores de APP_ENV oferecidos no painel. */
function admin_environment_app_env_opcoes(): array
{
    return ['production', 'staging', 'development'];
}

/** Mesma regra de produção de `comunicacao_redirecionamento_status()` (REQ-304). */
function admin_environment_app_env_producao(string $ambiente): bool
{
    return in_array(strtolower(trim($ambiente)), ['production', 'prod', 'producao'], true);
}

/**
 * REQ-355 (BL-060): troca de APP_ENV. Função PURA.
 *
 * Só grava quando o valor muda em relação ao ambiente efetivo (sem APP_ENV no `.env`, o efetivo é
 * `production`, salvo DEVELOPMENT_ENV). Entrar ou sair de produção exige `app_env_confirmado=true`,
 * que a tela só envia depois do diálogo de confirmação.
 *
 * @param array $input `app_env` e `app_env_confirmado`.
 * @param string $efetivo Ambiente em vigor (`$_CONFIG['email']['ambiente']`).
 * @return array `[]` (nada a gravar), `['APP_ENV' => valor]` ou `['error' => id]`.
 */
function admin_environment_app_env_settings(array $input, string $efetivo): array
{
    if (!array_key_exists('app_env', $input)) return [];
    $novo = $input['app_env'];
    if (!is_string($novo)) return ['error' => 'app-env-invalid'];
    $novo = strtolower(trim($novo));
    $efetivo = strtolower(trim($efetivo));
    if ($novo === $efetivo) return [];
    // `prod`/`producao` em vigor e `production` escolhido: mesmo ambiente, nada a regravar.
    if (admin_environment_app_env_producao($novo) && admin_environment_app_env_producao($efetivo)) return [];
    if (!in_array($novo, admin_environment_app_env_opcoes(), true)) return ['error' => 'app-env-invalid'];
    $cruzaProducao = admin_environment_app_env_producao($novo) !== admin_environment_app_env_producao($efetivo);
    if ($cruzaProducao && ($input['app_env_confirmado'] ?? '') !== 'true') return ['error' => 'app-env-confirm-required'];
    return ['APP_ENV' => $novo];
}

/**
 * REQ-355 (BL-060): interruptor do redirecionamento de teste (MAIL_REDIRECT_TO). Função PURA.
 *
 * Desligar guarda o endereço em `MAIL_REDIRECT_TO_PAUSED` (o envio só lê `MAIL_REDIRECT_TO`), para
 * religar sem redigitar. Endereço vazio nunca desliga sozinho (REQ-407): só `mail_redirect_active=false`.
 * A trava de produção continua em `comunicacao_redirecionamento_status()`.
 *
 * @param array $input `mail_redirect_to` e, opcional, `mail_redirect_active`.
 * @param string $pausado Valor atual de `MAIL_REDIRECT_TO_PAUSED`.
 * @return array Chaves a gravar, `[]` ou `['error' => id]`.
 */
function admin_environment_mail_redirect_settings(array $input, string $pausado = '', ?string $atual = null): array
{
    if (!array_key_exists('mail_redirect_to', $input)) return [];
    $endereco = trim((string)$input['mail_redirect_to']);
    if ($endereco !== '' && !ambiente_env_email_valido($endereco)) return ['error' => 'email-redirect-invalid'];

    $ativo = $input['mail_redirect_active'] ?? null;
    if ($ativo === null) return $endereco === '' ? ['error' => 'email-redirect-required'] : ['MAIL_REDIRECT_TO' => $endereco];
    if (!in_array($ativo, ['true', 'false'], true)) return ['error' => 'email-redirect-invalid'];
    if ($ativo === 'true' && $endereco === '') return ['error' => 'email-redirect-required'];

    $data = [];
    $novo = $ativo === 'true' ? $endereco : '';
    // `$atual` null = desconhecido (grava sempre); senão só grava quando muda.
    if ($atual === null || $novo !== trim($atual)) $data['MAIL_REDIRECT_TO'] = $novo;
    $novoPausado = $ativo === 'true' ? '' : $endereco;
    if ($novoPausado !== $pausado) $data['MAIL_REDIRECT_TO_PAUSED'] = $novoPausado;
    return $data;
}

/**
 * REQ-374: controle do cadastro público (SIGNUP_PUBLIC_ENABLED). Função PURA.
 *
 * Só grava o que muda em relação ao efetivo (ausente/inválido = fechado). Reabrir (fechado → aberto)
 * exige `signup_public_confirmado=true`, enviado pela tela só depois do diálogo de confirmação. Fechar
 * nunca exige confirmação (reversão segura). Nunca grava valor fora de `true`/`false`.
 *
 * @param array $input `signup_public_enabled` ('true'|'false') e `signup_public_confirmado`.
 * @param array $atual Variáveis em vigor (`$_ENV`).
 * @return array `[]` (nada a gravar), `['SIGNUP_PUBLIC_ENABLED' => valor]` ou `['error' => id]`.
 */
function admin_environment_cadastro_publico_settings(array $input, array $atual = []): array
{
    if (!array_key_exists('signup_public_enabled', $input)) return [];
    $novo = $input['signup_public_enabled'];
    if (!is_string($novo) || !in_array($novo, ['true', 'false'], true)) return ['error' => 'signup-public-invalid'];

    $efetivoAberto = cadastro_publico_estado($atual)['aberto'];
    if (($novo === 'true') === $efetivoAberto) return [];
    if ($novo === 'true' && ($input['signup_public_confirmado'] ?? '') !== 'true') return ['error' => 'signup-public-confirm-required'];

    return ['SIGNUP_PUBLIC_ENABLED' => $novo];
}

/**
 * REQ-444: registra os nomes das chaves comuns que mudaram, nunca os valores. Segredos, chaves de controle, a lista de perfis da API e o
 * cadastro público têm evento próprio.
 *
 * @param array $atual Valores em vigor antes da gravação.
 * @param string[] $controle Chaves de controle que mudaram.
 * @param string $falha Vazio quando gravou; senão, o prefixo de `ambiente_segredos_auditar()`.
 */
function admin_environment_alteracao_registrar(array $data, array $atual, array $controle, string $falha): void
{
    $mudou = array_diff(array_keys(array_filter($data, static fn($valor, $chave) => (string)$valor !== (string)($atual[$chave] ?? ''), ARRAY_FILTER_USE_BOTH)),
        ambiente_segredos_catalogo(), $controle, [AUTORIDADE_ENV_LISTA], $falha === '' ? ['SIGNUP_PUBLIC_ENABLED'] : []);
    if (!$mudou) return;
    $operador = function_exists('gestor_usuario') ? (int)(gestor_usuario()['id_usuarios'] ?? 0) : 0;
    if (!function_exists('auditoria_registrar') && is_file(__DIR__ . '/../../bibliotecas/auditoria.php')) require_once __DIR__ . '/../../bibliotecas/auditoria.php';
    if (function_exists('auditoria_registrar')) auditoria_registrar('ambiente-alterado', ['operador' => $operador, 'mudou' => array_values($mudou),
        'resultado' => ['' => 'ok', 'resultado-incerto:' => 'incerto'][$falha] ?? 'falhou']);
}

/**
 * REQ-374: dados de exibição do cartão "Cadastro público" (estado efetivo, origem, idioma, perfil
 * inicial e prévia). Função PURA: `$perfilInicial` é o nome do perfil padrão do idioma ('' = nenhum).
 *
 * @return array<string,string> Valores já escapados, indexados pelo marcador da página.
 */
/**
 * REQ-374 R1-4: registra auditoria sem segredos SOMENTE após persistência bem-sucedida no `.env`.
 *
 * @param array $data Chaves gravadas no `.env`.
 * @param bool $success Resultado de `admin_environment_env_write($data)`.
 * @param callable|null $logger `fn(string $linha, string $arquivo): void` (padrão: `log_disco`).
 * @param int|null $operadorId Id do operador (padrão: `gestor_usuario()['id_usuarios']`).
 * @return bool true quando registrou a auditoria.
 */
function admin_environment_cadastro_publico_auditar_alteracao(array $data, bool $success, ?callable $logger = null, ?int $operadorId = null): bool
{
    if (!$success || !isset($data['SIGNUP_PUBLIC_ENABLED'])) return false;

    $valor = $data['SIGNUP_PUBLIC_ENABLED'] === 'true' ? 'true' : 'false';
    if ($operadorId === null) {
        $operadorId = function_exists('gestor_usuario') ? (int)(gestor_usuario()['id_usuarios'] ?? 0) : 0;
    }
    $linha = 'cadastro-publico alterado SIGNUP_PUBLIC_ENABLED=' . $valor . ' operador=' . (int)$operadorId;

    if ($logger !== null) {
        $logger($linha, 'cadastro-publico');
        return true;
    }
    if (!function_exists('auditoria_registrar') && is_file(__DIR__ . '/../../bibliotecas/auditoria.php')) require_once __DIR__ . '/../../bibliotecas/auditoria.php'; // REQ-444
    if (function_exists('auditoria_registrar')) auditoria_registrar('cadastro-publico', ['operador' => (int)$operadorId]);

    if (!function_exists('log_disco') && function_exists('gestor_incluir_biblioteca')) {
        gestor_incluir_biblioteca('log');
    }
    if (!function_exists('log_disco')) return false;

    log_disco($linha, 'cadastro-publico');
    return true;
}

function admin_environment_cadastro_publico_painel(array $env, string $idioma, string $perfilInicial, callable $rotulo, array $permissoes = [], bool $privilegiado = false): array
{
    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    $estado = cadastro_publico_estado($env);

    if ($perfilInicial === '') {
        $permTexto = $rotulo('signup-public-profile-none');
    } elseif ($privilegiado) {
        $permTexto = $rotulo('signup-public-permissions-privileged');
    } elseif (!empty($permissoes)) {
        $permTexto = implode(', ', array_values(array_unique(array_filter(array_map('strval', $permissoes), static fn($v) => trim($v) !== ''))));
    } else {
        $permTexto = $rotulo('signup-public-permissions-basic');
    }

    return [
        '#signup-public-checked#' => $estado['aberto'] ? 'checked' : '',
        '#signup-public-current#' => $estado['aberto'] ? 'true' : 'false',
        '#signup-public-state#' => $html($rotulo($estado['aberto'] ? 'signup-public-state-open' : 'signup-public-state-closed')),
        '#signup-public-origin#' => $html($rotulo('signup-public-origin-' . $estado['origem'])),
        '#signup-public-language#' => $html($idioma),
        '#signup-public-profile#' => $html($perfilInicial !== '' ? $perfilInicial : $rotulo('signup-public-profile-none')),
        '#signup-public-permissions#' => $html($permTexto),
        '#signup-public-preview#' => $html($rotulo($estado['aberto'] ? 'signup-public-preview-open' : 'signup-public-preview-closed')),
    ];
}

// ===== REQ-385: convite temporário de cadastro para grupos

/** Data e hora no fuso da instalação (o do PHP), com o nome do fuso. */
function admin_environment_convite_data(int $epoch): string
{
    $formato = (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => 'signup-invite-date-format']);

    return date($formato !== '' ? $formato : 'Y-m-d H:i', $epoch) . ' (' . date_default_timezone_get() . ')';
}

/**
 * O usuário tem esta operação do módulo? Exige que ela esteja cadastrada e concedida: sem o cadastro,
 * `gestor_acesso()` aceitaria o acesso comum ao módulo. A busca é no idioma do painel porque `gestor_acesso()` também é
 * assim: aceitar o cadastro de outro idioma cairia nesse mesmo acesso comum. Painel em um terceiro idioma precisa semear
 * a operação nele; até lá, recusa.
 */
function admin_environment_operacao_autorizada(string $operacao): bool
{
    global $_GESTOR;

    $cadastrada = banco_select_name('id', 'modulos_operacoes', "WHERE id='" . banco_escape_field($operacao) . "' AND modulo_id='admin-environment'"
        . " AND language='" . banco_escape_field($_GESTOR['linguagem-codigo']) . "' AND status='A'");

    return $cadastrada && gestor_acesso($operacao, 'admin-environment');
}

/** O usuário pode gerenciar convites? */
function admin_environment_convite_autorizado(): bool
{
    return admin_environment_operacao_autorizada('gerenciar-convites-cadastro');
}

/** Perfil inicial de quem se cadastrar no idioma do painel, pela mesma resolução da escrita (REQ-374). */
function admin_environment_convite_perfil(): array
{
    global $_GESTOR, $_CONFIG;

    $resolvido = cadastro_publico_perfil_resolver((string)$_GESTOR['linguagem-codigo'], (int)($_CONFIG['usuario-perfil-id-padrao'] ?? 0));

    return ['perfil_nome' => (string)($resolvido['perfil']['nome'] ?? ''), 'perfil_valido' => $resolvido['valido']];
}

/** Situação do convite para o painel. Nunca traz o link: ele só existe na resposta da geração. */
function admin_environment_convite_dados(): array
{
    $estado = cadastro_convite_estado();
    $autor = '';
    if ($estado['autor']) {
        $usuario = banco_select_name('nome', 'usuarios', "WHERE id_usuarios='" . (int)$estado['autor'] . "'");
        $autor = (string)($usuario[0]['nome'] ?? '');
    }

    return [
        'estado' => $estado['estado'],
        'estado_texto' => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => 'signup-invite-state-' . $estado['estado']]),
        'geracao' => $estado['geracao'],
        'expira_em' => $estado['expira_em'],
        'expira_em_texto' => $estado['expira_em'] === null ? '' : admin_environment_convite_data($estado['expira_em']),
        'autor' => $autor,
        'concluidos' => $estado['concluidos'],
        'publico_aberto' => cadastro_publico_estado()['aberto'],
    ] + admin_environment_convite_perfil();
}

/**
 * Marcadores do cartão "Convite por link". Função PURA.
 *
 * @param array $dados Saída de `admin_environment_convite_dados()`.
 * @param callable $rotulo `fn(string $id): string`.
 * @return array<string,string> Valores já escapados.
 */
function admin_environment_convite_marcadores(array $dados, callable $rotulo): array
{
    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    $opcoes = '';
    foreach (array_keys(cadastro_convite_prazos()) as $prazo) {
        $opcoes .= '<option value="' . $prazo . '"' . ($prazo === CADASTRO_CONVITE_PRAZO_PADRAO ? ' selected' : '') . '>'
            . $html($rotulo('signup-invite-deadline-' . $prazo)) . '</option>';
    }

    return [
        '#signup-invite-state#' => $html($dados['estado']),
        '#signup-invite-state-text#' => $html($dados['estado_texto']),
        '#signup-invite-generation#' => $html($dados['geracao']),
        '#signup-invite-expires#' => $html($dados['expira_em_texto'] !== '' ? $dados['expira_em_texto'] : '—'),
        '#signup-invite-author#' => $html($dados['autor'] !== '' ? $dados['autor'] : '—'),
        '#signup-invite-completed#' => $html($dados['concluidos']),
        '#signup-invite-profile#' => $html($dados['perfil_nome'] !== '' ? $dados['perfil_nome'] : $rotulo('signup-public-profile-none')),
        '#signup-invite-profile-valid#' => $dados['perfil_valido'] ? 'true' : 'false',
        '#signup-invite-public-open#' => $dados['publico_aberto'] ? 'true' : 'false',
        '#signup-invite-deadline-options#' => $opcoes,
    ];
}

/** Status HTTP e variável da mensagem de cada recusa do convite. Função PURA. */
function admin_environment_convite_erro(string $code): array
{
    $erros = [
        'FORBIDDEN' => [403, 'msg-access-denied'],
        'REAUTH_REQUIRED' => [403, 'signup-invite-error-reauth-required'],
        'REAUTH_INVALID' => [403, 'signup-invite-error-reauth-invalid'],
        'REAUTH_BLOCKED' => [403, 'signup-invite-error-reauth-blocked'],
        'REAUTH_UNAVAILABLE' => [403, 'signup-invite-error-reauth-unavailable'],
        'CONVITE_CONFLITO' => [409, 'signup-invite-error-conflict'],
        'CONVITE_PERFIL_INELEGIVEL' => [409, 'signup-invite-error-profile'],
        'CONVITE_PRAZO_INVALIDO' => [422, 'signup-invite-error-deadline'],
    ];

    return $erros[$code] ?? [503, 'signup-invite-error-unavailable'];
}

/**
 * Ações `convite-estado`, `convite-previa`, `convite-gerar` e `convite-revogar`. O método (somente POST) já foi
 * conferido em `admin_environment_start()` e o CSRF, no roteador.
 */
function admin_environment_ajax_convite(string $opcao): void
{
    global $_GESTOR;

    header('Cache-Control: no-store');

    $operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);
    $recusar = static function (string $code, bool $auditar = true) use (&$_GESTOR, $operador): void {
        [$http, $variavel] = admin_environment_convite_erro($code);
        http_response_code($http);
        if ($auditar) cadastro_convite_auditar('recusado', ['operador' => $operador, 'motivo' => strtolower(str_replace('_', '-', $code))]);
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'code' => $http === 503 ? 'CONVITE_INDISPONIVEL' : $code,
            'message' => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $variavel]),
        ];
    };

    if ($operador <= 0 || !admin_environment_convite_autorizado()) {
        $recusar('FORBIDDEN');
        return;
    }

    $prazo = is_string($_POST['prazo'] ?? null) ? $_POST['prazo'] : '';
    if ($opcao !== 'convite-estado' && $opcao !== 'convite-revogar' && !isset(cadastro_convite_prazos()[$prazo])) {
        $recusar('CONVITE_PRAZO_INVALIDO', false);
        return;
    }

    if ($opcao === 'convite-estado') {
        $_GESTOR['ajax-json'] = ['status' => 'Ok', 'data' => admin_environment_convite_dados()];
        return;
    }
    if ($opcao === 'convite-previa') {
        $_GESTOR['ajax-json'] = ['status' => 'Ok', 'data' => [
            'expira_em_texto' => admin_environment_convite_data(time() + cadastro_convite_prazos()[$prazo]),
        ] + admin_environment_convite_perfil()];
        return;
    }

    if ($opcao === 'convite-gerar' && !admin_environment_convite_perfil()['perfil_valido']) {
        $recusar('CONVITE_PERFIL_INELEGIVEL');
        return;
    }

    gestor_incluir_biblioteca('usuario');
    $senha = $_POST['reautenticacao_senha'] ?? null;
    $reautenticacao = usuario_reautenticar(is_string($senha) ? $senha : null);
    if (!$reautenticacao['ok']) {
        // Pedir a senha faz parte do fluxo normal; só o erro e o bloqueio interessam à auditoria.
        $recusar($reautenticacao['code'], $reautenticacao['code'] !== 'REAUTH_REQUIRED');
        return;
    }

    $esperada = $_POST['geracao_esperada'] ?? '';
    $esperada = is_string($esperada) && preg_match('/^\d{1,9}$/D', $esperada) ? (int)$esperada : -1;
    $resultado = $opcao === 'convite-gerar'
        ? cadastro_convite_gerar($prazo, $esperada, $operador)
        : cadastro_convite_revogar($esperada, $operador);
    if (!$resultado['ok']) {
        $recusar($resultado['code']);
        return;
    }

    cadastro_convite_auditar($opcao === 'convite-gerar' ? 'gerado' : 'revogado',
        ['geracao' => $resultado['geracao'], 'operador' => $operador] + ($opcao === 'convite-gerar' ? ['prazo' => $prazo] : []));

    $dados = admin_environment_convite_dados();
    if ($opcao === 'convite-gerar') $dados['url'] = cadastro_convite_url($resultado['token'], (string)$_GESTOR['linguagem-codigo']);
    $_GESTOR['ajax-json'] = ['status' => 'Ok', 'data' => $dados];
}

// ===== REQ-378: segredos do ambiente

/** Quem está logado pode gerir segredos e as chaves de controle? A senha é conferida à parte. */
function admin_environment_segredos_permitido(): bool
{
    return (int)(gestor_usuario()['id_usuarios'] ?? 0) > 0 && admin_environment_operacao_autorizada('gerenciar-segredos-ambiente');
}

/** Motivo de uma recusa já decidida: falta a operação ou as permissões não puderam ser lidas. */
function admin_environment_segredos_negado(): string
{
    try {
        autoridade_operacao_concedida((int)(gestor_usuario()['id_usuarios'] ?? 0), 'gerenciar-segredos-ambiente', 'admin-environment');
    } catch (AutoridadeIndisponivelException $e) {
        return 'AUTORIDADE_INDISPONIVEL';
    }

    return 'FORBIDDEN';
}

/**
 * Autoriza trocar, limpar ou rotacionar segredo: operação própria e identidade confirmada.
 *
 * @return string|null Código da recusa ou `null` quando autorizado.
 */
function admin_environment_segredos_autorizar(): ?string
{
    if (!admin_environment_segredos_permitido()) return admin_environment_segredos_negado();
    gestor_incluir_biblioteca('usuario');
    $senha = $_POST['reautenticacao_senha'] ?? null;
    $reautenticacao = usuario_reautenticar(is_string($senha) ? $senha : null);

    return $reautenticacao['ok'] ? null : $reautenticacao['code'];
}

/** Resposta AJAX de uma recusa. `$campos` são nomes de campos do formulário, nunca valores. */
function admin_environment_segredos_recusar(string $code, array $campos = []): void
{
    global $_GESTOR;

    [$http, $variavel, $reserva] = ambiente_segredos_erro($code);
    http_response_code($http);
    $texto = static fn($id) => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $id]);
    $_GESTOR['ajax-json'] = [
        'status' => 'error',
        'code' => $code,
        'message' => $texto($variavel) ?: $texto($reserva),
    ] + ($campos ? ['fields' => $campos] : []);
}

/** Valor em vigor de uma chave crítica, para comparar e mostrar. Função PURA. */
function admin_environment_critica_efetivo(string $chave, array $env): string
{
    $padrao = admin_environment_controle_chaves()[$chave];
    if ($chave === 'CAPTCHA_PROVIDER') return admin_environment_captcha_efetivo($env);
    if (in_array($padrao, ['true', 'false'], true)) return admin_environment_ligado($env, $chave) ? 'true' : 'false';

    return trim((string)($env[$chave] ?? $padrao));
}

/** @return string[] Chaves de `admin_environment_controle_chaves()` que o salvamento muda. Função PURA. */
function admin_environment_controle_mudou(array $data, array $atual): array
{
    return array_values(array_filter(array_keys(array_intersect_key($data, admin_environment_controle_chaves())),
        static fn($chave) => admin_environment_critica_efetivo($chave, $data + $atual) !== admin_environment_critica_efetivo($chave, $atual)));
}

/** REQ-412: nome de uma configuração crítica no idioma do painel. */
function admin_environment_critica_nome(string $chave): string
{
    return (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => 'critical-label-' . str_replace('_', '-', strtolower($chave))]) ?: $chave;
}

/** Itens de uma chave crítica que é lista, na forma normalizada, com o nome de cada um. `null` quando não é lista. */
function admin_environment_critica_itens(string $chave, string $valor): ?array
{
    if ($chave === 'SITE_PARKED_DOMAINS') {
        $itens = array_filter(array_map('trim', explode(',', $valor)), 'strlen');
        return array_combine($itens, $itens);
    }
    if ($chave !== 'SITE_RESTRICTED_PROFILES') return null;
    $perfis = gestor_site_acesso_restrito_perfis($valor);
    if (!$perfis) return [];
    $nomes = array_column(banco_select_name('id_usuarios_perfis,nome', 'usuarios_perfis', 'WHERE id_usuarios_perfis IN (' . implode(',', array_map('intval', $perfis)) . ')') ?: [], 'nome', 'id_usuarios_perfis');

    return array_combine($perfis, array_map(static fn($id) => $nomes[$id] ?? (string)$id, $perfis));
}

/** REQ-412: valor como aparece no resumo. */
function admin_environment_critica_valor(string $chave, string $valor): string
{
    $texto = static fn($id) => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $id]);
    $itens = admin_environment_critica_itens($chave, $valor);
    if ($itens === []) return $texto($chave === 'SITE_RESTRICTED_PROFILES' ? 'critical-value-any-profile' : 'critical-value-empty');
    if ($itens !== null) return implode(', ', $itens);
    if (in_array($valor, ['true', 'false'], true)) return $texto($valor === 'true' ? 'critical-value-on' : 'critical-value-off');

    return trim($valor) === '' ? $texto('critical-value-empty') : mb_scrub($valor, 'UTF-8');
}

/**
 * REQ-412: linha de uma mudança no resumo. Função PURA fora os textos e os nomes de perfil.
 *
 * Lista mostra o que entra e o que sai. Valor longo é cortado sem esconder a diferença. Quem depende de outra variável
 * do `.env` pode carregar um segredo e não é mostrado.
 */
function admin_environment_critica_linha(string $chave, string $antes, string $depois): string
{
    $texto = static fn($id) => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $id]);
    $campo = admin_environment_critica_nome($chave);
    $oculto = ambiente_env_interpola($chave);
    $de = $oculto ? null : admin_environment_critica_itens($chave, $antes);
    $para = admin_environment_critica_itens($chave, $depois);
    if ($de && $para) {
        $partes = [];
        foreach (['critical-list-added' => array_diff_key($para, $de), 'critical-list-removed' => array_diff_key($de, $para)] as $id => $itens) {
            if ($itens) $partes[] = str_replace('#itens#', implode(', ', $itens), $texto($id));
        }
        if ($partes) return $campo . ': ' . implode('; ', $partes);
    }

    $lados = [$oculto ? $texto('option-unknown-reference') : admin_environment_critica_valor($chave, $antes), admin_environment_critica_valor($chave, $depois)];
    if ($para === null) {
        $curtos = array_map(static fn($lado) => mb_strimwidth($lado, 0, 160, '…', 'UTF-8'), $lados);
        if ($curtos[0] === $curtos[1]) {
            $letras = array_map(static fn($lado) => mb_str_split($lado, 1, 'UTF-8'), $lados);
            for ($i = 0; isset($letras[0][$i], $letras[1][$i]) && $letras[0][$i] === $letras[1][$i]; $i++);
            $inicio = max(0, $i - 40);
            $curtos = array_map(static fn($lado) => ($inicio ? '…' : '') . mb_strimwidth($lado, $inicio, 160, '…', 'UTF-8'), $lados);
        }
        $lados = $curtos;
    }

    return strtr($texto('critical-line'), ['#campo#' => $campo, '#antes#' => $lados[0], '#depois#' => $lados[1]]);
}

/**
 * REQ-412: resumo das mudanças críticas. `null` quando não há o que perguntar.
 *
 * O redirecionamento, o `APP_ENV` e a reabertura do cadastro já têm pergunta própria, com o efeito de cada um.
 *
 * @param string[] $chaves Chaves críticas que mudam.
 * @return array{message:string,mudancas:array}|null
 */
function admin_environment_critica_resumo(array $chaves, array $data, array $atual): ?array
{
    $criticas = admin_environment_criticas();
    $chaves = array_diff($chaves, array_keys($criticas['redirect']), ($data['SIGNUP_PUBLIC_ENABLED'] ?? '') === 'true' ? ['SIGNUP_PUBLIC_ENABLED'] : []);
    if (!$chaves) return null;

    $texto = static fn($id) => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $id]);
    $linhas = $efeitos = $mudancas = [];
    foreach ($criticas as $assunto => $doAssunto) {
        foreach (array_intersect(array_keys($doAssunto), $chaves) as $chave) {
            $mudancas[$chave] = [admin_environment_critica_efetivo($chave, $atual), (string)$data[$chave]];
            $linhas[] = admin_environment_critica_linha($chave, ...$mudancas[$chave]);
            // REQ-377: a regra de quem administra tem efeito próprio, com quantos ainda vão configurar o aplicativo e quantos não têm senha.
            if ($chave === ADMIN_ENV_2FA) {
                $liga = two_factor_politica_admin($data);
                $pendentes = $liga ? admin_environment_politica_pendentes() : ['aplicativo' => 0, 'senha' => 0];
                $efeitos[$chave] = str_replace('#total#', (string)$pendentes['aplicativo'], $texto('critical-effect-admin-2fa-' . ($liga ? 'on' : 'off')));
                if ($pendentes['senha'] > 0) $efeitos[$chave] .= ' ' . str_replace('#total#', (string)$pendentes['senha'], $texto('critical-effect-admin-2fa-no-password'));
                continue;
            }
            $efeitos[$assunto] = $texto('critical-effect-' . $assunto);
        }
    }

    return [
        'message' => implode("\n\n", [$texto('critical-intro'), implode("\n", $linhas), implode("\n", $efeitos), $texto('critical-question')]),
        'mudancas' => $mudancas,
    ];
}

/** REQ-412: confirmação que vale só para esta pessoa, estas mudanças e até `$ate`. `serialize` guarda os bytes como estão. */
function admin_environment_critica_assinar(array $mudancas, int $ate): string
{
    return $ate . '.' . autoridade_formulario_versao(['mudanca'], ['mudanca' => serialize([$ate, (int)(gestor_usuario()['id_usuarios'] ?? 0), $mudancas])]);
}

/**
 * REQ-412: a pessoa viu e aceitou o que muda? Se não, deixa a pergunta (ou a recusa) em `ajax-json` e devolve `false`.
 *
 * Usada pelo Salvar e pelo teste do login social. Cancelar é não repetir o pedido: nada foi gravado. A confirmação vale 10 minutos.
 *
 * @param string[] $controle Chaves críticas que mudam.
 */
function admin_environment_critica_confirmar(array $controle, array $data, array $atual): bool
{
    global $_GESTOR;

    try {
        $resumo = admin_environment_critica_resumo($controle, $data, $atual);
        if ($resumo === null) return true;
        $limite = time() + 600;
        $recebida = $_POST['mudanca_confirmacao'] ?? null;
        if (is_string($recebida) && preg_match('/^(\d{1,12})\./', $recebida, $m) && (int)$m[1] >= time() && (int)$m[1] <= $limite
            && hash_equals(admin_environment_critica_assinar($resumo['mudancas'], (int)$m[1]), $recebida)) return true;
        $confirmacao = admin_environment_critica_assinar($resumo['mudancas'], $limite);
    } catch (AutoridadeIndisponivelException $e) {
        admin_environment_formulario_recusar('AUTORIDADE_INDISPONIVEL');
        return false;
    }
    http_response_code(409);
    $_GESTOR['ajax-json'] = ['status' => 'error', 'code' => 'MUDANCA_CONFIRMAR', 'message' => $resumo['message'], 'confirmacao' => $confirmacao,
        'cancelado' => gestor_variaveis(['modulo' => 'admin-environment', 'id' => 'critical-cancelled'])];

    return false;
}

/**
 * REQ-355 (BL-020): modo do seletor EMAIL_SECURE para um valor bruto do `.env`. Função PURA.
 *
 * `true`/`1`/`yes`/`on`/`smtps` = `ssl` e `starttls` = `tls` (mesmo efeito em comunicacao.php). `false`,
 * vazio e outros legados não têm equivalente exato: voltam em `legado` para aparecer como estão.
 *
 * @return array{modo:string,legado:?string}
 */
function admin_environment_email_secure_modo(string $bruto): array
{
    // Só ssl/tls/none são modos do seletor. Qualquer outro valor (true, 1, yes, on, smtps, starttls,
    // false, vazio/ausente...) aparece como "valor atual mantido" e não é regravado num Salvar comum.
    $valor = trim($bruto);
    if (in_array($valor, ['ssl', 'tls', 'none'], true)) return ['modo' => $valor, 'legado' => null];
    return ['modo' => '', 'legado' => $valor];
}

/** EMAIL_SECURE em vigor, cru: a MESMA fonte para a tela e para a validação do Salvar. */
function admin_environment_email_secure_atual(): string
{
    return trim((string)($_ENV['EMAIL_SECURE'] ?? ''));
}

/** Opções do seletor EMAIL_SECURE; o legado entra como opção própria, selecionada. */
function admin_environment_email_secure_opcoes_html(string $bruto, ?array $rotulos = null): string
{
    $rotulo = static function ($id) use ($rotulos) {
        if ($rotulos !== null) return (string)($rotulos[$id] ?? $id);
        global $_GESTOR;
        return (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id]);
    };
    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    $atual = admin_environment_email_secure_modo($bruto);
    $saida = '';
    if ($atual['legado'] !== null) {
        $texto = str_replace('#valor#', $atual['legado'] === '' ? '—' : $atual['legado'], $rotulo('email-secure-option-legacy'));
        $saida .= '<option value="' . $html($atual['legado']) . '" selected>' . $html($texto) . '</option>';
    }
    foreach (['ssl', 'tls', 'none'] as $modo) {
        $saida .= '<option value="' . $modo . '"' . ($atual['modo'] === $modo ? ' selected' : '') . '>'
            . $html($rotulo('email-secure-option-' . $modo)) . '</option>';
    }
    return $saida;
}

/**
 * REQ-355 (BL-020): gravação de EMAIL_SECURE. Função PURA.
 *
 * @return array `[]` (nada veio ou legado mantido), `['EMAIL_SECURE' => modo]` ou `['error' => id]`.
 */
function admin_environment_email_secure_settings(array $input, string $atual): array
{
    if (!array_key_exists('email_secure', $input)) return [];
    $valor = $input['email_secure'];
    if (!is_string($valor)) return ['error' => 'email-secure-invalid'];
    if (in_array($valor, ['ssl', 'tls', 'none'], true)) return ['EMAIL_SECURE' => $valor];
    // Legado exibido como está: só passa quando é exatamente o valor em vigor (nada a gravar).
    if (trim($valor) === trim($atual) && admin_environment_email_secure_modo($atual)['legado'] !== null) return [];
    return ['error' => 'email-secure-invalid'];
}

/**
 * REQ-355 (BL-068): domínios do parque (marcados ou não) e o que sobra para o campo livre. Função PURA.
 *
 * @return array{parque:array<string,bool>,extra:array}
 */
function admin_environment_noindex_lista(array $bloqueados, array $parque): array
{
    $marcados = [];
    foreach ($parque as $dominio) {
        $marcados[$dominio] = in_array($dominio, $bloqueados, true);
    }
    return ['parque' => $marcados, 'extra' => array_values(array_diff($bloqueados, $parque))];
}

/**
 * REQ-391: linhas de `usuarios_perfis` para a lista de perfis da API: os do sistema, em todos os idiomas, e os ids
 * já gravados ou pedidos, sejam de quem forem.
 *
 * @param string[] $ids Ids numéricos que precisam entrar mesmo removidos ou de equipe.
 */
function admin_environment_api_perfis_linhas(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn($id) => preg_match('/^[1-9][0-9]{0,9}$/D', $id) === 1)));
    $linhas = banco_select([
        'tabela' => 'usuarios_perfis',
        'campos' => ['id_usuarios_perfis', 'id', 'nome', 'language', 'status', 'id_usuarios_dono'],
        'extra' => "WHERE (status!='D' AND id_usuarios_dono IS NULL)"
            . ($ids ? " OR id_usuarios_perfis IN ('" . implode("','", $ids) . "')" : '') . ' ORDER BY nome ASC, id_usuarios_perfis ASC',
    ]);

    return is_array($linhas) ? array_values($linhas) : [];
}

/**
 * REQ-391: ids do MESMO perfil do sistema em todos os idiomas (mesmo identificador textual, que é a chave das
 * permissões em `usuarios_perfis_modulos*`). Vazio se o id não existe, foi removido ou é de equipe. Função PURA.
 *
 * @return string[]
 */
function admin_environment_api_perfis_equivalentes(string $id, array $linhas): array
{
    $doSistema = static fn($linha) => ($linha['status'] ?? '') !== 'D' && empty($linha['id_usuarios_dono']);
    foreach ($linhas as $alvo) {
        if ((string)$alvo['id_usuarios_perfis'] !== $id || !$doSistema($alvo)) continue;
        $ids = [];
        foreach ($linhas as $linha) {
            if ($doSistema($linha) && (string)$linha['id'] === (string)$alvo['id']) $ids[] = (string)$linha['id_usuarios_perfis'];
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    return [];
}

/** REQ-391: algum id da lista é de um perfil existente? Sem nenhum, a API recusa todos. Função PURA. */
function admin_environment_api_perfis_eficaz(array $ids, array $linhas): bool
{
    foreach ($linhas as $linha) {
        if (($linha['status'] ?? '') !== 'D' && in_array((string)$linha['id_usuarios_perfis'], $ids, true)) return true;
    }

    return false;
}

/**
 * REQ-391: uma entrada por perfil, juntando os idiomas. Os gravados que o idioma do painel não tem (outro idioma,
 * equipe, removido ou inexistente) também entram, para que nada autorizado fique fora da tela. Função PURA.
 *
 * @param string[] $gravados Lista em vigor.
 * @return array<int,array{valor:string,nome:string,autorizados:string[],faltam:string[]}>
 */
function admin_environment_api_perfis_grupos(array $linhas, array $gravados, string $idioma): array
{
    $gravados = array_values(array_unique(array_filter($gravados, static fn($id) => preg_match('/^[1-9][0-9]*$/D', $id) === 1)));
    $nomes = [];
    $ordem = [];
    foreach ($linhas as $linha) {
        $id = (string)$linha['id_usuarios_perfis'];
        $nomes[$id] = (string)($linha['nome'] ?? '') !== '' ? (string)$linha['nome'] : (string)$linha['id'];
        if (($linha['language'] ?? '') === $idioma && admin_environment_api_perfis_equivalentes($id, $linhas)) $ordem[] = $id;
    }

    $grupos = [];
    $vistos = [];
    foreach (array_merge($ordem, $gravados) as $id) {
        if (in_array($id, $vistos, true)) continue;
        $ids = admin_environment_api_perfis_equivalentes($id, $linhas) ?: [$id];
        array_push($vistos, ...$ids);
        $grupos[] = [
            'valor' => $id,
            'nome' => $nomes[$id] ?? '',
            'autorizados' => array_values(array_intersect($ids, $gravados)),
            'faltam' => array_values(array_diff($ids, $gravados)),
        ];
    }

    return $grupos;
}

/**
 * REQ-391: lista de perfis da API na aba API. A chave marcada diz que o perfil está autorizado em ao menos um idioma,
 * e os números mostram em quais. Se falta algum, uma segunda chave o autoriza: salvar sem mexer não amplia nada.
 *
 * @param array|null $rotulos Testes: id => texto.
 * @param bool $bloqueado REQ-404: sem autoridade para mudar a lista, as chaves só mostram a situação.
 */
function admin_environment_api_perfis_html(array $linhas, array $gravados, string $idioma, ?array $rotulos = null, bool $bloqueado = false): string
{
    $rotulo = static function ($id) use ($rotulos) {
        if ($rotulos !== null) return (string)($rotulos[$id] ?? $id);
        global $_GESTOR;
        return (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id]);
    };
    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    $idiomas = array_column($linhas, 'language', 'id_usuarios_perfis');
    $numeros = static fn(array $ids) => implode(', ', array_map(static fn($id) => trim('#' . $id . ' ' . ($idiomas[$id] ?? '')), $ids));
    $chave = static fn($classe, $valor, $dica, $nome, $ids, $marcado) => '<label class="c2fc-chave" data-c2f-dica="' . $html($dica) . '">'
        . '<input type="checkbox" class="' . $classe . '" value="' . $html($valor) . '" aria-label="' . $html($dica . ': ' . trim($nome . ' ' . $ids)) . '"' . ($marcado ? ' checked' : '') . ($bloqueado ? ' disabled' : '') . '>'
        . '<span class="c2fc-chave-trilho" aria-hidden="true"></span>'
        . '<span class="c2fc-chave-rotulo">' . $html($nome) . ' <small class="c2fc-campo-ajuda">' . $html($ids) . '</small></span></label>';

    $saida = '';
    if (!$bloqueado && !admin_environment_api_perfis_eficaz($gravados, $linhas)) {
        $saida .= '<div class="c2fc-nota c2fc-nota-alerta">' . $html($rotulo('api-profiles-lockout')) . '</div>';
    }
    $grupos = admin_environment_api_perfis_grupos($linhas, $gravados, $idioma);
    if (!$grupos) $saida .= '<div class="c2fc-nota c2fc-nota-alerta">' . $html($rotulo('api-profiles-empty')) . '</div>';
    foreach ($grupos as $grupo) {
        $marcado = $grupo['autorizados'] !== [];
        $saida .= '<div class="auth-api-profile-group grid justify-items-start gap-2">'
            . $chave('auth-api-profile', $grupo['valor'], $rotulo('env-switch-api-profile-tip'), $grupo['nome'], $numeros($grupo['autorizados'] ?: $grupo['faltam']), $marcado);
        if ($marcado && $grupo['faltam']) {
            $saida .= $chave('auth-api-profile-missing', $grupo['faltam'][0], $rotulo('env-switch-api-profile-equivalent-tip'),
                $rotulo('api-profiles-equivalent') . ' ' . $grupo['nome'], $numeros($grupo['faltam']), false);
        }
        $saida .= '</div>';
    }

    return $saida;
}

/** REQ-404: status HTTP e variável de cada recusa da autoridade de publicação. Função PURA. */
function admin_environment_autoridade_erro(string $code): array
{
    $erros = [
        'SEM_PUBLICADOR' => [403, 'api-authority-no-publisher'],
        'NAO_PUBLICADOR' => [403, 'api-authority-not-publisher'],
        'AUTOCONCESSAO' => [403, 'api-authority-self'],
        'ULTIMO_PUBLICADOR' => [409, 'api-authority-last'],
        'FORMULARIO_OBSOLETO' => [409, 'api-authority-stale'],
        // REQ-413: o texto é o mesmo das outras telas de autoridade, no módulo `interface`.
        'PADRAO_PUBLICA' => [409, 'authority-padrao-publica'],
        'AUTORIDADE_OCUPADA' => [503, 'api-authority-busy'],
        'AUTORIDADE_INDISPONIVEL' => [503, 'api-authority-unavailable'],
    ];

    return $erros[$code] ?? [403, 'api-authority-forbidden'];
}

/** REQ-404: variável do texto da recusa. Quando ninguém em uso tem a operação, "peça a outra conta" não ajudaria. */
function admin_environment_autoridade_variavel(string $code): string
{
    if ($code === 'FORBIDDEN') {
        try {
            if (!in_array(AUTORIDADE_OPERACAO_PUBLICACAO, autoridade_sensiveis_em_uso()['operacoes'], true)) return 'api-authority-nobody';
        } catch (AutoridadeIndisponivelException $e) {
            // A recusa já está decidida; sem a leitura, fica o texto geral.
        }
    }

    return admin_environment_autoridade_erro($code)[1];
}

/** REQ-404: resposta e auditoria de uma recusa. Nada foi gravado, nem a parte comum do salvamento. */
function admin_environment_autoridade_recusar(string $code, array $incluir, array $retirar): void
{
    global $_GESTOR;

    autoridade_auditar('publicacao-recusada', ['motivo' => strtolower(str_replace('_', '-', $code)), 'operador' => (int)(gestor_usuario()['id_usuarios'] ?? 0),
        'incluir' => $incluir, 'retirar' => $retirar]);
    http_response_code(admin_environment_autoridade_erro($code)[0]);
    $variavel = admin_environment_autoridade_variavel($code);
    $texto = static fn($id) => (string)gestor_variaveis(['modulo' => str_starts_with($id, 'authority-') ? 'interface' : 'admin-environment', 'id' => $id]);
    $_GESTOR['ajax-json'] = [
        'status' => 'error',
        'code' => $code,
        'message' => trim(($texto($variavel) ?: $texto('msg-access-denied')) . ' ' . $texto('api-authority-nothing-saved')),
    ];
}

/**
 * REQ-404: lista de perfis da API com a versão do formulário, o motivo de quem não pode mudá-la e os perfis a revisar.
 *
 * A revisão só mostra a ambiguidade (número que não é de administrador, perfil sem conta, administrador de outro idioma
 * fora da lista); quem corrige é uma pessoa autorizada.
 */
function admin_environment_api_perfis_painel(array $linhas, array $gravados, string $idioma): string
{
    $rotulo = static fn($id) => (string)gestor_variaveis(['modulo' => 'admin-environment', 'id' => $id]);
    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');

    $decisao = autoridade_publicacao_decidir((int)(gestor_usuario()['id_usuarios'] ?? 0));
    $versao = '';
    $revisar = '';
    try {
        $versao = autoridade_formulario_versao([AUTORIDADE_ENV_LISTA]);
        foreach (autoridade_inventario() as $perfil) {
            if (!$perfil['avisos']) continue;
            $motivos = implode('; ', array_map(static fn($aviso) => $rotulo('api-review-' . $aviso), $perfil['avisos']));
            $revisar .= '<li>' . $html(trim($perfil['nome'] . ' #' . $perfil['id'] . ' ' . $perfil['language']) . ': ' . $motivos) . '</li>';
        }
    } catch (AutoridadeIndisponivelException $e) {
        $decisao = ['ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL'];
    }

    $saida = '<span hidden data-api-profiles-version="' . $html($versao) . '"></span>';
    if (!$decisao['ok']) {
        $saida .= '<div class="c2fc-nota c2fc-nota-alerta">' . $html($rotulo(admin_environment_autoridade_variavel($decisao['code']))) . '</div>';
    }
    $saida .= admin_environment_api_perfis_html($linhas, $gravados, $idioma, null, !$decisao['ok']);
    if ($revisar !== '') {
        $saida .= '<div class="c2fc-nota"><strong>' . $html($rotulo('api-review-title')) . '</strong><ul>' . $revisar . '</ul></div>';
    }

    return $saida;
}

/**
 * REQ-391: perfis autorizados na API. A tela envia só o que o operador mudou (`auth_api_profiles_add` e
 * `auth_api_profiles_remove`); sem mudança, a chave do `.env` não é tocada. Cada id vale para o mesmo perfil em todos
 * os idiomas. Os demais ids gravados ficam como estão. Função PURA.
 *
 * A lista completa (`auth_api_allowed_profiles`) vinha de telas antigas, que não viam os outros idiomas: igual à atual
 * não muda nada; diferente é recusada.
 *
 * @param string[] $atuais Saída de `usuario_api_perfis_privilegiados()`.
 * @param array $linhas Saída de `admin_environment_api_perfis_linhas()`.
 * @return array `[]`, `['AUTH_API_ALLOWED_PROFILES' => lista]` ou `['error' => id]`.
 */
function admin_environment_api_perfis_settings(array $input, array $atuais, array $linhas): array
{
    $listas = [];
    foreach (['auth_api_profiles_add', 'auth_api_profiles_remove', 'auth_api_allowed_profiles'] as $campo) {
        $valor = $input[$campo] ?? '';
        if (!is_string($valor) || !preg_match('/^(?:[1-9][0-9]*(?:,[1-9][0-9]*)*)?$/D', $valor)) return ['error' => 'api-profiles-invalid'];
        $listas[$campo] = $valor === '' ? [] : explode(',', $valor);
    }
    if (array_key_exists('auth_api_allowed_profiles', $input)) {
        $lista = $listas['auth_api_allowed_profiles'];
        if (array_diff($lista, $atuais) || array_diff($atuais, $lista)) return ['error' => 'api-profiles-invalid'];
    }

    $incluir = $retirar = [];
    foreach ($listas['auth_api_profiles_add'] as $id) {
        $ids = admin_environment_api_perfis_equivalentes($id, $linhas);
        if (!$ids) return ['error' => 'api-profiles-invalid'];
        $incluir = array_merge($incluir, $ids);
    }
    foreach ($listas['auth_api_profiles_remove'] as $id) {
        $ids = admin_environment_api_perfis_equivalentes($id, $linhas) ?: (in_array($id, $atuais, true) ? [$id] : []);
        if (!$ids) return ['error' => 'api-profiles-invalid'];
        $retirar = array_merge($retirar, $ids);
    }
    if (array_intersect($incluir, $retirar)) return ['error' => 'api-profiles-invalid'];

    $novos = array_values(array_unique(array_merge(array_diff($atuais, $retirar), $incluir)));
    if (!array_diff($novos, $atuais) && !array_diff($atuais, $novos)) return [];
    if (!admin_environment_api_perfis_eficaz($novos, $linhas)) return ['error' => 'api-profiles-lockout'];

    return ['AUTH_API_ALLOWED_PROFILES' => implode(',', $novos)];
}

function admin_environment_test_recaptcha($token, $serverKey){
    global $_GESTOR;
    gestor_incluir_biblioteca('seguranca');
    $arrResponse = gestor_captcha_validar($token, ['provider' => 'google-recaptcha', 'secret' => $serverKey, 'return_response' => true]);
    if(!is_array($arrResponse)) $arrResponse = [];
    
    // Verificar se a resposta foi bem-sucedida
    if (!empty($arrResponse['success']) && isset($arrResponse['score'])) {
        $score = $arrResponse['score'];
        $action = $arrResponse['action'] ?? '';
        
        // Para teste, consideramos sucesso se score >= 0.5
        if ($score >= 0.5) {
            return [
                'success' => true,
                'score' => $score,
                'action' => $action,
                'message' => str_replace('{score}', $score, gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-test-success')))
            ];
        } else {
            return [
                'success' => false,
                'score' => $score,
                'action' => $action,
                'message' => str_replace('{score}', $score, gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-test-low-score')))
            ];
        }
    }

    // Se não foi sucesso, verificar códigos de erro
    $errorCodes = $arrResponse['error-codes'] ?? [];
    $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-generic'));
    
    if (in_array('missing-input-secret', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-missing-secret'));
    } elseif (in_array('invalid-input-secret', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-invalid-secret'));
    } elseif (in_array('missing-input-response', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-missing-response'));
    } elseif (in_array('invalid-input-response', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-invalid-response'));
    } elseif (in_array('timeout-or-duplicate', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-timeout-duplicate'));
    }
    
    return [
        'success' => false,
        'error_codes' => $errorCodes,
        'message' => $errorMessage
    ];
}

function admin_environment_test_recaptcha_v2($token, $serverKey){
    global $_GESTOR;
    gestor_incluir_biblioteca('seguranca');
    $arrResponse = gestor_captcha_validar($token, ['provider' => 'google-recaptcha', 'secret' => $serverKey, 'v2' => true, 'return_response' => true]);
    if(!is_array($arrResponse)) $arrResponse = [];
    
    // Verificar se a resposta foi bem-sucedida (V2 não possui score)
    if (!empty($arrResponse['success'])) {
        return [
            'success' => true,
            'hostname' => $arrResponse['hostname'] ?? '',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-v2-test-success'))
        ];
    }

    // Se não foi sucesso, verificar códigos de erro
    $errorCodes = $arrResponse['error-codes'] ?? [];
    $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-generic'));
    
    if (in_array('missing-input-secret', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-missing-secret'));
    } elseif (in_array('invalid-input-secret', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-invalid-secret'));
    } elseif (in_array('missing-input-response', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-missing-response'));
    } elseif (in_array('invalid-input-response', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-invalid-response'));
    } elseif (in_array('timeout-or-duplicate', $errorCodes)) {
        $errorMessage = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-timeout-duplicate'));
    }
    
    return [
        'success' => false,
        'error_codes' => $errorCodes,
        'message' => $errorMessage
    ];
}

function admin_environment_test_email($config){
    global $_GESTOR;
    
    // Enviar email de teste
    gestor_incluir_biblioteca('comunicacao');

    $default = [
        'destinatarios' => [
            [
                'email' => $config['EMAIL_FROM'],
                'nome' => $config['EMAIL_FROM_NAME']
            ]
        ],
        'mensagem' => [
            'assunto' => 'Teste de Email - Admin Environment - nº ' . date('YmdHis'),
            'html' => '<h1>Teste de Configuração de Email</h1><p>Este é um email de teste enviado pelo módulo Admin Environment.</p><p>Data/Hora: ' . date('d/m/Y H:i:s') . '</p>'
        ]
    ];

    $default = array_merge($default, $config);

    return comunicacao_email($default);
}

/**
 * Badge de perfil do Acesso Restrito ao Site (req-163). O JavaScript monta o mesmo markup ao
 * adicionar um perfil pela busca — mudar um lado exige mudar o outro.
 */
function admin_environment_perfil_badge($perfilId, $perfilNome, $remover){
    $perfilId = htmlspecialchars((string)$perfilId, ENT_QUOTES, 'UTF-8');
    $rotulo = $perfilNome !== '' ? htmlspecialchars((string)$perfilNome, ENT_QUOTES, 'UTF-8').' ' : '';
    $acao = htmlspecialchars($remover, ENT_QUOTES, 'UTF-8');

    return '<span class="site-restricted-profile c2fc-rotulo c2fc-cor-blue flex-wrap gap-1" data-id="'.$perfilId.'">'
        . $rotulo.'<span>#'.$perfilId.'</span>'
        . '<a href="#" class="site-restricted-profile-remove c2fc-botao c2fc-botao-perigo-suave c2fc-botao-pequeno c2fc-botao-icone" aria-label="'.$acao.' '.$rotulo.'#'.$perfilId.'"><span aria-hidden="true">&times;</span></a>'
        . '</span>';
}

/**
 * REQ-355: marcadores da aba Site para indexação (BL-068), logo (BL-046) e APP_ENV (BL-060).
 *
 * @param array $envData Saída de admin_environment_env_read().
 * @param array|null $ctx Testes: `parque`, `hosts`, `ambiente`, `urlRaiz`, `conteudos`, `rotulos` (id => texto).
 */
function admin_environment_site_extras_marcadores(array $envData, ?array $ctx = null): array
{
    global $_GESTOR, $_CONFIG;

    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    $rotulo = static function ($id) use ($ctx) {
        if (isset($ctx['rotulos'])) return (string)($ctx['rotulos'][$id] ?? $id);
        global $_GESTOR;
        return (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id]);
    };
    $parque = $ctx['parque'] ?? gestor_dominios_parque();
    $hosts = $ctx['hosts'] ?? gestor_site_noindex_hosts_requisicao();
    $ambiente = (string)($ctx['ambiente'] ?? ($_CONFIG['email']['ambiente'] ?? 'production'));
    $urlRaiz = (string)($ctx['urlRaiz'] ?? ($_GESTOR['url-raiz'] ?? '/'));

    // ===== Indexação
    $global = gestor_site_noindex_global($envData['SITE_NOINDEX'] ?? 'false');
    $bloqueados = gestor_site_noindex_dominios((string)($envData['SITE_NOINDEX_DOMAINS'] ?? ''));
    $lista = admin_environment_noindex_lista($bloqueados, $parque);
    $itens = '';
    // REQ-369 (CA-3): cada chave do parque leva dica e aria-label com o domínio.
    $dicaDominio = $rotulo('env-switch-noindex-domain-tip');
    foreach ($lista['parque'] as $dominio => $marcado) {
        $itens .= '<label class="c2fc-chave" data-c2f-dica="' . $html($dicaDominio) . '">'
            . '<input type="checkbox" class="site-noindex-domain" aria-label="' . $html($dicaDominio . ': ' . $dominio) . '" data-domain="' . $html($dominio) . '"' . ($marcado ? ' checked' : '') . '>'
            . '<span class="c2fc-chave-trilho" aria-hidden="true"></span>'
            . '<span class="c2fc-chave-rotulo break-all">' . $html($dominio) . '</span></label>';
    }
    if ($itens === '') {
        $itens = '<p class="text-xs text-slate-600">' . $html($rotulo('site-noindex-park-empty')) . '</p>';
    }
    $ativoAqui = gestor_site_noindex_ativo($hosts, $global, $bloqueados);
    $hostAtual = $hosts[0] ?? '';

    // ===== Ambiente (APP_ENV)
    $opcoes = admin_environment_app_env_opcoes();
    $efetivo = strtolower(trim($ambiente));
    $selecionado = admin_environment_app_env_producao($efetivo) ? 'production' : $efetivo;
    if (!in_array($selecionado, $opcoes, true)) $opcoes[] = $selecionado;
    $opcoesHtml = '';
    foreach ($opcoes as $opcao) {
        $id = 'app-env-option-' . $opcao;
        $texto = in_array($opcao, admin_environment_app_env_opcoes(), true) ? $rotulo($id) : $opcao;
        $opcoesHtml .= '<option value="' . $html($opcao) . '"' . ($opcao === $selecionado ? ' selected' : '') . '>' . $html($texto) . '</option>';
    }

    return [
        '#site-noindex-checked#' => $global ? 'checked' : '',
        '#site-noindex-domains-list#' => $itens,
        '#site-noindex-domains-extra#' => $html(implode("\n", $lista['extra'])),
        '#site-noindex-state#' => $html(str_replace('#host#', $hostAtual, $rotulo($ativoAqui ? 'site-noindex-state-on' : 'site-noindex-state-off'))),
        '#site-noindex-state-class#' => $ativoAqui ? 'c2fc-nota-alerta' : '',
        '#site-logo-effective#' => $html(gestor_site_logo_url($envData['SITE_LOGO'] ?? '', $urlRaiz, $ctx['conteudos'] ?? null)),
        // REQ-369: Logo Ícone e favicon em uso (favicon sem configuração mostra o padrão do Core).
        '#site-logo-icon-effective#' => $html(gestor_site_logo_icone_url($envData['SITE_LOGO_ICON'] ?? '', $urlRaiz, $ctx['conteudos'] ?? null)),
        '#site-favicon-effective#' => $html(gestor_site_favicon_url($envData['SITE_FAVICON'] ?? '', $urlRaiz, $ctx['conteudos'] ?? null) ?: gestor_site_favicon_padrao_url($urlRaiz)),
        '#app-env-options#' => $opcoesHtml,
        '#app-env-current#' => $html($selecionado),
        '#app-env-declared#' => $html(trim((string)($envData['APP_ENV'] ?? '')) !== '' ? (string)$envData['APP_ENV'] : $rotulo('app-env-undeclared')),
    ];
}

/** REQ-384: o que falta para a chave de acesso já ligada aparecer na entrada, ou vazio. */
function admin_environment_passkey_aviso($ligada): string {
    global $_GESTOR;

    if ($ligada !== 'true') return '';
    gestor_incluir_biblioteca('passkeys');
    $texto = static fn($id) => (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id]);
    $faltas = array_map(static fn($falta) => $texto('env-passkey-missing-' . $falta), passkeys_faltas());

    return $faltas ? str_replace('#faltas#', implode('; ', $faltas), $texto('env-passkey-missing')) : '';
}

// ===== Aba Temas (REQ-430)

/**
 * O que a aba Temas mostra. `ligado` é o estado efetivo: a flag do `.env`, menos o que a configuração do banco desliga
 * (`banco-desliga`). Lê os catálogos sem olhar as flags: dá para escolher o padrão antes de ligar o recurso.
 *
 * @return array `painel`, `acesso` e `site`; em `painel` e `site` também `catalogo`, `padrao` (o que vale: id público; '' = site
 *   sem tema) e `obsoleto` (o configurado que não vale, por estar desativado ou recusado; null = o configurado é o que vale).
 */
function admin_environment_temas_estado(?array $env = null): array
{
    $env ??= $_ENV;
    $config = aparencia_config_ler();
    $flag = static fn(string $chave): bool => filter_var($env[$chave] ?? false, FILTER_VALIDATE_BOOLEAN);
    $estado = ['acesso' => ['ligado' => $flag('ACCESS_APPEARANCE_ENABLED'), 'banco-desliga' => false]];
    foreach ([
        'painel' => ['ADMIN_APPEARANCE_ENABLED', 'ativa', 'padrao', 'ADMIN_APPEARANCE_DEFAULT', aparencia_catalogo_ler(), 'original'],
        'site' => ['SITE_THEME_ENABLED', 'ativa_site', 'padrao_site', 'SITE_THEME_DEFAULT', aparencia_site_catalogo_ler(), ''],
    ] as $parte => [$chave, $ativa, $campo, $reserva, $catalogo, $padrao]) {
        $obsoleto = null;
        foreach ([$config[$campo], trim((string)($env[$reserva] ?? ''))] as $candidato) {
            if ($candidato === null) continue;
            if (isset($catalogo[$candidato]) || ($parte === 'site' && $candidato === '')) { $padrao = $candidato; break; }
            if ($candidato !== '') $obsoleto ??= $candidato;
        }
        $desliga = $config[$ativa] === false;
        $estado[$parte] = ['ligado' => $flag($chave) && !$desliga, 'banco-desliga' => $desliga, 'catalogo' => $catalogo, 'padrao' => $padrao, 'obsoleto' => $obsoleto];
    }
    return $estado;
}

/**
 * Campos da aba Temas. Função PURA: só entra o que mudou em relação ao estado; campo ausente não altera nada.
 *
 * @return array ['env' => chaves do `.env`, 'config' => chaves de aparencia_config_salvar()] ou ['error' => id].
 */
function admin_environment_temas_settings(array $input, array $estado): array
{
    $env = $config = [];
    foreach ([
        'admin_appearance_enabled' => ['painel', 'ADMIN_APPEARANCE_ENABLED', 'ativa'],
        'access_appearance_enabled' => ['acesso', 'ACCESS_APPEARANCE_ENABLED', ''],
        'site_theme_enabled' => ['site', 'SITE_THEME_ENABLED', 'ativa_site'],
    ] as $campo => [$parte, $chave, $ativa]) {
        if (!array_key_exists($campo, $input)) continue;
        if (!in_array($input[$campo], ['true', 'false'], true)) return ['error' => 'themes-invalid'];
        $ligar = $input[$campo] === 'true';
        if ($ligar === $estado[$parte]['ligado']) continue;
        $env[$chave] = $input[$campo];
        // O banco só desliga: ligar pelo painel devolve a decisão ao `.env`.
        if ($ligar && $estado[$parte]['banco-desliga']) $config[$ativa] = null;
    }
    foreach (['theme_admin_default' => ['painel', 'padrao'], 'theme_site_default' => ['site', 'padrao_site']] as $campo => [$parte, $chave]) {
        if (!array_key_exists($campo, $input)) continue;
        $valor = $input[$campo];
        if (!is_string($valor)) return ['error' => 'themes-invalid'];
        // Com o configurado fora de uso, escolher o que já aparece fixa essa escolha: sem isso ele voltaria sozinho.
        if ($valor === $estado[$parte]['padrao'] && $estado[$parte]['obsoleto'] === null) continue;
        if (!isset($estado[$parte]['catalogo'][$valor]) && !($parte === 'site' && $valor === '')) return ['error' => 'themes-default-invalid'];
        $config[$chave] = $valor;
    }
    return ['env' => $env, 'config' => $config];
}

/**
 * Grava a configuração de temas no banco. Chamar com o `.env` travado e já conferido, antes de trocá-lo: é o banco que pode
 * recusar o tema. Se o `.env` falhar depois, aparencia_config_desfazer() devolve o que havia, a menos que outra pessoa já
 * tenha gravado outra escolha.
 *
 * @return array ['ok' => bool, 'mensagem' => id da variável, 'detalhe' => motivo dado por quem recusou o tema]
 */
function admin_environment_temas_gravar(array $config): array
{
    $gravacao = $config ? aparencia_config_salvar($config) : ['ok' => true];
    if (!empty($gravacao['ok'])) return ['ok' => true, 'mensagem' => 'save-success', 'detalhe' => ''];
    $mensagens = ['inexistente' => 'themes-default-invalid', 'recusado' => 'themes-default-refused'];
    return ['ok' => false, 'mensagem' => $mensagens[$gravacao['erro'] ?? ''] ?? 'themes-db-error',
        'detalhe' => ($gravacao['erro'] ?? '') === 'recusado' && is_string($gravacao['detalhe'] ?? null) ? trim($gravacao['detalhe']) : ''];
}

/** Responde à recusa de admin_environment_temas_gravar(). Nada foi gravado. */
function admin_environment_temas_recusar(array $gravacao): void
{
    global $_GESTOR;

    $_GESTOR['ajax-json'] = [
        'status' => 'error',
        'code' => $gravacao['mensagem'],
        'message' => trim(gestor_variaveis(['modulo' => 'admin-environment', 'id' => $gravacao['mensagem']]) . ' ' . $gravacao['detalhe']),
    ];
}

/**
 * Variáveis `--mini-*` da miniatura, com as cores do tema, prontas para um atributo `style`. No painel, papel que o tema não
 * define sai na cor do Original; no site, fica a cor neutra do HTML, porque ali quem decide é o projeto.
 */
function admin_environment_temas_miniatura(string $css, string $idPublico, bool $site): string
{
    $papeis = $site
        ? ['fundo' => '--c2fs-fundo', 'secao' => '--c2fs-secao-alt', 'superficie' => '--c2fs-superficie', 'borda' => '--c2fs-borda',
            'cabecalho' => '--c2fs-header-bg', 'cabecalho-tx' => '--c2fs-header-tx', 'rodape' => '--c2fs-footer-bg', 'rodape-tx' => '--c2fs-footer-tx',
            'titulo' => '--c2fs-tx-titulo', 'texto' => '--c2fs-tx-corpo', 'acao' => '--c2fs-primaria']
        : aparencia_miniatura_papeis();
    $tokens = $css === '' ? [] : aparencia_css_tokens($css, $idPublico, $site ? 'site' : 'admin');
    $reservas = $site ? [] : aparencia_papeis_padrao();
    $estilo = '';
    foreach ($papeis as $mini => $papel) {
        $cor = (isset($tokens[$papel]) ? aparencia_cor_concreta($tokens[$papel], $tokens) : null) ?? ($reservas[$papel] ?? '');
        if ($cor !== '') $estilo .= '--mini-' . $mini . ':' . $cor . ';';
    }
    return htmlspecialchars($estilo, ENT_QUOTES, 'UTF-8');
}

/** Preenche a aba Temas da página. */
function admin_environment_temas_pagina(string $pagina, array $estado): string
{
    global $_GESTOR;

    // REQ-438: o nome do tema é texto livre; o `[` sai como entidade para o dado não montar marcador de variável.
    $html = static fn($valor) => gestor_texto_html($valor);
    $oculta = static fn(bool $mostrar) => $mostrar ? '' : 'hidden';
    $marcadores = ['#temas-acesso-nota-classe#' => $oculta(!$estado['painel']['ligado'])];
    foreach (['painel', 'acesso', 'site'] as $parte) {
        $marcadores["#temas-$parte-ligado#"] = $estado[$parte]['ligado'] ? 'true' : 'false';
        $marcadores["#temas-$parte-checked#"] = $estado[$parte]['ligado'] ? 'checked' : '';
        $marcadores["#temas-$parte-banco-classe#"] = $oculta($estado[$parte]['banco-desliga']);
        $marcadores["#temas-$parte-desligado-classe#"] = $oculta(!$estado[$parte]['ligado']);
        // Com o configurado fora de uso, ele é o valor inicial e nenhum cartão fica marcado: qualquer escolha é uma mudança.
        $marcadores["#temas-$parte-padrao#"] = $html($estado[$parte]['obsoleto'] ?? $estado[$parte]['padrao'] ?? '');
        $marcadores["#temas-$parte-obsoleto-classe#"] = $oculta(isset($estado[$parte]['obsoleto']));
        $marcadores["#temas-$parte-obsoleto#"] = $html($estado[$parte]['obsoleto'] ?? '');
    }
    $pagina = strtr($pagina, $marcadores);

    foreach (['painel', 'site'] as $parte) {
        $catalogo = $estado[$parte]['catalogo'];
        $vazio = "temas-$parte-vazio";
        $pagina = $catalogo
            ? modelo_tag_del($pagina, "<!-- $vazio < -->", "<!-- $vazio > -->")
            : str_replace(["<!-- $vazio < -->", "<!-- $vazio > -->"], '', $pagina);
        if ($parte === 'site') {
            $catalogo = ['' => ['nome' => (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'themes-site-none']), 'css' => '']] + $catalogo;
        }
        $celula = ["<!-- temas-$parte-cartao < -->", "<!-- temas-$parte-cartao > -->"];
        $modelo = modelo_tag_val($pagina, ...$celula);
        $cartoes = '';
        foreach ($catalogo as $id => $tema) {
            $atual = (string)$id === $estado[$parte]['padrao'];
            $cartoes .= strtr($modelo, [
                '#tema-id#' => $html($id),
                '#tema-nome#' => $html($tema['nome']),
                '#tema-marcado#' => $atual && $estado[$parte]['obsoleto'] === null ? 'checked' : '',
                '#tema-situacao-classe#' => $oculta($atual),
                '#tema-miniatura#' => admin_environment_temas_miniatura((string)$tema['css'], (string)$id, $parte === 'site'),
            ]);
        }
        $pagina = modelo_tag_in($pagina, ...[...$celula, $cartoes]);
    }
    return $pagina;
}

// ===== Interfaces Principais

function admin_environment_raiz(){
    global $_GESTOR;

    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

    // ===== Ler configurações atuais do .env
    // REQ-407: o que a tela mostra e a versão de cada seção saem da mesma leitura do arquivo. Sem ela, a versão vai
    // vazia e o Salvar é recusado.

    // REQ-383: a origem se calcula antes de o arquivo sobrepor o `$_ENV` logo abaixo.
    $chavesOrigem = ['auth_api_profiles' => 'AUTH_API_ALLOWED_PROFILES'];
    foreach (admin_environment_secoes() as $campos) {
        foreach ($campos as $campo => $chaves) $chavesOrigem[$campo] = $chaves[0];
    }
    // REQ-430: a origem do tema padrão não é só o `.env`; a própria aba explica.
    unset($chavesOrigem['theme_admin_default'], $chavesOrigem['theme_site_default']);
    $emDisco = ambiente_env_disco();
    $processo = $_ENV + array_intersect_key($_SERVER, array_flip(array_merge($chavesOrigem, ['MAIL_REDIRECT_TO_PAUSED'])));
    $chavesOrigem['mail_redirect_to'] = admin_environment_origem_redirecionamento($emDisco, $processo);
    $origens = admin_environment_origens($chavesOrigem, $emDisco, $processo);

    $versoes = [];
    try {
        $disco = autoridade_env();
        $versoes = admin_environment_versoes($disco);
        foreach (admin_environment_secoes() as $campos) {
            foreach (array_merge(...array_values($campos)) as $chave) {
                if (isset($disco[$chave])) $_ENV[$chave] = $disco[$chave];
            }
        }
    } catch (AutoridadeIndisponivelException $e) {
        $versoes = [];
    }

    $envData = admin_environment_env_read();

    // ===== Preparar dados para o template
    
    $dados = [
        'site_name' => $envData['SITE_NAME'] ?? 'Conn2Flow',
        'html_sanitize' => $envData['HTML_SANITIZE'] ?? 'auto',
        'html_sanitize_js' => $envData['HTML_SANITIZE_JS'] ?? 'auto',
        'crawler_tokens_extra_ativo' => $envData['CRAWLER_TOKENS_EXTRA_ATIVO'] ?? 'false',
        'crawler_tokens_extra' => $envData['CRAWLER_TOKENS_EXTRA'] ?? '',
        'site_restricted_access' => $envData['SITE_RESTRICTED_ACCESS'] ?? 'false',
        'site_restricted_profiles' => $envData['SITE_RESTRICTED_PROFILES'] ?? '',
        'usuario_recaptcha_active' => $envData['USUARIO_RECAPTCHA_ACTIVE'] ?? 'false',
        'captcha_provider' => admin_environment_captcha_efetivo($_ENV),
        'turnstile_site_key' => $envData['TURNSTILE_SITE_KEY'] ?? '',
        'turnstile_mode' => $envData['TURNSTILE_MODE'] ?? 'managed',
        'usuario_recaptcha_site' => $envData['USUARIO_RECAPTCHA_SITE'] ?? '',
        'usuario_recaptcha_v2_active' => $envData['USUARIO_RECAPTCHA_V2_ACTIVE'] ?? 'false',
        'usuario_recaptcha_v2_site' => $envData['USUARIO_RECAPTCHA_V2_SITE'] ?? '',
        'email_active' => $envData['EMAIL_ACTIVE'] ?? 'false',
        'email_host' => $envData['EMAIL_HOST'] ?? '',
        'email_user' => $envData['EMAIL_USER'] ?? '',
        'email_secure' => $envData['EMAIL_SECURE'] ?? 'false',
        'email_port' => $envData['EMAIL_PORT'] ?? '587',
        'email_from' => $envData['EMAIL_FROM'] ?? '',
        'email_from_name' => $envData['EMAIL_FROM_NAME'] ?? '',
        'email_reply_to' => $envData['EMAIL_REPLY_TO'] ?? '',
        'email_reply_to_name' => $envData['EMAIL_REPLY_TO_NAME'] ?? '',
        'mail_redirect_to' => $envData['MAIL_REDIRECT_TO'] ?? '',
        'language_default' => $_GESTOR['linguagem-padrao'],
        'language_widget_active' => $envData['LANGUAGE_WIDGET_ACTIVE'] ?? 'false',
        'language_auto_detect' => $envData['LANGUAGE_AUTO_DETECT'] ?? 'false',
        'auth_method_password_active' => $envData['AUTH_METHOD_PASSWORD_ACTIVE'] ?? 'true',
        'auth_method_google_active' => $envData['AUTH_METHOD_GOOGLE_ACTIVE'] ?? 'false',
        'oauth_google_client_id' => $envData['OAUTH_GOOGLE_CLIENT_ID'] ?? '',
        'auth_method_meta_active' => $envData['AUTH_METHOD_META_ACTIVE'] ?? 'false',
        'oauth_meta_app_id' => $envData['OAUTH_META_APP_ID'] ?? '',
        'auth_method_google_tested' => $envData['AUTH_METHOD_GOOGLE_TESTED'] ?? 'false',
        'auth_method_meta_tested' => $envData['AUTH_METHOD_META_TESTED'] ?? 'false',
        'auth_method_email_active' => $envData['AUTH_METHOD_EMAIL_ACTIVE'] ?? 'false',
        'auth_method_passkey_active' => $envData['AUTH_METHOD_PASSKEY_ACTIVE'] ?? 'false',
        'auth_2fa_required' => $envData['AUTH_2FA_REQUIRED'] ?? 'false',
        'auth_2fa_method_app' => $envData['AUTH_2FA_METHOD_APP'] ?? 'true',
        'auth_2fa_method_email' => $envData['AUTH_2FA_METHOD_EMAIL'] ?? 'true',
        'auth_2fa_admin_required' => two_factor_politica_admin($envData) ? 'true' : 'false',
        'auth_jwt_rotation_days' => $envData['AUTH_JWT_ROTATION_DAYS'] ?? '30',
        'auth_jwt_grace_hours' => $envData['AUTH_JWT_GRACE_HOURS'] ?? '24',
        'auth_api_allowed_profiles' => $envData['AUTH_API_ALLOWED_PROFILES'] ?? '1',
    ];
    // REQ-412: `1`, `on` ou `TRUE` no arquivo aparecem como o runtime os lê.
    foreach (['crawler_tokens_extra_ativo', 'site_restricted_access', 'usuario_recaptcha_active', 'usuario_recaptcha_v2_active', 'email_active',
        'language_widget_active', 'language_auto_detect'] as $campo) {
        $dados[$campo] = admin_environment_ligado($_ENV, strtoupper($campo)) ? 'true' : 'false';
    }

    // ===== URIs de callback OAuth calculadas (somente leitura)

    gestor_incluir_biblioteca('oauth');
    $primario = oauth_dominio_primario();
    $origemOAuth = $primario === '' ? oauth_browser_origin() : 'https://' . $primario;
    // BL-059: domínio efetivo de fallback, mostrado como placeholder quando o campo está vazio.
    $dados['site_primary_domain_detectado'] = gestor_dominio_primario_configurado() === '' ? $primario : '';
    $urlsOAuth = admin_environment_oauth_urls($origemOAuth);
    $dados['oauth_browser_origin'] = $urlsOAuth['origin'];
    $dados['oauth_google_redirect_uri'] = $urlsOAuth['google'];
    $dados['oauth_meta_redirect_uri'] = $urlsOAuth['meta'];

    // ===== Perfis autorizados para emissÃ£o de chaves de API

    gestor_incluir_biblioteca('usuario');
    $restritoIds = gestor_site_acesso_restrito_perfis((string)$dados['site_restricted_profiles']);
    $perfisPermitidos = usuario_api_perfis_privilegiados($dados['auth_api_allowed_profiles']);
    $perfis = admin_environment_api_perfis_linhas(array_merge($perfisPermitidos, $restritoIds));
    $dados['auth-api-profiles'] = admin_environment_api_perfis_painel($perfis, $perfisPermitidos, (string)$_GESTOR['linguagem-codigo']);

    // ===== req-163: badges dos perfis do Acesso Restrito ao Site.
    //       Os nomes vêm da mesma consulta acima, em qualquer idioma. Id que não existe mais no banco continua na lista
    //       (aparece só como #id): sumir com ele em silêncio mudaria quem entra sem o operador ver.

    $perfisPorId = Array();
    foreach($perfis as $perfil){
        $perfisPorId[(string)$perfil['id_usuarios_perfis']] = isset($perfil['nome']) && $perfil['nome'] !== '' ? $perfil['nome'] : $perfil['id'];
    }

    $restritoBadges = '';
    $removerPerfil = gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'restricted-profile-remove']);
    foreach($restritoIds as $perfilId){
        $restritoBadges .= admin_environment_perfil_badge($perfilId, $perfisPorId[$perfilId] ?? '', $removerPerfil);
    }
    $dados['site-restricted-profiles-badges'] = $restritoBadges;
    $dados['site_restricted_profiles'] = implode(',', $restritoIds);

    // ===== Gerar opções de idioma

    $languages = $_GESTOR['languages'];
    $catalog = admin_environment_language_catalog($_GESTOR['ROOT_PATH'], $languages);
    $escape = static fn(string $value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $defaultBadge = $escape(gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'language-default-badge']));
    $languageOptions = '';
    $languageList = '';
    // REQ-369 (CA-3): dica e aria-label de cada idioma.
    $dicaIdioma = (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'env-switch-language-tip']);
    foreach ($catalog as $lang => $name) {
        $rotuloIdioma = idiomas_rotulo($lang, static fn($id) => gestor_variaveis(['id' => $id]), $name);
        $label = $escape($rotuloIdioma);
        $code = $escape($lang);
        $isDefault = $dados['language_default'] === $lang;
        $active = in_array($lang, $languages, true);
        $languageList .= '<label class="c2fc-chave flex-wrap" data-c2f-dica="' . $escape($dicaIdioma) . '">'
            . '<input type="checkbox" class="language-active-option"'
            . ' aria-label="' . $escape($dicaIdioma . ': ' . $rotuloIdioma) . '"'
            . ' name="languages[]" value="' . $code . '" data-language-label="' . $label . '"'
            . ($active ? ' checked' : '') . ($isDefault ? ' disabled' : '') . '>'
            . '<span class="c2fc-chave-trilho" aria-hidden="true"></span>'
            . '<span class="c2fc-chave-rotulo">' . $label . ' <small class="c2fc-campo-ajuda">(' . $code . ')</small></span>'
            . '<small class="language-default-badge c2fc-rotulo"'
            . ($isDefault ? '' : ' hidden') . '>' . $defaultBadge . '</small></label>';
        if ($active) {
            $languageOptions .= '<option value="' . $code . '"' . ($isDefault ? ' selected' : '') . '>' . $label . '</option>';
        }
    }
    $dados['language-options'] = $languageOptions;
    $dados['language-active-list'] = $languageList;

    // ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
    
    // ===== Passar dados para o template

    // REQ-378: só o estado de cada segredo; os marcadores de valor saem vazios. Vem antes dos demais para que
    // um valor público com o texto de um marcador não seja reinterpretado.
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], ambiente_segredos_marcadores(
        $_ENV,
        static fn($id) => (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id])
    ));

    // Site
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-name#', gestor_texto_html($dados['site_name']));
    $dominios = [
        '#site-domains-installation#' => implode(',', gestor_dominios_instalacao()),
        '#site-domains-parked#' => implode(',', gestor_dominios_estacionados()),
        '#site-domains-primary#' => $primario,
        '#site-domains-default-host#' => $_SERVER['SERVER_NAME'] ?? 'localhost',
    ];
    foreach ($dominios as $marcador => $valor) {
        $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], $marcador, htmlspecialchars($valor, ENT_QUOTES, 'UTF-8'));
    }
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-domains-detected#', admin_environment_dominio_detectado_html($dados['site_primary_domain_detectado']));

    // REQ-355 (BL-068/BL-046/BL-060): indexação, logo e ambiente.
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], admin_environment_site_extras_marcadores($envData));

    // REQ-374 R1-1: mesma resolução de perfil público usada pela escrita (inclui fallback, inativos/ambiguidade e operações).
    global $_CONFIG;
    $resolvidoPerfil = cadastro_publico_perfil_resolver(
        (string)$_GESTOR['linguagem-codigo'],
        (int)($_CONFIG['usuario-perfil-id-padrao'] ?? 0)
    );
    $perfilInicial = ($resolvidoPerfil['valido'] || $resolvidoPerfil['motivo'] === 'perfil-privilegiado')
        ? (string)($resolvidoPerfil['perfil']['nome'] ?? '')
        : '';
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], admin_environment_cadastro_publico_painel(
        $envData,
        (string)$_GESTOR['linguagem-codigo'],
        $perfilInicial,
        static fn($id) => (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id]),
        $resolvidoPerfil['modulos'],
        $resolvidoPerfil['privilegiado']
    ));

    // REQ-385: convite por link, só para quem tem a operação própria.
    if (admin_environment_convite_autorizado()) {
        $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], admin_environment_convite_marcadores(
            admin_environment_convite_dados(),
            static fn($id) => (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id])
        ));
    } else {
        $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'], '<!-- signup-invite < -->', '<!-- signup-invite > -->', '');
    }

    interface_formulario_campos([
        'campos' => [[
            'tipo' => 'imagepick',
            'id' => 'site-logo',
            'nome' => 'site_logo',
            'caminho' => (string)(gestor_site_logo_normalizar($envData['SITE_LOGO'] ?? '') ?? ''),
        ], [
            // REQ-369: Logo Ícone e favicon pelo mesmo seletor (Remover volta ao padrão).
            'tipo' => 'imagepick',
            'id' => 'site-logo-icon',
            'nome' => 'site_logo_icon',
            'caminho' => (string)(gestor_site_logo_icone_normalizar($envData['SITE_LOGO_ICON'] ?? '') ?? ''),
        ], [
            'tipo' => 'imagepick',
            'id' => 'site-favicon',
            'nome' => 'site_favicon',
            'caminho' => (string)(gestor_site_favicon_normalizar($envData['SITE_FAVICON'] ?? '') ?? ''),
        ]],
    ]);

    // REQ-407: opção gravada fora da lista aparece como está; as versões vão com a página.
    $_GESTOR['pagina'] = admin_environment_opcoes_desconhecidas_html($_GESTOR['pagina'], $_ENV);
    foreach (['captcha_provider', 'turnstile_mode'] as $campo) {
        if (admin_environment_opcao_desconhecida($campo, $_ENV)) $dados[$campo] = '__atual__';
    }
    // REQ-412: quem não tem a operação vê, perto de cada campo, que não pode mudá-lo. A recusa continua no servidor.
    $criticos = admin_environment_segredos_permitido() ? []
        : array_merge(array_map('strtolower', array_keys(admin_environment_controle_chaves())), array_keys(ambiente_segredos_catalogo()));
    $atributo = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    $rotulosOrigem = [];
    foreach (['env', 'default', 'server', 'reference'] as $origem) {
        $rotulosOrigem[$origem] = (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'origin-' . $origem]);
    }
    $_GESTOR['pagina'] .= '<span id="admin-environment-versoes" hidden data-versoes="' . $atributo(json_encode($versoes)) . '" data-criticos="' . $atributo(json_encode($criticos))
        . '" data-critico-aviso="' . $atributo(gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'critical-field-restricted']))
        . '" data-origens="' . $atributo(json_encode((object)$origens)) . '" data-origem-textos="' . $atributo(json_encode($rotulosOrigem)) . '"></span>';

    // req-132: o `selected` de cada opcao vem pronto do controlador. Montar isso no HTML exigiria
    // logica no recurso, que nao e o lugar dela.
    // O JavaScript tem chave propria: mexer nele e outra ordem de risco que remover comentario de
    // HTML, e desliga-lo sozinho nao devolve os comentarios internos ao visitante.
    foreach(array('auto','off') as $modoJs){
        $_GESTOR['pagina'] = modelo_var_troca(
            $_GESTOR['pagina'],
            '#html-sanitize-js-'.$modoJs.'-selected#',
            $dados['html_sanitize_js'] === $modoJs ? 'selected' : ''
        );
    }

    foreach(array('auto','on','off') as $modoHtml){
        $_GESTOR['pagina'] = modelo_var_troca(
            $_GESTOR['pagina'],
            '#html-sanitize-'.$modoHtml.'-selected#',
            $dados['html_sanitize'] === $modoHtml ? 'selected' : ''
        );
    }

    // req-111 (CR-001): tokens de robô — estado do toggle, lista do operador e o baseline do core
    // exibido como referência (somente leitura), para o operador não recadastrar o que já existe.
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#crawler-tokens-extra-ativo#', $dados['crawler_tokens_extra_ativo']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#crawler-tokens-extra-ativo-checked#', $dados['crawler_tokens_extra_ativo'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#crawler-tokens-extra#', gestor_texto_html($dados['crawler_tokens_extra']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#crawler-tokens-padrao#', htmlspecialchars(implode(', ', gestor_crawler_tokens_padrao()), ENT_QUOTES, 'UTF-8'));

    // req-163: Acesso Restrito ao Site.
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-access-checked#', $dados['site_restricted_access'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-profiles#', gestor_texto_html($dados['site_restricted_profiles']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-profiles-badges#', $dados['site-restricted-profiles-badges']);
    // req-274: estado do passe deste navegador.
    $passe = gestor_site_acesso_restrito_bypass_atual();
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-bypass-state#', $passe ? 'ativo' : 'inativo');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-bypass-status#', htmlspecialchars(admin_environment_bypass_estado_texto($passe), ENT_QUOTES, 'UTF-8'));

    // Usuário / reCAPTCHA
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-active#', $dados['usuario_recaptcha_active']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#captcha-provider#', gestor_texto_html($dados['captcha_provider']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#turnstile-site-key#', gestor_texto_html($dados['turnstile_site_key']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#turnstile-mode#', gestor_texto_html($dados['turnstile_mode']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-active-checked#', $dados['usuario_recaptcha_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-site#', gestor_texto_html($dados['usuario_recaptcha_site']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-v2-active-checked#', $dados['usuario_recaptcha_v2_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-v2-site#', gestor_texto_html($dados['usuario_recaptcha_v2_site']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#recaptcha-v2-section-class#', $dados['usuario_recaptcha_active'] === 'true' ? '' : 'hidden');

    // Temas
    $_GESTOR['pagina'] = admin_environment_temas_pagina($_GESTOR['pagina'], admin_environment_temas_estado());

    // Email
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-active#', $dados['email_active']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-active-checked#', $dados['email_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-host#', gestor_texto_html($dados['email_host']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-user#', gestor_texto_html($dados['email_user']));
    // REQ-355: EMAIL_SECURE em seletor (ssl/tls/none); valor legado aparece como está, sem regravar.
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-secure-options#', admin_environment_email_secure_opcoes_html(admin_environment_email_secure_atual()));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-port#', gestor_texto_html($dados['email_port']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-from#', gestor_texto_html($dados['email_from']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-from-name#', gestor_texto_html($dados['email_from_name']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-reply-to#', gestor_texto_html($dados['email_reply_to']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-reply-to-name#', gestor_texto_html($dados['email_reply_to_name']));

    // req-304: redirecionamento de teste + estado real (ativo, travado em produção ou desligado).
    gestor_incluir_biblioteca('comunicacao');
    $redirect = comunicacao_redirecionamento_status();
    $redirectEstado = $redirect['ativo'] ? 'email-redirect-state-active' : ($redirect['bloqueado'] ? 'email-redirect-state-blocked'
        : ($redirect['recusado'] ? 'email-redirect-invalid' : 'email-redirect-state-off'));
    $redirectClasse = $redirect['ativo']
        ? 'c2fc-nota-alerta'
        : ($redirect['bloqueado'] || $redirect['recusado'] ? 'c2fc-nota-erro' : '');
    // REQ-355 (BL-060): desligado mostra o endereço guardado, para religar sem redigitar.
    // REQ-407: valor recusado aparece ligado (nenhum e-mail sai), para poder ser desligado ou trocado por um endereço.
    $redirectEndereco = (string)$dados['mail_redirect_to'] !== '' ? (string)$dados['mail_redirect_to'] : (string)($envData['MAIL_REDIRECT_TO_PAUSED'] ?? '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-to#', gestor_texto_html($redirectEndereco));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-active-checked#', trim((string)$dados['mail_redirect_to']) !== '' || $redirect['recusado'] ? 'checked' : '');
    $redirectProducao = $redirect['bloqueado'] || admin_environment_app_env_producao($redirect['ambiente']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-blocked#', $redirectProducao ? 'true' : 'false');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-shortcut-class#', $redirectProducao ? '' : 'hidden');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-state#', htmlspecialchars(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $redirectEstado)), ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-state-class#', $redirectClasse);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-env#', htmlspecialchars($redirect['ambiente'], ENT_QUOTES, 'UTF-8'));

    // Linguagem
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#language-widget-active-checked#', $dados['language_widget_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#language-auto-detect-checked#', $dados['language_auto_detect'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#language-options#', $dados['language-options']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#language-active-list#', $dados['language-active-list']);

    // Autenticação / Login Social / 2FA / JWT (req-030)
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-password-active-checked#', $dados['auth_method_password_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-google-active-checked#', $dados['auth_method_google_active'] === 'true' ? 'checked' : '');
    // REQ-322: os marcadores do Login Social aparecem mais de uma vez (guia + campo); `modelo_var_troca`
    // só troca a primeira ocorrência e deixava o marcador cru no campo. Aqui tudo vai por `_tudo`.
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], admin_environment_oauth_marcadores($dados));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-meta-active-checked#', $dados['auth_method_meta_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-email-active-checked#', $dados['auth_method_email_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-passkey-active-checked#', $dados['auth_method_passkey_active'] === 'true' ? 'checked' : '');
    $avisoPasskey = admin_environment_passkey_aviso($dados['auth_method_passkey_active']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-passkey-note-hidden#', $avisoPasskey === '' ? 'hidden' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-passkey-note#', htmlspecialchars($avisoPasskey, ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-2fa-required-checked#', $dados['auth_2fa_required'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-2fa-method-app-checked#', $dados['auth_2fa_method_app'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-2fa-method-email-checked#', $dados['auth_2fa_method_email'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-2fa-admin-required-checked#', $dados['auth_2fa_admin_required'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-jwt-rotation-days#', gestor_texto_html($dados['auth_jwt_rotation_days']));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-jwt-grace-hours#', gestor_texto_html($dados['auth_jwt_grace_hours']));

    // API
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-api-profiles#', $dados['auth-api-profiles']);
    // REQ-375: os controles do OAuth antigo saíram do Ambiente (as chaves do .env ficam como estão). Enquanto a página
    // ainda tiver os campos, os marcadores saem vazios.
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], array_fill_keys([
        '#auth-api-method-password-active-checked#', '#auth-api-method-email-active-checked#', '#auth-api-2fa-required-checked#',
        '#auth-api-2fa-method-app-checked#', '#auth-api-2fa-method-email-checked#',
    ], ''));
}

function admin_environment_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	switch($_GESTOR['opcao']){
		case 'listar':
			
		break;
	}
}

// ==== Ajax

function admin_environment_ajax_opcao(){
    global $_GESTOR;

    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

    // ===== Lógica

    $payload = [];

    // ===== Dados de Retorno

    if(true){
        $_GESTOR['ajax-json'] = Array(
            'payload' => $payload,
            'status' => 'Ok',
        );
    } else {
        $_GESTOR['ajax-json'] = Array(
            'error' => 'Error msg'
        );
    }
}

function admin_environment_ajax_salvar(){
    global $_GESTOR;

    if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){
        http_response_code(405);
        header('Allow: POST');
        $_GESTOR['ajax-json'] = Array(
            'status' => 'Erro',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'msg-post-required')),
        );
        return;
    }
    
    // REQ-355: o .env controla o ambiente inteiro; a mutação confere o acesso ao módulo de novo.
    // (`gestor_acesso` vive no roteador gestor/gestor.php; só falta em testes que chamam a função direto.)
    if(function_exists('gestor_acesso') && !gestor_acesso('salvar')){
        http_response_code(403);
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'msg-access-denied']),
        ];
        return;
    }

    header('Cache-Control: no-store');

    // REQ-378: vazio preserva; preenchido troca; `segredos_limpar[]` limpa. Só do corpo do POST, nunca da URL.
    $segredos = ambiente_segredos_intencao($_POST);
    if ($segredos['code'] !== null) {
        admin_environment_segredos_recusar($segredos['code'], $segredos['campos']);
        return;
    }

    // REQ-407: daqui em diante só existe o que o pedido declarou mudar, em seções que ainda são as da tela.
    $pedido = admin_environment_alteracoes($_POST);
    if ($pedido['code'] !== null) {
        admin_environment_formulario_recusar($pedido['code'], $pedido['secoes']);
        return;
    }
    $campos = $pedido['campos'];
    try {
        $disco = autoridade_env();
        $atual = $disco + $_ENV;
        $obsoletas = admin_environment_secoes_obsoletas($pedido['secoes'], $pedido['versoes'], $disco);
    } catch (AutoridadeIndisponivelException $e) {
        $_GESTOR['ajax-json'] = ['status' => 'error', 'code' => 'ENV_WRITE_FAILED', 'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'save-error'])];
        return;
    }
    if ($obsoletas) {
        admin_environment_formulario_recusar('FORMULARIO_OBSOLETO', $obsoletas);
        return;
    }

    $chavesLigaDesliga = ['crawler_tokens_extra_ativo', 'site_restricted_access', 'usuario_recaptcha_active', 'usuario_recaptcha_v2_active', 'email_active',
        'language_widget_active', 'language_auto_detect', 'auth_method_password_active', 'auth_method_google_active', 'auth_method_meta_active',
        'auth_method_email_active', 'auth_method_passkey_active', 'auth_2fa_required', 'auth_2fa_method_app', 'auth_2fa_method_email', 'auth_2fa_admin_required'];
    foreach (array_intersect_key(admin_environment_opcoes() + array_fill_keys($chavesLigaDesliga, ['true', 'false']), $campos) as $campo => $opcoes) {
        if (!in_array($campos[$campo], $opcoes, true)) {
            admin_environment_formulario_recusar('OPCAO_INVALIDA');
            return;
        }
    }

    // Vazio não apaga porta nem prazo: é número ou nada muda.
    foreach (array_intersect_key(admin_environment_numeros(), $campos) as $campo => [$minimo, $maximo]) {
        $numero = filter_var($campos[$campo], FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimo, 'max_range' => $maximo]]);
        if ($numero === false) {
            admin_environment_formulario_recusar('NUMERO_INVALIDO');
            $_GESTOR['ajax-json']['fields'] = [$campo];
            return;
        }
        $campos[$campo] = (string)$numero;
    }

    $data = $segredos['trocar'] + array_fill_keys($segredos['limpar'], '');

    // Campos com regra própria. Tudo validado antes de gravar.
    $ambienteAtual = 'production';
    if (isset($campos['app_env'])) {
        gestor_incluir_biblioteca('comunicacao');
        $ambienteAtual = (string)(comunicacao_redirecionamento_status()['ambiente'] ?? 'production');
    }
    // REQ-430: sem campo da aba Temas no pedido, nada dela é lido nem gravado.
    $camposTemas = admin_environment_secoes()['temas'];
    $temas = array_intersect_key($campos, $camposTemas);
    $temas = $temas ? admin_environment_temas_settings($temas, admin_environment_temas_estado($atual)) : ['env' => [], 'config' => []];
    $extras = [
        isset($temas['error']) ? $temas : $temas['env'],
        admin_environment_noindex_settings($campos, $atual),
        admin_environment_logo_settings($campos, (string)($atual['SITE_LOGO'] ?? '')),
        admin_environment_logo_icone_settings($campos, (string)($atual['SITE_LOGO_ICON'] ?? '')),
        admin_environment_favicon_settings($campos, (string)($atual['SITE_FAVICON'] ?? '')),
        admin_environment_app_env_settings($campos + ['app_env_confirmado' => $_POST['app_env_confirmado'] ?? ''], $ambienteAtual),
        admin_environment_mail_redirect_settings($campos, (string)($atual['MAIL_REDIRECT_TO_PAUSED'] ?? ''),
            ambiente_env_interpola('MAIL_REDIRECT_TO') ? null : (string)($atual['MAIL_REDIRECT_TO'] ?? '')),
        admin_environment_cadastro_publico_settings($campos + ['signup_public_confirmado' => $_POST['signup_public_confirmado'] ?? ''], $atual),
        // REQ-355 (BL-020): só ssl/tls/none, ou o valor legado atual sem mudança (não é regravado).
        admin_environment_email_secure_settings($campos, trim((string)($atual['EMAIL_SECURE'] ?? ''))),
    ];
    if (array_key_exists('mail_redirect_active', $campos) && !array_key_exists('mail_redirect_to', $campos)) {
        $extras[] = ['error' => 'email-redirect-required'];
    }
    if (array_key_exists('site_primary_domain', $campos) || array_key_exists('site_parked_domains', $campos)) {
        $extras[] = admin_environment_domain_settings($campos, gestor_dominios_instalacao());
    }
    if (array_key_exists('languages', $campos) || array_key_exists('language_default', $campos)) {
        $active = $_GESTOR['languages'];
        $extras[] = admin_environment_language_settings($campos, $active, $_GESTOR['linguagem-padrao'],
            admin_environment_language_catalog($_GESTOR['ROOT_PATH'], $active));
    }
    foreach ($extras as $settings) {
        if (isset($settings['error'])) {
            $_GESTOR['ajax-json'] = [
                'status' => 'error',
                'code' => $settings['error'],
                'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $settings['error']]),
            ];
            return;
        }
        $data += $settings;
    }

    // Os demais vão como vieram, um campo para uma chave.
    $comRegra = ['app_env', 'site_primary_domain', 'site_parked_domains', 'site_logo', 'site_logo_icon', 'site_favicon', 'site_noindex',
        'site_noindex_domains', 'signup_public_enabled', 'email_secure', 'mail_redirect_to', 'mail_redirect_active', 'languages', 'language_default'];
    foreach (array_diff_key($campos, array_flip($comRegra), $camposTemas) as $campo => $valor) {
        // Normaliza antes de gravar: o operador digita separando por vírgula, ; ou quebra de linha.
        if ($campo === 'crawler_tokens_extra') $valor = implode(',', gestor_crawler_tokens_normalizar($valor));
        // req-163: só ids inteiros chegam ao .env.
        if ($campo === 'site_restricted_profiles') $valor = implode(',', gestor_site_acesso_restrito_perfis($valor));
        $data[strtoupper($campo)] = $valor;
    }

    // Trava contra autobloqueio: ligar a restrição com uma lista que não inclui o perfil de quem está
    // salvando tranca o próprio operador para fora desta tela — e a única saída passaria a ser editar
    // o .env à mão no servidor.
    if (array_intersect_key($data, ['SITE_RESTRICTED_ACCESS' => 1, 'SITE_RESTRICTED_PROFILES' => 1])) {
        $restritoAtivo = admin_environment_ligado($data + $atual, 'SITE_RESTRICTED_ACCESS');
        $restritoPerfis = gestor_site_acesso_restrito_perfis((string)($data['SITE_RESTRICTED_PROFILES'] ?? $atual['SITE_RESTRICTED_PROFILES'] ?? ''));
        if($restritoAtivo && !empty($restritoPerfis)){
            $usuarioAtual = gestor_usuario();
            if(!gestor_site_acesso_restrito_perfil_autorizado($usuarioAtual['id_usuarios_perfis'] ?? '', $restritoPerfis)){
                $_GESTOR['ajax-json'] = [
                    'status' => 'error',
                    'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-lockout')),
                ];
                return;
            }
        }
    }

    // Coletar dados do formulÃ¡rio â€” API (req-033)
    // REQ-391: só o que o operador mudou; o resto da lista em vigor é preservado.
    // REQ-404: mudar a lista exige autoridade própria, versão atual do formulário e senha recente.
    $publicacao = null;
    if (array_intersect_key($_POST, array_flip(['auth_api_profiles_add', 'auth_api_profiles_remove', 'auth_api_allowed_profiles']))) {
        $versao = $_POST['auth_api_profiles_version'] ?? '';
        $versao = is_string($versao) ? $versao : '';
        try {
            $perfisAtuais = autoridade_lista_publicacao();
            $obsoleto = (($_POST['auth_api_profiles_add'] ?? '') !== '' || ($_POST['auth_api_profiles_remove'] ?? '') !== '')
                && !hash_equals(autoridade_formulario_versao([AUTORIDADE_ENV_LISTA]), $versao);
        } catch (AutoridadeIndisponivelException $e) {
            admin_environment_autoridade_recusar('AUTORIDADE_INDISPONIVEL', [], []);
            return;
        }
        if ($obsoleto) {
            admin_environment_autoridade_recusar('FORMULARIO_OBSOLETO', [], []);
            return;
        }
        $settings = admin_environment_api_perfis_settings($_POST, $perfisAtuais, admin_environment_api_perfis_linhas($perfisAtuais));
        if (isset($settings['error'])) {
            $_GESTOR['ajax-json'] = [
                'status' => 'error',
                'code' => $settings['error'],
                'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $settings['error']]),
            ];
            return;
        }
        if (isset($settings[AUTORIDADE_ENV_LISTA])) {
            $perfisNovos = usuario_api_perfis_privilegiados($settings[AUTORIDADE_ENV_LISTA]);
            $publicacao = ['versao' => $versao, 'incluir' => array_values(array_diff($perfisNovos, $perfisAtuais)), 'retirar' => array_values(array_diff($perfisAtuais, $perfisNovos))];
            // Antes da senha: quem não pode não precisa digitá-la. A decisão que vale é refeita sob a trava.
            $decisao = autoridade_publicacao_decidir((int)(gestor_usuario()['id_usuarios'] ?? 0), $publicacao['incluir'], $publicacao['retirar']);
            if (!$decisao['ok']) {
                admin_environment_autoridade_recusar($decisao['code'], $publicacao['incluir'], $publicacao['retirar']);
                return;
            }
        }
    }

    // Igual ao que está gravado não é mudança. Segredo repetido conta como troca (REQ-378).
    $data = array_filter($data, static fn($valor, $chave) => in_array($chave, ambiente_segredos_catalogo(), true)
        || $valor !== ($atual[$chave] ?? null) || ambiente_env_interpola($chave), ARRAY_FILTER_USE_BOTH);
    if (!$data && !$temas['config'] && $publicacao === null) {
        $_GESTOR['ajax-json'] = [
            'status' => 'success',
            'code' => 'SEM_MUDANCA',
            'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'form-nothing-changed']),
        ];
        return;
    }

    // REQ-407: quem não pode mudar estas chaves nem chega a ver a fila. A senha vem depois da confirmação.
    $controle = admin_environment_controle_mudou($data, $atual);
    if ($controle && !admin_environment_segredos_permitido()) {
        $recusa = admin_environment_segredos_negado();
        admin_environment_segredos_recusar($recusa);
        $mensagem = $recusa === 'FORBIDDEN' ? (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'control-forbidden']) : '';
        if ($mensagem !== '') $_GESTOR['ajax-json']['message'] = str_replace('#campos#', implode(', ', array_map('admin_environment_critica_nome', $controle)), $mensagem);
        return;
    }

    // REQ-412: antes de perguntar qualquer coisa. A decisão que vale é refeita sob a trava, com o que estiver gravado.
    $entrada = admin_environment_entrada_avaliar($data, $atual);
    if ($entrada !== 'OK') {
        admin_environment_formulario_recusar($entrada);
        return;
    }

    // REQ-407: mexer no redirecionamento mostra o que acontece com a fila e pede confirmação, antes da senha.
    $confirmacao = is_string($_POST['redirecionamento_confirmacao'] ?? null) ? $_POST['redirecionamento_confirmacao'] : '';
    $avaliar = static function (array $gravar) use ($confirmacao): array {
        if (!array_intersect_key($gravar, ['MAIL_REDIRECT_TO' => 1, 'APP_ENV' => 1])) return ['ok' => true, 'tipo' => '', 'gravar' => []];
        gestor_incluir_biblioteca('comunicacao');
        return comunicacao_redirecionamento_avaliar($gravar, $confirmacao);
    };
    $avaliacao = $avaliar($data);
    if (!$avaliacao['ok']) {
        admin_environment_formulario_recusar($avaliacao['code'], [], $avaliacao);
        return;
    }

    // REQ-412: o que muda e o que isso causa, antes da senha.
    if (!admin_environment_critica_confirmar($controle, $data, $atual)) return;

    // REQ-378: última barreira antes de gravar. Recusou, nada é gravado, nem a parte comum.
    if ($segredos['trocar'] || $segredos['limpar'] || $controle) {
        $recusa = admin_environment_segredos_autorizar();
        if ($recusa !== null) {
            admin_environment_segredos_recusar($recusa);
            if (!$segredos['trocar'] && !$segredos['limpar']) $_GESTOR['ajax-json']['reason'] = gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'control-reauth-reason']);
            return;
        }
    }

    if ($publicacao !== null) {
        $senha = $_POST['reautenticacao_senha'] ?? null;
        $reautenticacao = usuario_reautenticar(is_string($senha) ? $senha : null);
        if (!$reautenticacao['ok']) {
            // Pedir a senha faz parte do fluxo normal; só o erro e o bloqueio interessam à auditoria.
            if ($reautenticacao['code'] !== 'REAUTH_REQUIRED') {
                autoridade_auditar('publicacao-recusada', ['motivo' => strtolower(str_replace('_', '-', $reautenticacao['code'])),
                    'operador' => (int)(gestor_usuario()['id_usuarios'] ?? 0), 'incluir' => $publicacao['incluir'], 'retirar' => $publicacao['retirar']]);
            }
            admin_environment_segredos_recusar($reautenticacao['code']);
            return;
        }
    }

    // REQ-407 e REQ-412: com o arquivo travado, confere outra vez a versão das seções, a fila e a entrada. Recusou, nada é gravado.
    $recusa = null;
    $versoesNovas = [];
    $gravacaoTemas = null;
    $conferir = static function (array $env, array $gravar) use ($pedido, $avaliar, $temas, &$recusa, &$avaliacao, &$versoesNovas, &$gravacaoTemas): bool {
        try {
            // O banco é relido: a escolha de tema pode ter mudado durante a espera pela trava.
            if ($temas['env'] || $temas['config']) aparencia_cache_limpar();
            $antes = admin_environment_versoes($env);
            $obsoletas = admin_environment_secoes_obsoletas($pedido['secoes'], $pedido['versoes'], $env);
        } catch (AutoridadeIndisponivelException $e) {
            return false;
        }
        if ($obsoletas) {
            $recusa = ['FORMULARIO_OBSOLETO', $obsoletas, null];
            return false;
        }
        $avaliacao = $avaliar($gravar);
        if (!$avaliacao['ok']) {
            $recusa = [$avaliacao['code'], [], $avaliacao];
            return false;
        }
        // Outra seção pode ter mudado neste meio tempo: a versão dela não é conferida, mas a entrada depende das duas.
        $entrada = admin_environment_entrada_avaliar($gravar, $env + $_ENV);
        if ($entrada !== 'OK') {
            $recusa = [$entrada, [], null];
            return false;
        }
        // REQ-430: por último, porque daqui em diante só falta trocar o arquivo.
        if ($temas['config']) {
            $gravacaoTemas = admin_environment_temas_gravar($temas['config']);
            if (!$gravacaoTemas['ok']) return false;
        }
        // A tela só recebe versão nova da seção que ela já mostrava em dia.
        $emDia = array_filter($antes, static fn($versao, $secao) => ($pedido['versoes'][$secao] ?? null) === $versao, ARRAY_FILTER_USE_BOTH);
        $versoesNovas = array_intersect_key(admin_environment_versoes_apos($gravar), $emDia);
        return true;
    };

    // Salvar no .env
    // REQ-322: provedor desligado ou com credencial trocada precisa passar de novo no teste.
    if ($publicacao !== null) {
        $operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);
        // Aqui o conjunto de chaves é fechado antes da trava: conta o teste como aprovado, para nunca sobrar um aprovado velho.
        $ultimaCaixa = $avaliacao['gravar'];
        $data = $ultimaCaixa + admin_environment_oauth_teste_reset($data, ['AUTH_METHOD_GOOGLE_TESTED' => 'true', 'AUTH_METHOD_META_TESTED' => 'true'] + $atual);
        $gravacao = autoridade_publicacao_gravar($operador, static function (array $lista) use ($conferir, $data, $ultimaCaixa, &$avaliacao, &$recusa): ?array {
            if (!$conferir(autoridade_env(), $data)) return null;
            if ($avaliacao['gravar'] !== $ultimaCaixa) {
                $recusa = ['FORMULARIO_OBSOLETO', ['email'], null];
                return null;
            }
            $nova = admin_environment_api_perfis_settings($_POST, $lista, admin_environment_api_perfis_linhas($lista))[AUTORIDADE_ENV_LISTA] ?? null;
            return $nova === null ? null : usuario_api_perfis_privilegiados($nova);
        }, $publicacao['versao'], $data);
        // Se algo falhar, o tema no banco volta sozinho: a gravação está na transação da autoridade.
        if ($gravacaoTemas !== null && !$gravacaoTemas['ok']) {
            admin_environment_temas_recusar($gravacaoTemas);
            return;
        }
        if (!$gravacao['ok'] && $recusa !== null) {
            admin_environment_formulario_recusar(...$recusa);
            return;
        }
        if (!$gravacao['ok'] && $gravacao['code'] !== 'ENV_WRITE_FAILED') {
            admin_environment_autoridade_recusar($gravacao['code'], $publicacao['incluir'], $publicacao['retirar']);
            return;
        }
        $success = $gravacao['ok'];
        $data = $gravacao['data'] ?? $data;
        // Resultado incerto não é falha: o `.env` pode ter ficado com o perfil novo.
        autoridade_auditar($success ? 'publicacao-alterada' : (empty($gravacao['incerta']) ? 'publicacao-falhou-ao-gravar' : 'publicacao-incerta'), ['operador' => $operador,
            'incluir' => $gravacao['incluidos'] ?? $publicacao['incluir'], 'retirar' => $gravacao['retirados'] ?? $publicacao['retirar']]);
    } else {
        $success = admin_environment_env_write($data, static function (array $env) use (&$data, $conferir, &$avaliacao): ?array {
            $data = admin_environment_oauth_teste_reset($data, $env);
            if (!$conferir($env, $data)) return null;
            return $data = $avaliacao['gravar'] + $data;
        });
        if ($gravacaoTemas !== null && !$gravacaoTemas['ok']) {
            admin_environment_temas_recusar($gravacaoTemas);
            return;
        }
        if (!$success && $recusa !== null) {
            admin_environment_formulario_recusar(...$recusa);
            return;
        }
        $temasPelaMetade = !$success && $gravacaoTemas !== null && !aparencia_config_desfazer();
    }
    if ($success && $avaliacao['tipo'] !== '') comunicacao_redirecionamento_auditar($avaliacao, (int)(gestor_usuario()['id_usuarios'] ?? 0));
    admin_environment_cadastro_publico_auditar_alteracao($data, $success);
    $falha = $success ? '' : (empty($gravacao['incerta']) ? 'falhou-ao-gravar:' : 'resultado-incerto:');
    if ($segredos['trocar'] || $segredos['limpar']) {
        ambiente_segredos_auditar([$falha . 'trocou' => array_keys($segredos['trocar']), $falha . 'limpou' => $segredos['limpar']],
            (int)(gestor_usuario()['id_usuarios'] ?? 0));
    }
    if ($controle) ambiente_segredos_auditar([$falha . 'mudou' => $controle], (int)(gestor_usuario()['id_usuarios'] ?? 0));
    admin_environment_alteracao_registrar($data, $atual, $controle, $falha);
    
    $_GESTOR['ajax-json'] = [
        'status' => $success ? 'success' : 'error',
        'message' => $success 
            ? gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'save-success'))
            : gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => !empty($gravacao['incerta'])
                ? 'save-uncertain-error' : (empty($temasPelaMetade) ? 'save-error' : 'themes-partial-error')))
    ] + ($success ? ['secrets' => ambiente_segredos_estados($data + $atual), 'versions' => $versoesNovas] : ['code' => 'ENV_WRITE_FAILED']);
    if ($success && isset($data['AUTH_API_ALLOWED_PROFILES'])) {
        $perfisAtuais = usuario_api_perfis_privilegiados($data['AUTH_API_ALLOWED_PROFILES']);
        $_GESTOR['ajax-json']['apiProfiles'] = admin_environment_api_perfis_painel(
            admin_environment_api_perfis_linhas($perfisAtuais), $perfisAtuais, (string)$_GESTOR['linguagem-codigo']);
    }
    if ($success && isset($data['AUTH_METHOD_PASSKEY_ACTIVE'])) $_GESTOR['ajax-json']['passkeyNote'] = admin_environment_passkey_aviso($data['AUTH_METHOD_PASSKEY_ACTIVE']);
    if ($success && isset($data['SITE_PRIMARY_DOMAIN'])) {
        gestor_incluir_biblioteca('oauth');
        // BL-059: mesma regra da tela (admin_environment_raiz): vazio usa o domínio detectado.
        $primario = oauth_dominio_primario((string)$data['SITE_PRIMARY_DOMAIN']);
        $origemOAuth = $primario === '' ? oauth_browser_origin() : 'https://' . $primario;
        $_GESTOR['ajax-json']['oauthUrls'] = admin_environment_oauth_urls($origemOAuth);
    }
}

/**
 * Autocomplete de perfis para o Acesso Restrito ao Site (req-163).
 *
 * Busca por nome ou slug entre os perfis ativos do idioma corrente; devolve no máximo 10.
 */
function admin_environment_ajax_buscar_perfis(){
    global $_GESTOR;

    $busca = trim((string)($_REQUEST['busca'] ?? ''));
    $filtro = '';
    if($busca !== ''){
        $termo = banco_escape_field(addcslashes(mb_substr($busca, 0, 60), '%_'));
        $filtro = " AND (nome LIKE '%".$termo."%' OR id LIKE '%".$termo."%' OR id_usuarios_perfis='".banco_escape_field($busca)."')";
    }

    $perfis = banco_select(Array(
        'tabela' => 'usuarios_perfis',
        'campos' => Array('id_usuarios_perfis', 'id', 'nome'),
        'extra' => "WHERE status!='D' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND id_usuarios_dono IS NULL".$filtro." ORDER BY nome ASC LIMIT 10",
    ));

    $resultados = Array();
    if($perfis){
        foreach($perfis as $perfil){
            $resultados[] = Array(
                'id' => (string)$perfil['id_usuarios_perfis'],
                'nome' => isset($perfil['nome']) && $perfil['nome'] !== '' ? (string)$perfil['nome'] : (string)$perfil['id'],
                'slug' => (string)$perfil['id'],
            );
        }
    }

    $_GESTOR['ajax-json'] = Array(
        'status' => 'Ok',
        'data' => $resultados,
    );
}

/**
 * REQ-322: "Testar conexão" do Login Social (Google e Meta).
 *
 * Confere as credenciais digitadas no provedor. No sucesso grava as credenciais testadas e
 * `AUTH_METHOD_<PROVEDOR>_TESTED=true`; na falha nada é gravado.
 */
function admin_environment_ajax_testar_oauth(){
    global $_GESTOR;

    $variavel = static fn($id) => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $id]);

    if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){
        http_response_code(405);
        header('Allow: POST');
        $_GESTOR['ajax-json'] = ['status' => 'error', 'message' => $variavel('msg-post-required')];
        return;
    }

    $provider = (string)($_POST['provider'] ?? '');
    $campos = [
        'google' => ['OAUTH_GOOGLE_CLIENT_ID', 'OAUTH_GOOGLE_CLIENT_SECRET'],
        'meta' => ['OAUTH_META_APP_ID', 'OAUTH_META_APP_SECRET'],
    ];
    if(!isset($campos[$provider])){
        $_GESTOR['ajax-json'] = ['status' => 'error', 'message' => $variavel('oauth-test-provider')];
        return;
    }

    gestor_incluir_biblioteca('oauth');
    $clientId = is_string($_POST['client_id'] ?? null) ? trim($_POST['client_id']) : '';
    $segredo = ambiente_segredos_para_teste(strtolower($campos[$provider][1]), $_POST['client_secret'] ?? '',
        [[$clientId, $_ENV[$campos[$provider][0]] ?? '']], $_ENV);
    // REQ-407: gravar a credencial digitada exige que a seção ainda seja a que a tela mostrou.
    $versao = is_string($_POST['versao'] ?? null) ? $_POST['versao'] : '';
    if ($segredo['code'] === null && $segredo['digitado']) {
        try {
            $obsoletas = admin_environment_secoes_obsoletas(['usuario'], ['usuario' => $versao]);
        } catch (AutoridadeIndisponivelException $e) {
            $obsoletas = ['usuario'];
        }
        if ($obsoletas) {
            admin_environment_formulario_recusar('FORMULARIO_OBSOLETO', $obsoletas);
            return;
        }
    }
    if ($segredo['code'] === null && $segredo['digitado']) {
        if (!mb_check_encoding($clientId, 'UTF-8')) {
            admin_environment_formulario_recusar('FORMULARIO_INVALIDO');
            return;
        }
        // REQ-412: trocar o aplicativo por aqui mostra o mesmo resumo do Salvar. Quem não pode trocar é recusado logo abaixo.
        $novo = [$campos[$provider][0] => $clientId];
        if (admin_environment_segredos_permitido() && !admin_environment_critica_confirmar(admin_environment_controle_mudou($novo, $_ENV), $novo, $_ENV)) return;
    }
    // O teste aprovado grava a credencial digitada: é uma troca, com a mesma autorização, antes de sair da máquina.
    $recusa = $segredo['code'] ?? ($segredo['digitado'] ? admin_environment_segredos_autorizar() : null);
    if($recusa !== null){
        admin_environment_segredos_recusar($recusa, $segredo['code'] !== null ? [strtolower($campos[$provider][1])] : []);
        return;
    }
    $secret = trim($segredo['valor']);
    $resultado = oauth_testar_credenciais($provider, $clientId, $secret);

    if(!$resultado['ok']){
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'code' => $resultado['code'],
            'message' => $variavel('oauth-test-' . $resultado['code']),
        ];
        return;
    }

    $gravar = ['AUTH_METHOD_' . strtoupper($provider) . '_TESTED' => 'true']
        + ($segredo['digitado'] ? [$campos[$provider][0] => $clientId, $campos[$provider][1] => $secret] : []);
    // O teste demora: com o arquivo travado, a credencial aprovada ainda tem de ser a que está (ou a que vai ficar) gravada.
    $obsoleto = false;
    $versoes = [];
    $antes = $_ENV;
    $gravado = admin_environment_env_write($gravar, static function (array $env) use ($gravar, $segredo, $versao, $campos, $provider, $clientId, $secret, &$obsoleto, &$versoes, &$antes): ?array {
        $antes = $env;
        try {
            $emDia = !admin_environment_secoes_obsoletas(['usuario'], ['usuario' => $versao], $env);
        } catch (AutoridadeIndisponivelException $e) {
            return null;
        }
        $obsoleto = $segredo['digitado'] ? !$emDia
            : trim((string)($env[$campos[$provider][0]] ?? '')) !== $clientId || trim((string)($env[$campos[$provider][1]] ?? '')) !== $secret;
        if ($obsoleto) return null;
        if ($emDia) $versoes = array_intersect_key(admin_environment_versoes_apos($gravar), ['usuario' => 1]);
        return $gravar;
    });
    if ($obsoleto) {
        admin_environment_formulario_recusar('FORMULARIO_OBSOLETO', ['usuario']);
        return;
    }
    if($segredo['digitado']){
        ambiente_segredos_auditar([($gravado ? '' : 'falhou-ao-gravar:') . 'trocou' => [$campos[$provider][1]]], (int)(gestor_usuario()['id_usuarios'] ?? 0));
        // O aplicativo é valor comum: entra pelo nome da chave, só se mudou.
        admin_environment_alteracao_registrar([$campos[$provider][0] => $clientId], $antes, [], $gravado ? '' : 'falhou-ao-gravar:');
    }

    $_GESTOR['ajax-json'] = [
        'status' => $gravado ? 'success' : 'error',
        'code' => $gravado ? 'ok' : 'save',
        'message' => $variavel($gravado ? 'oauth-test-ok' : 'save-error'),
        'label' => $variavel('oauth-test-status-ok'),
        'versions' => $gravado ? $versoes : [],
    ];
}

function admin_environment_ajax_testar_turnstile(){
    global $_GESTOR;
    gestor_incluir_biblioteca('seguranca');
    $token = $_REQUEST['turnstile_token'] ?? '';
    $segredo = ambiente_segredos_para_teste('turnstile_secret_key', $_POST['turnstile_secret_key'] ?? '',
        [[$_POST['turnstile_site_key'] ?? null, $_ENV['TURNSTILE_SITE_KEY'] ?? '']], $_ENV);
    if($segredo['code'] !== null){
        admin_environment_segredos_recusar($segredo['code'], ['turnstile_secret_key']);
        return;
    }
    $result = gestor_captcha_validar(is_string($token) ? $token : '', [
        'provider' => 'cloudflare-turnstile',
        'secret' => $segredo['valor'],
    ]);
    $_GESTOR['ajax-json'] = [
        'status' => $result ? 'success' : 'error',
        'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $result ? 'turnstile-test-success' : 'turnstile-test-failed']),
    ];
}

function admin_environment_ajax_testar_recaptcha(){
    global $_GESTOR;
    
    $token = is_string($_POST['recaptcha_token'] ?? null) ? $_POST['recaptcha_token'] : '';
    $segredo = ambiente_segredos_para_teste('usuario_recaptcha_server', $_POST['server_key'] ?? '',
        [[$_POST['site_key'] ?? null, $_ENV['USUARIO_RECAPTCHA_SITE'] ?? '']], $_ENV);
    if ($segredo['code'] !== null) {
        admin_environment_segredos_recusar($segredo['code'], ['usuario_recaptcha_server']);
        return;
    }
    $serverKey = $segredo['valor'];

    if (empty($token) || empty($serverKey)) {
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => 'Token ou Server Key do reCAPTCHA não fornecidos.'
        ];
        return;
    }
    
    $result = admin_environment_test_recaptcha($token, $serverKey);
    
    $_GESTOR['ajax-json'] = [
        'status' => $result['success'] ? 'success' : 'error',
        'message' => $result['message']
    ];
}

function admin_environment_ajax_testar_recaptcha_v2(){
    global $_GESTOR;
    
    $token = is_string($_POST['recaptcha_token'] ?? null) ? $_POST['recaptcha_token'] : '';
    $segredo = ambiente_segredos_para_teste('usuario_recaptcha_v2_server', $_POST['server_key'] ?? '',
        [[$_POST['site_key'] ?? null, $_ENV['USUARIO_RECAPTCHA_V2_SITE'] ?? '']], $_ENV);
    if ($segredo['code'] !== null) {
        admin_environment_segredos_recusar($segredo['code'], ['usuario_recaptcha_v2_server']);
        return;
    }
    $serverKey = $segredo['valor'];

    if (empty($token) || empty($serverKey)) {
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'recaptcha-error-missing-response'))
        ];
        return;
    }
    
    $result = admin_environment_test_recaptcha_v2($token, $serverKey);
    
    $_GESTOR['ajax-json'] = [
        'status' => $result['success'] ? 'success' : 'error',
        'message' => $result['message']
    ];
}

function admin_environment_ajax_testar_email(){
    global $_GESTOR;

    $segredo = ambiente_segredos_para_teste('email_pass', $_POST['email_pass'] ?? '', [
        [$_POST['email_host'] ?? null, $_ENV['EMAIL_HOST'] ?? ''],
        [$_POST['email_port'] ?? null, $_ENV['EMAIL_PORT'] ?? '587'],
        [$_POST['email_user'] ?? null, $_ENV['EMAIL_USER'] ?? ''],
        [$_POST['email_secure'] ?? null, admin_environment_email_secure_atual()],
    ], $_ENV);
    if ($segredo['code'] !== null) {
        admin_environment_segredos_recusar($segredo['code'], ['email_pass']);
        return;
    }

    $config = [
        'EMAIL_TESTS' => true,
        'EMAIL_DEBUG' => ($_POST['email_debug'] ?? '') === 'true',
        'EMAIL_HOST' => $_POST['email_host'] ?? '',
        'EMAIL_USER' => $_POST['email_user'] ?? '',
        'EMAIL_PASS' => $segredo['valor'],
        // REQ-355 (BL-020): o modo vai como texto (ssl/tls/none ou legado); comunicacao.php resolve.
        'EMAIL_SECURE' => is_string($_POST['email_secure'] ?? null) ? trim($_POST['email_secure']) : '',
        'EMAIL_PORT' => $_POST['email_port'] ?? '587',
        'EMAIL_FROM' => $_POST['email_from'] ?? '',
        'EMAIL_FROM_NAME' => $_POST['email_from_name'] ?? '',
        'EMAIL_REPLY_TO' => $_POST['email_reply_to'] ?? '',
        'EMAIL_REPLY_TO_NAME' => $_POST['email_reply_to_name'] ?? ''
    ];

    if($config['EMAIL_DEBUG']) {
        ob_start();
    }
    
    $success = admin_environment_test_email($config);
    
    if($config['EMAIL_DEBUG']) {
        $debugMsgs = ambiente_segredos_redigir((string)ob_get_clean(), [$segredo['valor']]);
        // Aplica os filtros
        $debugMsgs = html_entity_decode($debugMsgs);
        $debugMsgs = str_replace(['<br>', '<br/>', '<br />'], '', $debugMsgs);

        // Exibe o conteúdo filtrado
        echo "############### ".gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-head-title'))." ###############\n";
        echo $debugMsgs."\n\n############### ".gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-head-status'))." ###############\n";
        echo $success ? gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-success-msg'))."\n" : gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-error-msg'))."\n";
        echo $success ? gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-success-description'))."\n" : gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-error-description'))."\n";
        echo "############### ".gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-head-bottom'))." ###############";
        exit;
    } else {
        $_GESTOR['ajax-json'] = [
            'status' => $success ? 'success' : 'error',
            'message' => $success ? gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-success-description')) : gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'email-tests-error-description'))
        ];
    }
}

function admin_environment_ajax_rotacionar_jwt(){
    global $_GESTOR;

    // REQ-378: a rotação segue o mesmo controle da troca de segredo.
    $recusa = admin_environment_segredos_autorizar();
    if($recusa !== null){
        admin_environment_segredos_recusar($recusa);
        return;
    }

    gestor_incluir_biblioteca('jwt');
    $operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);

    try {
        $nova = jwt_rotate_keys();
        // jwt_keys_save() não informa falha: confere no banco antes de anunciar a rotação.
        if(!in_array($nova['key_id'], array_column(jwt_keys_load(), 'key_id'), true)) throw new RuntimeException('jwt');
        ambiente_segredos_auditar(['rotacionou' => ['JWT_KEYS']], $operador);

        $_GESTOR['ajax-json'] = [
            'status' => 'success',
            'key_id' => $nova['key_id'] ?? '',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'jwt-rotate-success')),
        ];
    } catch (Throwable $e){
        ambiente_segredos_auditar(['falhou-ao-gravar:rotacionou' => ['JWT_KEYS']], $operador);
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'jwt-rotate-error')),
        ];
    }
}

// ==== Passe de navegador confiável (req-274)

/**
 * Texto do estado do passe deste navegador, no idioma do painel.
 *
 * @param array|false $passe Saída de `gestor_site_acesso_restrito_bypass_validar()`.
 * @return string
 */
function admin_environment_bypass_estado_texto($passe){
    global $_GESTOR;

    if(!$passe){
        return (string)gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-inactive'));
    }

    $formato = ($_GESTOR['linguagem-codigo'] ?? 'pt-br') === 'pt-br' ? 'd/m/Y H:i' : 'Y-m-d H:i';

    return str_replace('#data#', date($formato, (int)$passe['expira']),
        (string)gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-active')));
}

/** Grava (ou apaga, com `$expira` no passado) o cookie do passe. */
function admin_environment_bypass_cookie($valor, $expira){
    gestor_cookie_emitir(gestor_site_acesso_restrito_bypass_cookie_nome(), $valor, [
        'expires' => $expira,
        'path' => '/',
        'secure' => gestor_cookie_is_secure(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** REQ-412: o passe abre o site restrito sem login. Emitir e derrubar todos pedem a operação e a senha, como um segredo. */
function admin_environment_bypass_autorizar(): bool
{
    global $_GESTOR;

    $recusa = admin_environment_segredos_autorizar();
    if ($recusa === null) return true;
    admin_environment_segredos_recusar($recusa);
    $_GESTOR['ajax-json']['reason'] = gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-reauth']);

    return false;
}

function admin_environment_ajax_navegador_autorizar(){
    global $_GESTOR;
    global $_CONFIG;

    if(!admin_environment_bypass_autorizar()) return;

    $passe = gestor_site_acesso_restrito_bypass_gerar((int)($_CONFIG['site-restricted-bypass-days'] ?? 30));

    if(!$passe){
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-no-secret')),
        ];
        return;
    }

    admin_environment_bypass_cookie($passe['token'], $passe['expira']);
    ambiente_segredos_auditar(['emitiu' => ['SITE_RESTRICTED_BYPASS']], (int)(gestor_usuario()['id_usuarios'] ?? 0));

    $_GESTOR['ajax-json'] = [
        'status' => 'success',
        'state' => 'ativo',
        'state_text' => admin_environment_bypass_estado_texto($passe),
        'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-authorized')),
    ];
}

function admin_environment_ajax_navegador_revogar(){
    global $_GESTOR;

    admin_environment_bypass_cookie('', time() - 3600);

    $_GESTOR['ajax-json'] = [
        'status' => 'success',
        'state' => 'inativo',
        'state_text' => admin_environment_bypass_estado_texto(false),
        'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-revoked')),
    ];
}

/** Novo salt no .env: todo passe emitido antes deixa de valer, em qualquer navegador. */
function admin_environment_ajax_navegador_revogar_todos(){
    global $_GESTOR;
    global $_CONFIG;

    if(!admin_environment_bypass_autorizar()) return;

    $salt = bin2hex(random_bytes(16));
    $gravado = admin_environment_env_write(['SITE_RESTRICTED_BYPASS_SALT' => $salt]);
    ambiente_segredos_auditar([($gravado ? '' : 'falhou-ao-gravar:') . 'trocou' => ['SITE_RESTRICTED_BYPASS_SALT']], (int)(gestor_usuario()['id_usuarios'] ?? 0));

    if(!$gravado){
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'save-error')),
        ];
        return;
    }

    $_ENV['SITE_RESTRICTED_BYPASS_SALT'] = $salt;
    $_CONFIG['site-restricted-bypass-salt'] = $salt;
    admin_environment_bypass_cookie('', time() - 3600);

    $_GESTOR['ajax-json'] = [
        'status' => 'success',
        'state' => 'inativo',
        'state_text' => admin_environment_bypass_estado_texto(false),
        'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-revoked-all')),
    ];
}

// ==== Start

/**
 * REQ-353 C-CSRF-002: gravação do `.env`, rotação das chaves JWT, passe de navegador e os testes
 * que usam credenciais contra serviços externos (e-mail, captcha, OAuth) só valem em POST,
 * onde o Core valida o CSRF. O painel (`admin-environment.js`) já usa POST em todas. Função PURA.
 *
 * @param string $opcao Valor de `ajax-opcao`.
 * @param string $metodo Método HTTP.
 * @return bool true quando a requisição deve ser recusada com 405.
 */
function admin_environment_ajax_metodo_recusado($opcao, $metodo){
    $mutacoes = [
        'salvar', 'testar-recaptcha', 'testar-turnstile', 'testar-recaptcha-v2', 'testar-email',
        'testar-oauth', 'rotacionar-jwt', 'navegador-autorizar', 'navegador-revogar',
        'navegador-revogar-todos',
        // REQ-385: a consulta também é POST, para a situação do convite não ficar em cache nem histórico.
        'convite-estado', 'convite-previa', 'convite-gerar', 'convite-revogar',
    ];

    return in_array((string)$opcao, $mutacoes, true) && strtoupper((string)$metodo) !== 'POST';
}

function admin_environment_start(){
    global $_GESTOR;

    if ((function_exists('demo_ativo') && demo_ativo())) {
        if ($_GESTOR['ajax'] || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            demo_responder(403);
        }
        $notice = gestor_componente(['id' => 'demo-environment-readonly', 'modulo' => 'dashboard']);
        $_GESTOR['pagina'] = strtr($notice, [
            '#title#' => htmlspecialchars(gestor_variaveis(['id' => 'demo-environment-title', 'modulo' => 'dashboard']), ENT_QUOTES, 'UTF-8'),
            '#message#' => htmlspecialchars(gestor_variaveis(['id' => 'demo-environment-readonly', 'modulo' => 'dashboard']), ENT_QUOTES, 'UTF-8'),
        ]);
        return;
    }

    gestor_incluir_bibliotecas();

    if($_GESTOR['ajax']){
        interface_ajax_iniciar();

        if(admin_environment_ajax_metodo_recusado($_GESTOR['ajax-opcao'], $_SERVER['REQUEST_METHOD'] ?? 'GET')){
            http_response_code(405);
            header('Allow: POST');
            $_GESTOR['ajax-json'] = [
                'status' => 'error',
                'code' => 'METHOD_NOT_ALLOWED',
                'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'msg-post-required']),
            ];
            interface_ajax_finalizar();
            return;
        }

        switch($_GESTOR['ajax-opcao']){
            case 'opcao': admin_environment_ajax_opcao(); break;
            case 'salvar': admin_environment_ajax_salvar(); break;
            case 'buscar-perfis': admin_environment_ajax_buscar_perfis(); break;
            case 'testar-recaptcha': admin_environment_ajax_testar_recaptcha(); break;
            case 'testar-turnstile': admin_environment_ajax_testar_turnstile(); break;
            case 'testar-recaptcha-v2': admin_environment_ajax_testar_recaptcha_v2(); break;
            case 'testar-email': admin_environment_ajax_testar_email(); break;
            case 'testar-oauth': admin_environment_ajax_testar_oauth(); break;
            case 'rotacionar-jwt': admin_environment_ajax_rotacionar_jwt(); break;
            case 'navegador-autorizar': admin_environment_ajax_navegador_autorizar(); break;
            case 'navegador-revogar': admin_environment_ajax_navegador_revogar(); break;
            case 'navegador-revogar-todos': admin_environment_ajax_navegador_revogar_todos(); break;
            case 'convite-estado':
            case 'convite-previa':
            case 'convite-gerar':
            case 'convite-revogar': admin_environment_ajax_convite((string)$_GESTOR['ajax-opcao']); break;
        }

        interface_ajax_finalizar();
    } else {
        admin_environment_interfaces_padroes();

        $_GESTOR['tailwind-page-bundle'] = true;
        interface_iniciar();

        switch($_GESTOR['opcao']){
            case 'raiz': admin_environment_raiz(); break;
        }

        interface_finalizar();
    }
}

admin_environment_start();

?>

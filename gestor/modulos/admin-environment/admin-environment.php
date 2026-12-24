<?php

global $_GESTOR;

require_once __DIR__ . '/../../bibliotecas/idiomas.php';

$_GESTOR['modulo-id'] = 'admin-environment';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/admin-environment.json'), true);

// ===== Interfaces Auxiliares

function admin_environment_env_read(){
    if ((function_exists('demo_ativo') && demo_ativo())) return [];
    global $_GESTOR;
    
    // Usar as variáveis já carregadas pelo config.php via $_ENV
    // Isso evita conflito com a classe Dotenv que já foi usada no config.php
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
        'TURNSTILE_SECRET_KEY' => $_ENV['TURNSTILE_SECRET_KEY'] ?? '',
        'TURNSTILE_MODE' => $_ENV['TURNSTILE_MODE'] ?? 'managed',
        'USUARIO_RECAPTCHA_SITE' => $_ENV['USUARIO_RECAPTCHA_SITE'] ?? '',
        'USUARIO_RECAPTCHA_SERVER' => $_ENV['USUARIO_RECAPTCHA_SERVER'] ?? '',
        'USUARIO_RECAPTCHA_V2_ACTIVE' => $_ENV['USUARIO_RECAPTCHA_V2_ACTIVE'] ?? 'false',
        'USUARIO_RECAPTCHA_V2_SITE' => $_ENV['USUARIO_RECAPTCHA_V2_SITE'] ?? '',
        'USUARIO_RECAPTCHA_V2_SERVER' => $_ENV['USUARIO_RECAPTCHA_V2_SERVER'] ?? '',
        'EMAIL_ACTIVE' => $_ENV['EMAIL_ACTIVE'] ?? 'false',
        'EMAIL_HOST' => $_ENV['EMAIL_HOST'] ?? '',
        'EMAIL_USER' => $_ENV['EMAIL_USER'] ?? '',
        'EMAIL_PASS' => $_ENV['EMAIL_PASS'] ?? '',
        'EMAIL_SECURE' => $_ENV['EMAIL_SECURE'] ?? 'false',
        'EMAIL_PORT' => $_ENV['EMAIL_PORT'] ?? '587',
        'EMAIL_FROM' => $_ENV['EMAIL_FROM'] ?? '',
        'EMAIL_FROM_NAME' => $_ENV['EMAIL_FROM_NAME'] ?? '',
        'EMAIL_REPLY_TO' => $_ENV['EMAIL_REPLY_TO'] ?? '',
        'EMAIL_REPLY_TO_NAME' => $_ENV['EMAIL_REPLY_TO_NAME'] ?? '',
        // req-304: caixa de teste (mesma fonte do admin-comunicacao); ignorada em produção.
        'MAIL_REDIRECT_TO' => $_ENV['MAIL_REDIRECT_TO'] ?? '',
        'MAIL_REDIRECT_TO_PAUSED' => $_ENV['MAIL_REDIRECT_TO_PAUSED'] ?? '',
        'LANGUAGES' => $_ENV['LANGUAGES'] ?? '',
        'LANGUAGE_DEFAULT' => $_ENV['LANGUAGE_DEFAULT'] ?? '',
        'LANGUAGE_WIDGET_ACTIVE' => $_ENV['LANGUAGE_WIDGET_ACTIVE'] ?? 'false',
        'LANGUAGE_AUTO_DETECT' => $_ENV['LANGUAGE_AUTO_DETECT'] ?? 'false',
        'PAYPAL_DEFAULT' => $_ENV['PAYPAL_DEFAULT'] ?? 'padrao',
        'PAYPAL_CLIENT_ID' => $_ENV['PAYPAL_CLIENT_ID'] ?? '',
        'PAYPAL_SECRET' => $_ENV['PAYPAL_SECRET'] ?? '',
        'PAYPAL_MODE' => $_ENV['PAYPAL_MODE'] ?? 'sandbox',
        'PAYPAL_WEBHOOK_ID' => $_ENV['PAYPAL_WEBHOOK_ID'] ?? '',
        // ===== Autenticação, Login Social, 2FA e JWT (req-030 / BATCH-030)
        'AUTH_METHOD_PASSWORD_ACTIVE' => $_ENV['AUTH_METHOD_PASSWORD_ACTIVE'] ?? 'true',
        'AUTH_METHOD_GOOGLE_ACTIVE' => $_ENV['AUTH_METHOD_GOOGLE_ACTIVE'] ?? 'false',
        'OAUTH_GOOGLE_CLIENT_ID' => $_ENV['OAUTH_GOOGLE_CLIENT_ID'] ?? '',
        'OAUTH_GOOGLE_CLIENT_SECRET' => $_ENV['OAUTH_GOOGLE_CLIENT_SECRET'] ?? '',
        'AUTH_METHOD_META_ACTIVE' => $_ENV['AUTH_METHOD_META_ACTIVE'] ?? 'false',
        'OAUTH_META_APP_ID' => $_ENV['OAUTH_META_APP_ID'] ?? '',
        'OAUTH_META_APP_SECRET' => $_ENV['OAUTH_META_APP_SECRET'] ?? '',
        // REQ-322: credenciais validadas pelo botão "Testar conexão".
        'AUTH_METHOD_GOOGLE_TESTED' => $_ENV['AUTH_METHOD_GOOGLE_TESTED'] ?? 'false',
        'AUTH_METHOD_META_TESTED' => $_ENV['AUTH_METHOD_META_TESTED'] ?? 'false',
        'AUTH_METHOD_EMAIL_ACTIVE' => $_ENV['AUTH_METHOD_EMAIL_ACTIVE'] ?? 'false',
        'AUTH_2FA_REQUIRED' => $_ENV['AUTH_2FA_REQUIRED'] ?? 'false',
        'AUTH_2FA_METHOD_APP' => $_ENV['AUTH_2FA_METHOD_APP'] ?? 'true',
        'AUTH_2FA_METHOD_EMAIL' => $_ENV['AUTH_2FA_METHOD_EMAIL'] ?? 'true',
        'AUTH_JWT_ROTATION_DAYS' => $_ENV['AUTH_JWT_ROTATION_DAYS'] ?? '30',
        'AUTH_JWT_GRACE_HOURS' => $_ENV['AUTH_JWT_GRACE_HOURS'] ?? '24',
        'AUTH_API_ALLOWED_PROFILES' => $_ENV['AUTH_API_ALLOWED_PROFILES'] ?? '1',
        'AUTH_API_METHOD_PASSWORD_ACTIVE' => $_ENV['AUTH_API_METHOD_PASSWORD_ACTIVE'] ?? 'true',
        'AUTH_API_METHOD_EMAIL_ACTIVE' => $_ENV['AUTH_API_METHOD_EMAIL_ACTIVE'] ?? 'false',
        'AUTH_API_2FA_REQUIRED' => $_ENV['AUTH_API_2FA_REQUIRED'] ?? 'false',
        'AUTH_API_2FA_METHOD_APP' => $_ENV['AUTH_API_2FA_METHOD_APP'] ?? 'true',
        'AUTH_API_2FA_METHOD_EMAIL' => $_ENV['AUTH_API_2FA_METHOD_EMAIL'] ?? 'true',
    ];

    return $envData;
}

function admin_environment_env_merge(string $content, array $data): string
{
    $bom = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 0, 3) : '';
    $parts = preg_split('/(\r\n|\n|\r)/', substr($content, strlen($bom)), -1, PREG_SPLIT_DELIM_CAPTURE);
    $pending = $data;
    $updated = $bom;
    $offset = 0;
    foreach (\Dotenv\Parser\Lines::process(array_filter($parts, static fn($i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY)) as $entry) {
        $entryLines = explode("\n", $entry);
        while ($parts[$offset] !== $entryLines[0]) {
            $updated .= $parts[$offset] . $parts[$offset + 1];
            $offset += 2;
        }

        $length = count($entryLines) * 2 - 1;
        $original = implode('', array_slice($parts, $offset, $length));
        $offset += $length;

        // An entry can span several physical lines. Keep unrelated entries byte-for-byte.
        if (preg_match(<<<'PATTERN'
~\A(\h*(?:export\h+)?(["']?)(\w+)\2\h*=\h*)(?:"(?:[^"\\]|\\.)*"|'[^']*'|[^\r\n#]*?)(\h*(?:\#.*)?)\z~sD
PATTERN
            , $original, $match) && array_key_exists($match[3], $data)) {
            $original = $match[1] . admin_environment_env_format_value($data[$match[3]]) . $match[4];
            unset($pending[$match[3]]);
        }
        $updated .= $original . ($parts[$offset] ?? '');
        $offset++;
    }
    $updated .= implode('', array_slice($parts, $offset));

    $eol = $parts[1] ?? PHP_EOL;
    foreach ($pending as $name => $value) {
        if ($updated !== $bom && !preg_match('/[\r\n]\z/', $updated)) {
            $updated .= $eol;
        }
        $updated .= $name . '=' . admin_environment_env_format_value($value) . $eol;
    }

    return $updated;
}

function admin_environment_env_write(array $data): bool
{
    if ((function_exists('demo_ativo') && demo_ativo())) return false;
    global $_GESTOR;

    $envPath = $_GESTOR['AUTH_PATH_SERVER'] . '.env';
    if (!is_file($envPath)) {
        return false;
    }

    // Use a separate lock so concurrent saves still share it after the atomic rename.
    $lock = @fopen($envPath . '.lock', 'c');
    if ($lock === false) {
        return false;
    }
    $temporary = null;
    try {
        if (!flock($lock, LOCK_EX)) {
            return false;
        }
        $content = @file_get_contents($envPath);
        $mode = @fileperms($envPath);
        if ($content === false || $mode === false) {
            return false;
        }
        $updated = admin_environment_env_merge($content, $data);
        if ($content === $updated) {
            return true;
        }

        (new \Dotenv\Parser\Parser())->parse(str_starts_with($updated, "\xEF\xBB\xBF") ? substr($updated, 3) : $updated);
        $temporary = @tempnam(dirname($envPath), '.env-');
        return $temporary !== false
            && realpath(dirname($temporary)) === realpath(dirname($envPath))
            && @file_put_contents($temporary, $updated) === strlen($updated)
            && @chmod($temporary, $mode & 0777)
            && @rename($temporary, $envPath);
    } catch (\Dotenv\Exception\InvalidFileException | TypeError $e) {
        return false;
    } finally {
        if (is_string($temporary) && is_file($temporary)) {
            unlink($temporary);
        }
        fclose($lock);
    }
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
    foreach (['google' => ['client_id', 'client_secret'], 'meta' => ['app_id', 'app_secret']] as $provider => $campos) {
        $ativo = ($dados['auth_method_' . $provider . '_active'] ?? 'false') === 'true';
        $testado = $ativo && ($dados['auth_method_' . $provider . '_tested'] ?? 'false') === 'true';
        $marcadores['#auth-' . $provider . '-section-class#'] = $ativo ? '' : 'hidden';
        $marcadores['#oauth-' . $provider . '-redirect-uri#'] = $html($dados['oauth_' . $provider . '_redirect_uri'] ?? '');
        foreach ($campos as $campo) {
            $marcadores['#oauth-' . $provider . '-' . str_replace('_', '-', $campo) . '#'] = $html($dados['oauth_' . $provider . '_' . $campo] ?? '');
        }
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

/**
 * REQ-322: zera o teste do provedor quando ele é desligado ou quando as credenciais salvas mudam.
 *
 * @param array $data Variáveis que o salvamento vai gravar.
 * @param array $atual Valores vigentes no .env.
 */
function admin_environment_oauth_teste_reset(array $data, array $atual): array
{
    $credenciais = [
        'GOOGLE' => ['OAUTH_GOOGLE_CLIENT_ID', 'OAUTH_GOOGLE_CLIENT_SECRET'],
        'META' => ['OAUTH_META_APP_ID', 'OAUTH_META_APP_SECRET'],
    ];
    foreach ($credenciais as $provider => $campos) {
        $chaveAtivo = 'AUTH_METHOD_' . $provider . '_ACTIVE';
        // Salvamento que não toca o provedor (ex.: só idiomas) ou teste que já não vale: nada a gravar.
        $tocado = array_key_exists($chaveAtivo, $data) || array_intersect_key(array_flip($campos), $data);
        if (!$tocado || ($atual['AUTH_METHOD_' . $provider . '_TESTED'] ?? 'false') !== 'true') {
            continue;
        }
        $ativo = (string)($data[$chaveAtivo] ?? ($atual[$chaveAtivo] ?? 'false'));
        $mudou = false;
        foreach ($campos as $campo) {
            if (array_key_exists($campo, $data) && trim((string)$data[$campo]) !== trim((string)($atual[$campo] ?? ''))) {
                $mudou = true;
            }
        }
        if ($ativo !== 'true' || $mudou) {
            $data['AUTH_METHOD_' . $provider . '_TESTED'] = 'false';
        }
    }
    return $data;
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
 * religar sem redigitar. Sem `mail_redirect_active` (cliente antigo), vale a regra da REQ-304: vazio
 * desliga. A trava de produção continua em `comunicacao_redirecionamento_status()`.
 *
 * @param array $input `mail_redirect_to` e, opcional, `mail_redirect_active`.
 * @param string $pausado Valor atual de `MAIL_REDIRECT_TO_PAUSED`.
 * @return array Chaves a gravar, `[]` ou `['error' => id]`.
 */
function admin_environment_mail_redirect_settings(array $input, string $pausado = '', ?string $atual = null): array
{
    if (!array_key_exists('mail_redirect_to', $input)) return [];
    $endereco = trim((string)$input['mail_redirect_to']);
    if ($endereco !== '' && filter_var($endereco, FILTER_VALIDATE_EMAIL) === false) return ['error' => 'email-redirect-invalid'];

    $ativo = $input['mail_redirect_active'] ?? null;
    if ($ativo === null) return ['MAIL_REDIRECT_TO' => $endereco];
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

function admin_environment_env_format_value($value){
    if (preg_match('/[\s\'"\\\\#$]/', $value)) {
        return '"' . addcslashes($value, "\\\x22\x24\n\r\t\v\f") . '"';
    }

    return $value;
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

// ===== Aba Temas (REQ-430)

/**
 * O que a aba Temas mostra. `ligado` é o estado efetivo: a flag do `.env`, menos o que a configuração do banco desliga
 * (`banco-desliga`). Lê os catálogos sem olhar as flags: dá para escolher o padrão antes de ligar o recurso.
 *
 * @return array `painel`, `acesso` e `site`; em `painel` e `site` também `catalogo`, `padrao` (o que vale: id público; '' = site
 *   sem tema) e `obsoleto` (o configurado que não vale, por estar desativado ou recusado; null = o configurado é o que vale).
 */
function admin_environment_temas_estado(): array
{
    $config = aparencia_config_ler();
    $flag = static fn(string $chave): bool => filter_var($_ENV[$chave] ?? false, FILTER_VALIDATE_BOOLEAN);
    $estado = ['acesso' => ['ligado' => $flag('ACCESS_APPEARANCE_ENABLED'), 'banco-desliga' => false]];
    foreach ([
        'painel' => ['ADMIN_APPEARANCE_ENABLED', 'ativa', 'padrao', 'ADMIN_APPEARANCE_DEFAULT', aparencia_catalogo_ler(), 'original'],
        'site' => ['SITE_THEME_ENABLED', 'ativa_site', 'padrao_site', 'SITE_THEME_DEFAULT', aparencia_site_catalogo_ler(), ''],
    ] as $parte => [$chave, $ativa, $campo, $reserva, $catalogo, $padrao]) {
        $obsoleto = null;
        foreach ([$config[$campo], trim((string)($_ENV[$reserva] ?? ''))] as $candidato) {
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
 * Grava a configuração de temas no banco e depois o `.env`. O banco vem primeiro porque é ele que pode recusar o tema; se o
 * `.env` falhar, o banco volta ao que era, a menos que outra pessoa já tenha gravado outra escolha.
 *
 * @return array ['ok' => bool, 'mensagem' => id da variável, 'detalhe' => motivo dado por quem recusou o tema]
 */
function admin_environment_temas_gravar(array $config, callable $gravarEnv): array
{
    if ($config) {
        $gravacao = aparencia_config_salvar($config);
        if (empty($gravacao['ok'])) {
            $mensagens = ['inexistente' => 'themes-default-invalid', 'recusado' => 'themes-default-refused'];
            return ['ok' => false, 'mensagem' => $mensagens[$gravacao['erro'] ?? ''] ?? 'themes-db-error',
                'detalhe' => ($gravacao['erro'] ?? '') === 'recusado' && is_string($gravacao['detalhe'] ?? null) ? trim($gravacao['detalhe']) : ''];
        }
    }
    if ($gravarEnv()) return ['ok' => true, 'mensagem' => 'save-success', 'detalhe' => ''];
    $desfeito = !$config || aparencia_config_desfazer();
    return ['ok' => false, 'mensagem' => $desfeito ? 'save-error' : 'themes-partial-error', 'detalhe' => ''];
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

    $html = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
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
        'captcha_provider' => $envData['CAPTCHA_PROVIDER'] ?? 'none',
        'turnstile_site_key' => $envData['TURNSTILE_SITE_KEY'] ?? '',
        'turnstile_secret_key' => $envData['TURNSTILE_SECRET_KEY'] ?? '',
        'turnstile_mode' => $envData['TURNSTILE_MODE'] ?? 'managed',
        'usuario_recaptcha_site' => $envData['USUARIO_RECAPTCHA_SITE'] ?? '',
        'usuario_recaptcha_server' => $envData['USUARIO_RECAPTCHA_SERVER'] ?? '',
        'usuario_recaptcha_v2_active' => $envData['USUARIO_RECAPTCHA_V2_ACTIVE'] ?? 'false',
        'usuario_recaptcha_v2_site' => $envData['USUARIO_RECAPTCHA_V2_SITE'] ?? '',
        'usuario_recaptcha_v2_server' => $envData['USUARIO_RECAPTCHA_V2_SERVER'] ?? '',
        'email_active' => $envData['EMAIL_ACTIVE'] ?? 'false',
        'email_host' => $envData['EMAIL_HOST'] ?? '',
        'email_user' => $envData['EMAIL_USER'] ?? '',
        'email_pass' => $envData['EMAIL_PASS'] ?? '',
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
        'paypal_default' => $envData['PAYPAL_DEFAULT'] ?? 'padrao',
        'paypal_client_id' => $envData['PAYPAL_CLIENT_ID'] ?? '',
        'paypal_secret' => $envData['PAYPAL_SECRET'] ?? '',
        'paypal_mode' => $envData['PAYPAL_MODE'] ?? 'sandbox',
        'paypal_webhook_id' => $envData['PAYPAL_WEBHOOK_ID'] ?? '',
        'auth_method_password_active' => $envData['AUTH_METHOD_PASSWORD_ACTIVE'] ?? 'true',
        'auth_method_google_active' => $envData['AUTH_METHOD_GOOGLE_ACTIVE'] ?? 'false',
        'oauth_google_client_id' => $envData['OAUTH_GOOGLE_CLIENT_ID'] ?? '',
        'oauth_google_client_secret' => $envData['OAUTH_GOOGLE_CLIENT_SECRET'] ?? '',
        'auth_method_meta_active' => $envData['AUTH_METHOD_META_ACTIVE'] ?? 'false',
        'oauth_meta_app_id' => $envData['OAUTH_META_APP_ID'] ?? '',
        'oauth_meta_app_secret' => $envData['OAUTH_META_APP_SECRET'] ?? '',
        'auth_method_google_tested' => $envData['AUTH_METHOD_GOOGLE_TESTED'] ?? 'false',
        'auth_method_meta_tested' => $envData['AUTH_METHOD_META_TESTED'] ?? 'false',
        'auth_method_email_active' => $envData['AUTH_METHOD_EMAIL_ACTIVE'] ?? 'false',
        'auth_2fa_required' => $envData['AUTH_2FA_REQUIRED'] ?? 'false',
        'auth_2fa_method_app' => $envData['AUTH_2FA_METHOD_APP'] ?? 'true',
        'auth_2fa_method_email' => $envData['AUTH_2FA_METHOD_EMAIL'] ?? 'true',
        'auth_jwt_rotation_days' => $envData['AUTH_JWT_ROTATION_DAYS'] ?? '30',
        'auth_jwt_grace_hours' => $envData['AUTH_JWT_GRACE_HOURS'] ?? '24',
        'auth_api_allowed_profiles' => $envData['AUTH_API_ALLOWED_PROFILES'] ?? '1',
        'auth_api_method_password_active' => $envData['AUTH_API_METHOD_PASSWORD_ACTIVE'] ?? 'true',
        'auth_api_method_email_active' => $envData['AUTH_API_METHOD_EMAIL_ACTIVE'] ?? 'false',
        'auth_api_2fa_required' => $envData['AUTH_API_2FA_REQUIRED'] ?? 'false',
        'auth_api_2fa_method_app' => $envData['AUTH_API_2FA_METHOD_APP'] ?? 'true',
        'auth_api_2fa_method_email' => $envData['AUTH_API_2FA_METHOD_EMAIL'] ?? 'true',
    ];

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

    $perfisPermitidos = array_filter(array_map('trim', explode(',', (string)$dados['auth_api_allowed_profiles'])));
    $perfis = banco_select(Array(
        'tabela' => 'usuarios_perfis',
        'campos' => Array('id_usuarios_perfis', 'id', 'nome'),
        'extra' => "WHERE status!='D' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND id_usuarios_dono IS NULL ORDER BY nome ASC",
    ));

    $apiProfilesHtml = '';
    // REQ-369 (CA-3): dica e aria-label de cada perfil.
    $dicaPerfil = (string)gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'env-switch-api-profile-tip']);
    if($perfis){
        foreach($perfis as $perfil){
            $perfilId = (string)$perfil['id_usuarios_perfis'];
            $perfilNome = isset($perfil['nome']) && $perfil['nome'] !== '' ? $perfil['nome'] : $perfil['id'];
            $checked = in_array($perfilId, $perfisPermitidos, true) ? ' checked' : '';
            $apiProfilesHtml .= '<label class="c2fc-chave" data-c2f-dica="'.htmlspecialchars($dicaPerfil, ENT_QUOTES, 'UTF-8').'">'
                . '<input type="checkbox" class="auth-api-profile" name="auth_api_allowed_profiles[]" value="'.htmlspecialchars($perfilId, ENT_QUOTES).'" aria-label="'.htmlspecialchars($dicaPerfil.': '.$perfilNome, ENT_QUOTES, 'UTF-8').'"'.$checked.'>'
                . '<span class="c2fc-chave-trilho" aria-hidden="true"></span>'
                . '<span class="c2fc-chave-rotulo">'.htmlspecialchars($perfilNome).' <small class="c2fc-campo-ajuda">#'.htmlspecialchars($perfilId).'</small></span>'
                . '</label>';
        }
    } else {
        $apiProfilesHtml = '<div class="c2fc-nota c2fc-nota-alerta">'
            . htmlspecialchars(gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => 'api-profiles-empty']), ENT_QUOTES, 'UTF-8').'</div>';
    }
    $dados['auth-api-profiles'] = $apiProfilesHtml;

    // ===== req-163: badges dos perfis do Acesso Restrito ao Site.
    //       Os nomes vêm da mesma consulta acima. Id que não existe mais no banco continua na lista
    //       (aparece só como #id): sumir com ele em silêncio mudaria quem entra sem o operador ver.

    $restritoIds = gestor_site_acesso_restrito_perfis((string)$dados['site_restricted_profiles']);
    $perfisPorId = Array();
    if($perfis){
        foreach($perfis as $perfil){
            $perfisPorId[(string)$perfil['id_usuarios_perfis']] = isset($perfil['nome']) && $perfil['nome'] !== '' ? $perfil['nome'] : $perfil['id'];
        }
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
    
    // Site
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-name#', $dados['site_name']);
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
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#crawler-tokens-extra#', htmlspecialchars($dados['crawler_tokens_extra'], ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#crawler-tokens-padrao#', htmlspecialchars(implode(', ', gestor_crawler_tokens_padrao()), ENT_QUOTES, 'UTF-8'));

    // req-163: Acesso Restrito ao Site.
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-access-checked#', $dados['site_restricted_access'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-profiles#', htmlspecialchars($dados['site_restricted_profiles'], ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-profiles-badges#', $dados['site-restricted-profiles-badges']);
    // req-274: estado do passe deste navegador.
    $passe = gestor_site_acesso_restrito_bypass_atual();
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-bypass-state#', $passe ? 'ativo' : 'inativo');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#site-restricted-bypass-status#', htmlspecialchars(admin_environment_bypass_estado_texto($passe), ENT_QUOTES, 'UTF-8'));

    // Usuário / reCAPTCHA
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-active#', $dados['usuario_recaptcha_active']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#captcha-provider#', htmlspecialchars($dados['captcha_provider'], ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#turnstile-site-key#', htmlspecialchars($dados['turnstile_site_key'], ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#turnstile-secret-key#', htmlspecialchars($dados['turnstile_secret_key'], ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#turnstile-mode#', htmlspecialchars($dados['turnstile_mode'], ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-active-checked#', $dados['usuario_recaptcha_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-site#', $dados['usuario_recaptcha_site']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-server#', $dados['usuario_recaptcha_server']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-v2-active-checked#', $dados['usuario_recaptcha_v2_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-v2-site#', $dados['usuario_recaptcha_v2_site']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#usuario-recaptcha-v2-server#', $dados['usuario_recaptcha_v2_server']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#recaptcha-v2-section-class#', $dados['usuario_recaptcha_active'] === 'true' ? '' : 'hidden');

    // Temas
    $_GESTOR['pagina'] = admin_environment_temas_pagina($_GESTOR['pagina'], admin_environment_temas_estado());

    // Email
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-active#', $dados['email_active']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-active-checked#', $dados['email_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-host#', $dados['email_host']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-user#', $dados['email_user']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-pass#', $dados['email_pass']);
    // REQ-355: EMAIL_SECURE em seletor (ssl/tls/none); valor legado aparece como está, sem regravar.
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-secure-options#', admin_environment_email_secure_opcoes_html(admin_environment_email_secure_atual()));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-port#', $dados['email_port']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-from#', $dados['email_from']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-from-name#', $dados['email_from_name']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-reply-to#', $dados['email_reply_to']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#email-reply-to-name#', $dados['email_reply_to_name']);

    // req-304: redirecionamento de teste + estado real (ativo, travado em produção ou desligado).
    gestor_incluir_biblioteca('comunicacao');
    $redirect = comunicacao_redirecionamento_status();
    $redirectEstado = $redirect['ativo'] ? 'email-redirect-state-active' : ($redirect['bloqueado'] ? 'email-redirect-state-blocked' : 'email-redirect-state-off');
    $redirectClasse = $redirect['ativo']
        ? 'c2fc-nota-alerta'
        : ($redirect['bloqueado'] ? 'c2fc-nota-erro' : '');
    // REQ-355 (BL-060): desligado mostra o endereço guardado, para religar sem redigitar.
    $redirectEndereco = (string)$dados['mail_redirect_to'] !== '' ? (string)$dados['mail_redirect_to'] : (string)($envData['MAIL_REDIRECT_TO_PAUSED'] ?? '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-to#', htmlspecialchars($redirectEndereco, ENT_QUOTES, 'UTF-8'));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#mail-redirect-active-checked#', trim((string)$dados['mail_redirect_to']) !== '' ? 'checked' : '');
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

    // PayPal
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#paypal-default-padrao-selected#', $dados['paypal_default'] === 'padrao' ? 'selected' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#paypal-default-gateway-selected#', $dados['paypal_default'] === 'gateway' ? 'selected' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#paypal-mode-sandbox-selected#', $dados['paypal_mode'] === 'sandbox' ? 'selected' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#paypal-mode-live-selected#', $dados['paypal_mode'] === 'live' ? 'selected' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#paypal-client-id#', $dados['paypal_client_id']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#paypal-secret#', $dados['paypal_secret']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#paypal-webhook-id#', $dados['paypal_webhook_id']);

    // Autenticação / Login Social / 2FA / JWT (req-030)
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-password-active-checked#', $dados['auth_method_password_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-google-active-checked#', $dados['auth_method_google_active'] === 'true' ? 'checked' : '');
    // REQ-322: os marcadores do Login Social aparecem mais de uma vez (guia + campo); `modelo_var_troca`
    // só troca a primeira ocorrência e deixava o marcador cru no campo. Aqui tudo vai por `_tudo`.
    $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], admin_environment_oauth_marcadores($dados));
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-meta-active-checked#', $dados['auth_method_meta_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-method-email-active-checked#', $dados['auth_method_email_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-2fa-required-checked#', $dados['auth_2fa_required'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-2fa-method-app-checked#', $dados['auth_2fa_method_app'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-2fa-method-email-checked#', $dados['auth_2fa_method_email'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-jwt-rotation-days#', $dados['auth_jwt_rotation_days']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-jwt-grace-hours#', $dados['auth_jwt_grace_hours']);

    // API
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-api-profiles#', $dados['auth-api-profiles']);
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-api-method-password-active-checked#', $dados['auth_api_method_password_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-api-method-email-active-checked#', $dados['auth_api_method_email_active'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-api-2fa-required-checked#', $dados['auth_api_2fa_required'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-api-2fa-method-app-checked#', $dados['auth_api_2fa_method_app'] === 'true' ? 'checked' : '');
    $_GESTOR['pagina'] = modelo_var_troca($_GESTOR['pagina'], '#auth-api-2fa-method-email-checked#', $dados['auth_api_2fa_method_email'] === 'true' ? 'checked' : '');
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

    $data = [];

    // REQ-355 (BL-068/BL-046/BL-060): indexação, logo e ambiente. Tudo validado antes de gravar.
    $ambienteAtual = 'production';
    if (array_key_exists('app_env', $_POST)) {
        gestor_incluir_biblioteca('comunicacao');
        $ambienteAtual = (string)(comunicacao_redirecionamento_status()['ambiente'] ?? 'production');
    }
    // REQ-430: sem campo da aba Temas no pedido, nada dela é lido nem gravado.
    $temas = array_intersect_key($_POST, array_flip(['admin_appearance_enabled', 'access_appearance_enabled', 'site_theme_enabled', 'theme_admin_default', 'theme_site_default']));
    $temas = $temas ? admin_environment_temas_settings($temas, admin_environment_temas_estado()) : ['env' => [], 'config' => []];
    $extras = [
        isset($temas['error']) ? $temas : $temas['env'],
        admin_environment_noindex_settings($_POST, $_ENV),
        admin_environment_logo_settings($_POST, (string)($_ENV['SITE_LOGO'] ?? '')),
        admin_environment_logo_icone_settings($_POST, (string)($_ENV['SITE_LOGO_ICON'] ?? '')),
        admin_environment_favicon_settings($_POST, (string)($_ENV['SITE_FAVICON'] ?? '')),
        admin_environment_app_env_settings($_POST, $ambienteAtual),
        admin_environment_mail_redirect_settings($_POST, (string)($_ENV['MAIL_REDIRECT_TO_PAUSED'] ?? ''), (string)($_ENV['MAIL_REDIRECT_TO'] ?? '')),
    ];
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

    if (array_key_exists('site_primary_domain', $_POST) || array_key_exists('site_parked_domains', $_POST)) {
        $settings = admin_environment_domain_settings($_POST, gestor_dominios_instalacao());
        if (isset($settings['error'])) {
            $_GESTOR['ajax-json'] = [
                'status' => 'error',
                'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $settings['error']]),
            ];
            return;
        }
        $data += $settings;
    }
    
    // Coletar dados do formulário — Site
    if(isset($_REQUEST['site_name'])) $data['SITE_NAME'] = $_REQUEST['site_name'];
    // Restrito aos tres valores validos: qualquer outra coisa gravada aqui seria lida como
    // `auto` pelo core, e a tela passaria a mostrar um estado que nao corresponde ao efeito.
    if(isset($_REQUEST['html_sanitize']) && in_array($_REQUEST['html_sanitize'], array('auto','on','off'), true))
        $data['HTML_SANITIZE'] = $_REQUEST['html_sanitize'];
    if(isset($_REQUEST['html_sanitize_js']) && in_array($_REQUEST['html_sanitize_js'], array('auto','off'), true))
        $data['HTML_SANITIZE_JS'] = $_REQUEST['html_sanitize_js'];
    if(isset($_REQUEST['crawler_tokens_extra_ativo'])) $data['CRAWLER_TOKENS_EXTRA_ATIVO'] = $_REQUEST['crawler_tokens_extra_ativo'];
    // Normaliza antes de gravar: o operador digita separando por vírgula, ; ou quebra de linha.
    if(isset($_REQUEST['crawler_tokens_extra'])) $data['CRAWLER_TOKENS_EXTRA'] = implode(',', gestor_crawler_tokens_normalizar($_REQUEST['crawler_tokens_extra']));

    // req-163: Acesso Restrito ao Site. Só `true`/`false` e ids inteiros chegam ao .env.
    if(isset($_REQUEST['site_restricted_access']) && in_array($_REQUEST['site_restricted_access'], array('true','false'), true))
        $data['SITE_RESTRICTED_ACCESS'] = $_REQUEST['site_restricted_access'];
    if(isset($_REQUEST['site_restricted_profiles']))
        $data['SITE_RESTRICTED_PROFILES'] = implode(',', gestor_site_acesso_restrito_perfis((string)$_REQUEST['site_restricted_profiles']));

    // Trava contra autobloqueio: ligar a restrição com uma lista que não inclui o perfil de quem está
    // salvando tranca o próprio operador para fora desta tela — e a única saída passaria a ser editar
    // o .env à mão no servidor.
    $restritoAtivo = ($data['SITE_RESTRICTED_ACCESS'] ?? 'false') === 'true';
    $restritoPerfis = gestor_site_acesso_restrito_perfis($data['SITE_RESTRICTED_PROFILES'] ?? '');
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

    // Coletar dados do formulário — Usuário
    if(isset($_REQUEST['captcha_provider']) && in_array($_REQUEST['captcha_provider'], ['none', 'google-recaptcha', 'cloudflare-turnstile'], true)) $data['CAPTCHA_PROVIDER'] = $_REQUEST['captcha_provider'];
    if(isset($_REQUEST['turnstile_site_key'])) $data['TURNSTILE_SITE_KEY'] = $_REQUEST['turnstile_site_key'];
    if(isset($_REQUEST['turnstile_secret_key'])) $data['TURNSTILE_SECRET_KEY'] = $_REQUEST['turnstile_secret_key'];
    if(isset($_REQUEST['turnstile_mode']) && in_array($_REQUEST['turnstile_mode'], ['managed', 'non-interactive', 'invisible'], true)) $data['TURNSTILE_MODE'] = $_REQUEST['turnstile_mode'];
    if(isset($_REQUEST['usuario_recaptcha_active'])) $data['USUARIO_RECAPTCHA_ACTIVE'] = $_REQUEST['usuario_recaptcha_active'];
    if(isset($_REQUEST['usuario_recaptcha_site'])) $data['USUARIO_RECAPTCHA_SITE'] = $_REQUEST['usuario_recaptcha_site'];
    if(isset($_REQUEST['usuario_recaptcha_server'])) $data['USUARIO_RECAPTCHA_SERVER'] = $_REQUEST['usuario_recaptcha_server'];
    if(isset($_REQUEST['usuario_recaptcha_v2_active'])) $data['USUARIO_RECAPTCHA_V2_ACTIVE'] = $_REQUEST['usuario_recaptcha_v2_active'];
    if(isset($_REQUEST['usuario_recaptcha_v2_site'])) $data['USUARIO_RECAPTCHA_V2_SITE'] = $_REQUEST['usuario_recaptcha_v2_site'];
    if(isset($_REQUEST['usuario_recaptcha_v2_server'])) $data['USUARIO_RECAPTCHA_V2_SERVER'] = $_REQUEST['usuario_recaptcha_v2_server'];

    // Coletar dados do formulário — Email
    if(isset($_REQUEST['email_active'])) $data['EMAIL_ACTIVE'] = $_REQUEST['email_active'];
    if(isset($_REQUEST['email_host'])) $data['EMAIL_HOST'] = $_REQUEST['email_host'];
    if(isset($_REQUEST['email_user'])) $data['EMAIL_USER'] = $_REQUEST['email_user'];
    if(isset($_REQUEST['email_pass'])) $data['EMAIL_PASS'] = $_REQUEST['email_pass'];
    // REQ-355 (BL-020): só ssl/tls/none, ou o valor legado atual sem mudança (não é regravado).
    $emailSecure = admin_environment_email_secure_settings($_POST, admin_environment_email_secure_atual());
    if (isset($emailSecure['error'])) {
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'code' => $emailSecure['error'],
            'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $emailSecure['error']]),
        ];
        return;
    }
    $data += $emailSecure;
    if(isset($_REQUEST['email_port'])) $data['EMAIL_PORT'] = $_REQUEST['email_port'];
    if(isset($_REQUEST['email_from'])) $data['EMAIL_FROM'] = $_REQUEST['email_from'];
    if(isset($_REQUEST['email_from_name'])) $data['EMAIL_FROM_NAME'] = $_REQUEST['email_from_name'];
    if(isset($_REQUEST['email_reply_to'])) $data['EMAIL_REPLY_TO'] = $_REQUEST['email_reply_to'];
    if(isset($_REQUEST['email_reply_to_name'])) $data['EMAIL_REPLY_TO_NAME'] = $_REQUEST['email_reply_to_name'];
    // req-304: vazio desliga; qualquer outro valor precisa ser um e-mail válido. Desde a REQ-355
    // (BL-060) a regra vive em admin_environment_mail_redirect_settings(), aplicada acima.

    // Coletar dados do formulário — Linguagem
    if (array_key_exists('languages', $_POST) || array_key_exists('language_default', $_POST)) {
        $active = $_GESTOR['languages'];
        $settings = admin_environment_language_settings(
            $_POST,
            $active,
            $_GESTOR['linguagem-padrao'],
            admin_environment_language_catalog($_GESTOR['ROOT_PATH'], $active)
        );
        if (isset($settings['error'])) {
            $_GESTOR['ajax-json'] = [
                'status' => 'error',
                'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $settings['error']]),
            ];
            return;
        }
        $data += $settings;
    }
    foreach (['language_widget_active', 'language_auto_detect'] as $flag) {
        if (in_array($_POST[$flag] ?? null, ['true', 'false'], true)) {
            $data[strtoupper($flag)] = $_POST[$flag];
        }
    }

    // Coletar dados do formulário — PayPal
    if(isset($_REQUEST['paypal_default'])) $data['PAYPAL_DEFAULT'] = $_REQUEST['paypal_default'];
    if(isset($_REQUEST['paypal_client_id'])) $data['PAYPAL_CLIENT_ID'] = $_REQUEST['paypal_client_id'];
    if(isset($_REQUEST['paypal_secret'])) $data['PAYPAL_SECRET'] = $_REQUEST['paypal_secret'];
    if(isset($_REQUEST['paypal_mode'])) $data['PAYPAL_MODE'] = $_REQUEST['paypal_mode'];
    if(isset($_REQUEST['paypal_webhook_id'])) $data['PAYPAL_WEBHOOK_ID'] = $_REQUEST['paypal_webhook_id'];

    // Coletar dados do formulário — Autenticação / Login Social / 2FA / JWT (req-030)
    if(isset($_REQUEST['auth_method_password_active'])) $data['AUTH_METHOD_PASSWORD_ACTIVE'] = $_REQUEST['auth_method_password_active'];
    if(isset($_REQUEST['auth_method_google_active'])) $data['AUTH_METHOD_GOOGLE_ACTIVE'] = $_REQUEST['auth_method_google_active'];
    if(isset($_REQUEST['oauth_google_client_id'])) $data['OAUTH_GOOGLE_CLIENT_ID'] = $_REQUEST['oauth_google_client_id'];
    if(isset($_REQUEST['oauth_google_client_secret'])) $data['OAUTH_GOOGLE_CLIENT_SECRET'] = $_REQUEST['oauth_google_client_secret'];
    if(isset($_REQUEST['auth_method_meta_active'])) $data['AUTH_METHOD_META_ACTIVE'] = $_REQUEST['auth_method_meta_active'];
    if(isset($_REQUEST['oauth_meta_app_id'])) $data['OAUTH_META_APP_ID'] = $_REQUEST['oauth_meta_app_id'];
    if(isset($_REQUEST['oauth_meta_app_secret'])) $data['OAUTH_META_APP_SECRET'] = $_REQUEST['oauth_meta_app_secret'];
    if(isset($_REQUEST['auth_method_email_active'])) $data['AUTH_METHOD_EMAIL_ACTIVE'] = $_REQUEST['auth_method_email_active'];
    if(isset($_REQUEST['auth_2fa_required'])) $data['AUTH_2FA_REQUIRED'] = $_REQUEST['auth_2fa_required'];
    if(isset($_REQUEST['auth_2fa_method_app'])) $data['AUTH_2FA_METHOD_APP'] = $_REQUEST['auth_2fa_method_app'];
    if(isset($_REQUEST['auth_2fa_method_email'])) $data['AUTH_2FA_METHOD_EMAIL'] = $_REQUEST['auth_2fa_method_email'];
    if(isset($_REQUEST['auth_jwt_rotation_days'])) $data['AUTH_JWT_ROTATION_DAYS'] = $_REQUEST['auth_jwt_rotation_days'];
    if(isset($_REQUEST['auth_jwt_grace_hours'])) $data['AUTH_JWT_GRACE_HOURS'] = $_REQUEST['auth_jwt_grace_hours'];

    // Coletar dados do formulÃ¡rio â€” API (req-033)
    if(isset($_REQUEST['auth_api_allowed_profiles'])) $data['AUTH_API_ALLOWED_PROFILES'] = preg_replace('/[^0-9,]/', '', (string)$_REQUEST['auth_api_allowed_profiles']);
    if(isset($_REQUEST['auth_api_method_password_active'])) $data['AUTH_API_METHOD_PASSWORD_ACTIVE'] = $_REQUEST['auth_api_method_password_active'];
    if(isset($_REQUEST['auth_api_method_email_active'])) $data['AUTH_API_METHOD_EMAIL_ACTIVE'] = $_REQUEST['auth_api_method_email_active'];
    if(isset($_REQUEST['auth_api_2fa_required'])) $data['AUTH_API_2FA_REQUIRED'] = $_REQUEST['auth_api_2fa_required'];
    if(isset($_REQUEST['auth_api_2fa_method_app'])) $data['AUTH_API_2FA_METHOD_APP'] = $_REQUEST['auth_api_2fa_method_app'];
    if(isset($_REQUEST['auth_api_2fa_method_email'])) $data['AUTH_API_2FA_METHOD_EMAIL'] = $_REQUEST['auth_api_2fa_method_email'];

    // REQ-322: provedor desligado ou com credencial trocada precisa passar de novo no teste.
    $data = admin_environment_oauth_teste_reset($data, $_ENV);

    // Salvar no banco (temas) e no .env
    $gravacao = admin_environment_temas_gravar($temas['config'], static fn(): bool => admin_environment_env_write($data));
    $success = $gravacao['ok'];
    
    $_GESTOR['ajax-json'] = [
        'status' => $success ? 'success' : 'error',
        'message' => trim(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $gravacao['mensagem'])).' '.$gravacao['detalhe']),
    ];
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
    $clientId = trim((string)($_POST['client_id'] ?? ''));
    $secret = trim((string)($_POST['client_secret'] ?? ''));
    $resultado = oauth_testar_credenciais($provider, $clientId, $secret);

    if(!$resultado['ok']){
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'code' => $resultado['code'],
            'message' => $variavel('oauth-test-' . $resultado['code']),
        ];
        return;
    }

    $gravado = admin_environment_env_write([
        $campos[$provider][0] => $clientId,
        $campos[$provider][1] => $secret,
        'AUTH_METHOD_' . strtoupper($provider) . '_TESTED' => 'true',
    ]);

    $_GESTOR['ajax-json'] = [
        'status' => $gravado ? 'success' : 'error',
        'code' => $gravado ? 'ok' : 'save',
        'message' => $variavel($gravado ? 'oauth-test-ok' : 'save-error'),
        'label' => $variavel('oauth-test-status-ok'),
    ];
}

function admin_environment_ajax_testar_turnstile(){
    global $_GESTOR;
    gestor_incluir_biblioteca('seguranca');
    $token = $_REQUEST['turnstile_token'] ?? '';
    $secret = $_REQUEST['turnstile_secret_key'] ?? '';
    $result = gestor_captcha_validar(is_string($token) ? $token : '', [
        'provider' => 'cloudflare-turnstile',
        'secret' => is_string($secret) ? $secret : '',
    ]);
    $_GESTOR['ajax-json'] = [
        'status' => $result ? 'success' : 'error',
        'message' => gestor_variaveis(['modulo' => $_GESTOR['modulo-id'], 'id' => $result ? 'turnstile-test-success' : 'turnstile-test-failed']),
    ];
}

function admin_environment_ajax_testar_recaptcha(){
    global $_GESTOR;
    
    $token = $_REQUEST['recaptcha_token'] ?? '';
    $serverKey = $_REQUEST['server_key'] ?? '';
    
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
    
    $token = $_REQUEST['recaptcha_token'] ?? '';
    $serverKey = $_REQUEST['server_key'] ?? '';
    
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
    
    $config = [
        'EMAIL_TESTS' => true,
        'EMAIL_DEBUG' => $_REQUEST['email_debug'] ? ($_REQUEST['email_debug'] === 'true'? true : false) : false,
        'EMAIL_HOST' => $_REQUEST['email_host'] ?? '',
        'EMAIL_USER' => $_REQUEST['email_user'] ?? '',
        'EMAIL_PASS' => $_REQUEST['email_pass'] ?? '',
        // REQ-355 (BL-020): o modo vai como texto (ssl/tls/none ou legado); comunicacao.php resolve.
        'EMAIL_SECURE' => is_string($_POST['email_secure'] ?? null) ? trim($_POST['email_secure']) : '',
        'EMAIL_PORT' => $_REQUEST['email_port'] ?? '587',
        'EMAIL_FROM' => $_REQUEST['email_from'] ?? '',
        'EMAIL_FROM_NAME' => $_REQUEST['email_from_name'] ?? '',
        'EMAIL_REPLY_TO' => $_REQUEST['email_reply_to'] ?? '',
        'EMAIL_REPLY_TO_NAME' => $_REQUEST['email_reply_to_name'] ?? ''
    ];

    if($config['EMAIL_DEBUG']) {
        ob_start();
    }
    
    $success = admin_environment_test_email($config);
    
    if($config['EMAIL_DEBUG']) {
        $debugMsgs = ob_get_clean();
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

function admin_environment_ajax_testar_paypal(){
    global $_GESTOR;
    global $_CONFIG;
    
    $client_id = $_REQUEST['paypal_client_id'] ?? '';
    $secret = $_REQUEST['paypal_secret'] ?? '';
    $mode = $_REQUEST['paypal_mode'] ?? 'sandbox';
    
    if (empty($client_id) || empty($secret)) {
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'paypal-test-missing-fields'))
        ];
        return;
    }
    
    // Incluir biblioteca PayPal
    gestor_incluir_biblioteca('paypal');
    
    // Configurar $_CONFIG temporariamente com as credenciais do formulário
    $_CONFIG['paypal'] = Array(
        'default' => 'padrao',
        'mode' => $mode,
        'webhook_id' => $_REQUEST['paypal_webhook_id'] ?? '',
        $mode => Array(
            'client_id' => $client_id,
            'client_secret' => $secret,
        ),
    );
    
    // Forçar nova autenticação (ignorar cache)
    $token = paypal_autenticar(Array('force_refresh' => true));
    
    if ($token && !empty($token['access_token'])) {
        $_GESTOR['ajax-json'] = [
            'status' => 'success',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'paypal-test-success'))
        ];
    } else {
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'paypal-test-error'))
        ];
    }
}

function admin_environment_ajax_rotacionar_jwt(){
    global $_GESTOR;

    gestor_incluir_biblioteca('jwt');

    try {
        $nova = jwt_rotate_keys();

        $_GESTOR['ajax-json'] = [
            'status' => 'success',
            'key_id' => $nova['key_id'] ?? '',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'jwt-rotate-success')),
        ];
    } catch (Exception $e){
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

function admin_environment_ajax_navegador_autorizar(){
    global $_GESTOR;
    global $_CONFIG;

    $passe = gestor_site_acesso_restrito_bypass_gerar((int)($_CONFIG['site-restricted-bypass-days'] ?? 30));

    if(!$passe){
        $_GESTOR['ajax-json'] = [
            'status' => 'error',
            'message' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'site-restricted-bypass-no-secret')),
        ];
        return;
    }

    admin_environment_bypass_cookie($passe['token'], $passe['expira']);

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

    $salt = bin2hex(random_bytes(16));

    if(!admin_environment_env_write(['SITE_RESTRICTED_BYPASS_SALT' => $salt])){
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
 * que usam credenciais contra serviços externos (e-mail, PayPal, captcha, OAuth) só valem em POST,
 * onde o Core valida o CSRF. O painel (`admin-environment.js`) já usa POST em todas. Função PURA.
 *
 * @param string $opcao Valor de `ajax-opcao`.
 * @param string $metodo Método HTTP.
 * @return bool true quando a requisição deve ser recusada com 405.
 */
function admin_environment_ajax_metodo_recusado($opcao, $metodo){
    $mutacoes = [
        'salvar', 'testar-recaptcha', 'testar-turnstile', 'testar-recaptcha-v2', 'testar-email',
        'testar-paypal', 'testar-oauth', 'rotacionar-jwt', 'navegador-autorizar', 'navegador-revogar',
        'navegador-revogar-todos',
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
            case 'testar-paypal': admin_environment_ajax_testar_paypal(); break;
            case 'testar-oauth': admin_environment_ajax_testar_oauth(); break;
            case 'rotacionar-jwt': admin_environment_ajax_rotacionar_jwt(); break;
            case 'navegador-autorizar': admin_environment_ajax_navegador_autorizar(); break;
            case 'navegador-revogar': admin_environment_ajax_navegador_revogar(); break;
            case 'navegador-revogar-todos': admin_environment_ajax_navegador_revogar_todos(); break;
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

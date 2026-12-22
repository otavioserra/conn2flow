<?php
declare(strict_types=1);

/** An isolated, disposable Gestor installation for one browser. */
const DEMO_SNAPSHOT_MAX_BYTES = 64 * 1024 * 1024;
const DEMO_SNAPSHOT_MAX_GZIP = 16 * 1024 * 1024;
const DEMO_OUTBOX_SCHEMA = 'CREATE TABLE demo_outbox (id INTEGER PRIMARY KEY, payload TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)';

function demo_wasm_ativo(): bool
{
    return defined('C2F_DEMO_WASM') && C2F_DEMO_WASM === true && ($_ENV['DEMO_MODE'] ?? '') === 'wasm';
}

function demo_ativo(): bool
{
    return ($_ENV['DEMO_MODE'] ?? '') === 'ephemeral' || demo_wasm_ativo();
}

function demo_responder(int $status): never
{
    http_response_code($status);
    header('Cache-Control: no-store');
    exit;
}

function demo_caminho_contido(string $path, string $root): bool
{
    $path = rtrim(str_replace('\\', '/', $path), '/');
    $root = rtrim(str_replace('\\', '/', $root), '/');
    if (DIRECTORY_SEPARATOR === '\\') {
        $path = strtolower($path);
        $root = strtolower($root);
    }
    return $root !== '' && ($path === $root || str_starts_with($path, $root . '/'));
}

function demo_diretorio(string $path): string
{
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('DEMO_STORAGE_UNAVAILABLE');
    }
    return realpath($path) ?: throw new RuntimeException('DEMO_STORAGE_UNAVAILABLE');
}

function demo_id_valido(mixed $id): bool
{
    return is_string($id) && preg_match('/\A[a-f0-9]{64}\z/D', $id) === 1;
}

/** Fixed buckets avoid an unbounded number of lock files and keep replacement safe on Windows. */
function demo_travar(string $storage, string $bucket, bool $wait = true)
{
    $lock = fopen($storage . '/lock-' . $bucket, 'c');
    if ($lock === false) throw new RuntimeException('DEMO_LOCK_UNAVAILABLE');
    if (!flock($lock, LOCK_EX | ($wait ? 0 : LOCK_NB))) {
        fclose($lock);
        return null;
    }
    return $lock;
}

function demo_remover_arquivos(string $path): void
{
    if (!is_dir($path) || is_link($path)) {
        if (is_file($path) || is_link($path)) unlink($path);
        return;
    }
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $item) {
        demo_remover_arquivos($item->getPathname());
    }
    rmdir($path);
}

function demo_encerrar_base(string $base): void
{
    foreach (['.sqlite', '.sqlite-wal', '.sqlite-shm', '.sqlite-journal', '.ready', '.uploads', '.logs',
        '.candidate', '.candidate-journal', '.candidate-shm', '.candidate-wal'] as $suffix) {
        demo_remover_arquivos($base . $suffix);
    }
}

function demo_coletar(string $storage, int $cutoff, string $ownBucket): void
{
    $gc = demo_travar($storage, 'gc', false);
    if (!$gc) return;
    try {
        $marker = $storage . '/gc';
        if (is_file($marker) && filemtime($marker) > time() - 60) return;
        touch($marker);
        foreach (new FilesystemIterator($storage, FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!preg_match('/\A([a-f0-9]{64})\.(sqlite(?:-wal|-shm|-journal)?|ready|uploads|logs|candidate)\z/D',
                $entry->getFilename(), $match)) continue;
            // The iterator can still report a sidecar removed with its database in this scan.
            $mtime = @filemtime($entry->getPathname());
            if ($mtime === false || $mtime > $cutoff) continue;
            $bucket = substr($match[1], 0, 2);
            if ($bucket === $ownBucket || !($lock = demo_travar($storage, $bucket, false))) continue;
            try {
                $base = $storage . '/' . $match[1];
                clearstatcache(true, $base . '.sqlite');
                if (!is_file($base . '.sqlite') || filemtime($base . '.sqlite') <= $cutoff) {
                    demo_encerrar_base($base);
                }
            } finally {
                fclose($lock);
            }
        }
    } finally {
        fclose($gc);
    }
}

/** Rejects executable or active uploads and archives before a module sees them. */
function demo_upload_permitido(mixed $name): bool
{
    if (is_array($name)) {
        foreach ($name as $item) {
            if (!demo_upload_permitido($item)) return false;
        }
        return true;
    }
    if ($name === '') return true;
    return is_string($name) && preg_match('/\A[^.\\\\\/:]+\.(?:jpe?g|png|gif|webp|avif|pdf)\z/iD', $name) === 1;
}

function demo_modulo_permitido(string $module, mixed $plugin): bool
{
    if (demo_wasm_ativo()) {
        return empty($plugin) && ($module === '' || $module === 'global'
            || (preg_match('/\A[a-z0-9-]+\z/D', $module)
                && is_file(__DIR__ . '/../modulos/' . $module . '/' . $module . '.json')));
    }
    return empty($plugin) && in_array($module, [
        '', 'global', 'dashboard', 'dashboard-pages', 'admin-paginas', 'admin-layouts', 'admin-componentes',
        'admin-arquivos', 'admin-environment', 'admin-categorias', 'variables', 'menus', 'pages-index',
        'publisher', 'publisher-pages', 'publisher-index', 'publisher-highlights', 'forms',
        'forms-search', 'forms-submissions', 'galleries', 'contatos', 'cookie-consent',
    ], true);
}

function demo_preparar_requisicao(bool $static): void
{
    global $_GESTOR, $_BANCO, $_CONFIG;

    $config = $_CONFIG['demo'];
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $route = $_GESTOR['caminho'][0] ?? '';
    $api = $route === '_api' && ($_GESTOR['caminho'][1] ?? '') === 'demo';
    if (!$static) {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        if (($route === '_api' && !$api) || str_starts_with($route, '_distributed')
            || $route === '_gateways' || isset($_REQUEST['hotfix'])) demo_responder(403);
        foreach ($_FILES as $file) {
            if (!demo_upload_permitido($file['name'] ?? null)) demo_responder(403);
        }
    }

    if (demo_wasm_ativo()) {
        $base = '/demo/visitor';
        $_GESTOR['demo-base'] = $base;
        $_GESTOR['demo-seed'] = $config['seed'];
        $_GESTOR['demo-geracao'] = hash('sha256', 'conn2flow-wasm');
        $_GESTOR['contents-path'] = demo_diretorio($base . '.uploads') . '/';
        $_GESTOR['logs-path'] = '/tmp/';
        $_BANCO = ['tipo' => 'sqlite', 'nome' => $base . '.sqlite', 'arquivo' => $base . '.sqlite'];
        return;
    }

    // In a static request without a session, serve immutable Core assets only.
    $id = $_COOKIE['demo_session_id'] ?? null;
    $_GESTOR['contents-path'] = '';
    if ($static && !demo_id_valido($id)) return;

    $storage = $config['storage'] !== '' ? $config['storage']
        : sys_get_temp_dir() . '/conn2flow-demo-' . substr(hash('sha256', $_GESTOR['AUTH_PATH_SERVER']), 0, 24);
    $storage = demo_diretorio($storage);
    $seed = realpath($config['seed']);
    if ($seed === false || !is_file($seed) || demo_caminho_contido($seed, $storage)
        || demo_caminho_contido($storage, $_GESTOR['public-path'] ?? '')) {
        throw new RuntimeException('DEMO_PATHS_INVALID');
    }

    $cutoff = time() - $config['ttl'];
    $lock = null;
    $base = '';
    if (demo_id_valido($id)) {
        $bucket = substr($id, 0, 2);
        $lock = demo_travar($storage, $bucket);
        $candidate = $storage . '/' . $id;
        clearstatcache(true, $candidate . '.sqlite');
        if (is_file($candidate . '.sqlite') && filemtime($candidate . '.sqlite') > $cutoff) {
            $base = $candidate;
        }
    }
    if ($base === '') {
        if ($lock) fclose($lock);
        if ($static) return;
        if ($api || !in_array($method, ['GET', 'HEAD'], true) || isset($_REQUEST['ajax'])) demo_responder(409);
        $id = bin2hex(random_bytes(32));
        $bucket = substr($id, 0, 2);
        $lock = demo_travar($storage, $bucket);
        $base = $storage . '/' . $id;
        if (!copy($seed, $base . '.sqlite')) throw new RuntimeException('DEMO_CLONE_FAILED');
        chmod($base . '.sqlite', 0600);
        setcookie('demo_session_id', $id, [
            'path' => $_GESTOR['url-raiz-sem-lang'], 'secure' => gestor_cookie_is_secure(),
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        $_GESTOR['demo-nova-sessao'] = true;
    }

    // Keep the lock until PHP has closed its SQLite connection.
    $_GESTOR['demo-lock'] = $lock;
    $_GESTOR['demo-base'] = $base;
    $_GESTOR['demo-seed'] = $seed;
    $_GESTOR['demo-geracao'] = hash('sha256', $id);
    $_GESTOR['contents-path'] = demo_diretorio($base . '.uploads') . '/';
    if ($static) return;
    $_GESTOR['logs-path'] = demo_diretorio($base . '.logs') . '/';

    touch($base . '.sqlite');
    if (!empty($_GESTOR['demo-nova-sessao']) || random_int(1, 20) === 1) demo_coletar($storage, $cutoff, $bucket);
    $_BANCO = ['tipo' => 'sqlite', 'nome' => $base . '.sqlite', 'arquivo' => $base . '.sqlite'];
}

function demo_autenticar(): void
{
    global $_GESTOR;

    if (empty($_GESTOR['demo-nova-sessao']) && gestor_permissao_token() && (int)($_GESTOR['usuario-id'] ?? 0) === 1) return;
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) demo_responder(403);
    if (!is_readable($_GESTOR['openssl-path'] . 'publica.key') || !is_readable($_GESTOR['openssl-path'] . 'privada.key')) {
        demo_responder(503);
    }
    gestor_incluir_biblioteca('demo-sqlite');
    if (!demo_sqlite_login()) demo_responder(503);
    $destination = demo_wasm_ativo() ? ($_SERVER['REQUEST_URI'] ?? '') : '';
    if (!str_starts_with($destination, '/') || str_starts_with($destination, '//')
        || preg_match('/[\x00-\x20\\\\]/', $destination) || $destination === '/') {
        $destination = $_GESTOR['url-raiz'] . 'dashboard/';
    }
    header('Location: ' . $destination, true, 303);
    exit;
}

function demo_toolbar(): void
{
    global $_GESTOR, $_CONFIG;
    if (!isset($_GESTOR['pagina']) || stripos($_GESTOR['pagina'], '<body') === false
        || isset($_REQUEST['c2f-device-preview'])) return;

    $version = gestor_modulo_asset_version($_GESTOR['modulo#dashboard'] ?? 'dashboard');
    gestor_pagina_javascript_incluir(['tipo' => 'demo-toolbar', 'modulo_id' => 'dashboard', 'asset_version' => $version]);
    if (!empty($_GESTOR['paginaIframe']) || ($_GESTOR['opcao'] ?? '') === 'dashboard-site-toolbar') return;

    $component = gestor_componente(['id' => 'demo-toolbar', 'modulo' => 'dashboard', 'return_css' => true]);
    if (empty($component['html'])) return;
    $escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = static fn(string $id): string => $escape(gestor_variaveis(['id' => 'demo-' . $id, 'modulo' => 'dashboard']));
    $root = $_GESTOR['url-raiz'];
    $admin = str_starts_with((string)($_GESTOR['layout#id'] ?? ''), 'layout-administrativo')
        || ($_GESTOR['modulo-id'] ?? '') === 'dashboard';
    $action = $_CONFIG['demo']['action-url'];
    $extra = $action === '' ? [] : [['url' => $action, 'label' => html_entity_decode($text('action'), ENT_QUOTES, 'UTF-8')]];
    $actions = hook_apply_filters('demo', 'toolbar.actions', $extra);
    $links = '';
    foreach (is_array($actions) ? $actions : [] as $item) {
        if (!is_array($item) || !is_string($item['url'] ?? null) || !is_string($item['label'] ?? null)) continue;
        $url = $item['url'];
        if (!preg_match('~\A(?:/(?!/)|https://[^/]+)~i', $url) || preg_match('/[\x00-\x20\\\\]/', $url)) continue;
        $links .= '<a href="'.$escape($url).'">'.$escape($item['label']).'</a>';
    }
    $document = '<!doctype html><html lang="'.$escape($_GESTOR['linguagem-codigo']).'"><head>'
        .'<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        .'<base target="_parent"><style>'.($component['css'] ?? '').'</style></head><body>'
        .strtr($component['html'], [
            '#label#' => $text('label'), '#switch-label#' => $text($admin ? 'view-site' : 'dashboard'),
            '#switch-url#' => $escape($root . ($admin ? '' : 'dashboard/')),
            '#reset#' => $text('reset'), '#export#' => $text('export'),
            '#logo#' => $escape($_GESTOR['url-raiz-sem-lang'] . 'images/logo-principal.png'), '#actions#' => $links,
        ]).'</body></html>';
    // `color-scheme: light` como o documento da barra: sem isso, página escura ganha fundo branco no iframe (REQ-400).
    $iframe = '<iframe id="c2f-demo-toolbar" title="'.$text('label').'" srcdoc="'.$escape($document).'" '
        .'sandbox="allow-same-origin allow-top-navigation-by-user-activation" '
        .'style="position:fixed;top:0;left:0;width:100%;height:44px;border:0;z-index:2147483001;color-scheme:light;" '
        .'data-api="'.$escape($_GESTOR['url-raiz-sem-lang'].'_api/demo/').'" data-token="'.$escape(gestor_csrf_token()).'" '
        .'data-generation="'.$escape($_GESTOR['demo-geracao']).'" data-fresh="'.(demo_wasm_ativo() || is_file($_GESTOR['demo-base'].'.ready') ? '0' : '1').'" '
        .(demo_wasm_ativo() ? 'data-storage="wasm" ' : '')
        .'data-saved="'.$text('saved').'" data-saving="'.$text('saving').'" data-error="'.$text('error').'" '
        .'data-confirm="'.$text('confirm').'"></iframe>';
    require_once __DIR__ . '/demo-pacote.php';
    $dialogo = demo_pacote_dialogo('export', '');
    $_GESTOR['pagina'] = preg_replace_callback('/<body\b[^>]*>/i', static fn(array $match): string => $match[0].$iframe.$dialogo,
        $_GESTOR['pagina'], 1);
    gestor_pagina_javascript_incluir(['tipo' => 'toolbar', 'modulo_id' => 'dashboard', 'asset_version' => $version]);
}

/** The configured instance is never a transport for third-party messages in ephemeral mode. */
function demo_registrar_email(array $payload): bool
{
    global $_GESTOR, $_BANCO;
    if (empty($_GESTOR['demo-base']) || ($_BANCO['tipo'] ?? null) !== 'sqlite'
        || ($_BANCO['arquivo'] ?? null) !== $_GESTOR['demo-base'] . '.sqlite') return false;

    banco_conectar();
    $pdo = $_BANCO['conexao'];
    $pdo->exec(str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', DEMO_OUTBOX_SCHEMA));
    return $pdo->prepare('INSERT INTO demo_outbox (payload) VALUES (?)')->execute([
        json_encode(comunicacao_mascarar_segredos($payload), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
    ]);
}

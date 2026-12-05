<?php
declare(strict_types=1);

/** Serves only public output from demo:build-wasm on a dedicated Demo origin. */
function demo_wasm_host(string $directory): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        demo_responder(405);
    }
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path)) demo_responder(400);
    $name = ltrim($path, '/');
    if ($name === '' || $name === 'dashboard/') $name = 'index.html';
    $mime = match ($name) {
        'index.html' => 'text/html; charset=UTF-8',
        'demo-service-worker.js', 'demo-boot.js' => 'text/javascript; charset=UTF-8',
        'manifest.json' => 'application/json',
        'PHP-WASM-LICENSE' => 'text/plain; charset=UTF-8',
        default => null,
    };
    $immutable = false;
    if ($mime === null && preg_match('/\A[a-z0-9-]+-[a-f0-9]{64}\.(pack|wasm)\z/D', $name, $matches)) {
        $mime = $matches[1] === 'wasm' ? 'application/wasm' : 'application/octet-stream';
        $immutable = true;
    }
    if ($mime === null) demo_responder(404);

    $root = realpath($directory);
    $file = $root !== false ? realpath($root . DIRECTORY_SEPARATOR . $name) : false;
    if ($file === false || dirname($file) !== $root || !is_file($file)) demo_responder(404);

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($file));
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: ' . ($immutable ? 'public, max-age=31536000, immutable'
        : ($name === 'manifest.json' ? 'public, max-age=60' : 'no-cache')));
    if ($immutable || $name === 'manifest.json') header('Access-Control-Allow-Origin: *');
    if ($method === 'GET') readfile($file);
    exit;
}

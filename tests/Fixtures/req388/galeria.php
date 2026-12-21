<?php
declare(strict_types=1);

/**
 * REQ-388: galeria técnica da UI 3.0. Só desenvolvimento local; nada aqui vai no pacote do produto.
 *
 *   php -S localhost:8388 tests/Fixtures/req388/galeria.php      e abra http://localhost:8388/
 *
 * Sem banco, sessão ou gravação. Guia: ai-workspace/<idioma>/docs/guides/ui-themes.md
 */
if (PHP_SAPI !== 'cli-server') exit("Use: php -S localhost:8388 tests/Fixtures/req388/galeria.php\n");
header('Cache-Control: no-store');
header('X-C2F-Galeria: ' . getenv('C2F_GALERIA_SINAL')); // o teste confere que fala com o servidor que ele subiu
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true)) { http_response_code(403); exit; }
// A galeria só lê: qualquer tentativa de gravação que escape do navegador termina aqui.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); exit; }
require __DIR__ . '/amostra.php';
ini_set('display_errors', '0');
set_error_handler(fn($nivel, $texto, $origem, $linha) => throw new ErrorException($texto, 0, $nivel, $origem, $linha));

$caminho = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$idioma = in_array($_GET['idioma'] ?? '', GALERIA_IDIOMAS, true) ? $_GET['idioma'] : GALERIA_IDIOMAS[0];
$arquivo = function (string $base, string $nome): void {
    $base = (string)realpath($base);
    $real = realpath("$base/$nome");
    if ($real === false || !is_file($real) || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) { http_response_code(404); return; }
    $tipos = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'webmanifest' => 'application/json'];
    header('Content-Type: ' . ($tipos[pathinfo($real, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($real);
};

try {
    if (preg_match('~^/_galeria/(galeria\.css|galeria\.js|amostra\.js)$~D', $caminho, $m)) $arquivo(__DIR__, $m[1]);
    elseif ($caminho === '/_galeria/tailwind.css') {
        $css = galeria_tailwind();
        header('Content-Type: text/css');
        echo $css;
    } elseif ($caminho === '/_galeria/amostra') {
        galeria_iniciar($idioma);
        $html = galeria_amostra((string)($_GET['tema'] ?? 'original'));
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
    } elseif ($caminho === '/') {
        galeria_iniciar($idioma);
        header('Content-Type: text/html; charset=utf-8');
        require __DIR__ . '/hospedeira.php';
    } else $arquivo(GALERIA_RAIZ . '/gestor/assets', $caminho);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><h1 id="galeria-erro">' . htmlspecialchars($e->getMessage()) . '</h1><p>' . htmlspecialchars(basename($e->getFile()) . ':' . $e->getLine()) . '</p>';
    error_log('GALERIA: ' . $e->getMessage());
}

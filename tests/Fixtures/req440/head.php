<?php
declare(strict_types=1);

/**
 * REQ-440: CSS que o Gestor põe no <head> para uma sequência de folhas, no modo legado e no consolidado, com as funções reais.
 *
 *   php head.php <pasta temporária> < {"bundle": css, "folhas": [{"papel": "...", "css": css, "coberta": bool}]}
 *
 * `papel` é um `css_precompiled_role` ou `compiled`. Responde {"legado": html, "consolidado": html}, com o <link> embutido.
 */
if (PHP_SAPI !== 'cli') exit(1);
$raiz = str_replace('\\', '/', (string)realpath($argv[1]));
if (!str_contains($raiz, '/c2f-req440-')) throw new RuntimeException('Só grava em pasta temporária do teste.');
$pedido = json_decode((string)stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$gestor = dirname(__DIR__, 3) . '/gestor';

$_GESTOR = [];
foreach (['modelo', 'recursos', 'gestor'] as $biblioteca) if (is_file("$gestor/bibliotecas/$biblioteca.php")) require_once "$gestor/bibliotecas/$biblioteca.php";
// `gestor.php` é o ponto de entrada e não pode ser incluído: as duas funções saem do próprio arquivo.
$fonte = str_replace("\r\n", "\n", (string)file_get_contents("$gestor/gestor.php"));
foreach (['gestor_pagina_tailwind_consolidado', 'gestor_pagina_css'] as $nome) {
    if (preg_match('/^function ' . $nome . '\(\)\{\n.*?^\}$/ms', $fonte, $funcao) !== 1) throw new RuntimeException($nome);
    eval($funcao[0]);
}
function modulo_distribuido_layout_minimo(): bool { return false; }

foreach (['contents/tailwindcss', 'resources', 'assets/tailwind-projeto'] as $pasta) @mkdir("$raiz/$pasta", 0777, true);
file_put_contents("$raiz/assets/tailwind-projeto/consolidado.css", $pedido['bundle']);
$cobertas = array_column(array_filter($pedido['folhas'], static fn(array $folha): bool => $folha['coberta']), 'css');
file_put_contents("$raiz/resources/.tailwind-consolidado.json", json_encode([
    'versao' => 1, 'css_hash' => hash('sha256', $pedido['bundle']), 'css_bytes' => strlen($pedido['bundle']), 'layouts' => ['layout-site'],
    'cobertos' => (object)array_fill_keys(array_map('gestor_tailwind_consolidado_hash', $cobertas), 1),
]));

$saida = [];
foreach (['legado' => false, 'consolidado' => true] as $modo => $ativo) {
    file_put_contents("$raiz/contents/tailwindcss/consolidado.json", json_encode(['ativo' => $ativo, 'layouts' => ['layout-site']]));
    $_GESTOR = ['ROOT_PATH' => "$raiz/", 'url-raiz' => '/', 'layout#id' => 'layout-site', 'layout#framework_css' => 'tailwindcss', 'pagina#framework_css' => 'tailwindcss', 'pagina' => '<!-- pagina#css -->'];
    foreach ($pedido['folhas'] as $folha) {
        gestor_pagina_recursos_incluir($folha['papel'] === 'compiled' ? ['css_compiled' => $folha['css']]
            : ['css_precompiled' => $folha['css'], 'css_precompiled_role' => $folha['papel']]);
    }
    gestor_pagina_css();
    $saida[$modo] = $_GESTOR['pagina'];
}
echo json_encode($saida, JSON_THROW_ON_ERROR);

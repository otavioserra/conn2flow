<?php

// Gera e atualiza um sitemap em disco, com o banco simulado. Uso: php sitemap-idiomas.php <pasta temporária>.

error_reporting(E_ALL);

$pagina = fn (string $caminho, string $idioma) => ['caminho' => $caminho, 'language' => $idioma, 'tipo' => 'pagina', 'status' => 'A', 'sem_permissao' => 1,
    'data_modificacao' => '2026-08-10 12:00:00', 'data_publicacao_inicio' => null, 'data_publicacao_fim' => null];
$paginas = [$pagina('sobre/', 'pt-br'), $pagina('about/', 'en'), $pagina('sobre/', 'es')];

function banco_campos_virgulas($campos) { return implode(',', $campos); }
function banco_select_name() { return $GLOBALS['paginas']; }
function gestor_paginas_sql_visiveis() { return ''; }

$raiz = $argv[1];
mkdir($raiz . '/assets', 0777, true);
$base = ['ROOT_PATH' => $raiz . '/', 'assets-path' => $raiz . '/assets/', 'url-full-http' => 'https://exemplo.test/', 'linguagem-padrao' => 'pt-br', 'linguagem-codigo' => 'pt-br'];
require dirname(__DIR__, 2) . '/gestor/bibliotecas/sitemap.php';

$ler = function () use ($raiz) {
    preg_match_all('#<loc>(.*?)</loc>#', (string)file_get_contents($raiz . '/assets/sitemap.xml'), $m);
    return $m[1];
};
$r = [];
foreach (['desligado' => ['pt-br', 'en'], 'ausente' => null, 'ligado' => ['pt-br', 'en', 'es']] as $caso => $idiomas) {
    $_GESTOR = $base + ($idiomas === null ? [] : ['languages' => $idiomas]);
    sitemap_gerar_completo();
    $r[$caso] = $ler();
}
// O arquivo tem o espanhol: a edição da página, com o idioma desligado e depois ligado.
foreach (['desligado-sincroniza' => ['pt-br', 'en'], 'religado-sincroniza' => ['pt-br', 'en', 'es']] as $caso => $idiomas) {
    $_GESTOR = $base + ['languages' => $idiomas];
    sitemap_sincronizar_pagina($paginas[2]);
    $r[$caso] = $ler();
}

foreach (['assets/sitemap.xml', 'assets/robots.txt'] as $arquivo) if (is_file("$raiz/$arquivo")) unlink("$raiz/$arquivo");
rmdir($raiz . '/assets');
rmdir($raiz);
echo json_encode($r);

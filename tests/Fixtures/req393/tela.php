<?php
declare(strict_types=1);

/**
 * REQ-393: o editor HTML real (`html_editor_componente()`) dentro do formulário do painel, sem banco e com conteúdo fictício.
 *
 *   php tests/Fixtures/req393/tela.php <idioma> <alvo>     HTML na saída padrão
 *   php tests/Fixtures/req393/tela.php tailwind            CSS da tela, pelo compilador do repositório
 *
 * Moldura e textos vêm da galeria (REQ-388). O conteúdo do autor está em conteudo.html e conteudo.css.
 * C2F_RAIZ aponta outra cópia do repositório, para comparar o antes e o depois.
 */

$raiz = str_replace('\\', '/', getenv('C2F_RAIZ') ?: dirname(__DIR__, 3));
require $raiz . '/tests/Fixtures/req388/amostra.php';

if (($argv[1] ?? '') === 'tailwind') {
    $extras = ['bibliotecas/html-editor.php', 'bibliotecas/ia.php', 'assets/interface/html-editor-interface.js', 'assets/interface/html-editor-visual-controls.js', 'assets/interface/html-editor-modules.js'];
    foreach (glob("$raiz/gestor/resources/*/components/{html-editor,ia}-*tailwind/*.html", GLOB_BRACE) as $f) $extras[] = substr($f, strlen("$raiz/gestor/"));
    echo galeria_tailwind(array_map('galeria_fonte', $extras));
    exit;
}

[, $idioma, $alvo] = $argv;
$framework = $argv[3] ?? '';
galeria_iniciar($idioma);
$_GESTOR['modulo-id'] = 'admin-paginas';
$_GESTOR['modulo'] = 'admin-paginas';
$_GESTOR['url-full'] = '/';
$_GESTOR['variavel-global'] = ['open' => '@[[', 'close' => ']]@', 'openText' => '[[', 'closeText' => ']]'];

// ---------------------------------------------------------------- no lugar do controlador gestor.php

function gestor_pagina_css_incluir($tag = '') { $GLOBALS['_GESTOR']['css'][] = $tag; }
function gestor_pagina_javascript_incluir($tag = false, $caminho = false, $retornar = false)
{
    if ($tag === 'biblioteca') $tag = '/interface/' . (is_array($caminho) ? $caminho['caminho'] : $caminho) . '.js';
    if (!str_starts_with($tag, '<')) $tag = '<script src="' . $tag . '"></script>';
    if ($retornar) return $tag;
    $GLOBALS['_GESTOR']['javascript'][] = $tag;
}
function hook_apply_filters($modulo, $nome, $valor) { return $valor; }
foreach (['html-editor', 'ia'] as $biblioteca) { require_once galeria_fonte("bibliotecas/$biblioteca.php"); $_GESTOR['bibliotecas-inseridas'][$biblioteca] = true; }

$fixture = fn(string $nome) => str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/' . $nome));
$editor = html_editor_componente(['alvo' => $alvo, 'adicionarEditar' => true, 'seo' => [], 'html' => $fixture('conteudo.html'), 'html_extra_head' => '',
    'publisher' => ['name' => 'Exemplo', 'fields_schema' => json_encode(['fields' => [['id' => 'titulo', 'type' => 'text', 'label' => 'Exemplo']]])]]);
$editor = strtr($editor, ['#pagina-css#' => controles_esc($fixture('conteudo.css')), '#pagina-css-compiled#' => '', '#imagepick-featured-image#' => '']);

$corpo = strtr(gestor_componente(['id' => 'interface-formulario-edicao-tailwind']), ['#titulo#' => 'Exemplo', '#form-page#' => $editor]);
$corpo = preg_replace_callback('/@\[\[([\w#-]+)\]\]@/', fn($m) => controles_esc((string)(gestor_variaveis(['id' => $m[1]]) ?: gestor_variaveis(['id' => $m[1], 'modulo' => 'interface']) ?: $m[1])), $corpo);

// ---------------------------------------------------------------- moldura da galeria com a tela no lugar das abas

$scripts = implode('', $_GESTOR['css']) . implode('', $_GESTOR['javascript']);
$_GESTOR['css'] = $_GESTOR['javascript'] = [];
$variaveis = $_GESTOR['javascript-vars'] ?? [];
$_GESTOR['javascript-vars'] = ['interface' => ['lista' => []]];
$html = galeria_amostra('original');
preg_match('/<main data-admin-main[^>]*>/', $html, $m, PREG_OFFSET_CAPTURE) || throw new RuntimeException('Moldura da galeria mudou');
$inicio = $m[0][1] + strlen($m[0][0]);
$html = substr($html, 0, $inicio) . $corpo . substr($html, strpos($html, '<div data-c2f-modal="alerta"') ?: throw new RuntimeException('Moldura da galeria mudou'));

// Resposta do servidor: o conteúdo sem marcador de variável volta igual; os demais pedidos vêm vazios.
if ($framework !== '') $variaveis['html_editor']['framework_css'] = $framework;
$dados = $variaveis + ['raiz' => '/', 'moduloId' => 'admin-paginas', 'moduloCaminho' => 'admin-paginas', 'moduloOpcao' => 'editar', 'language' => $idioma, 'assetsUrls' => assets_externos_urls_js(['codemirror', 'jquery', 'fomantic-ui', 'tailwindcss-browser', 'quill', 'lucide'])];
$js = '<script>Object.assign(gestor, ' . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) . ');
window.telaPedidos = [];
jQuery.ajax = (o) => { const opcao = (o.data || {}).ajaxOpcao; telaPedidos.push(opcao);
    const r = { "html-editor-render-vars": { status: "Ok", data: { boxes: (o.data.params || {}).html } }, "html-editor-widget-types": { status: "Ok", data: [{ id: "menus", name: "Exemplo", icon: "cube" }] }, "html-editor-widgets-list": { status: "Ok", data: [{ id: "a", nome: "Exemplo" }] } }[opcao];
    if (r && o.success) o.success(r); else if (o.error) o.error({}); return jQuery.Deferred().promise(); };</script>';
echo str_replace('</head>', $js . $scripts . '</head>', $html);

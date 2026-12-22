<?php
declare(strict_types=1);

/**
 * REQ-397: telas que o Lab não abre em leitura, servidas pelo PHP real do módulo, com URL, redirecionamento e registro de verdade.
 *
 *   php -S 127.0.0.1:<porta> tests/Fixtures/req397/servidor.php
 *
 * Real: o arquivo do módulo inteiro (partida, opção, `interface_iniciar`/`interface_finalizar`), componentes, textos, CSS, JS e o
 * HTTP 302 de gestor_redirecionar(). No lugar do banco: as funções `banco_*` e `usuario_equipe_*` abaixo. A moldura vem da galeria (REQ-388).
 * Isto é MONTAGEM LOCAL: não vale como execução real no Lab.
 *
 * O cookie `req397` escolhe o cenário, para a URL pedida ser a mesma da tela certa:
 *   sem-cota | generica | login | outro-registro | outro-modulo | lista-no-lugar
 */

if (PHP_SAPI !== 'cli-server') exit("Use: php -S 127.0.0.1:<porta> tests/Fixtures/req397/servidor.php\n");
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true)) { http_response_code(403); exit; }
header('Cache-Control: no-store');
header('X-C2F-Req397: ' . getenv('C2F_REQ397_SINAL'));
ini_set('display_errors', '0');

$raiz = str_replace('\\', '/', dirname(__DIR__, 3));
$caminho = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// ---------------------------------------------------------------- arquivos

$tipos = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'woff2' => 'font/woff2'];
if (isset($tipos[$ext = pathinfo($caminho, PATHINFO_EXTENSION)]) && $caminho !== '/_galeria/tailwind.css') {
    $relativo = str_starts_with($caminho, '/_galeria/') ? 'tests/Fixtures/req388/' . substr($caminho, 10) : (str_starts_with($caminho, '/_modulo/') ? 'gestor/modulos/' . substr($caminho, 9) : 'gestor/assets' . preg_replace('~^/en(?=/)~', '', $caminho));
    $real = realpath("$raiz/$relativo");
    if ($real === false || !str_starts_with(str_replace('\\', '/', $real), str_replace('\\', '/', (string)realpath($raiz)) . '/')) { http_response_code(404); exit; }
    header('Content-Type: ' . $tipos[$ext]);
    readfile($real);
    exit;
}

// ---------------------------------------------------------------- galeria, sem as três respostas de banco que este servidor dá

$amostra = str_replace("\r\n", "\n", (string)file_get_contents("$raiz/tests/Fixtures/req388/amostra.php"));
$trocar = function (string $de, string $para) use (&$amostra): void {
    if (substr_count($amostra, $de) !== 1) throw new RuntimeException("amostra.php mudou: $de");
    $amostra = str_replace($de, $para, $amostra);
};
$trocar("declare(strict_types=1);\n", '');
$trocar('function banco_select($params = false) { return []; }', '');
$trocar('function banco_select_name(', 'function galeria_banco_select_name(');
$trocar('function banco_campo_existe($campo, $tabela) { return false; }', '');
$amostra = str_replace(['__DIR__', '__FILE__'], [var_export("$raiz/tests/Fixtures/req388", true), var_export("$raiz/tests/Fixtures/req388/amostra.php", true)], $amostra);
eval('?>' . $amostra);

if ($caminho === '/_galeria/tailwind.css') {
    $extras = ['bibliotecas/html-editor.php', 'bibliotecas/ia.php', 'assets/interface/html-editor-interface.js'];
    foreach (['equipe', 'dashboard-pages', 'admin-plugins'] as $m) {
        array_push($extras, "modulos/$m/$m.php", "modulos/$m/$m.js");
        foreach (glob("$raiz/gestor/modulos/$m/resources/*/{pages,components}/*/*.html", GLOB_BRACE) as $f) $extras[] = substr($f, strlen("$raiz/gestor/"));
    }
    foreach (glob("$raiz/gestor/resources/*/components/{html-editor,ia}-*tailwind/*.html", GLOB_BRACE) as $f) $extras[] = substr($f, strlen("$raiz/gestor/"));
    $css = galeria_tailwind(array_map('galeria_fonte', $extras));
    header('Content-Type: text/css');
    echo $css;
    exit;
}

// ---------------------------------------------------------------- dados fictícios

const REGISTROS = [
    'dashboard-pages' => [
        ['id_paginas' => 1, 'id' => 'lousa-exemplo', 'nome' => 'Lousa de exemplo', 'caminho' => 'campanhas/exemplo/', 'layout_id' => 'layout-site', 'sem_permissao' => 1, 'status' => 'A', 'versao' => 1, 'data_criacao' => '2026-01-15 10:00:00', 'data_modificacao' => '2026-01-15 10:00:00'],
        ['id_paginas' => 2, 'id' => 'lousa-segunda', 'nome' => 'Segunda lousa', 'caminho' => 'campanhas/segunda/', 'layout_id' => 'layout-site', 'sem_permissao' => null, 'status' => 'I', 'versao' => 2, 'data_criacao' => '2026-01-16 10:00:00', 'data_modificacao' => '2026-01-16 10:00:00'],
        // Como as 10 do Lab: vínculo presente, página com status D.
        ['id_paginas' => 3, 'id' => 'lousa-apagada', 'nome' => 'Lousa apagada', 'caminho' => 'campanhas/apagada/', 'layout_id' => 'layout-site', 'sem_permissao' => 1, 'status' => 'D', 'versao' => 3, 'data_criacao' => '2026-01-14 10:00:00', 'data_modificacao' => '2026-01-17 10:00:00'],
    ],
    'admin-plugins' => [
        ['id_plugins' => 1, 'id' => 'plugin-exemplo', 'nome' => 'Plugin de exemplo', 'origem_tipo' => 'github_publico', 'origem_referencia' => 'exemplo/plugin', 'origem_branch_tag' => 'v1.0.0', 'origem_credencial_ref' => '', 'status' => 'A', 'versao' => 1, 'data_criacao' => '2026-01-15 10:00:00', 'data_modificacao' => '2026-01-15 10:00:00'],
        ['id_plugins' => 2, 'id' => 'plugin-segundo', 'nome' => 'Segundo plugin', 'origem_tipo' => 'arquivo', 'origem_referencia' => '', 'origem_branch_tag' => '', 'origem_credencial_ref' => '', 'status' => 'I', 'versao' => 1, 'data_criacao' => '2026-01-16 10:00:00', 'data_modificacao' => '2026-01-16 10:00:00'],
    ],
];

function req397_registro(string $extra): ?array
{
    if (preg_match("/(?:^WHERE|\s)(?:id|page_id)='([^']*)'/", $extra, $m) !== 1) return null;
    foreach (REGISTROS[$GLOBALS['_GESTOR']['modulo-id']] ?? [] as $r) {
        if ($r['id'] === $m[1] && !(str_contains($extra, "!='D'") && $r['status'] === 'D')) return $r;
    }
    return null;
}
function banco_campo_existe($campo, $tabela) { return $campo === 'language' && $tabela === 'paginas'; }
function banco_select($p = false)
{
    $extra = (string)($p['extra'] ?? '');
    $lista = ['dashboard_boards' => [['id' => 'vendas', 'name' => 'Vendas'], ['id' => 'geral', 'name' => 'Geral']], 'templates' => [['id' => 'dashboard-pages-simples', 'nome' => 'Simples', 'html' => '<section>[[lousa#widget]]</section>', 'css' => '', 'framework_css' => 'tailwindcss']],
        'layouts' => [['id' => 'layout-site', 'nome' => 'Site', 'framework_css' => 'tailwindcss']], 'modulos_grupos' => [['id' => 'conteudo', 'nome' => 'Conteúdo']],
        // Com um servidor de IA a aba do assistente traz o formulário e os diálogos de prompt, e não só o aviso de "sem servidor".
        'servidores_ia' => [['id_servidores_ia' => 1, 'nome' => 'Servidor de exemplo', 'padrao' => 1]]][$p['tabela'] ?? ''] ?? null;
    if ($lista !== null) return empty($p['unico']) ? $lista : $lista[0];
    $r = in_array($p['tabela'] ?? '', ['paginas', 'plugins', 'dashboard_pages'], true) ? req397_registro($extra) : null;
    if (!$r) return empty($p['unico']) ? [] : null;
    if ($p['tabela'] === 'dashboard_pages') $r = ['page_id' => $r['id'], 'board_id' => $r['id'] === 'lousa-exemplo' ? 'vendas' : 'geral', 'template_id' => 'dashboard-pages-simples', 'fields_schema' => '{"show_title":true,"mode":"auto"}', 'html_template' => '<section data-title="' . $r['nome'] . '">[[lousa#widget]]</section>'];
    return empty($p['unico']) ? [$r] : $r;
}
function banco_select_name($campos, $tabela, $extra = '')
{
    // gestor_redirecionar_raiz(): o caminho raiz do módulo.
    if ($tabela === 'paginas' && str_contains($extra, 'raiz IS NOT NULL')) return [['caminho' => $GLOBALS['_GESTOR']['modulo'] . '/']];
    if (in_array($tabela, ['paginas', 'plugins'], true)) { $r = req397_registro($extra); return $r ? [$r] : []; }
    return galeria_banco_select_name($campos, $tabela, $extra);
}
function banco_select_editar($campos, $tabela, $extra)
{
    $r = req397_registro($extra);
    $GLOBALS['_GESTOR']['banco-resultado'] = (bool)$r;
    return $r ?? [];
}

// Equipe: conta titular fictícia. `sem-cota` é a conta cujo perfil não permite sub-usuários.
function gestor_usuario() { return ['id_usuarios' => 100]; }
function usuario_equipe_habilitada(int $id): bool { return ($_COOKIE['req397'] ?? '') !== 'sem-cota'; }
function usuario_equipe_cota(int $id): array { return ['ativa' => true, 'limite' => 5, 'usados' => 2, 'ilimitado' => false, 'disponivel' => true]; }
function usuario_equipe_membros(int $id): array { return [['id_usuarios' => 101, 'nome' => 'Pessoa A', 'email' => 'a@exemplo.invalid', 'status' => 'A', 'id_usuarios_perfis' => 1], ['id_usuarios' => 102, 'nome' => 'Pessoa B', 'email' => 'b@exemplo.invalid', 'status' => 'I', 'id_usuarios_perfis' => 1]]; }
function usuario_equipe_perfis(int $id): array { return [['id_usuarios_perfis' => 1, 'nome' => 'Editor', 'modulos' => ['admin-paginas'], 'operacoes' => []]]; }
function usuario_equipe_permissoes_disponiveis(int $id): array { return ['modulos' => ['admin-paginas' => ['id' => 'admin-paginas', 'nome' => 'Páginas', 'modulo_grupo_id' => 'conteudo'], 'admin-arquivos' => ['id' => 'admin-arquivos', 'nome' => 'Arquivos', 'modulo_grupo_id' => 'conteudo']], 'operacoes' => [['id' => 'permissao-pagina', 'nome' => 'Permissão', 'modulo_id' => 'admin-paginas']]]; }

// No lugar do controlador gestor.php.
function gestor_acesso(...$a) { return true; }
function hook_do_action(...$a) {}
function hook_apply_filters($modulo, $nome, $valor) { return $valor; }
function gestor_csrf_token() { return 'req397'; }
function gestor_pagina_css_incluir($tag = '') { $GLOBALS['_GESTOR']['css'][] = $tag; }
function gestor_pagina_javascript_incluir($tag = false, $id = false, $retornar = false)
{
    $m = $GLOBALS['_GESTOR']['modulo-id'];
    $src = match (true) { $tag === false => "/_modulo/$m/$m.js", $tag === 'biblioteca' => '/interface/' . (is_array($id) ? $id['caminho'] : $id) . '.js', default => (string)$tag };
    if (!str_starts_with($src, '<')) $src = '<script src="' . $src . '"></script>';
    if ($retornar) return $src;
    $GLOBALS['_GESTOR']['javascript'][] = $src;
}

// ---------------------------------------------------------------- rota

$idioma = str_starts_with($caminho, '/en/') ? 'en' : 'pt-br';
$rota = ltrim($idioma === 'en' ? substr($caminho, 4) : $caminho, '/');
$cenario = $_COOKIE['req397'] ?? '';
galeria_iniciar($idioma);
$_GESTOR = ['languages' => ['pt-br', 'en'], 'url-raiz' => $idioma === 'en' ? '/en/' : '/', 'url-full' => '/', 'ajax' => false, 'usuario-id' => 100, 'interface' => [],
    'variavel-global' => ['open' => '@[[', 'close' => ']]@', 'openText' => '[[', 'closeText' => ']]'],
    'bibliotecas-dados' => ['interface' => ['interface.php'], 'html' => ['html.php'], 'html-editor' => ['html-editor.php'], 'ia' => ['ia.php'], 'usuario' => []]] + $_GESTOR;
$_GESTOR['bibliotecas-inseridas']['usuario'] = true;

/** Página 200 com a moldura do painel e corpo próprio; sem módulo, sem opção, sem registro. */
$moldura = function (string $corpo, array $dados, string $extra = '', bool $lista = false) use ($idioma): string {
    global $_GESTOR;
    $minha = $_GESTOR['javascript-vars']['interface']['lista'] ?? null;
    $scripts = implode('', array_unique(array_merge($_GESTOR['css'], $_GESTOR['javascript'])));
    $_GESTOR['css'] = $_GESTOR['javascript'] = [];
    $_GESTOR['javascript-vars'] = ['interface' => ['lista' => []]];
    $html = galeria_amostra('original');
    preg_match('/<main data-admin-main[^>]*>/', $html, $m, PREG_OFFSET_CAPTURE) || throw new RuntimeException('Moldura da galeria mudou');
    $inicio = $m[0][1] + strlen($m[0][0]);
    $html = substr($html, 0, $inicio) . $corpo . substr($html, strpos($html, '<div data-c2f-modal="alerta"') ?: throw new RuntimeException('Moldura da galeria mudou'));
    // A galeria já carrega os controladores compartilhados; aqui só entra o que falta.
    foreach (GALERIA_JS as $js) $scripts = (string)preg_replace('~<script[^>]*src="[^"]*' . preg_quote($js, '~') . '[^"]*"[^>]*></script>~', '', $scripts);
    $dados += ['assetsUrls' => assets_externos_urls_js(['jquery', 'fomantic-ui', 'codemirror', 'quill', 'tailwindcss-browser']), 'raiz' => $_GESTOR['url-raiz'], 'language' => $idioma, 'moduloId' => false, 'moduloOpcao' => false];
    if ($lista && $minha) $dados['interface'] = ['lista' => $minha];
    $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    // A amostra.js corta toda a rede. A listagem volta a falar com este servidor, por um POST de verdade.
    $html = str_replace('<script src="/_galeria/amostra.js"></script>', '<script>window.req397Fetch = window.fetch.bind(window);</script><script src="/_galeria/amostra.js"></script><script>Object.assign(gestor, ' . $json . ');
(() => { const antes = window.fetch; window.fetch = (u, o = {}) => (new URLSearchParams(typeof o.body === "string" ? o.body : String(o.body || "")).get("ajaxOpcao") === "listar" ? window.req397Fetch(u, o) : antes(u, o)); })();
</script>', $html);
    return str_replace('</head>', '<script>jQuery.ajax = (o) => { if (o.error) o.error({}); return jQuery.Deferred().promise(); };</script>' . $scripts . '<script>jQuery(() => { document.documentElement.dataset.moduloPronto = "1"; });</script>' . $extra . '</head>', $html);
};

$paginas = [];
foreach (['equipe', 'dashboard-pages', 'admin-plugins'] as $m) foreach (galeria_json(galeria_ler("modulos/$m/$m.json"))['resources'][$idioma]['pages'] as $p) $paginas[$p['path']] = $p + ['modulo' => $m];
unset($paginas['admin-plugins/executar/']); // Nunca aberta por GET.

if ($rota === 'dashboard/' || ($cenario === 'generica' && isset($paginas[$rota]))) {
    // Destino real do desvio da Equipe; e, no cenário `generica`, a mesma página servida em 200 na URL pedida.
    $_GESTOR['modulo-id'] = 'dashboard';
    echo $moldura('<div class="space-y-4">' . galeria_cartoes(3) . '</div>', $rota === 'dashboard/' ? ['moduloId' => 'dashboard', 'moduloOpcao' => 'raiz'] : []);
    exit;
}
if ($rota === 'signin/' || ($cenario === 'login' && isset($paginas[$rota]))) {
    echo '<!DOCTYPE html><html lang="' . $idioma . '"><head><meta charset="utf-8"><title>Entrar</title><script>var gestor = {"raiz":"/","language":"' . $idioma . '","moduloId":"perfil-usuario","moduloOpcao":"signin"};</script></head><body><form action="/signin/" method="post"><input name="usuario"><input type="password" name="senha"><button>Entrar</button></form></body></html>';
    exit;
}
if (!isset($paginas[$rota])) { http_response_code(404); echo '<!DOCTYPE html><title>404</title><p>404</p>'; exit; }

$pagina = $paginas[$rota];
if ($cenario === 'lista-no-lugar') $pagina = $paginas[$pagina['modulo'] . '/'];
if ($cenario === 'outro-modulo') $pagina = $paginas[$pagina['modulo'] === 'admin-plugins' ? 'dashboard-pages/' : 'admin-plugins/'];
if ($cenario === 'outro-registro' && isset($_REQUEST['id'])) $_REQUEST['id'] = $pagina['modulo'] === 'admin-plugins' ? 'plugin-segundo' : 'lousa-segunda';
$modulo = $pagina['modulo'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Só a leitura da listagem. Qualquer outra gravação que escape do navegador termina aqui.
    if (($_POST['ajaxOpcao'] ?? '') !== 'listar') { http_response_code(405); exit; }
    $busca = mb_strtolower((string)($_POST['search']['value'] ?? ''));
    $todas = array_values(array_filter(REGISTROS[$modulo] ?? [], fn($r) => $r['status'] !== 'D'));
    $achadas = array_values(array_filter($todas, fn($r) => $busca === '' || str_contains(mb_strtolower($r['nome']), $busca)));
    header('Content-Type: application/json');
    echo json_encode(['data' => $achadas, 'recordsFiltered' => count($achadas), 'recordsTotal' => count($todas)], JSON_UNESCAPED_UNICODE);
    exit;
}

foreach (galeria_json(galeria_ler("modulos/$modulo/$modulo.json"))['resources'][$idioma]['variables'] ?? [] as $v) $_GESTOR['variaveis'][$modulo][$v['id']] ??= $v['value'];
$_GESTOR = ['modulo' => $modulo, 'opcao' => $pagina['option'], 'caminho-total' => $rota, 'pagina#titulo' => $pagina['name'], 'pagina' => galeria_ler(galeria_recurso('pages', $pagina['id'], $modulo))] + $_GESTOR;
$_GESTOR['javascript-vars'] = [];

$fonte = str_replace('__DIR__', var_export("$raiz/gestor/modulos/$modulo", true), galeria_ler("modulos/$modulo/$modulo.php"));
eval('?>' . $fonte); // Parte sozinho: aqui saem os 302 reais.

gestor_componentes_incluir_pagina();
$corpo = $_GESTOR['pagina'];
$corpo = (string)preg_replace_callback('/@\[\[([\w#-]+)\]\]@/', fn($m) => controles_esc((string)(gestor_variaveis(['id' => $m[1], 'modulo' => $modulo]) ?: gestor_variaveis(['id' => $m[1]]) ?: gestor_variaveis(['id' => $m[1], 'modulo' => 'interface']) ?: ($m[1] === 'pagina#url-raiz' ? $_GESTOR['url-raiz'] : $m[1]))), $corpo);
$css = galeria_recurso('pages', $pagina['id'], $modulo, 'css');
$dados = ['moduloId' => $modulo, 'moduloOpcao' => $pagina['option'], 'moduloCaminho' => rtrim($rota, '/')] + array_diff_key($_GESTOR['javascript-vars'], ['interface' => 1]);
echo $moldura($corpo, $dados, is_file("$raiz/gestor/$css") ? '<style data-tela>' . galeria_ler($css) . '</style>' : '', true);

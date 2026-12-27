<?php
declare(strict_types=1);

/**
 * REQ-389: uma tela real do painel, com dados fictícios e sem banco, para conferir a adesão aos temas.
 *
 *   php tests/Fixtures/req389/tela.php <idioma> <modulo> <pagina>      HTML na saída padrão
 *   php tests/Fixtures/req389/tela.php tailwind                        CSS das telas, pelo compilador do repositório
 *
 * Moldura, textos e controles vêm da galeria (REQ-388). C2F_RAIZ aponta outra cópia do repositório, para comparar
 * o antes e o depois. Marcador sem valor em DADOS sai vazio.
 */

$raiz = str_replace('\\', '/', getenv('C2F_RAIZ') ?: dirname(__DIR__, 3));
require $raiz . '/tests/Fixtures/req388/amostra.php';

/** Telas de formulário do grupo 2: módulo => sufixos. */
const EDITORES = ['forms' => 'adicionar clonar editar', 'forms-search' => 'adicionar clonar editar', 'galleries' => 'adicionar clonar editar', 'menus' => 'adicionar clonar editar', 'cookie-consent' => 'adicionar clonar editar',
    'pages-index' => 'adicionar clonar editar', 'publisher-highlights' => 'adicionar clonar editar', 'publisher-index' => 'adicionar clonar editar', 'publisher' => 'editar', 'publisher-pages' => 'adicionar clonar editar',
    'admin-componentes' => 'adicionar editar', 'admin-layouts' => 'adicionar editar', 'admin-paginas' => 'adicionar clonar editar', 'admin-templates' => 'adicionar clonar editar', 'modulos-grupos' => 'adicionar clonar editar', 'usuarios-perfis' => 'adicionar editar', 'admin-plugins' => 'adicionar editar', 'admin-categorias' => 'adicionar-filho'];
const TELAS = [
    'admin-atualizacoes' => ['admin-atualizacoes', 'admin-atualizacoes-detalhe'], 'admin-environment' => ['admin-environment'], 'admin-cron' => ['admin-cron'],
    'admin-auditoria' => ['admin-auditoria'], 'admin-comunicacao' => ['admin-comunicacao'], 'admin-arquivos' => ['admin-arquivos', 'admin-arquivos-adicionar'], 'variables' => ['variables'],
    'admin-ia' => ['admin-ia-listar', 'admin-ia-adicionar', 'admin-ia-editar'], 'admin-plugins' => ['admin-plugins-teste', 'admin-plugins-executar'],
    'forms' => ['forms-view'], 'forms-search' => ['forms-search-view'], 'forms-submissions' => ['forms-submissions-view'],
    'perfil-usuario' => ['Area-restrita', 'perfil-usuario'], 'dashboard' => ['dashboard', 'autorizacao'],
];


if (($argv[1] ?? '') === 'tailwind') {
    $extras = [];
    foreach (array_keys(TELAS + EDITORES) as $modulo) {
        array_push($extras, "modulos/$modulo/$modulo.php", "modulos/$modulo/$modulo.js");
        foreach (glob("$raiz/gestor/modulos/$modulo/resources/*/{pages,components}/*/*.html", GLOB_BRACE) as $f) $extras[] = substr($f, strlen("$raiz/gestor/"));
    }
    echo galeria_tailwind(array_map('galeria_fonte', $extras));
    exit;
}

[, $idioma, $modulo, $pagina] = $argv;
$editor = in_array($pagina, array_map(fn($s) => "$modulo-$s", explode(' ', EDITORES[$modulo] ?? '')), true);
$editor || in_array($pagina, TELAS[$modulo] ?? [], true) || throw new RuntimeException("Tela fora da lista: $modulo/$pagina");
galeria_iniciar($idioma);
$_GESTOR['modulo-id'] = $modulo;
$_GESTOR['AUTH_PATH_SERVER'] = sys_get_temp_dir() . '/';
foreach (galeria_json(galeria_ler("modulos/$modulo/$modulo.json"))['resources'][$idioma]['variables'] ?? [] as $v) $_GESTOR['variaveis'][$modulo][$v['id']] ??= $v['value'];

// ---------------------------------------------------------------- dados fictícios

const CHOQUE = ['id_atualizacoes_choques' => 1, 'data_criacao' => '2026-01-15 10:00:00', 'origem' => 'exemplo', 'camada' => 'core', 'versao' => '3.0.0', 'caminho' => 'exemplo/arquivo.php',
    'motivo' => 'sobreposto', 'camada_dona' => 'project', 'resolucao' => null, 'copia' => null, 'diff' => "- linha antiga\n+ linha nova", 'tipo' => 'arquivo', 'total' => 60];
function banco_query($sql) { return new ArrayIterator(str_contains($sql, 'choques') || str_contains($sql, 'COUNT') ? [CHOQUE] : []); }
function banco_num_rows($r) { return count($r); }
function banco_fetch_assoc($r) { $linha = $r->current(); $r->next(); return $linha; }

/** Funções reais de um módulo PHP, sem a chamada de partida no fim do arquivo. */
function tela_modulo(string $modulo): void
{
    $php = str_replace('__DIR__', var_export(dirname(galeria_fonte("modulos/$modulo/$modulo.php")), true), galeria_ler("modulos/$modulo/$modulo.php"));
    eval('?>' . preg_replace('/^\w+_start\(\);\s*$/m', '', $php));
}

$tarefa = fn(string $id, ?string $status, int $ativo, string $origem) => ['id' => $id, 'nome' => galeria_texto('registro-1'), 'descricao' => '', 'modulo' => 'exemplo', 'frequencia' => 'diario', 'expressao_cron' => '0 3 * * *',
    'funcao_callback' => 'exemplo_rotina', 'parametros' => '{"a":1}', 'ativo' => $ativo, 'origem' => $origem, 'ultimo_status' => $status, 'ultimo_disparo' => '2026-01-15 03:00:00', 'ultima_duracao_ms' => 120, 'ultimo_log' => "[03:00:00] ok\n[03:00:01] fim"];
$mensagem = fn(string $status) => ['id' => 1, 'destinatario' => 'a@exemplo.invalid', 'destinatario_original' => null, 'canal' => 'email', 'assunto' => galeria_texto('registro-1'), 'status' => $status, 'tentativas' => 1, 'max_tentativas' => 3,
    'data_criacao' => '2026-01-15 10:00:00', 'proxima_tentativa_em' => $status === 'pendente' ? '2026-01-15 10:05:00' : null];
$arquivo = fn(string $nome) => ['nome' => $nome, 'caminho' => $nome, 'data' => '15/01/2026', 'tipo' => 'image/png', 'mime' => 'image/png', 'sizeFmt' => '12 KB', 'imgSrc' => '/images/imagem-padrao.png', 'thumb' => '/images/imagem-padrao.png'];

$select = fn(string $nome) => controles_select(['name' => $nome, 'opcoes' => galeria_opcoes(), 'valor' => 'a']);
$DADOS = [
    '#tarefas_json#' => controles_esc(json_encode([$tarefa('exemplo-a', 'sucesso', 1, 'modulo'), $tarefa('exemplo-b', 'erro', 0, 'manual'), $tarefa('exemplo-c', null, 1, 'modulo')])),
    '#modulos_json#' => controles_esc(json_encode(['exemplo'])), '#stat_total#' => '3', '#stat_ativas#' => '2', '#stat_execucoes#' => '12', '#stat_agendador#' => '<span class="text-emerald-700">OK</span>',
    '#config_json#' => controles_esc(json_encode(['modo' => 'hibrido', 'rate_limit' => 30, 'tentativas' => 3, 'retencao_dias' => 30, 'redirect_ativo' => true])), '#canais_json#' => controles_esc(json_encode(['email'])),
    '#tabela_disponivel#' => '1', '#tabela_aviso_classe#' => 'hidden', '#banner_classe#' => 'border-amber-300 bg-amber-50 text-amber-900', '#banner_texto#' => controles_esc(galeria_texto('alerta-aviso')),
    '#stat_enviados_hoje#' => '4', '#stat_na_fila#' => '1', '#stat_falhas#' => '2', '#stat_limite#' => '1 / 30', '#teste_destino#' => 'a@exemplo.invalid',
    '#disponivel#' => '1', '#avisos#' => '<p class="c2fc-alerta c2fc-alerta-aviso">' . controles_esc(galeria_texto('alerta-aviso')) . '</p>', '#nota_fuso#' => 'UTC',
    '#nome#' => 'Exemplo', '#form-module-label#' => galeria_variavel('form-module-label', 'admin-categorias'), '#select-module#' => $select('modulo'), '#select-categories#' => $select('categorias'), '#select-order#' => $select('ordem'),
    '#url#' => '#', '#fields_values#' => controles_esc('{"nome": "Exemplo", "total": 2, "aceite": true}'), '#without-results-cont#' => '<p>-</p>', '#site-name#' => 'Exemplo', '#site-logo-effective#' => '/images/logo-principal.png',
];

// 'autorizacao' não é página: é o diálogo compartilhado, que o interface-tailwind.js abre sozinho.
$corpo = $pagina === 'autorizacao' ? '' : galeria_ler(galeria_recurso('pages', $pagina, $modulo));
if ($modulo === 'admin-atualizacoes') {
    tela_modulo($modulo);
    if ($pagina === 'admin-atualizacoes') {
        $comp = gestor_componente(['id' => 'atualizacoes-lista-tailwind', 'modulo' => $modulo]);
        $comp = strtr($comp, ['#choques#' => admin_atualizacoes_choques_html(true), '#versao-atual#' => '3.0.0', '#ultima-execucao#' => '2026-01-15', '#choques-pendentes#' => '1',
            '#historico_linhas#' => '<tr><td>2026-01-15</td><td>3.0.0</td><td>full</td><td><span class="c2fc-rotulo c2fc-cor-green">OK</span></td></tr>', '#linhas#' => '<tr><td>2026-01-15</td><td>exemplo.log</td><td></td></tr>']);
        $comp = admin_atualizacoes_auto_preencher($comp);
    } else {
        $comp = str_replace('#conteudo#', admin_atualizacoes_choque_detalhe(1), gestor_componente(['id' => 'atualizacoes-detalhe-comp-tailwind', 'modulo' => $modulo]));
    }
    $corpo = str_replace('#dynamic-content#', $comp, $corpo);
}
if ($pagina === 'admin-plugins-executar') $corpo = str_replace('#dynamic-content#', gestor_componente(['id' => 'plugins-exec-tailwind', 'modulo' => $modulo]), $corpo);
if (preg_match('/^forms(-search)?-view$/', $pagina)) $corpo = str_replace("#$modulo-info-definition#", gestor_componente(['id' => "$modulo-info-definition-tailwind", 'modulo' => $modulo]), $corpo);
if ($editor) $corpo = strtr($corpo, ['#html-editor#' => gestor_componente(['id' => 'html-editor-modelos-tailwind']), '#home-page-autocomplete#' => $modulo === 'usuarios-perfis' ? gestor_componente(['id' => 'home-page-autocomplete-tailwind', 'modulo' => $modulo]) : '']);
if ($pagina === 'dashboard') $corpo = gestor_componente(['id' => 'dashboard-cards-tailwind', 'modulo' => $modulo]) . gestor_componente(['id' => 'demo-package', 'modulo' => $modulo]) . '<style>' . galeria_ler(galeria_recurso('components', 'demo-package', $modulo, 'css')) . '</style>'
    . gestor_componente(['id' => 'interface-iframe-modal-tailwind']);
if ($pagina === 'autorizacao') $corpo = strtr(gestor_componente(['id' => 'interface-formulario-autorizacao-provisoria-tailwind']), ['#titulo#' => 'Exemplo', '#mensagem#' => 'Exemplo', '#botao-cancelar#' => 'Exemplo', '#botao-confirmar#' => 'Exemplo']);
if ($pagina === 'perfil-usuario') foreach (['seguranca', 'api-tokens', 'sessoes'] as $id) $corpo = str_replace("<!-- $id-campos > -->", gestor_componente(['id' => "perfil-usuario-$id", 'modulo' => $modulo]), $corpo);
if ($editor || $pagina === 'perfil-usuario') $corpo = strtr(gestor_componente(['id' => 'interface-formulario-edicao-tailwind']), ['#titulo#' => 'Exemplo', '#form-page#' => $corpo]);
// Moldura real das telas de ver: título, botões do cabeçalho, metadados e histórico.
if (str_ends_with($pagina, '-view')) $corpo = strtr(gestor_componente(['id' => 'interface-formulario-visualizacao-tailwind']), ['#titulo#' => 'Exemplo', '#page#' => $corpo, '#meta-titulo#' => 'Exemplo', '#meta-dado#' => 'Exemplo', '#historico#' => 'Exemplo',
    '#botoes#' => interface_botoes_cabecalho(['botoes' => ['adicionar' => ['url' => '#', 'rotulo' => 'Exemplo', 'tooltip' => 'Exemplo', 'icon' => 'plus circle', 'cor' => 'blue'], 'excluir' => ['url' => '#', 'rotulo' => 'Exemplo', 'tooltip' => 'Exemplo', 'icon' => 'trash', 'cor' => 'red']]])]);
$corpo = strtr($corpo, $DADOS);
$corpo = preg_replace_callback('/@\[\[([\w#-]+)\]\]@/', fn($m) => controles_esc((string)(gestor_variaveis(['id' => $m[1], 'modulo' => $modulo]) ?: gestor_variaveis(['id' => $m[1]]) ?: $m[1])), $corpo);
$corpo = preg_replace('/(?<=["\'>\s])#[a-z][a-zA-Z0-9_-]*#/', '', $corpo);
// Foto vazia dá erro e o script a remove, antes ou depois da medição.
if ($pagina === 'perfil-usuario') $corpo = str_replace('<img src=""', '<img src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22/%3E"', $corpo);

// ---------------------------------------------------------------- moldura da galeria com a tela no lugar das abas

$_GESTOR['javascript-vars'] = ['interface' => ['lista' => []]];
$html = galeria_amostra('original');
preg_match('/<main data-admin-main[^>]*>/', $html, $m, PREG_OFFSET_CAPTURE) || throw new RuntimeException('Moldura da galeria mudou');
$inicio = $m[0][1] + strlen($m[0][0]);
$html = substr($html, 0, $inicio) . $corpo . substr($html, strpos($html, '<div data-c2f-modal="alerta"') ?: throw new RuntimeException('Moldura da galeria mudou'));
$css = galeria_recurso('pages', $pagina, $modulo, 'css');
$dados = ['raiz' => '/', 'moduloId' => $modulo, 'moduloOpcao' => 'painel', 'formsSubmissions' => ['idNumerico' => 1], 'adminArquivos' => ['i18n' => new ArrayObject(), 'loteMiniaturas' => 5, 'dirExplicito' => true]];
$itensMenu = array_map(fn($tipo) => ['id' => $tipo, 'type' => $tipo, 'label' => galeria_texto('registro-1'), 'url' => '#', 'depth' => 0, 'children' => []], ['pagina', 'link-custom', 'separador']);
$esquemas = ['menus_initial_schema' => ['menu_availability' => 'todos', 'menus' => ['visible_to_all' => $itensMenu]],
    'galleries_initial_schema' => ['selected_items' => [['id' => 'a', 'caminho' => 'a.png', 'imgSrc' => '/images/imagem-padrao.png', 'nome' => 'a.png', 'legenda' => ''], ['id' => 'b', 'caminho' => 'b.png', 'imgSrc' => '', 'nome' => 'b.png', 'legenda' => '']]]];
$ajax = ['navegar' => ['status' => 'Ok', 'dir' => '', 'breadcrumb' => [['caminho' => '', 'nome' => '/']], 'pastas' => [['nome' => 'pasta', 'caminho' => 'pasta', 'data' => '15/01/2026']],
        'arquivos' => [$arquivo('a.png'), $arquivo('b.png')], 'totalPaginas' => 1, 'uso' => null],
    'mensagens' => ['status' => 'Ok', 'data' => ['itens' => array_map($mensagem, ['pendente', 'enviado', 'falhou', 'cancelado']), 'pagina' => 1, 'paginas' => 1, 'total' => 4, 'estatisticas' => null]]];
$json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
function gestor_pagina_css_incluir($tag) { $GLOBALS['_GESTOR']['css'][] = $tag; }
function gestor_pagina_javascript_incluir($tag) { $GLOBALS['_GESTOR']['javascript'][] = $tag; }
$js = '<script>Object.assign(gestor, ' . $json($dados) . '); Object.assign(window, ' . $json($esquemas) . '); window.telaAjax = ' . $json($ajax) . ';
window.fetch = (u, o = {}) => { const r = telaAjax[new URLSearchParams(o.body).get("ajaxOpcao")]; return Promise.resolve(r ? Response.json(r) : new Response(null, { status: 503 })); };
jQuery.ajax = (o) => { const r = telaAjax[(o.data || {}).ajaxOpcao]; if (r && o.success) o.success(r); return jQuery.Deferred().promise(); };</script>'
    . '<script src="/_modulo/' . "$modulo/$modulo.js" . '"></script>';
if (str_contains($corpo, 'codemirror') || $editor) {
    $_GESTOR['css'] = $_GESTOR['javascript'] = [];
    assets_externos_incluir('codemirror');
    $js = implode('', $_GESTOR['css']) . implode('', $_GESTOR['javascript']) . $js;
}
$estilo = is_file("$raiz/gestor/$css") ? '<style data-tela>' . galeria_ler($css) . '</style>' : '';
echo str_replace('</head>', $estilo . $js . '</head>', $html);

<?php
// Processo isolado: nunca conecta a banco real.
error_reporting(E_ALL);
$_GESTOR = ['modulo' => 'piloto', 'opcao' => 'listar', 'usuario-id' => 1, 'pagina#titulo' => 'Piloto', 'caminho-total' => 'piloto'];
$sql = [];
$sessao = [];
function gestor_asset_version() { return '1'; }
function gestor_sessao_variavel($k, $v = null) { global $sessao; if ($v !== null) $sessao = $v; return $sessao; }
function banco_escape_field($v) { return addslashes((string)$v); }
function banco_campo_existe($campo, $tabela) { return $campo === 'language' && $tabela === 'teste'; }
function banco_update($campos, $tabela, $where) { global $updates; $updates[] = [$campos, $where]; }
function banco_campos_virgulas($v) { return implode(',', $v); }
function banco_select_name($c, $t, $e) {
    global $sql, $simularIdiomas;
    $sql[] = [$c, $e];
    if(empty($simularIdiomas)) return [];
    $filtrado = str_contains($e, "language='en'");
    if($c === 'COUNT(*)') return [['COUNT(*)' => str_contains($e, 'LIKE') ? 0 : ($filtrado ? 1 : 2)]];
    if(str_contains($e, 'LIKE')) return [];
    return [['slug' => 'comum', 'nome' => 'Exemplo', 'oculta' => '', 'status' => 'A', 'language' => 'en']];
}
function banco_select($p) { return []; }
function gestor_framework_css_atual() { return ['modo' => 'tailwindcss']; }
function gestor_componente($p) { return '<div data-id="'.$p['id'].'">#titulo# #resumo#</div>'; }
function gestor_variaveis($p) { return $p['id']; }
function modelo_var_troca($p, $de, $para) { return str_replace($de, $para, $p); }
function modelo_var_troca_tudo($p, $de, $para) { return str_replace($de, $para, $p); }
function gestor_incluir_biblioteca() {}
function hook_do_action() {}
function gestor_redirecionar_raiz() {}
function recursos_tag_js($p, $v) { return $p; }
require dirname(__DIR__, 2).'/gestor/bibliotecas/interface.php';
require dirname(__DIR__, 2).'/gestor/bibliotecas/interface-listar-tailwind.php';
$params = [
    'banco' => ['nome' => 'teste', 'campos' => ['nome', 'oculta'], 'id' => 'slug', 'status' => 'status', 'where' => "language='en'"],
    'tabela' => ['colunas' => [
        ['id' => 'nome', 'nome' => 'Nome', 'ordenar' => 'desc'],
        ['id' => 'oculta', 'nome' => 'Oculta', 'nao_visivel' => true, 'nao_ordenar' => true, 'nao_procurar' => true],
    ]],
];
$config = interface_listar_tailwind_configurar($params, ['registroInicial' => -2, 'registrosPorPagina' => -1]);
interface_listar_tailwind_finalizar($params);
$_REQUEST = ['draw' => 5, 'start' => -10, 'length' => '1e100', 'search' => ['value' => 'zz'],
    'columns' => [['data' => 'senha']], 'columnsExtraSearch' => ['senha'], 'order' => [['column' => 2, 'dir' => 'asc']]];
$result = interface_listar_ajax();
$legado = ['config' => $config, 'result' => $result, 'sql' => array_column($sql, 1), 'session' => $sessao, 'gestor' => $_GESTOR];

$simularIdiomas = true;
$_GESTOR['languages'] = ['pt-br', 'en', 'es'];
$_GESTOR['linguagem-codigo'] = 'pt-br';
$params['banco']['where'] = 'id_usuarios_dono IS NULL';
$params['banco']['listar_idiomas'] = true;
interface_listar_tailwind_finalizar($params);
$multilingue = $sessao;
$casos = [];
foreach([
    'todas' => ['', ''],
    'ingles' => ['en', ''],
    'buscaVazia' => ['en', 'inexistente'],
    'invalido' => ["en' inesperado", ''],
    'array' => [['en'], ''],
] as $nome => [$idioma, $busca]){
    $sql = [];
    $_POST = ['listLanguage' => $idioma];
    $_REQUEST = ['start' => 0, 'length' => 10, 'search' => ['value' => $busca]];
    $casos[$nome] = ['result' => interface_listar_ajax(), 'sql' => array_column($sql, 1)];
}
$_GESTOR['languages'] = ['pt-br'];
$unico = interface_listar_tailwind_configurar($params);
unset($params['banco']['listar_idiomas']);
$_GESTOR['languages'] = ['pt-br', 'en'];
interface_listar_tailwind_finalizar($params);
$sql = [];
$_POST['listLanguage'] = 'en';
interface_listar_ajax();
$acoes = [
    'certa' => interface_acao_where_idioma($params['banco'], 'pt-br')['where'],
    'outroIdioma' => interface_acao_where_idioma($params['banco'], 'en'),
    'array' => interface_acao_where_idioma($params['banco'], ['pt-br']),
    'tabelaSemIdioma' => interface_acao_where_idioma(['nome' => 'semIdioma'], 'pt-br'),
];
$_GET = ['listLanguage' => 'pt-br'];
$_GESTOR['modulo-id'] = $_GESTOR['modulo'];
$_GESTOR['modulo-registro-id'] = 'comum';
$_GESTOR['modulo-registro-status'] = 'I';
$bancoAcao = $params['banco'] + ['versao' => 'versao', 'data_modificacao' => 'data_modificacao'];
$updates = [];
interface_status_finalizar(['banco' => $bancoAcao, 'historico' => false]);
interface_excluir_finalizar(['banco' => $bancoAcao, 'historico' => false]);
$_GET['listLanguage'] = 'en';
interface_status_finalizar(['banco' => $bancoAcao, 'historico' => false]);
interface_excluir_finalizar(['banco' => $bancoAcao, 'historico' => false]);
echo json_encode($legado + ['multilingue' => $multilingue, 'casos' => $casos, 'unico' => $unico,
    'whereFechado' => interface_listar_where(['status' => 'status', 'where' => '0']),
    'semIdioma' => $sessao, 'semIdiomaSql' => array_column($sql, 1), 'acoes' => $acoes, 'updates' => $updates]);

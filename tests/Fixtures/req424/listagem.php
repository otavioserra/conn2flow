<?php
// REQ-424: configuração da listagem na sessão, com duas abas em idiomas diferentes. Processo isolado, sem banco real.
error_reporting(E_ALL & ~E_DEPRECATED); // a tabela legada converte false em array
$_GESTOR = ['modulo' => 'piloto', 'opcao' => 'listar', 'usuario-id' => 1, 'languages' => ['pt-br', 'en']];
$sessao = $sql = [];
function gestor_sessao_variavel($k, $v = null) { global $sessao; if ($v !== null) $sessao[$k] = $v; return $sessao[$k] ?? ''; }
function existe($v) { return !empty($v); }
function banco_escape_field($v) { return addslashes((string)$v); }
function banco_campos_virgulas($v) { return implode(',', $v); }
function banco_select($p) { return [['id' => 'x']]; }
function banco_select_name($c, $t, $e) {
    global $sql;
    $sql[] = $e;
    return $c === 'COUNT(*)' ? [['COUNT(*)' => 1]] : [['id' => 'x', 'status' => 'A', 'grupo' => 'g']];
}
function gestor_componente($p) { return ''; }
require dirname(__DIR__, 3) . '/gestor/bibliotecas/interface.php';
require dirname(__DIR__, 3) . '/gestor/bibliotecas/interface-listar-tailwind.php';
function gestor_framework_css_atual() { return ['modo' => 'tailwindcss']; }
function gestor_variaveis($p) { return $p['id']; }
require dirname(__DIR__, 3) . '/gestor/bibliotecas/modelo.php';
function recursos_tag_js($p, $v) { return $p; }
function gestor_asset_version() { return '1'; }
function gestor_incluir_biblioteca() {}
$_GESTOR['pagina#titulo'] = '';

function abrir($idioma, $tailwind) {
    global $_GESTOR;
    $_GESTOR['linguagem-codigo'] = $idioma;
    $p = ['banco' => ['nome' => 't', 'campos' => ['grupo'], 'id' => 'id', 'status' => 'status', 'where' => "language='$idioma'", 'order' => ''],
        'tabela' => ['rodape' => false, 'colunas' => [['id' => 'grupo', 'nome' => 'g', 'ordenar' => 'asc',
            'formatar' => ['id' => '', 'valor_substituir_por_rotulo' => [['valor' => 'g', 'rotulo' => $idioma === 'en' ? 'Group' : 'Grupo']]]]]]];
    if ($tailwind) interface_listar_tailwind_finalizar($p); else interface_listar_tabela($p);
}
function listar($idioma) {
    global $_GESTOR, $sql;
    $_GESTOR['linguagem-codigo'] = $idioma;
    $sql = [];
    $r = interface_listar_ajax();
    return [$r['data'][0]['grupo'], str_contains((string)end($sql), "language='en'") ? 'en' : 'pt-br'];
}

$saida = [];
foreach (['tailwind' => true, 'legado' => false] as $nome => $tailwind) {
    $sessao = [];
    // A tabela legada lê `columns` e `order` da sessão: vêm prontos de quem a configura.
    abrir('pt-br', true);
    abrir('en', true);
    if (!$tailwind) { abrir('pt-br', false); abrir('en', false); }
    $saida[$nome] = ['pt-br' => listar('pt-br'), 'en' => listar('en'), 'pt-br de novo' => listar('pt-br')];
}
// Tela aberta antes da atualização: só existe a chave antiga; depois, só a de outro idioma.
$sessao = [];
abrir('pt-br', true);
$config = end($sessao);
$sessao = ['piloto-listar-interface-1' => $config];
$saida['chave antiga'] = listar('pt-br');
$sessao = [];
abrir('en', true);
$saida['outro idioma'] = listar('pt-br');
echo json_encode($saida);

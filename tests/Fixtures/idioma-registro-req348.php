<?php
// REQ-348 — processo isolado: nunca conecta a banco real.
error_reporting(E_ALL);
$raiz = dirname(__DIR__, 2);

// Helpers de gestor.php extraídos pelo nome (gestor.php inteiro tem efeitos colaterais de bootstrap).
$gestor = file_get_contents($raiz.'/gestor/bibliotecas/gestor.php');
foreach (['gestor_idioma_registro', 'gestor_idioma_registro_url'] as $nome) {
    if (!preg_match('/^function '.$nome.'\(.*?^\}\R/ms', $gestor, $m)) { echo json_encode(['erro' => $nome]); exit(1); }
    eval($m[0]);
}

$_GESTOR = ['languages' => ['pt-br', 'en'], 'linguagem-codigo' => 'pt-br', 'opcao' => 'editar', 'modulo-id' => 'piloto',
    'modulo-registro-id' => 'home', 'modulo#piloto' => ['tabela' => ['nome' => 'paginas', 'id' => 'id', 'id_numerico' => 'id_paginas', 'status' => 'status']]];
$sql = [];
function gestor_asset_version() { return '1'; }
function banco_escape_field($v) { return addslashes((string)$v); }
function banco_campo_existe($campo, $tabela) { return $campo === 'language'; }
function banco_campos_virgulas($v) { return implode(',', $v); }
function banco_select_name($c, $t, $e) { global $sql; $sql[] = $e; return [[$c => 'valor']]; }
function gestor_framework_css_atual() { global $modoCss; return ['modo' => $modoCss ?? 'tailwindcss']; }
function gestor_variaveis($p) {
    $textos = ['record-language-editing' => 'Editando registro em: #idioma#', 'record-language-cloning' => 'Clonando registro em: #idioma#',
        'record-language-hint' => 'O painel continua no seu idioma.', 'record-language-name-en' => 'English'];
    return $textos[$p['id']] ?? '';
}
function modelo_var_troca_tudo($p, $de, $para) { return str_replace($de, $para, $p); }
function gestor_redirecionar_raiz() {}
require $raiz.'/gestor/bibliotecas/interface.php';

$saida = [];
foreach (['ausente' => null, 'valido' => 'en', 'painel' => 'pt-br', 'invalido' => 'fr', 'sqli' => "en' OR '1'='1", 'array' => ['en'], 'vazio' => ''] as $caso => $valor) {
    $_REQUEST = $valor === null ? [] : ['record_lang' => $valor];
    $saida['idioma'][$caso] = gestor_idioma_registro();
    $saida['url'][$caso] = gestor_idioma_registro_url('admin-paginas/editar/?id=home');
}
$saida['painelPreservado'] = $_GESTOR['linguagem-codigo'];

$_REQUEST = ['record_lang' => 'en'];
$saida['urlSemQuery'] = gestor_idioma_registro_url('https://c2f.test/admin-paginas/editar/');
$saida['urlComFragmento'] = gestor_idioma_registro_url('admin-paginas/editar/?id=home#aba');
$saida['urlJaTem'] = gestor_idioma_registro_url('admin-paginas/editar/?id=home&record_lang=en');

$saida['valor'] = interface_modulo_variavel_valor(['variavel' => 'nome']);
$saida['sqlCarregar'] = end($sql);
$saida['duplicidade'] = interface_verificar_campos(['campo' => 'caminho', 'valor' => 'x/', 'language' => true]);
$saida['sqlDuplicidade'] = end($sql);

$saida['avisoEditar'] = interface_idioma_registro_aviso();
$_GESTOR['opcao'] = 'clonar';
$saida['avisoClonar'] = interface_idioma_registro_aviso();
$modoCss = 'fomantic';
$saida['avisoLegado'] = interface_idioma_registro_aviso();
$modoCss = 'tailwindcss';
$_GESTOR['opcao'] = 'listar';
$saida['avisoListar'] = interface_idioma_registro_aviso();
$_GESTOR['opcao'] = 'editar';
$_REQUEST = [];
$saida['avisoMesmoIdioma'] = interface_idioma_registro_aviso();
$_REQUEST = ['record_lang' => '<script>'];
$saida['avisoInvalido'] = interface_idioma_registro_aviso();
$saida['painelFinal'] = $_GESTOR['linguagem-codigo'];

echo json_encode($saida, JSON_UNESCAPED_UNICODE);

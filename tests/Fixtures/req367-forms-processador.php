<?php
// REQ-367 — processo isolado: POST direto em formulario_processador(), sem banco nem frontend.
error_reporting(E_ALL);
$raiz = $argv[1];
$_GESTOR = ['linguagem-codigo' => 'pt-br', 'url-raiz' => '/'];
$_CONFIG = ['formularios-maximo-cadastros' => 100, 'formularios-maximo-cadastros-simples' => 100, 'captcha-provider' => 'none'];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$gravado = null;
$schema = [];

$variaveis = [];
foreach (json_decode(file_get_contents($raiz . '/modulos/forms/forms.json'), true)['resources']['pt-br']['variables'] as $v) $variaveis[$v['id']] = $v['value'];

function gestor_asset_version() { return '1'; }
function gestor_incluir_biblioteca() {}
function gestor_captcha_validar() { return true; }
function gestor_componente() { global $raiz; return file_get_contents($raiz . '/resources/pt-br/components/form-ui/form-ui.html'); }
function gestor_variaveis($p) { global $variaveis; return ($p['modulo'] ?? '') === 'forms' ? ($variaveis[$p['id']] ?? '') : ''; }
function gestor_sessao_variavel() { return null; }
function ip_get() { return '127.0.0.1'; }
function banco_escape_field($v) { return $v; }
function banco_select($p) {
	global $schema;
	return $p['tabela'] === 'forms' ? ['name' => 'Teste', 'fields_schema' => json_encode($schema), 'status' => 'A'] : null;
}
function banco_identificador($p) { return 'id'; }
function banco_insert_name() {}
function banco_insert_name_campo() {}
function banco_insert_name_campos() { return []; }
function banco_last_id() { return 1; }
function banco_delete() {}
function banco_update() {}
function banco_update_campo($campo, $valor) { global $gravado; if ($campo === 'fields_values') $gravado = json_decode($valor, true); }
function banco_update_executar() {}

require_once $raiz . '/bibliotecas/modelo.php';
require_once $raiz . '/bibliotecas/formulario.php';

// Cada caso: [campo do schema, valor enviado (null = ausente do POST)].
$r = [];
foreach (json_decode(file_get_contents($argv[2]), true) as $nome => [$campo, $valor]) {
	$schema = ['fields' => [$campo + ['name' => 'doc', 'label' => 'Documento']], 'email' => ['enabled' => false]];
	$_POST = ['_formId' => 'teste', 'timestamp' => time()];
	if ($valor !== null) $_POST['doc'] = $valor;
	$gravado = null;
	$_GESTOR['ajax-json'] = null;
	formulario_processador();
	$r[$nome] = [
		'status' => $_GESTOR['ajax-json']['status'] ?? null,
		'message' => $_GESTOR['ajax-json']['message'] ?? null,
		'gravado' => $gravado['fields'][0]['value'] ?? null,
	];
}

echo json_encode($r, JSON_UNESCAPED_UNICODE);

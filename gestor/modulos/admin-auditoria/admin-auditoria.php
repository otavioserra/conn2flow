<?php
/**
 * Auditoria: consulta somente leitura do registro consolidado das ações administrativas (REQ-444 / BATCH-454).
 *
 * Os eventos, a redação e o filtro da instalação vivem em `bibliotecas/auditoria.php`. Aqui não há escrita, exportação nem remoção: o
 * único pedido aceito é `eventos`. Só quem tem o módulo entra, na página e no AJAX.
 */

global $_GESTOR;

require_once __DIR__ . '/../../bibliotecas/auditoria.php';

$_GESTOR['modulo-id']							=	'admin-auditoria';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']]		=	json_decode(file_get_contents(__DIR__ . '/admin-auditoria.json'), true);

// ==== Auxiliares

/** Texto do módulo; o prefixo `aud-` evita colidir com o id de uma variável do projeto. Sem ele, `$padrao`. */
function admin_auditoria_var($id, $padrao = ''){
	$texto = (string)gestor_variaveis(Array('modulo' => 'admin-auditoria', 'id' => 'aud-'.$id));

	return $texto !== '' ? $texto : $padrao;
}

/** O módulo continua sendo de quem pede? A entrada já foi conferida pelo roteador. */
function admin_auditoria_permitido(){
	return (bool)gestor_acesso(false, 'admin-auditoria');
}

/** Rótulo de um valor do evento, no idioma da tela. */
function admin_auditoria_rotulo($grupo, $valor){
	return $valor === '' ? '' : admin_auditoria_var($grupo.'-'.$valor, $valor);
}

/** Evento no formato da tela, já com os rótulos. Texto sem escape: o JS só usa `textContent`. */
function admin_auditoria_item($item){
	$autor = admin_auditoria_rotulo('autor', $item['autor_tipo']);
	if($item['autor_id'] > 0){
		$autor = str_replace(Array('#nome#', '#id#'), Array($item['autor_nome'] !== '' ? $item['autor_nome'] : admin_auditoria_var('autor-removido'), (string)$item['autor_id']), admin_auditoria_var('autor-conta-modelo'));
	}

	return Array(
		'uid' => $item['uid'],
		'horario' => $item['horario'],
		'classe' => admin_auditoria_rotulo('classe', $item['classe']),
		'acao' => admin_auditoria_rotulo('acao', $item['acao']),
		'resultado' => $item['resultado'],
		'resultado_rotulo' => admin_auditoria_rotulo('resultado', $item['resultado']),
		'codigo' => $item['codigo'],
		'canal' => admin_auditoria_rotulo('canal', $item['canal']),
		'autor' => $autor,
		'recurso' => trim(admin_auditoria_rotulo('recurso', $item['recurso_tipo']).' '.$item['recurso_id']),
		'diferenca' => array_map(static fn($campo) => Array(
			'campo' => admin_auditoria_rotulo('campo', $campo['campo']),
			'valores' => implode(', ', $campo['valores']),
		), $item['diferenca']),
	);
}

/** Resposta de erro, com o código HTTP. */
function admin_auditoria_erro($http, $idVariavel){
	global $_GESTOR;
	http_response_code($http);
	$_GESTOR['ajax-json'] = Array('status' => 'Erro', 'message' => admin_auditoria_var($idVariavel));
}

/** Opções de um filtro. */
function admin_auditoria_opcoes($grupo, $valores){
	return implode('', array_map(static fn($valor) => '<option value="'.$valor.'">'.gestor_texto_html(admin_auditoria_rotulo($grupo, $valor)).'</option>', $valores));
}

// ==== Interface

function admin_auditoria_painel(){
	global $_GESTOR;

	$p = &$_GESTOR['pagina'];
	if(!admin_auditoria_permitido()){
		http_response_code(403);
		foreach(Array('consulta', 'atualizar') as $bloco) $p = modelo_tag_del($p, '<!-- '.$bloco.' < -->', '<!-- '.$bloco.' > -->');
		$p = modelo_var_troca_tudo($p, '#disponivel#', '0');
		return;
	}
	$p = modelo_tag_del($p, '<!-- negado < -->', '<!-- negado > -->');
	gestor_pagina_javascript_incluir();

	$avisos = Array();
	$disponivel = auditoria_disponivel();
	try {
		if($disponivel){
			$resumo = auditoria_resumo();
			if(!$resumo['identificada']) $avisos[] = admin_auditoria_var('aviso-sem-identificador');
			if($resumo['sem_instalacao']) $avisos[] = str_replace('#total#', (string)$resumo['sem_instalacao'], admin_auditoria_var('aviso-eventos-sem-instalacao'));
			if($resumo['alem_do_prazo']) $avisos[] = str_replace(Array('#total#', '#dias#'), Array((string)$resumo['alem_do_prazo'], (string)$resumo['retencao_dias']), admin_auditoria_var('aviso-alem-do-prazo'));
		}
	} catch (Throwable $e) {
		$disponivel = false;
	}
	if(!$disponivel) $avisos[] = admin_auditoria_var('msg-indisponivel');

	$p = modelo_var_troca_tudo($p, '#disponivel#', $disponivel ? '1' : '0');
	$p = modelo_var_troca_tudo($p, '#avisos#', implode('', array_map(static fn($texto) => '<p class="c2fc-alerta c2fc-alerta-aviso">'.gestor_texto_html($texto).'</p>', $avisos)));
	$p = modelo_var_troca_tudo($p, '#opcoes_classe#', admin_auditoria_opcoes('classe', AUDITORIA_CLASSES));
	$p = modelo_var_troca_tudo($p, '#opcoes_resultado#', admin_auditoria_opcoes('resultado', AUDITORIA_RESULTADOS));
	$p = modelo_var_troca_tudo($p, '#opcoes_canal#', admin_auditoria_opcoes('canal', AUDITORIA_CANAIS));
	$p = modelo_var_troca_tudo($p, '#nota_fuso#', gestor_texto_html(str_replace('#fuso#', date_default_timezone_get(), admin_auditoria_var('nota-fuso'))));
}

// ==== AJAX

function admin_auditoria_ajax_eventos(){
	global $_GESTOR;

	try {
		$lista = auditoria_listar(array_intersect_key($_POST, array_flip(Array('classe', 'resultado', 'canal', 'autor', 'data_de', 'data_ate', 'pagina'))) + Array('por_pagina' => 20));
	} catch (Throwable $e) {
		admin_auditoria_erro(503, 'msg-indisponivel');
		return;
	}
	$lista['itens'] = array_map('admin_auditoria_item', $lista['itens']);
	$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => $lista);
}

/** Só `eventos`, por POST. O despacho genérico da interface (`listar` e outros) fica de fora: aqui ele não tem o que fazer. */
function admin_auditoria_ajax(){
	global $_GESTOR;

	if(!admin_auditoria_permitido()){ admin_auditoria_erro(403, 'msg-negado'); return; }
	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){
		header('Allow: POST');
		admin_auditoria_erro(405, 'msg-pedido-invalido');
		return;
	}
	if(($_GESTOR['ajax-opcao'] ?? '') !== 'eventos'){ admin_auditoria_erro(400, 'msg-pedido-invalido'); return; }

	admin_auditoria_ajax_eventos();
}

function admin_auditoria_start(){
	global $_GESTOR;

	gestor_incluir_bibliotecas();

	if($_GESTOR['ajax']){
		interface_ajax_iniciar();
		admin_auditoria_ajax();
	} else {
		interface_iniciar();
		if($_GESTOR['opcao'] === 'painel') admin_auditoria_painel();
		interface_finalizar();
	}
}

if(!defined('CONN2FLOW_DISABLE_MODULE_START')) admin_auditoria_start();


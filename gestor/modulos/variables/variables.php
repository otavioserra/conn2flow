<?php

global $_GESTOR;

$_GESTOR['modulo-id'] = 'variables';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/variables.json'), true);

// ===== Interfaces Auxiliares



// ===== Interfaces Principais

function variables_raiz(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do 
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Gravar Atualizações no Banco
	
	if(isset($_GESTOR['atualizar-banco'])){
		// ===== Interface de administração da configuração salvar.
		
		gestor_incluir_biblioteca('configuracao');
		
		// ===== REQ-413: os textos de um módulo sensível, em qualquer idioma, só mudam por quem tem o módulo.
		
		require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
		autoridade_catalogo_tela('modulos', $id, function() use ($id, $modulo){
			global $_GESTOR;
			
			// A recusa do formulário incompleto tem aviso próprio e não grava nada. Escrita que falha desfaz as demais.
			$salvo = configuracao_administracao_salvar(Array(
				'modulo' => $id,
				'linguagemCodigo' => $_GESTOR['linguagem-codigo'],
				'tabela' => $modulo['tabela'],
			));
			
			return $salvo['motivo'] !== 'gravacao';
		}, false, true);
		
		// ===== Reler URL.
		
		gestor_redirecionar($_GESTOR['modulo-id'].'/?'.$modulo['tabela']['id'].'='.(isset($id_novo) ? $id_novo : $id));
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Selecionar dados do banco de dados
	
	$retorno_bd = banco_select_editar
	(
		banco_campos_virgulas(Array(
			'nome',
			$modulo['tabela']['status'],
			$modulo['tabela']['versao'],
			$modulo['tabela']['data_criacao'],
			$modulo['tabela']['data_modificacao'],
		))
		,
		$modulo['tabela']['nome'],
		"WHERE ".$modulo['tabela']['id']."='".$id."'"
		." AND ".$modulo['tabela']['status']."!='D'"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
	);
	
	if($_GESTOR['banco-resultado']){
		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',gestor_texto_html($nome));
		
		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
		
		// ===== Interface de administração da configuração.
		
		gestor_incluir_biblioteca('configuracao');
		
		configuracao_administracao(Array(
			'modulo' => $id,
			'linguagemCodigo' => $_GESTOR['linguagem-codigo'],
			'marcador' => '<!-- configuracao-administracao -->',
		));
		
		require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
		$_GESTOR['pagina'] = autoridade_textos_aviso($id).$_GESTOR['pagina'];
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Interface alteracoes finalizar opções
	
	$_GESTOR['interface'][$_GESTOR['interface-opcao']]['finalizar'] = Array(
		'id' => $id,
		'metaDados' => $metaDados,
		'banco' => Array(
			'nome' => $modulo['tabela']['nome'],
			'id' => $modulo['tabela']['id'],
			'status' => $modulo['tabela']['status'],
		),
		// req-144 / BATCH-147: esta tela NÃO é um CRUD de módulos — ela edita as VARIÁVEIS de um
		// módulo, e a inclusão de variável já acontece dentro dela (o card `adicionar` de
		// `configuracao_administracao`). Os quatro botões que existiam aqui vieram por cópia do
		// scaffold CRUD e apontavam todos para a tabela `modulos`:
		//
		//   adicionar -> `variables/adicionar/`  : página que nunca existiu (404/redirect)
		//   editar    -> `variables/editar/`     : página que nunca existiu, e redundante — esta tela
		//                                          JÁ é a de edição (`interface-opcao = alteracoes`)
		//   status    -> `?opcao=status`         : DESATIVAVA o módulo inteiro (`modulos.status = 'I'`)
		//   excluir   -> `?opcao=excluir`        : EXCLUÍA o módulo inteiro (`modulos.status = 'D'`)
		//
		// Os dois últimos são o achado grave: um clique em "Excluir" na tela de variáveis do
		// `usuarios-perfis` apagava o módulo `usuarios-perfis`. Criar as páginas faltantes teria
		// mantido de pé duas ações destrutivas que esta tela nunca deveria oferecer.
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'nao-vazio',
					'campo' => 'ids-obrigatorios',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-id-label')),
				),
			),
            'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'module',
					'nome' => 'modulo',
					'procurar' => true,
					'selectClass' => 'three column gestorModule',
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-module-placeholder')),
					'tabela' => Array(
						'nome' => 'modulos',
						'campo' => 'nome',
						'id_numerico' => 'id',
						'id_selecionado' => $id,
						'where' => "modulo_grupo_id!='bibliotecas' AND language='".$_GESTOR['linguagem-codigo']."'",
					),
				),
			)
		)
	);
}

function variables_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

    switch($_GESTOR['opcao']){
		case 'variables': 
            $_GESTOR['modulo-registro-padrao-id'] = 'variables';
			$_GESTOR['interface-opcao'] = 'alteracoes';
		break;
	}
	
	switch($_GESTOR['opcao']){
		case 'listar':
			
		break;
	}
}

// ==== Ajax

function variables_ajax_opcao(){
    global $_GESTOR;

    $modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];

    // ===== Lógica

    $payload = [];

    // ===== Dados de Retorno

    if(true){
        $_GESTOR['ajax-json'] = Array(
            'payload' => $payload,
            'status' => 'Ok',
        );
    } else {
        $_GESTOR['ajax-json'] = Array(
            'error' => 'Error msg'
        );
    }
}

// ==== Start

function variables_start(){
    global $_GESTOR;

    gestor_incluir_bibliotecas();

    if($_GESTOR['ajax']){
        interface_ajax_iniciar();

        switch($_GESTOR['ajax-opcao']){
            case 'opcao': variables_ajax_opcao(); break;
        }

        interface_ajax_finalizar();
    } else {
        variables_interfaces_padroes();

        interface_iniciar();

        switch($_GESTOR['opcao']){
            case 'variables': variables_raiz(); break;
        }

        interface_finalizar();
    }
}

variables_start();

?>

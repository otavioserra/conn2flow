<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'usuarios-perfis';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/usuarios-perfis.json'), true);

function usuarios_perfis_filtrar_catalogo($evento, $linhas, $acao, $perfil = null){
	global $_GESTOR;
	gestor_incluir_biblioteca('hooks');
	return hook_apply_filters('usuarios-perfis', $evento, $linhas ?: [], [
		'acao' => $acao,
		'perfil' => $perfil,
		'linguagem' => $_GESTOR['linguagem-codigo'],
	]);
}

/** Filtro de HTML de extensão dentro do formulário. Listeners escapam seus próprios dados. */
function usuarios_perfis_opcoes_extra_render($perfil, $modulo, $acao): string {
	gestor_incluir_biblioteca('hooks');
	$html = hook_apply_filters('usuarios-perfis', 'modulo.opcoes-extra.render', '', $perfil, $modulo, $acao);
	return is_string($html) ? $html : '';
}

/** O catálogo já passou por modulos.validar-gravacao; o POST contém dados brutos. */
function usuarios_perfis_opcoes_extra_salvar($perfil, array $modulos, array $post): void {
	gestor_incluir_biblioteca('hooks');
	if (!hook_has_actions('usuarios-perfis', 'modulo.opcoes-extra.salvar')) return;

	foreach (array_unique(array_column($modulos, 'id')) as $modulo) {
		hook_do_action('usuarios-perfis', 'modulo.opcoes-extra.salvar', $perfil, $modulo, $post);
	}
}

/**
 * REQ-405: executa a mudança do perfil com a autoridade do operador (`autoridade_perfil_mudar()`).
 *
 * Na recusa nada é gravado e o aviso fica na sessão para a próxima página.
 *
 * @param string $perfil Identificador atual; vazio cria.
 * @param string $acao `criar`, `editar`, `situacao` ou `excluir`, para a auditoria.
 * @param callable $escrever `fn(int[] $ids): array{ok:bool,code?:string,perfil?:string}`; grava só nessas linhas.
 * @param int $linha Chave numérica da linha que a tela abriu.
 * @return bool True quando gravou.
 */
function usuarios_perfis_mudar($perfil, $acao, $escrever, $linha = 0){
	global $_GESTOR;
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
	require_once __DIR__.'/../../bibliotecas/cadastro-publico.php';
	
	// REQ-380: a prévia passa por aqui com a mesma escrita e as mesmas guardas, e a transação é desfeita no fim.
	$previa = isset($_GESTOR['usuarios-perfis-previa']);
	$permissoes = Array();
	$gravar = $escrever;
	$escrever = function($ids) use ($gravar, $acao, $perfil, $previa, &$permissoes){
		// Sob a trava: o que está gravado ainda é o que o formulário mostrou. O perfil padrão tem versão própria.
		if($acao === 'editar' && (!is_string($_REQUEST['perfil_versao'] ?? null) || !hash_equals(usuarios_perfis_versao($perfil), $_REQUEST['perfil_versao']))) return Array('ok' => false, 'code' => 'FORMULARIO_OBSOLETO');
		if($previa) $permissoes = usuarios_perfis_permissoes($perfil);
		return $gravar($ids);
	};
	
	$operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);
	// Por fora da decisão de autoridade: a recusa dela vem antes da do perfil padrão. Tudo na mesma trava e transação.
	$resultado = autoridade_executar(function() use ($operador, $perfil, $escrever, $linha, $previa, &$permissoes){
		$antes = cadastro_publico_perfis_padrao_ativos();
		$aceitos = cadastro_publico_perfis_padrao_aceitos();
		$retorno = autoridade_perfil_mudar($operador, (string)$perfil, $escrever, (int)$linha);
		if(($retorno['ok'] ?? null) !== true) return $retorno;
		$depois = cadastro_publico_perfis_padrao_ativos();
		$aindaAceitos = cadastro_publico_perfis_padrao_aceitos();
		if(in_array(false, Array($antes, $depois, $aceitos, $aindaAceitos), true)) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
		
		$orfaos = array_keys(array_diff_key($antes, $depois));
		if($orfaos) return Array('ok' => false, 'code' => 'PADRAO_UNICO', 'idiomas' => $orfaos);
		// Permissão administrativa no perfil padrão faz o cadastro recusá-lo: equivale a ficar sem ele. O que já não era aceito segue editável.
		$perdidos = array_keys(array_diff_key($aceitos, $aindaAceitos));
		
		if($perdidos) return Array('ok' => false, 'code' => 'PADRAO_PRIVILEGIADO', 'idiomas' => $perdidos);
		
		return $previa ? $retorno + usuarios_perfis_previa_calcular($permissoes, (string)($retorno['perfil'] ?? $perfil)) : $retorno;
	}, Array('administrador', 'publicador'), $previa);
	
	if($previa){
		$_GESTOR['usuarios-perfis-previa'] = $resultado;
		return false;
	}
	
	$alvo = $resultado['perfil'] ?? $perfil;
	
	if($resultado['ok']){
		if(isset($resultado['padrao'])) autoridade_auditar('padrao-alterado', Array('operador' => $operador, 'alvo' => $alvo) + $resultado['padrao']);
		autoridade_auditar('perfil-alterado', Array('operador' => $operador, 'alvo' => $alvo, 'acao' => $acao));
		return true;
	}
	
	autoridade_auditar('perfil-recusado', Array('operador' => $operador, 'alvo' => $alvo, 'acao' => $acao, 'motivo' => strtolower($resultado['code'])));
	interface_alerta(Array('redirect' => true, 'msg' => usuarios_perfis_recusa_mensagem($resultado)));
	
	return false;
}

/** Permissões gravadas para o identificador. @return array{modulo:string[],operacao:string[]} */
function usuarios_perfis_permissoes($perfil){
	$perfil = banco_escape_field((string)$perfil);
	$permissoes = Array();
	foreach(Array('modulo' => 'usuarios_perfis_modulos', 'operacao' => 'usuarios_perfis_modulos_operacoes') as $coluna => $tabela){
		$permissoes[$coluna] = $perfil === '' ? Array() : array_map('strval', array_column(autoridade_linhas("SELECT DISTINCT ".$coluna." FROM ".$tabela." WHERE perfil='".$perfil."'"), $coluna));
		sort($permissoes[$coluna], SORT_STRING);
	}
	
	return $permissoes;
}

/**
 * REQ-380: versão do que a tela de edição mostra do perfil, em todos os idiomas.
 *
 * O perfil padrão fica fora: tem versão própria (`padrao_versao`), e trocá-lo em outra tela não invalida esta.
 */
function usuarios_perfis_versao($perfil){
	$linhas = autoridade_linhas("SELECT id_usuarios_perfis, id, nome, status, pagina_inicial, max_sub_users, sub_users_active FROM usuarios_perfis WHERE id='"
		.banco_escape_field((string)$perfil)."' AND status!='D' ORDER BY id_usuarios_perfis");
	
	return hash('sha256', (string)json_encode(Array($linhas, usuarios_perfis_permissoes($perfil)), JSON_INVALID_UTF8_SUBSTITUTE));
}

/** Campo oculto da prévia e da versão. Vem do PHP para valer também em página personalizada. */
function usuarios_perfis_previa_campo($perfil = ''){
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
	try {
		$versao = $perfil === '' ? '' : usuarios_perfis_versao($perfil);
	} catch(AutoridadeIndisponivelException $erro){
		$versao = ''; // Sem a versão, o salvamento é recusado.
	}
	
	return '<input type="hidden" name="perfil_versao" value="'.$versao.'" data-perfil-previa="'.htmlspecialchars(usuarios_perfis_padrao_texto('preview-unavailable'), ENT_QUOTES, 'UTF-8').'">';
}

/** O que mudou nas permissões e quantas contas isso alcança, lido dentro da transação que será desfeita. */
function usuarios_perfis_previa_calcular($antes, $perfil){
	$depois = usuarios_perfis_permissoes($perfil);
	$diferencas = Array();
	foreach($depois as $coluna => $itens){
		$diferencas[$coluna] = Array('incluir' => array_values(array_diff($itens, $antes[$coluna] ?? Array())), 'retirar' => array_values(array_diff($antes[$coluna] ?? Array(), $itens)));
	}
	
	// Membro de equipe só usa o que o titular tem: a mudança no perfil do titular também o alcança.
	$doPerfil = "id_usuarios_perfis IN (SELECT id_usuarios_perfis FROM usuarios_perfis WHERE id='".banco_escape_field($perfil)."' AND status!='D')";
	$contas = autoridade_linhas("SELECT SUM(CASE WHEN status='A' THEN 1 ELSE 0 END) AS ativas, SUM(CASE WHEN status!='A' THEN 1 ELSE 0 END) AS suspensas,"
		." SUM(CASE WHEN ".$doPerfil." THEN 0 ELSE 1 END) AS equipe FROM usuarios WHERE status!='D' AND (".$doPerfil
		." OR id_usuarios_pai IN (SELECT id_usuarios FROM usuarios WHERE status!='D' AND ".$doPerfil."))");
	
	return Array('diferencas' => $diferencas, 'contas' => array_map('intval', $contas[0] ?? Array()) + Array('ativas' => 0, 'suspensas' => 0, 'equipe' => 0));
}

/**
 * Prévia do salvamento (AJAX): executa a mesma função que grava, com o mesmo formulário, e desfaz.
 *
 * `mensagem` vem pronta e escapada: o diálogo só interpreta ênfase e quebra de linha.
 */
function usuarios_perfis_ajax_previa(){
	global $_GESTOR;
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
	
	$recusar = function($mensagem) use (&$_GESTOR){ $_GESTOR['ajax-json'] = Array('status' => 'Ok', 'recusa' => $mensagem); };
	$opcao = $_GESTOR['opcao'];
	if($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($opcao, Array('adicionar', 'editar'), true)) return $recusar(autoridade_mensagem('FORBIDDEN'));
	
	// As telas redirecionam nestes dois casos; aqui a resposta é a mensagem, e o que foi digitado fica na página.
	$nome = $_REQUEST['nome'] ?? '';
	if(!is_string($nome) || strlen($nome) < 3 || strlen($nome) > 255) return $recusar(strtr((string)gestor_variaveis(Array('modulo' => 'interface', 'id' => 'validation-min-max-length')),
		Array('#label#' => (string)gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'form-name-label')), '#min#' => '3', '#max#' => '255')));
	if($opcao === 'editar'){
		$id = $_REQUEST['_gestor-registro-id'] ?? '';
		$_GESTOR['modulo-registro-id'] = banco_escape_field(is_string($id) ? $id : '');
		if(!banco_select(Array('unico' => true, 'tabela' => 'usuarios_perfis', 'campos' => Array('id'), 'extra' => "WHERE id='".$_GESTOR['modulo-registro-id']."' AND status!='D' AND language='".banco_escape_field(gestor_idioma_registro())."'"))) return $recusar(autoridade_mensagem('REGISTRO_INEXISTENTE'));
	}
	
	$_GESTOR['usuarios-perfis-previa'] = Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
	$_GESTOR[$opcao === 'editar' ? 'atualizar-banco' : 'adicionar-banco'] = true;
	$opcao === 'editar' ? usuarios_perfis_editar() : usuarios_perfis_adicionar();
	$resultado = $_GESTOR['usuarios-perfis-previa'];
	if(!$resultado['ok']) return $recusar(usuarios_perfis_recusa_mensagem($resultado));
	
	$linhas = usuarios_perfis_previa_linhas($resultado['diferencas']);
	$contas = $resultado['contas'];
	$valores = Array('#total#' => $contas['ativas'] + $contas['suspensas'], '#ativas#' => $contas['ativas'], '#suspensas#' => $contas['suspensas'], '#equipe#' => $contas['equipe']);
	$texto = function($id) use ($valores){ return htmlspecialchars(usuarios_perfis_padrao_texto($id, $valores), ENT_QUOTES, 'UTF-8'); };
	$rodape = $texto('preview-accounts').($contas['equipe'] ? ' '.$texto('preview-accounts-team') : '');
	$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'mudou' => (bool)$linhas, 'diferencas' => $resultado['diferencas'], 'contas' => $contas,
		'mensagem' => implode('<br>', $linhas).'<br><br>'.$rodape, 'titulo' => usuarios_perfis_padrao_texto('preview-title'), 'salvar' => usuarios_perfis_padrao_texto('preview-save'));
}

/** Diferenças com os nomes do idioma do registro, inclusive dos itens que um projeto acrescenta ao catálogo. */
function usuarios_perfis_previa_linhas($diferencas){
	$idioma = " AND language='".banco_escape_field(gestor_idioma_registro())."'";
	$catalogos = Array(
		'modulo' => usuarios_perfis_filtrar_catalogo('modulos.listar', banco_select_name('id,nome', 'modulos', "WHERE status!='D'".$idioma), 'editar'),
		'operacao' => usuarios_perfis_filtrar_catalogo('operacoes.listar', banco_select_name('id,nome,modulo_id', 'modulos_operacoes', "WHERE status!='D'".$idioma), 'editar'),
	);
	$modulos = array_column($catalogos['modulo'], 'nome', 'id');
	$nomes = Array('modulo' => $modulos, 'operacao' => Array());
	foreach($catalogos['operacao'] as $operacao){
		$modulo = $modulos[$operacao['modulo_id'] ?? ''] ?? '';
		$nomes['operacao'][$operacao['id']] = ($modulo !== '' ? $modulo.': ' : '').$operacao['nome'];
	}
	
	$linhas = Array();
	foreach(Array('modulo' => 'modules', 'operacao' => 'operations') as $coluna => $tipo){
		foreach(Array('incluir' => 'added', 'retirar' => 'removed') as $sentido => $sufixo){
			$itens = array_map(function($id) use ($nomes, $coluna){ return $nomes[$coluna][$id] ?? $id; }, $diferencas[$coluna][$sentido]);
			if(!$itens) continue;
			sort($itens, SORT_STRING | SORT_FLAG_CASE);
			$linhas[] = '<b>'.htmlspecialchars(usuarios_perfis_padrao_texto('preview-'.$tipo.'-'.$sufixo), ENT_QUOTES, 'UTF-8').'</b> '.htmlspecialchars(implode(', ', $itens), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}
	}
	
	return $linhas;
}

/** Texto da recusa: as do perfil padrão são deste módulo; as demais, da autoridade administrativa. */
function usuarios_perfis_recusa_mensagem($resultado){
	$textos = Array(
		'PADRAO_OBSOLETO' => 'default-profile-refused-stale',
		'PADRAO_INELEGIVEL' => 'default-profile-refused-ineligible',
		'PADRAO_SEM_CONFIRMACAO' => 'default-profile-refused-unconfirmed',
		'PADRAO_UNICO' => 'default-profile-refused-only',
		'PADRAO_PRIVILEGIADO' => 'default-profile-refused-privileged',
	);
	if(!isset($textos[$resultado['code']])) return autoridade_mensagem($resultado['code']);
	
	return usuarios_perfis_padrao_texto($textos[$resultado['code']], Array('#idioma#' => implode(', ', array_map('usuarios_perfis_idioma_nome', $resultado['idiomas'] ?? Array()))));
}

function usuarios_perfis_idioma_nome($idioma){
	require_once __DIR__.'/../../bibliotecas/idiomas.php';
	
	return idiomas_rotulo((string)$idioma, function($id){ return gestor_variaveis_globais(Array('id' => $id)); });
}

/** Texto do módulo com os marcadores trocados de uma vez: um nome de perfil não é lido como marcador. */
function usuarios_perfis_padrao_texto($id, $valores = Array()){
	global $_GESTOR;
	
	return strtr((string)gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $id)), $valores);
}

/**
 * REQ-410: o que o operador pediu sobre o perfil padrão: `marcar`, `desmarcar` ou vazio.
 *
 * Só é pedido o que difere do que a tela mostrou. Salvar outros campos nunca mexe no padrão, nem quando ele mudou nesse meio tempo.
 */
function usuarios_perfis_padrao_pedido($linha, $idioma){
	require_once __DIR__.'/../../bibliotecas/cadastro-publico.php';
	// Página personalizada antes da REQ-410 não envia a versão: compara com o banco, e a troca é recusada sem a confirmação.
	$versao = $_REQUEST['padrao_versao'] ?? cadastro_publico_perfil_padrao_estado($idioma)['versao'];
	$mostrado = (int)$linha > 0 && $versao === $idioma.':'.(int)$linha;
	$marcado = ($_REQUEST['padrao'] ?? '') === 'on';
	
	return $marcado === $mostrado ? '' : ($marcado ? 'marcar' : 'desmarcar');
}

/** Grava o pedido na linha do idioma. Chamar por último na escrita: a elegibilidade é a do perfil como ele ficou. */
function usuarios_perfis_padrao_aplicar($pedido, $linha, $idioma){
	$versao = is_string($_REQUEST['padrao_versao'] ?? null) ? $_REQUEST['padrao_versao'] : '';
	if($pedido === 'marcar'){
		if(($_REQUEST['padrao_confirmado'] ?? '') !== '1') return Array('ok' => false, 'code' => 'PADRAO_SEM_CONFIRMACAO');
		
		return cadastro_publico_perfil_padrao_trocar($linha, $idioma, $versao);
	}
	
	// Sem substituto, só sai o padrão que já não valia (inativo): `usuarios_perfis_mudar()` recusa os demais.
	$estado = cadastro_publico_perfil_padrao_estado($idioma);
	if(!$estado['ok']) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
	if($versao !== $estado['versao']) return Array('ok' => false, 'code' => 'PADRAO_OBSOLETO');
	
	return banco_update('padrao=NULL', 'usuarios_perfis', 'WHERE id_usuarios_perfis='.(int)$linha) === false
		? Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL') : Array('ok' => true, 'code' => 'OK', 'anteriores' => Array((int)$linha));
}

/** Campo do perfil padrão: situação de cada idioma, o que a troca faz e a versão mostrada. */
function usuarios_perfis_padrao_tela($pagina, $linha, $idioma){
	global $_GESTOR;
	require_once __DIR__.'/../../bibliotecas/cadastro-publico.php';
	
	$html = function($texto){ return str_replace('@[[', '&#64;[[', htmlspecialchars((string)$texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')); };
	$item = modelo_tag_val($pagina, '<!-- padrao-idioma < -->', '<!-- padrao-idioma > -->');
	$itens = '';
	$atual = null;
	$idiomas = array_unique(array_merge(Array($idioma), $_GESTOR['languages'] ?? Array()));
	foreach($idiomas as $codigo){
		$estado = cadastro_publico_perfil_padrao_estado($codigo);
		if($codigo === $idioma) $atual = $estado;
		$nomes = implode(', ', array_column($estado['perfis'], 'nome'));
		$texto = usuarios_perfis_padrao_texto('default-profile-'.Array('unico' => 'current', 'ausente' => 'none', 'ambiguo' => 'ambiguous', 'indisponivel' => 'unavailable')[$estado['situacao']],
			Array('#idioma#' => usuarios_perfis_idioma_nome($codigo), '#perfis#' => $nomes));
		if($estado['situacao'] === 'unico' && !$estado['valido']) $texto .= ' '.usuarios_perfis_padrao_texto('default-profile-unusable');
		$itens .= str_replace('#padrao-situacao#', $html($texto), $item);
	}
	
	$mostrado = $atual['situacao'] === 'unico' && (int)$atual['perfis'][0]['id_usuarios_perfis'] === (int)$linha;
	$valores = Array('#idioma#' => usuarios_perfis_idioma_nome($idioma),
		'#atual#' => $atual['perfis'] ? implode(', ', array_column($atual['perfis'], 'nome')) : usuarios_perfis_padrao_texto('default-profile-nobody'));
	$pagina = modelo_tag_in($pagina, '<!-- padrao-idioma < -->', '<!-- padrao-idioma > -->', $itens);
	
	return strtr($pagina, Array(
		'#padrao-checked#' => $mostrado ? 'checked' : '',
		'#padrao-versao#' => $html($atual['versao']),
		'#padrao-confirmar#' => $mostrado ? '' : $html(usuarios_perfis_padrao_texto('default-profile-confirm', $valores)),
		'#padrao-manter#' => $mostrado && $atual['perfis'][0]['status'] === 'A' ? $html(usuarios_perfis_padrao_texto('default-profile-keep', $valores)) : '',
	));
}

/** Permissões que sobraram de um perfil excluído. Sem isto, um perfil novo de mesmo identificador as herdaria. */
function usuarios_perfis_permissoes_orfas_limpar($perfil){
	$perfil = banco_escape_field($perfil);
	if(banco_select(Array('unico' => true, 'tabela' => 'usuarios_perfis', 'campos' => Array('id'), 'extra' => "WHERE id='".$perfil."' AND status!='D'"))) return;
	
	banco_delete('usuarios_perfis_modulos', "WHERE perfil='".$perfil."'");
	banco_delete('usuarios_perfis_modulos_operacoes', "WHERE perfil='".$perfil."'");
}

/** Concede ao perfil, sem repetir o que o identificador já tem em outro idioma. */
function usuarios_perfis_conceder($perfil, $coluna, $valor){
	$tabela = $coluna === 'modulo' ? 'usuarios_perfis_modulos' : 'usuarios_perfis_modulos_operacoes';
	$perfil = banco_escape_field($perfil);
	$valor = banco_escape_field($valor);
	if(banco_select(Array('unico' => true, 'tabela' => $tabela, 'campos' => Array($coluna), 'extra' => "WHERE perfil='".$perfil."' AND ".$coluna."='".$valor."'"))) return true;
	
	return banco_insert_name(Array(Array('perfil', $perfil), Array($coluna, $valor)), $tabela) !== false;
}

function usuarios_perfis_pagina_inicial($caminho){
	global $_GESTOR;
	if(!is_scalar($caminho)) return null;
	$caminho = trim((string)$caminho);
	if($caminho === '') return null;
	$caminho = $caminho === '/' ? '/' : trim($caminho, '/').'/';
	$pagina = banco_select(Array(
		'unico' => true,
		'tabela' => 'paginas',
		'campos' => Array('caminho'),
		'extra' => "WHERE caminho='".banco_escape_field($caminho)."' AND status='A' AND language='".banco_escape_field(gestor_idioma_registro())."'"
	));
	return $pagina ? $pagina['caminho'] : null;
}

/**
 * REQ-297: normaliza a cota de sub-usuários. 0 = sem equipe, -1 = sem limite, N = assentos.
 */
function usuarios_perfis_max_sub_users($valor){
	$valor = is_scalar($valor) ? (int)$valor : 0;
	return max(-1, $valor);
}

/**
 * REQ-297: mantém o módulo Equipe no perfil só enquanto a equipe estiver ligada.
 *
 * É a chave e o limite que liberam a equipe: o administrador não precisa marcar o módulo à parte.
 */
function usuarios_perfis_equipe_modulo($perfil,$ativa){
	$perfil = banco_escape_field($perfil);
	$vinculo = banco_select(Array(
		'unico' => true,
		'tabela' => 'usuarios_perfis_modulos',
		'campos' => Array('id_usuarios_perfis_modulos'),
		'extra' => "WHERE perfil='".$perfil."' AND modulo='equipe'",
	));
	if($ativa && !$vinculo){
		banco_insert_name(Array(Array('perfil',$perfil),Array('modulo','equipe')),'usuarios_perfis_modulos');
	} else if(!$ativa && $vinculo){
		banco_delete('usuarios_perfis_modulos',"WHERE perfil='".$perfil."' AND modulo='equipe'");
	}
}

function usuarios_perfis_rotulo_pagina($pagina){
    return $pagina['nome'].' ('.$pagina['id'].' · '.$pagina['caminho'].')';
}

function usuarios_perfis_componente_pagina_inicial($selecionado = ''){
    global $_GESTOR;
    $selecionado = is_scalar($selecionado) ? trim((string)$selecionado) : '';
    $rotulo = $selecionado;
    if($selecionado !== ''){
        $paginas = banco_select_name(banco_campos_virgulas(Array('id', 'nome', 'caminho')), 'paginas',
            "WHERE caminho='".banco_escape_field($selecionado)."' AND status='A' AND language='".banco_escape_field(gestor_idioma_registro())."' LIMIT 1");
        if($paginas) $rotulo = usuarios_perfis_rotulo_pagina($paginas[0]);
    }
    $componente = gestor_componente(Array('id' => (function_exists('interface_componente_variante') ? interface_componente_variante('home-page-autocomplete') : 'home-page-autocomplete'), 'modulo' => $_GESTOR['modulo-id']));
    $valores = Array(
        '#home-page-selected-label#' => $rotulo,
        '#home-page-selected-value#' => $selecionado,
        '#home-page-search-placeholder#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-search-placeholder')),
        '#home-page-default-help#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-placeholder')),
        '#home-page-clear-label#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-clear-label')),
        '#home-page-no-results#' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'home-page-no-results')),
        '#home-page-clear-hidden#' => $selecionado === '' ? 'hidden' : '',
    );
    foreach($valores as $marcador => $valor){
        $componente = modelo_var_troca_tudo($componente, $marcador,
            $marcador === '#home-page-clear-hidden#' ? $valor : htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'));
    }
    return $componente;
}

function usuarios_perfis_ajax_buscar_pagina_inicial(){
    global $_GESTOR;
    $busca = $_REQUEST['q'] ?? '';
    $busca = is_scalar($busca) ? trim((string)$busca) : '';
    $resultados = Array();
    if(mb_strlen($busca, 'UTF-8') >= 2){
        $busca = banco_escape_field(mb_substr($busca, 0, 100, 'UTF-8'));
        $idioma = banco_escape_field(gestor_idioma_registro());
        $paginas = banco_select_name(banco_campos_virgulas(Array('id', 'nome', 'caminho')), 'paginas',
            "WHERE status='A' AND language='".$idioma."' AND (nome LIKE '%".$busca."%' OR id LIKE '%".$busca."%' OR caminho LIKE '%".$busca."%') ORDER BY nome ASC LIMIT 20");
        foreach(($paginas ?: Array()) as $pagina){
            $resultados[] = Array('value' => $pagina['caminho'], 'name' => usuarios_perfis_rotulo_pagina($pagina));
        }
    }
    $_GESTOR['ajax-json'] = Array('status' => 'Ok', 'results' => $resultados);
}

function usuarios_perfis_adicionar(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Gravar registro no Banco
	
	if(isset($_GESTOR['adicionar-banco'])){
		$usuario = gestor_usuario();
		
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		));
		
		$id = '';
		$modulos = Array();
		
		// ===== Tudo ou nada: do identificador às permissões.
		
		$gravou = usuarios_perfis_mudar('', 'criar', function() use ($modulo, &$id, &$modulos){
		global $_GESTOR;
		
		// ===== Definição do identificador
		
		$campos = null;
		$campo_sem_aspas_simples = false;
		
		$id = banco_identificador(Array(
			'id' => banco_escape_field($_REQUEST["nome"]),
			'tabela' => Array(
				'nome' => $modulo['tabela']['nome'],
				'campo' => $modulo['tabela']['id'],
				'id_nome' => $modulo['tabela']['id_numerico'],
				'where' => "language='".$_GESTOR['linguagem-codigo']."'",
			),
		));
		
		// ===== Campos gerais
		
		$campo_nome = "nome"; $post_nome = "nome"; 										if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "id"; $campo_valor = $id; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$pagina_inicial = usuarios_perfis_pagina_inicial($_REQUEST['pagina_inicial'] ?? '');
		if($pagina_inicial !== null) $campos[] = Array('pagina_inicial', banco_escape_field($pagina_inicial));
		$campos[] = Array('max_sub_users', usuarios_perfis_max_sub_users($_REQUEST['max_sub_users'] ?? 0), true);
		$campos[] = Array('sub_users_active', ($_REQUEST['sub_users_active'] ?? '') === 'on' ? 1 : 0, true);

		// ===== Campos comuns
		
		$campo_nome = 'language '; $campo_valor = $_GESTOR['linguagem-codigo']; 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = 'NOW()'; 	$campos[] = Array($campo_nome,$campo_valor,true);
		
		// ===== Inserir os dados novos no banco de dados.
		
		usuarios_perfis_permissoes_orfas_limpar($id);
		
		$gravado = banco_insert_name
		(
			$campos,
			$modulo['tabela']['nome']
		) !== false;
		
		// ===== IDs dos módulos e módulos operações.
		
		$modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
			))
			,
			"modulos",
			"WHERE status='A'"
			." AND modulo_grupo_id!='bibliotecas'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
			." AND host IS NULL"
		);
		
		$modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
				'modulo_id',
			))
			,
			"modulos_operacoes",
			"WHERE status='A'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
		);
		
		$modulos = usuarios_perfis_filtrar_catalogo('modulos.validar-gravacao', $modulos, 'adicionar', $id);
		$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.validar-gravacao', $modulos_operacoes, 'adicionar', $id);

		// ===== Módulos
		
		$totalModulos = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos');
		$count = 1;
		
		for($i=1;$i<$totalModulos;$i++){
			if(isset($_REQUEST['modulo-'.$count]))
			if($_REQUEST['modulo-'.$count]){
				// ===== Procurar o módulo referido.
				
				$encontrou = false;
				$modulo_id = '';
				
				if($modulos){
					foreach($modulos as $mod){
						if($mod['id'] == $_REQUEST['modulo-'.$count]){
							$encontrou = true;
							$modulo_id = $mod['id'];
							break;
						}
					}
				}
				
				// ===== Caso tenha encontrado, inserir o mesmo como referência.
				
				if($encontrou && !usuarios_perfis_conceder($id,'modulo',$modulo_id)) $gravado = false;
			}
			
			$count++;
		}
		
		// ===== Operações
		
		$totalModulosOperacoes = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos-operacoes');
		$count = 1;
		
		for($i=1;$i<$totalModulosOperacoes;$i++){
			if(!empty($_REQUEST['operacao-'.$count])){
				// ===== Procurar a operação referido.
				
				$encontrou = false;
				$operacao_id = '';
				
				if($modulos_operacoes){
					foreach($modulos_operacoes as $operacao){
						if($operacao['id'] == $_REQUEST['operacao-'.$count]){
							$encontrou = true;
							$operacao_id = $operacao['id'];
							break;
						}
					}
				}
				
				// ===== Caso tenha encontrado, inserir o mesmo como referência.
				
				if($encontrou && !usuarios_perfis_conceder($id,'operacao',$operacao_id)) $gravado = false;
			}
			
			$count++;
		}
		
		usuarios_perfis_equipe_modulo($id,($_REQUEST['sub_users_active'] ?? '') === 'on' && usuarios_perfis_max_sub_users($_REQUEST['max_sub_users'] ?? 0) !== 0);
		
		if(!$gravado) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
		
		// ===== Perfil padrão: só com pedido explícito, e só neste idioma.
		
		$padrao = Array();
		if($pedido = usuarios_perfis_padrao_pedido(0, $_GESTOR['linguagem-codigo'])){
			$nova = autoridade_linhas("SELECT id_usuarios_perfis FROM usuarios_perfis WHERE id='".$id."' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."' AND status!='D'");
			$linha = (int)($nova[0]['id_usuarios_perfis'] ?? 0);
			$troca = usuarios_perfis_padrao_aplicar($pedido, $linha, $_GESTOR['linguagem-codigo']);
			if(!$troca['ok']) return $troca;
			$padrao = Array('padrao' => Array('idioma' => $_GESTOR['linguagem-codigo'], 'de' => $troca['anteriores'], 'para' => $linha));
		}
		
		return Array('ok' => true, 'perfil' => $id) + $padrao;
		});
		
		if(isset($_GESTOR['usuarios-perfis-previa'])) return;
		if(!$gravou) gestor_redirecionar($_GESTOR['modulo-id'].'/adicionar/');
		
		usuarios_perfis_opcoes_extra_salvar($id, $modulos, $_POST);
		
		// ===== Redirecionar
		
		gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Interface alterações na página
	
	$pagina = $_GESTOR['pagina'];
	
	$cel_nome = 'operacoes-items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'operacoes'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	$cel_nome = 'grupo'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
	
	$pagina = modelo_var_troca_tudo($pagina,"#modules-name#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'modules-name')));
	
	$cel_nome = 'grupo';
	$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-select-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-select-all')));
	$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-unselect-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-unselect-all')));
	
	$cel_nome = 'operacoes';
	$cel[$cel_nome] = modelo_var_troca($cel[$cel_nome],"#operacoes-nome#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'operations-modules-name')));
	
	// ===== Buscar no banco módulos / grupo de módulos
	
	$modulos_grupos = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id', // campo textual
			'nome',
		))
		,
		"modulos_grupos",
		"WHERE status='A'"
		." AND id!='bibliotecas'"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY CASE WHEN ordemMenu IS NULL THEN 1 ELSE 0 END, ordemMenu ASC, nome ASC"
	);
    
	$modulos = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id',
			'modulo_grupo_id', // campo textual
			'nome',
		))
		,
		"modulos",
		"WHERE status='A'"
		." AND modulo_grupo_id!='bibliotecas'"
		." AND host IS NULL"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY nome ASC"
	);
	
	$modulos_operacoes = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id',
			'modulo_id',
			'nome',
		))
		,
		"modulos_operacoes",
		"WHERE status='A'"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." ORDER BY nome ASC"
	);
	
	$modulos_grupos = usuarios_perfis_filtrar_catalogo('grupos.listar', $modulos_grupos, 'adicionar');
	$modulos = usuarios_perfis_filtrar_catalogo('modulos.listar', $modulos, 'adicionar');
	$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.listar', $modulos_operacoes, 'adicionar');

	// ===== Caso encontre, monte o html com todos os módulos em seus grupos
	
	if($modulos_grupos){
		$count = 1;
		$count_operacoes = 1;
		$cel_nome = 'grupo';
		$cel_nome_2 = 'items';
		$cel_nome_3 = 'operacoes';
		$cel_nome_4 = 'operacoes-items';
		
		foreach($modulos_grupos as $mg){
			$modulo_grupo_id = $mg['id']; // campo textual
			$found = false;
            
			$cel_aux = $cel[$cel_nome];
            
			$cel_aux = modelo_var_troca($cel_aux,"#module-grup-name#",$mg['nome']);
            
			if($modulos){
				foreach($modulos as $m){
					if($m['modulo_grupo_id'] == $modulo_grupo_id){
						$cel_aux_2 = $cel[$cel_nome_2];
						
						// ===== Operações
						
						$found_operacao = false;
						$cel_aux_op = $cel[$cel_nome_3];
						
						if($modulos_operacoes){
							foreach($modulos_operacoes as $mo){
								if($mo['modulo_id'] == $m['id']){
									$cel_aux_op_2 = $cel[$cel_nome_4];
					
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-label#",$mo['nome']);
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-id#",$mo['id']);
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-num#",$count_operacoes);
									$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-checked#",'');
									
									$cel_aux_op = modelo_var_in($cel_aux_op,'<!-- '.$cel_nome_4.' -->',$cel_aux_op_2);
									
									$count_operacoes++;
									$found_operacao = true;
								}
							}
						}
						
						if($found_operacao){
							$cel_aux_2 = modelo_var_in($cel_aux_2,'<!-- '.$cel_nome_3.' -->',$cel_aux_op);
						}
						
						// ===== Módulo
		
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#module-label#",htmlspecialchars((string)$m['nome'],ENT_QUOTES,'UTF-8'));
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#id#",$m['id']);
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#num#",$count);
						$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#checked#",'');
						$cel_aux_2 = modelo_var_troca($cel_aux_2,'<!-- modulo-opcoes-extra -->',usuarios_perfis_opcoes_extra_render(null, $m['id'], 'adicionar'));
						
						$cel_aux = modelo_var_in($cel_aux,'<!-- '.$cel_nome_2.' -->',$cel_aux_2);
						
						$count++;
						$found = true;
					}
				}
			}
			
			$cel_aux = modelo_var_troca($cel_aux,'<!-- '.$cel_nome_2.' -->','');
			
			if($found){
				$pagina = modelo_var_in($pagina,'<!-- '.$cel_nome.' -->',$cel_aux);
			}
		}
		
		gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos',$count);
		gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-'.'total-modulos-operacoes',$count_operacoes);
		
		$pagina = modelo_var_troca($pagina,'<!-- '.$cel_nome.' -->','');
	}
	
	// ===== Atualizar página
	
	$_GESTOR['pagina'] = modelo_var_troca_tudo(usuarios_perfis_padrao_tela($pagina, 0, $_GESTOR['linguagem-codigo']), '#home-page-autocomplete#', usuarios_perfis_componente_pagina_inicial());
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#max-sub-users#', '0');
	$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#sub-users-active-checked#', '');
	$_GESTOR['pagina'] .= usuarios_perfis_previa_campo();
	
	// ===== Interface adicionar finalizar opções
	
	$_GESTOR['interface']['adicionar']['finalizar'] = Array(
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		)
	);
}

function usuarios_perfis_editar(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do 
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para editar.
	
	$camposBanco = Array(
		'nome',
		'pagina_inicial',
		'max_sub_users',
		'sub_users_active',
		$modulo['tabela']['id_numerico'],
	);
	
	$camposBancoPadrao = Array(
		$modulo['tabela']['status'],
		$modulo['tabela']['versao'],
		$modulo['tabela']['data_criacao'],
		$modulo['tabela']['data_modificacao'],
	);
	
	$camposBancoEditar = array_merge($camposBanco,$camposBancoPadrao);
	$camposBancoAntes = $camposBanco;
	
	// ===== Gravar Atualizações no Banco
	
	if(isset($_GESTOR['atualizar-banco'])){
		// ===== Recuperar o estado dos dados do banco de dados antes de editar.
		
		if(!banco_select_campos_antes_iniciar(
			banco_campos_virgulas($camposBancoAntes)
			,
			$modulo['tabela']['nome'],
			"WHERE ".$modulo['tabela']['id']."='".$id."'"
			." AND ".$modulo['tabela']['status']."!='D'"
		)){
			interface_alerta(Array(
				'redirect' => true,
				'msg' => gestor_variaveis(Array('modulo' => 'interface','id' => 'alert-database-field-before-error'))
			));
			
			gestor_redirecionar_raiz();
		}
		
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		));
		
		// ===== Valores padrões da tabela e regras para o campo nome
		
		$editar = Array(
			'tabela' => $modulo['tabela']['nome'],
		);
		
		$campo_nome = "nome"; $request_name = 'nome'; $alteracoes_name = 'name'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; if(!isset($_REQUEST['_gestor-nao-alterar-id'])){$alterar_id = true;} $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		
		// ===== Atualização dos demais campos.
		
		$pagina_inicial = usuarios_perfis_pagina_inicial($_REQUEST['pagina_inicial'] ?? '');
		if(banco_select_campos_antes('pagina_inicial') !== $pagina_inicial){
			$editar['dados'][] = 'pagina_inicial='.($pagina_inicial === null ? 'NULL' : "'".banco_escape_field($pagina_inicial)."'");
		}
		$max_sub_users = usuarios_perfis_max_sub_users($_REQUEST['max_sub_users'] ?? 0);
		if((int)banco_select_campos_antes('max_sub_users') !== $max_sub_users){
			$editar['dados'][] = 'max_sub_users='.$max_sub_users;
			$alteracoes[] = Array('campo' => 'form-max-sub-users-label', 'valor_antes' => (int)banco_select_campos_antes('max_sub_users'),'valor_depois' => $max_sub_users);

			$alterouCota = true;
		}
		$sub_users_active = ($_REQUEST['sub_users_active'] ?? '') === 'on' ? 1 : 0;
		if((int)banco_select_campos_antes('sub_users_active') !== $sub_users_active){
			$editar['dados'][] = 'sub_users_active='.$sub_users_active;
			$alteracoes[] = Array('campo' => 'form-sub-users-active-label', 'filtro' => 'checkbox', 'valor_antes' => (string)(int)banco_select_campos_antes('sub_users_active'),'valor_depois' => (string)$sub_users_active);

			$alterouCota = true;
		}

		// ===== Tudo ou nada: do identificador novo às permissões.
		
		// Chave numérica da mesma leitura, antes de o identificador mudar.
		$linha = interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico']));
		
		$pedido = usuarios_perfis_padrao_pedido($linha, gestor_idioma_registro());
		if($pedido) $alteracoes[] = Array('campo' => 'form-default-label', 'filtro' => 'checkbox', 'valor_antes' => ($pedido === 'marcar' ? '0' : '1'), 'valor_depois' => ($pedido === 'marcar' ? '1' : '0'));
		
		$gravou = usuarios_perfis_mudar($id, 'editar', function($ids) use ($modulo, $id, $linha, $pedido, $max_sub_users, $sub_users_active, &$editar, &$alteracoes, &$alterar_id, &$id_novo, &$alterouCota, &$modulos){
		global $_GESTOR;
		
		$gravado = true;
		$linhas = "WHERE ".$modulo['tabela']['id_numerico']." IN (".implode(',', $ids).")";
		
		// ===== Se mudar o nome, mudar o identificador do registro. A gravação vale para as linhas do perfil em todos os
		//       idiomas, então o identificador novo precisa estar livre em todos: senão herdaria as permissões de outro perfil.
		
		if(isset($alterar_id)){
			$id_novo = banco_identificador(Array(
				'id' => banco_escape_field($_REQUEST["nome"]),
				'tabela' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campo' => $modulo['tabela']['id'],
					'id_nome' => $modulo['tabela']['id_numerico'],
					'where' => $modulo['tabela']['id']."!='".$id."'",
				),
			));
			
			$alteracoes[] = Array('campo' => 'field-id', 'valor_antes' => $id,'valor_depois' => $id_novo);
			$editar['dados'][] = $modulo['tabela']['id']."='" . $id_novo . "'";
			if($id_novo !== $id) usuarios_perfis_permissoes_orfas_limpar($id_novo);
			$_GESTOR['modulo-registro-id'] = $id_novo;
		}
		
		// ===== Pegar os dados atuais do registro no banco de dados.
		
		$retorno_bd = banco_select_editar
		(
			banco_campos_virgulas(Array(
				$modulo['tabela']['id_numerico'],
			))
			,
			$modulo['tabela']['nome'],
			"WHERE ".$modulo['tabela']['id']."='".$id."'"
			." AND ".$modulo['tabela']['status']."!='D'"
		);
		
		$id_numerico = (isset($retorno_bd[$modulo['tabela']['id_numerico']]) ? $retorno_bd[$modulo['tabela']['id_numerico']] : '');
		
		$usuarios_perfis_modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo',
			))
			,
			"usuarios_perfis_modulos",
			"WHERE perfil='".$id."'"
		);
		
		$usuarios_perfis_modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'operacao',
			))
			,
			"usuarios_perfis_modulos_operacoes",
			"WHERE perfil='".$id."'"
		);
		
		// ===== IDs dos módulos e módulos operações.
		
		$modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
				'nome',
			))
			,
			"modulos",
			"WHERE status='A'"
			." AND modulo_grupo_id!='bibliotecas'"
			." AND host IS NULL"
			." AND language='".gestor_idioma_registro()."'"
		);
		
		$modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo_id',
				'id',
				'nome',
			))
			,
			"modulos_operacoes",
			"WHERE status='A'"
			." AND language='".gestor_idioma_registro()."'"
		);
		
		$modulos = usuarios_perfis_filtrar_catalogo('modulos.validar-gravacao', $modulos, 'editar', $id);
		$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.validar-gravacao', $modulos_operacoes, 'editar', $id);

		// ===== Varrer todos os inputs enviados
		
		$numModulos = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos');
		$numModulosOperacoes = (int)gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos-operacoes');
		$modulosAtivos = Array();
		$modulosOperacoesAtivos = Array();
		$modulosIncluidos = Array();
		$modulosRemovidos = Array();
		$modulosOperacoesIncluidos = Array();
		$modulosOperacoesRemovidos = Array();
		
		// ===== Módulos
		
		for($i=1;$i<$numModulos;$i++){
			if(isset($_REQUEST['modulo-'.$i]))
			if($_REQUEST['modulo-'.$i]){
				// ===== Procurar o módulo referido e marcar como ativo.
				
				$encontrou = false;
				$modulo_id = '';
				
				if($modulos){
					foreach($modulos as $mod){
						if($mod['id'] == $_REQUEST['modulo-'.$i]){
							$encontrou = true;
							$modulo_id = $mod['id'];
							$modulosAtivos[$modulo_id] = true;
							break;
						}
					}
				}
				
				if($encontrou){
					// ===== Verificar se o módulo já estava ativo.
					
					$jaEstavaAtivo = false;
					
					if($usuarios_perfis_modulos)
					foreach($usuarios_perfis_modulos as $upm){
						if($upm['modulo'] == $modulo_id){
							$jaEstavaAtivo = true;
							break;
						}
					}
					
					if(!$jaEstavaAtivo){
						// ===== Caso tenha encontrado e não estiver ativo, inserir o mesmo como referência.
						
						if(!usuarios_perfis_conceder($id,'modulo',$modulo_id)) $gravado = false;
						
						$modulosIncluidos[$modulo_id] = true;
						$alterouModulos = true;
					}
				}
			}
		}
		
		if($usuarios_perfis_modulos)
		foreach($usuarios_perfis_modulos as $upm){
			// ===== Procurar os módulos que devem ser excluídos.
			
			$encontrou = false;
			
			foreach($modulosAtivos as $modulo_id => $val){
				if($upm['modulo'] == $modulo_id){
					$encontrou = true;
					break;
				}
			}
			
			// ===== Caso não tenha encontrado, excluir o mesmo como referência. O que a tela não mostra (módulo pausado, por
			//       exemplo) não foi desmarcado por ninguém, e fica.
			
			if(!$encontrou && in_array($upm['modulo'], array_column($modulos ?: Array(), 'id'))){
				if(banco_delete
				(
					"usuarios_perfis_modulos",
					"WHERE perfil='".$id."'"
					." AND modulo='".banco_escape_field($upm['modulo'])."'"
				) === false) $gravado = false;
				
				$alterouModulos = true;
				$modulosRemovidos[$upm['modulo']] = true;
			}
		}
		
		// ===== Operações
		
		for($i=1;$i<$numModulosOperacoes;$i++){
			if(!empty($_REQUEST['operacao-'.$i])){
				// ===== Procurar a operação referida e marcar como ativo.
				
				$encontrou = false;
				$operacao_id = '';
				
				if($modulos_operacoes){
					foreach($modulos_operacoes as $modulo_operacao){
						if($modulo_operacao['id'] == $_REQUEST['operacao-'.$i]){
							$encontrou = true;
							$operacao_id = $modulo_operacao['id'];
							$modulosOperacoesAtivos[$operacao_id] = true;
							break;
						}
					}
				}
				
				if($encontrou){
					// ===== Verificar se a operação já estava ativa.
					
					$jaEstavaAtivo = false;
					
					if($usuarios_perfis_modulos_operacoes)
					foreach($usuarios_perfis_modulos_operacoes as $upmo){
						if($upmo['operacao'] == $operacao_id){
							$jaEstavaAtivo = true;
							break;
						}
					}
					
					if(!$jaEstavaAtivo){
						// ===== Caso tenha encontrado, inserir o mesmo como referência.
						
						if(!usuarios_perfis_conceder($id,'operacao',$operacao_id)) $gravado = false;
						
						$modulosOperacoesIncluidos[$operacao_id] = true;
						$alterouModulosOperacoes = true;
					}
				}
			}
		}
		
		$operacoesNaTela = Array();
		foreach($modulos_operacoes ?: Array() as $modulo_operacao){
			if(in_array($modulo_operacao['modulo_id'] ?? '', array_column($modulos ?: Array(), 'id'))) $operacoesNaTela[] = $modulo_operacao['id'];
		}
		
		if($usuarios_perfis_modulos_operacoes)
		foreach($usuarios_perfis_modulos_operacoes as $upmo){
			$encontrou = false;
			
			foreach($modulosOperacoesAtivos as $operacao_id => $val){
				if($upmo['operacao'] == $operacao_id){
					$encontrou = true;
					break;
				}
			}
			
			if(!$encontrou && in_array($upmo['operacao'], $operacoesNaTela)){
				if(banco_delete
				(
					"usuarios_perfis_modulos_operacoes",
					"WHERE perfil='".$id."'"
					." AND operacao='".banco_escape_field($upmo['operacao'])."'"
				) === false) $gravado = false;
				
				$alterouModulosOperacoes = true;
				$modulosOperacoesRemovidos[$upmo['operacao']] = true;
			}
		}
		
		usuarios_perfis_equipe_modulo($id,$sub_users_active === 1 && $max_sub_users !== 0);
		
		// ===== Se houve alterações, modificar no banco de dados junto com campos padrões de atualização
		
		if(isset($editar['dados']) || isset($alterouModulos) || isset($alterouModulosOperacoes) || $pedido){
			// ===== REQ-297: um perfil tem uma linha por idioma e o usuário aponta para uma delas; a cota
			//       é do perfil, então vale para todas.

			if(isset($alterouCota)){
				banco_update_campo('max_sub_users',$max_sub_users,true);
				banco_update_campo('sub_users_active',$sub_users_active,true);

				banco_update_executar($modulo['tabela']['nome'],$linhas);
			}

			// ===== Atualizar versão e data.
			
			$campo_nome = $modulo['tabela']['versao']; $editar['dados'][] = $campo_nome." = ".$campo_nome." + 1";
			$campo_nome = $modulo['tabela']['data_modificacao']; $editar['dados'][] = $campo_nome."=NOW()";
			
			// ===== Executar edição no banco de dados.
			
			$editar['sql'] = banco_campos_virgulas($editar['dados']);
			
			if($editar['sql']){
				if(banco_update
				(
					$editar['sql'],
					$editar['tabela'],
					$linhas
				) === false) $gravado = false;
			}
			$editar = false;
			
			// ===== Alterou os módulos, adicionar no histórico quais
			
			if(isset($alterouModulos) || isset($alterouModulosOperacoes)){
				// ===== Variáveis de controle.
				
				$historicoModulosIncluidos = Array();
				$historicoModulosOperacoesIncluidos = Array();
				$historicoModulosRemovidos = Array();
				$historicoModulosOperacoesRemovidos = Array();
				
				// ====== Histórico dos módulos operações incluídos.
				
				if(count($modulosOperacoesIncluidos) > 0){
					foreach($modulosOperacoesIncluidos as $operacao_id => $val){
						if($modulos_operacoes)
						foreach($modulos_operacoes as $mo){
							if($operacao_id == $mo['id']){
								$found = false;
								
								if($modulos)
								foreach($modulos as $m){
									if($m['id'] == $mo['modulo_id']){
										$found = true;
										break;
									}
								}
								
								if($found){
									if(!isset($historicoModulosOperacoesIncluidos[$m['id']])){
										$historicoModulosOperacoesIncluidos[$m['id']]['nome'] = $m['nome'];
									}
									
									$historicoModulosOperacoesIncluidos[$m['id']]['operacoes'][] = Array(
										'nome' => $mo['nome'],
									);
								}
								
								break;
							}
						}
					}
				}
				
				// ====== Histórico dos módulos incluídos.
				
				if(count($modulosIncluidos) > 0){
					foreach($modulosIncluidos as $modulo_id => $val){
						if($modulos)
						foreach($modulos as $m){
							if($modulo_id == $m['id']){
								if(!isset($historicoModulosIncluidos[$m['id']])){
									$historicoModulosIncluidos[$m['id']]['nome'] = $m['nome'];
								}
							}
						}
					}
				}
				
				// ====== Histórico dos módulos operações removidos.
				
				if(count($modulosOperacoesRemovidos) > 0){
					foreach($modulosOperacoesRemovidos as $operacao_id => $val){
						if($modulos_operacoes)
						foreach($modulos_operacoes as $mo){
							if($operacao_id == $mo['id']){
								$found = false;
								
								if($modulos)
								foreach($modulos as $m){
									if($m['id'] == $mo['modulo_id']){
										$found = true;
										break;
									}
								}
								
								if($found){
									if(!isset($historicoModulosOperacoesRemovidos[$m['id']])){
										$historicoModulosOperacoesRemovidos[$m['id']]['nome'] = $m['nome'];
									}
									
									$historicoModulosOperacoesRemovidos[$m['id']]['operacoes'][] = Array(
										'nome' => $mo['nome'],
									);
								}
								
								break;
							}
						}
					}
				}
				
				// ====== Histórico dos módulos removidos.
				
				if(count($modulosRemovidos) > 0){
					foreach($modulosRemovidos as $modulo_id => $val){
						if($modulos)
						foreach($modulos as $m){
							if($modulo_id == $m['id']){
								if(!isset($historicoModulosRemovidos[$m['id']])){
									$historicoModulosRemovidos[$m['id']]['nome'] = $m['nome'];
								}
							}
						}
					}
				}
				
				// ===== Montar valor_antes do histórico
				
				$modulosAntes = '';
				$operacoesRemovidosFlag = false;
				$modulosRemovidosFlag = false;
				
				if(count($historicoModulosOperacoesRemovidos) > 0){
					$modulosAntes = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					
					foreach($historicoModulosOperacoesRemovidos as $modulo_id => $mo){
						$operacoesTxt = '';
						
						if(isset($mo['operacoes'])){
							$operacoesTxt = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-operations'));
							$operacoesFlag = false;
							
							foreach($mo['operacoes'] as $op){
								$operacoesTxt = modelo_var_in($operacoesTxt,'#operacoes#',($operacoesFlag ? ', ':'').$op['nome']);
								$operacoesFlag = true;
							}
							
							$operacoesTxt = modelo_var_troca($operacoesTxt,'#operacoes#','');
						}
						
						$modulosAntes = modelo_var_in($modulosAntes,'#modulos-operacoes#',($operacoesRemovidosFlag ? ', ':'') . $mo['nome'] . (strlen($operacoesTxt) > 0 ? ' ':'') . $operacoesTxt);
						$operacoesRemovidosFlag = true;
					}
				}
				
				if(count($historicoModulosRemovidos) > 0){
					if(strlen($modulosAntes) == 0){
						$modulosAntes = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					}
					
					foreach($historicoModulosRemovidos as $modulo_id => $mo){
						$modulosAntes = modelo_var_in($modulosAntes,'#modulos#',($modulosRemovidosFlag ? ', ':'') . $mo['nome']);
						$modulosRemovidosFlag = true;
					}
				}
				
				if($operacoesRemovidosFlag){
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos-operacoes#','');
				} else {
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos-operacoes#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				if($modulosRemovidosFlag){
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos#','');
				} else {
					$modulosAntes = modelo_var_troca($modulosAntes,'#modulos#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				// ===== Montar valor_depois do hostórico
				
				$modulosDepois = '';
				$operacoesIncluidosFlag = false;
				$modulosIncluidosFlag = false;
				
				if(count($historicoModulosOperacoesIncluidos) > 0){
					$modulosDepois = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					
					foreach($historicoModulosOperacoesIncluidos as $modulo_id => $mo){
						$operacoesTxt = '';
						
						if(isset($mo['operacoes'])){
							$operacoesTxt = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-operations'));
							$operacoesFlag = false;
							
							foreach($mo['operacoes'] as $op){
								$operacoesTxt = modelo_var_in($operacoesTxt,'#operacoes#',($operacoesFlag ? ', ':'').$op['nome']);
								$operacoesFlag = true;
							}
							
							$operacoesTxt = modelo_var_troca($operacoesTxt,'#operacoes#','');
						}
						
						$modulosDepois = modelo_var_in($modulosDepois,'#modulos-operacoes#',($operacoesIncluidosFlag ? ', ':'') . $mo['nome'] . (strlen($operacoesTxt) > 0 ? ' ':'') . $operacoesTxt);
						$operacoesIncluidosFlag = true;
					}
				}
				
				if(count($historicoModulosIncluidos) > 0){
					if(strlen($modulosDepois) == 0){
						$modulosDepois = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'historic-change-modules-layout'));
					}
					
					foreach($historicoModulosIncluidos as $modulo_id => $mo){
						$modulosDepois = modelo_var_in($modulosDepois,'#modulos#',($modulosIncluidosFlag ? ', ':'') . $mo['nome']);
						$modulosIncluidosFlag = true;
					}
				}
				
				if($operacoesIncluidosFlag){
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos-operacoes#','');
				} else {
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos-operacoes#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				if($modulosIncluidosFlag){
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos#','');
				} else {
					$modulosDepois = modelo_var_troca($modulosDepois,'#modulos#',gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence')));
				}
				
				// ===== Finalizar montagem do histórico
				
				if(strlen($modulosDepois) == 0){
					$modulosDepois = gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence'));
				}
				
				if(strlen($modulosAntes) == 0){
					$modulosAntes = gestor_variaveis(Array('modulo' => 'interface','id' => 'no-occurrence'));
				}
				
				$alteracoes[] = Array('opcao' => 'usuarios-perfis','campo' => 'modules-name','valor_antes' => $modulosAntes,'valor_depois' => $modulosDepois);
			}
			
			// ===== Incluir no histórico as alterações.
			
			interface_historico_incluir(Array(
				'alteracoes' => $alteracoes,
			));
			
			// ===== Se alterou o id, atualizar as referências dos mesmos nas tabelas.
			
			if(isset($id_novo)){
				if(banco_update("perfil='".$id_novo."'",'usuarios_perfis_modulos',"WHERE perfil='".$id."'") === false
					|| banco_update("perfil='".$id_novo."'",'usuarios_perfis_modulos_operacoes',"WHERE perfil='".$id."'") === false) $gravado = false;
			}
		}
		
		if(!$gravado) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
		
		// ===== Perfil padrão: por último, só com pedido explícito e só na linha do idioma aberto.
		
		$padrao = Array();
		if($pedido){
			$troca = usuarios_perfis_padrao_aplicar($pedido, $linha, gestor_idioma_registro());
			if(!$troca['ok']) return $troca;
			$padrao = Array('padrao' => Array('idioma' => gestor_idioma_registro(), 'de' => $troca['anteriores'], 'para' => $pedido === 'marcar' ? (int)$linha : ''));
		}
		
		return Array('ok' => true, 'perfil' => $id_novo ?? $id) + $padrao;
		}, $linha);
		
		if(isset($_GESTOR['usuarios-perfis-previa'])) return;
		if(!$gravou) gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id));
		
		// ===== Reler URL.
		
		usuarios_perfis_opcoes_extra_salvar($id_novo ?? $id, $modulos, $_POST);
		gestor_redirecionar(gestor_idioma_registro_url($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.(isset($id_novo) ? $id_novo : $id)));
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Versão antes dos dados: mudança feita durante a montagem da página envelhece o formulário, em vez de passar despercebida.
	
	$campo_previa = usuarios_perfis_previa_campo($id);
	
	// ===== Selecionar dados do banco de dados
	
	$retorno_bd = banco_select_editar
	(
		banco_campos_virgulas($camposBancoEditar)
		,
		$modulo['tabela']['nome'],
		"WHERE ".$modulo['tabela']['id']."='".$id."'"
		." AND ".$modulo['tabela']['status']."!='D'"
	);
	
	if($_GESTOR['banco-resultado']){
		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		$id_numerico = (isset($retorno_bd[$modulo['tabela']['id_numerico']]) ? $retorno_bd[$modulo['tabela']['id_numerico']] : '');
		
		// REQ-353 C-MODBC-001: perfis de equipe (REQ-298) têm o nome escolhido pelo titular da conta,
		// não pelo administrador; o valor entra em `value="…"`.
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',str_replace('@[[', '&#64;[[', htmlspecialchars((string)$nome, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
		
		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
		
		// ===== Interface alterações na página
		
		$pagina = $_GESTOR['pagina'];
		
		$cel_nome = 'operacoes-items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		$cel_nome = 'operacoes'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		$cel_nome = 'items'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		$cel_nome = 'grupo'; $cel[$cel_nome] = modelo_tag_val($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $pagina = modelo_tag_in($pagina,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		
		$pagina = modelo_var_troca_tudo($pagina,"#modules-name#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'modules-name')));
		
		$cel_nome = 'grupo';
		$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-select-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-select-all')));
		$cel[$cel_nome] = modelo_var_troca_tudo($cel[$cel_nome],"#module-unselect-all#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'module-unselect-all')));
		
		$cel_nome = 'operacoes';
		$cel[$cel_nome] = modelo_var_troca($cel[$cel_nome],"#operacoes-nome#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'operations-modules-name')));
		
		// ===== Buscar no banco módulos / grupo de módulos
		
				$modulos_grupos = banco_select_name
				(
					banco_campos_virgulas(Array(
						'id', // campo textual
						'nome',
					))
					,
					"modulos_grupos",
					"WHERE status='A'"
					." AND id!='bibliotecas'"
					." AND language='".gestor_idioma_registro()."'"
					." ORDER BY CASE WHEN ordemMenu IS NULL THEN 1 ELSE 0 END, ordemMenu ASC, nome ASC"
				);
        
				$modulos = banco_select_name
				(
					banco_campos_virgulas(Array(
						'modulo_grupo_id', // campo textual
						'nome',
						'id',
					))
					,
					"modulos",
					"WHERE status='A'"
					." AND modulo_grupo_id!='bibliotecas'"
					." AND host IS NULL"
					." AND language='".gestor_idioma_registro()."'"
					." ORDER BY nome ASC"
				);
		
		$modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo_id',
				'nome',
				'id',
			))
			,
			"modulos_operacoes",
			"WHERE status='A'"
			." AND language='".gestor_idioma_registro()."'"
			." ORDER BY nome ASC"
		);
		
		$usuarios_perfis_modulos = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo',
			))
			,
			"usuarios_perfis_modulos",
			"WHERE perfil='".$id."'"
		);
		
		$usuarios_perfis_modulos_operacoes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'operacao',
			))
			,
			"usuarios_perfis_modulos_operacoes",
			"WHERE perfil='".$id."'"
		);
		
		// ===== Caso encontre, monte o html com todos os módulos em seus grupos
		
		$modulos_grupos = usuarios_perfis_filtrar_catalogo('grupos.listar', $modulos_grupos, 'editar', $id);
		$modulos = usuarios_perfis_filtrar_catalogo('modulos.listar', $modulos, 'editar', $id);
		$modulos_operacoes = usuarios_perfis_filtrar_catalogo('operacoes.listar', $modulos_operacoes, 'editar', $id);

		if($modulos_grupos){
			$count = 1;
			$count_operacoes = 1;
			$cel_nome = 'grupo';
			$cel_nome_2 = 'items';
			$cel_nome_3 = 'operacoes';
			$cel_nome_4 = 'operacoes-items';
			$modulosAntes = '';
			$modulosOperacoesAntes = '';
			
			foreach($modulos_grupos as $mg){
				$modulo_grupo_id = $mg['id']; // campo textual
				$found = false;
                
				$cel_aux = $cel[$cel_nome];
                
				$cel_aux = modelo_var_troca($cel_aux,"#module-grup-name#",$mg['nome']);
                
				if($modulos){
					foreach($modulos as $m){
						if($m['modulo_grupo_id'] == $modulo_grupo_id){
							$cel_aux_2 = $cel[$cel_nome_2];
			
							// ===== Operações
							
							$found_operacao = false;
							$cel_aux_op = $cel[$cel_nome_3];
							
							if($modulos_operacoes){
								foreach($modulos_operacoes as $mo){
									if($mo['modulo_id'] == $m['id']){
										$cel_aux_op_2 = $cel[$cel_nome_4];
						
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-label#",$mo['nome']);
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-id#",$mo['id']);
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-num#",$count_operacoes);
										
										$operacaoChecked = '';
										
										if($usuarios_perfis_modulos_operacoes)
										foreach($usuarios_perfis_modulos_operacoes as $upmo){
											if($upmo['operacao'] == $mo['id']){
												$operacaoChecked = 'checked';
												break;
											}
										}
										
										$cel_aux_op_2 = modelo_var_troca_tudo($cel_aux_op_2,"#operacao-checked#",$operacaoChecked);
										
										$cel_aux_op = modelo_var_in($cel_aux_op,'<!-- '.$cel_nome_4.' -->',$cel_aux_op_2);
										
										$count_operacoes++;
										$found_operacao = true;
									}
								}
							}
							
							if($found_operacao){
								$cel_aux_2 = modelo_var_in($cel_aux_2,'<!-- '.$cel_nome_3.' -->',$cel_aux_op);
							}
							
							// ===== Módulo
			
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#module-label#",htmlspecialchars((string)$m['nome'],ENT_QUOTES,'UTF-8'));
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#id#",$m['id']);
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#num#",$count);
							
							$checked = '';
							
							if($usuarios_perfis_modulos)
							foreach($usuarios_perfis_modulos as $upm){
								if($upm['modulo'] == $m['id']){
									$checked = 'checked';
									break;
								}
							}
							
							$cel_aux_2 = modelo_var_troca_tudo($cel_aux_2,"#checked#",$checked);
							$cel_aux_2 = modelo_var_troca($cel_aux_2,'<!-- modulo-opcoes-extra -->',usuarios_perfis_opcoes_extra_render($id, $m['id'], 'editar'));
							
							$cel_aux = modelo_var_in($cel_aux,'<!-- '.$cel_nome_2.' -->',$cel_aux_2);
							
							$count++;
							$found = true;
						}
					}
				}
				
				$cel_aux = modelo_var_troca($cel_aux,'<!-- '.$cel_nome_2.' -->','');
				
				if($found){
					$pagina = modelo_var_in($pagina,'<!-- '.$cel_nome.' -->',$cel_aux);
				}
			}
			
			$pagina = modelo_var_troca($pagina,'<!-- '.$cel_nome.' -->','');
			
			gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos',$count);
			gestor_sessao_variavel($_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'#'.$id.'#'.'total-modulos-operacoes',$count_operacoes);
		}
		
		// ===== Atualizar página
		
		// A chave mostra a linha do idioma aberto; o mesmo perfil pode ser o padrão só em outro.
		$pagina = usuarios_perfis_padrao_tela($pagina, interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])), gestor_idioma_registro());
		$_GESTOR['pagina'] = modelo_var_troca_tudo($pagina, '#home-page-autocomplete#', usuarios_perfis_componente_pagina_inicial($retorno_bd['pagina_inicial'] ?? ''));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#max-sub-users#', (string)(int)($retorno_bd['max_sub_users'] ?? 0));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'], '#sub-users-active-checked#', (!empty($retorno_bd['sub_users_active']) ? 'checked' : ''));
		$_GESTOR['pagina'] .= $campo_previa;
	} else {
		gestor_redirecionar_raiz();
	}
	
	// ===== Interface editar finalizar opções
	
	$_GESTOR['interface']['editar']['finalizar'] = Array(
		'id' => $id,
		'metaDados' => $metaDados,
		'banco' => Array(
			'nome' => $modulo['tabela']['nome'],
			'id' => $modulo['tabela']['id'],
			'status' => $modulo['tabela']['status'],
		),
		'botoes' => Array(
			'adicionar' => Array(
				'url' => $_GESTOR['url-raiz'].$_GESTOR['modulo-id'].'/adicionar/',
				'rotulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-insert')),
				'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-insert')),
				'icon' => 'plus circle',
				'cor' => 'blue',
			),
			'status' => Array(
				'url' => $_GESTOR['url-raiz'].$_GESTOR['modulo-id'].'/?opcao=status&'.$modulo['tabela']['status'].'='.($status_atual == 'A' ? 'I' : 'A' ).'&'.$modulo['tabela']['id'].'='.$id.'&redirect='.urlencode($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id),
				'rotulo' => ($status_atual == 'A' ? gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-desactive')) : gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-active')) ),
				'tooltip' => ($status_atual == 'A' ? gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-desactive')) : gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-active'))),
				'icon' => ($status_atual == 'A' ? 'eye' : 'eye slash' ),
				'cor' => ($status_atual == 'A' ? 'green' : 'brown' ),
			),
			'excluir' => Array(
				'url' => $_GESTOR['url-raiz'].$_GESTOR['modulo-id'].'/?opcao=excluir&'.$modulo['tabela']['id'].'='.$id,
				'rotulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-delete')),
				'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-delete')),
				'icon' => 'trash alternate',
				'cor' => 'red',
			),
		),
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				)
			)
		)
	);
}

/** Mudança de situação ou exclusão pela listagem e pelos botões: a guarda envolve a escrita da interface. */
function usuarios_perfis_acao($acao){
	global $_GESTOR;
	
	$id = $_GESTOR['modulo-registro-id'];
	$linha = interface_modulo_variavel_valor(Array('variavel' => $_GESTOR['modulo#'.$_GESTOR['modulo-id']]['tabela']['id_numerico']));
	$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar']['guarda'] = function($escrever) use ($id, $acao, $linha){
		return usuarios_perfis_mudar($id, $acao, function($ids) use ($escrever, $acao){
			global $_GESTOR;
			if($acao === 'situacao' && !in_array($_GESTOR['modulo-registro-status'], Array('A', 'I'), true)) return Array('ok' => false, 'code' => 'FORBIDDEN');
			
			$gravou = $escrever($ids);
			// REQ-410: a marca sai com o perfil. Senão, a atualização que o devolvesse criaria um segundo padrão no idioma.
			if($gravou && $acao === 'excluir') $gravou = banco_update('padrao=NULL', 'usuarios_perfis', 'WHERE id_usuarios_perfis IN ('.implode(',', array_map('intval', $ids)).')') !== false;
			
			return $gravou ? Array('ok' => true) : Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
		}, $linha);
	};
}

function usuarios_perfis_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	switch($_GESTOR['opcao']){
		case 'listar':
			$_GESTOR['tailwind-page-bundle'] = true; // req-224: listagem Tailwind com bundle
			$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar'] = Array(
				'banco' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campos' => Array(
						'nome',
						'padrao',
						$modulo['tabela']['data_criacao'],
						$modulo['tabela']['data_modificacao'],
					),
					'id' => $modulo['tabela']['id'],
					'status' => $modulo['tabela']['status'],
					'listar_idiomas' => true,
					'where' => "id_usuarios_dono IS NULL",
				),
				'tabela' => Array(
					'rodape' => true,
					'colunas' => Array(
						Array(
							'id' => 'nome',
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-name')),
							'ordenar' => 'asc',
						),
						Array(
							'id' => 'padrao',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-default-label')),
							'formatar' => Array(
								'valor_substituir_por_rotulo' => Array(
									Array(
										'valor' => '1',
										'rotulo' => '<b><span class="ui text blue">Sim</span></b>',
									),
								),
								'valor_senao_existe' => '<b><span class="ui text grey">Não</span></b>',
							)
						),
						Array(
							'id' => $modulo['tabela']['data_criacao'],
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),
							'formatar' => 'dataHora',
							'nao_procurar' => true,
						),
						Array(
							'id' => $modulo['tabela']['data_modificacao'],
							'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),
							'formatar' => 'dataHora',
							'nao_procurar' => true,
						),
					),
				),
				'opcoes' => Array(
					'editar' => Array(
						'url' => 'editar/',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-edit')),
						'icon' => 'edit',
						'cor' => 'basic blue',
					),
					'ativar' => Array(
						'opcao' => 'status',
						'status_atual' => 'I',
						'status_mudar' => 'A',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-active')),
						'icon' => 'eye slash',
						'cor' => 'basic brown',
					),
					'desativar' => Array(
						'opcao' => 'status',
						'status_atual' => 'A',
						'status_mudar' => 'I',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-desactive')),
						'icon' => 'eye',
						'cor' => 'basic green',
					),
					'excluir' => Array(
						'opcao' => 'excluir',
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-delete')),
						'icon' => 'trash alternate',
						'cor' => 'basic red',
					),
				),
				'botoes' => Array(
					'adicionar' => Array(
						'url' => 'adicionar/',
						'rotulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'label-button-insert')),
						'tooltip' => gestor_variaveis(Array('modulo' => 'interface','id' => 'tooltip-button-insert')),
						'icon' => 'plus circle',
						'cor' => 'blue',
					),
				),
	'resources' => [
		'pt-br' => [
			'layouts' => [],
			'pages' => [
			    [
			        'name' => 'Usuários Perfis',
			        'id' => 'usuarios-perfis',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'usuarios-perfis/',
			        'type' => 'system',
			        'option' => 'listar',
			        'root' => true,
			        'version' => '1.0',
			        'checksum' => [
			            'html' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => 'd41d8cd98f00b204e9800998ecf8427e',
			        ],
			    ],
			    [
			        'name' => 'Usuários Perfis - Adicionar',
			        'id' => 'usuarios-perfis-adicionar',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'usuarios-perfis/adicionar/',
			        'type' => 'system',
			        'option' => 'adicionar',
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '7c4ceb5911b832310b04ccdc267707a4',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '7c4ceb5911b832310b04ccdc267707a4',
			        ],
			    ],
			    [
			        'name' => 'Usuários Perfis - Editar',
			        'id' => 'usuarios-perfis-editar',
			        'layout' => 'layout-administrativo-do-gestor',
			        'path' => 'usuarios-perfis/editar/',
			        'type' => 'system',
			        'option' => 'editar',
			        'version' => '1.0',
			        'checksum' => [
			            'html' => '886ad1f0a721251fceb0b87516dbf9eb',
			            'css' => 'd41d8cd98f00b204e9800998ecf8427e',
			            'combined' => '886ad1f0a721251fceb0b87516dbf9eb',
			        ],
			    ],
			],
			'components' => [],
		],
	],
			);
		break;
	}
}

// ==== Start

function usuarios_perfis_start(){
	global $_GESTOR;
	
	gestor_incluir_bibliotecas();
	
	if($_GESTOR['ajax']){
		interface_ajax_iniciar();
		
		switch($_GESTOR['ajax-opcao']){
			case 'buscar-pagina-inicial': usuarios_perfis_ajax_buscar_pagina_inicial(); break;
			case 'previa': usuarios_perfis_ajax_previa(); break;
		}
		
		interface_ajax_finalizar();
	} else {
		usuarios_perfis_interfaces_padroes();
		
		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			case 'adicionar': usuarios_perfis_adicionar(); break;
			case 'editar': usuarios_perfis_editar(); break;
			case 'status': usuarios_perfis_acao('situacao'); break;
			case 'excluir': usuarios_perfis_acao('excluir'); break;
		}
		
		interface_finalizar();
	}
}

usuarios_perfis_start();

?>

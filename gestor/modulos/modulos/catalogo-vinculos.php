<?php
/**
 * REQ-381 / BATCH-391: vínculos, prévia de impacto e permissões efetivas do catálogo (grupos, módulos e operações).
 *
 * Só lê. Nenhuma função daqui grava, repara ou apaga referência (DEC-136): a guarda de autoridade continua em
 * `autoridade-administrativa.php`, e a prévia é um passo de conferência, não de autorização.
 *
 * O item é sempre identificado por `id` (e, na operação, também pelo `modulo_id`): a chave `operacao` repete entre módulos.
 */

require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';

// ===== Apoio

function catalogo_texto(string $id, array $trocas = []): string {
	$texto = (string)gestor_variaveis(Array('modulo' => 'modulos','id' => $id));
	foreach($trocas as $nome => $valor) $texto = str_replace('{'.$nome.'}', (string)$valor, $texto);

	return $texto;
}

function catalogo_html($texto): string {
	return str_replace('[', '&#91;', htmlspecialchars((string)$texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')); // REQ-438: nome de conta não vira variável.
}

/** O operador abre a tela de destino? Sem isso não recebe o link nem o dado que ela mostraria. */
function catalogo_pode(string $modulo): bool {
	return gestor_permissao_modulo(false, $modulo) === true;
}

/** @param string $query Parâmetros ainda não codificados. */
function catalogo_url(string $modulo, string $caminho, array $query): string {
	global $_GESTOR;

	return gestor_idioma_registro_url($_GESTOR['url-raiz'].$modulo.'/'.$caminho.'?'.http_build_query($query));
}

function catalogo_link(string $modulo, string $id, string $rotulo): string {
	if(!catalogo_pode($modulo)) return catalogo_html($rotulo);

	return '<a class="underline" href="'.catalogo_html(catalogo_url($modulo, 'editar/', Array('id' => $id))).'">'.catalogo_html($rotulo).'</a>';
}

/** Filtro de idioma; '' vale para todos, como a desativação sem `listLanguage`. */
function catalogo_idioma_sql(string $idioma): string {
	return $idioma === '' ? '' : " AND language='".banco_escape_field($idioma)."'";
}

/** Primeira linha do item no idioma pedido. */
function catalogo_item(string $tabela, string $id, string $idioma): ?array {
	return autoridade_linhas("SELECT * FROM ".$tabela." WHERE id='".banco_escape_field($id)."'".catalogo_idioma_sql($idioma)." AND status!='D' LIMIT 1")[0] ?? null;
}

function catalogo_nome(string $tabela, string $id, string $idioma): string {
	return (string)(catalogo_item($tabela, $id, $idioma)['nome'] ?? $id);
}

// ===== Vínculos

/**
 * Perfis com a concessão do item. O perfil de equipe (com dono) não aparece na tela de perfis: vem só contado.
 *
 * @return array{perfis:array<string,string>,equipe:int} `perfis`: id => nome.
 */
function catalogo_perfis(string $tipo, string $id, string $idioma): array {
	[$tabela, $coluna] = autoridade_catalogo_tabela($tipo);
	$linhas = autoridade_linhas("SELECT id, nome, language, id_usuarios_dono FROM usuarios_perfis WHERE status!='D' AND id IN "
		."(SELECT perfil FROM usuarios_perfis_".$tabela." WHERE ".$coluna."='".banco_escape_field($id)."') ORDER BY nome, id");

	$perfis = Array(); $equipe = Array();
	foreach($linhas as $linha){
		if(!empty($linha['id_usuarios_dono'])){ $equipe[$linha['id']] = true; continue; }
		if(!isset($perfis[$linha['id']]) || $linha['language'] === $idioma) $perfis[$linha['id']] = (string)$linha['nome'];
	}

	return Array('perfis' => $perfis, 'equipe' => count($equipe));
}

/** @return array<int,array> Operações do módulo, no idioma. */
function catalogo_operacoes(string $modulo, string $idioma): array {
	return autoridade_linhas("SELECT id, nome, operacao, status FROM modulos_operacoes WHERE modulo_id='".banco_escape_field($modulo)."'".catalogo_idioma_sql($idioma)." AND status!='D' ORDER BY nome, id");
}

/** @return array<int,array> Módulos do grupo, no idioma. */
function catalogo_modulos_do_grupo(string $grupo, string $idioma): array {
	return autoridade_linhas("SELECT id, nome FROM modulos WHERE modulo_grupo_id='".banco_escape_field($grupo)."'".catalogo_idioma_sql($idioma)." AND status!='D' ORDER BY nome, id");
}

function catalogo_lista(string $titulo, array $itens): string {
	if(!$itens) $itens = Array(catalogo_html(catalogo_texto('vinculos-nenhum')));

	return '<p><strong>'.catalogo_html($titulo).'</strong></p><ul><li>'.implode('</li><li>', $itens).'</li></ul>';
}

function catalogo_lista_perfis(string $tipo, string $id, string $idioma): string {
	if(!catalogo_pode('usuarios-perfis')) return '';

	$dados = catalogo_perfis($tipo, $id, $idioma);
	$itens = Array();
	foreach($dados['perfis'] as $perfil => $nome){
		$itens[] = catalogo_link('usuarios-perfis', (string)$perfil, $nome)
			.(catalogo_pode('modulos') ? ' · <a class="underline" href="'.catalogo_html(catalogo_url('modulos', '', Array('consulta' => 'permissoes', 'perfil' => $perfil))).'">'.catalogo_html(catalogo_texto('vinculos-ver-permissoes')).'</a>' : '');
	}
	if($dados['equipe']) $itens[] = catalogo_html(catalogo_texto('vinculos-equipe', Array('n' => $dados['equipe'])));

	return catalogo_lista(catalogo_texto('vinculos-perfis'), $itens);
}

/** Painel de navegação da tela de edição: grupo, módulo, operações e perfis, conforme o acesso do operador. */
function catalogo_vinculos_html(string $tipo, string $id, string $idioma): string {
	$partes = Array();

	try {
		if($tipo === 'grupos'){
			if(catalogo_pode('modulos')){
				$partes[] = catalogo_lista(catalogo_texto('vinculos-modulos'), array_map(static fn($m) => catalogo_link('modulos', $m['id'], $m['nome']), catalogo_modulos_do_grupo($id, $idioma)));
			}
		} else {
			$item = catalogo_item($tipo === 'modulos' ? 'modulos' : 'modulos_operacoes', $id, $idioma);
			if($item === null) return '';
			$modulo = $tipo === 'modulos' ? $item : catalogo_item('modulos', (string)$item['modulo_id'], $idioma);
			if($tipo === 'operacoes' && $modulo !== null){
				$partes[] = catalogo_lista(catalogo_texto('vinculos-modulo'), Array(catalogo_link('modulos', (string)$modulo['id'], (string)$modulo['nome'])));
			}
			$grupo = (string)($modulo['modulo_grupo_id'] ?? '');
			// O nome do módulo já está no seletor desta tela; o do grupo, na operação, só para quem abre Grupos.
			if($grupo !== '' && ($tipo === 'modulos' || catalogo_pode('modulos-grupos'))){
				$partes[] = catalogo_lista(catalogo_texto('vinculos-grupo'), Array(catalogo_link('modulos-grupos', $grupo, catalogo_nome('modulos_grupos', $grupo, $idioma))));
			}
			if($tipo === 'modulos' && catalogo_pode('modulos-operacoes')){
				$partes[] = catalogo_lista(catalogo_texto('vinculos-operacoes'), array_map(static fn($o) => catalogo_link('modulos-operacoes', $o['id'], $o['nome']), catalogo_operacoes($id, $idioma)));
			}
			$partes[] = catalogo_lista_perfis($tipo, $id, $idioma);
		}
	} catch(AutoridadeIndisponivelException $e){
		$partes = Array('<p>'.catalogo_html(autoridade_mensagem('AUTORIDADE_INDISPONIVEL')).'</p>');
	}

	$partes = array_filter($partes);
	if(!$partes) return '';

	return '<div id="catalogo-vinculos" class="c2fc-alerta c2fc-alerta-info" role="note"><div><p><strong>'.catalogo_html(catalogo_texto('vinculos-titulo')).'</strong></p>'
		.'<p>'.catalogo_html(catalogo_texto('vinculos-menu-autorizacao')).'</p>'.implode('', $partes).'</div></div>';
}

// ===== Prévia de impacto

/** Há outro item com o mesmo nome no idioma (na operação, no mesmo módulo)? */
function catalogo_nome_repetido(string $tabela, string $id, string $nome, string $idioma, string $extra = ''): bool {
	return autoridade_linhas("SELECT id FROM ".$tabela." WHERE nome='".banco_escape_field($nome)."' AND id!='".banco_escape_field($id)."' AND language='".banco_escape_field($idioma)."' AND status!='D'".$extra." LIMIT 1") !== [];
}

/** A guarda recusaria a escrita? Sem conferir, também não há prévia: a guarda é quem recusa e avisa. */
function catalogo_recusa_certa(string $tipo, string $id, bool $define): bool {
	try {
		return autoridade_catalogo_decidir((int)(gestor_usuario()['id_usuarios'] ?? 0), $tipo, $id, $define) !== 'OK';
	} catch(AutoridadeIndisponivelException $e){
		return true;
	}
}

/**
 * O que a mudança atinge. Só lê. Leitura indisponível vira conflito: nada é gravado sem confirmação.
 *
 * Chaves de `$mudancas`: `mover` (grupo do módulo ou módulo da operação de destino), `renomear` (array com `nome`),
 * `id_novo`, `chave` (nova chave da operação) e `desativar`.
 *
 * @return array{menu:string[],autorizacao:string[],conflitos:string[]}|null `null` quando não há vínculo nem conflito.
 */
function catalogo_previa(string $tipo, string $id, string $idioma, array $mudancas): ?array {
	try {
		return catalogo_previa_calcular($tipo, $id, $idioma, $mudancas);
	} catch(AutoridadeIndisponivelException $e){
		return Array('menu' => Array(), 'autorizacao' => Array(), 'conflitos' => Array(autoridade_mensagem('AUTORIDADE_INDISPONIVEL')));
	}
}

function catalogo_previa_calcular(string $tipo, string $id, string $idioma, array $mudancas): ?array {
	$menu = Array(); $autorizacao = Array(); $conflitos = Array();
	$mover = array_key_exists('mover', $mudancas);
	$renomear = $mudancas['renomear'] ?? null;
	$idNovo = $mudancas['id_novo'] ?? null;
	$chave = $mudancas['chave'] ?? null;
	$desativar = !empty($mudancas['desativar']);

	$contar = static function(string $modulo, int $n, string $texto): array {
		if(!$n) return Array();

		return Array(catalogo_pode($modulo) ? catalogo_texto($texto, Array('n' => $n)) : catalogo_texto('previa-restrito'));
	};

	if($tipo === 'grupos'){
		$n = count(array_unique(array_column(catalogo_modulos_do_grupo($id, $idioma), 'id')));
		if($desativar) $menu = $contar('modulos', $n, 'previa-grupo-desativar');
		if($renomear !== null){
			$menu = array_merge($menu, $contar('modulos', $n, 'previa-grupo-renomear'));
			if(catalogo_nome_repetido('modulos_grupos', $id, $renomear['nome'], $idioma)) $conflitos[] = catalogo_texto('previa-nome-repetido');
		}
		if($idNovo !== null && $n) $conflitos[] = catalogo_texto('previa-id-orfao', Array('antigo' => $id, 'novo' => $idNovo));
	} else {
		$dados = catalogo_perfis($tipo, $id, $idioma);
		$perfis = count($dados['perfis']) + $dados['equipe'];
		$item = catalogo_item($tipo === 'modulos' ? 'modulos' : 'modulos_operacoes', $id, $idioma);
		if($item === null) return null;

		if($tipo === 'modulos'){
			$operacoes = count(array_unique(array_column(catalogo_operacoes($id, $idioma), 'id')));
			if($mover){
				$de = (string)($item['modulo_grupo_id'] ?? ''); $para = (string)$mudancas['mover'];
				$menu[] = catalogo_texto('previa-modulo-mover', Array(
					'de' => $de === '' ? '—' : catalogo_nome('modulos_grupos', $de, $idioma),
					'para' => $para === '' ? '—' : catalogo_nome('modulos_grupos', $para, $idioma),
				));
			}
			if($renomear !== null && ($perfis || $operacoes)) $menu[] = catalogo_texto('previa-nome-menu', Array('idioma' => $idioma));
			if($renomear !== null && catalogo_nome_repetido('modulos', $id, $renomear['nome'], $idioma)) $conflitos[] = catalogo_texto('previa-nome-repetido');
			if($desativar){
				$autorizacao = array_merge($autorizacao, $contar('usuarios-perfis', $perfis, 'previa-modulo-desativar-perfis'), $contar('modulos-operacoes', $operacoes, 'previa-modulo-desativar-operacoes'));
			}
			if($idNovo !== null && ($perfis || $operacoes)){
				$conflitos[] = catalogo_texto('previa-id-orfao', Array('antigo' => $id, 'novo' => $idNovo));
				$conflitos = array_merge($conflitos, $contar('usuarios-perfis', $perfis, 'previa-perfis-orfaos'), $contar('modulos-operacoes', $operacoes, 'previa-operacoes-orfas'));
			} else if($perfis && ($mover || $renomear !== null)) {
				$autorizacao = array_merge($autorizacao, $contar('usuarios-perfis', $perfis, 'previa-perfis-mantidos'));
			}
		} else {
			$modulo = (string)$item['modulo_id'];
			if($mover){
				$destino = (string)$mudancas['mover'];
				$autorizacao[] = catalogo_texto('previa-operacao-mover', Array('de' => catalogo_nome('modulos', $modulo, $idioma), 'para' => catalogo_nome('modulos', $destino, $idioma)));
				$autorizacao = array_merge($autorizacao, $contar('usuarios-perfis', $perfis, 'previa-perfis-mantidos'));
				$sem = autoridade_linhas("SELECT COUNT(DISTINCT perfil) AS n FROM usuarios_perfis_modulos_operacoes WHERE operacao='".banco_escape_field($id)."'"
					." AND perfil NOT IN (SELECT perfil FROM usuarios_perfis_modulos WHERE modulo='".banco_escape_field($destino)."')");
				$conflitos = array_merge($conflitos, $contar('usuarios-perfis', (int)($sem[0]['n'] ?? 0), 'previa-perfis-sem-destino'));
				if(autoridade_linhas("SELECT id FROM modulos_operacoes WHERE modulo_id='".banco_escape_field($destino)."' AND operacao='".banco_escape_field((string)$item['operacao'])."' AND id!='".banco_escape_field($id)."' AND status!='D' LIMIT 1")){
					$conflitos[] = catalogo_texto('previa-chave-repetida', Array('chave' => $item['operacao']));
				}
			}
			if($renomear !== null){
				if($perfis) $autorizacao = array_merge($autorizacao, $contar('usuarios-perfis', $perfis, $idNovo === null ? 'previa-perfis-mantidos' : 'previa-perfis-orfaos'));
				if(catalogo_nome_repetido('modulos_operacoes', $id, $renomear['nome'], $idioma, " AND modulo_id='".banco_escape_field($modulo)."'")) $conflitos[] = catalogo_texto('previa-nome-repetido');
			}
			if($idNovo !== null && $perfis) $conflitos[] = catalogo_texto('previa-id-orfao', Array('antigo' => $id, 'novo' => $idNovo));
			if($chave !== null) $conflitos[] = catalogo_texto('previa-chave-mudar', Array('antigo' => $item['operacao'], 'novo' => $chave));
			if($desativar && $perfis){
				$autorizacao = array_merge($autorizacao, $contar('usuarios-perfis', $perfis, 'previa-perfis-com-operacao'));
				$autorizacao[] = catalogo_texto('previa-operacao-desativar');
			}
		}
	}

	if(!$menu && !$autorizacao && !$conflitos) return null;

	// Mover e renomear juntos repetiriam a mesma contagem.
	return Array('menu' => array_values(array_unique($menu)), 'autorizacao' => array_values(array_unique($autorizacao)), 'conflitos' => array_values(array_unique($conflitos)));
}

/** Amarra a confirmação à sessão, ao item, às mudanças e ao impacto mostrado: se algo mudar, a prévia volta. */
function catalogo_previa_token(string $tipo, string $id, string $idioma, array $mudancas, array $previa): string {
	return hash_hmac('sha256', (string)json_encode(Array($tipo, $id, $idioma, $mudancas, $previa)), (string)gestor_csrf_token());
}

function catalogo_previa_confirmada(string $token, $recebido): bool {
	return is_string($recebido) && hash_equals($token, $recebido);
}

/**
 * Quadro da prévia. Na edição, `$confirmarUrl` é vazio e a confirmação é o reenvio do próprio formulário;
 * na desativação, é o link da mesma ação com o token.
 */
function catalogo_previa_html(array $previa, string $token, string $cancelarUrl, string $confirmarUrl = ''): string {
	$html = '<div id="catalogo-previa" class="c2fc-alerta c2fc-alerta-aviso" role="alert"><div><p><strong>'.catalogo_html(catalogo_texto('previa-titulo')).'</strong></p>';
	foreach(Array('menu' => 'previa-secao-menu', 'autorizacao' => 'previa-secao-autorizacao', 'conflitos' => 'previa-secao-conflitos') as $secao => $titulo){
		if(!$previa[$secao]) continue;
		$html .= '<p><strong>'.catalogo_html(catalogo_texto($titulo)).'</strong></p><ul><li>'.implode('</li><li>', array_map('catalogo_html', $previa[$secao])).'</li></ul>';
	}
	$html .= '<p>'.catalogo_html(catalogo_texto('previa-sem-reparo')).'</p><p>';
	if($confirmarUrl === ''){
		$html .= '<input type="hidden" name="confirmacao_impacto" value="'.catalogo_html($token).'">'
			.'<button type="submit" class="c2fc-botao c2fc-botao-primario">'.catalogo_html(catalogo_texto('previa-confirmar')).'</button> ';
	} else {
		$html .= '<a class="c2fc-botao c2fc-botao-primario" data-confirmar-impacto href="'.catalogo_html($confirmarUrl).'">'.catalogo_html(catalogo_texto('previa-confirmar')).'</a> ';
	}
	$html .= '<a class="c2fc-botao c2fc-botao-fantasma" href="'.catalogo_html($cancelarUrl).'">'.catalogo_html(catalogo_texto('previa-cancelar')).'</a></p></div></div>';

	return $html;
}

// ===== Desativação (ação GET da listagem e dos botões)

/** Situação que não é nem ativar nem desativar: nada é gravado. */
function catalogo_situacao_recusar(): bool {
	interface_alerta(Array('redirect' => true, 'msg' => catalogo_texto('previa-situacao-invalida')));

	return false;
}

/** Idiomas que a desativação grava: o de `listLanguage` ou, sem ele, todos (''). */
function catalogo_desativacao_escopo(): string {
	return isset($_GET['listLanguage']) && is_string($_GET['listLanguage']) ? $_GET['listLanguage'] : '';
}

/** Caminho da tela de edição, relativo à raiz. Item sem linha no idioma do registro abre num idioma que o tem. */
function catalogo_desativacao_tela(string $tipo, string $modulo, string $id, array $query): string {
	$tabela = $tipo === 'grupos' ? 'modulos_grupos' : ($tipo === 'modulos' ? 'modulos' : 'modulos_operacoes');
	$caminho = $modulo.'/editar/?'.http_build_query(Array('id' => $id) + $query);
	if(catalogo_item($tabela, $id, gestor_idioma_registro()) !== null) return gestor_idioma_registro_url($caminho);

	$outro = (string)(catalogo_item($tabela, $id, '')['language'] ?? '');

	return $outro === '' ? $caminho : $caminho.'&record_lang='.rawurlencode($outro);
}

/**
 * A desativação sem confirmação não grava: vai para a tela do item com a prévia. Retorna sem efeito quando não há
 * vínculo ou quando o token confere.
 */
function catalogo_desativacao_conferir(string $tipo, string $modulo, string $id): void {
	$escopo = catalogo_desativacao_escopo();
	$previa = catalogo_previa($tipo, $id, $escopo, Array('desativar' => true));
	if($previa === null) return;
	if(catalogo_previa_confirmada(catalogo_previa_token($tipo, $id, $escopo, Array('desativar' => true), $previa), $_GET['confirmacao_impacto'] ?? null)) return;

	$query = Array('previa' => 'desativar') + ($escopo === '' ? Array() : Array('listLanguage' => $escopo));
	// `gestor_redirecionar()` recebe o caminho relativo; ela própria põe a raiz.
	gestor_redirecionar(catalogo_desativacao_tela($tipo, $modulo, $id, $query));
}

/** Prévia pedida pela ação de desativar, na tela de edição (GET). Só mostra; confirmar repete a ação com o token. */
function catalogo_desativacao_html(string $tipo, string $modulo, string $id): string {
	global $_GESTOR;

	if(($_GET['previa'] ?? '') !== 'desativar') return '';
	$escopo = catalogo_desativacao_escopo();
	$previa = catalogo_previa($tipo, $id, $escopo, Array('desativar' => true));
	if($previa === null) return '';

	$query = Array('opcao' => 'status', 'status' => 'I', 'id' => $id, 'redirect' => catalogo_desativacao_tela($tipo, $modulo, $id, Array()),
		'confirmacao_impacto' => catalogo_previa_token($tipo, $id, $escopo, Array('desativar' => true), $previa));
	if($escopo !== '') $query['listLanguage'] = $escopo;
	$confirmar = interface_url_csrf($_GESTOR['url-raiz'].$modulo.'/?'.http_build_query($query));

	return catalogo_previa_html($previa, '', catalogo_url($modulo, 'editar/', Array('id' => $id)), $confirmar);
}

// ===== Permissões efetivas

/**
 * Operações de todos os idiomas e situações, por `id`. `ativa` segue `gestor_acesso()`: há linha `A` no idioma, naquele
 * módulo, com este `id` ou esta chave. Sem ela, a verificação comum vale pelo acesso ao módulo.
 *
 * @return array<string,array{nome:string,modulo:string,ativa:bool}>
 */
function catalogo_operacoes_todas(string $idioma): array {
	$linhas = autoridade_linhas("SELECT id, nome, operacao, modulo_id, status, language FROM modulos_operacoes ORDER BY nome, id");
	$ativas = Array(); $operacoes = Array(); $preferida = Array();
	foreach($linhas as $l){
		if($l['language'] === $idioma && $l['status'] === 'A') $ativas[$l['modulo_id']][$l['id']] = $ativas[$l['modulo_id']][$l['operacao']] = true;
		$peso = ($l['language'] === $idioma ? 2 : 0) + ($l['status'] !== 'D' ? 1 : 0);
		if(!isset($preferida[$l['id']]) || $peso > $preferida[$l['id']]){
			$preferida[$l['id']] = $peso;
			$operacoes[$l['id']] = Array('nome' => (string)$l['nome'], 'modulo' => (string)$l['modulo_id']);
		}
	}
	foreach($operacoes as $id => $o) $operacoes[$id]['ativa'] = isset($ativas[$o['modulo']][$id]);

	return $operacoes;
}

/** @return array<int,array{0:string,1:string,2:string}> Linhas [item, origem, situação] de um perfil. */
function catalogo_permissoes_perfil(string $perfil, string $nomePerfil, bool $ativo, string $idioma): array {
	$p = banco_escape_field($perfil);
	$origem = catalogo_texto('permissoes-origem-perfil', Array('perfil' => $nomePerfil));
	$modulos = array_column(autoridade_linhas("SELECT DISTINCT modulo FROM usuarios_perfis_modulos WHERE perfil='".$p."' ORDER BY modulo"), 'modulo');
	$linhas = Array(); $passam = Array();

	foreach($modulos as $modulo){
		$item = catalogo_item('modulos', (string)$modulo, $idioma);
		$situacao = !$ativo ? 'permissoes-perfil-inativo' : ($item === null ? 'permissoes-nao-cadastrado' : ($item['status'] !== 'A' ? 'permissoes-desativado' : 'permissoes-vale'));
		if($situacao === 'permissoes-vale') $passam[$modulo] = true;
		$linhas[] = Array(catalogo_texto('permissoes-item-modulo', Array('nome' => $item['nome'] ?? $modulo)), $origem, catalogo_texto($situacao));
	}

	$concedidas = array_column(autoridade_linhas("SELECT DISTINCT operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='".$p."' ORDER BY operacao"), 'operacao');
	$todas = catalogo_operacoes_todas($idioma);
	// Às concedidas somam-se as desativadas dos módulos que o perfil abre: a verificação comum as aceita.
	foreach($todas as $id => $o) if(!$o['ativa'] && isset($passam[$o['modulo']]) && !in_array($id, $concedidas, true)) $concedidas[] = $id;

	foreach($concedidas as $id){
		$o = $todas[$id] ?? null;
		if(!$ativo) $situacao = 'permissoes-perfil-inativo';
		else if($o === null) $situacao = 'permissoes-nao-cadastrado';
		else if(!in_array($o['modulo'], $modulos, true)) $situacao = 'permissoes-sem-modulo';
		else if(!isset($passam[$o['modulo']])) $situacao = 'permissoes-desativado';
		else $situacao = $o['ativa'] ? 'permissoes-vale' : 'permissoes-vale-pelo-modulo';

		$linhas[] = Array(catalogo_texto('permissoes-item-operacao', Array(
			'nome' => $o['nome'] ?? $id,
			'modulo' => $o === null ? '—' : catalogo_nome('modulos', $o['modulo'], $idioma),
		)), $origem, catalogo_texto($situacao));
	}

	return $linhas;
}

/** Permissões que valem para a conta, decididas por `gestor_acesso()`, a mesma conferência das telas. */
function catalogo_permissoes_usuario(array $usuario, string $origem, string $idioma): array {
	$linhas = Array();
	$todas = catalogo_operacoes_todas($idioma);
	foreach(autoridade_linhas("SELECT id, nome FROM modulos WHERE status='A' AND language='".banco_escape_field($idioma)."' ORDER BY nome, id") as $modulo){
		if(!admin_consultar(static fn() => gestor_acesso(false, $modulo['id'], $usuario))) continue;
		$linhas[] = Array(catalogo_texto('permissoes-item-modulo', Array('nome' => $modulo['nome'])), $origem, catalogo_texto('permissoes-vale'));
		foreach($todas as $id => $o){
			if($o['modulo'] !== (string)$modulo['id'] || !admin_consultar(static fn() => gestor_acesso((string)$id, $modulo['id'], $usuario))) continue;
			$linhas[] = Array(catalogo_texto('permissoes-item-operacao', Array('nome' => $o['nome'], 'modulo' => $modulo['nome'])), $origem,
				catalogo_texto($o['ativa'] ? 'permissoes-vale' : 'permissoes-vale-pelo-modulo'));
		}
	}

	return $linhas;
}

/**
 * Consulta de permissões efetivas por perfil ou usuário. Exige abrir Perfis de Usuários; por usuário, também Usuários.
 */
function catalogo_permissoes_html(): string {
	try {
		return catalogo_permissoes_consultar();
	} catch(AutoridadeIndisponivelException $e){
		return '<div class="c2fc-alerta c2fc-alerta-erro" role="alert"><div><p>'.catalogo_html(autoridade_mensagem('AUTORIDADE_INDISPONIVEL')).'</p></div></div>';
	}
}

function catalogo_permissoes_consultar(): string {
	global $_GESTOR;

	$idioma = (string)$_GESTOR['linguagem-codigo'];
	$aviso = static fn(string $id) => '<div class="c2fc-alerta c2fc-alerta-info" role="note"><div><p>'.catalogo_html(catalogo_texto($id)).'</p></div></div>';
	if(!catalogo_pode('usuarios-perfis') || ($_GESTOR['distributed-context']['delegado'] ?? false) === true) return $aviso('permissoes-sem-acesso');
	$porUsuario = catalogo_pode('usuarios');

	$perfil = is_string($_GET['perfil'] ?? null) ? trim($_GET['perfil']) : '';
	$login = $porUsuario && is_string($_GET['usuario'] ?? null) ? trim($_GET['usuario']) : '';

	$perfis = Array();
	foreach(autoridade_linhas("SELECT id, nome, status, language FROM usuarios_perfis WHERE status!='D' AND id_usuarios_dono IS NULL ORDER BY nome, id") as $linha){
		if(!isset($perfis[$linha['id']]) || $linha['language'] === $idioma) $perfis[$linha['id']] = $linha;
	}

	$html = '<form method="get" action="'.catalogo_html($_GESTOR['url-raiz'].'modulos/').'" class="space-y-4"><input type="hidden" name="consulta" value="permissoes">'
		.'<div class="c2fc-campo"><label class="c2fc-campo-rotulo" for="perfil">'.catalogo_html(catalogo_texto('permissoes-perfil')).'</label><select id="perfil" name="perfil" class="c2fc-campo-entrada"><option value="">—</option>';
	foreach($perfis as $id => $linha) $html .= '<option value="'.catalogo_html($id).'"'.((string)$id === $perfil ? ' selected' : '').'>'.catalogo_html($linha['nome']).'</option>';
	$html .= '</select></div>';
	if($porUsuario){
		$html .= '<div class="c2fc-campo"><label class="c2fc-campo-rotulo" for="usuario">'.catalogo_html(catalogo_texto('permissoes-usuario')).'</label>'
			.'<input type="text" id="usuario" name="usuario" class="c2fc-campo-entrada" value="'.catalogo_html($login).'"></div>';
	}
	$html .= '<button type="submit" class="c2fc-botao c2fc-botao-primario">'.catalogo_html(catalogo_texto('permissoes-consultar')).'</button></form>';

	$linhas = null; $cabecalho = '';
	if($login !== ''){
		$l = banco_escape_field($login);
		$conta = autoridade_linhas("SELECT id_usuarios, id, nome, status, id_usuarios_perfis, id_usuarios_pai FROM usuarios WHERE status!='D' AND (usuario='".$l."' OR email='".$l."') LIMIT 1")[0] ?? null;
		if($conta === null) return $html.$aviso('permissoes-usuario-nao-encontrado');

		$cabecalho = catalogo_link('usuarios', (string)$conta['id'], (string)$conta['nome']);
		$slug = gestor_perfil_vigente($conta['id_usuarios_perfis']);
		if($conta['status'] !== 'A' || $slug === null) return $html.'<p>'.$cabecalho.'</p>'.$aviso('permissoes-conta-sem-efeito');

		$nomePerfil = (string)($perfis[$slug]['nome'] ?? $slug);
		$origem = catalogo_texto(empty($conta['id_usuarios_pai']) ? 'permissoes-origem-perfil' : 'permissoes-origem-equipe', Array('perfil' => $nomePerfil));
		if(isset($perfis[$slug])) $cabecalho .= ' · '.catalogo_link('usuarios-perfis', $slug, $nomePerfil);
		$linhas = catalogo_permissoes_usuario($conta, $origem, $idioma);
	} else if($perfil !== ''){
		if(!isset($perfis[$perfil])) return $html.$aviso('permissoes-perfil-nao-encontrado');

		$cabecalho = catalogo_link('usuarios-perfis', $perfil, (string)$perfis[$perfil]['nome']);
		$linhas = catalogo_permissoes_perfil($perfil, (string)$perfis[$perfil]['nome'], $perfis[$perfil]['status'] === 'A', $idioma);
	}

	if($linhas === null) return $html;
	if(!$linhas) return $html.'<p>'.$cabecalho.'</p>'.$aviso('permissoes-nenhuma');

	$html .= '<p>'.$cabecalho.'</p><div class="c2fc-tabela-caixa"><table id="catalogo-permissoes" class="c2fc-tabela"><thead><tr>';
	foreach(Array('permissoes-coluna-item', 'permissoes-coluna-origem', 'permissoes-coluna-situacao') as $coluna) $html .= '<th>'.catalogo_html(catalogo_texto($coluna)).'</th>';
	$html .= '</tr></thead><tbody>';
	foreach($linhas as $linha) $html .= '<tr><td>'.implode('</td><td>', array_map('catalogo_html', $linha)).'</td></tr>';

	return $html.'</tbody></table></div>';
}

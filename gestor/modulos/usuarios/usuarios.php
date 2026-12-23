<?php

global $_GESTOR;

$_GESTOR['modulo-id']							=	'usuarios';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = json_decode(file_get_contents(__DIR__ . '/usuarios.json'), true);

/**
 * REQ-353 (C-XSS-002): escapa para HTML (texto e atributo `value="…"`) um dado de usuário que o
 * próprio usuário, ou o cadastro público, grava; desarma também o marcador de variável `@[[`.
 *
 * @param mixed $valor Valor bruto.
 * @return string
 */
function usuarios_html($valor){
	return str_replace('@[[', '&#64;[[', htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * REQ-405: executa a mudança da conta com a autoridade do operador (`autoridade_conta_mudar()`).
 *
 * Ter este módulo não dá autoridade sobre quem alcança mais que o operador. Na recusa nada é gravado e o aviso fica
 * na sessão para a próxima página.
 *
 * @param int $alvo Conta alterada; 0 cria.
 * @param string[] $campos `credencial`, `perfil`, `situacao`; vazio para os demais dados.
 * @param callable $escrever `fn(?array $contaAtual): array{ok:bool,code?:string,id_usuarios?:int}`.
 * @return bool True quando gravou.
 */
function usuarios_mudar($alvo, $campos, $escrever){
	global $_GESTOR;
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
	
	$operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);
	$id = $_GESTOR['modulo-registro-id'] ?? null;
	
	// A tela abre a conta pelo identificador textual, que muda junto com o nome. A autoridade e a escrita são da chave
	// numérica; se, sob a trava, ela já não tem o identificador pedido, o pedido era para outra conta.
	$resultado = autoridade_conta_mudar($operador, (int)$alvo, $campos, function($conta) use ($escrever, $id){
		if($conta !== null && (string)$conta['id'] !== (string)$id) return Array('ok' => false, 'code' => 'FORMULARIO_OBSOLETO');
		return $escrever($conta);
	});
	
	if($resultado['ok']){
		if($campos) autoridade_auditar('conta-alterada', Array('operador' => $operador, 'alvo' => $alvo ?: ($resultado['id_usuarios'] ?? 0), 'campos' => $campos));
		return true;
	}
	
	autoridade_auditar('conta-recusada', Array('operador' => $operador, 'alvo' => $alvo, 'campos' => $campos, 'motivo' => strtolower($resultado['code'])));
	interface_alerta(Array('redirect' => true, 'msg' => autoridade_mensagem($resultado['code'])));
	
	return false;
}

/**
 * REQ-380: encerra de vez as sessões e os tokens da conta. Chamar dentro da escrita de `usuarios_mudar()`.
 *
 * Vale também ao reativar: o que uma suspensão antiga deixou gravado não pode voltar a valer.
 *
 * REQ-376: o vínculo administrativo cai junto. `$motivo` fica no registro do encerramento.
 */
function usuarios_acessos_encerrar($id_usuarios, $motivo){
	global $_GESTOR;
	
	autoridade_vinculo_encerrar_da_conta((int)$id_usuarios, $motivo, (int)(gestor_usuario()['id_usuarios'] ?? 0));

	$conta = "WHERE id_usuarios='".(int)$id_usuarios."'";
	if(banco_delete('usuarios_tokens', $conta) === false || banco_delete('oauth2_tokens', $conta) === false) return false;
	
	// Instalação antiga pode não ter a tabela. Lista de tabelas vazia é leitura que falhou: sem saber das chaves, nada é gravado.
	if(!gestor_schema_tabela_existe('usuarios_api_tokens')) return !empty($_GESTOR['schema-tabelas']);
	
	return banco_update("status='R', data_modificacao=NOW()", 'usuarios_api_tokens', $conta." AND status<>'R'") !== false;
}

// ==== Vínculo administrativo (REQ-376)

/**
 * Operador do painel que pode tratar do vínculo da conta: sessão web comum, com vínculo válido, sobre outra conta.
 *
 * @param array $conta Retorno de `autoridade_conta_alvo()`.
 * @return array{0:int,1:string} Conta de quem pede e `OK` ou o código da recusa. Leitura que falha lança exceção.
 */
function usuarios_vinculo_operador($conta){
	$usuario = gestor_usuario();
	$operador = (int)($usuario['id_usuarios'] ?? 0);

	return Array($operador, $operador <= 0 || admin_canal($usuario) !== 'web' ? 'FORBIDDEN' : autoridade_vinculo_operador($operador, $conta));
}

/**
 * Bloco do vínculo em Usuários › Editar. Some para a própria conta, membro de equipe e operador sem vínculo.
 *
 * Só orienta a tela: quem decide é `usuarios_ajax_vinculo()`.
 */
function usuarios_vinculo_tela($pagina, $id_usuarios){
	global $_GESTOR;
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';

	$abre = '<!-- admin-vinculo < -->';
	$fecha = '<!-- admin-vinculo > -->';
	$bloco = modelo_tag_val($pagina, $abre, $fecha);
	if($bloco === '') return $pagina;

	$texto = static fn($id) => usuarios_html(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'admin-link-'.$id)));

	try {
		$conta = autoridade_conta_alvo((int)$id_usuarios);
		$dados = admin_conta((int)$id_usuarios);
		$code = $conta === null || $dados === null || !empty($dados['id_usuarios_pai']) || !empty($dados['id_hosts']) ? 'CONTA_INELEGIVEL' : usuarios_vinculo_operador($conta)[1];
		if($code !== 'OK' && $code !== 'TERCEIRO_PRIVILEGIADO') return modelo_tag_in($pagina, $abre, $fecha, '');

		$situacao = admin_vinculo_ler((int)$id_usuarios);
		$vinculo = $situacao === 'ativo' ? (autoridade_vinculo_vigentes((int)$id_usuarios, admin_instalacao_id())[0] ?? Array()) : Array();
		$elegivel = admin_conta_propria($dados) && admin_conta_administrativa($dados);
	} catch(Throwable $erro){
		return modelo_tag_in($pagina, $abre, $fecha, '');
	}

	// Registro que não confere não vale, mas continua em vigor no banco: pode ser substituído ou encerrado.
	$conceder = $code === 'OK' && $elegivel && in_array($situacao, Array('ausente', 'lacre-invalido'), true);
	$revogar = $code === 'OK' && in_array($situacao, Array('ativo', 'lacre-invalido'), true);

	// Lacre certo em conta suspensa ou sem perfil administrativo: o vínculo existe, mas não dá acesso a nada.
	$semEfeito = $situacao === 'ativo' && !$elegivel;

	$nota = '';
	if($semEfeito) $nota = $texto('note-ineffective').($code !== 'OK' ? ' '.$texto('note-out-of-reach') : '');
	elseif($situacao === 'lacre-invalido') $nota = $texto('note-invalid');
	elseif($situacao === 'ilegivel') $nota = $texto('note-unreadable');
	elseif($code !== 'OK') $nota = $texto('note-out-of-reach');
	elseif($situacao === 'ausente' && !$elegivel) $nota = $texto('note-ineligible');

	foreach(Array('dados' => !empty($vinculo), 'nota' => $nota !== '', 'conceder' => $conceder, 'revogar' => $revogar, 'dialogo' => $conceder || $revogar) as $celula => $fica){
		if(!$fica) $bloco = modelo_tag_in($bloco, '<!-- admin-vinculo-'.$celula.' < -->', '<!-- admin-vinculo-'.$celula.' > -->', '');
	}

	$origem = (string)($vinculo['origem'] ?? '');
	// O motivo é texto livre: entra por último, para não ser lido como marcador.
	$bloco = modelo_var_troca_tudo($bloco, Array(
		'#admin-vinculo-alvo#' => (int)$id_usuarios,
		'#admin-vinculo-registro#' => usuarios_html($conta['id']),
		'#admin-vinculo-selo#' => $semEfeito || $situacao === 'ausente' ? 'inativo' : ($situacao === 'ativo' ? 'ativo' : 'recusado'),
		'#admin-vinculo-situacao#' => $texto('state-'.Array('ativo' => $semEfeito ? 'ineffective' : 'active', 'ausente' => 'none', 'lacre-invalido' => 'invalid', 'ilegivel' => 'unreadable')[$situacao]),
		'#admin-vinculo-nota#' => $nota,
		'#admin-vinculo-desde#' => $vinculo ? usuarios_html(interface_formatar_dado(Array('dado' => date('Y-m-d H:i:s', (int)$vinculo['criado_em']), 'formato' => 'dataHora'))) : '',
		'#admin-vinculo-origem#' => in_array($origem, ADMIN_ORIGENS, true) ? $texto('origin-'.$origem) : usuarios_html($origem),
		'#admin-vinculo-motivo#' => usuarios_html($vinculo['motivo'] ?? ''),
	));

	return modelo_tag_in($pagina, $abre, $fecha, $bloco);
}

/**
 * Texto da recusa em linguagem de quem usa. Código sem texto próprio usa o da autoridade; falha interna, o texto geral de
 * indisponibilidade.
 */
function usuarios_vinculo_mensagem($code){
	global $_GESTOR;

	if(in_array($code, Array('SEGREDO_AUSENTE', 'ENV_WRITE_FAILED'), true)) $code = 'AUTORIDADE_INDISPONIVEL';
	$texto = (string)gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => 'admin-link-error-'.strtolower(str_replace('_', '-', $code))));

	return $texto !== '' ? $texto : autoridade_mensagem($code);
}

/**
 * Concede ou revoga o vínculo pelo painel. A primeira concessão da instalação só existe pela linha de comando.
 *
 * O CSRF é conferido pelo roteador. A senha é pedida sempre, mesmo com confirmação recente, e só depois da autoridade e do
 * motivo, para uma recusa certa não gastar tentativa. A biblioteca confere tudo outra vez, sob a trava.
 */
function usuarios_ajax_vinculo($conceder){
	global $_GESTOR;
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';

	$recusar = static function($code, $http){
		http_response_code($http);
		$GLOBALS['_GESTOR']['ajax-json'] = Array('status' => 'error', 'code' => $code, 'message' => usuarios_vinculo_mensagem($code));
	};

	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){
		header('Allow: POST');
		return $recusar('METODO_INVALIDO', 405);
	}

	$alvo = is_string($_POST['alvo'] ?? null) && preg_match('/^[1-9][0-9]{0,9}$/D', $_POST['alvo']) ? (int)$_POST['alvo'] : 0;
	$motivo = is_string($_POST['motivo'] ?? null) ? trim($_POST['motivo']) : '';
	$senha = is_string($_POST['reautenticacao_senha'] ?? null) ? $_POST['reautenticacao_senha'] : null;
	$operador = 0;

	try {
		$conta = autoridade_conta_alvo($alvo);
		// A tela mostrou uma pessoa: se o número já não é o dela, o pedido não vale para outra.
		if($conta === null) $code = 'REGISTRO_INEXISTENTE';
		elseif((string)$conta['id'] !== (string)($_GESTOR['modulo-registro-id'] ?? '')) $code = 'FORMULARIO_OBSOLETO';
		else list($operador, $code) = usuarios_vinculo_operador($conta);
	} catch(Throwable $erro){
		$code = 'AUTORIDADE_INDISPONIVEL';
	}
	if($code === 'OK' && !admin_motivo_valido($motivo)) $code = 'MOTIVO_OBRIGATORIO';
	if($code === 'OK'){
		usuario_autorizacao_provisoria(Array('invalidar' => true));
		$code = usuario_reautenticar($senha)['code'];
	}
	if($code !== 'OK'){
		if($code !== 'REAUTH_REQUIRED') autoridade_auditar('vinculo-recusado', Array('operador' => $operador ?: (int)(gestor_usuario()['id_usuarios'] ?? 0), 'alvo' => $alvo, 'code' => $code));
	} else {
		$code = ($conceder ? autoridade_vinculo_conceder($alvo, $motivo, $operador) : autoridade_vinculo_revogar($alvo, $motivo, $operador))['code'];
	}

	if($code !== 'OK'){
		return $recusar($code, str_starts_with($code, 'REAUTH_') || in_array($code, Array('FORBIDDEN', 'AUTOACAO', 'TERCEIRO_PRIVILEGIADO'), true) ? 403
			: (str_starts_with($code, 'AUTORIDADE_') ? 503 : 422));
	}

	// A página recarrega com a situação nova, e o aviso aparece nela.
	interface_alerta(Array('redirect' => true, 'msg' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $conceder ? 'admin-link-granted' : 'admin-link-revoked'))));
	$_GESTOR['ajax-json'] = Array('status' => 'success');
}

// ==== Filtros da listagem (REQ-380)

/**
 * Condição de cada origem, na ordem em que vale: a primeira que bate. Conta sem nenhuma evidência fica como desconhecida.
 *
 * Login social vinculado não entra: também é gravado em conta que já existia.
 */
function usuarios_origem_condicoes(){
	return Array(
		'team' => 'COALESCE(id_usuarios_pai,0)<>0',
		'panel' => "id_usuarios IN (SELECT id FROM historico WHERE modulo='usuarios' AND campo='account-origin-panel' AND id IS NOT NULL)",
		'signup' => "(COALESCE(email_confirmado,0)=1 OR id_usuarios IN (SELECT id_usuarios FROM usuarios_tokens WHERE metodo_login='signup' AND id_usuarios IS NOT NULL)"
			." OR id_usuarios IN (SELECT id_usuarios FROM tokens WHERE id='new-register' AND id_usuarios IS NOT NULL))",
	);
}

function usuarios_origem_da_conta($id_usuarios){
	$sql = 'CASE';
	foreach(usuarios_origem_condicoes() as $origem => $condicao) $sql .= ' WHEN '.$condicao." THEN '".$origem."'";
	
	return autoridade_linhas('SELECT '.$sql." ELSE 'unknown' END AS origem FROM usuarios WHERE id_usuarios='".(int)$id_usuarios."'")[0]['origem'] ?? 'unknown';
}

/** Perfis do sistema em todos os idiomas: identificador => nome, de preferência no idioma do painel. */
function usuarios_filtro_perfis(){
	global $_GESTOR;
	
	$perfis = Array();
	foreach(autoridade_linhas("SELECT id, nome, language FROM usuarios_perfis WHERE status!='D' AND id_usuarios_dono IS NULL ORDER BY nome") as $perfil){
		if(!isset($perfis[$perfil['id']]) || $perfil['language'] === $_GESTOR['linguagem-codigo']) $perfis[$perfil['id']] = $perfil['nome'];
	}
	natcasesort($perfis);
	
	return $perfis;
}

/** Valores aceitos por filtro. */
function usuarios_filtro_opcoes(){
	$opcoes = Array('profile' => array_map('strval', array_keys(usuarios_filtro_perfis())));
	foreach(Array('origin' => Array('panel', 'signup', 'team', 'unknown'), 'confirmation' => Array('yes', 'no'),
		'state' => Array('active', 'suspended', 'online', 'offline'), 'access' => Array('administrator', 'privileged', 'common')) as $filtro => $valores) $opcoes[$filtro] = $valores;
	
	return $opcoes;
}

/** Filtros pedidos na URL. O que não está na lista de valores aceitos é ignorado. @return array<string,string> */
function usuarios_filtros_pedidos(){
	$pedidos = Array();
	foreach(usuarios_filtro_opcoes() as $filtro => $valores){
		$valor = $_GET['filter_'.$filtro] ?? '';
		if(is_string($valor) && in_array($valor, $valores, true)) $pedidos[$filtro] = $valor;
	}
	
	return $pedidos;
}

/** Query string dos filtros válidos, sem o `?`. */
function usuarios_filtros_query($filtros){
	return http_build_query(array_combine(array_map(function($filtro){ return 'filter_'.$filtro; }, array_keys($filtros)), $filtros));
}

/** Sessão que o roteador ainda aceita: dentro da validade ou, quando vale até fechar o navegador (`expiration` 0), do tempo de limpeza. */
function usuarios_sessao_aberta_sql(){
	global $_BANCO, $_CONFIG;
	
	$limpeza = (int)$_CONFIG['session-garbagetime'];
	$limite = ($_BANCO['tipo'] ?? '') === 'sqlite' ? "datetime(data_criacao, '+".$limpeza." seconds')" : 'TIMESTAMPADD(SECOND,'.$limpeza.',data_criacao)';
	
	return '(expiration>'.time().' OR (expiration=0 AND '.$limite.'>=NOW()))';
}

/** Condição SQL dos filtros. O acesso é o efetivo de agora: conta ou perfil suspenso não tem nenhum. */
function usuarios_filtros_sql($filtros){
	$sql = Array();
	if(isset($filtros['origin'])){
		foreach(usuarios_origem_condicoes() as $origem => $condicao){
			if($origem === $filtros['origin']){
				$sql[] = $condicao;
				break;
			}
			$sql[] = 'NOT ('.$condicao.')';
		}
	}
	if(isset($filtros['profile'])) $sql[] = "id_usuarios_perfis IN (SELECT id_usuarios_perfis FROM usuarios_perfis WHERE id='".banco_escape_field($filtros['profile'])."' AND status!='D')";
	if(isset($filtros['confirmation'])) $sql[] = 'COALESCE(email_confirmado,0)'.($filtros['confirmation'] === 'yes' ? '=1' : '<>1');
	if(isset($filtros['state'])){
		$sql[] = $filtros['state'] === 'suspended' ? "status<>'A'" : "status='A'";
		if(in_array($filtros['state'], Array('online', 'offline'), true)) $sql[] = 'id_usuarios '.($filtros['state'] === 'offline' ? 'NOT ' : '')
			.'IN (SELECT id_usuarios FROM usuarios_tokens WHERE id_usuarios IS NOT NULL AND '.usuarios_sessao_aberta_sql().')';
	}
	if(isset($filtros['access'])){
		$contas = $filtros['access'] === 'administrator' ? autoridade_administradores() : autoridade_contas_privilegiadas();
		$sql[] = $filtros['access'] === 'common' ? ($contas ? 'id_usuarios NOT '.autoridade_sql_in($contas) : '1=1') : 'id_usuarios '.autoridade_sql_in($contas);
	}
	
	return implode(' AND ', $sql);
}

/** Formulário de filtros: o modelo é o HTML da página de listagem. */
function usuarios_filtros_tela($modelo, $filtros){
	global $_GESTOR;
	
	$perfis = usuarios_filtro_perfis();
	foreach(usuarios_filtro_opcoes() as $filtro => $valores){
		$opcoes = '';
		foreach($valores as $valor){
			$texto = $filtro === 'profile' ? $perfis[$valor] : gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $filtro.'-'.$valor));
			$opcoes .= '<option value="'.usuarios_html($valor).'"'.(($filtros[$filtro] ?? '') === $valor ? ' selected' : '').'>'.usuarios_html($texto).'</option>';
		}
		$modelo = modelo_var_troca($modelo, '#options-'.$filtro.'#', $opcoes);
	}
	if(!$filtros) $modelo = modelo_tag_in($modelo, '<!-- filter-clear < -->', '<!-- filter-clear > -->', '');
	
	return $modelo;
}

/**
 * Página da listagem com os filtros da URL, com total e contagem do banco.
 *
 * A configuração da tela fica na sessão, uma por conta. O filtro vai numa cópia só desta requisição: duas abas com filtros
 * diferentes não se misturam. Perfil e usuário pai são lidos de uma vez para a página toda, e não por linha.
 */
function usuarios_ajax_listar(){
	global $_GESTOR;
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
	
	$opcao = $_GESTOR['opcao'];
	$chave = function() use (&$_GESTOR){ return $_GESTOR['modulo'].'-'.$_GESTOR['opcao'].'-interface-'.($_GESTOR['usuario-id'] ?? ''); };
	$original = $chave();
	$temporaria = '';
	try {
		$interface = gestor_sessao_variavel($original);
		if($opcao !== 'listar' || !is_array($interface) || !isset($interface['banco'], $interface['tabela'])) throw new AutoridadeIndisponivelException('listagem sem configuração');
		
		$filtros = usuarios_filtros_pedidos();
		$condicao = usuarios_filtros_sql($filtros);
		$copia = $interface;
		if($condicao !== '') $copia['banco']['where'] = $condicao;
		foreach($copia['tabela']['colunas'] as $i => $coluna){
			if(in_array($coluna['id'], Array('id_usuarios_perfis', 'id_hosts'), true)) unset($copia['tabela']['colunas'][$i]['formatar']);
		}
		
		$_GESTOR['opcao'] = 'listar-'.bin2hex(random_bytes(8));
		$temporaria = $chave();
		gestor_sessao_variavel($temporaria, $copia);
		$json = interface_listar_ajax();
		$copia = gestor_sessao_variavel($temporaria);
		
		// O total é o da listagem inteira: com ele zerado a tela esconderia a busca e os filtros.
		if($condicao !== '') $json['recordsTotal'] = interface_listar_contar($interface['banco'], interface_listar_where($interface['banco']));
		$json['data'] = usuarios_listar_nomes($json['data']);
		
		$interface['registrosPorPagina'] = $copia['registrosPorPagina'];
		if($condicao === '') $interface['registroInicial'] = $copia['registroInicial'];
		gestor_sessao_variavel($original, $interface);
		$_GESTOR['ajax-json'] = $json;
	} catch(AutoridadeIndisponivelException $erro){
		http_response_code(503);
		$_GESTOR['ajax-json'] = Array('status' => 'error', 'msg' => autoridade_mensagem('AUTORIDADE_INDISPONIVEL'));
	} finally {
		if($temporaria !== '') gestor_sessao_variavel_del($temporaria);
		$_GESTOR['opcao'] = $opcao;
	}
}

/** Troca os ids de perfil e de host pelos nomes, com três consultas para a página toda. */
function usuarios_listar_nomes($linhas){
	$ler = function($tabela, $chave, $campos, $ids){
		$ids = array_filter(array_unique($ids));
		return $ids ? array_column(autoridade_linhas('SELECT '.$chave.', '.$campos.' FROM '.$tabela.' WHERE '.$chave.' '.autoridade_sql_in($ids)), null, $chave) : Array();
	};
	$perfis = $ler('usuarios_perfis', 'id_usuarios_perfis', 'nome', array_column($linhas, 'id_usuarios_perfis'));
	$hosts = $ler('hosts', 'id_hosts', 'id_usuarios', array_column($linhas, 'id_hosts'));
	$pais = $ler('usuarios', 'id_usuarios', 'id, nome', array_column($hosts, 'id_usuarios'));
	foreach($linhas as $i => $linha){
		$pai = $pais[$hosts[$linha['id_hosts']]['id_usuarios'] ?? ''] ?? null;
		$linhas[$i]['id_usuarios_perfis'] = usuarios_html($perfis[$linha['id_usuarios_perfis']]['nome'] ?? '');
		$linhas[$i]['id_hosts'] = $pai ? '<a href="editar/?id='.usuarios_html($pai['id']).'">'.usuarios_html($pai['nome']).'</a>' : '<b><span class="ui text grey">N / A</span></b>';
	}
	
	return $linhas;
}

/** Dica do botão de situação: separa a suspensão, que é reversível, do fim das sessões e tokens, que não é. */
function usuarios_status_texto($status_atual){
	global $_GESTOR;
	
	return gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'], 'id' => $status_atual === 'A' ? 'status-suspend-tip' : 'status-reactivate-tip'));
}

/** Formato aceito para o campo usuário no navegador. */
const USUARIOS_IDENTIFICADOR_REGEX = '[a-z][a-z0-9]+(\.[a-z0-9]{2,})*([@]?([a-z0-9]{2,}\.)*[a-z0-9]{2,})*';

/**
 * Regra do campo usuário na edição. Conta criada por outro caminho pode ter identificador fora do formato (com `-`, por
 * exemplo): esse valor exato continua aceito, senão nada da conta poderia ser salvo. Qualquer outro segue a regra.
 *
 * O valor atual vem primeiro: a regra retrocede demais com identificador longo fora do formato e travava a página ao salvar.
 */
function usuarios_identificador_regex($atual = ''){
	$atual = (string)$atual;
	if($atual === '') return '/^'.USUARIOS_IDENTIFICADOR_REGEX.'$/gi';
	
	return '/^(?:'.preg_quote($atual, '/').'|'.USUARIOS_IDENTIFICADOR_REGEX.')$/gi';
}

/** O perfil escolhido existe, está ativo e é do sistema (perfil de equipe pertence ao titular dela). */
function usuarios_perfil_atribuivel($valor){
	if(!is_scalar($valor) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$valor)) return false;
	
	return !empty(banco_select(Array(
		'unico' => true,
		'tabela' => 'usuarios_perfis',
		'campos' => Array('id_usuarios_perfis'),
		'extra' => "WHERE id_usuarios_perfis='".$valor."' AND status='A' AND id_usuarios_dono IS NULL",
	)));
}

/**
 * REQ-405: opção do perfil atual quando ele não está na lista do idioma do painel (outro idioma, inativo ou de equipe).
 *
 * Sem ela o campo aparecia vazio, e salvar qualquer outro dado obrigava a trocar o perfil da conta.
 */
function usuarios_perfil_atual_opcao($id_usuarios_perfis){
	global $_GESTOR;
	
	$perfil = banco_select(Array(
		'unico' => true,
		'tabela' => 'usuarios_perfis',
		'campos' => Array('nome', 'language', 'status', 'id_usuarios_dono'),
		'extra' => "WHERE id_usuarios_perfis='".(int)$id_usuarios_perfis."' AND status!='D'",
	));
	
	if(!$perfil) return Array();
	if($perfil['status'] === 'A' && $perfil['language'] === $_GESTOR['linguagem-codigo'] && empty($perfil['id_usuarios_dono'])) return Array();
	
	return Array(Array('valor' => (int)$id_usuarios_perfis, 'texto' => usuarios_html($perfil['nome'].' ('.$perfil['language'].')')));
}

function usuarios_adicionar(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Gravar registro no Banco
	
	if(isset($_GESTOR['adicionar-banco'])){
		// ===== Validação de campos obrigatórios
		
		interface_validacao_campos_obrigatorios(Array(
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'usuario-perfil',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-profile-label')),
				),
				Array(
					'regra' => 'email-obrigatorio',
					'campo' => 'email',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'usuario',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'senha',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
					'min' => 12,
				),
			)
		));
		
		$campos = null;
		$campo_sem_aspas_simples = false;
		
		// ===== Verificar se os campos enviados não existem no banco de dados
		
		$exiteUsuario = interface_verificar_campos(Array(
			'campo' => 'usuario',
			'valor' => banco_escape_field($_REQUEST['usuario']),
		));
		
		if($exiteUsuario){
			$alerta = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-there-is-a-field'));
			$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')));
			$alerta = modelo_var_troca($alerta,"#value#",usuarios_html($_REQUEST['usuario'] ?? ''));
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar($_GESTOR['modulo-id'].'/adicionar/');
		}
		
		$exiteEmail = interface_verificar_campos(Array(
			'campo' => 'email',
			'valor' => banco_escape_field($_REQUEST['email']),
		));
		
		if($exiteEmail){
			$alerta = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-there-is-a-field'));
			$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')));
			$alerta = modelo_var_troca($alerta,"#value#",usuarios_html($_REQUEST['email'] ?? ''));
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar($_GESTOR['modulo-id'].'/adicionar/');
		}
		
		// ===== Gerar hash da senha
		
		$senha = banco_escape_field($_REQUEST['senha']);
		
		$senhaHash = password_hash($senha, PASSWORD_ARGON2I, ["cost" => 9]);
		
		// ===== Separar os nomes (primeiro, do meio e último)
		
		$nome = banco_escape_field($_REQUEST['nome']);
		
		$nomes = explode(' ',$nome);
		
		if(count($nomes) > 2){
			for($i=0;$i<count($nomes);$i++){
				if($i==0){
					$primeiro_nome = $nomes[$i];
				} else if($i==count($nomes) - 1){
					$ultimo_nome = $nomes[$i];
				} else {
					$nome_do_meio .= (isset($nome_do_meio) ? ' ':'') . $nomes[$i];
				}
			}
		} else if(count($nomes) > 1){
			$primeiro_nome = $nomes[0];
			$ultimo_nome = $nomes[1];
		} else {
			$primeiro_nome = $nomes[0];
		}
		
		// ===== Campos gerais
		
		$campo_nome = "id_usuarios_perfis"; $post_nome = "usuario-perfil";				if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "nome"; $post_nome = "nome"; 										if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "nome_conta"; $post_nome = "nome"; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		
		$campo_nome = "usuario"; $post_nome = "usuario"; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		$campo_nome = "senha"; $campo_valor = $senhaHash; 								$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "email"; $post_nome = "email"; 								if($_REQUEST[$post_nome])		$campos[] = Array($campo_nome,banco_escape_field($_REQUEST[$post_nome]));
		
		$campo_nome = "primeiro_nome"; 					 								if(isset($primeiro_nome))		$campos[] = Array($campo_nome,$primeiro_nome);
		$campo_nome = "nome_do_meio"; 					 								if(isset($nome_do_meio))		$campos[] = Array($campo_nome,$nome_do_meio);
		$campo_nome = "ultimo_nome"; 					 								if(isset($ultimo_nome))		$campos[] = Array($campo_nome,$ultimo_nome);
		
		// ===== Campos comuns
		
		$campo_nome = $modulo['tabela']['status']; $campo_valor = 'A'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['versao']; $campo_valor = '1'; 					$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = $modulo['tabela']['data_criacao']; $campo_valor = 'NOW()'; 		$campos[] = Array($campo_nome,$campo_valor,true);
		$campo_nome = $modulo['tabela']['data_modificacao']; $campo_valor = 'NOW()'; 	$campos[] = Array($campo_nome,$campo_valor,true);
	
		$id = '';
		$gravou = usuarios_mudar(0, Array('credencial', 'perfil', 'situacao'), function() use ($campos, $modulo, &$id){
			if(!usuarios_perfil_atribuivel($_REQUEST['usuario-perfil'] ?? '')) return Array('ok' => false, 'code' => 'PERFIL_INVALIDO');
			
			// ===== Definição do identificador. Pode apagar um registro já excluído de mesmo id, por isso fica na transação.
			
			$id = banco_identificador(Array(
				'id' => banco_escape_field($_REQUEST["nome"]),
				'tabela' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campo' => $modulo['tabela']['id'],
					'id_nome' => $modulo['tabela']['id_numerico'],
				),
			));
			$campos[] = Array('id', $id);
			
			if(banco_insert_name($campos, $modulo['tabela']['nome']) === false) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
			
			$id_usuarios = (int)banco_last_id();
			// REQ-380: marca durável da origem, que o filtro lê.
			interface_historico_incluir(Array('id_numerico_manual' => $id_usuarios, 'alteracoes' => Array(Array('campo' => 'account-origin-panel'))));
			
			return Array('ok' => true, 'id_usuarios' => $id_usuarios);
		});
		
		gestor_redirecionar($_GESTOR['modulo-id'].($gravou ? '/editar/?'.$modulo['tabela']['id'].'='.$id : '/adicionar/'));
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Interface adicionar finalizar opções
	
	$_GESTOR['interface']['adicionar']['finalizar'] = Array(
		'formulario' => Array(
			'validacao' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-label')),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'usuario-perfil',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-profile-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio-verificar-campo',
					'campo' => 'usuario',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')),
					'regrasExtra' => Array(
						Array(
							'regra' => 'regexPermited',
							'regex' => usuarios_identificador_regex(),
							'regexPermitedChars' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'user-permited-chars')),
						)
					),
				),
				Array(
					'regra' => 'email-comparacao-verificar-campo',
					'campo' => 'email',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
					'identificador' => 'email',
					'comparcao' => Array(
						'id' => 'email-2',
						'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
						'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
					)
				),
				Array(
					'regra' => 'email-comparacao',
					'campo' => 'email-2',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
					'identificador' => 'email-2',
					'comparcao' => Array(
						'id' => 'email',
						'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
						'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
					)
				),
				Array(
					'regra' => 'senha-comparacao',
					'campo' => 'senha',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
					'identificador' => 'senha',
					'comparcao' => Array(
						'id' => 'senha-2',
						'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
						'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
					)
				),
				Array(
					'regra' => 'senha-comparacao',
					'campo' => 'senha-2',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
					'identificador' => 'senha-2',
					'comparcao' => Array(
						'id' => 'senha',
						'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
						'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
					)
				),
			),
			'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'user-profile',
					'nome' => 'usuario-perfil',
					'procurar' => true,
					'limpar' => true,
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-profile-placeholder')),
					'tabela' => Array(
						'nome' => 'usuarios_perfis',
						'campo' => 'nome',
						'id_numerico' => 'id_usuarios_perfis',
						'where' => "language='".$_GESTOR['linguagem-codigo']."' AND id_usuarios_dono IS NULL",
					),
				)
			)
		)
	);
}

function usuarios_editar(){
	global $_GESTOR;
	// req-224: página Tailwind com bundle; sem o flag, os sidecars invertem as responsivas.
	$_GESTOR['tailwind-page-bundle'] = true;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	// ===== Identificador do 
	
	$id = $_GESTOR['modulo-registro-id'];
	
	// ===== Definição dos campos do banco de dados para editar.
	
	$camposBanco = Array(
		'id_hosts',
		'id_usuarios_perfis',
		'nome',
		'nome_conta',
		'email',
		'usuario',
		'primeiro_nome',
		'ultimo_nome',
		'nome_do_meio',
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
		
		// ===== Chave numérica da mesma leitura: o identificador textual pode passar a outra conta até a gravação.
		
		$id_usuarios = (int)banco_select_campos_antes($modulo['tabela']['id_numerico']);
		$_GESTOR['modulo-registro-'.$modulo['tabela']['id_numerico']] = $id_usuarios;
		
		// ===== Validação de campos obrigatórios
		
		$campos_obrigatorios = Array(
			'campos' => Array(
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-user-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome_conta',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-account-label')),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'usuario-perfil',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-profile-label')),
				),
				Array(
					'regra' => 'email-obrigatorio',
					'campo' => 'email',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'usuario',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')),
				),
			)
		);
		
		if(isset($_REQUEST['senha-atualizar'])){
			$campos_obrigatorios['campos'][] = Array(
				'regra' => 'texto-obrigatorio',
				'campo' => 'senha',
				'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
				'min' => 12,
			);
		}
		
		interface_validacao_campos_obrigatorios($campos_obrigatorios);
		
		// ===== Verificar se os campos enviados não existem no banco de dados
		
		$exiteUsuario = interface_verificar_campos(Array(
			'campo' => 'usuario',
			'valor' => banco_escape_field($_REQUEST['usuario']),
		));
		
		if($exiteUsuario){
			$alerta = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-there-is-a-field'));
			$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')));
			$alerta = modelo_var_troca($alerta,"#value#",usuarios_html($_REQUEST['usuario'] ?? ''));
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
		}
		
		$exiteEmail = interface_verificar_campos(Array(
			'campo' => 'email',
			'valor' => banco_escape_field($_REQUEST['email']),
		));
		
		if($exiteEmail){
			$alerta = gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'alert-there-is-a-field'));
			$alerta = modelo_var_troca_tudo($alerta,"#label#",gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')));
			$alerta = modelo_var_troca($alerta,"#value#",usuarios_html($_REQUEST['email'] ?? ''));
			
			interface_alerta(Array(
				'redirect' => true,
				'msg' => $alerta
			));
			
			gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
		}
		
		// ===== Valores padrões da tabela e regras para o campo nome
		
		$mudou = Array();
		$editar = Array(
			'tabela' => $modulo['tabela']['nome'],
			'extra' => "WHERE ".$modulo['tabela']['id_numerico']."='".$id_usuarios."' AND ".$modulo['tabela']['status']."!='D'",
		);
		
		$campo_nome = "nome"; $request_name = 'nome'; $alteracoes_name = 'name'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; if(!isset($_REQUEST['_gestor-nao-alterar-id'])){$alterar_id = true;} $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		
		// ===== Gerar hash da senha
		
		if(isset($_REQUEST['senha-atualizar'])){
			$senha = banco_escape_field($_REQUEST['senha']);
			
			$senhaHash = password_hash($senha, PASSWORD_ARGON2I, ["cost" => 9]);
		}
		
		// ===== Separar os nomes (primeiro, do meio e último)
		
		$nome = banco_escape_field($_REQUEST['nome']);
		
		$nomes = explode(' ',$nome);
		
		if(count($nomes) > 2){
			for($i=0;$i<count($nomes);$i++){
				if($i==0){
					$primeiro_nome = $nomes[$i];
				} else if($i==count($nomes) - 1){
					$ultimo_nome = $nomes[$i];
				} else {
					$nome_do_meio .= (isset($nome_do_meio) ? ' ':'') . $nomes[$i];
				}
			}
		} else if(count($nomes) > 1){
			$primeiro_nome = $nomes[0];
			$ultimo_nome = $nomes[1];
		} else {
			$primeiro_nome = $nomes[0];
		}
		
		// ===== Atualização dos demais campos.
		
		$campo_nome = "id_usuarios_perfis"; $request_name = 'usuario-perfil'; $alteracoes_name = 'user-profile'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){
				$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]),'tabela' => Array(
						'nome' => 'usuarios_perfis',
						'campo' => 'nome',
						'id_numerico' => 'id_usuarios_perfis',
					));
				$alterouUsuarioPerfil = true;
				$mudou['perfil'] = true;
				$usuarioPerfilAntes = banco_select_campos_antes($campo_nome);
				$usuarioPerfilDepois = banco_escape_field($_REQUEST[$request_name]);
			}
		
		$campo_nome = "nome_conta"; $request_name = $campo_nome; $alteracoes_name = 'name-account'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		
		$campo_nome = "usuario"; $request_name = $campo_nome; $alteracoes_name = 'user'; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		
		if(isset($_REQUEST['senha-atualizar'])){
			$mudou['credencial'] = true;
			$campo_nome = "senha"; $alteracoes_name = 'password'; $editar['dados'][] = $campo_nome."='" . $senhaHash . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label');
		}
		
		$campo_nome = "email"; $request_name = $campo_nome; $alteracoes_name = $campo_nome; if(banco_select_campos_antes($campo_nome) != (isset($_REQUEST[$request_name]) ? $_REQUEST[$request_name] : NULL)){$editar['dados'][] = $campo_nome."='" . banco_escape_field($_REQUEST[$request_name]) . "'"; $alteracoes[] = Array('campo' => 'form-'.$alteracoes_name.'-label', 'valor_antes' => banco_select_campos_antes($campo_nome),'valor_depois' => banco_escape_field($_REQUEST[$request_name]));}
		
		foreach(Array('usuario', 'email') as $campo_nome){
			if(banco_select_campos_antes($campo_nome) != ($_REQUEST[$campo_nome] ?? NULL)) $mudou['credencial'] = true;
		}
		
		$campo_nome = "primeiro_nome"; $request_name = $campo_nome; $alteracoes_name = 'first-name'; if(banco_select_campos_antes($campo_nome) != (isset($$campo_nome) ? $$campo_nome : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($$campo_nome) ? "'".$$campo_nome."'" : 'NULL');}
		$campo_nome = "ultimo_nome"; $request_name = $campo_nome; $alteracoes_name = 'last-name'; if(banco_select_campos_antes($campo_nome) != (isset($$campo_nome) ? $$campo_nome : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($$campo_nome) ? "'".$$campo_nome."'" : 'NULL');}
		$campo_nome = "nome_do_meio"; $request_name = $campo_nome; $alteracoes_name = 'middle-name'; if(banco_select_campos_antes($campo_nome) != (isset($$campo_nome) ? $$campo_nome : NULL)){$editar['dados'][] = $campo_nome."=" . (isset($$campo_nome) ? "'".$$campo_nome."'" : 'NULL');}
		
		
		// ===== Se houve alterações, modificar no banco de dados junto com campos padrões de atualização
		
		if(isset($editar['dados'])){
			$campo_nome = $modulo['tabela']['versao']; $editar['dados'][] = $campo_nome." = ".$campo_nome." + 1";
			$campo_nome = $modulo['tabela']['data_modificacao']; $editar['dados'][] = $campo_nome."=NOW()";
			
			$gravou = usuarios_mudar($id_usuarios, array_keys($mudou), function($conta) use (&$editar, &$alteracoes, &$alterar_id, &$id_novo, $mudou, $modulo, $id, $id_usuarios){
				global $_GESTOR;
				
				// ===== O que foi comparado com o formulário ainda é o que está no banco?
				
				foreach(Array('id_usuarios_perfis', 'usuario', 'email') as $campo){
					if((string)banco_select_campos_antes($campo) !== (string)$conta[$campo]) return Array('ok' => false, 'code' => 'FORMULARIO_OBSOLETO');
				}
				
				if(isset($mudou['perfil']) && !usuarios_perfil_atribuivel($_REQUEST['usuario-perfil'] ?? '')) return Array('ok' => false, 'code' => 'PERFIL_INVALIDO');
				
				// ===== Se mudar o nome, mudar o identificador do registro
				
				if(isset($alterar_id)){
					$id_novo = banco_identificador(Array(
						'id' => banco_escape_field($_REQUEST["nome"]),
						'tabela' => Array(
							'nome' => $modulo['tabela']['nome'],
							'campo' => $modulo['tabela']['id'],
							'id_nome' => $modulo['tabela']['id_numerico'],
							'id_valor' => $id_usuarios,
						),
					));
					
					$alteracoes[] = Array('campo' => 'field-id', 'valor_antes' => $id,'valor_depois' => $id_novo);
					$editar['dados'][] = $modulo['tabela']['id']."='" . $id_novo . "'";
					$_GESTOR['modulo-registro-id'] = $id_novo;
				}
				
				if(banco_update(banco_campos_virgulas($editar['dados']), $editar['tabela'], $editar['extra']) === false) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
				
				// ===== Incluir no histórico as alterações.
				
				interface_historico_incluir(Array(
					'alteracoes' => $alteracoes,
				));
				
				// ===== Remover tokens do usuário
				
				if(banco_delete("usuarios_tokens", "WHERE id_usuarios='".$id_usuarios."'") === false) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
				
				// ===== REQ-376: fora de perfil administrativo, o vínculo acaba, com os acessos que ele sustentava. Editar nunca concede.

				if(isset($mudou['perfil'])){
					$atual = admin_conta($id_usuarios);
					if(($atual === null || !admin_conta_administrativa($atual))
						&& autoridade_vinculo_encerrar_da_conta($id_usuarios, 'conta saiu de perfil administrativo', (int)(gestor_usuario()['id_usuarios'] ?? 0)) > 0) autoridade_vinculo_acessos_encerrar($id_usuarios);
				}

				return Array('ok' => true);
			});
			
			if(!$gravou) gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.$id);
			
			$editar = false;
			
			// ===== Se alterar o usuário perfil, filtrar todos os perfis dos usuários gestores filhos desse perfil.
			
			if(isset($alterouUsuarioPerfil)){
				// ===== Desativar hosts
				
				$desativado_hosts = true;
				
				if(!$desativado_hosts){
					// ===== Verificar se o usuário é proprietário de um host.
					
					$hosts = banco_select(Array(
						'unico' => true,
						'tabela' => 'hosts',
						'campos' => Array(
							'id_hosts',
						),
						'extra' => 
							"WHERE id_usuarios='".$id_usuarios."'"
					));
					
					// ===== Se sim, atualizar todos os perfis de gestores do host e remover as permissões não autorizadas. Bem como atualizar o perfil principal de todos os usuários filhos.
					
					if($hosts){
						$id_hosts = $hosts['id_hosts'];
						
						// ===== Pegar as tabelas com as permissões do perfil selecionado.
						
						$usuarios_perfis = banco_select(Array(
							'unico' => true,
							'tabela' => 'usuarios_perfis',
							'campos' => Array(
								'id',
							),
							'extra' => 
								"WHERE id_usuarios_perfis='".$usuarioPerfilDepois."'"
						));
						
						$perfil = $usuarios_perfis['id'];
						
						// ===== Pegar as tabelas com as permissões de módulo e operações do perfil.
						
						$usuarios_perfis_modulos = banco_select(Array(
							'tabela' => 'usuarios_perfis_modulos',
							'campos' => Array(
								'modulo',
							),
							'extra' => 
								"WHERE perfil='".$perfil."'"
						));
						
						$usuarios_perfis_modulos_operacoes = banco_select(Array(
							'tabela' => 'usuarios_perfis_modulos_operacoes',
							'campos' => Array(
								'operacao',
							),
							'extra' => 
								"WHERE perfil='".$perfil."'"
						));
						
						// ===== Pegar as tabelas com as permissões dos módulos e operações dos perfis de gestores.
						
						$usuarios_gestores_perfis_modulos = banco_select(Array(
							'tabela' => 'usuarios_gestores_perfis_modulos',
							'campos' => Array(
								'id_usuarios_gestores_perfis_modulos',
								'modulo',
							),
							'extra' => 
								"WHERE id_hosts='".$id_hosts."'"
						));
						
						$usuarios_gestores_perfis_modulos_operacoes = banco_select(Array(
							'tabela' => 'usuarios_gestores_perfis_modulos_operacoes',
							'campos' => Array(
								'id_usuarios_gestores_perfis_modulos_operacoes',
								'operacao',
							),
							'extra' => 
								"WHERE id_hosts='".$id_hosts."'"
						));
						
						// ===== Comprar os registros de 'usuarios_perfis_modulos' com 'usuarios_gestores_perfis_modulos' e remover as permissões não autorizadas.
						
						if($usuarios_gestores_perfis_modulos)
						foreach($usuarios_gestores_perfis_modulos as $ugpm){
							$moduloFound = false;
							if($usuarios_perfis_modulos)
							foreach($usuarios_perfis_modulos as $upm){
								if($ugpm['modulo'] == $upm['modulo']){
									$moduloFound = true;
									break;
								}
							}
							
							if(!$moduloFound){
								banco_delete
								(
									"usuarios_gestores_perfis_modulos",
									"WHERE id_usuarios_gestores_perfis_modulos='".$ugpm['id_usuarios_gestores_perfis_modulos']."'"
								);
							}
						}
						
						// ===== Comprar os registros de 'usuarios_perfis_modulos_operacoes' com 'usuarios_gestores_perfis_modulos_operacoes' e remover as permissões não autorizadas.
						
						if($usuarios_gestores_perfis_modulos_operacoes)
						foreach($usuarios_gestores_perfis_modulos_operacoes as $ugpmo){
							$operacaoFound = false;
							if($usuarios_perfis_modulos_operacoes)
							foreach($usuarios_perfis_modulos_operacoes as $upmo){
								if($ugpmo['operacao'] == $upmo['operacao']){
									$operacaoFound = true;
									break;
								}
							}
							
							if(!$operacaoFound){
								banco_delete
								(
									"usuarios_gestores_perfis_modulos_operacoes",
									"WHERE id_usuarios_gestores_perfis_modulos_operacoes='".$ugpmo['id_usuarios_gestores_perfis_modulos_operacoes']."'"
								);
							}
						}
						
						// ===== Atualizar todos os filhos com o perfil atual.
						
						banco_update_campo('id_usuarios_perfis',$usuarioPerfilDepois);
						
						banco_update_executar('usuarios',"WHERE id_hosts='".$id_hosts."' AND gestor IS NOT NULL");
					}
				}
			}
		}
		
		// ===== Reler URL.
		
		gestor_redirecionar($_GESTOR['modulo-id'].'/editar/?'.$modulo['tabela']['id'].'='.(isset($id_novo) ? $id_novo : $id));
	}
	
	// ===== Inclusão Módulo JS
	
	gestor_pagina_javascript_incluir();
	
	// ===== Selecionar dados do banco de dados
	
	$hostsFound = false;
	
	$retorno_bd = banco_select_editar
	(
		banco_campos_virgulas($camposBancoEditar)
		,
		$modulo['tabela']['nome'],
		"WHERE ".$modulo['tabela']['id']."='".$id."'"
		." AND ".$modulo['tabela']['status']."!='D'"
	);
	
	if($_GESTOR['banco-resultado']){
		$id_hosts = (isset($retorno_bd['id_hosts']) ? $retorno_bd['id_hosts'] : '');
		$id_usuarios_perfis = (isset($retorno_bd['id_usuarios_perfis']) ? $retorno_bd['id_usuarios_perfis'] : '');
		$nome = (isset($retorno_bd['nome']) ? $retorno_bd['nome'] : '');
		$nome_conta = (isset($retorno_bd['nome_conta']) ? $retorno_bd['nome_conta'] : '');
		$email = (isset($retorno_bd['email']) ? $retorno_bd['email'] : '');
		$usuario = (isset($retorno_bd['usuario']) ? $retorno_bd['usuario'] : '');
		$primeiro_nome = (isset($retorno_bd['primeiro_nome']) ? $retorno_bd['primeiro_nome'] : '');
		$ultimo_nome = (isset($retorno_bd['ultimo_nome']) ? $retorno_bd['ultimo_nome'] : '');
		$nome_do_meio = (isset($retorno_bd['nome_do_meio']) ? $retorno_bd['nome_do_meio'] : '');
		
		// REQ-353 C-XSS-002: valores gravados pelo próprio usuário entram em `value="…"`.
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',usuarios_html($nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome_conta#',usuarios_html($nome_conta));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#email#',usuarios_html($email));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#usuario#',usuarios_html($usuario));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#primeiro_nome#',usuarios_html($primeiro_nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#ultimo_nome#',usuarios_html($ultimo_nome));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome_do_meio#',usuarios_html($nome_do_meio));
		
		// ===== Mudar ou não a senha
		
		if(isset($_REQUEST['password-button'])){
			$cel_nome = 'senha-botao'; $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','');
		} else {
			$cel_nome = 'senha-campos'; $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','');
		}
		
		// ===== Verificar se é usuário pai. Se sim linkar com o pai. Senão, remover widget desta informação.
		
		if(existe($id_hosts)){
			$hosts = banco_select(Array(
				'unico' => true,
				'tabela' => 'hosts',
				'campos' => Array(
					'id_usuarios',
				),
				'extra' => 
					"WHERE id_hosts='".$id_hosts."'"
			));
			
			if($hosts){
				$usuarios = banco_select(Array(
					'unico' => true,
					'tabela' => 'usuarios',
					'campos' => Array(
						'nome',
						'id',
					),
					'extra' => 
						"WHERE id_usuarios='".$hosts['id_usuarios']."'"
				));
				
				$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#idPai#',usuarios_html($usuarios['id']));
				$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nomePai#',usuarios_html($usuarios['nome']));
				
				$hostsFound = true;
			}
		}
		
		if(!$hostsFound){
			$cel_nome = 'usuario-pai'; $cel[$cel_nome] = modelo_tag_val($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->'); $_GESTOR['pagina'] = modelo_tag_in($_GESTOR['pagina'],'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->','<!-- '.$cel_nome.' -->');
		}
		
		// ===== Vínculo administrativo

		$_GESTOR['pagina'] = usuarios_vinculo_tela($_GESTOR['pagina'], $retorno_bd[$modulo['tabela']['id_numerico']]);

		// ===== Popular os metaDados
		
		$status_atual = (isset($retorno_bd[$modulo['tabela']['status']]) ? $retorno_bd[$modulo['tabela']['status']] : '');
		
		if(isset($retorno_bd[$modulo['tabela']['data_criacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-start')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_criacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['data_modificacao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-date-modification')),'dado' => interface_formatar_dado(Array('dado' => $retorno_bd[$modulo['tabela']['data_modificacao']], 'formato' => 'dataHora'))); }
		if(isset($retorno_bd[$modulo['tabela']['versao']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-version')),'dado' => $retorno_bd[$modulo['tabela']['versao']]); }
		require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
		$metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'filter-origin-label')),'dado' => usuarios_html(gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'origin-'.usuarios_origem_da_conta($retorno_bd[$modulo['tabela']['id_numerico']])))));
		$_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#status-efeito#',usuarios_html(usuarios_status_texto($status_atual)));
		if(isset($retorno_bd[$modulo['tabela']['status']])){ $metaDados[] = Array('titulo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'field-status')),'dado' => interface_status_selo((string)$retorno_bd[$modulo['tabela']['status']])); }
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
				'tooltip' => usuarios_status_texto($status_atual),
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
					'campo' => 'nome_conta',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-account-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio',
					'campo' => 'nome',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-user-label')),
				),
				Array(
					'regra' => 'selecao-obrigatorio',
					'campo' => 'usuario-perfil',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-profile-label')),
				),
				Array(
					'regra' => 'texto-obrigatorio-verificar-campo',
					'campo' => 'usuario',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-label')),
					'regrasExtra' => Array(
						Array(
							'regra' => 'regexPermited',
							'regex' => usuarios_identificador_regex($usuario),
							'regexPermitedChars' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'user-permited-chars')),
						)
					),
				),
				Array(
					'regra' => 'email-comparacao-verificar-campo',
					'campo' => 'email',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
					'identificador' => 'email',
					'comparcao' => Array(
						'id' => 'email-2',
						'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
						'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
					)
				),
				Array(
					'regra' => 'email-comparacao',
					'campo' => 'email-2',
					'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
					'identificador' => 'email-2',
					'comparcao' => Array(
						'id' => 'email',
						'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
						'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-2-label')),
					)
				),
			),
			'campos' => Array(
				Array(
					'tipo' => 'select',
					'id' => 'user-profile',
					'nome' => 'usuario-perfil',
					'disabled' => ($hostsFound ? true : NULL),
					'dadosAntes' => usuarios_perfil_atual_opcao($id_usuarios_perfis),
					'valor_selecionado' => $id_usuarios_perfis,
					'procurar' => true,
					'limpar' => true,
					'placeholder' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-profile-placeholder')),
					'tabela' => Array(
						'nome' => 'usuarios_perfis',
						'campo' => 'nome',
						'id_numerico' => 'id_usuarios_perfis',
						'id_selecionado' => $id_usuarios_perfis,
						'where' => "language='".$_GESTOR['linguagem-codigo']."' AND id_usuarios_dono IS NULL",
					),
				)
			)
		)
	);
	
	// ===== 
	
	if(isset($_REQUEST['password-button'])){
		$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
			'regra' => 'senha-comparacao',
			'campo' => 'senha',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
			'identificador' => 'senha',
			'comparcao' => Array(
				'id' => 'senha-2',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
			)
		);
		$_GESTOR['interface']['editar']['finalizar']['formulario']['validacao'][] = Array(
			'regra' => 'senha-comparacao',
			'campo' => 'senha-2',
			'label' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
			'identificador' => 'senha-2',
			'comparcao' => Array(
				'id' => 'senha',
				'campo-1' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-label')),
				'campo-2' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-password-2-label')),
			)
		);
	}
}

function usuarios_status(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	$mudar_status = $_GESTOR['modulo-registro-status'];
	$id_usuarios = interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico']));
	
	// Ação feita na listagem filtrada volta para ela.
	require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
	if(empty($_REQUEST['redirect']) && $filtros = usuarios_filtros_pedidos()) $_REQUEST['redirect'] = $_GESTOR['modulo-id'].'/?'.usuarios_filtros_query($filtros);
	
	$_GESTOR['interface']['status']['finalizar']['guarda'] = function($escrever) use ($mudar_status, $id_usuarios){
		return usuarios_mudar($id_usuarios, Array('situacao'), function($conta) use ($escrever, $mudar_status, $id_usuarios){
			if(!in_array($mudar_status, Array('A', 'I'), true)) return Array('ok' => false, 'code' => 'FORBIDDEN');
			if(!$escrever($id_usuarios)) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
			
			// ===== Encerrar sessões e tokens. Só não mexe em conta ativa que recebeu "ativar" de novo.
			
			if(!($mudar_status === 'A' && $conta['status'] === 'A') && !usuarios_acessos_encerrar($id_usuarios, $mudar_status === 'A' ? 'conta reativada no painel' : 'conta suspensa no painel')) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
			
			return Array('ok' => true);
		});
	};
}

function usuarios_excluir(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	$id_usuarios = interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico']));
	
	$_GESTOR['interface']['excluir']['finalizar']['guarda'] = function($escrever) use ($id_usuarios){
		return usuarios_mudar($id_usuarios, Array('situacao'), function() use ($escrever, $id_usuarios){
			if(!$escrever($id_usuarios) || !usuarios_acessos_encerrar($id_usuarios, 'conta excluída no painel')) return Array('ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL');
			
			return Array('ok' => true);
		});
	};
}

function usuarios_interfaces_padroes(){
	global $_GESTOR;
	
	$modulo = $_GESTOR['modulo#'.$_GESTOR['modulo-id']];
	
	switch($_GESTOR['opcao']){
		case 'listar':
			$_GESTOR['tailwind-page-bundle'] = true; // req-224: listagem Tailwind com bundle
			require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';
			$filtros = usuarios_filtros_pedidos();
			$cabecalho = usuarios_filtros_tela($_GESTOR['pagina'] ?? '', $filtros);
			$_GESTOR['pagina'] = '';
			$_GESTOR['interface'][$_GESTOR['opcao']]['finalizar'] = Array(
				'banco' => Array(
					'nome' => $modulo['tabela']['nome'],
					'campos' => Array(
						'nome',
						'email',
						'id_usuarios_perfis',
						'id_hosts',
						$modulo['tabela']['data_modificacao'],
					),
					'id' => $modulo['tabela']['id'],
					'status' => $modulo['tabela']['status'],
				),
				'tabela' => Array(
					'rodape' => true,
					'cabecalho' => $cabecalho,
					'colunas' => Array(
						Array(
							'id' => 'nome',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-name-user-label')),
							'ordenar' => 'asc',
						),
						Array(
							'id' => 'email',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-email-label')),
						),
						Array(
							'id' => 'id_usuarios_perfis',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'form-user-profile-label')),
							'formatar' => Array(
								'id' => 'outraTabela',
								'tabela' => Array(
									'nome' => 'usuarios_perfis',
									'campo_trocar' => 'nome',
									'campo_referencia' => 'id_usuarios_perfis',
								),
							)
						),
						Array(
							'id' => 'id_hosts',
							'nome' => gestor_variaveis(Array('modulo' => $_GESTOR['modulo-id'],'id' => 'list-user-parent-label')),
							'formatar' => Array(
								'id' => 'outraTabela',
								'tabela' => Array(
									'nome' => 'hosts',
									'campo_trocar' => 'id_usuarios',
									'campo_referencia' => 'id_hosts',
								),
								'tabela2' => Array(
									'nome' => 'usuarios',
									'campo_trocar' => 'nome',
									'campo_referencia' => 'id_usuarios',
									'camposExtras' => Array(
										'id',
									),
									'encapsular' => '<a href="editar/?id=#id#">#nome#</a>',
								),
								'valor_senao_existe' => '<b><span class="ui text grey">N / A</span></b>',
							)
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
						'tooltip' => usuarios_status_texto('I'),
						'icon' => 'eye slash',
						'cor' => 'basic brown',
					),
					'desativar' => Array(
						'opcao' => 'status',
						'status_atual' => 'A',
						'status_mudar' => 'I',
						'tooltip' => usuarios_status_texto('A'),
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
			);
		break;
	}
}

// ==== Ajax

// ==== Start

function usuarios_start(){
	global $_GESTOR;
	
	gestor_incluir_bibliotecas();
	
	if($_GESTOR['ajax']){
		interface_ajax_iniciar();
		
		// A interface tem a própria opção `listar`, que responderia sem os filtros.
		if($_GESTOR['ajax-opcao'] === 'listar') return usuarios_ajax_listar();
		
		if(in_array($_GESTOR['ajax-opcao'], Array('administracao-conceder', 'administracao-revogar'), true)) return usuarios_ajax_vinculo($_GESTOR['ajax-opcao'] === 'administracao-conceder');

		interface_ajax_finalizar();
	} else {
		usuarios_interfaces_padroes();
		
		interface_iniciar();
		
		switch($_GESTOR['opcao']){
			case 'adicionar': usuarios_adicionar(); break;
			case 'editar': usuarios_editar(); break;
			case 'status': usuarios_status(); break;
			case 'excluir': usuarios_excluir(); break;
		}
		
		interface_finalizar();
		
		// A consulta da listagem leva os filtros da página aberta, e a página filtrada começa do início.
		if($_GESTOR['opcao'] === 'listar' && $filtros = usuarios_filtros_pedidos()){
			$_GESTOR['javascript-vars']['interface']['lista']['url'] .= '?'.usuarios_filtros_query($filtros);
			$_GESTOR['javascript-vars']['interface']['lista']['displayStart'] = 0;
		}
	}
}

usuarios_start();

?>
<?php
/**
 * REQ-385 / BATCH-395: convite temporário de cadastro para grupos.
 *
 * Um link por instalação, reutilizável até vencer, ser trocado ou revogado. A posse do link não autentica:
 * ela vale um contexto de sessão (`id` e `geracao`), revalidado dentro da transação que cria a conta.
 *
 * - O token só existe no retorno de `cadastro_convite_gerar()`. O banco guarda o digest, ligado à origem
 *   canônica da instalação e ao segredo do servidor. Nenhuma função daqui grava o token em log.
 * - `vigente` (1 ou NULL) tem índice único: há no máximo um convite em vigor.
 * - `geracao` cresce a cada troca E a cada revogação. Quem age com um número antigo recebe `CONVITE_CONFLITO`.
 * - Toda escrita trava primeiro a linha em vigor. A troca ou revogação já confirmada recusa quem chega depois.
 * - Erro de leitura ou de escrita recusa (falha fechada). O relógio é injetável (`$agora`, epoch UTC).
 *
 * As consultas usam `banco_query()` para distinguir erro (`false`) de resultado vazio. A conexão é única por
 * requisição e não reconecta sozinha; se cair no meio, as instruções seguintes falham e o banco desfaz tudo.
 */

/** Prazo sugerido na tela. */
const CADASTRO_CONVITE_PRAZO_PADRAO = '24h';

/** Rota pública do convite, relativa à raiz do sistema. */
const CADASTRO_CONVITE_ROTA = 'signup-invite/';

/** Variável de sessão com o contexto validado (`id`, `geracao`). */
const CADASTRO_CONVITE_SESSAO = 'cadastro-convite';

/** @return array<string,int> Prazo => segundos. Não existe convite sem vencimento. */
function cadastro_convite_prazos(){
	return Array(
		'1h' => 3600,
		'24h' => 86400,
		'3d' => 3 * 86400,
		'7d' => 7 * 86400,
		'30d' => 30 * 86400,
	);
}

/**
 * Origem canônica da instalação (`https://dominio/raiz/`), montada pelo `config.php` a partir do domínio
 * primário configurado. Não lê o cabeçalho `Host`.
 *
 * @return string Vazia quando a origem não é HTTPS.
 */
function cadastro_convite_origem(){
	global $_GESTOR;

	$origem = (string)($_GESTOR['url-full-http-sem-lang'] ?? '');

	return strpos($origem, 'https://') === 0 ? rtrim($origem, '/').'/' : '';
}

/**
 * Link completo. O segredo vai só no fragmento, que o navegador não envia ao servidor.
 *
 * @param string $idioma Idioma do cadastro; '' usa o padrão da instalação. Vai sempre no caminho: o perfil
 *                       inicial é o do idioma da página, e sem o prefixo o cookie de idioma do visitante
 *                       decidiria um perfil diferente do que o operador viu ao gerar.
 */
function cadastro_convite_url($token, $idioma = ''){
	global $_GESTOR;

	$idioma = (string)$idioma !== '' ? (string)$idioma : (string)($_GESTOR['linguagem-padrao'] ?? '');

	return cadastro_convite_origem().($idioma !== '' ? $idioma.'/' : '').CADASTRO_CONVITE_ROTA.'#c='.$token;
}

/**
 * Script embutido que abre o `<head>` da rota do convite. Tira o segredo da URL antes de qualquer outro script
 * ler o endereço e o entrega uma única vez por `window.c2fConviteFragmento()` (depois, `null`).
 */
function cadastro_convite_script_fragmento(){
	return "<script>(function(){var l=window.location,s=null;if(l.hash.indexOf('#c=')===0){s=l.hash.slice(3);"
		."window.history.replaceState(null,'',l.pathname+l.search);}"
		."window.c2fConviteFragmento=function(){var v=s;s=null;return v;};})();</script>";
}

/** Digest gravado no banco; '' quando falta a origem ou o segredo do servidor. */
function cadastro_convite_digest($token){
	global $_CONFIG;

	$origem = cadastro_convite_origem();
	$segredo = (string)($_CONFIG['usuario-hash-password'] ?? '');
	if($origem === '' || $segredo === '') return '';

	return hash_hmac('sha256', $token.'|'.$origem, $segredo);
}

/**
 * Lê uma linha da tabela.
 *
 * @param string $filtro Trecho SQL interno, sem dado do cliente.
 * @param bool $travar Trava a linha até o fim da transação (no SQLite o `BEGIN IMMEDIATE` já trava o banco).
 * @return array|null|false Linha, `null` quando não há, `false` em erro.
 */
function cadastro_convite_linha($filtro, $travar = false){
	global $_BANCO;

	// O convite é desta instalação: nunca lê nem grava pelo canal distribuído.
	if(!empty($_BANCO['distribuido'])) return false;

	$res = banco_query('SELECT id_cadastro_convites, geracao, token_digest, vigente, estado, expira_em, id_usuarios_autor, concluidos'
		.' FROM cadastro_convites '.$filtro
		.($travar && ($_BANCO['tipo'] ?? '') !== 'sqlite' ? ' FOR UPDATE' : ''));
	if($res === false) return false;

	$linha = banco_fetch_assoc($res);
	if(!is_array($linha)) return null;

	foreach($linha as $campo => $valor){
		if($campo !== 'token_digest' && $campo !== 'estado') $linha[$campo] = (int)$valor;
	}

	return $linha;
}

/** Linha mais recente. Havendo convite em vigor, é sempre ela. */
function cadastro_convite_ultima(){
	return cadastro_convite_linha('ORDER BY geracao DESC LIMIT 1');
}

/** A linha está em vigor e dentro do prazo? No instante do vencimento já não está. Função PURA. */
function cadastro_convite_em_vigor($linha, $agora){
	return is_array($linha) && $linha['vigente'] === 1 && $linha['estado'] === 'ativo' && (int)$agora < $linha['expira_em'];
}

/**
 * Executa `$corpo` numa transação curta. Só confirma quando ele devolve `ok === true`.
 *
 * @param callable $corpo `fn(): array{ok:bool,code:string,...}`
 * @return array O resultado de `$corpo`, ou `ok=false` / `CONVITE_INDISPONIVEL`.
 */
function cadastro_convite_transacao(callable $corpo){
	global $_BANCO;

	$falha = Array('ok' => false, 'code' => 'CONVITE_INDISPONIVEL');
	if(!empty($_BANCO['distribuido'])) return $falha;
	if(banco_query(($_BANCO['tipo'] ?? '') === 'sqlite' ? 'BEGIN IMMEDIATE' : 'START TRANSACTION') === false) return $falha;

	try {
		$resultado = $corpo();
	} catch(Throwable $erro){
		banco_query('ROLLBACK');
		error_log('CADASTRO-CONVITE: transação desfeita ('.get_class($erro).')');
		return $falha;
	}

	if(($resultado['ok'] ?? false) !== true){
		banco_query('ROLLBACK');
		return $resultado;
	}
	if(banco_query('COMMIT') === false){
		banco_query('ROLLBACK');
		return $falha;
	}

	return $resultado;
}

/** Atualização que precisa alterar exatamente uma linha. */
function cadastro_convite_atualizar($campos, $id){
	return banco_query('UPDATE cadastro_convites SET '.$campos.' WHERE id_cadastro_convites='.(int)$id) !== false
		&& banco_linhas_afetadas() === 1;
}

/**
 * Situação do convite, sem segredo.
 *
 * @return array{estado:string,geracao:int,expira_em:?int,autor:?int,concluidos:int} `autor` é o id do usuário.
 */
function cadastro_convite_estado($agora = null){
	$agora = $agora === null ? time() : (int)$agora;
	$estado = Array('estado' => 'indisponivel', 'geracao' => 0, 'expira_em' => null, 'autor' => null, 'concluidos' => 0);

	if(cadastro_convite_digest('') === '') return $estado;

	$linha = cadastro_convite_ultima();
	if($linha === false) return $estado;
	if($linha === null){
		$estado['estado'] = 'nenhum';
		return $estado;
	}

	if($linha['estado'] === 'revogado') $estado['estado'] = 'revogado';
	else $estado['estado'] = cadastro_convite_em_vigor($linha, $agora) ? 'ativo' : 'expirado';

	$estado['geracao'] = $linha['geracao'];
	$estado['expira_em'] = $linha['expira_em'];
	$estado['autor'] = $linha['id_usuarios_autor'];
	$estado['concluidos'] = $linha['concluidos'];

	return $estado;
}

/**
 * Trava a última linha e confere se ela ainda é a que o operador viu. `$ultima` é lida ANTES da transação:
 * uma leitura sem trava aqui dentro fixaria o instantâneo e, com `innodb_snapshot_isolation` (MariaDB recente),
 * um cadastro concluído no intervalo derrubaria a trava. Se surgir outra linha, o índice único de `geracao` recusa.
 * A trava é pela chave primária: não prende intervalos do índice nem conflita com os cadastros em curso.
 *
 * @param array|null|false $ultima Retorno de `cadastro_convite_ultima()`.
 * @return array|string|null Linha travada, `null` quando ainda não existe convite, ou o código da recusa.
 */
function cadastro_convite_travar_esperada($ultima, $geracaoEsperada){
	if($ultima === false) return 'CONVITE_INDISPONIVEL';
	if($ultima === null) return (int)$geracaoEsperada === 0 ? null : 'CONVITE_CONFLITO';

	$linha = cadastro_convite_linha('WHERE id_cadastro_convites='.$ultima['id_cadastro_convites'], true);
	if($linha === false) return 'CONVITE_INDISPONIVEL';
	if($linha === null || $linha['geracao'] !== (int)$geracaoEsperada || $linha['estado'] === 'substituido') return 'CONVITE_CONFLITO';

	return $linha;
}

/** Falha de escrita: se outra ação passou à frente, a resposta é conflito, não indisponibilidade. */
function cadastro_convite_motivo_falha($resultado, $geracaoEsperada){
	if($resultado['ok'] || $resultado['code'] !== 'CONVITE_INDISPONIVEL') return $resultado;

	$ultima = cadastro_convite_ultima();
	if(is_array($ultima) && $ultima['geracao'] !== (int)$geracaoEsperada) $resultado['code'] = 'CONVITE_CONFLITO';

	return $resultado;
}

/**
 * Gera o convite e encerra o anterior na mesma transação. Qualquer falha preserva o anterior.
 *
 * @param string $prazo Chave de `cadastro_convite_prazos()`.
 * @param int $geracaoEsperada `geracao` lida pelo operador (0 quando nunca houve convite).
 * @param int $idAutor Usuário que gera.
 * @return array Sucesso: `ok`, `code=OK`, `token`, `geracao`, `expira_em`. Falha: `ok=false` e `code`.
 */
function cadastro_convite_gerar($prazo, $geracaoEsperada, $idAutor, $agora = null){
	$prazos = cadastro_convite_prazos();
	if(!is_string($prazo) || !isset($prazos[$prazo])) return Array('ok' => false, 'code' => 'CONVITE_PRAZO_INVALIDO');

	$token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	$digest = cadastro_convite_digest($token);
	if($digest === '' || (int)$idAutor <= 0) return Array('ok' => false, 'code' => 'CONVITE_INDISPONIVEL');

	$ultima = cadastro_convite_ultima();
	$resultado = cadastro_convite_transacao(static function() use ($ultima, $prazos, $prazo, $geracaoEsperada, $idAutor, $agora, $token, $digest){
		$atual = cadastro_convite_travar_esperada($ultima, $geracaoEsperada);
		if(is_string($atual)) return Array('ok' => false, 'code' => $atual);

		$agora = $agora === null ? time() : (int)$agora;
		$falha = Array('ok' => false, 'code' => 'CONVITE_INDISPONIVEL');
		if($atual !== null && $atual['vigente'] === 1
			&& !cadastro_convite_atualizar("vigente=NULL, estado='substituido', encerrado_em=".$agora, $atual['id_cadastro_convites'])) return $falha;

		$geracao = ($atual['geracao'] ?? 0) + 1;
		$expira = $agora + $prazos[$prazo];
		if(banco_query("INSERT INTO cadastro_convites (geracao, token_digest, vigente, estado, criado_em, expira_em, id_usuarios_autor, concluidos)"
			." VALUES (".$geracao.", '".$digest."', 1, 'ativo', ".$agora.", ".$expira.", ".(int)$idAutor.", 0)") === false) return $falha;

		return Array('ok' => true, 'code' => 'OK', 'token' => $token, 'geracao' => $geracao, 'expira_em' => $expira);
	});

	return cadastro_convite_motivo_falha($resultado, $geracaoEsperada);
}

/**
 * Revoga o convite em vigor (vencido ou não). Contas já criadas não mudam.
 *
 * @return array `ok` e `code` (`OK`, `CONVITE_CONFLITO` ou `CONVITE_INDISPONIVEL`); no sucesso, `geracao`.
 */
function cadastro_convite_revogar($geracaoEsperada, $idAutor, $agora = null){
	if((int)$idAutor <= 0) return Array('ok' => false, 'code' => 'CONVITE_INDISPONIVEL');

	$ultima = cadastro_convite_ultima();
	$resultado = cadastro_convite_transacao(static function() use ($ultima, $geracaoEsperada, $agora){
		$atual = cadastro_convite_travar_esperada($ultima, $geracaoEsperada);
		if(is_string($atual)) return Array('ok' => false, 'code' => $atual);
		if($atual === null || $atual['vigente'] !== 1) return Array('ok' => false, 'code' => 'CONVITE_CONFLITO');

		$agora = $agora === null ? time() : (int)$agora;
		$geracao = $atual['geracao'] + 1;
		// A geração avança para que uma tela aberta antes da revogação não reabra o canal sem perceber.
		if(!cadastro_convite_atualizar("vigente=NULL, estado='revogado', geracao=".$geracao.", encerrado_em=".$agora, $atual['id_cadastro_convites'])){
			return Array('ok' => false, 'code' => 'CONVITE_INDISPONIVEL');
		}

		return Array('ok' => true, 'code' => 'OK', 'geracao' => $geracao);
	});

	return cadastro_convite_motivo_falha($resultado, $geracaoEsperada);
}

/**
 * Confere o token do link e devolve o contexto que vai para a sessão. Não consome o convite.
 *
 * @return array{id:int,geracao:int}|null `null` para token inválido, trocado, revogado, vencido ou erro de leitura.
 */
function cadastro_convite_trocar($token, $agora = null){
	if(!is_string($token) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) return null;

	$digest = cadastro_convite_digest($token);
	if($digest === '') return null;

	$linha = cadastro_convite_linha("WHERE token_digest='".$digest."'");
	if(!cadastro_convite_em_vigor($linha, $agora === null ? time() : $agora) || !hash_equals($linha['token_digest'], $digest)) return null;

	return Array('id' => $linha['id_cadastro_convites'], 'geracao' => $linha['geracao']);
}

/** O contexto da sessão ainda corresponde ao convite em vigor? Erro de leitura recusa. */
function cadastro_convite_contexto_valido($contexto, $agora = null){
	if(!is_array($contexto) || (int)($contexto['id'] ?? 0) <= 0 || (int)($contexto['geracao'] ?? 0) <= 0) return false;

	$linha = cadastro_convite_linha('WHERE id_cadastro_convites='.(int)$contexto['id']);

	return cadastro_convite_em_vigor($linha, $agora === null ? time() : $agora) && $linha['geracao'] === (int)$contexto['geracao'];
}

/**
 * Cria a conta sob a trava do convite: trava, revalida, chama `$inserir`, soma `concluidos` e confirma.
 *
 * `$inserir` faz só o `INSERT` do usuário e as conferências que dependem da trava (e-mail repetido, por
 * exemplo). E-mail, token e sessão vêm depois, fora da transação. Não pode redirecionar nem encerrar o PHP.
 *
 * @param array $contexto Contexto da sessão.
 * @param callable $inserir `fn(): int` com o id criado. Qualquer outro valor desfaz a transação.
 * @return array Sucesso: `ok`, `code=OK`, `id_usuarios`. Falha: `code` `CONVITE_INVALIDO`, `CONVITE_INDISPONIVEL`
 *               ou `CADASTRO_RECUSADO`, este com `motivo` = valor devolvido por `$inserir`.
 */
function cadastro_convite_concluir($contexto, callable $inserir, $agora = null){
	if(!is_array($contexto) || (int)($contexto['id'] ?? 0) <= 0) return Array('ok' => false, 'code' => 'CONVITE_INVALIDO');

	return cadastro_convite_transacao(static function() use ($contexto, $inserir, $agora){
		$linha = cadastro_convite_linha('WHERE id_cadastro_convites='.(int)$contexto['id'], true);
		if($linha === false) return Array('ok' => false, 'code' => 'CONVITE_INDISPONIVEL');

		// O relógio é lido depois da trava: esperar por ela não estende o prazo.
		if(!cadastro_convite_em_vigor($linha, $agora === null ? time() : $agora) || $linha['geracao'] !== (int)($contexto['geracao'] ?? 0)){
			return Array('ok' => false, 'code' => 'CONVITE_INVALIDO');
		}

		$id = $inserir();
		if(!is_int($id) || $id <= 0) return Array('ok' => false, 'code' => 'CADASTRO_RECUSADO', 'motivo' => $id);
		if(!cadastro_convite_atualizar('concluidos=concluidos+1', $linha['id_cadastro_convites'])) return Array('ok' => false, 'code' => 'CONVITE_INDISPONIVEL');

		return Array('ok' => true, 'code' => 'OK', 'id_usuarios' => $id);
	});
}

/**
 * Registra o evento sem token, link, e-mail nem IP.
 *
 * @param string $evento `gerado`, `revogado`, `concluido` ou `recusado`.
 * @param array $dados Pares slug => inteiro ou slug (`geracao`, `operador`, `prazo`, `motivo`).
 */
function cadastro_convite_auditar($evento, $dados = Array()){
	if (!function_exists('auditoria_registrar') && is_file(__DIR__ . '/auditoria.php')) require_once __DIR__ . '/auditoria.php'; // REQ-444
	if (function_exists('auditoria_registrar')) auditoria_registrar('convite-'.$evento, (array)$dados);

	if(!function_exists('log_disco') && function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('log');
	if(!function_exists('log_disco')) return;

	$linha = 'cadastro-convite '.preg_replace('/[^a-z-]/', '', (string)$evento);
	foreach(Array('geracao', 'operador', 'prazo', 'motivo') as $campo){
		if(isset($dados[$campo])) $linha .= ' '.$campo.'='.substr(preg_replace('/[^a-z0-9_-]/i', '', (string)$dados[$campo]), 0, 40);
	}
	log_disco($linha, 'cadastro-convite');
}

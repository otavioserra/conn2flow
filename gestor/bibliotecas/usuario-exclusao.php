<?php
/**
 * Exclusão de dados do usuário (REQ-323 — LGPD/GDPR e "User Data Deletion" da Meta).
 *
 * Um fluxo só, usado pelo autoatendimento em /perfil-usuario/ e pelo callback oficial da Meta
 * (`POST /_api/auth/meta-data-deletion`):
 *
 * 1. filtro `perfil-usuario` / `usuario.excluir-dados.validar` — o projeto pode recusar;
 * 2. recibo em `usuarios_exclusoes` (sem PII) com `status = em_andamento`;
 * 3. ação `perfil-usuario` / `usuario.excluir-dados` — o projeto limpa as próprias tabelas;
 * 4. anonimização no Core (`usuarios`, vínculos sociais, sessões, chaves de API) e `status = 'D'`;
 * 5. recibo vira `concluida`.
 *
 * O banco vem de `usuario_exclusao_db()`, injetável em `$_GESTOR['usuario-exclusao-db']` (mesmo
 * contrato da fila de comunicação) para a suíte rodar em SQLite.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 */

global $_GESTOR;

$_GESTOR['biblioteca-usuario-exclusao'] = Array('versao' => '1.0.0');

const USUARIO_EXCLUSAO_TABELA = 'usuarios_exclusoes';
const USUARIO_EXCLUSAO_ORIGENS = ['self_service', 'meta_callback'];
/** Janela de "sessão recente" exigida da conta sem senha local (segundos). */
const USUARIO_EXCLUSAO_SESSAO_RECENTE = 1800;

/** Adaptador de banco: consultar(sql): array, executar(sql): int|false, inserir(sql): int|false, escapar(v): string. */
function usuario_exclusao_db(){
	global $_GESTOR;
	if(isset($_GESTOR['usuario-exclusao-db']) && is_array($_GESTOR['usuario-exclusao-db'])) return $_GESTOR['usuario-exclusao-db'];

	return Array(
		'consultar' => function($sql){
			$res = banco_query($sql);
			$linhas = Array();
			if($res && $res !== true){
				while($linha = banco_fetch_assoc($res)) $linhas[] = $linha;
			}
			return $linhas;
		},
		'executar' => function($sql){
			$res = banco_query($sql);
			if($res === false) return false;
			$afetadas = banco_linhas_afetadas();
			return $afetadas === null ? 0 : (int)$afetadas;
		},
		'inserir' => function($sql){
			$res = banco_query($sql);
			if($res === false) return false;
			return (int)banco_last_id();
		},
		'escapar' => function($valor){ return banco_escape_field((string)$valor); },
	);
}

function usuario_exclusao_agora(): string {
	global $_GESTOR;
	$relogio = $_GESTOR['usuario-exclusao-relogio'] ?? null;
	// UTC explícito: o fuso do PHP e o do banco divergem entre instalações; a página mostra "UTC".
	return gmdate('Y-m-d H:i:s', is_callable($relogio) ? (int)$relogio() : time());
}

/** Código público do recibo: 32 hex, sem relação com o usuário. */
function usuario_exclusao_codigo(): string {
	return bin2hex(random_bytes(16));
}

function usuario_exclusao_codigo_valido($codigo): bool {
	return is_string($codigo) && preg_match('/\A[a-f0-9]{32}\z/', $codigo) === 1;
}

/** Referência sem PII para achar o recibo de novo (idempotência do callback da Meta). */
function usuario_exclusao_referencia(string $provedor, string $uid): string {
	return hash('sha256', 'c2f-exclusao|' . strtolower($provedor) . '|' . $uid);
}

// ===== Meta: signed_request

function usuario_exclusao_base64url($valor){
	if(!is_string($valor) || $valor === '' || preg_match('/[^A-Za-z0-9_\-]/', $valor)) return false;
	return base64_decode(strtr($valor, '-_', '+/') . str_repeat('=', (4 - strlen($valor) % 4) % 4), true);
}

/**
 * Valida o `signed_request` da Meta (HMAC-SHA256 do payload com o App Secret).
 *
 * @return array ['ok' => true, 'dados' => array] | ['ok' => false, 'http' => 400|403, 'erro' => string]
 */
function usuario_exclusao_signed_request($signedRequest, $segredo): array {
	if(!is_string($signedRequest) || substr_count($signedRequest, '.') !== 1) return ['ok' => false, 'http' => 400, 'erro' => 'malformed'];
	if(!is_string($segredo) || $segredo === '') return ['ok' => false, 'http' => 403, 'erro' => 'not-configured'];
	[$assinatura, $payload] = explode('.', $signedRequest, 2);
	$assinaturaBin = usuario_exclusao_base64url($assinatura);
	$json = usuario_exclusao_base64url($payload);
	$dados = $json === false ? null : json_decode($json, true);
	if($assinaturaBin === false || !is_array($dados)) return ['ok' => false, 'http' => 400, 'erro' => 'malformed'];
	if(strtoupper((string)($dados['algorithm'] ?? '')) !== 'HMAC-SHA256') return ['ok' => false, 'http' => 400, 'erro' => 'algorithm'];
	$esperada = hash_hmac('sha256', $payload, $segredo, true);
	if(!hash_equals($esperada, $assinaturaBin)) return ['ok' => false, 'http' => 403, 'erro' => 'signature'];
	$uid = $dados['user_id'] ?? null;
	if(!is_string($uid) && !is_int($uid)) return ['ok' => false, 'http' => 400, 'erro' => 'user'];
	$uid = (string)$uid;
	if(!preg_match('/\A[0-9A-Za-z_\-]{1,128}\z/', $uid)) return ['ok' => false, 'http' => 400, 'erro' => 'user'];
	$dados['user_id'] = $uid;
	return ['ok' => true, 'dados' => $dados];
}

// ===== Consultas

/** Usuário com perfil, ou null. Lê só o necessário para a decisão. */
function usuario_exclusao_usuario(int $id_usuarios): ?array {
	if($id_usuarios < 1) return null;
	$db = usuario_exclusao_db();
	$linhas = $db['consultar']("SELECT u.id_usuarios, u.status, u.senha, u.id_usuarios_perfis, p.id AS perfil"
		. " FROM usuarios u LEFT JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis"
		. " WHERE u.id_usuarios='" . $id_usuarios . "'");
	return $linhas[0] ?? null;
}

/**
 * Anti-lockout: o último administrador ativo não sai sozinho da instalação.
 */
function usuario_exclusao_ultimo_admin(int $id_usuarios): bool {
	$usuario = usuario_exclusao_usuario($id_usuarios);
	if(!$usuario || ($usuario['perfil'] ?? '') !== 'administradores' || ($usuario['status'] ?? '') !== 'A') return false;
	$db = usuario_exclusao_db();
	$linhas = $db['consultar']("SELECT COUNT(*) AS total FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis"
		. " WHERE p.id='administradores' AND u.status='A' AND u.id_usuarios<>'" . $id_usuarios . "'");
	return (int)($linhas[0]['total'] ?? 0) === 0;
}

/** A conta tem senha local verificável (hash de senha)? Sem ela, a confirmação é por frase + sessão recente. */
function usuario_exclusao_tem_senha(?array $usuario): bool {
	$hash = (string)($usuario['senha'] ?? '');
	return $hash !== '' && (password_get_info($hash)['algo'] ?? null) !== null;
}

/** Recibo público: só código, status e datas. Nunca dados do usuário. */
function usuario_exclusao_recibo($codigo): ?array {
	if(!usuario_exclusao_codigo_valido($codigo)) return null;
	$db = usuario_exclusao_db();
	$linhas = $db['consultar']("SELECT confirmation_code, status, data_criacao, data_modificacao FROM " . USUARIO_EXCLUSAO_TABELA
		. " WHERE confirmation_code='" . $db['escapar']($codigo) . "'");
	return $linhas[0] ?? null;
}

// ===== Fluxo canônico

/** Campos anonimizados de `usuarios` (puro, testável). */
function usuario_exclusao_campos_anonimos(int $id_usuarios, string $marca, string $rotulo = 'Usuário Excluído'): array {
	$apelido = 'deleted_' . $id_usuarios . '_' . $marca;
	return [
		'nome' => $rotulo,
		'nome_conta' => $rotulo,
		'primeiro_nome' => $rotulo,
		'nome_do_meio' => '',
		'ultimo_nome' => '',
		'id' => $apelido,
		'usuario' => $apelido,
		'email' => $apelido . '@anonymized.invalid',
		'senha' => '',
		'two_factor_secret' => null,
		'two_factor_enabled' => 0,
		'two_factor_type' => null,
		'two_factor_email_code' => null,
		'two_factor_email_expire' => null,
		'two_factor_recovery_codes' => null,
		'status' => 'D',
	];
}

/**
 * Executa a exclusão/anonimização do usuário.
 *
 * @param int    $id_usuarios 0 quando o callback da Meta não acha ninguém (recibo sem usuário).
 * @param string $origem      self_service | meta_callback
 * @param array  $extra       ['referencia' => hash sem PII, 'provedor' => 'meta', 'colunas' => lista de colunas existentes (testes)]
 * @return array ['ok' => bool, 'code' => string, 'status' => string, 'motivo' => string, 'reaproveitado' => bool]
 */
function usuario_exclusao_executar(int $id_usuarios, string $origem, array $extra = []): array {
	if(!in_array($origem, USUARIO_EXCLUSAO_ORIGENS, true)) return ['ok' => false, 'code' => '', 'status' => '', 'motivo' => 'origem', 'reaproveitado' => false];
	$db = usuario_exclusao_db();
	$e = $db['escapar'];
	$referencia = isset($extra['referencia']) && preg_match('/\A[a-f0-9]{64}\z/', (string)$extra['referencia']) ? (string)$extra['referencia'] : null;

	// Idempotência: o mesmo pedido (mesma referência) devolve o mesmo recibo.
	if($referencia !== null){
		$existente = $db['consultar']("SELECT confirmation_code, status FROM " . USUARIO_EXCLUSAO_TABELA
			. " WHERE referencia_hash='" . $e($referencia) . "' ORDER BY id_usuarios_exclusoes DESC LIMIT 1");
		if($existente) return ['ok' => true, 'code' => $existente[0]['confirmation_code'], 'status' => $existente[0]['status'], 'motivo' => '', 'reaproveitado' => true];
	}

	$usuario = $id_usuarios > 0 ? usuario_exclusao_usuario($id_usuarios) : null;
	if($id_usuarios > 0 && !$usuario) $id_usuarios = 0;
	$jaExcluido = $usuario && ($usuario['status'] ?? '') === 'D';

	$contexto = [
		'id_usuarios' => $id_usuarios,
		'origem' => $origem,
		'provedor' => (string)($extra['provedor'] ?? ''),
		'ja_excluido' => $jaExcluido,
	];

	if($id_usuarios > 0 && !$jaExcluido){
		if(usuario_exclusao_ultimo_admin($id_usuarios)) return ['ok' => false, 'code' => '', 'status' => '', 'motivo' => 'last-admin', 'reaproveitado' => false];
		$validacao = function_exists('hook_apply_filters')
			? hook_apply_filters('perfil-usuario', 'usuario.excluir-dados.validar', ['permitido' => true, 'motivo' => ''], $contexto)
			: ['permitido' => true, 'motivo' => ''];
		if(!is_array($validacao) || empty($validacao['permitido'])){
			return ['ok' => false, 'code' => '', 'status' => '', 'motivo' => (string)(is_array($validacao) ? ($validacao['motivo'] ?? '') : '') ?: 'project', 'reaproveitado' => false];
		}
	}

	$codigo = usuario_exclusao_codigo();
	$agora = usuario_exclusao_agora();
	$statusInicial = ($id_usuarios > 0 && !$jaExcluido) ? 'em_andamento' : 'concluida';
	$id_recibo = $db['inserir']("INSERT INTO " . USUARIO_EXCLUSAO_TABELA
		. " (confirmation_code, id_usuarios, origem, status, referencia_hash, data_criacao, data_modificacao) VALUES ('"
		. $e($codigo) . "', " . ($id_usuarios > 0 ? $id_usuarios : 'NULL') . ", '" . $e($origem) . "', '" . $statusInicial . "', "
		. ($referencia !== null ? "'" . $e($referencia) . "'" : 'NULL') . ", '" . $agora . "', '" . $agora . "')");
	if(!$id_recibo) return ['ok' => false, 'code' => '', 'status' => '', 'motivo' => 'receipt', 'reaproveitado' => false];

	if($statusInicial === 'em_andamento'){
		$contexto['confirmation_code'] = $codigo;
		// O projeto limpa as próprias tabelas antes de o Core apagar o e-mail que ele talvez precise.
		if(function_exists('hook_do_action')) hook_do_action('perfil-usuario', 'usuario.excluir-dados', $contexto);

		$campos = usuario_exclusao_campos_anonimos($id_usuarios, substr(hash('sha256', $codigo), 0, 12), (string)($extra['rotulo'] ?? 'Usuário Excluído'));
		if(isset($extra['colunas']) && is_array($extra['colunas'])) $campos = array_intersect_key($campos, array_flip($extra['colunas']));
		$sets = [];
		foreach($campos as $coluna => $valor){
			$sets[] = $coluna . '=' . ($valor === null ? 'NULL' : (is_int($valor) ? $valor : "'" . $e($valor) . "'"));
		}
		$sets[] = "data_modificacao='" . $agora . "'";
		$db['executar']("UPDATE usuarios SET " . implode(', ', $sets) . " WHERE id_usuarios='" . $id_usuarios . "'");
		$db['executar']("DELETE FROM usuarios_provedores WHERE usuario_id='" . $id_usuarios . "'");
		$db['executar']("DELETE FROM usuarios_tokens WHERE id_usuarios='" . $id_usuarios . "'");
		$db['executar']("UPDATE usuarios_api_tokens SET status='R', data_modificacao='" . $agora . "' WHERE id_usuarios='" . $id_usuarios . "' AND status<>'R'");
		$db['executar']("UPDATE " . USUARIO_EXCLUSAO_TABELA . " SET status='concluida', data_modificacao='" . $agora . "' WHERE id_usuarios_exclusoes='" . (int)$id_recibo . "'");
	}

	return ['ok' => true, 'code' => $codigo, 'status' => 'concluida', 'motivo' => '', 'reaproveitado' => false];
}

/** Usuário vinculado a um provedor social (Meta: `provider_name = 'meta'`). */
function usuario_exclusao_usuario_por_provedor(string $provedor, string $uid): int {
	$db = usuario_exclusao_db();
	$e = $db['escapar'];
	$linhas = $db['consultar']("SELECT usuario_id FROM usuarios_provedores WHERE provider_name='" . $e($provedor) . "' AND provider_uid='" . $e($uid) . "'");
	return (int)($linhas[0]['usuario_id'] ?? 0);
}

?>

<?php
/**
 * Handler da API no lado DISTRIBUÍDO (site.com) — Arquitetura de Módulos Distribuídos (req-005).
 *
 * Roda dentro do mesmo core do Conn2Flow, porém na instalação distribuída do cliente.
 * Recebe as requisições emitidas pela instalação central (conn2flow.com) para o canal
 * `_api/modulo-distribuido/{slug}/{acao}` e:
 *  - valida a assinatura HMAC do corpo (X-C2F-Signature);
 *  - executa localmente a instrução SQL empacotada (acao 'db') no banco do cliente;
 *  - responde 'ping' (acao 'ping') para verificação de conectividade do canal;
 *  - executa uma rotina local declarada pelo módulo de execução (acao 'rotina', req-215).
 *
 * Este arquivo é auxiliar de controladores/api/api.php e não deve ser acessado direto.
 * As funções de execução/segurança vivem na biblioteca bibliotecas/modulo-distribuido.php.
 */

if (!function_exists('api_response_error')) {
	// Proteção contra include direto fora do contexto do api.php.
	http_response_code(400);
	echo json_encode(['status' => 'error', 'message' => 'Contexto de API inválido.']);
	exit;
}

/**
 * Resolve o segredo HMAC compartilhado do canal distribuído neste ambiente.
 *
 * Ordem de resolução: config do gestor ($_CONFIG['modulo-distribuido']['secret']) →
 * variável de ambiente C2F_DISTRIBUIDO_SECRET.
 *
 * @param string|null $slug Slug do módulo (permite segredo por módulo no futuro).
 *
 * @return string Segredo HMAC ou string vazia quando não configurado.
 */
function api_module_distributed_secret($slug = null) {
	global $_CONFIG;

	// Segredo específico por módulo tem precedência, se existir.
	if ($slug && isset($_CONFIG['modulo-distribuido']['secrets'][$slug])) {
		return (string)$_CONFIG['modulo-distribuido']['secrets'][$slug];
	}
	if (isset($_CONFIG['modulo-distribuido']['secret'])) {
		return (string)$_CONFIG['modulo-distribuido']['secret'];
	}
	return '';
}

/**
 * Ponto de entrada do handler distribuído.
 *
 * @param array $rota Resultado de modulo_distribuido_parse_rota(): ['slug','acao','resto'].
 *
 * @return void Sempre encerra a requisição via api_response_*.
 */
function api_module_distributed_handle(array $rota) {
	$slug = $rota['slug'] ?? '';
	$acao = $rota['acao'] ?? 'db';

	// Corpo cru para validação de assinatura (não usar php://input duas vezes).
	// REQ-337: corpo gzip (INSERT/UPDATE grande) é descompactado com teto de 8 MB contra zip-bomb;
	// a assinatura HMAC é conferida sobre o JSON descompactado.
	$corpo_cru = modulo_distribuido_corpo_entrada(file_get_contents('php://input'));
	if ($corpo_cru === false) {
		api_response_error('distributed-payload-invalid', 400);
	}

	// Verificação de assinatura HMAC do canal.
	$assinatura = $_SERVER['HTTP_X_C2F_SIGNATURE'] ?? '';
	$secret = api_module_distributed_secret($slug);

	if ($secret === '') {
		api_response_error('Canal distribuído não configurado (segredo ausente).', 500);
	}
	// req-217: o Central pede sessão; este site liga de volta para o Central que ele tem configurado e
	// pergunta se o pedido é dele. `confirmar` responde aos desafios que este site criou.
	if (in_array($acao, MODULO_DISTRIBUIDO_ACOES_ABERTURA, true)) {
		$dados = $slug === MODULO_DISTRIBUIDO_SLUG_CONTA ? modulo_distribuido_validar_envelope($corpo_cru, $assinatura, $secret, $slug) : false;
		if (!$dados) api_response_error('Assinatura HMAC inválida.', 401);
		if ($acao === 'confirmar') {
			api_response_success(modulo_distribuido_confirmar_origem($dados, $secret, 'central'));
		}
		$sessao = modulo_distribuido_sessao_conceder($dados, $secret, 'central',
			modulo_distribuido_canal_distribuido([], ['slug' => MODULO_DISTRIBUIDO_SLUG_CONTA]));
		if (!$sessao) api_response_error('distributed-origin-unconfirmed', 401);
		api_response_success($sessao);
	}

	$sessao = $_SERVER['HTTP_X_C2F_SESSION'] ?? '';
	if (!modulo_distribuido_receber($corpo_cru, $assinatura, $sessao, $secret, $slug, 'central')) {
		api_response_error($sessao !== '' ? 'distributed-session-invalid' : (modulo_distribuido_origem_ativa() ? 'distributed-session-required' : 'Assinatura HMAC inválida.'), 401);
	}

	switch ($acao) {
		case 'ping':
			$pedido = json_decode($corpo_cru, true);
			if ($slug === MODULO_DISTRIBUIDO_SLUG_CONTA && ($pedido['painel'] ?? false) === true) {
				api_response_success(modulo_distribuido_envelope_assinado([
					'painel_ativo' => modulo_distribuido_pausa_local() === '',
					'pedido' => $pedido['nonce'],
				], $secret));
			}
			api_response_success(['pong' => true, 'modulo' => $slug], 'Canal distribuído operacional');
			break;

		case 'db':
			api_module_distributed_db($slug, $corpo_cru);
			break;

		case 'rotina':
			api_module_distributed_rotina($slug, $corpo_cru);
			break;

		default:
			api_response_error('Ação distribuída não suportada: ' . $acao, 404);
	}
}

/**
 * Executa a operação de banco recebida da central no banco local do cliente.
 *
 * @param string $slug      Slug do módulo distribuído.
 * @param string $corpo_cru Corpo cru JSON já validado por HMAC.
 *
 * @return void
 */
function api_module_distributed_db($slug, $corpo_cru) {
	global $_GESTOR;

	$payload = json_decode((string)$corpo_cru, true);
	// REQ-370: várias leituras num único POST (`queries[]`, banco_distribuido_lote() no Central).
	if (is_array($payload) && array_key_exists('queries', $payload) && !isset($payload['sql'])) {
		api_module_distributed_db_lote($slug, $payload);
	}
	if (!is_array($payload) || !isset($payload['sql'])) {
		api_response_error('Payload distribuído inválido.', 400);
	}
	if (!in_array($slug, modulo_distribuido_modulos_locais(), true)
		|| !modulo_distribuido_sql_autorizada($payload['sql'], modulo_distribuido_tabelas_locais())) {
		api_response_error('distributed-table-denied', 403);
	}

	// Conexão PDO com o banco local (mesmo helper usado pelo pipeline de atualização).
	$pdo = api_module_distributed_pdo();
	if (!$pdo instanceof PDO) {
		api_response_error('Falha ao conectar ao banco local do cliente.', 500);
	}

	$resultado = modulo_distribuido_executar_local($payload, $pdo);

	// req-214: rotinas locais do módulo no cliente. Depois de uma escrita vinda do Central, quem
	// executa o módulo aqui é avisado (gancho `modulo-distribuido` / `db.escrita`) e mantém o que é
	// do site do cliente — uma página pública, por exemplo — sem o Central no caminho. Falha de um
	// ouvinte não muda a resposta da escrita, que já aconteceu.
	if ($resultado['status'] === 'ok' && ($resultado['tipo'] ?? '') === 'write') {
		try {
			gestor_incluir_biblioteca('hooks');
			if (function_exists('hook_do_action')) {
				hook_do_action('modulo-distribuido', 'db.escrita', $slug,
					modulo_distribuido_detectar_operacao($payload['sql']), modulo_distribuido_sql_tabelas($payload['sql']) ?: []);
			}
		} catch (\Throwable $e) {
			error_log('MODULO-DISTRIBUIDO: local write listener failed');
		}
	}

	api_module_distributed_db_responder($resultado);
}

/**
 * REQ-370: executa um lote de leituras (`queries[]`) na mesma conexão e responde num só JSON.
 *
 * Mesma trava da consulta avulsa, aplicada a cada item e fail-closed para o lote inteiro: só
 * SELECT/SHOW COLUMNS, só tabelas dos módulos deste site (REQ-337), no máximo
 * MODULO_DISTRIBUIDO_LOTE_MAX itens. Uma escrita nunca viaja em lote.
 *
 * @param string $slug    Slug do módulo distribuído.
 * @param array  $payload Payload validado por HMAC com `queries`.
 *
 * @return void
 */
function api_module_distributed_db_lote($slug, array $payload) {
	$queries = $payload['queries'];
	$recusa = modulo_distribuido_lote_validar($slug, $queries, modulo_distribuido_modulos_locais(), modulo_distribuido_tabelas_locais());
	if ($recusa === 'invalid') api_response_error('Payload distribuído inválido.', 400);
	if ($recusa !== null) api_response_error('distributed-table-denied', 403);

	$pdo = api_module_distributed_pdo();
	if (!$pdo instanceof PDO) {
		api_response_error('Falha ao conectar ao banco local do cliente.', 500);
	}
	$resultados = [];
	foreach ($queries as $sql) {
		$resultados[] = modulo_distribuido_executar_local(['sql' => $sql], $pdo);
	}
	api_module_distributed_db_responder(['status' => 'ok', 'tipo' => 'lote', 'results' => $resultados]);
}

/**
 * Responde o resultado do canal em JSON (gzip para corpo grande quando o Central aceita) e encerra.
 *
 * @param array $resultado Resposta com `status` ok/error.
 *
 * @return void
 */
function api_module_distributed_db_responder(array $resultado) {
	// Resposta padronizada JSON (o executor já retorna status ok/error).
	while (ob_get_level() > 0) { ob_end_clean(); }
	http_response_code($resultado['status'] === 'ok' ? 200 : 400);
	header('Content-Type: application/json; charset=UTF-8');
	$json = (string)json_encode($resultado, JSON_UNESCAPED_UNICODE);
	// REQ-337: SELECT grande volta gzip quando o Central pede (CURLOPT_ENCODING); o servidor web não
	// recomprime corpo que já declara Content-Encoding.
	$aceita = strtolower((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''));
	if (strlen($json) > 8192 && strpos($aceita, 'gzip') !== false && function_exists('gzencode')
		&& !filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN)) {
		$comprimido = gzencode($json, 6);
		if (is_string($comprimido)) {
			header('Content-Encoding: gzip');
			header('Vary: Accept-Encoding');
			$json = $comprimido;
		}
	}
	echo $json;
	exit;
}

/**
 * req-215: executa, neste site, a rotina local que o painel do Central pediu.
 *
 * Só roda rotina que o módulo de execução declarou no próprio manifesto (`routines`), e só para
 * módulo que esta instalação contratou. O retorno da função volta como JSON.
 *
 * @param string $slug      Slug do módulo distribuído.
 * @param string $corpo_cru Corpo cru JSON já validado por HMAC.
 *
 * @return void
 */
function api_module_distributed_rotina($slug, $corpo_cru) {
	global $_GESTOR;

	$payload = json_decode((string)$corpo_cru, true);
	if (!is_array($payload) || !is_string($payload['rotina'] ?? null)) {
		api_response_error('Payload distribuído inválido.', 400);
	}
	if (!in_array($slug, modulo_distribuido_modulos_locais(), true)) {
		api_response_error('routine-denied', 403);
	}

	gestor_incluir_biblioteca('banco');
	gestor_incluir_biblioteca('hooks');
	$resultado = modulo_distribuido_rotina_executar($slug, $payload, $_GESTOR['modulos-path']);

	while (ob_get_level() > 0) { ob_end_clean(); }
	http_response_code($resultado['status'] === 'ok' ? 200 : ($resultado['message'] === 'routine-denied' ? 403 : 400));
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: no-store');
	echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
	exit;
}

/**
 * Obtém uma conexão PDO com o banco local, reaproveitando o helper db() do core.
 *
 * @return PDO|null
 */
function api_module_distributed_pdo() {
	global $_GESTOR, $_BANCO;

	// Dedicated local connection disables multi-statements and emulated prepares.
	try {
		return modulo_distribuido_pdo();
	} catch (\Throwable $e) {
		error_log('MODULO-DISTRIBUIDO: local PDO connection failed');
		return null;
	}
}

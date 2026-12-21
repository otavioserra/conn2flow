<?php
/**
 * Biblioteca de Módulos Distribuídos (Arquitetura Distribuída Conn2Flow).
 *
 * Fornece a infraestrutura genérica e reaproveitável que permite a um módulo
 * "central" (rodando em conn2flow.com) delegar a persistência de dados para uma
 * instalação "distribuída" (rodando no site.com do cliente), de forma transparente
 * para o código do módulo.
 *
 * Peças principais:
 * - Leitura do escopo (scope) do manifesto do módulo (central-module / distributed-module).
 * - Assinatura e verificação HMAC das requisições trocadas entre central e distribuído.
 * - Empacotamento das instruções SQL em payload JSON e cliente HTTP de envio.
 * - Executor local no lado distribuído (recebe o JSON e roda a SQL no banco do cliente).
 * - Objeto BancoResultadoRemoto que emula o resultado do mysqli para SELECTs remotos,
 *   tornando a leitura transparente para as funções nativas de banco.php.
 * - Parser de rota da API distribuída (api/v1/modulo-distribuido/{slug}/{acao}).
 *
 * Nenhuma regra específica de projeto vive aqui: esta biblioteca é núcleo genérico.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 * @version 1.0.0
 */

global $_GESTOR;

$_GESTOR['biblioteca-modulo-distribuido'] = Array(
	'versao' => '1.0.0',
);

// =========================== Constantes de escopo

if (!defined('C2F_SCOPE_CENTRAL')) {
	define('C2F_SCOPE_CENTRAL', 'central-module');
}
if (!defined('C2F_SCOPE_DISTRIBUIDO')) {
	define('C2F_SCOPE_DISTRIBUIDO', 'distributed-module');
}

// =========================== Resultado remoto (emula mysqli_result)

/**
 * Encapsula o resultado de um SELECT executado remotamente no ambiente distribuído.
 *
 * Emula o comportamento mínimo de um mysqli_result consumido por banco.php:
 * contagem de linhas/colunas, nome das colunas e avanço linha-a-linha (fetch).
 * Com isso, funções como banco_select() operam sobre resultados remotos sem
 * qualquer alteração na sua lógica de montagem de arrays associativos.
 */
class BancoResultadoRemoto {
	/** @var string[] Nomes das colunas na ordem retornada. */
	public $fields = [];
	/** @var array[] Linhas, cada uma como array indexado numericamente na ordem de $fields. */
	public $rows = [];
	/** @var int Cursor interno de leitura. */
	private $cursor = 0;

	public function __construct(array $fields = [], array $rows = []) {
		$this->fields = array_values($fields);
		$this->rows = array_values($rows);
	}

	/** Número de linhas do resultado. */
	public function numRows(): int {
		return count($this->rows);
	}

	/** Número de colunas do resultado. */
	public function numFields(): int {
		return count($this->fields);
	}

	/** Nome da coluna no índice informado. */
	public function fieldName(int $i): ?string {
		return $this->fields[$i] ?? null;
	}

	/**
	 * Retorna a próxima linha como array associativo + indexado (equivalente a MYSQLI_BOTH).
	 *
	 * @return array|null Linha atual ou null quando o cursor chega ao fim.
	 */
	public function fetchArray(): ?array {
		if ($this->cursor >= count($this->rows)) {
			return null;
		}
		$linha = $this->rows[$this->cursor];
		$this->cursor++;

		$saida = [];
		foreach ($this->fields as $i => $nome) {
			$valor = $linha[$i] ?? null;
			$saida[$i] = $valor;      // acesso por índice numérico (usado por banco_select)
			$saida[$nome] = $valor;   // acesso por nome (usado por banco_fetch_assoc)
		}
		return $saida;
	}

	/** Retorna a próxima linha apenas como array indexado numericamente. */
	public function fetchRow(): ?array {
		$linha = $this->fetchArray();
		if ($linha === null) {
			return null;
		}
		$saida = [];
		foreach ($this->fields as $i => $nome) {
			$saida[$i] = $linha[$i] ?? null;
		}
		return $saida;
	}

	/** Retorna a próxima linha apenas como array associativo. */
	public function fetchAssoc(): ?array {
		$linha = $this->fetchArray();
		if ($linha === null) {
			return null;
		}
		$saida = [];
		foreach ($this->fields as $nome) {
			$saida[$nome] = $linha[$nome] ?? null;
		}
		return $saida;
	}
}

// =========================== Escopo do módulo (manifesto)

/**
 * Lê o valor da chave "scope" do manifesto <slug>.json de um módulo.
 *
 * Aceita tanto o array já decodificado do manifesto quanto o caminho do diretório
 * ou do arquivo JSON do módulo.
 *
 * @param array|string $modulo Manifesto decodificado, caminho do .json ou do diretório do módulo.
 * @param string|null  $slug   Slug do módulo (necessário quando $modulo é um diretório).
 *
 * @return string|null Valor de scope ('central-module' / 'distributed-module') ou null.
 */
function modulo_distribuido_scope($modulo, $slug = null) {
	$config = modulo_distribuido_resolver_manifesto($modulo, $slug);
	if (!is_array($config)) {
		return null;
	}
	return isset($config['scope']) && is_string($config['scope']) ? $config['scope'] : null;
}

/**
 * Indica se o scope informado é o de um módulo central.
 */
function modulo_distribuido_scope_central($scope): bool {
	return $scope === C2F_SCOPE_CENTRAL;
}

/**
 * Indica se o scope informado é o de um módulo distribuído.
 */
function modulo_distribuido_scope_distribuido($scope): bool {
	return $scope === C2F_SCOPE_DISTRIBUIDO;
}

/**
 * Resolve o manifesto (array) de um módulo a partir de array, caminho de .json ou diretório.
 *
 * @param array|string $modulo Manifesto decodificado, caminho do .json ou do diretório do módulo.
 * @param string|null  $slug   Slug do módulo (usado para achar <slug>.json quando $modulo é diretório).
 *
 * @return array|null Manifesto decodificado ou null.
 */
function modulo_distribuido_resolver_manifesto($modulo, $slug = null) {
	if (is_array($modulo)) {
		return $modulo;
	}
	if (!is_string($modulo) || $modulo === '') {
		return null;
	}

	$json_path = null;
	if (is_dir($modulo)) {
		$dir = rtrim($modulo, '/\\') . DIRECTORY_SEPARATOR;
		if ($slug === null) {
			$slug = basename(rtrim($modulo, '/\\'));
		}
		$json_path = $dir . $slug . '.json';
	} elseif (is_file($modulo)) {
		$json_path = $modulo;
	}

	if ($json_path === null || !is_file($json_path)) {
		return null;
	}

	$conteudo = file_get_contents($json_path);
	$config = json_decode((string)$conteudo, true);
	return (is_array($config) && json_last_error() === JSON_ERROR_NONE) ? $config : null;
}

// =========================== Assinatura HMAC

/**
 * Gera a assinatura HMAC de um corpo de requisição.
 *
 * @param string $corpo  Corpo cru (string JSON) a ser assinado.
 * @param string $secret Segredo compartilhado entre central e distribuído.
 * @param string $algo   Algoritmo de hash (padrão sha256).
 *
 * @return string Assinatura em hexadecimal.
 */
function modulo_distribuido_assinar($corpo, $secret, $algo = 'sha256') {
	return hash_hmac($algo, (string)$corpo, (string)$secret);
}

/**
 * Verifica, de forma resistente a ataques de timing, a assinatura HMAC de um corpo.
 *
 * @param string $corpo      Corpo cru recebido.
 * @param string $assinatura Assinatura recebida (header X-C2F-Signature).
 * @param string $secret     Segredo compartilhado.
 * @param string $algo       Algoritmo de hash (padrão sha256).
 *
 * @return bool true se a assinatura confere.
 */
function modulo_distribuido_verificar_assinatura($corpo, $assinatura, $secret, $algo = 'sha256') {
	if (!is_string($assinatura) || $assinatura === '' || !is_string($secret) || $secret === '') {
		return false;
	}
	$esperado = modulo_distribuido_assinar($corpo, $secret, $algo);
	return hash_equals($esperado, $assinatura);
}

// =========================== Empacotamento da instrução SQL

/**
 * Detecta o tipo de operação SQL a partir da instrução.
 *
 * @param string $sql Instrução SQL.
 *
 * @return string Um de: 'select', 'insert', 'update', 'delete', 'outro'.
 */
function modulo_distribuido_detectar_operacao($sql) {
	$limpo = ltrim((string)$sql);
	// Remove comentários de linha iniciais simples para não confundir a detecção.
	$limpo = preg_replace('/^\s*(--[^\n]*\n)+/', '', $limpo);
	if (preg_match('/^\s*select\b/i', $limpo)) return 'select';
	if (preg_match('/^\s*show\s+columns\s+from\b/i', $limpo)) return 'select';
	if (preg_match('/^\s*insert\b/i', $limpo)) return 'insert';
	if (preg_match('/^\s*update\b/i', $limpo)) return 'update';
	if (preg_match('/^\s*delete\b/i', $limpo)) return 'delete';
	return 'outro';
}

/**
 * Indica se a operação detectada é de leitura (SELECT).
 */
function modulo_distribuido_operacao_leitura($operacao): bool {
	return $operacao === 'select';
}

/**
 * Monta o payload (array) que empacota a instrução SQL para trânsito via API.
 *
 * @param string $sql     Instrução SQL já montada.
 * @param array  $opcoes  Opções: 'modulo' (slug), 'linguagem'.
 *
 * @return array Payload com sql, operacao, modulo, timestamp e nonce.
 */
function modulo_distribuido_montar_payload($sql, $opcoes = []) {
	$operacao = modulo_distribuido_detectar_operacao($sql);
	return [
		'versao'    => 1,
		'operacao'  => $operacao,
		'sql'       => (string)$sql,
		'modulo'    => isset($opcoes['modulo']) ? (string)$opcoes['modulo'] : null,
		'linguagem' => isset($opcoes['linguagem']) ? (string)$opcoes['linguagem'] : null,
		'timestamp' => time(),
		'nonce'     => bin2hex(random_bytes(8)),
	];
}

// =========================== Cliente HTTP (central -> distribuído)

/**
 * Envia um payload de banco distribuído para a instalação remota e decodifica a resposta.
 *
 * A configuração deve conter:
 * - 'endpoint' : URL base da API distribuída (ex.: https://site.com/_api/).
 * - 'slug'     : slug do módulo distribuído.
 * - 'secret'   : segredo HMAC compartilhado.
 * - 'token'    : (opcional) bearer token de acesso.
 * - 'timeout'  : (opcional) timeout em segundos (padrão 15).
 * - 'transporte': (opcional) callable(url, corpo, headers) => string para testes/mocks.
 *
 * @param array $payload Payload montado por modulo_distribuido_montar_payload().
 * @param array $config  Configuração do canal distribuído.
 *
 * @return array Resposta decodificada. Em erro retorna ['status' => 'error', 'message' => ...].
 */
function modulo_distribuido_enviar(array $payload, array $config) {
	$endpoint = isset($config['endpoint']) ? rtrim((string)$config['endpoint'], '/') : '';
	$slug     = isset($config['slug']) ? (string)$config['slug'] : ($payload['modulo'] ?? '');
	$secret   = isset($config['secret']) ? (string)$config['secret'] : '';
	$acao     = isset($config['acao']) ? (string)$config['acao'] : 'db';

	if ($endpoint === '' || $slug === '' || $secret === '') {
		return ['status' => 'error', 'message' => 'Configuração distribuída incompleta (endpoint/slug).'];
	}

	// req-217: fora da abertura, a requisição vai assinada com a chave de uma sessão confirmada.
	$sessao = null;
	if (modulo_distribuido_origem_ativa() && !in_array($acao, MODULO_DISTRIBUIDO_ACOES_ABERTURA, true)) {
		$sessao = modulo_distribuido_sessao_saida($config);
		if (!$sessao) {
			return ['status' => 'error', 'message' => 'distributed-origin-unconfirmed'];
		}
	}

	$corpo = json_encode($payload, JSON_UNESCAPED_UNICODE);
	if (!is_string($corpo)) {
		return ['status' => 'error', 'message' => 'Payload distribuído inválido (JSON).'];
	}
	if (strlen($corpo) > MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES) {
		error_log('MODULO-DISTRIBUIDO: envelope not sent, ' . strlen($corpo) . ' bytes above ' . MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES);
		return ['status' => 'error', 'message' => 'distributed-payload-too-large'];
	}
	$url = $endpoint . '/modulo-distribuido/' . rawurlencode($slug) . '/' . rawurlencode($acao);
	// REQ-337: the HMAC covers the JSON; only the bytes on the wire go gzip, and only above the former
	// 2 MB envelope, which an installation without gzip support refused anyway.
	$corpoEnvio = $corpo;
	$gzip = false;
	if (strlen($corpo) > MODULO_DISTRIBUIDO_GZIP_MIN_BYTES && function_exists('gzencode')) {
		$comprimido = gzencode($corpo, 6);
		if (is_string($comprimido)) {
			$corpoEnvio = $comprimido;
			$gzip = true;
		}
	}

	for ($tentativa = 0; ; $tentativa++) {
		$headers = [
			'Content-Type: application/json',
			'X-C2F-Signature: ' . modulo_distribuido_assinar($corpo, $sessao ? base64_decode($sessao['chave']) : $secret),
			'X-C2F-Modulo: ' . $slug,
		];
		if ($sessao) {
			$headers[] = 'X-C2F-Session: ' . $sessao['sessao'];
		}
		if (!empty($config['token'])) {
			$headers[] = 'Authorization: Bearer ' . $config['token'];
		}
		if ($gzip) {
			$headers[] = 'Content-Encoding: gzip';
		}

		// Transporte injetável para testes (evita rede real).
		$GLOBALS['_MODULO_DISTRIBUIDO_HTTP_STATUS'] = 0;
		// REQ-370: cada POST real do canal entra no contador da requisição (X-C2F-Dist-Db-Stats).
		$inicioPost = microtime(true);
		try {
		if (isset($config['transporte']) && is_callable($config['transporte'])) {
			$bruto = call_user_func($config['transporte'], $url, $corpoEnvio, $headers, $config['timeout'] ?? 15);
		} else {
			$bruto = modulo_distribuido_http_post($url, $corpoEnvio, $headers, $config['timeout'] ?? 15);
		}
		} catch (\Throwable $e) {
			error_log('MODULO-DISTRIBUIDO: transport failure');
			$bruto = false;
		}
		banco_distribuido_stats_somar('posts', 1);
		banco_distribuido_stats_somar('ms', (microtime(true) - $inicioPost) * 1000);

		// Só a recusa da sessão do canal precede o consumo do nonce. O refresh OAuth também
		// retorna 401, mas a Central já validou o canal e consumiu o nonce nesse caso.
		$mensagem = is_string($bruto) && strlen($bruto) < 2048 ? (json_decode($bruto, true)['message'] ?? null) : null;
		$recusada = in_array($mensagem, ['distributed-session-invalid', 'distributed-session-required'], true)
			|| ($mensagem === null && (int)($GLOBALS['_MODULO_DISTRIBUIDO_HTTP_STATUS'] ?? 0) === 401);
		if ($sessao && $recusada && $tentativa === 0 && empty($sessao['nova'])) {
			$sessao = modulo_distribuido_sessao_saida($config, true);
			if (!$sessao) return ['status' => 'error', 'message' => 'distributed-origin-unconfirmed'];
			continue;
		}
		break;
	}

	if ($bruto === false || $bruto === null || $bruto === '') {
		return ['status' => 'error', 'message' => 'Sem resposta da instalação distribuída.'];
	}

	$resposta = json_decode((string)$bruto, true);
	if (!is_array($resposta)) {
		return ['status' => 'error', 'message' => 'Resposta distribuída inválida (JSON).'];
	}
	return $resposta;
}

/**
 * POST HTTP simples via cURL. Isolado para permitir mock nos testes.
 *
 * @return string|false Corpo da resposta ou false em falha de transporte.
 */
function modulo_distribuido_http_post($url, $corpo, array $headers, $timeout = 15) {
	if (!function_exists('curl_init')) {
		return false;
	}
	// req-213: um módulo original faz dezenas de consultas por tela, todas para o mesmo host. O
	// handle reaproveitado mantém a conexão (e o TLS) aberta entre elas dentro da requisição.
	static $ch = null;
	if ($ch === null) {
		$ch = curl_init();
	} else {
		curl_reset($ch);
	}
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_POST, true);
	curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS | CURLPROTO_HTTP);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
	curl_setopt($ch, CURLOPT_TIMEOUT, max(1, min(30, (int)$timeout)));
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, max(1, min(5, (int)$timeout)));
	// REQ-337: a large SELECT comes back gzip/deflate (HTML and CSS shrink 80% to 90%).
	curl_setopt($ch, CURLOPT_ENCODING, '');
	$resposta = curl_exec($ch);
	$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
	// req-217: quem chamou distingue a recusa da sessão (401) de uma falha qualquer.
	$GLOBALS['_MODULO_DISTRIBUIDO_HTTP_STATUS'] = $status;
	if ($resposta === false) {
		error_log('MODULO-DISTRIBUIDO: falha cURL para ' . $url . ': ' . curl_error($ch));
		// Conexão quebrada não volta ao reaproveitamento.
		curl_close($ch);
		$ch = null;
	}
	// O JSON de 401 carrega a diferença entre sessão do canal e credencial OAuth recusada.
	return ($status >= 200 && $status < 300) || $status === 401 ? $resposta : false;
}

/**
 * Converte a resposta remota em um resultado consumível por banco.php.
 *
 * Para SELECT retorna um BancoResultadoRemoto. Para operações de escrita retorna true
 * e registra insert_id / affected_rows em $_BANCO para banco_last_id()/consumo posterior.
 * Em erro retorna false.
 *
 * @param array $resposta Resposta decodificada da instalação distribuída.
 *
 * @return BancoResultadoRemoto|bool
 */
function modulo_distribuido_resposta_para_resultado(array $resposta) {
	global $_BANCO;

	$status = $resposta['status'] ?? 'error';
	if ($status !== 'ok') {
		if (isset($resposta['message'])) {
			error_log('MODULO-DISTRIBUIDO: erro remoto: ' . $resposta['message']);
		}
		return false;
	}

	$tipo = $resposta['tipo'] ?? 'write';
	if ($tipo === 'select') {
		$fields = isset($resposta['fields']) && is_array($resposta['fields']) ? $resposta['fields'] : [];
		$rows   = isset($resposta['rows']) && is_array($resposta['rows']) ? $resposta['rows'] : [];
		return new BancoResultadoRemoto($fields, $rows);
	}

	// Operação de escrita: guarda metadados para leitura posterior.
	$_BANCO['distribuido-insert-id'] = isset($resposta['insert_id']) ? (int)$resposta['insert_id'] : 0;
	$_BANCO['distribuido-affected-rows'] = isset($resposta['affected_rows']) ? (int)$resposta['affected_rows'] : 0;
	return true;
}

// =========================== Executor local (lado distribuído)

/**
 * Executa localmente, no banco do cliente, a instrução SQL recebida da central.
 *
 * Valida o tipo de operação (apenas SELECT/INSERT/UPDATE/DELETE) e rejeita múltiplas
 * instruções. Para SELECT retorna colunas + linhas; para escrita retorna affected_rows
 * e insert_id. Qualquer exceção é convertida em resposta de erro JSON-safe.
 *
 * @param array $payload Payload recebido (deve conter 'sql').
 * @param PDO   $pdo     Conexão PDO com o banco local do cliente.
 *
 * @return array Resposta pronta para json_encode: {status, tipo, fields, rows, ...}.
 */
function modulo_distribuido_executar_local(array $payload, PDO $pdo) {
	$sql = isset($payload['sql']) ? (string)$payload['sql'] : '';
	if (trim($sql) === '') {
		return ['status' => 'error', 'message' => 'Instrução SQL ausente.'];
	}

	if (!modulo_distribuido_sql_segura($sql)) {
		return ['status' => 'error', 'message' => 'Instrução SQL rejeitada por segurança (múltiplas instruções).'];
	}

	$operacao = modulo_distribuido_detectar_operacao($sql);
	if ($operacao === 'outro') {
		return ['status' => 'error', 'message' => 'Operação SQL não suportada no canal distribuído.'];
	}

	try {
		if (modulo_distribuido_operacao_leitura($operacao)) {
			$stmt = $pdo->query($sql);
			$fields = [];
			$colCount = $stmt->columnCount();
			for ($i = 0; $i < $colCount; $i++) {
				$meta = $stmt->getColumnMeta($i);
				$fields[] = isset($meta['name']) ? $meta['name'] : ('col' . $i);
			}
			$rows = [];
			while (($linha = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
				$rows[] = $linha;
			}
			return [
				'status' => 'ok',
				'tipo'   => 'select',
				'fields' => $fields,
				'rows'   => $rows,
			];
		}

		$affected = $pdo->exec($sql);
		if ($affected === false) return ['status' => 'error', 'code' => 'distributed-db-failed'];
		$insertId = 0;
		if ($operacao === 'insert') {
			$insertId = (int)$pdo->lastInsertId();
		}
		return [
			'status'        => 'ok',
			'tipo'          => 'write',
			'affected_rows' => (int)$affected,
			'insert_id'     => $insertId,
		];
	} catch (\Throwable $e) {
		error_log('MODULO-DISTRIBUIDO: local database execution failed');
		return ['status' => 'error', 'code' => 'distributed-db-failed'];
	}
}

/**
 * Guard básico contra múltiplas instruções empilhadas.
 *
 * O gestor monta uma única instrução por chamada; um ';' seguido de mais SQL
 * (fora de literais) é sinal de tentativa de empilhamento e deve ser rejeitado.
 *
 * @param string $sql Instrução SQL.
 *
 * @return bool true se aparenta ser uma instrução única e segura.
 */
function modulo_distribuido_sql_segura($sql) {
	if (strpos((string)$sql, "\0") !== false) return false;
	$sql = trim((string)$sql);
	if ($sql === '' || strpos($sql, "\0") !== false) return false;
	// REQ-337: 4 MB per statement; larger content belongs to file storage, not to a SQL column.
	if (strlen($sql) > MODULO_DISTRIBUIDO_SQL_MAX_BYTES) {
		error_log('MODULO-DISTRIBUIDO: SQL rejected, ' . strlen($sql) . ' bytes above ' . MODULO_DISTRIBUIDO_SQL_MAX_BYTES);
		return false;
	}
	$normalizado = '';
	$tamanho = strlen($sql);
	for ($i = 0; $i < $tamanho; $i++) {
		$c = $sql[$i];
		if ($c === "'" || $c === '"' || $c === '`') {
			$aspas = $c;
			$fechado = false;
			// REQ-337: jumps straight to the next quote or backslash; a large literal stays linear and fast.
			$parada = $aspas === '`' ? '`' : $aspas . '\\';
			for ($i++; $i < $tamanho; $i++) {
				$i += strcspn($sql, $parada, $i);
				if ($i >= $tamanho) break;
				if ($sql[$i] === '\\') { $i++; continue; }
				if (($sql[$i + 1] ?? '') === $aspas) { $i++; continue; }
				$fechado = true;
				break;
			}
			if (!$fechado) return false;
			$normalizado .= ' literal ';
			continue;
		}
		// Reject comments, including executable MySQL comments, instead of stripping them.
		if ($c === '#' || substr($sql, $i, 2) === '--' || substr($sql, $i, 2) === '/*') return false;
		if ($c === ';') {
			if (trim(substr($sql, $i + 1)) !== '') return false;
			break;
		}
		$normalizado .= $c;
	}
	// Native CRUD helpers inspect column metadata; no other SHOW form is allowed.
	if (preg_match('/^SHOW\s+COLUMNS\s+FROM\s+(?:`[a-zA-Z_][a-zA-Z0-9_]*`|[a-zA-Z_][a-zA-Z0-9_]*)\s*;?$/iD', $sql)) return true;
	if (!preg_match('/^\s*(SELECT|INSERT|UPDATE|DELETE)\b/i', $normalizado)) return false;
	// A signed CRUD channel must not expose files, server variables or other schemas.
	return !preg_match('/\b(INTO\s+(OUTFILE|DUMPFILE)|LOAD_FILE|SLEEP|BENCHMARK|INFORMATION_SCHEMA|MYSQL|PERFORMANCE_SCHEMA|SYS)\b|@@/i', $normalizado);
}

// =========================== Roteamento da API distribuída

/**
 * Faz o parse da rota da API distribuída: api/v1/modulo-distribuido/{slug}/{acao}.
 *
 * Recebe o array de segmentos do caminho (equivalente a $_GESTOR['caminho']) e localiza
 * o marcador 'modulo-distribuido', retornando o slug e a ação subsequentes.
 *
 * @param array $caminho Segmentos do caminho da URL.
 *
 * @return array|null ['slug' => ..., 'acao' => ..., 'resto' => [...]] ou null se não casar.
 */
function modulo_distribuido_parse_rota(array $caminho) {
	$idx = null;
	foreach ($caminho as $i => $seg) {
		if ($seg === 'modulo-distribuido') {
			$idx = $i;
			break;
		}
	}
	if ($idx === null) {
		return null;
	}

	$slug = isset($caminho[$idx + 1]) ? $caminho[$idx + 1] : null;
	if ($slug === null || $slug === '') {
		return null;
	}
	$slug = preg_replace('/[^a-z0-9\-_]/', '', strtolower($slug));
	if ($slug === '') {
		return null;
	}

	$acao = isset($caminho[$idx + 2]) ? $caminho[$idx + 2] : 'db';
	$acao = preg_replace('/[^a-z0-9\-_]/', '', strtolower($acao));
	if ($acao === '') {
		$acao = 'db';
	}

	$resto = array_slice($caminho, $idx + 3);

	return ['slug' => $slug, 'acao' => $acao, 'resto' => array_values($resto)];
}

// =========================== Fluxo de renderização (login / sem-permissão / iframe)
//
// PRINCÍPIO DE SEGURANÇA (autoridade central):
// As permissões são SEMPRE definidas e avaliadas no CENTRAL e apenas ACATADAS no
// distribuído. O ambiente distribuído nunca decide localmente se libera funcionalidades:
// ele consulta o middleware central e obedece à resposta. Toda ambiguidade/falha resolve
// para o estado mais restritivo ('login'), de modo que adulterar a biblioteca distribuída
// não concede acesso a dados do núcleo distribuído (fail-closed).

/**
 * Decide o estado de renderização do módulo distribuído a partir da validade do token.
 *
 * Considera apenas a autenticação (identidade). Para a decisão completa que inclui
 * o middleware de permissão por módulo, use modulo_distribuido_estado_renderizacao().
 *
 * @param bool $token_ativo Resultado de autenticacao_distribuido_token_ativo().
 *
 * @return string 'iframe' ou 'login'.
 */
function modulo_distribuido_estado_por_token_ativo(bool $token_ativo): string {
	return $token_ativo ? 'iframe' : 'login';
}

/**
 * Decide o estado de renderização considerando autenticação E permissão por módulo.
 *
 * Regras (req-005 + middleware de permissão):
 *  - token inválido/ausente  => 'login'          (tela de login/ativação);
 *  - autenticado sem permissão => 'sem-permissao' (página de falta de permissão);
 *  - autenticado e autorizado  => 'iframe'         (Iframe administrativo do central).
 *
 * Função pura para ser testável sem banco/OAuth/HTTP.
 *
 * @param bool $token_ativo   Usuário autenticado (token válido).
 * @param bool $tem_permissao Usuário autorizado ao módulo alvo.
 *
 * @return string 'login' | 'sem-permissao' | 'iframe'.
 */
function modulo_distribuido_estado_renderizacao(bool $token_ativo, bool $tem_permissao): string {
	if (!$token_ativo) {
		return 'login';
	}
	if (!$tem_permissao) {
		return 'sem-permissao';
	}
	return 'iframe';
}

/**
 * Traduz o 'estado' devolvido pelo middleware central (endpoint 'permissao') no estado
 * de renderização do ambiente distribuído.
 *
 * @param string $estado_central 'nao-autenticado' | 'sem-permissao' | 'permitido'.
 *
 * @return string 'login' | 'sem-permissao' | 'iframe'.
 */
function modulo_distribuido_estado_por_permissao_central($estado_central): string {
	switch ($estado_central) {
		case 'permitido':
			return 'iframe';
		case 'sem-permissao':
			return 'sem-permissao';
		default:
			return 'login';
	}
}

/**
 * Middleware de permissão (lado distribuído): consulta o central e devolve o estado.
 *
 * Faz uma chamada máquina-a-máquina (assinada por HMAC) ao endpoint central 'permissao',
 * enviando o token do usuário, e mapeia a resposta para o estado de renderização. Deve
 * ser aplicado a CADA requisição de qualquer módulo distribuído (comportamento de middleware).
 *
 * @param array       $config Config do canal (endpoint, slug, secret, transporte).
 * @param string      $token  Access token do usuário (obtido no signin).
 * @param string|null $slug   Slug do módulo alvo (default: $config['slug']).
 *
 * @return array ['estado' => 'login'|'sem-permissao'|'iframe', 'resposta' => array].
 */
function modulo_distribuido_middleware_permissao(array $config, $token, $slug = null) {
	$slug = $slug ?? ($config['slug'] ?? null);

	$payload = [
		'versao'    => 1,
		'token'     => (string)$token,
		'app_id'    => modulo_distribuido_config_get('modulo-distribuido.app-id', ''),
		'modulo'    => $slug,
		'timestamp' => time(),
		'nonce'     => bin2hex(random_bytes(8)),
	];

	$cfg = array_merge($config, ['acao' => 'permissao']);
	$resposta = modulo_distribuido_enviar($payload, $cfg);

	// api_response_success embrulha os dados em {status:'success', data:{estado:...}}.
	$estado_central = $resposta['data']['estado']
		?? $resposta['estado']
		?? 'nao-autenticado';

	return [
		'estado'   => modulo_distribuido_estado_por_permissao_central($estado_central),
		'resposta' => $resposta,
	];
}

/**
 * Guardião de módulo distribuído — fachada obrigatória de controle de acesso.
 *
 * Ponto ÚNICO que todo módulo distribuído invoca ANTES de liberar suas funcionalidades
 * na tela. Encapsula os controles gerais em uma só chamada:
 *   1) resolve o token do usuário;
 *   2) consulta o central (autenticação + permissão por módulo) via middleware HMAC;
 *   3) devolve o estado de renderização e, quando autorizado, a URL do Iframe do central.
 *
 * O módulo distribuído deve apenas ramificar pelo 'estado' retornado:
 *   - 'login'         => renderizar a tela de login/ativação;
 *   - 'sem-permissao' => renderizar a página de falta de permissão (instruções/suporte);
 *   - 'iframe'        => embutir o Iframe administrativo do central ('iframe_url').
 *
 * @param array $config Config do canal (endpoint, slug, secret, transporte, central-url).
 * @param array $opcoes 'token', 'central-url', 'opcao', 'params-iframe', 'slug'.
 *
 * @return array {
 *   estado: 'login'|'sem-permissao'|'iframe',
 *   token: string,
 *   iframe_url: string|null,
 *   resposta: array
 * }
 */
function modulo_distribuido_guardiao(array $config, array $opcoes = []) {
	$token = isset($opcoes['token']) ? (string)$opcoes['token'] : '';
	$slug  = $config['slug'] ?? ($opcoes['slug'] ?? null);

	$mw = modulo_distribuido_middleware_permissao($config, $token, $slug);
	$estado = $mw['estado'];

	$iframe_url = null;
	if ($estado === 'iframe') {
		$central_url = $opcoes['central-url']
			?? ($config['central-url'] ?? ($config['endpoint'] ?? ''));
		$iframe_url = modulo_distribuido_montar_url_iframe($central_url, $slug, [
			'opcao'  => $opcoes['opcao'] ?? null,
			'token'  => $token,
			'params' => $opcoes['params-iframe'] ?? [],
		]);
	}

	return [
		'estado'     => $estado,
		'token'      => $token,
		'iframe_url' => $iframe_url,
		'resposta'   => $mw['resposta'],
	];
}

// =========================== Middleware central (autoridade de permissão)

/**
 * Middleware central — avalia autenticação e permissão como AUTORIDADE do sistema.
 *
 * É a contraparte central do guardião distribuído: o distribuído apenas consulta e acata;
 * QUEM DECIDE é esta função, executada no central (onde vivem as tabelas de perfil/permissão).
 * O handler HTTP api_module_central_permissao() apenas valida o HMAC do canal e delega aqui.
 *
 * A resolução do usuário (a partir do token) e a verificação de permissão são injetáveis
 * (para testes), com defaults que usam a infraestrutura real (oauth2_validar_token e
 * autenticacao_distribuido_verificar_permissao_modulo). Falhas resolvem para o estado mais
 * restritivo ('nao-autenticado'), mantendo o comportamento fail-closed.
 *
 * @param string $token  Access token do usuário.
 * @param string $slug   Slug do módulo alvo.
 * @param array  $opcoes 'resolver_usuario' (callable(token):?int), 'verificar_permissao' (callable(id,slug):bool).
 *
 * @return array ['estado' => 'nao-autenticado'|'sem-permissao'|'permitido', 'id_usuarios' => int|null, 'modulo' => string].
 */
function modulo_distribuido_middleware_central($token, $slug, array $opcoes = []) {
	$resolver_usuario = $opcoes['resolver_usuario'] ?? function ($tk) {
		if (!function_exists('oauth2_validar_token')) {
			return null;
		}
		$dados = ((string)$tk !== '') ? oauth2_validar_token(['token' => (string)$tk]) : false;
		if (!is_array($dados) || empty($dados) || ($dados['scope'] ?? '') !== 'distributed') {
			return null;
		}
		return $dados['sub'] ?? ($dados['id_usuarios'] ?? null);
	};

	$verificar_permissao = $opcoes['verificar_permissao'] ?? function ($id, $mod) {
		return function_exists('autenticacao_distribuido_verificar_permissao_modulo')
			&& autenticacao_distribuido_verificar_permissao_modulo($id, $mod);
	};

	$id_usuarios = $resolver_usuario((string)$token);
	if (!$id_usuarios) {
		return ['estado' => 'nao-autenticado', 'id_usuarios' => null, 'modulo' => (string)$slug];
	}

	$permitido = (bool)$verificar_permissao((int)$id_usuarios, (string)$slug);

	return [
		'estado'      => $permitido ? 'permitido' : 'sem-permissao',
		'id_usuarios' => (int)$id_usuarios,
		'modulo'      => (string)$slug,
	];
}

/**
 * Monta a URL administrativa do módulo no central para renderização em Iframe.
 *
 * @param string $endpoint_central URL base do central (ex.: https://conn2flow.com/).
 * @param string $slug             Slug do módulo (central) a ser embutido.
 * @param array  $opcoes           'modulo' (override do slug na URL), 'opcao', 'token', 'params' (extra).
 *
 * @return string URL absoluta para o src do Iframe.
 */
function modulo_distribuido_montar_url_iframe($endpoint_central, $slug, array $opcoes = []) {
	$base = rtrim((string)$endpoint_central, '/');
	$modulo = !empty($opcoes['modulo']) ? (string)$opcoes['modulo'] : (string)$slug;

	$params = ['embed' => 1];
	if (!empty($opcoes['opcao'])) {
		$params['opcao'] = $opcoes['opcao'];
	}
	// OAuth credentials are exchanged server-to-server; never put them in iframe URLs.
	if (!empty($opcoes['params']) && is_array($opcoes['params'])) {
		$params = array_merge($params, $opcoes['params']);
	}
	unset($params['token'], $params['access_token'], $params['refresh_token']);

	$query = http_build_query($params);
	return $base . '/' . rawurlencode($modulo) . '/' . ($query !== '' ? '?' . $query : '');
}

// =========================== Flag de contexto (banco)

/**
 * Ativa o modo distribuído do banco para as próximas operações.
 *
 * Enquanto ativo, banco_query() delega a execução para a instalação distribuída
 * configurada. Deve envolver apenas as operações de DADOS do módulo distribuído;
 * as demais operações do request (autenticação, variáveis, etc.) continuam locais.
 *
 * @param array $config Configuração do canal (endpoint, slug, secret, token, ...).
 *
 * @return void
 */
function banco_distribuido_iniciar(array $config) {
	global $_BANCO;
	// REQ-370: o memo de leituras vale só dentro de um contexto (um alvo); trocar o contexto o esquece.
	banco_distribuido_memo_limpar();
	// Processo longo (CLI, worker) atende vários contextos: contador e lote recusado valem por contexto.
	if (PHP_SAPI === 'cli') {
		banco_distribuido_stats_zerar();
		unset($_BANCO['distribuido-lote-indisponivel']);
	}
	$_BANCO['distribuido'] = $config;
}

/**
 * Desativa o modo distribuído do banco, retornando às operações locais.
 *
 * @return void
 */
function banco_distribuido_finalizar() {
	global $_BANCO;
	if (!empty($_BANCO['distribuido'])) banco_distribuido_stats_publicar($_BANCO['distribuido']['slug'] ?? '');
	banco_distribuido_memo_limpar();
	unset($_BANCO['distribuido']);
}

// =========================== REQ-370: memo de leituras, lote e contador do canal

/** Leituras por POST em banco_distribuido_lote() (o cliente recusa acima disso). */
const MODULO_DISTRIBUIDO_LOTE_MAX = 50;
/** Teto do memo por contexto: entradas e linhas por entrada (respostas grandes não ficam na memória). */
const MODULO_DISTRIBUIDO_MEMO_MAX_ENTRADAS = 256;
const MODULO_DISTRIBUIDO_MEMO_MAX_LINHAS = 2000;

/**
 * Contador da requisição: POSTs reais, consultas que saíram, acertos de cache (memo + colunas) e tempo de rede.
 *
 * @return array{posts:int,queries:int,cache_hits:int,ms:float}
 */
function banco_distribuido_stats(): array {
	global $_BANCO;
	$stats = $_BANCO['distribuido-stats'] ?? [];
	return [
		'posts' => (int)($stats['posts'] ?? 0),
		'queries' => (int)($stats['queries'] ?? 0),
		'cache_hits' => (int)($stats['cache_hits'] ?? 0),
		'ms' => (float)($stats['ms'] ?? 0),
	];
}

function banco_distribuido_stats_somar(string $chave, $valor): void {
	global $_BANCO;
	$_BANCO['distribuido-stats'][$chave] = ($_BANCO['distribuido-stats'][$chave] ?? 0) + $valor;
	// Módulo que responde com exit (AJAX, redirecionamento) não chega ao finally de gestor.php: o cabeçalho sai
	// junto com os demais e o aviso de N+1 no encerramento, uma vez por requisição web.
	static $registrado = false;
	if (!$registrado && PHP_SAPI !== 'cli') {
		$registrado = true;
		if (banco_distribuido_stats_expor()) {
			header_register_callback(static function () {
				$s = banco_distribuido_stats();
				if ($s['posts'] > 0 || $s['cache_hits'] > 0) header('X-C2F-Dist-Db-Stats: ' . banco_distribuido_stats_texto(), true);
			});
		}
		register_shutdown_function(static function () {
			global $_BANCO;
			banco_distribuido_stats_publicar((string)($_BANCO['distribuido']['slug'] ?? ''));
		});
	}
}

function banco_distribuido_stats_zerar(): void {
	global $_BANCO;
	unset($_BANCO['distribuido-stats'], $_BANCO['distribuido-stats-alertado']);
}

/**
 * O cabeçalho X-C2F-Dist-Db-Stats só sai em ambiente de desenvolvimento (APP_ENV local/dev/testing ou
 * DEVELOPMENT_ENV=true) ou com `modulo-distribuido.debug-stats` ligado. Leva só contagens e tempo.
 */
function banco_distribuido_stats_expor(): bool {
	global $_CONFIG;
	if (!empty($_CONFIG['modulo-distribuido']['debug-stats'])) return true;
	// Interruptor explícito no .env (Lab em modo produção, medição de N+1) sem trocar o APP_ENV.
	if (filter_var($_ENV['DISTRIBUIDO_DB_STATS'] ?? false, FILTER_VALIDATE_BOOLEAN)) return true;
	$ambiente = strtolower(trim((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: '')));
	if (in_array($ambiente, ['local', 'dev', 'development', 'desenvolvimento', 'testing', 'test'], true)) return true;
	return $ambiente === '' && filter_var($_ENV['DEVELOPMENT_ENV'] ?? false, FILTER_VALIDATE_BOOLEAN);
}

function banco_distribuido_stats_texto(): string {
	$s = banco_distribuido_stats();
	return 'posts=' . $s['posts'] . '; queries=' . $s['queries'] . '; cache_hits=' . $s['cache_hits'] . '; ms=' . (int)round($s['ms']);
}

/**
 * Publica o contador ao fim do contexto: cabeçalho em desenvolvimento e aviso no log quando a tela passa
 * do limite de POSTs (`DISTRIBUIDO_DB_ALERTA_POSTS`, padrão 20) — sinal de N+1 voltando.
 */
function banco_distribuido_stats_publicar(string $slug = ''): void {
	global $_BANCO;
	$s = banco_distribuido_stats();
	if ($s['posts'] === 0 && $s['cache_hits'] === 0) return;
	if (banco_distribuido_stats_expor() && !headers_sent()) {
		header('X-C2F-Dist-Db-Stats: ' . banco_distribuido_stats_texto(), true);
	}
	$limite = (int)($_ENV['DISTRIBUIDO_DB_ALERTA_POSTS'] ?? 20);
	if ($limite > 0 && $s['posts'] > $limite && empty($_BANCO['distribuido-stats-alertado'])) {
		$_BANCO['distribuido-stats-alertado'] = true;
		error_log('MODULO-DISTRIBUIDO: ' . $s['posts'] . ' POSTs to the distributed channel in one request (module '
			. preg_replace('/[^a-z0-9_-]/i', '', $slug) . ', limit ' . $limite . '); possible N+1');
	}
}

/** Alvo do contexto: o mesmo SQL em dois sites distribuídos nunca compartilha resultado. */
function banco_distribuido_alvo(array $config): string {
	return ($config['endpoint'] ?? '') . '|' . ($config['slug'] ?? '') . '|' . ($config['peer'] ?? '');
}

function banco_distribuido_memo_limpar(): void {
	global $_BANCO;
	unset($_BANCO['distribuido-memo']);
}

/**
 * Só leitura determinística entra no memo: SELECT/SHOW COLUMNS sem trava nem função de tempo, sorte,
 * sessão ou contagem. Na dúvida (a palavra aparece até num literal), não guarda.
 */
function banco_distribuido_memoizavel($sql): bool {
	if (modulo_distribuido_detectar_operacao($sql) !== 'select') return false;
	return !preg_match('/\b(FOR\s+UPDATE|FOR\s+SHARE|LOCK\s+IN\s+SHARE\s+MODE|NOW|SYSDATE|CURDATE|CURTIME|CURRENT_DATE|CURRENT_TIME|CURRENT_TIMESTAMP|UTC_DATE|UTC_TIME|UTC_TIMESTAMP|UNIX_TIMESTAMP|LOCALTIME|LOCALTIMESTAMP|RAND|UUID|UUID_SHORT|LAST_INSERT_ID|FOUND_ROWS|ROW_COUNT|CONNECTION_ID|GET_LOCK|IS_FREE_LOCK|IS_USED_LOCK|RELEASE_LOCK|SQL_CALC_FOUND_ROWS|SQL_NO_CACHE|NEXTVAL|LASTVAL)\b/i', (string)$sql);
}

function banco_distribuido_memo_chave(array $config, $sql): string {
	return banco_distribuido_alvo($config) . '#' . hash('sha256', (string)$sql);
}

/** Resultado guardado como objeto novo (cursor no início), ou null. */
function banco_distribuido_memo_ler(array $config, $sql): ?BancoResultadoRemoto {
	global $_BANCO;
	$entrada = $_BANCO['distribuido-memo'][banco_distribuido_memo_chave($config, $sql)] ?? null;
	if (!is_array($entrada)) return null;
	banco_distribuido_stats_somar('cache_hits', 1);
	return new BancoResultadoRemoto($entrada[0], $entrada[1]);
}

function banco_distribuido_memo_gravar(array $config, $sql, BancoResultadoRemoto $resultado): void {
	global $_BANCO;
	if (count($resultado->rows) > MODULO_DISTRIBUIDO_MEMO_MAX_LINHAS) return;
	if (count($_BANCO['distribuido-memo'] ?? []) >= MODULO_DISTRIBUIDO_MEMO_MAX_ENTRADAS) return;
	$_BANCO['distribuido-memo'][banco_distribuido_memo_chave($config, $sql)] = [$resultado->fields, $resultado->rows];
}

/**
 * Indica se o modo distribuído do banco está ativo no contexto atual.
 *
 * @return bool
 */
function banco_distribuido_ativo(): bool {
	global $_BANCO;
	return !empty($_BANCO['distribuido']) && is_array($_BANCO['distribuido']);
}

/**
 * Executa uma query no modo distribuído: empacota, envia e converte a resposta.
 *
 * Chamada por banco_query() quando o modo distribuído está ativo. Mantém a mesma
 * semântica de retorno de banco_query(): resultado (remoto) para SELECT, true para
 * escrita bem-sucedida, false em erro.
 *
 * @param string $sql Instrução SQL montada pelas funções de banco.php.
 *
 * @return BancoResultadoRemoto|bool
 */
function banco_distribuido_query($sql) {
	global $_BANCO, $_GESTOR;

	$config = isset($_BANCO['distribuido']) && is_array($_BANCO['distribuido']) ? $_BANCO['distribuido'] : [];

	// req-216: read-only panel (account suspended): nothing but reads leaves for the customer's site,
	// whatever the screen tries.
	if (!empty($config['somente-leitura']) && !modulo_distribuido_operacao_leitura(modulo_distribuido_detectar_operacao($sql))) {
		error_log('MODULO-DISTRIBUIDO: write refused, read-only panel');
		return false;
	}

	// REQ-370: leitura repetida no mesmo contexto volta do memo (0 rede); qualquer escrita o esquece antes
	// de sair, para que a leitura seguinte já enxergue o que foi gravado.
	$memoizavel = banco_distribuido_memoizavel($sql);
	if ($memoizavel) {
		$memo = banco_distribuido_memo_ler($config, $sql);
		if ($memo !== null) return $memo;
	} elseif (modulo_distribuido_detectar_operacao($sql) !== 'select') {
		banco_distribuido_memo_limpar();
	}

	$payload = modulo_distribuido_montar_payload($sql, [
		'modulo'    => $config['slug'] ?? ($_GESTOR['modulo-id'] ?? null),
		'linguagem' => $_GESTOR['linguagem-codigo'] ?? null,
	]);

	banco_distribuido_stats_somar('queries', 1);
	$resposta = modulo_distribuido_enviar($payload, $config);

	$resultado = modulo_distribuido_resposta_para_resultado($resposta);
	if ($memoizavel && $resultado instanceof BancoResultadoRemoto) banco_distribuido_memo_gravar($config, $sql, $resultado);
	return $resultado;
}

/**
 * REQ-370: executa várias LEITURAS de uma vez — um único POST ao site distribuído em vez de um por consulta.
 *
 * Contrato igual ao de banco_query() para cada item, na mesma ordem: BancoResultadoRemoto (ou o resultado
 * do driver local) em sucesso, false em erro. Com `$assoc`, cada item vira a lista de linhas associativas
 * (array vazio quando não há linhas; false em erro).
 *
 * - Fora do modo distribuído (Central direto), cada consulta roda em banco_query(): o módulo usa o mesmo
 *   código nos dois modos.
 * - Havendo qualquer escrita na lista, tudo roda em sequência por banco_query() (a ordem importa).
 * - Cada consulta passa pelas travas de banco_query_destino() (REQ-337); só as de destino remoto vão no lote.
 * - Memo: as já lidas no contexto não saem; as lidas no lote ficam para as próximas.
 * - Site do cliente sem suporte a `queries[]` (Core anterior): a recusa desliga o lote para o alvo nesta
 *   requisição e as consultas seguem uma a uma, como antes.
 *
 * @param string[] $queries Instruções SELECT/SHOW COLUMNS.
 * @param bool     $assoc   Devolver linhas associativas em vez de objetos de resultado.
 *
 * @return array Resultados indexados como `$queries` (lista).
 */
function banco_distribuido_lote(array $queries, bool $assoc = false): array {
	global $_BANCO;

	$queries = array_values(array_map('strval', $queries));
	$resultados = [];
	$somenteLeitura = true;
	foreach ($queries as $sql) {
		if (modulo_distribuido_detectar_operacao($sql) !== 'select') { $somenteLeitura = false; break; }
	}

	if (!banco_distribuido_ativo() || !$somenteLeitura) {
		foreach ($queries as $i => $sql) $resultados[$i] = banco_query($sql);
		return $assoc ? banco_distribuido_lote_assoc($resultados) : $resultados;
	}

	$config = $_BANCO['distribuido'];
	$alvo = banco_distribuido_alvo($config);
	$pendentes = []; // sql => [índices]
	$remoto = false;
	foreach ($queries as $i => $sql) {
		$resultados[$i] = false;
		if (banco_query_destino($sql) !== 'remota' || !banco_distribuido_memoizavel($sql)) {
			$resultados[$i] = banco_query($sql);
			continue;
		}
		$remoto = true;
		$memo = banco_distribuido_memo_ler($config, $sql);
		if ($memo !== null) { $resultados[$i] = $memo; continue; }
		$pendentes[$sql][] = $i;
	}

	if (count($pendentes) > 1 && empty($_BANCO['distribuido-lote-indisponivel'][$alvo])) {
		foreach (array_chunk(array_keys($pendentes), MODULO_DISTRIBUIDO_LOTE_MAX) as $bloco) {
			$antigo = false;
			$lidos = banco_distribuido_lote_enviar($bloco, $config, $antigo);
			if ($lidos === null) {
				// Só o site com Core anterior (400: payload sem `sql`) desliga o lote na requisição; recusa ou
				// falha momentânea cai para consultas avulsas apenas neste bloco.
				if ($antigo) {
					$_BANCO['distribuido-lote-indisponivel'][$alvo] = true;
					break;
				}
				continue;
			}
			foreach ($bloco as $j => $sql) {
				$lido = $lidos[$j];
				foreach ($pendentes[$sql] as $i) {
					$resultados[$i] = $lido instanceof BancoResultadoRemoto ? new BancoResultadoRemoto($lido->fields, $lido->rows) : false;
				}
				unset($pendentes[$sql]);
			}
		}
	}
	// Uma só pendente, ou lote indisponível: o caminho de sempre (que também guarda no memo).
	foreach ($pendentes as $sql => $indices) {
		$primeiro = banco_query($sql);
		foreach ($indices as $i) {
			$resultados[$i] = $primeiro instanceof BancoResultadoRemoto ? new BancoResultadoRemoto($primeiro->fields, $primeiro->rows) : $primeiro;
		}
	}
	// Só marca o canal quando algum item foi ao site; senão banco_last_id() leria o contador remoto antigo.
	if ($remoto) $_BANCO['distribuido-ultima-query'] = true;
	ksort($resultados);
	return $assoc ? banco_distribuido_lote_assoc($resultados) : $resultados;
}

/**
 * Envia um bloco de leituras num único POST (`queries[]`). Devolve a lista na ordem do bloco
 * (BancoResultadoRemoto ou false por item), ou null quando o site não atendeu o lote.
 */
function banco_distribuido_lote_enviar(array $bloco, array $config, &$antigo = false): ?array {
	global $_GESTOR;
	$payload = [
		'versao'    => 2,
		'operacao'  => 'lote',
		'queries'   => array_values($bloco),
		'modulo'    => $config['slug'] ?? ($_GESTOR['modulo-id'] ?? null),
		'linguagem' => $_GESTOR['linguagem-codigo'] ?? null,
		'timestamp' => time(),
		'nonce'     => bin2hex(random_bytes(8)),
	];
	banco_distribuido_stats_somar('queries', count($bloco));
	$resposta = modulo_distribuido_enviar($payload, $config);
	$itens = $resposta['results'] ?? null;
	if (($resposta['status'] ?? '') !== 'ok' || ($resposta['tipo'] ?? '') !== 'lote' || !is_array($itens) || count($itens) !== count($bloco)) {
		// Core anterior responde 400 ("Payload distribuído inválido."): http_post devolve false e o status fica no global.
		$http = (int)($GLOBALS['_MODULO_DISTRIBUIDO_HTTP_STATUS'] ?? 0);
		$antigo = $http === 400 || ($resposta['message'] ?? '') === 'Payload distribuído inválido.';
		error_log('MODULO-DISTRIBUIDO: batch not served (HTTP ' . $http . ($antigo ? ', previous Core' : '') . ', '
			. preg_replace('/[^a-z0-9 _.-]/i', '', substr((string)($resposta['message'] ?? $resposta['code'] ?? ''), 0, 60))
			. '); falling back to single queries');
		return null;
	}
	$saida = [];
	foreach (array_values($bloco) as $j => $sql) {
		$item = $itens[$j] ?? null;
		$resultado = is_array($item) && ($item['tipo'] ?? '') === 'select' ? modulo_distribuido_resposta_para_resultado($item) : false;
		if ($resultado === false && is_array($item) && isset($item['message'])) error_log('MODULO-DISTRIBUIDO: batch item failed');
		if ($resultado instanceof BancoResultadoRemoto) banco_distribuido_memo_gravar($config, $sql, $resultado);
		$saida[$j] = $resultado instanceof BancoResultadoRemoto ? $resultado : false;
	}
	return $saida;
}

/**
 * REQ-370 (lado do site do cliente): confere um lote `queries[]` antes de qualquer execução.
 *
 * Fail-closed para o lote inteiro: lista de 1 a MODULO_DISTRIBUIDO_LOTE_MAX textos, módulo contratado,
 * só SELECT/SHOW COLUMNS e só tabelas locais dos módulos (a mesma trava da consulta avulsa, REQ-337).
 *
 * @return string|null null = pode executar; 'invalid' = formato; 'denied' = módulo, operação ou tabela.
 */
function modulo_distribuido_lote_validar($slug, $queries, array $modulos, array $tabelas): ?string {
	if (!is_array($queries) || !$queries || !array_is_list($queries) || count($queries) > MODULO_DISTRIBUIDO_LOTE_MAX) return 'invalid';
	foreach ($queries as $sql) if (!is_string($sql)) return 'invalid';
	if (!in_array($slug, $modulos, true)) return 'denied';
	foreach ($queries as $sql) {
		if (modulo_distribuido_detectar_operacao($sql) !== 'select' || !modulo_distribuido_sql_autorizada($sql, $tabelas)) return 'denied';
	}
	return null;
}

/** Converte resultados em listas de linhas associativas (false continua false). */
function banco_distribuido_lote_assoc(array $resultados): array {
	$saida = [];
	foreach ($resultados as $i => $resultado) {
		if ($resultado === false || $resultado === null || $resultado === true) { $saida[$i] = $resultado === true ? [] : false; continue; }
		$linhas = [];
		while (($linha = banco_fetch_assoc($resultado))) $linhas[] = $linha;
		$saida[$i] = $linhas;
	}
	return $saida;
}

// =========================== Resolução de configuração e orquestração de módulo
//
// Estas funções concentram os controles GERAIS que antes se repetiam em cada módulo
// distribuído. Um módulo deve conter apenas o que é específico dele (sua tabela/CRUD);
// a resolução de canal, o wrapper de persistência, o token de sessão, o controle de
// acesso (guardião) e a renderização por estado ficam AQUI, na biblioteca obrigatória.

/**
 * Lê um valor de $_CONFIG por caminho em dot-notation (ex.: 'modulo-distribuido.secret').
 *
 * @param string $path    Caminho em dot-notation.
 * @param mixed  $default Valor padrão quando o caminho não existe.
 *
 * @return mixed
 */
function modulo_distribuido_config_get($path, $default = null) {
	global $_CONFIG;

	if (!is_string($path) || $path === '') {
		return $default;
	}
	$atual = $_CONFIG;
	foreach (explode('.', $path) as $parte) {
		if (is_array($atual) && array_key_exists($parte, $atual)) {
			$atual = $atual[$parte];
		} else {
			return $default;
		}
	}
	return $atual;
}

/**
 * Resolve a config do canal para um MÓDULO CENTRAL (que delega banco ao distribuído).
 *
 * Fontes (com override): manifesto `distributed` (target-slug, endpoint-config, secret-config)
 * → $_CONFIG (`modulo-distribuido.endpoints.<slug>` / `.endpoint`, `.secrets.<slug>` / `.secret`)
 * → variáveis de ambiente. Pronta para banco_distribuido_iniciar().
 *
 * @param array $modulo_config Manifesto do módulo central.
 * @param array $overrides     endpoint, secret, slug, token, timeout, transporte.
 *
 * @return array
 */
function modulo_distribuido_canal_central(array $modulo_config, array $overrides = []) {
	$dist = $modulo_config['distributed'] ?? [];
	$slug = $overrides['slug'] ?? ($dist['target-slug'] ?? null);

	$endpoint = $overrides['endpoint']
		?? (isset($dist['endpoint-config']) ? modulo_distribuido_config_get($dist['endpoint-config']) : null)
		?? ($slug ? modulo_distribuido_config_get('modulo-distribuido.endpoints.' . $slug) : null)
		?? modulo_distribuido_config_get('modulo-distribuido.endpoint');

	$secret = $overrides['secret']
		?? (isset($dist['secret-config']) ? modulo_distribuido_config_get($dist['secret-config']) : null)
		?? ($slug ? modulo_distribuido_config_get('modulo-distribuido.secrets.' . $slug) : null)
		?? modulo_distribuido_config_get('modulo-distribuido.secret')
		?? '';

	$config = [
		'slug'     => $slug,
		'endpoint' => $endpoint ? rtrim((string)$endpoint, '/') : '',
		'secret'   => (string)$secret,
		'acao'     => 'db',
	];
	if (!empty($overrides['token']))   { $config['token'] = (string)$overrides['token']; }
	if (!empty($overrides['timeout'])) { $config['timeout'] = (int)$overrides['timeout']; }
	if (isset($overrides['transporte']) && is_callable($overrides['transporte'])) {
		$config['transporte'] = $overrides['transporte'];
	}
	return $config;
}

/**
 * Resolve a config do canal para um MÓDULO DISTRIBUÍDO (que consulta o central).
 *
 * Fontes (com override): manifesto `distributed.central-slug` → $_CONFIG
 * (`modulo-distribuido.central-url`, `.secret`) → variáveis de ambiente.
 *
 * @param array $modulo_config Manifesto do módulo distribuído.
 * @param array $overrides     central-url, secret, slug, transporte.
 *
 * @return array Inclui 'endpoint' (central-url/_api) e 'central-url'.
 */
function modulo_distribuido_canal_distribuido(array $modulo_config, array $overrides = []) {
	$dist = $modulo_config['distributed'] ?? [];
	$slug = $overrides['slug'] ?? ($dist['central-slug'] ?? null);

	$central_url = $overrides['central-url']
		?? modulo_distribuido_config_get('modulo-distribuido.central-url')
		?? 'https://conn2flow.com/';

	$secret = $overrides['secret']
		?? ($slug ? modulo_distribuido_config_get('modulo-distribuido.secrets.' . $slug) : null)
		?? modulo_distribuido_config_get('modulo-distribuido.secret')
		?? '';

	$config = [
		'slug'        => $slug,
		'central-url' => (string)$central_url,
		'endpoint'    => rtrim((string)$central_url, '/') . '/_api',
		'secret'      => (string)$secret,
		// req-217: para o Central, este site é a instalação `app-id`; para cá, o outro lado é o Central.
		'peer'        => 'central',
	];
	if (isset($overrides['transporte']) && is_callable($overrides['transporte'])) {
		$config['transporte'] = $overrides['transporte'];
	}
	return $config;
}

/**
 * Executa uma operação de dados dentro do canal distribuído, garantindo o fechamento.
 *
 * @param callable $operacao Função com as chamadas de banco (delegadas ao distribuído).
 * @param array    $config   Config do canal (de modulo_distribuido_canal_central()).
 *
 * @return mixed Retorno de $operacao.
 */
function modulo_distribuido_com_canal(callable $operacao, array $config) {
	banco_distribuido_iniciar($config);
	try {
		return $operacao();
	} finally {
		banco_distribuido_finalizar();
	}
}

/**
 * Lê o token de acesso ao central guardado para esta instalação.
 *
 * REQ-336: a conexão pertence à instalação, não à sessão do usuário local. O bundle fica cifrado no
 * banco do cliente e sobrevive a logout, troca de usuário, troca de navegador e expiração da sessão.
 *
 * @param string $chave Chave lógica do token (compatível com a sessão antiga).
 *
 * @return string Token ou string vazia.
 */
function modulo_distribuido_token_sessao($chave, $slug = null) {
    return modulo_distribuido_resolver_token_sessao($chave, $slug)['token'];
}

/** REQ-336: tipo do registro em `distributed_exchanges` que guarda o bundle da instalação. */
const MODULO_DISTRIBUIDO_BUNDLE_KIND = 'install-bundle';

/** Chave do registro e dado autenticado (AAD) do bundle desta instalação; null fora de um site cliente. */
function modulo_distribuido_bundle_chave(): ?array {
    $app = (string)modulo_distribuido_config_get('modulo-distribuido.app-id', '');
    $secret = (string)modulo_distribuido_config_get('modulo-distribuido.secret', '');
    if ($app === '' || $secret === '') return null;
    return ['id' => hash('sha256', MODULO_DISTRIBUIDO_BUNDLE_KIND . '|' . $app),
        'aad' => MODULO_DISTRIBUIDO_BUNDLE_KIND . '|' . $app, 'secret' => $secret, 'app' => $app];
}

/** Bundle persistido (decifrado), null quando não há nenhum e false quando o banco não respondeu. */
function modulo_distribuido_bundle_ler($pdo = null) {
    $chave = modulo_distribuido_bundle_chave();
    if (!$chave) return null;
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
        $stmt = $pdo->prepare('SELECT payload FROM distributed_exchanges WHERE id=? AND kind=?');
        $stmt->execute([$chave['id'], MODULO_DISTRIBUIDO_BUNDLE_KIND]);
        $bruto = $stmt->fetchColumn();
        $stmt->closeCursor();
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: installation bundle not read');
        return false;
    }
    if (!is_string($bruto) || $bruto === '') return null;
    // Cifra autenticada: um registro adulterado ou de outra chave simplesmente não abre.
    $bundle = modulo_distribuido_decifrar($bruto, $chave['secret'], $chave['aad']);
    return is_array($bundle) ? $bundle : null;
}

/** Grava o bundle cifrado (AES-256-GCM). O registro nunca expira pela varredura e não depende da sessão. */
function modulo_distribuido_bundle_gravar(array $bundle, $pdo = null): bool {
    $chave = modulo_distribuido_bundle_chave();
    if (!$chave) return false;
    $cifrado = modulo_distribuido_cifrar($bundle, $chave['secret'], $chave['aad']);
    if ($cifrado === false) return false;
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
        $pdo->prepare('DELETE FROM distributed_exchanges WHERE id=?')->execute([$chave['id']]);
        $stmt = $pdo->prepare('INSERT INTO distributed_exchanges (id,kind,payload,expires_at,consumed) VALUES (?,?,?,?,1)');
        return $stmt->execute([$chave['id'], MODULO_DISTRIBUIDO_BUNDLE_KIND, $cifrado, 2147483647]);
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: installation bundle not written');
        return false;
    }
}

/** Apaga o bundle da instalação ("Desconectar" no Painel Premium ou refresh recusado pelo Central). */
function modulo_distribuido_bundle_apagar($pdo = null): bool {
    $chave = modulo_distribuido_bundle_chave();
    if (!$chave) return false;
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
        $stmt = $pdo->prepare('DELETE FROM distributed_exchanges WHERE id=? AND kind=?');
        return $stmt->execute([$chave['id'], MODULO_DISTRIBUIDO_BUNDLE_KIND]);
    } catch (\Throwable $e) {
        error_log('MODULO-DISTRIBUIDO: installation bundle not removed');
        return false;
    }
}

/** A instalação tem conexão com o Central guardada (independente do navegador e do usuário local)? */
function modulo_distribuido_bundle_existe($pdo = null): bool {
    $bundle = modulo_distribuido_bundle_ler($pdo);
    return is_array($bundle) && (!empty($bundle['access_token']) || !empty($bundle['refresh_token']));
}

/** Chaves da sessão antiga (antes da REQ-336), lidas só uma vez para migrar e depois apagadas. */
function modulo_distribuido_bundle_sessao_legada($chave) {
    if (!function_exists('gestor_sessao_variavel') || empty($GLOBALS['_GESTOR']['session-id'])) return null;
    $bundle = gestor_sessao_variavel($chave . '-bundle');
    if (function_exists('gestor_sessao_variavel_del')) {
        foreach (['-bundle', '-refresh', ''] as $sufixo) gestor_sessao_variavel_del($chave . $sufixo);
    }
    return is_array($bundle) && !empty($bundle['refresh_token']) ? $bundle : null;
}

/** Trava por `app_id`: o refresh é de uso único e todas as abas/usuários desta instalação dividem o bundle. */
function modulo_distribuido_bundle_lock($pdo, bool $adquirir): bool {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') return true; // SQLite (demo/testes): processo único
    $nome = hash('sha256', 'c2f-distributed-refresh:' . modulo_distribuido_config_get('modulo-distribuido.app-id'));
    $stmt = $pdo->prepare($adquirir ? 'SELECT GET_LOCK(?, 10)' : 'SELECT RELEASE_LOCK(?)');
    $stmt->execute([$nome]);
    $ok = (int)$stmt->fetchColumn() === 1;
    $stmt->closeCursor();
    return $ok;
}

/** Distingue uma conexão ausente/revogada de uma falha temporária na renovação. */
function modulo_distribuido_resolver_token_sessao($chave, $slug, $tokenRecusado = '', $pdo = null, ?callable $transporte = null) {
    $login = ['estado' => 'login', 'token' => ''];
    $indisponivel = ['estado' => 'indisponivel', 'token' => ''];
    if (!modulo_distribuido_bundle_chave()) return $login;
    try {
        $pdo = $pdo ?? modulo_distribuido_pdo();
    } catch (\Throwable $e) {
        return $indisponivel;
    }
    // REQ-334: com o painel pausado pelo administrador, nenhum bundle guardado é usado.
    $pausa = modulo_distribuido_pausa_local($pdo);
    if ($pausa === null) return $indisponivel;
    if ($pausa !== '') return $login;

    $bundle = modulo_distribuido_bundle_ler($pdo);
    if ($bundle === false) return $indisponivel;
    if ($bundle === null) {
        // Instalação conectada antes da REQ-336: a sessão de quem conectou migra o bundle uma vez.
        $legado = modulo_distribuido_bundle_sessao_legada($chave);
        if (!$legado || !modulo_distribuido_bundle_gravar($legado, $pdo)) return $login;
        $bundle = $legado;
    }
    if (modulo_distribuido_access_token_atual($bundle, $tokenRecusado)) {
        return ['estado' => 'ativo', 'token' => $bundle['access_token']];
    }
    if (!$slug || empty($bundle['refresh_token'])) return $login;

    try {
        if (!modulo_distribuido_bundle_lock($pdo, true)) return $indisponivel;
        try {
            // Outra aba (ou outro usuário) pode ter renovado enquanto esta esperava a trava.
            $bundle = modulo_distribuido_bundle_ler($pdo);
            if ($bundle === false) return $indisponivel;
            if (!is_array($bundle) || empty($bundle['refresh_token'])) return $login;
            if (modulo_distribuido_access_token_atual($bundle, $tokenRecusado)) {
                return ['estado' => 'ativo', 'token' => $bundle['access_token']];
            }
            $config = modulo_distribuido_canal_distribuido([], ['slug' => $slug] + ($transporte ? ['transporte' => $transporte] : []));
            $renovacao = modulo_distribuido_renovar_bundle($config, $bundle['refresh_token'], $pdo);
            if ($renovacao['estado'] === 'login') {
                // Recusa efetiva do Central (revogado/usado/expirado): a instalação precisa reconectar.
                modulo_distribuido_bundle_apagar($pdo);
                return $login;
            }
            if ($renovacao['estado'] !== 'ativo') return $indisponivel; // falha transitória preserva o bundle
            modulo_distribuido_persistir_token($chave, $renovacao['tokens'], null, $pdo);
            return ['estado' => 'ativo', 'token' => $renovacao['tokens']['access_token']];
        } finally {
            modulo_distribuido_bundle_lock($pdo, false);
        }
    } catch (\Throwable $erro) {
        error_log('MODULO-DISTRIBUIDO: installation refresh failed');
        return $indisponivel;
    }
}

function modulo_distribuido_access_token_atual(array $bundle, $tokenRecusado): bool {
    return !empty($bundle['access_token']) && $bundle['access_token'] !== $tokenRecusado
        && ($bundle['expires_at'] ?? 0) > time() + 30;
}

function modulo_distribuido_renovar_bundle(array $config, $refresh, $pdo = null): array {
    $slug = $config['slug'];
    $resposta = modulo_distribuido_enviar(['modulo' => $slug,
        'app_id' => modulo_distribuido_config_get('modulo-distribuido.app-id'),
        'refresh_token' => $refresh, 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))],
        array_merge($config, ['acao' => 'refresh']));
    $envelope = $resposta['data'] ?? [];
    $body = isset($envelope['body']) ? base64_decode($envelope['body'], true) : false;
    $tokens = $body === false ? false : modulo_distribuido_validar_envelope($body, $envelope['signature'] ?? '', $config['secret'], $slug, $pdo);
    if (!empty($tokens['access_token']) && !empty($tokens['refresh_token'])) {
        return ['estado' => 'ativo', 'tokens' => $tokens];
    }
    $recusado = in_array($resposta['message'] ?? '', ['distributed-refresh-invalid', 'distributed-refresh-scope-invalid',
        'distributed-refresh-used', 'Refresh token inválido ou expirado.'], true);
    return ['estado' => $recusado ? 'login' : 'indisponivel'];
}

/**
 * Persiste os tokens obtidos no login/ativação distribuído.
 *
 * REQ-336: grava o bundle cifrado no banco da instalação (nunca na sessão do usuário local). A
 * persistência é injetável (callable) para permitir testes sem banco.
 *
 * @param string        $chave      Chave lógica do token.
 * @param array         $tokens     Tokens retornados pelo central (access_token, refresh_token, ...).
 * @param callable|null $persistir  Persistência customizada: function($chave, array $tokens): void.
 *
 * @return bool Se o bundle foi guardado.
 */
function modulo_distribuido_persistir_token($chave, array $tokens, $persistir = null, $pdo = null) {
	if (is_callable($persistir)) {
		$persistir($chave, $tokens);
		return true;
	}
	if (empty($tokens['access_token'])) return false;
	$bundle = ['access_token' => (string)$tokens['access_token'],
		'refresh_token' => (string)($tokens['refresh_token'] ?? ''),
		'expires_at' => time() + (int)($tokens['expires_in'] ?? 0),
		'atualizado_em' => time()];
	return modulo_distribuido_bundle_gravar($bundle, $pdo);
}

/**
 * Dicionário de textos (i18n) do componente global de estados distribuídos.
 *
 * Como o componente `modulo-distribuido-app` é de sistema (reutilizável por qualquer
 * módulo), os textos são resolvidos aqui por idioma, com override por módulo via $overrides.
 *
 * @param string|null $lang      Idioma (default: $_GESTOR['linguagem-codigo']).
 * @param array       $overrides Sobrescritas de texto por chave (#c2f-md-*# sem as cercas).
 *
 * @return array Mapa chave => texto.
 */
function modulo_distribuido_textos($lang = null, array $overrides = [], $resolver = null) {
    $resolver = $resolver ?? function ($id) { return (string)gestor_variaveis(['id' => $id]); };
    $textos = [];
    foreach (['c2f-md-iframe-title', 'c2f-md-login-error', 'c2f-md-login-submit', 'c2f-md-login-subtitle', 'c2f-md-login-title', 'c2f-md-noperm-message', 'c2f-md-noperm-support', 'c2f-md-noperm-title', 'c2f-md-signin-action', 'c2f-md-support-url', 'c2f-md-unavailable', 'c2f-md-portal-title', 'c2f-md-portal-modules-label', 'c2f-md-portal-action',
        'c2f-md-cookies-title', 'c2f-md-cookies-message', 'c2f-md-cookies-allow', 'c2f-md-cookies-tab',
        'c2f-md-popup-title', 'c2f-md-popup-message', 'c2f-md-popup-continue'] as $id) $textos[$id] = (string)$resolver($id);
    return array_merge($textos, $overrides);
}

/**
 * Processa o HTML do componente de estados segundo o estado de acesso (função pura).
 *
 * Passos: preenche os textos (#c2f-md-*#), injeta o estado no data-attr (#c2f-md-state#),
 * substitui #iframe-src# (quando 'iframe') e mantém apenas o bloco do estado atual
 * (blocos delimitados por `<!-- estado < --> ... <!-- estado > -->`), removendo os demais.
 *
 * @param string      $html       HTML do componente (de gestor_componente()).
 * @param string      $estado     'login' | 'sem-permissao' | 'iframe'.
 * @param string|null $iframe_url URL do Iframe (quando 'iframe').
 * @param array       $textos     Mapa de textos (de modulo_distribuido_textos()).
 *
 * @return string HTML final pronto para injeção.
 */
function modulo_distribuido_render_componente($html, $estado, $iframe_url = null, array $textos = []) {
	$html = (string)$html;

	// Textos (i18n) e estado.
	foreach ($textos as $chave => $valor) {
		$html = str_replace('#' . $chave . '#', (string)$valor, $html);
	}
	$html = str_replace('#c2f-md-state#', (string)$estado, $html);

	if ($estado === 'iframe') {
		$html = str_replace('#iframe-src#', (string)$iframe_url, $html);
		$html = str_replace('#iframe-central#',
			htmlspecialchars((string)modulo_distribuido_config_get('modulo-distribuido.central-url', ''), ENT_QUOTES, 'UTF-8'), $html);
	}

	// Mantém apenas o bloco do estado atual; remove os demais.
	foreach (['login', 'sem-permissao', 'iframe', 'portal', 'cookies', 'popup'] as $e) {
		$tagIn  = '<!-- ' . $e . ' < -->';
		$tagOut = '<!-- ' . $e . ' > -->';
		if ($e === $estado) {
			$html = str_replace([$tagIn, $tagOut], '', $html);
		} elseif (function_exists('modelo_tag_del')) {
			$html = modelo_tag_del($html, $tagIn, $tagOut);
		} else {
			// Fallback sem a lib de modelo: remove o bloco por regex.
			$html = preg_replace(
				'/' . preg_quote($tagIn, '/') . '.*?' . preg_quote($tagOut, '/') . '/s',
				'', $html
			);
		}
	}

	return $html;
}

/**
 * Aplica a renderização por estado diretamente sobre a página do módulo ($_GESTOR['pagina']).
 *
 * Retrocompatível para módulos que embutem os blocos de estado na própria página.
 * O caminho recomendado é usar o componente global via modulo_distribuido_app().
 *
 * @param string      $estado     'login' | 'sem-permissao' | 'iframe'.
 * @param string|null $iframe_url URL do Iframe (quando 'iframe').
 *
 * @return string O próprio estado.
 */
function modulo_distribuido_render_estado($estado, $iframe_url = null) {
	global $_GESTOR;

	if (!isset($_GESTOR['javascript-vars']) || !is_array($_GESTOR['javascript-vars'])) {
		$_GESTOR['javascript-vars'] = [];
	}
	$_GESTOR['javascript-vars']['moduloDistribuidoEstado'] = $estado;

	if (isset($_GESTOR['pagina']) && is_string($_GESTOR['pagina'])) {
		$_GESTOR['pagina'] = modulo_distribuido_render_componente(
			$_GESTOR['pagina'], $estado, $iframe_url, modulo_distribuido_textos()
		);
	}
	return $estado;
}

/** Autoriza a consulta de uma saída renderizada do Central pela Demo WASM. */
function modulo_distribuido_demo_rota(array $route, array $modules): never
{
    $slug = $route[1] ?? '';
    $type = $route[2] ?? 'html';
    if (!demo_wasm_ativo() || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
        || count($route) > 3 || !preg_match('/\A[a-z0-9-]+\z/D', $slug)
        || ($modules[$slug] ?? null) !== C2F_SCOPE_CENTRAL
        || !in_array($type, ['html', 'json'], true)) demo_responder(404);

    // The worker resolves only declarations from its static deployment configuration.
    header('X-C2F-Demo-Central: ' . $slug . '/' . $type);
    demo_responder(204);
}

/**
 * Orquestração completa do "app" de um módulo distribuído (fachada de alto nível).
 *
 * Ponto único invocado pela opção principal de qualquer módulo distribuído:
 *   1) resolve o token do usuário (sessão, salvo override);
 *   2) aplica o guardião (autoridade central: autenticação + permissão);
 *   3) renderiza o estado resultante (login / sem-permissão / iframe).
 *
 * Obtém o componente global `modulo-distribuido-app` (via gestor_componente), processa-o
 * para o estado resolvido e o injeta na página do módulo no lugar do placeholder
 * `#modulo-distribuido-app#`. Assim, todo módulo distribuído renderiza as três telas
 * (login / sem-permissão / iframe) com o mesmo componente de sistema, sem duplicar HTML.
 *
 * @param array $config Config do canal (de modulo_distribuido_canal_distribuido()).
 * @param array $opcoes 'token', 'token-chave', 'opcao', 'params-iframe', 'central-url',
 *                      'componente', 'placeholder', 'lang', 'textos', 'html' (override p/ testes).
 *
 * @return array Resultado do guardião + 'html' (componente renderizado).
 */
function modulo_distribuido_app(array $config, array $opcoes = []) {
	global $_GESTOR;

	$chave = $opcoes['token-chave'] ?? 'modulo-distribuido-token';
	$lang = $opcoes['lang'] ?? null;

	$token = $opcoes['token'] ?? modulo_distribuido_token_sessao($chave, $config['slug'] ?? null);

	$guarda = modulo_distribuido_guardiao($config, [
		'token'         => $token,
		'opcao'         => $opcoes['opcao'] ?? null,
		'central-url'   => $opcoes['central-url'] ?? null,
		'params-iframe' => $opcoes['params-iframe'] ?? [],
	]);
	$estado = $guarda['estado'];
	if ($estado === 'login' && !isset($opcoes['html'])) {
		// REQ-315: the sign-in runs inside the iframe; the parent window never leaves the site.
		$estado = 'iframe';
		$guarda['estado'] = $estado;
		$guarda['iframe_url'] = htmlspecialchars(modulo_distribuido_frame_url([$config['slug']]), ENT_QUOTES, 'UTF-8');
	}

	$textos = modulo_distribuido_textos($lang, $opcoes['textos'] ?? []);

	// HTML do componente global (override direto em testes; senão via gestor_componente).
	$componente_id = $opcoes['componente'] ?? 'modulo-distribuido-app';
	if (isset($opcoes['html'])) {
		$html = (string)$opcoes['html'];
	} elseif (function_exists('gestor_componente')) {
		$html = (string)gestor_componente(['id' => $componente_id]);
	} else {
		$html = '';
	}

	$html = modulo_distribuido_render_componente($html, $estado, $guarda['iframe_url'], $textos);

	// Expõe o estado ao JS e injeta o componente na página do módulo.
	if (!isset($_GESTOR['javascript-vars']) || !is_array($_GESTOR['javascript-vars'])) {
		$_GESTOR['javascript-vars'] = [];
	}
	$_GESTOR['javascript-vars']['moduloDistribuidoEstado'] = $estado;

	$placeholder = $opcoes['placeholder'] ?? '#modulo-distribuido-app#';
	if (isset($_GESTOR['pagina']) && is_string($_GESTOR['pagina'])) {
		$_GESTOR['pagina'] = str_replace($placeholder, $html, $_GESTOR['pagina']);
	}

	$guarda['html'] = $html;
	return $guarda;
}

require_once __DIR__ . '/modulo-distribuido-protocolo.php';

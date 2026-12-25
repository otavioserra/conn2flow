<?php
/**
 * Biblioteca Central do Gestor Conn2Flow
 *
 * Sistema de gerenciamento central que coordena:
 * - Componentes e layouts dinâmicos
 * - Variáveis globais do sistema
 * - Sessões e autenticação
 * - Redirecionamentos e navegação
 * - Inclusão de bibliotecas e módulos
 *
 * @package Conn2Flow
 * @subpackage Gestor
 * @version 1.0.0
 */

global $_GESTOR;

require_once __DIR__ . '/db-data.php';
require_once __DIR__ . '/administracao-vinculo.php';

// req-028: todos os geradores de tag <script>/<link> resolvem a URL por `recursos_url()`.
// O `config.php` já carrega a biblioteca no fluxo normal; o guard cobre as entradas que
// montam o $_GESTOR por conta própria (CLI de pipeline e bootstrap de testes).
if(!function_exists('recursos_url')){
	require_once(__DIR__ . DIRECTORY_SEPARATOR . 'recursos.php');
}

// REQ-355 (BL-068/BL-046): bloqueio de indexação e logo do painel, usados pelo roteador e pelos estáticos.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'site-noindex.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'site-logo.php';
// REQ-374: política do cadastro público (fechado por padrão), consultada por perfil-usuario e projetos.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'cadastro-publico.php';
// REQ-385: convite temporário de cadastro para grupos.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'cadastro-convite.php';

$_GESTOR['biblioteca-gestor']							=	Array(
	'versao' => '1.0.0',
);

// =========================== Funções Auxiliares

/**
 * Dado exibido como texto na página: escapa o HTML e desarma os marcadores de variável. Função PURA.
 *
 * A página pronta passa por uma troca de marcadores, e os campos são preenchidos um depois do outro. Por isso todo `[` vira
 * `&#91;`, e não só o marcador completo. O navegador decodifica: o texto na tela e o valor enviado pelo formulário não mudam.
 * Não usar em HTML escrito pelo administrador para ser HTML, nem em texto que já saiu daqui.
 *
 * @param mixed $valor Texto cru. O que não é escalar sai vazio.
 * @return string
 */
function gestor_texto_html($valor){
	return gestor_texto_sem_marcador(htmlspecialchars(is_scalar($valor) ? (string)$valor : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * Só a parte dos marcadores, para HTML já montado e escapado. Não serve para HTML com CSS, JavaScript ou widget. Função PURA.
 *
 * @param mixed $html
 * @return string
 */
function gestor_texto_sem_marcador($html){
	return str_replace('[', '&#91;', is_scalar($html) ? (string)$html : '');
}

/**
 * Dado em JSON para dentro de um `<script>` da página. Função PURA.
 *
 * O JavaScript lê o mesmo valor. O `<` não fecha nem abre etiqueta, e o começo de um marcador (`@[`) sai com o colchete escapado:
 * a troca de variáveis da página não mexe no dado. Fora de texto, um JSON não tem `@`, então a estrutura não muda.
 *
 * @param mixed $valor
 * @return string
 */
function gestor_json_script($valor){
	return str_replace('@[', '@\\u005b', (string)json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG));
}

/**
 * Instante em texto, no relógio do `NOW()` do banco, como as outras datas mostradas. O fuso do PHP pode ser outro.
 *
 * Só para exibir: comparação e prazo usam o instante. Sem resposta do banco, vale o relógio do PHP.
 *
 * @param int|string|false $epoch Instante em segundos.
 * @param string $formato Formato de `date()`.
 * @return string Vazio quando não há instante.
 */
function gestor_data_hora_banco($epoch, $formato = 'Y-m-d H:i:s'){
	global $_BANCO;

	$epoch = (int)$epoch;
	if($epoch <= 0) return '';

	// No SQLite o relógio do banco é o do PHP, e a função do driver no Windows recebe o inteiro em 32 bits: erraria depois de 2038.
	// O MariaDB antigo devolve NULL nesse caso, e vale o relógio do PHP.
	$linha = ($_BANCO['tipo'] ?? '') === 'sqlite' ? false : banco_sql('SELECT FROM_UNIXTIME('.$epoch.')');
	$texto = !empty($linha[0][0]) && date_create((string)$linha[0][0]) ? (string)$linha[0][0] : date('Y-m-d H:i:s', $epoch);

	// Só muda o desenho da data: os dois lados no mesmo fuso não deslocam a hora.
	return (new DateTime($texto, new DateTimeZone('UTC')))->format($formato);
}

/** Extrai um hostname de uma URL ou autoridade HTTP informada pelo operador. */
function gestor_dominio_normalizar(string $valor): string {
	$valor = strtolower(trim($valor, ' '));
	if (preg_match('/[\x00-\x20\x7f*]/', $valor)) return '';

	$valor = preg_replace('#^https?://#', '', $valor);
	$host = preg_split('#[/?\#]#', $valor, 2)[0];
	$host = preg_replace('/:[0-9]+$/D', '', $host);
	if (str_ends_with($host, '.')) $host = substr($host, 0, -1);

	return $host !== '' && !str_ends_with($host, '.')
		&& filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false ? $host : '';
}

/** Lista os hostnames correspondentes a diretórios da instalação. */
function gestor_dominios_instalacao(): array {
	global $_GESTOR;
	$base = $_GESTOR['AUTH_PATH'] ?? '';
	if ($base === '' || !is_dir($base)) return [];

	$dominios = [];
	foreach (glob(rtrim($base, '/\\') . '/*', GLOB_ONLYDIR) ?: [] as $pasta) {
		$nome = strtolower(basename($pasta));
		$dominio = gestor_dominio_normalizar($nome);
		if ($dominio !== '' && $dominio !== 'localhost' && $dominio === $nome) {
			$dominios[] = $dominio;
		}
	}
	return array_values(array_unique($dominios));
}

function gestor_dominios_estacionados(): array {
	$dominios = array_map('gestor_dominio_normalizar', explode(',', $_ENV['SITE_PARKED_DOMAINS'] ?? ''));
	return array_values(array_diff(array_unique($dominios), [''], gestor_dominios_instalacao()));
}

function gestor_dominios_parque(): array {
	return array_merge(gestor_dominios_instalacao(), gestor_dominios_estacionados());
}

/** Retorna o primário explícito somente enquanto ele pertencer ao parque. */
function gestor_dominio_primario_configurado(): string {
	$dominio = gestor_dominio_normalizar($_ENV['SITE_PRIMARY_DOMAIN'] ?? '');
	return $dominio !== '' && in_array($dominio, gestor_dominios_parque(), true) ? $dominio : '';
}

function gestor_dominio_primario(bool $aplicarFiltro = true): string {
	$dominio = gestor_dominio_primario_configurado() ?: ($_SERVER['SERVER_NAME'] ?? 'localhost');
	if ($aplicarFiltro && function_exists('hook_apply_filters')) {
		$filtrado = hook_apply_filters('gestor', 'dominio.primario', $dominio);
		if (is_string($filtrado) && $filtrado !== $dominio) {
			$dominio = gestor_dominio_normalizar($filtrado) ?: $dominio;
		}
	}
	return $dominio;
}

/**
 * Verifica se um dado existe e não está vazio.
 *
 * Testa diferentes tipos de dados:
 * - Array: verifica se tem elementos (count > 0)
 * - String: verifica se tem caracteres (strlen > 0)
 * - Outros tipos: verifica se é truthy
 *
 * @param mixed $dado Dado a ser verificado.
 * @return bool True se existe e não está vazio, false caso contrário.
 */
function existe($dado = false){
	switch(gettype($dado)){
		case 'array':
			if(count($dado) > 0){
				return true;
			} else {
				return false;
			}
		break;
		case 'string':
			if(strlen($dado) > 0){
				return true;
			} else {
				return false;
			}
		break;
		default:
			if($dado){
				return true;
			} else {
				return false;
			}
	}
}

/** Resolve token de cache de um diretório de assets, com fallback semântico. */
function gestor_asset_version($owner = null, $fallback = null){
	global $_GESTOR;
	if(is_string($owner) && $owner !== '' && isset($_GESTOR['asset-versions']['owners'][$owner])){
		return $_GESTOR['asset-versions']['owners'][$owner];
	}
	if(isset($_GESTOR['asset-version'])) return $_GESTOR['asset-version'];
	if($fallback !== null && $fallback !== '') return $fallback;
	return $_GESTOR['versao'] ?? '1';
}

/** Resolve token de cache do módulo sem alterar sua versão semântica. */
function gestor_modulo_asset_version($modulo){
	global $_GESTOR;
	if(is_string($modulo)) $modulo = $_GESTOR['modulo#'.$modulo] ?? [];
	if(is_array($modulo)){
		if(!empty($modulo['asset_version'])) return $modulo['asset_version'];
		if(!empty($modulo['versao'])) return $modulo['versao'];
	}
	return gestor_asset_version();
}

// ===========================================================================================
// req-229: GestorState — Camada de Estado Controlado e Ponte OOP (Linha 3.1)
// ===========================================================================================

/**
 * GestorState
 *
 * Gerencia o acesso controlado, validação e proteção do estado global da aplicação ($_GESTOR).
 * Serve como base arquitetural para a futura migração de classes e injeção de dependência na Linha 3.1,
 * mantendo 100% de retrocompatibilidade com manipulações procedurais legadas sobre $_GESTOR.
 */
class GestorState {

	/**
	 * Instância Singleton.
	 */
	private static ?GestorState $instance = null;

	/**
	 * Chaves críticas protegidas (somente leitura após inicialização do kernel).
	 * @var array<string, bool>
	 */
	private static array $chavesProtegidas = [
		'raiz-absoluta'    => true,
		'url-raiz'         => true,
		'linguagem-codigo' => true,
		'versao-num'       => true,
	];

	/**
	 * Histórico de alertas/auditoria de mutações bloqueadas.
	 * @var array<int, array<string, mixed>>
	 */
	private static array $auditoria = [];

	/**
	 * Construtor privado para padrão Singleton.
	 */
	private function __construct() {}

	/**
	 * Retorna a instância única do GestorState.
	 */
	public static function getInstance(): self {
		if (self::$instance === null) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Recupera um valor do estado global com suporte a fallback e notação pontuada.
	 *
	 * @param string $chave Chave simples ou notação pontuada (ex: 'usuario-id' ou 'banco.conexao.host').
	 * @param mixed $padrao Valor padrão caso a chave não seja encontrada.
	 * @return mixed
	 */
	public static function get(string $chave, mixed $padrao = null): mixed {
		global $_GESTOR;

		if ($chave === '') {
			return $padrao;
		}

		// 1. Verificação direta no nível raiz (prioridade O(1) e retrocompatibilidade direta)
		if (is_array($_GESTOR) && array_key_exists($chave, $_GESTOR)) {
			return $_GESTOR[$chave];
		}

		// 2. Se contém notação pontuada, percorre os níveis aninhados
		if (str_contains($chave, '.')) {
			$segmentos = explode('.', $chave);
			$atual = $_GESTOR;

			foreach ($segmentos as $segmento) {
				if (is_array($atual) && array_key_exists($segmento, $atual)) {
					$atual = $atual[$segmento];
				} else {
					return $padrao;
				}
			}

			return $atual;
		}

		return $padrao;
	}

	/**
	 * Define ou atualiza um valor no estado global de forma segura e controlada.
	 * Se a chave for protegida/read-only, emite alerta no log e bloqueia mutação acidental.
	 *
	 * @param string $chave Chave simples ou notação pontuada.
	 * @param mixed $valor Valor a ser armazenado.
	 * @return bool True se salvo com sucesso, false se bloqueado por proteção ou chave inválida.
	 */
	public static function set(string $chave, mixed $valor): bool {
		global $_GESTOR;

		if ($chave === '') {
			return false;
		}

		// Verifica se a chave ou o segmento raiz da notação pontuada é protegido
		$raizChave = str_contains($chave, '.') ? explode('.', $chave, 2)[0] : $chave;

		if (self::isProtegida($raizChave)) {
			self::registrarAlertaProtecao($chave, $valor);
			return false;
		}

		if (!is_array($_GESTOR)) {
			$_GESTOR = [];
		}

		// Se contém notação pontuada, cria/percorre a estrutura aninhada
		if (str_contains($chave, '.')) {
			$segmentos = explode('.', $chave);
			$ponteiro = &$_GESTOR;

			$total = count($segmentos);
			for ($i = 0; $i < $total; $i++) {
				$seg = $segmentos[$i];
				if ($i === $total - 1) {
					$ponteiro[$seg] = $valor;
				} else {
					if (!isset($ponteiro[$seg]) || !is_array($ponteiro[$seg])) {
						$ponteiro[$seg] = [];
					}
					$ponteiro = &$ponteiro[$seg];
				}
			}
			return true;
		}

		$_GESTOR[$chave] = $valor;
		return true;
	}

	/**
	 * Verifica a existência de uma chave no estado global (suporta notação pontuada).
	 *
	 * @param string $chave
	 * @return bool
	 */
	public static function has(string $chave): bool {
		global $_GESTOR;

		if ($chave === '' || !is_array($_GESTOR)) {
			return false;
		}

		// Verificação direta
		if (array_key_exists($chave, $_GESTOR)) {
			return true;
		}

		// Verificação com notação pontuada
		if (str_contains($chave, '.')) {
			$segmentos = explode('.', $chave);
			$atual = $_GESTOR;

			foreach ($segmentos as $segmento) {
				if (is_array($atual) && array_key_exists($segmento, $atual)) {
					$atual = $atual[$segmento];
				} else {
					return false;
				}
			}
			return true;
		}

		return false;
	}

	/**
	 * Retorna uma fatia de contexto delimitada (ex.: dados do módulo ativo ou usuário ativo).
	 *
	 * @param string $escopo Escopo desejado ('modulo', 'usuario', 'sistema', etc.).
	 * @return array
	 */
	public static function contexto(string $escopo): array {
		global $_GESTOR;

		if ($escopo === '' || !is_array($_GESTOR)) {
			return [];
		}

		$resultado = [];

		switch ($escopo) {
			case 'modulo':
				$moduloId = $_GESTOR['modulo-id'] ?? $_GESTOR['modulo'] ?? null;
				if (is_string($moduloId) && $moduloId !== '') {
					$resultado['id'] = $moduloId;
					if (isset($_GESTOR['modulo#' . $moduloId]) && is_array($_GESTOR['modulo#' . $moduloId])) {
						$resultado['dados'] = $_GESTOR['modulo#' . $moduloId];
					}
				}
				if (isset($_GESTOR['opcao'])) $resultado['opcao'] = $_GESTOR['opcao'];
				if (isset($_GESTOR['tipo'])) $resultado['tipo'] = $_GESTOR['tipo'];
				if (isset($_GESTOR['caminho'])) $resultado['caminho'] = $_GESTOR['caminho'];
				if (isset($_GESTOR['modulo-dados']) && is_array($_GESTOR['modulo-dados']) && !isset($resultado['dados'])) {
					$resultado['dados'] = $_GESTOR['modulo-dados'];
				}
				if (isset($_GESTOR['modulo']) && is_array($_GESTOR['modulo'])) {
					$resultado = array_merge($_GESTOR['modulo'], $resultado);
				}
				break;

			case 'usuario':
				if (isset($_GESTOR['usuario-id'])) $resultado['id'] = $_GESTOR['usuario-id'];
				if (isset($_GESTOR['usuario-nome'])) $resultado['nome'] = $_GESTOR['usuario-nome'];
				if (isset($_GESTOR['usuario-perfil-id'])) $resultado['perfil_id'] = $_GESTOR['usuario-perfil-id'];
				if (isset($_GESTOR['usuario-perfil'])) $resultado['perfil'] = $_GESTOR['usuario-perfil'];
				if (isset($_GESTOR['usuario-token-id'])) $resultado['token_id'] = $_GESTOR['usuario-token-id'];
				if (isset($_GESTOR['usuario-dados']) && is_array($_GESTOR['usuario-dados'])) {
					$resultado['dados'] = $_GESTOR['usuario-dados'];
				}
				if (isset($_GESTOR['usuario']) && is_array($_GESTOR['usuario'])) {
					$resultado = array_merge($_GESTOR['usuario'], $resultado);
				}
				break;

			case 'sistema':
			case 'core':
				if (isset($_GESTOR['versao-num'])) $resultado['versao_num'] = $_GESTOR['versao-num'];
				if (isset($_GESTOR['versao'])) $resultado['versao'] = $_GESTOR['versao'];
				if (isset($_GESTOR['raiz-absoluta'])) $resultado['raiz_absoluta'] = $_GESTOR['raiz-absoluta'];
				if (isset($_GESTOR['ROOT_PATH'])) $resultado['root_path'] = $_GESTOR['ROOT_PATH'];
				if (isset($_GESTOR['url-raiz'])) $resultado['url_raiz'] = $_GESTOR['url-raiz'];
				if (isset($_GESTOR['linguagem-codigo'])) $resultado['linguagem'] = $_GESTOR['linguagem-codigo'];
				break;

			default:
				// Se existe uma chave exata no $_GESTOR com array associativo
				if (isset($_GESTOR[$escopo]) && is_array($_GESTOR[$escopo])) {
					$resultado = $_GESTOR[$escopo];
				} else {
					// Busca chaves prefixadas pelo escopo (ex: 'meu-escopo-*' ou 'meu-escopo.*')
					$prefixoHifen = $escopo . '-';
					$prefixoPonto = $escopo . '.';
					$prefixoUnderline = $escopo . '_';

					foreach ($_GESTOR as $k => $v) {
						if (!is_string($k)) continue;
						if (str_starts_with($k, $prefixoHifen)) {
							$subchave = substr($k, strlen($prefixoHifen));
							$resultado[$subchave] = $v;
						} elseif (str_starts_with($k, $prefixoPonto)) {
							$subchave = substr($k, strlen($prefixoPonto));
							$resultado[$subchave] = $v;
						} elseif (str_starts_with($k, $prefixoUnderline)) {
							$subchave = substr($k, strlen($prefixoUnderline));
							$resultado[$subchave] = $v;
						}
					}
				}
				break;
		}

		return $resultado;
	}

	/**
	 * Verifica se uma chave está protegida contra mutação acidental.
	 */
	public static function isProtegida(string $chave): bool {
		return !empty(self::$chavesProtegidas[$chave]);
	}

	/**
	 * Adiciona chave(s) à allowlist de chaves somente-leitura.
	 */
	public static function proteger(string ...$chaves): void {
		foreach ($chaves as $ch) {
			if ($ch !== '') {
				self::$chavesProtegidas[$ch] = true;
			}
		}
	}

	/**
	 * Remove proteção de uma chave (útil para testes ou operações internas autorizadas).
	 */
	public static function desproteger(string ...$chaves): void {
		foreach ($chaves as $ch) {
			unset(self::$chavesProtegidas[$ch]);
		}
	}

	/**
	 * Retorna a lista de todas as chaves protegidas.
	 * @return list<string>
	 */
	public static function getChavesProtegidas(): array {
		return array_keys(self::$chavesProtegidas);
	}

	/**
	 * Retorna o histórico de auditoria de tentativas bloqueadas.
	 * @return array<int, array<string, mixed>>
	 */
	public static function getAuditoria(): array {
		return self::$auditoria;
	}

	/**
	 * Limpa o histórico de auditoria.
	 */
	public static function limparAuditoria(): void {
		self::$auditoria = [];
	}

	/**
	 * Redefine o estado de proteção e auditoria para os padrões originais (essencial para testes).
	 */
	public static function reset(): void {
		self::$chavesProtegidas = [
			'raiz-absoluta'    => true,
			'url-raiz'         => true,
			'linguagem-codigo' => true,
			'versao-num'       => true,
		];
		self::$auditoria = [];
	}

	/**
	 * Registra log e auditoria para tentativas de sobrescrever chave protegida.
	 */
	private static function registrarAlertaProtecao(string $chave, mixed $valor): void {
		$mensagem = "Tentativa de sobrescrever chave protegida '{$chave}' via gestor_set() bloqueada.";

		self::$auditoria[] = [
			'timestamp' => microtime(true),
			'chave'     => $chave,
			'valor'     => $valor,
			'mensagem'  => $mensagem,
		];

		if (function_exists('log_disco')) {
			log_disco($mensagem, 'gestor');
		} else {
			error_log('[conn2flow] ' . $mensagem);
		}
	}
}

// ===========================================================================================
// Fachada Procedural Pública (Ponte de Transição)
// ===========================================================================================

/**
 * Recupera um valor de configuração/estado do sistema com suporte a fallback e notação pontuada.
 * Exemplo: gestor_get('usuario-id') ou gestor_get('banco.conexao.host', 'localhost')
 *
 * @param string $chave Chave simples ou caminho delimitado por pontos.
 * @param mixed $padrao Valor padrão retornado se a chave não existir.
 * @return mixed
 */
function gestor_get(string $chave, mixed $padrao = null): mixed {
	return GestorState::get($chave, $padrao);
}

/**
 * Define ou atualiza um valor no estado global de forma segura e controlada.
 * Se a chave for protegida/read-only, emite alerta no log e bloqueia mutação acidental.
 *
 * @param string $chave Chave simples ou caminho delimitado por pontos.
 * @param mixed $valor Valor a ser definido.
 * @return bool True em caso de sucesso, false se bloqueado ou inválido.
 */
function gestor_set(string $chave, mixed $valor): bool {
	return GestorState::set($chave, $valor);
}

/**
 * Verifica a existência de uma chave no estado global.
 *
 * @param string $chave Chave simples ou caminho delimitado por pontos.
 * @return bool
 */
function gestor_has(string $chave): bool {
	return GestorState::has($chave);
}

/**
 * Retorna uma fatia de contexto delimitada (ex.: dados do módulo ativo ou usuário ativo).
 *
 * @param string $escopo Identificador do escopo ('modulo', 'usuario', 'sistema', etc.).
 * @return array
 */
function gestor_contexto(string $escopo): array {
	return GestorState::contexto($escopo);
}

// =========================== Funções do Gestor

/**
 * Resolve o framework CSS efetivo de uma requisição a partir do layout E da página (req-118).
 *
 * Uma página final é layout + página, e as DUAS carregam a coluna `framework_css`. A decisão nunca
 * pode sair de um lado só: uma página Tailwind servida por layout Fomantic continua precisando do
 * Fomantic (é o layout que desenha menu, topo e modais), e o inverso também vale.
 *
 * Função PURA — é ela que decide quais bibliotecas entram na página e qual variante de componente a
 * interface entrega; errar aqui deixa a tela sem CSS ou sem runtime, sem erro em lugar nenhum.
 *
 * Regras (as mesmas que `gestor_pagina_css()` já aplicava, agora em um lugar só):
 * - Fomantic entra quando qualquer um dos dois o declara OU quando NENHUM declara nada (legado).
 * - Tailwind entra quando qualquer um dos dois o declara.
 *
 * @param string|null $layoutFramework Valor de `layouts.framework_css`.
 * @param string|null $paginaFramework Valor de `paginas.framework_css`.
 *
 * @return array{fomantic:bool,tailwind:bool,modo:string} `modo` é `fomantic-ui`, `tailwindcss` ou
 *                                                        `hibrido` (os dois ativos ao mesmo tempo).
 */
function gestor_framework_css_resolver($layoutFramework = null, $paginaFramework = null){
	$layout = is_string($layoutFramework) ? trim($layoutFramework) : '';
	$pagina = is_string($paginaFramework) ? trim($paginaFramework) : '';

	$fomantic = ($layout === 'fomantic-ui' || $pagina === 'fomantic-ui' || ($layout === '' && $pagina === ''));
	$tailwind = ($layout === 'tailwindcss' || $pagina === 'tailwindcss');

	if($fomantic && $tailwind){
		$modo = 'hibrido';
	} else if($tailwind){
		$modo = 'tailwindcss';
	} else {
		$modo = 'fomantic-ui';
	}

	return Array(
		'fomantic' => $fomantic,
		'tailwind' => $tailwind,
		'modo' => $modo,
	);
}

/**
 * Atalho para a resolução de framework da requisição corrente.
 *
 * @return array{fomantic:bool,tailwind:bool,modo:string}
 */
function gestor_framework_css_atual(){
	global $_GESTOR;

	return gestor_framework_css_resolver(
		$_GESTOR['layout#framework_css'] ?? null,
		$_GESTOR['pagina#framework_css'] ?? null
	);
}

// =========================== Detecção de schema (req-119 / BATCH-122)
//
// O código do sistema é atualizado por ARQUIVOS e o schema por MIGRAÇÕES, e as duas coisas não
// chegam juntas em toda instalação. `atualizacoes-banco-de-dados.php` roda as migrações no deploy,
// mas há caminhos reais em que o código novo alcança um banco antigo:
//
//   - a migração falha (permissão, lock, timeout) e o restante do deploy prossegue;
//   - a atualização é só de arquivos (`Synchronize => Files`), sem tocar o banco;
//   - o operador usa `--skip-migrate`;
//   - a janela entre os arquivos chegarem e a migração terminar — qualquer requisição nesse
//     intervalo executa código novo contra schema velho.
//
// Nesses casos o desfecho aceitável é a funcionalidade nova NÃO APARECER, nunca um erro 500 numa
// tela que já funcionava. Estas duas funções são o gate para isso: memoizadas por requisição,
// silenciosas e sem exceção.

/**
 * Diz se uma tabela existe no banco corrente.
 *
 * `SHOW TABLES` é executado UMA vez por requisição e o resultado inteiro fica memoizado — verificar
 * tabela a tabela custaria uma ida ao banco por checagem, em código que roda no caminho de render.
 *
 * @param string $tabela Nome da tabela.
 *
 * @return bool False também quando o banco não pôde ser consultado (falha fechado: sem certeza de
 *               que o schema está pronto, a funcionalidade nova não é oferecida).
 */
function gestor_schema_tabela_existe($tabela){
	global $_GESTOR;

	$tabela = (string)$tabela;
	if($tabela === '') return false;

	if(!isset($_GESTOR['schema-tabelas'])){
		$lista = Array();

		try {
			if(function_exists('banco_tabelas_lista')){
				$resultado = banco_tabelas_lista();
				if(is_array($resultado)) $lista = $resultado;
			}
		} catch (\Throwable $e){
			// Banco indisponível não pode derrubar a página: o gate simplesmente nega.
			$lista = Array();
		}

		$_GESTOR['schema-tabelas'] = array_flip($lista);
	}

	return isset($_GESTOR['schema-tabelas'][$tabela]);
}

/**
 * Diz se um campo existe em uma tabela do banco corrente.
 *
 * A existência da TABELA é verificada primeiro: `SHOW COLUMNS` sobre tabela inexistente é um erro
 * de SQL, e a ideia aqui é justamente não produzir nenhum.
 *
 * @param string $campo Nome da coluna.
 * @param string $tabela Nome da tabela.
 *
 * @return bool
 */
function gestor_schema_campo_existe($campo, $tabela){
	global $_GESTOR;

	$campo = (string)$campo;
	$tabela = (string)$tabela;

	if($campo === '' || !gestor_schema_tabela_existe($tabela)) return false;

	$chave = $tabela.'.'.$campo;

	if(!isset($_GESTOR['schema-campos'])) $_GESTOR['schema-campos'] = Array();
	if(isset($_GESTOR['schema-campos'][$chave])) return $_GESTOR['schema-campos'][$chave];

	$existe = false;

	try {
		if(function_exists('banco_campo_existe')){
			$existe = (bool)banco_campo_existe($campo,$tabela);
		}
	} catch (\Throwable $e){
		$existe = false;
	}

	$_GESTOR['schema-campos'][$chave] = $existe;

	return $existe;
}

/**
 * Ordena sidecars Tailwind pela responsabilidade na cascata.
 *
 * A ordem dos CSS Cascade Layers é definida na primeira aparição de cada camada. O layout precisa
 * declarar `theme, base, components, utilities` antes que páginas/componentes emitam apenas
 * `utilities`; caso contrário o Preflight pode ficar acima das utilities e sobrescrever controles.
 * A ordenação é estável dentro de cada papel.
 */
function gestor_css_precompiled_ordenar($styles){
	$buckets = Array(
		'layout-precompiled' => Array(),
		'dependency-precompiled' => Array(),
		'page-precompiled' => Array(),
		'resource-precompiled' => Array(),
		'other' => Array(),
	);

	foreach((array)$styles as $style){
		$role = 'other';
		if(is_string($style) && preg_match('/data-tailwind-role="([^"]+)"/', $style, $match)){
			$candidate = $match[1];
			if(isset($buckets[$candidate])) $role = $candidate;
		}
		$buckets[$role][] = $style;
	}

	// Uma página pode optar por um bundle Tailwind canônico que já foi compilado
	// com seu layout e dependências. Nesse modo, concatenar os sidecars isolados
	// reintroduziria conflitos de ordem entre utilitários globais (`hidden` x
	// `lg:flex`, por exemplo). CSS autoral/compilado online permanece no pipeline.
	if(!empty($GLOBALS['_GESTOR']['tailwind-page-bundle']) && $buckets['page-precompiled']){
		// F2 do review de 2026-08-15: o descarte silencioso é o que impede o diagnóstico.
		//
		// `resource-precompiled` é o bucket de quem NÃO declarou papel — e é exatamente por aí que
		// entra um recurso escolhido em RUNTIME. O caso medido: a lista de templates de uma rota é
		// DADO, não código (`SELECT ... FROM templates WHERE target=... AND status='A'`), então um
		// template novo fica selecionável pelo operador, nasce fora do bundle declarado em build-time
		// e renderiza sem estilo. Sem este log, não há sinal nenhum de que isso aconteceu.
		//
		// Layout e dependências também são descartados aqui, mas por desenho: o bundle já os
		// compilou junto. Só o bucket anônimo é sintoma.
		if($buckets['resource-precompiled'] && function_exists('log_disco') && empty($GLOBALS['_GESTOR']['tailwind-bundle-descarte-logado'])){
			$GLOBALS['_GESTOR']['tailwind-bundle-descarte-logado'] = true;
			log_disco(
				'Bundle canônico descartou '.count($buckets['resource-precompiled']).' sidecar(es) sem papel declarado'
				.' na rota '.((string)($GLOBALS['_GESTOR']['caminho-total'] ?? '?')).'.'
				.' Recurso escolhido em runtime (ex.: template por target) precisa entrar em tailwind_dependencies,'
				.' senão renderiza sem estilo.',
				'tailwind'
			);
		}

		return array_merge($buckets['page-precompiled'], $buckets['other']);
	}

	return array_merge(
		$buckets['layout-precompiled'],
		$buckets['dependency-precompiled'],
		$buckets['page-precompiled'],
		$buckets['resource-precompiled'],
		$buckets['other']
	);
}

/**
 * Mapa `perfil => layout` de uma página (coluna `paginas.layouts_users_profiles`).
 *
 * A chave é o perfil porque um perfil só pode ver UM layout, e o mesmo layout serve a vários perfis.
 * Com o layout na chave (formato da req-196), mapear o mesmo layout a um segundo perfil apagava o
 * primeiro. Função PURA: aceita o JSON do banco ou o array já decodificado.
 *
 * @param mixed $mapeamento
 * @return array<string,string>
 */
function gestor_layouts_perfis_mapa($mapeamento){
	if(is_string($mapeamento)) $mapeamento = json_decode($mapeamento, true);
	if(is_object($mapeamento)) $mapeamento = (array)$mapeamento;
	if(!is_array($mapeamento)) return Array();

	$mapa = Array();
	foreach($mapeamento as $perfil => $layout){
		if(!is_scalar($layout)) continue;
		$perfil = trim((string)$perfil);
		$layout = trim((string)$layout);
		if($perfil === '' || $layout === '') continue;
		$mapa[$perfil] = $layout;
	}

	return $mapa;
}

/**
 * Marcador gravado no início do CSS derivado de uma página compilada com mais de um layout.
 *
 * Diz ao runtime quais layouts aquele CSS já contém. Sem ele não há como distinguir "compilado com
 * o layout alternativo" de "compilado só com o padrão", e o descarte do sidecar do layout (modo
 * bundle) deixaria o layout alternativo sem estilo.
 *
 * @param array $layouts Ids dos layouts compilados junto.
 * @return string Comentário CSS, ou string vazia quando não há layout.
 */
function gestor_css_layouts_marcador($layouts){
	$ids = Array();
	foreach((array)$layouts as $layout){
		$layout = is_scalar($layout) ? trim((string)$layout) : '';
		if($layout !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $layout)) $ids[$layout] = true;
	}
	if(!$ids) return '';
	$ids = array_keys($ids);
	sort($ids, SORT_STRING);

	return '/*! c2f-layouts:'.implode(',', $ids).' */';
}

/**
 * Layouts cobertos por um CSS derivado, lidos do marcador de gestor_css_layouts_marcador().
 *
 * @param string $css
 * @return array Lista de ids; vazia quando o CSS não foi compilado com layouts.
 */
function gestor_css_layouts_cobertos($css){
	if(!is_string($css) || !preg_match('/\/\*! c2f-layouts:([A-Za-z0-9_,-]+) \*\//', substr($css, 0, 2048), $match)) return Array();

	return array_values(array_filter(explode(',', $match[1]), 'strlen'));
}

/** Folha pré-compilada com o papel que `gestor_css_precompiled_ordenar()` lê. */
function gestor_css_precompiled_tag($role, $css){
	return '<style data-tailwind-role="'.$role.'">'."\n"
		.preg_replace("/(^|\n)/m", "\n        ", $css)."\n"
		.'</style>'."\n";
}

/**
 * Declaração `@layer a,b,c;` com as camadas de um CSS na ordem em que são declaradas, ou vazio se ele não tem camadas.
 *
 * BL-168: leitura em uma passada, que pula comentário, texto entre aspas e `url()` sem aspas. Camada dentro de camada sai com
 * o nome completo (`a.b`); `@media` e `@supports` não mudam o nível. O conteúdo de camada anônima não tem nome a declarar.
 */
function gestor_css_camadas_ordem($css){
	$css = (string)$css;
	if(strncmp($css, "\xEF\xBB\xBF", 3) === 0) $css = substr($css, 3); // o BOM grudaria no primeiro `@layer`
	$camadas = Array();
	$niveis = Array(''); // prefixo de cada bloco aberto; null = dentro de camada anônima
	$prelude = '';
	$total = strlen($css);
	$i = 0;

	while($i < $total){
		$livre = strcspn($css, "\"'/{};\\(", $i);
		if($livre){
			$prelude .= substr($css, $i, $livre);
			$i += $livre;
			if($i >= $total) break;
		}

		$c = $css[$i];

		if($c === '/'){
			if(($css[$i + 1] ?? '') === '*'){
				$fim = strpos($css, '*/', $i + 2);
				$i = $fim === false ? $total : $fim + 2;
				$prelude .= ' ';
			} else {
				$prelude .= $c;
				$i++;
			}
			continue;
		}

		if($c === '\\'){
			$prelude .= substr($css, $i, 2);
			$i += 2;
			continue;
		}

		if($c === '"' || $c === "'"){
			$prelude .= $c;
			$i++;
			while($i < $total){
				$i += strcspn($css, $c."\\\n", $i);
				if($i < $total && $css[$i] === '\\'){ $i += 2; continue; }
				$i++;
				break;
			}
			continue;
		}

		if($c === '('){
			$prelude .= $c;
			$i++;
			if(strcasecmp(substr($prelude, -4), 'url(') === 0){
				$inicio = $i + strspn($css, " \t\r\n\f", $i);
				if($inicio < $total && $css[$inicio] !== '"' && $css[$inicio] !== "'"){
					while($i < $total){
						$i += strcspn($css, ")\\", $i);
						if($i < $total && $css[$i] === '\\'){ $i += 2; continue; }
						break;
					}
				}
			}
			continue;
		}

		$nivel = end($niveis);
		if($c === '}'){
			if(count($niveis) > 1) array_pop($niveis);
		} else {
			$regra = trim($prelude);
			$nomes = preg_match('/^@layer(?:\s+([\w.,\s-]+))?$/iD', $regra, $match) ? ($match[1] ?? '') : null;
			$declaradas = Array();
			if($nomes !== null && $nivel !== null){
				foreach(explode(',', $nomes) as $nome){
					$nome = trim($nome);
					if($nome !== '') $declaradas[] = $camadas[] = ($nivel === '' ? '' : $nivel.'.').$nome;
				}
			}
			if($c === '{') $niveis[] = $nomes === null ? $nivel : ($declaradas[0] ?? null);
		}
		$prelude = '';
		$i++;
	}

	$camadas = array_unique($camadas);

	return $camadas ? '@layer '.implode(',', $camadas).';' : '';
}

// ===== REQ-440: Tailwind consolidado por projeto (opt-in). Uma única compilação do projeto servida por <link>.

/** Identidade de um CSS derivado, igual no build e no runtime: md5 com fim de linha LF e sem espaço nas pontas. */
function gestor_tailwind_consolidado_hash($css){
	$css = trim(str_replace(Array("\r\n", "\r"), "\n", (string)$css));

	return $css === '' ? '' : md5($css);
}

/** Layouts do painel e os mínimos (iframe, módulo distribuído) são do Core e nunca usam a folha do projeto. */
function gestor_tailwind_consolidado_layout_permitido($id){
	return is_string($id) && preg_match('/^[A-Za-z0-9_-]+$/D', $id) === 1
		&& strpos($id, 'layout-administrativo-tailwind') !== 0
		&& !in_array($id, Array('layout-distributed-embed', 'layout-iframes', 'layout-iframe-tailwindcss'), true);
}

/** Lê um JSON do gestor como array, ou null quando ele falta ou é inválido. */
function gestor_tailwind_consolidado_json($caminho){
	if(!is_file($caminho)) return null;
	$dados = json_decode((string)@file_get_contents($caminho), true);

	return is_array($dados) ? $dados : null;
}

/**
 * Ativação declarada pelo projeto em `contents/tailwindcss/consolidado.json`.
 *
 * @param string $gestorRaiz Raiz do gestor.
 * @return array|null `['layouts' => [...]]`, ou null no modo legado.
 */
function gestor_tailwind_consolidado_config($gestorRaiz){
	$config = gestor_tailwind_consolidado_json(rtrim((string)$gestorRaiz, '/\\').'/contents/tailwindcss/consolidado.json');
	if(($config['ativo'] ?? null) !== true || !is_array($config['layouts'] ?? null)) return null;

	$layouts = array_values(array_unique(array_filter($config['layouts'], 'gestor_tailwind_consolidado_layout_permitido')));

	return $layouts ? Array('layouts' => $layouts) : null;
}

/**
 * Manifesto do bundle, só quando o modo está ligado e os artefatos existem. Qualquer falta volta ao modo legado.
 * Guardado em `$_GESTOR` durante a requisição; o bundle em si nunca é lido aqui.
 *
 * @param string $gestorRaiz Raiz do gestor.
 * @return array|null
 */
function gestor_tailwind_consolidado_manifesto($gestorRaiz){
	global $_GESTOR;

	$raiz = rtrim((string)$gestorRaiz, '/\\');
	if(isset($_GESTOR['tailwind-consolidado']) && array_key_exists($raiz, $_GESTOR['tailwind-consolidado'])) return $_GESTOR['tailwind-consolidado'][$raiz];

	$manifesto = null;
	$config = gestor_tailwind_consolidado_config($raiz);
	if($config !== null){
		$lido = gestor_tailwind_consolidado_json($raiz.'/resources/.tailwind-consolidado.json');
		if(($lido['versao'] ?? null) === 1 && is_string($lido['css_hash'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $lido['css_hash']) === 1
			&& is_array($lido['layouts'] ?? null) && is_array($lido['cobertos'] ?? null)
			// O tamanho acusa a folha de um build com o manifesto de outro sem ler o arquivo a cada página.
			&& is_int($lido['css_bytes'] ?? null) && $lido['css_bytes'] > 0
			&& @filesize($raiz.'/assets/tailwind-projeto/consolidado.css') === $lido['css_bytes']){
			$lido['layouts'] = array_values(array_intersect($config['layouts'], $lido['layouts']));
			$manifesto = $lido;
		}
	}

	$_GESTOR['tailwind-consolidado'][$raiz] = $manifesto;

	return $manifesto;
}

/** Manifesto do bundle quando o layout FINAL da página está na ativação e no próprio bundle; senão null. */
function gestor_tailwind_consolidado_ativo($layoutId){
	global $_GESTOR;

	if(!gestor_tailwind_consolidado_layout_permitido($layoutId)) return null;
	$manifesto = gestor_tailwind_consolidado_manifesto($_GESTOR['ROOT_PATH'] ?? '');

	return $manifesto !== null && in_array($layoutId, $manifesto['layouts'], true) ? $manifesto : null;
}

/** O build provou que este CSS está contido no bundle? */
function gestor_tailwind_consolidado_coberto($manifesto, $css){
	$hash = gestor_tailwind_consolidado_hash($css);

	return $hash !== '' && isset($manifesto['cobertos'][$hash]);
}

/**
 * Anota a identidade do CSS por trás de um trecho já formatado para o <head>. A decisão sobre a folha só pode ser tomada em
 * `gestor_pagina_css()`: os componentes entram antes de o layout final ser conhecido. Com o modo desligado não faz nada.
 */
function gestor_tailwind_consolidado_anotar($trecho, $css){
	global $_GESTOR;

	if(gestor_tailwind_consolidado_manifesto($_GESTOR['ROOT_PATH'] ?? '') === null) return;
	$_GESTOR['tailwind-consolidado-folhas'][md5($trecho)] = gestor_tailwind_consolidado_hash($css);
}

/** Folha já formatada para o <head> cujo CSS o build provou estar no bundle. Sem anotação não há prova. */
function gestor_tailwind_consolidado_trecho_coberto($manifesto, $trecho){
	global $_GESTOR;

	$hash = is_string($trecho) ? ($_GESTOR['tailwind-consolidado-folhas'][md5($trecho)] ?? '') : '';

	return $hash !== '' && isset($manifesto['cobertos'][$hash]);
}

/**
 * Folhas do <head> no modo consolidado: o <link> do bundle e o que resta da sequência legada.
 *
 * Só saem as folhas cobertas que vêm ANTES da primeira não coberta. Dela em diante tudo é emitido na ordem de sempre: a coberta
 * que vinha depois continua vencendo, em vez de ficar só no bundle, embaixo da folha que ela sobrescrevia.
 *
 * @param array $manifesto
 * @param array $precompilados fila `css-precompiled` sem ordenar, uma posição por folha.
 * @param array $compilados fila `css-compiled`: abertura, CSS e fechamento de cada folha.
 * @return array|null null quando a folha do layout final não está no bundle: a página inteira segue o modo legado.
 */
function gestor_tailwind_consolidado_sequencia($manifesto, $precompilados, $compilados){
	foreach((array)$precompilados as $trecho){
		if(is_string($trecho) && strpos($trecho, '<style data-tailwind-role="layout-precompiled">') === 0
			&& !gestor_tailwind_consolidado_trecho_coberto($manifesto, $trecho)) return null;
	}

	$saida = Array(gestor_tailwind_consolidado_tag($manifesto));
	$restante = false;
	foreach(array_merge(array_chunk(gestor_css_precompiled_ordenar($precompilados), 1), array_chunk((array)$compilados, 3)) as $folha){
		$restante = $restante || !gestor_tailwind_consolidado_trecho_coberto($manifesto, $folha[1] ?? $folha[0]);
		if($restante) $saida = array_merge($saida, $folha);
	}

	return $saida;
}

/** `<link>` do bundle. Cópia em `dist/` que não é a do manifesto (regeneração ainda não publicada) é deixada de lado. */
function gestor_tailwind_consolidado_tag($manifesto){
	global $_GESTOR;

	$caminho = 'tailwind-projeto/consolidado.css';
	$versao = $_GESTOR['asset-versions']['owners']['tailwind-projeto'] ?? substr($manifesto['css_hash'], 0, 16);
	$extra = 'data-tailwind-role="project-bundle"';

	$publicado = recursos_publicado($caminho) ? $_GESTOR['dist-manifest'][$caminho] : null;
	if($publicado !== null && ($publicado['sha1'] ?? '') !== ($manifesto['css_sha1'] ?? null)){
		return '<link rel="stylesheet" type="text/css" media="all" href="'.($_GESTOR['url-raiz'] ?? '/').$caminho.'?v='.rawurlencode($versao).'" '.$extra.' />';
	}

	return recursos_tag_css($caminho, $versao, $extra);
}

/**
 * Inclui recursos de página (CSS, CSS compilado e HTML extra head) no pipeline global.
 * Controla duplicidades via hash MD5 para evitar inclusão redundante quando múltiplos
 * blocos do mesmo widget/componente são inseridos na mesma página (req-028 / DEC-041).
 *
 * @param array $params
 * @param string $params['css']
 * @param string $params['css_precompiled']
 * @param string $params['css_precompiled_role'] Papel opcional para diagnóstico no DOM.
 * @param string $params['css_compiled']
 * @param string $params['html_extra_head']
 */
function gestor_pagina_recursos_incluir($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;

	if(!isset($_GESTOR['recursos-incluidos-hashes'])){
		$_GESTOR['recursos-incluidos-hashes'] = Array();
	}

	// 1) HTML Extra Head
	if(isset($html_extra_head) && existe($html_extra_head)){
		$hash = md5($html_extra_head);
		if(!isset($_GESTOR['recursos-incluidos-hashes'][$hash])){
			$_GESTOR['recursos-incluidos-hashes'][$hash] = true;
			$html_extra_head_formatted = preg_replace("/(^|\n)/m", "\n    ", $html_extra_head);
			$_GESTOR['html-extra-head'][] = $html_extra_head_formatted."\n";
		}
	}

	// 2) CSS Customizado
	if(isset($css) && existe($css)){
		$hash = md5($css);
		if(!isset($_GESTOR['recursos-incluidos-hashes'][$hash])){
			$_GESTOR['recursos-incluidos-hashes'][$hash] = true;
			$css_formatted = preg_replace("/(^|\n)/m", "\n        ", $css);

			// req-117: o papel viaja no DOM. A Editbar roda o Tailwind Browser NA PÁGINA PÚBLICA e
			// precisa distinguir a folha que o runtime do Tailwind gera das folhas que o PHP emitiu.
			$_GESTOR['css'][] = '<style data-c2f-css-role="authored">'."\n";
			$_GESTOR['css'][] = $css_formatted."\n";
			$_GESTOR['css'][] = '</style>'."\n";
		}
	}

	// 3) CSS pré-compilado offline (req-114)
	if(isset($css_precompiled) && existe($css_precompiled)){
		$hash = md5($css_precompiled);
		$role = (isset($css_precompiled_role) && in_array($css_precompiled_role, ['layout-precompiled','page-precompiled','resource-precompiled','dependency-precompiled'], true))
			? $css_precompiled_role
			: 'resource-precompiled';
		$repetido = isset($_GESTOR['recursos-incluidos-hashes'][$hash]);

		// REQ-430: página com o mesmo CSS do layout não pode sumir na deduplicação. A folha dela vem depois das
		// dependências e, com bundle, é a única que fica. No lugar da folha do layout resta só a ordem das camadas.
		if($repetido && $role === 'page-precompiled' && !isset($_GESTOR['recursos-incluidos-hashes']['page-precompiled:'.$hash])){
			$folha_layout = array_search(gestor_css_precompiled_tag('layout-precompiled', $css_precompiled), $_GESTOR['css-precompiled'] ?? Array(), true);
			if($folha_layout !== false){
				$tag = gestor_css_precompiled_tag('layout-precompiled', gestor_css_camadas_ordem($css_precompiled));
				gestor_tailwind_consolidado_anotar($tag, $css_precompiled);
				$_GESTOR['css-precompiled'][$folha_layout] = $tag;
			}
			$repetido = $folha_layout === false && empty($_GESTOR['tailwind-page-bundle']);
		}

		if(!$repetido){
			$_GESTOR['recursos-incluidos-hashes'][$hash] = true;
			if($role === 'page-precompiled') $_GESTOR['recursos-incluidos-hashes']['page-precompiled:'.$hash] = true;
			$tag = gestor_css_precompiled_tag($role, $css_precompiled);
			gestor_tailwind_consolidado_anotar($tag, $css_precompiled);
			$_GESTOR['css-precompiled'][] = $tag;
		}
	}

	// 4) CSS compilado pelo editor online
	if(isset($css_compiled) && existe($css_compiled)){
		$hash = md5($css_compiled);
		if(!isset($_GESTOR['recursos-incluidos-hashes'][$hash])){
			$_GESTOR['recursos-incluidos-hashes'][$hash] = true;
			$css_compiled_formatted = preg_replace("/(^|\n)/m", "\n        ", $css_compiled);

			// req-117: este é o mais crítico dos papéis. O `css_compiled` gravado contém
			// `@layer utilities` — exatamente a assinatura pela qual a captura reconhece a saída do
			// Tailwind Browser. Sem a marca, a Editbar releria o próprio valor antigo como se fosse
			// a compilação nova e a página congelaria no CSS da edição anterior.
			$_GESTOR['css-compiled'][] = '<style data-c2f-css-role="compiled">'."\n";
			gestor_tailwind_consolidado_anotar($css_compiled_formatted."\n", $css_compiled);
			$_GESTOR['css-compiled'][] = $css_compiled_formatted."\n";
			$_GESTOR['css-compiled'][] = '</style>'."\n";
		}
	}
}

/**
 * Detecta crawlers/scrapers sociais e de busca pelo User-Agent (req-109 / BATCH-109).
 *
 * O WhatsApp, o Meta, o Twitter/X e afins buscam a URL UMA vez, sem cookies e sem seguir o
 * fluxo de verificação de cookie do gestor. Qualquer `Location:` intermediário faz o preview
 * do link chegar vazio (ou com o HTML da página de cookies obrigatórios) e as tags OpenGraph
 * da página real nunca são lidas. Por isso o bootstrap precisa reconhecê-los e isentá-los.
 *
 * A comparação é por SUBSTRING em caixa baixa: os User-Agents desses robôs carregam versão,
 * URL de contato e sufixos variáveis, então casar o token é mais estável que uma lista fechada.
 *
 * Função PURA (sem dependência de $_GESTOR) para ser testável isoladamente.
 *
 * @param string|null $userAgent User-Agent da requisição ($_SERVER['HTTP_USER_AGENT']).
 * @return bool
 */
function gestor_crawler_detectar($userAgent = null, $tokensExtra = null){
	if(!is_string($userAgent)) return false;

	$userAgent = strtolower(trim($userAgent));
	if($userAgent === '') return false;

	$tokens = gestor_crawler_tokens_padrao();

	if($tokensExtra === null) $tokensExtra = gestor_crawler_tokens_extra();
	if(is_array($tokensExtra) && $tokensExtra) $tokens = array_merge($tokens, $tokensExtra);

	foreach($tokens as $token){
		$token = strtolower(trim((string)$token));
		if($token === '') continue;
		if(strpos($userAgent, $token) !== false) return true;
	}

	return false;
}

/**
 * Lista embutida de tokens de robô (req-109, ampliada no req-111 / CR-001).
 *
 * Sempre ativa. São nomes estáveis — WhatsApp, `facebookexternalhit`, Googlebot e afins não mudam
 * de identificador há anos —, então esta lista não é fonte de manutenção recorrente. O que muda com
 * o tempo entra pela lista configurável (`gestor_crawler_tokens_extra`), sem deploy.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @return array
 */
function gestor_crawler_tokens_padrao(){
	return Array(
		// Redes sociais e mensageiros — preview de link.
		'whatsapp',
		'facebookexternalhit',
		'facebookcatalog',
		'facebot',
		'meta-externalagent',
		'meta-externalfetcher',
		'instagram',
		'twitterbot',
		'linkedinbot',
		'telegrambot',
		'discordbot',
		'slackbot',
		'slack-imgproxy',
		'pinterest',
		'redditbot',
		'skypeuripreview',
		'embedly',
		'quora link preview',
		'vkshare',

		// Buscadores.
		'googlebot',
		'google-inspectiontool',
		'googleother',
		'google-extended',
		'storebot-google',
		'google-site-verification',
		'bingbot',
		'bingpreview',
		'duckduckbot',
		'yandexbot',
		'baiduspider',
		'applebot',
		'petalbot',
		'amazonbot',

		// Anúncios e auditoria de landing page (req-111 / CR-001).
		'adsbot-google',
		'mediapartners-google',
		'google-read-aloud',
		'chrome-lighthouse',
		'google page speed insights',
		'gtmetrix',
		'ahrefsbot',
		'semrushbot',
		'mj12bot',
		'dotbot',
		'screaming frog',

		// Monitoramento de disponibilidade e validadores.
		'uptimerobot',
		'pingdom',
		'statuscake',
		'better uptime',
		'w3c_validator',
		'developers.google.com/+/web/snippet',
	);
}

/**
 * Tokens adicionais definidos pelo operador em Ambiente → Configurações do Site (req-111 / CR-001).
 *
 * Desligada por padrão. Existe para o caso de um site com fluxo alto de robôs específicos: o
 * operador acrescenta o token e o efeito vale na hora, sem release do core.
 *
 * IMPORTANTE: esta lista é um COMPLEMENTO. A correção do laço de cookie (req-111) não depende de
 * reconhecer robô algum — cliente sem cookie recebe a página pública de qualquer forma. Estes
 * tokens servem ao outro uso da detecção: entregar só o `<head>` com OpenGraph em página protegida.
 *
 * @return array
 */
function gestor_crawler_tokens_extra(){
	global $_CONFIG;

	if(empty($_CONFIG['crawler-tokens-extra-ativo'])) return Array();

	$bruto = $_CONFIG['crawler-tokens-extra'] ?? '';
	if(is_array($bruto)) return array_values(array_filter(array_map('trim', $bruto), 'strlen'));

	return gestor_crawler_tokens_normalizar($bruto);
}

/**
 * Converte o texto livre da configuração numa lista de tokens.
 *
 * Aceita separação por vírgula, ponto e vírgula ou quebra de linha — o operador digita como quiser.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string $bruto
 * @return array
 */
function gestor_crawler_tokens_normalizar($bruto){
	if(is_array($bruto)) $bruto = implode(',', $bruto);
	if(!is_string($bruto) || trim($bruto) === '') return Array();

	$partes = preg_split('/[,;\r\n]+/', $bruto);
	$tokens = Array();

	foreach($partes as $parte){
		$parte = strtolower(trim($parte));
		if($parte === '') continue;
		if(in_array($parte, $tokens, true)) continue;
		$tokens[] = $parte;
	}

	return $tokens;
}

/**
 * Identifica páginas de sistema que NÃO devem receber scripts de rastreamento (req-109 / BATCH-109).
 *
 * `cookies-is-mandatory/`, as páginas de erro e as rotas internas do gestor não são conteúdo
 * do site: disparar GTM/Meta Pixel nelas polui a analítica, duplica o Pixel (`Duplicate Pixel ID`)
 * e — na página de cookies obrigatórios — provoca chamadas CAPI malformadas justamente porque o
 * ambiente de cookie ainda não está provisionado.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string $caminho Caminho da página já normalizado (`$_GESTOR['caminho-total']` com barra final).
 * @return bool
 */
function gestor_pagina_rota_sistema($caminho = ''){
	if(!is_string($caminho)) return false;

	$caminho = strtolower(trim($caminho));
	$caminho = trim($caminho, '/');

	$sistema = Array(
		'cookies-is-mandatory',
		'_gestor-cookie-verify',
		'404',
		'403',
		'500',
		'503',
	);

	foreach($sistema as $rota){
		if($caminho === $rota || strpos($caminho, $rota.'/') === 0) return true;
	}

	return false;
}

/**
 * Acesso Restrito ao Site está ligado? (req-163 / BATCH-168)
 *
 * Lê `$_CONFIG` (populado pelo `config.php`) e cai para `$_ENV`/`getenv()` — o mesmo cuidado do
 * BATCH-167: uma chave lida de um lugar só fica inerte, sem erro visível, onde aquele lugar não é
 * populado.
 *
 * @return bool
 */
function gestor_site_acesso_restrito_ativo(){
	global $_CONFIG;

	if(is_array($_CONFIG ?? null) && array_key_exists('site-restricted-access', $_CONFIG)){
		$valor = $_CONFIG['site-restricted-access'];
	} else {
		$valor = $_ENV['SITE_RESTRICTED_ACCESS'] ?? getenv('SITE_RESTRICTED_ACCESS');
	}

	return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
}

/**
 * Perfis (`id_usuarios_perfis`) autorizados pelo Acesso Restrito ao Site (req-163).
 *
 * Função PURA quando recebe o bruto; sem argumento lê a configuração corrente. Mantém apenas
 * inteiros positivos, sem repetição — a lista vem de um `.env` editável à mão.
 *
 * @param string|array|null $bruto
 * @return array Lista de ids como string.
 */
function gestor_site_acesso_restrito_perfis($bruto = null){
	global $_CONFIG;

	if($bruto === null){
		$bruto = (is_array($_CONFIG ?? null) && array_key_exists('site-restricted-profiles', $_CONFIG))
			? $_CONFIG['site-restricted-profiles']
			: ($_ENV['SITE_RESTRICTED_PROFILES'] ?? getenv('SITE_RESTRICTED_PROFILES'));
	}

	if(is_array($bruto)) $bruto = implode(',', $bruto);
	if(!is_string($bruto)) return Array();

	$ids = Array();
	foreach(preg_split('/[,;\s]+/', $bruto) as $parte){
		if(!preg_match('/^[1-9][0-9]*$/', $parte)) continue;
		if(!in_array($parte, $ids, true)) $ids[] = $parte;
	}

	return $ids;
}

/**
 * Rotas que o Acesso Restrito ao Site NUNCA bloqueia (req-163).
 *
 * - Identidade: sem elas não há como fazer o próprio login (e bloquear o `signin/` seria laço).
 * - `_api/`, `api/`, `_gateways/`: autenticam por token de máquina ou assinatura HMAC de webhook,
 *   sem cookie de sessão; bloqueá-las derrubaria integrações externas.
 * - Rotas de sistema (`cookies-is-mandatory/`, páginas de erro): o fluxo de cookie e a própria tela
 *   de recusa precisam responder.
 *
 * Arquivos estáticos e os controladores `_api`/`_gateways` já saem do `gestor_config()` antes do
 * roteador; estarem na lista é defesa em profundidade, não o mecanismo principal.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string $caminho Caminho da requisição (`$_GESTOR['caminho-total']`).
 * @return bool
 */
function gestor_site_acesso_restrito_rota_isenta($caminho = ''){
	if(!is_string($caminho)) return false;

	$normalizado = trim(strtolower(trim($caminho)), '/');

	if(gestor_pagina_rota_sistema($normalizado)) return true;

	$isentas = Array(
		// Identidade (caminhos reais do módulo perfil-usuario).
		'signin',
		'signin-2fa',
		'signout',
		'signup',
		// REQ-385: quem recebeu convite ainda não tem conta; a rota só cria com convite em vigor.
		'signup-invite',
		'social-login',
		'oauth-callback',
		'validate-user',
		'forgot-password',
		'forgot-password-confirmation',
		'redefine-password',
		'redefine-password-confirmation',
		'reset-password',
		'email-confirmation',
		// Nomes em português citados pelo intake (aliases de instalações antigas).
		'esqueci-minha-senha',
		'redefinir-senha',
		'ativacao-de-conta',
		'validar-email',
		// Máquina a máquina.
		'_api',
		'api',
		'_gateways',
	);

	foreach($isentas as $rota){
		if($normalizado === $rota || strpos($normalizado, $rota.'/') === 0) return true;
	}

	return false;
}

/**
 * Decide se um perfil entra no site restrito (req-163).
 *
 * Lista vazia = qualquer usuário logado. Perfil vazio/zero (anônimo) nunca é autorizado.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string|int $perfilId `id_usuarios_perfis` do usuário autenticado.
 * @param array $perfisAutorizados Saída de `gestor_site_acesso_restrito_perfis()`.
 * @return bool
 */
function gestor_site_acesso_restrito_perfil_autorizado($perfilId, $perfisAutorizados){
	$perfilId = trim((string)$perfilId);
	if($perfilId === '' || $perfilId === '0') return false;
	if(empty($perfisAutorizados)) return true;

	return in_array($perfilId, array_map('strval', (array)$perfisAutorizados), true);
}

/**
 * Nome do cookie do passe de navegador confiável do site restrito (req-274).
 *
 * Leva o mesmo sufixo por host dos demais cookies do gestor (`$_CONFIG['cookie-restricted-bypass']`),
 * para dois sites no mesmo domínio-pai não lerem o passe um do outro.
 *
 * @return string
 */
function gestor_site_acesso_restrito_bypass_cookie_nome(){
	global $_CONFIG;

	$nome = is_array($_CONFIG ?? null) ? (string)($_CONFIG['cookie-restricted-bypass'] ?? '') : '';

	return $nome !== '' ? $nome : '_C2F_RESTRICTED_BYPASS';
}

/**
 * Chave HMAC do passe (req-274): derivada do `USUARIO_HASH_PASSWORD`, que só existe no servidor.
 *
 * Sem segredo não há passe: devolve '' e quem chama recusa emitir e validar — um HMAC com chave
 * vazia seria forjável por qualquer um.
 *
 * @return string
 */
function gestor_site_acesso_restrito_bypass_segredo(){
	global $_CONFIG;

	$segredo = (is_array($_CONFIG ?? null) && isset($_CONFIG['usuario-hash-password']))
		? (string)$_CONFIG['usuario-hash-password']
		: (string)($_ENV['USUARIO_HASH_PASSWORD'] ?? getenv('USUARIO_HASH_PASSWORD'));

	return $segredo === '' ? '' : hash('sha256', 'c2f-restricted-bypass|'.$segredo);
}

/**
 * Salt corrente dos passes (`SITE_RESTRICTED_BYPASS_SALT`, req-274). Trocar o salt invalida todos os
 * passes já emitidos ("revogar todos os navegadores").
 *
 * @return string
 */
function gestor_site_acesso_restrito_bypass_salt(){
	global $_CONFIG;

	if(is_array($_CONFIG ?? null) && array_key_exists('site-restricted-bypass-salt', $_CONFIG)){
		return (string)$_CONFIG['site-restricted-bypass-salt'];
	}

	return (string)($_ENV['SITE_RESTRICTED_BYPASS_SALT'] ?? getenv('SITE_RESTRICTED_BYPASS_SALT'));
}

/**
 * Emite o passe de navegador confiável (req-274).
 *
 * O passe não identifica ninguém: só deixa o navegador passar pelo porteiro do site restrito como
 * visitante anônimo. Formato `base64url(v1|criado|expira|nonce).hmac`, assinado com o salt corrente.
 *
 * Função PURA quando recebe `$agora` e `$segredo`.
 *
 * @param int $validadeDias Dias de validade (1 a 365).
 * @param string|null $salt Salt corrente; null lê a configuração.
 * @param int|null $agora Timestamp de referência.
 * @param string|null $segredo Chave HMAC; null lê a configuração.
 * @return array|false ['token' => string, 'criado' => int, 'expira' => int] ou false sem segredo.
 */
function gestor_site_acesso_restrito_bypass_gerar($validadeDias = 30, $salt = null, $agora = null, $segredo = null){
	$segredo = $segredo ?? gestor_site_acesso_restrito_bypass_segredo();
	if(!is_string($segredo) || $segredo === '') return false;

	$salt = (string)($salt ?? gestor_site_acesso_restrito_bypass_salt());
	$agora = (int)($agora ?? time());
	$dias = max(1, min(365, (int)$validadeDias));
	$expira = $agora + $dias * 86400;

	$payload = 'v1|'.$agora.'|'.$expira.'|'.bin2hex(random_bytes(8));
	$assinatura = hash_hmac('sha256', $payload.'|'.$salt, $segredo);

	return Array(
		'token' => rtrim(strtr(base64_encode($payload), '+/', '-_'), '=').'.'.$assinatura,
		'criado' => $agora,
		'expira' => $expira,
	);
}

/**
 * Valida o passe de navegador confiável (req-274): assinatura, salt corrente e validade.
 *
 * Função PURA quando recebe `$agora` e `$segredo`.
 *
 * @param mixed $token Valor do cookie.
 * @param string|null $salt Salt corrente; null lê a configuração.
 * @param int|null $agora Timestamp de referência.
 * @param string|null $segredo Chave HMAC; null lê a configuração.
 * @return array|false ['criado' => int, 'expira' => int] ou false.
 */
function gestor_site_acesso_restrito_bypass_validar($token, $salt = null, $agora = null, $segredo = null){
	if(!is_string($token) || strlen($token) > 512) return false;

	$segredo = $segredo ?? gestor_site_acesso_restrito_bypass_segredo();
	if(!is_string($segredo) || $segredo === '') return false;

	$partes = explode('.', $token);
	if(count($partes) !== 2 || !preg_match('/^[a-f0-9]{64}$/', $partes[1])) return false;

	$payload = base64_decode(strtr($partes[0], '-_', '+/'), true);
	if(!is_string($payload)) return false;

	$salt = (string)($salt ?? gestor_site_acesso_restrito_bypass_salt());
	if(!hash_equals(hash_hmac('sha256', $payload.'|'.$salt, $segredo), $partes[1])) return false;

	$campos = explode('|', $payload);
	if(count($campos) !== 4 || $campos[0] !== 'v1' || !ctype_digit($campos[1]) || !ctype_digit($campos[2])) return false;

	$agora = (int)($agora ?? time());
	$criado = (int)$campos[1];
	$expira = (int)$campos[2];
	if($expira <= $agora || $criado > $agora + 300) return false;

	return Array('criado' => $criado, 'expira' => $expira);
}

/**
 * Passe válido do navegador que fez a requisição (req-274).
 *
 * @return array|false Saída de `gestor_site_acesso_restrito_bypass_validar()`.
 */
function gestor_site_acesso_restrito_bypass_atual(){
	$nome = gestor_site_acesso_restrito_bypass_cookie_nome();
	if(!isset($_COOKIE[$nome])) return false;

	return gestor_site_acesso_restrito_bypass_validar($_COOKIE[$nome]);
}

/**
 * Detecta o fallback terminal da rota de erro para impedir redirecionamento 404 -> 404.
 *
 * A pagina de erro normalmente e um recurso do banco. Se esse recurso ainda nao foi
 * sincronizado, redirecionar novamente para a mesma rota cria um loop HTTP infinito.
 *
 * @param int|string $codigo Codigo HTTP em processamento.
 * @param mixed $caminho Caminho atual recebido pelo roteador.
 * @return bool
 */
function gestor_roteador_erro_terminal($codigo, $caminho = ''){
	if((int)$codigo !== 404 || !is_string($caminho)) return false;

	return trim(strtolower(trim($caminho)), '/') === '404';
}

/**
 * Retorna o status HTTP que deve ser preservado ao renderizar uma pagina de erro existente.
 *
 * @param mixed $caminho Caminho da pagina encontrada pelo roteador.
 * @return int|null Status HTTP explicito ou null para paginas comuns.
 */
function gestor_roteador_pagina_status_http($caminho = ''){
	return gestor_roteador_erro_terminal(404, $caminho) ? 404 : null;
}

/**
 * req-268: a página é pública (`paginas.sem_permissao`)? Função PURA.
 *
 * Só `1` abre a página. O banco devolve a coluna como texto, e `existe('0')` é verdadeiro: com o
 * teste antigo, `"without_permission": false` gravado como `0` deixava a página aberta a qualquer
 * visitante. `NULL`, vazio e `0` exigem login — o mesmo critério do sitemap (`sitemap.php`).
 *
 * @param mixed $valor Valor da coluna `sem_permissao`.
 * @return bool true quando a página dispensa login.
 */
function gestor_pagina_sem_permissao($valor){
	if(is_bool($valor)) return $valor;
	if(is_int($valor)) return $valor === 1;
	if(!is_string($valor)) return false;

	return trim($valor) === '1';
}

/** req-275: nome da variável de sessão com as páginas liberadas pelo link direto privado. */
const GESTOR_PAGINAS_LIBERADAS_SESSAO = 'paginas-liberadas-link-privado';

/**
 * req-275: a página é visível publicamente (`paginas.visivel`)? Função PURA.
 *
 * Ao contrário do `sem_permissao`, o padrão é visível: só `0` esconde. Assim `NULL` (instalação antes da
 * migração) e vazio mantêm o comportamento antigo.
 *
 * @param mixed $valor Valor da coluna `visivel`.
 * @return bool
 */
function gestor_pagina_visivel($valor){
	if(is_bool($valor)) return $valor;
	if(is_int($valor)) return $valor !== 0;
	if(!is_string($valor)) return true;

	return trim($valor) !== '0';
}

/**
 * req-275: cláusula das listagens públicas (sitemap, índices) que deixa de fora as páginas não visíveis.
 *
 * Vazia enquanto a coluna não existe (instalação antes da migração), para a listagem não quebrar.
 *
 * @param string $alias Alias da tabela `paginas` na consulta (`p`), ou vazio.
 * @return string Trecho começando por " AND ", ou ''.
 */
function gestor_paginas_sql_visiveis($alias = ''){
	static $existe = null;
	if($existe === null){
		gestor_incluir_biblioteca('banco');
		$existe = function_exists('banco_campo_existe') && banco_campo_existe('visivel', 'paginas');
	}
	if(!$existe) return '';

	$coluna = ($alias !== '' ? $alias.'.' : '').'visivel';

	return " AND (".$coluna." IS NULL OR ".$coluna."<>0)";
}

/** req-275: hash novo do link direto privado (32 hex). */
function gestor_pagina_hash_gerar(){
	return bin2hex(random_bytes(16));
}

/** req-275: o valor tem o formato de um hash de link privado? Função PURA. */
function gestor_pagina_hash_valido($hash){
	return is_string($hash) && preg_match('/^[a-f0-9]{32}$/', $hash) === 1;
}

/**
 * req-275: link absoluto da página com o acesso privado (`?acesso=<hash>`). Função PURA.
 *
 * @param string $urlFull URL do site com barra final (`$_GESTOR['url-full']`).
 * @param string $caminho Caminho da página (`paginas.caminho`).
 * @param string $hash `paginas.hash_privado`.
 * @param string $prefixoIdioma Prefixo do idioma (`en/`), vazio no idioma padrão.
 * @return string '' sem hash válido.
 */
function gestor_pagina_link_privado($urlFull, $caminho, $hash, $prefixoIdioma = ''){
	if(!gestor_pagina_hash_valido($hash)) return '';

	$caminho = trim((string)$caminho, '/');
	$base = rtrim((string)$urlFull, '/').'/'.trim((string)$prefixoIdioma, '/');
	$base = rtrim($base, '/').'/';

	return $base.($caminho !== '' ? $caminho.'/' : '').'?acesso='.$hash;
}

/**
 * req-275: decide se uma página não visível abre para esta requisição. Função PURA.
 *
 * Abre quando o `?acesso=` confere com o hash (e então a página entra na sessão), quando a página já foi
 * liberada nesta sessão, ou para quem administra páginas.
 *
 * @param array $pagina Linha de `paginas` com `visivel`, `hash_privado` e `id`.
 * @param mixed $acesso Valor de `?acesso=`.
 * @param array $liberadas Ids liberados na sessão.
 * @param bool $gerencia Usuário logado com acesso a `admin-paginas` ou `publisher-pages`.
 * @return array ['permitido' => bool, 'liberar' => bool]
 */
function gestor_pagina_acesso_privado($pagina, $acesso, $liberadas, $gerencia){
	if(gestor_pagina_visivel($pagina['visivel'] ?? null)) return Array('permitido' => true, 'liberar' => false);

	$hash = (string)($pagina['hash_privado'] ?? '');
	if(gestor_pagina_hash_valido($hash) && is_string($acesso) && hash_equals($hash, strtolower(trim($acesso)))){
		return Array('permitido' => true, 'liberar' => true);
	}

	$id = (string)($pagina['id'] ?? '');
	if($id !== '' && is_array($liberadas) && in_array($id, array_map('strval', $liberadas), true)){
		return Array('permitido' => true, 'liberar' => false);
	}

	return Array('permitido' => (bool)$gerencia, 'liberar' => false);
}

/**
 * REQ-131 (site): a requisição é o painel (`dashboard`), destino de toda recusa de módulo? Função PURA.
 *
 * `gestor_permissao()` usa isto para não redirecionar o painel para ele mesmo (laço de 302).
 *
 * @param mixed $modulo Módulo da rota atual.
 * @param mixed $caminho Caminho da requisição.
 * @return bool
 */
function gestor_permissao_rota_painel($modulo, $caminho){
	if(is_string($modulo) && $modulo === 'dashboard') return true;

	return is_string($caminho) && trim($caminho, '/') === 'dashboard';
}

/**
 * REQ-298: escolhe a primeira página inicial que o usuário pode abrir. Função PURA.
 *
 * Perfil sem o painel (comum em perfis de equipe) recebia toda recusa em `dashboard/`, que também
 * era recusado. A escolha segue a ordem do menu; `perfil-usuario` só vale como último recurso, porque
 * todo membro de equipe o recebe e ele não é uma tela de trabalho.
 *
 * @param array $permitidos Ids dos módulos liberados ao usuário.
 * @param array $ordem Ids dos módulos na ordem do menu.
 * @param array $paginas Linhas com `modulo` e `caminho` das páginas raiz.
 * @return string Caminho relativo com barra final, ou vazio quando nada serve.
 */
function gestor_permissao_rota_inicial_escolher(array $permitidos, array $ordem, array $paginas){
	if(in_array('dashboard', $permitidos, true)) return 'dashboard/';

	$caminhos = Array();

	foreach($paginas as $pagina){
		$modulo = (string)($pagina['modulo'] ?? '');
		$caminho = trim((string)($pagina['caminho'] ?? ''), '/');

		if($modulo === '' || $caminho === '') continue;

		// A página cujo caminho é o próprio módulo vence as demais páginas raiz dele (ex.: a
		// página pública `anamnese-paciente/` não é a entrada do módulo `anamnese`).
		if(!isset($caminhos[$modulo]) || $caminho === $modulo) $caminhos[$modulo] = $caminho.'/';
	}

	$candidatos = array_merge(array_values(array_diff($ordem, Array('perfil-usuario'))), Array('perfil-usuario'));

	foreach($candidatos as $modulo){
		if(in_array($modulo, $permitidos, true) && isset($caminhos[$modulo])) return $caminhos[$modulo];
	}

	return '';
}

/**
 * REQ-298: remove do layout os blocos de módulos que o usuário não pode abrir. Função PURA.
 *
 * Layouts de projeto trazem atalhos fixos (assinatura, configurações da conta) fora do menu montado
 * pelo perfil. Um bloco entre `<!-- c2f-modulo:ID < -->` e `<!-- c2f-modulo:ID > -->` só fica quando
 * `$permitido(ID)` devolve true. A recusa de acesso continua no roteador: isto só evita o atalho.
 *
 * @param string $html Página montada.
 * @param callable $permitido Recebe o id do módulo e devolve bool.
 * @return string
 */
function gestor_pagina_blocos_por_modulo($html, callable $permitido){
	if(strpos((string)$html, '<!-- c2f-modulo:') === false) return (string)$html;

	$decisoes = Array();

	return (string)preg_replace_callback(
		'/<!-- c2f-modulo:([a-z0-9_-]+) < -->(.*?)<!-- c2f-modulo:\1 > -->/is',
		function($m) use ($permitido, &$decisoes){
			if(!isset($decisoes[$m[1]])) $decisoes[$m[1]] = (bool)$permitido($m[1]);

			return $decisoes[$m[1]] ? $m[2] : '';
		},
		(string)$html
	);
}

/**
 * Registra um redirecionamento 301 de um caminho liberado por uma página (F10 do review 2026-08-15).
 *
 * Antes daqui, `admin-paginas` e `publisher-pages` traziam o mesmo bloco duplicado, com dedup por
 * `WHERE caminho='…'` — sem página nem idioma. Duas consequências:
 *
 * 1. **Caminho reciclado aponta para a página errada.** Se `/promo/` foi liberado pela página X e
 *    depois assumido pela página Y, ao renomear Y o `if(!$ja_existe)` pulava a gravação e `/promo/`
 *    continuava redirecionando para X — silenciosamente, porque o único `log_disco` do bloco cobria
 *    outro ramo.
 * 2. **Só o primeiro idioma ganhava 301.** `paginas_301` não tem coluna `language` e o `caminho`
 *    gravado é agnóstico de idioma, então a linha do pt-br bloqueava a do en para a MESMA página.
 *
 * A dedup passa a ser por par (`caminho`, `id_paginas`): a repetição A → B → A → B continua sem
 * gerar linha nova, os dois idiomas convivem, e caminho reciclado gera uma linha por dona. Quem
 * desempata na leitura é `gestor_roteador_301()`, que prefere o registro mais recente que resolva
 * para uma página ativa no idioma corrente.
 *
 * @param int|string $id_paginas Id NUMÉRICO da página que liberou o caminho.
 * @param string $caminho Caminho antigo.
 * @return bool True quando uma linha foi inserida.
 */
function gestor_pagina_301_registrar($id_paginas, $caminho){
	$caminho = trim((string)$caminho);
	$id_paginas = (int)$id_paginas;

	if($caminho === '' || $id_paginas <= 0) return false;

	$ja_existe = banco_select_name
	(
		banco_campos_virgulas(Array('id_paginas_301')),
		"paginas_301",
		"WHERE caminho='".banco_escape_field($caminho)."'"
		." AND id_paginas='".$id_paginas."'"
	);

	if($ja_existe) return false;

	$campos = Array(
		Array('id_paginas', $id_paginas, null),
		Array('caminho', $caminho, null),
		Array('data_criacao', 'NOW()', true),
	);

	banco_insert_name($campos, "paginas_301");

	return true;
}

/**
 * Monta as metatags OpenGraph do `<head>` (req-109 / BATCH-109).
 *
 * Os valores vêm de `$_GESTOR['pagina#og']` quando a página define metadados próprios (o CRUD
 * dessas colunas é escopo do req-110) e caem, de forma graciosa, para o nome da página, o
 * `site-name` do `config.php` e o banner/logo padrão do projeto. Nenhuma tag é emitida com valor
 * vazio: um `og:image` vazio faz o WhatsApp exibir o card sem imagem em vez de usar o fallback.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param array $params
 * @param string $params['title']       Título da página.
 * @param string $params['description'] Descrição/resumo.
 * @param string $params['image']       URL absoluta da imagem de compartilhamento.
 * @param string $params['image_width'] Largura da imagem em px (REQ-303; omitida sem imagem).
 * @param string $params['image_height'] Altura da imagem em px (REQ-303).
 * @param string $params['image_type']  Tipo MIME da imagem, ex.: `image/webp` (REQ-303).
 * @param string $params['url']         URL canônica da página.
 * @param string $params['site_name']   Nome do site.
 * @param string $params['type']        Tipo OpenGraph (padrão `website`).
 * @param bool   $params['twitter']     Emite também o par mínimo de Twitter Cards (padrão true).
 * @return array Lista de tags `<meta …>`.
 */
function gestor_open_graph_tags($params = false){
	$valores = is_array($params) ? $params : Array();

	// REQ-303: as propriedades estruturadas da imagem vêm logo depois de `og:image`; é assim que
	// WhatsApp e Meta associam largura, altura e tipo à imagem certa.
	$campos = Array(
		'og:title'        => (string)($valores['title'] ?? ''),
		'og:description'  => (string)($valores['description'] ?? ''),
		'og:image'        => (string)($valores['image'] ?? ''),
		'og:image:width'  => (string)($valores['image_width'] ?? ''),
		'og:image:height' => (string)($valores['image_height'] ?? ''),
		'og:image:type'   => (string)($valores['image_type'] ?? ''),
		'og:url'          => (string)($valores['url'] ?? ''),
		'og:site_name'    => (string)($valores['site_name'] ?? ''),
		'og:type'         => (string)($valores['type'] ?? 'website'),
	);

	$tags = Array();
	$temImagem = false;

	foreach($campos as $propriedade => $conteudo){
		$conteudo = trim(preg_replace('/\s+/', ' ', $conteudo));
		if($conteudo === '') continue;

		// Sem imagem, largura/altura/tipo não descrevem nada.
		if(strpos($propriedade, 'og:image:') === 0 && !$temImagem) continue;

		if($propriedade === 'og:image') $temImagem = true;

		$tags[] = '<meta property="'.$propriedade.'" content="'.htmlspecialchars($conteudo, ENT_QUOTES, 'UTF-8').'">';
	}

	// Twitter/X não lê `og:title` sem o `twitter:card`; o restante ele herda do OpenGraph.
	$twitter = !isset($valores['twitter']) || $valores['twitter'];

	if($twitter && $tags){
		$tags[] = '<meta name="twitter:card" content="'.($temImagem ? 'summary_large_image' : 'summary').'">';
	}

	return $tags;
}

/**
 * Converte a URL da imagem OpenGraph no arquivo físico do próprio site (REQ-303).
 *
 * Só resolve imagens servidas pelo próprio host. O prefixo de idioma (`en/`, `pt-br/`) é ignorado,
 * porque o roteador entrega o mesmo arquivo com ou sem ele. Caminho com `..` é recusado.
 *
 * Função PURA (não lê disco).
 *
 * @param string $url     URL absoluta ou relativa da imagem.
 * @param string $base    URL base do site sem idioma (`url-full-http-sem-lang`).
 * @param array  $raizes  Mapa prefixo público => pasta física, ex.: ['assets/' => '/x/gestor/assets/'].
 * @param array  $idiomas Códigos de idioma que podem aparecer como primeiro segmento.
 * @return string Caminho físico, ou '' quando a imagem não é local.
 */
function gestor_open_graph_imagem_arquivo($url, $base, $raizes = Array(), $idiomas = Array()){
	$url = trim((string)$url);
	$base = rtrim(trim((string)$base), '/').'/';
	if($url === '' || $base === '/' || !is_array($raizes) || !$raizes) return '';

	$caminho = preg_replace('/[?#].*$/s', '', $url);

	if(preg_match('#^(https?:)?//#i', $caminho)){
		$hostBase = strtolower((string)parse_url($base, PHP_URL_HOST));
		$hostImagem = strtolower((string)parse_url((preg_match('#^//#', $caminho) ? 'https:' : '').$caminho, PHP_URL_HOST));
		if($hostBase === '' || $hostBase !== $hostImagem) return '';
		$caminho = (string)parse_url((preg_match('#^//#', $caminho) ? 'https:' : '').$caminho, PHP_URL_PATH);
	}

	// Instalação em subpasta: `/sub/assets/x.webp` com base `https://host/sub/`.
	$caminho = ltrim(rawurldecode($caminho), '/');
	$prefixoBase = trim((string)parse_url($base, PHP_URL_PATH), '/');
	if($prefixoBase !== '' && strpos($caminho, $prefixoBase.'/') === 0) $caminho = substr($caminho, strlen($prefixoBase) + 1);
	if($caminho === '' || preg_match('#(^|/)\.\.(/|$)#', $caminho)) return '';

	$segmentos = explode('/', $caminho);
	if(count($segmentos) > 1 && in_array(strtolower($segmentos[0]), array_map('strtolower', (array)$idiomas), true)){
		array_shift($segmentos);
		$caminho = implode('/', $segmentos);
	}

	foreach($raizes as $prefixo => $pasta){
		$prefixo = trim((string)$prefixo, '/').'/';
		if(strpos($caminho, $prefixo) !== 0 || (string)$pasta === '') continue;
		return rtrim((string)$pasta, '/\\').'/'.substr($caminho, strlen($prefixo));
	}

	return '';
}

/**
 * Lê largura, altura e tipo MIME de uma imagem local para o OpenGraph (REQ-303).
 *
 * Só lê o cabeçalho do arquivo (`getimagesize`); não converte nem redimensiona nada.
 * Aceita apenas os formatos que os leitores de preview conhecem.
 *
 * @param string $arquivo Caminho físico.
 * @return array ['width' => int, 'height' => int, 'type' => string] ou [] quando não dá para ler.
 */
function gestor_open_graph_imagem_info($arquivo){
	$arquivo = (string)$arquivo;
	if($arquivo === '' || !is_file($arquivo) || !is_readable($arquivo)) return Array();

	$info = @getimagesize($arquivo);
	if(!is_array($info) || empty($info[0]) || empty($info[1])) return Array();

	$tipo = strtolower((string)($info['mime'] ?? ''));
	if(!in_array($tipo, Array('image/webp', 'image/png', 'image/jpeg', 'image/gif'), true)) return Array();

	return Array('width' => (int)$info[0], 'height' => (int)$info[1], 'type' => $tipo);
}

/**
 * Monta a URL canônica da página (REQ-303).
 *
 * - Sem querystring nem fragmento.
 * - O idioma padrão não leva prefixo (`/pt-br/docs/` e `/docs/` apontam para `/docs/`); os demais
 *   levam (`/en/docs/`).
 * - Barra final em toda página; só quem termina numa extensão de arquivo e não tinha barra fica sem.
 *
 * Função PURA.
 *
 * @param array $params
 * @param string $params['base']             URL base sem idioma (`url-full-http-sem-lang`).
 * @param string $params['path']             Caminho da página, já sem o prefixo de idioma (`caminho-total`).
 * @param string $params['language']         Idioma da página.
 * @param string $params['default_language'] Idioma padrão do site.
 * @return string URL canônica, ou '' sem base válida.
 */
function gestor_canonical_url($params = false){
	$v = is_array($params) ? $params : Array();

	$base = trim((string)($v['base'] ?? ''));
	if(!preg_match('#^https?://[^/]+#i', $base)) return '';
	$base = rtrim($base, '/').'/';

	$bruto = preg_replace('/[?#].*$/s', '', (string)($v['path'] ?? ''));
	$terminaComBarra = substr($bruto, -1) === '/';
	$caminho = trim(preg_replace('#/+#', '/', $bruto), '/');

	$idioma = strtolower(trim((string)($v['language'] ?? ''), '/'));
	$padrao = strtolower(trim((string)($v['default_language'] ?? ''), '/'));
	$prefixo = ($idioma !== '' && $idioma !== $padrao) ? $idioma.'/' : '';

	$url = $base.$prefixo.$caminho;
	if($caminho !== '' && ($terminaComBarra || !preg_match('/\.[a-z0-9]{1,8}$/i', $caminho))) $url .= '/';

	return $url;
}

/** URL canônica da página resolvida, mantendo a grafia cadastrada no banco (REQ-303). */
function gestor_canonical_dados(){
	global $_GESTOR;

	return gestor_canonical_url(Array(
		'base' => (string)($_GESTOR['url-full-http-sem-lang'] ?? ''),
		'path' => (string)($_GESTOR['pagina#caminho'] ?? $_GESTOR['caminho-total'] ?? ''),
		'language' => (string)($_GESTOR['linguagem-codigo'] ?? ''),
		'default_language' => (string)($_GESTOR['linguagem-padrao'] ?? ''),
	));
}

/**
 * Detecta se um HTML já traz `<link rel="canonical">` (REQ-303), para o core não duplicar a tag.
 *
 * @param string|array $html
 * @return bool
 */
function gestor_canonical_existe($html){
	if(is_array($html)) $html = implode("\n", $html);
	if(!is_string($html) || $html === '') return false;

	return (bool)preg_match('/<link\b[^>]*\brel\s*=\s*("|\')?\s*canonical\b/i', $html);
}

/** Resolve páginas publicadas por ID e consulta o caminho somente para idiomas sem par. */
function gestor_pagina_traducoes(string $id, string $caminho, string $idiomaAtual, array $idiomas, string $padrao, string $base): array {
	$idiomas = array_values(array_unique(array_filter(array_map('trim', $idiomas), 'strlen')));
	if(count($idiomas) < 2) return Array();

	$buscar = static function(string $campo, string $valor, array $idiomasAlvo): array {
		$idiomasSql = "'".implode("','", array_map('banco_escape_field', $idiomasAlvo))."'";
		$registros = banco_select_name(
			banco_campos_virgulas(Array('language', 'caminho')),
			'paginas',
			"WHERE ".$campo."='".banco_escape_field($valor)."'"
			." AND language IN (".$idiomasSql.") AND status='A'"
			." AND tipo IN ('sistema','pagina') AND visivel=1"
			." AND (data_publicacao_inicio IS NULL OR data_publicacao_inicio <= NOW())"
			." AND (data_publicacao_fim IS NULL OR data_publicacao_fim >= NOW())"
		);
		$porIdioma = Array();
		foreach($registros ?: Array() as $registro){
			$porIdioma[$registro['language']][] = $registro['caminho'];
		}
		return $porIdioma;
	};

	$porId = $id !== '' ? $buscar('id', $id, $idiomas) : Array();
	$caminhos = Array();
	foreach($porId as $idioma => $opcoes){
		if(count($opcoes) === 1) $caminhos[$idioma] = $opcoes[0];
	}
	$faltantes = array_diff($idiomas, array_keys($caminhos));
	if($faltantes && $caminho !== ''){
		foreach($buscar('caminho', $caminho, $faltantes) as $idioma => $opcoes){
			if(count($opcoes) === 1) $caminhos[$idioma] = $opcoes[0];
		}
	}

	$urls = Array();
	foreach($idiomas as $idioma){
		if(!isset($caminhos[$idioma])) continue;
		$url = gestor_canonical_url(Array(
			'base' => $base,
			'path' => $caminhos[$idioma],
			'language' => $idioma,
			'default_language' => $padrao,
		));
		if($url !== '') $urls[$idioma] = $url;
	}
	// Um endereço resolvido no idioma solicitado pode usar um fallback de conteúdo e não ter URL própria.
	if(!isset($urls[$idiomaAtual]) || $caminhos[$idiomaAtual] !== $caminho) return Array();
	return $urls;
}

/** Acrescenta os idiomas ainda ausentes no HTML fornecido pelo layout ou pela página. */
function gestor_pagina_hreflang_tags(array $urls, string $html): array {
	if(count($urls) < 2) return Array();

	preg_match_all('~<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', $html, $links);
	foreach($links[0] as $link){
		preg_match_all('~\s+([\w:-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~', $link, $atributos, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
		$valores = Array();
		foreach($atributos as $atributo){
			$valores[strtolower($atributo[1])] = strtolower(trim($atributo[2] ?? $atributo[3] ?? $atributo[4]));
		}
		if(isset($valores['hreflang']) && in_array('alternate', preg_split('/\s+/', $valores['rel'] ?? ''), true)){
			unset($urls[$valores['hreflang']]);
		}
	}

	$tags = Array();
	foreach($urls as $idioma => $url){
		$tags[] = '<link rel="alternate" hreflang="'.htmlspecialchars($idioma, ENT_QUOTES, 'UTF-8')
			.'" href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">';
	}
	return $tags;
}

/**
 * Decide o desfecho da verificação de cookie do navegador (req-111 / CR-001).
 *
 * Extraída de `gestor_cookie_verificacao()` para ser testável: o laço de redirecionamento que essa
 * regra evita foi um defeito MEDIDO em produção, e a diretriz de blindagem de bugs pede um teste
 * que falhe se ele voltar.
 *
 * Desfechos:
 *  - `ignorar`      — nada a fazer (robô, ou cookie já presente).
 *  - `emitir`       — emite o `Set-Cookie` e SEGUE renderizando a página pedida.
 *  - `redirecionar` — emite o cookie e faz o round-trip por `_gestor-cookie-verify/`.
 *
 * A regra decisiva contra o laço: numa ROTA DE SISTEMA nunca se redireciona. A
 * `cookies-is-mandatory/` é uma página como qualquer outra e, ao ser renderizada, reentra nesta
 * verificação — sem esta trava, a tela que existe para explicar o problema fica presa nele.
 *
 * Função PURA (sem $_GESTOR, $_COOKIE ou headers) para ser testável isoladamente.
 *
 * @param array $params
 * @param bool   $params['crawler']       Requisição identificada como robô.
 * @param bool   $params['tem_cookie']    Já existe cookie de verificação ou de autenticação.
 * @param bool   $params['exigir_sessao'] Fluxo que precisa PROVAR o cookie (login/cadastro).
 * @param string $params['caminho']       Caminho da requisição corrente.
 * @return string
 */
function gestor_cookie_verificacao_desfecho($params = false){
	$p = is_array($params) ? $params : Array();

	if(!empty($p['crawler'])) return 'ignorar';
	if(!empty($p['tem_cookie'])) return 'ignorar';

	// Trava anti-laço: rota de sistema emite o cookie, mas nunca redireciona.
	if(gestor_pagina_rota_sistema((string)($p['caminho'] ?? ''))) return 'emitir';

	if(empty($p['exigir_sessao'])) return 'emitir';

	return 'redirecionar';
}

/**
 * Extrai os metadados OpenGraph gravados no registro da página (req-110 / BATCH-110).
 *
 * Devolve apenas as chaves REALMENTE preenchidas: `gestor_open_graph_dados()` trata chave ausente
 * como "usar o fallback", enquanto uma chave presente e vazia venceria o nome da página.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param array $pagina Linha da tabela `paginas`.
 * @return array
 */
function gestor_pagina_og_do_registro($pagina = Array()){
	if(!is_array($pagina)) return Array();

	$mapa = Array(
		'og_titulo' => 'title',
		'og_descricao' => 'description',
		'imagem_destaque' => 'image',
		// req-112: meta tags clássicas viajam no mesmo pacote, com chaves próprias.
		'meta_descricao' => 'meta_description',
		'meta_keywords' => 'meta_keywords',
	);

	$og = Array();

	foreach($mapa as $coluna => $chave){
		if(!isset($pagina[$coluna])) continue;

		$valor = trim((string)$pagina[$coluna]);
		if($valor === '') continue;

		$og[$chave] = $valor;
	}

	return $og;
}

/**
 * Monta as meta tags clássicas de SEO do `<head>` (req-112 / BATCH-112).
 *
 * Complementa o OpenGraph, não o substitui: buscador lê `description`/`keywords`, rede social lê
 * `og:*`. Um site pode querer textos diferentes para cada público, então são campos separados.
 *
 * `keywords` só é emitida quando há valor — nenhum buscador relevante a usa para ranquear há anos, e
 * emitir a tag vazia é ruído puro.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param array $params
 * @param string $params['description']
 * @param string $params['keywords'] Lista separada por vírgula.
 * @return array Lista de tags `<meta …>`.
 */
function gestor_meta_seo_tags($params = false){
	$valores = is_array($params) ? $params : Array();
	$tags = Array();

	$descricao = trim(preg_replace('/\s+/', ' ', (string)($valores['description'] ?? '')));
	if($descricao !== ''){
		$tags[] = '<meta name="description" content="'.htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8').'">';
	}

	$keywords = gestor_meta_keywords_normalizar($valores['keywords'] ?? '');
	if($keywords !== ''){
		$tags[] = '<meta name="keywords" content="'.htmlspecialchars($keywords, ENT_QUOTES, 'UTF-8').'">';
	}

	return $tags;
}

/**
 * Normaliza a lista de palavras-chave digitada pelo usuário (req-112 / BATCH-112).
 *
 * Aceita vírgula, ponto e vírgula ou quebra de linha; devolve separado por `, `, sem duplicatas,
 * sem entradas vazias e preservando a caixa original (marca própria pode ter maiúscula).
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string|array $bruto
 * @return string
 */
function gestor_meta_keywords_normalizar($bruto){
	if(is_array($bruto)) $bruto = implode(',', $bruto);
	if(!is_string($bruto) || trim($bruto) === '') return '';

	$partes = preg_split('/[,;\r\n]+/', $bruto);
	$palavras = Array();
	$vistas = Array();

	foreach($partes as $parte){
		$parte = trim(preg_replace('/\s+/', ' ', $parte));
		if($parte === '') continue;

		$chave = mb_strtolower($parte, 'UTF-8');
		if(isset($vistas[$chave])) continue;

		$vistas[$chave] = true;
		$palavras[] = $parte;
	}

	return implode(', ', $palavras);
}

/**
 * Detecta se um HTML já traz metatags de descrição/keywords próprias (req-112 / BATCH-112).
 *
 * Mesmo cuidado do OpenGraph: página ou layout que já traga a sua não recebe a do core — duas
 * `description` fazem o buscador escolher arbitrariamente.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string|array $html
 * @return bool
 */
function gestor_meta_seo_existe($html){
	if(is_array($html)) $html = implode("\n", $html);
	if(!is_string($html) || $html === '') return false;

	return (bool)preg_match('/name\s*=\s*("|\')description\1/i', $html);
}

/**
 * Detecta se um HTML já traz metatags OpenGraph próprias (req-109 / BATCH-109).
 *
 * Layouts e páginas antigos podem trazer OpenGraph gravado à mão no `html_extra_head`. Nesse caso
 * o core não injeta o seu conjunto — duas tags `og:title` fazem o scraper escolher arbitrariamente.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string|array $html HTML (ou lista de trechos) já enfileirado para o `<head>`.
 * @return bool
 */
function gestor_open_graph_existe($html){
	if(is_array($html)) $html = implode("\n", $html);
	if(!is_string($html) || $html === '') return false;

	return (bool)preg_match('/property\s*=\s*("|\')og:(title|image|description)\1/i', $html);
}

/**
 * Detecta se um HTML de página usa o motor de exibição PDF.js (req-096 / BATCH-096).
 *
 * O Editor HTML grava o motor B como o contêiner `<div class="conn2flow-pdfjs" data-pdf-src="…">`.
 * A detecção é feita sobre o HTML final (depois dos widgets) para que os assets do PDF.js sejam
 * incluídos apenas nas páginas que realmente possuem um leitor — nunca em todo o site.
 *
 * Função PURA (sem dependência de $_GESTOR) para ser testável isoladamente.
 *
 * @param string $html HTML da página já montada.
 * @return bool
 */
function gestor_pdf_viewer_detectar($html){
	if(!is_string($html) || $html === '') return false;
	if(strpos($html,'conn2flow-pdfjs') === false) return false;

	// Compara TOKEN por TOKEN do atributo class. Uma checagem por substring (ou por \b) daria falso
	// positivo em classes derivadas como `conn2flow-pdfjs-legacy`, incluindo assets sem necessidade.
	if(!preg_match_all('/class\s*=\s*("|\')([^"\']*)\1/i', $html, $matches, PREG_SET_ORDER)) return false;

	foreach($matches as $match){
		$classes = preg_split('/\s+/', trim($match[2]));

		if($classes && in_array('conn2flow-pdfjs', $classes, true)) return true;
	}

	return false;
}

/**
 * Tags de inclusão dos assets do motor PDF.js (req-096 / BATCH-096).
 *
 * A biblioteca vem da CDN (mesma estratégia do CodeMirror no Editor HTML) e o inicializador é um
 * asset de core servido por `interface/pdf-viewer.js`.
 *
 * Função PURA para ser testável isoladamente.
 *
 * @param string $urlRaiz Raiz pública do projeto ($_GESTOR['url-raiz']).
 * @param string $versao Versão do sistema, usada para cache-bust.
 * @return array Lista de tags <script>.
 */
function gestor_pdf_viewer_assets($urlRaiz = '', $versao = ''){
	return Array(
		'<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>',
		'<script src="'.$urlRaiz.'interface/pdf-viewer.js?v='.$versao.'"></script>',
	);
}

/**
 * Classes efetivamente usadas no markup (BATCH-144 / req-141).
 *
 * Base da auditoria de cobertura: comparar o que o HTML PEDE com o que o CSS entregue DEFINE é a
 * única medida direta de "a página chegou estilizada?". Foi assim que se mediu 47% das classes sem
 * CSS em `/artigos/teste-de-pagina/` — número que nenhum log do sistema mostrava.
 *
 * Função PURA (testável).
 *
 * @param string $html HTML da página ou do recurso.
 * @return array Lista de classes distintas, sem repetição.
 */
function gestor_css_classes_usadas($html){
	if(!is_string($html) || $html === '') return Array();

	if(!preg_match_all('/class\s*=\s*("|\')([^"\']*)\1/i', $html, $matches, PREG_SET_ORDER)) return Array();

	$classes = Array();
	foreach($matches as $match){
		foreach(preg_split('/\s+/', trim($match[2])) as $classe){
			if($classe === '') continue;
			// Marcadores de template (`@[[VAR]]@`, `[[item#x]]`, `{{x}}`, `#x#`) entram no
			// HTML antes da substituição e contariam como descoberta falsa.
			if(strpos($classe, '[') !== false || strpos($classe, '{') !== false || strpos($classe, '@') !== false || preg_match('/^#[a-z0-9_-]+#$/i', $classe)) continue;
			$classes[$classe] = true;
		}
	}

	return array_keys($classes);
}

/**
 * Classes definidas por uma folha de estilo (BATCH-144 / req-141).
 *
 * O Tailwind escapa os caracteres especiais do seletor (`.md\:flex`, `.w-1\/2`), então a comparação
 * com o HTML exige desescapar — sem isso toda utility com variante apareceria como descoberta.
 *
 * Função PURA (testável).
 *
 * @param string $css CSS concatenado das folhas entregues.
 * @return array Lista de classes distintas definidas.
 */
function gestor_css_classes_definidas($css){
	if(!is_string($css) || $css === '') return Array();

	if(!preg_match_all('/\.((?:[A-Za-z0-9_-]|\\\\.)+)/', $css, $matches)) return Array();

	$classes = Array();
	foreach($matches[1] as $bruto){
		$classe = preg_replace('/\\\\(.)/', '$1', $bruto);
		if($classe === '' || $classe === null) continue;
		$classes[$classe] = true;
	}

	return array_keys($classes);
}

/**
 * Classes que o HTML usa e nenhuma folha define (BATCH-144 / req-141).
 *
 * É o sintoma que o operador vê como "quebrou o layout": a classe existe no markup, o navegador não
 * encontra regra nenhuma para ela e o elemento cai no estilo padrão.
 *
 * Função PURA (testável).
 *
 * @param string $html HTML entregue.
 * @param string $css CSS entregue.
 * @return array Classes sem definição, em ordem estável.
 */
function gestor_css_classes_descobertas($html, $css){
	$usadas = gestor_css_classes_usadas($html);
	if(!$usadas) return Array();

	$definidas = array_flip(gestor_css_classes_definidas($css));

	// `group` e `peer` são MARCADORES de variante: existem para que `group-hover:*` e `peer-checked:*`
	// tenham um ancestral/irmão a que se referir, e o Tailwind não emite regra própria para elas. Sem
	// esta exceção, toda página que usa `group` sem nenhuma variante correspondente aparece como
	// defeituosa — ruído que faz a métrica acusar piora onde nada piorou.
	$marcadores = Array('group' => true, 'peer' => true);

	$descobertas = Array();
	foreach($usadas as $classe){
		if(isset($marcadores[$classe])) continue;
		if(!isset($definidas[$classe])) $descobertas[] = $classe;
	}

	sort($descobertas);

	return $descobertas;
}

/**
 * Classes de estilo embutidas em código PHP/JS (BATCH-144 / req-141).
 *
 * A norma do projeto é que PHP e JavaScript não carreguem HTML nem classe: o markup vive em
 * COMPONENTES, lidos pelo gestor e incluídos onde for preciso. Quando o código monta classe em
 * runtime (`classList.add('w-0','bg-slate-300')`), o compilador não a encontra pelo HTML — e a
 * saída era declarar o próprio arquivo em `tailwind_sources`, uma lista MANUAL que, esquecida,
 * derruba o estilo em silêncio. Medido no acervo: 40 recursos apoiados nessa declaração, todos do
 * `perfil-usuario`, o mesmo módulo que quebrava a cada atualização de sistema.
 *
 * Esta função encontra a dívida para que ela possa ser eliminada, em vez de administrada.
 *
 * Função PURA (testável).
 *
 * @param string $codigo Conteúdo de um arquivo PHP ou JS.
 * @return array Classes distintas encontradas, em ordem estável.
 */
function gestor_css_classes_em_codigo($codigo){
	if(!is_string($codigo) || $codigo === '') return Array();

	$classes = Array();

	// 1) `class="..."` literal dentro de string de código.
	if(preg_match_all('/class\s*=\s*\\\\?["\']([^"\']*)["\']/i', $codigo, $m)){
		foreach($m[1] as $lista){
			foreach(preg_split('/\s+/', trim($lista)) as $classe){
				if($classe !== '') $classes[$classe] = true;
			}
		}
	}

	// 2) `classList.add('a','b')` / `remove` / `toggle` — o padrão que o JS usa para estado visual.
	//    Em `toggle(classe, condicao)` só o PRIMEIRO argumento é classe: o segundo é a condição, e
	//    lê-lo como classe inventava nomes que não existem (`data-perfil-painel` veio daí).
	if(preg_match_all('/classList\.(add|remove|toggle)\s*\(([^)]*)\)/i', $codigo, $m, PREG_SET_ORDER)){
		foreach($m as $ocorrencia){
			$metodo = strtolower($ocorrencia[1]);
			if(!preg_match_all('/["\']([^"\']+)["\']/', $ocorrencia[2], $itens)) continue;

			$encontradas = ($metodo === 'toggle') ? array_slice($itens[1], 0, 1) : $itens[1];
			foreach($encontradas as $classe){
				$classe = trim($classe);
				if($classe !== '') $classes[$classe] = true;
			}
		}
	}

	// 3) `className = 'a b'` (atribuição direta).
	if(preg_match_all('/className\s*=\s*["\']([^"\']*)["\']/i', $codigo, $m)){
		foreach($m[1] as $lista){
			foreach(preg_split('/\s+/', trim($lista)) as $classe){
				if($classe !== '') $classes[$classe] = true;
			}
		}
	}

	$classes = array_keys($classes);
	sort($classes);

	return $classes;
}

/**
 * Assinatura de procedência do CSS derivado (BATCH-144 / req-141 / CR-002).
 *
 * `html` e `css` são AUTORIA; `css_precompiled` e `css_compiled` são DERIVADOS dela. O sistema
 * tratava os quatro como campos independentes, escritos por três produtores em momentos diferentes
 * (compilador offline, editor online e política de atualização do deploy) — e nenhum registrava de
 * QUE entrada o CSS tinha sido derivado. Sem isso é impossível saber se o conjunto é coerente, e o
 * runtime entrega HTML de uma origem com CSS de outra sem emitir erro nenhum.
 *
 * A assinatura fecha esse buraco: quem gera o derivado carimba as entradas que usou; quem consome
 * recalcula e compara. Divergiu, o derivado está STALE — e isso vira informação, não surpresa.
 *
 * O baseline entra no cálculo porque o `css_compiled` gravado é um DELTA contra a cascata vigente:
 * recompilar o layout muda o que o delta precisa conter, mesmo que o HTML da página não mude.
 *
 * Função PURA (testável): não toca em `$_GESTOR`, banco ou disco.
 *
 * O COMPILADOR entra no cálculo desde a req-156. O build offline sempre carimbou a versão do
 * Tailwind no seu fingerprint (`tailwind_recursos_fingerprint()`), mas o derivado gravado ONLINE não
 * carregava essa identidade — e a assimetria tem consequência medida: a página `teste-de-pagina`
 * servia um `css_compiled` do Tailwind v3 (sem `@layer`, gradiente interpolado em sRGB) por cima de
 * um layout pré-compilado em v4.3.0 (`@layer`, interpolação em oklab). Como HTML, CSS e baseline não
 * mudaram desde a migração de major, a assinatura antiga classificaria o par como íntegro e o
 * `css:rebuild` nunca o tocaria. Onze das dezenove páginas Tailwind daquele projeto estavam assim.
 *
 * Função PURA (testável): não toca em `$_GESTOR`, banco ou disco.
 *
 * @param array $params
 * @param string $params['html'] HTML autoral do recurso.
 * @param string $params['css'] CSS autoral do recurso.
 * @param string $params['baseline'] Cascata sob a qual o derivado foi gerado (CSS do layout).
 * @param string $params['compilador'] Versão do Tailwind que gerou o derivado.
 * @return string Assinatura versionada, ou string vazia quando não há autoria nenhuma.
 */
function gestor_css_procedencia_assinatura($params = false){
	$html = '';
	$css = '';
	$baseline = '';
	$compilador = '';

	if(is_array($params)){
		$html = isset($params['html']) ? (string)$params['html'] : '';
		$css = isset($params['css']) ? (string)$params['css'] : '';
		$baseline = isset($params['baseline']) ? (string)$params['baseline'] : '';
		$compilador = isset($params['compilador']) ? (string)$params['compilador'] : '';
	}

	// Recurso sem autoria nenhuma não tem o que assinar: devolver um hash aqui faria um registro
	// vazio parecer íntegro.
	if($html === '' && $css === '') return '';

	// O separador não pode ocorrer no conteúdo, senão mover bytes de um campo para o outro daria a
	// mesma assinatura (`ab`+`c` colidindo com `a`+`bc`).
	$partes = Array(sha1($html), sha1($css), sha1($baseline), sha1($compilador));

	// O prefixo de versão permite trocar o algoritmo depois sem confundir assinatura antiga com
	// divergência real: quem lê sabe por qual regra cada uma foi calculada. `v2` acrescentou o
	// compilador — e é de propósito que toda assinatura `v1` deixe de casar: o acervo carimbado sob
	// a major anterior PRECISA ser reprocessado, e é o `css:rebuild` (que já opera sobre o que está
	// stale) quem faz isso, sem migração de dados nem edição manual de banco.
	return 'v2:'.sha1(implode("\x1f", $partes));
}

/**
 * Versão do compilador Tailwind vigente, para a assinatura de procedência (req-156).
 *
 * Sai do registro de assets externos, que desde a req-156 é a fonte única do número — o mesmo que
 * governa o `@tailwindcss/browser` do editor e da Editbar. Assim "o que compilou o derivado" e "o
 * que compila agora" são lidos do mesmo lugar, e trocar a major invalida o acervo por consequência
 * automática, não por alguém lembrar.
 *
 * @return string Versão, ou string vazia quando o registro não está disponível.
 */
function gestor_css_compilador_versao(){
	global $_GESTOR;

	if(!function_exists('assets_externos_registro') && !empty($_GESTOR['bibliotecas-path'])){
		$caminho = $_GESTOR['bibliotecas-path'].'assets-externos.php';
		if(is_file($caminho)) require_once($caminho);
	}

	if(!function_exists('assets_externos_registro')) return '';

	$registro = assets_externos_registro();

	return (string)($registro['tailwindcss-browser']['versao'] ?? '');
}

/**
 * Par `campo=valor` da procedência, pronto para entrar num INSERT/UPDATE de recurso (req-141).
 *
 * Todo módulo que grava recurso (`admin-paginas`, `admin-layouts`, `admin-componentes`,
 * `admin-templates`, `publisher-pages`) precisa carimbar a procedência do que gravou — senão o
 * recurso nasce sem assinatura, conta como stale para sempre e a auditoria nunca zera.
 *
 * Resolve o baseline sozinho a partir do layout, porque é essa a cascata sob a qual o CSS do recurso
 * vale: recompilar o layout depois passa a invalidar este carimbo, que é exatamente o sinal que
 * faltava quando "mexi no layout e a página ficou com o CSS antigo".
 *
 * Devolve string vazia quando não há o que assinar ou quando a coluna ainda não existe no schema —
 * assim o chamador pode concatenar sem checar nada.
 *
 * @param string $html HTML autoral que está sendo gravado.
 * @param string $css CSS autoral que está sendo gravado.
 * @param string $layout_id Layout do recurso; vazio para layouts (eles SÃO a base).
 * @param string $tabela Tabela de destino, para checar a coluna.
 * @return string Assinatura, ou string vazia.
 */
function gestor_css_procedencia_para_recurso($html, $css, $layout_id = '', $tabela = 'paginas'){
	global $_GESTOR;

	// `gestor_schema_campo_existe()` é a checagem canônica do core: faz cache por tabela.campo e
	// engole exceção de driver. Chamar `banco_campo_existe()` direto aqui repetiria um SHOW COLUMNS a
	// cada gravação e deixaria um erro de conexão derrubar o salvamento inteiro por causa do carimbo.
	if(!function_exists('gestor_schema_campo_existe') || !gestor_schema_campo_existe('css_source_hash', $tabela)) return '';

	$baseline = '';

	if(is_scalar($layout_id) && trim((string)$layout_id) !== ''){
		$layout = banco_select(Array(
			'unico' => true,
			'tabela' => 'layouts',
			'campos' => Array('css_precompiled'),
			'extra' => "WHERE id='".banco_escape_field((string)$layout_id)."'"
				.' AND language="'.$_GESTOR['linguagem-codigo'].'" AND status!="D"',
		));

		if($layout && is_array($layout) && isset($layout['css_precompiled'])){
			$baseline = (string)$layout['css_precompiled'];
		}
	}

	return gestor_css_procedencia_assinatura(Array(
		'html' => (string)$html,
		'css' => (string)$css,
		'baseline' => $baseline,
		// req-156: quem gera o derivado carimba também COM O QUE gerou.
		'compilador' => gestor_css_compilador_versao(),
	));
}

/**
 * O CSS derivado corresponde à autoria vigente? (BATCH-144 / req-141)
 *
 * Assinatura AUSENTE devolve `false` deliberadamente: todo o acervo gravado antes desta mudança não
 * tem carimbo, e tratá-lo como íntegro esconderia exatamente o que este mecanismo existe para
 * revelar. Quem chama decide o que fazer com um stale (logar, regenerar, avisar) — aqui só se
 * responde a pergunta.
 *
 * Função PURA (testável).
 *
 * @param string $assinaturaGravada Valor da coluna `css_source_hash`.
 * @param array $params Mesmas entradas de gestor_css_procedencia_assinatura().
 * @return bool true quando o derivado corresponde à autoria.
 */
function gestor_css_procedencia_valida($assinaturaGravada, $params = false){
	$assinaturaGravada = trim((string)$assinaturaGravada);
	if($assinaturaGravada === '') return false;

	$atual = gestor_css_procedencia_assinatura($params);
	if($atual === '') return false;

	return hash_equals($atual, $assinaturaGravada);
}


/** Monta a condição agrupada de IDs usada pela inclusão múltipla de componentes. */
function gestor_componente_ids_condicao($ids, $escape = null){
	if($escape === null) $escape = 'banco_escape_field';
	$condicoes = Array();

	foreach((array)$ids as $id){
		if(!is_scalar($id) || (string)$id === '') continue;
		$condicoes[(string)$id] = "id='".call_user_func($escape, (string)$id)."'";
	}

	return $condicoes ? '('.implode(' OR ', array_values($condicoes)).')' : '';
}

/**
 * Renderiza um componente HTML/CSS dinâmico.
 *
 * Busca e processa componentes do banco de dados com suporte a:
 * - Substituição de variáveis do sistema
 * - CSS compilado e inline
 * - HTML extra para <head>
 * - Componentes únicos ou múltiplos (array de IDs)
 * - Módulos extras para variáveis
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função.
 * @param string $params['id'] ID descritivo do componente (ou array de IDs).
 * @param int $params['id_componentes'] ID numérico do componente (alternativa ao 'id').
 * @param string $params['modulo'] Módulo específico (opcional).
 * @param bool $params['return_css'] Se true, retorna array ['html' => ..., 'css' => ...], senão string HTML.
 * @param array $params['modulosExtra'] Módulos extras para busca de variáveis.
 * @param string $params['linguagem'] Código do idioma (padrão: idioma atual).
 *
 * @return string|array|false HTML do componente ou array com HTML+CSS, ou false se não encontrado.
 */
function gestor_componente($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;

	$lang = (isset($linguagem) ? (string)$linguagem : (string)$_GESTOR['linguagem-codigo']);
	$lang_sql = banco_escape_field($lang);
	$modulo_sql = isset($modulo) ? banco_escape_field((string)$modulo) : null;
	$return_css_ativo = !empty($return_css);
	
	// ===== Parâmetros
	
	// Obrigatórios
	
	// id - String|Array - Identificador(es) descritivo do componente. (É obrigatório OU id OU id_componentes)
	// id_componentes - Int - Identificador numérico do componente no banco de dados. (É obrigatório OU id OU id_componentes)

	// Opcionais
	
	// modulo - String - Identificador descritivo do módulo.
	// return_css - Bool - Se ativo retorna Array com HTML e CSS, senão retorna String com o HTML do componente.
	// modulosExtra - Array - Se definido, incluir módulos extras para procura automática de variáveis nestes módulos.
	// linguagem - String - Código do idioma (padrão: idioma atual).
	
	// ===== 
	
	if(isset($modulosExtra)){
		gestor_pagina_variaveis_modulos(Array(
			'modulosExtra' => $modulosExtra,
		));
	}
	
	$componentes = false;
	
	if(isset($id_componentes)){
		$componentes = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
				'html',
				'css',
				'css_precompiled',
				'css_compiled',
				'html_extra_head',
				'modulo',
			))
			,
			"componentes",
			"WHERE id_componentes=".(int)$id_componentes
			." AND language='".$lang_sql."'"
			.(isset($modulo) ? " AND modulo='".$modulo_sql."'" : "")
		);
	}
	
	if(isset($id)){
		switch(gettype($id)){
			case 'array':
				$return_array = true;
				$ids = gestor_componente_ids_condicao($id);
				
				if(existe($ids)){
					$componentes = banco_select_name
					(
						banco_campos_virgulas(Array(
							'id',
							'html',
							'css',
							'css_precompiled',
							'css_compiled',
							'html_extra_head',
							'modulo',
						))
						,
						"componentes",
						"WHERE ".$ids
						." AND language='".$lang_sql."'"
						.(isset($modulo) ? " AND modulo='".$modulo_sql."'" : "")
					);
				}
			break;
			default:
				$componentes = banco_select_name
				(
					banco_campos_virgulas(Array(
						'id',
						'html',
						'css',
						'css_precompiled',
						'css_compiled',
						'html_extra_head',
						'modulo',
					))
					,
					"componentes",
					"WHERE id='".banco_escape_field((string)$id)."'"
					." AND language='".$lang_sql."'"
					.(isset($modulo) ? " AND modulo='".$modulo_sql."'" : "")
				);
		}
	}
	
	if(isset($return_array)){
		if($componentes){
			$return = Array();
			
			foreach($componentes as $componente){
				$id = $componente['id'];
				$modulo = $componente['modulo'];
				gestor_variaveis_modulo_declarar($modulo);

				if(!empty($_GESTOR['development-env'])){
					if(existe($modulo)){
						$html_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/components/'.$id.'/'.$id.'.html';
						$css_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/components/'.$id.'/'.$id.'.css';
						$css_precompiled_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/components/'.$id.'/'.$id.'.precompiled.css';
					} else {
						$html_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/components/'.$id.'/'.$id.'.html';
						$css_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/components/'.$id.'/'.$id.'.css';
						$css_precompiled_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/components/'.$id.'/'.$id.'.precompiled.css';
					}

					$html = (file_exists($html_path)) ? file_get_contents($html_path) : '';
					$css = (file_exists($css_path)) ? file_get_contents($css_path) : '';
					$css_precompiled = (file_exists($css_precompiled_path)) ? file_get_contents($css_precompiled_path) : ($componente['css_precompiled'] ?? '');
				} else {
					$html = $componente['html'];
					$css = $componente['css'];
					$css_precompiled = $componente['css_precompiled'] ?? '';
				}
				
				$html_extra_head = $componente['html_extra_head'];
				$css_compiled = $componente['css_compiled'];
				
				if($return_css_ativo){
					$return[$id] = Array(
						'html' => $html,
						'html_extra_head' => $html_extra_head,
						'css' => $css,
						'css_precompiled' => $css_precompiled,
						'css_compiled' => $css_compiled,
					);
				} else {
					gestor_pagina_recursos_incluir(Array(
						'css' => $css,
						'css_precompiled' => $css_precompiled,
						'css_precompiled_role' => 'resource-precompiled',
						'css_compiled' => $css_compiled,
						'html_extra_head' => $html_extra_head,
					));

					$return[$id] = Array(
						'html' => $html,
					);
				}
			}
			
			return $return;
		} else {
			return Array();
		}
	} else {
		if($componentes){
			$id = $componentes[0]['id'];
			$modulo = $componentes[0]['modulo'];
			gestor_variaveis_modulo_declarar($modulo);

			if(!empty($_GESTOR['development-env'])){
				if(existe($modulo)){
					$html_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/components/'.$id.'/'.$id.'.html';
					$css_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/components/'.$id.'/'.$id.'.css';
					$css_precompiled_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/components/'.$id.'/'.$id.'.precompiled.css';
				} else {
					$html_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/components/'.$id.'/'.$id.'.html';
					$css_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/components/'.$id.'/'.$id.'.css';
					$css_precompiled_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/components/'.$id.'/'.$id.'.precompiled.css';
				}

				$html = (file_exists($html_path)) ? file_get_contents($html_path) : '';
				$css = (file_exists($css_path)) ? file_get_contents($css_path) : '';
				$css_precompiled = (file_exists($css_precompiled_path)) ? file_get_contents($css_precompiled_path) : ($componentes[0]['css_precompiled'] ?? '');
			} else {
				$html = $componentes[0]['html'];
				$css = $componentes[0]['css'];
				$css_precompiled = $componentes[0]['css_precompiled'] ?? '';
			}
			
			$css_compiled = $componentes[0]['css_compiled'];
			$html_extra_head = $componentes[0]['html_extra_head'];

			if($return_css_ativo){
				return Array(
					'html' => $html,
					'css' => $css,
					'html_extra_head' => $html_extra_head,
					'css_precompiled' => $css_precompiled,
					'css_compiled' => $css_compiled,
				);
			} else {
				gestor_pagina_recursos_incluir(Array(
					'css' => $css,
					'css_precompiled' => $css_precompiled,
					'css_precompiled_role' => 'resource-precompiled',
					'css_compiled' => $css_compiled,
					'html_extra_head' => $html_extra_head,
				));

				return $html;
			}
		} else {
			return '';
		}
	}
}

/**
 * Renderiza um layout HTML/CSS completo da página.
 *
 * Busca e processa layouts do banco de dados com suporte a:
 * - Estrutura HTML completa (<!DOCTYPE>, <html>, <head>, <body>)
 * - CSS compilado e frameworks CSS
 * - Substituição de variáveis do sistema
 * - Layout padrão se não encontrado
 * - Layouts únicos ou múltiplos (array de IDs)
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função.
 * @param string $params['id'] ID descritivo do layout (ou array de IDs).
 * @param int $params['id_layouts'] ID numérico do layout (alternativa ao 'id').
 * @param bool $params['return_css'] Se true, retorna array ['html' => ..., 'css' => ...], senão string HTML.
 * @param array $params['modulosExtra'] Módulos extras para busca de variáveis.
 *
 * @return string|array|false HTML do layout ou array com HTML+CSS, ou false se não encontrado.
 */
function gestor_layout($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	// Obrigatórios
	
	// id - String|Array - Identificador(es) descritivo do layout. (É obrigatório OU id OU id_layouts)
	// id_layouts - Int - Identificador numérico do layout no banco de dados. (É obrigatório OU id OU id_layouts)

	// Opcionais
	
	// return_css - Bool - Se ativo retorna Array com HTML e CSS, senão retorna String com o HTML do layout.
	// modulosExtra - Array - Se definido, incluir módulos extras para procura automática de variáveis nestes módulos.
	
	// ===== 

	$layoutHTMLIfNoExists = '<!DOCTYPE html>
<html>
<head>
    <!-- pagina#titulo -->
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- pagina#css -->
    <!-- pagina#js -->
</head>
<body>
    @[[pagina#corpo]]@
</body>
</html>';
	
	if(isset($modulosExtra)){
		gestor_pagina_variaveis_modulos(Array(
			'modulosExtra' => $modulosExtra,
		));
	}
	
	$lang = $_GESTOR['linguagem-codigo'];
	$layouts = false;
	
	if(isset($id_layouts)){
		$layouts = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
				'html',
				'css',
				'css_precompiled',
				'css_compiled',
				'framework_css',
				'plugin',
				'modulo',
			))
			,
			"layouts",
			"WHERE id_layouts='".$id_layouts."'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
		);
	}
	
	if(isset($id)){
		switch(gettype($id)){
			case 'array':
				$return_array = true;
				$ids = '';
				foreach($id as $i){
					$ids .= (existe($ids) ? ' OR ' : '') .  "id='".$i."'";
				}
				
				if(existe($ids)){
					$layouts = banco_select_name
					(
						banco_campos_virgulas(Array(
							'id',
							'html',
							'css',
							'css_precompiled',
							'css_compiled',
							'framework_css',
							'plugin',
							'modulo',
						))
						,
						"layouts",
						"WHERE ".$ids
						." AND language='".$_GESTOR['linguagem-codigo']."'"
					);
				}
			break;
			default:
				$layouts = banco_select_name
				(
					banco_campos_virgulas(Array(
						'id',
						'html',
						'css',
						'css_precompiled',
						'css_compiled',
						'framework_css',
						'plugin',
						'modulo',
					))
					,
					"layouts",
					"WHERE id='".$id."'"
					." AND language='".$_GESTOR['linguagem-codigo']."'"
				);
		}
	}
	
	if(isset($return_array)){
		if($layouts){
			$return = Array();
			
			foreach($layouts as $layout){
				$id = $layout['id'];
				$modulo = $layout['modulo'];
				gestor_variaveis_modulo_declarar($modulo);
				$plugin = $layout['plugin'];
				$framework_css = $layout['framework_css'];

				$_GESTOR['layout#framework_css'] = $framework_css;

				if($_GESTOR['development-env']){
					if(existe($modulo)){
						if(existe($plugin)){
							$html_path = $_GESTOR['plugins-path'].$plugin.'/modules/'.$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.html';
							$css_path = $_GESTOR['plugins-path'].$plugin.'/modules/'.$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.css';
							$css_precompiled_path = $_GESTOR['plugins-path'].$plugin.'/modules/'.$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.precompiled.css';
						} else {
							$html_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.html';
							$css_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.css';
							$css_precompiled_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.precompiled.css';
						}
					} else {
						$html_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.html';
						$css_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.css';
						$css_precompiled_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.precompiled.css';
					}

					$html = (file_exists($html_path)) ? file_get_contents($html_path) : '';
					$css = (file_exists($css_path)) ? file_get_contents($css_path) : '';
					$css_precompiled = (file_exists($css_precompiled_path)) ? file_get_contents($css_precompiled_path) : ($layout['css_precompiled'] ?? '');
				} else {
					$html = $layout['html'];
					$css = $layout['css'];
					$css_precompiled = $layout['css_precompiled'] ?? '';
				}
				
				$css_compiled = $layout['css_compiled'];

				if(isset($return_css)){
					$return[$id] = Array(
						'html' => $html,
						'css' => $css,
						'css_precompiled' => $css_precompiled,
						'css_compiled' => $css_compiled,
						'framework_css' => $framework_css,
					);
				} else {
					// F4 do review de 2026-08-15: sem papel declarado, o pré-compilado caía no default
					// `resource-precompiled` e ia para o FIM da ordem, depois das dependências e da
					// página. Como o CSS de layout carrega theme, base e Preflight, isso invertia a
					// cascata. (O review descreveu estes dois pontos como "includes de template"; eles
					// são de `gestor_layout()`, então o papel correto é `layout-precompiled`.)
					gestor_pagina_recursos_incluir(Array(
						'css' => $css,
						'css_precompiled' => $css_precompiled,
						'css_precompiled_role' => 'layout-precompiled',
						'css_compiled' => $css_compiled,
					));
					
					$return[$id] = Array(
						'html' => $html,
						'framework_css' => $framework_css,
					);
				}
			}
			
			return $return;
		} else {
			return Array();
		}
	} else {
		if($layouts){
			$id = $layouts[0]['id'];
			$modulo = $layouts[0]['modulo'];
			gestor_variaveis_modulo_declarar($modulo);
			$plugin = $layouts[0]['plugin'];

			if($_GESTOR['development-env']){
				if(existe($modulo)){
					if(existe($plugin)){
						$html_path = $_GESTOR['plugins-path'].$plugin.'/modules/'.$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.html';
						$css_path = $_GESTOR['plugins-path'].$plugin.'/modules/'.$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.css';
						$css_precompiled_path = $_GESTOR['plugins-path'].$plugin.'/modules/'.$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.precompiled.css';
					} else {
						$html_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.html';
						$css_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.css';
						$css_precompiled_path = $_GESTOR['modulos-path'].$modulo.'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.precompiled.css';
					}
				} else {
					$html_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.html';
					$css_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.css';
					$css_precompiled_path = $_GESTOR['ROOT_PATH'].'/resources/'.$lang.'/layouts/'.$id.'/'.$id.'.precompiled.css';
				}

				$html = (file_exists($html_path)) ? file_get_contents($html_path) : '';
				$css = (file_exists($css_path)) ? file_get_contents($css_path) : '';
				$css_precompiled = (file_exists($css_precompiled_path)) ? file_get_contents($css_precompiled_path) : ($layouts[0]['css_precompiled'] ?? '');
			} else {
				$html = $layouts[0]['html'];
				$css = $layouts[0]['css'];
				$css_precompiled = $layouts[0]['css_precompiled'] ?? '';
			}
			
			$css_compiled = $layouts[0]['css_compiled'];
			$framework_css = $layouts[0]['framework_css'];

			$_GESTOR['layout#framework_css'] = $framework_css;
			
			if(isset($return_css)){
				return Array(
					'html' => $html,
					'css' => $css,
					'css_precompiled' => $css_precompiled,
					'css_compiled' => $css_compiled,
					'framework_css' => $framework_css,
				);
			} else {
				// F4 do review de 2026-08-15: mesmo motivo do bloco acima — este também é layout.
				gestor_pagina_recursos_incluir(Array(
					'css' => $css,
					'css_precompiled' => $css_precompiled,
					'css_precompiled_role' => 'layout-precompiled',
					'css_compiled' => $css_compiled,
				));
				
				return $html;
			}
		} else {
			if(isset($return_css)){
				return Array(
					'html' => $layoutHTMLIfNoExists,
					'css' => '',
				);
			} else {
				return $layoutHTMLIfNoExists;
			}
		}
	}
}

/**
 * Inclui todas as bibliotecas do sistema.
 *
 * Carrega automaticamente todos os arquivos PHP da pasta bibliotecas,
 * exceto o próprio arquivo gestor.php para evitar recursão.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 * @return void
 */
function gestor_incluir_bibliotecas(){
	global $_GESTOR;
	
	$bibliotecas = $_GESTOR['modulo#'.$_GESTOR['modulo-id']]['bibliotecas'];
	
	if($bibliotecas){
		foreach($bibliotecas as $biblioteca){
			$_GESTOR['bibliotecas-inseridas'][$biblioteca] = true;
			$caminhos = $_GESTOR['bibliotecas-dados'][$biblioteca];
			
			if($caminhos)
			foreach($caminhos as $caminho){
				require_once($_GESTOR['bibliotecas-path'].$caminho);
			}
		}
	}
}

/**
 * Inclui uma biblioteca específica do sistema.
 *
 * Carrega arquivo PHP da pasta bibliotecas usando require_once
 * para evitar inclusões duplicadas.
 *
 * @param string $biblioteca Nome do arquivo da biblioteca (sem .php).
 * @return void
 */
function gestor_incluir_biblioteca($biblioteca){
	global $_GESTOR;
	
	if(isset($biblioteca)){
		switch(gettype($biblioteca)){
			case 'array':
				foreach($biblioteca as $bi){
					if(isset($_GESTOR['bibliotecas-inseridas'][$bi])){
						continue;
					}
					
					$caminhos = $_GESTOR['bibliotecas-dados'][$bi];
					
					if($caminhos){
						$_GESTOR['bibliotecas-inseridas'][$bi] = true;
						
						foreach($caminhos as $caminho){
							require_once($_GESTOR['bibliotecas-path'].$caminho);
						}
					}
				}
			break;
			default:
				if(isset($_GESTOR['bibliotecas-inseridas'][$biblioteca])){
					return;
				}
				
				$caminhos = $_GESTOR['bibliotecas-dados'][$biblioteca];
				
				if($caminhos){
					$_GESTOR['bibliotecas-inseridas'][$biblioteca] = true;
					
					foreach($caminhos as $caminho){
						require_once($_GESTOR['bibliotecas-path'].$caminho);
					}
				}
		}
	}
}

/**
 * Obtém variáveis do sistema por módulo e idioma.
 *
 * Busca variáveis armazenadas no banco de dados com cache em memória.
 * Suporta busca individual ou conjunto completo de variáveis de um módulo.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função.
 * @param string $params['modulo'] Módulo do sistema (padrão: '_global_').
 * @param string $params['id'] Identificador único da variável (obrigatório se não usar 'conjunto').
 * @param bool $params['conjunto'] Se true, retorna todas as variáveis do módulo.
 * @param string $params['padrao'] Filtro de padrão regex para IDs (requer 'conjunto').
 * @param bool $params['reset'] Se true, força releitura do banco de dados.
 *
 * @return string|array Valor da variável, array de variáveis (se conjunto), ou string vazia.
 */
function gestor_variaveis($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	// modulo - String - Opcional - Módulo do sistema do valor.
	// id - String - Obrigatório - Identificador único do valor.
	// conjunto - Bool - Opcional - Se definido retornar todos os valores do módulo.
	// padrao - String - Opcional - Só funciona se conjunto for definido. Se informado filtrar com esse valor que contêm nos ids das linguagens.
	// reset - Bool - Opcional - Reler banco de dados.
	
	// ===== 
	
	// ===== Procedimentos de inicialização
	
	if(!isset($_GESTOR['variaveis'])){
		$_GESTOR['variaveis'] = Array();
	}

	// ===== Definir módulo padrão se não informado para global.

	if(!isset($modulo)){
		$modulo = '_global_';
	}
	
	// ===== Buscar no banco de dados caso não tenha sido ainda lido na sessão.
	
	if(!isset($_GESTOR['variaveis'][$modulo]) || isset($reset)){
		$variaveis = banco_select_name
		(
			banco_campos_virgulas(Array(
				'id',
				'valor',
			))
			,
			"variaveis",
			"WHERE language='".banco_escape_field($_GESTOR['linguagem-codigo'])."'"
			.($modulo == '_global_' ? " AND modulo IS NULL" : " AND modulo='".banco_escape_field($modulo)."'")
		);
		
		if($variaveis){
			foreach($variaveis as $li){
				$_GESTOR['variaveis'][$modulo][$li['id']] = $li['valor'];
			}
		}
	}
	
	// ===== Se conjunto definido filtrar se existir padrao e retornar o conjunto, senão retornar valor pontual.
	
	if(isset($conjunto)){
		if(isset($_GESTOR['variaveis'][$modulo])){
			if(isset($padrao)){
				$linguagens_aux = $_GESTOR['variaveis'][$modulo];
				$linguagens = Array();
				
				foreach($linguagens_aux as $id_aux => $linguagem_aux){
					if(preg_match('/'.preg_quote($padrao).'/i', $id_aux) > 0){
						$linguagens[$id_aux] = $linguagem_aux;
					}
				}
				
				return $linguagens;
			} else {
				return $_GESTOR['variaveis'][$modulo];
			}
		} else {
			return Array();
		}
	} else {
		return (isset($_GESTOR['variaveis'][$modulo][$id]) ? $_GESTOR['variaveis'][$modulo][$id] : '' );
	}
}

/**
 * REQ-438: o texto entre os marcadores pode ser id de variável? Função PURA.
 *
 * O texto vem da página pronta: trecho de JavaScript ou texto de visitante também chega aqui. A recusa só evita consulta
 * à toa; a proteção da consulta é o escape. O painel não limita os caracteres do id, então só sai o que nenhum id conhecido usa:
 * aspas, barra invertida, caractere de controle, texto fora de UTF-8 e mais que os 255 caracteres da coluna.
 *
 * @param mixed $id
 * @return bool
 */
function gestor_variavel_id_valido($id){
	return is_scalar($id) && preg_match('/^[^\x00-\x1F\x7F\'"\\\\]{1,255}$/Du', (string)$id) === 1;
}

/**
 * Declara que a página em montagem usa os textos deste módulo: o dono da página, do layout, de um componente ou de um widget.
 *
 * @param mixed $modulo
 * @return void
 */
function gestor_variaveis_modulo_declarar($modulo){
	global $_GESTOR;

	if(is_string($modulo) && $modulo !== '') $_GESTOR['variaveis-modulos-declarados'][$modulo] = true;
}

/** O módulo guarda configuração ou estado do servidor, e não textos? O prefixo `_` é dos grupos do sistema. Função PURA. */
function gestor_variavel_modulo_interno($modulo){
	return strncmp((string)$modulo, '_', 1) === 0
		|| in_array((string)$modulo, Array('sistema', 'comunicacao', 'comunicacao-configuracoes', 'google-recaptcha'), true);
}

/**
 * O valor tem forma de credencial? Função PURA.
 *
 * Proteção complementar, sem garantia: reconhece os formatos comuns e deixa passar o que não conhece (senha curta ou com espaço, por
 * exemplo). Quem protege é a regra de origem. Segredo não se guarda em variável de texto: use o `.env` ou a tela de Ambiente.
 *
 * - pelo valor, com qualquer id: chave privada e prefixos que os serviços usam só em segredo (`sk-`, `SG.` e `EAA`, curtos, pedem também maiúscula, minúscula e número);
 * - pelo id (senha, segredo, token, webhook…) junto com o valor: objeto JSON ou sequência longa sem espaço, com número.
 *
 * Rótulo, frase com `{campo}`, data, e-mail, telefone, caminho, arquivo, endereço e chave pública não entram.
 */
function gestor_variavel_credencial($id, $valor){
	$valor = trim((string)$valor);
	if($valor === '') return false;

	if(preg_match('/^(?:\{.*)?-----BEGIN [A-Z ]*PRIVATE KEY-----/s', $valor) === 1
		|| preg_match('~^(?:[sr]k_(?:live|test)_|whsec_|gh[opsur]_|github_pat_|glpat-|npm_|xox[abeprs]-|ya29\.|GOCSPX-|\$aact_|APP_USR-\d{10,}-)[\w.\-+/=:$]{16,}$~D', $valor) === 1 && preg_match('/[0-9]/', $valor) === 1
		|| preg_match('~^(?:sk-|SG\.|EAA)(?=[^a-z]*[a-z])(?=[^A-Z]*[A-Z])(?=[^0-9]*[0-9])[\w.\-+/=:$]{16,}$~D', $valor) === 1
		|| preg_match('~^https://(?:hooks\.slack\.com/services|discord(?:app)?\.com/api/webhooks)/\S+$~D', $valor) === 1) return true;

	// `clientSecret` e `smtp_pass` viram `client-secret` e `smtp-pass`.
	$id = strtolower(str_replace('_', '-', (string)preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', (string)$id)));
	$tem = static fn($palavras) => preg_match('/(?:^|[^a-z0-9])(?:'.$palavras.')(?:$|[^a-z0-9])/', $id) === 1;
	$forte = $tem('secret|secrets|secreta|segredo|senha|password|passwd|passphrase|clientsecret|private-key|chave-privada');
	if(!$forte && !$tem('pass|pwd|token|tokens|apitoken|accesstoken|webhook|webhooks|api-key|apikey|chave-api|access-key')) return false;
	// Chave feita para aparecer na página.
	if(!$forte && ($tem('site-key|sitekey|public|publica|publishable|maps') || preg_match('/^(?:pk_|AIza)/', $valor) === 1)) return false;

	if(strncmp($valor, '{', 1) === 0) return is_array($json = json_decode($valor, true)) && $json !== Array();

	if(preg_match('/^[^\s<>{}\[\]()"\']{16,}$/Du', $valor) !== 1 || preg_match('/[0-9]/', $valor) !== 1) return false;
	if(strncmp($valor, '/', 1) === 0 || strpos($valor, '://') !== false || preg_match('/^\d{4}-\d\d-\d\d(?:$|T)/D', $valor) === 1) return false;
	// E-mail e telefone.
	if(preg_match('/^(?:mailto:)?[\w.%+-]+@[a-z0-9.-]+\.[a-z]{2,24}(?:\?.*)?$/Di', $valor) === 1) return false;
	if(preg_match('/^(?:tel:)?\+?[0-9.\-]+$/Di', $valor) === 1 && strlen((string)preg_replace('/[^0-9]/', '', $valor)) <= 15) return false;
	if(preg_match('/\.(?:png|jpe?g|gif|webp|avif|svg|ico|pdf|html?|php|css|m?js|json|xml|txt|csv|zip|mp[34]|webm|woff2?)(?:[?#].*)?$/Di', $valor) === 1) return false;

	// Caminho ou endereço curto: só palavras e números separados por traço, ponto e barra. Chave aleatória mistura os dois no meio.
	$palavras = preg_match('~^[0-9a-z._/-]+$~Di', $valor) === 1 && preg_match('~(?:^|[-_./])[0-9]*[a-z]+[0-9]+[a-z]~i', $valor) !== 1 && preg_match('~[a-z][A-Z]|[^-_./]{25,}~', $valor) !== 1;

	return !($palavras && (strpos($valor, '/') !== false || $tem('path|caminho|link|url|slug|rota|img|image|imagem|class|classe')));
}

/**
 * Um marcador pode ler esta variável? Função PURA, salvo pela consulta feita por `$publico`.
 *
 * O marcador lê texto de apresentação, e quem decide é a origem da linha:
 * - módulo de configuração e valor com forma de credencial: nunca;
 * - global (sem módulo): sempre;
 * - módulo atual, declarado pela página ou `interface`: sempre;
 * - outro módulo: só tipos de texto, e só se a linha veio de projeto ou plugin, foi escrita no painel ou é de um módulo do sistema
 *   que tem página pública ou widget. O resto é interno do módulo.
 *
 * @param array $linha modulo, id, valor, tipo, plugin, project, user_modified.
 * @param array $modulos Módulos da página: o atual e os declarados.
 * @param callable $publico Recebe o módulo e diz se ele tem página pública ou widget.
 * @return bool
 */
function gestor_variavel_marcador_permitida($linha, $modulos, $publico){
	$modulo = (string)($linha['modulo'] ?? '');

	if(gestor_variavel_modulo_interno($modulo) || gestor_variavel_credencial($linha['id'] ?? '', $linha['valor'] ?? '')) return false;
	if($modulo === '') return true;

	if($modulo === 'interface' || in_array($modulo, $modulos, true)) return true;
	if(!in_array((string)($linha['tipo'] ?? ''), Array('', 'string', 'text', 'html', 'editor-texto', 'tinymce', 'css', 'js', 'number', 'quantidade', 'dinheiro', 'data', 'data-hora', 'datas-multiplas'), true)) return false;

	return (string)($linha['project'] ?? '') !== '' || (string)($linha['plugin'] ?? '') !== '' || (int)($linha['user_modified'] ?? 0) === 1
		|| (bool)$publico($modulo);
}

/** O módulo tem página aberta a visitante ou widget? Consulta uma vez por módulo. */
function gestor_variaveis_modulo_publico($modulo){
	global $_GESTOR;

	$modulo = (string)$modulo;
	if(!isset($_GESTOR['variaveis-modulos-publicos'][$modulo])){
		$onde = banco_escape_field($modulo);
		$_GESTOR['variaveis-modulos-publicos'][$modulo] =
			(bool)banco_select_name('id', 'widgets', "WHERE id='".$onde."' AND status='A' LIMIT 1")
			|| (bool)banco_select_name('id', 'paginas', "WHERE modulo='".$onde."' AND status='A' AND sem_permissao=1 LIMIT 1");
	}

	return $_GESTOR['variaveis-modulos-publicos'][$modulo];
}

/**
 * Obtém o valor de uma variável pelo marcador `@[[id]]@`, com cache em memória.
 *
 * O id é procurado nas globais, depois no módulo atual e depois nos demais, só entre as que um marcador pode ler
 * (gestor_variavel_marcador_permitida()). A recusada fica como inexistente e vai para o log, sem o valor. Quem precisa de uma variável
 * no servidor usa gestor_variaveis() com o módulo, que não tem essa regra.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função.
 * @param string $params['id'] Identificador único da variável (obrigatório).
 * @param bool $params['editor'] Prévia do editor, para quem edita páginas: vale também o texto de módulo do sistema sem página pública (opcional).
 * @param bool $params['reset'] Se true, força releitura do banco de dados.
 *
 * @return string|null Valor da variável ou NULL se não encontrada, se recusada, ou se o id não tem forma de identificador.
 */
function gestor_variaveis_globais($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	// id - String - Obrigatório - Identificador único do valor.
	// editor - Bool - Opcional - Prévia do editor.
	// reset - Bool - Opcional - Reler banco de dados.
	
	// ===== 
	
	if(!gestor_variavel_id_valido($id ?? null)) return NULL;

	$atual = isset($_GESTOR['modulo-id']) ? (string)$_GESTOR['modulo-id'] : '';
	$editor = !empty($editor);

	// Global já lida pelo servidor: não consulta de novo.
	if(!isset($reset) && isset($_GESTOR['variaveis']['_global_'][$id]) && !gestor_variavel_credencial($id, $_GESTOR['variaveis']['_global_'][$id])){
		return $_GESTOR['variaveis']['_global_'][$id];
	}

	// O cache separa os contextos: a resposta depende dos módulos da página.
	$modulos = array_keys(($_GESTOR['variaveis-modulos-declarados'] ?? Array()) + ($_GESTOR['paginas-variaveis'] ?? Array()));
	if($atual !== '') $modulos[] = $atual;
	$modulos = array_map('strval', $modulos);
	$contexto = md5(json_encode(Array($_GESTOR['linguagem-codigo'], $editor, $atual, $modulos), JSON_PARTIAL_OUTPUT_ON_ERROR));

	if(!isset($_GESTOR['variaveis']['_marcadores_'][$contexto][$id]) || isset($reset)){
		$variaveis = banco_select_name
		(
			banco_campos_virgulas(Array(
				'modulo',
				'id',
				'valor',
				'tipo',
				'plugin',
				'project',
				'user_modified',
			))
			,
			"variaveis",
			"WHERE language='".banco_escape_field($_GESTOR['linguagem-codigo'])."'"
			." AND id='".banco_escape_field($id)."'"
			// req-186: sem ordem, um id repetido em vários módulos (ex.: `module-title`) devolvia o
			// de um módulo qualquer. Preferência: a global, depois a do módulo atual, depois as demais.
			." ORDER BY (modulo IS NULL) DESC"
			.($atual !== '' ? ", (modulo='".banco_escape_field($atual)."') DESC" : "")
			.", id_variaveis"
		);

		$publico = $editor ? static fn($outro) => true : 'gestor_variaveis_modulo_publico';
		$recusada = NULL;

		if($variaveis)
		foreach($variaveis as $linha){
			if(gestor_variavel_marcador_permitida($linha, $modulos, $publico)){
				$_GESTOR['variaveis']['_marcadores_'][$contexto][$id] = $linha['valor'];
				$recusada = NULL;
				break;
			}

			$recusada = $recusada ?? $linha;
		}

		if($recusada) gestor_variavel_recusa_registrar($recusada);
	}
	
	// ===== Retornar valor pontual.

	return $_GESTOR['variaveis']['_marcadores_'][$contexto][$id] ?? NULL;
}

/**
 * Marcador lido num módulo só: o atual ou um dos que a página pediu. A regra é a de gestor_variavel_marcador_permitida() para eles.
 *
 * @return string Vazio quando a variável não existe ou é recusada.
 */
function gestor_variaveis_marcador_modulo($modulo, $id){
	$modulo = (string)$modulo;
	$valor = gestor_variaveis(Array('modulo' => $modulo, 'id' => $id));
	if(!existe($valor) || (!gestor_variavel_modulo_interno($modulo) && !gestor_variavel_credencial($id, $valor))) return $valor;
	gestor_variavel_recusa_registrar(Array('modulo' => $modulo, 'id' => $id));

	return '';
}

/** Registra a recusa uma vez por requisição, com módulo e id e nunca com o valor. No máximo 20 por requisição. */
function gestor_variavel_recusa_registrar($linha){
	global $_GESTOR;

	$chave = ($linha['modulo'] ?? '').'|'.($linha['id'] ?? '');
	if(isset($_GESTOR['variaveis-recusadas'][$chave]) || count($_GESTOR['variaveis-recusadas'] ?? Array()) >= 20) return;
	$_GESTOR['variaveis-recusadas'][$chave] = true;

	error_log('[conn2flow] marcador de variável recusado: modulo='.($linha['modulo'] ?? '').' id='.($linha['id'] ?? '').' caminho='.preg_replace('/[^\x21-\x7E]/', '', substr((string)($_GESTOR['caminho-total'] ?? ''), 0, 200)));
}

/**
 * Altera o valor de uma variável no banco de dados.
 *
 * Atualiza variável existente com suporte a diferentes tipos de dados.
 * Usado principalmente para configurações dinâmicas do sistema.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função.
 * @param string $params['modulo'] Módulo do sistema da variável (obrigatório).
 * @param string $params['id'] Identificador único da variável (obrigatório).
 * @param string $params['tipo'] Tipo da variável: 'bool' ou outros (obrigatório).
 * @param string|null $params['valor'] Valor que deverá ser alterado, cru: o escape é feito aqui.
 * @param string $params['linguagem'] Código do idioma (padrão: idioma atual).
 *
 * @return void
 */
function gestor_variaveis_alterar($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	// modulo - String - Obrigatório - Módulo do sistema da variável.
	// id - String - Obrigatório - Identificador único da variável.
	// tipo - String - Obrigatório - Tipo da variável.
	// valor - String|NULL - Opcional - Valor que deverá ser alterado.
	// linguagem - String - Opcional - Linguagem da variável que será alterada.
	
	// ===== 
	
	if(isset($modulo) && isset($id) && isset($tipo)){
		$onde = "WHERE modulo='".banco_escape_field($modulo)."'"
			." AND id='".banco_escape_field($id)."'"
			." AND language='".banco_escape_field(isset($linguagem) ? $linguagem : $_GESTOR['linguagem-codigo'])."'";

		switch($tipo){
			case 'bool':
				banco_update
				(
					"valor=".($valor ? '1' : 'NULL'),
					"variaveis",
					$onde
				);
			break;
			default:
				banco_update
				(
					"valor='".banco_escape_field($valor ?? '')."'",
					"variaveis",
					$onde
				);
		}
	}
}

/**
 * Redireciona para a página raiz do módulo atual.
 *
 * Busca a página marcada como raiz no banco e redireciona.
 * Útil para retornar à página inicial do módulo após operações.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 * @return void
 */
function gestor_redirecionar_raiz(){
	global $_GESTOR;
	
	$paginas = banco_select_name
	(
		banco_campos_virgulas(Array(
			'caminho',
		))
		,
		"paginas",
		"WHERE modulo='".$_GESTOR['modulo']."'"
		." AND language='".$_GESTOR['linguagem-codigo']."'"
		." AND raiz IS NOT NULL"
	);
	
	if(isset($paginas)){
		gestor_redirecionar($paginas[0]['caminho']);
	} else {
		gestor_redirecionar('/');
	}
}

/**
 * Recarrega a URL atual.
 *
 * Redireciona para o caminho atual, útil para atualizar a página
 * após operações que modificam o estado.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 * @return void
 */
function gestor_reload_url(){
	global $_GESTOR;
	
	gestor_redirecionar($_GESTOR['caminho-total']);
}

// =========================== req-125 (BATCH-127): vocabulário de rota e de ícone
//
// Funções PURAS, sem estado global, consumidas pelo bootstrap (`gestor/gestor.php`). Vivem
// aqui — e não junto de quem as chama — porque é o que as torna verificáveis por teste: o
// bootstrap termina em `gestor_start()` e não pode ser incluído por um caso de teste.

/**
 * Rotas públicas de identidade cujo formulário carrega um token CSRF de uso único.
 *
 * São as telas em que voltar pelo histórico é ativamente NOCIVO: o navegador restaura o formulário
 * do cache com o token já queimado e a submissão seguinte falha de novo, em laço. A lista vive
 * separada da de `sitemap.php` porque o critério é outro — lá é indexação, aqui é ciclo de token.
 *
 * @return array<int,string> Primeiros segmentos de caminho, sem barras.
 */
function gestor_csrf_rotas_identidade(){
	return Array(
		'signin',
		'signin-2fa',
		'signup',
		'signup-invite',
		'forgot-password',
		'reset-password',
		'validate-user',
	);
}


/**
 * Destino de recarregamento limpo para a tela de erro de CSRF (req-125 / BATCH-127).
 *
 * Função pura: recebe o caminho da requisição que falhou, o referer e a raiz, e devolve a URL que
 * emite um token novo — ou string vazia quando não há como afirmar qual é a tela de origem.
 *
 * Duas fontes, nesta ordem. A PRIMEIRA é o próprio caminho da requisição: o POST de login vai para
 * `/signin/`, então quando ele falha o CSRF é o caminho ATUAL que nomeia a tela — não o referer, que
 * pode estar ausente por política de referrer. A segunda é o referer, para o caso de um POST que
 * saiu do login para outra rota.
 *
 * @param string      $caminhoTotal Caminho da requisição corrente, já sem o prefixo de idioma.
 * @param string|null $referer      Conteúdo de `HTTP_REFERER`, se houver.
 * @param string      $urlRaiz      Raiz do gestor, com barra final e com idioma quando houver.
 * @return string URL absoluta de destino ou '' quando indeterminado.
 */
function gestor_csrf_destino_recarregamento($caminhoTotal, $referer, $urlRaiz){
	$rotas = gestor_csrf_rotas_identidade();
	$urlRaiz = (string)$urlRaiz;

	// ===== 1) Caminho da requisição que falhou.

	$caminho = trim(strtolower((string)$caminhoTotal), '/');

	if($caminho !== ''){
		$primeiro = explode('/', $caminho);
		$primeiro = $primeiro[0];

		if(in_array($primeiro, $rotas, true)){
			return $urlRaiz.$primeiro.'/';
		}
	}

	// ===== 2) Referer.

	$referer = trim((string)$referer);

	if($referer === ''){
		return '';
	}

	$refererCaminho = parse_url($referer, PHP_URL_PATH);

	if(!is_string($refererCaminho) || $refererCaminho === ''){
		return '';
	}

	$segmentos = array_values(array_filter(explode('/', strtolower($refererCaminho)), 'strlen'));

	foreach($segmentos as $segmento){
		if(in_array($segmento, $rotas, true)){
			return $urlRaiz.$segmento.'/';
		}
	}

	return '';
}


/**
 * Um nome é endereçável no catálogo do Lucide? (req-125 / BATCH-127)
 *
 * O Lucide resolve o valor de `data-lucide` por `toPascalCase()`, que colapsa separadores: só um
 * identificador kebab-case de segmentos alfanuméricos chega a algum ícone. Qualquer outra coisa —
 * e em especial os nomes COMPOSTOS do Fomantic, que são várias classes separadas por espaço
 * (`comments outline`, `credit card outline`, `bottom right corner share`) — é garantidamente um
 * `icon name was not found` no console.
 *
 * A pergunta que esta função responde é de FORMA, não de existência: ela não sabe se `box` está no
 * bundle, sabe que `comments outline` não pode estar. É o suficiente para o que o warning custa, e
 * não cria uma segunda cópia do catálogo para manter sincronizada a cada versão do Lucide.
 *
 * @param string $nome Valor já resolvido do ícone.
 * @return bool
 */
function gestor_pagina_menu_icone_lucide_valido($nome){
	$nome = is_string($nome) ? trim($nome) : '';

	if($nome === ''){
		return false;
	}

	return (bool)preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $nome);
}


/**
 * Atributo `data-lucide` pronto para interpolação — ou string vazia (req-125 / BATCH-127).
 *
 * Devolver o atributo INTEIRO (e não só o valor) é o que permite omiti-lo: `createIcons()` varre
 * `[data-lucide]` pela presença do atributo, então `data-lucide=""` é processado e reclama igual.
 *
 * @param string $nome Valor já resolvido do ícone.
 * @return string `data-lucide="…"` ou ''.
 */
function gestor_pagina_menu_icone_lucide_atributo($nome){
	if(!gestor_pagina_menu_icone_lucide_valido($nome)){
		return '';
	}

	return 'data-lucide="'.htmlspecialchars(trim((string)$nome), ENT_QUOTES, 'UTF-8').'"';
}

/**
 * Remove uma variável específica da query string.
 *
 * Filtra uma query string removendo uma variável específica,
 * mantendo as demais.
 *
 * @param string $queryString Query string completa (formato: var1=val1&var2=val2).
 * @param string $removerVariavel Nome da variável a ser removida.
 * @return string Query string processada sem a variável removida.
 */
function gestor_querystring_remover_variavel($queryString,$removerVariavel = ''){
	if(existe($queryString) && existe($removerVariavel)){
		parse_str($queryString, $variaveis);
		
		$queryStringProcessed = '';
		
		if(isset($variaveis)){
			foreach($variaveis as $var => $valor){
				if($removerVariavel != $var){
					$queryStringProcessed .= (existe($queryStringProcessed) ? '&':'') . $var . '=' . $valor;
				}
			}
		}
		
		return $queryStringProcessed;
	} else {
		return '';
	}
}

/**
 * Obtém o valor de uma variável específica da query string.
 *
 * Extrai e retorna o valor de uma variável da query string.
 *
 * @param string $queryString Query string completa.
 * @param string $variavel Nome da variável a buscar.
 * @return string Valor da variável ou string vazia se não encontrada.
 */
function gestor_querystring_variavel($queryString,$variavel = ''){
	if(existe($queryString) && existe($variavel)){
		parse_str($queryString, $variaveis);
		
		$queryStringProcessed = '';
		
		if(isset($variaveis)){
			foreach($variaveis as $var => $valor){
				if($variavel == $var){
					return $valor;
				}
			}
		}
	}
	
	return '';
}

/**
 * Recupera a query string antes do envio do formulário via campo hidden.
 *
 * @param string $fieldName Nome do campo hidden enviado pelo formulário.
 * @param string $default Valor padrão se o campo não estiver definido.
 * @return string Query string enviada no formulário, sem o "?" inicial.
 */
function gestor_querystring_before_submit($fieldName = '_c2f_query_string_before_submit', $default = '') {
    if (isset($_REQUEST[$fieldName]) && $_REQUEST[$fieldName] !== '') {
        $queryString = $_REQUEST[$fieldName];

        if (substr($queryString, 0, 1) === '?') {
            $queryString = substr($queryString, 1);
        }

        return banco_escape_field($queryString);
    }

    return $default;
}

/**
 * Obtém a query string atual da requisição.
 *
 * Retorna a query string removendo parâmetros internos do gestor
 * (_gestor-caminho) e opcionalmente outras variáveis.
 *
 * @param string $removerVariavel Nome da variável adicional a remover (opcional).
 * @return string Query string processada.
 */
function gestor_querystring($removerVariavel = ''){
	if(!isset($_SERVER['QUERY_STRING'])){
		return '';
	}
	
	$queryString = preg_replace('/'.preg_quote('_gestor-caminho=').'[^&.]*&/i', '', $_SERVER['QUERY_STRING']);
	if(existe($queryString)) $queryString = preg_replace('/'.preg_quote('_gestor-caminho=').'.*/i', '', $queryString);
	
	if(existe($removerVariavel)){
		$queryString = gestor_querystring_remover_variavel($queryString,$removerVariavel);
	}
	
	return (existe($queryString) ? $queryString : '');
}

/**
 * Idioma do registro em edição/clonagem (REQ-348).
 *
 * `record_lang` (GET ou POST) permite abrir um registro de outro idioma sem trocar o idioma do
 * painel: `$_GESTOR['linguagem-codigo']` continua sendo o idioma da interface (menus, rótulos,
 * mensagens). O valor só é aceito se estiver em `$_GESTOR['languages']`; qualquer outra coisa
 * cai no idioma do painel.
 *
 * @return string Código do idioma do registro.
 */
function gestor_idioma_registro(){
	global $_GESTOR;

	$painel = (string)($_GESTOR['linguagem-codigo'] ?? '');
	$pedido = $_REQUEST['record_lang'] ?? null;

	if(is_string($pedido) && $pedido !== '' && in_array($pedido, $_GESTOR['languages'] ?? Array(), true)){
		return $pedido;
	}

	return $painel;
}

/**
 * Acrescenta `record_lang` a uma URL interna quando o registro é de outro idioma (REQ-348).
 *
 * Usado no `action` dos formulários de editar/clonar e nos redirecionamentos pós-salvar, para que
 * o registro continue no idioma dele sem trocar o idioma do painel.
 *
 * @param string $url URL ou caminho interno.
 * @return string URL inalterada quando o registro é do idioma do painel.
 */
function gestor_idioma_registro_url($url){
	global $_GESTOR;

	$url = (string)$url;
	$idioma = gestor_idioma_registro();

	if($idioma === (string)($_GESTOR['linguagem-codigo'] ?? '') || preg_match('/[?&]record_lang=/', $url)) return $url;

	$fragmento = '';
	if(($pos = strpos($url, '#')) !== false){
		$fragmento = substr($url, $pos);
		$url = substr($url, 0, $pos);
	}

	return $url.(strpos($url, '?') === false ? '?' : '&').'record_lang='.rawurlencode($idioma).$fragmento;
}

/**
 * Redireciona para um local específico.
 *
 * Realiza redirecionamento HTTP com suporte a:
 * - URLs internas (relativas à raiz do sistema)
 * - URLs externas (absolutas)
 * - Query strings personalizadas
 * - Alertas de sessão (mantidos após redirecionamento)
 * - Local armazenado em sessão
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param string|false $local Caminho de destino (false = usar sessão ou raiz).
 * @param string $queryString Query string adicional.
 * @param bool $externo Se true, trata como URL externa (não adiciona url-raiz).
 * @return void (executa exit após redirecionar)
 */
function gestor_redirecionar($local = false,$queryString = '',$externo = false){
	global $_GESTOR;
	
	if(!$externo){
		if($local){
			$local = $_GESTOR['url-raiz'] . gestor_redirecionar_caminho_local($local);
		} else {
			if(existe(gestor_sessao_variavel("redirecionar-local"))){
				$local = gestor_sessao_variavel("redirecionar-local");
				$local = $_GESTOR['url-raiz'] . gestor_redirecionar_caminho_local($local);
				gestor_sessao_variavel_del("redirecionar-local");
			} else {
				$local = $_GESTOR['url-raiz'];
			}
		}
		
		if(isset($_GESTOR['pagina-alerta'])){
			if($_GESTOR['pagina-alerta']){
				gestor_sessao_variavel("alerta",$_GESTOR['pagina-alerta']);
			}
		}
	}
	
	header("Location: ".gestor_redirecionar_montar_url($local,$queryString));
	exit;

}

/**
 * REQ-353 C-AUTH-007: reduz um destino interno a caminho RELATIVO à `url-raiz`.
 *
 * Remove barras e contrabarras iniciais (que, somadas a `url-raiz` = `/`, virariam `//host`
 * protocol-relative) e caracteres de controle. Função PURA; `'/'` continua significando a raiz.
 *
 * @param mixed $local Destino recebido.
 * @return string Caminho sem barra inicial ('' = raiz).
 */
function gestor_redirecionar_caminho_local($local){
	$local = preg_replace('/[\x00-\x1F\x7F]/', '', (string)$local);
	return ltrim($local, "/\\ \t");
}

/**
 * Monta a URL de destino de um redirecionamento (req-173).
 *
 * Isolada de `gestor_redirecionar()` para ser verificável sem `header()`/`exit`: é aqui que mora a
 * regra de juntar destino e query string. O destino pode já trazer parâmetros — um caminho de
 * página com `?` embutido ou uma URL externa montada com query —, e concatenar `?` nesse caso
 * produziria `...?a=1?b=2`, que o navegador entrega como um único parâmetro com valor sujo.
 *
 * @param string $local       Destino já resolvido (interno ou externo).
 * @param string $queryString Query string a anexar, com ou sem `?`/`&` à frente.
 * @return string URL final; sem query string, o destino sai intacto (nenhum `?` órfão).
 */
function gestor_redirecionar_montar_url($local,$queryString = ''){
	$local = (string)$local;
	$queryString = ltrim((string)$queryString, '?&');

	if(!existe($queryString)) return $local;

	return $local . (strpos($local, '?') === false ? '?' : '&') . $queryString;
}

/**
 * Substitui variáveis globais em HTML.
 *
 * Processa template HTML substituindo variáveis delimitadas por marcadores
 * especiais. Suporta:
 * - Variáveis do módulo atual
 * - Variáveis de módulos extras
 * - Variáveis do sistema (pagina#titulo, pagina#url-raiz, etc.)
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função.
 * @param string $params['html'] HTML que será processado (obrigatório).
 *
 * @return string HTML com variáveis substituídas.
 */
function gestor_pagina_variaveis_globais($params = false){
	global $_GESTOR;
	
	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	// html - String - Obrigatório - Html que será trocada as variáveis globais.
	
	// ===== 
	
	$open = $_GESTOR['variavel-global']['open'];
	$close = $_GESTOR['variavel-global']['close'];
	
	// ====== 
	
	if(isset($html)){
		if(isset($_GESTOR['modulo-id'])){
			$pattern = "/".preg_quote($open)."(.+?)".preg_quote($close)."/i";
			preg_match_all($pattern, $html, $matches);
			
			if($matches)
			foreach($matches[1] as $match){
				$valor = gestor_variaveis_marcador_modulo($_GESTOR['modulo-id'], $match);
				
				if(existe($valor)){
					$html = modelo_var_troca_tudo($html,$open.$match.$close,$valor);
				}
			}
		}
		
		// ===== Módulos extras que devem ser lidos e colocados as variáveis nas páginas.
		
		if(isset($_GESTOR['paginas-variaveis'])){
			$modulosExtra = $_GESTOR['paginas-variaveis'];
			foreach($modulosExtra as $modulo => $valor){
				$pattern = "/".preg_quote($open)."(.+?)".preg_quote($close)."/i";
				preg_match_all($pattern, $html, $matches);
				
				if($matches)
				foreach($matches[1] as $match){
					$valor = gestor_variaveis_marcador_modulo($modulo, $match);
					
					if(existe($valor)){
						$html = modelo_var_troca_tudo($html,$open.$match.$close,$valor);
					}
				}
			}
		}
		
		// ===== Procurar variáveis globais restantes.
		
		$pattern = "/".preg_quote($open)."(.+?)".preg_quote($close)."/i";
		preg_match_all($pattern, $html, $matches);
		
		if($matches)
		foreach($matches[1] as $match){
			$valor = '';
			
			switch($match){
				case 'pagina#url-raiz': 					$valor = $_GESTOR['url-raiz']; break;
				case 'pagina#url-full-http': 				$valor = $_GESTOR['url-full-http']; break;
				case 'pagina#titulo': 						$valor = $_GESTOR['pagina#titulo']; break;
				case 'pagina#contato-url': 					$valor = $_GESTOR['pagina#contato-url']; break;
				case 'pagina#url-caminho': 		
					$caminho = (isset($_GESTOR['caminho-total']) ? $_GESTOR['caminho-total'] : '');
					$caminho = rtrim($caminho,'/').'/';
	
					$valor = $caminho; 
				break;
			}
			
			if(existe($valor)){
				$html = modelo_var_troca_tudo($html,$open.$match.$close,$valor);
			}
		}
		
		return $html;
	} else {
		return '';
	}
}

/**
 * Inclui uma variável JavaScript global na página.
 *
 * Adiciona variável ao array de variáveis JS que serão renderizadas
 * no HTML como objeto JavaScript acessível globalmente.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param string $variavel Nome da variável JavaScript.
 * @param mixed $valor Valor da variável (será convertido para JSON).
 * @return void
 */
function gestor_js_variavel_incluir($variavel,$valor){
	global $_GESTOR;

	if(!isset($variavel) || !isset($valor)){
		return;
	}

	// Se a variável já existe e ambos são arrays, faça merge
    if (isset($_GESTOR['javascript-vars'][$variavel]) && is_array($_GESTOR['javascript-vars'][$variavel]) && is_array($valor)) {
        $_GESTOR['javascript-vars'][$variavel] = array_merge_recursive($_GESTOR['javascript-vars'][$variavel], $valor);
    } else {
        // Caso contrário, sobrescreve normalmente
        $_GESTOR['javascript-vars'][$variavel] = $valor;
    }
}


/**
 * Marca componentes para inclusão na página.
 *
 * Adiciona componente(s) à lista de componentes que serão renderizados.
 * Suporta inclusão individual ou em lote via array.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função.
 * @param string $params['id'] ID do componente individual.
 * @param array $params['componentes'] Array de IDs de componentes.
 * @return void
 */
function gestor_componentes_incluir($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	// id - String - Opcional - ID do componente que será incluso no gestor.
	// componentes - Array - Opcional - IDs dos componentes que serão incluidos no gestor.
	
	// ===== 
	
	if(isset($componentes)){
		switch(gettype($componentes)){
			case 'array':
				if(count($componentes) > 0){
					foreach($componentes as $com){
						$_GESTOR['componentes'][$com] = true;
					}
				}
			break;
		}
	}

	if(isset($id)){
		$_GESTOR['componentes'][$id] = true;
	}
}


/**
 * Renderiza componentes marcados na página.
 *
 * Processa todos os componentes marcados para inclusão e adiciona
 * seu HTML ao conteúdo da página.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param array|false $params Parâmetros da função (atualmente não utilizados).
 * @return void
 */
function gestor_componentes_incluir_pagina($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;
	
	// ===== Parâmetros
	
	
	// ===== 
	
	if(isset($_GESTOR['componentes'])){
		$componentes = $_GESTOR['componentes'];
		
		foreach($componentes as $componente => $valor){
			if(!$valor) continue;
			
			$componente_html = gestor_componente(Array(
				'id' => $componente,
			));
			
			if(existe($componente_html)){
				$_GESTOR['pagina'] .= $componente_html;
			}
		}
		
	}
}

// =========================== Funções de Sessões e Cookies

/**
 * Inicia uma nova sessão ou recupera sessão existente.
 *
 * Cria cookie seguro com ID de sessão usando:
 * - HttpOnly (proteção contra XSS)
 * - Secure (apenas HTTPS)
 * - SameSite=Lax (proteção CSRF)
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 * @global array $_CONFIG Configurações do sistema.
 * @return void
 */
/**
 * Determina se cookies devem ser emitidos com o atributo Secure.
 *
 * Regras (fail-secure / defesa em profundidade):
 *  1. HTTPS ativo (direto ou via reverse proxy) → true
 *  2. development-env === false (produção, padrão) → true
 *  3. HTTP puro + development-env === true → false (único cenário permissivo)
 *
 * @return bool
 */
/** Distributed iframe cookies are host-only and partitioned by the embedding site. */
function gestor_cookie_emitir($nome, $valor, array $opcoes) {
	global $_GESTOR;
	if (empty($_GESTOR['distributed-cookie'])) {
		if (isset($opcoes['domain'], $_SERVER['HTTP_HOST'])) {
			$host = parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST);
			if (!is_string($host) || strcasecmp($host, $opcoes['domain']) !== 0) unset($opcoes['domain']);
		}
		return setcookie($nome, $valor, $opcoes);
	}
	if (!gestor_cookie_is_secure()) return false;
	$cookie = rawurlencode($nome) . '=' . rawurlencode($valor) . '; Path=/_distributed/; Secure; SameSite=None; Partitioned';
	if (!empty($opcoes['httponly'])) $cookie .= '; HttpOnly';
	if (!empty($opcoes['expires'])) $cookie .= '; Expires=' . gmdate('D, d M Y H:i:s', (int)$opcoes['expires']) . ' GMT';
	header('Set-Cookie: ' . $cookie, false);
	return true;
}

function gestor_cookie_is_secure(): bool
{
	global $_GESTOR;

	// 1. HTTPS detectado (direto ou via reverse proxy)
	$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
		|| (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

	if($isHttps){
		return true;
	}

	// 2. Modo produção (padrão) → sempre secure
	if(empty($_GESTOR['development-env'])){
		return true;
	}

	// 3. HTTP puro + modo desenvolvimento → permite cookie não-secure
	return false;
}

function gestor_sessao_iniciar(){
	global $_GESTOR;
	global $_CONFIG;
	
	if(!isset($_COOKIE[$_CONFIG['session-authname']])){
		gestor_incluir_biblioteca('seguranca');
		$sessionId = seguranca_token_aleatorio(32);
		
		gestor_cookie_emitir($_CONFIG['session-authname'], $sessionId, [
			'expires' => time() + $_CONFIG['session-lifetime'],
			'path' => '/',
			'domain' => $_SERVER['SERVER_NAME'],
			'secure' => gestor_cookie_is_secure(),
			'httponly' => true,
			'samesite' => 'Lax',
		]);
		
		$_GESTOR['session-id'] = $sessionId;
	} else {
		$_GESTOR['session-id'] = $_COOKIE[$_CONFIG['session-authname']];

		// BL-072 (REQ-344): no iframe distribuído o contexto (`distributed-context-<id>`) vive nesta
		// sessão. O cookie nascia com validade fixa de `session-lifetime` e o iframe em uso perdia o
		// contexto na marca das 3 h (401 em `_gestor-csrf-token`), embora o banco já deslize o `acesso`.
		// Renovar a validade acompanha a janela de inatividade; fora do canal nada muda.
		if(gestor_sessao_cookie_deslizante()){
			gestor_cookie_emitir($_CONFIG['session-authname'], (string)$_GESTOR['session-id'], [
				'expires' => time() + $_CONFIG['session-lifetime'],
				'path' => '/',
				'domain' => $_SERVER['SERVER_NAME'],
				'secure' => gestor_cookie_is_secure(),
				'httponly' => true,
				'samesite' => 'Lax',
			]);
		}
	}
}

/** O cookie de sessão desliza só no canal distribuído (cookie particionado do iframe). */
function gestor_sessao_cookie_deslizante(): bool {
	global $_GESTOR;
	return !empty($_GESTOR['distributed-cookie']);
}

/**
 * Obtém ou cria o ID numérico da sessão no banco de dados.
 *
 * Busca sessão existente pelo ID do cookie ou cria nova entrada.
 * Realiza limpeza aleatória de sessões expiradas (1/50 requisições).
 * Atualiza timestamp de acesso automaticamente.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 * @global array $_CONFIG Configurações do sistema.
 * @return int ID numérico da sessão no banco de dados.
 */
function gestor_sessao_id(){
	global $_GESTOR;
	global $_CONFIG;
	global $_BANCO;
	
	$sessoes = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id_sessoes',
		))
		,
		"sessoes",
		"WHERE id='".banco_escape_field($_GESTOR['session-id'])."'"
	);
	
	if($sessoes){
		$id_sessoes = $sessoes[0]['id_sessoes'];
		
		// ===== Caso não tenha sido acessado ainda, atualizar o tempo de acesso.
		
		if(!isset($_GESTOR['session-accessed'])){
			banco_update
			(
				"acesso='".time()."'",
				"sessoes",
				"WHERE id_sessoes='".$id_sessoes."'"
			);
			
			$_GESTOR['session-accessed'] = true;
		}
	} else {
		// ===== Senão existir, criar nova sessão no banco.
		
		$campos = null; $campo_sem_aspas_simples = null;
		
		$campo_nome = "id"; $campo_valor = banco_escape_field($_GESTOR['session-id']); 		$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		$campo_nome = "acesso"; $campo_valor = time(); 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
		
		banco_insert_name
		(
			$campos,
			"sessoes"
		);
		
		$id_sessoes = banco_last_id();
	}
	
	// =====  Remover sessões antigas aleatoriamente para não fazer isso toda vez.
	
	if(!isset($_GESTOR['session-accessed-clean'])){
		if(rand(0,50) == 0){
			if(($_BANCO['tipo'] ?? '') === 'sqlite'){
				$cutoff = time() - (int)$_CONFIG['session-lifetime'];
				$pdo = $_BANCO['conexao'];
				$pdo->exec('DELETE FROM sessoes_variaveis WHERE id_sessoes IN (SELECT id_sessoes FROM sessoes WHERE acesso < '.$cutoff.')');
				$pdo->exec('DELETE FROM sessoes WHERE acesso < '.$cutoff);
			} else {
				banco_query(
					"DELETE sess,sess_v
					FROM sessoes AS sess
						LEFT JOIN sessoes_variaveis AS sess_v
							ON sess.id_sessoes=sess_v.id_sessoes
					WHERE sess.acesso + ".$_CONFIG['session-lifetime']." < ".time()
				);
			}
		}
		
		$_GESTOR['session-accessed-clean'] = true;
	}
	
	return $id_sessoes;
}

/**
 * Deleta a sessão atual do usuário.
 *
 * Remove todos os dados da sessão:
 * - Variáveis de sessão do banco
 * - Registro de sessão do banco
 * - Cookie do navegador
 *
 * @global array $_CONFIG Configurações do sistema.
 * @return void
 */
function gestor_sessao_del(){
	global $_CONFIG;
	
	$id_sessoes = gestor_sessao_id();
	
	$sessoes_variaveis = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id_sessoes_variaveis',
		))
		,
		"sessoes_variaveis",
		"WHERE id_sessoes='".$id_sessoes."'"
	);
	
	if($sessoes_variaveis){
		banco_delete
		(
			"sessoes_variaveis",
			"WHERE id_sessoes='".$id_sessoes."'"
		);
	}
	
	banco_delete
	(
		"sessoes",
		"WHERE id_sessoes='".$id_sessoes."'"
	);
	
	gestor_cookie_emitir($_CONFIG['session-authname'], "", [
		'expires' => time() - 3600,
		'path' => '/',
		'domain' => $_SERVER['SERVER_NAME'],
		'secure' => gestor_cookie_is_secure(),
		'httponly' => true,
		'samesite' => 'Lax',
	]);
}

/**
 * Obtém ou define uma variável de sessão.
 *
 * Gerencia variáveis de sessão armazenadas no banco de dados.
 * Dados são serializados em JSON para suportar tipos complexos.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param string $variavel Nome da variável de sessão.
 * @param mixed $valor Valor a ser armazenado (NULL para apenas leitura).
 * @return mixed Valor da variável (em modo leitura) ou void (em modo escrita).
 */
function gestor_sessao_variavel($variavel,$valor = NULL){
	global $_GESTOR;
	
	$id_sessoes = gestor_sessao_id();
	
	if(isset($valor)){
		$valorSql = banco_escape_field(json_encode($valor));
		$sessoes_variaveis = banco_select_name
		(
			banco_campos_virgulas(Array(
				'valor',
			))
			,
			"sessoes_variaveis",
			"WHERE id_sessoes='".$id_sessoes."'"
			." AND variavel='".$variavel."'"
		);
		
		if($sessoes_variaveis){
			banco_update
			(
				"valor='".$valorSql."'",
				"sessoes_variaveis",
				"WHERE id_sessoes='".$id_sessoes."'"
				." AND variavel='".$variavel."'"
			);
		} else {
			$campos = null; $campo_sem_aspas_simples = null;
			
			$campo_nome = "id_sessoes"; $campo_valor = $id_sessoes; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "variavel"; $campo_valor = $variavel; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			$campo_nome = "valor"; $campo_valor = $valorSql; 										$campos[] = Array($campo_nome,$campo_valor,$campo_sem_aspas_simples);
			
			banco_insert_name
			(
				$campos,
				"sessoes_variaveis"
			);
		}
	} else {
		$sessoes_variaveis = banco_select_name
		(
			banco_campos_virgulas(Array(
				'valor',
			))
			,
			"sessoes_variaveis",
			"WHERE id_sessoes='".$id_sessoes."'"
			." AND variavel='".$variavel."'"
		);
		
		if($sessoes_variaveis){
			return ($sessoes_variaveis[0]['valor'] ? json_decode($sessoes_variaveis[0]['valor'],true) : '');
		} else {
			return '';
		}
	}
}

/**
 * Remove uma variável específica da sessão.
 *
 * Deleta permanentemente uma variável de sessão do banco de dados.
 *
 * @global array $_GESTOR Sistema global de gerenciamento.
 *
 * @param string $variavel Nome da variável a ser removida.
 * @return void
 */
function gestor_sessao_variavel_del($variavel){
	global $_GESTOR;
	
	$id_sessoes = gestor_sessao_id();
	
	$sessoes_variaveis = banco_select_name
	(
		banco_campos_virgulas(Array(
			'id_sessoes_variaveis',
		))
		,
		"sessoes_variaveis",
		"WHERE id_sessoes='".$id_sessoes."'"
		." AND variavel='".$variavel."'"
	);
	
	if($sessoes_variaveis){
		banco_delete
		(
			"sessoes_variaveis",
			"WHERE id_sessoes_variaveis='".$sessoes_variaveis[0]['id_sessoes_variaveis']."'"
		);
	}
}

/**
 * Remove TODAS as sessões do sistema.
 *
 * **ATENÇÃO**: Deleta todas as sessões e variáveis de todos os usuários.
 * Usar apenas para manutenção ou reset completo do sistema.
 *
 * @return void
 */
function gestor_sessao_del_all(){
	banco_delete
	(
		"sessoes_variaveis",
		""
	);
	
	banco_delete
	(
		"sessoes",
		""
	);
}


/**
 * Pega os dados de um módulo.
 *
 * Lê o arquivo JSON do módulo e retorna os dados como array.
 * 
 * @param string $modulo_id ID do módulo.
 * @return array|null Dados do módulo ou null se não encontrado.
 */
function gestor_modulos_dados($modulo_id = ''){
	global $_GESTOR;

	// req-112: guarda de existência. Sem ela, um `modulo_id` inválido faz `file_get_contents`
	// emitir warning — que, em página pública, sai no meio do HTML.
	$caminho = $_GESTOR['modulos-path'] .$modulo_id. '/'.$modulo_id.'.json';
	if(!is_file($caminho)) return null;

	$modulo_dados = json_decode(file_get_contents($caminho), true);

	if($modulo_dados) {
		return $modulo_dados;
	} else {
		return null;
	}
}

/**
 * Decide se o HTML entregue ao navegador deve sair higienizado (req-132).
 *
 * Tres estados, lidos de `HTML_SANITIZE` no `.env` e editaveis pela tela do `admin-environment`:
 *
 * - `auto` (padrao): liga em producao e desliga no ambiente de desenvolvimento. E o comportamento
 *   que quase sempre se quer — o visitante recebe a pagina limpa e quem desenvolve continua com o
 *   HTML legivel para inspecionar;
 * - `on`: liga sempre, inclusive no ambiente local. E assim que se CONFERE o resultado da limpeza
 *   antes de publicar, sem precisar subir nada;
 * - `off`: desliga sempre, inclusive em producao. Existe como escape para depurar um caso em que a
 *   propria limpeza seja suspeita.
 *
 * Valor desconhecido cai em `auto`: uma chave digitada errado no `.env` nao pode desligar em
 * silencio a limpeza de um site em producao.
 */
function gestor_pagina_higienizar_ativo(){
	global $_GESTOR;

	// req-111 / BATCH-138: os comentarios de widget e a formatacao original fazem parte do
	// contrato do Live Editor. Este bypass e absoluto, inclusive com HTML_SANITIZE=on.
	if(function_exists('gestor_dashboard_toolbar_ativo') && gestor_dashboard_toolbar_ativo()){
		return false;
	}

	$modo = strtolower(trim((string)($_ENV['HTML_SANITIZE'] ?? 'auto')));

	if($modo === 'on' || $modo === 'true' || $modo === '1') return true;
	if($modo === 'off' || $modo === 'false' || $modo === '0') return false;

	return empty($_GESTOR['development-env']);
}

/**
 * Remove do HTML o que so interessa a quem escreveu o codigo (req-132).
 *
 * O que sai: comentarios de HTML, comentarios de CSS dentro de `<style>` e a indentacao. Numa
 * pagina real do Photon isso e 36% do arquivo — 50 KB de 138 KB, em 140 blocos de comentario, boa
 * parte deles nota de engenharia interna descrevendo a estrutura do sistema para qualquer visitante
 * que abra o codigo-fonte.
 *
 * TRES COISAS SAO PRESERVADAS, E CADA UMA POR UM MOTIVO DIFERENTE:
 *
 * 1. `<pre>` e `<textarea>`: espaco em branco ali e CONTEUDO. Reindentar um bloco de codigo exibido
 *    na tela ou o texto dentro de um campo muda o que o usuario le e o que ele envia de volta.
 * 2. `<script>`: JavaScript nao se limpa com expressao regular. Um `//` dentro de uma string, uma
 *    expressao regular com `/*`, um template literal com quebras de linha — qualquer um deles vira
 *    codigo quebrado. O ganho nao paga o risco, e o JavaScript ja vai minificado por outro caminho.
 * 3. Comentarios condicionais (`<!--[if ...]>`): sao INSTRUCAO, nao comentario. Removidos, o
 *    conteudo que eles guardam passa a valer para todos os navegadores.
 *
 * A funcao e pura de proposito: recebe e devolve string, sem tocar em `$_GESTOR`. E o que torna
 * possivel testa-la caso a caso, que e a unica forma honesta de mexer em algo que reescreve TODA
 * pagina servida pelo sistema.
 */
function gestor_html_higienizar($html){
	$html = (string) $html;
	if($html === '') return $html;

	// ===== 1. Poe a salvo o que nao pode ser tocado.
	//
	// Os blocos saem do texto e voltam no fim, trocados por marcadores que nenhuma das expressoes
	// seguintes reconhece. Sem isso, seria preciso que cada expressao soubesse sozinha desviar de
	// `<pre>`, `<textarea>` e `<script>` — e bastaria uma esquecer para o defeito aparecer numa
	// pagina qualquer, muito depois.

	$protegidos = Array();
	$html = preg_replace_callback(
		'#<(pre|textarea|script)\b[^>]*>.*?</\1\s*>#is',
		function($m) use (&$protegidos){
			$indice = count($protegidos);

			// `<script>` de JavaScript tem o CONTEUDO higienizado antes de ser posto a salvo; `<pre>`
			// e `<textarea>` entram intactos. Um `<script type="application/json">` ou
			// `type="text/template"` NAO e JavaScript e passa direto: rodar o scanner nele estragaria
			// dado ou markup que so estao ali guardados.
			$bloco = $m[0];
			if(strtolower($m[1]) === 'script' && gestor_pagina_higienizar_js_ativo() && gestor_html_script_e_javascript($m[0])){
				$bloco = preg_replace_callback(
					'#(<script\b[^>]*>)(.*?)(</script\s*>)#is',
					function($p){ return $p[1].gestor_js_higienizar($p[2]).$p[3]; },
					$bloco
				);
			}

			$protegidos[$indice] = $bloco;
			return '<!--c2f:protegido:'.$indice.'-->';
		},
		$html
	);

	// ===== 2. Comentarios de HTML, menos os condicionais e os proprios marcadores.

	$html = preg_replace('/<!--(?!\[if)(?!<!)(?!c2f:protegido:)(?:(?!-->).)*-->/s', '', $html);

	// ===== 3. Comentarios de CSS, apenas dentro de `<style>`.
	//
	// Restrito ao `<style>` de proposito: `/* */` fora dele nao e comentario de CSS, e uma
	// expressao solta pelo documento inteiro acabaria comendo texto de conteudo.

	$html = preg_replace_callback(
		'#(<style\b[^>]*>)(.*?)(</style\s*>)#is',
		function($m){
			$css = preg_replace('#/\*(?:(?!\*/).)*\*/#s', '', $m[2]);
			// Indentacao do CSS: a quebra de linha fica, e e ela que separa as regras.
			$css = preg_replace('/\n[ \t]+/', "\n", $css);
			$css = preg_replace('/\n{2,}/', "\n", $css);
			return $m[1].$css.$m[3];
		},
		$html
	);

	// ===== 4. Indentacao do HTML.
	//
	// A quebra de linha PERMANECE, e isso nao e economia perdida — e correcao. Entre dois elementos
	// em linha, o espaco em branco e renderizado: juntar `<span>a</span>` e `<span>b</span>` faria
	// "ab" aparecer colado na tela. Trocar a indentacao inteira por um unico `\n` tira os bytes sem
	// mudar uma linha do que o visitante enxerga.

	$html = preg_replace('/\n[ \t]+/', "\n", $html);
	$html = preg_replace('/[ \t]+\n/', "\n", $html);
	$html = preg_replace('/\n{2,}/', "\n", $html);

	// ===== 5. Devolve o que estava a salvo.

	if(!empty($protegidos)){
		$html = preg_replace_callback(
			'/<!--c2f:protegido:(\d+)-->/',
			function($m) use ($protegidos){
				return isset($protegidos[(int)$m[1]]) ? $protegidos[(int)$m[1]] : '';
			},
			$html
		);
	}

	return $html;
}

/**
 * Remove comentarios e indentacao de JavaScript (req-132, 2a rodada).
 *
 * NAO E EXPRESSAO REGULAR, E UM SCANNER. A diferenca importa: em JavaScript, `//` e `/*` so sao
 * comentario em UM dos cinco contextos possiveis. Nos outros quatro sao conteudo:
 *
 *     var url  = 'http://exemplo';       // dentro de string simples
 *     var msg  = "diga barra-asterisco isso";  // dentro de string dupla
 *     var t    = `linha // nao comenta`; // dentro de template literal
 *     var re   = /[barra][asterisco]/;      // dentro de regex literal
 *
 * Uma expressao regular nao distingue esses casos, e o erro nao aparece no teste: aparece na
 * pagina de alguem, como JavaScript truncado no meio. Por isso o texto e percorrido caractere a
 * caractere, com estado.
 *
 * O CASO DIFICIL E A BARRA. `/` pode iniciar um regex literal ou ser divisao, e so o token
 * anterior decide: depois de identificador, numero, `)` ou `]` e divisao; em qualquer outro lugar
 * e regex. E a mesma heuristica que os minificadores usam.
 *
 * A QUEBRA DE LINHA PERMANECE, e aqui ela nao e cosmetica: JavaScript insere ponto e virgula
 * automaticamente (ASI). Juntar duas linhas de codigo que dependem disso muda o programa. So a
 * indentacao sai.
 */
function gestor_js_higienizar($js){
	$js = (string) $js;
	if($js === '') return $js;

	$saida = '';
	$total = strlen($js);
	$i = 0;

	// Ultimo caractere significativo ja emitido: e ele que decide se `/` abre regex ou divide.
	$anterior = '';

	while($i < $total){
		$c = $js[$i];
		$prox = ($i + 1 < $total) ? $js[$i + 1] : '';

		// ----- Comentario de linha: some, mas a quebra fica (ASI).
		if($c === '/' && $prox === '/'){
			while($i < $total && $js[$i] !== "\n") $i++;
			continue;
		}

		// ----- Comentario de bloco: some inteiro.
		if($c === '/' && $prox === '*'){
			$fim = strpos($js, '*/', $i + 2);
			// Bloco nao fechado: o resto do arquivo era comentario. Sair aqui evita copiar lixo.
			if($fim === false) break;
			// Se o comentario tinha quebras de linha, uma precisa sobreviver: sem ela, duas
			// instrucoes separadas apenas pelo comentario ficariam na mesma linha e a ASI mudaria.
			if(strpos(substr($js, $i, $fim - $i), "\n") !== false) $saida .= "\n";
			$i = $fim + 2;
			continue;
		}

		// ----- Strings e template literals: copiados como estao, respeitando escape.
		if($c === "'" || $c === '"' || $c === '`'){
			$aspas = $c;
			$saida .= $c;
			$i++;
			while($i < $total){
				$d = $js[$i];
				$saida .= $d;
				if($d === '\\' && $i + 1 < $total){
					$saida .= $js[$i + 1];
					$i += 2;
					continue;
				}
				$i++;
				if($d === $aspas) break;
			}
			$anterior = $aspas;
			continue;
		}

		// ----- Regex literal.
		if($c === '/' && gestor_js_barra_inicia_regex($anterior)){
			$saida .= $c;
			$i++;
			$dentroDeClasse = false;
			while($i < $total){
				$d = $js[$i];
				$saida .= $d;
				if($d === '\\' && $i + 1 < $total){
					$saida .= $js[$i + 1];
					$i += 2;
					continue;
				}
				$i++;
				// Dentro de `[...]` a barra nao fecha o literal: `/[/]/` e valido.
				if($d === '[') $dentroDeClasse = true;
				else if($d === ']') $dentroDeClasse = false;
				else if($d === '/' && !$dentroDeClasse) break;
			}
			$anterior = '/';
			continue;
		}

		// ----- Indentacao: apos quebra de linha, o espaco a esquerda nao significa nada.
		if($c === "\n"){
			$saida .= "\n";
			$i++;
			while($i < $total && ($js[$i] === ' ' || $js[$i] === "\t")) $i++;
			$anterior = "\n";
			continue;
		}

		$saida .= $c;
		if($c !== ' ' && $c !== "\t" && $c !== "\r") $anterior = $c;
		$i++;
	}

	// Linhas que ficaram vazias com a saida dos comentarios.
	$saida = preg_replace('/[ \t]+\n/', "\n", $saida);
	$saida = preg_replace('/\n{2,}/', "\n", $saida);

	return $saida;
}

/**
 * Decide se uma `/` abre um regex literal ou e o operador de divisao (req-132).
 *
 * Depois de um valor — identificador, numero, `)` ou `]` — a barra so pode ser divisao. Em
 * qualquer outra posicao (inicio, apos operador, virgula, abre-parenteses, `return`...) ela abre
 * um literal. Errar para o lado da divisao seria pior: o conteudo do regex passaria a ser lido
 * como codigo, e um `//` dentro dele apagaria o resto da linha.
 */
function gestor_js_barra_inicia_regex($anterior){
	if($anterior === '') return true;
	if($anterior === ')' || $anterior === ']') return false;
	// Identificador ou numero: `a / b`, `2 / 3`. Cobre tambem o fim de `foo.bar / 2`.
	if(preg_match('/[A-Za-z0-9_$]/', $anterior)) return false;
	return true;
}

/**
 * Gate proprio para a limpeza do JavaScript (req-132, 2a rodada).
 *
 * Separado do `HTML_SANITIZE` de proposito. Remover comentario de HTML e de CSS e reversivel na
 * pratica: no pior caso a pagina fica feia. Mexer em JavaScript e outra ordem de risco — um erro
 * derruba a tela inteira. Uma chave propria permite desligar SO essa parte diante de uma suspeita,
 * sem devolver os comentarios internos de HTML e CSS ao visitante.
 *
 * Segue a chave principal quando ausente: quem liga a limpeza espera que ela alcance tudo.
 */
function gestor_pagina_higienizar_js_ativo(){
	$modo = strtolower(trim((string)($_ENV['HTML_SANITIZE_JS'] ?? 'auto')));

	if($modo === 'off' || $modo === 'false' || $modo === '0') return false;
	if($modo === 'on' || $modo === 'true' || $modo === '1') return true;

	return true;
}

/**
 * Diz se a tag `<script>` carrega JavaScript de verdade (req-132, 2a rodada).
 *
 * `<script>` e usado tambem como DEPOSITO: `type="application/json"` guarda dado,
 * `type="text/template"` guarda markup, `type="text/x-handlebars"` guarda template. Nenhum deles e
 * JavaScript, e passar o scanner por cima estragaria o conteudo — um `//` dentro de uma URL no
 * JSON viraria comentario e o resto da linha desapareceria.
 *
 * Sem `type`, ou com os tipos que o HTML define como JavaScript, e codigo. `type="module"` tambem.
 * Na duvida, NAO processa: deixar um comentario na pagina custa bytes; corromper um bloco de dados
 * custa a funcionalidade.
 */
function gestor_html_script_e_javascript($tagCompleta){
	if(!preg_match('#<script\b([^>]*)>#i', (string) $tagCompleta, $m)) return false;

	// `src=` aponta para arquivo externo: nao ha conteudo inline a limpar.
	if(preg_match('/\bsrc\s*=/i', $m[1])) return false;

	if(!preg_match('/\btype\s*=\s*["\']?([^"\'\s>]+)/i', $m[1], $t)) return true;

	$tipo = strtolower(trim($t[1]));

	return in_array($tipo, array(
		'module',
		'text/javascript',
		'application/javascript',
		'text/ecmascript',
		'application/ecmascript',
	), true);
}

/**
 * Filtro SQL que limita um sub-usuário ao que o titular tem hoje (REQ-297).
 *
 * Concatenado no WHERE das leituras de permissão por perfil. Conta própria recebe texto vazio, e a
 * checagem da função cobre a troca de arquivos de uma atualização em andamento.
 *
 * @param array $usuario Linha do usuário, com `id_usuarios`.
 * @param string $coluna 'modulo' ou 'operacao'.
 * @param bool $listagem Monta menu ou lista: tira também o que o bloqueio administrativo recusa (REQ-376). Quem decide um acesso
 *                       passa `false` e termina em `admin_autorizar()`, que conta a recusa.
 *
 * @return string Trecho de SQL.
 */
function gestor_perfil_permissao_sql($usuario, $coluna = 'modulo', $listagem = true){
	if(isset($GLOBALS['_GESTOR']['bibliotecas-dados']['usuario'])) gestor_incluir_biblioteca('usuario');

	$administracao = $listagem ? admin_menu_sql((array)$usuario, $coluna) : '';

	if(!function_exists('usuario_equipe_permissao_sql')) return $administracao;

	return usuario_equipe_permissao_sql((int)($usuario['id_usuarios'] ?? 0), $coluna).$administracao;
}

/**
 * Organização (tenant) de um usuário, para projetos e módulos em qualquer controlador (REQ-297).
 *
 * Atalho sempre carregado de `usuario_organizacao_id()`: conta própria devolve o próprio id.
 *
 * @param int|null $id_usuario Usuário consultado; null usa o usuário autenticado.
 *
 * @return int Id da organização, ou 0 sem usuário autenticado.
 */
function gestor_organizacao_id($id_usuario = null){
	if(isset($GLOBALS['_GESTOR']['bibliotecas-dados']['usuario'])) gestor_incluir_biblioteca('usuario');

	if(!function_exists('usuario_organizacao_id')) return (int)$id_usuario;

	return usuario_organizacao_id($id_usuario === null ? null : (int)$id_usuario);
}

/**
 * Slug do perfil que define o plano da organização do usuário autenticado (REQ-297).
 *
 * Plano ligado a perfil é da conta: o sub-usuário usa o do titular, não o do perfil de equipe dele.
 *
 * @return string Slug do perfil do titular, ou vazio sem organização.
 */
function gestor_organizacao_perfil_slug(){
	$id_organizacao = (int)gestor_organizacao_id();

	if(!$id_organizacao || !function_exists('usuario_equipe_perfil_da_conta')) return '';

	$perfil = usuario_equipe_perfil_da_conta($id_organizacao);

	return (string)($perfil['id'] ?? '');
}

// REQ-364: preferências por usuário e avatar canônico (usados por gestor_usuario() e pelo gate da Editbar).
require_once __DIR__.'/usuario-preferencias.php';
// REQ-373: aparências do painel (catálogo `themes` e última camada de CSS).
require_once __DIR__.'/aparencias.php';

?>

<?php
/**
 * REQ-364: preferências por usuário (`usuarios_preferencias`) e avatar canônico.
 *
 * Carregada sempre, junto da biblioteca `gestor` (require no fim de bibliotecas/gestor.php), porque
 * `gestor_usuario()` (gestor/gestor.php) expõe o avatar e o gate da Editbar lê `editbar_ativa`.
 *
 * Contrato para o Core e os projetos (conn2flow-site REQ-258):
 * - `usuario_preferencia_obter($chave, $padrao = null, $usuarioId = null)`: valor validado pela allowlist
 *   (chave desconhecida ou valor fora da lista = `$padrao`, ou o padrão do catálogo quando `$padrao` é null).
 * - `usuario_preferencia_salvar($chave, $valor, $usuarioId = null)`: só chave e valor da allowlist; o
 *   identificador vem da sessão quando omitido. Endpoints NUNCA repassam id vindo do cliente.
 * - `gestor_usuario_avatar($usuario = null)`: ['url' => string|null, 'origem' => 'arquivo'|'gravatar'|'nenhum',
 *   'caminho' => string|null]. `origem = gravatar` só sai quando o servidor já confirmou que a conta tem foto
 *   (REQ-371); sem confirmação a origem é `nenhum` e vale o fallback do template (ícone ou iniciais).
 */

if(!function_exists('usuario_preferencias_catalogo')){
	/**
	 * Allowlist de chaves e valores aceitos, com o padrão de cada uma. Chave com `opcoes` tira os valores aceitos de uma
	 * função, chamada só ao gravar e em usuario_preferencia_obter(); o carregamento confere apenas o `formato`.
	 */
	function usuario_preferencias_catalogo(){
		$catalogo = Array(
			'editbar_ativa' => Array('padrao' => '1', 'valores' => Array('0', '1')),
			'avatar_usar_gravatar' => Array('padrao' => '1', 'valores' => Array('0', '1')),
			'admin_content_width' => Array('padrao' => 'normal', 'valores' => Array('normal', 'expanded', 'full')),
			'ui_reduzir_animacoes' => Array('padrao' => '0', 'valores' => Array('0', '1')),
			// REQ-429: acessibilidade independente do tema (ver gestor_pagina_acessibilidade()).
			'ui_escala_texto' => Array('padrao' => '100', 'valores' => Array('100', '112', '125')),
			'ui_contraste_elevado' => Array('padrao' => '0', 'valores' => Array('0', '1')),
			'dashboard_densidade' => Array('padrao' => 'm', 'valores' => Array('p', 'm', 'g')),
			'dashboard_widgets_primeiro' => Array('padrao' => '0', 'valores' => Array('0', '1')),
			'dashboard_widgets_modo' => Array('padrao' => 'grade', 'valores' => Array('grade', 'lousa')),
		);
		// REQ-373: a aparência só existe como preferência com a flag ligada; os valores vêm do catálogo de temas.
		if(function_exists('aparencia_ativa') && aparencia_ativa()){
			$catalogo[USUARIO_APARENCIA_CHAVE] = Array('padrao' => 'original', 'valores' => Array(),
				'opcoes' => 'aparencia_ids_permitidos', 'formato' => '/^[a-z0-9-]{1,100}(?::[a-z0-9-]{1,100})?$/D');
		}
		return $catalogo;
	}
}

if(!function_exists('usuario_preferencias_dashboard')){
	/**
	 * REQ-373: lista única das chaves que o gravador do Dashboard aceita (nome exato). Chave nova do painel entra aqui.
	 * As `dashboard_widgets_*` ainda dependem da permissão de administrar widgets, conferida no endpoint.
	 */
	function usuario_preferencias_dashboard(){
		return Array(
			'dashboard_aba_ativa',
			'dashboard_cards_order',
			'dashboard_densidade',
			'dashboard_widgets_fonte',
			'dashboard_widgets_layout',
			'dashboard_widgets_modo',
			'dashboard_widgets_primeiro',
			'dashboard_widgets_salvos',
		);
	}
}

if(!function_exists('usuario_preferencia_normalizar')){
	/**
	 * Valor da preferência como string da allowlist, ou null se a chave ou o valor não forem aceitos.
	 * Booleanos e inteiros 0/1 (o dashboard grava `1` decodificado de JSON) viram '0'/'1'.
	 */
	function usuario_preferencia_normalizar($chave, $valor){
		$catalogo = usuario_preferencias_catalogo();
		if(!is_string($chave) || !isset($catalogo[$chave])) return null;
		if(is_bool($valor)) $valor = $valor ? '1' : '0';
		if(is_int($valor)) $valor = (string)$valor;
		if(!is_string($valor)) return null;
		$valor = trim($valor);
		$valores = isset($catalogo[$chave]['opcoes']) ? (array)call_user_func($catalogo[$chave]['opcoes']) : $catalogo[$chave]['valores'];
		return in_array($valor, $valores, true) ? $valor : null;
	}
}

if(!function_exists('usuario_preferencia_chave_reservada')){
	/**
	 * Chave que nenhum endpoint pode gravar com valor livre do cliente (quem aceita chave livre, o dashboard, confere
	 * aqui): as da allowlist que não são do dashboard, e as fixas de `$reservadas`, que valem mesmo fora do catálogo:
	 * a da Aparência (REQ-373), com a flag desligada, e a interna da verificação do Gravatar (REQ-371,
	 * USUARIO_GRAVATAR_CHAVE, definida mais abaixo neste arquivo, na carga). A coluna compara sem diferenciar maiúscula,
	 * acento nem caractere invisível: por isso a chave fora do alfabeto simples também é recusada, e não só o nome exato.
	 */
	function usuario_preferencia_chave_reservada($chave){
		if(!is_string($chave) || preg_match('/^[A-Za-z0-9_.:-]+$/D', $chave) !== 1) return true;
		$reservadas = Array(
			'admin_appearance',
			USUARIO_GRAVATAR_CHAVE,
		);
		foreach(array_merge($reservadas, array_keys(usuario_preferencias_catalogo())) as $reservada){
			if(strncmp($reservada, 'dashboard_', 10) !== 0 && strcasecmp($chave, $reservada) === 0) return true;
		}
		return false;
	}
}

if(!function_exists('usuario_preferencias_usuario_id')){
	/** Id numérico do usuário da sessão (0 = anônimo ou delegado distribuído). */
	function usuario_preferencias_usuario_id(){
		global $_GESTOR;
		return isset($_GESTOR['usuario-id']) ? (int)$_GESTOR['usuario-id'] : 0;
	}
}

if(!function_exists('usuario_preferencias_disponivel')){
	/** A tabela pode chegar depois dos arquivos no update-all: sem ela tudo cai para o padrão. */
	function usuario_preferencias_disponivel(){
		global $_GESTOR;
		// Cache por requisição (evita SHOW COLUMNS repetido); os testes zeram `usuario-preferencias-schema`.
		if(isset($_GESTOR['usuario-preferencias-schema']['preferencias'])) return $_GESTOR['usuario-preferencias-schema']['preferencias'];
		$disponivel = false;
		if(function_exists('banco_campo_existe')){
			try {
				$disponivel = banco_campo_existe('chave', 'usuarios_preferencias') && banco_campo_existe('valor', 'usuarios_preferencias');
			} catch(\Throwable $e){
				$disponivel = false;
			}
		}
		$_GESTOR['usuario-preferencias-schema']['preferencias'] = (bool)$disponivel;
		return (bool)$disponivel;
	}
}

if(!function_exists('usuario_preferencias_carregar')){
	/**
	 * Todas as preferências da allowlist de um usuário, uma consulta por requisição.
	 * Cache em `$_GESTOR['usuario-preferencias-cache'][id]` (também é a costura dos testes).
	 */
	function usuario_preferencias_carregar($usuarioId){
		global $_GESTOR;
		$usuarioId = (int)$usuarioId;
		if($usuarioId <= 0) return Array();
		if(isset($_GESTOR['usuario-preferencias-cache'][$usuarioId])) return $_GESTOR['usuario-preferencias-cache'][$usuarioId];

		$valores = Array();
		$gravatar = null;
		if(usuario_preferencias_disponivel()){
			try {
				$chaves = Array("'".USUARIO_GRAVATAR_CHAVE."'");
				$catalogo = usuario_preferencias_catalogo();
				foreach(array_keys($catalogo) as $chave) $chaves[] = "'".$chave."'";
				$linhas = banco_sql("SELECT chave, valor FROM usuarios_preferencias WHERE id_usuarios=".$usuarioId
					." AND chave IN (".implode(',', $chaves).")");
				foreach((array)$linhas as $linha){
					// REQ-371: verificação do Gravatar vem na mesma consulta, mas fica fora das preferências.
					if(($linha['chave'] ?? '') === USUARIO_GRAVATAR_CHAVE){
						$gravatar = (string)($linha['valor'] ?? '');
						continue;
					}
					$formato = $catalogo[(string)($linha['chave'] ?? '')]['formato'] ?? null;
					$valor = $formato !== null
						? (preg_match($formato, (string)($linha['valor'] ?? '')) === 1 ? (string)$linha['valor'] : null)
						: usuario_preferencia_normalizar((string)($linha['chave'] ?? ''), (string)($linha['valor'] ?? ''));
					if($valor !== null) $valores[$linha['chave']] = $valor;
				}
			} catch(\Throwable $e){
				$valores = Array();
			}
		}

		$_GESTOR['usuario-preferencias-cache'][$usuarioId] = $valores;
		$_GESTOR['usuario-gravatar-cache'][$usuarioId] = $gravatar;
		return $valores;
	}
}

if(!function_exists('usuario_preferencia_obter')){
	function usuario_preferencia_obter($chave, $padrao = null, $usuarioId = null){
		$catalogo = usuario_preferencias_catalogo();
		if(!is_string($chave) || !isset($catalogo[$chave])) return $padrao;
		if($padrao === null) $padrao = $catalogo[$chave]['padrao'];
		$usuarioId = $usuarioId === null ? usuario_preferencias_usuario_id() : (int)$usuarioId;
		$valores = usuario_preferencias_carregar($usuarioId);
		if(!array_key_exists($chave, $valores)) return $padrao;
		return isset($catalogo[$chave]['opcoes']) ? (usuario_preferencia_normalizar($chave, $valores[$chave]) ?? $padrao) : $valores[$chave];
	}
}

if(!function_exists('usuario_preferencia_salvar')){
	/** @return bool false para chave/valor fora da allowlist, usuário anônimo, tabela ausente ou erro de banco. */
	function usuario_preferencia_salvar($chave, $valor, $usuarioId = null){
		global $_GESTOR;
		$valor = usuario_preferencia_normalizar($chave, $valor);
		if($valor === null) return false;
		$usuarioId = $usuarioId === null ? usuario_preferencias_usuario_id() : (int)$usuarioId;
		if($usuarioId <= 0 || !usuario_preferencias_disponivel()) return false;
		try {
			// Chave e valor já passaram pela allowlist; o escape fica como segunda barreira.
			$ok = banco_query("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES ("
				.$usuarioId.", '".banco_escape_field($chave)."', '".banco_escape_field($valor)."') ON DUPLICATE KEY UPDATE valor=VALUES(valor)");
		} catch(\Throwable $e){
			return false;
		}
		if($ok === false) return false;
		if(isset($_GESTOR['usuario-preferencias-cache'][$usuarioId])) $_GESTOR['usuario-preferencias-cache'][$usuarioId][$chave] = $valor;
		return true;
	}
}

if(!function_exists('usuario_preferencia_salvar_pedido')){
	/**
	 * REQ-373: caminho único dos endpoints que gravam UMA preferência escolhida pelo usuário (topbar e perfil).
	 * Método e CSRF são conferidos antes, pelo roteador e pelo endpoint; a mensagem também é de cada endpoint.
	 *
	 * @param int           $usuarioId  Id da SESSÃO, nunca do cliente.
	 * @param array|null    $permitidas Chaves que o usuário pode alterar nesta tela (null = sem restrição extra).
	 * @param callable|null $gravar     Gravador (chave, valor, id) => bool; padrão usuario_preferencia_salvar().
	 * @return array ['codigo' => 200|400|401|403|500|503, 'valor' => string|null] — só 200 significa gravado.
	 */
	function usuario_preferencia_salvar_pedido($chave, $valor, $usuarioId, $permitidas = null, $gravar = null){
		if((int)$usuarioId <= 0) return Array('codigo' => 401, 'valor' => null);
		$valor = usuario_preferencia_normalizar($chave, $valor);
		if($valor === null) return Array('codigo' => 400, 'valor' => null);
		if(is_array($permitidas) && !in_array($chave, $permitidas, true)) return Array('codigo' => 403, 'valor' => null);
		if($gravar === null){
			if(!usuario_preferencias_disponivel()) return Array('codigo' => 503, 'valor' => null);
			$gravar = 'usuario_preferencia_salvar';
		}
		if(!call_user_func($gravar, $chave, $valor, (int)$usuarioId)) return Array('codigo' => 500, 'valor' => null);
		return Array('codigo' => 200, 'valor' => $valor);
	}
}

if(!function_exists('usuario_editbar_ativa')){
	/** A Editbar segue ligada por padrão; só o valor '0' gravado pelo usuário a desliga. */
	function usuario_editbar_ativa($usuarioId = null){
		return usuario_preferencia_obter('editbar_ativa', '1', $usuarioId) !== '0';
	}
}

if(!function_exists('gestor_html_atributo_aplicar')){
	/** Acrescenta `$nome="$valor"` à tag <html> (uma vez; não duplica se a tag já tiver o atributo). Nome e valor são do próprio sistema. */
	function gestor_html_atributo_aplicar($html, $nome, $valor){
		if(!is_string($html)) return $html;
		return preg_replace_callback('/<html\b[^>]*>/i', function($m) use ($nome, $valor){
			if(stripos($m[0], $nome) !== false) return $m[0];
			return preg_replace('/^<html\b/i', '<html '.$nome.'="'.$valor.'"', $m[0]);
		}, $html, 1);
	}
}

if(!function_exists('gestor_html_movimento_reduzido_aplicar')){
	/** Acrescenta `data-c2f-reduced-motion="1"` à tag <html>. */
	function gestor_html_movimento_reduzido_aplicar($html){
		return gestor_html_atributo_aplicar($html, 'data-c2f-reduced-motion', '1');
	}
}

if(!function_exists('gestor_html_do_painel')){
	/** O HTML é de um layout do painel: traz a marca dos temas ou, numa cópia antiga do layout, a casca do painel. */
	function gestor_html_do_painel($html){
		return aparencia_html_suportado($html) || preg_match('/\sid="c2f-admin-shell"/', (string)$html) === 1;
	}
}

if(!function_exists('gestor_pagina_acessibilidade')){
	/**
	 * REQ-429: escala de texto e contraste elevado do usuário logado, em `data-c2f-escala-texto` e `data-c2f-contraste` no
	 * <html>; as regras estão no fim do controles.css. No padrão o HTML não muda. Não depende da flag de aparências.
	 *
	 * Enfileirada por controles_incluir() e executada depois do layout. Só vale em página do painel: a biblioteca de
	 * controles também pode entrar numa página pública do site, que fica como está. Conteúdo do autor mostrado dentro do
	 * painel (`data-c2f-area-tema="nao"`) mantém as cores, mas cresce com a raiz e recebe o contorno de foco. Em iframe a
	 * casca não existe; vale o layout que a página teria fora dele. Contexto distribuído não recebe os atributos, como
	 * em aparencia_pagina_estado().
	 */
	function gestor_pagina_acessibilidade(){
		global $_GESTOR;
		if(empty($_GESTOR['usuario-id']) || (int)$_GESTOR['usuario-id'] <= 0 || !isset($_GESTOR['pagina'])) return;
		if(!empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame'])) return;
		$escala = usuario_preferencia_obter('ui_escala_texto');
		$contraste = usuario_preferencia_obter('ui_contraste_elevado') === '1';
		if($escala === '100' && !$contraste) return;

		$painel = gestor_html_do_painel($_GESTOR['pagina']);
		if(!$painel && !empty($_GESTOR['paginaIframe']) && (string)($_GESTOR['layout#id'] ?? '') !== ''){
			// gestor_layout() anota o framework do último layout lido: o que vale é o do layout da página.
			$framework = $_GESTOR['layout#framework_css'] ?? null;
			$original = gestor_layout(Array('id' => $_GESTOR['layout#id'], 'return_css' => true));
			$_GESTOR['layout#framework_css'] = $framework;
			$painel = is_array($original) && gestor_html_do_painel($original['html'] ?? '');
		}
		if(!$painel) return;

		if($contraste) $_GESTOR['pagina'] = gestor_html_atributo_aplicar($_GESTOR['pagina'], 'data-c2f-contraste', 'alto');
		if($escala !== '100') $_GESTOR['pagina'] = gestor_html_atributo_aplicar($_GESTOR['pagina'], 'data-c2f-escala-texto', $escala);
	}
}

// =========================== Avatar

if(!function_exists('gestor_usuario_avatar_extensoes')){
	function gestor_usuario_avatar_extensoes(){
		return Array('jpg', 'jpeg', 'png', 'webp', 'gif');
	}
}

if(!function_exists('gestor_usuario_avatar_caminho_seguro')){
	/**
	 * Caminho relativo seguro de uma foto de perfil sob contents/, ou null.
	 * Aceita os nomes que o admin-arquivos grava (`arquivo_nome_sanitizar`): letras com acento, vírgula,
	 * espaço, parênteses, `&+;=@!'[]~$#%` etc. — a URL sai com `rawurlencode` por segmento.
	 * Recusa protocolo/unidade (`:`), caminho absoluto e `//`, `.`/`..`, segmento oculto (`.x`), barra
	 * invertida, os proibidos do admin-arquivos (`*?"<>|`), bytes de controle, controles Unicode e
	 * marcas bidirecionais, UTF-8 inválido e extensão que não seja de imagem raster.
	 */
	function gestor_usuario_avatar_caminho_seguro($caminho){
		if(!is_string($caminho)) return null;
		$caminho = trim($caminho);
		if($caminho === '' || strlen($caminho) > 512) return null;
		// /u devolve false com UTF-8 inválido: também é recusa.
		if(preg_match('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\\\\:*?"<>|]/u', $caminho) !== 0) return null;
		if($caminho[0] === '/') return null;
		$segmentos = explode('/', $caminho);
		foreach($segmentos as $segmento){
			if($segmento === '' || $segmento === '.' || $segmento === '..') return null;
			if($segmento[0] === '.' || trim($segmento) !== $segmento) return null;
		}
		$extensao = strtolower(pathinfo(end($segmentos), PATHINFO_EXTENSION));
		if(!in_array($extensao, gestor_usuario_avatar_extensoes(), true)) return null;
		return implode('/', $segmentos);
	}
}

if(!function_exists('gestor_usuario_gravatar_hash')){
	/** Hash SHA-256 do e-mail normalizado (identificador do Gravatar), ou null sem e-mail válido. */
	function gestor_usuario_gravatar_hash($email){
		if(!is_string($email)) return null;
		$email = strtolower(trim($email));
		if($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) return null;
		return hash('sha256', $email);
	}
}

if(!function_exists('gestor_usuario_gravatar_url')){
	/**
	 * URL oficial do Gravatar, ou null sem e-mail válido.
	 * REQ-371: `d=mp` (silhueta genérica, HTTP 200) e não `d=404`: se a foto for apagada lá enquanto a
	 * verificação ainda vale, o navegador não registra erro no console.
	 */
	function gestor_usuario_gravatar_url($email, $tamanho = 160){
		$hash = gestor_usuario_gravatar_hash($email);
		return $hash === null ? null : 'https://www.gravatar.com/avatar/'.$hash.'?s='.(int)$tamanho.'&d=mp';
	}
}

// =========================== Existência da foto no Gravatar (REQ-371)
//
// O <img> só recebe a URL do Gravatar quando o SERVIDOR já confirmou que a conta tem foto; assim quem não tem
// nunca gera 404 no console e fica com o fallback do template (ícone ou iniciais). A confirmação fica em
// `usuarios_preferencias` (chave interna, fora da allowlist e recusada por `usuario_preferencia_chave_reservada`) e
// é renovada DEPOIS da resposta, no encerramento da requisição. Não há rota pública nem endereço vindo de fora.

if(!defined('USUARIO_GRAVATAR_CHAVE')){
	define('USUARIO_GRAVATAR_CHAVE', 'avatar_gravatar_verificacao');
	define('USUARIO_GRAVATAR_TTL', 86400);      // resposta do Gravatar, com ou sem foto
	define('USUARIO_GRAVATAR_TTL_FALHA', 900);  // rede fora, 429, 5xx
	define('USUARIO_GRAVATAR_RESERVA', 60);     // reduz consultas repetidas do mesmo usuário (não é uma trava)
	define('USUARIO_GRAVATAR_RECENTE', 60);     // idade máxima aceita na ação explícita do perfil
}

if(!function_exists('gestor_usuario_gravatar_estado')){
	/**
	 * Função pura. Valor gravado: `<sim|nao|?>:<hash do e-mail>:<timestamp da próxima verificação>`.
	 * Valor ausente, malformado ou de outro e-mail = desconhecido e vencido.
	 * `recente`: gravado há até USUARIO_GRAVATAR_RECENTE segundos. A idade sai do prazo (resposta ou falha); um
	 * resultado a ~15 min de vencer se confunde com falha recente, o que só adia a nova consulta em 1 minuto.
	 * @return array ['existe' => true|false|null, 'vencida' => bool, 'recente' => bool]
	 */
	function gestor_usuario_gravatar_estado($valor, $hash, $agora){
		if(!is_string($valor) || preg_match('/^(sim|nao|\?):([a-f0-9]{64}):([0-9]{1,12})$/D', $valor, $m) !== 1 || $m[2] !== $hash){
			return Array('existe' => null, 'vencida' => true, 'recente' => false);
		}
		$mapa = Array('sim' => true, 'nao' => false, '?' => null);
		$proxima = (int)$m[3];
		// Data além do maior TTL (relógio do servidor corrigido) também conta como vencida.
		$vencida = $proxima <= $agora || $proxima > $agora + USUARIO_GRAVATAR_TTL;
		$resta = $proxima - $agora;
		$recente = !$vencida && ($resta >= USUARIO_GRAVATAR_TTL - USUARIO_GRAVATAR_RECENTE
			|| ($resta <= USUARIO_GRAVATAR_TTL_FALHA && $resta >= USUARIO_GRAVATAR_TTL_FALHA - USUARIO_GRAVATAR_RECENTE));
		return Array('existe' => $mapa[$m[1]], 'vencida' => $vencida, 'recente' => $recente);
	}
}

if(!function_exists('gestor_usuario_gravatar_consultar')){
	/** Pergunta ao Gravatar (destino fixo, 2 s no total): true = tem foto, false = não tem, null = sem resposta útil. */
	function gestor_usuario_gravatar_consultar($hash){
		if(!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1 || !function_exists('curl_init') || !function_exists('curl_exec')) return null;
		$ch = curl_init('https://www.gravatar.com/avatar/'.$hash.'?s=1&d=404');
		if(!$ch) return null;
		curl_setopt_array($ch, Array(
			CURLOPT_NOBODY => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT_MS => 1000,
			CURLOPT_TIMEOUT => 2,
			CURLOPT_NOSIGNAL => true,
		));
		curl_exec($ch);
		$codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		unset($ch);
		return $codigo === 200 ? true : ($codigo === 404 ? false : null);
	}
}

if(!function_exists('gestor_usuario_gravatar_gravar')){
	function gestor_usuario_gravatar_gravar($usuarioId, $existe, $hash, $proxima){
		global $_GESTOR;
		$usuarioId = (int)$usuarioId;
		if($usuarioId <= 0 || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) return false;
		$valor = ($existe === null ? '?' : ($existe ? 'sim' : 'nao')).':'.$hash.':'.(int)$proxima;
		if(isset($_GESTOR['usuario-gravatar-gravar'])){
			$ok = $_GESTOR['usuario-gravatar-gravar']($usuarioId, $valor); // costura dos testes
		} else {
			if(!usuario_preferencias_disponivel()) return false;
			try {
				$ok = banco_query("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (".$usuarioId.", '"
					.USUARIO_GRAVATAR_CHAVE."', '".$valor."') ON DUPLICATE KEY UPDATE valor=VALUES(valor)");
			} catch(\Throwable $e){
				return false;
			}
		}
		if($ok === false) return false;
		$_GESTOR['usuario-gravatar-cache'][$usuarioId] = $valor;
		return true;
	}
}

if(!function_exists('gestor_usuario_gravatar_verificar')){
	/**
	 * Renova a verificação de um usuário, se ainda estiver vencida (com `$explicita`, se não for recente). A
	 * reserva gravada antes da consulta reduz as repetidas, mas não é atômica: duas requisições simultâneas
	 * ainda podem perguntar as duas, sem prejuízo. Sem conseguir gravar, nem consulta (nunca vira uma consulta
	 * por requisição). Sem resposta útil, o último resultado conhecido continua valendo.
	 */
	function gestor_usuario_gravatar_verificar($usuarioId, $hash, $explicita = false){
		global $_GESTOR;
		$agora = time();
		usuario_preferencias_carregar($usuarioId);
		$estado = gestor_usuario_gravatar_estado($_GESTOR['usuario-gravatar-cache'][(int)$usuarioId] ?? null, $hash, $agora);
		if($explicita ? $estado['recente'] : !$estado['vencida']) return $estado['existe'];
		if(!gestor_usuario_gravatar_gravar($usuarioId, $estado['existe'], $hash, $agora + USUARIO_GRAVATAR_RESERVA)) return $estado['existe'];
		$consultar = $_GESTOR['usuario-gravatar-consultar'] ?? 'gestor_usuario_gravatar_consultar'; // costura dos testes
		$existe = $consultar($hash);
		if($existe === null){
			gestor_usuario_gravatar_gravar($usuarioId, $estado['existe'], $hash, $agora + USUARIO_GRAVATAR_TTL_FALHA);
			return $estado['existe'];
		}
		gestor_usuario_gravatar_gravar($usuarioId, $existe, $hash, $agora + USUARIO_GRAVATAR_TTL);
		return $existe;
	}
}

if(!function_exists('gestor_usuario_gravatar_permitido')){
	/** Nada de consulta externa na linha de comando, na Demo nem com o banco apontado para outro site. */
	function gestor_usuario_gravatar_permitido(){
		global $_GESTOR, $_BANCO;
		if(isset($_GESTOR['usuario-gravatar-consultar'])) return true; // costura dos testes
		if(PHP_SAPI === 'cli' || !empty($_BANCO['distribuido'])) return false;
		return !(function_exists('demo_ativo') && demo_ativo());
	}
}

if(!function_exists('gestor_usuario_gravatar_agendar')){
	/** Agenda a verificação para depois da resposta: no máximo um usuário por requisição. */
	function gestor_usuario_gravatar_agendar($usuarioId, $hash){
		global $_GESTOR;
		if(isset($_GESTOR['usuario-gravatar-agendado']) || !gestor_usuario_gravatar_permitido()) return false;
		$_GESTOR['usuario-gravatar-agendado'] = Array((int)$usuarioId, $hash);
		if(PHP_SAPI === 'cli') return true;
		register_shutdown_function(function(){
			// Registrada de novo para rodar por último, depois das funções de encerramento que ainda emitem cabeçalho.
			register_shutdown_function(function(){
				global $_GESTOR;
				if(!gestor_usuario_gravatar_permitido()) return;
				ignore_user_abort(true);
				if(function_exists('fastcgi_finish_request')) fastcgi_finish_request();
				elseif(function_exists('litespeed_finish_request')) litespeed_finish_request();
				gestor_usuario_gravatar_verificar($_GESTOR['usuario-gravatar-agendado'][0], $_GESTOR['usuario-gravatar-agendado'][1]);
			});
		});
		return true;
	}
}

if(!function_exists('gestor_usuario_avatar_resolver')){
	/**
	 * Função pura da prioridade: arquivo local seguro (existente, quando `$contentsPath` é informado)
	 * → Gravatar (se `$usarGravatar`) → nenhum.
	 *
	 * @param array       $usuario      Precisa de `avatar` e/ou `email`.
	 * @param bool        $usarGravatar Preferência `avatar_usar_gravatar` do dono do avatar.
	 * @param string      $urlBase      URL base absoluta e sem idioma dos conteúdos
	 *                                  (`$_GESTOR['url-full-http-sem-lang']`; `url-full` não serve: sem protocolo e com `en/`).
	 * @param string|null $contentsPath Raiz física de conteúdos para conferir que o arquivo existe.
	 */
	function gestor_usuario_avatar_resolver(array $usuario, $usarGravatar, $urlBase, $contentsPath = null){
		$caminho = gestor_usuario_avatar_caminho_seguro($usuario['avatar'] ?? null);
		if($caminho !== null && $contentsPath !== null){
			$base = rtrim(str_replace('\\', '/', (string)$contentsPath), '/');
			if($base === '' || !is_file($base.'/'.$caminho)) $caminho = null;
		}
		if($caminho !== null){
			$url = rtrim((string)$urlBase, '/').'/'.implode('/', array_map('rawurlencode', explode('/', $caminho)));
			return Array('url' => $url, 'origem' => 'arquivo', 'caminho' => $caminho);
		}
		if($usarGravatar){
			$gravatar = gestor_usuario_gravatar_url($usuario['email'] ?? null);
			if($gravatar !== null) return Array('url' => $gravatar, 'origem' => 'gravatar', 'caminho' => null);
		}
		return Array('url' => null, 'origem' => 'nenhum', 'caminho' => null);
	}
}

if(!function_exists('gestor_usuario_avatar')){
	/**
	 * Avatar de um usuário (padrão: o da sessão, via gestor_usuario()).
	 * O Gravatar respeita a preferência `avatar_usar_gravatar` DO DONO do avatar (`id_usuarios`) e só aparece
	 * depois de confirmado pelo servidor (REQ-371). Verificação vencida é renovada após a resposta, com o último
	 * resultado valendo até lá; `$verificarAgora` (ação explícita do usuário no perfil) pergunta já, em até 2 s,
	 * salvo resultado recente: quem acabou de cadastrar a foto não espera o TTL de um "não".
	 */
	function gestor_usuario_avatar($usuario = null, $verificarAgora = false){
		global $_GESTOR;
		if($usuario === null) $usuario = function_exists('gestor_usuario') ? gestor_usuario() : null;
		if(!is_array($usuario)) return Array('url' => null, 'origem' => 'nenhum', 'caminho' => null);
		$base = (string)($_GESTOR['url-full-http-sem-lang'] ?? ($_GESTOR['url-raiz-sem-lang'] ?? ($_GESTOR['url-raiz'] ?? '/')));
		$contents = $_GESTOR['contents-path'] ?? null;

		// Com foto própria, Gravatar desligado ou sem e-mail, o Gravatar nem é consultado.
		$resolvido = gestor_usuario_avatar_resolver($usuario, false, $base, $contents);
		if($resolvido['url'] !== null) return $resolvido;
		$id = (int)($usuario['id_usuarios'] ?? 0);
		if($id <= 0 || usuario_preferencia_obter('avatar_usar_gravatar', '1', $id) === '0') return $resolvido;
		$hash = gestor_usuario_gravatar_hash($usuario['email'] ?? null);
		if($hash === null) return $resolvido;

		$estado = gestor_usuario_gravatar_estado($_GESTOR['usuario-gravatar-cache'][$id] ?? null, $hash, time());
		$existe = $estado['existe'];
		if($verificarAgora && !$estado['recente'] && gestor_usuario_gravatar_permitido()) $existe = gestor_usuario_gravatar_verificar($id, $hash, true);
		elseif($estado['vencida']) gestor_usuario_gravatar_agendar($id, $hash);
		return $existe === true ? gestor_usuario_avatar_resolver($usuario, true, $base, $contents) : $resolvido;
	}
}

if(!function_exists('gestor_usuario_avatar_html_aplicar')){
	/**
	 * Preenche os blocos `<!-- $bloco < --> … <!-- $bloco > -->` de um template (o <img> do avatar vive no
	 * recurso, não no PHP). Com URL: tira os marcadores e troca `#c2f-avatar-url#` / `#c2f-avatar-origem#`;
	 * sem URL: remove os blocos e o ícone padrão do template aparece. Vale para todas as ocorrências.
	 */
	function gestor_usuario_avatar_html_aplicar($html, $bloco, $avatar){
		if(!is_string($html)) return $html;
		$url = is_array($avatar) ? ($avatar['url'] ?? null) : null;
		$temUrl = is_string($url) && $url !== '';
		$origem = is_array($avatar) && ($avatar['origem'] ?? '') === 'gravatar' ? 'gravatar' : 'arquivo';
		$padrao = '/'.preg_quote('<!-- '.$bloco.' < -->', '/').'(.*?)'.preg_quote('<!-- '.$bloco.' > -->', '/').'/s';
		return preg_replace_callback($padrao, function($m) use ($temUrl, $url, $origem){
			if(!$temUrl) return '';
			return strtr($m[1], Array(
				'#c2f-avatar-url#' => htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
				'#c2f-avatar-origem#' => $origem,
			));
		}, $html);
	}
}

if(!function_exists('gestor_usuario_avatar_atualizar')){
	/**
	 * Grava no cache da sessão (`$_GESTOR['usuario']`) o caminho do avatar e as chaves derivadas
	 * `avatar_url`/`avatar_origem`. Chamada por gestor_usuario() e depois de trocar/remover a foto
	 * (aí com `$verificarAgora`, para a resposta já trazer o Gravatar de quem tem).
	 */
	function gestor_usuario_avatar_atualizar($avatar, $verificarAgora = false){
		global $_GESTOR;
		if(!isset($_GESTOR['usuario']) || !is_array($_GESTOR['usuario'])) return null;
		$_GESTOR['usuario']['avatar'] = gestor_usuario_avatar_caminho_seguro($avatar);
		$resolvido = gestor_usuario_avatar($_GESTOR['usuario'], $verificarAgora);
		$_GESTOR['usuario']['avatar_url'] = $resolvido['url'];
		$_GESTOR['usuario']['avatar_origem'] = $resolvido['origem'];
		return $resolvido;
	}
}

if(!function_exists('gestor_usuario_avatar_coluna_existe')){
	/** A coluna `usuarios.avatar` chega pela migration, depois dos arquivos: só lida/gravada após conferir. */
	function gestor_usuario_avatar_coluna_existe(){
		global $_GESTOR;
		if(isset($_GESTOR['usuario-preferencias-schema']['avatar'])) return $_GESTOR['usuario-preferencias-schema']['avatar'];
		$existe = false;
		if(function_exists('banco_campo_existe')){
			try {
				$existe = (bool)banco_campo_existe('avatar', 'usuarios');
			} catch(\Throwable $e){
				$existe = false;
			}
		}
		$_GESTOR['usuario-preferencias-schema']['avatar'] = $existe;
		return $existe;
	}
}

// =========================== Envio direto de foto (GD)

if(!function_exists('usuario_avatar_upload_limite_bytes')){
	function usuario_avatar_upload_limite_bytes(){ return 3 * 1024 * 1024; }
}

if(!function_exists('usuario_avatar_pasta')){
	/** Pasta dedicada, relativa a contents/. */
	function usuario_avatar_pasta(){ return 'avatares'; }
}

if(!function_exists('usuario_avatar_envio_proprio')){
	/** O caminho é uma foto enviada direto (nome aleatório na pasta dedicada)? Só essas são apagadas. */
	function usuario_avatar_envio_proprio($caminho){
		// Aceita o formato novo `u<id>-<hex32>.<ext>` e o antigo `<hex32>.<ext>` (já gravado nos Labs).
		return is_string($caminho) && preg_match('#^'.preg_quote(usuario_avatar_pasta(), '#').'/(u[0-9]+-)?[a-f0-9]{32}\.(webp|jpg|png)$#D', $caminho) === 1;
	}
}

if(!function_exists('usuario_avatar_arquivo_apagavel')){
	/**
	 * Decide se o arquivo anterior pode ser apagado do disco ao trocar/remover o avatar do usuário `$usuarioId`.
	 * Exige (1) envio direto (`avatares/…`), (2) prefixo `u<id>-`, quando houver, igual ao do usuário e
	 * (3) nenhum outro usuário referenciando o arquivo (`$outrosUsam($caminho, $usuarioId)` > 0 bloqueia).
	 * Erro ao consultar os outros registros também bloqueia: na dúvida, o arquivo fica.
	 */
	function usuario_avatar_arquivo_apagavel($caminho, $usuarioId, callable $outrosUsam){
		if(!usuario_avatar_envio_proprio($caminho)) return false;
		$usuarioId = (int)$usuarioId;
		if($usuarioId <= 0) return false;
		$nome = substr($caminho, strlen(usuario_avatar_pasta()) + 1);
		if(preg_match('#^u([0-9]+)-#', $nome, $m) === 1 && (int)$m[1] !== $usuarioId) return false;
		try {
			return (int)$outrosUsam($caminho, $usuarioId) === 0;
		} catch(\Throwable $e){
			return false;
		}
	}
}

if(!function_exists('usuario_avatar_upload_processar')){
	/**
	 * Valida e re-encoda uma foto enviada: tamanho (1 byte a 3 MB), MIME real por finfo (JPEG/PNG/WebP;
	 * SVG, PHP, HTML e o resto são recusados), dimensões (até 8000 px por lado), decodificação GD com
	 * `\Throwable` capturado, recorte quadrado central em 320×320 e gravação atômica com nome aleatório.
	 *
	 * @param string $tmp       Arquivo recebido (tmp_name).
	 * @param string $pastaAbs  Pasta absoluta de destino (criada se faltar).
	 * @param string $erro      Código do erro: tamanho|tipo|dimensoes|gd|gravar.
	 * @param int    $usuarioId Dono do envio: o nome ganha o prefixo `u<id>-` (0 = sem prefixo).
	 * @return string|false Nome do arquivo gerado (sem pasta) ou false.
	 */
	function usuario_avatar_upload_processar($tmp, $pastaAbs, &$erro = null, $usuarioId = 0){
		$erro = null;
		if(!is_string($tmp) || $tmp === '' || !is_file($tmp)){ $erro = 'tipo'; return false; }
		$tamanho = @filesize($tmp);
		if($tamanho === false || $tamanho <= 0 || $tamanho > usuario_avatar_upload_limite_bytes()){ $erro = 'tamanho'; return false; }

		$mime = '';
		if(class_exists('finfo')){
			$finfo = new \finfo(FILEINFO_MIME_TYPE);
			// Arquivo ilegível (antivírus, permissão) devolve false: recusado como tipo desconhecido.
			$mime = (string)@$finfo->file($tmp);
		}
		$leitores = Array('image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp');
		if(!isset($leitores[$mime])){ $erro = 'tipo'; return false; }

		$info = @getimagesize($tmp);
		if(!$info || empty($info[0]) || empty($info[1]) || ($info['mime'] ?? '') !== $mime){ $erro = 'tipo'; return false; }
		$largura = (int)$info[0];
		$altura = (int)$info[1];
		if($largura > 8000 || $altura > 8000 || $largura * $altura > 40000000){ $erro = 'dimensoes'; return false; }

		$leitor = $leitores[$mime];
		if(!function_exists($leitor) || !function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')){ $erro = 'gd'; return false; }
		$saidas = Array('webp' => 'imagewebp', 'jpg' => 'imagejpeg', 'png' => 'imagepng');
		$extensao = null;
		foreach($saidas as $ext => $funcao){ if(function_exists($funcao)){ $extensao = $ext; break; } }
		if($extensao === null){ $erro = 'gd'; return false; }

		$origem = null;
		$destino = null;
		$temporario = null;
		try {
			$origem = @$leitor($tmp);
			if(!$origem){ $erro = 'tipo'; return false; }
			$lado = min($largura, $altura);
			$x = (int)floor(($largura - $lado) / 2);
			$y = (int)floor(($altura - $lado) / 2);
			$destino = imagecreatetruecolor(320, 320);
			if(!$destino){ $erro = 'gd'; return false; }
			if($extensao !== 'jpg'){
				imagealphablending($destino, false);
				imagesavealpha($destino, true);
				imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 0, 0, 0, 127));
			} else {
				imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
			}
			if(!imagecopyresampled($destino, $origem, 0, 0, $x, $y, 320, 320, $lado, $lado)){ $erro = 'gd'; return false; }

			$pastaAbs = rtrim(str_replace('\\', '/', (string)$pastaAbs), '/');
			if(!is_dir($pastaAbs) && !@mkdir($pastaAbs, 0755, true) && !is_dir($pastaAbs)){ $erro = 'gravar'; return false; }
			$nome = ((int)$usuarioId > 0 ? 'u'.(int)$usuarioId.'-' : '').bin2hex(random_bytes(16)).'.'.$extensao;
			$temporario = $pastaAbs.'/.'.$nome.'.tmp';
			$gravou = $extensao === 'webp' ? imagewebp($destino, $temporario, 85)
				: ($extensao === 'jpg' ? imagejpeg($destino, $temporario, 85) : imagepng($destino, $temporario, 6));
			if(!$gravou || !is_file($temporario) || filesize($temporario) <= 0 || !@rename($temporario, $pastaAbs.'/'.$nome)){
				$erro = 'gravar';
				return false;
			}
			$temporario = null;
			return $nome;
		} catch(\Throwable $e){
			$erro = 'gd';
			return false;
		} finally {
			if($temporario !== null && is_file($temporario)) @unlink($temporario);
			if($origem && function_exists('imagedestroy') && PHP_VERSION_ID < 80000) imagedestroy($origem);
			if($destino && function_exists('imagedestroy') && PHP_VERSION_ID < 80000) imagedestroy($destino);
		}
	}
}

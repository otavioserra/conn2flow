<?php

/**
 * Biblioteca de IP - Funções para validação e obtenção de endereços IP
 *
 * @version 1.1.0
 */

global $_GESTOR;

$_GESTOR['biblioteca-ip']							=	Array(
	'versao' => '1.1.0',
);

// ===== Funções auxiliares

/**
 * Indica se o endereço é de loopback: IPv4 `127.0.0.0/8`, IPv6 `::1` ou IPv4 mapeado `::ffff:127.x.x.x`.
 *
 * @param string $ip Endereço a verificar.
 * @return bool
 */
function ip_loopback($ip){
	if(!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) return false;

	$ip = strtolower($ip);

	if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) return strpos($ip, '127.') === 0;

	$binario = inet_pton($ip);
	if($binario === false) return false;
	if($binario === inet_pton('::1')) return true;

	// IPv4 mapeado em IPv6 (::ffff:127.0.0.1).
	return substr($binario, 0, 12) === str_repeat("\0", 10)."\xff\xff" && ord($binario[12]) === 127;
}

/**
 * Indica se um IP corresponde a uma regra: IP exato ou faixa CIDR (`10.0.0.0/8`, `fd00::/8`).
 *
 * @param string $ip Endereço a verificar.
 * @param string $regra IP ou faixa CIDR.
 * @return bool
 */
function ip_corresponde($ip, $regra){
	if(!is_string($ip) || !is_string($regra)) return false;

	$regra = trim($regra);
	$ipBin = @inet_pton($ip);
	if($regra === '' || $ipBin === false) return false;

	if(strpos($regra, '/') === false){
		$regraBin = @inet_pton($regra);
		return $regraBin !== false && $regraBin === $ipBin;
	}

	list($rede, $bits) = explode('/', $regra, 2);
	$redeBin = @inet_pton($rede);
	if($redeBin === false || !ctype_digit($bits) || strlen($redeBin) !== strlen($ipBin)) return false;

	$bits = (int)$bits;
	if($bits > strlen($ipBin) * 8) return false;

	$bytes = intdiv($bits, 8);
	if(substr($ipBin, 0, $bytes) !== substr($redeBin, 0, $bytes)) return false;

	$resto = $bits % 8;
	if($resto === 0) return true;

	$mascara = (0xff << (8 - $resto)) & 0xff;
	return (ord($ipBin[$bytes]) & $mascara) === (ord($redeBin[$bytes]) & $mascara);
}

/** Valida IP ou CIDR com o mesmo parser usado para conferir proxies. */
function ip_regra_valida(string $regra): bool {
	$regra = trim($regra);
	return ip_corresponde(explode('/', $regra, 2)[0], $regra);
}

/**
 * Lista os proxies reversos confiáveis: loopback (`127.0.0.1`, `::1`) e os IPs ou faixas de
 * `$_CONFIG['oauth-trusted-proxy-ips']` e `$_CONFIG['trusted-proxy-ips']`.
 *
 * @global array $_CONFIG Configurações do sistema.
 *
 * @param array|null $config Configuração alternativa (testes). Padrão: `$_CONFIG`.
 * @return array Lista de IPs ou faixas CIDR.
 */
function ip_proxies_confiaveis($config = null){
	global $_CONFIG;

	$config = is_array($config) ? $config : (is_array($_CONFIG ?? null) ? $_CONFIG : Array());

	$proxies = Array('127.0.0.1', '::1');

	foreach(Array('oauth-trusted-proxy-ips', 'trusted-proxy-ips') as $chave){
		if(empty($config[$chave])) continue;
		$lista = is_array($config[$chave]) ? $config[$chave] : explode(',', (string)$config[$chave]);
		foreach($lista as $item){
			$item = trim((string)$item);
			if($item !== '') $proxies[] = $item;
		}
	}

	return array_values(array_unique($proxies));
}

/**
 * Indica se o IP é de um proxy reverso confiável (loopback ou lista configurada).
 *
 * @param string $ip Endereço a verificar.
 * @param array $proxies Lista de IPs ou faixas CIDR.
 * @return bool
 */
function ip_proxy_confiavel($ip, $proxies){
	if(ip_loopback($ip)) return true;

	foreach((array)$proxies as $regra){
		if(ip_corresponde($ip, (string)$regra)) return true;
	}

	return false;
}

// ===== Funções principais

/**
 * Valida um endereço IP.
 *
 * Verifica se um IP é válido e pode opcionalmente permitir ou bloquear
 * IPs privados. Também pode excluir IPs de proxy confiáveis da validação.
 *
 * Bloqueia sempre:
 * - IPs reservados
 * - Loopback (`127.0.0.0/8`, `::1`)
 *
 * Bloqueia por padrão (salvo `$allow_private`):
 * - IPs privados (10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, fc00::/7)
 *
 * @param string $ip O endereço IP a ser validado.
 * @param bool $allow_private Se true, permite IPs de redes privadas como válidos. Padrão: false.
 * @param array $proxy_ip Array de IPs de proxy confiáveis que devem ser excluídos da validação.
 * @return bool Retorna true se o IP for válido, false caso contrário.
 */
function ip_check($ip, $allow_private = false, $proxy_ip = []){
	// Verifica se o IP é string e não está na lista de proxies confiáveis
	if(!is_string($ip) || is_array($proxy_ip) && in_array($ip, $proxy_ip, true)) return false;

	// Loopback nunca identifica o cliente.
	if(ip_loopback($ip)) return false;

	// Define flag para bloquear IPs reservados
	$filter_flag = FILTER_FLAG_NO_RES_RANGE;

	// Adiciona flag para bloquear IPs privados
	if(!$allow_private) $filter_flag |= FILTER_FLAG_NO_PRIV_RANGE;

	// Valida o IP usando as flags configuradas
	return filter_var($ip, FILTER_VALIDATE_IP, $filter_flag) !== false;
}

/**
 * Obtém o endereço IP real do cliente.
 *
 * Os headers `CF-Connecting-IP` e `X-Forwarded-For` só são lidos quando `REMOTE_ADDR` é um proxy
 * confiável (loopback ou lista configurada); de outra origem seriam forjáveis. Atrás do proxy, vale
 * primeiro o `CF-Connecting-IP` e depois a cadeia `X-Forwarded-For` de trás para frente, pulando os
 * proxies confiáveis. Sem IP público, cai no salto privado informado pelo proxy ou no próprio
 * `REMOTE_ADDR` (acesso direto em LAN ou Lab `.local`), em vez de devolver `null`.
 *
 * @param bool $allow_private Se true, aceita IPs privados vindos dos headers na primeira passada. Padrão: false.
 * @param array|null $server Dados da requisição (testes). Padrão: `$_SERVER`.
 * @param array|null $proxies Proxies confiáveis (testes). Padrão: `ip_proxies_confiaveis()`.
 * @return string|null Retorna o IP do cliente ou null se `REMOTE_ADDR` não for um IP válido.
 */
function ip_get($allow_private = false, $server = null, $proxies = null){
	$server = is_array($server) ? $server : (isset($_SERVER) && is_array($_SERVER) ? $_SERVER : Array());
	$proxies = is_array($proxies) ? $proxies : ip_proxies_confiaveis();

	$remoto = isset($server['REMOTE_ADDR']) ? trim((string)$server['REMOTE_ADDR']) : '';
	if(filter_var($remoto, FILTER_VALIDATE_IP) === false) return null;

	// Sem proxy confiável na frente, os headers podem ter sido forjados pelo cliente.
	if(!ip_proxy_confiavel($remoto, $proxies)) return $remoto;

	// Cloudflare (inclusive túnel cloudflared): o próprio edge preenche o header.
	$cf = isset($server['HTTP_CF_CONNECTING_IP']) ? trim((string)$server['HTTP_CF_CONNECTING_IP']) : '';
	if($cf !== '' && ip_check($cf, $allow_private)) return $cf;

	$privado = null;

	// Percorre a cadeia de trás para frente. O primeiro salto que não é proxy confiável é o cliente;
	// o que vem antes dele foi escrito por quem não é confiável e não é lido.
	// Referência: https://en.wikipedia.org/wiki/X-Forwarded-For#Format
	if(!empty($server['HTTP_X_FORWARDED_FOR'])){
		$cadeia = array_reverse(preg_split('/\s*,\s*/', trim((string)$server['HTTP_X_FORWARDED_FOR'])));

		foreach($cadeia as $salto){
			if(filter_var($salto, FILTER_VALIDATE_IP) === false) break;
			if(ip_proxy_confiavel($salto, $proxies)) continue;
			if(ip_check($salto, $allow_private)) return $salto;
			$privado = $salto;
			break;
		}
	}

	// CF privado (LAN atrás do túnel) ainda é melhor que o IP do proxy.
	if($privado === null && $cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) $privado = $cf;

	return $privado !== null ? $privado : $remoto;
}

?>

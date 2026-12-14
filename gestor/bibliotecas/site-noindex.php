<?php
/**
 * BL-068 / REQ-355: bloqueio de indexação por buscadores (global e por domínio).
 *
 * Chaves do `.env` (editadas em admin-environment, aba Site):
 * - `SITE_NOINDEX=true|false` — bloqueia o ambiente inteiro (padrão `false`).
 * - `SITE_NOINDEX_DOMAINS` — hosts bloqueados, separados por vírgula. Aceita curinga de subdomínio
 *   (`*.trycloudflare.com` casa `abc.trycloudflare.com`, não o próprio `trycloudflare.com`).
 *
 * Com o bloqueio ativo para o host da requisição:
 * - `/robots.txt` responde `User-agent: *` + `Disallow: /` (sem `Sitemap:`), gerado em memória;
 * - `/sitemap.xml` (e `sitemap*.xml` na raiz) responde 404;
 * - toda resposta leva `X-Robots-Tag: noindex, nofollow`; o HTML leva a meta `robots` e perde o canonical.
 *
 * Desligado (padrão), nada muda: os arquivos físicos de `assets/` continuam sendo entregues.
 * Funções sem efeito colateral, salvo a leitura de `$_ENV`/`$_SERVER` quando o argumento é omitido.
 */

if(!function_exists('gestor_site_noindex_host_normalizar')){

/** Normaliza um host (ou padrão `*.dominio`); '' quando inválido. */
function gestor_site_noindex_host_normalizar($valor){
	$valor = strtolower(trim((string)$valor));
	if($valor === '' || preg_match('/[\x00-\x20\x7f]/', $valor)) return '';

	$curinga = false;
	if(strpos($valor, '*.') === 0){
		$curinga = true;
		$valor = substr($valor, 2);
	}
	if(strpos($valor, '*') !== false) return '';

	$valor = preg_replace('#^https?://#', '', $valor);
	$valor = preg_split('#[/?\#]#', $valor, 2)[0];
	$valor = preg_replace('/:[0-9]+$/D', '', $valor);
	$valor = rtrim($valor, '.');

	if($valor === '' || strlen($valor) > 253) return '';
	if(filter_var($valor, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) return '';
	// Curinga sobre um rótulo só (`*.com`) bloquearia um TLD inteiro: recusado.
	if($curinga && strpos($valor, '.') === false) return '';

	return ($curinga ? '*.' : '').$valor;
}

/**
 * Lista normalizada e sem repetição de hosts bloqueados.
 *
 * @param string|array|null $bruto Vírgula, ponto e vírgula, espaço ou quebra de linha. Null lê o `.env`.
 * @param array|null $invalidos Recebe as entradas recusadas (para a tela avisar).
 * @return array
 */
function gestor_site_noindex_dominios($bruto = null, &$invalidos = null){
	if($bruto === null) $bruto = $_ENV['SITE_NOINDEX_DOMAINS'] ?? getenv('SITE_NOINDEX_DOMAINS');
	if($bruto === false || $bruto === null) $bruto = '';
	$itens = is_array($bruto) ? $bruto : preg_split('/[\s,;]+/', (string)$bruto);

	$invalidos = Array();
	$lista = Array();
	foreach($itens as $item){
		$item = trim((string)$item);
		if($item === '') continue;
		$host = gestor_site_noindex_host_normalizar($item);
		if($host === ''){
			$invalidos[] = $item;
			continue;
		}
		$lista[$host] = $host;
	}

	return array_values($lista);
}

/** O host casa algum padrão da lista? Função PURA. */
function gestor_site_noindex_host_corresponde($host, array $padroes){
	$host = gestor_site_noindex_host_normalizar($host);
	if($host === '' || strpos($host, '*.') === 0) return false;

	foreach($padroes as $padrao){
		$padrao = (string)$padrao;
		if($padrao === $host) return true;
		if(strpos($padrao, '*.') === 0){
			$sufixo = substr($padrao, 1); // `.dominio.com`
			if(strlen($host) > strlen($sufixo) && substr($host, -strlen($sufixo)) === $sufixo) return true;
		}
	}

	return false;
}

/** Interruptor global (`SITE_NOINDEX`). */
function gestor_site_noindex_global($valor = null){
	if($valor === null) $valor = $_ENV['SITE_NOINDEX'] ?? getenv('SITE_NOINDEX');
	return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
}

/**
 * Hosts que identificam a requisição.
 *
 * - `Host` é a fonte principal. `SERVER_NAME` só entra sem `Host`: no nginx/php-fpm do Hestia ele é
 *   sempre o domínio principal do vhost, e usá-lo junto bloquearia o domínio do cliente (alias)
 *   quando o operador bloqueia o domínio técnico.
 * - `X-Forwarded-Host` só vale quando `REMOTE_ADDR` é um proxy confiável, mesma regra de
 *   `oauth_request_origin()` (`$_CONFIG['oauth-trusted-proxy-ips']`).
 *
 * @param array|null $server Padrão `$_SERVER`.
 * @param array|null $proxies IPs de proxy confiáveis (padrão: configuração do OAuth).
 */
function gestor_site_noindex_hosts_requisicao($server = null, $proxies = null){
	if($server === null) $server = $_SERVER ?? Array();
	if($proxies === null){
		global $_CONFIG;
		$proxies = (array)($_CONFIG['oauth-trusted-proxy-ips'] ?? Array());
	}
	$host = static function($valor){
		$host = gestor_site_noindex_host_normalizar(explode(',', (string)$valor)[0]);
		return ($host !== '' && strpos($host, '*.') !== 0) ? $host : '';
	};

	$hosts = Array();
	if(!empty($server['HTTP_X_FORWARDED_HOST']) && in_array((string)($server['REMOTE_ADDR'] ?? ''), $proxies, true)){
		$encaminhado = $host($server['HTTP_X_FORWARDED_HOST']);
		if($encaminhado !== '') $hosts[$encaminhado] = $encaminhado;
	}
	$principal = !empty($server['HTTP_HOST']) ? $host($server['HTTP_HOST']) : '';
	if($principal === '' && empty($server['HTTP_HOST']) && !empty($server['SERVER_NAME'])) $principal = $host($server['SERVER_NAME']);
	if($principal !== '') $hosts[$principal] = $principal;

	return array_values($hosts);
}

/**
 * O bloqueio vale para esta requisição?
 *
 * @param array|null $hosts Hosts a verificar (null = os da requisição).
 * @param bool|null $global Valor do interruptor (null = `.env`).
 * @param array|null $dominios Lista bloqueada (null = `.env`).
 */
function gestor_site_noindex_ativo($hosts = null, $global = null, $dominios = null){
	if($global === null) $global = gestor_site_noindex_global();
	if($global) return true;

	if($dominios === null) $dominios = gestor_site_noindex_dominios();
	if(!$dominios) return false;

	if($hosts === null) $hosts = gestor_site_noindex_hosts_requisicao();
	foreach((array)$hosts as $host){
		if(gestor_site_noindex_host_corresponde($host, $dominios)) return true;
	}
	return false;
}

/** Só a lista por domínio (sem o global): decide se a geração do sitemap pode gravar URLs deste host. */
function gestor_site_noindex_host_bloqueado($hosts = null, $dominios = null){
	return gestor_site_noindex_ativo($hosts, false, $dominios);
}

/** Conteúdo do `robots.txt` bloqueado. */
function gestor_site_noindex_robots_txt(){
	return "User-agent: *\nDisallow: /\n";
}

/**
 * O que o controlador de estáticos faz com o caminho quando o bloqueio está ativo. Função PURA.
 *
 * @param string $caminhoTotal Caminho pedido, sem barra inicial (ex.: `robots.txt`).
 * @param bool $bloqueado Resultado de gestor_site_noindex_ativo().
 * @return string `robots` | `404` | `cabecalho` (só o X-Robots-Tag) | `` (nada muda).
 */
function gestor_site_noindex_acao_estatico($caminhoTotal, $bloqueado){
	if(!$bloqueado) return '';
	$caminho = strtolower(ltrim((string)$caminhoTotal, '/'));
	if($caminho === 'robots.txt') return 'robots';
	if(preg_match('/^sitemap[a-z0-9_-]*\.xml(\.gz)?$/', $caminho)) return '404';
	return 'cabecalho';
}

}

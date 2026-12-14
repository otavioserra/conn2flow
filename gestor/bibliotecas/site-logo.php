<?php
/**
 * BL-046 / REQ-355: logo do painel configurável (aba Site do admin-environment).
 *
 * Chave do `.env`: `SITE_LOGO` — caminho relativo de um arquivo do módulo Arquivos (pasta de
 * conteúdos, que sobrevive às atualizações do core) ou URL `https://`. Vazio, inválido ou arquivo
 * ausente usa o logo padrão `images/logo-principal.png`. Os layouts usam `@[[pagina#logo-url]]@`.
 */

if(!function_exists('gestor_site_logo_normalizar')){

/** Extensões aceitas como logo. */
function gestor_site_logo_extensoes(){
	return Array('png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif');
}

/**
 * Valida o valor de `SITE_LOGO`.
 *
 * O caminho relativo passa pela mesma checagem de contenção do módulo Arquivos
 * (`arquivo_caminho_relativo_seguro`), então nomes reais como `logo-(1).png` ou
 * `logotipo-instituição.png` são aceitos; aspas, `<`, `>`, crase, barra invertida e controles não.
 *
 * @param string $valor Caminho relativo, URL https ou vazio.
 * @return string|null Valor canônico ('' = padrão) ou null quando inválido.
 */
function gestor_site_logo_normalizar($valor){
	$valor = trim((string)$valor);
	if($valor === '') return '';
	if(strlen($valor) > 1024 || preg_match('/[\x00-\x1f\x7f"\'<>\\\\`]/', $valor)) return null;

	$extensoes = implode('|', gestor_site_logo_extensoes());

	if(preg_match('#^[a-z][a-z0-9+.-]*://#i', $valor)){
		if(strpos($valor, ' ') !== false || filter_var($valor, FILTER_VALIDATE_URL) === false) return null;
		if(strtolower((string)parse_url($valor, PHP_URL_SCHEME)) !== 'https') return null;
		if((string)parse_url($valor, PHP_URL_HOST) === '' || parse_url($valor, PHP_URL_USER) !== null) return null;
		return $valor;
	}

	if(!function_exists('arquivo_caminho_relativo_seguro')) require_once __DIR__.'/arquivo.php';
	$caminho = ltrim($valor, '/');
	if($caminho === '' || preg_match('#^[A-Za-z]:#', $caminho) || strpos($caminho, '//') !== false) return null;
	foreach(explode('/', $caminho) as $segmento){
		if($segmento === '.' || $segmento === '..' || trim($segmento) === '') return null;
	}
	if(arquivo_caminho_relativo_seguro($caminho) === false) return null;
	if(!preg_match('/\.('.$extensoes.')$/iu', $caminho)) return null;

	return $caminho;
}

/**
 * URL do logo do painel, com o padrão como reserva.
 *
 * @param string|null $valor Bruto de `SITE_LOGO` (null = `.env`).
 * @param string $urlRaiz Raiz pública do site (ex.: `/`).
 * @param string|null $conteudos Pasta física dos conteúdos (null = `$_GESTOR['contents-path']`).
 *                               Arquivo ausente cai no padrão; presente leva `?t=<mtime>`.
 */
function gestor_site_logo_url($valor = null, $urlRaiz = '/', $conteudos = null){
	if($valor === null) $valor = $_ENV['SITE_LOGO'] ?? getenv('SITE_LOGO');
	if($conteudos === null){
		global $_GESTOR;
		$conteudos = (string)($_GESTOR['contents-path'] ?? '');
	}
	$urlRaiz = rtrim((string)$urlRaiz, '/').'/';
	$padrao = $urlRaiz.'images/logo-principal.png';
	$logo = gestor_site_logo_normalizar($valor === false ? '' : $valor);

	if($logo === null || $logo === '') return $padrao;
	if(preg_match('#^https://#i', $logo)) return $logo;

	$arquivo = rtrim((string)$conteudos, '/\\').'/'.$logo;
	if($conteudos === '' || !is_file($arquivo)) return $padrao;

	return $urlRaiz.implode('/', array_map('rawurlencode', explode('/', $logo))).'?t='.(int)@filemtime($arquivo);
}

}

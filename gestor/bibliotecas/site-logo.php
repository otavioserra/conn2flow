<?php
/**
 * BL-046 / REQ-355: logo do painel configurável (aba Site do admin-environment).
 * REQ-369 (Frente 2.2): Logo Ícone e Favicon, pelo mesmo padrão.
 *
 * Chaves do `.env` — caminho relativo de um arquivo do módulo Arquivos (pasta de conteúdos, que
 * sobrevive às atualizações do core) ou URL `https://`:
 * - `SITE_LOGO`: vazio, inválido ou arquivo ausente usa `images/logo-principal.png`. Layouts: `@[[pagina#logo-url]]@`.
 * - `SITE_LOGO_ICON`: mesma regra, padrão `images/LogomarcaIcone.png`. Layouts: `@[[pagina#logo-icone-url]]@`.
 * - `SITE_FAVICON` (png/svg/ico/webp): vazio, inválido ou ausente não muda nada (vale o favicon do
 *   layout, `favicon/`); configurado, `gestor_site_favicon_aplicar()` troca os `<link rel="icon">` do `<head>`.
 */

if(!function_exists('gestor_site_logo_normalizar')){

/** REQ-431: SHA-256 de `assets/images/logo-principal.png` do Core (o teste confere com o arquivo). */
if(!defined('GESTOR_SITE_LOGO_CORE_SHA256')) define('GESTOR_SITE_LOGO_CORE_SHA256', '983c61e80c81bfcdc60ae4a5b8572a1e4280c6726e47b0929b54f606041ce954');

/** Extensões aceitas como logo. */
function gestor_site_logo_extensoes(){
	return Array('png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif');
}

/** REQ-369: extensões aceitas como Logo Ícone (as mesmas do logo). */
function gestor_site_logo_icone_extensoes(){
	return gestor_site_logo_extensoes();
}

/** REQ-369: extensões aceitas como favicon. */
function gestor_site_favicon_extensoes(){
	return Array('png', 'svg', 'ico', 'webp');
}

/**
 * REQ-369: validação comum de uma imagem do site (caminho do módulo Arquivos ou URL https).
 *
 * O caminho relativo passa pela mesma checagem de contenção do módulo Arquivos
 * (`arquivo_caminho_relativo_seguro`), então nomes reais como `logo-(1).png` ou
 * `logotipo-instituição.png` são aceitos; aspas, `<`, `>`, crase, barra invertida e controles não.
 *
 * @param string $valor Caminho relativo, URL https ou vazio.
 * @param array $extensoes Extensões aceitas no caminho relativo (minúsculas, sem ponto).
 * @return string|null Valor canônico ('' = padrão) ou null quando inválido.
 */
function gestor_site_imagem_normalizar($valor, $extensoes){
	$valor = trim((string)$valor);
	if($valor === '') return '';
	if(strlen($valor) > 1024 || preg_match('/[\x00-\x1f\x7f"\'<>\\\\`]/', $valor)) return null;

	$extensoes = implode('|', array_map(function($extensao){ return preg_quote((string)$extensao, '/'); }, (array)$extensoes));
	if($extensoes === '') return null;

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
 * Valida o valor de `SITE_LOGO`.
 *
 * @param string $valor Caminho relativo, URL https ou vazio.
 * @return string|null Valor canônico ('' = padrão) ou null quando inválido.
 */
function gestor_site_logo_normalizar($valor){
	return gestor_site_imagem_normalizar($valor, gestor_site_logo_extensoes());
}

/** REQ-369: valida o valor de `SITE_LOGO_ICON` (mesmo contrato de `gestor_site_logo_normalizar`). */
function gestor_site_logo_icone_normalizar($valor){
	return gestor_site_imagem_normalizar($valor, gestor_site_logo_icone_extensoes());
}

/** REQ-369: valida o valor de `SITE_FAVICON` (mesmo contrato, extensões png/svg/ico/webp). */
function gestor_site_favicon_normalizar($valor){
	return gestor_site_imagem_normalizar($valor, gestor_site_favicon_extensoes());
}

/**
 * REQ-369: URL de uma imagem configurada do site.
 *
 * @param string|null|false $valor Bruto da chave (null = lê `$chave` do `.env`).
 * @param string $chave Chave do `.env`.
 * @param array $extensoes Extensões aceitas.
 * @param string $padrao Caminho padrão relativo à raiz pública ('' = sem padrão, devolve '').
 * @param string $urlRaiz Raiz pública do site (ex.: `/`).
 * @param string|null $conteudos Pasta física dos conteúdos (null = `$_GESTOR['contents-path']`).
 *                               Arquivo ausente cai no padrão; presente leva `?t=<mtime>`.
 */
function gestor_site_imagem_url($valor, $chave, $extensoes, $padrao, $urlRaiz = '/', $conteudos = null){
	if($valor === null) $valor = $_ENV[$chave] ?? getenv($chave);
	if($conteudos === null){
		global $_GESTOR;
		$conteudos = (string)($_GESTOR['contents-path'] ?? '');
	}
	$urlRaiz = rtrim((string)$urlRaiz, '/').'/';
	$padrao = (string)$padrao === '' ? '' : $urlRaiz.ltrim((string)$padrao, '/');
	$imagem = gestor_site_imagem_normalizar($valor === false ? '' : $valor, $extensoes);

	if($imagem === null || $imagem === '') return $padrao;
	if(preg_match('#^https://#i', $imagem)) return $imagem;

	$arquivo = rtrim((string)$conteudos, '/\\').'/'.$imagem;
	if($conteudos === '' || !is_file($arquivo)) return $padrao;

	return $urlRaiz.implode('/', array_map('rawurlencode', explode('/', $imagem))).'?t='.(int)@filemtime($arquivo);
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
	return gestor_site_imagem_url($valor, 'SITE_LOGO', gestor_site_logo_extensoes(), 'images/logo-principal.png', $urlRaiz, $conteudos);
}

/**
 * REQ-431 (BL-153): origem do logo em uso, para o CSS não decidir pelo endereço.
 *
 * `padrao` é o arquivo do Core servido no caminho padrão. Logo configurado, ou arquivo do projeto
 * colocado nesse mesmo caminho (hash diferente do Core), é `projeto`.
 *
 * @param string|null $assets Pasta física dos assets (null = `$_GESTOR['assets-path']`).
 * @return string `padrao` ou `projeto`.
 */
function gestor_site_logo_origem($valor = null, $urlRaiz = '/', $conteudos = null, $assets = null){
	$url = strtok(gestor_site_logo_url($valor, $urlRaiz, $conteudos), '?');
	if($url !== rtrim((string)$urlRaiz, '/').'/images/logo-principal.png') return 'projeto';

	if($assets === null){
		global $_GESTOR;
		$assets = (string)($_GESTOR['assets-path'] ?? '');
	}
	$arquivo = rtrim((string)$assets, '/\\').'/images/logo-principal.png';

	return $assets !== '' && is_file($arquivo) && hash_file('sha256', $arquivo) !== GESTOR_SITE_LOGO_CORE_SHA256 ? 'projeto' : 'padrao';
}

/**
 * REQ-431: troca o marcador da origem do logo; sem ele na página, nada é lido do disco.
 *
 * @param string $marcador Variável global completa de `pagina#logo-origem`.
 */
function gestor_site_logo_marcar($html, $marcador, $urlRaiz = '/'){
	$html = (string)$html;
	if($marcador === '' || strpos($html, $marcador) === false) return $html;

	return str_replace($marcador, gestor_site_logo_origem(null, $urlRaiz), $html);
}

/** REQ-369: URL do Logo Ícone (`SITE_LOGO_ICON`), com `images/LogomarcaIcone.png` como reserva. */
function gestor_site_logo_icone_url($valor = null, $urlRaiz = '/', $conteudos = null){
	return gestor_site_imagem_url($valor, 'SITE_LOGO_ICON', gestor_site_logo_icone_extensoes(), 'images/LogomarcaIcone.png', $urlRaiz, $conteudos);
}

/**
 * REQ-369: URL do favicon configurado (`SITE_FAVICON`).
 *
 * @return string URL, ou '' quando vazio, inválido ou arquivo ausente (vale o favicon do layout).
 */
function gestor_site_favicon_url($valor = null, $urlRaiz = '/', $conteudos = null){
	return gestor_site_imagem_url($valor, 'SITE_FAVICON', gestor_site_favicon_extensoes(), '', $urlRaiz, $conteudos);
}

/** REQ-369: favicon padrão do Core (o mesmo dos layouts), para a pré-visualização do painel. */
function gestor_site_favicon_padrao_url($urlRaiz = '/'){
	return rtrim((string)$urlRaiz, '/').'/favicon/favicon-32x32.png';
}

/** REQ-369: tipo MIME do favicon pela extensão da URL ('' quando desconhecida). */
function gestor_site_favicon_tipo($url){
	$caminho = (string)parse_url((string)$url, PHP_URL_PATH);
	$tipos = Array('png' => 'image/png', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'webp' => 'image/webp');
	return $tipos[strtolower(pathinfo(rawurldecode($caminho), PATHINFO_EXTENSION))] ?? '';
}

/** REQ-369: true quando a tag `<link>` declara favicon (`rel` com o token `icon`, como `icon` e `shortcut icon`). */
function gestor_site_favicon_link_eh_icone($tag){
	if(!preg_match('/\srel\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', (string)$tag, $m)) return false;
	$rel = $m[1] !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));
	return in_array('icon', preg_split('/\s+/', strtolower(trim($rel))) ?: Array(), true);
}

/**
 * REQ-369: aplica o favicon configurado ao `<head>` de uma página completa.
 *
 * Só o trecho antes do primeiro `</head>` é examinado (conteúdo do corpo nunca é tocado). Os
 * `<link>` com rel `icon`/`shortcut icon` do layout saem e o novo link fica no lugar do primeiro
 * deles; sem nenhum, entra antes do `</head>`. `apple-touch-icon` e `mask-icon` ficam como estão.
 * Sem `</head>` (fragmento/AJAX) ou com `$url` vazia, o HTML volta intacto.
 *
 * @param string $html Página completa.
 * @param string $url URL do favicon (saída de `gestor_site_favicon_url()`).
 */
function gestor_site_favicon_aplicar($html, $url){
	$html = (string)$html;
	$url = (string)$url;
	if($url === '') return $html;
	// `</head>` dentro de comentário HTML não conta: mascara os comentários (mesmo tamanho) antes de procurar.
	$mascarado = preg_replace_callback('/<!--.*?-->/s', function($m){ return str_repeat(' ', strlen($m[0])); }, $html);
	$fim = stripos($mascarado !== null ? $mascarado : $html, '</head>');
	if($fim === false) return $html;

	$tipo = gestor_site_favicon_tipo($url);
	$link = '<link rel="icon" href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'"'.($tipo !== '' ? ' type="'.$tipo.'"' : '').'>';
	$inserido = false;
	// Comentários HTML casam primeiro e voltam intactos: `<link>` comentado não é favicon ativo.
	$cabeca = preg_replace_callback('/<!--.*?-->|<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>([ \t]*\r?\n)?/is', function($m) use (&$inserido, $link){
		if(strncmp($m[0], '<!--', 4) === 0 || !gestor_site_favicon_link_eh_icone($m[0])) return $m[0];
		if($inserido) return '';
		$inserido = true;
		return $link.($m[1] ?? '');
	}, substr($html, 0, $fim));
	if($cabeca === null) return $html;

	return $cabeca.($inserido ? '' : $link."\n").substr($html, $fim);
}

}

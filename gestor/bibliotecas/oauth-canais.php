<?php
/**
 * Canais do OAuth 2.0 próprio, regra de renovação e encerramento do OAuth antigo (REQ-375 / BATCH-385).
 *
 * Só dois canais internos usam estes tokens: o app e os módulos distribuídos. A claim assinada
 * `oauth_canal`, fixada por quem emite, diz de onde o token veio; o `scope` não serve para isso. Token sem
 * a marca é do OAuth antigo (página `/oauth-authenticate/`), encerrado: integrações usam PAT.
 *
 * Não usa banco nem sessão: `gestor.php` a carrega antes da configuração para responder o 410 das páginas
 * encerradas. Também é carregada por `oauth2.php`.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 * @version 2.0.0
 */

global $_GESTOR;

$_GESTOR['biblioteca-oauth-canais'] = Array(
	'versao' => '2.0.0',
);

/** Sessão do app (`/_api/auth/login`). */
const OAUTH_CANAL_MOBILE = 'mobile';
/** Painel distribuído: renova só pela rota HMAC da instalação. */
const OAUTH_CANAL_DISTRIBUIDO = 'distribuido';
/** Encerrado: página `/oauth-authenticate/`, emissor que não se declara e todo token anterior à marca. */
const OAUTH_CANAL_LEGADO = 'legado';

/** Páginas do OAuth antigo, encerradas. Os registros e recursos continuam no banco e no disco (DEC-136). */
const OAUTH_ENCERRADO_ROTAS = Array('oauth-authenticate', 'oauth-authenticate-2fa');

/**
 * Canal de um valor informado pelo EMISSOR ou lido da claim; ausente ou desconhecido é legado.
 *
 * @param mixed $canal
 * @return string
 */
function oauth_canal_normalizar($canal): string {
	return in_array($canal, Array(OAUTH_CANAL_MOBILE, OAUTH_CANAL_DISTRIBUIDO), true) ? $canal : OAUTH_CANAL_LEGADO;
}

/**
 * Canal declarado nas claims de um JWT já validado. Nunca deduz o canal pelo `scope`.
 *
 * @param array $claims
 * @return string
 */
function oauth_canal_de_claims(array $claims): string {
	return oauth_canal_normalizar($claims['oauth_canal'] ?? null);
}

/**
 * Canal de um token que ESTA requisição acabou de emitir. Lê a claim sem conferir assinatura: só para
 * medição, nunca para autorizar nem com token recebido do cliente.
 *
 * @param string $token
 * @return string
 */
function oauth_canal_do_token_emitido(string $token): string {
	$claims = json_decode((string)base64_decode(explode('.', $token)[1] ?? ''), true);

	return oauth_canal_de_claims(is_array($claims) ? $claims : Array());
}

/**
 * Diz se o canal pode emitir, renovar e usar tokens. O legado não pode nenhum dos três, sem exceção.
 *
 * @param string $canal Um dos `OAUTH_CANAL_*`.
 * @return bool
 */
function oauth_canal_ativo(string $canal): bool {
	return in_array($canal, Array(OAUTH_CANAL_MOBILE, OAUTH_CANAL_DISTRIBUIDO), true);
}

/**
 * Decide se um refresh token válido pode ser trocado por outro par, e com qual escopo e canal.
 *
 * - `mobile` renova pela rota genérica e continua `mobile`;
 * - `distribuido` só renova pela rota HMAC, que se declara em `$canalRota`;
 * - legado não renova. Única exceção: a rota HMAC aceita o refresh `distributed` anterior à marca, porque
 *   ali a própria instalação foi autenticada. É o que recupera sozinho o site conectado antes da marca.
 *
 * @param array       $claims    Claims do refresh, com assinatura e registro já conferidos.
 * @param string|null $canalRota Canal autenticado pela rota (`OAUTH_CANAL_DISTRIBUIDO`) ou null na rota genérica.
 * @return array{permitido:bool,scope:string,oauth_canal:string,motivo:string}
 */
function oauth_renovacao_decidir(array $claims, ?string $canalRota = null): array {
	$canal = oauth_canal_de_claims($claims);
	$resposta = static fn(bool $permitido, string $scope, string $canal, string $motivo): array
		=> Array('permitido' => $permitido, 'scope' => $scope, 'oauth_canal' => $canal, 'motivo' => $motivo);

	if($canalRota === OAUTH_CANAL_DISTRIBUIDO){
		$anterior = !isset($claims['oauth_canal']) && ($claims['scope'] ?? null) === 'distributed';
		return $canal === OAUTH_CANAL_DISTRIBUIDO || $anterior
			? $resposta(true, 'distributed', OAUTH_CANAL_DISTRIBUIDO, 'ok')
			: $resposta(false, '', $canal, 'canal-incompativel');
	}

	return match($canal){
		OAUTH_CANAL_MOBILE => $resposta(true, 'mobile', $canal, 'ok'),
		OAUTH_CANAL_DISTRIBUIDO => $resposta(false, '', $canal, 'canal-distribuido'),
		default => $resposta(false, '', $canal, 'encerrado'),
	};
}

/**
 * O caminho é uma das páginas encerradas? Aceita maiúsculas, barras nas pontas e prefixo de idioma.
 *
 * @param mixed $caminho Caminho da requisição, sem a raiz da instalação.
 * @return bool
 */
function oauth_encerrado_rota($caminho): bool {
	if(!is_string($caminho)) return false;
	$caminho = preg_replace('~^[a-z]{2}(-[a-z]{2})?/+~', '', trim(strtolower($caminho), '/'));

	return in_array($caminho, OAUTH_ENCERRADO_ROTAS, true);
}

/**
 * Responde 410 nas páginas encerradas e termina: sem formulário, redirecionamento, sessão ou emissão.
 *
 * Os textos ficam aqui, como na tela de manutenção: a resposta sai antes do banco e vale mesmo com ele fora.
 *
 * @param string $idioma Código do idioma; qualquer variante de `en` responde em inglês, o resto em português.
 * @return never
 */
function oauth_encerrado_responder(string $idioma) {
	$ingles = strpos(strtolower($idioma), 'en') === 0;
	$titulo = $ingles ? 'This page has been discontinued' : 'Esta página foi encerrada';
	$texto = $ingles
		? 'Integrations now use an API key. Sign in, create a key in My Profile and send it in the Authorization: Bearer header.'
		: 'As integrações agora usam uma chave de API. Entre no sistema, gere uma chave em Meu Perfil e envie-a no cabeçalho Authorization: Bearer.';

	http_response_code(410);
	header('Cache-Control: no-store');
	header('X-Robots-Tag: noindex, nofollow');
	header('X-Content-Type-Options: nosniff');
	header('X-Frame-Options: SAMEORIGIN');
	header('Vary: Accept, Accept-Language');

	$aceita = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
	if(strpos($aceita, 'application/json') !== false && strpos($aceita, 'text/html') === false){
		header('Content-Type: application/json; charset=UTF-8');
		exit(json_encode(Array('status' => 'error', 'message' => $titulo.'. '.$texto), JSON_UNESCAPED_UNICODE));
	}

	header('Content-Type: text/html; charset=UTF-8');
	exit('<!DOCTYPE html>'."\n"
		.'<html lang="'.($ingles ? 'en' : 'pt-BR').'"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
		.'<meta name="robots" content="noindex"><title>'.$titulo.'</title>'
		.'<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,sans-serif;background:#f6f7f9;color:#1b1c1d}'
		.'main{max-width:32rem;margin:1rem;padding:2rem;background:#fff;border-radius:.6rem}h1{font-size:1.35rem;margin:0 0 .75rem}p{margin:0;line-height:1.6;color:#4b4f56}</style></head>'."\n"
		.'<body><main><h1>'.$titulo.'</h1><p>'.$texto.'</p></main></body></html>');
}

/**
 * Tipo da credencial para a medição agregada. Não devolve nada que identifique token ou usuário.
 *
 * @param mixed $auth Retorno de `oauth2_validar_token()` / `usuario_api_token_validar()`.
 * @return string `pat`, `pat-legado`, `mobile`, `distribuido`, `legado` ou `invalido`.
 */
function oauth_uso_tipo($auth): string {
	if(!is_array($auth) || empty($auth['id_usuarios'])) return 'invalido';
	if(!empty($auth['api_token'])) return !empty($auth['escopos_legado']) ? 'pat-legado' : 'pat';

	return oauth_canal_de_claims($auth);
}

/**
 * Grupo da rota para a medição agregada; null = rota que não é medida (pública ou com contagem própria).
 *
 * O nome do módulo não entra: é texto vindo da URL e abriria uma linha por valor inventado.
 *
 * @param string $endpoint Primeiro segmento depois de `_api/`.
 * @return string|null
 */
function oauth_uso_grupo(string $endpoint): ?string {
	if(in_array($endpoint, Array('project','system','mcp','auth'), true)) return $endpoint;
	if(in_array($endpoint, Array('oauth','status','health','v1','modulo-distribuido'), true)) return null;

	return 'modulo';
}

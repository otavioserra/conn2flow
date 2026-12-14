<?php
/**
 * Provedores de IA (REQ-260): uma entrada e uma saída para todos.
 *
 * Cada provedor sabe montar o pedido HTTP e ler a resposta. Quem chama não conhece o formato de ninguém:
 *
 *   ia_provedor_gerar_texto($servidor, ['sistema' => ..., 'mensagens' => [['papel' => 'user', 'texto' => ...]]])
 *   ia_provedor_gerar_imagem($servidor, ['prompt' => ..., 'tamanho' => '1024x1024'])
 *
 * `$servidor` é o registro de `servidores_ia` com a chave já decifrada: `tipo`, `chave`, `url_base`, `modelo`,
 * `modelo_imagem`. Campo vazio usa o padrão do provedor.
 *
 * Provedores: `gemini`, `anthropic`, `openai` e `openai-compativel` (qualquer serviço que fale o formato da
 * OpenAI, inclusive modelo local, trocando o endereço base).
 *
 * A chave vai sempre em cabeçalho, nunca no endereço, e nunca entra em mensagem de erro.
 * Montar o pedido e ler a resposta são funções puras, testadas sem rede; só `ia_provedor_http()` fala com fora.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 */

global $_GESTOR;

$_GESTOR['biblioteca-ia-provedores'] = Array(
	'versao' => '1.1.0',
);

/**
 * Provedores conhecidos: nome, endereço base padrão, modelos padrão e o que cada um faz.
 *
 * REQ-356 / BL-070: `modelo_audio` (voz para texto) e `catalogo`, a lista de modelos de fábrica que o painel
 * oferece por provedor (`id`, `nome`, `modalidade`). Só entram IDs conferidos literalmente nas páginas oficiais de
 * modelos em 2026-12-14 (os padrões anteriores ficam por compatibilidade); o resto chega pela descoberta via API.
 * `modelo_audio` fica vazio até haver um ID estável conferido.
 * Modelo que sai daqui não some da instalação: o catálogo gravado em `servidores_ia_modelos` só cresce (DEC-136).
 */
function ia_provedores(){
	return Array(
		'gemini' => Array(
			'nome' => 'Google Gemini',
			'url_base' => 'https://generativelanguage.googleapis.com/v1beta',
			// Padrões de fábrica mantidos (decisão do orquestrador na revisão da REQ-356): a troca para os modelos
			// estáveis mais novos do catálogo é decisão humana.
			'modelo' => 'models/gemini-3-flash-preview',
			'modelo_imagem' => 'models/gemini-2.5-flash-image',
			'modelo_audio' => '',
			'imagem' => true,
			'url_base_obrigatoria' => false,
			'catalogo' => Array(
				Array('id' => 'models/gemini-3.8-flash', 'nome' => 'Gemini 3.8 Flash', 'modalidade' => 'texto'),
				Array('id' => 'models/gemini-3.5-flash-lite', 'nome' => 'Gemini 3.5 Flash-Lite', 'modalidade' => 'texto'),
				Array('id' => 'models/gemini-3-flash-preview', 'nome' => 'Gemini 3 Flash (preview)', 'modalidade' => 'texto'),
				Array('id' => 'models/gemini-3.1-flash-image', 'nome' => 'Nano Banana 2 (Gemini 3.1 Flash Image)', 'modalidade' => 'imagem'),
				Array('id' => 'models/gemini-3-pro-image', 'nome' => 'Nano Banana Pro (Gemini 3 Pro Image)', 'modalidade' => 'imagem'),
				Array('id' => 'models/gemini-2.5-flash-image', 'nome' => 'Nano Banana (Gemini 2.5 Flash Image)', 'modalidade' => 'imagem'),
			),
		),
		'anthropic' => Array(
			'nome' => 'Anthropic Claude',
			'url_base' => 'https://api.anthropic.com/v1',
			'modelo' => 'claude-sonnet-5-5',
			'modelo_imagem' => '',
			'modelo_audio' => '',
			'imagem' => false,
			'url_base_obrigatoria' => false,
			'catalogo' => Array(
				Array('id' => 'claude-sonnet-5-5', 'nome' => 'Claude Sonnet 5.5', 'modalidade' => 'texto'),
				Array('id' => 'claude-haiku-5-5', 'nome' => 'Claude Haiku 5.5', 'modalidade' => 'texto'),
				Array('id' => 'claude-opus-5-5', 'nome' => 'Claude Opus 5.5', 'modalidade' => 'texto'),
				Array('id' => 'claude-fable-5-2', 'nome' => 'Claude Fable 5.2', 'modalidade' => 'texto'),
			),
		),
		'openai' => Array(
			'nome' => 'OpenAI',
			'url_base' => 'https://api.openai.com/v1',
			'modelo' => 'gpt-4.1-mini',
			'modelo_imagem' => 'gpt-image-1',
			'modelo_audio' => '',
			'imagem' => true,
			'url_base_obrigatoria' => false,
			'catalogo' => Array(
				Array('id' => 'gpt-4.1-mini', 'nome' => 'GPT-4.1 mini', 'modalidade' => 'texto'),
				Array('id' => 'gpt-image-1', 'nome' => 'GPT Image 1', 'modalidade' => 'imagem'),
			),
		),
		'openai-compativel' => Array(
			'nome' => 'Compatível com OpenAI',
			'url_base' => '',
			'modelo' => '',
			'modelo_imagem' => '',
			'modelo_audio' => '',
			'imagem' => false,
			'url_base_obrigatoria' => true,
			'catalogo' => Array(),
		),
	);
}

function ia_provedor_dados($tipo){
	$provedores = ia_provedores();

	return $provedores[(string)$tipo] ?? null;
}

/** Endereço base aceito: http(s), sem usuário, sem parâmetros; devolve sem a barra final, ou vazio. */
function ia_provedor_url_base_normalizar($valor){
	$valor = trim((string)$valor);
	if($valor === '' || strlen($valor) > 255) return '';
	if(!preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{1,5})?(/[A-Za-z0-9._~\-/]*)?$#', $valor)) return '';

	return rtrim($valor, '/');
}

/** Hosts oficiais dos provedores com endereço próprio. */
function ia_provedor_hosts_oficiais(){
	return Array(
		'gemini' => 'generativelanguage.googleapis.com',
		'anthropic' => 'api.anthropic.com',
		'openai' => 'api.openai.com',
	);
}

/**
 * Endereço base permitido para o tipo: nos tipos oficiais só `https` no host oficial (porta 443); no compatível,
 * qualquer endereço normalizado (o destino é conferido na hora do envio, ver `ia_provedor_destino()`).
 * Devolve vazio quando não vale.
 */
function ia_provedor_url_base_permitida($tipo, $valor){
	$url = ia_provedor_url_base_normalizar($valor);
	if($url === '') return '';
	$hosts = ia_provedor_hosts_oficiais();
	if(isset($hosts[(string)$tipo])){
		$partes = parse_url($url);
		if(strtolower((string)($partes['scheme'] ?? '')) !== 'https') return '';
		if(strtolower((string)($partes['host'] ?? '')) !== $hosts[(string)$tipo]) return '';
		if(isset($partes['port']) && (int)$partes['port'] !== 443) return '';
	}

	return $url;
}

/**
 * Endereço IP que nenhum pedido de IA pode alcançar: loopback, "esta rede", link-local (inclui o serviço de
 * metadados de nuvem 169.254.169.254), metadados Alibaba (100.100.100.200) e os metadados IPv6 da AWS
 * (fd00:ec2::254) e do Google Cloud (fd20:ce::254). IPv6 com IPv4 embutido vale pelo IPv4. IP inválido conta como
 * bloqueado.
 */
function ia_provedor_ip_bloqueado($ip){
	$bin = @inet_pton((string)$ip);
	if($bin === false) return true;
	if(strlen($bin) === 16){
		// IPv4 embutido vale pelo IPv4: mapeado (::ffff:a.b.c.d), compatível (::a.b.c.d, inclui :: e ::1) e
		// NAT64 (64:ff9b::/96).
		$prefixo = substr($bin, 0, 12);
		if($prefixo === str_repeat("\0", 10)."\xff\xff" || $prefixo === str_repeat("\0", 12) || $prefixo === substr(inet_pton('64:ff9b::'), 0, 12)){
			$bin = substr($bin, 12);
		} else {
			if(ord($bin[0]) === 0xfe && (ord($bin[1]) & 0xc0) === 0x80) return true;
			// Metadados IPv6: AWS (fd00:ec2::254) e Google Cloud (fd20:ce::254).
			return $bin === inet_pton('fd00:ec2::254') || $bin === inet_pton('fd20:ce::254');
		}
	}
	$a = ord($bin[0]);
	$b = ord($bin[1]);
	// Faixas privadas (RFC 1918) e CGNAT ficam liberadas para o tipo compatível (decisão de produto, humano).
	if($bin === inet_pton('100.100.100.200')) return true; // metadados Alibaba Cloud

	return $a === 127 || $a === 0 || ($a === 169 && $b === 254);
}

/** Endereços do host (IPv4 e IPv6). */
function ia_provedor_resolver_host($host){
	$ips = @gethostbynamel($host) ?: Array();
	if(function_exists('dns_get_record')){
		$aaaa = @dns_get_record($host, DNS_AAAA);
		foreach(is_array($aaaa) ? $aaaa : Array() as $registro){
			if(!empty($registro['ipv6'])) $ips[] = $registro['ipv6'];
		}
	}

	return $ips;
}

/**
 * Confere o destino de um pedido antes de abrir a conexão: resolve o nome uma vez, recusa se QUALQUER endereço
 * for bloqueado e devolve `resolve` (`host:porta:ip`) para fixar a conexão nesse endereço com CURLOPT_RESOLVE,
 * sem nova consulta de DNS no meio (rebinding). `$resolver` troca a resolução (testes).
 * Devolve `host`, `porta`, `ips` e `resolve`, ou `erro` (`destino` ou `resolucao`).
 */
function ia_provedor_destino($url, $resolver = null){
	$partes = parse_url((string)$url);
	$host = strtolower((string)($partes['host'] ?? ''));
	$esquema = strtolower((string)($partes['scheme'] ?? ''));
	if($host === '' || !in_array($esquema, Array('http', 'https'), true)) return Array('erro' => 'destino');
	$porta = (int)($partes['port'] ?? ($esquema === 'https' ? 443 : 80));
	if(filter_var($host, FILTER_VALIDATE_IP) !== false){
		$ips = Array($host);
	} else {
		if($host === 'localhost' || substr($host, -10) === '.localhost') return Array('erro' => 'destino');
		$ips = is_callable($resolver) ? (array)call_user_func($resolver, $host) : ia_provedor_resolver_host($host);
	}
	$ips = array_values(array_filter(array_map('strval', $ips), function($ip){ return filter_var($ip, FILTER_VALIDATE_IP) !== false; }));
	if(!$ips) return Array('erro' => 'resolucao');
	foreach($ips as $ip){
		if(ia_provedor_ip_bloqueado($ip)) return Array('erro' => 'destino');
	}
	$fixo = $ips[0];
	foreach($ips as $ip){
		if(strpos($ip, ':') === false){ $fixo = $ip; break; }
	}

	return Array('host' => $host, 'porta' => $porta, 'ips' => $ips, 'resolve' => $host.':'.$porta.':'.(strpos($fixo, ':') !== false ? '['.$fixo.']' : $fixo));
}

/** Nome de modelo aceito: letras, números e `. _ - : /`, até 150 caracteres; ou vazio. */
function ia_provedor_modelo_normalizar($valor){
	$valor = trim((string)$valor);

	return preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/\-]{0,149}$#', $valor) ? $valor : '';
}

/** Servidor pronto para uso: tipo conferido, endereço e modelos resolvidos com os padrões do provedor. */
function ia_provedor_servidor($servidor){
	$tipo = (string)($servidor['tipo'] ?? '');
	$dados = ia_provedor_dados($tipo);
	if(!$dados) return Array('erro' => 'Tipo de servidor de IA não suportado.');
	$chave = (string)($servidor['chave'] ?? '');
	if($chave === '') return Array('erro' => 'Servidor de IA sem chave.');
	// REQ-356 M3 / M-A: tipo oficial só fala com o host oficial por https. Endereço válido fora disso é ERRO
	// visível (código `url_base_nao_oficial`): nunca desviar em silêncio a chave de um proxy para o host oficial.
	// Endereço inválido (vazio ou malformado) segue usando o padrão do provedor, como antes.
	$bruto = ia_provedor_url_base_normalizar($servidor['url_base'] ?? '');
	$base = ia_provedor_url_base_permitida($tipo, $bruto);
	if($bruto !== '' && $base === ''){
		return Array('erro' => ia_provedor_mensagem_url_nao_oficial(), 'codigo' => 'url_base_nao_oficial');
	}
	if($base === '') $base = $dados['url_base'];
	if($base === '') return Array('erro' => 'Informe o endereço base do servidor de IA.');
	$modelo = ia_provedor_modelo_normalizar($servidor['modelo'] ?? '');
	$modeloImagem = ia_provedor_modelo_normalizar($servidor['modelo_imagem'] ?? '');

	return Array(
		'tipo' => $tipo,
		'chave' => $chave,
		'url_base' => $base,
		'modelo' => $modelo !== '' ? $modelo : $dados['modelo'],
		'modelo_imagem' => $modeloImagem !== '' ? $modeloImagem : $dados['modelo_imagem'],
		'imagem' => $dados['imagem'] || $modeloImagem !== '',
	);
}

/**
 * Mensagem do endereço base fora do host oficial: a variável `msg-base-url-not-official` do admin-ia quando o
 * sistema de variáveis está à mão; fora dele (script, teste), o texto de reserva.
 */
function ia_provedor_mensagem_url_nao_oficial(){
	if(function_exists('gestor_variaveis')){
		try {
			$texto = (string)gestor_variaveis(Array('modulo' => 'admin-ia', 'id' => 'msg-base-url-not-official'));
			if($texto !== '') return $texto;
		} catch (\Throwable $e) {
			// Sem banco de variáveis: usa a reserva.
		}
	}

	return 'O endereço base gravado neste servidor de IA não é o host oficial do provedor; a chave não foi enviada.';
}

/** Mensagens de uma conversa: só papéis `user` e `assistant`, com texto. */
function ia_provedor_mensagens($mensagens){
	$saida = Array();
	foreach(is_array($mensagens) ? $mensagens : Array() as $mensagem){
		$texto = (string)($mensagem['texto'] ?? '');
		if($texto === '') continue;
		$saida[] = Array('papel' => ($mensagem['papel'] ?? '') === 'assistant' ? 'assistant' : 'user', 'texto' => $texto);
	}

	return $saida;
}

// ===== Texto

/**
 * Pedido HTTP de texto. `$pedido`: `sistema` (instrução, opcional), `mensagens`, `modelo` (opcional, vence o do
 * servidor) e `max_tokens` (opcional). Devolve `url`, `cabecalhos` e `corpo`, ou `erro`.
 */
function ia_provedor_pedido_texto($servidor, $pedido){
	$s = ia_provedor_servidor($servidor);
	if(isset($s['erro'])) return $s;
	$mensagens = ia_provedor_mensagens($pedido['mensagens'] ?? null);
	if(!$mensagens) return Array('erro' => 'Pedido de IA sem mensagem.');
	$modelo = ia_provedor_modelo_normalizar($pedido['modelo'] ?? '');
	if($modelo === '') $modelo = $s['modelo'];
	if($modelo === '') return Array('erro' => 'Informe o modelo do servidor de IA.');
	$sistema = trim((string)($pedido['sistema'] ?? ''));
	$maximo = (int)($pedido['max_tokens'] ?? 0);

	switch($s['tipo']){
		case 'gemini':
			$corpo = Array('contents' => Array());
			foreach($mensagens as $m){
				$corpo['contents'][] = Array('role' => $m['papel'] === 'assistant' ? 'model' : 'user', 'parts' => Array(Array('text' => $m['texto'])));
			}
			if($sistema !== '') $corpo['systemInstruction'] = Array('parts' => Array(Array('text' => $sistema)));
			if($maximo > 0) $corpo['generationConfig'] = Array('maxOutputTokens' => $maximo);
			return Array(
				'url' => $s['url_base'].'/'.(strpos($modelo, '/') === false ? 'models/'.$modelo : $modelo).':generateContent',
				'cabecalhos' => Array('Content-Type: application/json', 'x-goog-api-key: '.$s['chave']),
				'corpo' => $corpo,
				'modelo' => $modelo,
			);
		case 'anthropic':
			$corpo = Array('model' => $modelo, 'max_tokens' => $maximo > 0 ? $maximo : 4096, 'messages' => Array());
			foreach($mensagens as $m){
				$corpo['messages'][] = Array('role' => $m['papel'], 'content' => $m['texto']);
			}
			if($sistema !== '') $corpo['system'] = $sistema;
			return Array(
				'url' => $s['url_base'].'/messages',
				'cabecalhos' => Array('Content-Type: application/json', 'x-api-key: '.$s['chave'], 'anthropic-version: 2023-06-01'),
				'corpo' => $corpo,
				'modelo' => $modelo,
			);
		default:
			$corpo = Array('model' => $modelo, 'messages' => Array());
			if($sistema !== '') $corpo['messages'][] = Array('role' => 'system', 'content' => $sistema);
			foreach($mensagens as $m){
				$corpo['messages'][] = Array('role' => $m['papel'], 'content' => $m['texto']);
			}
			// A OpenAI passou a pedir `max_completion_tokens`; os serviços compatíveis ainda usam `max_tokens`.
			if($maximo > 0) $corpo[$s['tipo'] === 'openai' ? 'max_completion_tokens' : 'max_tokens'] = $maximo;
			return Array(
				'url' => $s['url_base'].'/chat/completions',
				'cabecalhos' => Array('Content-Type: application/json', 'Authorization: Bearer '.$s['chave']),
				'corpo' => $corpo,
				'modelo' => $modelo,
			);
	}
}

/** Mensagem de erro que o provedor devolveu, sem nada do pedido. */
function ia_provedor_erro($http, $dados){
	$detalhe = '';
	if(is_array($dados)){
		$erro = $dados['error'] ?? null;
		if(is_array($erro)) $detalhe = (string)($erro['message'] ?? '');
		elseif(is_string($erro)) $detalhe = $erro;
		if($detalhe === '' && isset($dados['message']) && is_string($dados['message'])) $detalhe = $dados['message'];
	}
	// O provedor pode ecoar o pedido na mensagem: nada que pareça chave passa.
	$detalhe = preg_replace('/(sk-|AIza|key[-_=:])[A-Za-z0-9_\-]{8,}/', '***', mb_substr(trim($detalhe), 0, 300));

	return 'Erro do servidor de IA (HTTP '.(int)$http.')'.($detalhe !== '' ? ': '.$detalhe : '.');
}

/** Lê a resposta de texto de um provedor. Devolve `status`, e em caso de sucesso `texto` e os tokens. */
function ia_provedor_resposta_texto($tipo, $http, $dados){
	if((int)$http !== 200 || !is_array($dados)) return Array('status' => 'error', 'message' => ia_provedor_erro($http, $dados));
	$texto = ''; $entrada = null; $saida = null; $total = null;

	switch((string)$tipo){
		case 'gemini':
			foreach(($dados['candidates'][0]['content']['parts'] ?? Array()) as $parte){
				if(isset($parte['text'])) $texto .= $parte['text'];
			}
			$entrada = $dados['usageMetadata']['promptTokenCount'] ?? null;
			$saida = $dados['usageMetadata']['candidatesTokenCount'] ?? null;
			$total = $dados['usageMetadata']['totalTokenCount'] ?? null;
			break;
		case 'anthropic':
			foreach(($dados['content'] ?? Array()) as $bloco){
				if(($bloco['type'] ?? '') === 'text') $texto .= (string)($bloco['text'] ?? '');
			}
			$entrada = $dados['usage']['input_tokens'] ?? null;
			$saida = $dados['usage']['output_tokens'] ?? null;
			break;
		default:
			$conteudo = $dados['choices'][0]['message']['content'] ?? '';
			// Alguns serviços devolvem o conteúdo em partes.
			if(is_array($conteudo)){
				foreach($conteudo as $parte){
					if(is_array($parte) && isset($parte['text'])) $texto .= (string)$parte['text'];
				}
			} else {
				$texto = (string)$conteudo;
			}
			$entrada = $dados['usage']['prompt_tokens'] ?? null;
			$saida = $dados['usage']['completion_tokens'] ?? null;
			$total = $dados['usage']['total_tokens'] ?? null;
	}
	if($texto === '') return Array('status' => 'error', 'message' => 'O servidor de IA respondeu sem conteúdo.');
	if($total === null && $entrada !== null && $saida !== null) $total = (int)$entrada + (int)$saida;

	return Array('status' => 'success', 'texto' => $texto, 'tokens_entrada' => $entrada, 'tokens_saida' => $saida, 'tokens_total' => $total);
}

// ===== Imagem

/** Tamanhos de imagem aceitos. */
function ia_provedor_tamanhos_imagem(){
	return Array('1024x1024', '1536x1024', '1024x1536');
}

/** Pedido HTTP de imagem. `$pedido`: `prompt`, `tamanho` (opcional) e `modelo` (opcional). */
function ia_provedor_pedido_imagem($servidor, $pedido){
	$s = ia_provedor_servidor($servidor);
	if(isset($s['erro'])) return $s;
	$prompt = trim((string)($pedido['prompt'] ?? ''));
	if($prompt === '') return Array('erro' => 'Descreva a imagem.');
	$prompt = mb_substr($prompt, 0, 4000);
	$modelo = ia_provedor_modelo_normalizar($pedido['modelo'] ?? '');
	if($modelo === '') $modelo = $s['modelo_imagem'];
	if(!$s['imagem'] || $modelo === '') return Array('erro' => 'Este servidor de IA não gera imagem.');
	$tamanho = in_array((string)($pedido['tamanho'] ?? ''), ia_provedor_tamanhos_imagem(), true) ? (string)$pedido['tamanho'] : '1024x1024';

	if($s['tipo'] === 'gemini'){
		// O Gemini não recebe o tamanho em pixels: a proporção vai junto da descrição.
		$proporcao = Array('1024x1024' => 'square (1:1)', '1536x1024' => 'landscape (3:2)', '1024x1536' => 'portrait (2:3)');
		return Array(
			'url' => $s['url_base'].'/'.(strpos($modelo, '/') === false ? 'models/'.$modelo : $modelo).':generateContent',
			'cabecalhos' => Array('Content-Type: application/json', 'x-goog-api-key: '.$s['chave']),
			'corpo' => Array(
				'contents' => Array(Array('role' => 'user', 'parts' => Array(Array('text' => $prompt."\n\nAspect ratio: ".$proporcao[$tamanho].'.')))),
				'generationConfig' => Array('responseModalities' => Array('TEXT', 'IMAGE')),
			),
			'modelo' => $modelo,
		);
	}

	return Array(
		'url' => $s['url_base'].'/images/generations',
		'cabecalhos' => Array('Content-Type: application/json', 'Authorization: Bearer '.$s['chave']),
		'corpo' => Array('model' => $modelo, 'prompt' => $prompt, 'size' => $tamanho, 'n' => 1),
		'modelo' => $modelo,
	);
}

/** Lê a resposta de imagem. Em caso de sucesso devolve `imagens`: lista de `mime` e `base64`. */
function ia_provedor_resposta_imagem($tipo, $http, $dados){
	if((int)$http !== 200 || !is_array($dados)) return Array('status' => 'error', 'message' => ia_provedor_erro($http, $dados));
	$imagens = Array();
	$mimes = Array('image/png', 'image/jpeg', 'image/webp');

	if((string)$tipo === 'gemini'){
		foreach(($dados['candidates'][0]['content']['parts'] ?? Array()) as $parte){
			$embutido = $parte['inlineData'] ?? ($parte['inline_data'] ?? null);
			if(!is_array($embutido) || empty($embutido['data'])) continue;
			$mime = (string)($embutido['mimeType'] ?? ($embutido['mime_type'] ?? 'image/png'));
			if(in_array($mime, $mimes, true)) $imagens[] = Array('mime' => $mime, 'base64' => (string)$embutido['data']);
		}
	} else {
		foreach(($dados['data'] ?? Array()) as $item){
			if(!empty($item['b64_json'])) $imagens[] = Array('mime' => 'image/png', 'base64' => (string)$item['b64_json']);
		}
	}
	// Só entra o que é base64 de verdade.
	$imagens = array_values(array_filter($imagens, function($imagem){ return base64_decode($imagem['base64'], true) !== false; }));
	if(!$imagens) return Array('status' => 'error', 'message' => 'O servidor de IA não devolveu imagem.');

	return Array('status' => 'success', 'imagens' => $imagens);
}

// ===== Rede

/**
 * Solta a conexão com o banco antes da espera pelo provedor. Um pedido de IA pode levar mais tempo do que o banco
 * mantém uma conexão parada; quando isso acontecia, a gravação feita logo depois da resposta (registro de uso,
 * por exemplo) se perdia sem erro na tela. Com a conexão solta, a consulta seguinte abre uma nova.
 */
function ia_provedor_banco_soltar(){
	global $_BANCO;

	if(!isset($_BANCO['conexao']) || !function_exists('banco_fechar_conexao')) return;
	if (($_BANCO['tipo'] ?? '') === 'sqlite') return;
	try {
		if($_BANCO['conexao']) @mysqli_close($_BANCO['conexao']);
	} catch (\Throwable $e) {
		// Conexão que já caiu não fecha: basta esquecê-la.
	}
	unset($_BANCO['conexao']);
}

/** Resposta de envio recusado pelo destino (`codigo` `destino`, ou `comunicacao` quando o nome não resolve). */
function ia_provedor_destino_recusado($destino){
	return Array('erro' => 'Erro na comunicação com o servidor de IA: destino não permitido.', 'codigo' => ($destino['erro'] ?? '') === 'resolucao' ? 'comunicacao' : 'destino');
}

/** Envia o pedido montado e devolve `http` e `dados` (JSON decodificado), ou `erro` de comunicação. */
function ia_provedor_http($pedido, $tempo = 120){
	ia_provedor_banco_soltar();
	// REQ-356 M3: destino conferido (sem loopback, link-local nem metadados) e fixado no IP conferido.
	$destino = ia_provedor_destino($pedido['url'] ?? '');
	if(isset($destino['erro'])) return ia_provedor_destino_recusado($destino);
	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $pedido['url']);
	curl_setopt($ch, CURLOPT_RESOLVE, Array($destino['resolve']));
	// Sem proxy (nem o das variáveis de ambiente): com proxy, o RESOLVE não valeria e o destino conferido mudaria.
	curl_setopt($ch, CURLOPT_PROXY, '');
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	if(($pedido['metodo'] ?? 'POST') === 'GET'){
		// REQ-356 / BL-070: listagem de modelos é GET, sem corpo.
		curl_setopt($ch, CURLOPT_HTTPGET, true);
	} else {
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($pedido['corpo'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}
	curl_setopt($ch, CURLOPT_HTTPHEADER, $pedido['cabecalhos']);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
	curl_setopt($ch, CURLOPT_TIMEOUT, (int)$tempo);
	// REQ-353 C-SSRF-002 (parte verde): só http/https e conexão com prazo próprio.
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
	if(defined('CURLOPT_PROTOCOLS_STR')) curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
	else curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
	$resposta = curl_exec($ch);
	$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$falha = curl_error($ch);
	curl_close($ch);
	if($falha) return Array('erro' => 'Erro na comunicação com o servidor de IA: '.$falha);
	$dados = json_decode((string)$resposta, true);

	return Array('http' => $http, 'dados' => is_array($dados) ? $dados : null);
}

// ===== Catálogo de modelos (REQ-356 / BL-070)

/** Modalidades que o catálogo conhece. */
function ia_provedor_modalidades(){
	return Array('texto', 'imagem', 'audio', 'multimodal');
}

/** Origens de um modelo no catálogo. */
function ia_provedor_origens(){
	return Array('padrao_plataforma', 'api', 'manual');
}

/**
 * Chave de comparação de um modelo: o Gemini aceita o nome com e sem `models/`, os dois são o mesmo modelo.
 * Devolve vazio para nome inválido.
 */
function ia_provedor_modelo_chave($tipo, $modelo){
	$modelo = ia_provedor_modelo_normalizar($modelo);
	if($modelo === '') return '';
	if((string)$tipo === 'gemini' && strpos($modelo, 'models/') === 0) $modelo = substr($modelo, 7);

	return strtolower($modelo);
}

/**
 * Modalidade de um modelo pelo nome (e, no Gemini, pelos métodos que ele aceita). Devolve vazio quando o
 * modelo não serve para texto, imagem ou voz para texto (embeddings, moderação, síntese de voz, tempo real),
 * e então fica fora da lista.
 */
function ia_provedor_modelo_modalidade($id, $metodos = null){
	$id = strtolower((string)$id);
	if(preg_match('/embed|moderation|tts|realtime|-live|computer-use|robotics|aqa|search|davinci|babbage/', $id)) return '';
	if(preg_match('/transcribe|whisper|speech-to-text/', $id)) return 'audio';
	// Gemini: só entra o que gera conteúdo por `generateContent`, o único caminho que a camada usa (Imagen, só
	// `predict`, fica de fora; embedding, contagem de tokens etc. também).
	if(is_array($metodos) && !in_array('generateContent', $metodos, true)) return '';
	if(preg_match('/image|imagen|banana|dall-e|flux|stable-diffusion|sdxl/', $id)) return 'imagem';

	return 'texto';
}

/**
 * Modelos de fábrica de um provedor, no formato normalizado do catálogo:
 * `id`, `nome`, `provedor`, `modalidade` e `origem` (`padrao_plataforma`).
 */
function ia_provedor_catalogo_padrao($tipo){
	$dados = ia_provedor_dados($tipo);
	if(!$dados) return Array();
	$saida = Array();
	foreach(($dados['catalogo'] ?? Array()) as $modelo){
		$saida[] = Array(
			'id' => (string)$modelo['id'],
			'nome' => (string)$modelo['nome'],
			'provedor' => (string)$tipo,
			'modalidade' => (string)$modelo['modalidade'],
			'origem' => 'padrao_plataforma',
		);
	}

	return $saida;
}

/**
 * Pedido HTTP (GET) de listagem de modelos. `$pagina` é o marcador da página seguinte que o provedor devolveu.
 * Devolve `url`, `cabecalhos` e `metodo`, ou `erro` e `codigo` (`tipo`, `sem_chave`, `url_base`).
 */
function ia_provedor_pedido_modelos($servidor, $pagina = ''){
	$s = ia_provedor_servidor($servidor);
	if(isset($s['erro'])){
		$tipo = (string)($servidor['tipo'] ?? '');
		$codigo = $s['codigo'] ?? (!ia_provedor_dados($tipo) ? 'tipo' : ((string)($servidor['chave'] ?? '') === '' ? 'sem_chave' : 'url_base'));
		return Array('erro' => $s['erro'], 'codigo' => $codigo);
	}
	$pagina = ia_provedor_pagina_token($pagina);

	switch($s['tipo']){
		case 'gemini':
			return Array(
				'url' => $s['url_base'].'/models?pageSize=1000'.($pagina !== '' ? '&pageToken='.rawurlencode($pagina) : ''),
				'cabecalhos' => Array('x-goog-api-key: '.$s['chave']),
				'metodo' => 'GET',
			);
		case 'anthropic':
			return Array(
				'url' => $s['url_base'].'/models?limit=1000'.($pagina !== '' ? '&after_id='.rawurlencode($pagina) : ''),
				'cabecalhos' => Array('x-api-key: '.$s['chave'], 'anthropic-version: 2023-06-01'),
				'metodo' => 'GET',
			);
		default:
			return Array(
				'url' => $s['url_base'].'/models',
				'cabecalhos' => Array('Authorization: Bearer '.$s['chave']),
				'metodo' => 'GET',
			);
	}
}

/** Marcador de página aceito (o mesmo filtro do pedido), ou vazio. */
function ia_provedor_pagina_token($pagina){
	return is_string($pagina) && preg_match('/^[A-Za-z0-9._~\-=+\/]{1,512}$/', $pagina) ? $pagina : '';
}

/**
 * Lê a resposta de listagem de modelos. Em sucesso devolve `modelos` (normalizados, origem `api`) e
 * `proxima_pagina` (vazio quando acabou). Em falha devolve `codigo`: `autenticacao` (401/403),
 * `sem_listagem` (404/405/501: serviço compatível sem `/models`), `http` (outros) ou `resposta`.
 * Nada do pedido (nem a chave) volta.
 */
function ia_provedor_resposta_modelos($tipo, $http, $dados){
	$http = (int)$http;
	if($http === 401 || $http === 403) return Array('status' => 'error', 'codigo' => 'autenticacao', 'http' => $http);
	if(in_array($http, Array(404, 405, 501), true)) return Array('status' => 'error', 'codigo' => 'sem_listagem', 'http' => $http);
	if($http !== 200) return Array('status' => 'error', 'codigo' => 'http', 'http' => $http);
	if(!is_array($dados)) return Array('status' => 'error', 'codigo' => 'resposta', 'http' => $http);

	$tipo = (string)$tipo;
	$modelos = Array();
	$proxima = '';

	if($tipo === 'gemini'){
		if(!isset($dados['models']) || !is_array($dados['models'])) return Array('status' => 'error', 'codigo' => 'resposta', 'http' => $http);
		foreach($dados['models'] as $item){
			if(!is_array($item)) continue;
			$id = ia_provedor_modelo_normalizar($item['name'] ?? '');
			if($id === '') continue;
			$metodos = isset($item['supportedGenerationMethods']) && is_array($item['supportedGenerationMethods']) ? $item['supportedGenerationMethods'] : null;
			$modalidade = ia_provedor_modelo_modalidade($id, $metodos);
			if($modalidade === '') continue;
			$modelos[] = Array(
				'id' => $id,
				'nome' => ia_provedor_nome_modelo($item['displayName'] ?? '', $id),
				'provedor' => $tipo,
				'modalidade' => $modalidade,
				'origem' => 'api',
				'limite_entrada' => isset($item['inputTokenLimit']) ? (int)$item['inputTokenLimit'] : null,
				'limite_saida' => isset($item['outputTokenLimit']) ? (int)$item['outputTokenLimit'] : null,
			);
		}
		$proxima = is_string($dados['nextPageToken'] ?? null) ? $dados['nextPageToken'] : '';
	} else {
		if(!isset($dados['data']) || !is_array($dados['data'])) return Array('status' => 'error', 'codigo' => 'resposta', 'http' => $http);
		foreach($dados['data'] as $item){
			if(!is_array($item)) continue;
			$id = ia_provedor_modelo_normalizar($item['id'] ?? '');
			if($id === '') continue;
			$modalidade = ia_provedor_modelo_modalidade($id);
			if($modalidade === '') continue;
			$modelos[] = Array(
				'id' => $id,
				'nome' => ia_provedor_nome_modelo($item['display_name'] ?? '', $id),
				'provedor' => $tipo,
				'modalidade' => $modalidade,
				'origem' => 'api',
				'limite_entrada' => isset($item['max_input_tokens']) ? (int)$item['max_input_tokens'] : null,
				'limite_saida' => isset($item['max_tokens']) ? (int)$item['max_tokens'] : null,
			);
		}
		if($tipo === 'anthropic' && !empty($dados['has_more']) && is_string($dados['last_id'] ?? null)) $proxima = $dados['last_id'];
	}

	return Array('status' => 'success', 'modelos' => $modelos, 'proxima_pagina' => $proxima);
}

/** Nome de exibição limpo (sem controle, até 120 caracteres); sem nome, o próprio id. */
function ia_provedor_nome_modelo($nome, $id){
	$nome = trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$nome));

	return $nome !== '' ? mb_substr($nome, 0, 120) : (string)$id;
}

/**
 * Lista os modelos que o provedor oferece, de ponta a ponta (até 10 páginas), sem repetidos.
 * `$executar` troca o envio HTTP (testes). Devolve `status` e `modelos`, ou `status` error e `codigo`
 * (`tipo`, `sem_chave`, `url_base`, `comunicacao`, `destino`, `autenticacao`, `sem_listagem`, `http`, `resposta`).
 */
function ia_provedor_listar_modelos($servidor, $tempo = 20, $executar = null){
	$tipo = (string)($servidor['tipo'] ?? '');
	$executar = is_callable($executar) ? $executar : 'ia_provedor_http';
	$todos = Array();
	$vistos = Array();
	$pagina = '';

	for($volta = 0; $volta < 10; $volta++){
		$pedido = ia_provedor_pedido_modelos($servidor, $pagina);
		if(isset($pedido['erro'])) return Array('status' => 'error', 'codigo' => $pedido['codigo']);
		$retorno = call_user_func($executar, $pedido, $tempo);
		if(isset($retorno['erro'])) return Array('status' => 'error', 'codigo' => ($retorno['codigo'] ?? '') === 'destino' ? 'destino' : 'comunicacao');
		$resposta = ia_provedor_resposta_modelos($tipo, $retorno['http'] ?? 0, $retorno['dados'] ?? null);
		if($resposta['status'] !== 'success') return $resposta;
		foreach($resposta['modelos'] as $modelo){
			$chave = ia_provedor_modelo_chave($tipo, $modelo['id']);
			if($chave === '' || isset($vistos[$chave])) continue;
			$vistos[$chave] = true;
			$todos[] = $modelo;
		}
		// B5: para quando o marcador seguinte, já filtrado, é vazio ou repete o atual (senão o pedido seguinte
		// sairia sem marcador e a primeira página voltaria em laço).
		$seguinte = ia_provedor_pagina_token($resposta['proxima_pagina']);
		if($seguinte === '' || $seguinte === $pagina) break;
		$pagina = $seguinte;
	}
	usort($todos, function($a, $b){ return strcmp($a['modalidade'].$a['id'], $b['modalidade'].$b['id']); });

	return Array('status' => 'success', 'modelos' => $todos);
}

/**
 * Item de catálogo vindo de fora (painel, API): `id` (ou `modelo`), `nome`, `modalidade`. Devolve o item
 * conferido, ou `null` quando o id ou a modalidade não valem.
 */
function ia_provedor_catalogo_item($item, $origem = 'manual'){
	if(!is_array($item)) return null;
	$id = ia_provedor_modelo_normalizar($item['id'] ?? ($item['modelo'] ?? ''));
	$modalidade = (string)($item['modalidade'] ?? '');
	if($id === '' || !in_array($modalidade, ia_provedor_modalidades(), true)) return null;

	return Array(
		'id' => $id,
		'nome' => ia_provedor_nome_modelo($item['nome'] ?? '', $id),
		'modalidade' => $modalidade,
		'origem' => in_array($origem, ia_provedor_origens(), true) ? $origem : 'manual',
	);
}

/**
 * Mescla sem apagar (DEC-136): devolve só os itens de `$novos` que ainda não estão em `$existentes` (linhas do
 * catálogo com `modelo`, ou itens com `id`). Nada de `$existentes` é removido nem alterado: modelo inativo
 * continua inativo, nome editado continua editado.
 */
function ia_provedor_catalogo_mesclar($tipo, $existentes, $novos){
	$presentes = Array();
	foreach(is_array($existentes) ? $existentes : Array() as $linha){
		$chave = ia_provedor_modelo_chave($tipo, $linha['modelo'] ?? ($linha['id'] ?? ''));
		if($chave !== '') $presentes[$chave] = true;
	}
	$inserir = Array();
	foreach(is_array($novos) ? $novos : Array() as $item){
		$chave = ia_provedor_modelo_chave($tipo, $item['id'] ?? '');
		if($chave === '' || isset($presentes[$chave])) continue;
		$presentes[$chave] = true;
		$inserir[] = $item;
	}

	return $inserir;
}

/**
 * Modelo padrão de uma modalidade: o ativo marcado como padrão no catálogo do servidor; sem marcação, o
 * padrão da plataforma para o provedor. `multimodal` vale também como texto.
 */
function ia_provedor_catalogo_modelo_padrao($tipo, $catalogo, $modalidade){
	foreach(is_array($catalogo) ? $catalogo : Array() as $linha){
		if(($linha['status'] ?? '') !== 'A' || (int)($linha['padrao'] ?? 0) !== 1) continue;
		$m = (string)($linha['modalidade'] ?? '');
		if($m === $modalidade || ($modalidade === 'texto' && $m === 'multimodal')) return (string)$linha['modelo'];
	}
	$dados = ia_provedor_dados($tipo);
	if(!$dados) return '';
	$campo = Array('texto' => 'modelo', 'multimodal' => 'modelo', 'imagem' => 'modelo_imagem', 'audio' => 'modelo_audio');

	return isset($campo[$modalidade]) ? (string)($dados[$campo[$modalidade]] ?? '') : '';
}

/** Catálogo gravado de um servidor (`servidores_ia_modelos`), ou lista vazia quando a tabela ainda não existe. */
function ia_provedor_catalogo_do_banco($idServidor){
	if(!function_exists('banco_select')) return Array();
	try {
		$linhas = banco_select(Array(
			'tabela' => 'servidores_ia_modelos',
			'campos' => Array('id_servidores_ia_modelos', 'modelo', 'nome', 'modalidade', 'origem', 'status', 'padrao'),
			'extra' => 'WHERE id_servidores_ia = '.(int)$idServidor.' ORDER BY modalidade ASC, modelo ASC',
		));
	} catch (\Throwable $e) {
		return Array();
	}

	return is_array($linhas) ? $linhas : Array();
}

// ===== Pontos de extensão do uso de IA (REQ-262)

/**
 * Contexto de um pedido para os pontos de extensão: `tipo` (`texto` ou `imagem`), `provedor`, `modelo`, e o
 * `recurso` e a `referencia` que quem chamou informou no pedido (quem pediu e para quê). Nada do conteúdo do
 * pedido e nada da chave.
 */
function ia_provedor_contexto($tipo, $servidor, $pedido, $modelo){
	$recurso = strtolower(trim((string)($pedido['recurso'] ?? '')));
	$recurso = preg_match('/^[a-z0-9][a-z0-9._\-]{0,59}$/', $recurso) ? $recurso : '';
	$referencia = trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', (string)($pedido['referencia'] ?? '')));

	return Array(
		'tipo' => $tipo === 'imagem' ? 'imagem' : 'texto',
		'provedor' => (string)($servidor['tipo'] ?? ''),
		'modelo' => (string)$modelo,
		'recurso' => $recurso,
		'referencia' => mb_substr($referencia, 0, 120),
	);
}

/** As funções de hook do sistema estão à mão? Fora do sistema (teste, script) a camada segue sem os pontos. */
function ia_provedor_hooks_disponiveis(){
	if(!function_exists('hook_apply_filters') && function_exists('gestor_incluir_biblioteca')){
		try { gestor_incluir_biblioteca('hooks'); } catch (\Throwable $e) {}
	}

	return function_exists('hook_apply_filters') && function_exists('hook_do_action');
}

/**
 * Ponto `ia-provedores` / `pedido.autorizar` (filtro): chamado antes de falar com o provedor. Quem se registra
 * recebe a recusa acumulada (vazia) e o contexto, e devolve uma mensagem para recusar o pedido. Devolve a
 * mensagem de recusa, ou vazio quando o pedido pode seguir. Erro dentro de quem se registrou não derruba o
 * pedido: vai para o log e o pedido segue (quem precisa barrar em caso de erro trata isso no próprio callback).
 */
function ia_provedor_autorizar($contexto){
	if(!ia_provedor_hooks_disponiveis()) return '';
	try {
		$recusa = hook_apply_filters('ia-provedores', 'pedido.autorizar', '', $contexto);
	} catch (\Throwable $e) {
		error_log('ia-provedores: erro em pedido.autorizar: '.$e->getMessage());
		return '';
	}

	return is_string($recusa) ? trim($recusa) : '';
}

/**
 * Ponto `ia-provedores` / `pedido.concluido` (ação): chamado depois da resposta, em sucesso e em falha, com o
 * contexto mais `status`, `tokens_entrada`, `tokens_saida` e `imagens`.
 */
function ia_provedor_concluir($contexto, $uso){
	if(!ia_provedor_hooks_disponiveis()) return;
	$dados = array_merge($contexto, Array(
		'status' => ($uso['status'] ?? '') === 'success' ? 'success' : 'error',
		'tokens_entrada' => max(0, (int)($uso['tokens_entrada'] ?? 0)),
		'tokens_saida' => max(0, (int)($uso['tokens_saida'] ?? 0)),
		'imagens' => max(0, (int)($uso['imagens'] ?? 0)),
	));
	try {
		hook_do_action('ia-provedores', 'pedido.concluido', $dados);
	} catch (\Throwable $e) {
		error_log('ia-provedores: erro em pedido.concluido: '.$e->getMessage());
	}
}

/**
 * Texto de ponta a ponta. Devolve o que `ia_provedor_resposta_texto()` devolve, mais `modelo`.
 * O pedido pode trazer `recurso` e `referencia`, que identificam quem pediu para os pontos de extensão.
 * Pedido recusado no ponto de autorização volta com `bloqueado` verdadeiro e a mensagem de quem recusou.
 */
function ia_provedor_gerar_texto($servidor, $pedido, $tempo = 120){
	$http = ia_provedor_pedido_texto($servidor, $pedido);
	if(isset($http['erro'])) return Array('status' => 'error', 'message' => $http['erro']) + (isset($http['codigo']) ? Array('codigo' => $http['codigo']) : Array());
	$contexto = ia_provedor_contexto('texto', $servidor, $pedido, $http['modelo']);
	$recusa = ia_provedor_autorizar($contexto);
	if($recusa !== '') return Array('status' => 'error', 'message' => $recusa, 'bloqueado' => true, 'modelo' => $http['modelo']);
	$retorno = ia_provedor_http($http, $tempo);
	if(isset($retorno['erro'])){
		ia_provedor_concluir($contexto, Array('status' => 'error'));
		return Array('status' => 'error', 'message' => $retorno['erro'], 'modelo' => $http['modelo']);
	}
	$resposta = ia_provedor_resposta_texto($servidor['tipo'] ?? '', $retorno['http'], $retorno['dados']);
	$resposta['modelo'] = $http['modelo'];
	$resposta['resposta_completa'] = $retorno['dados'];
	ia_provedor_concluir($contexto, Array(
		'status' => $resposta['status'],
		'tokens_entrada' => $resposta['tokens_entrada'] ?? 0,
		'tokens_saida' => $resposta['tokens_saida'] ?? 0,
	));

	return $resposta;
}

/** Imagem de ponta a ponta. Aceita `recurso` e `referencia` no pedido e passa pelos mesmos pontos de extensão. */
function ia_provedor_gerar_imagem($servidor, $pedido, $tempo = 180){
	$http = ia_provedor_pedido_imagem($servidor, $pedido);
	if(isset($http['erro'])) return Array('status' => 'error', 'message' => $http['erro']) + (isset($http['codigo']) ? Array('codigo' => $http['codigo']) : Array());
	$contexto = ia_provedor_contexto('imagem', $servidor, $pedido, $http['modelo']);
	$recusa = ia_provedor_autorizar($contexto);
	if($recusa !== '') return Array('status' => 'error', 'message' => $recusa, 'bloqueado' => true, 'modelo' => $http['modelo']);
	$retorno = ia_provedor_http($http, $tempo);
	if(isset($retorno['erro'])){
		ia_provedor_concluir($contexto, Array('status' => 'error'));
		return Array('status' => 'error', 'message' => $retorno['erro'], 'modelo' => $http['modelo']);
	}
	$resposta = ia_provedor_resposta_imagem($servidor['tipo'] ?? '', $retorno['http'], $retorno['dados']);
	$resposta['modelo'] = $http['modelo'];
	ia_provedor_concluir($contexto, Array(
		'status' => $resposta['status'],
		'imagens' => $resposta['status'] === 'success' ? count($resposta['imagens'] ?? Array()) : 0,
	));

	return $resposta;
}

/**
 * Teste de conexão: um pedido curto de texto, sem limite de saída (modelo que raciocina gasta o limite antes
 * de responder e o teste falharia à toa). Devolve `ok` e, em falha, `mensagem`.
 */
function ia_provedor_testar($servidor){
	$resposta = ia_provedor_gerar_texto($servidor, Array(
		'mensagens' => Array(Array('papel' => 'user', 'texto' => 'Connection test. Reply with just: OK')),
		'recurso' => 'teste-conexao',
	), 30);

	return $resposta['status'] === 'success' ? Array('ok' => true, 'modelo' => $resposta['modelo']) : Array('ok' => false, 'mensagem' => (string)($resposta['message'] ?? ''));
}

/**
 * Registro de `servidores_ia` pronto para os provedores: decifra a chave e junta endereço e modelos.
 * `$linha` precisa trazer `tipo` e `chave_api`; `url_base`, `modelo` e `modelo_imagem` quando existirem.
 */
function ia_provedor_servidor_do_banco($linha){
	global $_GESTOR;

	if(!is_array($linha) || empty($linha['chave_api'])) return null;
	gestor_incluir_biblioteca('autenticacao');
	$chavePublica = (string)@file_get_contents($_GESTOR['openssl-path'].'publica.key');
	$chave = autenticacao_decriptar_chave_publica(Array('criptografia' => $linha['chave_api'], 'chavePublica' => $chavePublica));

	return Array(
		'tipo' => (string)($linha['tipo'] ?? ''),
		'chave' => (string)$chave,
		'url_base' => (string)($linha['url_base'] ?? ''),
		'modelo' => (string)($linha['modelo'] ?? ''),
		'modelo_imagem' => (string)($linha['modelo_imagem'] ?? ''),
	);
}

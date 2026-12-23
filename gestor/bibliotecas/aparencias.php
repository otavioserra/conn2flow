<?php
/**
 * REQ-373: aparências do painel (recurso `themes`).
 *
 * Carregada sempre, junto de `usuario-preferencias` (require no fim de bibliotecas/gestor.php). Com a flag
 * `ADMIN_APPEARANCE_ENABLED` desligada (padrão) nada aqui consulta o banco nem altera o HTML.
 *
 * - Catálogo: `themes` (base, sem idioma) + `themes_languages` (parcela do idioma da requisição), lidos do banco numa
 *   única consulta por requisição e idioma. Base e parcela só se juntam quando `owner` e `id` são iguais.
 * - Identificador público: `original` e `classic` para o Core; `<owner>:<id>` para temas de projeto.
 * - Resolução: preferência válida do usuário -> `ADMIN_APPEARANCE_DEFAULT` -> `original`. A leitura nunca regrava a escolha.
 * - Isolamento: o CSS só pode ter regras sob `html[data-c2f-appearance="<id público>"]` (`aparencia_css_recusa()`).
 *   Um trecho recusado tira o tema inteiro do catálogo.
 * - Página: só no layout que traz `data-c2f-aparencias="1"` na tag <html> (`aparencia_pagina_estado()`). Cópia antiga
 *   do layout feita por um projeto não tem a marca e segue como sempre, sem atributo, folha nem seletor.
 *   Em iframe vale a marca do layout que a página teria fora dele (`aparencia_iframe_layout()`).
 *
 * Contrato de CSS (todos os temas): sem `!important`, sem `*` como alvo, sem `<`, sem `/*` ou `*` + `/` em string ou url().
 * Temas de projeto (`owner` diferente de `core`) têm também uma lista de permissão, com o prefixo `tema-<owner>--<id>-`:
 *   html[data-c2f-appearance="ficticio:marca"] { --c2fc-fundo: #fff; --tema-ficticio--marca-x: 1px; color-scheme: light; }
 *   html[data-c2f-appearance="ficticio:marca"] main > .tema-ficticio--marca-selo::after { content: ""; }
 * Na regra só de escopo valem os papéis públicos `--c2fc-*` (não `--c2fc-pg-*` nem `--c2fc-acao-painel*`), as variáveis
 * com o prefixo e `color-scheme`. Em qualquer outra, o elemento-alvo de cada seletor precisa de uma classe com o prefixo.
 * `@keyframes` e a família de `@font-face` levam o mesmo prefixo.
 */

if(!defined('USUARIO_APARENCIA_CHAVE')) define('USUARIO_APARENCIA_CHAVE', 'admin_appearance');

if(!function_exists('aparencia_ativa')){
	/** Flag do .env. Desligada = painel como sempre foi, sem consulta extra. */
	function aparencia_ativa(){
		return filter_var($_ENV['ADMIN_APPEARANCE_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN);
	}
}

if(!function_exists('aparencia_identificador_valido')){
	/** `owner` e `id` de tema: minúsculas, números e hífen (nada que mude de sentido no seletor ou na chave do banco). */
	function aparencia_identificador_valido($valor, $maximo = 100){
		return is_string($valor) && strlen($valor) <= $maximo && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $valor) === 1;
	}
}

if(!function_exists('aparencia_id_publico')){
	/** Valor gravado na preferência e no atributo do <html>. */
	function aparencia_id_publico($owner, $id){
		return $owner === 'core' ? (string)$id : $owner.':'.$id;
	}
}

if(!function_exists('aparencia_owner_valido')){
	/** Mesmo alfabeto, com o tamanho da coluna `owner`. */
	function aparencia_owner_valido($valor){
		return aparencia_identificador_valido($valor, 64);
	}
}

if(!function_exists('aparencia_prefixo')){
	/**
	 * Prefixo das classes, variáveis, animações e fontes próprias do tema: `ficticio:marca` -> `tema-ficticio--marca-`;
	 * no Core, `classic` -> `tema-classic-`. Hífen duplo não existe em `owner` nem em `id`: `a-b:c` e `a:b-c` não colidem.
	 */
	function aparencia_prefixo($idPublico){
		return 'tema-'.str_replace(':', '--', $idPublico).'-';
	}
}

// =========================== Validação do CSS

if(!function_exists('aparencia_css_seletor_no_escopo')){
	/** O seletor (sem comentários) começa pelo <html> com a aparência do próprio tema? */
	function aparencia_css_seletor_no_escopo($seletor, $idPublico, $soEscopo = false){
		$id = preg_quote($idPublico, '/');
		$atributo = '\[\s*data-c2f-appearance\s*=\s*(?:"'.$id.'"|\''.$id.'\')\s*\]';
		return preg_match('/^(?:html'.$atributo.'|:where\(\s*(?:html)?'.$atributo.'\s*\))'.($soEscopo ? '$/iD' : '(?![\w\\\\-])/i'), trim($seletor)) === 1;
	}
}

if(!function_exists('aparencia_css_seletor_alvo')){
	/**
	 * Elemento-alvo (último composto) de um seletor já mascarado (strings vazias e escapes como `\_`).
	 *
	 * @return array [composto sem o que está em parênteses ou colchetes, conteúdo dos parênteses dele]
	 */
	function aparencia_css_seletor_alvo($mascara){
		$composto = ''; $argumentos = '';
		$parenteses = 0; $colchetes = 0;
		foreach(preg_split('/([()\[\]])/', trim($mascara), -1, PREG_SPLIT_DELIM_CAPTURE) as $parte){
			if($parte === '(') $parenteses++;
			else if($parte === ')') $parenteses--;
			else if($parte === '[') $colchetes++;
			else if($parte === ']') $colchetes--;
			else if($colchetes > 0) continue;
			else if($parenteses > 0) $argumentos .= $parte;
			else {
				$compostos = preg_split('/[\s>+~|]+/', $parte);
				if(count($compostos) > 1){ $composto = ''; $argumentos = ''; }
				$composto .= end($compostos);
			}
		}
		return Array($composto, $argumentos);
	}
}

if(!function_exists('aparencia_css_url_permitida')){
	/** Só dado embutido (imagem ou fonte) e referência interna ao documento. */
	function aparencia_css_url_permitida($url){
		$url = trim((string)$url);
		return preg_match('~^(?:data:(?:image|font)/[a-z0-9.+-]+[;,]|#[\w-]+$)~iD', $url) === 1;
	}
}

if(!function_exists('aparencia_css_recusa_texto')){
	/** Explicação do motivo devolvido por aparencia_css_recusa(), para o log. */
	function aparencia_css_recusa_texto($motivo, $idPublico){
		$prefixo = aparencia_prefixo($idPublico);
		$textos = Array(
			'tipo' => 'o CSS não é texto',
			'codificacao' => 'o CSS não é UTF-8 válido ou tem caractere de controle',
			'marcacao' => '"<" e variável do Gestor não são aceitos em nenhum lugar do CSS',
			'comentario' => 'comentário aberto, colado entre dois nomes, ou "/*" ou "*/" dentro de string ou url()',
			'string' => 'string sem fechar ou com quebra de linha',
			'escape' => 'escape fora de seletor ou string, ou no fim da linha',
			'url' => 'url() só aceita imagem ou fonte embutida (data:) e referência interna (#id)',
			'funcao' => 'função que carrega recurso externo',
			'propriedade' => 'propriedade não aceita',
			'declaracao' => 'declaração malformada',
			'important' => '!important não é aceito',
			'escopo' => 'há seletor fora de html[data-c2f-appearance="'.$idPublico.'"]',
			'universal' => 'o seletor "*" não pode ser o alvo de uma regra',
			'papel' => 'a regra só de escopo aceita apenas os papéis públicos --c2fc-*, variáveis --'.$prefixo.'* e color-scheme',
			'alvo' => 'o elemento-alvo de cada seletor precisa de uma classe .'.$prefixo.'* fora de :not(), :is() e :has()',
			'keyframes' => '@keyframes precisa de nome com o prefixo '.$prefixo.' e só passos dentro',
			'font-face' => 'a família de @font-face precisa do prefixo '.$prefixo,
			'at-rule' => 'só são aceitas @media, @supports, @container, @keyframes e @font-face',
			'aninhamento' => 'regra dentro de regra não é aceita',
			'parenteses' => 'parênteses ou colchetes desbalanceados',
			'blocos' => 'blocos desbalanceados ou texto solto',
			'higienizador' => 'o CSS mudaria na limpeza final da página',
		);
		return $textos[$motivo] ?? (string)$motivo;
	}
}

if(!function_exists('aparencia_css_recusa')){
	/**
	 * Motivo da recusa do CSS de um tema, ou null quando ele cumpre o contrato (ver o topo do arquivo).
	 *
	 * Percorre o texto na ordem em que o navegador o lê (comentário, string, `url()` sem aspas, blocos), porque é a
	 * diferença entre as duas leituras que esconderia uma regra. Na dúvida recusa: aninhamento de regras, escapes fora
	 * de string ou seletor, parênteses e blocos desbalanceados não passam.
	 *
	 * O CSS emitido é `$limpo`, sem comentários nem indentação, porque gestor_html_higienizar() roda depois e tira
	 * comentários do <style> por expressão regular, sem reconhecer strings: precisa não encontrar nada a tirar.
	 */
	function aparencia_css_recusa($css, $idPublico, &$limpo = null){
		$limpo = null;
		if(!is_string($css)) return 'tipo';
		if(preg_match('//u', $css) !== 1 || preg_match('/[\x00-\x08\x0b\x0e-\x1f\x7f]/', $css) === 1) return 'codificacao';
		// Valem em qualquer lugar, inclusive em comentário e string: o alvo é o HTML e as variáveis do Gestor.
		if(strpos($css, '<') !== false || strpos($css, '@[[') !== false) return 'marcacao';

		$prefixo = aparencia_prefixo($idPublico);
		$externo = strpos($idPublico, ':') !== false;
		$soEscopo = false;    // a regra atual é de tema de projeto e só tem o escopo como seletor
		$saida = '';          // o CSS sem os comentários
		$emitido = 0;
		$tamanho = strlen($css);
		$pos = 0;
		$contexto = 'raiz';   // raiz | grupo | regra | keyframes | keyframe | fonte
		$pilha = Array();     // contextos externos
		$abertos = Array();   // fechamentos esperados de ( e [
		$texto = '';          // trecho atual sem comentários
		$mascara = '';        // o mesmo trecho com as strings vazias
		$seletores = Array(); // partes já separadas por vírgula

		$declaracao = function() use (&$texto, &$mascara, &$contexto, &$soEscopo, $prefixo){
			if(trim($mascara) === '') return null;
			if(preg_match('/^\s*(--[\w-]+|-?[a-z][a-z-]*)\s*:/i', $mascara, $m) !== 1) return 'declaracao';
			$nome = strtolower($m[1]);
			if($nome === 'behavior' || $nome === '-moz-binding') return 'propriedade';
			if(strpos($mascara, '@') !== false || strpos($mascara, '\\') !== false) return 'declaracao';
			if(strpos($mascara, '!') !== false) return 'important';
			if($contexto === 'regra' && $soEscopo && $nome !== 'color-scheme' && strncmp($nome, '--'.$prefixo, strlen($prefixo) + 2) !== 0
				&& preg_match('/^--c2fc-(?!pg-|acao-painel)[a-z0-9]/', $nome) !== 1) return 'papel';
			if($contexto === 'fonte' && $nome === 'font-family'){
				$familia = trim(substr($texto, strpos($texto, ':') + 1), " \t\r\n\f\"'");
				if(strncmp($familia, $prefixo, strlen($prefixo)) !== 0) return 'font-face';
			}
			return null;
		};

		while($pos < $tamanho){
			// Texto sem significado estrutural, em bloco.
			$passo = strcspn($css, "\"'/\\{}()[];,", $pos);
			if($passo > 0){
				$trecho = substr($css, $pos, $passo);
				$texto .= $trecho;
				$mascara .= $trecho;
				$pos += $passo;
				if($pos >= $tamanho) break;
			}
			$c = $css[$pos];
			$emDeclaracao = $contexto === 'regra' || $contexto === 'keyframe' || $contexto === 'fonte';

			if($c === '/'){
				if(($css[$pos + 1] ?? '') === '*'){
					$fim = strpos($css, '*/', $pos + 2);
					if($fim === false) return 'comentario';
					$saida .= substr($css, $emitido, $pos - $emitido);
					$pos = $emitido = $fim + 2;
					// Comentário separa tokens: `url` + comentário + `(` não é `url(`. Colado dos dois lados, recusa.
					if(preg_match('/[\w\\\\\x80-\xff-]$/', substr($mascara, -1)) === 1 && preg_match('/\G[\w\\\\(\x80-\xff-]/', $css, $m, 0, $pos) === 1) return 'comentario';
					continue;
				}
				$texto .= $c; $mascara .= $c; $pos++;
				continue;
			}
			if($c === '"' || $c === "'"){
				if(preg_match('/\G'.$c.'(?:[^'.$c.'\\\\\n\r\f]|\\\\[^\n\r\f])*+'.$c.'/', $css, $m, 0, $pos) !== 1) return 'string';
				$texto .= $m[0]; $mascara .= $c.$c;
				$pos += strlen($m[0]);
				continue;
			}
			if($c === '\\'){
				// Escape só em seletor (`.lg\:flex`); em declaração ou at-rule poderia montar `url` ou `@import`.
				if($emDeclaracao || strpos($mascara, '@') !== false || preg_match('/\G\\\\(?:[0-9a-f]{1,6}\s?|[^\n\r\f0-9a-f])/i', $css, $m, 0, $pos) !== 1) return 'escape';
				$texto .= $m[0]; $mascara .= '\\_';
				$pos += strlen($m[0]);
				continue;
			}
			if($c === '('){
				// Só o fim do trecho interessa: nome maior que isso não é `url` nem as funções abaixo.
				$fimTrecho = substr($mascara, -64);
				// Nome de função com escape (`\url(`) é lido pelo navegador já sem o escape.
				if(preg_match('/\\\\_[\w\\\\\x80-\xff-]*$/', $fimTrecho) === 1) return 'escape';
				if(preg_match('/(?<![\w\\\\\x80-\xff-])([\w-]+)$/', $fimTrecho, $m) === 1){
					$funcao = strtolower($m[1]);
					if($funcao === 'url'){
						// `url(` sem aspas é um token só: aspas e `/*` ali dentro não têm o sentido de sempre.
						if(!$emDeclaracao || preg_match('/\G\(\s*(?:"([^"\\\\\n\r\f]*)"|\'([^\'\\\\\n\r\f]*)\'|([^\s"\'()\\\\{}]*))\s*\)/', $css, $m, 0, $pos) !== 1) return 'url';
						if(!aparencia_css_url_permitida($m[3] ?? (($m[2] ?? '') !== '' ? $m[2] : $m[1]))) return 'url';
						$texto .= '()'; $mascara .= '()';
						$pos += strlen($m[0]);
						continue;
					}
					if(in_array($funcao, Array('expression', 'src', 'image', 'image-set', '-webkit-image-set', 'cross-fade', 'url-prefix', 'domain', 'document', 'regexp'), true)) return 'funcao';
				}
				$abertos[] = ')';
				$texto .= $c; $mascara .= $c; $pos++;
				continue;
			}
			if($c === '['){
				$abertos[] = ']';
				$texto .= $c; $mascara .= $c; $pos++;
				continue;
			}
			if($c === ')' || $c === ']'){
				if(array_pop($abertos) !== $c) return 'parenteses';
				$texto .= $c; $mascara .= $c; $pos++;
				continue;
			}
			if($c === ','){
				if(!$abertos && ($contexto === 'raiz' || $contexto === 'grupo') && strncmp(ltrim($mascara), '@', 1) !== 0){
					$seletores[] = Array($texto, $mascara);
					$texto = ''; $mascara = '';
				} else {
					$texto .= $c; $mascara .= $c;
				}
				$pos++;
				continue;
			}

			// `{`, `}` ou `;`: fora de parênteses, sempre.
			if($abertos) return 'parenteses';
			$pos++;

			if($c === ';'){
				if(!$emDeclaracao) return 'at-rule';   // @import, @charset, @layer a, b; e afins
				if(($erro = $declaracao()) !== null) return $erro;
				$texto = ''; $mascara = '';
				continue;
			}

			if($c === '}'){
				if(!$pilha) return 'blocos';
				if($emDeclaracao){
					if(($erro = $declaracao()) !== null) return $erro;
				} else if(trim($mascara) !== '' || $seletores){
					return 'blocos';
				}
				$contexto = array_pop($pilha);
				$texto = ''; $mascara = '';
				continue;
			}

			// Abertura de bloco.
			if($emDeclaracao) return 'aninhamento';
			$pilha[] = $contexto;
			$preludio = trim($mascara);
			if($contexto === 'keyframes'){
				if(preg_match('/^(?:from|to|\d+(?:\.\d+)?%)(?:\s*,\s*(?:from|to|\d+(?:\.\d+)?%))*$/iD', $preludio) !== 1) return 'keyframes';
				$contexto = 'keyframe';
			} else if($preludio !== '' && $preludio[0] === '@'){
				if($seletores || preg_match('/^@([a-z-]+)(.*)$/isD', $preludio, $m) !== 1) return 'at-rule';
				$nome = strtolower($m[1]);
				if($nome === 'media' || $nome === 'supports' || $nome === 'container'){
					$contexto = 'grupo';
				} else if($nome === 'keyframes' || $nome === '-webkit-keyframes'){
					$animacao = trim($m[2]);
					if(preg_match('/^[a-z_][\w-]*$/iD', $animacao) !== 1 || strncmp($animacao, $prefixo, strlen($prefixo)) !== 0) return 'keyframes';
					$contexto = 'keyframes';
				} else if($nome === 'font-face' && trim($m[2]) === ''){
					$contexto = 'fonte';
				} else {
					return 'at-rule';
				}
			} else {
				$seletores[] = Array($texto, $mascara);
				$soEscopo = false;
				foreach($seletores as $par){
					if(!aparencia_css_seletor_no_escopo($par[0], $idPublico)) return 'escopo';
					if($externo && aparencia_css_seletor_no_escopo($par[0], $idPublico, true)){ $soEscopo = true; continue; }
					list($alvo, $argumentos) = aparencia_css_seletor_alvo($par[1]);
					if(strpos($alvo.$argumentos, '*') !== false) return 'universal';
					if($externo && preg_match('/\.'.preg_quote($prefixo, '/').'[\w\x80-\xff-]/', $alvo) !== 1) return 'alvo';
				}
				$contexto = 'regra';
			}
			$texto = ''; $mascara = ''; $seletores = Array();
		}

		if($pilha || $abertos || $seletores || trim($mascara) !== '') return 'blocos';

		$saida .= substr($css, $emitido);
		// Sobrou em string ou url(), ou se formou ao tirar um comentário: o higienizador da página leria como comentário.
		if(strpos($saida, '/*') !== false || strpos($saida, '*/') !== false) return 'comentario';
		// A quebra de linha pode ser o fim do próprio escape; juntar os espaços mudaria o seletor.
		if(preg_match('/\\\\(?:[0-9a-f]{1,6})?[ \t]*[\n\r\f]/i', $saida) === 1) return 'escape';
		$saida = trim(preg_replace('/[ \t]*[\n\r\f][ \t\n\r\f]*/', "\n", $saida), " \t\n\r\f");
		$folha = "<style>\n".$saida."\n</style>";
		if($saida !== '' && gestor_html_higienizar($folha) !== $folha) return 'higienizador';
		$limpo = $saida;
		return null;
	}
}

// =========================== Catálogo

if(!function_exists('aparencia_catalogo_montar')){
	/**
	 * Função pura: linhas do banco -> temas utilizáveis no contexto admin, com o Original primeiro.
	 *
	 * Linha do Core marcada com `project` foi tomada por um projeto: não vale, nem como base nem como parcela. Base
	 * inativa, tomada ou de outro contexto também impede que a parcela de idioma apareça como tema exclusivo.
	 *
	 * @param array      $linhas    `origem` (base|idioma), owner, id, name, contexts, status, project, css.
	 * @param array|null $recusados Preenchido com [id público => motivo] dos temas fora do escopo.
	 * @return array [id público => ['id', 'nome', 'css']]; vazio quando o Original não está disponível.
	 */
	function aparencia_catalogo_montar(array $linhas, &$recusados = null){
		$recusados = Array();
		$bases = Array();
		$parcelas = Array();
		foreach($linhas as $linha){
			$owner = $linha['owner'] ?? null;
			$id = $linha['id'] ?? null;
			if(!aparencia_owner_valido($owner) || !aparencia_identificador_valido($id)) continue;
			$publico = aparencia_id_publico($owner, $id);
			$tomada = $owner === 'core' && (string)($linha['project'] ?? '') !== '';
			$ativa = ($linha['status'] ?? '') === 'A' && !$tomada;
			$item = Array('nome' => trim((string)($linha['name'] ?? '')), 'css' => (string)($linha['css'] ?? ''));
			if(($linha['origem'] ?? '') === 'base'){
				$contextos = array_map('trim', explode(',', (string)($linha['contexts'] ?? '')));
				$bases[$publico] = $item + Array('valida' => $ativa && in_array('admin', $contextos, true));
			} else if($ativa){
				$parcelas[$publico] = $item;
			}
		}

		$temas = Array();
		foreach($bases + $parcelas as $publico => $ignorado){
			$publico = (string)$publico;
			$base = $bases[$publico] ?? null;
			$parcela = $parcelas[$publico] ?? null;
			if($base !== null && !$base['valida']) continue;

			$css = Array();
			foreach(Array($base, $parcela) as $parte){
				if($parte === null || trim($parte['css']) === '') continue;
				$motivo = aparencia_css_recusa($parte['css'], $publico, $limpo);
				if($motivo !== null){ $recusados[$publico] = $motivo; continue 2; }
				if($limpo !== '') $css[] = $limpo;
			}
			$nome = ($parcela['nome'] ?? '') !== '' ? $parcela['nome'] : ($base['nome'] ?? '');
			// Exclusivo de um idioma precisa se bastar; e tema sem regra nenhuma só faz sentido como Original.
			if($nome === '' || (!$css && $publico !== 'original')) continue;
			$temas[$publico] = Array('id' => $publico, 'nome' => $nome, 'css' => implode("\n", $css));
		}

		// O Original é o caminho de volta: sem ele não há seletor nem tema.
		if(!isset($temas['original'])) return Array();
		$original = $temas['original'];
		unset($temas['original']);
		uksort($temas, function($a, $b){
			return ((strpos($a, ':') !== false) <=> (strpos($b, ':') !== false)) ?: strcmp($a, $b);
		});
		return Array('original' => $original) + $temas;
	}
}

if(!function_exists('aparencia_catalogo')){
	/** Temas do contexto admin no idioma informado (padrão: o da requisição). Uma consulta por requisição e idioma. */
	function aparencia_catalogo($idioma = null){
		global $_GESTOR;
		if(!aparencia_ativa()) return Array();
		$idioma = (string)($idioma ?? ($_GESTOR['linguagem-codigo'] ?? 'pt-br'));
		if(isset($_GESTOR['aparencias-cache'][$idioma])) return $_GESTOR['aparencias-cache'][$idioma];

		$temas = Array();
		if(function_exists('banco_sql')){
			try {
				// Sem a tabela a consulta falha, fica registrada no log e o painel segue como sempre.
				$linhas = banco_sql("SELECT 'base' AS origem, owner, id, name, contexts, status, project,"
					." CASE WHEN status='A' THEN css ELSE NULL END AS css FROM themes"
					." UNION ALL SELECT 'idioma', owner, id, name, NULL, status, project, css FROM themes_languages"
					." WHERE status='A' AND language='".banco_escape_field($idioma)."'");
				$temas = aparencia_catalogo_montar((array)$linhas, $recusados);
				foreach($recusados as $id => $motivo) error_log('APARENCIAS: tema "'.$id.'" recusado ('.$motivo.'): '.aparencia_css_recusa_texto($motivo, (string)$id));
			} catch(\Throwable $e){
				$temas = Array();
			}
		}
		$_GESTOR['aparencias-cache'][$idioma] = $temas;
		return $temas;
	}
}

if(!function_exists('aparencia_ids_permitidos')){
	/** Valores aceitos na gravação de `admin_appearance` (ver `opcoes` em usuario_preferencias_catalogo()). */
	function aparencia_ids_permitidos(){
		return array_map('strval', array_keys(aparencia_catalogo()));
	}
}

if(!function_exists('aparencia_padrao')){
	/** Padrão do projeto (`ADMIN_APPEARANCE_DEFAULT`), se estiver no catálogo; senão, Original. */
	function aparencia_padrao(){
		$padrao = trim((string)($_ENV['ADMIN_APPEARANCE_DEFAULT'] ?? ''));
		return isset(aparencia_catalogo()[$padrao]) ? $padrao : 'original';
	}
}

if(!function_exists('aparencia_estado')){
	/**
	 * Escolha resolvida e opções, ou null com a flag desligada, sem usuário ou sem catálogo. Serve ao endpoint, que não
	 * tem página; as telas usam aparencia_pagina_estado().
	 *
	 * @return array|null ['atual' => id público em uso, 'padrao' => id público, 'opcoes' => [['id', 'nome'], ...]]
	 */
	function aparencia_estado($usuarioId = null){
		if(!aparencia_ativa()) return null;
		$usuarioId = $usuarioId === null ? usuario_preferencias_usuario_id() : (int)$usuarioId;
		if($usuarioId <= 0) return null;
		$temas = aparencia_catalogo();
		if(!$temas) return null;
		$escolha = usuario_preferencias_carregar($usuarioId)[USUARIO_APARENCIA_CHAVE] ?? null;
		$padrao = aparencia_padrao();
		$opcoes = Array();
		foreach($temas as $tema) $opcoes[] = Array('id' => $tema['id'], 'nome' => $tema['nome']);
		return Array(
			'atual' => $escolha !== null && isset($temas[$escolha]) ? $escolha : $padrao,
			'padrao' => $padrao,
			'opcoes' => $opcoes,
		);
	}
}

// =========================== Página

if(!function_exists('aparencia_html_suportado')){
	/** A tag <html> do layout declara `data-c2f-aparencias="1"`? */
	function aparencia_html_suportado($html){
		return preg_match('/<html\b[^>]*>/i', (string)$html, $m) === 1
			&& preg_match('/\sdata-c2f-aparencias\s*=\s*(?:"1"|\'1\'|1(?=[\s>]))/i', $m[0]) === 1;
	}
}

if(!function_exists('aparencia_pagina_estado')){
	/**
	 * Regra única de elegibilidade: flag ligada, usuário autenticado, fora do módulo distribuído, controles do painel na
	 * página, layout com a marca e catálogo válido. Só vale depois de gestor_pagina_layout(), quando `pagina` já tem o layout.
	 *
	 * @return array|null O mesmo formato de aparencia_estado().
	 */
	function aparencia_pagina_estado($usuarioId = null){
		global $_GESTOR;
		if(!aparencia_ativa()) return null;
		if(!empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame'])) return null;
		if(empty($_GESTOR['controles-incluidos']) || !aparencia_html_suportado($_GESTOR['pagina'] ?? '')) return null;
		return aparencia_estado($usuarioId);
	}
}

if(!function_exists('aparencia_iframe_layout')){
	/**
	 * REQ-419: página do painel aberta com `?paginaIframe=sim`. O roteador troca o layout dela pelo layout mínimo, que serve
	 * também à barra do site e aos widgets e por isso não traz a marca. Aqui o HTML mínimo a recebe, só nesta resposta,
	 * quando o layout que a página usaria fora do iframe a declara. A decisão vem do ID resolvido no servidor.
	 *
	 * Com a flag desligada, no canal distribuído, sem usuário ou sem catálogo, volta igual e sem consulta de layout.
	 */
	function aparencia_iframe_layout($layoutId, $html){
		global $_GESTOR;
		if(!aparencia_ativa() || !empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame'])) return $html;
		if((string)$layoutId === '' || aparencia_html_suportado($html) || aparencia_estado() === null) return $html;

		// gestor_layout() anota o framework do último layout lido: o que vale é o do layout mínimo.
		$framework = $_GESTOR['layout#framework_css'] ?? null;
		$original = gestor_layout(Array('id' => $layoutId, 'return_css' => true));
		$_GESTOR['layout#framework_css'] = $framework;
		if(!is_array($original) || !aparencia_html_suportado($original['html'] ?? '')) return $html;

		// Página que só chega ao layout do painel pela troca de layout: a biblioteca de controles entra aqui, antes do CSS autoral.
		if(empty($_GESTOR['controles-incluidos'])){
			$cssAutoral = $_GESTOR['css'] ?? Array();
			$_GESTOR['css'] = Array();
			gestor_incluir_biblioteca('controles');
			controles_incluir();
			$_GESTOR['css'] = array_merge($_GESTOR['css'], $cssAutoral);
		}
		$_GESTOR['aparencia-iframe'] = true;
		return preg_replace('/<html\b/i', '$0 data-c2f-aparencias="1"', (string)$html, 1);
	}
}

if(!function_exists('aparencia_iframe_css')){
	/**
	 * Fundo e texto do documento em iframe, que não tem o <body> da casca do painel. Só com tema ativo e com especificidade
	 * zero: o CSS da página que já pinta o <body> (como o do gerenciador de arquivos) vence.
	 */
	function aparencia_iframe_css(){
		return ':where(:root[data-c2f-appearance]:not([data-c2f-appearance="original"]) > body) { background-color: var(--c2fc-fundo); color: var(--c2fc-tx); }';
	}
}

if(!function_exists('aparencia_html_aplicar')){
	/** Escreve `data-c2f-appearance` na tag <html>, no lugar do valor que o layout já trouxer. */
	function aparencia_html_aplicar($html, $idPublico, &$aplicado = null){
		$aplicado = false;
		if(!is_string($html)) return $html;
		$atributo = ' data-c2f-appearance="'.htmlspecialchars($idPublico, ENT_QUOTES, 'UTF-8').'"';
		return preg_replace_callback('/<html\b[^>]*>/i', function($m) use ($atributo, &$aplicado){
			$aplicado = true;
			$tag = preg_replace('/\sdata-c2f-appearance(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/i', '', $m[0]);
			return substr($tag, 0, 5).$atributo.substr($tag, 5);
		}, $html, 1);
	}
}

if(!function_exists('aparencia_ponte_css')){
	/**
	 * Só as utilities do painel que citam papéis `--c2fc-*` (bloco `c2f:ponte-utilities` do controles.css), para a página com
	 * topbar que não recebe a biblioteca de controles: o CSS compilado de um projeto, feito com o HTML antigo, não as tem.
	 * Vão também os papéis que elas citam, com o padrão da folha: num layout que não declara todas as cores do Tailwind
	 * a reserva `var(--color-…)` da classe ficaria vazia. `:where` deixa vencer o papel que o projeto redefinir.
	 * Nenhuma regra alcança o conteúdo do projeto.
	 */
	function aparencia_ponte_css(){
		global $_GESTOR;
		$folha = (string)@file_get_contents(($_GESTOR['assets-path'] ?? '').'interface/controles.css');
		if(preg_match('~/\* c2f:ponte-utilities:inicio \*/(.*)/\* c2f:ponte-utilities:fim \*/~s', $folha, $m) !== 1) return '';
		$regras = $m[1];
		preg_match('~\R:root \{(.*?)\R\}~s', $folha, $m);
		preg_match_all('~(--c2fc-[\w-]+):\s*[^;]+;~', preg_replace('~/\*.*?\*/~s', '', $m[1] ?? ''), $papeis, PREG_SET_ORDER);
		$citados = '';
		foreach($papeis as $papel) if(preg_match('~'.$papel[1].'(?![\w-])~', $regras) === 1) $citados .= $papel[0];
		return '<style data-c2f-css-role="topbar">'."\n".':where(:root) { '.$citados.' }'.str_replace("\r\n", "\n", $regras).'</style>';
	}
}

if(!function_exists('gestor_pagina_aparencia')){
	/**
	 * Última camada de CSS do painel: atributo no <html> e uma folha só com os temas habilitados (a troca no navegador
	 * muda o atributo, sem nova requisição). Chamada entre a montagem da topbar e gestor_pagina_css().
	 *
	 * `aparencia-apos-layout`: funções que o módulo deixou para quando o layout já estivesse na página, com a flag
	 * ligada ou não. `aparencia-aplicada`: o <html> recebeu o atributo (o realce do menu usa isto, como o global.js).
	 */
	function gestor_pagina_aparencia(){
		global $_GESTOR;
		$pendentes = $_GESTOR['aparencia-apos-layout'] ?? Array();
		unset($_GESTOR['aparencia-apos-layout']);
		foreach($pendentes as $pendente) $pendente();

		if(!isset($_GESTOR['pagina']) || !empty($_GESTOR['aparencia-aplicada'])) return;
		$estado = aparencia_pagina_estado();
		if($estado === null) return;

		$pagina = aparencia_html_aplicar($_GESTOR['pagina'], $estado['atual'], $aplicado);
		if(!$aplicado) return;
		$_GESTOR['pagina'] = $pagina;
		$_GESTOR['aparencia-aplicada'] = $estado['atual'];

		$css = array_filter(array_column(aparencia_catalogo(), 'css'), 'strlen');
		if(!$css) return;
		if(!empty($_GESTOR['aparencia-iframe'])) array_unshift($css, aparencia_iframe_css());
		if(!isset($_GESTOR['css-fim']) || !is_array($_GESTOR['css-fim'])) $_GESTOR['css-fim'] = Array();
		$_GESTOR['css-fim'][] = '<style data-c2f-css-role="appearance">'."\n".implode("\n", $css)."\n".'</style>';
	}
}

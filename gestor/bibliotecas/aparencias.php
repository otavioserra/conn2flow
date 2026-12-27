<?php
/**
 * REQ-373: aparências do painel (recurso `themes`).
 *
 * Carregada sempre, junto de `usuario-preferencias` (require no fim de bibliotecas/gestor.php). Com a flag
 * `ADMIN_APPEARANCE_ENABLED` desligada (padrão), nada aqui consulta o banco nem altera o HTML. Ligada, a configuração
 * guardada no banco pode desligar o recurso ou escolher o tema padrão, nunca religar (REQ-427).
 *
 * - Catálogo: `themes` (base, sem idioma) + `themes_languages` (parcela do idioma da requisição), lidos do banco numa
 *   única consulta por requisição e idioma. Base e parcela só se juntam quando `owner` e `id` são iguais.
 * - Identificador público: `original` e `classic` para o Core; `<owner>:<id>` para temas de projeto.
 * - Resolução: preferência válida do usuário -> padrão guardado no banco -> `ADMIN_APPEARANCE_DEFAULT` -> `original`. A
 *   leitura nunca regrava a escolha.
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
 *
 * REQ-428: o `src` de `@font-face` aceita também fonte instalada no próprio servidor, em `/dist/fonts/themes/<slug>/<arquivo>.woff2`
 * (aparencia_css_fonte_local()). Nenhuma outra `url()` com endereço é aceita, em lugar nenhum.
 *
 * REQ-430: tema das páginas públicas (`contexts` = `site`), independente do painel: flag `SITE_THEME_ENABLED`, atributo
 * `data-c2f-site-theme` e variáveis `--c2fs-*` (aparencia_site_tokens()). Ver "Tema do site", no fim do arquivo. Um tema é do
 * painel ou do site; com os dois contextos é recusado nos dois.
 *
 * Ponto de extensão: filtro `aparencias` / `padrao.recusar`, consultado por aparencia_config_salvar() antes de aceitar um tema
 * padrão. Recebe a recusa acumulada (vazia) e ['contexto' => admin|site, 'id' => id público, 'tema' => item do catálogo];
 * devolver um texto recusa o padrão, e o texto volta em `detalhe`. O Original e o "sem tema" do site não passam por ele: são
 * o caminho de volta. Erro dentro do callback vai para o log e não recusa.
 *
 * REQ-436: a soma do CSS dos temas emitidos no painel tem teto (aparencia_catalogo_pagina()).
 */

if(!defined('USUARIO_APARENCIA_CHAVE')) define('USUARIO_APARENCIA_CHAVE', 'admin_appearance');
// REQ-427: a folha de todos os temas vai em cada página do painel. Vale para o tema inteiro, base e parcela do idioma somadas.
if(!defined('APARENCIA_CSS_LIMITE')) define('APARENCIA_CSS_LIMITE', 150 * 1024);
// REQ-436: teto da folha inteira do painel, com as bases já estendidas aos temas que as herdam.
if(!defined('APARENCIA_CSS_LIMITE_TOTAL')) define('APARENCIA_CSS_LIMITE_TOTAL', 600 * 1024);
// REQ-427: `?aparencia-emergencia=1` abre o painel no Original só naquela requisição (aparencia_emergencia()).
if(!defined('APARENCIA_EMERGENCIA_PARAMETRO')) define('APARENCIA_EMERGENCIA_PARAMETRO', 'aparencia-emergencia');
// REQ-430: voltas de aparencia_config_trocar() quando outra requisição grava a configuração ao mesmo tempo.
if(!defined('APARENCIA_CONFIG_TENTATIVAS')) define('APARENCIA_CONFIG_TENTATIVAS', 8);

if(!function_exists('aparencia_config_ler')){
	/**
	 * REQ-427: configuração da instalação, um JSON em `variaveis` (módulo `_sistema`, grupo `aparencias`, id `configuracao`).
	 * Nenhuma entrega cita essa linha e por isso ela sobrevive às atualizações. Uma leitura por requisição.
	 *
	 * @return array ['padrao' => id público|null, 'ativa' => bool|null, 'padrao_site' => id público|''|null, 'ativa_site' => bool|null];
	 *   null = não configurado, vale o .env; `padrao_site` vazio = site sem tema.
	 */
	function aparencia_config_ler(){
		global $_GESTOR;
		if(isset($_GESTOR['aparencias-config'])) return $_GESTOR['aparencias-config'] + Array('padrao' => null, 'ativa' => null, 'padrao_site' => null, 'ativa_site' => null);
		$valor = null;
		if(function_exists('banco_sql')){
			try {
				$linhas = banco_sql("SELECT valor FROM variaveis WHERE modulo='_sistema' AND grupo='aparencias' AND id='configuracao'");
				$valor = $linhas ? json_decode((string)$linhas[0]['valor'], true) : null;
			} catch(\Throwable $e){}
		}
		return $_GESTOR['aparencias-config'] = Array(
			'padrao' => is_string($valor['padrao'] ?? null) && $valor['padrao'] !== '' ? $valor['padrao'] : null,
			'ativa' => is_bool($valor['ativa'] ?? null) ? $valor['ativa'] : null,
			'padrao_site' => is_string($valor['padrao_site'] ?? null) ? $valor['padrao_site'] : null,
			'ativa_site' => is_bool($valor['ativa_site'] ?? null) ? $valor['ativa_site'] : null,
		);
	}
}

if(!function_exists('aparencia_config_obter')){
	/**
	 * A mesma configuração no formato de antes do tema do site: `padrao` e `ativa` sempre, `padrao_site` e `ativa_site` só quando
	 * configurados. Código que ainda grava este retorno de volta não perde as chaves do site.
	 */
	function aparencia_config_obter(){
		return array_filter(aparencia_config_ler(), function($valor, $chave){ return $valor !== null || $chave === 'padrao' || $chave === 'ativa'; }, ARRAY_FILTER_USE_BOTH);
	}
}

if(!function_exists('aparencia_cache_limpar')){
	/** Para quem muda temas ou configuração na própria requisição: as leituras seguintes já veem o que foi gravado. */
	function aparencia_cache_limpar(){
		global $_GESTOR;
		unset($_GESTOR['aparencias-cache'], $_GESTOR['aparencias-bases-cache'], $_GESTOR['aparencias-config'], $_GESTOR['aparencias-pagina-cache'],
			$_GESTOR['aparencias-site-cache'], $_GESTOR['aparencias-site-temas']);
	}
}

if(!function_exists('aparencia_env_ligada')){
	/** O .env permite o recurso neste contexto (`admin` ou `site`)? É a trava de cima: nada gravado no banco a contorna. */
	function aparencia_env_ligada($contexto = 'admin'){
		return filter_var($_ENV[$contexto === 'site' ? 'SITE_THEME_ENABLED' : 'ADMIN_APPEARANCE_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN);
	}
}

if(!function_exists('aparencia_padrao_recusado')){
	/** Texto com que uma extensão recusa o tema como padrão, ou '' (filtro `aparencias` / `padrao.recusar`, ver o topo do arquivo). */
	function aparencia_padrao_recusado($contexto, array $tema){
		if(!function_exists('hook_apply_filters')) return '';
		try {
			$recusa = hook_apply_filters('aparencias', 'padrao.recusar', '', Array('contexto' => $contexto, 'id' => $tema['id'], 'tema' => $tema));
		} catch(\Throwable $e){
			error_log('APARENCIAS: erro em padrao.recusar: '.$e->getMessage());
			return '';
		}
		return is_string($recusa) ? trim($recusa) : '';
	}
}

if(!function_exists('aparencia_config_trocar')){
	/**
	 * Lê a linha da configuração, aplica `$mudar` e grava só se ela ainda for a que foi lida; se outra requisição gravou no meio, lê
	 * de novo e repete, até APARENCIA_CONFIG_TENTATIVAS. A comparação é pelos bytes (HEX), porque a de texto do MySQL ignora
	 * maiúsculas e espaços no fim. `$mudar(stdClass $gravado)` altera o objeto; devolver false desiste, sem gravar.
	 *
	 * Dentro da transação de autoridade_executar() a tentativa é uma só. Num deadlock o banco desfaz a transação inteira, e repetir
	 * gravaria fora dela, sem volta. Quem abriu a transação recebe false e responde o erro.
	 *
	 * @return bool false = falha do banco, disputa que não terminou ou desistência.
	 */
	function aparencia_config_trocar(callable $mudar){
		$onde = " WHERE modulo='_sistema' AND grupo='aparencias' AND id='configuracao'";
		$enviado = null;
		$tentativas = empty($GLOBALS['_GESTOR']['autoridade-em-curso']) ? APARENCIA_CONFIG_TENTATIVAS : 1;
		try {
			for($tentativa = 0; $tentativa < $tentativas; $tentativa++){
				if($tentativa > 0) usleep(random_int(2000, 10000 * $tentativa));
				// Leitura que falhou não pode virar linha nova por cima da que existe.
				$leitura = banco_query('SELECT valor, HEX(valor) AS marca, user_modified FROM variaveis'.$onde);
				if(!is_object($leitura)) return false;
				$linha = banco_num_rows($leitura) > 0 ? banco_row_array($leitura) : null;
				// A escrita anterior não confirmou, mas valeu.
				if($enviado !== null && $linha !== null && $linha['valor'] === $enviado) return true;

				$gravado = $linha !== null ? json_decode((string)$linha['valor']) : null;
				if(!is_object($gravado)) $gravado = new \stdClass();
				if($mudar($gravado) === false) return false;
				$novo = json_encode($gravado);
				if(!is_string($novo)) return false;
				// Nada a mudar: no MySQL o UPDATE devolveria 0 linhas, como numa disputa perdida.
				if($linha !== null && $linha['valor'] === $novo && (int)$linha['user_modified'] === 1) return true;

				$valor = "'".banco_escape_field($novo)."'";
				$enviado = $novo;
				// Não há chave única nesta tabela: a condição vai no próprio INSERT. Disputa entre dois deles termina em 0 linhas ou em
				// deadlock (false), e a volta seguinte encontra a linha.
				$ok = banco_query($linha !== null
					? 'UPDATE variaveis SET valor='.$valor.', user_modified=1'.$onde.($linha['marca'] === null ? ' AND valor IS NULL' : " AND HEX(valor)='".$linha['marca']."'")
					: "INSERT INTO variaveis (modulo, grupo, id, valor, tipo, user_modified) SELECT '_sistema', 'aparencias', 'configuracao', ".$valor.", 'json', 1"
						.' FROM (SELECT 1 AS um) AS um WHERE NOT EXISTS (SELECT 1 FROM variaveis'.$onde.')');
				if($ok !== false && (int)banco_linhas_afetadas() > 0) return true;
			}
		} catch(\Throwable $e){}
		return false;
	}
}

if(!function_exists('aparencia_config_salvar')){
	/**
	 * REQ-430: grava só as chaves informadas (`padrao`, `ativa`, `padrao_site`, `ativa_site`) e mantém as outras, inclusive as que
	 * não conhece. `null` devolve a chave ao .env. Funciona com o recurso desligado; quem chama já conferiu a permissão e o CSRF.
	 *
	 * @return array ['ok' => bool, 'erro' => null|estado (chave ou tipo inválido)|inexistente (fora do catálogo do contexto)|env (ligar o
	 *   que o .env desliga)|recusado (filtro `padrao.recusar`)|banco (falha ou disputa que não terminou), 'detalhe' => chave com
	 *   problema, texto da recusa ou null]
	 */
	function aparencia_config_salvar(array $config){
		global $_GESTOR;
		unset($_GESTOR['aparencias-config-desfazer']);   // recusada ou não, só a última tentativa pode ser desfeita
		$resposta = function($erro, $detalhe = null){ return Array('ok' => $erro === null, 'erro' => $erro, 'detalhe' => $detalhe); };
		$contextos = Array('padrao' => 'admin', 'ativa' => 'admin', 'padrao_site' => 'site', 'ativa_site' => 'site');
		foreach($config as $chave => $valor){
			$contexto = $contextos[$chave] ?? null;
			if($contexto === null) return $resposta('estado', (string)$chave);
			if($valor === null) continue;
			if(strncmp($chave, 'ativa', 5) === 0){
				if(!is_bool($valor)) return $resposta('estado', $chave);
				if($valor && !aparencia_env_ligada($contexto)) return $resposta('env', $chave);
				continue;
			}
			if(!is_string($valor)) return $resposta('estado', $chave);
			if($contexto === 'site' && $valor === '') continue;
			$tema = ($contexto === 'site' ? aparencia_site_catalogo_ler() : aparencia_catalogo_ler())[$valor] ?? null;
			if($tema === null) return $resposta('inexistente', $chave);
			if($contexto === 'admin' && $valor === 'original') continue;
			if(($recusa = aparencia_padrao_recusado($contexto, $tema)) !== '') return $resposta('recusado', $recusa);
		}
		if(!$config) return $resposta(null);

		$antes = Array();
		$ok = aparencia_config_trocar(function($gravado) use ($config, &$antes){
			$antes = array_intersect_key((array)$gravado, $config);
			foreach($config as $chave => $valor) $gravado->{$chave} = $valor;
		});
		aparencia_cache_limpar();
		if($ok) $_GESTOR['aparencias-config-desfazer'] = Array('antes' => $antes, 'depois' => $config);
		return $resposta($ok ? null : 'banco');
	}
}

if(!function_exists('aparencia_config_desfazer')){
	/**
	 * Desfaz a última aparencia_config_salvar() bem-sucedida desta requisição, para quem não conseguiu concluir o resto da operação.
	 * As chaves gravadas voltam ao que eram, sem passar pelo catálogo nem pelo filtro: não aceita valor de fora. Linha que não
	 * existia, ou que não tinha um objeto JSON, termina em `{}`, que vale o mesmo que não configurada. Se alguma das chaves já não
	 * tem o que foi gravado aqui, outra pessoa escolheu depois, e nada muda. As demais chaves ficam como estão.
	 *
	 * @return bool A configuração voltou ao que era?
	 */
	function aparencia_config_desfazer(){
		global $_GESTOR;
		$troca = $_GESTOR['aparencias-config-desfazer'] ?? null;
		unset($_GESTOR['aparencias-config-desfazer']);
		if($troca === null) return false;
		$ok = aparencia_config_trocar(function($gravado) use ($troca){
			foreach($troca['depois'] as $chave => $valor){
				if(!property_exists($gravado, $chave) || $gravado->{$chave} !== $valor) return false;
			}
			foreach($troca['depois'] as $chave => $valor){
				if(array_key_exists($chave, $troca['antes'])) $gravado->{$chave} = $troca['antes'][$chave];
				else unset($gravado->{$chave});
			}
			return true;
		});
		aparencia_cache_limpar();
		return $ok;
	}
}

if(!function_exists('aparencia_config_painel')){
	/**
	 * A configuração da instalação, só para usuário autenticado e fora do canal distribuído; no resto, vazia e sem consulta.
	 * `$usuarioId` é para quem conhece a conta antes de `usuario-id` existir (recusa por CSRF).
	 */
	function aparencia_config_painel($usuarioId = null){
		global $_GESTOR;
		if((int)($usuarioId ?? $_GESTOR['usuario-id'] ?? 0) <= 0 || !empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame'])){
			return Array('padrao' => null, 'ativa' => null);
		}
		return aparencia_config_obter();
	}
}

if(!function_exists('aparencia_ativa')){
	/**
	 * O recurso está ligado? A flag do .env desligada vence tudo, sem consulta. Ligada, a configuração da instalação ainda
	 * pode desligar, no painel e na barra do site. Desligado = painel como sempre foi.
	 */
	function aparencia_ativa($usuarioId = null){
		return aparencia_env_ligada() && aparencia_config_painel($usuarioId)['ativa'] !== false;
	}
}

if(!function_exists('aparencia_emergencia')){
	/**
	 * REQ-427: endereço de emergência, para voltar a enxergar o painel quando um tema o deixa ilegível. Vale só na
	 * requisição que traz o parâmetro, não grava nada e só tem efeito para usuário autenticado (aparencia_estado()).
	 */
	function aparencia_emergencia(){
		return ($_GET[APARENCIA_EMERGENCIA_PARAMETRO] ?? '') === '1';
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

if(!function_exists('aparencia_atributo')){
	/** Atributo do <html> que liga um tema do contexto. */
	function aparencia_atributo($contextoTema = 'admin'){
		return $contextoTema === 'site' ? 'data-c2f-site-theme' : 'data-c2f-appearance';
	}
}

// =========================== Validação do CSS

if(!function_exists('aparencia_css_seletor_no_escopo')){
	/** O seletor (sem comentários) começa pelo <html> com a aparência (ou, no contexto `site`, o tema do site) do próprio tema? */
	function aparencia_css_seletor_no_escopo($seletor, $idPublico, $soEscopo = false, $contextoTema = 'admin'){
		$id = preg_quote($idPublico, '/');
		$atributo = '\[\s*'.aparencia_atributo($contextoTema).'\s*=\s*(?:"'.$id.'"|\''.$id.'\')\s*\]';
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

if(!function_exists('aparencia_css_fonte_local')){
	/**
	 * REQ-428: endereço canônico de uma fonte instalada no servidor. Só esta forma literal: sem protocolo, host, `..`, `%`, query,
	 * fragmento, maiúscula ou subpasta a mais. Vale apenas no `src` de `@font-face`.
	 */
	function aparencia_css_fonte_local($url){
		return is_string($url) && preg_match('~^/dist/fonts/themes/[a-z0-9][a-z0-9-]{0,99}/[a-z0-9][a-z0-9_-]{0,99}\.woff2$~D', $url) === 1;
	}
}

if(!function_exists('aparencia_css_enderecos')){
	/**
	 * REQ-428: na emissão, as fontes locais recebem a raiz pública da instalação, sem o idioma. No banco o CSS continua canônico.
	 * `$css` já validado: fora de string, `url()` com esse endereço só existe em `@font-face`.
	 * O escape de um seletor (`.a\"b`) é consumido antes: a aspa dele não abre string.
	 */
	function aparencia_css_enderecos($css){
		global $_GESTOR;
		$raiz = (string)($_GESTOR['url-raiz-sem-lang'] ?? '/');
		if($raiz === '/' || $raiz === '' || strpos($css, '/dist/fonts/themes/') === false) return $css;
		// O valor vem do .env: nada nele pode fechar a url() nem a folha.
		$raiz = preg_replace_callback('~[^\w./%-]~', function($m){ return rawurlencode($m[0]); }, rtrim($raiz, '/'));
		return preg_replace_callback('~(?<![\w-])url\(\s*(["\']?)(/dist/fonts/themes/[a-z0-9_/-]+\.woff2)\1\s*\)|\\\\.|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'~is', function($m) use ($raiz){
			return isset($m[2]) && aparencia_css_fonte_local($m[2]) ? 'url('.$m[1].$raiz.$m[2].$m[1].')' : $m[0];
		}, $css);
	}
}

if(!function_exists('aparencia_css_recusa_texto')){
	/** Explicação do motivo devolvido por aparencia_css_recusa(), para o log. */
	function aparencia_css_recusa_texto($motivo, $idPublico, $contextoTema = 'admin'){
		$prefixo = aparencia_prefixo($idPublico);
		$textos = Array(
			'tipo' => 'o CSS não é texto',
			'tamanho' => 'o CSS passa do limite de '.(int)(APARENCIA_CSS_LIMITE / 1024).' KB por tema',
			'codificacao' => 'o CSS não é UTF-8 válido ou tem caractere de controle',
			'marcacao' => '"<" e variável do Gestor não são aceitos em nenhum lugar do CSS',
			'comentario' => 'comentário aberto, colado entre dois nomes, ou "/*" ou "*/" dentro de string ou url()',
			'string' => 'string sem fechar ou com quebra de linha',
			'escape' => 'escape fora de seletor ou string, ou no fim da linha',
			'url' => 'url() só aceita imagem ou fonte embutida (data:), referência interna (#id) e, no src de @font-face, /dist/fonts/themes/<slug>/<arquivo>.woff2',
			'funcao' => 'função que carrega recurso externo',
			'propriedade' => 'propriedade não aceita',
			'declaracao' => 'declaração malformada',
			'important' => '!important não é aceito',
			'escopo' => 'há seletor fora de html['.aparencia_atributo($contextoTema).'="'.$idPublico.'"]',
			'contexto' => 'o tema precisa ter um só contexto, admin ou site',
			'cruzado' => $contextoTema === 'site' ? 'tema do site só cita, das variáveis do sistema, as --c2fs-* de aparencia_site_tokens()' : 'tema do painel não cita as variáveis do site, --c2fs-*',
			'universal' => 'o seletor "*" não pode ser o alvo de uma regra',
			'papel' => 'a regra só de escopo aceita apenas '.($contextoTema === 'site' ? 'as variáveis --c2fs-* de aparencia_site_tokens()' : 'os papéis públicos --c2fc-*').', variáveis --'.$prefixo.'* e color-scheme',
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
	 *
	 * REQ-430: `$contextoTema` = `site` troca o escopo e os papéis pelos do site. Ali a lista de permissão vale para qualquer dono.
	 */
	function aparencia_css_recusa($css, $idPublico, &$limpo = null, $contextoTema = 'admin'){
		$limpo = null;
		if(!is_string($css)) return 'tipo';
		if(strlen($css) > APARENCIA_CSS_LIMITE) return 'tamanho';
		if(preg_match('//u', $css) !== 1 || preg_match('/[\x00-\x08\x0b\x0e-\x1f\x7f]/', $css) === 1) return 'codificacao';
		// Valem em qualquer lugar, inclusive em comentário e string: o alvo é o HTML e as variáveis do Gestor.
		if(strpos($css, '<') !== false || strpos($css, '@[[') !== false) return 'marcacao';

		$prefixo = aparencia_prefixo($idPublico);
		$site = $contextoTema === 'site';
		$externo = $site || strpos($idPublico, ':') !== false;
		$papeis = $site ? aparencia_site_tokens() : Array();
		$cruzadas = $site ? '/--c2f(?!s-)/i' : '/--c2fs-/i';   // variáveis do outro contexto: nem definir nem ler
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

		$declaracao = function() use (&$texto, &$mascara, &$contexto, &$soEscopo, $prefixo, $site, $papeis, $cruzadas){
			if(trim($mascara) === '') return null;
			if(preg_match('/^\s*(--[\w-]+|-?[a-z][a-z-]*)\s*:/i', $mascara, $m) !== 1) return 'declaracao';
			$nome = strtolower($m[1]);
			if($nome === 'behavior' || $nome === '-moz-binding') return 'propriedade';
			if(strpos($mascara, '@') !== false || strpos($mascara, '\\') !== false) return 'declaracao';
			if(strpos($mascara, '!') !== false) return 'important';
			if(preg_match($cruzadas, $mascara) === 1) return 'cruzado';
			// Nome de variável diferencia maiúsculas: no site vale o texto exato da lista.
			if($site && strncmp($nome, '--c2fs-', 7) === 0 && !isset($papeis[$m[1]])) return 'papel';
			if($contexto === 'regra' && $soEscopo && $nome !== 'color-scheme' && strncmp($nome, '--'.$prefixo, strlen($prefixo) + 2) !== 0
				&& !($site ? isset($papeis[$m[1]]) : preg_match('/^--c2fc-(?!pg-|acao-painel)[a-z0-9]/', $nome) === 1)) return 'papel';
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
						$url = $m[3] ?? (($m[2] ?? '') !== '' ? $m[2] : $m[1]);
						$fonteLocal = $contexto === 'fonte' && preg_match('/^\s*src\s*:/i', $mascara) === 1 && aparencia_css_fonte_local($url);
						if(!$fonteLocal && !aparencia_css_url_permitida($url)) return 'url';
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
			if(preg_match($cruzadas, $preludio) === 1) return 'cruzado';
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
					if(!aparencia_css_seletor_no_escopo($par[0], $idPublico, false, $contextoTema)) return 'escopo';
					if($externo && aparencia_css_seletor_no_escopo($par[0], $idPublico, true, $contextoTema)){ $soEscopo = true; continue; }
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

// =========================== Leitura das cores e do CSS (REQ-427)

if(!function_exists('aparencia_controles_css')){
	/** A biblioteca de controles, sem comentários: é onde moram os valores do Original. */
	function aparencia_controles_css(){
		global $_GESTOR;
		static $folhas = Array();
		$arquivo = ($_GESTOR['assets-path'] ?? ($_GESTOR['ROOT_PATH'] ?? '').'assets/').'interface/controles.css';
		if(!isset($folhas[$arquivo])) $folhas[$arquivo] = preg_replace('~/\*.*?\*/~s', '', str_replace("\r\n", "\n", (string)@file_get_contents($arquivo)));
		return $folhas[$arquivo];
	}
}

if(!function_exists('aparencia_papeis_padrao')){
	/** Cores do Original, em valor concreto, dos papéis que a miniatura mostra quando o tema não os define: [papel => cor]. */
	function aparencia_papeis_padrao(){
		preg_match('~\n:root \{(.*?)\n\}~s', aparencia_controles_css(), $m);
		preg_match_all('~(--c2fc-[\w-]+):\s*([^;]+);~', $m[1] ?? '', $m);
		$valores = array_combine($m[1], $m[2]);
		$padroes = Array();
		foreach(aparencia_miniatura_papeis() as $papel) $padroes[$papel] = (string)aparencia_cor_concreta($valores[$papel] ?? '');
		return $padroes;
	}
}

if(!function_exists('aparencia_miniatura_papeis')){
	/** [variável `--mini-*` do cartão => papel público que lhe dá a cor]. */
	function aparencia_miniatura_papeis(){
		return Array('fundo' => '--c2fc-fundo', 'superficie' => '--c2fc-superficie', 'borda' => '--c2fc-borda-base', 'lateral' => '--c2fc-lateral',
			'marca' => '--c2fc-lateral-controle', 'item' => '--c2fc-lateral-alca', 'ativo' => '--c2fc-lateral-ativo', 'ativo-texto' => '--c2fc-lateral-ativo-texto',
			'texto' => '--c2fc-tx-4', 'acao' => '--c2fc-acao');
	}
}

if(!function_exists('aparencia_cor_simples')){
	/** Hex, `rgb()` ou `rgba()` com vírgulas: a cor já está em valor concreto e pode ir a um atributo `style`. */
	function aparencia_cor_simples($valor){
		$byte = '(?:25[0-5]|2[0-4]\d|1?\d?\d)';
		$alfa = '(?:0|1|0?\.\d{1,4}|1\.0{1,4}|(?:100|\d{1,2})%)';
		return preg_match('/^(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|rgba?\( *'.$byte.' *, *'.$byte.' *, *'.$byte.' *(?:, *'.$alfa.' *)?\))$/iD', $valor) === 1;
	}
}

if(!function_exists('aparencia_cor_concreta')){
	/**
	 * Cor em hex ou `rgba()`: resolve `var(--token, reserva)` com os tokens dados e converte `rgb()` com espaços e `oklch()`.
	 * null quando o valor não é uma cor que se saiba converter.
	 */
	function aparencia_cor_concreta($valor, array $tokens = Array(), $nivel = 0){
		$valor = trim((string)$valor);
		if($nivel > 8) return null;
		if(aparencia_cor_simples($valor)) return $valor;
		if(preg_match('/^var\(\s*(--[\w-]+)\s*(?:,(.*))?\)$/isD', $valor, $m) === 1){
			if(isset($tokens[$m[1]])) return aparencia_cor_concreta($tokens[$m[1]], $tokens, $nivel + 1);
			return isset($m[2]) ? aparencia_cor_concreta($m[2], $tokens, $nivel + 1) : null;
		}
		$n = '([\d.]+)';
		if(preg_match('/^(rgba?|oklch)\(\s*'.$n.'(%?)\s+'.$n.'\s+'.$n.'\s*(?:\/\s*'.$n.'(%?)\s*)?\)$/iD', $valor, $m) !== 1) return null;
		$alfa = !isset($m[6]) ? 1.0 : min(1.0, (float)$m[6] / (($m[7] ?? '') === '%' ? 100 : 1));
		if(strtolower($m[1]) !== 'oklch'){
			if($m[3] === '%') return null;
			$rgb = Array((float)$m[2], (float)$m[4], (float)$m[5]);
		} else {
			$l = (float)$m[2] / ($m[3] === '%' ? 100 : 1);
			$a = (float)$m[4] * cos(deg2rad((float)$m[5]));
			$b = (float)$m[4] * sin(deg2rad((float)$m[5]));
			$x = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
			$y = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
			$z = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
			$rgb = Array(
				4.0767416621 * $x - 3.3077115913 * $y + 0.2309699292 * $z,
				-1.2684380046 * $x + 2.6097574011 * $y - 0.3413193965 * $z,
				-0.0041960863 * $x - 0.7034186147 * $y + 1.7076147010 * $z,
			);
			foreach($rgb as &$canal) $canal = 255 * ($canal <= 0.0031308 ? 12.92 * $canal : 1.055 * ($canal ** (1 / 2.4)) - 0.055);
			unset($canal);
		}
		foreach($rgb as &$canal) $canal = (int)round(max(0, min(255, $canal)));
		unset($canal);
		if($alfa < 1) return 'rgba('.implode(', ', $rgb).', '.rtrim(rtrim(number_format($alfa, 4, '.', ''), '0'), '.').')';
		return vsprintf('#%02x%02x%02x', $rgb);
	}
}

if(!function_exists('aparencia_css_blocos')){
	/**
	 * Blocos de primeiro nível de um CSS que já passou por aparencia_css_recusa() (o `$limpo` dela, sem comentários).
	 *
	 * @return array [[prelúdio, conteúdo entre as chaves], ...]
	 */
	function aparencia_css_blocos($css){
		$blocos = Array();
		$nivel = 0; $inicio = 0; $corpo = 0; $preludio = '';
		preg_match_all('/"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|\\\\.|[{}]/s', $css, $partes, PREG_OFFSET_CAPTURE);
		foreach($partes[0] as $parte){
			if($parte[0] === '{'){
				if($nivel++ === 0){ $preludio = trim(substr($css, $inicio, $parte[1] - $inicio)); $corpo = $parte[1] + 1; }
			} else if($parte[0] === '}' && --$nivel === 0){
				$blocos[] = Array($preludio, trim(substr($css, $corpo, $parte[1] - $corpo)));
				$inicio = $parte[1] + 1;
			}
		}
		return $blocos;
	}
}

if(!function_exists('aparencia_css_partir')){
	/** Separa por um caractere (`,` ou `;`) fora de strings, parênteses e colchetes. Partes vazias não entram. */
	function aparencia_css_partir($texto, $separador){
		$partes = Array(''); $nivel = 0;
		foreach(preg_split('/("(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|\\\\.|[()\[\],;])/s', $texto, -1, PREG_SPLIT_DELIM_CAPTURE) as $trecho){
			if($trecho === '(' || $trecho === '[') $nivel++;
			else if($trecho === ')' || $trecho === ']') $nivel--;
			else if($trecho === $separador && $nivel === 0){ $partes[] = ''; continue; }
			$partes[count($partes) - 1] .= $trecho;
		}
		return array_values(array_filter(array_map('trim', $partes), 'strlen'));
	}
}

if(!function_exists('aparencia_css_so_escopo')){
	/** Todos os seletores da regra são só o `<html>` com a aparência do tema? */
	function aparencia_css_so_escopo($preludio, $idPublico, $contextoTema = 'admin'){
		if($preludio === '' || $preludio[0] === '@') return false;
		foreach(aparencia_css_partir($preludio, ',') as $seletor) if(!aparencia_css_seletor_no_escopo($seletor, $idPublico, true, $contextoTema)) return false;
		return true;
	}
}

if(!function_exists('aparencia_bases')){
	/** Temas do Core que servem de base (REQ-427). Qualquer outro valor vale `original`. */
	function aparencia_bases(){
		return Array('original', 'classic', 'light', 'dark');
	}
}

if(!function_exists('aparencia_css_base')){
	/** Base declarada por um tema de projeto (`--tema-<owner>--<id>-base`), ou null quando ele não declara. `$css` já validado. */
	function aparencia_css_base($css, $idPublico){
		if(strpos((string)$idPublico, ':') === false) return null;
		$base = aparencia_css_tokens($css, $idPublico)['--'.aparencia_prefixo($idPublico).'base'] ?? null;
		if($base === null) return null;
		return in_array($base, aparencia_bases(), true) ? $base : 'original';
	}
}

// =========================== Base herdada (REQ-427)
//
// Tema de projeto não pode ter regra sobre elemento do painel, e o Escuro depende de muitas. O tema declara a base e, ao emitir
// a folha, o servidor estende a ele as regras do Core dessa base, com a mesma especificidade:
//   html[data-c2f-appearance="dark"] X  ->  html:is([data-c2f-appearance="dark"], [data-c2f-appearance="marca:noite"]) X
// Os papéis públicos e o color-scheme da base não são estendidos: o tema tem os seus, na folha dele, que vem depois.

if(!function_exists('aparencia_css_estender')){
	/**
	 * @param string $css        CSS da base já validado (`$limpo`).
	 * @param array  $publicos   Identificadores públicos que herdam as regras.
	 * @param bool   $manterBase true: a regra vale para a base e para eles; false: só para eles.
	 */
	function aparencia_css_estender($css, $base, array $publicos, $manterBase = true, $impressao = false){
		$atributos = Array();
		foreach(array_merge($manterBase ? Array($base) : Array(), $publicos) as $id) $atributos[] = '[data-c2f-appearance="'.$id.'"]';
		$novo = count($atributos) === 1 ? $atributos[0] : ':is('.implode(', ', $atributos).')';
		$atributoBase = '/^((?::where\(\s*)?(?:html)?)\[\s*data-c2f-appearance\s*=\s*(["\'])'.preg_quote($base, '/').'\2\s*\]/i';
		$saida = Array();
		foreach(aparencia_css_blocos($css) as $bloco){
			list($preludio, $corpo) = $bloco;
			if(preg_match('/^@(?:media|supports|container)\b/i', $preludio) === 1){
				$dentro = aparencia_css_estender($corpo, $base, $publicos, $manterBase, $impressao || preg_match('/^@media\s+print$/iD', $preludio) === 1);
				if($dentro !== '') $saida[] = $preludio." {\n".$dentro."\n}";
				continue;
			}
			if($preludio !== '' && $preludio[0] === '@'){ $saida[] = $preludio.' { '.$corpo.' }'; continue; }
			// Na impressão os tokens do tema escuro não valem (aparencia_folha_montar()): lá a base vai inteira.
			if(!$impressao && aparencia_css_so_escopo($preludio, $base)){
				$proprias = Array(); $herdadas = Array();
				foreach(aparencia_css_partir($corpo, ';') as $declaracao){
					if(preg_match('/^(?:--c2fc-|color-scheme\s*:)/i', $declaracao) === 1) $proprias[] = $declaracao.';';
					else $herdadas[] = $declaracao.';';
				}
				if($proprias && $manterBase) $saida[] = $preludio." {\n".implode("\n", $proprias)."\n}";
				if(!$herdadas) continue;
				$corpo = "\n".implode("\n", $herdadas)."\n";
			} else {
				$corpo = ' '.$corpo.' ';
			}
			$seletores = Array();
			foreach(aparencia_css_partir($preludio, ',') as $seletor){
				$seletores[] = preg_replace_callback($atributoBase, function($m) use ($novo){ return $m[1].$novo; }, $seletor);
			}
			$saida[] = implode(",\n", $seletores).' {'.$corpo.'}';
		}
		return implode("\n", $saida);
	}
}

if(!function_exists('aparencia_controles_css_estender')){
	/**
	 * Regras que o controles.css escreve para uma base pelo identificador dela (hoje, a folha clara do conteúdo do autor no
	 * Escuro), para os temas que a herdam. Na mesma camada `base`, onde perdem para o CSS do conteúdo.
	 */
	function aparencia_controles_css_estender($base, array $publicos){
		preg_match_all('/html\[data-c2f-appearance="'.preg_quote($base, '/').'"\][^{}]*\{[^{}]*\}/', aparencia_controles_css(), $regras);
		if(!$regras[0]) return '';
		return "@layer base {\n@media screen {\n".aparencia_css_estender(implode("\n", $regras[0]), $base, $publicos, false)."\n}\n}";
	}
}

if(!function_exists('aparencia_base_css')){
	/** CSS validado de um tema do Core, mesmo inativo: um tema de projeto pode herdar dele. '' quando não há. */
	function aparencia_base_css($base){
		global $_GESTOR;
		if(!in_array($base, aparencia_bases(), true)) return '';
		if(isset($_GESTOR['aparencias-bases-cache'][$base])) return $_GESTOR['aparencias-bases-cache'][$base];
		$css = '';
		if(function_exists('banco_sql')){
			try {
				$linhas = banco_sql("SELECT css, project FROM themes WHERE owner='core' AND id='".banco_escape_field($base)."'");
				if($linhas && (string)($linhas[0]['project'] ?? '') === '' && aparencia_css_recusa((string)$linhas[0]['css'], $base, $limpo) === null) $css = $limpo;
			} catch(\Throwable $e){}
		}
		return $_GESTOR['aparencias-bases-cache'][$base] = $css;
	}
}

if(!function_exists('aparencia_folha_montar')){
	/**
	 * CSS dos temas do catálogo, na ordem dele, com as bases estendidas aos temas que as declaram. Sem nenhum, é o CSS do
	 * catálogo como está. Tema escuro vale só na tela, como o Escuro do Core: no papel a página sai clara.
	 *
	 * Com a barra do site no ar a casca do painel fica dentro de `#c2f-layout-root`, e a regra de fonte do layout não alcança
	 * o <body>. Quem define `--c2fc-fonte-painel` leva a regra que o alcança; nos demais temas o <body> fica como está.
	 *
	 * @param array $temas O retorno de aparencia_catalogo().
	 * @return array Trechos de CSS.
	 */
	function aparencia_folha_montar(array $temas){
		$herdeiros = Array();
		foreach($temas as $publico => $tema){
			$base = aparencia_css_base($tema['css'], (string)$publico);
			if(isset(aparencia_css_tokens($tema['css'], (string)$publico)['--c2fc-fonte-painel'])){
				$tema['css'] = $temas[$publico]['css'] .= "\n".'html[data-c2f-appearance="'.$publico.'"] > body:has(#c2f-admin-shell) { font-family: var(--c2fc-fonte-painel); }';
			}
			if($base === null) continue;
			$herdeiros[$base][] = (string)$publico;
			if($base === 'dark' || preg_match('/(?<![\w-])color-scheme:\s*(?:only\s+)?dark\b/i', $tema['css']) === 1){
				$temas[$publico]['css'] = "@media screen {\n".$tema['css']."\n}";
			}
		}
		$css = Array();
		foreach($temas as $publico => $tema){
			$css[] = isset($herdeiros[$publico]) && $tema['css'] !== ''
				? aparencia_css_estender($tema['css'], (string)$publico, $herdeiros[$publico]) : $tema['css'];
			if((string)$publico !== 'original') continue;
			// Junto do Original, o primeiro do catálogo: bem antes do CSS dos temas de projeto.
			foreach($herdeiros as $base => $publicos){
				$css[] = aparencia_controles_css_estender($base, $publicos);
				if(!isset($temas[$base])) $css[] = aparencia_css_estender(aparencia_base_css($base), $base, $publicos, false);
			}
		}
		return array_values(array_filter($css, 'strlen'));
	}
}

if(!function_exists('aparencia_css_tokens')){
	/**
	 * Variáveis que o tema define nas regras só de escopo, na tela: [nome => valor]. `$css` já validado. A última regra vence,
	 * mas `:where(html[...])` tem especificidade zero: só vale para a variável que nenhuma regra normal define.
	 */
	function aparencia_css_tokens($css, $idPublico, $contextoTema = 'admin'){
		$tokens = Array(Array(), Array());
		$ler = function($css) use (&$ler, &$tokens, $idPublico, $contextoTema){
			foreach(aparencia_css_blocos($css) as $bloco){
				if(preg_match('/^@media\s+screen$/iD', $bloco[0]) === 1) $ler($bloco[1]);
				else if(aparencia_css_so_escopo($bloco[0], $idPublico, $contextoTema)){
					// Numa lista vale o seletor mais específico: basta um fora do `:where()`.
					$normal = preg_match('/(?:^|,)\s*html\[/i', $bloco[0]);
					foreach(aparencia_css_partir($bloco[1], ';') as $declaracao){
						list($nome, $valor) = array_map('trim', explode(':', $declaracao, 2));
						if(strncmp($nome, '--', 2) === 0) $tokens[$normal][$nome] = $valor;
					}
				}
			}
		};
		$ler($css);
		return $tokens[1] + $tokens[0];
	}
}

if(!function_exists('aparencia_miniatura_estilo')){
	/**
	 * Variáveis `--mini-*` do cartão em Personalizações, com as cores do tema, prontas para um atributo `style`. '' nos temas
	 * do Core, cujas cores estão no HTML do cartão, e fora do catálogo.
	 */
	function aparencia_miniatura_estilo($idPublico){
		$css = aparencia_catalogo()[$idPublico]['css'] ?? '';
		if(strpos((string)$idPublico, ':') === false || $css === '') return '';
		$tokens = aparencia_css_tokens($css, $idPublico);
		$estilo = '';
		foreach(aparencia_miniatura_papeis() as $mini => $papel){
			$cor = isset($tokens[$papel]) ? aparencia_cor_concreta($tokens[$papel], $tokens) : null;
			$estilo .= '--mini-'.$mini.':'.($cor ?? aparencia_papeis_padrao()[$papel]).';';
		}
		return htmlspecialchars($estilo, ENT_QUOTES, 'UTF-8');
	}
}

// =========================== Catálogo

if(!function_exists('aparencia_catalogo_montar')){
	/**
	 * Função pura: linhas do banco -> temas utilizáveis no contexto. No `admin` o Original vem primeiro; no `site` não há Original
	 * e só vale tema com linha base, onde o contexto está escrito.
	 *
	 * Linha do Core marcada com `project` foi tomada por um projeto: não vale, nem como base nem como parcela. Base
	 * inativa, tomada ou de outro contexto também impede que a parcela de idioma apareça como tema exclusivo.
	 *
	 * @param array      $linhas    `origem` (base|idioma), owner, id, name, contexts, status, project, css.
	 * @param array|null $recusados Preenchido com [id público => motivo] dos temas fora do escopo.
	 * @param string     $contextoTema `admin` ou `site`.
	 * @return array [id público => ['id', 'nome', 'css']]; no `admin`, vazio quando o Original não está disponível.
	 */
	function aparencia_catalogo_montar(array $linhas, &$recusados = null, $contextoTema = 'admin'){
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
				$ambos = in_array('admin', $contextos, true) && in_array('site', $contextos, true);
				if($ativa && $ambos) $recusados[$publico] = 'contexto';
				$bases[$publico] = $item + Array('valida' => $ativa && !$ambos && in_array($contextoTema, $contextos, true));
			} else if($ativa){
				$parcelas[$publico] = $item;
			}
		}

		$temas = Array();
		foreach($bases + $parcelas as $publico => $ignorado){
			$publico = (string)$publico;
			$base = $bases[$publico] ?? null;
			$parcela = $parcelas[$publico] ?? null;
			if($base === null ? $contextoTema === 'site' : !$base['valida']) continue;

			$css = Array();
			if(strlen($base['css'] ?? '') + strlen($parcela['css'] ?? '') > APARENCIA_CSS_LIMITE){ $recusados[$publico] = 'tamanho'; continue; }
			foreach(Array($base, $parcela) as $parte){
				if($parte === null || trim($parte['css']) === '') continue;
				$motivo = aparencia_css_recusa($parte['css'], $publico, $limpo, $contextoTema);
				if($motivo !== null){ $recusados[$publico] = $motivo; continue 2; }
				if($limpo !== '') $css[] = $limpo;
			}
			$nome = ($parcela['nome'] ?? '') !== '' ? $parcela['nome'] : ($base['nome'] ?? '');
			// Exclusivo de um idioma precisa se bastar; e tema sem regra nenhuma só faz sentido como Original.
			if($nome === '' || (!$css && ($publico !== 'original' || $contextoTema === 'site'))) continue;
			$temas[$publico] = Array('id' => $publico, 'nome' => $nome, 'css' => implode("\n", $css));
		}

		uksort($temas, function($a, $b){
			return ((strpos($a, ':') !== false) <=> (strpos($b, ':') !== false)) ?: strcmp($a, $b);
		});
		if($contextoTema === 'site') return $temas;
		// O Original é o caminho de volta: sem ele não há seletor nem tema.
		if(!isset($temas['original'])) return Array();
		$original = $temas['original'];
		unset($temas['original']);
		return Array('original' => $original) + $temas;
	}
}

if(!function_exists('aparencia_catalogo')){
	/** Temas do contexto admin no idioma informado (padrão: o da requisição); vazio com o recurso desligado. */
	function aparencia_catalogo($idioma = null){
		return aparencia_ativa() ? aparencia_catalogo_ler($idioma) : Array();
	}
}

if(!function_exists('aparencia_catalogo_ler')){
	/** Lê e monta o catálogo do idioma, sem olhar a flag. Uma consulta por requisição e idioma. */
	function aparencia_catalogo_ler($idioma = null){
		global $_GESTOR;
		$idioma = (string)($idioma ?? ($_GESTOR['linguagem-codigo'] ?? 'pt-br'));
		if(isset($_GESTOR['aparencias-cache'][$idioma])) return $_GESTOR['aparencias-cache'][$idioma];

		$temas = Array();
		if(function_exists('banco_sql')){
			try {
				// Sem a tabela a consulta falha, fica registrada no log e o painel segue como sempre.
				$linhas = banco_sql("SELECT 'base' AS origem, owner, id, name, contexts, status, project,"
					." CASE WHEN status='A' AND contexts<>'site' THEN css ELSE NULL END AS css FROM themes"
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

if(!function_exists('aparencia_catalogo_limitar')){
	/**
	 * REQ-436: teto de peso da folha do painel. Função pura sobre o catálogo: enquanto o CSS que sairia passar do limite, tira temas de
	 * projeto a partir do fim. Os do Core (o Original e as bases de quem herda) e os de `$manter` nunca saem.
	 *
	 * @return array ['temas' => catálogo que coube, 'css' => aparencia_folha_montar() dele, 'fora' => ids que saíram, 'tamanho' => bytes]
	 */
	function aparencia_catalogo_limitar(array $temas, array $manter = Array(), $limite = APARENCIA_CSS_LIMITE_TOTAL){
		$candidatos = Array();
		foreach(array_reverse(array_map('strval', array_keys($temas))) as $id) if(strpos($id, ':') !== false && !in_array($id, $manter, true)) $candidatos[] = $id;
		$tirar = function($quantos) use ($temas, $candidatos){
			$fora = array_slice($candidatos, 0, $quantos);
			$ficam = array_diff_key($temas, array_flip($fora));
			$css = aparencia_folha_montar($ficam);
			// O que vai para a página: a folha de iframe conta sempre, e as fontes já com a raiz da instalação.
			$tamanho = strlen(aparencia_css_enderecos(implode("\n", array_merge(Array(aparencia_iframe_css($ficam)), $css))));
			return Array('temas' => $ficam, 'css' => $css, 'fora' => $fora, 'tamanho' => $tamanho);
		};
		$resultado = $tirar(0);
		if($resultado['tamanho'] <= $limite || !$candidatos) return $resultado;
		// Tirar mais um nunca aumenta a folha: busca binária pela menor retirada que cabe. Se nem todas bastam, saem todas.
		$menos = 1; $mais = count($candidatos);
		$resultado = $tirar($mais);
		while($menos < $mais){
			$meio = intdiv($menos + $mais, 2);
			$tentativa = $tirar($meio);
			if($tentativa['tamanho'] <= $limite){ $mais = $meio; $resultado = $tentativa; }
			else $menos = $meio + 1;
		}
		return $resultado;
	}
}

if(!function_exists('aparencia_catalogo_pagina')){
	/** O catálogo desta resposta, dentro do teto (aparencia_catalogo_limitar()). Calculado e registrado no log uma vez por requisição. */
	function aparencia_catalogo_pagina(array $manter = Array()){
		global $_GESTOR;
		$temas = aparencia_catalogo();
		$manter = array_values(array_unique($manter));
		$cache = $_GESTOR['aparencias-pagina-cache'] ?? null;
		if($cache !== null && $cache['manter'] === $manter && $cache['catalogo'] === $temas) return $cache['pagina'];
		$pagina = aparencia_catalogo_limitar($temas, $manter);
		if($pagina['fora']){
			error_log('APARENCIAS: a folha dos temas passa de '.(int)(APARENCIA_CSS_LIMITE_TOTAL / 1024).' KB; fora desta página: '.implode(', ', $pagina['fora']));
		}
		$_GESTOR['aparencias-pagina-cache'] = Array('manter' => $manter, 'catalogo' => $temas, 'pagina' => $pagina);
		return $pagina;
	}
}

if(!function_exists('aparencia_ids_permitidos')){
	/** Valores aceitos na gravação de `admin_appearance` (ver `opcoes` em usuario_preferencias_catalogo()). */
	function aparencia_ids_permitidos(){
		return array_map('strval', array_keys(aparencia_catalogo()));
	}
}

if(!function_exists('aparencia_padrao')){
	/** Tema de quem não escolheu: o da configuração da instalação, depois `ADMIN_APPEARANCE_DEFAULT`, depois Original. Fora do catálogo não vale. */
	function aparencia_padrao($usuarioId = null){
		if(aparencia_ativa($usuarioId)) foreach(Array(aparencia_config_painel($usuarioId)['padrao'], trim((string)($_ENV['ADMIN_APPEARANCE_DEFAULT'] ?? ''))) as $padrao){
			if($padrao !== null && isset(aparencia_catalogo()[$padrao])) return $padrao;
		}
		return 'original';
	}
}

if(!function_exists('aparencia_estado')){
	/**
	 * Escolha resolvida e opções, ou null com a flag desligada, sem usuário ou sem catálogo. Serve ao endpoint, que não
	 * tem página; as telas usam aparencia_pagina_estado().
	 *
	 * @param int|null $contaDaConfig Só a recusa informa: lê a configuração da instalação antes de `usuario-id` existir.
	 * @return array|null ['atual' => id público em uso, 'padrao' => id público, 'opcoes' => [['id', 'nome'], ...]]. Com o endereço
	 *   de emergência, `atual` é o Original e `salva` traz a escolha que continua gravada.
	 */
	function aparencia_estado($usuarioId = null, $contaDaConfig = null){
		if(!aparencia_ativa($contaDaConfig)) return null;
		$usuarioId = $usuarioId === null ? usuario_preferencias_usuario_id() : (int)$usuarioId;
		if($usuarioId <= 0) return null;
		$temas = aparencia_catalogo();
		if(!$temas) return null;
		$escolha = usuario_preferencias_carregar($usuarioId)[USUARIO_APARENCIA_CHAVE] ?? null;
		$padrao = aparencia_padrao($contaDaConfig);
		$atual = $escolha !== null && isset($temas[$escolha]) ? $escolha : $padrao;
		$opcoes = Array();
		foreach(aparencia_catalogo_pagina(Array($atual, $padrao))['temas'] as $tema) $opcoes[] = Array('id' => $tema['id'], 'nome' => $tema['nome']);
		$estado = Array(
			'atual' => $atual,
			'padrao' => $padrao,
			'opcoes' => $opcoes,
		);
		if(aparencia_emergencia()){
			$estado['salva'] = $estado['atual'];
			$estado['atual'] = 'original';
		}
		return $estado;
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
	 * zero: o CSS da página que já pinta o <body> (como o do gerenciador de arquivos) vence. A fonte só muda nos temas de
	 * `$temas` (o catálogo) que definem `--c2fc-fonte-painel`, como na casca do painel.
	 */
	function aparencia_iframe_css(array $temas = Array()){
		$fontes = '';
		foreach($temas as $publico => $tema){
			if(strpos($tema['css'], '--c2fc-fonte-painel') !== false) $fontes .= "\n".':where(:root[data-c2f-appearance="'.$publico.'"] > body) { font-family: var(--c2fc-fonte-painel); }';
		}
		return ':where(:root[data-c2f-appearance]:not([data-c2f-appearance="original"]) > body) { background-color: var(--c2fc-fundo); color: var(--c2fc-tx); }'.$fontes;
	}
}

if(!function_exists('aparencia_html_aplicar')){
	/** Escreve o atributo do contexto (`data-c2f-appearance`, no painel) na tag <html>, no lugar do valor que o layout já trouxer. */
	function aparencia_html_aplicar($html, $idPublico, &$aplicado = null, $contextoTema = 'admin'){
		$aplicado = false;
		if(!is_string($html)) return $html;
		$nome = aparencia_atributo($contextoTema);
		$atributo = ' '.$nome.'="'.htmlspecialchars($idPublico, ENT_QUOTES, 'UTF-8').'"';
		return preg_replace_callback('/<html\b[^>]*>/i', function($m) use ($nome, $atributo, &$aplicado){
			$aplicado = true;
			$tag = preg_replace('/\s'.$nome.'(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/i', '', $m[0]);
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
		// Endereço de emergência: a troca de tema na tela precisa saber qual escolha continua gravada.
		if(isset($estado['salva'])) $pagina = preg_replace('/<html\b/i', '$0 data-c2f-aparencia-salva="'.$estado['salva'].'"', $pagina, 1);
		$_GESTOR['pagina'] = $pagina;
		$_GESTOR['aparencia-aplicada'] = $estado['atual'];

		// Os mesmos temas de `opcoes`: o que ficou fora do teto não é oferecido nem emitido.
		$folha = aparencia_catalogo_pagina(Array($estado['salva'] ?? $estado['atual'], $estado['padrao']));
		$css = $folha['css'];
		if(!$css) return;
		if(!empty($_GESTOR['aparencia-iframe'])) array_unshift($css, aparencia_iframe_css($folha['temas']));
		if(!isset($_GESTOR['css-fim']) || !is_array($_GESTOR['css-fim'])) $_GESTOR['css-fim'] = Array();
		$_GESTOR['css-fim'][] = '<style data-c2f-css-role="appearance">'."\n".aparencia_css_enderecos(implode("\n", $css))."\n".'</style>';
	}
}

// =========================== Acesso público (REQ-428)
//
// Telas de login, recuperação de senha e segundo fator: o layout delas traz o seletor entre `<!-- aparencia-acesso < -->` e
// `<!-- aparencia-acesso > -->`, e é essa a marca de adesão. A escolha é do navegador (cookie com um de três valores) e nunca
// se mistura com a preferência da conta: aqui não se lê nem se grava `admin_appearance`, nem com alguém autenticado.

if(!function_exists('aparencia_acesso_ativa')){
	/** As duas flags do .env ligadas, fora do canal distribuído. Sem consulta. */
	function aparencia_acesso_ativa(){
		global $_GESTOR;
		foreach(Array('ADMIN_APPEARANCE_ENABLED', 'ACCESS_APPEARANCE_ENABLED') as $flag){
			if(!filter_var($_ENV[$flag] ?? false, FILTER_VALIDATE_BOOLEAN)) return false;
		}
		return empty($_GESTOR['distributed-context']) && empty($_GESTOR['distributed-frame']);
	}
}

if(!function_exists('aparencia_acesso_temas')){
	/** Claro e Escuro do Core disponíveis para o visitante: [id => CSS validado]. Vazio = sem seletor. Tema de projeto não entra. */
	function aparencia_acesso_temas(){
		if(!aparencia_acesso_ativa() || aparencia_config_obter()['ativa'] === false || !function_exists('banco_sql')) return Array();
		try {
			$linhas = banco_sql("SELECT 'base' AS origem, owner, id, name, contexts, css, status, project FROM themes WHERE owner='core' AND id IN ('original','light','dark')");
		} catch(\Throwable $e){
			return Array();
		}
		$temas = aparencia_catalogo_montar((array)$linhas);
		unset($temas['original']);
		return array_map(function($tema){ return $tema['css']; }, $temas);
	}
}

if(!function_exists('aparencia_acesso_escolha')){
	/** Valor do cookie do visitante, se for um dos disponíveis; senão, Original. */
	function aparencia_acesso_escolha(array $temas){
		global $_CONFIG;
		$valor = $_COOKIE[$_CONFIG['cookie-access-appearance'] ?? ''] ?? null;
		return is_string($valor) && isset($temas[$valor]) ? $valor : 'original';
	}
}

if(!function_exists('aparencia_acesso_ponte_css')){
	/**
	 * Só a parte do controles.css que liga as utilities do Tailwind aos papéis: os valores de `:root` e as regras de
	 * `data-c2f-area-tema`. A folha inteira alcançaria os campos da tela também no Original.
	 */
	function aparencia_acesso_ponte_css(){
		$tema = ':root:where([data-c2f-appearance]:not([data-c2f-appearance="original"]))';
		$css = '';
		foreach(aparencia_css_blocos(aparencia_controles_css()) as $bloco){
			list($preludio, $corpo) = $bloco;
			if($preludio === ':root' || $preludio === $tema || (strncmp($preludio, $tema, strlen($tema)) === 0 && strpos($preludio, '[data-c2f-area-tema]') !== false)){
				$css .= $preludio.' { '.$corpo." }\n";
			}
		}
		return $css;
	}
}

if(!function_exists('gestor_pagina_aparencia_acesso')){
	/**
	 * Com o recurso desligado, o trecho do seletor sai do layout e a página fica como sempre foi. Ligado, a escolha do visitante
	 * vai no <html> antes da pintura e as folhas do Claro e do Escuro acompanham a página, para a troca não recarregar o formulário.
	 */
	function gestor_pagina_aparencia_acesso(){
		global $_GESTOR, $_CONFIG;
		$pagina = $_GESTOR['pagina'] ?? null;
		if(!is_string($pagina) || strpos($pagina, '<!-- aparencia-acesso < -->') === false) return;

		$temas = !empty($_GESTOR['aparencia-aplicada']) || aparencia_html_suportado($pagina) ? Array() : aparencia_acesso_temas();
		$atual = aparencia_acesso_escolha($temas);
		if($temas) $pagina = aparencia_html_aplicar($pagina, $atual, $aplicado);
		$ativo = $temas && $aplicado;
		$pagina = preg_replace_callback('~(\r?\n[ \t]*)?<!-- aparencia-acesso < -->(.*?)<!-- aparencia-acesso > -->~s', function($m) use ($ativo, $temas, $atual){
			global $_GESTOR, $_CONFIG;
			if(!$ativo) return '';
			$html = $m[2];
			foreach(Array('light', 'dark') as $id){
				if(!isset($temas[$id])) $html = preg_replace('~\s*<label\b[^>]*\sdata-acesso-opcao="'.$id.'".*?</label>~s', '', $html);
			}
			return $m[1].strtr($html, Array(
				' value="'.$atual.'"' => ' value="'.$atual.'" checked',
				'#acesso-cookie#' => htmlspecialchars((string)$_CONFIG['cookie-access-appearance'], ENT_QUOTES, 'UTF-8'),
				'#acesso-caminho#' => htmlspecialchars((string)($_GESTOR['url-raiz-sem-lang'] ?? '/'), ENT_QUOTES, 'UTF-8'),
			));
		}, $pagina);
		if($pagina === null) return;
		if(!$ativo){ $_GESTOR['pagina'] = $pagina; return; }

		$_GESTOR['pagina'] = preg_replace('/<body\b/i', '$0 data-c2f-area-tema', $pagina, 1);
		foreach(Array('css-fim', 'javascript') as $lista) if(!isset($_GESTOR[$lista]) || !is_array($_GESTOR[$lista])) $_GESTOR[$lista] = Array();
		$_GESTOR['css-fim'][] = '<style data-c2f-css-role="appearance">'."\n".aparencia_acesso_ponte_css().aparencia_css_enderecos(implode("\n", $temas))."\n".'</style>';
		$_GESTOR['css-fim'][] = recursos_tag_css('global/acesso-aparencia.css', gestor_asset_version('global'));
		$_GESTOR['javascript'][] = recursos_tag_js('global/acesso-aparencia.js', gestor_asset_version('global'));

		// O HTML depende do cookie: nenhum cache compartilhado pode entregar a escolha de um visitante a outro.
		if(!headers_sent()){
			header('Vary: Cookie', false);
			if(!preg_grep('/^Cache-Control:/i', headers_list())) header('Cache-Control: private, no-cache');
		}
	}
}

// =========================== Telas de recusa (REQ-445)
//
// "Sessão expirada" e "acesso recusado" são respostas 403 montadas em gestor.php, sem layout. A recusa já está decidida quando
// chega aqui: isto só pinta o HTML. Sem tema em uso, ou com qualquer erro no caminho, ele volta como veio.

if(!function_exists('aparencia_recusa_conta')){
	/**
	 * Conta autenticada na recusa, ou 0. A de CSRF acontece antes de gestor_permissao_token(), que renova e apaga sessões: aqui as
	 * conferências de assinatura, código, validade, conta e titular são feitas só com leitura. Serve só para escolher cores.
	 */
	function aparencia_recusa_conta(){
		global $_GESTOR, $_CONFIG;
		if(isset($_GESTOR['usuario-id'])) return (int)$_GESTOR['usuario-id'];
		$jwt = $_COOKIE[$_CONFIG['cookie-authname'] ?? ''] ?? null;
		if(!is_string($jwt) || substr_count($jwt, '.') !== 2 || !function_exists('gestor_permissao_validar_jwt')) return 0;
		$chave = @file_get_contents($_GESTOR['openssl-path'].'privada.key');
		$sessao = $chave ? gestor_permissao_validar_jwt(Array('token' => $jwt, 'chavePrivada' => $chave, 'chavePrivadaSenha' => $_CONFIG['openssl-password'])) : false;
		if(!$sessao) return 0;
		$linha = banco_sql("SELECT id_usuarios, pubIDValidation, expiration, data_criacao FROM usuarios_tokens WHERE pubID='".banco_escape_field($sessao)."'")[0] ?? null;
		if(!$linha || !hash_equals((string)$linha['pubIDValidation'], hash_hmac($_CONFIG['usuario-hash-algo'], $sessao, $_CONFIG['usuario-hash-password']))) return 0;
		$fim = (int)$linha['expiration'] ?: (int)strtotime((string)$linha['data_criacao']) + (int)$_CONFIG['session-garbagetime'];
		if($fim <= time()) return 0;
		$conta = (int)$linha['id_usuarios'];
		gestor_incluir_biblioteca('usuario');
		return gestor_conta_ativa($conta) && !usuario_hierarquia_bloqueado($conta) ? $conta : 0;
	}
}

if(!function_exists('aparencia_recusa_html')){
	/**
	 * A mesma decisão das outras telas. Com conta, a do painel: a preferência dela, e o cookie do visitante não conta. Sem conta, a
	 * de `/signin/`: o Claro ou o Escuro do cookie, se estiver disponível; sem um dos dois no cookie, nenhuma consulta.
	 *
	 * @param string $html Documento completo da recusa.
	 * @return string O mesmo documento, com o tema quando houver um em uso.
	 */
	function aparencia_recusa_html($html){
		global $_GESTOR, $_BANCO;
		if(!aparencia_env_ligada() || !empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame'])) return $html;
		ob_start(); // aviso do PHP não pode sair antes da recusa
		$contador = $_BANCO['distribuido-stats'] ?? null; // vira cabeçalho em desenvolvimento, e os da recusa não mudam
		try {
			$conta = aparencia_recusa_conta();
			if($conta > 0){
				$id = aparencia_estado($conta, $conta)['atual'] ?? 'original';
				$css = $id === 'original' ? '' : (string)(aparencia_catalogo()[$id]['css'] ?? '');
			} else {
				$temas = aparencia_acesso_escolha(Array('light' => '', 'dark' => '')) === 'original' ? Array() : aparencia_acesso_temas();
				$id = aparencia_acesso_escolha($temas);
				$css = $temas[$id] ?? '';
			}
			if($css === '') return $html;

			$novo = aparencia_html_aplicar($html, $id, $aplicado);
			$cabeca = is_string($novo) ? strpos($novo, '</head>') : false;
			if(!$aplicado || $cabeca === false) return $html;
			$novo = substr_replace($novo, '<style data-c2f-css-role="appearance">'."\n".aparencia_acesso_ponte_css().aparencia_css_enderecos($css)."\n".'</style>'
				.recursos_tag_css('global/acesso-aparencia.css', gestor_asset_version('global')), $cabeca, 0);
			// Sem `--c2fc-acao-sobre` no tema, o texto do botão é o branco que o HTML da recusa já traz.
			$sobre = isset(aparencia_css_tokens($css, $id)['--c2fc-acao-sobre']) ? 'acao-sobre' : '';
			return substr_replace($novo, '<html data-c2f-recusa="'.$sobre.'"', strpos($novo, '<html'), 5);
		} catch(\Throwable $e){
			error_log('APARENCIAS: recusa sem tema: '.$e->getMessage());
			return $html;
		} finally {
			ob_end_clean();
			$_BANCO['distribuido-stats'] = $contador;
		}
	}
}

// =========================== Tema do site (REQ-430)
//
// Páginas públicas cujo layout declara `data-c2f-site-tema="1"` no <html>. Nada aqui depende do painel: outra flag
// (`SITE_THEME_ENABLED`), outro atributo (`data-c2f-site-theme`), outras variáveis (`--c2fs-*`) e outra folha
// (`data-c2f-css-role="site-theme"`), só com o tema em uso. Contrato do CSS, para qualquer dono:
//   html[data-c2f-site-theme="ficticio:marca"] { --c2fs-primaria: #123; --tema-ficticio--marca-x: 1px; color-scheme: light; }
//   html[data-c2f-site-theme="ficticio:marca"] .tema-ficticio--marca-selo { border-color: var(--c2fs-borda); }
// Sem tema definido, ou com um que não vale, a página sai como o projeto a fez: sem atributo e sem folha.

// Prévia de página pública: parâmetro da URL e validade do token, em segundos.
if(!defined('APARENCIA_SITE_PREVIA_PARAMETRO')) define('APARENCIA_SITE_PREVIA_PARAMETRO', 'c2f-site-previa');
if(!defined('APARENCIA_SITE_PREVIA_VALIDADE')) define('APARENCIA_SITE_PREVIA_VALIDADE', 15 * 60);

if(!function_exists('aparencia_site_tokens')){
	/** Variáveis públicas do tema do site: [nome => ['grupo', 'tipo']], tipo = cor|sombra|comprimento|largura|fonte. */
	function aparencia_site_tokens(){
		static $tokens = null;
		if($tokens !== null) return $tokens;
		$grupos = Array(
			'marca' => Array('cor' => 'primaria primaria-hover primaria-sobre secundaria secundaria-hover secundaria-sobre acento'),
			'superficies' => Array('cor' => 'fundo secao-alt superficie superficie-elevada borda borda-forte'),
			'cabecalho-rodape' => Array('cor' => 'header-bg header-tx footer-bg footer-tx'),
			'textos' => Array('cor' => 'tx-titulo tx-corpo tx-suave link'),
			'tipografia' => Array('fonte' => 'fonte-titulo fonte-corpo'),
			'geometria' => Array('comprimento' => 'raio-botao raio-card raio-input', 'largura' => 'largura-max', 'sombra' => 'sombra-card sombra-elevada'),
		);
		$tokens = Array();
		foreach($grupos as $grupo => $tipos) foreach($tipos as $tipo => $nomes) foreach(explode(' ', $nomes) as $nome){
			$tokens['--c2fs-'.$nome] = Array('grupo' => $grupo, 'tipo' => $tipo);
		}
		return $tokens;
	}
}

if(!function_exists('aparencia_site_ativa')){
	/** O tema do site está ligado? A flag do .env desligada vence tudo, sem consulta; ligada, a configuração ainda pode desligar. */
	function aparencia_site_ativa(){
		global $_GESTOR;
		return aparencia_env_ligada('site') && empty($_GESTOR['distributed-context']) && empty($_GESTOR['distributed-frame'])
			&& aparencia_config_ler()['ativa_site'] !== false;
	}
}

if(!function_exists('aparencia_site_linhas_montar')){
	/** Executa a consulta e monta os temas do site. Sem a tabela, ou com erro, nenhum. */
	function aparencia_site_linhas_montar($sql){
		if(!function_exists('banco_sql')) return Array();
		try {
			$temas = aparencia_catalogo_montar((array)banco_sql($sql), $recusados, 'site');
		} catch(\Throwable $e){
			return Array();
		}
		foreach($recusados as $id => $motivo) error_log('APARENCIAS: tema do site "'.$id.'" recusado ('.$motivo.'): '.aparencia_css_recusa_texto($motivo, (string)$id, 'site'));
		return $temas;
	}
}

if(!function_exists('aparencia_site_catalogo_ler')){
	/** Temas do contexto `site` no idioma, sem olhar a flag: [id público => ['id', 'nome', 'css']]. Uma consulta por requisição e idioma. */
	function aparencia_site_catalogo_ler($idioma = null){
		global $_GESTOR;
		$idioma = (string)($idioma ?? ($_GESTOR['linguagem-codigo'] ?? 'pt-br'));
		if(isset($_GESTOR['aparencias-site-cache'][$idioma])) return $_GESTOR['aparencias-site-cache'][$idioma];
		return $_GESTOR['aparencias-site-cache'][$idioma] = !function_exists('banco_escape_field') ? Array() : aparencia_site_linhas_montar(
			"SELECT 'base' AS origem, owner, id, name, contexts, status, project, css FROM themes WHERE status='A' AND contexts LIKE '%site%'"
			." UNION ALL SELECT 'idioma', l.owner, l.id, l.name, NULL, l.status, l.project, l.css FROM themes_languages l"
			." INNER JOIN themes t ON t.owner=l.owner AND t.id=l.id AND t.status='A' AND t.contexts LIKE '%site%'"
			." WHERE l.status='A' AND l.language='".banco_escape_field($idioma)."'");
	}
}

if(!function_exists('aparencia_site_catalogo')){
	/** O mesmo de aparencia_site_catalogo_ler(); vazio com o recurso desligado. */
	function aparencia_site_catalogo($idioma = null){
		return aparencia_site_ativa() ? aparencia_site_catalogo_ler($idioma) : Array();
	}
}

if(!function_exists('aparencia_site_tema')){
	/** Um tema do site no idioma da requisição (['id', 'nome', 'css']) ou null. A página pública lê e valida só o que vai usar. */
	function aparencia_site_tema($idPublico){
		global $_GESTOR;
		if(!is_string($idPublico) || preg_match('/^(?:([a-z0-9-]{1,64}):)?([a-z0-9-]{1,100})$/D', $idPublico, $m) !== 1) return null;
		$idioma = (string)($_GESTOR['linguagem-codigo'] ?? 'pt-br');
		if(isset($_GESTOR['aparencias-site-cache'][$idioma])) return $_GESTOR['aparencias-site-cache'][$idioma][$idPublico] ?? null;
		if(!isset($_GESTOR['aparencias-site-temas'][$idioma][$idPublico])){
			$onde = " WHERE status='A' AND owner='".($m[1] !== '' ? $m[1] : 'core')."' AND id='".$m[2]."'";
			$_GESTOR['aparencias-site-temas'][$idioma][$idPublico] = !function_exists('banco_escape_field') ? Array() : aparencia_site_linhas_montar(
				"SELECT 'base' AS origem, owner, id, name, contexts, status, project, css FROM themes".$onde
				." UNION ALL SELECT 'idioma', owner, id, name, NULL, status, project, css FROM themes_languages".$onde." AND language='".banco_escape_field($idioma)."'");
		}
		return $_GESTOR['aparencias-site-temas'][$idioma][$idPublico][$idPublico] ?? null;
	}
}

if(!function_exists('aparencia_site_padrao')){
	/** Tema padrão do site: o gravado no banco (vazio = sem tema), depois `SITE_THEME_DEFAULT`, depois '' (o visual próprio do projeto). */
	function aparencia_site_padrao(){
		if(!aparencia_site_ativa()) return '';
		foreach(Array(aparencia_config_ler()['padrao_site'], trim((string)($_ENV['SITE_THEME_DEFAULT'] ?? ''))) as $padrao){
			if($padrao === '') return '';
			if($padrao !== null && aparencia_site_tema($padrao) !== null) return $padrao;
		}
		return '';
	}
}

if(!function_exists('aparencia_site_resolver')){
	/**
	 * Tema desta página: prévia autenticada -> `$_GESTOR['pagina#tema-site']` -> padrão gravado -> `SITE_THEME_DEFAULT` -> ''.
	 * `pagina#tema-site` é o gancho para tema por página, que nada preenche hoje: um id, ou '' para a página ficar sem tema.
	 * Candidato que não vale cede a vez ao seguinte.
	 */
	function aparencia_site_resolver(){
		global $_GESTOR;
		$previa = (string)($_GESTOR['aparencia-site-previa']['tema'] ?? '');
		if($previa !== '' && aparencia_site_tema($previa) !== null) return $previa;
		if(!aparencia_site_ativa()) return '';
		$pagina = $_GESTOR['pagina#tema-site'] ?? null;
		if($pagina === '' || ($pagina !== null && aparencia_site_tema($pagina) !== null)) return $pagina;
		return aparencia_site_padrao();
	}
}

if(!function_exists('aparencia_site_html_suportado')){
	/** A tag <html> do layout declara `data-c2f-site-tema="1"`? */
	function aparencia_site_html_suportado($html){
		return preg_match('/<html\b[^>]*>/i', (string)$html, $m) === 1
			&& preg_match('/\sdata-c2f-site-tema\s*=\s*(?:"1"|\'1\'|1(?=[\s>]))/i', $m[0]) === 1;
	}
}

if(!function_exists('gestor_pagina_aparencia_site')){
	/** Atributo no <html> e a folha do tema em uso, depois de todo o CSS da página. Chamada logo antes de gestor_pagina_css(). */
	function gestor_pagina_aparencia_site(){
		global $_GESTOR;
		$previa = !empty($_GESTOR['aparencia-site-previa']);
		if((!$previa && !aparencia_env_ligada('site')) || !is_string($_GESTOR['pagina'] ?? null)) return;
		if($previa) $_GESTOR['pagina'] = preg_replace('/<html\b/i', '$0 data-c2f-site-previa="1"', $_GESTOR['pagina'], 1);
		if(!aparencia_site_html_suportado($_GESTOR['pagina'])) return;
		$atual = aparencia_site_resolver();
		if($atual === '') return;
		$pagina = aparencia_html_aplicar($_GESTOR['pagina'], $atual, $aplicado, 'site');
		if(!$aplicado) return;
		$_GESTOR['pagina'] = $pagina;
		if(!isset($_GESTOR['css-fim']) || !is_array($_GESTOR['css-fim'])) $_GESTOR['css-fim'] = Array();
		$_GESTOR['css-fim'][] = '<style data-c2f-css-role="site-theme">'."\n".aparencia_css_enderecos(aparencia_site_tema($atual)['css'])."\n".'</style>';
	}
}

// ----- Prévia de página pública
//
// Um administrador vê a página real num iframe da mesma origem, sem a Editbar e com um tema ainda não publicado. O token vai na
// URL: `base64url(v1|expira|usuário|tema).hmac`, e a assinatura cobre também a sessão, o idioma e o caminho. Nada é gravado, e um token que
// não vale deixa a página como ela é para todo mundo. Independe de `SITE_THEME_ENABLED`.

if(!function_exists('aparencia_site_previa_assinar')){
	/**
	 * Assinatura do token, com chave derivada do segredo do servidor (`USUARIO_HASH_PASSWORD`). '' sem segredo ou sem sessão.
	 * `$idioma` nulo = o da requisição.
	 */
	function aparencia_site_previa_assinar($dados, $caminho, $idioma = null){
		global $_GESTOR, $_CONFIG;
		$segredo = (string)($_CONFIG['usuario-hash-password'] ?? '');
		$sessao = (string)($_GESTOR['session-id'] ?? '');
		return $segredo === '' || $sessao === '' ? '' : hash_hmac('sha256', $dados.'|'.$sessao.'|'.($idioma ?? ($_GESTOR['linguagem-codigo'] ?? 'pt-br')).'|'.$caminho, hash('sha256', 'c2f-site-previa|'.$segredo));
	}
}

if(!function_exists('aparencia_site_previa_url')){
	/**
	 * Endereço da prévia de uma página pública, na mesma origem, ou '' quando não dá para emitir (sem usuário autenticado, sem sessão,
	 * caminho ou tema inválido, canal distribuído). Quem chama já conferiu a própria permissão.
	 *
	 * @param string $caminho Caminho da página como em `paginas.caminho` (`/` é a inicial). Com um idioma ativo na frente (`en/sobre/`)
	 *   abre naquele idioma; sem ele, no idioma da requisição atual.
	 * @param string $tema    Id público de um tema ativo do site, ou '' para a página como está hoje.
	 */
	function aparencia_site_previa_url($caminho, $tema = ''){
		global $_GESTOR, $_CONFIG;
		$usuario = (int)($_GESTOR['usuario-id'] ?? 0);
		if($usuario <= 0 || !empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame'])) return '';
		if(!is_string($caminho) || !is_string($tema) || preg_match('~[\x00-\x20\x7f\\\\?#%:]|\.\.|//~', $caminho) === 1) return '';
		if($tema !== '' && aparencia_site_tema($tema) === null) return '';
		$partes = array_values(array_filter(explode('/', $caminho), 'strlen'));
		$raiz = (string)($_GESTOR['url-raiz'] ?? '/');
		$idiomas = (array)($_GESTOR['languages'] ?? Array());
		$idioma = (string)($_GESTOR['linguagem-codigo'] ?? 'pt-br');
		$explicito = $partes && in_array($partes[0], $idiomas, true);
		if($explicito) $idioma = array_shift($partes);
		else if(empty($_GESTOR['language-in-url'])){
			// Sem idioma no endereço o roteador usa o do cookie ou o padrão. Quando não é o desta requisição (AJAX de uma aba noutro idioma), ele vai no endereço.
			$cookie = $_COOKIE[$_CONFIG['cookie-language'] ?? ''] ?? null;
			$explicito = (in_array($cookie, $idiomas, true) ? $cookie : ($_GESTOR['linguagem-padrao'] ?? $idioma)) !== $idioma;
		}
		if($explicito) $raiz = (string)($_GESTOR['url-raiz-sem-lang'] ?? '/').$idioma.'/';
		$dados = 'v1|'.(time() + APARENCIA_SITE_PREVIA_VALIDADE).'|'.$usuario.'|'.$tema;
		$assinatura = aparencia_site_previa_assinar($dados, implode('/', $partes).'/', $idioma);
		if($assinatura === '') return '';
		return $raiz.($partes ? implode('/', array_map('rawurlencode', $partes)).'/' : '').'?'.APARENCIA_SITE_PREVIA_PARAMETRO.'='
			.rtrim(strtr(base64_encode($dados), '+/', '-_'), '=').'.'.$assinatura;
	}
}

if(!function_exists('aparencia_site_previa_validar')){
	/** ['usuario' => id, 'tema' => id público ou ''] de um token íntegro, no prazo, desta sessão, deste idioma e deste caminho; senão, null. Sem consulta. */
	function aparencia_site_previa_validar($token, $caminho){
		if(!is_string($token) || preg_match('/^([\w-]{8,400})\.([a-f0-9]{64})$/D', $token, $m) !== 1) return null;
		$dados = base64_decode(strtr($m[1], '-_', '+/'), true);
		if(!is_string($dados) || preg_match('/^v1\|(\d{1,12})\|(\d{1,12})\|([a-z0-9:-]*)$/D', $dados, $campos) !== 1) return null;
		$assinatura = aparencia_site_previa_assinar($dados, trim((string)$caminho, '/').'/');
		if($assinatura === '' || !hash_equals($assinatura, $m[2]) || (int)$campos[1] <= time()) return null;
		return Array('usuario' => (int)$campos[2], 'tema' => $campos[3]);
	}
}

if(!function_exists('aparencia_site_previa_cabecalhos')){
	/**
	 * Cabeçalhos da prévia. A instalação pode proibir qualquer moldura (X-Frame-Options ou `frame-ancestors` do CSP); aqui vale a
	 * mesma origem, e o resto do CSP configurado continua. CSP só de relatório não bloqueia e fica como está.
	 * O segundo CSP é um cabeçalho à parte: o navegador exige os dois, e ele barra o que a página enviaria (fetch, formulário, worker).
	 */
	function aparencia_site_previa_cabecalhos(){
		global $_CONFIG;
		$csp = empty($_CONFIG['security']['csp-report-only']) ? (string)($_CONFIG['security']['csp'] ?? '') : '';
		$csp = trim((string)preg_replace('/(?:^|;)\s*frame-ancestors\b[^;]*/i', '', $csp), '; ');
		return Array(
			'Cache-Control: no-store',
			'X-Robots-Tag: noindex, nofollow',
			'X-Frame-Options: SAMEORIGIN',
			'Content-Security-Policy: '.($csp !== '' ? $csp.'; ' : '')."frame-ancestors 'self'",
			"Content-Security-Policy: connect-src 'none'; form-action 'none'; worker-src 'none'",
		);
	}
}

if(!function_exists('aparencia_site_previa_iniciar')){
	/**
	 * Chamada pelo roteador numa página pública, antes do módulo dela. Sem o parâmetro não faz nada. Com um token válido, em iframe da
	 * mesma origem, guarda o tema em `aparencia-site-previa` e desliga a Editbar. A sessão só é consultada depois da assinatura.
	 */
	function aparencia_site_previa_iniciar($caminho){
		global $_GESTOR;
		unset($_GESTOR['aparencia-site-previa']);
		$token = $_GET[APARENCIA_SITE_PREVIA_PARAMETRO] ?? null;
		if($token === null || !empty($_GESTOR['distributed-context']) || !empty($_GESTOR['distributed-frame'])) return false;
		if(($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') !== 'iframe' || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin') return false;
		$previa = aparencia_site_previa_validar($token, $caminho);
		if($previa === null || !gestor_permissao_token() || (int)($_GESTOR['usuario-id'] ?? 0) !== $previa['usuario']) return false;
		$_GESTOR['aparencia-site-previa'] = $previa;
		$_GESTOR['site-toolbar-desabilitada'] = true;
		if(!headers_sent()){
			// O primeiro de cada nome troca o da instalação; o seguinte se soma.
			$enviados = Array();
			foreach(aparencia_site_previa_cabecalhos() as $cabecalho){
				$nome = strstr($cabecalho, ':', true);
				header($cabecalho, !isset($enviados[$nome]));
				$enviados[$nome] = true;
			}
		}
		return true;
	}
}

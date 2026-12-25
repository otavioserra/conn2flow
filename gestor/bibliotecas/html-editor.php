<?php

global $_GESTOR;

// req-112/req-113: a versão semântica abaixo é fallback. O cache-bust principal agora vem
// deterministicamente do manifesto de assets do diretório `interface`, cobrindo os TRÊS consumidores:
//   1. `interface/html-editor.js` no editor clássico (via gestor_pagina_javascript_incluir);
//   2. `dashboard/toolbar.js` da Editbar (via gestor_dashboard_toolbar em gestor.php);
//   3. `interface/html-editor.js` carregado sob demanda POR DENTRO da Editbar (via a variável JS
//      `gestor.htmlEditorVersao`).
// A rotina de assets atualiza a URL quando qualquer arquivo proprietário muda, sem bump manual.
$_GESTOR['biblioteca-html-editor']							=	Array(
	'versao' => gestor_asset_version('interface', '1.5.19'),
);

// ===== Funções auxiliares

/**
 * Publisher controles.
 *
 * Controles específicos do Publisher para o Editor HTML. Lida com a interface de variáveis.
 *
 * @param array $params Parâmetros da função.
 * @param array $params['publisher'] variáveis do publisher.
 */
function html_editor_publisher_controls($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;

	// ===== HTML Editor Publisher Controles
    $html_editor_publisher_controls = gestor_componente(Array(
		'id' => function_exists('interface_componente_variante')
			? interface_componente_variante('html-editor-publisher-controls')
			: 'html-editor-publisher-controls',
	));

	$alvo_atual = isset($alvo) ? $alvo : 'publisher';
	$tem_vinculo = isset($publisher) && is_array($publisher);

	// req-011 item 3: para o alvo publisher-highlights, sempre considerar com vínculo,
	// mesmo na tela de "Adicionar" onde `$target_variables` chega vazio (não há mapeamento
	// salvo no banco ainda). O JS preenche dinamicamente as variáveis ao selecionar o modelo
	// via `publisher_highlights_update_target_variables`. Sem essa flag, o container HTML
	// era removido pelo bloco `publisher-has-link` impedindo o mapeamento.
	// req-017 item 1: o alvo `menus` segue a mesma família de variáveis [[item#X]] e também
	// precisa exibir a aba de variáveis (com a lista fixa de variáveis do template de menu).
	// req-018: o alvo `galleries` segue a mesma família [[item#X]] (variáveis fixas de imagem).
	if($alvo_atual === 'publisher-highlights' || $alvo_atual === 'menus' || $alvo_atual === 'galleries' || $alvo_atual === 'forms'){
		$tem_vinculo = true;
	}

	if($tem_vinculo){
		// Variaveis globais alterar.

		$open = $_GESTOR['variavel-global']['open'];
		$close = $_GESTOR['variavel-global']['close'];
		$openText = $_GESTOR['variavel-global']['openText'];
		$closeText = $_GESTOR['variavel-global']['closeText'];

		if($alvo_atual === 'publisher-highlights' || $alvo_atual === 'menus' || $alvo_atual === 'galleries' || $alvo_atual === 'forms'){
			// req-004 item 7 / req-017 item 1 / req-018: variáveis do template seguem o padrão `[[item#NOME]]`.
			// Para `menus`/`galleries` a lista de variáveis é fixa (vinda de `*_variaveis_template()` via
			// `target_variables`); para `publisher-highlights` ela é dinâmica conforme o publicador.
			$template_map = [];
			if(isset($target_variables) && is_array($target_variables)){
				foreach($target_variables as $var){
					$var_id = is_array($var) ? ($var['id'] ?? '') : (string)$var;
					if($var_id === '') continue;
					// req-019 / DEC-031: variáveis globais (ex.: controles de galeria) usam o
					// placeholder [[var_id]] SEM o prefixo `item#`; as demais mantêm [[item#var_id]].
					$is_global = is_array($var) && !empty($var['global']);
					$variable_str = $is_global ? '[['.$var_id.']]' : '[[item#'.$var_id.']]';
					$template_map[] = [
						'id' => $var_id,
						'variable' => $variable_str,
						'label' => $var_id,
						'type' => 'text',
						'global' => $is_global,
					];
				}
			}

			$publisher_fields_schema = [
				'template_map' => $template_map,
				'fields' => [],
			];
		} else {
			// Filtrar campos do schema para remover formatação de variáveis do backend @[[...]]@ para frontend [[...]]
			$publisher_fields_schema = json_decode($publisher['fields_schema'] ?? '[]', true);

			if(isset($publisher_fields_schema['template_map'])){
				foreach($publisher_fields_schema['template_map'] as $key => $val){
					$publisher_fields_schema['template_map'][$key]['variable'] = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $val['variable']);
				}
			}
		}

		// Incluir variáveis JS do HTML Editor
    	gestor_js_variavel_incluir('html_editor',[
			'publisher_fields_schema' => $publisher_fields_schema,
		]);

		// Remover blocos desnecessários
		$cel_nome = 'publisher-no-link'; $html_editor_publisher_controls = modelo_tag_del($html_editor_publisher_controls,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
	} else {
		$cel_nome = 'publisher-has-link'; $html_editor_publisher_controls = modelo_tag_del($html_editor_publisher_controls,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
	}

	return $html_editor_publisher_controls;
}

/**
 * Versão do `@tailwindcss/browser` usada pelos editores (req-117).
 *
 * Um número só governa o iframe do editor clássico e a injeção na página pública da Editbar — os
 * dois têm de compilar com a MESMA versão do runtime, senão o CSS gravado por um difere do outro.
 *
 * @return string
 */
function html_editor_tailwind_browser_version(){
	$registro = html_editor_assets_registro();

	// O registro de assets externos é a fonte única da versão desde a req-156: era ele que decidia
	// de onde o arquivo vinha, mas o número ficava duplicado aqui. Duplicado, um dos dois envelhece.
	if(isset($registro['tailwindcss-browser']['versao'])) return (string)$registro['tailwindcss-browser']['versao'];

	return '4.3.0';
}

/**
 * Registro de assets externos, carregado sob demanda (req-156).
 *
 * @return array
 */
function html_editor_assets_registro(){
	global $_GESTOR;

	if(!function_exists('assets_externos_registro') && !empty($_GESTOR['bibliotecas-path'])){
		require_once($_GESTOR['bibliotecas-path'].'assets-externos.php');
	}

	return function_exists('assets_externos_registro') ? assets_externos_registro() : Array();
}


/**
 * Contrato de tema entregue ao Tailwind Browser (req-114, extraído em req-117).
 *
 * Em projetos, `contents/tailwindcss/browser-contract.css` prevalece sobre o contrato do core. O
 * arquivo traz o `@theme static` e NÃO precisa de `@import "tailwindcss"`: o runtime do browser
 * concatena os `<style type="text/tailwindcss">` e prefixa o import sozinho quando não encontra um.
 *
 * @return string CSS do contrato, ou string vazia quando não houver arquivo.
 */
function html_editor_tailwind_browser_contract(){
	global $_GESTOR;

	$rootPath = rtrim((string)($_GESTOR['ROOT_PATH'] ?? ''), '/\\') . DIRECTORY_SEPARATOR;
	$contractCandidates = [
		$rootPath . 'contents' . DIRECTORY_SEPARATOR . 'tailwindcss' . DIRECTORY_SEPARATOR . 'browser-contract.css',
		$rootPath . 'assets' . DIRECTORY_SEPARATOR . 'tailwindcss' . DIRECTORY_SEPARATOR . 'browser-contract.css',
	];

	foreach($contractCandidates as $contractPath){
		if(is_file($contractPath)) return (string)file_get_contents($contractPath);
	}

	return '';
}

/**
 * Orçamento de bytes do bloco `{{theme_tokens}}` (req-127).
 *
 * Um número só governa o extrator e os testes. O alvo do lote é 1,5 KB (~350 tokens) contra os 78 KB
 * do `browser-contract.css` do projeto `transformamp` — 98% de corte. O critério de aceite fixa o
 * teto duro em 2 KB, então o default fica com folga deliberada abaixo dele.
 *
 * @return int
 */
function html_editor_ia_tokens_tema_limite(){
	return 1500;
}

/**
 * Namespaces de tema do Tailwind v4 aceitos no bloco `{{theme_tokens}}` (req-127).
 *
 * A ordem é a de EMISSÃO no bloco e o desempate do round-robin do corte. Cor vem primeiro porque
 * é o token que a IA mais alucina quando não o recebe — o sintoma que abriu a req-127 é
 * `bg-red-600` genérico no lugar de `bg-mp-red`.
 *
 * O intake cita `--color-*`, `--font-*` e `--spacing-*`. Os demais entram porque também viram utility
 * com nome próprio no v4 (`--radius-*` → `rounded-*`, `--text-*` → `text-*`, `--shadow-*` →
 * `shadow-*`) e sem eles a IA escreve o valor arbitrário `rounded-[12px]` em vez do token da marca.
 * O custo é marginal: nos quatro contratos do ambiente local, nenhum desses namespaces passa de 10
 * declarações somadas.
 *
 * Ficam de fora de propósito os namespaces autorais que não viram classe (`--art-*` do
 * `transformamp`, por exemplo) e qualquer variável cujo valor seja um asset embutido — ver
 * `html_editor_ia_tokens_tema_valor_util()`.
 *
 * @return array
 */
function html_editor_ia_tokens_tema_namespaces(){
	return [
		'--color-',
		'--font-',
		'--spacing-',
		'--text-',
		'--radius-',
		'--shadow-',
		'--breakpoint-',
		'--container-',
		'--leading-',
		'--tracking-',
	];
}

/**
 * Decide se o VALOR de uma declaração de tema cabe no prompt (req-127).
 *
 * É aqui que mora a economia real. O `browser-contract.css` do `transformamp` tem 78 KB e 2.255
 * linhas, mas o bloco `@theme` dele são ~70 declarações: o peso está nas `--art-*-mask`, que carregam
 * SVG inteiro em `data:image/svg+xml` — uma só passa de 700 bytes e não ensina nada à IA, porque
 * máscara não vira utility.
 *
 * O corte é pela FORMA do valor, não pelo nome: contrato futuro que embuta asset cai na mesma regra
 * sem precisar de allowlist nova.
 *
 * @param string $valor valor da declaração, já sem o `;`.
 * @return bool
 */
function html_editor_ia_tokens_tema_valor_util($valor){
	$valor = trim((string)$valor);

	if($valor === '') return false;

	// Asset embutido: nunca vira utility e é o que estoura o orçamento.
	if(stripos($valor,'data:') !== false) return false;

	// `url()` curto (um webfont, por exemplo) passa; referência longa é o mesmo problema do data URI.
	if(stripos($valor,'url(') !== false && strlen($valor) > 80) return false;

	// Blindagem final contra valor longo de qualquer natureza (gradiente de várias paradas, filtro).
	if(strlen($valor) > 120) return false;

	return true;
}

/**
 * Recorta o conteúdo do primeiro bloco `@theme` / `@theme static` do contrato (req-127).
 *
 * A varredura conta chaves em vez de usar regex guloso: o bloco é plano hoje, mas um `@media`
 * aninhado dentro do tema faria um padrão do tipo `@theme[^}]*}` devolver metade do bloco em
 * silêncio, e o sintoma seria a paleta chegando pela metade na IA — sem erro em lugar nenhum.
 *
 * @param string $css CSS do contrato, já sem comentários.
 * @return string conteúdo interno do bloco, ou string vazia quando não houver `@theme`.
 */
function html_editor_ia_tokens_tema_bloco($css){
	$css = (string)$css;

	if(!preg_match('/@theme\b[^{]*\{/', $css, $m, PREG_OFFSET_CAPTURE)) return '';

	$inicio = $m[0][1] + strlen($m[0][0]);
	$nivel = 1;
	$total = strlen($css);

	for($i = $inicio; $i < $total; $i++){
		$c = $css[$i];
		if($c === '{'){ $nivel++; continue; }
		if($c !== '}') continue;
		$nivel--;
		if($nivel === 0) return substr($css, $inicio, $i - $inicio);
	}

	// Contrato com chave desbalanceada: devolve o que há a partir do `@theme` em vez de nada.
	return substr($css, $inicio);
}

/**
 * Lista os nomes de classe declarados nos blocos `@layer components` do contrato (req-127).
 *
 * Só o NOME importa para o prompt. As 137 classes do `transformamp` ocupam 2,4 KB como lista de
 * nomes e 1.873 linhas como CSS — e a IA não precisa saber o que `.tm-nav-link` faz, precisa saber
 * que ela existe e que é o jeito certo de marcar um link do menu.
 *
 * Pseudo-classes, pseudo-elementos e seletores compostos são reduzidos à classe raiz e deduplicados:
 * `.tm-nav-link::after` e `.tm-nav-link:hover` colapsam em `.tm-nav-link`.
 *
 * @param string $css CSS do contrato, já sem comentários.
 * @return array lista de classes com o ponto, na ordem de aparição.
 */
function html_editor_ia_tokens_tema_componentes($css){
	$css = (string)$css;
	$classes = [];

	if(!preg_match_all('/@layer\s+components\b[^{]*\{/', $css, $matches, PREG_OFFSET_CAPTURE)) return [];

	$total = strlen($css);

	foreach($matches[0] as $match){
		$inicio = $match[1] + strlen($match[0]);
		$nivel = 1;
		$fim = $total;

		for($i = $inicio; $i < $total; $i++){
			$c = $css[$i];
			if($c === '{'){ $nivel++; continue; }
			if($c !== '}') continue;
			$nivel--;
			if($nivel === 0){ $fim = $i; break; }
		}

		$bloco = substr($css, $inicio, $fim - $inicio);

		// Só classe em posição de seletor: início de linha, depois de vírgula ou depois de chave.
		// Sem a âncora, `.5rem` dentro de um valor entraria na lista como se fosse componente.
		if(!preg_match_all('/(?:^|[\s,{}])\.([A-Za-z_][A-Za-z0-9_-]*)/m', $bloco, $sel)) continue;

		foreach($sel[1] as $nome){
			$classe = '.' . $nome;
			if(!isset($classes[$classe])) $classes[$classe] = true;
		}
	}

	return array_keys($classes);
}

/**
 * Resume um CSS qualquer na lista de nomes de classe que ele define (req-127).
 *
 * Serve o `{{css_compiled}}`, que é opt-in. O CSS compilado de uma página do Live Editor é o output
 * do Tailwind: não tem `@theme` nem `@layer components`, tem `@layer utilities` com uma regra por
 * classe usada — dezenas de KB para dizer o que cabe em algumas centenas de bytes de nomes.
 *
 * As utilities do v4 escapam o caractere especial no seletor (`.lg\:flex`, `.p-1\.5`), mas o que a
 * IA escreve no atributo `class` é o nome DESESCAPADO. Sem desfazer a barra, o modelo copiaria
 * `lg\:flex` para o HTML e a classe não existiria.
 *
 * @param string $css CSS a resumir.
 * @param int|null $limiteBytes orçamento total; `null` usa `html_editor_ia_tokens_tema_limite()`.
 * @return string lista de classes separadas por espaço, ou string vazia.
 */
function html_editor_ia_css_classes_resumir($css, $limiteBytes = null){
	$css = (string)$css;
	$limiteBytes = ($limiteBytes === null ? html_editor_ia_tokens_tema_limite() : (int)$limiteBytes);

	if($css === '' || $limiteBytes <= 0) return '';

	$css = preg_replace('/\/\*.*?\*\//s', ' ', $css);
	if($css === null) return '';

	if(!preg_match_all('/(?:^|[\s,{}>+~])\.((?:[A-Za-z_-]|\\\\.)(?:[A-Za-z0-9_-]|\\\\.)*)/m', $css, $m)) return '';

	$classes = [];
	foreach($m[1] as $nome){
		$nome = preg_replace('/\\\\(.)/', '$1', $nome);
		if($nome === '' || isset($classes[$nome])) continue;
		$classes[$nome] = true;
	}

	$saida = '';
	foreach(array_keys($classes) as $nome){
		$trecho = ($saida === '' ? '' : ' ') . '.' . $nome;
		if(strlen($saida) + strlen($trecho) > $limiteBytes) break;
		$saida .= $trecho;
	}

	return $saida;
}

/**
 * Monta o bloco `{{theme_tokens}}` a partir do CSS do contrato (req-127).
 *
 * Parte PURA do extrator — separada de `html_editor_ia_extrair_tokens_tema()` pelo mesmo motivo do
 * par `html_editor_css_precompiled_concatenar()` / `..._baseline()` do req-117: o que decide o
 * resultado não depende de disco nem de banco, então é o que os testes precisam alcançar.
 *
 * A saída é CSS puro, sem prosa. A instrução de USO ("prefira estas classes") vive no `.md` de cada
 * modo de IA, que é o artefato multi-idioma — o bloco injetado tem de ser idêntico nos dois idiomas.
 *
 * @param string $css conteúdo do `browser-contract.css`.
 * @param int|null $limiteBytes orçamento total; `null` usa `html_editor_ia_tokens_tema_limite()`.
 * @return string bloco CSS compacto, ou string vazia quando não houver nada aproveitável.
 */
function html_editor_ia_tokens_tema_compilar($css, $limiteBytes = null){
	$css = (string)$css;
	$limiteBytes = ($limiteBytes === null ? html_editor_ia_tokens_tema_limite() : (int)$limiteBytes);

	if($css === '' || $limiteBytes <= 0) return '';

	// Comentários saem primeiro: o contrato do `transformamp` abre com 22 linhas de justificativa de
	// arquitetura, e blocos como `/* ----- Header ----- */` separam cada família de componente.
	$css = preg_replace('/\/\*.*?\*\//s', ' ', $css);
	if($css === null) return '';

	// ===== Declarações de tema

	$bloco = html_editor_ia_tokens_tema_bloco($css);
	$namespaces = html_editor_ia_tokens_tema_namespaces();
	$porNamespace = [];

	if($bloco !== '' && preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;]+);/', $bloco, $decls, PREG_SET_ORDER)){
		foreach($decls as $decl){
			$nome = $decl[1];
			$valor = trim(preg_replace('/\s+/', ' ', $decl[2]));

			if(!html_editor_ia_tokens_tema_valor_util($valor)) continue;

			foreach($namespaces as $ordem => $prefixo){
				if(strpos($nome, $prefixo) !== 0) continue;
				if(!isset($porNamespace[$ordem])) $porNamespace[$ordem] = [];
				$porNamespace[$ordem][$nome] = $nome . ': ' . $valor . ';';
				break;
			}
		}
	}

	ksort($porNamespace);
	foreach($porNamespace as $ordem => $grupo) $porNamespace[$ordem] = array_values($grupo);

	$totalDeclaracoes = 0;
	foreach($porNamespace as $grupo) $totalDeclaracoes += count($grupo);

	// ===== Corte por orçamento
	//
	// Componentes recebem no máximo 40% do teto: sem a reserva, um contrato com muitas classes
	// engoliria a paleta, que é justamente o que a req-127 existe para entregar.

	$classes = html_editor_ia_tokens_tema_componentes($css);
	$reservaComponentes = ($classes ? (int)floor($limiteBytes * 0.4) : 0);
	$orcamentoTema = $limiteBytes - $reservaComponentes;

	$saida = '';
	$incluidasPorNamespace = [];
	$totalIncluidas = 0;

	if($totalDeclaracoes > 0){
		// O corte é round-robin entre os namespaces, não sequencial. Medido no `transformamp`: 63
		// cores contra 3 `--shadow-*` — numa varredura sequencial as cores consomem o orçamento
		// inteiro e as sombras da marca, que são o único outro namespace do contrato, ficam de fora.
		// Uma rodada por namespace garante que nenhuma família suma por ser pequena, e a família
		// grande continua ficando com todo o resto do orçamento.
		//
		// `@theme {\n` + `\n}` = 11 bytes de moldura.
		$disponivel = $orcamentoTema - 11;
		$usado = 0;
		$cursor = [];
		foreach($porNamespace as $ordem => $grupo){ $cursor[$ordem] = 0; $incluidasPorNamespace[$ordem] = []; }

		$avancou = true;
		while($avancou){
			$avancou = false;
			foreach($porNamespace as $ordem => $grupo){
				if(!isset($grupo[$cursor[$ordem]])) continue;
				$linha = $grupo[$cursor[$ordem]];
				// `\n` entre as declarações; a primeira não paga separador.
				$custo = strlen($linha) + ($totalIncluidas ? 1 : 0);
				if($usado + $custo > $disponivel) continue;
				$incluidasPorNamespace[$ordem][] = $linha;
				$cursor[$ordem]++;
				$usado += $custo;
				$totalIncluidas++;
				$avancou = true;
			}
		}

		if($totalIncluidas > 0){
			// A saída volta à ordem natural (namespace, depois ordem de aparição no contrato): o
			// round-robin decide QUEM entra, nunca em que ordem sai.
			$temaIncluidas = [];
			foreach($incluidasPorNamespace as $grupo) foreach($grupo as $linha) $temaIncluidas[] = $linha;

			$saida .= "@theme {\n" . implode("\n", $temaIncluidas) . "\n}";
			$restantes = $totalDeclaracoes - $totalIncluidas;
			if($restantes > 0) $saida .= "\n/* +" . $restantes . " */";
		}
	}

	// ===== Classes de `@layer components`

	if($classes){
		$abertura = ($saida === '' ? '' : "\n") . "@layer components {\n";
		$fechamento = " {}\n}";
		$disponivel = $limiteBytes - strlen($saida) - strlen($abertura) - strlen($fechamento);

		$incluidas = [];
		$usado = 0;

		$totalClasses = count($classes);

		foreach($classes as $i => $classe){
			// `, ` entre as classes; a primeira não paga separador.
			$custo = strlen($classe) + ($incluidas ? 2 : 0);

			// O marcador `/* +N */` é anexado DEPOIS do laço, então ele também tem de caber no teto:
			// sem esta reserva o `transformamp` fechava em 1.502 bytes contra o limite de 1.500. `N`
			// aqui é o que sobraria parando AGORA — sempre >= o restante real, então a reserva nunca
			// fica curta por mudança de dígito.
			$marcador = strlen("\n/* +" . ($totalClasses - $i) . " */");

			if($usado + $custo + $marcador > $disponivel) break;
			$incluidas[] = $classe;
			$usado += $custo;
		}

		if($incluidas){
			$saida .= $abertura . implode(', ', $incluidas) . $fechamento;
			$restantes = count($classes) - count($incluidas);
			if($restantes > 0) $saida .= "\n/* +" . $restantes . " */";
		}
	}

	return $saida;
}

/**
 * Marcador do bloco condicional de tokens de tema nos `.md` dos modos de IA (req-127).
 *
 * @return string
 */
function html_editor_ia_theme_tokens_marcador(){
	return 'theme-tokens';
}

/**
 * Aplica (ou remove) a seção de tokens de tema no texto do modo de IA (req-127).
 *
 * Os `.md` dos modos cercam a diretriz com o par de marcadores da convenção do core
 * (`<!-- theme-tokens < -->` / `<!-- theme-tokens > -->`). Projeto sem contrato de tema, ou fora do
 * Tailwind, tem o bloco INTEIRO removido: mandar o modelo "usar prioritariamente" uma lista que
 * chega em branco é pior do que não mandar nada — ele preenche a lacuna inventando.
 *
 * Quando há tokens, só os marcadores saem; a diretriz fica, porque é ela que ensina a derivar a
 * utility do token (`--color-mp-red` → `bg-mp-red`). Sem essa frase o modelo escreve
 * `style="color: var(--color-mp-red)"`, que funciona e não é o que o projeto usa.
 *
 * @param string $modo texto do modo de IA.
 * @param string $theme_tokens saída de `html_editor_ia_extrair_tokens_tema()`.
 * @return string
 */
function html_editor_ia_modo_theme_tokens_aplicar($modo, $theme_tokens){
	$modo = (string)$modo;
	$theme_tokens = (string)$theme_tokens;

	$cel_nome = html_editor_ia_theme_tokens_marcador();
	$tag_in = '<!-- '.$cel_nome.' < -->';
	$tag_out = '<!-- '.$cel_nome.' > -->';

	if($theme_tokens === ''){
		// `modelo_tag_del()` corta de `tag_in` até `tag_out`, então marcador invertido faria ele
		// cortar do lugar errado e levar o resto do prompt junto. O modo é EDITÁVEL no painel de IA:
		// o par pode chegar fora de ordem, ou não chegar. Nos dois casos, o que não pode acontecer é
		// a tag vazar literal para o payload, então a troca por vazio vem sempre depois.
		$pos_in = strpos($modo,$tag_in);
		$pos_out = strpos($modo,$tag_out);

		if($pos_in !== false && $pos_out !== false && $pos_in < $pos_out){
			$modo = modelo_tag_del($modo,$tag_in,$tag_out);
		}

		$modo = str_replace([$tag_in, $tag_out], '', $modo);

		return modelo_var_troca_tudo($modo,'{{theme_tokens}}','');
	}

	// O `.md` do core é LF, mas o modo chega do banco e passa pelo CodeMirror do painel, que pode
	// devolver CRLF. Remover o marcador junto da quebra que o segue evita a linha em branco nos dois.
	$modo = str_replace([$tag_in."\r\n", $tag_out."\r\n", $tag_in."\n", $tag_out."\n", $tag_in, $tag_out], '', $modo);

	return modelo_var_troca_tudo($modo,'{{theme_tokens}}',$theme_tokens);
}

/**
 * Extrator semântico leve de tokens de tema para o Assistente de IA (req-127).
 *
 * O Assistente recebia `{{html}}`, `{{css}}` e `{{framework_css}}` — e `{{framework_css}}` é a string
 * `tailwindcss`, que não diz NADA sobre a marca do projeto. Sem a paleta, o modelo escreve
 * `bg-red-600` onde o projeto tem `bg-mp-red`, e o operador reescreve a mão a cada interação.
 *
 * Mandar o contrato bruto resolveria e custaria 78 KB (~20 mil tokens) POR interação. Este extrator
 * devolve o mesmo conhecimento em ~1,5 KB: as declarações do `@theme` que viram utility e os nomes
 * das classes de `@layer components`.
 *
 * Os dois editores caem aqui pelo mesmo caminho — `html_editor_ajax_ia_requests()` atende tanto o
 * editor clássico quanto a Editbar (via `dashboard_ajax_site_toolbar_ia_request()`) —, e a resolução
 * do arquivo é a mesma do runtime do Tailwind Browser: `contents/` do projeto tem precedência sobre
 * `assets/` do core (`html_editor_tailwind_browser_contract()`, req-114/req-117).
 *
 * @param string|null $caminhoContrato caminho explícito do contrato; `null` resolve pelo projeto ativo.
 * @param int|null $limiteBytes orçamento total; `null` usa `html_editor_ia_tokens_tema_limite()`.
 * @return string bloco CSS compacto, ou string vazia quando não houver contrato aproveitável.
 */
function html_editor_ia_extrair_tokens_tema($caminhoContrato = null, $limiteBytes = null){
	$css = '';

	if($caminhoContrato !== null && $caminhoContrato !== ''){
		if(!is_file($caminhoContrato)) return '';
		$css = (string)file_get_contents($caminhoContrato);
	} else {
		$css = html_editor_tailwind_browser_contract();
	}

	return html_editor_ia_tokens_tema_compilar($css, $limiteBytes);
}

/**
 * Baseline de CSS pré-compilado do editor (req-117).
 *
 * O editor injeta esse CSS numa folha `data-c2f-tailwind-role="baseline"` dentro do iframe, e a
 * captura do `css_compiled` grava apenas o DELTA em relação a ela. Para o delta ser honesto, o
 * baseline tem de ser a MESMA cascata que a página monta no runtime público — em
 * `gestor_css_precompiled_ordenar()`: layout → dependências → página → recursos.
 *
 * Antes daqui o editor recebia só o pré-compilado do próprio recurso. Página criada pelo usuário no
 * gestor vive apenas no banco e nunca entra em `tailwind_recursos_descobrir()` (que varre arquivos
 * físicos em `resources/`), então esse valor é sempre vazio: nada era filtrado e o `css_compiled`
 * saía com `@layer theme` e o Preflight inteiro — 62% de duplicata do que o layout já entrega,
 * medido na página `sobre` do projeto photon.
 *
 * O caso inverso continua coberto sem nenhum flag: sem layout pré-compilado, o baseline fica vazio,
 * nada é filtrado e a página grava o output completo — que é justamente o que ela precisa quando não
 * há cascata offline por trás.
 *
 * @param array $params
 * @param string $params['css_precompiled'] pré-compilado do próprio recurso.
 * @param string $params['layout_id'] layout da página, quando houver.
 * @param string $params['alvo'] alvo do editor (`paginas`, `layouts`, `componentes`…).
 * @return string CSS concatenado na ordem da cascata.
 *
 * REQ-440: com a folha do layout no Tailwind consolidado, a cascata é o bundle do projeto e, se ele não a contém, a folha do recurso.
 */
function html_editor_css_precompiled_baseline($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;

	$css_precompiled = (string)(isset($css_precompiled) ? $css_precompiled : '');
	$layout_id = (string)(isset($layout_id) ? $layout_id : '');
	$alvo = (string)(isset($alvo) ? $alvo : 'paginas');

	// Editando o próprio layout, o pré-compilado dele já É a base — não há camada acima, salvo o bundle do projeto.
	if($layout_id === '') return $css_precompiled;
	if($alvo === 'layouts'){
		$consolidado = html_editor_tailwind_consolidado($layout_id, $css_precompiled);
		return $consolidado === null ? $css_precompiled : $consolidado['css'];
	}

	$layout_css_precompiled = html_editor_layout_css_precompiled($layout_id);
	$consolidado = html_editor_tailwind_consolidado($layout_id, $layout_css_precompiled);
	if($consolidado !== null){
		$layout_css_precompiled = $consolidado['css'];
		if(gestor_tailwind_consolidado_coberto($consolidado['manifesto'], $css_precompiled)) $css_precompiled = '';
	}

	return html_editor_css_precompiled_concatenar($layout_css_precompiled, $css_precompiled);
}

/** `css_precompiled` do layout, ou vazio quando ele ou a coluna não existem. */
function html_editor_layout_css_precompiled($layout_id){
	global $_GESTOR;

	// F4b do review de 2026-08-15: projetar a coluna sem checar devolve HTTP 500, não degradação.
	if((string)$layout_id === '' || !function_exists('banco_campo_existe') || !banco_campo_existe('css_precompiled','layouts')) return '';

	$layout = banco_select(Array(
		'unico' => true,
		'tabela' => 'layouts',
		'campos' => Array('css_precompiled'),
		'extra' =>
			"WHERE id='".banco_escape_field($layout_id)."'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
			." AND status!='D'",
	));

	return $layout && isset($layout['css_precompiled']) ? (string)$layout['css_precompiled'] : '';
}

/**
 * REQ-440: bundle do projeto que serve de baseline a uma página sob este layout, ou null no modo legado. Segue a página servida:
 * folha de layout que o bundle não contém deixa a página, e portanto o editor, no legado.
 *
 * @param string $layout_id
 * @param string $layout_css `css_precompiled` do layout.
 * @return array|null `['manifesto' => array, 'css' => string]`
 */
function html_editor_tailwind_consolidado($layout_id, $layout_css){
	global $_GESTOR;

	$manifesto = function_exists('gestor_tailwind_consolidado_ativo') ? gestor_tailwind_consolidado_ativo((string)$layout_id) : null;
	if($manifesto === null || (gestor_tailwind_consolidado_hash($layout_css) !== '' && !gestor_tailwind_consolidado_coberto($manifesto, $layout_css))) return null;

	$css = (string)@file_get_contents(rtrim((string)$_GESTOR['ROOT_PATH'], '/\\').'/assets/tailwind-projeto/consolidado.css');

	return trim($css) === '' ? null : Array('manifesto' => $manifesto, 'css' => $css);
}

/** Variáveis do editor no modo consolidado; no legado não há nenhuma. */
function html_editor_tailwind_consolidado_variaveis($layout_id, $css_precompiled){
	global $_GESTOR;

	$manifesto = function_exists('gestor_tailwind_consolidado_manifesto') ? gestor_tailwind_consolidado_manifesto($_GESTOR['ROOT_PATH'] ?? '') : null;
	if($manifesto === null) return Array();

	return Array(
		'cssPrecompiledConsolidado' => html_editor_tailwind_consolidado($layout_id, html_editor_layout_css_precompiled($layout_id)) !== null,
		'cssPrecompiledRecursoCoberto' => gestor_tailwind_consolidado_coberto($manifesto, $css_precompiled),
	);
}

/**
 * CSS AUTORAL do layout — a folha que o runtime serve e o editor não recebia (req-160).
 *
 * `html_editor_css_precompiled_baseline()` acima lê do layout apenas `css_precompiled`. A coluna
 * `css`, que é autoria do layout, nunca era lida: o editor montava a cascata do layout pela metade.
 *
 * O efeito é imediato e visível. O `layout-conn2flow-site` traz `body { background: #000; }` — na
 * página publicada o fundo é preto, e no editor e no preview era branco. Toda seção de fundo
 * transparente aparecia com uma cor no editor e outra no site.
 *
 * Devolve string vazia quando não há layout, coluna ou registro: o chamador concatena sem checar.
 *
 * @param string $layout_id Layout da página.
 * @return string
 */
function html_editor_layout_css_autoral($layout_id){
	global $_GESTOR;

	$layout_id = (string)$layout_id;
	if($layout_id === '') return '';

	// Mesma degradação segura do baseline: projetar coluna inexistente devolve HTTP 500.
	if(!function_exists('banco_campo_existe') || !banco_campo_existe('css','layouts')) return '';

	$layout = banco_select(Array(
		'unico' => true,
		'tabela' => 'layouts',
		'campos' => Array('css'),
		'extra' =>
			"WHERE id='".banco_escape_field($layout_id)."'"
			." AND language='".$_GESTOR['linguagem-codigo']."'"
			." AND status!='D'",
	));

	return ($layout && isset($layout['css'])) ? (string)$layout['css'] : '';
}

/**
 * Concatena as camadas do baseline na ordem da cascata do runtime (req-117).
 *
 * Separada de `html_editor_css_precompiled_baseline()` por ser a única parte que não depende do
 * banco — e é a parte que decide o resultado. A ordem importa: o layout vem primeiro, exatamente
 * como em `gestor_css_precompiled_ordenar()`.
 *
 * @param string $layout CSS pré-compilado do layout.
 * @param string $recurso CSS pré-compilado do próprio recurso.
 * @return string
 */
function html_editor_css_precompiled_concatenar($layout, $recurso){
	$layout = (string)$layout;
	$recurso = (string)$recurso;

	if($layout === '') return $recurso;
	if($recurso === '') return $layout;

	return $layout."\n".$recurso;
}

// ===== Funções principais

/**
 * Componente Editor HTML.
 *
 * Renderiza o componente Editor HTML e suas dependências.
 *
 * @param string $params['editar'] caso seja edição.
 * @param string $params['adicionarEditar'] caso seja adição mas queira modificar HTML e CSS.
 * @param array $params['modulo'] dados do módulo atual.
 * @param array $params['alvo'] alvo de modelos e ia.
 * @param array $params['alvos_modelos'] alvos extras para modelos.
 * @param array $params['publisher'] variáveis do publisher.
 * @param array $params['publisherPage'] controles específicos do publisher page.
 * @param string $params['css_precompiled'] CSS Tailwind offline do PRÓPRIO recurso.
 * @param string $params['layout_id'] layout da página, quando houver (req-117). Serve para montar o
 *        baseline do editor com a mesma cascata do runtime público, e não só com o pré-compilado do
 *        recurso — ver html_editor_css_precompiled_baseline().
 *
 */
function html_editor_componente($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;

	// ===== Verificar parâmetros

	$alvo = isset($alvo)? $alvo : 'paginas';

	// ===== Definir callback de backup baseado no alvo

	$backupCallbackMap = [
		'paginas' => 'adminPaginasBackupCampo',
		'layouts' => 'adminLayoutsBackupCampo',
		'componentes' => 'adminComponentesBackupCampo',
		'publisher' => 'adminPaginasBackupCampo',
		'publisher-highlights' => 'adminPaginasBackupCampo',
		'menus' => 'adminPaginasBackupCampo',
		'galleries' => 'adminPaginasBackupCampo',
		'forms' => 'adminPaginasBackupCampo',
	];

	$backupCallback = isset($backupCallbackMap[$alvo]) ? $backupCallbackMap[$alvo] : 'adminPaginasBackupCampo';

    // ===== Inclusão do CodeMirror

	// req-143 / BATCH-146: as vinte tags do CodeMirror saíram daqui para o registro em
	// `bibliotecas/assets-externos.php`. Eram a maior concentração de CDN do core, e a ordem de
	// carga importa — `codemirror.min.js` define o objeto que todo addon estende, e essa ordem
	// agora é propriedade do registro, não de uma sequência de chamadas copiada entre arquivos.
	if(!function_exists('assets_externos_incluir') && !empty($_GESTOR['bibliotecas-path'])){
		require_once($_GESTOR['bibliotecas-path'].'assets-externos.php');
	}
	assets_externos_incluir('codemirror');

	// REQ-236: o painel Tailwind converte os nomes legados para SVG Lucide.

	// ===== Inclusão Componentes

	interface_componentes_incluir(Array(
		'componente' => Array(
			'modal-alerta',
		)
	));

	// ===== HTML Editor Componente

	$html_editor = gestor_componente(Array(
		'id' => interface_componente_variante('html-editor'),
	));


	// ===== Modificações do Editor HTML

	switch($alvo){
		case 'publisher':
		case 'publisher-highlights':
			// req-007 item 5: para publisher-highlights, carregar componente de simulação
			// específico com massa de dados enxuta para destaques. Publisher comum continua
			// usando o esqueleto padrão (com variantes sofisticadas para layouts complexos).
			$simulation_component_id = ($alvo === 'publisher-highlights')
				? 'html-editor-publisher-highlights-simulation'
				: 'html-editor-publisher-simulation';

			$html_editor_publisher_simulation = gestor_componente(Array(
				'id' => function_exists('interface_componente_variante')
					? interface_componente_variante($simulation_component_id)
					: $simulation_component_id,
			));

			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-simulation#',$html_editor_publisher_simulation);
			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-controls#',html_editor_publisher_controls([
				'publisher' => isset($publisher)? $publisher : null,
				'alvo' => $alvo,
				'target_variables' => isset($target_variables)? $target_variables : null,
			]));
		break;
		case 'menus':
			// req-017 item 1: reintegrar a aba "Variáveis"/"Simular" para o módulo menus, com
			// componente de simulação próprio (árvore mockada de itens) e variáveis fixas
			// [[item#X]] declaradas em `menus_variaveis_template()` e recebidas em $target_variables.
			$html_editor_publisher_simulation = gestor_componente(Array(
				'id' => (function_exists('interface_componente_variante') ? interface_componente_variante('html-editor-menus-simulation') : 'html-editor-menus-simulation'),
			));

			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-simulation#',$html_editor_publisher_simulation);
			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-controls#',html_editor_publisher_controls([
				'alvo' => 'menus',
				'target_variables' => isset($target_variables)? $target_variables : null,
			]));
		break;
		case 'galleries':
			// req-018: aba "Variáveis"/"Simular" para o módulo galleries, com componente de
			// simulação próprio (lista mockada de imagens Picsum) e variáveis fixas [[item#X]]
			// declaradas em `galleries_variaveis_template()` e recebidas em $target_variables.
			$html_editor_publisher_simulation = gestor_componente(Array(
				'id' => (function_exists('interface_componente_variante') ? interface_componente_variante('html-editor-galleries-simulation') : 'html-editor-galleries-simulation'),
			));

			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-simulation#',$html_editor_publisher_simulation);
			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-controls#',html_editor_publisher_controls([
				'alvo' => 'galleries',
				'target_variables' => isset($target_variables)? $target_variables : null,
			]));
		break;
		case 'forms':
			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-simulation#','');
			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-controls#',html_editor_publisher_controls([
				'alvo' => 'forms',
				'target_variables' => isset($target_variables)? $target_variables : null,
			]));
		break;
		default:
			$cel_nome = 'publisher-html-editor-btns'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
			$cel_nome = 'publisher-html-editor-variables-menu'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
			$cel_nome = 'publisher-html-editor-variables-tab'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
			$html_editor = modelo_var_troca($html_editor,'#html-editor-publisher-simulation#','');
	}

	if(isset($publisherPage) && $publisherPage === true){
		gestor_js_variavel_incluir('html_editor',[
			'publisherPage' => true,
		]);
	} else {
		$cel_nome = 'publisher-page-html-editor-btns'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
	}

	// ===== req-110: aba "SEO & Compartilhamento".
	//       Só existe quando o chamador informa `seo` — layouts, componentes e alvos sem metadados
	//       próprios continuam com o mesmo conjunto de abas de antes. Os campos de texto são do
	//       formulário padrão do módulo; a imagem de destaque é resolvida pelo `imagepick` de
	//       `interface_formulario_campos()`, que substitui `<span>#imagepick-featured-image#</span>`
	//       depois que este componente já está dentro de $_GESTOR['pagina'].

	if(isset($seo) && is_array($seo)){
		$html_editor_seo = gestor_componente(Array(
			'id' => interface_componente_variante('html-editor-seo'),
		));

		$html_editor_seo = modelo_var_troca($html_editor_seo,'#og-titulo#',htmlspecialchars((string)($seo['og_titulo'] ?? ''), ENT_QUOTES, 'UTF-8'));
		$html_editor_seo = modelo_var_troca($html_editor_seo,'#og-descricao#',htmlspecialchars((string)($seo['og_descricao'] ?? ''), ENT_QUOTES, 'UTF-8'));
		// req-112: meta tags clássicas de SEO.
		$html_editor_seo = modelo_var_troca($html_editor_seo,'#meta-descricao#',htmlspecialchars((string)($seo['meta_descricao'] ?? ''), ENT_QUOTES, 'UTF-8'));
		$html_editor_seo = modelo_var_troca($html_editor_seo,'#meta-keywords#',htmlspecialchars((string)($seo['meta_keywords'] ?? ''), ENT_QUOTES, 'UTF-8'));

		$html_editor = modelo_var_troca($html_editor,'#html-editor-seo#',$html_editor_seo);
	} else {
		$cel_nome = 'seo-html-editor-menu'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
		$cel_nome = 'seo-html-editor-tab'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
	}

    // ===== Editor HTML visual
    $html_editor = modelo_var_troca($html_editor,'#html-editor-modal#',html_editor_include());

	// ===== Variáveis JS do Projeto para o Editor HTML (ex.: caminho do Tailwind CSS)

	if(isset($_GESTOR['project-javascript-html-editor-tailwindcss'])){
		$projectJavascriptTailwindcss = '';
		if($_GESTOR['project-javascript-html-editor-tailwindcss'])
		foreach($_GESTOR['project-javascript-html-editor-tailwindcss'] as $js){
			$projectJavascriptTailwindcss .= "	" . $js . "\n";
		}
	}

	if(isset($_GESTOR['project-html-editor-tailwindcss-config'])){
		$projectHtmlEditorTailwindcssConfig = $_GESTOR['project-html-editor-tailwindcss-config'];
	}

	// req-114: o browser recebe o mesmo contrato de tema do build offline.
	// req-117: a leitura saiu daqui para uma função própria, porque a Editbar precisa do MESMO
	// contrato para rodar o Tailwind Browser na página pública.
	$tailwindBrowserContract = html_editor_tailwind_browser_contract();

	// ===== Incluir variável JS do alvo para o frontend
	// req-070 §1.1: 'widget_js_include' parametriza quais scripts controladores de widget (*.widget.js)
	// o preview do Editor HTML deve incluir, vindo de cada módulo. Quando ausente (null), o frontend
	// aplica o fallback padrão com os 4 módulos do core.
	gestor_js_variavel_incluir('html_editor',[
		'alvo' => $alvo,
		'alvos_modelos' => isset($alvos_modelos)? $alvos_modelos : $alvo,
		'widget_js_include' => isset($widget_js_include)? $widget_js_include : null,
		'widget_js_modules' => html_editor_widget_js_modulos(),
		'projectJavascriptTailwindcss' => isset($projectJavascriptTailwindcss)? $projectJavascriptTailwindcss : '',
		'projectTailwindcssConfig' => isset($projectHtmlEditorTailwindcssConfig)? $projectHtmlEditorTailwindcssConfig : [],
		'tailwindBrowserVersion' => html_editor_tailwind_browser_version(),
		'tailwindBrowserContractBase64' => base64_encode($tailwindBrowserContract),
		// req-117: o baseline deixou de ser só o pré-compilado deste recurso e passou a ser a
		// cascata que a página REALMENTE recebe no runtime (layout + recurso). Sem isso, página
		// criada pelo usuário — que nunca passa pelo build offline e portanto tem
		// `css_precompiled` vazio — não filtrava nada, e o `css_compiled` gravado carregava
		// `@layer theme` e o Preflight inteiro por cima do que o layout já entrega.
		// req-160: o CSS AUTORAL do layout. O runtime o serve; o editor não o recebia, e por isso o
		// `body { background: #000; }` do layout pintava a página publicada e não o editor.
		'layoutCssAutoralBase64' => base64_encode(html_editor_layout_css_autoral(isset($layout_id) && $alvo !== 'layouts' ? $layout_id : '')),
		'cssPrecompiledBase64' => base64_encode(html_editor_css_precompiled_baseline(Array(
			'css_precompiled' => (isset($css_precompiled) ? $css_precompiled : ''),
			'layout_id' => (isset($layout_id) ? $layout_id : ''),
			'alvo' => $alvo,
		))),
		// Layout por perfil: o pré-compilado do recurso sozinho. A cascata de cada layout
		// alternativo é `layout + recurso`, e o layout o editor busca por `html-editor-layout-css`.
		'cssPrecompiledRecursoBase64' => base64_encode($alvo !== 'layouts' && isset($css_precompiled) ? (string)$css_precompiled : ''),
		'layoutPreviewLabel' => gestor_variaveis(Array('id' => 'html-editor-layout-preview-label')),
	] + html_editor_tailwind_consolidado_variaveis(
		isset($layout_id) ? $layout_id : '',
		isset($css_precompiled) ? $css_precompiled : ''
	));

	// ===== Modificações específicas por alvo

	switch($alvo){
		case 'layouts':
			// Layouts não possuem html_extra_head - remover aba e conteúdo
			$cel_nome = 'html-extra-head-menu'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
			$cel_nome = 'html-extra-head-content'; $html_editor = modelo_tag_del($html_editor,'<!-- '.$cel_nome.' < -->','<!-- '.$cel_nome.' > -->');
		break;
	}

	// ===== Pré-Visualização

	$modalPagina = gestor_componente(Array(
		'id' => interface_componente_variante('html-editor-visual-modal'),
	));

	$modalPagina = modelo_var_troca($modalPagina,'#title#',gestor_variaveis(Array('id' => 'html-editor-modal-title-preview')));
	$modalPagina = modelo_var_troca($modalPagina,'#desktop#',gestor_variaveis(Array('id' => 'html-editor-modal-desktop-preview')));
	$modalPagina = modelo_var_troca($modalPagina,'#tablet#',gestor_variaveis(Array('id' => 'html-editor-modal-tablet-preview')));
	$modalPagina = modelo_var_troca($modalPagina,'#mobile#',gestor_variaveis(Array('id' => 'html-editor-modal-mobile-preview')));
	$modalPagina = modelo_var_troca($modalPagina,'#button-tooltip#',gestor_variaveis(Array('modulo' => 'interface','id' => 'form-button-title')));
	$modalPagina = modelo_var_troca($modalPagina,'#button-value#',gestor_variaveis(Array('modulo' => 'interface','id' => 'form-button-value')));
	$modalPagina = modelo_var_troca($modalPagina,'#button-back-tooltip#',gestor_variaveis(Array('id' => 'html-editor-button-back-tooltip')));
	$modalPagina = modelo_var_troca($modalPagina,'#button-back-value#',gestor_variaveis(Array('id' => 'html-editor-button-back-value')));

	// req-034: controles do Editor HTML Visual (inclusão de elementos/widgets + histórico).
	$modalPagina = modelo_var_troca_tudo($modalPagina,'#add-element-tooltip#',gestor_variaveis(Array('id' => 'html-editor-add-element-tooltip')));
	$modalPagina = modelo_var_troca_tudo($modalPagina,'#undo-tooltip#',gestor_variaveis(Array('id' => 'html-editor-undo-tooltip')));
	$modalPagina = modelo_var_troca_tudo($modalPagina,'#redo-tooltip#',gestor_variaveis(Array('id' => 'html-editor-redo-tooltip')));

	$html_editor = modelo_var_troca($html_editor,'#html-editor-visual-modal#',$modalPagina);

	// ===== Modelos de Páginas

	$modelosPaginas = gestor_componente(Array(
		'id' => interface_componente_variante('html-editor-modelos'),
	));

	$html_editor = modelo_var_troca($html_editor,'<!-- modelos-componente -->',$modelosPaginas);

	// ===== Assistente IA

    gestor_incluir_biblioteca('ia');

	$html_editor = modelo_var_troca($html_editor,'<!-- ia-componente -->',ia_renderizar_prompt(
		Array(
			'alvo' => $alvo,
			'prompt_controls' => '<div class="menu-pagina-conteudo" data-id="assistente-ia"></div>'
		)
	));

	// ===== Modificações de página

	$html_editor_page_modification = gestor_componente(Array(
		'id' => interface_componente_variante('html-editor-page-modification'),
	));

	$selectPaginaConteudo = [
        [
            "texto" => gestor_variaveis(Array('id' => 'html-editor-select-all')),
            "valor" => "tudo"
        ],
        [
            "texto" => gestor_variaveis(Array('id' => 'html-editor-select-section')),
            "valor" => "sessao"
        ]
    ];

	$select_modification_page = '';
	if($selectPaginaConteudo){
		foreach($selectPaginaConteudo as $option){
			$select_modification_page .= '<option value="'.$option['valor'].'"'.($option['valor'] == 'tudo'? ' selected="selected"':'').'>'.htmlspecialchars($option['texto']).'</option>';
		}
	}

	$html_editor_page_modification = modelo_var_troca_tudo($html_editor_page_modification,'#select-modification-page#',$select_modification_page);

	$html_editor = modelo_var_troca($html_editor,'#html-editor-page-modification#',$html_editor_page_modification);

	// ===== Dropdown com todos os backups e conteúdo HTML/CSS
    if(isset($adicionarEditar)){
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-editor-html-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-html-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-css-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-css-compiled-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-html-extra-head-backup#','');
    } else if(isset($editar)){
        $html_editor = modelo_var_troca($html_editor,'#pagina-editor-html-backup#',interface_backup_campo_select(Array(
            'campo' => 'html',
            'callback' => $backupCallback,
            'id_numerico' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
        )));
        
        $html_editor = modelo_var_troca_fim($html_editor,'#pagina-html-backup#',interface_backup_campo_select(Array(
            'campo' => 'html',
            'callback' => $backupCallback,
            'id_numerico' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
        )));
        
        $html_editor = modelo_var_troca_fim($html_editor,'#pagina-css-backup#',interface_backup_campo_select(Array(
            'campo' => 'css',
            'callback' => $backupCallback,
            'id_numerico' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
        )));
        
        $html_editor = modelo_var_troca_fim($html_editor,'#pagina-css-compiled-backup#',interface_backup_campo_select(Array(
            'campo' => 'css_compiled',
            'callback' => $backupCallback,
            'id_numerico' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
        )));
        
        $html_editor = modelo_var_troca_fim($html_editor,'#pagina-html-extra-head-backup#',interface_backup_campo_select(Array(
            'campo' => 'html_extra_head',
            'callback' => $backupCallback,
            'id_numerico' => interface_modulo_variavel_valor(Array('variavel' => $modulo['tabela']['id_numerico'])),
        )));
    } else {
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-html#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-html-extra-head#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-css#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-css-compiled#','');

        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-editor-html-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-html-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-css-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-css-compiled-backup#','');
        $html_editor = modelo_var_troca_tudo($html_editor,'#pagina-html-extra-head-backup#','');
    }

    // req-044 §5.3: simulações específicas de módulo extraídas do interface. Deve ser carregado
	// ANTES de html-editor-interface (que expõe as instâncias/auxiliares que estas funções usam).
	gestor_pagina_javascript_incluir('biblioteca',[
		'caminho' => 'html-editor-modules',
		'biblioteca' => 'html-editor',
	]);

    // ===== Incluir script JS Interface do HTML Editor que conecta o mesmo com o Gestor/Modulos
	gestor_pagina_javascript_incluir('biblioteca',[
		'caminho' => 'html-editor-interface',
		'biblioteca' => 'html-editor',
	]);

	// req-034: controles do Editor HTML Visual na janela pai (botão "+", histórico,
	// alças de redimensionamento). Arquivo separado para não inflar o html-editor-interface.js.
	gestor_pagina_javascript_incluir('biblioteca',[
		'caminho' => 'html-editor-visual-controls',
		'biblioteca' => 'html-editor',
	]);

	$html_val = isset($html) ? $html : null;
	$html_extra_head_val = isset($html_extra_head) ? $html_extra_head : null;

	if (!is_null($html_val)) {
		$html_editor = modelo_var_troca_tudo($html_editor, '#pagina-html#', htmlspecialchars($html_val, ENT_QUOTES, 'UTF-8'));
	}
	if (!is_null($html_extra_head_val)) {
		$html_editor = modelo_var_troca_tudo($html_editor, '#pagina-html-extra-head#', htmlspecialchars($html_extra_head_val, ENT_QUOTES, 'UTF-8'));
	}

    // ===== Retornar componente
    return $html_editor;
}

/**
 * Incluir o editor HTML visual.
 *
 * Renderiza o editor HTML visual e suas dependências.
 *
 * @param string $params['js_vars'] variáveis JS a serem incluídas.
 * 
 */
function html_editor_include($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;

    // Incluir variáveis no HTML Editor
    $overlay_title = gestor_variaveis(Array('id' => 'html-editor-overlay-title'));

	// Configurar ambiente JS do HTML Editor
	$js_script = gestor_pagina_javascript_incluir('biblioteca',[
		'caminho' => 'html-editor',
		'biblioteca' => 'html-editor',
	],true);

    // ===== Variáveis JS do Projeto para o Editor HTML
	$projectJS = Array();

	$projectJS = hook_apply_filters('html-editor', 'html_editor_include.projectJS', $projectJS);

    // ===== Configurar ImagePick para o Editor Visual
    $imagepickJS = Array();

    $imagepickJS['padroes'] = Array(
        'fileId' => '-1',
        'nome' => gestor_variaveis(Array('modulo' => 'interface','id' => 'widget-image-default-name')),
        'data' => gestor_variaveis(Array('modulo' => 'interface','id' => 'widget-image-default-date')),
        'tipo' => gestor_variaveis(Array('modulo' => 'interface','id' => 'widget-image-default-type')),
        'imgSrc' => $_GESTOR['url-full'] . 'images/imagem-padrao.png',
        'caminho' => '',
    );

    $imagepickJS['modal'] = Array(
        'head' => gestor_variaveis(Array('modulo' => 'interface','id' => 'widget-image-modal-head')),
        'cancel' => gestor_variaveis(Array('modulo' => 'interface','id' => 'widget-image-modal-cancel')),
        'url' => $_GESTOR['url-full'] . 'admin-arquivos/?paginaIframe=sim',
    );

    $imagepickJS['alertas'] = Array(
        'naoImagem' => gestor_variaveis(Array('modulo' => 'interface','id' => 'widget-image-alert-not-image')),
    );

	$imagepickJS = hook_apply_filters('html-editor', 'html_editor_include.imagepickJS', $imagepickJS);

    // Definir variáveis JS padrão do HTML Editor e demais passadas por parâmetro
    $js_vars_default = Array(
        'script' => $js_script,
        'overlay_title' => $overlay_title,
        'imagepick' => $imagepickJS,
        'project' => $projectJS,
    );

    // Mesclar variáveis padrão com as passadas por parâmetro
    $js_vars_final = isset($js_vars)? array_merge($js_vars_default,$js_vars) : $js_vars_default;

    // Incluir variáveis JS do HTML Editor
    gestor_js_variavel_incluir('html_editor',$js_vars_final);

    // Incluir script JS Helper do HTML Editor que conecta o mesmo com o Gestor/Modulos
	gestor_pagina_javascript_incluir('biblioteca',[
		'caminho' => 'html-editor-helper',
		'biblioteca' => 'html-editor',
	]);

    // Incluir componentes do HTML Editor

    $html_editor_modal = gestor_componente(Array(
		'id' => interface_componente_variante('html-editor-modal')
	));

    // Incluir modal-iframe para o ImagePick
    interface_componentes_incluir(Array(
        'componente' => Array(
            'modal-iframe',
            'modal-alerta',
        )
    ));

    return '<div class="html-editor-container hidden">'.$html_editor_modal.'</div>';
}

// ==== Ajax

/**
 * AJAX Interface.
 *
 * Orquestra as chamadas AJAX do Editor HTML.
 *
 * @param array $params Parâmetros da função.
 */
function html_editor_ajax_interface($params = false){
	global $_GESTOR;

	if($params)foreach($params as $var => $val)$$var = $val;

    gestor_incluir_biblioteca('ia');

	ia_ajax_interface();

    switch($_GESTOR['ajax-opcao']){
        case 'html-editor-ia-requests': html_editor_ajax_ia_requests(); break;
        case 'html-editor-templates-load': html_editor_ajax_templates_load(); break;
        case 'html-editor-widget-types': html_editor_ajax_widget_types(); break;
        case 'html-editor-widgets-list': html_editor_ajax_widgets_list(); break;
        case 'html-editor-widget-render': html_editor_ajax_widget_render(); break;
        case 'html-editor-render-vars': html_editor_ajax_render_vars(); break;
        case 'html-editor-layout-css': html_editor_ajax_layout_css(); break;
	}
}

/**
 * CSS do layout escolhido no formulário (req-160).
 *
 * O select de layout do CRUD muda a cascata da página, e o baseline entregue na abertura do editor
 * deixa de valer no instante em que o operador troca de layout. Sem esta rota, ele veria a página
 * sobre o layout ANTIGO até recarregar a tela — e salvaria um `css_compiled` derivado da cascata
 * errada.
 *
 * Devolve as duas camadas separadas de propósito: `precompiled` entra no baseline (é contra ele que
 * a captura filtra) e `autoral` entra fora dele, como no runtime.
 */
function html_editor_ajax_layout_css(){
	global $_GESTOR;

	$layout_id = isset($_REQUEST['params']['layout_id']) ? (string)$_REQUEST['params']['layout_id'] : '';

	// Identificador de recurso: só o alfabeto de ids. Evita que a consulta receba qualquer coisa.
	if($layout_id !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $layout_id) !== 1){
		$_GESTOR['ajax-json'] = Array('status' => 'Error', 'mensagem' => 'Layout inválido.');
		return;
	}

	$precompiled = html_editor_layout_css_precompiled($layout_id);
	$consolidado = html_editor_tailwind_consolidado($layout_id, $precompiled);
	if($consolidado !== null) $precompiled = $consolidado['css'];

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => Array(
			'layout_id' => $layout_id,
			'precompiled' => $precompiled,
			'autoral' => html_editor_layout_css_autoral($layout_id),
		) + ($consolidado !== null ? Array('consolidado' => true) : Array()),
	);
}

/**
 * ============================================================================
 * req-093 (BATCH-093) — Renderização de variáveis/widgets como caixas no Editor
 * HTML Visual CLÁSSICO e no preview, espelhando a Editbar (Dashboard Site Toolbar).
 *
 * Diferença-chave para a Editbar: o Editor Clássico trabalha com o HTML do
 * CodeMirror, onde as variáveis vêm SEM o cerco de execução (`[[var]]`, pois o
 * template-load converte `@[[`→`[[`). Por isso a regex é TOLERANTE a `@?[[...]]@?`
 * e o marcador guardado em `data-c2f-marker` preserva EXATAMENTE o texto de
 * entrada — garantindo round-trip perfeito na reversão do frontend (seja `[[var]]`
 * ou `@[[var]]@`). Estas funções são uma DUPLICAÇÃO deliberada das da Editbar
 * (decisão do Chefe: manter a Editbar intacta), adaptadas ao contrato do clássico.
 * ============================================================================
 */

// Regex tolerante ao cerco de execução: casa `[[id]]`, `@[[id]]`, `[[id]]@`, `@[[id]]@`.
function html_editor_var_pattern(){
	return '/@?\[\[(.+?)\]\]@?/';
}

// Envolve um conteúdo dinâmico numa caixa de destaque, guardando o marcador ORIGINAL em base64
// (`data-c2f-marker`) para a reconstrução determinística no save.
function html_editor_var_box($marker, $rendered, $tipo){
	$b64 = base64_encode($marker);
	$tag = ($tipo === 'widget') ? 'div' : 'span';
	return '<'.$tag.' class="c2f-dyn-box c2f-'.$tipo.'-box" data-c2f-marker="'.$b64.'" contenteditable="false">'.$rendered.'</'.$tag.'>';
}

// Renderiza um widget pela assinatura (`modulo->func({json})`) em modo page-load.
function html_editor_render_widget_signature($signature){
	global $_GESTOR;

	$sig = trim((string)$signature);
	if($sig === '' || !preg_match('/^[a-zA-Z0-9_\-]+->[a-zA-Z0-9_\-]+\(.*\)$/', $sig)) return '';

	$render = html_editor_widget_renderizar($sig);

	return $render['css'].$render['html'];
}

/**
 * Renderiza um widget como a página publicada o entrega, para as prévias do editor.
 *
 * No site, duas coisas acontecem fora do widget e faltavam aqui:
 *  - o CSS autoral que ele registra (`gestor_pagina_recursos_incluir`) vai para o <head> da página;
 *  - as variáveis globais do HTML dele (`@[[pagina#url-raiz]]@` no `src` de uma imagem) são
 *    trocadas junto com as da página.
 * Sem a primeira, widget com CSS próprio aparecia sem estilo; sem a segunda, a imagem pedia
 * `/404#url-raiz]]@...`.
 *
 * @return array ['html' => string, 'css' => string] `css` são as tags <style> registradas na renderização.
 */
function html_editor_widget_renderizar($sig){
	global $_GESTOR;

	gestor_incluir_biblioteca('widgets');
	$ajaxAnterior = isset($_GESTOR['ajax']) ? $_GESTOR['ajax'] : false;
	$_GESTOR['ajax'] = false;
	$cssAntes = isset($_GESTOR['css']) && is_array($_GESTOR['css']) ? count($_GESTOR['css']) : 0;
	$html = widgets_get(Array('id' => $sig));
	$css = isset($_GESTOR['css']) && is_array($_GESTOR['css']) ? implode('', array_slice($_GESTOR['css'], $cssAntes)) : '';
	$_GESTOR['ajax'] = $ajaxAnterior;

	return Array('html' => html_editor_resolver_variaveis((string)$html), 'css' => (string)$css);
}

/**
 * Módulos que têm controlador público de widget (`<modulo>.widget.js`), pelo cadastro de widgets.
 * A prévia do editor carrega o controlador dos widgets presentes na página; com uma lista fixa no
 * JavaScript, widget de projeto ou de plugin ficava sem comportamento na prévia.
 *
 * @return array [modulo => true]
 */
function html_editor_widget_js_modulos(){
	global $_GESTOR;

	$modulos = Array();
	$registros = banco_select(Array(
		'tabela' => 'widgets',
		'campos' => Array('id'),
		'extra' => "WHERE status='A' AND language='".banco_escape_field($_GESTOR['linguagem-codigo'])."'",
	));
	foreach($registros ?: Array() as $registro){
		$id = (string)$registro['id'];
		if(!preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $id)) continue;
		if(is_file($_GESTOR['modulos-path'].$id.'/'.$id.'.widget.js')) $modulos[$id] = true;
	}

	return $modulos;
}

// Resolve o valor renderizado de uma variável global pelo id. Retorna null quando desconhecida
// (nesse caso o marcador é mantido literal — pode ser uma variável LOCAL do módulo, resolvida pela
// simulação no frontend).
function html_editor_resolver_var($id){
	global $_GESTOR;

	if($id === 'pagina#menu'){
		return (function_exists('gestor_pagina_menu') ? (string)gestor_pagina_menu() : '');
	}

	$sys = Array(
		'pagina#url-raiz' => (isset($_GESTOR['url-raiz']) ? $_GESTOR['url-raiz'] : ''),
		'pagina#url-full-http' => (isset($_GESTOR['url-full-http']) ? $_GESTOR['url-full-http'] : ''),
		'gestor#versao' => (isset($_GESTOR['versao']) ? $_GESTOR['versao'] : ''),
	);
	if(array_key_exists($id, $sys)) return (string)$sys[$id];

	if(function_exists('gestor_variaveis_globais')){
		$valor = gestor_variaveis_globais(Array('id' => $id, 'editor' => true));
		if(isset($valor) && $valor !== false){
			return (string)(existe($valor) ? $valor : '');
		}
	}

	return null;
}

// Troca os widgets (comentário `<!-- widgets#SIG < --> … > -->` ou inline `@?[[widgets#SIG]]@?`) pelo
// widget renderizado, mantendo os marcadores de comentário vivos (o motor os reconhece como átomo).
function html_editor_boxes_widgets($html){
	$html = preg_replace_callback('/<!--\s*widgets#(.+?)\s*<\s*-->([\s\S]*?)<!--\s*widgets#\s*\1\s*>\s*-->/i', function($m){
		$sig = trim($m[1]);
		return '<!-- widgets#'.$sig.' < -->'.html_editor_render_widget_signature($sig).'<!-- widgets#'.$sig.' > -->';
	}, $html);

	$html = preg_replace_callback('/@?\[\[widgets#(.+?)\]\]@?/i', function($m){
		$sig = trim($m[1]);
		return '<!-- widgets#'.$sig.' < -->'.html_editor_render_widget_signature($sig).'<!-- widgets#'.$sig.' > -->';
	}, $html);

	return $html;
}

// Resolve TODAS as variáveis globais para o VALOR (texto puro, sem caixas) — usado no preview iframe.
// Variáveis desconhecidas (locais) e widgets inline são mantidos literais.
function html_editor_resolver_variaveis($html){
	return preg_replace_callback(html_editor_var_pattern(), function($m){
		if(stripos($m[1], 'widgets#') === 0) return $m[0]; // widget inline: tratado à parte
		$val = html_editor_resolver_var(trim($m[1]));
		return ($val === null) ? $m[0] : $val;
	}, $html);
}

// Envolve as variáveis GLOBAIS em caixas: em TEXTO vira `.c2f-var-box` (valor + marcador); em ATRIBUTO
// resolve para o valor e anota original/resolvido para a reversão condicional no save (req-162).
// Variáveis desconhecidas (locais/simulação) ficam literais.
function html_editor_boxes_variaveis($html){
	$pattern = html_editor_var_pattern();
	$parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
	$out = '';

	foreach($parts as $i => $part){
		if(($i % 2) === 1){
			// Segmento de TAG: resolve cada atributo e guarda as duas pontas do round-trip.
			$out .= preg_replace_callback('/(\s)([^\s=\/>]+)(\s*=\s*)(["\'])(.*?)\4/s', function($attr) use ($pattern){
				$name = $attr[2];
				if(stripos($name, 'data-c2f-orig-') === 0 || stripos($name, 'data-c2f-resolved-') === 0) return $attr[0];
				$original = $attr[5];
				$resolved = preg_replace_callback($pattern, function($m){
					if(stripos($m[1], 'widgets#') === 0) return $m[0];
					$val = html_editor_resolver_var(trim($m[1]));
					return ($val === null) ? $m[0] : $val;
				}, $original);
				if($resolved === $original) return $attr[0];
				$escapedOriginal = htmlspecialchars($original, ENT_QUOTES, 'UTF-8');
				$escapedResolved = htmlspecialchars($resolved, ENT_QUOTES, 'UTF-8');
				return $attr[1].$name.$attr[3].$attr[4].$resolved.$attr[4]
					.' data-c2f-orig-'.$name.'="'.$escapedOriginal.'"'
					.' data-c2f-resolved-'.$name.'="'.$escapedResolved.'"';
			}, $part);
		} else {
			// Segmento de TEXTO: cada variável GLOBAL vira caixa de destaque.
			$out .= preg_replace_callback($pattern, function($m){
				if(stripos($m[1], 'widgets#') === 0) return $m[0];
				$val = html_editor_resolver_var(trim($m[1]));
				if($val === null) return $m[0];
				return html_editor_var_box($m[0], htmlspecialchars($val, ENT_QUOTES, 'UTF-8'), 'var');
			}, $part);
		}
	}

	return $out;
}

/**
 * AJAX — Recebe o HTML do editor (CodeMirror) e devolve duas versões renderizadas (req-093):
 *   - `boxes`:  variáveis globais em caixas (`.c2f-var-box` + `data-c2f-marker`) + widgets renderizados
 *               entre comentários — para carregar no EDITOR VISUAL (átomos reversíveis no save).
 *   - `values`: variáveis globais resolvidas para valor puro (sem caixas) — para o PREVIEW iframe.
 * As variáveis LOCAIS/de simulação (desconhecidas do backend) são preservadas para o frontend resolver.
 */
function html_editor_ajax_render_vars(){
	global $_GESTOR;

	$html = $_REQUEST['params']['html'] ?? $_REQUEST['html'] ?? '';
	$html = (string)$html;

	$comWidgets = html_editor_boxes_widgets($html);

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => Array(
			'boxes'  => html_editor_boxes_variaveis($comWidgets),
			'values' => html_editor_resolver_variaveis($comWidgets),
		),
	);
}

/**
 * AJAX Widget Render.
 *
 * Renderiza o HTML (esqueleto/conteúdo) de um widget a partir da sua assinatura
 * (`modulo->render({...})`) para preencher o wrapper virtual no Editor HTML Visual (req-039 §1.7).
 *
 */
function html_editor_ajax_widget_render(){
	global $_GESTOR;

	$signature = $_REQUEST['params']['signature'] ?? $_REQUEST['signature'] ?? '';
	$signature = trim((string)$signature);

	// Aceita apenas o formato modular `modulo->func({json})` para evitar execução arbitrária.
	if($signature === '' || !preg_match('/^[a-zA-Z0-9_\-]+->[a-zA-Z0-9_\-]+\(.*\)$/', $signature)){
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => 'Assinatura de widget inválida.',
		);
		return;
	}

	gestor_incluir_biblioteca('widgets');

	// Renderizar em modo page-load (HTML estrutural completo do widget), não em modo AJAX, com o
	// CSS autoral e as variáveis globais resolvidas, como na página publicada.
	$render = html_editor_widget_renderizar($signature);
	$html = $render['html'];
	$css = $render['css'];

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => Array(
			'signature' => $signature,
			'html' => (string)$html,
			'css' => (string)$css,
		),
	);
}

/**
 * AJAX Widget Types.
 *
 * Retorna a lista de categorias/tipos de widget ativos (req-066 §4.1) para o carregamento
 * inicial do painel de inclusão do Editor HTML Visual. Lê a tabela global `widgets`, populada
 * dinamicamente pela esteira de Sincronização de Recursos, em vez de uma lista hardcoded.
 *
 */
function html_editor_ajax_widget_types(){
	global $_GESTOR;

	$idioma = $_GESTOR['linguagem-codigo'];

	$tipos = [];
	$retorno_bd = banco_select([
		'tabela' => 'widgets',
		'campos' => ['id', 'name', 'icon'],
		'extra'  => "WHERE status = 'A' AND language = '" . banco_escape_field($idioma) . "' ORDER BY name ASC",
	]);

	if($retorno_bd){
		foreach($retorno_bd as $registro){
			$tipos[] = [
				'id'   => $registro['id'],
				'name' => $registro['name'],
				'icon' => $registro['icon'],
			];
		}
	}

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data'   => $tipos,
	);
}

/**
 * AJAX Widgets List.
 *
 * Retorna os registros de widget (slug + nome) de UMA categoria/tipo, sob demanda (req-066 §4.2).
 * Resolve a tabela alvo (e a coluna de filtro opcional) na tabela global `widgets` a partir do
 * parâmetro `module` recebido do request e, então, consulta a tabela alvo dinamicamente.
 *
 */
function html_editor_ajax_widgets_list(){
	global $_GESTOR;

	$idioma = $_GESTOR['linguagem-codigo'];

	// Categoria/tipo solicitada pelo frontend (lazy load por grupo).
	$module = $_REQUEST['params']['module'] ?? $_REQUEST['params']['widget_type'] ?? $_REQUEST['module'] ?? '';
	$module = trim((string)$module);

	if($module === ''){
		$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => []);
		return;
	}

	// 1) Localizar a definição do widget na tabela global `widgets`.
	$definicao = banco_select([
		'unico'  => true,
		'tabela' => 'widgets',
		'campos' => ['tabela', 'coluna_where'],
		'extra'  => "WHERE id = '" . banco_escape_field($module) . "'"
			. " AND language = '" . banco_escape_field($idioma) . "'"
			. " AND status = 'A' LIMIT 1",
	]);

	if(!$definicao || empty($definicao['tabela'])){
		$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => []);
		return;
	}

	$tabela = $definicao['tabela'];
	$coluna_where = isset($definicao['coluna_where']) ? trim((string)$definicao['coluna_where']) : '';

	// Validação anti-SQL Injection: o nome da tabela e da coluna devem conter apenas
	// caracteres seguros (alfanuméricos e underscore), pois são interpolados na query.
	if(!preg_match('/^[a-zA-Z0-9_]+$/', $tabela)){
		$_GESTOR['ajax-json'] = Array('status' => 'Ok', 'data' => []);
		return;
	}

	// 2) Montar a cláusula WHERE da tabela alvo.
	$where = "WHERE status = 'A' AND language = '" . banco_escape_field($idioma) . "'";
	if($coluna_where !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $coluna_where)){
		$where .= " AND " . $coluna_where . " = '" . banco_escape_field($module) . "'";
	}

	// 3) Consultar a tabela alvo. A coluna de rótulo padrão das tabelas de widget é `name`;
	// quando ausente/vazia, faz fallback para o próprio `id`.
	$registros = [];
	$retorno_bd = banco_select([
		'tabela' => $tabela,
		'campos' => ['id', 'name'],
		'extra'  => $where . " ORDER BY name ASC",
	]);

	if($retorno_bd){
		foreach($retorno_bd as $registro){
			$nome = (isset($registro['name']) && $registro['name'] !== '') ? $registro['name'] : $registro['id'];
			$registros[] = [
				'id'   => $registro['id'],
				'nome' => $nome,
			];
		}
	}

	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data'   => $registros,
	);
}

/**
 * Busca paginada de itens de widget para o painel "+" do Live Editor (BATCH-081 §6).
 *
 * Diferente de `html_editor_ajax_widgets_list` (usada pelo editor clássico, shape antigo), esta
 * função devolve `{status, data:{items:[{id,nome,module}], tem_mais}}`. Suporta:
 *  - `module`: restringe a UM grupo/categoria; vazio + `busca` → varre todas as categorias (cross-grupo);
 *  - `busca`:  filtra por `name`/`id` (LIKE), habilitando o autocomplete inteligente;
 *  - `pagina`/`limite`: paginação "Carregar mais".
 *
 * @param array $params { module?:string, busca?:string, pagina?:int, limite?:int }
 * @return array Estrutura de resposta pronta para `$_GESTOR['ajax-json']`.
 */
function html_editor_widgets_buscar($params = array()){
	global $_GESTOR;

	$idioma = $_GESTOR['linguagem-codigo'];
	$module = isset($params['module']) ? trim((string)$params['module']) : '';
	$busca  = isset($params['busca']) ? trim((string)$params['busca']) : '';
	$pagina = isset($params['pagina']) ? (int)$params['pagina'] : 1;
	$limite = isset($params['limite']) ? (int)$params['limite'] : 10;
	if($pagina < 1) $pagina = 1;
	if($limite < 1) $limite = 10;

	// 1) Definições de widget (tabela global `widgets`): uma categoria ou todas (cross-grupo).
	$extraDef = "WHERE status = 'A' AND language = '" . banco_escape_field($idioma) . "'";
	if($module !== ''){
		$extraDef .= " AND id = '" . banco_escape_field($module) . "'";
	}
	$definicoes = banco_select([
		'tabela' => 'widgets',
		'campos' => ['id', 'tabela', 'coluna_where'],
		'extra'  => $extraDef . " ORDER BY name ASC",
	]);

	if(!$definicoes){
		return Array('status' => 'Ok', 'data' => Array('items' => Array(), 'tem_mais' => false));
	}

	// 2) Coletar os itens de cada tabela alvo (com validação anti-injection e filtro de busca).
	$buscaEsc = banco_escape_field($busca);
	$itens = Array();

	foreach($definicoes as $def){
		$tabela = isset($def['tabela']) ? trim((string)$def['tabela']) : '';
		if($tabela === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $tabela)){ continue; }

		$coluna_where = isset($def['coluna_where']) ? trim((string)$def['coluna_where']) : '';
		$coluna_nome = $tabela === 'templates' ? 'nome' : 'name';

		$where = "WHERE status = 'A' AND language = '" . banco_escape_field($idioma) . "'";
		if($coluna_where !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $coluna_where)){
			$where .= " AND " . $coluna_where . " = '" . banco_escape_field($def['id']) . "'";
		}
		if($busca !== ''){
			$where .= " AND (" . $coluna_nome . " LIKE '%" . $buscaEsc . "%' OR id LIKE '%" . $buscaEsc . "%')";
		}

		$retorno_bd = banco_select([
			'tabela' => $tabela,
			'campos' => ['id', $coluna_nome],
			'extra'  => $where . " ORDER BY " . $coluna_nome . " ASC",
		]);

		if($retorno_bd)foreach($retorno_bd as $registro){
			$nome = (isset($registro[$coluna_nome]) && $registro[$coluna_nome] !== '') ? $registro[$coluna_nome] : $registro['id'];
			$itens[] = Array('id' => $registro['id'], 'nome' => $nome, 'module' => $def['id']);
		}
	}

	// 3) Ordenar (por nome) e paginar.
	usort($itens, function($a, $b){ return strcasecmp($a['nome'], $b['nome']); });

	$total = count($itens);
	$offset = ($pagina - 1) * $limite;
	$pagina_itens = array_slice($itens, $offset, $limite);
	$tem_mais = ($offset + $limite) < $total;

	return Array('status' => 'Ok', 'data' => Array('items' => array_values($pagina_itens), 'tem_mais' => $tem_mais));
}

/**
 * AJAX Templates.
 *
 * Retorna um template via AJAX para o frontend.
 *
 */
function html_editor_ajax_templates_load(){
	global $_GESTOR;

	// Pegar parâmetros de paginação
	$pagina = (int)($_REQUEST['params']['pagina'] ?? 1);
	$limite = (int)($_REQUEST['params']['limite'] ?? 10);
	$framework_css = ($_REQUEST['params']['framework_css'] ?? 'fomantic-ui');
	// REQ-257: framework vazio é "ainda não sei" (tela sem campo de framework, antes de carregar um modelo):
	// lista os modelos do alvo em qualquer framework.
	$filtro_framework = trim((string)$framework_css) !== '' ? " AND framework_css = '" . banco_escape_field($framework_css) . "'" : '';
	$alvo = ($_REQUEST['params']['alvo'] ?? 'paginas');
	$alvos_modelos = ($_REQUEST['params']['alvos_modelos'] ?? $alvo);
	$offset = ($pagina - 1) * $limite;

	// Pegar idioma atual
	$idioma = $_GESTOR['linguagem-codigo'];

	// Filtrar por modelos
	if(strpos($alvos_modelos,',') !== false){
		$alvos_modelos_array = explode(',',$alvos_modelos);
		$alvos_modelos_array = array_map('trim',$alvos_modelos_array);
		$alvos_modelos_array = array_map(function($item){ return "'" . banco_escape_field($item) . "'"; }, $alvos_modelos_array);
		$alvos_modelos_string = implode(',',$alvos_modelos_array);
		$where_templates = "WHERE status = 'A'" . $filtro_framework . " AND language = '" . banco_escape_field($idioma) . "' AND target IN (" . $alvos_modelos_string . ")";
	} else {
		$where_templates = "WHERE status = 'A'" . $filtro_framework . " AND language = '" . banco_escape_field($idioma) . "' AND target = '" . banco_escape_field($alvo) . "'";
	}

	// Busca textual opcional por nome (usada pelo Live Editor — BATCH-080). Retrocompatível:
	// o editor clássico não envia `busca`, então o comportamento não muda.
	$busca = trim($_REQUEST['params']['busca'] ?? '');
	if($busca !== ''){
		$where_templates .= " AND nome LIKE '%".banco_escape_field($busca)."%'";
	}

	// Buscar templates no banco de dados

	// Hook: permite filtrar o WHERE de templates (ex: multi-usuário)
	$where_templates = hook_apply_filters('html-editor', 'templates.load.where', $where_templates);

	$retorno_bd = banco_select([
		'tabela' => 'templates',
		'campos' => [
			'id',
			'nome',
			'thumbnail',
			'target',
			'language',
			'html',
			'html_extra_head',
			'css',
			'css_precompiled',
			'css_compiled',
			'framework_css',
		],
		'extra' => 
			$where_templates
			." ORDER BY data_modificacao DESC"
			." LIMIT " . $limite . " OFFSET " . $offset
	]);

	// ===== Variaveis globais alterar.
	
	$open = $_GESTOR['variavel-global']['open'];
	$close = $_GESTOR['variavel-global']['close'];
	$openText = $_GESTOR['variavel-global']['openText'];
	$closeText = $_GESTOR['variavel-global']['closeText'];

	// Processar modelos
	$modelos = [];
	if($retorno_bd){
		foreach($retorno_bd as $modelo){
			$modelo['html'] = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $modelo['html']);
			$modelo['css'] = preg_replace("/".preg_quote($open)."(.+?)".preg_quote($close)."/", strtolower($openText."$1".$closeText), $modelo['css']);
			
			$modelos[] = [
				'id' => $modelo['id'],
				'nome' => $modelo['nome'],
				'thumbnail' => $_GESTOR['url-raiz'] . ($modelo['thumbnail'] ?: 'images/imagem-padrao.png'),
				'target' => $modelo['target'],
				'language' => $modelo['language'],
				'html' => $modelo['html'],
				'html_extra_head' => $modelo['html_extra_head'],
				'css' => $modelo['css'],
				'css_precompiled' => $modelo['css_precompiled'] ?? '',
				'css_compiled' => $modelo['css_compiled'],
				'framework_css' => $modelo['framework_css']
			];
		}
	}

	// Verificar se há mais modelos
	$total_modelos = banco_select([
		'tabela' => 'templates',
		'campos' => ['COUNT(*) as total'],
		'extra' => 
			$where_templates
	]);

	$tem_mais = false;
	if($total_modelos && $total_modelos[0]['COUNT(*) as total'] > ($offset + count($modelos))){
		$tem_mais = true;
	}

	// Retorno do AJAX
	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => [
			'modelos' => $modelos,
			'tem_mais' => $tem_mais,
			'pagina' => $pagina,
			'total_carregados' => count($modelos)
		]
	);
}

/**
 * AJAX IA Requests.
 *
 * Retorna uma requisição IA via AJAX para o frontend.
 *
 */
function html_editor_ajax_ia_requests(){
	global $_GESTOR;

	// Pegar dados anterior da página
	$html = $_REQUEST['data']['html'] ?? '';
	$css = $_REQUEST['data']['css'] ?? '';
	$framework_css = $_REQUEST['data']['framework_css'] ?? '';
	$sessao_id = $_REQUEST['data']['sessao_id'] ?? '';
	$sessao_opcao = $_REQUEST['data']['sessao_opcao'] ?? '';
	

	// Modificar o modo IA antes de enviar
	$modo = $_REQUEST['mode'] ?? '';

	$modo = modelo_var_troca_tudo($modo,'{{html}}',$html);
	$modo = modelo_var_troca_tudo($modo,'{{css}}',$css);
	$modo = modelo_var_troca_tudo($modo,'{{framework_css}}',$framework_css);

	// req-127: contexto de marca do projeto. `{{framework_css}}` sozinho diz apenas `tailwindcss`,
	// e com isso o modelo escreve `bg-red-600` onde o projeto tem `bg-mp-red`. O extrator resolve o
	// `browser-contract.css` do projeto ativo e devolve ~1,5 KB de paleta e classes de componente
	// no lugar dos 78 KB do arquivo bruto.
	//
	// A troca acontece ANTES do switch de `target` e vale para os TRÊS escopos de edição: página
	// inteira e sessão (editor clássico, via `html-editor-ia-requests`) e elemento isolado (Editbar,
	// via `site-toolbar-ia-request` → `dashboard_ajax_site_toolbar_ia_request()`), porque os três
	// entram por esta mesma função. O que muda entre eles é o `{{html}}`, nunca o tema.
	//
	// Custo zero para quem não usa: modo sem os marcadores nem a tag não sofre alteração alguma, e
	// projeto sem contrato tem a seção inteira removida em vez de receber uma lista vazia.
	$modo = html_editor_ia_modo_theme_tokens_aplicar($modo, html_editor_ia_extrair_tokens_tema());

	// req-127: o CSS compilado da página (Live Editor) é opt-in e entra RESUMIDO — só os nomes das
	// classes. O valor cru é o output inteiro do Tailwind e mandaria o payload de volta para a casa
	// dos 20 mil tokens, que é exatamente o que este lote existe para evitar. Nenhum modo do core
	// declara a tag hoje; ela existe para o operador que quiser o contexto num modo próprio.
	if(strpos($modo,'{{css_compiled}}') !== false){
		$css_compiled = (string)($_REQUEST['data']['css_compiled'] ?? '');
		$modo = modelo_var_troca_tudo($modo,'{{css_compiled}}',html_editor_ia_css_classes_resumir($css_compiled));
	}

	// Modificar o modo por target
	$target = $_REQUEST['target'] ?? '';

	switch($target){
		case 'publisher':
			$publisher_variables = $_REQUEST['data']['publisher_variables'] ?? '';

            // Definição dos tipos e descrições
            $types_skeleton = [
                'text' => gestor_variaveis(Array('id' => 'hep-variable-type-text-description')),
                'textarea' => gestor_variaveis(Array('id' => 'hep-variable-type-textarea-description')),
                'html' => gestor_variaveis(Array('id' => 'hep-variable-type-html-description')),
                'image' => gestor_variaveis(Array('id' => 'hep-variable-type-image-description'))
            ];

			$types_skeleton_found = [];

			$variables = "[variables]\n";

            if($publisher_variables && is_array($publisher_variables)){
                foreach($publisher_variables as $variable){
                    $var_name = $variable['name'] ?? '';
                    $var_type = $variable['type'] ?? '';

					// Formatar variável no formato [[publisher#type#name]]
					$var_name = '[[publisher#' . $var_type . '#' . $var_name . ']]';

                    if($var_name && $var_type){
                        $variables .= $var_name . ' | ' . $var_type . "\n";
						$types_skeleton_found[$var_type] = true;
                    }
                }
            }

			$variables .= "[description]\n";

            // Adicionar descrições dos tipos
            foreach($types_skeleton as $type => $desc){
				if(!isset($types_skeleton_found[$type]))continue;
                $variables .= $type . ' | ' . $desc . "\n";
            }

			$modo = modelo_var_troca_tudo($modo,'{{variables}}',$variables);
		break;
		case 'publisher-highlights':
			// BATCH-009: o modo IA do publisher-highlights espera variáveis no
			// formato `[[item#nome_da_variavel]]` (sem o `tipo_de_dado`), pois o
			// tipo é resolvido em runtime via mapeamento com o publisher vinculado.
			$publisher_variables = $_REQUEST['data']['publisher_variables'] ?? '';

			$variables = "[variables]\n";

			if($publisher_variables && is_array($publisher_variables)){
				foreach($publisher_variables as $variable){
					$var_name = $variable['name'] ?? '';
					if(!$var_name) continue;
					$variables .= '[[item#' . $var_name . ']]' . "\n";
				}
			}

			$modo = modelo_var_troca_tudo($modo,'{{variables}}',$variables);
		break;
		case 'menus':
			// req-019: variáveis fixas dos templates de menu (item#X), espelhando
			// menus_variaveis_template(). O modo IA recebe a lista de placeholders válidos.
			$variables = "[variables]\n";
			foreach(['label','url','target','slug','css_classes','children'] as $var_name){
				$variables .= '[[item#'.$var_name.']]'."\n";
			}
			$modo = modelo_var_troca_tudo($modo,'{{variables}}',$variables);
		break;
		case 'galleries':
			// req-019 / DEC-031: variáveis de imagem (item#X) + variáveis globais de controle
			// ([[X]] sem item#), espelhando galleries_variaveis_template().
			$variables = "[variables]\n";
			foreach(['img-src','caminho','nome','legenda'] as $var_name){
				$variables .= '[[item#'.$var_name.']]'."\n";
			}
			foreach(['show_arrows','show_dots','autoplay','autoplay_speed','loop'] as $var_name){
				$variables .= '[['.$var_name.']]'."\n";
			}
			$modo = modelo_var_troca_tudo($modo,'{{variables}}',$variables);
		break;
		default:
			// req-109: os demais alvos (páginas, layouts, componentes) não têm lista de variáveis
			// para substituir — o modo IA segue como veio. Aqui havia um resíduo copiado de outro
			// contexto que operava sobre `$modelo_texto`, variável inexistente nesta função, cujo
			// resultado era descartado: só produzia `PHP Warning: Undefined variable $modelo_texto`.
		break;
	}

	// Preparar prompt completo
	$prompt = $_REQUEST['prompt'] ?? '';
	$prompt = $modo . "\n\n" . $prompt;

	// Pegar o modelo e servidor id
	$server_id = $_REQUEST['server_id'] ?? '';
	$model = $_REQUEST['model'] ?? null;

	// Enviar request para o servidor de IA
	$retorno = ia_enviar_prompt([
		'servidor_id' => $server_id,
		'prompt' => $prompt,
		'modelo' => $model,
	]);

	// Pegar HTML e CSS do retorno
	$html_gerado = '';
	$css_gerado = '';
	
	if($retorno['status'] === 'success' && isset($retorno['data']['texto_gerado'])){
		$texto_resposta = $retorno['data']['texto_gerado'];
		
		// Extrair HTML entre ```html e ```
		if(preg_match('/```html\s*(.*?)\s*```/s', $texto_resposta, $matches_html)){
			$html_gerado = trim($matches_html[1]);
		}
		
		// Extrair CSS entre ```css e ```
		if(preg_match('/```css\s*(.*?)\s*```/s', $texto_resposta, $matches_css)){
			$css_gerado = trim($matches_css[1]);
		}
	} else {
		// Em caso de erro, retornar mensagem
		$_GESTOR['ajax-json'] = Array(
			'status' => 'error',
			'message' => $retorno['message'] ?? gestor_variaveis(Array('modulo' => 'admin-ia','id' => 'requests-error-message')),
		);
		return;
	}

	// Incluir HTML e CSS gerado no retorno
	$retorno['data']['html_gerado'] = $html_gerado;
	$retorno['data']['css_gerado'] = $css_gerado;
	$retorno['data']['sessao_id'] = $sessao_id;
	$retorno['data']['sessao_opcao'] = $sessao_opcao;

	// Retorno do AJAX
	$_GESTOR['ajax-json'] = Array(
		'status' => 'Ok',
		'data' => $retorno['data'],
	);
}

?>

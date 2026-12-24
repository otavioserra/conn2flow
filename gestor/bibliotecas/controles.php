<?php
/**
 * Controles do painel (req-219 / BATCH-227): inclusão do runtime e ajudantes de HTML.
 *
 * O runtime (`assets/interface/controles.js` e `.css`) não depende de framework: entra em toda página do
 * painel (pela `interface_assets_incluir()`) e, quando o Fomantic não está na página, faz a ponte da API do
 * Fomantic que o core usa (`$.fn.dropdown`, `checkbox`, `tab`, `modal`, `dimmer`, `popup`).
 *
 * Os ajudantes geram HTML com classes Tailwind e atributos `data-c2f-*`; o JavaScript liga o comportamento.
 * Tudo o que vem de fora é escapado aqui.
 */

/** Textos dos controles para o JavaScript (variáveis globais `controles-*`). */
function controles_textos(){
	$textos = Array();
	foreach(Array('ok', 'cancelar', 'buscar', 'semResultado' => 'sem-resultado', 'carregando', 'fechar', 'selecione', 'confirmar', 'remover', 'atencao',
		'mesAnterior' => 'mes-anterior', 'proximoMes' => 'proximo-mes', 'disponivel', 'indisponivel', 'secaoAtual' => 'secao-atual',
		'subnav', 'filtros', 'selecionarCor' => 'selecionar-cor') as $chave => $id){
		if(is_int($chave)) $chave = $id;
		$valor = (string)gestor_variaveis(Array('id' => 'controles-' . $id));
		if($valor !== '') $textos[$chave] = $valor;
	}
	return $textos;
}

/** Enfileira o runtime e os textos uma vez por página. */
function controles_incluir(){
	global $_GESTOR;
	if(!empty($_GESTOR['controles-incluidos'])) return;
	$_GESTOR['controles-incluidos'] = true;
	$versao = $_GESTOR['biblioteca-interface']['versao'] ?? ($_GESTOR['versao'] ?? null);
	$_GESTOR['css'][] = recursos_tag_css('interface/controles.css', $versao);
	// Antes do runtime da interface: quem chama `$.fn.dropdown` no `ready` já encontra a ponte.
	if(!isset($_GESTOR['javascript']) || !is_array($_GESTOR['javascript'])) $_GESTOR['javascript'] = Array();
	array_unshift($_GESTOR['javascript'], recursos_tag_js('interface/controles.js', $versao));
	// REQ-243: as máscaras de campo (dinheiro, percentual) acompanham os controles em toda página do painel,
	// inclusive nas telas que o módulo desenha sem o formulário do interface.
	$mascaras = recursos_tag_js('interface/campo-moeda.js', $versao);
	if(!in_array($mascaras, $_GESTOR['javascript'], true)) $_GESTOR['javascript'][] = $mascaras;
	// REQ-361 (BL-088): cenas SVG dos estados vazios/sucesso (`window.c2fVazio`), para listagens, Demo e módulos.
	$vazio = recursos_tag_js('interface/vazio-svg.js', $versao);
	if(!in_array($vazio, $_GESTOR['javascript'], true)) $_GESTOR['javascript'][] = $vazio;
	gestor_js_variavel_incluir('controlesTextos', controles_textos());
	// REQ-429: escala de texto e contraste no <html>, quando o layout já estiver na página (gestor_pagina_aparencia()).
	$_GESTOR['aparencia-apos-layout'][] = 'gestor_pagina_acessibilidade';
}

function controles_esc($valor){
	return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

/** REQ-352: texto global `controles-<id>` (rótulos de acessibilidade dos ajudantes); fora do runtime, o padrão. */
function controles_texto($id, $padrao = ''){
	if(function_exists('gestor_variaveis')){
		$valor = (string)gestor_variaveis(Array('id' => 'controles-' . $id));
		if($valor !== '') return $valor;
	}
	return (string)$padrao;
}

/**
 * REQ-352: URL que pode ir num `href` dos ajudantes: caminho relativo, absoluto do site ou http(s). Esquemas como
 * `javascript:`/`data:` e caracteres de controle viram ''. O escape do atributo é feito por quem monta o HTML.
 */
function controles_url_segura($url){
	$url = trim((string)$url);
	if($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) return '';
	if(preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $m)) return in_array(strtolower($m[1]), Array('http', 'https'), true) ? $url : '';
	if(substr($url, 0, 2) === '//' || substr($url, 0, 2) === '/\\' || substr($url, 0, 1) === '\\') return '';
	return $url;
}

/**
 * Select com busca (e AJAX, opcional) sobre um <select> nativo.
 *
 * @param array $params name, id, opcoes ([valor => rótulo] ou [['valor','rotulo','grupo']]), valor (string ou lista),
 *                      multiplo, busca, placeholder, desabilitado, obrigatorio, classe,
 *                      ajax (['opcao' => ajaxOpcao, 'url' => ..., 'minimo' => 2]).
 */
function controles_select(array $params){
	$nome = (string)($params['name'] ?? '');
	$multiplo = !empty($params['multiplo']);
	$valores = array_map('strval', (array)($params['valor'] ?? Array()));
	$atributos = Array('data-c2f-select' => '1', 'name' => $nome . ($multiplo && $nome !== '' && substr($nome, -2) !== '[]' ? '[]' : ''),
		'class' => trim('c2fc-campo-selecao ' . ($params['classe'] ?? '')));
	if(!empty($params['id'])) $atributos['id'] = (string)$params['id'];
	if($multiplo) $atributos['multiple'] = 'multiple';
	if(!empty($params['busca'])) $atributos['data-c2f-busca'] = '1';
	if(!empty($params['placeholder'])) $atributos['data-c2f-placeholder'] = (string)$params['placeholder'];
	if(!empty($params['desabilitado'])) $atributos['disabled'] = 'disabled';
	if(!empty($params['obrigatorio'])) $atributos['required'] = 'required';
	if(!empty($params['ajax']['opcao'])){
		$atributos['data-c2f-ajax-opcao'] = (string)$params['ajax']['opcao'];
		if(!empty($params['ajax']['url'])) $atributos['data-c2f-ajax-url'] = (string)$params['ajax']['url'];
		$atributos['data-c2f-ajax-minimo'] = (string)(int)($params['ajax']['minimo'] ?? 2);
	}
	foreach((array)($params['atributos'] ?? Array()) as $chave => $valor){
		if(preg_match('/^(data-[a-z0-9-]+|aria-[a-z]+)$/', (string)$chave)) $atributos[$chave] = (string)$valor;
	}
	$html = '<select';
	foreach($atributos as $chave => $valor) $html .= ' ' . $chave . '="' . controles_esc($valor) . '"';
	$html .= '>';
	if(!$multiplo) $html .= '<option value="">' . controles_esc($params['placeholder'] ?? '') . '</option>';
	$grupos = Array();
	foreach((array)($params['opcoes'] ?? Array()) as $chave => $opcao){
		if(is_array($opcao)){
			$valor = (string)($opcao['valor'] ?? $opcao['value'] ?? '');
			$rotulo = (string)($opcao['rotulo'] ?? $opcao['text'] ?? $valor);
			$grupo = (string)($opcao['grupo'] ?? '');
		} else {
			$valor = (string)$chave;
			$rotulo = (string)$opcao;
			$grupo = '';
		}
		$grupos[$grupo][] = '<option value="' . controles_esc($valor) . '"' . (in_array($valor, $valores, true) ? ' selected' : '') . '>' . controles_esc($rotulo) . '</option>';
	}
	foreach($grupos as $grupo => $itens){
		$html .= $grupo === '' ? implode('', $itens) : '<optgroup label="' . controles_esc($grupo) . '">' . implode('', $itens) . '</optgroup>';
	}
	return $html . '</select>';
}

/** Chave liga/desliga sobre um checkbox nativo (envia `1` quando ligada). */
function controles_chave(array $params){
	$nome = (string)($params['name'] ?? '');
	// Dica (balão UI 3.0) e aria-label: o chamador passa `dica`; sem ela vale o rótulo visível do próprio switch.
	$dica = (string)($params['dica'] ?? ($params['rotulo'] ?? ''));
	// REQ-371: com rótulo visível, o nome acessível é o texto visível; a dica diferente dele vira descrição
	// (aria-describedby num <span hidden>, irmão do rótulo). Sem rótulo visível fica o aria-label.
	$rotuloVisivel = isset($params['rotulo']) && $params['rotulo'] !== '';
	$descrever = $rotuloVisivel && $dica !== '' && trim($dica) !== trim((string)$params['rotulo']);
	static $contadorDescricao = 0;
	$idDescricao = $descrever ? 'c2fc-chave-desc-p' . (++$contadorDescricao) : '';
	$html = '<label class="c2fc-chave"' . ($dica !== '' ? ' data-c2f-dica="' . controles_esc($dica) . '"' : '') . '>';
	if(!empty($params['oculto_quando_desligada'])) $html .= '<input type="hidden" name="' . controles_esc($nome) . '" value="0">';
	$html .= '<input type="checkbox"' . ($dica !== '' && !$descrever ? ' aria-label="' . controles_esc($dica) . '"' : '') . ($descrever ? ' aria-describedby="' . $idDescricao . '"' : '') . ' name="' . controles_esc($nome) . '" value="' . controles_esc($params['valor'] ?? '1') . '"'
		. (!empty($params['id']) ? ' id="' . controles_esc($params['id']) . '"' : '')
		. (!empty($params['marcado']) ? ' checked' : '') . (!empty($params['desabilitado']) ? ' disabled' : '') . '>'
		. '<span class="c2fc-chave-trilho" aria-hidden="true"></span>';
	if(isset($params['rotulo']) && $params['rotulo'] !== '') $html .= '<span class="c2fc-chave-rotulo">' . controles_esc($params['rotulo']) . '</span>';
	$html .= '</label>';
	if($descrever) $html .= '<span class="c2fc-chave-descricao" data-c2f-chave-desc id="' . $idDescricao . '" hidden>' . controles_esc($dica) . '</span>';
	return $html;
}

/**
 * Abas: [['id' => 'dados', 'rotulo' => '...', 'conteudo' => '<html já pronto>'], ...]. O conteúdo é HTML do
 * próprio sistema (não escapado); os rótulos são escapados.
 */
function controles_abas(array $abas, $ativa = null){
	$ativa = $ativa ?? ($abas[0]['id'] ?? '');
	$botoes = '';
	$paineis = '';
	foreach($abas as $aba){
		$id = preg_replace('/[^a-z0-9_-]/i', '', (string)($aba['id'] ?? ''));
		$botoes .= '<button type="button" data-c2f-aba="' . $id . '" aria-selected="' . ($id === $ativa ? 'true' : 'false') . '">' . controles_esc($aba['rotulo'] ?? $id) . '</button>';
		$paineis .= '<div data-c2f-painel="' . $id . '"' . ($id === $ativa ? '' : ' hidden') . '>' . ($aba['conteudo'] ?? '') . '</div>';
	}
	return '<div data-c2f-abas><div>' . $botoes . '</div>' . $paineis . '</div>';
}

// =========================== padrão de campos e botões (req-219)
//
// Todo campo de formulário do painel em Tailwind sai daqui: o mesmo invólucro (rótulo, ajuda, erro), as
// mesmas classes e a mesma acessibilidade (rótulo ligado ao campo, ajuda e erro em `aria-describedby`).

// Classes da própria biblioteca (`controles.css`), e não utilitários do Tailwind: HTML gerado pelo PHP não passa
// pela compilação do CSS das páginas, que só lê o HTML gravado.
const CONTROLES_CLASSE_ENTRADA = 'c2fc-campo-entrada';

/** Atributos HTML escapados; `true` vira atributo sem valor e `false`/`null` some. */
function controles_atributos(array $atributos){
	$html = '';
	foreach($atributos as $chave => $valor){
		if($valor === null || $valor === false || !preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', (string)$chave)) continue;
		$html .= $valor === true ? ' ' . $chave : ' ' . $chave . '="' . controles_esc($valor) . '"';
	}
	return $html;
}

/**
 * Campo completo do formulário.
 *
 * @param array $p tipo (texto|email|senha|numero|data|data-hora|url|area|select|chave|oculto), name, id, rotulo, ajuda,
 *                 erro, valor, placeholder, obrigatorio, desabilitado, somente_leitura, atributos (extras), e os do
 *                 tipo: opcoes/multiplo/busca/ajax (select), linhas (area), min/max/passo (numero), marcado (chave).
 */
function controles_campo(array $p){
	$tipo = (string)($p['tipo'] ?? 'texto');
	$nome = (string)($p['name'] ?? '');
	$id = (string)($p['id'] ?? ('c2fc-' . preg_replace('/[^a-z0-9_-]/i', '-', $nome !== '' ? $nome : uniqid())));
	if($tipo === 'oculto') return '<input type="hidden"' . controles_atributos(Array('name' => $nome, 'id' => $p['id'] ?? null, 'value' => (string)($p['valor'] ?? ''))) . '>';

	$descricao = Array();
	if(!empty($p['ajuda'])) $descricao[] = $id . '-ajuda';
	if(!empty($p['erro'])) $descricao[] = $id . '-erro';
	$comuns = Array('id' => $id, 'name' => $nome, 'required' => !empty($p['obrigatorio']), 'disabled' => !empty($p['desabilitado']),
		'readonly' => !empty($p['somente_leitura']), 'aria-describedby' => $descricao ? implode(' ', $descricao) : null,
		'aria-invalid' => !empty($p['erro']) ? 'true' : null);
	foreach((array)($p['atributos'] ?? Array()) as $chave => $valor) $comuns[$chave] = $valor;

	switch($tipo){
		case 'select':
			$controle = controles_select(array_merge($p, Array('id' => $id, 'atributos' => array_filter(Array('aria-describedby' => $comuns['aria-describedby'])) + (array)($p['atributos'] ?? Array()))));
			break;
		case 'chave':
			$controle = controles_chave(array_merge($p, Array('id' => $id)));
			break;
		case 'area':
			$controle = '<textarea' . controles_atributos($comuns + Array('rows' => (string)(int)($p['linhas'] ?? 4), 'placeholder' => $p['placeholder'] ?? null,
				'class' => CONTROLES_CLASSE_ENTRADA)) . '>' . controles_esc($p['valor'] ?? '') . '</textarea>';
			break;
		default:
			$mapa = Array('texto' => 'text', 'email' => 'email', 'senha' => 'password', 'numero' => 'number', 'data' => 'date', 'data-hora' => 'datetime-local', 'url' => 'url', 'telefone' => 'tel');
			$controle = '<input' . controles_atributos($comuns + Array('type' => $mapa[$tipo] ?? 'text', 'value' => $tipo === 'senha' ? null : (string)($p['valor'] ?? ''),
				'placeholder' => $p['placeholder'] ?? null, 'min' => $p['min'] ?? null, 'max' => $p['max'] ?? null, 'step' => $p['passo'] ?? null,
				'autocomplete' => $p['autocomplete'] ?? null, 'class' => CONTROLES_CLASSE_ENTRADA)) . '>';
	}

	$html = '<div class="c2fc-campo" data-c2fc-campo="' . controles_esc($tipo) . '">';
	if(isset($p['rotulo']) && $p['rotulo'] !== '' && $tipo !== 'chave'){
		$html .= '<label for="' . controles_esc($id) . '" class="c2fc-campo-rotulo">' . controles_esc($p['rotulo'])
			. (!empty($p['obrigatorio']) ? ' <span class="c2fc-campo-obrigatorio" aria-hidden="true">*</span>' : '') . '</label>';
	}
	$html .= $controle;
	if(!empty($p['ajuda'])) $html .= '<p id="' . controles_esc($id) . '-ajuda" class="c2fc-campo-ajuda">' . controles_esc($p['ajuda']) . '</p>';
	if(!empty($p['erro'])) $html .= '<p id="' . controles_esc($id) . '-erro" class="c2fc-campo-erro">' . controles_esc($p['erro']) . '</p>';
	return $html . '</div>';
}

/**
 * Botão padrão. variante: primario (padrão) | secundario | perigo | fantasma; tipo: button|submit; url vira <a>.
 * `icone` é o nome de um ícone Lucide (`data-lucide`), desenhado pelo layout.
 */
function controles_botao(array $p){
	$variantes = Array('primario' => 'c2fc-botao-primario', 'secundario' => '', 'perigo' => 'c2fc-botao-perigo', 'fantasma' => 'c2fc-botao-fantasma');
	$classe = trim('c2fc-botao ' . ($variantes[$p['variante'] ?? 'primario'] ?? $variantes['primario']) . (isset($p['classe']) ? ' ' . $p['classe'] : ''));
	$conteudo = (!empty($p['icone']) ? '<i data-lucide="' . controles_esc($p['icone']) . '" class="c2fc-icone" aria-hidden="true"></i>' : '') . controles_esc($p['rotulo'] ?? '');
	$atributos = (array)($p['atributos'] ?? Array());
	if(!empty($p['url'])){
		return '<a' . controles_atributos($atributos + Array('href' => (string)$p['url'], 'class' => $classe)) . '>' . $conteudo . '</a>';
	}
	return '<button' . controles_atributos($atributos + Array('type' => ($p['tipo'] ?? 'button') === 'submit' ? 'submit' : 'button', 'class' => $classe,
		'disabled' => !empty($p['desabilitado']), 'name' => $p['name'] ?? null, 'value' => $p['valor'] ?? null)) . '>' . $conteudo . '</button>';
}

// =========================== navegação e avisos da UI 3.0 (REQ-352)
//
// Mesmo princípio dos ajudantes acima: todo texto e todo atributo vindo de fora são escapados aqui, e todo `href`
// passa por `controles_url_segura()`. Só o conteúdo de corpo/rodapé do drawer é HTML do próprio sistema.

/** Ícone Lucide decorativo (nome validado: só letras minúsculas, dígitos e hífen). */
function controles_icone($nome, $classe){
	$nome = (string)$nome;
	if($nome === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $nome)) return '';
	return '<i data-lucide="' . $nome . '" class="' . controles_esc($classe) . '" aria-hidden="true"></i>';
}

/**
 * Trilha (breadcrumb): `Painel › Módulo › Registro`. O último item é a página atual (`aria-current="page"`, sem
 * link); os demais são links quando têm `url` segura. No celular a folha mostra só o nível de cima e o atual.
 *
 * @param array $itens [['rotulo' => 'Painel', 'url' => '/dashboard/'], ..., ['rotulo' => 'Registro']]
 * @param array $opcoes rotulo (aria-label do <nav>; padrão: variável `controles-trilha`), classe
 */
function controles_trilha(array $itens, array $opcoes = Array()){
	$itens = array_values(array_filter($itens, function($item){ return is_array($item) && trim((string)($item['rotulo'] ?? '')) !== ''; }));
	if(!$itens) return '';
	$rotulo = (string)($opcoes['rotulo'] ?? controles_texto('trilha', 'Breadcrumb'));
	$html = '<nav class="' . controles_esc(trim('c2fc-trilha ' . ($opcoes['classe'] ?? ''))) . '" aria-label="' . controles_esc($rotulo) . '"><ol class="c2fc-trilha-lista">';
	$ultimo = count($itens) - 1;
	foreach($itens as $i => $item){
		$texto = controles_esc(trim((string)$item['rotulo']));
		$url = controles_url_segura($item['url'] ?? '');
		if($i === $ultimo){
			$html .= '<li class="c2fc-trilha-item" aria-current="page"><span title="' . $texto . '">' . $texto . '</span></li>';
		} else if($url !== ''){
			$html .= '<li class="c2fc-trilha-item"><a href="' . controles_esc($url) . '" title="' . $texto . '">' . $texto . '</a></li>';
		} else {
			$html .= '<li class="c2fc-trilha-item"><span title="' . $texto . '">' . $texto . '</span></li>';
		}
	}
	return $html . '</ol></nav>';
}

/**
 * Sub-navegação de módulo (`[data-c2f-subnav]`): links de seção com ícone opcional; o item atual é o de `atual`
 * (id) ou o que tiver `'atual' => true`. Abaixo de 640 px o controles.js troca a faixa pelo seletor compacto.
 *
 * @param array $itens [['id' => 'ia', 'rotulo' => 'IA', 'url' => '/admin-ia/', 'icone' => 'bot'], ...]
 * @param array $opcoes rotulo (aria-label), atual (id), classe
 */
function controles_subnav(array $itens, array $opcoes = Array()){
	$rotulo = (string)($opcoes['rotulo'] ?? controles_texto('subnav', 'Module sections'));
	$atual = isset($opcoes['atual']) ? (string)$opcoes['atual'] : null;
	$html = '<nav data-c2f-subnav class="' . controles_esc(trim('c2fc-subnav ' . ($opcoes['classe'] ?? ''))) . '" aria-label="' . controles_esc($rotulo) . '">';
	foreach($itens as $item){
		if(!is_array($item) || trim((string)($item['rotulo'] ?? '')) === '') continue;
		$url = controles_url_segura($item['url'] ?? '');
		if($url === '') continue;
		$eAtual = !empty($item['atual']) || ($atual !== null && (string)($item['id'] ?? '') === $atual);
		$html .= '<a href="' . controles_esc($url) . '" class="c2fc-subnav-item"' . ($eAtual ? ' aria-current="page"' : '') . '>'
			. controles_icone($item['icone'] ?? '', 'c2fc-icone') . '<span>' . controles_esc($item['rotulo']) . '</span></a>';
	}
	return $html . '</nav>';
}

/**
 * Passos (stepper) de um fluxo: os anteriores a `atual` ficam concluídos, `atual` é o passo corrente
 * (`aria-current="step"`) e os seguintes pendentes. `url` opcional deixa o passo clicável.
 *
 * @param array $passos [['id' => 'dados', 'rotulo' => 'Dados', 'url' => '...'], ...]
 * @param mixed $atual id do passo atual (ou índice, a partir de 0)
 * @param array $opcoes rotulo (aria-label do <ol>), classe
 */
function controles_passos(array $passos, $atual = 0, array $opcoes = Array()){
	$passos = array_values(array_filter($passos, function($p){ return is_array($p) && trim((string)($p['rotulo'] ?? '')) !== ''; }));
	$indice = is_int($atual) ? $atual : 0;
	foreach($passos as $i => $p) if(!is_int($atual) && (string)($p['id'] ?? '') === (string)$atual) $indice = $i;
	$rotulo = (string)($opcoes['rotulo'] ?? controles_texto('passos', 'Steps'));
	$html = '<ol class="' . controles_esc(trim('c2fc-passos ' . ($opcoes['classe'] ?? ''))) . '" aria-label="' . controles_esc($rotulo) . '">';
	foreach($passos as $i => $p){
		$estado = $i < $indice ? 'concluido' : ($i === $indice ? 'atual' : 'pendente');
		$conteudo = '<span class="c2fc-passo-marcador" aria-hidden="true">' . ($i + 1) . '</span><span class="c2fc-passo-rotulo">' . controles_esc($p['rotulo']) . '</span>';
		$url = controles_url_segura($p['url'] ?? '');
		$html .= '<li class="c2fc-passo" data-estado="' . $estado . '"' . ($estado === 'atual' ? ' aria-current="step"' : '') . '>'
			. ($url !== '' && $estado !== 'atual' ? '<a href="' . controles_esc($url) . '">' . $conteudo . '</a>' : $conteudo) . '</li>';
	}
	return $html . '</ol>';
}

/**
 * Pills de filtro. Com `url` em cada filtro saem links (filtro feito pelo servidor; o ativo tem
 * `aria-current="page"`); sem `url`, botões `data-c2f-filtro` ligados pelo controles.js (`[data-c2f-filtros]`).
 *
 * @param array $filtros [['valor' => 'todos', 'rotulo' => 'Todos', 'contador' => 12, 'url' => '?status=todos'], ...]
 * @param array $opcoes ativo (valor ou lista), multiplo, rotulo (aria-label), id, classe
 */
function controles_filtros(array $filtros, array $opcoes = Array()){
	$ativos = array_map('strval', (array)($opcoes['ativo'] ?? Array()));
	$rotulo = (string)($opcoes['rotulo'] ?? controles_texto('filtros', 'Filters'));
	$links = false;
	foreach($filtros as $f) if(is_array($f) && controles_url_segura($f['url'] ?? '') !== '') $links = true;
	$atributos = Array('class' => trim('c2fc-filtros ' . ($opcoes['classe'] ?? '')), 'role' => 'group', 'aria-label' => $rotulo, 'id' => $opcoes['id'] ?? null);
	if(!$links) $atributos['data-c2f-filtros'] = !empty($opcoes['multiplo']) ? 'multiplo' : 'unico';
	$html = '<div' . controles_atributos($atributos) . '>';
	foreach($filtros as $f){
		if(!is_array($f) || trim((string)($f['rotulo'] ?? '')) === '') continue;
		$valor = (string)($f['valor'] ?? $f['rotulo']);
		$ativo = in_array($valor, $ativos, true);
		$conteudo = '<span>' . controles_esc($f['rotulo']) . '</span>'
			. (isset($f['contador']) && $f['contador'] !== '' ? '<span class="c2fc-filtro-contador">' . controles_esc($f['contador']) . '</span>' : '');
		$url = controles_url_segura($f['url'] ?? '');
		if($links){
			if($url === '') continue;
			$html .= '<a href="' . controles_esc($url) . '" class="c2fc-filtro"' . ($ativo ? ' aria-current="page"' : '') . '>' . $conteudo . '</a>';
		} else {
			$html .= '<button type="button" class="c2fc-filtro" data-c2f-filtro="' . controles_esc($valor) . '" aria-pressed="' . ($ativo ? 'true' : 'false') . '"'
				. (!empty($f['desabilitado']) ? ' disabled' : '') . '>' . $conteudo . '</button>';
		}
	}
	return $html . '</div>';
}

/**
 * Alerta em linha `.c2fc-alerta` (info, sucesso, aviso, erro): ícone, título opcional, mensagem e, com
 * `dispensavel`, o botão `[data-c2f-alerta-fechar]` (o controles.js esconde o alerta; nada é apagado).
 *
 * @param array $p tipo, titulo, mensagem (texto; `mensagem_html` = HTML do próprio sistema), dispensavel, id, classe, atributos
 */
function controles_alerta(array $p){
	$icones = Array('info' => 'info', 'sucesso' => 'circle-check', 'aviso' => 'triangle-alert', 'erro' => 'circle-x');
	$tipo = isset($icones[$p['tipo'] ?? '']) ? $p['tipo'] : 'info';
	$atributos = (array)($p['atributos'] ?? Array()) + Array('class' => trim('c2fc-alerta c2fc-alerta-' . $tipo . ' ' . ($p['classe'] ?? '')),
		'role' => $tipo === 'erro' ? 'alert' : 'status', 'id' => $p['id'] ?? null);
	$html = '<div' . controles_atributos($atributos) . '>' . controles_icone($icones[$tipo], 'c2fc-alerta-icone') . '<div class="c2fc-alerta-conteudo">';
	if(isset($p['titulo']) && $p['titulo'] !== '') $html .= '<p class="c2fc-alerta-titulo">' . controles_esc($p['titulo']) . '</p>';
	if(isset($p['mensagem_html'])) $html .= '<div class="c2fc-alerta-corpo">' . $p['mensagem_html'] . '</div>';
	else if(isset($p['mensagem']) && $p['mensagem'] !== '') $html .= '<p class="c2fc-alerta-corpo">' . controles_esc($p['mensagem']) . '</p>';
	$html .= '</div>';
	if(!empty($p['dispensavel'])) $html .= '<button type="button" class="c2fc-alerta-fechar" data-c2f-alerta-fechar aria-label="' . controles_esc(controles_texto('fechar', 'Close')) . '"><span aria-hidden="true">&times;</span></button>';
	return $html . '</div>';
}

/**
 * Drawer (painel lateral) sobre `<dialog data-c2f-drawer>`: cabeçalho com título e fechar, corpo rolável e rodapé
 * opcional. Abre com um botão `data-c2f-drawer-abrir="<id>"` ou `c2fControles.drawer.abrir('<id>')`.
 *
 * @param array $p id (obrigatório), titulo, corpo (HTML do sistema), rodape (HTML do sistema), lado (right|left),
 *                 largura (ex.: '32rem'), classe
 */
function controles_drawer(array $p){
	$id = preg_replace('/[^a-z0-9_-]/i', '', (string)($p['id'] ?? ''));
	if($id === '') return '';
	$lado = ($p['lado'] ?? 'right') === 'left' ? 'left' : 'right';
	$largura = (string)($p['largura'] ?? '');
	$atributos = Array('id' => $id, 'data-c2f-drawer' => $lado, 'aria-labelledby' => $id . '-titulo', 'class' => trim('c2fc-drawer ' . ($p['classe'] ?? '')),
		'data-c2f-drawer-largura' => preg_match('/^\d{1,4}(\.\d{1,2})?(rem|px|vw|%)$/D', $largura) ? $largura : null);
	return '<dialog' . controles_atributos($atributos) . '>'
		. '<header class="c2fc-drawer-cabecalho"><h2 id="' . $id . '-titulo" class="c2fc-drawer-titulo">' . controles_esc($p['titulo'] ?? '') . '</h2>'
		. '<button type="button" class="c2fc-drawer-fechar" data-c2f-drawer-fechar aria-label="' . controles_esc(controles_texto('fechar', 'Close')) . '"><span aria-hidden="true">&times;</span></button></header>'
		. '<div class="c2fc-drawer-corpo">' . ($p['corpo'] ?? '') . '</div>'
		. (isset($p['rodape']) && $p['rodape'] !== '' ? '<footer class="c2fc-drawer-rodape">' . $p['rodape'] . '</footer>' : '')
		. '</dialog>';
}


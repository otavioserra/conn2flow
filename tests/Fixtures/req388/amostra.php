<?php
declare(strict_types=1);

/**
 * REQ-388: monta a amostra da galeria com as fontes reais do Core, lidas a cada requisição.
 *
 * Real: layout, topbar, menu e componentes (`gestor/resources` e módulos), ajudantes `controles_*`, `interface_*` e
 * `aparencia_*`, textos do variables.json e dos módulos, CSS e JS de `gestor/assets`.
 * Da galeria: a arrumação dos blocos, os dados fictícios e os rótulos de textos.json.
 * Sem banco: as funções `banco_*` abaixo respondem com os mesmos arquivos que alimentam as tabelas.
 */

const GALERIA_RAIZ = __DIR__ . '/../../..';
const GALERIA_IDIOMAS = ['pt-br', 'en'];
const GALERIA_ABAS = ['visao-geral', 'controles', 'formularios', 'navegacao', 'listas', 'feedback'];
const GALERIA_JS = ['interface/controles.js', 'interface/vazio-svg.js', 'interface/interface-listar-tailwind.js',
    'interface/interface-tailwind.js', 'global/global.js', 'global/admin-tailwind.js', 'global/admin-topbar.js'];

/** Caminho de uma fonte real. Se o Core a mover ou apagar, a galeria para e diz qual foi. */
function galeria_fonte(string $relativo): string
{
    $caminho = GALERIA_RAIZ . '/gestor/' . $relativo;
    if (!is_file($caminho)) throw new RuntimeException('Fonte real ausente: gestor/' . $relativo);
    return $caminho;
}

function galeria_ler(string $relativo): string
{
    return (string)file_get_contents(galeria_fonte($relativo));
}

function galeria_json(string $conteudo): array
{
    return json_decode($conteudo, true, 512, JSON_THROW_ON_ERROR);
}

function galeria_recurso(string $tipo, string $id, ?string $modulo = null, string $ext = 'html'): string
{
    return ($modulo ? "modulos/$modulo/" : '') . "resources/{$GLOBALS['_GESTOR']['linguagem-codigo']}/$tipo/$id/$id.$ext";
}

// ---------------------------------------------------------------- no lugar do banco

function banco_escape_field($valor) { return addslashes((string)$valor); }
function banco_campos_virgulas($campos) { return implode(',', $campos); }
function banco_campo_existe($campo, $tabela) { return false; }
function banco_select($params = false) { return []; }
function banco_insert_name($campos, $tabela) { return true; }
function banco_select_name($campos, $tabela, $extra = '')
{
    if ($tabela === 'sessoes') return [['id_sessoes' => 1]];
    if ($tabela !== 'componentes' || preg_match("/WHERE id='([^']+)'/", $extra, $id) !== 1) return [];
    $modulo = preg_match("/ modulo='([^']+)'/", $extra, $m) === 1 ? $m[1] : null;
    galeria_fonte(galeria_recurso('components', $id[1], $modulo));
    return [['id' => $id[1], 'modulo' => $modulo, 'css_compiled' => null, 'html_extra_head' => null]];
}
/** Única consulta em uso: o catálogo de temas (aparencia_catalogo). */
function banco_sql($sql)
{
    if (!str_contains($sql, 'FROM themes')) return [];
    $linhas = [];
    foreach (['base' => 'resources/themes/', 'idioma' => "resources/{$GLOBALS['_GESTOR']['linguagem-codigo']}/themes/"] as $origem => $pasta) {
        if ($origem === 'idioma' && !is_file(GALERIA_RAIZ . "/gestor/{$pasta}themes.json")) continue;
        foreach (galeria_json(galeria_ler($pasta . 'themes.json')) as $tema) {
            $css = "$pasta{$tema['id']}/{$tema['id']}.css";
            $exigido = $origem === 'base' || is_file(GALERIA_RAIZ . "/gestor/$css");
            $linhas[] = $tema + ['origem' => $origem, 'project' => null, 'css' => $exigido ? galeria_ler($css) : ''];
        }
    }
    return $linhas;
}

// ---------------------------------------------------------------- partida e textos

function galeria_iniciar(string $idioma): void
{
    global $_GESTOR;
    $gestor = GALERIA_RAIZ . '/gestor/';
    $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
    $_GESTOR = ['ROOT_PATH' => $gestor, 'modulos-path' => $gestor . 'modulos/', 'bibliotecas-path' => $gestor . 'bibliotecas/',
        'assets-path' => $gestor . 'assets/', 'linguagem-codigo' => $idioma, 'linguagem-padrao' => 'pt-br', 'url-raiz' => '/',
        'development-env' => true, 'session-id' => 'galeria', 'session-accessed' => true, 'session-accessed-clean' => true, 'versao' => '3', 'layout#framework_css' => 'tailwindcss', 'pagina#framework_css' => 'tailwindcss',
        'recursos-incluidos-hashes' => [], 'html-extra-head' => [], 'css' => [], 'css-precompiled' => [], 'css-compiled' => [], 'javascript' => []];
    foreach (['gestor', 'modelo', 'controles', 'interface', 'interface-listar-tailwind', 'assets-externos'] as $biblioteca) {
        require_once galeria_fonte("bibliotecas/$biblioteca.php");
        $_GESTOR['bibliotecas-inseridas'][$biblioteca] = true;
    }

    // As mesmas fontes da tabela `variaveis`.
    foreach (galeria_json(galeria_ler("resources/$idioma/variables.json")) as $v) $_GESTOR['variaveis'][$v['modulo'] ?? '_global_'][$v['id']] = $v['value'];
    foreach (['interface', 'dashboard', 'admin-categorias'] as $modulo) {
        foreach (galeria_json(galeria_ler("modulos/$modulo/$modulo.json"))['resources'][$idioma]['variables'] ?? [] as $v) $_GESTOR['variaveis'][$modulo][$v['id']] ??= $v['value'];
    }
}

/** Texto próprio da galeria. */
function galeria_texto(string $chave): string
{
    static $textos;
    $textos ??= galeria_json((string)file_get_contents(__DIR__ . '/textos.json'));
    return $textos[$GLOBALS['_GESTOR']['linguagem-codigo']][$chave] ?? throw new RuntimeException("Texto da galeria ausente: $chave");
}

/** Texto real do Core. */
function galeria_variavel(string $id, ?string $modulo = null): string
{
    $valor = (string)gestor_variaveis(['id' => $id] + ($modulo ? ['modulo' => $modulo] : []));
    return $valor !== '' ? $valor : throw new RuntimeException('Variável real ausente: ' . ($modulo ? "$modulo/" : '') . $id);
}

/** Troca `#marcador#` e `@[[variavel]]@`; variável sem valor é erro, não texto cru na tela. */
function galeria_preencher(string $html, array $valores, ?string $modulo = null): string
{
    return (string)preg_replace_callback('/@\[\[([\w#-]+)\]\]@/', fn($m) => controles_esc(galeria_variavel($m[1], $modulo)), strtr($html, $valores));
}

/** Célula `<!-- nome < --> … <!-- nome > -->` de um componente real. */
function galeria_celula(string $html, string $nome): string
{
    $celula = (string)modelo_tag_val($html, "<!-- $nome < -->", "<!-- $nome > -->");
    return trim($celula) !== '' ? $celula : throw new RuntimeException("Fonte real mudou: célula \"$nome\" ausente");
}

function galeria_celula_trocar(string $html, string $nome, string $conteudo): string
{
    galeria_celula($html, $nome);
    return (string)modelo_tag_in($html, "<!-- $nome < -->", "<!-- $nome > -->", $conteudo);
}

// ---------------------------------------------------------------- blocos da galeria

function galeria_bloco(string $chave, string $conteudo, string $classe = 'space-y-4'): string
{
    return '<section class="min-w-0 rounded-[var(--c2fc-raio-lg)] border border-[var(--c2fc-borda-base)] bg-[var(--c2fc-superficie)] p-4 shadow-[var(--c2fc-sombra-1)]" data-bloco="' . $chave . '">'
        . '<h2 class="c2fc-titulo-secao">' . controles_esc(galeria_texto($chave)) . '</h2><div class="mt-3 ' . $classe . '">' . $conteudo . '</div></section>';
}

/** Uma linha da matriz: o mesmo controle real em vários estados. `hover` e `foco` são forçados pelo amostra.js. */
function galeria_estados(string $chave, array $celulas): string
{
    $html = '';
    foreach ($celulas as $estado => $controle) {
        $html .= '<div class="flex min-w-0 flex-col gap-1" data-estado="' . $estado . '"><span class="text-xs text-[var(--c2fc-tx-3)]">' . controles_esc(galeria_texto("estado-$estado")) . '</span><div class="min-w-0">' . $controle . '</div></div>';
    }
    return '<div class="border-b border-[var(--c2fc-borda-suave)] pb-4 last:border-0 last:pb-0" data-controle="' . $chave . '"><h3 class="mb-2 text-sm font-semibold text-[var(--c2fc-tx-forte)]">' . controles_esc(galeria_texto($chave)) . '</h3>'
        . '<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">' . $html . '</div></div>';
}

function galeria_acao(string $acao, string $rotulo, string $variante = 'secundario'): string
{
    return controles_botao(['rotulo' => $rotulo, 'variante' => $variante, 'atributos' => ['data-galeria' => $acao]]);
}

function galeria_opcoes(): array
{
    return ['a' => galeria_texto('opcao-a'), 'b' => galeria_texto('opcao-b'), 'c' => galeria_texto('opcao-c')];
}

function galeria_paragrafo(string $chave): string
{
    return '<p class="c2fc-texto">' . controles_esc(galeria_texto($chave)) . '</p>';
}

/** Nomes e ícones de módulos reais, para o menu e os cartões. */
function galeria_modulos(): array
{
    $todos = array_column(galeria_json(galeria_ler("resources/{$GLOBALS['_GESTOR']['linguagem-codigo']}/modules.json")), null, 'id');
    return array_map(function ($id) use ($todos) {
        $m = $todos[$id] ?? throw new RuntimeException("Módulo real ausente: $id");
        return ['id' => $id, 'nome' => $m['titulo'] ?: $m['nome'], 'icone' => $m['icone_tailwind']];
    }, ['admin-categorias', 'usuarios', 'admin-paginas', 'menus', 'admin-arquivos']);
}

/** Componente real do Painel: o cartão de módulo. */
function galeria_cartoes(int $quantidade): string
{
    $grade = galeria_celula(gestor_componente(['id' => 'dashboard-cards-tailwind', 'modulo' => 'dashboard']), 'cards-container');
    $cartao = galeria_celula($grade, 'card');
    $html = '';
    foreach (array_slice(galeria_modulos(), 0, $quantidade) as $m) {
        $html .= galeria_preencher($cartao, ['#modulo-has-image-class#' => '', '#modulo-id#' => $m['id'], '#modulo-order#' => '0', '#modulo-link#' => '#',
            '#modulo-imagem-tag#' => '', '#modulo-svg#' => controles_icone($m['icone'], 'size-10'), '#modulo-nome#' => controles_esc($m['nome']),
            '#modulo-grupo#' => controles_esc(galeria_texto('grupo')), '#modulo-descricao#' => controles_esc(galeria_texto('cartao-descricao')), '#modulo-atalho-adicionar#' => '',
            '#modulo-manual-classe#' => '', '#modulo-manual-link#' => '#', '#modulo-manual-tooltip#' => 'Manual', '#modulo-docs-classe#' => '', '#modulo-docs-link#' => '#', '#modulo-docs-tooltip#' => 'Docs'], 'dashboard');
    }
    return galeria_celula_trocar($grade, 'card', $html);
}

function galeria_tabela(): string
{
    $linhas = '';
    foreach (['registro-1' => 'A', 'registro-2' => 'I', 'registro-3' => 'A'] as $nome => $status) {
        $linhas .= '<tr><td><a href="#">' . controles_esc(galeria_texto($nome)) . '</a></td><td>' . interface_status_selo($status) . '</td></tr>';
    }
    return '<div class="c2fc-tabela-caixa"><table class="c2fc-tabela"><thead><tr><th scope="col">' . controles_esc(galeria_variavel('form-name-label', 'admin-categorias')) . '</th><th scope="col">'
        . controles_esc(galeria_variavel('field-status', 'interface')) . '</th></tr></thead><tbody>' . $linhas . '</tbody></table></div>';
}

// ---------------------------------------------------------------- abas

function galeria_aba_visao_geral(): string
{
    $t = 'galeria_texto';
    return '<div class="grid gap-4 xl:grid-cols-2">'
        . galeria_bloco('bloco-acoes', '<div class="flex flex-wrap gap-2">' . controles_botao(['rotulo' => $t('acao-salvar'), 'icone' => 'save']) . controles_botao(['rotulo' => $t('acao-voltar'), 'variante' => 'secundario'])
            . galeria_acao('confirmar', $t('acao-excluir'), 'perigo') . controles_botao(['rotulo' => $t('acao-mais'), 'variante' => 'fantasma']) . '</div>'
            . controles_alerta(['tipo' => 'info', 'titulo' => $t('alerta-info-titulo'), 'mensagem' => $t('alerta-info')]))
        . galeria_bloco('bloco-campos', controles_campo(['name' => 'vg-nome', 'rotulo' => $t('campo-nome'), 'valor' => $t('registro-1')])
            . controles_campo(['tipo' => 'select', 'name' => 'vg-grupo', 'rotulo' => $t('campo-grupo'), 'opcoes' => galeria_opcoes(), 'valor' => 'a'])
            . controles_campo(['tipo' => 'chave', 'name' => 'vg-ativo', 'rotulo' => $t('campo-ativo'), 'marcado' => true]))
        . '</div>' . galeria_bloco('bloco-tabela', galeria_tabela()) . galeria_bloco('bloco-cartoes', galeria_cartoes(3));
}

function galeria_aba_controles(): string
{
    $t = 'galeria_texto';
    $botao = fn(string $v, array $extra = []) => controles_botao(['rotulo' => $t(['primario' => 'acao-salvar', 'secundario' => 'acao-voltar', 'perigo' => 'acao-excluir'][$v]), 'variante' => $v] + $extra);
    $botoes = fn(string $v) => ['normal' => $botao($v), 'hover' => $botao($v), 'foco' => $botao($v), 'desabilitado' => $botao($v, ['desabilitado' => true]),
        'carregando' => $botao($v, ['classe' => 'loading', 'atributos' => ['aria-busy' => 'true']])];
    $n = 0;
    $campo = function (array $p) use (&$n, $t) { return controles_campo($p + ['name' => 'ct-' . ++$n, 'atributos' => ['aria-label' => $t('campo-nome')]]); };
    $select = function (array $p = []) use (&$n, $t) { return controles_select($p + ['name' => 'ct-' . ++$n, 'opcoes' => galeria_opcoes(), 'valor' => 'a', 'atributos' => ['aria-label' => $t('campo-grupo')]]); };
    $chave = function (array $p = []) use (&$n, $t) { return controles_chave($p + ['name' => 'ct-' . ++$n, 'dica' => $t('campo-ativo')]); };
    $linha = fn(array $a = []) => '<button' . controles_atributos($a + ['type' => 'button', 'class' => 'c2fc-acao c2fc-cor-blue', 'aria-label' => $t('acao-editar')]) . '>' . controles_icone('pencil', '') . '</button>';
    $nome = $t('registro-1');
    return galeria_bloco('bloco-botoes', galeria_estados('botao-primario', $botoes('primario')) . galeria_estados('botao-secundario', $botoes('secundario')) . galeria_estados('botao-perigo', $botoes('perigo'))
            . galeria_estados('botao-linha', ['normal' => $linha(), 'hover' => $linha(), 'foco' => $linha(), 'desabilitado' => $linha(['disabled' => true])]))
        . galeria_bloco('bloco-entradas', galeria_estados('entrada', ['normal' => $campo(['valor' => $nome]), 'hover' => $campo(['valor' => $nome]), 'foco' => $campo(['valor' => $nome]),
                'vazio' => $campo(['placeholder' => $t('campo-exemplo')]), 'erro' => $campo(['valor' => '@', 'erro' => $t('campo-erro')]),
                'desabilitado' => $campo(['valor' => $nome, 'desabilitado' => true]), 'somente-leitura' => $campo(['valor' => $nome, 'somente_leitura' => true])])
            . galeria_estados('selecao', ['normal' => $select(), 'hover' => $select(), 'foco' => $select(), 'vazio' => $select(['valor' => '', 'placeholder' => galeria_variavel('controles-selecione')]),
                'erro' => $select(['atributos' => ['aria-invalid' => 'true', 'aria-label' => $t('campo-grupo')]]), 'desabilitado' => $select(['desabilitado' => true]), 'aberto' => $select(['id' => 'galeria-aberto', 'busca' => true])])
            . galeria_estados('chave', ['desligado' => $chave(), 'ligado' => $chave(['marcado' => true]), 'foco' => $chave(['marcado' => true]), 'desabilitado' => $chave(['marcado' => true, 'desabilitado' => true])]));
}

function galeria_aba_formularios(): string
{
    $t = 'galeria_texto';
    $v = fn(string $id) => controles_esc(galeria_variavel($id, 'admin-categorias'));
    // Tela real do piloto (Categorias > Adicionar) dentro do formulário real de edição.
    $select = fn(string $nome) => controles_select(['name' => $nome, 'opcoes' => galeria_opcoes(), 'placeholder' => galeria_variavel('controles-selecione')]);
    $pagina = galeria_preencher(galeria_ler(galeria_recurso('pages', 'admin-categorias-adicionar', 'admin-categorias')), ['#form-name-label#' => $v('form-name-label'),
        '#form-name-placeholder#' => $v('form-name-placeholder'), '#form-module-label#' => $v('form-module-label'), '#select-module#' => $select('modulo'), '#select-plugin#' => $select('plugin')], 'admin-categorias');
    $form = gestor_componente(['id' => 'interface-formulario-edicao-tailwind']);
    foreach (['botoes', 'nao-alterar-id', 'historico'] as $celula) $form = galeria_celula_trocar($form, $celula, '');
    foreach (['cel-th' => ['meta-criado', 'meta-versao'], 'cel-td' => ['meta-criado-valor', 'meta-versao-valor']] as $celula => $chaves) {
        $modelo = galeria_celula($form, $celula);
        $form = galeria_celula_trocar($form, $celula, implode('', array_map(fn($c) => strtr($modelo, ['#meta-titulo#' => $t($c), '#meta-dado#' => $t($c)]), $chaves)));
    }
    $form = galeria_preencher($form, ['#titulo#' => $t('form-titulo'), '#form-id#' => 'form-real', '#form-name#' => 'form-real', '#form-action#' => '#', '#form-registro-id#' => 'exemplo', '#form-page#' => $pagina,
        '#form-button-title#' => controles_esc(galeria_variavel('form-button-title', 'interface')), '#form-button-value#' => controles_esc(galeria_variavel('form-button-value', 'interface')), '#botoes-rodape#' => '']);
    $campos = controles_campo(['name' => 'fm-nome', 'rotulo' => $t('campo-nome'), 'obrigatorio' => true, 'ajuda' => $t('campo-ajuda'), 'placeholder' => $t('campo-exemplo')])
        . controles_campo(['tipo' => 'email', 'name' => 'fm-email', 'rotulo' => $t('campo-email'), 'valor' => 'exemplo@', 'erro' => $t('campo-email-erro')])
        . controles_campo(['tipo' => 'select', 'multiplo' => true, 'busca' => true, 'name' => 'fm-grupos', 'rotulo' => $t('campo-grupos'), 'opcoes' => galeria_opcoes(), 'valor' => ['a', 'b']])
        . controles_campo(['tipo' => 'data', 'name' => 'fm-data', 'rotulo' => $t('campo-data'), 'valor' => '2026-01-15'])
        . controles_campo(['name' => 'fm-id', 'rotulo' => $t('campo-id'), 'valor' => 'exemplo', 'desabilitado' => true])
        . controles_campo(['tipo' => 'chave', 'name' => 'fm-ativo', 'rotulo' => $t('campo-ativo'), 'marcado' => true])
        . '<div class="sm:col-span-2">' . controles_campo(['tipo' => 'area', 'name' => 'fm-descricao', 'rotulo' => $t('campo-descricao'), 'valor' => $t('cartao-descricao'), 'linhas' => 3]) . '</div>';
    return '<div data-bloco="bloco-tela-real">' . $form . '</div>' . galeria_bloco('bloco-ajudantes', $campos, 'grid gap-4 sm:grid-cols-2');
}

function galeria_aba_navegacao(): string
{
    $t = 'galeria_texto';
    $modulos = galeria_modulos();
    return galeria_bloco('bloco-moldura', galeria_paragrafo('moldura-ajuda'))
        . galeria_bloco('bloco-trilha', controles_trilha([['rotulo' => $t('grupo'), 'url' => '#'], ['rotulo' => $modulos[0]['nome'], 'url' => '/admin-categorias/'], ['rotulo' => $t('registro-1')]]))
        . galeria_bloco('bloco-subnav', controles_subnav(array_map(fn($m) => ['id' => $m['id'], 'rotulo' => $m['nome'], 'url' => "/{$m['id']}/", 'icone' => $m['icone']], array_slice($modulos, 0, 4)), ['atual' => 'usuarios']))
        . galeria_bloco('bloco-abas', controles_abas([['id' => 'dados', 'rotulo' => $t('aba-dados'), 'conteudo' => galeria_paragrafo('aba-dados-texto')], ['id' => 'acesso', 'rotulo' => $t('aba-acesso'), 'conteudo' => galeria_paragrafo('aba-acesso-texto')]]))
        . galeria_bloco('bloco-passos', controles_passos([['id' => 'a', 'rotulo' => $t('passo-1')], ['id' => 'b', 'rotulo' => $t('passo-2')], ['id' => 'c', 'rotulo' => $t('passo-3')]], 'b'))
        . galeria_bloco('bloco-filtros', controles_filtros([['valor' => 'todos', 'rotulo' => $t('filtro-todos'), 'contador' => 12], ['valor' => 'ativos', 'rotulo' => $t('filtro-ativos'), 'contador' => 9],
            ['valor' => 'arquivo', 'rotulo' => $t('filtro-arquivo'), 'desabilitado' => true]], ['ativo' => 'todos']));
}

/** Listagem real (`interface-listar-tailwind`): componente, configuração PHP e controlador; só as linhas são fictícias. */
function galeria_aba_listas(): string
{
    global $_GESTOR;
    $t = 'galeria_texto';
    $_GESTOR = ['modulo' => 'galeria', 'opcao' => 'listar', 'caminho-total' => 'galeria-lista/', 'pagina#titulo' => $t('lista-titulo'), 'pagina' => ''] + $_GESTOR;
    interface_listar_tailwind_finalizar([
        'banco' => ['nome' => 'galeria', 'campos' => ['nome', 'status'], 'id' => 'id', 'status' => 'status'],
        'tabela' => ['colunas' => [['id' => 'nome', 'nome' => galeria_variavel('form-name-label', 'admin-categorias'), 'ordenar' => 'asc'],
            ['id' => 'selo', 'nome' => galeria_variavel('field-status', 'interface'), 'nao_ordenar' => true, 'formatar' => ['id' => 'galeria']]]],
        'opcoes' => ['editar' => ['url' => 'editar/', 'tooltip' => $t('acao-editar'), 'icon' => 'edit', 'cor' => 'basic blue'],
            'excluir' => ['opcao' => 'excluir', 'tooltip' => $t('acao-excluir'), 'icon' => 'trash alternate', 'cor' => 'basic red']],
        'botoes' => ['adicionar' => ['url' => '#', 'rotulo' => $t('acao-adicionar'), 'tooltip' => $t('acao-adicionar'), 'icon' => 'plus circle', 'cor' => 'blue']],
    ]);
    $estados = controles_filtros(array_map(fn($e) => ['valor' => $e, 'rotulo' => $t("lista-$e")], ['normal', 'vazio', 'busca', 'carregando', 'erro']), ['id' => 'galeria-lista-estado', 'ativo' => 'normal', 'rotulo' => $t('bloco-lista-estado')]);
    return galeria_bloco('bloco-lista-estado', $estados) . galeria_preencher($_GESTOR['pagina'], []);
}

function galeria_aba_feedback(): string
{
    $t = 'galeria_texto';
    $alertas = $avisos = '';
    foreach (['info', 'sucesso', 'aviso', 'erro'] as $tipo) $alertas .= controles_alerta(['tipo' => $tipo, 'titulo' => $t("alerta-$tipo-titulo"), 'mensagem' => $t("alerta-$tipo"), 'dispensavel' => $tipo === 'aviso']);
    foreach (['info', 'sucesso', 'alerta', 'erro'] as $tipo) $avisos .= galeria_acao("aviso-$tipo", $t("toast-$tipo"));
    return galeria_bloco('bloco-alertas', $alertas)
        . galeria_bloco('bloco-dialogos', '<div class="flex flex-wrap gap-2">' . galeria_acao('alerta', $t('dialogo-alerta')) . galeria_acao('confirmar', $t('dialogo-confirmar'), 'perigo') . galeria_acao('perguntar', $t('dialogo-perguntar'))
            . controles_botao(['rotulo' => $t('dialogo-lateral'), 'variante' => 'secundario', 'atributos' => ['data-c2f-drawer-abrir' => 'galeria-lateral']])
            . galeria_acao('modal-alerta', $t('modal-alerta')) . galeria_acao('modal-delecao', $t('modal-delecao')) . '</div>')
        . galeria_bloco('bloco-avisos', '<div class="flex flex-wrap gap-2">' . $avisos . '</div>')
        . galeria_bloco('bloco-carregando', '<div data-galeria-carregando class="min-h-24 rounded-[var(--c2fc-raio-md)] bg-[var(--c2fc-superficie-2)] p-4">' . galeria_paragrafo('carregando-texto') . '</div>' . galeria_acao('carregando', $t('carregando-alternar')))
        . galeria_bloco('bloco-vazio', '<div data-galeria-vazio="lista-vazia"></div><div data-galeria-vazio="sucesso"></div><div data-galeria-vazio="erro"></div>', 'grid gap-4 sm:grid-cols-3')
        . controles_drawer(['id' => 'galeria-lateral', 'titulo' => $t('dialogo-lateral'), 'corpo' => controles_campo(['name' => 'dr-nome', 'rotulo' => $t('campo-nome'), 'valor' => $t('registro-1')]), 'rodape' => controles_botao(['rotulo' => $t('acao-salvar')])]);
}

// ---------------------------------------------------------------- moldura do painel

/** As células do menu são as do componente; a montagem repete a de gestor_pagina_menu(), que depende do banco e do roteador. */
function galeria_menu(): string
{
    $menu = gestor_componente(['id' => 'menu-principal-sistema-tailwind']);
    $itens = '';
    foreach (galeria_modulos() as $i => $m) {
        $item = galeria_celula_trocar(galeria_celula_trocar(galeria_celula($menu, 'item'), 'icon-2', ''), 'icon', galeria_celula($menu, 'icon'));
        if ($i === 0) $item = preg_replace('/<a\b/', '<a aria-current="page"', $item, 1);
        $itens .= strtr($item, ['#icon-lucide#' => gestor_pagina_menu_icone_lucide_atributo($m['icone']), '#icon#' => $m['icone'], '#nome#' => controles_esc($m['nome']), '#link#' => "/{$m['id']}/",
            '#class#' => $i === 0 ? ' bg-[var(--c2fc-lateral-ativo)] text-[var(--c2fc-lateral-ativo-texto)]' : '']);
    }
    $grupo = strtr(galeria_celula($menu, 'categoria'), ['#categoria-nome#' => controles_esc(galeria_texto('grupo')), '<!-- itemMenu -->' => $itens]);
    return galeria_celula_trocar(galeria_celula($menu, 'conteiner'), 'itemContCel', strtr(galeria_celula($menu, 'itemContCel'), ['#itemCont#' => $grupo]));
}

function galeria_topbar(): string
{
    $paleta = array_map(fn($m) => ['id' => 'p:' . $m['id'], 'nome' => $m['nome'], 'url' => "/{$m['id']}/", 'icone' => $m['icone'], 'tipo' => 'modulo', 'grupo' => ''], galeria_modulos());
    $estado = ['catalogo' => [], 'favoritos' => [], 'atual' => null, 'disponivel' => false, 'larguraConteudo' => 'full', 'paleta' => $paleta];
    $html = gestor_usuario_avatar_html_aplicar(gestor_componente(['id' => 'admin-topbar-tailwind']), 'topbar-avatar', ['url' => null, 'origem' => 'nenhum']);
    return galeria_preencher($html, ['#topbar-nome#' => controles_esc(galeria_texto('pessoa')), '#topbar-email#' => 'exemplo@exemplo.invalid', '#topbar-perfil#' => controles_esc(galeria_texto('perfil')),
        '#topbar-state#' => controles_esc(json_encode($estado)), '@[[pagina#url-raiz]]@' => '/', '@[[pagina#logo-url]]@' => '/images/logo-principal.png', '@[[pagina#logo-icone-url]]@' => '/images/LogomarcaIcone.png']);
}

function galeria_modais(): string
{
    $v = fn(string $id) => controles_esc(galeria_variavel($id, 'interface'));
    return strtr(gestor_componente(['id' => 'interface-alerta-modal-tailwind']), ['#titulo#' => $v('alert-title'), '#botao-ok#' => $v('alert-button-ok')])
        . strtr(gestor_componente(['id' => 'interface-delecao-modal-tailwind']), ['#titulo#' => $v('delete-confirm-title'), '#mensagem#' => $v('delete-confirm-menssage'),
            '#botao-cancelar#' => $v('delete-confirm-button-cancel'), '#botao-confirmar#' => $v('delete-confirm-button-confirm')]);
}

/** A página do iframe: o layout administrativo real com a amostra no lugar do corpo. */
function galeria_amostra(string $tema): string
{
    global $_GESTOR;
    $idioma = $_GESTOR['linguagem-codigo'];
    $temas = aparencia_catalogo();
    if (!isset($temas[$tema])) throw new RuntimeException("Tema fora do catálogo: $tema");
    $corpo = controles_abas(array_map(fn($id) => ['id' => $id, 'rotulo' => galeria_texto("aba-$id"), 'conteudo' => '<div class="space-y-4">' . ('galeria_aba_' . str_replace('-', '_', $id))() . '</div>'], GALERIA_ABAS));

    galeria_fonte('assets/interface/controles.css');
    $css = '<title>' . controles_esc(galeria_texto('titulo')) . '</title><link rel="stylesheet" href="/_galeria/tailwind.css">' . recursos_tag_css('interface/controles.css', '1')
        . '<style>' . galeria_ler(galeria_recurso('layouts', 'layout-administrativo-tailwind', null, 'css')) . galeria_ler(galeria_recurso('components', 'dashboard-cards-tailwind', 'dashboard', 'css')) . '</style>'
        . '<style data-c2f-css-role="appearance">' . implode("\n", array_filter(array_column($temas, 'css'))) . '</style>';

    $dados = ['raiz' => '/', 'raizSemLang' => '/', 'language' => $idioma, 'moduloOpcao' => 'galeria', 'controlesTextos' => controles_textos(), 'csrfToken' => 'galeria',
        'interface' => ['lista' => $_GESTOR['javascript-vars']['interface']['lista']]];
    $selo = fn(string $s) => '<span class="c2fc-rotulo c2fc-cor-' . ($s === 'A' ? 'green' : 'grey') . '">' . controles_esc(galeria_variavel($s === 'A' ? 'field-status-active' : 'field-status-inactive', 'interface')) . '</span>';
    $linhas = array_map(fn($r, $s) => ['id' => $r, 'nome' => galeria_texto($r), 'status' => $s, 'selo' => $selo($s)], ['registro-1', 'registro-2', 'registro-3', 'registro-4'], ['A', 'I', 'A', 'A']);
    $chaves = ['dialogo-mensagem', 'dialogo-pergunta', 'toast-mensagem', 'form-enviado', 'vazio-titulo', 'vazio-texto', 'registro-1'];
    $json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    // amostra.js vem antes dos controladores reais: isola armazenamento e rede deste documento.
    $js = '<script>var gestor = ' . $json($dados) . ', galeriaDados = ' . $json(['linhas' => $linhas, 'textos' => array_combine($chaves, array_map('galeria_texto', $chaves))]) . ';</script><script src="/_galeria/amostra.js"></script>'
        . implode('', assets_externos_tags('jquery', GALERIA_RAIZ . '/gestor/assets/vendor/', '/vendor/')['js']);
    foreach (GALERIA_JS as $arquivo) { galeria_fonte("assets/$arquivo"); $js .= recursos_tag_js($arquivo, '1'); }

    $html = galeria_ler(galeria_recurso('layouts', 'layout-administrativo-tailwind'));
    if (!aparencia_html_suportado($html)) throw new RuntimeException('Fonte real mudou: o layout administrativo não declara data-c2f-aparencias');
    $html = galeria_preencher($html, ['<!-- pagina#titulo -->' => '', '<!-- pagina#css -->' => $css, '<!-- pagina#js -->' => $js, '@[[pagina#menu]]@' => galeria_menu(), '@[[admin-topbar]]@' => galeria_topbar(),
        '@[[pagina#corpo]]@' => $corpo . galeria_modais(), '@[[pagina#url-raiz]]@' => '/', '@[[gestor#versao]]@' => 'UI 3.0']);
    return aparencia_html_aplicar((string)preg_replace('/<html lang="[^"]*"/', '<html lang="' . $idioma . '"', $html, 1), $tema);
}

/** CSS das utilities, pelo compilador do repositório (tailwind-worker.mjs) e com o tema central do Core. `$extras`: outras fontes. */
function galeria_tailwind(array $extras = []): string
{
    $fontes = [__FILE__, galeria_fonte('assets/global/admin-topbar.js'), galeria_fonte('assets/global/global.js'), ...$extras];
    foreach (GALERIA_IDIOMAS as $idioma) {
        foreach (["resources/$idioma/layouts/layout-administrativo-tailwind/*.html", "resources/$idioma/components/admin-topbar-tailwind/*.html", "resources/$idioma/components/menu-principal-sistema-tailwind/*.html",
            "resources/$idioma/components/interface-*-tailwind/*.html", "modulos/dashboard/resources/$idioma/components/dashboard-cards-tailwind/*.html", "modulos/admin-categorias/resources/$idioma/pages/admin-categorias-adicionar/*.html"] as $padrao) {
            array_push($fontes, ...(glob(GALERIA_RAIZ . "/gestor/$padrao") ?: throw new RuntimeException("Fonte real ausente: gestor/$padrao")));
        }
    }
    $central = galeria_fonte('assets/tailwindcss/system-input.css');
    $worker = galeria_fonte('controladores/agents/arquitetura/tailwind-worker.mjs');
    $modulos = GALERIA_RAIZ . '/node_modules';
    $chave = hash('sha256', implode('', array_map('sha1_file', [...$fontes, $central, $worker, "$modulos/tailwindcss/package.json"])));
    $css = sys_get_temp_dir() . "/c2f-galeria-$chave.css";
    if (is_file($css)) return (string)file_get_contents($css);

    $caminho = fn(string $p) => str_replace('\\', '/', (string)realpath($p));
    $entrada = sys_get_temp_dir() . "/c2f-galeria-$chave." . getmypid() . '.input.css'; // Testes em paralelo compilam ao mesmo tempo.
    file_put_contents($entrada, '@import "' . $caminho($central) . "\";\n" . implode('', array_map(fn($f) => '@source "' . $caminho($f) . "\";\n", $fontes)));
    $processo = proc_open(['node', $caminho($worker), '--node-modules=' . $caminho($modulos), '--jobs=1'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $canos, $caminho(GALERIA_RAIZ));
    fwrite($canos[0], json_encode(['id' => 'galeria', 'input' => $entrada, 'minify' => true]) . "\n");
    fclose($canos[0]);
    $saida = explode("\n", trim((string)stream_get_contents($canos[1])));
    $erro = (string)stream_get_contents($canos[2]);
    proc_close($processo);
    unlink($entrada);
    $resposta = json_decode((string)end($saida), true);
    if (empty($resposta['ok'])) throw new RuntimeException('Tailwind não compilou: ' . ($resposta['error'] ?? $erro));
    $parcial = $css . '.' . getmypid();
    file_put_contents($parcial, $resposta['css']);
    // No Windows a troca falha se outro processo está lendo o arquivo, que já tem este mesmo conteúdo.
    if (!@rename($parcial, $css)) unlink($parcial);
    return $resposta['css'];
}

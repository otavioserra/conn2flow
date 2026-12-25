<?php

declare(strict_types=1);

/**
 * Bundle Tailwind consolidado do projeto (REQ-440 / BL-085).
 *
 * Uma única compilação lê os recursos do projeto servidos pelos layouts listados em
 * `contents/tailwindcss/consolidado.json` e gera um CSS com a ordem global das utilities. Dois
 * produtores usam as mesmas funções: `resources:sync` (recursos do disco) e `css:rebuild` (HTML
 * vigente do banco). O runtime web só lê os artefatos; quem os lê são as funções
 * `gestor_tailwind_consolidado_*` de `bibliotecas/gestor.php`.
 *
 * Só a CLI carrega este arquivo.
 */

require_once __DIR__ . '/tailwind-recursos.php';
if (!defined('ASSET_VERSIONS_NO_AUTORUN')) define('ASSET_VERSIONS_NO_AUTORUN', true);
require_once __DIR__ . '/atualizacao-versoes-assets.php';
require_once __DIR__ . '/../../../bibliotecas/instalacao-manifesto.php';

const TAILWIND_CONSOLIDADO_VERSAO = 1;
const TAILWIND_CONSOLIDADO_CONFIG = 'contents/tailwindcss/consolidado.json';
const TAILWIND_CONSOLIDADO_OWNER = 'tailwind-projeto';
const TAILWIND_CONSOLIDADO_CSS = 'assets/tailwind-projeto/consolidado.css';
const TAILWIND_CONSOLIDADO_MANIFESTO = 'resources/.tailwind-consolidado.json';
// Registro por recurso: só build e auditoria o leem; fora do manifesto para o runtime decodificar pouco.
const TAILWIND_CONSOLIDADO_RECURSOS = 'resources/.tailwind-consolidado-recursos.json';
const TAILWIND_CONSOLIDADO_FALTANTES_MAX = 20;
const TAILWIND_CONSOLIDADO_TIPOS = ['layouts' => 'layouts', 'components' => 'componentes', 'pages' => 'paginas', 'templates' => 'templates'];

function tailwind_consolidado_caminho(string $gestorRaiz, string $relativo): string
{
    return rtrim($gestorRaiz, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativo);
}

function tailwind_consolidado_lf(string $texto): string
{
    return str_replace(["\r\n", "\r"], "\n", $texto);
}

/** Layouts listados com o modo pedido e que o build recusa (painel do Core, iframes). @return list<string> */
function tailwind_consolidado_layouts_recusados(string $gestorRaiz): array
{
    $arquivo = tailwind_consolidado_caminho($gestorRaiz, TAILWIND_CONSOLIDADO_CONFIG);
    $dados = is_file($arquivo) ? json_decode((string)file_get_contents($arquivo), true) : null;
    if (!is_array($dados) || ($dados['ativo'] ?? null) !== true || !is_array($dados['layouts'] ?? null)) return [];
    $recusados = array_filter(
        $dados['layouts'],
        static fn($id): bool => is_string($id) && $id !== '' && !gestor_tailwind_consolidado_layout_permitido($id)
    );
    return array_values(array_unique($recusados));
}

/** @return list<string> layouts válidos da ativação; vazio = modo legado. */
function tailwind_consolidado_layouts(string $gestorRaiz): array
{
    $config = gestor_tailwind_consolidado_config($gestorRaiz);
    $layouts = is_array($config) ? array_values(array_unique((array)($config['layouts'] ?? []))) : [];
    $layouts = array_values(array_filter($layouts, static fn($id): bool => is_string($id) && gestor_tailwind_consolidado_layout_permitido($id)));
    sort($layouts, SORT_STRING);
    return $layouts;
}

/** Layouts que uma página pode receber: o padrão e os mapeados por perfil. @return list<string> */
function tailwind_consolidado_layouts_possiveis(string $layoutId, mixed $mapaPerfis): array
{
    $todos = array_merge([$layoutId], array_values(gestor_layouts_perfis_mapa($mapaPerfis)));
    return array_values(array_unique(array_filter($todos, static fn($id): bool => (string)$id !== '')));
}

// ========================= LEITURA DO CSS =========================

/** At-rules que só condicionam as regras de dentro. As outras com bloco são guardadas inteiras. */
const TAILWIND_CONSOLIDADO_CONTEXTOS = ['media', 'supports', 'container', 'layer', 'scope', 'starting-style'];

/**
 * Lê uma folha em regras comparáveis, numa passada só pelo texto.
 *
 * O aninhamento é desfeito e a lista de seletores é separada: o minificador junta regras vizinhas de
 * forma diferente em cada folha, e isso não é diferença. Declarações do mesmo seletor no mesmo contexto
 * são somadas na ordem em que aparecem.
 *
 * @return array{regras:array<string,array{ctx:string,sel:string,decls:list<string>}>,
 *   keyframes:array<string,string>,propriedades:array<string,string>,outras:array<string,true>}
 */
function tailwind_consolidado_ler(string $css): array
{
    $folha = ['regras' => [], 'keyframes' => [], 'propriedades' => [], 'outras' => []];
    $pilha = [['ctx' => '', 'sels' => null]];
    $texto = '';
    $parenteses = 0;
    // Bloco guardado inteiro (`@keyframes`, `@property`, `@font-face`): cabeçalho, corpo e nível de abertura.
    $captura = null;

    $fim = strlen($css);
    for ($i = 0; $i < $fim;) {
        $trecho = strcspn($css, "/\"'\\{};()[]", $i);
        if ($trecho > 0) {
            $texto .= str_replace([', ', ' ,'], ',', preg_replace('~\s+~', ' ', substr($css, $i, $trecho)) ?? '');
            $i += $trecho;
            continue;
        }
        $c = $css[$i];
        if ($c === '/') {
            if (($css[$i + 1] ?? '') !== '*') { $texto .= '/'; $i++; continue; }
            $fecha = strpos($css, '*/', $i + 2);
            $i = $fecha === false ? $fim : $fecha + 2;
        } elseif ($c === '\\') {
            $texto .= substr($css, $i, 2);
            $i += 2;
        } elseif ($c === '"' || $c === "'") {
            $j = tailwind_consolidado_ate($css, $c . "\n", $i + 1);
            $texto .= substr($css, $i, $j + 1 - $i);
            $i = $j + 1;
        } elseif ($c === '(' || $c === '[') {
            if ($c === '(' && strcasecmp(substr($texto, -3), 'url') === 0 && !in_array($css[$i + 1 + strspn($css, " \t\r\n\f", $i + 1)] ?? '', ['"', "'"], true)) {
                $j = tailwind_consolidado_ate($css, ')', $i + 1);
                $texto .= substr($css, $i, $j + 1 - $i);
                $i = $j + 1;
                continue;
            }
            $parenteses++;
            $texto .= $c;
            $i++;
        } elseif ($c === ')' || $c === ']') {
            $parenteses = max(0, $parenteses - 1);
            $texto .= $c;
            $i++;
        } elseif ($c === ';' && $parenteses > 0) {
            $texto .= ';';
            $i++;
        } else {
            $i++;
            $parenteses = 0;
            $parte = trim($texto);
            $texto = '';
            $topo = $pilha[count($pilha) - 1];
            if ($captura !== null) {
                $captura['corpo'] .= $parte . ($c === ';' && $parte === '' ? '' : $c);
                if ($c === '{') $captura['nivel']++;
                elseif ($c === '}' && --$captura['nivel'] === 0) {
                    // O `;` antes do `}` é opcional e o minificador o tira.
                    $corpo = str_replace(';}', '}', $captura['corpo']);
                    if (preg_match('~^@keyframes\s+["\']?([^"\'\s]+)~i', $captura['regra'], $m)) $folha['keyframes'][$m[1]] = $corpo;
                    elseif (preg_match('~^@property\s+(--\S+)~i', $captura['regra'], $m)) $folha['propriedades'][$m[1]] = $corpo;
                    else $folha['outras'][$captura['regra'] . '{' . $corpo] = true;
                    $captura = null;
                }
            } elseif ($c === '{') {
                if (($parte[0] ?? '') === '@') {
                    $nome = strtolower(substr($parte, 1, strcspn($parte, " \t(\"'", 1)));
                    if (in_array($nome, TAILWIND_CONSOLIDADO_CONTEXTOS, true)) {
                        $pilha[] = ['ctx' => ltrim($topo['ctx'] . ' ' . $parte), 'sels' => $topo['sels']];
                    } else {
                        $captura = ['regra' => $parte, 'corpo' => '', 'nivel' => 1];
                    }
                } else {
                    $sels = tailwind_consolidado_seletores($parte);
                    if ($topo['sels'] !== null) {
                        $aninhados = [];
                        foreach ($topo['sels'] as $pai) {
                            foreach ($sels as $sel) $aninhados[] = tailwind_consolidado_aninhar($pai, $sel);
                        }
                        $sels = $aninhados;
                    }
                    $pilha[] = ['ctx' => $topo['ctx'], 'sels' => $sels];
                }
            } else {
                if (($parte[0] ?? '') === '@') {
                    if (!preg_match('~^@(?:layer|charset)\b~i', $parte)) $folha['outras'][$parte] = true;
                } elseif ($topo['sels'] !== null && ($dois = strpos($parte, ':')) !== false) {
                    $prop = trim(substr($parte, 0, $dois));
                    if (!str_starts_with($prop, '--')) $prop = strtolower($prop);
                    $decl = $prop . ':' . trim(substr($parte, $dois + 1));
                    foreach ($topo['sels'] as $sel) {
                        $chave = $topo['ctx'] . "\x1f" . $sel;
                        $folha['regras'][$chave] ??= ['ctx' => $topo['ctx'], 'sel' => $sel, 'decls' => []];
                        $folha['regras'][$chave]['decls'][] = $decl;
                    }
                }
                if ($c === '}' && count($pilha) > 1) array_pop($pilha);
            }
        }
    }
    return $folha;
}

/** Posição do primeiro dos `$fins` que não esteja escapado, a partir de `$i` (ou o fim do texto). */
function tailwind_consolidado_ate(string $css, string $fins, int $i): int
{
    while (true) {
        $i += strcspn($css, $fins . '\\', $i);
        if (($css[$i] ?? '') !== '\\') return $i;
        $i += 2;
        if ($i >= strlen($css)) return strlen($css);
    }
}

/** Separa a lista de seletores nas vírgulas de fora de parênteses. @return list<string> */
function tailwind_consolidado_seletores(string $lista): array
{
    if (!str_contains($lista, ',')) return [trim($lista)];
    $sels = [];
    $atual = '';
    $nivel = 0;
    preg_match_all('~\\\\.|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|[^\\\\"\'(),\[\]]++|.~s', $lista, $m);
    foreach ($m[0] as $parte) {
        if ($parte === ',' && $nivel === 0) { $sels[] = trim($atual); $atual = ''; continue; }
        if ($parte === '(' || $parte === '[') $nivel++;
        elseif ($parte === ')' || $parte === ']') $nivel = max(0, $nivel - 1);
        $atual .= $parte;
    }
    $sels[] = trim($atual);
    return array_values(array_filter($sels, static fn(string $s): bool => $s !== ''));
}

/** Seletor aninhado resolvido contra o de fora. */
function tailwind_consolidado_aninhar(string $pai, string $sel): string
{
    $quantos = 0;
    $resolvido = preg_replace_callback('~\\\\.|&~s', static function (array $m) use ($pai, &$quantos): string {
        if ($m[0] !== '&') return $m[0];
        $quantos++;
        return $pai;
    }, $sel) ?? $sel;
    return $quantos > 0 ? $resolvido : $pai . ' ' . $sel;
}

/**
 * Classes de um seletor: as que ele estiliza e todas as que cita.
 *
 * Estiliza a do alvo (última parte). Em `.dark .dark\:x` é `dark:x`; `dark` é só condição. Alvo sem
 * classe (`.prose p`) fica com a parte mais próxima, e `:where(.space-y-4>…)` com a de dentro.
 *
 * @return array{definidas:list<string>,todas:list<string>}
 */
function tailwind_consolidado_seletor_classes(string $sel): array
{
    static $lidos = [];
    if (isset($lidos[$sel])) return $lidos[$sel];
    if (count($lidos) > 50000) $lidos = [];
    $escape = '\\\\(?:[0-9a-fA-F]{1,6}+\s?|[^\n0-9a-fA-F])';
    $ident = '(?:[A-Za-z0-9_\-\x80-\xff]|' . $escape . ')++';
    preg_match_all('~\.(' . $ident . ')|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|' . $ident . '|[\s>+\~]++|.~s', $sel, $partes, PREG_SET_ORDER);
    $alvo = $anterior = $dentro = $todas = [];
    $nivel = 0;
    $colchetes = 0;
    foreach ($partes as $p) {
        $t = $p[0];
        if ($t === '[') $colchetes++;
        elseif ($t === ']') $colchetes = max(0, $colchetes - 1);
        elseif ($colchetes > 0) continue;
        elseif ($t === '(') $nivel++;
        elseif ($t === ')') $nivel = max(0, $nivel - 1);
        elseif (($p[1] ?? '') !== '') {
            $classe = preg_replace_callback('~\\\\(?:([0-9a-fA-F]{1,6}+)\s?|(.))~s', static fn(array $e): string => ($e[1] ?? '') !== '' ? (string)mb_chr((int)hexdec($e[1]), 'UTF-8') : $e[2], $p[1]) ?? $p[1];
            $todas[] = $classe;
            if ($nivel > 0) $dentro[] = $classe;
            else $alvo[] = $classe;
        } elseif ($nivel === 0 && strspn($t, " \t\n>+~") === strlen($t)) {
            if ($alvo !== []) $anterior = $alvo;
            $alvo = [];
        }
    }
    // Variante arbitrária (`[&_.x]:m-1`): a classe é a que traz o `&`, não o alvo que ela descreve.
    $arbitrarias = array_values(array_filter($todas, static fn(string $c): bool => str_contains($c, '&')));
    return $lidos[$sel] = ['definidas' => $arbitrarias ?: ($alvo ?: ($anterior ?: $dentro)), 'todas' => $todas];
}

/** Classes que a folha estiliza; com `$citadas`, também as que só aparecem como condição. @return array<string,true> */
function tailwind_consolidado_classes(string $css, bool $citadas = false): array
{
    $classes = [];
    foreach (tailwind_consolidado_ler($css)['regras'] as $regra) {
        foreach (tailwind_consolidado_seletor_classes($regra['sel'])[$citadas ? 'todas' : 'definidas'] as $classe) $classes[$classe] = true;
    }
    return $classes;
}

/**
 * `var(--x,valor)` vira `var(--x)` quando o valor é o que o bundle declara para `--x`. Recurso isolado é
 * compilado com `@reference`, que escreve o valor do tema como reserva; no bundle ele está em `:root`.
 *
 * Com `$inerte`, toda reserva de variável declarada em `:root` sai: ela nunca é usada.
 *
 * @param array<string,string> $tema
 * @param array<string,true> $visitadas variáveis já abertas; a que se cita em ciclo não tem valor e mantém a reserva
 */
function tailwind_consolidado_sem_reserva(string $valor, array $tema, bool $inerte = false, array $visitadas = []): string
{
    $saida = '';
    $i = 0;
    while (($p = strpos($valor, 'var(', $i)) !== false) {
        $inicio = $p + 4;
        $virgula = null;
        $nivel = 1;
        for ($j = $inicio, $fim = strlen($valor); $j < $fim; $j++) {
            $j += strcspn($valor, '(),', $j);
            $c = $valor[$j] ?? '';
            if ($c === '(') $nivel++;
            elseif ($c === ')' && --$nivel === 0) break;
            elseif ($c === ',' && $nivel === 1) $virgula ??= $j;
        }
        $saida .= substr($valor, $i, $p - $i);
        if ($virgula === null) {
            $saida .= substr($valor, $p, $j + 1 - $p);
        } else {
            $nome = trim(substr($valor, $inicio, $virgula - $inicio));
            $reserva = tailwind_consolidado_sem_reserva(trim(substr($valor, $virgula + 1, $j - $virgula - 1)), $tema, $inerte, $visitadas);
            $igual = isset($tema[$nome]) && !isset($visitadas[$nome])
                && ($inerte ? !tailwind_consolidado_em_ciclo($nome, $tema) : $reserva === tailwind_consolidado_sem_reserva($tema[$nome], $tema, false, $visitadas + [$nome => true]));
            $saida .= 'var(' . $nome . ($igual ? '' : ',' . $reserva) . ')';
        }
        $i = $j + 1;
    }
    return $saida . substr($valor, $i);
}

/** A variável depende de si mesma? Então ela não tem valor e o navegador usa a reserva. @param array<string,string> $tema */
function tailwind_consolidado_em_ciclo(string $nome, array $tema): bool
{
    $abertas = [];
    $fila = [$nome];
    while (($atual = array_pop($fila)) !== null) {
        preg_match_all('~var\(\s*(--[^\s,)]+)~', $tema[$atual] ?? '', $m);
        foreach ($m[1] as $citada) {
            if ($citada === $nome) return true;
            if (!isset($abertas[$citada])) { $abertas[$citada] = true; $fila[] = $citada; }
        }
    }
    return false;
}

/**
 * Folha indexada para a comparação: regras por classe, regras sem classe e declarações de variáveis.
 *
 * @param array<string,string>|null $tema variáveis de `:root` do bundle; null = as da própria folha
 * @return array<string,mixed>
 */
function tailwind_consolidado_indice(string $css, ?array $tema = null): array
{
    $folha = tailwind_consolidado_ler($css);
    $variaveis = [];
    $raiz = [];
    foreach ($folha['regras'] as $regra) {
        // Dentro de utilities a variável pertence à própria classe e é comparada com ela.
        if (str_contains($regra['ctx'], '@layer utilities')) continue;
        foreach ($regra['decls'] as $decl) {
            if (!str_starts_with($decl, '--') || str_starts_with($decl, '--tw-')) continue;
            [$nome, $valor] = explode(':', $decl, 2);
            $variaveis[$nome][$regra['ctx'] . "\x1f" . $regra['sel']] = $valor;
            if ($regra['sel'] === ':root' && !preg_match('~@(?:media|supports|container)~', $regra['ctx'])) $raiz[$nome] = $valor;
        }
    }
    $doBundle = $tema === null;
    $tema ??= $raiz;
    $normalizar = static fn(array $itens): array => array_map(static fn(string $v): string => tailwind_consolidado_sem_reserva($v, $tema), $itens);

    $porClasse = [];
    $semClasse = [];
    $citadas = [];
    foreach ($folha['regras'] as $chave => $regra) {
        $classes = tailwind_consolidado_seletor_classes($regra['sel'])['definidas'];
        // Regra sem classe que só declara variável (`:root`, `*{--tw-…}`) é conferida pela variável.
        $decls = $classes !== [] ? $regra['decls'] : array_filter($regra['decls'], static fn(string $d): bool => !str_starts_with($d, '--'));
        if ($decls === []) continue;
        $texto = tailwind_consolidado_sem_reserva(implode(';', $decls), $tema);
        if ($classes === []) $semClasse[$chave] = $texto;
        foreach ($classes as $classe) $porClasse[$classe][$chave] = $texto;
        preg_match_all('~var\((--(?!tw-)[A-Za-z0-9_-]+)\)~', $texto, $m);
        foreach ($m[1] as $nome) $citadas[$nome] = true;
    }
    foreach ($variaveis as $nome => $lugares) {
        ksort($lugares, SORT_STRING);
        $variaveis[$nome] = implode("\n", array_map(static fn(string $l, string $v): string => $l . ':' . $v, array_keys($lugares), $normalizar($lugares)));
    }
    return [
        'classes' => $porClasse, 'sem_classe' => $semClasse, 'variaveis' => $variaveis, 'citadas' => $citadas, 'tema' => $tema,
        'keyframes' => $normalizar($folha['keyframes']), 'propriedades' => $folha['propriedades'], 'outras' => $folha['outras'],
        // Só o bundle é comparado com deltas do editor.
        'forma' => $doBundle ? tailwind_consolidado_forma_folha($folha, $tema) : null,
    ];
}

// ========================= FORMA COMUM AO DELTA DO EDITOR =========================

/** Cores que o minificador troca pelo nome por ser mais curto, e as que o navegador devolve pelo nome. */
const TAILWIND_CONSOLIDADO_CORES = [
    'transparent' => '00000000', 'black' => '000000ff', 'white' => 'ffffffff', 'red' => 'ff0000ff', 'blue' => '0000ffff',
    'lime' => '00ff00ff', 'yellow' => 'ffff00ff', 'aqua' => '00ffffff', 'cyan' => '00ffffff', 'fuchsia' => 'ff00ffff', 'magenta' => 'ff00ffff',
    'azure' => 'f0ffffff', 'beige' => 'f5f5dcff', 'bisque' => 'ffe4c4ff', 'brown' => 'a52a2aff', 'coral' => 'ff7f50ff', 'gold' => 'ffd700ff',
    'gray' => '808080ff', 'grey' => '808080ff', 'green' => '008000ff', 'indigo' => '4b0082ff', 'ivory' => 'fffff0ff', 'khaki' => 'f0e68cff',
    'linen' => 'faf0e6ff', 'maroon' => '800000ff', 'navy' => '000080ff', 'olive' => '808000ff', 'orange' => 'ffa500ff', 'orchid' => 'da70d6ff',
    'peru' => 'cd853fff', 'pink' => 'ffc0cbff', 'plum' => 'dda0ddff', 'purple' => '800080ff', 'salmon' => 'fa8072ff', 'sienna' => 'a0522dff',
    'silver' => 'c0c0c0ff', 'snow' => 'fffafaff', 'tan' => 'd2b48cff', 'teal' => '008080ff', 'tomato' => 'ff6347ff', 'violet' => 'ee82eeff', 'wheat' => 'f5deb3ff',
];

/** Valor na forma comum ao minificador e ao navegador: números, unidades, cores, aspas e espaços. */
function tailwind_consolidado_forma_valor(string $valor): string
{
    static $lidos = [];
    if (isset($lidos[$valor])) return $lidos[$valor];
    if (count($lidos) > 50000) $lidos = [];
    $partes = preg_split('~(url\((?:"[^"]*"|\'[^\']*\'|[^)]*)\)|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')~i', $valor, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$valor];
    foreach ($partes as $i => $p) {
        if ($i % 2 === 1) {
            $partes[$i] = stripos($p, 'url(') === 0 ? 'url(' . trim(substr($p, 4, -1), "\"' ") . ')' : '"' . substr($p, 1, -1) . '"';
            continue;
        }
        $p = strtolower(preg_replace(['~\s+~', '~\s*([(),/!])\s*~'], [' ', '$1'], $p) ?? $p);
        $p = preg_replace_callback('~(?<![\w.#%-])([+-]?)(\d+(?:\.\d+)?|\.\d+)(%|[a-z]+)?(?![\w.])~', static function (array $m): string {
            $n = (float)$m[2];
            $un = $m[3] ?? '';
            if ($un === 'ms') { $n /= 1000; $un = 's'; }
            if ($n === 0.0) return '0' . ($un === 'px' ? '' : $un);
            return ($m[1] === '-' ? '-' : '') . rtrim(rtrim(number_format($n, 7, '.', ''), '0'), '.') . $un;
        }, $p) ?? $p;
        $hex = static fn(float $r, float $g, float $b, float $a): string => sprintf('#%02x%02x%02x%02x', (int)round($r), (int)round($g), (int)round($b), (int)round(255 * $a));
        $alfa = static fn(array $m): float => ($m[4] ?? '') === '' ? 1.0 : (float)$m[4] / (($m[5] ?? '') === '%' ? 100 : 1);
        $p = preg_replace_callback('~\brgba?\(([\d.]+)[ ,]([\d.]+)[ ,]([\d.]+)(?:[/,]([\d.]+)(%?))?\)~',
            static fn(array $m): string => $hex((float)$m[1], (float)$m[2], (float)$m[3], $alfa($m)), $p) ?? $p;
        $p = preg_replace_callback('~\bhsla?\(([\d.]+)(?:deg)?[ ,]([\d.]+)%[ ,]([\d.]+)%(?:[/,]([\d.]+)(%?))?\)~', static function (array $m) use ($hex, $alfa): string {
            [$h, $s, $l] = [fmod((float)$m[1], 360) / 30, (float)$m[2] / 100, (float)$m[3] / 100];
            $canal = static function (int $n) use ($h, $s, $l): float {
                $k = fmod($n + $h, 12);
                return 255 * ($l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1)));
            };
            return $hex($canal(0), $canal(8), $canal(4), $alfa($m));
        }, $p) ?? $p;
        $p = preg_replace_callback('~#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})(?![\w-])~', static function (array $m): string {
            $h = strlen($m[1]) < 5 ? preg_replace('~.~', '$0$0', $m[1]) : $m[1];
            return '#' . (strlen((string)$h) === 6 ? $h . 'ff' : $h);
        }, $p) ?? $p;
        $p = preg_replace_callback('~(?<![\w.#-])[a-z]+(?![\w(-])~', static fn(array $m): string => isset(TAILWIND_CONSOLIDADO_CORES[$m[0]]) ? '#' . TAILWIND_CONSOLIDADO_CORES[$m[0]] : $m[0], $p) ?? $p;
        // `in oklab` e 50% são os padrões de `color-mix()`, e o navegador os omite.
        $partes[$i] = preg_replace(['~color-mix\(in oklab,~', '~(color-mix\([^(),]+) 50%,~'], ['color-mix(', '$1,'], $p) ?? $p;
    }
    // O minificador troca `system-ui` pela lista de fontes de cada sistema.
    return $lidos[$valor] = trim(str_replace(
        ['-apple-system,blinkmacsystemfont,"Segoe UI",roboto,"Helvetica Neue","Noto Sans",arial,', 'ui-sans-serif,system-ui,'], 'system-ui,', implode('', $partes)
    ));
}

/**
 * Contexto na forma comum. Condições encadeadas valem juntas em qualquer ordem, então viram um conjunto;
 * `(width >= 64rem)` é o `(min-width:64rem)` do minificador, e `(width < 64rem)`, o `not all and (…)`.
 */
function tailwind_consolidado_forma_contexto(string $ctx): string
{
    static $lidos = [];
    if (isset($lidos[$ctx])) return $lidos[$ctx];
    $condicoes = [];
    foreach (preg_split('~\s*(?=@(?:media|supports|container|layer|scope|starting-style)\b)~i', $ctx, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $regra) {
        preg_match('~^@([\w-]+)\s*(.*)$~s', $regra, $m);
        $nome = strtolower($m[1] ?? $regra);
        $texto = preg_replace('~\s*([(),:/]|[<>]=?)\s*~', '$1', trim($m[2] ?? '')) ?? '';
        if ($nome !== 'layer') $texto = preg_replace('~(?<=\)) *(and|or) *(?=\()~i', ' $1 ', $texto) ?? $texto;
        if ($nome === 'media' || $nome === 'container') {
            $texto = preg_replace_callback('~\(([^()<>=]+)(<=?|>=?)(width|height|inline-size|block-size)(?:(<=?|>=?)([^()<>=]+))?\)~i', static function (array $m2): string {
                $primeiro = '(' . $m2[3] . strtr($m2[2], '<>', '><') . $m2[1] . ')';
                return isset($m2[5]) ? $primeiro . ' and (' . $m2[3] . $m2[4] . $m2[5] . ')' : $primeiro;
            }, $texto) ?? $texto;
            $texto = preg_replace(
                // Só a negação de uma condição sozinha pode ser invertida.
                ['~\(min-(width|height):~i', '~\(max-(width|height):~i', '~^not ?(?:all and ?)?(?=\([^()]*\)$)~i', '~^not\((width|height)>=([^()]+)\)$~i', '~^not\((width|height)<=([^()]+)\)$~i'],
                ['($1>=', '($1<=', 'not', '($1<$2)', '($1>$2)'],
                $texto
            ) ?? $texto;
        }
        do {
            $texto = preg_replace('~\((\((?:[^()]++|\([^()]*\))*\))\)~', '$1', $antes = $texto) ?? $texto;
        } while ($texto !== $antes);
        // O minificador acrescenta a alternativa com prefixo.
        if ($nome === 'supports') $texto = preg_replace('~^\(?\(-(?:webkit|moz)-([^()]+(?:\([^()]*\))?)\) or (\(\1\))\)?$~i', '$2', $texto) ?? $texto;
        $texto = tailwind_consolidado_forma_valor($texto);
        // Lista (`,`) e `or` são alternativas: ficam inteiras.
        $juntas = $nome === 'layer' || str_contains($texto, ',') || preg_match('~\bor\b~', $texto) ? [$texto] : (preg_split('~(?<=\)) ?and ?(?=\()~', $texto) ?: [$texto]);
        foreach ($juntas as $c) $condicoes['@' . $nome . ' ' . $c] = true;
    }
    ksort($condicoes, SORT_STRING);
    return $lidos[$ctx] = implode(' ', array_keys($condicoes));
}

/** Seletor na forma comum: espaços dos combinadores, aspas de atributo e pseudo-elementos antigos. */
function tailwind_consolidado_forma_seletor(string $sel): string
{
    $sel = preg_replace_callback('~\\\\.|\[((?:[^\]"\'\\\\]|\\\\.|"[^"]*"|\'[^\']*\')*)\]~s', static function (array $m): string {
        if (!isset($m[1])) return $m[0];
        return '[' . (preg_replace(['~["\']~', '~\\\\(.)~s'], ['', '$1'], $m[1]) ?? $m[1]) . ']';
    }, $sel) ?? $sel;
    return preg_replace(['~\s*(?<!\\\\)([>+\~,])\s*~', '~::(before|after|first-line|first-letter)\b~', '~(?<!\\\\):is\(((?:[.:](?:\\\\.|[^\\\\\s>+\~,()])+)+(?:\([^()]*\))?)\)~s', '~:nth-((?:last-)?(?:child|of-type))\(odd\)~', '~:nth-((?:last-)?(?:child|of-type))\(even\)~'],
        ['$1', ':$1', '$1', ':nth-$1(2n+1)', ':nth-$1(2n)'], $sel) ?? $sel;
}

/** Declarações na forma comum, por propriedade sem prefixo de navegador; vale a última. @param list<string> $decls @return array<string,string> */
function tailwind_consolidado_forma_decls(array $decls, array $tema): array
{
    $saida = [];
    foreach ($decls as $decl) {
        [$prop, $valor] = explode(':', $decl, 2);
        if (!str_starts_with($prop, '--')) $prop = preg_replace('~^-(?:webkit|moz|ms|o)-~', '', $prop) ?? $prop;
        $saida[$prop] = tailwind_consolidado_forma_valor(tailwind_consolidado_sem_reserva($valor, $tema, true));
        // `background` vazio: o minificador escreve `0 0`.
        if ($prop === 'background' && in_array($saida[$prop], ['none', '#' . TAILWIND_CONSOLIDADO_CORES['transparent']], true)) $saida[$prop] = '0 0';
    }
    return $saida;
}

/** Corpo de `@keyframes` ou `@property` na forma comum. */
function tailwind_consolidado_forma_corpo(string $corpo, array $tema): array
{
    $regras = [];
    foreach (tailwind_consolidado_ler(str_contains($corpo, '{') ? $corpo : 'x{' . $corpo)['regras'] as $r) {
        $sel = ['from' => '0%', 'to' => '100%'][strtolower($r['sel'])] ?? $r['sel'];
        $regras[$sel] = array_merge($regras[$sel] ?? [], tailwind_consolidado_forma_decls($r['decls'], $tema));
        ksort($regras[$sel], SORT_STRING);
    }
    ksort($regras, SORT_STRING);
    return $regras;
}

/** Folha na forma comum, para comparar o delta gravado pelo editor com o bundle. @return array<string,mixed> */
function tailwind_consolidado_forma_folha(array $folha, array $tema): array
{
    $regras = [];
    foreach ($folha['regras'] as $r) {
        $chave = tailwind_consolidado_forma_contexto($r['ctx']) . "\x1f" . tailwind_consolidado_forma_seletor($r['sel']);
        $regras[$chave] = array_merge($regras[$chave] ?? [], tailwind_consolidado_forma_decls($r['decls'], $tema));
    }
    $corpos = static fn(array $itens): array => array_map(static fn(string $c): array => tailwind_consolidado_forma_corpo($c, $tema), $itens);
    $outras = [];
    foreach (array_keys($folha['outras']) as $regra) $outras[tailwind_consolidado_forma_valor(strtr((string)$regra, [';}' => '}', ': ' => ':']))] = (string)$regra;
    return ['regras' => $regras, 'keyframes' => $corpos($folha['keyframes']), 'propriedades' => $corpos($folha['propriedades']), 'outras' => $outras];
}

/**
 * O valor do delta é outro? Fora de `@layer utilities` a regra é de autoria, e o valor conta. Na utility
 * quem o decide é o nome da classe com o tema, e o compilador escreve a mesma conta de outro jeito (`calc(25%)`
 * e `25%`); ali contam o valor literal dos dois lados, que é onde o `@theme inline` aparece, e a reserva de
 * `var()` que só o delta tem.
 */
function tailwind_consolidado_delta_difere(string $prop, string $valor, array $noBundle, bool $utility): bool
{
    $outro = $noBundle[$prop] ?? null;
    if ($outro === null) {
        if ($utility) return false;
        // O minificador junta e separa propriedades (`border-width` e `border`).
        foreach (array_keys($noBundle) as $p) {
            if (str_starts_with($prop, $p . '-') || str_starts_with((string)$p, $prop . '-')) return false;
        }
        return true;
    }
    if (tailwind_consolidado_iguais($valor, $outro)) return false;
    $literal = '~^(?:#[0-9a-f]{8}|-?[\d.]+(?:%|[a-z]+)?|(?:ok)?l(?:ab|ch)\([\d.% /-]+\))(?:!important)?$~';
    if (!$utility || (preg_match($literal, $valor) === 1 && preg_match($literal, $outro) === 1)) return true;
    preg_match_all('~var\((--(?!tw-)[\w-]+),~', $valor, $doDelta);
    preg_match_all('~var\((--(?!tw-)[\w-]+),~', $outro, $deLa);
    return array_diff($doDelta[1], $deLa[1]) !== [];
}

/**
 * O que o delta do editor (`css_compiled`) tem e o bundle não garante: classe, contexto, seletor, valor de
 * autoria, valor de tema, `@keyframes`, `@property` e regra sem classe.
 *
 * @param array<string,mixed> $bundle saída de `tailwind_consolidado_indice()`
 * @return list<string>
 */
function tailwind_consolidado_faltantes_delta(string $css, array $bundle): array
{
    $lida = tailwind_consolidado_ler($css);
    $folha = tailwind_consolidado_forma_folha($lida, $bundle['tema']);
    $forma = $bundle['forma'];
    $faltam = [];
    foreach ($lida['regras'] as $r) {
        foreach (tailwind_consolidado_seletor_classes($r['sel'])['definidas'] as $classe) {
            if (!isset($bundle['classes'][$classe])) $faltam[] = (string)$classe;
        }
        // O editor pode ter tirado o `:root` do delta: a variável citada tem de existir no bundle, ou ser de fora
        // dos dois (token de aparência), e então o bundle também a cita.
        foreach ($r['decls'] as $decl) {
            preg_match_all('~var\((--(?!tw-)[A-Za-z0-9_-]+)\)~', tailwind_consolidado_sem_reserva($decl, $bundle['tema']), $m);
            foreach ($m[1] as $nome) if (!isset($bundle['variaveis'][$nome]) && !isset($bundle['citadas'][$nome])) $faltam[] = $nome . ' (ausente)';
        }
    }
    foreach ($folha['regras'] as $chave => $decls) {
        [$ctx, $sel] = explode("\x1f", $chave, 2);
        $utility = str_contains($ctx, '@layer utilities');
        // Dentro de utilities a variável pertence à própria classe.
        $variaveis = $utility ? [] : array_filter($decls, static fn(string $p): bool => str_starts_with($p, '--') && !str_starts_with($p, '--tw-'), ARRAY_FILTER_USE_KEY);
        $doBundle = $forma['regras'][$chave] ?? null;
        foreach ($variaveis as $nome => $valor) {
            if (!isset($bundle['variaveis'][$nome])) $faltam[] = $nome . ' (ausente)';
            elseif (!isset($doBundle[$nome]) || !tailwind_consolidado_iguais($doBundle[$nome], $valor)) $faltam[] = $nome . ' (valor diferente)';
        }
        $proprias = array_filter($decls, static fn(string $p): bool => !str_starts_with($p, '--'), ARRAY_FILTER_USE_KEY);
        $classes = tailwind_consolidado_seletor_classes($sel)['definidas'];
        if ($proprias === [] && $classes === []) continue;
        // Âncora do editor: a regra do bundle repetida só para quem tem classe nova (`:where(.p-13).lg\:p-4`).
        // Ela estreita o seletor, então a regra sem a âncora já a garante.
        if ($doBundle === null) {
            foreach (['~^:where\((?:[^()\\\\]++|\\\\.|(\((?:[^()\\\\]++|\\\\.|(?1))*\)))*\)(?=[.:\[])~s', '~(?<=.):where\((?:[^()\\\\]++|\\\\.|(\((?:[^()\\\\]++|\\\\.|(?1))*\)))*\)$~s'] as $ancora) {
                $doBundle ??= $forma['regras'][$ctx . "\x1f" . preg_replace($ancora, '', $sel)] ?? null;
            }
        }
        $nome = $classes !== [] ? implode(' ', array_unique($classes)) : substr($sel, 0, 80);
        if ($doBundle === null) {
            // Classe ausente já foi acusada e explica a regra dela.
            if (array_diff_key(array_flip($classes), $bundle['classes']) !== []) continue;
            $faltam[] = $nome . ($classes !== [] ? ' (regra diferente)' : ' (regra sem classe)');
            continue;
        }
        foreach ($proprias as $prop => $valor) {
            if (tailwind_consolidado_delta_difere((string)$prop, $valor, $doBundle, $utility)) $faltam[] = $nome . ' (valor diferente)';
        }
    }
    foreach (['@keyframes ' => 'keyframes', '@property ' => 'propriedades'] as $prefixo => $tipo) {
        foreach ($folha[$tipo] as $nome => $corpo) {
            $outro = $forma[$tipo][$nome] ?? null;
            if ($outro === null) $faltam[] = $prefixo . $nome . ' (ausente)';
            elseif ($outro !== $corpo) $faltam[] = $prefixo . $nome . ' (valor diferente)';
        }
    }
    foreach (array_diff_key($folha['outras'], $forma['outras']) as $regra) $faltam[] = substr($regra, 0, 80) . ' (regra sem classe)';

    $faltam = array_values(array_unique($faltam));
    sort($faltam, SORT_STRING);
    return $faltam;
}

// ========================= COBERTURA =========================

/**
 * Dois valores iguais? O compilador converte cor com transparência para `oklab()` em ponto flutuante, e o
 * último algarismo muda entre Windows e Linux (`-.0939022` e `-.0939024`). Só nas funções de cor, e só até
 * um centésimo de milésimo, muito abaixo do que a tela distingue; todo o resto é comparado como texto.
 */
function tailwind_consolidado_iguais(string $a, string $b): bool
{
    if ($a === $b) return true;
    $cor = '~\b(?:ok)?l(?:ab|ch)\([^()]*+\)~';
    if (!preg_match_all($cor, $a, $deA) || preg_match_all($cor, $b, $deB) !== count($deA[0])) return false;
    if (preg_split($cor, $a) !== preg_split($cor, $b)) return false;
    $numero = '~(?<![A-Za-z0-9_.-])[+-]?(?:\d++(?:\.\d++)?|\.\d++)~';
    foreach ($deA[0] as $i => $corA) {
        if (preg_split($numero, $corA) !== preg_split($numero, $deB[0][$i])) return false;
        preg_match_all($numero, $corA, $x);
        preg_match_all($numero, $deB[0][$i], $y);
        foreach ($x[0] as $n => $valor) {
            if (abs((float)$valor - (float)$y[0][$n]) > 1e-5 * max(1.0, abs((float)$valor))) return false;
        }
    }
    return true;
}

/**
 * O que a folha tem e o bundle não garante. Vazio = folha coberta.
 *
 * Toda regra conta, em uso ou não: o disco e o HTML podem estar mais velhos que a folha, e não provam que
 * uma classe deixou de ser usada. `css_precompiled` é comparado regra a regra. `css_compiled` é a saída do
 * Tailwind do navegador, com outro formato: ver `tailwind_consolidado_faltantes_delta()`.
 *
 * @param array<string,mixed> $bundle saída de `tailwind_consolidado_indice()`
 * @return list<string>
 */
function tailwind_consolidado_faltantes(string $css, array $bundle, bool $delta = false): array
{
    if ($delta) return tailwind_consolidado_faltantes_delta($css, $bundle);
    $folha = tailwind_consolidado_indice($css, $bundle['tema']);
    $faltam = [];
    $comparar = static fn(string $a, string $b): int => tailwind_consolidado_iguais($a, $b) ? 0 : strcmp($a, $b);
    foreach ($folha['classes'] as $classe => $regras) {
        $doBundle = $bundle['classes'][$classe] ?? null;
        if ($doBundle === null) {
            $faltam[] = (string)$classe;
            continue;
        }
        // Regra que só o bundle tem também muda o resultado. Fora de utilities ela é do CSS do projeto, que a
        // folha de recurso isolado não traz e o layout já entregava.
        $aMais = array_filter(array_keys(array_diff_key($doBundle, $regras)), static fn(string $chave): bool => str_contains($chave, '@layer utilities'));
        if ($aMais !== [] || array_udiff_assoc($regras, $doBundle, $comparar) !== []) $faltam[] = $classe . ' (regra diferente)';
    }
    foreach (array_keys(array_udiff_assoc($folha['sem_classe'], $bundle['sem_classe'], $comparar)) as $chave) {
        $faltam[] = substr(explode("\x1f", $chave)[1], 0, 80) . ' (regra sem classe)';
    }
    foreach (array_keys(array_diff_key($folha['outras'], $bundle['outras'])) as $regra) $faltam[] = substr((string)$regra, 0, 80) . ' (regra sem classe)';
    foreach (['@keyframes ' => 'keyframes', '@property ' => 'propriedades', '' => 'variaveis'] as $prefixo => $tipo) {
        foreach ($folha[$tipo] as $nome => $valor) {
            $outro = $bundle[$tipo][$nome] ?? null;
            if ($outro === null) $faltam[] = $prefixo . $nome . ' (ausente)';
            elseif (!tailwind_consolidado_iguais($outro, $valor)) $faltam[] = $prefixo . $nome . ' (valor diferente)';
        }
    }

    $faltam = array_values(array_unique($faltam));
    sort($faltam, SORT_STRING);
    return $faltam;
}

/**
 * Candidatas tiradas das folhas que o bundle pretende substituir: classes e variáveis de tema. É o que
 * mantém no bundle a classe cuja fonte falta ou está velha nesta máquina.
 *
 * @param array<string,array<string,mixed>> $recursos
 */
function tailwind_consolidado_candidatas(array $recursos): string
{
    $nomes = [];
    $lidas = [];
    foreach ($recursos as $r) {
        foreach ($r['folhas'] ?? [] as $folha) {
            $hash = gestor_tailwind_consolidado_hash($folha);
            if ($hash === '' || isset($lidas[$hash])) continue;
            $lidas[$hash] = true;
            foreach (tailwind_consolidado_ler($folha)['regras'] as $regra) {
                foreach (tailwind_consolidado_seletor_classes($regra['sel'])['definidas'] as $classe) $nomes[$classe] = true;
                foreach ($regra['decls'] as $decl) {
                    if (str_starts_with($decl, '--') && !str_starts_with($decl, '--tw-')) $nomes['var(' . strstr($decl, ':', true) . ')'] = true;
                }
            }
        }
    }
    ksort($nomes, SORT_STRING);
    return implode("\n", array_map('strval', array_keys($nomes))) . "\n";
}

/**
 * Classes dos atributos `class`, incluindo as de valor arbitrário (`w-[120px]`), que
 * `gestor_css_classes_usadas()` descarta para não confundir com marcadores de template.
 *
 * @return list<string>
 */
function tailwind_consolidado_classes_html(string $html): array
{
    if (!preg_match_all('/\bclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $m, PREG_SET_ORDER)) return [];
    $classes = [];
    foreach ($m as $atributo) {
        $valor = html_entity_decode(($atributo[1] ?? '') . ($atributo[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach (preg_split('/\s+/', trim($valor)) ?: [] as $classe) {
            if ($classe === '' || $classe === 'group' || $classe === 'peer' || preg_match('~\[\[|\]\]|[{}]|^#.*#$|^@$~', $classe)) continue;
            $classes[$classe] = true;
        }
    }
    return array_map('strval', array_keys($classes));
}

// ========================= COLETA =========================

/**
 * Chave `tabela|idioma|id`. O id de página só é único por módulo: quando dois módulos repetem o id no
 * mesmo idioma, as chaves deles ganham o módulo no fim.
 *
 * @param list<array<string,mixed>> $recursos
 * @return array<string,array<string,mixed>>
 */
function tailwind_consolidado_indexar(array $recursos): array
{
    $quantos = [];
    foreach ($recursos as $r) {
        $base = $r['tabela'] . '|' . $r['language'] . '|' . $r['id'];
        $quantos[$base] = ($quantos[$base] ?? 0) + 1;
    }
    $indexados = [];
    foreach ($recursos as $r) {
        $chave = $r['tabela'] . '|' . $r['language'] . '|' . $r['id'];
        if ($quantos[$chave] > 1) $chave .= '|' . $r['modulo'];
        $indexados[$chave] = $r + ['chave' => $chave];
    }
    ksort($indexados, SORT_STRING);
    return $indexados;
}

/**
 * Recursos do banco que entram no bundle. Usada pelo `css:rebuild` e pelo `css:audit`.
 *
 * @param callable(string):iterable $consultar executa o SELECT e devolve as linhas
 * @param callable(string,string):bool $temColuna
 * @param list<string> $layouts
 * @return array<string,array<string,mixed>>
 */
function tailwind_consolidado_recursos_banco(callable $consultar, callable $temColuna, array $layouts): array
{
    $recursos = [];
    foreach (TAILWIND_CONSOLIDADO_TIPOS as $tabela) {
        if (!$temColuna($tabela, 'html') || !$temColuna($tabela, 'framework_css')) continue;
        $campos = ['id', 'language', 'html', 'css', 'css_precompiled', 'framework_css'];
        foreach (['css_compiled', 'layout_id', 'layouts_users_profiles', 'modulo', 'caminho'] as $coluna) {
            if ($temColuna($tabela, $coluna)) $campos[] = $coluna;
        }
        foreach ($consultar('SELECT ' . implode(', ', $campos) . " FROM `{$tabela}` WHERE status!='D'") as $linha) {
            $html = (string)($linha['html'] ?? '');
            if (trim($html) === '' || strtolower(trim((string)($linha['framework_css'] ?? ''))) !== 'tailwindcss') continue;
            $id = (string)($linha['id'] ?? '');
            $possiveis = [];
            if ($tabela === 'layouts') {
                if (!in_array($id, $layouts, true)) continue;
            } elseif ($tabela === 'paginas') {
                $possiveis = tailwind_consolidado_layouts_possiveis((string)($linha['layout_id'] ?? ''), $linha['layouts_users_profiles'] ?? null);
                if (!array_intersect($possiveis, $layouts)) continue;
            }
            $recursos[] = [
                'tabela' => $tabela,
                'id' => $id,
                'language' => (string)($linha['language'] ?? ''),
                'modulo' => (string)($linha['modulo'] ?? ''),
                'layouts' => $possiveis,
                'caminho' => (string)($linha['caminho'] ?? ''),
                'html' => $html,
                'css' => (string)($linha['css'] ?? ''),
                'folhas' => ['css_precompiled' => (string)($linha['css_precompiled'] ?? ''), 'css_compiled' => (string)($linha['css_compiled'] ?? '')],
                'fontes' => [],
                'safelist' => [],
            ];
        }
    }
    return tailwind_consolidado_indexar($recursos);
}

/**
 * Recursos do disco que entram no bundle: os do projeto e, sem repetir o que ele já traz, os do Core.
 *
 * @param list<array<string,mixed>> $descritores saída de `tailwind_recursos_descobrir()`
 * @param list<string> $layouts
 * @return array<string,array<string,mixed>>
 */
function tailwind_consolidado_recursos_disco(array $descritores, array $layouts, array $idiomas): array
{
    $encontrados = [];
    $incluir = static function (array $d, array $possiveis) use (&$encontrados, $layouts): void {
        $tabela = TAILWIND_CONSOLIDADO_TIPOS[$d['type']];
        if ($tabela === 'layouts' && !in_array($d['id'], $layouts, true)) return;
        if ($tabela === 'paginas' && !array_intersect($possiveis, $layouts)) return;
        // Página: única por módulo. Os demais: únicos por idioma. O projeto entra antes e vence.
        $identidade = implode('|', [$tabela, $d['language'], $tabela === 'paginas' ? (string)$d['module'] : '', $d['id']]);
        if (isset($encontrados[$identidade])) return;
        $ler = static fn(string $arquivo): string => is_file($arquivo) ? tailwind_consolidado_lf(stripUtf8Bom((string)file_get_contents($arquivo)) ?? '') : '';
        $encontrados[$identidade] = [
            'tabela' => $tabela,
            'id' => $d['id'],
            'language' => $d['language'],
            'modulo' => (string)$d['module'],
            'layouts' => $possiveis,
            'caminho' => '',
            'html' => $ler($d['html']),
            'css' => $ler($d['css']),
            'folhas' => ['css_precompiled' => $ler($d['output'])],
            'fontes' => $d['sources'],
            'safelist' => $d['safelist'],
        ];
    };
    foreach ($descritores as $d) {
        $incluir($d, $d['type'] === 'pages' ? array_values(array_unique(array_merge([$d['layout_id']], $d['layouts_cobertos']))) : []);
    }

    // O Core fica na raiz da CLI; no próprio Core não há segunda camada.
    $core = isset($GLOBALS['SYSTEM_PATH']) ? realpath($GLOBALS['SYSTEM_PATH'] . 'gestor') : false;
    $gestor = realpath((string)$GLOBALS['GESTOR_DIR']);
    if ($core !== false && $core !== $gestor) {
        foreach (tailwind_consolidado_descritores_core($core, $idiomas) as [$d, $possiveis]) $incluir($d, $possiveis);
    }
    return tailwind_consolidado_indexar(array_values($encontrados));
}

/** @return iterable<array{0:array<string,mixed>,1:list<string>}> */
function tailwind_consolidado_descritores_core(string $core, array $idiomas): iterable
{
    $bases = [[null, $core . DIRECTORY_SEPARATOR . 'resources', null]];
    foreach (glob($core . DIRECTORY_SEPARATOR . 'modulos' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $pasta) {
        $dados = jsonRead($pasta . DIRECTORY_SEPARATOR . basename($pasta) . '.json');
        if ($dados) $bases[] = [basename($pasta), $pasta . DIRECTORY_SEPARATOR . 'resources', $dados['resources'] ?? []];
    }
    foreach ($bases as [$modulo, $raiz, $declarados]) {
        foreach ($idiomas as $idioma) {
            foreach (array_keys(TAILWIND_CONSOLIDADO_TIPOS) as $tipo) {
                $itens = $modulo === null
                    ? jsonRead($raiz . DIRECTORY_SEPARATOR . $idioma . DIRECTORY_SEPARATOR . $tipo . '.json')
                    : ($declarados[$idioma][$tipo] ?? null);
                foreach ((array)$itens as $item) {
                    if (!is_array($item) || !is_string($item['id'] ?? null) || getFrameworkCss($item) !== 'tailwindcss') continue;
                    $pasta = implode(DIRECTORY_SEPARATOR, [$raiz, $idioma, $tipo, $item['id']]);
                    $arquivo = $pasta . DIRECTORY_SEPARATOR . $item['id'];
                    if (!is_file($arquivo . '.html')) continue;
                    yield [[
                        'type' => $tipo, 'id' => $item['id'], 'language' => $idioma, 'module' => $modulo,
                        'html' => $arquivo . '.html', 'css' => $arquivo . '.css', 'output' => $arquivo . '.precompiled.css',
                        'sources' => tailwind_recursos_sources($item, $pasta, $core),
                        'safelist' => array_values(array_filter((array)($item['tailwind_safelist'] ?? []), 'is_string')),
                    ], tailwind_consolidado_layouts_possiveis((string)($item['layout'] ?? ''), $item['layouts_users_profiles'] ?? null)];
                }
            }
        }
    }
}

// ========================= COMPILAÇÃO =========================

/**
 * Compila o bundle. Mesmo motor (worker ou CLI) e mesma fila da máquina do build por recurso.
 *
 * O HTML é materializado no temporário do sistema: `.tailwind-build` está fora da varredura.
 *
 * @param array<string,array<string,mixed>> $recursos
 * @return array{css:string,versao:string}
 */
function tailwind_consolidado_compilar(array $recursos, string $gestorRaiz, string $centralInput, bool $comFila = true): array
{
    if ($recursos === []) throw new RuntimeException('Nenhum recurso para o bundle consolidado.');
    $gestorRaiz = rtrim($gestorRaiz, '/\\') . DIRECTORY_SEPARATOR;
    $marca = bin2hex(random_bytes(6));
    $pastaFontes = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2ftw' . $marca;
    // Pasta própria, fora de `regen`, que o css:rebuild esvazia no fim. O `@import "tailwindcss"`
    // só resolve com o input dentro da árvore do gestor.
    $pastaBuild = $gestorRaiz . '.tailwind-build' . DIRECTORY_SEPARATOR . 'consolidado';
    foreach ([$pastaFontes, $pastaBuild] as $pasta) {
        if (!is_dir($pasta) && !@mkdir($pasta, 0777, true) && !is_dir($pasta)) throw new RuntimeException("Falha ao criar diretório: {$pasta}");
    }
    $input = $pastaBuild . DIRECTORY_SEPARATOR . 'input-' . $marca . '.css';
    $saida = $pastaBuild . DIRECTORY_SEPARATOR . 'output-' . $marca . '.css';
    $html = $pastaFontes . DIRECTORY_SEPARATOR . 'recursos.html';

    try {
        $conteudo = '';
        $fontes = [];
        $safelist = [];
        foreach ($recursos as $r) {
            // O CSS autoral entra por causa de `@apply` e das variáveis de tema que ele consome.
            $conteudo .= tailwind_consolidado_lf($r['html'] . "\n" . $r['css'] . "\n" . ($r['renderizado'] ?? '')) . "\n";
            $fontes = array_merge($fontes, $r['fontes']);
            $safelist = array_merge($safelist, $r['safelist']);
        }
        $conteudo .= tailwind_consolidado_candidatas($recursos);
        if (file_put_contents($html, $conteudo) === false) throw new RuntimeException("Falha ao gravar temporário: {$html}");
        $fontes = array_values(array_unique($fontes));
        $safelist = array_values(array_unique($safelist));
        sort($fontes, SORT_STRING);
        sort($safelist, SORT_STRING);
        $css = tailwind_recursos_input_temporario([
            'layout' => true, 'html' => $html, 'sources' => $fontes, 'safelist' => $safelist,
        ], $centralInput, $pastaBuild);
        tailwind_recursos_atomic_write($input, $css);

        $versao = tailwind_consolidado_executar($input, $saida, $gestorRaiz, $comFila);
        $compilado = is_file($saida) ? tailwind_consolidado_lf((string)file_get_contents($saida)) : '';
        if (trim($compilado) === '') throw new RuntimeException('Tailwind gerou saída vazia para o bundle consolidado.');
        return ['css' => $compilado, 'versao' => $versao];
    } finally {
        foreach ([$html, $input, $saida] as $arquivo) if (is_file($arquivo)) @unlink($arquivo);
        @rmdir($pastaFontes);
        @rmdir($pastaBuild);
    }
}

/** Uma compilação, com a escolha de motor do build por recurso. Devolve a versão do Tailwind. */
function tailwind_consolidado_executar(string $input, string $saida, string $cwd, bool $comFila = true): string
{
    $tarefa = [['input' => $input, 'output' => $saida]];
    $conferir = static function (int $_, bool $ok, string $detalhe): void {
        if (!$ok) throw new RuntimeException('Falha ao compilar o bundle consolidado: ' . $detalhe);
    };
    $modo = tailwind_recursos_modo();
    $nodeModules = $modo === 'worker' || ($modo === 'auto' && !tailwind_recursos_comando_configurado())
        ? tailwind_recursos_node_modules() : null;
    if ($nodeModules === null && $modo === 'worker') {
        throw new RuntimeException('--tailwind-mode=worker exige @tailwindcss/node, @tailwindcss/oxide e tailwindcss em node_modules.');
    }

    $fila = $comFila ? tailwind_recursos_fila_entrar() : null;
    $worker = [];
    try {
        if ($nodeModules !== null) {
            try {
                $worker = tailwind_recursos_worker_iniciar(tailwind_recursos_node_binario(), $nodeModules, 1, $cwd);
            } catch (RuntimeException $erro) {
                if ($modo === 'worker') throw $erro;
                cliProgress('       [aviso] ' . $erro->getMessage() . ' Usando o Tailwind CLI.', false);
            }
        }
        if ($worker !== []) {
            tailwind_recursos_lote_worker($worker, $tarefa, $cwd, $conferir);
            tailwind_recursos_worker_encerrar($worker);
            return tailwind_recursos_versao_pacote((string)$nodeModules);
        }
        $comando = tailwind_recursos_resolver_command();
        if ($comando === null) throw new RuntimeException('Tailwind CLI não encontrado.');
        tailwind_recursos_lote_cli($comando, $tarefa, 1, $cwd, $conferir);
        return tailwind_recursos_cli_version($comando);
    } finally {
        if ($worker !== []) tailwind_recursos_worker_encerrar($worker, true);
        tailwind_recursos_fila_sair($fila);
    }
}

// ========================= MANIFESTO =========================

/**
 * Manifesto completo em memória; `tailwind_consolidado_gravar()` separa `recursos` e `sem_regra`.
 *
 * @param array<string,array<string,mixed>> $recursos
 * @param list<string> $layouts
 * @return array<string,mixed>
 */
function tailwind_consolidado_manifesto_montar(string $css, string $versao, array $recursos, array $layouts, string $centralInput): array
{
    $bundle = tailwind_consolidado_indice($css);
    $classes = $bundle['classes'];
    $hashFontes = [];
    $cobertos = [];
    $descobertos = [];
    $faltasPorFolha = [];
    $registros = [];
    $presentes = [];
    $entradas = [];
    $semRegra = [];
    $legados = [];

    foreach ($recursos as $chave => $r) {
        foreach (tailwind_consolidado_classes_html($r['html']) as $classe) {
            if (!isset($classes[$classe])) $semRegra[$classe] = true;
        }
        foreach ($r['fontes'] as $fonte) $hashFontes[tailwind_recursos_chave_fonte($fonte)] ??= tailwind_recursos_hash_arquivo($fonte);
        $faltantes = [];
        foreach ($r['folhas'] as $tipo => $folha) {
            $hash = gestor_tailwind_consolidado_hash($folha);
            if ($hash === '') continue;
            $delta = $tipo === 'css_compiled';
            $faltam = $faltasPorFolha[$hash . ($delta ? 'd' : '')] ??= tailwind_consolidado_faltantes($folha, $bundle, $delta);
            if ($faltam === []) $cobertos[$hash] = 1;
            elseif (!$delta) $descobertos[$hash] = 1;
            // Sem a folha do layout no bundle, o runtime serve as páginas dele no modo legado.
            if ($faltam !== [] && $r['tabela'] === 'layouts' && !$delta) $legados[$chave] = true;
            $faltantes = array_merge($faltantes, $faltam);
        }
        $faltantes = array_values(array_unique($faltantes));
        sort($faltantes, SORT_STRING);
        $registros[$chave] = [
            'html' => hash('sha256', tailwind_consolidado_lf($r['html'])),
            'coberto' => $faltantes === [],
            'faltantes' => array_slice($faltantes, 0, TAILWIND_CONSOLIDADO_FALTANTES_MAX),
        ];
        $entradas[$chave] = [$registros[$chave]['html'], hash('sha256', tailwind_consolidado_lf($r['css'])), hash('sha256', $r['renderizado'] ?? ''), $r['safelist'],
            array_map('gestor_tailwind_consolidado_hash', $r['folhas'])];
        if ($r['tabela'] === 'layouts') $presentes[$r['id']] = true;
    }

    // O mesmo CSS nas duas colunas: vale o critério mais exigente.
    $cobertos = array_diff_key($cobertos, $descobertos);
    ksort($cobertos, SORT_STRING);
    ksort($registros, SORT_STRING);
    ksort($entradas, SORT_STRING);
    ksort($hashFontes, SORT_STRING);
    ksort($semRegra, SORT_STRING);
    $presentes = array_values(array_intersect($layouts, array_map('strval', array_keys($presentes))));

    return [
        'versao' => TAILWIND_CONSOLIDADO_VERSAO,
        'css_hash' => hash('sha256', tailwind_consolidado_lf($css)),
        // Identidade usada pelo manifesto de `dist/`: o runtime confere se a cópia publicada é esta.
        'css_sha1' => sha1($css),
        // Tamanho exato do arquivo: o runtime reconhece por ele um CSS que não é deste manifesto.
        'css_bytes' => strlen($css),
        'tailwind' => $versao,
        'fingerprint' => hash('sha256', (string)json_encode([
            'versao' => TAILWIND_CONSOLIDADO_VERSAO, 'central' => tailwind_recursos_hash_arquivo($centralInput), 'tailwind' => $versao,
            'layouts' => $presentes, 'recursos' => $entradas, 'fontes' => $hashFontes,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        'layouts' => $presentes,
        'cobertos' => $cobertos,
        'recursos' => $registros,
        'layouts_legados' => array_map('strval', array_keys($legados)),
        // Classes lidas nesta compilação e que o Tailwind não gera (ganchos de JS): a auditoria não as cobra.
        'sem_regra' => array_map('strval', array_keys($semRegra)),
    ];
}

/**
 * Grava css, registro por recurso e manifesto, nesta ordem, cada um por troca atômica. O registro leva o
 * `css_hash` a que se refere, para a auditoria reconhecer um par trocado.
 */
function tailwind_consolidado_gravar(string $gestorRaiz, string $css, array $manifesto): void
{
    $manifesto['cobertos'] = (object)$manifesto['cobertos'];
    $registro = [
        'versao' => TAILWIND_CONSOLIDADO_VERSAO,
        'css_hash' => $manifesto['css_hash'],
        'recursos' => (object)$manifesto['recursos'],
        'sem_regra' => $manifesto['sem_regra'],
    ];
    unset($manifesto['recursos'], $manifesto['layouts_legados'], $manifesto['sem_regra']);
    $json = static fn(array $dados): string => json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    $textoRegistro = $json($registro);
    $textoManifesto = $json($manifesto);
    tailwind_recursos_atomic_write(tailwind_consolidado_caminho($gestorRaiz, TAILWIND_CONSOLIDADO_CSS), $css);
    tailwind_recursos_atomic_write(tailwind_consolidado_caminho($gestorRaiz, TAILWIND_CONSOLIDADO_RECURSOS), $textoRegistro);
    tailwind_recursos_atomic_write(tailwind_consolidado_caminho($gestorRaiz, TAILWIND_CONSOLIDADO_MANIFESTO), $textoManifesto);
}

/**
 * Compila, prova a cobertura e, sem `$simular`, grava.
 *
 * A vez na fila vai da compilação à versão de cache: duas gerações simultâneas não deixam o CSS de uma
 * com o manifesto ou o token da outra.
 *
 * @param callable():void|null $versionar grava a versão de cache do bundle
 * @return array<string,mixed>
 */
function tailwind_consolidado_gerar(string $gestorRaiz, array $recursos, array $layouts, string $centralInput, bool $simular = false, ?callable $versionar = null): array
{
    $fila = tailwind_recursos_fila_entrar();
    $inicio = microtime(true);
    try {
        $compilado = tailwind_consolidado_compilar($recursos, $gestorRaiz, $centralInput, false);
        $manifesto = tailwind_consolidado_manifesto_montar($compilado['css'], $compilado['versao'], $recursos, $layouts, $centralInput);
        if (!$simular) {
            tailwind_consolidado_gravar($gestorRaiz, $compilado['css'], $manifesto);
            if ($versionar !== null) $versionar();
        }
    } finally {
        tailwind_recursos_fila_sair($fila);
    }
    return [
        'css' => $compilado['css'],
        'manifesto' => $manifesto,
        'bytes' => strlen($compilado['css']),
        'segundos' => microtime(true) - $inicio,
        'sem_layout' => array_values(array_diff($layouts, $manifesto['layouts'])),
    ];
}

/** Linhas de resumo comuns aos dois produtores. @return list<string> */
function tailwind_consolidado_resumo(array $resultado): array
{
    $recursos = $resultado['manifesto']['recursos'];
    $fora = array_filter($recursos, static fn(array $r): bool => !$r['coberto']);
    $linhas = [sprintf(
        'Bundle consolidado: %d B, %d layout(s), %d recurso(s), %d com folha própria, %s s.',
        $resultado['bytes'], count($resultado['manifesto']['layouts']), count($recursos), count($fora), number_format($resultado['segundos'], 1, ',', '')
    )];
    foreach (array_slice($fora, 0, 10, true) as $chave => $r) {
        $linhas[] = '  folha mantida: ' . $chave . ' (' . implode(', ', array_slice($r['faltantes'], 0, 5)) . (count($r['faltantes']) > 5 ? ', …' : '') . ')';
    }
    if (count($fora) > 10) $linhas[] = '  … e mais ' . (count($fora) - 10) . ' (lista completa em ' . TAILWIND_CONSOLIDADO_RECURSOS . ').';
    foreach ($resultado['manifesto']['layouts_legados'] as $chave) {
        $linhas[] = "AVISO: a folha do layout {$chave} não está coberta; as páginas dele são servidas no modo legado.";
    }
    return $linhas;
}

/**
 * Produtor do `resources:sync`: gera o bundle que viaja no pacote. Sem ativação, não faz nada.
 *
 * Falha de compilação sobe como exceção (o build para) e os artefatos anteriores ficam.
 */
function tailwind_consolidado_compilar_disco(array $map): ?array
{
    $gestorRaiz = (string)$GLOBALS['GESTOR_DIR'];
    foreach (tailwind_consolidado_layouts_recusados($gestorRaiz) as $id) {
        tailwind_recursos_aviso("Bundle consolidado: o layout `{$id}` é do painel ou de iframe e foi recusado.");
    }
    $layouts = tailwind_consolidado_layouts($gestorRaiz);
    $centralInput = $layouts === [] ? null : tailwind_recursos_input_central();
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    if ($centralInput === null || isset($args['no-tailwind'])) return null;
    if (isset($args['tailwind-import-only'])) {
        cliProgress('       Bundle consolidado: mantido o atual (--tailwind-import-only).', false);
        return null;
    }

    // A descoberta já rodou no build por recurso; os avisos dela não se repetem aqui.
    $avisos = $GLOBALS['TAILWIND_RECURSOS_AVISOS'] ?? [];
    $GLOBALS['CLI_ARGS'] = ['quiet' => true] + $args;
    try {
        $descritores = tailwind_recursos_descobrir($map);
    } finally {
        $GLOBALS['CLI_ARGS'] = $args;
        $GLOBALS['TAILWIND_RECURSOS_AVISOS'] = $avisos;
    }
    $recursos = tailwind_consolidado_recursos_disco($descritores, $layouts, array_keys($map['languages'] ?? []));
    $resultado = tailwind_consolidado_gerar($gestorRaiz, $recursos, $layouts, $centralInput, false, static function () use ($gestorRaiz, $args): void {
        if (empty($args['no-assets'])) asset_versions_update($gestorRaiz, false, isset($args['quiet']));
    });
    foreach ($resultado['sem_layout'] as $id) {
        tailwind_recursos_aviso("Bundle consolidado: o layout `{$id}` está na lista e não existe como recurso Tailwind; ele segue no modo legado.");
    }
    foreach (tailwind_consolidado_resumo($resultado) as $linha) cliProgress('       ' . $linha, false);
    return $resultado;
}

// ========================= AUDITORIA =========================

/**
 * Situação do modo consolidado. Função de leitura: não grava nada.
 *
 * `problemas` lista só o que precisa de ação. Recurso com HTML novo cujas classes já estão no bundle
 * aparece em `mudaram`, sem virar problema: a página está certa até o próximo `css:rebuild`.
 *
 * @param array<string,array<string,mixed>> $recursos saída de `tailwind_consolidado_recursos_banco()`
 * @param list<string> $layouts
 * @return array<string,mixed>
 */
function tailwind_consolidado_auditar(string $gestorRaiz, array $recursos, array $layouts): array
{
    $rel = [
        'layouts' => $layouts, 'layouts_recusados' => tailwind_consolidado_layouts_recusados($gestorRaiz),
        'bundle' => 'ok', 'bytes' => 0, 'token' => 'ok',
        'recursos' => count($recursos), 'cobertos' => 0, 'nao_cobertos' => [], 'mudaram' => [], 'problemas' => [], 'paginas' => [],
    ];
    foreach ($rel['layouts_recusados'] as $id) $rel['problemas'][] = "layout recusado na lista (painel ou iframe): {$id}";

    if ($layouts === []) {
        $rel['bundle'] = $rel['token'] = '-';
        return $rel;
    }
    $arquivoCss = tailwind_consolidado_caminho($gestorRaiz, TAILWIND_CONSOLIDADO_CSS);
    $arquivoManifesto = tailwind_consolidado_caminho($gestorRaiz, TAILWIND_CONSOLIDADO_MANIFESTO);
    $manifesto = gestor_tailwind_consolidado_manifesto($gestorRaiz);
    if (!is_file($arquivoCss) || !is_array($manifesto)) {
        $lido = gestor_tailwind_consolidado_json($arquivoManifesto);
        $outroCss = is_int($lido['css_bytes'] ?? null) && is_file($arquivoCss) && $lido['css_bytes'] !== filesize($arquivoCss);
        $rel['bundle'] = !is_file($arquivoCss) ? 'ausente' : ($outroCss ? 'de outro build que não o do manifesto'
            : (is_file($arquivoManifesto) ? 'manifesto inválido' : 'sem manifesto'));
        $rel['token'] = '-';
        $rel['problemas'][] = 'bundle ' . $rel['bundle'] . ': as páginas estão no modo legado; rode css:rebuild';
        return $rel;
    }

    $css = tailwind_consolidado_lf((string)file_get_contents($arquivoCss));
    $rel['bytes'] = strlen($css);
    if (!hash_equals((string)($manifesto['css_hash'] ?? ''), hash('sha256', $css))) {
        $rel['bundle'] = 'adulterado';
        $rel['problemas'][] = 'bundle adulterado: o CSS não é o que o manifesto registra';
    }
    $versoes = json_decode((string)@file_get_contents(tailwind_consolidado_caminho($gestorRaiz, INSTALACAO_ASSETS_VERSOES)), true);
    $token = is_array($versoes) ? (string)($versoes['owners'][TAILWIND_CONSOLIDADO_OWNER] ?? '') : '';
    if ($token !== asset_versions_owner_token($gestorRaiz, TAILWIND_CONSOLIDADO_OWNER)) {
        $rel['token'] = $token === '' ? 'ausente' : 'desatualizado';
        $rel['problemas'][] = 'versão de cache do bundle ' . $rel['token'] . ': o navegador pode manter o CSS antigo';
    }
    $registrados = array_values(array_intersect($layouts, (array)($manifesto['layouts'] ?? [])));
    foreach (array_diff($layouts, $registrados) as $id) $rel['problemas'][] = "layout listado sem registro no bundle: {$id}";

    $classes = tailwind_consolidado_classes($css);
    $registro = gestor_tailwind_consolidado_json(tailwind_consolidado_caminho($gestorRaiz, TAILWIND_CONSOLIDADO_RECURSOS));
    $temRegistro = is_array($registro['recursos'] ?? null) && ($registro['css_hash'] ?? null) === $manifesto['css_hash'];
    if (!$temRegistro) {
        $rel['problemas'][] = $registro === null
            ? 'registro de recursos ausente: não há como saber o que mudou depois do bundle; rode css:rebuild'
            : 'registro de recursos é de outro bundle: rode css:rebuild';
    }
    $registros = $temRegistro ? $registro['recursos'] : [];
    $semRegra = array_fill_keys($temRegistro ? (array)($registro['sem_regra'] ?? []) : [], true);
    // O runtime só usa o bundle nas páginas cujo layout está coberto. O CSS autoral do layout chega a todas elas.
    $legados = $autorais = [];
    foreach ($recursos as $chave => $r) {
        if ($r['tabela'] === 'componentes') $autorais['componentes'][$r['id'] . '|' . $r['language']] = $r['css'];
        if ($r['tabela'] !== 'layouts') continue;
        $autorais['layouts'][$r['id'] . '|' . $r['language']] = $r['css'];
        $hash = gestor_tailwind_consolidado_hash($r['folhas']['css_precompiled'] ?? '');
        if ($hash === '' || isset($manifesto['cobertos'][$hash])) continue;
        $legados[$r['id'] . '|' . $r['language']] = true;
        $rel['problemas'][] = "folha do layout fora do bundle: {$chave}; as páginas dele estão no modo legado"
            . (($motivos = array_slice((array)($registros[$chave]['faltantes'] ?? []), 0, 3)) ? ' (' . implode(', ', $motivos) . ')' : '');
    }
    $autoral = static function (array $r) use ($autorais): string {
        // Componente e template podem entrar em qualquer layout do modo; a página, só nos dela.
        $css = $r['css'];
        foreach ($autorais['layouts'] ?? [] as $quem => $texto) {
            [$id, $idioma] = explode('|', $quem);
            if ($idioma === $r['language'] && ($r['tabela'] !== 'paginas' || in_array($id, $r['layouts'] ?? [], true))) $css .= "\n" . $texto;
        }
        preg_match_all('~componente#([A-Za-z0-9_-]+)~', $r['html'], $m);
        foreach (array_unique($m[1]) as $id) $css .= "\n" . ($autorais['componentes'][$id . '|' . $r['language']] ?? '');
        return $css;
    };
    foreach ($recursos as $chave => $r) {
        $padrao = $r['tabela'] === 'layouts' ? $r['id'] : ($r['layouts'][0] ?? '');
        $noLegado = isset($legados[$padrao . '|' . $r['language']]);
        $dados = $registros[$chave] ?? null;
        $mudou = !is_array($dados) || ($dados['html'] ?? '') !== hash('sha256', tailwind_consolidado_lf($r['html']));
        // O que o runtime ainda emite para este recurso, depois do bundle.
        $emitidas = $classes;
        $folhasFora = 0;
        foreach ($r['folhas'] as $folha) {
            $hash = gestor_tailwind_consolidado_hash($folha);
            if ($hash === '' || isset($manifesto['cobertos'][$hash])) continue;
            $folhasFora++;
            $emitidas += tailwind_consolidado_classes($folha);
        }
        if ($folhasFora === 0) $rel['cobertos']++;
        else $rel['nao_cobertos'][$chave] = is_array($dados) ? (array)($dados['faltantes'] ?? []) : [];

        $propria = $emitidas + tailwind_consolidado_classes($autoral($r), true);
        $usadas = tailwind_consolidado_classes_html($r['html']);
        $sem = array_values(array_filter($usadas, static fn(string $c): bool => !isset($propria[$c])));
        sort($sem, SORT_STRING);
        // O que o compilador já leu e não gerou não é falta do bundle; classe que ele nunca viu, é.
        $novas = array_values(array_filter($sem, static fn(string $c): bool => !isset($semRegra[$c])));
        if ($mudou && $temRegistro) $rel['mudaram'][$chave] = $novas;
        if ($novas && $temRegistro && !$noLegado) $rel['problemas'][] = "HTML usa classe fora do bundle: {$chave} (" . implode(', ', array_slice($novas, 0, 5)) . ')';
        if ($r['tabela'] === 'layouts' || $r['tabela'] === 'paginas') {
            // Página é medida pelo bundle quando o layout padrão dela está coberto.
            if (!$noLegado && in_array($padrao, $registrados, true)) $rel['paginas'][$chave] = ['stale' => $mudou, 'sem_css' => $sem, 'usadas' => count($usadas)];
        }
    }
    return $rel;
}

/**
 * Auditoria de uma resposta HTTP no modo consolidado: o `<link>` do bundle chegou, responde e é o do
 * manifesto? Devolve também o CSS dele quando a URL é absoluta, que a leitura legada trata como CDN.
 *
 * @param callable(string):(string|false) $buscar
 * @return array{css:string,texto:string}
 */
function tailwind_consolidado_auditar_pagina(string $gestorRaiz, string $html, string $url, callable $buscar): array
{
    if (!preg_match('~<link\b[^>]*data-tailwind-role=["\']project-bundle["\'][^>]*>~i', $html, $tag)
        || !preg_match('~\bhref=["\']([^"\']+)["\']~i', $tag[0], $m)) {
        return ['css' => '', 'texto' => "bundle do projeto: não incluído (layout fora do modo consolidado ou bundle ausente)\n"];
    }
    $href = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $partes = parse_url($url);
    $origem = $partes['scheme'] . '://' . $partes['host'] . (isset($partes['port']) ? ':' . $partes['port'] : '');
    $relativa = !preg_match('~^(?:https?:)?//~i', $href);
    if (str_starts_with($href, '//')) $href = $partes['scheme'] . ':' . $href;
    elseif ($relativa) $href = $origem . '/' . ltrim($href, '/');

    $css = $buscar($href);
    if ($css === false || trim($css) === '') {
        return ['css' => '', 'texto' => "PROBLEMA: o bundle do projeto está na página e não respondeu: {$href}\n"];
    }
    $manifesto = gestor_tailwind_consolidado_manifesto($gestorRaiz);
    $confere = is_array($manifesto) && hash_equals((string)$manifesto['css_hash'], hash('sha256', tailwind_consolidado_lf($css)));
    return [
        'css' => $relativa ? '' : $css,
        'texto' => $confere ? "bundle do projeto: incluído e igual ao do manifesto\n"
            : "PROBLEMA: o bundle servido não é o do manifesto (cópia publicada antiga ou arquivo alterado): {$href}\n",
    ];
}

/** Seção de texto da auditoria. */
function tailwind_consolidado_auditoria_texto(array $rel, int $limite): string
{
    $linhas = ['=== Tailwind consolidado do projeto ==='];
    $linhas[] = 'layouts: ' . ($rel['layouts'] ? implode(', ', $rel['layouts']) : '-');
    $linhas[] = sprintf('bundle: %s (%d B) | versão de cache: %s', $rel['bundle'], $rel['bytes'], $rel['token']);
    $linhas[] = sprintf(
        'recursos: %d | cobertos: %d | com folha própria: %d | HTML mudou depois do bundle: %d',
        $rel['recursos'], $rel['cobertos'], count($rel['nao_cobertos']), count($rel['mudaram'])
    );
    foreach (array_slice($rel['nao_cobertos'], 0, $limite, true) as $chave => $faltantes) {
        $linhas[] = '  folha própria: ' . $chave . ($faltantes ? ' -> ' . implode(', ', array_slice($faltantes, 0, 8)) : '');
    }
    if ($rel['problemas']) {
        $linhas[] = 'PROBLEMAS: ' . count($rel['problemas']);
        foreach (array_slice($rel['problemas'], 0, max($limite, 10)) as $problema) $linhas[] = '  - ' . $problema;
        if (count($rel['problemas']) > max($limite, 10)) $linhas[] = '  … e mais ' . (count($rel['problemas']) - max($limite, 10));
    } else {
        $linhas[] = 'Nenhum problema no modo consolidado.';
    }
    return implode("\n", $linhas) . "\n";
}

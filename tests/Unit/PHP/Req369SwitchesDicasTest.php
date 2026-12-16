<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-369 / Frente 2.3 / CA-3 — todo switch UI 3.0 do Core (`.c2fc-chave`) tem dica (`data-c2f-dica`) e
 * `aria-label` contextualizados, bilíngues, vindos de variáveis (nunca texto fixo nem `#...#` cru).
 *
 * A varredura é automática: percorre templates (.html), PHP e JS do Core (exceto *.min.js) e falha quando um
 * switch novo nasce sem dica. Switches gerados por JS/PHP são verificados pela janela de código em volta.
 */
final class Req369SwitchesDicasTest extends TestCase
{
    private const PASTAS = ['modulos', 'resources', 'bibliotecas', 'assets'];
    private const IGNORAR = ['/vendor/', '/node_modules/', '/dist/', '/tests/', '/assets/vendor/'];

    /** @var array<string,array<string,array<string,string>>> */
    private static array $cacheVars = [];

    private static function raiz(): string
    {
        return str_replace('\\', '/', CONN2FLOW_GESTOR_ROOT);
    }

    /** @return list<string> caminhos relativos a gestor/ */
    private static function arquivos(): array
    {
        $saida = [];
        foreach (self::PASTAS as $pasta) {
            $base = self::raiz() . '/' . $pasta;
            if (!is_dir($base)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $p = str_replace('\\', '/', (string) $f);
                if (!preg_match('/\.(html|php|js)$/', $p) || substr($p, -7) === '.min.js') {
                    continue;
                }
                foreach (self::IGNORAR as $ig) {
                    if (strpos($p, $ig) !== false) {
                        continue 2;
                    }
                }
                $saida[] = substr($p, strlen(self::raiz()) + 1);
            }
        }
        sort($saida);
        return $saida;
    }

    /** @return array<string,string> id => valor */
    private static function variaveis(string $modulo, string $idioma): array
    {
        $chave = "$modulo|$idioma";
        if (isset(self::$cacheVars[$chave])) {
            return self::$cacheVars[$chave];
        }
        $arq = $modulo === '' ? self::raiz() . "/resources/$idioma/variables.json" : self::raiz() . "/modulos/$modulo/$modulo.json";
        $saida = [];
        if (is_file($arq)) {
            $dados = json_decode((string) file_get_contents($arq), true);
            $lista = $modulo === '' ? $dados : ($dados['resources'][$idioma]['variables'] ?? []);
            foreach ((array) $lista as $v) {
                $saida[$v['id']] = (string) $v['value'];
            }
        }
        return self::$cacheVars[$chave] = $saida;
    }

    private static function moduloDe(string $rel): string
    {
        return preg_match('#^modulos/([^/]+)/#', $rel, $m) ? $m[1] : '';
    }

    /**
     * Analisa um conteúdo. Retorna o total de switches, as falhas e as referências a variáveis encontradas.
     *
     * @return array{total:int,falhas:list<string>,refs:list<string>,placeholders:list<string>}
     */
    public static function analisar(string $c, string $rel): array
    {
        $falhas = [];
        $refs = [];
        $ph = [];
        $total = 0;
        $ehJs = substr($rel, -3) === '.js';

        // switches em marcação: <label|div ... class="... c2fc-chave ...">
        if (preg_match_all('/<(label|div)\b[^<>]*?\bclass="([^"]*)"/', $c, $ms, PREG_OFFSET_CAPTURE)) {
            foreach ($ms[0] as $i => $m) {
                if (!in_array('c2fc-chave', preg_split('/\s+/', trim($ms[2][$i][0])) ?: [], true)) {
                    continue;
                }
                $total++;
                $ini = $m[1];
                $tag = $ms[1][$i][0];
                $fimTag = strpos($c, "</$tag>", $ini);
                $seg = substr($c, $ini, ($fimTag === false ? 1500 : $fimTag - $ini));
                $onde = $rel . '@' . (substr_count(substr($c, 0, $ini), "\n") + 1);
                $pInput = strpos($seg, '<input');
                if ($pInput === false) {
                    $falhas[] = "$onde: switch sem <input>";
                    continue;
                }
                $cabeca = substr($seg, 0, $pInput);
                $antes = substr($c, max(0, $ini - 200), min(200, $ini));
                $dicas = [];
                if (strpos($cabeca, 'data-c2f-dica=') !== false) {
                    preg_match_all('/data-c2f-dica="([^"]*)"/', $cabeca, $d);
                    $dicas = $d[1];
                } elseif (preg_match('/data-c2f-dica="([^"]*)"[^>]*>\s*$/', $antes, $d)) {
                    $dicas = [$d[1]];
                } else {
                    $falhas[] = "$onde: switch sem data-c2f-dica";
                }
                if (!preg_match_all('/aria-label="([^"]*)"/', $seg, $a)) {
                    $falhas[] = "$onde: switch sem aria-label no input";
                    $a = [1 => []];
                }
                foreach (array_merge($dicas, $a[1]) as $valor) {
                    if (trim($valor) === '') {
                        $falhas[] = "$onde: dica/aria-label vazio";
                    }
                    if (preg_match_all('/@\[\[([\w\-]+)\]\]@/', $valor, $r)) {
                        foreach ($r[1] as $id) {
                            $refs[] = $id;
                        }
                    }
                    if (strpos($valor, '"') === false && preg_match_all('/#([\w\-]+)#/', $valor, $r) && preg_match('/aria-label="' . preg_quote($valor, '/') . '"/', $seg)) {
                        // aria-label com placeholder do módulo (ex.: nome do módulo da linha) — precisa ser trocado em código
                        foreach ($r[1] as $nome) {
                            $ph[] = $nome;
                        }
                    }
                }
                foreach ($dicas as $dica) {
                    if (preg_match('/#[\w\-]+#/', $dica)) {
                        $falhas[] = "$onde: #...# cru na dica";
                    }
                }
                // dica/aria vindos de PHP: id da variável pedido ao gestor_variaveis logo antes do switch
                if (substr($rel, -4) === '.php' && preg_match_all("/'id'\s*=>\s*'([\w\-]+)'/", substr($c, max(0, $ini - 700), min(700, $ini)), $r)) {
                    foreach ($r[1] as $id) {
                        $refs[] = $id;
                    }
                }
            }
        }

        // switches montados por JS: className = 'c2fc-chave' / 'class': 'c2fc-chave'
        if ($ehJs && preg_match_all("/(?:className\s*=\s*|'class'\s*:\s*)'c2fc-chave'/", $c, $js, PREG_OFFSET_CAPTURE)) {
            foreach ($js[0] as $m) {
                $total++;
                $janela = substr($c, $m[1], 900);
                $onde = $rel . '@' . (substr_count(substr($c, 0, $m[1]), "\n") + 1);
                if (strpos($janela, 'data-c2f-dica') === false) {
                    $falhas[] = "$onde: switch de JS sem data-c2f-dica";
                }
                if (strpos($janela, 'aria-label') === false) {
                    $falhas[] = "$onde: switch de JS sem aria-label";
                }
                if (preg_match_all("/texto\('([\w\-]+)'/", $janela, $r)) {
                    foreach ($r[1] as $id) {
                        $refs[] = $id;
                    }
                }
            }
        }

        return ['total' => $total, 'falhas' => $falhas, 'refs' => array_values(array_unique($refs)), 'placeholders' => array_values(array_unique($ph))];
    }

    public function testAutoTesteDetectaSwitchSemDica(): void
    {
        $ruim = '<label class="c2fc-chave"><input type="checkbox" name="x"><span class="c2fc-chave-trilho"></span></label>';
        $r = self::analisar($ruim, 'modulos/x/x.html');
        $this->assertSame(1, $r['total']);
        $this->assertCount(2, $r['falhas']);

        $bom = '<span data-c2f-dica="@[[sw-x-tip]]@"><label class="c2fc-chave checkbox"><input aria-label="@[[sw-x-tip]]@" type="checkbox"></label></span>';
        $r = self::analisar($bom, 'modulos/x/x.html');
        $this->assertSame([], $r['falhas']);
        $this->assertSame(['sw-x-tip'], $r['refs']);

        $r = self::analisar('<div class="c2fc-chave" data-c2f-dica="a #b#"><input aria-label="a"></div>', 'modulos/x/x.html');
        $this->assertCount(1, $r['falhas']);

        $js = "label.className = 'c2fc-chave'; input.type = 'checkbox';";
        $this->assertCount(2, self::analisar($js, 'modulos/x/x.js')['falhas']);
    }

    public function testTodosOsSwitchesDoCoreTemDicaEAriaLabel(): void
    {
        $total = 0;
        $falhas = [];
        $porModulo = [];
        foreach (self::arquivos() as $rel) {
            $c = (string) file_get_contents(self::raiz() . '/' . $rel);
            if (strpos($c, 'c2fc-chave') === false) {
                continue;
            }
            $r = self::analisar($c, $rel);
            $total += $r['total'];
            $porModulo[self::moduloDe($rel) ?: 'global'] = ($porModulo[self::moduloDe($rel) ?: 'global'] ?? 0) + $r['total'];
            array_push($falhas, ...$r['falhas']);
        }
        $this->assertGreaterThan(150, $total, 'a varredura deveria achar os switches do Core: ' . json_encode($porModulo));
        $this->assertSame([], $falhas, count($falhas) . " switch(es) sem dica/aria-label:\n" . implode("\n", $falhas));
    }

    public function testVariaveisReferenciadasExistemNosDoisIdiomasSemAspasCrusEDiferem(): void
    {
        $erros = [];
        $vistas = [];
        foreach (self::arquivos() as $rel) {
            $c = (string) file_get_contents(self::raiz() . '/' . $rel);
            if (strpos($c, 'c2fc-chave') === false) {
                continue;
            }
            $modulo = self::moduloDe($rel);
            $idiomaDoArquivo = preg_match('#/resources/(pt-br|en)/#', '/' . $rel, $li) ? $li[1] : null;
            foreach (self::analisar($c, $rel)['refs'] as $id) {
                $vistas["$modulo|$id|$rel"] = [$modulo, $id, $rel, $idiomaDoArquivo];
            }
        }
        $this->assertNotEmpty($vistas);
        foreach ($vistas as [$modulo, $id, $rel, $idiomaDoArquivo]) {
            $valores = [];
            foreach (['pt-br', 'en'] as $idioma) {
                $v = self::variaveis($modulo, $idioma);
                if (!isset($v[$id]) && $modulo !== '') {
                    // arquivo de módulo também pode usar variável global (resources/<idioma>/variables.json)
                    $v = self::variaveis('', $idioma);
                }
                if (!isset($v[$id]) || trim($v[$id]) === '') {
                    $erros[] = "$rel: variável $id ausente/vazia em $idioma (módulo " . ($modulo ?: 'global') . ')';
                    continue;
                }
                $valores[$idioma] = $v[$id];
                if (strpos($v[$id], '"') !== false) {
                    $erros[] = "$id/$idioma tem aspas duplas cruas; quebra o atributo HTML";
                }
                if (preg_match('/#[\w\-]+#|@\[\[|\]\]@/', $v[$id])) {
                    $erros[] = "$id/$idioma tem marcador cru (#...# ou @[[...]]@)";
                }
            }
            if (count($valores) === 2 && $valores['pt-br'] === $valores['en']) {
                $erros[] = "$id: texto igual em pt-br e en";
            }
        }
        $this->assertSame([], array_values(array_unique($erros)), implode("\n", array_unique($erros)));
    }

    public function testPlaceholdersNoAriaLabelSaoTrocadosPeloCodigoDoModulo(): void
    {
        $erros = [];
        foreach (self::arquivos() as $rel) {
            $c = (string) file_get_contents(self::raiz() . '/' . $rel);
            if (strpos($c, 'c2fc-chave') === false) {
                continue;
            }
            foreach (self::analisar($c, $rel)['placeholders'] as $nome) {
                $modulo = self::moduloDe($rel);
                $achou = false;
                foreach (glob(self::raiz() . "/modulos/$modulo/*.{php,js}", GLOB_BRACE) ?: [] as $codigo) {
                    if (strpos((string) file_get_contents($codigo), "#$nome#") !== false) {
                        $achou = true;
                    }
                }
                if (!$achou) {
                    $erros[] = "$rel: #$nome# no aria-label sem troca no código do módulo";
                }
            }
        }
        $this->assertSame([], $erros, implode("\n", $erros));
    }

    public function testSwitchesDoPtBrEEnTemMesmaQuantidadePorArquivo(): void
    {
        $contagens = [];
        foreach (self::arquivos() as $rel) {
            if (!preg_match('#^(.*)/resources/(pt-br|en)/(.*)$#', $rel, $m)) {
                continue;
            }
            $c = (string) file_get_contents(self::raiz() . '/' . $rel);
            if (strpos($c, 'c2fc-chave') === false) {
                continue;
            }
            $contagens[$m[1] . '|' . $m[3]][$m[2]] = self::analisar($c, $rel)['total'];
        }
        $this->assertNotEmpty($contagens);
        foreach ($contagens as $arq => $porIdioma) {
            $this->assertSame($porIdioma['pt-br'] ?? 0, $porIdioma['en'] ?? 0, "paridade pt-br/en quebrada: $arq");
        }
    }

    public function testGeradoresGenericosAceitamDicaDoChamador(): void
    {
        $php = (string) file_get_contents(self::raiz() . '/bibliotecas/controles.php');
        $this->assertStringContainsString("\$params['dica']", $php);
        $js = (string) file_get_contents(self::raiz() . '/assets/interface/controles.js');
        $this->assertStringContainsString('this.opcoes.dica', $js);
        $this->assertStringContainsString("setAttribute('data-c2f-dica'", $js);
    }

    /**
     * Placeholder `#x#` em aria-label/data-c2f-dica que aparece 2+ vezes no mesmo template precisa ser trocado em
     * TODAS as ocorrências pelo PHP do módulo (modelo_var_troca troca só a 1ª e deixa `#x#` cru na tela).
     */
    public function testPlaceholdersRepetidosEmAriaOuDicaSaoTrocadosComTrocaTudo(): void
    {
        $erros = [];
        foreach (self::arquivos() as $rel) {
            if (!preg_match('#^modulos/([^/]+)/resources/[^/]+/.*\.html$#', $rel, $mm)) {
                continue;
            }
            $html = (string) file_get_contents(self::raiz() . '/' . $rel);
            // só switches e os botões "selecionar/desmarcar todos" que acompanham as listas de switches
            preg_match_all('/<(label|div)\b[^>]*c2fc-chave[^>]*>.*?<\/\1>|<button\b[^>]*(?:selectAll|unselectAll)[^>]*>/s', $html, $trechos);
            $attrs = [1 => []];
            foreach ($trechos[0] as $trecho) {
                if (preg_match_all('/(?:aria-label|data-c2f-dica)="([^"]*#[\w\-]+#[^"]*)"/', $trecho, $a1)) {
                    $attrs[1] = array_merge($attrs[1], $a1[1]);
                }
            }
            if (!$attrs[1]) {
                continue;
            }
            $php = '';
            foreach (glob(self::raiz() . '/modulos/' . $mm[1] . '/*.php') ?: [] as $f) {
                $php .= (string) file_get_contents($f);
            }
            foreach ($attrs[1] as $valor) {
                preg_match_all('/#([\w\-]+)#/', $valor, $ph);
                foreach (array_unique($ph[1]) as $nome) {
                    if (substr_count($html, "#$nome#") < 2) {
                        continue;
                    }
                    $q = preg_quote($nome, '/');
                    $ok = preg_match('/(modelo_var_troca_tudo|str_replace|strtr)\([^;]*[\'"]#' . $q . '#[\'"]/', $php);
                    $so1a = preg_match('/modelo_var_troca\([^;]*[\'"]#' . $q . '#[\'"]/', $php);
                    if (!$ok || $so1a) {
                        $erros[] = "$rel: #$nome# aparece 2+ vezes e o PHP do módulo não usa modelo_var_troca_tudo em todas as trocas";
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($erros)), implode("\n", array_unique($erros)));
    }
}

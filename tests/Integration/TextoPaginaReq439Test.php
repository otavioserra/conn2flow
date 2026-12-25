<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-439: dado de registro sai como texto na página, no JavaScript dela, nos campos de seleção e na listagem clássica.
 *
 * `C2F_REQ439_RAIZ` aponta outra pasta `gestor`, para rodar o mesmo roteiro sobre outra versão do código.
 */
final class TextoPaginaReq439Test extends TestCase
{
    private const VARIAVEIS = [[null, 'saudacao', 'TROCADO'], ['interface', 'list-column-options', 'Opções']];
    private const NOME = 'Ana & "Bia" <b>x</b> @[[saudacao]]@ [1]';

    private static function raiz(): string
    {
        return (string)getenv('C2F_REQ439_RAIZ') ?: CONN2FLOW_GESTOR_ROOT;
    }

    /** @return array{r: array, log: string} */
    private function rodar(array $passos, array $pedido = []): array
    {
        $processo = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/TextoPaginaReq439.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, CONN2FLOW_ROOT);
        fwrite($pipes[0], json_encode($pedido + ['raiz' => self::raiz(), 'variaveis' => self::VARIAVEIS, 'gestor' => ['modulo-id' => 'piloto'], 'passos' => $passos], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $saida = (string)stream_get_contents($pipes[1]);
        $erros = (string)stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($processo), $saida . $erros);

        return json_decode($saida, true, 512, JSON_THROW_ON_ERROR);
    }

    /** O JavaScript da página recebe o mesmo valor que o módulo passou, seja qual for o texto. */
    public function testDadoDoJavascriptChegaIgual(): void
    {
        $js = [
            'nome' => self::NOME, 'fecha' => 'a</script><script>x()</script><!-- b', 'repetido' => '@@[[saudacao]]@ @[@[[saudacao]]@',
            'fronteira' => ['x@', '[[saudacao]]@', ['@' => '[[saudacao]]@']], 'aninhado' => [[1, 2], [[3]]], 'barra' => '\\@[[saudacao]]@ \\\\', 'acento' => 'ação — 😀',
            'chave @[[saudacao]]@' => true, 'vazio' => [], 'html' => '<p class="a">@[[saudacao]]@</p>',
        ];
        $pagina = $this->rodar([['pagina', ['html' => '<head><!-- pagina#js --></head><p>@[[saudacao]]@</p>', 'js' => $js]]])['r'][0];
        self::assertStringContainsString('<p>TROCADO</p>', $pagina, 'o marcador da página continua valendo');
        self::assertSame(1, preg_match('~<script>\s*var gestor = (.*?);\s*</script>~s', $pagina, $m));
        $lido = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($js, array_intersect_key($lido, $js));
        self::assertSame('piloto', $lido['moduloId']);
        self::assertStringNotContainsString('<', $m[1]);
    }

    /** Nome da conta: visitante e conta comum. */
    public function testNomeDaContaSaiComoTexto(): void
    {
        $passo = [['pagina', ['html' => '<!-- pagina#js --><b>@[[usuario#nome]]@</b><i>@[[saudacao]]@</i>']]];
        $visitante = $this->rodar($passo)['r'][0];
        self::assertStringContainsString('<b></b><i>TROCADO</i>', $visitante);
        $conta = $this->rodar($passo, ['usuario' => ['nome' => self::NOME, 'id' => 'ana', 'perfil_nome' => 'Comum', 'perfil_slug' => 'comum', 'id_usuarios' => 2]])['r'][0];
        self::assertSame(1, preg_match('~<b>(.*?)</b><i>TROCADO</i>~s', $conta, $m));
        self::assertSame(self::NOME, html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function tabelas(): array
    {
        return ['grupos' => [['id_grupos' => 1, 'id' => 'a-1', 'nome' => 'Aba', 'status' => 'A'], ['id_grupos' => 2, 'id' => 'b"[x]', 'nome' => self::NOME, 'status' => 'A']]];
    }

    /** Todas as formas do campo de seleção: mesmo rótulo, mesmo valor enviado e mesma opção marcada. */
    public function testCampoDeSelecaoMostraEEnviaOMesmoTexto(): void
    {
        $porId = ['nome' => 'grupos', 'campo' => 'nome', 'id' => true];
        $porNumero = ['nome' => 'grupos', 'campo' => 'nome', 'id_numerico' => 'id_grupos'];
        $dados = [['texto' => 'Aba', 'valor' => 'a-1'], ['texto' => self::NOME, 'valor' => 'b"[x]']];
        $formas = [
            'id' => ['tabela' => $porId + ['id_selecionado' => 'b"[x]']], 'numero' => ['tabela' => $porNumero + ['id_selecionado' => 2]],
            'dados' => ['dados' => $dados, 'valor_selecionado' => 'b"[x]'], 'antes' => ['dadosAntes' => $dados, 'valor_selecionado' => 'b"[x]'], 'depois' => ['dadosDepois' => $dados, 'valor_selecionado' => 'b"[x]'],
        ];
        $campos = [];
        foreach ($formas as $id => $forma) foreach (['', '-menu'] as $menu) $campos[] = ['tipo' => 'select', 'id' => $id . $menu, 'nome' => $id . $menu, 'placeholder' => 'Escolha'] + $forma + ($menu ? ['menu' => true] : []);
        $saida = $this->rodar([['campos', $campos]], ['tabelas' => self::tabelas(), 'gestor' => ['modulo-id' => 'piloto', 'modulo#piloto' => ['tabela' => ['id' => 'id', 'status' => 'status']]]]);
        self::assertSame('', $saida['log']);
        self::assertStringNotContainsString('@[[', $saida['r'][0]);

        $dom = new DOMDocument();
        self::assertTrue(@$dom->loadHTML('<?xml encoding="UTF-8"><body>' . $saida['r'][0] . '</body>'));
        $xp = new DOMXPath($dom);
        foreach (array_keys($formas) as $id) {
            $valor = $id === 'numero' ? '2' : 'b"[x]';
            foreach ([["//select[@id='{$id}']/option[@value!='']", 'value', 'selected'], ["//div[@id='{$id}-menu']//div[contains(@class,'item')]", 'data-value', 'class']] as [$onde, $atributo, $marca]) {
                $itens = $xp->query($onde);
                self::assertSame(2, $itens->length, $onde);
                $item = $itens->item(1);
                self::assertSame([$valor, self::NOME, 'Aba'], [$item->getAttribute($atributo), trim($item->textContent), trim($itens->item(0)->textContent)], $onde);
                self::assertStringContainsString('selected', $item->getAttribute($marca) . ($item->hasAttribute('selected') ? 'selected' : ''), $onde);
                self::assertStringNotContainsString('selected', $itens->item(0)->getAttribute($marca) . ($itens->item(0)->hasAttribute('selected') ? 'selected' : ''), $onde);
            }
        }
    }

    /** Rótulo que o módulo já entregou escapado não é escapado de novo. */
    public function testOpcaoProntaNaoEDuplicada(): void
    {
        $saida = $this->rodar([['campos', [['tipo' => 'select', 'id' => 'x', 'nome' => 'x', 'dados' => [['texto' => 'Ana &amp; Bia', 'valor' => '1']]]]]])['r'][0];
        self::assertStringContainsString('<option value="1">Ana &amp; Bia</option>', $saida);
    }

    /** Listagem clássica, no HTML da página e no AJAX: o dado é texto e o HTML declarado pelo módulo fica. */
    public function testListagemClassicaSeparaDadoDeHtmlDoModulo(): void
    {
        $linhas = [
            ['id_itens' => 1, 'id' => 'um', 'nome' => self::NOME, 'cru' => self::NOME, 'rotulo' => '1', 'dono' => 2, 'par' => 2, 'dupla' => 'a-1', 'vazio' => '', 'orfao' => '<a href="x">y', 'status' => 'A'],
            ['id_itens' => 2, 'id' => 'dois', 'nome' => 'Comum', 'cru' => 'João [2]', 'rotulo' => '<i>9</i>', 'dono' => 1, 'par' => 2, 'dupla' => 'a-1', 'vazio' => 'tem', 'orfao' => '1', 'status' => 'A'],
        ];
        $outra = ['id' => 'outraTabela', 'tabela' => ['nome' => 'grupos', 'campo_trocar' => 'nome', 'campo_referencia' => 'id_grupos', 'camposExtras' => ['id'], 'encapsular' => '<a href="x?id=#id#">#nome#</a>']];
        // Mesma tabela e mesmo valor da coluna anterior, com outra cápsula; e uma troca em duas tabelas com o valor repetido nas linhas.
        $par = ['tabela' => ['encapsular' => '<u>#nome#</u>'] + $outra['tabela']] + $outra;
        $dupla = ['id' => 'outraTabela', 'tabela' => ['nome' => 'grupos', 'campo_trocar' => 'id_grupos', 'campo_referencia' => 'id'], 'tabela2' => ['nome' => 'grupos', 'campo_trocar' => 'nome', 'campo_referencia' => 'id_grupos', 'encapsular' => '<s>#nome#</s>']];
        $colunas = [
            ['id' => 'nome', 'nome' => 'Nome', 'ordenar' => 'asc', 'formatar' => ['id' => 'encapsular', 'capsula' => '<div class="m">#v#</div>', 'variavel' => '#v#']], ['id' => 'cru', 'nome' => 'Cru'],
            ['id' => 'rotulo', 'nome' => 'Rótulo', 'formatar' => ['valor_substituir_por_rotulo' => [['valor' => '1', 'rotulo' => '<b class="s">Sim</b>']]]],
            ['id' => 'dono', 'nome' => 'Dono', 'formatar' => $outra], ['id' => 'par', 'nome' => 'Par', 'formatar' => $par], ['id' => 'dupla', 'nome' => 'Dupla', 'formatar' => $dupla], ['id' => 'orfao', 'nome' => 'Órfão', 'formatar' => $outra],
            ['id' => 'vazio', 'nome' => 'Vazio', 'formatar' => ['valor_senao_existe' => '<em>Nada</em>']],
        ];
        $config = ['banco' => ['nome' => 'itens', 'campos' => array_column($colunas, 'id'), 'id' => 'id', 'status' => 'status'], 'tabela' => ['colunas' => $colunas]];
        $saida = $this->rodar([['lista', $config], ['lista-ajax', ['draw' => '1', 'start' => '0', 'length' => '25']]], ['tabelas' => self::tabelas() + ['itens' => $linhas]]);

        $escapado = 'Ana &amp; &quot;Bia&quot; &lt;b&gt;x&lt;/b&gt; @&#91;&#91;saudacao]]@ &#91;1]';
        $esperado = [
            ['nome' => "<div class=\"m\">{$escapado}</div>", 'cru' => $escapado, 'rotulo' => '<b class="s">Sim</b>', 'dono' => '<a href="x?id=b&quot;&#91;x]">' . $escapado . '</a>', 'par' => "<u>{$escapado}</u>", 'dupla' => '<s>Aba</s>', 'orfao' => '&lt;a href=&quot;x&quot;&gt;y', 'vazio' => '<em>Nada</em>'],
            ['nome' => '<div class="m">Comum</div>', 'cru' => 'João &#91;2]', 'rotulo' => '&lt;i&gt;9&lt;/i&gt;', 'dono' => '<a href="x?id=a-1">Aba</a>', 'par' => "<u>{$escapado}</u>", 'dupla' => '<s>Aba</s>', 'orfao' => '<a href="x?id=a-1">Aba</a>', 'vazio' => 'tem'],
        ];
        foreach ($esperado as $i => $linha) foreach ($linha as $coluna => $html) {
            self::assertStringContainsString('<td>' . $html . '</td>', $saida['r'][0], "página: {$i} {$coluna}");
            self::assertSame($html, $saida['r'][1]['data'][$i][$coluna], "ajax: {$i} {$coluna}");
        }
    }

    public static function telas(): array
    {
        return ['área restrita' => ['Area-restrita', 'perfil_usuario_area_restrita', '_gestor-restrict-area'], 'validação de usuário' => ['validar-usuario', 'perfil_usuario_validar_usuario', '_gestor-validar-usuario']];
    }

    /** A query string volta no campo oculto como texto, e o redirecionamento recebe a mesma do pedido. */
    #[DataProvider('telas')]
    public function testQueryStringVaiEVoltaIgual(string $pagina, string $funcao, string $campo): void
    {
        $consultas = [
            'redirect=perfil-usuario/&aba=2&x=a%26b%20c%25', 'redirect=x/&nome=a%C3%A7%C3%A3o&cru=ação&lista[]=1&lista%5B%5D=2', 'redirect=x/&copy=1&lt=2&amp=3&amp;b=4&reg',
            'redirect=x/&t="><b>x</b>&s=\'', 'redirect=x/&m=@[[saudacao]]@&n=@[[pagina#titulo]]@', 'redirect=x/&s=%22%3E%40%5B%5Bsaudacao%5D%5D%40', '',
        ];
        $gestor = ['modulo-id' => 'perfil-usuario', 'usuario-token-id' => 'token'];
        foreach (['pt-br', 'en'] as $idioma) {
            $html = (string)file_get_contents(self::raiz() . "/modulos/perfil-usuario/resources/{$idioma}/pages/{$pagina}/{$pagina}.html");
            $telas = $this->rodar(array_map(static fn($q) => ['tela', [$funcao, $html, $q, []]], $consultas), ['gestor' => $gestor])['r'];
            $envio = static fn(string $q) => ['tela', [$funcao, '', '', ["{$campo}-querystring" => $q, $campo => '1', "{$campo}-atualizar" => '1', 'senha' => 's']]];
            $envios = [];
            foreach ($consultas as $i => $consulta) {
                $dom = new DOMDocument();
                self::assertTrue(@$dom->loadHTML('<?xml encoding="UTF-8"><body>' . $telas[$i] . '</body>'));
                $xp = new DOMXPath($dom);
                $oculto = $xp->query("//input[@name='{$campo}-querystring']")->item(0);
                self::assertSame($consulta, $oculto->getAttribute('value'), $idioma);
                self::assertSame(0, $xp->query('//b[text()="x"]')->length, $idioma);
                $envios[] = $envio($oculto->getAttribute('value'));
            }
            // O destino é o mesmo de quem recebesse a query string do pedido sem passar pela página.
            $destinos = $this->rodar([...$envios, ...array_map($envio, $consultas)], ['gestor' => $gestor])['r'];
            self::assertSame(array_slice($destinos, count($consultas)), array_slice($destinos, 0, count($consultas)), $idioma);
            self::assertStringContainsString($funcao === 'perfil_usuario_validar_usuario' ? 'aba=2&x=a%26b%20c%25' : '"perfil-usuario\/"', $destinos[0]);
        }
    }
}

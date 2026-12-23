<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-373: isolamento do CSS de tema (`aparencia_css_recusa`) e montagem pura do catálogo. */
final class Req373AparenciaCssTest extends TestCase
{
    private const H = 'html[data-c2f-appearance="ficticio:marca"]';

    /** @return iterable<string, array{string}> */
    public static function validos(): iterable
    {
        $h = self::H;
        yield 'vazio' => [''];
        $p = '.tema-ficticio--marca-';
        yield 'papéis, variável própria e color-scheme' => ["$h { --c2fc-fundo: #123; --tema-ficticio--marca-x: 1px; color-scheme: light; }"];
        yield 'papéis públicos opcionais (REQ-420)' => ["$h { --c2fc-acao: #fc3; --c2fc-acao-sobre: #111; --c2fc-lateral-foco: #fff; }"];
        yield 'token e regra privada' => ["$h { --c2fc-fundo: #123; } $h {$p}selo::after { content: \"} .x{\"; }"];
        yield 'lista toda no escopo' => ["$h {$p}a, $h {$p}b:is(.c, .d), :where($h) .e > {$p}e, :where([data-c2f-appearance='ficticio:marca']) :hover{$p}f, $h {$p}g:nth-child(2n + 1) { color: red }"];
        yield 'aspas simples e espaços' => ["html[ data-c2f-appearance = 'ficticio:marca' ] body > {$p}a{color:red}"];
        yield 'media e supports aninhados' => ["@media (min-width: 1px) { @supports (color: red) { $h {$p}a { color: red; } } $h {$p}b{color:red} }"];
        yield 'comentários com chaves' => ["/* .x { } */ $h /* , .y */ {$p}a { /* } .z { */ color: red; }"];
        yield 'escape em seletor' => ["$h .lg\\:flex {$p}a, $h .\\32 xl\\:grid {$p}b { display: flex }"];
        yield 'keyframes prefixado' => ["@keyframes tema-ficticio--marca-pulsa { from, 50.5% { opacity: 0 } to { opacity: 1 } }"];
        yield 'fonte prefixada e embutida' => ["@font-face { font-family: \"tema-ficticio--marca-titulo\"; src: url(data:font/woff2;base64,AAAA/+=) format(\"woff2\") }"];
        yield 'imagem embutida' => ["$h {$p}a { background: url(\"data:image/svg+xml,%3Csvg/%3E\"), url(#mascara), linear-gradient(1deg, red, blue) }"];
    }

    #[DataProvider('validos')]
    public function testAceitaCssNoEscopoDoTema(string $css): void
    {
        self::assertNull(aparencia_css_recusa($css, 'ficticio:marca'));
    }

    /** @return iterable<string, array{string}> */
    public static function invasivos(): iterable
    {
        $h = self::H;
        yield 'regra global' => ['.c2fc-botao { display: none }'];
        yield 'root' => [':root { --c2fc-fundo: red }'];
        yield 'depois de regra válida' => ["$h .a { color: red } body { color: red }"];
        yield 'um seletor da lista fora' => ["$h .a, .b { color: red }"];
        yield 'seletor vazio na lista' => ["$h .a, { color: red }"];
        yield 'escopo de outro tema' => ['html[data-c2f-appearance="classic"] .a { color: red }'];
        yield 'escopo só como descendente' => [".a $h { color: red }"];
        yield 'atributo sem valor' => ['html[data-c2f-appearance] .a { color: red }'];
        yield 'where com outro seletor' => [":where($h, .b) { color: red }"];
        yield 'dentro de media' => ["@media print { .a { color: red } }"];
        yield 'dentro de supports aninhado' => ["@supports (x: y) { @media all { $h .a{color:red} .b{color:red} } }"];
        yield 'import' => ['@import "x.css";'];
        yield 'import depois de comentário' => ["/* a */@import url(data:image/png,x);"];
        yield 'layer reordena o Core' => ['@layer utilities, base;'];
        yield 'layer com bloco' => ["@layer x { $h .a { color: red } }"];
        yield 'property' => ['@property --c2fc-fundo { syntax: "*"; inherits: false }'];
        yield 'url externa' => ["$h { background: url(https://exemplo.test/a.png) }"];
        yield 'url externa com aspas' => ["$h { background: url( 'https://exemplo.test/a.png' ) }"];
        yield 'url relativa ao protocolo' => ["$h { background: url(//exemplo.test/a.png) }"];
        yield 'caminho relativo' => ["$h { background: url(../../global/admin.css) }"];
        yield 'image-set' => ["$h { background: image-set(\"https://exemplo.test/a.png\" 1x) }"];
        yield 'expression' => ["$h { width: expression(alert(1)) }"];
        yield 'behavior' => ["$h { behavior: url(#x) }"];
        yield 'fecha style' => ["$h { --x: \"</STYLE><script>\" }"];
        yield 'fecha style em comentário' => ["/* </style> */ $h { color: red }"];
        yield 'variável do Gestor' => ["$h { --x: \"@[[usuario#token]]@\" }"];
        yield 'keyframes global' => ['@keyframes spin { to { opacity: 1 } }'];
        yield 'keyframes com regra por dentro' => ['@keyframes tema-ficticio--marca-x { .a { color: red } }'];
        yield 'fonte global' => ['@font-face { font-family: Lato; src: local("Arial") }'];
        yield 'aninhamento escapa com not' => ["$h { :not(&) { color: red } }"];
        yield 'media dentro da regra' => ["$h { @media print { color: red } }"];
        yield 'bloco sem fechar' => ["$h { color: red"];
        yield 'fechamento a mais' => ["$h { color: red } } .a { color: red }"];
        yield 'comentário sem fechar' => ["$h { color: red } /* "];
        yield 'string sem fechar' => ["$h { content: \"abc\n } .a { color: red } \" }"];
        yield 'parêntese esconde bloco' => ["$h { width: calc( } .a { color: red } ) }"];
        yield 'texto solto' => ["$h .a { color: red } lixo"];
        yield 'escape monta url' => ["$h { background: \\75rl(https://exemplo.test) }"];
        yield 'escape monta at-rule' => ['@\\69mport "x";'];
        // Pares em que uma leitura ingênua e a do navegador divergem sobre onde a regra termina.
        yield 'abre comentário dentro de url' => ["$h { background: url(data:image/png,/*) } .a { color: red } /**/ }"];
        yield 'aspas dentro de url' => ["$h { background: url(data:image/png,a\") } .a { color: red } \" }"];
        yield 'comentário entre url e parêntese' => ["$h { background: url/**/(data:image/png,/*) } $h { content: \"*/) } .a { color: red } /*\" }"];
        yield 'url escapada no seletor' => ["$h \\url(a\") { } .a { color: red } \" ) { color: red }"];
        yield 'url hexadecimal no seletor' => ["$h \\75 rl(a\") { } .a { color: red } \" ) { color: red }"];
        yield 'byte nulo' => ["$h { color: red }\0"];
        yield 'utf-8 inválido' => ["$h { color: red }\xff"];
    }

    #[DataProvider('invasivos')]
    public function testRecusaCssInvasivo(string $css): void
    {
        self::assertNotNull(aparencia_css_recusa($css, 'ficticio:marca'));
    }

    private static function motivo(string $css, string $id = 'ficticio:marca'): ?string
    {
        // `:s` = escopo do tema, `:p` = prefixo das classes dele.
        return aparencia_css_recusa(strtr($css, [':s' => 'html[data-c2f-appearance="' . $id . '"]', ':p' => aparencia_prefixo($id)]), $id);
    }

    public function testContratoDeTemaDeProjeto(): void
    {
        foreach ([
            // Regra só de escopo: papéis públicos, variáveis próprias e color-scheme.
            'papel' => [':s { --c2fc-pg-tx: red }', ':s { --C2FC-PG-tx: red }', ':s { --c2fc-acao-painel: red }', ':s { --c2fc-acao-painel-escuro: red }',
                ':s { --color-slate-900: red }', ':s { --tema-outro-x: red }', ':s { display: none }', ':s { font-size: 40px }', ':where(:s) { opacity: 0 }',
                ':s, :s .:pa { display: none }', '@media print { :s { display: none } }'],
            // Qualquer outra: classe própria no elemento-alvo.
            'alvo' => [':s body { display: none }', ':s .c2fc-botao { color: red }', ':s:hover { color: red }', ':s [data-admin-sidebar] { color: red }',
                ':s .:pa .c2fc-botao { color: red }', ':s .:pa > div { color: red }', ':s .:pa ::before { color: red }', ':s .c2fc-botao:not(.:pa) { color: red }',
                ':s .c2fc-botao:not(.x):is(.:pa) { color: red }', ':s div:has(.:pa) { color: red }', ':s div:where(:not(.:pa)) { color: red }',
                ':s [class=".:pa"] { color: red }', ':s .c2fc-x\\.:pa { color: red }', ':s .ficticio-marca-a { color: red }', ':s .:p { color: red }',
                ':s .:pa, :s .c2fc-botao { color: red }'],
            'universal' => [':s * { color: red }', ':s .:pa > * { color: red }', ':s :is(*, .:pa) { color: red }'],
            'important' => [':s .:pa { color: red !important }', ':s { --c2fc-fundo: red ! important; }', '@keyframes :px { to { color: red !important } }'],
        ] as $motivo => $casos) {
            foreach ($casos as $css) self::assertSame($motivo, self::motivo($css), $css);
        }
        self::assertStringContainsString('.tema-ficticio--marca-*', aparencia_css_recusa_texto('alvo', 'ficticio:marca'));
    }

    public function testTemasFicticiosDoAceiteCumpremOContrato(): void
    {
        foreach (['marca', 'marca-negativa'] as $id) {
            foreach (['', '.pt-br'] as $variacao) {
                $css = (string)file_get_contents(CONN2FLOW_ROOT . "/tests/Fixtures/req373/$id$variacao.css");
                self::assertNotSame('', $css);
                self::assertNull(aparencia_css_recusa($css, 'ficticio:' . $id), $id . $variacao);
            }
        }
    }

    public function testPrefixoNaoColideEntreProjetos(): void
    {
        self::assertSame('tema-classic-', aparencia_prefixo('classic'));
        self::assertSame('tema-a-b--c-', aparencia_prefixo('a-b:c'));
        self::assertSame('tema-a--b-c-', aparencia_prefixo('a:b-c'));
        // O separador não cabe em `owner` nem em `id`.
        foreach (['a--b', '-a', 'a-'] as $invalido) self::assertFalse(aparencia_identificador_valido($invalido), $invalido);
        $css = 'html[data-c2f-appearance="a:b-c"] .%s-x { color: red }';
        self::assertNull(aparencia_css_recusa(sprintf($css, 'tema-a--b-c'), 'a:b-c'));
        self::assertSame('alvo', aparencia_css_recusa(sprintf($css, 'tema-a-b--c'), 'a:b-c'));
        self::assertSame('alvo', aparencia_css_recusa(sprintf($css, 'tema-a-b-c'), 'a:b-c'));
    }

    public function testTemaDoCoreSoPerdeImportantEUniversal(): void
    {
        self::assertNull(self::motivo(':s { --c2fc-fundo: red } :s [data-admin-sidebar] > :first-child { color: red } :s ::placeholder { opacity: 1 }', 'classic'));
        self::assertSame('universal', self::motivo(':s * { color: red }', 'classic'));
        self::assertSame('universal', self::motivo(':s main > *:hover { color: red }', 'classic'));
        self::assertSame('important', self::motivo(':s main { color: red !important }', 'classic'));
        self::assertNull(self::motivo(':s [href*="x"] { color: red }', 'classic'), 'operador de atributo não é seletor universal');
    }

    public function testTodoMotivoTemExplicacao(): void
    {
        preg_match_all("/return '([a-z-]+)';/", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/aparencias.php'), $m);
        self::assertGreaterThan(20, count($m[1]));
        foreach (array_diff(array_unique($m[1]), ['original']) as $motivo) self::assertNotSame($motivo, aparencia_css_recusa_texto($motivo, 'a:b'), $motivo);
    }

    // ---------------------------------------------------------------- higienizador da página

    public function testCssAprovadoNaoMudaNoHigienizador(): void
    {
        $revisao = ":s .:pa { content: '/*' \"*/'} body { display: none } :s .:pb { --x: '\"; }";
        self::assertSame('comentario', self::motivo($revisao));
        self::assertSame('comentario', self::motivo(':s .:pa { content: "*/" }'));
        self::assertSame('comentario', self::motivo(':s .:pa { background: url("data:image/png,/*") }'));
        self::assertSame('comentario', self::motivo(':s .:pa { width: calc(1px //**/* 2) }'), 'tirar o comentário formaria outro');
        foreach (['content:"<script>"', 'content:"<pre>"', 'content:"<"', '/* a < b */ color: red'] as $d) self::assertSame('marcacao', self::motivo(":s .:pa { $d }"), $d);
        self::assertSame('string', self::motivo(":s .:pa { content: \"a\\\n   b\" }"));
        self::assertSame('escape', self::motivo(":s .\\32 \n.:pa { color: red }"));

        $css = "/* a */\r\n\r\n:s {\r\n\t--c2fc-fundo: #123; /* b */\r\n}\r\n  :s /* c */ .:pa,\n\n  :s .:pb { content: \"  x // y \"; }\n/* fim */";
        $casos = ['ficticio:marca' => strtr($css, [':s' => self::H, ':p' => 'tema-ficticio--marca-'])];
        foreach (['original', 'classic', 'light', 'dark'] as $id) $casos[$id] = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css");
        foreach ($casos as $id => $css) {
            self::assertNull(aparencia_css_recusa($css, $id, $limpo), $id);
            self::assertStringNotContainsString('/*', $limpo);
            self::assertNull(aparencia_css_recusa($limpo, $id, $outra), 'o CSS emitido também passa');
            self::assertSame($limpo, $outra);
            // Espaço à parte, é o mesmo CSS sem os comentários.
            self::assertSame(preg_replace('/\s+/', '', preg_replace('~/\*.*?\*/~s', '', $css)), preg_replace('/\s+/', '', $limpo), $id);
            $pagina = "<html>\n<head>\n<style data-c2f-css-role=\"appearance\">\n$limpo\n</style>\n</head>\n<body>\n</body>\n</html>";
            self::assertSame($pagina, gestor_html_higienizar($pagina), $id);
            // Passo anterior a ele em gestor_pagina_ultimas_operacoes().
            self::assertSame($pagina, preg_replace("/(^[\r\n]*|[\r\n]+)[\s\t]*[\r\n]+/", "\n", $pagina), $id);
        }
    }

    private static function linha(string $origem, string $owner, string $id, array $extra = []): array
    {
        $publico = aparencia_id_publico($owner, $id);
        $var = aparencia_prefixo($publico) . 'x';
        return $extra + ['origem' => $origem, 'owner' => $owner, 'id' => $id, 'name' => ucfirst($id), 'contexts' => $origem === 'base' ? 'admin' : null,
            'status' => 'A', 'project' => null, 'css' => "html[data-c2f-appearance=\"$publico\"] { --$var: $origem }"];
    }

    /** @param list<array<string,mixed>> $linhas @return list<string> */
    private static function ids(array $linhas, ?array &$recusados = null): array
    {
        return array_keys(aparencia_catalogo_montar(array_merge([self::linha('base', 'core', 'original', ['css' => null])], $linhas), $recusados));
    }

    public function testUmTrechoInvasivoRecusaOTemaInteiroESoEle(): void
    {
        $ids = self::ids([self::linha('base', 'core', 'classic'), self::linha('base', 'ficticio', 'marca'),
            self::linha('idioma', 'ficticio', 'marca', ['css' => 'body{color:red}'])], $recusados);
        self::assertSame(['original', 'classic'], $ids);
        self::assertSame(['ficticio:marca' => 'escopo'], $recusados);
    }

    public function testDonosDiferentesNuncaSeJuntam(): void
    {
        $temas = aparencia_catalogo_montar([self::linha('base', 'core', 'original'), self::linha('base', 'core', 'classic'),
            self::linha('idioma', 'ficticio', 'classic', ['name' => 'Outro'])]);
        self::assertSame(['original', 'classic', 'ficticio:classic'], array_keys($temas));
        self::assertSame('Classic', $temas['classic']['nome']);
        self::assertStringNotContainsString('idioma', $temas['classic']['css']);
        self::assertStringNotContainsString('base', $temas['ficticio:classic']['css']);
    }

    public function testBaseInativaTomadaOuDeOutroContextoNaoVoltaPelaVariacao(): void
    {
        foreach ([['status' => 'I'], ['project' => 'site-ficticio'], ['contexts' => 'publico'], ['contexts' => '']] as $extra) {
            self::assertSame(['original'], self::ids([self::linha('base', 'core', 'classic', $extra), self::linha('idioma', 'core', 'classic')]), json_encode($extra));
        }
        // Só a parcela tomada: a base do Core continua valendo, sem ela.
        self::assertSame(['original', 'classic'], self::ids([self::linha('base', 'core', 'classic'),
            self::linha('idioma', 'core', 'classic', ['project' => 'site-ficticio', 'css' => 'body{}'])]));
    }

    public function testExclusivoDeIdiomaPrecisaEstarCompletoEIdentificadorSerSimples(): void
    {
        self::assertSame(['original', 'ficticio:natal'], self::ids([self::linha('idioma', 'ficticio', 'natal')]));
        self::assertSame(['original'], self::ids([self::linha('idioma', 'ficticio', 'natal', ['name' => null])]));
        self::assertSame(['original'], self::ids([self::linha('idioma', 'ficticio', 'natal', ['css' => ' '])]));
        self::assertSame(['original', str_repeat('a', 64) . ':marca'], self::ids([self::linha('base', str_repeat('a', 64), 'marca')]));
        self::assertSame(['original'], self::ids([self::linha('base', str_repeat('a', 65), 'marca')]), 'owner maior que a coluna');
        foreach (['Marca', 'a:b', 'a"b', '-a', ''] as $id) self::assertSame(['original'], self::ids([self::linha('base', 'ficticio', $id)]), $id);
    }

    public function testSemOriginalNaoHaCatalogo(): void
    {
        self::assertSame([], aparencia_catalogo_montar([self::linha('base', 'core', 'classic')]));
    }

    public function testParentesesEmMassaNaoTravamAPagina(): void
    {
        $css = 'html[data-c2f-appearance="ficticio:marca"] .a { width: ' . str_repeat('calc(', 50000) . ' }';
        $inicio = microtime(true);
        self::assertNotNull(aparencia_css_recusa($css, 'ficticio:marca'));
        // Antes o custo era quadrático e este caso levava segundos.
        self::assertLessThan(2.0, microtime(true) - $inicio);
    }

    public function testNomeDeFuncaoLongoOuEscapadoNaoEscondeUrl(): void
    {
        $h = 'html[data-c2f-appearance="ficticio:marca"]';
        foreach ([str_repeat('a', 80) . ' url(https://exemplo.test/x)', str_repeat(' ', 80) . 'url(https://exemplo.test/x)', str_repeat('(', 80) . 'url(https://exemplo.test/x)' . str_repeat(')', 80)] as $valor) {
            self::assertNotNull(aparencia_css_recusa("$h .a { background: $valor }", 'ficticio:marca'));
        }
    }
}

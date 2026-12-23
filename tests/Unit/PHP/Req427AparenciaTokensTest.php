<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-427: cores, fontes, limite de tamanho e herança da base (funções puras). */
final class Req427AparenciaTokensTest extends TestCase
{
    private const ID = 'meu-projeto:noite';
    private const H = 'html[data-c2f-appearance="meu-projeto:noite"]';

    private ?string $assets = null;

    /** Outros testes deixam `assets-path` apontando para pastas temporárias. */
    protected function setUp(): void
    {
        $this->assets = $GLOBALS['_GESTOR']['assets-path'] ?? null;
        $GLOBALS['_GESTOR']['assets-path'] = CONN2FLOW_GESTOR_ROOT . '/assets/';
    }

    protected function tearDown(): void
    {
        if ($this->assets === null) unset($GLOBALS['_GESTOR']['assets-path']);
        else $GLOBALS['_GESTOR']['assets-path'] = $this->assets;
    }

    private static function core(string $id): string
    {
        return (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css");
    }

    private static function limpo(string $css, string $id): string
    {
        self::assertNull(aparencia_css_recusa($css, $id, $limpo), $id);
        return $limpo;
    }

    /** CSS de um tema de projeto que declara a base. */
    private static function projeto(string $owner = 'meu-projeto', string $id = 'noite', string $base = 'dark', string $esquema = 'dark'): string
    {
        $css = "html[data-c2f-appearance=\"$owner:$id\"] {\n    color-scheme: $esquema;\n    --tema-$owner--$id-base: $base;\n    --c2fc-fundo: #000;\n}\n";
        return self::limpo($css, "$owner:$id");
    }

    private static function tema(string $css): array
    {
        return ['id' => 'x', 'nome' => 'x', 'css' => $css];
    }

    // ---------------------------------------------------------------- cores

    public function testPapeisPadraoSaoAsCoresDoOriginalEmValorConcreto(): void
    {
        $padroes = aparencia_papeis_padrao();
        self::assertSame(array_values(aparencia_miniatura_papeis()), array_keys($padroes));
        foreach ($padroes as $papel => $cor) self::assertTrue(aparencia_cor_simples($cor), "$papel: $cor");
        self::assertSame(['#0f172b', '#0284c7'], [$padroes['--c2fc-lateral'], $padroes['--c2fc-acao']], 'slate-900 do Tailwind v4, de oklch para hex');
        foreach (['#12', 'red', '#fff; color: red', '#fff }', 'url(#x)', 'var(--x)', 'rgb(300, 0, 0)', 'rgba(0, 0, 0, 2)', "#fff\n", '</style>'] as $ruim) self::assertFalse(aparencia_cor_simples($ruim), $ruim);
    }

    public function testCoresConcretas(): void
    {
        foreach (['#FC3' => '#FC3', 'rgb(1, 2, 3)' => 'rgb(1, 2, 3)', 'rgb(15 23 42 / 18%)' => 'rgba(15, 23, 42, 0.18)', 'rgb(1 2 3)' => '#010203',
            'var(--color-x, oklch(58.8% .158 241.966))' => '#0084d1', 'var(--a)' => '#123456'] as $valor => $cor) {
            self::assertSame($cor, aparencia_cor_concreta($valor, ['--a' => 'var(--b)', '--b' => '#123456']), $valor);
        }
        foreach (['', 'red', 'transparent', 'var(--ciclo)', 'var(--falta)', 'color-mix(in srgb, red, blue)', 'calc(1px)'] as $valor) {
            self::assertNull(aparencia_cor_concreta($valor, ['--ciclo' => 'var(--ciclo)']), $valor);
        }
    }

    // ---------------------------------------------------------------- base herdada

    public function testBaseDeclarada(): void
    {
        self::assertSame('dark', aparencia_css_base(self::projeto(), self::ID));
        self::assertSame('original', aparencia_css_base(self::H . ' { --tema-meu-projeto--noite-base: neon; }', self::ID));
        self::assertNull(aparencia_css_base(self::H . ' { --c2fc-fundo: #000; }', self::ID), 'tema anterior à REQ-427 não herda nada');
        // Só a declaração conta: citada numa string, noutra variável, só na impressão ou numa classe do tema, não.
        $h = self::H; $v = '--tema-meu-projeto--noite-base';
        foreach (["$h { --tema-meu-projeto--noite-x: \"$v: dark\"; }", "$h { $v-2: dark; }", "$h { --c2fc-tx: var($v); }", "@media print { $h { $v: dark; } }", "$h .tema-meu-projeto--noite-a { $v: dark; }"] as $css) {
            self::assertNull(aparencia_css_base(self::limpo($css, self::ID), self::ID), $css);
        }
        self::assertSame('light', aparencia_css_base(self::limpo("$h { --tema-meu-projeto--noite-x: \"$v: dark\"; $v: dark; $v: light }", self::ID), self::ID));
        self::assertNull(aparencia_css_base('html[data-c2f-appearance="dark"] { --tema-dark-base: dark; }', 'dark'));
    }

    public function testSemTemaQueDeclareBaseAFolhaNaoMuda(): void
    {
        $temas = [];
        foreach (aparencia_bases() as $id) $temas[$id] = self::tema(self::limpo(self::core($id), $id));
        $temas['a:b'] = self::tema('html[data-c2f-appearance="a:b"] { color-scheme: dark; }');
        self::assertSame(array_column($temas, 'css'), aparencia_folha_montar($temas));
    }

    public function testEscuroEstendidoCobreListaMediaEVariaveisSemLevarOsTokens(): void
    {
        $limpo = self::limpo(self::core('dark'), 'dark');
        $css = aparencia_css_estender($limpo, 'dark', [self::ID, 'a:b']);
        $is = 'html:is([data-c2f-appearance="dark"], [data-c2f-appearance="' . self::ID . '"], [data-c2f-appearance="a:b"])';

        // Os tokens e o esquema continuam numa regra só do Escuro; as variáveis próprias dele valem para todos.
        $so = 'html[data-c2f-appearance="dark"]';
        self::assertSame(1, substr_count($css, $so), 'só a regra dos tokens fica exclusiva');
        preg_match('/' . preg_quote($so) . ' \{([^}]*)\}\n' . preg_quote($is) . ' \{([^}]*)\}/', $css, $m);
        self::assertStringContainsString('color-scheme: dark;', $m[1]);
        self::assertStringContainsString('--c2fc-fundo: #0b1120;', $m[1]);
        self::assertStringNotContainsString('--tema-dark-', $m[1]);
        self::assertStringContainsString('--tema-dark-erro: #fca5a5;', $m[2]);
        self::assertDoesNotMatchRegularExpression('/--c2fc-|color-scheme/', $m[2]);
        // Um seletor estendido para cada seletor da folha, inclusive os de listas e os de dentro de @media.
        self::assertSame(substr_count($limpo, $so) - 1 + 1, substr_count($css, $is));
        self::assertMatchesRegularExpression('/@media \(max-width: 1023\.98px\) \{\s*' . preg_quote($is, '/') . ' \[data-admin-sidebar\]/', $css);
        self::assertStringContainsString("$is .c2fc-chave input:checked + .c2fc-chave-trilho::after,\n$is [aria-checked=\"true\"] .dashboard-edit-thumb,\n$is input:checked", $css);
        // Impressão: a regra inteira, porque lá o tema escuro não aplica os próprios tokens.
        self::assertMatchesRegularExpression('/@media print \{\s*' . preg_quote($is, '/') . ' \{ --c2fc-acao: #0369a1;/', $css);
        // Fora o seletor, nenhuma declaração some nem se repete.
        $declaracoes = static function (string $css): array {
            preg_match_all('/[{;]\s*([\w-]+\s*:[^;{}]+)(?=[;}])/', $css, $m);
            $d = array_map('trim', $m[1]);
            sort($d);
            return $d;
        };
        self::assertSame($declaracoes($limpo), $declaracoes($css));
        self::assertSame(substr_count($css, '{'), substr_count($css, '}'));
    }

    public function testFolhaPoeOTemaDepoisDaBaseEEscuroSoNaTela(): void
    {
        $temas = [];
        foreach (aparencia_bases() as $id) $temas[$id] = self::tema(self::limpo(self::core($id), $id));
        $antes = array_column($temas, 'css');
        $temas[self::ID] = self::tema(self::projeto());
        $temas['a:clara'] = self::tema(self::projeto('a', 'clara', 'classic', 'light'));
        $folha = implode("\n", aparencia_folha_montar($temas));

        $tokens = strpos($folha, '--tema-meu-projeto--noite-base');
        self::assertGreaterThan(strrpos($folha, 'html:is([data-c2f-appearance="dark"]'), $tokens, 'vence a base por vir depois');
        self::assertStringContainsString("@media screen {\nhtml[data-c2f-appearance=\"" . self::ID . "\"] {", $folha);
        self::assertStringNotContainsString("@media screen {\nhtml[data-c2f-appearance=\"a:clara\"] {", $folha);
        self::assertStringContainsString('html:is([data-c2f-appearance="classic"], [data-c2f-appearance="a:clara"]) .c2fc-botao-sucesso', $folha);
        self::assertStringContainsString($antes[2], $folha, 'o Claro, sem herdeiros, sai como estava');
        // Folha clara do conteúdo do autor: no controles.css ela é da camada base e cita o Escuro pelo nome.
        self::assertMatchesRegularExpression('/@layer base \{\s*@media screen \{\s*html\[data-c2f-appearance="' . self::ID . '"\] \[data-c2f-area-tema="nao"\]/', $folha);
        $estilo = "<style>\n$folha\n</style>";
        self::assertSame($estilo, gestor_html_higienizar($estilo));
        // As regras não se repetem por tema: cada herdeiro a mais custa só o próprio seletor.
        $temas['a:outra'] = self::tema(str_replace(['meu-projeto:noite', 'meu-projeto--noite'], ['a:outra', 'a--outra'], $temas[self::ID]['css']));
        self::assertLessThan(strlen($antes[3]) / 2, strlen(implode("\n", aparencia_folha_montar($temas))) - strlen($folha));
    }

    public function testVariaveisDoTemaVemDasRegrasDeEscopoNaTela(): void
    {
        $h = self::H;
        $css = self::limpo("$h { --c2fc-fundo: #111; --tema-meu-projeto--noite-X: \"a;b}\"; color-scheme: dark } @media screen { $h { --c2fc-fundo: #222 } }"
            . " @media print { $h { --c2fc-fundo: #333 } } $h .tema-meu-projeto--noite-a { --c2fc-tx: #444 }", self::ID);
        self::assertSame(['--c2fc-fundo' => '#222', '--tema-meu-projeto--noite-X' => '"a;b}"'], aparencia_css_tokens($css, self::ID));
    }

    /** `:where()` tem especificidade zero: não vence a regra normal, venha antes ou depois. */
    public function testWhereSoPreencheVariavelQueARegraNormalNaoDefine(): void
    {
        $h = self::H; $w = ":where($h)";
        foreach ([
            "$h { --c2fc-fundo: #111 } $w { --c2fc-fundo: #222; --c2fc-tx: #333 }",
            "$w { --c2fc-fundo: #222; --c2fc-tx: #333 } $h { --c2fc-fundo: #111 }",
            "$h { --c2fc-fundo: #111 } @media screen { $w { --c2fc-fundo: #222; --c2fc-tx: #333 } }",
            "@media screen { $h { --c2fc-fundo: #111 } } $w { --c2fc-tx: #999 } $w { --c2fc-fundo: #222; --c2fc-tx: #333 }",
        ] as $css) {
            $tokens = aparencia_css_tokens(self::limpo($css, self::ID), self::ID);
            ksort($tokens);
            self::assertSame(['--c2fc-fundo' => '#111', '--c2fc-tx' => '#333'], $tokens, $css);
        }
        // Lista com um seletor normal tem a especificidade dele.
        self::assertSame(['--c2fc-fundo' => '#222'], aparencia_css_tokens(self::limpo("$h { --c2fc-fundo: #111 } $w, $h { --c2fc-fundo: #222 }", self::ID), self::ID));
    }

    // ---------------------------------------------------------------- limite de tamanho

    public function testTemaAcimaDe150KbERecusadoComMotivoLegivel(): void
    {
        foreach (aparencia_bases() as $id) self::assertLessThan(APARENCIA_CSS_LIMITE / 4, strlen(self::core($id)), "$id cabe com folga");

        $base = '@font-face { font-family: tema-meu-projeto--noite-f; src: url(data:font/woff2;base64,AAAA) } ' . self::H . ' { --c2fc-fundo: #000 }';
        $noLimite = str_replace('base64,', 'base64,' . str_repeat('A', APARENCIA_CSS_LIMITE - strlen($base)), $base);
        self::assertSame(153600, strlen($noLimite));
        self::assertNull(aparencia_css_recusa($noLimite, self::ID));
        self::assertSame('tamanho', aparencia_css_recusa($noLimite . ' ', self::ID, $limpo));
        self::assertNull($limpo);
        self::assertSame('o CSS passa do limite de 150 KB por tema', aparencia_css_recusa_texto('tamanho', self::ID));

        // No catálogo contam juntas a base e a parcela do idioma: cada uma cabe, a soma não.
        $linha = fn (string $origem, string $owner, string $id, string $css): array => ['origem' => $origem, 'owner' => $owner, 'id' => $id, 'name' => $id, 'contexts' => 'admin', 'status' => 'A', 'project' => null, 'css' => $css];
        $linhas = [$linha('base', 'core', 'original', ''), $linha('base', 'meu-projeto', 'noite', $noLimite), $linha('base', 'a', 'clara', self::projeto('a', 'clara'))];
        self::assertSame(['original', 'a:clara', self::ID], array_keys(aparencia_catalogo_montar($linhas, $recusados)));
        self::assertSame([], $recusados);
        $linhas[] = $linha('idioma', 'meu-projeto', 'noite', self::H . ' { --c2fc-fundo: #111 }');
        self::assertSame(['original', 'a:clara'], array_keys(aparencia_catalogo_montar($linhas, $recusados)), 'só o tema grande sai');
        self::assertSame([self::ID => 'tamanho'], $recusados);
    }

    // ---------------------------------------------------------------- fontes

    /** A casca lê um papel que nenhum tema do Core define: a lista de sempre continua valendo, seja qual for a fonte do Tailwind. */
    public function testFonteDoPainelTemReservaIgualAListaDeSempre(): void
    {
        $lista = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
        foreach (['pt-br', 'en'] as $idioma) {
            $css = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.css");
            self::assertStringContainsString("body:has(> #c2f-admin-shell), #c2f-admin-shell { font-family: var(--c2fc-fonte-painel, $lista); }", $css, $idioma);
            self::assertStringContainsString('[data-admin-sidebar] [data-menu-item] { font-family: inherit;', $css);
        }
        $core = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/assets/interface/controles.css') . implode('', array_map(self::core(...), aparencia_bases()));
        self::assertDoesNotMatchRegularExpression('/--c2fc-fonte-painel\s*:/', $core);
        self::assertNull(aparencia_css_recusa(self::H . ' { --c2fc-fonte-painel: "Inter", sans-serif; }', self::ID));

        // Em iframe não há casca: o <body> recebe a fonte só nos temas que a definem.
        $temas = ['original' => self::tema(''), 'dark' => self::tema(self::core('dark'))];
        self::assertSame(aparencia_iframe_css(), aparencia_iframe_css($temas));
        self::assertStringNotContainsString('font-family', aparencia_iframe_css());
        self::assertStringContainsString(':where(:root[data-c2f-appearance="a:b"] > body) { font-family: var(--c2fc-fonte-painel); }',
            aparencia_iframe_css($temas + ['a:b' => self::tema('html[data-c2f-appearance="a:b"] { --c2fc-fonte-painel: Inter; }')]));
    }

    /** Com a barra do site a casca não é filha direta do <body>: a regra que o alcança só existe em tema que define a fonte. */
    public function testFonteDoBodyComABarraDoSiteSoEmTemaQueADefine(): void
    {
        $core = [];
        foreach (aparencia_bases() as $id) $core[$id] = self::tema(self::limpo(self::core($id), $id));
        self::assertSame(array_values(array_filter(array_column($core, 'css'), 'strlen')), aparencia_folha_montar($core), 'os temas do Core saem como estão');

        $regra = static fn (string $id): string => "html[data-c2f-appearance=\"$id\"] > body:has(#c2f-admin-shell) { font-family: var(--c2fc-fonte-painel); }";
        $fonte = static fn (string $css): string => str_replace('--c2fc-fundo: #000;', '--c2fc-fundo: #000; --c2fc-fonte-painel: Inter, serif;', $css);
        $folha = implode("\n", aparencia_folha_montar($core + [
            self::ID => self::tema($fonte(self::projeto())),
            'a:clara' => self::tema($fonte(self::projeto('a', 'clara', 'classic', 'light'))),
            'a:livre' => self::tema('html[data-c2f-appearance="a:livre"] { --c2fc-fonte-painel: Inter; }'),
            'a:muda' => self::tema(self::projeto('a', 'muda')),
        ]));
        foreach ([self::ID, 'a:clara', 'a:livre'] as $id) self::assertSame(1, substr_count($folha, $regra($id)), $id);
        self::assertSame(3, substr_count($folha, 'body:has(#c2f-admin-shell)'), 'nem no Core nem em tema sem a fonte');
        self::assertStringContainsString($regra(self::ID) . "\n}", $folha, 'tema escuro: só na tela, com o papel');
    }

    public function testFonteDeTitulosEOpcionalComReservaNaDoPainel(): void
    {
        $css = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/assets/interface/controles.css');
        foreach (['titulo-pagina', 'titulo-secao'] as $classe) {
            self::assertStringContainsString(".c2fc-$classe { margin: 0; font-family: var(--c2fc-fonte-titulo, var(--c2fc-fonte-sans));", $css);
        }
        self::assertDoesNotMatchRegularExpression('/--c2fc-fonte-titulo\s*:/', $css . implode('', array_map(self::core(...), aparencia_bases())), 'nenhum tema atual a define');
    }
}

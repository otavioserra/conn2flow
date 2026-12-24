<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-428: fontes instaladas no servidor (validação, emissão, entrega) e aparência das telas públicas de acesso, com as
 * bibliotecas e os layouts reais do repositório sobre SQLite.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req428AparenciaAcessoTest extends TestCase
{
    private const LAYOUT = '/layouts/layout-pagina-sem-permissao-tailwind/layout-pagina-sem-permissao-tailwind.html';
    private const FONTE = '/dist/fonts/themes/meu-projeto/inter-400_latin.woff2';

    private PDO $pdo;
    private string $dir;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO, $_CONFIG;
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        if (!defined('SDD_NO_AUTORUN')) define('SDD_NO_AUTORUN', true);
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        foreach (['banco-sqlite', 'modelo', 'interface', 'seguranca', 'recursos', 'dist-publicacao', 'demo-sqlite-migrations'] as $b) {
            require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$b.php";
        }
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/arquivo-estatico/arquivo-estatico.php';

        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req428-' . bin2hex(random_bytes(5));
        mkdir($this->dir . '/db/migrations', 0777, true);
        foreach ((array)glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_create_themes_tables.php') as $m) copy($m, $this->dir . '/db/migrations/' . basename($m));
        $this->pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO {
            public array $consultas = [];
            public function query(string $sql, ?int $modo = null, mixed ...$args): PDOStatement|false
            {
                $this->consultas[] = $sql;
                return parent::query($sql, $modo, ...$args);
            }
        };
        ob_start();
        \Conn2Flow\Cli\Support\DemoSqlitePhinxAdapter::migrate($this->pdo, $this->dir);
        ob_end_clean();
        $this->pdo->exec('CREATE TABLE usuarios_preferencias (id_usuarios_preferencias INTEGER PRIMARY KEY, id_usuarios INTEGER, chave TEXT, valor TEXT, data_modificacao TEXT, UNIQUE(id_usuarios, chave))');
        $this->pdo->exec('CREATE TABLE variaveis (id_variaveis INTEGER PRIMARY KEY, language TEXT, modulo TEXT, id TEXT, valor TEXT, tipo TEXT, grupo TEXT, user_modified INTEGER DEFAULT 0)');
        $ins = $this->pdo->prepare('INSERT INTO themes (owner, id, name, css) VALUES (?, ?, ?, ?)');
        foreach (['original', 'classic', 'light', 'dark'] as $id) $ins->execute(['core', $id, ucfirst($id), file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css")]);
        $ins->execute(['meu-projeto', 'marca', 'Marca', 'html[data-c2f-appearance="meu-projeto:marca"] { --c2fc-acao: #123456; }']);

        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req428', 'host' => '', 'campos-nomes-cache-ativo' => true];
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = $_ENV['ACCESS_APPEARANCE_ENABLED'] = 'true';
        $_CONFIG['cookie-access-appearance'] = '_C2FCAP_TESTE';
        $_GESTOR['assets-path'] = CONN2FLOW_GESTOR_ROOT . '/assets/';
        $_GESTOR['languages'] = ['pt-br', 'en'];
        $this->requisicao();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['_BANCO']['conexao'], $this->pdo);
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($itens as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        rmdir($this->dir);
    }

    private static function layout(string $idioma = 'pt-br'): string
    {
        return (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma" . self::LAYOUT);
    }

    /** O layout sem o trecho do seletor: o que a página era antes do recurso. */
    private static function layoutSemSeletor(string $idioma = 'pt-br'): string
    {
        $partes = preg_split('~\r?\n[ \t]*<!-- aparencia-acesso < -->.*?<!-- aparencia-acesso > -->~s', self::layout($idioma));
        self::assertCount(2, $partes);
        self::assertStringNotContainsString('acesso', implode('', $partes));
        return implode('', $partes);
    }

    private function requisicao(mixed $cookie = null, int $usuario = 0, ?string $pagina = null): string
    {
        global $_GESTOR;
        unset($_GESTOR['aparencias-cache'], $_GESTOR['aparencias-config'], $_GESTOR['aparencia-aplicada'], $_GESTOR['css-fim'], $_GESTOR['javascript'],
            $_GESTOR['usuario-preferencias-cache'], $_GESTOR['distributed-context'], $_GESTOR['distributed-frame']);
        $_GESTOR['usuario-id'] = $usuario;
        $_GESTOR['linguagem-codigo'] = 'pt-br';
        $_GESTOR['url-raiz-sem-lang'] = '/';
        $_GESTOR['pagina'] = $pagina ?? self::layout();
        $_COOKIE = $cookie === null ? [] : ['_C2FCAP_TESTE' => $cookie];
        $this->pdo->consultas = [];
        return $_GESTOR['pagina'];
    }

    private function servir(): string
    {
        gestor_pagina_aparencia();
        gestor_pagina_aparencia_acesso();
        return $GLOBALS['_GESTOR']['pagina'];
    }

    // ---------------------------------------------------------------- Fontes instaladas no servidor

    private static function face(string $src, string $antes = ''): string
    {
        return '@font-face { font-family: "tema-meu-projeto--marca-inter"; ' . $antes . 'src: ' . $src . '; }';
    }

    public static function fontesAceitas(): iterable
    {
        $u = self::FONTE;
        yield 'aspas duplas e format' => [self::face("url(\"$u\") format(\"woff2\")")];
        yield 'aspas simples' => [self::face("url('$u') format('woff2')")];
        yield 'sem aspas' => [self::face("url($u)")];
        yield 'várias fontes' => [self::face("local(\"Inter\"), url(\"$u\") format(\"woff2\"), url(\"/dist/fonts/themes/outro/b.woff2\") format(\"woff2\")")];
        yield 'com fonte embutida' => [self::face("url(\"$u\"), url(data:font/woff2;base64,AAAA)")];
        yield 'dentro de @supports' => ['@supports (display: grid) { ' . self::face("url(\"$u\")") . ' }'];
    }

    #[DataProvider('fontesAceitas')]
    public function testFonteLocalAceitaNoSrcDeFontFace(string $css): void
    {
        self::assertNull(aparencia_css_recusa($css, 'meu-projeto:marca', $limpo));
        self::assertStringContainsString('/dist/fonts/themes/', $limpo);
    }

    public static function fontesRecusadas(): iterable
    {
        foreach ([
            'https' => 'https://exemplo.test/dist/fonts/themes/a/b.woff2',
            'http' => 'http://exemplo.test/b.woff2',
            'sem protocolo' => '//exemplo.test/dist/fonts/themes/a/b.woff2',
            'barra dupla no prefixo' => '//dist/fonts/themes/a/b.woff2',
            'outro protocolo' => 'file:///dist/fonts/themes/a/b.woff2',
            'traversal no slug' => '/dist/fonts/themes/../b.woff2',
            'traversal no arquivo' => '/dist/fonts/themes/a/..woff2',
            'traversal depois' => '/dist/fonts/themes/a/../../b.woff2',
            'percent' => '/dist/fonts/themes/a/%2e%2e.woff2',
            'barra invertida' => '/dist/fonts/themes/a\\b.woff2',
            'query' => '/dist/fonts/themes/a/b.woff2?v=1',
            'fragmento' => '/dist/fonts/themes/a/b.woff2#iefix',
            'woff' => '/dist/fonts/themes/a/b.woff',
            'dupla extensão' => '/dist/fonts/themes/a/b.php.woff2',
            'extensão maiúscula' => '/dist/fonts/themes/a/b.WOFF2',
            'slug maiúsculo' => '/dist/fonts/themes/A/b.woff2',
            'slug com sublinhado' => '/dist/fonts/themes/a_b/b.woff2',
            'subpasta a mais' => '/dist/fonts/themes/a/c/b.woff2',
            'sem slug' => '/dist/fonts/themes/b.woff2',
            'relativo' => 'dist/fonts/themes/a/b.woff2',
            'outra pasta do dist' => '/dist/fonts/a/b.woff2',
            'raiz da instalação' => '/loja/dist/fonts/themes/a/b.woff2',
            'espaço' => ' /dist/fonts/themes/a/b.woff2',
            'slug longo' => '/dist/fonts/themes/' . str_repeat('a', 101) . '/b.woff2',
            'arquivo longo' => '/dist/fonts/themes/a/' . str_repeat('b', 101) . '.woff2',
        ] as $nome => $url) yield $nome => [$url];
    }

    #[DataProvider('fontesRecusadas')]
    public function testQualquerOutroEnderecoERecusado(string $url): void
    {
        self::assertFalse(aparencia_css_fonte_local($url));
        self::assertFalse(aparencia_css_fonte_local($url . "\n"));
        foreach (["url(\"$url\")", "url('$url')", 'url("' . self::FONTE . "\"), url(\"$url\")"] as $src) {
            self::assertSame('url', aparencia_css_recusa(self::face($src), 'meu-projeto:marca', $limpo), $src);
            self::assertNull($limpo);
        }
    }

    public function testFonteLocalForaDoSrcContinuaRecusada(): void
    {
        $u = 'url("' . self::FONTE . '")';
        $escopo = 'html[data-c2f-appearance="meu-projeto:marca"]';
        foreach ([
            "$escopo .tema-meu-projeto--marca-x { background-image: $u; }",
            "$escopo .tema-meu-projeto--marca-x { src: $u; }",
            "$escopo { --tema-meu-projeto--marca-src: $u; }",
            self::face('url(data:font/woff2;base64,AA)', "unicode-range: $u; "),
            self::face('url(data:font/woff2;base64,AA)', "x-src: $u; "),
            "@import $u;",
            "@import url(" . self::FONTE . ');',
            "@media $u { }",
            "@keyframes tema-meu-projeto--marca-x { from { src: $u; } }",
        ] as $css) self::assertSame('url', aparencia_css_recusa($css, 'meu-projeto:marca'), $css);
        self::assertNotNull(aparencia_css_recusa('@import "' . self::FONTE . '";', 'meu-projeto:marca'));
        self::assertSame('funcao', aparencia_css_recusa(self::face('src("' . self::FONTE . '")'), 'meu-projeto:marca'));
        // A família continua presa ao prefixo do tema.
        self::assertSame('font-face', aparencia_css_recusa("@font-face { font-family: Inter; src: $u; }", 'meu-projeto:marca'));
    }

    public function testEmissaoLevaARaizDaInstalacaoSemOIdioma(): void
    {
        $css = self::face('url("' . self::FONTE . '") format("woff2"), url(' . self::FONTE . ')')
            . "\n" . 'html[data-c2f-appearance="meu-projeto:marca"] .tema-meu-projeto--marca-x::after { content: "url(' . self::FONTE . ')"; }';
        self::assertNull(aparencia_css_recusa($css, 'meu-projeto:marca', $limpo));
        foreach (['/', ''] as $raiz) {
            $GLOBALS['_GESTOR']['url-raiz-sem-lang'] = $raiz;
            self::assertSame($limpo, aparencia_css_enderecos($limpo));
        }
        $GLOBALS['_GESTOR']['url-raiz'] = '/loja/en/';
        $GLOBALS['_GESTOR']['url-raiz-sem-lang'] = '/loja/';
        $emitido = aparencia_css_enderecos($limpo);
        self::assertStringContainsString('src: url("/loja' . self::FONTE . '") format("woff2"), url(/loja' . self::FONTE . ')', $emitido);
        self::assertStringContainsString('content: "url(' . self::FONTE . ')"', $emitido);
        self::assertStringNotContainsString('/en/', $emitido);
        $GLOBALS['_GESTOR']['url-raiz-sem-lang'] = '/a")}</style><b>/';
        $hostil = aparencia_css_enderecos($limpo);
        self::assertStringNotContainsString('</style>', $hostil);
        self::assertStringContainsString('url("/a%22%29%7D%3C/style%3E%3Cb%3E/dist/', $hostil);
    }

    public function testAspaEscapadaEmSeletorNaoEscondeAFonteSeguinte(): void
    {
        $GLOBALS['_GESTOR']['url-raiz-sem-lang'] = '/loja/';
        foreach (['\\"', "\\'", '\\\\'] as $escape) {
            $regra = 'html[data-c2f-appearance="meu-projeto:marca"] .tema-meu-projeto--marca-a' . $escape . 'b { color: red; }' . "\n";
            self::assertNull(aparencia_css_recusa($regra . self::face('url("' . self::FONTE . '")'), 'meu-projeto:marca', $limpo), $escape);
            self::assertSame($regra . self::face('url("/loja' . self::FONTE . '")'), aparencia_css_enderecos($limpo));
        }
    }

    public function testFolhaDoPainelSaiComARaizEOBancoFicaCanonico(): void
    {
        $this->pdo->prepare("UPDATE themes SET css = ? || css WHERE owner='meu-projeto'")->execute([self::face('url("' . self::FONTE . '")') . "\n"]);
        $this->pdo->exec("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (7, 'admin_appearance', 'meu-projeto:marca')");
        $this->requisicao(null, 7, '<html data-c2f-aparencias="1"><head></head><body>x</body></html>');
        $GLOBALS['_GESTOR']['controles-incluidos'] = true;
        $GLOBALS['_GESTOR']['url-raiz-sem-lang'] = '/loja/';
        self::assertStringContainsString('data-c2f-appearance="meu-projeto:marca"', $this->servir());
        self::assertStringContainsString('url("/loja' . self::FONTE . '")', implode('', $GLOBALS['_GESTOR']['css-fim']));
        self::assertStringContainsString('url("' . self::FONTE . '")', $this->pdo->query("SELECT css FROM themes WHERE owner='meu-projeto'")->fetchColumn());
    }

    public function testFonteEServidaComoWoff2(): void
    {
        $arquivo = $this->dir . '/contents/fonts/themes/meu-projeto/a.woff2';
        mkdir(dirname($arquivo), 0777, true);
        file_put_contents($arquivo, 'wOF2conteudo');
        self::assertSame('font/woff2', arquivo_estatico_content_type('woff2', $arquivo));
        self::assertSame('font/woff', arquivo_estatico_content_type('woff'));
        $relativo = arquivo_estatico_sem_prefixo_dist('dist/fonts/themes/meu-projeto/a.woff2');
        self::assertSame('fonts/themes/meu-projeto/a.woff2', $relativo);
        self::assertSame(str_replace('\\', '/', realpath($arquivo)), arquivo_estatico_resolver_autorizado($this->dir . '/contents/' . $relativo, [$this->dir . '/contents']));
    }

    public function testPublicacaoNaoTocaFonteForaDoManifesto(): void
    {
        $g = $this->dir . '/gestor';
        $dist = $this->dir . '/dist';
        foreach (["$g/assets/global", "$g/modulos", "$dist/fonts/themes/meu-projeto"] as $pasta) mkdir($pasta, 0777, true);
        file_put_contents("$g/assets/global/a.css", 'a{}');
        file_put_contents("$g/assets/global/b.css", 'b{}');
        $fonte = "$dist/fonts/themes/meu-projeto/a.woff2";
        file_put_contents($fonte, 'wOF2conteudo');
        touch($fonte, 1700000000);
        dist_publicar_completo($g, $dist);
        unlink("$g/assets/global/b.css");
        $r = dist_publicar_completo($g, $dist, ['limpar' => true]);
        self::assertSame([0, 1], [$r['falhas'], $r['removidos']]);
        clearstatcache();
        self::assertSame(['wOF2conteudo', 1700000000], [file_get_contents($fonte), filemtime($fonte)]);
        self::assertStringNotContainsString('woff2', (string)file_get_contents("$dist/.manifest.json"));
    }

    // ---------------------------------------------------------------- Acesso público

    public function testDesligadoAPaginaEAMesmaDeAntesSemConsulta(): void
    {
        foreach ([['false', 'true'], ['true', 'false'], ['', 'true'], ['true', ''], ['false', 'false'], [null, 'true'], ['true', null]] as [$motor, $acesso]) {
            foreach (['pt-br', 'en'] as $idioma) {
                $this->requisicao('dark', 0, self::layout($idioma));
                foreach (['ADMIN_APPEARANCE_ENABLED' => $motor, 'ACCESS_APPEARANCE_ENABLED' => $acesso] as $k => $v) {
                    if ($v === null) unset($_ENV[$k]); else $_ENV[$k] = $v;
                }
                self::assertSame(self::layoutSemSeletor($idioma), $this->servir());
                self::assertSame([], $this->pdo->consultas);
                self::assertArrayNotHasKey('css-fim', $GLOBALS['_GESTOR']);
                self::assertArrayNotHasKey('javascript', $GLOBALS['_GESTOR']);
            }
        }
    }

    public function testOModeloDeEnvVemDesligado(): void
    {
        $env = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/autenticacoes.exemplo/dominio/.env');
        self::assertMatchesRegularExpression('/^ADMIN_APPEARANCE_ENABLED=false\r?$/m', $env);
        self::assertMatchesRegularExpression('/^ACCESS_APPEARANCE_ENABLED=false\r?$/m', $env);
    }

    public function testCadaValorDoCookieEscreveOAtributoEMarcaAOpcao(): void
    {
        foreach ([[null, 'original'], ['original', 'original'], ['light', 'light'], ['dark', 'dark']] as [$cookie, $esperado]) {
            $this->requisicao($cookie);
            $html = $this->servir();
            self::assertStringContainsString('<html data-c2f-appearance="' . $esperado . '" lang="pt-br">', $html);
            self::assertStringContainsString('<body data-c2f-area-tema class=', $html);
            self::assertSame(1, substr_count($html, ' checked'));
            self::assertStringContainsString('value="' . $esperado . '" checked', $html);
            self::assertStringContainsString('data-cookie="_C2FCAP_TESTE" data-caminho="/"', $html);
            self::assertStringNotContainsString('aparencia-acesso', $html);
            self::assertStringNotContainsString('#acesso', $html);
            $css = implode("\n", $GLOBALS['_GESTOR']['css-fim']);
            foreach (['light', 'dark'] as $id) self::assertStringContainsString("html[data-c2f-appearance=\"$id\"]", $css);
            foreach (['classic', 'meu-projeto'] as $id) self::assertStringNotContainsString($id, $css);
            self::assertStringContainsString('global/acesso-aparencia.css', $css);
            self::assertStringContainsString('global/acesso-aparencia.js', implode('', $GLOBALS['_GESTOR']['javascript']));
            // Uma leitura da configuração e uma dos temas; nenhuma da conta.
            self::assertCount(2, $this->pdo->consultas);
            self::assertStringNotContainsString('usuarios_preferencias', implode('', $this->pdo->consultas));
        }
    }

    public function testValorDesconhecidoEIgnoradoENuncaSaiNoHtml(): void
    {
        foreach (['classic', 'meu-projeto:marca', 'DARK', 'dark ', "dark\n", '', '"><script>', ['dark']] as $valor) {
            $this->requisicao($valor);
            $html = $this->servir();
            self::assertStringContainsString('<html data-c2f-appearance="original"', $html);
            self::assertStringNotContainsString('<script>', $html);
        }
    }

    public function testCaminhoDoCookieEAInstalacaoSemIdioma(): void
    {
        $this->requisicao();
        $GLOBALS['_GESTOR']['url-raiz'] = '/loja/en/';
        $GLOBALS['_GESTOR']['url-raiz-sem-lang'] = '/loja/';
        self::assertStringContainsString('data-caminho="/loja/"', $this->servir());
    }

    public function testPreferenciaDaContaEEscolhaDoVisitanteNaoSeMisturam(): void
    {
        $this->pdo->exec("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (7, 'admin_appearance', 'dark'), (8, 'admin_appearance', 'light')");
        $antes = $this->pdo->query('SELECT id_usuarios, valor FROM usuarios_preferencias')->fetchAll(PDO::FETCH_NUM);
        // Depois de sair, em erro, trocando de conta, ou com sessão aberta numa tela com este layout: só o cookie conta.
        foreach ([[0, null, 'original'], [7, null, 'original'], [8, null, 'original'], [7, 'light', 'light'], [8, 'dark', 'dark'], [0, 'light', 'light']] as [$conta, $cookie, $esperado]) {
            $this->requisicao($cookie, $conta);
            self::assertStringContainsString("<html data-c2f-appearance=\"$esperado\"", $this->servir());
            self::assertSame($cookie === null ? [] : ['_C2FCAP_TESTE' => $cookie], $_COOKIE);
            self::assertDoesNotMatchRegularExpression('/usuarios_preferencias|^\s*(insert|update|delete|replace)/i', implode("\n", $this->pdo->consultas));
        }
        self::assertSame($antes, $this->pdo->query('SELECT id_usuarios, valor FROM usuarios_preferencias')->fetchAll(PDO::FETCH_NUM));
        // E o painel da conta não lê o cookie do visitante.
        $this->requisicao('light', 7, '<html data-c2f-aparencias="1"><head></head><body>x</body></html>');
        $GLOBALS['_GESTOR']['controles-incluidos'] = true;
        self::assertStringContainsString('data-c2f-appearance="dark"', $this->servir());
    }

    public function testInstalacaoDesligadaSemTemasOuCanalDistribuidoFicaSemSeletor(): void
    {
        $limpo = self::layoutSemSeletor();
        $this->pdo->exec("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', '{\"ativa\": false}')");
        $this->requisicao('dark');
        self::assertSame($limpo, $this->servir());
        $this->pdo->exec('DELETE FROM variaveis');

        $this->requisicao('dark');
        $GLOBALS['_GESTOR']['distributed-context'] = ['x' => 1];
        self::assertSame($limpo, $this->servir());

        // Só o Escuro disponível: a opção que não existe some, e o cookie dela vale Original.
        $this->pdo->exec("UPDATE themes SET status='I' WHERE id='light'");
        $this->requisicao('light');
        $html = $this->servir();
        self::assertStringContainsString('data-c2f-appearance="original"', $html);
        self::assertSame([0, 1, 1], [substr_count($html, 'value="light"'), substr_count($html, 'value="dark"'), substr_count($html, 'value="original"')]);

        $this->pdo->exec("UPDATE themes SET project='outro' WHERE id='dark'");
        $this->requisicao('dark');
        self::assertSame($limpo, $this->servir());
        $this->pdo->exec('DROP TABLE themes');
        $this->requisicao('dark');
        self::assertSame($limpo, $this->servir());
    }

    public function testPaginaSemOTrechoFicaComoEstava(): void
    {
        $pagina = $this->requisicao('dark', 0, '<html><head></head><body>x</body></html>');
        self::assertSame($pagina, $this->servir());
        self::assertSame([], $this->pdo->consultas);
    }

    public function testTextosEmVariaveisNosDoisIdiomas(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $ids = array_column(json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/variables.json"), true), 'value', 'id');
            preg_match('~<!-- aparencia-acesso < -->(.*?)<!-- aparencia-acesso > -->~s', self::layout($idioma), $m);
            preg_match_all('/@\[\[(acesso-aparencia-[a-z]+)\]\]@/', $m[1], $usadas);
            self::assertCount(4, array_unique($usadas[1]));
            foreach ($usadas[1] as $id) self::assertNotEmpty($ids[$id] ?? '');
            self::assertSame('', trim(strip_tags($m[1])));
        }
    }
}

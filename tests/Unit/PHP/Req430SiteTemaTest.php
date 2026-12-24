<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-430: tema das páginas públicas (contexto `site`), configuração, prévia assinada e convivência com a Editbar, com as
 * bibliotecas reais sobre SQLite e as funções reais da Editbar, tiradas do gestor.php.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req430SiteTemaTest extends TestCase
{
    private const S = 'html[data-c2f-site-theme="meu-projeto:marca"]';
    private const LAYOUT = '<html lang="pt-br" data-c2f-site-tema="1"><head><!-- pagina#titulo --></head><body class="a">@[[pagina#corpo]]@</body></html>';

    private PDO $pdo;
    private string $dir;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO, $_CONFIG;
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        foreach (['banco-sqlite', 'modelo', 'interface', 'seguranca', 'recursos', 'hooks', 'demo-sqlite-migrations'] as $b) {
            require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$b.php";
        }

        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req430-' . bin2hex(random_bytes(5));
        mkdir($this->dir . '/db/migrations', 0777, true);
        foreach ((array)glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_create_themes_tables.php') as $m) copy($m, $this->dir . '/db/migrations/' . basename($m));
        $this->pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO {
            public array $consultas = [];
            /** Roda antes de cada instrução: é a outra requisição, no meio desta. */
            public ?Closure $noMeio = null;
            public function query(string $sql, ?int $modo = null, mixed ...$args): PDOStatement|false
            {
                if ($this->noMeio !== null) ($this->noMeio)($sql);
                $this->consultas[] = $sql;
                return parent::query($sql, $modo, ...$args);
            }
        };
        ob_start();
        \Conn2Flow\Cli\Support\DemoSqlitePhinxAdapter::migrate($this->pdo, $this->dir);
        ob_end_clean();
        $this->pdo->exec('CREATE TABLE usuarios_preferencias (id_usuarios_preferencias INTEGER PRIMARY KEY, id_usuarios INTEGER, chave TEXT, valor TEXT, data_modificacao TEXT, UNIQUE(id_usuarios, chave))');
        $this->pdo->exec('CREATE TABLE variaveis (id_variaveis INTEGER PRIMARY KEY, language TEXT, modulo TEXT, id TEXT, valor TEXT COLLATE NOCASE, tipo TEXT, grupo TEXT, user_modified INTEGER DEFAULT 0)');
        foreach (['original', 'classic', 'light', 'dark'] as $id) $this->tema("core:$id", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css"), 'admin');
        $this->tema('meu-projeto:painel', 'html[data-c2f-appearance="meu-projeto:painel"] { --c2fc-acao: #123456; }', 'admin');
        $this->tema('meu-projeto:marca', self::S . ' { --c2fs-primaria: #111111; }');
        $this->tema('meu-projeto:verao', 'html[data-c2f-site-theme="meu-projeto:verao"] { --c2fs-primaria: #222222; }');
        $this->tema('meu-projeto:outono', 'html[data-c2f-site-theme="meu-projeto:outono"] { --c2fs-primaria: #333333; }');

        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req430', 'host' => '', 'campos-nomes-cache-ativo' => true];
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        $_ENV['SITE_THEME_ENABLED'] = 'true';
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT'], $_ENV['SITE_THEME_DEFAULT']);
        $_CONFIG['usuario-hash-password'] = 'segredo-de-teste';
        $_GESTOR['assets-path'] = CONN2FLOW_GESTOR_ROOT . '/assets/';
        $_GESTOR['languages'] = ['pt-br', 'en'];
        $this->requisicao();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['_BANCO']['conexao'], $this->pdo);
        array_map('unlink', (array)glob($this->dir . '/db/migrations/*'));
        foreach (['/db/migrations', '/db', ''] as $d) @rmdir($this->dir . $d);
    }

    private function tema(string $publico, string $css, string $contextos = 'site', string $status = 'A'): void
    {
        [$owner, $id] = explode(':', $publico);
        $this->pdo->prepare('REPLACE INTO themes (owner, id, name, css, contexts, status) VALUES (?, ?, ?, ?, ?, ?)')->execute([$owner, $id, ucfirst($id), $css, $contextos, $status]);
    }

    private function requisicao(int $usuario = 0, ?string $pagina = null): void
    {
        global $_GESTOR;
        aparencia_cache_limpar();
        unset($_GESTOR['aparencia-aplicada'], $_GESTOR['aparencia-site-previa'], $_GESTOR['pagina#tema-site'], $_GESTOR['css-fim'], $_GESTOR['usuario-preferencias-cache'],
            $_GESTOR['usuario-preferencias-schema'], $_GESTOR['distributed-context'], $_GESTOR['distributed-frame'], $_GESTOR['controles-incluidos'],
            $_GESTOR['site-toolbar-desabilitada'], $_GESTOR['dashboard-toolbar-ativo']);
        $_GET = $_COOKIE = [];
        $_GESTOR['usuario-id'] = $usuario;
        $_GESTOR['session-id'] = 'sessao-a';
        $_GESTOR['linguagem-codigo'] = 'pt-br';
        $_GESTOR['url-raiz'] = $_GESTOR['url-raiz-sem-lang'] = '/';
        $_GESTOR['pagina'] = $pagina ?? self::LAYOUT;
        $this->pdo->consultas = [];
    }

    private function configurar(?array $config): void
    {
        $this->pdo->exec('DELETE FROM variaveis');
        if ($config !== null) $this->pdo->prepare("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', ?)")->execute([json_encode($config)]);
        $this->requisicao();
    }

    /** As três emissões, na ordem do roteador. @return array{string, string} página e CSS final. */
    private function servir(): array
    {
        gestor_pagina_aparencia();
        gestor_pagina_aparencia_acesso();
        gestor_pagina_aparencia_site();
        return [$GLOBALS['_GESTOR']['pagina'], implode("\n", $GLOBALS['_GESTOR']['css-fim'] ?? [])];
    }

    // ---------------------------------------------------------------- Flag

    public function testFlagDesligadaMantemAPaginaByteAByteSemConsulta(): void
    {
        $this->configurar(['ativa_site' => true, 'padrao_site' => 'meu-projeto:marca']);
        $_ENV['SITE_THEME_DEFAULT'] = 'meu-projeto:marca';
        foreach ([null, '', '0', 'false'] as $env) {
            if ($env === null) unset($_ENV['SITE_THEME_ENABLED']); else $_ENV['SITE_THEME_ENABLED'] = $env;
            foreach ([0, 7] as $usuario) {
                $this->requisicao($usuario);
                $GLOBALS['_GESTOR']['pagina#tema-site'] = 'meu-projeto:verao';
                self::assertSame([self::LAYOUT, ''], $this->servir());
                self::assertSame([false, '', '', []], [aparencia_site_ativa(), aparencia_site_padrao(), aparencia_site_resolver(), aparencia_site_catalogo()]);
                self::assertSame([], $this->pdo->consultas);
            }
        }
        // O catálogo de gestão não olha a flag.
        self::assertSame(['meu-projeto:marca', 'meu-projeto:outono', 'meu-projeto:verao'], array_keys(aparencia_site_catalogo_ler()));
    }

    public function testExemploDeEnvNasceDesligado(): void
    {
        $env = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/autenticacoes.exemplo/dominio/.env'));
        self::assertSame(1, preg_match('/^SITE_THEME_ENABLED=false$/m', $env));
        self::assertSame(1, preg_match('/^SITE_THEME_DEFAULT=$/m', $env));
    }

    public function testSoEmiteOTemaEmUsoEmLayoutQueAderiu(): void
    {
        $this->configurar(['padrao_site' => 'meu-projeto:marca']);
        [$pagina, $css] = $this->servir();
        self::assertSame(str_replace('<html', '<html data-c2f-site-theme="meu-projeto:marca"', self::LAYOUT), $pagina);
        self::assertSame("<style data-c2f-css-role=\"site-theme\">\n" . self::S . " { --c2fs-primaria: #111111; }\n</style>", $css);
        self::assertCount(2, $this->pdo->consultas, 'a configuração e o tema em uso');
        self::assertStringNotContainsString('data-c2f-appearance', $pagina);

        foreach (['<html><body>', '<html data-c2f-site-tema="0"><body>', '<html><body data-c2f-site-tema="1">', '<html data-c2f-aparencias="1"><body>'] as $layout) {
            $this->requisicao(0, $layout);
            self::assertSame([$layout, ''], $this->servir());
            self::assertSame([], $this->pdo->consultas, $layout);
        }
        foreach (['distributed-context', 'distributed-frame'] as $canal) {
            $this->requisicao();
            $GLOBALS['_GESTOR'][$canal] = ['delegado' => true];
            self::assertSame([self::LAYOUT, ''], $this->servir());
        }
    }

    public function testParcelaDoIdiomaEFonteLocalComARaizDaInstalacao(): void
    {
        $fonte = '@font-face { font-family: "tema-meu-projeto--marca-x"; src: url("/dist/fonts/themes/a/b.woff2") format("woff2"); }';
        $this->tema('meu-projeto:marca', $fonte . self::S . ' { --c2fs-fonte-titulo: "tema-meu-projeto--marca-x"; }');
        $this->pdo->prepare("INSERT INTO themes_languages (owner, language, id, name, css) VALUES ('meu-projeto', ?, 'marca', ?, ?)")->execute(['en', 'Brand', self::S . ' { --c2fs-acento: #444; }']);
        $this->configurar(['padrao_site' => 'meu-projeto:marca']);
        $GLOBALS['_GESTOR']['url-raiz-sem-lang'] = '/loja/';
        self::assertStringContainsString('url("/loja/dist/fonts/themes/a/b.woff2")', $css = $this->servir()[1]);
        self::assertStringNotContainsString('--c2fs-acento', $css);
        $this->requisicao();
        $GLOBALS['_GESTOR']['linguagem-codigo'] = 'en';
        self::assertStringContainsString('--c2fs-acento: #444;', $this->servir()[1]);
        self::assertSame('Brand', aparencia_site_tema('meu-projeto:marca')['nome']);
        self::assertSame(aparencia_site_tema('meu-projeto:marca'), aparencia_site_catalogo_ler()['meu-projeto:marca']);
    }

    // ---------------------------------------------------------------- Isolamento entre contextos

    public function testCatalogosNaoSeMisturam(): void
    {
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        $this->tema('meu-projeto:dois', self::S . ' { --c2fs-primaria: #111; }', 'admin,site');
        $this->pdo->exec("INSERT INTO themes_languages (owner, language, id, name, css) VALUES ('meu-projeto', 'pt-br', 'solto', 'Solto', 'html[data-c2f-site-theme=\"meu-projeto:solto\"] { --c2fs-primaria: #111; }')");
        $this->requisicao(7);
        self::assertSame(['original', 'classic', 'dark', 'light', 'meu-projeto:painel'], array_keys(aparencia_catalogo_ler()));
        self::assertSame(['meu-projeto:marca', 'meu-projeto:outono', 'meu-projeto:verao'], array_keys(aparencia_site_catalogo_ler()));
        self::assertNotContains('meu-projeto:marca', aparencia_ids_permitidos(), 'nem na preferência do usuário');
        self::assertNotContains('meu-projeto:marca', array_column(aparencia_estado(7)['opcoes'], 'id'));
        foreach (['meu-projeto:painel', 'meu-projeto:dois', 'meu-projeto:solto', 'dark', 'original', "x' OR '1'='1", '', null, ['a']] as $id) self::assertNull(aparencia_site_tema($id));

        $linha = ['origem' => 'base', 'owner' => 'a', 'id' => 'b', 'name' => 'B', 'status' => 'A', 'project' => null, 'css' => 'html[data-c2f-site-theme="a:b"] { --c2fs-link: #111; }'];
        foreach (['admin', 'site'] as $contexto) {
            aparencia_catalogo_montar([$linha + ['contexts' => 'site, admin']], $recusados, $contexto);
            self::assertSame(['a:b' => 'contexto'], $recusados);
        }
        aparencia_catalogo_montar([$linha + ['contexts' => 'site']], $recusados);
        self::assertSame([], $recusados, 'o tema do outro contexto não é erro');
    }

    public static function recusados(): iterable
    {
        $s = self::S;
        yield 'papel do painel' => ['cruzado', "$s { --c2fc-fundo: #fff; }"];
        yield 'papel do painel na classe' => ['cruzado', "$s .tema-meu-projeto--marca-a { --c2fc-fundo: #fff; }"];
        yield 'lê papel do painel' => ['cruzado', "$s { --c2fs-fundo: var(--c2fc-fundo); }"];
        yield 'variável da Editbar' => ['cruzado', "$s .tema-meu-projeto--marca-a { --c2f-tb-fundo: #fff; }"];
        yield 'fora da lista' => ['papel', "$s { --c2fs-inexistente: #fff; }"];
        yield 'fora da lista na classe' => ['papel', "$s .tema-meu-projeto--marca-a { --c2fs-inexistente: #fff; }"];
        yield 'maiúscula' => ['papel', "$s { --C2FS-fundo: #fff; }"];
        yield 'propriedade no html' => ['papel', "$s { background: #fff; }"];
        yield 'escopo do painel' => ['escopo', 'html[data-c2f-appearance="meu-projeto:marca"] { --c2fs-fundo: #fff; }'];
        yield 'escopo de outro tema' => ['escopo', 'html[data-c2f-site-theme="meu-projeto:verao"] { --c2fs-fundo: #fff; }'];
        yield 'sem escopo' => ['escopo', ':root { --c2fs-fundo: #fff; }'];
        yield 'elemento da página' => ['alvo', "$s header { color: red; }"];
        yield 'a barra' => ['alvo', "$s #c2f-site-toolbar { display: none; }"];
        yield 'classe de outro tema' => ['alvo', "$s .tema-meu-projeto--verao-a { color: red; }"];
        yield 'universal' => ['universal', "$s * { color: red; }"];
        yield 'important' => ['important', "$s { --c2fs-fundo: #fff !important; }"];
        yield 'fonte externa' => ['url', '@font-face { font-family: "tema-meu-projeto--marca-x"; src: url(https://exemplo.test/a.woff2); }'];
        yield 'import' => ['at-rule', '@import "a.css";'];
    }

    #[DataProvider('recusados')]
    public function testRecusasDoContextoSite(string $motivo, string $css): void
    {
        self::assertSame($motivo, aparencia_css_recusa($css, 'meu-projeto:marca', $limpo, 'site'));
        self::assertNull($limpo);
        self::assertNotSame($motivo, aparencia_css_recusa_texto($motivo, 'meu-projeto:marca', 'site'));
    }

    public function testContratoDoCssAceitoETokensPublicos(): void
    {
        $s = self::S;
        $todas = '';
        foreach (array_keys(aparencia_site_tokens()) as $token) $todas .= $token . ': x;';
        $css = "/* a */ $s { $todas --tema-meu-projeto--marca-y: 1px; color-scheme: dark; } @media screen { :where($s) { --c2fs-link: #123; } }"
            . " $s main > .tema-meu-projeto--marca-a:hover::after { color: var(--c2fs-link); content: \"--c2fc-\"; }";
        self::assertNull(aparencia_css_recusa($css, 'meu-projeto:marca', $limpo, 'site'));
        self::assertSame('x', aparencia_css_tokens($limpo, 'meu-projeto:marca', 'site')['--c2fs-link']);
        self::assertSame([], aparencia_css_tokens($limpo, 'meu-projeto:marca'));
        self::assertSame('escopo', aparencia_css_recusa($css, 'meu-projeto:marca'), 'como tema do painel não passa');
        self::assertSame('alvo', aparencia_css_recusa('html[data-c2f-site-theme="base"] header { color: red; }', 'base', $limpo, 'site'), 'vale também para o dono core');

        $p = 'html[data-c2f-appearance="meu-projeto:painel"]';
        self::assertSame('cruzado', aparencia_css_recusa("$p { --c2fs-fundo: #fff; }", 'meu-projeto:painel'));
        self::assertSame('cruzado', aparencia_css_recusa("$p .tema-meu-projeto--painel-a { color: var(--c2fs-link); }", 'meu-projeto:painel'));
        self::assertNull(aparencia_css_recusa("$p { --c2fc-fundo: #fff; }", 'meu-projeto:painel'));

        $tokens = aparencia_site_tokens();
        self::assertCount(29, $tokens);
        self::assertSame(['grupo' => 'marca', 'tipo' => 'cor'], $tokens['--c2fs-primaria-sobre']);
        self::assertSame(['grupo' => 'geometria', 'tipo' => 'largura'], $tokens['--c2fs-largura-max']);
        self::assertSame(['--c2fs-fonte-titulo', '--c2fs-fonte-corpo'], array_keys(array_filter($tokens, static fn($t) => $t['tipo'] === 'fonte')));
    }

    // ---------------------------------------------------------------- Precedência e configuração

    public function testPrecedencia(): void
    {
        global $_GESTOR;
        self::assertSame('', aparencia_site_resolver());
        self::assertSame([self::LAYOUT, ''], $this->servir(), 'sem tema definido a página é a do projeto');
        $_ENV['SITE_THEME_DEFAULT'] = 'meu-projeto:outono';
        self::assertSame('meu-projeto:outono', aparencia_site_resolver());
        $this->configurar(['padrao_site' => 'meu-projeto:verao']);
        self::assertSame('meu-projeto:verao', aparencia_site_resolver());
        $_GESTOR['pagina#tema-site'] = 'meu-projeto:marca';
        self::assertSame(['meu-projeto:marca', 'meu-projeto:verao'], [aparencia_site_resolver(), aparencia_site_padrao()]);
        $_GESTOR['aparencia-site-previa'] = ['usuario' => 7, 'tema' => 'meu-projeto:outono'];
        self::assertSame('meu-projeto:outono', aparencia_site_resolver());
        $_GESTOR['aparencia-site-previa']['tema'] = '';
        self::assertSame('meu-projeto:marca', aparencia_site_resolver(), 'prévia sem tema: a página como está');
        $_GESTOR['pagina#tema-site'] = '';
        self::assertSame('', aparencia_site_resolver());
        $_GESTOR['pagina#tema-site'] = 'nao:existe';
        self::assertSame('meu-projeto:verao', aparencia_site_resolver(), 'o que não vale cede a vez');

        $this->configurar(['padrao_site' => '']);
        self::assertSame('', aparencia_site_padrao(), 'vazio é escolha: sem tema, mesmo com o .env');
        foreach ([null, 'nao:existe', 'dark', 'meu-projeto:painel', 5] as $padrao) {
            $this->configurar(['padrao_site' => $padrao]);
            self::assertSame('meu-projeto:outono', aparencia_site_padrao(), json_encode($padrao));
        }
        $this->configurar(['ativa_site' => false, 'padrao_site' => 'meu-projeto:verao']);
        self::assertSame([self::LAYOUT, ''], $this->servir(), 'a configuração desliga');
        self::assertTrue(aparencia_env_ligada('site'));
        self::assertFalse(aparencia_site_ativa());

        // Tema que passou a ser recusado, e instalação ainda sem as tabelas.
        $this->tema('meu-projeto:outono', 'body { color: red; }');
        $this->configurar(['padrao_site' => 'meu-projeto:outono']);
        self::assertSame([self::LAYOUT, ''], $this->servir());
        $this->pdo->exec('DROP TABLE themes');
        $this->pdo->exec('DROP TABLE variaveis');
        $this->requisicao();
        self::assertSame([self::LAYOUT, ''], $this->servir());
    }

    private function gravado(): array
    {
        return $this->pdo->query("SELECT valor FROM variaveis WHERE grupo='aparencias'")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testConfiguracaoGravaSoOInformadoEPreservaORestante(): void
    {
        $ok = ['ok' => true, 'erro' => null, 'detalhe' => null];
        self::assertSame($ok, aparencia_config_salvar([]));
        self::assertSame([], $this->gravado());
        self::assertSame($ok, aparencia_config_salvar(['padrao_site' => 'meu-projeto:marca']));
        self::assertSame(['{"padrao_site":"meu-projeto:marca"}'], $this->gravado());
        self::assertSame('meu-projeto:marca', aparencia_site_padrao(), 'a própria requisição já vê');

        $this->pdo->exec("UPDATE variaveis SET valor='" . '{"padrao":"dark","outra":{"a":{},"b":[]},"ativa":false}' . "'");
        aparencia_cache_limpar();
        self::assertSame(['padrao' => 'dark', 'ativa' => false], aparencia_config_obter());
        self::assertSame($ok, aparencia_config_salvar(['padrao_site' => '', 'ativa_site' => false]));
        self::assertSame(['{"padrao":"dark","outra":{"a":{},"b":[]},"ativa":false,"padrao_site":"","ativa_site":false}'], $this->gravado());
        self::assertSame(['padrao' => 'dark', 'ativa' => false, 'padrao_site' => '', 'ativa_site' => false], aparencia_config_ler());
        self::assertSame(aparencia_config_ler(), aparencia_config_obter());
        self::assertTrue(aparencia_config_salvar(['padrao' => null, 'ativa_site' => null])['ok']);
        self::assertSame(['padrao' => null, 'ativa' => false, 'padrao_site' => '', 'ativa_site' => null], aparencia_config_ler());

        $antes = $this->gravado();
        foreach ([
            [['desconhecida' => 1], 'estado'], [['ativa_site' => 'true'], 'estado'], [['padrao_site' => ['x']], 'estado'],
            [['padrao_site' => 'dark'], 'inexistente'], [['padrao_site' => 'meu-projeto:painel'], 'inexistente'], [['padrao' => 'meu-projeto:marca'], 'inexistente'],
            [['padrao' => ''], 'inexistente'], [['padrao_site' => 'meu-projeto:marca', 'ativa' => true], 'env'],
        ] as [$config, $erro]) {
            $r = aparencia_config_salvar($config);
            self::assertSame([false, $erro], [$r['ok'], $r['erro']], json_encode($config));
        }
        $_ENV['SITE_THEME_ENABLED'] = 'false';
        self::assertSame(['ok' => false, 'erro' => 'env', 'detalhe' => 'ativa_site'], aparencia_config_salvar(['ativa_site' => true]));
        self::assertSame($antes, $this->gravado());
        self::assertTrue(aparencia_config_salvar(['padrao_site' => 'meu-projeto:verao', 'padrao' => 'original'])['ok'], 'a gestão funciona com o recurso desligado');

        $this->pdo->exec('DROP TABLE variaveis');
        self::assertSame('banco', aparencia_config_salvar(['ativa_site' => false])['erro']);
    }

    /** Outra requisição grava entre a leitura e a escrita desta, com a mesma linha, com caixa diferente ou com a primeira linha. */
    public function testGravacaoSimultaneaNaoPerdeEscolha(): void
    {
        $noMeio = function (string $comando, string $outra, int $vezes = 1): void {
            $this->pdo->noMeio = function (string $sql) use ($comando, $outra, &$vezes): void {
                if ($vezes > 0 && str_starts_with($sql, $comando)) {
                    $vezes--;
                    $this->pdo->exec(str_replace('#', (string)$vezes, $outra));
                }
            };
        };
        $this->configurar(['padrao' => 'original', 'padrao_site' => '']);
        $noMeio('UPDATE', "UPDATE variaveis SET valor=REPLACE(valor, 'original', 'dark')");
        self::assertTrue(aparencia_config_salvar(['padrao_site' => 'meu-projeto:marca'])['ok']);
        self::assertSame(['{"padrao":"dark","padrao_site":"meu-projeto:marca"}'], $this->gravado());

        $noMeio('UPDATE', "UPDATE variaveis SET valor=REPLACE(valor, 'dark', 'DARK')");
        self::assertTrue(aparencia_config_salvar(['ativa_site' => false])['ok']);
        self::assertSame(['{"padrao":"DARK","padrao_site":"meu-projeto:marca","ativa_site":false}'], $this->gravado());

        // As duas acham a tabela sem a linha: a segunda não cria outra.
        $this->configurar(null);
        $noMeio('INSERT', "INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', '{\"padrao\":\"dark\"}')");
        self::assertTrue(aparencia_config_salvar(['padrao_site' => ''])['ok']);
        self::assertSame(['{"padrao":"dark","padrao_site":""}'], $this->gravado());

        // Disputa que não termina: erro, e fica o que a outra gravou.
        $noMeio('UPDATE', "UPDATE variaveis SET valor='{\"outra\":#}'", 1000);
        self::assertSame(['ok' => false, 'erro' => 'banco', 'detalhe' => null], aparencia_config_salvar(['padrao_site' => 'meu-projeto:marca']));
        self::assertSame(['{"outra":' . (1000 - APARENCIA_CONFIG_TENTATIVAS) . '}'], $this->gravado());
    }

    /** Transação de outro: repetir gravaria fora dela, se o banco a tiver desfeito. A mesma disputa, fora dela, termina bem. */
    public function testDentroDaTransacaoDaAutoridadeNaoRepete(): void
    {
        global $_GESTOR;
        foreach (['{"padrao":"original"}', null] as $inicial) {
            foreach ([true, false] as $dentro) {
                $this->configurar($inicial === null ? null : json_decode($inicial, true));
                $escritas = 0;
                $this->pdo->noMeio = static function (string $sql) use (&$escritas): void {
                    if (preg_match('/^(?:INSERT|UPDATE)/', $sql) && ++$escritas === 1) throw new PDOException('Deadlock found');
                };
                $_GESTOR['autoridade-em-curso'] = $dentro;
                self::assertSame($dentro ? 'banco' : null, aparencia_config_salvar(['padrao_site' => 'meu-projeto:marca'])['erro']);
                self::assertSame($dentro ? 1 : 2, $escritas);
                $this->pdo->noMeio = null;
                if ($dentro) self::assertSame($inicial === null ? [] : [$inicial], $this->gravado());
            }
        }
        unset($_GESTOR['autoridade-em-curso']);
    }

    /** No MySQL um UPDATE que não muda nada devolve 0 linhas, o mesmo sinal de uma disputa perdida: ele nem é enviado. */
    public function testGravarOMesmoValorTemSucessoSemEscrever(): void
    {
        $this->configurar(['padrao_site' => '']);
        self::assertTrue(aparencia_config_salvar(['padrao_site' => ''])['ok']);
        self::assertSame(1, (int)$this->pdo->query('SELECT user_modified FROM variaveis')->fetchColumn(), 'a linha que a atualização poderia trocar passa a ser da instalação');
        $this->pdo->consultas = [];
        self::assertTrue(aparencia_config_salvar(['padrao_site' => ''])['ok']);
        self::assertSame([], preg_grep('/^(?:INSERT|UPDATE)/', $this->pdo->consultas));
    }

    public function testEscritaMarcaALinhaComoDaInstalacao(): void
    {
        $marca = fn(): array => $this->pdo->query('SELECT user_modified FROM variaveis')->fetchAll(PDO::FETCH_COLUMN);
        self::assertTrue(aparencia_config_salvar(['padrao_site' => ''])['ok']);
        self::assertEquals([1], $marca(), 'INSERT');
        $this->pdo->exec('UPDATE variaveis SET user_modified=0');
        self::assertTrue(aparencia_config_salvar(['padrao_site' => 'meu-projeto:marca'])['ok']);
        self::assertEquals([1], $marca(), 'UPDATE');
    }

    public function testLeituraQueFalhaNaoViraLinhaNova(): void
    {
        $this->configurar(['padrao' => 'dark']);
        $this->pdo->noMeio = static function (string $sql): void {
            if (str_starts_with($sql, 'SELECT valor')) throw new PDOException('leitura falhou');
        };
        self::assertSame('banco', aparencia_config_salvar(['padrao_site' => ''])['erro']);
        self::assertSame([], preg_grep('/^(?:INSERT|UPDATE)/', $this->pdo->consultas));
        $this->pdo->noMeio = null;
        self::assertSame(['{"padrao":"dark"}'], $this->gravado());
    }

    public function testDesfazerVoltaSoOQueEstaRequisicaoGravou(): void
    {
        self::assertFalse(aparencia_config_desfazer(), 'nada gravado');
        $this->configurar(['padrao' => 'sumiu:tema', 'outra' => 1]);
        self::assertTrue(aparencia_config_salvar(['padrao' => 'dark', 'padrao_site' => 'meu-projeto:marca'])['ok']);
        // Outra chave gravada no meio não impede, e fica.
        $this->pdo->exec("UPDATE variaveis SET valor=REPLACE(valor, '\"outra\":1', '\"outra\":2')");
        self::assertTrue(aparencia_config_desfazer());
        self::assertSame(['{"padrao":"sumiu:tema","outra":2}'], $this->gravado());
        self::assertFalse(aparencia_config_desfazer(), 'só uma vez');

        // A mesma escolha trocada no meio: vale a de quem gravou por último.
        self::assertTrue(aparencia_config_salvar(['padrao' => 'dark'])['ok']);
        $this->pdo->exec("UPDATE variaveis SET valor=REPLACE(valor, 'dark', 'light')");
        self::assertFalse(aparencia_config_desfazer());
        self::assertSame(['{"padrao":"light","outra":2}'], $this->gravado());

        // Recusada na validação, depois de uma que valeu: não resta desfazer antigo armado.
        self::assertTrue(aparencia_config_salvar(['padrao' => 'dark'])['ok']);
        self::assertSame('inexistente', aparencia_config_salvar(['padrao' => 'nao:existe'])['erro']);
        self::assertFalse(aparencia_config_desfazer());
        self::assertSame(['{"padrao":"dark","outra":2}'], $this->gravado());

        // Sem linha antes, sobra o objeto vazio.
        $this->configurar(null);
        self::assertTrue(aparencia_config_salvar(['padrao_site' => ''])['ok']);
        self::assertTrue(aparencia_config_desfazer());
        self::assertSame(['{}'], $this->gravado());

        // Gravação que falhou no banco não deixa nada para desfazer.
        self::assertTrue(aparencia_config_salvar(['padrao' => 'dark'])['ok']);
        $this->pdo->noMeio = static function (string $sql): void { if (str_starts_with($sql, 'UPDATE')) throw new PDOException('escrita falhou'); };
        self::assertFalse(aparencia_config_salvar(['padrao' => 'light'])['ok']);
        $this->pdo->noMeio = null;
        self::assertFalse(aparencia_config_desfazer());
    }

    public function testProjetoPodeRecusarOPadraoPeloHook(): void
    {
        $recebido = [];
        $hooks = HookManager::getInstance();
        (new ReflectionProperty(HookManager::class, 'loaded'))->setValue($hooks, ['aparencias' => ['padrao.recusar' => true], '*' => ['padrao.recusar' => true]]);
        (new ReflectionProperty(HookManager::class, 'filters'))->setValue($hooks, ['aparencias' => ['padrao.recusar' => [['prioridade' => 10, 'callback' => static function ($recusa, $dados) use (&$recebido) {
            $recebido[] = [$dados['contexto'], $dados['id'], $dados['tema']['nome']];
            if ($dados['id'] === 'dark') throw new RuntimeException('falhou');
            return $dados['id'] === 'meu-projeto:marca' ? ' Contraste baixo. ' : $recusa;
        }]]]]);
        self::assertSame(['ok' => false, 'erro' => 'recusado', 'detalhe' => 'Contraste baixo.'], aparencia_config_salvar(['padrao_site' => 'meu-projeto:marca']));
        self::assertSame([], $this->gravado());
        foreach ([['padrao_site' => 'meu-projeto:verao'], ['padrao' => 'dark'], ['padrao' => 'original'], ['padrao_site' => ''], ['ativa_site' => false]] as $config) {
            self::assertTrue(aparencia_config_salvar($config)['ok'], json_encode($config));
        }
        self::assertSame([['site', 'meu-projeto:marca', 'Marca'], ['site', 'meu-projeto:verao', 'Verao'], ['admin', 'dark', 'Dark']], $recebido, 'o caminho de volta não passa pelo filtro');
    }

    // ---------------------------------------------------------------- Prévia

    /** Abre a URL como o navegador faria. `$logado` é o que a sessão responde. @return array{bool, string, string} */
    private function abrir(string $url, int $logado = 7, array $cabecalhos = [], ?string $caminho = null, string $sessao = 'sessao-a', string $idioma = 'pt-br'): array
    {
        global $_GESTOR;
        $this->requisicao();
        $partes = parse_url($url);
        parse_str($partes['query'] ?? '', $_GET);
        $_GESTOR['session-id'] = $sessao;
        $_GESTOR['linguagem-codigo'] = $idioma;
        $GLOBALS['req430-logado'] = $logado;
        $GLOBALS['req430-consultas-sessao'] = 0;
        if (!function_exists('gestor_permissao_token')) {
            eval('function gestor_permissao_token(){ $GLOBALS["req430-consultas-sessao"]++; if(!$GLOBALS["req430-logado"]) return false; $GLOBALS["_GESTOR"]["usuario-id"] = (string)$GLOBALS["req430-logado"]; return true; }');
        }
        $servidor = $_SERVER;
        $_SERVER = $cabecalhos + ['HTTP_SEC_FETCH_DEST' => 'iframe', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'REQUEST_METHOD' => 'GET'] + $_SERVER;
        $valida = aparencia_site_previa_iniciar($caminho ?? rtrim(ltrim(rawurldecode($partes['path']), '/'), '/') . '/');
        $_SERVER = $servidor;
        [$pagina, $css] = $this->servir();
        return [$valida, $pagina, $css];
    }

    private function url(string $caminho = 'sobre/', string $tema = 'meu-projeto:verao'): string
    {
        $this->requisicao(7);
        $url = aparencia_site_previa_url($caminho, $tema);
        self::assertSame([], preg_grep('/^\s*(?:INSERT|UPDATE|DELETE|REPLACE)/i', $this->pdo->consultas));
        return $url;
    }

    public function testPreviaValidaMostraOTemaMesmoComAFlagDesligada(): void
    {
        foreach (['true', 'false'] as $env) {
            $_ENV['SITE_THEME_ENABLED'] = $env;
            $url = $this->url();
            self::assertMatchesRegularExpression('~^/sobre/\?c2f-site-previa=[\w-]+\.[a-f0-9]{64}$~D', $url);
            [$valida, $pagina, $css] = $this->abrir($url);
            self::assertTrue($valida);
            self::assertTrue($GLOBALS['_GESTOR']['site-toolbar-desabilitada']);
            self::assertStringContainsString('<html data-c2f-site-theme="meu-projeto:verao" data-c2f-site-previa="1"', $pagina);
            self::assertStringContainsString('#222222', $css);
            self::assertSame([], preg_grep('/^\s*(?:INSERT|UPDATE|DELETE|REPLACE)/i', $this->pdo->consultas));

            // Sem tema no token: a página como está, só marcada.
            [$valida, $pagina, $css] = $this->abrir($this->url('/', ''));
            self::assertSame([true, str_replace('<html', '<html data-c2f-site-previa="1"', self::LAYOUT), ''], [$valida, $pagina, $css]);
        }
        // A requisição seguinte, sem o token, não guarda nada da prévia.
        self::assertSame([false, self::LAYOUT, ''], $this->abrir('/sobre/'));
        self::assertArrayNotHasKey('site-toolbar-desabilitada', $GLOBALS['_GESTOR']);
    }

    public function testTokenQueNaoValeDeixaAPaginaNormal(): void
    {
        $url = $this->url();
        [$base, $token] = explode('c2f-site-previa=', $url);
        [$dados, $assinatura] = explode('.', $token);
        $trocar = static fn(string $de, string $para) => $base . 'c2f-site-previa=' . rtrim(strtr(base64_encode(str_replace($de, $para, base64_decode(strtr($dados, '-_', '+/')))), '+/', '-_'), '=') . '.' . $assinatura;
        $sem = [false, self::LAYOUT, ''];

        // Recusados antes de olhar a sessão.
        foreach ([
            'assinatura trocada' => [$base . 'c2f-site-previa=' . $dados . '.' . strrev($assinatura)],
            'tema trocado' => [$trocar('verao', 'marca')],
            'usuário trocado' => [$trocar('|7|', '|8|'), 8],
            'prazo esticado' => [$trocar('v1|', 'v1|9')],
            'lixo' => [$base . 'c2f-site-previa=abc'],
            'lista' => [$base . 'c2f-site-previa[]=abc'],
            'vazio' => [$base . 'c2f-site-previa='],
            'outro caminho' => [str_replace('/sobre/', '/contato/', $url)],
            'outra sessão' => [$url, 7, [], null, 'sessao-b'],
            'sem sessão' => [$url, 7, [], null, ''],
            'fora de iframe' => [$url, 7, ['HTTP_SEC_FETCH_DEST' => 'document']],
            'outra origem' => [$url, 7, ['HTTP_SEC_FETCH_SITE' => 'cross-site']],
            'mesmo site, outra origem' => [$url, 7, ['HTTP_SEC_FETCH_SITE' => 'same-site']],
            'navegador sem Sec-Fetch' => [$url, 7, ['HTTP_SEC_FETCH_DEST' => '', 'HTTP_SEC_FETCH_SITE' => '']],
            'envio de formulário' => [$url, 7, ['REQUEST_METHOD' => 'POST']],
        ] as $caso => $args) {
            self::assertSame($sem, $this->abrir(...$args), $caso);
            self::assertSame(0, $GLOBALS['req430-consultas-sessao'], $caso);
            self::assertArrayNotHasKey('site-toolbar-desabilitada', $GLOBALS['_GESTOR'], $caso);
        }
        // Íntegro, mas de quem não é o dono dele.
        self::assertSame($sem, $this->abrir($url, 0), 'visitante');
        self::assertSame($sem, $this->abrir($url, 8), 'outro usuário');
        self::assertTrue($this->abrir($url)[0], 'o original continua valendo');

        // Vencido: assinatura correta, prazo passado.
        $this->requisicao(7);
        $assinar = static fn(int $expira) => rtrim(strtr(base64_encode($d = "v1|$expira|7|meu-projeto:verao"), '+/', '-_'), '=') . '.' . aparencia_site_previa_assinar($d, 'sobre/');
        self::assertNull(aparencia_site_previa_validar($assinar(time()), 'sobre/'));
        self::assertSame(['usuario' => 7, 'tema' => 'meu-projeto:verao'], aparencia_site_previa_validar($assinar(time() + 5), 'sobre/'));
        self::assertSame(900, APARENCIA_SITE_PREVIA_VALIDADE);

        // Tema desativado depois de emitido: a página fica como está para todos.
        $this->tema('meu-projeto:verao', 'x', 'site', 'I');
        self::assertStringNotContainsString('data-c2f-site-theme', $this->abrir($url)[1]);
    }

    public function testEmissaoDaUrl(): void
    {
        global $_GESTOR, $_CONFIG;
        $this->requisicao(7);
        foreach (['https://exemplo.test/', '//exemplo.test/', '/a?b=1', 'a#b', 'a/../b/', 'a\\b', "a\nb", 'a b', 'javascript:x', '%2e%2e/'] as $caminho) {
            self::assertSame('', aparencia_site_previa_url($caminho), $caminho);
        }
        foreach (['nao:existe', 'dark', 'meu-projeto:painel'] as $tema) self::assertSame('', aparencia_site_previa_url('sobre/', $tema), $tema);
        self::assertStringStartsWith('/a/b%C3%A3/?', aparencia_site_previa_url('/a/bã', ''));
        self::assertTrue($this->abrir($this->url('a/bã/'))[0]);

        // Idioma e instalação em subpasta.
        $this->requisicao(7);
        $_GESTOR['url-raiz-sem-lang'] = '/loja/';
        $_GESTOR['url-raiz'] = '/loja/pt-br/';
        self::assertStringStartsWith('/loja/pt-br/sobre/?', aparencia_site_previa_url('sobre/'));
        self::assertStringStartsWith('/loja/en/sobre/?', $url = aparencia_site_previa_url('en/sobre/'));
        self::assertStringStartsWith('/loja/pt-br/?', aparencia_site_previa_url('/'));
        self::assertTrue($this->abrir($url, 7, [], 'sobre/', 'sessao-a', 'en')[0], 'o roteador entrega o caminho sem o idioma');

        $this->requisicao(0);
        self::assertSame('', aparencia_site_previa_url('sobre/'), 'visitante');
        $this->requisicao(7);
        $_GESTOR['distributed-context'] = ['x' => 1];
        self::assertSame('', aparencia_site_previa_url('sobre/'));
        $this->requisicao(7);
        $_CONFIG['usuario-hash-password'] = '';
        self::assertSame('', aparencia_site_previa_url('sobre/'), 'sem segredo não há token');
    }

    /** O token vale só no idioma em que o roteador vai abrir o endereço: explícito nele, no cookie ou o padrão. */
    public function testTokenValeSoNoIdiomaDaPagina(): void
    {
        global $_GESTOR, $_CONFIG;
        $_CONFIG['cookie-language'] = 'idioma';
        $_GESTOR['linguagem-padrao'] = 'pt-br';
        $valeEm = fn(string $url): array => array_values(array_filter(['pt-br', 'en'], fn($i) => $this->abrir($url, 7, [], 'sobre/', 'sessao-a', $i)[0]));
        $emitir = function (string $caminho, string $atual, ?string $cookie = null, bool $naUrl = false): string {
            $this->requisicao(7);
            $GLOBALS['_GESTOR']['linguagem-codigo'] = $atual;
            if ($cookie !== null) $_COOKIE['idioma'] = $cookie;
            if ($naUrl) [$GLOBALS['_GESTOR']['language-in-url'], $GLOBALS['_GESTOR']['url-raiz']] = [true, "/$atual/"];
            $url = aparencia_site_previa_url($caminho);
            unset($GLOBALS['_GESTOR']['language-in-url']);
            return $url;
        };
        foreach ([
            'idioma no caminho' => ['/en/sobre/', ['en'], 'en/sobre/', 'pt-br'],
            'o mesmo, pedido de uma página em inglês' => ['/en/sobre/', ['en'], 'en/sobre/', 'en', null, true],
            'padrão da instalação' => ['/sobre/', ['pt-br'], 'sobre/', 'pt-br'],
            'idioma do cookie' => ['/sobre/', ['en'], 'sobre/', 'en', 'en'],
            'cookie que não é idioma' => ['/sobre/', ['pt-br'], 'sobre/', 'pt-br', 'xx'],
            'idioma no endereço de quem pede' => ['/en/sobre/', ['en'], 'sobre/', 'en', 'pt-br', true],
            // AJAX de uma aba em inglês, com o cookie já trocado por outra aba: o endereço diz o idioma.
            'aba em outro idioma' => ['/en/sobre/', ['en'], 'sobre/', 'en', 'pt-br'],
            'aba em outro idioma, sem cookie' => ['/en/sobre/', ['en'], 'sobre/', 'en'],
        ] as $caso => $dados) {
            [$endereco, $idiomas] = $dados;
            $url = $emitir(...array_slice($dados, 2));
            self::assertStringStartsWith($endereco . '?', $url, $caso);
            self::assertSame($idiomas, $valeEm($url), $caso);
        }
    }

    public function testCabecalhosDeixamAbrirNaMesmaOrigemEMantemOResto(): void
    {
        global $_CONFIG;
        $csp = static function (array $security) use (&$_CONFIG): string {
            $_CONFIG['security'] = $security;
            $c = aparencia_site_previa_cabecalhos();
            self::assertSame(['Cache-Control: no-store', 'X-Robots-Tag: noindex, nofollow', 'X-Frame-Options: SAMEORIGIN'], array_slice($c, 0, 3));
            self::assertSame(["Content-Security-Policy: connect-src 'none'; form-action 'none'; worker-src 'none'"], array_slice($c, 4), 'cabeçalho próprio, qualquer que seja o da instalação');
            return $c[3];
        };
        self::assertSame("Content-Security-Policy: frame-ancestors 'self'", $csp([]));
        self::assertSame("Content-Security-Policy: default-src 'self'; img-src *; frame-ancestors 'self'", $csp(['csp' => "default-src 'self'; frame-ancestors 'none'; img-src *", 'x-frame-options' => 'DENY']));
        self::assertSame("Content-Security-Policy: frame-ancestors 'self'", $csp(['csp' => "default-src 'none'", 'csp-report-only' => true]), 'só de relatório não passa a bloquear');
    }

    // ---------------------------------------------------------------- Editbar

    private function carregarEditbar(): void
    {
        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php'));
        $codigo = "namespace Req430Editbar;\n";
        foreach (['gestor_pagina_layout', 'gestor_dashboard_toolbar_ativo', 'gestor_dashboard_toolbar'] as $funcao) {
            self::assertSame(1, preg_match('/^function ' . $funcao . '\(.*?^}$/ms', $fonte, $m), $funcao);
            $codigo .= $m[0] . "\n";
        }
        eval($codigo . <<<'PHP'
function gestor_usuario_perfil(){ return true; }
function gestor_permissao_token(){ return true; }
function gestor_permissao_modulo($x = true){ return true; }
function demo_ativo(){ return false; }
function gestor_acesso($operacao, $modulo){ return true; }
function banco_select($p){ return ['id' => 'sobre', 'publisher_id' => null]; }
function gestor_incluir_biblioteca($b){}
function gestor_modulos_dados($m){ return []; }
function gestor_modulo_asset_version($m){ return 'v'; }
function gestor_pagina_javascript_incluir($p){}
PHP);
        $barra = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.php');
        self::assertSame(1, preg_match('/^function dashboard_site_toolbar_escura\(\)\{.*?^\}/ms', $barra, $m));
        eval($m[0]);
        $GLOBALS['_GESTOR'] = array_merge($GLOBALS['_GESTOR'], ['usuario-preferencias-cache' => [7 => []], 'versao' => '1', 'variavel-global' => ['open' => '@[[', 'close' => ']]@'],
            'layout#id' => 'layout-publico', 'pagina#id' => 'sobre', 'pagina#titulo' => 'Sobre']);
    }

    /** Página pública de um administrador, na ordem do roteador. */
    private function paginaDoAdministrador(string $temaPainel, ?callable $antes = null): array
    {
        global $_GESTOR;
        $this->requisicao(7, '<main>conteúdo</main>');
        $_GESTOR['usuario-preferencias-cache'] = [7 => ['admin_appearance' => $temaPainel]];
        if ($antes) $antes();
        \Req430Editbar\gestor_pagina_layout(['layout' => self::LAYOUT]);
        \Req430Editbar\gestor_dashboard_toolbar(['caminho' => 'sobre/']);
        return $this->servir();
    }

    public function testTemaDoPainelETemaDoSiteNaoSeAlcancam(): void
    {
        global $_GESTOR;
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        $this->carregarEditbar();
        $this->configurar(['padrao_site' => 'meu-projeto:marca']);

        // Trocar o tema do painel não muda a página pública.
        $claro = $this->paginaDoAdministrador('light');
        self::assertStringContainsString('id="c2f-site-toolbar"', $claro[0]);
        self::assertStringContainsString('<html data-c2f-site-theme="meu-projeto:marca"', $claro[0]);
        self::assertStringNotContainsString('data-c2f-appearance', $claro[0] . $claro[1]);
        self::assertFalse(dashboard_site_toolbar_escura());
        self::assertSame($claro, $this->paginaDoAdministrador('dark'));
        self::assertTrue(dashboard_site_toolbar_escura());

        // Trocar o tema do site, mesmo por um escuro, muda só o tema: a barra é a mesma e segue o painel.
        $this->tema('meu-projeto:verao', 'html[data-c2f-site-theme="meu-projeto:verao"] { --c2fs-fundo: #000; color-scheme: dark; }');
        $this->configurar(['padrao_site' => 'meu-projeto:verao']);
        $escuro = $this->paginaDoAdministrador('light');
        self::assertSame($claro[0], str_replace(':verao', ':marca', $escuro[0]));
        self::assertStringContainsString('background:transparent;color-scheme:light;', $escuro[0], 'a barra não herda o esquema do site');
        self::assertFalse(dashboard_site_toolbar_escura());

        // O documento da barra é outro layout: sem a marca, o tema do site não chega a ele.
        foreach (['pt-br', 'en'] as $idioma) {
            $barra = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/layouts/layout-iframe-tailwindcss/layout-iframe-tailwindcss.html");
            $this->requisicao(7, $barra);
            self::assertSame([$barra, ''], $this->servir());
        }
    }

    public function testPreviaTiraABarraMesmoQueOGateJaTenhaSidoConsultado(): void
    {
        global $_GESTOR;
        $this->carregarEditbar();
        $pagina = $this->paginaDoAdministrador('light', static function () use (&$_GESTOR) {
            self::assertTrue(\Req430Editbar\gestor_dashboard_toolbar_ativo());
            $_GESTOR['aparencia-site-previa'] = ['usuario' => 7, 'tema' => 'meu-projeto:verao'];
            $_GESTOR['site-toolbar-desabilitada'] = true;
        })[0];
        foreach (['c2f-site-toolbar', 'c2f-page-content', 'c2f-layout-root', 'c2f-toolbar-ativa'] as $marca) self::assertStringNotContainsString($marca, $pagina);
        self::assertStringContainsString('data-c2f-site-previa="1"', $pagina);
    }

    /** O roteador valida o token antes do módulo e da montagem do layout, e emite o tema depois do painel e antes do CSS. */
    public function testOrdemNoRoteador(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $fonte = substr($fonte, (int)strpos($fonte, 'function gestor_roteador(){'));
        $anterior = 0;
        foreach (['aparencia_site_previa_iniciar($caminho)', 'require_once($module_path)', 'gestor_pagina_layout(Array(', "gestor_dashboard_toolbar(Array('caminho'",
            'gestor_pagina_aparencia();', 'gestor_pagina_aparencia_acesso();', 'gestor_pagina_aparencia_site();', 'gestor_pagina_css();'] as $trecho) {
            $posicao = strpos($fonte, $trecho);
            self::assertGreaterThan($anterior, $posicao, $trecho);
            $anterior = $posicao;
        }
    }
}

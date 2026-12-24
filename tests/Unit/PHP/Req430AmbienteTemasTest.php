<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-430: aba Temas de admin-environment, com o motor e o módulo reais sobre SQLite e um `.env` temporário. O filtro
 * `aparencias` / `padrao.recusar` é o único dublê.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req430AmbienteTemasTest extends TestCase
{
    private const ENV = "SITE_NAME=Site\n";

    private PDO $pdo;
    private string $dir;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        // `ao-conferir-tema` roda no meio do Salvar, com o `.env` travado e antes de o banco ser gravado.
        eval('function hook_apply_filters($ns, $evento, $valor, ...$args){ ($GLOBALS["ao-conferir-tema"] ?? static fn() => null)(); return $ns.$evento === "aparenciaspadrao.recusar" && $args[0]["id"] === "ficticio:marca" ? "Contraste baixo." : $valor; }');
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        $_GESTOR['assets-path'] = CONN2FLOW_GESTOR_ROOT . '/assets/';
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        foreach (['banco-sqlite', 'modelo', 'demo-sqlite-migrations'] as $b) require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$b.php";
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        require_once dirname(__DIR__, 2) . '/Fixtures/AmbienteFormulario.php';
        $_GESTOR['modulo-id'] = 'admin-environment';
        $GLOBALS['_CONFIG']['usuario-hash-password'] = 'segredo-de-teste';

        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req430-' . bin2hex(random_bytes(5));
        mkdir($this->dir . '/db/migrations', 0777, true);
        file_put_contents($this->dir . '/.env', self::ENV);
        $_GESTOR['AUTH_PATH_SERVER'] = $this->dir . '/';
        foreach ((array)glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_create_themes_tables.php') as $m) copy($m, $this->dir . '/db/migrations/' . basename($m));
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        ob_start();
        \Conn2Flow\Cli\Support\DemoSqlitePhinxAdapter::migrate($this->pdo, $this->dir);
        ob_end_clean();
        $this->pdo->exec('CREATE TABLE variaveis (id_variaveis INTEGER PRIMARY KEY, language TEXT, modulo TEXT, id TEXT, valor TEXT, tipo TEXT, grupo TEXT, user_modified INTEGER DEFAULT 0)');
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req430', 'host' => '', 'campos-nomes-cache-ativo' => true];
        foreach (['original', 'classic', 'light', 'dark'] as $id) $this->tema('core', $id, 'admin', (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css"));
        $this->tema('ficticio', 'marca', 'admin', 'html[data-c2f-appearance="ficticio:marca"] { --c2fc-fundo: #010203; }');

        foreach (json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.json'), true)['resources']['pt-br']['variables'] as $v) {
            $_GESTOR['variaveis']['admin-environment'][$v['id']] = $v['value'];
        }
        foreach (['ADMIN_APPEARANCE_ENABLED', 'ACCESS_APPEARANCE_ENABLED', 'SITE_THEME_ENABLED', 'ADMIN_APPEARANCE_DEFAULT', 'SITE_THEME_DEFAULT'] as $chave) unset($_ENV[$chave]);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        aparencia_cache_limpar();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['_BANCO']['conexao'], $this->pdo);
        foreach (glob($this->dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) if (is_file($f)) unlink($f);
        array_map('unlink', (array)glob($this->dir . '/db/migrations/*'));
        foreach (['/db/migrations', '/db', ''] as $d) @rmdir($this->dir . $d);
    }

    private function tema(string $owner, string $id, string $contexto, string $css): void
    {
        $this->pdo->prepare("INSERT INTO themes (owner, id, name, contexts, css, status) VALUES (?, ?, ?, ?, ?, 'A')")->execute([$owner, $id, ucfirst($id) . ' <b>', $contexto, $css]);
        aparencia_cache_limpar();
    }

    private function temasDoSite(): void
    {
        $this->tema('ficticio', 'vitrine', 'site', 'html[data-c2f-site-theme="ficticio:vitrine"] { --c2fs-primaria: #0a0b0c; --c2fs-fundo: #fefefe; }');
        $this->tema('ficticio', 'festa', 'site', 'html[data-c2f-site-theme="ficticio:festa"] { --c2fs-primaria: #1a1b1c; }');
    }

    private function config(?array $config): void
    {
        $this->pdo->exec('DELETE FROM variaveis');
        if ($config !== null) $this->pdo->prepare("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', ?)")->execute([json_encode($config)]);
        aparencia_cache_limpar();
    }

    private function gravada(): ?array
    {
        $valor = $this->pdo->query("SELECT valor FROM variaveis WHERE id='configuracao'")->fetchColumn();
        return $valor === false ? null : json_decode((string)$valor, true);
    }

    private function env(): string
    {
        return (string)file_get_contents($this->dir . '/.env');
    }

    /** O pedido como a tela o faz: só o que mudou, com as versões que ela mostrou (por padrão, as atuais). */
    private function salvar(array $post, ?array $versoes = null): array
    {
        aparencia_cache_limpar();
        $_POST = $_REQUEST = AmbienteFormulario::salvar($post, $versoes ?? admin_environment_versoes());
        $GLOBALS['_GESTOR']['ajax-json'] = [];
        admin_environment_ajax_salvar();
        return $GLOBALS['_GESTOR']['ajax-json'];
    }

    private static function texto(string $id): string
    {
        return $GLOBALS['_GESTOR']['variaveis']['admin-environment'][$id];
    }

    // ---------------------------------------------------------------- gravação

    public function testSemCamposDaAbaNadaDelaMuda(): void
    {
        $this->config(['ativa' => false, 'padrao' => 'dark', 'outra' => 1]);
        self::assertSame('success', $this->salvar(['site_name' => 'Novo'])['status']);
        self::assertSame("SITE_NAME=Novo\n", str_replace('"', '', $this->env()));
        self::assertSame(['ativa' => false, 'padrao' => 'dark', 'outra' => 1], $this->gravada());
    }

    public function testValoresIguaisAosEmUsoNaoGravamNada(): void
    {
        $this->temasDoSite();
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        // Desligado pelo banco com o .env ligado: a tela mostra desligado, e devolver "desligado" não mexe no .env.
        $this->config(['ativa' => false]);
        $r = $this->salvar(['admin_appearance_enabled' => 'false', 'access_appearance_enabled' => 'false', 'site_theme_enabled' => 'false', 'theme_admin_default' => 'original', 'theme_site_default' => '']);
        self::assertSame('success', $r['status']);
        self::assertSame(self::ENV, $this->env());
        self::assertSame(['ativa' => false], $this->gravada());
    }

    public function testInterruptoresVaoAoEnvEPadroesAoBanco(): void
    {
        $this->temasDoSite();
        $this->config(['desconhecida' => 'fica']);
        $r = $this->salvar(['admin_appearance_enabled' => 'true', 'access_appearance_enabled' => 'true', 'site_theme_enabled' => 'true', 'theme_admin_default' => 'dark', 'theme_site_default' => 'ficticio:vitrine']);
        self::assertSame(['success', self::texto('save-success')], [$r['status'], $r['message']]);
        self::assertSame(admin_environment_versoes()['temas'], $r['versions']['temas'], 'a tela recebe a versão nova da aba');
        self::assertSame(self::ENV . "ADMIN_APPEARANCE_ENABLED=true\nACCESS_APPEARANCE_ENABLED=true\nSITE_THEME_ENABLED=true\n", str_replace(["\r\n", '"'], ["\n", ''], $this->env()));
        self::assertSame(['desconhecida' => 'fica', 'padrao' => 'dark', 'padrao_site' => 'ficticio:vitrine'], $this->gravada());
        self::assertSame('ficticio:vitrine', admin_environment_temas_estado()['site']['padrao']);

        self::assertSame('success', $this->salvar(['theme_site_default' => ''])['status']);
        self::assertSame('', $this->gravada()['padrao_site']);
    }

    public function testLigarDevolveAoEnvOQueOBancoDesligava(): void
    {
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = $_ENV['SITE_THEME_ENABLED'] = 'true';
        $this->config(['ativa' => false, 'ativa_site' => false]);
        $estado = admin_environment_temas_estado();
        self::assertSame([false, true], [$estado['painel']['ligado'], $estado['painel']['banco-desliga']]);
        self::assertSame('success', $this->salvar(['admin_appearance_enabled' => 'true'])['status']);
        self::assertSame(['ativa' => null, 'ativa_site' => false], $this->gravada());
        self::assertSame('success', $this->salvar(['site_theme_enabled' => 'true'])['status']);
        self::assertSame(['ativa' => null, 'ativa_site' => null], $this->gravada());
        self::assertTrue(admin_environment_temas_estado()['painel']['ligado']);
    }

    public function testValorInvalidoOuDeOutroContextoRecusaTudo(): void
    {
        $this->temasDoSite();
        foreach ([
            [['admin_appearance_enabled' => '1'], 'themes-invalid'],
            [['theme_admin_default' => ''], 'themes-default-invalid'],
            [['theme_admin_default' => 'ficticio:vitrine'], 'themes-default-invalid'],
            [['theme_site_default' => 'dark'], 'themes-default-invalid'],
            [['theme_site_default' => "x' OR 1=1"], 'themes-default-invalid'],
        ] as [$campos, $erro]) {
            $r = $this->salvar(['site_name' => 'Novo'] + $campos);
            self::assertSame(['error', $erro, self::texto($erro)], [$r['status'], $r['code'] ?? null, $r['message']], json_encode($campos));
            self::assertSame([self::ENV, null], [$this->env(), $this->gravada()], json_encode($campos));
        }
        // Lista no lugar de texto nem chega à aba.
        foreach (['site_theme_enabled' => ['true'], 'theme_admin_default' => ['dark']] as $campo => $valor) {
            self::assertSame('FORMULARIO_INVALIDO', $this->salvar(['site_name' => 'Novo', $campo => $valor])['code']);
            self::assertSame([self::ENV, null], [$this->env(), $this->gravada()], $campo);
        }
    }

    /** A versão da aba cobre o `.env` e o banco: quem abriu a tela antes não desfaz a escolha de outra pessoa. */
    public function testTelaAntigaERecusadaQuandoOTemaMudouNoBancoOuNoEnv(): void
    {
        $antiga = admin_environment_versoes();
        self::assertSame('success', $this->salvar(['theme_admin_default' => 'dark'])['status']);
        $r = $this->salvar(['theme_admin_default' => 'light'], $antiga);
        self::assertSame(['FORMULARIO_OBSOLETO', ['temas']], [$r['code'], $r['sections']]);
        self::assertStringContainsString(self::texto('form-section-temas'), $r['message']);
        self::assertSame(['padrao' => 'dark'], $this->gravada());
        // Outra aba, com a mesma tela antiga, continua salvando.
        self::assertSame('success', $this->salvar(['site_name' => 'Novo'], $antiga)['status']);

        $antiga = admin_environment_versoes();
        self::assertSame('success', $this->salvar(['site_theme_enabled' => 'true'])['status']);
        self::assertSame('FORMULARIO_OBSOLETO', $this->salvar(['theme_admin_default' => 'light'], $antiga)['code']);
        self::assertSame(['padrao' => 'dark'], $this->gravada());
        self::assertStringNotContainsString('THEME_ADMIN_DEFAULT', $this->env(), 'a escolha vai ao banco, nunca ao .env');
    }

    public function testRecusaDoProjetoVoltaComOMotivoESemGravarOEnv(): void
    {
        $r = $this->salvar(['site_name' => 'Novo', 'theme_admin_default' => 'ficticio:marca']);
        self::assertSame(['status' => 'error', 'code' => 'themes-default-refused', 'message' => self::texto('themes-default-refused') . ' Contraste baixo.'], $r);
        self::assertSame([self::ENV, null], [$this->env(), $this->gravada()]);
    }

    public function testBancoQueFalhaNaoDeixaOEnvGravadoNemRespondeSucesso(): void
    {
        $this->pdo->exec("CREATE TRIGGER falha BEFORE INSERT ON variaveis BEGIN SELECT RAISE(ABORT, 'teste'); END");
        ob_start();
        $r = $this->salvar(['admin_appearance_enabled' => 'true', 'theme_admin_default' => 'dark']);
        ob_end_clean();
        self::assertSame(['status' => 'error', 'code' => 'themes-db-error', 'message' => self::texto('themes-db-error')], $r);
        self::assertSame(self::ENV, $this->env());
    }

    public function testEnvQueFalhaDesfazOBancoOuDizQueFicouPelaMetade(): void
    {
        $this->temasDoSite();
        // Uma pasta no lugar do arquivo: a troca do `.env` falha com o banco já gravado.
        $arquivo = $this->dir . '/.env';
        $falhar = function (array $campos) use ($arquivo): array {
            $chamado = 0;
            $GLOBALS['ao-conferir-tema'] = static function () use ($arquivo, &$chamado): void {
                if ($chamado++ === 0) { unlink($arquivo); mkdir($arquivo); }
            };
            $r = $this->salvar($campos);
            unset($GLOBALS['ao-conferir-tema']);
            self::assertGreaterThan(0, $chamado, 'o banco foi alcançado');
            rmdir($arquivo);
            file_put_contents($arquivo, self::ENV);
            return $r;
        };
        $erro = ['status' => 'error', 'message' => self::texto('save-error'), 'code' => 'ENV_WRITE_FAILED'];
        $this->config(['padrao' => 'light', 'outra' => 1]);
        self::assertSame($erro, $falhar(['admin_appearance_enabled' => 'true', 'theme_admin_default' => 'dark', 'theme_site_default' => 'ficticio:festa']));
        self::assertSame(['padrao' => 'light', 'outra' => 1], $this->gravada());

        // O anterior já não existe, ou hoje seria recusado pelo filtro: volta do mesmo jeito.
        foreach (['ficticio:sumiu', 'ficticio:marca'] as $anterior) {
            $this->config(['padrao' => $anterior]);
            self::assertSame($erro, $falhar(['admin_appearance_enabled' => 'true', 'theme_admin_default' => 'dark']));
            self::assertSame(['padrao' => $anterior], $this->gravada());
        }

        // Outra pessoa gravou entre o banco e o .env: a escolha dela fica, e a resposta manda conferir.
        $this->config(['padrao' => 'light']);
        $this->pdo->exec("CREATE TRIGGER outra AFTER UPDATE ON variaveis WHEN NEW.valor LIKE '%dark%' BEGIN UPDATE variaveis SET valor='{\"padrao\":\"classic\"}'; END");
        self::assertSame(array_replace($erro, ['message' => self::texto('themes-partial-error')]), $falhar(['admin_appearance_enabled' => 'true', 'theme_admin_default' => 'dark']));
        self::assertSame(['padrao' => 'classic'], $this->gravada());
    }

    /** O padrão gravado saiu de uso. A tela mostra o que vale e deixa fixá-lo; sem isso, ele voltaria sozinho. */
    public function testPadraoForaDeUsoApareceEPodeSerSubstituidoPeloQueVale(): void
    {
        $this->temasDoSite();
        $_ENV['SITE_THEME_ENABLED'] = $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        $situacao = fn(string $id, string $status) => $this->pdo->prepare('UPDATE themes SET status=? WHERE id=?')->execute([$status, $id]);
        $marcados = static fn(DOMXPath $x, string $grupo): array => [
            $x->evaluate("string(//*[@data-tema-grupo='$grupo']/@data-tema-inicial)"), $x->query("//*[@name='$grupo'][@checked]")->length,
            $x->evaluate("string(//*[@name='$grupo'][ancestor::label//*[@data-tema-situacao][not(contains(concat(' ', @class, ' '), ' hidden '))]]/@value)")];

        // Desativado (site) e recusado pela validação (painel).
        $gravado = ['padrao' => 'ficticio:marca', 'padrao_site' => 'ficticio:vitrine'];
        $this->config($gravado);
        $situacao('vitrine', 'I');
        $this->pdo->exec("UPDATE themes SET css='body { color: red }' WHERE id='marca'");
        foreach (['pt-br', 'en'] as $idioma) {
            $x = $this->tela($idioma);
            foreach (['temas-site' => ['theme_site_default', 'ficticio:vitrine', ''], 'temas-painel' => ['theme_admin_default', 'ficticio:marca', 'original']] as $parte => [$grupo, $sumido, $vale]) {
                self::assertFalse(self::oculto($x, "$parte-obsoleto"), $parte);
                self::assertStringContainsString($sumido, $x->evaluate("string(//*[@id='$parte-obsoleto'])"));
                self::assertSame([$sumido, 0, $vale], $marcados($x, $grupo));
            }
        }
        // Quem salva sem mexer na aba não grava nada dela.
        self::assertSame('success', $this->salvar(['site_name' => 'Novo'])['status']);
        self::assertSame($gravado, $this->gravada());

        self::assertSame('success', $this->salvar(['theme_site_default' => '', 'theme_admin_default' => 'original'])['status']);
        self::assertSame(['padrao' => 'original', 'padrao_site' => ''], $this->gravada());
        $situacao('vitrine', 'A');
        aparencia_cache_limpar();
        self::assertSame('', aparencia_site_padrao(), 'o tema voltou e o site não muda');
        $x = $this->tela();
        self::assertSame([true, true], [self::oculto($x, 'temas-site-obsoleto'), self::oculto($x, 'temas-painel-obsoleto')]);
        self::assertSame(['', 1, ''], $marcados($x, 'theme_site_default'));

        // O mesmo com o padrão que vem do .env; sem nada definido não há o que avisar.
        $this->config(null);
        self::assertSame([null, null], array_column(array_intersect_key(admin_environment_temas_estado(), ['painel' => 1, 'site' => 1]), 'obsoleto'));
        $_ENV['SITE_THEME_DEFAULT'] = 'ficticio:sumiu';
        self::assertSame(['', 'ficticio:sumiu'], [admin_environment_temas_estado()['site']['padrao'], admin_environment_temas_estado()['site']['obsoleto']]);
        self::assertSame('success', $this->salvar(['theme_site_default' => ''])['status']);
        self::assertSame(['padrao_site' => ''], $this->gravada());
    }

    public function testSalvarSoEmPostEComAcesso(): void
    {
        self::assertTrue(admin_environment_ajax_metodo_recusado('salvar', 'GET'));
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->salvar(['admin_appearance_enabled' => 'true']);
        self::assertSame(self::ENV, $this->env());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        eval('function gestor_acesso($operacao){ return false; }');
        self::assertSame(self::texto('msg-access-denied'), $this->salvar(['admin_appearance_enabled' => 'true', 'theme_admin_default' => 'dark'])['message']);
        self::assertSame([self::ENV, null], [$this->env(), $this->gravada()]);
    }

    // ---------------------------------------------------------------- tela

    private function tela(string $idioma = 'pt-br'): DOMXPath
    {
        aparencia_cache_limpar();
        $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/admin-environment/resources/$idioma/pages/admin-environment/admin-environment.html");
        $html = admin_environment_temas_pagina($html, admin_environment_temas_estado());
        self::assertDoesNotMatchRegularExpression('/#tema(s)?-|<!-- temas-/', $html);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        return new DOMXPath($dom);
    }

    private static function oculto(DOMXPath $x, string $id): bool
    {
        return str_contains(' ' . $x->evaluate("string(//*[@id='$id']/@class)") . ' ', ' hidden ');
    }

    public function testTelaComMotorDesligadoESemTemaDoSite(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $x = $this->tela($idioma);
            self::assertSame(5, $x->query("//*[@name='theme_admin_default']")->length);
            self::assertSame('original', $x->evaluate("string(//*[@name='theme_admin_default'][@checked]/@value)"));
            // Sem tema de site a única opção é o visual do projeto, e a nota explica.
            self::assertSame(1, $x->query("//*[@name='theme_site_default']")->length);
            self::assertSame(['', 1], [$x->evaluate("string(//*[@name='theme_site_default']/@value)"), $x->query("//*[@name='theme_site_default'][@checked]")->length]);
            self::assertStringContainsString('themes-site-empty', $x->evaluate("string(//*[@id='temas-site'])"));
            self::assertStringNotContainsString('themes-panel-empty', $x->evaluate("string(//*[@id='temas-painel'])"));
            self::assertSame(0, $x->query("//*[@id='form-temas']//input[@type='checkbox'][@checked]")->length);
            foreach (['temas-painel-desligado' => false, 'temas-site-desligado' => false, 'temas-acesso-nota' => false, 'temas-painel-banco' => true, 'temas-site-banco' => true] as $id => $oculto) {
                self::assertSame($oculto, self::oculto($x, $id), $id);
            }
        }
    }

    public function testTelaMostraEstadoDoBancoCartoesECoresDoTema(): void
    {
        $this->temasDoSite();
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = $_ENV['SITE_THEME_ENABLED'] = 'true';
        $_ENV['SITE_THEME_DEFAULT'] = 'ficticio:festa';
        $this->config(['ativa_site' => false, 'padrao' => 'ficticio:marca']);
        $x = $this->tela();
        foreach (['temas-painel-desligado' => true, 'temas-acesso-nota' => true, 'temas-painel-banco' => true, 'temas-site-desligado' => false, 'temas-site-banco' => false] as $id => $oculto) {
            self::assertSame($oculto, self::oculto($x, $id), $id);
        }
        self::assertSame(['', 'ficticio:festa', 'ficticio:vitrine'], array_map(fn($n) => $n->nodeValue, iterator_to_array($x->query("//*[@name='theme_site_default']/@value"))));
        self::assertSame(['ficticio:festa', 'ficticio:marca'], [$x->evaluate("string(//*[@data-tema-grupo='theme_site_default']/@data-tema-inicial)"), $x->evaluate("string(//*[@name='theme_admin_default'][@checked]/@value)")]);
        self::assertSame(0, $x->query("//*[@id='temas-site']//b")->length, 'O nome do tema sai escapado.');
        $estilo = fn(string $id): string => $x->evaluate("string(//input[@value='$id']/ancestor::label//*[@data-aparencia-miniatura]/@style)");
        self::assertSame('--mini-fundo:#fefefe;--mini-acao:#0a0b0c;', $estilo('ficticio:vitrine'));
        self::assertStringContainsString('--mini-fundo:#010203;', $estilo('ficticio:marca'));
        self::assertStringContainsString('--mini-fundo:#0b1120;', $estilo('dark'));
        self::assertStringContainsString('--mini-acao:#0284c7;', $estilo('original'));
        self::assertSame(2, $x->query("//*[@data-tema-situacao][not(contains(concat(' ', @class, ' '), ' hidden '))]")->length);
    }

    /** REQ-438: nome de tema é texto livre e a página ainda passa pela troca de variáveis. */
    public function testNomeDeTemaNaoMontaMarcadorDeVariavel(): void
    {
        global $_GESTOR;
        $nome = '@[[usuario#email]]@ @[ [x]';
        $this->temasDoSite();
        $this->pdo->prepare('UPDATE themes SET name = ? WHERE id = ?')->execute([$nome, 'vitrine']);
        aparencia_cache_limpar();
        $modelo = '<!-- temas-site-cartao < --><i v="#tema-id#">#tema-nome#</i><!-- temas-site-cartao > -->'
            . '<!-- temas-painel-cartao < --><!-- temas-painel-cartao > -->';
        $saida = admin_environment_temas_pagina($modelo, admin_environment_temas_estado());
        self::assertStringNotContainsString('[', $saida);
        self::assertStringContainsString('<i v="ficticio:vitrine">@&#91;&#91;usuario#email]]@ @&#91; &#91;x]</i>', $saida);
        self::assertStringContainsString($nome, html_entity_decode($saida, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function testPaginaAntigaSemAAbaSaiIgual(): void
    {
        self::assertSame('<p>x</p>', admin_environment_temas_pagina('<p>x</p>', admin_environment_temas_estado()));
    }

    public function testVariaveisDosDoisIdiomas(): void
    {
        $dados = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.json'), true)['resources'];
        $ids = [];
        foreach (['pt-br', 'en'] as $idioma) {
            $valores = array_column($dados[$idioma]['variables'], 'value', 'id');
            $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/admin-environment/resources/$idioma/pages/admin-environment/admin-environment.html");
            $aba = substr($html, strpos($html, '<!-- Tab: Temas (REQ-430) -->'));
            $aba = substr($aba, 0, strpos($aba, '</form>'));
            preg_match_all('/@\[\[([\w-]+)\]\]@/', $aba, $usadas);
            foreach ($usadas[1] as $id) self::assertNotSame('', $valores[$id] ?? '', "$idioma: $id");
            $ids[$idioma] = [$usadas[1], array_values(preg_grep('/^themes-/', array_keys($valores)))];
            $textos[$idioma] = array_intersect_key($valores, array_flip($ids[$idioma][1]));
        }
        self::assertSame($ids['pt-br'], $ids['en']);
        self::assertSame([], array_intersect_assoc($textos['pt-br'], $textos['en']));
        self::assertSame(['Temas', 'Themes'], [$textos['pt-br']['themes-tab'], $textos['en']['themes-tab']]);
    }
}

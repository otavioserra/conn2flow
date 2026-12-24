<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-373: resolução, página, endpoints e contagem de consultas sobre SQLite em memória, com as bibliotecas reais.
 * Temas e projeto são fictícios. Processo separado: carrega o módulo do perfil e funções extraídas do dashboard.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req373AparenciaRuntimeTest extends TestCase
{
    /** Conexão que guarda cada consulta em `consultas`. */
    private PDO $pdo;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        foreach (['banco-sqlite', 'modelo', 'interface', 'seguranca', 'admin-topbar', 'modulo-distribuido'] as $b) {
            require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$b.php";
        }
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

        $this->pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO {
            public array $consultas = [];
            public function query(string $sql, ?int $modo = null, mixed ...$args): PDOStatement|false
            {
                $this->consultas[] = $sql;
                $sql = str_replace('NOW()', 'CURRENT_TIMESTAMP', $sql);
                return parent::query($sql, $modo, ...$args);
            }
        };
        $this->pdo->exec('CREATE TABLE usuarios_preferencias (id_usuarios_preferencias INTEGER PRIMARY KEY, id_usuarios INTEGER, chave TEXT, valor TEXT, data_modificacao TEXT, UNIQUE(id_usuarios, chave))');
        $this->pdo->exec('CREATE TABLE variaveis (id_variaveis INTEGER PRIMARY KEY, modulo TEXT, grupo TEXT, id TEXT, valor TEXT)');
        $this->pdo->exec("CREATE TABLE themes (id_themes INTEGER PRIMARY KEY, owner TEXT, id TEXT, name TEXT, contexts TEXT DEFAULT 'admin', css TEXT, status TEXT DEFAULT 'A', project TEXT)");
        $this->pdo->exec("CREATE TABLE themes_languages (id_themes_languages INTEGER PRIMARY KEY, owner TEXT, language TEXT, id TEXT, name TEXT, css TEXT, status TEXT DEFAULT 'A', project TEXT)");
        $css = static fn (string $id, string $v): string => 'html[data-c2f-appearance="' . $id . '"] { --' . aparencia_prefixo($id) . 'x: ' . $v . '; } /* nota */';
        $ins = $this->pdo->prepare('INSERT INTO themes (owner, id, name, css, project) VALUES (?, ?, ?, ?, ?)');
        $ins->execute(['core', 'original', 'Original', null, null]);
        $ins->execute(['core', 'classic', 'Classic', $css('classic', 'classico'), null]);
        $ins->execute(['ficticio', 'marca', 'Brand', $css('ficticio:marca', 'marca') . ' html[data-c2f-appearance="ficticio:marca"] .tema-ficticio--marca-selo { color: red; }', 'site-ficticio']);
        $ins->execute(['ficticio', 'invasor', 'Invasor', 'body { display: none }', 'site-ficticio']);
        $ins = $this->pdo->prepare('INSERT INTO themes_languages (owner, language, id, name, css, project) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute(['core', 'pt-br', 'classic', 'Clássico', null, null]);
        $ins->execute(['ficticio', 'en', 'natal', 'Holiday', $css('ficticio:natal', 'natal'), 'site-ficticio']);

        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req373', 'host' => '', 'campos-nomes-cache-ativo' => true];
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT']);
        $_POST = $_GET = $_REQUEST = [];
        $_GESTOR['ajax'] = false;
        $_GESTOR['bibliotecas-dados'] = ['interface' => ['interface.php']];
        $_GESTOR['session-id'] = 'sessao-de-teste';
        $_GESTOR['session-accessed-clean'] = true; // sem a limpeza sorteada (1 em 51) de sessões
        $_GESTOR['modulo-id'] = 'dashboard';
        $_GESTOR['variaveis']['_global_'] = ['topbar-save-error' => 'nao-salvou-atalhos', 'topbar-appearance-error' => 'nao-salvou-aparencia'];
        $_GESTOR['perfil-usuario-ambiente'] = [
            'usuario' => static fn () => !empty($GLOBALS['_GESTOR']['usuario-id']) ? ['id_usuarios' => $GLOBALS['_GESTOR']['usuario-id']] : null,
            'texto' => static fn ($id) => 'txt:' . $id,
        ];
        $this->requisicao(7);
    }

    /** Começa outra requisição: nada do que foi guardado em memória na anterior continua valendo. */
    private function requisicao(int $usuario, string $idioma = 'pt-br', string $layout = 'layout-administrativo-tailwind', bool $marca = true): void
    {
        global $_GESTOR;
        unset($_GESTOR['aparencias-cache'], $_GESTOR['aparencias-config'], $_GESTOR['aparencia-aplicada'], $_GESTOR['aparencia-apos-layout'], $_GESTOR['css-fim'], $_GESTOR['usuario-preferencias-cache'],
            $_GESTOR['usuario-preferencias-schema'], $_GESTOR['ajax-json'], $_GESTOR['distributed-context'], $_GESTOR['distributed-frame']);
        banco_campos_nomes_limpar_cache();
        http_response_code(200);
        $_GESTOR['usuario-id'] = $usuario;
        $_GESTOR['linguagem-codigo'] = $idioma;
        $_GESTOR['layout#id'] = $layout;
        $_GESTOR['controles-incluidos'] = true;
        $_GESTOR['pagina'] = '<!DOCTYPE html><html lang="pt-br"' . ($marca ? ' data-c2f-aparencias="1"' : '') . '><head><!-- pagina#css --></head><body>x</body></html>';
        $this->pdo->consultas = [];
    }

    private function gravar(int $usuario, string $chave, string $valor): void
    {
        $this->pdo->prepare('REPLACE INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (?, ?, ?)')->execute([$usuario, $chave, $valor]);
    }

    /** @return array<string, string> */
    private function preferencias(int $usuario = 7): array
    {
        $s = $this->pdo->prepare('SELECT chave, valor FROM usuarios_preferencias WHERE id_usuarios=? ORDER BY chave');
        $s->execute([$usuario]);
        return $s->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function pagina(): array
    {
        gestor_pagina_aparencia();
        return [$GLOBALS['_GESTOR']['pagina'], $GLOBALS['_GESTOR']['css-fim'] ?? []];
    }

    private function topbar(string $opcao, array $post, string $metodo = 'POST'): array
    {
        global $_GESTOR;
        $_SERVER['REQUEST_METHOD'] = $metodo;
        $_POST = $metodo === 'POST' ? $post : [];
        $_REQUEST = $post;
        $_GESTOR['ajax-opcao'] = $opcao;
        unset($_GESTOR['ajax-json']);
        http_response_code(200);
        admin_topbar_ajax();
        return [http_response_code(), $_GESTOR['ajax-json']];
    }

    // ---------------------------------------------------------------- página

    public function testPaginaRecebeAtributoEUmaFolhaComTodosOsTemasHabilitados(): void
    {
        $this->gravar(7, 'admin_appearance', 'classic');
        [$html, $css] = $this->pagina();
        self::assertStringContainsString('<html data-c2f-appearance="classic" lang="pt-br" data-c2f-aparencias="1">', $html);
        self::assertCount(1, $css);
        self::assertStringStartsWith('<style data-c2f-css-role="appearance">', $css[0]);
        self::assertSame(1, substr_count($css[0], '</style>'));
        self::assertStringContainsString('x: classico', $css[0]);
        self::assertStringContainsString('.tema-ficticio--marca-selo', $css[0]);
        self::assertStringNotContainsString('display: none', $css[0], 'tema invasivo fica de fora');
        self::assertSame($css[0], gestor_html_higienizar($css[0]), 'a limpeza final não tem o que tirar');
        self::assertStringNotContainsString('natal', $css[0], 'tema de outro idioma fica de fora');
        self::assertSame([$html, $css], $this->pagina(), 'idempotente');
    }

    public function testAtributoSubstituiODoLayoutEEscapa(): void
    {
        $html = aparencia_html_aplicar('<HTML data-c2f-appearance=\'velho\' class="a">', 'x"><script>', $ok);
        self::assertTrue($ok);
        self::assertSame('<HTML data-c2f-appearance="x&quot;&gt;&lt;script&gt;" class="a">', $html);
        aparencia_html_aplicar('<div>sem raiz</div>', 'classic', $ok);
        self::assertFalse($ok);
    }

    public function testFlagDesligadaNaoMudaNadaNemConsulta(): void
    {
        $this->gravar(7, 'admin_appearance', 'classic');
        foreach (['false', '0', '', null] as $flag) {
            $this->requisicao(7);
            if ($flag === null) unset($_ENV['ADMIN_APPEARANCE_ENABLED']);
            else $_ENV['ADMIN_APPEARANCE_ENABLED'] = $flag;
            $antes = $GLOBALS['_GESTOR']['pagina'];
            self::assertSame([$antes, []], $this->pagina());
            self::assertNull(aparencia_estado());
            self::assertSame([], $this->pdo->consultas);
            self::assertArrayNotHasKey('admin_appearance', usuario_preferencias_catalogo());
            self::assertFalse(usuario_preferencia_salvar('admin_appearance', 'original'));
        }
        self::assertSame(['admin_appearance' => 'classic'], $this->preferencias(), 'desligar não apaga a escolha');
    }

    public function testForaDoPainelAnonimoOuDistribuidoNadaMuda(): void
    {
        $casos = [
            'anônimo' => ['usuario-id', 0],
            'página sem os controles do painel' => ['controles-incluidos', false],
            'moldura distribuída' => ['distributed-context', ['delegado' => true]],
            'frame distribuído' => ['distributed-frame', ['tipo' => 'panel']],
        ];
        foreach ($casos as $nome => [$chave, $valor]) {
            $this->requisicao(7);
            $GLOBALS['_GESTOR'][$chave] = $valor;
            $antes = $GLOBALS['_GESTOR']['pagina'];
            self::assertSame([$antes, []], $this->pagina(), $nome);
            self::assertSame([], $this->pdo->consultas, $nome);
        }
    }

    /** Projeto que sobrescreve o layout com uma cópia anterior aos temas: mesmo ID, sem a marca no <html>. */
    public function testLayoutSemAMarcaSegueComoSempre(): void
    {
        global $_GESTOR;
        $this->gravar(7, 'admin_appearance', 'classic');
        $this->requisicao(7, 'pt-br', 'layout-administrativo-tailwind', false);
        // Marca no corpo da página não conta: vale só a tag <html> do layout.
        $_GESTOR['pagina'] = str_replace('x</body>', '<div data-c2f-aparencias="1">x</div></body>', $_GESTOR['pagina']);
        $antes = $_GESTOR['pagina'];
        self::assertNull(aparencia_pagina_estado());
        self::assertSame([$antes, []], $this->pagina());
        self::assertArrayNotHasKey('aparencia-aplicada', $_GESTOR, 'sem isto o menu usa bg-slate-800 text-white');
        self::assertSame([], $this->pdo->consultas);
        foreach (['data-c2f-aparencias="0"', 'data-c2f-aparencias', 'data-c2f-aparencias="10"', 'x-data-c2f-aparencias="1"'] as $a) self::assertFalse(aparencia_html_suportado("<html $a>"), $a);
        foreach (['data-c2f-aparencias="1"', "data-c2f-aparencias='1'", 'lang="x" data-c2f-aparencias=1'] as $a) self::assertTrue(aparencia_html_suportado("<html $a>"), $a);
        // O endpoint não tem página: segue valendo catálogo e flag.
        self::assertSame(200, $this->topbar('admin-topbar-aparencia', ['aparencia' => 'original'])[0]);
        foreach (['pt-br', 'en'] as $l) {
            $layout = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$l/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.html");
            self::assertTrue(aparencia_html_suportado($layout), $l);
        }
    }

    public function testTopbarSoRecebeOSeletorNaPaginaElegivel(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/admin-topbar.php');
        self::assertStringContainsString("\$aparencia = aparencia_pagina_estado((int)\$usuario['id_usuarios']);", $fonte);
        $esperado = ['original', 'original', ['original', 'classic', 'ficticio:marca']];
        $estado = aparencia_pagina_estado(7);
        self::assertSame($esperado, [$estado['atual'], $estado['padrao'], array_column($estado['opcoes'], 'id')]);
        self::assertSame(aparencia_estado(7), $estado);
    }

    public function testTabelaAusenteMantemOPainelAtual(): void
    {
        $this->gravar(7, 'admin_appearance', 'classic');
        foreach (['themes_languages', 'themes'] as $tabela) {
            $this->pdo->exec("DROP TABLE $tabela");
            $this->requisicao(7);
            $antes = $GLOBALS['_GESTOR']['pagina'];
            self::assertSame([$antes, []], $this->pagina());
            self::assertSame([503, ['status' => 'Erro', 'message' => 'nao-salvou-aparencia']], $this->topbar('admin-topbar-aparencia', ['aparencia' => 'original']));
        }
        self::assertSame(['admin_appearance' => 'classic'], $this->preferencias());
    }

    public function testTabelaDePreferenciasAusenteFicaNoPadraoENaoGrava(): void
    {
        $this->pdo->exec('DROP TABLE usuarios_preferencias');
        $this->requisicao(7);
        self::assertStringContainsString('data-c2f-appearance="original"', $this->pagina()[0]);
        self::assertSame(503, $this->topbar('admin-topbar-aparencia', ['aparencia' => 'classic'])[0]);
    }

    // ---------------------------------------------------------------- resolução

    public function testFallbackDePreferenciaPadraoDoProjetoEOriginalSemRegravar(): void
    {
        $atual = function (string $idioma = 'pt-br'): string {
            $this->requisicao(7, $idioma);
            return (string)aparencia_estado()['atual'];
        };
        self::assertSame('original', $atual());
        foreach (['nao-existe', 'ficticio:invasor', 'light', '"><script>'] as $invalido) {
            $this->gravar(7, 'admin_appearance', $invalido);
            $_ENV['ADMIN_APPEARANCE_DEFAULT'] = 'ficticio:marca';
            self::assertSame('ficticio:marca', $atual(), $invalido);
            self::assertSame('original', usuario_preferencia_obter('admin_appearance'), $invalido);
            $_ENV['ADMIN_APPEARANCE_DEFAULT'] = 'nao-existe';
            self::assertSame('original', $atual(), $invalido);
            self::assertSame(['admin_appearance' => $invalido], $this->preferencias(), 'a leitura não regrava');
        }
        // Tema só de `en`: vale em en, cai no padrão em pt-br e volta sozinho.
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT']);
        $this->gravar(7, 'admin_appearance', 'ficticio:natal');
        self::assertSame(['original', 'ficticio:natal', 'original', 'ficticio:natal'], [$atual('pt-br'), $atual('en'), $atual('pt-br'), $atual('en')]);
    }

    public function testCacheDaRequisicaoNaoMisturaIdiomaNemUsuario(): void
    {
        $this->gravar(7, 'admin_appearance', 'classic');
        $this->gravar(8, 'admin_appearance', 'ficticio:marca');
        // Mesmo processo, sem limpar nada entre as leituras.
        self::assertSame('Clássico', aparencia_catalogo('pt-br')['classic']['nome']);
        self::assertSame('Classic', aparencia_catalogo('en')['classic']['nome']);
        self::assertArrayNotHasKey('ficticio:natal', aparencia_catalogo('pt-br'));
        self::assertSame(['classic', 'ficticio:marca', 'original'], [aparencia_estado(7)['atual'], aparencia_estado(8)['atual'], aparencia_estado(9)['atual']]);
        self::assertNull(aparencia_estado(0));
    }

    public function testDuasContasGravamELeemSoAPropriaEscolha(): void
    {
        self::assertSame(200, $this->topbar('admin-topbar-aparencia', ['aparencia' => 'classic', 'id_usuarios' => '8', 'usuario-id' => '8'])[0]);
        $this->requisicao(8);
        self::assertStringContainsString('data-c2f-appearance="original"', $this->pagina()[0]);
        self::assertSame(200, $this->topbar('admin-topbar-aparencia', ['aparencia' => 'ficticio:marca'])[0]);
        $this->requisicao(7);
        self::assertStringContainsString('data-c2f-appearance="classic"', $this->pagina()[0]);
        self::assertSame([['admin_appearance' => 'classic'], ['admin_appearance' => 'ficticio:marca']], [$this->preferencias(7), $this->preferencias(8)]);
    }

    // ---------------------------------------------------------------- consultas

    public function testUmaConsultaDeTemasPorRequisicaoENenhumaPorCartao(): void
    {
        $this->gravar(7, 'admin_appearance', 'classic');
        $this->requisicao(7);
        // Ordem real da página: movimento reduzido lê as preferências, depois topbar e aparência.
        usuario_preferencia_obter('ui_reduzir_animacoes', '0');
        self::assertCount(3, $this->pdo->consultas, 'SHOW COLUMNS, preferências e a configuração da instalação (REQ-427)');
        for ($i = 0; $i < 30; $i++) {
            admin_topbar_largura_conteudo(7);
            aparencia_estado();
        }
        $this->pagina();
        self::assertCount(4, $this->pdo->consultas, 'só o catálogo a mais');
        self::assertCount(1, preg_grep('/FROM variaveis/', $this->pdo->consultas));
        self::assertCount(1, preg_grep('/FROM themes/', $this->pdo->consultas));

        // Com a flag desligada a largura deixa de ter SELECT próprio.
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        $this->requisicao(7);
        usuario_preferencia_obter('ui_reduzir_animacoes', '0');
        admin_topbar_largura_conteudo(7);
        $this->pagina();
        self::assertCount(2, $this->pdo->consultas);
        self::assertSame([], preg_grep('/themes|admin_appearance|variaveis/', $this->pdo->consultas));
    }

    /** Folhas reais do Core: Claro e Escuro somam bytes à folha única, sem consulta a mais. */
    public function testClaroEEscuroNaoAcrescentamConsulta(): void
    {
        $medir = function (string ...$ids): array {
            $this->pdo->exec("DELETE FROM themes_languages; DELETE FROM themes WHERE id<>'original'");
            foreach ($ids as $id) {
                $this->pdo->prepare("INSERT INTO themes (owner, id, name, css) VALUES ('core', ?, ?, ?)")
                    ->execute([$id, $id, file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css")]);
            }
            $this->gravar(7, 'admin_appearance', end($ids));
            $this->requisicao(7);
            usuario_preferencia_obter('ui_reduzir_animacoes', '0');
            [$html, $css] = $this->pagina();
            self::assertStringContainsString('data-c2f-appearance="' . end($ids) . '"', $html);
            return [count($this->pdo->consultas), $css];
        };
        [$sem, $folhaSem] = $medir('classic');
        [$com, $folhaCom] = $medir('classic', 'light');
        [$quatro, $folhaQuatro] = $medir('classic', 'light', 'dark');
        self::assertSame([4, 4, 4], [$sem, $com, $quatro], 'colunas, configuração, preferências e catálogo');
        self::assertSame([1, 1], [count($folhaCom), count($folhaQuatro)]);
        self::assertGreaterThan(strlen($folhaSem[0]), strlen($folhaCom[0]));
        self::assertGreaterThan(strlen($folhaCom[0]), strlen($folhaQuatro[0]));
        self::assertStringContainsString('@media screen', $folhaQuatro[0], 'a folha do Escuro chega inteira');
    }

    // ---------------------------------------------------------------- topbar

    public function testTopbarGravaAparenciaEMantemARespostaDaLargura(): void
    {
        self::assertSame([200, ['status' => 'Ok', 'data' => ['aparencia' => 'classic']]], $this->topbar('admin-topbar-aparencia', ['aparencia' => 'classic']));
        self::assertSame('classic', aparencia_estado()['atual']);
        self::assertSame([200, ['status' => 'Ok', 'data' => ['larguraConteudo' => 'full']]], $this->topbar('admin-topbar-largura', ['largura' => 'full']));
        self::assertSame('full', admin_topbar_largura_conteudo(7));
        foreach (['', ' full', 'x', ['full'], null] as $v) self::assertSame(400, $this->topbar('admin-topbar-largura', ['largura' => $v])[0]);
        self::assertSame(['admin_appearance' => 'classic', 'admin_content_width' => 'full'], $this->preferencias());
    }

    public function testTopbarRecusaSemGravar(): void
    {
        $erro = ['status' => 'Erro', 'message' => 'nao-salvou-aparencia'];
        foreach (['nao-existe', 'ficticio:invasor', 'ficticio:natal', 'CLASSIC', ' classic', '', ['classic'], null] as $valor) {
            self::assertSame([400, $erro], $this->topbar('admin-topbar-aparencia', ['aparencia' => $valor]), (string)json_encode($valor));
        }
        self::assertSame([405, $erro], $this->topbar('admin-topbar-aparencia', ['aparencia' => 'classic'], 'GET'));
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        self::assertSame([503, $erro], $this->topbar('admin-topbar-aparencia', ['aparencia' => 'classic']));
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        $this->requisicao(0);
        self::assertSame([401, $erro], $this->topbar('admin-topbar-aparencia', ['aparencia' => 'classic']));
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM usuarios_preferencias')->fetchColumn());
    }

    public function testPostSemCsrfValidoParaAntesDoRoteador(): void
    {
        global $_GESTOR, $_CONFIG;
        $_CONFIG['cookie-authname'] = '_teste_auth';
        $_COOKIE['_teste_auth'] = 'sessao';
        $_GESTOR['caminho'] = ['dashboard'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        $_POST = $_REQUEST = ['ajax' => 'sim', 'ajaxOpcao' => 'admin-topbar-aparencia', 'aparencia' => 'classic'];
        self::assertFalse(seguranca_csrf_requisicao_validar());

        $gestor = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $inicio = substr($gestor, (int)strpos($gestor, 'function gestor_start()'));
        self::assertLessThan(strpos($inicio, 'gestor_roteador();'), strpos($inicio, 'seguranca_csrf_requisicao_validar()'));
        self::assertStringContainsString("strpos((string)\$_GESTOR['ajax-opcao'], 'admin-topbar-') === 0", $gestor);
    }

    // ---------------------------------------------------------------- perfil

    private function perfil(array $post): array
    {
        global $_GESTOR;
        $_POST = $post;
        unset($_GESTOR['ajax-json']);
        http_response_code(200);
        perfil_usuario_ajax_preferencia_salvar();
        return [http_response_code(), $_GESTOR['ajax-json']['status'], $_GESTOR['ajax-json']['message'], $_GESTOR['ajax-json']['valor'] ?? null];
    }

    public function testPerfilUsaOMesmoCaminhoESoAceitaAChaveComAFlagLigada(): void
    {
        $GLOBALS['_GESTOR']['perfil-usuario-ambiente']['preferencias-permitidas'] = static fn () => ['admin_content_width', 'admin_appearance'];
        self::assertSame([200, 'success', 'txt:prefs-saved', 'ficticio:marca'], $this->perfil(['chave' => 'admin_appearance', 'valor' => 'ficticio:marca']));
        self::assertSame([400, 'error', 'txt:prefs-error', null], $this->perfil(['chave' => 'admin_appearance', 'valor' => 'nao-existe']));
        self::assertSame([400, 'error', 'txt:prefs-error', null], $this->perfil(['chave' => 'fora_do_catalogo', 'valor' => '1']));
        self::assertSame([403, 'error', 'txt:prefs-not-allowed', null], $this->perfil(['chave' => 'editbar_ativa', 'valor' => '0']));
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        self::assertSame([400, 'error', 'txt:prefs-error', null], $this->perfil(['chave' => 'admin_appearance', 'valor' => 'classic']));
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        $this->requisicao(0);
        self::assertSame(401, $this->perfil(['chave' => 'admin_appearance', 'valor' => 'classic'])[0]);
        self::assertSame(['admin_appearance' => 'ficticio:marca'], $this->preferencias());

        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringContainsString("if(aparencia_ativa()) \$permitidas[] = USUARIO_APARENCIA_CHAVE;", $fonte);
        self::assertTrue(perfil_usuario_ajax_metodo_recusar('GET'));
    }

    public function testBlocoDoPerfilListaOsTemasOuSaiInteiro(): void
    {
        global $_GESTOR;
        $modelo = 'a<!-- pref-aparencia < --><s data-atual="#aparencia-atual#" data-padrao="#aparencia-padrao#">'
            . '<!-- pref-aparencia-opcao < --><o v="#aparencia-id#" #aparencia-selecionada#>#aparencia-nome#</o><!-- pref-aparencia-opcao > --></s>'
            . '<!-- pref-aparencia-cartao < --><i #aparencia-marcada#>#aparencia-nome#</i><!-- pref-aparencia-cartao > --><!-- pref-aparencia > -->b';
        $this->pdo->exec("UPDATE themes SET name='<b>Marca</b>' WHERE id='marca'");
        $this->gravar(7, 'admin_appearance', 'classic');
        $h = '<html data-c2f-aparencias="1">';
        $_GESTOR['pagina'] = $h . $modelo;
        perfil_usuario_editar_aparencia(7);
        self::assertSame($h . 'a<s data-atual="classic" data-padrao="original"><o v="original" >Original</o><o v="classic" selected>Clássico</o>'
            . '<o v="ficticio:marca" >&lt;b&gt;Marca&lt;/b&gt;</o></s><i >Original</i><i checked>Clássico</i><i >&lt;b&gt;Marca&lt;/b&gt;</i>b', $_GESTOR['pagina']);

        // REQ-438: o nome é texto livre e a página ainda passa pela troca de variáveis.
        $this->pdo->exec("UPDATE themes SET name='@[[usuario#email]]@ @[' WHERE id='marca'");
        aparencia_cache_limpar();
        $_GESTOR['pagina'] = $h . $modelo;
        perfil_usuario_editar_aparencia(7);
        self::assertStringNotContainsString('[', $_GESTOR['pagina']);
        self::assertSame(2, substr_count($_GESTOR['pagina'], '>@&#91;&#91;usuario#email]]@ @&#91;<'));
        $this->pdo->exec("UPDATE themes SET name='<b>Marca</b>' WHERE id='marca'");
        aparencia_cache_limpar();

        // Ordem real: o módulo monta a página, o layout entra depois e o bloco é resolvido em gestor_pagina_aparencia().
        $_GESTOR['pagina'] = str_replace('x</body>', $modelo . '</body>', '<html data-c2f-aparencias="1"><body>x</body></html>');
        $_GESTOR['aparencia-apos-layout'][] = static function () { perfil_usuario_editar_aparencia(7); };
        [$html] = $this->pagina();
        self::assertStringContainsString('<s data-atual="classic"', $html);
        self::assertStringContainsString('<html data-c2f-appearance="classic"', $html);
        self::assertArrayNotHasKey('aparencia-apos-layout', $_GESTOR);
        self::assertStringContainsString("\$_GESTOR['aparencia-apos-layout'][] = function() use (\$id_usuarios){ perfil_usuario_editar_aparencia(\$id_usuarios); };",
            (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php'));

        $_GESTOR['pagina'] = $modelo; // layout sem a marca
        perfil_usuario_editar_aparencia(7);
        self::assertSame('ab', $_GESTOR['pagina']);
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        $_GESTOR['pagina'] = $h . $modelo;
        $_GESTOR['aparencia-apos-layout'][] = static function () { perfil_usuario_editar_aparencia(7); };
        self::assertSame($h . 'ab', $this->pagina()[0], 'com a flag desligada o bloco também sai');
        $_GESTOR['pagina'] = 'página ainda sem o bloco';
        perfil_usuario_editar_aparencia(7);
        self::assertSame('página ainda sem o bloco', $_GESTOR['pagina']);
    }

    // ---------------------------------------------------------------- dashboard

    /** Endpoint e gravador reais do Dashboard; só a permissão de widgets é simulada (`$GLOBALS['req373_widgets']`). */
    private function carregarDashboard(bool $administra = true): void
    {
        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.php'));
        foreach (['dashboard_preferencias_obter', 'dashboard_preferencias_salvar', 'dashboard_ajax_preferencia_salvar'] as $funcao) {
            $inicio = strpos($fonte, "function $funcao(");
            self::assertNotFalse($inicio);
            eval(substr($fonte, $inicio, strpos($fonte, "\n}\n", $inicio) + 2 - $inicio));
        }
        eval('function dashboard_widgets_pode_administrar(){ return $GLOBALS["req373_widgets"]; }'
            . 'function dashboard_widgets_negar(){ $GLOBALS["_GESTOR"]["ajax-json"] = ["status" => "negado"]; }');
        $GLOBALS['req373_widgets'] = $administra;
    }

    private function enviarAoDashboard(string $chave, mixed $valor): string
    {
        $_REQUEST = $valor === null ? ['chave' => $chave] : ['chave' => $chave, 'valor' => $valor];
        unset($GLOBALS['_GESTOR']['ajax-json']);
        dashboard_ajax_preferencia_salvar();
        return $GLOBALS['_GESTOR']['ajax-json']['status'];
    }

    public function testDashboardRecusaChaveReservadaEDesconhecidaPeloEndpointEPelaFuncao(): void
    {
        $this->carregarDashboard();
        $reservadas = ['admin_appearance', 'ADMIN_Appearance', 'admín_appearance', "admin_appearance\u{200B}", "admin_\nappearance", 'admin_content_width',
            'editbar_ativa', 'EDITBAR_ativa', 'avatar_usar_gravatar', 'ui_reduzir_animacoes'];
        // Variações de uma chave do painel também: a coluna as igualaria à chave certa, e `DASHBOARD_WIDGETS_*` fugiria da permissão.
        $desconhecidas = ['qualquer_coisa', 'dashboard_', 'dashboard_inventada', 'dashboard_widgets_ordem', 'dashboard_densidade_2', 'xdashboard_densidade',
            'DASHBOARD_WIDGETS_LAYOUT', 'Dashboard_densidade', 'dashboard-densidade', 'avatar_gravatar_verificacao', '0', "dashboard_densidade' OR '1'='1", 'dashboard_densidáde'];
        foreach (['true', 'false'] as $flag) {
            $_ENV['ADMIN_APPEARANCE_ENABLED'] = $flag;
            $this->requisicao(7);
            foreach ($reservadas as $chave) self::assertTrue(usuario_preferencia_chave_reservada($chave), "$flag $chave");
            foreach (array_merge($reservadas, $desconhecidas) as $chave) {
                self::assertSame('error', $this->enviarAoDashboard($chave, 'classic'), "$flag $chave");
                self::assertFalse(dashboard_preferencias_salvar($chave, 'classic'), "$flag $chave");
            }
            foreach ([['dashboard_densidade'], null, 0, true, '', "dashboard_densidade\n", ' dashboard_densidade'] as $chave) {
                self::assertFalse(dashboard_preferencias_salvar($chave, 'g'));
            }
            self::assertSame('error', $this->enviarAoDashboard('', 'g'));
            // Ligado, a lista de chaves aceitas depende da configuração da instalação: a única leitura.
            self::assertSame([], preg_grep('/FROM variaveis/', $this->pdo->consultas, PREG_GREP_INVERT), 'recusa antes de ler ou gravar preferência');
            self::assertCount($flag === 'true' ? 1 : 0, $this->pdo->consultas);
        }
        self::assertSame([], $this->preferencias());
    }

    public function testDashboardGravaTodasAsChavesDoPainelEMantemOsValores(): void
    {
        $this->carregarDashboard();
        $valores = [
            'dashboard_aba_ativa' => 'dashboard-tab-widgets', 'dashboard_cards_order' => '["a","b"]', 'dashboard_densidade' => 'g',
            'dashboard_widgets_fonte' => 'perfil', 'dashboard_widgets_layout' => '[{"id":"w","nome":"Ação"}]', 'dashboard_widgets_modo' => 'lousa',
            'dashboard_widgets_primeiro' => '1', 'dashboard_widgets_salvos' => '[]',
        ];
        self::assertSame(array_keys($valores), usuario_preferencias_dashboard());
        foreach (['true', 'false'] as $flag) {
            $_ENV['ADMIN_APPEARANCE_ENABLED'] = $flag;
            $this->pdo->exec('DELETE FROM usuarios_preferencias');
            $this->requisicao(7);
            foreach ($valores as $chave => $valor) {
                self::assertFalse(usuario_preferencia_chave_reservada($chave));
                self::assertSame('Ok', $this->enviarAoDashboard($chave, 'antes'));
                self::assertSame('Ok', $this->enviarAoDashboard($chave, $valor), "$flag $chave");
                self::assertEquals(json_decode($valor, true) ?? $valor, dashboard_preferencias_obter($chave));
            }
            self::assertSame($valores, $this->preferencias());
            // Valor malformado: a restrição é de chave, o valor segue gravado como texto e quem lê confere.
            foreach (['{quebrado', '', null] as $valor) {
                self::assertSame('Ok', $this->enviarAoDashboard('dashboard_densidade', $valor));
                self::assertSame((string)$valor, $this->preferencias()['dashboard_densidade']);
            }
            self::assertSame('Ok', $this->enviarAoDashboard('dashboard_cards_order', ['a']));
            self::assertSame('["a"]', $this->preferencias()['dashboard_cards_order']);
        }
        // O que já estava gravado com outra chave continua legível.
        $this->gravar(7, 'chave_antiga', '"valor"');
        self::assertSame('valor', dashboard_preferencias_obter('chave_antiga'));
    }

    public function testDashboardSemPermissaoDeWidgetsOuSemSessaoNaoGrava(): void
    {
        $this->carregarDashboard(false);
        foreach (usuario_preferencias_dashboard() as $chave) {
            self::assertSame(str_starts_with($chave, 'dashboard_widgets_') ? 'negado' : 'Ok', $this->enviarAoDashboard($chave, 'g'), $chave);
        }
        self::assertSame(['dashboard_aba_ativa', 'dashboard_cards_order', 'dashboard_densidade'], array_keys($this->preferencias()));
        $this->requisicao(0);
        self::assertSame('error', $this->enviarAoDashboard('dashboard_densidade', 'g'));
        self::assertSame([], $this->pdo->consultas);
    }

    public function testListaDoDashboardCobreExatamenteOQueOScriptEnvia(): void
    {
        foreach (['dashboard.js', 'dashboard.min.js'] as $arquivo) {
            $js = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/' . $arquivo);
            // No minificado os nomes locais mudam: vale toda chamada de dois argumentos com uma chave do painel.
            preg_match_all('/\w+\(\s*[\'"](dashboard_[a-z_]+)[\'"]\s*,/', $js, $m);
            $locais = ['dashboard_widgets_editing']; // sessionStorage
            $enviadas = array_values(array_diff(array_unique($m[1]), $locais));
            sort($enviadas);
            self::assertSame(usuario_preferencias_dashboard(), $enviadas, $arquivo);
        }
    }

    /**
     * Integração com a REQ-371: ela traz USUARIO_GRAVATAR_CHAVE e a própria versão de usuario_preferencia_chave_reservada().
     * O merge pode deixar as duas funções sem acusar conflito, e só a primeira seria definida: tem de restar uma, com as
     * duas reservas.
     */
    public function testReservasDaAparenciaEDoGravatarSomamNaIntegracao(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario-preferencias.php');
        self::assertSame(1, substr_count($fonte, 'function usuario_preferencia_chave_reservada('), 'função repetida: juntar as reservas em uma só');
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        self::assertTrue(usuario_preferencia_chave_reservada('admin_appearance'), 'reserva da REQ-373 perdida');
        if (defined('USUARIO_GRAVATAR_CHAVE')) {
            self::assertTrue(usuario_preferencia_chave_reservada(strtoupper(USUARIO_GRAVATAR_CHAVE)), 'reserva da REQ-371 perdida');
        }
    }

    // ---------------------------------------------------------------- roteiro

    public function testGestorChamaDepoisDaTopbarEAntesDoCssERealceDoMenuSegueAFlag(): void
    {
        $gestor = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $topbar = (int)strpos($gestor, "str_replace('@[[admin-topbar]]@'");
        $aparencia = strpos($gestor, 'gestor_pagina_aparencia();');
        self::assertLessThan($aparencia, $topbar);
        self::assertLessThan(strpos($gestor, 'gestor_pagina_css();', $topbar), $aparencia);
        self::assertSame(1, substr_count($gestor, 'gestor_pagina_aparencia();'));
        // A topbar já encontra o layout na página, e o menu é montado depois do atributo.
        self::assertLessThan($topbar, strpos($gestor, 'gestor_pagina_layout(Array('));
        self::assertLessThan(strpos($gestor, 'gestor_pagina_variaveis();', $topbar), $aparencia);
        self::assertMatchesRegularExpression('/!empty\(\$_GESTOR\[\'aparencia-aplicada\'\]\)\s*\? \' bg-\[var\(--c2fc-lateral-ativo\)\] '
            . 'text-\[var\(--c2fc-lateral-ativo-texto\)\]\' : \' bg-slate-800 text-white\'/', $gestor);
    }
}

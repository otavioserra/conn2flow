<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-427: trava do .env, configuração da instalação, herança na página, miniatura e endereço de emergência, com as
 * bibliotecas reais sobre SQLite. As tabelas de temas vêm da migration e os 4 temas do Core, dos arquivos do repositório.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req427AparenciaMotorTest extends TestCase
{
    private const NOITE = 'html[data-c2f-appearance="meu-projeto:noite"] { color-scheme: dark; --tema-meu-projeto--noite-base: dark; --c2fc-fundo: #010203; --c2fc-superficie: var(--tema-meu-projeto--noite-sup);'
        . ' --tema-meu-projeto--noite-sup: #151e30; --c2fc-acao: #fc3; --c2fc-tx-4: #aabbcc; --c2fc-lateral-alca: color-mix(in srgb, red, blue); }';

    private PDO $pdo;
    private string $dir;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        foreach (['banco-sqlite', 'modelo', 'interface', 'seguranca', 'admin-topbar', 'modulo-distribuido', 'demo-sqlite-migrations'] as $b) {
            require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$b.php";
        }
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req427-' . bin2hex(random_bytes(5));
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
        $ins->execute(['meu-projeto', 'noite', 'Noite', self::NOITE]);

        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req427', 'host' => '', 'campos-nomes-cache-ativo' => true];
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT']);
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

    private function requisicao(int $usuario = 7, string $modulo = 'dashboard', array $get = []): void
    {
        global $_GESTOR;
        unset($_GESTOR['aparencias-cache'], $_GESTOR['aparencias-bases-cache'], $_GESTOR['aparencias-config'],
            $_GESTOR['aparencia-aplicada'], $_GESTOR['css-fim'], $_GESTOR['usuario-preferencias-cache'], $_GESTOR['usuario-preferencias-schema'], $_GESTOR['distributed-context']);
        $_GET = $get;
        $_GESTOR['usuario-id'] = $usuario;
        $_GESTOR['modulo'] = $modulo;
        $_GESTOR['linguagem-codigo'] = 'pt-br';
        $_GESTOR['controles-incluidos'] = true;
        $_GESTOR['pagina'] = '<html data-c2f-aparencias="1"><head></head><body>x</body></html>';
        $this->pdo->consultas = [];
    }

    private function configurar(?array $config): void
    {
        $this->pdo->exec('DELETE FROM variaveis');
        if ($config !== null) $this->pdo->prepare("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', ?)")->execute([json_encode($config)]);
        $this->requisicao();
    }

    private function escolher(int $usuario, string $tema): void
    {
        $this->pdo->exec("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES ($usuario, 'admin_appearance', '$tema')");
    }

    private function preferencias(): array
    {
        return $this->pdo->query('SELECT id_usuarios, valor FROM usuarios_preferencias')->fetchAll(PDO::FETCH_NUM);
    }

    // ---------------------------------------------------------------- .env e configuração da instalação

    public function testEnvDesligadoVenceTudoSemConsultaEComOMesmoHtml(): void
    {
        foreach ([null, ['ativa' => true, 'padrao' => 'dark']] as $config) {
            $this->configurar($config);
            $this->escolher($config === null ? 1 : 7, 'dark');
            foreach (['false', '', '0'] as $env) {
                $_ENV['ADMIN_APPEARANCE_ENABLED'] = $env;
                $this->requisicao(7, 'dashboard', ['aparencia-emergencia' => '1']);
                $antes = $GLOBALS['_GESTOR']['pagina'];
                self::assertFalse(aparencia_ativa());
                self::assertArrayNotHasKey('admin_appearance', usuario_preferencias_catalogo());
                self::assertSame([null, null, 'original', []], [aparencia_estado(), aparencia_pagina_estado(), aparencia_padrao(), aparencia_catalogo()]);
                gestor_pagina_aparencia();
                self::assertSame($antes, $GLOBALS['_GESTOR']['pagina']);
                self::assertArrayNotHasKey('css-fim', $GLOBALS['_GESTOR']);
                self::assertSame([], $this->pdo->consultas);
            }
        }
    }

    public function testConfiguracaoSoDesligaEValeParaQuemEstaAutenticado(): void
    {
        foreach ([null, ['ativa' => null], ['ativa' => true], ['ativa' => 'false'], ['ativa' => 0]] as $config) {
            $this->configurar($config);
            self::assertTrue(aparencia_ativa(), json_encode($config));
        }
        $this->configurar(['ativa' => false]);
        self::assertFalse(aparencia_ativa());
        aparencia_estado(); aparencia_ativa(); gestor_pagina_aparencia();
        self::assertCount(1, $this->pdo->consultas, 'uma leitura por requisição');
        self::assertArrayNotHasKey('css-fim', $GLOBALS['_GESTOR']);

        // Página pública com a barra do site: sem módulo, com usuário autenticado.
        $this->requisicao(7, '');
        self::assertFalse(aparencia_ativa());
        self::assertNull(aparencia_estado());
        self::assertCount(1, $this->pdo->consultas);

        // Visitante e canal distribuído seguem o .env, sem consulta.
        foreach ([[0, 'dashboard', null], [0, '', null], [7, 'dashboard', ['delegado' => true]]] as [$usuario, $modulo, $contexto]) {
            $this->requisicao($usuario, $modulo);
            if ($contexto !== null) $GLOBALS['_GESTOR']['distributed-context'] = $contexto;
            self::assertTrue(aparencia_ativa());
            self::assertSame([], $this->pdo->consultas);
        }
        // Sem a tabela ou com JSON estragado: como se não houvesse configuração.
        $this->configurar(null);
        $this->pdo->exec("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', '{x')");
        $this->requisicao();
        self::assertSame(['padrao' => null, 'ativa' => null], aparencia_config_obter());
        $this->pdo->exec('DROP TABLE variaveis');
        $this->requisicao();
        self::assertTrue(aparencia_ativa());
    }

    public function testPadraoDaInstalacaoDepoisEnvDepoisOriginal(): void
    {
        $_ENV['ADMIN_APPEARANCE_DEFAULT'] = 'classic';
        self::assertSame('classic', aparencia_estado(7)['atual']);
        $this->configurar(['padrao' => 'meu-projeto:noite']);
        self::assertSame(['meu-projeto:noite', 'meu-projeto:noite'], [aparencia_estado(7)['atual'], aparencia_estado(7)['padrao']]);
        $this->requisicao(7, '');
        self::assertSame('meu-projeto:noite', aparencia_estado()['atual'], 'também na barra do site');
        $this->requisicao();
        $this->escolher(8, 'light');
        self::assertSame('light', aparencia_estado(8)['atual'], 'quem escolheu continua com a escolha');

        $this->pdo->exec("UPDATE themes SET status='I' WHERE owner='meu-projeto'");
        $this->requisicao();
        self::assertSame('classic', aparencia_padrao(), 'padrão inativo cai no .env');
        $_ENV['ADMIN_APPEARANCE_DEFAULT'] = 'nao-existe';
        self::assertSame('original', aparencia_padrao());
    }

    // ---------------------------------------------------------------- endereço de emergência

    public function testEmergenciaAbreNoOriginalSoNaquelaRequisicaoSemGravar(): void
    {
        global $_GESTOR;
        $this->escolher(7, 'meu-projeto:noite');
        $antes = $this->preferencias();

        $this->requisicao(7, 'dashboard', ['aparencia-emergencia' => '1']);
        self::assertSame(['original', 'meu-projeto:noite'], [aparencia_estado()['atual'], aparencia_estado()['salva']]);
        gestor_pagina_aparencia();
        self::assertStringContainsString('<html data-c2f-aparencia-salva="meu-projeto:noite" data-c2f-appearance="original"', $_GESTOR['pagina']);
        self::assertStringContainsString('--c2fc-fundo: #010203;', $_GESTOR['css-fim'][0], 'os temas continuam na página para a troca');
        self::assertSame([], preg_grep('/^\s*(?:INSERT|UPDATE|DELETE|REPLACE)/i', $this->pdo->consultas));
        self::assertSame($antes, $this->preferencias());

        foreach ([[], ['aparencia-emergencia' => '0'], ['aparencia-emergencia' => ''], ['aparencia-emergencia' => ['1']], ['aparencia-emergencia' => 'original']] as $get) {
            $this->requisicao(7, 'dashboard', $get);
            self::assertArrayNotHasKey('salva', aparencia_estado());
            gestor_pagina_aparencia();
            self::assertStringContainsString('<html data-c2f-appearance="meu-projeto:noite"', $_GESTOR['pagina'], json_encode($get));
        }
    }

    public function testEmergenciaNaoValeSemUsuarioAutenticado(): void
    {
        $this->requisicao(0, 'dashboard', ['aparencia-emergencia' => '1']);
        $antes = $GLOBALS['_GESTOR']['pagina'];
        self::assertNull(aparencia_estado());
        gestor_pagina_aparencia();
        self::assertSame($antes, $GLOBALS['_GESTOR']['pagina']);
    }

    // ---------------------------------------------------------------- página

    public function testPaginaLevaABaseAoTema(): void
    {
        gestor_pagina_aparencia();
        $folha = $GLOBALS['_GESTOR']['css-fim'][0];
        self::assertStringContainsString('html:is([data-c2f-appearance="dark"], [data-c2f-appearance="meu-projeto:noite"]) .c2fc-selo-ativo', $folha);
        self::assertStringContainsString('--c2fc-fundo: #010203;', $folha);
        self::assertSame($folha, gestor_html_higienizar($folha));

        // Base fora do catálogo: as regras dela ainda chegam ao tema, e só a ele.
        $this->pdo->exec("UPDATE themes SET status='I' WHERE owner='core' AND id='dark'");
        $this->requisicao();
        gestor_pagina_aparencia();
        $folha = $GLOBALS['_GESTOR']['css-fim'][0];
        self::assertStringContainsString('html[data-c2f-appearance="meu-projeto:noite"] .c2fc-selo-ativo', $folha);
        self::assertStringNotContainsString('data-c2f-appearance="dark"', $folha);
        // Folha clara do conteúdo do autor: a regra do controles.css chega ao herdeiro mesmo assim, na camada base.
        self::assertStringContainsString("@layer base {\n@media screen {\nhtml[data-c2f-appearance=\"meu-projeto:noite\"] [data-c2f-area-tema=\"nao\"]", $folha);
    }

    public function testMiniaturaUsaAsCoresDoTemaENaoMudaOsDoCore(): void
    {
        global $_GESTOR;
        // Fundo, ação e texto do tema; superfície por variável própria; o que ele não define (ou não se converte) é o do Original.
        self::assertSame('--mini-fundo:#010203;--mini-superficie:#151e30;--mini-borda:' . aparencia_papeis_padrao()['--c2fc-borda-base'] . ';--mini-lateral:#0f172b;',
            implode('', array_slice(preg_split('/(?<=;)/', aparencia_miniatura_estilo('meu-projeto:noite')), 0, 4)));
        self::assertStringContainsString('--mini-item:' . aparencia_papeis_padrao()['--c2fc-lateral-alca'] . ';', aparencia_miniatura_estilo('meu-projeto:noite'));
        self::assertStringEndsWith('--mini-texto:#aabbcc;--mini-acao:#fc3;', aparencia_miniatura_estilo('meu-projeto:noite'));
        foreach (['original', 'classic', 'light', 'dark', 'nao:existe'] as $id) self::assertSame('', aparencia_miniatura_estilo($id), $id);

        foreach (['pt-br', 'en'] as $l) {
            $html = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/perfil-usuario/resources/$l/pages/perfil-usuario/perfil-usuario.html"));
            self::assertSame(1, preg_match('/<!-- pref-aparencia < -->.*<!-- pref-aparencia > -->/s', $html, $m));
            $_GESTOR['pagina'] = '<html data-c2f-aparencias="1">' . $m[0];
            perfil_usuario_editar_aparencia(7);
            foreach (['original', 'classic', 'light', 'dark'] as $id) {
                self::assertStringContainsString("data-aparencia-miniatura data-tema=\"$id\"\n", $_GESTOR['pagina'], 'cartão do Core como antes');
            }
            self::assertStringContainsString('data-tema="meu-projeto:noite" style="--mini-fundo:#010203;', $_GESTOR['pagina']);
            self::assertSame(1, substr_count($_GESTOR['pagina'], ' style="'));
            self::assertStringNotContainsString('#aparencia-', $_GESTOR['pagina']);
        }
    }
}

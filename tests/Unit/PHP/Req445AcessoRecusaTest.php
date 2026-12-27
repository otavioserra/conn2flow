<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-445: tema nas telas de recusa (403) sem layout. A recusa é resposta de segurança: sem tema em uso, ou com qualquer erro,
 * o HTML sai como veio. O caminho completo (sessão, roteador, cabeçalhos) está em tests/E2E/req445-acesso.spec.js.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req445AcessoRecusaTest extends TestCase
{
    private const HTML = '<!DOCTYPE html>' . "\n" . '<html lang="pt-br">' . "\n" . '<head><title>x</title><style>body{color:#111}</style></head>' . "\n" . '<body><div class="c2f-box"><button>Voltar</button></div></body></html>';
    private PDO $pdo;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO, $_CONFIG;
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        foreach (['banco-sqlite', 'recursos', 'seguranca', 'usuario'] as $b) require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$b.php";
        $this->pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO {
            public array $consultas = [];
            public ?Throwable $falha = null;
            public ?Closure $aoConsultar = null;

            public function query(string $sql, ?int $modo = null, mixed ...$args): PDOStatement|false
            {
                $this->consultas[] = $sql;
                if ($this->falha) throw $this->falha;
                if ($this->aoConsultar) ($this->aoConsultar)();
                return parent::query($sql, $modo, ...$args);
            }
        };
        $this->pdo->exec('CREATE TABLE themes (owner TEXT, id TEXT, name TEXT, contexts TEXT, css TEXT, status TEXT, project TEXT);
            CREATE TABLE themes_languages (owner TEXT, language TEXT, id TEXT, name TEXT, css TEXT, status TEXT, project TEXT);
            CREATE TABLE usuarios_preferencias (id_usuarios INTEGER, chave TEXT, valor TEXT);
            CREATE TABLE variaveis (language TEXT, modulo TEXT, id TEXT, valor TEXT, tipo TEXT, grupo TEXT)');
        $ins = $this->pdo->prepare("INSERT INTO themes VALUES (?, ?, ?, 'admin', ?, 'A', NULL)");
        foreach (['original', 'classic', 'light', 'dark'] as $id) $ins->execute(['core', $id, ucfirst($id), self::tema($id)]);
        $ins->execute(['meu-projeto', 'marca', 'Marca', 'html[data-c2f-appearance="meu-projeto:marca"] { --c2fc-acao: #123456; }']);
        $ins->execute(['meu-projeto', 'hostil', 'Hostil', 'body { background: url(https://exemplo.test/x.png); }']);
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo, 'nome' => 'req445', 'host' => '', 'campos-nomes-cache-ativo' => true];
        $_CONFIG['cookie-access-appearance'] = '_C2FCAP_TESTE';
        $_CONFIG['cookie-authname'] = '_C2FCID_TESTE';
        $_GESTOR['assets-path'] = CONN2FLOW_GESTOR_ROOT . '/assets/';
        $_GESTOR['openssl-path'] = sys_get_temp_dir() . '/pasta-que-nao-existe/';
        $_GESTOR['url-raiz'] = $_GESTOR['url-raiz-sem-lang'] = '/';
        $_GESTOR['linguagem-codigo'] = 'pt-br';
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = $_ENV['ACCESS_APPEARANCE_ENABLED'] = 'true';
    }

    private static function tema(string $id): string
    {
        return str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css"));
    }

    private function recusar(mixed $cookie = null, ?int $conta = null, ?string $preferencia = null): string
    {
        global $_GESTOR;
        unset($_GESTOR['usuario-id'], $_GESTOR['aparencias-cache'], $_GESTOR['aparencias-config'], $_GESTOR['aparencias-pagina-cache'],
            $_GESTOR['usuario-preferencias-cache'], $_GESTOR['distributed-context'], $_GESTOR['distributed-frame']);
        if ($conta !== null) $_GESTOR['usuario-id'] = $conta;
        $this->pdo->exec('DELETE FROM usuarios_preferencias');
        if ($preferencia !== null) $this->pdo->prepare("INSERT INTO usuarios_preferencias VALUES (?, 'admin_appearance', ?)")->execute([$conta, $preferencia]);
        $_COOKIE = $cookie === null ? [] : ['_C2FCAP_TESTE' => $cookie];
        $this->pdo->consultas = [];
        return aparencia_recusa_html(self::HTML);
    }

    public function testVisitanteRecebeOTemaDaTelaDeEntrada(): void
    {
        foreach (['light' => '', 'dark' => 'acao-sobre'] as $id => $marca) {
            $html = $this->recusar($id);
            self::assertStringContainsString('<html data-c2f-recusa="' . $marca . '" data-c2f-appearance="' . $id . '" lang="pt-br">', $html);
            self::assertSame(1, preg_match('~<style data-c2f-css-role="appearance">(.*?)</style><link rel="stylesheet"[^>]*global/acesso-aparencia\.css[^>]*></head>~s', $html, $m));
            self::assertStringContainsString(aparencia_acesso_temas()[$id], $m[1]);
            self::assertStringNotContainsString('html[data-c2f-appearance="' . ($id === 'dark' ? 'light' : 'dark') . '"]', $m[1]);
        }
    }

    public function testVisitanteSegueAInstalacaoEOsTemasAtivos(): void
    {
        $this->configurar('{"padrao": "dark"}');
        self::assertSame(self::HTML, $this->recusar(), 'o padrão da instalação é do painel');
        self::assertStringContainsString('data-c2f-appearance="light"', $this->recusar('light'));
        $this->configurar('{"ativa": false}');
        self::assertSame(self::HTML, $this->recusar('dark'));
        $this->configurar(null);
        $this->pdo->exec("UPDATE themes SET status='I' WHERE id='dark'");
        self::assertSame(self::HTML, $this->recusar('dark'));
        self::assertStringContainsString('data-c2f-appearance="light"', $this->recusar('light'));
        $this->pdo->exec('DROP TABLE themes');
        self::assertSame(self::HTML, $this->recusar('light'));
    }

    private function configurar(?string $valor): void
    {
        $this->pdo->exec("DELETE FROM variaveis WHERE grupo='aparencias'");
        if ($valor !== null) $this->pdo->prepare("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', ?)")->execute([$valor]);
    }

    public function testCookieInvalidoOuOriginalSaiIgual(): void
    {
        foreach ([null, 'original', 'classic', 'meu-projeto:marca', 'DARK', "dark\n", '', '"><script>', ['dark']] as $valor) {
            self::assertSame(self::HTML, $this->recusar($valor));
            self::assertSame([], $this->pdo->consultas);
        }
    }

    public function testContaUsaAPropriaPreferenciaENuncaOCookie(): void
    {
        foreach (['classic', 'light', 'dark', 'meu-projeto:marca'] as $id) {
            $html = $this->recusar($id === 'light' ? 'dark' : 'light', 7, $id);
            self::assertStringContainsString('<html data-c2f-recusa="' . ($id === 'dark' ? 'acao-sobre' : '') . '" data-c2f-appearance="' . $id . '"', $html);
            self::assertStringContainsString('html[data-c2f-appearance="' . $id . '"]', $html);
            self::assertStringNotContainsString('exemplo.test', $html);
        }
        // Sem escolha, no Original, em tema que não existe ou recusado na validação: como sempre, mesmo com cookie de visitante.
        foreach ([null, 'original', 'nao-existe', 'meu-projeto:hostil'] as $valor) self::assertSame(self::HTML, $this->recusar('dark', 7, $valor));
    }

    public function testCadaFlagGovernaOSeuCaminho(): void
    {
        $_ENV['ACCESS_APPEARANCE_ENABLED'] = 'false';
        self::assertSame(self::HTML, $this->recusar('dark'));
        self::assertStringContainsString('data-c2f-appearance="dark"', $this->recusar(null, 7, 'dark'));
        $_ENV['ACCESS_APPEARANCE_ENABLED'] = 'true';
        foreach (['false', '', null] as $valor) {
            if ($valor === null) unset($_ENV['ADMIN_APPEARANCE_ENABLED']); else $_ENV['ADMIN_APPEARANCE_ENABLED'] = $valor;
            self::assertSame(self::HTML, $this->recusar('dark'));
            self::assertSame(self::HTML, $this->recusar(null, 7, 'dark'));
            self::assertSame([], $this->pdo->consultas);
        }
    }

    public function testInstalacaoDesligadaNoBancoEEmergenciaValemParaAConta(): void
    {
        $_GET['aparencia-emergencia'] = '1';
        self::assertSame(self::HTML, $this->recusar(null, 7, 'dark'));
        unset($_GET['aparencia-emergencia']);
        $this->pdo->exec("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('_sistema', 'aparencias', 'configuracao', '{\"ativa\": false}')");
        self::assertSame(self::HTML, $this->recusar(null, 7, 'dark'));
    }

    public function testErroAvisoOuHtmlInesperadoNaoAtrapalhamARecusa(): void
    {
        $niveis = ob_get_level();
        $this->recusar(null, 7, 'dark');
        unset($GLOBALS['_GESTOR']['aparencias-cache'], $GLOBALS['_GESTOR']['aparencias-config'], $GLOBALS['_GESTOR']['usuario-preferencias-cache']);
        $this->pdo->falha = new RuntimeException('banco fora do ar');
        self::assertSame(self::HTML, aparencia_recusa_html(self::HTML));
        unset($GLOBALS['_GESTOR']['usuario-id'], $GLOBALS['_GESTOR']['aparencias-config']);
        $_COOKIE = ['_C2FCAP_TESTE' => 'dark'];
        self::assertSame(self::HTML, aparencia_recusa_html(self::HTML), 'visitante');
        $this->pdo->falha = null;

        // Cookie de entrada sem sessão que o confirme (aqui nem a chave existe): segue como visitante e nada vai para a tela.
        $this->recusar('dark');
        foreach (['a.b.c', 'lixo', ['a.b.c']] as $jwt) {
            $_COOKIE['_C2FCID_TESTE'] = $jwt;
            self::assertStringContainsString('data-c2f-appearance="dark"', aparencia_recusa_html(self::HTML));
        }
        foreach (['', '<html>', '<p>sem documento</p>'] as $html) self::assertSame($html, aparencia_recusa_html($html));
        $this->expectOutputString('');
        self::assertSame($niveis, ob_get_level());
    }

    public function testCanalDistribuidoFicaDeFora(): void
    {
        foreach ([null, 7] as $conta) {
            $this->recusar('dark', $conta, $conta === null ? null : 'dark');
            self::assertNotSame(self::HTML, aparencia_recusa_html(self::HTML));
            foreach (['distributed-context', 'distributed-frame'] as $chave) {
                $GLOBALS['_GESTOR'][$chave] = ['x' => 1];
                $this->pdo->consultas = [];
                self::assertSame(self::HTML, aparencia_recusa_html(self::HTML));
                self::assertSame([], $this->pdo->consultas);
                unset($GLOBALS['_GESTOR'][$chave]);
            }
        }
    }

    /** O contador vira cabeçalho em desenvolvimento: os da recusa não podem mudar com o tema. */
    public function testContadorDeConsultasVoltaAoQueEra(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';
        foreach ([null, ['posts' => 2, 'cache_hits' => 3]] as $antes) {
            foreach ([null, 7] as $conta) {
                $GLOBALS['_BANCO']['distribuido-stats'] = $antes;
                $this->pdo->aoConsultar = static fn() => banco_distribuido_stats_somar('cache_hits', 1);
                self::assertNotSame(self::HTML, $this->recusar('dark', $conta, $conta === null ? null : 'dark'));
                self::assertSame($antes, $GLOBALS['_BANCO']['distribuido-stats']);
            }
        }
    }

    /** O branco do botão só dá lugar à cor do tema quando ele declara `--c2fc-acao-sobre`; as reservas são as do Original, da própria página. */
    public function testFolhaNaoTemCorPropria(): void
    {
        $folha = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/assets/global/acesso-aparencia.css');
        preg_match_all('/^html\[data-c2f-recusa[^{]*\{([^}]*)\}/m', $folha, $regras);
        self::assertCount(7, $regras[1]);
        preg_match_all('/var\((--c2fc-[\w-]+)\)/', implode('', $regras[1]), $usados);
        $html = $this->recusar(null, 7, 'meu-projeto:marca');
        foreach (array_diff(array_unique($usados[1]), ['--c2fc-acao-sobre']) as $papel) self::assertMatchesRegularExpression('/:root \{[^}]*' . $papel . ':/', $html, $papel);
    }
}

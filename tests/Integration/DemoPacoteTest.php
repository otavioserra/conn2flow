<?php
declare(strict_types=1);

use Conn2Flow\Cli\Support\DemoSqliteBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo-pacote.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo-snapshot.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once dirname(CONN2FLOW_GESTOR_ROOT) . '/cli/src/Support/DemoSqlitePhinxAdapter.php';
require_once dirname(CONN2FLOW_GESTOR_ROOT) . '/cli/src/Support/DemoSqliteBuilder.php';

final class DemoPacoteTest extends TestCase
{
    private static string $pasta;
    private static string $semente;
    private static array $hooks = [];

    public static function setUpBeforeClass(): void
    {
        self::$pasta = sys_get_temp_dir() . '/c2f-pacote-' . bin2hex(random_bytes(8));
        mkdir(self::$pasta);
        self::$semente = self::$pasta . '/seed.sqlite';
        (new DemoSqliteBuilder(CONN2FLOW_GESTOR_ROOT))->build(self::$semente, 'pt-br');
    }

    public static function tearDownAfterClass(): void
    {
        demo_remover_arquivos(self::$pasta);
    }

    public function testEscoposEImportacaoPortavel(): void
    {
        global $_BANCO;
        $anterior = $_BANCO;
        $instancia = new ReflectionProperty(HookManager::class, 'instance');
        $hooksOriginais = $instancia->getValue();
        $instancia->setValue(null, null);
        self::$hooks = [];
        $origem = $this->clonar('origem');
        $destino = $this->clonar('destino');
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $destino];
        try {
            foreach (['pacote.exportar', 'pacote.importar.antes', 'pacote.importar.depois'] as $evento) {
                $destino->prepare("INSERT INTO hooks (namespace, evento, callback, projeto)
                    VALUES ('demo', ?, ?, 1)")->execute([$evento, self::class . '::registrarHook']);
            }
            $base = demo_sqlite_abrir(self::$semente);
            $antes = $destino->query('SELECT * FROM usuarios')->fetchAll();
            $tokens = $destino->query('SELECT * FROM usuarios_tokens')->fetchAll();
            $env = self::$pasta . '/.env';
            file_put_contents($env, 'FIXTURE=original');
            $origem->exec("UPDATE paginas SET html = '<p>Conteúdo editado</p>' WHERE id = 'pagina-raiz-do-sistema' AND language = 'pt-br'");
            $origem->exec("INSERT INTO paginas (id, nome, language, tipo, caminho, html, status)
                VALUES ('minha-pagina','Minha página','pt-br','pagina','minha-pagina/','<h1>Nova</h1>','A')");
            $pacote = DemoPacote::coletar($origem, $base, self::$pasta);
            $previa = DemoPacote::previa($pacote);
            self::assertSame(2, $previa[DemoPacote::USUARIO]['paginas']['total']);
            self::assertGreaterThan(2, $previa[DemoPacote::COMPLETO]['paginas']['total']);
            $gzip = DemoPacote::exportar($pacote, DemoPacote::COMPLETO);
            self::assertSame($previa, DemoPacote::previa(DemoPacote::ler($gzip)));
            $resultado = DemoPacote::importar($destino, self::$pasta, $gzip, DemoPacote::USUARIO, 1);
            self::assertSame(2, $resultado['registros']);
            self::assertSame('<h1>Nova</h1>', $destino->query("SELECT html FROM paginas WHERE id='minha-pagina'")->fetchColumn());
            self::assertSame($antes, $destino->query('SELECT * FROM usuarios')->fetchAll());
            self::assertSame($tokens, $destino->query('SELECT * FROM usuarios_tokens')->fetchAll());
            self::assertSame('FIXTURE=original', file_get_contents($env));
            self::assertSame(DemoPacote::COMPLETO, self::$hooks[0][0]['escopo']);
            self::assertSame(DemoPacote::USUARIO, self::$hooks[1][0]['manifesto']['escopo']);
            self::assertSame(2, self::$hooks[2][1]['registros']);
            self::assertSame(2, DemoPacote::importar($destino, self::$pasta, $gzip, DemoPacote::COMPLETO, 1)['registros']);
        } finally {
            $_BANCO = $anterior;
            $instancia->setValue(null, $hooksOriginais);
        }
    }

    public static function registrarHook(array ...$argumentos): void
    {
        self::$hooks[] = $argumentos;
    }

    public function testCliImportaEmMariaDbIsolado(): void
    {
        if (getenv('CONN2FLOW_RUN_DB_TESTS') !== '1') self::markTestSkipped('Requires the disposable MariaDB test service.');
        $database = (string)getenv('CONN2FLOW_DB_DATABASE');
        // Without CONN2FLOW_DB_* the bootstrap falls back to SQLite ':memory:': no MariaDB service to use.
        if ($database === '' || $database === ':memory:') self::markTestSkipped('Requires CONN2FLOW_DB_* pointing to the disposable MariaDB test service.');
        self::assertStringEndsWith('_test', $database);
        $cli = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(CONN2FLOW_GESTOR_ROOT . '/vendor/bin/phinx');
        exec($cli . ' migrate -c ' . escapeshellarg(CONN2FLOW_GESTOR_ROOT . '/phinx.php') . ' -e gestor 2>&1', $log, $code);
        self::assertSame(0, $code, implode(PHP_EOL, $log));
        $host = (string)getenv('CONN2FLOW_DB_HOST');
        $user = (string)getenv('CONN2FLOW_DB_USERNAME');
        $password = (string)getenv('CONN2FLOW_DB_PASSWORD');
        $conn = new mysqli($host, $user, $password, $database);
        $conn->set_charset('utf8mb4');
        // A dedicated author distinguishes provenance from the source seed's author.
        $author = 42;
        $conn->prepare("INSERT INTO usuarios (id_usuarios, id, nome, status)
            VALUES (?, 'fixture-req333', 'REQ-333', 'A')")->execute([$author]);
        $before = $conn->query('SELECT * FROM usuarios ORDER BY id_usuarios')->fetch_all(MYSQLI_ASSOC);
        $tokens = $conn->query('SELECT * FROM usuarios_tokens ORDER BY id_usuarios_tokens')->fetch_all(MYSQLI_ASSOC);
        $origem = $this->clonar('origem-maria');
        $origem->prepare('INSERT INTO paginas (id, nome, language, tipo, caminho, html, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['req333-mariadb', "Página d'arte", 'pt-br', 'pagina', 'req333-mariadb/', '<p>Mídia portátil</p>', 'A']);
        $package = DemoPacote::coletar($origem, demo_sqlite_abrir(self::$semente), self::$pasta);
        $path = self::$pasta . '/maria.c2fdemo';
        $json = json_encode(DemoPacote::selecionar($package, DemoPacote::USUARIO), JSON_THROW_ON_ERROR);
        file_put_contents($path, gzencode($json));
        $env = self::$pasta . '/maria.env';
        $envContents = "DB_CONNECTION=mysqli\nDB_HOST=$host\nDB_DATABASE=$database\nDB_USERNAME=$user\nDB_PASSWORD=\"$password\"\n";
        file_put_contents($env, $envContents);
        $cli = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(CONN2FLOW_GESTOR_ROOT) . '/cli/c2f.php');
        exec($cli . ' demo:import ' . escapeshellarg($path) . ' --env=' . escapeshellarg($env) . ' --author=' . $author . ' 2>&1', $log, $code);
        self::assertSame(0, $code, implode(PHP_EOL, $log));
        $registro = $conn->query("SELECT nome, html, id_usuarios FROM paginas WHERE id='req333-mariadb'")->fetch_row();
        self::assertSame(["Página d'arte", '<p>Mídia portátil</p>', (string)$author],
            [$registro[0], $registro[1], (string)$registro[2]]);
        self::assertSame($before, $conn->query('SELECT * FROM usuarios ORDER BY id_usuarios')->fetch_all(MYSQLI_ASSOC));
        self::assertSame($tokens, $conn->query('SELECT * FROM usuarios_tokens ORDER BY id_usuarios_tokens')->fetch_all(MYSQLI_ASSOC));
        self::assertSame($envContents, file_get_contents($env));
        $conn->close();
    }

    private function clonar(string $nome): PDO
    {
        $arquivo = self::$pasta . '/' . $nome . '.sqlite';
        copy(self::$semente, $arquivo);
        return demo_sqlite_abrir($arquivo);
    }

    #[DataProvider('invalidos')]
    public function testRecusaPacoteInvalido(array $dados, array $midias): void
    {
        $pacote = ['manifesto' => ['formato' => 'c2fdemo', 'versao' => 1, 'escopo' => DemoPacote::COMPLETO],
            'dados' => $dados, 'midias' => $midias];
        $this->expectException(UnexpectedValueException::class);
        DemoPacote::ler(gzencode(json_encode($pacote, JSON_THROW_ON_ERROR)));
    }

    public static function invalidos(): array
    {
        return [
            'usuarios' => [['usuarios' => []], []],
            'tokens' => [['usuarios_tokens' => []], []],
            'tabela fora do contrato' => [['tabela-nao-permitida' => []], []],
            'coluna fora do contrato' => [['modulos' => [['origem' => 'user',
                'campos' => ['id' => 'modulo', 'language' => 'pt-br', 'nome' => 'Exemplo', 'titulo' => null, 'plugin' => 'proibido']]]], []],
            'pontuacao SQL em identificador' => [['modulos' => [['origem' => 'user',
                'campos' => ['id' => "modulo';", 'language' => 'pt-br', 'nome' => 'Exemplo', 'titulo' => null]]]], []],
            'extensao executavel' => [[], ['exemplo.php' => base64_encode('arquivo de teste')]],
            'mime divergente' => [[], ['exemplo.png' => base64_encode('arquivo de teste')]],
            'caminho fora de contents' => [[], ['../exemplo.png' => base64_encode('arquivo de teste')]],
        ];
    }
}

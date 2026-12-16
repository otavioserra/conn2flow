<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'modulo-distribuido.php';
require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'modulo-distribuido-protocolo.php';

/**
 * REQ-370 — performance do canal distribuído: cache de colunas, memo de leituras, lote `queries[]`
 * e contador da requisição. O transporte é de mentira e conta cada POST que sairia para o site.
 */
final class ModuloDistribuidoPerformanceReq370Test extends TestCase
{
    private $origemAntes;
    private ?PDO $pdo = null;
    /** @var array<int, array{url:string, payload:array}> */
    private array $posts = [];

    protected function setUp(): void
    {
        global $_BANCO;
        $this->origemAntes = $GLOBALS['_CONFIG']['modulo-distribuido']['confirmacao-origem'] ?? null;
        $GLOBALS['_CONFIG']['modulo-distribuido']['confirmacao-origem'] = false;
        banco_distribuido_finalizar();
        banco_campos_nomes_limpar_cache();
        banco_distribuido_stats_zerar();
        unset($_BANCO['distribuido-lote-indisponivel']);
        $this->posts = [];
    }

    protected function tearDown(): void
    {
        global $_BANCO;
        banco_distribuido_finalizar();
        banco_campos_nomes_limpar_cache();
        banco_distribuido_stats_zerar();
        unset($_BANCO['distribuido-lote-indisponivel'], $_BANCO['campos-nomes-cache-ativo'],
            $_BANCO['distribuido-insert-id'], $_BANCO['distribuido-affected-rows']);
        if ($this->origemAntes === null) unset($GLOBALS['_CONFIG']['modulo-distribuido']['confirmacao-origem']);
        else $GLOBALS['_CONFIG']['modulo-distribuido']['confirmacao-origem'] = $this->origemAntes;
    }

    // ============================ Infraestrutura do teste

    private function pdoCliente(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO('sqlite::memory:');
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->exec('CREATE TABLE grupos (id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT, host INTEGER)');
            $this->pdo->exec("INSERT INTO grupos (nome, host) VALUES ('Alpha', 1), ('Beta', 0)");
            $this->pdo->exec('CREATE TABLE planos (id INTEGER PRIMARY KEY, titulo TEXT)');
            $this->pdo->exec("INSERT INTO planos (id, titulo) VALUES (1, 'Mensal'), (2, 'Anual')");
        }
        return $this->pdo;
    }

    /** Executa um SQL como o site do cliente; SHOW COLUMNS vira PRAGMA (o PDO de teste é SQLite). */
    private function executarNoCliente(string $sql): array
    {
        if (preg_match('/^SHOW\s+COLUMNS\s+FROM\s+`?([a-z0-9_]+)`?/i', $sql, $m)) {
            $linhas = $this->pdoCliente()->query("SELECT name FROM pragma_table_info('" . $m[1] . "')")->fetchAll(PDO::FETCH_NUM);
            return ['status' => 'ok', 'tipo' => 'select', 'fields' => ['Field'], 'rows' => $linhas];
        }
        return modulo_distribuido_executar_local(['sql' => $sql], $this->pdoCliente());
    }

    /**
     * Transporte que conta POSTs. `$lote` = o site entende `queries[]` (Core novo); sem ele responde como o
     * Core anterior, que recusa o payload sem `sql`.
     */
    private function config(bool $lote = true, string $endpoint = 'https://site.test/_api'): array
    {
        return [
            'endpoint' => $endpoint,
            'slug' => 'grupos',
            'secret' => 'segredo-canal',
            'transporte' => function ($url, $corpo, array $headers) use ($lote) {
                $payload = json_decode($corpo, true);
                $this->posts[] = ['url' => $url, 'payload' => $payload];
                if (str_ends_with($url, '/rotina')) return json_encode(['status' => 'ok', 'retorno' => 1]);
                if (isset($payload['queries'])) {
                    if (!$lote) return json_encode(['status' => 'error', 'message' => 'Payload distribuído inválido.']);
                    if (modulo_distribuido_lote_validar('grupos', $payload['queries'], ['grupos'], ['grupos', 'planos']) !== null) {
                        return json_encode(['status' => 'error', 'message' => 'distributed-table-denied']);
                    }
                    return json_encode(['status' => 'ok', 'tipo' => 'lote',
                        'results' => array_map(fn($sql) => $this->executarNoCliente($sql), $payload['queries'])]);
                }
                return json_encode($this->executarNoCliente($payload['sql']));
            },
        ];
    }

    private function nomes($resultado): array
    {
        $nomes = [];
        while ($linha = banco_fetch_assoc($resultado)) $nomes[] = $linha['nome'] ?? $linha['titulo'];
        return $nomes;
    }

    // ============================ CA-1: cache de colunas

    public function testCampoExisteFazUmSoShowColumnsPorTabelaNoCanal(): void
    {
        banco_distribuido_iniciar($this->config());
        for ($i = 0; $i < 5; $i++) {
            self::assertTrue(banco_campo_existe('nome', 'grupos'));
            self::assertFalse(banco_campo_existe('inexistente', 'grupos'));
            banco_distribuido_memo_limpar(); // prova que é o cache de colunas, não o memo
        }
        self::assertCount(1, $this->posts);
        self::assertSame('SHOW COLUMNS FROM grupos', $this->posts[0]['payload']['sql']);
        self::assertSame(9, banco_distribuido_stats()['cache_hits']);
    }

    public function testCacheDeColunasSeparaSitesDistribuidos(): void
    {
        banco_distribuido_iniciar($this->config(true, 'https://site-a.test/_api'));
        banco_campo_existe('nome', 'grupos');
        banco_distribuido_finalizar();
        banco_distribuido_iniciar($this->config(true, 'https://site-b.test/_api'));
        banco_campo_existe('nome', 'grupos');
        banco_campo_existe('nome', 'grupos');
        self::assertCount(2, $this->posts);
        self::assertStringStartsWith('https://site-b.test/', $this->posts[1]['url']);
    }

    public function testCacheDeColunasLocalInvalidaEmAlterEDrop(): void
    {
        global $_BANCO;
        $_BANCO['campos-nomes-cache-ativo'] = true;
        banco_query('DROP TABLE IF EXISTS req370_local');
        banco_query('CREATE TABLE req370_local (id INTEGER, nome TEXT)');

        self::assertTrue(banco_campo_existe('nome', 'req370_local'));
        self::assertFalse(banco_campo_existe('extra', 'req370_local'));
        self::assertNotEmpty($_BANCO['campos-nomes-cache']);

        banco_query('ALTER TABLE req370_local ADD COLUMN extra TEXT');
        self::assertTrue(banco_campo_existe('extra', 'req370_local'), 'ALTER limpa o cache');

        banco_query('DROP TABLE req370_local');
        self::assertArrayNotHasKey('campos-nomes-cache', $_BANCO);
        self::assertFalse(banco_campo_existe('extra', 'req370_local'));
        self::assertArrayNotHasKey('campos-nomes-cache', $_BANCO, 'tabela ausente não entra no cache');
    }

    public function testCacheDeColunasDesligadoNaCliSemPedido(): void
    {
        global $_BANCO;
        banco_query('CREATE TABLE IF NOT EXISTS req370_cli (id INTEGER)');
        banco_campos_nomes('req370_cli');
        self::assertArrayNotHasKey('campos-nomes-cache', $_BANCO);
        banco_query('DROP TABLE req370_cli');
    }

    // ============================ CA-2: memo de leituras

    public function testSelectIdenticoVoltaDoMemoComCursorNoInicio(): void
    {
        banco_distribuido_iniciar($this->config());
        $sql = 'SELECT nome FROM grupos ORDER BY id';
        $primeiro = banco_query($sql);
        self::assertSame(['Alpha', 'Beta'], $this->nomes($primeiro));
        $segundo = banco_query($sql);
        $terceiro = banco_query($sql);
        self::assertNotSame($segundo, $terceiro);
        self::assertSame(['Alpha', 'Beta'], $this->nomes($segundo));
        self::assertSame(['Alpha', 'Beta'], $this->nomes($terceiro));
        self::assertCount(1, $this->posts);
        self::assertSame(['posts' => 1, 'queries' => 1, 'cache_hits' => 2], array_intersect_key(banco_distribuido_stats(), array_flip(['posts', 'queries', 'cache_hits'])));
    }

    public function testEscritaInvalidaOMemo(): void
    {
        banco_distribuido_iniciar($this->config());
        $sql = 'SELECT nome FROM grupos ORDER BY id';
        banco_query($sql);
        self::assertTrue(banco_query("INSERT INTO grupos (nome, host) VALUES ('Gama', 1)"));
        self::assertSame(['Alpha', 'Beta', 'Gama'], $this->nomes(banco_query($sql)));
        self::assertCount(3, $this->posts);

        banco_query("UPDATE grupos SET nome = 'Delta' WHERE nome = 'Gama'");
        self::assertSame(['Alpha', 'Beta', 'Delta'], $this->nomes(banco_query($sql)));
        banco_query("DELETE FROM grupos WHERE nome = 'Delta'");
        self::assertSame(['Alpha', 'Beta'], $this->nomes(banco_query($sql)));
        self::assertCount(7, $this->posts);
    }

    public function testRotinaInvalidaOMemo(): void
    {
        banco_distribuido_iniciar($this->config());
        $sql = 'SELECT nome FROM grupos';
        banco_query($sql);
        $retorno = modulo_distribuido_rotina('sincronizar');
        self::assertTrue($retorno['ok']);
        banco_query($sql);
        self::assertCount(3, $this->posts);
    }

    public function testTrocaDeContextoEsqueceOMemo(): void
    {
        banco_distribuido_iniciar($this->config());
        banco_query('SELECT nome FROM grupos');
        banco_distribuido_finalizar();
        banco_distribuido_iniciar($this->config());
        banco_query('SELECT nome FROM grupos');
        self::assertCount(2, $this->posts);
    }

    public function testLeituraNaoDeterministicaOuComTravaNaoEntraNoMemo(): void
    {
        self::assertTrue(banco_distribuido_memoizavel('SELECT id FROM grupos WHERE host = 1'));
        self::assertTrue(banco_distribuido_memoizavel('SHOW COLUMNS FROM grupos'));
        foreach ([
            'SELECT id FROM grupos FOR UPDATE',
            'SELECT id FROM grupos LOCK IN SHARE MODE',
            'SELECT id FROM grupos WHERE criado < NOW()',
            'SELECT id FROM grupos ORDER BY RAND()',
            'SELECT UUID() FROM grupos',
            'SELECT id FROM grupos WHERE dia = CURDATE()',
            'SELECT id FROM grupos WHERE t > UNIX_TIMESTAMP()',
            'SELECT LAST_INSERT_ID() FROM grupos',
            'INSERT INTO grupos (nome) VALUES (\'x\')',
        ] as $sql) {
            self::assertFalse(banco_distribuido_memoizavel($sql), $sql);
        }
    }

    // ============================ CA-3: lote

    public function testLoteEnviaVariasLeiturasNumUnicoPost(): void
    {
        banco_distribuido_iniciar($this->config());
        $queries = [
            'SELECT nome FROM grupos ORDER BY id',
            'SELECT titulo FROM planos ORDER BY id',
            'SELECT nome FROM grupos WHERE host = 1',
            'SELECT nome FROM grupos ORDER BY id', // repetida: viaja uma vez só
        ];
        $resultados = banco_distribuido_lote($queries);
        self::assertCount(1, $this->posts);
        self::assertSame('lote', $this->posts[0]['payload']['operacao']);
        self::assertCount(3, $this->posts[0]['payload']['queries']);
        self::assertSame(['Alpha', 'Beta'], $this->nomes($resultados[0]));
        self::assertSame(['Mensal', 'Anual'], $this->nomes($resultados[1]));
        self::assertSame(['Alpha'], $this->nomes($resultados[2]));
        self::assertSame(['Alpha', 'Beta'], $this->nomes($resultados[3]));

        // As lidas no lote ficam no memo: nem o lote nem a consulta avulsa saem de novo.
        banco_distribuido_lote($queries);
        self::assertSame(['Mensal', 'Anual'], $this->nomes(banco_query('SELECT titulo FROM planos ORDER BY id')));
        self::assertCount(1, $this->posts);
    }

    public function testLoteAssocDevolveLinhas(): void
    {
        banco_distribuido_iniciar($this->config());
        $linhas = banco_distribuido_lote(['SELECT id, titulo FROM planos ORDER BY id', 'SELECT nome FROM grupos WHERE id = 999'], true);
        self::assertSame([['id' => 1, 'titulo' => 'Mensal'], ['id' => 2, 'titulo' => 'Anual']], $linhas[0]);
        self::assertSame([], $linhas[1]);
    }

    public function testLoteCaiParaConsultasAvulsasEmSiteAntigo(): void
    {
        banco_distribuido_iniciar($this->config(false));
        $resultados = banco_distribuido_lote(['SELECT nome FROM grupos ORDER BY id', 'SELECT titulo FROM planos ORDER BY id']);
        self::assertSame(['Alpha', 'Beta'], $this->nomes($resultados[0]));
        self::assertSame(['Mensal', 'Anual'], $this->nomes($resultados[1]));
        self::assertCount(3, $this->posts, '1 lote recusado + 2 avulsas');

        // Na mesma requisição o lote não é tentado de novo para o mesmo site.
        banco_distribuido_lote(['SELECT nome FROM grupos WHERE id = 1', 'SELECT nome FROM grupos WHERE id = 2']);
        self::assertCount(5, $this->posts);
        foreach (array_slice($this->posts, 3) as $post) self::assertArrayHasKey('sql', $post['payload']);
    }

    public function testLoteRecusadoPorSiteNovoNaoDesligaOLoteNaRequisicao(): void
    {
        global $_BANCO;
        banco_distribuido_iniciar($this->config());
        // `outra` não está no escopo do cliente: o site novo recusa o lote inteiro (403), o bloco cai para avulsas.
        $resultados = banco_distribuido_lote(['SELECT nome FROM grupos ORDER BY id', 'SELECT x FROM outra']);
        self::assertSame(['Alpha', 'Beta'], $this->nomes($resultados[0]));
        self::assertCount(3, $this->posts, '1 lote recusado + 2 avulsas');
        self::assertArrayNotHasKey('distribuido-lote-indisponivel', $_BANCO);

        banco_distribuido_lote(['SELECT titulo FROM planos', 'SELECT id FROM planos']);
        self::assertCount(4, $this->posts, 'o lote seguinte ainda vai num POST só');
        self::assertArrayHasKey('queries', $this->posts[3]['payload']);
    }

    public function testRotinaDeLeituraMantemOMemo(): void
    {
        banco_distribuido_iniciar($this->config());
        banco_query('SELECT nome FROM grupos');
        modulo_distribuido_rotina('ler', [], ['leitura' => true]);
        banco_query('SELECT nome FROM grupos');
        self::assertCount(2, $this->posts, 'SELECT + rotina; a releitura vem do memo');
    }

    public function testLoteSoLocalNaoMarcaOCanal(): void
    {
        global $_BANCO;
        banco_query('CREATE TABLE IF NOT EXISTS req370_central (id INTEGER)');
        banco_distribuido_iniciar($this->config() + ['tables' => ['grupos']]);
        $_BANCO['distribuido-ultima-query'] = false;
        banco_distribuido_lote(['SELECT id FROM req370_central', 'SELECT COUNT(*) FROM req370_central']);
        self::assertFalse($_BANCO['distribuido-ultima-query']);
        self::assertCount(0, $this->posts);
        banco_distribuido_finalizar();
        banco_query('DROP TABLE req370_central');
    }

    public function testLoteComEscritaRodaEmSequencia(): void
    {
        banco_distribuido_iniciar($this->config());
        $resultados = banco_distribuido_lote([
            "INSERT INTO grupos (nome, host) VALUES ('Gama', 1)",
            'SELECT nome FROM grupos ORDER BY id',
        ]);
        self::assertTrue($resultados[0]);
        self::assertSame(['Alpha', 'Beta', 'Gama'], $this->nomes($resultados[1]));
        self::assertCount(2, $this->posts);
        foreach ($this->posts as $post) self::assertArrayHasKey('sql', $post['payload']);
    }

    public function testLoteRespeitaATravaDeTabelasDoCentral(): void
    {
        global $_BANCO;
        $_BANCO['campos-nomes-cache-ativo'] = true;
        $config = $this->config() + ['tables' => ['grupos'], 'tabelas-protegidas' => ['grupos', 'usuarios']];
        banco_distribuido_iniciar($config);
        $resultados = banco_distribuido_lote(['SELECT nome FROM grupos', 'SELECT senha FROM usuarios']);
        self::assertSame(['Alpha', 'Beta'], $this->nomes($resultados[0]));
        self::assertFalse($resultados[1], 'tabela protegida fora do módulo nunca sai nem roda no Central');
        self::assertCount(1, $this->posts);
    }

    public function testLoteNoCentralDiretoRodaLocal(): void
    {
        banco_query('DROP TABLE IF EXISTS req370_lote');
        banco_query('CREATE TABLE req370_lote (id INTEGER, nome TEXT)');
        banco_query("INSERT INTO req370_lote (id, nome) VALUES (1, 'Local')");
        $linhas = banco_distribuido_lote(['SELECT nome FROM req370_lote', 'SELECT id FROM req370_lote'], true);
        self::assertSame([['nome' => 'Local']], $linhas[0]);
        self::assertSame(1, (int)$linhas[1][0]['id']);
        self::assertCount(0, $this->posts);
        banco_query('DROP TABLE req370_lote');
    }

    public function testValidacaoDoLoteNoSiteDoClienteEFailClosed(): void
    {
        $modulos = ['grupos'];
        $tabelas = ['grupos', 'planos'];
        self::assertNull(modulo_distribuido_lote_validar('grupos', ['SELECT nome FROM grupos', 'SHOW COLUMNS FROM planos'], $modulos, $tabelas));
        self::assertSame('invalid', modulo_distribuido_lote_validar('grupos', [], $modulos, $tabelas));
        self::assertSame('invalid', modulo_distribuido_lote_validar('grupos', 'SELECT 1', $modulos, $tabelas));
        self::assertSame('invalid', modulo_distribuido_lote_validar('grupos', ['a' => 'SELECT nome FROM grupos'], $modulos, $tabelas));
        self::assertSame('invalid', modulo_distribuido_lote_validar('grupos', [['SELECT nome FROM grupos']], $modulos, $tabelas));
        self::assertSame('invalid', modulo_distribuido_lote_validar('grupos', array_fill(0, MODULO_DISTRIBUIDO_LOTE_MAX + 1, 'SELECT nome FROM grupos'), $modulos, $tabelas));
        self::assertSame('denied', modulo_distribuido_lote_validar('outro', ['SELECT nome FROM grupos'], $modulos, $tabelas));
        self::assertSame('denied', modulo_distribuido_lote_validar('grupos', ['SELECT nome FROM grupos', 'SELECT senha FROM usuarios'], $modulos, $tabelas));
        self::assertSame('denied', modulo_distribuido_lote_validar('grupos', ["DELETE FROM grupos WHERE id = 1"], $modulos, $tabelas));
        self::assertSame('denied', modulo_distribuido_lote_validar('grupos', ['SELECT nome FROM grupos; DROP TABLE grupos'], $modulos, $tabelas));
    }

    // ============================ CA-4: contador

    public function testContadorETextoDoCabecalho(): void
    {
        banco_distribuido_iniciar($this->config());
        banco_query('SELECT nome FROM grupos');
        banco_query('SELECT nome FROM grupos');
        banco_distribuido_lote(['SELECT titulo FROM planos', 'SELECT id FROM planos']);
        $stats = banco_distribuido_stats();
        self::assertSame(2, $stats['posts']);
        self::assertSame(3, $stats['queries']);
        self::assertSame(1, $stats['cache_hits']);
        self::assertMatchesRegularExpression('/^posts=2; queries=3; cache_hits=1; ms=\d+$/', banco_distribuido_stats_texto());
        self::assertTrue(banco_distribuido_stats_expor(), 'APP_ENV=testing expõe o cabeçalho');
    }

    public function testCabecalhoNaoSaiEmProducao(): void
    {
        $antes = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'production';
        try {
            self::assertFalse(banco_distribuido_stats_expor());
            $_ENV['DISTRIBUIDO_DB_STATS'] = 'true';
            self::assertTrue(banco_distribuido_stats_expor(), 'interruptor explícito do .env');
        } finally {
            unset($_ENV['DISTRIBUIDO_DB_STATS']);
            if ($antes === null) unset($_ENV['APP_ENV']); else $_ENV['APP_ENV'] = $antes;
        }
    }
}

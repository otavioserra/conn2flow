<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-438 / BATCH-448: o texto entre os marcadores de variável é dado, nunca SQL.
 *
 * SQLite sempre. MariaDB quando `C2F_TEST_MARIADB` traz `host;usuario;senha;banco` de um banco DESCARTÁVEL `c2f_onda<n>_…`
 * (a tabela `variaveis` é recriada). `C2F_REQ438_DADOS` acrescenta outros VariaveisData.json, separados por `;`, à conferência dos ids.
 */
final class VariaveisEscapeReq438IntegracaoTest extends TestCase
{
    /** Trecho do script da página `docs-whats-new-2.10`, que o editor lê como marcador. */
    private const TRECHO = "[['[data-docs-expand-all]', true], ['[data-docs-collapse-all]', false]]";
    private const SEGREDO = 'valor-que-ninguem-pediu';

    private string $arquivo = '';
    private array $banco = [];

    protected function tearDown(): void
    {
        foreach (['', '-wal', '-shm'] as $fim) if ($this->arquivo !== '' && is_file($this->arquivo . $fim)) unlink($this->arquivo . $fim);
    }

    public static function motores(): array
    {
        return ['sqlite' => ['sqlite', []], 'mariadb' => ['mariadb', []],
            'mariadb com NO_BACKSLASH_ESCAPES' => ['mariadb', ["SET SESSION sql_mode='NO_BACKSLASH_ESCAPES'"]]];
    }

    #[DataProvider('motores')]
    public function testIdMaliciosoNaoLeOutraVariavelNemErra(string $motor, array $sql): void
    {
        $this->montar($motor);
        foreach ([false, true] as $soEscape) {
            $saida = $this->rodar(array_map(fn($id) => ['globais', $id], self::maliciosos()), $sql, $soEscape);
            foreach (self::maliciosos() as $i => $id) {
                self::assertNull($saida['r'][$i], $id);
                self::assertSame($soEscape ? 1 : 0, $saida['consultas'][$i], ($soEscape ? 'só o escape: ' : 'recusado antes do banco: ') . $id);
            }
            self::assertSame('', $saida['log']);
        }
    }

    /** `modulo` e a gravação não têm recusa pela forma: aqui só o escape protege. */
    #[DataProvider('motores')]
    public function testModuloEGravacaoSaoEscapados(string $motor, array $sql): void
    {
        $this->montar($motor);
        $valor = "d'água \\ \"aspas\"\n'); --";
        $alterar = fn(array $p) => ['alterar', $p + ['modulo' => 'comum', 'id' => 'titulo', 'tipo' => 'string', 'valor' => 'trocado']];
        $passos = [['variaveis', ['modulo' => 'comum', 'id' => 'titulo']]];
        foreach (self::maliciosos() as $texto) {
            $passos[] = ['variaveis', ['modulo' => $texto, 'conjunto' => true]];
            $passos[] = $alterar(['modulo' => $texto]);
            $passos[] = $alterar(['id' => $texto]);
            $passos[] = $alterar(['linguagem' => $texto, 'tipo' => 'bool']);
        }
        $saida = $this->rodar($passos, $sql);
        self::assertSame('Título', $saida['r'][0]);
        foreach (array_slice($saida['r'], 1) as $retorno) self::assertContains($retorno, [null, []]);
        self::assertSame('', $saida['log']);
        self::assertSame($this->originais(), $this->linhas(), 'nada foi alterado');

        self::assertSame('', $this->rodar([$alterar(['valor' => $valor])], $sql)['log']);
        self::assertSame(['comum|titulo' => $valor] + $this->originais(), $this->linhas(), 'o valor é gravado como veio, uma vez escapado');
        $this->rodar([$alterar(['id' => 'chave', 'tipo' => 'bool', 'valor' => true])], $sql);
        self::assertSame('1', $this->linhas()['comum|chave']);
        $this->rodar([$alterar(['id' => 'chave', 'tipo' => 'bool', 'valor' => false])], $sql);
        self::assertNull($this->linhas()['comum|chave']);
    }

    /** O editor varre a página inteira, com o JavaScript junto. */
    #[DataProvider('motores')]
    public function testEditorDeixaOScriptComoEsta(string $motor, array $sql): void
    {
        $this->montar($motor);
        $html = '<h1>@[[titulo]]@</h1><script>' . self::TRECHO . '.forEach(function (par) {});</script><p>@[[nao-existe]]@</p>';
        $saida = $this->rodar([['editor', $html]], $sql);
        self::assertSame(['r' => [str_replace('@[[titulo]]@', 'Título', $html)], 'consultas' => [2], 'log' => ''], $saida);
    }

    /** Ids que o painel aceita, com espaço, acento e pontuação, continuam valendo. */
    #[DataProvider('motores')]
    public function testIdsForaDoPadraoContinuamResolvendo(string $motor, array $sql): void
    {
        $this->montar($motor);
        $ids = ['js-trigger-action:coupon', 'Página inicial (topo)', 'preço/mês', 'item[1]', 'a#b.c_d', '0', str_repeat('i', 255)];
        foreach ($ids as $id) $this->inserir([['pt-br', null, $id, "valor de $id"]]);
        $saida = $this->rodar(array_map(fn($id) => ['globais', $id], [...$ids, str_repeat('i', 256), "quebra\nde linha", '', ['lista']]), $sql);
        self::assertSame([...array_map(fn($id) => "valor de $id", $ids), null, null, null, null], $saida['r']);
        self::assertSame([...array_fill(0, count($ids), 1), 0, 0, 0, 0], $saida['consultas']);
        self::assertSame('', $saida['log']);
    }

    /** Todo id distribuído resolve no editor, nos dois idiomas, para um valor que é dele; os de configuração ficam de fora (REQ-439). */
    #[DataProvider('motores')]
    public function testTodosOsIdsExistentesResolvem(string $motor, array $sql): void
    {
        $this->montar($motor);
        $esperado = [];
        foreach (array_filter([CONN2FLOW_GESTOR_ROOT . '/db/data/VariaveisData.json', ...explode(';', (string)getenv('C2F_REQ438_DADOS'))]) as $arquivo) {
            $linhas = json_decode((string)file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR);
            $this->inserir(array_map(fn($v) => [$v['language'], $v['modulo'] ?: null, $v['id'], $v['valor'] ?? null, $v['tipo'] ?? null], $linhas));
            $linhas = array_filter($linhas, fn($v) => !gestor_variavel_modulo_interno($v['modulo']) && !gestor_variavel_credencial($v['id'], $v['valor'] ?? '') && ($v['tipo'] ?? '') !== 'bool');
            // No MariaDB o id não diferencia maiúsculas.
            foreach ($linhas as $v) $esperado[$v['language']][mb_strtolower((string)$v['id'])][$v['id']][] = $v['valor'] ?? null;
        }
        self::assertGreaterThan(3000, count($esperado['pt-br']));
        foreach ($esperado as $idioma => $grupos) {
            $ids = [];
            foreach ($grupos as $escritas) foreach ($escritas as $id => $_) $ids[$id] = array_merge(...array_values($escritas));
            $saida = $this->rodar([['idioma', $idioma], ...array_map(fn($id) => ['editor-id', (string)$id], array_keys($ids))], $sql);
            self::assertSame('', $saida['log']);
            $ruins = [];
            // banco_select_name() tira as barras do que lê.
            foreach (array_values($ids) as $i => $valores) if (!in_array($saida['r'][$i + 1], array_map(fn($v) => $v === null || is_numeric($v) ? $v : stripslashes((string)$v), $valores), false)) $ruins[] = array_keys($ids)[$i];
            self::assertSame([], $ruins, $idioma);
        }
    }

    /** Nas quatro de `segre`/`titu`, sem o escape, as partes entre aspas se juntam (`||` no SQLite, espaço no MariaDB) e formam um id que existe. */
    private static function maliciosos(): array
    {
        $alvo = "SELECT valor FROM variaveis WHERE id='segredo'";

        return ["'", '"', '\\', "x'", 'x\\', "x' OR '1'='1", "x\\' OR 1=1 -- ", "x' UNION $alvo -- ", "x\\' UNION $alvo -- ", "x' AND 0 UNION $alvo -- '",
            "x\\'", "d'água", "segre'||'do", "segre' 'do", "titu'||'lo", "titu' 'lo", trim(self::TRECHO, '[]')];
    }

    private function montar(string $motor): void
    {
        if ($motor === 'mariadb') {
            $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
            if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
            if (!preg_match('/^c2f_onda\d+_/', $partes[3])) self::fail('Banco sem nome descartável');
            $this->banco = ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $partes);
        } else {
            $this->arquivo = str_replace('\\', '/', (string)tempnam(sys_get_temp_dir(), 'c2f438'));
            $this->banco = ['tipo' => 'sqlite', 'nome' => $this->arquivo];
        }
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE IF EXISTS variaveis');
        $pdo->exec('CREATE TABLE variaveis (id_variaveis INTEGER PRIMARY KEY' . ($motor === 'mariadb' ? ' AUTO_INCREMENT' : '')
            . ', language VARCHAR(10), modulo VARCHAR(255), id VARCHAR(255), valor ' . ($motor === 'mariadb' ? 'MEDIUMTEXT' : 'TEXT')
            . ', tipo VARCHAR(255), plugin VARCHAR(255), project VARCHAR(255), user_modified INT)' . ($motor === 'mariadb' ? ' DEFAULT CHARSET=utf8mb4' : ''));
        $pdo->exec('CREATE INDEX variaveis_id ON variaveis (id)');
        $this->inserir([['pt-br', null, 'segredo', self::SEGREDO], ['pt-br', 'comum', 'titulo', 'Título'], ['pt-br', 'comum', 'chave', null]]);
    }

    private function originais(): array
    {
        return ['comum|titulo' => 'Título', '|segredo' => self::SEGREDO, 'comum|chave' => null];
    }

    private function linhas(): array
    {
        $linhas = $this->pdo()->query("SELECT modulo, id, valor FROM variaveis ORDER BY id='titulo' DESC, id='segredo' DESC, id_variaveis")->fetchAll(PDO::FETCH_NUM);

        return array_combine(array_map(fn($l) => $l[0] . '|' . $l[1], $linhas), array_column($linhas, 2));
    }

    private function inserir(array $linhas): void
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        $inserir = $pdo->prepare('INSERT INTO variaveis (language, modulo, id, valor, tipo) VALUES (?, ?, ?, ?, ?)');
        foreach ($linhas as $linha) $inserir->execute(array_pad($linha, 5, null));
        $pdo->commit();
    }

    private function pdo(): PDO
    {
        [$dsn, $usuario, $senha] = $this->arquivo !== '' ? ['sqlite:' . $this->arquivo, null, null]
            : ['mysql:host=' . str_replace(':', ';port=', $this->banco['host']) . ";dbname={$this->banco['nome']};charset=utf8mb4", $this->banco['usuario'], $this->banco['senha']];

        return new PDO($dsn, $usuario, $senha, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @return array{r: array, consultas: int[], log: string} */
    private function rodar(array $passos, array $sql = [], bool $soEscape = false): array
    {
        $processo = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', dirname(__DIR__) . '/Fixtures/VariaveisReq438Processo.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, CONN2FLOW_ROOT);
        fwrite($pipes[0], json_encode(['banco' => $this->banco, 'passos' => $passos, 'sql' => $sql, 'so_escape' => $soEscape], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $saida = (string)stream_get_contents($pipes[1]);
        $erros = (string)stream_get_contents($pipes[2]);
        self::assertSame([0, ''], [proc_close($processo), $erros], $saida);

        return json_decode($saida, true, 512, JSON_THROW_ON_ERROR);
    }
}

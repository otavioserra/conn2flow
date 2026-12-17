<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-371 (1.1): na 3.2 → 3.3 o atualizador gravava os choques pela conexão aberta com o `banco.php` antigo
 * (`utf8`, 3 bytes) e o servidor recusava o emoji do diff (erro 1366), com a coluna já em utf8mb4.
 *
 * A maioria simula o servidor. `testRealServer…` usa um servidor real (MariaDB ou MySQL 8) num banco próprio, criado
 * e removido aqui, e só roda com C2F_TEST_MYSQL_USER definido (mais _HOST, _PORT, _SOCKET e _PASS).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ChoquesUtf8Req371Test extends TestCase
{
    private const DIFF = "--- no ar/a.json\n@1 - Ação, coração e pinguïm\n@1 + Peças 🧩 e 👩🏽‍💻 — “fim”";

    private string $base = '';
    private ?mysqli $admin = null;
    private string $banco = '';

    protected function tearDown(): void
    {
        if ($this->admin && $this->banco !== '') {
            $this->admin->query('DROP DATABASE IF EXISTS `' . $this->banco . '`');
            $this->admin->query("DROP USER IF EXISTS '{$this->banco}'@'%'");
        }
        if ($this->base === '' || !is_dir($this->base)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($this->base);
    }

    private function preparar(): void
    {
        global $_GESTOR;
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req371-' . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR;
        mkdir($this->base);
        ini_set('error_log', $this->base . 'php-error.log');
        $_GESTOR = ['ROOT_PATH' => $this->base];
        if (!defined('ATUALIZACOES_SISTEMA_SEM_EXECUCAO')) define('ATUALIZACOES_SISTEMA_SEM_EXECUCAO', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/instalacao-manifesto.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/atualizacoes/atualizacoes-sistema.php';
        instalacao_choques_registrar($this->base, 'update-system', 'core', 'gestor-v3.3.0', '7', [
            ['caminho' => 'db/data/PromptsIaData.json', 'motivo' => 'editado', 'hash_disco' => 'h1', 'hash_novo' => 'h2', 'diff' => self::DIFF],
            ['caminho' => 'contents/ação.php', 'motivo' => 'editado', 'hash_disco' => 'h3', 'hash_novo' => 'h4', 'diff' => 'só acento'],
        ]);
    }

    /** A fixture estende `mysqli`: só é carregada quando a extensão existe. */
    private function servidorSimulado(string $charsetTabela, bool $permiteAlter = true): ChoquesServidorReq371
    {
        if (!extension_loaded('mysqli')) self::markTestSkipped('Sem a extensão mysqli.');
        require_once CONN2FLOW_ROOT . '/tests/Fixtures/ChoquesServidorReq371.php';
        return new ChoquesServidorReq371($charsetTabela, $permiteAlter);
    }

    public function testConnectionThatIsNotMysqliNeedsNoPreparation(): void
    {
        $this->preparar();
        $GLOBALS['_BANCO'] = ['tipo' => 'sqlite'];
        $diffs = [];
        self::assertSame(2, instalacao_choques_gravar_pendentes($this->base, function (array $l) use (&$diffs): bool { $diffs[] = $l['diff']; return true; }));
        self::assertSame([self::DIFF, 'só acento'], $diffs);
        self::assertSame([], glob($this->base . 'installation/choques/*.pendente.json'));
    }

    /** Fora do modo estrito o servidor aceita o INSERT e troca o emoji por `?`: o choque não pode nem ser enviado. */
    public function testWithoutAlterPermissionEmojiConflictStaysPending(): void
    {
        $servidor = $this->servidorSimulado('utf8mb3', false);
        $this->preparar();
        $GLOBALS['_BANCO'] = ['tipo' => 'mysqli', 'conexao' => $servidor];
        $gravados = [];
        $n = instalacao_choques_gravar_pendentes($this->base, function (array $l) use (&$gravados): bool { $gravados[] = $l['caminho']; return true; });
        self::assertSame(1, $n);
        self::assertSame(['contents/ação.php'], $gravados, 'o que cabe em 3 bytes é gravado');
        $pendentes = glob($this->base . 'installation/choques/*.pendente.json');
        self::assertCount(1, $pendentes);
        self::assertSame(self::DIFF, json_decode((string)file_get_contents($pendentes[0]), true)['choques'][0]['diff']);
        self::assertStringContainsString('não gravados: 1', implode('', array_map('file_get_contents', glob($this->base . 'logs/atualizacoes/*.log'))));
    }

    public static function servidores(): iterable
    {
        yield 'conexão da 3.2, coluna já convertida' => ['utf8mb4', []];
        yield 'conexão da 3.2, esquema antigo' => ['utf8mb3', ['ALTER']];
    }

    #[DataProvider('servidores')]
    public function testPreparesConnectionAndTableBeforeFirstInsert(string $charsetTabela, array $ddl): void
    {
        $servidor = $this->servidorSimulado($charsetTabela);
        $this->preparar();
        $GLOBALS['_BANCO'] = ['tipo' => 'mysqli', 'conexao' => $servidor];
        $n = instalacao_choques_gravar_pendentes($this->base, fn(array $l): bool => $servidor->aceita((string)$l['diff']));
        self::assertSame(2, $n);
        self::assertSame('utf8mb4', $servidor->charsetConexao);
        self::assertCount(count($ddl), $servidor->alters, 'só converte tabela que ainda não está em utf8mb4');
        self::assertSame([], glob($this->base . 'installation/choques/*.pendente.json'));
    }

    public static function servidoresReais(): iterable
    {
        yield 'conexão da 3.2, coluna já convertida' => ['utf8mb4', true];
        yield 'conexão da 3.2, esquema antigo' => ['utf8mb3', true];
        yield 'sem modo estrito e sem permissão de ALTER' => ['utf8mb3', false];
    }

    private function abrir(?string $banco, ?string $usuario = null, ?string $senha = null): mysqli
    {
        $env = fn(string $k, string $padrao = ''): string => (string)(getenv('C2F_TEST_MYSQL_' . $k) ?: $padrao);
        return new mysqli($env('HOST', 'localhost'), $usuario ?? $env('USER'), $senha ?? $env('PASS'), $banco, (int)$env('PORT', '3306'), $env('SOCKET') ?: null);
    }

    /** Banco próprio no servidor de teste, com a tabela no charset pedido. */
    private function bancoReal(string $charsetTabela): mysqli
    {
        if ((string)getenv('C2F_TEST_MYSQL_USER') === '' || !extension_loaded('mysqli')) self::markTestSkipped('Sem servidor de teste (C2F_TEST_MYSQL_USER).');
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->admin = $this->abrir(null);
        $this->banco = 'c2f_req371_' . bin2hex(random_bytes(4));
        $this->admin->query('CREATE DATABASE `' . $this->banco . '` CHARACTER SET utf8mb4');
        $conexao = $this->abrir($this->banco);
        $conexao->query("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
        $conexao->query("CREATE TABLE atualizacoes_choques (id_atualizacoes_choques INT AUTO_INCREMENT PRIMARY KEY, execucao VARCHAR(100),
            origem VARCHAR(40) NOT NULL, camada VARCHAR(100) NOT NULL, versao VARCHAR(100), caminho VARCHAR(500) NOT NULL,
            tipo VARCHAR(20) NOT NULL DEFAULT 'arquivo', motivo VARCHAR(40) NOT NULL, camada_dona VARCHAR(100), hash_disco VARCHAR(64),
            hash_novo VARCHAR(64), copia VARCHAR(600), diff MEDIUMTEXT, resolucao VARCHAR(40), resolvido_em DATETIME,
            resolvido_por VARCHAR(150), data_criacao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (caminho(191)))
            ENGINE=InnoDB DEFAULT CHARACTER SET $charsetTabela");
        return $conexao;
    }

    /** @return array<string, array{string}> */
    public static function bancos(): array
    {
        return ['SQLite' => ['sqlite'], 'servidor real' => ['mysqli']];
    }

    /** Arquivo retido volta inteiro: o que o operador já decidiu não pode reaparecer como pendente. */
    #[DataProvider('bancos')]
    public function testReprocessedFileDoesNotReopenResolvedConflict(string $tipo): void
    {
        if ($tipo === 'sqlite' && !extension_loaded('pdo_sqlite')) self::markTestSkipped('Sem pdo_sqlite.');
        $conexao = $tipo === 'mysqli' ? $this->bancoReal('utf8mb4') : null;
        $this->preparar();
        $GLOBALS['_BANCO'] = $tipo === 'mysqli' ? ['tipo' => 'mysqli', 'conexao' => $conexao] : ['tipo' => 'sqlite', 'arquivo' => ':memory:'];
        if ($tipo === 'sqlite') {
            banco_conectar();
            banco_query('CREATE TABLE atualizacoes_choques (id_atualizacoes_choques INTEGER PRIMARY KEY, execucao TEXT, origem TEXT, camada TEXT,
                versao TEXT, caminho TEXT, tipo TEXT, motivo TEXT, camada_dona TEXT, hash_disco TEXT, hash_novo TEXT, copia TEXT, diff TEXT, resolucao TEXT)');
        }
        foreach (glob($this->base . 'installation/choques/*') as $f) unlink($f);
        $choques = [
            ['caminho' => 'a.php', 'motivo' => 'editado', 'hash_disco' => 'a1', 'hash_novo' => 'a2'],
            ['caminho' => 'b.php', 'motivo' => 'editado', 'hash_disco' => 'b1', 'hash_novo' => 'b2'],
            ['caminho' => 'c.php', 'tipo' => 'retirada', 'motivo' => 'retirado', 'hash_disco' => 'c1', 'hash_novo' => null],
            ['caminho' => 'd.php', 'motivo' => 'original-ausente', 'hash_disco' => null, 'hash_novo' => null],
        ];
        $entregar = function (array $choques, ?string $execucao, string $versao = 'v1', string $origem = 'update-system'): void {
            instalacao_choques_registrar($this->base, $origem, 'core', $versao, $execucao, $choques);
            gravarChoquesPendentes($this->base);
        };
        $linhas = function (): array {
            $out = [];
            $r = banco_query('SELECT caminho, resolucao FROM atualizacoes_choques ORDER BY id_atualizacoes_choques');
            while ($l = banco_fetch_assoc($r)) $out[] = $l['caminho'] . '|' . ($l['resolucao'] ?? 'pendente');
            return $out;
        };
        $reprocessar = function (): void {
            foreach (glob($this->base . 'installation/choques/*.gravado.json') as $f) rename($f, str_replace('.gravado.', '.pendente.', $f));
            gravarChoquesPendentes($this->base);
        };

        $entregar($choques, '7');
        banco_query("UPDATE atualizacoes_choques SET resolucao='manter' WHERE caminho IN ('b.php','c.php')");
        banco_query("UPDATE atualizacoes_choques SET resolucao='superado' WHERE caminho='d.php'");
        $decididos = ['a.php|pendente', 'b.php|manter', 'c.php|manter', 'd.php|superado'];
        self::assertSame($decididos, $linhas());
        $reprocessar();
        self::assertSame($decididos, $linhas(), 'a mesma entrega não reabre o que já foi decidido');

        // Outra execução com os mesmos hashes e a mesma execução com outro hash são choques novos.
        $entregar([$choques[1]], '8');
        $entregar([['hash_novo' => 'b3'] + $choques[1]], '7');
        $entregar([$choques[2]], '8');
        self::assertSame(array_merge($decididos, ['b.php|pendente', 'b.php|pendente', 'c.php|pendente']), $linhas());

        // Sem execução (`db-sync`): a versão com data e hora separa as entregas.
        banco_query("UPDATE atualizacoes_choques SET resolucao='manter'");
        $antes = count($linhas());
        $registro = [['caminho' => 'db:paginas?id=x', 'tipo' => 'registro', 'motivo' => 'retirado']];
        $entregar($registro, null, '20261217-100000', 'db-sync');
        banco_query("UPDATE atualizacoes_choques SET resolucao='manter'");
        $reprocessar();
        self::assertCount($antes + 1, $linhas());
        $entregar($registro, null, '20261218-100000', 'db-sync');
        self::assertSame('db:paginas?id=x|pendente', $linhas()[$antes + 1]);
    }

    #[DataProvider('servidoresReais')]
    public function testRealServerStoresEveryConflictWithoutLoss(string $charsetTabela, bool $permiteAlter): void
    {
        $conexao = $this->bancoReal($charsetTabela);
        $this->preparar();
        // Conflito antigo, gravado antes: a conversão não pode estragar o texto que já estava lá.
        $conexao->set_charset('utf8');
        $conexao->query("INSERT INTO atualizacoes_choques (origem, camada, caminho, motivo, diff) VALUES ('x', 'core', 'antigo', 'editado', 'coração')");
        if (!$permiteAlter) {
            $this->admin->query("CREATE USER '{$this->banco}'@'%' IDENTIFIED BY 'req371'");
            $this->admin->query("GRANT SELECT, INSERT, UPDATE ON `{$this->banco}`.* TO '{$this->banco}'@'%'");
            $conexao = $this->abrir($this->banco, $this->banco, 'req371');
            $conexao->query("SET SESSION sql_mode=''");
            $conexao->set_charset('utf8');
        }
        $GLOBALS['_BANCO'] = ['tipo' => 'mysqli', 'conexao' => $conexao]; // como o `banco.php` da 3.2 a deixava

        gravarChoquesPendentes($this->base);

        $leitura = $this->abrir($this->banco);
        $leitura->set_charset('utf8mb4');
        $linhas = array_column($leitura->query('SELECT caminho, diff FROM atualizacoes_choques')->fetch_all(MYSQLI_ASSOC), 'diff', 'caminho');
        $esperado = ['antigo' => 'coração', 'db/data/PromptsIaData.json' => self::DIFF, 'contents/ação.php' => 'só acento'];
        if (!$permiteAlter) unset($esperado['db/data/PromptsIaData.json']);
        self::assertSame($esperado, $linhas);
        self::assertCount($permiteAlter ? 0 : 1, glob($this->base . 'installation/choques/*.pendente.json'));
        self::assertStringNotContainsString('1366', (string)@file_get_contents($this->base . 'php-error.log'));
    }
}

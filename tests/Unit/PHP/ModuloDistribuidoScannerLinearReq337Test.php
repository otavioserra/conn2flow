<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'modulo-distribuido.php';

/**
 * REQ-337: scanner linear sem PCRE, trava fail-closed em banco_query() e tetos 4 MB / 8 MB + gzip.
 *
 * Incidente: `css_compiled` de 16 KB a 75 KB num INSERT/UPDATE de `subscriptions_plans` estourava o
 * JIT do PCRE2 (PHP 8.5) a partir de ~10 KB, o parser devolvia [] e a escrita caía no banco do Central.
 */
final class ModuloDistribuidoScannerLinearReq337Test extends TestCase
{
    private ?string $raiz = null;
    private mixed $origemAntes;

    protected function setUp(): void
    {
        global $_CONFIG;
        $this->origemAntes = $_CONFIG['modulo-distribuido']['confirmacao-origem'] ?? null;
        // O transporte desta fixture verifica o HMAC do corpo. O handshake tem sua própria suíte.
        $_CONFIG['modulo-distribuido']['confirmacao-origem'] = false;
    }

    protected function tearDown(): void
    {
        global $_CONFIG;
        banco_distribuido_finalizar();
        if ($this->origemAntes === null) unset($_CONFIG['modulo-distribuido']['confirmacao-origem']);
        else $_CONFIG['modulo-distribuido']['confirmacao-origem'] = $this->origemAntes;
        if ($this->raiz !== null && is_dir($this->raiz)) {
            foreach (glob($this->raiz . '/*') ?: [] as $arquivo) unlink($arquivo);
            rmdir($this->raiz);
        }
    }

    /** CSS compilado com tudo o que confundia a regex: comentários, escapes, aspas duplicadas e quebras. */
    private function cssGrande(int $bytes): string
    {
        $bloco = "/* tailwindcss v4 */\n.prose :where(a):not(:where([class~=\"not-prose\"] *)){color:var(--tw-prose-links)}\n"
            . ".content-\\[\\'\\'\\]::before{content:''}\n.font-\\[\\\"Inter\\\"\\]{font-family:\"Inter\", sans-serif}\n"
            . "@media (min-width:768px){.md\\:grid-cols-3{grid-template-columns:repeat(3,minmax(0,1fr))}}\r\n"
            . ".bg-\\[url\\(\\'\\/img\\/a\\.png\\'\\)\\]{background-image:url('/img/a.png')} -- não é comentário SQL; # nem isto\n";
        return substr(str_repeat($bloco, intdiv($bytes, strlen($bloco)) + 1), 0, $bytes);
    }

    /** Escapa como banco_escape_field (mysqli_real_escape_string): barra, aspas e quebras. */
    private function escapar(string $valor): string
    {
        return strtr($valor, ['\\' => '\\\\', "'" => "\\'", '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\0" => '\\0', "\x1a" => '\\Z']);
    }

    public static function tamanhos(): array
    {
        return ['20 KB' => [20 * 1024], '100 KB' => [100 * 1024], '1,5 MB' => [1536 * 1024]];
    }

    #[DataProvider('tamanhos')]
    public function testInsertEUpdateComLiteralGrandeExtraemATabelaSemPcre(int $bytes): void
    {
        $css = $this->escapar($this->cssGrande($bytes));
        $insert = "INSERT INTO subscriptions_plans (id,name,css_compiled,html) VALUES ('gestor-pro','Gestor ''Pro''','" . $css . "',\"<p class=\\\"x\\\">\"\"ok\"\"</p>\")";
        $update = "UPDATE `subscriptions_plans` SET css_compiled='" . $css . "', versao=versao+1, updated_at=NOW() WHERE id='snapphoton-academico'";

        $inicio = microtime(true);
        self::assertSame(['subscriptions_plans'], modulo_distribuido_sql_tabelas($insert));
        self::assertSame(['subscriptions_plans'], modulo_distribuido_sql_tabelas($update));
        self::assertTrue(modulo_distribuido_sql_autorizada($update, ['subscriptions_plans']));
        self::assertFalse(modulo_distribuido_sql_autorizada($update, ['orders']));
        // Linear: 1,5 MB em bem menos de um segundo, mesmo com o PHPUnit medindo cobertura desligada.
        self::assertLessThan(3.0, microtime(true) - $inicio);
    }

    public function testMascaraTrocaLiteraisEPreservaIdentificadores(): void
    {
        self::assertSame("SELECT '' FROM `a``b` WHERE x='' AND y=''",
            modulo_distribuido_sql_mascarar_literais("SELECT 'it''s' FROM `a``b` WHERE x='a\\'b' AND y=\"c\"\"d\\\"\""));
        self::assertSame('SELECT 1', modulo_distribuido_sql_mascarar_literais('SELECT 1'));
        // Literal com ponto e vírgula, palavra-chave e nome de tabela não vira token.
        self::assertSame(['plans'], modulo_distribuido_sql_tabelas("UPDATE plans SET a='; DELETE FROM orders WHERE 1' WHERE id=1"));
        // Aspas ou identificador sem fechamento falham.
        self::assertFalse(modulo_distribuido_sql_mascarar_literais("SELECT 'aberto"));
        self::assertFalse(modulo_distribuido_sql_mascarar_literais("SELECT 'termina em barra\\'"));
        self::assertFalse(modulo_distribuido_sql_mascarar_literais('SELECT `aberto'));
        self::assertFalse(modulo_distribuido_sql_mascarar_literais(null));
    }

    public function testNenhumaTabelaEhFalhaENuncaListaVazia(): void
    {
        self::assertFalse(modulo_distribuido_sql_tabelas('SELECT 1'));
        self::assertFalse(modulo_distribuido_sql_tabelas('SELECT NOW()'));
        self::assertFalse(modulo_distribuido_sql_tabelas("INSERT INTO plans (a) VALUES ('aberto)"));
        self::assertFalse(modulo_distribuido_sql_autorizada('SELECT 1', ['plans']));
    }

    public function testTetosDe4MbParaSqlE8MbParaEnvelope(): void
    {
        self::assertSame(4194304, MODULO_DISTRIBUIDO_SQL_MAX_BYTES);
        self::assertSame(8388608, MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES);

        $sql = fn(int $bytes): string => "INSERT INTO plans (css) VALUES ('" . str_repeat('a', $bytes) . "')";
        self::assertTrue(modulo_distribuido_sql_segura($sql(2 * 1024 * 1024)));
        self::assertTrue(modulo_distribuido_sql_segura($sql(MODULO_DISTRIBUIDO_SQL_MAX_BYTES - 64)));
        self::assertFalse(modulo_distribuido_sql_segura($sql(MODULO_DISTRIBUIDO_SQL_MAX_BYTES)));
        self::assertFalse(modulo_distribuido_sql_tabelas($sql(MODULO_DISTRIBUIDO_SQL_MAX_BYTES)));

        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        $secret = 'segredo-req337';
        $corpo = json_encode(['modulo' => 'subscriptions-plans', 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(8)),
            'sql' => $sql(2 * 1024 * 1024)]);
        self::assertIsArray(modulo_distribuido_validar_envelope($corpo, modulo_distribuido_assinar($corpo, $secret), $secret, 'subscriptions-plans', $pdo));

        $grande = str_pad('{"modulo":"subscriptions-plans"}', MODULO_DISTRIBUIDO_ENVELOPE_MAX_BYTES + 1);
        self::assertFalse(modulo_distribuido_validar_envelope($grande, modulo_distribuido_assinar($grande, $secret), $secret, 'subscriptions-plans', $pdo));
    }

    public function testCorpoGzipDescompactaComTravaAntiZipBomb(): void
    {
        $json = '{"sql":"' . str_repeat('x', 3 * 1024 * 1024) . '"}';
        self::assertSame($json, modulo_distribuido_corpo_entrada(gzencode($json), 'gzip'));
        self::assertSame($json, modulo_distribuido_corpo_entrada($json, ''));
        self::assertSame($json, modulo_distribuido_corpo_entrada($json, 'identity'));
        // 9 MB de zeros cabem em poucos KB comprimidos e passam do teto descompactado.
        self::assertFalse(modulo_distribuido_corpo_entrada(gzencode(str_repeat("\0", 9 * 1024 * 1024)), 'gzip'));
        self::assertFalse(modulo_distribuido_corpo_entrada('não é gzip', 'gzip'));
        self::assertFalse(modulo_distribuido_corpo_entrada($json, 'br'));
    }

    public function testEnvioAcimaDe2MbVaiGzipComHmacDoJsonEGravaNoCliente(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE subscriptions_plans (id_subscriptions_plans INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT, css_compiled TEXT)');
        $secret = 'segredo-req337';
        $recebidos = [];
        $transporte = function ($url, $corpo, array $headers) use ($pdo, $secret, &$recebidos) {
            $assinatura = '';
            $codificacao = '';
            foreach ($headers as $h) {
                if (stripos($h, 'X-C2F-Signature:') === 0) $assinatura = trim(substr($h, 16));
                if (stripos($h, 'Content-Encoding:') === 0) $codificacao = trim(substr($h, 17));
            }
            $recebidos[] = ['bytes' => strlen($corpo), 'gzip' => $codificacao === 'gzip'];
            $json = modulo_distribuido_corpo_entrada($corpo, $codificacao);
            if ($json === false || !modulo_distribuido_verificar_assinatura($json, $assinatura, $secret)) {
                return json_encode(['status' => 'error', 'message' => 'assinatura']);
            }
            return json_encode(modulo_distribuido_executar_local(json_decode($json, true), $pdo));
        };
        banco_distribuido_iniciar(['endpoint' => 'https://cliente.test/_api', 'slug' => 'subscriptions-plans', 'secret' => $secret,
            'transporte' => $transporte, 'tables' => ['subscriptions_plans'], 'tabelas-protegidas' => ['subscriptions_plans']]);

        // O cliente de teste é SQLite: sem barra invertida, aspas simples dobradas.
        $pequeno = str_replace('\\', '', $this->cssGrande(75 * 1024));
        $grande = str_replace('\\', '', $this->cssGrande(3 * 1024 * 1024));
        $sqlite = fn(string $v): string => str_replace("'", "''", $v);
        self::assertTrue(banco_query("INSERT INTO subscriptions_plans (id, css_compiled) VALUES ('gestor-pro-mensal', '" . $sqlite($pequeno) . "')"));
        self::assertTrue(banco_query("INSERT INTO subscriptions_plans (id, css_compiled) VALUES ('teste-grande', '" . $sqlite($grande) . "')"));

        self::assertFalse($recebidos[0]['gzip']);
        self::assertTrue($recebidos[1]['gzip']);
        self::assertLessThan(1024 * 1024, $recebidos[1]['bytes']);
        $linhas = $pdo->query('SELECT id, css_compiled FROM subscriptions_plans ORDER BY 1')->fetchAll(PDO::FETCH_NUM);
        self::assertSame(['gestor-pro-mensal', 'teste-grande'], array_column($linhas, 0));
        self::assertTrue($linhas[0][1] === $pequeno && $linhas[1][1] === $grande, 'conteúdo gravado difere do enviado');
    }

    /**
     * Prova fail-closed num processo isolado, inclusive na trilha que só oferece MySQLi.
     */
    public function testBancoQueryEhFailClosedENaoExecutaNoBancoLocal(): void
    {
        $this->raiz = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req337-' . bin2hex(random_bytes(6));
        mkdir($this->raiz, 0777, true);
        $script = $this->raiz . DIRECTORY_SEPARATOR . 'failclosed.php';
        file_put_contents($script, <<<'PHP'
        <?php
        $driver = $argv[1] . '/bibliotecas/banco-sqlite.php';
        if (is_file($driver)) require $driver;
        require $argv[1] . '/bibliotecas/banco.php';
        require $argv[1] . '/bibliotecas/modulo-distribuido.php';
        $local = null;
        if (is_file($driver)) {
            $local = new PDO('sqlite::memory:');
            $local->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $local->exec('CREATE TABLE subscriptions_plans (id TEXT, css_compiled TEXT)');
            $local->exec('CREATE TABLE subscriptions_plans_payments (plan_id TEXT)');
            $local->exec('CREATE TABLE local_log (x TEXT)');
            $_BANCO = ['tipo' => 'sqlite', 'conexao' => $local];
        } else {
            // Uma consulta que escapar da trava tentará usar uma conexão não aberta e lançará Error.
            $_BANCO = ['tipo' => 'mysqli', 'conexao' => mysqli_init()];
        }
        $remotas = 0;
        banco_distribuido_iniciar(['endpoint' => 'https://cliente.test/_api', 'slug' => 'subscriptions-plans', 'secret' => 's',
            'transporte' => function () use (&$remotas) { $remotas++; return json_encode(['status' => 'ok', 'tipo' => 'write', 'affected_rows' => 1]); },
            'tables' => ['subscriptions_plans', 'subscriptions_plans_payments'],
            'tabelas-protegidas' => ['subscriptions_plans', 'subscriptions_plans_payments']]);
        ini_set('error_log', $argv[2]);
        $acima = str_repeat('a', 4194304);
        $r = [
            'acima-4mb' => banco_query("INSERT INTO subscriptions_plans (id, css_compiled) VALUES ('gestor-pro', '" . $acima . "')"),
            'comentario-protegida' => banco_query("UPDATE subscriptions_plans SET css_compiled='x' WHERE id='a' -- fim"),
            'replace' => banco_query("REPLACE INTO subscriptions_plans (id) VALUES ('gestor-pro')"),
            'escrita-local-nao-lida' => banco_query("INSERT INTO local_log (x) VALUES ('y') # fim"),
            'aspas-abertas-protegida' => banco_query("SELECT * FROM subscriptions_plans_payments WHERE plan_id='aberto"),
            'remota-75kb' => banco_query("UPDATE subscriptions_plans SET css_compiled='" . str_repeat('b', 75 * 1024) . "' WHERE id='snapphoton-academico'"),
            'remotas' => $remotas,
        ];
        if ($local !== null) {
            $r['local-legitima'] = banco_query("INSERT INTO local_log (x) VALUES ('ok')");
            foreach (['subscriptions_plans', 'subscriptions_plans_payments', 'local_log'] as $t) {
                $r['linhas-' . $t] = (int)$local->query("SELECT COUNT(*) FROM $t")->fetchColumn();
            }
        } else {
            try {
                banco_query("INSERT INTO local_log (x) VALUES ('ok')");
                $r['local-alcancou-mysqli'] = false;
            } catch (Error $e) {
                $r['local-alcancou-mysqli'] = str_contains($e->getMessage(), 'mysqli');
            }
        }
        echo json_encode($r);
        PHP);
        $log = $this->raiz . DIRECTORY_SEPARATOR . 'error.log';
        $saida = shell_exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=512M ' . escapeshellarg($script) . ' '
            . escapeshellarg(CONN2FLOW_GESTOR_ROOT) . ' ' . escapeshellarg($log) . ' 2>&1');
        $r = json_decode((string)$saida, true);
        self::assertIsArray($r, (string)$saida);
        $esperado = [
            'acima-4mb' => false,
            'comentario-protegida' => false,
            'replace' => false,
            'escrita-local-nao-lida' => false,
            'aspas-abertas-protegida' => false,
            'remota-75kb' => true,
            'remotas' => 1,
        ];
        if (is_file(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php')) {
            $esperado += ['local-legitima' => true, 'linhas-subscriptions_plans' => 0,
                'linhas-subscriptions_plans_payments' => 0, 'linhas-local_log' => 1];
        } else {
            $esperado['local-alcancou-mysqli'] = true;
        }
        self::assertSame($esperado, $r);
        $registro = (string)file_get_contents($log);
        self::assertStringContainsString('query blocked by fail-closed guard', $registro);
        self::assertStringContainsString('SQL rejected', $registro);
        // O log nunca carrega o SQL (dados do cliente).
        self::assertStringNotContainsString('gestor-pro', $registro);
    }
}

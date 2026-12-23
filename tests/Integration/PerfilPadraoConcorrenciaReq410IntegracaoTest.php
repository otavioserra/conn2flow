<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-410: duas trocas do perfil padrão ao mesmo tempo, em processos e conexões separados, e a volta atrás.
 *
 * SQLite sempre. MariaDB quando `C2F_TEST_MARIADB` traz `host;usuario;senha;banco` de um banco DESCARTÁVEL cujo nome
 * começa com `c2f_onda` (as tabelas são recriadas a cada teste).
 */
final class PerfilPadraoConcorrenciaReq410IntegracaoTest extends TestCase
{
    private const TABELAS = [
        'usuarios' => 'id_usuarios INTEGER PRIMARY KEY, id_usuarios_perfis INTEGER, id_usuarios_pai INTEGER, id_hosts INTEGER, status CHAR(1)',
        'usuarios_perfis' => 'id_usuarios_perfis INTEGER PRIMARY KEY, id VARCHAR(80), nome VARCHAR(80), language VARCHAR(10), padrao INTEGER, status CHAR(1),'
            . ' id_usuarios_dono INTEGER, max_sub_users INTEGER, sub_users_active INTEGER',
        'modulos' => 'id VARCHAR(80), language VARCHAR(10), status CHAR(1)',
        'modulos_operacoes' => 'id VARCHAR(80), modulo_id VARCHAR(80), language VARCHAR(10), status CHAR(1)',
        'usuarios_perfis_modulos' => 'perfil VARCHAR(80), modulo VARCHAR(80)',
        'usuarios_perfis_modulos_operacoes' => 'perfil VARCHAR(80), operacao VARCHAR(80)',
    ];

    private string $pasta = '';
    private array $banco = [];
    private PDO|mysqli|null $conexao = null;

    public static function motores(): array
    {
        return ['sqlite' => ['sqlite'], 'mariadb' => ['mariadb']];
    }

    protected function tearDown(): void
    {
        $this->conexao = null;
        if ($this->pasta === '') return;
        foreach (glob($this->pasta . '/{,.}*', GLOB_BRACE) ?: [] as $arquivo) if (is_file($arquivo)) unlink($arquivo);
        rmdir($this->pasta);
    }

    #[DataProvider('motores')]
    public function testDuasTrocasJuntasDeixamUmPadraoSo(string $motor): void
    {
        $this->montar($motor);
        foreach ([1, 2] as $rodada) {
            $this->sql('UPDATE usuarios_perfis SET padrao=NULL');
            $this->sql('UPDATE usuarios_perfis SET padrao=1 WHERE id_usuarios_perfis IN (2, 4)');
            $codigos = $this->juntos(['perfil' => ['basico', 5], 'versao' => 'pt-br:4'], ['perfil' => ['outro', 6], 'versao' => 'pt-br:4']);
            self::assertSame(['OK', 'PADRAO_OBSOLETO'], $codigos, 'rodada ' . $rodada);
            $padroes = $this->padroes();
            self::assertSame([2], $padroes['en']);
            self::assertCount(1, $padroes['pt-br']);
            self::assertContains($padroes['pt-br'][0], [5, 6]);
        }

        // Idiomas diferentes não disputam: as duas valem.
        $versao = 'pt-br:' . $padroes['pt-br'][0];
        self::assertSame(['OK', 'OK'], $this->juntos(['perfil' => ['consumidores', 4], 'versao' => $versao], ['perfil' => ['basic', 7], 'versao' => 'en:2', 'idioma' => 'en']));
        self::assertSame(['en' => [7], 'pt-br' => [4]], $this->padroes());
    }

    #[DataProvider('motores')]
    public function testRecusaOuFalhaDesfazTudo(string $motor): void
    {
        $this->montar($motor);
        $antes = $this->linhas();
        foreach ([
            'AUTORIDADE_INDISPONIVEL' => ['perfil' => ['basico', 5], 'falha' => true],
            'PADRAO_OBSOLETO' => ['perfil' => ['basico', 5], 'versao' => 'pt-br:9'],
            'PADRAO_INELEGIVEL' => ['perfil' => ['parado', 8]],
        ] as $codigo => $pedido) {
            self::assertSame($codigo, $this->resposta($this->processo($pedido, $pipes), $pipes));
            self::assertSame($antes, $this->linhas(), $codigo);
        }
        // Outro idioma, equipe, administrador e quem publica.
        self::assertSame('PADRAO_INELEGIVEL', $this->resposta($this->processo(['perfil' => ['basic', 7]], $pipes), $pipes));
        self::assertSame('PADRAO_INELEGIVEL', $this->resposta($this->processo(['perfil' => ['equipe', 9]], $pipes), $pipes));
        self::assertSame('PADRAO_INELEGIVEL', $this->resposta($this->processo(['perfil' => ['administradores', 3]], $pipes), $pipes));
        file_put_contents($this->pasta . '/.env', "AUTH_API_ALLOWED_PROFILES=\"3,5\"\n");
        self::assertSame('PADRAO_INELEGIVEL', $this->resposta($this->processo(['perfil' => ['basico', 5]], $pipes), $pipes));
        self::assertSame($antes, $this->linhas());
    }

    /** A função protege a si mesma: quem a chamar sem abrir a trava também não fica com a troca pela metade. */
    #[DataProvider('motores')]
    public function testTrocaChamadaSozinhaEAtomica(string $motor): void
    {
        $this->montar($motor);
        $trocar = fn(array $pedido = []) => $this->resposta($this->processo($pedido + ['perfil' => ['basico', 5], 'sozinha' => true], $pipes), $pipes);
        $this->sql($motor === 'sqlite' ? "CREATE TRIGGER falha BEFORE UPDATE ON usuarios_perfis WHEN NEW.padrao=1 BEGIN SELECT RAISE(ABORT, 'falha'); END"
            : "CREATE TRIGGER falha BEFORE UPDATE ON usuarios_perfis FOR EACH ROW IF NEW.padrao=1 THEN SIGNAL SQLSTATE '45000'; END IF");
        $antes = $this->linhas();
        self::assertSame('AUTORIDADE_INDISPONIVEL', $trocar());
        self::assertSame($antes, $this->linhas());
        $this->sql('DROP TRIGGER falha');
        self::assertSame(['PADRAO_OBSOLETO', 'OK'], [$trocar(['versao' => 'pt-br:9']), $trocar()]);
        self::assertSame(['en' => [2], 'pt-br' => [5]], $this->padroes());
    }

    private function montar(string $motor): void
    {
        if ($motor === 'mariadb') {
            $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
            if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
            if (!str_starts_with($partes[3], 'c2f_onda')) self::fail('Banco sem nome descartável');
            $this->banco = ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $partes);
        } elseif (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite necessário');
        }
        $this->pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_req410_' . bin2hex(random_bytes(6));
        mkdir($this->pasta, 0700);
        file_put_contents($this->pasta . '/.env', "AUTH_API_ALLOWED_PROFILES=\"3\"\n");
        if ($motor === 'sqlite') {
            $this->banco = ['tipo' => 'sqlite', 'nome' => $this->pasta . '/banco.sqlite'];
            $this->sql('PRAGMA journal_mode=WAL');
        }
        foreach (self::TABELAS as $tabela => $colunas) {
            $this->sql("DROP TABLE IF EXISTS $tabela");
            $this->sql("CREATE TABLE $tabela ($colunas)" . ($motor === 'mariadb' ? ' ENGINE=InnoDB' : ''));
        }
        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, padrao, status, id_usuarios_dono) VALUES
            (2,'consumidores','Consumers','en',1,'A',NULL), (3,'administradores','Administradores','pt-br',NULL,'A',NULL), (4,'consumidores','Consumidores','pt-br',1,'A',NULL),
            (5,'basico','Básico','pt-br',NULL,'A',NULL), (6,'outro','Outro','pt-br',NULL,'A',NULL), (7,'basic','Basic','en',NULL,'A',NULL),
            (8,'parado','Parado','pt-br',NULL,'I',NULL), (9,'equipe','Equipe','pt-br',NULL,'A',10)");
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, status) VALUES (10, 3, 'A')");
        foreach (['usuarios', 'usuarios-perfis', 'admin-environment'] as $modulo) {
            $this->sql("INSERT INTO modulos (id, language, status) VALUES ('$modulo', 'pt-br', 'A')");
            $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores', '$modulo')");
        }
        $this->sql("INSERT INTO modulos_operacoes (id, modulo_id, language, status) VALUES ('gerenciar-publicacao-api', 'admin-environment', 'pt-br', 'A')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores', 'gerenciar-publicacao-api')");
    }

    private function conexao(): PDO|mysqli
    {
        if ($this->conexao) return $this->conexao;
        if ($this->banco['tipo'] === 'sqlite') {
            $pdo = new PDO('sqlite:' . $this->banco['nome'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('PRAGMA busy_timeout = 5000');

            return $this->conexao = $pdo;
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        return $this->conexao = new mysqli($this->banco['host'], $this->banco['usuario'], $this->banco['senha'], $this->banco['nome']);
    }

    private function sql(string $sql): void
    {
        $this->conexao()->query($sql);
    }

    private function linhas(): array
    {
        $res = $this->conexao()->query('SELECT id_usuarios_perfis, nome, language, padrao FROM usuarios_perfis ORDER BY language, id_usuarios_perfis');

        return $res instanceof PDOStatement ? $res->fetchAll(PDO::FETCH_NUM) : $res->fetch_all();
    }

    private function padroes(): array
    {
        $padroes = [];
        foreach ($this->linhas() as [$id, , $idioma, $padrao]) if ($padrao !== null) $padroes[$idioma][] = (int)$id;

        return $padroes;
    }

    /** @return resource */
    private function processo(array $pedido, ?array &$pipes)
    {
        $pedido += ['banco' => $this->banco, 'pasta' => $this->pasta, 'idioma' => 'pt-br', 'versao' => 'pt-br:4'];

        return proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/PerfilPadraoProcesso.php', json_encode($pedido, JSON_THROW_ON_ERROR)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->pasta . '/erros.log', 'a']], $pipes);
    }

    private function resposta($processo, array $pipes): string
    {
        $linhas = explode("\n", trim((string)stream_get_contents($pipes[1])));
        proc_close($processo);

        return trim((string)end($linhas));
    }

    /** Dois processos no mesmo instante, com pausa dentro da trava para um esperar o outro. */
    private function juntos(array $a, array $b): array
    {
        $inicio = ['inicio' => microtime(true) + 0.7, 'pausa' => 300000];
        $pa = $this->processo($a + $inicio, $pipesA);
        $pb = $this->processo($b + $inicio, $pipesB);
        $codigos = [$this->resposta($pa, $pipesA), $this->resposta($pb, $pipesB)];
        sort($codigos);

        return $codigos;
    }
}

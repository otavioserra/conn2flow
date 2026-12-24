<?php
declare(strict_types=1);

/**
 * Banco e `.env` descartáveis para a autoridade administrativa (REQ-404 e REQ-405), com passos em processos separados.
 *
 * SQLite sempre. MariaDB quando `C2F_TEST_MARIADB` traz `host;usuario;senha;banco` de um banco DESCARTÁVEL cujo nome
 * começa com `c2f_onda<n>_` (as tabelas são recriadas a cada teste).
 *
 * Perfis: 1 e 3 administradores (en e pt-br), 2 e 4 consumidores, 5 editores (módulos comuns), 6 ex-equipe, 7 de equipe.
 * Contas: 10 no #1, 11 no #3, 12 no #4, 13 no #5, 14 inativa no #1, 15 membro da equipe da 10.
 */
trait AutoridadeBancoIsolado
{
    private const ESQUEMA = [
        'usuarios' => 'id_usuarios INTEGER PRIMARY KEY, id_usuarios_perfis INTEGER, id_usuarios_pai INTEGER, nome VARCHAR(50), usuario VARCHAR(50), email VARCHAR(80), status CHAR(1),'
            . ' id VARCHAR(80), id_hosts INTEGER, nome_conta VARCHAR(50), primeiro_nome VARCHAR(50), nome_do_meio VARCHAR(50), ultimo_nome VARCHAR(50), senha VARCHAR(255), versao INTEGER,'
            . ' data_criacao DATETIME, data_modificacao DATETIME',
        'usuarios_perfis' => 'id_usuarios_perfis INTEGER PRIMARY KEY, id VARCHAR(80), nome VARCHAR(80), language VARCHAR(10), status CHAR(1), id_usuarios_dono INTEGER,'
            . ' max_sub_users INTEGER, sub_users_active INTEGER, padrao INTEGER, versao INTEGER, data_criacao DATETIME, data_modificacao DATETIME',
        'modulos' => 'id VARCHAR(80), language VARCHAR(10), status CHAR(1)',
        'modulos_operacoes' => 'id VARCHAR(80), modulo_id VARCHAR(80), language VARCHAR(10), status CHAR(1)',
        'usuarios_perfis_modulos' => 'perfil VARCHAR(80), modulo VARCHAR(80)',
        'usuarios_perfis_modulos_operacoes' => 'perfil VARCHAR(80), operacao VARCHAR(80)',
        'usuarios_tokens' => 'id_usuarios INTEGER',
        'historico' => 'id_historico INTEGER PRIMARY KEY%s, id_usuarios INTEGER, modulo VARCHAR(80), id INTEGER, versao INTEGER, data DATETIME, campo VARCHAR(80),'
            . ' opcao VARCHAR(80), alteracao VARCHAR(80), valor_antes TEXT, valor_depois TEXT',
        'usuarios_api_tokens' => 'id_usuarios_api_tokens INTEGER PRIMARY KEY, id_usuarios INTEGER, status CHAR(1), data_modificacao DATETIME',
        'oauth2_tokens' => 'id_usuarios INTEGER',
    ];

    private string $pasta = '';
    private array $banco = [];
    /** `fuso` do PHP e `fuso_banco` da sessão dos processos auxiliares. */
    private array $fusos = [];

    public static function motores(): array
    {
        return ['sqlite' => ['sqlite'], 'mariadb' => ['mariadb']];
    }

    protected function tearDown(): void
    {
        if ($this->pasta === '') return;
        foreach (glob($this->pasta . '/{,.}*', GLOB_BRACE) ?: [] as $arquivo) if (is_file($arquivo)) unlink($arquivo);
        rmdir($this->pasta);
    }

    private function montar(string $motor, string $lista): void
    {
        if ($motor === 'mariadb') {
            $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
            if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
            if (!preg_match('/^c2f_onda\d+_/', $partes[3])) self::fail('Banco sem nome descartável');
            $this->banco = ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $partes);
        }
        if ($this->pasta === '') {
            $this->pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda2_b_' . bin2hex(random_bytes(6));
            mkdir($this->pasta, 0700);
        }
        if ($motor === 'sqlite') {
            $this->banco = ['tipo' => 'sqlite', 'nome' => $this->pasta . '/banco.sqlite'];
            // O Core liga o WAL ao conectar. Dois processos fazendo essa troca juntos no arquivo novo dão "database is locked".
            $this->sql('PRAGMA journal_mode=WAL');
        }

        foreach (self::ESQUEMA as $tabela => $colunas) {
            $this->sql("DROP TABLE IF EXISTS $tabela");
            $this->sql("CREATE TABLE $tabela (" . sprintf($colunas, $motor === 'mariadb' ? ' AUTO_INCREMENT' : '') . ')' . ($motor === 'mariadb' ? ' ENGINE=InnoDB' : ''));
        }
        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status, id_usuarios_dono, max_sub_users, sub_users_active) VALUES
            (1,'administradores','Administrators','en','A',NULL,-1,1), (2,'consumidores','Consumers','en','A',NULL,0,0), (3,'administradores','Administradores','pt-br','A',NULL,0,0),
            (4,'consumidores','Consumidores','pt-br','A',NULL,0,0), (5,'editores','Editores','pt-br','A',NULL,0,0), (6,'antigo','Antigo','pt-br','I',NULL,0,0), (7,'equipe-1','Equipe','pt-br','A',10,0,0)");
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id_usuarios_pai, nome, status) VALUES
            (10,1,NULL,'a','A'), (11,3,NULL,'b','A'), (12,4,NULL,'c','A'), (13,5,NULL,'d','A'), (14,1,NULL,'e','I'), (15,7,10,'f','A'), (16,6,NULL,'g','A')");
        foreach (range(10, 16) as $n) $this->sql("UPDATE usuarios SET id='c$n', usuario='u$n', email='u$n@example.invalid', senha='x', versao=1 WHERE id_usuarios=$n");
        foreach (['pt-br', 'en'] as $idioma) {
            foreach (['usuarios', 'usuarios-perfis', 'admin-environment', 'admin-paginas'] as $modulo) $this->sql("INSERT INTO modulos (id, language, status) VALUES ('$modulo','$idioma','A')");
            $this->sql("INSERT INTO modulos_operacoes (id, modulo_id, language, status) VALUES ('gerenciar-publicacao-api','admin-environment','$idioma','A'), ('permissao-comum','admin-paginas','$idioma','A')");
        }
        foreach (['administradores' => ['usuarios', 'usuarios-perfis', 'admin-environment', 'admin-paginas'], 'editores' => ['admin-paginas'], 'equipe-1' => ['admin-environment']] as $perfil => $modulos) {
            foreach ($modulos as $modulo) $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('$perfil','$modulo')");
        }
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores','gerenciar-publicacao-api'), ('equipe-1','gerenciar-publicacao-api'), ('editores','permissao-comum')");
        $this->sql('INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios) VALUES (57, 12)');
        $this->env($lista);
    }

    private function env(string $lista): void
    {
        file_put_contents($this->pasta . '/.env', "# comentário\r\nSITE_NAME=Antes\nAUTH_API_ALLOWED_PROFILES=\"$lista\" # lista\nOUTRA='intacto # e \$x'\n");
    }

    private function bytes(): string
    {
        return (string)file_get_contents($this->pasta . '/.env');
    }

    private function valores(): array
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

        return Dotenv\Dotenv::parse($this->bytes());
    }

    private function conexao(): PDO|mysqli
    {
        if ($this->banco['tipo'] === 'sqlite') {
            $pdo = new PDO('sqlite:' . $this->banco['nome'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
            return $pdo;
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $conexao = new mysqli($this->banco['host'], $this->banco['usuario'], $this->banco['senha'], $this->banco['nome']);
        $conexao->query('SET SESSION wait_timeout = 600'); // O servidor pode encerrar a conexão ociosa entre dois comandos.

        return $conexao;
    }

    private function sql(string $sql): void
    {
        static $aberta = [];
        $chave = implode('|', $this->banco);
        // Uma conexão por comando no SQLite evita segurar o arquivo; no MariaDB, reaproveita.
        if ($this->banco['tipo'] === 'sqlite') $this->conexao()->exec($sql);
        else ($aberta[$chave] ??= $this->conexao())->query($sql);
    }

    private function situacao(int $id): string
    {
        $linha = $this->conexao()->query("SELECT status FROM usuarios WHERE id_usuarios=$id");

        return (string)($linha instanceof PDOStatement ? $linha->fetchColumn() : $linha->fetch_row()[0]);
    }

    /** @return resource */
    private function processo(array $passos, float $inicio, array $filtros, ?array &$pipes)
    {
        $pedido = json_encode($this->fusos + ['banco' => $this->banco, 'pasta' => $this->pasta, 'inicio' => $inicio, 'passos' => $passos] + ($filtros ? ['filtros' => $filtros] : []), JSON_THROW_ON_ERROR);

        return proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/AutoridadeProcesso.php', $pedido],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->pasta . '/erros.log', 'a']], $pipes);
    }

    private function resposta($processo, array $pipes): array
    {
        $saida = (string)stream_get_contents($pipes[1]);
        proc_close($processo);
        $linhas = explode("\n", trim($saida));
        $json = json_decode((string)end($linhas), true);
        self::assertIsArray($json, $saida . @file_get_contents($this->pasta . '/erros.log'));

        return $json;
    }

    private function passos(array $passos, array $filtros = []): array
    {
        return $this->resposta($this->processo($passos, 0, $filtros, $pipes), $pipes);
    }

    /** Dois processos começando no mesmo instante. @return string[] Códigos em ordem alfabética. */
    private function juntos(array $a, array $b): array
    {
        $inicio = microtime(true) + 0.7;
        $pa = $this->processo($a, $inicio, [], $pipesA);
        $pb = $this->processo($b, $inicio, [], $pipesB);
        $codigos = [$this->resposta($pa, $pipesA)[0], $this->resposta($pb, $pipesB)[0]];
        sort($codigos);

        return $codigos;
    }

    private function ordenar(array $listas): array
    {
        array_walk($listas, static fn(&$lista) => sort($lista));

        return $listas;
    }
}

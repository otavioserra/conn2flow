<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** REQ-376 / BATCH-386: os atualizadores do Core e de plugins não criam administrador pela semente. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SementeAdministracaoReq376Test extends TestCase
{
    public static function atualizadores(): array
    {
        return ['core' => ['atualizacoes/atualizacoes-banco-de-dados.php'], 'plugin' => ['plugins/atualizacao-plugin-banco-de-dados.php']];
    }

    #[DataProvider('atualizadores')]
    public function testRecusaSoALinhaNovaQueCriariaAdministrador(string $atualizador): void
    {
        define('SDD_NO_AUTORUN', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/' . $atualizador;
        $pasta = sys_get_temp_dir() . '/c2f_onda5_f_' . bin2hex(random_bytes(6));
        mkdir($pasta);
        $GLOBALS['DB_DATA_DIR'] = $pasta . '/';
        $GLOBALS['CLI_OPTS'] = ['no-resource-removal' => true, 'orphans-mode' => 'ignore'];
        $GLOBALS['CHECKSUM_CHANGED_TABLES'] = null;

        $pdo = new SementeAdministracaoPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE usuarios_perfis_modulos (id_usuarios_perfis_modulos INTEGER PRIMARY KEY, perfil TEXT, modulo TEXT)");
        $pdo->exec("CREATE TABLE usuarios_perfis_modulos_operacoes (id_usuarios_perfis_modulos_operacoes INTEGER PRIMARY KEY, perfil TEXT, operacao TEXT)");
        $pdo->exec("CREATE TABLE modulos_operacoes (id_modulos_operacoes INTEGER PRIMARY KEY, id TEXT, modulo_id TEXT)");
        $pdo->exec("INSERT INTO modulos_operacoes (id, modulo_id) VALUES ('gerenciar-publicacao-api','admin-environment'), ('permissao-comum','admin-paginas')");
        // `suporte` já governa; `legado` recebeu a linha 3 numa versão anterior.
        $pdo->exec("INSERT INTO usuarios_perfis_modulos VALUES (1,'administradores','usuarios'), (2,'suporte','usuarios')");
        $pdo->exec("INSERT INTO usuarios_perfis_modulos_operacoes VALUES (1,'legado','gerenciar-publicacao-api')");
        $modulos = [[1, 'administradores', 'usuarios'], [2, 'suporte', 'usuarios'], [3, 'administradores', 'admin-environment'], [4, 'suporte', 'admin-environment'],
            [5, 'editores', 'admin-paginas'], [6, 'editores', 'admin-environment'], [7, 'consumidores', 'usuarios-perfis']];
        $operacoes = [[1, 'legado', 'gerenciar-publicacao-api'], [2, 'editores', 'permissao-comum'], [3, 'editores', 'gerenciar-publicacao-api']];
        $semente = ['usuarios_perfis_modulos' => array_map(static fn($l) => array_combine(['id_usuarios_perfis_modulos', 'perfil', 'modulo'], $l), $modulos),
            'usuarios_perfis_modulos_operacoes' => array_map(static fn($l) => array_combine(['id_usuarios_perfis_modulos_operacoes', 'perfil', 'operacao'], $l), $operacoes)];
        try {
            foreach ($semente as $tabela => $linhas) db_data_write_table($tabela, $linhas, $pasta);
            ob_start();
            try {
                $resumo = comparacaoDados($pdo);
                relatorioFinal($resumo);
            } finally {
                $saida = (string)ob_get_clean();
            }
        } finally {
            foreach (glob($pasta . '/*') as $arquivo) unlink($arquivo);
            rmdir($pasta);
        }

        self::assertSame([2, 1], [$resumo['usuarios_perfis_modulos']['refused'], $resumo['usuarios_perfis_modulos_operacoes']['refused']]);
        self::assertSame(array_slice($modulos, 0, 5), $pdo->query('SELECT * FROM usuarios_perfis_modulos ORDER BY 1')->fetchAll(PDO::FETCH_NUM));
        self::assertSame(array_slice($operacoes, 0, 2), $pdo->query('SELECT * FROM usuarios_perfis_modulos_operacoes ORDER BY 1')->fetchAll(PDO::FETCH_NUM));
        self::assertStringContainsString('editores/admin-environment, consumidores/usuarios-perfis', $saida);
        self::assertStringContainsString(tr('_seed_refused_total', ['qtd' => 3]), $saida);
    }
}

/** Traduz só a descoberta de tabela e coluna do MySQL. */
final class SementeAdministracaoPdo extends PDO
{
    private static function traduzir(string $sql): string
    {
        if ($sql === 'SHOW TABLES LIKE :t') return "SELECT name FROM sqlite_master WHERE type='table' AND name=:t";
        if (preg_match("/^SHOW COLUMNS FROM `([a-z_]+)`(?: LIKE '([a-z_]+)')?$/", $sql, $m)) {
            return "SELECT name AS Field FROM pragma_table_info('$m[1]')" . (isset($m[2]) ? " WHERE name='$m[2]'" : '');
        }

        return $sql;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return $fetchMode === null ? parent::query(self::traduzir($query)) : parent::query(self::traduzir($query), $fetchMode, ...$fetchModeArgs);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(self::traduzir($query), $options);
    }
}

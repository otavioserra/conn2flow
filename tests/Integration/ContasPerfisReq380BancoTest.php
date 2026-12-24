<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/**
 * REQ-380 / BATCH-390: o SQL dos filtros e a versão do perfil no SQLite e no MariaDB, com processos separados.
 *
 * Contas e perfis: ver `AutoridadeBancoIsolado`.
 */
final class ContasPerfisReq380BancoTest extends TestCase
{
    use AutoridadeBancoIsolado;

    #[DataProvider('motores')]
    public function testFiltrosNosDoisBancos(string $motor): void
    {
        $this->preparar($motor);
        $casos = [
            'filter_origin=team' => ['c15'], 'filter_origin=panel' => ['c13'], 'filter_origin=signup' => ['c11', 'c12', 'c16'], 'filter_origin=unknown' => ['c10', 'c14'],
            'filter_profile=administradores' => ['c10', 'c11', 'c14'], 'filter_confirmation=yes' => ['c11'],
            'filter_state=online' => ['c10', 'c12'], 'filter_state=offline' => ['c11', 'c13', 'c15', 'c16'], 'filter_state=suspended' => ['c14'],
            // O perfil da 14 administra, mas ela está suspensa; o da 16 está inativo; a 15 é da equipe.
            'filter_access=administrator' => ['c10', 'c11'], 'filter_access=privileged' => ['c10', 'c11'], 'filter_access=common' => ['c12', 'c13', 'c14', 'c15', 'c16'],
        ];
        $pedidos = array_map(static fn($query) => [$query, '', 0, 50], array_keys($casos));
        $pedidos[] = ['filter_access=common', '', 2, 2];
        $temBusca = $motor === 'mariadb'; // O adaptador SQLite do Core não tem `UCASE`, usado pela busca da listagem.
        if ($temBusca) $pedidos[] = ['filter_access=common', 'u16@', 0, 50];

        $saida = $this->pedir(['listar' => $pedidos]);
        foreach (array_values($casos) as $i => $ids) {
            sort($saida[$i][0]);
            self::assertSame([$ids, 7, count($ids)], array_slice($saida[$i], 0, 3), $pedidos[$i][0]);
        }
        $pagina = $saida[count($casos)];
        self::assertSame([2, 7, 5], [count($pagina[0]), $pagina[1], $pagina[2]]);
        if ($temBusca) self::assertSame([['c16'], 7, 1, ['Antigo']], $saida[count($casos) + 1]);
    }

    /** Duas telas abertas no mesmo estado: grava a primeira, e a segunda recebe a recusa em vez de sobrescrever. */
    #[DataProvider('motores')]
    public function testSoUmDosSalvamentosSimultaneosGrava(string $motor): void
    {
        $this->preparar($motor);
        $previa = $this->pedir(['gravar' => 'usuarios-z', 'previa' => true]);
        self::assertSame([['usuarios-z'], ['ativas' => 1, 'suspensas' => 0, 'equipe' => 0]], [$previa['diferencas']['modulo']['incluir'], $previa['contas']]);
        self::assertSame(1, $this->total("SELECT COUNT(*) FROM usuarios_perfis_modulos WHERE perfil='editores'"));

        $inicio = microtime(true) + 1.5;
        $a = $this->abrir(['gravar' => 'modulo-a', 'inicio' => $inicio, 'pausa' => 300000], $pipesA);
        $b = $this->abrir(['gravar' => 'modulo-b', 'inicio' => $inicio, 'pausa' => 300000], $pipesB);
        $codigos = [$this->resposta($a, $pipesA)[0], $this->resposta($b, $pipesB)[0]];
        sort($codigos);
        self::assertSame(['OBSOLETO', 'OK'], $codigos);
        self::assertSame(1, $this->total("SELECT COUNT(*) FROM usuarios_perfis_modulos WHERE perfil='editores' AND modulo LIKE 'modulo-%'"));
    }

    /** Sem conseguir ler o esquema não se sabe se há chaves de API: nada muda. Tabela que não existe é instalação antiga, e segue. */
    #[DataProvider('motores')]
    public function testSuspensaoFalhaFechadoSemOEsquema(string $motor): void
    {
        $this->preparar($motor);
        $this->sql('INSERT INTO oauth2_tokens (id_usuarios) VALUES (12)');
        $this->sql("UPDATE usuarios_api_tokens SET status='A' WHERE id_usuarios=12");
        $estado = fn() => [$this->total("SELECT COUNT(*) FROM usuarios WHERE id_usuarios=12 AND status='A'"), $this->total('SELECT COUNT(*) FROM usuarios_tokens WHERE id_usuarios=12'),
            $this->total('SELECT COUNT(*) FROM oauth2_tokens WHERE id_usuarios=12'), $this->total("SELECT COUNT(*) FROM usuarios_api_tokens WHERE id_usuarios=12 AND status='A'")];

        self::assertSame([false], $this->pedir(['suspender' => 12, 'esquema' => 'falhou']));
        self::assertSame([1, 1, 1, 1], $estado());
        self::assertSame([true], $this->pedir(['suspender' => 12]));
        self::assertSame([0, 0, 0, 0], $estado());

        $this->sql('DROP TABLE usuarios_api_tokens');
        self::assertSame([true], $this->pedir(['suspender' => 13]));
        self::assertSame(1, $this->total("SELECT COUNT(*) FROM usuarios WHERE id_usuarios=13 AND status='I'"));
    }

    private function preparar(string $motor): void
    {
        $this->montar($motor, '1');
        $auto = $motor === 'mariadb' ? ' AUTO_INCREMENT' : '';
        foreach (['tokens' => 'id_usuarios INTEGER, id VARCHAR(100)', 'hosts' => 'id_hosts INTEGER, id_usuarios INTEGER',
            'sessoes' => "id_sessoes INTEGER PRIMARY KEY$auto, id VARCHAR(100), acesso INTEGER",
            'sessoes_variaveis' => "id_sessoes_variaveis INTEGER PRIMARY KEY$auto, id_sessoes INTEGER, variavel TEXT, valor TEXT"] as $tabela => $colunas) {
            $this->sql("DROP TABLE IF EXISTS $tabela");
            $this->sql("CREATE TABLE $tabela ($colunas)");
        }
        foreach (['usuarios ADD email_confirmado INTEGER', 'usuarios_perfis ADD pagina_inicial VARCHAR(255)', 'usuarios_tokens ADD metodo_login VARCHAR(50)',
            'usuarios_tokens ADD expiration INTEGER', 'usuarios_tokens ADD data_criacao DATETIME'] as $coluna) $this->sql("ALTER TABLE $coluna");
        $agora = "'2099-01-01 00:00:00'"; // Longe do limite: o fuso do processo e o do banco podem diferir.
        $this->sql('UPDATE usuarios SET email_confirmado=1 WHERE id_usuarios=11');
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, metodo_login, expiration, data_criacao) VALUES (10, 'password', 0, $agora), (11, 'password', 0, '2020-01-01 00:00:00'),"
            . " (12, 'signup', " . (time() + 900) . ", $agora), (13, NULL, " . (time() - 900) . ", $agora), (NULL, 'signup', 1, $agora)");
        $this->sql("INSERT INTO tokens (id_usuarios, id) VALUES (16, 'new-register'), (10, 'outro'), (NULL, 'new-register')");
        $this->sql("INSERT INTO historico (modulo, id, campo) VALUES ('usuarios', 13, 'account-origin-panel'), ('usuarios', NULL, 'account-origin-panel'), ('modulos', 10, 'account-origin-panel')");
    }

    private function abrir(array $pedido, ?array &$pipes)
    {
        return proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/ContasPerfisReq380Processo.php', json_encode($pedido + ['banco' => $this->banco, 'pasta' => $this->pasta], JSON_THROW_ON_ERROR)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->pasta . '/erros.log', 'a']], $pipes);
    }

    private function pedir(array $pedido): array
    {
        $processo = $this->abrir($pedido, $pipes);

        return $this->resposta($processo, $pipes);
    }

    private function total(string $sql): int
    {
        $linha = $this->conexao()->query($sql);

        return (int)($linha instanceof PDOStatement ? $linha->fetchColumn() : $linha->fetch_row()[0]);
    }
}

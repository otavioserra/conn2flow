<?php
declare(strict_types=1);

use Phinx\Config\Config;
use Phinx\Migration\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AutenticadorPasskey.php';

/**
 * REQ-384 / BATCH-394: migração real e disputas entre pedidos simultâneos, cada um num processo.
 *
 * SQLite sempre; MariaDB com `C2F_TEST_MARIADB` (ver `AutoridadeBancoIsolado`).
 */
final class PasskeysDisputaReq384IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado {
        montar as private montarBase;
    }

    private const MIGRATIONS = ['20250723165534_create_sessoes_table.php' => 'CreateSessoesTable', '20250723165535_create_sessoes_variaveis_table.php' => 'CreateSessoesVariaveisTable',
        '20261224120000_create_usuarios_passkeys_table.php' => 'CreateUsuariosPasskeysTable'];
    private static string $migrations = '';

    #[DataProvider('motores')]
    public function testMigracaoRepetidaEDisputas(string $motor): void
    {
        $this->montar($motor);
        $primeiro = $this->cadastrar('s1');
        $colunas = $this->linhas('SELECT uid, contador, usos, revogado_em FROM usuarios_passkeys');

        // Banco restaurado sem o registro da migração: rodar de novo não falha nem mexe nas chaves.
        $this->sql('DROP TABLE phinxlog');
        $this->sql('DROP TABLE sessoes');
        $this->sql('DROP TABLE sessoes_variaveis');
        $this->migrar();
        self::assertSame($colunas, $this->linhas('SELECT uid, contador, usos, revogado_em FROM usuarios_passkeys'));

        // A mesma resposta em dois pedidos ao mesmo tempo: um desafio, uma entrada.
        $resposta = $primeiro->entrar($this->chamar('passkeys_login_opcoes', [], 's2'));
        self::assertSame(['DESAFIO', 'OK'], $this->disputar(['passkeys_login_concluir', [$resposta], 's2'], ['passkeys_login_concluir', [$resposta], 's2']));

        // Aparelho clonado: o mesmo contador em dois navegadores ao mesmo tempo.
        $clone = clone $primeiro;
        $a = $primeiro->entrar($this->chamar('passkeys_login_opcoes', [], 's3'));
        $b = $clone->entrar($this->chamar('passkeys_login_opcoes', [], 's4'));
        self::assertSame(['OK', 'RECUSADA'], $this->disputar(['passkeys_login_concluir', [$a], 's3'], ['passkeys_login_concluir', [$b], 's4']));
        self::assertSame([['contador' => '2', 'usos' => '2']], $this->linhas('SELECT contador, usos FROM usuarios_passkeys'));

        // Aparelho que não conta: as duas entradas valem, cada uma com o próprio desafio.
        $semContador = $this->cadastrar('s1');
        $a = $semContador->entrar($this->chamar('passkeys_login_opcoes', [], 's3'), ['contador' => 0]);
        $b = $semContador->entrar($this->chamar('passkeys_login_opcoes', [], 's4'), ['contador' => 0]);
        self::assertSame(['OK', 'OK'], $this->disputar(['passkeys_login_concluir', [$a], 's3'], ['passkeys_login_concluir', [$b], 's4']));

        // Só as duas chaves entram na conta (senha desligada na instalação): uma das revogações é recusada.
        [$um, $dois] = array_column($this->linhas('SELECT uid FROM usuarios_passkeys ORDER BY id_usuarios_passkeys'), 'uid');
        self::assertSame(['OK', 'ULTIMO_METODO'], $this->disputar(['perfil_usuario_passkey_revogar', [12, $um]], ['perfil_usuario_passkey_revogar', [12, $dois]]));
        self::assertCount(1, $this->linhas('SELECT uid FROM usuarios_passkeys WHERE revogado_em IS NULL'));
    }

    /** REQ-437: a data da chave sai no relógio do `NOW()` das outras datas da conta, seja qual for o fuso do PHP. */
    #[DataProvider('motores')]
    public function testDatasNoRelogioDoBanco(string $motor): void
    {
        $this->montar($motor);
        $this->cadastrar('s1');
        $epoch = 1798113600; // 2026-12-24 12:00:00 UTC
        $this->sql("UPDATE usuarios_passkeys SET criado_em=$epoch");

        // No SQLite o `NOW()` do Core é o relógio do PHP. No MariaDB os dois fusos são independentes.
        $casos = $motor === 'sqlite'
            ? [['fuso' => 'UTC'], '2026-12-24 12:00:00', ['fuso' => 'America/Sao_Paulo'], '2026-12-24 09:00:00', ['fuso' => 'Asia/Tokyo'], '2026-12-24 21:00:00']
            : [['fuso' => 'UTC', 'fuso_banco' => '-03:00'], '2026-12-24 09:00:00', ['fuso' => 'America/Sao_Paulo', 'fuso_banco' => '+00:00'], '2026-12-24 12:00:00',
                ['fuso' => 'Asia/Tokyo', 'fuso_banco' => '+05:30'], '2026-12-24 17:30:00'];
        foreach (array_chunk($casos, 2) as [$fusos, $esperada]) {
            $chave = $this->chamar('passkeys_listar', [12], 's', $fusos)[0];
            self::assertSame([$esperada, ''], [$chave['criada'], $chave['ultimo_uso']], json_encode($fusos));
        }

        $this->sql('UPDATE usuarios_passkeys SET ultimo_uso_em=' . ($epoch + 60));
        self::assertSame(str_replace(['00:00', '30:00'], ['01:00', '31:00'], end($casos)), $this->chamar('passkeys_listar', [12], 's', $fusos)[0]['ultimo_uso']);
    }

    public static function setUpBeforeClass(): void
    {
        self::$migrations = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda8_a_' . bin2hex(random_bytes(6));
        mkdir(self::$migrations, 0700);
        // Os arquivos reais, uma vez só: outro teste do mesmo processo pode já ter carregado a classe.
        foreach (self::MIGRATIONS as $arquivo => $classe) {
            file_put_contents(self::$migrations . '/' . $arquivo, "<?php\nif (!class_exists('$classe', false)) require_once " . var_export(CONN2FLOW_GESTOR_ROOT . '/db/migrations/' . $arquivo, true) . ";\n");
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (array_keys(self::MIGRATIONS) as $arquivo) unlink(self::$migrations . '/' . $arquivo);
        rmdir(self::$migrations);
    }

    private function montar(string $motor): void
    {
        $this->montarBase($motor, '1');
        foreach (['phinxlog', 'sessoes', 'sessoes_variaveis', 'usuarios_passkeys', 'usuarios_provedores'] as $tabela) $this->sql("DROP TABLE IF EXISTS $tabela");
        $this->sql('CREATE TABLE usuarios_provedores (usuario_id INTEGER, provider_name VARCHAR(40))');
        $this->migrar();
    }

    private function migrar(): void
    {
        $banco = $this->banco['tipo'] === 'sqlite' ? ['adapter' => 'sqlite', 'name' => $this->banco['nome'], 'suffix' => '']
            : ['adapter' => 'mysql', 'host' => $this->banco['host'], 'user' => $this->banco['usuario'], 'pass' => $this->banco['senha'], 'name' => $this->banco['nome'], 'charset' => 'utf8mb4'];
        $manager = new Manager(new Config(['paths' => ['migrations' => self::$migrations], 'environments' => ['default_migration_table' => 'phinxlog', 'teste' => $banco]]), new ArrayInput([]), new NullOutput());
        $manager->migrate('teste');
        $manager->getEnvironment('teste')->getAdapter()->disconnect();
    }

    private function cadastrar(string $sessao): AutenticadorPasskey
    {
        $aparelho = new AutenticadorPasskey('teste.invalid');
        $opcoes = $this->chamar('passkeys_cadastro_opcoes', [12, 'u12', 'Conta', 'login'], $sessao);
        self::assertSame('OK', $this->chamar('passkeys_cadastro_concluir', [12, 'login', $aparelho->criar($opcoes, ['contador' => 0]), "D'Ávila \\ 🔑"], $sessao)['code']);
        self::assertSame("D'Ávila \\ 🔑", $this->linhas('SELECT nome FROM usuarios_passkeys ORDER BY id_usuarios_passkeys DESC LIMIT 1')[0]['nome']);

        return $aparelho;
    }

    private function chamar(string $funcao, array $argumentos, string $sessao = 's', array $fusos = []): array
    {
        $processo = $this->abrir([$funcao, $argumentos, $sessao], 0, $pipes, $fusos);

        return $this->resposta($processo, $pipes);
    }

    /** Dois processos no mesmo instante. @return string[] Códigos em ordem alfabética. */
    private function disputar(array $a, array $b): array
    {
        $inicio = microtime(true) + 1.0;
        $pa = $this->abrir($a, $inicio, $pipesA);
        $pb = $this->abrir($b, $inicio, $pipesB);
        $codigos = [$this->resposta($pa, $pipesA)['code'], $this->resposta($pb, $pipesB)['code']];
        sort($codigos);

        return $codigos;
    }

    /** @return resource */
    private function abrir(array $chamada, float $inicio, ?array &$pipes, array $fusos = [])
    {
        [$funcao, $argumentos, $sessao] = $chamada + [2 => 's'];

        return proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/PasskeysReq384Processo.php',
            json_encode($fusos + ['banco' => $this->banco, 'inicio' => $inicio, 'sessao' => $sessao, 'chamar' => [$funcao, $argumentos]], JSON_THROW_ON_ERROR)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->pasta . '/erros.log', 'a']], $pipes);
    }

    private function linhas(string $sql): array
    {
        $resultado = $this->conexao()->query($sql);
        $linhas = $resultado instanceof PDOStatement ? $resultado->fetchAll(PDO::FETCH_ASSOC) : $resultado->fetch_all(MYSQLI_ASSOC);

        return array_map(static fn($linha) => array_map(static fn($valor) => $valor === null ? null : (string)$valor, $linha), $linhas);
    }
}

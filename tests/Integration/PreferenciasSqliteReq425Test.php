<?php
declare(strict_types=1);

use Conn2Flow\Cli\Support\DemoSqlitePhinxAdapter;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-425 (BL-118): preferências, Gravatar, favoritos e contador da API gravados em SQLite pelo código real do Core, com as
 * tabelas criadas pelas migrations reais. A conferência lê o arquivo por outra conexão, nunca o cache da requisição.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PreferenciasSqliteReq425Test extends TestCase
{
    private string $arquivo = '';
    private ?PDO $outra = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite required');
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        foreach (['banco', 'banco-sqlite', 'demo-sqlite-migrations', 'interface', 'usuario-preferencias', 'admin-topbar'] as $b) {
            require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$b.php";
        }
        $this->arquivo = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req425-' . bin2hex(random_bytes(6)) . '.sqlite';
        DemoSqlitePhinxAdapter::migrate(banco_sqlite_conectar($this->arquivo), CONN2FLOW_GESTOR_ROOT);
        $GLOBALS['_BANCO'] = ['tipo' => 'sqlite', 'nome' => $this->arquivo, 'arquivo' => $this->arquivo];
        $this->outra = new PDO('sqlite:' . $this->arquivo, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    protected function tearDown(): void
    {
        $this->outra = null;
        unset($GLOBALS['_BANCO']['conexao']);
        gc_collect_cycles();
        if ($this->arquivo !== '') foreach (['', '-wal', '-shm'] as $s) if (is_file($this->arquivo . $s)) unlink($this->arquivo . $s);
    }

    /** @return list<string> */
    private function ler(string $sql): array
    {
        return array_map(static fn(array $l): string => implode('|', $l), $this->outra->query($sql)->fetchAll(PDO::FETCH_NUM));
    }

    private function preferencias(): array
    {
        return $this->ler('SELECT id_usuarios, chave, valor FROM usuarios_preferencias ORDER BY id_usuarios, chave');
    }

    public function testPreferenciaInsereAtualizaEIsolaUsuariosEChaves(): void
    {
        self::assertTrue(usuario_preferencia_salvar('admin_content_width', 'expanded', 901));
        self::assertSame(['901|admin_content_width|expanded'], $this->preferencias());
        foreach (['full', 'full'] as $valor) {
            self::assertTrue(usuario_preferencia_salvar('admin_content_width', $valor, 901));
            self::assertSame(['901|admin_content_width|full'], $this->preferencias());
        }
        self::assertTrue(usuario_preferencia_salvar('admin_content_width', 'normal', 902));
        self::assertTrue(usuario_preferencia_salvar('editbar_ativa', '0', 901));
        self::assertSame(['901|admin_content_width|full', '901|editbar_ativa|0', '902|admin_content_width|normal'], $this->preferencias());

        // Requisição nova: sem cache, o Core lê o que ficou no banco.
        unset($GLOBALS['_GESTOR']['usuario-preferencias-cache'], $GLOBALS['_GESTOR']['usuario-gravatar-cache']);
        self::assertSame(['full', '0', 'normal', '1'], [usuario_preferencia_obter('admin_content_width', null, 901), usuario_preferencia_obter('editbar_ativa', null, 901),
            usuario_preferencia_obter('admin_content_width', null, 902), usuario_preferencia_obter('editbar_ativa', null, 902)]);
    }

    public function testVerificacaoDoGravatarRenovaAMesmaLinha(): void
    {
        $hash = str_repeat('a', 64);
        self::assertTrue(gestor_usuario_gravatar_gravar(901, null, $hash, 100));
        self::assertTrue(gestor_usuario_gravatar_gravar(901, true, $hash, 200));
        self::assertSame(['901|' . USUARIO_GRAVATAR_CHAVE . "|sim:$hash:200"], $this->preferencias());
    }

    public function testFavoritosPeloEndpointDaTopbar(): void
    {
        // As permissões ficam em gestor.php, que é o roteador inteiro.
        if (!function_exists('gestor_permissao_modulo')) eval('function gestor_permissao_modulo(...$a){ return true; }');
        if (!function_exists('gestor_acesso')) eval('function gestor_acesso(...$a){ return true; }');
        $this->outra->exec("INSERT INTO modulos (id, nome, language, status) VALUES ('req425', 'Fictício', 'pt-br', 'A')");
        foreach (['um', 'dois'] as $id) {
            $this->outra->exec("INSERT INTO paginas (id, nome, caminho, modulo, opcao, raiz, language, status) VALUES ('$id', '$id', 'req425/$id/', 'req425', 'listar', 1, 'pt-br', 'A')");
        }
        $GLOBALS['_GESTOR']['ajax'] = false;
        $GLOBALS['_GESTOR']['modulo-id'] = 'req425';
        $GLOBALS['_GESTOR']['bibliotecas-dados'] = ['interface' => ['interface.php']];

        self::assertSame(['um'], $this->favoritar(901, 'um'));
        self::assertSame(['um', 'dois'], $this->favoritar(901, 'dois'));
        self::assertSame(['um', 'dois'], $this->favoritar(901, 'um'), 'repetir não duplica nem muda a ordem');
        self::assertSame(['um'], $this->favoritar(902, 'um'));
        self::assertSame(['901|um|1', '901|dois|2', '902|um|1'], $this->ler('SELECT id_usuarios, pagina_id, ordem FROM usuarios_topbar_favoritos ORDER BY id_usuarios, ordem'));

        // Instalação que ainda não tem a coluna `ordem`.
        $this->outra->exec('DELETE FROM usuarios_topbar_favoritos');
        $this->outra->exec('ALTER TABLE usuarios_topbar_favoritos DROP COLUMN ordem');
        banco_campos_nomes_limpar_cache();
        self::assertSame(['um'], $this->favoritar(901, 'um'));
        self::assertSame(['um'], $this->favoritar(901, 'um'));
        self::assertSame(['901|um'], $this->ler('SELECT id_usuarios, pagina_id FROM usuarios_topbar_favoritos'));
    }

    /** @return list<string> */
    private function favoritar(int $usuario, string $pagina): array
    {
        global $_GESTOR;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $_REQUEST = ['paginaId' => $pagina];
        $_GESTOR['usuario-id'] = $usuario;
        $_GESTOR['ajax-opcao'] = 'admin-topbar-adicionar';
        http_response_code(200);
        admin_topbar_ajax();
        self::assertSame(200, http_response_code(), json_encode($_GESTOR['ajax-json']));
        return array_column($_GESTOR['ajax-json']['data']['favoritos'], 'id');
    }

    public function testContadorDaApiAcumulaPorJanela(): void
    {
        // api.php executa o roteador ao ser carregado: só a função do contador é extraída, sem mudar o texto dela.
        self::assertSame(1, preg_match('/^function api_rate_limit_contabilizar\(.*?^}/ms', (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api.php'), $m));
        eval($m[0]);
        $contar = static fn(string $quem, int $janela): ?int => api_rate_limit_contabilizar('GET:x', $quem, $janela);
        self::assertSame([1, 2, 3, 1, 1], [$contar('ip:192.0.2.1', 0), $contar('ip:192.0.2.1', 0), $contar('ip:192.0.2.1', 0), $contar('ip:192.0.2.1', 3600), $contar('ip:192.0.2.2', 0)]);
        self::assertSame(['3', '1', '1'], $this->ler('SELECT request_count FROM api_rate_limits ORDER BY id_api_rate_limits'));
    }
}

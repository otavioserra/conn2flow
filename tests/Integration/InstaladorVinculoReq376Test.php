<?php
declare(strict_types=1);

use Phinx\Config\Config;
use Phinx\Migration\Manager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/administracao-vinculo.php';
require_once CONN2FLOW_ROOT . '/gestor-instalador/src/Translator.php';
require_once CONN2FLOW_ROOT . '/gestor-instalador/src/helpers.php';
require_once CONN2FLOW_ROOT . '/gestor-instalador/src/Installer.php';

/** REQ-376 / BATCH-386: a instalação nova nasce em observação, com conta, perfil e vínculo juntos ou nada. O instalador só fala MySQL. */
final class InstaladorVinculoReq376Test extends TestCase
{
    use AutoridadeBancoIsolado {
        tearDown as private limparBase;
    }

    private const DOMINIO = 'instalador.invalid';
    private const MIGRATION = '20261223210000_create_usuarios_administracao_table.php';

    private string $gestor = '';
    private ?Installer $instalador = null;
    private array $dados = [];

    /** Uma pasta para a classe toda: o Phinx carrega a migration pelo caminho, e a classe dela só pode existir uma vez. */
    private static string $migrations = '';

    public static function setUpBeforeClass(): void
    {
        self::$migrations = sys_get_temp_dir() . '/c2f_onda5_f_' . bin2hex(random_bytes(6));
        mkdir(self::$migrations, 0700);
        // Outro teste do mesmo processo pode já ter carregado a classe da migration.
        file_put_contents(self::$migrations . '/' . self::MIGRATION, "<?php if (!class_exists('CreateUsuariosAdministracaoTable', false)) require_once "
            . var_export(CONN2FLOW_GESTOR_ROOT . '/db/migrations/' . self::MIGRATION, true) . ';');
    }

    public static function tearDownAfterClass(): void
    {
        unlink(self::$migrations . '/' . self::MIGRATION);
        rmdir(self::$migrations);
    }

    protected function setUp(): void
    {
        $this->gestor = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda5_f_' . bin2hex(random_bytes(6));
        foreach (['bibliotecas', 'autenticacoes/' . self::DOMINIO] as $pasta) mkdir($this->gestor . '/' . $pasta, 0700, true);
        file_put_contents($this->gestor . '/bibliotecas/administracao-vinculo.php', '<?php require_once ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/administracao-vinculo.php', true) . ';');
        copy(CONN2FLOW_GESTOR_ROOT . '/autenticacoes.exemplo/dominio/.env', $this->gestor . '/autenticacoes/' . self::DOMINIO . '/.env');
    }

    protected function tearDown(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->gestor, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir((string)$item) : unlink((string)$item);
        }
        rmdir($this->gestor);
        $this->limparBase();
    }

    public function testEnvNasceComIdentificadorProprioEEmObservacao(): void
    {
        $ids = [];
        foreach ([1, 2] as $vez) {
            $this->instalar('configureEnvFile', $this->gestor . '/autenticacoes/' . self::DOMINIO);
            $env = Dotenv\Dotenv::parse((string)file_get_contents($this->gestor . '/autenticacoes/' . self::DOMINIO . '/.env'));
            self::assertSame('observacao', admin_modo($env));
            self::assertNotSame('', $ids[] = admin_instalacao_id($env));
        }
        self::assertNotSame($ids[0], $ids[1]);
    }

    public function testContaPerfilEVinculoJuntosESemDuplicarNaRepeticao(): void
    {
        $env = $this->preparar();
        Translator::getInstance()->load('en');
        $this->instalar('ensureAdminUser');
        $this->instalar('ensureAdminUser');
        $vinculos = $this->linhas('SELECT * FROM usuarios_administracao');
        self::assertCount(1, $vinculos);
        self::assertSame([1, 'instalador', 'ativo'], [(int)$vinculos[0]['id_usuarios'], $vinculos[0]['origem'], $vinculos[0]['estado']]);
        self::assertTrue(admin_lacre_confere($vinculos[0], $env['USUARIO_HASH_PASSWORD']));
        self::assertSame($env['INSTALACAO_ID'], $vinculos[0]['instalacao_id']);
        self::assertSame([['id_usuarios_perfis' => 1, 'status' => 'A']], $this->contas());
        self::assertSame([], $this->avisos());
        self::assertSame('Administrator created by the installer', $vinculos[0]['motivo']);
    }

    public function testFalhaNoVinculoNaoDeixaContaEInterrompe(): void
    {
        $this->preparar();
        $this->sql('DROP TABLE usuarios_administracao');
        try {
            $this->instalar('ensureAdminUser');
            self::fail('A instalação seguiu sem vínculo');
        } catch (Exception $erro) {
            self::assertSame(__('error_admin_account'), $erro->getMessage());
        }
        self::assertSame([], $this->contas());
    }

    public function testInstalarPorCimaNaoPromoveContaDeOutroPerfil(): void
    {
        $this->preparar();
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, status) VALUES (1, 4, 'A')");
        $this->instalar('ensureAdminUser');
        self::assertSame([['id_usuarios_perfis' => 4, 'status' => 'A']], $this->contas());
        self::assertSame([], $this->linhas('SELECT * FROM usuarios_administracao'));
        self::assertSame([__('admin_link_not_granted')], $this->avisos());
    }

    public function testPacoteDeCoreAntigoSegueComoAntes(): void
    {
        $this->preparar();
        $this->sql('DROP TABLE usuarios_administracao');
        unlink($this->gestor . '/bibliotecas/administracao-vinculo.php');
        $this->instalar('ensureAdminUser');
        self::assertSame([['id_usuarios_perfis' => 1, 'status' => 'A']], $this->contas());
        self::assertSame([], $this->avisos());
    }

    /** REQ-377: só instalação que começa sem contas passa a exigir o aplicativo; por cima, fica o que já valia. */
    public function testSoInstalacaoNovaExigeOAplicativoDeQuemAdministra(): void
    {
        $this->montar('mariadb', '1');
        mkdir($this->gestor . '/autenticacoes.exemplo/dominio', 0700, true);
        file_put_contents($this->gestor . '/bibliotecas/autenticacao.php', '<?php require_once ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autenticacao.php', true) . ';');
        $modelo = $this->gestor . '/autenticacoes.exemplo/dominio/.env';
        copy(CONN2FLOW_GESTOR_ROOT . '/autenticacoes.exemplo/dominio/.env', $modelo);
        $env = $this->gestor . '/autenticacoes/' . self::DOMINIO . '/.env';
        $instalar = function (array $dados = []) use ($env): ?string {
            $this->dados = $dados;
            $this->instalar('setupAuthenticationFiles', $this->gestor);

            return Dotenv\Dotenv::parse((string)file_get_contents($env))['AUTH_2FA_ADMIN_REQUIRED'] ?? null;
        };
        // Banco com contas.
        self::assertSame('false', $instalar());
        self::assertSame('false', $instalar(['clean_install' => '0']));
        self::assertSame('true', $instalar(['clean_install' => '1']));
        self::assertSame('true', $instalar(), 'por cima de quem já exigia, continua');
        unlink($env);
        self::assertSame('false', $instalar(['db_pass' => 'errada']), 'sem ler o banco, não liga');
        // Banco sem contas ou sem tabelas.
        $this->sql('DELETE FROM usuarios');
        self::assertSame('true', $instalar());
        unlink($env);
        $this->sql('DROP TABLE usuarios');
        self::assertSame('true', $instalar());

        // Core anterior: o modelo não tem a chave e nada é prometido.
        file_put_contents($modelo, preg_replace('/^AUTH_2FA_ADMIN_REQUIRED=.*\R/m', '', (string)file_get_contents($modelo)));
        self::assertNull($instalar(['clean_install' => '1']));
        self::assertStringNotContainsString(__('success_2fa_title'), $this->sucesso());
    }

    public function testPaginaDeSucessoAvisaSobreOPrimeiroAcesso(): void
    {
        $pasta = $this->gestor . '/autenticacoes/' . self::DOMINIO;
        foreach (['pt-br', 'en'] as $idioma) {
            Translator::getInstance()->load($idioma);
            self::assertNotSame('success_2fa_message', __('success_2fa_message'));
            $this->instalar('configureEnvFile', $pasta);
            self::assertStringNotContainsString(__('success_2fa_title'), $this->sucesso($idioma));
            $this->instalar('configureEnvFile', $pasta, true);
            self::assertStringContainsString(htmlspecialchars(__('success_2fa_message'), ENT_QUOTES), $this->sucesso($idioma));
        }
    }

    private function sucesso(string $idioma = 'pt-br'): string
    {
        return (string)(new ReflectionMethod(Installer::class, 'getSuccessPageHtml'))->invoke($this->instalador, $idioma);
    }

    /** Banco com perfis e tabela de vínculos, sem a conta 1, e o `.env` que a etapa anterior gravaria. */
    private function preparar(): array
    {
        $this->montar('mariadb', '1');
        $this->sql('ALTER TABLE usuarios ADD UNIQUE (email)');
        foreach (['usuarios_administracao', 'phinxlog'] as $tabela) $this->sql("DROP TABLE IF EXISTS $tabela");
        $banco = ['adapter' => 'mysql', 'host' => $this->banco['host'], 'user' => $this->banco['usuario'], 'pass' => $this->banco['senha'], 'name' => $this->banco['nome'], 'charset' => 'utf8mb4'];
        $manager = new Manager(new Config(['paths' => ['migrations' => self::$migrations], 'environments' => ['default_migration_table' => 'phinxlog', 'teste' => $banco]]), new ArrayInput([]), new NullOutput());
        $manager->migrate('teste');
        $manager->getEnvironment('teste')->getAdapter()->disconnect();
        $this->instalar('configureEnvFile', $this->gestor . '/autenticacoes/' . self::DOMINIO);

        return Dotenv\Dotenv::parse((string)file_get_contents($this->gestor . '/autenticacoes/' . self::DOMINIO . '/.env'));
    }

    private function instalar(string $etapa, string|bool ...$argumentos): void
    {
        $classe = new ReflectionClass(Installer::class);
        $this->instalador = $classe->newInstanceWithoutConstructor();
        foreach (['data' => $this->dados + ['install_path' => $this->gestor, 'domain' => self::DOMINIO, 'db_host' => $this->banco['host'] ?? 'localhost', 'db_name' => $this->banco['nome'] ?? 'x',
            'db_user' => $this->banco['usuario'] ?? 'x', 'db_pass' => $this->banco['senha'] ?? '', 'admin_name' => 'Pessoa Teste', 'admin_email' => 'pessoa@example.invalid', 'admin_pass' => 'senha-de-teste'],
            'baseDir' => $this->gestor, 'tempDir' => $this->gestor . '/temp', 'logFile' => $this->gestor . '/installer.log', 'webServer' => 'apache', 'avisos' => []] as $campo => $valor) {
            $classe->getProperty($campo)->setValue($this->instalador, $valor);
        }
        (new ReflectionMethod(Installer::class, $etapa))->invoke($this->instalador, ...$argumentos);
    }

    private function avisos(): array
    {
        return array_values((new ReflectionProperty(Installer::class, 'avisos'))->getValue($this->instalador));
    }

    private function contas(): array
    {
        return array_map(static fn($c) => ['id_usuarios_perfis' => (int)$c['id_usuarios_perfis'], 'status' => $c['status']], $this->linhas('SELECT id_usuarios_perfis, status FROM usuarios WHERE id_usuarios=1'));
    }

    private function linhas(string $sql): array
    {
        return $this->conexao()->query($sql)->fetch_all(MYSQLI_ASSOC);
    }
}

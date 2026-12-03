<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/demo-snapshot.php';

final class DemoEphemeralReq331Test extends TestCase
{
    private string $workspace;
    private array $oldGestor;
    private array $oldBanco;
    private array $oldEnv;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        $this->oldGestor = $_GESTOR;
        $this->oldBanco = $_BANCO;
        $this->oldEnv = $_ENV;
        $this->workspace = sys_get_temp_dir() . '/c2f-req331-' . bin2hex(random_bytes(8));
        mkdir($this->workspace, 0700);
    }

    protected function tearDown(): void
    {
        global $_GESTOR, $_BANCO;
        $_GESTOR = $this->oldGestor;
        $_BANCO = $this->oldBanco;
        $_ENV = $this->oldEnv;
        demo_remover_arquivos($this->workspace);
    }

    public function testExecutableAndZipUploadsAreRejectedBeforeDispatch(): void
    {
        foreach (['fixture.php', 'fixture.PHTML', 'fixture.php.png', '.user.ini', 'fixture.zip', 'fixture.svg', 'fixture.png:php'] as $name) {
            self::assertFalse(demo_upload_permitido($name), $name);
        }
        self::assertTrue(demo_upload_permitido(['photo.png', ['sample.pdf']]));
        self::assertFalse(demo_upload_permitido(['photo.png', ['fixture.exe']]));
        self::assertFalse(demo_modulo_permitido('admin-plugins', null));
        self::assertFalse(demo_modulo_permitido('admin-arquivos', 'external'));
    }

    public function testEnvironmentSettingsHideAndPreserveTheRealFile(): void
    {
        global $_GESTOR;
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        $_GESTOR['AUTH_PATH_SERVER'] = $this->workspace . '/';
        $env = $this->workspace . '/.env';
        $original = "SITE_NAME=fixture\nEMAIL_PASS=fixture-only\n";
        file_put_contents($env, $original);
        $_ENV['DEMO_MODE'] = 'ephemeral';
        self::assertSame([], admin_environment_env_read());
        self::assertFalse(admin_environment_env_write(['SITE_NAME' => 'changed']));
        self::assertSame($original, file_get_contents($env));
    }

    public function testEmailIsSimulatedOnlyWhenDatabaseBelongsToDemo(): void
    {
        global $_GESTOR, $_BANCO;
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';
        $_ENV['DEMO_MODE'] = 'ephemeral';
        $base = $this->workspace . '/session';
        $_GESTOR['demo-base'] = $base;
        $_BANCO = ['tipo' => 'sqlite', 'arquivo' => $base . '.sqlite'];
        self::assertTrue(comunicacao_email(['subject' => 'demo message']));
        self::assertTrue(comunicacao_email_transmitir(['message' => ['subject' => 'demo only']], [])['ok']);
        self::assertFalse(comunicacao_enviar('webhook', [], [])['aceito']);
        $messages = $_BANCO['conexao']->query('SELECT payload FROM demo_outbox ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['{"subject":"demo message"}', '{"message":{"subject":"demo only"}}'], $messages);
        $_BANCO['arquivo'] = $this->workspace . '/other.sqlite';
        self::assertFalse(comunicacao_email([]));
        self::assertFileDoesNotExist($_BANCO['arquivo']);
    }

    public function testExpiredDatabaseAndUploadsAreCollectedWhileActiveSessionIsPreserved(): void
    {
        $old = $this->workspace . '/' . str_repeat('a', 64);
        $active = $this->workspace . '/' . str_repeat('b', 64);
        touch($old . '.sqlite', time() - 400);
        mkdir($old . '.uploads');
        file_put_contents($old . '.uploads/test.png', 'fixture');
        touch($active . '.sqlite');
        demo_coletar($this->workspace, time() - 60, 'bb');
        self::assertFileDoesNotExist($old . '.sqlite');
        self::assertDirectoryDoesNotExist($old . '.uploads');
        self::assertFileExists($active . '.sqlite');
    }

    public function testSnapshotRejectsInvalidSignatureAndSignedNonSqliteData(): void
    {
        global $_GESTOR;
        $_GESTOR['openssl-path'] = $this->workspace . '/';
        file_put_contents($this->workspace . '/privada.key', 'fixture-signing-key');
        $candidate = $this->workspace . '/candidate';
        $gzip = gzencode('invalid header');
        try {
            demo_gravar_snapshot($candidate, $gzip, str_repeat('0', 64));
            self::fail('Unsigned backup was accepted');
        } catch (UnexpectedValueException $error) {
            self::assertSame('DEMO_SNAPSHOT_SIGNATURE', $error->getMessage());
        }
        self::assertFileDoesNotExist($candidate);

        $this->expectExceptionMessage('DEMO_SNAPSHOT_HEADER');
        demo_gravar_snapshot($candidate, $gzip, demo_assinar_snapshot($gzip));
    }
}

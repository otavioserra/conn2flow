<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

/**
 * REQ-336: a conexão distribuída pertence à instalação. O bundle fica cifrado no banco do cliente,
 * sobrevive ao logout/troca de usuário local e só sai por "Desconectar" ou recusa do Central.
 */
final class ModuloDistribuidoConexaoPersistenteReq336Test extends TestCase
{
    private array $configAnterior = [];
    private ?string $sessaoAnterior = null;
    private PDO $pdo;

    protected function setUp(): void
    {
        global $_CONFIG, $_GESTOR;
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('PDO SQLite indisponível');
        $this->configAnterior = $_CONFIG;
        $this->sessaoAnterior = $_GESTOR['session-id'] ?? null;
        unset($_GESTOR['session-id']); // logout: não há sessão local nenhuma
        $_CONFIG['modulo-distribuido'] = ['app-id' => 'app-fixture', 'secret' => 'fixture-secret',
            'central-url' => 'https://central.example/', 'confirmacao-origem' => false];
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        $this->pdo->prepare("INSERT INTO distributed_exchanges VALUES (?,'panel-pause','',2147483647,1)")
            ->execute([hash('sha256', 'panel-pause|app-fixture')]);
    }

    protected function tearDown(): void
    {
        global $_CONFIG, $_GESTOR;
        $_CONFIG = $this->configAnterior;
        if ($this->sessaoAnterior !== null) $_GESTOR['session-id'] = $this->sessaoAnterior;
    }

    private function conectar(int $expiraEm = 3600): void
    {
        self::assertTrue(modulo_distribuido_persistir_token('modulo-distribuido-token',
            ['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_in' => $expiraEm], null, $this->pdo));
    }

    private function transporteRefresh(array &$chamadas, ?string $erro = null): callable
    {
        return static function ($url, $body) use (&$chamadas, $erro) {
            $chamadas[] = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if ($erro !== null) return json_encode(['status' => 'error', 'message' => $erro]);
            $resposta = json_encode(['access_token' => 'access-2', 'refresh_token' => 'refresh-2', 'expires_in' => 3600,
                'modulo' => 'products', 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))]);
            return json_encode(['status' => 'success', 'data' => ['body' => base64_encode($resposta),
                'signature' => modulo_distribuido_assinar($resposta, 'fixture-secret')]]);
        };
    }

    public function testBundleIsEncryptedInTheInstallationDatabaseAndSurvivesLocalLogout(): void
    {
        $this->conectar();
        $bruto = (string)$this->pdo->query("SELECT payload FROM distributed_exchanges WHERE kind='install-bundle'")->fetchColumn();
        self::assertNotSame('', $bruto);
        self::assertStringNotContainsString('access-1', $bruto);
        self::assertStringNotContainsString('refresh-1', $bruto);
        self::assertStringNotContainsString('access-1', (string)base64_decode($bruto));

        // admin ➔ logout ➔ operador ➔ logout ➔ admin: nenhuma sessão local existe e a conexão continua.
        foreach (['admin', 'operador', 'admin'] as $usuario) {
            $resolvido = modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo);
            self::assertSame(['estado' => 'ativo', 'token' => 'access-1'], $resolvido, $usuario);
        }
        self::assertTrue(modulo_distribuido_bundle_existe($this->pdo));
    }

    public function testTamperedOrForeignBundleDoesNotOpen(): void
    {
        global $_CONFIG;
        $this->conectar();
        $_CONFIG['modulo-distribuido']['secret'] = 'outro-segredo';
        self::assertNull(modulo_distribuido_bundle_ler($this->pdo));
        self::assertSame('login', modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo)['estado']);
    }

    public function testExpiredAccessTokenRefreshesOnceAndStoresTheRotatedBundle(): void
    {
        $this->conectar(0);
        $chamadas = [];
        $transporte = $this->transporteRefresh($chamadas);
        $primeiro = modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo, $transporte);
        self::assertSame(['estado' => 'ativo', 'token' => 'access-2'], $primeiro);
        // Segunda aba/usuário depois da renovação: lê o bundle rotacionado, sem novo refresh.
        $segundo = modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo, $transporte);
        self::assertSame(['estado' => 'ativo', 'token' => 'access-2'], $segundo);
        self::assertCount(1, $chamadas);
        self::assertSame('refresh-1', $chamadas[0]['refresh_token']);
        self::assertSame('refresh-2', modulo_distribuido_bundle_ler($this->pdo)['refresh_token']);
    }

    public function testRefusedRefreshClearsTheBundleButTransientFailureKeepsIt(): void
    {
        $this->conectar(0);
        $chamadas = [];
        $falha = modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo,
            $this->transporteRefresh($chamadas, 'distributed-refresh-unavailable'));
        self::assertSame('indisponivel', $falha['estado']);
        self::assertTrue(modulo_distribuido_bundle_existe($this->pdo));

        $recusa = modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo,
            $this->transporteRefresh($chamadas, 'distributed-refresh-invalid'));
        self::assertSame('login', $recusa['estado']);
        self::assertFalse(modulo_distribuido_bundle_existe($this->pdo));
    }

    public function testDisconnectRemovesTheBundleAndPausesEveryoneUntilTheAdministratorReconnects(): void
    {
        $this->conectar();
        self::assertTrue(modulo_distribuido_pausa_gravar(null, $this->pdo));
        self::assertFalse(modulo_distribuido_bundle_existe($this->pdo));
        $pausa = modulo_distribuido_pausa_local($this->pdo);
        self::assertNotSame('', $pausa);
        self::assertSame('login', modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo)['estado']);

        // Mesmo um bundle regravado não é usado enquanto o painel está pausado.
        $this->conectar();
        self::assertSame('login', modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo)['estado']);

        // Reconexão do administrador: callback retoma a pausa exata e grava o bundle novo.
        self::assertTrue(modulo_distribuido_pausa_gravar($pausa, $this->pdo));
        self::assertSame(['estado' => 'ativo', 'token' => 'access-1'],
            modulo_distribuido_resolver_token_sessao('modulo-distribuido-token', 'products', '', $this->pdo));
    }

    public function testRefreshUsesAnInstallationWideLockInsteadOfTheBrowserSession(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php');
        self::assertStringContainsString("'c2f-distributed-refresh:' . modulo_distribuido_config_get('modulo-distribuido.app-id')", $fonte);
        self::assertStringNotContainsString("gestor_sessao_variavel(\$chave . '-bundle', \$tokens)", $fonte);
    }
}

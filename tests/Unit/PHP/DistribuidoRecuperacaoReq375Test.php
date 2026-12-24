<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';
require_once dirname(__DIR__, 2) . '/Fixtures/OauthApiReq375.php';

/**
 * REQ-375 / BATCH-385 — o site conectado ao Central antes da marca `oauth_canal` se recupera sozinho.
 *
 * Dois lados reais: o cliente (biblioteca do canal, com o bundle cifrado no banco dele) roda aqui; o Central
 * responde por HTTP, com HMAC, validador, permissão e tickets verdadeiros. A sequência é a de
 * `modulo_distribuido_frame()`, que não pode ser chamada direto porque termina em redirecionamento.
 */
final class DistribuidoRecuperacaoReq375Test extends TestCase
{
    private const CHAVE = 'modulo-distribuido-token';
    private const SLUG = 'admin-categorias';
    private static OauthApiReq375 $central;
    private array $configAnterior = [];
    private ?string $sessaoAnterior = null;
    private PDO $cliente;
    /** @var string[] Ações chamadas no Central, em ordem. */
    private array $chamadas = [];

    public static function setUpBeforeClass(): void { self::$central = new OauthApiReq375(); }
    public static function tearDownAfterClass(): void { self::$central->encerrar(); }

    protected function setUp(): void
    {
        global $_CONFIG, $_GESTOR;
        $this->configAnterior = $_CONFIG;
        $this->sessaoAnterior = $_GESTOR['session-id'] ?? null;
        unset($_GESTOR['session-id']);
        $_CONFIG['modulo-distribuido'] = ['app-id' => 'app-req375', 'secret' => 'segredo-req375', 'url' => 'https://cliente.invalid',
            'central-url' => 'https://central.invalid/', 'confirmacao-origem' => false];
        $this->cliente = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->cliente->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        $this->cliente->prepare("INSERT INTO distributed_exchanges VALUES (?,'panel-pause','',2147483647,1)")->execute([hash('sha256', 'panel-pause|app-req375')]);
        $this->chamadas = [];
    }

    protected function tearDown(): void
    {
        global $_CONFIG, $_GESTOR;
        $_CONFIG = $this->configAnterior;
        if ($this->sessaoAnterior !== null) $_GESTOR['session-id'] = $this->sessaoAnterior;
    }

    private function transporte(): callable
    {
        return function (string $url, string $corpo, array $cabecalhos): string {
            $rota = substr($url, strpos($url, '/_api/') + 1);
            $this->chamadas[] = basename($rota);
            return self::$central->http('POST', $rota, null, json_decode($corpo, true), $cabecalhos)[3];
        };
    }

    private function conectar(array $par, int $validade = 3600): void
    {
        self::assertTrue(modulo_distribuido_persistir_token(self::CHAVE, ['expires_in' => $validade] + $par, null, $this->cliente));
    }

    private function resolver(string $recusado = ''): array
    {
        return modulo_distribuido_resolver_token_sessao(self::CHAVE, self::SLUG, $recusado, $this->cliente, $this->transporte());
    }

    private function ticket(string $token): array
    {
        return modulo_distribuido_frame_ticket(modulo_distribuido_canal_distribuido([], ['slug' => self::SLUG, 'transporte' => $this->transporte()]),
            ['modulo' => self::SLUG, 'app_id' => 'app-req375', 'token' => $token, 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))],
            self::SLUG . '/', '', false);
    }

    public function testBundleAnteriorAMarcaVoltaAoPainelSemReconectar(): void
    {
        $antigo = self::$central->legado('distributed');
        self::assertArrayNotHasKey('oauth_canal', OauthApiReq375::claims($antigo['refresh_token']));
        $this->conectar($antigo);

        // O cliente ainda acha que o access vale; o Central o recusa e o cliente renova pelo HMAC.
        $sessao = $this->resolver();
        self::assertSame(['ativo', $antigo['access_token'], []], [$sessao['estado'], $sessao['token'], $this->chamadas]);
        self::assertSame('login', $this->ticket($sessao['token'])['estado']);
        $sessao = $this->resolver($antigo['access_token']);
        self::assertSame('ativo', $sessao['estado'], self::$central->log());
        self::assertSame('distribuido', OauthApiReq375::claims($sessao['token'])['oauth_canal']);
        $ticket = $this->ticket($sessao['token']);
        self::assertSame('iframe', $ticket['estado']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $ticket['ticket']);
        self::assertSame(['iframe-ticket', 'refresh', 'iframe-ticket'], $this->chamadas);

        // Dali em diante é um cliente comum: a renovação seguinte também passa.
        $bundle = modulo_distribuido_bundle_ler($this->cliente);
        self::assertSame('distribuido', OauthApiReq375::claims($bundle['refresh_token'])['oauth_canal']);
        self::assertSame('ativo', $this->resolver($sessao['token'])['estado']);
        self::assertTrue(modulo_distribuido_bundle_existe($this->cliente));
    }

    public function testAccessJaVencidoRenovaNaPrimeiraVisita(): void
    {
        $this->conectar(self::$central->legado('distributed'), 0);
        $sessao = $this->resolver();
        self::assertSame(['ativo', ['refresh']], [$sessao['estado'], $this->chamadas]);
        self::assertSame('iframe', $this->ticket($sessao['token'])['estado']);
    }

    /** A exceção é só do canal: refresh da página ou do app não entra por ela, nem sem a assinatura da instalação. */
    public function testRotaHmacNaoAceitaOutroTokenAntigo(): void
    {
        foreach ([self::$central->legado('distributed', 'legado'), self::$central->legado('read'), self::$central->legado('mobile')] as $par) {
            $this->conectar($par, 0);
            self::assertSame('login', $this->resolver()['estado']);
        }

        $antigo = self::$central->legado('distributed');
        $pedido = ['modulo' => self::SLUG, 'app_id' => 'app-req375', 'refresh_token' => $antigo['refresh_token'], 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))];
        $falsa = modulo_distribuido_assinar((string)json_encode($pedido), 'outro-segredo');
        self::assertSame(401, self::$central->http('POST', '_api/modulo-distribuido/' . self::SLUG . '/refresh', null, $pedido, ['X-C2F-Signature: ' . $falsa])[0]);
        self::assertSame(401, self::$central->http('POST', '_api/oauth/refresh', null, ['refresh_token' => $antigo['refresh_token']])[0]);
        $this->conectar($antigo, 0);
        self::assertSame('ativo', $this->resolver()['estado'], 'as recusas não consumiram o refresh');
    }

    /**
     * REQ-377: o par de administrador que nasceu só da senha para de valer quando a política liga: não renova, não abre o painel e não é
     * usado. O que nasce de senha e aplicativo atravessa o fluxo inteiro. Consumidor e política desligada seguem como antes.
     */
    public function testParDeAdministradorSoValeComSenhaEAplicativo(): void
    {
        $c = self::$central;
        $pdo = $c->pdo();
        $pdo->exec("ALTER TABLE usuarios ADD two_factor_enabled INTEGER; ALTER TABLE usuarios ADD two_factor_type TEXT; CREATE TABLE usuarios_tokens (id_usuarios INTEGER, pubID TEXT, metodo_login TEXT);
            INSERT INTO usuarios_tokens VALUES (1,'senha','password'),(1,'provada','password+2fa'),(1,'iframe','distributed+2fa'),(2,'comum','password')");
        $emitir = static fn(int $usuario, string $sessao) => json_decode($c->http('POST', 'fixture/distribuido', null, ['usuario' => $usuario, 'gestor' => ['usuario-id' => $usuario, 'usuario-token-id' => $sessao]])[3], true);
        $metodo = static fn(array $par) => $c->fixture('sessao-metodo', ['token' => $par['access_token']])['metodo'];
        $marca = static fn(array $par) => array_map(static fn($t) => OauthApiReq375::claims($par[$t])['segundo_fator'] ?? null, ['access_token', 'refresh_token']);
        try {
            [$antigo, $consumidor] = [$emitir(1, 'senha'), $emitir(2, 'comum')];
            self::assertSame([[null, null], 'distributed', 'iframe'], [$marca($antigo), $metodo($antigo), $this->ticket($antigo['access_token'])['estado']], $c->log());
            self::assertSame([[null, null], 'distributed'], [$marca($consumidor), $metodo($consumidor)]);

            $c->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
            self::assertSame('login', $this->ticket($antigo['access_token'])['estado'], 'uso');
            $this->conectar($antigo, 0);
            self::assertSame('login', $this->resolver()['estado'], 'renovação');
            $this->cliente->exec("DELETE FROM distributed_exchanges WHERE kind<>'panel-pause'"); // Outro navegador.
            $novo = $emitir(2, 'comum');
            self::assertSame([[null, null], 'distributed', 'distributed'], [$marca($novo), $metodo($novo), $metodo($consumidor)], 'consumidor grava o mesmo com a política ligada');
            $this->conectar($consumidor, 0);
            self::assertSame('ativo', $this->resolver()['estado'], 'consumidor');

            $pdo->exec("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app' WHERE id_usuarios=1");
            self::assertSame('login', $this->ticket($antigo['access_token'])['estado'], 'ter o aplicativo não prova o par antigo');
            self::assertSame([false, false], [$emitir(1, 'senha'), $emitir(1, 'iframe')]);

            $par = $emitir(1, 'provada');
            self::assertSame([[true, true], 'distributed+2fa', 'iframe'], [$marca($par), $metodo($par), $this->ticket($par['access_token'])['estado']], $c->log());
            $this->cliente->exec("DELETE FROM distributed_exchanges WHERE kind<>'panel-pause'");
            $this->conectar($par, 0);
            $sessao = $this->resolver();
            self::assertSame('ativo', $sessao['estado'], $c->log());
            self::assertSame(['distributed+2fa', 'iframe'], [$metodo(['access_token' => $sessao['token']]), $this->ticket($sessao['token'])['estado']], 'a marca acompanha a renovação');

            $pdo->exec("UPDATE usuarios SET two_factor_type='email' WHERE id_usuarios=1");
            self::assertSame('login', $this->ticket($sessao['token'])['estado'], 'deixou de usar o aplicativo');
            $c->env(['AUTH_2FA_ADMIN_REQUIRED' => 'false']);
            self::assertSame('distributed', $metodo(['access_token' => $sessao['token']]), 'desligada, nem o par marcado muda o que se grava');
            self::assertSame('iframe', $this->ticket($antigo['access_token'])['estado'], 'desligada, tudo como antes');
        } finally {
            $c->env([]);
        }
    }

    /** REQ-377: sessão do iframe sem a prova volta ao site do cliente, que pede a entrada; a tela de matrícula não abre dentro dele. */
    public function testIframeSemSegundoFatorVoltaAoSiteDoCliente(): void
    {
        $rodar = static function (array $gestor, string $metodo = 'GET'): string {
            $codigo = 'function gestor_redirecionar($url) { exit("IR " . $url); } $_SERVER["REQUEST_METHOD"] = $argv[2]; $_GET = [];'
                . '$_CONFIG = ["modulo-distribuido" => ["confirmacao-origem" => false, "installations" => ["app" => ["url" => "https://cliente.invalid", "secret" => "x", "modules" => ["orders"]]]]];'
                . '$_GESTOR = json_decode(base64_decode($argv[1]), true); require $argv[3]; modulo_distribuido_sem_segundo_fator(); echo "SEGUE";';
            $processo = proc_open([PHP_BINARY, '-r', $codigo, '--', base64_encode(json_encode($gestor)), $metodo, CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php'],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos);
            $saida = stream_get_contents($canos[1]) . stream_get_contents($canos[2]);
            proc_close($processo);

            return $saida;
        };
        $contexto = ['app_id' => 'app', 'modulo' => 'orders', 'route' => 'orders/'];
        self::assertSame('SEGUE', $rodar([]), 'fora do iframe quem decide é o painel');
        self::assertSame('IR https://cliente.invalid/_distributed/frame/orders/editar/', $rodar(['distributed-context' => $contexto, 'caminho' => ['orders', 'editar']]));
        self::assertSame('IR https://cliente.invalid/_distributed/frame/orders/', $rodar(['distributed-frame' => ['tipo' => 'portal', 'portal' => 'conta/', 'route' => null] + $contexto, 'caminho' => ['conta']]));
        self::assertStringContainsString('"code":"DISTRIBUTED_CONTEXT_EXPIRED"', $rodar(['distributed-context' => $contexto, 'caminho' => ['orders']], 'POST'));
    }
}

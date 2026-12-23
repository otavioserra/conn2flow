<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/** REQ-375 / BATCH-385 — as páginas do OAuth antigo respondem 410 no Core inteiro, por HTTP. */
final class OauthEncerradoReq375IntegracaoTest extends TestCase
{
    private const ROTAS = ['oauth-authenticate', 'oauth-authenticate-2fa'];
    private const SENHA_ADMIN = 'OperadorReq375!';
    private ?CadastroHttpIsolado $app = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    private function iniciar(array $env = [], ?callable $preparar = null): void
    {
        $this->app = CadastroHttpIsolado::iniciar($env, static function (PDO $banco, string $workspace) use ($preparar): void {
            $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA_ADMIN, PASSWORD_DEFAULT)]);
            if ($preparar !== null) $preparar($banco, $workspace);
        });
    }

    private function encerrada(CadastroHttpResposta $resposta, string $caso, string $idioma = 'pt-BR'): void
    {
        self::assertSame([410, ''], [$resposta->status, $resposta->local], $caso . $this->app->log('servidor'));
        self::assertStringContainsString('<html lang="' . $idioma . '">', $resposta->html, $caso);
        self::assertStringContainsString('Authorization: Bearer', $resposta->html);
        self::assertStringContainsString('noindex', $resposta->cabecalho('X-Robots-Tag'));
        self::assertDoesNotMatchRegularExpression('/<form|<input|<script|access_token|refresh_token/i', $resposta->html, $caso);
    }

    private function total(string $tabela): int
    {
        return (int)$this->app->consultar("SELECT COUNT(*) AS total FROM $tabela")[0]['total'];
    }

    /** Pedido que a página antiga atendia com tokens: credencial certa, sem segundo fator. */
    private static function pedido(): array
    {
        return ['_gestor-autenticate' => '1', 'usuario' => 'admin', 'senha' => self::SENHA_ADMIN, 'grant_type' => 'client_credentials',
            'scope' => 'read write', 'url_redirect' => 'http://localhost:8080/cb'];
    }

    public function testPaginasRespondem410AntesDeSessaoECsrfSemEmitir(): void
    {
        $this->iniciar(['AUTH_API_METHOD_PASSWORD_ACTIVE' => 'true', 'OAUTH_LEGADO_ENCERRADO' => 'false']);
        foreach (self::ROTAS as $rota) {
            foreach (['', 'pt-br/', 'en/'] as $prefixo) {
                foreach (['', '/'] as $barra) {
                    $visitante = $this->app->visitante('198.51.100.1');
                    $caminho = $prefixo . $rota . $barra;
                    $idioma = $prefixo === 'en/' ? 'en' : 'pt-BR';
                    $this->encerrada($visitante->get($caminho . '?url_redirect=http://localhost:8080/cb'), "GET $caminho", $idioma);
                    $this->encerrada($visitante->post($caminho, self::pedido()), "POST $caminho", $idioma);
                    self::assertSame([], $visitante->cookies, 'nenhuma sessão é aberta');
                }
            }
        }
        self::assertSame(0, $this->total('sessoes'));
        self::assertSame(0, $this->total('oauth2_tokens'));

        // DEC-136: os registros continuam no banco.
        self::assertCount(4, $this->app->consultar("SELECT id FROM paginas WHERE id IN ('oauth-authenticate','oauth-authenticate-2fa') AND status = 'A'"));
        $this->loginComumSegueFuncionando();
    }

    /** Registro com outro caminho: quem responde é a opção do módulo, também para quem tem sessão e CSRF. */
    public function testRegistroComCaminhoAlteradoTambemResponde410(): void
    {
        $this->iniciar([], static function (PDO $banco): void {
            foreach (self::ROTAS as $rota) $banco->exec("UPDATE paginas SET caminho = 'entrada-$rota/' WHERE id = '$rota'");
        });
        [$admin, $csrf] = $this->loginComumSegueFuncionando();
        foreach (self::ROTAS as $rota) {
            $this->encerrada($this->app->visitante('198.51.100.2')->get("entrada-$rota/"), "anônimo $rota");
            $this->encerrada($admin->get("entrada-$rota/"), "logado $rota");
            $this->encerrada($admin->post("entrada-$rota/", ['_csrf_token' => $csrf, '_gestor-oauth-2fa' => '1', 'codigo' => '123456'] + self::pedido()), "POST $rota");
        }
        self::assertSame(0, $this->total('oauth2_tokens'));
    }

    public function testRespondeIgualEmSiteRestritoEEmManutencao(): void
    {
        $this->iniciar(['SITE_RESTRICTED_ACCESS' => 'true']);
        $visitante = $this->app->visitante('198.51.100.3');
        self::assertStringEndsWith('/signin/', $visitante->get('dashboard/')->local, 'controle: o site está restrito');
        foreach (self::ROTAS as $rota) $this->encerrada($visitante->get($rota . '/'), "restrito $rota");
        self::assertFalse(gestor_site_acesso_restrito_rota_isenta('oauth-authenticate/'), 'não precisa mais de exceção');
        self::assertTrue(gestor_site_acesso_restrito_rota_isenta('oauth-callback/'), 'login social continua isento');
    }

    /** Prova na ordem do bootstrap: a guarda vem antes da manutenção, da configuração e do banco. */
    public function testGuardaVemAntesDaManutencaoEDaConfiguracao(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $guarda = strpos($fonte, 'if(oauth_encerrado_rota(');
        self::assertNotFalse($guarda);
        self::assertLessThan(strpos($fonte, 'manutencao_verificar(__DIR__);'), $guarda);
        self::assertLessThan(strpos($fonte, "require_once(__DIR__ . '/config.php');"), $guarda);
    }

    /** @return array{0:CadastroHttpVisitante,1:string} */
    private function loginComumSegueFuncionando(): array
    {
        $admin = $this->app->visitante('203.0.113.1');
        $entrada = $admin->get('signin/');
        self::assertSame(200, $entrada->status);
        self::assertStringEndsWith('/dashboard/', $admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA_ADMIN] + $entrada->campos('_gestor-form-logar'))->local);

        return [$admin, $admin->get('admin-environment/')->csrf()];
    }
}

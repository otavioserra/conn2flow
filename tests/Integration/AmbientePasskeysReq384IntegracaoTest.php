<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/** REQ-384 / BATCH-394: a chave `AUTH_METHOD_PASSKEY_ACTIVE` no Ambiente, por HTTP no roteador real. */
final class AmbientePasskeysReq384IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq384!';
    private const ROTA = 'admin-environment/';
    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $admin;
    private string $csrf = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testNasceDesligadaPedeConfirmacaoESenhaEMudaSoEla(): void
    {
        $this->iniciar();
        $campo = '/<input type="checkbox" id="auth_method_passkey_active"[^>]*>/';
        self::assertSame(1, preg_match($campo, $this->admin->get(self::ROTA)->html, $antesTela));
        self::assertStringNotContainsString('checked', $antesTela[0]);

        $antes = $this->env();
        $pergunta = $this->pedir(['auth_method_passkey_active' => 'true'])->json();
        self::assertSame('MUDANCA_CONFIRMAR', $pergunta['code'] ?? null, json_encode($pergunta));
        self::assertSame($antes, $this->env());

        $confirmada = ['auth_method_passkey_active' => 'true', 'mudanca_confirmacao' => $pergunta['confirmacao'], 'reautenticacao_senha' => self::SENHA];
        self::assertSame('success', $this->pedir($confirmada)->json()['status']);
        $depois = $this->env();
        self::assertSame('true', $depois['AUTH_METHOD_PASSKEY_ACTIVE']);
        unset($depois['AUTH_METHOD_PASSKEY_ACTIVE'], $antes['AUTH_METHOD_PASSKEY_ACTIVE']);
        self::assertSame($antes, $depois, 'nenhuma outra chave muda');

        self::assertSame(1, preg_match($campo, $this->admin->get(self::ROTA)->html, $depoisTela));
        self::assertStringContainsString('checked', $depoisTela[0]);
    }

    public function testLigadaSemPreRequisitoSalvaEDizOQueFalta(): void
    {
        $this->iniciar();
        self::assertSame(['', true], $this->nota(), 'desligada não avisa');

        $ligar = function (string $valor): array {
            $pergunta = $this->pedir(['auth_method_passkey_active' => $valor])->json();

            return $this->pedir(['auth_method_passkey_active' => $valor, 'reautenticacao_senha' => self::SENHA]
                + (isset($pergunta['confirmacao']) ? ['mudanca_confirmacao' => $pergunta['confirmacao']] : []))->json();
        };
        $salvo = $ligar('true');
        self::assertSame('success', $salvo['status'], json_encode($salvo));
        $falta = 'Este recurso ainda não aparece na entrada. Falta: o identificador desta instalação (INSTALACAO_ID no arquivo .env).';
        self::assertSame($falta, $salvo['passkeyNote']);
        self::assertSame([$falta, false], $this->nota());
        self::assertStringNotContainsString('data-passkey-login', $this->app->visitante('203.0.113.85')->get('signin/')->html);

        $this->sql('ALTER TABLE usuarios_passkeys RENAME TO guardada');
        self::assertStringEndsWith('.env); atualizar o banco de dados do sistema.', $this->nota()[0]);
        $this->sql('ALTER TABLE guardada RENAME TO usuarios_passkeys');

        $this->app->env(['INSTALACAO_ID' => str_repeat('a', 32), 'AUTH_METHOD_PASSKEY_ACTIVE' => 'true']);
        self::assertSame(['', true], $this->nota(), 'completa não avisa');
        self::assertStringContainsString('data-passkey-login', $this->app->visitante('203.0.113.85')->get('signin/')->html);
        self::assertSame('', $ligar('false')['passkeyNote']);
    }

    public function testValorForaDeTrueOuFalseERecusado(): void
    {
        $this->iniciar();
        $antes = $this->env();
        self::assertSame('OPCAO_INVALIDA', $this->pedir(['auth_method_passkey_active' => '1'])->json()['code'] ?? null);
        self::assertSame($antes, $this->env());
    }

    private function iniciar(): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development'], static function (PDO $banco): void {
            $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
            CadastroHttpIsolado::recursosPendentes($banco, 'admin-environment');
            CadastroHttpIsolado::recursosPendentes($banco, 'perfil-usuario');
        });
        $this->admin = $this->app->visitante('203.0.113.84');
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $formulario);
        $painel = $this->admin->get(self::ROTA);
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
    }

    private function pedir(array $campos): CadastroHttpResposta
    {
        $versoes = AmbienteFormulario::versoes($this->admin->get(self::ROTA)->html);

        return $this->admin->ajax(self::ROTA, 'salvar', AmbienteFormulario::salvar($campos, $versoes), $this->csrf);
    }

    /** @return array{0:string,1:bool} Texto do aviso e se está escondido. */
    private function nota(): array
    {
        self::assertSame(1, preg_match('/<p id="auth-passkey-note"([^>]*)>([^<]*)<\/p>/', $this->admin->get(self::ROTA)->html, $m));

        return [html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'), str_contains($m[1], 'hidden')];
    }

    private function sql(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }

    private function env(): array
    {
        return Dotenv\Dotenv::parse((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . $this->app->host . '/.env'));
    }
}

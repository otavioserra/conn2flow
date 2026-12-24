<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/administracao-vinculo.php';

/** REQ-377 / BATCH-387: a exigência de aplicativo para quem administra, na tela Ambiente, por HTTP no roteador real. */
final class AmbientePoliticaAdminReq377IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq377!';
    private const ROTA = 'admin-environment/';
    private const REAUTENTICAR = ['reautenticacao_senha' => self::SENHA];
    private const LIGAR = ['auth_2fa_admin_required' => 'true'];
    private const INSTALACAO = '0123456789abcdef0123456789abcdef';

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

    public static function envio(): array
    {
        return ['sem SMTP' => [['EMAIL_ACTIVE' => 'false', 'EMAIL_HOST' => '']], 'com SMTP' => [['EMAIL_ACTIVE' => 'true']]];
    }

    #[DataProvider('envio')]
    public function testLigaComResumoSenhaEAplicativoEDesligaPeloMesmoCaminho(array $env): void
    {
        $this->iniciar($env);
        // Uma administradora sem aplicativo e outra só com e-mail ainda terão de configurar; consumidora e inativa não contam.
        $this->conta(21, 3);
        $this->conta(22, 3, "two_factor_enabled=1, two_factor_type='email'");
        $this->conta(23, 4);
        $this->conta(24, 3, "status='I'");

        $pagina = $this->admin->get(self::ROTA)->html;
        self::assertSame(1, preg_match('/<input type="checkbox" id="auth_2fa_admin_required" aria-label="([^"@]+)"[^>]*>/', $pagina, $m));
        self::assertStringNotContainsString('checked', $m[0]);
        self::assertStringContainsString('data-c2f-dica="' . $m[1] . '"', $pagina);

        $pergunta = $this->recusado('MUDANCA_CONFIRMAR', 409, self::LIGAR + self::REAUTENTICAR);
        self::assertStringContainsString('Exigir aplicativo autenticador de quem administra: desligado → ligado', $pergunta['message']);
        self::assertStringContainsString('ainda precisam configurar o aplicativo: 2.', $pergunta['message']);
        self::assertStringNotContainsString('conta-', $pergunta['message']);
        self::assertStringNotContainsString('sem senha própria', $pergunta['message']);
        // Só login social: conta à parte, mesmo já com aplicativo. Consumidora sem senha não conta.
        $this->sql("UPDATE usuarios SET senha='' WHERE id_usuarios IN (22, 23)");
        $this->conta(25, 3, "senha=NULL, two_factor_enabled=1, two_factor_type='app'");
        $semSenha = $this->recusado('MUDANCA_CONFIRMAR', 409, self::LIGAR)['message'];
        self::assertStringContainsString('ainda precisam configurar o aplicativo: 2.', $semSenha);
        self::assertStringContainsString('sem senha própria, que só usam login social ou código: 2.', $semSenha);
        self::assertStringNotContainsString('conta-', $semSenha);
        $confirmado = self::LIGAR + ['mudanca_confirmacao' => $pergunta['confirmacao']];
        $this->recusado('REAUTH_REQUIRED', 403, $confirmado);
        $this->recusado('REAUTH_INVALID', 403, $confirmado + ['reautenticacao_senha' => 'errada']);
        self::assertSame('success', $this->pedir($confirmado + self::REAUTENTICAR)->json()['status']);
        self::assertSame('true', $this->env()['AUTH_2FA_ADMIN_REQUIRED']);
        self::assertStringContainsString('mudou AUTH_2FA_ADMIN_REQUIRED operador=1', $this->app->log('ambiente-segredos'));

        // Quem ligou continua dentro; a tela mostra ligado.
        self::assertMatchesRegularExpression('/id="auth_2fa_admin_required"[^>]*\bchecked\b/', $this->admin->get(self::ROTA)->html);
        // Com ela ligada, o método do aplicativo não pode sair.
        self::assertStringContainsString('Permitir Aplicativo', $this->recusado('POLITICA_SEM_APLICATIVO', 409, ['auth_2fa_method_app' => 'false'] + self::REAUTENTICAR)['message']);

        $volta = $this->recusado('MUDANCA_CONFIRMAR', 409, ['auth_2fa_admin_required' => 'false']);
        self::assertStringContainsString('volta à regra geral', $volta['message']);
        self::assertStringNotContainsString('#total#', $volta['message']);
        self::assertSame('success', $this->pedir(['auth_2fa_admin_required' => 'false', 'mudanca_confirmacao' => $volta['confirmacao']] + self::REAUTENTICAR)->json()['status']);
        self::assertSame('false', $this->env()['AUTH_2FA_ADMIN_REQUIRED']);
    }

    /** Cada recusa sai antes da pergunta e da senha, com o próprio texto, e o `.env` fica igual. */
    public function testRecusas(): void
    {
        $this->iniciar();
        self::assertStringContainsString('Permitir Aplicativo', $this->recusado('POLITICA_SEM_APLICATIVO', 409, self::LIGAR + ['auth_2fa_method_app' => 'false'])['message']);

        // Sem uma destas condições, ninguém com vínculo está pronto.
        foreach (["two_factor_enabled=0" => 'two_factor_enabled=1', "two_factor_type='email'" => "two_factor_type='app'", "two_factor_recovery_codes='[]'" => "two_factor_recovery_codes='[\"h\"]'"] as $tira => $devolve) {
            $this->sql("UPDATE usuarios SET $tira WHERE id_usuarios=1");
            self::assertStringContainsString('código de recuperação', $this->recusado('POLITICA_SEM_TOTP', 409, self::LIGAR)['message'], $tira);
            $this->sql("UPDATE usuarios SET $devolve WHERE id_usuarios=1");
        }
        $this->sql('UPDATE usuarios_administracao SET vigente=0 WHERE id_usuarios=1');
        $this->recusado('POLITICA_SEM_TOTP', 409, self::LIGAR);
        $this->sql("UPDATE usuarios_administracao SET vigente=1 WHERE instalacao_id='" . self::INSTALACAO . "'");

        foreach (['password', 'google+2fa', 'email_code+2fa', ''] as $metodo) {
            $this->sql("UPDATE usuarios_tokens SET metodo_login='$metodo'");
            self::assertStringContainsString('entre de novo', $this->recusado('POLITICA_OPERADOR', 409, self::LIGAR)['message'], $metodo);
        }
        $this->sql("UPDATE usuarios_tokens SET metodo_login='password+2fa'");
        $this->recusado('MUDANCA_CONFIRMAR', 409, self::LIGAR);
    }

    public function testSemAOperacaoNaoMudaEATelaAvisa(): void
    {
        $this->iniciar();
        $this->sql("DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao='gerenciar-segredos-ambiente'");
        self::assertStringContainsString('Exigir aplicativo autenticador', $this->recusado('FORBIDDEN', 403, self::LIGAR + self::REAUTENTICAR)['message']);
        preg_match('/data-criticos="([^"]*)"/', $this->admin->get(self::ROTA)->html, $m);
        self::assertContains('auth_2fa_admin_required', json_decode(html_entity_decode($m[1]), true));
    }

    /** Entre a confirmação e a gravação, outra pessoa muda o que sustentava a decisão: vale o que está gravado. */
    public function testMudancaSimultaneaEConferidaSobATrava(): void
    {
        $this->iniciar();
        $confirmado = self::LIGAR + ['mudanca_confirmacao' => $this->recusado('MUDANCA_CONFIRMAR', 409, self::LIGAR)['confirmacao']] + self::REAUTENTICAR;
        $antes = $this->bytes();
        $resposta = $this->comArquivoTravado($confirmado, fn() => $this->sql('UPDATE usuarios SET two_factor_enabled=0 WHERE id_usuarios=1'));
        self::assertSame('POLITICA_SEM_TOTP', $resposta['code'] ?? null, json_encode($resposta));
        self::assertNotSame('', $resposta['message']);
        self::assertSame($antes, $this->bytes());
        $this->sql('UPDATE usuarios SET two_factor_enabled=1 WHERE id_usuarios=1');

        // A mesma seção mudou no arquivo: a tela estava velha.
        $resposta = $this->comArquivoTravado($confirmado, fn() => file_put_contents($this->arquivo(), "AUTH_2FA_METHOD_APP=false\n", FILE_APPEND));
        self::assertSame('FORMULARIO_OBSOLETO', $resposta['code'] ?? null, json_encode($resposta));
        self::assertArrayNotHasKey('AUTH_2FA_ADMIN_REQUIRED', $this->env());
    }

    // ===== apoio

    /** Conta 1: administradora com vínculo, aplicativo e código, numa sessão aberta com senha e aplicativo. */
    private function iniciar(array $env = []): void
    {
        $this->app = CadastroHttpIsolado::iniciar($env + ['APP_ENV' => 'development', 'SITE_NAME' => 'Antes', 'MAIL_REDIRECT_TO' => '', 'EMAIL_HOST' => 'smtp.salvo.invalid', 'INSTALACAO_ID' => self::INSTALACAO],
            static function (PDO $banco): void {
                $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
                CadastroHttpIsolado::recursosPendentes($banco, 'admin-environment');
            });
        $this->admin = $this->app->visitante('203.0.113.7');
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $formulario);
        $this->csrf = $this->admin->get(self::ROTA)->csrf();

        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='JBSWY3DPEHPK3PXP', two_factor_recovery_codes='[\"h\"]' WHERE id_usuarios=1");
        $this->sql("UPDATE usuarios_tokens SET metodo_login='password+2fa'");
        $this->sql('UPDATE usuarios_administracao SET vigente=0');
        $linha = admin_vinculo_linha(['id_usuarios' => 1, 'instalacao_id' => self::INSTALACAO, 'origem' => 'cli', 'motivo' => 'conta de teste'], $this->env()['USUARIO_HASH_PASSWORD']);
        $this->escrita()->prepare('INSERT INTO usuarios_administracao (' . implode(', ', array_keys($linha)) . ') VALUES (:' . implode(', :', array_keys($linha)) . ')')->execute($linha);
    }

    private function conta(int $id, int $perfil, string $muda = ''): void
    {
        $banco = $this->escrita();
        $lista = implode(', ', array_diff(array_column($banco->query('PRAGMA table_info(usuarios)')->fetchAll(PDO::FETCH_ASSOC), 'name'), ['id_usuarios', 'usuario', 'email', 'id']));
        $banco->exec("INSERT INTO usuarios (id_usuarios, usuario, email, id, $lista) SELECT $id, 'conta-$id', 'conta-$id@exemplo.invalid', 'conta-$id', $lista FROM usuarios WHERE id_usuarios=1");
        $banco->exec("UPDATE usuarios SET nome='conta-$id', two_factor_enabled=0, id_usuarios_perfis=$perfil WHERE id_usuarios=$id");
        if ($muda !== '') $banco->exec("UPDATE usuarios SET $muda WHERE id_usuarios=$id");
    }

    /** Faz o pedido com o `.env` travado e muda alguma coisa enquanto ele espera. */
    private function comArquivoTravado(array $campos, callable $mudar): array
    {
        $trava = fopen($this->arquivo() . '.lock', 'c');
        self::assertTrue(flock($trava, LOCK_EX));
        $php = 'require $argv[1];$v=new CadastroHttpVisitante($argv[2],(int)$argv[3],"203.0.113.7");$v->cookies=json_decode($argv[4],true);'
            . 'echo $v->ajax($argv[7],"salvar",json_decode($argv[5],true),$argv[6])->html;';
        $porta = (new ReflectionProperty($this->app, 'porta'))->getValue($this->app);
        $processo = proc_open([PHP_BINARY, '-r', $php, dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php', $this->app->host, (string)$porta, json_encode($this->admin->cookies),
            json_encode(AmbienteFormulario::salvar($campos, $this->versoes())), $this->csrf, self::ROTA], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos);
        usleep(2500000);
        self::assertTrue(proc_get_status($processo)['running'], 'esperando a trava');
        $mudar();
        flock($trava, LOCK_UN);
        fclose($trava);
        $resposta = json_decode((string)stream_get_contents($canos[1]), true);
        proc_close($processo);

        return (array)$resposta;
    }

    private function versoes(): array
    {
        return AmbienteFormulario::versoes($this->admin->get(self::ROTA)->html);
    }

    private function pedir(array $campos): CadastroHttpResposta
    {
        return $this->admin->ajax(self::ROTA, 'salvar', AmbienteFormulario::salvar($campos, $this->versoes()), $this->csrf);
    }

    private function recusado(string $code, int $http, array $campos): array
    {
        $antes = $this->bytes();
        $resposta = $this->pedir($campos);
        self::assertSame([$http, 'error', $code], [$resposta->status, $resposta->json()['status'], $resposta->json()['code'] ?? null], $resposta->html);
        self::assertNotSame('', $resposta->json()['message']);
        self::assertSame($antes, $this->bytes(), '.env byte a byte igual');

        return $resposta->json();
    }

    private function arquivo(): string
    {
        return CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . $this->app->host . '/.env';
    }

    private function bytes(): string
    {
        return (string)file_get_contents($this->arquivo());
    }

    private function env(): array
    {
        return Dotenv\Dotenv::parse($this->bytes());
    }

    private function sql(string $sql): void
    {
        $this->escrita()->exec($sql);
    }

    private function escrita(): PDO
    {
        return new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    }
}

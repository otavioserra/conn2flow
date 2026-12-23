<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ambiente-env.php';

/** REQ-383 / BATCH-393: origem do valor em vigor de cada campo do Ambiente. */
final class AmbienteOrigemReq383Test extends TestCase
{
    private string $pasta;
    private array $anterior;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->anterior = $_GESTOR ?? [];
        // Carregar o módulo executa a entrada dele: em modo ajax com opção desconhecida, não faz nada.
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
        $this->pasta = sys_get_temp_dir() . '/c2f_origem_' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->pasta, 0700);
        $_GESTOR['AUTH_PATH_SERVER'] = $this->pasta;
    }

    protected function tearDown(): void
    {
        @unlink($this->pasta . '.env');
        @rmdir($this->pasta);
        $GLOBALS['_GESTOR'] = $this->anterior;
    }

    public function testDizAOrigemDeCadaCampoSemLevarValor(): void
    {
        file_put_contents($this->pasta . '.env', "SITE_NAME=Segredo-arquivo\nEMAIL_HOST=smtp.arquivo\nEMAIL_USER=\"\${EMAIL_HOST}\"\nEMAIL_PASS=Segredo-smtp\n");
        $chaves = ['site_name' => 'SITE_NAME', 'email_host' => 'EMAIL_HOST', 'email_user' => 'EMAIL_USER', 'email_pass' => 'EMAIL_PASS',
            'email_port' => 'EMAIL_PORT', 'app_env' => 'APP_ENV'];
        // O Dotenv é imutável: o que o servidor já definia continua no ambiente do processo.
        $processo = ['SITE_NAME' => 'Segredo-arquivo', 'EMAIL_HOST' => 'smtp.servidor', 'EMAIL_USER' => 'smtp.arquivo',
            'EMAIL_PASS' => 'Segredo-smtp', 'APP_ENV' => 'production'];

        $origens = admin_environment_origens($chaves, ambiente_env_disco(), $processo);

        self::assertSame(['site_name' => 'env', 'email_host' => 'server', 'email_user' => 'reference', 'email_pass' => 'env',
            'email_port' => 'default', 'app_env' => 'server'], $origens);
    }

    public function testRedirecionamentoDesligadoUsaAOrigemDoEnderecoPausado(): void
    {
        file_put_contents($this->pasta . '.env', "MAIL_REDIRECT_TO_PAUSED=qa@exemplo.invalid\n");
        $chave = admin_environment_origem_redirecionamento(ambiente_env_disco(), []);
        self::assertSame(['mail_redirect_to' => 'env'], admin_environment_origens(['mail_redirect_to' => $chave], ambiente_env_disco(), []));

        file_put_contents($this->pasta . '.env', "MAIL_REDIRECT_TO=a@exemplo.invalid\nMAIL_REDIRECT_TO_PAUSED=qa@exemplo.invalid\n");
        self::assertSame('MAIL_REDIRECT_TO', admin_environment_origem_redirecionamento(ambiente_env_disco(), []));
    }

    public function testSemArquivoOuIlegivelNaoInventa(): void
    {
        self::assertSame(['site_name' => 'default'], admin_environment_origens(['site_name' => 'SITE_NAME'], ambiente_env_disco(), []));
        file_put_contents($this->pasta . '.env', "SITE_NAME=com espaco sem aspas\n");
        self::assertSame([], admin_environment_origens(['site_name' => 'SITE_NAME'], ambiente_env_disco(), ['SITE_NAME' => 'x']));
    }
}

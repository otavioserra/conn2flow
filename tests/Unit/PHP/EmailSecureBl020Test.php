<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/Exception.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/PHPMailer.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/SMTP.php';

/**
 * PHPMailer sem rede: guarda o transporte configurado em cada send().
 */
final class EmailSecureBl020MailerDuble extends PHPMailer
{
    /** @var array<int, array<string, mixed>> */
    public static array $envios = [];

    public function send()
    {
        self::$envios[] = [
            'secure' => $this->SMTPSecure,
            'port' => $this->Port,
            'autoTLS' => $this->SMTPAutoTLS,
            'options' => $this->SMTPOptions,
        ];
        return true;
    }
}

/**
 * REQ-355 / BATCH-365 — BL-020: EMAIL_SECURE decide o transporte SMTP.
 *
 * Antes, bastava a chave `secure` existir para forçar SMTPS (465); `tls` (STARTTLS/587) e `none`
 * eram ignorados. Valor ausente mantém o comportamento anterior.
 */
final class EmailSecureBl020Test extends TestCase
{
    private array $gestorOriginal;
    private array $configOriginal;

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/log.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';
    }

    protected function setUp(): void
    {
        global $_GESTOR, $_CONFIG;
        $this->gestorOriginal = $_GESTOR;
        $this->configOriginal = $_CONFIG;
        EmailSecureBl020MailerDuble::$envios = [];
        $_GESTOR['comunicacao-mailer-factory'] = static fn() => new EmailSecureBl020MailerDuble(true);
        $_GESTOR['logs-path'] = sys_get_temp_dir() . DIRECTORY_SEPARATOR;
        $_GESTOR['debug'] = false;
        $_CONFIG['email'] = $this->configEmail([]);
    }

    protected function tearDown(): void
    {
        global $_GESTOR, $_CONFIG;
        $_GESTOR = $this->gestorOriginal;
        $_CONFIG = $this->configOriginal;
    }

    private function configEmail(array $server): array
    {
        return [
            'ativo' => true,
            'server' => array_merge(['host' => 'smtp.exemplo.test', 'user' => 'u@exemplo.test', 'pass' => 'segredo'], $server),
            'sender' => ['from' => 'noreply@exemplo.test'],
            'ambiente' => 'development',
            'redirect_to' => '',
            'timeout' => 15,
        ];
    }

    /** @return array<string, array{0:mixed,1:mixed,2:string,3:int,4:bool}> */
    public static function casos(): array
    {
        return [
            'tls -> STARTTLS 587' => ['tls', null, PHPMailer::ENCRYPTION_STARTTLS, 587, true],
            'STARTTLS maiusculo' => ['STARTTLS', null, PHPMailer::ENCRYPTION_STARTTLS, 587, true],
            'ssl -> SMTPS 465' => ['ssl', null, PHPMailer::ENCRYPTION_SMTPS, 465, true],
            'true -> SMTPS 465' => ['true', null, PHPMailer::ENCRYPTION_SMTPS, 465, true],
            'bool true -> SMTPS' => [true, null, PHPMailer::ENCRYPTION_SMTPS, 465, true],
            'none -> sem criptografia 25' => ['none', null, '', 25, false],
            'none com porta 1025' => ['none', 1025, '', 1025, false],
            'false legado em 465 -> SMTPS' => ['false', 465, PHPMailer::ENCRYPTION_SMTPS, 465, true],
            'false legado em 587 -> STARTTLS oportunista' => ['false', 587, '', 587, true],
            'bool false sem porta' => [false, null, '', 587, true],
            'ausente -> comportamento anterior (SMTPS)' => [null, null, PHPMailer::ENCRYPTION_SMTPS, 587, true],
            'vazio -> comportamento anterior' => ['', 465, PHPMailer::ENCRYPTION_SMTPS, 465, true],
            'tls com porta explicita' => ['tls', '2525', PHPMailer::ENCRYPTION_STARTTLS, 2525, true],
            'valor desconhecido -> SMTPS (compat)' => ['sim', null, PHPMailer::ENCRYPTION_SMTPS, 465, true],
            'tls com 465 explicita -> promovido a SMTPS' => ['tls', 465, PHPMailer::ENCRYPTION_SMTPS, 465, true],
            'none com 465 explicita -> promovido a SMTPS' => ['none', '465', PHPMailer::ENCRYPTION_SMTPS, 465, true],
        ];
    }

    #[DataProvider('casos')]
    public function testResolverTraduzEmailSecureEmModoEPorta($valor, $porta, string $secure, int $portaEsperada, bool $autoTLS): void
    {
        $r = comunicacao_email_seguranca_resolver($valor, $porta);
        self::assertSame($secure, $r['secure']);
        self::assertSame($portaEsperada, $r['port']);
        self::assertSame($autoTLS, $r['autoTLS']);
    }

    public function testServidorRespeitaTlsDoEnvEmVezDeForcarSmtps(): void
    {
        global $_CONFIG;
        $_CONFIG['email'] = $this->configEmail(['secure' => 'tls', 'port' => null]);

        $server = comunicacao_email_servidor()['server'];

        self::assertSame(PHPMailer::ENCRYPTION_STARTTLS, $server['secure']);
        self::assertSame(587, $server['port']);
    }

    public function testServidorSemEmailSecureMantemSmtpsComoAntes(): void
    {
        global $_CONFIG;
        $_CONFIG['email'] = $this->configEmail(['port' => 465]);

        $server = comunicacao_email_servidor()['server'];

        self::assertSame(PHPMailer::ENCRYPTION_SMTPS, $server['secure']);
        self::assertSame(465, $server['port']);
    }

    public function testTransmitirAplicaModoNoPhpMailerSemDesligarCertificado(): void
    {
        global $_CONFIG;
        $payload = [
            'sender' => ['from' => 'noreply@exemplo.test'],
            'recipients' => [['email' => 'cliente@exemplo.test']],
            'message' => ['subject' => 'Teste', 'body' => '<p>Oi</p>'],
        ];

        foreach (['tls' => [PHPMailer::ENCRYPTION_STARTTLS, 587, true], 'ssl' => [PHPMailer::ENCRYPTION_SMTPS, 465, true], 'none' => ['', 25, false]] as $modo => [$secure, $porta, $autoTLS]) {
            EmailSecureBl020MailerDuble::$envios = [];
            $_CONFIG['email'] = $this->configEmail(['secure' => $modo, 'port' => null]);

            $r = comunicacao_email_transmitir($payload, comunicacao_email_servidor()['server']);

            self::assertTrue($r['ok'], $modo . ': ' . $r['erro']);
            $envio = EmailSecureBl020MailerDuble::$envios[0];
            self::assertSame($secure, $envio['secure'], $modo);
            self::assertSame($porta, $envio['port'], $modo);
            self::assertSame($autoTLS, $envio['autoTLS'], $modo);
            self::assertArrayNotHasKey('ssl', (array)$envio['options'], $modo . ': verificação de certificado não pode ser afrouxada');
        }
    }

    public function testPromocaoPara465GeraAviso(): void
    {
        self::assertNotSame('', comunicacao_email_seguranca_resolver('tls', 465)['aviso']);
        self::assertSame('', comunicacao_email_seguranca_resolver('tls', 587)['aviso']);
    }

    public function testNoneEmProducaoRecusaEnvioSemAbrirConexao(): void
    {
        global $_CONFIG;
        $_CONFIG['email'] = $this->configEmail(['secure' => 'none', 'port' => 25]);
        $_CONFIG['email']['ambiente'] = 'production';

        $server = comunicacao_email_servidor()['server'];
        self::assertNotSame('', $server['recusar_envio']);

        $r = comunicacao_email_transmitir([
            'sender' => ['from' => 'noreply@exemplo.test'],
            'recipients' => [['email' => 'cliente@exemplo.test']],
            'message' => ['subject' => 'Teste', 'body' => '<p>Oi</p>'],
        ], $server);

        self::assertFalse($r['ok']);
        self::assertStringContainsString('EMAIL_SECURE=none', $r['erro']);
        self::assertSame([], EmailSecureBl020MailerDuble::$envios, 'a senha não pode sair em texto aberto');

        // Fora de produção, `none` continua permitido (desenvolvimento).
        $_CONFIG['email']['ambiente'] = 'development';
        self::assertSame('', comunicacao_email_servidor()['server']['recusar_envio']);
    }

    public function testConfigPhpGuardaValorBrutoDeEmailSecure(): void
    {
        $config = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/config.php');
        self::assertStringNotContainsString("filter_var(\$_ENV['EMAIL_SECURE']", $config, 'booleano transformaria "tls" em false');
        self::assertStringContainsString("\$_ENV['EMAIL_SECURE']", $config);
    }

    public function testComunicacaoNaoDesligaVerificacaoDeCertificado(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php');
        self::assertDoesNotMatchRegularExpression("/verify_peer'?\"?\s*=>\s*false/", $fonte);
        self::assertStringNotContainsString('allow_self_signed', $fonte);
    }
}

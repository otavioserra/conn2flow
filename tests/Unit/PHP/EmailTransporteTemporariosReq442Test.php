<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/Exception.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/PHPMailer.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/SMTP.php';

/** PHPMailer sem rede: guarda o transporte de cada send() e lança a exceção real quando pedido. */
final class EmailTransporteReq442MailerDuble extends PHPMailer
{
    /** @var array<int, array{secure:string,port:int,autoTLS:bool,anexos:int}> */
    public static array $envios = [];
    public static bool $falhar = false;

    public function send()
    {
        self::$envios[] = [
            'secure' => $this->SMTPSecure,
            'port' => $this->Port,
            'autoTLS' => $this->SMTPAutoTLS,
            'anexos' => count($this->getAttachments()),
        ];
        if (self::$falhar) {
            $this->ErrorInfo = 'SMTP Error: Could not connect to SMTP host.';
            throw new PHPMailerException($this->ErrorInfo);
        }
        return true;
    }
}

/**
 * REQ-442 / BATCH-452 (BL-020): transporte e limpeza de temporários pela função pública.
 *
 * `EmailSecureBl020Test` cobre a tradução do valor. Aqui a chamada é `comunicacao_email()`, como nos módulos, com a
 * fila em SQLite. O temporário só pode sumir no estado final: apagá-lo a cada exceção faria a nova tentativa da fila
 * sair sem o anexo.
 */
final class EmailTransporteTemporariosReq442Test extends TestCase
{
    private PDO $pdo;
    private string $pasta;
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
        EmailTransporteReq442MailerDuble::$envios = [];
        EmailTransporteReq442MailerDuble::$falhar = false;

        $this->pasta = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req442-' . bin2hex(random_bytes(4)) . DIRECTORY_SEPARATOR;
        mkdir($this->pasta, 0777, true);

        $this->pdo = $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE comunicacao_mensagens (
            id_comunicacao_mensagens INTEGER PRIMARY KEY AUTOINCREMENT, id_hosts INTEGER, canal TEXT, status TEXT,
            prioridade INTEGER, destinatario TEXT, destinatario_original TEXT, assunto TEXT, payload_json TEXT,
            chave_idempotencia TEXT UNIQUE, tentativas INTEGER NOT NULL DEFAULT 0, max_tentativas INTEGER,
            proxima_tentativa_em TEXT, reservado_em TEXT, erro_ultimo TEXT, enviado_em TEXT, data_criacao TEXT,
            data_modificacao TEXT)");

        $_GESTOR['comunicacao-fila-db'] = [
            'consultar' => static function (string $sql) use ($pdo): array {
                if (str_starts_with($sql, 'SELECT GET_LOCK(')) return [['adquirida' => 1]];
                if (str_starts_with($sql, 'SELECT RELEASE_LOCK(')) return [];
                return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            },
            'executar' => static fn(string $sql): int => (int)$pdo->exec($sql),
            'inserir' => static function (string $sql) use ($pdo) {
                $pdo->exec($sql);
                return (int)$pdo->lastInsertId();
            },
            'escapar' => static fn(string $v): string => str_replace("'", "''", $v),
            'disponivel' => static fn(): bool => true,
        ];
        unset($_GESTOR['comunicacao-fila-disponivel'], $_GESTOR['comunicacao-relogio']);
        $_GESTOR['comunicacao-mailer-factory'] = static fn() => new EmailTransporteReq442MailerDuble(true);
        $_GESTOR['bibliotecas-dados']['formulario'] = ['formulario.php'];
        $_GESTOR['bibliotecas-dados']['comunicacao'] = ['comunicacao.php'];
        $_GESTOR['logs-path'] = $this->pasta;
        $_GESTOR['debug'] = false;
        $this->hookDrivers(true);
        $this->configurar(['secure' => 'true', 'port' => 465]);
    }

    protected function tearDown(): void
    {
        global $_GESTOR, $_CONFIG;
        $this->hookDrivers(false);
        $_GESTOR = $this->gestorOriginal;
        $_CONFIG = $this->configOriginal;
        foreach (glob($this->pasta . '*') ?: [] as $f) @unlink($f);
        @rmdir($this->pasta);
    }

    /** Evento `comunicacao.drivers` carregado e vazio, para o HookManager não consultar o banco. */
    private function hookDrivers(bool $isolar): void
    {
        $manager = HookManager::getInstance();
        $ref = new ReflectionClass($manager);
        foreach (['loaded' => true, 'filters' => []] as $nome => $valor) {
            $prop = $ref->getProperty($nome);
            $dados = $prop->getValue($manager);
            unset($dados['comunicacao']['drivers'], $dados['*']['drivers']);
            if ($isolar) {
                $dados['comunicacao']['drivers'] = $valor;
                $dados['*']['drivers'] = $valor;
            }
            $prop->setValue($manager, $dados);
        }
    }

    private function configurar(array $server, int $maxTentativas = 4): void
    {
        global $_CONFIG;
        $_CONFIG['email'] = [
            'ativo' => true,
            'server' => $server + ['host' => 'smtp.exemplo.test', 'user' => 'u@exemplo.test', 'pass' => 'segredo'],
            'sender' => ['from' => 'noreply@exemplo.test'],
            'ambiente' => 'development',
            'redirect_to' => '',
            'timeout' => 15,
            'fila' => ['modo' => 'hibrido', 'rate_limit' => 30, 'max_tentativas' => $maxTentativas, 'retencao_dias' => 90],
        ];
    }

    private function enviar(array $extra = [], array $mensagem = []): bool
    {
        return comunicacao_email($extra + [
            'destinatarios' => [['email' => 'cliente@exemplo.test']],
            'mensagem' => $mensagem + ['assunto' => 'Teste', 'htmlCompleto' => '<p>Oi</p>'],
        ]);
    }

    /** @return array{0:array<string,mixed>,1:string,2:string,3:string} mensagem, anexo temporário, imagem temporária, arquivo permanente */
    private function mensagemComArquivos(): array
    {
        $anexo = $this->pasta . 'anexo.tmp';
        $imagem = $this->pasta . 'imagem.tmp';
        $permanente = $this->pasta . 'contrato.pdf';
        foreach ([$anexo, $imagem, $permanente] as $f) file_put_contents($f, 'x');

        return [[
            'anexos' => [
                ['caminho' => $anexo, 'nome' => 'pedido.pdf', 'tmpCaminho' => $anexo],
                ['caminho' => $permanente, 'nome' => 'contrato.pdf'],
            ],
            'imagens' => [['caminho' => $imagem, 'cid' => 'logo', 'nome' => 'logo.png', 'imagemTmpCaminho' => $imagem]],
        ], $anexo, $imagem, $permanente];
    }

    // ===================================================== transporte

    /** @return array<string, array{0:mixed,1:?int,2:string,3:int,4:bool}> */
    public static function modos(): array
    {
        return [
            'modelo do .env (true/465)' => ['true', 465, 'ssl', 465, true],
            'ssl com espacos e maiusculas' => [' SSL ', null, 'ssl', 465, true],
            'booleano true' => [true, 465, 'ssl', 465, true],
            'tls' => ['tls', 587, 'tls', 587, true],
            'TLS com espacos' => [' TLS ', null, 'tls', 587, true],
            'none (desenvolvimento): sem STARTTLS oportunista' => ['none', 1025, '', 1025, false],
            'false: STARTTLS se o servidor oferecer' => ['false', 587, '', 587, true],
            'vazio: SMTPS' => ['', 465, 'ssl', 465, true],
            'desconhecido: nunca texto puro' => ['qualquer', 465, 'ssl', 465, true],
        ];
    }

    #[DataProvider('modos')]
    public function testModoDoEnvChegaAoPhpMailer($valor, ?int $porta, string $secure, int $portaEsperada, bool $autoTLS): void
    {
        $this->configurar(['secure' => $valor, 'port' => $porta]);

        self::assertTrue($this->enviar());
        self::assertSame([['secure' => $secure, 'port' => $portaEsperada, 'autoTLS' => $autoTLS, 'anexos' => 0]], EmailTransporteReq442MailerDuble::$envios);
    }

    public function testTesteDeEnvioEServidorDaChamadaUsamAMesmaRegra(): void
    {
        self::assertTrue($this->enviar(['EMAIL_TESTS' => true, 'EMAIL_SECURE' => ' Tls ', 'EMAIL_PORT' => '587']));
        self::assertTrue($this->enviar(['servidor' => ['seguro' => 'tls', 'porta' => 587]]));
        self::assertTrue($this->enviar(['servidor' => ['seguro' => true, 'porta' => 465]]));

        self::assertSame(['tls', 'tls', 'ssl'], array_column(EmailTransporteReq442MailerDuble::$envios, 'secure'));
        self::assertSame([587, 587, 465], array_column(EmailTransporteReq442MailerDuble::$envios, 'port'));
    }

    // ===================================================== temporários

    public function testExcecaoDefinitivaApagaSoOsTemporarios(): void
    {
        [$mensagem, $anexo, $imagem, $permanente] = $this->mensagemComArquivos();
        $this->configurar(['secure' => 'tls', 'port' => 587], 1);
        EmailTransporteReq442MailerDuble::$falhar = true;

        self::assertFalse($this->enviar([], $mensagem));
        self::assertSame(3, EmailTransporteReq442MailerDuble::$envios[0]['anexos'], 'os arquivos existiam no envio');
        self::assertFileDoesNotExist($anexo);
        self::assertFileDoesNotExist($imagem);
        self::assertFileExists($permanente, 'arquivo sem tmpCaminho não é temporário');
    }

    public function testExcecaoNoEnvioDeTesteApagaTemporariosNaPrimeiraFalha(): void
    {
        [$mensagem, $anexo, $imagem] = $this->mensagemComArquivos();
        EmailTransporteReq442MailerDuble::$falhar = true;

        self::assertFalse($this->enviar(['EMAIL_TESTS' => true], $mensagem));
        self::assertFileDoesNotExist($anexo);
        self::assertFileDoesNotExist($imagem);
    }

    public function testExcecaoSemATabelaDaFilaApagaTemporarios(): void
    {
        global $_GESTOR;
        $_GESTOR['comunicacao-fila-db']['disponivel'] = static fn(): bool => false;
        [$mensagem, $anexo, $imagem] = $this->mensagemComArquivos();
        EmailTransporteReq442MailerDuble::$falhar = true;

        self::assertFalse($this->enviar([], $mensagem));
        self::assertFileDoesNotExist($anexo);
        self::assertFileDoesNotExist($imagem);
    }

    public function testExcecaoComNovaTentativaMantemOAnexoAteOEnvio(): void
    {
        global $_GESTOR;
        $agora = strtotime('2026-12-26 10:00:10');
        $_GESTOR['comunicacao-relogio'] = static function () use (&$agora): int { return $agora; };
        [$mensagem, $anexo, $imagem] = $this->mensagemComArquivos();
        EmailTransporteReq442MailerDuble::$falhar = true;

        self::assertTrue($this->enviar([], $mensagem), 'aceito na fila para nova tentativa');
        self::assertFileExists($anexo);
        self::assertFileExists($imagem);

        EmailTransporteReq442MailerDuble::$falhar = false;
        $agora += 3600;
        comunicacao_fila_processar();

        self::assertSame('enviado', $this->pdo->query('SELECT status FROM comunicacao_mensagens')->fetchColumn());
        self::assertSame([3, 3], array_column(EmailTransporteReq442MailerDuble::$envios, 'anexos'), 'a nova tentativa sai com os arquivos');
        self::assertFileDoesNotExist($anexo);
        self::assertFileDoesNotExist($imagem);
    }
}

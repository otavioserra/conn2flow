<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ambiente-env.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ambiente-segredos.php';

/** REQ-378 / BATCH-388: contratos estáticos. O comportamento por HTTP está em AmbienteSegredosReq378IntegracaoTest. */
final class AmbienteSegredosReq378Test extends TestCase
{
    /** Um campo de senha novo na tela, fora do catálogo, voltaria a renderizar o valor sem que nada avisasse. */
    public function testCampoDeSenhaDaTelaSoTrazMarcadorDoCatalogo(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/admin-environment/resources/$idioma/pages/admin-environment/admin-environment.html");
            preg_match_all('/<input\b[^>]*type="password"[^>]*>/s', $html, $campos);
            $ids = [];
            foreach ($campos[0] as $campo) {
                $id = preg_match('/\bid="([^"]+)"/', $campo, $m) ? $m[1] : $campo;
                $ids[] = $id;
                // Campo com valor inicial só pode trazer o marcador do catálogo, que sai vazio.
                $valor = preg_match('/\bvalue="([^"]+)"/', $campo, $m) ? $m[1] : '';
                if ($valor !== '') self::assertArrayHasKey($valor, ambiente_segredos_marcadores([], static fn($v) => $v), "$idioma: $id");
            }
            self::assertSame([], array_diff(array_keys(ambiente_segredos_catalogo()), $ids), $idioma);
        }
    }

    public function testOperacaoSemeadaSoParaAdministradores(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $operacoes = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/module_operations.json"), true);
            $propria = array_values(array_filter($operacoes, static fn($o) => $o['id'] === 'gerenciar-segredos-ambiente'));
            self::assertSame(['admin-environment', 'gerenciar-segredos-ambiente', 'A'], [$propria[0]['modulo_id'], $propria[0]['operacao'], $propria[0]['status']]);
        }
        $concessoes = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/resources/user_profiles_modules_operations.json'), true);
        self::assertSame(['administradores'], array_column(array_filter($concessoes, static fn($c) => $c['operacao'] === 'gerenciar-segredos-ambiente'), 'perfil'));
    }

    public function testRedacaoCobreAsFormasTransmitidas(): void
    {
        $segredo = 'SEG-SINT-a&b "c"/é';
        $texto = implode(' | ', [$segredo, base64_encode($segredo), rawurlencode($segredo), urlencode($segredo), htmlspecialchars($segredo, ENT_QUOTES), json_encode($segredo)]);
        self::assertSame('*** | *** | *** | *** | *** | "***"', ambiente_segredos_redigir($texto, [$segredo, '', '  ']));
        self::assertSame('sem segredo', ambiente_segredos_redigir('sem segredo', ['']));
    }

    public function testValorSoDeEspacosPreservaEValorIgualAoGravadoContaComoTroca(): void
    {
        self::assertSame(['trocar' => [], 'limpar' => [], 'code' => null, 'campos' => []], ambiente_segredos_intencao(['email_pass' => '   ']));
        self::assertSame(['EMAIL_PASS' => 'x'], ambiente_segredos_intencao(['email_pass' => 'x'])['trocar']);
        self::assertSame(['SEGREDO_CONFLITO', ['email_pass']], array_values(array_intersect_key(
            ambiente_segredos_intencao(['email_pass' => 'x', 'segredos_limpar' => ['EMAIL_PASS']]), ['code' => 1, 'campos' => 1])));
    }

    public function testCaractereDeControleELimiteDeTamanho(): void
    {
        foreach (["\0", "\t", "\x0B", "\x1B", "\x1F", "\x7F", "\r", "\n"] as $controle) {
            self::assertSame('SEGREDO_INVALIDO', ambiente_segredos_intencao(['email_pass' => 'a' . $controle . 'b'])['code'], bin2hex($controle));
            self::assertSame('SEGREDO_INVALIDO', ambiente_segredos_para_teste('email_pass', 'a' . $controle . 'b', [], [])['code'], bin2hex($controle));
        }
        self::assertNull(ambiente_segredos_intencao(['email_pass' => str_repeat('a', 4096)])['code']);
        self::assertSame(['SEGREDO_INVALIDO', ['email_pass']], array_values(array_intersect_key(
            ambiente_segredos_intencao(['email_pass' => str_repeat('a', 4097)]), ['code' => 1, 'campos' => 1])));
    }

    public function testEscritorDoEnvNaoDeixaOValorInterpolarEPreservaOResto(): void
    {
        $original = "# nota\r\nexport AAA='x' # fica\r\nSENHA=\"segredo\"\r\nB=1\r\n";
        foreach (['a${SENHA}@x.com', '$SENHA', 'c:\\novo\\${SENHA}', '"${SENHA}"', "x\nB=2", '\\', ''] as $valor) {
            $novo = ambiente_env_mesclar($original, ['B' => $valor, 'NOVA' => $valor]);
            self::assertSame(['AAA' => 'x', 'SENHA' => 'segredo', 'B' => $valor, 'NOVA' => $valor], Dotenv\Dotenv::parse($novo), $valor);
            self::assertStringStartsWith(substr($original, 0, strpos($original, 'B=')), $novo);
        }
    }

    public function testMascaraDoSmtpCobreAsFormasDoAuth(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';
        $servidor = ['user' => 'conta@x.invalid', 'pass' => 'SEG-SINT-smtp'];
        $formas = [$servidor['pass'], base64_encode($servidor['pass']), base64_encode("\0conta@x.invalid\0SEG-SINT-smtp"), base64_encode("conta@x.invalid\0conta@x.invalid\0SEG-SINT-smtp")];
        self::assertSame('535 *** *** *** ***', comunicacao_texto_sem_segredo('535 ' . implode(' ', $formas), $servidor));
        self::assertSame('535 ***', comunicacao_smtp_debug_mascarar('535 ' . $formas[2], $servidor));
        self::assertSame('sem senha', comunicacao_texto_sem_segredo('sem senha', ['user' => 'conta', 'pass' => '']));
    }

    /**
     * Resíduo do A1: o destino interpolado não vale para o envio. Fora de produção nada sai; em produção segue o destinatário real.
     *
     * @param array{0:string[],1:bool,2:bool,3:bool} $esperado destinatários, ativo, bloqueado, recusado
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('redirecionamentos')]
    public function testDestinoDoEnvioComRedirecionamento(?string $env, string $ambiente, bool $permitir, array $esperado, ?string $configurado = null): void
    {
        global $_GESTOR, $_CONFIG;
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/log.php';
        [$gestor, $config] = [$_GESTOR, $_CONFIG];
        $pasta = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-redirect-' . bin2hex(random_bytes(6)) . '/';
        mkdir($pasta);
        $enviados = new ArrayObject();
        try {
            if ($env === 'DIRETORIO') mkdir($pasta . '.env'); // existe e não pode ser lido, em qualquer sistema
            elseif ($env !== null) file_put_contents($pasta . '.env', $env);
            $valores = is_file($pasta . '.env') ? Dotenv\Dotenv::parse($env) : [];
            $_GESTOR['AUTH_PATH_SERVER'] = $_GESTOR['logs-path'] = $pasta;
            unset($_GESTOR['ambiente-env-interpola'], $_GESTOR['comunicacao-redirect-aviso'], $_GESTOR['comunicacao-seguranca-avisos']);
            $_GESTOR['debug'] = false;
            $_GESTOR['comunicacao-mailer-factory'] = static fn() => new class($enviados) extends PHPMailer\PHPMailer\PHPMailer {
                public function __construct(private ArrayObject $enviados) { parent::__construct(true); }
                public function send() { $this->enviados[] = array_keys($this->getAllRecipientAddresses()); return true; }
            };
            $_CONFIG['email'] = ['ativo' => true, 'server' => ['host' => 'smtp.x.invalid', 'user' => 'u', 'pass' => 'senha-smtp', 'port' => 465, 'secure' => true],
                'ambiente' => $ambiente, 'redirect_permitir_producao' => $permitir, 'redirect_to' => $configurado ?? ($valores['MAIL_REDIRECT_TO'] ?? '')];

            $status = comunicacao_redirecionamento_status();
            $payload = ['sender' => ['from' => 'de@x.invalid'], 'message' => ['subject' => 'Assunto', 'body' => 'Corpo'],
                'recipients' => [['email' => 'pessoa@real.invalid'], ['email' => 'copia@real.invalid', 'tipo' => 'cc'], ['email' => 'oculta@real.invalid', 'tipo' => 'bcc']]];
            $envio = comunicacao_email_transmitir($payload, comunicacao_email_servidor()['server']);
            $log = implode('', array_map(file_get_contents(...), glob($pasta . 'email-*.log')));

            self::assertSame($esperado, [$enviados[0] ?? [], $status['ativo'], $status['bloqueado'], $status['recusado']]);
            self::assertSame($esperado[0] !== [], $envio['ok']);
            if ($status['recusado']) {
                self::assertStringStartsWith('Envio recusado: MAIL_REDIRECT_TO', $envio['erro']);
                self::assertStringContainsString($envio['erro'], $log);
            }
            // Literal: aviso e estado de sempre.
            if ($status['bloqueado']) self::assertStringContainsString('IGNORADO (destino: ' . ($status['configurado'] ?: 'omitido'), $log);
            self::assertStringNotContainsString('SEG-SINT', json_encode([$status, $envio, comunicacao_redirecionamento_destino(true)]) . $log);
        } finally {
            [$_GESTOR, $_CONFIG] = [$gestor, $config];
            if (is_dir($pasta . '.env')) rmdir($pasta . '.env');
            foreach (array_merge(glob($pasta . '*'), glob($pasta . '.env*')) as $arquivo) unlink($arquivo);
            rmdir($pasta);
        }
    }

    public static function redirecionamentos(): array
    {
        $segredo = "EMAIL_PASS=SEG-SINT-abcdef\nVAZIA=\n";
        $reais = ['pessoa@real.invalid', 'copia@real.invalid', 'oculta@real.invalid'];
        $recusado = [[], false, false, true];

        return [
            'interpolado, desenvolvimento' => [$segredo . 'MAIL_REDIRECT_TO=a${EMAIL_PASS}@x.com', 'development', false, $recusado],
            'interpolado entre aspas, homologação' => [$segredo . 'MAIL_REDIRECT_TO="a${EMAIL_PASS}@x.com"', 'staging', false, $recusado],
            'variável inexistente' => [$segredo . 'MAIL_REDIRECT_TO=${CAIXA}', 'development', false, $recusado],
            'variável vazia' => [$segredo . 'MAIL_REDIRECT_TO=${VAZIA}', 'development', false, $recusado],
            'interpolado, produção' => [$segredo . 'MAIL_REDIRECT_TO=a${EMAIL_PASS}@x.com', 'production', false, [$reais, false, true, false]],
            'interpolado, produção com permissão' => [$segredo . 'MAIL_REDIRECT_TO=a${EMAIL_PASS}@x.com', 'production', true, $recusado],
            'literal, desenvolvimento' => [$segredo . 'MAIL_REDIRECT_TO=qa@x.com', 'development', false, [['qa@x.com'], true, false, false]],
            'literal, produção' => [$segredo . 'MAIL_REDIRECT_TO=qa@x.com', 'production', false, [$reais, false, true, false]],
            'desligado, outra chave interpolada' => [$segredo . "OUTRA=\${EMAIL_PASS}\nMAIL_REDIRECT_TO=", 'development', false, [$reais, false, false, false]],
            '.env ausente, valor do ambiente' => [null, 'development', false, [['qa@x.com'], true, false, false], 'qa@x.com'],
            '.env ausente, desligado' => [null, 'development', false, [$reais, false, false, false]],
            '.env ilegível, desenvolvimento' => ['DIRETORIO', 'development', false, $recusado, 'aSEG-SINT-abcdef@x.com'],
            '.env ilegível, produção' => ['DIRETORIO', 'production', false, [$reais, false, true, false], 'aSEG-SINT-abcdef@x.com'],
        ];
    }

    public function testInterpolacaoELidaUmaVezPorRequisicaoEDeNovoDepoisDeGravar(): void
    {
        global $_GESTOR;
        $gestor = $_GESTOR;
        $pasta = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-redirect-' . bin2hex(random_bytes(6)) . '/';
        mkdir($pasta);
        try {
            $_GESTOR['AUTH_PATH_SERVER'] = $pasta;
            unset($_GESTOR['ambiente-env-interpola']);
            file_put_contents($pasta . '.env', "A=1\nMAIL_REDIRECT_TO=\${A}@x.com\n");
            self::assertSame([true, false], [ambiente_env_interpola('MAIL_REDIRECT_TO'), ambiente_env_interpola('A')]);
            file_put_contents($pasta . '.env', "MAIL_REDIRECT_TO=qa@x.com\n");
            self::assertTrue(ambiente_env_interpola('MAIL_REDIRECT_TO'), 'na mesma requisição não relê');
            self::assertTrue(ambiente_env_gravar(['MAIL_REDIRECT_TO' => 'outro@x.com']));
            self::assertFalse(ambiente_env_interpola('MAIL_REDIRECT_TO'), 'a gravação desta requisição já vale');
        } finally {
            $_GESTOR = $gestor;
            foreach (glob($pasta . '.env*') as $arquivo) unlink($arquivo);
            rmdir($pasta);
        }
    }
}

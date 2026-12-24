<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/** REQ-407 / BATCH-417: o Salvar do Ambiente e o da Comunicação por HTTP no roteador real, com duas abas abertas. */
final class AmbienteSecoesReq407IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq407!';
    private const ROTA = 'admin-environment/';
    private const REAUTENTICAR = ['reautenticacao_senha' => self::SENHA];
    private const FILA = ['modo' => 'hibrido', 'rate_limit' => '30', 'max_tentativas' => '4', 'retencao_dias' => '90'];
    /** O SQLite não tem `SHOW TABLES` nem `GET_LOCK`: só isso é trocado. */
    private const PRELUDIO = <<<'PHP'
<?php
$_GESTOR['comunicacao-fila-db'] = [
    'consultar' => static function ($sql) {
        if (str_contains($sql, '_LOCK(')) return [['adquirida' => 1]];
        $linhas = [];
        $consulta = banco_query($sql);
        while ($consulta && $consulta !== true && ($linha = banco_fetch_assoc($consulta))) $linhas[] = $linha;
        return $linhas;
    },
    'executar' => static fn($sql) => banco_query($sql) === false ? false : (int)banco_linhas_afetadas(),
    'inserir' => static fn($sql) => banco_query($sql) === false ? false : (int)banco_last_id(),
    'escapar' => static fn($valor) => banco_escape_field((string)$valor),
    'disponivel' => static fn() => true,
];
PHP;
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

    public function testDuasAbasNaMesmaSecaoAAntigaERecusadaSemEscrever(): void
    {
        $this->iniciar();
        $abaUm = $abaDois = $this->versoes();
        self::assertSame('success', $this->salvar(['email_from_name' => 'Da aba um'], $abaUm)['status']);
        $recusa = $this->recusado('FORMULARIO_OBSOLETO', 409, ['email_reply_to' => 'velha@exemplo.invalid'], $abaDois);
        self::assertSame(['email'], $recusa['sections']);
        self::assertStringContainsString('recarregue a página', $recusa['message']);
        self::assertStringContainsString('Nada foi salvo. Email:', $recusa['message']);
        foreach (['', 'x', ['a'], null] as $versao) $this->recusado('FORMULARIO_OBSOLETO', 409, ['email_reply_to' => 'v@exemplo.invalid'], ['email' => $versao]);
        self::assertStringContainsString('reload the page', $this->pedir(['email_reply_to' => 'v@exemplo.invalid'], $abaDois, 'en/' . self::ROTA)->json()['message']);
    }

    public function testDuasAbasEmSecoesDiferentesNaoSeDesfazem(): void
    {
        $this->iniciar();
        $abaDois = $this->versoes();
        $primeiro = $this->salvar(['site_name' => 'Da aba um'], $this->versoes());
        self::assertSame('success', $primeiro['status']);
        self::assertSame('success', $this->salvar(['turnstile_site_key' => 'chave-dois'] + self::REAUTENTICAR, $abaDois)['status']);
        self::assertSame(['Da aba um', 'chave-dois'], [$this->env()['SITE_NAME'], $this->env()['TURNSTILE_SITE_KEY']]);
        // A resposta traz a versão nova da seção: a mesma aba salva de novo sem recarregar.
        self::assertSame($this->versoes()['site'], $primeiro['versions']['site']);
        self::assertSame('success', $this->salvar(['site_name' => 'De novo'], $primeiro['versions'])['status']);
        // A aba dois não recebeu versão nova do Site, que ela não mostrou em dia.
        self::assertArrayNotHasKey('site', $this->salvar(['turnstile_site_key' => 'chave-tres'] + self::REAUTENTICAR, ['usuario' => $this->versoes()['usuario']] + $abaDois)['versions']);
    }

    public function testCampoAusenteOcultoOuVazioNaoMudaNada(): void
    {
        $this->iniciar(['EMAIL_ACTIVE' => '1']);
        $antes = $this->bytes();
        // Enviado sem ser declarado: ignorado. É o caso do campo oculto e do preenchido pelo navegador.
        $resposta = $this->admin->ajax(self::ROTA, 'salvar', ['email_host' => '', 'mail_redirect_to' => '', 'mail_redirect_active' => 'false', 'email_active' => 'false',
            'email_pass' => '', 'turnstile_mode' => 'managed', 'site_name' => 'Antes', 'alteracoes' => ['site_name'], 'versoes' => $this->versoes()], $this->csrf);
        self::assertSame([200, 'SEM_MUDANCA'], [$resposta->status, $resposta->json()['code'] ?? null], $resposta->html);
        self::assertSame($antes, $this->bytes());
        // Declarado e não enviado, desconhecido ou segredo citado como campo comum: recusado.
        foreach ([['alteracoes' => ['email_host']], ['alteracoes' => ['db_password'], 'db_password' => 'x'], ['alteracoes' => ['email_pass'], 'email_pass' => ''],
            ['alteracoes' => 'site_name', 'site_name' => 'x'], ['alteracoes' => [['site_name']]]] as $campos) $this->recusado('FORMULARIO_INVALIDO', 422, $campos);
        // Página aberta antes desta versão: manda tudo, sem declarar.
        $velha = $this->admin->ajax(self::ROTA, 'salvar', ['site_name' => 'x', 'email_host' => ''], $this->csrf);
        self::assertSame([409, 'FORMULARIO_OBSOLETO'], [$velha->status, $velha->json()['code']]);
        self::assertSame('email-redirect-required', $this->salvar(['mail_redirect_to' => ''])['code']);
        self::assertSame($antes, $this->bytes());
        // Salvar outra seção mantém o que a tela não sabe representar.
        self::assertSame('success', $this->salvar(['site_name' => 'Outro'])['status']);
        self::assertSame(str_replace('SITE_NAME="Antes"', 'SITE_NAME=Outro', $antes), $this->bytes());
    }

    public function testOpcaoDesconhecidaApareceEPermanece(): void
    {
        $estranhos = ['HTML_SANITIZE' => 'produção<b>', 'HTML_SANITIZE_JS' => 'on',
            'CAPTCHA_PROVIDER' => 'hcaptcha', 'TURNSTILE_MODE' => 'x'];
        $this->iniciar($estranhos);
        foreach ([self::ROTA => 'Valor atual não reconhecido, mantido: ', 'en/' . self::ROTA => 'Unrecognized current value, kept: '] as $rota => $texto) {
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $this->admin->get($rota)->html);
            foreach ($estranhos as $chave => $valor) {
                $select = $dom->getElementById(strtolower($chave));
                $marcadas = [];
                foreach ($select->getElementsByTagName('option') as $opcao) if ($opcao->hasAttribute('selected')) $marcadas[] = [$opcao->getAttribute('value'), $opcao->textContent];
                self::assertSame([['__atual__', $texto . $valor]], $marcadas, $chave);
            }
            self::assertSame('__atual__', $dom->getElementById('captcha_provider')->getAttribute('data-current'));
        }
        self::assertSame('success', $this->salvar(['site_name' => 'Outro', 'turnstile_site_key' => 'chave'] + self::REAUTENTICAR)['status']);
        self::assertSame($estranhos, array_intersect_key($this->env(), $estranhos));
        foreach (['turnstile_mode' => '__atual__', 'captcha_provider' => 'produção', 'html_sanitize' => '', 'email_active' => 'sim'] as $campo => $valor) {
            $this->recusado('OPCAO_INVALIDA', 422, [$campo => $valor]);
        }
        self::assertSame('success', $this->salvar(['turnstile_mode' => 'invisible'] + self::REAUTENTICAR)['status']);
        self::assertSame('invisible', $this->env()['TURNSTILE_MODE']);
    }

    /** Valor resolvido de outra variável pode ser um segredo: a opção diz que depende dela, sem o mostrar. */
    public function testOpcaoQueDependeDeOutraVariavelNaoMostraOValor(): void
    {
        $this->iniciar(['EMAIL_PASS' => 'SEG-SINT-opcao', 'TURNSTILE_MODE' => null]);
        file_put_contents($this->arquivo(), "TURNSTILE_MODE=\${EMAIL_PASS}\n", FILE_APPEND);
        $html = $this->admin->get(self::ROTA)->html;
        self::assertStringContainsString('mantido: depende de outra variável do .env', $html);
        self::assertStringNotContainsString('SEG-SINT-opcao', $html);
    }

    public function testRedirecionamentoMostraOImpactoEPedeConfirmacao(): void
    {
        $this->iniciar();
        $this->mensagem('{"redirecionamento":{"teste":true,"destino":"qa@exemplo.invalid"}}');
        $this->mensagem('{"redirecionamento":{"teste":false}}');
        $desligar = ['mail_redirect_active' => 'false', 'mail_redirect_to' => 'qa@exemplo.invalid', 'email_from_name' => 'Junto'];
        $versoes = $this->versoes();

        $pergunta = $this->recusado('REDIRECIONAMENTO_CONFIRMAR', 409, $desligar, $versoes);
        self::assertMatchesRegularExpression('/[Nn]a fila: 1 .*de teste.*\b1\b.*reais/', $pergunta['message']);
        self::assertDoesNotMatchRegularExpression('/#[a-z]+#/', $pergunta['message'] . $pergunta['cancelado']);
        // Confirmação de outra mudança, ou de antes de chegar mais gente real à fila, não vale.
        $this->recusado('REDIRECIONAMENTO_CONFIRMAR', 409, ['mail_redirect_to' => 'nova@exemplo.invalid', 'mail_redirect_active' => 'true',
            'redirecionamento_confirmacao' => $pergunta['confirmacao']], $versoes);
        $this->mensagem('{"redirecionamento":{"teste":false}}');
        $this->recusado('REDIRECIONAMENTO_CONFIRMAR', 409, $desligar + ['redirecionamento_confirmacao' => $pergunta['confirmacao']], $versoes);
        $nova = $this->recusado('REDIRECIONAMENTO_CONFIRMAR', 409, $desligar, $versoes);

        // Confirmado, falta a senha; a recusa explica o motivo.
        $confirmado = $desligar + ['redirecionamento_confirmacao' => $nova['confirmacao']];
        self::assertStringContainsString('para onde vão os e-mails', $this->recusado('REAUTH_REQUIRED', 403, $confirmado, $versoes)['reason']);
        $this->recusado('REAUTH_INVALID', 403, $confirmado + ['reautenticacao_senha' => 'errada'], $versoes);
        self::assertSame('success', $this->salvar($confirmado + self::REAUTENTICAR, $versoes)['status']);
        self::assertSame(['', 'qa@exemplo.invalid', 'qa@exemplo.invalid', 'Junto'], [$this->env()['MAIL_REDIRECT_TO'], $this->env()['MAIL_REDIRECT_TO_PAUSED'],
            $this->env()['MAIL_REDIRECT_TO_LAST'], $this->env()['EMAIL_FROM_NAME']]);
        $log = $this->app->log('comunicacao-redirecionamento');
        self::assertMatchesRegularExpression('/redirecionamento desligar operador=\d+ teste=1 reais=2 enviando=0/', $log);
        self::assertStringNotContainsString('@', $log);
        self::assertSame(3, (int)$this->app->consultar("SELECT COUNT(*) AS n FROM comunicacao_mensagens WHERE status = 'pendente'")[0]['n'], 'nada foi descartado nem enviado');
    }

    public function testMensagemAntigaSemProvaBloqueiaNasDuasTelasENaPromocaoAProducao(): void
    {
        $this->iniciar();
        $this->mensagem('{}');
        $recusa = $this->recusado('REDIRECIONAMENTO_BLOQUEADO', 409, ['mail_redirect_active' => 'false', 'mail_redirect_to' => 'qa@exemplo.invalid']);
        self::assertMatchesRegularExpression('/e-mails antigos.*de teste: 1\./i', $recusa['message']);
        self::assertStringContainsString('cancele-os em Comunicação', $recusa['message']);
        self::assertArrayNotHasKey('confirmacao', $recusa);
        $this->recusado('REDIRECIONAMENTO_BLOQUEADO', 409, ['app_env' => 'production', 'app_env_confirmado' => 'true']);
        $antes = $this->bytes();
        self::assertSame('REDIRECIONAMENTO_BLOQUEADO', $this->comunicacao(['mail_redirect_to' => ''])['code']);
        self::assertSame($antes, $this->bytes());

        // Cancelar a antiga é uma das saídas que o texto indica.
        $this->escrita()->exec("UPDATE comunicacao_mensagens SET status = 'cancelado'");
        $this->recusado('REDIRECIONAMENTO_CONFIRMAR', 409, ['app_env' => 'production', 'app_env_confirmado' => 'true']);
    }

    public function testComunicacaoSegueAsMesmasRegras(): void
    {
        $this->iniciar();
        $antiga = $this->versaoComunicacao();
        // Campo ausente mantém o destino.
        self::assertSame('Ok', $this->comunicacao(['rate_limit' => '31'])['status']);
        self::assertSame(['qa@exemplo.invalid', '31'], [$this->env()['MAIL_REDIRECT_TO'], $this->env()['COMUNICACAO_RATE_LIMIT']]);
        $antes = $this->bytes();
        self::assertSame('FORMULARIO_OBSOLETO', $this->comunicacao(['rate_limit' => '32', 'versao' => $antiga])['code']);
        $pergunta = $this->comunicacao(['mail_redirect_to' => '', 'rate_limit' => '31']);
        self::assertSame('REDIRECIONAMENTO_CONFIRMAR', $pergunta['code']);
        self::assertSame($antes, $this->bytes());
        $confirmado = ['mail_redirect_to' => '', 'rate_limit' => '31', 'redirecionamento_confirmacao' => $pergunta['confirmacao']];
        self::assertSame('REAUTH_REQUIRED', $this->comunicacao($confirmado)['code']);
        self::assertSame($antes, $this->bytes());
        self::assertSame('Ok', $this->comunicacao($confirmado + self::REAUTENTICAR)['status']);
        self::assertSame(['', 'qa@exemplo.invalid'], [$this->env()['MAIL_REDIRECT_TO'], $this->env()['MAIL_REDIRECT_TO_LAST']]);
    }

    /** Quem só tem os módulos não desvia e-mail, não muda o ambiente nem o que serve para tomar a conta de outra pessoa. */
    public function testSemAOperacaoNinguemDesviaOsEmails(): void
    {
        $this->iniciar(['APP_ENV' => 'production', 'MAIL_REDIRECT_TO' => ''], 5);
        $casos = [['app_env' => 'development', 'app_env_confirmado' => 'true', 'mail_redirect_to' => 'atacante@fora.invalid', 'mail_redirect_active' => 'true'],
            ['app_env' => 'development', 'app_env_confirmado' => 'true'], ['mail_redirect_to' => 'atacante@fora.invalid', 'mail_redirect_active' => 'false'],
            ['email_host' => 'coletor.invalid'], ['email_port' => '2525'], ['email_user' => 'outro'], ['email_secure' => 'tls'],
            ['site_primary_domain' => '', 'site_parked_domains' => 'fora.invalid'], ['oauth_google_client_id' => 'outro.apps.googleusercontent.com'], ['oauth_meta_app_id' => '999']];
        foreach ($casos as $campos) {
            self::assertStringContainsString('não pode mudar', $this->recusado('FORBIDDEN', 403, $campos + self::REAUTENTICAR)['message']);
        }
        $antes = $this->bytes();
        self::assertSame('Erro', $this->comunicacao(['mail_redirect_to' => 'atacante@fora.invalid'] + self::REAUTENTICAR)['status']);
        self::assertSame($antes, $this->bytes());
        // O resto da tela continua com ele.
        self::assertSame('success', $this->salvar(['site_name' => 'Do editor', 'email_from_name' => 'Editor'])['status']);
        self::assertSame('Ok', $this->comunicacao(['rate_limit' => '44'])['status']);

        // Administração: mesma mudança, com a senha.
        $this->app->encerrar();
        $this->iniciar(['EMAIL_PASS' => 'SEG-SINT-smtp']);
        foreach (array_slice($casos, 3) as $campos) {
            $this->recusado('REAUTH_REQUIRED', 403, $campos);
        }
        self::assertSame('success', $this->salvar(['email_host' => 'novo.invalid', 'site_name' => 'Junto'] + self::REAUTENTICAR)['status']);
        self::assertSame(['novo.invalid', 'Junto', 'SEG-SINT-smtp'], [$this->env()['EMAIL_HOST'], $this->env()['SITE_NAME'], $this->env()['EMAIL_PASS']]);
        self::assertStringContainsString('ambiente-segredos mudou EMAIL_HOST operador=', $this->app->log('ambiente-segredos'));
    }

    /** Não conseguir ler as operações não é "seu perfil não pode". */
    public function testOperacoesIlegiveisRespondemIndisponivel(): void
    {
        $this->iniciar();
        $banco = $this->escrita();
        $banco->exec('ALTER TABLE modulos_operacoes RENAME TO modulos_operacoes_fora');
        foreach ([['email_host' => 'novo.invalid'], ['email_pass' => 'SEG-SINT-novo']] as $campos) {
            self::assertStringContainsString('verificar sua permissão', $this->recusado('AUTORIDADE_INDISPONIVEL', 503, $campos + self::REAUTENTICAR)['message']);
        }
        $banco->exec('ALTER TABLE modulos_operacoes_fora RENAME TO modulos_operacoes');
        self::assertSame('success', $this->salvar(['email_host' => 'novo.invalid'] + self::REAUTENTICAR)['status']);
    }

    /** Trocar a caixa e desligar pelas telas: a lista mostra para onde o teste pendente vai agora. */
    public function testATelaMostraODestinoVerdadeiroDoTestePendente(): void
    {
        $this->iniciar();
        $this->mensagem('{"redirecionamento":{"teste":true,"destino":"qa@exemplo.invalid"}}', "'pessoa@real.invalid'");
        $destino = fn() => $this->admin->ajax('admin-comunicacao/', 'mensagens', [], $this->csrf)->json()['data']['itens'][0]['destinatario'];
        self::assertSame('qa@exemplo.invalid', $destino());
        foreach (['nova@exemplo.invalid', ''] as $caixa) {
            $pergunta = $this->comunicacao(['mail_redirect_to' => $caixa]);
            self::assertSame('Ok', $this->comunicacao(['mail_redirect_to' => $caixa, 'redirecionamento_confirmacao' => $pergunta['confirmacao']] + self::REAUTENTICAR)['status']);
            self::assertSame('nova@exemplo.invalid', $destino());
        }
        file_put_contents($this->arquivo(), str_replace('MAIL_REDIRECT_TO_LAST=nova@exemplo.invalid', 'MAIL_REDIRECT_TO_LAST=', $this->bytes()));
        self::assertSame('Retido: sem caixa de teste', $destino());
    }

    public function testFilaQueNaoSeDeixaConsultarNaoEFilaVazia(): void
    {
        $desligar = ['mail_redirect_active' => 'false', 'mail_redirect_to' => 'qa@exemplo.invalid'];
        // A pergunta "a tabela existe?" falhou, mas a fila responde e tem uma mensagem antiga.
        $this->iniciar([], null, "'disponivel' => static fn() => false");
        $this->mensagem('{}');
        $this->recusado('REDIRECIONAMENTO_BLOQUEADO', 409, $desligar);
        // Nem uma nem outra respondem.
        $this->app->encerrar();
        $this->iniciar([], null, "'disponivel' => static fn() => null, 'consultar' => static fn(\$sql) => []");
        $this->mensagem('{}');
        $this->recusado('REDIRECIONAMENTO_INDISPONIVEL', 409, $desligar);
        self::assertSame('REDIRECIONAMENTO_INDISPONIVEL', $this->comunicacao(['mail_redirect_to' => ''])['code']);
    }

    public function testNumeroVazioOuInvalidoERecusado(): void
    {
        $this->iniciar(['EMAIL_PORT' => '587 ', 'AUTH_JWT_ROTATION_DAYS' => '30d']);
        foreach (['email_port' => ['', '0', '65536', '58x', '1.5'], 'auth_jwt_rotation_days' => ['', '0', '-1'], 'auth_jwt_grace_hours' => ['', '-1', 'x']] as $campo => $valores) {
            foreach ($valores as $valor) {
                $recusa = $this->recusado('NUMERO_INVALIDO', 422, ['site_name' => 'Junto', $campo => $valor]);
                self::assertSame([[$campo], true], [$recusa['fields'], str_contains($recusa['message'], '1 a 65535')]);
            }
        }
        self::assertSame('success', $this->salvar(['site_name' => 'Junto'])['status']);
        self::assertSame(['587 ', '30d'], [$this->env()['EMAIL_PORT'], $this->env()['AUTH_JWT_ROTATION_DAYS']]);
        self::assertSame('success', $this->salvar(['auth_jwt_rotation_days' => '45', 'auth_jwt_grace_hours' => '0'])['status']);
    }

    /** Endereço que vem de outra variável do `.env`: a Comunicação não diz que salvou o que não mudou. */
    public function testValorQueDependeDeOutraVariavelTemAMesmaRegraNasDuasTelas(): void
    {
        $this->iniciar(['EMAIL_PASS' => 'SEG-SINT-ref', 'MAIL_REDIRECT_TO' => null]);
        file_put_contents($this->arquivo(), "MAIL_REDIRECT_TO=a\${EMAIL_PASS}@x.invalid\n", FILE_APPEND);
        $this->mensagem('{"redirecionamento":{"teste":true,"destino":""}}');
        $mantido = $this->comunicacao(['rate_limit' => '31']);
        self::assertSame('Ok', $mantido['status']);
        self::assertStringContainsString('ficou como estava', $mantido['message']);
        self::assertStringContainsString('MAIL_REDIRECT_TO=a${EMAIL_PASS}@x.invalid', $this->bytes());

        $desligar = ['mail_redirect_to' => '', 'mail_redirect_active' => 'false'];
        $ambiente = $this->recusado('REDIRECIONAMENTO_CONFIRMAR', 409, $desligar);
        $comunicacao = $this->comunicacao(['mail_redirect_to' => '']);
        self::assertSame([$ambiente['code'], $ambiente['message']], [$comunicacao['code'], $comunicacao['message']]);
        self::assertStringContainsString('ficam retidos', $ambiente['message']);
        self::assertSame('Ok', $this->comunicacao(['mail_redirect_to' => '', 'redirecionamento_confirmacao' => $comunicacao['confirmacao']] + self::REAUTENTICAR)['status']);
        self::assertSame(['', ''], [$this->env()['MAIL_REDIRECT_TO'], $this->env()['MAIL_REDIRECT_TO_LAST']]);
        self::assertStringNotContainsString('SEG-SINT', $ambiente['message'] . $mantido['message']);
    }

    public function testReenvioDeFalhaAntigaAvisaEPedeConfirmacao(): void
    {
        $this->iniciar();
        $this->mensagem('{}');
        $this->escrita()->exec("UPDATE comunicacao_mensagens SET status = 'falhou'");
        $pergunta = $this->recusado('REDIRECIONAMENTO_CONFIRMAR', 409, ['mail_redirect_active' => 'false', 'mail_redirect_to' => 'qa@exemplo.invalid']);
        self::assertStringContainsString('E-mails antigos que falharam, sem indicação de que são de teste: 1.', $pergunta['message']);
        file_put_contents($this->arquivo(), str_replace('MAIL_REDIRECT_TO="qa@exemplo.invalid"', 'MAIL_REDIRECT_TO=', str_replace('MAIL_REDIRECT_TO=qa@exemplo.invalid', 'MAIL_REDIRECT_TO=', $this->bytes())));
        $recusa = $this->admin->ajax('admin-comunicacao/', 'reenviar', ['id' => '1'], $this->csrf)->json();
        self::assertSame(['Erro', 'REENVIO_SEM_PROVA'], [$recusa['status'], $recusa['code']]);
        self::assertStringContainsString('pode entregá-lo a uma pessoa real', $recusa['message']);
        self::assertSame(1, (int)$this->app->consultar('SELECT COUNT(*) AS n FROM comunicacao_mensagens')[0]['n']);
    }

    public function testSegredoManterTrocarELimparComVersao(): void
    {
        $this->iniciar(['EMAIL_PASS' => 'SEG-SINT-um', 'TURNSTILE_SECRET_KEY' => 'SEG-SINT-dois']);
        $senha = ['reautenticacao_senha' => self::SENHA];
        $velha = $this->versoes();
        self::assertSame('success', $this->salvar(['email_from_name' => 'Comum', 'email_pass' => ''])['status']);
        self::assertSame('SEG-SINT-um', $this->env()['EMAIL_PASS'], 'vazio mantém');
        $this->recusado('FORMULARIO_OBSOLETO', 409, ['email_pass' => 'SEG-SINT-novo'] + $senha, $velha);
        $this->recusado('FORMULARIO_OBSOLETO', 409, ['segredos_limpar' => ['EMAIL_PASS']] + $senha, $velha);
        self::assertSame('success', $this->salvar(['email_pass' => 'SEG-SINT-novo'] + $senha)['status']);
        self::assertSame('success', $this->salvar(['segredos_limpar' => ['TURNSTILE_SECRET_KEY']] + $senha)['status']);
        self::assertSame(['SEG-SINT-novo', ''], [$this->env()['EMAIL_PASS'], $this->env()['TURNSTILE_SECRET_KEY']]);
        self::assertStringNotContainsString('SEG-SINT', $this->admin->get(self::ROTA)->html);
    }

    /** A versão muda depois da primeira conferência: a que vale é a feita com o arquivo travado. */
    public function testMudancaEntreAConferenciaEATravaERecusada(): void
    {
        $this->iniciar();
        $versoes = $this->versoes();
        $trava = fopen($this->arquivo() . '.lock', 'c');
        self::assertTrue(flock($trava, LOCK_EX));
        // O pedido passa pela primeira conferência e para na trava, que está com este processo.
        $php = 'require $argv[1];$v=new CadastroHttpVisitante($argv[2],(int)$argv[3],"203.0.113.7");$v->cookies=json_decode($argv[4],true);'
            . 'echo $v->ajax("admin-environment/","salvar",json_decode($argv[5],true),$argv[6])->html;';
        $porta = (new ReflectionProperty($this->app, 'porta'))->getValue($this->app);
        $processo = proc_open([PHP_BINARY, '-r', $php, dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php', $this->app->host, (string)$porta, json_encode($this->admin->cookies),
            json_encode(AmbienteFormulario::salvar(['site_name' => 'Da aba velha'], $versoes)), $this->csrf], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos);
        usleep(2500000);
        self::assertTrue(proc_get_status($processo)['running'], 'esperando a trava');
        file_put_contents($this->arquivo(), str_replace('SITE_NAME="Antes"', 'SITE_NAME="De outra pessoa"', $this->bytes()));
        $depois = $this->bytes();
        // O processo filho herda o descritor: no Linux, so fechar aqui nao solta a trava.
        flock($trava, LOCK_UN);
        fclose($trava);
        $resposta = json_decode((string)stream_get_contents($canos[1]), true);
        proc_close($processo);
        self::assertSame('FORMULARIO_OBSOLETO', $resposta['code'] ?? null, json_encode($resposta));
        self::assertSame($depois, $this->bytes());
    }

    // ===== apoio

    private function iniciar(array $env = [], ?int $perfil = null, string $fila = ''): void
    {
        $this->app = CadastroHttpIsolado::iniciar($env + ['APP_ENV' => 'development', 'SITE_NAME' => 'Antes', 'MAIL_REDIRECT_TO' => 'qa@exemplo.invalid',
            'EMAIL_HOST' => 'smtp.salvo.invalid', 'EMAIL_FROM_NAME' => 'Antes'], static function (PDO $banco, string $workspace) use ($perfil, $fila): void {
            $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
            foreach (['admin-environment', 'admin-comunicacao'] as $modulo) CadastroHttpIsolado::recursosPendentes($banco, $modulo);
            if ($perfil !== null) {
                $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES ($perfil, 'Editores', 'editores', 'pt-br', 'A')");
                $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores', 'admin-environment'), ('editores', 'dashboard'), ('editores', 'admin-comunicacao')");
                $banco->exec("UPDATE usuarios SET id_usuarios_perfis = $perfil WHERE usuario = 'admin'");
            }
            file_put_contents($workspace . '/preludio.php', self::PRELUDIO . ($fila === '' ? '' : "\n\$_GESTOR['comunicacao-fila-db'] = [$fila] + \$_GESTOR['comunicacao-fila-db'];\n"));
        });
        $this->admin = $this->app->visitante('203.0.113.7');
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $formulario);
        $painel = $this->admin->get(self::ROTA);
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
        // Site, usuário, e-mail, linguagem e, desde a REQ-430, temas.
        self::assertCount(5, $this->versoes());
    }

    private function versoes(): array
    {
        return AmbienteFormulario::versoes($this->admin->get(self::ROTA)->html);
    }

    private function pedir(array $campos, ?array $versoes = null, string $rota = self::ROTA): CadastroHttpResposta
    {
        $versoes ??= $this->versoes();

        return AmbienteFormulario::confirmando($campos, fn($campos) => $this->admin->ajax($rota, 'salvar', AmbienteFormulario::salvar($campos, $versoes), $this->csrf));
    }

    private function salvar(array $campos, ?array $versoes = null): array
    {
        return $this->pedir($campos, $versoes)->json();
    }

    private function recusado(string $code, int $http, array $campos, ?array $versoes = null): array
    {
        $antes = $this->bytes();
        $resposta = $this->pedir($campos, $versoes);
        self::assertSame([$http, 'error', $code], [$resposta->status, $resposta->json()['status'], $resposta->json()['code'] ?? null], $resposta->html);
        self::assertNotSame('', $resposta->json()['message']);
        self::assertSame($antes, $this->bytes(), '.env byte a byte igual');

        return $resposta->json();
    }

    private function versaoComunicacao(): string
    {
        return preg_match('/"versao":"([0-9a-f]{64})"/', html_entity_decode($this->admin->get('admin-comunicacao/')->html, ENT_QUOTES), $m) ? $m[1] : '';
    }

    private function comunicacao(array $campos): array
    {
        return $this->admin->ajax('admin-comunicacao/', 'salvar', $campos + self::FILA + ['versao' => $this->versaoComunicacao()], $this->csrf)->json();
    }

    private function mensagem(string $payload, string $original = 'NULL'): void
    {
        $this->escrita()->prepare("INSERT INTO comunicacao_mensagens (canal, status, destinatario, destinatario_original, assunto, payload_json, data_criacao, data_modificacao)
            VALUES ('email', 'pendente', 'real@pessoa.invalid', $original, 'x', ?, '2026-12-22 10:00:00', '2026-12-22 10:00:00')")->execute([$payload]);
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

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }
}

<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/2fa.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';

/**
 * REQ-411 / BATCH-421 — no login web, o código de e-mail prova só a primeira etapa.
 *
 * Por HTTP no roteador real. O envio de e-mail está desligado na instalação de teste: o código é lido do banco.
 */
final class LoginCodigoEmailSegundoFatorReq411Test extends TestCase
{
    private const SENHA = 'OperadorReq411!';
    private const SEGREDO = 'JBSWY3DPEHPK3PXP';
    private const IP = '203.0.113.7';

    private ?CadastroHttpIsolado $app = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar(['AUTH_METHOD_EMAIL_ACTIVE' => 'true'], static function (PDO $banco): void {
            CadastroHttpIsolado::recursosPendentes($banco, 'perfil-usuario');
            // A página pode ainda não estar compilada em `db/data`: vale a de `resources/`.
            $banco->prepare("UPDATE paginas SET html=? WHERE id='signin-2fa' AND language='pt-br'")
                ->execute([file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/resources/pt-br/pages/signin-2fa/signin-2fa.html')]);
            $banco->prepare("UPDATE usuarios SET senha=? WHERE usuario='admin'")->execute([password_hash(self::SENHA, PASSWORD_BCRYPT, ['cost' => 4])]);
            $modelo = $banco->query("SELECT * FROM usuarios WHERE usuario='admin'")->fetch(PDO::FETCH_ASSOC);
            foreach (['ana', 'bia'] as $n => $nome) {
                $pessoa = ['id_usuarios' => 101 + $n, 'id' => $nome, 'usuario' => $nome, 'email' => "$nome@example.invalid"] + $modelo;
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
            }
        });
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    // ===== Exigência da conta

    public function testContaComAplicativoSoEntraDepoisDoAplicativo(): void
    {
        $this->exigir('ana', 'app');
        $ana = $this->pedirCodigo('ana');
        $primeira = $ana->get('signin-2fa/');
        self::assertStringNotContainsString('Ou use um código de recuperação', $primeira->html, 'a primeira etapa não oferece recuperação');

        $this->continua($this->responder($ana, $this->codigo('ana')));
        $this->semSessao($ana);

        $segunda = $ana->get('signin-2fa/')->html;
        self::assertStringContainsString('Código de e-mail confirmado', $segunda);
        self::assertStringContainsString('aplicativo autenticador', $segunda);
        self::assertStringNotContainsString('enviar-email', $segunda, 'e-mail não é a segunda prova');
        self::assertStringNotContainsString(self::SEGREDO, $segunda);
        self::assertMatchesRegularExpression('/name="codigo"[^>]*maxlength="9"/s', $segunda, 'cabe um código de recuperação');

        $this->continua($this->responder($ana, self::errado()));
        $this->semSessao($ana);
        $this->entrou($ana, $this->responder($ana, self::totp()), 'email_code+2fa');
    }

    public function testCodigoDeRecuperacaoValeSoNaSegundaEtapaEUmaVez(): void
    {
        $this->exigir('ana', 'app');
        $this->sql("UPDATE usuarios SET two_factor_recovery_codes='" . json_encode([usuario_recovery_code_hash('ABCD-2345')]) . "' WHERE usuario='ana'");
        $ana = $this->pedirCodigo('ana');
        $this->continua($this->responder($ana, 'ABCD-2345'));
        $this->semSessao($ana);
        self::assertStringNotContainsString('Código de e-mail confirmado', $ana->get('signin-2fa/')->html, 'não substitui o e-mail');

        $this->responder($ana, $this->codigo('ana'));
        $this->entrou($ana, $this->responder($ana, 'ABCD-2345'), 'email_code+2fa');

        $outra = $this->pedirCodigo('ana');
        $this->responder($outra, $this->codigo('ana'));
        $this->continua($this->responder($outra, 'ABCD-2345'));
        $this->semSessao($outra);
    }

    /** O fator da conta já é o e-mail: um segundo código para a mesma caixa não acrescentaria prova. */
    public function testContaComFatorPorEmailConcluiComUmCodigo(): void
    {
        $this->exigir('ana', 'email');
        $ana = $this->pedirCodigo('ana');
        $codigo = $this->codigo('ana');
        $this->entrou($ana, $this->responder($ana, $codigo), 'email_code');
        self::assertSame('', $this->codigo('ana'), 'não envia outro código');

        // Recuperação já existente: quem perdeu a caixa de correio continua podendo usar o código guardado.
        $this->sql("UPDATE usuarios SET two_factor_recovery_codes='" . json_encode([usuario_recovery_code_hash('ABCD-2345')]) . "' WHERE usuario='ana'");
        $outra = $this->pedirCodigo('ana');
        $this->entrou($outra, $this->responder($outra, 'ABCD-2345'), 'email_code');
    }

    public function testSemExigenciaNadaMuda(): void
    {
        $ana = $this->pedirCodigo('ana', ['permanecer-logado' => '1']);
        $this->semSessao($ana);
        $this->entrou($ana, $this->responder($ana, $this->codigo('ana')), 'email_code');
        self::assertStringEndsWith('/dashboard/', $this->ultimo);
    }

    // ===== Exigência da instalação

    public function testInstalacaoExigeConfigurarOAplicativo(): void
    {
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        $ana = $this->pedirCodigo('ana');
        $this->continua($this->responder($ana, $this->codigo('ana')));
        $this->semSessao($ana);

        $tela = $ana->get('signin-2fa/')->html;
        self::assertStringContainsString('data-otpauth="otpauth:', $tela);
        self::assertStringNotContainsString('<option value="email">', $tela);

        // Forçar o método por e-mail, inclusive pedindo outro código, não conclui.
        $ana->get('signin-2fa/?enviar-email=sim');
        self::assertSame('', $this->codigo('ana'), 'nenhum código novo');
        $this->sql("UPDATE usuarios SET two_factor_email_code='123456', two_factor_email_expire='2099-01-01 00:00:00' WHERE usuario='ana'");
        $this->continua($this->responder($ana, '123456', ['metodo' => 'email']));
        $this->semSessao($ana);
        self::assertSame(0, (int)$this->conta('ana')['two_factor_enabled']);

        $segredo = self::segredoDaTela($ana->get('signin-2fa/')->html);
        self::assertSame('', (string)$this->conta('ana')['two_factor_secret'], 'só vai para a conta com o código certo');
        $this->entrou($ana, $this->responder($ana, self::totp($segredo), ['metodo' => 'app']), 'email_code+2fa');
        self::assertSame(['1', 'app'], [(string)$this->conta('ana')['two_factor_enabled'], $this->conta('ana')['two_factor_type']]);
    }

    public function testInstalacaoQueSoAceitaEmailConcluiSemMatricular(): void
    {
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true', 'AUTH_2FA_METHOD_APP' => 'false']);
        $ana = $this->pedirCodigo('ana');
        $this->entrou($ana, $this->responder($ana, $this->codigo('ana')), 'email_code');
        self::assertSame(0, (int)$this->conta('ana')['two_factor_enabled']);
    }

    public function testInstalacaoSemMetodoPorEmailRecusaMatriculaPorEmailNaSenha(): void
    {
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true', 'AUTH_2FA_METHOD_EMAIL' => 'false']);
        $ana = $this->senha('ana');
        $this->continua($this->ultima);
        $this->sql("UPDATE usuarios SET two_factor_email_code='123456', two_factor_email_expire='2099-01-01 00:00:00' WHERE usuario='ana'");
        $this->continua($this->responder($ana, '123456', ['metodo' => 'email']));
        $this->semSessao($ana);
    }

    // ===== Vencido, repetido, limite, cancelamento e troca de conta

    public function testCodigoVencidoOuJaUsadoNaoAvanca(): void
    {
        $this->exigir('ana', 'app');
        $ana = $this->pedirCodigo('ana');
        $codigo = $this->codigo('ana');
        $this->sql("UPDATE usuarios SET two_factor_email_expire='2020-01-01 00:00:00' WHERE usuario='ana'");
        $this->continua($this->responder($ana, $codigo));
        self::assertStringNotContainsString('Código de e-mail confirmado', $ana->get('signin-2fa/')->html);

        $ana->get('signin-2fa/?enviar-email=sim');
        $codigo = $this->codigo('ana');
        $this->continua($this->responder($ana, $codigo));
        self::assertStringContainsString('Código de e-mail confirmado', $ana->get('signin-2fa/')->html);
        $this->continua($this->responder($ana, $codigo));
        $this->semSessao($ana);

        $outra = $this->pedirCodigo('ana', [], '203.0.113.8');
        $this->continua($this->responder($outra, $codigo === $this->codigo('ana') ? '000000' : $codigo));
        self::assertStringNotContainsString('Código de e-mail confirmado', $outra->get('signin-2fa/')->html);
    }

    public function testTentativasSaoLimitadasNasDuasEtapas(): void
    {
        $this->app->env(['AUTH_2FA_MAX_ATTEMPTS' => '3']);
        $this->exigir('ana', 'app');
        $ana = $this->pedirCodigo('ana');
        $this->continua($this->responder($ana, 'zero'));
        $this->continua($this->responder($ana, $this->codigo('ana')));
        $this->continua($this->responder($ana, self::errado()));
        self::assertStringEndsWith('/signin/', $this->responder($ana, self::errado())->local, 'o total do login é um só');
        self::assertStringEndsWith('/signin/', $ana->get('signin-2fa/')->local);
        $this->semSessao($ana);
    }

    /** Pedir o código não prova nada: só o código certo libera o IP, e o errado conta como senha errada. */
    public function testFalhasDoPrimeiroCodigoContamNoLimitePorIp(): void
    {
        $falhas = fn() => (int)($this->app->consultar("SELECT quantidade FROM acessos WHERE tipo='login' AND ip=?", [self::IP])[0]['quantidade'] ?? 0);
        $ana = $this->pedirCodigo('ana');
        $this->responder($ana, 'zero');
        self::assertSame(1, $falhas());
        $ana = $this->pedirCodigo('ana');
        self::assertSame(1, $falhas(), 'novo pedido não zera');
        $this->responder($ana, $this->codigo('ana'));
        self::assertSame(0, $falhas());
    }

    public function testCancelarEncerraODesafioEPermiteRecomecar(): void
    {
        $this->exigir('ana', 'app');
        $ana = $this->pedirCodigo('ana');
        $this->responder($ana, $this->codigo('ana'));
        self::assertSame(1, preg_match('~href="[^"]*?(sign[^"]*)"[^>]*>\s*Cancelar~', $ana->get('signin-2fa/')->html, $m));
        self::assertStringEndsWith('/signin/', $ana->get(html_entity_decode($m[1]))->local);
        self::assertStringEndsWith('/signin/', $ana->get('signin-2fa/')->local, 'nada pendente');
        self::assertStringEndsWith('/signin/', $this->app->visitante(self::IP)->get('signin-2fa/')->local);

        $ana->post('signin/', ['usuario' => 'ana', 'login_method' => 'email'] + $ana->get('signin/')->campos('_gestor-form-logar'));
        $this->responder($ana, $this->codigo('ana'));
        $this->entrou($ana, $this->responder($ana, self::totp()), 'email_code+2fa');
        self::assertStringEndsWith('/dashboard/', $this->ultimo, 'cancelar não vira destino do próximo login');
    }

    public function testTrocarDeContaNoMeioRecomecaDaPrimeiraEtapa(): void
    {
        $this->exigir('ana', 'app');
        $this->exigir('bia', 'app', 'KRSXG5CTMVRXEZLU');
        $pessoa = $this->pedirCodigo('ana');
        $this->responder($pessoa, $this->codigo('ana'));
        $pessoa->post('signin/', ['usuario' => 'bia', 'login_method' => 'email'] + $pessoa->get('signin/')->campos('_gestor-form-logar'));

        foreach ([self::totp(), self::totp('KRSXG5CTMVRXEZLU')] as $codigo) {
            $this->continua($this->responder($pessoa, $codigo));
            $this->semSessao($pessoa);
        }
        $this->responder($pessoa, $this->codigo('bia'));
        $this->continua($this->responder($pessoa, self::totp()));
        $this->entrou($pessoa, $this->responder($pessoa, self::totp('KRSXG5CTMVRXEZLU')), 'email_code+2fa', 'bia');
    }

    /** O fator ligado em outra janela durante a configuração vale na hora e o segredo ativo não aparece. */
    public function testFatorLigadoDuranteAConfiguracaoPassaASerExigido(): void
    {
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        $ana = $this->pedirCodigo('ana');
        $this->responder($ana, $this->codigo('ana'));
        $this->exigir('ana', 'app');
        self::assertStringNotContainsString(self::SEGREDO, $ana->get('signin-2fa/')->html);
        $this->entrou($ana, $this->responder($ana, self::totp()), 'email_code+2fa');
    }

    // ===== Segredo por desafio (revisão independente)

    /** Quem só provou o e-mail vê um segredo; ele não pode ser o que o titular cadastra depois. */
    public function testSegredoVistoEAbandonadoNaoServeDepois(): void
    {
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        // Sobra de uma configuração antiga, de quando o segredo ia para a conta antes do código.
        $this->sql("UPDATE usuarios SET two_factor_secret='" . self::SEGREDO . "' WHERE usuario='ana'");
        $intruso = $this->pedirCodigo('ana', [], '198.51.100.9');
        $this->responder($intruso, $this->codigo('ana'));
        $visto = self::segredoDaTela($intruso->get('signin-2fa/')->html);
        self::assertNotSame(self::SEGREDO, $visto);
        self::assertSame($visto, self::segredoDaTela($intruso->get('signin-2fa/')->html), 'recarregar mantém o mesmo');
        $intruso->get('signin-2fa/?cancelar=sim');

        $ana = $this->senha('ana');
        $dela = self::segredoDaTela($ana->get('signin-2fa/')->html);
        self::assertNotContains($dela, [$visto, self::SEGREDO]);
        $this->continua($this->responder($ana, self::totp($visto), ['metodo' => 'app']));
        $this->continua($this->responder($ana, self::totp(), ['metodo' => 'app']));
        $this->entrou($ana, $this->responder($ana, self::totp($dela), ['metodo' => 'app']), 'password+2fa');
        self::assertSame($dela, $this->conta('ana')['two_factor_secret']);

        $intruso = $this->pedirCodigo('ana', [], '198.51.100.9');
        $this->responder($intruso, $this->codigo('ana'));
        $this->continua($this->responder($intruso, self::totp($visto)));
        $this->semSessao($intruso);
    }

    public function testPerfilConfiguraComSegredoDaPropriaSessao(): void
    {
        $this->sql("UPDATE usuarios SET two_factor_secret='" . self::SEGREDO . "' WHERE usuario='ana'");
        $ana = $this->senha('ana');
        $tela = $ana->get('perfil-usuario/?configurar-seguranca=sim');
        $segredo = self::segredoDaTela($tela->html);
        self::assertNotSame(self::SEGREDO, $segredo);
        self::assertSame($segredo, self::segredoDaTela($ana->get('perfil-usuario/?configurar-seguranca=sim')->html));
        self::assertNotSame($segredo, self::segredoDaTela($this->senha('ana')->get('perfil-usuario/?configurar-seguranca=sim')->html), 'outra sessão, outro segredo');
        $ativar = fn(string $codigo, string $metodo = 'app') => $ana->ajax('perfil-usuario/', 'seguranca-2fa-ativar', ['metodo' => $metodo, 'codigo' => $codigo, 'reautenticacao_senha' => self::SENHA], $tela->csrf())->json();
        self::assertSame('error', $ativar(self::totp())['status'], 'o segredo antigo da conta não vale');
        self::assertSame(self::SEGREDO, $this->conta('ana')['two_factor_secret'], 'nada gravado antes do código certo');
        $ativado = $ativar(self::totp($segredo));
        self::assertSame(['success', 10], [$ativado['status'], count($ativado['recovery_codes'])]);
        $conta = $this->conta('ana');
        self::assertSame(['1', 'app', $segredo], [(string)$conta['two_factor_enabled'], $conta['two_factor_type'], $conta['two_factor_secret']]);

        // Com o fator ativo, trocar por outro exige desativar antes, com senha e código.
        $this->sql("UPDATE usuarios SET two_factor_email_code='123456', two_factor_email_expire='2099-01-01 00:00:00' WHERE usuario='ana'");
        self::assertSame('error', $ativar('123456', 'email')['status']);
        self::assertSame($conta['two_factor_recovery_codes'], $this->conta('ana')['two_factor_recovery_codes']);
        self::assertSame('app', $this->conta('ana')['two_factor_type']);
    }

    /** A sessão guarda o segredo com a conta dona: o de outra pessoa não é mostrado nem serve para ativar. */
    public function testPerfilNaoUsaSegredoDeOutraContaNaMesmaSessao(): void
    {
        $ana = $this->senha('ana');
        $tela = $ana->get('perfil-usuario/?configurar-seguranca=sim');
        $alheio = self::segredoDaTela($tela->html);
        $this->sql("UPDATE sessoes_variaveis SET valor=json_set(valor, '$.user', 102) WHERE variavel='perfil_2fa_configuracao'");
        $ativar = fn(string $segredo) => $ana->ajax('perfil-usuario/', 'seguranca-2fa-ativar', ['metodo' => 'app', 'codigo' => self::totp($segredo), 'reautenticacao_senha' => self::SENHA], $tela->csrf())->json()['status'];
        self::assertSame('error', $ativar($alheio));
        self::assertSame(0, (int)$this->conta('ana')['two_factor_enabled']);
        $dela = self::segredoDaTela($ana->get('perfil-usuario/?configurar-seguranca=sim')->html);
        self::assertNotSame($alheio, $dela);
        self::assertSame('error', $ativar($alheio));
        self::assertSame('success', $ativar($dela));
    }

    /** Aplicativo desligado no meio da configuração: o código certo do segredo mostrado não matricula. */
    public function testAplicativoDesligadoNoMeioNaoMatricula(): void
    {
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        $ana = $this->senha('ana');
        $segredo = self::segredoDaTela($ana->get('signin-2fa/')->html);
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true', 'AUTH_2FA_METHOD_APP' => 'false']);
        $this->continua($this->responder($ana, self::totp($segredo), ['metodo' => 'app']));
        $this->semSessao($ana);
        self::assertSame([0, ''], [(int)$this->conta('ana')['two_factor_enabled'], (string)$this->conta('ana')['two_factor_secret']]);
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true', 'AUTH_2FA_METHOD_APP' => 'true']);
        $this->entrou($ana, $this->responder($ana, self::totp($segredo), ['metodo' => 'app']), 'password+2fa');
    }

    /** Desafio aberto na versão publicada, que usava variáveis separadas: volta ao login, sem erro. */
    public function testDesafioDaVersaoPublicadaRecomecaPeloLogin(): void
    {
        $ana = $this->pedirCodigo('ana');
        $this->sql("UPDATE sessoes_variaveis SET variavel='pending_2fa_user', valor='101' WHERE variavel='pending_2fa'");
        self::assertStringEndsWith('/signin/', $ana->get('signin-2fa/')->local);
        $this->semSessao($ana);
        $ana = $this->pedirCodigo('ana', [], self::IP, $ana);
        $this->entrou($ana, $this->responder($ana, $this->codigo('ana')), 'email_code');
        self::assertStringNotContainsString('PHP Warning', $this->app->log('servidor'));
    }

    /** Desafio gravado por este lote antes da revisão: sem hora e sem segredo. Recebe os dois e pede um código novo. */
    public function testDesafioAbertoAntesDaAtualizacaoContinua(): void
    {
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        $ana = $this->senha('ana');
        $this->sql("UPDATE sessoes_variaveis SET valor=json_remove(valor, '$.em', '$.segredo') WHERE variavel='pending_2fa'");
        $this->continua($this->responder($ana, self::totp(), ['metodo' => 'app']));
        $segredo = self::segredoDaTela($ana->get('signin-2fa/')->html);
        $this->entrou($ana, $this->responder($ana, self::totp($segredo), ['metodo' => 'app']), 'password+2fa');
        self::assertStringNotContainsString('PHP Warning', $this->app->log('servidor'));
    }

    public function testPrimeiraEtapaProvadaVenceENaoSobraLinhaDuplicada(): void
    {
        $this->exigir('ana', 'app');
        $envelhecer = fn(int $segundos) => $this->sql("UPDATE sessoes_variaveis SET valor=json_set(valor, '$.em', " . (time() - $segundos) . ") WHERE variavel='pending_2fa'");
        $ana = $this->pedirCodigo('ana');
        $envelhecer(5000);
        $this->continua($this->responder($ana, $this->codigo('ana')));
        $envelhecer(800);
        $tela = $ana->get('signin-2fa/');
        self::assertStringContainsString('Código de e-mail confirmado', $tela->html);
        $envelhecer(901);
        $envio = ['codigo' => self::totp(), '_gestor-2fa' => '1'] + $tela->campos('_gestor-form-2fa');
        self::assertStringEndsWith('/signin/', $ana->post('signin-2fa/', $envio)->local, 'nem o aplicativo certo conclui');
        $this->semSessao($ana);
        self::assertSame([], $this->app->consultar("SELECT valor FROM sessoes_variaveis WHERE variavel='pending_2fa'"));

        // Dois pedidos simultâneos podem gravar duas linhas: concluir apaga as duas.
        $ana = $this->senha('ana');
        $this->sql("INSERT INTO sessoes_variaveis (id_sessoes, variavel, valor) SELECT id_sessoes, variavel, valor FROM sessoes_variaveis WHERE variavel='pending_2fa'");
        $this->entrou($ana, $this->responder($ana, self::totp()), 'password+2fa');
        self::assertSame([], $this->app->consultar("SELECT valor FROM sessoes_variaveis WHERE variavel='pending_2fa'"));
    }

    // ===== Destino, persistência e regressão da senha

    public function testDestinoPedidoEhMantidoESoInterno(): void
    {
        $this->exigir('ana', 'app');
        $ana = $this->app->visitante(self::IP);
        self::assertStringContainsString('signin', $ana->get('admin-environment/')->local);
        $this->pedirCodigo('ana', [], self::IP, $ana);
        $this->responder($ana, $this->codigo('ana'));
        $this->entrou($ana, $this->responder($ana, self::totp()), 'email_code+2fa');
        self::assertMatchesRegularExpression('~^(https://' . preg_quote($this->app->host, '~') . ')?/([a-z-]+/)?admin-environment/$~', $this->ultimo);
    }

    public function testSenhaComSegundoFatorSegueIgualEPersisteSoNoFim(): void
    {
        $this->exigir('ana', 'app');
        foreach ([[], ['permanecer-logado' => '1']] as $vez => $extras) {
            $ana = $this->senha('ana', $extras);
            $this->continua($this->ultima);
            $this->semSessao($ana);
            self::assertStringNotContainsString('Código de e-mail confirmado', $ana->get('signin-2fa/')->html);
            $resposta = $this->responder($ana, self::totp(self::SEGREDO, $vez)); // REQ-377: o mesmo código não vale duas vezes.
            $this->entrou($ana, $resposta, 'password+2fa');
            self::assertSame($extras !== [], $this->persistente($resposta));
        }
        $this->sql("UPDATE usuarios SET two_factor_enabled=0 WHERE usuario='ana'");
        $this->entrou($this->senha('ana'), $this->ultima, 'password');
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        $ana = $this->senha('ana');
        self::assertStringContainsString('<option value="email">', $ana->get('signin-2fa/')->html, 'na senha, o e-mail segue como opção');
        $ana->get('signin-2fa/?enviar-email=sim');
        $this->entrou($ana, $this->responder($ana, $this->codigo('ana'), ['metodo' => 'email']), 'password+2fa');
    }

    // ===== Apoio

    private string $ultimo = '';
    private ?CadastroHttpResposta $ultima = null;

    private function pedirCodigo(string $usuario, array $extras = [], string $ip = self::IP, ?CadastroHttpVisitante $visitante = null): CadastroHttpVisitante
    {
        $visitante ??= $this->app->visitante($ip);
        $resposta = $visitante->post('signin/', ['usuario' => $usuario, 'login_method' => 'email'] + $extras + $visitante->get('signin/')->campos('_gestor-form-logar'));
        self::assertStringEndsWith('/signin-2fa/', $resposta->local, $this->app->log('servidor'));

        return $visitante;
    }

    private function senha(string $usuario, array $extras = []): CadastroHttpVisitante
    {
        $visitante = $this->app->visitante(self::IP);
        $this->ultima = $visitante->post('signin/', ['usuario' => $usuario, 'senha' => self::SENHA] + $extras + $visitante->get('signin/')->campos('_gestor-form-logar'));

        return $visitante;
    }

    private function responder(CadastroHttpVisitante $visitante, string $codigo, array $extras = []): CadastroHttpResposta
    {
        return $visitante->post('signin-2fa/', ['codigo' => $codigo, '_gestor-2fa' => '1'] + $extras + $visitante->get('signin-2fa/')->campos('_gestor-form-2fa'));
    }

    private function continua(CadastroHttpResposta $resposta): void
    {
        self::assertStringEndsWith('/signin-2fa/', $resposta->local, substr($resposta->html, 0, 500) . $this->app->log('servidor'));
    }

    /** Nenhum token no banco para este navegador e o painel recusa. A cópia preserva o desafio e o destino. */
    private function semSessao(CadastroHttpVisitante $visitante): void
    {
        self::assertSame([], $this->tokensNovos());
        $outro = $this->app->visitante(self::IP);
        $outro->cookies = array_diff_key($visitante->cookies, ['c2f' => 1]);
        self::assertStringContainsString('signin', $outro->get('admin-environment/')->local);
        $this->sql("DELETE FROM sessoes_variaveis WHERE variavel='redirecionar-local'");
    }

    private function entrou(CadastroHttpVisitante $visitante, CadastroHttpResposta $resposta, string $metodo, string $usuario = 'ana'): void
    {
        // REQ-377: a matrícula mostra os códigos de recuperação antes de seguir.
        $this->ultimo = str_contains($resposta->html, 'data-2fa-codigos') ? $visitante->get('signin-2fa/')->local : $resposta->local;
        self::assertStringNotContainsString('signin', $this->ultimo, $this->app->log('servidor'));
        $novos = $this->tokensNovos();
        self::assertCount(1, $novos);
        self::assertSame([$usuario === 'ana' ? 101 : 102, $metodo], [(int)$novos[0]['id_usuarios'], $novos[0]['metodo_login']]);
        self::assertSame(200, $visitante->get('dashboard/')->status);
        self::assertStringEndsWith('/signin/', $visitante->get('signin-2fa/')->local, 'nada pendente depois de entrar');
        if (!str_ends_with($metodo, 'password') && !str_starts_with($metodo, 'password')) self::assertFalse($this->persistente($resposta), 'código por e-mail abre sessão do navegador');
        $this->vistos = array_merge($this->vistos, array_column($novos, 'id_usuarios_tokens'));
    }

    private array $vistos = [];

    private function tokensNovos(): array
    {
        return array_values(array_filter($this->app->consultar('SELECT id_usuarios_tokens, id_usuarios, metodo_login FROM usuarios_tokens'),
            fn($t) => !in_array($t['id_usuarios_tokens'], $this->vistos, true)));
    }

    /** Cookie de autenticação com validade: é o que "permanecer conectado" muda. */
    private function persistente(CadastroHttpResposta $resposta): bool
    {
        $sessao = false;
        foreach ($resposta->cabecalhos as $linha) {
            if (preg_match('~^Set-Cookie: ([^=]+)=[^;]{100,};(.*)$~i', $linha, $m)) $sessao = $m[2];
        }
        self::assertNotFalse($sessao, 'cookie de autenticação ausente: ' . implode("\n", $resposta->cabecalhos));

        return stripos($sessao, 'expires=') !== false;
    }

    private function conta(string $usuario): array
    {
        return $this->app->consultar('SELECT * FROM usuarios WHERE usuario=?', [$usuario])[0];
    }

    private function codigo(string $usuario): string
    {
        return (string)$this->conta($usuario)['two_factor_email_code'];
    }

    private function exigir(string $usuario, string $tipo, string $segredo = self::SEGREDO): void
    {
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='$tipo', two_factor_secret='$segredo' WHERE usuario='$usuario'");
    }

    private function sql(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }

    private static function segredoDaTela(string $html): string
    {
        self::assertSame(1, preg_match('/secret=([A-Z2-7]{16,})/', $html, $m), 'sem QR Code');

        return $m[1];
    }

    private static function totp(string $segredo = self::SEGREDO, int $mais = 0): string
    {
        return two_factor_hotp($segredo, (int)floor(time() / 30) + $mais);
    }

    private static function errado(): string
    {
        $validos = array_map(static fn($i) => two_factor_hotp(self::SEGREDO, (int)floor(time() / 30) + $i), range(-3, 3));
        for ($n = 0; ; $n++) if (!in_array($codigo = str_pad((string)$n, 6, '0', STR_PAD_LEFT), $validos, true)) return $codigo;
    }
}

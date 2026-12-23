<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/** REQ-412 / BATCH-422: configurações críticas do Ambiente por HTTP no roteador real. */
final class AmbienteCriticasReq412IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq412!';
    private const ROTA = 'admin-environment/';
    private const REAUTENTICAR = ['reautenticacao_senha' => self::SENHA];
    private const CRITICAS = [
        ['site_restricted_access' => 'true', 'site_restricted_profiles' => ''], ['auth_method_password_active' => 'false'], ['auth_method_email_active' => 'true'],
        ['auth_method_google_active' => 'true'], ['auth_method_meta_active' => 'true'], ['auth_2fa_required' => 'true'], ['auth_2fa_method_app' => 'false'],
        ['auth_2fa_method_email' => 'false'], ['signup_public_enabled' => 'true', 'signup_public_confirmado' => 'true'], ['email_active' => 'true'],
        ['email_from' => 'outro@exemplo.invalid'], ['email_reply_to' => 'outro@exemplo.invalid'], ['captcha_provider' => 'google-recaptcha'],
        ['turnstile_site_key' => 'chave-publica'], ['usuario_recaptcha_active' => 'true'], ['usuario_recaptcha_site' => 'x'], ['usuario_recaptcha_v2_active' => 'true'],
        ['usuario_recaptcha_v2_site' => 'x'], ['html_sanitize' => 'off'], ['html_sanitize_js' => 'off'],
    ];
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

    public function testSemAOperacaoSoAsCriticasSaoRecusadas(): void
    {
        $this->iniciar([], false);
        foreach (self::CRITICAS as $campos) {
            $recusa = $this->recusado('FORBIDDEN', 403, $campos + self::REAUTENTICAR);
            self::assertStringContainsString('não pode mudar', $recusa['message']);
            self::assertDoesNotMatchRegularExpression('/#[a-z]+#/', $recusa['message']);
        }
        self::assertStringContainsString('Provedor de CAPTCHA', $this->recusado('FORBIDDEN', 403, ['captcha_provider' => 'cloudflare-turnstile', 'site_name' => 'Junto'])['message']);
        // Seções comuns seguem livres, sem confirmação nem senha.
        self::assertSame('success', $this->pedir(['site_name' => 'Comum', 'email_from_name' => 'Nome', 'turnstile_mode' => 'invisible', 'language_auto_detect' => 'true'])->json()['status']);
    }

    public function testResumoConfirmacaoESenha(): void
    {
        $this->iniciar();
        foreach (self::CRITICAS as $campos) {
            if (isset($campos['auth_method_password_active']) || isset($campos['signup_public_enabled'])) continue;
            $recusa = $this->recusado('MUDANCA_CONFIRMAR', 409, $campos + self::REAUTENTICAR);
            self::assertDoesNotMatchRegularExpression('/#[a-z]+#/', $recusa['message'] . $recusa['cancelado']);
        }
        $mudanca = ['html_sanitize' => 'off', 'site_name' => 'Junto'];
        $pergunta = $this->recusado('MUDANCA_CONFIRMAR', 409, $mudanca);
        self::assertStringContainsString('auto → off', $pergunta['message']);
        self::assertStringContainsString('scripts', $pergunta['message']);
        self::assertStringContainsString('Nada foi salvo', $pergunta['cancelado']);
        // A confirmação vale só para a mudança mostrada.
        foreach (['', 'x', ['a']] as $falsa) $this->recusado('MUDANCA_CONFIRMAR', 409, $mudanca + ['mudanca_confirmacao' => $falsa]);
        $this->recusado('MUDANCA_CONFIRMAR', 409, ['html_sanitize' => 'on', 'mudanca_confirmacao' => $pergunta['confirmacao']]);
        $this->recusado('MUDANCA_CONFIRMAR', 409, $mudanca + ['html_sanitize_js' => 'off', 'mudanca_confirmacao' => $pergunta['confirmacao']]);

        $confirmada = $mudanca + ['mudanca_confirmacao' => $pergunta['confirmacao']];
        self::assertStringContainsString('Confirme sua senha', $this->recusado('REAUTH_REQUIRED', 403, $confirmada)['reason']);
        $this->recusado('REAUTH_INVALID', 403, $confirmada + ['reautenticacao_senha' => 'errada']);
        self::assertSame('success', $this->pedir($confirmada + self::REAUTENTICAR)->json()['status']);
        self::assertSame(['off', 'Junto'], [$this->env()['HTML_SANITIZE'], $this->env()['SITE_NAME']]);
        self::assertStringContainsString('ambiente-segredos mudou HTML_SANITIZE operador=', $this->app->log('ambiente-segredos'));
    }

    public function testReautenticacaoVencidaPedeASenhaDeNovo(): void
    {
        $this->iniciar();
        self::assertSame('success', $this->confirmar(['html_sanitize' => 'off'])['status']);
        // Ainda recente: não pede outra vez.
        self::assertSame('success', $this->confirmar(['html_sanitize' => 'on'], [])['status']);
        $this->escrita()->exec("UPDATE sessoes_variaveis SET valor = json_set(valor, '$.em', 1) WHERE variavel = 'usuario-autorizacao-provisoria'");
        $antes = $this->bytes();
        self::assertSame('REAUTH_REQUIRED', $this->confirmar(['html_sanitize' => 'auto'], [])['code']);
        self::assertSame($antes, $this->bytes());
    }

    public function testRestricaoQueDeixariaOsAdministradoresForaERecusada(): void
    {
        // Quem salva tem a operação, mas não é administrador: o perfil dele passaria, o dos administradores não.
        $this->iniciar([], true, 5);
        $recusa = $this->recusado('ENTRADA_RESTRITA', 409, ['site_restricted_access' => 'true', 'site_restricted_profiles' => '5'] + self::REAUTENTICAR);
        self::assertStringContainsString('administrador', $recusa['message']);
        self::assertSame('success', $this->confirmar(['site_restricted_access' => 'true', 'site_restricted_profiles' => '3,5'])['status']);
        $this->recusado('ENTRADA_RESTRITA', 409, ['site_restricted_access' => 'true', 'site_restricted_profiles' => '5'] + self::REAUTENTICAR);
        // Quem salva continua sem poder trancar a si mesmo.
        $antes = $this->bytes();
        self::assertStringContainsString('bloquearia você mesmo', $this->pedir(['site_restricted_access' => 'true', 'site_restricted_profiles' => '3'])->json()['message']);
        self::assertSame($antes, $this->bytes());
    }

    public function testNaoFicaSemMeioDeEntrada(): void
    {
        $this->iniciar();
        $semSenha = ['auth_method_password_active' => 'false'];
        self::assertStringContainsString('entrar', $this->recusado('ENTRADA_SEM_METODO', 409, $semSenha + self::REAUTENTICAR)['message']);
        // Código de e-mail com o envio desligado e provedor social ainda não testado não são meio de entrada.
        $this->recusado('ENTRADA_SEM_METODO', 409, $semSenha + ['auth_method_email_active' => 'true']);
        $this->recusado('ENTRADA_SEM_METODO', 409, $semSenha + ['auth_method_google_active' => 'true']);
        self::assertSame('success', $this->confirmar($semSenha + ['auth_method_email_active' => 'true', 'email_active' => 'true'])['status']);
        // Agora o e-mail é o único meio: desligá-lo por outra seção também é recusado.
        $this->recusado('ENTRADA_SEM_METODO', 409, ['email_active' => 'false']);
        $this->recusado('ENTRADA_SEM_METODO', 409, ['email_host' => '']);
        // O caminho de volta está sempre aberto.
        self::assertSame('success', $this->confirmar(['auth_method_password_active' => 'true'])['status']);
        self::assertSame('success', $this->confirmar(['email_active' => 'false'])['status']);
    }

    public function testExigenciaDeSegundoFatorSemMetodoERecusada(): void
    {
        $this->iniciar();
        $exigir = ['auth_2fa_required' => 'true', 'auth_2fa_method_app' => 'false'];
        $this->recusado('ENTRADA_SEM_METODO', 409, $exigir + ['auth_2fa_method_email' => 'false']);
        // Por e-mail, com o envio desligado, o código nunca chegaria.
        $this->recusado('ENTRADA_SEM_METODO', 409, $exigir);
        self::assertSame('success', $this->confirmar(['auth_2fa_required' => 'true'])['status']);
        $this->recusado('ENTRADA_SEM_METODO', 409, ['auth_2fa_method_app' => 'false']);

        // Administrador que já tem o aplicativo entra mesmo sem métodos oferecidos; quem usa e-mail depende do envio.
        $this->app->encerrar();
        $this->iniciar(['EMAIL_ACTIVE' => 'true']);
        $this->escrita()->exec("UPDATE usuarios SET two_factor_enabled = 1, two_factor_type = 'email' WHERE usuario = 'admin'");
        $this->recusado('ENTRADA_SEM_METODO', 409, ['email_active' => 'false']);
        $this->escrita()->exec("UPDATE usuarios SET two_factor_type = 'app' WHERE usuario = 'admin'");
        self::assertSame('success', $this->confirmar(['email_active' => 'false'])['status']);
    }

    /** Instalação que já estava sem saída: a guarda não atrapalha quem conserta por partes nem outra mudança. */
    public function testConfiguracaoJaQuebradaNaoTravaOConserto(): void
    {
        $this->iniciar();
        file_put_contents($this->arquivo(), "AUTH_METHOD_PASSWORD_ACTIVE=false\n", FILE_APPEND);
        self::assertSame('success', $this->confirmar(['auth_method_email_active' => 'true'])['status']);
        self::assertSame('success', $this->confirmar(['email_active' => 'true'])['status']);
        $this->recusado('ENTRADA_SEM_METODO', 409, ['email_active' => 'false']);
    }

    /** O projeto troca a decisão pelo filtro; resposta fora do formato recusa. */
    public function testFiltroDoProjetoSubstituiADecisaoEFalhaFechado(): void
    {
        $this->iniciar();
        $this->escrita()->exec("INSERT INTO hooks (namespace, evento, callback, tipo, prioridade, habilitado, status, projeto)
            VALUES ('admin-environment', 'entrada.decidir', 'c2f_req412_filtro', 'filter', 10, 1, 'A', 1)");
        $filtro = $this->app->workspace . '/preludio.php';
        $responder = static fn(string $php) => file_put_contents($filtro, "<?php\nfunction c2f_req412_filtro(\$decisao, \$contexto) { $php }\n");
        $responder("return 'sim';");
        self::assertStringContainsString('regra deste site', $this->recusado('ENTRADA_RECUSADA', 409, ['auth_method_email_active' => 'true'])['message']);
        $responder("return ['ok' => false, 'code' => 'outra'];");
        $this->recusado('ENTRADA_RECUSADA', 409, ['auth_method_email_active' => 'true']);
        // O filtro só não opina sobre o que não mexe na entrada.
        self::assertSame('success', $this->pedir(['site_name' => 'Outro'])->json()['status']);
        $responder("return ['ok' => \$contexto['mudam'] === ['AUTH_METHOD_PASSWORD_ACTIVE'], 'code' => 'OK'];");
        self::assertSame('success', $this->confirmar(['auth_method_password_active' => 'false'])['status']);
    }

    public function testAdministradoresIlegiveisRecusamSemEscrever(): void
    {
        $this->iniciar();
        $banco = $this->escrita();
        // Só a consulta dos administradores usa esta coluna; a operação e a senha continuam legíveis.
        $banco->exec('ALTER TABLE usuarios_perfis RENAME COLUMN id_usuarios_dono TO id_usuarios_dono_fora');
        $resposta = $this->pedir(['auth_method_email_active' => 'true']);
        self::assertSame([503, 'AUTORIDADE_INDISPONIVEL'], [$resposta->status, $resposta->json()['code'] ?? null], $resposta->html);
        self::assertArrayNotHasKey('AUTH_METHOD_EMAIL_ACTIVE', $this->env());
    }

    public function testResumoNaoMostraValorQueDependeDeSegredo(): void
    {
        $this->iniciar(['EMAIL_PASS' => 'SEG-SINT-critica']);
        file_put_contents($this->arquivo(), "TURNSTILE_SITE_KEY=\${EMAIL_PASS}\n", FILE_APPEND);
        $recusa = $this->recusado('MUDANCA_CONFIRMAR', 409, ['turnstile_site_key' => 'cliente-novo', 'email_pass' => 'SEG-SINT-novo']);
        self::assertStringContainsString('cliente-novo', $recusa['message']);
        self::assertStringContainsString('depende de outra variável', $recusa['message']);
        self::assertStringNotContainsString('SEG-SINT', json_encode($recusa));
    }

    /** A seção de E-mail não é a de Usuário: só a conferência com o arquivo travado vê as duas mudanças juntas. */
    public function testMudancaSimultaneaEmOutraSecaoNaoEliminaAEntrada(): void
    {
        $this->iniciar(['EMAIL_ACTIVE' => 'true', 'AUTH_METHOD_EMAIL_ACTIVE' => 'true', 'AUTH_METHOD_PASSWORD_ACTIVE' => 'true']);
        $semSenha = ['auth_method_password_active' => 'false'];
        $semSenha += ['mudanca_confirmacao' => $this->pedir($semSenha)->json()['confirmacao'] ?? ''] + self::REAUTENTICAR;
        [$resposta, $depois] = $this->comArquivoTravado(self::ROTA, AmbienteFormulario::salvar($semSenha, $this->versoes()), 'EMAIL_ACTIVE');
        self::assertSame('ENTRADA_SEM_METODO', $resposta['code'] ?? null, json_encode($resposta));
        self::assertSame($depois, $this->bytes());
    }

    // ===== Correções da revisão independente

    /** Sem a chave secreta, o Turnstile recusa todo login por senha e por código. */
    public function testTurnstileIncompletoNaoFechaAEntrada(): void
    {
        $this->iniciar();
        $this->recusado('ENTRADA_SEM_METODO', 409, ['captcha_provider' => 'cloudflare-turnstile'] + self::REAUTENTICAR);
        $this->recusado('ENTRADA_SEM_METODO', 409, ['captcha_provider' => 'cloudflare-turnstile', 'turnstile_site_key' => 'publica'] + self::REAUTENTICAR);
        $completo = ['captcha_provider' => 'cloudflare-turnstile', 'turnstile_site_key' => 'publica', 'turnstile_secret_key' => 'SEG-SINT-turnstile'];
        self::assertSame('success', $this->confirmar($completo)['status']);
        // Com ele em uso, nenhuma das duas chaves pode sair sozinha.
        $this->recusado('ENTRADA_SEM_METODO', 409, ['turnstile_site_key' => ''] + self::REAUTENTICAR);
        $this->recusado('ENTRADA_SEM_METODO', 409, ['segredos_limpar' => ['TURNSTILE_SECRET_KEY']] + self::REAUTENTICAR);
        self::assertSame('success', $this->confirmar(['captcha_provider' => 'none', 'segredos_limpar' => ['TURNSTILE_SECRET_KEY']])['status']);
    }

    /** O runtime aceita `1`, `on`, `yes` e `TRUE` como ligado: a proteção e a tela leem igual. */
    public function testRestricaoLigadaPorOutraGrafia(): void
    {
        foreach (['1', 'on', 'TRUE'] as $n => $ligado) {
            $this->iniciar(['SITE_RESTRICTED_ACCESS' => $ligado, 'SITE_RESTRICTED_PROFILES' => '3']);
            self::assertMatchesRegularExpression('/id="site_restricted_access"[^>]*\bchecked\b/', $this->admin->get(self::ROTA)->html, $ligado);
            $antes = $this->bytes();
            self::assertStringContainsString('bloquearia você mesmo', $this->pedir(['site_restricted_profiles' => '777'] + self::REAUTENTICAR)->json()['message'], $ligado);
            self::assertSame($antes, $this->bytes());
            $this->app->encerrar();
            if ($n) continue;
            $this->iniciar(['SITE_RESTRICTED_ACCESS' => $ligado, 'SITE_RESTRICTED_PROFILES' => '3,5'], true, 5);
            $this->recusado('ENTRADA_RESTRITA', 409, ['site_restricted_profiles' => '5'] + self::REAUTENTICAR);
            $this->app->encerrar();
        }
    }

    /** Sem `CAPTCHA_PROVIDER`, o reCAPTCHA ligado vale como Google: desligá-lo por ali também é mudança crítica. */
    public function testCaptchaLegadoValeOProvedorEfetivo(): void
    {
        $legado = ['CAPTCHA_PROVIDER' => null, 'USUARIO_RECAPTCHA_ACTIVE' => 'true', 'USUARIO_RECAPTCHA_SITE' => 'x', 'USUARIO_RECAPTCHA_SERVER' => 'y'];
        $this->iniciar($legado, false);
        $this->recusado('FORBIDDEN', 403, ['captcha_provider' => 'none'] + self::REAUTENTICAR);
        $this->app->encerrar();
        $this->iniciar($legado);
        self::assertMatchesRegularExpression('/id="captcha_provider"[^>]*data-current="google-recaptcha"/s', $this->admin->get(self::ROTA)->html);
        self::assertStringContainsString('google-recaptcha → none', $this->recusado('MUDANCA_CONFIRMAR', 409, ['captcha_provider' => 'none'])['message']);
    }

    public function testResumoMostraOQueEntraEOQueSaiDeListaLonga(): void
    {
        $dominios = array_map(static fn($i) => "dominio-conhecido-$i.com.br", range(1, 8));
        $this->iniciar(['SITE_PRIMARY_DOMAIN' => 'dominio-conhecido-3.com.br', 'SITE_PARKED_DOMAINS' => implode(',', $dominios)]);
        $novos = array_merge(array_slice($dominios, 1), ['intruso.com']);
        $mensagem = $this->recusado('MUDANCA_CONFIRMAR', 409, ['site_primary_domain' => 'dominio-conhecido-3.com.br', 'site_parked_domains' => implode(',', $novos)])['message'];
        self::assertStringContainsString('Outros domínios: inclui intruso.com; retira dominio-conhecido-1.com.br', $mensagem);
        self::assertStringNotContainsString('dominio-conhecido-2', $mensagem);
        // Valor longo que só muda no fim: os dois lados aparecem diferentes.
        $longo = str_repeat('a', 200);
        file_put_contents($this->arquivo(), "TURNSTILE_SITE_KEY={$longo}X\n", FILE_APPEND);
        $mensagem = $this->recusado('MUDANCA_CONFIRMAR', 409, ['turnstile_site_key' => $longo . 'Y'])['message'];
        self::assertMatchesRegularExpression('/a+X → …a+Y$/m', $mensagem);
    }

    /** O passe abre o site restrito sem login por 30 dias; trocar o SALT derruba o de todos. */
    public function testPasseDoSiteRestritoPedeOperacaoESenha(): void
    {
        $passe = fn(string $opcao, array $campos = []) => $this->admin->ajax(self::ROTA, $opcao, $campos, $this->csrf);
        $cookies = fn(CadastroHttpResposta $resposta) => (bool)preg_grep('/^Set-Cookie: _C2F_RESTRICTED_BYPASS/i', $resposta->cabecalhos);
        $this->iniciar(['SITE_RESTRICTED_BYPASS_SALT' => 'antigo'], false);
        $antes = $this->bytes();
        foreach (['navegador-autorizar', 'navegador-revogar-todos'] as $opcao) {
            $resposta = $passe($opcao, self::REAUTENTICAR);
            self::assertSame([403, 'FORBIDDEN', false], [$resposta->status, $resposta->json()['code'] ?? null, $cookies($resposta)], $opcao);
        }
        self::assertSame('success', $passe('navegador-revogar')->json()['status'], 'esquecer este navegador segue livre');
        self::assertSame($antes, $this->bytes());
        $this->app->encerrar();

        $this->iniciar(['SITE_RESTRICTED_BYPASS_SALT' => 'antigo']);
        $antes = $this->bytes();
        foreach (['navegador-autorizar', 'navegador-revogar-todos'] as $opcao) {
            $pedido = $passe($opcao);
            self::assertSame([403, 'REAUTH_REQUIRED', false], [$pedido->status, $pedido->json()['code'] ?? null, $cookies($pedido)], $opcao);
            self::assertStringContainsString('Confirme sua senha', $pedido->json()['reason']);
            self::assertSame('REAUTH_INVALID', $passe($opcao, ['reautenticacao_senha' => 'errada'])->json()['code']);
        }
        self::assertSame($antes, $this->bytes());
        $emitido = $passe('navegador-autorizar', self::REAUTENTICAR);
        self::assertSame(['success', true], [$emitido->json()['status'], $cookies($emitido)]);
        self::assertSame('success', $passe('navegador-revogar-todos')->json()['status'], 'senha recente');
        self::assertNotSame('antigo', $this->env()['SITE_RESTRICTED_BYPASS_SALT']);
        self::assertMatchesRegularExpression('/emitiu SITE_RESTRICTED_BYPASS operador=1.*trocou SITE_RESTRICTED_BYPASS_SALT operador=1/s', $this->app->log('ambiente-segredos'));
    }

    public function testConfirmacaoValeSoParaAPessoaEPorPoucoTempo(): void
    {
        $this->iniciar([], true, 5);
        $this->escrita()->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT 'administradores', 'admin-environment'
            WHERE NOT EXISTS (SELECT 1 FROM usuarios_perfis_modulos WHERE perfil = 'administradores' AND modulo = 'admin-environment')");
        $mudanca = ['html_sanitize' => 'off'];
        $minha = $this->recusado('MUDANCA_CONFIRMAR', 409, $mudanca)['confirmacao'];

        // A mesma mudança, confirmada por outra conta que também pode fazê-la.
        $eu = [$this->admin, $this->csrf];
        $this->logar('outro');
        $dela = $this->recusado('MUDANCA_CONFIRMAR', 409, $mudanca + ['mudanca_confirmacao' => $minha] + self::REAUTENTICAR)['confirmacao'];
        self::assertSame('REAUTH_REQUIRED', $this->recusado('REAUTH_REQUIRED', 403, $mudanca + ['mudanca_confirmacao' => $dela])['code']);

        // Vencida ou com o prazo mexido, mostra o resumo outra vez.
        [$this->admin, $this->csrf] = $eu;
        [$ate, $assinatura] = explode('.', $minha);
        self::assertEqualsWithDelta(time() + 600, (int)$ate, 60);
        foreach ([$ate + 60, time() - 1, time() + 9999999, ''] as $outro) {
            $this->recusado('MUDANCA_CONFIRMAR', 409, $mudanca + ['mudanca_confirmacao' => $outro . '.' . $assinatura] + self::REAUTENTICAR);
        }
        // Assinatura verdadeira: só o prazo decide. A primeira, válida, prova que a conta feita aqui é a do servidor.
        self::assertSame($minha, $this->assinar((int)$ate, ['HTML_SANITIZE' => ['auto', 'off']]));
        foreach ([time() - 1, time() + 3600] as $prazo) {
            $this->recusado('MUDANCA_CONFIRMAR', 409, $mudanca + ['mudanca_confirmacao' => $this->assinar($prazo, ['HTML_SANITIZE' => ['auto', 'off']])] + self::REAUTENTICAR);
        }
        self::assertSame('success', $this->pedir($mudanca + ['mudanca_confirmacao' => $minha] + self::REAUTENTICAR)->json()['status']);
    }

    public function testTextoComBytesInvalidosERecusado(): void
    {
        $this->iniciar();
        $this->recusado('FORMULARIO_INVALIDO', 422, ['turnstile_site_key' => "a\xff"] + self::REAUTENTICAR);
        $this->recusado('FORMULARIO_INVALIDO', 422, ['site_name' => "b\xfe"]);
    }

    /** Trocar o aplicativo pelo botão de teste também mostra o resumo antes da senha. */
    public function testTesteDoLoginSocialMostraOResumoAntesDeTrocarOAplicativo(): void
    {
        $this->iniciar(['OAUTH_GOOGLE_CLIENT_ID' => 'antigo.apps.invalid']);
        $testar = fn(array $campos = []) => $this->admin->ajax(self::ROTA, 'testar-oauth', $campos + ['provider' => 'google',
            'client_id' => 'novo.apps.invalid', 'client_secret' => 'SEG-SINT-google', 'versao' => $this->versoes()['usuario']], $this->csrf);
        $antes = $this->bytes();
        $pergunta = $testar(self::REAUTENTICAR);
        self::assertSame([409, 'MUDANCA_CONFIRMAR'], [$pergunta->status, $pergunta->json()['code'] ?? null], $pergunta->html);
        self::assertStringContainsString('antigo.apps.invalid → novo.apps.invalid', $pergunta->json()['message']);
        self::assertStringNotContainsString('SEG-SINT', $pergunta->html);
        $confirmado = $testar(['mudanca_confirmacao' => $pergunta->json()['confirmacao']]);
        self::assertSame([403, 'REAUTH_REQUIRED'], [$confirmado->status, $confirmado->json()['code'] ?? null]);
        self::assertSame($antes, $this->bytes());
    }

    /** Com o redirecionamento ligado, o código de acesso vai para a caixa de teste. */
    public function testRedirecionamentoNaoLevaOUnicoMeioDeEntrada(): void
    {
        $this->iniciar(['EMAIL_ACTIVE' => 'true', 'AUTH_METHOD_EMAIL_ACTIVE' => 'true']);
        self::assertSame('success', $this->confirmar(['auth_method_password_active' => 'false'])['status']);
        $ligar = ['mail_redirect_to' => 'teste@exemplo.invalid', 'mail_redirect_active' => 'true'];
        $this->recusado('ENTRADA_SEM_METODO', 409, $ligar + self::REAUTENTICAR);
        self::assertSame('success', $this->confirmar(['auth_method_password_active' => 'true'])['status']);
        self::assertNotSame('ENTRADA_SEM_METODO', $this->pedir($ligar)->json()['code'] ?? null);
    }

    /** A tela de Comunicação grava a mesma chave: mesma recusa, antes da confirmação e da senha. */
    public function testComunicacaoTemAMesmaProtecaoDeEntrada(): void
    {
        $this->iniciar(['EMAIL_ACTIVE' => 'true', 'AUTH_METHOD_EMAIL_ACTIVE' => 'true']);
        self::assertSame('success', $this->confirmar(['auth_method_password_active' => 'false'])['status']);
        $antes = $this->bytes();
        $recusa = $this->comunicacao(['mail_redirect_to' => 'teste@exemplo.invalid']);
        self::assertSame([409, 'Erro', 'ENTRADA_SEM_METODO'], [$recusa->status, $recusa->json()['status'], $recusa->json()['code'] ?? null], $recusa->html);
        self::assertStringContainsString('conseguiria entrar', $recusa->json()['message']);
        self::assertSame($antes, $this->bytes());
        // O que não mexe na entrada segue livre.
        self::assertSame('Ok', $this->comunicacao(['rate_limit' => '31'])->json()['status']);

        self::assertSame('success', $this->confirmar(['auth_method_password_active' => 'true'])['status']);
        self::assertSame('Ok', $this->comunicacaoConfirmada(['mail_redirect_to' => 'teste@exemplo.invalid'])['status']);
        self::assertSame('teste@exemplo.invalid', $this->env()['MAIL_REDIRECT_TO']);
        // Já redirecionado, trocar a caixa e desligar continuam possíveis.
        self::assertSame('Ok', $this->comunicacaoConfirmada(['mail_redirect_to' => ''])['status']);
    }

    /** Outra pessoa desliga a senha entre a conferência e a gravação: vale o arquivo travado. */
    public function testComunicacaoConfereAEntradaSobATrava(): void
    {
        $this->iniciar(['EMAIL_ACTIVE' => 'true', 'AUTH_METHOD_EMAIL_ACTIVE' => 'true', 'AUTH_METHOD_PASSWORD_ACTIVE' => 'true']);
        $campos = ['mail_redirect_to' => 'teste@exemplo.invalid'];
        $campos += ['redirecionamento_confirmacao' => $this->comunicacao($campos)->json()['confirmacao'] ?? ''] + self::REAUTENTICAR;
        [$resposta, $depois] = $this->comArquivoTravado('admin-comunicacao/', $this->camposComunicacao($campos), 'AUTH_METHOD_PASSWORD_ACTIVE');
        self::assertSame('ENTRADA_SEM_METODO', $resposta['code'] ?? null, json_encode($resposta));
        self::assertSame($depois, $this->bytes());
    }

    /** Administrador com fator por e-mail: a recusa diz o que trocar antes, e depois da troca funciona nas duas telas. */
    public function testFatorPorEmailPedeATrocaPeloAplicativoAntes(): void
    {
        $this->iniciar(['EMAIL_ACTIVE' => 'true']);
        $this->escrita()->exec("UPDATE usuarios SET two_factor_enabled = 1, two_factor_type = 'email' WHERE usuario = 'admin'");
        $ligar = ['mail_redirect_to' => 'teste@exemplo.invalid', 'mail_redirect_active' => 'true'];
        $ambiente = $this->recusado('ENTRADA_SEM_METODO', 409, $ligar + self::REAUTENTICAR)['message'];
        self::assertStringContainsString('aplicativo autenticador', $ambiente);
        self::assertSame($ambiente, $this->comunicacao($ligar)->json()['message']);
        $this->escrita()->exec("UPDATE usuarios SET two_factor_type = 'app' WHERE usuario = 'admin'");
        self::assertNotSame('ENTRADA_SEM_METODO', $this->pedir($ligar)->json()['code'] ?? null);
        self::assertSame('Ok', $this->comunicacaoConfirmada($ligar)['status']);
    }

    public function testTelaAvisaPertoDoCampoQuemNaoPodeMudar(): void
    {
        $criticos = function (): array {
            preg_match('/data-criticos="([^"]*)" data-critico-aviso="([^"]*)"/', $this->admin->get(self::ROTA)->html, $m);
            return [json_decode(html_entity_decode($m[1] ?? ''), true), $m[2] ?? ''];
        };
        $this->iniciar([], false);
        [$campos, $aviso] = $criticos();
        self::assertContains('email_active', $campos);
        self::assertContains('turnstile_secret_key', $campos);
        self::assertNotContains('site_name', $campos);
        self::assertStringContainsString('pode mudar', $aviso);
        $this->app->encerrar();
        $this->iniciar();
        self::assertSame([], $criticos()[0]);
    }

    // ===== apoio

    /** @param int $perfil Perfil da conta que salva; fora o 3, a conta 9 continua como administradora. */
    private function iniciar(array $env = [], bool $operacao = true, int $perfil = 3): void
    {
        if (!$operacao) $perfil = 5;
        $this->app = CadastroHttpIsolado::iniciar($env + ['APP_ENV' => 'development', 'SITE_NAME' => 'Antes', 'MAIL_REDIRECT_TO' => '', 'EMAIL_HOST' => 'smtp.salvo.invalid'],
            static function (PDO $banco) use ($perfil, $operacao): void {
                $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
                CadastroHttpIsolado::recursosPendentes($banco, 'admin-environment');
                // `recursosPendentes` só cria o que falta; estes textos mudaram e ainda não foram compilados.
                $recursos = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.json'), true)['resources'];
                $texto = $banco->prepare("UPDATE variaveis SET valor = ? WHERE modulo = 'admin-environment' AND id = ? AND language = ?");
                foreach ($recursos as $idioma => $doIdioma) foreach ($doIdioma['variables'] as $variavel) {
                    if (in_array($variavel['id'], ['control-forbidden', 'control-reauth-reason', 'entry-lockout-methods'], true)) $texto->execute([$variavel['value'], $variavel['id'], $idioma]);
                }
                if ($perfil === 3) return;
                $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES ($perfil, 'Editores', 'editores', 'pt-br', 'A')");
                $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores', 'admin-environment'), ('editores', 'dashboard')");
                if ($operacao) $banco->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('editores', 'gerenciar-segredos-ambiente')");
                $colunas = array_diff(array_column($banco->query('PRAGMA table_info(usuarios)')->fetchAll(PDO::FETCH_ASSOC), 'name'), ['id_usuarios', 'usuario', 'email', 'id']);
                $lista = implode(', ', $colunas);
                $banco->exec("INSERT INTO usuarios (id_usuarios, usuario, email, id, $lista) SELECT 9, 'outro', 'outro@exemplo.invalid', 'outro', $lista FROM usuarios WHERE usuario = 'admin'");
                $banco->exec("UPDATE usuarios SET id_usuarios_perfis = $perfil WHERE usuario = 'admin'");
            });
        $this->logar('admin');
    }

    private function logar(string $usuario): void
    {
        $this->admin = $this->app->visitante('203.0.113.7');
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => $usuario, 'senha' => self::SENHA] + $formulario);
        $painel = $this->admin->get(self::ROTA);
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
    }

    /** A assinatura do servidor para a conta `admin` (1), com o segredo da instalação de teste. */
    private function assinar(int $ate, array $mudancas): string
    {
        $valores = ['mudanca' => base64_encode(serialize([$ate, 1, $mudancas]))];

        return $ate . '.' . hash_hmac('sha256', 'formulario-ambiente|' . json_encode($valores), $this->env()['USUARIO_HASH_PASSWORD']);
    }

    private function camposComunicacao(array $campos): array
    {
        $html = html_entity_decode($this->admin->get('admin-comunicacao/')->html, ENT_QUOTES);
        self::assertSame(1, preg_match('/"versao":"([0-9a-f]{64})"/', $html, $m));

        return $campos + ['modo' => 'hibrido', 'rate_limit' => '30', 'max_tentativas' => '5', 'retencao_dias' => '30', 'versao' => $m[1]];
    }

    private function comunicacao(array $campos): CadastroHttpResposta
    {
        return $this->admin->ajax('admin-comunicacao/', 'salvar', $this->camposComunicacao($campos), $this->csrf);
    }

    private function comunicacaoConfirmada(array $campos): array
    {
        // Com a fila vazia, não há o que confirmar: basta a senha.
        $resposta = $this->comunicacao($campos + self::REAUTENTICAR)->json();
        if (($resposta['code'] ?? null) !== 'REDIRECIONAMENTO_CONFIRMAR') return $resposta;

        return $this->comunicacao($campos + ['redirecionamento_confirmacao' => $resposta['confirmacao']] + self::REAUTENTICAR)->json();
    }

    /**
     * Faz o pedido com o `.env` travado e, enquanto ele espera, desliga a chave.
     *
     * @return array{0:array,1:string} Resposta e o arquivo como ficou depois da mudança concorrente.
     */
    private function comArquivoTravado(string $rota, array $campos, string $chave): array
    {
        $trava = fopen($this->arquivo() . '.lock', 'c');
        self::assertTrue(flock($trava, LOCK_EX));
        $php = 'require $argv[1];$v=new CadastroHttpVisitante($argv[2],(int)$argv[3],"203.0.113.7");$v->cookies=json_decode($argv[4],true);'
            . 'echo $v->ajax($argv[7],"salvar",json_decode($argv[5],true),$argv[6])->html;';
        $porta = (new ReflectionProperty($this->app, 'porta'))->getValue($this->app);
        $processo = proc_open([PHP_BINARY, '-r', $php, dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php', $this->app->host, (string)$porta, json_encode($this->admin->cookies),
            json_encode($campos), $this->csrf, $rota], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos);
        usleep(2500000);
        self::assertTrue(proc_get_status($processo)['running'], 'esperando a trava');
        file_put_contents($this->arquivo(), preg_replace("/^$chave=.*$/m", "$chave=false", $this->bytes()));
        $depois = $this->bytes();
        flock($trava, LOCK_UN);
        fclose($trava);
        $resposta = json_decode((string)stream_get_contents($canos[1]), true);
        proc_close($processo);

        return [(array)$resposta, $depois];
    }

    private function versoes(): array
    {
        return AmbienteFormulario::versoes($this->admin->get(self::ROTA)->html);
    }

    private function pedir(array $campos): CadastroHttpResposta
    {
        return $this->admin->ajax(self::ROTA, 'salvar', AmbienteFormulario::salvar($campos, $this->versoes()), $this->csrf);
    }

    /** Vê o resumo, confirma e repete o pedido com a senha. */
    private function confirmar(array $campos, array $senha = self::REAUTENTICAR): array
    {
        $pergunta = $this->recusado('MUDANCA_CONFIRMAR', 409, $campos);

        return $this->pedir($campos + ['mudanca_confirmacao' => $pergunta['confirmacao']] + $senha)->json();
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

    private function escrita(): PDO
    {
        return new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    }
}

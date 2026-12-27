<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ambiente-segredos.php';

/**
 * REQ-378 / BATCH-388: segredos do painel Ambiente, por HTTP no roteador real, com valores sintéticos.
 *
 * Todo teste termina procurando os segredos em cada resposta recebida, nos logs e no banco inteiro.
 */
final class AmbienteSegredosReq378IntegracaoTest extends TestCase
{
    private const SENHA_ADMIN = 'OperadorReq378!';
    private const GOOGLE_ID = '123456-sintetico.apps.googleusercontent.com';
    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $admin;
    private string $csrf = '';
    private string $arquivoEnv = '';
    private string $pasta = '';
    /** @var array<string,string> campo => segredo gravado */
    private array $segredos = [];
    /** @var string[] outros valores que não podem aparecer */
    private array $digitados = [];
    /** @var string[] */
    private array $respostas = [];
    /** @var resource[] */
    private array $processos = [];

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        foreach (array_keys(ambiente_segredos_catalogo()) as $campo) $this->segredos[$campo] = self::sintetico($campo);
    }

    protected function tearDown(): void
    {
        foreach ($this->processos as $processo) {
            proc_terminate($processo);
            proc_close($processo);
        }
        if ($this->pasta !== '') {
            foreach (glob($this->pasta . '/*') ?: [] as $arquivo) unlink($arquivo);
            rmdir($this->pasta);
        }
        if ($this->arquivoEnv !== '' && is_dir($this->arquivoEnv . '.lock')) rmdir($this->arquivoEnv . '.lock');
        $this->app?->encerrar();
    }

    public function testPaginaMostraSoOEstadoNosDoisIdiomas(): void
    {
        $this->iniciar(['OAUTH_META_APP_SECRET' => null]);
        foreach (['admin-environment/', 'en/admin-environment/'] as $rota) {
            $html = $this->guardar($this->admin->get($rota))->html;
            self::assertStringContainsString('smtp.salvo.invalid', $html, 'a página saiu com o .env desta instalação');
            self::assertStringContainsString(self::GOOGLE_ID, $html, 'identificador público continua visível');
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            foreach (array_keys($this->segredos) as $campo) {
                $entrada = $dom->getElementById($campo);
                self::assertNotNull($entrada, $rota . $campo);
                self::assertSame('', $entrada->getAttribute('value'), $rota . $campo);
            }
            self::assertDoesNotMatchRegularExpression('/#segredo-[a-z0-9-]+#/', $html);
        }
        $this->semVazamento();
    }

    /** O `modelo_var_troca()` troca só a primeira ocorrência: um comentário que cite o marcador deixa o elemento sem troca. */
    public function testAvisoDeProducaoSoApareceEmProducaoENenhumMarcadorSobra(): void
    {
        foreach (['development' => true, 'production' => false] as $ambiente => $escondido) {
            $this->tearDown();
            $this->processos = [];
            $this->app = null;
            $this->iniciar(['APP_ENV' => $ambiente]);
            foreach (['admin-environment/', 'en/admin-environment/'] as $rota) {
                $html = $this->guardar($this->admin->get($rota))->html;
                $dom = new DOMDocument();
                @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
                $aviso = $dom->getElementById('mail-redirect-shortcut');
                self::assertNotNull($aviso, $ambiente . $rota);
                $classes = preg_split('/\s+/', trim($aviso->getAttribute('class')));
                self::assertSame($escondido, in_array('hidden', $classes, true), $ambiente . ' ' . $rota . ': ' . $aviso->getAttribute('class'));
                preg_match_all('/#[a-z0-9]+(?:-[a-z0-9]+)+#/', $html, $sobras);
                self::assertSame([], array_values(array_unique($sobras[0])), $ambiente . ' ' . $rota);
            }
        }
        $this->semVazamento();
    }

    public function testSalvamentoComumPreservaSegredosExtensoesEOrdemSemReautenticar(): void
    {
        $this->iniciar();
        $extra = "\n# comentário do operador\nEXT_PLUGIN_TOKEN='SEG-SINT-extensao = #1' # nota\nexport OUTRA_CHAVE=\"a\\\$b\"\n";
        file_put_contents($this->arquivoEnv, $extra, FILE_APPEND);
        $this->digitados[] = 'SEG-SINT-extensao';
        $antes = (string)file_get_contents($this->arquivoEnv);

        $resposta = $this->painel('salvar', ['site_name' => 'Nome novo'] + $this->telaVazia());
        self::assertSame([200, 'success'], [$resposta->status, $resposta->json()['status']], $resposta->html);
        self::assertSame(array_fill_keys(array_keys($this->segredos), 'configurado'), $resposta->json()['secrets']);
        self::assertStringContainsString('no-store', $resposta->cabecalho('Cache-Control'));
        // As aspas de um campo comum reenviado podem mudar; as linhas não tocadas, não.
        $depois = (string)file_get_contents($this->arquivoEnv);
        self::assertSame(['SITE_NAME' => 'Nome novo'] + Dotenv\Dotenv::parse($antes), ['SITE_NAME' => 'Nome novo'] + $this->env());
        self::assertSame(array_keys(Dotenv\Dotenv::parse($antes)), array_keys($this->env()), 'mesma ordem, nenhuma chave nova');
        self::assertSame('Nome novo', $this->env()['SITE_NAME']);
        self::assertStringEndsWith($extra, $depois);
        foreach (ambiente_segredos_catalogo() as $campo => $chave) self::assertStringContainsString($chave . '="' . $this->segredos[$campo] . '"', $depois);
        $this->semVazamento();
    }

    public function testTrocaExigeOperacaoEReautenticacaoENadaEGravadoNaRecusa(): void
    {
        $this->iniciar();
        $antes = file_get_contents($this->arquivoEnv);
        // Aspas, cifrão, barra, cerquilha, igual e espaços precisam voltar iguais.
        $novo = self::sintetico('novo') . ' "a" \'b\' $HOME ${EMAIL_HOST} \\n \\ #c =d  é';
        $this->digitados[] = $novo;
        $pedido = ['site_name' => 'Parte comum', 'email_pass' => $novo];

        foreach ([[[], 'REAUTH_REQUIRED'], [['reautenticacao_senha' => 'errada'], 'REAUTH_INVALID']] as [$senha, $code]) {
            $recusa = $this->painel('salvar', $pedido + $senha);
            self::assertSame([403, 'error', $code], [$recusa->status, $recusa->json()['status'], $recusa->json()['code']]);
            self::assertNotSame('', $recusa->json()['message']);
            self::assertSame($antes, file_get_contents($this->arquivoEnv), $code);
        }
        // Na URL o segredo não vale nem como intenção.
        $url = $this->guardar($this->admin->ajax('admin-environment/?email_pass=pela-url', 'salvar', $this->comVersao('salvar', ['site_name' => 'Antes 2']), $this->csrf));
        self::assertSame([200, $this->segredos['email_pass']], [$url->status, $this->env()['EMAIL_PASS']]);
        $antes = file_get_contents($this->arquivoEnv);
        self::assertSame(405, $this->painel('salvar', ['site_name' => 'x', 'reautenticacao_senha' => self::SENHA_ADMIN], 'GET')->status);
        self::assertSame(403, $this->guardar($this->admin->ajax('admin-environment/', 'salvar', $pedido + ['reautenticacao_senha' => self::SENHA_ADMIN], 'errado'))->status);
        self::assertSame($antes, file_get_contents($this->arquivoEnv));
        self::assertSame('', $this->app->log('ambiente-segredos'));

        $troca = $this->painel('salvar', $pedido + ['reautenticacao_senha' => self::SENHA_ADMIN]);
        self::assertSame([200, 'success'], [$troca->status, $troca->json()['status']], $troca->html . $this->app->log('servidor'));
        self::assertSame($novo, $this->env()['EMAIL_PASS']);
        self::assertSame('Parte comum', $this->env()['SITE_NAME']);
        self::assertSame($this->segredos['turnstile_secret_key'], $this->env()['TURNSTILE_SECRET_KEY']);
        self::assertSame(1, preg_match_all('/ambiente-segredos (.*)/', $this->app->log('ambiente-segredos'), $linhas));
        self::assertMatchesRegularExpression('/^trocou EMAIL_PASS operador=\d+$/', trim($linhas[1][0]));
        self::assertStringContainsString('value=""', $this->guardar($this->admin->get('admin-environment/'))->html);
        $this->semVazamento();
    }

    public function testSemAOperacaoNadaDeSegredoFuncionaMasOSalvamentoComumSim(): void
    {
        $this->iniciar();
        $senha = ['reautenticacao_senha' => self::SENHA_ADMIN];
        foreach (["DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao = 'gerenciar-segredos-ambiente'",
            "DELETE FROM modulos_operacoes WHERE id = 'gerenciar-segredos-ambiente'"] as $sql) {
            $this->escrita()->exec($sql);
            $antes = file_get_contents($this->arquivoEnv);
            foreach ([['salvar', ['site_name' => 'x', 'turnstile_secret_key' => 'novo']], ['salvar', ['segredos_limpar' => ['TURNSTILE_SECRET_KEY']]],
                ['rotacionar-jwt', []], ['testar-oauth', ['provider' => 'google', 'client_id' => self::GOOGLE_ID, 'client_secret' => 'novo']]] as [$opcao, $campos]) {
                $recusa = $this->painel($opcao, $campos + $senha);
                self::assertSame([403, 'FORBIDDEN'], [$recusa->status, $recusa->json()['code']], $opcao);
            }
            self::assertSame($antes, file_get_contents($this->arquivoEnv));
        }
        self::assertSame([], $this->app->consultar("SELECT valor FROM variaveis WHERE id = 'jwt_keys'"));
        self::assertSame('success', $this->painel('salvar', ['site_name' => 'Comum'])->json()['status']);
        $this->semVazamento();
    }

    public function testLimpezaEExplicitaETrocarComLimparEErro(): void
    {
        $this->iniciar();
        $antes = file_get_contents($this->arquivoEnv);
        $senha = ['reautenticacao_senha' => self::SENHA_ADMIN];
        $casos = [
            [['turnstile_secret_key' => 'novo', 'segredos_limpar' => ['TURNSTILE_SECRET_KEY']], 'SEGREDO_CONFLITO'],
            [['segredos_limpar' => ['DB_PASSWORD']], 'SEGREDO_INVALIDO'],
            [['segredos_limpar' => 'TURNSTILE_SECRET_KEY'], 'SEGREDO_INVALIDO'],
            [['turnstile_secret_key' => ['x']], 'SEGREDO_INVALIDO'],
            [['turnstile_secret_key' => "x\nDB_PASSWORD=invadido"], 'SEGREDO_INVALIDO'],
            [['turnstile_secret_key' => "x\rAPP_ENV=production"], 'SEGREDO_INVALIDO'],
        ];
        foreach ($casos as [$campos, $code]) {
            $recusa = $this->painel('salvar', ['site_name' => 'x'] + $campos + $senha);
            self::assertSame([422, $code], [$recusa->status, $recusa->json()['code']], json_encode($campos));
            self::assertSame($antes, file_get_contents($this->arquivoEnv));
        }
        self::assertSame('REAUTH_REQUIRED', $this->painel('salvar', ['segredos_limpar' => ['TURNSTILE_SECRET_KEY']])->json()['code']);
        self::assertSame($antes, file_get_contents($this->arquivoEnv));

        $limpo = $this->painel('salvar', ['segredos_limpar' => ['TURNSTILE_SECRET_KEY']] + $this->telaVazia() + $senha)->json();
        self::assertSame(['success', 'nao-configurado', 'configurado'], [$limpo['status'], $limpo['secrets']['turnstile_secret_key'], $limpo['secrets']['email_pass']]);
        self::assertSame(['', $this->segredos['email_pass']], [$this->env()['TURNSTILE_SECRET_KEY'], $this->env()['EMAIL_PASS']]);
        self::assertStringContainsString('limpou TURNSTILE_SECRET_KEY', $this->app->log('ambiente-segredos'));

        // Quebra de linha em campo comum também não cria outra chave.
        $this->painel('salvar', ['email_from_name' => "Nome\nDB_PASSWORD=invadido"]);
        self::assertArrayNotHasKey('DB_PASSWORD', $this->env());
        $this->semVazamento();
    }

    public function testFalhaDeGravacaoNaoAnunciaSucessoNemDeixaArquivoParcial(): void
    {
        $this->iniciar();
        $antes = file_get_contents($this->arquivoEnv);
        @unlink($this->arquivoEnv . '.lock');
        mkdir($this->arquivoEnv . '.lock'); // o bloqueio não abre: a gravação falha antes de tocar o arquivo
        $novo = $this->digitados[] = self::sintetico('falha');
        $falha = $this->painel('salvar', ['site_name' => 'x', 'email_pass' => $novo, 'reautenticacao_senha' => self::SENHA_ADMIN])->json();
        self::assertSame(['error', 'ENV_WRITE_FAILED'], [$falha['status'], $falha['code']]);
        self::assertArrayNotHasKey('secrets', $falha);
        self::assertSame($antes, file_get_contents($this->arquivoEnv));
        self::assertSame([], glob(dirname($this->arquivoEnv) . '/.env-*'));
        self::assertStringContainsString('falhou-ao-gravar:trocou EMAIL_PASS', $this->app->log('ambiente-segredos'));
        self::assertStringNotContainsString('ambiente-segredos trocou', $this->app->log('ambiente-segredos'));
        $this->semVazamento();
    }

    public function testRotacaoJwtSegueOMesmoControleESoDevolveOIdentificador(): void
    {
        $this->iniciar();
        self::assertSame('REAUTH_REQUIRED', $this->painel('rotacionar-jwt')->json()['code']);
        self::assertSame([], $this->app->consultar("SELECT valor FROM variaveis WHERE id = 'jwt_keys'"));
        $ok = $this->painel('rotacionar-jwt', ['reautenticacao_senha' => self::SENHA_ADMIN])->json();
        self::assertSame('success', $ok['status']);
        $chaves = json_decode($this->app->consultar("SELECT valor FROM variaveis WHERE id = 'jwt_keys'")[0]['valor'], true);
        self::assertSame($ok['key_id'], $chaves[0]['key_id']);
        self::assertStringNotContainsString($chaves[0]['key_secret'], implode('', $this->respostas) . $this->logs());
        self::assertStringContainsString('rotacionou JWT_KEYS', $this->app->log('ambiente-segredos'));

        $this->escrita()->exec("CREATE TRIGGER trava BEFORE UPDATE ON variaveis BEGIN SELECT RAISE(IGNORE); END");
        self::assertSame('error', $this->painel('rotacionar-jwt')->json()['status'], 'a chave nova não chegou ao banco');
        self::assertSame(1, substr_count($this->app->log('ambiente-segredos'), 'ambiente-segredos rotacionou'));
        $this->semVazamento();
    }

    public function testTesteDeEmailUsaASenhaGravadaSoNoDestinoSalvo(): void
    {
        $this->iniciar();
        $porta = $this->servidorFalso('smtp');
        $this->ajustarEnv(['EMAIL_HOST' => '127.0.0.1', 'EMAIL_PORT' => $porta]);
        $this->servidorComRede();
        $salvo = ['email_host' => '127.0.0.1', 'email_port' => $porta, 'email_user' => 'conta@salvo.invalid', 'email_secure' => 'none',
            'email_from' => 'de@salvo.invalid', 'email_from_name' => 'De', 'email_pass' => ''];

        foreach (['email_host' => 'localhost', 'email_port' => (string)($porta + 1), 'email_user' => 'outra@salvo.invalid', 'email_secure' => 'tls'] as $campo => $valor) {
            $recusa = $this->painel('testar-email', [$campo => $valor] + $salvo);
            self::assertSame([422, 'SEGREDO_OBRIGATORIO', ['email_pass']], [$recusa->status, $recusa->json()['code'], $recusa->json()['fields'] ?? null], $campo);
            unset($salvo[$campo]);
            self::assertSame('SEGREDO_OBRIGATORIO', $this->painel('testar-email', $salvo)->json()['code'], $campo . ' ausente');
            $salvo[$campo] = ['email_host' => '127.0.0.1', 'email_port' => $porta, 'email_user' => 'conta@salvo.invalid', 'email_secure' => 'none'][$campo];
        }
        self::assertSame([], $this->recebido('smtp'), 'nada saiu para destino diferente do salvo');

        $ok = $this->painel('testar-email', $salvo);
        self::assertSame('success', $ok->json()['status'], $ok->html . $this->logs());
        self::assertSame($this->segredos['email_pass'], $this->recebido('smtp')[0]['senha']);

        // Digitada, a senha vai a qualquer destino, e a gravada não.
        $digitada = $this->digitados[] = self::sintetico('digitada');
        $this->painel('testar-email', ['email_host' => 'localhost', 'email_pass' => $digitada] + $salvo);
        self::assertSame($digitada, $this->recebido('smtp')[1]['senha']);

        // O servidor recusa e repete a senha na resposta: nem o JSON, nem o depuração, nem o log a trazem.
        touch($this->pasta . '/recusar');
        self::assertSame('error', $this->painel('testar-email', $salvo)->json()['status']);
        self::assertStringContainsString('#####', $this->painel('testar-email', ['email_debug' => 'true'] + $salvo)->html);
        self::assertCount(4, $this->recebido('smtp'));
        self::assertNotSame('', $this->app->log('email'), 'a falha foi registrada');
        self::assertCount(4, $this->app->consultar('SELECT * FROM comunicacao_mensagens'), 'o histórico de envios foi gravado');
        $this->semVazamento();
    }

    public function testMudarODestinoSmtpComSenhaGravadaPedeReautenticacao(): void
    {
        $this->iniciar();
        $antes = file_get_contents($this->arquivoEnv);
        foreach (['email_host' => 'coletor.invalid', 'email_port' => '2525', 'email_secure' => 'tls'] as $campo => $valor) {
            $recusa = $this->painel('salvar', ['site_name' => 'x', $campo => $valor] + $this->telaVazia());
            self::assertSame([403, 'REAUTH_REQUIRED'], [$recusa->status, $recusa->json()['code']], $campo);
            self::assertSame($antes, file_get_contents($this->arquivoEnv));
        }
        $ok = $this->painel('salvar', ['email_host' => 'novo.invalid', 'reautenticacao_senha' => self::SENHA_ADMIN] + $this->telaVazia());
        self::assertSame('success', $ok->json()['status']);
        self::assertSame(['novo.invalid', $this->segredos['email_pass']], [$this->env()['EMAIL_HOST'], $this->env()['EMAIL_PASS']]);

        // REQ-407: sem senha gravada também: o servidor recebe a redefinição de senha de todos.
        $this->ajustarEnv(['EMAIL_PASS' => '']);
        $this->escrita()->exec('DELETE FROM sessoes_variaveis');
        $this->entrar();
        self::assertSame('REAUTH_REQUIRED', $this->painel('salvar', ['email_host' => 'livre.invalid'])->json()['code']);
        self::assertSame('success', $this->painel('salvar', ['email_host' => 'livre.invalid', 'reautenticacao_senha' => self::SENHA_ADMIN])->json()['status']);
        $this->semVazamento();
    }

    public function testTestesHttpsUsamOSegredoGravadoSoComAIdentidadeSalva(): void
    {
        $this->iniciar();
        $this->servidorComRede($this->servidorFalso('https'));
        $casos = [
            'turnstile_secret_key' => ['testar-turnstile', ['turnstile_token' => 't', 'turnstile_site_key' => 'turnstile-salvo'],
                [['turnstile_site_key' => 'outro'], ['turnstile_site_key' => null]], 'challenges.cloudflare.com'],
            'usuario_recaptcha_server' => ['testar-recaptcha', ['recaptcha_token' => 't', 'site_key' => 'v3-salvo'],
                [['site_key' => 'v2-salvo'], ['site_key' => null]], 'www.google.com'],
            'usuario_recaptcha_v2_server' => ['testar-recaptcha-v2', ['recaptcha_token' => 't', 'site_key' => 'v2-salvo'],
                [['site_key' => 'v3-salvo'], ['site_key' => null]], 'www.google.com'],
            'oauth_google_client_secret' => ['testar-oauth', ['provider' => 'google', 'client_id' => self::GOOGLE_ID],
                [['client_id' => '999-outro.apps.googleusercontent.com'], ['client_id' => null]], 'oauth2.googleapis.com'],
            'oauth_meta_app_secret' => ['testar-oauth', ['provider' => 'meta', 'client_id' => '1234567890'],
                [['client_id' => '9876543210'], ['client_id' => null]], 'graph.facebook.com'],
        ];

        $envios = 0;
        foreach ($casos as $campo => [$opcao, $salvo, $diferentes, $host]) {
            foreach ($diferentes as $diferente) {
                $recusa = $this->painel($opcao, array_filter($diferente + $salvo, static fn($v) => $v !== null));
                self::assertSame([422, 'SEGREDO_OBRIGATORIO', [$campo]], [$recusa->status, $recusa->json()['code'], $recusa->json()['fields']], $campo . json_encode($diferente));
            }
            self::assertCount($envios, $this->recebido('https'), $campo . ': identidade diferente não gera pedido');

            $ok = $this->painel($opcao, $salvo);
            self::assertSame([200, 'success'], [$ok->status, $ok->json()['status']], $campo . $ok->html . json_encode($this->recebido('https')));
            $pedido = $this->recebido('https')[$envios++];
            self::assertSame($host, $pedido['host']);
            $trafego = $pedido['pedido'] . $pedido['corpo'];
            self::assertStringContainsString($this->segredos[$campo], $trafego, 'o servidor certo recebeu o segredo gravado');
        }
        self::assertSame(['true', 'true'], [$this->env()['AUTH_METHOD_GOOGLE_TESTED'], $this->env()['AUTH_METHOD_META_TESTED']]);
        self::assertSame($this->segredos['oauth_google_client_secret'], $this->env()['OAUTH_GOOGLE_CLIENT_SECRET']);

        // Provedor que devolve o pedido inteiro no erro.
        touch($this->pasta . '/recusar');
        foreach ($casos as $campo => [$opcao, $salvo]) self::assertSame('error', $this->painel($opcao, $salvo)->json()['status'], $campo);
        $this->semVazamento();
    }

    public function testOauthDigitadoEUmaTrocaEPedeReautenticacaoAntesDeSairDaMaquina(): void
    {
        $this->iniciar();
        $this->servidorComRede($this->servidorFalso('https'));
        $antes = file_get_contents($this->arquivoEnv);
        $novo = $this->digitados[] = self::sintetico('oauth-novo');
        $pedido = ['provider' => 'google', 'client_id' => '777-novo.apps.googleusercontent.com', 'client_secret' => $novo];
        self::assertSame('REAUTH_REQUIRED', $this->painel('testar-oauth', $pedido)->json()['code']);
        self::assertSame([[], $antes], [$this->recebido('https'), file_get_contents($this->arquivoEnv)]);

        $ok = $this->painel('testar-oauth', $pedido + ['reautenticacao_senha' => self::SENHA_ADMIN]);
        self::assertSame('success', $ok->json()['status'], $ok->html);
        self::assertSame([$novo, 'true'], [$this->env()['OAUTH_GOOGLE_CLIENT_SECRET'], $this->env()['AUTH_METHOD_GOOGLE_TESTED']]);
        self::assertStringContainsString('trocou OAUTH_GOOGLE_CLIENT_SECRET', $this->app->log('ambiente-segredos'));
        // REQ-444: o segredo e o aplicativo trocados entram no registro só pelo nome.
        self::assertSame([['acao' => 'segredos', 'resultado' => 'ok', 'diferenca' => '{"trocou":["OAUTH_GOOGLE_CLIENT_SECRET"]}'],
            ['acao' => 'ambiente-alterado', 'resultado' => 'ok', 'diferenca' => '{"mudou":["OAUTH_GOOGLE_CLIENT_ID"]}']],
            $this->app->consultar('SELECT acao, resultado, diferenca FROM auditoria_eventos ORDER BY id_auditoria_eventos'));
        $this->semVazamento();
    }

    /** REQ-375: os controles do OAuth antigo saíram do Ambiente, mas as chaves já existentes ficam no `.env`. */
    public function testControlesDoOauthAntigoNaoSaoLidosNemGravados(): void
    {
        $chaves = ['AUTH_API_METHOD_PASSWORD_ACTIVE', 'AUTH_API_METHOD_EMAIL_ACTIVE', 'AUTH_API_2FA_REQUIRED', 'AUTH_API_2FA_METHOD_APP', 'AUTH_API_2FA_METHOD_EMAIL'];
        $this->iniciar(array_fill_keys($chaves, 'true') + ['AUTH_API_ALLOWED_PROFILES' => '1']);
        self::assertStringNotContainsString('#auth-api-', $this->guardar($this->admin->get('admin-environment/'))->html);
        // REQ-404: só quem publica muda a lista.
        $escrita = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $escrita->exec("UPDATE usuarios SET id_usuarios_perfis = 1 WHERE usuario = 'admin'");
        // O padrão do cadastro não pode publicar (REQ-413). Aqui ele é só um perfil comum.
        $escrita->exec('UPDATE usuarios_perfis SET padrao = NULL');
        preg_match('/data-api-profiles-version="([0-9a-f]+)"/', $this->admin->get('admin-environment/')->html, $versao);
        $campos = array_fill_keys(array_map('strtolower', $chaves), 'false')
            + ['auth_api_profiles_add' => '2', 'auth_api_profiles_version' => $versao[1] ?? '', 'reautenticacao_senha' => self::SENHA_ADMIN];
        self::assertSame('success', $this->painel('salvar', $campos)->json()['status']);
        self::assertSame(array_fill_keys($chaves, 'true'), array_intersect_key($this->env(), array_flip($chaves)));
        self::assertSame('1,2,4', $this->env()['AUTH_API_ALLOWED_PROFILES'], 'o mesmo perfil em inglês e em português');
        $this->semVazamento();
    }

    /** Achado A1 da revisão: `${CHAVE}` no redirecionamento entrava cru no `.env`, e as duas telas exibiam o segredo. */
    public function testInterpolacaoNoRedirecionamentoERecusadaNasDuasTelas(): void
    {
        $this->iniciar($this->outrosSegredos());
        $antes = file_get_contents($this->arquivoEnv);
        foreach (['EMAIL_PASS', 'DB_PASSWORD', 'OPENSSL_PASSWORD'] as $chave) {
            $endereco = 'a${' . $chave . '}@x.com';
            self::assertSame('Erro', $this->comunicacao('salvar', ['mail_redirect_to' => $endereco] + self::FILA)->json()['status'], $chave);
            foreach ([[], ['mail_redirect_active' => 'true'], ['mail_redirect_active' => 'false']] as $ativo) {
                self::assertSame('email-redirect-invalid', $this->painel('salvar', ['mail_redirect_to' => $endereco] + $ativo)->json()['code'], $chave);
            }
            self::assertSame($antes, file_get_contents($this->arquivoEnv), $chave);
            foreach (['admin-comunicacao/', 'admin-environment/'] as $rota) self::assertSame(200, $this->guardar($this->admin->get($rota))->status, $rota);
        }

        $ok = $this->comunicacao('salvar', ['mail_redirect_to' => 'qa+teste@x.com', 'reautenticacao_senha' => self::SENHA_ADMIN] + self::FILA);
        self::assertSame(['Ok', 'qa+teste@x.com'], [$ok->json()['status'], $ok->json()['data']['config']['mail_redirect_to']]);
        self::assertSame(['qa+teste@x.com', '33'], [$this->env()['MAIL_REDIRECT_TO'], $this->env()['COMUNICACAO_RATE_LIMIT']]);
        self::assertStringStartsWith($antes, (string)file_get_contents($this->arquivoEnv), 'o restante do arquivo não mudou');
        self::assertStringContainsString('qa+teste@x.com', $this->guardar($this->admin->get('admin-comunicacao/'))->html);
        $this->semVazamento();
    }

    /** O `.env` de uma versão anterior pode já trazer a interpolação, e o histórico, o endereço resolvido. */
    public function testInterpolacaoJaGravadaNaoApareceESoSaiPorEscolhaExplicita(): void
    {
        $this->iniciar($this->outrosSegredos());
        foreach (['EMAIL_PASS', 'DB_PASSWORD', 'OPENSSL_PASSWORD'] as $i => $chave) {
            $this->ajustarEnv([]); // volta o arquivo inicial; o Dotenv só resolve variável definida antes
            file_put_contents($this->arquivoEnv, "MAIL_REDIRECT_TO=a\${{$chave}}@x.com\nMAIL_REDIRECT_TO_PAUSED=b\${{$chave}}@x.com\n", FILE_APPEND);
            $resolvido = 'a' . $this->env()[$chave] . '@x.com';
            self::assertSame($resolvido, $this->env()['MAIL_REDIRECT_TO'], 'o cenário existe: o Dotenv resolve a variável');
            $this->escrita()->prepare("INSERT INTO comunicacao_mensagens (canal, status, destinatario, assunto, payload_json, erro_ultimo, data_criacao) VALUES ('email', 'enviado', ?, 'x', '{}', ?, '2026-12-21 10:00:00')")
                ->execute([$resolvido, 'recusado: ' . $resolvido]);

            $html = $this->guardar($this->admin->get('admin-comunicacao/'))->html;
            self::assertStringContainsString('não é um e-mail válido', html_entity_decode($html), 'há aviso, sem o endereço');
            $this->guardar($this->admin->get('admin-environment/'));
            $lista = $this->comunicacao('mensagens')->json()['data']['itens'];
            self::assertSame('a***@x.com', $lista[0]['destinatario']);
            self::assertSame('recusado: a***@x.com', $this->comunicacao('detalhe', ['id' => (string)$lista[0]['id']])->json()['data']['erro_ultimo']);

            if ($i % 2 === 0) {
                // REQ-407: ausente mantém, vazio pede confirmação e um endereço de verdade substitui.
                self::assertSame('Ok', $this->comunicacao('salvar', self::FILA)->json()['status']);
                self::assertSame('REDIRECIONAMENTO_CONFIRMAR', $this->comunicacao('salvar', ['mail_redirect_to' => ''] + self::FILA)->json()['code']);
                self::assertSame($resolvido, $this->env()['MAIL_REDIRECT_TO']);
                self::assertSame('Ok', $this->comunicacao('salvar', ['mail_redirect_to' => 'qa@x.com', 'reautenticacao_senha' => self::SENHA_ADMIN] + self::FILA)->json()['status']);
                self::assertSame('qa@x.com', $this->env()['MAIL_REDIRECT_TO']);
            } else {
                self::assertSame('success', $this->confirmado('painel', ['mail_redirect_to' => '', 'mail_redirect_active' => 'false', 'reautenticacao_senha' => self::SENHA_ADMIN])['status']);
                self::assertSame('', $this->env()['MAIL_REDIRECT_TO']);
                self::assertSame('', $this->env()['MAIL_REDIRECT_TO_PAUSED']);
            }
        }
        $this->semVazamento(['respostas', 'logs']); // no banco o endereço está de propósito
    }

    /** Resíduo do A1 pelo caminho real: teste SMTP, "Enviar teste" da Comunicação, fila e o efeito de corrigir pela tela. */
    public function testRedirecionamentoInterpoladoNaoEnviaANinguemAteSerCorrigido(): void
    {
        $this->iniciar(['EMAIL_ACTIVE' => 'true', 'EMAIL_FROM' => 'de@salvo.invalid', 'EMAIL_FROM_NAME' => 'De'] + $this->outrosSegredos());
        $porta = $this->servidorFalso('smtp');
        $this->ajustarEnv(['EMAIL_HOST' => '127.0.0.1', 'EMAIL_PORT' => $porta]);
        file_put_contents($this->arquivoEnv, "MAIL_REDIRECT_TO=a\${EMAIL_PASS}@x.com\n", FILE_APPEND);
        $this->servidorComRede();
        $smtp = ['email_host' => '127.0.0.1', 'email_port' => $porta, 'email_user' => 'conta@salvo.invalid', 'email_secure' => 'none',
            'email_from' => 'de@salvo.invalid', 'email_from_name' => 'De', 'email_pass' => ''];

        self::assertSame('error', $this->painel('testar-email', $smtp)->json()['status']);
        $this->comunicacao('testar', ['destino' => 'pessoa@real.invalid']);
        self::assertStringContainsString('MAIL_REDIRECT_TO depende', $this->processarFila());
        self::assertSame([], $this->recebido('smtp'), 'nenhuma conexão SMTP');
        $linhas = $this->app->consultar('SELECT status, tentativas, destinatario, destinatario_original, erro_ultimo FROM comunicacao_mensagens ORDER BY 1');
        // REQ-407: a que pode esperar fica retida sem gastar tentativa.
        self::assertSame([['falhou', 1, 'de@salvo.invalid'], ['pendente', 0, 'pessoa@real.invalid']],
            array_map(static fn($l) => [$l['status'], (int)$l['tentativas'], $l['destinatario']], $linhas));
        self::assertStringContainsString('Envio recusado: MAIL_REDIRECT_TO', $this->app->log('email'));
        foreach (['admin-comunicacao/', 'admin-environment/'] as $rota) {
            $html = $this->guardar($this->admin->get($rota))->html;
            self::assertStringContainsString('O endereço de redirecionamento de teste não é um e-mail válido.', html_entity_decode($html), $rota);
        }

        // Corrigido pela tela, vale na requisição seguinte.
        self::assertSame('Ok', $this->comunicacao('salvar', ['mail_redirect_to' => 'qa@x.com', 'reautenticacao_senha' => self::SENHA_ADMIN] + self::FILA)->json()['status']);
        self::assertSame('success', $this->painel('testar-email', $smtp)->json()['status'], $this->logs());
        $this->processarFila();
        self::assertSame([['qa@x.com'], ['qa@x.com']], array_column($this->recebido('smtp'), 'para'));
        $this->semVazamento();
    }

    /** Roda a fila como a rotina agendada, com todas as pendentes vencidas. Devolve os erros gravados. */
    private function processarFila(): string
    {
        $this->escrita()->exec("UPDATE comunicacao_mensagens SET proxima_tentativa_em = '2020-01-01 00:00:00' WHERE status = 'pendente'");
        $raiz = str_replace('\\', '/', CONN2FLOW_GESTOR_ROOT) . '/';
        $php = '$_SERVER["SERVER_NAME"]=$_SERVER["HTTP_HOST"]=' . var_export($this->app->host, true) . ';$_INDEX=["sistemas-dir"=>' . var_export($raiz, true) . '];'
            . 'require $_INDEX["sistemas-dir"]."config.php";$_GESTOR["logs-path"]=' . var_export($this->app->workspace . '/logs/', true) . ';'
            . 'foreach(["banco","gestor","log","comunicacao"] as $b) require_once $_INDEX["sistemas-dir"]."bibliotecas/$b.php";'
            . '$pdo=new PDO("sqlite:".$_BANCO["nome"]);$_GESTOR["comunicacao-fila-db"]=["consultar"=>fn($s)=>str_contains($s,"_LOCK(")?[["adquirida"=>1]]:$pdo->query($s)->fetchAll(PDO::FETCH_ASSOC),'
            . '"executar"=>fn($s)=>(int)$pdo->exec($s),"inserir"=>fn($s)=>false,"escapar"=>fn($v)=>str_replace("\'","\'\'",(string)$v),"disponivel"=>fn()=>true];'
            . 'echo json_encode(comunicacao_fila_processar());';
        $processo = proc_open([PHP_BINARY, '-r', $php], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos, null, array_diff_key(getenv(), $this->env()));
        $saida = (string)stream_get_contents($canos[1]) . stream_get_contents($canos[2]);
        proc_close($processo);
        self::assertSame(1, json_decode($saida, true)['processadas'] ?? null, $saida);
        $this->respostas[] = $saida;

        return implode("\n", array_column($this->app->consultar('SELECT erro_ultimo FROM comunicacao_mensagens'), 'erro_ultimo'));
    }

    public function testComunicacaoUsaAMesmaTravaENaoGravaPelaMetade(): void
    {
        $this->iniciar();
        $antes = file_get_contents($this->arquivoEnv);
        @unlink($this->arquivoEnv . '.lock');
        mkdir($this->arquivoEnv . '.lock');
        self::assertSame('Erro', $this->comunicacao('salvar', ['mail_redirect_to' => 'qa@x.com'] + self::FILA)->json()['status']);
        self::assertSame($antes, file_get_contents($this->arquivoEnv));
        $this->semVazamento();
    }

    /** REQ-382: as chaves e o token do PayPal global ficam onde estão. Nada os lê, altera ou apaga. */
    public function testPaypalGlobalFicaInerteESalvarOutraSecaoNaoOAltera(): void
    {
        $this->iniciar();
        $this->servidorComRede($this->servidorFalso('https'));
        $senha = ['reautenticacao_senha' => self::SENHA_ADMIN];
        $linhas = fn(): array => array_values(preg_grep('/^PAYPAL_/', file($this->arquivoEnv)));
        $gravadas = $linhas();
        self::assertCount(5, $gravadas, 'o cenário existe');
        $token = $this->guardarTokenPaypal();
        foreach (['admin-environment/', 'en/admin-environment/'] as $rota) {
            self::assertStringNotContainsStringIgnoringCase('paypal', $this->guardar($this->admin->get($rota))->html, $rota);
        }

        $secoes = [['site_name' => 'Outro'], ['email_from_name' => 'Remetente', 'email_pass' => $this->digitados[] = self::sintetico('troca')] + $senha,
            ['auth_jwt_grace_hours' => '12'], ['segredos_limpar' => ['TURNSTILE_SECRET_KEY']] + $senha, ['language_auto_detect' => 'true']];
        foreach ($secoes as $campos) {
            $salvo = $this->painel('salvar', $campos);
            self::assertSame([200, 'success'], [$salvo->status, $salvo->json()['status'] ?? null], json_encode(array_keys($campos)) . $salvo->html);
            self::assertSame([$gravadas, $token], [$linhas(), $this->tokenPaypal()], json_encode(array_keys($campos)));
        }

        // Página antiga ou pedido montado à mão.
        $antes = file_get_contents($this->arquivoEnv);
        foreach ([[['paypal_mode' => 'live'], 'FORMULARIO_INVALIDO'], [['paypal_client_id' => 'outra-conta'], 'FORMULARIO_INVALIDO'],
            [['paypal_secret' => 'x'], 'FORMULARIO_INVALIDO'], [['segredos_limpar' => ['PAYPAL_SECRET']], 'SEGREDO_INVALIDO']] as [$campos, $code]) {
            $recusa = $this->painel('salvar', $campos + $senha);
            self::assertSame([422, $code], [$recusa->status, $recusa->json()['code'] ?? null], json_encode($campos) . $recusa->html);
        }
        self::assertStringNotContainsString('"status":"success"', $this->painel('testar-paypal', ['paypal_client_id' => 'paypal-salvo', 'paypal_mode' => 'sandbox'])->html);
        self::assertSame([], $this->recebido('https'));
        self::assertSame([$antes, $token], [file_get_contents($this->arquivoEnv), $this->tokenPaypal()]);
        self::assertStringNotContainsString('TOKEN-ANTIGO', implode('', $this->respostas) . $this->logs());
        $this->semVazamento();
    }

    public function testOauthAprovadoSemConseguirGravarNaoAnunciaSucesso(): void
    {
        $this->iniciar();
        $this->servidorComRede($this->servidorFalso('https'));
        $antes = file_get_contents($this->arquivoEnv);
        @unlink($this->arquivoEnv . '.lock');
        mkdir($this->arquivoEnv . '.lock');
        $novo = $this->digitados[] = self::sintetico('oauth-falha');
        foreach ([['client_id' => self::GOOGLE_ID], ['client_id' => '777-novo.apps.googleusercontent.com', 'client_secret' => $novo, 'reautenticacao_senha' => self::SENHA_ADMIN]] as $i => $campos) {
            $falha = $this->painel('testar-oauth', ['provider' => 'google'] + $campos)->json();
            self::assertSame(['error', 'save'], [$falha['status'], $falha['code']]);
            self::assertCount($i + 1, $this->recebido('https'), 'o provedor aprovou; só a gravação falhou');
        }
        self::assertSame($antes, file_get_contents($this->arquivoEnv));
        self::assertStringContainsString('falhou-ao-gravar:trocou OAUTH_GOOGLE_CLIENT_SECRET', $this->app->log('ambiente-segredos'));
        $this->semVazamento();
    }

    /** Comparação e envio leem o mesmo lugar: o corpo do POST. Pela URL o destino não vale para nenhum dos dois. */
    public function testDestinoDoTesteDeEmailNaoValePelaUrl(): void
    {
        $this->iniciar();
        $porta = $this->servidorFalso('smtp');
        $this->ajustarEnv(['EMAIL_HOST' => '127.0.0.1', 'EMAIL_PORT' => $porta]);
        $this->servidorComRede();
        $corpo = ['email_port' => $porta, 'email_user' => 'conta@salvo.invalid', 'email_secure' => 'none', 'email_from' => 'de@salvo.invalid', 'email_from_name' => 'De'];
        $url = fn(string $host, array $campos) => $this->guardar($this->admin->ajax('admin-environment/?email_host=' . $host, 'testar-email', $campos, $this->csrf));

        self::assertSame('SEGREDO_OBRIGATORIO', $url('127.0.0.1', ['email_pass' => ''] + $corpo)->json()['code'], 'comparação');
        $digitada = $this->digitados[] = self::sintetico('digitada');
        $url('127.0.0.1', ['email_pass' => $digitada] + $corpo);
        self::assertSame([], $this->recebido('smtp'), 'envio');
        self::assertSame('success', $url('coletor.invalid', ['email_pass' => '', 'email_host' => '127.0.0.1'] + $corpo)->json()['status']);
        self::assertCount(1, $this->recebido('smtp'));
        $this->semVazamento();
    }

    /** Sem a linha ativa, `gestor_acesso()` sozinho aceitaria o acesso comum ao módulo. */
    public function testOperacaoDesativadaOuSoEmOutroIdiomaRecusa(): void
    {
        $this->iniciar();
        $antes = file_get_contents($this->arquivoEnv);
        foreach (["UPDATE modulos_operacoes SET status = 'I' WHERE id = 'gerenciar-segredos-ambiente'",
            "UPDATE modulos_operacoes SET status = 'A' WHERE id = 'gerenciar-segredos-ambiente' AND language = 'en'"] as $sql) {
            $this->escrita()->exec($sql);
            $recusa = $this->painel('salvar', ['turnstile_secret_key' => 'novo', 'reautenticacao_senha' => self::SENHA_ADMIN]);
            self::assertSame([403, 'FORBIDDEN'], [$recusa->status, $recusa->json()['code']], $sql);
        }
        self::assertSame($antes, file_get_contents($this->arquivoEnv));
        $this->semVazamento();
    }

    public function testEnvSemPortaVale587NaComparacaoDoDestino(): void
    {
        $this->iniciar(['EMAIL_PORT' => null]);
        self::assertSame('success', $this->painel('salvar', $this->telaVazia())->json()['status']);
        $this->ajustarEnv(['EMAIL_PORT' => null]);
        self::assertSame('REAUTH_REQUIRED', $this->painel('salvar', ['email_port' => '2525'] + $this->telaVazia())->json()['code']);
        $this->semVazamento();
    }

    private const FILA = ['modo' => 'hibrido', 'rate_limit' => '33', 'max_tentativas' => '3', 'retencao_dias' => '30'];

    private function comunicacao(string $opcao, array $campos = []): CadastroHttpResposta
    {
        if ($opcao === 'salvar') {
            $html = html_entity_decode($this->guardar($this->admin->get('admin-comunicacao/'))->html, ENT_QUOTES);
            $campos += ['versao' => preg_match('/"versao":"([0-9a-f]{64})"/', $html, $m) ? $m[1] : ''];
        }

        return $this->guardar($this->admin->ajax('admin-comunicacao/', $opcao, $campos, $this->csrf));
    }

    /** Segredos sem campo na tela, que também não podem aparecer. */
    private function outrosSegredos(): array
    {
        $outros = ['DB_PASSWORD' => self::sintetico('banco'), 'OPENSSL_PASSWORD' => self::sintetico('openssl')];
        array_push($this->digitados, ...array_values($outros));

        return $outros;
    }

    /** Grava o token como a biblioteca fazia antes da REQ-382, nos dois idiomas. */
    private function guardarTokenPaypal(): array
    {
        $banco = $this->escrita();
        foreach (['paypal-access-token' => 'TOKEN-ANTIGO', 'paypal-token-expires-at' => (string)(time() + 30000), 'paypal-token-data' => '{"access_token":"TOKEN-ANTIGO"}'] as $id => $valor) {
            $grava = $banco->prepare("UPDATE variaveis SET valor = ? WHERE modulo = 'admin-environment' AND id = ?");
            $grava->execute([$valor, $id]);
            self::assertSame(2, $grava->rowCount(), $id . ' em pt-br e en');
        }

        return $this->tokenPaypal();
    }

    /** @return array<string,string[]> id => valores distintos entre os idiomas */
    private function tokenPaypal(): array
    {
        $valores = [];
        foreach ($this->app->consultar("SELECT DISTINCT id, valor FROM variaveis WHERE modulo = 'admin-environment'
            AND id IN ('paypal-access-token', 'paypal-token-expires-at', 'paypal-token-data') ORDER BY id, valor") as $linha) $valores[$linha['id']][] = $linha['valor'];

        return $valores;
    }

    private static function sintetico(string $nome): string
    {
        return 'SEG-SINT-' . $nome . '-' . bin2hex(random_bytes(8));
    }

    private function iniciar(array $env = []): void
    {
        $gravados = [];
        foreach (ambiente_segredos_catalogo() as $campo => $chave) $gravados[$chave] = $this->segredos[$campo];
        $this->app = CadastroHttpIsolado::iniciar($env + $gravados + [
            'APP_ENV' => 'development', 'SITE_NAME' => 'Antes',
            'EMAIL_HOST' => 'smtp.salvo.invalid', 'EMAIL_PORT' => '587', 'EMAIL_USER' => 'conta@salvo.invalid', 'EMAIL_SECURE' => 'none',
            // REQ-382: seção global antiga, que continua gravada e não é mais lida.
            'PAYPAL_CLIENT_ID' => 'paypal-salvo', 'PAYPAL_SECRET' => $this->digitados[] = self::sintetico('paypal'), 'PAYPAL_MODE' => 'sandbox',
            'PAYPAL_DEFAULT' => 'padrao', 'PAYPAL_WEBHOOK_ID' => 'wh-salvo',
            'TURNSTILE_SITE_KEY' => 'turnstile-salvo', 'USUARIO_RECAPTCHA_SITE' => 'v3-salvo', 'USUARIO_RECAPTCHA_V2_SITE' => 'v2-salvo',
            'OAUTH_GOOGLE_CLIENT_ID' => self::GOOGLE_ID, 'OAUTH_META_APP_ID' => '1234567890',
        ], self::preparar(...));
        $this->arquivoEnv = str_replace('\\', '/', CONN2FLOW_GESTOR_ROOT) . '/autenticacoes/' . $this->app->host . '/.env';
        $this->admin = $this->app->visitante('203.0.113.1');
        $this->entrar();
    }

    private function entrar(): void
    {
        $this->admin->cookies = [];
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA_ADMIN] + $formulario);
        $painel = $this->guardar($this->admin->get('admin-environment/'));
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
        self::assertNotSame('', $this->csrf);
    }

    private static function preparar(PDO $banco): void
    {
        $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA_ADMIN, PASSWORD_DEFAULT)]);
        CadastroHttpIsolado::recursosPendentes($banco, 'admin-environment');
    }

    /** O que a tela envia nos campos de segredo quando ninguém mexe neles, mais os vizinhos de cada aba. */
    private function telaVazia(): array
    {
        return array_fill_keys(array_keys($this->segredos), '') + [
            'email_host' => 'smtp.salvo.invalid', 'email_port' => '587', 'email_user' => 'conta@salvo.invalid', 'email_secure' => 'none',
            'oauth_google_client_id' => self::GOOGLE_ID,
        ];
    }

    private function painel(string $opcao, array $campos = [], string $metodo = 'POST'): CadastroHttpResposta
    {
        return AmbienteFormulario::confirmando($campos, fn($campos) => $this->guardar($this->admin->ajax('admin-environment/', $opcao, $this->comVersao($opcao, $campos), $this->csrf, $metodo)));
    }

    /** REQ-407: a declaração do que mudou e a versão da tela, lidas agora. */
    private function comVersao(string $opcao, array $campos): array
    {
        if (!in_array($opcao, ['salvar', 'testar-oauth'], true)) return $campos;
        $versoes = AmbienteFormulario::versoes($this->guardar($this->admin->get('admin-environment/'))->html);

        return $opcao === 'salvar' ? AmbienteFormulario::salvar($campos, $versoes) : $campos + ['versao' => $versoes['usuario']];
    }

    /** REQ-407: mudar o redirecionamento pergunta antes; aqui a pessoa confirma. */
    private function confirmado(string $tela, array $campos): array
    {
        $pergunta = $this->$tela('salvar', $campos)->json();
        self::assertSame('REDIRECIONAMENTO_CONFIRMAR', $pergunta['code'] ?? null, json_encode($pergunta));

        return $this->$tela('salvar', $campos + ['redirecionamento_confirmacao' => $pergunta['confirmacao']])->json();
    }

    private function guardar(CadastroHttpResposta $resposta): CadastroHttpResposta
    {
        $this->respostas[] = $resposta->html . implode("\n", $resposta->cabecalhos);

        return $resposta;
    }

    private function env(): array
    {
        return Dotenv\Dotenv::parse((string)file_get_contents($this->arquivoEnv));
    }

    private function ajustarEnv(array $alteracoes): void
    {
        $this->app->env($alteracoes);
    }

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    private function logs(): string
    {
        $arquivos = array_merge(glob($this->app->workspace . '/logs/*') ?: [], [$this->app->workspace . '/servidor.log', $this->app->workspace . '/rede.log']);

        return implode('', array_map(static fn($arquivo) => (string)@file_get_contents($arquivo), $arquivos));
    }

    /** @param string[] $onde Lugares conferidos; o padrão é todos. */
    private function semVazamento(array $onde = ['respostas', 'logs', 'banco']): void
    {
        $lugares = ['respostas' => implode("\n", $this->respostas), 'logs' => $this->logs(), 'banco' => (string)file_get_contents($this->app->banco()) . (string)@file_get_contents($this->app->banco() . '-wal')];
        $lugares = array_intersect_key($lugares, array_flip($onde));
        foreach (array_merge(array_values($this->segredos), $this->digitados, ['SEG-SINT-token-de-acesso']) as $segredo) {
            // O miolo sem caractere especial pega qualquer outra codificação do valor inteiro (JSON, print_r).
            foreach ([$segredo, strtok($segredo, ' '), base64_encode($segredo), rawurlencode($segredo), htmlspecialchars($segredo, ENT_QUOTES)] as $forma) {
                foreach ($lugares as $lugar => $texto) self::assertFalse(str_contains($texto, $forma), "segredo em $lugar: " . substr($segredo, 0, 24));
            }
        }
        self::assertDoesNotMatchRegularExpression('/PHP (Fatal|Parse|Warning)/', $this->app->log('servidor') . (string)@file_get_contents($this->app->workspace . '/rede.log'));
    }

    // ===== Servidores falsos

    private function servidorFalso(string $modo): string
    {
        if ($this->pasta === '') {
            $this->pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-segredos-' . bin2hex(random_bytes(6));
            mkdir($this->pasta, 0700);
        }
        if ($modo === 'https') $this->certificado();
        $this->processo([PHP_BINARY, dirname(__DIR__) . '/Fixtures/SegredosServidorFalso.php', $modo, $this->pasta], getenv(), $this->pasta . "/$modo.log");
        for ($i = 0; $i < 100 && !is_file("$this->pasta/$modo.porta"); $i++) usleep(50000);

        return (string)file_get_contents("$this->pasta/$modo.porta");
    }

    private function certificado(): void
    {
        file_put_contents($this->pasta . '/ssl.cnf', "[req]\ndistinguished_name=dn\n[dn]\n[ext]\nbasicConstraints=critical,CA:TRUE\n"
            . "keyUsage=critical,digitalSignature,keyCertSign\nsubjectKeyIdentifier=hash\n"
            . "subjectAltName=DNS:api-m.sandbox.paypal.com,DNS:challenges.cloudflare.com,DNS:www.google.com,DNS:oauth2.googleapis.com,DNS:graph.facebook.com\n");
        $config = ['config' => $this->pasta . '/ssl.cnf', 'digest_alg' => 'sha256', 'x509_extensions' => 'ext', 'private_key_bits' => 2048];
        $chave = openssl_pkey_new($config);
        $certificado = openssl_csr_sign(openssl_csr_new(['commonName' => 'falso.invalid'], $chave, $config), null, $chave, 2, $config);
        openssl_x509_export($certificado, $publico);
        openssl_pkey_export($chave, $privado, null, $config);
        file_put_contents($this->pasta . '/tls.pem', $publico . $privado);
    }

    /** Segundo `php -S` sobre a mesma instalação, com a rede liberada; HTTPS só pelo proxy falso. */
    private function servidorComRede(string $proxy = '9'): void
    {
        $reserva = stream_socket_server('tcp://127.0.0.1:0');
        $porta = (int)substr(strrchr((string)stream_socket_get_name($reserva, false), ':'), 1);
        fclose($reserva);
        $ambiente = array_diff_key(getenv(), $this->env(), array_flip(['DB_HOST', 'DB_USERNAME', 'DB_PASSWORD', 'DEMO_MODE', 'https_proxy', 'no_proxy', 'NO_PROXY']));
        $ambiente = ['C2F_CADASTRO_HOST' => $this->app->host, 'C2F_CADASTRO_WORKSPACE' => $this->app->workspace,
            'HTTPS_PROXY' => 'http://127.0.0.1:' . $proxy] + $ambiente;
        // Sem opcache: no Windows o cache é dividido com o servidor principal, compilado com outro `disable_functions`.
        $this->processo([PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=', '-d', 'disable_functions=mail',
            '-d', 'curl.cainfo=' . $this->pasta . '/tls.pem', '-S', '127.0.0.1:' . $porta, dirname(__DIR__) . '/Fixtures/SegredosRouterComRede.php'],
            $ambiente, $this->app->workspace . '/rede.log');
        for ($i = 0; $i < 100; $i++) {
            if ($conexao = @stream_socket_client('tcp://127.0.0.1:' . $porta, $codigo, $mensagem, 0.2)) {
                fclose($conexao);
                break;
            }
            usleep(50000);
        }
        $cookies = $this->admin->cookies;
        $this->admin = new CadastroHttpVisitante($this->app->host, $porta, '203.0.113.1');
        $this->admin->cookies = $cookies;
    }

    private function processo(array $comando, array $ambiente, string $log): void
    {
        $processo = proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null, $ambiente);
        self::assertIsResource($processo);
        fclose($pipes[0]);
        $this->processos[] = $processo;
    }

    private function recebido(string $modo): array
    {
        return array_map(static fn($linha) => json_decode($linha, true), @file("$this->pasta/$modo.jsonl", FILE_IGNORE_NEW_LINES) ?: []);
    }
}

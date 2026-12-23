<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-385 / BATCH-395: proteções do convite e da reautenticação, por HTTP no Core real.
 *
 * Cobre o que a revisão independente mostrou que uma regressão removeria em silêncio.
 */
final class CadastroConviteProtecoesReq385Test extends TestCase
{
    private const SENHA = 'SenhaForteReq385!';
    private const SENHA_ADMIN = 'OperadorReq385!';
    private const AUTORIZACAO = "SELECT COUNT(*) AS total FROM sessoes_variaveis WHERE variavel = 'usuario-autorizacao-provisoria'";
    private ?CadastroHttpIsolado $app = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    // ===== Reautenticação

    /** Sessão autorizada por uma conta comum + cookie de login furtado do administrador. */
    public function testAutorizacaoDeOutraContaNaoReautenticaNemNaAreaRestrita(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $atacante = $this->convidado($this->gerar($admin, $csrf), '198.51.100.3');
        self::assertStringEndsWith('/dashboard/', $atacante->cadastrar($this->pessoa('atacante'), 'signup-invite/')->local);

        self::assertStringContainsString('restrict-area/', $atacante->get('perfil-usuario/?mudar-nome=sim')->html, 'sem senha, o modal pede a área restrita');
        self::assertStringEndsWith('/perfil-usuario/?mudar-nome=sim', $this->areaRestrita($atacante, self::SENHA)->local);
        // O fluxo legítimo segue inteiro: autorizado, muda o próprio nome.
        self::assertStringNotContainsString('restrict-area/', $atacante->get('perfil-usuario/?mudar-nome=sim')->html);
        $this->areaRestrita($atacante, self::SENHA);

        $furto = $this->app->visitante('198.51.100.3');
        $furto->cookies = $atacante->cookies;
        $login = $this->cookieLogin($admin);
        self::assertNotSame($admin->cookies[$login], $atacante->cookies[$login]);
        $furto->cookies[$login] = $admin->cookies[$login];

        $painel = $furto->get('admin-environment/');
        self::assertSame(200, $painel->status, 'o cookie furtado abre o painel; é a senha que falta');
        self::assertSame(2, $this->total(self::AUTORIZACAO), 'a do administrador, na sessão dele, e a do atacante, na sessão usada no furto');
        $gerar = $furto->ajax('admin-environment/', 'convite-gerar', ['prazo' => '30d', 'geracao_esperada' => '1'], $painel->csrf());
        self::assertSame([403, 'REAUTH_REQUIRED'], [$gerar->status, $gerar->json()['code']]);
        self::assertSame(1, $this->total('SELECT COUNT(*) AS total FROM cadastro_convites'));
        self::assertSame(1, $this->total(self::AUTORIZACAO), 'a autorização alheia é descartada');

        // Mesma regra nos consumidores antigos da autorização: modal e gravação do perfil.
        $this->areaRestrita($atacante, self::SENHA);
        self::assertStringContainsString('restrict-area/', $furto->get('perfil-usuario/?mudar-nome=sim')->html);
        $this->areaRestrita($atacante, self::SENHA);
        $antes = $this->nomes();
        $this->mudarNome($furto, 'Nome Invadido');
        self::assertSame($antes, $this->nomes());
        $this->semErroPhp();
    }

    public function testAreaRestritaAutorizaOProprioLoginInclusiveNoConvite(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $this->areaRestrita($admin, self::SENHA_ADMIN);
        $gerar = $admin->ajax('admin-environment/', 'convite-gerar', ['prazo' => '1h', 'geracao_esperada' => '0'], $csrf);
        self::assertSame(200, $gerar->status, $gerar->html);
        $this->mudarNome($admin, 'Nome Autorizado');
        self::assertContains('Nome Autorizado', $this->nomes());
        self::assertSame(0, $this->total(self::AUTORIZACAO), 'gravar o perfil consome a autorização');
        $this->semErroPhp();
    }

    public function testSaidaETrocaDeContaApagamAAutorizacao(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $this->gerar($admin, $csrf);
        self::assertSame(1, $this->total(self::AUTORIZACAO));

        // Entrar de novo na mesma sessão, sem sair, troca o login.
        [$admin, $csrf] = $this->entrar('203.0.113.1', $admin);
        self::assertSame(0, $this->total(self::AUTORIZACAO));
        self::assertSame('REAUTH_REQUIRED', $admin->ajax('admin-environment/', 'convite-gerar', ['prazo' => '1h', 'geracao_esperada' => '1'], $csrf)->json()['code']);

        $this->gerar($admin, $csrf);
        self::assertSame(1, $this->total(self::AUTORIZACAO));
        $admin->get('signout/');
        self::assertSame(0, $this->total(self::AUTORIZACAO));
        $this->semErroPhp();
    }

    /** Mesma conta, outro login: quem só tem o cookie de um login não herda a senha digitada no outro. */
    public function testAutorizacaoNaoPassaParaOutroLoginDaMesmaConta(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        [$outro] = $this->entrar('203.0.113.2');
        $this->gerar($admin, $csrf);

        $mistura = $this->app->visitante('203.0.113.1');
        $mistura->cookies = $admin->cookies;
        $login = $this->cookieLogin($admin);
        $mistura->cookies[$login] = $outro->cookies[$login];
        $painel = $mistura->get('admin-environment/');
        self::assertSame(200, $painel->status);
        $gerar = $mistura->ajax('admin-environment/', 'convite-gerar', ['prazo' => '30d', 'geracao_esperada' => '1'], $painel->csrf());
        self::assertSame([403, 'REAUTH_REQUIRED'], [$gerar->status, $gerar->json()['code']]);
        $this->semErroPhp();
    }

    public function testSenhaErradaTemLimiteEEncerraASessao(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $codigos = [];
        for ($i = 1; $i <= 3; $i++) $codigos[] = $this->gerarBruto($admin, $csrf, 'errada' . $i)->json()['code'];
        self::assertSame(['REAUTH_INVALID', 'REAUTH_INVALID', 'REAUTH_BLOCKED'], $codigos);
        self::assertSame(0, $this->total('SELECT COUNT(*) AS total FROM usuarios_tokens'), 'o login foi encerrado no servidor');
        self::assertNotSame(200, $admin->get('admin-environment/')->status);

        // Tentativas em paralelo: a que passa do limite não é aceita nem com a senha certa.
        [$admin, $csrf] = $this->entrar('203.0.113.2');
        $this->escrita()->exec('UPDATE usuarios_tokens SET senha_incorreta_tentativas = 3');
        self::assertSame('REAUTH_BLOCKED', $this->gerarBruto($admin, $csrf, self::SENHA_ADMIN)->json()['code']);
        self::assertSame(0, $this->total('SELECT COUNT(*) AS total FROM usuarios_tokens'));
        self::assertSame(0, $this->total('SELECT COUNT(*) AS total FROM cadastro_convites'));
        $this->semErroPhp();
    }

    public function testContaSemSenhaLocalNaoReautentica(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        foreach (['', 'sem-senha-local'] as $hash) {
            $this->escrita()->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([$hash]);
            foreach ([null, '', 'qualquer'] as $senha) {
                $resposta = $this->gerarBruto($admin, $csrf, $senha);
                self::assertSame([403, 'REAUTH_UNAVAILABLE'], [$resposta->status, $resposta->json()['code']]);
            }
        }
        self::assertSame(0, $this->total('SELECT COUNT(*) AS total FROM cadastro_convites'));
        $this->semErroPhp();
    }

    /** Login persistente antigo: a mesma requisição que renova o token já confirma a senha (BATCH-401, achado 2). */
    public function testPrimeiraConfirmacaoDeSenhaValeNaRequisicaoQueRenovaOLogin(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        [$outro] = $this->entrar('203.0.113.2');
        $login = $this->cookieLogin($admin);
        $antigo = $admin->cookies[$login];
        $this->envelhecerLogins();
        // O outro login renova antes, na sessão dele: renovar dentro da mistura apagaria a autorização por outro motivo.
        self::assertSame(200, $outro->get('admin-environment/')->status);

        self::assertSame(200, $this->gerarBruto($admin, $csrf, self::SENHA_ADMIN)->status, $this->app->log('servidor'));
        self::assertNotSame($antigo, $admin->cookies[$login], 'o login foi renovado nesta requisição');
        self::assertSame(2, $this->total('SELECT COUNT(*) AS total FROM usuarios_tokens'), 'um token por login, sem sobra');
        self::assertSame(200, $this->gerarBruto($admin, $csrf, null)->status, 'a autorização acompanha o token novo');

        // A autorização continua presa ao login que a obteve: nem outro login da mesma conta, nem o cookie antigo.
        $mistura = $this->app->visitante('203.0.113.1');
        $mistura->cookies = [$login => $outro->cookies[$login]] + $admin->cookies;
        self::assertSame(200, $mistura->get('admin-environment/')->status);
        self::assertSame('REAUTH_REQUIRED', $this->gerarBruto($mistura, $csrf, null)->json()['code']);
        $velho = $this->app->visitante('203.0.113.1');
        $velho->cookies = [$login => $antigo] + $admin->cookies;
        self::assertNotSame(200, $this->gerarBruto($velho, $csrf, self::SENHA_ADMIN)->status);
        $this->semErroPhp();
    }

    public function testRenovacaoNaoHerdaAutorizacaoEContaErrosNoTokenNovo(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        self::assertSame(200, $this->gerarBruto($admin, $csrf, self::SENHA_ADMIN)->status);
        $this->envelhecerLogins();

        self::assertSame('REAUTH_REQUIRED', $this->gerarBruto($admin, $csrf, null)->json()['code'], 'login novo pede a senha de novo');
        $this->envelhecerLogins();
        self::assertSame('REAUTH_INVALID', $this->gerarBruto($admin, $csrf, 'errada')->json()['code']);
        self::assertSame(1, $this->total('SELECT senha_incorreta_tentativas AS total FROM usuarios_tokens'));
        $this->semErroPhp();
    }

    /** O token emitido na renovação cai junto quando a mesma requisição é recusada por sequestro. */
    public function testRenovacaoRecusadaPorSequestroNaoDeixaTokenNovo(): void
    {
        $this->iniciar();
        [$admin] = $this->entrar('203.0.113.1');
        $this->envelhecerLogins();
        // O dono entrou por outro navegador: a fixture usa sempre o mesmo User-Agent.
        self::assertSame(1, $this->escrita()->exec("UPDATE sessoes_variaveis SET valor = '\"Navegador do dono\"' WHERE variavel = 'client_user_agent'"));

        self::assertNotSame(200, $admin->get('admin-environment/')->status);
        self::assertSame(0, $this->total('SELECT COUNT(*) AS total FROM usuarios_tokens'));
        $this->semErroPhp();
    }

    /** Só o relógio é simulado: login persistente criado há três dias. */
    private function envelhecerLogins(): void
    {
        $this->escrita()->exec('UPDATE usuarios_tokens SET expiration = ' . (time() + 900000) . ", data_criacao = datetime('now', '-3 days')");
    }

    public function testRevogarExigeSenhaEConsultasExigemPost(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $this->gerar($admin, $csrf);
        [$outra, $csrfOutra] = $this->entrar('203.0.113.2');

        foreach ([null, 'errada'] as $senha) {
            $revogar = $outra->ajax('admin-environment/', 'convite-revogar', array_filter(['geracao_esperada' => '1', 'reautenticacao_senha' => $senha]), $csrfOutra);
            self::assertSame([403, $senha === null ? 'REAUTH_REQUIRED' : 'REAUTH_INVALID'], [$revogar->status, $revogar->json()['code']]);
        }
        self::assertSame(1, $this->total("SELECT COUNT(*) AS total FROM cadastro_convites WHERE vigente = 1 AND estado = 'ativo'"));

        foreach (['convite-estado', 'convite-previa', 'convite-gerar', 'convite-revogar'] as $opcao) {
            $get = $admin->ajax('admin-environment/', $opcao, ['prazo' => '24h', 'geracao_esperada' => '1'], $csrf, 'GET');
            self::assertSame([405, 'METHOD_NOT_ALLOWED'], [$get->status, $get->json()['code']], $opcao);
        }
        self::assertSame(1, $this->total('SELECT COUNT(*) AS total FROM cadastro_convites'));
        $this->semErroPhp();
    }

    // ===== Escritor

    public function testConviteIgnoraPlanoElegivelEHooksComerciais(): void
    {
        $this->iniciar(['SIGNUP_PUBLIC_ENABLED' => 'true', 'SIGNUP_PLANOS_PERMITIDOS' => 'plano-teste'], static function (PDO $banco, string $workspace): void {
            $perfil = $banco->query("SELECT * FROM usuarios_perfis WHERE id = 'consumidores' AND language = 'pt-br'")->fetch(PDO::FETCH_ASSOC);
            unset($perfil['id_usuarios_perfis']);
            self::inserir($banco, 'usuarios_perfis', ['id' => 'plano-teste', 'nome' => 'Plano teste', 'padrao' => null] + $perfil);

            $php = "<?php\nfunction req385_sentinela(\$evento){ file_put_contents(" . var_export($workspace . '/hooks.txt', true) . ", \$evento.\"\\n\", FILE_APPEND); }\n";
            foreach (['signup.start' => 'action', 'signup.banco' => 'action', 'signup.pos_banco' => 'action', 'signup.end' => 'action',
                'signup.email' => 'filter', 'signup.redirect' => 'filter', 'signup.planos-permitidos' => 'filter'] as $evento => $tipo) {
                $funcao = 'req385_' . preg_replace('/\W/', '_', $evento);
                $php .= "function $funcao(...\$a){ req385_sentinela('$evento'); return " . ($evento === 'signup.redirect' ? "'funil-comercial/'" : '$a[0] ?? null') . "; }\n";
                self::inserir($banco, 'hooks', ['modulo' => 'perfil-usuario', 'namespace' => 'perfil-usuario', 'evento' => $evento, 'callback' => $funcao,
                    'tipo' => $tipo, 'prioridade' => 10, 'habilitado' => 1, 'projeto' => 1, 'status' => 'A']);
            }
            file_put_contents($workspace . '/preludio.php', $php);
        });
        $chamados = fn(): array => array_values(array_unique(array_filter(explode("\n", (string)@file_get_contents($this->app->workspace . '/hooks.txt')))));

        // Controle: no cadastro nativo os sentinelas são chamados e o plano vale.
        $nativo = $this->app->visitante('198.51.100.10')->cadastrar(['plano' => 'plano-teste'] + $this->pessoa('nativo'));
        self::assertStringEndsWith('/funil-comercial/', $nativo->local, $nativo->html . $this->app->log('servidor'));
        self::assertSame('plano-teste', $this->perfil('nativo'));
        foreach (['signup.start', 'signup.banco', 'signup.email', 'signup.redirect', 'signup.pos_banco'] as $evento) self::assertContains($evento, $chamados());

        unlink($this->app->workspace . '/hooks.txt');
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $convidado = $this->convidado($this->gerar($admin, $csrf), '198.51.100.11');
        $resposta = $convidado->cadastrar(['plano' => 'plano-teste'] + $this->pessoa('convidado'), 'signup-invite/');
        self::assertStringEndsWith('/dashboard/', $resposta->local);
        self::assertSame('consumidores', $this->perfil('convidado'));
        self::assertSame([], $chamados(), 'nenhum hook signup.* no convite');
        $this->semErroPhp();
    }

    public function testTetoDeCadastrosPorIp(): void
    {
        $this->iniciar(['ACESSOS_MAXIMO_CADASTROS_SIGNUP_CONVITE' => '2', 'ACESSOS_MAXIMO_CADASTROS_SIMPLES_SIGNUP_CONVITE' => '1']);
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $token = $this->gerar($admin, $csrf);
        // A aba aberta antes do limite também não passa.
        $aberta = $this->convidado($token, '198.51.100.20');
        $campos = $aberta->get('signup-invite/')->campos('_gestor-form-signup');
        foreach (['um', 'dois'] as $nome) {
            self::assertStringEndsWith('/dashboard/', $this->convidado($token, '198.51.100.20')->cadastrar($this->pessoa($nome), 'signup-invite/')->local);
        }

        self::assertSame('', $aberta->post('signup-invite/', $this->pessoa('tres') + $campos)->local);
        self::assertSame(['_gestor-signup' => '1'], array_intersect_key($campos, ['_gestor-signup' => 1]));
        self::assertArrayNotHasKey('nome', $aberta->get('signup-invite/')->campos('_gestor-form-signup'), 'os campos somem com o limite atingido');
        self::assertSame(2, $this->total("SELECT COUNT(*) AS total FROM usuarios WHERE email LIKE '%@example.invalid'"));
        self::assertStringEndsWith('/dashboard/', $this->convidado($token, '198.51.100.21')->cadastrar($this->pessoa('outro-ip'), 'signup-invite/')->local);
        $this->semErroPhp();
    }

    public function testCaptchaPassaASerExigidoDepoisDosPrimeirosCadastros(): void
    {
        $this->iniciar(['CAPTCHA_PROVIDER' => 'google-recaptcha', 'USUARIO_RECAPTCHA_ACTIVE' => 'true', 'USUARIO_RECAPTCHA_SITE' => 'site-teste',
            'USUARIO_RECAPTCHA_SERVER' => '', 'ACESSOS_MAXIMO_CADASTROS_SIMPLES_SIGNUP_CONVITE' => '2']);
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $token = $this->gerar($admin, $csrf);
        foreach (['um', 'dois'] as $nome) {
            $pessoa = $this->convidado($token, '198.51.100.30');
            self::assertStringNotContainsString('recaptcha/api.js', $pessoa->get('signup-invite/')->html);
            self::assertStringEndsWith('/dashboard/', $pessoa->cadastrar($this->pessoa($nome), 'signup-invite/')->local);
        }

        $terceira = $this->convidado($token, '198.51.100.30');
        self::assertStringContainsString('recaptcha/api.js', $terceira->get('signup-invite/')->html);
        self::assertStringEndsWith('/signup-invite/', $terceira->cadastrar($this->pessoa('tres'), 'signup-invite/')->local, 'sem o token do CAPTCHA, volta ao formulário');
        self::assertSame(2, $this->total("SELECT COUNT(*) AS total FROM usuarios WHERE email LIKE '%@example.invalid'"));
        $this->semErroPhp();
    }

    /** O contexto vale um cadastro: concluído, a mesma sessão precisa abrir o link de novo. */
    public function testContextoSaiDaSessaoAoConcluir(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $token = $this->gerar($admin, $csrf);
        $pessoa = $this->convidado($token, '198.51.100.40');
        self::assertSame(1, $this->total("SELECT COUNT(*) AS total FROM sessoes_variaveis WHERE variavel = 'cadastro-convite'"));
        $pessoa->cadastrar($this->pessoa('uma'), 'signup-invite/');
        self::assertSame(0, $this->total("SELECT COUNT(*) AS total FROM sessoes_variaveis WHERE variavel = 'cadastro-convite'"));

        unset($pessoa->cookies[$this->cookieLogin($pessoa)]);
        self::assertSame([], $pessoa->get('signup-invite/')->campos('_gestor-form-signup'));
        $this->semErroPhp();
    }

    /** Entre a primeira conferência e a trava, outra pessoa pode ter usado o e-mail ou o perfil pode ter mudado. */
    public function testEmailEPerfilSaoReconferidosSobATrava(): void
    {
        // O escritor da trava roda no fim de uma visita comum, com o módulo e a sessão reais já carregados.
        $this->iniciar([], static function (PDO $banco, string $workspace): void {
            file_put_contents($workspace . '/preludio.php', '<?php
if (isset($_GET["prova_perfil"])) register_shutdown_function(static function () use ($workspace) {
    global $_GESTOR;
    $_GESTOR["opcao"] = "cadastro-convite";
    $perfil = perfil_usuario_signup_perfil_padrao() + (int)$_GET["prova_perfil"];
    $campos = [["id_usuarios_perfis", $perfil], ["nome", "Prova"], ["id", "prova"], ["usuario", $_GET["email"]], ["email", $_GET["email"]], ["status", "A"], ["versao", "1"],
        ["data_criacao", "NOW()", true], ["data_modificacao", "NOW()", true]];
    file_put_contents($workspace . "/trava.json", json_encode(perfil_usuario_convite_inserir(gestor_sessao_variavel(CADASTRO_CONVITE_SESSAO), $campos, $perfil)));
});
');
        });
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $token = $this->gerar($admin, $csrf);
        $this->convidado($token, '198.51.100.50')->cadastrar($this->pessoa('primeira'), 'signup-invite/');
        $pessoa = $this->convidado($token, '198.51.100.51');
        $provar = function (string $email, int $perfil) use ($pessoa): array {
            $pessoa->get('signup-invite/?' . http_build_query(['prova_perfil' => $perfil, 'email' => $email, 'nome' => 'Prova']));
            $resultado = json_decode((string)file_get_contents($this->app->workspace . '/trava.json'), true);

            return [$resultado['code'], $resultado['motivo'] ?? null,
                $this->total("SELECT COUNT(*) AS total FROM usuarios WHERE email LIKE '%@example.invalid'"), $this->total('SELECT concluidos AS total FROM cadastro_convites')];
        };

        self::assertSame(['CADASTRO_RECUSADO', 'email-repetido', 1, 1], $provar('primeira@example.invalid', 0));
        self::assertSame(['CADASTRO_RECUSADO', 'perfil-invalido', 1, 1], $provar('nova@example.invalid', 1));
        self::assertSame(['OK', null, 2, 2], $provar('nova@example.invalid', 0));
        $this->semErroPhp();
    }

    // ===== Troca do link e página

    public function testTrocaExigePostECsrfDaSessao(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $token = $this->gerar($admin, $csrf);
        $visitante = $this->app->visitante('198.51.100.60');
        $csrfVisitante = $visitante->get('signup-invite/')->csrf();

        foreach (['', 'errado', $csrf] as $invalido) {
            $resposta = $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $invalido);
            self::assertSame(403, $resposta->status);
            self::assertNotSame('', $resposta->cabecalho('X-Gestor-Csrf-Error'));
        }
        $get = $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $csrfVisitante, 'GET');
        self::assertSame([405, 'METHOD_NOT_ALLOWED', 'POST'], [$get->status, $get->json()['code'], $get->cabecalho('Allow')]);
        self::assertSame(0, $this->total("SELECT COUNT(*) AS total FROM sessoes_variaveis WHERE variavel = 'cadastro-convite'"));
        self::assertSame(200, $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $csrfVisitante)->status);
        $this->semErroPhp();
    }

    /** O segredo sai da URL antes de qualquer script, com ou sem convite já validado, e com CAPTCHA de terceiro. */
    public function testScriptDoFragmentoAbreOHead(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $this->app->env(['CAPTCHA_PROVIDER' => 'cloudflare-turnstile', 'TURNSTILE_SITE_KEY' => 'x', 'TURNSTILE_SECRET_KEY' => 'y']);
        $visitante = $this->app->visitante('198.51.100.70');
        $sem = $visitante->get('signup-invite/');
        $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $this->gerar($admin, $csrf)], $sem->csrf());
        $com = $visitante->get('signup-invite/');
        self::assertStringContainsString('challenges.cloudflare.com', $com->html);

        foreach ([$sem, $com] as $pagina) {
            self::assertMatchesRegularExpression('~<head\b[^>]*><script>\(function\(\)\{var l=window\.location~', $pagina->html);
            self::assertSame(strpos($pagina->html, '<script'), strpos($pagina->html, '<script>(function(){var l=window.location'), 'nenhum script antes');
            self::assertSame(1, substr_count($pagina->html, 'window.c2fConviteFragmento='));
        }
        self::assertStringNotContainsString('c2fConviteFragmento', $visitante->get('signin/')->html, 'só na rota do convite');
        $this->semErroPhp();
    }

    public function testLinkLevaOIdiomaEOCookieDoVisitanteNaoTrocaOPerfil(): void
    {
        $this->iniciar();
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $url = json_decode($this->gerarBruto($admin, $csrf, self::SENHA_ADMIN)->html, true)['data']['url'];
        self::assertStringStartsWith('https://' . $this->app->host . '/pt-br/signup-invite/#c=', $url);

        preg_match('/"languageCookie":"([^"]+)"/', $admin->get('signin/')->html, $cookie);
        self::assertNotSame([], $cookie);
        $visitante = $this->app->visitante('198.51.100.80');
        $visitante->cookies[$cookie[1]] = 'en';
        $rota = 'pt-br/signup-invite/';
        $visitante->ajax($rota, 'convite-trocar', ['convite' => substr($url, strpos($url, '#c=') + 3)], $visitante->get($rota)->csrf());
        $visitante->cadastrar($this->pessoa('ingles'), $rota);
        self::assertSame(['id' => 'consumidores', 'language' => 'pt-br'], $this->app->consultar('SELECT p.id, p.language FROM usuarios u
            JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis WHERE u.email = ?', ['ingles@example.invalid'])[0] ?? null);
        $this->semErroPhp();
    }

    // ===== Pessoa já conectada

    public function testQuemJaEstaLogadoNaoTrocaDeConta(): void
    {
        $this->iniciar([], self::paginaDoDisco(...));
        [$admin, $csrf] = $this->entrar('203.0.113.1');
        $token = $this->gerar($admin, $csrf);

        // Contexto e formulário obtidos antes de entrar, na mesma sessão.
        $pessoa = $this->convidado($token, '203.0.113.5');
        $campos = $pessoa->get('signup-invite/')->campos('_gestor-form-signup');
        self::assertNotSame([], $campos);
        self::assertStringNotContainsString('signout/', $pessoa->get('signup-invite/')->html, 'sem login o aviso não aparece');
        $this->entrar('203.0.113.5', $pessoa);
        $login = $pessoa->cookies[$this->cookieLogin($pessoa)];

        $visita = $pessoa->get('signup-invite/');
        self::assertSame([200, []], [$visita->status, $visita->campos('_gestor-form-signup')]);
        self::assertStringContainsString('signout/', $visita->html);
        self::assertStringContainsString('dashboard/', $visita->html);
        self::assertStringNotContainsString('data-convite-orientacao', $visita->html);

        $antes = $this->app->contagens();
        $envio = $pessoa->post('signup-invite/', $this->pessoa('logado') + $campos);
        self::assertSame([403, '', []], [$envio->status, $envio->local, $envio->campos('_gestor-form-signup')]);
        $troca = $pessoa->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $pessoa->get('admin-environment/')->csrf());
        self::assertSame([409, 'CONVITE_CONECTADO'], [$troca->status, $troca->json()['code']]);
        self::assertSame($antes, $this->app->contagens());
        self::assertSame($login, $pessoa->cookies[$this->cookieLogin($pessoa)]);
        self::assertSame(200, $pessoa->get('admin-environment/')->status, 'segue na própria conta');
        self::assertStringContainsString('motivo=ja-conectado', $this->app->log('cadastro-convite'));
        $this->semErroPhp();
    }

    /** Arquivos novos com a página antiga no banco: orientação comum, nunca o formulário. */
    public function testLogadoSemACelulaDoAvisoTambemNaoVeFormulario(): void
    {
        $this->iniciar([], static function (PDO $banco): void {
            self::paginaDoDisco($banco);
            foreach ($banco->query("SELECT id_paginas, html FROM paginas WHERE id = 'cadastro-convite'")->fetchAll(PDO::FETCH_ASSOC) as $pagina) {
                $html = preg_replace('~<!-- convite-conectado < -->.*?<!-- convite-conectado > -->~s', '', $pagina['html']);
                $banco->prepare('UPDATE paginas SET html = ? WHERE id_paginas = ?')->execute([$html, $pagina['id_paginas']]);
            }
        });
        [$admin] = $this->entrar('203.0.113.1');
        $visita = $admin->get('signup-invite/');
        self::assertSame([200, []], [$visita->status, $visita->campos('_gestor-form-signup')]);
        self::assertStringContainsString('data-convite-orientacao', $visita->html);
        $this->semErroPhp();
    }

    // ===== Apoio

    private function iniciar(array $env = [], ?callable $preparar = null): void
    {
        $this->app = CadastroHttpIsolado::iniciar($env + ['SIGNUP_PUBLIC_ENABLED' => 'false'], static function (PDO $banco, string $workspace) use ($preparar): void {
            $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA_ADMIN, PASSWORD_DEFAULT)]);
            if ($preparar !== null) $preparar($banco, $workspace);
        });
    }

    /** Página de autoria no lugar da semente compilada, que só muda no `resources:sync`. */
    private static function paginaDoDisco(PDO $banco): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $html = file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/perfil-usuario/resources/$idioma/pages/cadastro-convite/cadastro-convite.html");
            $banco->prepare("UPDATE paginas SET html = ? WHERE id = 'cadastro-convite' AND language = ?")->execute([$html, $idioma]);
        }
    }

    private static function inserir(PDO $banco, string $tabela, array $linha): void
    {
        $banco->prepare("INSERT INTO $tabela (" . implode(',', array_keys($linha)) . ') VALUES (' . implode(',', array_fill(0, count($linha), '?')) . ')')
            ->execute(array_values($linha));
    }

    /** @return array{0:CadastroHttpVisitante,1:string} Administrador logado e o CSRF do painel. */
    private function entrar(string $ip, ?CadastroHttpVisitante $visitante = null): array
    {
        $visitante ??= $this->app->visitante($ip);
        $entrada = $visitante->get('signin/');
        // O `_csrf_token` só é cobrado de sessão que já tem um, e o `global.js` o acrescenta ao formulário.
        $campos = ['usuario' => 'admin', 'senha' => self::SENHA_ADMIN, '_csrf_token' => $entrada->csrf()] + $entrada->campos('_gestor-form-logar');
        self::assertStringEndsWith('/dashboard/', $visitante->post('signin/', $campos)->local);
        $painel = $visitante->get('admin-environment/');
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));

        return [$visitante, $painel->csrf()];
    }

    private function gerarBruto(CadastroHttpVisitante $admin, string $csrf, ?string $senha): CadastroHttpResposta
    {
        $geracao = (string)$this->total('SELECT COALESCE(MAX(geracao), 0) AS total FROM cadastro_convites');

        return $admin->ajax('admin-environment/', 'convite-gerar', ['prazo' => '24h', 'geracao_esperada' => $geracao]
            + ($senha === null ? [] : ['reautenticacao_senha' => $senha]), $csrf);
    }

    private function gerar(CadastroHttpVisitante $admin, string $csrf): string
    {
        $resposta = $this->gerarBruto($admin, $csrf, self::SENHA_ADMIN);
        self::assertSame(200, $resposta->status, $resposta->html . $this->app->log('servidor'));
        $url = $resposta->json()['data']['url'];

        return substr($url, strpos($url, '#c=') + 3);
    }

    private function convidado(string $token, string $ip): CadastroHttpVisitante
    {
        $visitante = $this->app->visitante($ip);
        $troca = $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $visitante->get('signup-invite/')->csrf());
        self::assertSame(200, $troca->status, $troca->html . $this->app->log('servidor'));

        return $visitante;
    }

    /** Confirma a senha em `restrict-area/`, como o modal do perfil manda fazer. */
    private function areaRestrita(CadastroHttpVisitante $visitante, string $senha): CadastroHttpResposta
    {
        $consulta = 'redirect=' . urlencode('perfil-usuario/') . '&mudar-nome=sim';
        $pagina = $visitante->get('restrict-area/?' . $consulta);
        self::assertSame(200, $pagina->status, $pagina->local);

        return $visitante->post('restrict-area/', ['senha' => $senha, '_gestor-restrict-area-atualizar' => '1',
            '_gestor-restrict-area-querystring' => $consulta, '_csrf_token' => $pagina->csrf()]);
    }

    private function mudarNome(CadastroHttpVisitante $visitante, string $nome): CadastroHttpResposta
    {
        $csrf = $visitante->get('perfil-usuario/')->csrf();
        $id = $this->app->consultar('SELECT u.id FROM usuarios u ORDER BY u.id_usuarios LIMIT 1')[0]['id'];

        return $visitante->post('perfil-usuario/', ['nome' => $nome, '_gestor-atualizar' => '1', '_gestor-registro-id' => $id, 'mudar-nome-banco' => 'sim', '_csrf_token' => $csrf]);
    }

    private function nomes(): array
    {
        return array_column($this->app->consultar('SELECT nome FROM usuarios ORDER BY id_usuarios'), 'nome');
    }

    private function cookieLogin(CadastroHttpVisitante $visitante): string
    {
        $nomes = array_values(array_filter(array_keys($visitante->cookies), static fn($nome) => str_starts_with($nome, '_C2FCID')));
        self::assertCount(1, $nomes);

        return $nomes[0];
    }

    private function perfil(string $nome): ?string
    {
        return $this->app->consultar('SELECT p.id FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis WHERE u.email = ?',
            [$nome . '@example.invalid'])[0]['id'] ?? null;
    }

    private function total(string $sql): int
    {
        return (int)$this->app->consultar($sql)[0]['total'];
    }

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    private function pessoa(string $nome): array
    {
        $email = $nome . '@example.invalid';

        return ['nome' => ucfirst($nome) . ' Teste', 'email' => $email, 'senha' => self::SENHA, 'email-2' => $email, 'senha-2' => self::SENHA];
    }

    private function semErroPhp(): void
    {
        self::assertDoesNotMatchRegularExpression('/PHP (Fatal|Parse|Warning|Deprecated|Notice)|(Fatal error|Warning|Deprecated|Notice): |SQLITE_\w+_FAILED/',
            // Aviso antigo da tela "Meu perfil" com um campo aberto para edição, alheio a este lote.
            (string)preg_replace('/PHP Warning:  Undefined array key "regra" in \S*interface\.php on line \d+/', '', $this->app->log('servidor')));
    }
}

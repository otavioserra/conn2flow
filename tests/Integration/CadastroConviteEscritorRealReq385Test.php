<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-385 / BATCH-395: convite gerado no painel e usado por visitantes, tudo por HTTP no roteador real.
 *
 * Página e operação vêm da semente do Core (`db/data`); `preparar()` só define a senha do operador.
 */
final class CadastroConviteEscritorRealReq385Test extends TestCase
{
    private const SENHA = 'SenhaForteReq385!';
    private const SENHA_ADMIN = 'OperadorReq385!';
    private const NADA = ['usuarios' => 0, 'tokens' => 0, 'usuarios_tokens' => 0, 'acessos' => 0];
    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $admin;
    private string $csrf;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testDuasPessoasUsamOMesmoConviteComOPublicoFechado(): void
    {
        $this->iniciar();
        $token = $this->gerar();
        $antes = $this->app->contagens();

        foreach (['ana' => '198.51.100.10', 'bia' => '198.51.100.11'] as $nome => $ip) {
            $pessoa = $this->convidado($token, $ip);
            // Campos forjados no navegador não têm efeito.
            $resposta = $pessoa->cadastrar(['plano' => '1', 'id_usuarios_perfis' => '1', 'perfil' => 'administradores', 'canal' => 'admin',
                'finalidade' => 'publico', 'redirect' => 'https://fora.invalid/'] + $this->pessoa($nome), 'signup-invite/');
            self::assertSame(302, $resposta->status, $resposta->html . $this->app->log('servidor'));
            self::assertStringEndsWith('/dashboard/', $resposta->local);
            self::assertSame(200, $pessoa->get('dashboard/')->status);
        }

        $depois = $this->diferenca($antes);
        self::assertSame([2, 2, 2], [$depois['usuarios'], $depois['tokens'], $depois['usuarios_tokens']]);
        self::assertSame([['perfil' => 'consumidores', 'total' => 2]], $this->app->consultar("SELECT p.id AS perfil, COUNT(*) AS total
            FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis
            WHERE u.email LIKE '%@example.invalid' GROUP BY p.id"));
        $estado = $this->painel('convite-estado')->json()['data'];
        self::assertSame(['ativo', 2, false], [$estado['estado'], $estado['concluidos'], $estado['publico_aberto']]);
        self::assertArrayNotHasKey('url', $estado, 'o link só existe na resposta da geração');
        self::assertSame(200, $this->app->visitante('198.51.100.12')->get('signup/')->status);
        self::assertSame([], $this->app->visitante('198.51.100.12')->get('signup/')->campos('_gestor-form-signup'), 'o público segue fechado');
        $this->semSegredo($token);
        $this->semErroPhp();
    }

    public function testPaginaDoConviteTemCabecalhosProtegidosENaoTrazOSegredo(): void
    {
        $this->iniciar();
        $token = $this->gerar();
        $visitante = $this->app->visitante('198.51.100.20');
        $semConvite = $visitante->get('signup-invite/');
        $troca = $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $semConvite->csrf());
        $comConvite = $visitante->get('signup-invite/');

        self::assertSame(['status' => 'Ok'], $troca->json());
        foreach ([$semConvite, $troca, $comConvite] as $resposta) {
            self::assertStringContainsString('no-store', $resposta->cabecalho('Cache-Control'));
            self::assertStringContainsString('no-referrer', $resposta->cabecalho('Referrer-Policy'));
            self::assertStringContainsString('noindex', $resposta->cabecalho('X-Robots-Tag'));
            self::assertStringNotContainsString($token, $resposta->html);
        }
        // Na etapa em que o segredo pode estar na página, nenhuma origem externa executa.
        self::assertStringContainsString("script-src 'self' 'unsafe-inline';", $semConvite->cabecalho('Content-Security-Policy'));
        self::assertDoesNotMatchRegularExpression('~<(script|link|img|iframe)\b[^>]*(src|href)="(https?:)?//(?!' . preg_quote($this->app->host) . ')~i', $semConvite->html);
        self::assertSame([], $semConvite->campos('_gestor-form-signup'));
        self::assertNotSame([], $comConvite->campos('_gestor-form-signup'));
        self::assertArrayNotHasKey('plano', $comConvite->campos('_gestor-form-signup'));
        // Visitar e trocar não consomem o convite nem criam registro de conta.
        self::assertSame(0, $this->painel('convite-estado')->json()['data']['concluidos']);
        $this->semErroPhp();
    }

    public function testSemConviteARotaNegaComOPublicoAbertoOuFechado(): void
    {
        $this->iniciar();
        foreach (['false', 'true'] as $i => $publico) {
            $this->app->env(['SIGNUP_PUBLIC_ENABLED' => $publico]);
            $antes = $this->app->contagens();
            $visitante = $this->app->visitante('198.51.100.3' . $i);
            $pagina = $visitante->get('signup-invite/');
            self::assertSame(200, $pagina->status);
            self::assertSame([], $pagina->campos('_gestor-form-signup'));

            $direto = $visitante->post('signup-invite/', ['_csrf_token' => $pagina->csrf(), '_gestor-signup' => '1', 'convite_geracao' => '1'] + $this->pessoa('direto'));
            $semCsrf = $visitante->post('signup-invite/', ['_gestor-signup' => '1'] + $this->pessoa('direto'));
            self::assertSame([403, 403], [$direto->status, $semCsrf->status]);
            self::assertSame(self::NADA, $this->diferenca($antes));
        }
        self::assertStringContainsString('sem-convite-em-vigor', $this->app->log('cadastro-convite'));
        $this->semErroPhp();
    }

    public function testAbaAntigaNaoGravaDepoisDeTrocaRevogacaoOuVencimento(): void
    {
        $this->iniciar();
        $token = $this->gerar();
        $abas = [];
        foreach (['trocado', 'revogado', 'vencido'] as $i => $caso) {
            if ($caso !== 'trocado') $token = $this->gerar();
            $visitante = $this->convidado($token, '198.51.100.4' . $i);
            $formulario = $visitante->get('signup-invite/')->campos('_gestor-form-signup');
            self::assertNotSame([], $formulario);

            if ($caso === 'trocado') $this->gerar();
            if ($caso === 'revogado') self::assertSame('revogado', $this->revogar()->json()['data']['estado']);
            // Só o relógio é simulado: a fixture nunca escreve contas ou convites.
            if ($caso === 'vencido') $this->escrita()->exec('UPDATE cadastro_convites SET expira_em = ' . time() . ' WHERE vigente = 1');

            $antes = $this->app->contagens();
            $resposta = $visitante->post('signup-invite/', $this->pessoa($caso) + $formulario);
            self::assertSame(403, $resposta->status, $caso);
            self::assertSame([], $resposta->campos('_gestor-form-signup'), $caso);
            self::assertSame(self::NADA, $this->diferenca($antes), $caso);
            $abas[] = $this->trocar($token, '198.51.100.5' . $i);
        }
        // Link antigo, revogado e vencido são indistinguíveis de um inventado.
        $abas[] = $this->trocar(str_repeat('A', 43), '198.51.100.59');
        foreach ($abas as $recusa) {
            self::assertSame(403, $recusa->status);
            self::assertSame($abas[0]->html, $recusa->html);
        }
        self::assertSame('', $this->app->log('email') . $this->app->log('comunicacao'), 'nenhum e-mail tentado');
        $this->semErroPhp();
    }

    public function testFormularioAntigoComSessaoRenovadaPedeANovaPagina(): void
    {
        $this->iniciar();
        $visitante = $this->convidado($this->gerar(), '198.51.100.60');
        $antigo = $visitante->get('signup-invite/')->campos('_gestor-form-signup');
        $novo = $this->gerar();
        self::assertSame('Ok', $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $novo], $visitante->get('signup-invite/')->csrf())->json()['status']);
        $antes = $this->app->contagens();
        self::assertSame(403, $visitante->post('signup-invite/', $this->pessoa('aba') + $antigo)->status);
        self::assertSame(self::NADA, $this->diferenca($antes));
        self::assertStringEndsWith('/dashboard/', $visitante->cadastrar($this->pessoa('aba'), 'signup-invite/')->local);
        $this->semErroPhp();
    }

    public function testCliqueDuploCriaUmaContaSo(): void
    {
        $this->iniciar();
        $visitante = $this->convidado($this->gerar(), '198.51.100.70');
        $campos = $this->pessoa('clique') + $visitante->get('signup-invite/')->campos('_gestor-form-signup');
        $cookies = $visitante->cookies;
        $antes = $this->app->contagens();

        self::assertStringEndsWith('/dashboard/', $visitante->post('signup-invite/', $campos)->local);
        $visitante->cookies = $cookies; // o segundo clique partiu antes de o navegador receber a primeira resposta
        self::assertStringNotContainsString('/dashboard/', $visitante->post('signup-invite/', $campos)->local);

        $depois = $this->diferenca($antes);
        self::assertSame([1, 1, 1], [$depois['usuarios'], $depois['tokens'], $depois['usuarios_tokens']]);
        self::assertSame(1, $this->painel('convite-estado')->json()['data']['concluidos']);
        $this->semErroPhp();
    }

    public function testPainelExigeOperadorPostCsrfReautenticacaoEGeracaoAtual(): void
    {
        $this->iniciar();
        $gerar = ['prazo' => '24h', 'geracao_esperada' => '0'];

        $semSenha = $this->painel('convite-gerar', $gerar);
        self::assertSame([403, 'REAUTH_REQUIRED'], [$semSenha->status, $semSenha->json()['code']]);
        $errada = $this->painel('convite-gerar', $gerar + ['reautenticacao_senha' => 'errada']);
        self::assertSame([403, 'REAUTH_INVALID'], [$errada->status, $errada->json()['code']]);
        self::assertSame(405, $this->painel('convite-gerar', $gerar + ['reautenticacao_senha' => self::SENHA_ADMIN], 'GET')->status);
        self::assertSame(403, $this->admin->ajax('admin-environment/', 'convite-gerar', $gerar + ['reautenticacao_senha' => self::SENHA_ADMIN], 'csrf-errado')->status);
        self::assertNotSame(200, $this->app->visitante('198.51.100.80')->ajax('admin-environment/', 'convite-estado')->status);
        $prazo = $this->painel('convite-gerar', ['prazo' => '90d'] + $gerar + ['reautenticacao_senha' => self::SENHA_ADMIN]);
        self::assertSame([422, 'CONVITE_PRAZO_INVALIDO'], [$prazo->status, $prazo->json()['code']]);
        self::assertSame([], $this->app->consultar('SELECT * FROM cadastro_convites'));

        $previa = $this->painel('convite-previa', ['prazo' => '7d'])->json()['data'];
        self::assertSame(['expira_em_texto', 'perfil_nome', 'perfil_valido'], array_keys($previa));
        self::assertTrue($previa['perfil_valido']);

        $this->gerar();
        // A senha acabou de ser conferida: vale a janela do Core. A geração antiga é recusada.
        $conflito = $this->painel('convite-gerar', $gerar);
        self::assertSame([409, 'CONVITE_CONFLITO'], [$conflito->status, $conflito->json()['code']]);
        self::assertStringNotContainsString(self::SENHA_ADMIN, $this->app->log('cadastro-convite') . $this->app->log('servidor'));
        $this->semErroPhp();
    }

    public function testSemAOperacaoOPainelNegaMesmoComAcessoAoModulo(): void
    {
        $this->iniciar();
        $this->escrita()->exec("DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao = 'gerenciar-convites-cadastro'");
        $semConcessao = $this->painel('convite-estado');
        $this->escrita()->exec("DELETE FROM modulos_operacoes WHERE id = 'gerenciar-convites-cadastro'");
        $semCadastro = $this->painel('convite-estado');
        self::assertSame([403, 403], [$semConcessao->status, $semCadastro->status]);
        self::assertSame('FORBIDDEN', $semCadastro->json()['code']);
    }

    public function testPerfilInicialInelegivelImpedeGerarEDepoisConcluir(): void
    {
        $this->iniciar();
        $visitante = $this->convidado($this->gerar(), '198.51.100.90');
        $formulario = $visitante->get('signup-invite/')->campos('_gestor-form-signup');
        $this->escrita()->exec("UPDATE usuarios_perfis SET status = 'I' WHERE id = 'consumidores'");
        $antes = $this->app->contagens();

        self::assertStringNotContainsString('/dashboard/', $visitante->post('signup-invite/', $this->pessoa('perfil') + $formulario)->local);
        self::assertSame([0, 0, 0], array_slice(array_values($this->diferenca($antes)), 0, 3));
        $gerar = $this->painel('convite-gerar', ['prazo' => '1h', 'geracao_esperada' => '1']);
        self::assertSame([409, 'CONVITE_PERFIL_INELEGIVEL'], [$gerar->status, $gerar->json()['code']]);
        $this->semErroPhp();
    }

    public function testTentativasInvalidasTemTetoMasOLinkBomPassa(): void
    {
        $this->iniciar(['ACESSOS_MAXIMO_CADASTROS_SIGNUP_CONVITE_TROCA' => '3']);
        $token = $this->gerar();
        $status = [];
        for ($i = 0; $i < 5; $i++) $status[] = $this->trocar(str_repeat('B', 43), '198.51.100.95')->status;
        self::assertContains(429, $status);
        self::assertSame(403, $status[0]);
        self::assertSame(200, $this->trocar($token, '198.51.100.95')->status, 'grupo atrás do mesmo IP não fica preso');
        self::assertSame(403, $this->trocar(str_repeat('B', 43), '198.51.100.96')->status, 'o teto é por IP');
        $this->semErroPhp();
    }

    /** O limite do canal é por IP, próprio e maior que o do cadastro público (1). */
    public function testGrupoAtrasDoMesmoIpConsegueSeCadastrar(): void
    {
        $this->iniciar();
        $token = $this->gerar();
        for ($i = 1; $i <= 4; $i++) {
            $resposta = $this->convidado($token, '198.51.100.99')->cadastrar($this->pessoa('grupo' . $i), 'signup-invite/');
            self::assertStringEndsWith('/dashboard/', $resposta->local, 'pessoa ' . $i);
        }
        $this->semErroPhp();
    }

    private function iniciar(array $env = []): void
    {
        $this->app = CadastroHttpIsolado::iniciar($env + ['SIGNUP_PUBLIC_ENABLED' => 'false'], self::preparar(...));
        $this->admin = $this->app->visitante('203.0.113.1');
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA_ADMIN] + $formulario);
        $painel = $this->admin->get('admin-environment/');
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
        self::assertNotSame('', $this->csrf);
    }

    private static function preparar(PDO $banco): void
    {
        $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA_ADMIN, PASSWORD_DEFAULT)]);
    }

    private function painel(string $opcao, array $campos = [], string $metodo = 'POST'): CadastroHttpResposta
    {
        return $this->admin->ajax('admin-environment/', $opcao, $campos, $this->csrf, $metodo);
    }

    private function geracao(): string
    {
        return (string)$this->painel('convite-estado')->json()['data']['geracao'];
    }

    /** Gera pelo painel e devolve só o segredo, como a pessoa o recebe no link. */
    private function gerar(): string
    {
        $resposta = $this->painel('convite-gerar', ['prazo' => '24h', 'geracao_esperada' => $this->geracao(), 'reautenticacao_senha' => self::SENHA_ADMIN]);
        self::assertSame(200, $resposta->status, $resposta->html . $this->app->log('servidor'));
        $url = $resposta->json()['data']['url'];
        self::assertMatchesRegularExpression('~^https://' . preg_quote($this->app->host) . '/pt-br/signup-invite/#c=[A-Za-z0-9_-]{43}$~', $url);
        self::assertStringContainsString('no-store', $resposta->cabecalho('Cache-Control'));

        return substr($url, strpos($url, '#c=') + 3);
    }

    private function revogar(): CadastroHttpResposta
    {
        return $this->painel('convite-revogar', ['geracao_esperada' => $this->geracao(), 'reautenticacao_senha' => self::SENHA_ADMIN]);
    }

    private function trocar(string $token, string $ip): CadastroHttpResposta
    {
        $visitante = $this->app->visitante($ip);

        return $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $visitante->get('signup-invite/')->csrf());
    }

    private function convidado(string $token, string $ip): CadastroHttpVisitante
    {
        $visitante = $this->app->visitante($ip);
        $troca = $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $token], $visitante->get('signup-invite/')->csrf());
        self::assertSame([200, ['status' => 'Ok']], [$troca->status, json_decode($troca->html, true)], $troca->html . $this->app->log('servidor'));

        return $visitante;
    }

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    private function semSegredo(string $token): void
    {
        $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->app->workspace, FilesystemIterator::SKIP_DOTS));
        $vistos = 0;
        foreach ($arquivos as $arquivo) {
            $vistos++;
            self::assertStringNotContainsString($token, (string)@file_get_contents($arquivo->getPathname()), $arquivo->getFilename());
        }
        self::assertGreaterThan(2, $vistos);
    }

    private function pessoa(string $nome): array
    {
        $email = $nome . '@example.invalid';

        return ['nome' => ucfirst($nome) . ' Teste', 'email' => $email, 'senha' => self::SENHA, 'email-2' => $email, 'senha-2' => self::SENHA];
    }

    private function diferenca(array $antes): array
    {
        $depois = $this->app->contagens();
        foreach ($depois as $tabela => $total) $depois[$tabela] = $total - $antes[$tabela];

        return $depois;
    }

    private function semErroPhp(): void
    {
        self::assertDoesNotMatchRegularExpression('/PHP (Fatal|Parse|Warning|Deprecated|Notice)|(Fatal error|Warning|Deprecated|Notice): |SQLITE_\w+_FAILED/',
            $this->app->log('servidor'));
    }
}

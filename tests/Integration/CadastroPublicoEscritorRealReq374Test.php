<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-374 / BATCH-384 (Parecer R3): cadastro público provado pelo próprio `perfil_usuario_signup()`,
 * com POST real no roteador, sessão e CSRF emitidos pelo Core e banco descartável.
 */
final class CadastroPublicoEscritorRealReq374Test extends TestCase
{
    private const SENHA = 'SenhaForteReq374!';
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

    public function testCadastroAbertoCriaUmaContaConsumidoresComTokensDoSistema(): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['SIGNUP_PUBLIC_ENABLED' => 'true']);
        $antes = $this->app->contagens();
        $visitante = $this->app->visitante('198.51.100.10');

        $resposta = $visitante->cadastrar($this->pessoa('ana@example.invalid'));

        self::assertSame(302, $resposta->status, $resposta->html . $this->app->log('servidor'));
        self::assertStringEndsWith('/dashboard/', $resposta->local);
        self::assertSame(['usuarios' => 1, 'tokens' => 1, 'usuarios_tokens' => 1, 'acessos' => 1], $this->diferenca($antes));

        $contas = $this->app->consultar('SELECT u.id_usuarios, u.nome, u.usuario, u.status, u.senha, p.id AS perfil, p.language
            FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis WHERE u.email = ?', ['ana@example.invalid']);
        self::assertCount(1, $contas);
        self::assertSame(['Ana Teste', 'ana@example.invalid', 'A', 'consumidores', 'pt-br'],
            [$contas[0]['nome'], $contas[0]['usuario'], $contas[0]['status'], $contas[0]['perfil'], $contas[0]['language']]);
        self::assertStringStartsWith('$argon2id$', $contas[0]['senha']);
        self::assertTrue(password_verify(self::SENHA, $contas[0]['senha']));

        // Token de confirmação: HMAC-SHA512 gerado pelo escritor, com validade futura.
        $confirmacao = $this->app->consultar('SELECT id, pubID, expiration FROM tokens WHERE id_usuarios = ?', [$contas[0]['id_usuarios']]);
        self::assertCount(1, $confirmacao);
        self::assertSame('new-register', $confirmacao[0]['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{128}$/', $confirmacao[0]['pubID']);
        self::assertGreaterThan(time(), (int)$confirmacao[0]['expiration']);

        // Sessão de login do próprio cadastro: autentica no Core e é da conta criada.
        $login = $this->app->consultar('SELECT id_usuarios, metodo_login, ip FROM usuarios_tokens WHERE id_usuarios = ?', [$contas[0]['id_usuarios']]);
        self::assertSame([['id_usuarios' => $contas[0]['id_usuarios'], 'metodo_login' => 'signup', 'ip' => '198.51.100.10']], $login);
        $painel = $visitante->get('dashboard/');
        self::assertSame(200, $painel->status, $painel->local);
        self::assertStringContainsString('Ana', $painel->html);
        self::assertSame(302, $this->app->visitante('198.51.100.11')->get('dashboard/')->status, 'sem a sessão, o painel não abre');

        $this->semErroPhp();
    }

    public function testSemCsrfOuComCsrfDeOutraSessaoRecusaSemRegistro(): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['SIGNUP_PUBLIC_ENABLED' => 'true']);
        $antes = $this->app->contagens();

        $ausente = $this->app->visitante('198.51.100.20')->cadastrar(['_csrf_token' => null] + $this->pessoa('sem@example.invalid'));
        $alheio = $this->app->visitante('198.51.100.21')->get('signup/')->campos('_gestor-form-signup')['_csrf_token'];
        $trocado = $this->app->visitante('198.51.100.22')->cadastrar(['_csrf_token' => $alheio] + $this->pessoa('alheio@example.invalid'));

        self::assertSame([403, 403], [$ausente->status, $trocado->status]);
        self::assertSame(['usuarios' => 0, 'tokens' => 0, 'usuarios_tokens' => 0, 'acessos' => 0], $this->diferenca($antes));
        $this->semErroPhp();
    }

    public function testPoliticaFechadaRecusaSemRegistroMesmoComSessaoECsrfValidos(): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['SIGNUP_PUBLIC_ENABLED' => 'true']);
        $antes = $this->app->contagens();
        $visitante = $this->app->visitante('198.51.100.30');
        $formulario = $visitante->get('signup/')->campos('_gestor-form-signup');
        self::assertNotSame('', $formulario['_csrf_token'] ?? '');

        foreach (['false', null] as $politica) {
            $this->app->env(['SIGNUP_PUBLIC_ENABLED' => $politica]);
            $visita = $visitante->get('signup/');
            self::assertSame(200, $visita->status);
            self::assertSame([], $visita->campos('_gestor-form-signup'), 'fechado não emite formulário');

            $resposta = $visitante->post('signup/', $this->pessoa('fechado@example.invalid') + $formulario);
            self::assertSame(403, $resposta->status);
            self::assertSame(['usuarios' => 0, 'tokens' => 0, 'usuarios_tokens' => 0, 'acessos' => 0], $this->diferenca($antes));
        }
        // A recusa veio da política, não do CSRF: o token enviado era válido.
        self::assertStringContainsString('motivo=cadastro-fechado', $this->app->log('cadastro-publico'));
        self::assertStringNotContainsString('csrf', $this->app->log('cadastro-publico'));

        // Reaberto, o MESMO formulário é aceito.
        $this->app->env(['SIGNUP_PUBLIC_ENABLED' => 'true']);
        self::assertSame(302, $visitante->post('signup/', $this->pessoa('fechado@example.invalid') + $formulario)->status);
        self::assertSame(1, $this->diferenca($antes)['usuarios']);
        $this->semErroPhp();
    }

    public function testEmailRepetidoNaoDuplicaEOutraPessoaCriaASegundaConta(): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['SIGNUP_PUBLIC_ENABLED' => 'true']);
        $antes = $this->app->contagens();

        self::assertStringEndsWith('/dashboard/', $this->app->visitante('198.51.100.40')->cadastrar($this->pessoa('dup@example.invalid'))->local);
        $repetido = $this->app->visitante('198.51.100.41')->cadastrar($this->pessoa('dup@example.invalid'));
        self::assertSame(302, $repetido->status);
        self::assertStringContainsString('/signup/', $repetido->local);
        self::assertSame(['usuarios' => 1, 'tokens' => 1, 'usuarios_tokens' => 1, 'acessos' => 1], $this->diferenca($antes));

        self::assertStringEndsWith('/dashboard/', $this->app->visitante('198.51.100.42')->cadastrar($this->pessoa('outra@example.invalid'))->local);
        self::assertSame(2, $this->diferenca($antes)['usuarios']);
        self::assertSame([['perfil' => 'consumidores', 'total' => 2]], $this->app->consultar("SELECT p.id AS perfil, COUNT(*) AS total
            FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis
            WHERE u.email LIKE '%@example.invalid' GROUP BY p.id"));
        $this->semErroPhp();
    }

    private function pessoa(string $email): array
    {
        return ['nome' => 'Ana Teste', 'email' => $email, 'senha' => self::SENHA, 'email-2' => $email, 'senha-2' => self::SENHA];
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

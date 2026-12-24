<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-434: vincular uma conta social exige senha confirmada há pouco, no começo do fluxo e na gravação do retorno.
 *
 * Por HTTP no roteador real. Só a rede é simulada: `curl_exec` está desabilitada no servidor da fixture, e o prelúdio
 * responde no lugar do Google.
 */
final class PerfilVinculoSocialReq434Test extends TestCase
{
    private const SENHA = "Operador'Req434!";
    private const ROTA = 'perfil-usuario/';
    private const PEDIDO = ['provider' => 'google'];

    private ?CadastroHttpIsolado $app = null;
    private string $csrf = '';

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testComecarExigeSenhaEOVinculoEGravado(): void
    {
        $admin = $this->entrar();
        foreach (['REAUTH_REQUIRED' => [], 'REAUTH_INVALID' => ['reautenticacao_senha' => 'errada']] as $codigo => $extra) {
            $recusa = $this->vincular($admin, $extra);
            self::assertSame([403, $codigo, false], [$recusa->status, $recusa->json()['code'] ?? '', isset($recusa->json()['redirect'])]);
        }
        self::assertSame([], $this->app->consultar("SELECT variavel FROM sessoes_variaveis WHERE variavel LIKE 'oauth%'"), 'a recusa não abre o fluxo');

        $retorno = $this->voltar($admin, $this->comecar($admin));
        self::assertStringEndsWith('/perfil-usuario/?configurar-seguranca=sim', $retorno->local);
        self::assertSame([[1, 'google', 'uid-google']], $this->vinculos());
    }

    /** A pessoa começou certo, mas no retorno a confirmação venceu, a conta é outra ou o acesso acabou. */
    public function testRetornoSemConfirmacaoValidaNaoGrava(): void
    {
        $admin = $this->entrar();
        $variavel = static fn(string $nome, string $valor) => "UPDATE sessoes_variaveis SET valor=$valor WHERE variavel='$nome'";
        $casos = [
            'vencida' => $variavel('usuario-autorizacao-provisoria', "json_set(valor, '$.em', 1)"),
            'retirada' => "DELETE FROM sessoes_variaveis WHERE variavel='usuario-autorizacao-provisoria'",
            'de outro acesso' => $variavel('usuario-autorizacao-provisoria', "json_set(valor, '$.login', 'x')"),
            'para outra conta' => $variavel('oauth_link_user', "'102'"),
        ];
        foreach ($casos as $caso => $sql) {
            $endereco = $this->comecar($admin);
            $this->sql($sql);
            $retorno = $this->voltar($admin, $endereco);
            self::assertSame([302, []], [$retorno->status, $this->vinculos()], $caso);
            self::assertStringEndsWith('/perfil-usuario/?configurar-seguranca=sim', $retorno->local, $caso);
            self::assertStringContainsString('A conta social não foi vinculada', self::texto($admin->get($retorno->local)->html), $caso);
        }

        // Tentar de novo resolve: ninguém fica preso.
        $this->voltar($admin, $this->comecar($admin));
        self::assertCount(1, $this->vinculos());

        // Saiu da conta no meio do caminho.
        $this->sql('DELETE FROM usuarios_provedores');
        $endereco = $this->comecar($admin);
        $this->sql('DELETE FROM usuarios_tokens');
        $this->voltar($admin, $endereco);
        self::assertSame([], $this->vinculos());
    }

    public function testContaSemSenhaRecebeOCaminhoParaCriarUma(): void
    {
        $admin = $this->entrar();
        $this->sql("UPDATE usuarios SET senha='' WHERE id_usuarios=1");
        $recusa = $this->vincular($admin, []);
        self::assertSame([403, 'REAUTH_UNAVAILABLE'], [$recusa->status, $recusa->json()['code']]);
        self::assertStringContainsString('href="/forgot-password/"', $recusa->json()['message']);
        self::assertSame(200, $admin->get('forgot-password/')->status);
    }

    /** `social-login/` é a rota da tela de entrada e da popup do iframe distribuído: entra sem senha e nunca vincula. */
    public function testLoginSocialContinuaSemSenhaENaoVinculaAContaAberta(): void
    {
        $admin = $this->entrar();
        $this->sql("INSERT INTO usuarios_provedores (usuario_id, provider_name, provider_uid) VALUES (1, 'google', 'uid-google')");
        $sessoes = fn() => (int)$this->app->consultar("SELECT COUNT(*) AS n FROM usuarios_tokens WHERE id_usuarios=1 AND metodo_login='oauth_google'")[0]['n'];
        $ana = $this->app->visitante('203.0.113.8');
        $ana->get('signin/');
        $this->voltar($ana, $ana->get('social-login/?provider=google')->local);
        self::assertSame(1, $sessoes());

        // Vínculo começado e trocado por um login: o retorno é de login, e a conta social desconhecida não entra na conta aberta.
        $this->sql('DELETE FROM usuarios_provedores');
        $this->comecar($admin);
        $this->voltar($admin, $admin->get('social-login/?provider=google')->local);
        self::assertSame([], $this->vinculos());
    }

    /** Sem vínculo gravado, a conta só é achada pelo e-mail quando o provedor o verificou. */
    public function testLoginSocialSoCasaPorEmailVerificado(): void
    {
        $this->entrar();
        $this->sql("UPDATE usuarios SET email='social@example.invalid' WHERE id_usuarios=1");
        $sessoes = fn() => (int)$this->app->consultar('SELECT COUNT(*) AS n FROM usuarios_tokens')[0]['n'];
        $antes = $sessoes();
        $ana = $this->app->visitante('203.0.113.9');
        $ana->get('signin/');
        $entrar = fn() => $this->voltar($ana, $ana->get('social-login/?provider=google')->local);

        foreach (['false', '"false"', 'null'] as $verificado) {
            file_put_contents($this->app->workspace . '/verificado', $verificado);
            self::assertStringEndsWith('/signin/', $entrar()->local, $verificado);
            self::assertSame([[], $antes], [$this->vinculos(), $sessoes()], $verificado);
        }

        file_put_contents($this->app->workspace . '/verificado', 'true');
        $entrar();
        self::assertSame([[[1, 'google', 'uid-google']], $antes + 1], [$this->vinculos(), $sessoes()]);

        // Vínculo gravado não depende do e-mail.
        file_put_contents($this->app->workspace . '/verificado', 'false');
        $ana = $this->app->visitante('203.0.113.10');
        $ana->get('signin/');
        $entrar = fn() => $this->voltar($ana, $ana->get('social-login/?provider=google')->local);
        $entrar();
        self::assertSame([1, $antes + 2], [count($this->vinculos()), $sessoes()]);
    }

    // ===== Apoio

    private function entrar(): CadastroHttpVisitante
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar(['AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true',
            'OAUTH_GOOGLE_CLIENT_ID' => 'cliente-teste', 'OAUTH_GOOGLE_CLIENT_SECRET' => 'somente-teste'],
            static function (PDO $banco, string $workspace): void {
                CadastroHttpIsolado::recursosPendentes($banco, 'perfil-usuario');
                $banco->prepare("UPDATE usuarios SET senha=?, id_usuarios_perfis=1 WHERE usuario='admin'")
                    ->execute([password_hash(str_replace("'", "''", self::SENHA), PASSWORD_BCRYPT, ['cost' => 4])]);
                file_put_contents($workspace . '/verificado', 'true');
                file_put_contents($workspace . '/preludio.php', '<?php function curl_exec($ch) {
                    return str_contains((string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), "/token")
                        ? json_encode(["access_token" => "falso"])
                        : json_encode(["sub" => "uid-google", "email" => "social@example.invalid", "email_verified" => json_decode((string)file_get_contents(getenv("C2F_CADASTRO_WORKSPACE") . "/verificado")), "name" => "Social"]);
                }');
            });
        $visitante = $this->app->visitante('203.0.113.7');
        $visitante->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $visitante->get('signin/')->campos('_gestor-form-logar'));
        $tela = $visitante->get(self::ROTA);
        self::assertSame(200, $tela->status, $this->app->log('servidor'));
        $this->csrf = $tela->csrf();

        return $visitante;
    }

    private function vincular(CadastroHttpVisitante $visitante, array $extra): CadastroHttpResposta
    {
        return $visitante->ajax(self::ROTA, 'seguranca-social-vincular', self::PEDIDO + $extra, $this->csrf);
    }

    /** Começa o vínculo com a senha certa e devolve o endereço do provedor. */
    private function comecar(CadastroHttpVisitante $visitante): string
    {
        $json = $this->vincular($visitante, ['reautenticacao_senha' => self::SENHA])->json();
        self::assertSame('success', $json['status'], json_encode($json));

        return $json['redirect'];
    }

    private function voltar(CadastroHttpVisitante $visitante, string $endereco): CadastroHttpResposta
    {
        self::assertStringStartsWith('https://accounts.google.com/', $endereco);
        parse_str((string)parse_url($endereco, PHP_URL_QUERY), $parametros);

        return $visitante->get('oauth-callback/?' . http_build_query(['provider' => 'google', 'code' => 'codigo', 'state' => $parametros['state']]));
    }

    private function vinculos(): array
    {
        return array_map('array_values', $this->app->consultar('SELECT usuario_id, provider_name, provider_uid FROM usuarios_provedores'));
    }

    /** O alerta sai em JSON dentro da página. */
    private static function texto(string $html): string
    {
        return (string)preg_replace_callback('/\\\\u([0-9a-f]{4})/i', static fn($m) => mb_chr((int)hexdec($m[1]), 'UTF-8'), $html);
    }

    private function sql(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }
}

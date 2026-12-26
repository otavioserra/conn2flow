<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-443 / BATCH-453: cadastro, convite e redefinição entregam os textos do medidor no idioma da página, por HTTP no Core real.
 */
final class PerfilUsuarioMedidorSenhaReq443Test extends TestCase
{
    private const SENHA_ADMIN = 'OperadorReq443!';
    private const NIVEIS = ['password-strength-empty', 'password-strength-weak', 'password-strength-fair', 'password-strength-good', 'password-strength-strong'];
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

    public function testTelasPublicasRecebemSomenteOsTextosDoMedidorNoIdiomaCorrente(): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['SIGNUP_PUBLIC_ENABLED' => 'true'], static function (PDO $banco): void {
            $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA_ADMIN, PASSWORD_DEFAULT)]);
            foreach (['pt-br', 'en'] as $idioma) {
                $banco->prepare("INSERT INTO tokens (id_usuarios, id, pubID, expiration, data_criacao) SELECT id_usuarios, 'forgot-password', ?, ?, datetime('now') FROM usuarios WHERE usuario = 'admin'")
                    ->execute([hash_hmac('sha512', 'token-req443-' . $idioma, 'somente-teste'), time() + 3600]);
            }
        });
        $convite = $this->convite();

        foreach (['pt-br' => '', 'en' => 'en/'] as $idioma => $prefixo) {
            $visitante = $this->app->visitante($idioma === 'en' ? '198.51.100.21' : '198.51.100.20');
            $troca = $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => $convite], $visitante->get('signup-invite/')->csrf());
            self::assertSame(200, $troca->status, $troca->html);

            $telas = [
                'signup/' => '_gestor-form-signup',
                'signup-invite/' => '_gestor-form-signup',
                'redefine-password/?id=token-req443-' . $idioma => '_gestor-form-redefine-password',
            ];
            foreach ($telas as $rota => $formulario) {
                $resposta = $visitante->get($prefixo . $rota);
                $caso = "$idioma $rota";
                self::assertSame(200, $resposta->status, $caso . $resposta->local);
                self::assertNotSame([], $resposta->campos($formulario), $caso);
                self::assertStringContainsString('data-perfil-senha-rotulo', $resposta->html, $caso);
                self::assertSame($this->textos($idioma), $this->dicionario($resposta->html), $caso);
            }
        }

        // Tela sem campo de senha nova continua sem o dicionário.
        self::assertNull($this->dicionario($this->app->visitante('198.51.100.30')->get('forgot-password/')->html));
        self::assertDoesNotMatchRegularExpression('/PHP (Fatal|Parse|Warning|Deprecated|Notice)|SQLITE_\w+_FAILED/', $this->app->log('servidor'));
    }

    /** @return array<string,string> */
    private function textos(string $idioma): array
    {
        $json = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.json'), true);
        $valores = array_column($json['resources'][$idioma]['variables'], 'value', 'id');

        return array_combine(self::NIVEIS, array_map(static fn(string $id) => $valores[$id], self::NIVEIS));
    }

    private function dicionario(string $html): ?array
    {
        self::assertSame(1, preg_match('~var gestor = (\{.*\});~', $html, $achado), 'objeto gestor ausente');

        return json_decode($achado[1], true, 512, JSON_THROW_ON_ERROR)['perfilUsuario'] ?? null;
    }

    /** Gera o convite pelo painel, como o operador faz, e devolve o segredo do link. */
    private function convite(): string
    {
        $admin = $this->app->visitante('203.0.113.1');
        $admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA_ADMIN] + $admin->get('signin/')->campos('_gestor-form-logar'));
        $csrf = $admin->get('admin-environment/')->csrf();
        $geracao = (string)$admin->ajax('admin-environment/', 'convite-estado', [], $csrf)->json()['data']['geracao'];
        $resposta = $admin->ajax('admin-environment/', 'convite-gerar',
            ['prazo' => '24h', 'geracao_esperada' => $geracao, 'reautenticacao_senha' => self::SENHA_ADMIN], $csrf);
        self::assertSame(200, $resposta->status, $resposta->html);
        $url = $resposta->json()['data']['url'];

        return substr($url, strpos($url, '#c=') + 3);
    }
}

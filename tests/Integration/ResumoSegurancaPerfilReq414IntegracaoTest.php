<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';

/**
 * REQ-414 / BATCH-424 — resumo de segurança no topo da aba Segurança: só leitura e só do titular.
 *
 * Por HTTP no roteador real, com o login por senha. O componente e a página vêm de `resources/`.
 */
final class ResumoSegurancaPerfilReq414IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq414!';
    private const INDISPONIVEL = 'Não foi possível conferir';

    private ?CadastroHttpIsolado $app = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar([], static function (PDO $banco): void {
            CadastroHttpIsolado::recursosPendentes($banco, 'perfil-usuario');
            foreach (['pt-br', 'en'] as $idioma) {
                $base = CONN2FLOW_GESTOR_ROOT . "/modulos/perfil-usuario/resources/$idioma/";
                $banco->prepare("UPDATE componentes SET html=? WHERE id='perfil-usuario-seguranca' AND language=?")
                    ->execute([file_get_contents($base . 'components/perfil-usuario-seguranca/perfil-usuario-seguranca.html'), $idioma]);
                $banco->prepare("UPDATE paginas SET html=? WHERE id='perfil-usuario' AND language=?")
                    ->execute([file_get_contents($base . 'pages/perfil-usuario/perfil-usuario.html'), $idioma]);
            }
            $perfil = static fn(string $id) => (int)$banco->query("SELECT id_usuarios_perfis FROM usuarios_perfis WHERE id='$id' AND status='A' AND language='en'")->fetchColumn();
            $banco->prepare("UPDATE usuarios SET senha=?, id_usuarios_perfis=? WHERE usuario='admin'")
                ->execute([password_hash(self::SENHA, PASSWORD_BCRYPT, ['cost' => 4]), $perfil('administradores')]);
            $modelo = $banco->query("SELECT * FROM usuarios WHERE usuario='admin'")->fetch(PDO::FETCH_ASSOC);
            foreach (['ana' => 101, 'bia' => 102] as $nome => $id) {
                $pessoa = ['id_usuarios' => $id, 'id' => $nome, 'usuario' => $nome, 'email' => "$nome@example.invalid",
                    'id_usuarios_perfis' => $perfil('consumidores')] + $modelo;
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
            }
        });
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testContaAdministrativaSemMetodosOpcionais(): void
    {
        $linhas = $this->resumo($this->entrar('admin'));

        self::assertSame(['Senha', null], $linhas['Meios de entrada da instalação']);
        self::assertSame(['Senha, Código por e-mail', '#seg-contas'], $linhas['Cadastrados na sua conta']);
        self::assertSame(['Desativado', '#seg-2fa'], $linhas['Segundo fator']);
        self::assertStringContainsString('Senha', $linhas['Sessão atual'][0]);
        self::assertSame('1', $linhas['Sessões ativas'][0]);
        self::assertStringEndsWith('perfil-usuario/?aba=sessoes', $linhas['Sessões ativas'][1]);
        self::assertSame('0', $linhas['Chaves de API ativas'][0]);
        self::assertStringEndsWith('perfil-usuario/?aba=api-tokens', $linhas['Chaves de API ativas'][1]);
    }

    public function testContaBasicaSoVeOQueEDelaESemSegredos(): void
    {
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='JBSWY3DPEHPK3PXP', two_factor_recovery_codes='[]' WHERE usuario='bia'");
        $this->login(102, 'pubid-de-bia-ativa', time() + 3600);
        $this->chave(102, 'A', null);
        $ana = $this->entrar('ana');
        // Vencidas e ainda não limpas não contam; a de navegador recente e a persistente válida contam.
        $this->login(101, 'pubid-persistente-vencida', time() - 10);
        $this->login(101, 'pubid-navegador-velha', 0, '2000-01-01 00:00:00');
        $this->login(101, 'pubid-persistente-valida', time() + 3600);
        $this->chave(101, 'A', null);
        $this->chave(101, 'A', '2000-01-01 00:00:00');
        $this->chave(101, 'R', null);

        $resposta = $ana->get('perfil-usuario/?id=bia&id_usuarios=102');
        $linhas = $this->resumo($ana, $resposta);
        self::assertSame(['Desativado', '#seg-2fa'], $linhas['Segundo fator']);
        self::assertSame('2', $linhas['Sessões ativas'][0]);
        self::assertSame(['1', '/perfil-usuario/?aba=api-tokens'], $linhas['Chaves de API ativas'], 'sem poder emitir, mas com chave ativa, chega à lista para revogar');
        $this->sql("UPDATE usuarios_api_tokens SET status='R' WHERE id_usuarios=101");
        self::assertSame(['0', null], $this->resumo($ana, $ana->get('perfil-usuario/'))['Chaves de API ativas'], 'sem chave ativa nem emissão, não há aba nem link');

        $cartao = $this->cartao($resposta->html);
        foreach (['pubid', 'JBSWY3', 'bia@', 'ana@', '$2y$', 'c2f_pat', '203.0.113', 'otpauth'] as $proibido) {
            self::assertStringNotContainsStringIgnoringCase($proibido, $cartao, $proibido);
        }
        self::assertDoesNotMatchRegularExpression('/<(input|button|form|select|script)\b/i', $cartao, 'só leitura');
        foreach ($this->app->consultar('SELECT pubID FROM usuarios_tokens') as $token) {
            self::assertStringNotContainsString($token['pubID'], $cartao);
        }
    }

    public function testInstalacaoEContaSaoSeparadasERecuperacaoEContada(): void
    {
        $this->app->env(['AUTH_METHOD_EMAIL_ACTIVE' => 'true', 'EMAIL_ACTIVE' => 'true', 'EMAIL_HOST' => 'smtp.x', 'AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true',
            'AUTH_METHOD_META_ACTIVE' => 'true']);
        $admin = $this->entrar('admin');
        $this->sql("INSERT INTO usuarios_provedores (usuario_id, provider_name, provider_uid) VALUES (1, 'meta', 'uid-externo-777')");
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_recovery_codes='"
            . json_encode([usuario_recovery_code_hash('ABCD-2345'), usuario_recovery_code_hash('EFGH-6789')]) . "' WHERE id_usuarios=1");

        $resposta = $admin->get('perfil-usuario/');
        $linhas = $this->resumo($admin, $resposta);
        self::assertSame('Senha, Código por e-mail, Google', $linhas['Meios de entrada da instalação'][0]);
        self::assertSame('Senha, Código por e-mail, Facebook', $linhas['Cadastrados na sua conta'][0]);
        self::assertSame('Ativado (aplicativo) · códigos de recuperação restantes: 2', $linhas['Segundo fator'][0]);
        self::assertStringNotContainsString('uid-externo', $this->cartao($resposta->html));

        $this->sql('UPDATE usuarios SET two_factor_recovery_codes=NULL WHERE id_usuarios=1');
        self::assertSame('Ativado (aplicativo) · sem códigos de recuperação restantes', $this->resumo($admin)['Segundo fator'][0]);
        $this->sql("UPDATE usuarios SET two_factor_type='email', two_factor_recovery_codes='lixo' WHERE id_usuarios=1");
        self::assertSame('Ativado (e-mail) · códigos de recuperação: não foi possível conferir', $this->resumo($admin)['Segundo fator'][0]);
    }

    /** O código por e-mail só é meio de entrada quando o envio está ligado e tem servidor, lido como o runtime lê. */
    public function testCodigoPorEmailSoApareceComOEnvioLigado(): void
    {
        $admin = $this->entrar('admin');
        foreach ([['false', 'smtp.x', false], ['true', '', false], ['true', 'smtp.x', true], ['1', 'smtp.x', true]] as [$ativo, $servidor, $aparece]) {
            $this->app->env(['AUTH_METHOD_EMAIL_ACTIVE' => 'true', 'EMAIL_ACTIVE' => $ativo, 'EMAIL_HOST' => $servidor]);
            self::assertSame($aparece ? 'Senha, Código por e-mail' : 'Senha', $this->resumo($admin)['Meios de entrada da instalação'][0], "$ativo/$servidor");
        }
    }

    public function testValorVindoDoBancoSaiEscapado(): void
    {
        $admin = $this->entrar('admin');
        $this->sql("INSERT INTO usuarios_provedores (usuario_id, provider_name, provider_uid) VALUES (1, '<img src=x onerror=alert(1)>', 'u')");
        $cartao = $this->cartao($admin->get('perfil-usuario/')->html);
        self::assertStringNotContainsString('<img', $cartao);
        self::assertStringContainsString('&lt;img src=x', $cartao);
    }

    /** A limpeza geral já passou nesta sessão: a linha vencida continua no banco e mesmo assim não conta. */
    public function testSessaoDeNavegadorVencidaNaoContaAntesDaLimpeza(): void
    {
        $this->app->env(['SESSION_GARBAGETIME' => '3600']);
        $admin = $this->entrar('admin');
        $admin->get('perfil-usuario/');
        $this->login(1, 'pubid-navegador-vencida', 0, date('Y-m-d H:i:s', time() - 3700));
        self::assertSame('1', $this->resumo($admin)['Sessões ativas'][0]);
        $this->login(1, 'pubid-navegador-recente', 0, date('Y-m-d H:i:s', time() - 3500));
        self::assertSame('2', $this->resumo($admin)['Sessões ativas'][0]);
        self::assertCount(1, $this->app->consultar("SELECT 1 FROM usuarios_tokens WHERE pubID='pubid-navegador-vencida'"), 'a contagem não apaga nada');
    }

    public function testFonteQueFalhaNaoViraProtecaoNemZero(): void
    {
        $admin = $this->entrar('admin');
        $this->sql('ALTER TABLE usuarios_provedores RENAME TO provedores_fora');
        $this->sql('ALTER TABLE usuarios_api_tokens RENAME TO chaves_fora');
        $this->sql('ALTER TABLE usuarios RENAME COLUMN two_factor_type TO tipo_fora');

        $linhas = $this->resumo($admin);
        foreach (['Cadastrados na sua conta', 'Segundo fator', 'Chaves de API ativas'] as $rotulo) {
            self::assertSame(self::INDISPONIVEL, $linhas[$rotulo][0], $rotulo);
        }
        self::assertSame('1', $linhas['Sessões ativas'][0], 'as outras fontes continuam valendo');
    }

    public function testInglesETeclado(): void
    {
        $admin = $this->entrar('admin');
        $html = $admin->get('en/perfil-usuario/')->html;
        $cartao = $this->cartao($html);
        foreach (['Security summary', 'Sign-in methods of this installation', 'Set up on your account', 'Second factor', 'Disabled',
            'Current session', 'Active sessions', 'Active API keys', 'View sessions'] as $texto) {
            self::assertStringContainsString($texto, $cartao);
        }
        self::assertStringNotContainsString('resumo-', str_replace('seg-resumo', '', $cartao), 'variável sem tradução');
        // Alvos das âncoras existem e recebem o foco; o cartão vem antes do segundo fator.
        self::assertMatchesRegularExpression('/id="seg-2fa" tabindex="-1"/', $html);
        self::assertMatchesRegularExpression('/id="seg-contas" tabindex="-1"/', $html);
        self::assertLessThan(strpos($html, 'id="seg-2fa"'), strpos($html, 'id="seg-resumo"'));
    }

    // ===== Apoio

    private function entrar(string $usuario): CadastroHttpVisitante
    {
        $visitante = $this->app->visitante('203.0.113.' . (10 + strlen($usuario)));
        $resposta = $visitante->post('signin/', ['usuario' => $usuario, 'senha' => self::SENHA] + $visitante->get('signin/')->campos('_gestor-form-logar'));
        self::assertStringNotContainsString('signin', $resposta->local, $this->app->log('servidor'));

        return $visitante;
    }

    private function cartao(string $html): string
    {
        self::assertSame(1, preg_match('~<section id="seg-resumo".*?</section>~s', $html, $m), 'sem cartão: ' . $this->app->log('servidor'));

        return $m[0];
    }

    /** @return array<string,array{0:string,1:?string}> rótulo => [valor, endereço do link] */
    private function resumo(CadastroHttpVisitante $visitante, ?CadastroHttpResposta $resposta = null): array
    {
        $cartao = $this->cartao(($resposta ?? $visitante->get('perfil-usuario/'))->html);
        preg_match_all('~<dt[^>]*>(.*?)</dt>\s*<dd[^>]*>\s*<span>(.*?)</span>(.*?)</dd>~s', $cartao, $achados, PREG_SET_ORDER);
        $linhas = [];
        foreach ($achados as $linha) {
            $linhas[html_entity_decode($linha[1])] = [html_entity_decode($linha[2]), preg_match('~href="([^"]*)"~', $linha[3], $m) ? $m[1] : null];
        }

        return $linhas;
    }

    private function sql(string $sql): void
    {
        $banco = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $banco->exec('PRAGMA busy_timeout = 5000');
        $banco->exec($sql);
    }

    private function login(int $usuario, string $pubID, int $expiracao, ?string $criacao = null): void
    {
        $criacao ??= date('Y-m-d H:i:s');
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, pubID, pubIDValidation, expiration, ip, user_agent, data_criacao)
            VALUES ($usuario, '$pubID', 'x', $expiracao, '203.0.113.99', 'x', '$criacao')");
    }

    private function chave(int $usuario, string $status, ?string $expiracao): void
    {
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios, nome, token_hash, token_prefix, escopos, status, expiracao, data_criacao)
            VALUES ($usuario, 'c2f_pat teste', '" . bin2hex(random_bytes(32)) . "', 'c2f_pat', '[]', '$status', " . ($expiracao ? "'$expiracao'" : 'NULL') . ", '2026-01-01 00:00:00')");
    }
}

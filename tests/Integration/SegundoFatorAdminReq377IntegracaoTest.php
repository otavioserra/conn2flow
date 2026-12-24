<?php
declare(strict_types=1);

use Phinx\Config\Config;
use Phinx\Migration\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/2fa.php';

/** REQ-377 / BATCH-387: segundo fator de quem administra, com as migrations e o banco reais, em processos separados. */
final class SegundoFatorAdminReq377IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado {
        montar as private montarBase;
    }

    private const MIGRATIONS = ['20260706100000_add_two_factor_to_usuarios_table.php' => 'AddTwoFactorToUsuariosTable',
        '20260818100000_create_usuarios_api_tokens_table.php' => 'CreateUsuariosApiTokensTable',
        '20261223210000_create_usuarios_administracao_table.php' => 'CreateUsuariosAdministracaoTable',
        '20261223220000_add_two_factor_ultimo_passo_to_usuarios.php' => 'AddTwoFactorUltimoPassoToUsuarios'];
    private const LIGADA = ['AUTH_2FA_ADMIN_REQUIRED' => 'true'];
    private const SEGREDO = 'JBSWY3DPEHPK3PXP';

    private static string $migrations = '';

    /** Sem valor, a política não muda nada: mesma exigência de hoje para administrador, consumidor e equipe, e nenhuma sessão limitada. */
    #[DataProvider('motores')]
    public function testPoliticaDesligadaNaoMudaNada(string $motor): void
    {
        $this->montar($motor);
        $this->sessao(10, 's10', 'password');
        $passos = $esperado = [];
        foreach (['' => '', 'app' => 'app', 'email' => 'email'] as $fator) {
            $passos[] = ['sql', $fator === '' ? 'UPDATE usuarios SET two_factor_enabled=0' : "UPDATE usuarios SET two_factor_enabled=1, two_factor_type='$fator'"];
            $esperado[] = true;
            foreach ([[], ['AUTH_2FA_ADMIN_REQUIRED' => ''], ['AUTH_2FA_ADMIN_REQUIRED' => 'false']] as $politica) {
                foreach (['true', 'false'] as $exige) {
                    foreach ([10, 12, 15] as $conta) {
                        $passos[] = ['chamar', 'two_factor_exigencia', [$conta], [], $politica + ['AUTH_2FA_REQUIRED' => $exige]];
                        $esperado[] = $fator !== '' ? ['exigido' => true, 'modo' => 'verify', 'tipo' => $fator, 'admin' => false, 'fator_atual' => $fator]
                            : ['exigido' => $exige === 'true', 'modo' => $exige === 'true' ? 'setup' : '', 'tipo' => '', 'admin' => false, 'fator_atual' => ''];
                    }
                }
            }
            $passos[] = $this->limitada(10, 's10');
            $esperado[] = false;
        }
        self::assertSame($esperado, $this->passos($passos));
    }

    #[DataProvider('motores')]
    public function testQuemAPoliticaAlcanca(string $motor): void
    {
        $this->montar($motor);
        $this->passos([['conceder', 10]]);
        $exigencia = static fn(int $conta) => ['chamar', 'two_factor_exigencia', [$conta], [], self::LIGADA];
        // 10 com vínculo, 11 só com o perfil. Consumidor, equipe e conta de host seguem como hoje; inativa não é alcançada.
        $this->sql('UPDATE usuarios SET id_hosts=7 WHERE id_usuarios=16');
        $this->sql('UPDATE usuarios SET id_usuarios_perfis=1 WHERE id_usuarios=16');
        self::assertSame([true, true, false, false, false, false], $this->passos(array_map(static fn($c) => ['chamar', 'two_factor_admin_alvo', [$c]], [10, 11, 12, 14, 15, 16])));

        $setup = ['exigido' => true, 'modo' => 'setup', 'tipo' => '', 'admin' => true, 'fator_atual' => ''];
        $livre = ['exigido' => false, 'modo' => '', 'tipo' => '', 'admin' => false, 'fator_atual' => ''];
        self::assertSame([$setup, $setup, $livre, $livre], $this->passos([$exigencia(10), $exigencia(11), $exigencia(12), $exigencia(15)]));
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='email'");
        $email = ['exigido' => true, 'modo' => 'verify', 'tipo' => 'email', 'admin' => false, 'fator_atual' => 'email'];
        self::assertEquals([['fator_atual' => 'email'] + $setup, $email], $this->passos([$exigencia(10), $exigencia(12)]));
        $this->sql("UPDATE usuarios SET two_factor_type='app'");
        self::assertSame([['exigido' => true, 'modo' => 'verify', 'tipo' => 'app', 'admin' => true, 'fator_atual' => 'app']], $this->passos([$exigencia(10)]));
        // Consumidor promovido no banco é alcançado na requisição seguinte.
        $this->sql('UPDATE usuarios SET id_usuarios_perfis=3, two_factor_enabled=0 WHERE id_usuarios=12');
        self::assertSame([$setup], $this->passos([$exigencia(12)]));
        // Perfil ilegível com a política ligada: recusa em vez de liberar. Desligada, nem lê.
        $this->sql('DROP TABLE usuarios_perfis_modulos');
        self::assertSame(['indisponivel', ''], array_column($this->passos([$exigencia(12), ['chamar', 'two_factor_exigencia', [12], [], ['AUTH_2FA_ADMIN_REQUIRED' => 'false']]]), 'modo'));
    }

    #[DataProvider('motores')]
    public function testSessaoLimitadaSoPassaComSenhaEAplicativo(string $motor): void
    {
        $this->montar($motor);
        $metodos = ['password+2fa' => false, 'password' => true, 'google+2fa' => true, 'session+2fa' => true, 'email_code' => true, 'email_code+2fa' => true, '' => true];
        foreach (array_keys($metodos) as $i => $metodo) $this->sessao(10, "s$i", $metodo);
        $this->sql('UPDATE usuarios_tokens SET metodo_login=NULL WHERE metodo_login=\'\'');
        $passos = array_map(fn($i) => $this->limitada(10, "s$i", self::LIGADA), array_keys(array_keys($metodos)));

        self::assertSame(array_fill(0, 7, true), $this->passos($passos), 'sem aplicativo ativo, nenhuma sessão é plena');
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='" . self::SEGREDO . "'");
        self::assertSame(array_values($metodos), $this->passos($passos));

        $this->sessao(10, 'd', 'distributed+2fa');
        $this->sessao(12, 'c', 'password');
        $this->sessao(10, 'ds', 'distributed');
        $sessao = ['usuario-id' => 10, 'usuario-token-id' => 's1'];
        $iframe = static fn(string $token, array $contexto) => ['chamar', 'admin_sessao_limitada', [['id_usuarios' => 10]], ['usuario-id' => 10, 'usuario-token-id' => $token] + $contexto, self::LIGADA];
        $modulo = ['distributed-context' => ['modulo' => 'orders']];
        self::assertSame([false, true, true, true, false, true, false, false], $this->passos([
            $iframe('d', $modulo), $iframe('ds', $modulo), $iframe('s1', $modulo), // O par sem a marca não abre nem dentro do iframe.
            $this->limitada(10, 'd', self::LIGADA), // O mesmo cookie reenviado fora do iframe.
            $iframe('d', ['distributed-frame' => ['tipo' => 'portal']]), $iframe('d', ['distributed-frame' => ['tipo' => 'login']]),
            $iframe('s1', ['distributed-context' => ['modulo' => 'orders', 'delegado' => true]]), // Operador de outra instalação: o número da conta não é o daqui.
            $this->limitada(10, 'ds', ['AUTH_2FA_ADMIN_REQUIRED' => 'false']),
        ]));
        self::assertSame([true, false, false, false, false], $this->passos([
            $this->limitada(10, 'apagada', self::LIGADA),
            $this->limitada(12, 'c', self::LIGADA),
            ['chamar', 'admin_sessao_limitada', [['id_usuarios' => 10, 'api_token' => true]], $sessao, self::LIGADA],
            ['chamar', 'admin_sessao_limitada', [['id_usuarios' => 10, 'oauth_canal' => 'mobile']], $sessao, self::LIGADA],
            ['chamar', 'admin_sessao_limitada', [['id_usuarios' => 11]], $sessao, self::LIGADA], // Pergunta sobre outra pessoa.
        ]));
    }

    /** Credencial que valeria sem o segundo fator não nasce em sessão limitada. */
    #[DataProvider('motores')]
    public function testSessaoLimitadaNaoEmiteCredencial(string $motor): void
    {
        $this->montar($motor);
        $this->sql('DROP TABLE usuarios_api_tokens');
        $this->sql('CREATE TABLE usuarios_api_tokens (id_usuarios_api_tokens INTEGER PRIMARY KEY' . ($motor === 'mariadb' ? ' AUTO_INCREMENT' : '') . ', id_usuarios INTEGER, nome VARCHAR(80), token_prefix VARCHAR(20),'
            . ' token_hash VARCHAR(64), escopos VARCHAR(200), escopos_versao INTEGER, status CHAR(1), data_criacao DATETIME, data_modificacao DATETIME, expiracao DATETIME)');
        $this->sessao(10, 'senha', 'password');
        $this->sessao(10, 'plena', 'password+2fa');
        foreach (['distributed', 'distributed+2fa'] as $metodo) $this->sessao(10, $metodo, $metodo);
        $this->sessao(12, 'consumidor', 'password');
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app'");
        $chave = static fn(string $sessao, array $env) => ['chamar', 'usuario_api_token_gerar', [10, 'integração', ['read']], ['usuario-id' => 10, 'usuario-token-id' => $sessao], $env];
        $this->passos([$chave('senha', self::LIGADA), ['chamar', 'autenticacao_distribuido_gerar_tokens', [10], ['usuario-id' => 10, 'usuario-token-id' => 'senha'], self::LIGADA]]);
        self::assertSame([0, 0], [count($this->linhas('SELECT * FROM usuarios_api_tokens WHERE id_usuarios=10')), count($this->linhas('SELECT * FROM oauth2_tokens'))]);
        $this->passos([$chave('plena', self::LIGADA), $chave('senha', ['AUTH_2FA_ADMIN_REQUIRED' => 'false'])]);
        self::assertCount(2, $this->linhas('SELECT * FROM usuarios_api_tokens WHERE id_usuarios=10'));

        // A sessão do painel distribuído nunca cria chave de quem a política alcança, nem quando o par dela foi provado.
        foreach (['distributed', 'distributed+2fa'] as $sessao) {
            foreach ([[], ['distributed-context' => ['modulo' => 'orders']]] as $contexto) {
                $passo = $chave($sessao, self::LIGADA);
                $passo[3] += $contexto;
                self::assertSame([false], $this->passos([$passo]), $sessao);
            }
        }
        // Sessão de outra pessoa não prova; consumidor e política desligada seguem como antes.
        $deOutra = $chave('plena', self::LIGADA);
        $deOutra[3]['usuario-id'] = 12;
        self::assertSame([false], $this->passos([$deOutra]));
        $consumidor = ['chamar', 'usuario_api_token_gerar', [12, 'integração', ['read']], ['usuario-id' => 12, 'usuario-token-id' => 'consumidor'], self::LIGADA];
        $this->passos([$consumidor, $chave('distributed', ['AUTH_2FA_ADMIN_REQUIRED' => 'false'])]);
        self::assertSame([3, 1], [count($this->linhas('SELECT * FROM usuarios_api_tokens WHERE id_usuarios=10')), count($this->linhas("SELECT * FROM usuarios_api_tokens WHERE id_usuarios=12 AND nome='integração'"))]);
    }

    /** A sessão do app comprovada só vale enquanto a conta alcançada usa o aplicativo. */
    #[DataProvider('motores')]
    public function testSessaoDoAppSegueAPolitica(string $motor): void
    {
        $this->montar($motor);
        $pendente = static fn(int $conta, bool $comprovado, array $env = self::LIGADA, string $canal = 'mobile') => ['chamar', 'oauth2_segundo_fator_pendente', [$conta, $canal, $comprovado], [], $env];
        $passos = [$pendente(10, true), $pendente(10, false), $pendente(12, true), $pendente(12, false), $pendente(10, true, ['AUTH_2FA_ADMIN_REQUIRED' => 'false']),
            $pendente(10, false, self::LIGADA, 'distributed'), $pendente(10, true, self::LIGADA, 'distributed'), $pendente(12, false, self::LIGADA, 'distributed'), $pendente(10, false, ['AUTH_2FA_ADMIN_REQUIRED' => 'false'], 'distributed')];
        self::assertSame([true, true, false, false, false, true, true, false, false], $this->passos($passos));
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='email'");
        self::assertSame([true, true, false, true, false, true, true, false, false], $this->passos($passos), 'código por e-mail não basta para quem administra');
        $this->sql("UPDATE usuarios SET two_factor_type='app'");
        self::assertSame([false, true, false, true, false, true, false, false, false], $this->passos($passos));
        $this->sql('DROP TABLE usuarios_perfis_modulos');
        self::assertSame([true, false], $this->passos([$pendente(10, true), $pendente(10, true, ['AUTH_2FA_ADMIN_REQUIRED' => 'false'])]), 'sem conseguir ler, com a política ligada, não emite');
    }

    #[DataProvider('motores')]
    public function testCodigoDoAplicativoValeUmaVez(string $motor): void
    {
        $this->montar($motor);
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='" . self::SEGREDO . "'");
        $passo = intdiv(time(), 30);
        [$atual, $seguinte] = [two_factor_hotp(self::SEGREDO, $passo), two_factor_hotp(self::SEGREDO, $passo + 1)];
        $aceitar = static fn(int $conta, string $codigo, string $funcao = 'two_factor_totp_aceitar') => ['chamar', $funcao, [$conta, $codigo]];
        self::assertSame([true, false, false, true, false, true], $this->passos([
            $aceitar(12, $atual), $aceitar(12, $atual), $aceitar(12, $atual, 'two_factor_conferir_codigo'), // O login do app usa a mesma regra.
            $aceitar(12, $seguinte), $aceitar(12, $atual), $aceitar(13, $atual),
        ]));
        for ($i = 0; $i < 3; $i++) {
            $this->sql('UPDATE usuarios SET two_factor_ultimo_passo=NULL');
            $codigo = two_factor_hotp(self::SEGREDO, intdiv(time(), 30));
            self::assertSame([false, true], $this->juntos([$aceitar(10, $codigo)], [$aceitar(10, $codigo)]), 'dois pedidos juntos');
        }
        // Migração pendente: vale a conferência de antes, e só ela.
        $this->sql('ALTER TABLE usuarios DROP COLUMN two_factor_ultimo_passo');
        $codigo = two_factor_hotp(self::SEGREDO, intdiv(time(), 30));
        self::assertSame([true, true, false], $this->passos([$aceitar(10, $codigo), $aceitar(10, $codigo), $aceitar(10, 'abc')]));
    }

    #[DataProvider('motores')]
    public function testLigarETrocarOAplicativo(string $motor): void
    {
        $this->montar($motor);
        $novo = 'KRSXG5CTMVRXEZLU';
        $codigo = static fn(string $segredo, int $mais = 0) => two_factor_hotp($segredo, intdiv(time(), 30) + $mais);
        $ligar = static fn(string $segredo, string $codigo, ?array $anterior = null, array $hashes = ['h1', 'h2']) => ['chamar', 'two_factor_app_ligar', [10, $segredo, $codigo, $hashes, $anterior]];
        $antigo = ['tipo' => 'app', 'segredo' => self::SEGREDO];
        self::assertSame([false, true, false, false], $this->passos([
            $ligar(self::SEGREDO, $codigo($novo)), $ligar(self::SEGREDO, $codigo(self::SEGREDO)),
            $ligar($novo, $codigo($novo)), // Já tem fator.
            ['chamar', 'two_factor_totp_aceitar', [10, $codigo(self::SEGREDO, -1)]], // O código da matrícula, e os anteriores, já foram usados.
        ]));
        self::assertSame([['two_factor_type' => 'app', 'two_factor_recovery_codes' => '["h1","h2"]']], $this->linhas('SELECT two_factor_type, two_factor_recovery_codes FROM usuarios WHERE id_usuarios=10'));
        self::assertSame([false, true], $this->juntos([$ligar($novo, $codigo($novo), $antigo, ['a'])], [$ligar('MFRGGZDFMZTWQ2LK', $codigo('MFRGGZDFMZTWQ2LK'), $antigo, ['b'])]), 'duas trocas juntas');
        $linha = $this->linhas('SELECT two_factor_secret, two_factor_recovery_codes FROM usuarios WHERE id_usuarios=10')[0];
        self::assertSame($linha['two_factor_secret'] === $novo ? '["a"]' : '["b"]', $linha['two_factor_recovery_codes']);
    }

    #[DataProvider('motores')]
    public function testEncerrarAcessosDesfazComATransacao(string $motor): void
    {
        $this->montar($motor);
        foreach ([[10, 'a'], [10, 'b'], [12, 'c']] as [$conta, $sessao]) $this->sessao($conta, $sessao, 'password');
        $this->sql('INSERT INTO oauth2_tokens (id_usuarios) VALUES (10), (12)');
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios) VALUES (58, 10)");
        $restam = fn() => [array_column($this->linhas('SELECT pubID FROM usuarios_tokens ORDER BY pubID'), 'pubID'), count($this->linhas('SELECT id_usuarios FROM oauth2_tokens')), count($this->linhas('SELECT id_usuarios FROM usuarios_api_tokens'))];

        self::assertSame([true], $this->passos([['chamar', 'two_factor_encerrar_acessos', [10, 'b']]]));
        self::assertSame([['b', 'c'], 1, 2], $restam());
        self::assertSame([true], $this->passos([['chamar', 'two_factor_encerrar_acessos', [10]]]));
        self::assertSame([['c'], 1, 2], $restam());
        $this->sql('DROP TABLE oauth2_tokens');
        self::assertSame([false], $this->passos([['chamar', 'two_factor_encerrar_acessos', [12]]]), 'quem chama desfaz a transação');
    }

    /** O aviso sai com SMTP; sem ele, a mudança fica no histórico e a tela sabe que o e-mail não saiu. */
    #[DataProvider('motores')]
    public function testAvisoAoTitular(string $motor): void
    {
        $this->montar($motor);
        $avisar = ['chamar', 'two_factor_notificar', [10, 'trocado']];
        self::assertSame([false], $this->passos([$avisar]), 'sem os textos');
        self::assertSame([], $this->linhas('SELECT id FROM historico'));

        $this->sql("INSERT INTO variaveis VALUES ('two-factor-mail-subject','pt-br','perfil-usuario','Assunto'), ('two-factor-mail-trocado','pt-br','perfil-usuario','Aparelho trocado.')");
        $this->sql("INSERT INTO componentes (id, language, html) VALUES ('layout-email-segundo-fator','pt-br','Oi #nome#. #mudanca# #data#')");
        $this->sql("INSERT INTO layouts (id, language, html) VALUES ('layout-emails','pt-br','<body><!-- mail#corpo --></body>')");
        $this->sql("UPDATE usuarios SET nome='<b>a</b>' WHERE id_usuarios=10");
        self::assertSame([false], $this->passos([$avisar]), 'SMTP desligado');
        self::assertSame([true, false], $this->passos([['smtp', true], $avisar]), 'SMTP com erro');
        self::assertFileDoesNotExist($this->pasta . '/correio.log');
        self::assertSame([true, true], $this->passos([['smtp'], $avisar]), (string)@file_get_contents($this->pasta . '/erros.log'));
        $mensagem = json_decode((string)file_get_contents($this->pasta . '/correio.log'), true);
        self::assertSame([['u10@example.invalid'], 'Assunto'], [$mensagem[0], $mensagem[1]]);
        self::assertStringContainsString('Oi &lt;b&gt;a&lt;/b&gt;. Aparelho trocado. ' . date('Y-'), $mensagem[2]);
        self::assertSame(array_fill(0, 3, ['modulo' => 'perfil-usuario', 'alteracao_txt' => 'Aparelho trocado.']), $this->linhas('SELECT modulo, alteracao_txt FROM historico WHERE id=10'));
    }

    /** Dois pedidos juntos com nove falhas: só um confere o código. No acerto a reserva volta; no erro, fica. */
    public function testReservaDoLimiteEAtomica(): void
    {
        $this->montar('sqlite');
        $logs = ['logs-path' => $this->pasta . '/'];
        $chamar = static fn(string $funcao, int $conta = 10) => ['chamar', $funcao, [$conta], $logs];
        try {
            for ($rodada = 0; $rodada < 4; $rodada++) {
                self::assertSame([true, ...array_fill(0, 9, true)], $this->passos([$chamar('two_factor_limite_limpar'), ...array_fill(0, 9, $chamar('two_factor_limite_reservar'))]));
                self::assertSame([false, true], $this->juntos([$chamar('two_factor_limite_reservar')], [$chamar('two_factor_limite_reservar')]));
            }
            self::assertSame([false, null, true, null, true, true, false], $this->passos([$chamar('two_factor_limite'), $chamar('two_factor_limite_devolver'), $chamar('two_factor_limite'),
                $chamar('two_factor_limite_devolver', 12), $chamar('two_factor_limite', 12), $chamar('two_factor_limite_reservar'), $chamar('two_factor_limite_reservar')]));
        } finally {
            array_map('unlink', glob($this->pasta . '/api/*') ?: []);
            @rmdir($this->pasta . '/api');
        }
    }

    /** Navegador e app somam no mesmo contador, sem depender do IP; outra conta não é afetada. */
    public function testLimitePorConta(): void
    {
        $this->montar('sqlite');
        $logs = ['logs-path' => $this->pasta . '/'];
        $limite = static fn(int $conta, bool $registrar = false) => ['chamar', 'two_factor_limite', [$conta, $registrar], $logs];
        $app = ['chamar', 'autenticacao_limite_tentativas', ['2fa:10', true, false], $logs];
        self::assertSame([...array_fill(0, 9, true), false, false, true, true, true], $this->passos([...array_fill(0, 5, $limite(10, true)), ...array_fill(0, 4, $app),
            $limite(10, true), $limite(10), $limite(12), ['chamar', 'two_factor_limite_limpar', [10], $logs], $limite(10)]));
        array_map('unlink', glob($this->pasta . '/api/*') ?: []);
        rmdir($this->pasta . '/api');
    }

    #[DataProvider('motores')]
    public function testLigarAPoliticaNoAmbiente(string $motor): void
    {
        $this->montar($motor);
        $senha = password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]);
        $this->sql("UPDATE usuarios SET senha='$senha', two_factor_enabled=1, two_factor_type='app', two_factor_secret='" . self::SEGREDO . "', two_factor_recovery_codes='[\"h\"]' WHERE id_usuarios=10");
        $this->sessao(10, 'plena', 'password+2fa');
        $this->sessao(10, 'social', 'google+2fa');
        $avaliar = static fn(string $sessao, array $gravar = self::LIGADA, array $antes = []) => ['chamar', 'admin_environment_entrada_avaliar', [$gravar, $antes], ['usuario-id' => 10, 'usuario-token-id' => $sessao]];
        self::assertSame(['POLITICA_SEM_TOTP'], $this->passos([$avaliar('plena')]), 'aplicativo sem vínculo não basta');
        self::assertSame(['OK', 'OK', 'POLITICA_OPERADOR', 'AUTORIDADE_INDISPONIVEL', 'OK', 'POLITICA_SEM_APLICATIVO'], $this->passos([['conceder', 10],
            $avaliar('plena'), $avaliar('social'), $avaliar('apagada'), $avaliar('social', ['AUTH_2FA_ADMIN_REQUIRED' => 'false'], self::LIGADA),
            $avaliar('plena', self::LIGADA + ['AUTH_2FA_METHOD_APP' => 'false']),
        ]));
        self::assertSame([['perfil' => '1', 'fator' => 'app', 'senha' => true, 'codigos' => 1], ['perfil' => '3', 'fator' => '', 'senha' => false, 'codigos' => 0]],
            array_values($this->passos([['chamar', 'admin_environment_entrada_contas', [[10, 11]]]])[0]));
        // O filtro do projeto não passa por cima da política.
        self::assertSame(['POLITICA_OPERADOR'], $this->passos([$avaliar('social')], ['entrada.decidir' => ['ok' => true]]));
    }

    #[DataProvider('motores')]
    public function testMigrationRodaDeNovo(string $motor): void
    {
        $this->montar($motor);
        $this->sql('UPDATE usuarios SET two_factor_ultimo_passo=59000000 WHERE id_usuarios=10');
        $this->sql('DELETE FROM phinxlog WHERE version=20261223220000');
        $this->migrar();
        self::assertSame(['59000000', ''], array_map(static fn($l) => (string)$l['two_factor_ultimo_passo'], $this->linhas('SELECT two_factor_ultimo_passo FROM usuarios WHERE id_usuarios IN (10,11) ORDER BY id_usuarios')));
    }

    // ===== Apoio

    public static function setUpBeforeClass(): void
    {
        self::$migrations = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda5_e_' . bin2hex(random_bytes(6));
        mkdir(self::$migrations, 0700);
        // Os arquivos reais, uma vez só: outro teste do mesmo processo pode já ter carregado a classe.
        foreach (self::MIGRATIONS as $arquivo => $classe) {
            file_put_contents(self::$migrations . '/' . $arquivo, "<?php\nif (!class_exists('$classe', false)) require_once " . var_export(CONN2FLOW_GESTOR_ROOT . '/db/migrations/' . $arquivo, true) . ";\n");
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (array_keys(self::MIGRATIONS) as $arquivo) unlink(self::$migrations . '/' . $arquivo);
        rmdir(self::$migrations);
    }

    private function montar(string $motor): void
    {
        $this->montarBase($motor, '1');
        foreach (['usuarios_administracao', 'phinxlog', 'variaveis', 'componentes', 'layouts'] as $tabela) $this->sql("DROP TABLE IF EXISTS $tabela");
        foreach (['usuarios_tokens ADD pubID VARCHAR(80)', 'usuarios_tokens ADD metodo_login VARCHAR(64)', 'historico ADD alteracao_txt TEXT'] as $coluna) $this->sql("ALTER TABLE $coluna");
        $this->sql('CREATE TABLE variaveis (id VARCHAR(80), language VARCHAR(10), modulo VARCHAR(80), valor TEXT)');
        $visual = 'id VARCHAR(80), language VARCHAR(10), modulo VARCHAR(80), plugin VARCHAR(80), status CHAR(1), html TEXT, css TEXT, css_precompiled TEXT, css_compiled TEXT, html_extra_head TEXT';
        $this->sql("CREATE TABLE componentes (id_componentes INTEGER, $visual)");
        $this->sql("CREATE TABLE layouts (id_layouts INTEGER, $visual, framework_css VARCHAR(40))");
        $this->migrar();
    }

    private function migrar(): void
    {
        $banco = $this->banco['tipo'] === 'sqlite' ? ['adapter' => 'sqlite', 'name' => $this->banco['nome'], 'suffix' => '']
            : ['adapter' => 'mysql', 'host' => $this->banco['host'], 'user' => $this->banco['usuario'], 'pass' => $this->banco['senha'], 'name' => $this->banco['nome'], 'charset' => 'utf8mb4'];
        $config = new Config(['paths' => ['migrations' => self::$migrations], 'environments' => ['default_migration_table' => 'phinxlog', 'teste' => $banco]]);
        $manager = new Manager($config, new ArrayInput([]), new NullOutput());
        $manager->migrate('teste');
        $manager->getEnvironment('teste')->getAdapter()->disconnect();
    }

    private function sessao(int $conta, string $pubID, string $metodo): void
    {
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, pubID, metodo_login) VALUES ($conta, '$pubID', '$metodo')");
    }

    private function limitada(int $conta, string $sessao, array $env = []): array
    {
        return ['chamar', 'admin_sessao_limitada', [['id_usuarios' => $conta]], ['usuario-id' => $conta, 'usuario-token-id' => $sessao], $env];
    }

    /** @return array<int,array<string,mixed>> */
    private function linhas(string $sql): array
    {
        $r = $this->conexao()->query($sql);

        return $r instanceof PDOStatement ? $r->fetchAll(PDO::FETCH_ASSOC) : $r->fetch_all(MYSQLI_ASSOC);
    }
}

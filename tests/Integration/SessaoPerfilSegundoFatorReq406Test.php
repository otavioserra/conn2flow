<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/2fa.php';

/**
 * REQ-406 / BATCH-416 — a situação da conta, do perfil e do segundo fator vale agora, por HTTP no roteador real.
 *
 * As mudanças de conta e perfil são feitas direto no banco: é o "outro canal" do V7 e do V8. Semente do Core:
 * `administradores` é o perfil 1 em inglês e o 3 em PT-BR.
 */
final class SessaoPerfilSegundoFatorReq406Test extends TestCase
{
    private const SENHA = 'OperadorReq406!';
    private const SEGREDO = 'JBSWY3DPEHPK3PXP';
    /** O limite de requisições da API usa `ON DUPLICATE KEY`, que o SQLite não tem: só essa instrução é traduzida. */
    private const PRELUDIO = <<<'PHP'
<?php
banco_conectar();
$_BANCO['conexao'] = new class($_BANCO['conexao']) {
    public function __construct(private PDO $pdo) {}
    public function __call($nome, $args) { return $this->pdo->$nome(...$args); }
    public function query($sql) {
        $quebrar = getenv('C2F_CADASTRO_WORKSPACE') . '/quebrar';
        if (is_file(dirname($quebrar) . '/consultas')) file_put_contents(dirname($quebrar) . '/consultas', $sql . "\n", FILE_APPEND);
        if (is_file($quebrar) && preg_match(file_get_contents($quebrar), $sql)) throw new PDOException('falha simulada');
        if (str_starts_with($sql, 'INSERT INTO api_rate_limits')) $sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT DO UPDATE SET', $sql);
        return $this->pdo->query($sql);
    }
};
PHP;

    /** @var CadastroHttpIsolado[] */
    private array $apps = [];
    private CadastroHttpIsolado $app;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = $this->instalar();
    }

    protected function tearDown(): void
    {
        foreach ($this->apps as $app) $app->encerrar();
        $this->apps = [];
    }

    // ===== V7: conta

    public function testContaInativaOuRemovidaPerdeASessaoAbertaSemLacoESemTrancarARecuperacao(): void
    {
        foreach (["UPDATE usuarios SET status='I' WHERE usuario='pessoa3'", "UPDATE usuarios SET status='D' WHERE usuario='pessoa3'", "DELETE FROM usuarios WHERE usuario='pessoa3'"] as $indice => $sql) {
            $app = $indice ? $this->instalar() : $this->app;
            $pessoa = $this->entrar($app, 'pessoa3', '203.0.113.1');
            $csrf = $pessoa->get('dashboard/')->csrf();
            $outraAba = clone $pessoa;
            $colega = $this->entrar($app, 'admin', '203.0.113.2');

            $this->sql($app, $sql);

            $ajax = $outraAba->ajax('dashboard/', 'widgets-layouts', [], $csrf);
            self::assertSame(401, $ajax->status, "$sql: " . $ajax->html);
            self::assertSame(['signin/', 'AUTH_REQUIRED'], [$ajax->json()['redirect'], $ajax->json()['code']]);

            $recusa = $pessoa->get('dashboard/');
            self::assertSame('/signin', rtrim($recusa->local, '/'), $sql);
            $entrada = $pessoa->get('signin/');
            self::assertSame([200, ''], [$entrada->status, $entrada->local], 'a entrada abre: não há laço');
            self::assertNotSame([], $entrada->campos('_gestor-form-logar'));
            self::assertSame([200, ''], [$pessoa->get('forgot-password/')->status, $pessoa->get('forgot-password/')->local]);
            self::assertStringNotContainsString('dashboard', $pessoa->get('signout/')->local);

            self::assertSame(200, $colega->get('dashboard/')->status, 'outra conta da mesma instalação segue');
        }
    }

    public function testContaInativaNaoGanhaTokenNovoNaRenovacao(): void
    {
        $pessoa = $this->entrar($this->app, 'pessoa3', '203.0.113.1', ['permanecer-logado' => '1']);
        $this->sql($this->app, "UPDATE usuarios_tokens SET data_criacao=datetime('now','-10 days')");
        $this->sql($this->app, "UPDATE usuarios SET status='I' WHERE usuario='pessoa3'");
        $antes = $this->app->consultar('SELECT id_usuarios_tokens FROM usuarios_tokens');
        self::assertCount(1, $antes);

        self::assertSame('/signin', rtrim($pessoa->get('dashboard/')->local, '/'));
        self::assertSame($antes, $this->app->consultar('SELECT id_usuarios_tokens FROM usuarios_tokens'));
    }

    /** REQ-377: a sessão antiga só sai quando a nova foi gravada. */
    public function testRenovacaoQueNaoGravaMantemASessao(): void
    {
        $pessoa = $this->entrar($this->app, 'pessoa3', '203.0.113.1', ['permanecer-logado' => '1']);
        $this->sql($this->app, "UPDATE usuarios_tokens SET data_criacao=datetime('now','-10 days')");
        $sessoes = fn() => $this->app->consultar('SELECT pubID FROM usuarios_tokens');
        $antiga = $sessoes();
        $cookies = $pessoa->cookies;
        self::assertCount(1, $antiga);

        $this->quebrar('/^INSERT\s+INTO\s+`?usuarios_tokens/i');
        self::assertSame(200, $pessoa->get('dashboard/')->status);
        self::assertSame($antiga, $sessoes());
        self::assertSame($cookies, $pessoa->cookies, 'nenhum cookie de uma sessão que não existe');

        $this->quebrar(null);
        self::assertSame(200, $pessoa->get('dashboard/')->status);
        self::assertCount(1, $sessoes());
        self::assertNotSame($antiga, $sessoes(), 'renovada: a antiga saiu');
        self::assertSame(200, $pessoa->get('dashboard/')->status, 'o cookie novo vale');
    }

    public function testInstalacoesNaoSeAfetam(): void
    {
        $outra = $this->instalar();
        $aqui = $this->entrar($this->app, 'pessoa3', '203.0.113.1');
        $la = $this->entrar($outra, 'pessoa3', '203.0.113.1');
        $this->sql($outra, "UPDATE usuarios SET status='I' WHERE usuario='pessoa3'");
        $this->sql($outra, "UPDATE usuarios_perfis SET status='I'");

        self::assertSame(200, $aqui->get('dashboard/')->status);
        self::assertSame('/signin', rtrim($la->get('dashboard/')->local, '/'));

        $forasteiro = $outra->visitante('203.0.113.9');
        $forasteiro->cookies = $aqui->cookies;
        self::assertSame('/signin', rtrim($forasteiro->get('dashboard/')->local, '/'), 'a sessão de uma não abre a outra');
    }

    public function testFalhaMomentaneaDeLeituraRecusaSoARequisicao(): void
    {
        $pessoa = $this->entrar($this->app, 'pessoa3', '203.0.113.1');
        $this->quebrar('/^SELECT status\s+FROM usuarios WHERE/i');
        self::assertSame('/signin', rtrim($pessoa->get('dashboard/')->local, '/'), 'sem ler a conta, não entra');
        [$status, $json, $bruto] = $this->login('pessoa3');
        self::assertSame([503, 'session_unavailable'], [$status, $json['details']['code'] ?? $bruto], 'não é limite de sessões');
        $this->quebrar(null);
        self::assertSame(200, $pessoa->get('dashboard/')->status, 'o mesmo navegador segue logado');
    }

    // ===== V8: perfil

    public function testSairExigeSoSessaoValida(): void
    {
        $casos = [];
        foreach (["status='I'", "status='D'", 'status=NULL'] as $mudanca) $casos[$mudanca] = "UPDATE usuarios_perfis SET $mudanca WHERE id_usuarios_perfis=3";
        foreach (['0', 'NULL', '9999'] as $perfil) $casos["perfil $perfil"] = "UPDATE usuarios SET id_usuarios_perfis=$perfil WHERE usuario='pessoa3'";
        // O caminho pertence ao projeto e ao idioma: o que identifica a saída é o módulo e a opção da página.
        $casos['caminho do projeto'] = "UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=3; UPDATE paginas SET caminho='sair-daqui/' WHERE modulo='perfil-usuario' AND opcao='signout'";
        $n = 0;
        foreach ($casos as $caso => $sql) {
            $this->sql($this->app, "UPDATE usuarios_perfis SET status='A' WHERE id_usuarios_perfis=3; UPDATE usuarios SET id_usuarios_perfis=3 WHERE usuario='pessoa3'");
            $pessoa = $this->entrar($this->app, 'pessoa3', '203.0.113.' . ++$n);
            $csrf = $pessoa->get('dashboard/')->csrf();
            $this->sql($this->app, $sql);
            $rota = $caso === 'caminho do projeto' ? 'sair-daqui/' : 'signout/';
            $tokens = fn() => count($this->app->consultar('SELECT 1 FROM usuarios_tokens WHERE id_usuarios=103'));
            $cookies = count($pessoa->cookies);

            // A exceção é só da saída: a mesma rota não abre outra opção nem ação AJAX do módulo.
            self::assertSame(403, $pessoa->get($rota . '?opcao=editar')->status, $caso);
            self::assertSame(403, $pessoa->ajax($rota, 'preferencia-salvar', [], $csrf)->status, $caso);
            self::assertSame(1, $tokens(), $caso);

            $saida = $pessoa->get($rota);
            self::assertSame([302, '/signin'], [$saida->status, rtrim($saida->local, '/')], $caso);
            self::assertSame(0, $tokens(), "$caso: token apagado");
            self::assertLessThan($cookies, count(array_filter($pessoa->cookies, static fn($c) => $c !== '' && $c !== 'deleted')), "$caso: cookie encerrado");
            self::assertSame('/signin', rtrim($pessoa->get('dashboard/')->local, '/'), $caso);
        }
    }

    public function testAcessoRestritoAoSiteSegueOPerfilVigente(): void
    {
        foreach (['3', null] as $lista) {
            $this->app->env(['SITE_RESTRICTED_ACCESS' => 'true', 'SITE_RESTRICTED_PROFILES' => $lista]);
            $pessoa = $this->entrar($this->app, 'pessoa3', '203.0.113.1');
            self::assertSame(200, $pessoa->get('/')->status);
            $this->sql($this->app, "UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=3");
            self::assertSame(403, $pessoa->get('/')->status, 'lista ' . json_encode($lista));
            $this->app->env(['SITE_RESTRICTED_ACCESS' => null, 'SITE_RESTRICTED_PROFILES' => null]);
            self::assertSame(200, $pessoa->get('/')->status, 'sem a função ligada, nada muda');
            $this->sql($this->app, "UPDATE usuarios_perfis SET status='A' WHERE id_usuarios_perfis=3");
        }
    }

    public function testPerfilInativoOuRemovidoDeixaDeConcederESoOProprioRegistroConta(): void
    {
        $pessoa = $this->entrar($this->app, 'pessoa3', '203.0.113.1');
        self::assertSame(200, $pessoa->get('admin-environment/')->status);
        $csrf = $pessoa->get('admin-environment/')->csrf();

        // O registro do mesmo identificador em inglês (1) não é o da conta (3).
        $this->sql($this->app, "UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=1");
        self::assertSame(200, $pessoa->get('admin-environment/')->status);
        $this->sql($this->app, "UPDATE usuarios_perfis SET status='A' WHERE id_usuarios_perfis=1");

        foreach (["UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=3", "UPDATE usuarios_perfis SET status='D' WHERE id_usuarios_perfis=3",
            'DELETE FROM usuarios_perfis WHERE id_usuarios_perfis=3'] as $sql) {
            $this->sql($this->app, $sql);
            foreach (['admin-environment/', 'dashboard/', 'en/admin-environment/'] as $rota) {
                $recusa = $pessoa->get($rota);
                self::assertSame([403, ''], [$recusa->status, $recusa->local], "$sql em $rota: tela própria, sem laço");
            }
            self::assertSame(403, $pessoa->ajax('admin-environment/', 'convite-estado', [], $csrf)->status, $sql);
        }
        self::assertSame(200, $this->entrar($this->app, 'pessoa1', '203.0.113.3')->get('admin-environment/')->status, 'quem usa o registro 1 segue');
        self::assertStringNotContainsString('dashboard', $pessoa->get('signout/')->local);
    }

    public function testTrocaDePerfilValeNaRequisicaoSeguinte(): void
    {
        $pessoa = $this->entrar($this->app, 'pessoa3', '203.0.113.1');
        self::assertSame(200, $pessoa->get('admin-environment/')->status);
        $this->sql($this->app, "UPDATE usuarios SET id_usuarios_perfis=4 WHERE usuario='pessoa3'");
        self::assertNotSame(200, $pessoa->get('admin-environment/')->status);
        $this->sql($this->app, "UPDATE usuarios SET id_usuarios_perfis=3 WHERE usuario='pessoa3'");
        self::assertSame(200, $pessoa->get('admin-environment/')->status);
    }

    public function testApiSegueOMesmoPerfil(): void
    {
        $sessao = $this->login('pessoa3')[1]['data'];
        $modulos = fn() => $this->api('GET', '_api/auth/modules', null, $sessao['token']);
        self::assertContains('admin-environment', array_column($modulos()[1]['data']['modules'], 'id'));
        self::assertSame(200, $this->api('GET', '_api/admin-categorias', null, $sessao['token'])[0]);

        $this->sql($this->app, "UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=3");
        [$status, $json] = $modulos();
        self::assertSame([200, null], [$status, $json['data']['perfil_id']]);
        self::assertSame([], array_values(array_diff(array_column($json['data']['modules'], 'id'), ['dashboard'])));
        self::assertSame(403, $this->api('GET', '_api/admin-categorias', null, $sessao['token'])[0]);
        self::assertNull($this->api('GET', '_api/auth/me', null, $sessao['token'])[1]['data']['user']['perfil_id']);

        $this->sql($this->app, "UPDATE usuarios SET status='I' WHERE usuario='pessoa3'");
        self::assertSame(401, $modulos()[0]);
        self::assertSame(401, $this->api('POST', '_api/oauth/refresh', ['refresh_token' => $sessao['refresh_token']])[0]);
    }

    // ===== V5: segundo fator no app

    public function testContaSemExigenciaEntraERenovaComoAntes(): void
    {
        [$status, $json] = $this->login('pessoa3');
        self::assertSame(200, $status, $this->app->log('servidor'));
        self::assertSame(['token', 'refresh_token', 'expires_in', 'token_type', 'user'], array_keys($json['data']));
        self::assertArrayNotHasKey('segundo_fator', self::claims($json['data']['token']));
        self::assertSame(200, $this->api('POST', '_api/oauth/refresh', ['refresh_token' => $json['data']['refresh_token']])[0]);
    }

    public function testAplicativoAusenteInvalidoValidoERepetido(): void
    {
        $this->exigir('pessoa3', 'app');
        [$status, $json, $bruto] = $this->login('pessoa3');
        $detalhes = $json['details'];
        self::assertSame([401, 'two_factor_required', 'app', 300, 5], [$status, $detalhes['code'], $detalhes['method'], $detalhes['expires_in'], $detalhes['attempts_left']]);
        self::assertArrayNotHasKey('data', $json);
        self::assertStringNotContainsString('refresh_token', $bruto);
        self::assertStringNotContainsString(self::SEGREDO, $bruto);
        self::assertSame(0, $this->tokens(), 'nenhum token antes do segundo fator');

        // O desafio não é credencial, e o banco não o guarda em claro.
        self::assertSame(401, $this->api('GET', '_api/auth/me', null, $detalhes['challenge'])[0]);
        self::assertSame(401, $this->api('POST', '_api/oauth/refresh', ['refresh_token' => $detalhes['challenge']])[0]);
        self::assertSame([], $this->app->consultar('SELECT 1 FROM oauth2_tokens WHERE pubID=?', [$detalhes['challenge']]));

        foreach ([[], ['challenge' => $detalhes['challenge']], ['code' => '123456'], ['challenge' => $detalhes['challenge'], 'code' => ' '],
            ['challenge' => [$detalhes['challenge']], 'code' => self::totp()], ['challenge' => $detalhes['challenge'], 'code' => [self::totp()]]] as $corpo) {
            self::assertSame(400, $this->api('POST', '_api/auth/login-2fa', $corpo)[0], json_encode($corpo));
        }
        self::assertSame(405, $this->api('GET', '_api/auth/login-2fa')[0]);

        [$status, $json] = $this->responder($detalhes['challenge'], self::errado());
        self::assertSame([401, 'two_factor_code_invalid', 4], [$status, $json['details']['code'], $json['details']['attempts_left']]);
        self::assertSame(0, $this->tokens());

        [$status, $json] = $this->responder($detalhes['challenge'], $usado = self::totp());
        self::assertSame(200, $status, $this->app->log('servidor'));
        self::assertSame(['token', 'refresh_token', 'expires_in', 'token_type', 'user'], array_keys($json['data']), 'mesma resposta do login');
        self::assertSame(200, $this->api('GET', '_api/auth/me', null, $json['data']['token'])[0]);

        [$status, $repetido] = $this->responder($detalhes['challenge'], self::totp());
        self::assertSame([401, 'two_factor_challenge_invalid'], [$status, $repetido['details']['code']], 'uso único');
        self::assertSame(2, $this->tokens());

        // Código certo já usado: o cliente sabe que basta esperar o próximo, com o mesmo desafio.
        [$status, $recusa] = $this->responder($this->login('pessoa3')[1]['details']['challenge'], $usado);
        self::assertSame([401, 'two_factor_code_used', 4], [$status, $recusa['details']['code'], $recusa['details']['attempts_left']]);

        // A marca do segundo fator acompanha as renovações.
        $refresh = $json['data']['refresh_token'];
        for ($volta = 0; $volta < 2; $volta++) {
            [$status, $json] = $this->api('POST', '_api/oauth/refresh', ['refresh_token' => $refresh]);
            self::assertSame(200, $status);
            $refresh = $json['data']['refresh_token'];
        }
    }

    public function testDesafioVencidoSubstituidoEsgotadoOuDeContaAlteradaNaoVale(): void
    {
        $this->exigir('pessoa3', 'app');
        $abrir = fn() => $this->login('pessoa3')[1]['details']['challenge'];
        $invalido = function (string $desafio, string $caso): void {
            [$status, $json] = $this->responder($desafio, self::totp());
            self::assertSame([401, 'two_factor_challenge_invalid'], [$status, $json['details']['code'] ?? ''], $caso);
        };

        $invalido(str_repeat('a', 64), 'desconhecido');
        $vencido = $abrir();
        $this->sql($this->app, "UPDATE oauth2_tokens SET expiration=" . time());
        $invalido($vencido, 'vencido no instante do prazo');

        $primeiro = $abrir();
        $segundo = $abrir();
        $invalido($primeiro, 'substituído');

        foreach (["UPDATE usuarios SET senha='outra' WHERE usuario='pessoa3'", "UPDATE usuarios SET two_factor_secret='KRSXG5CTMVRXEZLU' WHERE usuario='pessoa3'",
            "UPDATE usuarios SET two_factor_enabled=0 WHERE usuario='pessoa3'", "UPDATE usuarios SET status='I' WHERE usuario='pessoa3'"] as $sql) {
            $antes = $this->app->consultar("SELECT senha, two_factor_secret, two_factor_enabled, status FROM usuarios WHERE usuario='pessoa3'")[0];
            $this->sql($this->app, $sql);
            $invalido($segundo, $sql);
            $this->escrita($this->app)->prepare("UPDATE usuarios SET senha=?, two_factor_secret=?, two_factor_enabled=?, status=? WHERE usuario='pessoa3'")->execute(array_values($antes));
        }

        // Preso à conta: trocar o dono do desafio não o aproveita.
        $this->exigir('admin', 'app');
        $this->sql($this->app, "UPDATE oauth2_tokens SET id_usuarios=(SELECT id_usuarios FROM usuarios WHERE usuario='admin')");
        $invalido($segundo, 'outra conta');

        $ultimo = $abrir();
        for ($restam = 4; $restam >= 0; $restam--) {
            self::assertSame($restam, $this->responder($ultimo, self::errado())[1]['details']['attempts_left']);
        }
        $invalido($ultimo, 'esgotado, mesmo com o código certo');
        self::assertSame(0, $this->tokens());
    }

    public function testLimiteDaContaValeEntreDesafiosEIps(): void
    {
        $this->exigir('pessoa3', 'app');
        for ($rodada = 0; $rodada < 2; $rodada++) {
            $desafio = $this->login('pessoa3')[1]['details']['challenge'];
            for ($i = 0; $i < 5; $i++) $this->responder($desafio, self::errado());
        }
        [$status, $json] = $this->login('pessoa3');
        self::assertSame([429, 'two_factor_throttled'], [$status, $json['details']['code']]);
        self::assertSame(200, $this->login('admin')[0], 'outra conta não é afetada');
    }

    public function testDoisDesafiosGravadosAoMesmoTempoSoOMaisNovoVale(): void
    {
        $this->exigir('pessoa3', 'app');
        // Dois logins simultâneos apagam antes de inserir e deixam as duas linhas: repõe a primeira como ela era.
        $dois = function (): array {
            $antigo = $this->login('pessoa3')[1]['details']['challenge'];
            $linha = $this->app->consultar('SELECT * FROM oauth2_tokens WHERE tipo LIKE \'desafio%\'')[0];
            $novo = $this->login('pessoa3')[1]['details']['challenge'];
            $this->sql($this->app, "UPDATE oauth2_tokens SET id_oauth2_tokens=id_oauth2_tokens+100 WHERE tipo LIKE 'desafio%'");
            $this->escrita($this->app)->prepare('INSERT INTO oauth2_tokens (' . implode(',', array_keys($linha)) . ') VALUES (' . rtrim(str_repeat('?,', count($linha)), ',') . ')')->execute(array_values($linha));
            return [$antigo, $novo];
        };
        [$antigo, $novo] = $dois();
        self::assertSame('two_factor_challenge_invalid', $this->responder($antigo, self::totp())[1]['details']['code'] ?? 'aceito');
        self::assertSame(200, $this->responder($novo, self::totp())[0]);
        self::assertSame('two_factor_challenge_invalid', $this->responder($antigo, self::totp())[1]['details']['code'] ?? 'aceito', 'gastar o novo não devolve o antigo');

        [$antigo, $novo] = $dois();
        for ($i = 0; $i < 5; $i++) $this->responder($novo, self::errado());
        self::assertSame('two_factor_challenge_invalid', $this->responder($antigo, self::totp())[1]['details']['code'] ?? 'aceito', 'esgotar o novo também não');
    }

    public function testLeituraEEsquemaIlegiveisNaoLiberamSemSegundoFator(): void
    {
        $this->exigir('pessoa3', 'app');
        $this->quebrar('/two_factor|sqlite_master|table_info|SHOW COLUMNS/i');
        [$status, $json, $bruto] = $this->login('pessoa3');
        $this->quebrar(null);
        self::assertStringNotContainsString('"token"', $bruto);
        self::assertSame([503, 'two_factor_unavailable'], [$status, $json['details']['code'] ?? '']);

        // Colunas comprovadamente ausentes (migração pendente): ninguém tem segundo fator, e o login segue como antes.
        foreach ($this->app->consultar("SELECT name FROM pragma_table_info('usuarios') WHERE name LIKE 'two_factor%'") as $coluna) {
            $this->sql($this->app, 'ALTER TABLE usuarios DROP COLUMN ' . $coluna['name']);
        }
        self::assertSame(200, $this->login('pessoa3')[0], $this->app->log('servidor'));
    }

    public function testFalhasSimultaneasSaoTodasContadas(): void
    {
        $pasta = $this->app->workspace . '/limite/';
        $script = $this->app->workspace . '/limite.php';
        file_put_contents($script, '<?php $_GESTOR = ["logs-path" => $argv[1]]; require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autenticacao.php', true) . ';'
            . 'while (microtime(true) < (float)$argv[2]) usleep(50); for ($i = 0; $i < 5; $i++) autenticacao_limite_tentativas("2fa:1", true, false);');
        for ($rodada = 0; $rodada < 5; $rodada++) {
            foreach (glob($pasta . 'api/*') ?: [] as $arquivo) unlink($arquivo);
            $inicio = (string)(microtime(true) + 0.6);
            $processos = [];
            for ($i = 0; $i < 6; $i++) $processos[] = proc_open([PHP_BINARY, '-d', 'display_errors=0', $script, $pasta, $inicio], [], $canos);
            foreach ($processos as $processo) proc_close($processo);
            self::assertCount(30, json_decode((string)file_get_contents(glob($pasta . 'api/*')[0]), true)['falhas'] ?? [], "rodada $rodada");
        }

        // Sem conseguir contar, ou com o registro corrompido, recusa em vez de liberar.
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autenticacao.php';
        $antes = $GLOBALS['_GESTOR'];
        $GLOBALS['_GESTOR'] = ['logs-path' => $pasta];
        $arquivo = glob($pasta . 'api/*')[0];
        try {
            file_put_contents($arquivo, '{"falhas":[1');
            self::assertNull(autenticacao_limite_tentativas('2fa:1', false, false), 'registro corrompido');
            self::assertNull(autenticacao_limite_tentativas('2fa:1', true, false), 'nem a falha nova o renova');
            touch($arquivo, time() - 901);
            clearstatcache();
            self::assertTrue(autenticacao_limite_tentativas('2fa:1', false, false), 'o corrompido vence com a janela');
            self::assertTrue(autenticacao_limite_tentativas('2fa:1', true, false));
            self::assertTrue(autenticacao_limite_tentativas('2fa:2', false, false), 'consulta sem registro');
            file_put_contents($pasta . 'bloqueio', '');
            $GLOBALS['_GESTOR'] = ['logs-path' => $pasta . 'bloqueio/'];
            self::assertNull(autenticacao_limite_tentativas('2fa:1', false, false), 'pasta indisponível');

            // Disco cheio: grava só o que cabe. A contagem nunca volta a zero.
            stream_wrapper_register('req406cheio', Req406DiscoCheio::class);
            $GLOBALS['_GESTOR'] = ['logs-path' => 'req406cheio://logs/'];
            Req406DiscoCheio::$dados = json_encode(['falhas' => array_fill(0, 9, time())]);
            foreach ([0, 5] as $cabem) {
                $antes9 = Req406DiscoCheio::$dados;
                Req406DiscoCheio::$limite = strlen($antes9) + $cabem;
                self::assertNull(autenticacao_limite_tentativas('2fa:1', true, false), "cabem mais $cabem bytes");
                self::assertNotSame('', Req406DiscoCheio::$dados);
                self::assertNotSame([], json_decode(Req406DiscoCheio::$dados, true)['falhas'] ?? ['corrompido']);
                Req406DiscoCheio::$dados = $antes9;
            }
            Req406DiscoCheio::$limite = PHP_INT_MAX;
            self::assertFalse(autenticacao_limite_tentativas('2fa:1', true, false), 'a décima falha é limite, não erro');
            Req406DiscoCheio::$dados = '';
            self::assertNull(autenticacao_limite_tentativas('2fa:1', false, false), 'arquivo criado e nunca gravado');
        } finally {
            $GLOBALS['_GESTOR'] = $antes;
            if (in_array('req406cheio', stream_get_wrappers(), true)) stream_wrapper_unregister('req406cheio');
        }
    }

    public function testNaoConseguirContarNaoEhLimiteAtingido(): void
    {
        $this->exigir('pessoa3', 'app');
        $pasta = $this->app->workspace . '/logs/api/';
        if (!is_dir($pasta)) mkdir($pasta, 0755, true);
        $registro = static fn(string $chave) => $pasta . 'login_throttle_' . md5('login_throttle_' . $chave) . '.cache';
        $indisponivel = function (array $resposta, string $caso): void {
            self::assertSame([503, 'session_unavailable'], [$resposta[0], $resposta[1]['details']['code'] ?? $resposta[2]], $caso);
        };
        $desafio = $this->login('pessoa3')[1]['details']['challenge'];

        mkdir($registro('2fa:103_')); // Uma pasta no lugar do registro: existe e não abre.
        $indisponivel($this->login('pessoa3'), 'abrir o desafio');
        $indisponivel($this->responder($desafio, self::totp()), 'responder o desafio');
        self::assertSame(200, $this->login('admin')[0], 'outra conta não é afetada');
        self::assertStringContainsString($pasta, str_replace('\\', '/', $this->app->log('servidor')), 'o log diz qual pasta conferir');
        rmdir($registro('2fa:103_'));
        self::assertSame(200, $this->responder($desafio, self::totp())[0], 'a recusa não gastou o desafio');

        $ip = '127.0.0.1';
        mkdir($registro('admin_' . $ip));
        $indisponivel($this->login('admin'), 'primeiro fator');
        $indisponivel($this->login('admin', 'errada'), 'senha errada recebe a mesma resposta');
        rmdir($registro('admin_' . $ip));
        self::assertSame(200, $this->login('admin')[0]);
    }

    public function testPedidosSimultaneosUsamODesafioUmaVezSo(): void
    {
        $this->exigir('pessoa3', 'app');
        $desafio = $this->login('pessoa3')[1]['details']['challenge'];
        // As duas leituras acontecem antes de qualquer escrita: o segundo pedido chega com o estado antigo.
        $script = '<?php define("SDD_NO_AUTORUN", true); $pasta = ' . var_export(CONN2FLOW_GESTOR_ROOT, true) . ';'
            . '$GLOBALS["pdo"] = new PDO("sqlite:" . $argv[1]); $n = 0;'
            . 'function banco_select($p) { $c = $p["campos"]; $l = $GLOBALS["pdo"]->query("SELECT " . implode(",", $c) . " FROM " . $p["tabela"] . " " . $p["extra"])->fetch(PDO::FETCH_ASSOC); return $l ?: false; }'
            . 'function banco_query2($s) { $GLOBALS["n"] = $GLOBALS["pdo"]->exec($s); return true; }'
            . 'function banco_update($c, $t, $e) { return banco_query2("UPDATE $t SET $c $e"); } function banco_delete($t, $e) { return banco_query2("DELETE FROM $t $e"); }'
            . 'function banco_linhas_afetadas() { return $GLOBALS["n"]; } function gestor_incluir_biblioteca($b) {} function usuario_recovery_codes_disponivel() { return false; }'
            . 'function banco_query($s) { return banco_query2($s); } function banco_escape_field($v) { return str_replace("\'", "\'\'", $v); }'
            . 'function banco_campos_nomes($t) { return $GLOBALS["pdo"]->query("SELECT name AS Field FROM pragma_table_info(\'$t\')")->fetchAll(PDO::FETCH_ASSOC); }'
            . '$_CONFIG = ["usuario-hash-algo" => "sha512", "usuario-hash-password" => "somente-teste"]; require $pasta . "/bibliotecas/2fa.php";'
            . '$a = two_factor_desafio_ler($argv[2]); $b = two_factor_desafio_ler($argv[2]);'
            . 'echo json_encode([$a !== null, two_factor_desafio_responder($a, $argv[3])["ok"], two_factor_desafio_responder($b, $argv[3])["ok"]]);';
        $arquivo = $this->app->workspace . '/simultaneo.php';
        file_put_contents($arquivo, $script);
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, $arquivo, $this->app->banco(), $desafio, self::totp()])) . ' 2>&1', $saida);
        self::assertSame('[true,true,false]', implode("\n", $saida));
    }

    public function testCodigoPorEmailERecuperacaoDeUsoUnico(): void
    {
        $this->exigir('pessoa3', 'email');
        $detalhes = $this->login('pessoa3')[1]['details'];
        self::assertSame(['email', false], [$detalhes['method'], $detalhes['code_sent']], 'o envio está desligado na instalação de teste');
        $codigo = $this->app->consultar("SELECT two_factor_email_code c FROM usuarios WHERE usuario='pessoa3'")[0]['c'];
        self::assertMatchesRegularExpression('/^\d{6}$/', $codigo);

        $this->sql($this->app, "UPDATE usuarios SET two_factor_email_expire='2020-01-01 00:00:00' WHERE usuario='pessoa3'");
        self::assertSame(401, $this->responder($detalhes['challenge'], $codigo)[0], 'código vencido');

        $detalhes = $this->login('pessoa3')[1]['details'];
        $codigo = $this->app->consultar("SELECT two_factor_email_code c FROM usuarios WHERE usuario='pessoa3'")[0]['c'];
        self::assertSame(200, $this->responder($detalhes['challenge'], $codigo)[0]);
        self::assertSame(401, $this->responder($this->login('pessoa3')[1]['details']['challenge'], $codigo)[0], 'código já usado');

        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';
        // O hash depende do segredo da instalação de teste.
        $anterior = $GLOBALS['_CONFIG'];
        $GLOBALS['_CONFIG'] = ['usuario-hash-algo' => 'sha512', 'usuario-hash-password' => 'somente-teste'] + $anterior;
        $hashes = [usuario_recovery_code_hash('ABCDE-23456'), usuario_recovery_code_hash('FGHJK-34567')];
        $GLOBALS['_CONFIG'] = $anterior;
        $this->escrita($this->app)->prepare("UPDATE usuarios SET two_factor_recovery_codes=? WHERE usuario='pessoa3'")->execute([json_encode($hashes)]);
        self::assertSame(200, $this->responder($this->login('pessoa3')[1]['details']['challenge'], 'ABCDE-23456')[0], $this->app->log('servidor'));
        self::assertSame(401, $this->responder($this->login('pessoa3')[1]['details']['challenge'], 'ABCDE-23456')[0], 'recuperação já usada');
        self::assertSame([json_encode([$hashes[1]])], array_column($this->app->consultar("SELECT two_factor_recovery_codes c FROM usuarios WHERE usuario='pessoa3'"), 'c'));
    }

    public function testExigenciaDaInstalacaoSemConfiguracaoNaoEmiteToken(): void
    {
        $sessao = $this->login('pessoa3')[1]['data'];
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        [$status, $json, $bruto] = $this->login('pessoa3');
        self::assertSame([403, 'two_factor_setup_required'], [$status, $json['details']['code']]);
        self::assertStringNotContainsString('"token"', $bruto);
        self::assertSame(401, $this->login('pessoa3', 'senha errada')[0], 'a exigência só aparece com a senha certa');
        self::assertSame(401, $this->api('POST', '_api/oauth/refresh', ['refresh_token' => $sessao['refresh_token']])[0]);
    }

    public function testRenovacaoDeSessaoSoComSenhaNaoContornaAExigencia(): void
    {
        $sessao = $this->login('pessoa3')[1]['data'];
        $this->exigir('pessoa3', 'app');
        $renovar = fn() => $this->api('POST', '_api/oauth/refresh', ['refresh_token' => $sessao['refresh_token'], 'segundo_fator' => true]);
        self::assertSame(401, $renovar()[0]);
        self::assertSame(2, $this->tokens(), 'a recusa não emite nem consome');
        $this->sql($this->app, "UPDATE usuarios SET two_factor_enabled=0 WHERE usuario='pessoa3'");
        self::assertSame(200, $renovar()[0], 'sem exigência, tudo como antes');
    }

    // ===== REQ-377: política dos administradores

    public function testPoliticaLigadaComGenteDentroLevaAdministradorAoSegundoFatorSemLaco(): void
    {
        $admin = $this->entrar($this->app, 'pessoa3', '203.0.113.1');
        $consumidor = $this->entrar($this->app, 'pessoa4', '203.0.113.2');
        touch($consultas = $this->app->workspace . '/consultas');
        $csrf = $admin->get('dashboard/')->csrf();
        self::assertStringNotContainsString('two_factor', (string)file_get_contents($consultas), 'desligada, nenhuma consulta a mais');
        self::assertStringNotContainsString('usuarios_administracao', (string)file_get_contents($consultas));
        unlink($consultas);

        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
        foreach (["'password'", 'NULL'] as $metodo) {
            $this->sql($this->app, "UPDATE usuarios_tokens SET metodo_login=$metodo");
            foreach (['dashboard/', 'admin-environment/', 'admin-paginas/'] as $rota) self::assertSame('/signin-2fa/', $admin->get($rota)->local, "$rota com método $metodo");
            $destino = $admin->get('signin-2fa/');
            self::assertSame([200, ''], [$destino->status, $destino->local], 'o destino abre: não há laço');
            $ajax = $admin->ajax('dashboard/', 'widgets-layouts', [], $csrf);
            self::assertSame([403, 'signin-2fa/', 'SEGUNDO_FATOR_PENDENTE'], [$ajax->status, $ajax->json()['redirect'], $ajax->json()['code']]);
            self::assertStringEndsWith('/signin-2fa/', $ajax->cabecalho('X-Gestor-Auth-Redirect'));
        }
        self::assertSame(200, $consumidor->get('dashboard/')->status, 'consumidor segue como hoje');

        $this->exigir('pessoa3', 'app');
        self::assertSame('/signin-2fa/', $admin->get('dashboard/')->local, 'ter o aplicativo não prova esta sessão');
        $this->sql($this->app, "UPDATE usuarios_tokens SET metodo_login='password+2fa' WHERE id_usuarios=103");
        self::assertSame([200, ''], [($r = $admin->get('dashboard/'))->status, $r->local]);
        $this->sql($this->app, "UPDATE usuarios SET two_factor_type='email' WHERE usuario='pessoa3'");
        self::assertSame('/signin-2fa/', $admin->get('dashboard/')->local);
        self::assertStringNotContainsString('signin-2fa', $admin->get('signout/')->local, 'sair continua possível');
    }

    public function testAppDeAdministradorSoComSenhaEAplicativo(): void
    {
        // O token de acesso que já existia para de valer na hora, sem esperar a hora de validade dele.
        $antigo = array_map(fn($pessoa) => $this->login($pessoa)[1]['data']['token'], ['pessoa3', 'pessoa4']);
        $usar = fn(string $token) => $this->api('GET', '_api/auth/me', null, $token)[0];
        self::assertSame([200, 200], array_map($usar, $antigo));
        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
        self::assertSame([401, 200], array_map($usar, $antigo), 'consumidor segue como hoje');
        foreach ([null, 'email'] as $fator) {
            if ($fator !== null) $this->exigir('pessoa3', $fator);
            [$status, , $bruto] = $this->login('pessoa3');
            self::assertSame(403, $status, $bruto);
            self::assertStringContainsString('two_factor_setup_required', $bruto);
        }
        self::assertSame(200, $this->login('pessoa4')[0]);
        $antes = $this->tokens();

        $this->exigir('pessoa3', 'app');
        $desafio = $this->login('pessoa3')[1]['details'];
        [$status, $resposta, $bruto] = $this->responder($desafio['challenge'], self::totp());
        self::assertSame([200, $antes + 2, 200], [$status, $this->tokens(), $usar($resposta['data']['token'])], $bruto);
        $renovar = fn(array $sessao) => $this->api('POST', '_api/oauth/refresh', ['refresh_token' => $sessao['refresh_token']]);
        [$status, $nova, $bruto] = $renovar($resposta['data']);
        self::assertSame(200, $status, $bruto);
        $emitidos = $this->tokens();
        $this->sql($this->app, "UPDATE usuarios SET two_factor_type='email' WHERE usuario='pessoa3'");
        self::assertSame(401, $renovar($nova['data'])[0], 'sem o aplicativo, a sessão do app não se renova');
        self::assertSame($emitidos, $this->tokens(), 'a recusa não emite nem consome');
    }

    // ===== Apoio

    private function instalar(): CadastroHttpIsolado
    {
        return $this->apps[] = CadastroHttpIsolado::iniciar([], static function (PDO $banco, string $workspace): void {
            file_put_contents($workspace . '/preludio.php', self::PRELUDIO);
            $banco->prepare("UPDATE usuarios SET senha=? WHERE usuario='admin'")->execute([password_hash(self::SENHA, PASSWORD_BCRYPT, ['cost' => 4])]);
            $modelo = $banco->query("SELECT * FROM usuarios WHERE usuario='admin'")->fetch(PDO::FETCH_ASSOC);
            foreach ([1, 3, 4] as $perfil) {
                $pessoa = ['id_usuarios' => 100 + $perfil, 'id_usuarios_perfis' => $perfil, 'id' => "pessoa$perfil", 'usuario' => "pessoa$perfil", 'email' => "pessoa$perfil@example.invalid"] + $modelo;
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
            }
        });
    }

    private function entrar(CadastroHttpIsolado $app, string $usuario, string $ip, array $extras = []): CadastroHttpVisitante
    {
        $visitante = $app->visitante($ip);
        $visitante->post('signin/', ['usuario' => $usuario, 'senha' => self::SENHA] + $extras + $visitante->get('signin/')->campos('_gestor-form-logar'));
        self::assertSame(200, $visitante->get('dashboard/')->status, $usuario . $app->log('servidor'));

        return $visitante;
    }

    private function escrita(CadastroHttpIsolado $app): PDO
    {
        $pdo = new PDO('sqlite:' . $app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    private function sql(CadastroHttpIsolado $app, string $sql): void
    {
        $this->escrita($app)->exec($sql);
    }

    /** Faz a próxima consulta que casar com a expressão falhar; null volta ao normal. */
    private function quebrar(?string $expressao): void
    {
        $arquivo = $this->app->workspace . '/quebrar';
        $expressao === null ? unlink($arquivo) : file_put_contents($arquivo, $expressao);
    }

    private function exigir(string $usuario, string $tipo): void
    {
        $this->escrita($this->app)->prepare('UPDATE usuarios SET two_factor_enabled=1, two_factor_type=?, two_factor_secret=? WHERE usuario=?')->execute([$tipo, self::SEGREDO, $usuario]);
    }

    /** @return array{0:int,1:array,2:string} */
    private function api(string $metodo, string $rota, ?array $corpo = null, ?string $token = null): array
    {
        $cabecalhos = ['Host: ' . $this->app->host, 'Content-Type: application/json', 'Connection: close'];
        if ($token !== null) $cabecalhos[] = 'Authorization: Bearer ' . $token;
        $contexto = stream_context_create(['http' => ['method' => $metodo, 'header' => $cabecalhos, 'content' => $corpo === null ? '' : json_encode($corpo), 'ignore_errors' => true, 'timeout' => 60]]);
        $porta = (new ReflectionProperty(CadastroHttpIsolado::class, 'porta'))->getValue($this->app);
        $bruto = (string)file_get_contents('http://127.0.0.1:' . $porta . '/' . $rota, false, $contexto);
        preg_match('~ (\d{3})~', http_get_last_response_headers()[0], $m);

        return [(int)$m[1], json_decode($bruto, true) ?? [], $bruto];
    }

    private function login(string $usuario, string $senha = self::SENHA): array
    {
        return $this->api('POST', '_api/auth/login', ['usuario' => $usuario, 'senha' => $senha]);
    }

    private function responder(string $desafio, string $codigo): array
    {
        return $this->api('POST', '_api/auth/login-2fa', ['challenge' => $desafio, 'code' => $codigo]);
    }

    /** Pares emitidos: o desafio pendente não conta. */
    private function tokens(): int
    {
        return (int)$this->app->consultar("SELECT COUNT(*) t FROM oauth2_tokens WHERE tipo IN ('access','refresh')")[0]['t'];
    }

    private static function claims(string $token): array
    {
        return json_decode((string)base64_decode(explode('.', $token)[1]), true);
    }

    private static function totp(): string
    {
        return two_factor_hotp(self::SEGREDO, (int)floor(time() / 30));
    }

    /** Código que não vale em nenhuma janela próxima. */
    private static function errado(): string
    {
        $validos = array_map(static fn($i) => two_factor_hotp(self::SEGREDO, (int)floor(time() / 30) + $i), range(-3, 3));
        for ($n = 0; ; $n++) if (!in_array($codigo = str_pad((string)$n, 6, '0', STR_PAD_LEFT), $validos, true)) return $codigo;
    }
}

/** Disco com espaço limitado, em memória: a gravação aceita só os bytes que cabem. */
final class Req406DiscoCheio
{
    public static string $dados = '';
    public static int $limite = PHP_INT_MAX;
    public $context;
    private int $pos = 0;

    public function stream_open($caminho, $modo, $opcoes, &$aberto): bool { return true; }
    public function stream_read(int $n): string { $lido = substr(self::$dados, $this->pos, $n); $this->pos += strlen($lido); return $lido; }
    public function stream_write(string $texto): int
    {
        $texto = substr($texto, 0, max(0, self::$limite - $this->pos));
        self::$dados = substr(self::$dados, 0, $this->pos) . $texto . substr(self::$dados, $this->pos + strlen($texto));
        $this->pos += strlen($texto);
        return strlen($texto);
    }
    public function stream_truncate(int $n): bool { self::$dados = substr(self::$dados, 0, $n); return true; }
    public function stream_seek(int $pos, int $origem): bool { $this->pos = $pos; return true; }
    public function stream_tell(): int { return $this->pos; }
    public function stream_eof(): bool { return $this->pos >= strlen(self::$dados); }
    public function stream_flush(): bool { return true; }
    public function stream_lock(int $modo): bool { return true; }
    public function stream_stat(): array { return ['mtime' => time(), 'size' => strlen(self::$dados)]; }
    public function url_stat(string $caminho, int $opcoes): array { return ['mode' => str_ends_with($caminho, '.cache') ? 0100644 : 0040755, 'mtime' => time(), 'size' => strlen(self::$dados)]; }
}

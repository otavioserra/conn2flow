<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/** REQ-444 / BATCH-454: ações reais por HTTP, no roteador real com a semente do Core, e a tela que as mostra. */
final class AuditoriaReq444TelaIntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq444!';
    private const SEGREDO = 'SEG-SINT-444-valor';
    private const IP = '203.0.113.44';
    private const INSTALACAO = 'a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4';
    private const ROTA = 'admin-auditoria/';
    private ?CadastroHttpIsolado $app = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development', 'SITE_NAME' => 'Antes 444', 'INSTALACAO_ID' => self::INSTALACAO], static function (PDO $banco): void {
            $hash = password_hash(self::SENHA, PASSWORD_DEFAULT);
            $banco->prepare("UPDATE usuarios SET senha=? WHERE usuario='admin'")->execute([$hash]);
            // Perfil administrativo personalizado, com tudo o que `administradores` tinha antes do módulo novo.
            $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES (900, 'Gestão', 'gestao', 'pt-br', 'A');
                INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT 'gestao', modulo FROM usuarios_perfis_modulos WHERE perfil='administradores' AND modulo!='admin-auditoria';
                INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) SELECT 'gestao', operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='administradores'");
            $banco->prepare("INSERT INTO usuarios (id_usuarios_perfis, nome, id, usuario, email, senha, status, versao, data_criacao, data_modificacao)
                VALUES (900, 'Gisele Gestora', 'gisele', 'gisele', 'gisele@example.invalid', ?, 'A', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00')")->execute([$hash]);
        });
        $this->app->env(['AUTH_API_ALLOWED_PROFILES' => (string)$this->app->consultar("SELECT id_usuarios_perfis AS id FROM usuarios WHERE usuario='admin'")[0]['id']]);
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testAcoesReaisAparecemNaTelaSemNenhumDadoSensivel(): void
    {
        $outro = $this->conectar('admin', '203.0.113.45');
        $sessaoOutra = $this->sessoes()[0];
        $admin = $this->conectar('admin', self::IP);

        // Chave de API: criada, revogada e revogada de novo.
        $chave = $this->ajax($admin, 'perfil-usuario/', 'api-token-gerar', ['nome' => 'Chave da Ana Isca', 'escopos' => ['read'], 'expiracao' => '30', 'reautenticacao_senha' => self::SENHA]);
        self::assertSame('success', $chave['status'], json_encode($chave));
        $token = $this->app->consultar('SELECT * FROM usuarios_api_tokens ORDER BY id_usuarios_api_tokens DESC')[0];
        foreach ([1, 2] as $vez) self::assertSame('success', $this->ajax($admin, 'perfil-usuario/', 'api-token-revogar', ['id' => $token['id_usuarios_api_tokens']])['status']);
        // Sessão: uma inexistente, a real e as outras, quando já não há nenhuma.
        $this->ajax($admin, 'perfil-usuario/', 'sessoes-revogar', ['pubID' => 'nao-existe']);
        self::assertSame('success', $this->ajax($admin, 'perfil-usuario/', 'sessoes-revogar', ['pubID' => $sessaoOutra])['status']);
        self::assertSame('success', $this->ajax($admin, 'perfil-usuario/', 'sessoes-revogar-outras')['status']);
        // Ambiente: um valor comum e um segredo.
        $html = $admin->get('admin-environment/');
        $salvo = AmbienteFormulario::confirmando(['site_name' => 'Depois 444', 'email_pass' => self::SEGREDO] + ['reautenticacao_senha' => self::SENHA], fn($campos) => $admin->ajax('admin-environment/', 'salvar',
            AmbienteFormulario::salvar($campos, AmbienteFormulario::versoes($html->html)), $html->csrf()));
        self::assertSame('success', $salvo->json()['status'] ?? null, $salvo->html);

        $linhas = $this->app->consultar('SELECT * FROM auditoria_eventos ORDER BY id_auditoria_eventos');
        self::assertSame(['pat-criado', 'pat-revogado', 'sessao-encerrada'], array_slice(array_column($linhas, 'acao'), 0, 3), json_encode($linhas));
        $ambiente = array_values(array_filter($linhas, static fn(array $l) => $l['acao'] === 'ambiente-alterado'));
        self::assertCount(1, $ambiente);
        self::assertContains('SITE_NAME', json_decode($ambiente[0]['diferenca'], true)['mudou']);
        $segredos = array_values(array_filter($linhas, static fn(array $l) => $l['acao'] === 'segredos'));
        self::assertSame(['{"trocou":["EMAIL_PASS"]}'], array_column($segredos, 'diferenca'));
        $idAdmin = (int)$this->app->consultar("SELECT id_usuarios FROM usuarios WHERE usuario='admin'")[0]['id_usuarios'];
        self::assertSame([['web'], [self::INSTALACAO], [$idAdmin], ['conta']], [array_values(array_unique(array_column($linhas, 'canal'))), array_values(array_unique(array_column($linhas, 'instalacao_id'))),
            array_values(array_unique(array_map('intval', array_column($linhas, 'id_usuarios_autor')))), array_values(array_unique(array_column($linhas, 'autor_tipo')))]);

        // A tela real, nos dois idiomas.
        $pagina = $admin->get(self::ROTA);
        self::assertSame(200, $pagina->status, $pagina->local . $this->app->log('servidor'));
        self::assertStringContainsString('id="aud-corpo"', $pagina->html);
        self::assertStringNotContainsString('@[[', substr($pagina->html, (int)strpos($pagina->html, 'admin-auditoria-painel'), 12000));
        self::assertMatchesRegularExpression('#/admin-auditoria/js\.js\?v=[0-9a-f]{16}#', $pagina->html);
        self::assertStringContainsString('Audit log', $admin->get('en/' . self::ROTA)->html);
        $lista = $admin->ajax(self::ROTA, 'eventos', ['pagina' => 1], $pagina->csrf());
        self::assertSame([200, 'Ok', count($linhas)], [$lista->status, $lista->json()['status'], $lista->json()['data']['total']]);

        $prefixo = (string)$token['token_prefix'];
        $iscas = ['chave' => $chave['token'] ?? $chave['data']['token'] ?? $prefixo, 'prefixo' => $prefixo, 'hash' => $token['token_hash'], 'nome da chave' => 'Ana Isca', 'senha' => self::SENHA, 'segredo' => self::SEGREDO,
            'valor comum' => 'Depois 444', 'pubID' => $sessaoOutra, 'ip' => self::IP, 'instalação' => self::INSTALACAO];
        $textos = ['banco' => json_encode(array_map(static fn(array $l) => array_diff_key($l, ['instalacao_id' => 1]), $linhas)), 'ajax' => $lista->html];
        foreach ($textos as $onde => $texto) foreach ($iscas as $tipo => $isca) self::assertStringNotContainsString((string)$isca, $texto, "$tipo em $onde");
        foreach (['chave', 'prefixo', 'hash', 'nome da chave', 'senha', 'segredo', 'pubID', 'instalação'] as $tipo) self::assertStringNotContainsString((string)$iscas[$tipo], $pagina->html, "$tipo no HTML");
        unset($outro);
    }

    public function testQuemNaoTemOModuloNaoEntraENadaAlemDaConsultaResponde(): void
    {
        $gisele = $this->conectar('gisele', '203.0.113.46');
        $pagina = $gisele->get(self::ROTA);
        self::assertStringNotContainsString('aud-corpo', $pagina->html, 'o módulo implícito não abre a tela');
        $csrf = $gisele->get('perfil-usuario/')->csrf();
        $negado = $gisele->ajax(self::ROTA, 'eventos', [], $csrf);
        self::assertStringNotContainsString('"itens"', $negado->html);
        self::assertNotSame('Ok', json_decode($negado->html, true)['status'] ?? null);
        // Sem sessão.
        self::assertStringNotContainsString('"itens"', $this->app->visitante('203.0.113.47')->ajax(self::ROTA, 'eventos', [], 'x')->html);

        $admin = $this->conectar('admin', self::IP);
        $csrf = $admin->get(self::ROTA)->csrf();
        foreach (['listar', 'exportar', 'excluir', 'historico-mais-resultados'] as $opcao) self::assertSame(400, $admin->ajax(self::ROTA, $opcao, [], $csrf)->status, $opcao);
        self::assertStringNotContainsString('"itens"', $admin->ajax(self::ROTA, 'eventos', [], 'csrf-errado')->html, 'segue o token padrão do Gestor');
    }

    /** Revisão, M2. Visitante sem conta não enche a tabela, por nenhuma recusa que ele repita; o convite que teve efeito continua registrado. */
    public function testRecusaAnonimaNaoCriaLinhaEConviteLegitimoCria(): void
    {
        $total = fn(string $acao) => count($this->app->consultar('SELECT uid FROM auditoria_eventos WHERE acao=?', [$acao]));
        $visitante = $this->app->visitante('203.0.113.60');
        for ($i = 0; $i < 12; $i++) self::assertSame(403, $visitante->post('signup-invite/', ['_gestor-signup' => '1'])->status);
        $csrf = $visitante->get('signup-invite/')->csrf();
        self::assertSame(403, $visitante->ajax('signup-invite/', 'convite-trocar', ['convite' => str_repeat('B', 43)], $csrf)->status);
        self::assertSame([], $this->app->consultar('SELECT acao FROM auditoria_eventos'));
        self::assertSame(13, substr_count($this->app->log('cadastro-convite'), 'recusado'), 'o log em disco continua a recebê-las');

        $admin = $this->conectar('admin', self::IP);
        $painel = fn(string $opcao, array $campos) => $admin->ajax('admin-environment/', $opcao, $campos + ['reautenticacao_senha' => self::SENHA], $admin->get('admin-environment/')->csrf());
        $gerado = $painel('convite-gerar', ['prazo' => '24h', 'geracao_esperada' => '0']);
        self::assertSame(200, $gerado->status, $gerado->html);
        self::assertSame(409, $painel('convite-gerar', ['prazo' => '24h', 'geracao_esperada' => '0'])->status);
        $pessoa = $this->app->visitante('203.0.113.61');
        $url = $gerado->json()['data']['url'];
        self::assertSame(200, $pessoa->ajax('signup-invite/', 'convite-trocar', ['convite' => substr($url, strpos($url, '#c=') + 3)], $pessoa->get('signup-invite/')->csrf())->status);
        $email = 'nova@example.invalid';
        self::assertStringEndsWith('/dashboard/', $pessoa->cadastrar(['nome' => 'Nova Teste', 'email' => $email, 'senha' => self::SENHA, 'email-2' => $email, 'senha-2' => self::SENHA], 'signup-invite/')->local);
        self::assertSame(200, $painel('convite-revogar', ['geracao_esperada' => '1'])->status);
        self::assertSame([1, 1, 1, 1], array_map($total, ['convite-gerado', 'convite-recusado', 'convite-concluido', 'convite-revogado']), 'a recusa do operador é registrada');
    }

    /** O mesmo na entrada com chave de acesso: a recusa que não conta no limite de tentativas não vira linha; a que conta para nele. */
    public function testChaveDeAcessoRecusadaSoRegistraODentroDoLimite(): void
    {
        $this->app->env(['AUTH_METHOD_PASSKEY_ACTIVE' => 'true', 'ACESSOS_MAXIMO_LOGINS_SIMPLES' => '3', 'ACESSOS_MAXIMO_FALHAS_LOGINS' => '3']);
        $visitante = $this->app->visitante('203.0.113.62');
        $csrf = $visitante->get('signin/')->csrf();
        $linhas = fn() => count($this->app->consultar("SELECT uid FROM auditoria_eventos WHERE acao='passkey'"));
        for ($i = 0; $i < 10; $i++) self::assertSame('PASSKEY_RECUSADA', $visitante->ajax('signin/', 'passkey-login-verificar', ['credencial' => '{}'], $csrf)->json()['code']);
        self::assertSame(0, $linhas(), 'sem desafio');
        self::assertSame(10, substr_count($this->app->log('autoridade-administrativa'), 'desafio'), 'o log em disco continua');
        for ($i = 0; $i < 10; $i++) {
            $visitante->ajax('signin/', 'passkey-login-opcoes', [], $csrf);
            $visitante->ajax('signin/', 'passkey-login-verificar', ['credencial' => '{}'], $csrf);
        }
        self::assertSame(3, $linhas(), 'para no limite de tentativas');
    }

    public function testPrazoDoEnvSoConta(): void
    {
        $this->app->env(['AUDITORIA_RETENCAO_DIAS' => '30']);
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("INSERT INTO auditoria_eventos (uid, instalacao_id, instante, classe, acao, resultado, canal, autor_tipo) VALUES ('velho', '" . self::INSTALACAO . "', 1000, 'pat', 'pat-criado', 'ok', 'web', 'anonimo')");
        $admin = $this->conectar('admin', self::IP);
        self::assertMatchesRegularExpression('/mais de 30 dias[^<]*: 1\./', $admin->get(self::ROTA)->html);
        $this->app->env(['AUDITORIA_RETENCAO_DIAS' => 'abc']);
        self::assertStringNotContainsString('prazo de guarda', $admin->get(self::ROTA)->html);
        self::assertCount(1, $this->app->consultar("SELECT uid FROM auditoria_eventos WHERE uid='velho'"));
    }

    private function conectar(string $usuario, string $ip): CadastroHttpVisitante
    {
        $visitante = $this->app->visitante($ip);
        $visitante->post('signin/', ['usuario' => $usuario, 'senha' => self::SENHA] + $visitante->get('signin/')->campos('_gestor-form-logar'));
        self::assertSame(200, $visitante->get('perfil-usuario/')->status, 'entrada: ' . $this->app->log('servidor'));

        return $visitante;
    }

    private function ajax(CadastroHttpVisitante $quem, string $rota, string $opcao, array $campos = []): array
    {
        return $quem->ajax($rota, $opcao, $campos, $quem->get($rota)->csrf())->json();
    }

    /** @return string[] */
    private function sessoes(): array
    {
        return array_column($this->app->consultar('SELECT pubID FROM usuarios_tokens ORDER BY id_usuarios_tokens DESC'), 'pubID');
    }
}

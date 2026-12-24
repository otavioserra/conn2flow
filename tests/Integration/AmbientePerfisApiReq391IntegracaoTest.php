<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/**
 * REQ-391 / BATCH-401: perfis autorizados na API pela tela do Ambiente, por HTTP no roteador real, com a mesma chave (PAT)
 * tentando `/_api/project/conflicts` antes e depois de cada Salvar. Semente do Core: #1 e #2 em inglês, #3 e #4 em PT-BR.
 */
final class AmbientePerfisApiReq391IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq391!';
    private const PT = 'admin-environment/';
    private const EN = 'en/admin-environment/';
    /** O limite de requisições da API usa `ON DUPLICATE KEY`, que o SQLite não tem: só essa instrução é traduzida. */
    private const PRELUDIO = <<<'PHP'
<?php
banco_conectar();
$_BANCO['conexao'] = new class($_BANCO['conexao']) {
    public function __construct(private PDO $pdo) {}
    public function __call($nome, $args) { return $this->pdo->$nome(...$args); }
    public function query($sql) {
        if (str_starts_with($sql, 'INSERT INTO api_rate_limits')) $sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT DO UPDATE SET', $sql);
        return $this->pdo->query($sql);
    }
};
PHP;
    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $admin;
    private string $csrf = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testSementeTemOMesmoPerfilComIdsDiferentesPorIdioma(): void
    {
        $this->iniciar('1');
        self::assertSame([['id_usuarios_perfis' => 1, 'id' => 'administradores', 'language' => 'en'], ['id_usuarios_perfis' => 3, 'id' => 'administradores', 'language' => 'pt-br']],
            $this->app->consultar("SELECT id_usuarios_perfis, id, language FROM usuarios_perfis WHERE id = 'administradores' ORDER BY id_usuarios_perfis"));
    }

    public function testSalvarSemMexerNaoMudaAAutorizacaoEmNenhumIdioma(): void
    {
        foreach (['1', null, '3', '1,3', '1,99'] as $lista) {
            $this->iniciar($lista);
            $antes = $this->autorizados();
            self::assertSame($lista === '3' ? [3] : ($lista === '1,3' ? [1, 3] : [1]), $antes);
            foreach ([self::PT, self::EN] as $rota) {
                self::assertSame('success', $this->salvar($rota, $this->telaSemMexer($rota))['status'], $rota);
                self::assertSame($antes, $this->autorizados(), json_encode($lista) . $rota);
                self::assertSame($lista, $this->env()['AUTH_API_ALLOWED_PROFILES'] ?? null, $rota);
            }
            $this->app->encerrar();
        }
    }

    public function testAbaAbertaAntesDaAtualizacaoNaoApagaAListaNemBloqueiaAPublicacao(): void
    {
        $this->iniciar('1');
        // O que a tela anterior enviava em português com nada marcado, e com o #3 marcado à mão.
        foreach (['', '3'] as $lista) {
            $recusa = $this->salvar(self::PT, ['site_name' => 'x', 'auth_api_allowed_profiles' => $lista]);
            self::assertSame(['error', 'api-profiles-invalid'], [$recusa['status'], $recusa['code']]);
            self::assertStringContainsString('Recarregue', $recusa['message']);
            self::assertSame(['1', 'Antes'], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->env()['SITE_NAME']]);
        }
        self::assertSame([1], $this->autorizados());
        self::assertSame('success', $this->salvar(self::EN, ['auth_api_allowed_profiles' => '1'])['status'], 'lista igual à atual não é mudança');
    }

    public function testTelaMostraOMesmoPerfilMarcadoNosDoisIdiomas(): void
    {
        $this->iniciar('1,99');
        foreach ([self::PT => ['3', 'Administradores', '4'], self::EN => ['1', 'Administrators', '2']] as $rota => [$valor, $nome, $comum]) {
            $chaves = $this->chaves($rota);
            self::assertSame([$valor => true, $comum => false, '99' => true], $chaves['auth-api-profile'], $rota);
            self::assertSame(['3' => false], $chaves['auth-api-profile-missing'], 'o equivalente que falta é uma escolha à parte');
            self::assertStringContainsString($nome . ' <small class="c2fc-campo-ajuda">#1 en</small>', $chaves['html']);
        }
    }

    public function testMarcarEDesmarcarValemParaTodosOsIdiomas(): void
    {
        $this->iniciar('1');
        $resposta = $this->salvar(self::PT, ['auth_api_profiles_add' => '4']);
        self::assertSame('success', $resposta['status']);
        self::assertStringContainsString('#2 en, #4 pt-br', $resposta['apiProfiles']);
        // REQ-404: a chave emitida antes da concessão não passa a publicar; a emitida depois, sim.
        self::assertSame(['1,2,4', [1]], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->autorizados()]);
        $this->emitir('novo');
        self::assertSame([1, 2, 4], $this->autorizados('novo'));
        self::assertSame('success', $this->salvar(self::EN, ['auth_api_profiles_remove' => '2'])['status']);
        self::assertSame(['1', [1]], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->autorizados('novo')]);
        // De "1" para "1,3" só por pedido.
        self::assertSame('success', $this->salvar(self::PT, ['auth_api_profiles_add' => '3'])['status']);
        $this->emitir('final');
        self::assertSame(['1,3', [1, 3]], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->autorizados('final')]);
    }

    public function testDesmarcarTodosERecusadoComMensagemENadaEGravado(): void
    {
        $this->iniciar('1,99');
        foreach ([self::PT => ['3', 'Autorize ao menos um perfil'], self::EN => ['1', 'Allow at least one profile']] as $rota => [$id, $texto]) {
            $recusa = $this->salvar($rota, ['site_name' => 'x', 'auth_api_profiles_remove' => $id]);
            self::assertSame(['error', 'api-profiles-lockout'], [$recusa['status'], $recusa['code']]);
            self::assertStringContainsString($texto, $recusa['message']);
            self::assertSame(['1,99', 'Antes'], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->env()['SITE_NAME']]);
        }
        self::assertSame([1], $this->autorizados());
    }

    public function testListaVaziaContinuaFechadaEATelaAvisa(): void
    {
        $this->iniciar('');
        self::assertSame([], $this->autorizados());
        self::assertStringContainsString('esta tela não abre esse acesso', $this->admin->get(self::PT)->html);
        self::assertSame('success', $this->salvar(self::PT, $this->telaSemMexer(self::PT))['status'], 'o restante da tela continua salvando');
        self::assertSame(['', []], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->autorizados()]);
    }

    public function testIdInvalidoOuForjadoNaoEGravado(): void
    {
        $this->iniciar('1');
        $this->escrita()->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status, id_usuarios_dono)
            VALUES (50, 'Equipe', 'administradores', 'es', 'A', 1), (51, 'Removido', 'removido', 'pt-br', 'D', NULL)");
        foreach (['77', '50', '51', '0', '-3', '03', '3 ', '3,', "3\n", '3;4', "3' OR '1'='1", '3,77', ['3']] as $id) {
            foreach (['auth_api_profiles_add', 'auth_api_profiles_remove'] as $campo) {
                $recusa = $this->salvar(self::PT, ['site_name' => 'x', $campo => $id]);
                self::assertSame(['error', 'api-profiles-invalid'], [$recusa['status'], $recusa['code'] ?? ''], $campo . json_encode($id));
            }
        }
        self::assertSame('api-profiles-invalid', $this->salvar(self::PT, ['auth_api_profiles_add' => '4', 'auth_api_profiles_remove' => '2'])['code']);
        self::assertSame(['1', 'Antes'], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->env()['SITE_NAME']]);
        // O perfil de equipe com o mesmo identificador não entra junto.
        $this->salvar(self::PT, ['auth_api_profiles_add' => '3']);
        self::assertSame('1,3', $this->env()['AUTH_API_ALLOWED_PROFILES']);
        self::assertSame(403, $this->admin->ajax(self::PT, 'salvar', ['auth_api_profiles_add' => '4'], 'errado')->status);
        self::assertSame('1,3', $this->env()['AUTH_API_ALLOWED_PROFILES']);
    }

    /** Mesma tela, mesma família de defeito: o Acesso Restrito guarda ids e o nome só aparecia no idioma do painel. */
    public function testPerfilDoAcessoRestritoDeOutroIdiomaApareceComNomeEESalvoIgual(): void
    {
        $this->iniciar('1', ['SITE_RESTRICTED_PROFILES' => '1,99']);
        $html = $this->admin->get(self::PT)->html;
        self::assertStringContainsString('data-id="1">Administrators ', $html);
        self::assertStringContainsString('id="site_restricted_profiles" name="site_restricted_profiles" value="1,99"', preg_replace('/\s+/', ' ', $html));
    }

    private function iniciar(?string $lista, array $env = []): void
    {
        $this->app = CadastroHttpIsolado::iniciar($env + ['APP_ENV' => 'development', 'SITE_NAME' => 'Antes'] + ($lista === null ? [] : ['AUTH_API_ALLOWED_PROFILES' => $lista]),
            static function (PDO $banco, string $workspace): void {
                file_put_contents($workspace . '/preludio.php', self::PRELUDIO);
                $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
                $usuario = $banco->query("SELECT * FROM usuarios WHERE usuario = 'admin'")->fetch(PDO::FETCH_ASSOC);
                CadastroHttpIsolado::recursosPendentes($banco, 'admin-environment');
                // O padrão do cadastro (consumidores, na semente) não pode publicar (REQ-413). Aqui ele é só um perfil comum.
                $banco->exec('UPDATE usuarios_perfis SET padrao = NULL');
                // Quem muda a lista precisa publicar (REQ-404): o operador fica no perfil #1, o da lista padrão.
                $banco->exec("UPDATE usuarios SET id_usuarios_perfis = 1 WHERE usuario = 'admin'");
                // Uma pessoa e uma chave por perfil da semente; sintéticas.
                foreach ([1, 2, 3, 4] as $perfil) {
                    $pessoa = ['id_usuarios' => 100 + $perfil, 'id_usuarios_perfis' => $perfil, 'id' => 'p' . $perfil, 'usuario' => 'p' . $perfil,
                        'email' => "p$perfil@example.invalid"] + $usuario;
                    $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
                    $banco->prepare("INSERT INTO usuarios_api_tokens (id_usuarios, nome, token_prefix, token_hash, escopos, escopos_versao, status, data_criacao)
                        VALUES (?, 'teste', 'c2f_pat_', ?, '[\"read\",\"write\",\"deploy\"]', 2, 'A', datetime('now'))")->execute([100 + $perfil, hash('sha256', self::pat($perfil))]);
                }
            });
        $this->admin = $this->app->visitante('203.0.113.1');
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $formulario);
        $painel = $this->admin->get(self::PT);
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
    }

    private static function pat(int $perfil, string $serie = ''): string
    {
        return 'c2f_pat_sintetico' . $serie . str_repeat((string)$perfil, 40);
    }

    /** Uma chave nova por pessoa, como a emitida em Meu Perfil depois da concessão. */
    private function emitir(string $serie): void
    {
        foreach ([1, 2, 3, 4] as $perfil) {
            $this->escrita()->prepare("INSERT INTO usuarios_api_tokens (id_usuarios, nome, token_prefix, token_hash, escopos, escopos_versao, status, data_criacao)
                VALUES (?, 'teste', 'c2f_pat_', ?, '[\"read\",\"write\",\"deploy\"]', 2, 'A', datetime('now'))")->execute([100 + $perfil, hash('sha256', self::pat($perfil, $serie))]);
        }
    }

    /** Perfis cuja chave passa em uma rota de projeto agora. @return int[] */
    private function autorizados(string $serie = ''): array
    {
        $aceitos = [];
        foreach ([1, 2, 3, 4] as $perfil) {
            $contexto = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 60,
                'header' => ['Host: ' . $this->app->host, 'Authorization: Bearer ' . self::pat($perfil, $serie), 'Connection: close']]]);
            $porta = (new ReflectionProperty(CadastroHttpIsolado::class, 'porta'))->getValue($this->app);
            $corpo = (string)file_get_contents('http://127.0.0.1:' . $porta . '/_api/project/conflicts', false, $contexto);
            preg_match('~ (\d{3})~', http_get_last_response_headers()[0], $m);
            self::assertContains((int)$m[1], [200, 403], $corpo);
            if ($m[1] === '200') $aceitos[] = $perfil;
        }

        return $aceitos;
    }

    /** O pedido da tela com as chaves como vieram, conforme o contrato que a própria página traz. */
    private function telaSemMexer(string $rota): array
    {
        $html = $this->admin->get($rota)->html;
        if (str_contains($html, 'id="auth-api-profiles"')) return ['site_name' => 'Outro'];
        preg_match_all('/class="auth-api-profile"[^>]*value="(\d+)"[^>]* checked>/', $html, $m);

        return ['site_name' => 'Outro', 'auth_api_allowed_profiles' => implode(',', $m[1])];
    }

    /** @return array<string,mixed> classe => [valor => marcado], e o HTML da lista */
    private function chaves(string $rota): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $this->admin->get($rota)->html);
        $lista = $dom->getElementById('auth-api-profiles');
        $chaves = ['auth-api-profile' => [], 'auth-api-profile-missing' => [], 'html' => $dom->saveHTML($lista)];
        foreach ($lista->getElementsByTagName('input') as $chave) $chaves[$chave->getAttribute('class')][$chave->getAttribute('value')] = $chave->hasAttribute('checked');

        return $chaves;
    }

    private function salvar(string $rota, array $campos): array
    {
        // A tela manda a versão da lista que mostrou e, quando pedida, a senha (REQ-404).
        if (isset($campos['auth_api_profiles_add']) || isset($campos['auth_api_profiles_remove'])) {
            preg_match('/data-api-profiles-version="([0-9a-f]+)"/', $this->admin->get($rota)->html, $m);
            $campos += ['auth_api_profiles_version' => $m[1] ?? '', 'reautenticacao_senha' => self::SENHA];
        }
        $campos = AmbienteFormulario::salvar($campos, AmbienteFormulario::versoes($this->admin->get($rota)->html));
        $resposta = $this->admin->ajax($rota, 'salvar', $campos, $this->csrf);
        self::assertSame(200, $resposta->status, $resposta->html);

        return $resposta->json();
    }

    private function env(): array
    {
        return Dotenv\Dotenv::parse((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . $this->app->host . '/.env'));
    }

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }
}

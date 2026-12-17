<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-371 / BATCH-381 (CA-3): o navegador só recebe a URL do Gravatar de quem tem foto, confirmado pelo
 * servidor, com cache por usuário. Consulta e gravação entram por dublês em `$_GESTOR`: sem rede e sem banco.
 */
final class UsuarioGravatarVerificacaoReq371Test extends TestCase
{
    private const EMAIL = 'conta@exemplo.com';

    private array $gestorOriginal;
    private string $hash;
    /** @var list<string> */
    private array $consultas = [];
    /** @var list<string> */
    private array $gravacoes = [];
    private ?bool $resposta = false;
    private bool $gravacaoOk = true;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->gestorOriginal = $_GESTOR ?? [];
        $this->hash = hash('sha256', self::EMAIL);
        unset($_GESTOR['usuario'], $_GESTOR['usuario-gravatar-agendado']);
        $_GESTOR['contents-path'] = null;
        $_GESTOR['usuario-preferencias-cache'] = [7 => []];
        $_GESTOR['usuario-gravatar-cache'] = [];
        $_GESTOR['usuario-gravatar-consultar'] = function (string $hash): ?bool {
            $this->consultas[] = $hash;
            return $this->resposta;
        };
        $_GESTOR['usuario-gravatar-gravar'] = function (int $id, string $valor): bool {
            $this->gravacoes[] = $id . '|' . $valor;
            return $this->gravacaoOk;
        };
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->gestorOriginal;
    }

    private function usuario(array $extra = []): array
    {
        return $extra + ['id_usuarios' => 7, 'avatar' => null, 'email' => ' Conta@Exemplo.com '];
    }

    private function cache(string $existe, int $proxima, ?string $hash = null): void
    {
        global $_GESTOR;
        $_GESTOR['usuario-gravatar-cache'][7] = $existe . ':' . ($hash ?? $this->hash) . ':' . $proxima;
    }

    public function testRenderizacaoNaoConsultaEContaDesconhecidaFicaNoFallback(): void
    {
        global $_GESTOR;
        $avatar = gestor_usuario_avatar($this->usuario());
        self::assertSame(['url' => null, 'origem' => 'nenhum', 'caminho' => null], $avatar);
        self::assertSame([], $this->consultas, 'nada de rede durante a renderização');
        self::assertSame([7, $this->hash], $_GESTOR['usuario-gravatar-agendado']);

        // O bloco do <img> sai do template: sobra o fallback (ícone ou iniciais), sem requisição do navegador.
        $html = gestor_usuario_avatar_html_aplicar('OS<!-- a < --><img src="#c2f-avatar-url#"><!-- a > -->', 'a', $avatar);
        self::assertSame('OS', $html);
    }

    public function testContaSemFotoNuncaRecebeUrl(): void
    {
        global $_GESTOR;
        $this->cache('nao', time() + 3600);
        self::assertSame('nenhum', gestor_usuario_avatar($this->usuario())['origem']);
        self::assertArrayNotHasKey('usuario-gravatar-agendado', $_GESTOR, 'resposta negativa também fica em cache');
    }

    public function testContaComFotoRecebeUrlQueNaoResponde404(): void
    {
        global $_GESTOR;
        $this->cache('sim', time() + 3600);
        $avatar = gestor_usuario_avatar($this->usuario());
        self::assertSame('gravatar', $avatar['origem']);
        self::assertSame('https://www.gravatar.com/avatar/' . $this->hash . '?s=160&d=mp', $avatar['url']);
        self::assertArrayNotHasKey('usuario-gravatar-agendado', $_GESTOR);
    }

    public function testVerificacaoVencidaMantemOResultadoEAgendaUmaVez(): void
    {
        global $_GESTOR;
        $this->cache('sim', time() - 1);
        self::assertSame('gravatar', gestor_usuario_avatar($this->usuario())['origem']);
        self::assertSame([7, $this->hash], $_GESTOR['usuario-gravatar-agendado']);
        $_GESTOR['usuario-preferencias-cache'][8] = [];
        gestor_usuario_avatar(['id_usuarios' => 8, 'avatar' => null, 'email' => 'outra@exemplo.com']);
        self::assertSame([7, $this->hash], $_GESTOR['usuario-gravatar-agendado'], 'um usuário por requisição');
        self::assertSame([], $this->consultas);
    }

    public function testTrocaDeEmailInvalidaOCache(): void
    {
        $this->cache('sim', time() + 3600, hash('sha256', 'antigo@exemplo.com'));
        self::assertSame('nenhum', gestor_usuario_avatar($this->usuario())['origem']);
    }

    public function testPreferenciaDesligadaOuSemEmailNaoConsultaNemAgenda(): void
    {
        global $_GESTOR;
        $_GESTOR['usuario-preferencias-cache'][7] = ['avatar_usar_gravatar' => '0'];
        $this->cache('sim', time() + 3600);
        self::assertSame('nenhum', gestor_usuario_avatar($this->usuario(), true)['origem']);
        $_GESTOR['usuario-preferencias-cache'][7] = [];
        self::assertSame('nenhum', gestor_usuario_avatar($this->usuario(['email' => 'invalido']), true)['origem']);
        // Foto própria: o Gravatar nem é perguntado.
        self::assertSame('arquivo', gestor_usuario_avatar($this->usuario(['avatar' => 'files/eu.png']), true)['origem']);
        self::assertSame([], $this->consultas);
        self::assertArrayNotHasKey('usuario-gravatar-agendado', $_GESTOR);
    }

    public function testAcaoDoPerfilVerificaNaHora(): void
    {
        global $_GESTOR;
        $this->resposta = true;
        $_GESTOR['usuario'] = $this->usuario();
        self::assertSame('gravatar', gestor_usuario_avatar_atualizar(null, true)['origem']);
        self::assertSame([$this->hash], $this->consultas);
        self::assertCount(2, $this->gravacoes, 'reserva e resultado');
        self::assertStringStartsWith('7|?:' . $this->hash . ':', $this->gravacoes[0]);
        self::assertStringStartsWith('7|sim:' . $this->hash . ':', $this->gravacoes[1]);
        // Com o resultado em cache não há outra consulta.
        gestor_usuario_avatar_atualizar(null, true);
        self::assertCount(1, $this->consultas);

        $perfil = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        self::assertSame(2, preg_match_all('/gestor_usuario_avatar_atualizar\(.+, true\);/', $perfil));
    }

    /** @return array<string, array{int, int, string}> prazo restante, consultas e origem esperadas */
    public static function idades(): array
    {
        return [
            'resposta de 30 s' => [86400 - 30, 0, 'nenhum'],
            'resposta de 2 min' => [86400 - 120, 1, 'gravatar'],
            'resposta de 20 h' => [4 * 3600, 1, 'gravatar'],
            'falha de 30 s' => [900 - 30, 0, 'nenhum'],
            'falha de 2 min' => [900 - 120, 1, 'gravatar'],
        ];
    }

    #[DataProvider('idades')]
    public function testAcaoDoPerfilIgnoraResultadoComMaisDeUmMinuto(int $resta, int $consultas, string $origem): void
    {
        global $_GESTOR;
        $this->resposta = true; // acabou de cadastrar a foto no Gravatar
        $this->cache('nao', time() + $resta);
        self::assertSame('nenhum', gestor_usuario_avatar($this->usuario())['origem'], 'fluxo normal segue o TTL');
        self::assertArrayNotHasKey('usuario-gravatar-agendado', $_GESTOR);
        self::assertSame($origem, gestor_usuario_avatar($this->usuario(), true)['origem']);
        self::assertCount($consultas, $this->consultas);
    }

    /** @return array<string, array{mixed, bool}> */
    public static function chaves(): array
    {
        return [
            'interna' => ['avatar_gravatar_verificacao', true],
            'interna em maiúsculas' => ['AVATAR_Gravatar_verificacao', true],
            'interna com acento' => ['avatar_gravatar_verificacão', true],
            'interna com caractere invisível' => ["avatar_gravatar_\u{200B}verificacao", true],
            'interna com quebra de linha' => ["avatar_gravatar_verificacao\n", true],
            'lista' => [['avatar_gravatar_verificacao'], true],
            'preferência do dashboard' => ['dashboard_widgets_ordem', false],
        ];
    }

    #[DataProvider('chaves')]
    public function testChaveReservadaNaoEhGravavelPeloCliente(mixed $chave, bool $reservada): void
    {
        self::assertSame($reservada, usuario_preferencia_chave_reservada($chave));
    }

    public function testDashboardRecusaAChaveReservadaAntesDoBanco(): void
    {
        $fonte = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.php');
        self::assertSame(1, preg_match('/^function dashboard_preferencias_salvar\(.*?^\}/ms', $fonte, $m));
        $funcao = 'req371_' . bin2hex(random_bytes(4));
        eval(str_replace(['function dashboard_preferencias_salvar', 'banco_select('], ['function ' . $funcao, 'req371_banco_select('], $m[0])
            . ' if(!function_exists("req371_banco_select")){ function req371_banco_select($q){ throw new RuntimeException("chegou ao banco"); } }');
        global $_GESTOR;
        $_GESTOR['usuario-id'] = 7;
        $log = ini_set('error_log', $arquivo = tempnam(sys_get_temp_dir(), 'req371'));
        try {
            self::assertFalse($funcao('AVATAR_gravatar_verificacao', 'sim:x:1'));
            self::assertSame('', (string) file_get_contents($arquivo), 'recusada antes de consultar o banco');
            $funcao('dashboard_densidade', 'm');
            self::assertStringContainsString('chegou ao banco', (string) file_get_contents($arquivo), 'as demais seguem gravando');
        } finally {
            ini_set('error_log', (string) $log);
            unlink($arquivo);
        }
    }

    /** @return array<string, array{?bool, ?bool, string, int}> */
    public static function respostas(): array
    {
        return [
            'tem foto' => [true, true, 'sim', 86400],
            'sem foto' => [false, false, 'nao', 86400],
            'falha de rede mantém o anterior e tenta antes' => [null, true, 'sim', 900],
        ];
    }

    #[DataProvider('respostas')]
    public function testPrazoPorResposta(?bool $resposta, ?bool $esperado, string $gravado, int $ttl): void
    {
        global $_GESTOR;
        $this->resposta = $resposta;
        $this->cache('sim', time() - 1);
        self::assertSame($esperado, gestor_usuario_gravatar_verificar(7, $this->hash));
        [$existe, , $proxima] = explode(':', $_GESTOR['usuario-gravatar-cache'][7]);
        self::assertSame($gravado, $existe);
        self::assertEqualsWithDelta(time() + $ttl, (int) $proxima, 3);
    }

    public function testFalhaSemHistoricoContinuaDesconhecida(): void
    {
        $this->resposta = null;
        self::assertNull(gestor_usuario_gravatar_verificar(7, $this->hash));
        self::assertNull(gestor_usuario_gravatar_verificar(7, $this->hash));
        self::assertCount(1, $this->consultas, 'a falha também fica em cache');
        self::assertSame('nenhum', gestor_usuario_avatar($this->usuario())['origem']);
    }

    public function testSemConseguirGravarNaoConsulta(): void
    {
        $this->gravacaoOk = false;
        self::assertNull(gestor_usuario_gravatar_verificar(7, $this->hash));
        self::assertSame([], $this->consultas);
    }

    /** @return array<string, array{mixed}> */
    public static function valoresInvalidos(): array
    {
        $h = str_repeat('a', 64);
        return ['nulo' => [null], 'vazio' => [''], 'estado' => ["talvez:$h:9999999999"], 'hash curto' => ['sim:abc:9999999999'],
            'sem prazo' => ["sim:$h:"], 'quebra de linha' => ["sim:$h:1500\n"], 'prazo absurdo' => ["sim:$h:999999999999"]];
    }

    #[DataProvider('valoresInvalidos')]
    public function testValorGravadoInvalidoContaComoVencido(mixed $valor): void
    {
        self::assertTrue(gestor_usuario_gravatar_estado($valor, str_repeat('a', 64), 1000)['vencida']);
    }

    public function testConsultaSoAceitaHash(): void
    {
        self::assertNull(gestor_usuario_gravatar_consultar('../../evil'));
        self::assertNull(gestor_usuario_gravatar_consultar(self::EMAIL));
        self::assertNull(gestor_usuario_gravatar_consultar(null));
    }

    public function testChaveInternaForaDaAllowlistELinhaDeComandoNaoAgenda(): void
    {
        global $_GESTOR;
        self::assertNull(usuario_preferencia_normalizar(USUARIO_GRAVATAR_CHAVE, '1'));
        self::assertFalse(usuario_preferencia_salvar(USUARIO_GRAVATAR_CHAVE, '1', 7));
        unset($_GESTOR['usuario-gravatar-consultar']);
        gestor_usuario_avatar($this->usuario());
        self::assertArrayNotHasKey('usuario-gravatar-agendado', $_GESTOR);
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-355 / BATCH-365 — BL-021: a engine de cron respeita a agenda (`expressao_cron`, onde o
 * compilador já converte `hora`/`dia`) com semântica de recuperação, e não sobrepõe nem repete
 * execuções da mesma tarefa.
 *
 * Os cenários simulam o crontab documentado: um tick por frequência (diário às 03:00 ou 00:00,
 * minutário a cada 10 minutos).
 */
final class CronAgendaTravaBl021Test extends TestCase
{
    private string $dirTrava;
    private array $gestorOriginal;
    private array $bancoOriginal;

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'banco-sqlite.php';
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'cron.php';
    }

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        $this->gestorOriginal = $_GESTOR;
        $this->bancoOriginal = $_BANCO;
        $this->dirTrava = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-bl021-' . bin2hex(random_bytes(4));
        mkdir($this->dirTrava, 0777, true);
        CronBl021Contador::$chamadas = 0;
    }

    protected function tearDown(): void
    {
        global $_GESTOR, $_BANCO;
        $_GESTOR = $this->gestorOriginal;
        $_BANCO = $this->bancoOriginal;
        $this->apagarArvore($this->dirTrava);
    }

    private function apagarArvore(string $dir): void
    {
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            is_dir($f) ? $this->apagarArvore($f) : @unlink($f);
        }
        @rmdir($dir);
    }

    private static function ts(string $quando): int
    {
        return (int)strtotime($quando);
    }

    private static function diaria0330(): array
    {
        return ['id' => 'relatorio', 'frequencia' => 'diario', 'expressao_cron' => cron_expressao_declarada(['hora' => '03:30'], 'diario')];
    }

    // ===================== avaliação da expressão =====================

    public function testExpressaoCorrespondeAoMinutoCerto(): void
    {
        self::assertTrue(cron_expressao_corresponde('30 3 * * *', self::ts('2026-12-14 03:30:00')));
        self::assertFalse(cron_expressao_corresponde('30 3 * * *', self::ts('2026-12-14 10:00:00')));
        self::assertTrue(cron_expressao_corresponde('*/10 * * * *', self::ts('2026-12-14 10:20:00')));
        self::assertTrue(cron_expressao_corresponde('0,30 8-18 * * 1-5', self::ts('2026-12-14 08:30:00'))); // segunda
        self::assertFalse(cron_expressao_corresponde('0,30 8-18 * * 1-5', self::ts('2026-12-13 08:30:00'))); // domingo
        self::assertTrue(cron_expressao_corresponde('0 0 * * 7', self::ts('2026-12-13 00:00:00')), '7 também é domingo');
        self::assertTrue(cron_expressao_corresponde('0 12 15 * 1', self::ts('2026-12-14 12:00:00')), 'dia OU semana');
        self::assertNull(cron_expressao_corresponde('99 * * * *', time()));
    }

    public function testOcorrenciaEntreDevolveAUltimaDoIntervalo(): void
    {
        self::assertSame(
            self::ts('2026-12-14 03:30:00'),
            cron_expressao_ocorrencia_entre('30 3 * * *', self::ts('2026-12-13 03:30:00'), self::ts('2026-12-15 03:00:00'))
        );
        self::assertNull(cron_expressao_ocorrencia_entre('30 3 * * *', self::ts('2026-12-14 03:30:00'), self::ts('2026-12-15 03:00:00')), 'início é exclusivo');
        self::assertSame(
            self::ts('2026-12-01 04:00:00'),
            cron_expressao_ocorrencia_entre('0 4 1 * *', self::ts('2026-11-15 00:00:00'), self::ts('2026-12-14 10:00:00')),
            'retroativo mensal'
        );
    }

    // ===================== crontab real: tick diário às 03:00 =====================

    public function testTickDiarioAs0300ComTarefa0330RodaNoTickSeguinteSemRepetir(): void
    {
        $tarefa = self::diaria0330();

        // Dia 1, 03:00: nunca executada -> devida.
        self::assertTrue(cron_tarefa_devida($tarefa, self::ts('2026-12-14 03:00:00'), null, 'diario')['devida']);

        // Dia 2, 03:00: a ocorrência de ontem 03:30 ainda não foi atendida -> recupera.
        $r = cron_tarefa_devida($tarefa, self::ts('2026-12-15 03:00:00'), self::ts('2026-12-14 03:00:00'), 'diario');
        self::assertTrue($r['devida']);
        self::assertSame(self::ts('2026-12-14 03:30:00'), $r['ocorrencia']);

        // Mesmo tick rodado de novo minutos depois: nada novo -> não repete.
        $r = cron_tarefa_devida($tarefa, self::ts('2026-12-15 03:05:00'), self::ts('2026-12-15 03:00:00'), 'diario');
        self::assertFalse($r['devida']);
        self::assertSame('fora-da-agenda', $r['motivo']);
    }

    public function testAgendaPropriaNuncaExecutadaNaoRodaForaDoHorario(): void
    {
        $mensal = ['id' => 'fechamento', 'frequencia' => 'mensal', 'expressao_cron' => cron_expressao_declarada(['hora' => '04:00', 'dia' => 5], 'mensal')];
        self::assertSame('0 4 5 * *', $mensal['expressao_cron']);

        // Ativada no dia 20 às 14:07: não roda agora; espera o próximo dia 5.
        $r = cron_tarefa_devida($mensal, self::ts('2026-12-20 14:07:00'), null, 'minutario');
        self::assertFalse($r['devida']);
        self::assertSame('fora-da-agenda', $r['motivo']);
        self::assertFalse(cron_tarefa_devida($mensal, self::ts('2027-01-04 23:50:00'), null, 'minutario')['devida']);
        self::assertTrue(cron_tarefa_devida($mensal, self::ts('2027-01-05 04:00:00'), null, 'minutario')['devida']);
    }

    public function testUltimoDisparoNoFuturoEhTratadoComoAusente(): void
    {
        $tarefa = self::diaria0330();
        $futuro = self::ts('2026-12-15 06:00:00'); // legado gravado pelo NOW() de um banco adiantado

        self::assertTrue(cron_tarefa_devida($tarefa, self::ts('2026-12-15 03:30:00'), $futuro, 'minutario')['devida'], 'não fica parada até o relógio alcançar');
        self::assertFalse(cron_tarefa_devida($tarefa, self::ts('2026-12-15 03:00:00'), $futuro, 'minutario')['devida'], 'e não roda fora do horário (regra N2)');
    }

    public function testSegundoProcessoVeUltimoDisparoGravadoSobATravaENaoExecuta(): void
    {
        global $_BANCO;
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => banco_sqlite_conectar(':memory:')];
        $_BANCO['conexao']->exec('CREATE TABLE cron_tarefas (id VARCHAR(100), ultimo_disparo DATETIME NULL, ultima_duracao_ms INTEGER NULL, ultimo_status VARCHAR(20) NULL, ultimo_log TEXT NULL, data_modificacao DATETIME NULL)');
        $_BANCO['conexao']->exec("INSERT INTO cron_tarefas (id) VALUES ('bl021-n1')");

        $tarefa = ['id' => 'bl021-n1', 'frequencia' => 'diario', 'expressao_cron' => '0 3 * * *', 'funcao_callback' => 'cron_bl021_callback_ok'];
        $agora = time();
        // Os dois processos avaliaram a agenda antes de qualquer gravação (ultimo_disparo null).
        $verificar = fn($t) => cron_tarefa_devida($t, $agora, cron_tarefa_ultimo_disparo($t['id']), 'diario')['devida'];
        $opcoes = ['driver' => 'arquivo', 'diretorio' => $this->dirTrava, 'registrar' => true, 'verificar' => $verificar];

        $primeiro = cron_tarefa_executar_com_trava($tarefa, $opcoes);
        self::assertSame('sucesso', $primeiro['status']);
        self::assertNotNull(cron_tarefa_ultimo_disparo('bl021-n1'), 'gravado antes de liberar a trava');

        self::assertFalse(cron_tarefa_executar_com_trava($tarefa, $opcoes), 'a reconferência vê o disparo e não executa');
        self::assertSame(1, CronBl021Contador::$chamadas);

        $engine = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/cron.php');
        self::assertStringContainsString("\$opcoes = Array('registrar' => true);", $engine);
        self::assertStringNotContainsString('cron_tarefa_registrar(', $engine);
    }

    public function testTickMinutarioRodaAHoraExataEOTickDiarioNaoDuplica(): void
    {
        $tarefa = self::diaria0330();
        $ontem0330 = self::ts('2026-12-14 03:30:00');

        self::assertFalse(cron_tarefa_devida($tarefa, self::ts('2026-12-15 03:20:00'), $ontem0330, 'minutario')['devida']);
        self::assertTrue(cron_tarefa_devida($tarefa, self::ts('2026-12-15 03:30:00'), $ontem0330, 'minutario')['devida']);

        // O tick diário das 03:00 do dia seguinte vê que a de 03:30 já foi atendida.
        $hoje0330 = self::ts('2026-12-15 03:30:00');
        self::assertFalse(cron_tarefa_devida($tarefa, self::ts('2026-12-16 03:00:00'), $hoje0330, 'diario')['devida']);
    }

    public function testRetroativoLimitadoAUmPeriodo(): void
    {
        $tarefa = self::diaria0330();
        // Parada por 5 dias: roda uma vez (a ocorrência mais recente), não cinco.
        $r = cron_tarefa_devida($tarefa, self::ts('2026-12-20 03:00:00'), self::ts('2026-12-15 03:00:00'), 'diario');
        self::assertTrue($r['devida']);
        self::assertSame(self::ts('2026-12-19 03:30:00'), $r['ocorrencia']);
    }

    // ===================== tarefas sem agenda própria =====================

    public function testTickDiarioAMeiaNoiteRodaTarefaSemHora(): void
    {
        $tarefa = ['id' => 'limpeza', 'frequencia' => 'diario', 'expressao_cron' => '0 3 * * *']; // padrão da frequência
        self::assertFalse(cron_tarefa_agenda_propria($tarefa));

        self::assertTrue(cron_tarefa_devida($tarefa, self::ts('2026-12-15 00:00:00'), self::ts('2026-12-14 00:00:00'), 'diario')['devida']);
        self::assertFalse(
            cron_tarefa_devida($tarefa, self::ts('2026-12-15 00:05:00'), self::ts('2026-12-15 00:00:00'), 'diario')['devida'],
            'nenhum disparo duplo no mesmo período'
        );
        self::assertSame('outra-frequencia', cron_tarefa_devida($tarefa, self::ts('2026-12-15 03:00:00'), null, 'minutario')['motivo']);
    }

    public function testMinutarioSemExpressaoPropriaRodaACadaTick(): void
    {
        foreach (['', '*/10 * * * *'] as $expressao) {
            $tarefa = ['id' => 'fila', 'frequencia' => 'minutario', 'expressao_cron' => $expressao];
            self::assertTrue(cron_tarefa_devida($tarefa, self::ts('2026-12-15 10:03:00'), self::ts('2026-12-15 10:02:00'), 'minutario')['devida']);
        }
    }

    public function testMinutarioComExpressaoPropria(): void
    {
        $tarefa = ['id' => 'rel', 'frequencia' => 'minutario', 'expressao_cron' => '*/30 * * * *'];
        self::assertTrue(cron_tarefa_agenda_propria($tarefa));
        self::assertFalse(cron_tarefa_devida($tarefa, self::ts('2026-12-15 10:10:00'), self::ts('2026-12-15 10:00:00'), 'minutario')['devida']);
        self::assertTrue(cron_tarefa_devida($tarefa, self::ts('2026-12-15 10:30:00'), self::ts('2026-12-15 10:00:00'), 'minutario')['devida']);
    }

    public function testTickMinutarioSelecionaAgendaPropriaDasOutrasFrequencias(): void
    {
        $tarefas = [
            ['id' => 'm', 'frequencia' => 'minutario', 'expressao_cron' => '*/10 * * * *'],
            ['id' => 'd-padrao', 'frequencia' => 'diario', 'expressao_cron' => '0 3 * * *'],
            ['id' => 'd-0330', 'frequencia' => 'diario', 'expressao_cron' => '30 3 * * *'],
            ['id' => 'c', 'frequencia' => 'customizado', 'expressao_cron' => '15 */2 * * *'],
        ];
        self::assertSame(['m', 'd-0330', 'c'], array_column(cron_tarefas_do_tick('minutario', $tarefas), 'id'));
        self::assertSame(['d-padrao', 'd-0330'], array_column(cron_tarefas_do_tick('diario', $tarefas), 'id'));
    }

    public function testExpressaoInvalidaNuncaRoda(): void
    {
        $custom = ['id' => 'y', 'frequencia' => 'customizado', 'expressao_cron' => ''];
        self::assertSame('expressao-invalida', cron_tarefa_devida($custom, time(), null)['motivo']);
    }

    // ===================== M3: relógio único (PHP) =====================

    public function testUltimoDisparoGravadoPeloRelogioDoPhp(): void
    {
        global $_BANCO;
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => banco_sqlite_conectar(':memory:')];
        $_BANCO['conexao']->exec('CREATE TABLE cron_tarefas (id VARCHAR(100), ultimo_disparo DATETIME NULL, ultima_duracao_ms INTEGER NULL, ultimo_status VARCHAR(20) NULL, ultimo_log TEXT NULL, data_modificacao DATETIME NULL)');
        $_BANCO['conexao']->exec("INSERT INTO cron_tarefas (id) VALUES ('t1')");

        $inicio = self::ts('2026-12-15 03:30:07');
        cron_tarefa_registrar('t1', 'sucesso', 10, 'ok', $inicio);

        self::assertSame('2026-12-15 03:30:07', $_BANCO['conexao']->query("SELECT ultimo_disparo FROM cron_tarefas WHERE id='t1'")->fetchColumn());
        self::assertSame($inicio, cron_tarefa_ultimo_disparo('t1'));

        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cron.php');
        self::assertStringNotContainsString("banco_update_campo('ultimo_disparo', 'NOW()'", $fonte);
    }

    // ===================== trava anti-sobreposição =====================

    public function testSegundaAquisicaoDaMesmaTarefaEhRecusada(): void
    {
        $a = cron_trava_adquirir('tarefa-lenta', 'arquivo', $this->dirTrava);
        self::assertIsArray($a);
        self::assertNull(cron_trava_adquirir('tarefa-lenta', 'arquivo', $this->dirTrava), 'execução sobreposta');
        $outra = cron_trava_adquirir('outra-tarefa', 'arquivo', $this->dirTrava);
        self::assertIsArray($outra, 'travas são por tarefa');

        cron_trava_liberar($a);
        cron_trava_liberar($outra);

        $b = cron_trava_adquirir('tarefa-lenta', 'arquivo', $this->dirTrava);
        self::assertIsArray($b, 'liberada, pode rodar de novo');
        cron_trava_liberar($b);
        cron_trava_liberar($b); // idempotente
        self::assertTrue($b['liberada']);
    }

    public function testExecucaoComTravaPulaQuandoOutraEstaEmCurso(): void
    {
        $tarefa = ['id' => 'bl021-ocupada', 'funcao_callback' => 'cron_bl021_callback_ok'];
        $ocupada = cron_trava_adquirir('bl021-ocupada', 'arquivo', $this->dirTrava);

        self::assertNull(cron_tarefa_executar_com_trava($tarefa, ['driver' => 'arquivo', 'diretorio' => $this->dirTrava]));
        self::assertSame(0, CronBl021Contador::$chamadas);
        cron_trava_liberar($ocupada);
    }

    public function testVerificacaoSobATravaEvitaRepeticao(): void
    {
        $tarefa = ['id' => 'bl021-verif', 'funcao_callback' => 'cron_bl021_callback_ok'];
        $opcoes = ['driver' => 'arquivo', 'diretorio' => $this->dirTrava, 'verificar' => fn($t) => false];

        self::assertFalse(cron_tarefa_executar_com_trava($tarefa, $opcoes));
        self::assertSame(0, CronBl021Contador::$chamadas);

        $opcoes['verificar'] = fn($t) => true;
        $r = cron_tarefa_executar_com_trava($tarefa, $opcoes);
        self::assertSame('sucesso', $r['status']);
        self::assertIsInt($r['inicio']);
        self::assertSame(1, CronBl021Contador::$chamadas);
    }

    public function testTravaEhLiberadaMesmoQuandoOCallbackFalha(): void
    {
        $tarefa = ['id' => 'bl021-falha', 'funcao_callback' => 'cron_bl021_callback_explode'];
        $r = cron_tarefa_executar_com_trava($tarefa, ['driver' => 'arquivo', 'diretorio' => $this->dirTrava]);
        self::assertSame('erro', $r['status']);

        $depois = cron_trava_adquirir('bl021-falha', 'arquivo', $this->dirTrava);
        self::assertIsArray($depois, 'falha não pode deixar a trava presa');
        cron_trava_liberar($depois);
    }

    public function testArquivoDeTravaFicaNaPastaDoProjeto(): void
    {
        global $_GESTOR;
        $_GESTOR['ROOT_PATH'] = $this->dirTrava . DIRECTORY_SEPARATOR;

        $dir = cron_trava_diretorio();
        self::assertSame($this->dirTrava . DIRECTORY_SEPARATOR . 'temp' . DIRECTORY_SEPARATOR . 'cron-travas', $dir);

        $t = cron_trava_adquirir('na-pasta', 'arquivo');
        self::assertStringStartsWith($dir, $t['caminho']);
        cron_trava_liberar($t);
        self::assertFileExists($t['caminho'], 'o arquivo de trava não é apagado (DEC-136)');
    }

    public function testNomeDaTravaMysqlCalculadoUmaVezPrefixadoPeloBanco(): void
    {
        $nome = cron_trava_nome('banco_a', 'x');
        self::assertSame(49, strlen($nome), 'dentro do limite de 64 do GET_LOCK');
        self::assertStringStartsWith('c2f.cron.', $nome);
        self::assertNotSame($nome, cron_trava_nome('banco_b', 'x'), 'instalações no mesmo servidor não colidem');

        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cron.php');
        self::assertStringContainsString("'nome' => \$nome", $fonte, 'nome guardado na trava');
        self::assertStringContainsString("RELEASE_LOCK('\".\$trava['nome'].\"')", $fonte);
        self::assertMatchesRegularExpression('/if\(\$valor !== \'1\'\)\{[^}]*cron_trava_desconectar\(\$conexao\);\s*return null;\s*\}/', $fonte, 'GET_LOCK 0/NULL = não adquirida');
        self::assertStringContainsString('register_shutdown_function', $fonte, 'liberação também em erro fatal');
        self::assertMatchesRegularExpression('/finally\s*\{\s*cron_trava_liberar/', $fonte);
    }

    public function testEngineConsultaAgendaTravaEReverificacao(): void
    {
        $engine = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/cron.php');
        self::assertStringContainsString('cron_tarefa_devida(', $engine);
        self::assertStringContainsString('cron_tarefas_do_tick(', $engine);
        self::assertStringContainsString("\$opcoes['verificar']", $engine);
        self::assertStringContainsString('cron_tarefa_executar_com_trava($tarefa, $opcoes)', $engine);
        self::assertStringNotContainsString('cron_relogio_banco_deslocamento', $engine);
    }
}

final class CronBl021Contador
{
    public static int $chamadas = 0;
}

function cron_bl021_callback_ok($parametros = [])
{
    CronBl021Contador::$chamadas++;
    return ['status' => 'sucesso', 'log' => 'ok'];
}

function cron_bl021_callback_explode($parametros = [])
{
    throw new RuntimeException('falha simulada');
}

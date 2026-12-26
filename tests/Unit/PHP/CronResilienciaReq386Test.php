<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cron.php';

/**
 * REQ-386 / BATCH-396 — o cron sobrevive à espera de rede: sessão MySQL longa, contratação distribuída
 * sem rede sob a trava, tempos limite coerentes no canal, log sem perda e diagnóstico fiel.
 */
final class CronResilienciaReq386Test extends TestCase
{
    private const RUNNER = CONN2FLOW_ROOT . '/tests/Fixtures/cron-req386-runner.php';

    private array $bancoAntes;
    private $configAntes;

    protected function setUp(): void
    {
        $this->bancoAntes = $GLOBALS['_BANCO'];
        $this->configAntes = $GLOBALS['_CONFIG']['modulo-distribuido'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['_BANCO'] = $this->bancoAntes;
        $GLOBALS['_CONFIG']['modulo-distribuido'] = $this->configAntes;
    }

    private function rodar(string ...$argumentos): array
    {
        $processo = proc_open(array_merge([PHP_BINARY, self::RUNNER], $argumentos), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($processo);
        $saida = (string)stream_get_contents($pipes[1]);
        $erro = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($processo), $saida . $erro);
        $dados = json_decode($saida, true);
        self::assertIsArray($dados, $saida . $erro);
        return $dados;
    }

    // ===================== 1. sessão =====================

    public function testSessaoMysqlDoCronEhElevadaSemReduzirOServidor(): void
    {
        $r = $this->rodar('sessao');
        self::assertTrue($r['ajustou']);
        self::assertSame(['SET SESSION wait_timeout = CAST(GREATEST(@@SESSION.wait_timeout, 28800) AS SIGNED)'], $r['consultas']);
        self::assertSame(28800, $r['pdo'], 'a conexão PDO do canal lê o mesmo valor');
    }

    public function testSqliteEDemoNaoRecebemOAjuste(): void
    {
        global $_BANCO;
        // Sem conexão: qualquer consulta falharia o teste.
        $_BANCO = ['tipo' => 'sqlite', 'arquivo' => '/caminho/que/nao/existe/x.sqlite'];
        self::assertFalse(cron_banco_sessao_longa());
        self::assertArrayNotHasKey('sessao-wait-timeout', $_BANCO);
        self::assertArrayNotHasKey('conexao', $_BANCO);
    }

    public function testEngineElevaASessaoAntesDoPipelineERenovaNoFimDoTick(): void
    {
        $engine = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/cron.php');
        self::assertMatchesRegularExpression('/cron_banco_sessao_longa\(\);\s*\/\/ =+ Pipeline\.\s*cron_pipeline\(\);/', $engine);

        $execucao = strpos($engine, 'cron_tarefa_executar_com_trava($tarefa, $opcoes)');
        $hook = strpos($engine, "hook_do_action('cron', \$frequencia)");
        $renovacao = strpos($engine, 'cron_distribuido_renovar()');
        self::assertIsInt($renovacao);
        self::assertGreaterThan($execucao, $renovacao);
        self::assertGreaterThan($hook, $renovacao);
    }

    // ===================== 2. contratação sem rede sob a trava =====================

    public function testEstadoVencidoNaoAbreRedeNaTarefaERenovaDepois(): void
    {
        $r = $this->rodar('conta', 'vencido', 'ok');
        self::assertSame('sucesso', $r['status']);
        self::assertSame(['scheduling'], $r['modulos_na_tarefa'], 'último estado conhecido');
        self::assertSame(0, $r['chamadas_na_tarefa'], 'nenhuma chamada sob a trava');
        self::assertSame(['scheduling' => 'sucesso', 'fora-do-plano' => 'aviso'], $r['contratacao']);
        self::assertFalse($r['sem_rede_depois'], 'o modo termina com a tarefa');
        self::assertTrue($r['renovou']);
        self::assertSame(1, $r['chamadas']);
        self::assertSame(['scheduling', 'orders'], $r['modulos_depois']);
        self::assertNull($r['de_novo'], 'uma renovação por tick');
    }

    public function testCentralForaDoArNaRenovacaoMantemOUltimoEstado(): void
    {
        $r = $this->rodar('conta', 'vencido', 'timeout');
        self::assertSame('sucesso', $r['status']);
        self::assertSame(0, $r['chamadas_na_tarefa']);
        self::assertFalse($r['renovou']);
        self::assertSame(['scheduling'], $r['modulos_depois']);
    }

    public function testSemEstadoConhecidoATarefaConsultaOCentral(): void
    {
        $r = $this->rodar('conta', 'sem-estado', 'ok');
        self::assertSame(1, $r['chamadas_na_tarefa']);
        self::assertSame(['scheduling', 'orders'], $r['modulos_na_tarefa']);
        self::assertNull($r['renovou'], 'nada vencido foi usado');
        self::assertSame(1, $r['chamadas']);
    }

    public function testEstadoValidoNaoConsultaNemRenova(): void
    {
        $r = $this->rodar('conta', 'valido', 'ok');
        self::assertSame(0, $r['chamadas']);
        self::assertNull($r['renovou']);
    }

    // ===================== 3. tempos limite do canal =====================

    public static function prazos(): array
    {
        return ['sem limite' => [null, 10, 8], 'acima do teto' => [30, 10, 8], 'conta_local' => [5, 5, 4], 'painel' => [3, 3, 2], 'mínimo' => [1, 2, 1]];
    }

    #[DataProvider('prazos')]
    public function testConfirmarEsperaSempreMenosQueAbrir(?int $pedido, int $abrir, int $confirmar): void
    {
        self::assertSame($abrir, modulo_distribuido_prazo_abrir($pedido));
        self::assertSame($confirmar, modulo_distribuido_prazo_confirmar($abrir));
        self::assertLessThan($abrir, modulo_distribuido_prazo_confirmar($abrir));
    }

    public function testPrazoAusenteOuInvalidoValeComoOChamadorAntigo(): void
    {
        foreach ([null, '5', 'abc', []] as $prazo) {
            self::assertSame(8, modulo_distribuido_prazo_confirmar($prazo));
        }
        self::assertSame(8, modulo_distribuido_prazo_confirmar(999), 'nunca acima do teto');
    }

    public function testAberturaRespeitaOChamadorEOReceptorEsperaMenos(): void
    {
        $GLOBALS['_CONFIG']['modulo-distribuido'] = ['secret' => 's', 'app-id' => '', 'confirmacao-origem' => true];
        $pdo = [];
        foreach (['de', 'para'] as $lado) {
            $pdo[$lado] = new PDO('sqlite::memory:');
            $pdo[$lado]->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo[$lado]->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        }
        $tempos = [];
        $rede = function ($url, $corpo, $cabecalhos, $timeout) use (&$rede, &$tempos, $pdo) {
            $acao = basename((string)parse_url($url, PHP_URL_PATH));
            $tempos[$acao] = $timeout;
            $assinatura = '';
            foreach ($cabecalhos as $linha) {
                if (stripos($linha, 'X-C2F-Signature:') === 0) $assinatura = trim(substr($linha, 16));
            }
            $lado = $acao === 'confirmar' ? 'de' : 'para';
            $dados = modulo_distribuido_validar_envelope($corpo, $assinatura, 's', MODULO_DISTRIBUIDO_SLUG_CONTA, $pdo[$lado]);
            self::assertIsArray($dados);
            $envelope = $acao === 'confirmar'
                ? modulo_distribuido_confirmar_origem($dados, 's', 'central', $pdo['de'])
                : modulo_distribuido_sessao_conceder($dados, 's', 'app', ['endpoint' => 'https://de.example/_api', 'secret' => 's', 'transporte' => $rede], $pdo['para']);
            return json_encode(['status' => 'success', 'data' => $envelope]);
        };
        $config = ['endpoint' => 'https://para.example/_api', 'secret' => 's', 'peer' => 'central', 'transporte' => $rede, 'pdo' => $pdo['de']];

        self::assertIsArray(modulo_distribuido_sessao_abrir($config + ['timeout' => 5], $pdo['de']));
        self::assertSame(['abrir' => 5, 'confirmar' => 4], $tempos);

        self::assertIsArray(modulo_distribuido_sessao_abrir($config, $pdo['de']));
        self::assertSame(['abrir' => 10, 'confirmar' => 8], $tempos);
    }

    // ===================== 4. log =====================

    public function testEscritaConcorrenteNaoPerdeNemMisturaLinhas(): void
    {
        $arquivo = (string)tempnam(sys_get_temp_dir(), 'c2f386');
        file_put_contents($arquivo, "linha anterior\n");
        $processos = [];
        for ($p = 0; $p < 6; $p++) {
            $processos[] = proc_open([PHP_BINARY, self::RUNNER, 'log', $arquivo, 'p' . $p, '150'], [], $pipes);
        }
        foreach ($processos as $processo) self::assertSame(0, proc_close($processo));

        $linhas = file($arquivo, FILE_IGNORE_NEW_LINES);
        unlink($arquivo);
        self::assertSame('linha anterior', array_shift($linhas));
        self::assertCount(900, $linhas);
        self::assertCount(900, array_unique($linhas));
        foreach ($linhas as $linha) self::assertMatchesRegularExpression('/^p\d:\d+:x{300}:fim$/', $linha);

        $engine = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/cron.php');
        self::assertStringContainsString('cron_log_gravar($myFile, $msg)', $engine);
        self::assertStringNotContainsString('file_get_contents($myFile)', $engine);
    }

    // ===================== 5. diagnóstico =====================

    public function testTravaOcupadaContinuaSendoExecucaoEmCurso(): void
    {
        $r = $this->rodar('trava', 'base', '0');
        self::assertNull($r['resultado']);
        self::assertFalse($r['rodou']);
        self::assertSame([], $r['campos'], 'trava ocupada é normal: nada é gravado');
    }

    public static function falhasDeBanco(): array
    {
        return ['GET_LOCK sem resposta' => ['base', 'falha'], 'GET_LOCK NULL' => ['base', 'nulo'], 'DATABASE() sem resposta' => ['falha', '1']];
    }

    #[DataProvider('falhasDeBanco')]
    public function testFalhaDoBancoNaTravaViraErroENaoOcupada(string $database, string $lock): void
    {
        $r = $this->rodar('trava', $database, $lock);
        self::assertFalse($r['rodou']);
        self::assertSame('erro', $r['resultado']['status']);
        self::assertFalse($r['resultado']['executada']);
        self::assertStringContainsString('Banco de dados indisponivel', $r['resultado']['log']);
        // REQ-442: o painel vê a falha; `ultimo_disparo` fica como estava e a tarefa continua devida.
        self::assertContains('UPDATE cron_tarefas', $r['consultas']);
        self::assertSame(['ultimo_status', 'ultimo_log', 'data_modificacao'], array_keys($r['campos']));
        self::assertSame(['erro', $r['resultado']['log']], [$r['campos']['ultimo_status'], $r['campos']['ultimo_log']]);
    }

    /** REQ-442: o ajuste de `wait_timeout` é proteção; o servidor que o recusa não impede a tarefa. */
    public function testServidorQueRecusaWaitTimeoutNaoImpedeATarefa(): void
    {
        $r = $this->rodar('trava', 'base', '1', 'ok', 'falha');
        self::assertTrue($r['rodou']);
        self::assertSame('sucesso', $r['resultado']['status']);
        self::assertTrue($r['resultado']['registrada']);
    }

    public function testFalhaNoUpdateDoResultadoEhSinalizada(): void
    {
        self::assertTrue($this->rodar('trava', 'base', '1', 'ok')['resultado']['registrada']);

        $r = $this->rodar('trava', 'base', '1', 'falha');
        self::assertTrue($r['rodou']);
        self::assertSame('sucesso', $r['resultado']['status'], 'o status da tarefa não muda');
        self::assertFalse($r['resultado']['registrada']);

        $engine = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/cron.php');
        self::assertStringContainsString("(\$resultado['registrada'] ?? true) === false", $engine);
        self::assertStringContainsString("(\$resultado['executada'] ?? true) === false", $engine);
    }

    public function testRegistrarDevolveOResultadoRealDoUpdate(): void
    {
        global $_BANCO;
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => banco_sqlite_conectar(':memory:')];
        $_BANCO['conexao']->exec('CREATE TABLE cron_tarefas (id TEXT, ultimo_disparo TEXT, ultima_duracao_ms INTEGER, ultimo_status TEXT, ultimo_log TEXT, data_modificacao TEXT)');
        self::assertTrue(cron_tarefa_registrar('t', 'sucesso', 1, 'ok'));

        $_BANCO['conexao']->exec('DROP TABLE cron_tarefas');
        $log = ini_set('error_log', (string)tempnam(sys_get_temp_dir(), 'c2f386'));
        try {
            self::assertFalse(cron_tarefa_registrar('t', 'sucesso', 1, 'ok'));
        } finally {
            @unlink((string)ini_get('error_log'));
            ini_set('error_log', (string)$log);
        }
    }

    public function testArquivoDeTravaInacessivelNaoEhOcupada(): void
    {
        $motivo = null;
        self::assertNull(@cron_trava_adquirir('t', 'arquivo', sys_get_temp_dir() . '/c2f-req386-ausente/x', $motivo));
        self::assertSame('arquivo', $motivo);
    }

    public function testPainelSeparaFalhaDeBancoDeOcupada(): void
    {
        $painel = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-cron/admin-cron.php');
        self::assertMatchesRegularExpression("/if\\(!\\\$execucao\\['ok'\\]\\)\\{[^}]*api-error-generic/", $painel);

        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-cron/includes/admin-cron-dispatch.php';
        $r = @admin_cron_executar_sincrono(['id' => 't', 'funcao_callback' => 'nao_roda'],
            ['driver' => 'arquivo', 'diretorio' => sys_get_temp_dir() . '/c2f-req386-ausente/x']);
        self::assertFalse($r['ok']);
        self::assertFalse($r['ocupada']);
    }
}

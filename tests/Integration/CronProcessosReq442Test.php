<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-442 / BATCH-452 (BL-021) — trava e agenda do cron com processos e bancos reais.
 *
 * `sqlite` usa a trava em arquivo e roda sempre. `mysql` usa GET_LOCK e só roda com CONN2FLOW_RUN_DB_TESTS=1 e
 * CONN2FLOW_DB_{HOST,DATABASE,USERNAME,PASSWORD}: só banco com nome terminado em `_test` e sem a tabela `cron_tarefas`,
 * que o teste cria e apaga.
 *
 * Os testes que mexem no servidor inteiro (`wait_timeout` global, usuário com limite de conexões) exigem também
 * CONN2FLOW_DB_SERVIDOR_DESCARTAVEL=1. Só use num servidor que nenhum outro banco ou suíte esteja usando: se o
 * PHPUnit morrer no meio, a mudança fica.
 */
final class CronProcessosReq442Test extends TestCase
{
    private string $pasta;
    private array $banco;
    private PDO $pdo;
    private bool $tabelaCriada = false;
    private ?int $waitTimeoutAntes = null;
    private string $usuarioLimitado = '';
    /** @var list<array{0: resource, 1: array}> */
    private array $processos = [];
    private string $erros = '';

    protected function setUp(): void
    {
        $this->pasta = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req442-' . bin2hex(random_bytes(5));
        mkdir($this->pasta, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->processos as [$processo, $canos]) {
            foreach ($canos as $cano) if (is_resource($cano)) fclose($cano);
            if (is_resource($processo)) {
                proc_terminate($processo, 9);
                proc_close($processo);
            }
        }
        if ($this->waitTimeoutAntes !== null) $this->pdo->exec('SET GLOBAL wait_timeout = ' . $this->waitTimeoutAntes);
        if ($this->usuarioLimitado !== '') $this->pdo->exec("DROP USER IF EXISTS '{$this->usuarioLimitado}'@'%'");
        // Só o que este teste criou.
        if ($this->tabelaCriada) $this->pdo->exec('DROP TABLE IF EXISTS cron_tarefas');
        unset($this->pdo);
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->pasta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($itens as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        @rmdir($this->pasta);
    }

    public static function bancos(): array
    {
        return ['trava em arquivo (SQLite)' => ['sqlite'], 'GET_LOCK (MySQL ou MariaDB)' => ['mysql']];
    }

    #[DataProvider('bancos')]
    public function testOitoProcessosSimultaneosExecutamUmaVez(string $tipo): void
    {
        $this->preparar($tipo, 'diario', '0 3 * * *', null);
        for ($i = 0; $i < 8; $i++) $this->iniciar(time(), 400);
        $this->largar(8);

        $saidas = array_map(fn($p) => $this->esperar($p), $this->processos);
        self::assertCount(1, array_filter($saidas, 'is_array'), 'um só processo executa: ' . json_encode($saidas));
        self::assertCount(2, $this->execucoes(), 'um inicio e um fim');
        self::assertSame('sucesso', $this->linha()['ultimo_status']);
    }

    /** Sem agenda própria, a minutária roda a cada tick: aqui só a trava impede a sobreposição. */
    #[DataProvider('bancos')]
    public function testExecucaoLongaNaoESobreposta(string $tipo): void
    {
        $this->preparar($tipo, 'minutario', '*/10 * * * *', null);
        $longa = $this->iniciar(time(), 1500);
        $this->largar(1);
        $this->aguardar(fn() => count($this->execucoes()) === 1, 'a primeira execução começou');

        self::assertNull($this->esperar($this->iniciar(time(), 10)), 'trava ocupada');
        self::assertCount(1, $this->execucoes());

        self::assertSame('sucesso', $this->esperar($longa)['status']);
        self::assertSame('sucesso', $this->esperar($this->iniciar(time(), 10))['status'], 'liberada, volta a rodar');
    }

    #[DataProvider('bancos')]
    public function testTravaDeProcessoMortoERetomada(string $tipo): void
    {
        $this->preparar($tipo, 'minutario', '*/10 * * * *', null);
        $morto = $this->iniciar(time(), 60000);
        $this->largar(1);
        $this->aguardar(fn() => count($this->execucoes()) === 1, 'a execução começou');
        proc_terminate($morto[0], 9);
        $this->aguardar(fn() => !proc_get_status($morto[0])['running'], 'o processo morreu');

        // O servidor pode levar alguns instantes para perceber a conexão morta.
        $retomada = null;
        for ($i = 0; $i < 20 && $retomada === null; $i++) {
            $retomada = $this->esperar($this->iniciar(time(), 10));
            if ($retomada === null) usleep(250000);
        }
        self::assertSame('sucesso', $retomada['status'] ?? null, 'a trava órfã não bloqueia a tarefa');
    }

    /**
     * Dois ticks avaliam a mesma tarefa. O atrasado começou antes (`agora` menor) e chega depois: o disparo do outro
     * é posterior ao seu relógio e não pode ser lido como "data no futuro, ignorar".
     */
    #[DataProvider('bancos')]
    public function testTickAtrasadoNaoRepeteOQueOutroTickExecutou(string $tipo): void
    {
        $inicioDoTick = time() - 60;
        $this->preparar($tipo, 'horario', date('i', $inicioDoTick) + 0 . ' * * * *', date('Y-m-d H:i:s', $inicioDoTick - 3600));

        $atrasado = $this->iniciar($inicioDoTick, 10);
        $this->aguardar(fn() => count(glob($this->pasta . '/pronto-*')) === 1, 'o tick atrasado leu a tarefa');
        // O outro tick executa e grava enquanto o atrasado cuida de outras tarefas.
        $this->pdo->exec("UPDATE cron_tarefas SET ultimo_disparo='" . date('Y-m-d H:i:s', time() - 5) . "', ultimo_status='sucesso'");
        $this->largar(1);

        self::assertFalse($this->esperar($atrasado), 'a ocorrência já foi atendida');
        self::assertSame([], $this->execucoes());
    }

    /** O atraso sozinho não faz a ocorrência ser perdida: sem outro disparo, a tarefa roda. */
    #[DataProvider('bancos')]
    public function testTickAtrasadoSemOutroDisparoExecuta(string $tipo): void
    {
        $inicioDoTick = time() - 1800;
        $this->preparar($tipo, 'minutario', date('i', $inicioDoTick) + 0 . ' * * * *', null);
        $atrasado = $this->iniciar($inicioDoTick, 10);
        $this->largar(1);
        self::assertSame('sucesso', $this->esperar($atrasado)['status'] ?? null);
    }

    /** A trava não depende da conexão que a tarefa usa: fechá-la e reabri-la não pode soltar a trava. */
    #[DataProvider('bancos')]
    public function testTarefaQueReabreAConexaoNaoESobreposta(string $tipo): void
    {
        $this->preparar($tipo, 'minutario', '*/10 * * * *', null);
        $longa = $this->iniciar(time(), 1500, 'reabrir');
        $this->largar(1);
        $this->aguardar(fn() => is_file($this->pasta . '/dentro'), 'a conexão foi reaberta');

        self::assertNull($this->esperar($this->iniciar(time(), 10)), 'trava ocupada');
        self::assertCount(1, $this->execucoes(), 'só a primeira começou');

        $r = $this->esperar($longa);
        self::assertSame('sucesso', $r['status']);
        self::assertTrue($r['registrada']);
        self::assertArrayNotHasKey('trava_perdida', $r);
        self::assertSame('sucesso', $this->esperar($this->iniciar(time(), 10))['status'], 'liberada, volta a rodar');
    }

    /** Conexão da trava parada por mais tempo que o limite do servidor (2 s aqui; 10 s em alguns painéis). */
    public function testTravaSobreviveAoWaitTimeoutDoServidor(): void
    {
        $this->exigirServidorDescartavel();
        $this->preparar('mysql', 'minutario', '*/10 * * * *', null);
        $antes = (int)$this->pdo->query('SELECT @@GLOBAL.wait_timeout')->fetchColumn();
        try {
            $this->pdo->exec('SET GLOBAL wait_timeout = 2');
        } catch (PDOException) {
            self::markTestSkipped('O usuário de teste não pode mudar wait_timeout.');
        }
        $this->waitTimeoutAntes = $antes;

        $longa = $this->iniciar(time(), 5000, 'reabrir');
        $this->largar(1);
        $this->aguardar(fn() => is_file($this->pasta . '/dentro'), 'a tarefa começou');
        sleep(4);
        self::assertNull($this->esperar($this->iniciar(time(), 10)), 'trava ainda ocupada depois do limite');
        self::assertArrayNotHasKey('trava_perdida', $this->esperar($longa));
    }

    public function testTravaPerdidaApareceNoResultadoENoLog(): void
    {
        $this->preparar('mysql', 'minutario', '*/10 * * * *', null);
        $processo = $this->iniciar(time(), 200, 'derrubar');
        $this->largar(1);
        $r = $this->esperar($processo);
        self::assertTrue($r['trava_perdida'] ?? false);
        self::assertSame('aviso', $r['status']);
        self::assertSame('aviso', $this->linha()['ultimo_status']);
        self::assertStringContainsString('A trava da tarefa caiu', $this->linha()['ultimo_log']);
    }

    public function testSemConexaoParaATravaNaoExecuta(): void
    {
        $this->preparar('mysql', 'minutario', '*/10 * * * *', null);
        $processo = $this->iniciar(time(), 10, 'sem-conexao');
        $this->largar(1);
        $r = $this->esperar($processo);
        self::assertSame(['erro', false], [$r['status'], $r['executada']]);
        self::assertSame([], $this->execucoes());
        self::assertNull($this->linha()['ultimo_disparo']);
        self::assertStringContainsString('conexao da trava indisponivel', $this->erros);
        self::assertStringNotContainsString('senha-errada', $this->erros . json_encode($r));
    }

    /** Falha ao reler o último disparo não é "nunca executada". */
    #[DataProvider('bancos')]
    public function testConsultaComErroSobATravaNaoExecuta(string $tipo): void
    {
        $this->preparar($tipo, 'diario', '0 3 * * *', null);
        $processo = $this->iniciar(time(), 10);
        $this->aguardar(fn() => count(glob($this->pasta . '/pronto-*')) === 1, 'a tarefa foi lida');
        $this->pdo->exec('DROP TABLE cron_tarefas');
        $this->largar(1);
        $r = $this->esperar($processo);
        self::assertSame(['erro', false], [$r['status'], $r['executada']]);
        self::assertStringContainsString('ultimo disparo', $r['log']);
        self::assertSame([], $this->execucoes());
    }

    #[DataProvider('bancos')]
    public function testUltimoDisparoNaoAndaParaTras(string $tipo): void
    {
        $this->preparar($tipo, 'minutario', '*/10 * * * *', null);
        foreach (['mais novo é mantido' => [1, true], 'futuro é corrigido' => [86400, false]] as $caso => [$adiante, $mantem]) {
            @unlink($this->pasta . '/dentro');
            $processo = $this->iniciar(time(), 2500);
            $this->largar(1);
            $this->aguardar(fn() => is_file($this->pasta . '/dentro'), 'a tarefa começou');
            $gravado = date('Y-m-d H:i:s', time() + $adiante);
            $this->pdo->exec("UPDATE cron_tarefas SET ultimo_disparo='$gravado'");
            $r = $this->esperar($processo);
            self::assertTrue($r['registrada']);
            self::assertSame($mantem ? $gravado : date('Y-m-d H:i:s', $r['inicio']), $this->linha()['ultimo_disparo'], $caso);
        }
    }

    // ===== Engine real (gestor/cron.php) com usuário de banco limitado =====

    /** Uma só conexão: a comum ocupa a vaga e a da trava é recusada. O painel precisa mostrar a causa. */
    public function testEngineSemVagaParaATravaGravaOErro(): void
    {
        $this->prepararLimitado(1);
        [$codigo, $saida] = $this->engine();
        self::assertSame(0, $codigo, $saida);
        self::assertSame([], $this->execucoes());
        foreach (['req442', 'req442-b'] as $id) {
            $linha = $this->linha($id);
            self::assertSame('erro', $linha['ultimo_status']);
            self::assertStringContainsString('1226', $linha['ultimo_log']);
            self::assertStringNotContainsString($this->banco['senha'], $linha['ultimo_log'] . $saida);
            self::assertSame('2026-01-01 00:00:00', $linha['ultimo_disparo'], 'continua devida');
        }
    }

    /** A tarefa solta a conexão comum e outra sessão toma a vaga: a gravação falha, mas o tick continua. */
    public function testEngineContinuaQuandoAGravacaoPerdeAVaga(): void
    {
        $this->prepararLimitado(2);
        [$codigo, $saida] = $this->engine('perder-vaga');
        self::assertSame(0, $codigo, $saida);
        self::assertStringContainsString('ERRO: resultado de req442 nao foi gravado', $saida);
        self::assertStringContainsString('req442-b [sucesso]', $saida, 'a tarefa seguinte roda');
        self::assertStringContainsString('Concluido', $saida);
        self::assertSame('sucesso', $this->linha('req442-b')['ultimo_status']);
        self::assertSame('2026-01-01 00:00:00', $this->linha()['ultimo_disparo']);
    }

    // ===== Apoio =====

    private function exigirServidorDescartavel(): void
    {
        if (getenv('CONN2FLOW_DB_SERVIDOR_DESCARTAVEL') !== '1') self::markTestSkipped('Altera o servidor inteiro: defina CONN2FLOW_DB_SERVIDOR_DESCARTAVEL=1 só num servidor descartável.');
    }

    /** Duas tarefas devidas e um usuário com no máximo $limite conexões simultâneas. */
    private function prepararLimitado(int $limite): void
    {
        $this->exigirServidorDescartavel();
        $this->preparar('mysql', 'minutario', '*/10 * * * *', '2026-01-01 00:00:00');
        $this->pdo->exec("INSERT INTO cron_tarefas (id, nome, modulo, frequencia, expressao_cron, funcao_callback, parametros, ativo, origem, status, ultimo_disparo)
            SELECT 'req442-b', 'Segunda', '', frequencia, expressao_cron, 'req442_segunda', '', 1, origem, status, ultimo_disparo FROM cron_tarefas");
        $usuario = 'c2f442_' . bin2hex(random_bytes(4));
        $senha = 'S' . bin2hex(random_bytes(8));
        $this->pdo->exec("CREATE USER '$usuario'@'%' IDENTIFIED BY '$senha' WITH MAX_USER_CONNECTIONS $limite");
        $this->usuarioLimitado = $usuario;
        $this->pdo->exec("GRANT ALL PRIVILEGES ON `{$this->banco['nome']}`.* TO '$usuario'@'%'");
        $this->banco = ['usuario' => $usuario, 'senha' => $senha] + $this->banco;
    }

    /** Roda o gestor/cron.php do repositório numa pasta própria, com config.php mínimo. @return array{int, string} */
    private function engine(string $modo = ''): array
    {
        mkdir($this->pasta . '/logs');
        copy(CONN2FLOW_GESTOR_ROOT . '/cron.php', $this->pasta . '/cron.php');
        copy(dirname(__DIR__) . '/Fixtures/cron-req442-config.php', $this->pasta . '/config.php');
        $canos = [];
        $processo = proc_open([PHP_BINARY, $this->pasta . '/cron.php', 'frequencia=minutario', 'server=req442.invalid', 'debug'], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $canos, null,
            ['C2F_REQ442_BANCO' => json_encode($this->banco), 'C2F_REQ442_GESTOR' => CONN2FLOW_GESTOR_ROOT, 'C2F_REQ442_MODO' => $modo] + getenv());
        self::assertIsResource($processo);
        $saida = (string)stream_get_contents($canos[1]);
        fclose($canos[1]);
        return [proc_close($processo), $saida];
    }

    private function preparar(string $tipo, string $frequencia, string $expressao, ?string $ultimo): void
    {
        if ($tipo === 'mysql') {
            if (getenv('CONN2FLOW_RUN_DB_TESTS') !== '1') self::markTestSkipped('Defina CONN2FLOW_RUN_DB_TESTS=1 com um MySQL ou MariaDB de teste.');
            if (!extension_loaded('mysqli') || !extension_loaded('pdo_mysql')) self::markTestSkipped('mysqli e pdo_mysql necessários');
            $ler = static fn(string $n): string => (string)getenv('CONN2FLOW_DB_' . $n);
            // Sem CONN2FLOW_DB_*, o bootstrap e o phpunit.xml apontam para ':memory:'.
            if (in_array($ler('DATABASE'), ['', ':memory:'], true)) self::markTestSkipped('Aponte CONN2FLOW_DB_* para um MySQL ou MariaDB de teste.');
            self::assertStringEndsWith('_test', $ler('DATABASE'), 'só banco descartável');
            $porta = (int)($ler('PORT') ?: 3306);
            $this->banco = ['tipo' => 'mysqli', 'host' => $ler('HOST'), 'nome' => $ler('DATABASE'), 'usuario' => $ler('USERNAME'), 'senha' => $ler('PASSWORD'), 'porta' => $porta];
            $this->pdo = new PDO("mysql:host={$ler('HOST')};port=$porta;dbname={$ler('DATABASE')};charset=utf8mb4", $ler('USERNAME'), $ler('PASSWORD'));
            if ($this->pdo->query("SHOW TABLES LIKE 'cron_tarefas'")->fetchColumn() !== false) self::markTestSkipped('O banco já tem cron_tarefas; use um banco vazio.');
        } else {
            if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
            $this->banco = ['tipo' => 'sqlite', 'arquivo' => $this->pasta . '/banco.sqlite'];
            $this->pdo = new PDO('sqlite:' . $this->banco['arquivo']);
            // Como um banco já em uso: vários processos convertendo o arquivo novo para WAL ao mesmo tempo dão "database is locked".
            $this->pdo->exec('PRAGMA journal_mode = WAL');
        }
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("CREATE TABLE cron_tarefas (id VARCHAR(100) PRIMARY KEY, nome VARCHAR(100), modulo VARCHAR(100), frequencia VARCHAR(20), expressao_cron VARCHAR(100), funcao_callback VARCHAR(100), parametros TEXT, ativo INTEGER, origem VARCHAR(20), status CHAR(1), ultimo_disparo DATETIME NULL, ultima_duracao_ms INTEGER NULL, ultimo_status VARCHAR(20) NULL, ultimo_log TEXT NULL, data_modificacao DATETIME NULL)");
        $this->tabelaCriada = true;
        $this->pdo->prepare("INSERT INTO cron_tarefas (id, nome, modulo, frequencia, expressao_cron, funcao_callback, parametros, ativo, origem, status, ultimo_disparo) VALUES ('req442', 'Prova', '', ?, ?, 'req442_callback', '', 1, 'manual', 'A', ?)")
            ->execute([$frequencia, $expressao, $ultimo]);
    }

    /** @return array{0: resource, 1: array} */
    private function iniciar(int $agora, int $duracaoMs, string $modo = ''): array
    {
        $canos = [];
        $processo = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/cron-req442-processo.php', $this->pasta, (string)$agora, (string)$duracaoMs, $modo],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos, null, ['C2F_REQ442_BANCO' => json_encode($this->banco)] + getenv());
        self::assertIsResource($processo);
        return $this->processos[] = [$processo, $canos];
    }

    /** Solta todos juntos depois que cada processo já leu a tarefa. */
    private function largar(int $quantos): void
    {
        $this->aguardar(fn() => count(glob($this->pasta . '/pronto-*')) >= $quantos, "$quantos processo(s) prontos");
        touch($this->pasta . '/largada');
    }

    private function aguardar(callable $condicao, string $oQue): void
    {
        for ($i = 0; $i < 1500; $i++) {
            clearstatcache();
            if ($condicao()) return;
            usleep(20000);
        }
        self::fail('Tempo esgotado: ' . $oQue);
    }

    private function esperar(array $processo): mixed
    {
        $saida = stream_get_contents($processo[1][1]);
        $erro = stream_get_contents($processo[1][2]);
        $dados = json_decode((string)$saida, true);
        self::assertIsArray($dados, 'saída inesperada: ' . $saida . $erro);
        $this->erros .= $erro;
        return $dados['resultado'];
    }

    /** @return list<string> */
    private function execucoes(): array
    {
        $arquivo = $this->pasta . '/execucoes.log';
        return is_file($arquivo) ? (file($arquivo, FILE_IGNORE_NEW_LINES) ?: []) : [];
    }

    private function linha(string $id = 'req442'): array
    {
        return $this->pdo->query("SELECT * FROM cron_tarefas WHERE id='$id'")->fetch(PDO::FETCH_ASSOC);
    }
}

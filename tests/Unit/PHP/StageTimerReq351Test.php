<?php

declare(strict_types=1);

use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\StageTimer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_ROOT . '/cli/src/Contracts/OutputInterface.php';
require_once CONN2FLOW_ROOT . '/cli/src/Support/StageTimer.php';

/**
 * REQ-351 / BATCH-361 — os comandos de pipeline imprimem o tempo de cada etapa e o total.
 *
 * O formato é contrato de leitura (agentes e humano acompanham o comando pela saída), por isso é
 * fixado aqui: `[etapa 3/8] Nome ... 12,4 s` e `Tempo total (comando): 1 min 03 s`.
 */
final class StageTimerReq351Test extends TestCase
{
    /** @return iterable<string, array{float, string}> */
    public static function duracoes(): iterable
    {
        yield 'zero' => [0.0, '0,0 s'];
        yield 'fração' => [0.04, '0,0 s'];
        yield 'décimos' => [12.44, '12,4 s'];
        yield 'arredonda décimo' => [12.46, '12,5 s'];
        yield 'quase um minuto' => [59.94, '59,9 s'];
        yield 'arredonda para um minuto' => [59.96, '1 min 00 s'];
        yield 'um minuto e três' => [63.2, '1 min 03 s'];
        yield 'minutos' => [754.0, '12 min 34 s'];
        yield 'horas' => [3723.0, '1 h 02 min 03 s'];
        yield 'negativo vira zero' => [-1.0, '0,0 s'];
    }

    #[DataProvider('duracoes')]
    public function testFormatoDaDuracao(float $segundos, string $esperado): void
    {
        self::assertSame($esperado, StageTimer::formatDuration($segundos));
    }

    public function testFormatoDasLinhas(): void
    {
        self::assertSame('[etapa 3/8] Sincronizando Arquivos ... 12,4 s', StageTimer::formatStageLine(3, 8, 'Sincronizando Arquivos', 12.4));
        self::assertSame('[etapa 2] Sem total ... 0,5 s', StageTimer::formatStageLine(2, 0, 'Sem total', 0.5));
        self::assertSame('[extra] Trava de deploy ... 1,0 s', StageTimer::formatStageLine(0, 8, 'Trava de deploy', 1.0));
        self::assertSame('Tempo total (manager:update-all): 1 min 03 s', StageTimer::formatTotalLine('manager:update-all', 63.0));
    }

    public function testEtapasETotalSomam(): void
    {
        // Relógio falso cumulativo: criação em 0,0; 0,5 s de preparo antes da 1ª etapa; etapas de
        // 2,0 + 12,4 + 1,1 s. Uma leitura por transição.
        $output = self::saida();
        $timer = new StageTimer($output, 'manager:update-all', 3, self::relogio([0.0, 0.5, 2.0, 12.4, 1.1]));
        $timer->stage('Minificando');      // abre em 0,5
        $timer->stage('Recursos');         // fecha a 1ª em 2,5
        $timer->stage('Arquivos');         // fecha a 2ª em 14,9
        $total = $timer->finish();         // fecha a 3ª em 16,0 e imprime o total

        $etapas = $timer->stages();
        self::assertCount(3, $etapas);
        self::assertSame([1, 2, 3], array_column($etapas, 'index'));
        $soma = array_sum(array_column($etapas, 'seconds'));
        self::assertEqualsWithDelta(15.5, $soma, 1e-9);
        self::assertEqualsWithDelta(16.0, $total, 1e-9, 'o total inclui o tempo antes da 1ª etapa');
        self::assertGreaterThanOrEqual($soma, $total);

        self::assertSame([
            '[etapa 1/3] Minificando ... 2,0 s',
            '[etapa 2/3] Recursos ... 12,4 s',
            '[etapa 3/3] Arquivos ... 1,1 s',
            'Tempo total (manager:update-all): 16,0 s',
        ], $output->linhas);
    }

    public function testFinishEIdempotenteEIndiceExplicito(): void
    {
        $output = self::saida();
        $timer = new StageTimer($output, 'project:update-all', 8, self::relogio([0.0, 1.0, 1.0, 1.0, 1.0]));
        $timer->stage('Trava de deploy', 0);
        $timer->stage('Publicando', 8);
        $timer->finish();
        $timer->finish();
        $timer->stage('depois do fim');

        self::assertSame([
            '[extra] Trava de deploy ... 1,0 s',
            '[etapa 8/8] Publicando ... 1,0 s',
            'Tempo total (project:update-all): 3,0 s',
        ], $output->linhas);
    }

    public function testRunPreservaOCodigoEImprimeOTotalMesmoComExcecao(): void
    {
        $output = self::saida();
        self::assertSame(7, StageTimer::run($output, 'db:test', 1, static function (StageTimer $t): int {
            $t->stage('PHPUnit', 1);
            return 7;
        }));
        self::assertMatchesRegularExpression('/^\[etapa 1\/1\] PHPUnit \.\.\. \d+,\d s$/', $output->linhas[0]);
        self::assertMatchesRegularExpression('/^Tempo total \(db:test\): \d+,\d s$/', $output->linhas[1]);

        $output = self::saida();
        try {
            StageTimer::run($output, 'css:rebuild', 2, static function (): int {
                throw new RuntimeException('falhou');
            });
            self::fail('a exceção deveria passar');
        } catch (RuntimeException) {
        }
        self::assertCount(1, $output->linhas);
        self::assertStringStartsWith('Tempo total (css:rebuild): ', $output->linhas[0]);
    }

    public function testComandoAninhadoRecua(): void
    {
        $output = self::saida();
        StageTimer::run($output, 'manager:update-all', 6, static function (StageTimer $t) use ($output): int {
            $t->stage('Recursos', 2);
            StageTimer::run($output, 'resources:sync', 2, static function (StageTimer $interno): int {
                $interno->stage('Compilando', 1);
                return 0;
            });
            return 0;
        });

        self::assertStringStartsWith('  [etapa 1/2] Compilando ... ', $output->linhas[0]);
        self::assertStringStartsWith('  Tempo total (resources:sync): ', $output->linhas[1]);
        self::assertStringStartsWith('[etapa 2/6] Recursos ... ', $output->linhas[2]);
        self::assertStringStartsWith('Tempo total (manager:update-all): ', $output->linhas[3]);
    }

    /** Os seis comandos de pipeline usam o cronômetro. */
    public function testComandosDePipelineInstrumentados(): void
    {
        foreach ([
            'ManagerUpdateAllCommand', 'ProjectDeployCommand', 'ProjectUpdateAllCommand',
            'ResourcesSyncCommand', 'CssRebuildCommand', 'DbTestCommand',
        ] as $classe) {
            $fonte = (string)file_get_contents(CONN2FLOW_ROOT . "/cli/src/Commands/{$classe}.php");
            self::assertStringContainsString('StageTimer::run(', $fonte, $classe);
        }
    }

    /**
     * Relógio cumulativo: a 1ª leitura devolve o 1º valor; cada leitura seguinte soma o próximo passo.
     *
     * @param list<float> $passos
     * @return callable(): float
     */
    private static function relogio(array $passos): callable
    {
        $agora = 0.0;
        $i = 0;
        return static function () use (&$agora, &$i, $passos): float {
            $agora += $passos[$i] ?? 0.0;
            $i++;
            return $agora;
        };
    }

    private static function saida(): OutputInterface
    {
        return new class implements OutputInterface {
            /** @var list<string> */
            public array $linhas = [];
            public function write(string $message): void { $this->linhas[] = $message; }
            public function writeln(string $message = ''): void { $this->linhas[] = $message; }
            public function success(string $message): void {}
            public function info(string $message): void {}
            public function warning(string $message): void {}
            public function error(string $message): void {}
            public function title(string $title): void {}
            public function section(string $section): void {}
            public function table(array $headers, array $rows): void {}
        };
    }
}

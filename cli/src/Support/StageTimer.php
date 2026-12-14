<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use Conn2Flow\Cli\Contracts\OutputInterface;

/**
 * REQ-351 — cronômetro de etapas dos comandos de pipeline.
 *
 * Só observa: abre uma etapa com `stage()`, fecha a anterior imprimindo o tempo dela e, em
 * `finish()`, imprime o tempo total. Não muda código de saída nem ordem das etapas. Comandos que
 * chamam outros comandos instrumentados (o `manager:update-all` chama `resources:sync` e
 * `css:rebuild`) têm as linhas internas recuadas, para não confundir a numeração.
 *
 * Formato estável (testado em StageTimerReq351Test):
 *   [extra] Checagem de migrações e trava de deploy ... 0,8 s
 *   [etapa 3/8] Sincronizando Arquivos ... 12,4 s
 *   Tempo total (project:update-all): 1 min 03 s
 */
final class StageTimer
{
    /** Quantos cronômetros estão abertos agora (comando dentro de comando). */
    private static int $depth = 0;

    /** @var callable(): float */
    private $clock;
    private float $startedAt;
    private ?string $current = null;
    private int $currentIndex = 0;
    private float $currentStartedAt = 0.0;
    private int $count = 0;
    private int $level;
    private bool $finished = false;
    private ?float $total = null;

    /** @var list<array{index: int, name: string, seconds: float}> */
    private array $stages = [];

    /**
     * @param int $totalStages Número de etapas anunciado (0 = sem denominador).
     * @param (callable(): float)|null $clock Relógio em segundos; o padrão é monotônico (hrtime).
     */
    public function __construct(
        private readonly OutputInterface $output,
        private readonly string $command,
        private readonly int $totalStages = 0,
        ?callable $clock = null
    ) {
        $this->clock = $clock ?? static fn (): float => hrtime(true) / 1e9;
        $this->startedAt = ($this->clock)();
        $this->level = self::$depth++;
    }

    /** Fecha a etapa aberta (se houver) e abre a próxima. `$index` explícito para numeração com saltos. */
    public function stage(string $name, ?int $index = null): void
    {
        if ($this->finished) {
            return;
        }
        // Uma leitura só: o fim de uma etapa é o início da seguinte, sem lacuna entre elas.
        $now = ($this->clock)();
        $this->endStage($now);
        $this->count++;
        $this->current = $name;
        $this->currentIndex = $index ?? $this->count;
        $this->currentStartedAt = $now;
    }

    /** Fecha a etapa aberta e imprime o tempo dela. Sem etapa aberta, nada acontece. */
    public function endStage(?float $now = null): void
    {
        if ($this->current === null) {
            return;
        }
        $seconds = max(0.0, ($now ?? ($this->clock)()) - $this->currentStartedAt);
        $this->stages[] = ['index' => $this->currentIndex, 'name' => $this->current, 'seconds' => $seconds];
        $this->output->writeln($this->indent()
            . self::formatStageLine($this->currentIndex, $this->totalStages, $this->current, $seconds));
        $this->current = null;
    }

    /** Fecha a última etapa e imprime o total. Idempotente: chamar duas vezes imprime uma vez. */
    public function finish(): float
    {
        if ($this->finished) {
            return (float)$this->total;
        }
        $now = ($this->clock)();
        $this->endStage($now);
        $this->total = max(0.0, $now - $this->startedAt);
        $this->finished = true;
        self::$depth = max(0, self::$depth - 1);
        $this->output->writeln($this->indent() . self::formatTotalLine($this->command, $this->total));

        return $this->total;
    }

    /** @return list<array{index: int, name: string, seconds: float}> */
    public function stages(): array
    {
        return $this->stages;
    }

    /**
     * Executa `$body` cronometrando o comando inteiro: o total sai também em retorno antecipado e
     * em exceção. O código de saída é o do corpo, sem alteração.
     *
     * @param callable(self): int $body
     */
    public static function run(OutputInterface $output, string $command, int $totalStages, callable $body): int
    {
        $timer = new self($output, $command, $totalStages);
        try {
            return $body($timer);
        } finally {
            $timer->finish();
        }
    }

    /** `12,4 s` abaixo de um minuto; `1 min 03 s`; `1 h 02 min 03 s`. Vírgula decimal (pt-BR). */
    public static function formatDuration(float $seconds): string
    {
        $seconds = max(0.0, $seconds);
        if (round($seconds, 1) < 60.0) {
            return number_format($seconds, 1, ',', '') . ' s';
        }
        $whole = (int)round($seconds);
        $hours = intdiv($whole, 3600);
        $minutes = intdiv($whole % 3600, 60);
        $rest = $whole % 60;
        if ($hours > 0) {
            return sprintf('%d h %02d min %02d s', $hours, $minutes, $rest);
        }

        return sprintf('%d min %02d s', $minutes, $rest);
    }

    public static function formatStageLine(int $index, int $total, string $name, float $seconds): string
    {
        // Índice 0 marca trabalho fora da numeração: trava de deploy, checagem de migrações, conferência final.
        if ($index === 0) {
            return "[extra] {$name} ... " . self::formatDuration($seconds);
        }
        $position = $total > 0 ? "{$index}/{$total}" : (string)$index;

        return "[etapa {$position}] {$name} ... " . self::formatDuration($seconds);
    }

    public static function formatTotalLine(string $command, float $seconds): string
    {
        return "Tempo total ({$command}): " . self::formatDuration($seconds);
    }

    private function indent(): string
    {
        return str_repeat('  ', $this->level);
    }
}

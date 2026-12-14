<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProcessStreams;
use Conn2Flow\Cli\Support\StageTimer;

final class DbTestCommand implements CommandInterface
{
    private string $rootPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    public function getName(): string
    {
        return 'db:test';
    }

    public function getDescription(): string
    {
        return 'Run PHPUnit automated database tests against SQLite/MySQL test harness.';
    }

    public function getAliases(): array
    {
        return ['test:db', 'test:unit', 'test:run'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f db:test [--filter=TestName]\n\nRuns PHPUnit tests configured in phpunit.xml.";
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        // REQ-351: tempo da suíte e total; só observa, não muda o código de saída.
        return StageTimer::run($output, $this->getName(), 1, fn (StageTimer $timer): int => $this->runTests($input, $output, $timer));
    }

    private function runTests(InputInterface $input, OutputInterface $output, StageTimer $timer): int
    {
        $output->title('Conn2Flow — Automated Database Unit Tests');
        $timer->stage('PHPUnit', 1);
        $phpunitBin = $this->rootPath . '/vendor/bin/phpunit';

        if (DIRECTORY_SEPARATOR === '\\' && file_exists($phpunitBin . '.bat')) {
            $phpunitBin .= '.bat';
        }

        if (!file_exists($phpunitBin) && !file_exists($this->rootPath . '/vendor/bin/phpunit')) {
            $output->warning('PHPUnit binary not found in vendor/bin. Falling back to global phpunit.');
            $phpunitBin = 'phpunit';
        }

        $filter = $input->getOption('filter');
        $cmd = escapeshellcmd($phpunitBin) . ' -c ' . escapeshellarg($this->rootPath . '/phpunit.xml');
        if ($filter) {
            $cmd .= ' --filter ' . escapeshellarg((string)$filter);
        }

        $output->info("Executing: {$cmd}");

        // REQ-355 (diagnóstico REQ-351, correção 1): deprecations/warnings do PHPUnit sem travar o pai.
        // Windows: stderr em arquivo temporário e stdout bloqueante (pipes não aceitam modo não bloqueante).
        $escrever = static function (string $linha) use ($output): void {
            $output->write($linha);
        };
        $resultado = ProcessStreams::run($cmd, $this->rootPath, null, $escrever, $escrever);
        if (!$resultado['started']) {
            $output->error("Failed to run command: {$cmd}" . ' ' . $resultado['error']);
            return 1;
        }
        $code = $resultado['code'];
        if ($code !== 0 && trim($resultado['stderr']) !== '') {
            $output->error("PHPUnit exited with code {$code} (stderr shown above).");
        }

        return $code;
    }
}

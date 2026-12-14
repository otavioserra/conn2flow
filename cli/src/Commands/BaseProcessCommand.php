<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProcessStreams;

abstract class BaseProcessCommand implements CommandInterface
{
    protected string $rootPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    protected function runShell(string $cmd, OutputInterface $output, ?string $cwd = null): int
    {
        $workingDir = $cwd ?: $this->rootPath;

        // REQ-355 (diagnóstico REQ-351, correção 1): stdout e stderr lidos sem bloqueio e mostrados na
        // hora. Antes o stderr só era lido depois do stdout: com mais de ~64 KB de warnings o filho travava.
        // Windows: stderr em arquivo temporário e stdout bloqueante (pipes não aceitam modo não bloqueante).
        $escrever = static function (string $linha) use ($output): void {
            $output->write($linha);
        };
        $r = ProcessStreams::run($cmd, $workingDir, null, $escrever, $escrever);
        if (!$r['started']) {
            $output->error("Failed to spawn process: {$cmd}" . ' ' . $r['error']);
            return 1;
        }
        $code = $r['code'];
        if ($code !== 0 && trim($r['stderr']) !== '') {
            $output->error("Process exited with code {$code} (stderr shown above).");
        }

        return $code;
    }
}

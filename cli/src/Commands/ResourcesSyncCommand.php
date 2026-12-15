<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProcessStreams;
use Conn2Flow\Cli\Support\StageTimer;

final class ResourcesSyncCommand implements CommandInterface
{
    private string $rootPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    public function getName(): string
    {
        return 'resources:sync';
    }

    public function getDescription(): string
    {
        return 'Compile and synchronize all native Conn2Flow resources (pages, layouts, components, variables, AI modes/prompts) into Data.json.';
    }

    public function getAliases(): array
    {
        return ['resources', 'sync:resources'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f resources:sync [options]\n\n" .
               "Executes the full pipeline of resource compilation, scanning layouts, pages, components,\n" .
               "variables, AI modes, and forms, verifying checksums and updating gestor/db/data/*Data.json.\n\n" .
               "Options:\n" .
               "  --only=<target>  Compile only the selected data target.\n" .
               "  --skip-css       Skip Tailwind CSS compilation.\n" .
               "  --resource=<id>  Compile Tailwind for one resource.\n" .
               "  --no-origin-update  Leave resource source metadata unchanged.\n" .
               "  --no-assets         Leave asset version metadata unchanged.\n" .
               "  --force          Force rebuild of precompiled CSS and assets cache.\n" .
               "  --jobs=<N>       Parallel Tailwind compilations (or TAILWIND_JOBS; default 4).\n" .
               "  --tailwind-mode=<auto|worker|cli>  Persistent Node worker or Tailwind CLI (or TAILWIND_MODE; default auto).";
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        // REQ-351: tempo da compilação, da publicação e total; só observa, não muda o fluxo.
        return StageTimer::run($output, $this->getName(), 2, fn (StageTimer $timer): int => $this->sync($input, $output, $timer));
    }

    private function sync(InputInterface $input, OutputInterface $output, StageTimer $timer): int
    {
        $output->title('Conn2Flow — Resource Compilation & Synchronization');
        $timer->stage('Compilando recursos em Data.json', 1);
        $output->info('Scanning resources and compiling Data.json...');

        $scriptPath = $this->rootPath . '/gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php';

        if (!file_exists($scriptPath)) {
            $output->error("Resource synchronization script not found at: {$scriptPath}");
            return 1;
        }

        $cmd = [PHP_BINARY, $scriptPath];
        foreach ([
            'only' => 'only', 'skip-css' => 'skip-css', 'resource' => 'resource', 'force' => 'tailwind-force',
            'no-origin-update' => 'no-origin-update', 'no-assets' => 'no-assets',
            // REQ-359: concorrência e motor da compilação Tailwind por recurso.
            'jobs' => 'jobs', 'tailwind-mode' => 'tailwind-mode',
        ] as $inputOption => $scriptOption) {
            if (!$input->hasOption($inputOption)) {
                continue;
            }

            $value = $input->getOption($inputOption);
            $cmd[] = is_string($value) ? '--' . $scriptOption . '=' . $value : '--' . $scriptOption;
        }

        // REQ-355 (diagnóstico REQ-351, correção 1): warnings do compilador aparecem na hora e não travam.
        // Windows: stderr em arquivo temporário e stdout bloqueante (pipes não aceitam modo não bloqueante).
        $escrever = static function (string $linha) use ($output): void {
            $output->write($linha);
        };
        $resultado = ProcessStreams::run($cmd, $this->rootPath, null, $escrever, $escrever);
        if (!$resultado['started']) {
            $output->error('Failed to spawn resource compilation subprocess.' . ' ' . $resultado['error']);
            return 1;
        }
        $exitCode = $resultado['code'];

        if ($exitCode === 0) {
            $output->success('All native resources successfully synchronized into Data.json!');

            // req-028: os assets recém-compilados precisam chegar ao DocumentRoot público, senão
            // o servidor web continua entregando a versão anterior de `dist/` enquanto o banco já
            // aponta para a nova. A publicação é idempotente; sem PUBLIC_PATH ela apenas informa.
            $timer->stage('Publicando assets em dist/', 2);
            $publishCmd = new AssetsPublishCommand($this->rootPath);
            if ($publishCmd->execute(new Input(['--opcional']), $output) !== 0) {
                $output->warning(
                    'A publicação em dist/ não completou. Os recursos foram sincronizados e as URLs '
                    . 'continuam resolvendo pelo controlador arquivo-estatico.'
                );
            }

            return 0;
        }

        if (trim($resultado['stderr']) !== '') {
            $output->error("Errors encountered during resource synchronization (exit code {$exitCode}; stderr shown above).");
        } else {
            $output->error("Resource synchronization process exited with code {$exitCode}.");
        }

        return $exitCode;
    }
}

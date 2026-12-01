<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\CoreTransportResolver;
use Conn2Flow\Cli\Support\UsesCoreTransport;

final class DbUpdateCommand extends BaseProcessCommand
{
    use UsesCoreTransport;

    public function getName(): string
    {
        return 'db:update';
    }

    public function getDescription(): string
    {
        return 'Synchronize and update database schema and seeds for development/test environment.';
    }

    public function getAliases(): array
    {
        return ['db:sync', 'db:migrate'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f db:update [--target=ID] [--transport=auto|ssh|docker|api] [--confirmar-remoto]\n\n"
            . "Synchronizes the Core data schemas and seeds into the database of the target. Records keep the\n"
            . "Core as their owner, even when the target is a project. With devEnvironment.deploy_mode=\"local\"\n"
            . "and no target, PHP and the database of this machine are used.\n\n"
            . self::coreTransportHelp();
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->title('Conn2Flow — Database Update & Synchronization');
        $script = $this->rootPath . '/ai-workspace/en/scripts/dev-environment/updates-manager-database.sh';

        if (file_exists($script)) {
            $plan = $this->coreTransportPlan($input, $output);
            if ($plan === null) {
                return 1;
            }
            if ($plan['transport'] === 'api') {
                return $this->updateCoreThroughApi((string)$plan['target'], $input, $output, ['--only-db']);
            }

            $cmd = 'bash ' . escapeshellarg($script);
            if ($plan['transport'] !== 'none') {
                if ($plan['target'] !== CoreTransportResolver::CORE_TARGET || $plan['transport'] === 'ssh') {
                    $cmd .= ' --project ' . escapeshellarg((string)$plan['target']) . ' --core-resources';
                }

                return $this->withCoreTransport($plan['transport'], fn (): int => $this->runShell($cmd, $output));
            }
            // Sem transporte e sem alvo pedido, resta o modo local declarado em devEnvironment.
            if ($plan['explicit'] || $input->getOption('transport', 'auto') !== 'auto' || !$this->localModeDeclared()) {
                $this->reportNoCoreTransport($plan['reasons'], $output);
                return 1;
            }

            return $this->runShell($cmd, $output);
        }

        $output->info('Updating Data.json caches...');
        $syncCmd = new ResourcesSyncCommand($this->rootPath);
        return $syncCmd->execute($input, $output);
    }

    private function localModeDeclared(): bool
    {
        $file = $this->rootPath . '/dev-environment/data/environment.json';
        $json = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;

        return is_array($json) && strtolower((string)($json['devEnvironment']['deploy_mode'] ?? '')) === 'local';
    }
}

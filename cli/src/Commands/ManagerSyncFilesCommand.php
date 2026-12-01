<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\CoreTransportResolver;
use Conn2Flow\Cli\Support\UsesCoreTransport;

final class ManagerSyncFilesCommand extends BaseProcessCommand
{
    use UsesCoreTransport;

    public function getName(): string
    {
        return 'manager:sync-files';
    }

    public function getDescription(): string
    {
        return 'Synchronize manager source files to the test environment via checksum (SSH, Docker or API).';
    }

    public function getAliases(): array
    {
        return ['sync:files'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f manager:sync-files [--target=ID] [--transport=auto|ssh|docker|api] [--skip-resources]\n"
            . "                              [--skip-css] [--confirmar-remoto]\n\n"
            . "Runs ai-workspace/en/scripts/dev-environment/synchronize-manager.sh checksum\n\n"
            . "  --skip-resources     Do not compile the Core resources again (they were just compiled).\n"
            . self::coreTransportHelp();
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->title('Conn2Flow — Synchronize Files to Test Environment');
        $script = $this->rootPath . '/ai-workspace/en/scripts/dev-environment/synchronize-manager.sh';

        if (!file_exists($script)) {
            $output->error("Script not found at: {$script}");
            return 1;
        }

        $plan = $this->coreTransportPlan($input, $output);
        if ($plan === null) {
            return 1;
        }
        if ($plan['transport'] === 'none') {
            $this->reportNoCoreTransport($plan['reasons'], $output);
            return 1;
        }
        if ($plan['transport'] === 'api') {
            return $this->updateCoreThroughApi((string)$plan['target'], $input, $output, ['--only-files']);
        }

        $cmd = 'bash ' . escapeshellarg($script) . ' checksum';
        if ($plan['target'] !== CoreTransportResolver::CORE_TARGET || $plan['transport'] === 'ssh') {
            $cmd .= ' --project ' . escapeshellarg((string)$plan['target']);
        }
        foreach (['skip-resources', 'skip-css'] as $flag) {
            if ($input->hasOption($flag)) {
                $cmd .= ' --' . $flag;
            }
        }

        return $this->withCoreTransport($plan['transport'], fn (): int => $this->runShell($cmd, $output));
    }
}

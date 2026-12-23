<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProjectDestinationGuard;

final class ProjectSyncDbCommand extends BaseProcessCommand
{
    public function getName(): string
    {
        return 'project:sync-db';
    }

    public function getDescription(): string
    {
        return 'Synchronize and update database for a specific project.';
    }

    public function getAliases(): array
    {
        return ['sync:project-db'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f project:sync-db <projectID> [--core-resources] [--confirmar-remoto]\n\nRuns updates-manager-database.sh --project <projectID>. --core-resources keeps core ownership when synchronizing core seeds into the project target.\n"
            . "  --confirmar-remoto  Required for a deploy_mode=ssh project that is not local=true (JSON boolean) in\n"
            . "                      environment.json; without it the command exits with 1 before running anything (req-434).";
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $project = $input->getOption('project') ?? $input->getArgument(0);
        if (!$project) {
            $output->error("Project ID is required. Example: c2f project:sync-db lumix");
            return 1;
        }

        // REQ-434: recusa antes do script, que já abre SSH e grava no banco.
        if (ProjectDestinationGuard::authorize($this->rootPath, (string)$project, $input, $output) === null) {
            return 1;
        }

        $output->title("Conn2Flow — Update Database for Project [{$project}]");
        $script = $this->rootPath . '/ai-workspace/en/scripts/dev-environment/updates-manager-database.sh';

        if (!file_exists($script)) {
            $output->error("Script not found at: {$script}");
            return 1;
        }

        $ownerFlag = $input->hasOption('core-resources') ? ' --core-resources' : '';
        return $this->runShell("bash " . escapeshellarg($script) . " --project " . escapeshellarg($project) . $ownerFlag, $output);
    }
}

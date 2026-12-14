<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;

final class ProjectUpdateSystemCommand extends BaseProcessCommand
{
    public function getName(): string
    {
        return 'project:update-system';
    }

    public function getDescription(): string
    {
        return 'Update system dependencies, composer packages and migrations in project.';
    }

    public function getAliases(): array
    {
        return ['update:system'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f project:update-system [projectID]\n\n" .
            "Runs update-system.sh [--project projectID]. TLS is always verified (REQ-355 / BL-081): " .
            "for a local Lab, set devProjects.<id>.api_ca_file to the environment CA. --insecure was removed.";
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $project = $input->getOption('project') ?? $input->getArgument(0);
        $title = $project ? "Project [{$project}]" : "Current Project";
        $output->title("Conn2Flow — Update System for {$title}");

        $script = $this->rootPath . '/ai-workspace/en/scripts/projects/update-system.sh';

        if (!file_exists($script)) {
            $output->error("Update script not found at: {$script}");
            return 1;
        }

        // REQ-355 / BL-081: o modo sem verificação TLS (REQ-051) foi retirado; a flag falha com a orientação.
        if ($input->hasOption('insecure')) {
            $output->error('--insecure was removed: TLS is always verified. Set devProjects.<id>.api_ca_file '
                . 'in environment.json to the CA of this environment (e.g. ~/.conn2flow-lab-ca.crt).');
            return 1;
        }

        $projectArg = $project ? "--project " . escapeshellarg($project) : "";
        return $this->runShell("bash " . escapeshellarg($script) . " {$projectArg}", $output);
    }
}

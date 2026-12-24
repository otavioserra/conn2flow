<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProjectDestinationGuard;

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
        return "Usage: c2f project:update-system [projectID] [--confirmar-remoto]\n\n"
            . "Runs update-system.sh --project <projectID>. TLS is always verified (REQ-355 / BL-081): "
            . "for a local Lab, set devProjects.<id>.api_ca_file to the environment CA. --insecure was removed.\n"
            . "  --confirmar-remoto  Required, together with the projectID, for any project that is not local=true (JSON boolean)\n"
            . "                      in environment.json. It takes no value. Without a projectID the command uses\n"
            . "                      devEnvironment.projectTarget, only if it is local=true. Unknown options and extra arguments\n"
            . "                      are refused. Every refusal exits with 1 before running anything (req-437).";
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        // REQ-355 / BL-081: o modo sem verificação TLS (REQ-051) foi retirado; a flag falha com a orientação.
        if ($input->hasOption('insecure')) {
            $output->error('--insecure was removed: TLS is always verified. Set devProjects.<id>.api_ca_file '
                . 'in environment.json to the CA of this environment (e.g. ~/.conn2flow-lab-ca.crt).');
            return 1;
        }

        // REQ-437: também publica pela API; recusa antes do script. O id vai sempre explícito.
        $project = ProjectDestinationGuard::authorizeApi($this->rootPath, $input, $output);
        if ($project === null) {
            return 1;
        }
        $output->title("Conn2Flow — Update System for Project [{$project}]");

        $script = $this->rootPath . '/ai-workspace/en/scripts/projects/update-system.sh';

        if (!file_exists($script)) {
            $output->error("Update script not found at: {$script}");
            return 1;
        }

        return $this->runShell("bash " . escapeshellarg($script) . " --project " . escapeshellarg($project), $output);
    }
}

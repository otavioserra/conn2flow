<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProjectDestinationGuard;
use Conn2Flow\Cli\Support\StageTimer;

final class ProjectDeployCommand extends BaseProcessCommand
{
    public function getName(): string
    {
        return 'project:deploy';
    }

    public function getDescription(): string
    {
        return 'Deploy project to production or staging server via deploy-project-v2.sh.';
    }

    public function getAliases(): array
    {
        return ['deploy:project', 'deploy'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f project:deploy [projectID] [--contents=Sim|Não] [--confirmar-remoto]\n\n"
            . "Deploys current project or specified project ID to its server through the API.\n"
            . "  --confirmar-remoto  Required, together with the projectID, for any project that is not local=true (JSON boolean)\n"
            . "                      in environment.json. It takes no value. Without a projectID the command uses\n"
            . "                      devEnvironment.projectTarget, only if it is local=true. Unknown options and extra arguments\n"
            . "                      are refused. Every refusal exits with 1 before running anything (req-437).";
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        // REQ-437: recusa antes de compilar, empacotar ou chamar a rede. O id vai sempre explícito ao script.
        $project = ProjectDestinationGuard::authorizeApi($this->rootPath, $input, $output, ['contents']);
        if ($project === null) {
            return 1;
        }

        $contents = $input->getOption('contents', 'Sim');
        $output->title("Conn2Flow — Deploy Project [{$project}]");

        $script = $this->rootPath . '/ai-workspace/en/scripts/projects/deploy-project-v2.sh';

        if (!file_exists($script)) {
            $output->error("Deploy script not found at: {$script}");
            return 1;
        }

        $projectArg = "--project " . escapeshellarg($project);
        $contentsArg = "--contents " . escapeshellarg((string)$contents);

        // REQ-351: só o tempo total do script; as etapas internas dele são impressas pelo próprio script.
        return StageTimer::run($output, $this->getName(), 1, function (StageTimer $timer) use ($script, $projectArg, $contentsArg, $output): int {
            $timer->stage('deploy-project-v2.sh', 1);
            return $this->runShell("bash " . escapeshellarg($script) . " {$projectArg} {$contentsArg}", $output);
        });
    }
}

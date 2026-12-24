<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ReleaseScriptRunner;

final class ManagerReleaseCommand extends BaseProcessCommand
{
    public function getName(): string
    {
        return 'manager:release';
    }

    public function getDescription(): string
    {
        return 'Execute standardized release routine (patch/minor/major, tag, and changelog).';
    }

    public function getAliases(): array
    {
        return ['release'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f manager:release <type> <tagMsg> <commitMsg> [mode]\n\n" .
               "Arguments:\n" .
               "  type       Release type (patch, minor, major)\n" .
               "  tagMsg     Tag annotation message\n" .
               "  commitMsg  Release commit message\n" .
               "  mode       automatic (default) or manual\n\n" .
               ReleaseScriptRunner::HELP;
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $type = $input->getArgument(0);
        $tagMsg = $input->getArgument(1);
        $commitMsg = $input->getArgument(2);
        $mode = $input->getArgument(3, 'automatic');

        if (!$type || !$tagMsg || !$commitMsg) {
            $output->error("Missing required arguments. Usage: c2f manager:release <type> <tagMsg> <commitMsg> [mode]");
            return 1;
        }

        $refusal = ReleaseScriptRunner::refusal($input, $output);
        if ($refusal !== null) {
            $output->error($refusal);
            return 1;
        }

        $output->title('Conn2Flow — Standard GIT Release');
        $script = $this->rootPath . '/ai-workspace/en/scripts/releases/release.sh';

        if (!file_exists($script)) {
            $output->error("Script not found at: {$script}");
            return 1;
        }

        return ReleaseScriptRunner::run($script, [$type, $tagMsg, $commitMsg, $mode], $this->rootPath, $output);
    }
}

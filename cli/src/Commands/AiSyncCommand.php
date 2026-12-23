<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;

final class AiSyncCommand implements CommandInterface
{
    private const REQUIRED_SKILLS = [
        'c2f-agent-visual-inspection',
        'c2f-ai-features',
        'c2f-database-operations',
        'c2f-database-testing',
        'c2f-dev-scripts',
        'c2f-docker-environment',
        'c2f-documentation',
        'c2f-documentation-governance',
        'c2f-environment-configuration',
        'c2f-gd-image-safety',
        'c2f-gestor-functions',
        'c2f-global-variables',
        'c2f-hooks-system',
        'c2f-infra-health-check',
        'c2f-html-css-pages-and-components',
        'c2f-interface-v2-architecture',
        'c2f-javascript-ajax',
        'c2f-json-resources-sync',
        'c2f-mdd-indexing-and-handoffs',
        'c2f-modelo-templates',
        'c2f-module-crud-scaffolding',
        'c2f-module-visual-assets',
        'c2f-multilingual-skills-governance',
        'c2f-multilingual-system',
        'c2f-mysql-utf8-emoji-encoding',
        'c2f-payment-gateways',
        'c2f-persona-architect',
        'c2f-persona-curator',
        'c2f-persona-execution-architect',
        'c2f-persona-executor',
        'c2f-persona-optimizer',
        'c2f-persona-reviewer',
        'c2f-plugin-architecture',
        'c2f-preview-modals-system',
        'c2f-project-pipeline-and-tasks',
        'c2f-projects-system',
        'c2f-resources-system',
        'c2f-shell-and-windows-traps',
        'c2f-system-tasks',
        'c2f-tailwind-css-architecture',
        'c2f-tailwind-module-migration',
        'c2f-variables-system',
        'c2f-widget-development',
        'continue-mdd-batch',
        'project-validation',
        'raise-spec-change',
        'review-current-batch',
        'mdd-memory-gardening',
        'mdd-workflow',
        'start-mdd-slice',
    ];

    private string $rootPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    public function getName(): string
    {
        return 'ai:sync';
    }

    public function getDescription(): string
    {
        return 'Synchronize and validate all ' . count(self::REQUIRED_SKILLS) . ' AI skills, rules and agent instructions across AI kits.';
    }

    public function getAliases(): array
    {
        return ['skills:sync', 'ai:skills'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f ai:sync [options]\n\n" .
               'Verifies the integrity and contracts of the ' . count(self::REQUIRED_SKILLS) . " Core and MDD skills in .claude/, .cursor/, .gemini/, .github/ and .codex/.\n\n" .
               "Options:\n" .
               "  --verbose     Display details of each verified skill contract.";
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->title('Conn2Flow — AI Skills & Kits Synchronization');
        $output->info('Validating ' . count(self::REQUIRED_SKILLS) . ' Skills and Contract blocks across active kits...');

        $skillDirs = [
            '.claude/skills' => $this->rootPath . '/.claude/skills',
            '.cursor/skills' => $this->rootPath . '/.cursor/skills',
            '.gemini/skills' => $this->rootPath . '/.gemini/skills',
            '.github/skills' => $this->rootPath . '/.github/skills',
            '.codex/skills'  => $this->rootPath . '/.codex/skills',
        ];

        $totalSkillsFound = 0;
        $missingContracts = [];
        $missingRequiredSkills = [];
        $rows = [];

        foreach ($skillDirs as $label => $path) {
            if (!is_dir($path)) {
                continue;
            }

            $dirs = scandir($path);
            $skillsInKit = 0;
            $withContract = 0;
            $requiredSkillsInKit = 0;

            foreach (self::REQUIRED_SKILLS as $requiredSkill) {
                if (is_file("{$path}/{$requiredSkill}/SKILL.md")) {
                    $requiredSkillsInKit++;
                } else {
                    $missingRequiredSkills[] = "{$label}/{$requiredSkill}";
                }
            }

            foreach ($dirs as $dir) {
                if ($dir === '.' || $dir === '..' || !is_dir("{$path}/{$dir}")) {
                    continue;
                }

                $skillsInKit++;
                $skillFile = "{$path}/{$dir}/SKILL.md";
                if (file_exists($skillFile)) {
                    $content = file_get_contents($skillFile);
                    if (str_contains($content, '⚡ Gatilho Obrigatório') && str_contains($content, '**TRIGGER**:')) {
                        $withContract++;
                    } else {
                        $missingContracts[] = "{$label}/{$dir}";
                    }
                }
            }

            $totalSkillsFound += $skillsInKit;
            $rows[] = [
                $label,
                (string)$skillsInKit,
                sprintf('%d/%d', $requiredSkillsInKit, count(self::REQUIRED_SKILLS)),
                (string)$withContract,
                $withContract === $skillsInKit && $requiredSkillsInKit === count(self::REQUIRED_SKILLS)
                    ? '✔ Complete'
                    : '⚠ Incomplete'
            ];
        }

        $output->table(['AI Kit Directory', 'Total Skills', 'Required Skills', 'Valid Contracts', 'Status'], $rows);

        if (!empty($missingRequiredSkills) || !empty($missingContracts)) {
            if (!empty($missingRequiredSkills)) {
                $output->warning("The following required skills are missing:\n- " . implode("\n- ", $missingRequiredSkills));
            }

            if (!empty($missingContracts)) {
                $output->warning("The following skills lack the required # ⚡ Gatilho Obrigatório contract block:\n- " . implode("\n- ", $missingContracts));
            }

            return 1;
        }

        $output->success('All ' . count(self::REQUIRED_SKILLS) . ' skills verified successfully across all active AI toolkits!');
        return 0;
    }
}

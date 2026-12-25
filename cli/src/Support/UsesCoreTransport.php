<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use Conn2Flow\Cli\Commands\UpdateCoreCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Throwable;

/** REQ-314 — leitura das flags de alvo/transporte e disparo da API, comuns ao pipeline do Core. */
trait UsesCoreTransport
{
    /** @var (callable(): bool)|null Sonda do Docker, substituível nos testes. */
    public $dockerProbe = null;

    private static function coreTransportHelp(): string
    {
        return "  --target=ID          devProjects entry of environment.json (alias: --project=ID). Default:\n"
            . "                       devEnvironment.projectTarget, then devEnvironment itself, only if local.\n"
            . "                       devEnvironment over SSH or the API also needs local=true (req-437).\n"
            . "  --transport=MODE     auto (default) | ssh | docker | api. auto picks the first available:\n"
            . "                       ssh     deploy_mode=\"ssh\", or ssh_host + ssh_user + ssh_target_path;\n"
            . "                       docker  legacy: dockerPath AND the conn2flow-app container running;\n"
            . "                       api     POST /_api/system/update; needs url + api.access_token.\n"
            . "                               The server installs the latest release, --tag=TAG or the package\n"
            . "                               already on it (--local-artifact): local files are NOT uploaded.\n"
            . "                               --dry-run only applies to this transport (the server still refreshes its updater).\n"
            . "  --confirmar-remoto   Required, together with a written --target=ID, for a target that is not local=true\n"
            . "                       (JSON boolean) in environment.json. It takes no value and is refused without --target\n"
            . "                       (req-437).\n";
    }

    /** @return array{transport: string, target: ?string, explicit: bool, project: ?array<string, mixed>, reasons: list<string>}|null */
    private function coreTransportPlan(InputInterface $input, OutputInterface $output): ?array
    {
        // `--target` sem valor, repetido ou solto (`manager:update-all ID`) não pode virar alvo implícito: seria
        // publicar onde ninguém pediu.
        $motivo = ProjectDestinationGuard::ambiguity($input);
        if ($motivo === null && $input->getArguments() !== []) {
            $motivo = "Argumento a mais: '{$input->getArgument(0)}'. Escreva o alvo como --target=ID. Nada foi executado.";
        }
        if ($motivo !== null) {
            $output->error($motivo);
            return null;
        }
        $target = $input->getOption('target') ?? $input->getOption('project');
        $transport = $input->getOption('transport', 'auto');
        if (!is_string($transport)) {
            $output->error('Informe o valor: --transport=auto|ssh|docker|api.');
            return null;
        }
        try {
            $plan = (new CoreTransportResolver($this->rootPath, $this->dockerProbe))
                ->resolve($target, $transport, ProjectDestinationGuard::confirmed($input));
        } catch (Throwable $e) {
            $output->error($e->getMessage());
            return null;
        }
        if ($plan['transport'] !== 'none') {
            $output->info("Transporte do Core: {$plan['transport']} | alvo: {$plan['target']} | "
                . (string)($plan['project']['accessUrl'] ?? ''));
        }
        if ($plan['transport'] !== 'api' && $input->hasOption('dry-run')) {
            $output->error('--dry-run só é suportado com o transporte api; nada foi executado.');
            return null;
        }

        return $plan;
    }

    /** @param list<string> $reasons */
    private function reportNoCoreTransport(array $reasons, OutputInterface $output): void
    {
        $output->warning('Nenhum transporte disponível para sincronizar o Core:');
        foreach ($reasons as $reason) {
            $output->writeln('  - ' . $reason);
        }
        $output->info('Configure ssh_host/ssh_user/ssh_target_path (deploy_mode="ssh") ou url + api.access_token em '
            . 'dev-environment/data/environment.json, informe --target=<id> ou use --build-only.');
    }

    /**
     * Os scripts e resolvedores por projeto leem `deploy_mode`. A escolha feita aqui (inclusive a que veio
     * só das chaves ssh_*) vale para eles enquanto a etapa roda.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withCoreTransport(string $transport, callable $callback): mixed
    {
        $previous = getenv('C2F_PROJECT_TRANSPORT');
        putenv('C2F_PROJECT_TRANSPORT=' . $transport);
        try {
            return $callback();
        } finally {
            putenv($previous === false ? 'C2F_PROJECT_TRANSPORT' : 'C2F_PROJECT_TRANSPORT=' . $previous);
        }
    }

    /** @param list<string> $extra */
    private function updateCoreThroughApi(string $target, InputInterface $input, OutputInterface $output, array $extra = []): int
    {
        $argv = self::apiUpdateArgv($target, $input, $extra);
        $output->info('API: POST /_api/system/update (action=run), aguardando run-status até o fim. O servidor instala '
            . ($input->hasOption('local-artifact') ? 'o pacote que já está nele'
                : ($input->hasOption('tag') ? 'a tag ' . $input->getOption('tag') : 'a última release publicada'))
            . '; os arquivos desta árvore não são enviados.');

        return (new UpdateCoreCommand($this->rootPath))->execute(new Input($argv), $output);
    }

    /**
     * @param list<string> $extra
     * @return list<string>
     */
    public static function apiUpdateArgv(string $target, InputInterface $input, array $extra = []): array
    {
        $argv = ['c2f', 'update:core', $target, '--wait'];
        foreach (['tag', 'local-artifact', 'dry-run', 'backup', 'force-all', 'tables', 'no-health', 'no-rollback',
            'health-url', 'health-ip', 'debug'] as $flag) {
            if ($input->hasOption($flag)) {
                $value = $input->getOption($flag);
                $argv[] = is_string($value) && $value !== '' ? "--{$flag}={$value}" : "--{$flag}";
            }
        }

        // O `update:core` tem a mesma trava; sem a confirmação dada aqui, recusaria o alvo já autorizado.
        if (ProjectDestinationGuard::confirmed($input)) {
            $argv[] = '--confirmar-remoto';
        }

        return array_merge($argv, $extra);
    }
}

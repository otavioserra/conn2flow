<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\CoreTransportResolver;
use Conn2Flow\Cli\Support\GuardsDeployTarget;
use Conn2Flow\Cli\Support\StageTimer;
use Conn2Flow\Cli\Support\UsesCoreTransport;

final class ManagerUpdateAllCommand extends BaseProcessCommand
{
    use GuardsDeployTarget;
    use UsesCoreTransport;

    public function getName(): string
    {
        return 'manager:update-all';
    }

    public function getDescription(): string
    {
        return 'Run complete manager update pipeline: Resources Sync -> Files Sync -> Database Sync -> CSS rebuild.';
    }

    public function getAliases(): array
    {
        return ['update:all', 'manager:update'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f manager:update-all [--target=ID] [--transport=auto|ssh|docker|api] [--build-only] [--skip-css]\n"
            . "                              [--confirmar-remoto] [--no-wait] [--lock-wait=<minutes>] [--no-maintenance]\n\n"
            . "Executes sequential update of resources, files, and database.\n\n"
            . "  --build-only         Only the local build (minification, resources, Tailwind, seeds): no target is read.\n"
            . self::coreTransportHelp() . "\n"
            . "Docker is not required. With no transport the local build still completes (exit 0), and the command\n"
            . "explains what to configure; an explicit --target or --transport that cannot be used exits with 1.\n"
            . "Files the target project overrides are preserved; the project itself is not published (project:deploy).\n"
            . "req-269: --skip-css skips the Tailwind compilation (stage 2) and the derived CSS rebuild (stage 5). "
            . "For backend, database or test changes only: a change to HTML or CSS needs the full pipeline.";
    }

    /** REQ-351: cronômetro das etapas; só observa, não muda o fluxo. */
    private ?StageTimer $timer = null;

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        return StageTimer::run($output, $this->getName(), 6, function (StageTimer $timer) use ($input, $output): int {
            $this->timer = $timer;
            return $this->pipeline($input, $output);
        });
    }

    private function pipeline(InputInterface $input, OutputInterface $output): int
    {
        $output->title('Conn2Flow — Full Manager Update Pipeline');

        // REQ-314: o alvo é decidido antes do build, para recusar cedo um destino inválido ou remoto.
        $plan = null;
        if ($input->hasOption('build-only')) {
            $output->info('--build-only: apenas o build local, sem sincronizar nenhum ambiente.');
        } else {
            $plan = $this->coreTransportPlan($input, $output);
            if ($plan === null) {
                return 1;
            }
        }

        // 1. Minificação do JavaScript de autoria (req-145), ANTES dos recursos e da cópia (req-219):
        // minificada depois, a cópia levava o `.min.js` antigo sob o hash de versão novo.
        //
        // O derivado minificado é recalculável a partir do fonte, como `css_precompiled`. Fica no
        // pipeline pelo mesmo motivo da etapa anterior: fora dele viraria "alguém precisa lembrar",
        // e um derivado velho serviria código antigo com cara de novo. Sem `terser` a etapa apenas
        // avisa — o sistema volta a servir o arquivo de autoria, maior porém correto.
        $this->timer?->stage('Minificando JavaScript de autoria', 1);
        $output->section('1/6 Minificando JavaScript de autoria');
        $minCmd = new AssetsMinifyCommand($this->rootPath);
        $code = $minCmd->execute($input, $output);
        if ($code !== 0) {
            $output->warning(
                'A minificação não completou. O sistema continua servindo o JavaScript de autoria.'
            );
        }

        // 2. Resources
        $this->timer?->stage('Sincronizando Recursos (Data.json)', 2);
        $output->section('2/6 Sincronizando Recursos (Data.json)');
        $resCmd = new ResourcesSyncCommand($this->rootPath);
        $code = $resCmd->execute($input, $output);
        if ($code !== 0) {
            $output->error('Resource synchronization failed. Aborting pipeline.');
            return $code;
        }

        if ($plan === null) {
            $output->success('Build local do Core concluído (--build-only).');
            return 0;
        }
        if ($plan['transport'] === 'none') {
            $this->reportNoCoreTransport($plan['reasons'], $output);
            if ($plan['explicit'] || $input->getOption('transport', 'auto') !== 'auto') {
                $output->error('Build local concluído, mas o alvo ou transporte pedido não pôde ser usado.');
                return 1;
            }
            $output->success('Build local do Core concluído (etapas 1 e 2). Nenhum ambiente foi sincronizado.');
            return 0;
        }
        if ($plan['transport'] === 'api') {
            // O atualizador do servidor cobre arquivos, banco, CSS derivado e dist/ da release instalada.
            $this->timer?->stage('Atualizando o Core pela API remota (etapas 3 a 6)', 3);
            $output->section('3-6/6 Atualizando o Core pela API remota');
            $code = $this->updateCoreThroughApi((string)$plan['target'], $input, $output);
            if ($code === 0) {
                $output->success('Core atualizado pela API remota.');
            }
            return $code;
        }

        return $this->withCoreTransport($plan['transport'], fn (): int => $this->syncTarget($plan, $input, $output));
    }

    /** @param array<string, mixed> $plan */
    private function syncTarget(array $plan, InputInterface $input, OutputInterface $output): int
    {
        $target = (string)$plan['target'];
        if ($plan['transport'] !== 'ssh') {
            return $this->runStages($plan, $input, $output);
        }

        // Mesmas proteções do pipeline de projeto: outro agente pode estar publicando neste destino.
        // REQ-351: a espera pela trava (até 30 min por padrão) aparece como tempo de preparo.
        $this->timer?->stage('Checagem de migrações, trava de deploy e manutenção', 0);
        $check = new Input($target === CoreTransportResolver::CORE_TARGET
            ? ['c2f', 'db:check-migrations']
            : ['c2f', 'db:check-migrations', '--project=' . $target]);
        if ((new DbCheckMigrationsCommand($this->rootPath))->execute($check, $output) !== 0) {
            $output->error('Pipeline interrompido antes de enviar qualquer coisa: corrija as migrações acima.');
            return 1;
        }
        $lock = $this->acquireLock($target, $input, $output);
        if ($lock === null) {
            return 1;
        }
        $maintenance = !$input->hasOption('no-maintenance') && $this->maintenance($target, true, $output);
        try {
            return $this->runStages($plan, $input, $output);
        } finally {
            if ($maintenance) {
                $this->maintenance($target, false, $output);
            }
            deploy_lock_release($lock['file'], $lock['token']);
        }
    }

    /**
     * Opções do `css:rebuild` que já atravessavam o pipeline junto do `$input`.
     *
     * @return list<string>
     */
    private static function cssOptions(InputInterface $input): array
    {
        $argv = [];
        foreach (['tipo', 'id', 'limite', 'todos'] as $name) {
            if ($input->hasOption($name)) {
                $value = $input->getOption($name);
                $argv[] = is_string($value) ? "--{$name}={$value}" : "--{$name}";
            }
        }

        return $argv;
    }

    /** @param array<string, mixed> $plan */
    private function runStages(array $plan, InputInterface $input, OutputInterface $output): int
    {
        $target = (string)$plan['target'];
        $ssh = $plan['transport'] === 'ssh';
        // O alvo já foi autorizado (local=true ou --confirmar-remoto); as etapas recebem a decisão pronta.
        // Sem alvo, as duas etapas trabalham nesta máquina, e o `css:rebuild` recusa a flag.
        $stage = ['--transport=' . $plan['transport']];
        if ($target !== CoreTransportResolver::CORE_TARGET || $ssh) {
            $stage[] = '--confirmar-remoto';
            $stage[] = '--target=' . $target;
        }
        $stageInput = static fn (string $name, array $extra = []): Input => new Input(
            array_merge(['c2f', $name], $stage, $extra)
        );
        // REQ-437: as etapas do Core recebem sempre o alvo resolvido por escrito, inclusive `__core__`; as de CSS e
        // dist/ o leem como projeto, e `__core__` fora do SSH continua sem alvo.
        $coreInput = static fn (string $name, array $extra = []): Input => new Input(
            ['c2f', $name, '--transport=' . $plan['transport'], '--confirmar-remoto', '--target=' . $target, ...$extra]
        );

        // 3. Files
        $this->timer?->stage('Sincronizando Arquivos com Ambiente de Testes', 3);
        $output->section('3/6 Sincronizando Arquivos com Ambiente de Testes');
        $filesCmd = new ManagerSyncFilesCommand($this->rootPath);
        $filesCmd->dockerProbe = $this->dockerProbe;
        // A etapa 2 acabou de compilar os recursos: recompilar aqui duplicava o trabalho.
        $code = $filesCmd->execute($coreInput('manager:sync-files', ['--skip-resources']), $output);
        if ($code !== 0) {
            $output->error('Files synchronization failed. Aborting pipeline.');
            return $code;
        }

        // 4. Database
        $this->timer?->stage('Sincronizando Banco de Dados', 4);
        $output->section('4/6 Sincronizando Banco de Dados');
        $dbCmd = new DbUpdateCommand($this->rootPath);
        $dbCmd->dockerProbe = $this->dockerProbe;
        $code = $dbCmd->execute($coreInput('db:update'), $output);
        if ($code !== 0) {
            $output->error('Database synchronization failed.');
            return $code;
        }

        // 5. Regeneração do CSS derivado (req-141 / CR-002).
        //
        // A etapa 4 preserva a autoria de quem editou pelo gestor (`user_modified`) e sobrescreve o
        // CSS derivado com o que veio do disco: o registro fica com HTML de uma origem e CSS de
        // outra. Regenerar aqui fecha o ciclo no mesmo comando, em vez de depender de alguém
        // lembrar de rodar depois.
        $this->timer?->stage('Regenerando CSS derivado', 5);
        $output->section('5/6 Regenerando CSS derivado');
        // req-269: a etapa 2 recebeu o mesmo `$input` e já não compilou Tailwind com --skip-css.
        $code = 0;
        if (ProjectUpdateAllCommand::skipsCssRebuild($input)) {
            $output->info('Etapa 5/6 ignorada por --skip-css.');
        } else {
            $cssCmd = new CssRebuildCommand($this->rootPath);
            $code = $cssCmd->execute($stageInput('css:rebuild', self::cssOptions($input)), $output);
        }
        if ($code !== 0) {
            $output->warning(
                'A regeneração do CSS não completou. As demais etapas foram aplicadas, mas recursos '
                . "editados pelo gestor podem estar servindo CSS que não corresponde ao HTML. "
                . "Rode 'c2f css:audit' para ver o que ficou stale."
            );
            // Não aborta: as etapas essenciais já foram aplicadas e o aviso acima é o sinal.
        }

        // 6. Publicação dos assets em `public_html/dist/` (req-028).
        //
        // Última etapa por dependência real: publica o resultado da minificação e do CSS derivado,
        // não o estado anterior a eles. Sem DocumentRoot declarado a etapa apenas informa — a
        // instalação continua servindo tudo pelo controlador `arquivo-estatico`.
        $this->timer?->stage('Publicando assets estáticos em dist/', 6);
        $output->section('6/6 Publicando assets estáticos em dist/');
        $publishCmd = new AssetsPublishCommand($this->rootPath);
        $code = $publishCmd->execute(
            $stageInput('assets:publish', $ssh ? ['--opcional', '--instalado'] : ['--opcional']),
            $output
        );
        if ($code !== 0) {
            $output->warning(
                'A publicação de assets não completou. O site segue funcionando: as URLs caem no '
                . 'controlador arquivo-estatico, apenas sem a entrega direta pelo servidor web.'
            );
        }

        $output->success('Full manager update pipeline completed successfully!');
        return 0;
    }
}

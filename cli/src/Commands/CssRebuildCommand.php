<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProcessStreams;
use Conn2Flow\Cli\Support\ProjectDestinationGuard;
use Conn2Flow\Cli\Support\ProjectEnvironmentResolver;
use Conn2Flow\Cli\Support\SshRemoteTransport;
use Conn2Flow\Cli\Support\StageTimer;
use Throwable;

/**
 * req-141 / CR-002 — regenera o CSS derivado a partir do HTML EFETIVO do banco.
 *
 * O `resources:sync` compila os arquivos de `resources/`, mas o runtime serve o HTML do banco, e
 * tudo que nasce no editor online vive só lá. Este comando fecha o ciclo, compilando contra o HTML
 * que é realmente entregue e carimbando a procedência do resultado.
 */
final class CssRebuildCommand implements CommandInterface
{
    private string $rootPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    public function getName(): string
    {
        return 'css:rebuild';
    }

    public function getDescription(): string
    {
        return 'Recompile derived CSS from the HTML stored in the database and stamp its provenance.';
    }

    public function getAliases(): array
    {
        return ['css:regenerar', 'css:regen'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f css:rebuild [--project=ID] [--gestor=PATH] [--tipo=T] [--id=ID]\n" .
               "                       [--limite=N] [--todos] [--dry-run]\n\n" .
               "Compiles Tailwind against the HTML that the runtime actually serves (the database),\n" .
               "writes css_precompiled and stamps css_source_hash. Without --todos, only stale\n" .
               "resources are rebuilt. Requires the Tailwind CLI (local or available in PATH).\n\n" .
               "Consolidated mode (contents/tailwindcss/consolidado.json): the project bundle is always\n" .
               "rebuilt whole, first, in a single pass; the pages and layouts it serves are not\n" .
               "recompiled one by one. --tipo, --id, --limite and --todos then apply only to what stays in\n" .
               "legacy mode, and --dry-run compiles the bundle without writing it. Without the Tailwind\n" .
               "CLI the command warns and keeps the current bundle.\n\n" .
               "Options:\n" .
               "  --project=ID  Resolve the gestor path from environment.json (devProjects).\n" .
               "                (alias: --target=ID).\n" .
               "  --gestor=PATH Use this gestor path directly.\n" .
               "  --env=PATH    Use the named .env with --gestor.\n" .
               "  --tipo=T      Restrict to one table (paginas, layouts, componentes, templates).\n" .
               "  --id=ID       Restrict to a single resource id.\n" .
               "  --limite=N    Stop after N recompilations.\n" .
               "  --todos       Rebuild every resource, not only the stale ones.\n" .
               "  --dry-run     Compile and report, writing nothing.
" .
               "  --confirmar-remoto  Required unless the project is local=true (JSON boolean) in environment.json,\n" .
               "                      and to dispatch the rebuild inside a deploy_mode=\"ssh\" VM. Refused\n" .
               "                      without --project=ID, and together with --gestor.\n" .
               "  --simular-remoto    Print the SSH command line for the VM without executing it.";
    }

    /** REQ-351: cronômetro das etapas; só observa, não muda o fluxo. */
    private ?StageTimer $timer = null;

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        return StageTimer::run($output, $this->getName(), 2, function (StageTimer $timer) use ($input, $output): int {
            $this->timer = $timer;
            $timer->stage('Resolvendo alvo', 1);
            return $this->rebuild($input, $output);
        });
    }

    private function rebuild(InputInterface $input, OutputInterface $output): int
    {
        if (($motivo = ProjectDestinationGuard::ambiguity($input)) !== null) {
            $output->error($motivo);
            return 1;
        }

        // A flag segue até o script e dispensa a trava dele de banco fora desta máquina. Só vale com o projeto escrito: sem
        // ele, ou com --gestor (que o ignora), o destino seria o `.env` de uma pasta que ninguém conferiu.
        $semProjeto = !$input->hasOption('project') && !$input->hasOption('target');
        if ($input->hasOption('confirmar-remoto') && ($semProjeto || $input->hasOption('gestor'))) {
            $output->error('--confirmar-remoto exige o projeto escrito, sem --gestor: use --project=ID --confirmar-remoto, com '
                . 'autorização do operador. Nada foi executado.');
            return 1;
        }

        $gestorPath = (string)($input->getOption('gestor') ?? '');
        $projectId = (string)($input->getOption('project') ?? $input->getOption('target') ?? '');
        $envFile = (string)($input->getOption('env') ?? '');
        if ($envFile !== '' && ($gestorPath === '' || !is_file($envFile))) {
            $output->error('--env requires --gestor and an existing .env file.');
            return 1;
        }

        if ($gestorPath === '' && $projectId !== '') {
            try {
                $resolvido = (new ProjectEnvironmentResolver($this->rootPath))->resolve($projectId);
                $gestorPath = (string)$resolvido['gestorPath'];
                $envFile = (string)($resolvido['envFile'] ?? '');
            } catch (Throwable $e) {
                $output->error($e->getMessage());
                return 1;
            }

            // `local` no environment.json é a autoridade sobre "posso mexer sem perguntar?".
            // Este comando REESCREVE o CSS de milhares de registros, e projetos de teste e de
            // produção compartilham o mesmo mirror — só a configuração os distingue. Uma checagem
            // declarativa não depende de o agente lembrar qual identificador é qual.
            $config = is_array($resolvido['config'] ?? null) ? $resolvido['config'] : [];
            // REQ-434: só o booleano true vale; texto "true" ou 1 exigem a confirmação.
            $ehLocal = ($config['local'] ?? false) === true;

            $output->write("  projeto: {$projectId} | local: " . ($ehLocal ? 'true' : 'false')
                . ' | url: ' . (string)($resolvido['accessUrl'] ?? '?') . PHP_EOL);

            // Projeto publicado por SSH: o `.env`, o banco e o CSS derivado estão na VM, e este
            // comando só sabe operar sobre um Gestor no disco local. Dizer isso aqui evita que o
            // agente PHP falhe adiante com "ERRO: .env do gestor nao encontrado", que aponta para
            // um arquivo ausente quando o que falta é o transporte.
            $ssh = is_array($resolvido['ssh'] ?? null) ? $resolvido['ssh'] : null;

            if (!$ehLocal && !ProjectDestinationGuard::confirmed($input)) {
                $output->error(
                    "Projeto '{$projectId}' não está marcado como local=true (booleano) em environment.json ("
                    . (string)($resolvido['accessUrl'] ?? '?') . '). '
                    . 'Este comando reescreve CSS em massa. Peça autorização ao operador e use '
                    . '--confirmar-remoto para prosseguir.'
                );
                return 1;
            }

            // req-050: o `.env`, o banco e o CSS derivado estão na VM. Em vez de recusar a etapa —
            // que era o comportamento até aqui e deixava o pipeline 6/8 sempre em aviso —, o
            // comando é executado DENTRO da VM, onde essas três coisas existem nativamente.
            // O disparo remoto exige `--confirmar-remoto` mesmo em projeto local=true: a máquina
            // alcançada não é esta, e a etapa reescreve CSS em massa lá.
            if ($ssh !== null && !is_file($envFile)) {
                if (!ProjectDestinationGuard::confirmed($input)) {
                    $output->error(
                        "Projeto '{$projectId}' usa deploy_mode \"ssh\": o Gestor em execução está em "
                        . "{$ssh['user']}@{$ssh['host']}:{$ssh['path']} e não há `.env` local. A "
                        . 'regeneração pode ser disparada dentro da VM com --confirmar-remoto, ou '
                        . 'informe --gestor=/caminho/local com um Gestor configurado.'
                    );
                    return 1;
                }

                return $this->regenerarViaSsh($resolvido, $projectId, $input, $output);
            }
        }

        $scriptRelativePath = 'controladores/agents/arquitetura/css-regenerar.php';
        $coreGestorPath = $this->rootPath . DIRECTORY_SEPARATOR . 'gestor';
        $gestorSourcePath = is_file($coreGestorPath . DIRECTORY_SEPARATOR . $scriptRelativePath)
            ? $coreGestorPath
            : $this->rootPath;

        if ($gestorPath === '') {
            // Sem projeto declarado, o alvo é o ambiente de TESTE do sistema — que é para onde o
            // `manager:update-all` sincroniza. O `gestor/` do repositório é código-fonte: não tem
            // `.env` nem banco, então apontar para lá faria a etapa falhar sempre.
            $ambienteSistema = $this->rootPath . DIRECTORY_SEPARATOR . 'dev-environment'
                . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sites'
                . DIRECTORY_SEPARATOR . 'localhost' . DIRECTORY_SEPARATOR . 'conn2flow-gestor';

            $gestorPath = is_dir($ambienteSistema . DIRECTORY_SEPARATOR . 'autenticacoes')
                ? $ambienteSistema
                : $gestorSourcePath;
        }

        $scriptPath = $gestorSourcePath . DIRECTORY_SEPARATOR . $scriptRelativePath;
        if (!file_exists($scriptPath)) {
            $output->error("CSS rebuild script not found at: {$scriptPath}");
            return 1;
        }

        $cmd = [PHP_BINARY, $scriptPath, '--gestor=' . $gestorPath];
        if ($envFile !== '') {
            $cmd[] = '--env=' . $envFile;
        }
        foreach (['tipo', 'id', 'limite'] as $opcao) {
            if ($input->getOption($opcao)) {
                $cmd[] = '--' . $opcao . '=' . (string)$input->getOption($opcao);
            }
        }
        foreach (['todos', 'dry-run'] as $flag) {
            if ($input->getOption($flag)) {
                $cmd[] = '--' . $flag;
            }
        }
        if (ProjectDestinationGuard::confirmed($input)) {
            $cmd[] = '--confirmar-remoto';
        }

        $this->timer?->stage('Recompilando CSS derivado', 2);
        // REQ-355 (diagnóstico REQ-351, correção 1): leitura sem bloqueio; warnings aparecem na hora.
        // Windows: stderr em arquivo temporário e stdout bloqueante (pipes não aceitam modo não bloqueante).
        $escrever = static function (string $linha) use ($output): void {
            $output->write($linha);
        };
        $resultado = ProcessStreams::run($cmd, $this->rootPath, null, $escrever, $escrever);
        if (!$resultado['started']) {
            $output->error('Failed to spawn the CSS rebuild subprocess.' . ' ' . $resultado['error']);
            return 1;
        }
        $exitCode = $resultado['code'];

        if ($exitCode !== 0 && trim($resultado['stderr']) !== '') {
            $output->error("CSS rebuild exited with code {$exitCode} (stderr shown above).");
        }

        return $exitCode === 0 ? 0 : 1;
    }

    /**
     * req-050 — dispara `c2f css:rebuild` DENTRO da VM, onde o `.env` e a conexão MySQL existem.
     *
     * @param array<string, mixed> $resolvido
     */
    private function regenerarViaSsh(
        array $resolvido,
        string $projectId,
        InputInterface $input,
        OutputInterface $output
    ): int {
        $this->timer?->stage('Recompilando CSS derivado na VM (SSH)', 2);
        /** @var array<string, mixed> $ssh */
        $ssh = $resolvido['ssh'];
        /** @var array<string, mixed> $config */
        $config = is_array($resolvido['config'] ?? null) ? $resolvido['config'] : [];

        try {
            $transport = new SshRemoteTransport($ssh, $config);
        } catch (Throwable $e) {
            $output->error($e->getMessage());
            return 1;
        }

        // As opções que fazem sentido na VM são repassadas; `--project` não, porque lá o Gestor
        // já É o alvo e reintroduzi-lo faria o comando remoto tentar resolver outro environment.
        $opcoes = [];

        foreach (['tipo', 'id', 'limite'] as $opcao) {
            $valor = $input->getOption($opcao);
            if (is_string($valor) && $valor !== '') {
                $opcoes[] = "--{$opcao}={$valor}";
            }
        }
        foreach (['todos', 'dry-run'] as $flag) {
            if ($input->hasOption($flag)) {
                $opcoes[] = "--{$flag}";
            }
        }

        $citar = static fn (array $argv): string => implode(
            ' ',
            array_map([$transport, 'posixQuote'], $argv)
        );
        $argumentosCli = array_merge(['css:rebuild'], $opcoes);
        $argumentosFallback = array_merge([
            'php',
            'controladores/agents/arquitetura/css-regenerar.php',
            '--gestor=.',
        ], $opcoes);

        // REQ-053: instalações completas recebem ./c2f na raiz; tenants antigos podem ter um
        // c2f global ou somente o controlador PHP. A decisão acontece dentro da VM, sem depender
        // da plataforma do shell que iniciou o SSH.
        $estrategia = 'if [ -x ./c2f ]; then '
            . $citar(array_merge(['./c2f'], $argumentosCli))
            . '; elif command -v c2f >/dev/null 2>&1; then '
            . $citar(array_merge(['c2f'], $argumentosCli))
            . '; else '
            . $citar($argumentosFallback)
            . '; fi';

        $comando = $transport->buildRemoteCommand(['sh', '-c', $estrategia]);

        $output->write('  transporte: ssh ' . $transport->describe() . PHP_EOL);
        $output->write('  comando remoto: ' . $comando . PHP_EOL);

        if ($input->hasOption('simular-remoto')) {
            $output->info('Simulação: o comando acima não foi executado (--simular-remoto).');
            return 0;
        }

        $codigo = $this->runShellCommand($comando, $output);
        if ($codigo !== 0) {
            $output->error(
                "A regeneração remota do CSS falhou para '{$projectId}' (código {$codigo}). "
                . 'Confirme o acesso SSH sem senha, o Tailwind CLI e o controlador PHP na raiz remota.'
            );
            return 1;
        }

        $output->success("CSS derivado regenerado dentro da VM para o projeto '{$projectId}'.");
        return 0;
    }

    private function runShellCommand(string $comando, OutputInterface $output): int
    {
        // REQ-355 (diagnóstico REQ-351, correção 1): leitura sem bloqueio do SSH remoto.
        // Windows: stderr em arquivo temporário e stdout bloqueante (pipes não aceitam modo não bloqueante).
        $escrever = static function (string $linha) use ($output): void {
            $output->write($linha);
        };
        $resultado = ProcessStreams::run($comando, $this->rootPath, null, $escrever, $escrever);
        if (!$resultado['started']) {
            $output->error('Não foi possível iniciar o processo SSH.' . ' ' . $resultado['error']);
            return 1;
        }
        $codigo = $resultado['code'];

        if ($codigo !== 0 && trim($resultado['stderr']) !== '') {
            $output->error("Remote process exited with code {$codigo} (stderr shown above).");
        }

        return $codigo;
    }
}

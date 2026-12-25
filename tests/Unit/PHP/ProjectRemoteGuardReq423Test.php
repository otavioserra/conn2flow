<?php

declare(strict_types=1);

use Conn2Flow\Cli\Commands\AssetsFontsCommand;
use Conn2Flow\Cli\Commands\AssetsPublishCommand;
use Conn2Flow\Cli\Commands\CssRebuildCommand;
use Conn2Flow\Cli\Commands\DbUpdateCommand;
use Conn2Flow\Cli\Commands\ManagerSyncFilesCommand;
use Conn2Flow\Cli\Commands\ManagerUpdateAllCommand;
use Conn2Flow\Cli\Commands\ProjectDeployCommand;
use Conn2Flow\Cli\Commands\ProjectSyncCoreCommand;
use Conn2Flow\Cli\Commands\ProjectSyncDbCommand;
use Conn2Flow\Cli\Commands\ProjectSyncFilesCommand;
use Conn2Flow\Cli\Commands\ProjectSyncHooksCommand;
use Conn2Flow\Cli\Commands\ProjectUpdateAllCommand;
use Conn2Flow\Cli\Commands\ProjectUpdateSystemCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProjectDestinationGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-423 e REQ-434 — `project:update-all` e as etapas avulsas `project:sync-core|files|db|hooks` recusam destino SSH
 * não local sem `--confirmar-remoto`, antes de qualquer efeito. REQ-437 — `project:deploy` e `project:update-system`
 * publicam por HTTPS e recusam todo projeto sem `local: true`.
 *
 * Os comandos rodam de verdade sobre uma raiz temporária. `ssh` e `bash` são executáveis falsos no início
 * do PATH que só registram a chamada: nada sai da máquina. O `bash` falso devolve 97, então chegar ao script
 * de cópia (etapa 2 do update-all) aparece como código 97 e o pipeline para ali.
 */
final class ProjectRemoteGuardReq423Test extends TestCase
{
    private const SSH = [
        'deploy_mode' => 'ssh', 'ssh_host' => 'vm.invalid', 'ssh_user' => 'u', 'ssh_target_path' => '/srv/gestor',
        'url' => 'https://alvo.invalid/',
    ];
    private const CHEGOU_AO_SCRIPT = 97;
    private const ETAPAS = [ProjectSyncCoreCommand::class, ProjectSyncFilesCommand::class, ProjectSyncDbCommand::class, ProjectSyncHooksCommand::class];

    /** REQ-437: comando que publica pela API => script. */
    private const API = [ProjectDeployCommand::class => 'deploy-project-v2', ProjectUpdateSystemCommand::class => 'update-system'];

    private string $root;

    /** @var array<string, string|false> */
    private array $env = [];

    public static function setUpBeforeClass(): void
    {
        spl_autoload_register(static function (string $class): void {
            if (str_starts_with($class, 'Conn2Flow\\Cli\\')) {
                $file = CONN2FLOW_ROOT . '/cli/src/' . str_replace('\\', '/', substr($class, 14)) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
            }
        });
    }

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f_req423_' . uniqid();
        foreach (['bin', 'travas', 'dev-environment/data', 'projeto', 'gestor/bibliotecas', 'ai-workspace/en/scripts/projects', 'ai-workspace/en/scripts/dev-environment'] as $dir) {
            mkdir($this->root . '/' . $dir, 0775, true);
        }
        foreach (['deploy-lock.php', 'manutencao.php'] as $lib) {
            // Atalho para a biblioteca real: uma cópia por teste redeclararia as funções no mesmo processo.
            file_put_contents(
                $this->root . '/gestor/bibliotecas/' . $lib,
                '<?php require_once ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/' . $lib, true) . ';'
            );
        }
        foreach (['projects/sync-core-to-project.sh', 'projects/synchronize-project.sh', 'projects/update-resource-data.sh', 'projects/deploy-project-v2.sh', 'projects/update-system.sh', 'dev-environment/updates-manager-database.sh'] as $script) {
            file_put_contents($this->root . '/ai-workspace/en/scripts/' . $script, "exit 1\n");
        }
        foreach (['ssh' => 0, 'bash' => self::CHEGOU_AO_SCRIPT] as $nome => $codigo) {
            $this->executavelFalso($nome, $codigo);
        }
        $this->definirEnv('PATH', $this->root . '/bin' . PATH_SEPARATOR . getenv('PATH'));
        $this->definirEnv('C2F_LOCK_DIR', $this->root . '/travas');
        $this->definirEnv('C2F_PROJECT_TRANSPORT', null);
    }

    protected function tearDown(): void
    {
        foreach ($this->env as $nome => $valor) {
            putenv($valor === false ? $nome : "{$nome}={$valor}");
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    private function definirEnv(string $nome, ?string $valor): void
    {
        $this->env[$nome] ??= getenv($nome);
        putenv($valor === null ? $nome : "{$nome}={$valor}");
    }

    private function executavelFalso(string $nome, int $codigo): void
    {
        $marca = $this->root . '/chamou-' . $nome;
        if (PHP_OS_FAMILY === 'Windows') {
            file_put_contents("{$this->root}/bin/{$nome}.bat", "@echo off\r\n>>\"" . str_replace('/', '\\', $marca) . "\" echo chamada\r\nexit /b {$codigo}\r\n");
            return;
        }
        file_put_contents("{$this->root}/bin/{$nome}", "#!/bin/sh\necho chamada >> '{$marca}'\nexit {$codigo}\n");
        chmod("{$this->root}/bin/{$nome}", 0755);
    }

    /**
     * @param class-string $comando
     * @param array<string, mixed>|null $projeto null = environment.json ausente
     * @param list<string> $flags
     * @param array<string, array<string, mixed>> $outros demais projetos do environment.json
     * @return array{int, string}
     */
    private function executar(string $comando, ?array $projeto, array $flags = [], string $id = 'alvo', array $outros = [], bool $comId = true): array
    {
        if ($projeto !== null) {
            file_put_contents(
                $this->root . '/dev-environment/data/environment.json',
                (string)json_encode(['devProjects' => [$id => $projeto] + $outros])
            );
        }
        $output = new class implements OutputInterface {
            public string $text = '';
            public function write(string $message): void { $this->text .= $message; }
            public function writeln(string $message = ''): void { $this->text .= $message . "\n"; }
            public function success(string $message): void { $this->writeln($message); }
            public function info(string $message): void { $this->writeln($message); }
            public function warning(string $message): void { $this->writeln('AVISO ' . $message); }
            public function error(string $message): void { $this->writeln('ERRO ' . $message); }
            public function title(string $title): void { $this->writeln($title); }
            public function section(string $section): void { $this->writeln($section); }
            public function table(array $headers, array $rows): void {}
        };
        $code = (new $comando($this->root))->execute(new Input(['c2f', 'comando', ...($comId ? [$id] : []), ...(isset(self::API[$comando]) ? [] : ['--no-wait']), ...$flags]), $output);

        return [$code, $output->text];
    }

    private function chamadas(string $nome): int
    {
        $marca = $this->root . '/chamou-' . $nome;

        return is_file($marca) ? count((array)file($marca)) : 0;
    }

    /** @return iterable<string, array{class-string, array<string, mixed>|null, string}> */
    public static function recusas(): iterable
    {
        $path = ['path' => 'projeto'];
        $casos = [
            'local false' => [self::SSH + $path + ['local' => false], 'não está marcado como local=true'],
            'local ausente' => [self::SSH + $path, 'não está marcado como local=true'],
            'local texto' => [self::SSH + $path + ['local' => 'true'], 'Só o booleano true vale'],
            'local número' => [self::SSH + $path + ['local' => 1], 'Só o booleano true vale'],
            // O script leria o destino SSH por conta própria; o resolvedor lança exceção.
            'ssh sem path' => [self::SSH + ['local' => false], 'has no path_tests, target, or path'],
            'sem environment.json' => [null, 'environment.json not found'],
        ];
        foreach ([ProjectUpdateAllCommand::class, ...self::ETAPAS] as $comando) {
            foreach ($casos as $nome => [$projeto, $mensagem]) {
                yield substr((string)strrchr($comando, '\\'), 1) . ' / ' . $nome => [$comando, $projeto, $mensagem];
            }
        }
    }

    /**
     * @param class-string $comando
     * @param array<string, mixed>|null $projeto
     */
    #[DataProvider('recusas')]
    public function testRecusaAntesDeQualquerEfeito(string $comando, ?array $projeto, string $mensagem): void
    {
        [$code, $text] = $this->executar($comando, $projeto);

        self::assertSame(1, $code, $text);
        self::assertStringContainsString($mensagem, $text);
        self::assertStringContainsString('--confirmar-remoto', $text);
        self::assertSame(0, $this->chamadas('ssh'), 'ssh foi chamado');
        self::assertSame(0, $this->chamadas('bash'), 'script foi chamado');
        self::assertSame([], glob($this->root . '/travas/*'), 'trava criada');
        self::assertStringNotContainsString('Migrações', $text);
        self::assertStringNotContainsString('1/8', $text);
    }

    /** `C2F_PROJECT_TRANSPORT=ssh` leva o script ao SSH mesmo sem `deploy_mode`; a recusa acompanha. */
    public function testTransporteForcadoParaSshTambemERecusado(): void
    {
        $this->definirEnv('C2F_PROJECT_TRANSPORT', 'ssh');
        $projeto = array_diff_key(self::SSH, ['deploy_mode' => 1]) + ['path' => 'projeto', 'local' => false];
        [$code, $text] = $this->executar(ProjectSyncCoreCommand::class, $projeto);

        self::assertSame(1, $code, $text);
        self::assertSame(0, $this->chamadas('bash'));
    }

    /** @return iterable<string, array{class-string, list<string>}> */
    public static function comandosComESemFlag(): iterable
    {
        foreach ([ProjectUpdateAllCommand::class, ...self::ETAPAS] as $comando) {
            $nome = substr((string)strrchr($comando, '\\'), 1);
            yield "{$nome} sem flag" => [$comando, []];
            yield "{$nome} com flag" => [$comando, ['--confirmar-remoto']];
        }
    }

    /**
     * No Windows `alvo!x` chega ao script como `alvo x`, que aqui é outro projeto, remoto.
     *
     * @param class-string $comando
     * @param list<string> $flags
     */
    #[DataProvider('comandosComESemFlag')]
    public function testIdQueOShellAlterariaERecusadoMesmoComAFlag(string $comando, array $flags): void
    {
        $local = ['deploy_mode' => 'local', 'local' => true, 'path' => 'projeto'];
        $remoto = self::SSH + ['path' => 'projeto', 'local' => false];
        [$code, $text] = $this->executar($comando, $local, $flags, 'alvo!x', ['alvo x' => $remoto]);

        self::assertSame(1, $code, $text);
        self::assertStringContainsString("Identificador de alvo inválido: 'alvo!x'", $text);
        self::assertSame([0, 0], [$this->chamadas('bash'), $this->chamadas('ssh')]);
        self::assertSame([], glob($this->root . '/travas/*'), 'trava criada');
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>, int}> */
    public static function autorizados(): iterable
    {
        $path = ['path' => 'projeto'];
        yield 'ssh local true' => [self::SSH + $path + ['local' => true], [], 2];
        yield 'ssh remoto com a flag' => [self::SSH + $path + ['local' => false], ['--confirmar-remoto'], 2];
        yield 'ssh local texto com a flag' => [self::SSH + $path + ['local' => 'true'], ['--confirmar-remoto'], 2];
        yield 'pasta local sem flag' => [['deploy_mode' => 'local', 'local' => false] + $path, [], 0];
        yield 'docker sem flag' => [['deploy_mode' => 'docker'] + $path, [], 0];
    }

    /**
     * Destino aceito: o update-all passa pela manutenção (liga e desliga, por SSH quando for o caso) e a
     * etapa 2 não é recusada de novo; as etapas avulsas chegam ao script.
     *
     * @param array<string, mixed> $projeto
     * @param list<string> $flags
     */
    #[DataProvider('autorizados')]
    public function testDestinoAutorizadoChegaAoScript(array $projeto, array $flags, int $chamadasSsh): void
    {
        foreach (self::ETAPAS as $n => $etapa) {
            [$code, $text] = $this->executar($etapa, $projeto, $flags);
            self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
            self::assertSame([$n + 1, 0], [$this->chamadas('bash'), $this->chamadas('ssh')], $etapa);
        }

        [$code, $text] = $this->executar(ProjectUpdateAllCommand::class, $projeto, $flags);
        self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
        self::assertStringContainsString('2/8', $text);
        self::assertSame([count(self::ETAPAS) + 1, $chamadasSsh], [$this->chamadas('bash'), $this->chamadas('ssh')]);
        self::assertSame($projeto['deploy_mode'] === 'ssh' && $flags === [], str_contains($text, 'autorizado pelo pipeline'));
        self::assertStringContainsString('Manutenção desligada no destino', $text);
    }

    /**
     * REQ-434: a confirmação dada ao pipeline vale para todas as etapas, inclusive a do banco com os dados do Core, que monta os
     * próprios argumentos. O `bash` falso só falha na última etapa com script (6/8), e as anteriores precisam ter rodado.
     */
    #[DataProvider('autorizados')]
    public function testPipelineAutorizadoNaoERecusadoEmNenhumaEtapa(array $projeto, array $flags): void
    {
        $marca = $this->root . '/chamou-bash';
        if (PHP_OS_FAMILY === 'Windows') {
            file_put_contents($this->root . '/bin/bash.bat', "@echo off\r\n>>\"" . str_replace('/', '\\', $marca) . "\" echo %*\r\n"
                . "echo %* | findstr /c:\"--core-resources\" >nul && exit /b 0\r\necho %* | findstr /c:\"updates-manager-database\" >nul && exit /b 97\r\nexit /b 0\r\n");
        } else {
            file_put_contents($this->root . '/bin/bash', "#!/bin/sh\necho \"\$*\" >> '{$marca}'\ncase \"\$*\" in *--core-resources*) exit 0;; *updates-manager-database*) exit 97;; esac\nexit 0\n");
        }
        [$code, $text] = $this->executar(ProjectUpdateAllCommand::class, $projeto, $flags);

        self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
        self::assertStringContainsString('6/8', $text);
        self::assertStringNotContainsString('--confirmar-remoto.', $text);
        $scripts = array_map(static fn (string $linha): string => preg_match('/([a-z-]+)\.sh/', $linha, $m) ? $m[1] : $linha, (array)file($marca));
        self::assertSame(['sync-core-to-project', 'synchronize-project', 'updates-manager-database', 'update-resource-data', 'synchronize-project', 'updates-manager-database'], $scripts);
    }

    /** REQ-434: `css:rebuild` reescreve CSS em massa; texto "true" ou 1 não dispensam a confirmação. */
    public function testCssRebuildSoAceitaLocalBooleano(): void
    {
        $css = function (mixed $local): string {
            [$code, $text] = $this->executar(CssRebuildCommand::class, self::SSH + ['path' => 'projeto', 'local' => $local], ['--project=alvo']);
            self::assertSame(1, $code, $text);
            self::assertSame([0, 0], [$this->chamadas('bash'), $this->chamadas('ssh')]);
            return $text;
        };
        foreach (['true', 1, false] as $local) {
            self::assertStringContainsString('não está marcado como local=true (booleano)', $css($local));
        }
        // Com o booleano, passa desta recusa e para na seguinte, a do disparo dentro da VM.
        self::assertStringContainsString('local: true', $aceito = $css(true));
        self::assertStringContainsString('usa deploy_mode "ssh"', $aceito);
    }

    /** REQ-435: rótulo => [script, argumentos que o script recebia antes de a tarefa passar pelo CLI]. */
    private const TAREFAS = [
        '🗃️ Projects - Sync Core -> ID' => ['sync-core-to-project', '--project alvo'],
        '🗃️ Projects - Synchronize => Files -> ID' => ['synchronize-project', '--project alvo checksum --contents '],
        '🗃️ Projects - Synchronize => Database -> ID' => ['updates-manager-database', '--project alvo'],
        '🗃️ Projects - Deploy Current Project' => ['deploy-project-v2', '--project alvo --contents '],
        '🗃️ Projects - Deploy Project -> ID' => ['deploy-project-v2', '--project alvo --contents '],
        '🗃️ Projects - Update Current Project' => ['update-system', '--project alvo'],
        '🗃️ Projects - Update Project -> ID' => ['update-system', '--project alvo'],
    ];
    /** REQ-437: tarefas do Core. O destino vem do environment.json e o script recebe `local: true` por SSH. */
    private const TAREFAS_CORE = [
        '🛠️ Manager - Synchronize => Files - Test Environment' => ['synchronize-manager', 'checksum --project alvo'],
        '🛠️ Manager - Synchronize => Database - Test Environment' => ['updates-manager-database', '--project alvo --core-resources'],
    ];

    /** @return array<string, array<string, mixed>> tarefas do VS Code por rótulo */
    private static function tarefas(string $arquivo = 'tasks.json'): array
    {
        $json = json_decode((string)file_get_contents(CONN2FLOW_ROOT . '/.vscode/' . $arquivo), true, 512, JSON_THROW_ON_ERROR);

        return array_column($json['tasks'], null, 'label');
    }

    /** @param array<string, mixed> $tarefa */
    private static function bashDaTarefa(array $tarefa): string
    {
        $programa = PHP_OS_FAMILY === 'Windows' ? $tarefa['windows']['command'] : $tarefa['command'];
        if (PHP_OS_FAMILY === 'Windows' && !is_file($programa)) {
            self::markTestSkipped('Exige o Git for Windows na pasta padrão.');
        }

        return $programa;
    }

    /**
     * Executa a tarefa como o VS Code faz com `type: process` (lista de argumentos, sem shell).
     *
     * @param array<string, mixed> $projeto
     * @return array{int, string}
     */
    private function executarTarefa(string $rotulo, array $projeto, string $id = 'alvo', string $contents = 'Sim'): array
    {
        $tarefa = self::tarefas()[$rotulo];
        self::assertSame('process', $tarefa['type'], 'com shell, o texto digitado viraria comando');
        $args = str_replace(['${input:projectID}', '${input:contentsChoice}'], [$id, $contents], $tarefa['args']);

        return $this->executarCli([self::bashDaTarefa($tarefa), ...$args], ['devEnvironment' => ['projectTarget' => 'alvo'], 'devProjects' => ['alvo' => $projeto]]);
    }

    /**
     * CLI real, em outro processo, numa raiz temporária. Os scripts de lá só registram os argumentos em `chamou-script`.
     *
     * @param list<string> $comando
     * @param array<string, mixed> $environment
     * @return array{int, string}
     */
    private function executarCli(array $comando, array $environment): array
    {
        // O Git Bash põe o próprio `bash` antes do falso; nos outros sistemas o falso precisa sair do PATH.
        @unlink($this->root . '/bin/bash');
        foreach ([...array_values(self::TAREFAS), ...array_values(self::TAREFAS_CORE)] as [$script]) {
            $pasta = in_array($script, ['updates-manager-database', 'synchronize-manager'], true) ? 'dev-environment' : 'projects';
            file_put_contents("{$this->root}/ai-workspace/en/scripts/{$pasta}/{$script}.sh", "echo \"{$script} \$*\" >> chamou-script\nexit 97\n");
        }
        $origem = CONN2FLOW_ROOT . '/cli/src';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($origem, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            $destino = $this->root . '/cli/src' . substr($arquivo->getPathname(), strlen($origem));
            is_dir(dirname($destino)) || mkdir(dirname($destino), 0775, true);
            copy($arquivo->getPathname(), $destino);
        }
        copy(CONN2FLOW_ROOT . '/cli/c2f.php', $this->root . '/cli/c2f.php');
        copy(CONN2FLOW_ROOT . '/c2f', $this->root . '/c2f');
        file_put_contents($this->root . '/dev-environment/data/environment.json', (string)json_encode($environment));

        $saida = $this->root . '/saida.txt';
        $processo = proc_open($comando, [['pipe', 'r'], ['file', $saida, 'w'], ['file', $saida, 'a']], $pipes, $this->root);
        self::assertIsResource($processo);
        fclose($pipes[0]);

        return [proc_close($processo), (string)file_get_contents($saida)];
    }

    /** @return array<string, array{string}> */
    public static function arquivosDeTarefas(): array
    {
        return ['tasks.json' => ['tasks.json'], 'tasks-en.json' => ['tasks-en.json']];
    }

    /** BL-171: as tarefas em inglês que alcançam servidor são as mesmas do `tasks.json`. */
    public function testTarefasEmInglesUsamOsMesmosComandos(): void
    {
        [$pt, $en] = [self::tarefas(), self::tarefas('tasks-en.json')];
        foreach (array_keys(self::TAREFAS_CORE) as $rotulo) {
            self::assertSame($pt[$rotulo], $en[$rotulo]);
        }
        self::assertSame(['./c2f', 'project:deploy'], $en['🗃️ Projects - Deploy Project']['args']);
        self::assertSame(['./c2f', 'project:deploy', '--project=${input:projectID}'], $en['🗃️ Projects - Deploy Project -> ID']['args']);
        self::assertSame(['process', 'process'], array_column([$en['🗃️ Projects - Deploy Project'], $en['🗃️ Projects - Deploy Project -> ID']], 'type'));
    }

    /** REQ-435: scripts de sincronização com projeto só pelo CLI, e nunca com a confirmação já embutida. */
    #[DataProvider('arquivosDeTarefas')]
    public function testTarefasDoVsCodeNaoChamamOsScriptsDeProjetoDiretamente(string $arquivo): void
    {
        $tarefas = self::tarefas($arquivo);
        foreach ($tarefas as $rotulo => $tarefa) {
            $texto = (string)json_encode($tarefa, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            self::assertDoesNotMatchRegularExpression('/(sync-core-to-project|synchronize-project|synchronize-manager|updates-manager-database|deploy-project(-v2)?|update-system)\.sh/', $texto, $rotulo);
            self::assertStringNotContainsString('--confirmar-remoto', $texto, $rotulo);
            foreach ($tarefa['dependsOn'] ?? [] as $dependencia) {
                self::assertArrayHasKey($dependencia, $tarefas, $rotulo);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function tarefasDeProjeto(): iterable
    {
        foreach (array_keys(self::TAREFAS) as $rotulo) {
            yield $rotulo => [$rotulo];
        }
    }

    #[DataProvider('tarefasDeProjeto')]
    public function testTarefaDoVsCodeRecusaRemotoEMantemOLocal(string $rotulo): void
    {
        $remoto = self::SSH + ['path' => 'projeto', 'local' => false];
        [$code, $text] = $this->executarTarefa($rotulo, $remoto);
        self::assertSame(1, $code, $text);
        $semId = !str_contains((string)json_encode(self::tarefas()[$rotulo]['args']), 'projectID');
        self::assertStringContainsString($semId ? 'tarefa com ID' : 'use --confirmar-remoto', $text);

        // O texto do campo é um argumento só: não vira opção nem outro comando.
        foreach ($semId ? [] : ['alvo --confirmar-remoto', 'alvo" --confirmar-remoto "', 'alvo; touch invadiu', 'alvo & echo x>invadiu', '$(touch invadiu)', "alvo'`touch invadiu`"] as $id) {
            [$code, $text] = $this->executarTarefa($rotulo, $remoto, $id);
            self::assertSame(1, $code, $text);
            self::assertStringContainsString('Identificador de alvo inválido', $text);
        }
        if (!$semId) {
            [$code, $text] = $this->executarTarefa($rotulo, $remoto, '');
            self::assertSame(1, $code, 'campo vazio não pode virar o projeto padrão: ' . $text);
        }
        self::assertSame([0, 0], [$this->chamadas('script'), $this->chamadas('ssh')]);
        self::assertFileDoesNotExist($this->root . '/invadiu');

        [$script, $args] = self::TAREFAS[$rotulo];
        $local = ['deploy_mode' => 'local', 'path' => 'projeto'] + (in_array($script, self::API, true) ? ['local' => true] : []);
        $escolhas = str_ends_with($args, ' ') ? ['Sim', 'Não'] : [''];
        foreach ($escolhas as $contents) {
            [$code, $text] = $this->executarTarefa($rotulo, $local, contents: $contents);
            self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
        }
        self::assertSame(
            array_map(static fn (string $contents): string => "{$script} {$args}{$contents}", $escolhas),
            file($this->root . '/chamou-script', FILE_IGNORE_NEW_LINES)
        );
    }

    /** REQ-437: sem alvo, o Core só alcança um `projectTarget` local; um projeto remoto é ignorado com o motivo. */
    public function testTarefasDoCoreNaoAlcancamProjetoPadraoRemoto(): void
    {
        foreach (self::TAREFAS_CORE as $rotulo => [$script, $args]) {
            foreach ([false, 'true'] as $local) {
                [$code, $text] = $this->executarTarefa($rotulo, self::SSH + ['path' => 'projeto', 'local' => $local]);
                self::assertSame(1, $code, $text);
                self::assertStringContainsString('servidor remoto exige --target=alvo --confirmar-remoto', $text);
                self::assertSame([0, 0], [$this->chamadas('script'), $this->chamadas('ssh')], $rotulo);
            }
            [$code, $text] = $this->executarTarefa($rotulo, self::SSH + ['path' => 'projeto', 'local' => true]);
            self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
            self::assertSame(["{$script} {$args}"], file($this->root . '/chamou-script', FILE_IGNORE_NEW_LINES));
            unlink($this->root . '/chamou-script');
        }
    }

    /** @return iterable<string, array{class-string, array<string, mixed>|null, string}> */
    public static function recusasPelaApi(): iterable
    {
        $http = ['path' => 'projeto', 'url' => 'https://alvo.invalid/', 'api' => ['access_token' => 'falso']];
        $casos = [
            'sem deploy_mode' => [$http + ['local' => false], 'não está marcado como local=true (https://alvo.invalid/)'],
            'deploy_mode local' => [$http + ['deploy_mode' => 'local'], 'não está marcado como local=true'],
            'deploy_mode docker' => [$http + ['deploy_mode' => 'docker', 'local' => false], 'não está marcado como local=true'],
            'ssh' => [self::SSH + $http + ['local' => false], 'não está marcado como local=true'],
            'local texto' => [$http + ['local' => 'true'], 'Só o booleano true vale'],
            'local número' => [$http + ['local' => 1], 'Só o booleano true vale'],
            'sem path' => [['local' => false], 'has no path_tests, target, or path'],
            'sem environment.json' => [null, 'environment.json not found'],
        ];
        foreach (array_keys(self::API) as $comando) {
            foreach ($casos as $nome => [$projeto, $mensagem]) {
                yield substr((string)strrchr($comando, '\\'), 1) . ' / ' . $nome => [$comando, $projeto, $mensagem];
            }
        }
    }

    /**
     * @param class-string $comando
     * @param array<string, mixed>|null $projeto
     */
    #[DataProvider('recusasPelaApi')]
    public function testPublicacaoPelaApiRecusaRemotoAntesDoScript(string $comando, ?array $projeto, string $mensagem): void
    {
        [$code, $text] = $this->executar($comando, $projeto, $comando === ProjectDeployCommand::class ? ['--contents=Não'] : []);

        self::assertSame(1, $code, $text);
        self::assertStringContainsString($mensagem, $text);
        self::assertStringContainsString('--confirmar-remoto', $text);
        self::assertSame([0, 0], [$this->chamadas('bash'), $this->chamadas('ssh')]);
        self::assertStringNotContainsString('Tempo total', $text);
    }

    /** Id inexistente ou que o shell alteraria; o segundo nem com a flag. */
    public function testPublicacaoPelaApiRecusaIdInexistenteOuInvalido(): void
    {
        foreach (array_keys(self::API) as $comando) {
            $local = ['path' => 'projeto', 'local' => true];
            [$code, $text] = $this->executar($comando, $local, [], 'outro', ['alvo' => $local]);
            self::assertSame(97, $code, 'controle: o id existente chega ao script');
            [$code, $text] = $this->executar($comando, null, [], 'ausente');
            self::assertSame(1, $code, $text);
            self::assertStringContainsString("Project 'ausente' not found", $text);

            [$code, $text] = $this->executar($comando, $local, ['--confirmar-remoto'], 'alvo!x');
            self::assertSame(1, $code, $text);
            self::assertStringContainsString('Identificador de alvo inválido', $text);
        }
        self::assertSame(count(self::API), $this->chamadas('bash'));
    }

    /**
     * REQ-437: o CLI real, por nome e alias. O script recebe o projeto autorizado sempre explícito e nunca a flag,
     * que ele não conhece.
     */
    public function testPublicacaoPelaApiComandosAliasesEProjetoPadrao(): void
    {
        $remoto = ['path' => 'projeto', 'local' => false, 'url' => 'https://alvo.invalid/'];
        $ambiente = static fn (mixed $padrao): array => [
            'devEnvironment' => ['projectTarget' => $padrao],
            'devProjects' => ['remoto' => $remoto, 'casa' => ['path' => 'projeto', 'local' => true]],
        ];
        $tarefa = self::tarefas()['🗃️ Projects - Deploy Current Project'];
        $c2f = fn (mixed $padrao, string ...$args): array => $this->executarCli([self::bashDaTarefa($tarefa), './c2f', ...$args], $ambiente($padrao));
        $recebidos = function (): array {
            $linhas = is_file($marca = $this->root . '/chamou-script') ? (array)file($marca, FILE_IGNORE_NEW_LINES) : [];
            @unlink($marca);
            return $linhas;
        };

        $casos = ['project:deploy' => 'deploy-project-v2', 'deploy' => 'deploy-project-v2', 'deploy:project' => 'deploy-project-v2',
            'project:update-system' => 'update-system', 'update:system' => 'update-system'];
        foreach ($casos as $nome => $script) {
            $fim = $script === 'deploy-project-v2' ? ' --contents Sim' : '';

            // Recusas: padrão remoto, id remoto, `--project` sem valor (não vira o padrão) e nenhum padrão.
            foreach ([['remoto', []], ['casa', ['remoto']], ['casa', ['--project=']], ['casa', ['--project', 'remoto']], [null, []], ['', []],
                // Padrão remoto exige o ID escrito, mesmo com a flag.
                ['remoto', ['--confirmar-remoto']],
                // Flag com valor não confirma.
                ['casa', ['remoto', '--confirmar-remoto=false']], ['casa', ['remoto', '--confirmar-remoto=nao']], ['casa', ['remoto', '--confirmar-remoto=']],
                // Erro de digitação não vira o projeto padrão, nem o local.
                ['remoto', ['--projeto=casa', '--confirmar-remoto']], ['remoto', ['-casa', '--confirmar-remoto']], ['casa', ['--projeto=remoto']],
                ['casa', ['-p', 'remoto', '--confirmar-remoto']], ['casa', ['casa', 'remoto']], ['casa', ['--project=casa', 'remoto']],
                ['casa', ['casa', '--confirmar-remotos']], ['casa', ['casa', '--']],
            ] as [$padrao, $args]) {
                [$code, $text] = $c2f($padrao, $nome, ...$args);
                self::assertSame(1, $code, $nome . ' ' . implode(' ', $args) . $text);
                self::assertSame([], $recebidos(), $text);
            }
            // Ajuda não publica nem consulta o destino.
            [$code, $text] = $c2f('remoto', $nome, '--help');
            self::assertSame([0, []], [$code, $recebidos()], $text);
            self::assertStringContainsString('--confirmar-remoto', $text);

            foreach ([
                ['casa', [], 'casa'], ['remoto', ['casa'], 'casa'], ['casa', ['remoto', '--confirmar-remoto'], 'remoto'],
                ['casa', ['--project=remoto', '--confirmar-remoto'], 'remoto'],
            ] as [$padrao, $args, $id]) {
                [$code, $text] = $c2f($padrao, $nome, ...$args);
                self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
                self::assertSame(["{$script} --project {$id}{$fim}"], $recebidos());
            }
        }

        [$code, $text] = $c2f('casa', 'deploy', 'remoto', '--contents=Não', '--confirmar-remoto');
        self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
        self::assertSame(['deploy-project-v2 --project remoto --contents Não'], $recebidos());
    }

    /** @return iterable<string, array{class-string, list<string>, string, array<string, mixed>}> */
    public static function confirmacoesComValor(): iterable
    {
        $remoto = self::SSH + ['path' => 'projeto', 'local' => false];
        $comandos = [
            [ProjectUpdateAllCommand::class, [], 'não está marcado', $remoto],
            ...array_map(static fn (string $etapa): array => [$etapa, [], 'não está marcado', $remoto], self::ETAPAS),
            [ProjectDeployCommand::class, [], 'não está marcado', $remoto],
            [ProjectUpdateSystemCommand::class, [], 'não está marcado', $remoto],
            [CssRebuildCommand::class, ['--project=alvo'], 'não está marcado', $remoto],
            [AssetsFontsCommand::class, ['--project=alvo'], 'não está marcado', $remoto],
            [AssetsPublishCommand::class, ['--project=alvo'], 'exige --confirmar-remoto', ['ssh_public_path' => '/srv/publico'] + $remoto],
            [AssetsPublishCommand::class, ['--project=alvo', '--instalado'], 'exige --confirmar-remoto', $remoto],
            [DbUpdateCommand::class, ['--target=alvo'], 'não está marcado', $remoto],
            [ManagerSyncFilesCommand::class, ['--target=alvo'], 'não está marcado', $remoto],
            [ManagerUpdateAllCommand::class, ['--target=alvo'], 'não está marcado', $remoto],
        ];
        foreach ($comandos as [$comando, $args, $mensagem, $projeto]) {
            yield substr((string)strrchr($comando, '\\'), 1) . ' ' . implode(' ', $args) => [$comando, $args, $mensagem, $projeto];
        }
    }

    /**
     * REQ-437: `--confirmar-remoto=false` não é confirmação em nenhum comando que alcança servidor.
     *
     * @param class-string $comando
     * @param list<string> $args
     * @param array<string, mixed> $projeto
     */
    #[DataProvider('confirmacoesComValor')]
    public function testConfirmacaoComValorNaoConfirma(string $comando, array $args, string $mensagem, array $projeto): void
    {
        touch($this->root . '/ai-workspace/en/scripts/dev-environment/synchronize-manager.sh');
        foreach (['=false', '=nao', '=', '=1'] as $valor) {
            // Alvo só pela opção quando o comando não aceita argumento solto.
            [$code, $text] = $this->executar($comando, $projeto, [...$args, '--confirmar-remoto' . $valor], comId: $args === []);
            self::assertSame(1, $code, $valor . $text);
            self::assertStringContainsString($mensagem, $text);
            self::assertSame([0, 0], [$this->chamadas('bash'), $this->chamadas('ssh')], $valor . $text);
        }
    }

    /** @return iterable<string, array{class-string, list<string>}> */
    public static function comandosComTrava(): iterable
    {
        foreach ([ProjectUpdateAllCommand::class, ...self::ETAPAS, ...array_keys(self::API), CssRebuildCommand::class, AssetsFontsCommand::class,
            AssetsPublishCommand::class, DbUpdateCommand::class, ManagerSyncFilesCommand::class, ManagerUpdateAllCommand::class] as $comando) {
            yield substr((string)strrchr($comando, '\\'), 1) => [$comando];
        }
    }

    /**
     * REQ-437: com o destino repetido o parse guarda só o último; ninguém sabe qual a pessoa queria.
     *
     * @param class-string $comando
     */
    #[DataProvider('comandosComTrava')]
    public function testDestinoRepetidoERecusado(string $comando): void
    {
        touch($this->root . '/ai-workspace/en/scripts/dev-environment/synchronize-manager.sh');
        $remoto = self::SSH + ['path' => 'projeto', 'local' => false];
        $casa = ['casa' => ['path' => 'projeto', 'local' => true]];
        foreach ([['--project=casa', '--project=alvo'], ['--project=alvo', '--project=casa'], ['--project=casa', '--confirmar-remoto']] as $flags) {
            [$code, $text] = $this->executar($comando, $remoto, [...$flags, '--confirmar-remoto'], outros: $casa, comId: false);
            self::assertSame(1, $code, $text);
            self::assertStringContainsString('Opção repetida: --', $text);
            self::assertSame([0, 0], [$this->chamadas('bash'), $this->chamadas('ssh')], $text);
        }
    }

    /**
     * REQ-437: o parse guarda `-confirmar-remoto` com o nome da flag; um traço só não confirma.
     *
     * @param class-string $comando
     */
    #[DataProvider('comandosComTrava')]
    public function testUmTracoNaoConfirma(string $comando): void
    {
        touch($this->root . '/ai-workspace/en/scripts/dev-environment/synchronize-manager.sh');
        $remoto = self::SSH + ['path' => 'projeto', 'local' => false];
        [$code, $text] = $this->executar($comando, $remoto, ['--project=alvo', '-confirmar-remoto'], comId: false);
        self::assertSame(1, $code, $text);
        self::assertMatchesRegularExpression('/Use dois traços: --confirmar-remoto|Opção desconhecida: -confirmar-remoto/', $text);
        self::assertSame([0, 0], [$this->chamadas('bash'), $this->chamadas('ssh')], $text);
        self::assertFalse(ProjectDestinationGuard::confirmed(new Input(['c2f', 'x', '-confirmar-remoto'])));
        self::assertTrue(ProjectDestinationGuard::confirmed(new Input(['c2f', 'x', '--confirmar-remoto'])));
    }

    /** REQ-437: o script do CSS tem trava própria (banco fora desta máquina) e recusa antes de conectar. */
    public function testScriptDeCssTambemNaoAceitaConfirmacaoComValor(): void
    {
        file_put_contents($this->root . '/falso.env', "DB_CONNECTION=mysqli\nDB_HOST=banco.invalid\nDB_DATABASE=x\n");
        foreach (['=nao', '=', '=1'] as $valor) {
            $saida = [];
            exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, CONN2FLOW_GESTOR_ROOT . '/controladores/agents/arquitetura/css-regenerar.php',
                '--gestor=' . $this->root . '/gestor', '--env=' . $this->root . '/falso.env', '--confirmar-remoto' . $valor])) . ' 2>&1', $saida, $code);
            self::assertSame(1, $code);
            self::assertStringContainsString("RECUSADO: 'banco.invalid'", implode("\n", $saida));
        }
    }
}

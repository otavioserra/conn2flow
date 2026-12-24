<?php

declare(strict_types=1);

use Conn2Flow\Cli\Commands\CssRebuildCommand;
use Conn2Flow\Cli\Commands\ProjectSyncCoreCommand;
use Conn2Flow\Cli\Commands\ProjectSyncDbCommand;
use Conn2Flow\Cli\Commands\ProjectSyncFilesCommand;
use Conn2Flow\Cli\Commands\ProjectSyncHooksCommand;
use Conn2Flow\Cli\Commands\ProjectUpdateAllCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\OutputInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-423 e REQ-434 — `project:update-all` e as etapas avulsas `project:sync-core|files|db|hooks` recusam destino SSH
 * não local sem `--confirmar-remoto`, antes de qualquer efeito.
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
        foreach (['projects/sync-core-to-project.sh', 'projects/synchronize-project.sh', 'projects/update-resource-data.sh', 'dev-environment/updates-manager-database.sh'] as $script) {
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
    private function executar(string $comando, ?array $projeto, array $flags = [], string $id = 'alvo', array $outros = []): array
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
        $code = (new $comando($this->root))->execute(new Input(array_merge(['c2f', 'comando', $id, '--no-wait'], $flags)), $output);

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
    ];

    /** @return array<string, array<string, mixed>> tarefas do VS Code por rótulo */
    private static function tarefas(): array
    {
        $json = json_decode((string)file_get_contents(CONN2FLOW_ROOT . '/.vscode/tasks.json'), true, 512, JSON_THROW_ON_ERROR);

        return array_column($json['tasks'], null, 'label');
    }

    /**
     * Executa a tarefa como o VS Code faz com `type: process` (lista de argumentos, sem shell), com o CLI real
     * numa raiz temporária. Os scripts de lá só registram os argumentos recebidos em `chamou-script`.
     *
     * @param array<string, mixed> $projeto
     * @return array{int, string}
     */
    private function executarTarefa(string $rotulo, array $projeto, string $id = 'alvo', string $contents = 'Sim'): array
    {
        // O Git Bash põe o próprio `bash` antes do falso; nos outros sistemas o falso precisa sair do PATH.
        @unlink($this->root . '/bin/bash');
        foreach (self::TAREFAS as [$script]) {
            $pasta = $script === 'updates-manager-database' ? 'dev-environment' : 'projects';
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
        file_put_contents($this->root . '/dev-environment/data/environment.json', (string)json_encode(['devProjects' => ['alvo' => $projeto]]));

        $tarefa = self::tarefas()[$rotulo];
        self::assertSame('process', $tarefa['type'], 'com shell, o texto digitado viraria comando');
        $programa = PHP_OS_FAMILY === 'Windows' ? $tarefa['windows']['command'] : $tarefa['command'];
        if (PHP_OS_FAMILY === 'Windows' && !is_file($programa)) {
            self::markTestSkipped('Exige o Git for Windows na pasta padrão.');
        }
        $args = str_replace(['${input:projectID}', '${input:contentsChoice}'], [$id, $contents], $tarefa['args']);
        $saida = $this->root . '/saida.txt';
        $processo = proc_open([$programa, ...$args], [['pipe', 'r'], ['file', $saida, 'w'], ['file', $saida, 'a']], $pipes, $this->root);
        self::assertIsResource($processo);
        fclose($pipes[0]);

        return [proc_close($processo), (string)file_get_contents($saida)];
    }

    /** REQ-435: scripts de sincronização com projeto só pelo CLI, e nunca com a confirmação já embutida. */
    public function testTarefasDoVsCodeNaoChamamOsScriptsDeProjetoDiretamente(): void
    {
        $tarefas = self::tarefas();
        foreach ($tarefas as $rotulo => $tarefa) {
            $texto = (string)json_encode($tarefa, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            self::assertDoesNotMatchRegularExpression('/(sync-core-to-project|synchronize-project)\.sh|updates-manager-database\.sh.*(--project|-p\b)/', $texto, $rotulo);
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
        self::assertStringContainsString('use --confirmar-remoto', $text);

        // O texto do campo é um argumento só: não vira opção nem outro comando.
        foreach (['alvo --confirmar-remoto', 'alvo" --confirmar-remoto "', 'alvo; touch invadiu', 'alvo & echo x>invadiu', '$(touch invadiu)', "alvo'`touch invadiu`"] as $id) {
            [$code, $text] = $this->executarTarefa($rotulo, $remoto, $id);
            self::assertSame(1, $code, $text);
            self::assertStringContainsString('Identificador de alvo inválido', $text);
        }
        self::assertSame([0, 0], [$this->chamadas('script'), $this->chamadas('ssh')]);
        self::assertFileDoesNotExist($this->root . '/invadiu');

        [$script, $args] = self::TAREFAS[$rotulo];
        $escolhas = str_ends_with($args, ' ') ? ['Sim', 'Não'] : [''];
        foreach ($escolhas as $contents) {
            [$code, $text] = $this->executarTarefa($rotulo, ['deploy_mode' => 'local', 'path' => 'projeto'], contents: $contents);
            self::assertSame(self::CHEGOU_AO_SCRIPT, $code, $text);
        }
        self::assertSame(
            array_map(static fn (string $contents): string => "{$script} {$args}{$contents}", $escolhas),
            file($this->root . '/chamou-script', FILE_IGNORE_NEW_LINES)
        );
    }
}

<?php

declare(strict_types=1);

use Conn2Flow\Cli\Commands\DbUpdateCommand;
use Conn2Flow\Cli\Commands\ManagerSyncFilesCommand;
use Conn2Flow\Cli\Commands\ManagerUpdateAllCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\CoreTransportResolver;
use Conn2Flow\Cli\Support\ProjectEnvironmentResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Transporte do pipeline do Core sem dependência de Docker (req-314 / BATCH-323). */
final class CoreTransportReq314Test extends TestCase
{
    private const SSH = ['deploy_mode' => 'ssh', 'ssh_host' => 'vm', 'ssh_user' => 'u', 'ssh_target_path' => '/home/x/gestor'];
    private const API = ['url' => 'https://x.local/', 'api' => ['access_token' => 't']];

    private string $root;

    public static function setUpBeforeClass(): void
    {
        spl_autoload_register(static function (string $class): void {
            if (str_starts_with($class, 'Conn2Flow\\Cli\\')) {
                $file = dirname(__DIR__, 3) . '/cli/src/' . str_replace('\\', '/', substr($class, 14)) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
            }
        });
    }

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f_req314_' . uniqid();
        mkdir($this->root . '/dev-environment/data', 0775, true);
    }

    protected function tearDown(): void
    {
        putenv('C2F_PROJECT_TRANSPORT');
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    /** @param array<string, mixed> $json */
    private function environment(array $json): void
    {
        file_put_contents($this->root . '/dev-environment/data/environment.json', (string)json_encode($json));
    }

    private function resolver(bool $docker = false): CoreTransportResolver
    {
        return new CoreTransportResolver($this->root, static fn (): bool => $docker);
    }

    /** @return array<string, array{array<string, mixed>, bool, string, string}> */
    public static function matrix(): array
    {
        $dockerPath = ['dockerPath' => '/var/www/sites/x/'];
        $keys = array_diff_key(self::SSH, ['deploy_mode' => 1]);

        return [
            'ssh declarado' => [self::SSH, false, 'auto', 'ssh'],
            'ssh só pelas chaves' => [$keys, false, 'auto', 'ssh'],
            'ssh vence docker e api' => [self::SSH + $dockerPath + self::API, true, 'auto', 'ssh'],
            'chaves ssh não atropelam modo local' => [['deploy_mode' => 'local'] + $keys, false, 'auto', 'none'],
            'docker ativo' => [$dockerPath + self::API, true, 'auto', 'docker'],
            'deploy_mode docker ativo' => [['deploy_mode' => 'docker'], true, 'auto', 'docker'],
            'docker parado cai na api' => [$dockerPath + self::API, false, 'auto', 'api'],
            'docker ativo sem dockerPath não vale' => [self::API, true, 'auto', 'api'],
            'só api' => [self::API, false, 'auto', 'api'],
            'api_token plano' => [['url' => 'https://x.local/', 'api_token' => 't'], false, 'auto', 'api'],
            'api sem token' => [['url' => 'https://x.local/'], false, 'auto', 'none'],
            'nada' => [[], false, 'auto', 'none'],
            'docker parado, sem api' => [$dockerPath, false, 'auto', 'none'],
            'api forçada sobre ssh' => [self::SSH + self::API, false, 'api', 'api'],
            'docker forçado e parado não troca de canal' => [self::SSH + $dockerPath + self::API, false, 'docker', 'none'],
            'ssh forçado sem ssh' => [self::API, true, 'ssh', 'none'],
        ];
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('matrix')]
    public function testMatrizDeTransporte(array $config, bool $docker, string $transport, string $expected): void
    {
        $this->environment(['devProjects' => ['alvo' => ['path' => $this->root, 'local' => true] + $config]]);
        $plan = $this->resolver($docker)->resolve('alvo', $transport);

        self::assertSame($expected, $plan['transport'], implode(' | ', $plan['reasons']));
        self::assertTrue($plan['explicit']);
        if ($expected === 'none') {
            self::assertNotEmpty($plan['reasons']);
        }
    }

    /** REQ-434: só o booleano `true` prova destino local, no alvo pedido, no `projectTarget` e no `devEnvironment`. */
    public function testLocalSoValeComoBooleano(): void
    {
        $core = CoreTransportResolver::CORE_TARGET;
        foreach (['true', 1, '1', null] as $local) {
            $this->environment([
                'devEnvironment' => ['source' => 'gestor', 'target' => $this->root, 'projectTarget' => 'alvo', 'local' => $local ?? false] + self::SSH,
                'devProjects' => ['alvo' => ['path' => $this->root, 'local' => $local] + self::SSH],
            ]);
            foreach (['alvo', $core] as $id) {
                try {
                    $this->resolver()->resolve($id);
                    self::fail("{$id} aceito com local=" . json_encode($local));
                } catch (RuntimeException $e) {
                    self::assertStringContainsString('--confirmar-remoto', $e->getMessage());
                }
            }
            // REQ-437: sem alvo, o próprio `devEnvironment` por SSH é recusado, em vez de ignorado depois do build.
            try {
                $this->resolver()->resolve();
                self::fail('padrão aceito com local=' . json_encode($local));
            } catch (RuntimeException $e) {
                self::assertStringContainsString('--target=__core__ --confirmar-remoto', $e->getMessage());
            }
            self::assertSame('ssh', $this->resolver()->resolve('alvo', 'auto', true)['transport']);
        }
    }

    /**
     * REQ-437: sem `local: true`, o `devEnvironment` por SSH ou API é remoto. Recusa antes de compilar, com as duas saídas.
     */
    public function testDevEnvironmentPorSshOuApiExigeLocalDeclarado(): void
    {
        $core = CoreTransportResolver::CORE_TARGET;
        $chaves = array_diff_key(self::SSH, ['deploy_mode' => 1]);
        $docker = ['dockerPath' => '/var/www/sites/x/'];
        foreach ([[self::SSH, 'ssh'], [$chaves, 'ssh'], [self::API, 'api'], [$docker + self::API, 'api']] as [$config, $canal]) {
            foreach ([[], ['local' => false], ['local' => 'true'], ['local' => 1]] as $local) {
                $this->environment(['devEnvironment' => ['source' => $this->root] + $local + $config]);
                foreach ([ManagerUpdateAllCommand::class, ManagerSyncFilesCommand::class, DbUpdateCommand::class] as $comando) {
                    foreach ([[], ["--target={$core}"]] as $flags) {
                        [$code, $text, $runs] = $this->pipeline($flags, $comando);
                        self::assertSame([1, []], [$code, $runs], $text);
                        self::assertStringContainsString('publica por ' . strtoupper($canal), $text);
                        self::assertStringContainsString('"local": true em devEnvironment', $text);
                        self::assertStringContainsString("--target={$core} --confirmar-remoto", $text);
                    }
                }
                self::assertSame($canal, $this->resolver()->resolve($core, 'auto', true)['transport']);
            }
            $this->environment(['devEnvironment' => ['source' => $this->root, 'local' => true] + $config]);
            foreach ([null, $core] as $alvo) {
                $plan = $this->resolver()->resolve($alvo);
                self::assertSame([$canal, $core], [$plan['transport'], $plan['target']]);
            }
        }
    }

    /** REQ-437: só com pasta ou Docker desta máquina, o `devEnvironment` sem a chave `local` funciona como antes. */
    public function testDevEnvironmentNestaMaquinaDispensaAChaveLocal(): void
    {
        $core = CoreTransportResolver::CORE_TARGET;
        $pasta = ['source' => $this->root, 'target' => $this->root, 'accessURL' => 'http://localhost/'];
        $docker = $pasta + ['dockerPath' => '/var/www/sites/x/'];

        $this->environment(['devEnvironment' => $docker]);
        foreach ([null, $core] as $alvo) {
            $plan = $this->resolver(true)->resolve($alvo);
            self::assertSame(['docker', $core], [$plan['transport'], $plan['target']]);
            self::assertSame('none', $this->resolver()->resolve($alvo)['transport']);
        }
        // Projeto padrão remoto (caso real): segue ignorado e o Core fica no Docker local.
        $this->environment([
            'devEnvironment' => $docker + ['projectTarget' => 'prod'],
            'devProjects' => ['prod' => ['path' => $this->root, 'local' => false] + self::SSH],
        ]);
        self::assertSame(['docker', $core], array_values(array_intersect_key($this->resolver(true)->resolve(), ['transport' => 1, 'target' => 1])));

        // Pasta, sem transporte: compila e termina com 0; `db:update` com deploy_mode=local chega ao script.
        $this->environment(['devEnvironment' => $pasta + ['deploy_mode' => 'local']]);
        [$code, $text, $runs] = $this->pipeline([]);
        self::assertSame([0, 1], [$code, count($runs)], $text);
        [, $text] = $this->pipeline([], DbUpdateCommand::class);
        self::assertStringNotContainsString('não está marcado', $text);
        self::assertStringNotContainsString('Nenhum transporte', $text);
    }

    public function testAlvoRemotoExplicitoExigeConfirmacao(): void
    {
        $this->environment(['devProjects' => ['prod' => ['path' => $this->root, 'local' => false] + self::API]]);
        self::assertSame('api', $this->resolver()->resolve('prod', 'auto', true)['transport']);
        $this->expectExceptionMessage('--confirmar-remoto');
        $this->resolver()->resolve('prod');
    }

    public function testProjectTargetRemotoNuncaEImplicito(): void
    {
        $this->environment([
            'devEnvironment' => ['projectTarget' => 'prod'],
            'devProjects' => ['prod' => ['path' => $this->root, 'local' => false] + self::API],
        ]);
        $plan = $this->resolver()->resolve();
        self::assertSame('none', $plan['transport']);
        self::assertStringContainsString("'prod' ignorado", implode(' | ', $plan['reasons']));
        self::assertStringContainsString('--target=prod --confirmar-remoto', implode(' | ', $plan['reasons']));
    }

    /** REQ-437: a confirmação não autoriza o alvo padrão, remoto ou local; ela exige o alvo escrito. */
    public function testConfirmacaoSemAlvoEscritoERecusada(): void
    {
        foreach ([false, 'true', true] as $local) {
            $this->environment([
                'devEnvironment' => ['projectTarget' => 'padrao', 'source' => $this->root] + self::SSH,
                'devProjects' => ['padrao' => ['path' => $this->root, 'local' => $local] + self::API],
            ]);
            try {
                $this->resolver()->resolve(null, 'auto', true);
                self::fail('aceito com local=' . json_encode($local));
            } catch (RuntimeException $e) {
                self::assertStringContainsString('--target=ID --confirmar-remoto', $e->getMessage());
            }
            // Controle: com o alvo escrito a mesma confirmação vale.
            self::assertSame('api', $this->resolver()->resolve('padrao', 'auto', true)['transport']);
        }
    }

    /**
     * REQ-437: destino escrito errado não termina no padrão, nem no local. Nada é compilado, nem há script chamado.
     */
    public function testAlvoMalEscritoNaoCaiNoPadrao(): void
    {
        $projetos = ['prod' => ['path' => $this->root, 'local' => false] + self::API, 'lab' => ['path' => $this->root, 'local' => true] + self::SSH];
        $casos = [
            [['--confirmar-remoto'], '--target=ID --confirmar-remoto'],
            [['--taget=prod', '--confirmar-remoto'], '--target=ID --confirmar-remoto'],
            [['--target=', '--confirmar-remoto'], '--target precisa de valor'],
            [['--target', '--confirmar-remoto'], '--target precisa de valor'],
            [['--target', 'prod', '--confirmar-remoto'], '--target precisa de valor'],
            [['--project=', '--confirmar-remoto'], '--project precisa de valor'],
            [['prod', '--confirmar-remoto'], "Argumento a mais: 'prod'"],
            [['prod'], "Argumento a mais: 'prod'"],
            [['--target=lab', '--target=prod', '--confirmar-remoto'], 'Opção repetida: --target'],
            [['--target=lab', '--project=prod', '--confirmar-remoto'], 'não os dois'],
            [['--target=prod', '-confirmar-remoto'], 'Use dois traços: --confirmar-remoto'],
            [['-target=prod', '--confirmar-remoto'], 'Use dois traços: --target'],
            [['--target=prod', '--confirmar-remoto', '--confirmar-remoto=nao'], 'Opção repetida: --confirmar-remoto'],
        ];
        foreach (['prod', 'lab'] as $padrao) {
            $this->environment(['devEnvironment' => ['projectTarget' => $padrao], 'devProjects' => $projetos]);
            foreach ([ManagerUpdateAllCommand::class, ManagerSyncFilesCommand::class, DbUpdateCommand::class] as $comando) {
                foreach ($casos as [$flags, $mensagem]) {
                    [$code, $text, $runs] = $this->pipeline($flags, $comando);
                    $caso = "{$comando} padrão {$padrao} " . implode(' ', $flags);
                    self::assertSame([1, []], [$code, $runs], $caso . $text);
                    self::assertStringContainsString($mensagem, $text, $caso);
                    self::assertStringNotContainsString('Transporte do Core', $text, $caso);
                }
            }
        }
    }

    /** REQ-437: sem a flag, um padrão remoto é ignorado com o comando certo na mensagem. */
    public function testPadraoRemotoSemFlagEnsinaOComando(): void
    {
        $this->environment(['devEnvironment' => ['projectTarget' => 'prod'], 'devProjects' => ['prod' => ['path' => $this->root, 'local' => false] + self::API]]);
        foreach ([ManagerSyncFilesCommand::class, DbUpdateCommand::class] as $comando) {
            [$code, $text] = $this->pipeline([], $comando);
            self::assertSame(1, $code, $text);
            self::assertStringContainsString('--target=prod --confirmar-remoto', $text);
        }
    }

    public function testProjectTargetLocalEConfiguracaoPropria(): void
    {
        $this->environment([
            'devEnvironment' => ['projectTarget' => 'lab', 'source' => $this->root, 'accessURL' => 'https://core.local/'] + self::SSH,
            'devProjects' => ['lab' => ['path' => $this->root, 'local' => true] + self::SSH],
        ]);
        self::assertSame('lab', $this->resolver()->resolve()['target']);

        // REQ-437: por SSH, a ausência de `local` deixou de valer como local; a configuração própria precisa declarar.
        $this->environment(['devEnvironment' => ['source' => $this->root, 'accessURL' => 'https://core.local/', 'local' => true] + self::SSH]);
        $plan = $this->resolver()->resolve();
        self::assertSame(['ssh', CoreTransportResolver::CORE_TARGET], [$plan['transport'], $plan['target']]);
        self::assertSame('core.local', $plan['project']['host']);
        self::assertSame('/home/x/gestor', $plan['project']['ssh']['path']);
    }

    public function testEntradasInvalidas(): void
    {
        $this->environment(['devProjects' => ['a' => ['path' => $this->root, 'local' => true]]]);
        foreach ([['a', 'ftp'], ['a;b', 'auto'], ['ausente', 'auto']] as [$target, $transport]) {
            try {
                $this->resolver()->resolve($target, $transport);
                self::fail("{$target}/{$transport} deveria ser recusado");
            } catch (RuntimeException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testTransporteEscolhidoValeParaOResolvedorDeProjetos(): void
    {
        $this->environment(['devProjects' => ['a' => ['path' => $this->root] + array_diff_key(self::SSH, ['deploy_mode' => 1])]]);
        self::assertNull((new ProjectEnvironmentResolver($this->root))->resolve('a')['ssh']);
        putenv('C2F_PROJECT_TRANSPORT=ssh');
        self::assertNotNull((new ProjectEnvironmentResolver($this->root))->resolve('a')['ssh']);
    }

    public function testArgumentosDaApi(): void
    {
        $input = new Input(['c2f', 'manager:update-all', '--tag=gestor-v3.0.21', '--dry-run', '--skip-css']);
        self::assertSame(
            ['c2f', 'update:core', 'lab', '--wait', '--tag=gestor-v3.0.21', '--dry-run', '--only-db'],
            DbUpdateCommand::apiUpdateArgv('lab', $input, ['--only-db'])
        );
    }

    /**
     * Pipeline de verdade com o compilador trocado por um script que grava os argumentos recebidos.
     *
     * @param list<string> $flags
     * @param class-string $comando
     * @return array{int, string, list<string>}
     */
    private function pipeline(array $flags, string $comando = ManagerUpdateAllCommand::class): array
    {
        foreach (['gestor/controladores/agents/arquitetura', 'gestor/bibliotecas', 'ai-workspace/en/scripts/dev-environment'] as $dir) {
            @mkdir($this->root . '/' . $dir, 0775, true);
        }
        file_put_contents(
            $this->root . '/gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php',
            '<?php file_put_contents(' . var_export($this->root . '/compilou', true) . ', json_encode(array_slice($argv, 1)) . "\n", FILE_APPEND);'
        );
        file_put_contents($this->root . '/ai-workspace/en/scripts/dev-environment/synchronize-manager.sh', "exit 97\n");
        file_put_contents($this->root . '/ai-workspace/en/scripts/dev-environment/updates-manager-database.sh', "exit 97\n");
        $output = new class implements OutputInterface {
            public string $text = '';
            public function write(string $message): void { $this->text .= $message; }
            public function writeln(string $message = ''): void { $this->text .= $message . "\n"; }
            public function success(string $message): void { $this->writeln('OK ' . $message); }
            public function info(string $message): void { $this->writeln($message); }
            public function warning(string $message): void { $this->writeln('AVISO ' . $message); }
            public function error(string $message): void { $this->writeln('ERRO ' . $message); }
            public function title(string $title): void { $this->writeln($title); }
            public function section(string $section): void { $this->writeln($section); }
            public function table(array $headers, array $rows): void {}
        };
        $command = new $comando($this->root);
        $command->dockerProbe = static fn (): bool => false;
        $code = $command->execute(new Input(array_merge(['c2f', 'manager:update-all'], $flags)), $output);
        $log = $this->root . '/compilou';

        return [$code, $output->text, is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : []];
    }

    public function testBuildOnlyNaoLeAlvoNemExigeEnvironment(): void
    {
        [$code, $text, $runs] = $this->pipeline(['--build-only', '--skip-css']);
        self::assertSame(0, $code, $text);
        self::assertSame(['["--skip-css"]'], $runs);
        self::assertStringNotContainsString('3/6', $text);
    }

    public function testBuildOnlyIgnoraAlvoRemoto(): void
    {
        $this->environment(['devProjects' => ['prod' => ['path' => $this->root, 'local' => false] + self::API]]);
        self::assertSame(0, $this->pipeline(['--build-only', '--target=prod'])[0]);
    }

    public function testSemTransporteConcluiOBuildEExplica(): void
    {
        $this->environment(['devEnvironment' => ['dockerPath' => '/var/www/sites/x/', 'source' => $this->root]]);
        [$code, $text, $runs] = $this->pipeline([]);
        self::assertSame(0, $code, $text);
        self::assertCount(1, $runs);
        self::assertStringContainsString('conn2flow-app não está ativo', $text);
        self::assertStringContainsString('--build-only', $text);
        self::assertStringNotContainsString('3/6', $text);
    }

    public function testAlvoExplicitoSemTransporteFalhaDepoisDoBuild(): void
    {
        $this->environment(['devProjects' => ['a' => ['path' => $this->root, 'local' => true]]]);
        [$code, , $runs] = $this->pipeline(['--target=a']);
        self::assertSame([1, 1], [$code, count($runs)]);
    }

    public function testAlvoRecusadoNaoCompilaNada(): void
    {
        $this->environment(['devProjects' => ['prod' => ['path' => $this->root, 'local' => false] + self::API]]);
        foreach ([['--target=prod'], ['--target'], ['--target=a', '--transport=ftp']] as $flags) {
            [$code, , $runs] = $this->pipeline($flags);
            self::assertSame([1, []], [$code, $runs], implode(' ', $flags));
        }
    }

    public function testDryRunForaDaApiERecusadoAntesDeExecutar(): void
    {
        $this->environment(['devProjects' => ['a' => ['path' => $this->root, 'local' => true] + self::SSH]]);
        [$code, $text, $runs] = $this->pipeline(['--target=a', '--dry-run']);
        self::assertSame([1, []], [$code, $runs]);
        self::assertStringContainsString('--dry-run', $text);
    }

    public function testAjudaDocumentaAsFlags(): void
    {
        foreach ([new ManagerUpdateAllCommand($this->root), new ManagerSyncFilesCommand($this->root), new DbUpdateCommand($this->root)] as $command) {
            foreach (['--target', '--transport', '--confirmar-remoto', '/_api/system/update'] as $text) {
                self::assertStringContainsString($text, $command->getHelp(), $command->getName());
            }
        }
        self::assertStringContainsString('--build-only', (new ManagerUpdateAllCommand($this->root))->getHelp());
    }

    /** @return array{int, string} */
    private static function bash(string $body): array
    {
        $bash = 'bash';
        if (PHP_OS_FAMILY === 'Windows') {
            $bash = 'C:/Program Files/Git/usr/bin/bash.exe';
            if (!is_file($bash)) {
                self::markTestSkipped('Git Bash não encontrado.');
            }
        }
        $process = proc_open([$bash, '--noprofile', '--norc'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
        fwrite($pipes[0], "export PATH=\"/usr/bin:/mingw64/bin:\$PATH\"\n. ai-workspace/en/scripts/lib/project-transport.sh\n" . $body);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);

        return [proc_close($process), $out];
    }

    /** @return array<string, array{string, string}> */
    public static function paths(): array
    {
        return [
            'barra' => ['C:/Users/a b/gestor/', '/c/Users/a b/gestor/'],
            'invertida' => ['C:\\Users\\a b\\gestor', '/c/Users/a b/gestor'],
            'mista, outro drive' => ['d:\\x/y', '/d/x/y'],
            'posix' => ['/home/x/gestor', '/home/x/gestor'],
            'relativo' => ['gestor/', 'gestor/'],
            'remoto' => ['u@host:/home/x', 'u@host:/home/x'],
            'vazio' => ['', ''],
        ];
    }

    #[DataProvider('paths')]
    public function testNormalizaCaminhosDoWindows(string $path, string $expected): void
    {
        [$code, $out] = self::bash("project_transport_local_path '{$path}'");
        self::assertSame([0, $expected], [$code, $out]);
    }

    public function testRsyncNuncaRecebeLetraDeDrive(): void
    {
        [$code, $out] = self::bash(
            "PT_RSYNC_CYGWIN=false\nrsync() { printf '%s\\n' \"\$@\"; }\n"
            . "project_transport_run_rsync rsync -av \"\$(project_transport_local_path 'C:/a/')\" \"\$(project_transport_local_path 'C:\\b')\"\n"
        );
        self::assertSame([0, "-av\n/c/a/\n/c/b\n"], [$code, $out]);
    }

    public function testTransporteForcadoNoShell(): void
    {
        $this->environment(['devEnvironment' => self::SSH, 'devProjects' => ['a' => self::SSH]]);
        $env = escapeshellarg($this->root . '/dev-environment/data/environment.json');
        $env = "'" . trim($env, "\"'") . "'";
        $run = static fn (string $prefix, string $id): string => "{$prefix} project_transport_resolve {$env} {$id}; printf '%s;' \"\$PT_MODE\" \"\$PT_REMOTE_PATH\"\n";
        [$code, $out] = self::bash(
            "command -v jq >/dev/null || exit 90\n_pt_resolve_ssh_bin() { :; }\n"
            . $run('', 'a') . $run('C2F_PROJECT_TRANSPORT=docker', 'a') . $run('', '__core__')
        );
        if ($code === 90) {
            self::markTestSkipped('jq não disponível.');
        }
        self::assertSame('ssh;/home/x/gestor;local;;ssh;/home/x/gestor;', $out);
    }

    public function testScriptsNaoExigemDocker(): void
    {
        $base = dirname(__DIR__, 3) . '/ai-workspace/en/scripts/dev-environment/';
        $sync = (string)file_get_contents($base . 'synchronize-manager.sh');
        self::assertStringNotContainsString("Error: 'dockerPath'", $sync);
        self::assertMatchesRegularExpression('/project_transport_docker_running; then\s+echo[^\n]+\s+MSYS_NO_PATHCONV=1 docker exec/', $sync);

        $db = (string)file_get_contents($base . 'updates-manager-database.sh');
        self::assertStringContainsString("EXECUTION_MODE=\"\"\n", str_replace("\r\n", "\n", $db));
        self::assertStringContainsString('"$EXECUTION_MODE" = "docker" ] && ! project_transport_docker_running', $db);
    }
}

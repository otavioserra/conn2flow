<?php

declare(strict_types=1);

use Conn2Flow\Cli\Commands\AuthCookieCommand;
use Conn2Flow\Cli\Commands\CssRebuildCommand;
use Conn2Flow\Cli\Commands\DbUpdateCommand;
use Conn2Flow\Cli\Commands\ProjectSyncCoreCommand;
use Conn2Flow\Cli\Commands\UpdateCoreCommand;
use Conn2Flow\Cli\Commands\UpdateResolveCommand;
use Conn2Flow\Cli\Commands\UpdateRollbackCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Support\MessageBuffer;
use Conn2Flow\Cli\Support\ProjectDestinationGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * BL-171 — `auth:cookie`, `update:core`, `update:rollback` e `update:resolve` recusam destino remoto sem o ID escrito e
 * `--confirmar-remoto`; `css:rebuild` não leva a flag a um Gestor que ninguém escolheu.
 *
 * Os comandos rodam sobre uma raiz temporária. Nada sai da máquina: os processos do `auth:cookie` são gravados em vez de
 * executados, `ssh` e `bash` são falsos no PATH e a API é uma porta desta máquina que o teste vigia.
 */
final class TravaRemotaBl171Test extends TestCase
{
    private const SSH = ['deploy_mode' => 'ssh', 'ssh_host' => 'vm.invalid', 'ssh_user' => 'u', 'ssh_target_path' => '/srv/gestor'];

    /** Comando => argumentos depois do ID. */
    private const COMANDOS = [
        AuthCookieCommand::class => [],
        UpdateCoreCommand::class => ['--tag=gestor-v1'],
        UpdateRollbackCommand::class => ['--snapshot=exec-12'],
        UpdateResolveCommand::class => ['--id=7', '--acao=manter'],
    ];

    private string $root;
    private string $path;
    /** @var resource */
    private $porta;
    private string $url;
    /** @var list<list<string>> */
    private array $processos = [];

    public static function setUpBeforeClass(): void
    {
        spl_autoload_register(static function (string $class): void {
            $file = CONN2FLOW_ROOT . '/cli/src/' . str_replace('\\', '/', substr($class, 14)) . '.php';
            if (str_starts_with($class, 'Conn2Flow\\Cli\\') && is_file($file)) {
                require_once $file;
            }
        });
    }

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f_bl171_' . bin2hex(random_bytes(6));
        foreach (['bin', 'projeto', 'dev-environment/data', 'cli/scripts', 'gestor/controladores/agents/arquitetura'] as $pasta) {
            mkdir($this->root . '/' . $pasta, 0775, true);
        }
        touch($this->root . '/projeto/config.php');
        touch($this->root . '/gestor/config.php');
        touch($this->root . '/cli/scripts/auth-cookie-generator.php');
        // Só registra os argumentos que chegariam ao script real.
        file_put_contents(
            $this->root . '/gestor/controladores/agents/arquitetura/css-regenerar.php',
            '<?php file_put_contents(' . var_export($this->root . '/css', true) . ', implode(" ", array_slice($argv, 1)) . "\n", FILE_APPEND);'
        );
        foreach (['ssh', 'scp', 'curl', 'bash', 'docker'] as $nome) {
            $marca = $this->root . '/chamou';
            if (PHP_OS_FAMILY === 'Windows') {
                file_put_contents("{$this->root}/bin/{$nome}.bat", "@echo off\r\n>>\"" . str_replace('/', '\\', $marca) . "\" echo {$nome}\r\nexit /b 97\r\n");
            } else {
                file_put_contents("{$this->root}/bin/{$nome}", "#!/bin/sh\necho {$nome} >> '{$marca}'\nexit 97\n");
                chmod("{$this->root}/bin/{$nome}", 0755);
            }
        }
        $this->path = (string)getenv('PATH');
        putenv('PATH=' . $this->root . '/bin' . PATH_SEPARATOR . $this->path);
        $this->porta = stream_socket_server('tcp://127.0.0.1:0');
        $this->url = 'http://' . stream_socket_get_name($this->porta, false) . '/';
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->path);
        is_resource($this->porta) && fclose($this->porta);
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($itens as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    /** @return array<string, mixed> */
    private function projeto(mixed $local, array $mais = []): array
    {
        return $mais + ['path' => 'projeto', 'url' => $this->url, 'api' => ['access_token' => 'c2f_pat_falso'], 'local' => $local];
    }

    /**
     * @param class-string $comando
     * @param list<string> $args
     * @param array<string, array<string, mixed>> $projetos
     * @return array{int, string}
     */
    private function executar(string $comando, array $args, array $projetos, ?string $padrao = null): array
    {
        file_put_contents($this->root . '/dev-environment/data/environment.json', (string)json_encode([
            'devEnvironment' => ['projectTarget' => $padrao], 'devProjects' => $projetos,
        ]));
        $output = new MessageBuffer();
        $objeto = $comando === AuthCookieCommand::class
            ? new AuthCookieCommand($this->root, function (array $processo): array {
                $this->processos[] = $processo;
                return ['code' => 1, 'stdout' => '', 'stderr' => 'falso'];
            })
            : new $comando($this->root);
        $code = $objeto->execute(new Input(['c2f', 'comando', ...$args]), $output);

        return [$code, $output->text()];
    }

    private function assertNadaSaiu(string $contexto): void
    {
        self::assertSame([], $this->processos, $contexto);
        self::assertFileDoesNotExist($this->root . '/chamou', $contexto);
        self::assertFileDoesNotExist($this->root . '/css', $contexto);
        self::assertFalse(@stream_socket_accept($this->porta, 0), 'conexão aberta: ' . $contexto);
        self::assertDirectoryDoesNotExist($this->root . '/temp', $contexto);
    }

    /** @return iterable<string, array{class-string, list<string>}> */
    public static function comandos(): iterable
    {
        foreach (self::COMANDOS as $comando => $args) {
            yield substr((string)strrchr($comando, '\\'), 1) => [$comando, $args];
        }
    }

    /**
     * @param class-string $comando
     * @param list<string> $args
     */
    #[DataProvider('comandos')]
    public function testRemotoERecusadoAntesDeQualquerConexao(string $comando, array $args): void
    {
        $https = $this->projeto(false);
        $casos = [
            'sem flag, API' => [['--project=alvo'], $https, 'não está marcado como local=true'],
            'sem flag, SSH' => [['--project=alvo'], $this->projeto(false, self::SSH), 'não está marcado como local=true'],
            'local ausente' => [['--project=alvo'], array_diff_key($https, ['local' => 1]), 'não está marcado como local=true'],
            'local texto' => [['--project=alvo'], $this->projeto('true', self::SSH), 'Só o booleano true vale'],
            'local número' => [['--project=alvo'], $this->projeto(1), 'Só o booleano true vale'],
            'flag =false' => [['--project=alvo', '--confirmar-remoto=false'], $https, 'não recebe valor'],
            'flag vazia' => [['--project=alvo', '--confirmar-remoto='], $https, 'não recebe valor'],
            'um traço' => [['--project=alvo', '-confirmar-remoto'], $https, 'Opção desconhecida'],
            'opção errada' => [['--project=alvo', '--confirmar-remotos'], $https, 'Opção desconhecida'],
            'destino repetido' => [['--project=alvo', '--project=casa', '--confirmar-remoto'], $https, 'Opção repetida'],
            'id inexistente' => [['--project=ausente', '--confirmar-remoto'], $https, "Project 'ausente' not found"],
            'id inválido' => [['--project=alvo!x', '--confirmar-remoto'], $https, 'Identificador de alvo inválido'],
            'sem path' => [['--project=alvo', '--confirmar-remoto'], ['local' => false], 'has no path_tests'],
            'argumento a mais' => [['--project=alvo', 'casa', '--confirmar-remoto'], $https, 'Argumento a mais'],
        ];
        foreach ($casos as $nome => [$destino, $projeto, $mensagem]) {
            [$code, $texto] = $this->executar($comando, [...$destino, ...$args], ['alvo' => $projeto, 'casa' => $this->projeto(true)]);
            self::assertSame(1, $code, $nome . ': ' . $texto);
            self::assertStringContainsString($mensagem, $texto, $nome);
            $this->assertNadaSaiu($nome);
        }
    }

    /**
     * Sem o ID, nem o projeto padrão nem a flag servem de destino.
     *
     * @param class-string $comando
     * @param list<string> $args
     */
    #[DataProvider('comandos')]
    public function testSemIdNaoUsaOProjetoPadrao(string $comando, array $args): void
    {
        foreach ([false, true] as $local) {
            [$code, $texto] = $this->executar($comando, [...$args, '--confirmar-remoto'], ['alvo' => $this->projeto($local, self::SSH)], 'alvo');
            self::assertSame(1, $code, $texto);
            $this->assertNadaSaiu($texto);
        }
        [$code, $texto] = $this->executar($comando, [...$args, '--projeto=alvo'], ['alvo' => $this->projeto(true)], 'alvo');
        self::assertSame(1, $code, $texto);
        $this->assertNadaSaiu($texto);
    }

    /**
     * @param class-string $comando
     * @param list<string> $args
     */
    #[DataProvider('comandos')]
    public function testLocalDispensaAFlagERemotoPassaComIdEFlag(string $comando, array $args): void
    {
        // Porta fechada: a API responde "sem resposta" na hora, o que prova que o comando chegou à rede.
        $fechada = $this->url;
        fclose($this->porta);
        foreach ([[true, []], [false, ['--confirmar-remoto']]] as [$local, $flag]) {
            foreach ([['url' => $fechada], self::SSH + ['url' => $fechada]] as $modo) {
                $this->processos = [];
                @unlink($this->root . '/chamou');
                [, $texto] = $this->executar($comando, ['--project=alvo', ...$args, ...$flag], ['alvo' => $this->projeto($local, $modo)]);
                $ssh = isset($modo['deploy_mode']);
                if ($comando === AuthCookieCommand::class) {
                    self::assertSame($ssh ? 'scp' : PHP_BINARY, $this->processos[0][0] ?? null, $texto);
                } elseif ($comando === UpdateRollbackCommand::class && $ssh) {
                    self::assertSame('ssh', trim((string)file_get_contents($this->root . '/chamou')), $texto);
                } else {
                    self::assertStringContainsString('sem resposta da API', $texto);
                }
            }
        }
    }

    /** A extensão do VS Code lê uma linha JSON também na recusa. */
    public function testRecusaComJsonContinuaSendoUmaLinhaJson(): void
    {
        foreach ([UpdateCoreCommand::class, UpdateResolveCommand::class] as $comando) {
            [$code, $texto] = $this->executar($comando, ['alvo', ...($comando === UpdateResolveCommand::class ? ['7', '--acao=manter'] : []), '--json'], ['alvo' => $this->projeto(false)]);
            $dados = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
            self::assertSame([1, false], [$code, $dados['ok']]);
            self::assertStringContainsString('use --confirmar-remoto', $dados['erro']);
            $this->assertNadaSaiu($texto);
        }
    }

    /** As formas documentadas continuam: `<projeto> <snapshot>`, `--project=ID <snapshot>` e `<projeto> <choque>`. */
    public function testArgumentosPosicionais(): void
    {
        foreach ([['alvo', 'exec-12'], ['--project=alvo', 'exec-12'], ['alvo', '--snapshot=exec-12']] as $args) {
            [$code, $texto] = $this->executar(UpdateRollbackCommand::class, [...$args, '--dry-run'], ['alvo' => $this->projeto(true)]);
            self::assertSame(0, $code, $texto);
            self::assertStringContainsString('"snapshot":"exec-12"', $texto);
        }
        [$code, $texto] = $this->executar(UpdateRollbackCommand::class, ['alvo', 'exec-12', '--dry-run'], ['alvo' => $this->projeto(false)]);
        self::assertSame(1, $code, $texto);
        $this->assertNadaSaiu($texto);
    }

    /** Consultar também exige a flag: `--status=` sem valor dispara a atualização. */
    public function testConsultasDoUpdateCoreTemAMesmaTrava(): void
    {
        foreach (['--runs', '--status=run-1', '--status='] as $consulta) {
            [$code, $texto] = $this->executar(UpdateCoreCommand::class, ['alvo', $consulta], ['alvo' => $this->projeto(false)]);
            self::assertSame(1, $code, $texto);
            $this->assertNadaSaiu($consulta);
        }
    }

    /** O pipeline do Core pela API repassa a confirmação já dada, e só quando ela foi dada. */
    public function testPipelineDoCoreRepassaAConfirmacao(): void
    {
        $argv = static fn (string ...$flags): array => DbUpdateCommand::apiUpdateArgv('alvo', new Input(['c2f', 'manager:update-all', ...$flags]));
        self::assertContains('--confirmar-remoto', $argv('--target=alvo', '--confirmar-remoto'));
        self::assertNotContains('--confirmar-remoto', $argv('--target=alvo'));
        self::assertNotContains('--confirmar-remoto', $argv('--target=alvo', '--confirmar-remoto=nao'));
    }

    public function testCssRebuildNaoLevaAFlagAUmGestorQueNinguemEscolheu(): void
    {
        file_put_contents($this->root . '/falso.env', "DB_HOST=banco.invalid\n");
        $projetos = ['alvo' => $this->projeto(true), 'remoto' => $this->projeto(false)];
        foreach ([[], ['--gestor=' . $this->root . '/gestor', '--env=' . $this->root . '/falso.env'], ['--project=remoto', '--gestor=' . $this->root . '/gestor'],
            ['--projeto=remoto'], ['remoto']] as $args) {
            foreach (['--confirmar-remoto', '--confirmar-remoto=nao'] as $flag) {
                [$code, $texto] = $this->executar(CssRebuildCommand::class, [...$args, $flag], $projetos, 'alvo');
                self::assertSame(1, $code, $texto);
                self::assertStringContainsString('exige o projeto escrito', $texto);
                $this->assertNadaSaiu(implode(' ', $args));
            }
        }
        // Os usos legítimos seguem: Gestor local sem a flag, e projeto escrito com ela.
        self::assertSame(0, $this->executar(CssRebuildCommand::class, [], $projetos)[0]);
        self::assertSame(0, $this->executar(CssRebuildCommand::class, ['--project=remoto', '--confirmar-remoto'], $projetos)[0]);
        [$semProjeto, $comProjeto] = file($this->root . '/css', FILE_IGNORE_NEW_LINES);
        self::assertStringNotContainsString('--confirmar-remoto', $semProjeto);
        self::assertStringEndsWith('--confirmar-remoto', $comProjeto);
    }

    /** O comando repassa a confirmação ao gerador, na linha de quem o executa, e só quando ela foi dada. */
    public function testAuthCookieRepassaAConfirmacaoAoGerador(): void
    {
        foreach ([[], self::SSH] as $modo) {
            foreach ([[true, []], [true, ['--confirmar-remoto']], [false, ['--confirmar-remoto']]] as [$local, $flag]) {
                file_put_contents($this->root . '/dev-environment/data/environment.json', (string)json_encode(['devProjects' => ['alvo' => $this->projeto($local, $modo)]]));
                $chamadas = [];
                $comando = new AuthCookieCommand($this->root, static function (array $processo) use (&$chamadas): array {
                    $chamadas[] = implode(' ', $processo);
                    return ['code' => $processo[0] === 'scp' ? 0 : 1, 'stdout' => '', 'stderr' => ''];
                });
                $comando->execute(new Input(['c2f', 'auth:cookie', '--project=alvo', ...$flag]), new MessageBuffer());
                $gerador = array_values(array_filter($chamadas, static fn (string $linha): bool => str_contains($linha, '--result=')));
                self::assertCount(1, $gerador, implode("\n", $chamadas));
                self::assertSame($flag !== [], str_contains($gerador[0], ' --confirmar-remoto'), $gerador[0]);
            }
        }
    }

    /** O gerador real, sobre um Gestor falso: `.env` que aponta para o banco de outra máquina para antes de conectar. */
    public function testGeradorRecusaBancoDeOutraMaquina(): void
    {
        mkdir($this->root . '/projeto/bibliotecas');
        file_put_contents($this->root . '/projeto/bibliotecas/banco.php', '<?php function banco_select($a) {} function banco_conectar() { touch('
            . var_export($this->root . '/conectou', true) . '); throw new RuntimeException("parou na conexão"); }');
        $gerar = function (string $tipo, string $banco, string ...$flags): array {
            @unlink($this->root . '/conectou');
            file_put_contents($this->root . '/projeto/config.php', '<?php $_BANCO = ' . var_export(['tipo' => $tipo, 'host' => $banco], true) . ';');
            $processo = proc_open([PHP_BINARY, CONN2FLOW_ROOT . '/cli/scripts/auth-cookie-generator.php', '--gestor=' . $this->root . '/projeto',
                '--result=' . $this->root . '/resultado', ...$flags], [2 => ['pipe', 'w']], $pipes);
            $erro = (string)stream_get_contents($pipes[2]);
            self::assertSame(1, proc_close($processo), $erro);
            self::assertFileDoesNotExist($this->root . '/resultado');

            return [is_file($this->root . '/conectou'), str_contains($erro, 'RECUSADO')];
        };
        foreach (['banco.invalid', '10.0.0.9', 'localhost.exemplo.invalid', 'p:127.0.0.1', ''] as $externo) {
            foreach ([[], ['--confirmar-remoto=nao'], ['--confirmar-remoto=false'], ['--confirmar-remoto='], ['-confirmar-remoto']] as $flags) {
                self::assertSame([false, true], $gerar('mysqli', $externo, ...$flags), $externo . ' ' . implode(' ', $flags));
            }
            self::assertSame([true, false], $gerar('mysqli', $externo, '--confirmar-remoto'), $externo);
        }
        foreach (['localhost', '127.0.0.1', '::1', 'mysql', 'db', 'MariaDB'] as $local) {
            self::assertSame([true, false], $gerar('mysqli', $local), $local);
        }
        self::assertSame([true, false], $gerar('sqlite', 'banco.invalid'));
    }

    /** Antes a flag deixava passar um ID que não existe, e cabia ao script recusar. */
    public function testIdInexistenteComAFlagERecusadoNaGuarda(): void
    {
        foreach ([false, true] as $viaApi) {
            $output = new MessageBuffer();
            file_put_contents($this->root . '/dev-environment/data/environment.json', '{"devProjects":{}}');
            self::assertNull(ProjectDestinationGuard::authorize($this->root, 'ausente', new Input(['c2f', 'x', 'ausente', '--confirmar-remoto']), $output, $viaApi));
            self::assertStringContainsString("Project 'ausente' not found", $output->text());
        }
        [$code, $texto] = $this->executar(ProjectSyncCoreCommand::class, ['ausente', '--confirmar-remoto'], []);
        self::assertSame(1, $code, $texto);
        $this->assertNadaSaiu($texto);
    }
}

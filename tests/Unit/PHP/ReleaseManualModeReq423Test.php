<?php

declare(strict_types=1);

use Conn2Flow\Cli\Commands\InstallerReleaseCommand;
use Conn2Flow\Cli\Commands\ManagerReleaseCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\OutputInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O modo manual de release chega íntegro ao script ou o comando recusa antes de executá-lo (REQ-423).
 * O script é um consumidor falso em pasta temporária: só grava os argumentos recebidos, separados por NUL.
 */
final class ReleaseManualModeReq423Test extends TestCase
{
    private const COMMANDS = [
        'manager:release' => [ManagerReleaseCommand::class, 'release.sh'],
        'installer:release' => [InstallerReleaseCommand::class, 'release-installer.sh'],
    ];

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
        // Espaço e acento no caminho: o script também precisa ser encontrado.
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f req423 ção ' . uniqid();
        $scripts = $this->root . '/ai-workspace/en/scripts/releases';
        mkdir($scripts, 0775, true);
        foreach (self::COMMANDS as [, $name]) {
            file_put_contents("{$scripts}/{$name}", "#!/bin/bash\nprintf '%s\\0' \"\$@\" > received.bin\nexit 7\n");
        }
    }

    protected function tearDown(): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    /** @return list<string>|null Argumentos recebidos pelo script, ou null se ele não foi executado. */
    private function received(): ?array
    {
        $file = $this->root . '/received.bin';

        return is_file($file) ? array_slice(explode("\0", (string)file_get_contents($file)), 0, -1) : null;
    }

    /** @param list<string> $arguments */
    private function execute(string $name, array $arguments): int
    {
        $class = self::COMMANDS[$name][0];

        return (new $class($this->root))->execute(
            new Input(array_merge(['c2f.php', $name], $arguments)),
            $this->createStub(OutputInterface::class)
        );
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function intactArguments(): iterable
    {
        $messages = [
            'LF' => "fix: a\n\n- item b\n",
            'CRLF' => "fix: a\r\n- item b",
            'aspas' => 'diz "oi" e \'tchau\' "',
            'Unicode' => 'correção “日本” 🚀',
            'percentual e exclamação' => '100% %PATH% !PATH! ^ & | > x',
            'barras' => '/a \\\\srv\\b\\\\c \\" C:\\dir\\',
            'expansões do bash' => '* @x $HOME `id` =41 \\x41',
        ];
        foreach (array_keys(self::COMMANDS) as $name) {
            foreach ($messages as $case => $message) {
                yield "{$name}: {$case}" => [$name, ['patch', $message, $message, 'manual']];
            }
        }
    }

    /** @param list<string> $arguments */
    #[DataProvider('intactArguments')]
    public function testArgumentsReachTheScriptIntact(string $name, array $arguments): void
    {
        self::assertSame(7, $this->execute($name, $arguments));
        self::assertSame($arguments, $this->received());
    }

    #[DataProvider('commandNames')]
    public function testOmittedModeIsStillAutomatic(string $name): void
    {
        self::assertSame(7, $this->execute($name, ['minor', 'tag', 'commit']));
        self::assertSame(['minor', 'tag', 'commit', 'automatic'], $this->received());
    }

    /** @return iterable<string, array{string}> */
    public static function commandNames(): iterable
    {
        foreach (array_keys(self::COMMANDS) as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function refusedArguments(): iterable
    {
        $cases = [
            'modo vazio' => ['patch', 'tag', 'commit', ''],
            'modo inválido' => ['patch', 'tag', 'commit', 'Manual'],
            'argumento excedente' => ['patch', 'tag', 'commit', 'manual', 'x'],
            'mensagem vazia descartada pelo PowerShell' => ['patch', 'tag', 'manual'],
            'mensagem lida como opção' => ['patch', '- item', 'commit', 'manual'],
            'modo passado como opção' => ['patch', 'tag', 'commit', '--mode=manual'],
            'mensagem maior que a linha de comando' => ['patch', 'tag', str_repeat('mensagem ', 300000), 'manual'],
        ];
        foreach (array_keys(self::COMMANDS) as $name) {
            foreach ($cases as $case => $arguments) {
                yield "{$name}: {$case}" => [$name, $arguments];
            }
        }
    }

    /** @param list<string> $arguments */
    #[DataProvider('refusedArguments')]
    public function testLostOrInvalidModeIsRefusedBeforeTheScript(string $name, array $arguments): void
    {
        self::assertNotSame(0, $this->execute($name, $arguments));
        self::assertNull($this->received());
    }

    /**
     * Caminho completo pelos wrappers reais. Cada caso é uma linha do PowerShell 5.1 (`& .\c2f...`) ou uma linha
     * de comando passada direto ao Windows. Esperado: os argumentos no script, ou null se o comando recusa.
     *
     * @return iterable<string, array{string, list<string>|null}>
     */
    public static function wrapperCommandLines(): iterable
    {
        $omitted = ['patch', 'tag', 'fix a', 'automatic'];

        yield 'bat: LF sem aspas' => ["{bat} manager:release patch tag fix:a\nb manual", null];
        yield 'bat: LF entre aspas da mensagem' => ["& .\\c2f.bat manager:release patch tag 'a \"b\nc\" d' manual", null];
        yield 'cmd: modo vazio' => ["& .\\c2f.cmd manager:release patch tag commit ''", null];
        yield 'ps1: aspas perdidas' => ["& .\\c2f.ps1 manager:release patch tag 'diz \"oi\" b' manual", null];
        yield 'bat: %VAR% expandida' => ["& .\\c2f.bat manager:release patch tag 'x %OS% y' manual", null];
        yield 'bat: & sem aspas' => ["& .\\c2f.bat manager:release patch tag 'a&rem' manual", null];

        yield '.bat intermediário: LF' => ["{meio} patch tag fix:a\nb manual", null];
        yield '.bat intermediário: modo vazio' => ["& .\\meio.bat patch tag commit ''", null];
        yield '.bat intermediário: omissão' => ["& .\\meio.bat patch tag 'fix a'", $omitted];

        yield 'ps1: LF e %VAR% íntegros' => ["& .\\c2f.ps1 manager:release patch tag 'a\nb %OS%' manual", ['patch', 'tag', "a\nb %OS%", 'manual']];
        yield 'bat: aspas escapadas íntegras' => ['{bat} manager:release "patch" tag "diz \\"oi\\" 100% b" manual', ['patch', 'tag', 'diz "oi" 100% b', 'manual']];

        yield 'bat: omissão' => ["& .\\c2f.bat manager:release patch tag 'fix a'", $omitted];
        yield 'cmd: omissão' => ["& .\\c2f.cmd manager:release patch tag 'fix a'", $omitted];
        yield 'ps1: omissão' => ["& .\\c2f.ps1 manager:release patch tag 'fix a'", $omitted];
        yield 'cmd /c com redirecionamento: omissão' => ['cmd.exe /d /s /c ".\\c2f.bat manager:release patch tag "fix a" > NUL"', $omitted];
    }

    /** @param list<string>|null $expected */
    #[DataProvider('wrapperCommandLines')]
    public function testWrappersPreserveOrRefuse(string $commandLine, ?array $expected): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('Wrappers do Windows.');
        }
        $repository = dirname(__DIR__, 3);
        foreach (['c2f.bat', 'c2f.cmd', 'c2f.ps1'] as $wrapper) {
            copy("{$repository}/{$wrapper}", "{$this->root}/{$wrapper}");
        }
        file_put_contents($this->root . '/meio.bat', "@call \"%~dp0c2f.bat\" manager:release %*\r\n");
        mkdir($this->root . '/cli');
        file_put_contents($this->root . '/cli/c2f.php', '<?php
            spl_autoload_register(static function (string $c): void {
                require ' . var_export($repository . '/cli/src/', true) . ' . str_replace("\\\\", "/", substr($c, 14)) . ".php";
            });
            exit((new Conn2Flow\Cli\Console\Application(dirname(__DIR__)))->run($argv));');
        if (str_starts_with($commandLine, '&')) {
            file_put_contents($this->root . '/t.ps1', $commandLine . "\nexit \$LASTEXITCODE\n");
            $commandLine = 'powershell.exe -NoProfile -ExecutionPolicy Bypass -File t.ps1';
        }

        $process = proc_open(
            preg_replace_callback(
                '/^\{(bat|meio)\}/',
                fn (array $m): string => '"' . str_replace('/', '\\', $this->root) . ($m[1] === 'bat' ? '\\c2f.bat"' : '\\meio.bat"'),
                $commandLine
            ),
            [0 => ['file', 'NUL', 'r'], 1 => ['file', $this->root . '/saida.txt', 'w'], 2 => ['redirect', 1]],
            $pipes,
            $this->root,
            null,
            ['bypass_shell' => true]
        );
        self::assertIsResource($process);
        $code = proc_close($process);
        $output = (string)file_get_contents($this->root . '/saida.txt');

        self::assertSame($expected, $this->received(), $output);
        if ($expected === null) {
            // Sem conferir o código: depois de um `&`, ele é o do comando seguinte.
            self::assertMatchesRegularExpression('/The shell cut or changed the arguments|Could not verify that the omitted mode/', $output);
        } else {
            self::assertSame(7, $code, $output);
        }
    }

    /** Instalação padrão do Git: só `Git\cmd` no PATH, com o bash do WSL antes dele. */
    public function testGitBashIsFoundBesideGitAndWslIsIgnored(): void
    {
        $git = getenv('ProgramFiles') . '\\Git';
        if (PHP_OS_FAMILY !== 'Windows' || !is_file($git . '\\cmd\\git.exe')) {
            self::markTestSkipped('Exige o Git for Windows na pasta padrão.');
        }
        mkdir($this->root . '/WindowsApps');
        file_put_contents($this->root . '/WindowsApps/bash.exe', '');
        $path = (string)getenv('PATH');
        try {
            putenv("PATH={$this->root}/WindowsApps;{$git}\\cmd");
            self::assertSame(7, $this->execute('manager:release', ['patch', 'tag', "a\nb", 'manual']));
            self::assertSame(['patch', 'tag', "a\nb", 'manual'], $this->received());
        } finally {
            putenv("PATH={$path}");
        }
    }
}

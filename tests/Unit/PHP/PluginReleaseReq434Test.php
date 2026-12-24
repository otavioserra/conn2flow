<?php

declare(strict_types=1);

use Conn2Flow\Cli\Commands\PluginReleaseCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\OutputInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-434: `plugin:release` entrega as mensagens íntegras ao script do plugin pedido ou recusa antes de executá-lo.
 *
 * O script do plugin recebe `type tagMsg commitMsg` e não tem modo; o 4º argumento do comando só escolhe a pasta. `public`
 * perdido no caminho publicaria o plugin privado. Os scripts são consumidores falsos em pasta temporária: gravam o que receberam.
 */
final class PluginReleaseReq434Test extends TestCase
{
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
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f req434 ção ' . uniqid();
        // `outro` existe de verdade: só a lista fechada impede que um tipo com `..` chegue a ele.
        foreach (['plugins/private', 'plugins/public', 'outro'] as $folder) {
            $scripts = "{$this->root}/dev-plugins/{$folder}/scripts/releases";
            mkdir($scripts, 0775, true);
            file_put_contents("{$scripts}/release.sh", "#!/bin/bash\nprintf '%s\\0' " . basename($folder) . " \"\$@\" > received.bin\nexit 7\n");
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

    /** @return list<string>|null Pasta do script e os argumentos dele, ou null se nenhum foi executado. */
    private function received(): ?array
    {
        $file = $this->root . '/received.bin';

        return is_file($file) ? array_slice(explode("\0", (string)file_get_contents($file)), 0, -1) : null;
    }

    /** @param list<string> $arguments */
    private function execute(array $arguments): int
    {
        return (new PluginReleaseCommand($this->root))->execute(
            new Input(array_merge(['c2f.php', 'plugin:release'], $arguments)),
            $this->createStub(OutputInterface::class)
        );
    }

    public function testMessagesReachTheChosenPluginIntact(): void
    {
        $message = "fix: \"a\" %PATH% !x! & | \\\\srv\\ ção\r\n\n- item \$HOME `id`\n";
        self::assertSame(7, $this->execute(['patch', $message, $message, 'public']));
        self::assertSame(['public', 'patch', $message, $message], $this->received());

        self::assertSame(7, $this->execute(['minor', 'tag', 'commit']));
        self::assertSame(['private', 'minor', 'tag', 'commit'], $this->received());
    }

    /** @return iterable<string, array{list<string>}> */
    public static function refusedArguments(): iterable
    {
        yield 'tipo vazio' => [['patch', 'tag', 'commit', '']];
        yield 'outra caixa' => [['patch', 'tag', 'commit', 'Public']];
        yield 'caminho' => [['patch', 'tag', 'commit', '../outro']];
        yield 'modo de outro comando' => [['patch', 'tag', 'commit', 'manual']];
        yield 'mensagem perdida' => [['patch', 'tag', 'public']];
        yield 'argumento a mais' => [['patch', 'tag', 'commit', 'public', 'x']];
        yield 'tipo como opção' => [['patch', 'tag', 'commit', '--type=public']];
    }

    /** @param list<string> $arguments */
    #[DataProvider('refusedArguments')]
    public function testLostOrInvalidPluginTypeIsRefusedBeforeTheScript(array $arguments): void
    {
        self::assertSame(1, $this->execute($arguments));
        self::assertNull($this->received());
    }

    /** @return iterable<string, array{string, list<string>|null}> */
    public static function wrapperCommandLines(): iterable
    {
        // O cmd.exe corta na quebra de linha: `public` some e o comando escolheria o plugin privado.
        yield 'LF antes do tipo' => ["plugin:release patch tag fix:a\nb public", null];
        yield '%VAR% expandida' => ['plugin:release patch tag "x %OS% y" public', null];
        yield 'íntegro' => ['plugin:release patch tag "fix a" public', ['public', 'patch', 'tag', 'fix a']];
        yield 'omissão' => ['plugin:release patch tag "fix a"', ['private', 'patch', 'tag', 'fix a']];
    }

    /** Caminho completo pelo `c2f.bat` real. @param list<string>|null $expected */
    #[DataProvider('wrapperCommandLines')]
    public function testBatWrapperPreservesOrRefuses(string $commandLine, ?array $expected): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('Wrapper do Windows.');
        }
        $repository = dirname(__DIR__, 3);
        copy("{$repository}/c2f.bat", "{$this->root}/c2f.bat");
        mkdir($this->root . '/cli');
        file_put_contents($this->root . '/cli/c2f.php', '<?php
            spl_autoload_register(static function (string $c): void {
                require ' . var_export($repository . '/cli/src/', true) . ' . str_replace("\\\\", "/", substr($c, 14)) . ".php";
            });
            exit((new Conn2Flow\Cli\Console\Application(dirname(__DIR__)))->run($argv));');
        $process = proc_open(
            '"' . str_replace('/', '\\', $this->root) . '\\c2f.bat" ' . $commandLine,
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
        self::assertSame($expected === null ? 1 : 7, $code, $output);
    }
}

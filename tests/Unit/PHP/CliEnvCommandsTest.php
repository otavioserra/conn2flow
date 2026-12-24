<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Contracts' . DIRECTORY_SEPARATOR . 'CommandInterface.php';
require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Contracts' . DIRECTORY_SEPARATOR . 'InputInterface.php';
require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Contracts' . DIRECTORY_SEPARATOR . 'OutputInterface.php';
require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Console' . DIRECTORY_SEPARATOR . 'Input.php';
require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Console' . DIRECTORY_SEPARATOR . 'Output.php';
require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'ProjectEnvironmentResolver.php';
require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Commands' . DIRECTORY_SEPARATOR . 'EnvStatusCommand.php';
require_once CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Commands' . DIRECTORY_SEPARATOR . 'EnvSetCommand.php';

use Conn2Flow\Cli\Commands\EnvStatusCommand;
use Conn2Flow\Cli\Commands\EnvSetCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Console\Output;
use Conn2Flow\Cli\Contracts\OutputInterface;

/**
 * Testes unitários para os comandos env:status e env:set — REQ-133
 *
 * Valida:
 *  1. EnvStatusCommand implementa CommandInterface e retorna nome correto
 *  2. EnvSetCommand implementa CommandInterface, nome e aliases corretos
 *  3. EnvSetCommand reconhece aliases dev:on, dev:off, env:toggle
 */
final class CliEnvCommandsTest extends TestCase
{
    private string $testRoot;

    protected function setUp(): void
    {
        $this->testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f_env_test_' . getmypid();
        if (!is_dir($this->testRoot)) {
            mkdir($this->testRoot, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->testRoot)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->testRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->testRoot);
    }

    public function testEnvStatusCommandNomeEDescricao(): void
    {
        $cmd = new EnvStatusCommand($this->testRoot);

        self::assertSame('env:status', $cmd->getName());
        self::assertNotEmpty($cmd->getDescription());
        self::assertContains('env:get', $cmd->getAliases());
    }

    public function testEnvSetCommandNomeEAliases(): void
    {
        $cmd = new EnvSetCommand($this->testRoot);

        self::assertSame('env:set', $cmd->getName());
        self::assertContains('dev:on', $cmd->getAliases());
        self::assertContains('dev:off', $cmd->getAliases());
        self::assertContains('env:toggle', $cmd->getAliases());
    }

    public function testEnvStatusRetornaCodigo0ComEnvExistente(): void
    {
        // Criar um .env mínimo
        file_put_contents(
            $this->testRoot . DIRECTORY_SEPARATOR . '.env',
            "DEVELOPMENT_ENV=true\nHTML_SANITIZE=auto\n"
        );

        $cmd = new EnvStatusCommand($this->testRoot);
        $input = new Input(['c2f', 'env:status']);

        // Capturar output (Output escreve para stdout, mas o teste valida o código de retorno)
        ob_start();
        $code = $cmd->execute($input, new Output());
        ob_end_clean();

        self::assertSame(0, $code);
    }

    public function testEnvSetAlteraDevelopmentEnvParaTrue(): void
    {
        $envFile = $this->testRoot . DIRECTORY_SEPARATOR . '.env';
        file_put_contents($envFile, "APP_NAME=Conn2Flow\nDEVELOPMENT_ENV=false\n");

        $cmd = new EnvSetCommand($this->testRoot);
        $input = new Input(['c2f', 'env:set', 'development']);

        ob_start();
        $code = $cmd->execute($input, new Output());
        ob_end_clean();

        self::assertSame(0, $code);

        $content = file_get_contents($envFile);
        self::assertStringContainsString('DEVELOPMENT_ENV=true', $content);
        // APP_NAME deve permanecer intacto
        self::assertStringContainsString('APP_NAME=Conn2Flow', $content);
    }

    public function testEnvSetAlteraDevelopmentEnvParaFalse(): void
    {
        $envFile = $this->testRoot . DIRECTORY_SEPARATOR . '.env';
        file_put_contents($envFile, "DEVELOPMENT_ENV=true\n");

        $cmd = new EnvSetCommand($this->testRoot);
        $input = new Input(['c2f', 'env:set', 'production']);

        ob_start();
        $code = $cmd->execute($input, new Output());
        ob_end_clean();

        self::assertSame(0, $code);

        $content = file_get_contents($envFile);
        self::assertStringContainsString('DEVELOPMENT_ENV=false', $content);
    }

    public function testEnvSetSemEnvRetornaErro(): void
    {
        // Sem .env criado
        $cmd = new EnvSetCommand($this->testRoot);
        $input = new Input(['c2f', 'env:set', 'development']);

        ob_start();
        $code = $cmd->execute($input, new Output());
        ob_end_clean();

        self::assertSame(1, $code);
    }

    public function testEnvSetSemArgumentoRetornaErro(): void
    {
        $envFile = $this->testRoot . DIRECTORY_SEPARATOR . '.env';
        file_put_contents($envFile, "DEVELOPMENT_ENV=false\n");

        $cmd = new EnvSetCommand($this->testRoot);
        $input = new Input(['c2f', 'env:set']);

        ob_start();
        $code = $cmd->execute($input, new Output());
        ob_end_clean();

        self::assertSame(1, $code);
    }

    public function testEnvStatusComProjectLeEnvDoMirror(): void
    {
        $mirrorEnv = $this->createProjectMirror("DEVELOPMENT_ENV=true\nHTML_SANITIZE=on\n");
        file_put_contents($this->testRoot . '/.env', "DEVELOPMENT_ENV=false\n");

        $cmd = new EnvStatusCommand($this->testRoot);
        $input = new Input(['c2f', 'env:status', '--project=example-local']);
        $output = new CliEnvTestOutput();

        $code = $cmd->execute($input, $output);

        self::assertSame(0, $code);
        self::assertStringContainsString('DEVELOPMENT_ENV=true', $output->rendered);
        self::assertStringContainsString(
            str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $mirrorEnv),
            $output->rendered
        );
    }

    public function testEnvSetComProjectAlteraSomenteEnvDoMirror(): void
    {
        $mirrorEnv = $this->createProjectMirror("DEVELOPMENT_ENV=false\n");
        $rootEnv = $this->testRoot . '/.env';
        file_put_contents($rootEnv, "DEVELOPMENT_ENV=false\n");

        $cmd = new EnvSetCommand($this->testRoot);
        $input = new Input(['c2f', 'env:set', 'development', '--project=example-local']);

        ob_start();
        $code = $cmd->execute($input, new Output());
        ob_end_clean();

        self::assertSame(0, $code);
        self::assertStringContainsString('DEVELOPMENT_ENV=true', (string)file_get_contents($mirrorEnv));
        self::assertStringContainsString('DEVELOPMENT_ENV=false', (string)file_get_contents($rootEnv));
    }

    /**
     * REQ-383: o painel segura a trava do `.env` enquanto a CLI tenta gravar. Nenhuma das duas escritas some.
     */
    public function testEnvSetEsperaAGravacaoDoPainelSemPerderNenhuma(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ambiente-env.php';

        $envFile = $this->testRoot . '/.env';
        file_put_contents($envFile, "SITE_NAME=Antes\nDEVELOPMENT_ENV=false\n");
        file_put_contents($this->testRoot . '/cli.php', '<?php
            foreach (["Contracts/CommandInterface", "Contracts/InputInterface", "Contracts/OutputInterface", "Console/Input",
                "Console/Output", "Support/ProjectEnvironmentResolver", "Commands/EnvSetCommand"] as $classe) {
                require ' . var_export(CONN2FLOW_ROOT . '/cli/src/', true) . ' . $classe . ".php";
            }
            exit((new Conn2Flow\Cli\Commands\EnvSetCommand(__DIR__))->execute(
                new Conn2Flow\Cli\Console\Input(["c2f", "dev:on"]), new Conn2Flow\Cli\Console\Output()));');

        $anterior = $GLOBALS['_GESTOR']['AUTH_PATH_SERVER'] ?? null;
        $GLOBALS['_GESTOR']['AUTH_PATH_SERVER'] = $this->testRoot . '/';
        $cli = null;
        try {
            self::assertTrue(ambiente_env_gravar([], function () use (&$cli): array {
                $cli = proc_open([PHP_BINARY, $this->testRoot . '/cli.php'],
                    [1 => ['file', $this->testRoot . '/cli.log', 'w'], 2 => ['file', $this->testRoot . '/cli.log', 'a']], $pipes);
                // Tempo de sobra para a CLI gravar, se ela não respeitar a trava.
                for ($i = 0; $i < 75 && proc_get_status($cli)['running']; $i++) usleep(20000);

                return ['SITE_NAME' => 'Painel'];
            }));
        } finally {
            $GLOBALS['_GESTOR']['AUTH_PATH_SERVER'] = $anterior;
            if (is_resource($cli)) proc_close($cli);
        }

        self::assertSame("SITE_NAME=Painel\nDEVELOPMENT_ENV=true\n", file_get_contents($envFile));
    }

    /**
     * REQ-383: só a linha alvo muda; comentário, aspas das outras chaves e fim de linha ficam, e o valor
     * das outras chaves não aparece na saída, nem quando o arquivo é recusado.
     */
    public function testEnvSetPreservaArquivoENaoMostraSegredos(): void
    {
        $envFile = $this->testRoot . '/.env';
        file_put_contents($envFile, "# topo\r\nSEGREDO=\"nao # mostrar\"\r\nDEVELOPMENT_ENV=\"true\" # modo\r\n");

        $output = new CliEnvTestOutput();
        self::assertSame(0, (new EnvSetCommand($this->testRoot))->execute(new Input(['c2f', 'env:toggle']), $output));
        self::assertSame("# topo\r\nSEGREDO=\"nao # mostrar\"\r\nDEVELOPMENT_ENV=false # modo\r\n", file_get_contents($envFile));
        self::assertStringNotContainsString('mostrar', $output->rendered);

        $injecao = new CliEnvTestOutput();
        self::assertSame(1, (new EnvSetCommand($this->testRoot))->execute(new Input(['c2f', 'env:set', "on\nSEGREDO=outro"]), $injecao));
        self::assertStringNotContainsString('outro', (string)file_get_contents($envFile));

        $invalido = "SEGREDO=nao mostrar isto\nDEVELOPMENT_ENV=false\n";
        file_put_contents($envFile, $invalido);
        $recusa = new CliEnvTestOutput();
        self::assertSame(1, (new EnvSetCommand($this->testRoot))->execute(new Input(['c2f', 'dev:on']), $recusa));
        self::assertSame($invalido, file_get_contents($envFile));
        self::assertStringNotContainsString('mostrar', $recusa->rendered);
    }

    /** REQ-383: só o dono do `.env` (ou root) troca o arquivo fora do Windows. */
    public function testEnvSetSoTrocaOArquivoComoDonoOuRoot(): void
    {
        self::assertTrue(EnvSetCommand::donoPermite('Windows', 0, false));
        self::assertTrue(EnvSetCommand::donoPermite('Linux', 33, 33));
        self::assertTrue(EnvSetCommand::donoPermite('Linux', 33, 0));
        self::assertFalse(EnvSetCommand::donoPermite('Linux', 33, 1000));
        self::assertFalse(EnvSetCommand::donoPermite('Linux', 33, false));
        self::assertFalse(EnvSetCommand::donoPermite('Darwin', false, 1000));
    }

    private function createProjectMirror(string $envContents): string
    {
        $mirrorPath = $this->testRoot . '/dev-environment/data/sites/localhost/example';
        $envPath = $mirrorPath . '/autenticacoes/localhost/.env';
        mkdir(dirname($envPath), 0755, true);
        file_put_contents($mirrorPath . '/config.php', "<?php\n");
        file_put_contents($envPath, $envContents);

        $environment = [
            'devEnvironment' => [
                'projectTarget' => 'example-local',
                'accessURL' => 'http://localhost/example/',
            ],
            'devProjects' => [
                'example-local' => [
                    'name' => 'Example Local',
                    'path_tests' => $mirrorPath,
                    'url' => 'http://localhost/example/',
                    'local' => true,
                ],
            ],
        ];
        file_put_contents(
            $this->testRoot . '/dev-environment/data/environment.json',
            json_encode($environment, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
        );

        return $envPath;
    }
}

final class CliEnvTestOutput implements OutputInterface
{
    public string $rendered = '';

    public function write(string $message): void
    {
        $this->rendered .= $message;
    }

    public function writeln(string $message = ''): void
    {
        $this->rendered .= $message . "\n";
    }

    public function success(string $message): void
    {
        $this->writeln($message);
    }

    public function info(string $message): void
    {
        $this->writeln($message);
    }

    public function warning(string $message): void
    {
        $this->writeln($message);
    }

    public function error(string $message): void
    {
        $this->writeln($message);
    }

    public function title(string $title): void
    {
        $this->writeln($title);
    }

    public function section(string $section): void
    {
        $this->writeln($section);
    }

    public function table(array $headers, array $rows): void
    {
        foreach ($rows as $row) {
            $this->writeln(implode('=', array_map(static fn (mixed $value): string => (string)$value, $row)));
        }
    }
}

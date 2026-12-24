<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProjectEnvironmentResolver;
use RuntimeException;

final class EnvSetCommand implements CommandInterface
{
    private string $rootPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    public function getName(): string
    {
        return 'env:set';
    }

    public function getDescription(): string
    {
        return 'Set environment mode (development/production) in .env file.';
    }

    public function getAliases(): array
    {
        return ['dev:on', 'dev:off', 'env:toggle'];
    }

    public function getHelp(): string
    {
        return <<<HELP
Usage:
  c2f env:set development [--project=ID]    Set DEVELOPMENT_ENV=true
  c2f env:set production [--project=ID]     Set DEVELOPMENT_ENV=false
  c2f dev:on                 Shortcut for env:set development
  c2f dev:off                Shortcut for env:set production
  c2f env:toggle             Toggle current value
HELP;
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->title('Conn2Flow — Set Environment Mode');

        $projectId = $input->getOption('project');
        $envFile = $this->rootPath . DIRECTORY_SEPARATOR . '.env';

        if (is_string($projectId) && $projectId !== '') {
            try {
                $project = (new ProjectEnvironmentResolver($this->rootPath))->resolve($projectId);
                $envFile = $project['envFile'];
            } catch (RuntimeException $exception) {
                $output->error($exception->getMessage());
                return 1;
            }
        }

        if (!is_file($envFile)) {
            $output->error(".env file not found at: {$envFile}");
            $output->writeln('Create it from .env.example or run the installer first.');
            return 1;
        }

        // Determine command name used (to handle aliases)
        $commandName = $input->getCommandName();
        $argument = $input->getArgument(0);

        // Resolve target mode (null = toggle, decided with the file locked)
        $targetIsDev = null;
        if ($commandName === 'dev:on') {
            $targetIsDev = true;
        } elseif ($commandName === 'dev:off') {
            $targetIsDev = false;
        } elseif ($commandName === 'env:toggle') {
            $targetIsDev = null;
        } elseif ($argument !== null) {
            $arg = strtolower($argument);
            if (in_array($arg, ['development', 'dev', 'true', '1', 'on'], true)) {
                $targetIsDev = true;
            } elseif (in_array($arg, ['production', 'prod', 'false', '0', 'off'], true)) {
                $targetIsDev = false;
            } else {
                $output->error("Invalid argument: '{$argument}'. Use 'development' or 'production'.");
                return 1;
            }
        } else {
            $output->error("Missing argument. Usage: c2f env:set [development|production]");
            return 1;
        }

        $recusa = $this->impedimento($envFile);
        if ($recusa === null && !$this->gravar($envFile, $targetIsDev)) {
            $recusa = "Could not replace {$envFile}. Check disk space and the permissions of the file and its folder.";
        }
        if ($recusa !== null) {
            $output->error($recusa);
            $output->writeln('The file was not changed.');
            return 1;
        }

        $newValue = $targetIsDev ? 'true' : 'false';

        $modeLabel = $targetIsDev ? 'DEVELOPMENT' : 'PRODUCTION';
        $output->success("Environment mode set to: {$modeLabel} (DEVELOPMENT_ENV={$newValue})");

        if ($targetIsDev) {
            $output->warning('Development mode active: resources read from disk, cookies may lack Secure flag on HTTP.');
        } else {
            $output->info('Production mode active: resources read from database, cookies always Secure.');
        }

        return 0;
    }

    /**
     * A gravação troca o arquivo por outro: feita por uma conta que não é a dona (nem root, que devolve o dono), o
     * servidor web pode deixar de ler o `.env`. No Windows não há essa troca de dono.
     *
     * @param int|false $dono Dono do `.env`.
     * @param int|false $uid Usuário efetivo do processo; `false` quando não dá para saber.
     */
    public static function donoPermite(string $sistema, int|false $dono, int|false $uid): bool
    {
        return $sistema === 'Windows' || ($uid !== false && ($uid === 0 || $uid === $dono));
    }

    /** O que impede a gravação, conferido antes de criar a trava ou tocar qualquer arquivo. */
    private function impedimento(string $envFile): ?string
    {
        clearstatcache(true, $envFile);
        $dono = @fileowner($envFile);
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : @fileowner('/proc/self');
        if (!self::donoPermite(PHP_OS_FAMILY, $dono, $uid)) {
            return "Refused: {$envFile} belongs to another user (uid " . var_export($dono, true) . '). '
                . 'Run the command as that user (sudo -u "#' . (int)$dono . '" c2f ...) or as root.';
        }

        $gestor = dirname(__DIR__, 3) . '/gestor';
        if (!class_exists(\Dotenv\Dotenv::class)) {
            if (!is_file($gestor . '/vendor/autoload.php')) {
                return "Core dependencies are missing. Run 'composer install' in {$gestor}.";
            }
            require_once $gestor . '/vendor/autoload.php';
        }
        require_once $gestor . '/bibliotecas/ambiente-env.php';

        $conteudo = @file_get_contents($envFile);
        if ($conteudo === false || !is_writable($envFile) || !is_writable(dirname(realpath($envFile) ?: $envFile))
            || (file_exists($envFile . '.lock') && !is_writable($envFile . '.lock'))) {
            return "No permission to read or write {$envFile}, its folder or its .lock file.";
        }
        try {
            ambiente_env_valores($conteudo);
        } catch (\Dotenv\Exception\InvalidFileException) {
            // A mensagem da exceção repete a linha do arquivo, que pode ser um segredo.
            return "Invalid .env syntax in {$envFile}. Fix it (values with spaces need quotes) and try again.";
        }

        return null;
    }

    /**
     * REQ-383: mesma trava, validação e troca segura do painel (`bibliotecas/ambiente-env.php`).
     *
     * @param bool|null $desenvolvimento Modo pedido; `null` alterna o valor lido sob a trava e devolve aqui o novo.
     */
    private function gravar(string $envFile, ?bool &$desenvolvimento): bool
    {
        // A biblioteca grava no `.env` de `AUTH_PATH_SERVER`; aqui é o da instalação alvo.
        $existia = isset($GLOBALS['_GESTOR']);
        $anterior = $GLOBALS['_GESTOR'] ?? null;
        $GLOBALS['_GESTOR']['AUTH_PATH_SERVER'] = dirname($envFile) . DIRECTORY_SEPARATOR;
        try {
            return ambiente_env_gravar([], static function (array $atual) use (&$desenvolvimento): array {
                $desenvolvimento ??= !filter_var($atual['DEVELOPMENT_ENV'] ?? 'false', FILTER_VALIDATE_BOOLEAN);

                return ['DEVELOPMENT_ENV' => $desenvolvimento ? 'true' : 'false'];
            });
        } finally {
            if ($existia) {
                $GLOBALS['_GESTOR'] = $anterior;
            } else {
                unset($GLOBALS['_GESTOR']);
            }
        }
    }
}

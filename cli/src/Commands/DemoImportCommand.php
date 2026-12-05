<?php
declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use DemoPacote;
use Dotenv\Dotenv;
use RuntimeException;
use Throwable;

final class DemoImportCommand extends BaseProcessCommand
{
    public function getName(): string
    {
        return 'demo:import';
    }

    public function getDescription(): string
    {
        return 'Preview or import a portable .c2fdemo package into a configured Gestor.';
    }

    public function getAliases(): array
    {
        return [];
    }

    public function getHelp(): string
    {
        return 'Usage: c2f demo:import FILE.c2fdemo [--preview] [--gestor=PATH] [--env=PATH] '
            . '[--scope=full_demo_plus_user|user_only] [--author=ID]';
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        global $_BANCO, $_GESTOR;
        $path = $input->getArgument(0);
        $root = realpath((string)$input->getOption('gestor', $this->rootPath . '/gestor'));
        $scope = (string)$input->getOption('scope', 'user_only');
        $author = filter_var($input->getOption('author', 1), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($root === false || !$path || !str_ends_with(strtolower($path), '.c2fdemo') || !is_file($path) || !$author) {
            $output->error($this->getHelp());
            return 1;
        }
        require_once $root . '/bibliotecas/demo-pacote.php';
        try {
            $bytes = file_get_contents($path, false, null, 0, DemoPacote::MAX_ARQUIVO + 1);
            if ($bytes === false) throw new RuntimeException('DEMO_PACKAGE_READ');
            if ($input->hasOption('preview')) {
                $output->writeln(json_encode(DemoPacote::previa(DemoPacote::ler($bytes)), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
                return 0;
            }
            require_once $root . '/vendor/autoload.php';
            require_once $root . '/bibliotecas/banco.php';
            require_once $root . '/bibliotecas/hooks.php';
            $envPath = realpath((string)$input->getOption('env', $root . '/.env'));
            if (!$envPath || !is_file($envPath)) throw new RuntimeException('DEMO_PACKAGE_ENV');
            $env = Dotenv::createArrayBacked(dirname($envPath), basename($envPath))->load();
            $_GESTOR['ROOT_PATH'] = str_replace('\\', '/', $root) . '/';
            $_GESTOR['modulos-path'] = $_GESTOR['ROOT_PATH'] . 'modulos/';
            $_GESTOR['plugins-path'] = $_GESTOR['ROOT_PATH'] . 'plugins/';
            $_BANCO = [
                'tipo' => $env['DB_CONNECTION'] ?? 'mysqli',
                'host' => $env['DB_HOST'] ?? 'localhost',
                'nome' => $env['DB_DATABASE'] ?? '',
                'usuario' => $env['DB_USERNAME'] ?? '',
                'senha' => $env['DB_PASSWORD'] ?? '',
            ];
            if ($_BANCO['tipo'] === 'sqlite') {
                $arquivo = $_BANCO['nome'];
                if (!preg_match('~\A(?:[/\\\\]|[a-zA-Z]:)~', $arquivo)) $arquivo = $root . '/' . $arquivo;
                $_BANCO['arquivo'] = realpath($arquivo);
                if (!$_BANCO['arquivo'] || !is_file($_BANCO['arquivo'])) throw new RuntimeException('DEMO_PACKAGE_DB');
            } elseif ($_BANCO['tipo'] !== 'mysqli' || $_BANCO['nome'] === '') {
                throw new RuntimeException('DEMO_PACKAGE_DB');
            }
            banco_conectar();
            if ($_BANCO['conexao'] instanceof \mysqli) $_BANCO['conexao']->set_charset('utf8mb4');
            $receipt = DemoPacote::importar($_BANCO['conexao'], $root . '/contents', $bytes, $scope, $author);
            $receipt['css'] = demo_pacote_recompilar($receipt['css'], $root, $envPath) ? 'ok' : 'pending';
            $output->writeln(json_encode($receipt, JSON_THROW_ON_ERROR));
            return $receipt['css'] === 'ok' ? 0 : 2;
        } catch (\UnexpectedValueException | \LengthException | \JsonException $e) {
            $output->error($e->getMessage());
        } catch (Throwable $e) {
            $output->error('DEMO_PACKAGE_IMPORT_FAILED (' . get_class($e) . ')');
        }
        return 1;
    }
}

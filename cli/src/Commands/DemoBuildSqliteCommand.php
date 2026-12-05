<?php
declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\DemoSqliteBuilder;
use PDO;
use RuntimeException;
use Throwable;

final class DemoBuildSqliteCommand extends BaseProcessCommand
{
    public function getName(): string
    {
        return 'demo:build-sqlite';
    }

    public function getDescription(): string
    {
        return 'Build the SQLite demo seed from core migrations and resources.';
    }

    public function getAliases(): array
    {
        return [];
    }

    public function getHelp(): string
    {
        return 'Usage: c2f demo:build-sqlite [--output=gestor/temp/demo/seed.sqlite] [--lang=pt-br|en]';
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = $input->getOption('output', 'gestor/temp/demo/seed.sqlite');
        $language = $input->getOption('lang', 'pt-br');
        if (!is_string($path) || !str_ends_with($path, '.sqlite') || !in_array($language, ['pt-br', 'en'], true)) {
            $output->error($this->getHelp());
            return 1;
        }
        if (!class_exists(PDO::class) || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $output->error('Enable pdo_sqlite in the CLI PHP installation.');
            return 1;
        }

        if (!preg_match('~^(?:[/\\\\]|[A-Z]:[/\\\\])~i', $path)) {
            $path = $this->rootPath . '/' . $path;
        }
        $gestor = $this->rootPath . '/gestor';
        if (!is_file($gestor . '/vendor/autoload.php')) {
            $output->error('Install the Gestor Composer dependencies before building the demo seed.');
            return 1;
        }
        try {
            $this->publish(new DemoSqliteBuilder($gestor), $path, $language);
        } catch (Throwable $e) {
            $output->error($e->getMessage());
            return 1;
        }
        $output->success('SQLite demo seed built at ' . $path);
        return 0;
    }

    private function publish(DemoSqliteBuilder $builder, string $path, string $language): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException('SQLITE_SEED_DIRECTORY_CREATE_FAILED');
        }
        $dir = realpath($dir);
        if ($dir === false) throw new RuntimeException('SQLITE_SEED_DIRECTORY_RESOLVE_FAILED');
        $path = $dir . DIRECTORY_SEPARATOR . basename($path);
        $manifest = substr($path, 0, -strlen('.sqlite')) . '.manifest.json';
        $lockName = DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
        $lock = fopen(sys_get_temp_dir() . '/c2f-demo-' . hash('sha256', $lockName) . '.lock', 'c');
        if ($lock === false) throw new RuntimeException('SQLITE_SEED_LOCK_OPEN_FAILED');
        $temporary = [];
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('SQLITE_SEED_LOCK_FAILED');
            if (is_link($path) || is_link($manifest)) throw new RuntimeException('SQLITE_SEED_SYMLINK_OUTPUT');
            $old = null;
            if (file_exists($path) || file_exists($manifest)) {
                $old = is_file($manifest) ? file_get_contents($manifest) : false;
                $prior = $old !== false ? json_decode($old, true) : null;
                if (!is_file($path) || !isset($prior['core_version'], $prior['language'], $prior['sha256'])
                    || $prior['sha256'] !== hash_file('sha256', $path) || file_exists($path . '-wal') || file_exists($path . '-shm')) {
                    throw new RuntimeException('SQLITE_SEED_OUTPUT_ALREADY_IN_USE');
                }
            }

            $db = $temporary[] = $this->temporaryFile($dir);
            $json = $temporary[] = $this->temporaryFile($dir);
            $data = $builder->build($db, $language);
            $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            if ($old === $encoded) return;
            $this->writeFile($json, $encoded);
            if ($old !== null) {
                $previousManifest = $temporary[] = $this->temporaryFile($dir);
                $this->writeFile($previousManifest, $old);
            }
            if (!rename($json, $manifest)) throw new RuntimeException('SQLITE_SEED_MANIFEST_PUBLISH_FAILED');
            if (!rename($db, $path)) {
                $restored = isset($previousManifest) ? rename($previousManifest, $manifest) : unlink($manifest);
                if (!$restored) throw new RuntimeException('SQLITE_SEED_MANIFEST_RESTORE_FAILED');
                throw new RuntimeException('SQLITE_SEED_DATABASE_PUBLISH_FAILED');
            }
        } finally {
            foreach ($temporary as $file) {
                if (is_file($file)) unlink($file);
            }
            fclose($lock);
        }
    }

    private function temporaryFile(string $dir): string
    {
        $path = tempnam($dir, '.c2f-demo-');
        if ($path === false) throw new RuntimeException('SQLITE_SEED_TEMPFILE_FAILED');
        if (realpath(dirname($path)) !== $dir) {
            unlink($path);
            throw new RuntimeException('SQLITE_SEED_TEMPFILE_WRONG_DIRECTORY');
        }
        return $path;
    }

    private function writeFile(string $path, string $data): void
    {
        if (file_put_contents($path, $data) !== strlen($data)) {
            throw new RuntimeException('SQLITE_SEED_MANIFEST_WRITE_FAILED');
        }
    }
}

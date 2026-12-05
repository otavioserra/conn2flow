<?php
declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use PDO;
use PDOStatement;
use Phinx\Config\Config;
use Phinx\Db\Adapter\SQLiteAdapter;
use Phinx\Db\Table\Column;
use Phinx\Migration\Manager;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

final class DemoSqlitePhinxAdapter extends SQLiteAdapter
{
    public static function migrate(PDO $pdo, string $gestorPath): void
    {
        $options = ['adapter' => 'sqlite', 'connection' => $pdo, 'version_order' => 'creation'];
        $config = new Config([
            'paths' => ['migrations' => $gestorPath . '/db/migrations'],
            'environments' => ['default_environment' => 'demo', 'demo' => $options],
        ]);
        $manager = new Manager($config, new ArrayInput([]), new NullOutput());
        $environment = $manager->getEnvironment('demo');
        $environment->setAdapter(new self($options));
        $expected = array_keys($manager->getMigrations('demo'));
        $applied = array_values($environment->getVersions());
        if ($applied !== array_slice($expected, 0, count($applied))) {
            throw new RuntimeException('SQLITE_DEMO_MIGRATION_HISTORY_INVALID');
        }
        if ($applied !== $expected) $manager->migrate('demo');
        if (array_values($environment->getVersions()) !== $expected) {
            throw new RuntimeException('SQLITE_DEMO_MIGRATIONS_INCOMPLETE');
        }
    }

    protected function getColumnSqlDefinition(Column $column): string
    {
        if ($column->getDefault() === 'CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP') {
            $column = (clone $column)->setDefault('CURRENT_TIMESTAMP');
        }
        return parent::getColumnSqlDefinition($column);
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        return parent::query(banco_sqlite_dialeto($sql), $params);
    }
}

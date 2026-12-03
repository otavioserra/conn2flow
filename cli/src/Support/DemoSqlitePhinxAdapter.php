<?php
declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use PDOStatement;
use Phinx\Db\Adapter\SQLiteAdapter;
use Phinx\Db\Table\Column;

final class DemoSqlitePhinxAdapter extends SQLiteAdapter
{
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

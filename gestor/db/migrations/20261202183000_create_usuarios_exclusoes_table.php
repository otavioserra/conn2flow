<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Cria a tabela `usuarios_exclusoes` (REQ-323 / BATCH-332): recibo de exclusão de dados do usuário.
 *
 * Sem PII: guarda só o código público do recibo, o id interno do usuário anonimizado (ou NULL
 * quando o callback da Meta não achou ninguém), a origem, o status e um hash da referência do
 * provedor (`sha256`) para o callback repetido devolver o mesmo recibo.
 *
 * `origem` e `status` são VARCHAR (D-037: a suíte roda em SQLite).
 */
final class CreateUsuariosExclusoesTable extends AbstractMigration
{
    public function change(): void
    {
        if ($this->hasTable('usuarios_exclusoes')) {
            return;
        }

        $this->table('usuarios_exclusoes', ['id' => 'id_usuarios_exclusoes'])
            ->addColumn('confirmation_code', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('id_usuarios', 'integer', ['null' => true])
            // self_service | meta_callback
            ->addColumn('origem', 'string', ['limit' => 32, 'null' => false])
            // em_andamento | concluida
            ->addColumn('status', 'string', ['limit' => 32, 'null' => false, 'default' => 'em_andamento'])
            ->addColumn('referencia_hash', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('data_criacao', 'datetime', ['null' => false])
            ->addColumn('data_modificacao', 'datetime', ['null' => false])
            ->addIndex(['confirmation_code'], ['unique' => true, 'name' => 'idx_usuarios_exclusoes_code'])
            ->addIndex(['referencia_hash'], ['name' => 'idx_usuarios_exclusoes_referencia'])
            ->addIndex(['id_usuarios'], ['name' => 'idx_usuarios_exclusoes_usuario'])
            ->create();
    }
}

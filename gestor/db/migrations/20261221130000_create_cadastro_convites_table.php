<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Cria a tabela `cadastro_convites` (REQ-385 / BATCH-395): convite temporário de cadastro para grupos.
 *
 * Guarda só o digest do token e metadados. Instantes em epoch UTC. `vigente` vale 1 no convite em vigor
 * e NULL nos demais: o índice único garante no máximo um. `estado` é VARCHAR (D-037: a suíte roda em SQLite).
 */
final class CreateCadastroConvitesTable extends AbstractMigration
{
    public function change(): void
    {
        if ($this->hasTable('cadastro_convites')) {
            return;
        }

        $this->table('cadastro_convites', ['id' => 'id_cadastro_convites'])
            ->addColumn('geracao', 'integer', ['null' => false])
            ->addColumn('token_digest', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('vigente', 'integer', ['null' => true, 'default' => null])
            // ativo | substituido | revogado (expirado é calculado)
            ->addColumn('estado', 'string', ['limit' => 32, 'null' => false, 'default' => 'ativo'])
            ->addColumn('criado_em', 'biginteger', ['null' => false])
            ->addColumn('expira_em', 'biginteger', ['null' => false])
            ->addColumn('encerrado_em', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('id_usuarios_autor', 'integer', ['null' => false])
            ->addColumn('concluidos', 'integer', ['null' => false, 'default' => 0])
            ->addIndex(['geracao'], ['unique' => true, 'name' => 'idx_cadastro_convites_geracao'])
            ->addIndex(['token_digest'], ['unique' => true, 'name' => 'idx_cadastro_convites_digest'])
            ->addIndex(['vigente'], ['unique' => true, 'name' => 'idx_cadastro_convites_vigente'])
            ->create();
    }
}

<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Cria a tabela `auditoria_eventos` (REQ-444 / BATCH-454): registro consolidado das ações administrativas.
 *
 * Só de acréscimo: `bibliotecas/auditoria.php` insere e lê, e nada altera nem apaga linha. `diferenca` é JSON já redigido, validado
 * no PHP (o tipo `JSON` difere entre MySQL e MariaDB). `id_usuarios_autor` é nulo quando ninguém identificado agiu, sem conta padrão.
 * `instante` em epoch UTC. `instalacao_id` vazio é evento de antes de a instalação ter identificador.
 *
 * A tabela sobrevive a uma restauração do banco, que devolve o `phinxlog` anterior: rodar de novo não pode falhar.
 */
final class CreateAuditoriaEventosTable extends AbstractMigration
{
    public function change(): void
    {
        if ($this->hasTable('auditoria_eventos')) {
            return;
        }

        // Chave padrão do Phinx: o SQLite não aceita autoincremento em `biginteger`.
        $this->table('auditoria_eventos', ['id' => 'id_auditoria_eventos'])
            ->addColumn('uid', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('instalacao_id', 'string', ['limit' => 32, 'null' => false, 'default' => ''])
            ->addColumn('instante', 'biginteger', ['null' => false])
            ->addColumn('classe', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('acao', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('resultado', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 60, 'null' => true, 'default' => null])
            ->addColumn('canal', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('autor_tipo', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('id_usuarios_autor', 'integer', ['null' => true, 'default' => null])
            ->addColumn('recurso_tipo', 'string', ['limit' => 40, 'null' => false, 'default' => ''])
            ->addColumn('recurso_id', 'string', ['limit' => 80, 'null' => false, 'default' => ''])
            ->addColumn('diferenca', 'text', ['null' => true, 'default' => null])
            ->addColumn('versao', 'smallinteger', ['null' => false, 'default' => 1])
            ->addIndex(['uid'], ['unique' => true, 'name' => 'idx_auditoria_eventos_uid'])
            ->addIndex(['instalacao_id', 'instante'], ['name' => 'idx_auditoria_eventos_instante'])
            ->addIndex(['instalacao_id', 'classe', 'instante'], ['name' => 'idx_auditoria_eventos_classe'])
            ->create();
    }
}

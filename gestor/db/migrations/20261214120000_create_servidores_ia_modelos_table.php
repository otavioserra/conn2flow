<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * REQ-356 / BL-070: catálogo de modelos de cada servidor de IA.
 *
 * Um registro por modelo do servidor: o id do provedor (`modelo`), nome de exibição, `modalidade`
 * (texto | imagem | audio | multimodal), `origem` (padrao_plataforma | api | manual), `status` (A | I) e
 * `padrao` (1 = padrão da modalidade no servidor). Modelo não é apagado: sai de uso com `status = 'I'` (DEC-136).
 *
 * Idempotente: não faz nada quando a tabela já existe. `down()` vazio de propósito (DEC-136). Colunas VARCHAR (D-037: a suíte roda em SQLite).
 */
final class CreateServidoresIaModelosTable extends AbstractMigration
{
    public function up(): void
    {
        if ($this->hasTable('servidores_ia_modelos')) {
            return;
        }

        $this->table('servidores_ia_modelos', ['id' => 'id_servidores_ia_modelos'])
            ->addColumn('id_servidores_ia', 'integer', ['null' => false])
            ->addColumn('modelo', 'string', ['limit' => 150, 'null' => false])
            ->addColumn('nome', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('modalidade', 'string', ['limit' => 20, 'null' => false, 'default' => 'texto'])
            ->addColumn('origem', 'string', ['limit' => 20, 'null' => false, 'default' => 'manual'])
            ->addColumn('status', 'char', ['limit' => 1, 'null' => false, 'default' => 'A'])
            ->addColumn('padrao', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('data_criacao', 'datetime', ['null' => true])
            ->addColumn('data_modificacao', 'datetime', ['null' => true])
            ->addIndex(['id_servidores_ia', 'modelo'], ['unique' => true, 'name' => 'idx_servidores_ia_modelos_unico'])
            ->addIndex(['id_servidores_ia', 'modalidade'], ['name' => 'idx_servidores_ia_modelos_modalidade'])
            ->create();
    }

    /**
     * Sem volta automática: desfazer apagaria o catálogo gravado pelo operador (DEC-136). Retirar a tabela,
     * se um dia for preciso, é decisão humana explícita.
     */
    public function down(): void
    {
    }
}

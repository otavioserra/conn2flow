<?php

declare(strict_types=1);

use Phinx\Db\Adapter\MysqlAdapter;
use Phinx\Migration\AbstractMigration;

/**
 * REQ-373: catálogo de aparências do painel (recurso `themes`).
 *
 * `themes` guarda a base de cada tema, sem idioma; `themes_languages`, a parcela de um idioma (variação de uma base
 * do mesmo dono, ou tema exclusivo daquele idioma). O dono (`owner`) faz parte da chave: `core` para os temas do
 * sistema e o identificador do projeto para os dele. `contexts` é a lista, separada por vírgula, dos contextos em que
 * a base pode ser usada (hoje só `admin`).
 *
 * `owner` (64) + `language` (10) + `id` (100) em utf8mb4 somam 696 bytes: cabem no limite de 767 dos índices antigos.
 *
 * Idempotente: não faz nada na tabela que já existe. `down()` vazio de propósito (DEC-136).
 */
final class CreateThemesTables extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('themes')) {
            $themes = $this->table('themes', ['id' => 'id_themes'])
                ->addColumn('owner', 'string', ['limit' => 64, 'null' => false])
                ->addColumn('id', 'string', ['limit' => 100, 'null' => false])
                ->addColumn('name', 'string', ['limit' => 255, 'null' => false])
                ->addColumn('contexts', 'string', ['limit' => 255, 'null' => false, 'default' => 'admin']);
            $this->colunasComuns($themes)
                ->addIndex(['owner', 'id'], ['unique' => true, 'name' => 'idx_themes_unico'])
                ->create();
        }

        if (!$this->hasTable('themes_languages')) {
            $languages = $this->table('themes_languages', ['id' => 'id_themes_languages'])
                ->addColumn('owner', 'string', ['limit' => 64, 'null' => false])
                ->addColumn('language', 'string', ['limit' => 10, 'null' => false])
                ->addColumn('id', 'string', ['limit' => 100, 'null' => false])
                ->addColumn('name', 'string', ['limit' => 255, 'null' => true]);
            $this->colunasComuns($languages)
                ->addIndex(['owner', 'language', 'id'], ['unique' => true, 'name' => 'idx_themes_languages_unico'])
                ->create();
        }
    }

    private function colunasComuns(\Phinx\Db\Table $tabela): \Phinx\Db\Table
    {
        return $tabela
            ->addColumn('css', 'text', ['limit' => MysqlAdapter::TEXT_MEDIUM, 'null' => true])
            ->addColumn('css_updated', 'text', ['limit' => MysqlAdapter::TEXT_MEDIUM, 'null' => true])
            ->addColumn('status', 'char', ['limit' => 1, 'null' => false, 'default' => 'A'])
            ->addColumn('versao', 'integer', ['null' => false, 'default' => 1])
            ->addColumn('checksum', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('user_modified', 'integer', ['limit' => MysqlAdapter::INT_TINY, 'null' => false, 'default' => 0])
            ->addColumn('system_updated', 'integer', ['limit' => MysqlAdapter::INT_TINY, 'null' => false, 'default' => 0])
            ->addColumn('project', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('data_criacao', 'datetime', ['null' => true, 'default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('data_modificacao', 'datetime', ['null' => true, 'default' => 'CURRENT_TIMESTAMP']);
    }

    /**
     * Sem volta automática: desfazer apagaria temas do projeto e edições do operador (DEC-136). Para reverter a
     * exposição, basta desligar `ADMIN_APPEARANCE_ENABLED`; as tabelas ficam paradas.
     */
    public function down(): void
    {
    }
}

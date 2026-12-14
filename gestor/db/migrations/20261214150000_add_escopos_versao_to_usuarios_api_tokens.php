<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * REQ-356 / BATCH-366 (BL-074 fatia 1): modelo de escopos do Personal Access Token.
 *
 * `escopos_versao` NULL marca o PAT legado (emitido antes dos escopos granulares): ele continua
 * valendo o que valia (`usuario_api_escopos_legado()`). Tokens novos gravam `2` e passam a ter os
 * escopos do catálogo checados em toda rota `/_api/*`.
 *
 * Idempotente (hasTable/hasColumn). DEC-136: nenhuma linha é alterada ou apagada, e o down() não
 * remove a coluna — retirada de schema só com confirmação explícita do operador.
 */
final class AddEscoposVersaoToUsuariosApiTokens extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('usuarios_api_tokens')) return;

        $table = $this->table('usuarios_api_tokens');

        if (!$table->hasColumn('escopos_versao')) {
            $table->addColumn('escopos_versao', 'integer', [
                'null' => true,
                'default' => null,
                'after' => 'escopos',
                'comment' => 'REQ-356: NULL = PAT legado; 2 = escopos granulares checados em toda rota /_api/*',
            ])->update();
        }
    }

    public function down(): void
    {
        // DEC-136: manter por padrão. A coluna fica; tokens granulares sem ela virariam legados
        // (com mais privilégio), então remover exigiria decisão humana explícita.
    }
}

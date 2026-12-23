<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * REQ-377: último passo de 30 segundos do código do aplicativo aceito na conta. Um código já usado não vale de novo.
 * NULL = nenhum código usado desde a migração. Idempotente: instalações que já tenham a coluna seguem sem alteração.
 */
final class AddTwoFactorUltimoPassoToUsuarios extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('usuarios');

        if (!$table->hasColumn('two_factor_ultimo_passo')) {
            $table->addColumn('two_factor_ultimo_passo', 'biginteger', ['null' => true, 'default' => null])->update();
        }
    }

    public function down(): void
    {
        $table = $this->table('usuarios');

        if ($table->hasColumn('two_factor_ultimo_passo')) {
            $table->removeColumn('two_factor_ultimo_passo')->save();
        }
    }
}

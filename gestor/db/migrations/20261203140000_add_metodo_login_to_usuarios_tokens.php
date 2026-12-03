<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * REQ-326: método com que a sessão foi aberta (`password`, `email_code`, `oauth_google`,
 * `oauth_meta`, com sufixo `+2fa`). Sessões anteriores ficam com NULL.
 */
final class AddMetodoLoginToUsuariosTokens extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('usuarios_tokens');

        if (!$table->hasColumn('metodo_login')) {
            $table->addColumn('metodo_login', 'string', [
                'limit' => 64,
                'null' => true,
                'default' => null,
                'after' => 'user_agent',
                'comment' => 'REQ-326: método do login; sufixo +2fa quando passou por 2FA',
            ])->update();
        }
    }

    public function down(): void
    {
        $table = $this->table('usuarios_tokens');

        if ($table->hasColumn('metodo_login')) {
            $table->removeColumn('metodo_login')->save();
        }
    }
}

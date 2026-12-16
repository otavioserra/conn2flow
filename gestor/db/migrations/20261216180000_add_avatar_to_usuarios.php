<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * REQ-364: foto de perfil do usuário. Guarda o caminho RELATIVO à pasta de conteúdos (`contents/`):
 * um arquivo escolhido na biblioteca (admin-arquivos) ou o envio direto re-encodado em `avatares/`.
 * NULL = sem foto (a interface cai para o Gravatar, quando permitido, ou para o ícone padrão).
 * Idempotente: instalações que já tenham a coluna seguem sem alteração.
 */
final class AddAvatarToUsuarios extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('usuarios');

        if (!$table->hasColumn('avatar')) {
            $table->addColumn('avatar', 'string', [
                'limit' => 512,
                'null' => true,
                'default' => null,
                'comment' => 'REQ-364: caminho relativo da foto de perfil sob contents/',
            ])->update();
        }
    }

    public function down(): void
    {
        $table = $this->table('usuarios');

        if ($table->hasColumn('avatar')) {
            $table->removeColumn('avatar')->save();
        }
    }
}

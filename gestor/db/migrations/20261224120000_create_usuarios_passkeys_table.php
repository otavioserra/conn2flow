<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Cria a tabela `usuarios_passkeys` (REQ-384 / BATCH-394): chaves de acesso (WebAuthn) de cada conta.
 *
 * Só material público: a chave privada nunca sai do aparelho. `credencial_hash` é o SHA-256 do identificador da
 * credencial, que pode passar do tamanho de um índice. `registro` é o JSON da biblioteca WebAuthn (chave pública, `userHandle`,
 * transportes). `usos` muda a cada entrada, para a atualização condicional sempre alterar a linha, mesmo em aparelho que não conta.
 * Instantes em epoch UTC. Revogar preenche `revogado_em`; a linha fica.
 *
 * A tabela sobrevive a uma restauração do banco, que devolve o `phinxlog` anterior: rodar de novo não pode falhar.
 */
final class CreateUsuariosPasskeysTable extends AbstractMigration
{
    public function change(): void
    {
        if ($this->hasTable('usuarios_passkeys')) {
            return;
        }

        $this->table('usuarios_passkeys', ['id' => 'id_usuarios_passkeys'])
            ->addColumn('uid', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('id_usuarios', 'integer', ['null' => false])
            // A credencial só vale na instalação e no endereço em que nasceu.
            ->addColumn('instalacao_id', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('rp_id', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('credencial_hash', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('registro', 'text', ['null' => false])
            ->addColumn('nome', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('contador', 'biginteger', ['null' => false, 'default' => 0])
            ->addColumn('usos', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('criado_em', 'biginteger', ['null' => false])
            ->addColumn('ultimo_uso_em', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('revogado_em', 'biginteger', ['null' => true, 'default' => null])
            ->addIndex(['uid'], ['unique' => true, 'name' => 'idx_usuarios_passkeys_uid'])
            ->addIndex(['credencial_hash'], ['unique' => true, 'name' => 'idx_usuarios_passkeys_credencial'])
            ->addIndex(['id_usuarios', 'instalacao_id'], ['name' => 'idx_usuarios_passkeys_conta'])
            ->create();
    }
}

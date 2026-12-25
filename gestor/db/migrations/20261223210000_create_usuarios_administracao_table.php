<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Cria a tabela `usuarios_administracao` (REQ-376 / BATCH-386): quem administra esta instalação, por pessoa.
 *
 * O perfil diz o que a tela permite; o vínculo diz quem pode usá-la. Cada linha traz um lacre HMAC com o segredo do
 * servidor (`bibliotecas/administracao-vinculo.php`): linha escrita direto no banco não vale. Sem e-mail, senha ou
 * segredo. Instantes em epoch UTC.
 *
 * `vigente` vale 1 no vínculo em vigor e NULL nos encerrados: o índice único garante no máximo um por conta e
 * instalação, e o histórico fica. A tabela sobrevive a uma restauração do banco, que devolve o `phinxlog` anterior:
 * rodar de novo não pode falhar. Mudança de colunas, por isso, pede migration nova.
 */
final class CreateUsuariosAdministracaoTable extends AbstractMigration
{
    public function change(): void
    {
        if ($this->hasTable('usuarios_administracao')) {
            return;
        }

        $this->table('usuarios_administracao', ['id' => 'id_usuarios_administracao'])
            ->addColumn('uid', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('id_usuarios', 'integer', ['null' => false])
            // `INSTALACAO_ID` do `.env`: linha copiada de outra instalação não vale aqui.
            ->addColumn('instalacao_id', 'string', ['limit' => 32, 'null' => false])
            // ativo | revogado
            ->addColumn('estado', 'string', ['limit' => 16, 'null' => false])
            ->addColumn('vigente', 'integer', ['null' => true, 'default' => null])
            // instalador | cli | painel | demo (demais valores reservados)
            ->addColumn('origem', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('id_usuarios_autor', 'integer', ['null' => true, 'default' => null])
            ->addColumn('motivo', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('criado_em', 'biginteger', ['null' => false])
            ->addColumn('encerrado_em', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('id_usuarios_encerrou', 'integer', ['null' => true, 'default' => null])
            ->addColumn('motivo_encerramento', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            // Formato do lacre
            ->addColumn('versao', 'integer', ['null' => false, 'default' => 1])
            ->addColumn('lacre', 'string', ['limit' => 64, 'null' => false])
            ->addIndex(['uid'], ['unique' => true, 'name' => 'idx_usuarios_administracao_uid'])
            ->addIndex(['id_usuarios', 'instalacao_id', 'vigente'], ['unique' => true, 'name' => 'idx_usuarios_administracao_vigente'])
            ->create();
    }
}

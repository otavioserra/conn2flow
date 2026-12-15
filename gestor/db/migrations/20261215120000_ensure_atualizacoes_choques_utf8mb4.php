<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * REQ-358: garante `atualizacoes_choques` (e a coluna `diff`) em utf8mb4.
 *
 * A REQ-286 já convertia a tabela, mas no rollout da 3.2.0 (BATCH-241) beta e dev ainda recusavam choques com emoji
 * no diff. Esta migration confere o charset real em `information_schema` e só converte o que ainda não está em
 * utf8mb4 (idempotente: em banco já convertido não executa ALTER). A conexão em utf8mb4 vem do `banco.php`.
 */
final class EnsureAtualizacoesChoquesUtf8mb4 extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('atualizacoes_choques') || $this->getAdapter()->getAdapterType() !== 'mysql') return;
        $tabela = $this->fetchRow("SELECT TABLE_COLLATION AS c FROM information_schema.TABLES"
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'atualizacoes_choques'");
        $colunas = $this->fetchRow("SELECT COUNT(*) AS n FROM information_schema.COLUMNS"
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'atualizacoes_choques'"
            . " AND CHARACTER_SET_NAME IS NOT NULL AND CHARACTER_SET_NAME <> 'utf8mb4'");
        $tabelaOk = is_array($tabela) && strpos((string)($tabela['c'] ?? ''), 'utf8mb4') === 0;
        if ($tabelaOk && (int)($colunas['n'] ?? 0) === 0) return;
        $this->execute('ALTER TABLE `atualizacoes_choques` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    public function down(): void
    {
        // Sem volta: voltar para utf8 perderia os caracteres de 4 bytes já gravados.
    }
}

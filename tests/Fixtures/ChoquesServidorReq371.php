<?php
declare(strict_types=1);

/**
 * REQ-371: servidor simulado que recusa UTF-8 de 4 bytes enquanto a conexão OU a tabela estiver em utf8 (3 bytes).
 * Em arquivo próprio porque estender `mysqli` sem a extensão é erro fatal já ao carregar.
 */
final class ChoquesServidorReq371 extends mysqli
{
    public string $charsetConexao = 'utf8';
    public array $alters = [];

    public function __construct(private string $charsetTabela, private bool $permiteAlter = true) { parent::__construct(); }

    public function set_charset(string $charset): bool { $this->charsetConexao = $charset; return true; }

    #[ReturnTypeWillChange]
    public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT)
    {
        if (str_starts_with($query, 'ALTER TABLE')) {
            if (!$this->permiteAlter) throw new mysqli_sql_exception('ALTER command denied', 1142);
            $this->alters[] = $query;
            $this->charsetTabela = 'utf8mb4';
            return true;
        }
        $n = $this->charsetTabela === 'utf8mb4' ? 0 : 12;
        return new class($n) { public function __construct(private int $n) {} public function fetch_row(): array { return [(string)$this->n]; } };
    }

    public function aceita(string $texto): bool
    {
        return !preg_match('/[\x{10000}-\x{10FFFF}]/u', $texto) || ($this->charsetConexao === 'utf8mb4' && $this->charsetTabela === 'utf8mb4');
    }
}

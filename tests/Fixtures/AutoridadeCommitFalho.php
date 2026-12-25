<?php
declare(strict_types=1);

/**
 * BL-172: `COMMIT` que falha. Usado de duas formas:
 *
 * - No SQLite, `AutoridadeCommitFalho::em()` envolve a conexão e recusa o `COMMIT`; o resto passa direto.
 * - No MariaDB, este arquivo rodado sozinho é um intermediário entre o PHP e o servidor real, que age só no pacote do `COMMIT`:
 *   `php AutoridadeCommitFalho.php <host> <arquivo com a porta> <modo>`.
 *     recusada      responde erro e não repassa: a conexão segue viva
 *     queda-antes   derruba a conexão sem repassar: o servidor desfaz
 *     queda-depois  repassa, espera o servidor confirmar e derruba sem avisar o cliente
 */
final class AutoridadeCommitFalho
{
    private function __construct(private object $conexao, private string $modo, private string $env, private string $outro) {}

    /** `$outro`, se houver, é acrescentado ao `.env` na hora do `COMMIT`, como faria outro processo. */
    public static function em(object $conexao, string $modo, string $env, string $outro = ''): object
    {
        return $modo === '' && $outro === '' ? $conexao : new self($conexao, $modo, $env, $outro);
    }

    public function __call(string $nome, array $args): mixed
    {
        return $this->conexao->$nome(...$args);
    }

    public function query(string $sql): mixed
    {
        if ($sql === 'COMMIT') {
            if ($this->outro !== '') file_put_contents($this->env, $this->outro, FILE_APPEND);
            if ($this->modo !== '') throw new PDOException('COMMIT recusado pelo teste');
        }

        return $this->conexao->query($sql);
    }

    public static function intermediario(string $host, string $aviso, string $modo): void
    {
        $servidor = stream_socket_server('tcp://127.0.0.1:0');
        file_put_contents($aviso . '.tmp', substr((string)strrchr((string)stream_socket_get_name($servidor, false), ':'), 1));
        rename($aviso . '.tmp', $aviso);
        $soquete = (string)ini_get('mysqli.default_socket');
        $destino = $host === 'localhost' && $soquete !== '' ? 'unix://' . $soquete : 'tcp://' . ($host === 'localhost' ? '127.0.0.1' : $host) . ':3306';
        $commit = "\x07\0\0\0\x03COMMIT";
        $erro = "\xff" . pack('v', 1180) . '#HY000COMMIT recusado pelo teste';
        while ($cliente = @stream_socket_accept($servidor, 60)) {
            $banco = stream_socket_client($destino);
            while (true) {
                $prontos = [$cliente, $banco];
                $nada = null;
                stream_select($prontos, $nada, $nada, 60);
                foreach ($prontos ?: [$cliente] as $origem) {
                    $dados = (string)fread($origem, 65536);
                    if ($dados === '') break 2;
                    if ($modo !== '' && $origem === $cliente && $dados === $commit) {
                        if ($modo === 'recusada') {
                            fwrite($cliente, substr(pack('V', strlen($erro)), 0, 3) . "\x01" . $erro);
                            continue;
                        }
                        if ($modo === 'queda-depois') {
                            fwrite($banco, $dados);
                            fread($banco, 65536);
                        }
                        break 2;
                    }
                    fwrite($origem === $cliente ? $banco : $cliente, $dados);
                }
            }
            fclose($cliente);
            fclose($banco);
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) AutoridadeCommitFalho::intermediario($argv[1], $argv[2], $argv[3]);

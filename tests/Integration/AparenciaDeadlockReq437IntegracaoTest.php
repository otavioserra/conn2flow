<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/**
 * REQ-437: o tema padrão gravado na transação da autoridade, com um deadlock de verdade no MariaDB.
 *
 * Exige `C2F_TEST_MARIADB` (ver AutoridadeBancoIsolado). O SQLite não tem deadlock entre linhas.
 */
final class AparenciaDeadlockReq437IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado;

    private const ANTES = '{"padrao":"original"}';

    /** O banco desfaz a transação inteira: nada pode ser gravado depois, fora dela. */
    public function testVitimaDeDeadlockNaoGravaForaDaTransacao(): void
    {
        $outra = $this->preparar();
        $outra->query('START TRANSACTION');
        // Mais escritas deste lado: o banco desfaz a transação mais leve.
        for ($i = 0; $i < 30; $i++) $outra->query('INSERT INTO usuarios_tokens VALUES (1)');
        $outra->query('SELECT * FROM variaveis WHERE id_variaveis=2 FOR UPDATE');
        $processo = $this->processo([['tema', ['ativa' => false], false]], 0, [], $pipes);
        // A escrita do tema percorre a tabela: já segura a linha 1 e espera a 2.
        $this->esperarTrava($outra);
        $outra->query("UPDATE variaveis SET valor='mudou' WHERE id_variaveis=1");
        $outra->query('COMMIT');

        self::assertSame(['erro:banco'], $this->resposta($processo, $pipes));
        self::assertStringContainsString('(1213)', (string)file_get_contents($this->pasta . '/erros.log'), 'o deadlock aconteceu');
        self::assertSame([['mudou'], [self::ANTES]], $this->valoresGravados($outra));
        $outra->query('DROP TABLE variaveis');
    }

    /** Sem disputa: o tema segue o destino da transação, nos dois sentidos. */
    public function testTemaSegueODestinoDaTransacao(): void
    {
        $outra = $this->preparar();
        self::assertSame(['GRAVOU'], $this->passos([['tema', ['ativa' => false], false]]));
        self::assertSame(self::ANTES, $this->valoresGravados($outra)[1][0]);
        self::assertSame(['GRAVOU'], $this->passos([['tema', ['ativa' => false], true]]));
        self::assertSame('{"padrao":"original","ativa":false}', $this->valoresGravados($outra)[1][0]);
        $outra->query('DROP TABLE variaveis');
    }

    private function preparar(): mysqli
    {
        $this->montar('mariadb', 'administradores');
        $conexao = $this->conexao();
        $conexao->query('DROP TABLE IF EXISTS variaveis');
        // Sem índice além da chave, como na instalação.
        $conexao->query('CREATE TABLE variaveis (id_variaveis INTEGER AUTO_INCREMENT PRIMARY KEY, language VARCHAR(10), modulo VARCHAR(255), id VARCHAR(255), valor TEXT, tipo VARCHAR(255), grupo VARCHAR(255), user_modified INTEGER DEFAULT 0) ENGINE=InnoDB');
        $conexao->query("INSERT INTO variaveis (modulo, grupo, id, valor) VALUES ('outro', NULL, 'texto', 'antes'), ('_sistema', 'aparencias', 'configuracao', '" . self::ANTES . "')");

        return $conexao;
    }

    private function valoresGravados(mysqli $conexao): array
    {
        return $conexao->query('SELECT valor FROM variaveis ORDER BY id_variaveis')->fetch_all();
    }

    private function esperarTrava(mysqli $conexao): void
    {
        // Outra conexão para olhar: o retrato da transação aberta não pode atrapalhar.
        $olho = $this->conexao();
        for ($i = 0; $i < 120; $i++) {
            if ((int)$olho->query("SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_state='LOCK WAIT'")->fetch_row()[0] > 0) return;
            usleep(250000); // Lida com intervalo menor que 0,1 s, esta tabela devolve sempre o mesmo retrato.
        }
        self::fail('A gravação do tema não chegou a esperar a linha.');
    }
}

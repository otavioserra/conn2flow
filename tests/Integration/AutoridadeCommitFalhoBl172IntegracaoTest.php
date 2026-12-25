<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/**
 * BL-172: `COMMIT` que falha depois da troca do `.env`. Antes, `autoridade_publicacao_gravar()` devolvia sucesso, com o `.env`
 * novo e o banco velho.
 *
 * A publicação leva uma escrita no banco (o nome da conta 12), como faz a tela ao salvar o tema padrão no mesmo pedido.
 */
final class AutoridadeCommitFalhoBl172IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado {
        tearDown as private apagarPasta;
    }

    private const ESCRITA = "UPDATE usuarios SET nome='novo' WHERE id_usuarios=12";
    private const RECUSADA = [false, 'AUTORIDADE_INDISPONIVEL', false];
    private const INCERTA = [false, 'ENV_WRITE_FAILED', true];

    /** @var resource|null */
    private $intermediario = null;

    protected function tearDown(): void
    {
        if ($this->intermediario !== null) {
            proc_terminate($this->intermediario);
            proc_close($this->intermediario);
        }
        $this->apagarPasta();
    }

    private function nome(): string
    {
        $linha = $this->conexao()->query('SELECT nome FROM usuarios WHERE id_usuarios=12');

        return (string)($linha instanceof PDOStatement ? $linha->fetchColumn() : $linha->fetch_row()[0]);
    }

    /** @return array{bool, string, bool} `ok`, `code` e `incerta`. */
    private function publicar(string $modo = '', string $outro = ''): array
    {
        if ($this->banco['tipo'] === 'mysqli') {
            $aviso = $this->pasta . '/porta';
            $this->intermediario = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/AutoridadeCommitFalho.php', $this->banco['host'], $aviso, $modo],
                [2 => ['file', $this->pasta . '/intermediario.log', 'a']], $pipes);
            for ($i = 0; $i < 500 && !is_file($aviso); $i++) usleep(10000);
            $this->fusos = ['porta' => (int)file_get_contents($aviso)];
        }

        return $this->passos([['gravar-sem-commit', 10, ['4'], self::ESCRITA, $modo, $outro]])[0];
    }

    #[DataProvider('motores')]
    public function testControleSemFalhaSalvaOsDoisLados(string $motor): void
    {
        $this->montar($motor, '1');
        self::assertSame([true, 'OK', false], $this->publicar());
        self::assertSame(['novo', '1,4', 'Mudou'], [$this->nome(), $this->valores()['AUTH_API_ALLOWED_PROFILES'], $this->valores()['SITE_NAME']]);
    }

    /** O banco respondeu que não confirmou: nada mudou de nenhum dos lados, e o arquivo volta byte a byte. */
    #[DataProvider('motores')]
    public function testCommitRecusadoDevolveOEnvAnterior(string $motor): void
    {
        $this->montar($motor, '1');
        $antes = $this->bytes();
        self::assertSame(self::RECUSADA, $this->publicar('recusada'));
        self::assertSame($antes, $this->bytes());
        self::assertSame('c', $this->nome());
        self::assertSame([], glob($this->pasta . '/.env-*'), 'temporário esquecido');
        // A trava e a transação foram soltas: o pedido seguinte funciona.
        $this->fusos = [];
        self::assertSame(['OK'], $this->passos([['gravar', 10, ['4'], []]]));
    }

    /** Sem injeção: a restrição adiada só é conferida no `COMMIT`, e é o próprio SQLite que recusa. */
    public function testCommitRecusadoPeloProprioBanco(): void
    {
        $this->montar('sqlite', '1');
        $this->sql('CREATE TABLE pai (id INTEGER PRIMARY KEY)');
        $this->sql('CREATE TABLE filho (pai INTEGER REFERENCES pai(id) DEFERRABLE INITIALLY DEFERRED)');
        $antes = $this->bytes();
        self::assertSame([true, self::RECUSADA], $this->passos([['sql', 'PRAGMA foreign_keys=ON'],
            ['gravar-sem-commit', 10, ['4'], 'INSERT INTO filho (pai) VALUES (99)']]));
        self::assertSame($antes, $this->bytes());
        self::assertSame(0, (int)$this->conexao()->query('SELECT COUNT(*) FROM filho')->fetchColumn());
    }

    /** Outro processo mudou o `.env` antes da volta: a mudança dele não é apagada, e o resultado diz que é preciso conferir. */
    public function testEnvMudadoPorOutroProcessoNaoEDesfeito(): void
    {
        $this->montar('sqlite', '1');
        self::assertSame(self::INCERTA, $this->publicar('recusada', "OUTRO_PROCESSO=1\n"));
        self::assertSame(['1', '1,4'], [$this->valores()['OUTRO_PROCESSO'], $this->valores()['AUTH_API_ALLOWED_PROFILES']]);
        self::assertSame('c', $this->nome());
    }

    /** Conexão que cai no `COMMIT`: o cliente vê o mesmo erro com o banco confirmado ou não. Nunca é sucesso. */
    public function testQuedaNoCommitNaoESucessoNemAfirmaQueNadaFoiSalvo(): void
    {
        foreach (['queda-antes' => 'c', 'queda-depois' => 'novo'] as $modo => $nome) {
            $this->montar('mariadb', '1');
            @unlink($this->pasta . '/porta');
            self::assertSame(self::INCERTA, $this->publicar($modo), $modo);
            self::assertSame($nome, $this->nome(), $modo);
            self::assertSame('1,4', $this->valores()['AUTH_API_ALLOWED_PROFILES'], $modo);
            self::assertStringContainsString('o .env foi trocado e o banco não confirmou', (string)file_get_contents($this->pasta . '/erros.log'));
            proc_terminate($this->intermediario);
            proc_close($this->intermediario);
            $this->intermediario = null;
        }
    }
}

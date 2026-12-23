<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/**
 * REQ-434: suspender um membro na Equipe encerra sessões, tokens OAuth (aplicativo e canal distribuído) e chaves de API na
 * mesma transação. Titular 10, membro 15; a conta 12 é de fora e não pode ser atingida.
 */
final class EquipeSuspensaoReq434IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado;

    private const VIVOS = ['sessoes' => 1, 'oauth' => 2, 'chaves' => 1];
    private const NENHUM = ['sessoes' => 0, 'oauth' => 0, 'chaves' => 0];

    #[DataProvider('motores')]
    public function testSuspenderEncerraTudoEReativarNaoDevolve(string $motor): void
    {
        $this->preparar($motor);
        self::assertSame(['OK'], $this->passos([['equipe-situacao', 10, 15, 'I']]));
        self::assertSame(['I', self::NENHUM, self::VIVOS], [$this->situacao(15), $this->acessos(15), $this->acessos(12)]);

        self::assertSame(['OK'], $this->passos([['equipe-situacao', 10, 15, 'A']]));
        self::assertSame(['A', self::NENHUM], [$this->situacao(15), $this->acessos(15)]);

        // Ativar quem já está ativo não derruba o acesso novo.
        $this->semear(15, 80);
        self::assertSame(['OK'], $this->passos([['equipe-situacao', 10, 15, 'A']]));
        self::assertSame(self::VIVOS, $this->acessos(15));
    }

    /** Membro suspenso antes desta regra ainda tem tokens gravados: nem repetir a suspensão nem reativar os deixa valer. */
    #[DataProvider('motores')]
    public function testTokensDeSuspensaoAntigaNaoVoltam(string $motor): void
    {
        foreach (['I', 'A'] as $pedido) {
            $this->preparar($motor);
            $this->sql("UPDATE usuarios SET status='I' WHERE id_usuarios=15");
            self::assertSame(['OK'], $this->passos([['equipe-situacao', 10, 15, $pedido]]));
            self::assertSame([$pedido, self::NENHUM], [$this->situacao(15), $this->acessos(15)]);
        }
    }

    /** Qualquer encerramento que falhe desfaz a suspensão e o que já tinha sido encerrado. */
    #[DataProvider('motores')]
    public function testFalhaAoEncerrarNaoSuspendePelaMetade(string $motor): void
    {
        foreach (['oauth2_tokens' => 'id_usuarios', 'usuarios_api_tokens' => 'data_modificacao'] as $tabela => $coluna) {
            $this->preparar($motor);
            $antes = $this->acessos(15);
            $this->sql("ALTER TABLE $tabela RENAME COLUMN $coluna TO fora");
            self::assertSame(['team-save-error'], $this->passos([['equipe-situacao', 10, 15, 'I']]), $tabela);
            $this->sql("ALTER TABLE $tabela RENAME COLUMN fora TO $coluna");
            self::assertSame(['A', $antes], [$this->situacao(15), $this->acessos(15)], $tabela);
        }
    }

    #[DataProvider('motores')]
    public function testSoOTitularEncerraOsAcessosDoMembro(string $motor): void
    {
        $this->preparar($motor);
        self::assertSame(['team-member-not-found', 'team-not-allowed', 'team-not-allowed'], $this->passos([
            ['equipe-situacao', 10, 12, 'I'], ['equipe-situacao', 12, 15, 'I'], ['equipe-situacao', 15, 15, 'I'],
        ]));
        self::assertSame(['A', 'A', self::VIVOS, self::VIVOS], [$this->situacao(12), $this->situacao(15), $this->acessos(12), $this->acessos(15)]);
    }

    private function preparar(string $motor): void
    {
        $this->montar($motor, '1');
        $this->sql('DELETE FROM usuarios_api_tokens');
        $this->semear(12, 60);
        $this->semear(15, 70);
    }

    private function semear(int $conta, int $chave): void
    {
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios) VALUES ($conta)");
        $this->sql("INSERT INTO oauth2_tokens (id_usuarios) VALUES ($conta), ($conta)");
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios, status) VALUES ($chave, $conta, 'A')");
    }

    private function acessos(int $conta): array
    {
        $total = [];
        foreach (['sessoes' => 'usuarios_tokens', 'oauth' => 'oauth2_tokens', 'chaves' => 'usuarios_api_tokens'] as $nome => $tabela) {
            $linha = $this->conexao()->query("SELECT COUNT(*) FROM $tabela WHERE id_usuarios=$conta" . ($nome === 'chaves' ? " AND status<>'R'" : ''));
            $total[$nome] = (int)($linha instanceof PDOStatement ? $linha->fetchColumn() : $linha->fetch_row()[0]);
        }

        return $total;
    }
}

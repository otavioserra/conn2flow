<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/Fixtures/CadastroHttpIsolado.php';

/** REQ-385 / BATCH-395: biblioteca do convite, com relógio controlado e banco com o esquema das migrations. */
final class CadastroConviteReq385Test extends TestCase
{
    private const AGORA = 1_800_000_000;
    private array $globais;
    private string $arquivo = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        global $_GESTOR, $_CONFIG, $_BANCO;
        $this->globais = [$_GESTOR, $_CONFIG, $_BANCO];
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cadastro-convite.php';
        $this->arquivo = CadastroHttpIsolado::bancoAvulso();
        $_BANCO = ['tipo' => 'sqlite', 'nome' => $this->arquivo, 'host' => '', 'usuario' => '', 'senha' => ''];
        $_CONFIG['usuario-hash-password'] = 'somente-teste';
        $_GESTOR['url-full-http-sem-lang'] = 'https://convite.invalid/';
        $_GESTOR['linguagem-padrao'] = 'pt-br';
    }

    protected function tearDown(): void
    {
        global $_GESTOR, $_CONFIG, $_BANCO;
        $_BANCO = [];
        [$_GESTOR, $_CONFIG, $_BANCO] = $this->globais;
        gc_collect_cycles();
        foreach (['', '-wal', '-shm'] as $sufixo) @unlink($this->arquivo . $sufixo);
    }

    public function testSemConviteOEstadoENenhumENadaValida(): void
    {
        self::assertSame(['estado' => 'nenhum', 'geracao' => 0, 'expira_em' => null, 'autor' => null, 'concluidos' => 0], cadastro_convite_estado(self::AGORA));
        self::assertNull(cadastro_convite_trocar(str_repeat('a', 43), self::AGORA));
        self::assertFalse(cadastro_convite_contexto_valido('', self::AGORA));
        self::assertFalse(cadastro_convite_contexto_valido(['id' => 1, 'geracao' => 1], self::AGORA));
        self::assertSame('CONVITE_CONFLITO', cadastro_convite_revogar(0, 1, self::AGORA)['code']);
    }

    public function testTokenTem32BytesENuncaChegaAoBanco(): void
    {
        $convite = $this->gerar('24h', 0);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $convite['token']);
        self::assertSame(32, strlen((string)base64_decode(strtr($convite['token'], '-_', '+/'))));
        self::assertSame(self::AGORA + 86400, $convite['expira_em']);

        $linha = $this->linhas()[0];
        self::assertSame(hash_hmac('sha256', $convite['token'] . '|https://convite.invalid/', 'somente-teste'), $linha['token_digest']);
        self::assertNotSame($convite['token'], $linha['token_digest']);
        global $_BANCO;
        $_BANCO['conexao']->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        self::assertStringNotContainsString($convite['token'], (string)file_get_contents($this->arquivo));
        self::assertStringNotContainsString($convite['token'], json_encode(cadastro_convite_estado(self::AGORA)));
    }

    public function testPrazosPropostosENenhumSemLimite(): void
    {
        self::assertSame(['1h' => 3600, '24h' => 86400, '3d' => 259200, '7d' => 604800, '30d' => 2592000], cadastro_convite_prazos());
        foreach (['', '0', '90d', '24H', 'ilimitado', null, ['24h']] as $prazo) {
            self::assertSame('CONVITE_PRAZO_INVALIDO', cadastro_convite_gerar($prazo, 0, 1, self::AGORA)['code']);
        }
        self::assertSame([], $this->linhas());
    }

    public function testRecusaExatamenteNoInstanteDoVencimento(): void
    {
        $convite = $this->gerar('1h', 0);
        $fim = self::AGORA + 3600;
        $contexto = cadastro_convite_trocar($convite['token'], $fim - 1);

        self::assertSame(1, $contexto['geracao']);
        self::assertTrue(cadastro_convite_contexto_valido($contexto, $fim - 1));
        self::assertSame('ativo', cadastro_convite_estado($fim - 1)['estado']);
        self::assertTrue(cadastro_convite_concluir($contexto, $this->inserir('antes@example.invalid'), $fim - 1)['ok']);

        foreach ([$fim, $fim + 1] as $agora) {
            self::assertNull(cadastro_convite_trocar($convite['token'], $agora));
            self::assertFalse(cadastro_convite_contexto_valido($contexto, $agora));
            self::assertSame('expirado', cadastro_convite_estado($agora)['estado']);
            self::assertSame('CONVITE_INVALIDO', cadastro_convite_concluir($contexto, $this->naoInserir(), $agora)['code']);
        }
        self::assertSame(1, $this->contas());
    }

    public function testTrocaDeLinkInvalidaOAnteriorEUmSoFicaVigente(): void
    {
        $primeiro = $this->gerar('24h', 0);
        $contexto = cadastro_convite_trocar($primeiro['token'], self::AGORA);
        $segundo = $this->gerar('7d', 1);

        self::assertSame(2, $segundo['geracao']);
        self::assertNull(cadastro_convite_trocar($primeiro['token'], self::AGORA));
        self::assertFalse(cadastro_convite_contexto_valido($contexto, self::AGORA));
        self::assertSame('CONVITE_INVALIDO', cadastro_convite_concluir($contexto, $this->naoInserir(), self::AGORA)['code']);
        self::assertSame(2, cadastro_convite_trocar($segundo['token'], self::AGORA)['geracao']);
        self::assertSame([['substituido', null], ['ativo', 1]], array_map(static fn($l) => [$l['estado'], $l['vigente']], $this->linhas()));
    }

    public function testRevogadoNaoVoltaEATelaAntigaRecebeConflito(): void
    {
        $convite = $this->gerar('24h', 0);
        $contexto = cadastro_convite_trocar($convite['token'], self::AGORA);
        $revogado = cadastro_convite_revogar(1, 1, self::AGORA);

        self::assertTrue($revogado['ok']);
        self::assertSame('revogado', cadastro_convite_estado(self::AGORA)['estado']);
        self::assertNull(cadastro_convite_trocar($convite['token'], self::AGORA));
        self::assertSame('CONVITE_INVALIDO', cadastro_convite_concluir($contexto, $this->naoInserir(), self::AGORA)['code']);
        // Quem ainda via o convite ativo não revoga de novo nem reabre o canal sem perceber.
        self::assertSame('CONVITE_CONFLITO', cadastro_convite_revogar(1, 1, self::AGORA)['code']);
        self::assertSame('CONVITE_CONFLITO', cadastro_convite_gerar('24h', 1, 1, self::AGORA)['code']);
        self::assertTrue(cadastro_convite_gerar('24h', $revogado['geracao'], 1, self::AGORA)['ok']);
    }

    public function testConviteDeOutraInstalacaoNaoValeNesta(): void
    {
        global $_GESTOR, $_CONFIG;
        $convite = $this->gerar('24h', 0);

        $_GESTOR['url-full-http-sem-lang'] = 'https://outra.invalid/';
        self::assertNull(cadastro_convite_trocar($convite['token'], self::AGORA));
        $_GESTOR['url-full-http-sem-lang'] = 'https://convite.invalid/';
        $_CONFIG['usuario-hash-password'] = 'segredo-de-outro-servidor';
        self::assertNull(cadastro_convite_trocar($convite['token'], self::AGORA));
        $_CONFIG['usuario-hash-password'] = 'somente-teste';
        self::assertNotNull(cadastro_convite_trocar($convite['token'], self::AGORA));
    }

    public function testSemOrigemHttpsOuSemSegredoNadaEEmitido(): void
    {
        global $_GESTOR, $_CONFIG;
        $_GESTOR['url-full-http-sem-lang'] = 'http://convite.invalid/';
        self::assertSame('CONVITE_INDISPONIVEL', cadastro_convite_gerar('24h', 0, 1, self::AGORA)['code']);
        $_GESTOR['url-full-http-sem-lang'] = 'https://convite.invalid/';
        $_CONFIG['usuario-hash-password'] = '';
        self::assertSame('CONVITE_INDISPONIVEL', cadastro_convite_gerar('24h', 0, 1, self::AGORA)['code']);
        self::assertSame('indisponivel', cadastro_convite_estado(self::AGORA)['estado']);
        self::assertSame([], $this->linhas());
    }

    public function testLinkUsaFragmentoEOIdiomaDoPainel(): void
    {
        self::assertSame('https://convite.invalid/pt-br/signup-invite/#c=abc', cadastro_convite_url('abc'));
        self::assertSame('https://convite.invalid/pt-br/signup-invite/#c=abc', cadastro_convite_url('abc', 'pt-br'));
        self::assertSame('https://convite.invalid/en/signup-invite/#c=abc', cadastro_convite_url('abc', 'en'));
    }

    public function testGeracaoDivergenteEConflitoEPreservaOAtual(): void
    {
        $convite = $this->gerar('24h', 0);
        foreach ([0, 2, -1] as $esperada) {
            self::assertSame('CONVITE_CONFLITO', cadastro_convite_gerar('1h', $esperada, 1, self::AGORA)['code']);
        }
        self::assertNotNull(cadastro_convite_trocar($convite['token'], self::AGORA));
        self::assertCount(1, $this->linhas());
    }

    public function testFalhaNoMeioDaTrocaPreservaOConviteAnterior(): void
    {
        global $_BANCO;
        $convite = $this->gerar('24h', 0);
        // Falha depois de o anterior já ter sido encerrado dentro da transação.
        $_BANCO['conexao']->exec("CREATE TRIGGER falha BEFORE INSERT ON cadastro_convites BEGIN SELECT RAISE(ABORT, 'falha simulada'); END");
        self::assertSame('CONVITE_INDISPONIVEL', $this->silencioso(static fn() => cadastro_convite_gerar('1h', 1, 1, self::AGORA))['code']);
        self::assertNotNull(cadastro_convite_trocar($convite['token'], self::AGORA));
        self::assertSame('ativo', cadastro_convite_estado(self::AGORA)['estado']);
        $_BANCO['conexao']->exec('DROP TRIGGER falha');
        self::assertTrue(cadastro_convite_gerar('1h', 1, 1, self::AGORA)['ok'], 'a conexão não ficou presa na transação');
    }

    public function testFalhaDeLeituraRecusaTudo(): void
    {
        global $_BANCO;
        $convite = $this->gerar('24h', 0);
        $contexto = cadastro_convite_trocar($convite['token'], self::AGORA);
        $_BANCO['conexao']->exec('ALTER TABLE cadastro_convites RENAME TO fora_do_ar');

        $this->silencioso(function () use ($convite, $contexto) {
            self::assertNull(cadastro_convite_trocar($convite['token'], self::AGORA));
            self::assertFalse(cadastro_convite_contexto_valido($contexto, self::AGORA));
            self::assertSame('indisponivel', cadastro_convite_estado(self::AGORA)['estado']);
            foreach ([cadastro_convite_gerar('24h', 1, 1, self::AGORA), cadastro_convite_revogar(1, 1, self::AGORA),
                cadastro_convite_concluir($contexto, $this->naoInserir(), self::AGORA)] as $resultado) {
                self::assertSame('CONVITE_INDISPONIVEL', $resultado['code']);
            }
        });
    }

    public function testCanalDistribuidoNaoLeNemGravaConvite(): void
    {
        global $_BANCO;
        $convite = $this->gerar('24h', 0);
        $_BANCO['distribuido'] = ['url' => 'https://remoto.invalid'];
        self::assertNull(cadastro_convite_trocar($convite['token'], self::AGORA));
        self::assertSame('CONVITE_INDISPONIVEL', cadastro_convite_gerar('24h', 1, 1, self::AGORA)['code']);
        unset($_BANCO['distribuido']);
    }

    public function testInsercaoRecusadaOuComErroDesfazAContaEAContagem(): void
    {
        $contexto = cadastro_convite_trocar($this->gerar('24h', 0)['token'], self::AGORA);
        $inserir = $this->inserir('desfeita@example.invalid');

        $recusa = cadastro_convite_concluir($contexto, static function () use ($inserir) { $inserir(); return 'email-repetido'; }, self::AGORA);
        self::assertSame(['CADASTRO_RECUSADO', 'email-repetido'], [$recusa['code'], $recusa['motivo']]);
        $erro = $this->silencioso(static fn() => cadastro_convite_concluir($contexto, static function () use ($inserir) { $inserir(); throw new RuntimeException('x'); }, self::AGORA));
        self::assertSame('CONVITE_INDISPONIVEL', $erro['code']);
        self::assertSame(0, $this->contas());
        self::assertSame(0, cadastro_convite_estado(self::AGORA)['concluidos']);
    }

    public function testOMesmoConviteServeAVariasPessoasEConta(): void
    {
        $token = $this->gerar('24h', 0)['token'];
        foreach (['a', 'b', 'c'] as $pessoa) {
            $contexto = cadastro_convite_trocar($token, self::AGORA);
            self::assertTrue(cadastro_convite_concluir($contexto, $this->inserir($pessoa . '@example.invalid'), self::AGORA)['ok']);
        }
        self::assertSame(3, cadastro_convite_estado(self::AGORA)['concluidos']);
        self::assertSame(3, $this->contas());
    }

    public function testDuasTrocasSimultaneasUmaVenceEAOutraRecebeConflito(): void
    {
        for ($rodada = 0; $rodada < 5; $rodada++) {
            $geracao = cadastro_convite_estado()['geracao'];
            $codigos = array_column($this->simultaneos([['op' => 'gerar', 'geracao' => $geracao], ['op' => 'gerar', 'geracao' => $geracao]]), 'code');
            sort($codigos);
            self::assertSame(['CONVITE_CONFLITO', 'OK'], $codigos);
            self::assertCount(1, array_filter($this->linhas(), static fn($l) => (int)$l['vigente'] === 1));
        }
    }

    public function testCliqueDuploSimultaneoCriaUmaContaSo(): void
    {
        $convite = cadastro_convite_gerar('24h', 0, 1);
        $contexto = cadastro_convite_trocar($convite['token']);
        $pedido = ['op' => 'concluir', 'contexto' => $contexto, 'email' => 'duplo@example.invalid', 'pausa' => 150000];
        $resultados = $this->simultaneos([$pedido, $pedido]);

        self::assertSame(1, count(array_filter(array_column($resultados, 'ok'))));
        self::assertContains('email-repetido', array_column($resultados, 'motivo'));
        self::assertSame(1, $this->contas());
        self::assertSame(1, cadastro_convite_estado()['concluidos']);
    }

    /** @return array<int,array> */
    private function simultaneos(array $pedidos): array
    {
        $inicio = microtime(true) + 0.6;
        $processos = [];
        foreach ($pedidos as $i => $pedido) {
            $pedido += ['banco' => ['tipo' => 'sqlite', 'nome' => $this->arquivo], 'inicio' => $inicio];
            $processos[$i] = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/Fixtures/CadastroConviteProcesso.php', json_encode($pedido)],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos[$i]);
        }
        $resultados = [];
        foreach ($processos as $i => $processo) {
            $saida = stream_get_contents($canos[$i][1]);
            $erro = stream_get_contents($canos[$i][2]);
            proc_close($processo);
            $resultados[] = json_decode((string)$saida, true) ?? self::fail('processo falhou: ' . $saida . $erro);
        }

        return $resultados;
    }

    private function gerar(string $prazo, int $esperada): array
    {
        $convite = cadastro_convite_gerar($prazo, $esperada, 1, self::AGORA);
        self::assertTrue($convite['ok'], $convite['code']);

        return $convite;
    }

    private function inserir(string $email): callable
    {
        return static fn() => banco_insert_name([['nome', 'Teste'], ['email', $email], ['status', 'A']], 'usuarios') === false ? 0 : (int)banco_last_id();
    }

    private function naoInserir(): callable
    {
        return static fn() => self::fail('a inserção não pode ser chamada');
    }

    /** As falhas simuladas escrevem no error_log do PHP. */
    private function silencioso(callable $corpo): mixed
    {
        $anterior = ini_set('error_log', $this->arquivo . '-erros.log');
        try {
            return $corpo();
        } finally {
            ini_set('error_log', (string)$anterior);
            @unlink($this->arquivo . '-erros.log');
        }
    }

    private function linhas(): array
    {
        return $this->pdo()->query('SELECT * FROM cadastro_convites ORDER BY id_cadastro_convites')->fetchAll(PDO::FETCH_ASSOC);
    }

    private function contas(): int
    {
        return (int)$this->pdo()->query("SELECT COUNT(*) FROM usuarios WHERE email LIKE '%@example.invalid'")->fetchColumn();
    }

    private function pdo(): PDO
    {
        return new PDO('sqlite:' . $this->arquivo, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
}

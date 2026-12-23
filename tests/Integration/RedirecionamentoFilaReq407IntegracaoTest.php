<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-407 / BATCH-417: e-mail registrado com o redirecionamento de teste ligado nunca chega ao destinatário real.
 *
 * Processos separados, transporte anotado, SQLite sempre. MariaDB com `C2F_TEST_MARIADB='host;usuario;senha;banco'` de um
 * banco DESCARTÁVEL `c2f_onda<n>_...`. `C2F_REQ407_LIBS=<pasta>` roda sobre bibliotecas anteriores (prova negativa).
 */
final class RedirecionamentoFilaReq407IntegracaoTest extends TestCase
{
    private const REAL = 'real@pessoa.invalid';
    private const TESTE = 'teste@caixa.invalid';
    private string $pasta = '';
    private array $banco = [];
    private PDO $pdo;
    /** @var resource[] */
    private array $processos = [];

    public static function motores(): array
    {
        return ['sqlite' => ['sqlite'], 'mariadb' => ['mariadb']];
    }

    protected function tearDown(): void
    {
        foreach ($this->processos as $processo) {
            if (!is_resource($processo)) continue;
            proc_terminate($processo);
            proc_close($processo);
        }
        if ($this->pasta === '') return;
        unset($this->pdo);
        foreach (glob($this->pasta . '/{,.}*', GLOB_BRACE) ?: [] as $arquivo) if (is_file($arquivo)) unlink($arquivo);
        rmdir($this->pasta);
    }

    #[DataProvider('motores')]
    public function testDesligarNaoEntregaOLoteDeTesteAoDestinatarioReal(string $motor): void
    {
        $this->montar($motor, self::TESTE);
        $this->rodar(['acao' => 'enfileirar', 'n' => 3, 'token' => 'teste']);
        $mudou = $this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => '']]);
        self::assertTrue($mudou['gravou']);
        $this->rodar(['acao' => 'enfileirar', 'token' => 'real']);
        $this->rodar(['acao' => 'processar']);

        self::assertSame(['real' => [self::REAL], 'teste' => [self::TESTE]], $this->destinos());
        self::assertCount(4, $this->enviados());
        self::assertSame(['desligar', 3, 0], [$mudou['avaliacao']['tipo'] ?? null, $mudou['avaliacao']['impacto']['teste'] ?? null, $mudou['avaliacao']['impacto']['reais'] ?? null]);
        // Reenviar depois continua sendo teste.
        $this->pdo->exec("UPDATE comunicacao_mensagens SET status = 'falhou' WHERE assunto = 'teste-0'");
        $id = (int)$this->pdo->query("SELECT id_comunicacao_mensagens FROM comunicacao_mensagens WHERE assunto = 'teste-0'")->fetchColumn();
        self::assertTrue($this->rodar(['acao' => 'reenviar', 'id' => $id])['aceito']);
        $this->rodar(['acao' => 'processar']);
        self::assertSame(['real' => [self::REAL], 'teste' => [self::TESTE]], $this->destinos());
        self::assertCount(5, $this->enviados());
    }

    #[DataProvider('motores')]
    public function testPromoverAProducaoTambemNaoEntregaOLoteDeTeste(string $motor): void
    {
        $this->montar($motor, self::TESTE);
        $this->rodar(['acao' => 'enfileirar', 'token' => 'teste']);
        $mudou = $this->rodar(['acao' => 'mudar', 'data' => ['APP_ENV' => 'production']]);
        $this->rodar(['acao' => 'processar']);
        self::assertSame(['teste' => [self::TESTE]], $this->destinos());
        self::assertSame([true, 'desligar'], [$mudou['gravou'], $mudou['avaliacao']['tipo'] ?? null]);
    }

    /** O consumidor leu "sem redirecionamento" e já montava a mensagem quando alguém ligou o redirecionamento. */
    #[DataProvider('motores')]
    public function testDestinoLidoAntesDaMudancaEConferidoOutraVezAntesDeEnviar(string $motor): void
    {
        $this->montar($motor, '');
        $this->rodar(['acao' => 'enfileirar', 'token' => 'real']);
        $consumidor = $this->abrir(['acao' => 'processar', 'pausar' => true]);
        $this->aguardar('montando', $consumidor);
        $mudou = $this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => self::TESTE]]);
        self::assertTrue($mudou['gravou']);
        touch($this->pasta . '/seguir');
        self::assertSame(1, $this->fechar($consumidor)['enviadas']);
        self::assertSame(['real' => [self::TESTE]], $this->destinos());
        self::assertSame(['reais' => 1, 'enviando' => 1], array_intersect_key($mudou['avaliacao']['impacto'] ?? [], ['reais' => 1, 'enviando' => 1]));
    }

    /** O consumidor começou com o redirecionamento ligado e a mensagem de teste está em montagem quando ele é desligado. */
    #[DataProvider('motores')]
    public function testDesligarComConsumidorEmExecucao(string $motor): void
    {
        $this->montar($motor, self::TESTE);
        $this->rodar(['acao' => 'enfileirar', 'n' => 2, 'token' => 'teste']);
        $consumidor = $this->abrir(['acao' => 'processar', 'pausar' => true]);
        $this->aguardar('montando', $consumidor);
        self::assertTrue($this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => '']])['gravou']);
        touch($this->pasta . '/seguir');
        self::assertSame(2, $this->fechar($consumidor)['enviadas']);
        self::assertSame(['teste' => [self::TESTE]], $this->destinos());
    }

    #[DataProvider('motores')]
    public function testMensagemAntigaSemMarcaBloqueiaODesligamentoSemEscrever(string $motor): void
    {
        $this->montar($motor, self::TESTE);
        $antes = $this->env();
        // Como a versão anterior gravava: sem marca. A primeira tem a prova na coluna; a segunda, não.
        $this->pdo->exec("INSERT INTO comunicacao_mensagens (canal, status, destinatario, destinatario_original, assunto, payload_json, data_criacao, data_modificacao) VALUES
            ('email', 'pendente', '" . self::TESTE . "', '" . self::REAL . "', 'teste-antiga', '" . $this->payload('teste-antiga') . "', '2026-12-01 00:00:00', '2026-12-01 00:00:00'),
            ('email', 'pendente', '" . self::REAL . "', NULL, 'semprova-antiga', '" . $this->payload('semprova-antiga') . "', '2026-12-01 00:00:00', '2026-12-01 00:00:00')");
        $recusa = $this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => '']]);
        self::assertSame([false, 'REDIRECIONAMENTO_BLOQUEADO', 1, 1], [$recusa['gravou'], $recusa['avaliacao']['code'] ?? null,
            $recusa['avaliacao']['impacto']['teste'] ?? null, $recusa['avaliacao']['impacto']['indefinidas'] ?? null]);
        self::assertSame($antes, $this->env(), '.env byte a byte igual');

        // A recuperação documentada: a fila termina com o redirecionamento ligado, e aí desliga.
        $this->rodar(['acao' => 'processar']);
        self::assertTrue($this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => '']])['gravou']);
        self::assertSame(['semprova' => [self::TESTE], 'teste' => [self::TESTE]], $this->destinos());
    }

    /** A→B e depois desligado: o lote vai para B, a última caixa em vigor, nunca para A, já abandonada. */
    #[DataProvider('motores')]
    public function testTesteSegueAUltimaCaixaEmVigor(string $motor): void
    {
        $this->montar($motor, 'abandonada@caixa.invalid');
        $this->rodar(['acao' => 'enfileirar', 'n' => 2, 'token' => 'teste']);
        // O consumidor começa com A em vigor e só envia depois da troca e do desligamento.
        $consumidor = $this->abrir(['acao' => 'processar', 'pausar' => true]);
        $this->aguardar('montando', $consumidor);
        self::assertTrue($this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => self::TESTE]])['gravou']);
        self::assertTrue($this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => '']])['gravou']);
        touch($this->pasta . '/seguir');
        self::assertSame(2, $this->fechar($consumidor)['enviadas']);
        self::assertSame(['teste' => [self::TESTE]], $this->destinos());

        // Religado e desligado em uma terceira caixa: o reenvio vai para ela.
        foreach (['terceira@caixa.invalid', ''] as $caixa) self::assertTrue($this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => $caixa]])['gravou']);
        unlink($this->pasta . '/enviados.jsonl');
        self::assertSame('enviado', $this->rodar(['acao' => 'reenviar', 'id' => 1])['status']);
        self::assertSame(['teste' => ['terceira@caixa.invalid']], $this->destinos());
    }

    /** Desligado à mão no arquivo, sem registro da última caixa: retém, sem gastar tentativa, até haver uma caixa. */
    #[DataProvider('motores')]
    public function testSemCaixaConfiavelRetem(string $motor): void
    {
        $this->montar($motor, self::TESTE);
        $this->rodar(['acao' => 'enfileirar', 'token' => 'teste']);
        // Outra caixa posta e retirada à mão depois de um registro antigo: o registro não vale para esta mensagem.
        foreach (['', 'MAIL_REDIRECT_TO_LAST=antiga@caixa.invalid'] as $registro) {
            file_put_contents($this->pasta . '/.env', "APP_ENV=development\nMAIL_REDIRECT_TO=" . self::TESTE . "\nGERACAO=0\n" . $registro . "\n");
            if ($registro !== '') $this->rodar(['acao' => 'enfileirar', 'token' => 'teste-manual']);
            file_put_contents($this->pasta . '/.env', "APP_ENV=development\nMAIL_REDIRECT_TO=\nGERACAO=0\n" . $registro . "\n");
            if ($registro === '') {
                for ($i = 0; $i < 6; $i++) {
                    $this->rodar(['acao' => 'processar']);
                    $this->pdo->exec("UPDATE comunicacao_mensagens SET proxima_tentativa_em = '2020-01-01 00:00:00'");
                }
            } else {
                $this->pdo->exec("UPDATE comunicacao_mensagens SET proxima_tentativa_em = '2099-01-01 00:00:00' WHERE id_comunicacao_mensagens = 1");
                $this->rodar(['acao' => 'processar']);
            }
            self::assertSame([], $this->enviados());
        }
        foreach ($this->pdo->query('SELECT status, tentativas, erro_ultimo FROM comunicacao_mensagens')->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            self::assertSame(['pendente', 0], [$linha['status'], (int)$linha['tentativas']]);
            self::assertStringStartsWith('Envio recusado: MAIL_REDIRECT_TO', $linha['erro_ultimo']);
        }
        self::assertTrue($this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => 'nova@caixa.invalid']])['gravou']);
        $this->pdo->exec("UPDATE comunicacao_mensagens SET proxima_tentativa_em = '2020-01-01 00:00:00'");
        $this->rodar(['acao' => 'processar']);
        self::assertSame(['teste' => ['nova@caixa.invalid']], $this->destinos());
    }

    /** Lote retido não gasta a cota do minuto nem segura quem vem depois dele. */
    #[DataProvider('motores')]
    public function testLoteRetidoNaoAtrasaEmailReal(string $motor): void
    {
        $this->montar($motor, '');
        $retida = $this->pdo->prepare("INSERT INTO comunicacao_mensagens (canal, status, prioridade, destinatario, destinatario_original, assunto, payload_json, proxima_tentativa_em, data_criacao, data_modificacao)
            VALUES ('email', 'pendente', 1, 'antiga@caixa.invalid', '" . self::REAL . "', ?, ?, '2026-12-01 00:00:00', '2026-12-01 00:00:00', '2026-12-01 00:00:00')");
        $payload = json_encode(json_decode($this->payload('teste'), true) + ['redirecionamento' => ['teste' => true, 'destino' => 'antiga@caixa.invalid']]);
        $this->pdo->beginTransaction();
        for ($i = 0; $i < 500; $i++) $retida->execute(['teste-' . $i, $payload]);
        $this->pdo->commit();
        $this->rodar(['acao' => 'enfileirar', 'n' => 40, 'token' => 'real']);

        $resumo = $this->rodar(['acao' => 'processar', 'limite' => 30]);
        self::assertSame(['real' => [self::REAL]], $this->destinos());
        self::assertCount(30, $this->enviados(), 'a cota inteira ficou para os reais: ' . json_encode($resumo));
        self::assertSame([500, 30], array_map('intval', $this->pdo->query("SELECT SUM(CASE WHEN status = 'pendente' AND tentativas = 0 AND erro_ultimo LIKE 'Envio recusado: MAIL_REDIRECT_TO%' THEN 1 ELSE 0 END),
            SUM(CASE WHEN reservado_em IS NOT NULL THEN 1 ELSE 0 END) FROM comunicacao_mensagens")->fetch(PDO::FETCH_NUM)));
    }

    /** `APP_ENV=production` posto no processo vence o arquivo: e-mail real nunca é desviado. */
    #[DataProvider('motores')]
    public function testVariavelDoProcessoEmProducaoNaoDesviaEmailReal(string $motor): void
    {
        $this->montar($motor, self::TESTE);
        $producao = ['variavel' => ['APP_ENV' => 'production']];
        $this->rodar(['acao' => 'enfileirar', 'token' => 'real'] + $producao);
        $this->rodar(['acao' => 'processar'] + $producao);
        self::assertSame(['real' => [self::REAL]], $this->destinos());
        self::assertSame('', $this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => 'outra@caixa.invalid']] + $producao)['avaliacao']['tipo'], 'nada muda em produção');
        // Ao contrário, o redirecionamento posto no processo vale mesmo com o arquivo sem ele.
        file_put_contents($this->pasta . '/.env', "APP_ENV=development\nMAIL_REDIRECT_TO=\nGERACAO=0\n");
        $variavel = ['variavel' => ['MAIL_REDIRECT_TO' => self::TESTE]];
        $this->rodar(['acao' => 'enfileirar', 'token' => 'teste'] + $variavel);
        $this->rodar(['acao' => 'processar'] + $variavel);
        self::assertSame(['real' => [self::REAL], 'teste' => [self::TESTE]], $this->destinos());
    }

    #[DataProvider('motores')]
    public function testReenvioDeFalhaAntigaSemProvaPedeConfirmacao(string $motor): void
    {
        $this->montar($motor, self::TESTE);
        $this->pdo->exec("INSERT INTO comunicacao_mensagens (canal, status, destinatario, assunto, payload_json, erro_ultimo, data_criacao, data_modificacao) VALUES
            ('email', 'falhou', '" . self::REAL . "', 'semprova-antiga', '" . $this->payload('semprova-antiga') . "', 'Reserva expirada', '2026-12-01 00:00:00', '2026-12-01 00:00:00')");
        $mudou = $this->rodar(['acao' => 'mudar', 'data' => ['MAIL_REDIRECT_TO' => '']]);
        self::assertSame([true, 1], [$mudou['gravou'], $mudou['avaliacao']['impacto']['falhas'] ?? null]);
        self::assertSame([false, 'sem_prova'], array_values(array_intersect_key($this->rodar(['acao' => 'reenviar', 'id' => 1]), ['aceito' => 1, 'erro' => 1])));
        self::assertSame([], $this->enviados());
        self::assertTrue($this->rodar(['acao' => 'reenviar', 'id' => 1, 'confirmado' => true])['aceito']);
        self::assertSame(['semprova' => [self::REAL]], $this->destinos());
    }

    #[DataProvider('motores')]
    public function testCorridaEntreRegistroConsumoEMudanca(string $motor): void
    {
        $this->montar($motor, '');
        $processos = [];
        foreach (['a', 'b'] as $token) $processos[] = $this->abrir(['acao' => 'enfileirar', 'n' => 60, 'token' => 'fila-' . $token, 'largada' => true]);
        $processos[] = $this->abrir(['acao' => 'enfileirar', 'n' => 30, 'token' => 'imediato-c', 'imediato' => true, 'largada' => true]);
        $consumidores = [$this->abrir(['acao' => 'processar', 'continuo' => true]), $this->abrir(['acao' => 'processar', 'continuo' => true])];
        $alternador = $this->abrir(['acao' => 'alternar', 'n' => 40, 'largada' => true]);
        usleep(400000);
        touch($this->pasta . '/largada');
        foreach ($processos as $processo) $this->fechar($processo);
        $mudancas = $this->fechar($alternador);
        self::assertSame(40, $mudancas['feitas'], 'mudar o redirecionamento não fica preso pela fila: ' . json_encode($mudancas));
        foreach ($mudancas['recusas'] as $recusa) self::assertStringStartsWith('arquivo:', $recusa);
        touch($this->pasta . '/parar');
        foreach ($consumidores as $consumidor) $this->fechar($consumidor);

        $registrados = $this->linhas('registrados.jsonl');
        self::assertCount(150, $registrados);
        $para = [];
        foreach ($this->enviados() as $envio) $para[$this->token($envio['assunto'])][] = $envio['para'];
        $estados = array_count_values(array_column($registrados, 'estado'));
        self::assertGreaterThan(0, $estados['ligado'] ?? 0, json_encode($estados));
        self::assertGreaterThan(0, $estados['desligado'] ?? 0, json_encode($estados));
        foreach ($registrados as $registro) {
            self::assertCount(1, $para[$registro['token']] ?? [], $registro['token'] . ': enviada uma vez, nunca descartada');
            if ($registro['estado'] === 'ligado') self::assertSame([self::TESTE], $para[$registro['token']][0], $registro['token']);
        }
    }

    // ===== apoio

    private function montar(string $motor, string $redirecionar): void
    {
        $this->banco = [];
        $this->pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda2_f_' . bin2hex(random_bytes(6));
        if ($motor === 'mariadb') {
            $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
            if (count($partes) !== 4) {
                $this->pasta = '';
                self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
            }
            if (!preg_match('/^c2f_onda\d+_/', $partes[3])) {
                $this->pasta = '';
                self::fail('Banco sem nome descartável');
            }
            $this->banco = ['dsn' => "mysql:host=$partes[0];dbname=$partes[3];charset=utf8mb4", 'usuario' => $partes[1], 'senha' => $partes[2]];
        }
        mkdir($this->pasta, 0700);
        if ($motor === 'sqlite') $this->banco = ['dsn' => 'sqlite:' . $this->pasta . '/banco.sqlite'];
        $this->pdo = new PDO($this->banco['dsn'], $this->banco['usuario'] ?? null, $this->banco['senha'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($motor === 'sqlite') $this->pdo->exec('PRAGMA journal_mode = WAL');
        // A conexão do teste fica parada enquanto os processos trabalham; há servidor com wait_timeout de 10 s.
        else $this->pdo->exec('SET SESSION wait_timeout = 600');
        $this->pdo->exec('DROP TABLE IF EXISTS comunicacao_mensagens');
        $this->pdo->exec('CREATE TABLE comunicacao_mensagens (id_comunicacao_mensagens INTEGER PRIMARY KEY ' . ($motor === 'sqlite' ? 'AUTOINCREMENT' : 'AUTO_INCREMENT') . ',
            id_hosts INTEGER NULL, canal VARCHAR(32) NOT NULL DEFAULT \'email\', status VARCHAR(24) NOT NULL DEFAULT \'pendente\', prioridade INTEGER NOT NULL DEFAULT 2,
            destinatario VARCHAR(255) NULL, destinatario_original VARCHAR(255) NULL, assunto VARCHAR(255) NULL, payload_json LONGTEXT NULL,
            chave_idempotencia VARCHAR(128) NULL UNIQUE, tentativas INTEGER NOT NULL DEFAULT 0, max_tentativas INTEGER NOT NULL DEFAULT 4,
            proxima_tentativa_em DATETIME NULL, reservado_em DATETIME NULL, erro_ultimo TEXT NULL, enviado_em DATETIME NULL,
            data_criacao DATETIME NOT NULL, data_modificacao DATETIME NOT NULL)' . ($motor === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'));
        file_put_contents($this->pasta . '/.env', "# comentário\r\nAPP_ENV=development\nMAIL_REDIRECT_TO=$redirecionar\nGERACAO=0\nOUTRA='intacto # e \$x'\n");
        touch($this->pasta . '/.env.lock');
    }

    private function payload(string $assunto): string
    {
        return json_encode(['sender' => ['from' => 'de@site.invalid'], 'recipients' => [['email' => self::REAL]], 'message' => ['subject' => $assunto, 'body' => 'x']]);
    }

    /** @return array{0:resource,1:array} */
    private function abrir(array $passo): array
    {
        $libs = (string)getenv('C2F_REQ407_LIBS');
        $passo += ['pasta' => $this->pasta] + ($libs !== '' ? ['libs' => $libs] : []) + $this->banco;
        $processo = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/RedirecionamentoFilaProcesso.php', json_encode($passo)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos, null,
            // O PHPUnit define APP_ENV, e variável do processo vence o `.env`.
            array_diff_key(getenv(), ['APP_ENV' => 1, 'MAIL_REDIRECT_TO' => 1]));
        self::assertIsResource($processo);
        $this->processos[] = $processo;

        return [$processo, $canos];
    }

    private function fechar(array $aberto): array
    {
        $saida = (string)stream_get_contents($aberto[1][1]);
        $erro = (string)stream_get_contents($aberto[1][2]);
        self::assertSame(0, proc_close($aberto[0]), $saida . $erro);

        return $saida === '' ? [] : (array)json_decode($saida, true, 16, JSON_THROW_ON_ERROR);
    }

    private function rodar(array $passo): array
    {
        return $this->fechar($this->abrir($passo));
    }

    /** Espera o sinal enquanto o processo viver; ele termina sozinho no próprio prazo. */
    private function aguardar(string $arquivo, array $aberto): void
    {
        while (!is_file($this->pasta . '/' . $arquivo) && proc_get_status($aberto[0])['running']) { usleep(10000); clearstatcache(); }
        self::assertFileExists($this->pasta . '/' . $arquivo);
    }

    private function linhas(string $arquivo): array
    {
        return array_map(static fn($linha) => json_decode($linha, true), @file($this->pasta . '/' . $arquivo, FILE_IGNORE_NEW_LINES) ?: []);
    }

    private function enviados(): array
    {
        return $this->linhas('enviados.jsonl');
    }

    /** O assunto redirecionado ganha um prefixo. */
    private function token(string $assunto): string
    {
        return preg_match('/([a-z]+(?:-[a-z]+)?-\d+|[a-z]+-antiga)$/', $assunto, $m) ? $m[1] : $assunto;
    }

    /** @return array<string,string[]> início do token => destinatários distintos */
    private function destinos(): array
    {
        $destinos = [];
        foreach ($this->enviados() as $envio) $destinos[strtok($this->token($envio['assunto']), '-')][] = implode(',', $envio['para']);
        ksort($destinos);

        return array_map(static fn($para) => array_values(array_unique($para)), $destinos);
    }

    private function env(): string
    {
        return (string)file_get_contents($this->pasta . '/.env');
    }
}

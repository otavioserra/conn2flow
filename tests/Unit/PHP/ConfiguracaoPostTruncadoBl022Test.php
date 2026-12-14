<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-355 / BATCH-365 — BL-022: POST truncado por `max_input_vars` não apaga variáveis.
 *
 * O salvar do widget de configuração trata "variável que não veio" como exclusão. Sem o
 * sentinela do fim do formulário (ou sem `variaveis-total`), a gravação inteira é recusada e o
 * banco fica intocado (DEC-136).
 */
final class ConfiguracaoPostTruncadoBl022Test extends TestCase
{
    private array $bancoOriginal;
    private array $gestorOriginal;

    public static function setUpBeforeClass(): void
    {
        global $_GESTOR;
        // A biblioteca lê rótulos ao ser incluída; o cache evita ir ao banco.
        $_GESTOR['variaveis']['configuracao'] = $_GESTOR['variaveis']['configuracao'] ?? [];
        $_GESTOR['variaveis']['configuracao']['save-refused-incomplete-post'] = 'recusado';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/configuracao.php';
    }

    protected function setUp(): void
    {
        global $_BANCO, $_GESTOR;
        $this->bancoOriginal = $_BANCO;
        $this->gestorOriginal = $_GESTOR;

        $_BANCO = ['tipo' => 'sqlite', 'conexao' => banco_sqlite_conectar(':memory:')];
        $_BANCO['conexao']->exec(
            'CREATE TABLE variaveis (
                id_variaveis INTEGER PRIMARY KEY AUTOINCREMENT,
                language VARCHAR(10), modulo VARCHAR(100), id VARCHAR(255), valor TEXT,
                tipo VARCHAR(50), grupo VARCHAR(255), descricao TEXT, user_modified INTEGER DEFAULT 0
            )'
        );
        foreach (['a', 'b', 'c'] as $i => $id) {
            $_BANCO['conexao']->exec("INSERT INTO variaveis (language, modulo, id, valor, tipo) VALUES ('pt-br', 'meu-modulo', '$id', 'valor-$id', 'string')");
        }
    }

    protected function tearDown(): void
    {
        global $_BANCO, $_GESTOR;
        $_BANCO = $this->bancoOriginal;
        $_GESTOR = $this->gestorOriginal;
    }

    private function contar(): int
    {
        global $_BANCO;
        return (int)$_BANCO['conexao']->query("SELECT COUNT(*) FROM variaveis WHERE modulo='meu-modulo'")->fetchColumn();
    }

    private function salvar(array $requisicao): array
    {
        return configuracao_administracao_salvar([
            'modulo' => 'meu-modulo',
            'linguagemCodigo' => 'pt-br',
            'tabela' => ['nome' => 'modulos', 'id' => 'id', 'status' => 'status', 'versao' => 'versao', 'data_modificacao' => 'data_modificacao'],
            'requisicao' => $requisicao,
            'alertar' => false,
        ]);
    }

    /** POST completo, sem alterações: 3 linhas + total + sentinela. */
    private function postCompleto(): array
    {
        return [
            'ref-0' => '1', 'valor-0' => 'valor-a',
            'ref-1' => '2', 'valor-1' => 'valor-b',
            'ref-2' => '3', 'valor-2' => 'valor-c',
            'variaveis-total' => '3',
            'variaveis-sentinela' => '1',
        ];
    }

    public function testPostIntegroExigeSentinelaETotal(): void
    {
        self::assertTrue(configuracao_post_integro($this->postCompleto())['ok']);

        $semSentinela = $this->postCompleto();
        unset($semSentinela['variaveis-sentinela']);
        self::assertSame('sentinela-ausente', configuracao_post_integro($semSentinela)['motivo']);

        $semTotal = $this->postCompleto();
        unset($semTotal['variaveis-total']);
        self::assertSame('total-ausente', configuracao_post_integro($semTotal)['motivo']);

        $divergente = $this->postCompleto();
        $divergente['ref-7'] = '9';
        self::assertSame('contagem-divergente', configuracao_post_integro($divergente)['motivo']);

        self::assertFalse(configuracao_post_integro([])['ok'], 'POST vazio (post_max_size estourado)');
    }

    public function testPostTruncadoPorMaxInputVarsNaoApagaNada(): void
    {
        // Simula o corte do PHP: só os primeiros N campos chegam, na ordem do formulário.
        $truncado = array_slice($this->postCompleto(), 0, 2, true);

        $r = $this->salvar($truncado);

        self::assertFalse($r['ok']);
        self::assertSame('sentinela-ausente', $r['motivo']);
        self::assertSame(3, $this->contar(), 'nenhuma variável pode ser apagada');
    }

    public function testPostVazioNaoApagaNada(): void
    {
        $r = $this->salvar([]);

        self::assertFalse($r['ok']);
        self::assertSame(3, $this->contar());
    }

    public function testIdentificadorDeModuloInvalidoEhRecusadoAntesDoSql(): void
    {
        $r = configuracao_administracao_salvar([
            'modulo' => "x' OR '1'='1",
            'linguagemCodigo' => 'pt-br',
            'tabela' => ['nome' => 'modulos', 'id' => 'id', 'status' => 'status', 'versao' => 'versao', 'data_modificacao' => 'data_modificacao'],
            'requisicao' => $this->postCompleto(),
            'alertar' => false,
        ]);

        self::assertFalse($r['ok']);
        self::assertSame('identificador-invalido', $r['motivo']);
        self::assertSame(3, $this->contar());
    }

    public function testPostCompletoSemMudancasGravaNormalmente(): void
    {
        $r = $this->salvar($this->postCompleto());

        self::assertTrue($r['ok']);
        self::assertSame(3, $this->contar());
    }

    public function testExclusaoExplicitaComPostCompletoMenosUmRef(): void
    {
        // O botão excluir remove a linha: chega o POST íntegro (sentinela + total) sem o ref-1.
        $post = $this->postCompleto();
        unset($post['ref-1'], $post['valor-1']);

        self::assertTrue(configuracao_post_integro($post)['ok']);
        self::assertSame([2], configuracao_variaveis_removidas([1, 2, 3], $post));
        self::assertSame([], configuracao_variaveis_removidas([1, 2, 3], $this->postCompleto()));

        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/configuracao.php');
        self::assertStringContainsString('foreach(configuracao_variaveis_removidas(array_keys($banco_antes), $_REQUISICAO) as $ref)', $fonte);
    }

    public function testHostsSalvarTambemRecusaPostTruncado(): void
    {
        $requestOriginal = $_REQUEST;
        try {
            $_REQUEST = ['variaveis-total' => '3', 'ref-0' => '1', 'valor-0' => 'x'];
            $r = configuracao_hosts_salvar([
                'modulo' => 'meu-modulo', 'linguagemCodigo' => 'pt-br', 'tabela' => ['nome' => 'modulos'], 'alertar' => false,
            ]);
            self::assertSame('sentinela-ausente', $r['recusado']);

            $_REQUEST = $this->postCompleto();
            $r = configuracao_hosts_salvar([
                'modulo' => "x' OR '1", 'linguagemCodigo' => 'pt-br', 'tabela' => ['nome' => 'modulos'], 'alertar' => false,
            ]);
            self::assertSame('identificador-invalido', $r['recusado']);
            self::assertSame(3, $this->contar());
        } finally {
            $_REQUEST = $requestOriginal;
        }
    }

    public function testWidgetTerminaComSentinelaEMensagemExisteNosIdiomas(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/configuracao.php');
        self::assertStringContainsString('name="variaveis-sentinela" value="1"', $fonte);

        foreach (['pt-br', 'en'] as $idioma) {
            $variaveis = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/variables.json"), true);
            $ids = array_column(array_filter($variaveis, fn($v) => ($v['modulo'] ?? '') === 'configuracao'), 'value', 'id');
            self::assertArrayHasKey('save-refused-incomplete-post', $ids, $idioma);
            self::assertNotSame('', trim((string)$ids['save-refused-incomplete-post']));
        }
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-355 / BATCH-365 — BL-022: POST truncado por `max_input_vars` não apaga variáveis.
 *
 * Sem os controles do início (`variaveis-ids`, `variaveis-excluidas`) e do fim (`variaveis-total`,
 * sentinela) do formulário, a gravação inteira é recusada e o banco fica intocado (DEC-136). A
 * exclusão é declarada, nunca deduzida da ausência. O corte real do PHP está em
 * tests/Integration/ConfiguracaoPostTruncadoReq442Test.php.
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
        $_GESTOR['variaveis']['configuracao']['save-refused-outdated-form'] = 'recarregue';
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

    private function valor(string $id): string
    {
        global $_BANCO;
        return (string)$_BANCO['conexao']->query("SELECT valor FROM variaveis WHERE modulo='meu-modulo' AND id='$id'")->fetchColumn();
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

    /** POST completo, sem alterações, na ordem do formulário: controle, 3 linhas, total e sentinela. */
    private function postCompleto(): array
    {
        return [
            'variaveis-ids' => '1,2,3', 'variaveis-excluidas' => '',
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
        $truncado = array_slice($this->postCompleto(), 0, 4, true);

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

    public function testLinhaQueFaltaSemExclusaoDeclaradaRecusaTudo(): void
    {
        $post = $this->postCompleto();
        $post['valor-0'] = 'mudou';
        unset($post['ref-1'], $post['valor-1']);

        $r = $this->salvar($post);

        self::assertSame(['ok' => false, 'motivo' => 'contagem-divergente'], $r);
        self::assertSame(3, $this->contar());
        self::assertSame('valor-a', $this->valor('a'), 'a mudança que chegou também não é gravada');
    }

    public function testChamadorAntigoSemControleNaoGravaNemApaga(): void
    {
        foreach (['variaveis-ids', 'variaveis-excluidas'] as $campo) {
            $post = $this->postCompleto();
            $post['valor-0'] = 'mudou';
            unset($post[$campo]);
            self::assertSame('controle-ausente', $this->salvar($post)['motivo'], $campo);
        }
        foreach (['1,2,3 OR 1=1', "1,2,3\n", '1,,3', 'a', ['1']] as $invalido) {
            self::assertSame('controle-ausente', $this->salvar(['variaveis-ids' => $invalido] + $this->postCompleto())['motivo']);
        }
        self::assertSame(3, $this->contar());
        self::assertSame('valor-a', $this->valor('a'));
    }

    public function testMensagemDaRecusaSegueACausa(): void
    {
        $completo = $this->postCompleto();
        $casos = [
            'recusado' => [array_slice($completo, 0, 4, true), array_diff_key($completo, ['variaveis-total' => 1]), []],
            'recarregue' => [array_diff_key($completo, ['variaveis-ids' => 1]), array_diff_key($completo, ['ref-1' => 1]), $completo + ['ref-7' => '9']],
        ];
        foreach ($casos as $mensagem => $posts) {
            foreach ($posts as $post) {
                $motivo = configuracao_post_integro($post)['motivo'];
                self::assertNotSame('', $motivo);
                self::assertSame($mensagem, configuracao_recusa_mensagem($motivo), $motivo);
            }
        }
    }

    public function testVariavelExcluidaEPresenteEhContradicao(): void
    {
        $r = $this->salvar(['variaveis-excluidas' => '2'] + $this->postCompleto());

        self::assertSame('contagem-divergente', $r['motivo']);
        self::assertSame(3, $this->contar());
    }

    public function testExcluidaQueATelaNaoMostrouEhIgnorada(): void
    {
        $post = ['variaveis-ids' => '1,2', 'variaveis-excluidas' => '3'] + $this->postCompleto();
        unset($post['ref-2'], $post['valor-2']);

        self::assertTrue($this->salvar($post)['ok']);
        self::assertSame(3, $this->contar());
    }

    public function testExclusaoDeclaradaNaTela(): void
    {
        // O botão excluir remove a linha e declara o id em `variaveis-excluidas`.
        $post = ['variaveis-excluidas' => '2'] + $this->postCompleto();
        unset($post['ref-1'], $post['valor-1']);

        self::assertTrue(configuracao_post_integro($post)['ok']);
        self::assertSame([2], configuracao_variaveis_removidas([1, 2, 3], $post));
        self::assertSame([], configuracao_variaveis_removidas([1, 2, 3], $this->postCompleto()));
        self::assertSame([], configuracao_variaveis_removidas([1, 2, 3, 4], $this->postCompleto()), 'variável criada depois de a tela abrir');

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
            self::assertStringContainsString('max_input_vars', $ids['save-refused-incomplete-post']);
            self::assertStringNotContainsString('max_input_vars', $ids['save-refused-outdated-form']);
            self::assertStringContainsString($idioma === 'en' ? 'Reload the page' : 'Recarregue a página', $ids['save-refused-outdated-form']);
        }
    }
}

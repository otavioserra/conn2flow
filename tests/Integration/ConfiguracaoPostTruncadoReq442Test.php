<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-442 / BATCH-452 (BL-022): as duas telas de variáveis no Gestor real, por HTTP, com o PHP servidor em
 * `max_input_vars=100`. O corte do POST é o do próprio PHP, não uma simulação.
 *
 * `modulos` tem 85 variáveis na semente (mais de 170 campos) e é cortado; `variables` tem 3 e chega inteiro.
 */
final class ConfiguracaoPostTruncadoReq442Test extends TestCase
{
    private const SENHA = 'OperadorReq442!';
    private const LIMITE = 100;
    private static ?CadastroHttpIsolado $app = null;
    private static CadastroHttpVisitante $admin;
    private static string $semente = '';

    public static function setUpBeforeClass(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');

        // `max_input_vars` não muda em execução: vai num .ini extra, lido depois dos padrões da instalação.
        $pasta = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req442-ini-' . bin2hex(random_bytes(6));
        mkdir($pasta, 0700);
        file_put_contents($pasta . '/limite.ini', 'max_input_vars=' . self::LIMITE . "\n");
        $anterior = getenv('PHP_INI_SCAN_DIR');
        putenv('PHP_INI_SCAN_DIR=' . ($anterior === false ? '' : $anterior) . PATH_SEPARATOR . $pasta);
        try {
            self::$app = CadastroHttpIsolado::iniciar([], static function (PDO $banco, string $workspace): void {
                file_put_contents($workspace . '/preludio.php', "<?php\nheader('X-Teste-Max-Input-Vars: ' . ini_get('max_input_vars'));\n");
                // Textos que já estão em `resources/` e ainda não foram compilados em `db/data`. Depois da compilação não faz nada.
                foreach (json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/resources/pt-br/variables.json'), true) as $v) {
                    if (!str_starts_with($v['id'], 'save-refused-')) continue;
                    $banco->prepare("INSERT INTO variaveis (modulo, id, language, valor, tipo) SELECT ?1, ?2, 'pt-br', ?3, 'string'
                        WHERE NOT EXISTS (SELECT 1 FROM variaveis WHERE modulo = ?1 AND id = ?2 AND language = 'pt-br')")->execute([$v['modulo'], $v['id'], $v['value']]);
                }
                $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_ARGON2I)]);
            });
        } finally {
            putenv('PHP_INI_SCAN_DIR' . ($anterior === false ? '' : '=' . $anterior));
            unlink($pasta . '/limite.ini');
            rmdir($pasta);
        }

        self::$admin = self::$app->visitante('203.0.113.42');
        $formulario = self::$admin->get('signin/')->campos('_gestor-form-logar');
        self::$admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $formulario);
        self::$semente = (string)file_get_contents(self::$app->banco());
    }

    public static function tearDownAfterClass(): void
    {
        self::$app?->encerrar();
        self::$app = null;
    }

    public static function telas(): array
    {
        return ['Módulos' => ['modulos/variaveis/'], 'Variáveis' => ['variables/']];
    }

    #[DataProvider('telas')]
    public function testPostCortadoPeloPhpNaoGravaNadaEMostraOErro(string $tela): void
    {
        $antes = $this->variaveis('modulos');
        self::assertCount(85, $antes);
        $campos = $this->formulario($tela, 'modulos');
        self::assertGreaterThan(self::LIMITE, count($campos));
        // A primeira linha chega antes do corte: também não pode ser gravada.
        self::assertArrayHasKey('valor-0', array_slice($campos, 0, self::LIMITE, true));
        $campos['valor-0'] = 'mudou';

        $resposta = self::$admin->post($tela, $campos);

        self::assertSame((string)self::LIMITE, $resposta->cabecalho('X-Teste-Max-Input-Vars'));
        self::assertSame(302, $resposta->status);
        self::assertSame($antes, $this->variaveis('modulos'));
        $html = self::$admin->get($tela . '?id=modulos')->html;
        self::assertStringContainsString('max_input_vars', $html);
        self::assertStringContainsString('Nada foi salvo', $html);
        self::assertStringNotContainsString('Recarregue a página e refaça', $html);
    }

    #[DataProvider('telas')]
    public function testPostIntegroSalvaIncluiEExcluiSoOQueATelaDeclarou(string $tela): void
    {
        $antes = $this->variaveis('variables');
        self::assertCount(3, $antes);
        [$mudada, $excluida, $mantida] = array_keys($antes);
        $campos = $this->formulario($tela, 'variables');
        self::assertLessThan(self::LIMITE, count($campos));
        self::assertSame(implode(',', array_keys($antes)), $campos['variaveis-ids']);
        self::assertSame('', $campos['variaveis-excluidas']);

        // Entre abrir a tela e salvar, uma atualização cria outra variável no mesmo módulo.
        $this->escrita()->exec("INSERT INTO variaveis (modulo, id, language, valor, tipo) VALUES ('variables', 'criada-no-meio', 'pt-br', 'fica', 'string')");

        // Como o configuracao.js: a linha excluída sai da tela e o id é declarado; a nova entra com o próximo número.
        unset($campos['ref-1'], $campos['valor-1']);
        $novo = ['variaveis-excluidas' => (string)$excluida, 'valor-0' => "novo ' valor", 'variaveis-total' => '4',
            'id-3' => 'incluida-na-tela', 'tipo-3' => 'string', 'grupo-3' => '', 'descricao-3' => '', 'valor-3' => 'v'];
        self::assertSame(302, self::$admin->post($tela, $novo + $campos)->status);

        $depois = $this->variaveis('variables');
        self::assertSame("novo ' valor", $depois[$mudada]['valor']);
        self::assertArrayNotHasKey($excluida, $depois);
        self::assertSame($antes[$mantida], $depois[$mantida]);
        $valores = array_column($depois, 'valor', 'id');
        self::assertSame(['fica', 'v'], [$valores['criada-no-meio'], $valores['incluida-na-tela']]);
        self::assertCount(4, $depois);
        self::assertStringNotContainsString('Nada foi salvo', self::$admin->get($tela . '?id=variables')->html);
    }

    #[DataProvider('telas')]
    public function testLinhaSumidaSemDeclaracaoEFormularioAntigoSaoRecusados(string $tela): void
    {
        $antes = $this->variaveis('variables');
        $sumida = $this->formulario($tela, 'variables');
        unset($sumida['ref-1'], $sumida['valor-1']);
        $antigo = array_diff_key($this->formulario($tela, 'variables'), ['variaveis-ids' => 1, 'variaveis-excluidas' => 1]);

        foreach ([$sumida, $antigo] as $campos) {
            self::$admin->post($tela, ['valor-0' => 'mudou'] + $campos);
            self::assertSame($antes, $this->variaveis('variables'));
            $html = self::$admin->get($tela . '?id=variables')->html;
            self::assertStringContainsString('Nada foi salvo', $html);
            self::assertStringContainsString('Recarregue a página e refaça', $html);
            self::assertStringNotContainsString('max_input_vars', $html, 'não houve corte');
        }
    }

    #[DataProvider('telas')]
    public function testModuloComAspasNaoQuebraNemAlteraOSql(string $tela): void
    {
        $antes = $this->variaveis();
        $campos = $this->formulario($tela, 'variables');
        foreach (["x' OR '1'='1", "variables'", 'x\\'] as $id) {
            self::assertLessThan(500, self::$admin->post($tela, ['_gestor-registro-id' => $id, 'valor-0' => 'mudou'] + $campos)->status, $id);
            self::assertLessThan(500, self::$admin->get($tela . '?id=' . rawurlencode($id))->status, $id);
        }
        self::assertSame($antes, $this->variaveis());
        self::assertDoesNotMatchRegularExpression('/syntax error|PHP Fatal/i', self::$app->log('servidor'));
    }

    protected function setUp(): void
    {
        // Cada caso parte da mesma semente, sem subir outro servidor; a sessão do operador está no banco copiado.
        file_put_contents(self::$app->banco(), self::$semente);
    }

    private function escrita(): PDO
    {
        return new PDO('sqlite:' . self::$app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @return array<int,array<string,mixed>> Por id_variaveis, na ordem da tela. */
    private function variaveis(?string $modulo = null): array
    {
        $linhas = self::$app->consultar("SELECT id_variaveis, id, valor, tipo, grupo, descricao FROM variaveis WHERE language = 'pt-br'"
            . ($modulo === null ? '' : ' AND modulo = ?') . ' ORDER BY id ASC', $modulo === null ? [] : [$modulo]);

        return array_column($linhas, null, 'id_variaveis');
    }

    /** Campos que o navegador enviaria, na ordem da página. Os modelos de item saem, como o configuracao.js faz ao iniciar. */
    private function formulario(string $tela, string $modulo): array
    {
        $resposta = self::$admin->get($tela . '?id=' . $modulo);
        self::assertSame(200, $resposta->status, $resposta->local . self::$app->log('servidor'));
        $dom = new DOMDocument();
        self::assertTrue(@$dom->loadHTML('<?xml encoding="UTF-8">' . $resposta->html));
        $xpath = new DOMXPath($dom);
        $form = $xpath->query('//form[.//input[@name="variaveis-total"]]')->item(0);
        self::assertNotNull($form);
        $campos = [];
        foreach ($xpath->query('.//*[self::input or self::textarea or self::select][@name][not(ancestor::*[contains(@class, "modeloItens")])]', $form) as $campo) {
            $tipo = $campo->getAttribute('type');
            if (in_array($tipo, ['submit', 'button', 'file'], true)) continue;
            if (in_array($tipo, ['checkbox', 'radio'], true) && !$campo->hasAttribute('checked')) continue;
            $campos[$campo->getAttribute('name')] = match ($campo->nodeName) {
                'textarea' => $campo->textContent,
                'select' => (string)$xpath->evaluate('string(.//option[@selected]/@value)', $campo),
                default => $campo->getAttribute('value'),
            };
        }
        self::assertLessThan(20, array_search('variaveis-ids', array_keys($campos), true), 'o controle vem antes das linhas');
        self::assertSame($modulo, $campos['_gestor-registro-id'] ?? null);

        return $campos;
    }
}

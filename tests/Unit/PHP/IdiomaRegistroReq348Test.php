<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;

/** REQ-348: editar/clonar registro de outro idioma (`record_lang`) sem trocar o idioma do painel. */
final class IdiomaRegistroReq348Test extends TestCase
{
    private static function fixture(): array
    {
        $script = CONN2FLOW_ROOT.'/tests/Fixtures/idioma-registro-req348.php';
        $saida = shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>&1');
        $dados = json_decode((string)$saida, true);
        self::assertIsArray($dados, (string)$saida);
        return $dados;
    }

    public function testRecordLangSoAceitaIdiomaDaAllowlistEPreservaOPainel(): void
    {
        $dados = self::fixture();
        self::assertSame(['ausente' => 'pt-br', 'valido' => 'en', 'painel' => 'pt-br', 'invalido' => 'pt-br',
            'sqli' => 'pt-br', 'array' => 'pt-br', 'vazio' => 'pt-br'], $dados['idioma']);
        self::assertSame('pt-br', $dados['painelPreservado']);
        self::assertSame('pt-br', $dados['painelFinal']);
        foreach ($dados['url'] as $caso => $url) {
            self::assertSame($caso === 'valido' ? 'admin-paginas/editar/?id=home&record_lang=en' : 'admin-paginas/editar/?id=home', $url, $caso);
        }
        self::assertSame('https://c2f.test/admin-paginas/editar/?record_lang=en', $dados['urlSemQuery']);
        self::assertSame('admin-paginas/editar/?id=home&record_lang=en#aba', $dados['urlComFragmento']);
        self::assertSame('admin-paginas/editar/?id=home&record_lang=en', $dados['urlJaTem']);
    }

    public function testCarregamentoEDuplicidadeUsamOIdiomaDoRegistro(): void
    {
        $dados = self::fixture();
        self::assertSame("WHERE id='home' AND language='en' AND status!='D'", $dados['sqlCarregar']);
        self::assertTrue($dados['duplicidade']);
        self::assertStringContainsString("language='en'", $dados['sqlDuplicidade']);
        self::assertStringNotContainsString("language='pt-br'", $dados['sqlDuplicidade']);
    }

    public function testAvisoAparecaSoEmEditarClonarDeOutroIdioma(): void
    {
        $dados = self::fixture();
        self::assertStringContainsString('c2fc-alerta-info', $dados['avisoEditar']);
        self::assertStringContainsString('Editando registro em: English (en)', $dados['avisoEditar']);
        self::assertStringContainsString('data-record-lang="en"', $dados['avisoEditar']);
        self::assertStringContainsString('Clonando registro em: English (en)', $dados['avisoClonar']);
        self::assertStringContainsString('ui info message', $dados['avisoLegado']);
        foreach (['avisoListar', 'avisoMesmoIdioma', 'avisoInvalido'] as $caso) self::assertSame('', $dados[$caso], $caso);
    }

    public function testVariaveisDoAvisoExistemNosDoisIdiomas(): void
    {
        foreach (['pt-br', 'en'] as $lang) {
            $ids = array_column(json_decode(file_get_contents(CONN2FLOW_GESTOR_ROOT.'/resources/'.$lang.'/variables.json'), true), 'id');
            foreach (['record-language-editing', 'record-language-cloning', 'record-language-hint',
                'record-language-name-pt-br', 'record-language-name-en'] as $id) {
                self::assertContains($id, $ids, $lang.' '.$id);
            }
        }
    }

    /** Nos 21 módulos multilíngues, editar/clonar consultam e gravam no idioma do registro; só a UI fica no painel. */
    public function testModulosMultilinguesUsamIdiomaDoRegistroEmEditarClonar(): void
    {
        $arquivos = glob(CONN2FLOW_GESTOR_ROOT.'/modulos/*/*.php');
        $modulos = array_values(array_filter($arquivos, fn($f) => str_contains((string)file_get_contents($f), 'listar_idiomas')));
        self::assertCount(21, $modulos);
        foreach ($modulos as $arquivo) {
            $codigo = (string)file_get_contents($arquivo);
            preg_match_all('/^function\s+(\w+_(?:editar|clonar))\s*\(.*?^\}/ms', $codigo, $funcoes, PREG_SET_ORDER);
            foreach ($funcoes as [$corpo, $nome]) {
                $semUi = str_replace("['resources'][\$_GESTOR['linguagem-codigo']]", '', $corpo);
                self::assertStringNotContainsString("\$_GESTOR['linguagem-codigo']", $semUi, basename($arquivo).' '.$nome);
                foreach (preg_split('/\R/', $corpo) as $linha) {
                    if (str_contains($linha, 'gestor_redirecionar(') && str_contains($linha, '/editar/')) {
                        self::assertStringContainsString('gestor_idioma_registro_url(', $linha, basename($arquivo).' '.$nome);
                    }
                }
            }
        }
    }

    public function testFormulariosEAjaxMantemRecordLang(): void
    {
        $interface = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT.'/bibliotecas/interface.php');
        self::assertStringNotContainsString("\"#form-action#\",\$_GESTOR['url-raiz']", $interface);
        self::assertSame(3, substr_count($interface, 'interface_idioma_registro_aviso().$_GESTOR[\'pagina\']'));
        self::assertStringContainsString("gestor_asset_version('interface', '1.1.10')", $interface);
        // Rodada 4: o aviso não encosta no primeiro campo do formulário.
        self::assertMatchesRegularExpression('/\.c2fc-alerta\[data-record-lang\]\s*\{[^}]*margin-bottom:\s*16px/',
            (string)file_get_contents(CONN2FLOW_GESTOR_ROOT.'/assets/interface/controles.css'));
        foreach (['interface.js', 'interface-tailwind.js'] as $js) {
            self::assertStringContainsString('ajaxPrefilter', (string)file_get_contents(CONN2FLOW_GESTOR_ROOT.'/assets/interface/'.$js), $js);
        }
    }
}

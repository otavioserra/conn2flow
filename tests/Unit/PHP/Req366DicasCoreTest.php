<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-366 / Frente 2.4 e item 2.3.2 (marcação) — dica UI 3.0 e aria-label bilíngues em admin-categorias,
 * admin-arquivos (lista e envio), abas primárias do publisher-highlights e switches do pages-index.
 */
final class Req366DicasCoreTest extends TestCase
{
    private static function raiz(): string
    {
        return CONN2FLOW_GESTOR_ROOT . '/modulos';
    }

    private static function ler(string $rel): string
    {
        $c = file_get_contents(self::raiz() . '/' . $rel);
        self::assertIsString($c, $rel);
        return $c;
    }

    /** @return array<string,string> */
    private static function variaveis(string $modulo, string $idioma): array
    {
        $dados = json_decode(self::ler("$modulo/$modulo.json"), true);
        self::assertIsArray($dados);
        $saida = [];
        foreach ($dados['resources'][$idioma]['variables'] ?? [] as $v) {
            $saida[$v['id']] = (string) $v['value'];
        }
        return $saida;
    }

    /** @return list<string> tags de abertura que contêm o marcador */
    private static function tags(string $html, string $marcador): array
    {
        preg_match_all('/<(?:button|a|label|input)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $html, $m);
        return array_values(array_filter($m[0], static fn ($t) => strpos($t, $marcador) !== false));
    }

    public static function idiomas(): array
    {
        return ['pt-br' => ['pt-br'], 'en' => ['en']];
    }

    private function exigeDicaEAria(string $modulo, string $arquivo, string $marcador, string $idioma): void
    {
        $achadas = self::tags(self::ler("$modulo/resources/$idioma/$arquivo"), $marcador);
        $this->assertNotEmpty($achadas, "$arquivo sem $marcador");
        $vars = self::variaveis($modulo, $idioma);
        foreach ($achadas as $tag) {
            $this->assertStringContainsString('data-c2f-dica="', $tag, "sem dica: $marcador ($idioma)");
            $this->assertStringContainsString('aria-label="', $tag, "sem aria-label: $marcador ($idioma)");
            $this->assertDoesNotMatchRegularExpression('/\stitle=/', $tag, "title nativo: $marcador");
            if (preg_match_all('/(?:data-c2f-dica|aria-label)="@\[\[([\w\-]+)\]\]@"/', $tag, $ids)) {
                foreach ($ids[1] as $id) {
                    $this->assertTrue(isset($vars[$id]) || strpos($id, 'category-') === 0, "variável $id ausente em $modulo ($idioma)");
                }
            }
        }
    }

    #[DataProvider('idiomas')]
    public function testArquivosFiltroELimpar(string $idioma): void
    {
        foreach (['id="c2f-filter"', 'id="c2f-clear"'] as $m) {
            $this->exigeDicaEAria('admin-arquivos', 'pages/admin-arquivos/admin-arquivos.html', $m, $idioma);
        }
    }

    #[DataProvider('idiomas')]
    public function testArquivosEnvioTemTodosOsControlesComDica(string $idioma): void
    {
        $arq = 'pages/admin-arquivos-adicionar/admin-arquivos-adicionar.html';
        foreach (['id="c2f-back-to-files"', 'for="fileupload"', 'fileSendAll', 'fileCancelAll', 'fileSend"', 'fileCancel"',
            'fileSelect"', 'fileCopyClipboard"', 'data-size="s"', 'data-size="m"', 'data-size="l"', 'data-size="xl"'] as $m) {
            $this->exigeDicaEAria('admin-arquivos', $arq, $m, $idioma);
        }
        // nenhum <button> do envio fica sem dica
        $html = self::ler("admin-arquivos/resources/$idioma/$arq");
        preg_match_all('/<button\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $html, $m);
        foreach ($m[0] as $tag) {
            $this->assertStringContainsString('data-c2f-dica=', $tag, substr($tag, 0, 100));
        }
    }

    public function testDicasNovasDeArquivosExistemNosDoisIdiomasEDiferem(): void
    {
        $pt = self::variaveis('admin-arquivos', 'pt-br');
        $en = self::variaveis('admin-arquivos', 'en');
        $ids = ['filter-button-tip', 'clear-button-tip', 'more-results-button-tip', 'back-to-files-tip', 'add-button-label-tip',
            'add-file-buton-all-send-tip', 'add-file-buton-all-cancel-tip', 'add-file-buton-send-tip',
            'add-file-buton-cancel-tip', 'add-files-select-tip', 'add-files-copy-clipboard-tip'];
        foreach ($ids as $id) {
            $this->assertArrayHasKey($id, $pt);
            $this->assertArrayHasKey($id, $en);
            $this->assertNotSame($pt[$id], $en[$id], $id);
        }
    }

    #[DataProvider('idiomas')]
    public function testCategoriasAdicionarUsaBotaoUi3ComDica(string $idioma): void
    {
        $html = self::ler("admin-categorias/resources/$idioma/pages/admin-categorias-editar/admin-categorias-editar.html");
        $tags = self::tags($html, 'data-id="adicionar-filho"');
        $this->assertCount(1, $tags);
        $this->assertStringContainsString('c2fc-botao', $tags[0]);
        $this->assertStringNotContainsString('title=', $tags[0]);
        $this->assertStringContainsString('data-c2f-dica="@[[category-child-placeholder]]@"', $tags[0]);
        $this->assertStringContainsString('aria-label="@[[category-child-placeholder]]@"', $tags[0]);
        $lista = self::ler("admin-categorias/resources/$idioma/components/admin-categorias-categorias-filho-lista/admin-categorias-categorias-filho-lista.html");
        $this->assertStringNotContainsString('ui mini button', $lista);
        $this->assertStringContainsString('data-c2f-dica="#tooltip-button-edit#"', $lista);
        $this->assertStringContainsString('modelo_var_troca_tudo($cel_aux,"#tooltip-button-edit#"', self::ler('admin-categorias/admin-categorias.php'));
    }

    #[DataProvider('idiomas')]
    public function testAbasPrimariasDoPublisherHighlights(string $idioma): void
    {
        $vars = self::variaveis('publisher-highlights', $idioma);
        foreach (['adicionar', 'clonar', 'editar'] as $tela) {
            $html = self::ler("publisher-highlights/resources/$idioma/pages/publisher-highlights-$tela/publisher-highlights-$tela.html");
            foreach (['preview', 'editor', 'widget'] as $aba) {
                $tags = self::tags($html, 'data-tab="hep-' . $aba . '"');
                $abaLink = array_values(array_filter($tags, static fn ($t) => strpos($t, 'c2fc-aba"') !== false));
                $this->assertCount(1, $abaLink, "$tela $aba");
                $this->assertStringContainsString("data-c2f-dica=\"@[[hep-tab-$aba-tip]]@\"", $abaLink[0]);
                $this->assertStringContainsString("aria-label=\"@[[hep-tab-$aba-label]]@\"", $abaLink[0]);
                $this->assertArrayHasKey("hep-tab-$aba-tip", $vars);
                $this->assertArrayHasKey("hep-tab-$aba-label", $vars);
            }
        }
        $pt = self::variaveis('publisher-highlights', 'pt-br');
        $en = self::variaveis('publisher-highlights', 'en');
        $this->assertNotSame($pt['hep-tab-preview-label'], $en['hep-tab-preview-label']);
    }

    #[DataProvider('idiomas')]
    public function testSwitchesDoPagesIndexTemDicaEAria(string $idioma): void
    {
        $vars = self::variaveis('pages-index', $idioma);
        foreach (['adicionar', 'clonar', 'editar'] as $tela) {
            $html = self::ler("pages-index/resources/$idioma/pages/pages-index-$tela/pages-index-$tela.html");
            foreach (['show_search_input', 'show_sorting_select', 'show_load_more_btn', 'show_metrics'] as $id) {
                $input = self::tags($html, 'id="' . $id . '"');
                $this->assertCount(1, $input, "$tela $id");
                $this->assertStringContainsString('aria-label="@[[pi-switch-', $input[0]);
            }
            // contrato REQ-221: o label do switch fica intacto; a dica vive no span que o envolve
            $this->assertSame(4, preg_match_all('/<span data-c2f-dica="@\[\[pi-switch-[\w-]+\]\]@"><label class="c2fc-chave checkbox">/', $html), $tela);
        }
        foreach (['search', 'sorting', 'loadmore', 'metrics'] as $s) {
            $this->assertArrayHasKey("pi-switch-$s-tip", $vars);
        }
        $texto = $idioma === 'en' ? 'Enable or disable' : 'Ativar ou desativar';
        $this->assertStringStartsWith($texto, $vars['pi-switch-search-tip']);
    }

    public function testValoresDeVariaveisUsadasEmAtributoNaoTemAspasDuplasCruas(): void
    {
        $modulos = ['pages-index', 'publisher-highlights', 'admin-arquivos', 'admin-categorias', 'admin-templates'];
        foreach ($modulos as $modulo) {
            foreach (['pt-br', 'en'] as $idioma) {
                $vars = self::variaveis($modulo, $idioma);
                foreach ($vars as $id => $valor) {
                    if (preg_match('/(-tip$|^hep-tab-|^pi-switch-|^publisher-create-)/', $id)) {
                        $this->assertStringNotContainsString('"', $valor, "$modulo/$idioma:$id tem aspas duplas; quebra o atributo HTML");
                    }
                }
            }
        }
    }

    #[DataProvider('idiomas')]
    public function testAdminTemplatesCriarPublicadorTemDicaEAria(string $idioma): void
    {
        $vars = self::variaveis('admin-templates', $idioma);
        $html = self::ler("admin-templates/resources/$idioma/pages/admin-templates-editar/admin-templates-editar.html");
        $tags = self::tags($html, 'publisher/adicionar"');
        $this->assertCount(1, $tags);
        $this->assertStringContainsString('data-c2f-dica="@[[publisher-create-tip]]@"', $tags[0]);
        $this->assertStringContainsString('aria-label="@[[publisher-create-label]]@"', $tags[0]);
        $this->assertArrayHasKey('publisher-create-tip', $vars);
        $this->assertArrayHasKey('publisher-create-label', $vars);
    }

    public function testBotoesDeItemDoSeletorDeArquivosUsamDicaEAriaNoJs(): void
    {
        $js = self::ler('admin-arquivos/admin-arquivos.js');
        foreach (['c2f-rename', 'c2f-del', 'c2f-select', 'c2f-copy'] as $cls) {
            $this->assertDoesNotMatchRegularExpression('/' . $cls . '" title=/', $js, $cls);
            $this->assertMatchesRegularExpression('/' . $cls . '" aria-label="[^>]*data-c2f-dica="/', $js, $cls);
        }
    }
}

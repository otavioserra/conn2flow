<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-367 — tipos de documento e CEP no Forms. Os vetores de `req367-documentos.json` são os mesmos
 * do Vitest (`forms.documentos-req367.test.js`), o que mantém PHP e JS em paridade.
 */
final class FormsDocumentosReq367Test extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../Fixtures';

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/formulario.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/forms/forms.widget.php';
    }

    private static function vetores(): array
    {
        return json_decode((string)file_get_contents(self::FIXTURES . '/req367-documentos.json'), true);
    }

    private static function vazios(): array
    {
        return json_decode((string)file_get_contents(self::FIXTURES . '/req367-vazios.json'), true);
    }

    public static function tipos(): array
    {
        $tipos = array_keys(self::vetores());
        return array_combine($tipos, array_map(static fn($t) => [$t], $tipos));
    }

    public function testListaDeTiposCobreOsVetores(): void
    {
        self::assertSame(array_keys(self::vetores()), formulario_documento_tipos());
    }

    #[DataProvider('tipos')]
    public function testValidosFicamCanonicosERevalidam(string $tipo): void
    {
        foreach (self::vetores()[$tipo]['validos'] as $entrada => $canonico) {
            $entrada = (string)$entrada;
            self::assertTrue(formulario_documento_valido($tipo, $entrada), $entrada);
            self::assertSame($canonico, formulario_documento_normalizar($tipo, $entrada));
            self::assertTrue(formulario_documento_valido($tipo, $canonico), $canonico);
            self::assertSame($canonico, formulario_documento_normalizar($tipo, $canonico));
        }
    }

    #[DataProvider('tipos')]
    public function testInvalidosSaoRecusadosDepoisDeNormalizar(string $tipo): void
    {
        foreach (self::vetores()[$tipo]['invalidos'] as $entrada) {
            $normalizado = formulario_documento_normalizar($tipo, $entrada);
            self::assertNotSame('', $normalizado, $entrada . ' não pode virar campo vazio');
            self::assertFalse(formulario_documento_valido($tipo, $normalizado), $entrada);
        }
        foreach (self::vazios() as $vazio) {
            self::assertSame('', formulario_documento_normalizar($tipo, $vazio), json_encode($vazio));
        }
        self::assertNull(formulario_documento_normalizar($tipo, ['x']));
        self::assertFalse(formulario_documento_valido($tipo, ['x']));
    }

    #[DataProvider('tipos')]
    public function testWidgetRenderizaTextoComInputmode(string $tipo): void
    {
        $html = forms_widget_render_field(
            '<!-- type-input < --><input type="@[[item#type]]@" name="@[[item#name]]@" @[[item#required]]@><!-- type-input > -->',
            ['type' => $tipo, 'name' => 'doc', 'label' => 'Documento', 'required' => true]
        );
        $inputmode = in_array($tipo, ['cpf', 'cep', 'ein'], true) ? 'numeric' : 'text';
        self::assertStringContainsString('type="text"', $html);
        self::assertStringContainsString('inputmode="' . $inputmode . '"', $html);
        self::assertStringContainsString('required', $html);
    }

    #[DataProvider('tipos')]
    public function testEditoresEVariaveisNosDoisIdiomas(string $tipo): void
    {
        $slug = str_replace('_', '-', $tipo);
        $metadata = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/forms/forms.json'), true);
        foreach (['pt-br', 'en'] as $lang) {
            $vars = array_column($metadata['resources'][$lang]['variables'], 'value', 'id');
            self::assertNotEmpty($vars['field-type-' . $slug] ?? '');
            self::assertNotEmpty($vars['field-placeholder-' . $slug] ?? '');
            self::assertStringContainsString('#label#', $vars['field-invalid-' . $slug] ?? '');
            foreach (['forms-adicionar', 'forms-editar', 'forms-clonar'] as $page) {
                $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/forms/resources/$lang/pages/$page/$page.html");
                self::assertStringContainsString('<option value="' . $tipo . '">@[[field-type-' . $slug . ']]@</option>', $html);
                self::assertStringContainsString('data-' . $slug . '-placeholder="@[[field-placeholder-' . $slug . ']]@"', $html);
            }
        }
    }

    public function testProcessadorRecusaPostInvalidoEGravaCanonico(): void
    {
        $casos = [];
        foreach (self::vetores() as $tipo => $v) {
            $casos["$tipo:valido"] = [['type' => $tipo, 'required' => true], (string)array_key_first($v['validos'])];
            foreach ($v['invalidos'] as $i => $invalido) $casos["$tipo:invalido:$i"] = [['type' => $tipo], $invalido];
            foreach (self::vazios() as $i => $vazio) $casos["$tipo:vazio:$i"] = [['type' => $tipo], $vazio];
            $casos["$tipo:ausente-opcional"] = [['type' => $tipo], null];
            $casos["$tipo:vazio-obrigatorio"] = [['type' => $tipo, 'required' => true], "\u{3000}"];
            $casos["$tipo:array"] = [['type' => $tipo], ['x']];
        }
        $arquivo = tempnam(sys_get_temp_dir(), 'req367');
        file_put_contents($arquivo, json_encode($casos));
        try {
            $saida = (string)shell_exec(implode(' ', array_map('escapeshellarg', [
                PHP_BINARY, self::FIXTURES . '/req367-forms-processador.php', CONN2FLOW_GESTOR_ROOT, $arquivo,
            ])) . ' 2>&1');
        } finally {
            unlink($arquivo);
        }
        $r = json_decode($saida, true);
        self::assertIsArray($r, 'Saída da fixture: ' . $saida);

        foreach (self::vetores() as $tipo => $v) {
            self::assertSame(['status' => 'success', 'message' => null, 'gravado' => reset($v['validos'])], $r["$tipo:valido"]);
            $vazios = array_map(static fn($i) => "vazio:$i", array_keys(self::vazios()));
            foreach ([...$vazios, 'ausente-opcional'] as $caso) {
                self::assertSame(['status' => 'success', 'message' => null, 'gravado' => ''], $r["$tipo:$caso"], "$tipo:$caso");
            }
            $invalidos = array_map(static fn($i) => "invalido:$i", array_keys($v['invalidos']));
            foreach ([...$invalidos, 'array'] as $caso) {
                self::assertSame('error', $r["$tipo:$caso"]['status'], "$tipo:$caso");
                self::assertStringStartsWith('O campo Documento precisa de um ', $r["$tipo:$caso"]['message']);
                self::assertNull($r["$tipo:$caso"]['gravado'], 'inválido não pode ser gravado');
            }
            self::assertSame('Campo obrigatório: Documento.', $r["$tipo:vazio-obrigatorio"]['message']);
        }
    }
}

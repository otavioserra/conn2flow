<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-357 1.3: os blocos-modelo `option-choice`, `option-select` e `password-toggle` moram no FIM do
 * template do formulário, fora do bloco `item` (templates do core e `conn2flow-form-contacts` do site).
 * O renderizador lia só o item e caía no markup de reserva; agora procura no item e, sem ele, no
 * template completo. As asserções são sobre o HTML renderizado.
 */
final class FormsOptionChoiceTemplateReq357Test extends TestCase
{
    private const ITEM = '<div class="campo">'
        . '<!-- type-input < --><input type="@[[item#type]]@" name="@[[item#name]]@" @[[item#required]]@><!-- type-input > -->'
        . '<!-- type-select < --><select name="@[[item#name]]@">@[[item#options]]@</select><!-- type-select > -->'
        . '<!-- type-radio < --><div class="radios">@[[item#options]]@</div><!-- type-radio > -->'
        . '<!-- type-checkbox < --><div class="checks">@[[item#options]]@</div><!-- type-checkbox > -->'
        . '</div>';

    private const BLOCOS_DO_FIM = '<template data-forms-fragments>'
        . '<!-- option-choice < --><label class="modelo-fim"><input type="@[[option#type]]@" name="@[[option#name]]@" value="@[[option#value]]@" @[[option#required]]@><span class="rotulo-fim">@[[option#label]]@</span></label><!-- option-choice > -->'
        . '<!-- option-select < --><option class="opt-fim" value="@[[option#value]]@">@[[option#label]]@</option><!-- option-select > -->'
        . '<!-- password-toggle < --><div class="senha-fim">@[[password#input]]@<button type="button" aria-label="@[[password#aria]]@"></button></div><!-- password-toggle > -->'
        . '</template>';

    /** Marcas exclusivas do markup de reserva em PHP (não aparecem nos modelos deste teste). */
    private const RESERVA_CHOICE = 'text-indigo-600';
    private const RESERVA_SELECT = '<option value="';

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'modelo.php';
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'modulos'
            . DIRECTORY_SEPARATOR . 'forms' . DIRECTORY_SEPARATOR . 'forms.widget.php';
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'modulos'
            . DIRECTORY_SEPARATOR . 'forms-search' . DIRECTORY_SEPARATOR . 'forms-search.widget.php';
    }

    private static function formulario(): string
    {
        return '<form data-form-id="@[[form_id]]@" action="@[[form_action]]@" method="post">'
            . '<!-- item < -->' . self::ITEM . '<!-- item > -->'
            . '<button type="submit">Enviar</button></form>'
            . self::BLOCOS_DO_FIM;
    }

    /** @return list<array<string, mixed>> */
    private static function campos(): array
    {
        return [
            ['type' => 'radio', 'name' => 'ciclo', 'label' => 'Ciclo', 'required' => true, 'options' => ['mensal|Mensal', 'anual|Anual']],
            ['type' => 'checkbox', 'name' => 'extras', 'label' => 'Extras', 'options' => ['backup']],
            ['type' => 'select', 'name' => 'plano', 'label' => 'Plano', 'options' => ['starter', 'pro']],
            ['type' => 'password', 'name' => 'senha', 'label' => 'Senha'],
        ];
    }

    public function testFormularioInteiroUsaOsBlocosDoFimDoTemplate(): void
    {
        $html = forms_widget_render_inline([
            'form_id' => 'form-teste',
            'html' => self::formulario(),
            'fields_schema' => json_encode(['form_action' => 'destino/', 'fields' => self::campos()]),
        ]);

        self::assertStringContainsString('<label class="modelo-fim"><input type="radio" name="ciclo" value="mensal" required><span class="rotulo-fim">Mensal</span></label>', $html);
        self::assertStringContainsString('<label class="modelo-fim"><input type="radio" name="ciclo" value="anual" required><span class="rotulo-fim">Anual</span></label>', $html);
        self::assertStringContainsString('<label class="modelo-fim"><input type="checkbox" name="extras[]" value="backup" ><span class="rotulo-fim">backup</span></label>', $html);
        self::assertStringContainsString('<option class="opt-fim" value="starter">starter</option>', $html);
        self::assertStringContainsString('<option class="opt-fim" value="pro">pro</option>', $html);
        self::assertStringContainsString('<div class="senha-fim"><input', $html);
        self::assertStringNotContainsString(self::RESERVA_CHOICE, $html);
        self::assertStringNotContainsString(self::RESERVA_SELECT, $html);
        self::assertStringNotContainsString('forms-password-wrapper', $html);

        // req-173 continua valendo: os blocos-modelo saem da página depois de usados.
        // Duas opções do radio e uma do checkbox; o modelo em si não sobra no fim da página.
        self::assertSame(3, substr_count($html, 'class="modelo-fim"'));
        self::assertStringNotContainsString('<!-- option-choice', $html);
        self::assertStringNotContainsString('@[[option#', $html);
    }

    public function testBlocoDentroDoItemTemPrioridade(): void
    {
        $item = self::ITEM
            . '<!-- option-choice < --><span class="modelo-item">@[[option#label]]@</span><!-- option-choice > -->'
            . '<!-- option-select < --><option class="opt-item" value="@[[option#value]]@">@[[option#label]]@</option><!-- option-select > -->';

        $radio = forms_widget_render_field($item, self::campos()[0], self::formulario());
        self::assertStringContainsString('<span class="modelo-item">Mensal</span>', $radio);
        self::assertStringNotContainsString('modelo-fim', $radio);

        $select = forms_widget_render_field($item, self::campos()[2], self::formulario());
        self::assertStringContainsString('<option class="opt-item" value="pro">pro</option>', $select);
        self::assertStringNotContainsString('opt-fim', $select);
    }

    public function testSemModeloEmLugarNenhumCaiNaReserva(): void
    {
        $semBlocos = '<form><!-- item < -->' . self::ITEM . '<!-- item > --></form>';

        $radio = forms_widget_render_field(self::ITEM, self::campos()[0], $semBlocos);
        self::assertStringContainsString(self::RESERVA_CHOICE, $radio);
        self::assertStringContainsString('value="mensal"', $radio);

        // Chamada antiga, sem o template completo, segue funcionando.
        $select = forms_widget_render_field(self::ITEM, self::campos()[2]);
        self::assertStringContainsString('<option value="starter">starter</option>', $select);
    }

    public function testFormsSearchTambemLeOsBlocosDoFim(): void
    {
        $radio = forms_search_widget_render_field(self::ITEM, self::campos()[0], self::formulario());
        self::assertStringContainsString('<label class="modelo-fim"><input type="radio" name="ciclo" value="mensal" required><span class="rotulo-fim">Mensal</span></label>', $radio);
        self::assertStringNotContainsString(self::RESERVA_CHOICE, $radio);

        $select = forms_search_widget_render_field(self::ITEM, self::campos()[2], self::formulario());
        self::assertStringContainsString('<option class="opt-fim" value="starter">starter</option>', $select);

        $item = self::ITEM . '<!-- option-choice < --><span class="modelo-item">@[[option#label]]@</span><!-- option-choice > -->';
        self::assertStringContainsString('<span class="modelo-item">Anual</span>', forms_search_widget_render_field($item, self::campos()[0], self::formulario()));

        self::assertStringContainsString(self::RESERVA_CHOICE, forms_search_widget_render_field(self::ITEM, self::campos()[0]));
    }
}

<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/controles.php';

/**
 * REQ-371 (Frente 1.5, CA-5): `controles_chave` com rótulo visível nomeia o switch pelo texto visível e descreve
 * pela dica (`aria-describedby`); sem rótulo visível o `aria-label` fica; `data-c2f-dica` não muda.
 */
final class ControlesChaveDescricaoReq371Test extends TestCase
{
    private function dom(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="raiz">' . $html . '</div>');
        libxml_clear_errors();
        return new DOMXPath($doc);
    }

    public function testRotuloVisivelComDicaDiferenteViraDescricao(): void
    {
        $html = controles_chave(['name' => 'a', 'rotulo' => 'Ativo', 'dica' => 'Liga o recurso <b>']);
        $x = $this->dom($html);
        $input = $x->query('//input[@type="checkbox"]')->item(0);
        self::assertFalse($input->hasAttribute('aria-label'));
        $id = $input->getAttribute('aria-describedby');
        self::assertNotSame('', $id);
        $desc = $x->query('//*[@id="' . $id . '"]')->item(0);
        self::assertNotNull($desc);
        self::assertSame('Liga o recurso <b>', $desc->textContent);
        self::assertTrue($desc->hasAttribute('hidden'));
        self::assertFalse($desc->hasAttribute('style'));
        self::assertStringContainsString('data-c2f-dica="Liga o recurso &lt;b&gt;"', $html);
        // A descrição fica fora do <label>: não entra no nome acessível.
        self::assertSame(0, $x->query('//label//*[@id="' . $id . '"]')->length);
    }

    public function testIdsDeDescricaoSaoUnicos(): void
    {
        $html = controles_chave(['name' => 'a', 'rotulo' => 'A', 'dica' => 'x']) . controles_chave(['name' => 'b', 'rotulo' => 'B', 'dica' => 'y']);
        preg_match_all('/id="(c2fc-chave-desc-[^"]+)"/', $html, $m);
        self::assertCount(2, $m[1]);
        self::assertSame($m[1], array_unique($m[1]));
    }

    public function testSemRotuloVisivelMantemAriaLabel(): void
    {
        $html = controles_chave(['name' => 'a', 'dica' => 'Liga o recurso']);
        self::assertStringContainsString('aria-label="Liga o recurso"', $html);
        self::assertStringNotContainsString('aria-describedby', $html);
    }

    public function testDicaIgualAoRotuloNaoDuplica(): void
    {
        $html = controles_chave(['name' => 'a', 'rotulo' => 'Ativo']);
        self::assertStringNotContainsString('aria-describedby', $html);
        self::assertStringContainsString('data-c2f-dica="Ativo"', $html);
    }
}

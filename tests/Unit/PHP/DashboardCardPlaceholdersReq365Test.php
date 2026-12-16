<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-365 / BATCH-375: o card de módulo do Dashboard usa `#modulo-*-tooltip#` duas vezes (data-c2f-dica e
 * aria-label). `modelo_var_troca` só troca a 1ª ocorrência e o aria-label saía com o marcador cru (164 no Lab).
 * Todo marcador repetido no card precisa de `modelo_var_troca_tudo` no dashboard.php.
 */
final class DashboardCardPlaceholdersReq365Test extends TestCase
{
    private function card(string $idioma): string
    {
        $html = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/resources/' . $idioma
            . '/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html');
        $ini = strpos($html, '<!-- card < -->');
        $fim = strpos($html, '<!-- card > -->');
        self::assertNotFalse($ini);
        self::assertNotFalse($fim);
        return substr($html, $ini, $fim - $ini);
    }

    public function testMarcadoresRepetidosNoCardUsamTrocaGlobal(): void
    {
        $fonte = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.php');
        $repetidos = [];
        foreach (['pt-br', 'en'] as $idioma) {
            preg_match_all('/#modulo-[a-z0-9-]+#/', $this->card($idioma), $m);
            foreach (array_count_values($m[0]) as $marcador => $n) if ($n > 1) $repetidos[$marcador] = true;
        }
        self::assertArrayHasKey('#modulo-docs-tooltip#', $repetidos);
        self::assertArrayHasKey('#modulo-manual-tooltip#', $repetidos);
        foreach (array_keys($repetidos) as $marcador) {
            $q = preg_quote($marcador, '/');
            self::assertMatchesRegularExpression('/modelo_var_troca_tudo\(\$cel_aux,\s*"' . $q . '"/', $fonte, $marcador);
            self::assertDoesNotMatchRegularExpression('/modelo_var_troca\(\$cel_aux,\s*"' . $q . '"/', $fonte, $marcador);
        }
    }

    public function testTrocaGlobalNaoDeixaTooltipCruNoAriaLabel(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';
        foreach (['pt-br', 'en'] as $idioma) {
            $card = $this->card($idioma);
            $card = modelo_var_troca_tudo($card, '#modulo-docs-tooltip#', 'Ver documentação');
            $card = modelo_var_troca_tudo($card, '#modulo-manual-tooltip#', 'Ver manual do usuário');
            self::assertStringNotContainsString('-tooltip#', $card, $idioma);
            self::assertStringContainsString('aria-label="Ver documentação"', $card, $idioma);
            self::assertStringContainsString('aria-label="Ver manual do usuário"', $card, $idioma);
        }
    }
}

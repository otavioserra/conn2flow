<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-361 (BATCH-371) / BL-087 — rotação do objeto livre da lousa.
 * O normalizador do servidor aceita `rotation` só em objeto (`id` = `objeto`), em graus inteiros de (-180, 180],
 * e só grava a chave quando diferente de zero: layout antigo, sem a chave, sai igual.
 */
final class DashboardLousaTransformerReq361Test extends TestCase
{
    /** Roda as funções de `dashboard-layout.php` num processo à parte e devolve `$saida`. */
    private function rodar(string $codigo, $entrada)
    {
        $script = "<?php\n\$entrada=" . var_export($entrada, true) . ";\nrequire " . var_export(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard-layout.php', true) . ";\n" . $codigo . "\necho json_encode(\$saida);";
        $arquivo = tempnam(sys_get_temp_dir(), 'req361-');
        try {
            file_put_contents($arquivo, $script);
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $linhas, $status);
            self::assertSame(0, $status, implode("\n", $linhas));
            return json_decode(implode("\n", $linhas), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            unlink($arquivo);
        }
    }

    public function testRotacaoEmGrausInteirosNaFaixa(): void
    {
        // Mesmos casos do teste Vitest de `normalizeRotation` (dashboard-lousa-transformer-req361.test.js).
        $entrada = [null, '', 'abc', 0, '45', 44.6, 190, -190, 180, -180, 360, 725, 1e300, '-0.4'];
        $saida = $this->rodar('$saida=array_map("dashboard_widgets_rotacao", $entrada);', $entrada);
        self::assertSame([0, 0, 0, 0, 45, 45, -170, 170, 180, 180, 0, 5, $saida[12], 0], $saida);
        self::assertIsInt($saida[12]);
        self::assertGreaterThan(-180, $saida[12]);
        self::assertLessThanOrEqual(180, $saida[12]);
    }

    public function testLayoutGuardaRotacaoSoDeObjetoESoQuandoGirado(): void
    {
        $layout = [
            ['id' => 'objeto', 'instance_id' => 'o1', 'width' => 2, 'height_px' => 120, 'x' => 0, 'y' => 0, 'rotation' => 450, 'object' => ['type' => 'text', 'text' => 'Oi']],
            ['id' => 'objeto', 'instance_id' => 'o2', 'width' => 2, 'height_px' => 120, 'rotation' => '0', 'object' => ['type' => 'shape']],
            ['id' => 'menus', 'instance_id' => 'm1', 'registro_id' => 'main', 'width' => 4, 'rotation' => 30],
            ['id' => 'objeto', 'instance_id' => 'o3', 'width' => 2, 'object' => ['type' => 'icon']],
        ];
        $saida = $this->rodar('$saida=dashboard_widgets_layout_normalizar($entrada);', $layout);
        self::assertSame(90, $saida[0]['rotation']);
        self::assertArrayNotHasKey('rotation', $saida[1]);
        self::assertArrayNotHasKey('rotation', $saida[2]);
        self::assertArrayNotHasKey('rotation', $saida[3]);
        // A string JSON (como chega do AJAX) dá o mesmo resultado.
        self::assertSame($saida, $this->rodar('$saida=dashboard_widgets_layout_normalizar($entrada);', json_encode($layout)));
    }

    public function testLayoutAntigoSaiIgualAoDeAntes(): void
    {
        $antigo = [['id' => 'menus', 'instance_id' => 'a', 'registro_id' => 'main', 'width' => 4, 'height_px' => 220, 'x' => 1, 'y' => 2]];
        $saida = $this->rodar('$saida=dashboard_widgets_layout_normalizar($entrada);', $antigo);
        self::assertSame(['id', 'name', 'registro_id', 'instance_id', 'width', 'height', 'height_px', 'params', 'options', 'x', 'y'], array_keys($saida[0]));
        $lido = $this->rodar('$saida=dashboard_widgets_layout_ler($entrada);', json_encode(['modo' => 'lousa', 'widgets' => [['id' => 'objeto', 'instance_id' => 'o', 'rotation' => -45, 'object' => ['type' => 'text']]]]));
        self::assertSame(-45, $lido['widgets'][0]['rotation']);
    }

    /** Renderiza o widget público "Lousa" com banco e componente simulados (mesmo arranjo do teste da REQ-252). */
    private function renderizarLousa(array $itens, string $lang = 'pt-br'): string
    {
        $modulo = CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/';
        $script = "<?php\n\$_GESTOR=['linguagem-codigo'=>'pt-br'];\n"
            . "function banco_escape_field(\$v){return addslashes((string)\$v);}\n"
            . "function banco_select(\$p){ if(\$p['tabela']==='dashboard_boards') return \$GLOBALS['lousa']; if(\$p['tabela']==='widgets') return [['id'=>'menus']]; return null; }\n"
            . "function gestor_componente(\$p){return file_get_contents(\$GLOBALS['componente']);}\n"
            . "function gestor_incluir_biblioteca(\$b){}\nfunction gestor_pagina_recursos_incluir(\$p){}\nfunction gestor_pagina_javascript_incluir(\$p){}\n"
            . "function assets_externos_urls_js(\$n){return ['lucide'=>['lucide.min.js'=>'/l.js']];}\n"
            . "function widgets_get(\$p){return '<nav>menu #r#</nav>';}\nrequire " . var_export(CONN2FLOW_ROOT . '/tests/Fixtures/gestor-texto.php', true) . ";\n"
            . "\$GLOBALS['componente']=" . var_export($modulo . 'resources/' . $lang . '/components/dashboard-lousa-widget/dashboard-lousa-widget.html', true) . ";\n"
            . "\$GLOBALS['lousa']=" . var_export(['id' => 'vendas', 'mode' => 'lousa', 'layout' => json_encode($itens)], true) . ";\n"
            . "require " . var_export($modulo . 'dashboard.widget.php', true) . ";\necho dashboard_render(['grupo_slug'=>'vendas']);";
        $arquivo = tempnam(sys_get_temp_dir(), 'req361w-');
        try {
            file_put_contents($arquivo, $script);
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $linhas, $status);
            self::assertSame(0, $status, implode("\n", $linhas));
            return implode("\n", $linhas);
        } finally {
            unlink($arquivo);
        }
    }

    public function testWidgetPublicoLevaRotacaoSemVazarMarcador(): void
    {
        foreach (['pt-br', 'en'] as $lang) {
            $html = $this->renderizarLousa([
                ['id' => 'objeto', 'instance_id' => 'o', 'width' => 2, 'height_px' => 120, 'rotation' => 30, 'object' => ['type' => 'text', 'text' => 'Oi']],
                // Layout legado: sem a chave `rotation`.
                ['id' => 'objeto', 'instance_id' => 'p', 'width' => 2, 'height_px' => 120, 'object' => ['type' => 'text', 'text' => 'Velho']],
                ['id' => 'menus', 'instance_id' => 'm', 'registro_id' => 'main', 'width' => 4, 'rotation' => 45],
            ], $lang);
            self::assertSame(1, preg_match_all('/data-rotation="30"/', $html), $lang);
            self::assertSame(2, preg_match_all('/data-rotation="0"/', $html), $lang);
            // O marcador nunca sobra no atributo; o `#r#` que um widget escreve sai como está (uma passada só).
            self::assertStringNotContainsString('data-rotation="#r#"', $html);
            self::assertSame(1, substr_count($html, '#r#'), $lang);
        }
    }

    public function testMesmaRegraNoClienteENoServidor(): void
    {
        $js = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.js');
        self::assertStringContainsString("n %= 360; if (n > 180) n -= 360; if (n <= -180) n += 360;", $js);
        self::assertStringContainsString("var turn = w.id === OBJECT_ID ? normalizeRotation(w.rotation) : 0;", $js);
        $widget = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.widget.js');
        self::assertStringContainsString("el.getAttribute('data-rotation')", $widget);
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** REQ-436: teto da soma do CSS dos temas na página do painel, medido no CSS que sai, com as bases estendidas. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req436PesoTemasTest extends TestCase
{
    private string $log;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->log = (string)tempnam(sys_get_temp_dir(), 'c2f431');
        ini_set('error_log', $this->log);
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT']);
        $_GESTOR['assets-path'] = CONN2FLOW_GESTOR_ROOT . '/assets/';
        $_GESTOR['usuario-id'] = 7;
        $_GESTOR['aparencias-config'] = ['padrao' => null, 'ativa' => null];
    }

    protected function tearDown(): void
    {
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        @unlink($this->log);
    }

    /** Os temas do Core e `$quantos` de projeto, `p:t01`, `p:t02`..., cada um com `$kb` de CSS válido. */
    private static function catalogo(int $quantos, int $kb = 100, ?string $base = null): array
    {
        $temas = [];
        foreach (['original', 'classic', 'dark', 'light'] as $id) {
            self::assertNull(aparencia_css_recusa((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css"), $id, $css));
            $temas[$id] = ['id' => $id, 'nome' => ucfirst($id), 'css' => $css];
        }
        for ($i = 1; $i <= $quantos; $i++) {
            $id = sprintf('p:t%02d', $i);
            $prefixo = '--' . aparencia_prefixo($id);
            $css = "html[data-c2f-appearance=\"$id\"] { --c2fc-fundo: #fff; " . ($base === null ? '' : "{$prefixo}base: $base; ") . "{$prefixo}x: \"" . str_repeat('x', $kb * 1024) . '"; }';
            self::assertNull(aparencia_css_recusa($css, $id, $limpo));
            $temas[$id] = ['id' => $id, 'nome' => $id, 'css' => $limpo];
        }
        return $temas;
    }

    /** Página do painel para quem escolheu `$escolha`. @return array{string, string} HTML e folha emitida. */
    private function pagina(array $temas, ?string $escolha, array $get = []): array
    {
        global $_GESTOR;
        unset($_GESTOR['aparencia-aplicada'], $_GESTOR['css-fim'], $_GESTOR['aparencias-pagina-cache']);
        $_GET = $get;
        $_GESTOR['aparencias-cache'] = ['pt-br' => $temas];
        $_GESTOR['usuario-preferencias-cache'] = [7 => $escolha === null ? [] : [USUARIO_APARENCIA_CHAVE => $escolha]];
        $_GESTOR['controles-incluidos'] = true;
        $_GESTOR['pagina'] = '<html data-c2f-aparencias="1"><body></body></html>';
        gestor_pagina_aparencia();
        return [$_GESTOR['pagina'], implode('', $_GESTOR['css-fim'])];
    }

    private static function emitidos(string $folha): array
    {
        preg_match_all('/data-c2f-appearance="(p:t\d+)"\] \{ --c2fc-fundo/', $folha, $m);
        return $m[1];
    }

    public function testDentroDoTetoNadaMuda(): void
    {
        self::assertSame(600 * 1024, APARENCIA_CSS_LIMITE_TOTAL);
        $temas = self::catalogo(5);
        [, $folha] = $this->pagina($temas, null);
        self::assertSame("<style data-c2f-css-role=\"appearance\">\n" . implode("\n", aparencia_folha_montar($temas)) . "\n</style>", $folha);
        self::assertCount(9, aparencia_estado()['opcoes']);
        self::assertSame('', (string)file_get_contents($this->log));
    }

    public function testAcimaDoTetoSaemOsUltimosTemasDeProjeto(): void
    {
        $temas = self::catalogo(8);
        [, $folha] = $this->pagina($temas, null);
        self::assertLessThanOrEqual(APARENCIA_CSS_LIMITE_TOTAL + 64, strlen($folha));
        $ficam = ['p:t01', 'p:t02', 'p:t03', 'p:t04', 'p:t05'];
        self::assertSame($ficam, self::emitidos($folha));
        $opcoes = array_column(aparencia_estado()['opcoes'], 'id');
        self::assertSame(['original', 'classic', 'dark', 'light', ...$ficam], $opcoes, 'só é oferecido o que foi emitido');
        self::assertStringContainsString('p:t08', implode(' ', aparencia_ids_permitidos()), 'a escolha gravada continua válida');
        $linhas = array_filter(explode("\n", (string)file_get_contents($this->log)));
        self::assertCount(1, $linhas, 'uma linha por requisição');
        self::assertStringContainsString('p:t08, p:t07, p:t06', reset($linhas));
    }

    public function testTemaEmUsoPadraoEEscolhaSalvaFicam(): void
    {
        $temas = self::catalogo(8);
        [$html, $folha] = $this->pagina($temas, 'p:t08');
        self::assertStringContainsString('data-c2f-appearance="p:t08"', $html);
        self::assertSame(['p:t01', 'p:t02', 'p:t03', 'p:t04', 'p:t08'], self::emitidos($folha));

        $_ENV['ADMIN_APPEARANCE_DEFAULT'] = 'p:t07';
        self::assertSame(['p:t01', 'p:t02', 'p:t03', 'p:t07', 'p:t08'], self::emitidos($this->pagina($temas, 'p:t08')[1]));
        self::assertSame('p:t07', aparencia_estado()['padrao']);

        // No endereço de emergência o Original está em uso e a escolha gravada continua na página, para a volta.
        [$html, $folha] = $this->pagina($temas, 'p:t08', ['aparencia-emergencia' => '1']);
        self::assertStringContainsString('data-c2f-aparencia-salva="p:t08" data-c2f-appearance="original"', $html);
        self::assertContains('p:t08', self::emitidos($folha));
        self::assertContains('p:t08', array_column(aparencia_estado()['opcoes'], 'id'));
    }

    public function testNemUmTetoImpossivelTiraOsProtegidosNemABase(): void
    {
        global $_GESTOR;
        $temas = self::catalogo(3, 1, 'dark');
        $r = aparencia_catalogo_limitar($temas, ['p:t02'], 10);
        self::assertSame(['original', 'classic', 'dark', 'light', 'p:t02'], array_keys($r['temas']));
        self::assertSame(['p:t03', 'p:t01'], $r['fora']);
        self::assertStringContainsString('html:is([data-c2f-appearance="dark"], [data-c2f-appearance="p:t02"])', implode('', $r['css']));

        // Base inativa: ela não está no catálogo, mas as regras chegam ao tema que ficou.
        $_GESTOR['aparencias-bases-cache'] = ['dark' => $temas['dark']['css']];
        unset($temas['dark']);
        $r = aparencia_catalogo_limitar($temas, ['p:t02'], 10);
        self::assertStringContainsString('html[data-c2f-appearance="p:t02"] .c2fc-selo-ativo', implode('', $r['css']));
        self::assertSame(['original', 'classic', 'light'], array_keys(aparencia_catalogo_limitar($temas, [], 10)['temas']));
    }

    public function testMedeOCssComABaseEstendidaETiraOMinimo(): void
    {
        $sem = self::catalogo(12, 1);
        $com = self::catalogo(12, 1, 'dark');
        $soma = static fn(array $temas): int => array_sum(array_map(static fn($t) => strlen($t['css']), $temas));
        $medido = aparencia_catalogo_limitar($com, [], PHP_INT_MAX);
        self::assertSame([], $medido['fora']);
        self::assertGreaterThan($soma($com) * 1.5, $medido['tamanho'], 'herdar pesa mais que a soma dos temas');

        foreach ([$sem, $com] as $temas) {
            $total = aparencia_catalogo_limitar($temas, [], PHP_INT_MAX)['tamanho'];
            foreach ([$total, $total - 1, (int)($total * 0.8)] as $limite) {
                $r = aparencia_catalogo_limitar($temas, [], $limite);
                self::assertLessThanOrEqual($limite, $r['tamanho']);
                if (!$r['fora']) continue;
                // Devolver o último retirado passaria do limite.
                $mais = array_slice($temas, 0, count($r['temas']) + 1, true);
                self::assertGreaterThan($limite, aparencia_catalogo_limitar($mais, [], PHP_INT_MAX)['tamanho']);
            }
        }
    }
}

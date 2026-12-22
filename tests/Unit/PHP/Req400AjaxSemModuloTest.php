<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-400: o AJAX da topbar passa por interface_ajax_finalizar() sem `modulo-id`. Com display_errors ligado, o aviso de índice
 * indefinido saía antes do JSON, e a tela desfazia uma preferência que já estava gravada.
 */
final class Req400AjaxSemModuloTest extends TestCase
{
    /** Processo separado, com os avisos na saída, como num servidor com display_errors ligado. */
    private function finalizar(array $gestor): string
    {
        $codigo = 'function gestor_asset_version() { return ""; } function html_editor_ajax_interface() { echo "[html-editor]"; } '
            . '$_GESTOR = ' . var_export($gestor, true) . '; '
            . 'require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/interface.php', true) . '; '
            . 'interface_ajax_finalizar(); echo "{}";';
        $processo = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'html_errors=0', '-r', $codigo], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos);
        $saida = stream_get_contents($canos[1]);
        $erros = stream_get_contents($canos[2]);
        self::assertSame(0, proc_close($processo), $saida . $erros);
        return $saida;
    }

    public function testSemModuloSoSaiAResposta(): void
    {
        self::assertSame('{}', $this->finalizar(['ajax' => true, 'ajax-opcao' => 'admin-topbar-aparencia']));
    }

    public function testComModuloAsBibliotecasDeleContinuamValendo(): void
    {
        self::assertSame('[html-editor]{}', $this->finalizar(['ajax' => true, 'ajax-opcao' => 'x', 'modulo-id' => 'm', 'modulo#m' => ['bibliotecas' => ['html-editor']]]));
        self::assertSame('{}', $this->finalizar(['ajax' => true, 'ajax-opcao' => 'x', 'modulo-id' => 'm']));
    }
}

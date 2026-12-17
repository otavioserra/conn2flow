<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

/**
 * REQ-371 / BATCH-381 (CA-2): com `LANGUAGE_AUTO_DETECT=true` no Central, o `global.js` recarregava o
 * documento do iframe na primeira visita (idioma do navegador diferente do padrão do Central). O idioma do
 * iframe vem do site em volta, então o iframe não recebe a detecção.
 */
final class ModuloDistribuidoCargaUnicaReq371Test extends TestCase
{
    private array $gestorOriginal;
    private array $servidorOriginal;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->gestorOriginal = $_GESTOR ?? [];
        $this->servidorOriginal = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_GESTOR['distributed-context'], $_GESTOR['distributed-frame']);
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->gestorOriginal;
        $_SERVER = $this->servidorOriginal;
    }

    public function testIframeNaoRecebeDeteccaoAutomaticaDeIdioma(): void
    {
        global $_GESTOR;
        $config = ['widget-active' => true, 'auto-detect' => true];
        foreach (['distributed-context' => ['app_id' => 'x'], 'distributed-frame' => ['tipo' => 'login']] as $chave => $valor) {
            $_GESTOR[$chave] = $valor;
            self::assertSame(['widget' => false, 'auto-detect' => false, 'recarga' => false], modulo_distribuido_idioma_cliente($config), $chave);
            unset($_GESTOR[$chave]);
        }
    }

    public function testForaDoIframeValeAConfiguracao(): void
    {
        self::assertSame(['widget' => true, 'auto-detect' => true, 'recarga' => true], modulo_distribuido_idioma_cliente(['widget-active' => true, 'auto-detect' => true]));
        self::assertSame(['widget' => false, 'auto-detect' => true, 'recarga' => true], modulo_distribuido_idioma_cliente(['widget-active' => false, 'auto-detect' => true]));
        self::assertSame(['widget' => false, 'auto-detect' => false, 'recarga' => false], modulo_distribuido_idioma_cliente([]));
    }

    /** A recarga da detecção repetiria o formulário: só é entregue em resposta a GET ou HEAD. */
    #[\PHPUnit\Framework\Attributes\DataProvider('metodos')]
    public function testRecargaAutomaticaSoEmLeitura(?string $metodo, bool $recarga): void
    {
        if ($metodo === null) unset($_SERVER['REQUEST_METHOD']);
        else $_SERVER['REQUEST_METHOD'] = $metodo;
        $avisos = [];
        set_error_handler(static function (int $nivel, string $texto) use (&$avisos): bool { $avisos[] = $texto; return true; });
        try {
            $idioma = modulo_distribuido_idioma_cliente(['widget-active' => true, 'auto-detect' => true]);
        } finally {
            restore_error_handler();
        }
        self::assertSame([], $avisos);
        // O widget e a lista de idiomas (emitida quando um dos dois primeiros vale) não mudam com o método.
        self::assertSame(['widget' => true, 'auto-detect' => true, 'recarga' => $recarga], $idioma);
    }

    public static function metodos(): array
    {
        return ['GET' => ['GET', true], 'HEAD' => ['HEAD', true], 'POST' => ['POST', false], 'PUT' => ['PUT', false], 'ausente (CLI)' => [null, true]];
    }

    public function testRoteadorUsaADecisaoDoContexto(): void
    {
        $gestor = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        self::assertStringContainsString("modulo_distribuido_idioma_cliente((array)(\$_CONFIG['language']", $gestor);
        self::assertStringContainsString("\$autoDetect = \$idiomaCliente['auto-detect'];", $gestor);
        self::assertStringContainsString("'autoDetect' => \$idiomaCliente['recarga']", $gestor);
        self::assertStringNotContainsString("\$_CONFIG['language']['auto-detect']", $gestor);
    }
}

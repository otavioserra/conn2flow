<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-387 / BATCH-397 — roda os testes Python do inventário de aparência.
 *
 * Sem Python o teste é pulado com aviso no ambiente local e falha quando a variável CI está definida.
 */
final class Req387InventarioAparenciaTest extends TestCase
{
    /** @return array{0:int,1:string} */
    private static function executar(array $comando, string $cwd): array
    {
        $env = array_merge(getenv() ?: [], ['PYTHONDONTWRITEBYTECODE' => '1', 'PYTHONIOENCODING' => 'utf-8']);
        $proc = @proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
        if (!is_resource($proc)) {
            return [127, ''];
        }
        $saida = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($proc), $saida];
    }

    private static function python(string $raiz): ?string
    {
        foreach (['python3', 'python'] as $candidato) {
            [$codigo, $saida] = self::executar([$candidato, '--version'], $raiz);
            if ($codigo === 0 && stripos($saida, 'Python 3') !== false) {
                return $candidato;
            }
        }
        return null;
    }

    public function testSuitePythonDoInventarioDeAparencia(): void
    {
        $raiz = dirname(__DIR__, 3);
        $python = self::python($raiz);
        if ($python === null) {
            $mensagem = 'Python 3 não encontrado: testes do inventário de aparência (REQ-387) não rodaram.';
            if (getenv('CI') !== false && getenv('CI') !== '') {
                $this->fail($mensagem);
            }
            $this->markTestSkipped($mensagem);
        }

        [$codigo, $saida] = self::executar(
            [$python, '-B', '-m', 'unittest', 'tests/Unit/Python/test_ui_inventario.py'],
            $raiz
        );
        $this->assertSame(0, $codigo, "unittest do inventário falhou:\n" . $saida);
        $this->assertStringContainsString('OK', $saida);
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-388 / BATCH-398: cor literal nova na interface falha aqui; redução passa. Como tratar a falha e renovar a base:
 * ai-workspace/pt-br/docs/guides/ui-themes.md.
 *
 * Sem Python 3 o teste é pulado no ambiente local e falha quando a variável CI está definida.
 */
final class Req388SentinelaCorTest extends TestCase
{
    private const BASE = 'tests/Fixtures/req388/linha-de-base-cores.json';

    /** @return array{0:int,1:string} */
    private static function executar(array $comando): array
    {
        $env = ['PYTHONDONTWRITEBYTECODE' => '1', 'PYTHONIOENCODING' => 'utf-8'] + (getenv() ?: []);
        $proc = @proc_open($comando, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $canos, dirname(__DIR__, 3), $env);
        if (!is_resource($proc)) return [127, ''];
        $saida = (string)stream_get_contents($canos[1]);
        return [proc_close($proc), $saida];
    }

    private function sentinela(string $base): array
    {
        foreach (['python3', 'python'] as $python) {
            [$codigo, $versao] = self::executar([$python, '--version']);
            if ($codigo === 0 && str_contains($versao, 'Python 3')) return self::executar([$python, '-B', 'cli/scripts/ui_inventario.py', '--sentinela', '--base', $base]);
        }
        if ((string)getenv('CI') !== '') self::fail('Python 3 não encontrado: a sentinela de cor não rodou.');
        self::markTestSkipped('Python 3 não encontrado: a sentinela de cor não rodou.');
    }

    /** Compara com uma cópia alterada da base: tirar um arquivo dela equivale a surgir uma cor nova no repositório. */
    private function comBase(callable $mudar): array
    {
        $dados = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/' . self::BASE), true, 512, JSON_THROW_ON_ERROR);
        $mudar($dados['contagem']);
        $arquivo = (string)tempnam(sys_get_temp_dir(), 'c2f388');
        file_put_contents($arquivo, json_encode($dados, JSON_THROW_ON_ERROR));
        try {
            return $this->sentinela($arquivo);
        } finally {
            unlink($arquivo);
        }
    }

    public function testNenhumaCorLiteralNova(): void
    {
        [$codigo, $saida] = $this->sentinela(self::BASE);
        self::assertSame(0, $codigo, "Cor literal nova na interface. Veja ai-workspace/pt-br/docs/guides/ui-themes.md.\n" . substr($saida, -3000));
    }

    public function testReducaoPassa(): void
    {
        [$codigo, $saida] = $this->comBase(function (array &$contagem): void {
            array_walk_recursive($contagem, function (int &$n): void { $n++; });
            $contagem['gestor/removido.html'] = ['tema' => ['bg-slate-100' => 3]];
        });
        self::assertSame(0, $codigo, substr($saida, -1500));
    }

    public function testCorNovaFalhaEDizQual(): void
    {
        $arquivo = '';
        [$codigo, $saida] = $this->comBase(function (array &$contagem) use (&$arquivo): void {
            $arquivo = (string)array_key_first($contagem);
            unset($contagem[$arquivo]);
        });
        self::assertSame(1, $codigo, substr($saida, -1500));
        self::assertNotSame('', $arquivo);
        self::assertStringContainsString("NOVO: $arquivo|", $saida);
    }
}

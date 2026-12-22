<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-388 / BATCH-398: a galeria monta com as fontes reais e, se uma falta, para e diz qual. Cada caso roda em outro processo. */
final class Req388GaleriaTest extends TestCase
{
    private static function rodar(string $codigo): string
    {
        $arquivo = (string)tempnam(sys_get_temp_dir(), 'c2f388');
        $amostra = var_export(dirname(__DIR__, 2) . '/Fixtures/req388/amostra.php', true);
        file_put_contents($arquivo, "<?php set_error_handler(function (\$n, \$m, \$f, \$l) { throw new ErrorException(\$m, 0, \$n, \$f, \$l); });
            require $amostra; try { $codigo } catch (Throwable \$e) { echo 'ERRO: ', \$e->getMessage(); }");
        try {
            return (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo));
        } finally {
            unlink($arquivo);
        }
    }

    public static function amostras(): array
    {
        return ['pt-br' => ['pt-br', 'classic', 'Registros por página'], 'en' => ['en', 'original', 'Deletion Confirmation'], 'Claro' => ['pt-br', 'light', 'Registros por página'], 'Escuro' => ['en', 'dark', 'Deletion Confirmation']];
    }

    #[DataProvider('amostras')]
    public function testMontaComOsComponentesReais(string $idioma, string $tema, string $textoReal): void
    {
        $html = self::rodar("galeria_iniciar('$idioma'); echo galeria_amostra('$tema');");
        self::assertStringNotContainsString('ERRO:', $html);
        self::assertSame(1, preg_match('/<html\b[^>]*>/', $html, $raiz));
        self::assertStringContainsString('lang="' . $idioma . '"', $raiz[0]);
        self::assertStringContainsString('data-c2f-appearance="' . $tema . '"', $raiz[0]);
        self::assertStringContainsString($textoReal, $html);
        foreach (['data-admin-sidebar', 'id="topbar-', 'data-c2f-listar', 'data-c2f-modal="delecao"', 'dashboard-module-card', 'id="form-real"', '[data-c2f-appearance="classic"]', '[data-c2f-appearance="light"]', '[data-c2f-appearance="dark"]'] as $real) {
            self::assertStringContainsString($real, $html);
        }
        $visivel = (string)preg_replace('~<(script|style)\b.*?</\1>~s', '', $html);
        self::assertDoesNotMatchRegularExpression('/@\[\[|#[a-z]+(?:-[a-z]+)+#/', $visivel, 'marcador sem valor');
    }

    public function testFonteAusenteParaAGaleria(): void
    {
        self::assertSame('ERRO: Fonte real ausente: gestor/assets/nao-existe.css', self::rodar("galeria_fonte('assets/nao-existe.css');"));
        self::assertStringContainsString('Fonte real ausente: gestor/resources/en/components/nao-existe', self::rodar("galeria_iniciar('en'); gestor_componente(['id' => 'nao-existe']);"));
        self::assertStringContainsString('célula "nao-existe" ausente', self::rodar("galeria_iniciar('en'); galeria_celula('<p></p>', 'nao-existe');"));
        self::assertSame('ERRO: Variável real ausente: nao-existe', self::rodar("galeria_iniciar('en'); galeria_variavel('nao-existe');"));
        self::assertSame('ERRO: Tema fora do catálogo: nao-existe', self::rodar("galeria_iniciar('en'); galeria_amostra('nao-existe');"));
    }

    public function testFicaForaDoProduto(): void
    {
        exec('git -C ' . escapeshellarg(dirname(__DIR__, 3)) . ' grep -l -i -E "_galeria/|req388" -- gestor', $saida, $codigo);
        self::assertSame([1, []], [$codigo, $saida]);
    }
}

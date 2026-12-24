<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-434: nenhum marcador de ícone das telas de módulo fica sem variável no idioma, o que o deixava cru na tela. */
final class ModulosRotulosReq434Test extends TestCase
{
    private const MODULO = __DIR__ . '/../../../gestor/modulos/modulos/';

    public static function paginas(): array
    {
        $casos = [];
        foreach (['pt-br', 'en'] as $idioma) foreach (['modulos-adicionar', 'modulos-editar'] as $pagina) $casos["$idioma $pagina"] = [$idioma, $pagina];

        return $casos;
    }

    #[DataProvider('paginas')]
    public function testMarcadoresDaTelaTemTexto(string $idioma, string $pagina): void
    {
        $manifesto = json_decode((string)file_get_contents(self::MODULO . 'modulos.json'), true, 512, JSON_THROW_ON_ERROR);
        $textos = array_column($manifesto['resources'][$idioma]['variables'], 'value', 'id');
        preg_match_all('/#(form-[a-z0-9-]+)#/', (string)file_get_contents(self::MODULO . "resources/$idioma/pages/$pagina/$pagina.html"), $marcadores);

        self::assertContains('form-icon-2-tailwind-label', $marcadores[1]);
        self::assertSame([], array_values(array_filter(array_unique($marcadores[1]), static fn($id) => trim((string)($textos[$id] ?? '')) === '')));
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** BL-168: a ordem das camadas é lida da estrutura do CSS, não de qualquer texto que contenha `@layer`. */
final class CssCamadasOrdemBl168Test extends TestCase
{
    /** Leitura anterior ao BL-168, para provar que os CSS gerados dão o mesmo resultado. */
    private static function anterior(string $css): string
    {
        preg_match_all('/@layer\s+([\w.,\s-]+)[;{]/', $css, $match);
        $camadas = array_unique(array_filter(array_map('trim', explode(',', implode(',', $match[1]))), 'strlen'));

        return $camadas ? '@layer ' . implode(',', $camadas) . ';' : '';
    }

    /** @return array<string,array{0:string,1:string}> */
    public static function casos(): array
    {
        return [
            'sem camadas' => ['.a{color:red}', ''],
            'vazio' => ['', ''],
            'declaração e blocos' => ['@layer theme, base;@layer utilities{.a{x:1}}@layer base{b{x:1}}', '@layer theme,base,utilities;'],
            'comentário' => ['/* @layer falsa; @layer outra{ */@layer theme{a{x:1}}', '@layer theme;'],
            'comentário com chave e aspas' => ['/* } { " \' */@layer theme{/* } */a{x:1}}@layer base{b{x:1}}', '@layer theme,base;'],
            'comentário dentro da declaração' => ['@layer/**/theme/* , falsa */, base;', '@layer theme,base;'],
            'comentário sem fim' => ['@layer theme;/* @layer falsa;', '@layer theme;'],
            'texto entre aspas' => ['.a{content:"@layer falsa;{"}@layer theme{b{x:1}}', '@layer theme;'],
            'aspas simples com escape' => ['.a{content:\'it\\\'s } @layer falsa{\'}@layer theme{b{x:1}}', '@layer theme;'],
            'url sem aspas' => ['.a{background:url(data:image/x;a{@layer\\)falsa;b)}@layer theme{b{x:1}}', '@layer theme;'],
            'url sem aspas com apóstrofo escapado' => ['.a{background:url( a\\\'b.png )}@layer theme{b{x:1}}', '@layer theme;'],
            'seletor com escape' => ['.a\\{b,.c\\"d{x:1}@layer theme{b{x:1}}', '@layer theme;'],
            'fim de linha CRLF' => ["@layer theme,\r\n  base;\r\n@layer a\r\n{\r\n.x{y:1}\r\n}", '@layer theme,base,a;'],
            'aninhada' => ['@layer a{@layer b{.x{y:1}}@layer c,d;}@layer e{.x{y:1}}', '@layer a,a.b,a.c,a.d,e;'],
            'aninhada em dois níveis' => ['@layer a{@layer b{@layer c{.x{y:1}}}}', '@layer a,a.b,a.b.c;'],
            'nome composto' => ['@layer a.b{@layer c{.x{y:1}}}', '@layer a.b,a.b.c;'],
            'em media e supports' => ['@media (width>=1px){@layer a{@supports (x:y){@layer b{.x{y:1}}}}}@layer c{.x{y:1}}', '@layer a,a.b,c;'],
            'anônima' => ['@layer{@layer dentro{.x{y:1}}}@layer c{.x{y:1}}', '@layer c;'],
            'depois de bloco comum' => ['.x{y:1;z:2}@layer a;@media print{.x{y:1}}@layer b{.x{y:1}}', '@layer a,b;'],
            'at-rule parecida' => ['@layer-falsa x;@import url("a.css") layer(z);@layer a;', '@layer a;'],
            'maiúsculas' => ['@LAYER a;', '@layer a;'],
            'BOM no início' => ["\xEF\xBB\xBF@layer theme,base;@layer utilities{.a{x:1}}", '@layer theme,base,utilities;'],
            'chave sobrando' => ['}}@layer a{.x{y:1}}}@layer b{.x{y:1}}', '@layer a,b;'],
        ];
    }

    #[DataProvider('casos')]
    public function testLeAEstruturaDoCss(string $css, string $esperado): void
    {
        self::assertSame($esperado, gestor_css_camadas_ordem($css));
    }

    public function testCssGeradosDoRepositorioDaoOMesmoResultado(): void
    {
        $gestor = dirname(__DIR__, 3) . '/gestor';
        $diferentes = [];
        $total = 0;
        foreach (['resources', 'modulos'] as $pasta) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($gestor . '/' . $pasta, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
                if (!str_ends_with($arquivo->getFilename(), '.precompiled.css')) continue;
                $total++;
                $css = (string)file_get_contents($arquivo->getPathname());
                if (gestor_css_camadas_ordem($css) !== self::anterior($css)) $diferentes[] = $arquivo->getPathname();
            }
        }
        self::assertGreaterThan(100, $total);
        self::assertSame([], $diferentes);
    }

    public function testEntradaGrandeELinear(): void
    {
        $css = '@layer a{' . str_repeat('.x\\:y{b:"c;{";d:url(e;f)}/* @layer z; */', 20000) . '}' . str_repeat('(', 100000) . '@layer';
        $inicio = microtime(true);
        self::assertSame('@layer a;', gestor_css_camadas_ordem($css));
        self::assertLessThan(3.0, microtime(true) - $inicio);
    }
}

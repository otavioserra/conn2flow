<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class GestorPaginaRecursosTest extends TestCase
{
    protected function setUp(): void
    {
        global $_GESTOR;

        $_GESTOR['recursos-incluidos-hashes'] = [];
        $_GESTOR['html-extra-head'] = [];
        $_GESTOR['css'] = [];
        $_GESTOR['css-precompiled'] = [];
        $_GESTOR['css-compiled'] = [];
        unset($_GESTOR['tailwind-page-bundle']);
    }

    public function testIncluiRecursosUmaVezPorConteudo(): void
    {
        global $_GESTOR;

        gestor_pagina_recursos_incluir([
            'html_extra_head' => '<meta name="x-test" content="1">',
            'css' => '.card { color: red; }',
            'css_precompiled' => '.precompiled { display: grid; }',
            'css_compiled' => '.compiled { display: block; }',
        ]);
        gestor_pagina_recursos_incluir([
            'html_extra_head' => '<meta name="x-test" content="1">',
            'css' => '.card { color: red; }',
            'css_precompiled' => '.precompiled { display: grid; }',
            'css_compiled' => '.compiled { display: block; }',
        ]);

        self::assertCount(4, $_GESTOR['recursos-incluidos-hashes']);
        self::assertCount(1, $_GESTOR['html-extra-head']);
        self::assertCount(3, $_GESTOR['css']);
        self::assertCount(1, $_GESTOR['css-precompiled']);
        self::assertCount(3, $_GESTOR['css-compiled']);
    }

    public function testConteudosDistintosSaoMantidosSeparadamente(): void
    {
        global $_GESTOR;

        gestor_pagina_recursos_incluir(['css' => '.a { color: red; }']);
        gestor_pagina_recursos_incluir(['css' => '.b { color: blue; }']);

        self::assertCount(2, $_GESTOR['recursos-incluidos-hashes']);
        self::assertSame(6, count($_GESTOR['css']));
        self::assertStringContainsString('.a { color: red; }', implode('', $_GESTOR['css']));
        self::assertStringContainsString('.b { color: blue; }', implode('', $_GESTOR['css']));
    }

    public function testOrdenaLayoutAntesDeDependenciasERecursosTailwind(): void
    {
        global $_GESTOR;

        gestor_pagina_recursos_incluir([
            'css_precompiled' => '.resource { display: block; }',
            'css_precompiled_role' => 'resource-precompiled',
        ]);
        gestor_pagina_recursos_incluir([
            'css_precompiled' => '.layout { box-sizing: border-box; }',
            'css_precompiled_role' => 'layout-precompiled',
        ]);
        gestor_pagina_recursos_incluir([
            'css_precompiled' => '.dependency { display: grid; }',
            'css_precompiled_role' => 'dependency-precompiled',
        ]);
        gestor_pagina_recursos_incluir([
            'css_precompiled' => '.page { display: flex; }',
            'css_precompiled_role' => 'page-precompiled',
        ]);

        $ordered = gestor_css_precompiled_ordenar($_GESTOR['css-precompiled']);
        self::assertCount(4, $ordered);
        self::assertStringContainsString('layout-precompiled', $ordered[0]);
        self::assertStringContainsString('dependency-precompiled', $ordered[1]);
        self::assertStringContainsString('page-precompiled', $ordered[2]);
        self::assertStringContainsString('resource-precompiled', $ordered[3]);
    }

    public function testBundleDaPaginaSubstituiSomenteSidecarsPrecompiladosIsolados(): void
    {
        global $_GESTOR;

        foreach ([
            'layout-precompiled' => '.layout{}',
            'dependency-precompiled' => '.dependency{}',
            'resource-precompiled' => '.resource{}',
            'page-precompiled' => '.page{}',
        ] as $role => $css) {
            gestor_pagina_recursos_incluir([
                'css_precompiled' => $css,
                'css_precompiled_role' => $role,
            ]);
        }

        $_GESTOR['tailwind-page-bundle'] = true;
        $ordered = gestor_css_precompiled_ordenar($_GESTOR['css-precompiled']);

        self::assertCount(1, $ordered);
        self::assertStringContainsString('page-precompiled', $ordered[0]);
        self::assertStringNotContainsString('layout-precompiled', $ordered[0]);
    }

    /** CSS no formato do Tailwind 4: a ordem das camadas vem do layout, e a responsiva vem depois da classe base. */
    private const COMPLETO = '@layer properties{*{--tw-x:0}}@layer theme{:root{--a:1}}@layer base{*{margin:0}}@layer components;@layer utilities{.grid-cols-1{x:1}.md\:grid-cols-2{x:2}}';
    private const DEPENDENCIA = '@layer utilities{.grid-cols-1{x:1}}';

    /** @param array<int,array{0:string,1:string}> $inclusoes papel e CSS, na ordem do runtime. */
    private static function folhas(array $inclusoes, bool $bundle): array
    {
        global $_GESTOR;

        $_GESTOR['tailwind-page-bundle'] = $bundle;
        foreach ($inclusoes as [$papel, $css]) {
            gestor_pagina_recursos_incluir(['css_precompiled' => $css, 'css_precompiled_role' => $papel . '-precompiled']);
        }

        return array_map(static function (string $folha): array {
            preg_match('/^<style data-tailwind-role="(\w+)-precompiled">(.*)<\/style>$/s', trim($folha), $m);
            return [$m[1], trim($m[2])];
        }, array_values(gestor_css_precompiled_ordenar($_GESTOR['css-precompiled'])));
    }

    public function testPaginaIgualAoLayoutContinuaSendoOBundle(): void
    {
        self::assertSame([['page', self::COMPLETO]], self::folhas([
            ['layout', self::COMPLETO], ['page', self::COMPLETO], ['dependency', self::DEPENDENCIA],
        ], true));
    }

    public function testPaginaIgualAoLayoutSemBundleSaiUmaVezEDepoisDaDependencia(): void
    {
        self::assertSame([
            ['layout', '@layer properties,theme,base,components,utilities;'],
            ['dependency', self::DEPENDENCIA],
            ['page', self::COMPLETO],
        ], self::folhas([
            ['layout', self::COMPLETO], ['page', self::COMPLETO], ['dependency', self::DEPENDENCIA],
        ], false));
    }

    public function testPaginaDiferenteDoLayoutNaoMuda(): void
    {
        $pagina = self::COMPLETO . '.so-da-pagina{}';
        $inclusoes = [['layout', self::COMPLETO], ['page', $pagina], ['dependency', self::DEPENDENCIA]];

        self::assertSame([['page', $pagina]], self::folhas($inclusoes, true));
        $this->setUp();
        self::assertSame([['layout', self::COMPLETO], ['dependency', self::DEPENDENCIA], ['page', $pagina]], self::folhas($inclusoes, false));
    }

    /** @return array<string,array{0:array<int,array{0:string,1:string}>,1:bool,2:list<string>}> */
    public static function ordensDeInclusao(): array
    {
        [$l, $p, $d, $r] = array_map(static fn(string $papel): array => [$papel, self::COMPLETO], ['layout', 'page', 'dependency', 'resource']);

        return [
            'dependência igual antes, com bundle' => [[$d, $l, $p], true, ['page']],
            'recurso igual antes, com bundle' => [[$r, $l, $p], true, ['page']],
            'página antes do layout, com bundle' => [[$p, $l, $d], true, ['page']],
            'tudo repetido, com bundle' => [[$l, $p, $l, $p, $d, $r], true, ['page']],
            'tudo repetido, sem bundle' => [[$l, $p, $l, $p, $d, $r], false, ['layout', 'page']],
            'recurso igual antes, sem bundle' => [[$r, $p], false, ['resource']],
            'só o layout' => [[$l, $l], false, ['layout']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('ordensDeInclusao')]
    public function testOCssIgualSaiUmaVezEmQualquerOrdem(array $inclusoes, bool $bundle, array $papeis): void
    {
        $folhas = self::folhas($inclusoes, $bundle);

        self::assertSame($papeis, array_column($folhas, 0));
        self::assertCount(1, array_keys(array_column($folhas, 1), self::COMPLETO, true));
    }

    public function testFolhaSemCamadasNaoInventaOrdem(): void
    {
        self::assertSame([['layout', ''], ['page', '.a{}']], self::folhas([['layout', '.a{}'], ['page', '.a{}']], false));
    }
}

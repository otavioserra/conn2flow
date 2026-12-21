<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'gestor.php';

/**
 * REQ-184 (site) / BATCH-177 — o iframe distribuído roda no modo Tailwind do painel.
 *
 * Sem `framework_css`, o compilador grava `fomantic-ui` no `layout-distributed-embed` e o
 * `gestor_framework_css_resolver()` injeta o Fomantic no iframe: raiz em 14px, Lato no título,
 * botão `ui basic` e popup no lugar da dica. A tipografia do título copia a do painel e precisa
 * continuar igual à do `layout-administrativo-tailwind`.
 */
final class DistributedEmbedTailwindReq184Test extends TestCase
{
    private const LINGUAS = ['pt-br', 'en'];

    private static function recursos(): string
    {
        return CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR;
    }

    /** @return array<string, string> Declarações de uma regra CSS, normalizadas. */
    private static function declaracoes(string $css, string $seletor): array
    {
        $padrao = '/(?:^|[}\/])[ \t]*' . preg_quote($seletor, '/') . '\s*\{([^}]*)\}/m';
        self::assertSame(1, preg_match($padrao, $css, $m), 'Regra ausente: ' . $seletor);
        $saida = [];
        foreach (explode(';', (string)preg_replace('#/\*.*?\*/#s', '', $m[1])) as $linha) {
            if (strpos($linha, ':') === false) continue;
            [$prop, $valor] = array_map('trim', explode(':', $linha, 2));
            $saida[strtolower($prop)] = strtolower(preg_replace('/\s+/', ' ', $valor));
        }
        ksort($saida);
        return $saida;
    }

    public function testLayoutDistribuidoDeclaraTailwindNasDuasLinguas(): void
    {
        foreach (self::LINGUAS as $lingua) {
            $layouts = json_decode((string)file_get_contents(self::recursos() . $lingua . '/layouts.json'), true);
            self::assertIsArray($layouts, $lingua);
            $embed = array_values(array_filter($layouts, static fn($l) => ($l['id'] ?? '') === 'layout-distributed-embed'));
            self::assertCount(1, $embed, $lingua);
            self::assertSame('tailwindcss', $embed[0]['framework_css'] ?? null, $lingua);
            self::assertTrue(version_compare((string)$embed[0]['version'], '1.5', '>='), $lingua);
        }
    }

    public function testDadoCompiladoDoLayoutDistribuidoEhTailwind(): void
    {
        $dados = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/db/data/LayoutsData.json'), true);
        self::assertIsArray($dados);
        $embed = array_values(array_filter($dados, static fn($l) => ($l['id'] ?? '') === 'layout-distributed-embed'));
        self::assertCount(count(self::LINGUAS), $embed);
        foreach ($embed as $registro) {
            self::assertSame('tailwindcss', $registro['framework_css'] ?? null, (string)($registro['language'] ?? ''));
        }
    }

    public function testPaginaTailwindNoIframeNaoCarregaFomantic(): void
    {
        $resolucao = gestor_framework_css_resolver('tailwindcss', 'tailwindcss');
        self::assertSame('tailwindcss', $resolucao['modo']);
        self::assertFalse($resolucao['fomantic']);
    }

    /** Frente C: tela de envio do admin-arquivos sem ícones coringa nem restos do Fomantic. */
    public function testTelaDeEnvioUsaIconesCertosENavegacaoDeVolta(): void
    {
        $base = CONN2FLOW_GESTOR_ROOT . '/modulos/admin-arquivos';
        $manifesto = json_decode((string)file_get_contents($base . '/admin-arquivos.json'), true);
        self::assertIsArray($manifesto);

        foreach (self::LINGUAS as $lingua) {
            $pagina = $base . '/resources/' . $lingua . '/pages/admin-arquivos-adicionar/admin-arquivos-adicionar.';
            $html = (string)file_get_contents($pagina . 'html');
            $css = (string)file_get_contents($pagina . 'css');

            self::assertStringNotContainsString('data-lucide="info"', $html, $lingua);
            self::assertDoesNotMatchRegularExpression('/<i class="[^"]*\bicon\b/', $html, $lingua);
            foreach (['arrow-left', 'cloud-upload', 'folder-open', 'grid-3x3', 'grid-2x2', 'layout-grid', 'list'] as $icone) {
                self::assertStringContainsString('data-lucide="' . $icone . '"', $html, $lingua . ' ' . $icone);
            }
            self::assertStringContainsString('@[[back-to-files]]@', $html, $lingua);
            self::assertStringContainsString('id="c2f-dest-breadcrumb"', $html, $lingua);
            self::assertStringContainsString('<!-- botao-voltar < -->', $html, $lingua);

            // Rótulo fora da trilha recortada, barra com estado animado e movimento reduzido respeitado.
            self::assertMatchesRegularExpression('/<div class="c2f-progress-track"><div class="bar"><\/div><\/div>\s*<div class="progress">/', $html, $lingua);
            self::assertStringContainsString('.c2f-progress-ativo .bar', $css, $lingua);
            self::assertStringContainsString('.c2f-progress-concluido .bar', $css, $lingua);
            self::assertStringContainsString('.c2f-progress-error .bar', $css, $lingua);
            self::assertStringContainsString('prefers-reduced-motion: reduce', $css, $lingua);
            self::assertDoesNotMatchRegularExpression('/rgba\(34,\s*36,\s*38|#2185d0|^\.hidden\s*\{/mi', $css, $lingua);

            $variaveis = array_column($manifesto['resources'][$lingua]['variables'], 'value', 'id');
            self::assertNotEmpty($variaveis['back-to-files'] ?? '', $lingua);
        }

        $js = (string)file_get_contents($base . '/admin-arquivos.js');
        self::assertStringContainsString("toggleClass('c2f-progress-ativo', estado === 'ativo')", $js);
        self::assertStringContainsString("$('#c2f-back-to-files').attr('href'", $js);
        self::assertStringContainsString("'/adicionar/?dir=' + encodeURIComponent(dir) + consultaSeletor()", $js);
    }

    public function testTituloDoIframeTemATipografiaDoPainel(): void
    {
        $admin = (string)file_get_contents(self::recursos() . 'pt-br/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.css');
        $h1Painel = self::declaracoes($admin, '[data-admin-main] h1');
        // REQ-373: a cor do painel é token com o literal de reserva; o embed, outro documento, usa o literal.
        $h1Painel['color'] = preg_replace('/^var\(--c2fc-[\w-]+, (.+)\)$/', '$1', $h1Painel['color']);
        $iconePainel = self::declaracoes($admin, '[data-admin-main] h1 > svg');

        foreach (self::LINGUAS as $lingua) {
            $embed = (string)file_get_contents(self::recursos() . $lingua . '/layouts/layout-distributed-embed/layout-distributed-embed.css');
            self::assertSame($h1Painel, self::declaracoes($embed, '[data-distributed-embed=panel] h1'), $lingua);
            self::assertSame($iconePainel, self::declaracoes($embed, '[data-distributed-embed=panel] h1 > svg'), $lingua);
            // Mesma calha do <main> do painel (px-4 py-6), sem compensar a raiz de 14px do Fomantic.
            self::assertSame('1.5rem 1rem', self::declaracoes($embed, '[data-distributed-content]')['padding'] ?? null, $lingua);
        }
    }
}

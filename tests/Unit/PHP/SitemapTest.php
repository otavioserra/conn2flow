<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'sitemap.php';

/**
 * req-110 (BATCH-110) — elegibilidade das páginas e manipulação do `sitemap.xml`.
 *
 * As funções cobertas aqui são PURAS: decidem o que entra no sitemap e montam/editam o XML sem
 * tocar no banco nem no disco. O caminho com banco (`sitemap_gerar_completo`) apenas orquestra estas.
 */
final class SitemapTest extends TestCase
{
    /** Página pública, ativa, dentro da janela de publicação. */
    private function paginaValida(array $sobrescrever = []): array
    {
        return array_merge([
            'caminho' => 'sobre-nos/',
            'language' => 'pt-br',
            'tipo' => 'pagina',
            'status' => 'A',
            'sem_permissao' => 1,
            'data_modificacao' => '2026-08-10 12:00:00',
            'data_publicacao_inicio' => null,
            'data_publicacao_fim' => null,
        ], $sobrescrever);
    }

    // ===== Idiomas ativos

    /** Executa com o ambiente dado e devolve o anterior no fim. */
    private function comAmbiente(array $ambiente, callable $acao): void
    {
        $antes = $GLOBALS['_GESTOR'] ?? null;
        $GLOBALS['_GESTOR'] = array_merge(['url-full-http' => 'https://exemplo.test/', 'linguagem-padrao' => 'pt-br', 'linguagem-codigo' => 'pt-br'], $ambiente);
        try {
            $acao();
        } finally {
            $GLOBALS['_GESTOR'] = $antes;
        }
    }

    public function testPaginaDeIdiomaDesligadoFicaDeFora(): void
    {
        $es = $this->paginaValida(['language' => 'es']);
        $this->comAmbiente(['languages' => ['pt-br', 'en']], function () use ($es): void {
            self::assertFalse(sitemap_pagina_elegivel($es));
            self::assertTrue(sitemap_pagina_elegivel($this->paginaValida(['language' => 'en'])));
            self::assertTrue(sitemap_pagina_elegivel($this->paginaValida(['language' => 'PT-BR'])));
            self::assertTrue(sitemap_pagina_elegivel($this->paginaValida(['language' => null])));
        });
        $this->comAmbiente(['languages' => ['pt-br', 'en', 'es']], fn () => self::assertTrue(sitemap_pagina_elegivel($es)));
    }

    public function testSemListaDeIdiomasNadaEhFiltrado(): void
    {
        foreach ([[], ['languages' => null], ['languages' => []], ['languages' => ''], ['languages' => ['', ' ']]] as $ambiente) {
            $this->comAmbiente($ambiente, fn () => self::assertTrue(sitemap_pagina_elegivel($this->paginaValida(['language' => 'es']))));
        }
    }

    public function testGeracaoCompletaEAtualizacaoSeguemOsIdiomasAtivos(): void
    {
        $pasta = sys_get_temp_dir() . '/c2f-sitemap-' . bin2hex(random_bytes(5));
        $saida = [];
        // Processo próprio: as funções de banco são dublês e não podem vazar para os outros testes.
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__, 2) . '/Fixtures/sitemap-idiomas.php', $pasta])) . ' 2>&1', $saida, $codigo);
        self::assertSame(0, $codigo, implode("\n", $saida));
        $r = json_decode(implode('', $saida), true);
        self::assertIsArray($r, implode("\n", $saida));

        $pt = 'https://exemplo.test/sobre/';
        $en = 'https://exemplo.test/en/about/';
        $es = 'https://exemplo.test/es/sobre/';
        self::assertSame([$pt, $en], $r['desligado']);
        self::assertSame([$pt, $en, $es], $r['ligado']);
        self::assertSame([$pt, $en, $es], $r['ausente']);
        self::assertSame([$pt, $en], $r['desligado-sincroniza'], 'a edição tira do arquivo a página do idioma que foi desligado');
        self::assertSame([$pt, $en, $es], $r['religado-sincroniza']);
    }

    // ===== Elegibilidade

    public function testPaginaPublicaAtivaEntraNoSitemap(): void
    {
        self::assertTrue(sitemap_pagina_elegivel($this->paginaValida()));
    }

    public function testPaginaPublicaDeSistemaAGORAEntra(): void
    {
        // req-112: o `tipo` deixou de ser critério — `/signin/` e afins são `tipo='sistema'` e
        // públicas, e passam a ser indexáveis. O painel administrativo continua fora por permissão.
        self::assertTrue(sitemap_pagina_elegivel($this->paginaValida([
            'tipo' => 'sistema',
            'caminho' => 'signin/',
        ])));

        self::assertTrue(sitemap_pagina_elegivel($this->paginaValida([
            'tipo' => 'sistema',
            'caminho' => 'forgot-password/',
        ])));
    }

    public function testPainelAdministrativoContinuaForaPorExigirPermissao(): void
    {
        self::assertFalse(sitemap_pagina_elegivel($this->paginaValida([
            'tipo' => 'sistema',
            'caminho' => 'admin-paginas/',
            'sem_permissao' => null,
        ])));
    }

    public function testRotasPublicasQueNaoSaoConteudoFicamDeFora(): void
    {
        // req-112: abrir o sitemap para `tipo='sistema'` deixaria entrar callback de OAuth,
        // processador de formulário e tela de confirmação — que não são página de navegação.
        $naoIndexaveis = [
            'oauth-callback/',
            'oauth-authenticate/',
            'social-login/',
            'signin-2fa/',
            'validate-user/',
            'email-confirmation/',
            'forms-submissions-process/',
            'pagina-de-impressao/',
            'dashboard-site-toolbar/',
            'forgot-password-confirmation/',
            'redefine-password-confirmation/',
            'contact/success/',
            'admin-arquivos/emissao-teste/',
        ];

        foreach ($naoIndexaveis as $caminho) {
            self::assertFalse(
                sitemap_pagina_elegivel($this->paginaValida(['tipo' => 'sistema', 'caminho' => $caminho])),
                'Não deveria indexar: ' . $caminho
            );
        }
    }

    public function testCaminhoNaoIndexavelEhFuncaoPura(): void
    {
        self::assertTrue(sitemap_caminho_nao_indexavel('oauth-callback'));
        self::assertTrue(sitemap_caminho_nao_indexavel('/OAuth-Callback/'));
        self::assertTrue(sitemap_caminho_nao_indexavel('qualquer-coisa-confirmation'));
        self::assertTrue(sitemap_caminho_nao_indexavel('contato/success'));
        self::assertFalse(sitemap_caminho_nao_indexavel('signin'));
        self::assertFalse(sitemap_caminho_nao_indexavel('sobre-nos'));
        self::assertFalse(sitemap_caminho_nao_indexavel(''));
    }

    public function testPaginaQueExigePermissaoFicaDeFora(): void
    {
        self::assertFalse(sitemap_pagina_elegivel($this->paginaValida(['sem_permissao' => null])));
        self::assertFalse(sitemap_pagina_elegivel($this->paginaValida(['sem_permissao' => 0])));
    }

    public function testPaginaInativaOuExcluidaFicaDeFora(): void
    {
        self::assertFalse(sitemap_pagina_elegivel($this->paginaValida(['status' => 'I'])));
        self::assertFalse(sitemap_pagina_elegivel($this->paginaValida(['status' => 'D'])));
    }

    public function testRotasUtilitariasDoGestorFicamDeFora(): void
    {
        // req-112: `signin/` e `signup/` saíram desta lista — agora são indexáveis.
        foreach (['cookies-is-mandatory/', '404/', '_gestor-cookie-verify/abc/'] as $caminho) {
            self::assertFalse(
                sitemap_pagina_elegivel($this->paginaValida(['caminho' => $caminho])),
                'Deveria excluir: ' . $caminho
            );
        }
    }

    public function testCaminhoVazioFicaDeFora(): void
    {
        self::assertFalse(sitemap_pagina_elegivel($this->paginaValida(['caminho' => ''])));
        self::assertFalse(sitemap_pagina_elegivel('não é array'));
    }

    public function testJanelaDePublicacaoEhRespeitada(): void
    {
        $agora = strtotime('2026-08-13 12:00:00');

        // Agendada para o futuro: ainda não responde, então não entra.
        self::assertFalse(sitemap_pagina_elegivel(
            $this->paginaValida(['data_publicacao_inicio' => '2026-09-01 00:00:00']),
            $agora
        ));

        // Já expirada.
        self::assertFalse(sitemap_pagina_elegivel(
            $this->paginaValida(['data_publicacao_fim' => '2026-08-01 00:00:00']),
            $agora
        ));

        // Dentro da janela.
        self::assertTrue(sitemap_pagina_elegivel(
            $this->paginaValida([
                'data_publicacao_inicio' => '2026-08-01 00:00:00',
                'data_publicacao_fim' => '2026-12-31 23:59:59',
            ]),
            $agora
        ));
    }

    public function testDataZeradaDoMysqlNaoInvalidaAPagina(): void
    {
        self::assertTrue(sitemap_pagina_elegivel($this->paginaValida([
            'data_publicacao_inicio' => '0000-00-00 00:00:00',
            'data_publicacao_fim' => '0000-00-00 00:00:00',
        ])));
    }

    // ===== Montagem do XML

    public function testMontaSitemapValidoComLastmod(): void
    {
        $xml = sitemap_xml_montar([
            ['loc' => 'https://site.test/', 'lastmod' => '2026-08-10 12:00:00'],
            ['loc' => 'https://site.test/sobre-nos/', 'lastmod' => null],
        ]);

        self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        self::assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $xml);
        self::assertStringContainsString('<loc>https://site.test/</loc>', $xml);
        self::assertStringContainsString('<loc>https://site.test/sobre-nos/</loc>', $xml);
        self::assertSame(1, substr_count($xml, '<lastmod>'));
        self::assertNotFalse(simplexml_load_string($xml), 'O XML gerado deve ser válido.');
    }

    public function testUrlVaziaNaoGeraEntrada(): void
    {
        $xml = sitemap_xml_montar([['loc' => '   '], ['loc' => 'https://site.test/ok/']]);

        self::assertSame(1, substr_count($xml, '<url>'));
    }

    public function testSitemapSemUrlsContinuaValido(): void
    {
        $xml = sitemap_xml_montar([]);

        self::assertNotFalse(simplexml_load_string($xml));
        self::assertStringNotContainsString('<url>', $xml);
    }

    public function testDataW3c(): void
    {
        self::assertSame(date('c', strtotime('2026-08-10 12:00:00')), sitemap_data_w3c('2026-08-10 12:00:00'));
        self::assertNull(sitemap_data_w3c(null));
        self::assertNull(sitemap_data_w3c(''));
        self::assertNull(sitemap_data_w3c('0000-00-00 00:00:00'));
        self::assertNull(sitemap_data_w3c('data inválida'));
    }

    // ===== Upsert e remoção incrementais

    public function testUpsertAcrescentaUrlNova(): void
    {
        $xml = sitemap_xml_montar([['loc' => 'https://site.test/a/']]);
        $novo = sitemap_xml_upsert($xml, 'https://site.test/b/', '2026-08-13 09:00:00');

        self::assertStringContainsString('<loc>https://site.test/a/</loc>', $novo);
        self::assertStringContainsString('<loc>https://site.test/b/</loc>', $novo);
        self::assertSame(2, substr_count($novo, '<url>'));
        self::assertNotFalse(simplexml_load_string($novo));
    }

    public function testUpsertNaoDuplicaUrlExistente(): void
    {
        $xml = sitemap_xml_montar([['loc' => 'https://site.test/a/', 'lastmod' => '2026-01-01 00:00:00']]);
        $novo = sitemap_xml_upsert($xml, 'https://site.test/a/', '2026-08-13 09:00:00');

        self::assertSame(1, substr_count($novo, '<url>'));
        self::assertStringContainsString(date('c', strtotime('2026-08-13 09:00:00')), $novo);
        self::assertStringNotContainsString(date('c', strtotime('2026-01-01 00:00:00')), $novo);
    }

    public function testUpsertPreservaEntradasQueNaoMudaram(): void
    {
        $xml = sitemap_xml_montar([
            ['loc' => 'https://site.test/a/'],
            ['loc' => 'https://site.test/b/'],
            ['loc' => 'https://site.test/c/'],
        ]);

        $novo = sitemap_xml_upsert($xml, 'https://site.test/b/', '2026-08-13 09:00:00');

        self::assertStringContainsString('<loc>https://site.test/a/</loc>', $novo);
        self::assertStringContainsString('<loc>https://site.test/c/</loc>', $novo);
        self::assertSame(3, substr_count($novo, '<url>'));
    }

    public function testUpsertSobreArquivoInvalidoGeraSitemapNovo(): void
    {
        $novo = sitemap_xml_upsert('lixo que não é xml', 'https://site.test/a/');

        self::assertStringContainsString('<urlset', $novo);
        self::assertStringContainsString('<loc>https://site.test/a/</loc>', $novo);
        self::assertNotFalse(simplexml_load_string($novo));
    }

    public function testRemocaoTiraApenasAUrlAlvo(): void
    {
        $xml = sitemap_xml_montar([
            ['loc' => 'https://site.test/a/'],
            ['loc' => 'https://site.test/b/'],
        ]);

        $novo = sitemap_xml_remover($xml, 'https://site.test/a/');

        self::assertStringNotContainsString('https://site.test/a/', $novo);
        self::assertStringContainsString('https://site.test/b/', $novo);
        self::assertSame(1, substr_count($novo, '<url>'));
        self::assertNotFalse(simplexml_load_string($novo));
    }

    public function testRemocaoDeUrlInexistenteNaoAlteraNada(): void
    {
        $xml = sitemap_xml_montar([['loc' => 'https://site.test/a/']]);

        self::assertSame($xml, sitemap_xml_remover($xml, 'https://site.test/z/'));
    }

    // ===== req-112: troca de slug

    public function testTrocaDeSlugTiraAUrlAntigaEDeixaSoANova(): void
    {
        $xml = sitemap_xml_montar([
            ['loc' => 'https://site.test/pagina-antiga/'],
            ['loc' => 'https://site.test/outra/'],
        ]);

        // Emula o que `sitemap_sincronizar_pagina()` faz: remove a antiga, depois faz upsert da nova.
        $xml = sitemap_xml_remover($xml, 'https://site.test/pagina-antiga/');
        $xml = sitemap_xml_upsert($xml, 'https://site.test/pagina-nova/', '2026-08-14 10:00:00');

        self::assertStringNotContainsString('pagina-antiga', $xml);
        self::assertStringContainsString('<loc>https://site.test/pagina-nova/</loc>', $xml);
        self::assertStringContainsString('<loc>https://site.test/outra/</loc>', $xml);
        self::assertSame(2, substr_count($xml, '<url>'));
        self::assertNotFalse(simplexml_load_string($xml));
    }

    public function testArquivoVaiParaAssets(): void
    {
        // req-112: na raiz dependia da regra `!-f` do .htaccess; em assets/ quem serve é o
        // controlador de estáticos do core.
        self::assertStringContainsString(
            'assets' . DIRECTORY_SEPARATOR . 'sitemap.xml',
            sitemap_caminho_arquivo()
        );
    }

    public function testUrlComQuerystringEscapadaEhReconhecida(): void
    {
        $loc = 'https://site.test/busca/?q=a&b=1';
        $xml = sitemap_xml_montar([['loc' => $loc]]);

        self::assertStringContainsString('&amp;', $xml);
        self::assertSame(0, substr_count(sitemap_xml_remover($xml, $loc), '<url>'));
    }

    // ===== F7 — telas de desfecho de fluxo (review de 2026-08-15)
    //
    // A heurística original cobria `…-confirmation` e `…/success`, mas as páginas do projeto se
    // chamam `contacts-success` — com HÍFEN. Medido no sitemap gerado: `contacts-success/`,
    // `en/contacts-success/`, `subscription-checkout/error/` e `subscription-checkout/payment/`
    // estavam indexadas. São exatamente as telas "destino de um POST" que a função quer excluir.

    public function testSucessoComHifenNaoEhIndexavel(): void
    {
        self::assertTrue(sitemap_caminho_nao_indexavel('contacts-success/'));
    }

    public function testSucessoComUnderscoreNaoEhIndexavel(): void
    {
        self::assertTrue(sitemap_caminho_nao_indexavel('contacts_success/'));
    }

    public function testTelaDeErroDeFluxoNaoEhIndexavel(): void
    {
        self::assertTrue(sitemap_caminho_nao_indexavel('subscription-checkout/error/'));
    }

    public function testEtapaIntermediariaDePagamentoNaoEhIndexavel(): void
    {
        self::assertTrue(sitemap_caminho_nao_indexavel('subscription-checkout/payment/'));
    }

    public function testPaginaDePagamentoNaRaizContinuaIndexavel(): void
    {
        // `payment` sozinho pode ser conteúdo legítimo ("formas de pagamento"): só é barrado como
        // etapa final de um caminho composto.
        self::assertFalse(sitemap_caminho_nao_indexavel('payment/'));
    }

    public function testPaginaComSuccessNoMeioDoNomeContinuaIndexavel(): void
    {
        // A regra é de SUFIXO — `cases-of-success-2026` é conteúdo.
        self::assertFalse(sitemap_caminho_nao_indexavel('success-stories/'));
    }

    // ===== F8 — remoção do sitemap.xml legado da raiz

    public function testReconheceSitemapGeradoPeloCore(): void
    {
        self::assertTrue(sitemap_conteudo_proprio(sitemap_xml_montar([['loc' => 'https://site.test/']])));
    }

    public function testNaoReconheceArquivoDeTerceiroComoProprio(): void
    {
        // Trava da remoção: um `sitemap.xml` posto à mão pelo operador precisa sobreviver.
        self::assertFalse(sitemap_conteudo_proprio('<?xml version="1.0"?><outro></outro>'));
        self::assertFalse(sitemap_conteudo_proprio(''));
        self::assertFalse(sitemap_conteudo_proprio('texto solto'));
    }

    public function testIndiceDeSitemapsNaoEhTratadoComoProprio(): void
    {
        $indice = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<sitemap><loc>https://site.test/sitemap-1.xml</loc></sitemap></sitemapindex>';

        self::assertFalse(sitemap_conteudo_proprio($indice));
    }

    // ===== F9 — robots.txt

    public function testRobotsDeclaraOSitemapEBarraRotasUtilitarias(): void
    {
        $txt = sitemap_robots_montar(['sitemap' => 'https://site.test/sitemap.xml']);

        self::assertStringContainsString('User-agent: *', $txt);
        self::assertStringContainsString('Sitemap: https://site.test/sitemap.xml', $txt);
        // As mesmas rotas que `sitemap_caminho_nao_indexavel()` exclui do XML.
        self::assertStringContainsString('Disallow: /oauth-callback', $txt);
        self::assertStringContainsString('Disallow: /_gestor-cookie-verify', $txt);
        self::assertStringContainsString('Disallow: /dashboard-site-toolbar', $txt);
    }

    public function testRobotsOmiteALinhaDeSitemapQuandoNaoHaUrl(): void
    {
        self::assertStringNotContainsString('Sitemap:', sitemap_robots_montar([]));
    }

    public function testRobotsAceitaPrefixosExtrasNormalizandoABarra(): void
    {
        $txt = sitemap_robots_montar(['disallow' => ['relatorios', '/interno']]);

        self::assertStringContainsString('Disallow: /relatorios', $txt);
        self::assertStringContainsString('Disallow: /interno', $txt);
    }

    public function testRobotsNaoDuplicaPrefixoJaPresente(): void
    {
        $txt = sitemap_robots_montar(['disallow' => ['/oauth-callback']]);

        self::assertSame(1, substr_count($txt, 'Disallow: /oauth-callback'));
    }

    public function testRobotsVaiParaOMesmoDiretorioDoSitemap(): void
    {
        self::assertSame(
            dirname(sitemap_caminho_arquivo()) . DIRECTORY_SEPARATOR . 'robots.txt',
            sitemap_robots_caminho_arquivo()
        );
    }

    public function testFluxoDeCompraNaoEntraNoSitemap(): void
    {
        // req-191: medido no sitemap do e-commerce do conn2flow-site.
        foreach (['cart', 'en/cart', 'checkout', 'en/checkout', 'checkout/cancelled', 'checkout/download',
            'subscription-checkout', 'en/subscription-checkout', 'pedido/canceled'] as $caminho) {
            self::assertTrue(sitemap_caminho_nao_indexavel($caminho), $caminho);
        }
        // Conteúdo continua entrando: a vitrine, o produto e um "download" na raiz.
        foreach (['store', 'store/e-book', 'download', 'carteira', 'checkout-rapido-guia'] as $caminho) {
            self::assertFalse(sitemap_caminho_nao_indexavel($caminho), $caminho);
        }
    }

    public function testEtapaDentroDoFluxoEPaginaDeTokenNaoEntramNoSitemap(): void
    {
        // REQ-303: medido no sitemap do Lab do conn2flow-site em 2026-11-23 — as quatro respondiam 302
        // para qualquer visitante (sem carrinho / sem o token do e-mail).
        foreach (['checkout/buyer', 'en/checkout/buyer/', 'subscription-checkout/dados', 'cart/resumo',
            'redefine-password', 'en/redefine-password/', 'reset-password', 'redefinir-senha'] as $caminho) {
            self::assertTrue(sitemap_caminho_nao_indexavel($caminho), $caminho);
        }
        // Continuam entrando: o pedido de nova senha e as telas de entrada (200 para buscadores).
        foreach (['forgot-password', 'signin', 'en/signup', 'checkout-rapido-guia/passo-1', 'store/checkout-rapido-guia'] as $caminho) {
            self::assertFalse(sitemap_caminho_nao_indexavel($caminho), $caminho);
        }
    }
}

<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/controles.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/admin-topbar.php';

/**
 * REQ-352 (BATCH-362): ajudantes de navegação e avisos da UI 3.0 (trilha, subnav, passos, filtros, alerta,
 * drawer) e a montagem pura dos itens da paleta Ctrl+K da topbar.
 */
final class ControlesNavegacaoReq352Test extends TestCase
{
    private function dom(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="raiz">' . $html . '</div>');
        libxml_clear_errors();
        return new DOMXPath($doc);
    }

    public function testTrilhaEscapaMarcaAtualERejeitaUrlPerigosa(): void
    {
        $html = controles_trilha([
            ['rotulo' => 'Painel', 'url' => '/dashboard/'],
            ['rotulo' => 'Mau', 'url' => 'javascript:alert(1)'],
            ['rotulo' => 'Protocolo relativo', 'url' => '//malicioso.example/'],
            ['rotulo' => ''],
            ['rotulo' => '<script>x</script>"Registro"'],
        ], ['rotulo' => 'Trilha']);
        $x = $this->dom($html);
        self::assertSame('Trilha', $x->query('//nav[contains(@class,"c2fc-trilha")]')->item(0)->getAttribute('aria-label'));
        $itens = $x->query('//ol[@class="c2fc-trilha-lista"]/li[@class="c2fc-trilha-item"]');
        self::assertSame(4, $itens->length, 'item sem rótulo fica de fora');
        $links = $x->query('//a');
        self::assertSame(1, $links->length);
        self::assertSame('/dashboard/', $links->item(0)->getAttribute('href'));
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('malicioso', $html);
        self::assertSame(0, $x->query('//script')->length);
        $atual = $x->query('//li[@aria-current="page"]');
        self::assertSame(1, $atual->length);
        self::assertSame('<script>x</script>"Registro"', $atual->item(0)->textContent);
        self::assertSame('', controles_trilha([]));
    }

    public function testUrlSeguraSoAceitaRelativoEHttp(): void
    {
        foreach (['/a/', 'a/b', '?status=1', '#x', 'https://exemplo.com/', 'http://exemplo.com'] as $boa) {
            self::assertSame($boa, controles_url_segura($boa), $boa);
        }
        foreach (['javascript:alert(1)', ' JavaScript:x', 'data:text/html,x', 'vbscript:x', '//outro', '/\\outro', '\\outro', "/a\n/b", ''] as $ma) {
            self::assertSame('', controles_url_segura($ma), $ma);
        }
    }

    public function testSubnavMarcaAtualEscapaEIgnoraItemSemUrlSegura(): void
    {
        $html = controles_subnav([
            ['id' => 'ia', 'rotulo' => 'IA', 'url' => '/admin-ia/', 'icone' => 'bot'],
            ['id' => 'modos', 'rotulo' => 'Modos <b>', 'url' => '/admin-modos-ia/', 'icone' => 'x" onload="y'],
            ['id' => 'mau', 'rotulo' => 'Mau', 'url' => 'javascript:x'],
        ], ['atual' => 'modos', 'rotulo' => 'IA']);
        $x = $this->dom($html);
        self::assertSame(1, $x->query('//nav[@data-c2f-subnav and @aria-label="IA"]')->length);
        self::assertSame(2, $x->query('//a[@class="c2fc-subnav-item"]')->length);
        self::assertSame('Modos <b>', $x->query('//a[@aria-current="page"]')->item(0)->textContent);
        self::assertSame(1, $x->query('//i[@data-lucide="bot"]')->length);
        self::assertStringNotContainsString('onload', $html);
    }

    public function testPassosConcluidoAtualPendente(): void
    {
        $html = controles_passos([
            ['id' => 'dados', 'rotulo' => 'Dados', 'url' => '/passo/1/'],
            ['id' => 'revisao', 'rotulo' => 'Revisão', 'url' => '/passo/2/'],
            ['id' => 'fim', 'rotulo' => 'Fim'],
        ], 'revisao', ['rotulo' => 'Etapas']);
        $x = $this->dom($html);
        $estados = [];
        foreach ($x->query('//ol[@aria-label="Etapas"]/li') as $li) {
            $estados[] = $li->getAttribute('data-estado');
        }
        self::assertSame(['concluido', 'atual', 'pendente'], $estados);
        self::assertSame('step', $x->query('//li[@data-estado="atual"]')->item(0)->getAttribute('aria-current'));
        self::assertSame(1, $x->query('//li[@data-estado="concluido"]/a[@href="/passo/1/"]')->length);
        self::assertSame(0, $x->query('//li[@data-estado="atual"]/a')->length, 'o atual não é link');
    }

    public function testFiltrosComoBotoesOuLinks(): void
    {
        $botoes = $this->dom(controles_filtros([
            ['valor' => 'todos', 'rotulo' => 'Todos', 'contador' => 9],
            ['valor' => 'ativos', 'rotulo' => 'Ativos'],
        ], ['ativo' => 'todos', 'multiplo' => true]));
        self::assertSame('multiplo', $botoes->query('//div[@data-c2f-filtros]')->item(0)->getAttribute('data-c2f-filtros'));
        self::assertSame('true', $botoes->query('//button[@data-c2f-filtro="todos"]')->item(0)->getAttribute('aria-pressed'));
        self::assertSame('false', $botoes->query('//button[@data-c2f-filtro="ativos"]')->item(0)->getAttribute('aria-pressed'));
        self::assertSame('9', $botoes->query('//span[@class="c2fc-filtro-contador"]')->item(0)->textContent);

        $links = $this->dom(controles_filtros([
            ['valor' => 'todos', 'rotulo' => 'Todos', 'url' => '?status=todos'],
            ['valor' => 'ativos', 'rotulo' => 'Ativos', 'url' => '?status=ativos'],
        ], ['ativo' => 'ativos']));
        self::assertSame(0, $links->query('//*[@data-c2f-filtros]')->length, 'filtro do servidor não liga o JS');
        self::assertSame('?status=ativos', $links->query('//a[@aria-current="page"]')->item(0)->getAttribute('href'));
    }

    public function testAlertaTipoPapelEFechar(): void
    {
        $erro = $this->dom(controles_alerta(['tipo' => 'erro', 'titulo' => 'Falhou', 'mensagem' => '<img src=x>', 'dispensavel' => true]));
        $raiz = $erro->query('//div[contains(@class,"c2fc-alerta-erro")]')->item(0);
        self::assertSame('alert', $raiz->getAttribute('role'));
        self::assertSame(0, $erro->query('//img')->length);
        self::assertSame('<img src=x>', $erro->query('//p[@class="c2fc-alerta-corpo"]')->item(0)->textContent);
        $fechar = $erro->query('//button[@data-c2f-alerta-fechar]')->item(0);
        self::assertSame('button', $fechar->getAttribute('type'));
        self::assertNotSame('', $fechar->getAttribute('aria-label'));

        $info = $this->dom(controles_alerta(['tipo' => 'desconhecido', 'mensagem' => 'Oi']));
        self::assertSame('status', $info->query('//div[contains(@class,"c2fc-alerta-info")]')->item(0)->getAttribute('role'));
        self::assertSame(0, $info->query('//button')->length);
    }

    public function testDrawerLadoLarguraETitulo(): void
    {
        $x = $this->dom(controles_drawer(['id' => 'filtros"x', 'titulo' => 'Filtros <i>', 'lado' => 'left', 'largura' => '32rem', 'corpo' => '<p>c</p>']));
        $d = $x->query('//dialog')->item(0);
        self::assertSame('filtrosx', $d->getAttribute('id'));
        self::assertSame('left', $d->getAttribute('data-c2f-drawer'));
        self::assertSame('32rem', $d->getAttribute('data-c2f-drawer-largura'));
        self::assertSame('filtrosx-titulo', $d->getAttribute('aria-labelledby'));
        self::assertSame('Filtros <i>', $x->query('//h2')->item(0)->textContent);
        self::assertSame(1, $x->query('//button[@data-c2f-drawer-fechar]')->length);
        self::assertSame(0, $x->query('//footer')->length);

        $mau = $this->dom(controles_drawer(['id' => 'd', 'lado' => 'cima', 'largura' => 'calc(1px);color:red']));
        self::assertSame('right', $mau->query('//dialog')->item(0)->getAttribute('data-c2f-drawer'));
        self::assertFalse($mau->query('//dialog')->item(0)->hasAttribute('data-c2f-drawer-largura'));
        self::assertSame('', controles_drawer(['titulo' => 'sem id']));
    }

    public function testPaletaMontaSoItensAutorizadosEDescartaInseguros(): void
    {
        $catalogo = [
            10 => ['id' => 10, 'nome' => 'Páginas', 'caminho' => 'admin-paginas/', 'icone' => 'file-text', 'tipo' => 'modulo'],
            11 => ['id' => 11, 'nome' => 'Adicionar página', 'caminho' => 'admin-paginas/adicionar/', 'icone' => 'plus', 'tipo' => 'acao'],
            12 => ['id' => 12, 'nome' => 'Fora', 'caminho' => '//malicioso.example/', 'icone' => 'x'],
            13 => ['id' => 13, 'nome' => 'Script', 'caminho' => 'javascript:alert(1)'],
            14 => ['id' => 14, 'nome' => '   ', 'caminho' => 'vazio/'],
            15 => ['id' => 15, 'nome' => 'Sobe', 'caminho' => '../config/'],
        ];
        $distribuidos = [
            ['id' => 'loja', 'nome' => 'Loja', 'caminho' => 'distribuido/loja/', 'icone' => 'store', 'grupo' => 'Vendas', 'origin' => 'distributed'],
            ['id' => 'sem-origem', 'nome' => 'Local', 'caminho' => 'local/'],
            ['id' => 'dup', 'nome' => 'Páginas de novo', 'caminho' => 'admin-paginas/', 'origin' => 'distributed'],
        ];
        $acoes = [['id' => 'perfil', 'nome' => 'Meu perfil', 'caminho' => 'perfil-usuario/', 'icone' => 'user-round" x="']];
        $itens = admin_topbar_paleta_montar($catalogo, $distribuidos, $acoes, 'https://site.example/');

        self::assertSame(['p:10', 'p:11', 'd:loja', 'c:perfil'], array_column($itens, 'id'));
        self::assertSame(['modulo', 'acao', 'distribuido', 'conta'], array_column($itens, 'tipo'));
        self::assertSame('https://site.example/admin-paginas/', $itens[0]['url']);
        self::assertSame('Vendas', $itens[2]['grupo']);
        self::assertSame('circle', $itens[3]['icone'], 'ícone fora do padrão cai no padrão');
        foreach ($itens as $item) {
            self::assertStringStartsWith('https://site.example/', $item['url']);
        }
        self::assertSame([], admin_topbar_paleta_montar([], [], [], '/'));
    }
}

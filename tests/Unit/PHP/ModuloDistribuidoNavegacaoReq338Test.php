<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

/** REQ-338: endereço do site pai para cada tela do painel distribuído e iframe sem `title`. */
final class ModuloDistribuidoNavegacaoReq338Test extends TestCase
{
    private array $antes = [];
    private string $raiz = '';

    protected function setUp(): void
    {
        global $_CONFIG, $_GESTOR;
        $this->antes = [$_CONFIG['modulo-distribuido'] ?? null, $_GESTOR, $_SERVER['REQUEST_METHOD'] ?? null];
        $this->raiz = sys_get_temp_dir() . '/c2f-req338-' . bin2hex(random_bytes(5)) . '/';
        mkdir($this->raiz . 'project', 0777, true);
        $this->grava('project/distributed-modules.json', ['modules' => ['subscriptions-plans', 'coupons'], 'tables' => []]);
        $this->grava('modulos/subscriptions-plans/subscriptions-plans.json', ['scope' => 'distributed-execution']);
        $this->grava('modulos/coupons/coupons.json', ['versao' => '1.0.0']);
        $_GESTOR['ROOT_PATH'] = $this->raiz;
        $_GESTOR['modulos-path'] = $this->raiz . 'modulos/';
        $_GESTOR['url-raiz'] = '/en/';
        $_GESTOR['url-full'] = '//cliente.example/en/';
        $_GESTOR['linguagem-codigo'] = 'en';
        $_CONFIG['modulo-distribuido'] = ['app-id' => 'req338-app', 'secret' => 'segredo-338', 'url' => 'https://cliente.example/',
            'central-url' => 'https://central.example/', 'confirmacao-origem' => false];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];
    }

    protected function tearDown(): void
    {
        global $_CONFIG, $_GESTOR;
        [$_CONFIG['modulo-distribuido'], $_GESTOR, $metodo] = $this->antes;
        if ($metodo === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $metodo;
        $_GET = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->raiz, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->raiz);
    }

    private function grava(string $arquivo, array $dados): void
    {
        if (!is_dir(dirname($this->raiz . $arquivo))) mkdir(dirname($this->raiz . $arquivo), 0777, true);
        file_put_contents($this->raiz . $arquivo, json_encode($dados));
    }

    private function moldura(string $caminho, array $get = []): ?string
    {
        global $_GESTOR;
        unset($_GESTOR['distributed-shell']);
        $_GET = $get;
        // O roteador já retirou o prefixo do idioma do caminho e o acrescentou a `url-raiz`.
        $_GESTOR['caminho'] = explode('/', $caminho);
        return modulo_distribuido_proxy_rota() ? $_GESTOR['distributed-shell']['src'] : null;
    }

    public function testParentAddressOfEveryScreenOpensTheFrameAtThatScreen(): void
    {
        self::assertSame('/en/_distributed/frame/subscriptions-plans/?_gestor_md=1', $this->moldura('distribuido/subscriptions-plans'));
        self::assertSame('/en/_distributed/frame/subscriptions-plans/adicionar/?_gestor_md=1',
            $this->moldura('distribuido/subscriptions-plans/adicionar'));
        self::assertSame('/en/_distributed/frame/subscriptions-plans/editar/?id=snapphoton-academico&pagina=2&_gestor_md=1',
            $this->moldura('distribuido/subscriptions-plans/editar', ['id' => 'snapphoton-academico', 'pagina' => '2',
                '_gestor-caminho' => 'x', 'ajax' => 'sim', 'lista' => ['a']]));
        self::assertSame('/en/_distributed/frame/subscriptions-plans/editar/?id=1&_gestor_md=1',
            $this->moldura('subscriptions-plans/editar', ['id' => '1']), 'rota direta do módulo continua igual');
        self::assertSame('/en/_distributed/frame/coupons/editar/?id=3&_gestor_md=1', $this->moldura('distribuido/coupons/editar', ['id' => '3']));
        self::assertNull($this->moldura('coupons/editar'), 'o módulo local com o mesmo nome mantém o próprio endereço');
        self::assertNull($this->moldura('distribuido/desconhecido/editar'));
        // REQ-358: o endereço antigo `distribuido/<slug>/` segue como alias do endereço limpo.
        self::assertSame($this->moldura('subscriptions-plans/editar', ['id' => '9']),
            $this->moldura('distribuido/subscriptions-plans/editar', ['id' => '9']));
    }

    public function testFrameScriptAnnouncesTheShellBaseInTheCurrentLanguage(): void
    {
        global $_GESTOR;
        // REQ-358: sem módulo local de mesmo nome, o endereço do pai é o limpo `[lang/]<slug>/`.
        self::assertSame('defer data-distributed-picker="/en/admin-arquivos/" data-distributed-shell="/en/"'
            . ' data-distributed-slug="subscriptions-plans"', modulo_distribuido_moldura_atributos('subscriptions-plans'));
        // Colisão (módulo local `coupons`): mantém `[lang/]distribuido/<slug>/`.
        self::assertSame('defer data-distributed-picker="/en/admin-arquivos/" data-distributed-shell="/en/distribuido/"'
            . ' data-distributed-slug="coupons"', modulo_distribuido_moldura_atributos('coupons'));
        $_GESTOR['url-raiz'] = '/';
        self::assertSame('defer data-distributed-picker="/admin-arquivos/" data-distributed-shell="/" data-distributed-slug="a&quot;b"',
            modulo_distribuido_moldura_atributos('a"b'));
    }

    public function testFrameUsesAriaLabelInsteadOfTheFloatingTitle(): void
    {
        foreach (['pt-br', 'en'] as $lang) {
            $html = file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$lang/components/modulo-distribuido-app/modulo-distribuido-app.html");
            $html = modulo_distribuido_render_componente($html, 'iframe', '/_distributed/frame/x/', ['c2f-md-iframe-title' => 'Assinaturas e Planos']);
            self::assertMatchesRegularExpression('/<iframe class="c2f-md-iframe"[^>]*\saria-label="Assinaturas e Planos"/', $html);
            self::assertDoesNotMatchRegularExpression('/<iframe class="c2f-md-iframe"[^>]*\stitle=/', $html);
        }
        $js = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/assets/global/distributed-frame.js');
        self::assertStringNotContainsString('frame.title', $js);
    }
}

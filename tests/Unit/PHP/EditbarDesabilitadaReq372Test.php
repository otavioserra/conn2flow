<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-372: a Editbar some quando a página ou o módulo pede (`site-toolbar-desabilitada`); nos demais casos
 * continua como antes. O filtro `dashboard` / `site-toolbar.permissao-pagina` NÃO retira a barra na carga
 * inicial: quem não pode editar a página perde só o menu "Página" e mantém Módulos e Perfil (REQ-089).
 * Executa as funções reais do gestor.php num namespace próprio, com dublês só para sessão, banco e assets.
 */
final class EditbarDesabilitadaReq372Test extends TestCase
{
    private const FUNCOES = ['gestor_pagina_layout', 'gestor_dashboard_toolbar_ativo', 'gestor_dashboard_toolbar'];

    /** @var array<string,mixed> */
    private array $gestorOriginal;
    /** @var array<string,mixed> */
    private array $requestOriginal;

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';

        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php'));
        $codigo = 'namespace Req372Editbar;' . "\n";
        foreach (self::FUNCOES as $funcao) {
            self::assertSame(1, preg_match('/^function ' . $funcao . '\(.*?^}$/ms', $fonte, $m), $funcao);
            $codigo .= $m[0] . "\n";
        }
        $codigo .= <<<'PHP'
function gestor_usuario_perfil(){ return $GLOBALS['req372']['logado']; }
function gestor_permissao_token(){ return $GLOBALS['req372']['logado']; }
function gestor_permissao_modulo($x = true){ return $GLOBALS['req372']['logado']; }
function demo_ativo(){ return false; }
function gestor_acesso($operacao, $modulo){ return $GLOBALS['req372']['editor'] && $operacao === 'editar' && $modulo === 'admin-paginas'; }
function banco_escape_field($v){ return addslashes((string)$v); }
function banco_select($p){ return $GLOBALS['req372']['registro']; }
function gestor_incluir_biblioteca($b){}
function gestor_modulos_dados($m){ return []; }
function gestor_modulo_asset_version($m){ return 'v'; }
function gestor_pagina_javascript_incluir($p){ $GLOBALS['req372']['js'][] = $p; }
PHP;
        eval($codigo);
    }

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->gestorOriginal = $_GESTOR;
        $this->requestOriginal = $_REQUEST;
        $_REQUEST = [];
        $GLOBALS['req372'] = [
            'logado' => true, 'editor' => true, 'js' => [],
            'registro' => ['id' => 'pagamento', 'nome' => 'Pagamento', 'id_usuarios' => '7', 'publisher_id' => null],
        ];
        unset($_GESTOR['dashboard-toolbar-ativo'], $_GESTOR['site-toolbar-desabilitada'], $_GESTOR['distributed-context'],
            $_GESTOR['distributed-frame'], $_GESTOR['paginaIframe'], $_GESTOR['modulo#dashboard']);
        $_GESTOR = array_merge($_GESTOR, [
            'usuario-id' => 5, 'usuario-preferencias-cache' => [5 => []], 'versao' => '1',
            'variavel-global' => ['open' => '@[[', 'close' => ']]@'],
            'layout#id' => 'layout-publico', 'pagina#id' => 'pagamento', 'pagina#titulo' => 'Pagamento',
            'pagina' => '<main>conteudo</main>',
        ]);
        $this->registrarFiltro(null);
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->gestorOriginal;
        $_REQUEST = $this->requestOriginal;
        (new ReflectionProperty(HookManager::class, 'instance'))->setValue(null, null);
        unset($GLOBALS['req372']);
    }

    /** HookManager real, com o registro que viria da tabela `hooks` já em memória. */
    private function registrarFiltro(?callable $callback): void
    {
        $instancia = new ReflectionProperty(HookManager::class, 'instance');
        $instancia->setValue(null, null);
        $hooks = HookManager::getInstance();
        $evento = 'site-toolbar.permissao-pagina';
        (new ReflectionProperty(HookManager::class, 'loaded'))->setValue($hooks, ['dashboard' => [$evento => true], '*' => [$evento => true]]);
        if ($callback !== null) {
            (new ReflectionProperty(HookManager::class, 'filters'))->setValue($hooks, ['dashboard' => [$evento => [['callback' => $callback, 'prioridade' => 10]]]]);
        }
    }

    /** Os dois momentos que usam o gate, na ordem do roteador. */
    private function montarPagina(): string
    {
        global $_GESTOR;
        \Req372Editbar\gestor_pagina_layout(['layout' => '<html><head><!-- pagina#titulo --></head><body>@[[pagina#corpo]]@</body></html>']);
        \Req372Editbar\gestor_dashboard_toolbar(['caminho' => 'subscription-checkout/payment/']);
        return $_GESTOR['pagina'];
    }

    private function afirmarComBarra(string $html): void
    {
        self::assertStringContainsString('id="c2f-site-toolbar"', $html);
        self::assertStringContainsString('id="c2f-page-content"', $html);
        self::assertStringContainsString('id="c2f-layout-root"', $html);
        self::assertStringContainsString('c2f-toolbar-ativa', $html);
        self::assertSame('toolbar', $GLOBALS['req372']['js'][0]['tipo']);
    }

    private function afirmarSemBarra(string $html): void
    {
        self::assertSame('<html><head><title>Pagamento</title></head><body><main>conteudo</main></body></html>', $html);
        self::assertSame([], $GLOBALS['req372']['js']);
    }

    public function testSemFlagABarraContinua(): void
    {
        self::assertTrue(\Req372Editbar\gestor_dashboard_toolbar_ativo());
        $this->afirmarComBarra($this->montarPagina());
    }

    public function testFlagDoModuloRetiraBarraEWrappers(): void
    {
        $GLOBALS['_GESTOR']['site-toolbar-desabilitada'] = true;
        $this->afirmarSemBarra($this->montarPagina());
    }

    public function testFlagDefinidaDepoisDoPrimeiroCalculoVenceOCache(): void
    {
        self::assertTrue(\Req372Editbar\gestor_dashboard_toolbar_ativo());
        self::assertTrue($GLOBALS['_GESTOR']['dashboard-toolbar-ativo']);
        $GLOBALS['_GESTOR']['site-toolbar-desabilitada'] = true;
        self::assertFalse(\Req372Editbar\gestor_dashboard_toolbar_ativo());
        $this->afirmarSemBarra($this->montarPagina());
    }

    public function testSomenteTrueLiteralDesliga(): void
    {
        foreach ([false, null, 0, 1, '1', 'true'] as $valor) {
            unset($GLOBALS['_GESTOR']['dashboard-toolbar-ativo']);
            $GLOBALS['_GESTOR']['site-toolbar-desabilitada'] = $valor;
            self::assertTrue(\Req372Editbar\gestor_dashboard_toolbar_ativo(), var_export($valor, true));
        }
    }

    public function testInpageNaUrlOuLayoutDeIframeNaoDesligam(): void
    {
        $_REQUEST['inpage'] = '1';
        $GLOBALS['_GESTOR']['layout#id'] = 'layout-iframe-tailwindcss';
        $this->afirmarComBarra($this->montarPagina());
    }

    public function testFiltroNegandoNaoRetiraABarraNaCargaInicial(): void
    {
        $this->registrarFiltro(static fn($permitido, $pagina) => false);
        // O handler está mesmo registrado e nega a página.
        self::assertFalse(hook_apply_filters('dashboard', 'site-toolbar.permissao-pagina', true, $GLOBALS['req372']['registro']));
        $this->afirmarComBarra($this->montarPagina());
    }

    public function testVisitanteENaoEditorSeguemSemBarra(): void
    {
        $GLOBALS['req372']['logado'] = false;
        self::assertFalse(\Req372Editbar\gestor_dashboard_toolbar_ativo());
        unset($GLOBALS['_GESTOR']['dashboard-toolbar-ativo']);
        $GLOBALS['req372']['logado'] = true;
        $GLOBALS['req372']['editor'] = false;
        self::assertFalse(\Req372Editbar\gestor_dashboard_toolbar_ativo());
    }
}

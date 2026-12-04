<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

/** REQ-315: moldura universal, login e portal no iframe, menu do cliente e colisão de identificadores. */
final class ModuloDistribuidoMolduraReq315Test extends TestCase
{
    private array $antes = [];
    private string $raiz = '';

    protected function setUp(): void
    {
        global $_CONFIG, $_GESTOR;
        $this->antes = [$_CONFIG['modulo-distribuido'] ?? null, $_CONFIG['security'] ?? null, $_GESTOR];
        $this->raiz = sys_get_temp_dir() . '/c2f-req315-' . bin2hex(random_bytes(5)) . '/';
        mkdir($this->raiz . 'project', 0777, true);
        $this->grava('project/distributed-modules.json', ['modules' => ['products', 'orders', 'coupons', 'widgets'], 'tables' => ['products'],
            'menu' => ['products' => ['nome' => ['pt-br' => 'Produtos', 'en' => 'Products'], 'grupo' => 'loja', 'icone' => 'shopping-bag', 'cover' => 'images/p.webp', 'rota' => '/products/'],
                'orders' => ['nome' => ['pt-br' => 'Pedidos'], 'cover' => '../x.webp', 'rota' => '/admin/']]]);
        $this->grava('modulos/products/products.json', ['scope' => 'distributed-execution']);
        $this->grava('modulos/coupons/coupons.json', ['versao' => '1.0.0']);
        $this->grava('modulos/widgets/widgets.json', ['scope' => 'distributed-execution', 'panel' => false]);
        $_GESTOR['ROOT_PATH'] = $this->raiz;
        $_GESTOR['modulos-path'] = $this->raiz . 'modulos/';
        $_GESTOR['url-raiz'] = '/';
        $_GESTOR['linguagem-codigo'] = 'pt-br';
        unset($_GESTOR['distributed-shell']);
        $_CONFIG['modulo-distribuido'] = ['app-id' => 'req315-app', 'secret' => 'segredo-315', 'url' => 'https://cliente.example/',
            'central-url' => 'https://central.example/', 'confirmacao-origem' => false];
        $_GET = [];
    }

    protected function tearDown(): void
    {
        global $_CONFIG, $_GESTOR;
        [$_CONFIG['modulo-distribuido'], $_CONFIG['security'], $_GESTOR] = $this->antes;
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

    private function rota(string $caminho): bool
    {
        global $_GESTOR;
        unset($_GESTOR['distributed-shell']);
        $_GESTOR['caminho'] = explode('/', $caminho);
        return modulo_distribuido_proxy_rota();
    }

    public function testPanelRouteRendersTheLocalFrameWithoutRedirectingTheParent(): void
    {
        global $_GESTOR;
        $_GET = ['id' => '7', '_gestor-caminho' => 'x'];
        self::assertTrue($this->rota('products/editar'));
        self::assertSame(['slug' => 'products', 'src' => '/_distributed/frame/products/editar/?id=7&_gestor_md=1'], $_GESTOR['distributed-shell']);
        self::assertFalse($this->rota('widgets'), 'cópia sem painel é servida pelo próprio site');
        self::assertFalse($this->rota('dashboard'));
        foreach (['pt-br', 'en'] as $lang) {
            $base = CONN2FLOW_GESTOR_ROOT . "/resources/$lang/components/modulo-distribuido-app/modulo-distribuido-app";
            $html = modulo_distribuido_render_componente(file_get_contents($base . '.html'), 'iframe', '/_distributed/frame/products/?a=1&amp;b=2', []);
            self::assertStringContainsString('src="/_distributed/frame/products/?a=1&amp;b=2"', $html);
            self::assertStringContainsString('data-c2f-md-central="https://central.example/"', $html);
            self::assertStringContainsString('allow-storage-access-by-user-activation', $html);
            self::assertStringNotContainsString('c2f-md-portal', $html);
            self::assertStringNotContainsString('allow-top-navigation', $html);
            self::assertStringContainsString('main[data-admin-main]', file_get_contents($base . '.css'));
        }
    }

    public function testTicketResolvesTheFrameInOneRequestAndSupportsOlderCentral(): void
    {
        $base = ['timestamp' => time(), 'nonce' => 'first', 'modulo' => 'products', 'token' => 'lab-token'];
        $ticket = str_repeat('a', 64);
        $calls = [];
        $responses = [];
        $config = ['secret' => 'test', 'endpoint' => 'https://central.example/api', 'slug' => 'products',
            'transporte' => static function ($url, $body) use (&$calls, &$responses) {
                $calls[basename($url)] = json_decode($body, true);
                return json_encode(array_shift($responses));
            }];
        foreach ([['ticket' => $ticket], ['estado' => 'portal', 'ticket' => $ticket], ['estado' => 'login']] as $data) {
            $calls = [];
            $responses = [['status' => 'success', 'data' => $data]];
            self::assertSame($data['estado'] ?? 'iframe', modulo_distribuido_frame_ticket($config, $base, 'products/', '', false)['estado']);
            self::assertSame(['iframe-ticket'], array_keys($calls));
            self::assertTrue($calls['iframe-ticket']['resolver_frame']);
        }
        $calls = [];
        $responses = [
            ['status' => 'error', 'message' => 'distributed-route-denied'],
            ['status' => 'success', 'data' => ['estado' => 'sem-permissao']],
            ['status' => 'success', 'data' => ['ticket' => $ticket]],
        ];
        self::assertSame(['estado' => 'portal', 'ticket' => $ticket], modulo_distribuido_frame_ticket($config, $base, 'products/', '', false));
        self::assertSame(['iframe-ticket', 'permissao', 'portal-ticket'], array_keys($calls));
        self::assertNotSame($base['nonce'], $calls['portal-ticket']['nonce']);

        $calls = [];
        $responses = [['status' => 'error']];
        self::assertSame(['estado' => 'indisponivel'], modulo_distribuido_frame_ticket($config, $base, 'products/', '', false));
        self::assertSame(['iframe-ticket'], array_keys($calls));
    }

    public function testCollisionKeepsTheLocalModuleAndUsesTheNamespace(): void
    {
        global $_GESTOR;
        self::assertTrue(modulo_distribuido_colide('coupons'));
        self::assertFalse(modulo_distribuido_colide('products'));
        self::assertFalse(modulo_distribuido_colide('orders'));
        self::assertFalse($this->rota('coupons'), 'o módulo local mantém o próprio endereço');
        self::assertTrue($this->rota('distribuido/coupons/adicionar'));
        self::assertSame('/_distributed/frame/coupons/adicionar/?_gestor_md=1', $_GESTOR['distributed-shell']['src']);
        self::assertFalse($this->rota('distribuido/desconhecido'));
        $item = modulo_distribuido_menu_item('coupons');
        self::assertSame(['distribuido-coupons', 'distributed', 'distribuido/coupons/'], [$item['id'], $item['origin'], $item['caminho']]);
    }

    public function testMenuItemsComeFromTheCatalogAndTheAccountPlan(): void
    {
        global $_GESTOR, $_CONFIG;
        $itens = modulo_distribuido_modulos_menu(['modulos' => ['products', 'orders', 'widgets', 'outro']], null, 'administradores');
        self::assertSame(['products', 'orders'], array_column($itens, 'id'));
        self::assertSame(['Produtos', 'loja', 'shopping-bag', 'images/p.webp'], [$itens[0]['nome'], $itens[0]['grupo'], $itens[0]['icone'], $itens[0]['cover']]);
        self::assertSame(['Pedidos', '', 'package', '', 'orders/'], [$itens[1]['nome'], $itens[1]['grupo'], $itens[1]['icone'], $itens[1]['cover'], $itens[1]['caminho']]);
        $_GESTOR['linguagem-codigo'] = 'en';
        self::assertSame('Products', modulo_distribuido_menu_item('products')['nome']);
        self::assertSame('Coupons (Conn2Flow)', modulo_distribuido_menu_item('coupons')['nome'], 'catálogo sem menu continua valendo');
        self::assertSame(['orders'], array_column(modulo_distribuido_modulos_menu(['modulos' => ['orders']], null, 'administradores'), 'id'), 'saiu do plano, saiu do menu');
        $central = static fn ($m, $e, $i) => array_merge($i, [['id' => 'w', 'origin' => 'central-widget']]);
        self::assertSame(['orders', 'w'], array_column(modulo_distribuido_modulos_menu(['modulos' => ['orders']], $central, 'administradores'), 'id'));
        $_CONFIG['modulo-distribuido']['app-id'] = '';
        self::assertSame([], modulo_distribuido_modulos_menu(['modulos' => ['products']], null), 'o Central não lista módulos de outro site');
    }

    public function testInjectionFeedsMenuAndDashboardOnlyForManagingProfiles(): void
    {
        $itens = modulo_distribuido_modulos_menu(['modulos' => ['products', 'coupons']], null, 'administradores');
        $listas = static fn () => [
            [['id' => 'coupons', 'nome' => 'Cupons locais'], ['id' => 'products', 'nome' => 'Cópia de execução']],
            [['modulo' => 'coupons']], [['modulo' => 'coupons', 'caminho' => 'coupons/']], [['id' => 'loja', 'nome' => 'Loja']]];
        [$m, $p, $g, $gr] = $listas();
        modulo_distribuido_injetar_menu('consumidores', $m, $p, $g, $gr, $itens);
        modulo_distribuido_injetar_menu(null, $m, $p, $g, $gr, $itens);
        self::assertSame($listas(), [$m, $p, $g, $gr]);
        modulo_distribuido_injetar_menu('administradores', $m, $p, $g, $gr, $itens);
        self::assertSame(['coupons', 'products', 'distribuido-coupons'], array_column($m, 'id'));
        self::assertSame('Cupons locais', $m[0]['nome']);
        self::assertSame(['distributed', 'distributed'], [$m[1]['origin'], $m[2]['origin']]);
        self::assertSame('products/', array_column($g, 'caminho', 'modulo')['products']);
        self::assertSame('coupons/', array_column($g, 'caminho', 'modulo')['coupons']);
        self::assertSame(['coupons', 'products', 'distribuido-coupons'], array_column($p, 'modulo'));
        self::assertSame(['loja', 'modulos-distribuidos'], [$m[1]['modulo_grupo_id'], $m[2]['modulo_grupo_id']]);
        self::assertSame(['loja', 'modulos-distribuidos'], array_column($gr, 'id'));
        $vazio = [null, null, null, null];
        modulo_distribuido_injetar_menu('administradores', $vazio[0], $vazio[1], $vazio[2], $vazio[3], $itens);
        self::assertCount(2, $vazio[0]);
    }

    public function testLocalMenuPermissionsAreIntersectedWithThePlan(): void
    {
        $plano = ['modulos' => ['products', 'orders', 'coupons']];
        $permissoes = ['products', 'coupons', 'widgets'];
        self::assertSame(['products'], array_column(modulo_distribuido_modulos_menu($plano, null, 'operadores', $permissoes), 'id'));
        self::assertSame([], modulo_distribuido_modulos_menu($plano, null, 'consumidores', []));
        $filtro = static function ($namespace, $evento, $itens, $contexto = []) {
            if ($evento === 'menu.filtrar' && $contexto['perfil'] === 'operadores') return [modulo_distribuido_menu_item('orders')];
            return $itens;
        };
        self::assertSame([], modulo_distribuido_modulos_menu($plano, $filtro, 'operadores', $permissoes));
        $itens = modulo_distribuido_modulos_menu($plano, null, 'administradores');
        $modulos = $paginas = $grupos = [];
        $linhas = [['modulo' => 'distribuido-coupons']];
        modulo_distribuido_injetar_menu('operadores', $modulos, $linhas, $paginas, $grupos, $itens);
        self::assertSame(['distribuido-coupons'], array_column($modulos, 'id'));
    }

    public function testDelegatedScopeIsSignedAndCannotExceedTheInstallationPlan(): void
    {
        global $_CONFIG, $_GESTOR;
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        $payload = ['app_id' => 'req315-app', 'modulo' => 'orders', 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16)),
            'delegado' => true, 'operador_local' => ['id' => 7, 'email' => 'operator@example.com', 'perfil' => 'operadores'],
            'operacoes_permitidas' => ['details', 'listar', 'details']];
        $corpo = json_encode($payload);
        $secret = 'test-secret';
        $assinatura = modulo_distribuido_assinar($corpo, $secret);
        self::assertFalse(modulo_distribuido_validar_envelope(str_replace('details', 'refund', $corpo), $assinatura, $secret, 'orders', $pdo));
        $dados = modulo_distribuido_validar_envelope($corpo, $assinatura, $secret, 'orders', $pdo);
        $escopo = modulo_distribuido_escopo_delegado($dados);
        self::assertSame(['details', 'listar'], $escopo['operacoes_permitidas']);
        $instalacao = ['modules' => ['orders', 'products']];
        $_CONFIG['modulo-distribuido']['account-provider'] = static fn () => ['estado' => 'ativo', 'modulos' => ['orders']];
        self::assertNull(modulo_distribuido_conta_delegada(['modulo' => 'products'] + $dados, $instalacao));
        self::assertNotNull(modulo_distribuido_conta_delegada($dados, $instalacao));
        $ticket = modulo_distribuido_registro_emitir('iframe', $escopo + $dados, $secret, 60, $pdo);
        $_GESTOR['distributed-context'] = modulo_distribuido_registro_consumir($ticket, 'iframe', $secret, $pdo);
        self::assertFalse(modulo_distribuido_registro_consumir($ticket, 'iframe', $secret, $pdo));
        self::assertTrue(modulo_distribuido_acesso_delegado('orders', 'details'));
        self::assertFalse(modulo_distribuido_acesso_delegado('orders', 'refund'));
        self::assertFalse(modulo_distribuido_acesso_delegado('products'));
        $pagina = ['modulo' => 'orders', 'opcao' => 'details'];
        self::assertSame('details', modulo_distribuido_operacao_requisicao($pagina, [], 'GET', false));
        self::assertSame('listar', modulo_distribuido_operacao_requisicao($pagina, ['ajax' => 'sim', 'ajaxOpcao' => 'listar'], 'POST', false));
        self::assertFalse(modulo_distribuido_operacao_requisicao($pagina, ['opcao' => 'refund'], 'GET', false));
        self::assertFalse(modulo_distribuido_escopo_delegado(['operacoes_permitidas' => ['details/invalida']] + $dados));
    }

    public function testMenuDashboardAndLoginCallTheInjectionAndTheSync(): void
    {
        $gestor = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        self::assertStringContainsString('modulo_distribuido_injetar_menu($menuPerfilId,', $gestor);
        self::assertStringContainsString("\$paginas = modulo_distribuido_pagina_moldura()", $gestor);
        self::assertSame(3, substr_count(file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.php'), 'modulo_distribuido_injetar_menu('));
        $hook = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.hooks.php');
        self::assertLessThan(strpos($hook, 'modulo_distribuido_login_sucesso('), strpos($hook, 'modulo_distribuido_sincronizar_login('));
    }

    public function testSignInSyncKeepsTheLastStateWhenTheCentralDoesNotAnswer(): void
    {
        global $_CONFIG;
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        $central = static function () {
            $body = json_encode(['estado' => 'ativo', 'modulos' => ['products'], 'modulo' => '_conta', 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16))]);
            return json_encode(['status' => 'success', 'data' => ['body' => base64_encode($body), 'signature' => modulo_distribuido_assinar($body, 'segredo-315')]]);
        };
        self::assertTrue(modulo_distribuido_sincronizar_login(['pdo' => $pdo, 'transporte' => $central]));
        self::assertTrue(modulo_distribuido_sincronizar_login(['pdo' => $pdo, 'transporte' => static fn () => false]));
        self::assertSame(['products'], modulo_distribuido_conta_local()['modulos']);
        $_CONFIG['modulo-distribuido']['app-id'] = '';
        self::assertFalse(modulo_distribuido_sincronizar_login());
    }

    public function testFrameAncestorsAreStrict(): void
    {
        self::assertSame("frame-ancestors 'self' https://cliente.example", modulo_distribuido_csp_frame('', "'self' https://cliente.example"));
        self::assertSame("default-src 'self'; img-src *; frame-ancestors https://cliente.example",
            modulo_distribuido_csp_frame("default-src 'self'; frame-ancestors *; img-src *;", 'https://cliente.example'));
    }

    public function testSignInAndPortalContextsOnlyServeTheirOwnScreens(): void
    {
        foreach (['signin', 'signin-2fa', 'forgot-password'] as $rota) self::assertTrue(modulo_distribuido_rota_do_contexto('login', [$rota], []));
        foreach (['', 'dashboard', 'products', 'host-manager', 'admin-environment', 'signup'] as $rota) self::assertFalse(modulo_distribuido_rota_do_contexto('login', [$rota], []));
        self::assertTrue(modulo_distribuido_rota_do_contexto('portal', ['conta'], ['portal' => 'conta/']));
        self::assertFalse(modulo_distribuido_rota_do_contexto('portal', ['dashboard'], ['portal' => 'conta/']));
        self::assertFalse(modulo_distribuido_rota_do_contexto('portal', [], ['portal' => '']));
        self::assertFalse(modulo_distribuido_rota_do_contexto('outro', ['signin'], []));
    }

    public function testCrossSiteReturnBouncesBeforeTheSessionOnlyOnce(): void
    {
        global $_CONFIG;
        $server = ['REQUEST_URI' => '/_distributed/callback/?code=1', 'HTTP_SEC_FETCH_SITE' => 'cross-site'];
        self::assertSame('/_distributed/callback/?code=1&_gestor_md=1', modulo_distribuido_ressalto(['_distributed', 'callback'], ['code' => '1'], $server));
        self::assertSame('', modulo_distribuido_ressalto(['_distributed', 'callback'], ['_gestor_md' => '1'], $server));
        self::assertSame('', modulo_distribuido_ressalto(['_distributed', 'frame'], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin'] + $server));
        self::assertSame('', modulo_distribuido_ressalto(['_distributed', 'frame'], [], ['REQUEST_URI' => '//evil.example/'] + $server));
        self::assertSame('', modulo_distribuido_ressalto(['products'], [], $server));
        $_CONFIG['modulo-distribuido']['app-id'] = '';
        self::assertSame('', modulo_distribuido_ressalto(['_distributed', 'frame'], [], $server));
    }

    public function testPortalShowsAccountStateAndNeverNavigatesTheParent(): void
    {
        $r = static fn ($id) => $id;
        $t = modulo_distribuido_portal_textos(['estado' => 'encerrado', 'modulos' => ['products'], 'destino' => 'https://central.example/user-subscription/', 'mensagem' => ''], $r);
        self::assertSame(['c2f-md-portal-state-encerrado', 'c2f-md-portal-closed', 'Produtos', ''],
            [$t['c2f-md-portal-state'], $t['c2f-md-portal-message'], $t['c2f-md-portal-modules'], $t['c2f-md-portal-link-hidden']]);
        $sem = modulo_distribuido_portal_textos(['estado' => 'ativo', 'modulos' => null, 'destino' => 'javascript:alert(1)', 'mensagem' => '<b>x</b>'], $r);
        self::assertSame(['', 'hidden', '&lt;b&gt;x&lt;/b&gt;'], [$sem['c2f-md-portal-url'], $sem['c2f-md-portal-link-hidden'], $sem['c2f-md-portal-message']]);
        foreach (['pt-br', 'en'] as $lang) {
            $html = modulo_distribuido_render_componente(file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$lang/components/modulo-distribuido-app/modulo-distribuido-app.html"), 'portal', null, $t);
            self::assertStringContainsString('target="_blank"', $html);
            self::assertStringNotContainsString('<iframe', $html);
            $ids = array_column(json_decode(file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$lang/variables.json"), true), 'id');
            foreach (['title', 'modules-label', 'action', 'state-ativo', 'state-carencia', 'state-suspenso', 'state-encerrado', 'noaccess', 'closed'] as $id) self::assertContains('c2f-md-portal-' . $id, $ids);
        }
        self::assertStringNotContainsString('target="_top">Minha assinatura</a></p>', file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido-protocolo.php'));
    }

    public function testAccountPortalRouteIsValidated(): void
    {
        global $_CONFIG;
        foreach (['conta-distribuida/' => true, '../x/' => false, 'https://evil.example/' => false, '/conta/' => false, 'conta' => false] as $portal => $vale) {
            $_CONFIG['modulo-distribuido']['account-provider'] = static fn () => ['estado' => 'ativo', 'portal' => $portal];
            self::assertSame($vale, isset(modulo_distribuido_conta('req315-app')['portal']), $portal);
        }
    }

    public function testEmbeddedSignInRequestIsSignedSingleUseAndBoundToTheInstallation(): void
    {
        global $_CONFIG;
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        $_CONFIG['modulo-distribuido']['installations'] = ['req315-app' => ['url' => 'https://cliente.example', 'secret' => 'segredo-315', 'modules' => ['products']]];
        $pedido = static function (array $troca = []) {
            $corpo = json_encode($troca + ['contexto' => 'modulo-distribuido', 'app_id' => 'req315-app', 'distribuido_url' => 'https://cliente.example', 'modulo' => 'products',
                'state' => bin2hex(random_bytes(32)), 'timestamp' => time(), 'nonce' => bin2hex(random_bytes(16)), 'embutido' => true]);
            return [base64_encode($corpo), modulo_distribuido_assinar($corpo, 'segredo-315')];
        };
        [$c, $a] = $pedido();
        self::assertTrue(modulo_distribuido_login_pedido($c, $a, $pdo)['embutido']);
        self::assertFalse(modulo_distribuido_login_pedido($c, $a, $pdo), 'uso único');
        [$c, $a] = $pedido(['distribuido_url' => 'https://evil.example']);
        self::assertFalse(modulo_distribuido_login_pedido($c, $a, $pdo));
        [$c] = $pedido();
        self::assertFalse(modulo_distribuido_login_pedido($c, str_repeat('0', 64), $pdo));
    }

    public function testFrameScreensUseTheMinimalLayoutAndTheSiteLanguage(): void
    {
        global $_GESTOR;
        unset($_GESTOR['distributed-context'], $_GESTOR['distributed-frame']);
        self::assertFalse(modulo_distribuido_layout_minimo());
        $_GESTOR['distributed-frame'] = ['tipo' => 'login'];
        self::assertTrue(modulo_distribuido_layout_minimo());
        $_GESTOR['distributed-frame'] = ['tipo' => 'portal'];
        self::assertTrue(modulo_distribuido_layout_minimo());
        unset($_GESTOR['distributed-frame']);
        $_GESTOR['distributed-context'] = ['app_id' => 'x'];
        self::assertTrue(modulo_distribuido_layout_minimo());
        $_GESTOR['languages'] = ['pt-br', 'en'];
        modulo_distribuido_linguagem(['linguagem' => 'en']);
        self::assertSame('en', $_GESTOR['linguagem-codigo']);
        modulo_distribuido_linguagem(['linguagem' => '../x']);
        self::assertSame('en', $_GESTOR['linguagem-codigo']);
    }

    public function testEveryCentralActionIsRoutedByTheApi(): void
    {
        $api = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api.php');
        preg_match_all("/^		case '([a-z-]+)':/m", file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api-module-central.php'), $acoes);
        self::assertContains('portal-ticket', $acoes[1]);
        self::assertSame(1, preg_match('/in_array\(\$acao, \[([^\]]+)\], true\) \|\| \(\$abertura/', $api, $lista));
        foreach ($acoes[1] as $acao) self::assertStringContainsString("'$acao'", $lista[1], $acao);
    }

    /** @return array<string, array{string, string, string}> */
    public static function estados(): array
    {
        return [
            'sem sessão: login do Central' => ['nao-autenticado', '', 'https://central.example/_distributed/signin/?distributed_context='],
            'autorizado: módulo' => ['permitido', 'ok', 'https://central.example/_distributed/embed/?ticket='],
            'sem permissão ou encerrado: portal' => ['sem-permissao', 'ok', 'https://central.example/_distributed/portal/?ticket='],
            'Central sem portal: mensagem local' => ['sem-permissao', 'antigo', 'SHELL:sem-permissao'],
            'Central fora do ar' => ['erro', '', 'INDISPONIVEL'],
            'operador delegado tira ticket' => ['delegado', 'ok', 'https://central.example/_distributed/embed/?ticket='],
            'operador sem conexão usa o fallback do projeto' => ['fallback', '', 'SERVICO LOCAL'],
            'operador de instalação pausada recebe aviso sem alcançar o Central' => ['pausado', '', 'SHELL:portal'],
            'admin com conta encerrada recebe o portal local' => ['encerrado', '', 'SHELL:portal'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('estados')]
    public function testFrameDecidesInsideTheIframe(string $estado, string $ticket, string $esperado): void
    {
        $script = $this->raiz . 'frame.php';
        $perfil = in_array($estado, ['delegado', 'fallback', 'pausado'], true) ? 'operadores' : 'administradores';
        file_put_contents($script, '<?php
            function gestor_permissao_token() { return true; }
            function gestor_usuario() { return ["id_usuarios" => 3, "perfil_slug" => ' . var_export($perfil, true) . ']; }
            function gestor_perfil_permissao_sql($usuario, $coluna = "modulo") { return ""; }
            function banco_escape_field($id) { return $id; }
            function banco_select($dados) { return $dados["tabela"] === "usuarios_perfis_modulos" ? [["modulo" => "products"]] : [["operacao" => "products:editar"], ["operacao" => "orders:excluir"]]; }
            function gestor_incluir_biblioteca($id) {}
            function hook_apply_filters($ns, $event, $value, ...$args) {
                if (' . var_export($estado, true) . ' === "fallback" && $event === "fallback.renderizar" && ($args[0]["perfil"] ?? "") === "operadores") return ["html" => "SERVICO LOCAL"];
                return $value;
            }
            function gestor_sessao_variavel($k, $v = null) {
                static $s = [];
                if (func_num_args() > 1) $s[$k] = $v;
                return $s[$k] ?? null;
            }
            function gestor_redirecionar($u, $q = "", $e = false) { echo ($e ? "" : "LOCAL:") . $u; exit; }
            function gestor_variaveis($p) { return $p["id"]; }
            function gestor_componente($p) { return !empty($p["return_css"]) ? ["html" => "SHELL:#c2f-md-state#", "css" => ""] : "#distributed-content#"; }
            $_CONFIG["modulo-distribuido"] = ["app-id" => "req315-app", "secret" => "s", "url" => "https://cliente.example/", "central-url" => "https://central.example/", "confirmacao-origem" => false];
            $_GESTOR = ["ROOT_PATH" => ' . var_export($this->raiz, true) . ', "modulos-path" => ' . var_export($this->raiz . 'modulos/', true) . ', "url-raiz" => "/", "linguagem-codigo" => "pt-br"];
            require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php', true) . ';
            $pdo = new PDO("sqlite::memory:");
            $pdo->exec("CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)");
            $estado = ' . var_export($estado, true) . ';
            if ($estado === "pausado") modulo_distribuido_pausa_gravar(null, $pdo);
            // REQ-336: a conexão do administrador fica no banco da instalação, não na sessão.
            if ($estado !== "nao-autenticado") modulo_distribuido_persistir_token("modulo-distribuido-token", ["access_token" => "lab-token", "refresh_token" => "lab-refresh", "expires_in" => 3600], null, $pdo);
            $pdo->prepare("INSERT INTO distributed_exchanges VALUES (?,?,?,?,1)")->execute([
                hash("sha256", "conta|req315-app"), "conta",
                json_encode(["conhecido" => true, "estado" => $estado === "encerrado" ? "encerrado" : "ativo", "valido_ate" => time() + 60]),
                time() + 60,
            ]);
            modulo_distribuido_frame(["products"], ["pdo" => $pdo, "transporte" => function ($url, $corpo, $headers) use ($estado) {
                if (in_array($estado, ["pausado", "encerrado"], true)) { echo "CENTRAL"; exit; }
                if (' . var_export($estado, true) . ' === "delegado") {
                    $dados = json_decode($corpo, true);
                    if (!str_ends_with($url, "/iframe-ticket") || ($dados["delegado"] ?? null) !== true || $dados["token"] !== ""
                        || $dados["operacoes_permitidas"] !== ["editar"] || !in_array("X-C2F-Signature: " . modulo_distribuido_assinar($corpo, "s"), $headers, true)) throw new RuntimeException("invalid delegated ticket");
                }
                if (' . var_export($estado, true) . ' === "erro") return false;
                if (strpos($url, "permissao")) return json_encode(["status" => "success", "data" => ["estado" => ' . var_export($estado, true) . ']]);
                if (' . var_export($ticket, true) . ' === "antigo" && str_ends_with($url, "/iframe-ticket")) {
                    return json_encode(["status" => "error", "message" => "distributed-route-denied"]);
                }
                $data = ["ticket" => str_repeat("a", 64)];
                if (' . var_export($estado, true) . ' === "sem-permissao") $data["estado"] = "portal";
                return ' . var_export($ticket, true) . ' === "ok" ? json_encode(["status" => "success", "data" => $data]) : json_encode(["status" => "error"]);
            }]);');
        $saida = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
        if ($esperado === 'INDISPONIVEL') {
            self::assertStringContainsString('SHELL:login', $saida);
            self::assertStringNotContainsString('https://central.example/signin/', $saida);
            return;
        }
        self::assertStringContainsString($esperado, $saida);
        self::assertStringNotContainsString('https://central.example/signin/', $saida, 'nunca o login de janela inteira');
        if ($estado === 'nao-autenticado') {
            parse_str((string)parse_url($saida, PHP_URL_QUERY), $q);
            self::assertTrue(json_decode(base64_decode($q['distributed_context']), true)['embutido']);
        }
    }
}

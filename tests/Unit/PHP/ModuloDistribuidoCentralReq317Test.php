<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';

final class ModuloDistribuidoCentralReq317Test extends TestCase
{
    private array $gestorAntes;
    private array $configAntes;
    private string $raiz;
    private ?HookManager $hooksAnteriores;
    private const RESTRITOS = ['orders', 'products', 'subscriptions', 'gateways-pagamentos'];

    protected function setUp(): void
    {
        global $_CONFIG, $_GESTOR;
        $this->gestorAntes = $_GESTOR;
        $this->configAntes = $_CONFIG;
        $this->raiz = sys_get_temp_dir() . '/c2f-req317-' . bin2hex(random_bytes(8));
        mkdir($this->raiz . '/project', 0777, true);
        file_put_contents($this->raiz . '/project/distributed-modules.json', json_encode([
            'modules' => [...self::RESTRITOS, 'marketplace'],
            'tables' => ['orders', 'products'],
            'central_direct_modules' => ['marketplace'],
        ], JSON_THROW_ON_ERROR));
        $_GESTOR['ROOT_PATH'] = $this->raiz . '/';
        unset($_GESTOR['distributed-context']);
        $_CONFIG['modulo-distribuido'] = ['role' => 'central'];
        $instance = new ReflectionProperty(HookManager::class, 'instance');
        $this->hooksAnteriores = $instance->getValue();
        $instance->setValue(null, null);
        $evento = ['acesso-direto.permitido' => true];
        (new ReflectionProperty(HookManager::class, 'loaded'))->setValue(
            HookManager::getInstance(), ['modulo-distribuido' => $evento, '*' => $evento]
        );
    }

    protected function tearDown(): void
    {
        global $_CONFIG, $_GESTOR;
        $_GESTOR = $this->gestorAntes;
        $_CONFIG = $this->configAntes;
        (new ReflectionProperty(HookManager::class, 'instance'))->setValue(null, $this->hooksAnteriores);
        unlink($this->raiz . '/project/distributed-modules.json');
        rmdir($this->raiz . '/project');
        rmdir($this->raiz);
    }

    public function testThePolicyPreservesCentralStaffNativeModulesAndConfiguredExceptions(): void
    {
        global $_CONFIG, $_GESTOR;
        foreach (self::RESTRITOS as $modulo) {
            self::assertFalse(modulo_distribuido_permitido_acesso_direto_central($modulo, 'cloud-pro'));
            self::assertFalse(modulo_distribuido_permitido_acesso_direto_central($modulo, null));
            self::assertTrue(modulo_distribuido_permitido_acesso_direto_central($modulo, 'administradores'));
        }
        foreach (['marketplace', 'user-subscription', 'minha-hospedagem'] as $modulo) {
            self::assertTrue(modulo_distribuido_permitido_acesso_direto_central($modulo, 'cloud-pro'));
        }
        $_CONFIG['modulo-distribuido']['central_direct_profiles'] = ['suporte'];
        self::assertTrue(modulo_distribuido_permitido_acesso_direto_central('orders', 'suporte'));
        self::assertFalse(modulo_distribuido_permitido_acesso_direto_central('orders', 'cloud-starter'));
        $_GESTOR['distributed-context-id'] = str_repeat('a', 64);
        self::assertFalse(modulo_distribuido_contexto_ativo('orders'), 'The URL marker alone grants nothing.');
        $_GESTOR['distributed-context'] = ['app_id' => 'cliente', 'modulo' => 'orders', 'expires_at' => time() + 60];
        self::assertTrue(modulo_distribuido_contexto_ativo('orders'));
        self::assertFalse(modulo_distribuido_contexto_ativo('products'));
        $_GESTOR['distributed-context']['expires_at'] = time() - 1;
        self::assertFalse(modulo_distribuido_contexto_ativo('orders'));
        $_CONFIG['modulo-distribuido'] = [];
        self::assertTrue(modulo_distribuido_exige_contexto_central('orders'), 'A catalog without an app ID identifies the Central.');
        $_CONFIG['modulo-distribuido']['app-id'] = 'cliente';
        self::assertFalse(modulo_distribuido_exige_contexto_central('orders'));
    }

    public function testSharedMenuAndDashboardListsRemoveEvenExplicitProfileGrants(): void
    {
        $ids = [...self::RESTRITOS, 'marketplace', 'user-subscription', 'minha-hospedagem'];
        $modulos = array_map(static fn ($id) => ['id' => $id], $ids);
        $permissoes = $paginas = array_map(static fn ($id) => ['modulo' => $id], $ids);
        $grupos = [];
        modulo_distribuido_injetar_menu('cloud-pro', $modulos, $permissoes, $paginas, $grupos);
        $esperados = ['marketplace', 'user-subscription', 'minha-hospedagem'];
        self::assertSame($esperados, array_column($modulos, 'id'));
        self::assertSame($esperados, array_column($permissoes, 'modulo'));
        self::assertSame($esperados, array_column($paginas, 'modulo'));

        $modulos = array_map(static fn ($id) => ['id' => $id], $ids);
        modulo_distribuido_injetar_menu('administradores', $modulos, $permissoes, $paginas, $grupos);
        self::assertSame($ids, array_column($modulos, 'id'));
    }

    public function testDirectAccessFilterCanChangeOnlyEligibleModuleAndProfilePairs(): void
    {
        global $_CONFIG;
        $_CONFIG['modulo-distribuido']['central_direct_profiles'] = ['suporte'];
        $chamadas = [];
        $callback = static function (bool $padrao, string $modulo, string $perfil) use (&$chamadas) {
            $chamadas[] = [$padrao, $modulo, $perfil];
            return match ([$modulo, $perfil]) {
                ['orders', 'cloud-pro'] => true,
                ['orders', 'suporte'] => false,
                default => 'invalid',
            };
        };
        (new ReflectionProperty(HookManager::class, 'filters'))->setValue(HookManager::getInstance(), [
            'modulo-distribuido' => ['acesso-direto.permitido' => [['callback' => $callback, 'prioridade' => 10]]],
        ]);

        self::assertTrue(modulo_distribuido_permitido_acesso_direto_central('ORDERS', 'cloud-pro'));
        self::assertFalse(modulo_distribuido_permitido_acesso_direto_central('orders', 'suporte'));
        self::assertFalse(modulo_distribuido_permitido_acesso_direto_central('products', 'cloud-pro'));
        self::assertTrue(modulo_distribuido_permitido_acesso_direto_central('products', 'suporte'));
        self::assertTrue(modulo_distribuido_permitido_acesso_direto_central('orders', 'administradores'));
        self::assertFalse(modulo_distribuido_permitido_acesso_direto_central('orders', null));
        self::assertTrue(modulo_distribuido_permitido_acesso_direto_central('marketplace', 'cloud-pro'));
        self::assertSame([
            [false, 'orders', 'cloud-pro'], [true, 'orders', 'suporte'],
            [false, 'products', 'cloud-pro'], [true, 'products', 'suporte'],
        ], $chamadas);
    }

    public function testPageAndAjaxGuardStopsDispatchOutsideTheValidatedContext(): void
    {
        $fonte = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $inicio = strpos($fonte, 'function gestor_roteador_central_autorizar(');
        $fim = strpos($fonte, 'function gestor_roteador(){', $inicio);
        $biblioteca = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php');
        preg_match('/function gestor_pagina_sem_permissao\(\$valor\)\{.*?\n\}/s', $biblioteca, $helper);
        $script = $this->raiz . '/router.php';
        file_put_contents($script, '<?php require $argv[1];' . $helper[0] . substr($fonte, $inicio, $fim - $inicio) . <<<'PHP'

        $_GESTOR = ['ROOT_PATH' => $argv[2] . '/', 'ajax' => $argv[3] === 'ajax'];
        $_CONFIG['modulo-distribuido'] = ['role' => 'central'];
        function gestor_usuario() { return ['perfil_slug' => $GLOBALS['argv'][4]]; }
        function gestor_permissao_token() { return $GLOBALS['argv'][4] !== 'anonymous'; }
        function banco_escape_field($valor) { return $valor; }
        function banco_select_name($campos, $tabela, $extra) { return []; }
        if ($argv[5] === 'iframe') $_GESTOR['distributed-context'] = ['app_id' => 'cliente', 'modulo' => 'orders', 'expires_at' => time() + 60];
        if ($argv[5] === 'expired') $_GESTOR['distributed-context'] = ['app_id' => 'cliente', 'modulo' => 'orders', 'expires_at' => time() - 60];
        register_shutdown_function(static function () { echo ' CODE=' . (http_response_code() ?: 200); });
        gestor_roteador_central_autorizar($argv[6], isset($argv[7]) ? json_decode(base64_decode($argv[7]), true) : null);
        echo 'DISPATCH';
        PHP);
        $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' '
            . escapeshellarg(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php') . ' ' . escapeshellarg($this->raiz);
        try {
            self::assertSame(' CODE=403', shell_exec($comando . ' page cloud-pro direct orders'));
            self::assertSame('{"status":"error","message":"sem-permissao"} CODE=403', shell_exec($comando . ' ajax cloud-pro direct orders'));
            self::assertSame('DISPATCH CODE=200', shell_exec($comando . ' ajax cloud-pro iframe orders'));
            self::assertSame(' CODE=403', shell_exec($comando . ' page cloud-pro iframe products'));
            self::assertSame('DISPATCH CODE=200', shell_exec($comando . ' page administradores direct orders'));
            // REQ-346: stored public pages, including public AJAX, bypass only the Central boundary.
            foreach (['anonymous', 'cloud-pro'] as $perfil) {
                foreach (['page', 'ajax'] as $canal) {
                    foreach (['contacts/', 'subscription/'] as $rota) {
                        $pagina = escapeshellarg(base64_encode(json_encode(['caminho' => $rota, 'sem_permissao' => '1'])));
                        self::assertSame('DISPATCH CODE=200', shell_exec($comando . " $canal $perfil direct subscriptions " . $pagina));
                    }
                    foreach (['orders', 'products', 'subscriptions'] as $modulo) {
                        foreach ([[], ['sem_permissao' => null], ['sem_permissao' => false], ['sem_permissao' => '0']] as $pagina) {
                            $esperado = $canal === 'ajax' ? '{"status":"error","message":"sem-permissao"} CODE=403' : ' CODE=403';
                            self::assertSame($esperado, shell_exec($comando . " $canal $perfil direct $modulo " . escapeshellarg(base64_encode(json_encode($pagina)))));
                        }
                    }
                }
            }
            self::assertSame(' CODE=403', shell_exec($comando . ' page cloud-pro expired orders'));
        } finally {
            unlink($script);
        }
    }

    public function testReq346RouterResolvesPublicPagesBeforeThePrefixGuardAndRechecksHooks(): void
    {
        $fonte = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $inicio = strpos($fonte, 'function gestor_roteador_central_autorizar(');
        $fim = strpos($fonte, 'function gestor_caminho_publico_valido(', $inicio);
        $biblioteca = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php');
        preg_match('/function gestor_pagina_sem_permissao\(\$valor\)\{.*?\n\}/s', $biblioteca, $helper);
        $script = $this->raiz . '/public-router.php';
        file_put_contents($script, '<?php require $argv[1];' . $helper[0] . substr($fonte, $inicio, $fim - $inicio) . <<<'PHP'

        define('SEGURANCA_CSRF_ROTA_TOKEN', '_gestor-csrf-token');
        $_GESTOR = ['ROOT_PATH' => $argv[2] . '/', 'caminho-total' => $argv[3],
            'caminho' => [explode('/', $argv[3])[0]], 'linguagem-codigo' => 'pt-br'];
        $_CONFIG['modulo-distribuido'] = ['role' => 'central'];
        $_REQUEST = $argv[4] === 'ajax' ? ['ajax' => 'sim', 'sem_permissao' => 1] : ['sem_permissao' => 1];
        function banco_escape_field($valor) { return $valor; }
        function banco_campos_virgulas($campos) { return implode(',', $campos); }
        function banco_select_name($campos, $tabela, $extra) {
            return $GLOBALS['argv'][5] === 'missing' ? null : [['modulo' => 'subscriptions',
                'sem_permissao' => $GLOBALS['argv'][5] === 'admin' ? null : '1']];
        }
        function gestor_roteador_acesso_restrito() {}
        function gestor_incluir_biblioteca($nome) {}
        function gestor_permissao_token() { return false; }
        function hook_apply_filters($modulo, $evento, $paginas) {
            if ($GLOBALS['argv'][5] === 'hook-admin') $paginas[0]['sem_permissao'] = null;
            return $paginas;
        }
        function gestor_site_toolbar_backup_aplicar(&$paginas) { echo 'DISPATCH'; exit; }
        register_shutdown_function(static function () { echo ' CODE=' . (http_response_code() ?: 200); });
        gestor_roteador();
        PHP);
        $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' '
            . escapeshellarg(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php') . ' ' . escapeshellarg($this->raiz);
        try {
            foreach (['page', 'ajax'] as $canal) {
                foreach (['contacts/', 'subscription/', 'subscriptions/public/'] as $rota) {
                    self::assertSame('DISPATCH CODE=200', shell_exec($comando . " $rota $canal public"));
                    $negado = $canal === 'ajax' ? '{"status":"error","message":"sem-permissao"} CODE=403' : ' CODE=403';
                    self::assertSame($negado, shell_exec($comando . " $rota $canal hook-admin"));
                    self::assertSame($negado, shell_exec($comando . " $rota $canal admin"));
                }
            }
            self::assertSame(' CODE=403', shell_exec($comando . ' subscriptions/ page missing'));
        } finally {
            unlink($script);
        }
    }

    public function testACatalogTableMissingFromTheInstallationNeverFallsBackToCentralData(): void
    {
        $script = $this->raiz . '/banco.php';
        file_put_contents($script, '<?php require $argv[1]; require $argv[2];' . <<<'PHP'

        $_BANCO = ['tipo' => 'mysqli'];
        banco_distribuido_iniciar(['tables' => ['products'], 'tabelas-protegidas' => ['products', 'orders']]);
        echo json_encode([banco_query('SELECT * FROM orders'), banco_query('SELECT * FROM ORDERS'),
            banco_query('SELECT * FROM products JOIN orders ON products.id=orders.id')]);
        PHP);
        $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
        try {
            $saida = shell_exec($comando . ' ' . escapeshellarg(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php') . ' '
                . escapeshellarg(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php') . ' 2>&1');
            self::assertSame('[false,false,false]', $saida);
        } finally {
            unlink($script);
        }
    }

    public function testModuleApiRejectsTheAuthenticatedProfileBeforeCallingItsHook(): void
    {
        $script = $this->raiz . '/api.php';
        file_put_contents($script, <<<'PHP'
        <?php
        define('SDD_NO_AUTORUN', true);
        require $argv[1] . '/bibliotecas/modulo-distribuido.php';
        require $argv[1] . '/controladores/api/api.php';
        $_CONFIG['modulo-distribuido'] = ['role' => 'central'];
        $_GESTOR['ROOT_PATH'] = $argv[2] . '/';
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer fixture';
        $_GESTOR['api-auth-cache'][hash('sha256', 'fixture')] = ['id_usuarios' => 7, 'id_usuarios_perfis' => 11];
        function banco_select($params) {
            if ($params['tabela'] === 'usuarios_perfis') return ['id' => 'cloud-pro'];
            throw new RuntimeException('Module dispatch should never run');
        }
        function banco_escape_field($valor) { return $valor; }
        function banco_select_name($campos, $tabela, $extra) { return []; }
        register_shutdown_function(static function () { echo '\nCODE=' . http_response_code(); });
        api_handle_modulo('products', 'list');
        PHP);
        $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' '
            . escapeshellarg(CONN2FLOW_GESTOR_ROOT) . ' ' . escapeshellarg($this->raiz);
        try {
            $saida = (string)shell_exec($comando . ' 2>&1');
            [$json, $codigo] = explode('\nCODE=', $saida, 2) + [null, null];
            self::assertSame('403', $codigo, $saida);
            self::assertSame('sem-permissao', json_decode($json, true)['message']);
        } finally {
            unlink($script);
        }
    }
}

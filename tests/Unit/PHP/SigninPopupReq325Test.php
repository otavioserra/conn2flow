<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

/**
 * REQ-325: botões de modo de login no /signin/, login social do iframe distribuído em popup e
 * "Faça seu cadastro" em nova aba dentro do iframe.
 */
final class SigninPopupReq325Test extends TestCase
{
    private static function fonte(string $relativo): string
    {
        return str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $relativo));
    }

    /** Carrega uma função pura do controlador sem executar o módulo inteiro. */
    private static function funcaoDoControlador(string $nome): void
    {
        if (function_exists($nome)) return;
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $inicio = strpos($fonte, "function $nome(");
        self::assertNotFalse($inicio, $nome);
        $fim = strpos($fonte, "\n}\n", $inicio);
        eval(substr($fonte, $inicio, $fim - $inicio + 2));
    }

    public function testLoginMethodTogglesAreConnectedSegmentedButtons(): void
    {
        foreach (['pt-br', 'en'] as $lang) {
            $html = self::fonte("modulos/perfil-usuario/resources/$lang/components/perfil-usuario-login-metodos/perfil-usuario-login-metodos.html");
            $switch = substr($html, strpos($html, '<!-- switch < -->'), strpos($html, '<!-- switch > -->') - strpos($html, '<!-- switch < -->'));
            self::assertStringNotContainsString('<a ', $switch, "$lang: sem <a> sem href");
            self::assertSame(2, substr_count($switch, '<button type="button" class="login-method-toggle'), $lang);
            self::assertStringContainsString('grid grid-cols-2 gap-1 rounded-xl border border-slate-200 bg-slate-100 p-1', $switch);
            self::assertStringContainsString('data-method="password" role="tab" aria-selected="true"', $switch);
            self::assertStringContainsString('data-method="email" role="tab" aria-selected="false"', $switch);
            self::assertSame(2, substr_count($switch, '@[[classe-publico-aba]]@'), 'classes editáveis por instância');

            // As utilities chegaram ao CSS da página e do componente.
            foreach (["pages/acessar-sistema/acessar-sistema", "components/perfil-usuario-login-metodos/perfil-usuario-login-metodos"] as $recurso) {
                $css = self::fonte("modulos/perfil-usuario/resources/$lang/$recurso.precompiled.css");
                foreach (['.cursor-pointer{', '.grid-cols-2{', '.\[\&\.active\]\:bg-white.active{', '.\[\&\.active\]\:ring-1.active{',
                    'hover\:bg-white\/60:hover', 'focus-visible\:ring-sky-600\/40:focus-visible', '.bg-amber-50{'] as $regra) {
                    self::assertStringContainsString($regra, $css, "$lang/$recurso: $regra");
                }
            }
        }
        $json = json_decode(self::fonte('modulos/perfil-usuario/perfil-usuario.json'), true);
        $valores = [];
        array_walk_recursive($json, function ($v, $k) use (&$valores) { $valores[] = $v; });
        $classes = array_values(array_filter($valores, static fn ($v) => is_string($v) && str_starts_with($v, 'cursor-pointer rounded-lg px-3 py-2')));
        self::assertCount(2, $classes, 'classe-publico-aba em PT-BR e EN');
        foreach (['cursor-pointer', 'hover:bg-white/60', 'hover:text-slate-900', 'focus-visible:ring-2', 'focus-visible:ring-sky-600/40',
            '[&.active]:bg-white', '[&.active]:font-semibold', '[&.active]:shadow-xs', '[&.active]:ring-1', '[&.active]:ring-slate-200/80'] as $classe) {
            self::assertContains($classe, explode(' ', $classes[0]));
        }

        $js = self::fonte('modulos/perfil-usuario/perfil-usuario.js');
        self::assertStringContainsString(".removeClass('active').attr('aria-selected', 'false')", $js);
        self::assertStringContainsString(".addClass('active').attr('aria-selected', 'true')", $js);
    }

    public function testSignupLinkOpensTheCentralSignupInANewTabOnlyInsideTheFrame(): void
    {
        self::funcaoDoControlador('perfil_usuario_signup_nova_aba');
        foreach (['pt-br', 'en'] as $lang) {
            $html = self::fonte("modulos/perfil-usuario/resources/$lang/pages/acessar-sistema/acessar-sistema.html");
            self::assertSame(2, substr_count($html, 'href="@[[pagina#url-raiz]]@signup/" data-c2f-signup>'), "$lang: formulário e bloco bloqueado");
            $frame = perfil_usuario_signup_nova_aba($html, 'https://central.example/');
            self::assertSame(2, substr_count($frame, '<a href="https://central.example/signup/" target="_blank" rel="noopener noreferrer" class="font-medium'));
            self::assertStringNotContainsString('@[[pagina#url-raiz]]@signup/', $frame);
            self::assertStringContainsString('href="@[[pagina#url-raiz]]@forgot-password/"', $frame, 'demais links intactos');
        }
        // Já resolvido pela raiz do contexto, o endereço também é trocado; atributos antigos não se repetem.
        $saida = perfil_usuario_signup_nova_aba('<a target="_self" href="/_distributed/run/x/signup/" data-c2f-signup rel="x">C</a>', '/');
        self::assertSame('<a href="/signup/" target="_blank" rel="noopener noreferrer" data-c2f-signup>C</a>', $saida);

        $controlador = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringContainsString("if(!empty(\$_GESTOR['distributed-frame'])){\n\t\t\$_GESTOR['pagina'] = perfil_usuario_signup_nova_aba(", $controlador);
    }

    public function testSocialButtonsStayInTheFrameAndOpenThePopupRoute(): void
    {
        $controlador = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringNotContainsString("if(!empty(\$_GESTOR['distributed-frame'])){ \$googleAtivo = false; \$metaAtivo = false; }", $controlador);
        self::assertStringContainsString('perfil_usuario_login_social($provedores, $senhaAtiva || $emailAtivo, $popupSocial)', $controlador);
        self::assertStringContainsString("modulo_distribuido_popup_receber(\$_GET['distributed_popup']", $controlador);
        self::assertStringContainsString("perfil_usuario_distribuido_oauth_rota(\$_GET['distributed_oauth'])", $controlador);
        // Provedor validado (REQ-322) continua exigido nos dois lados da popup.
        self::assertMatchesRegularExpression('/!oauth_provedor_disponivel\(\$provider\)\s*\|\| !modulo_distribuido_popup_receber\(/', $controlador);
        self::assertMatchesRegularExpression('/oauth_provedor_disponivel\(\$provider\)\s*\? modulo_distribuido_popup_iniciar\(/', $controlador);
        foreach (['pt-br', 'en'] as $lang) {
            $html = self::fonte("modulos/perfil-usuario/resources/$lang/components/perfil-usuario-login-metodos/perfil-usuario-login-metodos.html");
            self::assertStringContainsString('<div class="login-social space-y-2.5"#social-atributos#>', $html);
            self::assertStringContainsString('data-distributed-popup-aviso hidden>@[[login-social-popup-blocked]]@', $html);
            self::assertStringContainsString('data-distributed-popup-link>@[[login-social-popup-open-tab]]@', $html);
            $app = self::fonte("resources/$lang/components/modulo-distribuido-app/modulo-distribuido-app.html");
            self::assertStringContainsString('allow-popups allow-popups-to-escape-sandbox', $app, 'iframe do cliente permite a popup');
        }
        $json = self::fonte('modulos/perfil-usuario/perfil-usuario.json');
        self::assertSame(2, substr_count($json, '"id": "login-social-popup-blocked"'));
        self::assertSame(2, substr_count($json, '"id": "login-social-popup-open-tab"'));
    }

    public function testContextPathsAreStrict(): void
    {
        $id = str_repeat('a', 64);
        self::assertSame("/_distributed/run/$id/", modulo_distribuido_popup_retorno("/_distributed/run/$id/"));
        self::assertSame("/base/_distributed/run/$id/", modulo_distribuido_popup_retorno("/base/_distributed/run/$id/"));
        foreach (["https://evil.example/_distributed/run/$id/", "//evil.example/_distributed/run/$id/", "/_distributed/run/$id",
            "/_distributed/run/xyz/", "/../_distributed/run/$id/x/", '', null] as $ruim) {
            self::assertSame('', modulo_distribuido_popup_retorno($ruim), var_export($ruim, true));
        }
        self::assertSame('https://central.example/', modulo_distribuido_popup_raiz("https://central.example/_distributed/run/$id/"));
        self::assertSame('/', modulo_distribuido_popup_raiz("/_distributed/run/$id/"));
        self::assertSame('/', modulo_distribuido_popup_raiz('/'));
    }

    public function testExplicitRecordKeyIsReplacedAndPeekDoesNotConsume(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)');
        $chave = str_repeat('b', 64);
        self::assertFalse(modulo_distribuido_registro_emitir('x', [], 's', 60, $pdo, 'curta'));
        self::assertSame($chave, modulo_distribuido_registro_emitir('x', ['n' => 1], 's', 60, $pdo, $chave));
        self::assertSame($chave, modulo_distribuido_registro_emitir('x', ['n' => 2], 's', 60, $pdo, $chave));
        self::assertTrue(modulo_distribuido_registro_disponivel($chave, 'x', 's', $pdo));
        self::assertFalse(modulo_distribuido_registro_disponivel($chave, 'y', 's', $pdo));
        self::assertSame(['n' => 2], modulo_distribuido_registro_consumir($chave, 'x', 's', $pdo));
        self::assertFalse(modulo_distribuido_registro_disponivel($chave, 'x', 's', $pdo));
    }

    /** O fluxo inteiro entre a sessão (particionada) do iframe e a sessão da popup, em processo separado. */
    public function testPopupFlowHandsTheSignInBackToTheFrameOnly(): void
    {
        $raiz = sys_get_temp_dir() . '/c2f-req325-' . bin2hex(random_bytes(5));
        mkdir($raiz);
        $script = $raiz . '/fluxo.php';
        file_put_contents($script, '<?php
            $GLOBALS["janela"] = "iframe";
            $GLOBALS["sessoes"] = ["iframe" => [], "popup" => []];
            function gestor_sessao_variavel($k, $v = null) {
                if (func_num_args() > 1) $GLOBALS["sessoes"][$GLOBALS["janela"]][$k] = $v;
                return $GLOBALS["sessoes"][$GLOBALS["janela"]][$k] ?? null;
            }
            function gestor_sessao_variavel_del($k) { unset($GLOBALS["sessoes"][$GLOBALS["janela"]][$k]); }
            function gestor_incluir_biblioteca($id) {}
            function gestor_variaveis($p) { return $p["id"]; }
            function gestor_asset_version($g) { return "v1"; }
            function recursos_tag_js($src, $v, $attrs) { return "<script src=\"/assets/$src?v=$v\" $attrs></script>"; }
            function gestor_componente($p) {
                if (!empty($p["return_css"])) return ["html" => file_get_contents(' . var_export(CONN2FLOW_GESTOR_ROOT . '/resources/pt-br/components/modulo-distribuido-app/modulo-distribuido-app.html', true) . '), "css" => ""];
                return "#distributed-script#|#distributed-content#";
            }
            $_CONFIG["modulo-distribuido"] = ["installations" => ["app1" => ["secret" => "segredo", "url" => "https://cliente.example", "modules" => ["products"]]]];
            $_GESTOR = ["linguagem-codigo" => "pt-br", "url-raiz" => "/"];
            require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php', true) . ';
            $pdo = new PDO("sqlite::memory:");
            $pdo->exec("CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER)");
            $r = [];
            $contexto = "/_distributed/run/" . str_repeat("c", 64) . "/";
            $state = str_repeat("d", 64);
            gestor_sessao_variavel("distributed-login", ["contexto" => "modulo-distribuido", "app_id" => "app1", "distribuido_url" => "https://cliente.example",
                "modulo" => "products", "state" => $state, "embutido" => true, "linguagem" => "pt-br", "expires_at" => time() + 900, "nonce" => "n"]);
            $r["provedor_invalido"] = modulo_distribuido_popup_iniciar("github", "https://central.example/", $contexto, $pdo);
            $r["retorno_invalido"] = modulo_distribuido_popup_iniciar("google", "https://central.example/", "https://evil.example/", $pdo);
            $url = modulo_distribuido_popup_iniciar("google", "https://central.example/", $contexto, $pdo);
            $r["url"] = $url;
            $espera = gestor_sessao_variavel("distributed-oauth-popup")["espera"];
            $r["segunda_url_mesma_espera"] = (modulo_distribuido_popup_iniciar("meta", "https://central.example/", $contexto, $pdo) !== false)
                && gestor_sessao_variavel("distributed-oauth-popup")["espera"] === $espera;
            $r["pronto_antes"] = modulo_distribuido_popup_pronto($pdo);
            parse_str((string)parse_url($url, PHP_URL_QUERY), $q);

            $GLOBALS["janela"] = "popup";
            $r["popup_sem_login_antes"] = gestor_sessao_variavel("distributed-login") === null;
            $r["outro_app"] = modulo_distribuido_popup_receber($q["distributed_popup"], "app2", "products", $pdo);
            $recebido = modulo_distribuido_popup_receber($q["distributed_popup"], "app1", "products", $pdo);
            $r["recebido_state"] = $recebido["state"] ?? null;
            $r["reuso"] = modulo_distribuido_popup_receber($q["distributed_popup"], "app1", "products", $pdo);
            $r["popup_login"] = gestor_sessao_variavel("distributed-login")["modulo"] ?? null;
            $retorno = "https://cliente.example/_distributed/callback/?code=" . str_repeat("e", 64) . "&state=$state&modulo=products";
            $instalacao = modulo_distribuido_instalacao("app1", "products");
            $r["pagina"] = modulo_distribuido_popup_finalizar(gestor_sessao_variavel("distributed-login"), $instalacao, $retorno, $pdo);
            $r["popup_flag_limpa"] = gestor_sessao_variavel("distributed-popup") === null;
            $r["sem_popup"] = modulo_distribuido_popup_finalizar(["app_id" => "app1", "modulo" => "products"], $instalacao, $retorno, $pdo);

            $GLOBALS["janela"] = "iframe";
            $r["pronto_depois"] = modulo_distribuido_popup_pronto($pdo);
            $r["concluir"] = modulo_distribuido_popup_concluir($pdo);
            $r["concluir_de_novo"] = modulo_distribuido_popup_concluir($pdo);

            // Resultado forjado fora do retorno da instalação nunca é seguido.
            modulo_distribuido_popup_espera(["app_id" => "app1", "modulo" => "products"]);
            $espera2 = gestor_sessao_variavel("distributed-oauth-popup")["espera"];
            modulo_distribuido_registro_emitir("oauth-popup-done", ["retorno" => "https://evil.example/_distributed/callback/?x=1", "app_id" => "app1", "modulo" => "products"], "segredo", 300, $pdo, $espera2);
            $r["forjado"] = modulo_distribuido_popup_concluir($pdo);
            echo json_encode($r);
        ');
        $saida = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
        unlink($script);
        rmdir($raiz);
        $r = json_decode($saida, true);
        self::assertIsArray($r, $saida);
        $contexto = '/_distributed/run/' . str_repeat('c', 64) . '/';

        self::assertFalse($r['provedor_invalido']);
        self::assertFalse($r['retorno_invalido']);
        self::assertMatchesRegularExpression('#^https://central\.example/social-login/\?provider=google&distributed_popup=[a-f0-9]{64}&app_id=app1&modulo=products$#', $r['url']);
        self::assertTrue($r['segunda_url_mesma_espera'], 'iframe recarregado continua esperando o mesmo resultado');
        self::assertFalse($r['pronto_antes']);

        self::assertTrue($r['popup_sem_login_antes'], 'a popup não compartilha a sessão do iframe');
        self::assertFalse($r['outro_app']);
        self::assertSame(str_repeat('d', 64), $r['recebido_state']);
        self::assertFalse($r['reuso'], 'código de uso único');
        self::assertSame('products', $r['popup_login']);
        self::assertTrue($r['popup_flag_limpa']);
        self::assertFalse($r['sem_popup'], 'login sem popup segue o redirecionamento normal');

        $pagina = $r['pagina'];
        self::assertIsString($pagina);
        self::assertStringContainsString('src="/assets/global/distributed-popup.js?v=v1" defer data-distributed-popup-done="' . $contexto . 'signin/?distributed_oauth=done"', $pagina);
        self::assertStringContainsString('c2f-md-popup-title', $pagina);
        self::assertStringContainsString('href="https://cliente.example/_distributed/login/products/"', $pagina);
        self::assertStringNotContainsString('_distributed/callback', $pagina, 'o código da instalação não aparece na popup');
        self::assertStringNotContainsString('c2f-md-cookies-title', $pagina);

        self::assertTrue($r['pronto_depois']);
        self::assertSame('https://cliente.example/_distributed/callback/?code=' . str_repeat('e', 64) . '&state=' . str_repeat('d', 64) . '&modulo=products', $r['concluir']);
        self::assertSame('', $r['concluir_de_novo']);
        self::assertSame('', $r['forjado']);
    }
}

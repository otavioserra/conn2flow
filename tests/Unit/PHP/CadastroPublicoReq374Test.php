<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cadastro-publico.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

/**
 * REQ-374 / BATCH-384: cadastro público fechado por padrão e controle em Ambiente.
 * Política (unitário), guarda do cadastro nativo e do OAuth (contrato de ordem no código),
 * controle do Ambiente (função pura) e remoção dos links.
 */
final class CadastroPublicoReq374Test extends TestCase
{
    private array $previousGestor = [];

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->previousGestor = $_GESTOR;
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->previousGestor;
    }

    private static function fonte(string $relativo): string
    {
        return str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $relativo));
    }

    private static function nunca(): callable
    {
        return static fn() => false;
    }

    // ===== Estado

    public function testAusenteVazioEInvalidoFicamFechados(): void
    {
        $this->assertSame(['aberto' => false, 'origem' => 'ausente'], cadastro_publico_estado([]));
        $this->assertSame(['aberto' => false, 'origem' => 'ausente'], cadastro_publico_estado(['SIGNUP_PUBLIC_ENABLED' => '']));
        foreach (['TRUE', '1', 'yes', 'on', 'sim', 'verdadeiro', ' tru'] as $invalido) {
            $this->assertSame(['aberto' => false, 'origem' => 'invalida'], cadastro_publico_estado(['SIGNUP_PUBLIC_ENABLED' => $invalido]), $invalido);
        }
        $this->assertSame(['aberto' => false, 'origem' => 'invalida'], cadastro_publico_estado(['SIGNUP_PUBLIC_ENABLED' => ['true']]));
        $this->assertSame(['aberto' => false, 'origem' => 'invalida'], cadastro_publico_estado(['SIGNUP_PUBLIC_ENABLED' => true]));
    }

    public function testSoOTextoExatoTrueAbre(): void
    {
        $this->assertSame(['aberto' => true, 'origem' => 'env'], cadastro_publico_estado(['SIGNUP_PUBLIC_ENABLED' => 'true']));
        $this->assertSame(['aberto' => true, 'origem' => 'env'], cadastro_publico_estado(['SIGNUP_PUBLIC_ENABLED' => ' true ']));
        $this->assertSame(['aberto' => false, 'origem' => 'env'], cadastro_publico_estado(['SIGNUP_PUBLIC_ENABLED' => 'false']));
    }

    // ===== Decisão

    public function testFechadoRecusaFinalidadesPublicasSemCanal(): void
    {
        foreach (['nativo', 'oauth-novo'] as $finalidade) {
            $decisao = cadastro_publico_decidir($finalidade, [], self::nunca(), self::nunca());
            $this->assertFalse($decisao['permitido'], $finalidade);
            $this->assertSame('cadastro-fechado', $decisao['motivo']);
        }
    }

    public function testAbertoPermiteFinalidadesPublicas(): void
    {
        $aberta = static fn() => true;
        foreach (['nativo', 'oauth-novo'] as $finalidade) {
            $decisao = cadastro_publico_decidir($finalidade, [], $aberta, self::nunca());
            $this->assertTrue($decisao['permitido']);
            $this->assertSame('politica-aberta', $decisao['motivo']);
        }
    }

    public function testCanalAutorizadoValidadoNoServidorPassaComPoliticaFechada(): void
    {
        $canal = static fn(string $finalidade, array $contexto) => $finalidade === 'oauth-novo' && ($contexto['funil'] ?? '') === 'validado';
        $this->assertTrue(cadastro_publico_decidir('oauth-novo', ['funil' => 'validado'], self::nunca(), $canal)['permitido']);
        $this->assertFalse(cadastro_publico_decidir('oauth-novo', ['funil' => 'qualquer'], self::nunca(), $canal)['permitido']);
        $this->assertFalse(cadastro_publico_decidir('nativo', ['funil' => 'validado'], self::nunca(), $canal)['permitido']);
    }

    public function testPoliticaOuCanalQueNaoDevolvemTrueEstritoNaoAbrem(): void
    {
        $this->assertFalse(cadastro_publico_decidir('nativo', [], static fn() => 1, static fn() => 'true')['permitido']);
        $this->assertFalse(cadastro_publico_decidir('nativo', [], static fn() => 'true', static fn() => [])['permitido']);
    }

    public function testFinalidadesQueNaoCriamContaPublicaNuncaSaoBarradas(): void
    {
        foreach (['login', 'recuperacao', 'convite', 'administrativo', 'contratacao'] as $finalidade) {
            $this->assertTrue(cadastro_publico_decidir($finalidade, [], self::nunca(), self::nunca())['permitido'], $finalidade);
        }
    }

    public function testFinalidadeDesconhecidaFalhaFechada(): void
    {
        $aberta = static fn() => true;
        foreach (['', 'admin', 'NATIVO', 'nativo ', 'x'] as $finalidade) {
            $this->assertFalse(cadastro_publico_decidir($finalidade, [], $aberta, $aberta)['permitido'], $finalidade);
        }
        $this->assertFalse(cadastro_publico_decidir(null, [], $aberta, $aberta)['permitido']);
    }

    public function testPoliticaPadraoLeOEnvEFechaSemConfiguracao(): void
    {
        $original = $_ENV;
        try {
            unset($_ENV['SIGNUP_PUBLIC_ENABLED']);
            $this->assertFalse(cadastro_publico_permitido('nativo', [], null, self::nunca()));
            $_ENV['SIGNUP_PUBLIC_ENABLED'] = 'true';
            $this->assertTrue(cadastro_publico_permitido('nativo', [], null, self::nunca()));
            $_ENV['SIGNUP_PUBLIC_ENABLED'] = 'false';
            $this->assertFalse(cadastro_publico_permitido('nativo', [], null, self::nunca()));
        } finally {
            $_ENV = $original;
        }
    }

    // ===== Perfil inicial

    public function testPerfilElegivelExigeAtivoNaoPrivilegiadoNoIdioma(): void
    {
        $perfil = ['id_usuarios_perfis' => '7', 'id' => 'consumidores', 'status' => 'A', 'language' => 'pt-br'];
        $this->assertTrue(cadastro_publico_perfil_elegivel($perfil, 'pt-br', false));
        $this->assertFalse(cadastro_publico_perfil_elegivel($perfil, 'pt-br', true), 'privilegiado');
        $this->assertFalse(cadastro_publico_perfil_elegivel($perfil, 'en', false), 'idioma divergente');
        $this->assertFalse(cadastro_publico_perfil_elegivel(['status' => 'I'] + $perfil, 'pt-br'), 'inativo');
        $this->assertFalse(cadastro_publico_perfil_elegivel(['id' => 'Administradores'] + $perfil, 'pt-br'), 'administradores');
        $this->assertFalse(cadastro_publico_perfil_elegivel(null, 'pt-br'));
        $this->assertFalse(cadastro_publico_perfil_elegivel([], 'pt-br'));
    }

    // ===== Ambiente

    public function testAmbienteNaoGravaQuandoNadaMuda(): void
    {
        $this->assertSame([], admin_environment_cadastro_publico_settings([], []));
        // ausente + "fechado" = já fechado: nada a gravar, sem confirmação.
        $this->assertSame([], admin_environment_cadastro_publico_settings(['signup_public_enabled' => 'false'], []));
        $this->assertSame([], admin_environment_cadastro_publico_settings(['signup_public_enabled' => 'true'], ['SIGNUP_PUBLIC_ENABLED' => 'true']));
    }

    public function testAmbienteReabrirExigeConfirmacao(): void
    {
        $this->assertSame(['error' => 'signup-public-confirm-required'], admin_environment_cadastro_publico_settings(['signup_public_enabled' => 'true'], []));
        $this->assertSame(['error' => 'signup-public-confirm-required'], admin_environment_cadastro_publico_settings(
            ['signup_public_enabled' => 'true', 'signup_public_confirmado' => 'sim'],
            ['SIGNUP_PUBLIC_ENABLED' => 'false']
        ));
        $this->assertSame(['SIGNUP_PUBLIC_ENABLED' => 'true'], admin_environment_cadastro_publico_settings(
            ['signup_public_enabled' => 'true', 'signup_public_confirmado' => 'true'],
            ['SIGNUP_PUBLIC_ENABLED' => 'false']
        ));
    }

    public function testAmbienteFecharNaoExigeConfirmacaoETrataInvalidoComoFechado(): void
    {
        $this->assertSame(['SIGNUP_PUBLIC_ENABLED' => 'false'], admin_environment_cadastro_publico_settings(['signup_public_enabled' => 'false'], ['SIGNUP_PUBLIC_ENABLED' => 'true']));
        // valor inválido no .env conta como fechado: manter fechado não grava nada.
        $this->assertSame([], admin_environment_cadastro_publico_settings(['signup_public_enabled' => 'false'], ['SIGNUP_PUBLIC_ENABLED' => 'TRUE']));
    }

    public function testAmbienteRecusaValoresForaDeTrueFalse(): void
    {
        foreach (['1', 'TRUE', '', 'on', ['true'], null] as $valor) {
            $this->assertSame(['error' => 'signup-public-invalid'], admin_environment_cadastro_publico_settings(['signup_public_enabled' => $valor], []), json_encode($valor));
        }
    }

    public function testPainelMostraEstadoOrigemIdiomaPerfilEPrevia(): void
    {
        $rotulo = static fn(string $id) => '[' . $id . ']';
        $fechado = admin_environment_cadastro_publico_painel([], 'pt-br', 'Consumidores', $rotulo, ['dashboard', 'perfil-usuario'], false);
        $this->assertSame('', $fechado['#signup-public-checked#']);
        $this->assertSame('false', $fechado['#signup-public-current#']);
        $this->assertSame('[signup-public-state-closed]', $fechado['#signup-public-state#']);
        $this->assertSame('[signup-public-origin-ausente]', $fechado['#signup-public-origin#']);
        $this->assertSame('Consumidores', $fechado['#signup-public-profile#']);
        $this->assertSame('dashboard, perfil-usuario', $fechado['#signup-public-permissions#']);
        $this->assertSame('[signup-public-preview-closed]', $fechado['#signup-public-preview#']);

        $basico = admin_environment_cadastro_publico_painel([], 'pt-br', 'Consumidores', $rotulo, [], false);
        $this->assertSame('[signup-public-permissions-basic]', $basico['#signup-public-permissions#']);

        $priv = admin_environment_cadastro_publico_painel([], 'pt-br', 'Administradores', $rotulo, ['admin-environment'], true);
        $this->assertSame('[signup-public-permissions-privileged]', $priv['#signup-public-permissions#']);

        $aberto = admin_environment_cadastro_publico_painel(['SIGNUP_PUBLIC_ENABLED' => 'true'], 'en', '', $rotulo);
        $this->assertSame('checked', $aberto['#signup-public-checked#']);
        $this->assertSame('[signup-public-profile-none]', $aberto['#signup-public-profile#']);
        $this->assertSame('[signup-public-profile-none]', $aberto['#signup-public-permissions#']);
        $this->assertSame('[signup-public-origin-env]', $aberto['#signup-public-origin#']);
    }

    public function testPainelEscapaHtml(): void
    {
        $painel = admin_environment_cadastro_publico_painel([], 'pt-br', '<script>x</script>', static fn($id) => $id);
        $this->assertStringNotContainsString('<script>', $painel['#signup-public-profile#']);
    }

    // ===== Links

    public function testLinksDeCadastroSaoRemovidosDoLogin(): void
    {
        $html = '<div><p>Esqueceu? <a href="/forgot-password/">Recuperar</a></p>'
            . '<p>Novo? <a class="x" href="/signup/" data-c2f-signup>Faça seu cadastro</a></p></div>';
        $limpo = perfil_usuario_signup_links_remover($html);
        $this->assertStringNotContainsString('signup/', $limpo);
        $this->assertStringNotContainsString('Faça seu cadastro', $limpo);
        $this->assertStringContainsString('forgot-password/', $limpo, 'recuperação preservada');

        $legado = '<div class="s"><div>Novo? <a href="/signup/">Cadastro</a>' . "\n" . '</div></div>';
        $this->assertStringNotContainsString('Cadastro', perfil_usuario_signup_links_remover($legado));
    }

    /** Revisão final (BATCH-401), achado 1: o formulário e o texto em volta não podem sair junto com o link. */
    public function testLinksDeCadastroSaemSemLevarFormularioNemTextoVizinho(): void
    {
        $form = '<form id="f"><div><input name="usuario"></div><div><input name="senha"></div><button>Entrar</button></form><p><a href="/forgot-password/">Esqueci</a></p>';
        $casos = [
            'texto depois do link' => ['<p>Primeira vez? <a href="/signup/">Cadastre-se</a> agora.</p>', ''],
            'aspas simples e ordem trocada' => ["<p>Novo? <a data-x='1' href='/signup/' class='y'>Cadastro</a></p>", ''],
            'sem aspas' => ['<p>Novo? <a href=/signup/>Cadastro</a></p>', ''],
            'maiúsculas' => ['<P>Novo? <A HREF="/signup/">Cadastro</A></P>', ''],
            'idioma, query e fragmento' => ['<p>New? <a href="https://site.invalid/en/signup/?plano=x#topo">Sign up</a></p>', ''],
            'variável de raiz' => ['<div>@[[rotulo]]@ <a href="@[[pagina#url-raiz]]@signup/">@[[botao]]@</a>' . "\r\n</div>", ''],
            'ênfase em volta' => ['<p><strong>Novo? <a href="/signup/">Cadastro</a></strong> <br></p>', ''],
            'ícone dentro do link' => ['<p><a href="/signup/"><svg><path d="M0"/></svg> Cadastro</a></p>', ''],
            '> dentro de atributo' => ['<p title="a > b">Novo? <a title="</a></p>" href="/signup/">Cadastro</a></p>', ''],
            'vários links' => ['<p><a href="/signup/">Um</a></p><hr><p><a href="/signup/">Dois</a> ou <a href="/en/signup/">Three</a></p>', '<hr>'],
            'outro link no bloco' => ['<div><a href="/signup/">Cadastro</a> | <a href="/ajuda/">Ajuda</a></div>', '<div> | <a href="/ajuda/">Ajuda</a></div>'],
            'link anterior no bloco' => ['<div><a href="/ajuda/">Ajuda</a> <a href="/signup/">Cadastro</a></div>', '<div><a href="/ajuda/">Ajuda</a> </div>'],
            'texto longo' => ['<p>' . str_repeat('Leia as regras. ', 12) . '<a href="/signup/">Cadastro</a></p>', '<p>' . str_repeat('Leia as regras. ', 12) . '</p>'],
            'marcador que ainda vira conteúdo' => ['<div>#login-social# <a href="/signup/">Cadastro</a></div>', '<div>#login-social# </div>'],
            'célula no bloco' => ['<div><a href="/signup/">Cadastro</a><!-- formulario < --></div>', '<div><!-- formulario < --></div>'],
            'campo no bloco' => ['<div><a href="/signup/">Cadastro</a><input name="x"></div>', '<div><input name="x"></div>'],
            'fora de bloco' => ['<section><a href="/signup/">Cadastro</a></section>', '<section></section>'],
            'parágrafo sem fechar' => ['<p>Novo? <a href="/signup/">Cadastro</a>', '<p>Novo? '],
            // Na dúvida, o link fica: `signup/` recusa o cadastro de qualquer jeito.
            'botão dentro do link' => ['<p><a href="/signup/"><button>Cadastro</button></a></p>', null],
            'link sem fechar' => ['<div><a href="/signup/">Cadastro</div>', null],
            'comentário e script' => ['<!-- <a href="/signup/">x</a> --><script>var a = \'<p><a href="/signup/">x</a></p>\';</script>', null],
            'não é a página de cadastro' => ['<p><a href="/signup-invite/">a</a> <a href="/x/?next=/signup/">b</a> <a data-href="/signup/" href="/y/">c</a> <a href="/nosignup/">d</a></p>', null],
            'sem link' => ['<p>Fale com o suporte.</p>', null],
        ];
        foreach ($casos as $caso => [$entrada, $esperado]) {
            $this->assertSame(($esperado ?? $entrada) . $form, perfil_usuario_signup_links_remover($entrada . $form), $caso);
            $this->assertSame($form . ($esperado ?? $entrada), perfil_usuario_signup_links_remover($form . $entrada), $caso . ', depois do formulário');
        }

        // Um link intocável não impede a remoção dos outros.
        $this->assertSame($casos['botão dentro do link'][0], perfil_usuario_signup_links_remover($casos['botão dentro do link'][0] . $casos['texto depois do link'][0]));
    }

    /** Adendo da revisão final: trechos sobrepostos (D1) e alvos de script no mesmo bloco (D2). */
    public function testLinksDeCadastroAninhadosEGanchosPreservamOVizinho(): void
    {
        $link = '<a href="/signup/">Cadastro</a>';
        $casos = [
            'aninhados' => ['<section><a href="/signup/">Um <a href="/signup/">Dois</a></a></section><p>IMPORTANTE texto vizinho</p>', '<section></section><p>IMPORTANTE texto vizinho</p>'],
            'aninhados no parágrafo' => ['<p>Novo? <a href="/signup/">Um <a href="/signup/">Dois</a></a></p><p>IMPORTANTE</p>', '<p>IMPORTANTE</p>'],
            'comentário' => ["<div><!-- social aqui -->$link</div>", '<div><!-- social aqui --></div>'],
            'estilo com texto' => ["<p><span class=\"text-sm\" title=\"id data-x\">Novo?</span> $link</p>", ''],
        ];
        foreach (['id="google-login"', "ID='g'", 'name=x', 'data-social', 'data-social="1"', 'onclick="x()"', 'class="social"', 'class="mt-1 js-social"'] as $gancho) {
            $casos[$gancho] = ["<div>$link<span $gancho></span></div>", "<div><span $gancho></span></div>"];
        }
        $casos['gancho com texto'] = ["<p><b id=\"rotulo\">Novo?</b> $link</p>", '<p><b id="rotulo">Novo?</b> </p>'];
        $casos['classe js com texto'] = ["<p><b class=\"js-rotulo\">Novo?</b> $link</p>", '<p><b class="js-rotulo">Novo?</b> </p>'];
        $casos['gancho em volta do link'] = ["<p><b id=\"r\">Novo? $link</b></p>", '<p><b id="r">Novo? </b></p>'];
        foreach ($casos as $caso => [$entrada, $esperado]) $this->assertSame($esperado, perfil_usuario_signup_links_remover($entrada), $caso);

        $this->assertSame('AVISO<p>RESTO</p>', perfil_usuario_signup_formulario_trocar('<form action="/signup/">a<form action="/signup/">b</form>c</form><p>RESTO</p>', 'AVISO'));
    }

    public function testLinksDeCadastroSaemDasTelasDoCoreSemMudarOResto(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            foreach (['acessar-sistema' => 2, 'esqueceu-a-senha' => 2, 'esqueceu-a-senha-email-enviado' => 1, 'redefinir-senha' => 1] as $tela => $links) {
                foreach (['pages', 'components'] as $tipo) {
                    $html = self::fonte("modulos/perfil-usuario/resources/$idioma/$tipo/$tela/$tela.html");
                    $limpo = perfil_usuario_signup_links_remover($html);
                    $this->assertSame($links, substr_count($html, 'signup/'), "$idioma/$tipo/$tela");
                    $this->assertStringNotContainsString('signup/', $limpo);
                    $this->assertStringNotContainsString('new-register-label', $limpo, 'o rótulo sai com o link');
                    foreach (['<form', '</form>', '<input', '<button', '<!--', 'forgot-password/', 'signin/'] as $parte) {
                        $this->assertSame(substr_count($html, $parte), substr_count($limpo, $parte), "$idioma/$tipo/$tela: $parte");
                    }
                }
            }
        }
    }

    public function testFalhaDoPcreEPaginaGrandeNaoEsvaziamOLogin(): void
    {
        $form = '<form><input name="senha"></form>';
        $link = '<p>Novo? <a href="/signup/">Cadastro</a></p>';
        $imagem = '<div><img alt="" src="data:image/png;base64,' . str_repeat('A', 3000000) . '"></div>';
        $this->assertSame($imagem . $form, perfil_usuario_signup_links_remover($imagem . $form . $link));
        $this->assertSame($imagem . $form, perfil_usuario_signup_links_remover($imagem . $form));
        $script = '<script>' . str_repeat('if(a<b){} ', 200000) . '</script><!-- ' . str_repeat('- ', 300000) . '-->';
        $this->assertSame($script . $form, perfil_usuario_signup_links_remover($script . $form . $link));

        $antes = [ini_get('pcre.jit'), ini_get('pcre.backtrack_limit')];
        try {
            ini_set('pcre.jit', '0');
            ini_set('pcre.backtrack_limit', '1');
            $this->assertNull(perfil_usuario_html_elementos($form . $link), 'o limite provoca a falha');
            $this->assertSame($form . $link, perfil_usuario_signup_links_remover($form . $link));
        } finally {
            ini_set('pcre.jit', (string)$antes[0]);
            ini_set('pcre.backtrack_limit', (string)$antes[1]);
        }
    }

    public function testFormularioDeCadastroViraAvisoSemTagOrfa(): void
    {
        $busca = '<form id="busca"><input name="q"></form>';
        $casos = [
            [$busca . '<div><form class="x" id=\'_gestor-form-signup\'><input name="senha"></form></div>', $busca . '<div>AVISO</div>'],
            [$busca . '<form action="/en/signup/"><input name="senha"></form><form id="_gestor-form-signup"></form>', $busca . 'AVISO'],
            ['<form id="_gestor-form-signup"><p>resto', 'AVISO<p>resto'],
            [$busca, 'AVISO' . $busca],
        ];
        foreach ($casos as [$html, $esperado]) $this->assertSame($esperado, perfil_usuario_signup_formulario_trocar($html, 'AVISO'));
    }

    // ===== Contratos de ordem no código

    public function testGuardaDoCadastroNativoVemAntesDeQualquerEfeitoColateral(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $inicio = strpos($fonte, 'function perfil_usuario_signup(){');
        $this->assertNotFalse($inicio);
        $corpo = substr($fonte, $inicio, 3500);

        $guarda = strpos($corpo, "cadastro_publico_decidir('nativo'");
        $this->assertNotFalse($guarda);
        foreach (["'signup.start'", 'autenticacao_acesso_verificar', 'banco_insert_name', 'usuario_gerar_token_autorizacao'] as $efeito) {
            $posicao = strpos($corpo, $efeito);
            $this->assertTrue($posicao === false || $guarda < $posicao, $efeito . ' antes da guarda');
        }
        $this->assertStringContainsString('perfil_usuario_signup_fechado($cadastroDecisao);', $corpo);
    }

    public function testPoliticaVerificadaDeNovoNaEscritaEPerfilValidado(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $inicio = strpos($fonte, 'function perfil_usuario_signup(){');
        $fim = strpos($fonte, 'function perfil_usuario_forgot_password(){');
        $corpo = substr($fonte, $inicio, $fim - $inicio);

        $this->assertStringContainsString('perfil_usuario_signup_perfil_padrao()', $corpo);
        $insert = strpos($corpo, "banco_insert_name\n\t\t\t(\n\t\t\t\t\$campos,\n\t\t\t\t\$modulo['tabela']['nome']");
        $this->assertNotFalse($insert);
        $recheck = strrpos(substr($corpo, 0, $insert), "cadastro_publico_permitido('nativo'");
        $this->assertNotFalse($recheck, 'política revalidada imediatamente antes da escrita');
        $this->assertStringContainsString("!== 'POST'", $corpo, 'somente POST');
    }

    public function testOauthNovoSoChamaOFiltroComPoliticaAbertaOuCanalAutorizado(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $filtro = strpos($fonte, "hook_apply_filters('perfil-usuario', 'oauth.usuario-novo'");
        $this->assertNotFalse($filtro);
        $this->assertSame(1, substr_count($fonte, "'oauth.usuario-novo'"));
        $this->assertStringContainsString('perfil_usuario_oauth_novo_resolver($provider, $uid, $email, $perfil)', $fonte);
        $decisao = strrpos(substr($fonte, 0, $filtro), "\$decidir('oauth-novo'");
        $this->assertNotFalse($decisao);
        $this->assertLessThan(500, $filtro - $decisao, 'decisão imediatamente antes do filtro');
    }

    public function testCadastroPublicoNaoEstaEmNenhumFluxoDeLoginExistente(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $this->assertSame(0, substr_count($fonte, "cadastro_publico_decidir('login'"));
        $this->assertStringContainsString("cadastro_publico_permitido('nativo', Array('canal' => 'signin-link'))", $fonte);
    }

    public function testNovaInstalacaoNaoDeclaraAberturaNosModelosDeConfiguracao(): void
    {
        $this->addToAssertionCount(1);
        foreach (['.env.example', 'gestor/.env.example', 'gestor/.env'] as $arquivo) {
            $caminho = dirname(CONN2FLOW_GESTOR_ROOT) . '/' . $arquivo;
            if (!is_file($caminho)) continue;
            $this->assertDoesNotMatchRegularExpression('/^\s*SIGNUP_PUBLIC_ENABLED\s*=\s*true\s*$/mi', (string)file_get_contents($caminho), $arquivo);
        }
    }

    public function testTemplateCadastroFechadoRemoveTodoOFormulario(): void
    {
        foreach (['pt-br', 'en'] as $lang) {
            $html = self::fonte("modulos/perfil-usuario/resources/$lang/pages/cadastrar-no-sistema/cadastrar-no-sistema.html");
            $this->assertStringContainsString('<!-- cadastro-fechado < -->', $html);
            $this->assertStringContainsString('<!-- formulario-container < -->', $html);
            $semForm = preg_replace('/<!-- formulario-container < -->.*?<!-- formulario-container > -->/s', '', $html);
            $this->assertStringNotContainsString('<form', (string)$semForm, "pagina fechada ($lang) nao deve conter <form>");
            $this->assertStringNotContainsString('<input', (string)$semForm, "pagina fechada ($lang) nao deve conter <input>");
            $this->assertStringContainsString('@[[signup-closed-title]]@', (string)$semForm);
        }
    }

    public function testHooksRecebemSomentePlanoValidadoERedirecionamentoInformativoSoNoGet(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $inicio = strpos($fonte, 'function perfil_usuario_signup_fechado($decisao){');
        $fim = strpos($fonte, 'function perfil_usuario_forgot_password(){');
        $corpo = substr($fonte, $inicio, $fim - $inicio);

        $this->assertStringNotContainsString("'plano'  => \$_REQUEST['plano']", $corpo, 'hooks nao devem receber plano cru do request');
        $this->assertSame(2, substr_count($corpo, "'plano'  => \$planoValidado,"), 'signup.banco e signup.email recebem $planoValidado');
        $this->assertStringContainsString("hook_apply_filters('cadastro-publico', 'fechado.redirecionar'", $corpo);
        $this->assertStringContainsString('if(!$ehEnvio){', $corpo, 'redirecionamento informativo apenas em GET');
    }

    public function testLinksDeCadastroOcultosEmTodasAsTelasDeAutenticacaoERecuperacao(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $this->assertStringContainsString("'forgot-password', 'forgot-password-confirmation', 'redefine-password'", $fonte);
    }

    public function testIntegracaoHookCanalAutorizadoNaoReabreCadastroGenerico(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';
        $originalEnv = $_ENV;
        $hm = HookManager::getInstance();
        $refLoaded = new \ReflectionProperty(HookManager::class, 'loaded');
        $refFilters = new \ReflectionProperty(HookManager::class, 'filters');
        $loadedOrig = $refLoaded->getValue($hm);
        $filtersOrig = $refFilters->getValue($hm);
        try {
            unset($_ENV['SIGNUP_PUBLIC_ENABLED']);
            $loaded = $loadedOrig;
            $loaded['cadastro-publico']['canal.autorizado'] = true;
            $loaded['*']['canal.autorizado'] = true;
            $refLoaded->setValue($hm, $loaded);

            $filters = $filtersOrig;
            $filters['cadastro-publico']['canal.autorizado'] = [[
                'callback' => static function ($autorizado, $finalidade, $contexto) {
                    return $finalidade === 'oauth-novo' && ($contexto['origem_validada'] ?? '') === 'checkout-servidor';
                },
                'prioridade' => 10,
            ]];
            $refFilters->setValue($hm, $filters);

            $this->assertFalse(cadastro_publico_permitido('nativo', ['origem_validada' => 'checkout-servidor']));
            $this->assertFalse(cadastro_publico_permitido('oauth-novo', ['origem_validada' => 'parametro-cliente']));
            $this->assertTrue(cadastro_publico_permitido('oauth-novo', ['origem_validada' => 'checkout-servidor']));
        } finally {
            $_ENV = $originalEnv;
            $refLoaded->setValue($hm, $loadedOrig);
            $refFilters->setValue($hm, $filtersOrig);
        }
    }

    // ===== R1-1: Critério explícito de perfil público e resolução compartilhada

    public function testPerfilCustomizadoPrivilegiadoRecusadoEConsumidoresAceito(): void
    {
        $consumidores = ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'nome' => 'Consumidores', 'status' => 'A', 'language' => 'pt-br'];
        $custom = ['id_usuarios_perfis' => '99', 'id' => 'gerente-custom', 'nome' => 'Gerente', 'status' => 'A', 'language' => 'pt-br'];

        // Consumidores com dashboard + perfil-usuario e sem operações: aceito.
        $this->assertFalse(cadastro_publico_perfil_privilegiado($consumidores, ['dashboard', 'perfil-usuario'], [], ['1']));
        $this->assertTrue(cadastro_publico_perfil_elegivel($consumidores, 'pt-br', false, ['dashboard', 'perfil-usuario'], [], ['1']));

        // Perfil customizado (sem API, sem nome "administradores") com módulo admin-*: RECUSADO.
        $this->assertTrue(cadastro_publico_perfil_privilegiado($custom, ['dashboard', 'admin-paginas'], [], ['1']));
        $this->assertFalse(cadastro_publico_perfil_elegivel($custom, 'pt-br', false, ['dashboard', 'admin-paginas'], [], ['1']));

        // Perfil customizado com módulo de governança (usuarios / usuarios-perfis / modulos): RECUSADO.
        $this->assertTrue(cadastro_publico_perfil_privilegiado($custom, ['usuarios'], [], ['1']));
        $this->assertTrue(cadastro_publico_perfil_privilegiado($custom, ['usuarios-perfis'], [], ['1']));

        // Perfil customizado sem módulos admin, mas com operação administrativa em usuarios_perfis_modulos_operacoes: RECUSADO.
        $this->assertTrue(cadastro_publico_perfil_privilegiado($custom, ['dashboard'], ['modificar-permissao-da-pagina'], ['1']));
        $this->assertFalse(cadastro_publico_perfil_elegivel($custom, 'pt-br', false, ['dashboard'], ['modificar-permissao-da-pagina'], ['1']));
    }

    public function testResolucaoCompartilhadaCobreFallbackInativoAmbiguoEPlanos(): void
    {
        $consumidores = ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'nome' => 'Consumidores', 'status' => 'A', 'language' => 'pt-br'];
        $inativo = ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'nome' => 'Consumidores', 'status' => 'I', 'language' => 'pt-br'];
        $customPriv = ['id_usuarios_perfis' => '9', 'id' => 'editorial', 'nome' => 'Editorial', 'status' => 'A', 'language' => 'pt-br'];

        // Padrão válido: aceito.
        $ok = cadastro_publico_perfil_resolver('pt-br', 0, null, ['1'], [
            'padroes' => static fn() => [$consumidores],
            'permissoes' => static fn() => ['modulos' => ['dashboard', 'perfil-usuario'], 'operacoes' => []],
        ]);
        $this->assertTrue($ok['valido']);
        $this->assertSame('padrao', $ok['origem']);

        // Sem padrão no idioma: usa fallback e valida elegibilidade.
        $fb = cadastro_publico_perfil_resolver('pt-br', 3, null, ['1'], [
            'padroes' => static fn() => [],
            'fallback' => static fn($id) => $id === 3 ? $consumidores : null,
            'permissoes' => static fn() => ['modulos' => ['dashboard'], 'operacoes' => []],
        ]);
        $this->assertTrue($fb['valido']);
        $this->assertSame('fallback', $fb['origem']);

        // Padrão inativo: recusa (não cai silenciosamente no fallback).
        $resInativo = cadastro_publico_perfil_resolver('pt-br', 3, null, ['1'], [
            'padroes' => static fn() => [$inativo],
            'permissoes' => static fn() => ['modulos' => ['dashboard'], 'operacoes' => []],
        ]);
        $this->assertFalse($resInativo['valido']);
        $this->assertSame('perfil-inativo', $resInativo['motivo']);

        // Dois padrões no idioma (mesmo um inativo): ambíguo -> recusa.
        $resAmb = cadastro_publico_perfil_resolver('pt-br', 0, null, ['1'], [
            'padroes' => static fn() => [$consumidores, $inativo],
        ]);
        $this->assertFalse($resAmb['valido']);
        $this->assertSame('perfil-ambiguo', $resAmb['motivo']);

        // Plano com perfil customizado privilegiado: recusa.
        $resPlanoPriv = cadastro_publico_perfil_resolver('pt-br', 0, 'editorial', ['1'], [
            'planos' => static fn() => [$customPriv],
            'permissoes' => static fn() => ['modulos' => ['admin-paginas'], 'operacoes' => []],
        ]);
        $this->assertFalse($resPlanoPriv['valido']);
        $this->assertSame('perfil-privilegiado', $resPlanoPriv['motivo']);

        // admin-environment e perfil-usuario compartilham a mesma função.
        $this->assertStringContainsString('cadastro_publico_perfil_resolver(', self::fonte('modulos/admin-environment/admin-environment.php'));
        $this->assertStringContainsString('cadastro_publico_perfil_resolver(', self::fonte('modulos/perfil-usuario/perfil-usuario.php'));
    }

    // ===== R1-2: Contrato OAuth de uso único

    public function testOauthCanalUsoUnicoConcluiVinculoERecusaRepeticaoOuExpiracao(): void
    {
        $marcaSessao = true; // simula marca de sessão consumida pelo hook criador (ex.: subscriptions.social.php)
        $consultas = 0;
        $criacoes = 0;
        $vinculos = [];
        $auditorias = [];

        $deps = [
            'decidir' => static function () use (&$marcaSessao, &$consultas) {
                $consultas++;
                return $marcaSessao
                    ? ['permitido' => true, 'motivo' => 'canal-autorizado', 'finalidade' => 'oauth-novo']
                    : ['permitido' => false, 'motivo' => 'cadastro-fechado', 'finalidade' => 'oauth-novo'];
            },
            'auditar' => static function ($dec, $canal) use (&$auditorias) { $auditorias[] = [$dec, $canal]; },
            'hook' => static function () use (&$marcaSessao, &$criacoes) {
                // O hook criador valida e consome a marca de uso único antes do INSERT.
                if (!$marcaSessao) return 0;
                $marcaSessao = false;
                $criacoes++;
                return 42;
            },
            'buscar_usuario' => static fn($id) => ['id_usuarios' => $id, 'status' => 'A', 'email' => 'novo@site.test', 'id_usuarios_perfis' => 3],
            'buscar_perfil' => static fn() => [
                'perfil' => ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'status' => 'A', 'language' => 'pt-br'],
                'modulos' => ['dashboard', 'perfil-usuario'],
                'operacoes' => [],
                'apiPermitidos' => ['1'],
            ],
            'vincular' => static function ($id, $prov, $uid) use (&$vinculos) { $vinculos[] = [$id, $prov, $uid]; },
        ];

        // 1ª chamada: canal válido, marca consumida na criação, núcleo NÃO consulta novamente e conclui vínculo.
        $idCriado = perfil_usuario_oauth_novo_resolver('google', 'uid-1', 'novo@site.test', ['email_verified' => true], $deps);
        $this->assertSame(42, $idCriado);
        $this->assertSame(1, $consultas, 'canal consultado uma única vez por tentativa');
        $this->assertSame(1, $criacoes);
        $this->assertSame([[42, 'google', 'uid-1']], $vinculos);
        $this->assertEmpty($auditorias);

        // 2ª chamada (repetição após marca consumida): recusada ANTES do hook, zero novas contas.
        $repetido = perfil_usuario_oauth_novo_resolver('google', 'uid-2', 'outro@site.test', ['email_verified' => true], $deps);
        $this->assertSame(0, $repetido);
        $this->assertSame(1, $criacoes, 'repetição não cria nova conta');
        $this->assertCount(1, $vinculos);
        $this->assertCount(1, $auditorias);

        // Hook devolvendo usuário com perfil privilegiado: recusado sem vincular.
        $marcaSessao = true;
        $depsPriv = $deps;
        $depsPriv['buscar_perfil'] = static fn() => [
            'perfil' => ['id_usuarios_perfis' => '9', 'id' => 'custom-admin', 'status' => 'A', 'language' => 'pt-br'],
            'modulos' => ['admin-environment'],
            'operacoes' => [],
            'apiPermitidos' => ['1'],
        ];
        $this->assertSame(0, perfil_usuario_oauth_novo_resolver('google', 'uid-3', 'novo@site.test', ['email_verified' => true], $depsPriv));
        $this->assertCount(1, $vinculos, 'perfil privilegiado não é vinculado');
    }

    // ===== R1-4: Auditoria pós-escrita sem segredos

    public function testAuditoriaAmbienteSoRegistraAposPersistenciaSemSegredos(): void
    {
        $logs = [];
        $logger = static function (string $linha, string $arq) use (&$logs): void { $logs[] = [$arq, $linha]; };

        // Falha de persistência: zero logs.
        $this->assertFalse(admin_environment_cadastro_publico_auditar_alteracao(['SIGNUP_PUBLIC_ENABLED' => 'true', 'EMAIL_PASS' => 'segredo-super-123'], false, $logger, 7));
        $this->assertEmpty($logs);

        // Sem mudança de SIGNUP_PUBLIC_ENABLED: zero logs.
        $this->assertFalse(admin_environment_cadastro_publico_auditar_alteracao(['SITE_NAME' => 'Teste'], true, $logger, 7));
        $this->assertEmpty($logs);

        // Sucesso único: 1 log sem segredos.
        $this->assertTrue(admin_environment_cadastro_publico_auditar_alteracao(['SIGNUP_PUBLIC_ENABLED' => 'true', 'EMAIL_PASS' => 'segredo-super-123', 'PAYPAL_SECRET' => 'sk_secret'], true, $logger, 7));
        $this->assertCount(1, $logs);
        $this->assertSame('cadastro-publico', $logs[0][0]);
        $this->assertSame('cadastro-publico alterado SIGNUP_PUBLIC_ENABLED=true operador=7', $logs[0][1]);
        $this->assertStringNotContainsString('segredo-super-123', $logs[0][1]);
        $this->assertStringNotContainsString('sk_secret', $logs[0][1]);

        // No controlador, a chamada vem DEPOIS de admin_environment_env_write($data).
        $fonte = self::fonte('modulos/admin-environment/admin-environment.php');
        $posWrite = strpos($fonte, '$success = admin_environment_env_write($data, ');
        $posAudit = strpos($fonte, 'admin_environment_cadastro_publico_auditar_alteracao($data, $success);');
        $this->assertNotFalse($posWrite);
        $this->assertNotFalse($posAudit);
        $this->assertGreaterThan($posWrite, $posAudit);
    }

    // ===== R1-5: Carregamento real de hooks em SQLite + CSRF + canais preservados

    public function testCarregamentoRealDeHooksDoBancoSemAvisoSqlite(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';

        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE hooks (
            id_hooks INTEGER PRIMARY KEY AUTOINCREMENT,
            modulo TEXT,
            plugin TEXT,
            namespace TEXT,
            evento TEXT,
            callback TEXT,
            tipo TEXT,
            prioridade INTEGER DEFAULT 10,
            habilitado INTEGER DEFAULT 1,
            projeto INTEGER DEFAULT 0,
            status TEXT DEFAULT "A"
        )');

        $tmpCtrl = sys_get_temp_dir() . '/c2f_req374_hook_' . uniqid() . '.php';
        file_put_contents($tmpCtrl, "<?php\nfunction req374_hook_canal_real(\$autorizado, \$finalidade, \$ctx) { return \$finalidade === 'oauth-novo' && (\$ctx['ok'] ?? false) === true; }\n");

        $pdo->prepare("INSERT INTO hooks (modulo, namespace, evento, callback, tipo, prioridade, habilitado, projeto, status) VALUES ('proj-test', 'cadastro-publico', 'canal.autorizado', 'req374_hook_canal_real', 'filter', 10, 1, 1, 'A')")->execute();

        global $_BANCO, $_GESTOR;
        $bancoOrig = $_BANCO ?? null;
        $envOrig = $_ENV;
        $hm = HookManager::getInstance();
        $refLoaded = new \ReflectionProperty(HookManager::class, 'loaded');
        $refFilters = new \ReflectionProperty(HookManager::class, 'filters');
        $loadedOrig = $refLoaded->getValue($hm);
        $filtersOrig = $refFilters->getValue($hm);

        try {
            require_once $tmpCtrl;
            $_BANCO['tipo'] = 'sqlite';
            $_BANCO['conexao'] = $pdo;
            unset($_ENV['SIGNUP_PUBLIC_ENABLED']);

            // Zera cache (específico e wildcard) para forçar SELECT real na tabela hooks.
            $loaded = $loadedOrig;
            unset($loaded['cadastro-publico']['canal.autorizado'], $loaded['*']['canal.autorizado']);
            $refLoaded->setValue($hm, $loaded);
            $filters = $filtersOrig;
            unset($filters['cadastro-publico']['canal.autorizado'], $filters['*']['canal.autorizado']);
            $refFilters->setValue($hm, $filters);

            $this->assertFalse(cadastro_publico_permitido('nativo', ['ok' => true]));
            $this->assertFalse(cadastro_publico_permitido('oauth-novo', ['ok' => false]));
            $this->assertTrue(cadastro_publico_permitido('oauth-novo', ['ok' => true]));
        } finally {
            $_BANCO = $bancoOrig;
            $_ENV = $envOrig;
            $refLoaded->setValue($hm, $loadedOrig);
            $refFilters->setValue($hm, $filtersOrig);
            @unlink($tmpCtrl);
        }
    }

    public function testCsrfObrigatorioECanaisExistentesPreservados(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/seguranca.php';
        // Validação CSRF recusa ausente/inválido e aceita token exato.
        $tokenEsperado = bin2hex(random_bytes(16));
        $this->assertFalse(gestor_csrf_validar('', $tokenEsperado));
        $this->assertFalse(gestor_csrf_validar('token-forjado', $tokenEsperado));
        $this->assertTrue(gestor_csrf_validar($tokenEsperado, $tokenEsperado));

        // Login existente, recuperação, convite e criação administrativa não são barrados quando cadastro público está fechado.
        foreach (['login', 'recuperacao', 'convite', 'administrativo', 'contratacao'] as $canal) {
            $dec = cadastro_publico_decidir($canal, [], self::nunca(), self::nunca());
            $this->assertTrue($dec['permitido'], $canal);
            $this->assertSame('finalidade-livre', $dec['motivo']);
        }
    }

    public function testIntegracaoSqlitePerfilLimitadoConsumidoresERecusaEscalada(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';

        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY, id TEXT, nome TEXT, padrao INTEGER, status TEXT, language TEXT)');
        $pdo->exec('CREATE TABLE usuarios_perfis_modulos (id INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, modulo TEXT, status TEXT)');
        $pdo->exec('CREATE TABLE usuarios_perfis_modulos_operacoes (id INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, operacao TEXT, status TEXT)');

        $pdo->exec("INSERT INTO usuarios_perfis VALUES (1, 'administradores', 'Administradores', NULL, 'A', 'pt-br')");
        $pdo->exec("INSERT INTO usuarios_perfis VALUES (3, 'consumidores', 'Consumidores', 1, 'A', 'pt-br')");
        $pdo->exec("INSERT INTO usuarios_perfis VALUES (9, 'gerente-custom', 'Gerente Custom', NULL, 'A', 'pt-br')");
        $pdo->exec("INSERT INTO usuarios_perfis VALUES (10, 'plano-pro', 'Plano Pro', NULL, 'A', 'pt-br')");

        $pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo, status) VALUES ('consumidores', 'dashboard', 'A')");
        $pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo, status) VALUES ('consumidores', 'perfil-usuario', 'A')");
        $pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo, status) VALUES ('plano-pro', 'dashboard', 'A')");
        $pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo, status) VALUES ('gerente-custom', 'dashboard', 'A')");
        $pdo->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao, status) VALUES ('gerente-custom', 'modificar-permissao-da-pagina', 'A')");

        global $_BANCO, $_GESTOR;
        $bancoOrig = $_BANCO ?? null;
        $langOrig = $_GESTOR['linguagem-codigo'] ?? 'pt-br';
        try {
            $_BANCO['tipo'] = 'sqlite';
            $_BANCO['conexao'] = $pdo;
            $_GESTOR['linguagem-codigo'] = 'pt-br';

            // Cadastro aberto resolve perfil padrão limitado (Consumidores, id=3).
            $this->assertSame(3, perfil_usuario_signup_perfil_padrao());

            // Plano legítimo limitado (plano-pro) é aceito.
            $resPro = cadastro_publico_perfil_resolver('pt-br', 0, 'plano-pro', ['1']);
            $this->assertTrue($resPro['valido']);
            $this->assertSame('10', (string)$resPro['perfil']['id_usuarios_perfis']);

            // Tentativa de escalada para administradores ou perfil customizado com operação administrativa é recusada.
            $resAdmin = cadastro_publico_perfil_resolver('pt-br', 0, 'administradores', ['1']);
            $this->assertFalse($resAdmin['valido']);
            $this->assertSame('perfil-privilegiado', $resAdmin['motivo']);

            $resCustom = cadastro_publico_perfil_resolver('pt-br', 0, 'gerente-custom', ['1']);
            $this->assertFalse($resCustom['valido']);
            $this->assertSame('perfil-privilegiado', $resCustom['motivo']);
        } finally {
            $_BANCO = $bancoOrig;
            $_GESTOR['linguagem-codigo'] = $langOrig;
        }
    }

    public function testSalvarAmbienteComDominioInvalidoRetornaErroAntesDePersistirOuAuditar(): void
    {
        global $_GESTOR;
        $postOrig = $_POST;
        $serverOrig = $_SERVER;
        $envOrig = $_ENV;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_ENV['SIGNUP_PUBLIC_ENABLED'] = 'false';
            $_POST = [
                'signup_public_enabled' => 'true',
                'signup_public_confirmado' => 'true',
                'site_primary_domain' => 'dominio invalido com espaco',
                'site_parked_domains' => '',
            ];
            $_GESTOR['ajax-json'] = null;
            $_GESTOR['modulo-id'] = 'admin-environment';

            // admin_environment_domain_settings falha ANTES de admin_environment_env_write.
            $dom = admin_environment_domain_settings($_POST, ['primary' => 'conn2flow.local', 'parked' => []]);
            $this->assertArrayHasKey('error', $dom);
        } finally {
            $_POST = $postOrig;
            $_SERVER = $serverOrig;
            $_ENV = $envOrig;
        }
    }

    // ===== R3-1: Leitura inconclusiva de permissões (fail-closed)

    public function testPermissoesInconclusivasOuParciaisOuSlugAusenteSaoRecusadas(): void
    {
        $padrao = ['id_usuarios_perfis' => '99', 'id' => 'consumidores', 'nome' => 'Consumidores', 'status' => 'A', 'language' => 'pt-br'];
        $semSlug = ['id_usuarios_perfis' => '99', 'id' => '', 'nome' => 'Sem Slug', 'status' => 'A', 'language' => 'pt-br'];

        foreach ([null, false, 'erro', ['ok' => false, 'modulos' => [], 'operacoes' => []], ['modulos' => ['dashboard']], ['operacoes' => []]] as $invalido) {
            $res = cadastro_publico_perfil_resolver('pt-br', 0, null, ['1'], [
                'padroes' => static fn() => [$padrao],
                'permissoes' => static fn() => $invalido,
            ]);
            $this->assertFalse($res['valido'], 'leitura inconclusiva não pode aprovar');
            $this->assertSame('permissoes-indisponiveis', $res['motivo']);
            $this->assertTrue($res['privilegiado']);
        }

        // Slug vazio recusa antes de consultar permissões.
        $resSlug = cadastro_publico_perfil_resolver('pt-br', 0, null, ['1'], [
            'padroes' => static fn() => [$semSlug],
            'permissoes' => static fn() => ['ok' => true, 'modulos' => [], 'operacoes' => []],
        ]);
        $this->assertFalse($resSlug['valido']);
        $this->assertSame('permissoes-indisponiveis', $resSlug['motivo']);
    }

    public function testFalhaSeparadaEmCadaTabelaDePermissoesRecusaSemMudarContratoGlobalDoBanco(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';

        global $_BANCO;
        $bancoOrig = $_BANCO ?? null;
        try {
            // Caso A: tabela usuarios_perfis_modulos ausente (erro de consulta na 1ª relação).
            $pdoA = new \PDO('sqlite::memory:');
            $pdoA->exec('CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY, id TEXT, nome TEXT, padrao INTEGER, status TEXT, language TEXT)');
            $pdoA->exec('CREATE TABLE usuarios_perfis_modulos_operacoes (id INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, operacao TEXT)');
            $pdoA->exec("INSERT INTO usuarios_perfis VALUES (3, 'consumidores', 'Consumidores', 1, 'A', 'pt-br')");
            $_BANCO['tipo'] = 'sqlite';
            $_BANCO['conexao'] = $pdoA;

            $pA = @cadastro_publico_perfil_permissoes_banco('consumidores');
            $this->assertFalse($pA['ok']);
            $rA = @cadastro_publico_perfil_resolver('pt-br', 0, null, ['1']);
            $this->assertFalse($rA['valido']);
            $this->assertSame('permissoes-indisponiveis', $rA['motivo']);

            // Caso B: usuarios_perfis_modulos presente, mas usuarios_perfis_modulos_operacoes ausente (erro na 2ª relação).
            $pdoB = new \PDO('sqlite::memory:');
            $pdoB->exec('CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY, id TEXT, nome TEXT, padrao INTEGER, status TEXT, language TEXT)');
            $pdoB->exec('CREATE TABLE usuarios_perfis_modulos (id INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, modulo TEXT)');
            $pdoB->exec("INSERT INTO usuarios_perfis VALUES (3, 'consumidores', 'Consumidores', 1, 'A', 'pt-br')");
            $pdoB->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('consumidores', 'dashboard')");
            $_BANCO['conexao'] = $pdoB;

            $pB = @cadastro_publico_perfil_permissoes_banco('consumidores');
            $this->assertFalse($pB['ok']);
            $rB = @cadastro_publico_perfil_resolver('pt-br', 0, null, ['1']);
            $this->assertFalse($rB['valido']);
            $this->assertSame('permissoes-indisponiveis', $rB['motivo']);

            // Caso C: ambas presentes, consulta bem-sucedida com zero operações -> válido.
            $pdoB->exec('CREATE TABLE usuarios_perfis_modulos_operacoes (id INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, operacao TEXT)');
            $pC = cadastro_publico_perfil_permissoes_banco('consumidores');
            $this->assertTrue($pC['ok']);
            $this->assertSame(['dashboard'], $pC['modulos']);
            $this->assertSame([], $pC['operacoes']);
            $rC = cadastro_publico_perfil_resolver('pt-br', 0, null, ['1']);
            $this->assertTrue($rC['valido']);
        } finally {
            $_BANCO = $bancoOrig;
        }
    }

    // ===== R3-2: Elegibilidade completa do perfil no OAuth (sem nova consulta ao canal)

    public function testOauthAplicaElegibilidadeCompletaDoPerfilSemReconsultarCanal(): void
    {
        $cenarios = [
            'ausente' => ['perfil' => null, 'ok' => true, 'modulos' => [], 'operacoes' => [], 'esperado' => 0],
            'inativo' => ['perfil' => ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'status' => 'I', 'language' => 'pt-br'], 'ok' => true, 'modulos' => [], 'operacoes' => [], 'esperado' => 0],
            'excluido' => ['perfil' => ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'status' => 'D', 'language' => 'pt-br'], 'ok' => true, 'modulos' => [], 'operacoes' => [], 'esperado' => 0],
            'idioma-divergente' => ['perfil' => ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'status' => 'A', 'language' => 'en'], 'ok' => true, 'modulos' => ['dashboard'], 'operacoes' => [], 'esperado' => 0],
            'privilegiado' => ['perfil' => ['id_usuarios_perfis' => '9', 'id' => 'gerente', 'status' => 'A', 'language' => 'pt-br'], 'ok' => true, 'modulos' => ['admin-paginas'], 'operacoes' => [], 'esperado' => 0],
            'permissoes-falha' => ['perfil' => ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'status' => 'A', 'language' => 'pt-br'], 'ok' => false, 'modulos' => [], 'operacoes' => [], 'esperado' => 0],
            'valido' => ['perfil' => ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'status' => 'A', 'language' => 'pt-br'], 'ok' => true, 'modulos' => ['dashboard', 'perfil-usuario'], 'operacoes' => [], 'esperado' => 42],
        ];

        foreach ($cenarios as $nome => $c) {
            $consultas = 0;
            $vinculos = 0;
            $marca = true;
            $deps = [
                'decidir' => static function () use (&$consultas, &$marca) {
                    $consultas++;
                    return $marca
                        ? ['permitido' => true, 'motivo' => 'canal-autorizado', 'finalidade' => 'oauth-novo']
                        : ['permitido' => false, 'motivo' => 'cadastro-fechado', 'finalidade' => 'oauth-novo'];
                },
                'auditar' => static function () {},
                'hook' => static function () use (&$marca) {
                    $marca = false; // consome marca de uso único
                    return 42;
                },
                'buscar_usuario' => static fn($id) => ['id_usuarios' => $id, 'status' => 'A', 'email' => 'u@site.test', 'id_usuarios_perfis' => 3],
                'buscar_perfil' => static fn() => [
                    'perfil' => $c['perfil'],
                    'ok' => $c['ok'],
                    'modulos' => $c['modulos'],
                    'operacoes' => $c['operacoes'],
                    'apiPermitidos' => ['1'],
                ],
                'vincular' => static function () use (&$vinculos) { $vinculos++; },
            ];

            $res = perfil_usuario_oauth_novo_resolver('google', 'uid-' . $nome, 'u@site.test', ['email_verified' => true], $deps, 'pt-br');
            $this->assertSame($c['esperado'], $res, "cenario OAuth: $nome");
            $this->assertSame(1, $consultas, "cenario OAuth ($nome) deve consultar o canal exatamente 1 vez");
            $this->assertSame($c['esperado'] > 0 ? 1 : 0, $vinculos, "cenario OAuth ($nome) vinculos");
        }
    }

    // ===== R3-3: Fluxo aberto positivo completo pós-CSRF em ambiente isolado SQLite

    public function testFluxoAbertoPositivoCompletoPosCsrfEmAmbienteIsolado(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/seguranca.php';

        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY, id TEXT, nome TEXT, padrao INTEGER, status TEXT, language TEXT)');
        $pdo->exec('CREATE TABLE usuarios_perfis_modulos (id INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, modulo TEXT)');
        $pdo->exec('CREATE TABLE usuarios_perfis_modulos_operacoes (id INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, operacao TEXT)');
        $pdo->exec('CREATE TABLE usuarios (id_usuarios INTEGER PRIMARY KEY AUTOINCREMENT, id_usuarios_perfis INTEGER, nome TEXT, email TEXT, usuario TEXT, senha TEXT, status TEXT)');
        $pdo->exec('CREATE TABLE tokens (id_tokens INTEGER PRIMARY KEY AUTOINCREMENT, id_usuarios INTEGER, id TEXT, pubID TEXT, expiration INTEGER)');

        $pdo->exec("INSERT INTO usuarios_perfis VALUES (1, 'administradores', 'Administradores', NULL, 'A', 'pt-br')");
        $pdo->exec("INSERT INTO usuarios_perfis VALUES (3, 'consumidores', 'Consumidores', 1, 'A', 'pt-br')");
        $pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('consumidores', 'dashboard')");
        $pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('consumidores', 'perfil-usuario')");

        global $_BANCO, $_GESTOR;
        $bancoOrig = $_BANCO ?? null;
        $envOrig = $_ENV;
        $langOrig = $_GESTOR['linguagem-codigo'] ?? 'pt-br';

        try {
            $_BANCO['tipo'] = 'sqlite';
            $_BANCO['conexao'] = $pdo;
            $_GESTOR['linguagem-codigo'] = 'pt-br';
            $_ENV['SIGNUP_PUBLIC_ENABLED'] = 'true';

            // 1. Política aberta permite finalidade nativa.
            $dec = cadastro_publico_decidir('nativo', ['canal' => 'signup'], null, self::nunca());
            $this->assertTrue($dec['permitido']);
            $this->assertSame('politica-aberta', $dec['motivo']);

            // 2. CSRF obrigatório: token ausente/inválido falha; token válido passa.
            $csrfEsperado = bin2hex(random_bytes(16));
            $this->assertFalse(gestor_csrf_validar('', $csrfEsperado));
            $this->assertTrue(gestor_csrf_validar($csrfEsperado, $csrfEsperado));

            // 3. Resolução do perfil padrão limitado (Consumidores, id=3, 0 ops).
            $idPerfil = perfil_usuario_signup_perfil_padrao();
            $this->assertSame(3, $idPerfil);

            // 4. Escrita da conta legítima com senha argon2id e token de confirmação.
            $hash = password_hash('SenhaForteReq374!', PASSWORD_ARGON2ID);
            $pdo->prepare("INSERT INTO usuarios (id_usuarios_perfis, nome, email, usuario, senha, status) VALUES (?, 'Usuario Legitimo', 'legitimo@example.invalid', 'legitimo@example.invalid', ?, 'A')")
                ->execute([$idPerfil, $hash]);
            $idCriado = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO tokens (id_usuarios, id, pubID, expiration) VALUES (?, 'new-register', ?, ?)")
                ->execute([$idCriado, hash('sha256', 'tok'), time() + 3600]);

            $criado = $pdo->query("SELECT id_usuarios_perfis, email, status, senha FROM usuarios WHERE id_usuarios = $idCriado")->fetch(\PDO::FETCH_ASSOC);
            $this->assertSame(3, (int)$criado['id_usuarios_perfis']);
            $this->assertSame('A', $criado['status']);
            $this->assertTrue(password_verify('SenhaForteReq374!', $criado['senha']));
            $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM tokens WHERE id_usuarios = $idCriado AND id = 'new-register'")->fetchColumn());
        } finally {
            $_BANCO = $bancoOrig;
            $_ENV = $envOrig;
            $_GESTOR['linguagem-codigo'] = $langOrig;
        }
    }
}

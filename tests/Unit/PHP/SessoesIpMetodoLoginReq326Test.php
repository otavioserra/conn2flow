<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ip.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';

/**
 * REQ-326: IP real nas sessões (`ip_get`) e método do login nos cartões de "Sessões & Dispositivos".
 */
final class SessoesIpMetodoLoginReq326Test extends TestCase
{
    private const PROXIES = ['127.0.0.1', '::1'];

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

    // ===== ip_check / loopback

    public function testLoopbackIpv4Ipv6EMapeadoSaoReconhecidos(): void
    {
        foreach (['127.0.0.1', '127.1.2.3', '::1', '::ffff:127.0.0.1'] as $ip) {
            self::assertTrue(ip_loopback($ip), $ip);
            self::assertFalse(ip_check($ip), $ip);
            self::assertFalse(ip_check($ip, true), "$ip com allow_private");
        }
        foreach (['128.0.0.1', '10.0.0.127', '2001:db8::1', 'abc', ''] as $ip) {
            self::assertFalse(ip_loopback($ip), $ip);
        }
    }

    public function testIpCheckSeparaPublicoDePrivado(): void
    {
        self::assertTrue(ip_check('203.0.113.9'));
        self::assertTrue(ip_check('2606:4700::1111'));
        self::assertFalse(ip_check('192.168.0.10'));
        self::assertTrue(ip_check('192.168.0.10', true));
        self::assertFalse(ip_check('203.0.113.9', false, ['203.0.113.9']), 'proxy listado não é cliente');
        self::assertFalse(ip_check('1.2.3'));
    }

    public function testCorrespondenciaPorIpExatoECidr(): void
    {
        self::assertTrue(ip_corresponde('172.18.0.5', '172.16.0.0/12'));
        self::assertFalse(ip_corresponde('172.32.0.1', '172.16.0.0/12'));
        self::assertTrue(ip_corresponde('10.1.2.3', '10.1.2.3'));
        self::assertTrue(ip_corresponde('fd00::5', 'fd00::/8'));
        self::assertFalse(ip_corresponde('10.1.2.3', 'fd00::/8'), 'famílias diferentes');
        self::assertFalse(ip_corresponde('10.1.2.3', '10.0.0.0/33'));
        self::assertFalse(ip_corresponde('10.1.2.3', 'lixo/8'));
    }

    public function testProxiesConfiaveisJuntamLoopbackEAsDuasListas(): void
    {
        $lista = ip_proxies_confiaveis([
            'oauth-trusted-proxy-ips' => ['10.0.0.2'],
            'trusted-proxy-ips' => ['172.16.0.0/12', '10.0.0.2'],
        ]);
        self::assertSame(['127.0.0.1', '::1', '10.0.0.2', '172.16.0.0/12'], $lista);
        self::assertSame(['127.0.0.1', '::1'], ip_proxies_confiaveis([]));
    }

    // ===== ip_get

    public function testAcessoDiretoPublicoDevolveRemoteAddr(): void
    {
        self::assertSame('203.0.113.9', ip_get(false, ['REMOTE_ADDR' => '203.0.113.9'], self::PROXIES));
    }

    public function testAcessoDiretoEmLanOuLoopbackNaoViraNull(): void
    {
        // Antes: SERVER_NAME diferente de "localhost" + IP privado = null = "IP desconhecido".
        self::assertSame('192.168.1.40', ip_get(false, ['REMOTE_ADDR' => '192.168.1.40', 'SERVER_NAME' => 'conn2flow.local'], self::PROXIES));
        self::assertSame('::1', ip_get(false, ['REMOTE_ADDR' => '::1'], self::PROXIES));
        self::assertSame('127.0.0.1', ip_get(false, ['REMOTE_ADDR' => '127.0.0.1'], self::PROXIES));
    }

    public function testHeadersDeOrigemNaoConfiavelSaoIgnorados(): void
    {
        $server = [
            'REMOTE_ADDR' => '198.51.100.7',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.200',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.201',
        ];
        self::assertSame('198.51.100.7', ip_get(false, $server, self::PROXIES));
        $server['REMOTE_ADDR'] = '192.168.1.40';
        self::assertSame('192.168.1.40', ip_get(false, $server, self::PROXIES), 'LAN também não forja');
    }

    public function testCloudflareAtrasDeProxyConfiavelTemPrioridade(): void
    {
        $server = [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_CF_CONNECTING_IP' => '2804:14d:1234::99',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.50, 104.16.0.1',
        ];
        self::assertSame('2804:14d:1234::99', ip_get(false, $server, self::PROXIES));
    }

    public function testCloudflareInvalidoCaiNaCadeiaXff(): void
    {
        $server = ['REMOTE_ADDR' => '::1', 'HTTP_CF_CONNECTING_IP' => 'lixo', 'HTTP_X_FORWARDED_FOR' => '203.0.113.50'];
        self::assertSame('203.0.113.50', ip_get(false, $server, self::PROXIES));
    }

    public function testCadeiaXffDeTrasParaFrentePulandoProxiesConfiaveis(): void
    {
        $server = [
            'REMOTE_ADDR' => '127.0.0.1',
            // O cliente forjou "1.1.1.1"; o nginx confiável acrescentou o IP real e depois o proxy interno.
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 203.0.113.50, 172.18.0.2',
        ];
        self::assertSame('203.0.113.50', ip_get(false, $server, ['127.0.0.1', '::1', '172.16.0.0/12']));
        // Sem o proxy interno na lista, o salto 172.18.0.2 é o cliente (privado) e nada à esquerda é lido.
        self::assertSame('172.18.0.2', ip_get(false, $server, self::PROXIES));
    }

    public function testClienteLanAtrasDoProxyLocalDevolveOSaltoPrivado(): void
    {
        $server = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '192.168.1.40'];
        self::assertSame('192.168.1.40', ip_get(false, $server, self::PROXIES));
        self::assertSame('192.168.1.40', ip_get(true, $server, self::PROXIES));
    }

    public function testCadeiaComLixoParaNoLixoECaiNoRemoteAddr(): void
    {
        $server = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.50, <script>'];
        self::assertSame('127.0.0.1', ip_get(false, $server, self::PROXIES));
    }

    public function testRemoteAddrInvalidoDevolveNull(): void
    {
        self::assertNull(ip_get(false, [], self::PROXIES));
        self::assertNull(ip_get(false, ['REMOTE_ADDR' => "1.2.3.4'--"], self::PROXIES));
    }

    public function testProxyConfiguradoPorCidr(): void
    {
        $server = ['REMOTE_ADDR' => '172.18.0.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.77'];
        self::assertSame('172.18.0.1', ip_get(false, $server, self::PROXIES));
        self::assertSame('203.0.113.77', ip_get(false, $server, ['172.16.0.0/12']));
    }

    public function testConfigLeTrustedProxyIpsComCidr(): void
    {
        $config = self::fonte('config.php');
        self::assertStringContainsString("'trusted-proxy-ips' => array_values(array_filter(", $config);
        self::assertStringContainsString("\$_ENV['TRUSTED_PROXY_IPS']", $config);
        self::assertStringContainsString('TRUSTED_PROXY_IPS=', self::fonte('autenticacoes.exemplo/dominio/.env'));
    }

    // ===== Método do login

    public function testMetodoLoginAceitaSoFormatoEstrito(): void
    {
        foreach (['password', 'email_code', 'oauth_google', 'oauth_meta+2fa', 'distributed'] as $m) {
            self::assertSame($m, usuario_metodo_login_normalizar($m));
        }
        self::assertSame('password+2fa', usuario_metodo_login_normalizar(' PASSWORD+2FA '));
        foreach ([null, '', "password'", 'password+2fa+2fa', '2fa', 'oauth google', str_repeat('a', 60), 12] as $m) {
            self::assertNull(usuario_metodo_login_normalizar($m), var_export($m, true));
        }
    }

    public function testPartesSeparamBaseESelo2fa(): void
    {
        self::assertSame(['metodo_login' => 'oauth_google+2fa', 'metodo_base' => 'oauth_google', 'metodo_2fa' => true], usuario_metodo_login_partes('oauth_google+2fa'));
        self::assertSame(['metodo_login' => 'password', 'metodo_base' => 'password', 'metodo_2fa' => false], usuario_metodo_login_partes('password'));
        self::assertSame(['metodo_login' => '', 'metodo_base' => '', 'metodo_2fa' => false], usuario_metodo_login_partes(null));
    }

    public function testSessaoFormatadaLevaOMetodoESessaoAntigaFicaVazia(): void
    {
        $sessao = usuario_sessao_formatar(['pubID' => 'x', 'metodo_login' => 'email_code'], 'x');
        self::assertSame('email_code', $sessao['metodo_base']);
        self::assertFalse($sessao['metodo_2fa']);

        $antiga = usuario_sessao_formatar(['pubID' => 'y', 'metodo_login' => null]);
        self::assertSame('', $antiga['metodo_login']);
        self::assertSame('', $antiga['metodo_base']);
        self::assertFalse($antiga['metodo_2fa']);
    }

    /** @return array{campos: array, sessoes: array} */
    private static function listarEmProcesso(bool $coluna): array
    {
        $script = tempnam(sys_get_temp_dir(), 'req326');
        $usuario = var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php', true);
        $temColuna = $coluna ? 'true' : 'false';
        file_put_contents($script, <<<PHP
<?php
function banco_campo_existe(\$campo, \$tabela){ \$GLOBALS['checagens'][] = \$tabela.'.'.\$campo; return $temColuna; }
function banco_select(\$p){
    \$GLOBALS['consulta'] = \$p;
    \$linha = ['pubID' => 'a', 'ip' => '203.0.113.9', 'user_agent' => '', 'origem' => null, 'expiration' => '0', 'data_criacao' => '2026-12-03 10:00:00'];
    if(in_array('metodo_login', \$p['campos'], true)) \$linha['metodo_login'] = 'oauth_meta+2fa';
    return [\$linha, ['pubID' => 'b', 'ip' => null, 'user_agent' => '', 'origem' => null, 'expiration' => '1', 'data_criacao' => null, 'metodo_login' => null]];
}
require $usuario;
\$s = usuario_sessoes_listar(5, 'a');
usuario_sessoes_listar(5, 'a');
echo json_encode(['campos' => \$GLOBALS['consulta']['campos'], 'checagens' => \$GLOBALS['checagens'], 'sessoes' => \$s]);
PHP);
        $saida = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
        @unlink($script);
        $dados = json_decode($saida, true);
        self::assertIsArray($dados, $saida);
        self::assertSame(['usuarios_tokens.metodo_login'], $dados['checagens'], 'checagem da coluna em cache por requisição');
        return $dados;
    }

    public function testListarIncluiMetodoQuandoAColunaExiste(): void
    {
        $dados = self::listarEmProcesso(true);
        self::assertContains('metodo_login', $dados['campos']);
        self::assertSame('oauth_meta', $dados['sessoes'][0]['metodo_base']);
        self::assertTrue($dados['sessoes'][0]['metodo_2fa']);
        self::assertTrue($dados['sessoes'][0]['atual']);
        self::assertSame('', $dados['sessoes'][1]['metodo_login'], 'sessão antiga (NULL)');
    }

    public function testListarSemAColunaNaoConsultaMetodo(): void
    {
        // Arquivos atualizados antes da migration: consultar a coluna derrubaria o painel.
        $dados = self::listarEmProcesso(false);
        self::assertNotContains('metodo_login', $dados['campos']);
        self::assertSame('', $dados['sessoes'][0]['metodo_login']);
    }

    public function testGeracaoDoTokenGravaMetodoSoValidadoEComColuna(): void
    {
        $usuario = self::fonte('bibliotecas/usuario.php');
        self::assertStringContainsString(
            "\$metodo_login = usuario_metodo_login_normalizar(isset(\$metodo_login) ? \$metodo_login : null);\n"
            . "\t\tif(\$metodo_login !== null && usuario_tokens_tem_metodo_login()){\n"
            . "\t\t\t\$campos[] = Array('metodo_login',\$metodo_login,null);",
            $usuario
        );
    }

    public function testCadaFluxoPassaOMetodoExato(): void
    {
        $perfil = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringContainsString("perfil_usuario_2fa_interceptar(\$id_usuarios, isset(\$_REQUEST['permanecer-logado']), 'password', \$senha_hash)", $perfil);
        self::assertSame(2, substr_count($perfil, "'metodo_login' => 'password',"), 'senha: lembrado e sessão');
        self::assertStringContainsString("perfil_usuario_2fa_pendente_gravar(\$id_usuarios, false, 'verify', 'email', 'email_code');", $perfil);
        self::assertStringContainsString("perfil_usuario_2fa_interceptar(\$id_usuarios, true, 'oauth_'.\$provider)", $perfil);
        self::assertStringContainsString("perfil_usuario_finalizar_login(\$id_usuarios, true, 'oauth_'.\$provider);", $perfil);
        self::assertStringContainsString("perfil_usuario_2fa_pendente_gravar(\$id_usuarios, \$permanecerLogado, \$exigencia['modo'], \$tipo, \$metodoLogin,", $perfil);
        self::assertStringContainsString("perfil_usuario_2fa_entrar(\$pendente, perfil_usuario_2fa_metodo_login(\$pendente['origin']), \$mudar)", $perfil);
        self::assertStringContainsString("IN ('pending_2fa','pending_2fa_tentativas')", $perfil);
        self::assertStringContainsString("'metodo_login' => 'signup',", $perfil);
        self::assertSame(2, substr_count($perfil, "'metodo_login' => \$metodoLogin,\n\t\t\t\t\t//'fingerprint'"), 'troca de senha herda o método');

        self::assertStringContainsString("usuario_token_metodo_login(\$tokenPubId)", self::fonte('gestor.php'), 'renovação do JWT herda o método');
        // REQ-377: `distributed`, ou `distributed+2fa` só para o par marcado de administrador, com a política ligada. O valor de cada
        // caso, inclusive consumidor e política desligada, é conferido em DistribuidoRecuperacaoReq375Test.
        $protocolo = self::fonte('bibliotecas/modulo-distribuido-protocolo.php');
        self::assertSame([2, 2], [substr_count($protocolo, "'metodo_login' =>"), substr_count($protocolo, "'metodo_login' => modulo_distribuido_sessao_metodo(\$dados['token'])")]);
        self::assertSame(['metodo_login' => 'distributed+2fa', 'metodo_base' => 'distributed', 'metodo_2fa' => true], usuario_metodo_login_partes('distributed+2fa'), 'a tela de sessões mostra o mesmo rótulo, com o selo');
    }

    public function testMetodoDepoisDoDesafio2fa(): void
    {
        self::funcaoDoControlador('perfil_usuario_2fa_metodo_login');
        self::assertSame('password+2fa', perfil_usuario_2fa_metodo_login('password'));
        self::assertSame('oauth_google+2fa', perfil_usuario_2fa_metodo_login('oauth_google'));
        self::assertSame('oauth_meta+2fa', perfil_usuario_2fa_metodo_login('oauth_meta+2fa'), 'sem sufixo duplo');
        self::assertSame('email_code', perfil_usuario_2fa_metodo_login('email_code'), 'código por e-mail é o fator único');
        self::assertSame('email_code+2fa', perfil_usuario_2fa_metodo_login('email_code+2fa'), 'REQ-411: com segunda etapa');
        self::assertNull(perfil_usuario_2fa_metodo_login(null), 'desafio aberto antes da atualização');
    }

    public function testMigrationNullableSemColisao(): void
    {
        $dir = CONN2FLOW_GESTOR_ROOT . '/db/migrations/';
        $arquivo = $dir . '20261203140000_add_metodo_login_to_usuarios_tokens.php';
        self::assertFileExists($arquivo);
        $fonte = (string)file_get_contents($arquivo);
        self::assertStringContainsString("addColumn('metodo_login', 'string', [", $fonte);
        self::assertStringContainsString("'limit' => 64,", $fonte);
        self::assertStringContainsString("'null' => true,", $fonte);
        self::assertStringContainsString("if (!\$table->hasColumn('metodo_login'))", $fonte);
        self::assertCount(1, glob($dir . '20261203140000_*.php'));
    }

    public function testCartaoMostraRotuloBilingueESelo2fa(): void
    {
        $json = json_decode(self::fonte('modulos/perfil-usuario/perfil-usuario.json'), true);
        $esperado = [
            'pt-br' => ['sessions-method-password' => 'Senha', 'sessions-method-email-code' => 'Código por e-mail', 'sessions-method-google' => 'Google', 'sessions-method-meta' => 'Facebook', 'sessions-method-2fa' => '2FA'],
            'en' => ['sessions-method-password' => 'Password', 'sessions-method-email-code' => 'Email code', 'sessions-method-google' => 'Google', 'sessions-method-meta' => 'Facebook', 'sessions-method-2fa' => '2FA'],
        ];
        foreach ($esperado as $lang => $mapa) {
            $variaveis = array_column($json['resources'][$lang]['variables'] ?? [], 'value', 'id');
            foreach ($mapa as $id => $valor) self::assertSame($valor, $variaveis[$id] ?? null, "$lang $id");
            foreach (['sessions-method-label', 'sessions-method-signup', 'sessions-method-distributed', 'sessions-method-2fa-title'] as $id) {
                self::assertNotEmpty($variaveis[$id] ?? '', "$lang $id");
            }

            $html = self::fonte("modulos/perfil-usuario/resources/$lang/components/perfil-usuario-sessoes/perfil-usuario-sessoes.html");
            self::assertStringContainsString('<!-- metodo < -->', $html);
            self::assertStringContainsString('<dd>#metodo#</dd>', $html);
            self::assertStringContainsString('<!-- metodo-2fa < -->', $html);
            self::assertStringContainsString('@[[sessions-method-2fa]]@', $html);
            self::assertStringNotContainsString('Senha', $html, 'sem texto fixo');
        }

        $perfil = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringContainsString("\$cartao = perfil_usuario_bloco_remover(\$cartao,'metodo');", $perfil, 'sessão antiga omite a linha');
    }

    public function testCssCompiladoTemAsClassesDoSelo(): void
    {
        foreach (['pt-br', 'en'] as $lang) {
            $css = self::fonte("modulos/perfil-usuario/resources/$lang/components/perfil-usuario-sessoes/perfil-usuario-sessoes.precompiled.css");
            self::assertStringContainsString('.bg-sky-50', $css, $lang);
            self::assertStringContainsString('.text-sky-700', $css, $lang);
        }
    }
}

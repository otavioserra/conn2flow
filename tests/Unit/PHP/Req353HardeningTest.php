<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'arquivo.php';

/**
 * REQ-353 / BATCH-363 — patches VERDES de biblioteca, controlador e CLI:
 * C-SQL-001, C-AUTH-012, C-AUTH-007, C-SQL-002, C-XSS-003, C-UPL-001, C-UPL-003, C-SSRF-003,
 * C-SSRF-002 (parte verde), C-LOG-001, C-CRY-001 e o log de consulta de `banco.php`.
 *
 * Funções PURAS que vivem em arquivos não carregáveis no bootstrap (`gestor/gestor.php` executa
 * `gestor_start()`; `interface.php`, `comunicacao.php` e `plugins-installer.php` puxam dependências)
 * são extraídas do código-fonte e avaliadas isoladamente.
 */
final class Req353HardeningTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('SDD_NO_AUTORUN')) define('SDD_NO_AUTORUN', true);
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'controladores'
            . DIRECTORY_SEPARATOR . 'arquivo-estatico' . DIRECTORY_SEPARATOR . 'arquivo-estatico.php';

        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/Exception.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/PHPMailer.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/PHPMailer/src/SMTP.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';

        // Cópias com prefixo `req353_`: o original pode ser carregado por outros testes no mesmo processo.
        self::carregarFuncao('gestor.php', 'gestor_jwt_sub_valido');
        self::carregarFuncao('bibliotecas/interface.php', 'interface_historico_escapar');
        self::carregarFuncao('bibliotecas/plugins-installer.php', 'plugin_zip_entrada_segura');
    }

    private static function fonte(string $relativo): string
    {
        return (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $relativo);
    }

    private static function carregarFuncao(string $relativo, string $nome): void
    {
        if (function_exists('req353_' . $nome)) return;
        $fonte = self::fonte($relativo);
        $inicio = strpos($fonte, 'function ' . $nome . '(');
        self::assertNotFalse($inicio, $nome . ' não encontrada em ' . $relativo);
        // Corpo até a primeira linha que fecha a função na coluna 0.
        if (!preg_match('/\n}\r?\n/', $fonte, $m, PREG_OFFSET_CAPTURE, $inicio)) self::fail('fim de ' . $nome);
        $codigo = substr($fonte, $inicio, $m[0][1] + 2 - $inicio);
        eval(preg_replace('/^function ' . preg_quote($nome, '/') . '\(/', 'function req353_' . $nome . '(', $codigo));
    }

    // ===== C-SQL-001

    public function testSubDoJwtSoAceitaIdentificador(): void
    {
        self::assertTrue(req353_gestor_jwt_sub_valido(str_repeat('a1', 32)));
        self::assertTrue(req353_gestor_jwt_sub_valido(md5('legado')));
        self::assertFalse(req353_gestor_jwt_sub_valido("' OR 1=1 -- "));
        self::assertFalse(req353_gestor_jwt_sub_valido("abc'def0123456789"));
        self::assertFalse(req353_gestor_jwt_sub_valido('curto'));
        self::assertFalse(req353_gestor_jwt_sub_valido(12345678901234567890));
        self::assertFalse(req353_gestor_jwt_sub_valido(str_repeat('a', 129)));
    }

    public function testValidacaoDoJwtWebUsaFormatoEEscape(): void
    {
        $fonte = self::fonte('gestor.php');
        self::assertStringContainsString("return gestor_jwt_sub_valido(\$payload['sub']) ? \$payload['sub'] : false;", $fonte);
        self::assertStringNotContainsString("\"WHERE pubID='\".\$tokenPubId.\"'\"", $fonte);
        self::assertSame(2, substr_count($fonte, "\"WHERE pubID='\".banco_escape_field(\$tokenPubId).\"'\""));
    }

    // ===== C-AUTH-012

    public function testHmacDoTokenWebComparadoEmTempoConstante(): void
    {
        $fonte = self::fonte('gestor.php');
        self::assertStringNotContainsString('$bd_hash === $token_hash', $fonte);
        self::assertStringContainsString('$hash_confere = hash_equals((string)$bd_hash, (string)$token_hash);', $fonte);
    }

    // ===== C-AUTH-007

    public function testDestinoInternoNaoViraProtocolRelative(): void
    {
        foreach (['/evil.tld', '//evil.tld', '/\\evil.tld', '\\\\evil.tld', " \t//evil.tld", "\r\n//evil.tld"] as $url) {
            $destino = '/' . gestor_redirecionar_caminho_local($url);
            self::assertStringStartsNotWith('//', $destino, var_export($url, true));
            self::assertStringStartsNotWith('/\\', $destino, var_export($url, true));
        }
        self::assertSame('admin-paginas/', gestor_redirecionar_caminho_local('admin-paginas/'));
        self::assertSame('', gestor_redirecionar_caminho_local('/'));
    }

    public function testCookieVerifyERedirecionarUsamONormalizador(): void
    {
        self::assertSame(2, substr_count(self::fonte('gestor.php'), "\$_GESTOR['url-raiz'] . gestor_redirecionar_caminho_local(\$url)"));
        self::assertStringNotContainsString("\$_GESTOR['url-raiz'] . \$url .(", self::fonte('gestor.php'));
        self::assertSame(2, substr_count(self::fonte('bibliotecas/gestor.php'), "\$_GESTOR['url-raiz'] . gestor_redirecionar_caminho_local(\$local)"));
    }

    // ===== C-SQL-002

    public function testListagemLegadaUsaInteiros(): void
    {
        $fonte = self::fonte('bibliotecas/interface.php');
        self::assertStringContainsString("\$interface['registroInicial'] = max(0, (int)\$start);", $fonte);
        self::assertStringContainsString(': max(1, min(1000, (int)$length));', $fonte);
        self::assertStringNotContainsString('ltrim($start, "0")', $fonte);
    }

    // ===== C-XSS-003

    public function testHistoricoEscapaAutorEValores(): void
    {
        self::assertSame('&lt;svg/onload=1&gt;', req353_interface_historico_escapar('<svg/onload=1>'));
        self::assertSame('&quot;&gt;&lt;img src=x onerror=1&gt;', req353_interface_historico_escapar('"><img src=x onerror=1>'));

        $fonte = self::fonte('bibliotecas/interface.php');
        self::assertSame(2, substr_count($fonte, '. interface_historico_escapar($user_primeiro_nome) .'));
        self::assertStringContainsString("'<a>' . interface_historico_escapar(\$autorName) . '</a>'", $fonte);
        self::assertStringContainsString('if(!existe($valor_antes_variavel)) $valor_antes = interface_historico_escapar($valor_antes);', $fonte);
        self::assertStringContainsString('if(!existe($valor_depois_variavel)) $valor_depois = interface_historico_escapar($valor_depois);', $fonte);
        // Lookup por tabela de referência não interpola o valor salvo cru (SQL de segunda ordem).
        self::assertStringNotContainsString("\$tabela['id'].\"='\".\$valor_antes.\"'\"", $fonte);
    }

    public function testResetDeSenhaEscapaUserAgentEIp(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringNotContainsString("\"#user-agent#\",\$_SERVER['HTTP_USER_AGENT']", $fonte);
        self::assertStringContainsString("\"#user-agent#\",htmlspecialchars((string)(\$_SERVER['HTTP_USER_AGENT'] ?? '')", $fonte);
        self::assertStringContainsString("'alteracao_txt' => htmlspecialchars((string)\$erro", self::fonte('bibliotecas/comunicacao.php'));
    }

    // ===== C-UPL-001

    public function testSanitizadorSvgCobreBarraEAnimacao(): void
    {
        $casos = [
            '<svg/onload=alert(1)>' => 'onload',
            '<svg xmlns="http://www.w3.org/2000/svg"><a><animate attributeName="href" values="javascript:alert(1)"/><text>x</text></a></svg>' => 'javascript',
            '<svg><set attributeName="href" to="javascript:alert(1)"/></svg>' => 'javascript',
            '<svg><a href="javascript&#58;alert(1)"><circle r="1"/></a></svg>' => '&#58;alert',
            '<svg><a href=" java	script:alert(1)"><circle r="1"/></a></svg>' => 'script:alert',
            '<svg><a xlink:href=javascript:alert(1)><circle r="1"/></a></svg>' => 'javascript',
            '<svg><scr<script>ipt>alert(1)</script></svg>' => '<script',
        ];
        foreach ($casos as $svg => $proibido) {
            self::assertStringNotContainsStringIgnoringCase($proibido, arquivo_svg_sanitizar($svg), $svg);
        }
        self::assertStringNotContainsStringIgnoringCase('<animate', arquivo_svg_sanitizar('<svg><animate attributeName="x"/></svg>'));
    }

    public function testSvgLegitimoContinuaIntacto(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><a href="https://exemplo.test/"><path d="M4 4h16v16H4z" fill="none" stroke="#000"/></a></svg>';
        self::assertSame($svg, arquivo_svg_sanitizar($svg));
    }

    public function testSvgServidoComCspSandbox(): void
    {
        $svg = arquivo_estatico_cabecalhos_seguranca('SVG');
        self::assertCount(1, $svg);
        self::assertStringStartsWith('Content-Security-Policy:', $svg[0]);
        self::assertStringContainsString('sandbox', $svg[0]);
        self::assertStringContainsString("default-src 'none'", $svg[0]);
        self::assertSame([], arquivo_estatico_cabecalhos_seguranca('png'));
        self::assertSame([], arquivo_estatico_cabecalhos_seguranca('css'));
        self::assertStringContainsString('foreach(arquivo_estatico_cabecalhos_seguranca($ext) as $cabecalho) header($cabecalho);', self::fonte('controladores/arquivo-estatico/arquivo-estatico.php'));
    }

    // ===== C-UPL-003

    public function testEntradaDeZipComTraversalPorContrabarraEhRecusada(): void
    {
        self::assertFalse(req353_plugin_zip_entrada_segura('a\\..\\..\\..\\fora.php'));
        self::assertFalse(req353_plugin_zip_entrada_segura('../fora.php'));
        self::assertFalse(req353_plugin_zip_entrada_segura('/etc/passwd'));
        self::assertFalse(req353_plugin_zip_entrada_segura('\\raiz.php'));
        self::assertFalse(req353_plugin_zip_entrada_segura('C:\\x.php'));
        self::assertFalse(req353_plugin_zip_entrada_segura("a\0b"));
        self::assertFalse(req353_plugin_zip_entrada_segura(''));
        self::assertTrue(req353_plugin_zip_entrada_segura('meu-plugin/manifest.json'));
        self::assertTrue(req353_plugin_zip_entrada_segura('meu-plugin\\modulos\\x.php'));
        self::assertTrue(req353_plugin_zip_entrada_segura('meu-plugin/..arquivo'));
        self::assertStringContainsString('if(!plugin_zip_entrada_segura($entrada)){', self::fonte('bibliotecas/plugins-installer.php'));
    }

    // ===== C-SSRF-003 / C-SSRF-002 (verde)

    public function testSaidasHttpTemPrazoEProtocolo(): void
    {
        $paypal = self::fonte('bibliotecas/paypal.php');
        self::assertStringContainsString('curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);', $paypal);
        self::assertStringContainsString('curl_setopt($ch, CURLOPT_TIMEOUT, 30);', $paypal);

        $ia = self::fonte('bibliotecas/ia-provedores.php');
        self::assertStringContainsString('curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);', $ia);
        self::assertStringContainsString("CURLOPT_PROTOCOLS_STR, 'http,https'", $ia);
    }

    // ===== C-LOG-001

    public function testDebugSmtpMascaraCredenciais(): void
    {
        $server = ['pass' => 'SenhaSuperSecreta'];
        self::assertSame('CLIENT -> SERVER: AUTH PLAIN ***', comunicacao_smtp_debug_mascarar('CLIENT -> SERVER: AUTH PLAIN AHVzZXIAc2VuaGE=', $server));
        self::assertSame('CLIENT -> SERVER: ***', comunicacao_smtp_debug_mascarar('CLIENT -> SERVER: dXN1YXJpb0BleGVtcGxvLnRlc3Q=', $server));
        self::assertSame('CLIENT -> SERVER: QUIT', comunicacao_smtp_debug_mascarar('CLIENT -> SERVER: QUIT', $server));
        self::assertStringNotContainsString('SenhaSuperSecreta', comunicacao_smtp_debug_mascarar('erro SenhaSuperSecreta', $server));

        $fonte = self::fonte('bibliotecas/comunicacao.php');
        self::assertStringContainsString('$mail->Debugoutput = function($linha, $nivel = 0) use ($server){', $fonte);
    }

    // ===== C-CRY-001

    public function testGeradorDeCookieDoCliUsaAleatorioForte(): void
    {
        $fonte = (string) file_get_contents(CONN2FLOW_ROOT . '/cli/scripts/auth-cookie-generator.php');
        self::assertStringNotContainsString('md5(uniqid', $fonte);
        self::assertStringContainsString('$tokenPubId = bin2hex(random_bytes(32));', $fonte);
    }

    // ===== 2.7 — consulta no error_log

    public function testLogDeConsultaMascaraLiterais(): void
    {
        $sql = "UPDATE usuarios SET senha='\$argon2id\$v=19\$segredo', two_factor_email_code='123456' WHERE email='pessoa@exemplo.test' AND id=7";
        $log = banco_query_para_log($sql);
        self::assertStringNotContainsString('segredo', $log);
        self::assertStringNotContainsString('123456', $log);
        self::assertStringNotContainsString('pessoa@exemplo.test', $log);
        self::assertStringContainsString('UPDATE usuarios SET senha=', $log);
        self::assertStringContainsString('WHERE email=', $log);
        self::assertStringContainsString('id=7', $log);

        $msg = "You have an error in your SQL syntax; near 'segredo-123' WHERE x' at line 1";
        self::assertStringNotContainsString('segredo-123', banco_query_para_log($msg));
        self::assertStringNotContainsString("Consulta: \$query", self::fonte('bibliotecas/banco.php'));
        self::assertLessThanOrEqual(2003, strlen(banco_query_para_log(str_repeat('x', 5000))));
    }
}

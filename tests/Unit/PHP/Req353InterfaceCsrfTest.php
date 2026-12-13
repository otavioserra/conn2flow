<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'seguranca.php';
require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'modulo-distribuido.php';

/**
 * REQ-353 / BATCH-363 — C-AUTH-002 (IDOR em "Meu perfil"), C-CSRF-001 / C-AUTH-010 (sinalizadores
 * de gravação e de login por GET) e C-DIST-001 (guarda de conta suspensa).
 *
 * `interface.php` roda num processo à parte com dublês (o bootstrap já carrega `gestor.php`/`banco.php`).
 */
final class Req353InterfaceCsrfTest extends TestCase
{
    private $servidorOriginal;
    private $gestorOriginal;
    private $configOriginal;
    private $cookieOriginal;
    private $requestOriginal;
    private $getOriginal;

    protected function setUp(): void
    {
        global $_GESTOR, $_CONFIG;
        $this->servidorOriginal = $_SERVER;
        $this->gestorOriginal = $_GESTOR;
        $this->configOriginal = $_CONFIG;
        $this->cookieOriginal = $_COOKIE;
        $this->requestOriginal = $_REQUEST;
        $this->getOriginal = $_GET;
    }

    protected function tearDown(): void
    {
        global $_GESTOR, $_CONFIG;
        $_SERVER = $this->servidorOriginal;
        $_GESTOR = $this->gestorOriginal;
        $_CONFIG = $this->configOriginal;
        $_COOKIE = $this->cookieOriginal;
        $_REQUEST = $this->requestOriginal;
        $_GET = $this->getOriginal;
    }

    /** @return array{registro: mixed, atualizar: bool} */
    private function rodarEditar(string $funcao, string $metodo, array $request, ?string $forcarId): array
    {
        $script = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req353-' . bin2hex(random_bytes(4)) . '.php';
        $interface = var_export(CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'interface.php', true);
        $req = var_export($request, true);
        $metodo = var_export($metodo, true);
        $funcao = var_export($funcao, true);
        $params = var_export($forcarId === null ? false : ['forcarId' => $forcarId], true);

        file_put_contents($script, <<<PHP
<?php
\$_SERVER['REQUEST_METHOD'] = {$metodo};
\$_REQUEST = {$req};
\$_GESTOR = ['modulo' => 'perfil-usuario', 'opcao' => 'editar'];
function banco_escape_field(\$v) { return addslashes((string) \$v); }
function existe(\$v) { return !empty(\$v); }
function gestor_asset_version(\$id, \$v) { return \$v; }
function gestor_redirecionar_raiz() { throw new RuntimeException('redirect'); }
require {$interface};
\$f = {$funcao};
try { \$f({$params}); } catch (RuntimeException \$e) {}
echo json_encode(['registro' => \$_GESTOR['modulo-registro-id'] ?? null, 'atualizar' => !empty(\$_GESTOR['atualizar-banco'])]);
PHP);

        $saida = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
        unlink($script);
        $dados = json_decode(substr($saida, (int) strpos($saida, '{"registro"')), true);
        self::assertIsArray($dados, 'saída do processo: ' . $saida);

        return $dados;
    }

    // ===== C-AUTH-002

    public function testForcarIdVenceRegistroIdDoCorpoEmPost(): void
    {
        foreach (['interface_editar_iniciar', 'interface_editar_incomum_iniciar', 'interface_visualizar_iniciar'] as $funcao) {
            $r = $this->rodarEditar($funcao, 'POST', ['_gestor-registro-id' => 'admin-alvo', '_gestor-atualizar' => '1'], 'meu-id');
            self::assertSame('meu-id', $r['registro'], $funcao . ': o id forçado deve valer também em POST');
        }
    }

    public function testForcarIdContinuaValendoEmGet(): void
    {
        $r = $this->rodarEditar('interface_editar_iniciar', 'GET', ['id' => 'outro'], 'meu-id');
        self::assertSame('meu-id', $r['registro']);
    }

    public function testSemForcarIdOPostSegueUsandoORegistroDoFormulario(): void
    {
        // Contrato preservado para os demais módulos (usuarios, admin-paginas…), que não usam forcarId.
        $r = $this->rodarEditar('interface_editar_iniciar', 'POST', ['_gestor-registro-id' => 'pagina-7', '_gestor-atualizar' => '1'], null);
        self::assertSame('pagina-7', $r['registro']);
        self::assertTrue($r['atualizar']);
    }

    public function testPerfilUsuarioEditarUsaOUsuarioLogadoENaoORegistroDaRequisicao(): void
    {
        $fonte = (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        $inicio = strpos($fonte, 'function perfil_usuario_editar(){');
        self::assertNotFalse($inicio);
        $trecho = substr($fonte, $inicio, 900);
        self::assertStringContainsString('$usuarioLogado = gestor_usuario();', $trecho);
        self::assertMatchesRegularExpression('/\$id = isset\(\$usuarioLogado\[\'id\'\]\)/', $trecho);
    }

    // ===== C-CSRF-001 / C-AUTH-010

    public function testSinalizadorDeGravacaoEmGetEhRecusado(): void
    {
        foreach (['_gestor-adicionar', '_gestor-atualizar', '_gestor-logar', '_gestor-signup', '_gestor-2fa', '_gestor-autenticate', '_gestor-forgot-password'] as $sinal) {
            self::assertTrue(seguranca_csrf_sinalizador_get_recusar('GET', [$sinal => '1']), $sinal);
            self::assertTrue(seguranca_csrf_sinalizador_get_recusar('head', [$sinal => '']), $sinal);
            self::assertFalse(seguranca_csrf_sinalizador_get_recusar('POST', [$sinal => '1']), $sinal);
        }
        self::assertFalse(seguranca_csrf_sinalizador_get_recusar('GET', ['id' => '7', 'opcao' => 'editar']));
        self::assertFalse(seguranca_csrf_sinalizador_get_recusar('GET', ['_gestor-redefine-password-token' => 'abc']));
    }

    public function testValidadorRecusaGetComSinalizadorMesmoComCookieDeAutenticacao(): void
    {
        global $_GESTOR, $_CONFIG;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GESTOR['caminho'] = ['usuarios', 'adicionar'];
        $_CONFIG['cookie-authname'] = 'c2f_auth_teste';
        $_COOKIE['c2f_auth_teste'] = 'jwt-qualquer';
        $_GET = ['_gestor-adicionar' => '1', 'usuario-perfil' => '1'];
        $_REQUEST = $_GET;

        self::assertFalse(seguranca_csrf_requisicao_validar());
    }

    public function testValidadorRecusaLoginPorGetSemCookie(): void
    {
        global $_GESTOR, $_CONFIG;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GESTOR['caminho'] = ['signin'];
        $_CONFIG['cookie-authname'] = 'c2f_auth_teste';
        unset($_COOKIE['c2f_auth_teste']);
        $_GET = ['_gestor-logar' => '1', 'usuario' => 'x', 'senha' => 'y'];
        $_REQUEST = $_GET;

        self::assertFalse(seguranca_csrf_requisicao_validar());
    }

    public function testValidadorAceitaGetComumENaoMudaPostDeVisitante(): void
    {
        global $_GESTOR, $_CONFIG;
        $_GESTOR['caminho'] = ['usuarios', 'editar'];
        $_CONFIG['cookie-authname'] = 'c2f_auth_teste';
        unset($_COOKIE['c2f_auth_teste']);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id' => '7'];
        $_REQUEST = $_GET;
        self::assertTrue(seguranca_csrf_requisicao_validar());

        // POST de visitante (sem cookie de auth) segue a regra de antes: o formulário público é POST.
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = [];
        $_REQUEST = ['_gestor-signup' => '1'];
        self::assertTrue(seguranca_csrf_requisicao_validar());
    }

    // ===== C-DIST-001

    public function testPedidoDeEscritaDistribuidoReconheceSinalizadorEmGet(): void
    {
        global $_GESTOR;
        $_GESTOR['opcao'] = 'editar';
        $_GESTOR['ajax'] = false;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_REQUEST = ['_gestor-atualizar' => '1'];
        self::assertTrue(modulo_distribuido_pedido_de_escrita());

        $_REQUEST = ['id' => '1'];
        self::assertFalse(modulo_distribuido_pedido_de_escrita());
    }
}

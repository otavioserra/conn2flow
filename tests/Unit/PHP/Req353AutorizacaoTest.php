<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

/**
 * REQ-353 / BATCH-363 — C-AUTH-001 (perfil escolhido pelo `plano` do cadastro público) e
 * C-AUTH-003 (rotas `/_api/project/*` e `/_api/system/*` exigem token de administrador).
 */
final class Req353AutorizacaoTest extends TestCase
{
    private array $envOriginal;
    private $configOriginal;

    protected function setUp(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/hooks.php';
        global $_CONFIG;
        $this->envOriginal = $_ENV;
        $this->configOriginal = $_CONFIG;
    }

    protected function tearDown(): void
    {
        global $_CONFIG;
        $_ENV = $this->envOriginal;
        $_CONFIG = $this->configOriginal;
    }

    private static function fonte(string $relativo): string
    {
        return (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $relativo);
    }

    // ===== C-AUTH-001

    public function testSemListaPermitidaNenhumPlanoEscolhePerfil(): void
    {
        self::assertFalse(perfil_usuario_signup_plano_aceito('administradores', []));
        self::assertFalse(perfil_usuario_signup_plano_aceito('cloud-pro', []));
    }

    public function testPlanoListadoEhAceitoEOutrosNao(): void
    {
        $permitidos = ['cloud-nano', 'cloud-starter'];
        self::assertTrue(perfil_usuario_signup_plano_aceito('cloud-starter', $permitidos));
        self::assertFalse(perfil_usuario_signup_plano_aceito('cloud-pro', $permitidos));
        self::assertFalse(perfil_usuario_signup_plano_aceito('Cloud-Starter', $permitidos));
    }

    public function testAdministradoresNuncaEhAceitoMesmoListado(): void
    {
        self::assertFalse(perfil_usuario_signup_plano_aceito('administradores', ['administradores']));
        self::assertFalse(perfil_usuario_signup_plano_aceito('ADMINISTRADORES', ['ADMINISTRADORES']));
    }

    public function testValoresMalformadosSaoRecusados(): void
    {
        $permitidos = ["x' OR '1'='1", 'a b', ''];
        foreach ([["x' OR '1'='1"], ['a b'], [''], [['cloud-nano']], [null], [str_repeat('a', 101)]] as [$plano]) {
            self::assertFalse(perfil_usuario_signup_plano_aceito($plano, array_merge($permitidos, [str_repeat('a', 101)])));
        }
    }

    public function testListaVemDoEnvEDaConfig(): void
    {
        global $_CONFIG;
        $_ENV['SIGNUP_PLANOS_PERMITIDOS'] = ' cloud-nano , cloud-starter,';
        $_CONFIG['signup-planos-permitidos'] = ['cloud-pro'];

        $lista = perfil_usuario_signup_planos_permitidos();
        sort($lista);
        self::assertSame(['cloud-nano', 'cloud-pro', 'cloud-starter'], $lista);

        unset($_ENV['SIGNUP_PLANOS_PERMITIDOS']);
        $_CONFIG['signup-planos-permitidos'] = '';
        self::assertSame([], perfil_usuario_signup_planos_permitidos());
    }

    public function testCadastroPassaPeloGuardaEFiltraPerfilAtivoENaoAdministrativo(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        $inicio = strpos($fonte, 'function perfil_usuario_signup(){');
        $trecho = substr($fonte, $inicio, 9000);

        self::assertStringContainsString("perfil_usuario_signup_plano_aceito(\$_REQUEST['plano'], perfil_usuario_signup_planos_permitidos())", $trecho);
        self::assertStringContainsString("AND status='A' AND language=", $trecho);
        self::assertStringContainsString("!perfil_usuario_api_perfil_permitido(\$perfil_plano['id_usuarios_perfis'])", $trecho);
    }

    // ===== C-AUTH-003

    public function testPerfisPrivilegiadosPadraoSaoOsDaPoliticaDeEmissao(): void
    {
        unset($_ENV['AUTH_API_ALLOWED_PROFILES']);
        self::assertSame(['1'], usuario_api_perfis_privilegiados());
        self::assertSame(['1', '7'], usuario_api_perfis_privilegiados(' 1, 7 ,'));
    }

    public function testRotaPrivilegiadaRecusaPerfilComum(): void
    {
        $consumidor = ['id_usuarios' => 42, 'id_usuarios_perfis' => '3', 'scope' => 'read write', 'api_token' => true];
        self::assertFalse(usuario_api_rota_privilegiada_autorizada($consumidor, ['1']));
    }

    public function testRotaPrivilegiadaRecusaTokenDistribuidoMesmoDeAdministrador(): void
    {
        $admin = ['id_usuarios' => 1, 'id_usuarios_perfis' => '1', 'scope' => 'distributed'];
        self::assertFalse(usuario_api_rota_privilegiada_autorizada($admin, ['1']));
    }

    public function testRotaPrivilegiadaAceitaSoPatDeAdministrador(): void
    {
        self::assertTrue(usuario_api_rota_privilegiada_autorizada(['id_usuarios' => 1, 'id_usuarios_perfis' => 1, 'scope' => 'read write', 'api_token' => true], ['1']));
        // REQ-375: nenhum token OAuth publica código, nem o do app.
        foreach (['read', 'read write', 'mobile'] as $scope) {
            self::assertFalse(usuario_api_rota_privilegiada_autorizada(['id_usuarios' => 1, 'id_usuarios_perfis' => '1', 'scope' => $scope], ['1']), $scope);
        }
    }

    public function testRotaPrivilegiadaRecusaIdentidadeIncompleta(): void
    {
        self::assertFalse(usuario_api_rota_privilegiada_autorizada(false, ['1']));
        self::assertFalse(usuario_api_rota_privilegiada_autorizada(['id_usuarios_perfis' => '1'], ['1']));
        self::assertFalse(usuario_api_rota_privilegiada_autorizada(['id_usuarios' => 1], ['1']));
    }

    public function testTodoHandlerProjectESystemUsaOGuardaPrivilegiado(): void
    {
        $fonte = self::fonte('controladores/api/api.php');
        preg_match_all('/^function (api_(?:project|system)_\w+)\s*\(/m', $fonte, $m, PREG_OFFSET_CAPTURE);
        self::assertNotEmpty($m[1]);

        $autenticados = 0;
        foreach ($m[1] as $i => [$nome, $pos]) {
            $fim = isset($m[1][$i + 1]) ? $m[1][$i + 1][1] : strlen($fonte);
            $proxima = strpos($fonte, "\nfunction ", $pos + 1);
            if ($proxima !== false && $proxima < $fim) $fim = $proxima;
            $corpo = substr($fonte, $pos, $fim - $pos);
            self::assertStringNotContainsString('api_authenticate(true)', $corpo, $nome . ' não pode usar o guarda genérico');
            if (strpos($corpo, 'api_authenticate_privilegiado()') !== false) $autenticados++;
        }
        // update, recover, run, run_status, runs, system_update, rollback, files, conflicts, resolve.
        self::assertGreaterThanOrEqual(10, $autenticados);
    }
}

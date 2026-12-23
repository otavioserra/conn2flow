<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/Fixtures/OauthApiReq375.php';

/**
 * REQ-375 / BATCH-385 — a renovação genérica (`POST /_api/oauth/refresh`) não amplia o token original.
 *
 * Antes: o par renovado saía sempre com `scope=read`, que `usuario_api_escopos_efetivos()` lê como
 * `read`+`write`+`deploy`. Um administrador logado no app (`mobile`) ou no painel distribuído ganhava deploy.
 */
final class OauthRenovacaoReq375Test extends TestCase
{
    private static OauthApiReq375 $api;

    public static function setUpBeforeClass(): void { self::$api = new OauthApiReq375(); }
    public static function tearDownAfterClass(): void { self::$api->encerrar(); }
    protected function setUp(): void { self::$api->env([]); }

    /** Deploy sem corpo: 401/403 = recusado; qualquer outra resposta = passou pela autorização. */
    private static function deploy(string $token): int
    {
        return self::$api->http('POST', '_api/project/update', $token)[0];
    }

    private static function login(string $usuario = 'admin'): array
    {
        [$status, $json] = self::$api->http('POST', '_api/auth/login', null, ['usuario' => $usuario, 'senha' => OauthApiReq375::SENHA]);
        self::assertSame(200, $status, self::$api->log());
        return $json['data'];
    }

    private static function renovar(string $refresh): array
    {
        return self::$api->http('POST', '_api/oauth/refresh', null, ['refresh_token' => $refresh]);
    }

    public function testRefreshDoAppContinuaMobileSemGanharDeploy(): void
    {
        $sessao = self::login();
        self::assertSame(403, self::deploy($sessao['token']), 'a sessão do app não faz deploy');

        // Duas renovações seguidas: a segunda não pode perder o que a primeira preservou.
        $refresh = $sessao['refresh_token'];
        for ($volta = 1; $volta <= 2; $volta++) {
            [$status, $json] = self::renovar($refresh);
            self::assertSame(200, $status);
            self::assertSame('success', $json['status']);
            self::assertSame(['access_token', 'token_type', 'expires_in', 'refresh_token', 'scope'], array_keys($json['data']), 'contrato lido pelo AuthContext do app');
            self::assertSame(403, self::deploy($json['data']['access_token']), "renovação $volta não ganha deploy");
            self::assertSame('mobile', $json['data']['scope']);
            $refresh = $json['data']['refresh_token'];
        }

        // O app segue pelo próprio contrato: identidade, leitura e escrita no CRUD.
        $token = $json['data']['access_token'];
        self::assertSame(200, self::$api->http('GET', '_api/auth/me', $token)[0]);
        self::assertSame(200, self::$api->http('GET', '_api/admin-categorias', $token)[0]);
        self::assertSame(201, self::$api->http('POST', '_api/admin-categorias', $token, ['nome' => 'Do app', 'id_modulos' => 1])[0], self::$api->log());
        self::assertSame(401, self::renovar($sessao['refresh_token'])[0], 'refresh usado não vale de novo');
    }

    public function testRefreshDistribuidoEhRecusadoNaRotaGenericaESegueValendoNoProprioCanal(): void
    {
        $par = self::$api->fixture('distribuido');
        self::assertSame(403, self::deploy($par['access_token']));

        [$status, $json] = self::renovar($par['refresh_token']);
        self::assertSame(401, $status);
        self::assertArrayNotHasKey('data', $json);

        // Nem com a credencial aceita ele alcança módulo, identidade ou MCP: só o canal HMAC.
        foreach ([['GET', '_api/admin-categorias'], ['POST', '_api/admin-categorias'], ['GET', '_api/auth/me'], ['POST', '_api/mcp']] as [$metodo, $rota]) {
            self::assertSame(403, self::$api->http($metodo, $rota, $par['access_token'], $metodo === 'POST' ? [] : null)[0], $rota);
        }

        // A recusa não consome o refresh: a renovação legítima, pelo HMAC da instalação, funciona.
        [$status, $json] = self::$api->http('POST', 'fixture/central-refresh', null, ['refresh_token' => $par['refresh_token']]);
        self::assertSame(200, $status, self::$api->log());
        $novos = json_decode((string)base64_decode($json['data']['body']), true);
        self::assertSame('distributed', $novos['scope']);
        self::assertSame(403, self::deploy($novos['access_token']));
    }

    public function testTokenDoOauthAntigoNaoRenovaComNenhumEscopo(): void
    {
        foreach (['read', 'read write', 'write', 'mobile', 'read mobile', 'distributed', 'relatorios'] as $scope) {
            foreach ([null, 'legado'] as $marca) {
                $par = self::$api->legado($scope, $marca);
                [$status, $json, $cabecalhos] = self::renovar($par['refresh_token']);
                self::assertSame(401, $status, "$scope/$marca");
                self::assertArrayNotHasKey('data', $json);
                self::assertArrayNotHasKey('location', $cabecalhos);
                self::assertStringContainsString('PAT', $json['message']);
                self::assertSame(401, self::deploy($par['access_token']), "$scope/$marca");
            }
        }
    }
}

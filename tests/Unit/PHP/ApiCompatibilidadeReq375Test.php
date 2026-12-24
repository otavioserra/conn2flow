<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/Fixtures/OauthApiReq375.php';

/**
 * REQ-375 / BATCH-385 — contrato das credenciais na API, por HTTP, com emissores e validadores reais.
 *
 * 401 = credencial que não vale (ausente, inválida, expirada, revogada, dono inativo).
 * 403 = credencial que vale, mas sem escopo ou perfil para a rota.
 */
final class ApiCompatibilidadeReq375Test extends TestCase
{
    private const DEPLOY = ['POST', '_api/project/update'];
    private const LER = ['GET', '_api/admin-categorias'];
    private const GRAVAR = ['POST', '_api/admin-categorias'];
    private const MCP = ['POST', '_api/mcp'];
    private const IDENTIDADE = ['GET', '_api/auth/me'];

    private static OauthApiReq375 $api;

    public static function setUpBeforeClass(): void { self::$api = new OauthApiReq375(); }
    public static function tearDownAfterClass(): void { self::$api->encerrar(); }

    protected function setUp(): void
    {
        self::$api->env([]);
        self::$api->pdo()->exec("UPDATE usuarios SET status='A'; DELETE FROM api_rate_limits");
        @unlink(self::$api->pasta . '/escritas.log');
    }

    private static function codigo(array $rota, ?string $token): int
    {
        $corpo = match ($rota) {
            self::GRAVAR => ['nome' => 'Categoria ' . bin2hex(random_bytes(4)), 'id_modulos' => 1],
            self::MCP => ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            default => null,
        };
        return self::$api->http($rota[0], $rota[1], $token, $corpo, ['Accept: application/json, text/event-stream'])[0];
    }

    /** O deploy sem projeto nem arquivo devolve 400: a autorização passou e nada foi aplicado. */
    private static function assertAutoriza(array $rota, string $token, string $caso = ''): void
    {
        $esperado = $rota === self::DEPLOY ? 400 : ($rota === self::GRAVAR ? 201 : 200);
        self::assertSame($esperado, self::codigo($rota, $token), $caso . ' ' . implode(' ', $rota) . self::$api->log());
    }

    private static function pat(array $escopos, int $usuario = 1): string
    {
        return self::$api->fixture('pat', ['usuario' => $usuario, 'escopos' => $escopos])['token'];
    }

    private static function app(string $usuario = 'admin'): array
    {
        return self::$api->http('POST', '_api/auth/login', null, ['usuario' => $usuario, 'senha' => OauthApiReq375::SENHA])[1]['data'];
    }

    private static function semMarca(string $token): string
    {
        return self::$api->fixture('reassinar', ['token' => $token, 'claims' => ['oauth_canal' => null]])['token'];
    }

    public function testCadaEmissorFixaOProprioCanal(): void
    {
        $pares = [
            'mobile' => ['mobile', array_intersect_key(self::app(), ['token' => 1, 'refresh_token' => 1])],
            'distribuido' => ['distribuido', array_intersect_key(self::$api->fixture('distribuido'), ['access_token' => 1, 'refresh_token' => 1])],
        ];
        foreach ($pares as $caso => [$canal, $tokens]) {
            self::assertCount(2, $tokens, $caso);
            foreach ($tokens as $token) self::assertSame($canal, OauthApiReq375::claims($token)['oauth_canal'], $caso);
        }

        // Nem corpo nem query da renovação mudam o canal ou o escopo.
        [$status, $json] = self::$api->http('POST', '_api/oauth/refresh?oauth_canal=distribuido', null,
            ['refresh_token' => $pares['mobile'][1]['refresh_token'], 'oauth_canal' => 'distribuido', 'scope' => 'write']);
        self::assertSame(200, $status);
        self::assertSame(['mobile', 'mobile'], [OauthApiReq375::claims($json['data']['access_token'])['oauth_canal'], $json['data']['scope']]);
        self::assertSame(401, self::$api->http('POST', '_api/oauth/refresh?oauth_canal=mobile', null, ['refresh_token' => self::$api->legado()['refresh_token'], 'oauth_canal' => 'mobile'])[0]);

        // Emissor que não se declara, ou se declara legado, não emite nada nem deixa linha no banco.
        $antes = (int)self::$api->pdo()->query('SELECT COUNT(*) FROM oauth2_tokens')->fetchColumn();
        foreach ([[], ['oauth_canal' => 'legado'], ['oauth_canal' => 'outro', 'scope' => 'mobile'], ['scope' => 'distributed']] as $pedido) {
            self::assertSame('false', self::$api->http('POST', 'fixture/emitir', null, $pedido)[3], json_encode($pedido));
        }
        self::assertSame($antes, (int)self::$api->pdo()->query('SELECT COUNT(*) FROM oauth2_tokens')->fetchColumn());
    }

    public function testTokenDoOauthAntigoRecebe401EmTodaRotaEIndicaOPat(): void
    {
        $chaves = ['deploy da página' => self::$api->legado()['access_token'], 'página com a marca' => self::$api->legado('read write', 'legado')['access_token'],
            'app anterior à marca' => self::semMarca(self::app()['token']), 'distribuído anterior à marca' => self::semMarca(self::$api->fixture('distribuido')['access_token'])];
        // Nada no `.env` reabre o canal.
        foreach ([[], ['OAUTH_LEGADO_ENCERRADO' => 'false']] as $env) {
            self::$api->env($env);
            foreach ($chaves as $caso => $token) {
                foreach ([self::DEPLOY, self::LER, self::GRAVAR, self::MCP, self::IDENTIDADE, ['GET', '_api/system/status']] as $rota) {
                    [$status, $json, $cabecalhos, $bruto] = self::$api->http($rota[0], $rota[1], $token, null, ['Accept: application/json, text/event-stream']);
                    self::assertSame(401, $status, "$caso $rota[1]");
                    self::assertArrayNotHasKey('location', $cabecalhos);
                    if ($rota !== self::IDENTIDADE) self::assertMatchesRegularExpression('/PAT|Personal Access Token/', $bruto, "$caso $rota[1]");
                }
            }
        }

        // O app antigo só precisa entrar de novo: o contrato que ele lê é o mesmo.
        self::assertSame(401, self::$api->http('POST', '_api/oauth/refresh', null, ['refresh_token' => self::semMarca(self::app()['refresh_token'])])[0]);
        self::assertAutoriza(self::IDENTIDADE, self::app()['token']);
    }

    public function testCredencialQueNaoValeResponde401EmTodaRotaProtegida(): void
    {
        $pdo = self::$api->pdo();
        $valido = self::pat(['read', 'write', 'mcp:read', 'deploy']);
        $expirado = self::pat(['read', 'write', 'mcp:read', 'deploy']);
        $pdo->exec("UPDATE usuarios_api_tokens SET expiracao='2020-01-01 00:00:00' WHERE id_usuarios_api_tokens=(SELECT MAX(id_usuarios_api_tokens) FROM usuarios_api_tokens)");
        $revogado = self::pat(['read', 'write', 'mcp:read', 'deploy']);
        $pdo->exec("UPDATE usuarios_api_tokens SET status='R' WHERE id_usuarios_api_tokens=(SELECT MAX(id_usuarios_api_tokens) FROM usuarios_api_tokens)");
        $oauth = self::app()['token'];
        $oauthExpirado = self::$api->fixture('reassinar', ['token' => $oauth, 'claims' => ['exp' => time() - 10]])['token'];
        $oauthRevogado = self::app()['token'];
        $pdo->prepare('DELETE FROM oauth2_tokens WHERE pubID=?')->execute([OauthApiReq375::claims($oauthRevogado)['pubID']]);
        [$cabecalho, $claims, $assinatura] = explode('.', $oauth);
        $adulterado = $cabecalho . '.' . base64_encode(json_encode(['scope' => 'read deploy'] + json_decode(base64_decode($claims), true))) . '.' . $assinatura;

        $casos = ['ausente' => null, 'lixo' => 'abc', 'PAT inexistente' => 'c2f_pat_' . str_repeat('0', 32), 'PAT expirado' => $expirado, 'PAT revogado' => $revogado,
            'OAuth expirado' => $oauthExpirado, 'OAuth revogado' => $oauthRevogado, 'claim adulterada' => $adulterado,
            'refresh usado como access' => self::app()['refresh_token']];
        foreach ($casos as $caso => $token) {
            foreach ([self::DEPLOY, self::LER, self::GRAVAR, self::MCP] as $rota) self::assertSame(401, self::codigo($rota, $token), $caso . ' ' . $rota[1]);
        }
        self::assertAutoriza(self::LER, $valido);

        $pdo->exec("UPDATE usuarios SET status='I' WHERE id_usuarios=1");
        foreach (['PAT' => $valido, 'OAuth' => $oauth] as $caso => $token) {
            foreach ([self::DEPLOY, self::LER, self::MCP] as $rota) self::assertSame(401, self::codigo($rota, $token), "$caso com dono inativo " . $rota[1]);
        }
    }

    public function testPatValeAIntersecaoDePerfilEEscopo(): void
    {
        $matriz = [
            // [usuário, escopos, autoriza, recusa com 403]
            'admin com deploy' => [1, ['deploy'], [self::DEPLOY], [self::LER, self::GRAVAR, self::MCP]],
            'admin sem deploy' => [1, ['write'], [self::LER, self::GRAVAR], [self::DEPLOY, self::MCP]],
            'admin só leitura' => [1, ['read'], [self::LER], [self::GRAVAR, self::DEPLOY]],
            'comum com deploy' => [2, ['write', 'deploy'], [self::LER, self::GRAVAR], [self::DEPLOY]],
            'perfil sem o módulo' => [3, ['write', 'mcp:read'], [self::MCP], [self::LER, self::GRAVAR, self::DEPLOY]],
            'só MCP' => [1, ['mcp:read'], [self::MCP], [self::LER, self::DEPLOY]],
        ];
        foreach ($matriz as $caso => [$usuario, $escopos, $autoriza, $recusa]) {
            $token = self::pat($escopos, $usuario);
            foreach ($autoriza as $rota) self::assertAutoriza($rota, $token, $caso);
            foreach ($recusa as $rota) self::assertSame(403, self::codigo($rota, $token), $caso . ' ' . $rota[1]);
        }

        // PAT legado: deploy segue valendo; MCP continua exigindo PAT novo.
        $legado = self::pat(['read', 'write']);
        self::$api->pdo()->exec('UPDATE usuarios_api_tokens SET escopos_versao=NULL WHERE id_usuarios_api_tokens=(SELECT MAX(id_usuarios_api_tokens) FROM usuarios_api_tokens)');
        foreach ([self::DEPLOY, self::LER, self::GRAVAR] as $rota) self::assertAutoriza($rota, $legado, 'PAT legado');
        self::assertSame(403, self::codigo(self::MCP, $legado));

        // O PAT que o Host Manager grava nos clientes: escopo antigo `system:update`, sem versão nem validade.
        $hospedagem = self::pat(['read']);
        self::$api->pdo()->exec("UPDATE usuarios_api_tokens SET escopos='[\"system:update\"]', escopos_versao=NULL, expiracao=NULL
            WHERE id_usuarios_api_tokens=(SELECT MAX(id_usuarios_api_tokens) FROM usuarios_api_tokens)");
        self::assertAutoriza(self::DEPLOY, $hospedagem, 'Host Manager');
        self::assertNotContains(self::codigo(['GET', '_api/system/rota-inexistente'], $hospedagem), [401, 403]);
    }

    public function testCanaisInternosFicamNoProprioContrato(): void
    {
        foreach (['app' => self::app()['token'], 'distribuido' => self::$api->fixture('distribuido')['access_token']] as $caso => $token) {
            self::assertSame(403, self::codigo(self::DEPLOY, $token), $caso);
            self::assertSame(403, self::codigo(self::MCP, $token), $caso);
        }
        foreach ([self::LER, self::GRAVAR, self::IDENTIDADE] as $rota) {
            self::assertAutoriza($rota, self::app()['token'], 'app');
            self::assertSame(403, self::codigo($rota, self::$api->fixture('distribuido')['access_token']), 'distribuido ' . $rota[1]);
        }
    }

    public function testAtalhoDaPaginaAntigaResponde410SemRedirecionar(): void
    {
        foreach (['GET', 'POST'] as $metodo) {
            foreach (['_api/oauth/', '_api/oauth', '_api/oauth/authorize'] as $rota) {
                [$status, $json, $cabecalhos] = self::$api->http($metodo, $rota);
                self::assertSame(410, $status, "$metodo $rota");
                self::assertArrayNotHasKey('location', $cabecalhos);
                self::assertStringStartsWith('application/json', $cabecalhos['content-type']);
                self::assertSame('error', $json['status']);
                self::assertStringContainsString('Authorization: Bearer', $json['message']);
            }
        }
        // A renovação continua respondendo como antes.
        self::assertSame(405, self::$api->http('GET', '_api/oauth/refresh')[0]);
        self::assertSame(400, self::$api->http('POST', '_api/oauth/refresh', null, [])[0]);
        self::assertSame(401, self::$api->http('POST', '_api/oauth/refresh', null, ['refresh_token' => 'abc'])[0]);

        foreach (['pt-br', 'en'] as $idioma) {
            $textos = array_column(json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/variables.json"), true), 'value', 'id');
            self::assertNotEmpty($textos['api-oauth-encerrado'] ?? '', $idioma);
        }
    }

    public function testMedicaoAgregadaSemIdentidadeECusto(): void
    {
        $app = self::app();
        $pagina = self::$api->legado();
        $distribuido = self::$api->fixture('distribuido');
        $pat = self::pat(['write', 'mcp:read', 'deploy']);
        self::$api->pdo()->exec('DELETE FROM api_rate_limits');
        @unlink(self::$api->pasta . '/escritas.log');

        self::codigo(self::DEPLOY, $pagina['access_token']);
        self::codigo(self::DEPLOY, $pagina['access_token']);
        self::codigo(self::LER, $app['token']);
        self::codigo(['GET', '_api/nome-inventado'], $pagina['access_token']);
        self::codigo(self::LER, 'abc');
        self::$api->http('POST', '_api/oauth/refresh', null, ['refresh_token' => $app['refresh_token']]);
        self::$api->http('POST', '_api/oauth/refresh', null, ['refresh_token' => $pagina['refresh_token']]);
        self::$api->http('POST', '_api/oauth/refresh', null, ['refresh_token' => 'abc']);
        self::$api->http('POST', 'fixture/central-refresh', null, ['refresh_token' => $distribuido['refresh_token']]);

        $linhas = self::$api->pdo()->query("SELECT route, subject, window_start, request_count FROM api_rate_limits WHERE route LIKE 'USO:%' ORDER BY route")->fetchAll(PDO::FETCH_ASSOC);
        // A credencial encerrada não autentica: entra em `invalido`, junto com a falsa.
        self::assertSame(['USO:distribuido:renovacao' => 1, 'USO:invalido:modulo' => 2, 'USO:invalido:project' => 2, 'USO:invalido:renovacao' => 2,
            'USO:mobile:modulo' => 1, 'USO:mobile:renovacao' => 1],
            array_map('intval', array_column($linhas, 'request_count', 'route')));
        self::assertSame(['agregado'], array_values(array_unique(array_column($linhas, 'subject'))));
        foreach ($linhas as $linha) self::assertSame(0, (int)$linha['window_start'] % 86400);

        // Custo: PAT granular, rota pública e chamada sem credencial não geram escrita da medição.
        @unlink(self::$api->pasta . '/escritas.log');
        self::codigo(self::DEPLOY, $pat);
        self::codigo(self::MCP, $pat);
        self::codigo(self::LER, null);
        self::codigo(['GET', '_api/status'], $pagina['access_token']);
        self::assertStringNotContainsString('USO:', (string)file_get_contents(self::$api->pasta . '/escritas.log'));
    }

    public function testFalhaDaMedicaoNaoDerrubaARequisicaoNemRegistraCredencial(): void
    {
        $app = self::app();
        $app['access_token'] = $app['token'];
        foreach (['false', 'lanca'] as $modo) {
            self::$api->env(['C2F_TESTE_FALHA_MEDICAO' => $modo]);
            self::assertAutoriza(self::LER, $app['access_token'], $modo);
            [$status, $json] = self::$api->http('POST', '_api/oauth/refresh', null, ['refresh_token' => $app['refresh_token']]);
            self::assertSame(200, $status, $modo);
            $app = $json['data'];
        }
        $log = self::$api->log();
        self::assertStringContainsString('Falha na medição de uso da API (RuntimeException)', $log);
        self::assertStringNotContainsString($app['access_token'], $log);
        self::assertStringNotContainsString('c2f_pat_', $log);
        self::assertDoesNotMatchRegularExpression('/PHP (Warning|Notice|Deprecated|Fatal)/', $log);
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

/**
 * REQ-356 / BATCH-366 (BL-074 fatia 1) — escopos granulares de Personal Access Token.
 *
 * Cobre o modelo (catálogo, implicações, mapeamento legado), a tabela de rotas, a recusa de token na
 * URL e os guardas do controlador `api.php` num processo à parte (`tests/Fixtures/ApiEscoposHarness.php`):
 * escopo ausente → 403, PAT legado compatível, C-AUTH-003 (admin + `deploy`) e PAT de perfil sem
 * vínculo ao módulo.
 */
final class Req356EscoposTokenTest extends TestCase
{
    private array $envOriginal;

    protected function setUp(): void
    {
        $this->envOriginal = $_ENV;
    }

    protected function tearDown(): void
    {
        $_ENV = $this->envOriginal;
    }

    private static function pat(array $escopos, ?int $versao = 2, string $perfil = '1'): array
    {
        return ['id_usuarios' => 7, 'id_usuarios_perfis' => $perfil, 'scope' => implode(' ', $escopos), 'api_token' => true, 'escopos_versao' => $versao];
    }

    /** Roda um cenário no arnês e devolve [corpo, http, log]. */
    private static function cenario(array $cenario): array
    {
        $script = CONN2FLOW_ROOT . '/tests/Fixtures/ApiEscoposHarness.php';
        putenv('API_ESCOPOS_CENARIO=' . json_encode($cenario));
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $linhas, $status);
        } finally {
            putenv('API_ESCOPOS_CENARIO');
        }
        $saida = implode("\n", $linhas);
        self::assertMatchesRegularExpression('/\nHTTP:(\d+)\nLOG:([A-Za-z0-9+\/=]*)$/', $saida, $saida);
        preg_match('/\nHTTP:(\d+)\nLOG:([A-Za-z0-9+\/=]*)$/', $saida, $m);
        $json = substr($saida, 0, strrpos($saida, "\nHTTP:"));
        $corpo = json_decode($json, true);
        self::assertIsArray($corpo, $saida);
        return [$corpo, (int)$m[1], (string)base64_decode($m[2])];
    }

    // ===== Modelo de escopos

    public function testCatalogoCanonico(): void
    {
        self::assertSame(['read', 'write', 'mcp:read', 'mcp:write', 'mcp:delete', 'deploy'], usuario_api_escopos_catalogo());
    }

    public function testNormalizarAplicaImplicacoesOrdemEDescartaDesconhecidos(): void
    {
        self::assertSame(['read', 'write'], usuario_api_escopos_normalizar(['write']));
        self::assertSame(['mcp:read', 'mcp:write', 'mcp:delete'], usuario_api_escopos_normalizar(['MCP:DELETE']));
        self::assertSame(['read', 'deploy'], usuario_api_escopos_normalizar('deploy, read read'));
        self::assertSame([], usuario_api_escopos_normalizar(['admin', 'mobile', 'distributed', '*', null, ['read']]));
        self::assertSame([], usuario_api_escopos_normalizar(null));
    }

    public function testPatGranularValeExatamenteOsEscoposGravados(): void
    {
        $ia = self::pat(['mcp:read', 'mcp:write']);
        self::assertSame(['mcp:read', 'mcp:write'], usuario_api_escopos_efetivos($ia));
        self::assertTrue(usuario_api_escopo_permite($ia, 'mcp:write'));
        self::assertFalse(usuario_api_escopo_permite($ia, 'mcp:delete'));
        self::assertFalse(usuario_api_escopo_permite($ia, 'read'));
        self::assertFalse(usuario_api_escopo_permite($ia, 'write'));
        self::assertFalse(usuario_api_escopo_permite($ia, 'deploy'));
        self::assertTrue(usuario_api_token_granular($ia));
    }

    public function testPatLegadoMantemOComportamentoAnteriorSemMcp(): void
    {
        // Antes da REQ-356 os escopos só valiam no api-crud; project/system e hooks não os checavam.
        foreach ([['read'], [], ['read', 'write', 'deploy']] as $gravados) {
            $legado = self::pat($gravados, null);
            self::assertSame(['read', 'write', 'deploy'], usuario_api_escopos_efetivos($legado));
            self::assertFalse(usuario_api_escopo_permite($legado, 'mcp:read'));
            self::assertFalse(usuario_api_token_granular($legado));
        }
        self::assertSame(['read', 'write', 'deploy'], usuario_api_escopos_efetivos(self::pat(['read'], 1)));
    }

    public function testTokensOauthMapeiamSemMcpESemDeployNaSessaoDoApp(): void
    {
        $base = ['id_usuarios' => 3, 'id_usuarios_perfis' => '1'];
        self::assertSame(['read', 'write'], usuario_api_escopos_efetivos($base + ['scope' => 'mobile']));
        self::assertSame(['read', 'write'], usuario_api_escopos_efetivos($base + ['scope' => 'distributed']));
        self::assertSame(['read', 'write', 'deploy'], usuario_api_escopos_efetivos($base + ['scope' => 'read']));
        // Um token OAuth não ganha MCP pedindo o escopo na URL do oauth-authenticate.
        self::assertFalse(usuario_api_escopo_permite($base + ['scope' => 'mcp:read mcp:write'], 'mcp:read'));
    }

    public function testListaProntaVindaDeForaNaoEhConfiavel(): void
    {
        $auth = self::pat(['read']) + ['escopos' => ['deploy', 'mcp:delete']];
        self::assertFalse(usuario_api_escopo_permite($auth, 'deploy'));
        self::assertFalse(usuario_api_escopo_permite(false, 'read'));
        self::assertFalse(usuario_api_escopo_permite(['scope' => 'read'], 'read'));
        self::assertFalse(usuario_api_escopo_permite(self::pat(['read']), 'inexistente'));
    }

    // ===== Tabela de rotas

    public function testEscopoExigidoPorRota(): void
    {
        self::assertSame('deploy', usuario_api_rota_escopo_exigido('project', 'POST'));
        self::assertSame('deploy', usuario_api_rota_escopo_exigido('system', 'GET'));
        self::assertSame('mcp:read', usuario_api_rota_escopo_exigido('mcp', 'POST'));
        self::assertSame('read', usuario_api_rota_escopo_exigido('admin-categorias', 'GET'));
        self::assertSame('read', usuario_api_rota_escopo_exigido('admin-categorias', 'head'));
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $metodo) {
            self::assertSame('write', usuario_api_rota_escopo_exigido('admin-categorias', $metodo));
        }
        foreach (['auth', 'oauth', 'status', 'health', 'v1', 'modulo-distribuido'] as $publica) {
            self::assertNull(usuario_api_rota_escopo_exigido($publica, 'POST'));
        }
    }

    // ===== Token na URL

    public function testTokenNaQueryEhDetectado(): void
    {
        self::assertTrue(usuario_api_query_contem_token(['access_token' => 'x']));
        self::assertTrue(usuario_api_query_contem_token(['Token' => 'x']));
        self::assertTrue(usuario_api_query_contem_token(['q' => 'c2f_pat_abc123']));
        self::assertTrue(usuario_api_query_contem_token(['filtro' => ['x' => 'C2F_PAT_abc']]));
        self::assertTrue(usuario_api_query_contem_token(['h' => 'Bearer eyJ']));
        self::assertFalse(usuario_api_query_contem_token(['page' => '2', 'search' => 'tokenização', 'language' => 'pt-br']));
        self::assertFalse(usuario_api_query_contem_token('access_token=x'));
    }

    public function testTokenNaQueryResponde400SemEcoarNemLogar(): void
    {
        [$corpo, $http, $log] = self::cenario([
            'metodo' => 'GET', 'caminho' => ['_api', 'admin-categorias'], 'chamada' => 'rota',
            'get' => ['access_token' => 'c2f_pat_segredo123'],
        ]);
        self::assertSame(400, $http);
        self::assertSame('var:api-crud-token-em-query', $corpo['message']);
        self::assertStringNotContainsString('segredo123', json_encode($corpo));
        self::assertStringNotContainsString('segredo123', $log);
    }

    public function testControladorSoLeOBearerDoCabecalho(): void
    {
        $api = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api.php'));
        $inicio = strpos($api, 'function api_bearer_token()');
        $corpo = substr($api, $inicio, strpos($api, "\n}\n", $inicio) - $inicio);
        self::assertStringContainsString('HTTP_AUTHORIZATION', $corpo);
        self::assertDoesNotMatchRegularExpression('/\$_(GET|REQUEST|POST)\b/', $corpo);
        // Nenhum error_log da API recebe o token ou o cabeçalho.
        preg_match_all('/error_log\(([^;]*)\);/', $api, $m);
        foreach ($m[1] as $argumento) {
            self::assertDoesNotMatchRegularExpression('/\$token|HTTP_AUTHORIZATION|bearer/i', $argumento);
        }
    }

    // ===== Guardas do controlador

    public function testEscopoAusenteResponde403ComONecessario(): void
    {
        [$corpo, $http] = self::cenario([
            'metodo' => 'POST', 'caminho' => ['_api', 'admin-categorias', ''], 'chamada' => 'modulo',
            'token' => 'c2f_pat_leitor', 'auth' => self::pat(['read']), 'modulos' => ['admin-categorias'],
        ]);
        self::assertSame(403, $http);
        self::assertSame('var:api-crud-escopo-insuficiente', $corpo['message']);
        self::assertSame('write', $corpo['details']['necessario']);

        // Token só de MCP não usa a API REST.
        [$corpo, $http] = self::cenario([
            'metodo' => 'GET', 'caminho' => ['_api', 'admin-categorias', ''], 'chamada' => 'modulo',
            'token' => 'c2f_pat_ia', 'auth' => self::pat(['mcp:read', 'mcp:write']), 'modulos' => ['admin-categorias'],
        ]);
        self::assertSame(403, $http);
        self::assertSame('read', $corpo['details']['necessario']);
    }

    public function testEscopoPresenteEPerfilComAcessoPassa(): void
    {
        [$corpo, $http] = self::cenario([
            'metodo' => 'PATCH', 'caminho' => ['_api', 'admin-categorias', 'x'], 'chamada' => 'modulo',
            'token' => 'c2f_pat_escritor', 'auth' => self::pat(['write']), 'modulos' => ['admin-categorias'],
        ]);
        self::assertSame(200, $http);
        self::assertTrue($corpo['data']['passou']);
    }

    public function testPatGranularDePerfilSemVinculoAoModuloEhRecusado(): void
    {
        [$corpo, $http] = self::cenario([
            'metodo' => 'GET', 'caminho' => ['_api', 'admin-usuarios', ''], 'chamada' => 'modulo',
            'token' => 'c2f_pat_comum', 'auth' => self::pat(['read', 'write'], 2, '3'), 'modulos' => ['admin-categorias'],
        ]);
        self::assertSame(403, $http);
        self::assertSame('var:api-crud-perfil-sem-modulo', $corpo['message']);
    }

    public function testPatLegadoContinuaPassandoNoHookComoAntes(): void
    {
        // Legado gravado só com `read` fazendo POST: antes passava pelo controlador (o api-crud aplica
        // os escopos gravados por conta própria); continua passando, sem exigir vínculo ao módulo.
        [$corpo, $http] = self::cenario([
            'metodo' => 'POST', 'caminho' => ['_api', 'host-manager', 'acao'], 'chamada' => 'modulo',
            'token' => 'c2f_pat_legado', 'auth' => self::pat(['read'], null), 'modulos' => [],
        ]);
        self::assertSame(200, $http);
        self::assertTrue($corpo['data']['passou']);
    }

    public function testCAuth003ExigeAdministradorEEscopoDeploy(): void
    {
        unset($_ENV['AUTH_API_ALLOWED_PROFILES']);

        // Admin com PAT granular sem `deploy`: 403 pelo escopo.
        [$corpo, $http] = self::cenario(['chamada' => 'privilegiado', 'token' => 'c2f_pat_a', 'auth' => self::pat(['read', 'write'])]);
        self::assertSame(403, $http);
        self::assertSame('deploy', $corpo['details']['necessario']);

        // Admin com `deploy`: passa.
        [$corpo, $http] = self::cenario(['chamada' => 'privilegiado', 'token' => 'c2f_pat_b', 'auth' => self::pat(['deploy'])]);
        self::assertSame(200, $http);

        // Admin com PAT legado: passa (compatibilidade do deploy pelo CLI).
        [, $http] = self::cenario(['chamada' => 'privilegiado', 'token' => 'c2f_pat_c', 'auth' => self::pat(['read'], null)]);
        self::assertSame(200, $http);

        // Sessão do app (`mobile`) de administrador: sem `deploy`.
        [, $http] = self::cenario(['chamada' => 'privilegiado', 'token' => 'jwt.mobile', 'auth' => ['id_usuarios' => 1, 'id_usuarios_perfis' => '1', 'scope' => 'mobile']]);
        self::assertSame(403, $http);
    }

    public function testNaoAdminNaoAlcancaProjectMesmoComDeploy(): void
    {
        [$corpo, $http] = self::cenario(['chamada' => 'privilegiado', 'token' => 'c2f_pat_d', 'auth' => self::pat(['deploy'], 2, '3')]);
        self::assertSame(403, $http);
        self::assertArrayNotHasKey('details', $corpo);
    }

    public function testSemTokenOuTokenInvalidoResponde401(): void
    {
        [, $http] = self::cenario(['chamada' => 'modulo', 'caminho' => ['_api', 'admin-categorias', '']]);
        self::assertSame(401, $http);
        [, $http] = self::cenario(['chamada' => 'modulo', 'caminho' => ['_api', 'admin-categorias', ''], 'token' => 'c2f_pat_x', 'auth' => null]);
        self::assertSame(401, $http);
    }

    // ===== Tela do perfil

    public function testTelaOfereceDeploySoAPerfilPrivilegiado(): void
    {
        unset($_ENV['AUTH_API_ALLOWED_PROFILES']);
        self::assertContains('deploy', perfil_usuario_api_escopos_oferecidos(['id_usuarios_perfis' => 1]));
        $comum = perfil_usuario_api_escopos_oferecidos(['id_usuarios_perfis' => 3]);
        self::assertNotContains('deploy', $comum);
        self::assertContains('mcp:write', $comum);
        self::assertSame('mcp-delete', perfil_usuario_api_escopo_slug('mcp:delete'));
    }

    public function testGerarSemEscopoValidoNaoExecuta(): void
    {
        self::assertFalse(usuario_api_token_gerar(7, 'Sem escopo', []));
        self::assertFalse(usuario_api_token_gerar(7, 'Desconhecido', ['admin', 'mobile']));
    }

    public function testVariaveisDaTelaEmPtBrEEn(): void
    {
        $json = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.json'), true);
        $ids = ['api-tokens-scopes-required', 'api-tokens-scopes-help', 'api-tokens-preset-ai', 'api-tokens-preset-readonly',
            'api-tokens-preset-help', 'api-tokens-col-scopes', 'api-tokens-legacy', 'api-tokens-legacy-help'];
        foreach (usuario_api_escopos_catalogo() as $escopo) {
            $ids[] = 'api-tokens-scope-' . perfil_usuario_api_escopo_slug($escopo);
            $ids[] = 'api-tokens-scope-' . perfil_usuario_api_escopo_slug($escopo) . '-help';
        }
        foreach (['pt-br', 'en'] as $idioma) {
            $valores = [];
            foreach ($json['resources'][$idioma]['variables'] as $v) $valores[$v['id']] = $v['value'];
            foreach ($ids as $id) self::assertNotSame('', $valores[$id] ?? '', "$id ausente em $idioma");
        }
    }

    public function testComponenteSemSelectDentroDeLabelEComBlocosDeEscopo(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/perfil-usuario/resources/$idioma/components/perfil-usuario-api-tokens/perfil-usuario-api-tokens.html");
            self::assertDoesNotMatchRegularExpression('/<label\b(?:(?!<\/label>).)*<select\b/s', $html);
            foreach (['escopo', 'escopo-chip', 'escopo-legado'] as $bloco) {
                self::assertStringContainsString("<!-- $bloco < -->", $html);
            }
            self::assertStringContainsString('data-api-token-preset="mcp:read mcp:write"', $html);
            self::assertStringContainsString('data-token-situacao', $html);
            preg_match_all('/<select\b[^>]*>/', $html, $selects);
            foreach ($selects[0] as $tag) self::assertStringContainsString('data-c2f-select', $tag);
        }
    }

    public function testMigracaoIdempotenteENaoDestrutiva(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/db/migrations/20261214150000_add_escopos_versao_to_usuarios_api_tokens.php');
        self::assertStringContainsString("hasColumn('escopos_versao')", $fonte);
        self::assertStringContainsString("hasTable('usuarios_api_tokens')", $fonte);
        self::assertDoesNotMatchRegularExpression('/removeColumn|->drop\(|DELETE|UPDATE\s/i', $fonte);
    }
}

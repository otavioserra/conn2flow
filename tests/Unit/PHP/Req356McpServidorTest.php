<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-356 / BATCH-366 (BL-073) — servidor MCP remoto em `/_api/mcp/`.
 *
 * Cenários em processo à parte:
 *  - `tests/Fixtures/ApiMcpHarness.php`: SQLite em memória, motor api-crud real, escopos reais.
 *  - `tests/Fixtures/ApiMcpRotaHarness.php`: roteador `api_route_request()` e `api_autorizar()`.
 *
 * Cobre o protocolo (initialize, notificações, ping, tools/list, tools/call, erros JSON-RPC, versão),
 * o transporte (Origin, GET 405, Accept, 401), o escopo (PAT legado, OAuth mobile, mcp:write,
 * mcp:delete), o RBAC, a auditoria sem segredos e os ajustes da revisão da BL-074 (MÉDIO 1 e 3).
 */
final class Req356McpServidorTest extends TestCase
{
    private static string $plugins;

    public static function setUpBeforeClass(): void
    {
        // Plugin com exclusão DEFINITIVA no manifesto: o MCP precisa recusar (DEC-136).
        self::$plugins = sys_get_temp_dir() . '/req356-mcp-plugins-' . getmypid();
        $dir = self::$plugins . '/plug-teste/modules/itens-teste';
        @mkdir($dir, 0777, true);
        file_put_contents($dir . '/itens-teste.json', json_encode([
            'versao' => '1.0.0',
            'tabela' => [
                'nome' => 'itens_teste', 'id' => 'id', 'id_numerico' => 'id_itens_teste', 'status' => 'status',
                'versao' => 'versao', 'data_criacao' => 'data_criacao', 'data_modificacao' => 'data_modificacao',
            ],
            'api' => ['crud' => ['campos' => ['titulo'], 'obrigatorios' => ['titulo'], 'id_origem' => 'titulo', 'idioma' => true, 'exclusao' => 'definitiva']],
        ]));
    }

    public static function tearDownAfterClass(): void
    {
        $dir = self::$plugins . '/plug-teste/modules/itens-teste';
        @unlink($dir . '/itens-teste.json');
        @rmdir($dir);
        @rmdir(self::$plugins . '/plug-teste/modules');
        @rmdir(self::$plugins . '/plug-teste');
        @rmdir(self::$plugins);
    }

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) self::markTestSkipped('pdo_sqlite indisponível.');
    }

    /** Roda um cenário no arnês do servidor e devolve [http, corpo decodificado|null, log, saida]. */
    private function mcp(string $codigo, array $negados = []): array
    {
        $script = "<?php\nrequire " . var_export(CONN2FLOW_ROOT . '/tests/Fixtures/ApiMcpHarness.php', true) . ";\n" . $codigo . "\n";
        $arquivo = tempnam(sys_get_temp_dir(), 'req356-mcp-');
        try {
            file_put_contents($arquivo, $script);
            putenv('API_CRUD_PLUGINS=' . self::$plugins);
            putenv('API_CRUD_NEGADOS=' . json_encode($negados));
            putenv('API_CRUD_ACESSO_REAL=');
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $linhas);
        } finally {
            putenv('API_CRUD_PLUGINS');
            putenv('API_CRUD_NEGADOS');
            unlink($arquivo);
        }
        $saida = implode("\n", $linhas);
        $r = json_decode($saida, true);
        self::assertIsArray($r, $saida);
        self::assertSame([], $r['avisos'], 'Avisos do PHP: ' . json_encode($r['avisos']));
        $corpo = $r['corpo'] === '' ? null : json_decode($r['corpo'], true);
        if ($r['corpo'] !== '') self::assertIsArray($corpo, $r['corpo']);
        return [$r['http'], $corpo, $r['log'], $r['saida']];
    }

    /** Roda um cenário no arnês do roteador. */
    private function rota(array $cenario): array
    {
        putenv('API_MCP_ROTA_CENARIO=' . json_encode($cenario));
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(CONN2FLOW_ROOT . '/tests/Fixtures/ApiMcpRotaHarness.php') . ' 2>&1', $linhas);
        } finally {
            putenv('API_MCP_ROTA_CENARIO');
        }
        $r = json_decode(implode("\n", $linhas), true);
        self::assertIsArray($r, implode("\n", $linhas));
        return [$r['http'], json_decode($r['corpo'], true), $r['log'], $r['acessos']];
    }

    private static function pat(array $escopos): string
    {
        return 'mcp_token(mcp_pat(' . var_export($escopos, true) . '));';
    }

    // ===== Handshake e protocolo

    public function testInitializeNegociaVersaoESemSessao(): void
    {
        [$http, $corpo] = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']]]);");
        self::assertSame(200, $http);
        self::assertSame(1, $corpo['id']);
        self::assertSame('2025-06-18', $corpo['result']['protocolVersion']);
        self::assertSame(['tools' => ['listChanged' => false]], $corpo['result']['capabilities']);
        self::assertSame('conn2flow', $corpo['result']['serverInfo']['name']);
        self::assertNotSame('api-mcp-instrucoes', $corpo['result']['instructions']);

        [, $corpo] = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 'a', 'method' => 'initialize', 'params' => ['protocolVersion' => '1999-01-01']]);");
        self::assertSame('2025-11-25', $corpo['result']['protocolVersion']);

        // Sem estado: nenhum Mcp-Session-Id é emitido.
        $controlador = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api-mcp.php');
        self::assertStringNotContainsStringIgnoringCase('Mcp-Session-Id:', $controlador);
    }

    public function testNotificacaoResponde202SemCorpoEPingVazio(): void
    {
        [$http, $corpo] = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);");
        self::assertSame(202, $http);
        self::assertNull($corpo);

        [$http, , , ] = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'ping']);");
        self::assertSame(200, $http);
        $r = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'ping']);");
        self::assertSame([], $r[1]['result']);
    }

    public function testToolsListFiltraPeloEscopoComEsquemaEAnotacoes(): void
    {
        $nomes = function (array $escopos): array {
            [, $corpo] = $this->mcp(self::pat($escopos) . "mcp_http(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], ['MCP-Protocol-Version' => '2025-11-25']);");
            foreach ($corpo['result']['tools'] as $t) {
                self::assertSame('object', $t['inputSchema']['type'], $t['name']);
                self::assertIsBool($t['annotations']['readOnlyHint']);
                self::assertArrayNotHasKey('executor', $t);
                self::assertArrayNotHasKey('escopo', $t);
            }
            return array_column($corpo['result']['tools'], 'name');
        };

        $leitura = ['listar_modulos', 'descrever_modulo', 'listar_registros', 'ler_registro', 'listar_paginas', 'ler_pagina'];
        self::assertSame($leitura, $nomes(['mcp:read']));
        self::assertSame(array_merge($leitura, ['criar_registro', 'atualizar_registro', 'mudar_status']), $nomes(['mcp:write']));
        self::assertContains('excluir_registro', $nomes(['mcp:delete']));
    }

    public function testErrosJsonRpc(): void
    {
        $caso = function (string $mensagem, array $cab = []) {
            return $this->mcp(self::pat(['mcp:read']) . 'mcp_http(' . var_export($mensagem, true) . ', ' . var_export($cab, true) . ');');
        };

        [$http, $c] = $caso('{"jsonrpc":"2.0",');
        self::assertSame([400, -32700], [$http, $c['error']['code']]);
        self::assertNull($c['id']);

        [$http, $c] = $caso('[{"jsonrpc":"2.0","id":1,"method":"ping"}]');
        self::assertSame([400, -32600], [$http, $c['error']['code']]);

        [$http, $c] = $caso('{"id":1,"method":"ping"}');
        self::assertSame([400, -32600], [$http, $c['error']['code']]);

        [$http, $c] = $caso('{"jsonrpc":"2.0","id":null,"method":"ping"}');
        self::assertSame([400, -32600], [$http, $c['error']['code']]);

        [$http, $c] = $caso('{"jsonrpc":"2.0","id":5,"method":"resources/list"}');
        self::assertSame([200, -32601, 5], [$http, $c['error']['code'], $c['id']]);

        [$http, $c] = $caso('{"jsonrpc":"2.0","id":6,"method":"tools/call","params":{"name":"apagar_tudo"}}');
        self::assertSame([200, -32602], [$http, $c['error']['code']]);

        [$http, $c] = $caso('{"jsonrpc":"2.0","id":7,"method":"tools/call","params":[1,2]}');
        self::assertSame(-32602, $c['error']['code']);

        [$http, $c] = $caso('{"jsonrpc":"2.0","id":8,"method":"tools/call","params":{"name":"ler_registro","arguments":"x"}}');
        self::assertSame(-32602, $c['error']['code']);

        // Versão do protocolo não suportada no cabeçalho: 400 com as versões aceitas (cliente de dupla era cai para o initialize).
        [$http, $c] = $caso('{"jsonrpc":"2.0","id":9,"method":"tools/list"}', ['MCP-Protocol-Version' => '2026-07-28']);
        self::assertSame([400, -32600], [$http, $c['error']['code']]);
        self::assertSame(['2025-11-25', '2025-06-18', '2025-03-26'], $c['error']['data']['supported']);
    }

    // ===== Transporte e autenticação

    public function testOriginInvalidoResponde403EValidoPassa(): void
    {
        $ping = "mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Origin' => %s]);";
        foreach (['https://evil.test' => 403, 'null' => 403, 'http://site.test' => 403, 'https://site.test' => 200, 'https://SITE.test:443' => 200, 'https://painel.test' => 200] as $origem => $esperado) {
            [$http, $c] = $this->mcp(self::pat(['mcp:read']) . sprintf($ping, var_export($origem, true)));
            self::assertSame($esperado, $http, $origem);
            if ($esperado === 403) self::assertArrayNotHasKey('id', array_filter($c, fn ($v) => $v !== null));
        }
    }

    public function testGetEDeleteRespondem405(): void
    {
        foreach (['GET', 'DELETE', 'PUT'] as $metodo) {
            [$http, $c] = $this->mcp(self::pat(['mcp:read']) . "mcp_http('', [], '$metodo');");
            self::assertSame(405, $http, $metodo);
            self::assertNull($c);
        }
        [$http] = $this->rota(['metodo' => 'GET', 'caminho' => ['_api', 'mcp']]);
        self::assertSame(405, $http, 'GET pelo roteador');
    }

    public function testSemTokenOuInvalidoResponde401(): void
    {
        [$http, $c] = $this->mcp("mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);");
        self::assertSame(401, $http);
        self::assertSame(-32001, $c['error']['code']);

        [$http] = $this->mcp("mcp_token(null); mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);");
        self::assertSame(401, $http);

        [$http] = $this->rota(['metodo' => 'POST', 'caminho' => ['_api', 'mcp']]);
        self::assertSame(401, $http, 'POST sem token pelo roteador');

        $controlador = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api-mcp.php');
        self::assertStringContainsString('WWW-Authenticate: Bearer realm="conn2flow-mcp"', $controlador);
    }

    public function testPatLegadoOauthMobileEPatSemMcpSaoRecusados(): void
    {
        $identidades = [
            'legado' => ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'read write', 'api_token' => true, 'api_token_id' => 1, 'escopos_versao' => null],
            'mobile' => ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'mobile'],
            'oauth-pedindo-mcp' => ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'mcp:read mcp:write'],
            'pat-rest' => ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'read write', 'api_token' => true, 'api_token_id' => 2, 'escopos_versao' => 2],
        ];
        foreach ($identidades as $nome => $auth) {
            [$http, $c] = $this->mcp('mcp_token(' . var_export($auth, true) . "); mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);");
            self::assertSame(403, $http, $nome);
            self::assertSame('mcp:read', $c['details']['necessario'] ?? $c['error']['data']['necessario'] ?? null, $nome);
        }

        [$http, $c] = $this->rota(['metodo' => 'POST', 'caminho' => ['_api', 'mcp'], 'token' => 'c2f_pat_legado', 'auth' => $identidades['legado']]);
        self::assertSame(403, $http);
        self::assertSame('mcp:read', $c['details']['necessario']);
    }

    public function testAcceptSemJsonResponde406(): void
    {
        [$http] = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Accept' => 'text/html']);");
        self::assertSame(406, $http);
        [$http] = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Accept' => 'application/json, text/event-stream']);");
        self::assertSame(200, $http);
    }

    // ===== Ferramentas: escopo, RBAC, validação

    public function testPatSemMcpWriteNaoMuta(): void
    {
        [, $c, , $saida] = $this->mcp(self::pat(['mcp:read']) . <<<'PHP'
ao_final(function () { $GLOBALS['saida'] = linha("SELECT COUNT(*) AS n FROM categorias"); });
mcp_chamar('criar_registro', ['modulo' => 'admin-categorias', 'dados' => ['nome' => 'Invasora']]);
PHP);
        $r = $c['result'];
        self::assertTrue($r['isError']);
        self::assertSame(403, $r['structuredContent']['erro']);
        self::assertSame('mcp:write', $r['structuredContent']['detalhes']['necessario']);
        self::assertSame(0, (int)$saida['n']);

        // mcp:write sem mcp:delete não exclui.
        [, $c] = $this->mcp(self::pat(['mcp:write']) . "req('POST', '', [], ['nome' => 'Base']); mcp_chamar('excluir_registro', ['modulo' => 'admin-categorias', 'id' => 'base']);");
        self::assertTrue($c['result']['isError']);
        self::assertSame('mcp:delete', $c['result']['structuredContent']['detalhes']['necessario']);
    }

    public function testEscritaComEscopoCriaAtualizaEMudaStatus(): void
    {
        [, $c] = $this->mcp(self::pat(['mcp:write']) . "mcp_chamar('criar_registro', ['modulo' => 'admin-categorias', 'dados' => ['nome' => 'Nova Categoria']]);");
        self::assertFalse($c['result']['isError'], json_encode($c));
        self::assertSame('nova-categoria', $c['result']['structuredContent']['id']);
        self::assertJson($c['result']['content'][0]['text']);

        [, $c] = $this->mcp(self::pat(['mcp:write']) . "req('POST', '', [], ['nome' => 'Base']); mcp_chamar('atualizar_registro', ['modulo' => 'admin-categorias', 'id' => 'base', 'dados' => ['nome' => 'Base 2'], 'versao' => 1]);");
        self::assertFalse($c['result']['isError'], json_encode($c));
        self::assertSame('Base 2', $c['result']['structuredContent']['nome']);

        [, $c] = $this->mcp(self::pat(['mcp:write']) . "req('POST', '', [], ['nome' => 'Base']); mcp_chamar('atualizar_registro', ['modulo' => 'admin-categorias', 'id' => 'base', 'dados' => ['nome' => 'X'], 'versao' => 9]);");
        self::assertSame(409, $c['result']['structuredContent']['erro']);

        [, $c] = $this->mcp(self::pat(['mcp:write']) . "req('POST', '', [], ['nome' => 'Base']); mcp_chamar('mudar_status', ['modulo' => 'admin-categorias', 'id' => 'base', 'status' => 'I']);");
        self::assertSame('I', $c['result']['structuredContent']['status']);
    }

    public function testExclusaoSempreLogicaComMcpDelete(): void
    {
        [, $c, , $saida] = $this->mcp(self::pat(['mcp:delete']) . <<<'PHP'
req('POST', '', [], ['nome' => 'Base']);
ao_final(function () { $GLOBALS['saida'] = linha("SELECT status FROM categorias WHERE id='base'"); });
mcp_chamar('excluir_registro', ['modulo' => 'admin-categorias', 'id' => 'base']);
PHP);
        self::assertFalse($c['result']['isError'], json_encode($c));
        self::assertSame('logica', $c['result']['structuredContent']['exclusao']);
        self::assertSame('D', $saida['status'], 'O registro continua no banco (DEC-136)');

        // Módulo com exclusão definitiva no manifesto: recusado antes do motor.
        [, $c, , $saida] = $this->mcp(self::pat(['mcp:delete']) . <<<'PHP'
req('POST', '', ['language' => 'pt-br'], ['titulo' => 'fica'], null, null, 'itens-teste');
ao_final(function () { $GLOBALS['saida'] = linha("SELECT COUNT(*) AS n FROM itens_teste"); });
mcp_chamar('excluir_registro', ['modulo' => 'itens-teste', 'id' => 'fica']);
PHP);
        self::assertTrue($c['result']['isError']);
        self::assertSame(403, $c['result']['structuredContent']['erro']);
        self::assertSame(1, (int)$saida['n']);
    }

    public function testPerfilSemAcessoNaoAlcancaModuloNemPaginas(): void
    {
        $sem = ['*'];
        [, $c] = $this->mcp(self::pat(['mcp:delete']) . "mcp_chamar('listar_modulos');", $sem);
        self::assertSame([], $c['result']['structuredContent']['modulos']);

        foreach ([
            ['listar_registros', ['modulo' => 'admin-categorias']],
            ['ler_registro', ['modulo' => 'admin-categorias', 'id' => 'x']],
            ['descrever_modulo', ['modulo' => 'admin-categorias']],
            ['criar_registro', ['modulo' => 'admin-categorias', 'dados' => ['nome' => 'X']]],
            ['listar_paginas', []],
            ['listar_paginas', ['tipo' => 'publicacoes']],
        ] as [$ferramenta, $args]) {
            [, $c, $log] = $this->mcp(self::pat(['mcp:delete']) . 'mcp_chamar(' . var_export($ferramenta, true) . ', ' . var_export($args, true) . ');', $sem);
            self::assertTrue($c['result']['isError'], $ferramenta);
            self::assertSame(403, $c['result']['structuredContent']['erro'], $ferramenta);
            self::assertStringContainsString('"resultado":"negado"', $log, $ferramenta);
        }

        // Módulo que exige o contexto do Central (distribuído) também fica fora.
        [, $c] = $this->mcp(self::pat(['mcp:read']) . "\$GLOBALS['modulos_central'] = ['admin-categorias']; mcp_chamar('listar_registros', ['modulo' => 'admin-categorias']);");
        self::assertSame(403, $c['result']['structuredContent']['erro']);
    }

    public function testLeituraListaDescreveEValidaArgumentos(): void
    {
        [, $c] = $this->mcp(self::pat(['mcp:read']) . "mcp_chamar('listar_modulos');");
        $modulos = array_column($c['result']['structuredContent']['modulos'], 'crud', 'id');
        self::assertTrue($modulos['admin-categorias']);
        self::assertFalse($modulos['admin-layouts']);
        self::assertArrayNotHasKey('modulo-inativo', $modulos);

        [, $c] = $this->mcp(self::pat(['mcp:read']) . "mcp_chamar('descrever_modulo', ['modulo' => 'admin-categorias']);");
        self::assertSame(['listar', 'visualizar'], $c['result']['structuredContent']['operacoes_permitidas']);
        self::assertContains('nome', $c['result']['structuredContent']['campos']);

        [, $c] = $this->mcp(self::pat(['mcp:read']) . "req('POST', '', [], ['nome' => 'Alfa']); req('POST', '', [], ['nome' => 'Beta']); mcp_chamar('listar_registros', ['modulo' => 'admin-categorias', 'por_pagina' => 1, 'ordem' => 'desc']);");
        $s = $c['result']['structuredContent'];
        self::assertSame(['beta'], array_column($s['items'], 'id'));
        self::assertSame(2, $s['pagination']['total']);

        [, $c] = $this->mcp(self::pat(['mcp:read']) . "req('POST', '', [], ['nome' => 'Alfa']); mcp_chamar('ler_registro', ['modulo' => 'admin-categorias', 'id' => 'alfa']);");
        self::assertSame('Alfa', $c['result']['structuredContent']['nome']);

        // Argumentos fora do esquema: nunca chegam ao SQL nem à rota do motor.
        foreach ([
            ['modulo' => "admin-categorias' OR '1'='1"],
            ['modulo' => 'Admin-Categorias'],
            ['modulo' => 'admin-categorias', 'por_pagina' => 500],
            ['modulo' => 'admin-categorias', 'pagina' => '2'],
            ['modulo' => 'admin-categorias', 'extra' => 1],
            ['modulo' => 'admin-categorias', 'status' => 'D'],
            ['modulo' => 'admin-categorias', 'ordenar_por' => 'nome; DROP TABLE x'],
            [],
        ] as $args) {
            [, $c] = $this->mcp(self::pat(['mcp:read']) . 'mcp_chamar(\'listar_registros\', ' . var_export($args, true) . ');');
            self::assertTrue($c['result']['isError'], json_encode($args));
            self::assertSame(400, $c['result']['structuredContent']['erro'], json_encode($args));
        }
        [, $c] = $this->mcp(self::pat(['mcp:read']) . "mcp_chamar('ler_registro', ['modulo' => 'admin-categorias', 'id' => 'base/status']);");
        self::assertSame(400, $c['result']['structuredContent']['erro'], 'id com barra mudaria a rota do motor');
    }

    public function testPaginasEPublicacoesComHtmlEmPartes(): void
    {
        $semear = <<<'PHP'
$html = str_repeat('a', 90000);
$GLOBALS['pdo']->exec("INSERT INTO paginas (id, nome, caminho, language, status, versao, html, checksum) VALUES ('inicio', 'Início', '/', 'pt-br', 'A', 1, '$html', 'segredo-interno')");
$GLOBALS['pdo']->exec("INSERT INTO paginas (id, nome, caminho, publisher_id, language, status, versao, html) VALUES ('post-1', 'Post', 'blog/post-1/', 'blog', 'pt-br', 'A', 1, '<p>x</p>')");
$GLOBALS['pdo']->exec("INSERT INTO paginas (id, nome, caminho, language, status, versao, html) VALUES ('apagada', 'Apagada', 'x/', 'pt-br', 'D', 1, '')");
PHP;
        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "mcp_chamar('listar_paginas');");
        $s = $c['result']['structuredContent'];
        self::assertSame(['inicio'], array_column($s['itens'], 'id'));
        self::assertArrayNotHasKey('html', $s['itens'][0]);
        self::assertArrayNotHasKey('checksum', $s['itens'][0]);

        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "mcp_chamar('listar_paginas', ['tipo' => 'publicacoes']);");
        self::assertSame(['post-1'], array_column($c['result']['structuredContent']['itens'], 'id'));

        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "mcp_chamar('ler_pagina', ['id' => 'inicio', 'parte' => 3]);");
        $s = $c['result']['structuredContent'];
        self::assertSame(3, $s['total_partes']);
        self::assertSame(10000, strlen($s['html']));

        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "mcp_chamar('ler_pagina', ['id' => 'inicio', 'parte' => 4]);");
        self::assertTrue($c['result']['isError']);

        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "mcp_chamar('ler_pagina', ['id' => 'apagada']);");
        self::assertSame(404, $c['result']['structuredContent']['erro']);
    }

    // ===== Auditoria e segredos

    public function testAuditoriaSemTokenNemArgumentos(): void
    {
        $segredo = 'c2f_pat_SEGREDOabc123';
        [, $c, $log] = $this->mcp("mcp_token(mcp_pat(['mcp:read'], 77), '$segredo'); mcp_chamar('listar_registros', ['modulo' => 'admin-categorias', 'busca' => 'texto-sensivel-xyz']);");
        self::assertFalse($c['result']['isError']);
        self::assertMatchesRegularExpression('/mcp-audit \{"evento":"tools\/call","usuario":7,"api_token_id":77,"ferramenta":"listar_registros","modulo":"admin-categorias","resultado":"ok","codigo":200,"duracao_ms":\d+\}/', $log);
        self::assertStringNotContainsString($segredo, $log);
        self::assertStringNotContainsString('SEGREDO', $log);
        self::assertStringNotContainsString('texto-sensivel-xyz', $log);
        self::assertStringNotContainsString('Bearer', $log);
    }

    public function testTokenNaQueryResponde400SemLogar(): void
    {
        [$http, $c, $log] = $this->rota(['metodo' => 'POST', 'caminho' => ['_api', 'mcp'], 'get' => ['access_token' => 'c2f_pat_naURL999']]);
        self::assertSame(400, $http);
        self::assertSame('var:api-crud-token-em-query', $c['message']);
        self::assertStringNotContainsString('naURL999', $log . json_encode($c));
    }

    // ===== Motor api-crud no canal MCP

    public function testApiCrudNoCanalMcpExigeEscoposMcp(): void
    {
        [, , , $s] = $this->mcp(<<<'PHP'
$canal = function (array $auth) { return $auth + ['canal' => 'mcp']; };
req('POST', '', [], ['nome' => 'Base']);
$GLOBALS['saida'] = [
    'leitura-read' => req('GET', 'base', [], [], $canal(mcp_pat(['mcp:read'])))['code'],
    'grava-read' => req('POST', '', [], ['nome' => 'X'], $canal(mcp_pat(['mcp:read']))),
    'grava-write' => req('POST', '', [], ['nome' => 'Y'], $canal(mcp_pat(['mcp:write'])))['code'],
    'exclui-write' => req('DELETE', 'base', [], [], $canal(mcp_pat(['mcp:write']))),
    'exclui-delete' => req('DELETE', 'base', [], [], $canal(mcp_pat(['mcp:delete'])))['dados']['exclusao'] ?? null,
    'legado' => req('GET', '', [], [], $canal(['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'read write', 'api_token' => true, 'escopos_versao' => null])),
    'mobile' => req('GET', '', [], [], $canal(['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'mobile'])),
    'rest-read-sem-canal' => req('GET', '', [], [], ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'read'])['code'],
];
PHP);
        self::assertSame(200, $s['leitura-read']);
        self::assertSame([403, 'mcp:write'], [$s['grava-read']['code'], $s['grava-read']['detalhes']['necessario']]);
        self::assertSame(201, $s['grava-write']);
        self::assertSame([403, 'mcp:delete'], [$s['exclui-write']['code'], $s['exclui-write']['detalhes']['necessario']]);
        self::assertSame('logica', $s['exclui-delete']);
        self::assertSame([403, 'mcp:read'], [$s['legado']['code'], $s['legado']['detalhes']['necessario']]);
        self::assertSame([403, 'mcp:read'], [$s['mobile']['code'], $s['mobile']['detalhes']['necessario']]);
        self::assertSame(200, $s['rest-read-sem-canal']);
    }

    // ===== Revisão da BL-074

    public function testApiAutorizarRecusaIdentificadorNaoNormalizado(): void
    {
        $auth = ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'mcp:read', 'api_token' => true, 'escopos_versao' => 2];
        $base = ['chamada' => 'autorizar', 'token' => 'c2f_pat_x', 'auth' => $auth, 'modulos' => ['admin-categorias']];

        foreach ([["admin-categorias' OR '1'='1", false], ['Admin-Categorias', false], ['', false], ['admin-categorias', "listar'--"], ['admin-categorias', 'Listar']] as [$modulo, $operacao]) {
            [$http, $c, , $acessos] = $this->rota($base + ['modulo' => $modulo, 'operacao' => $operacao]);
            self::assertSame(400, $http, json_encode([$modulo, $operacao]));
            self::assertSame('var:api-identificador-invalido', $c['message']);
            self::assertSame([], $acessos, 'gestor_acesso() não pode receber o valor');
            self::assertStringNotContainsString("OR '1'", json_encode($c));
        }

        [$http, $c] = $this->rota($base + ['modulo' => 'admin-categorias', 'operacao' => 'listar']);
        self::assertSame(200, $http, json_encode($c));
        [$http] = $this->rota($base + ['modulo' => 'admin-layouts']);
        self::assertSame(403, $http, 'sem vínculo ao módulo');
    }

    public function testMensagensDoServidorCadastradasEmPtBrEEn(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/mcp.php')
            . (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api-mcp.php')
            . (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api.php');
        // Ids completos (o prefixo `api-mcp-ferramenta-` monta os textos das ferramentas, conferidos à parte).
        preg_match_all("/'(api-(?:mcp|crud|identificador)-[a-z0-9-]*[a-z0-9])'/", $fonte, $m);
        $usados = array_values(array_unique($m[1]));
        self::assertGreaterThanOrEqual(10, count(preg_grep('/^api-mcp-/', $usados)));

        $porIdioma = [];
        foreach (['pt-br', 'en'] as $idioma) {
            $globais = [];
            foreach (json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/variables.json"), true) as $v) {
                if (empty($v['modulo'])) $globais[$v['id']] = $v['value'];
            }
            foreach ($usados as $id) {
                self::assertNotSame('', $globais[$id] ?? '', "$id ausente em $idioma");
                preg_match_all('/#[a-z]+#/', $globais[$id], $marcadores);
                $porIdioma[$id][$idioma] = $marcadores[0];
            }
        }
        foreach ($porIdioma as $id => $marcadores) self::assertSame($marcadores['pt-br'], $marcadores['en'], $id);
    }

    // ===== Revisão da BL-073

    /** M1: o roteador COBRA o escopo das rotas de topo com escopo, antes do handler. */
    public function testRoteadorCobraOEscopoAntesDoHandler(): void
    {
        $semDeploy = ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'read write', 'api_token' => true, 'escopos_versao' => 2];
        $legado = ['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'read', 'api_token' => true, 'escopos_versao' => null];

        // PAT granular sem `deploy`: barrado pelo roteador (details.necessario), antes do handler, que
        // responderia primeiro pela falta de perfil administrador.
        [$http, $c] = $this->rota(['metodo' => 'POST', 'caminho' => ['_api', 'project', 'update'], 'token' => 'c2f_pat_a', 'auth' => $semDeploy]);
        self::assertSame(403, $http);
        self::assertSame('deploy', $c['details']['necessario'] ?? null);

        // Legado tem `deploy` pelo mapeamento: passa o roteador e o handler continua exigindo administrador.
        [$http, $c] = $this->rota(['metodo' => 'POST', 'caminho' => ['_api', 'system', 'update'], 'token' => 'c2f_pat_b', 'auth' => $legado]);
        self::assertSame(403, $http);
        self::assertArrayNotHasKey('details', $c);

        [$http] = $this->rota(['metodo' => 'POST', 'caminho' => ['_api', 'project', 'update']]);
        self::assertSame(401, $http);

        // MCP pelo roteador: recusa no formato JSON-RPC, com o escopo que faltou.
        [$http, $c] = $this->rota(['metodo' => 'POST', 'caminho' => ['_api', 'mcp'], 'token' => 'c2f_pat_c', 'auth' => $semDeploy]);
        self::assertSame(403, $http);
        self::assertSame('2.0', $c['jsonrpc']);
        self::assertSame('mcp:read', $c['error']['data']['necessario']);
        self::assertSame('mcp:read', $c['details']['necessario']);
    }

    /** B4: recusa de escopo em JSON-RPC com WWW-Authenticate insufficient_scope. */
    public function testRecusaDeEscopoEmJsonRpc(): void
    {
        [$http, $c] = $this->mcp("mcp_token(['id_usuarios' => 7, 'id_usuarios_perfis' => 3, 'scope' => 'mobile']); mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);");
        self::assertSame(403, $http);
        self::assertSame(['jsonrpc' => '2.0', 'id' => null], ['jsonrpc' => $c['jsonrpc'], 'id' => $c['id']]);
        self::assertSame(-32001, $c['error']['code']);
        self::assertSame('mcp:read', $c['error']['data']['necessario']);
        self::assertSame('mcp:read', $c['details']['necessario']);

        $controlador = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api-mcp.php');
        self::assertStringContainsString('error="insufficient_scope"', $controlador);
        self::assertStringContainsString("api_exigir_escopo(\$auth, \$escopo ?? 'mcp:read', 'api_mcp_recusar_escopo')", $controlador);
    }

    /** B3: corpo acima de 1 MB → 413, pelo Content-Length ou pelo tamanho real. */
    public function testCorpoAcimaDeUmMegaResponde413(): void
    {
        [$http, $c] = $this->mcp(self::pat(['mcp:read']) . "mcp_http('{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"ping\",\"params\":{\"x\":\"' . str_repeat('a', 1048576) . '\"}}');");
        self::assertSame(413, $http);
        self::assertSame(-32600, $c['error']['code']);

        [$http] = $this->mcp(self::pat(['mcp:read']) . "\$_SERVER['CONTENT_LENGTH'] = '2000000'; mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);");
        self::assertSame(413, $http);

        [$http] = $this->mcp(self::pat(['mcp:read']) . "mcp_http('{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"ping\",\"params\":{\"x\":\"' . str_repeat('a', 1000000) . '\"}}');");
        self::assertSame(200, $http);
    }

    /** B2: no canal MCP o motor recusa exclusão definitiva, e só depois do RBAC. */
    public function testMotorRecusaExclusaoDefinitivaNoCanalMcpDepoisDoRbac(): void
    {
        $codigo = <<<'PHP'
req('POST', '', ['language' => 'pt-br'], ['titulo' => 'fica'], null, null, 'itens-teste');
$GLOBALS['negados'] = $GLOBALS['negar_depois'] ?? [];
$GLOBALS['saida'] = req('DELETE', 'fica', ['language' => 'pt-br'], [], mcp_pat(['mcp:delete']) + ['canal' => 'mcp'], null, 'itens-teste');
ao_final(function () { $GLOBALS['saida']['restantes'] = (int)linha("SELECT COUNT(*) AS n FROM itens_teste")['n']; });
PHP;
        [, , , $s] = $this->mcp($codigo);
        self::assertSame(403, $s['code']);
        self::assertSame(1, $s['restantes']);
        self::assertStringNotContainsString('api-mcp-exclusao', $s['mensagem']);
        self::assertStringContainsString('MCP', $s['mensagem']);

        // Sem acesso ao módulo: a recusa é pelo perfil, sem revelar a configuração de exclusão.
        [, , , $s] = $this->mcp("\$GLOBALS['negar_depois'] = ['*'];\n" . $codigo);
        self::assertSame(403, $s['code']);
        self::assertStringNotContainsString('MCP', $s['mensagem']);
        self::assertSame(1, $s['restantes']);

        // REST (sem canal) mantém o comportamento do manifesto.
        [, , , $s] = $this->mcp(<<<'PHP'
req('POST', '', ['language' => 'pt-br'], ['titulo' => 'vai'], null, null, 'itens-teste');
$GLOBALS['saida'] = req('DELETE', 'vai', ['language' => 'pt-br'], [], null, null, 'itens-teste');
PHP);
        self::assertSame('definitiva', $s['dados']['exclusao']);
    }

    /** B6: páginas e publicações também respeitam o módulo que exige o contexto do Central. */
    public function testPaginasRespeitamOCentral(): void
    {
        $semear = "\$GLOBALS['pdo']->exec(\"INSERT INTO paginas (id, nome, caminho, language, status, versao, html) VALUES ('inicio', 'Início', '/', 'pt-br', 'A', 1, 'x')\");";
        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "\$GLOBALS['modulos_central'] = ['admin-paginas']; mcp_chamar('listar_paginas');");
        self::assertSame(403, $c['result']['structuredContent']['erro']);
        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "\$GLOBALS['modulos_central'] = ['admin-paginas', 'publisher-pages']; mcp_chamar('ler_pagina', ['id' => 'inicio']);");
        self::assertSame(403, $c['result']['structuredContent']['erro']);
        [, $c] = $this->mcp(self::pat(['mcp:read']) . $semear . "\$GLOBALS['modulos_central'] = ['admin-paginas', 'publisher-pages']; mcp_chamar('ler_pagina', ['id' => 'nao-existe']);");
        self::assertSame(403, $c['result']['structuredContent']['erro'], 'sem alcance, não revela se o id existe');
    }

    /** B5 e B9: textos das ferramentas vêm das variáveis; listar_modulos filtra antes do corte. */
    public function testTextosDasFerramentasVemDasVariaveisEListagemSemCorteNoSql(): void
    {
        [, $c] = $this->mcp(self::pat(['mcp:delete']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']);");
        foreach ($c['result']['tools'] as $t) {
            self::assertStringNotContainsString('api-mcp-', $t['title'], $t['name']);
            self::assertStringNotContainsString('api-mcp-', $t['description'], $t['name']);
            self::assertSame($t['title'], $t['annotations']['title']);
        }
        self::assertSame('Listar módulos', $c['result']['tools'][0]['title']);
        [, $c] = $this->mcp(self::pat(['mcp:read']) . "mcp_http(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25']]);");
        self::assertSame('Conn2Flow', $c['result']['serverInfo']['title']);

        // Busca de trecho com várias linhas: independe do CRLF do checkout Windows.
        $fonte = str_replace(["\r\n", "\r"], "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/mcp.php'));
        self::assertDoesNotMatchRegularExpression("/'title' => '/", $fonte, 'título literal no catálogo');
        preg_match_all("/\n        '([a-z_]+)' => \[\n            'inputSchema'/", $fonte, $m);
        self::assertCount(10, $m[1]);
        foreach (['pt-br', 'en'] as $idioma) {
            $ids = array_column(json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/variables.json"), true), 'value', 'id');
            foreach ($m[1] as $nome) {
                foreach (['titulo', 'descricao'] as $parte) {
                    self::assertNotSame('', $ids['api-mcp-ferramenta-' . str_replace('_', '-', $nome) . '-' . $parte] ?? '', "$nome $parte $idioma");
                }
            }
            self::assertSame('Conn2Flow', $ids['api-mcp-servidor-titulo']);
        }

        [, $c] = $this->mcp(self::pat(['mcp:read']) . "mcp_chamar('listar_modulos');");
        self::assertFalse($c['result']['structuredContent']['truncado']);
        $listar = substr($fonte, (int)strpos($fonte, 'function mcp_ferramenta_listar_modulos('), 1600);
        self::assertStringNotContainsString('LIMIT', $listar, 'o corte no SQL esconderia módulos acessíveis');
    }

    /** B7: limite de requisições próprio do MCP, mais folgado e configurável. */
    public function testLimiteDeRequisicoesProprioDoMcp(): void
    {
        $config = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/config.php');
        self::assertMatchesRegularExpression("/'mcp-rate-limit-max'\s*=> max\(1, \(int\)\(\\\$_ENV\['API_MCP_RATE_LIMIT_MAX'\] \?\? 600\)\)/", $config);
        self::assertMatchesRegularExpression("/'mcp-rate-limit-window'\s*=> max\(60, \(int\)\(\\\$_ENV\['API_MCP_RATE_LIMIT_WINDOW'\] \?\? 600\)\)/", $config);
        $api = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/controladores/api/api.php'));
        $inicio = (int)strpos($api, 'function api_rate_limit_check(');
        $corpo = substr($api, $inicio, (int)strpos($api, "\n}\n", $inicio) - $inicio);
        self::assertStringContainsString("if (\$endpoint === 'mcp')", $corpo);
        self::assertStringContainsString("\$_CONFIG['api']['mcp-rate-limit-max']", $corpo);
        self::assertStringContainsString('API_MCP_RATE_LIMIT_MAX=600', (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/autenticacoes.exemplo/dominio/.env'));
    }
}

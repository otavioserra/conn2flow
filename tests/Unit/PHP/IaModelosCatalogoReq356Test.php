<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-356 / BL-070 — catálogo de modelos de IA: padrões de fábrica, descoberta pela API de cada provedor
 * (com respostas de exemplo, sem rede), mesclagem que nunca apaga, recusa sem chave e o painel `admin-ia`.
 */
final class IaModelosCatalogoReq356Test extends TestCase
{
    private const CHAVE = 'sk-chave-secreta-de-teste-1234567890';
    private const MODULO = CONN2FLOW_GESTOR_ROOT . '/modulos/admin-ia/';

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ia-provedores.php';
    }

    private function ler(string $caminho): string
    {
        return (string)file_get_contents($caminho);
    }

    // ----------------------------------------------------------------- catálogo de fábrica

    public function testCatalogoDeFabricaTemOsPadroesDeCadaProvedorEIdsValidos(): void
    {
        foreach (ia_provedores() as $tipo => $dados) {
            $this->assertArrayHasKey('catalogo', $dados, $tipo);
            $this->assertArrayHasKey('modelo_audio', $dados, $tipo);
            $catalogo = ia_provedor_catalogo_padrao($tipo);
            $chaves = [];
            foreach ($catalogo as $item) {
                $this->assertSame($item['id'], ia_provedor_modelo_normalizar($item['id']), "$tipo: id inválido");
                $this->assertContains($item['modalidade'], ia_provedor_modalidades(), $tipo);
                $this->assertSame('padrao_plataforma', $item['origem']);
                $this->assertSame($tipo, $item['provedor']);
                $this->assertNotSame('', $item['nome']);
                $chaves[] = ia_provedor_modelo_chave($tipo, $item['id']);
            }
            $this->assertSame(count($chaves), count(array_unique($chaves)), "$tipo: modelo repetido");
            // O padrão de cada modalidade está no próprio catálogo.
            foreach (['modelo', 'modelo_imagem', 'modelo_audio'] as $campo) {
                if ($dados[$campo] === '') continue;
                $this->assertContains(ia_provedor_modelo_chave($tipo, $dados[$campo]), $chaves, "$tipo/$campo");
            }
        }
        $this->assertSame([], ia_provedor_catalogo_padrao('openai-compativel'));
        $this->assertSame([], ia_provedor_catalogo_padrao('desconhecido'));
    }

    public function testPadroesDeFabricaMantidosEModelosNovosSoComoOpcao(): void
    {
        // Revisão da REQ-356 (M1): a troca do padrão é decisão humana; os modelos novos ficam só no catálogo.
        $gemini = ia_provedor_dados('gemini');
        $this->assertSame('models/gemini-3-flash-preview', $gemini['modelo']);
        $this->assertSame('models/gemini-2.5-flash-image', $gemini['modelo_imagem']);
        $this->assertContains('models/gemini-3.8-flash', array_column(ia_provedor_catalogo_padrao('gemini'), 'id'));
        $this->assertContains('models/gemini-3.1-flash-image', array_column(ia_provedor_catalogo_padrao('gemini'), 'id'));
        $modulo = json_decode($this->ler(self::MODULO . 'admin-ia.json'), true);
        $this->assertSame('models/gemini-3-flash-preview', $modulo['apis']['gemini']['defaultModel']);
        // Voz para texto: sem ID estável conferido literalmente, o padrão fica vazio (chega pela descoberta via API).
        $this->assertSame('', $gemini['modelo_audio']);
        $this->assertSame('', ia_provedor_dados('openai')['modelo_audio']);
        $ids = array_column(ia_provedor_catalogo_padrao('gemini'), 'id');
        // Os padrões anteriores não somem (DEC-136): quem os usa continua achando no catálogo.
        $this->assertContains('models/gemini-3-flash-preview', $ids);
        $this->assertContains('models/gemini-2.5-flash-image', $ids);

        $anthropic = array_column(ia_provedor_catalogo_padrao('anthropic'), 'id');
        foreach (['claude-sonnet-5-5', 'claude-haiku-5-5', 'claude-opus-5-5'] as $id) {
            $this->assertContains($id, $anthropic);
        }
        $this->assertSame('claude-sonnet-5-5', ia_provedor_dados('anthropic')['modelo']);
        $openai = ia_provedor_dados('openai');
        $this->assertSame(['gpt-4.1-mini', 'gpt-image-1'], [$openai['modelo'], $openai['modelo_imagem']]);
        $this->assertSame(['gpt-4.1-mini', 'gpt-image-1'], array_column(ia_provedor_catalogo_padrao('openai'), 'id'));

        // Só IDs conferidos literalmente na documentação: os de leitura resumida e os não estáveis ficam de fora.
        $todos = array_merge(...array_map(fn($t) => array_column(ia_provedor_catalogo_padrao($t), 'id'), array_keys(ia_provedores())));
        foreach (['gpt-6-luna', 'gpt-6.1-terra', 'gpt-6.2-sol', 'gpt-6.3-astra', 'gpt-image-2.6-flare', 'gpt-transcribe',
            'models/gemini-4-carbon', 'models/gemini-transcribe-1'] as $fora) {
            $this->assertNotContains($fora, $todos);
        }
    }

    // ----------------------------------------------------------------- pedido de listagem

    public static function pedidos(): array
    {
        return [
            'gemini' => ['gemini', [], 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000', 'x-goog-api-key: '],
            'anthropic' => ['anthropic', [], 'https://api.anthropic.com/v1/models?limit=1000', 'x-api-key: '],
            'openai' => ['openai', [], 'https://api.openai.com/v1/models', 'Authorization: Bearer '],
            'compativel' => ['openai-compativel', ['url_base' => 'http://localhost:11434/v1', 'modelo' => 'llama3'], 'http://localhost:11434/v1/models', 'Authorization: Bearer '],
        ];
    }

    /** @dataProvider pedidos */
    public function testPedidoDeListagemEGetComChaveSoNoCabecalho(string $tipo, array $extra, string $url, string $cabecalho): void
    {
        $pedido = ia_provedor_pedido_modelos(array_merge(['tipo' => $tipo, 'chave' => self::CHAVE], $extra));

        $this->assertSame('GET', $pedido['metodo']);
        $this->assertSame($url, $pedido['url']);
        $this->assertStringNotContainsString(self::CHAVE, $pedido['url']);
        $this->assertContains($cabecalho . self::CHAVE, $pedido['cabecalhos']);
        $this->assertArrayNotHasKey('corpo', $pedido);
    }

    public function testPaginacaoDaListagem(): void
    {
        $gemini = ia_provedor_pedido_modelos(['tipo' => 'gemini', 'chave' => self::CHAVE], 'TOKEN_abc-2');
        $this->assertStringEndsWith('&pageToken=TOKEN_abc-2', $gemini['url']);
        $anthropic = ia_provedor_pedido_modelos(['tipo' => 'anthropic', 'chave' => self::CHAVE], 'claude-haiku-5-5');
        $this->assertStringEndsWith('&after_id=claude-haiku-5-5', $anthropic['url']);
        // Marcador com caractere estranho é descartado, nunca vai cru para o endereço.
        $sujo = ia_provedor_pedido_modelos(['tipo' => 'gemini', 'chave' => self::CHAVE], "x&key=1\n");
        $this->assertStringNotContainsString('pageToken', $sujo['url']);
    }

    public function testRecusaSemChaveSemTipoESemEndereco(): void
    {
        $this->assertSame('sem_chave', ia_provedor_pedido_modelos(['tipo' => 'gemini', 'chave' => ''])['codigo']);
        $this->assertSame('tipo', ia_provedor_pedido_modelos(['tipo' => 'outro', 'chave' => self::CHAVE])['codigo']);
        $this->assertSame('url_base', ia_provedor_pedido_modelos(['tipo' => 'openai-compativel', 'chave' => self::CHAVE])['codigo']);

        // Sem chave, nem chega a falar com o provedor.
        $chamou = false;
        $r = ia_provedor_listar_modelos(['tipo' => 'openai', 'chave' => ''], 5, function () use (&$chamou) {
            $chamou = true;
            return ['http' => 200, 'dados' => ['data' => []]];
        });
        $this->assertFalse($chamou);
        $this->assertSame(['status' => 'error', 'codigo' => 'sem_chave'], $r);
    }

    // ----------------------------------------------------------------- leitura das respostas (fixtures)

    public function testRespostaGemini(): void
    {
        $r = ia_provedor_resposta_modelos('gemini', 200, [
            'models' => [
                ['name' => 'models/gemini-3.8-flash', 'displayName' => 'Gemini 3.8 Flash', 'supportedGenerationMethods' => ['generateContent', 'countTokens'], 'inputTokenLimit' => 1048576, 'outputTokenLimit' => 65536],
                ['name' => 'models/gemini-3.1-flash-image', 'displayName' => 'Nano Banana 2', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-transcribe-1', 'displayName' => 'Gemini Transcribe 1', 'supportedGenerationMethods' => ['transcribe']],
                ['name' => 'models/gemini-embedding-2', 'displayName' => 'Embedding', 'supportedGenerationMethods' => ['embedContent']],
                ['name' => 'models/gemini-3.8-flash-tts', 'displayName' => 'TTS', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-4-live', 'supportedGenerationMethods' => ['bidiGenerateContent']],
                ['name' => 'models/imagen-4.0-generate-001', 'displayName' => 'Imagen 4', 'supportedGenerationMethods' => ['predict']],
                ['name' => 'models/com espaço', 'supportedGenerationMethods' => ['generateContent']],
                'lixo',
            ],
            'nextPageToken' => 'pagina-2',
        ]);

        $this->assertSame('success', $r['status']);
        $this->assertSame('pagina-2', $r['proxima_pagina']);
        $this->assertSame(['models/gemini-3.8-flash', 'models/gemini-3.1-flash-image', 'models/gemini-transcribe-1'], array_column($r['modelos'], 'id'));
        $this->assertSame(['texto', 'imagem', 'audio'], array_column($r['modelos'], 'modalidade'));
        $this->assertSame('Gemini 3.8 Flash', $r['modelos'][0]['nome']);
        $this->assertSame(1048576, $r['modelos'][0]['limite_entrada']);
        $this->assertSame('api', $r['modelos'][0]['origem']);
        $this->assertSame('gemini', $r['modelos'][0]['provedor']);
    }

    public function testRespostaAnthropic(): void
    {
        $r = ia_provedor_resposta_modelos('anthropic', 200, [
            'data' => [
                ['type' => 'model', 'id' => 'claude-opus-5-5', 'display_name' => 'Claude Opus 5.5', 'max_input_tokens' => 1000000, 'max_tokens' => 128000],
                ['type' => 'model', 'id' => 'claude-haiku-5-5', 'display_name' => "Claude Haiku 5.5\x07"],
            ],
            'has_more' => true,
            'first_id' => 'claude-opus-5-5',
            'last_id' => 'claude-haiku-5-5',
        ]);

        $this->assertSame('success', $r['status']);
        $this->assertSame('claude-haiku-5-5', $r['proxima_pagina']);
        $this->assertSame(['claude-opus-5-5', 'claude-haiku-5-5'], array_column($r['modelos'], 'id'));
        $this->assertSame('Claude Haiku 5.5', $r['modelos'][1]['nome'], 'controle removido do nome');
        $this->assertSame(128000, $r['modelos'][0]['limite_saida']);

        $fim = ia_provedor_resposta_modelos('anthropic', 200, ['data' => [], 'has_more' => false, 'last_id' => null]);
        $this->assertSame('', $fim['proxima_pagina']);
    }

    public function testRespostaOpenAiECompativel(): void
    {
        $dados = [
            'object' => 'list',
            'data' => [
                ['id' => 'gpt-6-luna', 'object' => 'model', 'owned_by' => 'openai'],
                ['id' => 'gpt-image-2.6-flare', 'object' => 'model'],
                ['id' => 'gpt-transcribe', 'object' => 'model'],
                ['id' => 'whisper-1', 'object' => 'model'],
                ['id' => 'text-embedding-3-small', 'object' => 'model'],
                ['id' => 'omni-moderation-latest', 'object' => 'model'],
                ['id' => 'gpt-realtime-2.1-mini', 'object' => 'model'],
                ['id' => 'tts-1', 'object' => 'model'],
            ],
        ];
        $r = ia_provedor_resposta_modelos('openai', 200, $dados);
        $this->assertSame(['gpt-6-luna', 'gpt-image-2.6-flare', 'gpt-transcribe', 'whisper-1'], array_column($r['modelos'], 'id'));
        $this->assertSame(['texto', 'imagem', 'audio', 'audio'], array_column($r['modelos'], 'modalidade'));
        $this->assertSame('gpt-6-luna', $r['modelos'][0]['nome'], 'sem nome de exibição, o id');
        $this->assertSame('', $r['proxima_pagina']);

        // Ollama / vLLM: mesmo formato.
        $ollama = ia_provedor_resposta_modelos('openai-compativel', 200, ['object' => 'list', 'data' => [['id' => 'llama3:8b'], ['id' => 'qwen2.5-coder:7b']]]);
        $this->assertSame(['llama3:8b', 'qwen2.5-coder:7b'], array_column($ollama['modelos'], 'id'));
        $this->assertSame('openai-compativel', $ollama['modelos'][0]['provedor']);
    }

    public function testFalhasDoProvedorViramCodigoSemEcoDoPedido(): void
    {
        $eco = ['error' => ['message' => 'Invalid key ' . self::CHAVE]];
        $this->assertSame(['status' => 'error', 'codigo' => 'autenticacao', 'http' => 401], ia_provedor_resposta_modelos('openai', 401, $eco));
        $this->assertSame('autenticacao', ia_provedor_resposta_modelos('gemini', 403, $eco)['codigo']);
        $this->assertSame('sem_listagem', ia_provedor_resposta_modelos('openai-compativel', 404, null)['codigo']);
        $this->assertSame('sem_listagem', ia_provedor_resposta_modelos('openai-compativel', 405, null)['codigo']);
        $this->assertSame(['status' => 'error', 'codigo' => 'http', 'http' => 500], ia_provedor_resposta_modelos('anthropic', 500, $eco));
        $this->assertSame('resposta', ia_provedor_resposta_modelos('openai', 200, null)['codigo']);
        $this->assertSame('resposta', ia_provedor_resposta_modelos('gemini', 200, ['data' => []])['codigo']);
        $this->assertSame('resposta', ia_provedor_resposta_modelos('anthropic', 200, ['models' => []])['codigo']);
        foreach ([401, 403, 404, 500] as $http) {
            $this->assertStringNotContainsString(self::CHAVE, (string)json_encode(ia_provedor_resposta_modelos('openai', $http, $eco)));
        }
    }

    // ----------------------------------------------------------------- listagem de ponta a ponta (dublê HTTP)

    public function testListarModelosPaginaSemRepetirEOrdena(): void
    {
        $pedidos = [];
        $paginas = [
            ['http' => 200, 'dados' => ['models' => [
                ['name' => 'models/gemini-3.8-flash', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-3.1-flash-image', 'supportedGenerationMethods' => ['generateContent']],
            ], 'nextPageToken' => 'p2']],
            ['http' => 200, 'dados' => ['models' => [
                ['name' => 'models/gemini-3.8-flash', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-3.5-flash-lite', 'supportedGenerationMethods' => ['generateContent']],
            ]]],
        ];
        $r = ia_provedor_listar_modelos(['tipo' => 'gemini', 'chave' => self::CHAVE], 5, function ($pedido, $tempo) use (&$pedidos, &$paginas) {
            $pedidos[] = $pedido;
            return array_shift($paginas);
        });

        $this->assertSame('success', $r['status']);
        $this->assertCount(2, $pedidos);
        $this->assertStringEndsWith('&pageToken=p2', $pedidos[1]['url']);
        $this->assertSame(['models/gemini-3.1-flash-image', 'models/gemini-3.5-flash-lite', 'models/gemini-3.8-flash'], array_column($r['modelos'], 'id'));
    }

    public function testListarModelosFalhaDeRedeEDeProvedor(): void
    {
        $rede = ia_provedor_listar_modelos(['tipo' => 'openai', 'chave' => self::CHAVE], 5, function () {
            return ['erro' => 'Erro na comunicação com o servidor de IA: Could not resolve host'];
        });
        $this->assertSame(['status' => 'error', 'codigo' => 'comunicacao'], $rede);

        $semListagem = ia_provedor_listar_modelos(['tipo' => 'openai-compativel', 'chave' => self::CHAVE, 'url_base' => 'http://localhost:8000/v1'], 5, function () {
            return ['http' => 404, 'dados' => null];
        });
        $this->assertSame('sem_listagem', $semListagem['codigo']);
    }

    public function testPaginacaoParaQuandoOMarcadorFiltradoEVazioOuRepete(): void
    {
        foreach (['x&key=1', 'p1'] as $marcador) {
            $pedidos = 0;
            $r = ia_provedor_listar_modelos(['tipo' => 'gemini', 'chave' => self::CHAVE], 5, function ($pedido) use (&$pedidos, $marcador) {
                $pedidos++;
                return ['http' => 200, 'dados' => ['models' => [['name' => 'models/m' . $pedidos, 'supportedGenerationMethods' => ['generateContent']]], 'nextPageToken' => $marcador]];
            });
            $this->assertSame('success', $r['status']);
            // Marcador sujo: uma página só. Marcador que repete: duas (a segunda devolve o mesmo e para).
            $this->assertSame($marcador === 'p1' ? 2 : 1, $pedidos, $marcador);
        }
    }

    // ----------------------------------------------------------------- destino (REQ-356 M3)

    public function testTiposOficiaisSoNoHostOficialPorHttps(): void
    {
        $this->assertSame('https://api.openai.com/v1', ia_provedor_url_base_permitida('openai', 'https://api.openai.com/v1/'));
        $this->assertSame('https://api.anthropic.com:443/v1', ia_provedor_url_base_permitida('anthropic', 'https://api.anthropic.com:443/v1'));
        $this->assertSame('', ia_provedor_url_base_permitida('openai', 'http://api.openai.com/v1'));
        $this->assertSame('', ia_provedor_url_base_permitida('openai', 'https://api.openai.com.atacante.com/v1'));
        $this->assertSame('', ia_provedor_url_base_permitida('gemini', 'https://169.254.169.254/v1beta'));
        $this->assertSame('', ia_provedor_url_base_permitida('anthropic', 'https://api.anthropic.com:8443/v1'));
        $this->assertSame('http://10.0.0.5:8000/v1', ia_provedor_url_base_permitida('openai-compativel', 'http://10.0.0.5:8000/v1'));

        // M-A: em tempo de envio, endereço gravado fora do oficial vira erro visível com código próprio (a chave
        // não é desviada em silêncio para o host oficial nem enviada ao endereço gravado).
        $mensagem = ia_provedor_mensagem_url_nao_oficial();
        $this->assertNotSame('', $mensagem);
        foreach (['https://proxy.exemplo.com/v1', 'http://169.254.169.254/latest'] as $base) {
            $servidor = ['tipo' => 'openai', 'chave' => self::CHAVE, 'url_base' => $base, 'modelo' => 'gpt-4.1-mini'];
            $http = ia_provedor_pedido_modelos($servidor);
            $this->assertSame(['erro' => $mensagem, 'codigo' => 'url_base_nao_oficial'], $http, $base);
            $lista = ia_provedor_listar_modelos($servidor, 20, function () { throw new \RuntimeException('não deveria enviar'); });
            $this->assertSame('url_base_nao_oficial', $lista['codigo'], $base);
            $texto = ia_provedor_gerar_texto($servidor, ['prompt' => 'oi', 'mensagens' => [['role' => 'user', 'content' => 'oi']]]);
            $this->assertSame('error', $texto['status'], $base);
            $this->assertSame('url_base_nao_oficial', $texto['codigo'] ?? '', $base);
            $this->assertStringNotContainsString(self::CHAVE, (string)json_encode([$http, $lista, $texto]));
        }
        // Vazio continua indo ao host oficial.
        $http = ia_provedor_pedido_modelos(['tipo' => 'openai', 'chave' => self::CHAVE, 'url_base' => '']);
        $this->assertSame('https://api.openai.com/v1/models', $http['url']);
    }

    public function testTelaDeEdicaoAvisaEnderecoNaoPermitido(): void
    {
        $php = $this->ler(self::MODULO . 'admin-ia.php');
        $this->assertStringContainsString('function admin_ia_url_base_recusada(', $php);
        $this->assertStringContainsString("if(!admin_ia_url_base_recusada(\$servidor['tipo'], \$servidor['url_base'] ?? '')){", $php);
        $this->assertStringContainsString("'url_base_nao_oficial' => 'msg-base-url-not-official'", $php);
        foreach (['pt-br', 'en'] as $lingua) {
            $html = $this->ler(self::MODULO . "resources/$lingua/pages/admin-ia-editar/admin-ia-editar.html");
            $this->assertMatchesRegularExpression('/<!-- url-base-aviso < -->.*@\[\[ui-base-url-not-allowed\]\]@.*<!-- url-base-aviso > -->/s', $html, $lingua);
            $this->assertStringContainsString('data-msg-confirm-deactivate-default=', $html, $lingua);
            $this->assertStringContainsString('@[[ui-catalog-other-provider]]@', $html, $lingua);
        }
    }

    public function testIpsBloqueados(): void
    {
        foreach (['127.0.0.1', '127.8.9.10', '0.0.0.0', '169.254.169.254', '169.254.0.1', '::1', '::', 'fe80::1', 'fd00:ec2::254', '::ffff:127.0.0.1', '::ffff:169.254.169.254', 'lixo',
            // BAIXO 3: NAT64 e IPv4-compatível avaliados pelo IPv4 embutido; metadados da Alibaba (IPv4) e da IBM (IPv6).
            '64:ff9b::a9fe:a9fe', '64:ff9b::7f00:1', '::7f00:1', '::a9fe:a9fe', 'fd20:ce::254', '100.100.100.200'] as $ip) {
            $this->assertTrue(ia_provedor_ip_bloqueado($ip), $ip);
        }
        // RFC1918 e CGNAT seguem liberados (decisão humana: Ollama/servidores de IA na rede interna).
        foreach (['8.8.8.8', '10.0.0.5', '192.168.1.20', '172.16.0.9', '100.64.0.1', '100.100.100.201', '2001:4860:4860::8888', 'fd00:ec2::253', '64:ff9b::808:808'] as $ip) {
            $this->assertFalse(ia_provedor_ip_bloqueado($ip), $ip);
        }
    }

    public function testDestinoResolvidoUmaVezEFixado(): void
    {
        $ok = ia_provedor_destino('http://ollama.lan:11434/v1/models', function ($host) { return ['10.0.0.7']; });
        $this->assertSame('ollama.lan:11434:10.0.0.7', $ok['resolve']);
        $v6 = ia_provedor_destino('https://ia.exemplo.com/v1', function () { return ['2001:db8::7']; });
        $this->assertSame('ia.exemplo.com:443:[2001:db8::7]', $v6['resolve']);
        $misto = ia_provedor_destino('https://ia.exemplo.com/v1', function () { return ['2001:db8::7', '203.0.113.9']; });
        $this->assertSame('ia.exemplo.com:443:203.0.113.9', $misto['resolve'], 'prefere IPv4');

        // Qualquer endereço bloqueado na resolução recusa (nome que aponta para metadados ou loopback).
        $this->assertSame(['erro' => 'destino'], ia_provedor_destino('http://metadados.exemplo/v1', function () { return ['203.0.113.9', '169.254.169.254']; }));
        $this->assertSame(['erro' => 'destino'], ia_provedor_destino('http://interno.exemplo/v1', function () { return ['127.0.0.1']; }));
        $this->assertSame(['erro' => 'destino'], ia_provedor_destino('http://localhost:11434/v1'));
        $this->assertSame(['erro' => 'destino'], ia_provedor_destino('http://127.0.0.1:9/v1'));
        $this->assertSame(['erro' => 'destino'], ia_provedor_destino('ftp://ia.exemplo.com/v1'));
        $this->assertSame(['erro' => 'resolucao'], ia_provedor_destino('http://nao-resolve.exemplo/v1', function () { return []; }));
    }

    public function testEnvioRecusaDestinoBloqueadoSemAbrirConexao(): void
    {
        $r = ia_provedor_http(['url' => 'http://169.254.169.254/latest/meta-data/', 'cabecalhos' => ['Authorization: Bearer ' . self::CHAVE], 'metodo' => 'GET']);
        $this->assertSame('destino', $r['codigo']);
        $this->assertStringNotContainsString(self::CHAVE, (string)json_encode($r));
        $lista = ia_provedor_listar_modelos(['tipo' => 'openai-compativel', 'chave' => self::CHAVE, 'url_base' => 'http://127.0.0.1:11434/v1']);
        $this->assertSame(['status' => 'error', 'codigo' => 'destino'], $lista);

        $codigo = $this->ler(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ia-provedores.php');
        $this->assertStringContainsString('curl_setopt($ch, CURLOPT_RESOLVE, Array($destino[\'resolve\']));', $codigo);
        // Proxy do ambiente (http_proxy/HTTPS_PROXY) não pode desviar o destino fixado.
        $this->assertStringContainsString('curl_setopt($ch, CURLOPT_PROXY, \'\');', $codigo);
    }

    // ----------------------------------------------------------------- mesclagem e itens

    public function testMesclagemNuncaApagaENaoDuplica(): void
    {
        $existentes = [
            ['modelo' => 'models/gemini-3-flash-preview', 'status' => 'I', 'nome' => 'Nome editado'],
            ['modelo' => 'gemini-3.8-flash', 'status' => 'A'],
        ];
        $novos = [
            ['id' => 'models/gemini-3.8-flash', 'nome' => 'X', 'modalidade' => 'texto', 'origem' => 'api'],
            ['id' => 'models/gemini-3-flash-preview', 'nome' => 'Y', 'modalidade' => 'texto', 'origem' => 'api'],
            ['id' => 'models/gemini-3.5-flash-lite', 'nome' => 'Z', 'modalidade' => 'texto', 'origem' => 'api'],
            ['id' => 'models/gemini-3.5-flash-lite', 'nome' => 'Z2', 'modalidade' => 'texto', 'origem' => 'api'],
        ];
        $inserir = ia_provedor_catalogo_mesclar('gemini', $existentes, $novos);

        // Só entra o que falta; `models/` e sem prefixo são o mesmo modelo no Gemini.
        $this->assertSame(['models/gemini-3.5-flash-lite'], array_column($inserir, 'id'));
        $this->assertSame('Z', $inserir[0]['nome']);
        // A função não devolve nada para apagar nem para alterar: só inclusões.
        $this->assertSame([], ia_provedor_catalogo_mesclar('gemini', $existentes, []));
        $this->assertSame([], ia_provedor_catalogo_mesclar('openai', [['modelo' => 'gpt-6-luna']], [['id' => 'GPT-6-LUNA']]));
    }

    public function testItemDeCatalogoConferido(): void
    {
        $this->assertSame(
            ['id' => 'claude-haiku-5-5', 'nome' => 'Haiku', 'modalidade' => 'texto', 'origem' => 'api'],
            ia_provedor_catalogo_item(['modelo' => ' claude-haiku-5-5 ', 'nome' => 'Haiku', 'modalidade' => 'texto'], 'api')
        );
        $this->assertSame('gpt-x', ia_provedor_catalogo_item(['id' => 'gpt-x', 'modalidade' => 'imagem'], 'qualquer')['nome']);
        $this->assertSame('manual', ia_provedor_catalogo_item(['id' => 'gpt-x', 'modalidade' => 'imagem'], 'qualquer')['origem']);
        $this->assertNull(ia_provedor_catalogo_item(['id' => "gpt-x'; DROP TABLE x;--", 'modalidade' => 'texto']));
        $this->assertNull(ia_provedor_catalogo_item(['id' => 'gpt-x', 'modalidade' => 'video']));
        $this->assertNull(ia_provedor_catalogo_item('gpt-x'));
    }

    public function testModeloPadraoDaModalidadeComRecuoParaAPlataforma(): void
    {
        $catalogo = [
            ['modelo' => 'gpt-6-luna', 'modalidade' => 'texto', 'status' => 'A', 'padrao' => 0],
            ['modelo' => 'gpt-6.2-sol', 'modalidade' => 'multimodal', 'status' => 'A', 'padrao' => 1],
            ['modelo' => 'gpt-image-2.6-flare', 'modalidade' => 'imagem', 'status' => 'I', 'padrao' => 1],
        ];
        $this->assertSame('gpt-6.2-sol', ia_provedor_catalogo_modelo_padrao('openai', $catalogo, 'texto'));
        // Padrão inativo não vale: volta ao padrão da plataforma.
        $this->assertSame('gpt-image-1', ia_provedor_catalogo_modelo_padrao('openai', $catalogo, 'imagem'));
        // Voz para texto sem padrão de plataforma: só o marcado no catálogo do servidor.
        $this->assertSame('', ia_provedor_catalogo_modelo_padrao('gemini', [], 'audio'));
        $this->assertSame('models/gemini-3.5-transcribe', ia_provedor_catalogo_modelo_padrao('gemini', [
            ['modelo' => 'models/gemini-3.5-transcribe', 'modalidade' => 'audio', 'status' => 'A', 'padrao' => 1],
        ], 'audio'));
        $this->assertSame('', ia_provedor_catalogo_modelo_padrao('anthropic', [], 'imagem'));
    }

    // ----------------------------------------------------------------- persistência e painel

    public function testMigrationIdempotenteCriaATabelaDoCatalogo(): void
    {
        $arquivos = glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_create_servidores_ia_modelos_table.php');
        $this->assertCount(1, $arquivos);
        $migration = $this->ler($arquivos[0]);
        $this->assertStringContainsString("if (\$this->hasTable('servidores_ia_modelos'))", $migration);
        foreach (['id_servidores_ia', 'modelo', 'nome', 'modalidade', 'origem', 'status', 'padrao'] as $coluna) {
            $this->assertStringContainsString("addColumn('$coluna'", $migration);
        }
        $this->assertStringContainsString("'unique' => true", $migration);
        $this->assertStringNotContainsString('->drop', $migration);
        // B9: up()/down(), com down() vazio (desfazer apagaria o catálogo do operador).
        $this->assertStringContainsString('public function up(): void', $migration);
        $this->assertMatchesRegularExpression('/public function down\(\): void\s*\{\s*\}/', $migration);
        $this->assertStringNotContainsString('function change(', $migration);
    }

    public function testPainelSoAceitaPostNasAcoesDoCatalogo(): void
    {
        $php = $this->ler(self::MODULO . 'admin-ia.php');
        $inicio = strpos($php, 'function admin_ia_ajax_metodo_recusado(');
        $funcao = substr($php, $inicio, strpos($php, 'function admin_ia_start(') - $inicio);
        // Função pura: carregada à parte, sem o resto do controlador.
        if (!function_exists('admin_ia_ajax_metodo_recusado')) {
            $arquivo = tempnam(sys_get_temp_dir(), 'req356');
            file_put_contents($arquivo, "<?php\n" . $funcao);
            require $arquivo;
            @unlink($arquivo);
        }
        foreach (['modelos_listar', 'modelos_buscar_api', 'modelos_adicionar', 'modelos_restaurar', 'modelos_editar', 'modelos_status', 'modelos_padrao'] as $opcao) {
            $this->assertTrue(admin_ia_ajax_metodo_recusado($opcao, 'GET'), $opcao);
            $this->assertFalse(admin_ia_ajax_metodo_recusado($opcao, 'POST'), $opcao);
            $this->assertStringContainsString("case '$opcao': admin_ia_ajax_$opcao(); break;", $php);
        }
    }

    public function testPainelConfereAcessoNaoApagaENaoDevolveAChave(): void
    {
        $php = $this->ler(self::MODULO . 'admin-ia.php');
        $inicio = strpos($php, '// ==== Catálogo de modelos do servidor');
        $bloco = substr($php, $inicio, strpos($php, '// ==== Start') - $inicio);

        $this->assertStringContainsString("gestor_acesso('modelos')", $bloco);
        $this->assertSame(1, substr_count($bloco, 'function admin_ia_modelos_servidor('));
        // Cada ação passa pela conferência de acesso e do servidor.
        preg_match_all('/function (admin_ia_ajax_modelos_\w+)\(\)\{\s*(?:global \$_GESTOR;\s*)?\$servidor = admin_ia_modelos_servidor\(\);/', $bloco, $acoes);
        $this->assertCount(7, $acoes[1]);
        // DEC-136: o catálogo nunca apaga.
        $this->assertDoesNotMatchRegularExpression('/banco_delete|DELETE\s+FROM|status\s*=\s*.D./i', $bloco);
        // Sem superglobal crua na consulta: só inteiros e listas fixas.
        $this->assertDoesNotMatchRegularExpression("/'extra' => [^\\n]*\\\$_REQUEST/", $bloco);
        $this->assertDoesNotMatchRegularExpression("/banco_update_executar\\([^\\n]*\\\$_REQUEST/", $bloco);
        // A resposta da busca não leva a chave nem o servidor decifrado.
        $busca = substr($bloco, strpos($bloco, 'function admin_ia_ajax_modelos_buscar_api('));
        $busca = substr($busca, 0, strpos($busca, 'function admin_ia_ajax_modelos_adicionar('));
        $this->assertStringNotContainsString("'chave'", substr($busca, strpos($busca, "\$_GESTOR['ajax-json']")));
        $this->assertDoesNotMatchRegularExpression('/ajax-json\'\]\s*=\s*\$servidorIa|error_log/', $busca);
    }

    public function testMensagensDoCatalogoExistemNasDuasLinguas(): void
    {
        $modulo = json_decode($this->ler(self::MODULO . 'admin-ia.json'), true);
        $php = $this->ler(self::MODULO . 'admin-ia.php');
        preg_match_all("/admin_ia_(?:msg|modelos_erro)\\('((?:msg|ui)-[a-z0-9\\-]+)'/", $php, $usadas);
        preg_match_all("/=> '(msg-[a-z0-9\\-]+)'/", $php, $mapa);
        $usadas = array_unique(array_merge($usadas[1], $mapa[1]));
        $this->assertGreaterThan(10, count($usadas));
        foreach (['pt-br', 'en'] as $lingua) {
            $ids = array_column($modulo['resources'][$lingua]['variables'], 'id');
            $this->assertSame([], array_values(array_diff($usadas, $ids)), $lingua);
            $this->assertSame(count($ids), count(array_unique($ids)), "$lingua: variável repetida");
            $html = $this->ler(self::MODULO . "resources/$lingua/pages/admin-ia-editar/admin-ia-editar.html");
            preg_match_all('/@\[\[([a-z0-9\-]+)\]\]@/', $html, $noHtml);
            $this->assertSame([], array_values(array_diff(array_unique($noHtml[1]), $ids)), "$lingua: template");
        }
    }

    public function testTelaDoCatalogoSegueUi3(): void
    {
        foreach (['pt-br', 'en'] as $lingua) {
            $html = $this->ler(self::MODULO . "resources/$lingua/pages/admin-ia-editar/admin-ia-editar.html");
            $inicio = strpos($html, '<section id="admin-ia-catalogo"');
            $this->assertNotFalse($inicio, $lingua);
            $secao = substr($html, $inicio, strpos($html, '</section>', $inicio) - $inicio);
            preg_match_all('/<select\b[^>]*>/', $secao, $selects);
            $this->assertCount(3, $selects[0], $lingua);
            foreach ($selects[0] as $select) {
                $this->assertStringContainsString('data-c2f-select="1"', $select, $lingua);
            }
            $this->assertDoesNotMatchRegularExpression('/<label\b[^>]*>(?:(?!<\/label>).)*<select/s', $secao, "$lingua: select dentro de label");
            $this->assertStringNotContainsString('ui modal', $secao);
            $this->assertStringNotContainsString('onclick=', $secao);
        }
        $js = $this->ler(self::MODULO . 'admin-ia.js');
        $catalogo = substr($js, strpos($js, '// ===== REQ-356 / BL-070'), strpos($js, "if (typeof module !== 'undefined'") - strpos($js, '// ===== REQ-356 / BL-070'));
        $this->assertDoesNotMatchRegularExpression('/innerHTML|insertAdjacentHTML|\.html\(|[^.\w]alert\(|[^.\w]confirm\(|\.modal\(/', $catalogo);
        $this->assertStringContainsString("type: 'POST'", $catalogo);
    }

    public function testHttpDosProvedoresSegueComTlsVerificado(): void
    {
        $codigo = $this->ler(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ia-provedores.php');
        $this->assertStringContainsString('curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);', $codigo);
        $this->assertStringContainsString('curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);', $codigo);
        $this->assertStringContainsString('curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);', $codigo);
        $this->assertStringContainsString('CURLOPT_HTTPGET', $codigo);
        $this->assertDoesNotMatchRegularExpression('/CURLOPT_SSL_VERIFY(?:PEER|HOST)\s*,\s*(?:false|0)\b/', $codigo);
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-353 / BATCH-363 — guarda estático de segurança do código-fonte do Core.
 *
 * Varre `gestor/` e `cli/` (só `.php`, sem `vendor/`, `node_modules/`, bibliotecas vendorizadas,
 * `db/data/` e `tests/`), com comentários removidos pelo tokenizador do PHP. Cada regra passa no estado
 * atual e falha para ocorrência NOVA: as exceções vivem em allowlists com contagem exata por arquivo e
 * a justificativa (ID do achado da auditoria REQ-353 ou motivo técnico). Ao corrigir um item listado,
 * reduza a contagem; para acrescentar, justifique aqui e no relatório do lote.
 */
final class SecurityStaticGuardTest extends TestCase
{
    /** @var array<string, string>|null relpath => código sem comentários */
    private static ?array $fontes = null;

    private const EXCLUIR = '#(^|/)(vendor|node_modules|PHPMailer|fpdf184|SimpleImage|tests)/|(^|/)db/data/#';

    /** @return array<string, string> */
    private static function fontes(): array
    {
        if (self::$fontes !== null) return self::$fontes;

        self::$fontes = [];
        foreach (['gestor', 'cli'] as $raiz) {
            $base = CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . $raiz;
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $arquivo) {
                if (!$arquivo->isFile() || strtolower($arquivo->getExtension()) !== 'php') continue;
                $rel = $raiz . '/' . str_replace('\\', '/', substr($arquivo->getPathname(), strlen($base) + 1));
                if (preg_match(self::EXCLUIR, $rel)) continue;
                self::$fontes[$rel] = self::semComentarios((string) file_get_contents($arquivo->getPathname()));
            }
        }
        ksort(self::$fontes);

        return self::$fontes;
    }

    private static function semComentarios(string $codigo): string
    {
        $saida = '';
        foreach (@token_get_all($codigo) as $token) {
            if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
                $saida .= str_repeat("\n", substr_count($token[1], "\n"));
                continue;
            }
            $saida .= is_array($token) ? $token[1] : $token;
        }

        return $saida;
    }

    /**
     * Conta ocorrências do padrão por arquivo e compara com a allowlist (arquivo => contagem).
     *
     * @param array<string, int> $permitido
     */
    private function exigirContagem(string $regra, string $padrao, array $permitido, ?string $escopo = null): void
    {
        $achado = [];
        foreach (self::fontes() as $rel => $codigo) {
            if ($escopo !== null && !preg_match($escopo, $rel)) continue;
            $n = preg_match_all($padrao, $codigo);
            if ($n > 0) $achado[$rel] = $n;
        }
        ksort($achado);
        ksort($permitido);

        self::assertSame($permitido, $achado, $regra . ': ocorrência nova (ou corrigida sem atualizar a allowlist). Encontrado: ' . json_encode($achado));
    }

    public function testVarreduraEncontraOCodigoDoCore(): void
    {
        self::assertGreaterThan(300, count(self::fontes()));
        self::assertArrayHasKey('gestor/bibliotecas/seguranca.php', self::fontes());
        self::assertArrayNotHasKey('gestor/bibliotecas/PHPMailer/src/PHPMailer.php', self::fontes());
    }

    /** G1 — TLS desligado. Cada exceção é zona AMARELA aguardando decisão (BL-081). */
    public function testVerificacaoTlsDesligadaSoNaAllowlist(): void
    {
        $this->exigirContagem(
            'TLS desligado',
            '/CURLOPT_SSL_VERIFY(?:PEER|HOST)\s*(?:=>|,|\]\s*=)\s*(?:false|0)\b/i',
            [
                // C-TLS-001 corrigido na REQ-354 (atualizacoes_curl_tls_opcoes): atualizador saiu da allowlist.
                // C-TLS-002 corrigido na Fase 2 (admin_plugins_curl_tls_opcoes): admin-plugins saiu da allowlist.
                // C-TLS-003 e C-TLS-004 corrigidos na REQ-355 / BL-081 (ProjectApiClient com api_ca_file;
                // verificação pós-deploy com ATUALIZACOES_CA_BUNDLE). A allowlist ficou vazia.
            ]
        );
    }

    /**
     * REQ-355 / BL-081 — o deploy autenticado por shell (envio do ZIP com Bearer e renovação do token) não
     * desliga a verificação TLS nem segue redirecionamento reenviando a credencial.
     */
    public function testDeployAutenticadoPorShellSemTlsDesligado(): void
    {
        $arquivos = [
            'ai-workspace/en/scripts/projects/deploy-project-v2.sh',
            'ai-workspace/en/scripts/projects/update-system.sh',
            'ai-workspace/en/scripts/api/renew-token.sh',
            'ai-workspace/en/scripts/lib/api-tls.sh',
        ];
        foreach ($arquivos as $rel) {
            $bruto = (string) file_get_contents(CONN2FLOW_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
            // Comentários de shell fora: só o código conta. A recusa explícita da flag antiga
            // (`--insecure)` → log_error + exit 1, em update-system.sh) também não conta.
            $codigo = (string) preg_replace('/^\s*#.*$/m', '', $bruto);
            $codigo = (string) preg_replace('/^\s*--insecure\)\s*$|^\s*log_error "--insecure was removed[^\n]*$/m', '', $codigo);
            self::assertSame(0, preg_match('/(?<![\w-])(?:-k|--insecure)(?![\w-])/', $codigo), $rel . ': -k/--insecure no deploy autenticado');
            self::assertSame(0, preg_match('/--location-trusted|(?<![\w-])-L(?![\w-])|--location(?![\w-])/', $codigo), $rel . ': redirecionamento seguido com credencial');
            self::assertStringNotContainsString('insecure_ssl', $codigo, $rel . ': sinal de TLS inseguro');
        }

        $deploy = (string) file_get_contents(CONN2FLOW_ROOT . '/ai-workspace/en/scripts/projects/deploy-project-v2.sh');
        self::assertStringContainsString('lib/api-tls.sh', $deploy);
        $update = (string) file_get_contents(CONN2FLOW_ROOT . '/ai-workspace/en/scripts/projects/update-system.sh');
        self::assertStringContainsString('c2f_api_tls_opts "$ENV_FILE" "$PROJECT_TARGET"', $update);
        self::assertMatchesRegularExpression('/--insecure\)\s*\n(?:\s*#[^\n]*\n)*\s*log_error[^\n]*\n\s*exit 1/', $update, 'a flag antiga só recusa');
        self::assertMatchesRegularExpression('/curl "\$\{C2F_API_TLS_OPTS\[@\]\}"[^\n]*--connect-timeout \d+ --max-time "\$max_time"/', $deploy);
    }

    /** REQ-355 / BL-081 — clientes PHP com Bearer não seguem redirecionamento. */
    public function testClientesComBearerNaoSeguemRedirecionamento(): void
    {
        $codigo = self::fontes()['cli/src/Support/ProjectApiClient.php'];
        self::assertMatchesRegularExpression('/CURLOPT_FOLLOWLOCATION\s*=>\s*false/', $codigo);
        self::assertDoesNotMatchRegularExpression('/CURLOPT_FOLLOWLOCATION\s*=>\s*true/', $codigo);
        self::assertMatchesRegularExpression('/CURLOPT_SSL_VERIFYPEER\s*=>\s*true/', $codigo);
        self::assertMatchesRegularExpression('/CURLOPT_SSL_VERIFYHOST\s*=>\s*2/', $codigo);
    }

    /** C-TLS-001 (REQ-354) — todo curl do atualizador do core passa pelas opções TLS verificadas. */
    public function testAtualizadorDoCoreUsaTlsVerificado(): void
    {
        $codigo = self::fontes()['gestor/controladores/atualizacoes/atualizacoes-sistema.php'];
        $chamadas = preg_match_all('/curl_setopt_array\(\s*\$ch\s*,/', $codigo);
        self::assertGreaterThan(0, $chamadas);
        self::assertSame($chamadas, preg_match_all('/curl_setopt_array\(\s*\$ch\s*,\s*atualizacoes_curl_tls\(\)\s*\+/', $codigo));
        self::assertMatchesRegularExpression('/CURLOPT_SSL_VERIFYPEER\s*=>\s*true/', $codigo);
        self::assertMatchesRegularExpression('/CURLOPT_SSL_VERIFYHOST\s*=>\s*2/', $codigo);
        self::assertStringContainsString('ATUALIZACOES_CA_BUNDLE', $codigo);
    }

    /** G4 — desserialização de objetos. */
    public function testUnserializeExigeAllowedClasses(): void
    {
        foreach (self::fontes() as $rel => $codigo) {
            if (!preg_match_all('/\bunserialize\s*\(([^;]*)/', $codigo, $m)) continue;
            foreach ($m[1] as $args) {
                self::assertStringContainsString('allowed_classes', $args, $rel . ': unserialize sem allowed_classes');
            }
        }
        $this->addToAssertionCount(1);
    }

    /** G5 — execução dinâmica de código. */
    public function testSemEvalAssertOuCreateFunction(): void
    {
        $this->exigirContagem('eval/assert/create_function', '/(?<![\w>:$\\\\])(?:eval|assert|create_function)\s*\(/i', []);
    }

    /** G6 — aleatoriedade previsível em hash. */
    public function testHashDeAleatoriedadeFracaSoNaAllowlist(): void
    {
        $this->exigirContagem(
            'md5/sha1 de uniqid/rand',
            '/\b(?:md5|sha1)\s*\(\s*(?:uniqid|rand|mt_rand|microtime|time)\b/i',
            [
                // Referência legível de pedido (não é segredo; o pedido é confirmado pela API do PayPal).
                'gestor/bibliotecas/paypal.php' => 1,
                // Sufixo de nome de arquivo temporário do PDF (não é segredo).
                'gestor/bibliotecas/pdf.php' => 1,
            ]
        );
    }

    /** G7 — md5/sha1 só como checksum/cache/identificador nos arquivos já revisados (tabela 2.3 da auditoria). */
    public function testMd5Sha1SoEmArquivosRevisados(): void
    {
        $permitidos = [
            'cli/src/Commands/AssetsMinifyCommand.php',            // hash de conteúdo para cache
            'cli/src/Support/Docs/DocsBuilder.php',               // ids de âncora
            'cli/src/Support/GuardsDeployTarget.php',             // nome do arquivo de trava
            'gestor/bibliotecas/autenticacao.php',                // nome do arquivo do limite de tentativas; só naquela função
            'gestor/bibliotecas/comunicacao-fila.php',            // SHA1(DATABASE()) do SQL: nome do GET_LOCK
            'gestor/bibliotecas/db-data.php',                     // checksum de sincronização
            'gestor/bibliotecas/dist-publicacao.php',             // integridade de cópia local
            'gestor/bibliotecas/gestor.php',                      // cache de CSS/head e css_source_hash
            'gestor/bibliotecas/paypal.php',                      // referência de pedido
            'gestor/bibliotecas/pdf.php',                         // nome de temporário
            'gestor/config.php',                                  // sufixo do nome do cookie por host
            'gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php', // checksums de recursos
            'gestor/controladores/agents/arquitetura/recuperacao-dados-recursos.php', // comparação de arquivos
            'gestor/controladores/agents/arquitetura/tailwind-consolidado.php', // css_sha1: comparado com o manifesto de dist/
            'gestor/controladores/plataforma-gateways/plataforma-gateways.php', // nome do arquivo de rate limit
            'gestor/modulos/admin-arquivos/admin-arquivos.php',   // caminho_hash gravado no banco
            'gestor/modulos/forms-search/forms-search.widget.php', // id de busca para log
        ];

        $achados = [];
        foreach (self::fontes() as $rel => $codigo) {
            if (preg_match('/\b(?:md5|sha1)(?:_file)?\s*\(/i', $codigo)) $achados[] = $rel;
            // Biblioteca de autenticação: a exceção é da função, não do arquivo.
            if ($rel === 'gestor/bibliotecas/autenticacao.php') {
                $fora = preg_replace('/^function autenticacao_limite_arquivo\(.*?^}/ms', '', str_replace("\r\n", "\n", $codigo), -1, $funcoes);
                self::assertSame([1, 0], [$funcoes, preg_match_all('/\b(?:md5|sha1)(?:_file)?\s*\(/i', (string)$fora)], $rel . ': md5/sha1 fora de autenticacao_limite_arquivo()');
            }
        }
        sort($permitidos);

        self::assertSame($permitidos, $achados, 'md5/sha1 em arquivo novo: use hash(\'sha256\') ou random_bytes() e, se for só checksum, justifique aqui.');
    }

    /** C-AUTH-006 (VERMELHA) — "assinatura" por cifragem com chave pública. */
    public function testCifragemComChavePublicaSoNaAllowlist(): void
    {
        $this->exigirContagem(
            'openssl_public_encrypt',
            '/\bopenssl_public_encrypt\s*\(/',
            [
                // JWT web e cifragem de segredos (C-AUTH-006, migração é REQ futura).
                'gestor/bibliotecas/autenticacao.php' => 3,
                'gestor/bibliotecas/usuario.php' => 1,
            ]
        );
    }

    /** G10 (parte 1) — superglobal concatenada direto em SQL. */
    public function testSemSuperglobalInterpoladaEmSql(): void
    {
        $this->exigirContagem(
            'superglobal em SQL',
            '/(?:WHERE|AND|OR|LIKE|ORDER BY|LIMIT|SET|VALUES)[^;\n]*[\'"]\s*\.\s*\$_(?:REQUEST|GET|POST|COOKIE)\[/i',
            []
        );
    }

    /** Helpers de banco sem escape não ganham chamadores. */
    public function testHelpersDeBancoSemEscapeSemChamadores(): void
    {
        $this->exigirContagem(
            'banco_*_varios',
            '/(?<!function\s)\b(?:banco_update_varios|banco_insert_varios|banco_insert_varios_tudo|banco_delete_varios)\s*\(/',
            []
        );
    }

    /** G8 (C-AUTH-007) — redirecionamento com entrada crua. */
    public function testRedirecionamentoComEntradaCruaSoNaAllowlist(): void
    {
        $this->exigirContagem('Location com superglobal', '/header\(\s*[\'"]Location:[^;]*\$_(?:REQUEST|GET|POST)/i', []);
        $this->exigirContagem(
            'gestor_redirecionar com superglobal',
            '/gestor_redirecionar\(\s*\$_(?:REQUEST|GET|POST)/',
            [
                // `redirect` interno do excluir/status, e a volta de `interface_acao_guardada()` quando a ação é recusada
                // (REQ-405, mesmo padrão); gestor_redirecionar() reduz a caminho local (C-AUTH-007).
                'gestor/bibliotecas/interface.php' => 3,
            ]
        );
    }

    /** C-SSRF-003 — toda saída HTTP do servidor tem prazo. */
    public function testCurlComTimeoutNasBibliotecasEModulos(): void
    {
        foreach (self::fontes() as $rel => $codigo) {
            if (!preg_match('#^gestor/(bibliotecas|modulos|controladores)/#', $rel)) continue;
            if (!preg_match('/\bcurl_init\s*\(/', $codigo)) continue;
            self::assertMatchesRegularExpression('/CURLOPT_TIMEOUT\b/', $codigo, $rel . ': curl_init sem CURLOPT_TIMEOUT');
        }
    }

    /** C-LOG-001 — debug SMTP não pode ecoar na resposta. */
    public function testSmtpDebugTemSaidaControlada(): void
    {
        foreach (self::fontes() as $rel => $codigo) {
            if (!preg_match('/SMTPDebug\s*=/', $codigo)) continue;
            self::assertStringContainsString('Debugoutput', $codigo, $rel . ': SMTPDebug sem Debugoutput');
        }
        $this->addToAssertionCount(1);
    }

    /** G3 — execução de processo só nos pontos revisados (tabela 2.2 da auditoria; todos com escape/array). */
    public function testExecucaoDeProcessoSoNaAllowlist(): void
    {
        $this->exigirContagem(
            'execução de processo',
            '/(?<![\w>:$\\\\])(?:shell_exec|exec|passthru|system|popen|proc_open|pcntl_exec)\s*\(/i',
            [
                'cli/src/Commands/AssetsFontsCommand.php' => 1,
                'cli/src/Commands/AssetsMinifyCommand.php' => 2,
                'cli/src/Commands/AssetsPublishCommand.php' => 1,
                'cli/src/Commands/AssetsVendorCommand.php' => 1,
                'cli/src/Commands/AuthCookieCommand.php' => 1,
                'cli/src/Commands/BaseAdminCommand.php' => 1,
                'cli/src/Commands/CssAuditCommand.php' => 2,
                'cli/src/Commands/DockerLogsCommand.php' => 1,
                'cli/src/Commands/DockerPhpVersionCommand.php' => 1,
                'cli/src/Commands/DockerStatusCommand.php' => 1,
                'cli/src/Commands/DockerTruncateLogsCommand.php' => 1,
                'cli/src/Commands/DocsBuildCommand.php' => 1,
                'cli/src/Commands/MotionCommand.php' => 1,
                'cli/src/Commands/PageInspectCommand.php' => 2,
                'cli/src/Commands/ProjectVerifyCommand.php' => 1,
                'cli/src/Commands/UpdateCoreCommand.php' => 1,
                'cli/src/Support/CoreTransportResolver.php' => 1,
                'cli/src/Support/DemoWasmBundle.php' => 1,
                // REQ-355: o proc_open dos comandos do pipeline (BaseProcessCommand, ResourcesSync, CssRebuild, DbTest) mudou para cá: leitura sem travamento em Linux e Windows.
                'cli/src/Support/ProcessStreams.php' => 1,
                'cli/src/Support/Docs/DocsAuditor.php' => 1,
                'gestor/bibliotecas/atualizacoes-execucao.php' => 1,
                'gestor/bibliotecas/demo-pacote.php' => 1,
                'gestor/bibliotecas/instalacao-manifesto.php' => 1,
                // REQ-359: além do exec do CLI, worker Node, pool paralelo e taskkill /T; todos em array com bypass_shell, sem shell.
                'gestor/controladores/agents/arquitetura/tailwind-recursos.php' => 4,
                // passthru do bootstrap + proc_open (array, sem shell) da etapa de banco em subprocesso (REQ-355 / BL-066).
                'gestor/controladores/atualizacoes/atualizacoes-sistema.php' => 2,
                'gestor/modulos/admin-cron/includes/admin-cron-dispatch.php' => 2,
            ]
        );
    }

    /** G13 — extração de ZIP só nos pontos revisados para ZIP Slip. */
    public function testExtracaoDeZipSoNaAllowlist(): void
    {
        $this->exigirContagem(
            'extractTo',
            '/->extractTo\s*\(/',
            [
                'gestor/bibliotecas/plugins-installer.php' => 1,     // entradas validadas antes (C-UPL-003)
                'gestor/controladores/api/api.php' => 1,             // deploy de projeto (token de administrador)
                'gestor/controladores/atualizacoes/atualizacoes-sistema.php' => 1,
            ]
        );
    }

    /** C-AUTH-002 — `forcarId` não volta a valer só em GET. */
    public function testForcarIdNaoDependeDoMetodo(): void
    {
        $this->exigirContagem('forcarId só em GET', '/isset\(\$forcarId\)\s*&&\s*\$_SERVER\[\'REQUEST_METHOD\'\]/', []);
    }

    /** C-AUTH-003 — rotas privilegiadas da API sem o guarda genérico. */
    public function testApiGenericaSoNoGuardaENosHooksDeModulo(): void
    {
        $this->exigirContagem(
            'api_authenticate(true)',
            '/\bapi_authenticate\(\s*true\s*\)/',
            [
                // 1 dentro de api_authenticate_privilegiado(), 1 em api_handle_modulo() (RBAC do hook do módulo),
                // 1 em api_autorizar() (REQ-356: autenticação + escopo + RBAC) e 1 em api_rota_cobrar_escopo()
                // (REQ-356, revisão BL-073 M1: o roteador cobra o escopo de project/system antes do handler,
                // que mantém o api_authenticate_privilegiado()).
                'gestor/controladores/api/api.php' => 4,
            ]
        );
    }

    /** Corpo de uma função (do `function nome(` até o primeiro `}` na coluna 0). */
    private static function corpoFuncao(string $codigo, string $nome): string
    {
        $codigo = str_replace("\r\n", "\n", $codigo);
        $inicio = strpos($codigo, 'function ' . $nome . '(');
        self::assertNotFalse($inicio, $nome . ' não encontrada');
        $fim = strpos($codigo, "\n}\n", (int)$inicio);
        self::assertNotFalse($fim);

        return substr($codigo, (int)$inicio, (int)$fim - (int)$inicio);
    }

    /**
     * REQ-356 (revisão BL-074, MÉDIO 3) — negação por padrão: toda rota de topo do roteador da API tem
     * escopo declarado na tabela `usuario_api_rota_escopo_exigido()`. Rota que a tabela declara sem
     * escopo (null) só é aceita se estiver em `api_rotas_sem_escopo()`. Falha ao acrescentar um `case`
     * novo ao switch sem declará-lo.
     */
    public function testTodaRotaDeTopoDaApiTemEscopoDeclarado(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';

        $api = self::fontes()['gestor/controladores/api/api.php'];
        $roteador = self::corpoFuncao($api, 'api_route_request');
        $tabela = self::corpoFuncao(self::fontes()['gestor/bibliotecas/usuario.php'], 'usuario_api_rota_escopo_exigido');

        // Só os `case` do switch principal (8 espaços); os do sub-switch de `oauth` ficam mais fundos.
        preg_match_all("/^ {8}case '([a-z0-9_-]+)':/m", $roteador, $m);
        $rotas = $m[1];
        self::assertContains('mcp', $rotas);
        self::assertGreaterThanOrEqual(9, count($rotas));

        preg_match_all("/case\s+'([a-z0-9_-]+)':/", $tabela, $m);
        $declaradas = $m[1];

        $lista = function (string $funcao) use ($api): array {
            preg_match("/function {$funcao}\(\): array \{\s*return \[([^\]]*)\];/", $api, $m);
            self::assertNotEmpty($m, "$funcao() não encontrada");
            preg_match_all("/'([a-z0-9_-]+)'/", $m[1], $itens);
            return $itens[1];
        };
        $semEscopo = $lista('api_rotas_sem_escopo');
        $comEscopo = $lista('api_rotas_com_escopo');

        // Toda rota de topo explícita está declarada na tabela e cai em EXATAMENTE uma das listas:
        // sem escopo (tabela devolve null) ou com escopo COBRADO pelo roteador (tabela devolve escopo).
        foreach ($rotas as $rota) {
            self::assertContains($rota, $declaradas, "rota de topo '$rota' sem escopo declarado em usuario_api_rota_escopo_exigido()");
            foreach (['GET', 'POST'] as $metodo) {
                if (usuario_api_rota_escopo_exigido($rota, $metodo) === null) {
                    self::assertContains($rota, $semEscopo, "rota '$rota' sem escopo e fora de api_rotas_sem_escopo()");
                    self::assertNotContains($rota, $comEscopo, $rota);
                } else {
                    self::assertContains($rota, $comEscopo, "rota '$rota' tem escopo declarado mas o roteador não o cobra (api_rotas_com_escopo())");
                    self::assertNotContains($rota, $semEscopo, $rota);
                }
            }
        }
        self::assertSame([], array_diff($semEscopo, $rotas), 'api_rotas_sem_escopo() com rota que não existe no switch');
        self::assertSame([], array_diff($comEscopo, $rotas), 'api_rotas_com_escopo() com rota que não existe no switch');

        // O escopo é COBRADO antes do switch, não só declarado.
        $tabelaPos = strpos($roteador, '$escopo_rota = usuario_api_rota_escopo_exigido($endpoint');
        $cobranca = strpos($roteador, 'api_rota_cobrar_escopo($endpoint, $escopo_rota);');
        $switch = strpos($roteador, 'switch ($endpoint)');
        self::assertNotFalse($tabelaPos);
        self::assertNotFalse($cobranca, 'o roteador não chama api_rota_cobrar_escopo()');
        self::assertLessThan($cobranca, $tabelaPos);
        self::assertLessThan($switch, $cobranca);
        self::assertStringContainsString('in_array($endpoint, api_rotas_com_escopo(), true)', $roteador);
        self::assertStringContainsString('!in_array($endpoint, api_rotas_sem_escopo(), true)', $roteador);

        // E a cobrança passa pelo guarda único de escopo, nos dois caminhos (MCP e envelope da API).
        $cobrar = self::corpoFuncao($api, 'api_rota_cobrar_escopo');
        self::assertSame(2, substr_count($cobrar, 'api_exigir_escopo('));
        self::assertStringContainsString("api_exigir_escopo(api_mcp_autenticar(), \$escopo, 'api_mcp_recusar_escopo')", $cobrar);
        self::assertStringContainsString('api_exigir_escopo(api_authenticate(true), $escopo)', $cobrar);
        self::assertSame('mcp:read', usuario_api_rota_escopo_exigido('mcp', 'POST'));
        self::assertSame('deploy', usuario_api_rota_escopo_exigido('project', 'POST'));
    }

    /** C-CSRF-001 — sinalizadores de gravação não são tratados como GET legítimo. */
    public function testValidadorCsrfRecusaSinalizadorEmGet(): void
    {
        $seguranca = self::fontes()['gestor/bibliotecas/seguranca.php'];
        $inicio = strpos($seguranca, 'function seguranca_csrf_requisicao_validar(){');
        self::assertNotFalse($inicio);
        $corpo = substr($seguranca, $inicio, 900);
        $guarda = strpos($corpo, 'seguranca_csrf_sinalizador_get_recusar(');
        $saidaGet = strpos($corpo, "if(!in_array(\$metodo, Array('POST', 'PUT', 'PATCH', 'DELETE'), true)) return true;");
        self::assertNotFalse($guarda);
        self::assertNotFalse($saidaGet);
        self::assertLessThan($saidaGet, $guarda, 'a recusa do sinalizador em GET precisa vir antes da liberação de GET');
    }
}

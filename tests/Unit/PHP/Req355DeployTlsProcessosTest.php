<?php

declare(strict_types=1);

use Conn2Flow\Cli\Support\ProcessStreams;
use Conn2Flow\Cli\Support\ProjectApiClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_ROOT . '/cli/src/Support/ProcessStreams.php';
require_once CONN2FLOW_ROOT . '/cli/src/Support/ProjectApiClient.php';
require_once CONN2FLOW_ROOT . '/gestor/bibliotecas/instalacao-manifesto.php';

/**
 * REQ-355 / BATCH-365 — partição 4A.
 *
 * - Correção 1 do diagnóstico da REQ-351: `ProcessStreams` lê stdout e stderr sem bloqueio (sem travar com
 *   stderr grande, entregando linhas na hora).
 * - BL-081 (C-TLS-003): `ProjectApiClient` verifica TLS sempre, com `api_ca_file`, e não segue redirect
 *   (o Bearer nunca vai a outro destino).
 * - BL-081 (C-TLS-004): a verificação pós-deploy separa falha de confiança TLS de indisponibilidade.
 * - BL-081: `lib/api-tls.sh` do deploy por shell.
 */
final class Req355DeployTlsProcessosTest extends TestCase
{
    private string $tmp = '';

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req355-tls-' . uniqid() . DIRECTORY_SEPARATOR;
        mkdir($this->tmp, 0777, true);
    }

    protected function tearDown(): void
    {
        if ($this->tmp === '' || !is_dir($this->tmp)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($this->tmp);
    }

    // ------------------------------------------------------------------ leitura sem travamento

    /**
     * Estratégias: alternada (Linux/macOS) e Windows (stderr em arquivo). No Linux as duas rodam; no Windows
     * só a dele — a alternada é justamente a que trava lá.
     *
     * @return array<string, array{0: bool}>
     */
    public static function estrategias(): array
    {
        $casos = ['windows (stderr em arquivo)' => [true]];
        if (PHP_OS_FAMILY !== 'Windows') $casos['alternada (pipes não bloqueantes)'] = [false];
        return $casos;
    }

    /** @return array{started: bool, code: int, stdout: string, stderr: string, error: string, out: list<string>, err: list<string>} */
    private static function rodar(string $codigo, bool $windows, ?callable $aoOut = null, ?callable $aoErr = null): array
    {
        $out = [];
        $err = [];
        $r = ProcessStreams::run(
            [PHP_BINARY, '-r', $codigo],
            null,
            null,
            function (string $l) use (&$out, $aoOut): void { $out[] = $l; if ($aoOut) $aoOut($l); },
            function (string $l) use (&$err, $aoErr): void { $err[] = $l; if ($aoErr) $aoErr($l); },
            $windows
        );
        return $r + ['out' => $out, 'err' => $err];
    }

    #[DataProvider('estrategias')]
    public function testStderrGrandeNaoTravaEChegaInteiro(bool $windows): void
    {
        $r = self::rodar('fwrite(STDERR, str_repeat("w", 300000) . "\n"); for ($i = 0; $i < 3; $i++) echo "saida $i\n"; exit(5);', $windows);

        self::assertTrue($r['started']);
        self::assertSame(5, $r['code']);
        self::assertSame(["saida 0\n", "saida 1\n", "saida 2\n"], $r['out']);
        self::assertSame(300001, strlen(implode('', $r['err'])));
        self::assertSame($r['stderr'], implode('', $r['err']));
    }

    #[DataProvider('estrategias')]
    public function testStdoutGrandeNaoTrava(bool $windows): void
    {
        $r = self::rodar('for ($i = 0; $i < 20000; $i++) echo "linha $i\n";', $windows);
        self::assertSame(0, $r['code']);
        self::assertCount(20000, $r['out']);
        self::assertSame("linha 19999\n", end($r['out']));
    }

    #[DataProvider('estrategias')]
    public function testSaidaMistaGrandeNaoTrava(bool $windows): void
    {
        $r = self::rodar('for ($i = 0; $i < 5000; $i++) { echo "o$i\n"; fwrite(STDERR, str_repeat("e", 100) . "\n"); } exit(2);', $windows);
        self::assertSame(2, $r['code']);
        self::assertCount(5000, $r['out']);
        self::assertSame(5000 * 101, strlen($r['stderr']));
    }

    #[DataProvider('estrategias')]
    public function testWarningsAparecemDuranteAExecucao(bool $windows): void
    {
        $quando = [];
        $r = self::rodar(
            'fwrite(STDERR, "aviso cedo\n"); echo "marco\n"; usleep(800000); echo "fim\n";',
            $windows,
            function (string $l) use (&$quando): void { $quando[trim($l)] = microtime(true); },
            function (string $l) use (&$quando): void { $quando['err'] = microtime(true); }
        );

        self::assertSame(0, $r['code']);
        self::assertArrayHasKey('err', $quando);
        self::assertGreaterThan(0.4, $quando['fim'] - $quando['err'], 'o stderr foi entregue antes de o processo terminar');
    }

    #[DataProvider('estrategias')]
    public function testLinhaSemQuebraFinalEhEntregueECodigoZero(bool $windows): void
    {
        $r = self::rodar('echo "sem quebra"; fwrite(STDERR, "erro sem quebra");', $windows);
        self::assertSame(0, $r['code']);
        self::assertSame(['sem quebra'], $r['out']);
        self::assertSame(['erro sem quebra'], $r['err']);
    }

    public function testTemporarioDoStderrEhRemovido(): void
    {
        $antes = glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-stderr-*') ?: [];
        self::rodar('fwrite(STDERR, "x\n");', true);
        $depois = glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-stderr-*') ?: [];
        self::assertSame([], array_values(array_diff($depois, $antes)));
    }

    public function testPontosDoPipelineUsamOExecutor(): void
    {
        foreach (['BaseProcessCommand', 'ResourcesSyncCommand', 'CssRebuildCommand', 'DbTestCommand'] as $classe) {
            $f = (string)file_get_contents(CONN2FLOW_ROOT . '/cli/src/Commands/' . $classe . '.php');
            self::assertStringContainsString('ProcessStreams::run(', $f, $classe);
            self::assertStringNotContainsString('proc_open(', $f, $classe . ': proc_open próprio com leitura sequencial');
        }
    }

    // ------------------------------------------------------------------ ProjectApiClient (C-TLS-003)

    public function testOpcoesSempreVerificamTlsENaoSeguemRedirect(): void
    {
        foreach ([null, '127.0.0.1'] as $ip) {
            $o = ProjectApiClient::curlOptions('POST', 'https://site.local/_api/x', 'tok', 'p', '{}', 30, $ip, null);
            self::assertTrue($o[CURLOPT_SSL_VERIFYPEER]);
            self::assertSame(2, $o[CURLOPT_SSL_VERIFYHOST]);
            self::assertFalse($o[CURLOPT_FOLLOWLOCATION]);
            self::assertSame(0, $o[CURLOPT_MAXREDIRS]);
            self::assertArrayNotHasKey(CURLOPT_CAINFO, $o);
        }
        $comCa = ProjectApiClient::curlOptions('GET', 'https://site.local/', 'tok', 'p', null, 30, '127.0.0.1', '/ca/lab.crt');
        self::assertSame('/ca/lab.crt', $comCa[CURLOPT_CAINFO]);
        self::assertSame(['site.local:443:127.0.0.1'], $comCa[CURLOPT_RESOLVE]);
        self::assertTrue($comCa[CURLOPT_SSL_VERIFYPEER]);
    }

    public function testCaDoAmbiente(): void
    {
        $ca = $this->tmp . 'lab.crt';
        file_put_contents($ca, "-----BEGIN CERTIFICATE-----\n");
        self::assertSame($ca, ProjectApiClient::caFile(['api_ca_file' => $ca], null));
        self::assertNull(ProjectApiClient::caFile([], $this->tmp), 'sem api_ca_file e sem local: CA do sistema');

        // Projeto local: a CA legada do Lab em ~/.conn2flow-lab-ca.crt (migração), nunca modo inseguro.
        file_put_contents($this->tmp . ProjectApiClient::LAB_CA_LEGADA, "x");
        self::assertSame(rtrim($this->tmp, '/\\') . DIRECTORY_SEPARATOR . ProjectApiClient::LAB_CA_LEGADA, ProjectApiClient::caFile(['local' => true], $this->tmp));
        self::assertNull(ProjectApiClient::caFile(['local' => false], $this->tmp));

        // `~/` expande para o home.
        self::assertSame(rtrim($this->tmp, '/\\') . '/lab.crt', ProjectApiClient::caFile(['api_ca_file' => '~/lab.crt'], $this->tmp));
    }

    public function testCaDeclaradaAusenteEhErroENaoFallbackInseguro(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('api_ca_file');
        new ProjectApiClient(['accessUrl' => 'https://site.local/', 'id' => 'p', 'config' => [
            'api' => ['access_token' => 'tok'], 'api_ca_file' => $this->tmp . 'nao-existe.crt',
        ]], $this->tmp);
    }

    public function testDescricaoSeparaTlsDeIndisponibilidadeEDeRedirect(): void
    {
        $tls = ProjectApiClient::describeError(['http' => 0, 'erro' => 'SSL certificate problem', 'tls' => true, 'json' => null, 'corpo' => '']);
        self::assertStringContainsString('confiança TLS', $tls);
        self::assertStringContainsString('api_ca_file', $tls);
        $rede = ProjectApiClient::describeError(['http' => 0, 'erro' => 'Connection refused', 'tls' => false, 'json' => null, 'corpo' => '']);
        self::assertStringContainsString('sem resposta da API', $rede);
        $redir = ProjectApiClient::describeError(['http' => 302, 'erro' => '', 'redirect' => 'https://outro.test/', 'json' => null, 'corpo' => '']);
        self::assertStringContainsString('redirecionamento não seguido', $redir);
        self::assertStringContainsString('https://outro.test/', $redir);
    }

    private static function portaLivre(): int
    {
        $s = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($s, $errstr);
        $nome = (string)stream_socket_get_name($s, false);
        fclose($s);
        return (int)substr($nome, (int)strrpos($nome, ':') + 1);
    }

    /** @return resource */
    private static function servidor(int $porta, string $roteador)
    {
        $p = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $porta, $roteador], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($p);
        for ($i = 0; $i < 100; $i++) {
            $c = @fsockopen('127.0.0.1', $porta, $e, $m, 0.1);
            if ($c) { fclose($c); return $p; }
            usleep(50000);
        }
        proc_terminate($p);
        self::markTestSkipped('servidor embutido do PHP não subiu');
    }

    /** Um 302 para outra origem volta como resposta: a outra origem nunca recebe a requisição com Bearer. */
    public function testRedirectNaoReenviaBearerParaOutroDestino(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') self::markTestSkipped('roda no Lab Linux (servidor embutido com /dev/null)');
        $portaA = self::portaLivre();
        $portaB = self::portaLivre();
        $captura = $this->tmp . 'captura.json';
        file_put_contents($this->tmp . 'a.php', '<?php header("Location: http://127.0.0.1:' . $portaB . '/roubo", true, 302); echo "redir";');
        file_put_contents($this->tmp . 'b.php', '<?php file_put_contents(' . var_export($captura, true) . ', json_encode(["auth" => $_SERVER["HTTP_AUTHORIZATION"] ?? null])); echo "{}";');
        $a = self::servidor($portaA, $this->tmp . 'a.php');
        $b = self::servidor($portaB, $this->tmp . 'b.php');
        try {
            $api = new ProjectApiClient(['accessUrl' => 'http://127.0.0.1:' . $portaA . '/', 'id' => 'p', 'config' => ['api' => ['access_token' => 'bearer-sintetico']]], $this->tmp);
            $r = $api->request('POST', '_api/project/update', ['x' => 1], 20);

            self::assertSame(302, $r['http']);
            self::assertStringContainsString((string)$portaB, $r['redirect']);
            usleep(200000);
            self::assertFileDoesNotExist($captura, 'o destino do redirect não pode receber a chamada com o Bearer');

            // Controle: a captura funciona (a ausência acima é significativa).
            $ch = curl_init('http://127.0.0.1:' . $portaB . '/controle');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
            curl_exec($ch);
            self::assertFileExists($captura);
            self::assertStringNotContainsString('bearer-sintetico', (string)file_get_contents($captura));
        } finally {
            proc_terminate($a);
            proc_terminate($b);
            proc_close($a);
            proc_close($b);
        }
    }

    // ------------------------------------------------------------------ verificação pós-deploy (C-TLS-004)

    public function testSaudeVerificaTlsSemSeguirRedirect(): void
    {
        $o = instalacao_saude_curl_opcoes('https://site.local/', '127.0.0.1', '/ca/lab.crt');
        self::assertTrue($o[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(2, $o[CURLOPT_SSL_VERIFYHOST]);
        self::assertFalse($o[CURLOPT_FOLLOWLOCATION]);
        self::assertSame('/ca/lab.crt', $o[CURLOPT_CAINFO]);
        self::assertTrue(instalacao_saude_erro_tls(60));
        self::assertFalse(instalacao_saude_erro_tls(7));
    }

    public function testFalhaDeConfiancaTlsNaoAtestaSucessoNemViraIndisponivel(): void
    {
        $tls = function () { return INSTALACAO_SAUDE_TLS_FALHOU; };
        $s = instalacao_saude_verificar($this->tmp, 0, 'exemplo.test', ['http' => $tls]);
        self::assertNull($s['http'], 'TLS inválido não atesta HTTP');
        self::assertStringContainsString('falha de confiança TLS', implode(' ', $s['avisos']));
        self::assertStringNotContainsString('sem conexão', implode(' ', $s['avisos']));

        // TLS falhou pelo DNS mas o endereço local respondeu com certificado válido: vale o local.
        $misto = function (string $url, ?string $ip) { return $ip === null ? INSTALACAO_SAUDE_TLS_FALHOU : 200; };
        $s = instalacao_saude_verificar($this->tmp, 0, 'exemplo.test', ['http' => $misto]);
        self::assertSame(200, $s['http']);
        self::assertSame([], $s['avisos']);
    }

    // ------------------------------------------------------------------ lib/api-tls.sh

    /** @return list<string> */
    private function opcoesShell(array $projeto, string $home): array
    {
        if (DIRECTORY_SEPARATOR === '\\' || !is_executable('/usr/bin/jq') || !is_executable('/bin/bash')) {
            self::markTestSkipped('bash/jq do Lab Linux');
        }
        $env = $this->tmp . 'environment.json';
        file_put_contents($env, json_encode(['devProjects' => ['p' => $projeto]]));
        $lib = CONN2FLOW_ROOT . '/ai-workspace/en/scripts/lib/api-tls.sh';
        $script = '. ' . escapeshellarg($lib) . '; c2f_api_tls_opts ' . escapeshellarg($env) . ' p || exit 9; printf "%s\n" "${C2F_API_TLS_OPTS[@]}"';
        $r = ProcessStreams::run(['/bin/bash', '-c', $script], null, ['HOME' => $home, 'PATH' => '/usr/bin:/bin'], function (string $l): void {}, function (string $l): void {});
        if ($r['code'] !== 0) return ['exit=' . $r['code']];
        return array_values(array_filter(explode("\n", $r['stdout']), 'strlen'));
    }

    public function testShellUsaCaDoAmbienteOuDoSistemaENuncaInseguro(): void
    {
        $home = rtrim($this->tmp, '/');
        $ca = $this->tmp . 'lab.crt';
        file_put_contents($ca, 'x');

        self::assertSame(['--cacert', $ca, '--ssl-no-revoke'], $this->opcoesShell(['api_ca_file' => $ca], $home));
        self::assertSame(['--cacert', $home . '/lab.crt', '--ssl-no-revoke'], $this->opcoesShell(['api_ca_file' => '~/lab.crt'], $home));
        self::assertSame(['exit=9'], $this->opcoesShell(['api_ca_file' => $this->tmp . 'falta.crt'], $home), 'CA declarada e ausente é erro');
        self::assertSame(['--ssl-no-revoke'], $this->opcoesShell(['local' => true, 'url' => 'https://x.local/'], $home), 'local sem CA: CA do sistema, sem -k');

        file_put_contents($this->tmp . '.conn2flow-lab-ca.crt', 'x');
        self::assertSame(['--cacert', $home . '/.conn2flow-lab-ca.crt', '--ssl-no-revoke'], $this->opcoesShell(['local' => true], $home));
        self::assertSame([], $this->opcoesShell(['local' => false], $home), 'CA legada só para local: true');
    }
}

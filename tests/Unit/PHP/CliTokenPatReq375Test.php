<?php

declare(strict_types=1);

use Conn2Flow\Cli\Support\ProjectApiClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_ROOT . '/cli/src/Support/ProjectApiClient.php';

/**
 * REQ-375 / BATCH-385 (dono B): PAT x OAuth antigo na CLI e nos scripts, contra um servidor falso local
 * (`php -S`), com tokens sintéticos. Cada cenário roda em um diretório temporário com cópia dos scripts e
 * um `environment.json` próprio; nada do ambiente real é lido.
 *
 * Os scripts rodam com um `curl` e um `jq` interpostos que anotam os argumentos recebidos: é a prova de
 * que nenhum token aparece na lista de processos (`ps`).
 */
final class CliTokenPatReq375Test extends TestCase
{
    private const PAT_OK = 'c2f_pat_sintetico_ok_0001';
    private const PAT_RECUSADO = 'c2f_pat_sintetico_recusado_0002';
    private const PAT_SEM_ESCOPO = 'c2f_pat_sintetico_escopo_0003';
    private const JWT_OK = 'jwt.sintetico-ok.0004';
    private const JWT_VENCIDO = 'jwt.sintetico-vencido.0005';
    private const JWT_NOVO = 'jwt.sintetico-novo.0006';
    private const REFRESH = 'refresh.sintetico.0007';
    private const REFRESH_NOVO = 'refresh.sintetico-novo.0008';

    private string $tmp = '';
    private string $url = '';
    /** @var resource|null */
    private $servidor = null;

    protected function setUp(): void
    {
        $this->tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req375-' . uniqid();
        mkdir($this->tmp . '/bin', 0777, true);
        mkdir($this->tmp . '/projeto', 0777, true);
        file_put_contents($this->tmp . '/projeto/index.txt', 'projeto sintetico');
        $this->subirServidor();
    }

    protected function tearDown(): void
    {
        if (is_resource($this->servidor)) {
            proc_terminate($this->servidor);
            proc_close($this->servidor);
        }
        if ($this->tmp === '' || !is_dir($this->tmp)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($this->tmp);
    }

    // ------------------------------------------------------------------ apoio

    private function subirServidor(): void
    {
        $zip = $this->tmp . '/recover.zip';
        $z = new ZipArchive();
        $z->open($zip, ZipArchive::CREATE);
        $z->addFromString('vazio.txt', 'x');
        $z->close();

        $mapa = var_export([
            self::PAT_OK => 200, self::PAT_RECUSADO => 401, self::PAT_SEM_ESCOPO => 403,
            self::JWT_OK => 200, self::JWT_VENCIDO => 401, self::JWT_NOVO => 200,
        ], true);
        $par = var_export(['access_token' => self::JWT_NOVO, 'refresh_token' => self::REFRESH_NOVO], true);
        file_put_contents($this->tmp . '/router.php', '<?php
            $caminho = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
            $auth = (string)($_SERVER["HTTP_AUTHORIZATION"] ?? "");
            $corpo = (string)file_get_contents("php://input");
            file_put_contents(__DIR__ . "/pedidos.log", json_encode(["caminho" => $caminho, "auth" => $auth, "corpo" => substr($corpo, 0, 200)]) . "\n", FILE_APPEND);
            $corte = is_file(__DIR__ . "/corte") ? (int)file_get_contents(__DIR__ . "/corte") : 0;
            if ($caminho === "/_api/oauth/refresh") {
                if ($corte) {
                    http_response_code($corte);
                    header("Content-Type: application/json");
                    echo json_encode(["status" => "error", "message" => "resposta-sintetica-" . $corte]);
                    return;
                }
                header("Content-Type: application/json");
                echo json_encode(["status" => "success", "data" => ' . $par . ']);
                return;
            }
            $mapa = ' . $mapa . ';
            $codigo = $mapa[substr($auth, 7)] ?? 401;
            http_response_code($codigo);
            if ($codigo === 200 && $caminho === "/_api/project/recover") {
                header("Content-Type: application/zip");
                readfile(__DIR__ . "/recover.zip");
                return;
            }
            header("Content-Type: application/json");
            echo json_encode($codigo === 200
                ? ["status" => "success", "data" => ["sid" => "s1", "exec_id" => "1", "next" => "finalize", "finished" => true]]
                : ["status" => "error", "message" => "resposta-sintetica-" . $codigo]);
        ');

        $s = stream_socket_server('tcp://127.0.0.1:0');
        $nome = (string)stream_socket_get_name($s, false);
        fclose($s);
        $this->url = 'http://' . $nome . '/';
        $log = $this->tmp . '/servidor.log';
        $this->servidor = proc_open([PHP_BINARY, '-S', $nome, $this->tmp . '/router.php'], [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
        [$host, $porta] = explode(':', $nome);
        for ($i = 0; $i < 100; $i++) {
            $c = @fsockopen($host, (int)$porta, $e, $m, 0.1);
            if ($c) { fclose($c); return; }
            usleep(50000);
        }
        self::fail('servidor falso não subiu');
    }

    /** @return list<array{caminho: string, auth: string, corpo: string}> */
    private function pedidos(): array
    {
        $arq = $this->tmp . '/pedidos.log';
        if (!is_file($arq)) return [];
        return array_map(static fn(string $l): array => json_decode($l, true), file($arq, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    }

    private function renovacoes(): int
    {
        return count(array_filter($this->pedidos(), static fn(array $p): bool => $p['caminho'] === '/_api/oauth/refresh'));
    }

    /**
     * @param list<string> $comando
     * @param array<string, string> $env
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function processo(array $comando, array $env = []): array
    {
        $amb = getenv();
        unset($amb['C2F_OAUTH_NOTICE_SHOWN']);
        $out = $this->tmp . '/stdout.txt';
        $err = $this->tmp . '/stderr.txt';
        $p = proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, $this->tmp, $env + $amb);
        fclose($pipes[0]);
        $code = proc_close($p);
        return ['code' => $code, 'stdout' => (string)file_get_contents($out), 'stderr' => (string)file_get_contents($err)];
    }

    private static function assertSemSegredo(string $texto, string $onde): void
    {
        foreach ([self::PAT_OK, self::PAT_RECUSADO, self::PAT_SEM_ESCOPO, self::JWT_OK, self::JWT_VENCIDO, self::JWT_NOVO, self::REFRESH, self::REFRESH_NOVO] as $segredo) {
            self::assertStringNotContainsString($segredo, $texto, $onde);
        }
        self::assertStringNotContainsString('sintetico', str_replace(['resposta-sintetica', 'projeto sintetico'], '', $texto), $onde . ': pedaço de token');
    }

    // ------------------------------------------------------------------ CLI (ProjectApiClient)

    /** Duas chamadas no mesmo processo: stdout é só o JSON; o aviso, se houver, sai no STDERR real. */
    private function cli(string $token): array
    {
        file_put_contents($this->tmp . '/cli.php', '<?php
            require ' . var_export(CONN2FLOW_ROOT . '/cli/src/Support/ProjectApiClient.php', true) . ';
            $api = new Conn2Flow\Cli\Support\ProjectApiClient(["accessUrl" => ' . var_export($this->url, true) . ', "id" => "p",
                "config" => ["api" => ["access_token" => getenv("TOKEN_TESTE"), "refresh_token" => "' . self::REFRESH . '"]]], __DIR__);
            $saida = [];
            for ($i = 0; $i < 2; $i++) {
                $r = $api->request("POST", "_api/system/update", ["action" => "status"], 20);
                $saida[] = ["http" => $r["http"], "erro" => $r["http"] === 200 ? "" : Conn2Flow\Cli\Support\ProjectApiClient::describeError($r)];
            }
            echo json_encode($saida, JSON_UNESCAPED_UNICODE);
        ');
        $r = $this->processo([PHP_BINARY, $this->tmp . '/cli.php'], ['TOKEN_TESTE' => $token]);
        self::assertSame(0, $r['code'], $r['stderr']);
        $r['json'] = json_decode($r['stdout'], true);
        self::assertIsArray($r['json'], 'stdout tem de continuar sendo só JSON');
        self::assertSemSegredo($r['stdout'] . $r['stderr'], 'CLI');
        self::assertSame(0, $this->renovacoes(), 'a CLI não renova');
        self::assertCount(2, $this->pedidos());
        return $r;
    }

    public function testFormatoDoPatSegueOPrefixoDoCore(): void
    {
        $core = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php');
        self::assertStringContainsString("define('USUARIO_API_TOKEN_PREFIXO', '" . ProjectApiClient::PAT_PREFIXO . "')", $core);
        self::assertTrue(ProjectApiClient::isPat(self::PAT_OK));
        self::assertFalse(ProjectApiClient::isPat(self::JWT_OK));
        self::assertFalse(ProjectApiClient::isPat(''));
        foreach (['en', 'pt-br'] as $idioma) {
            self::assertStringContainsString('C2F_PAT_PREFIX="' . ProjectApiClient::PAT_PREFIXO . '"', (string)file_get_contents(CONN2FLOW_ROOT . "/ai-workspace/$idioma/scripts/lib/api-token-kind.sh"));
        }
        self::assertFileExists(CONN2FLOW_ROOT . '/' . ProjectApiClient::GUIA_PAT);
    }

    public function testCliPatAceitoSemAviso(): void
    {
        $r = $this->cli(self::PAT_OK);
        self::assertSame([200, 200], array_column($r['json'], 'http'));
        self::assertSame('', $r['stderr']);
        self::assertSame('Bearer ' . self::PAT_OK, $this->pedidos()[0]['auth']);
    }

    public function testCliPatRecusadoExplicaATroca(): void
    {
        $r = $this->cli(self::PAT_RECUSADO);
        self::assertSame(401, $r['json'][0]['http']);
        self::assertStringContainsString('não é renovado', $r['json'][0]['erro']);
        self::assertStringContainsString('Chaves de API', $r['json'][0]['erro']);
        self::assertSame('', $r['stderr']);
    }

    public function testCli403ExplicaEscopoEPerfil(): void
    {
        $erro = $this->cli(self::PAT_SEM_ESCOPO)['json'][0]['erro'];
        foreach (['403', 'escopo', 'perfil', 'Publicação', 'resposta-sintetica-403'] as $trecho) {
            self::assertStringContainsString($trecho, $erro);
        }
    }

    public function testCliJwtAvisaUmaVezSemMudarOResultado(): void
    {
        $r = $this->cli(self::JWT_OK);
        self::assertSame([200, 200], array_column($r['json'], 'http'));
        self::assertSame(1, substr_count($r['stderr'], 'Aviso:'));
        self::assertStringContainsString(ProjectApiClient::GUIA_PAT, $r['stderr']);
    }

    public function testCliJwtRecusadoMandaCriarPat(): void
    {
        $erro = $this->cli(self::JWT_VENCIDO)['json'][0]['erro'];
        foreach (['401', 'PAT', 'Core anterior', ProjectApiClient::GUIA_PAT] as $trecho) {
            self::assertStringContainsString($trecho, $erro);
        }
    }

    public function testCli410NoTokenAntigoMandaCriarPat(): void
    {
        $erro = ProjectApiClient::describeError(['http' => 410, 'json' => null, 'corpo' => '', 'erro' => '', 'pat' => false]);
        self::assertStringContainsString('crie um token pessoal (PAT)', $erro);
    }

    // ------------------------------------------------------------------ scripts

    private static function bash(): ?string
    {
        foreach ([getenv('CONN2FLOW_TEST_BASH') ?: null, DIRECTORY_SEPARATOR === '\\' ? 'C:/Program Files/Git/bin/bash.exe' : '/bin/bash'] as $b) {
            if ($b !== null && is_file($b)) return $b;
        }
        return null;
    }

    private function prepararScripts(string $token): void
    {
        $bash = self::bash();
        if ($bash === null || $this->processo([$bash, '-c', 'command -v jq && command -v curl && command -v 7z'])['code'] !== 0) {
            self::markTestSkipped('precisa de bash, jq, curl e 7z');
        }
        foreach (['en/scripts/lib/api-tls.sh', 'en/scripts/lib/api-token-kind.sh', 'en/scripts/api/renew-token.sh',
            'en/scripts/projects/deploy-project-v2.sh', 'en/scripts/projects/recover-project.sh', 'en/scripts/projects/update-system.sh',
            'pt-br/scripts/lib/api-token-kind.sh', 'pt-br/scripts/api/renovar-token.sh', 'pt-br/scripts/projects/deploy-projeto.sh'] as $rel) {
            $destino = $this->tmp . '/ai-workspace/' . $rel;
            if (!is_dir(dirname($destino))) mkdir(dirname($destino), 0777, true);
            file_put_contents($destino, str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_ROOT . '/ai-workspace/' . $rel)));
            chmod($destino, 0755);
        }
        foreach (['curl', 'jq'] as $programa) {
            file_put_contents($this->tmp . "/bin/$programa", "#!/bin/bash\nprintf '%s\\n' \"\$@\" >> \"\$C2F_ARGV_LOG\"\nexec \"\$C2F_REAL_" . strtoupper($programa) . "\" \"\$@\"\n");
            chmod($this->tmp . "/bin/$programa", 0755);
        }
        // O recover só exige que o descompilador exista; o compilador é opcional.
        mkdir($this->tmp . '/gestor/controladores/agents/arquitetura', 0777, true);
        file_put_contents($this->tmp . '/gestor/controladores/agents/arquitetura/recuperacao-dados-recursos.php', '<?php echo "ok\n";');
        mkdir($this->tmp . '/dev-environment/data', 0777, true);
        file_put_contents($this->ambiente(), json_encode(['devEnvironment' => ['projectTarget' => 'p'], 'devProjects' => ['p' => [
            'url' => $this->url, 'path' => $this->tmp . '/projeto', 'api' => ['access_token' => $token, 'refresh_token' => self::REFRESH],
        ]]]));
    }

    private function ambiente(): string
    {
        return $this->tmp . '/dev-environment/data/environment.json';
    }

    /** @return array{code: int, stdout: string, stderr: string} */
    private function script(string $rel, array $args = []): array
    {
        $comando = 'export C2F_REAL_CURL="$(command -v curl)" C2F_REAL_JQ="$(command -v jq)"; export PATH="$(cd bin && pwd):$PATH"; export HOME="$PWD"; export C2F_ARGV_LOG="$PWD/argv.log"; s="$1"; shift; bash "$s" "$@"';
        $r = $this->processo([(string)self::bash(), '-c', $comando, '_', 'ai-workspace/' . $rel, ...$args]);
        $argv = (string)@file_get_contents($this->tmp . '/argv.log');
        self::assertNotSame('', $argv, 'os interpostos precisam ter sido usados');
        self::assertSemSegredo($argv, $rel . ': token em argumento de processo');
        self::assertSemSegredo($r['stderr'], $rel . ': stderr');
        return $r;
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function clientes(): array
    {
        return [
            'deploy en' => ['en/scripts/projects/deploy-project-v2.sh', ['--project', 'p']],
            'recover en' => ['en/scripts/projects/recover-project.sh', ['--project', 'p']],
            'update-system en' => ['en/scripts/projects/update-system.sh', ['--project', 'p', '--mode', 'only-db']],
            'deploy pt-br' => ['pt-br/scripts/projects/deploy-projeto.sh', ['--project', 'p']],
        ];
    }

    private static function avisos(string $saida): int
    {
        return preg_match_all('/(Notice: this project|Aviso: este projeto)/', $saida);
    }

    private function tokenGravado(): string
    {
        return json_decode((string)file_get_contents($this->ambiente()), true)['devProjects']['p']['api']['access_token'];
    }

    /** @param list<string> $args */
    #[DataProvider('clientes')]
    public function testScriptPatAceito(string $rel, array $args): void
    {
        $this->prepararScripts(self::PAT_OK);
        $r = $this->script($rel, $args);
        self::assertSame(0, $r['code'], $r['stdout'] . $r['stderr']);
        self::assertSame(0, self::avisos($r['stdout'] . $r['stderr']));
        self::assertSemSegredo($r['stdout'], $rel);
        self::assertSame(0, $this->renovacoes());
        self::assertSame('Bearer ' . self::PAT_OK, $this->pedidos()[0]['auth'], 'o cabeçalho chega inteiro pelo stdin');
    }

    /** @param list<string> $args */
    #[DataProvider('clientes')]
    public function testScriptPatRecusadoNaoRenova(string $rel, array $args): void
    {
        $this->prepararScripts(self::PAT_RECUSADO);
        $r = $this->script($rel, $args);
        self::assertSame(1, $r['code']);
        self::assertStringContainsString('PAT) ', $r['stderr']);
        self::assertStringContainsString('replace-oauth-with-pat.md', $r['stderr']);
        self::assertSemSegredo($r['stdout'], $rel);
        self::assertSame(0, $this->renovacoes(), 'PAT recusado não chama a renovação');
        self::assertCount(1, $this->pedidos());
        self::assertSame(self::PAT_RECUSADO, $this->tokenGravado(), 'o environment.json não muda');
    }

    /** @param list<string> $args */
    #[DataProvider('clientes')]
    public function testScript403ExplicaUmaVez(string $rel, array $args): void
    {
        $this->prepararScripts(self::PAT_SEM_ESCOPO);
        $r = $this->script($rel, $args);
        self::assertSame(1, $r['code']);
        self::assertSame(1, preg_match_all('/(Access denied|Acesso negado) \(403\)/', $r['stderr']), $r['stderr']);
        self::assertSemSegredo($r['stdout'], $rel);
        self::assertSame(0, $this->renovacoes());
    }

    /** @param list<string> $args */
    #[DataProvider('clientes')]
    public function testScriptJwtRenovaEAvisaUmaVez(string $rel, array $args): void
    {
        $this->prepararScripts(self::JWT_VENCIDO);
        $r = $this->script($rel, $args);
        self::assertSame(0, $r['code'], $r['stdout'] . $r['stderr']);
        self::assertSame(1, self::avisos($r['stderr']), $r['stderr']);
        self::assertSame(0, self::avisos($r['stdout']), 'o aviso nunca vai para stdout');
        self::assertSemSegredo($r['stdout'], $rel);
        self::assertSame(1, $this->renovacoes());
        self::assertSame(self::JWT_NOVO, $this->tokenGravado());
        $pedidos = $this->pedidos();
        self::assertSame('{"refresh_token": "' . self::REFRESH . '"}', $pedidos[1]['corpo'], 'o corpo chega inteiro pelo stdin');
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: int}> */
    public static function clientesCortados(): array
    {
        $casos = [];
        foreach (self::clientes() as $nome => [$rel, $args]) {
            foreach ([401, 410] as $codigo) $casos["$nome, renovação $codigo"] = [$rel, $args, $codigo];
        }
        return $casos;
    }

    /**
     * Instalação com o corte: a renovação é recusada uma vez, a saída manda criar um PAT e não há laço.
     *
     * @param list<string> $args
     */
    #[DataProvider('clientesCortados')]
    public function testScriptRenovacaoCortadaMandaCriarPatSemLaco(string $rel, array $args, int $codigo): void
    {
        $this->prepararScripts(self::JWT_VENCIDO);
        file_put_contents($this->tmp . '/corte', (string)$codigo);
        $r = $this->script($rel, $args);
        self::assertSame(1, $r['code']);
        self::assertSame(1, preg_match_all('/(was refused and will not be retried|recusado e não haverá nova tentativa)/', $r['stderr']), $r['stderr']);
        self::assertSemSegredo($r['stdout'], $rel);
        self::assertSame(1, $this->renovacoes());
        self::assertCount(2, $this->pedidos(), 'uma chamada e uma renovação, sem nova tentativa');
        self::assertSame(self::JWT_VENCIDO, $this->tokenGravado());
    }

    /** @return array<string, array{0: string}> */
    public static function renovadores(): array
    {
        return ['en' => ['en/scripts/api/renew-token.sh'], 'pt-br' => ['pt-br/scripts/api/renovar-token.sh']];
    }

    #[DataProvider('renovadores')]
    public function testRenovadorMantemContratoDeSaida(string $rel): void
    {
        $this->prepararScripts(self::JWT_VENCIDO);
        $r = $this->script($rel, ['--project=p', '--env-file=' . $this->ambiente()]);
        self::assertSame(0, $r['code'], $r['stderr']);
        self::assertSame(self::JWT_NOVO, trim($r['stdout']), 'stdout continua sendo só o token novo');
        self::assertSame(1, self::avisos($r['stderr']));
        self::assertSame(self::JWT_NOVO, $this->tokenGravado());
    }

    #[DataProvider('renovadores')]
    public function testRenovadorRecusaPatSemChamarAApi(string $rel): void
    {
        $this->prepararScripts(self::PAT_OK);
        $r = $this->script($rel, ['--project=p', '--env-file=' . $this->ambiente(), '--quiet']);
        self::assertSame(1, $r['code']);
        self::assertSame('', $r['stdout']);
        self::assertStringContainsString('PAT) ', $r['stderr']);
        self::assertSame([], $this->pedidos());
        self::assertSame(self::PAT_OK, $this->tokenGravado());
    }
}

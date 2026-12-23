<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-424: várias abas da mesma sessão, por HTTP, no Gestor real sobre SQLite temporário e conta fictícia.
 * A corrida da criação do token exige trava do MySQL e servidor paralelo: está em CsrfTokenAbasReq424Test e no BATCH-434.
 */
final class Req424AbasTest extends TestCase
{
    private const EMAIL = 'exemplo@exemplo.test';
    private const SENHA = 'Senha-Ficticia-424';
    private static string $dir = '';
    private static string $host = '';
    private static int $porta = 0;
    /** @var resource|null */
    private static $servidor = null;
    /** Cookies do login, reaproveitados por todos os testes. */
    private static array $login = [];

    public static function setUpBeforeClass(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true) || !extension_loaded('curl')) self::markTestSkipped('pdo_sqlite and curl required');
        $sufixo = bin2hex(random_bytes(6));
        self::$dir = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req424-' . $sufixo;
        self::$host = "req424-$sufixo.invalid";
        try {
            mkdir(self::$dir, 0700);
            mkdir(self::auth() . '/chaves/gestor', 0700, true);
            self::php('cli/c2f.php', 'demo:build-sqlite', '--output=' . self::$dir . '/seed.sqlite');
            file_put_contents(self::auth() . '/.env', "DB_CONNECTION=sqlite\nDB_DATABASE=\"" . self::$dir . "/seed.sqlite\"\nLANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\n"
                . "DEVELOPMENT_ENV=true\nOPENSSL_PASSWORD=req424-test-only\nUSUARIO_HASH_PASSWORD=req424-test-only\n");
            self::php('-r', 'require "gestor/bibliotecas/usuario.php"; $c = usuario_openssl_gerar_chaves(["tipo" => "RSA", "senha" => "req424-test-only"]);'
                . 'foreach ($c as $n => $v) if (!$v || !file_put_contents($argv[1] . "/$n.key", $v)) exit(1);', '--', self::auth() . '/chaves/gestor');
            $pdo = self::pdo();
            $pdo->prepare("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id, usuario, nome, email, senha, status, versao)
                SELECT 901, id_usuarios_perfis, 'ficticia-901', ?, 'Conta Fictícia', ?, ?, 'A', 1 FROM usuarios WHERE id_usuarios=1")
                ->execute([self::EMAIL, self::EMAIL, password_hash(self::SENHA, PASSWORD_ARGON2I)]);
            $pdo = null;

            $reserva = stream_socket_server('tcp://127.0.0.1:0');
            self::$porta = (int)substr((string)strrchr((string)stream_socket_get_name($reserva, false), ':'), 1);
            fclose($reserva);
            $log = ['file', self::$dir . '/servidor.log', 'a'];
            self::$servidor = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-S', '127.0.0.1:' . self::$porta, CONN2FLOW_ROOT . '/tests/Fixtures/req424/servidor.php'],
                [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $canos, CONN2FLOW_ROOT);
            for ($i = 0; $i < 50 && !($c = @fsockopen('127.0.0.1', self::$porta, $e, $m, 0.2)); $i++) usleep(100000);
            if (empty($c)) throw new RuntimeException('Servidor não subiu: ' . file_get_contents(self::$dir . '/servidor.log'));
            fclose($c);
            self::entrar();
        } catch (Throwable $erro) {
            self::tearDownAfterClass();
            throw $erro;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$servidor) {
            proc_terminate(self::$servidor);
            proc_close(self::$servidor);
            self::$servidor = null;
        }
        if (self::$host === '') return;
        foreach ([self::auth(), self::$dir] as $pasta) {
            if (!is_dir($pasta)) continue;
            $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($itens as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            rmdir($pasta);
        }
    }

    private static function auth(): string { return CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . self::$host; }

    private static function pdo(): PDO { return new PDO('sqlite:' . self::$dir . '/seed.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }

    private static function php(string ...$args): void
    {
        $erro = tmpfile();
        $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $erro], $canos, CONN2FLOW_ROOT);
        fclose($canos[0]);
        $saida = (string)stream_get_contents($canos[1]);
        if (proc_close($p) !== 0) {
            rewind($erro);
            throw new RuntimeException(stream_get_contents($erro) . substr($saida, -2000));
        }
    }

    /** @return array{codigo: int, cabecalhos: string, corpo: string} $cookies é o pote do navegador, atualizado pela resposta. */
    private static function pedir(array &$cookies, string $rota, ?array $post = null, array $cabecalhos = []): array
    {
        $n = curl_init('http://' . self::$host . ':' . self::$porta . '/' . $rota);
        $pote = implode('; ', array_map(static fn($k, $v) => "$k=$v", array_keys($cookies), $cookies));
        curl_setopt_array($n, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '', CURLOPT_COOKIE => $pote,
            CURLOPT_USERAGENT => 'Mozilla/5.0 REQ-424', CURLOPT_HTTPHEADER => $cabecalhos, CURLOPT_RESOLVE => [self::$host . ':' . self::$porta . ':127.0.0.1']]);
        if ($post !== null) curl_setopt_array($n, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
        $bruto = curl_exec($n);
        if (!is_string($bruto)) throw new RuntimeException(curl_error($n));
        $tamanho = curl_getinfo($n, CURLINFO_HEADER_SIZE);
        $topo = substr($bruto, 0, $tamanho);
        preg_match_all('/^Set-Cookie: ([^=]+)=([^;\r\n]*)/mi', $topo, $m, PREG_SET_ORDER);
        foreach ($m as [, $nome, $valor]) if ($valor === '') unset($cookies[$nome]); else $cookies[$nome] = $valor;
        return ['codigo' => curl_getinfo($n, CURLINFO_RESPONSE_CODE), 'cabecalhos' => $topo, 'corpo' => substr($bruto, $tamanho)];
    }

    private static function entrar(): void
    {
        $r = self::pedir(self::$login, 'signin/');
        while ($r['codigo'] === 302 && preg_match('~^Location: /(.*?)\r?$~mi', $r['cabecalhos'], $m)) $r = self::pedir(self::$login, $m[1]);
        $dom = new DOMDocument();
        @$dom->loadHTML($r['corpo']);
        $campos = [];
        foreach ((new DOMXPath($dom))->query('//form[@id="_gestor-form-logar"]//input[@name][not(@type="checkbox")]') as $c) $campos[$c->getAttribute('name')] = $c->getAttribute('value');
        self::pedir(self::$login, 'signin/', ['usuario' => self::EMAIL, 'senha' => self::SENHA] + $campos);
        if (!preg_grep('/^_C2FCID/', array_keys(self::$login))) throw new RuntimeException('Login não entrou');
    }

    private static function cookie(string $prefixo): string
    {
        return $prefixo . substr((string)current(preg_grep('/^_C2FCID/', array_keys(self::$login))), strlen('_C2FCID'));
    }

    /** Abre uma página e devolve o token que ela recebeu. */
    private static function abrir(array &$cookies, string $rota): string
    {
        $r = self::pedir($cookies, $rota);
        self::assertSame(200, $r['codigo'], $rota);
        self::assertSame(1, preg_match('/<meta name="csrf-token" content="([0-9a-f]{64})">/', $r['corpo'], $m), $rota);
        return $m[1];
    }

    private static function ajax(array &$cookies, string $rota, array $campos, string $token, ?string $idioma = null): array
    {
        $r = self::pedir($cookies, $rota, ['ajax' => 'sim'] + $campos, array_merge(["X-CSRF-Token: $token"], $idioma === null ? [] : ["X-Gestor-Language: $idioma"]));
        return $r + ['json' => json_decode($r['corpo'], true)];
    }

    /** Mensagem de erro do widget inexistente: texto curto que só depende do idioma da requisição. */
    private static function mensagem(array &$cookies, string $prefixo, string $token, ?string $idioma): string
    {
        return (string)self::ajax($cookies, $prefixo . 'dashboard/', ['opcao' => 'inicio', 'ajaxOpcao' => 'widget-render', 'widget_id' => 'x', 'registro_id' => 'y'], $token, $idioma)['json']['message'];
    }

    public function testListagemDeCadaAbaFicaNoProprioIdioma(): void
    {
        $c = self::$login;
        $listar = ['opcao' => 'listar', 'ajaxOpcao' => 'listar', 'draw' => 1, 'start' => 0, 'length' => 100];
        $token = self::abrir($c, 'admin-categorias/');
        $pt = self::ajax($c, 'admin-categorias/', $listar, $token)['json']['data'];
        self::abrir($c, 'en/admin-categorias/');
        $en = self::ajax($c, 'en/admin-categorias/', $listar, $token)['json']['data'];
        self::assertNotEmpty($pt);
        self::assertNotSame($pt, $en, 'a lista discrimina os idiomas');
        self::assertSame($pt, self::ajax($c, 'admin-categorias/', $listar, $token)['json']['data'], 'a aba en não muda a aba pt-br');
    }

    public function testAjaxSegueOIdiomaDaAbaSemAnularATrocaDeliberada(): void
    {
        $c = self::$login;
        $token = self::abrir($c, 'dashboard/');
        $pt = self::mensagem($c, '', $token, null);
        $en = self::mensagem($c, 'en/', $token, null);
        self::assertNotSame($pt, $en);

        // Outra aba troca o idioma: o cookie passa a en.
        $nome = self::cookie('_C2FCL');
        $c[$nome] = 'en';
        self::assertSame($en, self::mensagem($c, '', $token, null), 'sem o cabeçalho, vale o cookie, como antes');
        self::assertSame($pt, self::mensagem($c, '', $token, 'pt-br'), 'a aba pt-br continua em pt-br');
        self::assertSame('en', $c[$nome], 'o cookie não é regravado');

        foreach (['xx', 'PT-BR', "pt-br' OR 1", ''] as $invalido) self::assertSame($en, self::mensagem($c, '', $token, $invalido), $invalido);
        self::assertSame($en, self::mensagem($c, 'en/', $token, 'pt-br'), 'o prefixo da URL vence');

        $pagina = self::pedir($c, 'dashboard/', null, ['X-Gestor-Language: pt-br'])['corpo'];
        self::assertStringContainsString('"language":"en"', $pagina, 'fora de AJAX o cabeçalho não vale: recarregar segue a escolha');
    }

    public function testTokenVelhoAlheioOuVazioERecusadoAntesDeQualquerEfeito(): void
    {
        $sessao = self::cookie('_C2FSID');
        $outra = [$sessao => bin2hex(random_bytes(32))] + self::$login;
        $alheio = self::abrir($outra, 'dashboard/');
        $c = [$sessao => bin2hex(random_bytes(32))] + self::$login;
        $velho = self::abrir($c, 'dashboard/');
        self::pdo()->exec("DELETE FROM sessoes_variaveis WHERE variavel='csrf_token' AND id_sessoes IN (SELECT id_sessoes FROM sessoes WHERE id='{$c[$sessao]}')");
        $atual = self::abrir($c, 'dashboard/');
        self::assertCount(3, array_unique([$alheio, $velho, $atual]));

        $gravar = ['opcao' => 'inicio', 'ajaxOpcao' => 'salvar-preferencias', 'chave' => 'dashboard_densidade', 'valor' => 'compacta'];
        $gravadas = static fn(): int => (int)self::pdo()->query("SELECT COUNT(*) FROM usuarios_preferencias WHERE id_usuarios=901 AND chave='dashboard_densidade'")->fetchColumn();
        foreach (['velho' => $velho, 'alheio' => $alheio, 'vazio' => ''] as $caso => $token) {
            $r = self::ajax($c, 'dashboard/', $gravar, $token);
            self::assertSame(403, $r['codigo'], $caso);
            self::assertSame('CSRF_INVALID_OR_EXPIRED', $r['json']['code'], $caso);
            self::assertSame(0, $gravadas(), $caso . ': nada foi executado');
        }
        self::assertSame(200, self::ajax($c, 'dashboard/', $gravar, $atual)['codigo']);
        self::assertSame(1, $gravadas(), 'o mesmo pedido, com o token atual, executa uma vez');
    }

    /** A recusa por CSRF vem antes do roteador e do canal distribuído: repetir no cliente não executa a ação duas vezes. */
    public function testRecusaPrecedeORoteador(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $inicio = substr($fonte, (int)strpos($fonte, 'function gestor_start(){'));
        $posicoes = array_map(static fn(string $t): int => (int)strpos($inicio, $t), ['seguranca_csrf_requisicao_validar()', 'modulo_distribuido_proxy_rota()', 'gestor_roteador()']);
        self::assertNotContains(0, $posicoes);
        $ordem = $posicoes;
        sort($ordem);
        self::assertSame($ordem, $posicoes);
    }
}

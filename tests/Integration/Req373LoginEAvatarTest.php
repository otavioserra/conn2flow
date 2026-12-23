<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-373 R3: login convencional e avatar com a troca de aparência, por HTTP, no Gestor real sobre SQLite temporário.
 * As contas são fictícias e entram pelo formulário de /signin/; nenhum cookie é montado pelo teste.
 *
 * Limite: usuario_preferencia_salvar() grava com ON DUPLICATE KEY, que o SQLite recusa. Os endpoints são chamados de verdade
 * até o SQL e a resposta tem de bater com o banco; o valor das etapas seguintes é posto por preferir(), direto no banco.
 */
final class Req373LoginEAvatarTest extends TestCase
{
    private const SENHA = 'Senha-Ficticia-373';
    private const CONTAS = [901 => 'exemplo@exemplo.test', 902 => 'outra@exemplo.test'];
    private static string $dir = '';
    private static string $host = '';
    private static int $porta = 0;
    private static bool $gd = false;
    /** @var resource|null */
    private static $servidor = null;

    public static function setUpBeforeClass(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true) || !extension_loaded('curl')) self::markTestSkipped('pdo_sqlite and curl required');
        $sufixo = bin2hex(random_bytes(6));
        self::$dir = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req373-login-' . $sufixo;
        self::$host = "req373-$sufixo.invalid";
        try {
            mkdir(self::$dir . '/contents/galeria', 0700, true);
            mkdir(self::$dir . '/tmp');
            mkdir(self::auth() . '/chaves/gestor', 0700, true);
            self::php('cli/c2f.php', 'demo:build-sqlite', '--output=' . self::$dir . '/seed.sqlite');
            // DEVELOPMENT_ENV: cookie sem Secure, porque o servidor embutido só fala HTTP. DEMO_MODE fica de fora.
            file_put_contents(self::auth() . '/.env', 'DB_CONNECTION=sqlite' . "\nDB_DATABASE=\"" . self::$dir . "/seed.sqlite\"\nLANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\n"
                . "DEVELOPMENT_ENV=true\nADMIN_APPEARANCE_ENABLED=true\nOPENSSL_PASSWORD=req373-test-only\nUSUARIO_HASH_PASSWORD=req373-test-only\n");
            self::php('-r', 'require "gestor/bibliotecas/usuario.php"; $c = usuario_openssl_gerar_chaves(["tipo" => "RSA", "senha" => "req373-test-only"]);'
                . 'foreach ($c as $n => $v) if (!$v || !file_put_contents($argv[1] . "/$n.key", $v)) exit(1);', '--', self::auth() . '/chaves/gestor');

            $pdo = self::pdo();
            $inserir = $pdo->prepare("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id, usuario, nome, email, senha, status, versao)
                SELECT ?, id_usuarios_perfis, ?, ?, 'Conta Fictícia', ?, ?, 'A', 1 FROM usuarios WHERE id_usuarios=1");
            foreach (self::CONTAS as $id => $email) $inserir->execute([$id, "ficticia-$id", $email, $email, password_hash(self::SENHA, PASSWORD_ARGON2I)]);
            $pdo = $inserir = null;

            self::$gd = extension_loaded('gd');
            $extra = [];
            if (!self::$gd && str_contains(self::php('-d', 'extension=gd', '-r', 'echo function_exists("imagewebp") ? "@@gd" : "";'), '@@gd')) {
                self::$gd = true;
                $extra = ['-d', 'extension=gd'];
            }
            $reserva = stream_socket_server('tcp://127.0.0.1:0');
            self::$porta = (int)substr((string)strrchr((string)stream_socket_get_name($reserva, false), ':'), 1);
            fclose($reserva);
            $log = ['file', self::$dir . '/servidor.log', 'a'];
            self::$servidor = proc_open([PHP_BINARY, ...$extra, '-d', 'display_errors=stderr', '-d', 'upload_tmp_dir=' . self::$dir . '/tmp', '-d', 'sys_temp_dir=' . self::$dir . '/tmp',
                '-S', '127.0.0.1:' . self::$porta, CONN2FLOW_ROOT . '/tests/Fixtures/req373/servidor-login.php'],
                [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $canos, CONN2FLOW_ROOT, ['REQ373_CONTENTS' => self::$dir . '/contents/'] + getenv());
            for ($i = 0; $i < 50 && !($c = @fsockopen('127.0.0.1', self::$porta, $e, $m, 0.2)); $i++) usleep(100000);
            if (empty($c)) throw new RuntimeException('Servidor não subiu: ' . file_get_contents(self::$dir . '/servidor.log'));
            fclose($c);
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

    protected function setUp(): void
    {
        self::pdo()->exec('DELETE FROM usuarios_preferencias; DELETE FROM usuarios_tokens');
    }

    private static function auth(): string { return CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . self::$host; }

    private static function pdo(): PDO { return new PDO('sqlite:' . self::$dir . '/seed.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }

    private static function php(string ...$args): string
    {
        $erro = tmpfile();
        $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $erro], $canos, CONN2FLOW_ROOT);
        fclose($canos[0]);
        $saida = (string)stream_get_contents($canos[1]);
        if (proc_close($p) !== 0) {
            rewind($erro);
            throw new RuntimeException(stream_get_contents($erro) . substr($saida, -2000));
        }
        return $saida;
    }

    /** Um navegador: o curl guarda os cookies emitidos e aplica domínio, caminho e validade. */
    private static function navegador(): CurlHandle
    {
        $n = curl_init();
        curl_setopt_array($n, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 REQ-373', CURLOPT_RESOLVE => [self::$host . ':' . self::$porta . ':127.0.0.1']]);
        return $n;
    }

    /** @return array{codigo: int, destino: string, corpo: string} */
    private static function pedir(CurlHandle $n, string $rota, array|string|null $post = null, array $cabecalhos = []): array
    {
        curl_setopt_array($n, [CURLOPT_URL => 'http://' . self::$host . ':' . self::$porta . '/' . $rota, CURLOPT_HTTPHEADER => $cabecalhos]);
        $post === null ? curl_setopt($n, CURLOPT_HTTPGET, true) : curl_setopt_array($n, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]);
        $bruto = curl_exec($n);
        self::assertIsString($bruto, curl_error($n));
        $tamanho = curl_getinfo($n, CURLINFO_HEADER_SIZE);
        preg_match('/^Location: (.*?)\r?$/mi', substr($bruto, 0, $tamanho), $m);
        return ['codigo' => curl_getinfo($n, CURLINFO_RESPONSE_CODE), 'destino' => $m[1] ?? '', 'corpo' => substr($bruto, $tamanho)];
    }

    private static function pagina(CurlHandle $n, string $rota): string
    {
        $r = self::pedir($n, $rota);
        self::assertSame(200, $r['codigo'], $rota . ' ' . $r['destino'] . substr($r['corpo'], 0, 500));
        return $r['corpo'];
    }

    /** Abre /signin/ como o navegador (com a prova de cookie) e devolve o HTML do formulário. */
    private static function telaDeLogin(CurlHandle $n): string
    {
        for ($r = self::pedir($n, 'signin/'), $i = 0; $r['codigo'] === 302 && $i < 4; $i++) $r = self::pedir($n, ltrim($r['destino'], '/'));
        self::assertSame(200, $r['codigo'], $r['destino']);
        self::assertStringContainsString('name="_gestor-form-logar"', $r['corpo']);
        self::assertStringNotContainsString('data-c2f-appearance', $r['corpo']);
        return $r['corpo'];
    }

    private static function entrar(CurlHandle $n, int $conta, string $senha = self::SENHA): array
    {
        $campos = [];
        $dom = new DOMDocument();
        @$dom->loadHTML(self::telaDeLogin($n));
        foreach ((new DOMXPath($dom))->query('//form[@id="_gestor-form-logar"]//input[@name]') as $campo) {
            if ($campo->getAttribute('type') !== 'checkbox') $campos[$campo->getAttribute('name')] = $campo->getAttribute('value');
        }
        self::assertArrayHasKey('_gestor-logar', $campos);
        return self::pedir($n, 'signin/', http_build_query(['usuario' => self::CONTAS[$conta], 'senha' => $senha] + $campos));
    }

    private static function sair(CurlHandle $n): void
    {
        self::assertSame('/signin/', self::pedir($n, 'signout/')['destino']);
        self::assertNotSame(200, self::pedir($n, 'dashboard/')['codigo'], 'a sessão acabou');
    }

    /** POST do painel com o CSRF que a própria página entregou. */
    private static function enviar(CurlHandle $n, string $rota, array $campos, bool $multipart = false): array
    {
        self::assertSame(1, preg_match('/<meta name="csrf-token" content="([0-9a-f]{64})">/', self::pagina($n, $rota), $m));
        $campos = ['ajax' => 'sim'] + $campos;
        $r = self::pedir($n, $rota, $multipart ? $campos : http_build_query($campos), ['X-CSRF-Token: ' . $m[1]]);
        return ['codigo' => $r['codigo']] + json_decode($r['corpo'], true, 512, JSON_THROW_ON_ERROR);
    }

    private static function foto(CurlHandle $n, array $campos, string $origem): void
    {
        $r = self::enviar($n, 'perfil-usuario/', $campos, isset($campos['avatar']));
        self::assertSame([200, $origem], [$r['codigo'], $r['avatar']['origem'] ?? $r['message']]);
    }

    private static function preferir(int $conta, string $chave, string $valor): void
    {
        self::pdo()->prepare('INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (?, ?, ?) ON CONFLICT (id_usuarios, chave) DO UPDATE SET valor=excluded.valor')
            ->execute([$conta, $chave, $valor]);
    }

    private static function atributo(string $html): ?string
    {
        return preg_match('/<html[^>]*\sdata-c2f-appearance="([^"]*)"/', $html, $m) === 1 ? $m[1] : null;
    }

    private static function guardada(int $conta): array
    {
        return self::pdo()->query("SELECT valor FROM usuarios_preferencias WHERE chave='admin_appearance' AND id_usuarios=$conta")->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function avatarNoBanco(int $conta): ?string
    {
        return self::pdo()->query("SELECT avatar FROM usuarios WHERE id_usuarios=$conta")->fetchColumn();
    }

    /** Marcação dos avatares: dois na topbar (painel e perfil) e o bloco da foto no perfil. */
    private static function avatares(CurlHandle $n, string $tema): array
    {
        $saida = [];
        foreach (['dashboard/' => 2, 'perfil-usuario/' => 3] as $rota => $total) {
            $html = self::pagina($n, $rota);
            self::assertSame($tema, self::atributo($html), $rota);
            preg_match_all('~<span[^>]*\sdata-c2f-avatar\b.*?</span>~s', $html, $m);
            self::assertCount($total, $m[0], $rota);
            $saida[$rota] = $m[0];
        }
        self::assertSame(1, preg_match('~<div[^>]*\sdata-perfil-avatar\s.*?data-perfil-avatar-mensagem~s', $html, $m));
        $saida['bloco'] = $m[0];
        return $saida;
    }

    public function testLoginPorSenhaGuardaAAparenciaDaConta(): void
    {
        $a = self::navegador();
        $b = self::navegador();
        self::assertSame(0, (int)self::pdo()->query('SELECT COUNT(*) FROM usuarios_tokens')->fetchColumn());

        // Senha errada não entra; a certa entra pelo mesmo formulário.
        self::assertSame('/signin/', self::entrar($a, 901, 'senha-errada')['destino']);
        self::assertSame(0, (int)self::pdo()->query('SELECT COUNT(*) FROM usuarios_tokens')->fetchColumn());
        self::assertSame('/dashboard/', self::entrar($a, 901)['destino']);
        self::assertSame('/dashboard/', self::entrar($b, 902)['destino']);
        self::assertSame([[901, 'password'], [902, 'password']],
            self::pdo()->query('SELECT id_usuarios, metodo_login FROM usuarios_tokens ORDER BY id_usuarios')->fetchAll(PDO::FETCH_NUM));

        foreach ([[$a, 901], [$b, 902]] as [$n, $conta]) {
            $painel = self::pagina($n, 'dashboard/');
            self::assertStringContainsString(self::CONTAS[$conta], $painel);
            self::assertSame('original', self::atributo($painel));
            self::assertSame([], self::guardada($conta));
        }

        // Endpoints da topbar e do perfil: sem CSRF, 403; tema desconhecido, 400; válido, só 200 quer dizer gravado.
        $pedidos = [
            ['dashboard/', ['ajaxOpcao' => 'admin-topbar-aparencia'], 'aparencia'],
            ['perfil-usuario/', ['ajaxOpcao' => 'preferencia-salvar', 'chave' => 'admin_appearance'], 'valor'],
        ];
        foreach ($pedidos as [$rota, $campos, $campo]) {
            $antes = self::guardada(901);
            self::assertSame(403, self::pedir($a, $rota, http_build_query(['ajax' => 'sim', $campo => 'classic'] + $campos))['codigo']);
            self::assertSame(400, self::enviar($a, $rota, [$campo => 'nao-existe'] + $campos)['codigo']);
            self::assertSame($antes, self::guardada(901));
            $codigo = self::enviar($a, $rota, [$campo => 'classic'] + $campos)['codigo'];
            // 500 só no SQLite desta fixture, que recusa ON DUPLICATE KEY; em MySQL só 200 (Req399PreferenciaBancoRealTest).
            self::assertContains($codigo, [200, 500]);
            self::assertSame($codigo === 200 ? ['classic'] : $antes, self::guardada(901));
            self::assertSame([], self::guardada(902));
        }

        self::preferir(901, 'admin_appearance', 'classic');
        self::assertSame('classic', self::atributo(self::pagina($a, 'dashboard/')));
        self::assertSame('original', self::atributo(self::pagina($b, 'dashboard/')));

        // Sai (a tela de login confere a ausência do atributo) e volta com a mesma aparência, também em outro navegador.
        self::sair($a);
        $c = self::navegador();
        foreach ([$a, $c] as $n) {
            self::assertSame('/dashboard/', self::entrar($n, 901)['destino']);
            foreach (['dashboard/', 'perfil-usuario/'] as $rota) self::assertSame('classic', self::atributo(self::pagina($n, $rota)));
        }
        self::assertSame('original', self::atributo(self::pagina($b, 'dashboard/')));
        self::assertSame([['classic'], []], [self::guardada(901), self::guardada(902)]);

        // No mesmo navegador, a aparência é de quem entrou.
        self::sair($c);
        self::assertSame('/dashboard/', self::entrar($c, 902)['destino']);
        self::assertSame('original', self::atributo(self::pagina($c, 'dashboard/')));
    }

    /** REQ-399 e REQ-400: Claro e Escuro entre os outros temas, em duas contas; tema retirado de uso cai no padrão sem gravar. */
    public function testClaroEEscuroEmDuasContasEFallbackSemEscrita(): void
    {
        $pdo = self::pdo();
        foreach (['light' => 'Light', 'dark' => 'Dark'] as $id => $nome) {
            $pdo->exec("DELETE FROM themes WHERE owner='core' AND id='$id'");
            $pdo->prepare("INSERT INTO themes (owner, id, name, contexts, css, status) VALUES ('core', ?, ?, 'admin', ?, 'A')")
                ->execute([$id, $nome, file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css")]);
        }
        [$a, $b] = [self::navegador(), self::navegador()];
        self::assertSame('/dashboard/', self::entrar($a, 901)['destino']);
        self::assertSame('/dashboard/', self::entrar($b, 902)['destino']);

        // O endpoint aceita os dois e recusa o que não está no catálogo.
        foreach ([['dashboard/', ['ajaxOpcao' => 'admin-topbar-aparencia'], 'aparencia'], ['perfil-usuario/', ['ajaxOpcao' => 'preferencia-salvar', 'chave' => 'admin_appearance'], 'valor']] as [$rota, $campos, $campo]) {
            self::assertSame(400, self::enviar($a, $rota, [$campo => 'lighter'] + $campos)['codigo']);
            // 500 só no SQLite desta fixture, que recusa ON DUPLICATE KEY; em MySQL só 200 (Req399PreferenciaBancoRealTest).
            foreach (['light', 'dark'] as $tema) self::assertContains(self::enviar($a, $rota, [$campo => $tema] + $campos)['codigo'], [200, 500]);
        }

        self::preferir(902, 'admin_appearance', 'classic');
        foreach (['original', 'light', 'dark', 'classic', 'original'] as $tema) {
            self::preferir(901, 'admin_appearance', $tema);
            foreach (['dashboard/', 'perfil-usuario/'] as $rota) {
                self::assertSame($tema, self::atributo($html = self::pagina($a, $rota)), $rota);
                foreach (['light', 'dark'] as $id) self::assertStringContainsString('html[data-c2f-appearance="' . $id . '"]', $html);
            }
            self::assertSame(1, preg_match('~value="' . $tema . '" checked~', $html), 'cartão em uso');
            foreach (['light', 'dark'] as $id) self::assertStringContainsString('data-tema="' . $id . '"', $html);
            self::assertSame('classic', self::atributo(self::pagina($b, 'dashboard/')));
        }

        // Fora de uso, valor inválido e tabela sem o tema: Original, com a escolha guardada como estava.
        self::preferir(901, 'admin_appearance', 'light');
        $retrato = static fn(): array => self::pdo()->query('SELECT * FROM usuarios_preferencias ORDER BY id_usuarios, chave')->fetchAll(PDO::FETCH_ASSOC);
        $antes = $retrato();
        $pdo->exec("UPDATE themes SET status='I' WHERE id='light'");
        $html = self::pagina($a, 'perfil-usuario/');
        self::assertSame('original', self::atributo($html));
        self::assertStringNotContainsString('data-tema="light"', $html);
        self::assertSame($antes, $retrato());
        $pdo->exec("UPDATE themes SET status='A' WHERE id='light'");
        self::assertSame('light', self::atributo(self::pagina($a, 'dashboard/')), 'volta sozinho');
        self::preferir(901, 'admin_appearance', 'nao-existe');
        $antes = $retrato();
        self::assertSame('original', self::atributo(self::pagina($a, 'dashboard/')));
        self::assertSame($antes, $retrato());
    }

    public function testAvatarEAparenciaNaoSeAlteram(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        file_put_contents(self::$dir . '/contents/galeria/exemplo.png', $png);
        file_put_contents(self::$dir . '/foto.png', $png);
        $n = self::navegador();
        self::assertSame('/dashboard/', self::entrar($n, 902)['destino']);
        self::preferir(902, 'admin_appearance', 'original');

        $estados = [
            // REQ-371: o Gravatar só aparece depois de confirmado pelo servidor.
            'gravatar' => static fn() => self::preferir(902, 'avatar_gravatar_verificacao',
                'sim:' . hash('sha256', self::CONTAS[902]) . ':' . (time() + 3600)),
            'nenhum' => static fn() => self::preferir(902, 'avatar_usar_gravatar', '0'),
            'arquivo' => static fn() => self::foto($n, ['ajaxOpcao' => 'avatar-galeria', 'caminho' => 'galeria/exemplo.png'], 'arquivo'),
        ];
        if (self::$gd) $estados['envio'] = static fn() => self::foto($n, ['ajaxOpcao' => 'avatar-upload', 'avatar' => new CURLFile(self::$dir . '/foto.png', 'image/png', 'foto.png')], 'arquivo');
        $estados['removida'] = static fn() => self::foto($n, ['ajaxOpcao' => 'avatar-remover'], 'nenhum');

        $tema = 'original';
        foreach ($estados as $estado => $aplicar) {
            // A troca de foto não mexe na aparência…
            $aplicar();
            self::assertSame([$tema], self::guardada(902), $estado);
            $valor = self::avatarNoBanco(902);
            self::assertMatchesRegularExpression(['arquivo' => '~^galeria/exemplo\.png$~', 'envio' => '~^avatares/u902-[a-f0-9]{32}\.\w+$~'][$estado] ?? '~^$~', (string)$valor);
            $antes = self::avatares($n, $tema);
            $img = ['gravatar' => 'data-avatar-origem="gravatar"', 'arquivo' => 'galeria/exemplo.png"', 'envio' => $valor . '"'][$estado] ?? null;
            foreach ([...$antes['dashboard/'], ...$antes['perfil-usuario/']] as $span) {
                self::assertStringContainsString('data-lucide="user"', $span);
                $img === null ? self::assertStringNotContainsString('<img', $span) : self::assertStringContainsString($img, $span);
            }
            $arquivo = $img !== null && $valor !== null ? hash_file('sha256', self::$dir . '/contents/' . $valor) : null;

            // …e a troca de aparência não mexe na foto, na ida e na volta.
            foreach ([1, 2, 3] as $_) {
                $tema = $tema === 'original' ? 'classic' : 'original';
                self::preferir(902, 'admin_appearance', $tema);
                self::assertSame($antes, self::avatares($n, $tema), "$estado $tema");
                self::assertSame($valor, self::avatarNoBanco(902));
                if ($arquivo !== null) self::assertSame($arquivo, hash_file('sha256', self::$dir . '/contents/' . $valor));
            }
        }
        self::assertNull(self::avatarNoBanco(901));
    }
}

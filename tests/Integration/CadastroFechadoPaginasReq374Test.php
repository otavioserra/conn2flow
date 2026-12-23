<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-374 / BATCH-401 (revisão final, achados 1 e 3): páginas personalizadas com o cadastro fechado, por HTTP no Core real.
 * O login não pode perder o formulário por causa do link de cadastro, e a página de cadastro sempre explica que fechou.
 */
final class CadastroFechadoPaginasReq374Test extends TestCase
{
    private const TOKEN = 'token-de-redefinicao-req374';
    private const TELAS = [
        'acessar-sistema' => ['signin/', '_gestor-form-logar', 'senha'],
        'esqueceu-a-senha' => ['forgot-password/', '_gestor-form-forgot-password', 'email'],
        'redefinir-senha' => ['redefine-password/?id=' . self::TOKEN, '_gestor-form-redefine-password', 'senha'],
    ];
    private ?CadastroHttpIsolado $app = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testTelasDeAcessoMantemOFormularioComLinkPersonalizado(): void
    {
        $this->iniciar();
        $blocos = [
            'texto depois do link' => '<p>MARCA-1 <a href="@[[pagina#url-raiz]]@signup/">Cadastre-se</a> agora.</p>',
            'aspas simples' => "<p>MARCA-1 <a class='x' href='@[[pagina#url-raiz]]@signup/' rel='nofollow'>Cadastre-se</a></p>",
            'idioma e outro link' => '<div><a href="/en/signup/">MARCA-1</a> <a href="/ajuda/">MARCA-FICA</a></div>',
            'imagem embutida' => '<div><img alt="" src="data:image/png;base64,' . str_repeat('A', 200000) . '"></div>',
        ];
        $visitante = $this->app->visitante('203.0.113.9');
        foreach (['pt-br' => '', 'en' => 'en/'] as $idioma => $prefixo) {
            foreach (self::TELAS as $pagina => [$rota, $formulario, $campo]) {
                $original = $this->html($pagina, $idioma);
                foreach ($blocos as $caso => $bloco) {
                    $nome = "$idioma $pagina: $caso";
                    $this->gravar($pagina, $idioma, $bloco . $original . '<p><a href="/ajuda/">MARCA-FIM</a></p>');
                    $this->app->env(['SIGNUP_PUBLIC_ENABLED' => 'true']);
                    $aberto = $visitante->get($prefixo . $rota);
                    $this->app->env(['SIGNUP_PUBLIC_ENABLED' => null]);
                    $fechado = $visitante->get($prefixo . $rota);

                    self::assertSame([200, 200], [$aberto->status, $fechado->status], $nome . $fechado->local);
                    self::assertArrayHasKey($campo, $aberto->campos($formulario), $nome);
                    self::assertSame(array_keys($aberto->campos($formulario)), array_keys($fechado->campos($formulario)), $nome);
                    self::assertStringContainsString('signup/', $aberto->html, $nome);
                    self::assertStringNotContainsString('signup/', $fechado->html, $nome);
                    self::assertStringNotContainsString('MARCA-1', $fechado->html, $nome);
                    self::assertStringContainsString('MARCA-FIM', $fechado->html, $nome);
                    self::assertSame(str_contains($bloco, 'MARCA-FICA'), str_contains($fechado->html, 'MARCA-FICA'), $nome);
                    self::assertSame(str_contains($bloco, 'base64'), str_contains($fechado->html, ';base64,AAAA'), $nome);
                }
                $this->gravar($pagina, $idioma, $original);
            }
        }
        $this->semErroPhp();
    }

    public function testPaginaDeCadastroSemACelulaExplicaQueFechou(): void
    {
        $this->iniciar();
        $textos = ['pt-br' => ['Cadastro público indisponível', ''], 'en' => ['Public sign-up unavailable', 'en/']];
        $variantes = [
            'anterior ao recurso' => static fn($html) => preg_replace(['~<!-- cadastro-fechado < -->.*?<!-- cadastro-fechado > -->~s', '~<!-- formulario-container [<>] -->~'], '', $html),
            'só com o container' => static fn($html) => preg_replace('~<!-- cadastro-fechado < -->.*?<!-- cadastro-fechado > -->~s', '', $html),
            'célula em volta do formulário' => static fn($html) => '<!-- formulario < --><form id="_gestor-form-signup" action="@[[pagina#url-raiz]]@signup/" method="post"><input name="senha"></form><!-- formulario > -->',
            'aviso sem o container' => static fn($html) => preg_replace('~<!-- formulario-container [<>] -->~', '', $html),
            'aviso dentro do formulário' => static fn($html) => '<form id="_gestor-form-signup"><!-- cadastro-fechado < --><b>@[[signup-closed-title]]@</b><!-- cadastro-fechado > --><input name="senha"></form>',
            'sem formulário' => static fn($html) => '<h1>Clube</h1>',
            'padrão' => static fn($html) => $html,
        ];
        $visitante = $this->app->visitante('203.0.113.9');
        foreach ($textos as $idioma => [$titulo, $prefixo]) {
            $original = $this->html('cadastrar-no-sistema', $idioma);
            foreach ($variantes as $nome => $variante) {
                $this->gravar('cadastrar-no-sistema', $idioma, $variante($original) . '<p>MARCA-FIM</p>');
                $visita = $visitante->get($prefixo . 'signup/');
                self::assertSame(200, $visita->status, "$idioma $nome");
                self::assertSame(1, substr_count($visita->html, $titulo), "$idioma $nome: aviso uma vez");
                self::assertStringNotContainsString('_gestor-form-signup"', $visita->html, "$idioma $nome");
                self::assertDoesNotMatchRegularExpression('~<form\b|</form>|name="senha"~i', $visita->html, "$idioma $nome");
                self::assertStringContainsString('MARCA-FIM', $visita->html, "$idioma $nome");

                $envio = $visitante->post($prefixo . 'signup/', ['_gestor-signup' => '1', '_csrf_token' => $visita->csrf(), 'nome' => 'Ana',
                    'email' => 'ana@example.invalid', 'email-2' => 'ana@example.invalid', 'senha' => 'SenhaForte1!', 'senha-2' => 'SenhaForte1!']);
                self::assertSame(403, $envio->status, "$idioma $nome");
            }
            $this->gravar('cadastrar-no-sistema', $idioma, $original);
        }
        self::assertSame([], $this->app->consultar("SELECT id_usuarios FROM usuarios WHERE email = 'ana@example.invalid'"));
        self::assertStringContainsString('motivo=cadastro-fechado', $this->app->log('cadastro-publico'), 'recusa pela política');
        $this->semErroPhp();
    }

    /** O destino vem de um hook do projeto. Quebra de linha recusa o redirecionamento e mostra o aviso. */
    public function testRedirecionamentoInformativoRecusaQuebraDeLinha(): void
    {
        $this->app = CadastroHttpIsolado::iniciar([], static function (PDO $banco, string $workspace): void {
            file_put_contents($workspace . '/preludio.php', '<?php function req374_destino(...$a) { return file_get_contents(' . var_export($workspace . '/destino.txt', true) . '); }');
            $banco->exec("INSERT INTO hooks (modulo, namespace, evento, callback, tipo, prioridade, habilitado, projeto, status)
                VALUES ('perfil-usuario', 'cadastro-publico', 'fechado.redirecionar', 'req374_destino', 'filter', 10, 1, 1, 'A')");
        });
        $visitante = $this->app->visitante('203.0.113.9');
        $casos = ['CR' => "pro/\rX-Teste: 1", 'LF' => "pro/\nX-Teste: 1", 'CRLF' => "pro/\r\nX-Teste: 1", 'outro site' => '//fora.invalid/', 'válida' => 'pro/?origem=cadastro'];
        foreach ($casos as $caso => $destino) {
            file_put_contents($this->app->workspace . '/destino.txt', $destino);
            $visita = $visitante->get('signup/');
            self::assertSame('', $visita->cabecalho('X-Teste'), $caso);
            if ($caso === 'válida') {
                self::assertSame(302, $visita->status);
                self::assertStringEndsWith('/pro/?origem=cadastro', $visita->local);
                continue;
            }
            self::assertSame([200, ''], [$visita->status, $visita->local], $caso);
            self::assertStringContainsString('Cadastro público indisponível', $visita->html, $caso);
        }
        $this->semErroPhp();

        // Quebra literal dentro de uma string muda de valor quando o Git normaliza o arquivo para LF.
        foreach (token_get_all((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php')) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) self::assertDoesNotMatchRegularExpression('/[\r\n]/', $token[1], 'linha ' . $token[2]);
        }
    }

    private function iniciar(): void
    {
        $this->app = CadastroHttpIsolado::iniciar([], static function (PDO $banco): void {
            $banco->prepare("INSERT INTO tokens (id_usuarios, id, pubID, expiration, data_criacao) SELECT id_usuarios, 'forgot-password', ?, ?, datetime('now') FROM usuarios WHERE usuario = 'admin'")
                ->execute([hash_hmac('sha512', self::TOKEN, 'somente-teste'), time() + 3600]);
        });
    }

    private function html(string $pagina, string $idioma): string
    {
        return $this->app->consultar('SELECT html FROM paginas WHERE id = ? AND language = ?', [$pagina, $idioma])[0]['html'];
    }

    /** Autoria: o que o editor de páginas gravaria. */
    private function gravar(string $pagina, string $idioma, string $html): void
    {
        $banco = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $banco->exec('PRAGMA busy_timeout = 5000');
        $banco->prepare('UPDATE paginas SET html = ? WHERE id = ? AND language = ?')->execute([$html, $pagina, $idioma]);
    }

    private function semErroPhp(): void
    {
        self::assertDoesNotMatchRegularExpression('/PHP (Fatal|Parse|Warning|Deprecated|Notice)|(Fatal error|Warning|Deprecated|Notice): |SQLITE_\w+_FAILED/',
            $this->app->log('servidor'));
    }
}

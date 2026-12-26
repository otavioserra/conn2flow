<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-442 (BL-181): "Sobrescrever" num choque de JS ou CSS também atualiza `public_html/dist/`. Usa a biblioteca, o
 * publicador e os endpoints reais do painel, numa instalação temporária com o banco em SQLite.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ChoquesDistReq442Test extends TestCase
{
    private string $raiz;
    private string $base;
    private string $dist;

    protected function setUp(): void
    {
        global $_GESTOR, $_BANCO;
        if (!extension_loaded('pdo_sqlite')) self::markTestSkipped('Sem a extensão pdo_sqlite.');
        $this->raiz = sys_get_temp_dir() . '/c2f-req442-dist-' . bin2hex(random_bytes(6));
        $this->base = $this->raiz . '/gestor/';
        $this->dist = $this->raiz . '/public_html/dist/';
        mkdir($this->base, 0755, true);
        ini_set('error_log', $this->raiz . '/php-error.log');

        $_GESTOR = ['ROOT_PATH' => $this->base, 'bibliotecas-path' => CONN2FLOW_GESTOR_ROOT . '/bibliotecas/',
            'dist-path' => $this->dist, 'modulo-id' => 'admin-atualizacoes'];
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
        $_BANCO = ['tipo' => 'sqlite', 'arquivo' => ':memory:'];
        banco_conectar();
        $_BANCO['conexao']->exec("CREATE TABLE atualizacoes_choques (id_atualizacoes_choques INTEGER PRIMARY KEY AUTOINCREMENT, execucao TEXT, origem TEXT, camada TEXT, versao TEXT,
            caminho TEXT, tipo TEXT DEFAULT 'arquivo', motivo TEXT, camada_dona TEXT, hash_disco TEXT, hash_novo TEXT, copia TEXT, diff TEXT, resolucao TEXT,
            resolvido_em TEXT, resolvido_por TEXT, data_criacao TEXT DEFAULT CURRENT_TIMESTAMP)");
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/atualizacoes-choques.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/dist-publicacao.php';

        foreach (['modulos/loja/loja.js', 'modulos/loja/loja.css', 'assets/tema/base.css', 'modulos/loja/loja.php', 'assets/fixo.js'] as $f) {
            $this->escrever($this->base . $f, 'servidor');
        }
        self::assertSame(0, dist_publicar_completo($this->base, $this->dist)['falhas']);
    }

    protected function tearDown(): void
    {
        if (!isset($this->raiz) || !is_dir($this->raiz)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->raiz, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($this->raiz);
    }

    private function escrever(string $f, string $conteudo): void
    {
        if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true);
        file_put_contents($f, $conteudo);
    }

    private function choque(string $rel, string $novo = 'entregue', string $motivo = 'editado', string $versao = 'v2'): int
    {
        global $_BANCO;
        $copia = 'backups/overrides/' . $versao . '/' . $rel;
        $this->escrever($this->base . $copia, $novo);
        $_BANCO['conexao']->prepare('INSERT INTO atualizacoes_choques (origem,camada,versao,caminho,motivo,hash_novo,copia) VALUES (?,?,?,?,?,?,?)')
            ->execute(['update-system', 'core', $versao, $rel, $motivo, hash('sha256', $novo), $copia]);
        return (int)$_BANCO['conexao']->lastInsertId();
    }

    private function resolucao(int $id): ?string
    {
        return atualizacoes_choques_obter($id)['resolucao'];
    }

    private function resolver(int $id, string $acao = 'sobrescrever'): array
    {
        return atualizacoes_choques_resolver($this->base, $id, $acao, null, 'teste');
    }

    /** Um diretório no lugar do manifesto impede a publicação em qualquer sistema e usuário. */
    private function quebrarDist(): void
    {
        unlink($this->dist . '.manifest.json');
        mkdir($this->dist . '.manifest.json');
    }

    private function consertarDist(): void
    {
        rmdir($this->dist . '.manifest.json');
        file_put_contents($this->dist . '.manifest.json', '{}');
    }

    /** Um diretório no lugar do arquivo publicado: só este destino falha. */
    private function quebrarDestino(string $url): void
    {
        if (is_file($this->dist . $url)) unlink($this->dist . $url);
        mkdir($this->dist . $url, 0755, true);
    }

    public static function estaticos(): array
    {
        return [
            'js do módulo' => ['modulos/loja/loja.js', 'loja/js.js'],
            'min.js do módulo' => ['modulos/loja/loja.min.js', 'loja/js.js'],
            'css do módulo' => ['modulos/loja/loja.css', 'loja/css.css'],
            'css de assets' => ['assets/tema/base.css', 'tema/base.css'],
        ];
    }

    #[DataProvider('estaticos')]
    public function testSobrescreverEstaticoRepublicaDist(string $rel, string $url): void
    {
        $this->escrever($this->dist . 'antigo/sem-fonte.js', 'fica');
        $id = $this->choque($rel);
        $r = $this->resolver($id);
        self::assertTrue($r['ok'], $r['erro']);
        self::assertSame('entregue', file_get_contents($this->base . $rel));
        self::assertSame('entregue', file_get_contents($this->dist . $url));
        $manifesto = json_decode((string)file_get_contents($this->dist . '.manifest.json'), true);
        self::assertSame(sha1('entregue'), $manifesto['arquivos'][$url]['sha1'], 'O ?v= do asset muda junto.');
        self::assertSame('sobrescrever', $this->resolucao($id));
        self::assertFileExists($this->dist . 'antigo/sem-fonte.js', 'Nada sai de dist/ (DEC-136).');
    }

    public static function semRepublicacao(): array
    {
        return [
            'php' => ['modulos/loja/loja.php', 'sobrescrever'],
            'css de recurso, fora de dist' => ['modulos/loja/resources/pt-br/pages/loja/loja.css', 'sobrescrever'],
            'manter um js' => ['modulos/loja/loja.js', 'manter'],
        ];
    }

    #[DataProvider('semRepublicacao')]
    public function testOutrasDecisoesNaoPublicam(string $rel, string $acao): void
    {
        // Mudança sem relação com o choque: só chegaria a dist/ se a publicação rodasse.
        $this->escrever($this->base . 'assets/fixo.js', 'mudou');
        $id = $this->choque($rel);
        self::assertTrue($this->resolver($id, $acao)['ok']);
        self::assertSame($acao, $this->resolucao($id));
        self::assertSame('servidor', file_get_contents($this->dist . 'fixo.js'));
        // Nem dependem de dist/ estar gravável.
        $this->quebrarDist();
        self::assertTrue($this->resolver($this->choque($rel), $acao)['ok']);
    }

    public function testRetiradaAceitaNaoApagaACopiaPublicada(): void
    {
        $id = $this->choque('modulos/loja/loja.js', '', 'retirado');
        self::assertTrue($this->resolver($id)['ok']);
        self::assertFileDoesNotExist($this->base . 'modulos/loja/loja.js');
        self::assertFileExists($this->dist . 'loja/js.js');
    }

    public function testFalhaDaPublicacaoMantemOChoquePendenteEPermiteRepetir(): void
    {
        $this->quebrarDist();
        $id = $this->choque('modulos/loja/loja.js');
        $r = $this->resolver($id);
        self::assertFalse($r['ok']);
        self::assertTrue($r['dist_falhou']);
        self::assertStringContainsString('dist/', $r['erro']);
        self::assertNull($this->resolucao($id));
        self::assertStringContainsString('publicação em dist/', (string)file_get_contents($this->raiz . '/php-error.log'));

        $this->consertarDist();
        self::assertTrue($this->resolver($id)['ok']);
        self::assertSame('sobrescrever', $this->resolucao($id));
        self::assertSame('entregue', file_get_contents($this->dist . 'loja/js.js'));
    }

    public function testFalhaDeOutroArquivoNaoTravaOChoque(): void
    {
        $this->quebrarDestino('fixo.js');
        $id = $this->choque('modulos/loja/loja.js');
        $r = $this->resolver($id);
        self::assertTrue($r['ok'], $r['erro']);
        self::assertFalse($r['dist_falhou']);
        self::assertSame('sobrescrever', $this->resolucao($id));
        self::assertSame('entregue', file_get_contents($this->dist . 'loja/js.js'));
        self::assertStringContainsString('1 falha(s): fixo.js', (string)file_get_contents($this->raiz . '/php-error.log'));
    }

    #[DataProvider('estaticos')]
    public function testFalhaDoProprioArquivoDeixaOChoquePendente(string $rel, string $url): void
    {
        $this->quebrarDestino($url);
        $id = $this->choque($rel);
        $r = $this->resolver($id);
        self::assertFalse($r['ok']);
        self::assertTrue($r['dist_falhou']);
        self::assertNull($this->resolucao($id));
    }

    /** A cópia antiga em `dist/` ainda bate com o manifesto e com o `.js`: só o `.min.js` novo mostra a defasagem. */
    public function testMinificadoNovoQueNaoFoiPublicadoFicaPendente(): void
    {
        unlink($this->dist . '.publish.lock');
        mkdir($this->dist . '.publish.lock'); // sem trava, a rotina desiste antes de publicar
        $id = $this->choque('modulos/loja/loja.min.js');
        self::assertTrue($this->resolver($id)['dist_falhou']);
        self::assertNull($this->resolucao($id));
        self::assertSame('servidor', file_get_contents($this->dist . 'loja/js.js'));
    }

    public function testLoteSeparaAFalhaPorArquivo(): void
    {
        $this->quebrarDestino('fixo.js');
        $this->quebrarDestino('loja/js.js');
        $js = $this->choque('modulos/loja/loja.js');
        $css = $this->choque('modulos/loja/loja.css');
        $r = atualizacoes_choques_resolver_lote($this->base, [], 'sobrescrever', 'teste');
        self::assertTrue($r['dist_falhou']);
        self::assertSame(1, $r['resolvidos']);
        self::assertSame([$js], array_keys($r['falhas']));
        self::assertNull($this->resolucao($js));
        self::assertSame('sobrescrever', $this->resolucao($css));

        rmdir($this->dist . 'loja/js.js');
        $r = atualizacoes_choques_resolver_lote($this->base, [], 'sobrescrever', 'teste');
        self::assertFalse($r['dist_falhou'], 'A falha de fixo.js continua, mas não é destes choques.');
        self::assertSame([], $r['falhas']);
        self::assertSame('sobrescrever', $this->resolucao($js));
    }

    public function testMesclarNaoRepublica(): void
    {
        $id = $this->choque('modulos/loja/loja.js');
        self::assertTrue(atualizacoes_choques_resolver($this->base, $id, 'mesclar', 'mesclado', 'teste')['ok']);
        self::assertSame('servidor', file_get_contents($this->dist . 'loja/js.js'));
    }

    public function testInstalacaoSemDistPublicadoNaoCriaAPasta(): void
    {
        $GLOBALS['_GESTOR']['dist-path'] = $this->raiz . '/public_html/outra/';
        self::assertTrue($this->resolver($this->choque('modulos/loja/loja.js'))['ok']);
        self::assertDirectoryDoesNotExist($this->raiz . '/public_html/outra');
        $GLOBALS['_GESTOR']['dist-path'] = '';
        self::assertTrue($this->resolver($this->choque('modulos/loja/loja.css'))['ok']);
    }

    public function testLotePublicaEFicaComAVersaoMaisNova(): void
    {
        $antigo = $this->choque('modulos/loja/loja.js', 'entregue-v2');
        $novo = $this->choque('modulos/loja/loja.js', 'entregue-v3', 'editado', 'v3');
        $php = $this->choque('modulos/loja/loja.php');
        $r = atualizacoes_choques_resolver_lote($this->base, [], 'sobrescrever', 'teste');
        self::assertSame(['ok' => true, 'erro' => '', 'resolvidos' => 2, 'pulados' => 0, 'falhas' => [], 'dist_falhou' => false], $r);
        self::assertSame('entregue-v3', file_get_contents($this->base . 'modulos/loja/loja.js'));
        self::assertSame('entregue-v3', file_get_contents($this->dist . 'loja/js.js'));
        foreach ([$antigo, $novo, $php] as $id) self::assertSame('sobrescrever', $this->resolucao($id));
    }

    public function testLoteComFalhaDaPublicacaoResolveSoOQueNaoDependeDela(): void
    {
        $this->quebrarDist();
        $js = $this->choque('modulos/loja/loja.js');
        $php = $this->choque('modulos/loja/loja.php');
        $r = atualizacoes_choques_resolver_lote($this->base, [], 'sobrescrever', 'teste');
        self::assertTrue($r['dist_falhou']);
        self::assertSame(1, $r['resolvidos']);
        self::assertSame([$js], array_keys($r['falhas']));
        self::assertNull($this->resolucao($js));
        self::assertSame('sobrescrever', $this->resolucao($php));
    }

    public function testPainelMostraOTextoTraduzidoDaFalha(): void
    {
        global $_GESTOR;
        $textos = [];
        $json = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-atualizacoes/admin-atualizacoes.json'), true);
        foreach (['pt-br', 'en'] as $idioma) $textos[$idioma] = array_column($json['resources'][$idioma]['variables'], 'value', 'id');
        self::assertNotSame($textos['pt-br']['updates-clash-dist-error'], $textos['en']['updates-clash-dist-error']);

        // Só as duas funções do painel: o arquivo do módulo inicia a tela ao ser incluído.
        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-atualizacoes/admin-atualizacoes.php'));
        $GLOBALS['textos442'] = $textos['en'];
        eval('function textos442($p){ return $GLOBALS["textos442"][$p["id"]] ?? ""; } function usuario442(){ return ["email" => "a@b.c"]; }');
        foreach (['admin_atualizacoes_ajax_choque_resolver', 'admin_atualizacoes_ajax_choques_resolver_lote'] as $f) {
            self::assertSame(1, preg_match('/^function ' . $f . '\(\)\{\n.*?^\}/ms', $fonte, $m));
            eval(strtr($m[0], ['gestor_variaveis(' => 'textos442(', 'gestor_usuario()' => 'usuario442()']));
        }

        $this->quebrarDist();
        $id = $this->choque('modulos/loja/loja.js');
        $_POST = ['id' => (string)$id, 'acao' => 'sobrescrever'];
        admin_atualizacoes_ajax_choque_resolver();
        self::assertSame(['status' => 'Erro', 'message' => $textos['en']['updates-clash-dist-error']], $_GESTOR['ajax-json']);

        $_POST = ['acao' => 'sobrescrever', 'entrega' => ''];
        admin_atualizacoes_ajax_choques_resolver_lote();
        self::assertSame(['status' => 'Erro', 'message' => $textos['en']['updates-clash-dist-error'] . ' Decided: 0. Still pending: 0. Failures: 1.'], $_GESTOR['ajax-json']);

        $this->consertarDist();
        $_POST = ['id' => (string)$id, 'acao' => 'sobrescrever'];
        admin_atualizacoes_ajax_choque_resolver();
        self::assertSame('Ok', $_GESTOR['ajax-json']['status']);
    }
}

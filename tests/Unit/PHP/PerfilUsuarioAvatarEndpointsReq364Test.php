<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if(!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
require_once CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php';

/**
 * REQ-364 (revisão): comportamento dos endpoints `avatar-galeria`, `avatar-upload`, `avatar-remover` e
 * `preferencia-salvar`. Sessão, permissões, banco e filtro de escopo entram por dublês em
 * `$_GESTOR['perfil-usuario-ambiente']` (nenhum banco é tocado); o disco é uma pasta temporária.
 */
final class PerfilUsuarioAvatarEndpointsReq364Test extends TestCase
{
    private const PNG_1PX = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private array $gestorOriginal;
    private array $postOriginal;
    private array $filesOriginal;
    private string $contents;

    /** Estado dos dublês: avatares por usuário, gravações e permissões. */
    private array $avatares = [];
    private array $gravacoes = [];
    private array $preferenciasSalvas = [];
    private bool $podeGaleria = true;
    private array $permitidas = ['avatar_usar_gravatar', 'admin_content_width', 'ui_reduzir_animacoes'];
    private string $escopo = '';
    private int $usuarioId = 7;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->gestorOriginal = $_GESTOR ?? [];
        $this->postOriginal = $_POST;
        $this->filesOriginal = $_FILES;
        $_POST = [];
        $_FILES = [];

        $this->contents = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req364-' . bin2hex(random_bytes(6));
        mkdir($this->contents . '/avatares', 0777, true);
        mkdir($this->contents . '/7/fotos', 0777, true);
        mkdir($this->contents . '/9', 0777, true);

        unset($_GESTOR['usuario'], $_GESTOR['ajax-json']);
        $_GESTOR['contents-path'] = $this->contents . '/';
        $_GESTOR['usuario-preferencias-schema'] = ['avatar' => true, 'preferencias' => true];

        $self = $this;
        $_GESTOR['perfil-usuario-ambiente'] = [
            'usuario' => static fn () => $self->usuarioId > 0 ? ['id_usuarios' => $self->usuarioId] : null,
            'texto' => static fn ($id) => 'txt:' . $id,
            'coluna-avatar' => static fn () => true,
            'pode-galeria' => static fn () => $self->podeGaleria,
            'preferencias-permitidas' => static fn () => $self->permitidas,
            'escopo' => static fn () => $self->escopo,
            'arquivo-enviado' => static fn ($tmp) => is_file($tmp),
            'avatar-ler' => static fn ($id) => $self->avatares[$id] ?? null,
            'avatar-gravar' => static function ($id, $caminho) use ($self) {
                $self->avatares[$id] = $caminho;
                $self->gravacoes[] = [$id, $caminho];
                return true;
            },
            'avatar-outros-usam' => static function ($arquivo, $id) use ($self) {
                $total = 0;
                foreach ($self->avatares as $outro => $caminho) {
                    if ((int)$outro !== (int)$id && $caminho === $arquivo) $total++;
                }
                return $total;
            },
            'preferencia-salvar' => static function ($chave, $valor, $id) use ($self) {
                $self->preferenciasSalvas[] = [$chave, $valor, $id];
                return true;
            },
            'avatar-resposta' => static fn () => ['url' => null, 'origem' => 'nenhum', 'personalizada' => false],
        ];
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->gestorOriginal;
        $_POST = $this->postOriginal;
        $_FILES = $this->filesOriginal;
        $this->apagarPasta($this->contents);
    }

    private function apagarPasta(string $pasta): void
    {
        if (!is_dir($pasta)) return;
        foreach (scandir($pasta) as $item) {
            if ($item === '.' || $item === '..') continue;
            $caminho = $pasta . '/' . $item;
            is_dir($caminho) ? $this->apagarPasta($caminho) : @unlink($caminho);
        }
        @rmdir($pasta);
    }

    private function criarImagem(string $relativo): void
    {
        file_put_contents($this->contents . '/' . $relativo, base64_decode(self::PNG_1PX));
    }

    private function resposta(): array
    {
        global $_GESTOR;
        return $_GESTOR['ajax-json'] ?? [];
    }

    // ---------------------------------------------------------------- galeria

    public function testGaleriaSemAcessoAoAdminArquivosRecusa403(): void
    {
        $this->podeGaleria = false;
        $this->criarImagem('7/fotos/eu.png');
        $_POST['caminho'] = '7/fotos/eu.png';

        perfil_usuario_ajax_avatar_galeria();

        self::assertSame('error', $this->resposta()['status']);
        self::assertSame(403, $this->resposta()['codigo']);
        self::assertSame([], $this->gravacoes);
    }

    public function testGaleriaDentroDoEscopoGrava(): void
    {
        $this->escopo = '7';
        $this->criarImagem('7/fotos/eu.png');
        $_POST['caminho'] = '7/fotos/eu.png';

        perfil_usuario_ajax_avatar_galeria();

        self::assertSame('success', $this->resposta()['status']);
        self::assertSame([[7, '7/fotos/eu.png']], $this->gravacoes);
    }

    public function testGaleriaForaDoEscopoRecusa(): void
    {
        $this->escopo = '7';
        $this->criarImagem('9/dele.png');
        $_POST['caminho'] = '9/dele.png';

        perfil_usuario_ajax_avatar_galeria();

        self::assertSame('error', $this->resposta()['status']);
        self::assertSame('txt:avatar-error-invalid-path', $this->resposta()['message']);
        self::assertSame([], $this->gravacoes);
    }

    public static function nomesDoAdminArquivos(): array
    {
        return [
            'vírgula' => ['7/fotos/eu,praia.png'],
            'acentos e parênteses' => ['7/fotos/João (cópia).png'],
            'espaço (arquivos antigos)' => ['7/fotos/minha foto.png'],
            'apóstrofo, e comercial e mais' => ["7/fotos/d'avila & cia+1;v=2@x!.png"],
            'colchetes, til, cifrão, # e %' => ['7/fotos/[1]~$#50%.png'],
        ];
    }

    #[DataProvider('nomesDoAdminArquivos')]
    public function testGaleriaAceitaNomesQueOAdminArquivosGrava(string $relativo): void
    {
        $this->criarImagem($relativo);
        $_POST['caminho'] = $relativo;

        perfil_usuario_ajax_avatar_galeria();

        self::assertSame('success', $this->resposta()['status'], (string)($this->resposta()['message'] ?? ''));
        self::assertSame([[7, $relativo]], $this->gravacoes);
    }

    public function testUrlDoAvatarCodificaCadaSegmento(): void
    {
        $this->criarImagem('7/fotos/eu,praia #1.png');
        $r = gestor_usuario_avatar_resolver(['avatar' => '7/fotos/eu,praia #1.png'], false, '//h/raiz/', $this->contents);
        self::assertSame('//h/raiz/7/fotos/eu%2Cpraia%20%231.png', $r['url']);
    }

    public static function caminhosInvalidos(): array
    {
        return [
            'traversal' => ['7/../9/dele.png'],
            'barra invertida' => ['7\\fotos\\eu.png'],
            'protocolo' => ['javascript:alert(1).png'],
            'url' => ['https://evil.example/a.png'],
            'unidade' => ['C:/x/a.png'],
            'controle' => ["7/fotos/eu\x01.png"],
            'bidi' => ["7/fotos/eu\u{202E}gnp.png"],
            'proibido do admin-arquivos' => ['7/fotos/eu?.png'],
            'aspas' => ['7/fotos/"eu".png'],
            'oculto' => ['7/.fotos/eu.png'],
            'segmento vazio' => ['7//eu.png'],
            'utf-8 inválido' => ["7/fotos/\xC3(.png"],
            'extensão' => ['7/fotos/eu,praia.svg'],
        ];
    }

    #[DataProvider('caminhosInvalidos')]
    public function testGaleriaRecusaCaminhoInvalidoComMensagemPropria(string $pedido): void
    {
        $_POST['caminho'] = $pedido;

        perfil_usuario_ajax_avatar_galeria();

        self::assertSame('error', $this->resposta()['status']);
        self::assertSame('txt:avatar-error-invalid-path', $this->resposta()['message']);
        self::assertSame([], $this->gravacoes);
    }

    public function testArquivoInexistenteOuNaoImagemMantemMensagemDeTipo(): void
    {
        file_put_contents($this->contents . '/7/fotos/texto,1.png', 'nao sou imagem');
        $_POST['caminho'] = '7/fotos/texto,1.png';
        perfil_usuario_ajax_avatar_galeria();
        self::assertSame('txt:avatar-error-not-image', $this->resposta()['message']);

        $_POST['caminho'] = '7/fotos/sumiu.png';
        perfil_usuario_ajax_avatar_galeria();
        self::assertSame('txt:avatar-error-not-image', $this->resposta()['message']);
        self::assertSame([], $this->gravacoes);
    }

    public function testVariavelDeCaminhoInvalidoExisteNosDoisIdiomas(): void
    {
        $json = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.json'), true);
        foreach (['pt-br', 'en'] as $lang) {
            $ids = array_column($json['resources'][$lang]['variables'], 'value', 'id');
            self::assertNotEmpty($ids['avatar-error-invalid-path'] ?? '', $lang);
            self::assertNotSame($ids['avatar-error-not-image'], $ids['avatar-error-invalid-path']);
        }
    }

    public function testEscopoComPrefixoParecidoNaoVaza(): void
    {
        // Escopo `7` não pode liberar a pasta `70/`.
        mkdir($this->contents . '/70', 0777, true);
        $this->criarImagem('70/outro.png');
        self::assertNull(perfil_usuario_avatar_caminho_galeria('70/outro.png', $this->contents, '7'));
    }

    public function testEscopoDoFiltroEConsultadoQuandoNaoInformado(): void
    {
        $this->escopo = '_sem-usuario';
        $this->criarImagem('7/fotos/eu.png');
        self::assertNull(perfil_usuario_avatar_caminho_galeria('7/fotos/eu.png', $this->contents));
        $this->escopo = '';
        self::assertSame('7/fotos/eu.png', perfil_usuario_avatar_caminho_galeria('7/fotos/eu.png', $this->contents));
    }

    public static function caminhosDeAvatarAlheio(): array
    {
        return [
            'hash antigo' => ['avatares/' . str_repeat('a', 32) . '.webp'],
            'prefixo de outro id' => ['avatares/u9-' . str_repeat('b', 32) . '.webp'],
            'maiusculas' => ['Avatares/' . str_repeat('c', 32) . '.png'],
            'barra inicial' => ['/avatares/' . str_repeat('d', 32) . '.jpg'],
        ];
    }

    #[DataProvider('caminhosDeAvatarAlheio')]
    public function testGaleriaRecusaQualquerCaminhoSobAvatares(string $pedido): void
    {
        $relativo = ltrim($pedido, '/');
        @mkdir($this->contents . '/' . dirname($relativo), 0777, true);
        $this->criarImagem($relativo);
        $_POST['caminho'] = $pedido;

        perfil_usuario_ajax_avatar_galeria();

        self::assertSame('error', $this->resposta()['status']);
        self::assertSame([], $this->gravacoes);
    }

    // ---------------------------------------------------------------- apagar o anterior

    public function testTrocarApagaSoOProprioEnvioSemOutrasReferencias(): void
    {
        $meu = 'avatares/u7-' . str_repeat('1', 32) . '.webp';
        $this->criarImagem($meu);
        $this->criarImagem('7/fotos/eu.png');
        $this->avatares[7] = $meu;
        $_POST['caminho'] = '7/fotos/eu.png';

        perfil_usuario_ajax_avatar_galeria();

        self::assertSame('success', $this->resposta()['status']);
        self::assertFileDoesNotExist($this->contents . '/' . $meu);
    }

    public function testRemoverNaoApagaArquivoReferenciadoPorOutroUsuario(): void
    {
        $alheio = 'avatares/' . str_repeat('2', 32) . '.webp';
        $this->criarImagem($alheio);
        $this->avatares[9] = $alheio;
        $this->avatares[7] = $alheio; // copiado do outro antes da correção

        perfil_usuario_ajax_avatar_remover();

        self::assertSame('success', $this->resposta()['status']);
        self::assertNull($this->avatares[7]);
        self::assertFileExists($this->contents . '/' . $alheio);
    }

    public function testRemoverNaoApagaArquivoComPrefixoDeOutroId(): void
    {
        $alheio = 'avatares/u9-' . str_repeat('3', 32) . '.webp';
        $this->criarImagem($alheio);
        $this->avatares[7] = $alheio; // o dono (9) já trocou, ninguém mais aponta

        perfil_usuario_ajax_avatar_remover();

        self::assertSame('success', $this->resposta()['status']);
        self::assertFileExists($this->contents . '/' . $alheio);
    }

    public function testRemoverApagaEnvioAntigoSemPrefixoQuandoSoEleUsa(): void
    {
        $antigo = 'avatares/' . str_repeat('4', 32) . '.png';
        $this->criarImagem($antigo);
        $this->avatares[7] = $antigo;

        perfil_usuario_ajax_avatar_remover();

        self::assertFileDoesNotExist($this->contents . '/' . $antigo);
    }

    public function testRemoverNaoApagaArquivoDaBiblioteca(): void
    {
        $this->criarImagem('7/fotos/eu.png');
        $this->avatares[7] = '7/fotos/eu.png';

        perfil_usuario_ajax_avatar_remover();

        self::assertFileExists($this->contents . '/7/fotos/eu.png');
    }

    public function testArquivoApagavelRegraPura(): void
    {
        $nenhum = static fn () => 0;
        $um = static fn () => 1;
        $quebra = static function () { throw new RuntimeException('banco'); };
        $hash = str_repeat('e', 32);

        self::assertTrue(usuario_avatar_arquivo_apagavel("avatares/u7-$hash.webp", 7, $nenhum));
        self::assertTrue(usuario_avatar_arquivo_apagavel("avatares/$hash.webp", 7, $nenhum));
        self::assertFalse(usuario_avatar_arquivo_apagavel("avatares/u8-$hash.webp", 7, $nenhum));
        self::assertFalse(usuario_avatar_arquivo_apagavel("avatares/u7-$hash.webp", 7, $um));
        self::assertFalse(usuario_avatar_arquivo_apagavel("avatares/u7-$hash.webp", 7, $quebra));
        self::assertFalse(usuario_avatar_arquivo_apagavel("avatares/u7-$hash.webp", 0, $nenhum));
        self::assertFalse(usuario_avatar_arquivo_apagavel('7/fotos/eu.png', 7, $nenhum));
        self::assertFalse(usuario_avatar_arquivo_apagavel(null, 7, $nenhum));
    }

    public function testEnvioProprioAceitaFormatoNovoEAntigo(): void
    {
        $hash = str_repeat('f', 32);
        self::assertTrue(usuario_avatar_envio_proprio("avatares/u12-$hash.jpg"));
        self::assertTrue(usuario_avatar_envio_proprio("avatares/$hash.png"));
        self::assertFalse(usuario_avatar_envio_proprio("avatares/u-$hash.png"));
        self::assertFalse(usuario_avatar_envio_proprio("avatares/ux-$hash.png"));
    }

    // ---------------------------------------------------------------- Demo / contexto

    public function testUploadSemContentsPathResponde503(): void
    {
        global $_GESTOR;
        $_GESTOR['contents-path'] = '';
        $_FILES['avatar'] = ['tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'name' => 'x.png', 'size' => 10];

        perfil_usuario_ajax_avatar_upload();

        self::assertSame(503, $this->resposta()['codigo']);
        self::assertSame('txt:avatar-error-unavailable', $this->resposta()['message']);
    }

    public function testRemoverSemContentsPathResponde503(): void
    {
        global $_GESTOR;
        $_GESTOR['contents-path'] = '  ';
        $this->avatares[7] = '7/fotos/eu.png';

        perfil_usuario_ajax_avatar_remover();

        self::assertSame(503, $this->resposta()['codigo']);
        self::assertSame('7/fotos/eu.png', $this->avatares[7]);
    }

    public function testSemSessaoResponde401(): void
    {
        $this->usuarioId = 0;
        perfil_usuario_ajax_avatar_remover();
        self::assertSame(401, $this->resposta()['codigo']);
    }

    public function testUploadRecusaArquivoNaoEnviadoPorHttp(): void
    {
        global $_GESTOR;
        $_GESTOR['perfil-usuario-ambiente']['arquivo-enviado'] = static fn () => false;
        $_FILES['avatar'] = ['tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'name' => 'x.png', 'size' => 10];

        perfil_usuario_ajax_avatar_upload();

        self::assertSame('txt:avatar-error-type', $this->resposta()['message']);
        self::assertSame([], $this->gravacoes);
    }

    public function testUploadRecusaConteudoQueNaoEImagem(): void
    {
        $tmp = $this->contents . '/falso.png';
        file_put_contents($tmp, '<?php echo 1;');
        $_FILES['avatar'] = ['tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'name' => 'falso.png', 'size' => 13];

        perfil_usuario_ajax_avatar_upload();

        self::assertSame('error', $this->resposta()['status']);
        self::assertSame([], $this->gravacoes);
    }

    // ---------------------------------------------------------------- preferências

    public function testPreferenciaNaoPermitidaPeloPerfilResponde403(): void
    {
        $_POST = ['chave' => 'editbar_ativa', 'valor' => '0'];

        perfil_usuario_ajax_preferencia_salvar();

        self::assertSame(403, $this->resposta()['codigo']);
        self::assertSame('txt:prefs-not-allowed', $this->resposta()['message']);
        self::assertSame([], $this->preferenciasSalvas);
    }

    public function testPreferenciaPermitidaGravaParaOUsuarioDaSessao(): void
    {
        $this->permitidas[] = 'editbar_ativa';
        $_POST = ['chave' => 'editbar_ativa', 'valor' => '0', 'id_usuarios' => '9'];

        perfil_usuario_ajax_preferencia_salvar();

        self::assertSame('success', $this->resposta()['status']);
        self::assertSame([['editbar_ativa', '0', 7]], $this->preferenciasSalvas);
    }

    public function testPreferenciaForaDoCatalogoOuValorInvalidoResponde400(): void
    {
        $_POST = ['chave' => 'is_admin', 'valor' => '1'];
        perfil_usuario_ajax_preferencia_salvar();
        self::assertSame(400, $this->resposta()['codigo']);

        $_POST = ['chave' => 'admin_content_width', 'valor' => 'gigante'];
        perfil_usuario_ajax_preferencia_salvar();
        self::assertSame(400, $this->resposta()['codigo']);
        self::assertSame([], $this->preferenciasSalvas);
    }

    public function testPreferenciasDoDashboardDependemDoPerfil(): void
    {
        $_POST = ['chave' => 'dashboard_widgets_modo', 'valor' => 'compacto'];
        perfil_usuario_ajax_preferencia_salvar();
        self::assertSame('error', $this->resposta()['status']);
        self::assertSame([], $this->preferenciasSalvas);
    }

    // ---------------------------------------------------------------- cache de schema (item 3)

    public function testChecagensDeSchemaUsamCacheDaRequisicao(): void
    {
        global $_GESTOR;
        $_GESTOR['usuario-preferencias-schema'] = ['avatar' => false, 'preferencias' => false];
        self::assertFalse(gestor_usuario_avatar_coluna_existe());
        self::assertFalse(usuario_preferencias_disponivel());
        $_GESTOR['usuario-preferencias-schema'] = ['avatar' => true, 'preferencias' => true];
        self::assertTrue(gestor_usuario_avatar_coluna_existe());
        self::assertTrue(usuario_preferencias_disponivel());

        $topbar = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/admin-topbar.php');
        self::assertStringNotContainsString("banco_campo_existe('chave', 'usuarios_preferencias')", $topbar);
        // REQ-373: a topbar não lê nem grava a tabela por conta própria; a checagem em cache fica na biblioteca.
        self::assertStringNotContainsString('usuarios_preferencias', $topbar);
        self::assertStringContainsString('usuario_preferencia_salvar_pedido(', $topbar);
    }

    public function testDublesSoValemSobTesting(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringContainsString("defined('CONN2FLOW_TESTING') && isset(\$_GESTOR['perfil-usuario-ambiente']", $fonte);
    }
}

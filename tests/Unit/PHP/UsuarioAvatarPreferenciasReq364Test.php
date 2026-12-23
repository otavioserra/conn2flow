<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-364 / BATCH-374: avatar canônico (arquivo → Gravatar → nenhum), allowlist das preferências,
 * gate da Editbar, atributo de movimento reduzido e validação do envio direto pela GD.
 *
 * A biblioteca é carregada pelo bootstrap (require no fim de bibliotecas/gestor.php). As preferências
 * são lidas pelo cache `$_GESTOR['usuario-preferencias-cache']`, sem tocar em banco.
 */
final class UsuarioAvatarPreferenciasReq364Test extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        global $_GESTOR;
        $_GESTOR['usuario-preferencias-cache'] = [];
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req364-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/files/fotos', 0777, true);
        file_put_contents($this->dir . '/files/fotos/eu.png', 'x');
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        unset($_GESTOR['usuario-preferencias-cache'], $_GESTOR['usuario-gravatar-cache'], $_GESTOR['usuario-id']);
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iter as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        rmdir($this->dir);
    }

    private static function ler(string $relativo): string
    {
        return (string) file_get_contents(CONN2FLOW_ROOT . '/' . $relativo);
    }

    public function testBibliotecaCarregadaPeloGestor(): void
    {
        self::assertTrue(function_exists('gestor_usuario_avatar'));
        self::assertTrue(function_exists('usuario_preferencia_obter'));
        self::assertTrue(function_exists('usuario_preferencia_salvar'));
        self::assertStringContainsString("require_once __DIR__.'/usuario-preferencias.php';", self::ler('gestor/bibliotecas/gestor.php'));
    }

    public function testPrioridadeArquivoDepoisGravatarDepoisNenhum(): void
    {
        $usuario = ['id_usuarios' => 7, 'avatar' => 'files/fotos/eu.png', 'email' => ' Fulano@Exemplo.com '];

        $arquivo = gestor_usuario_avatar_resolver($usuario, true, '//site.test/', $this->dir);
        self::assertSame('arquivo', $arquivo['origem']);
        self::assertSame('//site.test/files/fotos/eu.png', $arquivo['url']);
        self::assertSame('files/fotos/eu.png', $arquivo['caminho']);

        // Arquivo ausente no disco cai para o Gravatar.
        $semArquivo = gestor_usuario_avatar_resolver(['avatar' => 'files/fotos/sumiu.png'] + $usuario, true, '//site.test/', $this->dir);
        self::assertSame('gravatar', $semArquivo['origem']);
        $hash = hash('sha256', 'fulano@exemplo.com');
        self::assertSame('https://www.gravatar.com/avatar/' . $hash . '?s=160&d=mp', $semArquivo['url']);

        $gravatar = gestor_usuario_avatar_resolver(['avatar' => null] + $usuario, true, '//site.test/', $this->dir);
        self::assertSame('gravatar', $gravatar['origem']);

        $nenhum = gestor_usuario_avatar_resolver(['avatar' => null] + $usuario, false, '//site.test/', $this->dir);
        self::assertSame(['url' => null, 'origem' => 'nenhum', 'caminho' => null], $nenhum);

        $emailInvalido = gestor_usuario_avatar_resolver(['avatar' => null, 'email' => 'nao-e-email'], true, '/', null);
        self::assertSame('nenhum', $emailInvalido['origem']);
    }

    public function testGestorUsuarioAvatarUsaBaseAbsolutaSemIdioma(): void
    {
        global $_GESTOR;
        $salvo = [];
        foreach (['url-full', 'url-full-http-sem-lang', 'url-raiz-sem-lang', 'url-raiz', 'contents-path'] as $k) {
            $salvo[$k] = array_key_exists($k, $_GESTOR) ? [$_GESTOR[$k]] : null;
        }
        try {
            $_GESTOR['contents-path'] = $this->dir;
            $_GESTOR['url-full'] = '//h/en/';
            $_GESTOR['url-full-http-sem-lang'] = 'https://h/';
            $usuario = ['id_usuarios' => 9, 'avatar' => 'files/fotos/eu.png', 'email' => ''];
            $_GESTOR['usuario-preferencias-cache'][9] = [];
            self::assertSame('https://h/files/fotos/eu.png', gestor_usuario_avatar($usuario)['url']);

            // Fallbacks: url-raiz-sem-lang, depois url-raiz.
            unset($_GESTOR['url-full-http-sem-lang']);
            $_GESTOR['url-raiz-sem-lang'] = '/raiz/';
            self::assertSame('/raiz/files/fotos/eu.png', gestor_usuario_avatar($usuario)['url']);
            unset($_GESTOR['url-raiz-sem-lang']);
            $_GESTOR['url-raiz'] = '/r2/';
            self::assertSame('/r2/files/fotos/eu.png', gestor_usuario_avatar($usuario)['url']);
        } finally {
            foreach ($salvo as $k => $v) {
                if ($v === null) { unset($_GESTOR[$k]); } else { $_GESTOR[$k] = $v[0]; }
            }
        }
    }

    public function testUrlDoArquivoCodificaSegmentos(): void
    {
        $r = gestor_usuario_avatar_resolver(['avatar' => 'files/minha foto (1).jpg'], false, '/', null);
        self::assertSame('/files/minha%20foto%20%281%29.jpg', $r['url']);
    }

    /** @return array<string, array{mixed}> */
    public static function caminhosInseguros(): array
    {
        return [
            'traversal' => ['../config.php.png'],
            'traversal meio' => ['files/../../etc/passwd.png'],
            'absoluto' => ['/etc/foto.png'],
            'windows' => ['C:\\foto.png'],
            'barra invertida' => ['files\\foto.png'],
            'http' => ['http://evil.test/a.png'],
            'protocolo relativo' => ['//evil.test/a.png'],
            'javascript' => ['javascript:alert(1)//a.png'],
            'data' => ['data:image/png;base64,AAAA.png'],
            'svg' => ['files/a.svg'],
            'php' => ['files/a.php'],
            'php disfarçado' => ['files/a.png.php'],
            'html' => ['files/a.html'],
            'oculto' => ['files/.htaccess.png'],
            'nulo' => ["files/a\0.png"],
            'query' => ['files/a.png?x=1'],
            'aspas' => ['files/a".png'],
            'vazio' => [''],
            'nao string' => [['files/a.png']],
        ];
    }

    #[DataProvider('caminhosInseguros')]
    public function testCaminhoInseguroNuncaViraUrl(mixed $caminho): void
    {
        self::assertNull(gestor_usuario_avatar_caminho_seguro($caminho));
        $r = gestor_usuario_avatar_resolver(['avatar' => $caminho, 'email' => ''], false, '/', null);
        self::assertSame('nenhum', $r['origem']);
    }

    public function testGestorUsuarioAvatarRespeitaPreferenciaDoDono(): void
    {
        global $_GESTOR;
        $usuario = ['id_usuarios' => 42, 'avatar' => null, 'email' => 'dono@exemplo.com'];

        // REQ-371: o Gravatar só aparece depois de confirmado pelo servidor.
        $_GESTOR['usuario-gravatar-cache'][42] = 'sim:' . hash('sha256', 'dono@exemplo.com') . ':' . (time() + 3600);
        $_GESTOR['usuario-preferencias-cache'][42] = [];
        self::assertSame('gravatar', gestor_usuario_avatar($usuario)['origem'], 'Gravatar ligado por padrão');

        $_GESTOR['usuario-preferencias-cache'][42] = ['avatar_usar_gravatar' => '0'];
        self::assertSame('nenhum', gestor_usuario_avatar($usuario)['origem']);
    }

    public function testAllowlistDeChavesEValores(): void
    {
        self::assertSame('1', usuario_preferencia_normalizar('editbar_ativa', '1'));
        self::assertSame('0', usuario_preferencia_normalizar('editbar_ativa', 0));
        self::assertSame('1', usuario_preferencia_normalizar('dashboard_widgets_primeiro', true));
        self::assertSame('full', usuario_preferencia_normalizar('admin_content_width', 'full'));
        self::assertSame('lousa', usuario_preferencia_normalizar('dashboard_widgets_modo', 'lousa'));
        self::assertNull(usuario_preferencia_normalizar('editbar_ativa', '2'));
        self::assertNull(usuario_preferencia_normalizar('admin_content_width', "full' OR 1=1 -- "));
        self::assertNull(usuario_preferencia_normalizar('dashboard_densidade', ['m']));
        self::assertNull(usuario_preferencia_normalizar('chave_inventada', '1'));
        self::assertNull(usuario_preferencia_normalizar('dashboard_widgets_layout', '[]'));

        // Gravação recusa fora da allowlist antes de qualquer acesso a banco.
        self::assertFalse(usuario_preferencia_salvar('chave_inventada', '1', 1));
        self::assertFalse(usuario_preferencia_salvar('editbar_ativa', 'talvez', 1));
        // Sem usuário na sessão também não grava.
        self::assertFalse(usuario_preferencia_salvar('editbar_ativa', '0'));
    }

    public function testObterUsaPadraoDoCatalogoEDescartaChaveDesconhecida(): void
    {
        global $_GESTOR;
        $_GESTOR['usuario-id'] = 9;
        $_GESTOR['usuario-preferencias-cache'][9] = ['ui_reduzir_animacoes' => '1'];

        self::assertSame('1', usuario_preferencia_obter('ui_reduzir_animacoes'));
        self::assertSame('1', usuario_preferencia_obter('editbar_ativa'));
        self::assertSame('normal', usuario_preferencia_obter('admin_content_width'));
        self::assertSame('x', usuario_preferencia_obter('chave_inventada', 'x'));
    }

    public function testEditbarDesligadaSomenteComZero(): void
    {
        global $_GESTOR;
        $_GESTOR['usuario-preferencias-cache'][5] = [];
        self::assertTrue(usuario_editbar_ativa(5));
        $_GESTOR['usuario-preferencias-cache'][5] = ['editbar_ativa' => '0'];
        self::assertFalse(usuario_editbar_ativa(5));
        $_GESTOR['usuario-preferencias-cache'][5] = ['editbar_ativa' => '1'];
        self::assertTrue(usuario_editbar_ativa(5));
    }

    public function testGateDaEditbarConsultaAPreferencia(): void
    {
        $gestor = self::ler('gestor/gestor.php');
        $inicio = strpos($gestor, 'function gestor_dashboard_toolbar_ativo(');
        self::assertNotFalse($inicio);
        $fim = strpos($gestor, "\$_GESTOR['dashboard-toolbar-ativo'] = \$ativo;", (int) $inicio);
        $corpo = substr($gestor, (int) $inicio, (int) $fim - (int) $inicio);
        self::assertStringContainsString("!usuario_editbar_ativa()", $corpo);
        // O iframe e o dashboard.toolbar.js só saem depois do gate (mesma função cacheada).
        $injecao = substr($gestor, (int) strpos($gestor, 'function gestor_dashboard_toolbar($params'));
        self::assertLessThan(strpos($injecao, 'c2f-site-toolbar'), strpos($injecao, 'if(!gestor_dashboard_toolbar_ativo()) return;'));
        self::assertLessThan(strpos($injecao, "'tipo' => 'toolbar'"), strpos($injecao, 'if(!gestor_dashboard_toolbar_ativo()) return;'));
    }

    public function testMovimentoReduzidoMarcaSoATagHtml(): void
    {
        self::assertSame('<!DOCTYPE html><html data-c2f-reduced-motion="1" lang="pt-br"><body></body></html>',
            gestor_html_movimento_reduzido_aplicar('<!DOCTYPE html><html lang="pt-br"><body></body></html>'));
        $ja = '<html data-c2f-reduced-motion="1"><body></body></html>';
        self::assertSame($ja, gestor_html_movimento_reduzido_aplicar($ja));
        // Texto no corpo não impede a marcação.
        self::assertStringStartsWith('<html data-c2f-reduced-motion="1">',
            gestor_html_movimento_reduzido_aplicar('<html><body>data-c2f-reduced-motion</body></html>'));
        self::assertStringContainsString('gestor_pagina_movimento_reduzido();', self::ler('gestor/gestor.php'));
    }

    public function testGestorUsuarioSoLeAColunaAvatarDepoisDeConferir(): void
    {
        $gestor = self::ler('gestor/gestor.php');
        $inicio = (int) strpos($gestor, 'function gestor_usuario(){');
        $corpo = substr($gestor, $inicio, 3000);
        self::assertStringContainsString('gestor_usuario_avatar_coluna_existe()', $corpo);
        self::assertStringContainsString("if(\$temAvatar) \$camposUsuario[] = 'avatar';", $corpo);
        self::assertStringContainsString("'avatar_origem' => 'nenhum'", $corpo, 'delegado distribuído mantém o contrato');
    }

    public function testMigrationIdempotente(): void
    {
        $arquivos = glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_add_avatar_to_usuarios.php');
        self::assertCount(1, $arquivos);
        $codigo = (string) file_get_contents($arquivos[0]);
        self::assertStringContainsString("if (!\$table->hasColumn('avatar'))", $codigo);
        self::assertStringContainsString("'limit' => 512", $codigo);
        self::assertStringContainsString("'null' => true", $codigo);
    }

    // ===== Envio direto (GD)

    public function testUploadRecusaArquivoFalsoSvgEPhp(): void
    {
        $destino = $this->dir . '/avatares';
        $casos = [
            'falso.jpg' => 'isto não é uma imagem',
            'foto.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            'shell.php' => '<?php system($_GET["c"]); ?>',
            'pagina.html' => '<html><body>oi</body></html>',
            'gif-com-php.jpg' => "GIF89a<?php echo 1; ?>",
        ];
        foreach ($casos as $nome => $conteudo) {
            $tmp = $this->dir . '/' . $nome;
            file_put_contents($tmp, $conteudo);
            $erro = null;
            self::assertFalse(usuario_avatar_upload_processar($tmp, $destino, $erro), $nome);
            self::assertSame('tipo', $erro, $nome);
        }
        self::assertFalse(usuario_avatar_upload_processar($this->dir . '/inexistente.png', $destino, $erro));
        self::assertDirectoryDoesNotExist($destino, 'nada é gravado quando a validação falha');
    }

    public function testUploadRecusaVazioEAcimaDoLimite(): void
    {
        $vazio = $this->dir . '/vazio.png';
        touch($vazio);
        $erro = null;
        self::assertFalse(usuario_avatar_upload_processar($vazio, $this->dir . '/avatares', $erro));
        self::assertSame('tamanho', $erro);

        $grande = $this->dir . '/grande.png';
        file_put_contents($grande, str_repeat('A', usuario_avatar_upload_limite_bytes() + 1));
        self::assertFalse(usuario_avatar_upload_processar($grande, $this->dir . '/avatares', $erro));
        self::assertSame('tamanho', $erro);
    }

    public function testUploadReencodaImagemRealEmQuadrado320(): void
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng') || !function_exists('imagecreatefrompng')) {
            self::markTestSkipped('GD sem PNG neste PHP (Windows local); roda no ssh lab.');
        }
        $origem = imagecreatetruecolor(640, 400);
        imagefill($origem, 0, 0, imagecolorallocate($origem, 200, 30, 30));
        $tmp = $this->dir . '/foto.png';
        imagepng($origem, $tmp);

        $erro = null;
        $nome = usuario_avatar_upload_processar($tmp, $this->dir . '/avatares', $erro);
        self::assertIsString($nome, (string) $erro);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.(webp|jpg|png)$/', $nome);
        self::assertTrue(usuario_avatar_envio_proprio('avatares/' . $nome));
        $info = getimagesize($this->dir . '/avatares/' . $nome);
        self::assertSame([320, 320], [$info[0], $info[1]]);
        self::assertSame([$nome], array_values(array_diff(scandir($this->dir . '/avatares'), ['.', '..'])), 'sem temporário sobrando');
    }

    public function testSoEnvioProprioEApagavel(): void
    {
        self::assertTrue(usuario_avatar_envio_proprio('avatares/' . str_repeat('a', 32) . '.webp'));
        self::assertFalse(usuario_avatar_envio_proprio('files/fotos/eu.png'));
        self::assertFalse(usuario_avatar_envio_proprio('avatares/../files/' . str_repeat('a', 32) . '.webp'));
        self::assertFalse(usuario_avatar_envio_proprio('avatares/' . str_repeat('a', 32) . '.php'));
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class Req342ConfigProjetoTest extends TestCase
{
    #[TestWith([true, 'projeto'])]
    #[TestWith([false, 'overlay'])]
    public function testBootstrapCarregaOverlayAntesDoProjetoEFuncionaSemProjeto(bool $comProjeto, string $camada): void
    {
        $source = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/config.php');
        $start = strpos($source, '// REQ-342:');
        $end = strpos($source, '// req-113:', $start);
        $root = sys_get_temp_dir() . '/c2f-config-' . bin2hex(random_bytes(8)) . '/';
        mkdir($root);
        try {
            file_put_contents($root . 'config-project-distributed.php', '<?php $_GESTOR["camada"] = "overlay"; $_GESTOR["biblioteca"] = "ecommerce";');
            if ($comProjeto) file_put_contents($root . 'config-project.php', '<?php $_GESTOR["camada"] = "projeto";');
            $bootstrap = static function (string $dir, string $code): array {
                $_GESTOR = ['ROOT_PATH' => $dir];
                eval($code);
                return $_GESTOR;
            };
            $config = $bootstrap($root, substr($source, $start, $end - $start));
            self::assertSame($camada, $config['camada']);
            self::assertSame('ecommerce', $config['biblioteca']);
        } finally {
            foreach (glob($root . '*.php') as $file) unlink($file);
            rmdir($root);
        }
    }

    public function testLayoutPublicoRespeitaAOrigemDaPaginaEAsEdicoesDoUsuario(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido-protocolo.php';
        $source = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        self::assertSame(1, preg_match('/function gestor_roteador_layout_publico_projeto\(.*?\r?\n}\r?\n/s', $source, $match));
        if (!function_exists('gestor_roteador_layout_publico_projeto')) eval($match[0]);
        $root = sys_get_temp_dir() . '/c2f-layout-' . bin2hex(random_bytes(8)) . '/';
        mkdir($root . 'checkout', 0700, true);
        $gestor = $GLOBALS['_GESTOR'];
        try {
            $manifesto = $root . 'checkout/checkout.json';
            file_put_contents($manifesto, '{"scope":"distributed-execution","panel":false}');
            $GLOBALS['_GESTOR']['modulos-path'] = $root;
            $GLOBALS['_GESTOR']['project-public-layout'] = 'photon-public';
            $pagina = ['modulo' => 'checkout', 'layout_id' => 'layout-pagina-simples', 'sem_permissao' => '1'];
            self::assertSame('photon-public', gestor_roteador_layout_publico_projeto($pagina));
            self::assertSame('photon-public', gestor_roteador_layout_publico_projeto(['sem_permissao' => '0'] + $pagina));
            self::assertSame('', gestor_roteador_layout_publico_projeto(['user_modified' => '1'] + $pagina));
            self::assertSame('', gestor_roteador_layout_publico_projeto(['layout_id' => 'layout-administrativo-tailwind'] + $pagina));
            file_put_contents($manifesto, '{"scope":"distributed-execution","panel":true}');
            self::assertSame('', gestor_roteador_layout_publico_projeto(['sem_permissao' => '0'] + $pagina));
            file_put_contents($manifesto, '{}');
            self::assertSame('', gestor_roteador_layout_publico_projeto($pagina));
            unset($GLOBALS['_GESTOR']['project-public-layout']);
            self::assertSame('', gestor_roteador_layout_publico_projeto($pagina));
        } finally {
            $GLOBALS['_GESTOR'] = $gestor;
            unlink($root . 'checkout/checkout.json');
            rmdir($root . 'checkout');
            rmdir($root);
        }
    }
}

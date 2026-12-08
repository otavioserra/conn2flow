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
}

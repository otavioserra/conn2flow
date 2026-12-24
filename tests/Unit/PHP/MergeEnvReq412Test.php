<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-412 / BATCH-422: o atualizador acrescenta chaves ao `.env` pela mesma trava do painel. Raiz falsa e processo
 * separado, como em `Req354AtualizacoesTlsTest`.
 */
#[RunTestsInSeparateProcesses]
final class MergeEnvReq412Test extends TestCase
{
    private string $base = '';
    private string $env = '';
    private string $modelo = '';

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-merge-' . uniqid() . DIRECTORY_SEPARATOR;
        mkdir($this->base, 0777, true);
        $this->env = $this->base . '.env';
        $this->modelo = $this->base . 'modelo.env';
        global $_GESTOR;
        $_GESTOR = ['ROOT_PATH' => $this->base, 'AUTH_PATH_SERVER' => $this->base];
        if (!defined('ATUALIZACOES_SISTEMA_SEM_EXECUCAO')) define('ATUALIZACOES_SISTEMA_SEM_EXECUCAO', true);
        require_once CONN2FLOW_ROOT . '/gestor/vendor/autoload.php';
        require_once CONN2FLOW_ROOT . '/gestor/controladores/atualizacoes/atualizacoes-sistema.php';
        require_once CONN2FLOW_ROOT . '/gestor/bibliotecas/administracao-vinculo.php';
        file_put_contents($this->modelo, "A=modelo\nNOVA=\"do modelo\"\nLANGUAGE_DEFAULT=LANG\n");
    }

    protected function tearDown(): void
    {
        if ($this->base === '' || !is_dir($this->base)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($this->base);
    }

    private function mesclar(bool $dry = false): array
    {
        $contexto = [];
        mergeEnv($this->env, $this->modelo, $contexto, $dry);

        return $contexto['env_merge'];
    }

    public function testAcrescentaSoOAusenteEMantemOResto(): void
    {
        file_put_contents($this->env, "# meu\r\nA=meu\r\nVELHA=1");
        self::assertSame(['added' => ['NOVA', 'LANGUAGE_DEFAULT'], 'deprecated' => ['VELHA']], $this->mesclar(true));
        self::assertSame("# meu\r\nA=meu\r\nVELHA=1", file_get_contents($this->env), 'simulação não escreve');
        self::assertFileDoesNotExist($this->env . '.lock');
        self::assertSame(['NOVA', 'LANGUAGE_DEFAULT'], $this->mesclar()['added']);
        self::assertStringStartsWith("# meu\r\nA=meu\r\nVELHA=1\n", file_get_contents($this->env));
        self::assertSame(['A' => 'meu', 'VELHA' => '1', 'NOVA' => 'do modelo', 'LANGUAGE_DEFAULT' => 'pt-br'], Dotenv\Dotenv::parse(file_get_contents($this->env)));
        $depois = file_get_contents($this->env);
        self::assertSame([], $this->mesclar()['added']);
        self::assertSame($depois, file_get_contents($this->env));
        self::assertSame([], glob($this->base . '.env-*'), 'sem temporário esquecido');
    }

    /** REQ-382: instalação nova não ganha a seção PayPal global; na atualização, a antiga continua como estava. */
    public function testSecaoPaypalGlobalNaoEntraNemSai(): void
    {
        copy(CONN2FLOW_ROOT . '/gestor/autenticacoes.exemplo/dominio/.env', $this->modelo);
        self::assertDoesNotMatchRegularExpression('/paypal/i', (string)file_get_contents($this->modelo));
        file_put_contents($this->env, "SITE_NAME=Nova\n");
        self::assertSame([], preg_grep('/^PAYPAL_/', $this->mesclar()['added']));

        $antigo = "PAYPAL_DEFAULT=padrao\nPAYPAL_CLIENT_ID=cliente\nPAYPAL_SECRET=\"seg redo\"\nPAYPAL_MODE=live\nPAYPAL_WEBHOOK_ID=wh\n";
        file_put_contents($this->env, $antigo);
        $resultado = $this->mesclar();
        self::assertSame(['PAYPAL_DEFAULT', 'PAYPAL_CLIENT_ID', 'PAYPAL_SECRET', 'PAYPAL_MODE', 'PAYPAL_WEBHOOK_ID'], $resultado['deprecated'], 'só anotadas');
        self::assertStringStartsWith($antigo, (string)file_get_contents($this->env));
        self::assertStringNotContainsStringIgnoringCase('paypal', substr((string)file_get_contents($this->env), strlen($antigo)));
    }

    /** REQ-377: a atualização acrescenta a exigência desligada e não mexe na de quem já ligou. */
    public function testAtualizacaoNaoLigaOSegundoFatorDosAdministradores(): void
    {
        copy(CONN2FLOW_ROOT . '/gestor/autenticacoes.exemplo/dominio/.env', $this->modelo);
        file_put_contents($this->env, "SITE_NAME=Antiga\n");
        self::assertContains('AUTH_2FA_ADMIN_REQUIRED', $this->mesclar()['added']);
        self::assertFalse(two_factor_politica_admin(Dotenv\Dotenv::parse((string)file_get_contents($this->env))));

        file_put_contents($this->env, "AUTH_2FA_ADMIN_REQUIRED=true\n");
        self::assertNotContains('AUTH_2FA_ADMIN_REQUIRED', $this->mesclar()['added']);
        self::assertSame('true', Dotenv\Dotenv::parse((string)file_get_contents($this->env))['AUTH_2FA_ADMIN_REQUIRED']);
    }

    /** Escrita que o Dotenv aceita e o atualizador não reconhecia: o valor do modelo passava a valer. */
    public function testChaveEscritaDeOutraFormaNaoEDuplicada(): void
    {
        file_put_contents($this->env, "A =meu\n  NOVA = \"minha\"\nLANGUAGE_DEFAULT=en\n");
        self::assertSame([], $this->mesclar()['added']);
        self::assertSame(['A' => 'meu', 'NOVA' => 'minha', 'LANGUAGE_DEFAULT' => 'en'], Dotenv\Dotenv::parse(file_get_contents($this->env)));
    }

    /** `export CHAVE=` e `'CHAVE'=` também são chaves para o Dotenv. */
    public function testChaveComExportOuAspasNaoEDuplicada(): void
    {
        file_put_contents($this->env, "'A'=meu\nexport NOVA=minha\n\"LANGUAGE_DEFAULT\"=en\n");
        self::assertSame(['A' => 'meu', 'NOVA' => 'minha', 'LANGUAGE_DEFAULT' => 'en'], Dotenv\Dotenv::parse(file_get_contents($this->env)));
        self::assertSame(['added' => [], 'deprecated' => []], $this->mesclar());
    }

    public function testLinkSimbolicoContinuaLink(): void
    {
        mkdir($this->base . 'fora');
        $destino = $this->base . 'fora' . DIRECTORY_SEPARATOR . 'real.env';
        file_put_contents($destino, "A=meu\n");
        if (!@symlink($destino, $this->env)) self::markTestSkipped('este sistema não deixa criar link simbólico');
        self::assertSame(['NOVA', 'LANGUAGE_DEFAULT'], $this->mesclar()['added']);
        clearstatcache();
        self::assertTrue(is_link($this->env));
        self::assertSame('do modelo', Dotenv\Dotenv::parse(file_get_contents($destino))['NOVA']);
        self::assertSame([], glob($this->base . '{,fora/}.env-*', GLOB_BRACE));
    }

    /** O painel grava a mesma chave enquanto o atualizador espera a trava: vale a do painel. */
    public function testEsperaATravaENaoSobrepoeGravacaoSimultanea(): void
    {
        file_put_contents($this->env, "A=meu\n");
        $pronto = $this->base . 'pronto';
        $php = '$t=fopen($argv[1].".lock","c");flock($t,LOCK_EX);touch($argv[2]);usleep(1500000);file_put_contents($argv[1],"A=meu\nNOVA=do-painel\n");flock($t,LOCK_UN);';
        $painel = proc_open([PHP_BINARY, '-n', '-r', $php, $this->env, $pronto], [], $canos);
        for ($i = 0; $i < 200 && !file_exists($pronto); $i++) {
            usleep(20000);
            clearstatcache();
        }
        self::assertFileExists($pronto);
        self::assertSame(['LANGUAGE_DEFAULT'], $this->mesclar()['added']);
        proc_close($painel);
        self::assertSame(['A' => 'meu', 'NOVA' => 'do-painel', 'LANGUAGE_DEFAULT' => 'pt-br'], Dotenv\Dotenv::parse(file_get_contents($this->env)));
    }

    public function testFalhaNaoContaComoAcrescentada(): void
    {
        file_put_contents($this->env, "A=meu\n");
        mkdir($this->env . '.lock');
        self::assertSame([], $this->mesclar()['added']);
        self::assertSame("A=meu\n", file_get_contents($this->env));
    }
}

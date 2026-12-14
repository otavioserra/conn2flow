<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-353 / BATCH-363 — C-EXEC-001: usuário e host do disparo de cron por SSH não podem virar
 * opção do `ssh` (`-oProxyCommand=…`).
 */
final class Req353ModulosAExecTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'bibliotecas' . DIRECTORY_SEPARATOR . 'cron.php';
        // NUNCA `admin-cron.php`: termina em `admin_cron_start()`.
        require_once CONN2FLOW_GESTOR_ROOT . DIRECTORY_SEPARATOR . 'modulos' . DIRECTORY_SEPARATOR . 'admin-cron'
            . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'admin-cron-dispatch.php';
    }

    private function comConfig(array $config, callable $caso): void
    {
        global $_GESTOR;

        $original = $_GESTOR['config'] ?? null;
        $_GESTOR['config'] = $config;
        try {
            $caso();
        } finally {
            if ($original === null) unset($_GESTOR['config']); else $_GESTOR['config'] = $original;
        }
    }

    public function testUsuarioComoOpcaoDoSshEhRecusado(): void
    {
        foreach (['-oProxyCommand=touch /tmp/x', '-l root', 'ot avio', "ot\navio", 'a;b', '1root', str_repeat('a', 33)] as $usuario) {
            $this->comConfig(['cron_dispatch_ssh_host' => '127.0.0.1', 'cron_dispatch_ssh_user' => $usuario], function () use ($usuario) {
                self::assertSame('', admin_cron_disparo_ssh_montar(), 'Usuário inválido: ' . json_encode($usuario));
                self::assertSame('', admin_cron_disparo_montar_linha('ssh', 'CMD'));
            });
        }
    }

    public function testHostComecandoComHifenEhRecusado(): void
    {
        $this->comConfig(['cron_dispatch_ssh_host' => '-oProxyCommand=x'], function () {
            self::assertSame('', admin_cron_disparo_ssh_montar());
        });
    }

    public function testUsuarioEHostLegitimosContinuamMontando(): void
    {
        foreach (['otavio', 'deploy_user', 'admin.web', 'www-data', '_svc'] as $usuario) {
            $this->comConfig(['cron_dispatch_ssh_host' => 'lab.local', 'cron_dispatch_ssh_user' => $usuario], function () use ($usuario) {
                self::assertStringContainsString($usuario . '@lab.local', admin_cron_disparo_ssh_montar());
            });
        }
        $this->comConfig(['cron_dispatch_ssh_host' => '10.0.0.9'], function () {
            $linha = admin_cron_disparo_montar_linha('ssh', 'CMD');
            // `escapeshellarg` usa aspas simples no Linux e duplas no Windows.
            self::assertMatchesRegularExpression('/[\'"]10\.0\.0\.9[\'"] -f /', $linha, 'O -f continua depois do destino.');
        });
    }
}

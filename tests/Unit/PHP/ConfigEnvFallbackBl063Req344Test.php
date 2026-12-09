<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * BL-063 / REQ-344 — o CLI por SSH carregava o `.env` de uma pasta de teste `*.invalid`.
 *
 * snapphoton.local, 09/12: `updates-manager-database.sh` rodava o PHP sem `SERVER_NAME`, o `config.php`
 * caía no fallback de `autenticacoes/` e a primeira pasta em ordem alfabética (`req331-browser.invalid`,
 * sem `DB_*`) vencia; o banco respondia `Access denied for user ''@'localhost'`.
 */
final class ConfigEnvFallbackBl063Req344Test extends TestCase
{
    private string $dir;

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/config-env.php';
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/c2f-bl063-' . uniqid();
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (!isset($this->dir) || !is_dir($this->dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($this->dir);
    }

    private function pasta(string $nome, ?string $env): string
    {
        $p = $this->dir . '/' . $nome;
        mkdir($p, 0777, true);
        if ($env !== null) {
            file_put_contents($p . '/.env', $env);
        }
        return $p;
    }

    /** @return string[] nomes das pastas na ordem devolvida */
    private function nomes(array $candidatos): array
    {
        return array_map(static fn(string $p): string => basename(rtrim($p, '/')), $candidatos);
    }

    public function testCenarioDoLabPriorizaAPastaComBancoEIgnoraInvalid(): void
    {
        // Mesma ordem alfabética do Lab: as pastas de teste vêm antes da do domínio.
        $dirs = [
            $this->pasta('req330-local-probe.invalid', "DB_DATABASE=probe\n"),
            $this->pasta('req331-browser.invalid', "APP_ENV=testing\n"),
            $this->pasta('req333-demo.invalid', "DB_DATABASE=demo\r\nDB_USER=x\r\n"),
            $this->pasta('sem-env', null),
            $this->pasta('snapphoton.local', "DB_HOST=localhost\nDB_DATABASE=snapphoton_db\n"),
        ];

        $candidatos = gestor_config_env_candidatos($dirs);

        self::assertSame(['snapphoton.local', 'sem-env'], $this->nomes($candidatos));
        foreach ($candidatos as $c) {
            self::assertStringEndsWith('/', $c);
        }
    }

    public function testPastaInvalidNuncaEhCandidataMesmoSendoAUnica(): void
    {
        self::assertSame([], gestor_config_env_candidatos([
            $this->pasta('REQ332-Host-Fixture.INVALID', "DB_DATABASE=fixture\n"),
        ]));
    }

    public function testSemPastaComBancoPreservaAOrdemOriginal(): void
    {
        $dirs = [
            $this->pasta('b.local', "APP_ENV=x\n"),
            $this->pasta('a.local', "APP_ENV=y\n"),
        ];

        self::assertSame(['b.local', 'a.local'], $this->nomes(gestor_config_env_candidatos($dirs)));
    }

    public function testDuplicatasEBarraFinalSaoNormalizadas(): void
    {
        $p = $this->pasta('site.local', "DB_DATABASE=site\n");

        self::assertSame([$p . '/'], gestor_config_env_candidatos([$p, $p . '/']));
    }

    /** @return array<string, array{string, bool}> */
    public static function envs(): array
    {
        return [
            'simples' => ["DB_DATABASE=c2f\n", true],
            'aspas' => ["DB_DATABASE=\"c2f\"\n", true],
            'export e espaços' => ["  export DB_DATABASE = c2f\n", true],
            'CRLF' => ["APP=1\r\nDB_DATABASE=c2f\r\n", true],
            'vazio' => ["DB_DATABASE=\n", false],
            'vazio CRLF' => ["DB_DATABASE=\r\nDB_USER=x\r\n", false],
            'aspas vazias' => ["DB_DATABASE=\"\"\n", false],
            'apóstrofos vazios' => ["DB_DATABASE=''\n", false],
            'só comentário' => ["DB_DATABASE= # preencher\n", false],
            'linha comentada' => ["# DB_DATABASE=c2f\n", false],
            'outra chave' => ["TEST_DB_DATABASE=c2f\n", false],
            'ausente' => ["APP_ENV=prod\n", false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('envs')]
    public function testDeteccaoDeDbDatabase(string $conteudo, bool $esperado): void
    {
        $p = $this->pasta('x', $conteudo);

        self::assertSame($esperado, gestor_config_env_tem_banco($p . '/.env'));
    }

    public function testArquivoInexistenteNaoTemBanco(): void
    {
        self::assertFalse(gestor_config_env_tem_banco($this->dir . '/nao-existe/.env'));
    }

    public function testConfigPhpUsaOFallbackNovo(): void
    {
        $config = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/config.php');

        self::assertStringContainsString("require_once __DIR__ . '/bibliotecas/config-env.php';", $config);
        self::assertStringContainsString('$candidates = gestor_config_env_candidatos($dirs);', $config);
        // A pasta do domínio continua tendo precedência sobre qualquer fallback.
        $posDominio = strpos($config, "if (is_dir(\$domainBase) && file_exists(\$domainBase . '.env'))");
        self::assertIsInt($posDominio);
        self::assertLessThan(strpos($config, 'gestor_config_env_candidatos'), $posDominio);
    }

    // ===================== Runner SSH exporta SERVER_NAME =====================

    /** Resolve o transporte e mostra o comando remoto que o ssh receberia (sem rede). */
    private function comandoRemoto(array $projeto): string
    {
        if (DIRECTORY_SEPARATOR !== '/' || trim((string)shell_exec('command -v bash')) === '' || trim((string)shell_exec('command -v jq')) === '') {
            self::markTestSkipped('precisa de bash e jq');
        }
        $env = $this->dir . '/environment.json';
        file_put_contents($env, json_encode(['devProjects' => ['p' => $projeto + [
            'deploy_mode' => 'ssh', 'ssh_host' => 'servidor', 'ssh_user' => 'deploy',
            'ssh_target_path' => '/home/site/web/site/conn2flow-gestor',
        ]]]));
        $lib = CONN2FLOW_ROOT . '/ai-workspace/en/scripts/lib/project-transport.sh';
        $script = 'pt_error(){ echo "ERRO $*"; }; source ' . escapeshellarg($lib)
            . ' && project_transport_resolve ' . escapeshellarg($env) . ' p'
            . ' && PT_SSH_BIN=pt_fake_ssh && pt_fake_ssh(){ printf "%s\n" "${@: -1}"; }'
            . ' && project_transport_remote_exec php controladores/atualizacoes/atualizacoes-banco-de-dados.php --debug';
        return (string)shell_exec('bash -c ' . escapeshellarg($script) . ' 2>&1');
    }

    public function testRunnerSshExportaOHostDaUrl(): void
    {
        $cmd = $this->comandoRemoto(['url' => 'https://snapphoton.local/']);

        self::assertStringContainsString(
            'cd /home/site/web/site/conn2flow-gestor && SERVER_NAME=snapphoton.local php controladores/atualizacoes/atualizacoes-banco-de-dados.php --debug',
            $cmd
        );
    }

    public function testPortaCaminhoEMaiusculasSaemDoHost(): void
    {
        $cmd = $this->comandoRemoto(['url' => 'https://C2F-Teste.local:8443/painel/?x=1']);

        self::assertStringContainsString('SERVER_NAME=c2f-teste.local php ', $cmd);
    }

    public function testSudoMantemOServerNameDentroDoShell(): void
    {
        $cmd = $this->comandoRemoto(['url' => 'https://beta.conn2flow.com/', 'ssh_run_as' => 'beta']);

        // Dentro do `sh -c` o comando vai escapado por `printf %q` (espaço vira `\ `).
        self::assertMatchesRegularExpression('/^sudo -u beta sh -c .*SERVER_NAME=beta\.conn2flow\.com\\\\ php\\\\ /m', $cmd);
    }

    public function testComandoRemotoEntregaOServerNameAoProcesso(): void
    {
        // Executa localmente a linha que o ssh receberia, trocando o PHP por `printenv`.
        $env = $this->dir . '/environment.json';
        $raiz = $this->dir . '/gestor';
        mkdir($raiz);
        $this->comandoRemoto(['url' => 'https://snapphoton.local/']); // valida bash/jq ou pula
        file_put_contents($env, json_encode(['devProjects' => ['p' => [
            'deploy_mode' => 'ssh', 'ssh_host' => 'servidor', 'ssh_user' => 'deploy',
            'ssh_target_path' => $raiz, 'url' => 'https://snapphoton.local/',
        ]]]));
        $lib = CONN2FLOW_ROOT . '/ai-workspace/en/scripts/lib/project-transport.sh';
        $script = 'pt_error(){ echo "ERRO $*"; }; source ' . escapeshellarg($lib)
            . ' && project_transport_resolve ' . escapeshellarg($env) . ' p'
            . ' && PT_SSH_BIN=pt_fake_ssh && pt_fake_ssh(){ env -u SERVER_NAME sh -c "${@: -1}"; }'
            . ' && project_transport_remote_exec printenv SERVER_NAME';

        self::assertSame('snapphoton.local', trim((string)shell_exec('bash -c ' . escapeshellarg($script) . ' 2>&1')));
    }

    public function testSemUrlOuUrlSuspeitaNaoExporta(): void
    {
        self::assertStringNotContainsString('SERVER_NAME=', $this->comandoRemoto([]));
        self::assertStringNotContainsString('SERVER_NAME=', $this->comandoRemoto(['url' => 'https://a;rm -rf x/']));
    }
}

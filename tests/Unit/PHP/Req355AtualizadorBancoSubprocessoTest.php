<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-355 / BATCH-365 — partição 4A.
 *
 * BL-066: no atualizador CLI a etapa de banco (`atualizacoes-banco-de-dados.php`) roda SEMPRE num processo
 * PHP novo, que carrega só a versão recém-instalada. Suspeita 6 da REQ-351: `wait_timeout` longo também na
 * via CLI. Correção 1 do diagnóstico: stdout/stderr do filho lidos sem bloqueio.
 *
 * Processo separado: o atualizador fixa `$BASE_PATH` global no primeiro include (mesmo padrão da REQ-354).
 */
#[RunTestsInSeparateProcesses]
final class Req355AtualizadorBancoSubprocessoTest extends TestCase
{
    private static string $base = '';

    protected function setUp(): void
    {
        self::$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-req355-' . uniqid() . DIRECTORY_SEPARATOR;
        mkdir(self::$base, 0777, true);
        global $_GESTOR;
        $_GESTOR = is_array($_GESTOR ?? null) ? $_GESTOR : [];
        $_GESTOR['ROOT_PATH'] = self::$base;
        if (!defined('ATUALIZACOES_SISTEMA_SEM_EXECUCAO')) define('ATUALIZACOES_SISTEMA_SEM_EXECUCAO', true);
        require_once CONN2FLOW_ROOT . '/gestor/controladores/atualizacoes/atualizacoes-sistema.php';
    }

    protected function tearDown(): void
    {
        if (self::$base === '' || !is_dir(self::$base)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir(self::$base);
    }

    public function testComandoDoSubprocessoEhListaSemShellESemSenha(): void
    {
        global $_BANCO;
        $_BANCO = ['host' => 'db', 'nome' => 'c2f', 'usuario' => 'u', 'senha' => 'senha-sintetica'];
        $cmd = atualizacoes_banco_subprocesso_comando('/usr/bin/php', '/srv/g/controladores/atualizacoes/atualizacoes-banco-de-dados.php', [
            'domain' => 'site.test', 'debug' => true, 'log-diff' => true, 'dry-run' => false,
            'tables' => 'paginas; rm -rf / $(id)', 'orphans-mode' => 'log', 'confirmar-retirada' => '1', 'force-all' => true,
        ], '/srv/g/temp/dados core/');

        self::assertSame([
            '/usr/bin/php',
            '/srv/g/controladores/atualizacoes/atualizacoes-banco-de-dados.php',
            '--env-dir=site.test',
            '--debug', '--force-all', '--log-diff', '--confirmar-retirada',
            '--tables=paginas; rm -rf / $(id)',
            '--orphans-mode=log',
            '--data-dir=/srv/g/temp/dados core/',
        ], $cmd, 'cada valor é UM argumento (proc_open com array, sem shell)');
        self::assertStringNotContainsString('senha-sintetica', implode(' ', $cmd), 'a senha do banco não vai na linha de comando');
    }

    /** Mesma precedência do pai (`atualizacoes_cli_carregar_config`): `--domain`, depois `--env-dir`. */
    public function testDominioTemPrecedenciaComoNoPaiEPadraoLocalhost(): void
    {
        self::assertSame('--env-dir=d', atualizacoes_banco_subprocesso_comando('php', 's.php', ['env-dir' => 'pasta', 'domain' => 'd'])[2]);
        self::assertSame('--env-dir=pasta', atualizacoes_banco_subprocesso_comando('php', 's.php', ['env-dir' => 'pasta'])[2]);
        $f = (string)file_get_contents(CONN2FLOW_ROOT . '/gestor/controladores/atualizacoes/atualizacoes-sistema.php');
        self::assertStringContainsString("\$dominio = (string)(\$opts['domain'] ?? (\$opts['env-dir'] ?? ''));", $f);
        self::assertSame('--env-dir=localhost', atualizacoes_banco_subprocesso_comando('php', 's.php', [])[2]);
        self::assertSame('--env-dir=localhost', atualizacoes_banco_subprocesso_comando('php', 's.php', ['domain' => true])[2]);
        self::assertNotContains('--tables=1', atualizacoes_banco_subprocesso_comando('php', 's.php', ['tables' => true]));
    }

    /**
     * O cenário do BL-066: o processo do atualizador já tem uma função carregada que o script novo também
     * declara. Inline, o `require` daria "Cannot redeclare"; no subprocesso o script novo roda inteiro, com o
     * ambiente (`SERVER_NAME`) e os argumentos chegando intactos.
     */
    public function testEtapaDeBancoRodaEmProcessoNovo(): void
    {
        $script = self::$base . 'banco-falso.php';
        file_put_contents($script, '<?php
function logAtualizacao() {}
fwrite(STDOUT, "linha-ok " . implode("|", array_slice($argv, 1)) . "\n");
fwrite(STDERR, "aviso-servidor " . getenv("SERVER_NAME") . "\n");
exit(in_array("--dry-run", $argv, true) ? 3 : 0);
');
        atualizacoes_banco_subprocesso($script, ['domain' => 'exemplo.test', 'tables' => 'a;b'], null);

        global $LOG_FILE;
        $log = (string)file_get_contents($LOG_FILE);
        self::assertStringContainsString('subprocesso PHP isolado', $log);
        self::assertStringContainsString('[BANCO] linha-ok --env-dir=exemplo.test|--tables=a;b', $log);
        self::assertStringContainsString('[BANCO][stderr] aviso-servidor exemplo.test', $log);
        self::assertStringContainsString('Banco: concluído (subprocesso)', $log);
    }

    public function testFalhaDoSubprocessoViraExcecaoDaEtapa(): void
    {
        $script = self::$base . 'banco-falha.php';
        file_put_contents($script, '<?php exit(in_array("--dry-run", $argv, true) ? 3 : 0);');
        $this->expectException(DatabaseUpdateException::class);
        $this->expectExceptionMessage('exit=3');
        atualizacoes_banco_subprocesso($script, ['dry-run' => true], null);
    }

    public function testCliUsaSubprocessoEWaitTimeoutLongo(): void
    {
        $f = (string)file_get_contents(CONN2FLOW_ROOT . '/gestor/controladores/atualizacoes/atualizacoes-sistema.php');
        $etapa = substr($f, (int)strpos($f, 'function executarAtualizacaoBanco(array $opts): void {'), 900);
        self::assertMatchesRegularExpression("/if \\(PHP_SAPI === 'cli'\\) \\{\\s*atualizacoes_banco_subprocesso\\(/", $etapa);

        $main = substr($f, (int)strpos($f, 'function main_update_executar(array $argv): int {'), 700);
        self::assertMatchesRegularExpression("/atualizacoes_cli_carregar_config\\(\\\$opts\\);.*if\\(PHP_SAPI === 'cli'\\) atualizacoes_banco_sessao_longa\\(\\);/s", $main);
    }

    /** O script de banco, chamado sozinho, aplica `--data-dir` e carrega a configuração por `--env-dir`. */
    public function testScriptDeBancoStandaloneAceitaDataDirEEnvDir(): void
    {
        $f = (string)file_get_contents(CONN2FLOW_ROOT . '/gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php');
        $fim = substr($f, (int)strrpos($f, '$CLI_OPTS = parseArgs($argv);'));
        self::assertStringContainsString("\$DB_DATA_DIR = rtrim(\$CLI_OPTS['data-dir']", $fim);
        self::assertStringContainsString("require_once \$BASE_PATH_DB . 'config.php';", $fim);
        self::assertLessThan(strpos($fim, 'exit(main());'), strpos($fim, "require_once \$BASE_PATH_DB . 'config.php';"));
    }

    /**
     * O script de banco REAL, sem `.env` para o domínio: o `config.php` imprime o 503 e sai com 0; o filho
     * precisa devolver erro, senão o pai registraria sucesso sem banco. Não toca banco nenhum: o `config.php`
     * para antes de qualquer conexão. Só roda sem `gestor/autenticacoes/` (sem fallback para outro `.env`).
     */
    public function testScriptDeBancoRealSemEnvSaiComErro(): void
    {
        if ((glob(CONN2FLOW_ROOT . '/gestor/autenticacoes/*/.env') ?: []) !== []) self::markTestSkipped('há .env em autenticacoes/ nesta árvore: o config.php poderia cair noutro banco');
        if (!is_file(CONN2FLOW_ROOT . '/gestor/vendor/autoload.php')) self::markTestSkipped('gestor/vendor ausente');
        $script = CONN2FLOW_ROOT . '/gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php';
        $ambiente = getenv();
        $ambiente['SERVER_NAME'] = 'req355-sem-env.invalid';
        $linhas = [1 => [], 2 => []];
        $r = atualizacoes_subprocesso_executar(
            [PHP_BINARY, $script, '--env-dir=req355-sem-env.invalid', '--skip-migrate', '--dry-run', '--defer-session-reset'],
            CONN2FLOW_ROOT . '/gestor',
            $ambiente,
            function (string $l, int $n) use (&$linhas): void { $linhas[$n][] = $l; }
        );

        self::assertTrue($r['started']);
        self::assertSame(3, $r['code'], 'saída 0 do config.php sem .env não pode virar sucesso');
        self::assertStringContainsString('configuração da instalação não carregada', $r['stderr']);
    }

    /** @return array{0: array, 1: array<int, list<string>>} */
    private static function executar(string $codigo, bool $windows): array
    {
        $linhas = [1 => [], 2 => []];
        $r = atualizacoes_subprocesso_executar([PHP_BINARY, '-r', $codigo], null, null, function (string $l, int $n) use (&$linhas): void { $linhas[$n][] = $l; }, $windows);
        return [$r, $linhas];
    }

    /** @return list<bool> estratégias possíveis nesta plataforma (a alternada trava no Windows). */
    private static function estrategias(): array
    {
        return PHP_OS_FAMILY === 'Windows' ? [true] : [true, false];
    }

    /** Correção 1 da REQ-351: stderr grande, stdout grande e saída mista não travam o pai. */
    public function testExecutorNaoTravaComSaidasGrandes(): void
    {
        foreach (self::estrategias() as $windows) {
            [$r, $linhas] = self::executar('fwrite(STDERR, str_repeat("w", 300000) . "\n"); for ($i = 0; $i < 3; $i++) echo "saida $i\n"; exit(7);', $windows);
            self::assertTrue($r['started']);
            self::assertSame(7, $r['code']);
            self::assertSame(['saida 0', 'saida 1', 'saida 2'], $linhas[1]);
            self::assertSame(300001, strlen($r['stderr']));
            self::assertSame(300000, strlen(implode('', $linhas[2])));

            [$r, $linhas] = self::executar('for ($i = 0; $i < 20000; $i++) echo "linha $i\n";', $windows);
            self::assertSame(0, $r['code']);
            self::assertCount(20000, $linhas[1]);

            [$r, $linhas] = self::executar('for ($i = 0; $i < 5000; $i++) { echo "o$i\n"; fwrite(STDERR, "e$i\n"); }', $windows);
            self::assertCount(5000, $linhas[1]);
            self::assertCount(5000, $linhas[2]);
            self::assertSame('e4999', end($linhas[2]));
        }
    }
}

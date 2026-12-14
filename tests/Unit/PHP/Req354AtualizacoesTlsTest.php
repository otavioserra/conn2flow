<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-354 / BATCH-364 — C-TLS-001: o atualizador do core verifica o certificado do GitHub.
 *
 * Carrega o atualizador sem executar sobre uma raiz falsa em diretório temporário,
 * para logs e temp não caírem em `gestor/`. Processo separado: o atualizador fixa `$BASE_PATH`
 * global no primeiro include, e os demais testes do atualizador dependem dessa ordem.
 */
#[RunTestsInSeparateProcesses]
final class Req354AtualizacoesTlsTest extends TestCase
{
    private static string $base = '';

    /** Chamado dentro de cada teste (processo filho): o processo pai nunca inclui o atualizador. */
    protected function setUp(): void
    {
        self::$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-tls-' . uniqid() . DIRECTORY_SEPARATOR;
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

    public function testOpcoesPadraoVerificamCertificadoEHost(): void
    {
        $o = atualizacoes_curl_tls_opcoes();
        self::assertTrue($o[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(2, $o[CURLOPT_SSL_VERIFYHOST]);
        self::assertSame(CURLPROTO_HTTPS, $o[CURLOPT_PROTOCOLS]);
        self::assertSame(CURLPROTO_HTTPS, $o[CURLOPT_REDIR_PROTOCOLS]);
        self::assertSame(10, $o[CURLOPT_CONNECTTIMEOUT]);
        self::assertArrayNotHasKey(CURLOPT_CAINFO, $o);
    }

    public function testCaBundleDoEnvViraCainfo(): void
    {
        $anterior = $_ENV;
        try {
            $_ENV['ATUALIZACOES_CA_BUNDLE'] = ' /etc/ssl/cacert.pem ';
            $o = atualizacoes_curl_tls();
            self::assertSame('/etc/ssl/cacert.pem', $o[CURLOPT_CAINFO]);
            self::assertTrue($o[CURLOPT_SSL_VERIFYPEER]);
        } finally {
            $_ENV = $anterior;
        }
    }

    public function testOpcoesTlsPrevalecemSobreAsDaChamada(): void
    {
        // O operador `+` mantém as chaves da esquerda: nenhuma chamada consegue religar o modo inseguro.
        $o = atualizacoes_curl_tls_opcoes() + [CURLOPT_SSL_VERIFYPEER => false, CURLOPT_TIMEOUT => 30];
        self::assertTrue($o[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(30, $o[CURLOPT_TIMEOUT]);
    }
}

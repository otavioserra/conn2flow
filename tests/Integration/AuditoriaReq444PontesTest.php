<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-444 / BATCH-454: sem a biblioteca de auditoria, ou sem o que ela usa, a ação conclui em silêncio; com ela, o evento é gravado. */
final class AuditoriaReq444PontesTest extends TestCase
{
    /** Ponte => [ação gravada, retorno esperado, arquivo de log que a ação já escrevia]. */
    private const PONTES = [
        'autoridade' => ['conta-alterada', null, 'autoridade-administrativa'], 'segredos' => ['segredos', null, 'ambiente-segredos'], 'convite' => ['convite-gerado', null, 'cadastro-convite'],
        'chave-criada' => ['pat-criado', true, null], 'chave-revogada' => ['pat-revogado', true, null], 'sessoes' => ['sessao-encerrada', null, null],
        'ambiente-alterado' => ['ambiente-alterado', null, null], 'ambiente-cadastro' => ['cadastro-publico', true, 'cadastro-publico'],
    ];
    private string $pasta = '';

    public static function pontes(): array
    {
        return array_combine(array_keys(self::PONTES), array_map(static fn(string $ponte) => [$ponte], array_keys(self::PONTES)));
    }

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_req444_pontes_' . bin2hex(random_bytes(6));
        foreach (['bibliotecas', 'modulos/admin-environment', 'modulos/perfil-usuario'] as $pasta) {
            mkdir("$this->pasta/$pasta", 0700, true);
            foreach (glob(CONN2FLOW_GESTOR_ROOT . "/$pasta/*.{php,json}", GLOB_BRACE) ?: [] as $arquivo) copy($arquivo, "$this->pasta/$pasta/" . basename($arquivo));
        }
        // O módulo Ambiente inicia ao ser incluído.
        $ambiente = "$this->pasta/modulos/admin-environment/admin-environment.php";
        file_put_contents($ambiente, preg_replace('/^admin_environment_start\(\);/m', '', (string)file_get_contents($ambiente), 1, $trocas));
        self::assertSame(1, $trocas);
        $this->banco()->exec('CREATE TABLE auditoria_eventos (id_auditoria_eventos INTEGER PRIMARY KEY, uid TEXT, instalacao_id TEXT, instante INTEGER, classe TEXT, acao TEXT, resultado TEXT, codigo TEXT, canal TEXT,
            autor_tipo TEXT, id_usuarios_autor INTEGER, recurso_tipo TEXT, recurso_id TEXT, diferenca TEXT, versao INTEGER);
            CREATE TABLE usuarios_api_tokens (id_usuarios_api_tokens INTEGER PRIMARY KEY, id_usuarios INTEGER, nome TEXT, token_prefix TEXT, token_hash TEXT, escopos TEXT, escopos_versao INTEGER, status TEXT, expiracao TEXT,
            data_criacao TEXT, data_modificacao TEXT, ultimo_uso TEXT);
            INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios, status) VALUES (57, 12, \'A\')');
    }

    protected function tearDown(): void
    {
        if ($this->pasta === '') return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->pasta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        rmdir($this->pasta);
    }

    #[DataProvider('pontes')]
    public function testPonteConcluiSemABibliotecaEGravaComEla(string $ponte): void
    {
        [$acao, $retorno, $log] = self::PONTES[$ponte];
        self::assertSame([$retorno, '', [], null], $this->executar($ponte));
        self::assertSame([$acao], $this->acoes(), 'com a biblioteca');

        $this->banco()->exec("UPDATE usuarios_api_tokens SET status='A' WHERE id_usuarios_api_tokens=57");
        foreach (glob("$this->pasta/*.log") ?: [] as $arquivo) unlink($arquivo);
        unlink("$this->pasta/bibliotecas/auditoria.php");
        self::assertSame([$retorno, '', [], null], $this->executar($ponte), 'sem a biblioteca');
        self::assertSame([$acao], $this->acoes(), 'nada mais é gravado');
        if ($log !== null) self::assertCount(1, glob("$this->pasta/$log-*.log"), 'o log em disco continua');
        if ($ponte === 'chave-revogada') self::assertSame('R', $this->banco()->query('SELECT status FROM usuarios_api_tokens WHERE id_usuarios_api_tokens=57')->fetchColumn());
        if ($ponte === 'chave-criada') self::assertSame(3, (int)$this->banco()->query('SELECT COUNT(*) FROM usuarios_api_tokens')->fetchColumn());
    }

    /** Atualização pela metade: a biblioteca chegou, mas a da redação não. Sem poder redigir, não grava. */
    #[DataProvider('semRedacao')]
    public function testBibliotecaSemADeRedacaoNaoGravaNemDerruba(string $ponte): void
    {
        unlink("$this->pasta/bibliotecas/ambiente-segredos.php");
        self::assertSame([self::PONTES[$ponte][1], '', [], null], $this->executar($ponte));
        self::assertSame([], $this->acoes());
    }

    /** As pontes que não dependem de `ambiente-segredos.php` para a própria ação. */
    public static function semRedacao(): array
    {
        return array_intersect_key(self::pontes(), array_flip(['autoridade', 'convite', 'chave-criada', 'chave-revogada', 'sessoes']));
    }

    /** Ponte nova com inclusão rígida voltaria a derrubar quem não tem a biblioteca. */
    public function testNenhumaInclusaoRigidaForaDaTela(): void
    {
        $rigidas = [];
        foreach (['bibliotecas', 'modulos', 'controladores'] as $pasta) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT . "/$pasta", FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            if ($arquivo->getExtension() !== 'php' || $arquivo->getFilename() === 'admin-auditoria.php') continue;
            foreach (file($arquivo->getPathname()) as $n => $linha) {
                if (preg_match('#(require|include)(_once)?\b.*/auditoria\.php#', $linha) && !str_contains($linha, 'is_file(')) $rigidas[] = $arquivo->getFilename() . ':' . ($n + 1);
            }
        }
        self::assertSame([], $rigidas);
    }

    private function executar(string $ponte): array
    {
        $processo = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', dirname(__DIR__) . '/Fixtures/AuditoriaPontes.php', $this->pasta, $ponte], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos);
        $saida = (string)stream_get_contents($canos[1]);
        $erros = (string)stream_get_contents($canos[2]);
        self::assertSame([0, ''], [proc_close($processo), $erros], $saida);

        return json_decode(substr($saida, (int)strrpos($saida, "\n")), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return string[] */
    private function acoes(): array
    {
        return $this->banco()->query('SELECT acao FROM auditoria_eventos ORDER BY id_auditoria_eventos')->fetchAll(PDO::FETCH_COLUMN);
    }

    private function banco(): PDO
    {
        return new PDO("sqlite:$this->pasta/banco.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
}

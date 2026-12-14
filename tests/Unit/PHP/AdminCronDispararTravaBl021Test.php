<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-355 / BATCH-365 — BL-021 no painel: o "Disparar agora" síncrono (sem CLI) usa a mesma
 * trava da engine agendada e não sobrepõe uma execução em curso.
 */
final class AdminCronDispararTravaBl021Test extends TestCase
{
    private string $dirTrava;
    private array $bancoOriginal;

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cron.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-cron/includes/admin-cron-dispatch.php';
    }

    protected function setUp(): void
    {
        global $_BANCO;
        $this->bancoOriginal = $_BANCO;
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => banco_sqlite_conectar(':memory:')];
        $_BANCO['conexao']->exec(
            "CREATE TABLE cron_tarefas (
                id_cron_tarefas INTEGER PRIMARY KEY AUTOINCREMENT, id VARCHAR(100), ultimo_disparo DATETIME NULL,
                ultima_duracao_ms INTEGER NULL, ultimo_status VARCHAR(20) NULL, ultimo_log TEXT NULL,
                data_modificacao DATETIME NULL
            )"
        );
        $_BANCO['conexao']->exec("INSERT INTO cron_tarefas (id) VALUES ('bl021-painel')");

        $this->dirTrava = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-bl021-painel-' . bin2hex(random_bytes(4));
        mkdir($this->dirTrava, 0777, true);
    }

    protected function tearDown(): void
    {
        global $_BANCO;
        $_BANCO = $this->bancoOriginal;
        foreach (glob($this->dirTrava . DIRECTORY_SEPARATOR . '*') ?: [] as $f) @unlink($f);
        @rmdir($this->dirTrava);
    }

    private function ultimoStatus(): ?string
    {
        global $_BANCO;
        $v = $_BANCO['conexao']->query("SELECT ultimo_status FROM cron_tarefas WHERE id='bl021-painel'")->fetchColumn();
        return $v === false ? null : $v;
    }

    public function testTravaOcupadaNaoExecutaNemGrava(): void
    {
        $opcoes = ['driver' => 'arquivo', 'diretorio' => $this->dirTrava];
        AdminCronBl021Contador::$chamadas = 0;
        $emCurso = cron_trava_adquirir('bl021-painel', 'arquivo', $this->dirTrava);
        self::assertIsArray($emCurso);

        $r = admin_cron_executar_sincrono(['id' => 'bl021-painel', 'funcao_callback' => 'admin_cron_bl021_callback'], $opcoes);

        self::assertFalse($r['ok']);
        self::assertTrue($r['ocupada']);
        self::assertNull($r['resultado']);
        self::assertNull($this->ultimoStatus(), 'não pode sobrescrever o status da execução em curso');
        self::assertSame(0, AdminCronBl021Contador::$chamadas, 'callback não pode rodar');

        cron_trava_liberar($emCurso);
    }

    public function testTravaLivreExecutaGravaELibera(): void
    {
        $opcoes = ['driver' => 'arquivo', 'diretorio' => $this->dirTrava];
        AdminCronBl021Contador::$chamadas = 0;

        $r = admin_cron_executar_sincrono(['id' => 'bl021-painel', 'funcao_callback' => 'admin_cron_bl021_callback'], $opcoes);

        self::assertTrue($r['ok']);
        self::assertSame('sucesso', $r['resultado']['status']);
        self::assertSame('sucesso', $this->ultimoStatus());
        self::assertSame(1, AdminCronBl021Contador::$chamadas);

        $depois = cron_trava_adquirir('bl021-painel', 'arquivo', $this->dirTrava);
        self::assertIsArray($depois, 'trava liberada ao terminar');
        cron_trava_liberar($depois);
    }

    public function testPainelUsaOHelperEMensagemExisteNosIdiomas(): void
    {
        $painel = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-cron/admin-cron.php');
        self::assertStringContainsString('admin_cron_executar_sincrono($tarefa)', $painel);
        self::assertStringContainsString("admin_cron_var('msg-run-busy')", $painel);
        self::assertStringNotContainsString('$resultado = cron_tarefa_executar($tarefa);', $painel);

        $manifesto = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-cron/admin-cron.json'), true);
        foreach (['pt-br', 'en'] as $idioma) {
            $ids = array_column($manifesto['resources'][$idioma]['variables'] ?? [], 'value', 'id');
            self::assertNotSame('', trim((string)($ids['msg-run-busy'] ?? '')), $idioma);
        }
    }
}

final class AdminCronBl021Contador
{
    public static int $chamadas = 0;
}

function admin_cron_bl021_callback($parametros = [])
{
    AdminCronBl021Contador::$chamadas++;
    return ['status' => 'sucesso', 'log' => 'ok'];
}

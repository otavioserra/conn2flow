<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-410: a atualização do Core respeita o perfil padrão escolhido pela instalação. Atualizador e semente reais, SQLite. */
final class PerfilPadraoAtualizacaoReq410Test extends TestCase
{
    private ?array $opcoes = null;
    private string $dados = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        if (!defined('SDD_NO_AUTORUN')) define('SDD_NO_AUTORUN', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/atualizacoes/atualizacoes-banco-de-dados.php';
        $this->opcoes = $GLOBALS['CLI_OPTS'] ?? null;
        $this->dados = (string)($GLOBALS['DB_DATA_DIR'] ?? '');
        $GLOBALS['CLI_OPTS'] = ['orphans-mode' => 'ignore'];
        $GLOBALS['DB_DATA_DIR'] = CONN2FLOW_GESTOR_ROOT . '/db/data/';
        schemaMetadata(true);
    }

    protected function tearDown(): void
    {
        if ($this->opcoes === null) unset($GLOBALS['CLI_OPTS']);
        else $GLOBALS['CLI_OPTS'] = $this->opcoes;
        $GLOBALS['DB_DATA_DIR'] = $this->dados;
    }

    /** @return array<string,array{0:string,1:string[]}> o que a instalação fez entre duas atualizações => padrões esperados */
    public static function instalacoes(): array
    {
        $basico = "INSERT INTO usuarios_perfis (id, nome, language, status, padrao) VALUES ('basico', 'Básico', 'pt-br', 'A', 1);";
        $consumidores = "WHERE id='consumidores' AND language='pt-br'";

        return [
            'nada' => ['', ['en:consumidores', 'pt-br:consumidores']],
            'outro padrão' => ["$basico UPDATE usuarios_perfis SET padrao=NULL $consumidores", ['en:consumidores', 'pt-br:basico']],
            'renomeado' => ["UPDATE usuarios_perfis SET id='clientes' $consumidores", ['en:consumidores', 'pt-br:clientes']],
            'sobra resolvida por exclusão, com a marca' => ["$basico UPDATE usuarios_perfis SET status='D' $consumidores", ['en:consumidores', 'pt-br:basico']],
        ];
    }

    #[DataProvider('instalacoes')]
    public function testEscolhaDaInstalacaoVenceASemente(string $sql, array $esperado): void
    {
        $semente = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/db/data/UsuariosPerfisData.json'), true);
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $colunas = array_diff(array_keys($semente[0]), ['id_usuarios_perfis']);
        $pdo->exec('CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY, "' . implode('", "', $colunas) . '", UNIQUE(id, language))');
        $atualizar = static function () use ($pdo, $semente): array {
            ob_start();
            try {
                sincronizarTabela($pdo, 'usuarios_perfis', $semente, false);
            } finally {
                ob_end_clean();
            }

            return $pdo->query("SELECT language || ':' || id FROM usuarios_perfis WHERE padrao IS NOT NULL AND status!='D' ORDER BY language, id")->fetchAll(PDO::FETCH_COLUMN);
        };

        self::assertSame(['en:consumidores', 'pt-br:consumidores'], $atualizar(), 'instalação nova');
        if ($sql !== '') $pdo->exec($sql);
        self::assertSame([$esperado, $esperado], [$atualizar(), $atualizar()]);
    }
}

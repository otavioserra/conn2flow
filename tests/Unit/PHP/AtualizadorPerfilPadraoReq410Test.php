<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-410: a atualização respeita o perfil padrão escolhido pela instalação. Atualizador, contrato e semente reais. */
final class AtualizadorPerfilPadraoReq410Test extends TestCase
{
    private ?array $opcoes = null;
    private string $dados = '';

    protected function setUp(): void
    {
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

    /** @return array<string,array{0:string,1:string[]}> comando da instalação entre duas atualizações => padrões esperados */
    public static function instalacoes(): array
    {
        return [
            'nada mudou' => ['', ['en:consumidores', 'pt-br:consumidores']],
            'outro padrão escolhido' => ["UPDATE usuarios_perfis SET padrao=NULL WHERE language='pt-br'; INSERT INTO usuarios_perfis (id,nome,language,status,padrao) VALUES ('basico','Básico','pt-br','A',1)",
                ['en:consumidores', 'pt-br:basico']],
            'padrão renomeado' => ["UPDATE usuarios_perfis SET id='clientes' WHERE id='consumidores' AND language='pt-br'", ['en:consumidores', 'pt-br:clientes']],
            'sem padrão: não repara' => ["UPDATE usuarios_perfis SET padrao=NULL WHERE language='en'", ['pt-br:consumidores']],
            'dois padrões: não repara' => ["UPDATE usuarios_perfis SET padrao=1 WHERE language='en'", ['en:administradores', 'en:consumidores', 'pt-br:consumidores']],
            'idioma novo recebe o da semente' => ["DELETE FROM usuarios_perfis WHERE language='en'", ['en:consumidores', 'pt-br:consumidores']],
        ];
    }

    #[DataProvider('instalacoes')]
    public function testEscolhaDaInstalacaoVenceASemente(string $sql, array $esperado): void
    {
        $semente = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/db/data/UsuariosPerfisData.json'), true);
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $colunas = array_diff(array_keys($semente[0]), ['id_usuarios_perfis']);
        $pdo->exec('CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY, "' . implode('", "', $colunas) . '", UNIQUE(id, language))');
        $padroes = static fn() => $pdo->query("SELECT language || ':' || id FROM usuarios_perfis WHERE padrao IS NOT NULL ORDER BY language, id")->fetchAll(PDO::FETCH_COLUMN);
        $atualizar = static function () use ($pdo, $semente): void {
            ob_start();
            try {
                sincronizarTabela($pdo, 'usuarios_perfis', $semente, false);
            } finally {
                ob_end_clean();
            }
        };

        $atualizar();
        self::assertSame(['en:consumidores', 'pt-br:consumidores'], $padroes(), 'instalação nova');
        if ($sql !== '') $pdo->exec($sql);
        $atualizar();
        self::assertSame($esperado, $padroes());
        $atualizar();
        self::assertSame($esperado, $padroes(), 'terceira atualização');
    }
}

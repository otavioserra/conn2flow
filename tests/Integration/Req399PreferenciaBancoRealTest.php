<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * REQ-399: temas do Core e preferência de aparência em MySQL ou MariaDB, com migrations, compilador, sincronizador e
 * gravador reais. Aqui o ON DUPLICATE KEY do gravador roda sem tradução; em SQLite ele passa por banco_sqlite_upsert() (REQ-425).
 *
 * Roda com CONN2FLOW_RUN_DB_TESTS=1 e CONN2FLOW_DB_* (ou as variáveis DB_* do `.env` de teste). O nome do banco precisa
 * terminar em `_test`: o teste esvazia `themes` e `themes_languages` e apaga as preferências das contas fictícias.
 * CONN2FLOW_DB_PORT é opcional.
 */
final class Req399PreferenciaBancoRealTest extends TestCase
{
    private const CONTAS = [990399001, 990399002];

    private const COMPILADOR = <<<'PHP'
<?php
[, $raiz, $pasta] = $argv;
define('SDD_NO_AUTORUN', true);
$argv = [$argv[0]];
require $raiz . '/gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php';
$GESTOR_DIR = $pasta . '/'; $RESOURCES_DIR = $pasta . '/resources/'; $MODULES_DIR = $pasta . '/modulos/'; $DB_DATA_DIR = $pasta . '/db/data/';
$mapa = ['languages' => []];
foreach (['pt-br', 'en'] as $l) $mapa['languages'][$l] = ['data' => ['layouts' => 'layouts.json', 'pages' => 'pages.json']];
$existentes = carregarDadosExistentes();
atualizarDados($existentes, coletarRecursos($existentes, $mapa));
gerarSchemaMetadata();
PHP;

    private const BANCO = <<<'PHP'
<?php
[, $raiz, $pasta, $acao] = $argv;
$c = json_decode((string)getenv('C2F_REQ399_BANCO'), true, 512, JSON_THROW_ON_ERROR);
require $raiz . '/gestor/vendor/autoload.php';
if ($acao === 'migrar') {
    $adaptador = new \Phinx\Db\Adapter\MysqlAdapter(['host' => $c['host'], 'name' => $c['nome'], 'user' => $c['usuario'], 'pass' => $c['senha'], 'port' => $c['porta'], 'charset' => 'utf8mb4'],
        new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput());
    foreach (['create_usuarios_preferencias_table', 'create_themes_tables'] as $nome) {
        $arquivo = glob($raiz . "/gestor/db/migrations/*_$nome.php")[0];
        require $arquivo;
        $classe = str_replace(' ', '', ucwords(str_replace('_', ' ', $nome)));
        $m = new $classe('gestor', (int)basename($arquivo));
        $m->setAdapter($adaptador);
        method_exists($m, 'up') ? $m->up() : $m->change();
    }
    exit;
}
define('SDD_NO_AUTORUN', true);
$argv = [$argv[0]];
require $raiz . '/gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php';
$GLOBALS['DB_DATA_DIR'] = $pasta . '/db/data/';
$GLOBALS['CLI_OPTS'] = ['orphans-mode' => 'ignore'];
schemaMetadata(true);
$pdo = new PDO("mysql:host={$c['host']};port={$c['porta']};dbname={$c['nome']};charset=utf8mb4", $c['usuario'], $c['senha'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$saida = [];
foreach (['themes' => 'ThemesData.json', 'themes_languages' => 'ThemesLanguagesData.json'] as $tabela => $json) {
    ob_start();
    $r = sincronizarTabela($pdo, $tabela, json_decode(file_get_contents($pasta . '/db/data/' . $json), true), false);
    ob_end_clean();
    $saida[$tabela] = [$r['inserted'], $r['updated']];
}
echo '@@' . json_encode($saida);
PHP;

    private string $dir = '';

    /** @var array{host:string,nome:string,usuario:string,senha:string,porta:int} */
    private array $config;

    private ?PDO $pdo = null;

    protected function setUp(): void
    {
        if (getenv('CONN2FLOW_RUN_DB_TESTS') !== '1') self::markTestSkipped('Defina CONN2FLOW_RUN_DB_TESTS=1 para gravar em um MySQL ou MariaDB de teste.');
        $ler = static fn(string $n): string => (string)(getenv('CONN2FLOW_DB_' . $n) ?: ($_ENV['DB_' . $n] ?? ''));
        $this->config = ['host' => $ler('HOST'), 'nome' => $ler('DATABASE'), 'usuario' => $ler('USERNAME'), 'senha' => $ler('PASSWORD'), 'porta' => (int)(getenv('CONN2FLOW_DB_PORT') ?: 3306)];
        if ($this->config['nome'] === '' || $this->config['nome'] === ':memory:') self::markTestSkipped('Aponte CONN2FLOW_DB_* para um MySQL ou MariaDB de teste.');
        self::assertStringEndsWith('_test', $this->config['nome'], 'só banco descartável');

        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req399-' . bin2hex(random_bytes(5));
        foreach (['resources/pt-br', 'resources/en', 'modulos', 'db/data', 'db/migrations'] as $sub) mkdir("{$this->dir}/$sub", 0777, true);
        file_put_contents($this->dir . '/compilador.php', self::COMPILADOR);
        file_put_contents($this->dir . '/banco.php', self::BANCO);
        copy(CONN2FLOW_GESTOR_ROOT . '/resources/tables_config.json', $this->dir . '/resources/tables_config.json');
        $migration = (string)glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_create_themes_tables.php')[0];
        copy($migration, $this->dir . '/db/migrations/' . basename($migration));
        // As sementes do Core como estão no repositório.
        foreach (['', 'pt-br/', 'en/'] as $idioma) {
            $origem = CONN2FLOW_GESTOR_ROOT . "/resources/{$idioma}themes";
            foreach (array_merge((array)glob("$origem/themes.json"), (array)glob("$origem/*/*.css")) as $f) {
                $destino = $this->dir . "/resources/{$idioma}themes" . substr((string)$f, strlen($origem));
                if (!is_dir(dirname($destino))) mkdir(dirname($destino), 0777, true);
                copy((string)$f, $destino);
            }
        }
        // Duas vezes: a migration não falha nem mexe na tabela que já existe.
        $this->executar('banco.php', 'migrar');
        $this->executar('banco.php', 'migrar');
        $this->pdo = new PDO("mysql:host={$this->config['host']};port={$this->config['porta']};dbname={$this->config['nome']};charset=utf8mb4",
            $this->config['usuario'], $this->config['senha'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->limpar();
    }

    protected function tearDown(): void
    {
        if ($this->pdo) $this->limpar();
        if ($this->dir === '' || !is_dir($this->dir)) return;
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($itens as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        rmdir($this->dir);
    }

    private function limpar(): void
    {
        foreach (['themes', 'themes_languages'] as $t) $this->pdo->exec("DELETE FROM $t");
        $this->pdo->exec('DELETE FROM usuarios_preferencias WHERE id_usuarios IN (' . implode(',', self::CONTAS) . ')');
    }

    private function executar(string $script, string ...$args): string
    {
        $ambiente = getenv();
        $ambiente['C2F_REQ399_BANCO'] = json_encode($this->config);
        $p = proc_open(array_merge([PHP_BINARY, '-d', 'display_errors=stdout', "{$this->dir}/$script", str_replace('\\', '/', CONN2FLOW_ROOT), $this->dir], $args),
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $canos, null, $ambiente);
        self::assertIsResource($p);
        $saida = (string)stream_get_contents($canos[1]);
        self::assertSame(0, proc_close($p), $saida);
        return $saida;
    }

    /** @return array<string, array{int, int}> inseridos e atualizados por tabela */
    private function sincronizar(): array
    {
        $this->executar('compilador.php');
        $saida = $this->executar('banco.php', 'sincronizar');
        self::assertStringContainsString('@@', $saida);
        return json_decode(substr($saida, strrpos($saida, '@@') + 2), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Começa outra requisição: nada guardado em memória continua valendo. */
    private function requisicao(): void
    {
        global $_GESTOR;
        unset($_GESTOR['aparencias-cache'], $_GESTOR['usuario-preferencias-cache'], $_GESTOR['usuario-preferencias-schema']);
        banco_campos_nomes_limpar_cache();
    }

    private function gravar(int $conta, string $tema): int
    {
        $this->requisicao();
        $r = usuario_preferencia_salvar_pedido('admin_appearance', $tema, $conta);
        $this->requisicao();
        return $r['codigo'];
    }

    private function emUso(int $conta): string
    {
        $this->requisicao();
        return aparencia_estado($conta)['atual'];
    }

    private function preferencias(): array
    {
        return $this->pdo->query('SELECT * FROM usuarios_preferencias WHERE id_usuarios IN (' . implode(',', self::CONTAS) . ') ORDER BY id_usuarios, chave')->fetchAll(PDO::FETCH_ASSOC);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTemasEPreferenciaEmBancoReal(): void
    {
        global $_BANCO;
        ini_set('mysqli.default_port', (string)$this->config['porta']);
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT']);
        $_BANCO = ['tipo' => 'mysqli', 'host' => $this->config['host'], 'nome' => $this->config['nome'], 'usuario' => $this->config['usuario'], 'senha' => $this->config['senha']];
        banco_conectar();

        // Sincronização: nomes nos dois idiomas; a segunda não muda nada.
        self::assertSame(['themes' => [4, 0], 'themes_languages' => [3, 0]], $this->sincronizar());
        $retrato = fn(): array => array_map(fn(string $t): array => $this->pdo->query("SELECT * FROM $t ORDER BY id")->fetchAll(PDO::FETCH_ASSOC), ['themes', 'themes_languages']);
        $antes = $retrato();
        self::assertSame(['themes' => [0, 0], 'themes_languages' => [0, 0]], $this->sincronizar());
        self::assertSame($antes, $retrato());
        foreach (['pt-br' => ['original' => 'Original', 'classic' => 'Clássico', 'dark' => 'Escuro', 'light' => 'Claro'], 'en' => ['original' => 'Original', 'classic' => 'Classic', 'dark' => 'Dark', 'light' => 'Light']] as $idioma => $nomes) {
            $this->requisicao();
            self::assertSame($nomes, array_map(static fn(array $t): string => $t['nome'], aparencia_catalogo($idioma)), $idioma);
        }

        // Gravação e regravação: uma linha por conta, sem tocar na outra.
        [$a, $b] = self::CONTAS;
        self::assertSame('original', $this->emUso($a));
        self::assertSame(200, $this->gravar($a, 'light'));
        self::assertSame(['light', 'original'], [$this->emUso($a), $this->emUso($b)]);
        self::assertSame(200, $this->gravar($b, 'classic'));
        foreach (['classic', 'dark', 'original', 'light', 'light'] as $tema) {
            self::assertSame(200, $this->gravar($a, $tema));
            self::assertSame([$tema, 'classic'], [$this->emUso($a), $this->emUso($b)]);
        }
        self::assertSame([[$a, 'light'], [$b, 'classic']], array_map(static fn(array $l): array => [(int)$l['id_usuarios'], $l['valor']], $antes = $this->preferencias()));

        // Valor inválido: recusado, sem escrita.
        foreach (['lighter', 'LIGHT', 'light x', 'core:light', "light'", 'darker', 'DARK', 'core:dark', ''] as $valor) self::assertSame(400, $this->gravar($a, $valor), "[$valor]");
        self::assertSame($antes, $this->preferencias());

        // Tema fora de uso: Original na tela, escolha guardada como estava, e volta sozinho.
        $this->pdo->exec("UPDATE themes SET status='I' WHERE owner='core' AND id='light'");
        self::assertSame(['original', 'classic'], [$this->emUso($a), $this->emUso($b)]);
        self::assertSame(400, $this->gravar($b, 'light'));
        self::assertSame($antes, $this->preferencias());
        $this->pdo->exec("UPDATE themes SET status='A' WHERE owner='core' AND id='light'");
        self::assertSame('light', $this->emUso($a));
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-373: recurso `themes` da semente ao catálogo, com o compilador, a migration e o sincronizador reais sobre
 * SQLite e recursos fictícios em pasta temporária.
 *
 * Compilador e sincronizador declaram funções de mesmo nome: cada passo roda no seu próprio processo PHP.
 */
final class Req373ThemesSincronizacaoTest extends TestCase
{
    private const COMPILADOR = <<<'PHP'
<?php
[, $raiz, $pasta, $modo] = $argv;
define('SDD_NO_AUTORUN', true);
if ($modo === 'projeto') $argv = [$argv[0], '--project-path=' . $pasta]; else $argv = [$argv[0]];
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
[, $raiz, $arquivo, $acao] = $argv;
require $raiz . '/gestor/vendor/autoload.php';
require $raiz . '/gestor/bibliotecas/banco-sqlite.php';
class PdoReq373 extends PDO {
    public function query(string $sql, ?int $modo = null, mixed ...$args): PDOStatement|false {
        return parent::query(banco_sqlite_dialeto($sql), $modo, ...$args);
    }
}
$pdo = new PdoReq373('sqlite:' . $arquivo, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($acao === 'migrar') {
    require $raiz . '/gestor/bibliotecas/demo-sqlite-migrations.php';
    \Conn2Flow\Cli\Support\DemoSqlitePhinxAdapter::migrate($pdo, $argv[4]);
    exit;
}
define('SDD_NO_AUTORUN', true);
[, , , , $dados, $projeto] = $argv; $argv = [$argv[0]];
require $raiz . '/gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php';
$GLOBALS['DB_DATA_DIR'] = $dados . '/';
$GLOBALS['CLI_OPTS'] = ['orphans-mode' => 'ignore'] + ($projeto !== '' ? ['project' => $projeto] : []);
schemaMetadata(true);
$saida = [];
foreach (['themes', 'themes_languages', 'layouts', 'paginas'] as $tabela) {
    $json = $dados . '/' . str_replace('_', '', ucwords($tabela, '_')) . 'Data.json';
    if (!is_file($json)) continue;
    ob_start();
    $saida[$tabela] = sincronizarTabela($pdo, $tabela, json_decode(file_get_contents($json), true), false);
    ob_end_clean();
}
echo '@@' . json_encode($saida);
PHP;

    private const RECUPERADOR = <<<'PHP'
<?php
[, $raiz, $origem, $destino] = $argv;
define('SDD_NO_AUTORUN', true);
require $raiz . '/gestor/controladores/agents/arquitetura/recuperacao-dados-recursos.php';
rdr_processar($origem, $destino);
PHP;

    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req373-' . bin2hex(random_bytes(5));
        foreach (['core', 'projeto'] as $pasta) {
            foreach (['resources/pt-br', 'resources/en', 'modulos', 'db/data', 'db/migrations'] as $sub) mkdir("{$this->dir}/$pasta/$sub", 0777, true);
        }
        file_put_contents($this->dir . '/compilador.php', self::COMPILADOR);
        file_put_contents($this->dir . '/banco.php', self::BANCO);
        file_put_contents($this->dir . '/recuperador.php', self::RECUPERADOR);
        copy(CONN2FLOW_GESTOR_ROOT . '/resources/tables_config.json', $this->dir . '/core/resources/tables_config.json');
        foreach ((array)glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_create_themes_tables.php') as $m) {
            copy($m, $this->dir . '/core/db/migrations/' . basename($m));
        }
        $this->executar('banco.php', [$this->banco(), 'migrar', $this->dir . '/core']);
        $colunas = 'nome TEXT, id TEXT, language TEXT, layout_id TEXT, modulo TEXT, caminho TEXT, html TEXT, css TEXT, css_precompiled TEXT, framework_css TEXT,
            status TEXT, versao INTEGER, file_version TEXT, checksum TEXT, user_modified INTEGER DEFAULT 0, system_updated INTEGER DEFAULT 0, html_updated TEXT, css_updated TEXT, project TEXT';
        foreach (['layouts', 'paginas'] as $t) $this->pdo()->exec("CREATE TABLE $t (id_$t INTEGER PRIMARY KEY, $colunas)");

        $this->temas('core', '', [['owner' => 'core', 'id' => 'original', 'name' => 'Original', 'contexts' => 'admin'],
            ['owner' => 'core', 'id' => 'classic', 'name' => 'Classic', 'contexts' => 'admin']], ['classic' => self::css('classic', '#111')]);
        $this->temas('core', 'pt-br', [['owner' => 'core', 'id' => 'classic', 'name' => 'Clássico']]);
    }

    protected function tearDown(): void
    {
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($itens as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        rmdir($this->dir);
    }

    private static function css(string $publico, string $cor): string
    {
        return 'html[data-c2f-appearance="' . $publico . '"] { --c2fc-fundo: ' . $cor . "; }\n";
    }

    private function banco(): string { return $this->dir . '/banco.sqlite'; }

    private function pdo(): PDO { return new PDO('sqlite:' . $this->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }

    private function executar(string $script, array $args): string
    {
        $comando = array_merge([PHP_BINARY, '-d', 'display_errors=stdout', $this->dir . '/' . $script, str_replace('\\', '/', CONN2FLOW_ROOT)], $args);
        $p = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $canos);
        self::assertIsResource($p);
        $saida = (string)stream_get_contents($canos[1]);
        self::assertSame(0, proc_close($p), $saida);
        return $saida;
    }

    private function compilar(string $pasta): string
    {
        return $this->executar('compilador.php', [$this->dir . '/' . $pasta, $pasta === 'projeto' ? 'projeto' : 'core']);
    }

    /** @return array<string, array{inserted:int,updated:int,same:int}> */
    private function sincronizar(string $pasta, string $projeto = ''): array
    {
        $saida = $this->executar('banco.php', [$this->banco(), 'sincronizar', $this->dir . '/' . $pasta . '/db/data', $projeto]);
        self::assertStringContainsString('@@', $saida);
        return json_decode(substr($saida, strrpos($saida, '@@') + 2), true, 512, JSON_THROW_ON_ERROR);
    }

    private function temas(string $pasta, string $idioma, array $registros, array $css = []): void
    {
        $destino = "{$this->dir}/$pasta/resources/" . ($idioma === '' ? '' : $idioma . '/') . 'themes';
        if (!is_dir($destino)) mkdir($destino, 0777, true);
        file_put_contents($destino . '/themes.json', json_encode($registros, JSON_UNESCAPED_UNICODE));
        foreach ($css as $id => $conteudo) {
            if (!is_dir("$destino/$id")) mkdir("$destino/$id");
            file_put_contents("$destino/$id/$id.css", $conteudo);
        }
    }

    private function dados(string $pasta, string $arquivo): array
    {
        return json_decode((string)file_get_contents("{$this->dir}/$pasta/db/data/$arquivo"), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Catálogo montado a partir do banco da fixture, com a mesma consulta do runtime. */
    private function catalogo(string $idioma): array
    {
        global $_GESTOR, $_BANCO;
        $anterior = [$_GESTOR, $_BANCO, $_ENV];
        try {
            $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
            $_BANCO = ['tipo' => 'sqlite', 'conexao' => $this->pdo()];
            require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
            unset($_GESTOR['aparencias-cache']);
            return aparencia_catalogo($idioma);
        } finally {
            [$_GESTOR, $_BANCO, $_ENV] = $anterior;
        }
    }

    private function semearProjeto(): void
    {
        $this->temas('projeto', '', [['owner' => 'ficticio', 'id' => 'marca', 'name' => 'Brand', 'contexts' => 'admin']],
            ['marca' => self::css('ficticio:marca', '#222')]);
        $this->temas('projeto', 'pt-br', [['owner' => 'ficticio', 'id' => 'marca', 'name' => 'Marca']],
            ['marca' => self::css('ficticio:marca', '#333')]);
        $this->temas('projeto', 'en', [['owner' => 'ficticio', 'id' => 'only-en', 'name' => 'Only English']],
            ['only-en' => self::css('ficticio:only-en', '#444')]);
    }

    public function testBaseVariacaoEExclusivoDaSementeAoCatalogoSemMudancaNaSegundaSincronizacao(): void
    {
        $this->compilar('core');
        self::assertSame(['classic', 'original'], array_column($this->dados('core', 'ThemesData.json'), 'id'));
        self::assertArrayNotHasKey('language', $this->dados('core', 'ThemesData.json')[0]);
        self::assertSame(['pt-br'], array_column($this->dados('core', 'ThemesLanguagesData.json'), 'language'));
        $contrato = $this->dados('core', 'schema-metadata.json')['tables'];
        self::assertSame(['owner', 'id'], $contrato['themes']['natural_key_columns']);
        self::assertSame(['owner', 'language', 'id'], $contrato['themes_languages']['natural_key_columns']);

        $primeira = $this->sincronizar('core');
        self::assertSame([2, 1], [$primeira['themes']['inserted'], $primeira['themes_languages']['inserted']]);

        $this->semearProjeto();
        $this->compilar('projeto');
        self::assertSame(['ficticio'], array_unique(array_column($this->dados('projeto', 'ThemesData.json'), 'owner')));
        $projeto = $this->sincronizar('projeto', 'site-ficticio');
        self::assertSame([1, 2], [$projeto['themes']['inserted'], $projeto['themes_languages']['inserted']]);

        // Recompilar e sincronizar de novo, nos dois donos: nada muda.
        foreach (['core' => '', 'projeto' => 'site-ficticio'] as $pasta => $nome) {
            $antes = $this->dados($pasta, 'ThemesData.json');
            $this->compilar($pasta);
            self::assertSame($antes, $this->dados($pasta, 'ThemesData.json'));
            foreach (['themes', 'themes_languages'] as $tabela) {
                $r = $this->sincronizar($pasta, $nome)[$tabela];
                self::assertSame([0, 0], [$r['inserted'], $r['updated']], "$pasta/$tabela");
            }
        }
        self::assertSame(
            [['core', null], ['core', null], ['ficticio', 'site-ficticio']],
            $this->pdo()->query('SELECT owner, project FROM themes ORDER BY id_themes')->fetchAll(PDO::FETCH_NUM)
        );

        // pt-br -> en -> pt-br: a variação não vaza e o exclusivo de en só existe em en.
        $pt = $this->catalogo('pt-br');
        self::assertSame(['original', 'classic', 'ficticio:marca'], array_keys($pt));
        self::assertSame(['Original', 'Clássico', 'Marca'], array_column($pt, 'nome'));
        self::assertLessThan(strpos($pt['ficticio:marca']['css'], '#333'), strpos($pt['ficticio:marca']['css'], '#222'), 'base antes da variação');
        $en = $this->catalogo('en');
        self::assertSame(['original', 'classic', 'ficticio:marca', 'ficticio:only-en'], array_keys($en));
        self::assertSame(['Original', 'Classic', 'Brand', 'Only English'], array_column($en, 'nome'));
        self::assertStringNotContainsString('#333', $en['ficticio:marca']['css']);
        self::assertSame($pt, $this->catalogo('pt-br'));
    }

    public function testMudancaSoDeNomeOuDeCssChegaAoBancoEVersaoSobeSoComOCss(): void
    {
        $this->compilar('core');
        $this->sincronizar('core');
        $this->temas('core', '', [['owner' => 'core', 'id' => 'original', 'name' => 'Original', 'contexts' => 'admin'],
            ['owner' => 'core', 'id' => 'classic', 'name' => 'Classic 2', 'contexts' => 'admin']]);
        $this->compilar('core');
        self::assertSame(1, $this->sincronizar('core')['themes']['updated']);
        self::assertSame(['Classic 2', 1], $this->pdo()->query("SELECT name, versao FROM themes WHERE id='classic'")->fetch(PDO::FETCH_NUM));

        file_put_contents($this->dir . '/core/resources/themes/classic/classic.css', self::css('classic', '#999'));
        $this->compilar('core');
        self::assertSame(1, $this->sincronizar('core')['themes']['updated']);
        self::assertSame(2, $this->pdo()->query("SELECT versao FROM themes WHERE id='classic'")->fetchColumn());
    }

    public function testCssEditadoPeloOperadorSobreviveEANovaVersaoVaiParaOEspelho(): void
    {
        $this->compilar('core');
        $this->sincronizar('core');
        $editado = self::css('classic', '#abc');
        $this->pdo()->prepare("UPDATE themes SET css=?, user_modified=1 WHERE id='classic'")->execute([$editado]);
        file_put_contents($this->dir . '/core/resources/themes/classic/classic.css', self::css('classic', '#999'));
        $this->compilar('core');
        $this->sincronizar('core');

        $linha = $this->pdo()->query("SELECT css, css_updated, user_modified, system_updated FROM themes WHERE id='classic'")->fetch(PDO::FETCH_ASSOC);
        self::assertSame(['css' => $editado, 'css_updated' => self::css('classic', '#999'), 'user_modified' => 1, 'system_updated' => 1], $linha);
        self::assertStringContainsString('#abc', $this->catalogo('en')['classic']['css']);
    }

    /** REQ-427: tema que está nos arquivos do projeto e foi alterado no banco (`user_modified = 1`) mantém nome, CSS e situação. */
    public function testNomeESituacaoAlteradosNaInstalacaoSobrevivemADeployDoProjetoEDoCore(): void
    {
        $this->compilar('core');
        $this->sincronizar('core');
        $this->semearProjeto();
        $this->temas('projeto', '', [['owner' => 'ficticio', 'id' => 'marca', 'name' => 'Brand', 'contexts' => 'admin'],
            ['owner' => 'ficticio', 'id' => 'livre', 'name' => 'Free', 'contexts' => 'admin']], ['livre' => self::css('ficticio:livre', '#555')]);
        $this->compilar('projeto');
        $contrato = $this->dados('projeto', 'schema-metadata.json')['tables'];
        foreach (['themes', 'themes_languages'] as $t) self::assertSame(['name', 'css', 'status'], $contrato[$t]['preserve_on_user_modified'], $t);
        $this->sincronizar('projeto', 'site-ficticio');

        $editado = self::css('ficticio:marca', '#abc');
        $this->pdo()->prepare("UPDATE themes SET name='Nome da casa', css=?, status='I', versao=7, user_modified=1 WHERE id='marca'")->execute([$editado]);
        $this->pdo()->exec("UPDATE themes_languages SET name='Nome local', status='D', versao=4, user_modified=1 WHERE id='marca'");
        // `livre` mudou sem a marca de edição: a entrega continua mandando nele.
        $this->pdo()->exec("UPDATE themes SET name='Outro', status='I' WHERE id='livre'");

        $this->temas('projeto', '', [['owner' => 'ficticio', 'id' => 'marca', 'name' => 'Brand 2', 'contexts' => 'admin'],
            ['owner' => 'ficticio', 'id' => 'livre', 'name' => 'Free 2', 'contexts' => 'admin']], ['marca' => self::css('ficticio:marca', '#777')]);
        $this->temas('projeto', 'pt-br', [['owner' => 'ficticio', 'id' => 'marca', 'name' => 'Marca 2']]);
        $this->compilar('projeto');
        self::assertSame('A', $this->dados('projeto', 'ThemesData.json')[1]['status'], 'a entrega traz a situação');
        // A entrega traz a versão do registro, menor que a gravada: sem proteção ela baixaria a do banco.
        self::assertSame(2, $this->dados('projeto', 'ThemesData.json')[1]['versao']);
        self::assertSame([1], array_values(array_unique(array_column($this->dados('projeto', 'ThemesLanguagesData.json'), 'versao'))));
        foreach ([['projeto', 'site-ficticio'], ['core', ''], ['projeto', 'site-ficticio']] as [$pasta, $nome]) {
            $this->sincronizar($pasta, $nome);
            self::assertSame(['Nome da casa', $editado, 'I', 1, self::css('ficticio:marca', '#777'), 1, 7],
                $this->pdo()->query("SELECT name, css, status, user_modified, css_updated, system_updated, versao FROM themes WHERE id='marca'")->fetch(PDO::FETCH_NUM), $pasta);
            self::assertSame([['Nome local', 'D', 1, 4]], $this->pdo()->query("SELECT name, status, user_modified, versao FROM themes_languages WHERE id='marca'")->fetchAll(PDO::FETCH_NUM), $pasta);
        }
        self::assertSame(['Free 2', 'A'], $this->pdo()->query("SELECT name, status FROM themes WHERE id='livre'")->fetch(PDO::FETCH_NUM));
        self::assertSame(['original', 'classic', 'ficticio:livre'], array_keys($this->catalogo('pt-br')), 'o tema desativado não volta');
    }

    public function testProjetoNaoTomaLinhaDoCore(): void
    {
        $this->compilar('core');
        $this->sincronizar('core');
        $antes = $this->pdo()->query("SELECT * FROM themes WHERE owner='core' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

        $this->semearProjeto();
        $registros = json_decode((string)file_get_contents($this->dir . '/projeto/resources/themes/themes.json'), true);
        foreach (['core', 'CORE', 'core ', 'córe', ''] as $i => $owner) {
            $registros[] = ['owner' => $owner, 'id' => $i === 0 ? 'classic' : 'classic-' . $i, 'name' => 'Tomado', 'contexts' => 'admin'];
        }
        $registros[] = ['owner' => str_repeat('a', 65), 'id' => 'marca', 'name' => 'Dono maior que a coluna', 'contexts' => 'admin'];
        $registros[] = ['id' => 'sem-dono', 'name' => 'Tomado'];
        $this->temas('projeto', '', $registros, ['classic' => self::css('classic', 'red')]);
        $this->temas('projeto', 'pt-br', [['owner' => 'core', 'id' => 'classic', 'name' => 'Tomado']]);

        $saida = $this->compilar('projeto');
        self::assertSame(8, substr_count($saida, 'THEMES_OWNER_RECUSADO'), $saida);
        self::assertStringContainsString('"core" é reservado ao Core', $saida);
        self::assertSame([['ficticio', 'marca']], array_map(fn ($r) => [$r['owner'], $r['id']], $this->dados('projeto', 'ThemesData.json')));
        // Tabela em que nada sobrou: o arquivo é regravado sem os registros recusados.
        self::assertNotContains('core', array_column($this->dados('projeto', 'ThemesLanguagesData.json'), 'owner'));

        $this->sincronizar('projeto', 'site-ficticio');
        self::assertSame($antes, $this->pdo()->query("SELECT * FROM themes WHERE owner='core' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC));

        // Data.json escrito à mão no projeto escapa do compilador: o runtime ignora a linha tomada e volta à UI atual.
        $this->pdo()->exec("UPDATE themes SET project='site-ficticio' WHERE id='classic'");
        self::assertSame(['original', 'ficticio:marca'], array_keys($this->catalogo('pt-br')));
        $this->pdo()->exec("UPDATE themes SET project='site-ficticio' WHERE id='original'");
        self::assertSame([], $this->catalogo('pt-br'));
    }

    /** O contrato de sobrescrita de página e layout por projeto é o mesmo com e sem temas na semente. */
    public function testSobrescritaDePaginaELayoutPeloProjetoNaoMudaComTemas(): void
    {
        foreach (['core' => 'Core', 'projeto' => 'Projeto'] as $pasta => $texto) {
            foreach (['layouts' => ['id' => 'layout-ficticio', 'name' => 'L'],
                'pages' => ['id' => 'pagina-raiz-do-sistema', 'name' => 'P', 'layout' => 'layout-ficticio', 'path' => '/']] as $tipo => $meta) {
                $base = "{$this->dir}/$pasta/resources/pt-br";
                file_put_contents("$base/$tipo.json", json_encode([$meta]));
                mkdir("$base/$tipo/{$meta['id']}", 0777, true);
                file_put_contents("$base/$tipo/{$meta['id']}/{$meta['id']}.html", "<p>$texto $tipo</p>");
            }
        }
        $retrato = function (): array {
            $r = [];
            foreach (['layouts', 'paginas'] as $t) $r[$t] = $this->pdo()->query("SELECT id, language, layout_id, html, css, project, versao, checksum FROM $t")->fetchAll(PDO::FETCH_ASSOC);
            return $r;
        };
        $ciclo = function () use ($retrato): array {
            $this->pdo()->exec('DELETE FROM layouts');
            $this->pdo()->exec('DELETE FROM paginas');
            foreach (['core', 'projeto'] as $p) array_map('unlink', (array)glob("{$this->dir}/$p/db/data/*.json"));
            $this->compilar('core');
            $this->sincronizar('core');
            $this->compilar('projeto');
            $this->sincronizar('projeto', 'site-ficticio');
            $this->sincronizar('core'); // atualização do Core depois do projeto não devolve o HTML do Core
            return $retrato();
        };

        $core = $this->dir . '/core/resources/themes/themes.json';
        rename($core, $core . '.fora');
        $semTemas = $ciclo();
        rename($core . '.fora', $core);
        $this->semearProjeto();
        $comTemas = $ciclo();

        self::assertSame('<p>Projeto pages</p>', $semTemas['paginas'][0]['html']);
        self::assertSame('<p>Projeto layouts</p>', $semTemas['layouts'][0]['html']);
        self::assertSame('site-ficticio', $semTemas['paginas'][0]['project']);
        self::assertCount(1, $semTemas['paginas']);
        self::assertSame($semTemas, $comTemas);
        self::assertSame(3, (int)$this->pdo()->query('SELECT COUNT(*) FROM themes')->fetchColumn());
    }

    // ---------------------------------------------------------------- recuperação (gerar -> recuperar -> gerar)

    /** Pasta de recursos vazia, só com o contrato real, que recebe a recuperação dos dados de `$origem`. */
    private function recuperar(string $origem, string $destino): void
    {
        foreach (['resources/pt-br', 'resources/en', 'modulos', 'db/data'] as $sub) {
            if (!is_dir("{$this->dir}/$destino/$sub")) mkdir("{$this->dir}/$destino/$sub", 0777, true);
        }
        copy(CONN2FLOW_GESTOR_ROOT . '/resources/tables_config.json', "{$this->dir}/$destino/resources/tables_config.json");
        $this->executar('recuperador.php', ["{$this->dir}/$origem", "{$this->dir}/$destino"]);
    }

    /** @return array<string, string> caminho relativo => conteúdo; JSON sem diferença de formatação. */
    private function arquivos(string $pasta): array
    {
        $base = "{$this->dir}/$pasta";
        $lista = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $f) {
            $nome = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            if ($nome === 'tables_config.json') continue;
            $texto = (string)file_get_contents($f->getPathname());
            $lista[$nome] = str_ends_with($nome, '.json') ? (string)json_encode(json_decode($texto, true, 512, JSON_THROW_ON_ERROR), JSON_UNESCAPED_UNICODE) : $texto;
        }
        ksort($lista);
        return $lista;
    }

    private function semearTemasDosDoisIdiomas(): void
    {
        $this->temas('core', '', [['owner' => 'core', 'id' => 'classic', 'name' => 'Classic', 'contexts' => 'admin'],
            ['owner' => 'core', 'id' => 'original', 'name' => 'Original', 'contexts' => 'admin']]);
        $this->temas('core', 'pt-br', [['owner' => 'core', 'id' => 'classic', 'name' => 'Clássico']], ['classic' => self::css('classic', '#222')]);
        $this->temas('core', 'en', [['owner' => 'core', 'id' => 'classic', 'name' => 'Classic EN'], ['owner' => 'core', 'id' => 'only-en', 'name' => 'Only English']],
            ['classic' => self::css('classic', '#333'), 'only-en' => self::css('only-en', '#444')]);
    }

    public function testCicloDeRecuperacaoDevolveBaseVariacaoEExclusivoAosMesmosArquivos(): void
    {
        $this->semearTemasDosDoisIdiomas();
        $this->compilar('core');
        // Uma segunda versão do CSS da base: `versao` sai de 1 e mostra o que depende do Data.json anterior.
        file_put_contents($this->dir . '/core/resources/themes/classic/classic.css', self::css('classic', '#115'));
        $this->compilar('core');
        $autoria = $this->arquivos('core/resources');
        self::assertSame(['en/themes/classic/classic.css', 'en/themes/only-en/only-en.css', 'en/themes/themes.json', 'pt-br/themes/classic/classic.css',
            'pt-br/themes/themes.json', 'themes/classic/classic.css', 'themes/themes.json'], array_keys($autoria));

        $this->recuperar('core/db/data', 'volta');
        // Os mesmos arquivos, com o mesmo conteúdo (o `status` ativo é injetado pelo compilador e não volta).
        self::assertSame($autoria, $this->arquivos('volta/resources'));

        $dados = [];
        foreach (['ThemesData.json', 'ThemesLanguagesData.json'] as $f) {
            $dados[$f] = (string)file_get_contents("{$this->dir}/core/db/data/$f");
            copy("{$this->dir}/core/db/data/$f", "{$this->dir}/volta/db/data/$f");
        }
        $this->compilar('volta');
        foreach ($dados as $f => $bytes) self::assertSame($bytes, (string)file_get_contents("{$this->dir}/volta/db/data/$f"), $f);

        // Sem o Data.json anterior, só `versao` recomeça.
        array_map('unlink', glob($this->dir . '/volta/db/data/Themes*'));
        $this->compilar('volta');
        $antes = $this->dados('core', 'ThemesData.json');
        self::assertSame([2, 1], array_column($antes, 'versao'));
        $antes[0]['versao'] = 1;
        self::assertSame($antes, $this->dados('volta', 'ThemesData.json'));
        self::assertSame($this->dados('core', 'ThemesLanguagesData.json'), $this->dados('volta', 'ThemesLanguagesData.json'));
    }

    public function testCicloAPartirDoBancoLevaAEdicaoDoOperadorEMostraOsCamposSemIdaEVolta(): void
    {
        $this->semearTemasDosDoisIdiomas();
        $this->compilar('core');
        $this->sincronizar('core');
        $editado = self::css('classic', '#abc');
        $this->pdo()->prepare("UPDATE themes SET css=?, user_modified=1, project='site-ficticio' WHERE id='classic'")->execute([$editado]);
        mkdir($this->dir . '/dump');
        mkdir($this->dir . '/volta/db/data', 0777, true);
        foreach (['themes' => 'ThemesData.json', 'themes_languages' => 'ThemesLanguagesData.json'] as $tabela => $arquivo) {
            // Mesmo formato do dump do servidor: SELECT * da tabela.
            file_put_contents($this->dir . '/dump/' . $arquivo, json_encode($this->pdo()->query("SELECT * FROM $tabela")->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE));
            copy("{$this->dir}/core/db/data/$arquivo", "{$this->dir}/volta/db/data/$arquivo");
        }
        $this->recuperar('dump', 'volta');

        $css = static fn (array $a): array => array_filter($a, static fn ($k) => str_ends_with($k, '.css'), ARRAY_FILTER_USE_KEY);
        self::assertSame(array_replace($css($this->arquivos('core/resources')), ['themes/classic/classic.css' => $editado]), $css($this->arquivos('volta/resources')));

        $this->compilar('volta');
        $extras = ['css_updated', 'system_updated', 'data_criacao', 'data_modificacao'];
        foreach (['ThemesData.json', 'ThemesLanguagesData.json'] as $arquivo) {
            $esperado = $this->dados('core', $arquivo);
            foreach ($this->dados('volta', $arquivo) as $i => $linha) {
                self::assertSame([], array_diff($extras, array_keys($linha)), 'colunas do banco que o recuperador não retira de nenhum recurso');
                $linha = array_diff_key($linha, array_flip($extras));
                if ($linha['owner'] . $linha['id'] === 'coreclassic' && !isset($linha['language'])) {
                    // CSS do operador vira autoria: versão sobe; user_modified e project não voltam.
                    self::assertSame([$editado, 2, 0, false], [$linha['css'], $linha['versao'], $linha['user_modified'], isset($linha['project'])]);
                    $linha = array_intersect_key($linha, ['owner' => 1, 'id' => 1, 'name' => 1, 'contexts' => 1, 'status' => 1]);
                    $esperado[$i] = array_intersect_key($esperado[$i], $linha);
                }
                ksort($linha);
                ksort($esperado[$i]);
                self::assertSame($esperado[$i], $linha);
            }
        }
    }

    public function testRecuperacaoDosDemaisRecursosNaoMudou(): void
    {
        // As outras tabelas `language_agnostic` seguem no destino de sempre (pt-br), que o compilador não lê.
        $contrato = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/resources/tables_config.json'), true)['tabelas'];
        $semIdioma = array_keys(array_filter($contrato, static fn ($t) => !empty($t['config']['language_agnostic'])));
        self::assertSame(['usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes', 'usuarios', 'categorias', 'themes'], $semIdioma);

        mkdir($this->dir . '/dump');
        $dump = [
            'UsuariosPerfisModulos' => [['perfil' => 'p', 'modulo' => 'm', 'versao' => 3]],
            'UsuariosPerfisModulosOperacoes' => [['perfil' => 'p', 'operacao' => 'o']],
            'Usuarios' => [['id' => 'u', 'nome' => 'Fictício', 'status' => 'A']],
            'Categorias' => [['id' => 'c', 'nome' => 'Categoria']],
            'Modulos' => [['id' => 'm', 'language' => 'pt-br', 'nome' => 'Módulo'], ['id' => 'm', 'language' => 'en', 'nome' => 'Module']],
        ];
        foreach ($dump as $nome => $linhas) file_put_contents("{$this->dir}/dump/{$nome}Data.json", json_encode($linhas, JSON_UNESCAPED_UNICODE));
        $this->recuperar('dump', 'volta');
        self::assertSame([
            'en/modules.json' => '[{"id":"m","nome":"Module"}]',
            'pt-br/categories.json' => '[{"id":"c","nome":"Categoria"}]',
            'pt-br/modules.json' => '[{"id":"m","nome":"Módulo"}]',
            'pt-br/user_profiles_modules.json' => '[{"perfil":"p","modulo":"m"}]',
            'pt-br/user_profiles_modules_operations.json' => '[{"perfil":"p","operacao":"o"}]',
            'pt-br/users.json' => '[{"id":"u","nome":"Fictício"}]',
        ], $this->arquivos('volta/resources'));
    }

    public function testMigrationEhIdempotenteESemVolta(): void
    {
        // Tabelas já existentes com dados, histórico perdido: rodar de novo não apaga nem falha.
        $this->pdo()->exec("INSERT INTO themes (owner, id, name) VALUES ('ficticio', 'marca', 'Brand')");
        $this->pdo()->exec('DELETE FROM phinxlog');
        $this->executar('banco.php', [$this->banco(), 'migrar', $this->dir . '/core']);
        self::assertSame(['Brand', 'admin', 'A', 0], $this->pdo()->query('SELECT name, contexts, status, user_modified FROM themes')->fetch(PDO::FETCH_NUM));

        $fonte = (string)file_get_contents((string)glob(CONN2FLOW_GESTOR_ROOT . '/db/migrations/*_create_themes_tables.php')[0]);
        self::assertMatchesRegularExpression('/function down\(\): void\s*\{\s*\}/', $fonte);
        $this->expectException(PDOException::class);
        $this->pdo()->exec("INSERT INTO themes (owner, id, name) VALUES ('ficticio', 'marca', 'Outra')");
    }

    public function testSementesReaisDoCoreCompilamEPassamNaValidacao(): void
    {
        $base = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/resources/themes/themes.json'), true);
        self::assertSame([['core', 'original'], ['core', 'classic'], ['core', 'light'], ['core', 'dark']], array_map(fn ($t) => [$t['owner'], $t['id']], $base));
        foreach ($base as $tema) {
            $css = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/{$tema['id']}/{$tema['id']}.css");
            self::assertNull(aparencia_css_recusa($css, $tema['id']), $tema['id']);
        }
    }

    /** REQ-399: as sementes do Core como estão no repositório, com o compilador e o sincronizador reais. */
    public function testSementesReaisChegamAoCatalogoNosDoisIdiomasESegundaSincronizacaoNaoMudaNada(): void
    {
        foreach (['', 'pt-br', 'en'] as $idioma) {
            $origem = CONN2FLOW_GESTOR_ROOT . '/resources/' . ($idioma === '' ? '' : "$idioma/") . 'themes';
            if (!is_file("$origem/themes.json")) continue;
            $css = [];
            foreach ((array)glob("$origem/*/*.css") as $f) $css[basename((string)$f, '.css')] = str_replace("\r\n", "\n", (string)file_get_contents((string)$f));
            $this->temas('core', $idioma, json_decode((string)file_get_contents("$origem/themes.json"), true, 512, JSON_THROW_ON_ERROR), $css);
        }
        $this->compilar('core');
        self::assertSame([4, 3], [($r = $this->sincronizar('core'))['themes']['inserted'], $r['themes_languages']['inserted']]);
        $retrato = fn(): array => array_map(fn(string $t): array => $this->pdo()->query("SELECT * FROM $t ORDER BY id")->fetchAll(PDO::FETCH_ASSOC), ['themes', 'themes_languages']);
        [$antes, $dados] = [$retrato(), $this->dados('core', 'ThemesData.json')];

        $this->compilar('core');
        foreach (['themes', 'themes_languages'] as $tabela) {
            $r = $this->sincronizar('core')[$tabela];
            self::assertSame([0, 0], [$r['inserted'], $r['updated']], $tabela);
        }
        self::assertSame([$antes, $dados], [$retrato(), $this->dados('core', 'ThemesData.json')]);

        self::assertSame(['original' => 'Original', 'classic' => 'Clássico', 'dark' => 'Escuro', 'light' => 'Claro'], array_map(fn($t) => $t['nome'], $this->catalogo('pt-br')));
        self::assertSame(['original' => 'Original', 'classic' => 'Classic', 'dark' => 'Dark', 'light' => 'Light'], array_map(fn($t) => $t['nome'], $en = $this->catalogo('en')));
        self::assertStringContainsString('--c2fc-lateral: #e8eef5;', $en['light']['css']);

        // Tema retirado de uso: sai do catálogo e os outros ficam.
        $this->pdo()->exec("UPDATE themes SET status='I' WHERE id='light'");
        self::assertSame(['original', 'classic', 'dark'], array_keys($this->catalogo('pt-br')));
    }
}

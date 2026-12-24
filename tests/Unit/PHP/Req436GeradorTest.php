<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-436: gerador de recursos real sobre uma pasta temporária, um processo PHP por geração.
 * - BL-154: a versão dos alvos de IA só sobe quando o conteúdo deles muda;
 * - aviso, sem derrubar a compilação, para o tema de arquivo acima do limite do motor.
 */
final class Req436GeradorTest extends TestCase
{
    private const COMPILADOR = <<<'PHP'
<?php
[, $raiz, $pasta] = $argv;
$argv = [$argv[0]];
define('SDD_NO_AUTORUN', true);
require $raiz . '/gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php';
$GESTOR_DIR = $pasta . '/'; $RESOURCES_DIR = $pasta . '/resources/'; $MODULES_DIR = $pasta . '/modulos/'; $DB_DATA_DIR = $pasta . '/db/data/';
$mapa = ['languages' => []];
foreach (['pt-br', 'en'] as $l) $mapa['languages'][$l] = ['data' => ['layouts' => 'layouts.json', 'pages' => 'pages.json']];
$existentes = carregarDadosExistentes();
atualizarDados($existentes, coletarRecursos($existentes, $mapa));
PHP;

    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req436-' . bin2hex(random_bytes(5));
        foreach (['resources/pt-br', 'resources/en', 'modulos/exemplo/resources/pt-br/pages/tela', 'db/data'] as $sub) mkdir("{$this->dir}/$sub", 0777, true);
        file_put_contents($this->dir . '/compilador.php', self::COMPILADOR);
        copy(CONN2FLOW_GESTOR_ROOT . '/resources/tables_config.json', $this->dir . '/resources/tables_config.json');
    }

    protected function tearDown(): void
    {
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($itens as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        rmdir($this->dir);
    }

    private function gerar(): string
    {
        $p = proc_open([PHP_BINARY, '-d', 'display_errors=stdout', $this->dir . '/compilador.php', str_replace('\\', '/', CONN2FLOW_ROOT), $this->dir], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $canos);
        self::assertIsResource($p);
        $saida = (string)stream_get_contents($canos[1]);
        self::assertSame(0, proc_close($p), $saida);
        return $saida;
    }

    private function modulo(array $alvos, string $htmlDaTela = '<p>1</p>', array $tabela = []): void
    {
        file_put_contents("{$this->dir}/modulos/exemplo/resources/pt-br/pages/tela/tela.html", $htmlDaTela);
        // A tela vem antes dos alvos na geração: era a versão dela que passava para eles.
        file_put_contents("{$this->dir}/modulos/exemplo/exemplo.json", json_encode(['tabela' => $tabela, 'resources' => ['pt-br' => [
            'pages' => [['id' => 'tela', 'name' => 'Tela', 'path' => 'tela/']],
            'ai_prompts_targets' => $alvos,
        ]]], JSON_UNESCAPED_UNICODE));
    }

    private function arquivo(string $nome): string
    {
        return (string)file_get_contents("{$this->dir}/db/data/$nome");
    }

    /** @return array<string, int> id => versão */
    private function versoes(): array
    {
        return array_column(json_decode($this->arquivo('AlvosIaData.json'), true, 512, JSON_THROW_ON_ERROR), 'versao', 'id');
    }

    public function testVersaoDoAlvoSoSobeQuandoOConteudoMuda(): void
    {
        file_put_contents($this->dir . '/db/data/AlvosIaData.json', json_encode([
            ['nome' => 'Avisos', 'id' => 'avisos', 'language' => 'pt-br', 'status' => 'A', 'versao' => 19],
        ]));
        $avisos = ['id' => 'avisos', 'name' => 'Avisos'];
        $novo = ['id' => 'novo', 'name' => 'Novo'];

        $this->modulo([$avisos, $novo]);
        $this->gerar();
        self::assertSame(['avisos' => 19, 'novo' => 1], $this->versoes());
        $primeira = $this->arquivo('AlvosIaData.json');

        // Outro recurso muda a cada geração; os alvos, não.
        foreach (['<p>2</p>', '<p>3</p>'] as $html) {
            $this->modulo([$avisos, $novo], $html);
            $this->gerar();
            self::assertSame($primeira, $this->arquivo('AlvosIaData.json'));
        }
        self::assertSame(['nome', 'id', 'language', 'status', 'versao'], array_keys(json_decode($primeira, true)[0]));

        $this->modulo([['name' => 'Avisos do site'] + $avisos, $novo]);
        $this->gerar();
        self::assertSame(['avisos' => 20, 'novo' => 1], $this->versoes());
        $this->modulo([['name' => 'Avisos do site'] + $avisos, ['status' => 'I'] + $novo]);
        $this->gerar();
        self::assertSame(['avisos' => 20, 'novo' => 2], $this->versoes());
    }

    private function tema(string $pasta, string $id, int $bytes, array $registro): void
    {
        if (!is_dir("{$this->dir}/$pasta/$id")) mkdir("{$this->dir}/$pasta/$id", 0777, true);
        $lista = "{$this->dir}/$pasta/themes.json";
        $registros = is_file($lista) ? json_decode((string)file_get_contents($lista), true) : [];
        file_put_contents($lista, json_encode([...$registros, ['owner' => 'ficticio', 'id' => $id, 'name' => $id] + $registro]));
        file_put_contents("{$this->dir}/$pasta/$id/$id.css", str_repeat('a', $bytes));
    }

    public function testTemaAcimaDoLimiteEhAvisadoSemDerrubarAGeracao(): void
    {
        $kb = 1024;
        $limite = 150 * $kb;
        $this->tema('resources/themes', 'no-limite', $limite, ['contexts' => 'admin']);
        $this->tema('resources/themes', 'grande', $limite + $kb, ['contexts' => 'site']);
        $this->tema('resources/themes', 'soma', 100 * $kb, ['contexts' => 'admin']);
        $this->tema('resources/pt-br/themes', 'soma', 60 * $kb, []);
        $this->tema('resources/en/themes', 'soma', 50 * $kb, []);
        $this->tema('modulos/exemplo/resources/themes', 'do-modulo', 200 * $kb, ['contexts' => 'admin']);
        $config = json_decode($this->tabelas(), true)['tabelas']['themes'];
        $this->modulo([], '<p>1</p>', $config);

        $avisos = array_values(preg_grep('/THEMES_CSS_GRANDE/', explode("\n", $this->gerar())));
        self::assertCount(3, $avisos, implode("\n", $avisos));
        $todos = implode("\n", $avisos);
        self::assertStringContainsString('tema=ficticio:grande tamanho=151,0 KB limite=150,0 KB', $todos);
        self::assertStringContainsString('tema=ficticio:soma idioma=pt-br tamanho=160,0 KB (base 100,0 KB + idioma 60,0 KB) limite=150,0 KB', $todos);
        self::assertStringContainsString('tema=ficticio:do-modulo tamanho=200,0 KB', $todos);
        // O aviso não muda o que é gravado.
        self::assertCount(4, json_decode($this->arquivo('ThemesData.json'), true));
        self::assertCount(2, json_decode($this->arquivo('ThemesLanguagesData.json'), true));
    }

    private function tabelas(): string
    {
        return (string)file_get_contents($this->dir . '/resources/tables_config.json');
    }
}

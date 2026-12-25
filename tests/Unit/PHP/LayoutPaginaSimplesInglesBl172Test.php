<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;

/**
 * BL-172 — `/en/pages-index-search/` saía em branco: o layout `pagina-simples-tailwindcss` era distribuído vazio em inglês.
 *
 * O layout existe em `forms` e em `forms-search` porque a chave do recurso é idioma + módulo + id, e o segundo nasceu do
 * primeiro. A página pede só o id, então o runtime usa a primeira linha do idioma: as duas cópias precisam ser iguais.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LayoutPaginaSimplesInglesBl172Test extends TestCase
{
    private const LAYOUT = 'pagina-simples-tailwindcss';

    /** Página técnica do processador de formulários, sem conteúdo próprio em inglês. */
    private const SEM_TEXTO = ['forms-submissions/pages/forms-submissions-process'];

    private static function html(string $modulo, string $idioma, string $tipo, string $id): string
    {
        $arquivo = CONN2FLOW_GESTOR_ROOT . "/modulos/$modulo/resources/$idioma/$tipo/$id/$id.html";

        return is_file($arquivo) ? str_replace("\r\n", "\n", (string)file_get_contents($arquivo)) : '';
    }

    public function testRecursoDeModuloPreenchidoEmPortuguesNaoFicaVazioEmIngles(): void
    {
        $vazios = [];
        foreach (glob(CONN2FLOW_GESTOR_ROOT . '/modulos/*', GLOB_ONLYDIR) ?: [] as $pasta) {
            $modulo = basename($pasta);
            $recursos = json_decode((string)@file_get_contents("$pasta/$modulo.json"), true)['resources']['en'] ?? [];
            foreach (['layouts', 'pages', 'components', 'templates'] as $tipo) {
                foreach ($recursos[$tipo] ?? [] as $item) {
                    if (trim(self::html($modulo, 'pt-br', $tipo, $item['id'])) !== '' && trim(self::html($modulo, 'en', $tipo, $item['id'])) === '') {
                        $vazios[] = "$modulo/$tipo/{$item['id']}";
                    }
                }
            }
        }
        self::assertSame(self::SEM_TEXTO, $vazios);
    }

    public function testMetadadosAcompanhamOArquivo(): void
    {
        foreach (['forms', 'forms-search'] as $modulo) {
            $layouts = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/$modulo/$modulo.json"), true)['resources']['en']['layouts'];
            $item = array_column($layouts, null, 'id')[self::LAYOUT];
            self::assertSame(md5(self::html($modulo, 'en', 'layouts', self::LAYOUT)), $item['checksum']['html'], $modulo);
        }
        self::assertSame(self::html('forms', 'en', 'layouts', self::LAYOUT), self::html('forms-search', 'en', 'layouts', self::LAYOUT));
    }

    /** O que o runtime entrega em cada idioma, com as linhas dos dois módulos no banco, em qualquer ordem. */
    public function testRuntimeResolveOLayoutDoIdioma(): void
    {
        global $_GESTOR, $_BANCO;

        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('Exige pdo_sqlite.');
        foreach ([['forms', 'forms-search'], ['forms-search', 'forms']] as $ordem) {
            $_BANCO = ['tipo' => 'sqlite', 'nome' => ':memory:', 'host' => '', 'usuario' => '', 'senha' => ''];
            banco_query('CREATE TABLE layouts (id_layouts INTEGER PRIMARY KEY, id TEXT, language TEXT, modulo TEXT, plugin TEXT, html TEXT, css TEXT,'
                . ' css_precompiled TEXT, css_compiled TEXT, framework_css TEXT, status TEXT)');
            foreach ($ordem as $modulo) {
                foreach (['pt-br', 'en'] as $idioma) {
                    banco_query("INSERT INTO layouts (id, language, modulo, html, framework_css, status) VALUES ('" . self::LAYOUT . "','$idioma','$modulo','"
                        . banco_escape_field(self::html($modulo, $idioma, 'layouts', self::LAYOUT)) . "','tailwindcss','A')");
                }
            }
            foreach (['en' => '<html lang="en">', 'pt-br' => '<html>'] as $idioma => $abertura) {
                $_GESTOR = ['linguagem-codigo' => $idioma, 'development-env' => false] + $_GESTOR;
                $html = (string)gestor_layout(['id' => self::LAYOUT]);
                self::assertStringContainsString($abertura, $html, $idioma);
                self::assertStringContainsString('@[[pagina#corpo]]@', $html, $idioma);
            }
        }
    }
}

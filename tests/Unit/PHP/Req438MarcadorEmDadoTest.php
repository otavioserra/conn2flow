<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-438: dado de visitante ou de usuário sai como texto, sem marcador que a página troque por variável. */
final class Req438MarcadorEmDadoTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/admin-topbar.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/interface.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/pages-index/pages-index.widget.php';
    }

    /** Escape de cada módulo, tirado da fonte: os arquivos deles não podem ser carregados juntos. */
    private static function escapes(): array
    {
        static $escapes = null;
        if ($escapes !== null) return $escapes;
        $escapes = ['admin_topbar_escape' => 'admin_topbar_escape', 'interface_historico_escapar' => 'interface_historico_escapar'];
        foreach (['perfil-usuario' => 'perfil_usuario_html', 'usuarios' => 'usuarios_html', 'forms-submissions' => 'forms_submissions_html', 'equipe' => 'equipe_html', 'modulos/catalogo-vinculos' => 'catalogo_html'] as $modulo => $funcao) {
            $arquivo = str_contains($modulo, '/') ? $modulo : "{$modulo}/{$modulo}";
            $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/{$arquivo}.php");
            self::assertSame(1, preg_match('/^function ' . $funcao . '\(.*?^\}/ms', $fonte, $m), "{$funcao} ausente em {$modulo}");
            eval('namespace Req438; ' . $m[0]);
            $escapes[$funcao] = 'Req438\\' . $funcao;
        }
        return $escapes;
    }

    public static function montagens(): array
    {
        return ['antes dos colchetes' => ['@#b#[[x]]@', ''], 'entre os colchetes, colchete no outro campo' => ['@#b#[x]]@', '['],
            'entre os colchetes' => ['@[#b#[x]]@', '']];
    }

    /** A página troca os campos um depois do outro: um campo não pode completar o marcador do outro. */
    #[DataProvider('montagens')]
    public function testCampoNaoMontaMarcadorComOutroCampo(string $a, string $b): void
    {
        foreach (self::escapes() as $nome => $escapar) {
            $pagina = str_replace('#b#', $escapar($b), str_replace('#a#', $escapar($a), '<p>#a#</p>'));
            self::assertStringNotContainsString('@[[', $pagina, $nome);
            self::assertStringContainsString('[[x]]@', html_entity_decode($pagina, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $nome);
        }
    }

    /** O aviso escrito à mão nas demais saídas segue a mesma regra. */
    public function testNenhumaSaidaDoCoreDesarmaSoOMarcadorPronto(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            if ($arquivo->getExtension() !== 'php' || preg_match('~[\\\\/](vendor|node_modules)[\\\\/]~', $arquivo->getPathname())) continue;
            self::assertStringNotContainsString("'&#64;[['", (string)file_get_contents($arquivo->getPathname()), $arquivo->getPathname());
        }
    }

    public static function textos(): array
    {
        return array_map(static fn($t) => [$t], [
            'marcador' => 'a @[[x]]@ b', 'repetido' => '@[[x]]@@[[x]]@', 'arroba dobrada' => '@@[[x]]@@',
            'aninhado' => '@[@[[x]]@[y]]@', 'variável do índice' => '@[[page_total]] [[page_count]][[search]]',
            'entidade' => '&#64;[[x]]@ &amp;', 'comum' => 'João & "D\'Ávila" <b> [1] ana@b.test', 'cifrão' => '$1 \\1 ${x}',
        ]);
    }

    private static function busca(string $termo): string
    {
        // Sem itens por página não há consulta ao banco.
        return pages_index_widget_render_inline(['html' => '@[[search]]@|[[page_total]]', 'busca' => $termo, 'fields_schema' => ['items_per_page' => 0]]);
    }

    #[DataProvider('textos')]
    public function testTextoVoltaIgualESemMarcador(string $texto): void
    {
        $saidas = array_map(static fn($escapar) => $escapar($texto), self::escapes()) + ['busca' => substr(self::busca($texto), 0, -2)];
        foreach ($saidas as $onde => $saida) {
            self::assertStringNotContainsString('[', $saida, $onde);
            self::assertSame($texto, html_entity_decode($saida, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $onde);
        }
        self::assertStringEndsWith('|0', self::busca($texto));
    }

    public function testTextoComumNaoMuda(): void
    {
        foreach (['Ana Souza', 'José [Filial] ana@b.test', '@perfil [x]'] as $texto) {
            foreach (self::escapes() as $nome => $escapar) self::assertSame($texto, html_entity_decode($escapar($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $nome);
            self::assertSame($texto . '|0', html_entity_decode(self::busca($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
    }
}

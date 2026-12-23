<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** REQ-416: quais temas marcam a barra do site como escura. O CSS passa pela validação do catálogo, como em produção. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Req416ToolbarEscuraTest extends TestCase
{
    private const E = 'html[data-c2f-appearance="acme:noite"]';

    protected function setUp(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/dashboard/dashboard.php');
        self::assertSame(1, preg_match('/^function dashboard_site_toolbar_escura\(\)\{.*?^\}/ms', $fonte, $m));
        eval($m[0]);
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'true';
        unset($_ENV['ADMIN_APPEARANCE_DEFAULT']);
    }

    private function escura(string $id, string $css, bool $validar = true): bool
    {
        global $_GESTOR;
        if ($validar) {
            self::assertNull(aparencia_css_recusa($css, $id, $limpo), 'o caso precisa ser um tema aceito');
            $css = $limpo;
        }
        $_GESTOR['usuario-id'] = 7;
        $_GESTOR['linguagem-codigo'] = 'pt-br';
        $_GESTOR['aparencias-config'] = ['padrao' => null, 'ativa' => null];
        $_GESTOR['aparencias-cache'] = ['pt-br' => [$id => ['id' => $id, 'nome' => $id, 'css' => $css]]];
        $_GESTOR['usuario-preferencias-cache'] = [7 => [USUARIO_APARENCIA_CHAVE => $id]];
        return dashboard_site_toolbar_escura();
    }

    public static function casos(): array
    {
        $e = self::E;
        return [
            'dark' => [true, "$e { --c2fc-fundo: #111; color-scheme: dark; }"],
            'only dark, sem ponto e vírgula' => [true, "$e{color-scheme:only  DARK}"],
            ':where' => [true, ":where($e) { color-scheme: dark; }"],
            '@media screen puro' => [true, "@media screen { $e { color-scheme: dark; } }"],
            'light seguido de dark' => [true, "$e { color-scheme: light; color-scheme: dark; }"],
            'light só na impressão' => [true, "$e { color-scheme: dark; } @media print { $e { color-scheme: light; } }"],
            'chave dentro de string' => [true, "$e .tema-acme--noite-a::before { content: \"}\"; } @media print { $e .tema-acme--noite-a::before { content: \"{\"; } } $e { color-scheme: dark; }"],
            'preferência do sistema' => [false, "@media (prefers-color-scheme: dark) { $e { color-scheme: dark; } }"],
            '@media screen com condição' => [false, "@media screen and (min-width: 900px) { $e { color-scheme: dark; } }"],
            '@media print' => [false, "@media print { $e { color-scheme: dark; } }"],
            'condição dentro de screen' => [false, "@media screen { @media (min-width: 900px) { $e { --c2fc-fundo: #111; } $e { color-scheme: dark; } } }"],
            '@supports' => [false, "@supports (color: red) { $e { color-scheme: dark; } }"],
            'dark seguido de light' => [false, "$e { color-scheme: dark; color-scheme: light; }"],
            'light em outra regra' => [false, "$e { color-scheme: dark; } $e { color-scheme: light; }"],
            'dark light' => [false, "$e { color-scheme: dark light; }"],
            'comentário' => [false, "$e { /* color-scheme: dark; */ --c2fc-fundo: #fff; }"],
            'só num descendente' => [false, "$e .tema-acme--noite-a { color-scheme: dark; }"],
        ];
    }

    #[DataProvider('casos')]
    public function testTemaDeProjeto(bool $esperado, string $css): void
    {
        self::assertSame($esperado, $this->escura('acme:noite', $css));
    }

    /** O catálogo hoje recusa @layer; se um dia aceitar, camada não é condição. */
    public function testCamadaNaoECondicao(): void
    {
        self::assertTrue($this->escura('acme:noite', '@layer a, b; @layer a { ' . self::E . ' { color-scheme: dark; } }', false));
    }

    public function testTemasDoCoreEFlagDesligada(): void
    {
        foreach (['original' => false, 'classic' => false, 'light' => false, 'dark' => true] as $id => $esperado) {
            self::assertSame($esperado, $this->escura($id, (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css")), $id);
        }
        $_ENV['ADMIN_APPEARANCE_ENABLED'] = 'false';
        self::assertFalse(dashboard_site_toolbar_escura());
    }
}

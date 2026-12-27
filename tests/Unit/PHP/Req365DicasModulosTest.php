<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-365 / BATCH-375 (partição 1D) — dica UI 3.0 e aria-label nos botões de ação dos módulos.
 *
 * Protege: (1) todo botão de ação dos módulos cobertos tem `data-c2f-dica` e `aria-label`, sem `title`
 * nativo (evita balão duplo); (2) toda variável referenciada nesses atributos existe nos dois idiomas
 * (no módulo ou no variables.json global); (3) as dicas novas existem em pt-br e en, com textos distintos;
 * (4) os botões montados por JS/PHP carregam os mesmos atributos.
 */
final class Req365DicasModulosTest extends TestCase
{
    private const MODULOS = [
        'admin-atualizacoes', 'admin-auditoria', 'admin-comunicacao', 'admin-cron', 'admin-environment', 'admin-ia',
        'admin-paginas', 'admin-plugins', 'cookie-consent', 'equipe', 'forms', 'forms-search',
        'forms-submissions', 'galleries', 'menus', 'pages-index', 'perfil-usuario',
        'publisher-highlights', 'publisher-index', 'publisher-pages', 'usuarios-perfis',
    ];

    /** Arquivos fora do escopo: componentes legados sem uso, telas públicas de login com rótulo dinâmico e cartões de modo. */
    private const EXCLUIDOS = [
        '/perfil-usuario/resources/pt-br/components/acessar-sistema/',
        '/perfil-usuario/resources/pt-br/components/Area-restrita/',
        '/perfil-usuario/resources/pt-br/components/cadastrar-no-sistema/',
        '/perfil-usuario/resources/pt-br/components/esqueceu-a-senha/',
        '/perfil-usuario/resources/pt-br/components/redefinir-senha/',
        '/perfil-usuario/resources/pt-br/pages/acessar-sistema/',
        '/perfil-usuario/resources/pt-br/pages/oauth-authenticate/',
        '/pages-index/resources/pt-br/pages_index/',
    ];

    private static function raiz(): string
    {
        return CONN2FLOW_GESTOR_ROOT . '/modulos';
    }

    /** @return array<string,mixed> */
    private static function json(string $caminho): array
    {
        $dados = json_decode((string) file_get_contents($caminho), true);
        self::assertIsArray($dados, $caminho);
        return $dados;
    }

    /** @return array<string,string> id => valor */
    private static function variaveis(string $caminho, string $idioma): array
    {
        $saida = [];
        foreach (self::json($caminho)['resources'][$idioma]['variables'] ?? [] as $v) {
            $saida[$v['id']] = (string) $v['value'];
        }
        return $saida;
    }

    /** @return list<string> */
    private static function htmls(string $modulo, string $idioma): array
    {
        $base = self::raiz() . "/$modulo/resources/$idioma";
        if (!is_dir($base)) {
            return [];
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        $lista = [];
        foreach ($it as $arq) {
            $c = str_replace('\\', '/', $arq->getPathname());
            if (substr($c, -5) !== '.html' || !preg_match('#/(pages|components)/#', $c)) {
                continue;
            }
            foreach (self::EXCLUIDOS as $ex) {
                if (strpos($c, $ex) !== false || strpos($c, str_replace('/pt-br/', '/en/', $ex)) !== false) {
                    continue 2;
                }
            }
            $lista[] = $c;
        }
        sort($lista);
        return $lista;
    }

    /** @return list<string> tags <button> de ação (exclui abas e cartões de rádio) */
    private static function botoes(string $html): array
    {
        preg_match_all('/<button\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $html, $m);
        return array_values(array_filter($m[0], static fn ($t) => !preg_match('/c2fc-aba\b|role="tab"|role="radio"|aria-pressed=/', $t)));
    }

    public static function idiomasProvider(): array
    {
        return ['pt-br' => ['pt-br'], 'en' => ['en']];
    }

    #[DataProvider('idiomasProvider')]
    public function testTodoBotaoDeAcaoTemDicaEAriaLabelESemTitle(string $idioma): void
    {
        $falhas = [];
        $total = 0;
        foreach (self::MODULOS as $modulo) {
            foreach (self::htmls($modulo, $idioma) as $arq) {
                foreach (self::botoes((string) file_get_contents($arq)) as $tag) {
                    $total++;
                    $curta = preg_replace('/\s+/', ' ', substr($tag, 0, 110));
                    if (strpos($tag, 'data-c2f-dica=') === false) {
                        $falhas[] = "sem dica: $modulo $curta";
                    }
                    if (strpos($tag, 'aria-label=') === false) {
                        $falhas[] = "sem aria-label: $modulo $curta";
                    }
                    if (preg_match('/\stitle=/', $tag)) {
                        $falhas[] = "title nativo: $modulo $curta";
                    }
                }
            }
        }
        $this->assertGreaterThan(100, $total, 'o scan deve enxergar os botões dos módulos');
        $this->assertSame([], $falhas, implode("\n", array_slice($falhas, 0, 20)));
    }

    #[DataProvider('idiomasProvider')]
    public function testVariaveisDasDicasExistemNoIdioma(string $idioma): void
    {
        $globais = self::variaveis(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/variables.json", $idioma);
        $globaisArr = self::json(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/variables.json");
        foreach ($globaisArr as $v) {
            if (is_array($v) && isset($v['id'])) {
                $globais[$v['id']] = '1';
            }
        }
        $faltando = [];
        foreach (self::MODULOS as $modulo) {
            $vars = self::variaveis(self::raiz() . "/$modulo/$modulo.json", $idioma);
            foreach (self::htmls($modulo, $idioma) as $arq) {
                foreach (self::botoes((string) file_get_contents($arq)) as $tag) {
                    if (!preg_match_all('/(?:data-c2f-dica|aria-label)="([^"]*)"/', $tag, $m)) {
                        continue;
                    }
                    foreach ($m[1] as $valor) {
                        if (preg_match_all('/@\[\[([\w#\-]+)\]\]@/', $valor, $ids)) {
                            foreach ($ids[1] as $id) {
                                if (!isset($vars[$id]) && !isset($globais[$id])) {
                                    $faltando[] = "$modulo:$id";
                                }
                            }
                        }
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($faltando)));
    }

    public function testDicasNovasExistemEmPtBrEEnComTextosDistintos(): void
    {
        $verificadas = 0;
        foreach (self::MODULOS as $modulo) {
            $pt = self::variaveis(self::raiz() . "/$modulo/$modulo.json", 'pt-br');
            $en = self::variaveis(self::raiz() . "/$modulo/$modulo.json", 'en');
            foreach ($pt as $id => $valor) {
                if (!preg_match('/-tip$/', $id) || !isset($en[$id])) {
                    continue;
                }
                $verificadas++;
                $this->assertNotSame('', trim($valor), "$modulo:$id vazio em pt-br");
                $this->assertNotSame('', trim($en[$id]), "$modulo:$id vazio em en");
            }
            foreach (['updates-clash-bulk-keep-tip', 'com-row-view-tip', 'forms-type-tip', 'fsearch-type-tip'] as $id) {
                if (isset($pt[$id])) {
                    $this->assertArrayHasKey($id, $en, "$modulo:$id sem tradução en");
                    $this->assertNotSame($pt[$id], $en[$id], "$modulo:$id igual nos dois idiomas");
                }
            }
        }
        $this->assertGreaterThan(80, $verificadas);
    }

    public function testBotoesMontadosPorJsEPhpCarregamDicaEAria(): void
    {
        $r = self::raiz();
        $esperados = [
            'admin-comunicacao/admin-comunicacao.js' => ['data-c2f-dica', 'aria-label', 'tipResend'],
            'admin-cron/admin-cron.js' => ['aria-label="'],
            'menus/menus.js' => ['btn-confirm-condition" data-c2f-dica', 'menu-tree-save', 'menu-condition-delete" data-c2f-dica', "uiTexto('js-cond-delete-tip')"],
            'pages-index/pages-index.js' => ['data-unlink="\' + varName + \'" data-c2f-dica', 'remove-tag-btn" style="margin-left: 8px;" data-c2f-dica'],
            'publisher-index/publisher-index.js' => ['data-unlink="\' + varName + \'" data-c2f-dica', 'remove-tag-btn" style="margin-left: 8px;" data-c2f-dica'],
            'galleries/galleries.js' => ["'aria-label': galleryUiText('settings-close')"],
            'admin-atualizacoes/admin-atualizacoes.php' => ["updates-clash-bulk-keep-tip", "updates-clash-merge-save-tip", "updates-clash-act-'.\$a.'-tip"],
        ];
        foreach ($esperados as $arquivo => $trechos) {
            $conteudo = (string) file_get_contents("$r/$arquivo");
            foreach ($trechos as $t) {
                $this->assertStringContainsString($t, $conteudo, "$arquivo sem $t");
            }
            $this->assertStringNotContainsString('title="\' + (pt ?', $conteudo, "$arquivo ainda usa title nativo em botão");
            if (in_array($arquivo, ['menus/menus.js', 'galleries/galleries.js', 'pages-index/pages-index.js', 'publisher-index/publisher-index.js'], true)) {
                $this->assertDoesNotMatchRegularExpression("/data-c2f-dica['\"]?[:=]\\s*\\(?(isPtBr\\(\\)|pt) \\?/", $conteudo, "$arquivo com dica bilíngue fixa no JS");
            }
        }
    }

    public function testVariaveisDoPhpDeAtualizacoesExistem(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $vars = self::variaveis(self::raiz() . '/admin-atualizacoes/admin-atualizacoes.json', $idioma);
            foreach (['bulk-keep', 'bulk-overwrite', 'act-manter', 'act-sobrescrever', 'act-mesclar', 'merge-save'] as $k) {
                $this->assertArrayHasKey("updates-clash-$k-tip", $vars, "$idioma updates-clash-$k-tip");
            }
        }
    }

    public function testJsonDosModulosTocadosContinuaValido(): void
    {
        foreach (self::MODULOS as $modulo) {
            $dados = self::json(self::raiz() . "/$modulo/$modulo.json");
            $this->assertArrayHasKey('resources', $dados, $modulo);
        }
    }
}

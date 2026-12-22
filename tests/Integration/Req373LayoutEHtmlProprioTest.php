<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-373 (parecer do Master): layout e HTML próprios de um projeto, do banco à página pronta, com o compilador, o
 * sincronizador e o gestor_roteador reais sobre SQLite. Projeto e temas são fictícios.
 */
final class Req373LayoutEHtmlProprioTest extends TestCase
{
    private const FIXTURE = CONN2FLOW_ROOT . '/tests/Fixtures/req373';
    private const BIBLIOTECA = ['interface/controles.css', 'interface/controles.js', 'interface/campo-moeda.js', 'interface/vazio-svg.js'];
    private string $dir;
    private string $host;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite required');
        $sufixo = bin2hex(random_bytes(6));
        $this->dir = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req373-pagina-' . $sufixo;
        $this->host = "req373-$sufixo.invalid";
        mkdir($this->dir);
        mkdir($this->auth() . '/chaves/gestor', 0700, true);
        $this->php('cli/c2f.php', 'demo:build-sqlite', '--output=' . $this->banco());
        file_put_contents($this->auth() . '/.env', "DB_CONNECTION=sqlite\nDB_DATABASE=\"{$this->banco()}\"\nLANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\n"
            . "OPENSSL_PASSWORD=req373-test-only\nUSUARIO_HASH_PASSWORD=req373-test-only\n");
    }

    protected function tearDown(): void
    {
        foreach ([$this->auth(), $this->dir] as $pasta) {
            if (!is_dir($pasta)) continue;
            $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($itens as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            rmdir($pasta);
        }
    }

    private function auth(): string { return CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . $this->host; }

    private function banco(): string { return $this->dir . '/seed.sqlite'; }

    private function pdo(): PDO { return new PDO('sqlite:' . $this->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }

    private function php(string ...$args): string
    {
        $erro = tmpfile();
        $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $erro], $canos, CONN2FLOW_ROOT);
        self::assertIsResource($p);
        fclose($canos[0]);
        $saida = (string)stream_get_contents($canos[1]);
        $codigo = proc_close($p);
        rewind($erro);
        self::assertSame(0, $codigo, stream_get_contents($erro) . substr($saida, -2000));
        return $saida;
    }

    private function servir(string $rota, bool $flag, bool $sessao = true, array $gestor = []): string
    {
        return $this->php(self::FIXTURE . '/render.php', CONN2FLOW_ROOT, $this->host, $rota,
            json_encode(['usuario' => $sessao, 'env' => ['ADMIN_APPEARANCE_ENABLED' => $flag ? 'true' : 'false'], 'gestor' => (object)$gestor]));
    }

    private function preferir(string $tema): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM usuarios_preferencias WHERE chave='admin_appearance'");
        $pdo->prepare("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (1, 'admin_appearance', ?)")->execute([$tema]);
    }

    /** REQ-399: o tema vem da folha de autoria; os dados compilados do Core podem estar uma sincronização atrás dela. */
    private static function temaDaFonte(PDO $pdo, string $id): void
    {
        $pdo->prepare("DELETE FROM themes WHERE owner='core' AND id=?")->execute([$id]);
        $pdo->prepare("INSERT INTO themes (owner, id, name, contexts, css, status) VALUES ('core', ?, ?, 'admin', ?, 'A')")
            ->execute([$id, ucfirst($id), file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/themes/$id/$id.css")]);
    }

    private static function atributo(string $html): ?string
    {
        return preg_match('/<html[^>]*\sdata-c2f-appearance="([^"]*)"/', $html, $m) === 1 ? $m[1] : null;
    }

    /** @return list<string> */
    private static function biblioteca(string $html): array
    {
        return array_values(array_filter(self::BIBLIOTECA, static fn(string $a): bool => str_contains($html, $a)));
    }

    public function testLayoutProprioComTopbarSoRecebeAsCoresDaTopbar(): void
    {
        $layout = (string)file_get_contents(self::FIXTURE . '/layout-alternativo.html');
        $inserir = $this->pdo()->prepare("INSERT INTO layouts (nome, id, language, html, css, framework_css, status) VALUES ('Fictício', ?, 'pt-br', ?, ?, 'tailwindcss', 'A')");
        $pagina = $this->pdo()->prepare("INSERT INTO paginas (layout_id, nome, id, language, caminho, tipo, html, framework_css, status) VALUES (?, 'Fictício', ?, 'pt-br', ?, 'sistema', ?, 'tailwindcss', 'A')");
        foreach (['proprio' => $layout, 'com-marca' => str_replace('<html lang="pt-br">', '<html lang="pt-br" data-c2f-aparencias="1">', $layout)] as $id => $html) {
            $inserir->execute(["layout-ficticio-$id", $html, file_get_contents(self::FIXTURE . '/layout-alternativo.css')]);
            $pagina->execute(["layout-ficticio-$id", "painel-$id", "painel-$id/", file_get_contents(self::FIXTURE . '/painel-alternativo.html')]);
        }
        $this->preferir('classic');

        $paginas = [];
        foreach ([false, true] as $flag) {
            $paginas[] = $html = $this->servir('painel-proprio/', $flag);
            self::assertStringContainsString('data-admin-topbar', $html);
            self::assertSame([], self::biblioteca($html), 'a biblioteca de controles alcança selects, abas, máscaras e foco do projeto');
            self::assertStringNotContainsString('controlesTextos', $html);
            self::assertNull(self::atributo($html));
            self::assertStringNotContainsString('data-c2f-css-role="appearance"', $html);
            self::assertStringContainsString('<select id="tam" name="tam" class="ui dropdown">', $html);

            // Só regras das utilities com papel, depois do CSS autoral, e os papéis com especificidade zero.
            self::assertSame(1, preg_match('~<style data-c2f-css-role="topbar">(.*?)</style>~s', $html, $m));
            self::assertGreaterThan(strpos($html, '.loja-select'), strpos($html, 'data-c2f-css-role="topbar"'));
            preg_match_all('/(?:^|[{}])\s*+([^@{}][^{}]*)\{/', $m[1], $seletores);
            self::assertGreaterThan(40, count($seletores[1]));
            foreach ($seletores[1] as $seletor) {
                if (trim($seletor) !== ':where(:root)') self::assertMatchesRegularExpression('/^\.[^\s>+~,]*\\\\\[var\\\\\(--c2fc-[^\s>+~]*$/', trim($seletor));
            }
            // Toda classe da topbar com papel está na folha.
            preg_match_all('/(?<=[\s"])[^\s"]*-\[var\(--c2fc-[^\s"]*/', substr($html, (int)strpos($html, '<header data-admin-topbar')), $classes);
            self::assertGreaterThan(10, count(array_unique($classes[0])));
            foreach (array_unique($classes[0]) as $classe) self::assertStringContainsString('.' . $classe, str_replace('\\', '', $m[1]), $classe);
        }
        $limpar = static fn(string $h): string => (string)preg_replace('/[0-9a-f]{64}/', '', $h);
        self::assertSame($limpar($paginas[0]), $limpar($paginas[1]), 'sem a marca, a flag não muda a página');

        // Quem adere pela marca: nada com a flag desligada; com ela, biblioteca, atributo e seletor.
        self::assertSame([], self::biblioteca($this->servir('painel-com-marca/', false)));
        $aderiu = $this->servir('painel-com-marca/', true);
        self::assertSame(self::BIBLIOTECA, self::biblioteca($aderiu));
        self::assertSame('classic', self::atributo($aderiu));
        self::assertStringContainsString('&quot;aparencia&quot;:{&quot;atual&quot;:&quot;classic&quot;', $aderiu);
        self::assertStringNotContainsString('data-c2f-css-role="topbar"', $aderiu);

        // Layout que o projeto lista segue com a biblioteca inteira, pelo caminho de sempre.
        $listado = $this->servir('painel-proprio/', false, true, ['project-controles-layouts' => ['layout-ficticio-proprio']]);
        self::assertSame(self::BIBLIOTECA, self::biblioteca($listado));
        self::assertStringNotContainsString('data-c2f-css-role="topbar"', $listado);
    }

    public function testHtmlProprioNoMesmoIdNaoMudaComAparenciaNemComAtualizacaoDoCore(): void
    {
        // Projeto fictício: página inicial com o ID e a rota do Core, layout próprio e tema.
        $recursos = $this->dir . '/projeto/resources';
        $gravar = static function (string $arquivo, string|array $conteudo) use ($recursos): void {
            if (!is_dir(dirname("$recursos/$arquivo"))) mkdir(dirname("$recursos/$arquivo"), 0777, true);
            file_put_contents("$recursos/$arquivo", is_array($conteudo) ? json_encode($conteudo) : $conteudo);
        };
        mkdir($this->dir . '/projeto/modulos', 0777, true);
        $gravar('resources.map.php', "<?php\n\$resources = ['languages' => ['pt-br' => ['name' => 'Português', 'data' => ['layouts' => 'layouts.json', 'pages' => 'pages.json'], 'version' => '1']]];\nreturn \$resources;\n");
        $gravar('pt-br/layouts.json', [['name' => 'Vitrine fictícia', 'id' => 'layout-vitrine-ficticia', 'framework_css' => 'tailwindcss', 'version' => '1.0']]);
        $gravar('pt-br/layouts/layout-vitrine-ficticia/layout-vitrine-ficticia.html', "<!DOCTYPE html>\n<html lang=\"pt-br\">\n<head>\n<!-- pagina#titulo -->\n<!-- pagina#css -->\n<!-- pagina#js -->\n</head>\n<body class=\"vitrine-ficticia\">\n@[[pagina#corpo]]@\n</body>\n</html>\n");
        $gravar('pt-br/pages.json', [['name' => 'Início fictício', 'id' => 'pagina-raiz-do-sistema', 'layout' => 'layout-vitrine-ficticia', 'path' => '/', 'type' => 'page', 'without_permission' => true, 'framework_css' => 'tailwindcss', 'version' => '1.0']]);
        $gravar('pt-br/pages/pagina-raiz-do-sistema/pagina-raiz-do-sistema.html', "<main id=\"inicio-ficticio\"><h1>Loja de exemplo</h1></main>\n");
        $gravar('pt-br/pages/pagina-raiz-do-sistema/pagina-raiz-do-sistema.css', "#inicio-ficticio { color: #123456; }\n");
        $gravar('themes/themes.json', [['owner' => 'ficticio', 'id' => 'marca', 'name' => 'Marca', 'contexts' => 'admin']]);
        $gravar('themes/marca/marca.css', (string)file_get_contents(self::FIXTURE . '/marca.css'));
        $gravar('pt-br/themes/themes.json', [['owner' => 'ficticio', 'id' => 'marca', 'name' => 'Marca (português)']]);
        $gravar('pt-br/themes/marca/marca.css', (string)file_get_contents(self::FIXTURE . '/marca.pt-br.css'));
        copy(CONN2FLOW_GESTOR_ROOT . '/resources/tables_config.json', "$recursos/tables_config.json");

        $linhas = fn(): array => [
            $this->pdo()->query("SELECT id, language, caminho, layout_id, html, css, css_precompiled, project, user_modified, system_updated, html_updated, versao, checksum FROM paginas WHERE id='pagina-raiz-do-sistema' ORDER BY language")->fetchAll(PDO::FETCH_ASSOC),
            $this->pdo()->query("SELECT id, language, html, css, project, user_modified, versao, checksum FROM layouts WHERE id IN ('layout-vitrine-ficticia', 'layout-pagina-simples') ORDER BY id, language")->fetchAll(PDO::FETCH_ASSOC),
        ];
        $sincronizar = fn(string $dados, string $projeto): string => $this->php(self::FIXTURE . '/sincronizar.php', CONN2FLOW_ROOT, $this->banco(), $dados, $projeto);
        $core = CONN2FLOW_GESTOR_ROOT . '/db/data';
        $doCore = $linhas()[0];

        $this->php('gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php', '--project-path=' . $this->dir . '/projeto', '--skip-css', '--no-assets');
        $sincronizar($this->dir . '/projeto/db/data', 'loja-ficticia');

        $inicial = $linhas();
        $propria = array_column($inicial[0], null, 'language')['pt-br'];
        self::assertSame("<main id=\"inicio-ficticio\"><h1>Loja de exemplo</h1></main>\n", str_replace("\r\n", "\n", $propria['html']));
        self::assertSame(['layout-vitrine-ficticia', 'loja-ficticia', 0], [$propria['layout_id'], $propria['project'], (int)$propria['user_modified']]);
        self::assertCount(count($doCore), $inicial[0], 'sobrescreve a linha do Core, sem duplicar');
        self::assertNotSame(array_column($doCore, null, 'language')['pt-br']['html'], $propria['html']);

        // Host, CSRF e versão de asset são da requisição; o resto da página pública tem de ser idêntico.
        $publica = function (bool $sessao): string {
            $html = $this->servir('/', true, $sessao);
            self::assertStringContainsString('<body class="vitrine-ficticia">', $html);
            self::assertStringContainsString('<h1>Loja de exemplo</h1>', $html);
            self::assertStringNotContainsString('c2f-welcome', $html);
            self::assertNull(self::atributo($html));
            self::assertStringNotContainsString('data-c2f-css-role="appearance"', $html);
            self::assertStringNotContainsString('data-c2f-css-role="topbar"', $html);
            return (string)preg_replace('/\b[0-9a-f]{64}\b/', '', $html);
        };
        $referencia = [$publica(false), $publica(true)];

        foreach (['light', 'dark'] as $tema) self::temaDaFonte($this->pdo(), $tema);
        $folhas = [];
        foreach (['original', 'light', 'dark', 'classic', 'ficticio:marca', 'original'] as $tema) {
            $this->preferir($tema);
            $painel = $this->servir('dashboard/', true);
            self::assertSame($tema, self::atributo($painel));
            self::assertStringContainsString('html[data-c2f-appearance="ficticio:marca"]', $painel);
            $folhas[] = hash('sha256', (string)preg_replace('/\b[0-9a-f]{64}\b|data-c2f-appearance="[^"]*"/', '', substr($painel, 0, (int)strpos($painel, '<body'))));
            self::assertSame($referencia, [$publica(false), $publica(true)], $tema);
            self::assertSame($inicial, $linhas(), $tema);
        }
        self::assertCount(1, array_unique($folhas), 'trocar o tema muda só o atributo, não o CSS entregue');

        // Atualização do Core depois do projeto, duas vezes, com o Clássico em uso.
        $this->preferir('classic');
        foreach ([1, 2] as $vez) {
            $saida = $sincronizar($core, '');
            $resumo = json_decode(substr($saida, (int)strrpos($saida, '@@') + 2), true)['paginas'];
            self::assertGreaterThan(100, $resumo['same'] + $resumo['updated'], 'o Core percorreu as páginas dele');
            self::assertSame($inicial, $linhas(), "ressincronização $vez do Core");
            self::assertSame($referencia, [$publica(false), $publica(true)]);
            self::assertSame('classic', self::atributo($this->servir('dashboard/', true)));
        }
    }
}

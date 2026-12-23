<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-419: página do painel em `?paginaIframe=sim` com o gestor_roteador real sobre SQLite. O layout mínimo entra no lugar
 * do layout da página; o tema só vale quando o layout trocado declara `data-c2f-aparencias="1"`.
 */
final class Req419IframeAparenciaTest extends TestCase
{
    private const FIXTURE = CONN2FLOW_ROOT . '/tests/Fixtures';
    private string $dir;
    private string $host;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite required');
        $sufixo = bin2hex(random_bytes(6));
        $this->dir = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req419-' . $sufixo;
        $this->host = "req373-$sufixo.invalid";
        mkdir($this->dir);
        mkdir($this->auth() . '/chaves/gestor', 0700, true);
        $this->php('cli/c2f.php', 'demo:build-sqlite', '--output=' . $this->dir . '/seed.sqlite');
        file_put_contents($this->auth() . '/.env', "DB_CONNECTION=sqlite\nDB_DATABASE=\"{$this->dir}/seed.sqlite\"\nLANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\n"
            . "OPENSSL_PASSWORD=req373-test-only\nUSUARIO_HASH_PASSWORD=req373-test-only\n");
        $this->pdo()->prepare("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (1, 'admin_appearance', ?)")->execute(['dark']);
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

    private function pdo(): PDO { return new PDO('sqlite:' . $this->dir . '/seed.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }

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

    private function janela(string $rota, bool $flag = true, bool $sessao = true, array $gestor = []): string
    {
        $html = $this->php(self::FIXTURE . '/req419/render.php', CONN2FLOW_ROOT, $this->host, $rota,
            json_encode(['usuario' => $sessao, 'env' => ['ADMIN_APPEARANCE_ENABLED' => $flag ? 'true' : 'false'], 'gestor' => (object)$gestor]));
        return (string)preg_replace('/\b[0-9a-f]{64}\b/', '', $html);
    }

    private function layout(string $id, string $de, string $para): void
    {
        $this->pdo()->prepare('UPDATE layouts SET html=REPLACE(html, ?, ?) WHERE id=?')->execute([$de, $para, $id]);
    }

    private static function semTema(string $html, string $caso): void
    {
        self::assertStringContainsString('</html>', $html, $caso);
        self::assertStringNotContainsString('data-c2f-aparencias', $html, $caso);
        self::assertStringNotContainsString('<html data-c2f-appearance', $html, $caso);
        self::assertStringNotContainsString('data-c2f-css-role="appearance"', $html, $caso);
    }

    public function testJanelaSegueOTemaDoLayoutQueAPaginaTeriaForaDela(): void
    {
        foreach (['admin-arquivos/', 'admin-arquivos/adicionar/'] as $rota) {
            $html = $this->janela($rota);
            self::assertSame(1, preg_match('/<html[^>]*>/', $html, $m));
            self::assertSame('<html data-c2f-appearance="dark" data-c2f-aparencias="1">', $m[0], $rota);
            self::assertStringNotContainsString('<aside', $html, 'segue o layout mínimo');
            // Uma folha só, depois do CSS dos controles e da página, com a regra do <body> antes dos temas.
            self::assertSame(1, substr_count($html, '<style data-c2f-css-role="appearance">'));
            $ordem = array_map(static fn(string $t) => strpos($html, $t), ['interface/controles.css', 'body.c2f-arquivos-iframe', 'data-c2f-css-role="appearance"', '> body) { background-color: var(--c2fc-fundo)', 'html[data-c2f-appearance="dark"]', '</head>']);
            self::assertNotContains(false, $ordem, $rota);
            $crescente = $ordem;
            sort($crescente);
            self::assertSame($crescente, $ordem, $rota);

            // Sem a flag, nada: e o que ela acrescenta é só o que está acima.
            $desligada = $this->janela($rota, false);
            self::semTema($desligada, $rota);
            $sem = (string)preg_replace(['/<html data-c2f-appearance="dark" data-c2f-aparencias="1">/', '~<style data-c2f-css-role="appearance">.*?</style>\s*~s'], ['<html>', ''], $html);
            $linhas = static fn(string $h): array => array_values(array_filter(array_map('trim', explode("\n", $h)), 'strlen'));
            self::assertSame($linhas($desligada), $linhas($sem), "$rota: o resto da página é o mesmo");
        }
    }

    public function testSemAdesaoDoLayoutOriginalNadaMuda(): void
    {
        // Parâmetro da requisição não decide: a barra do site usa o próprio layout mínimo.
        self::semTema($this->janela('dashboard-site-toolbar/'), 'barra do site');
        $this->layout('layout-administrativo-tailwind', ' data-c2f-aparencias="1"', '');
        $semAdesao = $this->janela('admin-arquivos/');
        self::semTema($semAdesao, 'layout do painel copiado por projeto, sem a marca');
        self::assertSame($this->janela('admin-arquivos/', false), $semAdesao);
    }

    public function testVisitanteNaoRecebeTema(): void
    {
        $this->pdo()->exec("UPDATE paginas SET sem_permissao=1 WHERE id='admin-arquivos'");
        self::assertStringNotContainsString('data-c2f-appearance="dark"', $this->janela('admin-arquivos/', true, false));
    }

    public function testValeOLayoutResolvidoPeloProjeto(): void
    {
        $copiar = $this->pdo()->prepare("INSERT INTO layouts (nome, id, language, html, css, framework_css, status) SELECT 'Fictício', ?, language, REPLACE(html, ?, ?), '', 'tailwindcss', 'A' FROM layouts WHERE id='layout-administrativo-tailwind' AND language='pt-br'");
        $copiar->execute(['layout-administrativo-tailwind-loja', ' data-c2f-aparencias="1"', '']);
        $copiar->execute(['painel-loja', 'x-nada', 'x-nada']);
        $trocar = fn(string $id): array => ['project-paginas-layout' => ['admin-arquivos' => $id]];
        self::semTema($this->janela('admin-arquivos/', true, true, $trocar('layout-administrativo-tailwind-loja')), 'página levada a um layout sem a marca');
        // Layout com nome próprio abre no layout de iframe do Fomantic, que não recebe tema.
        self::semTema($this->janela('admin-arquivos/', true, true, $trocar('painel-loja')), 'layout de iframe Fomantic');

        // Só a troca leva ao painel: a biblioteca de controles entra junto, antes do CSS da página.
        $this->pdo()->exec("UPDATE paginas SET layout_id='painel-loja' WHERE id='admin-arquivos'");
        $html = $this->janela('admin-arquivos/', true, true, $trocar('layout-administrativo-tailwind'));
        self::assertStringContainsString('<html data-c2f-appearance="dark" data-c2f-aparencias="1">', $html);
        self::assertGreaterThan(strpos($html, 'interface/controles.css'), strpos($html, 'body.c2f-arquivos-iframe'));
        self::assertNotFalse(strpos($html, 'interface/controles.css'));
    }
}

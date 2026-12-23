<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('ASSET_VERSIONS_NO_AUTORUN')) define('ASSET_VERSIONS_NO_AUTORUN', true);
require_once CONN2FLOW_ROOT . '/gestor/controladores/agents/arquitetura/atualizacao-versoes-assets.php';
require_once CONN2FLOW_ROOT . '/gestor/bibliotecas/instalacao-manifesto.php';
require_once CONN2FLOW_ROOT . '/gestor/bibliotecas/gestor.php';
require_once CONN2FLOW_ROOT . '/gestor/bibliotecas/recursos.php';

/**
 * `assets/asset-versions.json` chega do Core e do projeto. A entrega de um não pode apagar nem congelar os tokens do
 * outro: o JS novo do Core ficava no ar com o `?v=` antigo até um Ctrl+F5.
 */
final class AssetVersionsMesclaTest extends TestCase
{
    private const ARQUIVO = '/assets/asset-versions.json';

    private string $raiz;
    private string $core;
    private string $projeto;
    private string $destino;
    private mixed $gestorAnterior;

    protected function setUp(): void
    {
        $this->gestorAnterior = $GLOBALS['_GESTOR'] ?? null;
        $this->raiz = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-mescla-' . bin2hex(random_bytes(5));
        $this->core = $this->raiz . '/repo/gestor';
        $this->projeto = $this->raiz . '/projeto/gestor';
        $this->destino = $this->raiz . '/destino';
        mkdir($this->destino, 0777, true);
        foreach (['interface/interface.js', 'global/global.js', 'dashboard/dashboard.js', 'modulos/core.js', 'templates/core.js'] as $f) {
            $this->gravar($this->core . '/assets/' . $f, 'core 1');
        }
        $this->gravar($this->core . '/gestor.php', '<?php');
        $this->gravar($this->core . '/bibliotecas/gestor.php', '<?php');
        $this->gravar($this->core . '/db/data/CoreData.json', '[]');
        foreach (['site/site.js', '3d-catalog/3d.js', 'modulos/projeto.js', 'templates/projeto.js'] as $f) {
            $this->gravar($this->projeto . '/assets/' . $f, 'projeto 1');
        }
        $this->tokens($this->core);
        $this->tokens($this->projeto);
    }

    protected function tearDown(): void
    {
        if ($this->gestorAnterior === null) unset($GLOBALS['_GESTOR']);
        else $GLOBALS['_GESTOR'] = $this->gestorAnterior;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->raiz, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        rmdir($this->raiz);
    }

    private function gravar(string $arquivo, string $conteudo): void
    {
        if (!is_dir(dirname($arquivo))) mkdir(dirname($arquivo), 0777, true);
        file_put_contents($arquivo, $conteudo);
    }

    /** Gera os tokens da origem, como o build faz, e devolve o manifesto. */
    private function tokens(string $gestor): array
    {
        asset_versions_update($gestor, false, true);
        return $this->ler($gestor);
    }

    private function ler(string $gestor): array
    {
        return json_decode((string)file_get_contents($gestor . self::ARQUIVO), true, 512, JSON_THROW_ON_ERROR);
    }

    /** URL que o runtime emite com o manifesto do destino (mesma leitura do `config.php`). */
    private function url(string $asset, ?string $dono): string
    {
        $m = $this->ler($this->destino);
        $GLOBALS['_GESTOR'] = ['asset-versions' => $m, 'asset-version' => $m['system'], 'url-raiz' => '/'] + (array)$this->gestorAnterior;
        preg_match('/\?v=([^"\'&]+)/', recursos_tag_js($asset, gestor_asset_version($dono)), $v);
        self::assertNotEmpty($v, 'a tag emitida precisa do ?v=');
        return $v[1];
    }

    /** @param callable(string): void $entregarCore @param callable(): void $entregarProjeto */
    private function cenario(callable $entregarCore, callable $entregarProjeto): void
    {
        $entregarCore('1');
        $entregarProjeto();
        $core = $this->ler($this->core)['owners'];
        $projeto = $this->ler($this->projeto)['owners'];
        $antes = $this->ler($this->destino);

        foreach (['interface', 'global', 'dashboard'] as $dono) self::assertSame($core[$dono], $antes['owners'][$dono]);
        foreach (['site', '3d-catalog'] as $dono) self::assertSame($projeto[$dono], $antes['owners'][$dono]);
        self::assertSame(['core' => $core, 'projeto' => $projeto], $antes['layers']);
        $urlInterface = $this->url('interface/interface.js', 'interface');
        $urlGeral = $this->url('global/admin-topbar.js', null);

        // Só o Core muda, inclusive em `templates`, que o projeto também tem.
        $this->gravar($this->core . '/assets/interface/interface.js', 'core 2');
        $this->gravar($this->core . '/assets/templates/core.js', 'core 2');
        $novo = $this->tokens($this->core)['owners'];
        self::assertNotSame($core['interface'], $novo['interface']);
        $entregarCore('2');
        $depois = $this->ler($this->destino);

        self::assertSame('core 2', file_get_contents($this->destino . '/assets/interface/interface.js'));
        self::assertSame($novo['interface'], $this->url('interface/interface.js', 'interface'));
        self::assertNotSame($urlInterface, $this->url('interface/interface.js', 'interface'));
        self::assertNotSame($urlGeral, $this->url('global/admin-topbar.js', null));
        self::assertNotSame($antes['owners']['templates'], $depois['owners']['templates']);
        foreach (['global', 'dashboard', 'site', '3d-catalog', 'modulos'] as $dono) {
            self::assertSame($antes['owners'][$dono], $depois['owners'][$dono], "{$dono} não mudou e não pode perder o cache");
        }
        self::assertSame($projeto, $depois['layers']['projeto']);

        // O deploy do projeto em seguida não devolve o token antigo do Core e, repetido, não muda nada.
        $entregarProjeto();
        self::assertSame($depois, $this->ler($this->destino));

        $this->gravar($this->projeto . '/assets/site/site.js', 'projeto 2');
        $site = $this->tokens($this->projeto)['owners']['site'];
        $entregarProjeto();
        self::assertSame($site, $this->ler($this->destino)['owners']['site']);
        self::assertSame($novo['interface'], $this->ler($this->destino)['owners']['interface']);
    }

    /** Entrega pelo servidor: `project:deploy` (API) e atualização por release usam as mesmas duas funções. */
    private function aplicar(string $camada, string $origem, string $modo, string $versao): array
    {
        $pacote = $this->raiz . '/pacote-' . bin2hex(random_bytes(4));
        $this->copiar($origem, $pacote);
        $plano = instalacao_planejar($this->destino, $camada, instalacao_mapa($pacote), true);
        $snapshot = $this->raiz . '/snapshot-' . $camada . $versao . '/';
        instalacao_snapshot_criar($this->destino, $plano, $snapshot);
        $r = instalacao_aplicar($this->destino, $pacote, $camada, $plano, $versao, $modo);
        if ($modo === 'preparar') $this->copiar($pacote, $this->destino); // o atualizador move o staging depois
        self::assertNotContains('assets/asset-versions.json', array_column($r['choques'], 'caminho'));
        self::assertSame(hash_file('sha256', $this->destino . self::ARQUIVO), instalacao_manifesto_ler($this->destino, $camada)['arquivos']['assets/asset-versions.json']);
        return [$snapshot, $r];
    }

    private function copiar(string $de, string $para): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($de, FilesystemIterator::SKIP_DOTS)) as $f) {
            $this->gravar($para . substr(str_replace('\\', '/', $f->getPathname()), strlen($de)), (string)file_get_contents($f->getPathname()));
        }
    }

    public function testEntregaPeloServidorMesclaPorCamada(): void
    {
        $this->cenario(
            fn (string $v) => $this->aplicar('core', $this->core, 'preparar', $v),
            fn () => $this->aplicar('projeto', $this->projeto, 'copiar', bin2hex(random_bytes(3)))
        );
    }

    public function testRollbackDevolveOManifestoAnterior(): void
    {
        $this->aplicar('core', $this->core, 'preparar', '1');
        $antes = file_get_contents($this->destino . self::ARQUIVO);
        [$snapshot] = $this->aplicar('projeto', $this->projeto, 'copiar', '1');
        self::assertNotSame($antes, file_get_contents($this->destino . self::ARQUIVO));
        instalacao_snapshot_restaurar($this->destino, $snapshot);
        self::assertSame($antes, file_get_contents($this->destino . self::ARQUIVO));
    }

    public function testOverlayNaoTomaOsTokensDoProjetoNemDoCore(): void
    {
        $this->aplicar('core', $this->core, 'preparar', '1');
        $this->aplicar('projeto', $this->projeto, 'copiar', '1');
        $overlay = $this->raiz . '/overlay';
        $this->gravar($overlay . '/assets/widget/w.js', 'overlay');
        $this->tokens($overlay);
        $antes = $this->ler($this->destino)['owners'];
        $this->aplicar('overlay', $overlay, 'copiar', '1');
        self::assertSame($antes + $this->ler($overlay)['owners'], array_replace($antes, $this->ler($this->destino)['owners']));
        self::assertSame(['core', 'overlay', 'projeto'], array_keys($this->ler($this->destino)['layers']));
    }

    /** Destinos de hoje: o arquivo é o do projeto, sem camadas. A primeira entrega do Core já corrige sem perder nada. */
    public function testDestinoAntigoSemCamadasNaoPerdeChaves(): void
    {
        copy($this->projeto . self::ARQUIVO, $this->copiaInicial());
        $this->aplicar('core', $this->core, 'preparar', '1');
        $m = $this->ler($this->destino)['owners'];
        $core = $this->ler($this->core)['owners'];
        $projeto = $this->ler($this->projeto)['owners'];
        self::assertSame($core, array_intersect_key($m, $core));
        self::assertSame([$projeto['3d-catalog'], $projeto['site']], [$m['3d-catalog'], $m['site']]);
    }

    public function testManifestoInvalidoNoDestinoNaoImpedeAEntrega(): void
    {
        file_put_contents($this->copiaInicial(), '{quebrado');
        $this->aplicar('core', $this->core, 'preparar', '1');
        self::assertSame($this->ler($this->core)['owners'], $this->ler($this->destino)['owners']);
    }

    public function testPacoteInvalidoMantemOInstalado(): void
    {
        $this->aplicar('core', $this->core, 'preparar', '1');
        $antes = file_get_contents($this->destino . self::ARQUIVO);
        $log = ini_set('error_log', $this->raiz . '/erros.log');
        foreach (['copiar' => 'projeto', 'preparar' => 'core'] as $modo => $camada) {
            $pacote = $this->raiz . '/invalido-' . $modo;
            $this->gravar($pacote . self::ARQUIVO, '{quebrado');
            instalacao_aplicar($this->destino, $pacote, $camada, instalacao_planejar($this->destino, $camada, instalacao_mapa($pacote), false), '2', $modo);
            self::assertSame($modo === 'copiar', is_file($pacote . self::ARQUIVO), 'o staging não pode levar o arquivo quebrado');
            self::assertSame($antes, file_get_contents($this->destino . self::ARQUIVO));
        }
        ini_set('error_log', (string)$log);
        self::assertStringContainsString('não pôde ser mesclado', (string)file_get_contents($this->raiz . '/erros.log'));
    }

    /** A dona "projeto" guarda o hash da mescla dela; o Core novo muda o disco e isso não é edição. */
    public function testRecuperacaoNaoTrataMesclaComoEdicao(): void
    {
        $divergencias = fn (): array => array_column(instalacao_recuperacao_inventario($this->destino, [], ['assets/asset-versions.json']), 'estado');
        $this->aplicar('core', $this->core, 'preparar', '1');
        $this->aplicar('projeto', $this->projeto, 'copiar', '1');
        $this->gravar($this->core . '/assets/interface/interface.js', 'core 2');
        $this->tokens($this->core);
        $this->aplicar('core', $this->core, 'preparar', '2');
        self::assertSame([], $divergencias());

        // gitDeploy: a lista completa cita o arquivo, o pacote parcial não o traz.
        $antes = $this->ler($this->destino);
        $parcial = $this->raiz . '/parcial';
        $this->gravar($parcial . '/assets/site/site.js', 'projeto 1');
        $plano = instalacao_planejar($this->destino, 'projeto', instalacao_mapa($parcial), false, null, instalacao_mapa($this->projeto));
        instalacao_aplicar($this->destino, $parcial, 'projeto', $plano, '3');
        self::assertSame([$antes, []], [$this->ler($this->destino), $divergencias()]);

        unlink($this->destino . self::ARQUIVO);
        self::assertSame(['ausente'], $divergencias());
    }

    private function copiaInicial(): string
    {
        @mkdir($this->destino . '/assets', 0777, true);
        return $this->destino . self::ARQUIVO;
    }

    /** Os scripts de verdade, com rsync, num destino local descartável. */
    public function testScriptsDeSincronizacaoMesclamPorCamada(): void
    {
        $bash = $this->prepararScripts();
        $this->cenario(
            fn (string $v) => $this->rodar($bash, 'sync-core-to-project.sh', $v === '1' ? '' : '--core-only'),
            fn () => $this->rodar($bash, 'synchronize-project.sh', '')
        );
        // O cwRsync expande curingas da linha de comando com a pasta atual: nada fora das duas origens pode chegar.
        $raizes = array_values(array_diff(scandir($this->destino), ['.', '..']));
        self::assertSame(['assets', 'bibliotecas', 'controladores', 'db', 'gestor.php'], $raizes);

        // Sem `--core-only` (`project:update-all`): mesmo resultado.
        $antes = $this->ler($this->destino);
        $this->rodar($bash, 'sync-core-to-project.sh', '');
        self::assertSame($antes, $this->ler($this->destino));
    }

    private function prepararScripts(): string
    {
        $bash = 'bash';
        if (PHP_OS_FAMILY === 'Windows') {
            $bash = getenv('ProgramFiles') . '\\Git\\bin\\bash.exe';
            if (!is_file($bash)) self::markTestSkipped('Git Bash ausente.');
        }
        exec('"' . $bash . '" -lc "command -v rsync && command -v jq && command -v php" 2>&1', $saida, $codigo);
        if ($codigo !== 0) self::markTestSkipped('rsync, jq ou php ausente no bash.');
        foreach ([
            'ai-workspace/en/scripts/lib/project-transport.sh',
            'ai-workspace/en/scripts/projects/sync-core-to-project.sh',
            'ai-workspace/en/scripts/projects/synchronize-project.sh',
            'gestor/controladores/agents/arquitetura/atualizacao-versoes-assets.php',
            'gestor/bibliotecas/instalacao-manifesto.php',
        ] as $f) {
            $this->gravar($this->raiz . '/repo/' . $f, (string)file_get_contents(CONN2FLOW_ROOT . '/' . $f));
        }
        $this->gravar($this->raiz . '/repo/dev-environment/data/environment.json', (string)json_encode(['devProjects' => [
            'alvo' => ['path' => $this->projeto, 'target' => $this->destino, 'local' => true],
        ]]));
        return $bash;
    }

    private function rodar(string $bash, string $script, string $opcoes): void
    {
        if (str_starts_with($script, 'sync-core')) $opcoes .= ' --skip-resources';
        // `/c/...`: pelo caminho com `C:` o Git Bash devolve o apelido `/tmp`, que o rsync do Chocolatey não enxerga.
        $repo = preg_replace_callback('/^([A-Za-z]):/', static fn (array $m): string => '/' . strtolower($m[1]), $this->raiz) . '/repo';
        $cmd = '"' . $bash . '" -l "' . $repo . '/ai-workspace/en/scripts/projects/' . $script . '" --project alvo ' . $opcoes . ' 2>&1';
        exec($cmd, $saida, $codigo);
        self::assertSame(0, $codigo, implode("\n", $saida));
    }
}

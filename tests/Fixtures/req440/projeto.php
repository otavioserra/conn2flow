<?php
declare(strict_types=1);

/**
 * REQ-440: monta um projeto fictício numa CÓPIA temporária do Gestor e gera as folhas com o Tailwind real.
 *
 *   php projeto.php criar <gestor> <banco>     layouts, páginas, uma folha por recurso, ativação e bundle
 *   php projeto.php gerar <gestor> <banco>     regenera o bundle a partir do banco, como o css:rebuild
 */
if (PHP_SAPI !== 'cli') exit(1);
[, $acao, $gestor, $banco] = $argv;
$gestor = rtrim(str_replace('\\', '/', (string)realpath($gestor)), '/');
if ($gestor === '' || !str_contains($gestor, '/c2f-req440-')) throw new RuntimeException('Só roda sobre a cópia temporária do Gestor.');
$GLOBALS['GESTOR_DIR'] = $gestor . '/';
$GLOBALS['SYSTEM_PATH'] = dirname($gestor) . '/';
// Quem carrega o build declara o progresso; aqui só interessa o aviso de espera na fila da máquina.
function cliProgress(string $mensagem, bool $forcar = false, bool $detalhe = false): void { fwrite(STDERR, $mensagem . "\n"); }
require $gestor . '/controladores/agents/arquitetura/tailwind-consolidado.php';

$pdo = new PDO("sqlite:$banco", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA busy_timeout=5000');
$central = $gestor . '/assets/tailwindcss/system-input.css';

if ($acao === 'criar') {
    $layout = static fn(string $id): string => '<!DOCTYPE html><html><head><!-- pagina#titulo --><meta name="viewport" content="width=device-width, initial-scale=1"><!-- pagina#css --><!-- pagina#js --></head><body>'
        . '<nav id="menu" data-layout="' . $id . '" class="hidden lg:flex">menu</nav><aside id="lateral" class="lg:p-4 xl:p-8">lateral</aside>@[[pagina#corpo]]@</body></html>';
    $html = '<div id="oculto" class="hidden">x</div><div id="caixa" class="lg:p-4">caixa</div><p id="outro" class="px-2">outro</p>';
    $folha = static fn(string $tabela, string $id, string $html): string => tailwind_consolidado_compilar(["$tabela|pt-br|$id" => [
        'tabela' => $tabela, 'id' => $id, 'html' => $html, 'css' => '', 'fontes' => [], 'safelist' => [],
    ]], $gestor, $central)['css'];

    $novo = $pdo->prepare("INSERT INTO layouts (nome, id, language, html, css, framework_css, css_precompiled) VALUES (?1, ?1, 'pt-br', ?2, '.do-layout{--x:1}', 'tailwindcss', ?3)");
    foreach (['layout-coberto', 'layout-fora'] as $id) {
        $novo->execute([$id, $layout($id), $folha('layouts', $id, $layout($id))]);
        // Em desenvolvimento (que o login sem HTTPS exige) o Gestor só lê o HTML e o CSS do layout do disco.
        @mkdir($pasta = "$gestor/resources/pt-br/layouts/$id", 0777, true);
        file_put_contents("$pasta/$id.html", $layout($id));
        file_put_contents("$pasta/$id.css", '.do-layout{--x:1}');
    }
    // Folha da página só com utilities, como as da época em que cada recurso era compilado sozinho.
    $da_pagina = (string)preg_replace('/^.*?(?=@layer utilities\{)/s', '', $folha('paginas', 'pagina', $html));
    $pagina = $pdo->prepare("INSERT INTO paginas (nome, id, language, caminho, tipo, layout_id, layouts_users_profiles, sem_permissao, framework_css, html, css, css_precompiled)
        VALUES (?1, ?1, 'pt-br', ?2, 'pagina', ?3, ?4, ?7, 'tailwindcss', ?5, '.da-pagina{--x:1}', ?6)");
    foreach ([
        'coberta' => ['layout-coberto', null], 'fora' => ['layout-fora', null],
        'perfil-sai' => ['layout-coberto', '{"administradores":"layout-fora"}'], 'perfil-entra' => ['layout-fora', '{"administradores":"layout-coberto"}'],
        'editor' => ['layout-coberto', null], 'editbar' => ['layout-coberto', null], 'editor-fora' => ['layout-fora', null],
    ] as $id => [$usa, $mapa]) $pagina->execute(["req440-$id", "req440-$id/", $usa, $mapa, $html, $da_pagina, $mapa === null ? 1 : null]);

    @mkdir("$gestor/contents/tailwindcss", 0777, true);
    file_put_contents("$gestor/contents/tailwindcss/consolidado.json", '{"ativo":true,"layouts":["layout-coberto"]}');
}

$colunas = [];
foreach (['layouts', 'paginas', 'componentes', 'templates'] as $tabela) $colunas[$tabela] = array_column($pdo->query("PRAGMA table_info($tabela)")->fetchAll(), 'name');
$layouts = tailwind_consolidado_layouts($gestor);
$recursos = tailwind_consolidado_recursos_banco(static fn(string $sql): iterable => $pdo->query($sql)->fetchAll(), static fn(string $t, string $c): bool => in_array($c, $colunas[$t] ?? [], true), $layouts);
$bundle = tailwind_consolidado_gerar($gestor, $recursos, $layouts, $central);
asset_versions_owner_update($gestor, TAILWIND_CONSOLIDADO_OWNER);
echo json_encode(['bytes' => $bundle['bytes'], 'layouts' => $bundle['manifesto']['layouts'], 'css_hash' => $bundle['manifesto']['css_hash']]);

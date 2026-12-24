<?php
declare(strict_types=1);

/**
 * REQ-430: página pública que aderiu ao tema do site, no Gestor de teste (tests/E2E/apoio/gestor-sqlite.js), e a URL de prévia
 * que um módulo do painel pediria. O Core não tem tela que a emita: aqui a função real roda com a sessão do navegador.
 *
 *   php previa.php preparar <banco> <host>                                    página `sobre/` em pt-br e en, dois temas e a flag no .env
 *   php previa.php padrao <banco> <tema|-> [tema do painel]                   padrão do site (`-` = sem tema) e do painel
 *   php previa.php url <banco> <sessão> <usuário> <idioma> <caminho> [tema]   a URL, na saída padrão
 */
if (PHP_SAPI !== 'cli') exit(1);
[, $acao, $banco] = $argv;
$gestor = str_replace('\\', '/', dirname(__DIR__, 3)) . '/gestor';
$pdo = new PDO("sqlite:$banco", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

if ($acao === 'url') {
    [, , , $sessao, $usuario, $idioma, $caminho] = $argv;
    $_BANCO = ['tipo' => 'sqlite', 'conexao' => $pdo, 'nome' => 'req430', 'host' => ''];
    $_CONFIG['usuario-hash-password'] = 'req399-test-only';   // o do .env de tests/Fixtures/req399/preparar.php
    $_GESTOR = ['ROOT_PATH' => "$gestor/", 'bibliotecas-path' => "$gestor/bibliotecas/", 'usuario-id' => (int)$usuario, 'session-id' => $sessao, 'languages' => ['pt-br', 'en'], 'linguagem-padrao' => 'pt-br', 'linguagem-codigo' => $idioma, 'url-raiz' => '/', 'url-raiz-sem-lang' => '/'];
    foreach (['banco', 'banco-sqlite', 'gestor'] as $b) require_once "$gestor/bibliotecas/$b.php";   // gestor.php traz aparencias.php
    echo aparencia_site_previa_url($caminho, $argv[7] ?? '');
    exit;
}
if ($acao === 'padrao') {
    $pdo->exec("DELETE FROM variaveis WHERE modulo='_sistema' AND grupo='aparencias' AND id='configuracao'");
    $pdo->prepare("INSERT INTO variaveis (modulo, grupo, id, valor, tipo) VALUES ('_sistema', 'aparencias', 'configuracao', ?, 'json')")->execute([json_encode(['padrao_site' => $argv[3] === '-' ? '' : $argv[3]] + (isset($argv[4]) ? ['padrao' => $argv[4]] : []))]);
    exit;
}

$host = $argv[3];
if (preg_match('/^req373-[a-f0-9]+\.invalid$/D', $host) !== 1) exit(1);
file_put_contents("$gestor/autenticacoes/$host/.env", "SITE_THEME_ENABLED=true\nSECURITY_CSP=\"object-src 'none'\"\n", FILE_APPEND);
$css = <<<'CSS'
@font-face { font-family: Local; src: url(/vendor/fomantic-ui/2.9.4/themes/default/assets/fonts/Lato-Regular.woff2); }
body { margin: 0; font-family: Local, sans-serif; background: var(--c2fs-fundo, #ffffff); color: var(--c2fs-tx-corpo, #334155); }
header { padding: 24px; background: var(--c2fs-header-bg, #0f766e); color: var(--c2fs-header-tx, #ffffff); }
main { padding: 32px; }
h1 { color: var(--c2fs-tx-titulo, #0f172a); }
CSS;
// Em desenvolvimento o Gestor lê o layout do disco: o caminho do módulo leva à pasta `site` desta fixture.
$copiar = static function (string $tabela, string $onde, array $trocas) use ($pdo): void {
    $linha = $trocas + $pdo->query("SELECT * FROM $tabela WHERE $onde LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    unset($linha["id_$tabela"]);
    $pdo->prepare("INSERT INTO $tabela (" . implode(', ', array_keys($linha)) . ') VALUES (' . implode(', ', array_fill(0, count($linha), '?')) . ')')->execute(array_values($linha));
};
$pdo->beginTransaction();
foreach (['pt-br' => ['Sobre nós', 'Texto da página.'], 'en' => ['About us', 'Page text.']] as $idioma => [$titulo, $texto]) {
    $copiar('layouts', "id='layout-pagina-simples' AND language='$idioma'", ['id' => 'layout-req430', 'modulo' => '../../tests/Fixtures/req430/site', 'html' => '', 'css' => '', 'css_precompiled' => null, 'css_compiled' => null, 'framework_css' => 'tailwindcss']);
    $copiar('paginas', "id='pagina-raiz-do-sistema' AND language='$idioma'", ['id' => 'pagina-req430', 'nome' => $titulo, 'caminho' => 'sobre/', 'layout_id' => 'layout-req430', 'html' => "<h1>$titulo</h1><p>$texto</p><img src=\"/images/LogomarcaIcone.png\" alt=\"\" width=\"48\"><form action=\"/en/sobre/\"><input name=\"enviado\" value=\"1\"></form>", 'css' => $css, 'css_precompiled' => null, 'css_compiled' => null, 'framework_css' => 'tailwindcss']);
}
$tema = $pdo->prepare("INSERT INTO themes (owner, id, name, contexts, css, status, project) VALUES ('ficticio', ?, ?, 'site', ?, 'A', 'ficticio')");
foreach ([
    'noite' => 'color-scheme: dark; --c2fs-fundo: #0b1020; --c2fs-tx-corpo: #cbd5e1; --c2fs-tx-titulo: #f8fafc; --c2fs-header-bg: #020617; --c2fs-header-tx: #e2e8f0;',
    'sol' => '--c2fs-fundo: #fffbeb; --c2fs-tx-corpo: #44403c; --c2fs-tx-titulo: #7c2d12; --c2fs-header-bg: #9a3412;',
] as $id => $tokens) $tema->execute([$id, ucfirst($id), "html[data-c2f-site-theme=\"ficticio:$id\"] { $tokens }"]);
$pdo->commit();

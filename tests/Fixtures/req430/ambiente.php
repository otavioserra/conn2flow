<?php
declare(strict_types=1);

/**
 * REQ-430: põe os textos de admin-environment das fontes no banco do Gestor de teste (tests/E2E/apoio/gestor-sqlite.js), que
 * nasce dos dados já gerados. O HTML e o CSS compilado o Gestor já lê dos arquivos, em ambiente de desenvolvimento.
 *
 *   php tests/Fixtures/req430/ambiente.php textos <banco> [com-temas]     `com-temas` instala também dois temas de site
 *   php tests/Fixtures/req430/ambiente.php css                            CSS da tela compilado na hora, na saída padrão
 */
if (PHP_SAPI !== 'cli') exit(1);
$raiz = str_replace('\\', '/', dirname(__DIR__, 3));
$modulo = 'admin-environment';
$pasta = "$raiz/gestor/modulos/$modulo";
if ($argv[1] === 'css') {
    require "$raiz/tests/Fixtures/req388/amostra.php";
    echo galeria_tailwind(["$pasta/$modulo.php", "$pasta/$modulo.js", ...array_map(fn($i) => "$pasta/resources/$i/pages/$modulo/$modulo.html", ['pt-br', 'en'])]);
    exit;
}

$dados = json_decode((string)file_get_contents("$pasta/$modulo.json"), true, 512, JSON_THROW_ON_ERROR)['resources'];
$pdo = new PDO("sqlite:{$argv[2]}", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->beginTransaction();
$apagar = $pdo->prepare('DELETE FROM variaveis WHERE modulo=? AND language=? AND id=?');
$texto = $pdo->prepare("INSERT INTO variaveis (modulo, language, id, valor, tipo) VALUES (?, ?, ?, ?, 'string')");
foreach (['pt-br', 'en'] as $idioma) {
    foreach ($dados[$idioma]['variables'] as $v) {
        $apagar->execute([$modulo, $idioma, $v['id']]);
        $texto->execute([$modulo, $idioma, $v['id'], $v['value']]);
    }
}
if (($argv[3] ?? '') === 'com-temas') {
    $tema = $pdo->prepare("INSERT INTO themes (owner, id, name, contexts, css, status, project) VALUES ('ficticio', ?, ?, 'site', ?, 'A', 'ficticio')");
    foreach ([
        ['vitrine', 'Vitrine', '--c2fs-fundo: #fffaf0; --c2fs-secao-alt: #f3e8d2; --c2fs-superficie: #ffffff; --c2fs-borda: #dcc9a3; --c2fs-header-bg: #5b2333; --c2fs-header-tx: #ffffff; --c2fs-footer-bg: #3a1521; --c2fs-footer-tx: #f3e8d2; --c2fs-tx-titulo: #3a1521; --c2fs-tx-corpo: #5f4a50; --c2fs-primaria: #b3261e;'],
        ['nome-longo', 'Tema de site com um nome bem comprido, para conferir a quebra', '--c2fs-primaria: #146c43; --c2fs-header-bg: #0f5132; --c2fs-header-tx: #ffffff;'],
    ] as [$id, $nome, $tokens]) $tema->execute([$id, $nome, 'html[data-c2f-site-theme="ficticio:' . $id . '"] { ' . $tokens . ' }']);
}
$pdo->commit();

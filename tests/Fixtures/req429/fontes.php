<?php
/**
 * REQ-429: põe no banco do teste a página do perfil, os textos dela e o CSS do layout do painel como estão nas fontes, e não
 * nos *Data.json: o que se mede é a árvore atual, sincronizada ou não.   php fontes.php <banco>
 */
if (PHP_SAPI !== 'cli') exit(1);
$gestor = str_replace('\\', '/', dirname(__DIR__, 3)) . '/gestor';
$pdo = new PDO("sqlite:$argv[1]", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ler = fn(string $arquivo): string => str_replace("\r\n", "\n", (string)file_get_contents($arquivo));
$modulo = json_decode($ler("$gestor/modulos/perfil-usuario/perfil-usuario.json"), true, 512, JSON_THROW_ON_ERROR);
$gravar = function (string $sql, array $valores) use ($pdo): int { $q = $pdo->prepare($sql); $q->execute($valores); return $q->rowCount(); };
foreach (['pt-br', 'en'] as $idioma) {
    $n = $gravar("UPDATE paginas SET html=? WHERE id='perfil-usuario' AND language=?", [$ler("$gestor/modulos/perfil-usuario/resources/$idioma/pages/perfil-usuario/perfil-usuario.html"), $idioma]);
    $n += $gravar("UPDATE layouts SET css=? WHERE id='layout-administrativo-tailwind' AND language=?", [$ler("$gestor/resources/$idioma/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.css"), $idioma]);
    if ($n !== 2) throw new RuntimeException("Página ou layout não encontrados: $idioma");
    foreach ($modulo['resources'][$idioma]['variables'] as $v) {
        if (!preg_match('/^(prefs-text-scale|prefs-contrast|sw-contraste)/', $v['id'])) continue;
        $gravar("DELETE FROM variaveis WHERE id=? AND modulo='perfil-usuario' AND language=?", [$v['id'], $idioma]);
        $gravar("INSERT INTO variaveis (id, modulo, language, valor, tipo) VALUES (?, 'perfil-usuario', ?, ?, 'string')", [$v['id'], $idioma, $v['value']]);
    }
}

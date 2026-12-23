<?php
declare(strict_types=1);

/**
 * REQ-399: prepara o Gestor real sobre SQLite para req399-servidor.spec.js. Tudo é temporário e fictício; o servidor é
 * tests/Fixtures/req373/servidor-login.php, que não emite sessão: quem entra é o formulário de /signin/.
 *
 *   php preparar.php criar <pasta> <json: {host: "true"|"false"}>       um banco e um .env por host; o valor é ADMIN_APPEARANCE_ENABLED
 *   php preparar.php preferir <banco> <conta> <valor|-> [chave]          grava a preferência (o tema, sem chave); `-` apaga
 *   php preparar.php ler <banco> <conta>                                 a preferência gravada, ou vazio
 *
 * `preferir` grava direto no banco para montar o ponto de partida, sem passar pela tela nem pelas permissões.
 */
if (PHP_SAPI !== 'cli') exit(1);
$raiz = str_replace('\\', '/', dirname(__DIR__, 3));
[, $acao, $alvo] = $argv;
$abrir = fn(string $banco) => new PDO("sqlite:$banco", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

if ($acao === 'ler') {
    $q = $abrir($alvo)->prepare("SELECT valor FROM usuarios_preferencias WHERE id_usuarios=? AND chave='admin_appearance'");
    $q->execute([(int)$argv[3]]);
    echo $q->fetchColumn();
    exit;
}
if ($acao === 'preferir') {
    $pdo = $abrir($alvo);
    $chave = $argv[5] ?? 'admin_appearance';
    $pdo->prepare('DELETE FROM usuarios_preferencias WHERE id_usuarios=? AND chave=?')->execute([(int)$argv[3], $chave]);
    if ($argv[4] !== '-') $pdo->prepare('INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES (?, ?, ?)')->execute([(int)$argv[3], $chave, $argv[4]]);
    exit;
}

$contas = [901 => 'exemplo@exemplo.test', 902 => 'outra@exemplo.test'];
$pdo = $abrir("$alvo/seed.sqlite");
$inserir = $pdo->prepare("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id, usuario, nome, email, senha, status, versao)
    SELECT ?, id_usuarios_perfis, ?, ?, 'Conta Fictícia', ?, ?, 'A', 1 FROM usuarios WHERE id_usuarios=1");
foreach ($contas as $id => $email) $inserir->execute([$id, "ficticia-$id", $email, $email, password_hash('Senha-Ficticia-399', PASSWORD_ARGON2I)]);

// Os temas das fontes, e não os do ThemesData.json: o que se mede é a árvore atual, sincronizada ou não.
$json = fn(string $arquivo): array => is_file($arquivo) ? json_decode((string)file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR) : [];
$css = fn(string $arquivo): string => str_replace("\r\n", "\n", (string)file_get_contents($arquivo));
$trocas = json_decode(getenv('REQ399_FOLHAS') ?: '{}', true, 8, JSON_THROW_ON_ERROR);
$pdo->exec('DELETE FROM themes; DELETE FROM themes_languages');
$base = $pdo->prepare("INSERT INTO themes (owner, id, name, contexts, css, status, project) VALUES (?, ?, ?, ?, ?, ?, ?)");
$parcela = $pdo->prepare("INSERT INTO themes_languages (owner, language, id, name, css, status, project) VALUES (?, ?, ?, ?, ?, 'A', ?)");
foreach ($json("$raiz/gestor/resources/themes/themes.json") as $t) $base->execute([$t['owner'], $t['id'], $t['name'], $t['contexts'], $css($trocas[$t['id']] ?? "$raiz/gestor/resources/themes/{$t['id']}/{$t['id']}.css"), $t['status'], null]);
foreach (['pt-br', 'en'] as $idioma) foreach ($json("$raiz/gestor/resources/$idioma/themes/themes.json") as $t) $parcela->execute([$t['owner'], $idioma, $t['id'], $t['name'], null, null]);
$base->execute(['ficticio', 'marca', 'Marca Fictícia', 'admin', $css("$raiz/tests/Fixtures/req373/marca.css"), 'A', 'ficticio']);
$pdo = $inserir = $base = $parcela = null;

require "$raiz/gestor/bibliotecas/usuario.php";
$chaves = usuario_openssl_gerar_chaves(['tipo' => 'RSA', 'senha' => 'req399-test-only']);
foreach (json_decode($argv[3], true, 8, JSON_THROW_ON_ERROR) as $host => $flag) {
    if (preg_match('/^req373-[a-f0-9]+\.invalid$/D', $host) !== 1) throw new RuntimeException("Host inválido: $host");
    copy("$alvo/seed.sqlite", "$alvo/$host.sqlite") || throw new RuntimeException('Banco não copiado');
    $auth = "$raiz/gestor/autenticacoes/$host";
    mkdir("$auth/chaves/gestor", 0700, true);
    // DEVELOPMENT_ENV: cookie sem Secure, porque o servidor embutido só fala HTTP.
    file_put_contents("$auth/.env", "DB_CONNECTION=sqlite\nDB_DATABASE=\"$alvo/$host.sqlite\"\nLANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\nDEVELOPMENT_ENV=true\n"
        . "ADMIN_APPEARANCE_ENABLED=$flag\nOPENSSL_PASSWORD=req399-test-only\nUSUARIO_HASH_PASSWORD=req399-test-only\n");
    foreach ($chaves as $nome => $valor) if (!$valor || !file_put_contents("$auth/chaves/gestor/$nome.key", $valor)) throw new RuntimeException('Chaves não geradas');
}

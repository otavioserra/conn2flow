<?php
declare(strict_types=1);

/**
 * REQ-428: completa um banco de tests/Fixtures/req399/preparar.php com o que a sincronização ainda não gerou (as variáveis do
 * seletor, lidas das fontes) e liga ou desliga ACCESS_APPEARANCE_ENABLED no .env temporário do host.
 * Os botões de entrada social aparecem com credenciais fictícias, para a cor deles também ser medida.
 *
 *   php preparar.php <banco> <host> <true|false>
 */
if (PHP_SAPI !== 'cli') exit(1);
[, $banco, $host, $flag] = $argv;
$gestor = dirname(__DIR__, 3) . '/gestor';
if (preg_match('/^req373-[a-f0-9]+\.invalid$/D', $host) !== 1 || !in_array($flag, ['true', 'false'], true)) exit(1);
$pdo = new PDO("sqlite:$banco", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DELETE FROM variaveis WHERE id LIKE 'acesso-aparencia-%'");
$inserir = $pdo->prepare("INSERT INTO variaveis (language, modulo, id, valor, tipo) VALUES (?, '', ?, ?, 'string')");
foreach (['pt-br', 'en'] as $idioma) {
    foreach (json_decode((string)file_get_contents("$gestor/resources/$idioma/variables.json"), true, 512, JSON_THROW_ON_ERROR) as $v) {
        if (str_starts_with($v['id'], 'acesso-aparencia-')) $inserir->execute([$idioma, $v['id'], $v['value']]);
    }
}
file_put_contents("$gestor/autenticacoes/$host/.env", "ACCESS_APPEARANCE_ENABLED=$flag\n"
    . "AUTH_METHOD_GOOGLE_ACTIVE=true\nAUTH_METHOD_GOOGLE_TESTED=true\nOAUTH_GOOGLE_CLIENT_ID=ficticio\nOAUTH_GOOGLE_CLIENT_SECRET=ficticio\nAUTH_METHOD_META_ACTIVE=true\nAUTH_METHOD_META_TESTED=true\nOAUTH_META_APP_ID=ficticio\nOAUTH_META_APP_SECRET=ficticio\n", FILE_APPEND);

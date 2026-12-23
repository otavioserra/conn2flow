<?php
declare(strict_types=1);

/**
 * REQ-378: instalação descartável no ar para `tests/E2E/req378-segredos.spec.js`, com segredos sintéticos gravados,
 * SMTP e provedores HTTPS falsos (`SegredosServidorFalso.php`) e o roteador com rede (`SegredosRouterComRede.php`).
 *
 * Imprime uma linha JSON e atende comandos pelo stdin: `env` (o `.env` em vigor), `restaurar` (volta o `.env`
 * inicial), `perfis-api <ids>` (grava a lista de publicadores), `sem-operacao`, `com-operacao` e `fim`. Nenhum segredo daqui é real.
 */

require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/CadastroHttpIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/ambiente-segredos.php';

$senha = 'OperadorReq378!';
$pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-segredos-' . bin2hex(random_bytes(6));
mkdir($pasta, 0700);
$processos = [];
$app = null;

$subir = static function (array $comando, ?array $ambiente, string $log, ?string $cwd = null) use (&$processos): void {
    $processo = proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $cwd, $ambiente);
    if (!is_resource($processo)) throw new RuntimeException('processo não iniciou');
    fclose($pipes[0]);
    $processos[] = $processo;
};
$porta = static function (string $modo) use ($pasta): string {
    for ($i = 0; $i < 100 && !is_file("$pasta/$modo.porta"); $i++) usleep(50000);

    return (string)file_get_contents("$pasta/$modo.porta");
};

try {
    file_put_contents($pasta . '/ssl.cnf', "[req]\ndistinguished_name=dn\n[dn]\n[ext]\nbasicConstraints=critical,CA:TRUE\n"
        . "keyUsage=critical,digitalSignature,keyCertSign\nsubjectKeyIdentifier=hash\n"
        . "subjectAltName=DNS:challenges.cloudflare.com,DNS:www.google.com,DNS:oauth2.googleapis.com,DNS:graph.facebook.com\n");
    $config = ['config' => $pasta . '/ssl.cnf', 'digest_alg' => 'sha256', 'x509_extensions' => 'ext', 'private_key_bits' => 2048];
    $chaveFalsa = openssl_pkey_new($config);
    openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'falso.invalid'], $chaveFalsa, $config), null, $chaveFalsa, 2, $config), $publico);
    openssl_pkey_export($chaveFalsa, $privado, null, $config);
    file_put_contents($pasta . '/tls.pem', $publico . $privado);

    foreach (['smtp', 'https'] as $modo) {
        $subir([PHP_BINARY, __DIR__ . '/SegredosServidorFalso.php', $modo, $pasta], null, "$pasta/$modo.log");
    }

    $segredos = [];
    foreach (ambiente_segredos_catalogo() as $campo => $chave) $segredos[$chave] = 'SEG-SINT-' . $campo . '-' . bin2hex(random_bytes(8));
    $inicial = $segredos + [
        'SIGNUP_PUBLIC_ENABLED' => 'false', 'APP_ENV' => 'development', 'SITE_NAME' => 'Ambiente de teste',
        'EMAIL_HOST' => '127.0.0.1', 'EMAIL_PORT' => $porta('smtp'), 'EMAIL_USER' => 'conta@salvo.invalid',
        'EMAIL_SECURE' => 'none', 'EMAIL_FROM' => 'de@salvo.invalid', 'EMAIL_FROM_NAME' => 'Teste',
        'CAPTCHA_PROVIDER' => 'cloudflare-turnstile', 'TURNSTILE_SITE_KEY' => 'turnstile-salvo',
        'USUARIO_RECAPTCHA_SITE' => 'v3-salvo', 'USUARIO_RECAPTCHA_V2_SITE' => 'v2-salvo',
        'AUTH_METHOD_PASSWORD_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_ACTIVE' => 'true',
        'OAUTH_GOOGLE_CLIENT_ID' => '123456-sintetico.apps.googleusercontent.com', 'OAUTH_META_APP_ID' => '1234567890',
    ];
    $inicial['CAPTCHA_PROVIDER'] = 'none'; // o login do teste não passa por CAPTCHA
    $app = CadastroHttpIsolado::iniciar($inicial, static function (PDO $banco) use ($senha): void {
        $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash($senha, PASSWORD_DEFAULT)]);
        // Perfil comum que não é o padrão do cadastro: a semente só tem administradores e o padrão.
        $banco->exec("INSERT INTO usuarios_perfis (id, nome, language, status, versao, data_criacao, data_modificacao) VALUES ('parceiros', 'Parceiros', 'pt-br', 'A', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00')");
    });
    $arquivoEnv = str_replace('\\', '/', CONN2FLOW_GESTOR_ROOT) . '/autenticacoes/' . $app->host . '/.env';
    $original = (string)file_get_contents($arquivoEnv);

    $reserva = stream_socket_server('tcp://127.0.0.1:0');
    $portaHttp = (int)substr(strrchr((string)stream_socket_get_name($reserva, false), ':'), 1);
    fclose($reserva);
    $ambiente = array_diff_key(getenv(), $inicial, array_flip(['DB_HOST', 'DB_USERNAME', 'DB_PASSWORD', 'DEMO_MODE', 'https_proxy', 'no_proxy', 'NO_PROXY']));
    $ambiente = ['C2F_CADASTRO_HOST' => $app->host, 'C2F_CADASTRO_WORKSPACE' => $app->workspace,
        'HTTPS_PROXY' => 'http://127.0.0.1:' . $porta('https')] + $ambiente;
    $subir([PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=',
        '-d', 'disable_functions=mail', '-d', 'curl.cainfo=' . $pasta . '/tls.pem', '-S', '127.0.0.1:' . $portaHttp,
        __DIR__ . '/SegredosRouterComRede.php'], $ambiente, $app->workspace . '/rede.log', $app->workspace);
    for ($i = 0; $i < 100; $i++) {
        if ($conexao = @stream_socket_client('tcp://127.0.0.1:' . $portaHttp, $codigo, $mensagem, 0.2)) {
            fclose($conexao);
            break;
        }
        usleep(50000);
    }

    // Certificado do proxy HTTPS do navegador.
    $tls = ['config' => CONN2FLOW_GESTOR_ROOT . '/demo-wasm/openssl.cnf', 'digest_alg' => 'sha256'];
    $chave = openssl_pkey_new($tls + ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => $app->host], $chave, $tls), null, $chave, 1, $tls), $cert);
    openssl_pkey_export($chave, $privada, null, $tls);

    echo json_encode(['host' => $app->host, 'porta' => $portaHttp, 'cert' => $cert, 'key' => $privada,
        'senha' => $senha, 'segredos' => $segredos]) . "\n";

    while (($linha = fgets(STDIN)) !== false) {
        $comando = trim($linha);
        if ($comando === 'fim') break;
        if ($comando === 'restaurar') file_put_contents($arquivoEnv, $original, LOCK_EX);
        if (str_starts_with($comando, 'perfis-api ')) {
            file_put_contents($arquivoEnv, $original . 'AUTH_API_ALLOWED_PROFILES="' . preg_replace('/[^0-9,]/', '', substr($comando, 11)) . "\"\n", LOCK_EX);
        }
        if ($comando === 'sem-operacao' || $comando === 'com-operacao') {
            $pdo = new PDO('sqlite:' . $app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec($comando === 'sem-operacao'
                ? "DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao = 'gerenciar-segredos-ambiente'"
                : "INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores', 'gerenciar-segredos-ambiente')");
            unset($pdo); // conexão aberta impede apagar o banco no fim, no Windows
        }
        $logs = implode('', array_map(static fn($a) => (string)@file_get_contents($a),
            array_merge(glob($app->workspace . '/logs/*') ?: [], [$app->workspace . '/rede.log'])));
        echo json_encode(['env' => Dotenv\Dotenv::parse((string)file_get_contents($arquivoEnv)), 'logs' => $logs,
            'https' => (string)@file_get_contents("$pasta/https.jsonl"), 'smtp' => (string)@file_get_contents("$pasta/smtp.jsonl")]) . "\n";
    }
} finally {
    foreach ($processos as $processo) {
        proc_terminate($processo);
        proc_close($processo);
    }
    $app?->encerrar();
    foreach (glob($pasta . '/*') ?: [] as $arquivo) unlink($arquivo);
    rmdir($pasta);
}

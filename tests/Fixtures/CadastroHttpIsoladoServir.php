<?php
declare(strict_types=1);

/**
 * REQ-385: mantém a instalação descartável no ar para o teste de navegador (`tests/E2E/req385-convite.spec.js`).
 *
 * Imprime uma linha JSON (`host`, `porta`, `cert`, `key`, `senha`) e fica até o stdin fechar. O certificado é
 * autoassinado e só serve ao proxy HTTPS local do teste, porque o link do convite usa a origem HTTPS canônica.
 * A linha `contar` no stdin devolve os totais das tabelas em que o cadastro escreve.
 */

require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/CadastroHttpIsolado.php';

$senha = 'OperadorReq385!';
$app = CadastroHttpIsolado::iniciar(['SIGNUP_PUBLIC_ENABLED' => 'false'], static function (PDO $banco) use ($senha): void {
    $banco->prepare("UPDATE usuarios SET senha = ? WHERE usuario = 'admin'")->execute([password_hash($senha, PASSWORD_DEFAULT)]);
});

try {
    $config = ['config' => CONN2FLOW_GESTOR_ROOT . '/demo-wasm/openssl.cnf', 'digest_alg' => 'sha256'];
    $chave = openssl_pkey_new($config + ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    $pedido = openssl_csr_new(['commonName' => $app->host], $chave, $config);
    openssl_x509_export(openssl_csr_sign($pedido, null, $chave, 1, $config), $cert);
    openssl_pkey_export($chave, $privada, null, $config);
    $porta = (new ReflectionProperty($app, 'porta'))->getValue($app);

    echo json_encode(['host' => $app->host, 'porta' => $porta, 'cert' => $cert, 'key' => $privada, 'senha' => $senha]) . "\n";

    while (($linha = fgets(STDIN)) !== false) {
        if (trim($linha) === 'contar') echo json_encode($app->contagens()) . "\n";
        if (trim($linha) === 'fim') break;
    }
} finally {
    $app->encerrar();
}

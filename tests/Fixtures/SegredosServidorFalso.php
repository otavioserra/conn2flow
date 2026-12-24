<?php
declare(strict_types=1);

/**
 * REQ-378: servidores falsos locais que gravam o que receberam. Uso: `php SegredosServidorFalso.php <smtp|https> <pasta>`.
 *
 * - `smtp`: aceita AUTH LOGIN/PLAIN e grava usuário e senha recebidos.
 * - `https`: proxy CONNECT que responde no lugar de Google, Meta, PayPal e Cloudflare, com `<pasta>/tls.pem`.
 *
 * Porta em `<pasta>/<modo>.porta`, registro em `<pasta>/<modo>.jsonl` (uma linha por conexão). Se
 * `<pasta>/recusar` existir, recusa a credencial e devolve o que recebeu, como faria um servidor hostil.
 */
[, $modo, $pasta] = $argv;
$servidor = stream_socket_server('tcp://127.0.0.1:0');
file_put_contents("$pasta/$modo.porta.tmp", substr(strrchr((string)stream_socket_get_name($servidor, false), ':'), 1));
rename("$pasta/$modo.porta.tmp", "$pasta/$modo.porta");
$registrar = static fn(array $linha) => file_put_contents("$pasta/$modo.jsonl", json_encode($linha) . "\n", FILE_APPEND);

while (true) {
    $conexao = @stream_socket_accept($servidor, 3600);
    if (!$conexao) continue;
    stream_set_timeout($conexao, 5);
    $modo === 'smtp' ? smtp($conexao, $registrar, "$pasta/recusar") : https($conexao, $registrar, $pasta);
    @fclose($conexao);
}

function smtp($c, callable $registrar, string $recusar): void
{
    $dizer = static fn(string $linha) => fwrite($c, $linha . "\r\n");
    $ler = static fn() => rtrim((string)fgets($c), "\r\n");
    $dizer('220 falso.invalid ESMTP');
    $registrado = ['conexao' => true];
    while (($linha = $ler()) !== '') {
        $comando = strtoupper(strtok($linha, ' '));
        if ($comando === 'EHLO') {
            $dizer('250-falso.invalid');
            $dizer('250 AUTH LOGIN PLAIN');
        } elseif ($comando === 'AUTH') {
            if (stripos($linha, 'AUTH LOGIN') === 0) {
                $dizer('334 VXNlcm5hbWU6');
                $registrado['usuario'] = base64_decode($ler());
                $dizer('334 UGFzc3dvcmQ6');
                $registrado['senha'] = base64_decode($ler());
            } else {
                [, $registrado['usuario'], $registrado['senha']] = explode("\0", base64_decode(substr($linha, 11)));
            }
            $dizer(is_file($recusar) ? '535 5.7.8 credencial recusada: ' . $registrado['senha'] . ' ' . base64_encode($registrado['senha']) : '235 ok');
        } elseif ($comando === 'RCPT') {
            $registrado['para'][] = preg_match('/<([^>]+)>/', $linha, $m) ? $m[1] : $linha;
            $dizer('250 ok');
        } elseif ($comando === 'DATA') {
            $dizer('354 ok');
            while (($corpo = $ler()) !== '.' && !feof($c)) continue;
            $dizer('250 ok');
        } elseif ($comando === 'QUIT') {
            $dizer('221 ok');
            break;
        } else {
            $dizer('250 ok');
        }
    }
    $registrar($registrado);
}

function https($c, callable $registrar, string $pasta): void
{
    $connect = (string)fgets($c);
    while (rtrim((string)fgets($c)) !== '') continue;
    fwrite($c, "HTTP/1.1 200 OK\r\n\r\n");
    $host = preg_match('~^CONNECT ([^:]+):443~', $connect, $m) ? $m[1] : $connect;
    stream_context_set_option($c, ['ssl' => ['local_cert' => "$pasta/tls.pem", 'verify_peer' => false]]);
    if (!@stream_socket_enable_crypto($c, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        $registrar(['host' => $host, 'tls' => false]);
        return;
    }
    $pedido = '';
    while (($linha = (string)fgets($c)) !== '' && rtrim($linha) !== '') $pedido .= $linha;
    $tamanho = preg_match('/^content-length:\s*(\d+)/mi', $pedido, $m) ? (int)$m[1] : 0;
    $corpo = $tamanho ? (string)stream_get_contents($c, $tamanho) : '';
    $registrar(['host' => $host, 'pedido' => $pedido, 'corpo' => $corpo]);

    $recusar = is_file("$pasta/recusar");
    $json = $recusar ? ['error' => 'invalid_client', 'success' => false, 'eco' => $pedido . $corpo]
        : (str_contains($host, 'googleapis') ? ['error' => 'invalid_grant']
        : ['success' => true, 'score' => 0.9, 'access_token' => 'SEG-SINT-token-de-acesso', 'expires_in' => 3600]);
    $json = json_encode($json);
    fwrite($c, 'HTTP/1.1 ' . ($recusar ? '401 No' : '200 OK') . "\r\nContent-Type: application/json\r\nConnection: close\r\nContent-Length: "
        . strlen($json) . "\r\n\r\n" . $json);
}

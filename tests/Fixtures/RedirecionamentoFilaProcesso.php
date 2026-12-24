<?php
declare(strict_types=1);

/**
 * REQ-407: um passo da fila de e-mail em processo próprio, com `.env`, banco e transporte descartáveis.
 *
 * Uso: `php RedirecionamentoFilaProcesso.php <json>`. O envio é um PHPMailer que só anota em `<pasta>/enviados.jsonl`.
 * `libs` permite rodar as mesmas ações sobre uma cópia anterior das bibliotecas (prova negativa).
 */
$c = json_decode($argv[1], true, 16, JSON_THROW_ON_ERROR);
$raiz = str_replace('\\', '/', dirname(__DIR__, 2)) . '/gestor/';
$pasta = $c['pasta'] . '/';
$prazo = microtime(true) + ($c['prazo'] ?? 90);

/** Nunca sobra sem o teste: termina no prazo ou quando a pasta dele some. */
function vigiar(): void
{
    global $pasta, $prazo;
    clearstatcache();
    if (microtime(true) < $prazo && is_file($pasta . '.env')) return;
    fwrite(STDERR, 'encerrado: prazo ou pasta do teste');
    exit(3);
}

function log_disco($linha, $arquivo = 'geral') { global $pasta; file_put_contents($pasta . 'log-' . $arquivo . '.txt', $linha . "\n", FILE_APPEND | LOCK_EX); }

$_GESTOR = ['bibliotecas-path' => $raiz . 'bibliotecas/', 'AUTH_PATH_SERVER' => $pasta, 'debug' => false];
require $raiz . 'vendor/autoload.php';
require ($c['libs'] ?? $raiz . 'bibliotecas') . '/comunicacao.php';

$lerEnv = static fn() => Dotenv\Dotenv::parse((string)file_get_contents($pasta . '.env'));
$env = $_ENV = $lerEnv();
if (isset($c['variavel'])) foreach ($c['variavel'] as $nome => $valor) { putenv($nome . '=' . $valor); $env[$nome] = $_ENV[$nome] = $valor; }
$_CONFIG['email'] = [
    'ativo' => true, 'server' => ['host' => 'smtp.invalid', 'user' => 'u', 'pass' => 'p', 'port' => 465, 'secure' => 'ssl'],
    'sender' => ['from' => 'de@site.invalid', 'fromName' => 'Site'], 'ambiente' => $env['APP_ENV'], 'redirect_to' => $env['MAIL_REDIRECT_TO'] ?? '',
    'redirect_permitir_producao' => false, 'timeout' => 5, 'fila' => ['modo' => 'hibrido', 'rate_limit' => $c['limite'] ?? 1000000, 'max_tentativas' => 4, 'retencao_dias' => 0],
];

$pdo = new PDO($c['dsn'], $c['usuario'] ?? null, $c['senha'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sqlite = str_starts_with($c['dsn'], 'sqlite:');
if ($sqlite) $pdo->exec('PRAGMA busy_timeout = 20000');
$_GESTOR['comunicacao-fila-db'] = [
    'consultar' => static fn($sql) => $sqlite && str_contains($sql, '_LOCK(') ? [['adquirida' => 1]] : $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC),
    'executar' => static fn($sql) => (int)$pdo->exec($sql),
    'inserir' => static function ($sql) use ($pdo) { $pdo->exec($sql); return (int)$pdo->lastInsertId(); },
    'escapar' => static fn($valor) => substr($pdo->quote((string)$valor), 1, -1),
    'disponivel' => static fn() => true,
];

/** Espera um sinal do teste; quem limita é o prazo do processo. */
function esperar(string $arquivo): void
{
    while (!is_file($arquivo)) { usleep(10000); vigiar(); }
}

final class TransporteAnotado extends PHPMailer\PHPMailer\PHPMailer
{
    public function send()
    {
        global $pasta;
        file_put_contents($pasta . 'enviados.jsonl', json_encode(['assunto' => $this->Subject, 'para' => array_column($this->getToAddresses(), 0)]) . "\n", FILE_APPEND | LOCK_EX);
        return true;
    }
}
$_GESTOR['comunicacao-mailer-factory'] = static function () use ($c, $pasta) {
    // O destino já foi lido e a mensagem está sendo montada.
    if (!empty($c['pausar']) && !is_file($pasta . 'montando')) {
        touch($pasta . 'montando');
        esperar($pasta . 'seguir');
    }
    return new TransporteAnotado(true);
};

$enfileirar = static fn(string $token) => comunicacao_enviar('email', ['sender' => ['from' => 'de@site.invalid'],
    'recipients' => [['email' => 'real@pessoa.invalid']], 'message' => ['subject' => $token, 'body' => '<p>x</p>']], ['fila' => empty($c['imediato'])]);

/** O que a tela faz: pergunta, confirma e grava com o arquivo travado. */
$mudar = static function (array $data) use (&$avaliacao): bool {
    if (!function_exists('comunicacao_redirecionamento_avaliar')) return ambiente_env_gravar($data);
    $confirmacao = '';
    for ($i = 0; $i < 50; $i++) {
        $gravou = ambiente_env_gravar($data, static function () use ($data, &$confirmacao, &$avaliacao) {
            $avaliacao = comunicacao_redirecionamento_avaliar($data, $confirmacao);
            return $avaliacao['ok'] ? $data + ($avaliacao['gravar'] ?? []) : null;
        });
        if ($gravou || !isset($avaliacao['confirmacao'])) return $gravou;
        $confirmacao = $avaliacao['confirmacao'];
    }
    return false;
};

if (!empty($c['largada'])) esperar($pasta . 'largada');
if ($c['acao'] === 'enfileirar') {
    for ($i = 0; $i < ($c['n'] ?? 1); $i++) {
        vigiar();
        $token = $c['token'] . '-' . $i;
        $antes = $lerEnv();
        $r = $enfileirar($token);
        $depois = $lerEnv();
        // Testemunha independente da marca: o arquivo era o mesmo antes e depois do registro.
        $certo = $antes['GERACAO'] === $depois['GERACAO'] ? ($antes['MAIL_REDIRECT_TO'] !== '' ? 'ligado' : 'desligado') : 'indefinido';
        file_put_contents($pasta . 'registrados.jsonl', json_encode(['token' => $token, 'estado' => $certo] + $r) . "\n", FILE_APPEND | LOCK_EX);
        if (!empty($c['largada'])) usleep(random_int(5000, 35000));
    }
} elseif ($c['acao'] === 'processar') {
    do {
        vigiar();
        $resumo = comunicacao_fila_processar();
        $acabou = empty($c['continuo']) || is_file($pasta . 'parar') && !$resumo['processadas'] && !$resumo['ignoradas'];
        clearstatcache();
    } while (!$acabou);
    echo json_encode($resumo);
} elseif ($c['acao'] === 'alternar') {
    $feitas = 0;
    for ($i = 1; $i <= $c['n']; $i++) {
        vigiar();
        $data = ['MAIL_REDIRECT_TO' => $i % 2 ? 'teste@caixa.invalid' : '', 'GERACAO' => (string)$i];
        // No Windows a troca do arquivo falha, sem escrever nada, enquanto outro processo o lê. No Linux ela sempre passa.
        for ($n = 0; !($gravou = $mudar($data)) && PHP_OS_FAMILY === 'Windows' && $n < 20; $n++) {
            $recusas[] = $avaliacao['code'] ?? 'arquivo:' . (error_get_last()['message'] ?? '');
            usleep(5000);
        }
        $feitas += (int)$gravou;
        usleep(15000);
    }
    echo json_encode(['feitas' => $feitas, 'recusas' => $recusas ?? []]);
} elseif ($c['acao'] === 'mudar') {
    echo json_encode(['gravou' => $mudar($c['data']), 'avaliacao' => $avaliacao ?? null]);
} elseif ($c['acao'] === 'reenviar') {
    echo json_encode(comunicacao_fila_reenviar($c['id'], !empty($c['confirmado'])));
}

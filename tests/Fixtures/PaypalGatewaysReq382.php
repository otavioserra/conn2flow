<?php
// REQ-382: PayPal só pelo cadastro de gateways, em processo isolado. A biblioteca e o controlador são os reais; rede, banco (SQLite) e
// módulos são simulados. O PayPal de mentira sabe de que conta é cada credencial e cada token.
//   php PaypalGatewaysReq382.php <gestor do Core> <cenário> [nova]
// REQ382_DSN (com REQ382_USER e REQ382_PASS) troca o SQLite por um banco descartável: as tabelas são recriadas.
error_reporting(E_ALL);
[, $core, $cenario] = $argv;
$avisos = $chamadas = $logs = [];
$globais = 0;
set_error_handler(static function ($n, $m, $f, $l) { $GLOBALS['avisos'][] = $m . ' @' . basename($f) . ':' . $l; return true; });

// Instalação atualizada (com `nova`, nada disso existe): a seção global antiga continua no ambiente e o token antigo, em `variaveis`.
$nova = ($argv[3] ?? '') === 'nova';
$_ENV = $nova ? [] : ['PAYPAL_DEFAULT' => 'padrao', 'PAYPAL_MODE' => 'sandbox', 'PAYPAL_CLIENT_ID' => 'GLOBAL', 'PAYPAL_SECRET' => 's-GLOBAL', 'PAYPAL_WEBHOOK_ID' => 'WH-GLOBAL'];
$bloco = preg_match("/^    'paypal'\s*=> \[\n.*?^    \],/ms", str_replace("\r\n", "\n", (string)file_get_contents($core . '/config.php')), $m) ? $m[0] : '';
$_CONFIG = eval('return [' . $bloco . '];');
$modulos = sys_get_temp_dir() . '/c2f-req382-' . getmypid() . '/';
$_GESTOR = ['bibliotecas-path' => $core . '/bibliotecas/', 'modulos-path' => $modulos, 'plugins-path' => $modulos, 'logs-path' => $modulos, 'url-raiz' => '/', 'caminho' => []];

$dsn = (string)getenv('REQ382_DSN');
$db = new PDO($dsn ?: 'sqlite::memory:', getenv('REQ382_USER') ?: null, getenv('REQ382_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true]);
foreach (["DROP TABLE IF EXISTS gateways_pagamentos", "DROP TABLE IF EXISTS modulos",
    "CREATE TABLE gateways_pagamentos (id VARCHAR(60) PRIMARY KEY, tipo VARCHAR(30), padrao CHAR(1), status CHAR(1), ambiente CHAR(1), moeda VARCHAR(5), client_id VARCHAR(90),
        client_secret VARCHAR(90), webhook_id VARCHAR(90), access_token TEXT, token_type VARCHAR(30), token_expires_at VARCHAR(20), token_data TEXT,
        conexao_testada CHAR(1), conexao_data VARCHAR(30), conexao_mensagem VARCHAR(250), data_modificacao VARCHAR(30))",
    "CREATE TABLE modulos (id VARCHAR(60), plugin VARCHAR(60), hooks VARCHAR(30), status CHAR(1))"] as $sql) $db->exec($sql);
foreach ([['a', 'paypal', 'S', 'A', 'A'], ['b', 'paypal', 'N', 'A', 'B'], ['inativa', 'paypal', 'N', 'I', 'I'], ['vazia', 'paypal', 'N', 'I', ''],
    ['sem-segredo', 'paypal', 'N', 'A', 'SS'], ['inativa-sem-segredo', 'paypal', 'N', 'I', 'IS'], ['excluida', 'paypal', 'N', 'D', 'D'], ['cartao', 'stripe', 'S', 'A', 'ST']] as [$id, $tipo, $padrao, $status, $conta]) {
    $db->prepare('INSERT INTO gateways_pagamentos (id, tipo, padrao, status, ambiente, moeda, client_id, client_secret, webhook_id) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$id, $tipo, $padrao, $status, 'S', 'BRL', $conta, $conta === '' || str_ends_with($id, 'sem-segredo') ? '' : 's-' . $conta, $conta === '' ? '' : 'WH-' . $conta]);
}

function banco_escape_field($v) { return substr($GLOBALS['db']->quote((string)$v), 1, -1); }
// Como no banco real: a consulta que falha não lança, devolve null, igual à que não acha nada. `$quebradas` diz quantas das próximas falham.
$quebradas = [];
function banco_select($p) {
    $tabela = $p['tabela'];
    if (($GLOBALS['quebradas'][$tabela] ?? 0) > 0) { $GLOBALS['quebradas'][$tabela]--; $tabela .= '_fora'; }
    try { $l = $GLOBALS['db']->query('SELECT ' . implode(',', (array)$p['campos']) . " FROM $tabela " . ($p['extra'] ?? ''))->fetchAll(PDO::FETCH_ASSOC); }
    catch (PDOException $e) { if (!str_ends_with($tabela, '_fora')) throw $e; return null; }
    return !empty($p['unico']) ? ($l[0] ?? null) : ($l ?: null);
}
function banco_update($s, $t, $e) { return $GLOBALS['db']->exec("UPDATE $t SET " . str_replace('NOW()', "'agora'", $s) . " $e") !== false; }
function gestor_variaveis($p) {
    if (!str_starts_with($p['id'], 'paypal-')) return '';
    $GLOBALS['globais']++;
    return $GLOBALS['nova'] ? '' : ['paypal-access-token' => 'TOKEN-GLOBAL', 'paypal-token-expires-at' => (string)(time() + 30000)][$p['id']] ?? '';
}
function gestor_variaveis_alterar($p) { $GLOBALS['globais']++; }
function log_disco($m, $c = '') { $GLOBALS['logs'][] = $m; }
function hook_apply_filters($ns, $e, $v, ...$a) { return $v; }
final class Resposta extends RuntimeException {}

/** Carrega o fonte real trocando a rede e a entrada e saída HTTP. */
function carregar($arquivo) {
    $fonte = preg_replace('/(?<![\w])curl_(init|setopt|exec|getinfo|error|close)\(/', 'rede_$1(', (string)file_get_contents($arquivo));
    eval('?>' . strtr($fonte, ["file_get_contents('php://input')" => '$GLOBALS["corpo"]', 'getallheaders()' => '$GLOBALS["cabecalhos"]',
        '    exit;' => '    throw new Resposta((string)http_response_code());', '__DIR__' => var_export(dirname($arquivo), true)]));
}
function gestor_incluir_biblioteca($nome) {
    static $prontas = [];
    if (!in_array($nome, ['paypal', 'stripe', 'mercadopago', 'pagamentos-gateways'], true) || isset($prontas[$nome])) return;
    $prontas[$nome] = true;
    carregar($GLOBALS['core'] . "/bibliotecas/$nome.php");
}

// ---- PayPal de mentira
$fora = [];        // caminho => resposta HTTP forçada (0 = sem resposta)
$assinou = 'A';    // conta que assinou o aviso
$emitidos = 0;
function rede_init() { return (object)['o' => [], 'http' => 0, 'erro' => '']; }
function rede_setopt($c, $k, $v) { $c->o[$k] = $v; }
function rede_getinfo($c) { return $c->http; }
function rede_error($c) { return $c->erro; }
function rede_close($c) {}
function rede_exec($c) {
    global $chamadas, $fora, $assinou, $emitidos;
    $caminho = (string)parse_url($c->o[CURLOPT_URL], PHP_URL_PATH);
    $cab = implode("\n", $c->o[CURLOPT_HTTPHEADER]);
    $conta = isset($c->o[CURLOPT_USERPWD]) ? strstr($c->o[CURLOPT_USERPWD], ':', true) : (preg_match('/Bearer TK-([A-Z]+)-/', $cab, $m) ? $m[1] : 'DESCONHECIDA');
    $corpo = json_decode((string)($c->o[CURLOPT_POSTFIELDS] ?? ''), true);
    $chamadas[] = array_filter([$c->o[CURLOPT_CUSTOMREQUEST] . ' ' . $caminho, $conta, str_contains($c->o[CURLOPT_URL], 'sandbox') ? '' : 'live',
        preg_match('/PayPal-Request-Id: (.*)/', $cab, $m) ? $m[1] : ''], static fn($v) => $v !== '');
    $r = static function ($http, $dados = []) use ($c) { $c->http = $http; $c->erro = $http ? '' : 'timeout'; return json_encode($dados); };
    if (isset($fora[$caminho])) return $r($fora[$caminho]);
    if ($caminho === '/v1/oauth2/token') return $r(200, ['access_token' => "TK-$conta-" . ++$emitidos, 'token_type' => 'Bearer', 'expires_in' => 32000]);
    if (str_ends_with($caminho, 'verify-webhook-signature')) return $r(200, ['verification_status' => $corpo['webhook_id'] === 'WH-' . $assinou && $conta === $assinou ? 'SUCCESS' : 'FAILURE']);
    // A mesma chave devolve 200 e o recurso já criado.
    return $r(str_contains($cab, 'PayPal-Request-Id: repetida') ? 200 : 201, ['id' => 'X-1', 'status' => 'CREATED', 'links' => []]);
}
/** Executa e devolve [resultado, chamadas feitas]. */
function ver(callable $f): array { $GLOBALS['chamadas'] = []; $r = $f(); return [$r, array_map(static fn($c) => implode(' ', $c), $GLOBALS['chamadas'])]; }

// ---- Módulos de mentira e o webhook pela função real da rota
$hooks = $recebidos = [];
function modulo(string $id, callable $hook, array $declara = ['plataforma_gateways_confere_conta' => true]): void {
    $GLOBALS['hooks'][$id] = $hook;
    $pasta = $GLOBALS['modulos'] . $id;
    if (is_dir($pasta)) return;
    mkdir($pasta, 0777, true);
    file_put_contents("$pasta/$id.json", json_encode(['hooks' => ['plataforma_gateways' => 'h.php'] + $declara]));
    file_put_contents("$pasta/h.php", "<?php function {$id}_plataforma_gateways(\$e) { \$GLOBALS['recebidos'][] = '$id'; return (\$GLOBALS['hooks']['$id'])(\$e); }");
    $GLOBALS['db']->exec("INSERT INTO modulos VALUES ('$id', NULL, 'x', 'A')");
}
function aviso(?string $modulo, bool $assinado = true): array {
    global $corpo, $cabecalhos, $recebidos, $_GESTOR;
    $_SERVER = ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1'] + $_SERVER;
    $corpo = json_encode(['id' => 'WH-EVT-1', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource_type' => 'capture', 'resource' => ['id' => 'CAP-1']]);
    $cabecalhos = $assinado ? ['PAYPAL-TRANSMISSION-ID' => 't', 'PAYPAL-TRANSMISSION-TIME' => 'h', 'PAYPAL-TRANSMISSION-SIG' => 's', 'PAYPAL-CERT-URL' => 'https://api.paypal.com/c', 'PAYPAL-AUTH-ALGO' => 'x'] : [];
    $_GESTOR['plataforma-gateways-modulo'] = $modulo;
    unset($_GESTOR['biblioteca-paypal']['webhook-indisponivel'], $_GESTOR['biblioteca-paypal']['cadastro-indisponivel'], $_GESTOR['paypal-token']);
    $recebidos = [];
    http_response_code(200);
    ob_start();
    try { plataforma_gateways_paypal_webhook(); $status = 'sem resposta'; }
    catch (Resposta $e) { $status = (int)$e->getMessage(); }
    catch (Throwable $e) { $status = get_class($e); }
    ob_end_clean();
    return [$status, implode(',', $recebidos)];
}
/** Um módulo que valida como os do Site: configura a conta pedida e confere a assinatura. */
$validando = static fn(string $gateway) => static function ($e) use ($gateway) {
    gestor_incluir_biblioteca('paypal');
    if (!paypal_gateways_pagamentos_configurar(['id' => $gateway, 'inativo' => true])) return ['processed' => false, 'reason' => 'gateway-not-found'];
    return paypal_validar_webhook(['headers' => $e['data']['raw_headers'], 'body' => $e['data']['raw_body']]) ? ['processed' => true] : ['processed' => false, 'reason' => 'invalid-signature'];
};

define('PLATAFORMA_GATEWAYS_SEM_INICIAR', true);
gestor_incluir_biblioteca('paypal');
carregar($core . '/controladores/plataforma-gateways/plataforma-gateways.php');
$usar = static fn($id, $mais = []) => paypal_gateways_pagamentos_configurar(['id' => $id] + $mais);
$pedir = static fn($mais = []) => (paypal_criar_pedido(['valor' => 10] + $mais) ?: ['id' => false])['id'];
$saida = [];

switch ($cenario) {
    case 'conta':
        $saida['sem-configurar'] = ver($pedir);
        $pedir();
        $saida['log'] = $logs;
        $saida['a'] = ver(static fn() => [$usar('a'), $pedir()]);
        $saida['b-depois-de-a'] = ver(static fn() => [$usar('b'), $pedir()]);
        foreach (['inexistente', '', null, 'cartao', 'inativa', 'excluida', 'sem-segredo'] as $id) $saida['recusa'][json_encode($id)] = ver(static fn() => [$usar('a'), $usar($id), $pedir(), paypal_obter_credenciais()]);
        $saida['padrao'] = ver(static fn() => [paypal_gateways_pagamentos_configurar(['tipo' => 'paypal']), $pedir()]);
        $db->exec("UPDATE gateways_pagamentos SET client_secret = 's-A2' WHERE id = 'a'");
        $saida['segredo-trocado'] = ver(static fn() => [$usar('a'), $pedir()]);
        $saida['mesmo-segredo'] = ver(static fn() => [$usar('a'), $pedir()]);
        $db->exec("UPDATE gateways_pagamentos SET ambiente = 'P' WHERE id = 'a'");
        $saida['ambiente-trocado'] = ver(static fn() => [$usar('a'), $pedir()]);
        // Token alheio deixado na memória.
        $usar('b');
        $_GESTOR['paypal-token'] = ['access_token' => 'TK-A-9', 'expires_at' => time() + 9999];
        $saida['token-alheio'] = ver($pedir);
        break;
    case 'inativa':
        $saida['configura'] = $usar('inativa', ['inativo' => true]);
        $saida['consulta'] = ver(static fn() => is_array(paypal_consultar_assinatura(['subscription_id' => 'I-1'])) || true);
        $novas = ['paypal_criar_pedido' => ['valor' => 10], 'paypal_capturar_pedido' => ['order_id' => 'O'], 'paypal_reembolsar' => ['capture_id' => 'C'], 'paypal_criar_assinatura' => ['plan_id' => 'P'],
            'paypal_cancelar_assinatura' => ['subscription_id' => 'I'], 'paypal_ativar_assinatura' => ['subscription_id' => 'I'], 'paypal_criar_produto' => ['nome' => 'n', 'tipo' => 'SERVICE'],
            'paypal_criar_plano' => ['product_id' => 'P', 'nome' => 'n', 'ciclos' => [[]]], 'paypal_gerar_client_token' => []];
        foreach ($novas as $funcao => $campos) $saida['novas'][$funcao] = ver(static fn() => $funcao($campos));
        $saida['direta'] = ver(static fn() => paypal_requisicao(['endpoint' => '/v2/checkout/orders', 'method' => 'POST', 'access_token' => 'TK-I-1', 'data' => []]));
        $saida['sem-credencial'] = $usar('vazia', ['inativo' => true]);
        $saida['sem-segredo'] = $usar('inativa-sem-segredo', ['inativo' => true]);
        $saida['excluida'] = $usar('excluida', ['inativo' => true]);
        break;
    case 'chave':
        $usar('a');
        paypal_autenticar();
        $longa = str_repeat('k', 60);
        $cartao = ['payment_source' => ['card' => ['vault_id' => 'v']]];
        foreach (['nenhuma' => [], 'curta' => ['request_id' => ' c2f-1 '], 'limite' => ['request_id' => str_repeat('k', 38)], 'longa' => ['request_id' => $longa . '1'], 'longa-outra' => ['request_id' => $longa . '2'],
            'quebra' => ['request_id' => "x\r\nX-Outro: 1"], 'lista' => ['request_id' => ['x']]] as $nome => $campos) {
            $chaves = static fn($r) => array_map(static fn($c) => explode(' ', $c, 4)[3] ?? '', $r[1]);
            $saida['pedido'][$nome] = $chaves(ver(static fn() => $pedir($campos)));
            $saida['assinatura'][$nome] = $chaves(ver(static fn() => paypal_criar_assinatura(['plan_id' => 'P'] + $campos)));
        }
        $saida['cartao-sem-chave'] = ver(static fn() => $pedir($cartao))[1];
        $saida['repetida'] = [$pedir(['request_id' => 'repetida-1']), (paypal_criar_assinatura(['plan_id' => 'P', 'request_id' => 'repetida-1']) ?: ['id' => false])['id']];
        // Cabeçalho montado por quem chama vai como está.
        $saida['cabecalho'] = ver(static fn() => paypal_requisicao(['endpoint' => '/v2/x', 'method' => 'POST', 'access_token' => 'TK-A-1', 'headers' => ['PayPal-Request-Id: ' . $longa]])['http_code'])[1];
        break;
    case 'modular':
        modulo('loja', static fn() => ['processed' => true]);
        $saida['processado'] = aviso('loja');
        foreach (['transitorio' => ['processed' => false, 'transient' => true], 'descarte' => ['processed' => false, 'reason' => 'order-not-found'], 'assinatura' => ['processed' => false, 'reason' => 'invalid-signature'], 'nulo' => null] as $nome => $retorno) {
            $hooks['loja'] = static fn() => $retorno;
            $saida[$nome] = aviso('loja');
        }
        $hooks['loja'] = static fn() => throw new RuntimeException('banco caiu');
        $saida['excecao'] = aviso('loja');
        $hooks['loja'] = static fn() => throw new TypeError('defeito');
        $saida['erro'] = aviso('loja');
        $saida['modulo-ausente'] = aviso('nenhum');
        // Falha de consulta (a de sempre e a que passa logo) não é ausência; módulo que existe e não carrega também volta.
        foreach (['modulos-fora' => 9, 'modulos-piscou' => 1] as $nome => $vezes) { $quebradas = ['modulos' => $vezes]; $saida[$nome] = aviso('loja'); }
        $quebradas = [];
        modulo('partido', static fn() => null);
        unlink($modulos . 'partido/h.php');
        $saida['modulo-partido'] = aviso('partido');
        file_put_contents($modulos . 'partido/partido.json', json_encode(['hooks' => ['actions' => []]]));
        $saida['modulo-sem-webhook'] = aviso('partido');
        $hooks['loja'] = $validando('nao-existe');
        $saida['gateway-ausente'] = aviso('loja');
        $hooks['loja'] = $validando('b');
        foreach (['gateway-fora' => 9, 'gateway-piscou' => 1] as $nome => $vezes) { $quebradas = ['gateways_pagamentos' => $vezes]; $saida[$nome] = aviso('loja'); }
        $quebradas = [];
        // Validação pela biblioteca real: assinatura falsa segue 200; PayPal fora do ar pede reenvio.
        $hooks['loja'] = $validando('b');
        $assinou = 'B';
        $saida['valida'] = aviso('loja');
        $assinou = 'C';
        $saida['falsa'] = aviso('loja');
        foreach ([0, 503, 429, 400] as $http) { $fora = ['/v1/notifications/verify-webhook-signature' => $http]; $saida['verificacao-' . $http] = aviso('loja'); }
        $db->exec('UPDATE gateways_pagamentos SET access_token = NULL, token_data = NULL');
        foreach ([500, 401] as $http) { $fora = ['/v1/oauth2/token' => $http]; $saida['token-' . $http] = aviso('loja'); }
        $fora = [];
        // Reenvio depois do 503: quem deduplica pelo evento aplica uma vez só.
        $aplicados = [];
        $falhar = true;
        $hooks['loja'] = static function ($e) use (&$aplicados, &$falhar) {
            $id = $e['data']['event_data']['id'];
            if (isset($aplicados[$id])) return ['processed' => true, 'duplicate' => true];
            if ($falhar) { $falhar = false; return ['processed' => false, 'transient' => true]; }
            $aplicados[$id] = 1;
            return ['processed' => true];
        };
        $saida['reenvio'] = [aviso('loja')[0], aviso('loja')[0], aviso('loja')[0], count($aplicados)];
        break;
    case 'legado':
        $ultima = null;
        modulo('um', static function () use (&$ultima) { $ultima = paypal_obter_gateway_id(); return null; });
        modulo('dois', static fn() => ['processed' => false, 'reason' => 'order-not-found'], []); // versão antiga: não declara
        foreach (['A' => 'a', 'B' => 'b', 'I' => 'inativa', 'D' => 'excluida', 'GLOBAL' => 'global'] as $conta => $nome) {
            $assinou = $conta;
            $ultima = null;
            $saida[$nome] = [...aviso(null), $ultima];
        }
        $db->exec("UPDATE modulos SET status = 'D' WHERE id = 'um'");
        foreach (['A' => 'a', 'B' => 'b', 'I' => 'inativa'] as $conta => $nome) { $assinou = $conta; $saida['so-antigo'][$nome] = aviso(null); }
        $db->exec("UPDATE modulos SET status = 'A' WHERE id = 'um'");
        $db->exec("UPDATE gateways_pagamentos SET padrao = 'N' WHERE id = 'a'");
        $assinou = 'A';
        $saida['primeira-ativa'] = aviso(null);
        $db->exec("UPDATE gateways_pagamentos SET padrao = 'S' WHERE id = 'a'");
        foreach (['modulos', 'gateways_pagamentos'] as $tabela) { $quebradas = [$tabela => 9]; $saida['fora'][$tabela] = aviso(null); }
        $quebradas = [];
        $saida['sem-cabecalhos'] = ver(static fn() => aviso(null, false));
        $assinou = 'A';
        $hooks['um'] = static fn() => ['processed' => false, 'transient' => true];
        $saida['transitorio-encoberto'] = aviso(null);
        $hooks['um'] = static fn() => throw new RuntimeException('x');
        $saida['excecao-encoberta'] = aviso(null);
        $hooks['um'] = static fn() => ['processed' => false, 'transient' => true];
        $hooks['dois'] = static fn() => ['processed' => true];
        $saida['transitorio-e-outro-tratou'] = aviso(null);
        $hooks['um'] = static fn() => null;
        $saida['outro-tratou'] = aviso(null);
        // Os outros gateways ficam como eram.
        $hooks['um'] = static fn() => throw new TypeError('x');
        try { plataforma_gateways_disparar_hook('stripe', 'webhook', []); $saida['stripe-erro'] = 'capturado'; } catch (TypeError) { $saida['stripe-erro'] = 'sobe'; }
        $hooks['um'] = static fn() => ['processed' => false, 'transient' => true];
        $hooks['dois'] = static fn() => ['processed' => false, 'reason' => 'ultimo'];
        $saida['stripe-ultimo'] = plataforma_gateways_disparar_hook('stripe', 'webhook', [])['reason'];
        break;
}
if (is_dir($modulos)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulos, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($modulos);
}
echo json_encode($saida + ['globais' => $globais, 'avisos' => $avisos], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

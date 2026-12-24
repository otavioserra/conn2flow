<?php
declare(strict_types=0);

/**
 * REQ-375 — roteador do `php -S` para a API (`/_api/*`) com emissão, validação e renovação REAIS.
 *
 * Reais: api.php e subcontroladores, oauth2.php, autenticacao.php (RSA), usuario.php (escopos e PAT),
 * api-crud.php, mcp.php e gestor_acesso(). Simulada: só a E/S do banco (SQLite em arquivo).
 * Em `/_api/modulo-distribuido/*` o canal também é o real, com HMAC; nas demais rotas ele não é carregado.
 *
 * `/fixture/*` existe só aqui e faz o papel de quem emite fora da API (página, painel, PAT).
 */

$raiz = str_replace('\\', '/', dirname(__DIR__, 2)) . '/gestor/';
$pasta = str_replace('\\', '/', (string)getenv('C2F_REQ375_PASTA')) . '/';
if (!is_file($pasta . 'banco.sqlite')) { http_response_code(500); exit('pasta de teste ausente'); }

foreach (json_decode((string)@file_get_contents($pasta . 'env.json'), true) ?: [] as $chave => $valor) $_ENV[$chave] = $valor;
$_ENV['AUTH_API_ALLOWED_PROFILES'] = '1';

$_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'req375.invalid';
$_GESTOR = [
    'ROOT_PATH' => $raiz, 'bibliotecas-path' => $raiz . 'bibliotecas/', 'modulos-path' => $raiz . 'modulos/',
    'plugins-path' => $pasta . 'plugins/', 'logs-path' => $pasta, 'openssl-path' => $pasta,
    'url-raiz' => '/', 'url-full-http' => 'https://req375.invalid/', 'linguagem-codigo' => 'pt-br',
    'caminho' => explode('/', trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/')),
];
$_CONFIG = [
    'usuario-hash-algo' => 'sha512', 'usuario-hash-password' => 'somente-teste', 'openssl-password' => 'somente-teste',
    'oauth2' => ['token-expiration' => 3600, 'refresh-token-expiration' => 2592000, 'maximo-tokens-usuario' => 50],
    'api' => ['cors-origins' => [], 'rate-limit-max' => 100000, 'rate-limit-window' => 3600],
];

$GLOBALS['pdo'] = new PDO('sqlite:' . $pasta . 'banco.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$GLOBALS['pdo']->exec('PRAGMA busy_timeout = 5000');

final class Req375Resultado {
    public int $pos = 0;
    public function __construct(public array $linhas, public array $colunas) {}
}
function banco_escape_field($v) { return str_replace("'", "''", (string)$v); }
function banco_query($sql) {
    global $pasta;
    // Falha simulada da medição: `lança` ou `false`, os dois modos em que o banco real pode falhar.
    $falha = $_ENV['C2F_TESTE_FALHA_MEDICAO'] ?? '';
    if ($falha !== '' && str_contains($sql, "'USO:")) {
        if ($falha === 'lanca') throw new RuntimeException('falha simulada');
        return false;
    }
    if (str_starts_with($sql, 'INSERT INTO api_rate_limits')) file_put_contents($pasta . 'escritas.log', $sql . "\n", FILE_APPEND);
    $sql = str_replace(['ON DUPLICATE KEY UPDATE', 'NOW()'], ['ON CONFLICT(route,subject,window_start) DO UPDATE SET', "datetime('now')"], $sql);
    try {
        $stmt = $GLOBALS['pdo']->query($sql);
    } catch (PDOException $e) {
        error_log('SQL: ' . $e->getMessage());
        return false;
    }
    $GLOBALS['linhas_afetadas'] = $stmt->rowCount();
    if ($stmt->columnCount() === 0) return true;
    $colunas = [];
    for ($i = 0; $i < $stmt->columnCount(); $i++) $colunas[] = $stmt->getColumnMeta($i)['name'];
    return new Req375Resultado($stmt->fetchAll(PDO::FETCH_NUM), $colunas);
}
function banco_num_rows($r) { return $r instanceof Req375Resultado ? count($r->linhas) : 0; }
function banco_num_fields($r) { return count($r->colunas); }
function banco_field_name($r, $i) { return $r->colunas[$i]; }
function banco_row_array($r) { // Índice e nome, como o mysqli_fetch_array padrão.
    $linha = $r->linhas[$r->pos++] ?? null;
    return $linha === null ? null : $linha + array_combine($r->colunas, $linha);
}
function banco_fetch_assoc($r) {
    $linha = $r->linhas[$r->pos++] ?? null;
    return $linha === null ? null : array_combine($r->colunas, $linha);
}
function banco_query_destino($sql) { return 'local'; }
function banco_linhas_afetadas() { return $GLOBALS['linhas_afetadas'] ?? null; }
function banco_last_id() { return $GLOBALS['pdo']->lastInsertId(); }
function banco_tabelas_lista() { return $GLOBALS['pdo']->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN); }
function banco_campo_existe($campo, $tabela) { return (bool)$GLOBALS['pdo']->query("SELECT 1 FROM pragma_table_info('$tabela') WHERE name='$campo'")->fetch(); }

function gestor_incluir_biblioteca($nomes) {
    global $_GESTOR;
    foreach ((array)$nomes as $nome) {
        // O canal distribuído é tratado abaixo; o restante é o arquivo real.
        if (!in_array($nome, ['banco', 'gestor', 'modulo-distribuido'], true)) require_once $_GESTOR['bibliotecas-path'] . $nome . '.php';
    }
}
function gestor_variaveis($params = false) {
    static $textos = null;
    $textos ??= array_column(json_decode((string)file_get_contents($GLOBALS['raiz'] . 'resources/pt-br/variables.json'), true), 'value', 'id');
    return $textos[$params['id'] ?? ''] ?? '';
}
function gestor_perfil_permissao_sql($usuario, $coluna = 'modulo') { return ''; }
function banco_campos_nomes($tabela) { return array_map(fn($c) => ['Field' => $c['name']], $GLOBALS['pdo']->query('PRAGMA table_info(' . $tabela . ')')->fetchAll(PDO::FETCH_ASSOC)); }
function modulo_distribuido_pdo() { return $GLOBALS['pdo']; }
if (($_GESTOR['caminho'][1] ?? '') === 'modulo-distribuido') {
    // Biblioteca real; só a conexão (MySQL fixo) dá lugar à do teste.
    $_CONFIG['modulo-distribuido'] = ['confirmacao-origem' => false,
        'installations' => ['app-req375' => ['url' => 'https://cliente.invalid', 'secret' => 'segredo-req375', 'modules' => ['admin-categorias']]]];
    foreach (['modulo-distribuido', 'modulo-distribuido-protocolo'] as $nome) {
        $fonte = str_replace(["\r\n", "require_once __DIR__ . '/modulo-distribuido-protocolo.php';", 'function modulo_distribuido_pdo()', '__DIR__'],
            ["\n", '', 'function modulo_distribuido_pdo_mysql()', var_export($raiz . 'bibliotecas', true)], (string)file_get_contents($raiz . "bibliotecas/$nome.php"));
        eval('?>' . $fonte);
    }
} else {
    eval('function modulo_distribuido_exige_contexto_central($modulo) { return false; }
        function modulo_distribuido_assinar($corpo, $segredo) { return hash_hmac("sha256", $corpo, $segredo); }');
}

function extrair_funcoes(string $arquivo, array $nomes): void {
    $fonte = str_replace("\r\n", "\n", (string)file_get_contents($arquivo));
    foreach ($nomes as $nome) {
        $inicio = strpos($fonte, "\nfunction {$nome}(");
        $fim = strpos($fonte, "\n}\n", (int)$inicio);
        if ($inicio === false || $fim === false) throw new RuntimeException('Função não encontrada em ' . basename($arquivo) . ': ' . $nome);
        eval(substr($fonte, $inicio, $fim - $inicio + 2));
    }
}
extrair_funcoes($raiz . 'bibliotecas/banco.php', ['banco_select', 'banco_select_name', 'banco_sql', 'banco_campos_virgulas', 'banco_update',
    'banco_update_campo', 'banco_update_executar', 'banco_insert_name', 'banco_insert_name_campo', 'banco_insert_name_campos',
    'banco_delete', 'banco_retirar_acentos', 'banco_identificador_unico', 'banco_identificador']);
extrair_funcoes($raiz . 'bibliotecas/gestor.php', ['existe', 'gestor_schema_tabela_existe', 'gestor_schema_campo_existe']);
extrair_funcoes($raiz . 'gestor.php', ['gestor_conta_ativa', 'gestor_perfil_registro', 'gestor_perfil_vigente', 'gestor_acesso']);

if ($_GESTOR['caminho'][0] === 'fixture') {
    $dados = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $usuario = (int)($dados['usuario'] ?? 1);
    gestor_incluir_biblioteca(['autenticacao', 'usuario', 'oauth2']);
    $assinar = static fn(array $claims) => autenticacao_gerar_jwt_chave_privada(['host' => 'req375.invalid', 'expiration' => $claims['exp'],
        'pubID' => $claims['pubID'], 'chavePrivada' => file_get_contents($pasta . 'privada.key'), 'chavePrivadaSenha' => 'somente-teste', 'payload' => $claims]);
    switch ($_GESTOR['caminho'][1]) {
        case 'emitir': // Emissor que não se declara ou se declara legado, como fazia a página antiga.
            $saida = oauth2_gerar_token_client_credentials(['id_usuarios' => $usuario, 'grant_type' => 'client_credentials'] + $dados);
            break;
        case 'distribuido': // `gestor`: a sessão do navegador que pede o par (REQ-377).
            $_GESTOR = ($dados['gestor'] ?? []) + $_GESTOR;
            $saida = autenticacao_distribuido_gerar_tokens($usuario);
            break;
        case 'pat':
            $saida = usuario_api_token_gerar($usuario, 'teste', $dados['escopos'], $dados['dias'] ?? null);
            break;
        case 'reassinar': // Troca claims de um token já emitido (ex.: como nasciam antes da marca).
            $claims = json_decode(base64_decode(explode('.', $dados['token'])[1]), true);
            foreach ($dados['claims'] as $nome => $valor) {
                if ($valor === null) unset($claims[$nome]); else $claims[$nome] = $valor;
            }
            $saida = ['token' => $assinar($claims)];
            break;
        case 'sessao-metodo': // Como a sessão do iframe nasce a partir do token do ticket (REQ-377).
            extrair_funcoes($raiz . 'bibliotecas/modulo-distribuido-protocolo.php', ['modulo_distribuido_sessao_metodo']);
            $saida = ['metodo' => modulo_distribuido_sessao_metodo($dados['token'])];
            break;
        case 'central-refresh': // Renovação do canal distribuído, já depois da verificação HMAC.
            define('SDD_NO_AUTORUN', true);
            require $raiz . 'controladores/api/api.php';
            require $raiz . 'controladores/api/api-module-central.php';
            api_module_central_refresh($dados, 'segredo-teste', 'orders');
    }
    header('Content-Type: application/json');
    exit(json_encode($saida));
}

require $raiz . 'controladores/api/api.php';

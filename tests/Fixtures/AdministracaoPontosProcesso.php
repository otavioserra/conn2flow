<?php
declare(strict_types=1);

/**
 * REQ-376: pontos de decisão REAIS (painel, canal distribuído, API e telas) sobre o banco do teste, num processo próprio.
 *
 * Uso: php AdministracaoPontosProcesso.php, com o pedido em JSON na entrada padrão.
 *   gancho: `trava` faz outra conexão segurar a trava da instalação enquanto o projeto limpa os dados; filtros: evento => resposta.
 *   banco: `$_BANCO`; pasta: onde está o `.env`; pedidos: [{op, conta, canal?, ...}]; raiz: `gestor/` de outra versão, para comparar.
 * Saída: última linha com o JSON dos resultados. `modulo` e `publicar` respondem HTTP e encerram: vão por último, e o resultado é o código.
 */
$pedido = json_decode((string)stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);

// Sem o `bootstrap.php` dos testes: ele carrega as bibliotecas desta versão.
$gestor = str_replace('\\', '/', dirname(__DIR__, 2)) . '/gestor/';
require_once $gestor . 'vendor/autoload.php';
error_reporting(E_ALL);
$_SERVER += ['SERVER_NAME' => 'teste.invalid', 'REQUEST_METHOD' => 'GET', 'QUERY_STRING' => ''];
define('SDD_NO_AUTORUN', true);
define('CONN2FLOW_DISABLE_MODULE_START', true);

$raiz = $pedido['raiz'] ?? $gestor;
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_CONFIG = ['usuario-hash-password' => 'somente-teste', 'usuario-hash-algo' => 'sha512', 'api' => ['cors-origins' => [], 'rate-limit-max' => 100000, 'rate-limit-window' => 3600]];
$_GESTOR = ['ROOT_PATH' => $raiz, 'bibliotecas-path' => $raiz . 'bibliotecas/', 'modulos-path' => $raiz . 'modulos/', 'logs-path' => $pedido['pasta'] . '/',
    'AUTH_PATH_SERVER' => $pedido['pasta'] . '/', 'linguagem-codigo' => 'pt-br', 'languages' => ['pt-br', 'en'], 'url-raiz' => '/', 'caminho' => ['_api']];
foreach (Dotenv\Dotenv::parse((string)file_get_contents($pedido['pasta'] . '/.env')) as $chave => $valor) $_ENV[$chave] = $valor;

$bibliotecas = ['banco', 'gestor', 'usuario', 'oauth-canais', 'oauth2', 'autenticacao', 'modulo-distribuido', 'usuario-exclusao', 'admin-topbar'];
foreach ($bibliotecas as $biblioteca) {
    $_GESTOR['bibliotecas-dados'][$biblioteca] = ["$biblioteca.php"];
    require_once $raiz . "bibliotecas/$biblioteca.php";
}
// O CRUD da API tem testes próprios: aqui basta saber que o pedido passou pelas permissões e chegou a ele (404).
$_GESTOR['bibliotecas-dados'] += ['api-crud' => [], 'interface' => []];
function api_crud_despachar(mixed ...$args): ?array { return null; }
if (!function_exists('hook_apply_filters')) {
    /** Só o contrato: os ganchos têm testes próprios. */
    function hook_apply_filters(string $ns, string $evento, mixed $valor, mixed ...$args): mixed { return $GLOBALS['pedido']['filtros'][$evento] ?? $valor; }
}
if (!function_exists('hook_do_action')) {
    function hook_do_action(mixed ...$args): void
    {
        if (($args[1] ?? '') !== 'usuario.excluir-dados') return;
        touch($GLOBALS['pedido']['pasta'] . '/projeto-limpou');
        if (($GLOBALS['pedido']['gancho'] ?? '') !== 'trava') return;
        $b = $GLOBALS['_BANCO'];
        $GLOBALS['outra-conexao'] = new mysqli($b['host'], $b['usuario'], $b['senha'], $b['nome']);
        $GLOBALS['outra-conexao']->query("SELECT GET_LOCK('" . autoridade_trava_nome() . "',1)");
    }
}
// O roteador sem a partida: configuração, sessão e resposta não entram aqui.
$fonte = str_replace("\r", '', (string)file_get_contents($raiz . 'gestor.php'));
$inicio = strpos($fonte, '// =========================== Funções de Montagem da Página');
eval(str_replace(['__DIR__', "\ngestor_start();"], [var_export(rtrim($raiz, '/'), true), ''], substr($fonte, (int)$inicio, strrpos($fonte, '?>') - (int)$inicio)));
ob_start();
require_once $raiz . 'controladores/api/api.php';
require_once $raiz . 'controladores/api/api-auth.php';
require_once $raiz . 'modulos/perfil-usuario/perfil-usuario.php';
ob_end_clean();

banco_conectar();
$base = $_GESTOR;

/** Uma requisição nova: sessão web, sessão aberta pelo módulo distribuído, app ou chave de API. */
$abrir = static function (int $conta, string $canal) use ($base): array {
    $GLOBALS['_GESTOR'] = $base;
    unset($_SERVER['HTTP_AUTHORIZATION']);
    if ($canal === 'delegado') {
        $GLOBALS['_GESTOR']['distributed-context'] = ['delegado' => true, 'modulo' => $GLOBALS['p']['modulo'], 'operacoes_permitidas' => ['editar'], 'operador_local' => ['email' => 'operador@example.invalid']];
        return gestor_usuario();
    }
    $sessoes = ['web' => 'w', 'distribuido' => 'd', 'iframe' => 'd', 'antiga' => 'n', 'apagada' => 'x'];
    if (isset($sessoes[$canal])) {
        // `distribuido` é a sessão do painel distribuído fora do contexto dele; `iframe`, dentro.
        if ($canal === 'iframe') $GLOBALS['_GESTOR']['distributed-context'] = ['modulo' => $GLOBALS['p']['modulo'] ?? 'dashboard'];
        $GLOBALS['_GESTOR']['usuario-id'] = $conta;
        $GLOBALS['_GESTOR']['usuario-token-id'] = $sessoes[$canal];
        // A página aberta é a do módulo pedido, salvo quando o caso diz outra.
        $GLOBALS['_GESTOR']['modulo'] = $GLOBALS['p']['pagina'] ?? $GLOBALS['p']['modulo'] ?? 'dashboard';
        return gestor_usuario();
    }
    $perfil = banco_select(['unico' => true, 'tabela' => 'usuarios', 'campos' => ['id_usuarios_perfis'], 'extra' => "WHERE id_usuarios='$conta'"])['id_usuarios_perfis'];
    // A mesma identidade que cada validador devolve; o Bearer já vem validado.
    $auth = ['id_usuarios' => $conta, 'id_usuarios_perfis' => $perfil] + match ($canal) {
        'app' => ['oauth_canal' => 'mobile', 'scope' => 'mobile'],
        'legado' => ['api_token' => true, 'api_token_id' => 900, 'scope' => '', 'escopos_versao' => null],
        default => ['api_token' => true, 'api_token_id' => 901, 'scope' => $canal, 'escopos_versao' => 2],
    };
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer teste';
    $GLOBALS['_GESTOR']['api-auth-cache'][hash('sha256', 'teste')] = $auth;

    return $auth;
};
$escopos = static fn(int $conta) => perfil_usuario_api_escopos_oferecidos(banco_select(['unico' => true, 'tabela' => 'usuarios', 'campos' => ['id_usuarios', 'id_usuarios_perfis'], 'extra' => "WHERE id_usuarios='$conta'"]));
$coluna = static fn(string $sql, string $campo) => array_column(iterator_to_array((static function () use ($sql) {
    $r = banco_query($sql);
    while (is_array($linha = banco_fetch_assoc($r))) yield $linha;
})(), false), $campo);

$saida = [];
$fim = false;
register_shutdown_function(static function () use (&$saida, &$fim): void {
    if (!$fim) echo "\n", json_encode([...$saida, http_response_code()]);
});
foreach ($pedido['pedidos'] as $p) {
    $conta = (int)$p['conta'];
    $canal = $p['canal'] ?? 'web';
    $usuario = $abrir($conta, $canal);
    $saida[] = match ($p['op']) {
        // [página, módulo por `gestor_acesso`, operação]
        'acesso' => array_map(static fn($o) => [gestor_permissao_modulo(false, $p['modulo']), gestor_acesso(false, $p['modulo']), gestor_acesso($o, $p['modulo'])], $p['operacoes'] ?? ['nao-cadastrada']),
        'distribuido' => autenticacao_distribuido_verificar_permissao_modulo($conta, $p['modulo']),
        // Menu, operações listadas, `perfil_slug` e escopos da tela de chaves.
        'telas' => [
            $coluna("SELECT modulo FROM usuarios_perfis_modulos WHERE perfil='" . gestor_perfil_vigente($usuario['id_usuarios_perfis']) . "'" . gestor_perfil_permissao_sql($usuario) . ' ORDER BY modulo', 'modulo'),
            $coluna("SELECT operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='" . gestor_perfil_vigente($usuario['id_usuarios_perfis']) . "'" . gestor_perfil_permissao_sql($usuario, 'operacao') . ' ORDER BY operacao', 'operacao'),
            $usuario['perfil_slug'], $escopos($conta),
        ],
        'topbar' => array_keys(admin_topbar_catalogo()),
        // As rotas da API com a conta relida do banco, como em `/_api/auth/*`.
        'api-acesso' => (static function () use ($p) {
            api_authenticate(true);
            return gestor_acesso(false, $p['modulo'], banco_select(['unico' => true, 'tabela' => 'usuarios', 'campos' => ['id_usuarios', 'id_usuarios_perfis', 'id_hosts'], 'extra' => "WHERE id_usuarios='" . (int)$p['conta'] . "'"]));
        })(),
        'modulo' => api_handle_modulo($p['modulo'], 'teste'),
        'publicar' => (static function () { api_authenticate_privilegiado(); return 'publica'; })(),
        'excluir' => array_intersect_key(usuario_exclusao_executar($conta, 'self_service', ['colunas' => ['status', 'nome', 'email', 'senha']]), ['ok' => 1, 'motivo' => 1]),
    };
}
$fim = true;
echo "\n", json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

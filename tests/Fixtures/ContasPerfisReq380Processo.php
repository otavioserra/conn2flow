<?php
declare(strict_types=1);

/**
 * Processo auxiliar da REQ-380: funções reais dos módulos usuarios e usuarios-perfis numa conexão própria.
 *
 * Uso: php ContasPerfisReq380Processo.php '<json>'
 *   banco: `$_BANCO`; pasta: onde está o `.env`; inicio: epoch em que a gravação começa;
 *   suspender: conta, com `esquema` = `falhou` quando a lista de tabelas não pôde ser lida; ou
 *   listar: lista de [query string, busca, início, quantidade]; ou gravar: módulo a conceder a `editores`, com `previa` e `pausa`.
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

require dirname(__DIR__) . '/bootstrap.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_CONFIG = ['session-garbagetime' => 3600, 'session-lifetime' => 3600] + ($_CONFIG ?? []);
$modulo = isset($pedido['listar']) || isset($pedido['suspender']) ? 'usuarios' : 'usuarios-perfis';
$_GESTOR = ['AUTH_PATH_SERVER' => $pedido['pasta'] . '/', 'linguagem-codigo' => 'pt-br', 'languages' => ['pt-br', 'en'], 'session-id' => 'req380',
    'modulo' => $modulo, 'modulo-id' => $modulo, 'opcao' => 'listar', 'usuario-id' => 10, 'url-raiz' => '/'] + ($_GESTOR ?? []);
$_GESTOR['variaveis'] = ['interface' => ['authority-formulario-obsoleto' => 'OBSOLETO'], $modulo => ['nenhuma' => ''], '_global_' => ['nenhuma' => '']];
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';
if (!function_exists('gestor_usuario')) {
    function gestor_usuario() { return ['id_usuarios' => 10]; }
}
if (!function_exists('hook_apply_filters')) {
    function hook_apply_filters(string $ns, string $evento, mixed $valor, mixed ...$args): mixed { return $valor; }
}
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/interface.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/interface-listar-tailwind.php';
$pasta = CONN2FLOW_GESTOR_ROOT . "/modulos/$modulo";
$inicio = str_replace('-', '_', $modulo) . '_start();';
eval('?>' . str_replace(['__DIR__', "\n$inicio"], [var_export($pasta, true), ''], str_replace("\r", '', (string)file_get_contents("$pasta/$modulo.php"))));
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autoridade-administrativa.php';
banco_conectar();

if (isset($pedido['suspender'])) {
    $id = (int)$pedido['suspender'];
    $_GESTOR = ['modulo-registro-id' => 'c' . $id, 'modulo-registro-id_usuarios' => $id, 'modulo-registro-status' => 'I'] + $_GESTOR;
    // O que `gestor_schema_tabela_existe()` guarda quando a leitura do esquema falha.
    if (($pedido['esquema'] ?? '') === 'falhou') $_GESTOR['schema-tabelas'] = [];
    usuarios_status();
    $ok = $_GESTOR['interface']['status']['finalizar']['guarda'](static fn(): bool => banco_update("status='I'", 'usuarios', 'WHERE id_usuarios=' . $id) !== false);
    echo "\n", json_encode([$ok]);
    exit;
}

if (isset($pedido['listar'])) {
    // A configuração que a página de listagem deixaria na sessão.
    usuarios_interfaces_padroes();
    gestor_sessao_variavel(interface_listar_sessao_chave(), interface_listar_tailwind_configurar($_GESTOR['interface']['listar']['finalizar']));
    $saida = [];
    foreach ($pedido['listar'] as [$query, $busca, $comeco, $quantidade]) {
        parse_str($query, $_GET);
        $_REQUEST = $_GET + ['draw' => '1', 'start' => (string)$comeco, 'length' => (string)$quantidade, 'search' => ['value' => $busca]];
        usuarios_ajax_listar();
        $json = $_GESTOR['ajax-json'];
        $saida[] = [array_column($json['data'], 'id'), $json['recordsTotal'], $json['recordsFiltered'], array_column($json['data'], 'id_usuarios_perfis')];
    }
    echo "\n", json_encode($saida, JSON_THROW_ON_ERROR);
    exit;
}

$_REQUEST['perfil_versao'] = usuarios_perfis_versao('editores');
if ($pedido['previa'] ?? false) $_GESTOR['usuarios-perfis-previa'] = [];
usleep((int)max(0, (($pedido['inicio'] ?? 0) - microtime(true)) * 1e6));
$ok = usuarios_perfis_mudar('editores', 'editar', static function () use ($pedido): array {
    usleep((int)($pedido['pausa'] ?? 0));
    return ['ok' => usuarios_perfis_conceder('editores', 'modulo', $pedido['gravar']), 'perfil' => 'editores'];
}, 5);
echo "\n", json_encode($_GESTOR['usuarios-perfis-previa'] ?? [$ok ? 'OK' : (gestor_sessao_variavel('alerta')['msg'] ?? 'sem aviso')], JSON_THROW_ON_ERROR);
